/**
 * stp-session-bridge.js — پل امن ثبت نتیجه.
 * در iframe srcdoc با sandboxِ opaque، POST را به parent می‌فرستد؛ خود parent با nonce
 * و credentials same-origin به WordPress می‌زند. برای iframeهای قدیمیِ غیرopaque، fetch موجود می‌ماند.
 * Retry شبکه/5xx حداکثر ۳ تلاش است و همان body/idempotency key حفظ می‌شود.
 */
(function (win) {
  'use strict';
  if (!win || win.__stpBridgeInstalled || typeof win.fetch !== 'function') return;
  win.__stpBridgeInstalled = true;

  var cfg = null;
  var keys = {};          // hash(body) → idempotency key
  var last = null;        // آخرین درخواست برای STP_RETRY
  var pending = {};       // request_id → relay promise handlers
  var origFetch = win.fetch.bind(win);
  var opaqueSandbox = !!(win.location && win.location.origin === 'null');

  function rand() {
    try { if (win.crypto && win.crypto.randomUUID) return win.crypto.randomUUID(); } catch (e) {}
    var s = '';
    for (var i = 0; i < 24; i++) s += Math.floor(Math.random() * 16).toString(16);
    return s;
  }
  function hash(str) {
    var h = 5381;
    for (var i = 0; i < str.length; i++) h = ((h << 5) + h + str.charCodeAt(i)) | 0;
    return String(h);
  }
  function base(u) { return String(u || '').split('?')[0]; }
  function parentOrigin() {
    try {
      if (win.document && win.document.referrer) return new URL(win.document.referrer).origin;
    } catch (e) {}
    return win.location.origin;
  }
  function notify(detail) {
    try {
      if (win.parent && win.parent !== win) {
        var target = (cfg && cfg.parentOrigin) || parentOrigin();
        win.parent.postMessage(Object.assign({ type: 'STP_SESSION_RESULT' }, detail), target);
      }
    } catch (e) {}
  }
  function responseFromRelay(d) {
    var data = d && d.data && typeof d.data === 'object' ? d.data : {};
    var status = Number(d && d.status) || 0;
    return {
      status: status,
      ok: status >= 200 && status < 300 && !!(d && d.ok),
      json: function () { return Promise.resolve(data); },
      clone: function () { return { json: function () { return Promise.resolve(data); } }; }
    };
  }
  function relayFetch(input, init) {
    return new Promise(function (resolve, reject) {
      if (!cfg || !cfg.parentOrigin) { reject(new Error('parent_config_missing')); return; }
      var requestId = 'stp-relay-' + rand();
      var timer = win.setTimeout(function () {
        delete pending[requestId];
        reject(new Error('parent_relay_timeout'));
      }, 12000);
      pending[requestId] = {
        resolve: function (d) { win.clearTimeout(timer); delete pending[requestId]; resolve(responseFromRelay(d)); },
        reject: function (err) { win.clearTimeout(timer); delete pending[requestId]; reject(err); }
      };
      try {
        win.parent.postMessage({ type: 'STP_SESSION_SAVE_REQUEST', request_id: requestId, body: init && init.body }, cfg.parentOrigin);
      } catch (e) {
        pending[requestId].reject(e);
      }
    });
  }
  function transport(input, init) {
    return opaqueSandbox && win.parent && win.parent !== win ? relayFetch(input, init) : origFetch(input, init);
  }

  win.addEventListener('message', function (e) {
    if (!e || e.source !== win.parent) return;
    var d = e && e.data;
    if (!d) return;
    if (d.type === 'STP_CONFIG') {
      var expected = d.parentOrigin || parentOrigin();
      if (e.origin !== expected && e.origin !== win.location.origin && e.origin !== 'null') return;
      cfg = d;
      return;
    }
    var parentExpected = (cfg && cfg.parentOrigin) || parentOrigin();
    if (d.type === 'STP_SESSION_SAVE_RESULT') {
      if (e.origin !== parentExpected && e.origin !== win.location.origin && e.origin !== 'null') return;
      if (d.request_id && pending[d.request_id]) pending[d.request_id].resolve(d);
      return;
    }
    if (d.type === 'STP_RETRY' && last && cfg && e.origin === parentExpected) send(last.input, last.init, 1);
  });

  function isSessionCall(input, init) {
    if (!cfg || !cfg.url) return false;
    var url = typeof input === 'string' ? input : (input && input.url);
    var method = init && init.method ? String(init.method).toUpperCase() : 'GET';
    return method === 'POST' && base(url) === base(cfg.url);
  }
  function withKey(init) {
    var out = init;
    try {
      var body = init && init.body;
      var obj = JSON.parse(body);
      if (obj && typeof obj === 'object' && !obj.idempotency_key) {
        // کلید بر اساس محتوای payload پایدار است (retry ⇒ همان key؛ اجرای متفاوت ⇒ key جدید)
        var hk = hash(body);
        if (!keys[hk]) keys[hk] = 'run-' + rand();
        obj.idempotency_key = keys[hk];
        out = Object.assign({}, init, { body: JSON.stringify(obj) });
      }
    } catch (e) {}
    return out;
  }
  function send(input, init, attempt) {
    var max = 3;
    return transport(input, init).then(function (resp) {
      if (resp.status >= 500 && attempt < max) return wait(attempt).then(function () { return send(input, init, attempt + 1); });
      return resp.clone().json().then(function (j) {
        notify({ ok: !!resp.ok && !!(j && j.ok), status: resp.status, code: j && j.code, message: j && j.message, data: j && j.data, attempts: attempt });
        return resp;
      }, function () {
        notify({ ok: resp.ok, status: resp.status, code: resp.ok ? 'recorded' : 'invalid_state', message: '', attempts: attempt });
        return resp;
      });
    }, function (err) {
      if (attempt < max) return wait(attempt).then(function () { return send(input, init, attempt + 1); });
      notify({ ok: false, status: 0, code: 'network_error', message: 'ارتباط با سرور برقرار نشد؛ نتیجه ثبت نشد.', attempts: attempt });
      throw err;
    });
  }
  function wait(attempt) {
    return new Promise(function (r) { win.setTimeout(r, win.__stpBridgeTestFast ? 0 : attempt * 1000); });
  }

  win.fetch = function (input, init) {
    if (!isSessionCall(input, init)) return origFetch(input, init);
    var keyed = withKey(init);
    last = { input: input, init: keyed };
    return send(input, keyed, 1);
  };
})(typeof window !== 'undefined' ? window : this);
