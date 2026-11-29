/**
 * stp-game-juice.js — لایهٔ «حس زنده‌بودن» برای موتور ۱٫۲ (نسخهٔ ۲)
 *
 * چرا جدا از runtime: این لایه هیچ تصمیمی در بازی نمی‌گیرد و هیچ حالتِ
 * بازی را مالک نیست. فقط به رویدادها گوش می‌دهد و بازخورد دیداری/شنیداری
 * می‌دهد. اگر این فایل نباشد، بازی باید **دقیقاً** مثل قبل کار کند.
 * این جداسازی عمدی است تا «جذابیت» هرگز منطق را نشکند.
 *
 * ده عنصر پیاده‌شده:
 *   ۱ تایمر روی choice      ۲ افکت صوتی (Web Audio)
 *   ۳ انتقال بین گره‌ها       ۴ متن حرف‌به‌حرف قابل تنظیم
 *   ۵ HUD نبض‌دار            ۶ ضربان قلب + تیک‌تاک
 *   ۷ لرزش + نبض قرمز        ۸ پرترهٔ حالت‌دار
 *   ۹ NPC به یاد می‌آورد      ۱۰ سکوت عمدی
 *
 * خودکفا: صفر فایل بیرونی، صفر CDN. صدا فقط با Web Audio ساخته می‌شود.
 */
(function (root) {
  'use strict';

  /* ─────────────────────────────────────────────────────────────
     تنظیمات — تنها جای «عددهای جادویی». همه در یک جا تا هماهنگ بمانند.
     هشدار طراحی: بیشتر ≠ جذاب‌تر. این عددها عمداً محافظه‌کارانه‌اند.
     ───────────────────────────────────────────────────────────── */
  var DEFAULTS = {
    typeMs: 30,             // سرعت متن (عنصر ۴)
    lowRatio: 0.3,          // آستانهٔ «منبع کم» (عنصر ۶ و ۷)
    silenceMs: 1400,        // سکوت عمدی قبل از تصمیم (عنصر ۱۰)
    shakeMs: 420,           // مدت لرزش (عنصر ۷)
    fadeMs: 320,            // مدت انتقال (عنصر ۳)
    volume: 0.16,           // صدای پایه — محافظه‌کارانه
    tickWindowSec: 3        // تیک‌تاک در چند ثانیهٔ آخر (عنصر ۶)
  };

  /* ── زمینهٔ صوتی (عنصر ۲) ────────────────────────────────────
   * Web Audio فقط پس از نخستین تعامل کاربر اجازه می‌گیرد. پس ساخت
   * context را تا اولین کلیک به تعویق می‌اندازیم و گرنه مرورگر مسدود
   * می‌کند. صدا هرگز خطا پرتاب نمی‌کند — بازی نباید به‌خاطر صدا بشکند. */
  var audio = {
    ctx: null, master: null, muted: false,
    ensure: function () {
      if (this.ctx) return this.ctx;
      var AC = root.AudioContext || root.webkitAudioContext;
      if (!AC) return null;
      try {
        this.ctx = new AC();
        this.master = this.ctx.createGain();
        this.master.gain.value = DEFAULTS.volume;
        this.master.connect(this.ctx.destination);
      } catch (e) { this.ctx = null; }
      return this.ctx;
    },
    resume: function () { try { if (this.ctx && this.ctx.state === 'suspended') this.ctx.resume(); } catch (e) {} },
    /** یک نُت کوتاه. kind فقط لحن را عوض می‌کند، نه منطق را. */
    tone: function (freq, ms, type, gain) {
      if (this.muted) return;
      var ctx = this.ensure(); if (!ctx) return;
      try {
        var osc = ctx.createOscillator(), g = ctx.createGain();
        osc.type = type || 'sine'; osc.frequency.value = freq;
        var t = ctx.currentTime, dur = (ms || 90) / 1000;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(Math.max(0.0002, gain || 1), t + 0.012);
        g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        osc.connect(g); g.connect(this.master);
        osc.start(t); osc.stop(t + dur + 0.02);
      } catch (e) {}
    },
    click:   function () { this.tone(660, 70,  'triangle', 0.9); },   // انتخاب
    up:      function () { this.tone(880, 130, 'sine', 0.8); this.tone(1180, 150, 'sine', 0.5); }, // منبع زیاد شد
    down:    function () { this.tone(300, 170, 'sine', 0.9); },       // منبع کم شد
    node:    function () { this.tone(520, 90,  'sine', 0.55); },      // ورود به گره
    /** «سکوت عمدی» (عنصر ۱۰): همهٔ صداها قطع می‌شوند. */
    silence: function (on) {
      this.muted = !!on;
      if (this.master) { try { this.master.gain.value = on ? 0 : DEFAULTS.volume; } catch (e) {} }
    }
  };

  /* ── ضربان قلب و تیک‌تاک (عنصر ۶) ──────────────────────────
   * ضربان: فقط وقتی منبع کم است. تیک‌تاک: فقط در ثانیه‌های آخر تایمر.
   * هر دو از یک حلقه تغذیه می‌شوند تا هرگز با هم تضاد ریتمیک نداشته باشند. */
  var pulse = {
    timer: null, on: false, period: 900, last: 0, tickMode: false,
    set: function (active, periodMs) {
      var p = periodMs || 900;
      if (this.on && this.timer && this.period === p) return;
      this.stop();
      if (!active) return;
      this.on = true; this.period = p; this.last = 0;
      var self = this;
      this.timer = setInterval(function () {
        var now = Date.now();
        if (now - self.last < self.period - 20) return;   // ریتم محافظه‌کارانه
        self.last = now;
        if (self.tickMode) audio.tone(1500, 45, 'square', 0.35);  // تیک‌تاک تند
        else { audio.tone(64, 120, 'sine', 0.9); audio.tone(52, 150, 'sine', 0.6); } // ضربان بم
      }, 100);
    },
    stop: function () { if (this.timer) { clearInterval(this.timer); this.timer = null; } this.on = false; this.tickMode = false; }
  };

  /* ── وضعیت لایه ─────────────────────────────────────────────── */
  var state = {
    cfg: null, root: null, hud: null, portraitEl: null,
    timerEl: null, timerId: null, timerDeadline: 0,
    lastVars: null, silenceTimer: null,
    npcMemory: {},          // عنصر ۹: آنچه NPC به یاد می‌آورد
    decisionCount: 0
  };

  function on(el, ev, fn) { if (el && el.addEventListener) el.addEventListener(ev, fn); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ── عنصر ۷: لرزش + نبض قرمز ───────────────────────────────── */
  function shake(intensity) {
    if (!state.root) return;
    var cls = 'stpj-shake-' + (intensity || 'soft');
    state.root.classList.remove('stpj-shake-soft', 'stpj-shake-hard');
    void state.root.offsetWidth;                 // ری‌فلو تا انیمیشن دوباره اجرا شود
    state.root.classList.add(cls);
    setTimeout(function () { state.root.classList.remove(cls); }, DEFAULTS.shakeMs);
  }
  function redPulse(on) {
    if (!state.root) return;
    state.root.classList.toggle('stpj-danger', !!on);
  }

  /* ── عنصر ۳: انتقال بین گره‌ها ─────────────────────────────── */
  function transition() {
    if (!state.root) return;
    var stage = state.root.querySelector('.stpg-stage');
    if (!stage) return;
    stage.classList.remove('stpj-fade-in');
    void stage.offsetWidth;
    stage.classList.add('stpj-fade-in');
    setTimeout(function () { stage.classList.remove('stpj-fade-in'); }, DEFAULTS.fadeMs + 60);
  }

  /* ── عنصر ۸: پرتره ──────────────────────────────────────────── */
  function pickPortraitState(node, vars) {
    var p = node && node.portrait;
    if (!p || !p.states) return null;
    // قاعدهٔ ساده و قابل‌پیش‌بینی: انرژی کم ⇒ نگران، اعتماد بالا ⇒ خوشحال.
    if (typeof vars.trust === 'number' && vars.trust >= 2 && p.states.happy) return 'happy';
    if (typeof vars.energy === 'number' && p.energy_max &&
        vars.energy <= p.energy_max * DEFAULTS.lowRatio && p.states.worried) return 'worried';
    if (p.default_state && p.states[p.default_state]) return p.default_state;
    var keys = Object.keys(p.states);
    return keys.length ? keys[0] : null;
  }
  function renderPortrait(node, vars) {
    if (!state.portraitEl) return;
    var p = node && node.portrait;
    if (!p || !p.states) { state.portraitEl.hidden = true; state.portraitEl.innerHTML = ''; return; }
    var st = pickPortraitState(node, vars);
    var src = st ? p.states[st] : null;
    if (!src) { state.portraitEl.hidden = true; return; }
    state.portraitEl.hidden = false;
    state.portraitEl.setAttribute('data-state', st);
    // فقط data:image مجاز است — همان سیاست امنیتی runtime.
    if (/^data:image\//i.test(src)) state.portraitEl.innerHTML = '<img alt="" src="' + esc(src) + '">';
    else if (/^<svg[\s>]/i.test(src.trim())) state.portraitEl.innerHTML = src;   // SVG درون‌خطی
    else state.portraitEl.hidden = true;
  }

  /* ── عنصر ۱: تایمر روی choice ──────────────────────────────
   * نکتهٔ حیاتی: تایمر از لحظهٔ **پایان متن گره** شروع می‌شود، نه از
   * ورود به گره. پس این تابع باید بعد از اتمام تایپ صدا زده شود. */
  function startTimer(node, onExpire) {
    stopTimer();
    var secs = null;
    if (node && Array.isArray(node.choices)) {
      node.choices.forEach(function (c) { if (c && typeof c.timer_sec === 'number') secs = c.timer_sec; });
    }
    if (!secs && node && typeof node.timer_sec === 'number') secs = node.timer_sec;
    if (!secs) { if (state.timerEl) state.timerEl.hidden = true; return false; }

    state.timerDeadline = Date.now() + secs * 1000;
    if (state.timerEl) state.timerEl.hidden = false;
    var total = secs * 1000;
    var self = this;

    function tick() {
      var left = Math.max(0, state.timerDeadline - Date.now());
      var ratio = left / total;
      var secLeft = Math.ceil(left / 1000);
      if (state.timerEl) {
        state.timerEl.style.setProperty('--stpj-timer-ratio', String(ratio));
        state.timerEl.textContent = secLeft + ' ثانیه';
      }
      // عنصر ۶: تیک‌تاک فقط در ثانیه‌های آخر، و تمپو تندتر می‌شود.
      if (secLeft <= DEFAULTS.tickWindowSec) {
        pulse.tickMode = true;
        pulse.set(true, 320);
      }
      if (left <= 0) {
        stopTimer();
        pulse.tickMode = false;
        emit('timer_expired', { node_id: node && node.id, seconds: secs });
        if (typeof onExpire === 'function') onExpire();
        return;
      }
    }
    tick();
    state.timerId = setInterval(tick, 100);
    emit('timer_started', { node_id: node && node.id, seconds: secs });
    return true;
  }
  function stopTimer() {
    if (state.timerId) { clearInterval(state.timerId); state.timerId = null; }
    if (state.timerEl) { state.timerEl.hidden = true; state.timerEl.style.removeProperty('--stpj-timer-ratio'); }
  }

  /* ── عنصر ۱۰: سکوت عمدی ────────────────────────────────────── */
  function deliberateSilence(ms, then) {
    if (state.silenceTimer) { clearTimeout(state.silenceTimer); state.silenceTimer = null; }
    audio.silence(true);
    pulse.stop();
    emit('silence_started', { ms: ms || DEFAULTS.silenceMs });
    state.silenceTimer = setTimeout(function () {
      state.silenceTimer = null;
      audio.silence(false);
      emit('silence_ended', {});
      if (typeof then === 'function') then();
    }, ms || DEFAULTS.silenceMs);
  }

  /* ── عنصر ۵: HUD نبض‌دار ──────────────────────────────────── */
  function renderHud(vars, changed) {
    if (!state.hud) return;
    Object.keys(state.hud).forEach(function (key) {
      var el = state.hud[key];
      if (!el) return;
      var v = (key in vars) ? vars[key] : null;
      el.textContent = v === null ? '—' : String(v);
      if (changed.indexOf(key) === -1) return;
      var box = el.closest ? el.closest('.hud-stat') : null;
      if (!box) return;
      var down = state.lastVars && Number(v) < Number(state.lastVars[key]);
      box.classList.remove('hud-bump', 'hud-flash-down');
      void box.offsetWidth;
      box.classList.add('hud-bump');
      if (down) box.classList.add('hud-flash-down');
      setTimeout(function () { box.classList.remove('hud-bump', 'hud-flash-down'); }, 620);
    });
  }

  /* ── عنصر ۶ و ۷: پایش «منبع کم» ───────────────────────────── */
  function watchResources(vars) {
    var low = false, ratio = 1;
    // اگر هر منبع عددی به زیر آستانه برسد، ضربان شروع می‌شود.
    var ranges = (state.cfg && state.cfg.flow && state.cfg.flow.variables) || [];
    ranges.forEach(function (v) {
      if (v.type !== 'integer' || !(v.key in vars)) return;
      var max = typeof v.max === 'number' && v.max > 0 ? v.max : null;
      if (!max) return;
      var r = Number(vars[v.key]) / max;
      if (r < ratio) ratio = r;
      if (r <= DEFAULTS.lowRatio) low = true;
    });
    redPulse(low);
    if (low && !pulse.on) pulse.set(true, 900);
    else if (!low && pulse.on && !pulse.tickMode) pulse.stop();
    return { low: low, ratio: ratio };
  }

  /* ── عنصر ۹: NPC به یاد می‌آورد ───────────────────────────── */
  function rememberDecision(detail) {
    var d = detail.decisions || {};
    Object.keys(d).forEach(function (k) { state.npcMemory[k] = d[k]; });
    state.decisionCount += 1;
  }
  /** آیا NPC دربارهٔ انتخاب قبلی حرف می‌زند؟ (برای آزمون قابل خواندن) */
  function npcRecall(nodeId) { return Object.assign({ count: state.decisionCount }, state.npcMemory); }

  /* ── انتشار رویداد ──────────────────────────────────────────── */
  function emit(type, detail) {
    if (typeof root.dispatchEvent !== 'function' || typeof root.CustomEvent !== 'function') return;
    try {
      var payload = Object.assign({ type: type }, detail || {});
      if (state.cfg && state.cfg.flow) payload.variables = Object.assign({}, currentVars);
      root.dispatchEvent(new root.CustomEvent('stp:juice', { detail: payload }));
    } catch (e) {}
  }

  /* ── متغیرهای جاری ──────────────────────────────────────────── */
  var currentVars = {};
  function setVariables(v) { currentVars = Object.assign({}, v || {}); }

  /* ── اتصال به runtime ───────────────────────────────────────── */
  function attach(cfg, dom) {
    state.cfg = cfg || {};
    state.root = (dom && dom.root) || null;
    state.hud = (dom && dom.hud) || null;
    state.portraitEl = (dom && dom.portrait) || null;
    state.timerEl = (dom && dom.timer) || null;
    state.lastVars = null;

    // نخستین تعامل کاربر ⇒ بازکردن قفل صدا (سیاست مرورگر)
    var unlock = function () { audio.resume(); document.removeEventListener('click', unlock); document.removeEventListener('touchstart', unlock); };
    if (typeof document !== 'undefined' && document.addEventListener) {
      document.addEventListener('click', unlock); document.addEventListener('touchstart', unlock);
    }
  }

  /** رویداد اصلی: runtime هر بار که حالتی عوض می‌شود این را صدا می‌زند. */
  function onFlowState(detail) {
    detail = detail || {};
    var vars = detail.variables || {};
    var prev = state.lastVars || {};
    var changed = Object.keys(vars).filter(function (k) { return Number(vars[k]) !== Number(prev[k]); });

    setVariables(vars);
    renderHud(vars, changed);
    var node = detail.node || null;
    renderPortrait(node, vars);
    var w = watchResources(vars);

    if (changed.length) {
      var anyDown = changed.some(function (k) { return Number(vars[k]) < Number(prev[k]); });
      if (anyDown) { audio.down(); shake('soft'); }
      else { audio.up(); }
      // لرزش سخت فقط برای تغییر بزرگ (نه هر تغییر) — هماهنگی، نه تلنبار.
      var big = changed.some(function (k) {
        return Math.abs(Number(vars[k]) - Number(prev[k])) >= 2;
      });
      if (big) shake('hard');
    }
    rememberDecision(detail);
    state.lastVars = Object.assign({}, vars);
    return { changed: changed, low: w.low };
  }

  var API = {
    DEFAULTS: DEFAULTS, attach: attach, onFlowState: onFlowState,
    setVariables: setVariables, startTimer: startTimer, stopTimer: stopTimer,
    deliberateSilence: deliberateSilence, npcRecall: npcRecall,
    renderHud: renderHud, renderPortrait: renderPortrait, pickPortraitState: pickPortraitState,
    watchResources: watchResources, transition: transition, shake: shake,
    audio: audio, pulse: pulse, _state: state
  };

  root.STP_JUICE = API;
  if (typeof module !== 'undefined' && module.exports) module.exports = API;
})(typeof window !== 'undefined' ? window : this);
