/**
 * stp-game-runtime.js — موتورِ مشترکِ اجرایِ درسنامه‌های تعاملی («سازنده‌ی بازی»)
 *
 * چرا این فایل مهم است: پیش از این، هر درس یک فایلِ HTML/JS کاملاً دستی
 * (~۸۰-۹۰ کیلوبایت، با موتورهایِ بازیِ سفارشی) بود که فقط یک برنامه‌نویس
 * می‌توانست بسازد. این فایل، همان تجربه را از رویِ یک پیکربندیِ JSON اجرا
 * می‌کند — یعنی یک تولیدکننده‌ی محتوا (بدونِ نوشتنِ حتی یک خط کد) می‌تواند
 * با «سازنده‌ی بازی» یک درسِ تعاملیِ کامل بسازد.
 *
 * این فایل فقط یک‌بار در پلاگین بارگذاری می‌شود و توسطِ همه‌ی درس‌هایی که با
 * سازنده ساخته شده‌اند به اشتراک گذاشته می‌شود — رفعِ یک باگِ اینجا، همه‌ی
 * درس‌ها را همزمان اصلاح می‌کند.
 *
 * قراردادِ ورودی: window.STP_GAME_CONFIG = {
 *   title, dimensions: {key: label}, skill_id, lesson_id,
 *   steps: [ {type:'dialogue'|'choice'|'finder'|'verse_puzzle'|'reflection', ...} ]
 * }
 *
 * خروجی: در پایان، طبقِ همان قراردادِ payload که class-stp-play-session.php
 * انتظار دارد، با fetch به REST ارسال می‌شود (اگر window.STP_API از میزبان
 * تزریق شده باشد).
 */
(function(){
  'use strict';

  function normalizeConfig(raw) {
    if (Array.isArray(raw)) return { steps: raw };
    if (!raw || typeof raw !== 'object') return { steps: [] };
    // Canonical authoring/runtime shape is {steps:[...]}; older AI packages and
    // wrappers are normalized here instead of being interpreted by each preview.
    if (Array.isArray(raw.steps) || (raw.flow && Array.isArray(raw.flow.nodes))) return Object.assign({}, raw, { steps: Array.isArray(raw.steps) ? raw.steps : [] });
    if (raw.game_config && Array.isArray(raw.game_config.steps)) return Object.assign({}, raw, raw.game_config);
    if (raw.package && Array.isArray(raw.package.steps)) return Object.assign({}, raw, raw.package);
    return Object.assign({}, raw, { steps: [] });
  }
  const CFG = normalizeConfig(window.STP_GAME_CONFIG);
  CFG.steps = CFG.steps.filter(step => step && typeof step === 'object' && typeof step.type === 'string');
  const FLOW_MODE = !!(CFG.flow && Array.isArray(CFG.flow.nodes) && CFG.schema_version === 'stp-game-package-1.2');
  const FLOW_NODES = Object.create(null);
  if (FLOW_MODE) CFG.flow.nodes.forEach(node => { if (node && typeof node.id === 'string') FLOW_NODES[node.id] = node; });
  const FLOW_VARIABLES = Object.create(null);
  if (FLOW_MODE && Array.isArray(CFG.flow.variables)) CFG.flow.variables.forEach(variable => { if (variable && typeof variable.key === 'string') FLOW_VARIABLES[variable.key] = variable.initial; });
  /* لایهٔ «حس زنده‌بودن» (نسخهٔ ۲) — کاملاً اختیاری.
   * اگر بارگذاری نشده باشد، بازی باید عیناً مثل قبل کار کند. پس هر
   * فراخوانی با بررسی وجود انجام می‌شود. این لایه هیچ تصمیمی نمی‌گیرد. */
  const JUICE = window.STP_JUICE || null;
  function juice(fn, ...args) {
    if (!JUICE || typeof JUICE[fn] !== 'function') return undefined;
    try { return JUICE[fn](...args); } catch (e) { return undefined; }
  }
  // This flag is injected only by trusted authoring preview renderers, never by lesson JSON.
  const localPreview = window.STP_LOCAL_PREVIEW === true;
  /* «کارگاه داستان» — flag جداگانه و صرفاً افزایشی.
   * چرا flag جداگانه و نه استفادهٔ دوباره از localPreview: localPreview امروز
   * پنلِ «شروع پیش‌نمایش» را نشان می‌دهد و منتظر کلیک می‌ماند. کارگاه می‌خواهد
   * داستان **بی‌درنگ** و بی‌کلیک اجرا شود تا مربی با هر تغییر نتیجه را ببیند.
   * اگر این را به localPreview گره می‌زدیم، رفتار پیش‌نمایش‌های موجود عوض
   * می‌شد. پس:
   *   - بدون STP_WORKSHOP_PREVIEW ⇒ رفتار امروز، مو‌به‌مو (حتی با localPreview)
   *   - با STP_WORKSHOP_PREVIEW    ⇒ پنل رد می‌شود، مستقیم next() (حالت solo)
   * تنها مصرف‌کنندهٔ مجاز این flag، پیش‌نمایش خودِ کارگاه است. */
  const workshopPreview = window.STP_WORKSHOP_PREVIEW === true;
  const DIMS = Object.keys(CFG.dimensions || {}).reduce((out, key) => {
    const value = CFG.dimensions[key];
    out[key] = (value && typeof value === 'object') ? (value.label || key) : value;
    return out;
  }, {});
  // ابعاد rubric فقط وقتی ثبت می‌شوند که یک تعامل، score delta صریح داشته باشد؛
  // صفرهای اولیه به‌تنهایی شواهدِ سنجش نیستند.
  const scores = {};
  let scoresInitialized = false;

  const log = [];
  const t0 = Date.now();
  const decisions = {};
  let finalReflection = '';
  let mentorQuestion = '';
  let paused = false;
  let pendingAdvance = false;
  const deferredCallbacks = [];
  let groupMode = false;
  let groupPlayerCount = 2;
  let groupTurn = 1;
  let turnAfterAction = false;
  let turnContinuation = null;
  let pendingPayload = null;
  let sending = false;
  const sessionStorageKey = 'stp-play-session:' + String(CFG.lesson_id || CFG.skill_id || 'unknown');
  const idempotencyKey = (function(){
    try {
      const existing = sessionStorage.getItem(sessionStorageKey);
      if (existing) return existing;
      const generated = (window.crypto && crypto.randomUUID)
        ? crypto.randomUUID()
        : ('stp-' + Date.now() + '-' + Math.random().toString(36).slice(2));
      sessionStorage.setItem(sessionStorageKey, generated);
      return generated;
    } catch (e) {
      return 'stp-' + Date.now() + '-' + Math.random().toString(36).slice(2);
    }
  })();

  const root = document.getElementById('stp-game-root') || (function(){
    const d = document.createElement('div');
    d.id = 'stp-game-root';
    document.body.appendChild(d);
    return d;
  })();
  /* عنوان جانشین: «مأموریت چشمه» یادگار درس قدیمی است. در کارگاه داستان
   * بی‌معناست (مربی داستان تازه می‌سازد، نه مأموریت چشمه)، پس آنجا عنوان
   * بی‌طرف می‌گذاریم. در بازی واقعی همان عنوان قبلی می‌ماند تا رفتار
   * موجود مو‌به‌مو حفظ شود (backward-compatible). */
  const fallbackTitle = workshopPreview ? 'داستان تازه' : 'مأموریت چشمه';
  root.innerHTML = `
    <div class="stpg-shell" dir="rtl">
      <header class="stpg-topbar">
        <div><strong class="stpg-game-title">${escapeHtml(CFG.title || CFG.title_fa || CFG.lesson_title_fa || fallbackTitle)}</strong><div id="stpg-turn-indicator" class="stpg-turn-indicator" hidden aria-live="polite"></div><div class="stpg-progress-track" role="progressbar" aria-label="پیشرفت بازی" aria-valuemin="0" aria-valuemax="${Math.max(1, FLOW_MODE ? CFG.flow.nodes.length : (CFG.steps||[]).length)}" aria-valuenow="0"><span id="stpg-progress"></span></div></div>
        <button type="button" class="stpg-utility" id="stpg-pause" aria-pressed="false">مکث</button>
      </header>
      <!-- عنصر ۱: تایمر choice — تا وقتی گرهٔ choice تایمر ندارد پنهان است -->
      <div class="stpj-timer" id="stpj-timer" hidden role="timer" aria-live="off"></div>
      <div class="stpg-pause-panel" id="stpg-pause-panel" hidden role="dialog" aria-modal="true" aria-labelledby="stpg-pause-title">
        <h2 id="stpg-pause-title">یک مکث کوتاه</h2><p>هر وقت آماده بودی، با هم ادامه می‌دهیم.</p>
        <button type="button" class="stpg-btn" id="stpg-resume">ادامهٔ بازی</button>
        <button type="button" class="stpg-replay" id="stpg-exit-open">خروج از بازی</button>
        <div id="stpg-exit-confirm" hidden><p>این اجرا ثبت نمی‌شود. می‌خواهی بازی را ببندی؟</p><button type="button" class="stpg-replay" id="stpg-exit-cancel">نه، ادامه می‌دهم</button><button type="button" class="stpg-btn" id="stpg-exit-yes">بله، خروج</button></div>
        <p id="stpg-exit-status" class="stpg-hint" role="status" aria-live="polite"></p>
      </div>
      <div class="stpg-preview-panel" id="stpg-preview-panel" hidden role="dialog" aria-modal="true" aria-labelledby="stpg-preview-title">
        <h2 id="stpg-preview-title">شیوهٔ اجرای پیش‌نمایش</h2>
        <p>این انتخاب فقط برای این پیش‌نمایش است؛ نتیجه‌ای ذخیره یا ارسال نمی‌شود.</p>
        <fieldset class="stpg-mode-options"><legend>چطور بازی کنیم؟</legend>
          <label><input type="radio" name="stpg-preview-mode" value="solo" checked> انفرادی</label>
          <label><input type="radio" name="stpg-preview-mode" value="pass"> نوبتی با هم، روی همین دستگاه</label>
        </fieldset>
        <label class="stpg-player-count-label" for="stpg-player-count">تعداد هم‌بازی‌ها</label>
        <select id="stpg-player-count" class="stpg-player-count" disabled>
          <option value="2">۲ نفر</option><option value="3">۳ نفر</option><option value="4">۴ نفر</option>
        </select>
        <p class="stpg-preview-note">در حالت نوبتی فقط شمارهٔ بازیکن نمایش داده می‌شود؛ نام، نوشتهٔ شخصی، امتیاز یا نتیجهٔ فردی ثبت نمی‌شود.</p>
        <button type="button" class="stpg-btn" id="stpg-preview-start">شروع پیش‌نمایش</button>
      </div>
      <div class="stpg-turn-panel" id="stpg-turn-panel" hidden role="dialog" aria-modal="true" aria-labelledby="stpg-turn-title">
        <p class="stpg-kicker">تحویل نوبت</p><h2 id="stpg-turn-title">نوبت بازیکن ۲</h2>
        <p>دستگاه را به هم‌بازی بعدی بدهید؛ برای ادامه، او دکمه را بزند.</p>
        <button type="button" class="stpg-btn" id="stpg-turn-resume">شروع نوبت</button>
      </div>
      <div class="stpg-stage">
      <div class="stpg-scene" id="stpg-scene"></div>
      <!-- عنصر ۸: پرترهٔ حالت‌دار — تا گره پرتره نداشته باشد پنهان است -->
      <div class="stpj-portrait" id="stpj-portrait" hidden aria-hidden="true"></div>
      <div class="stpg-dialog" id="stpg-dialog" style="display:none">
        <div class="stpg-speaker" id="stpg-speaker"></div>
        <div class="stpg-text" id="stpg-text"></div>
        <button class="stpg-btn stpg-continue" id="stpg-continue">ادامه ›</button>
      </div>
      <div class="stpg-activity" id="stpg-activity" style="display:none"></div>
      <p class="stpg-live" id="stpg-live" role="status" aria-live="polite"></p>
      </div>
    </div>
  `;
  const sceneEl    = document.getElementById('stpg-scene');
  const dialogEl   = document.getElementById('stpg-dialog');
  const speakerEl  = document.getElementById('stpg-speaker');
  const textEl     = document.getElementById('stpg-text');
  const contBtn    = document.getElementById('stpg-continue');
  const activityEl = document.getElementById('stpg-activity');
  const progressEl = document.getElementById('stpg-progress');
  const pauseBtn = document.getElementById('stpg-pause');
  const pausePanel = document.getElementById('stpg-pause-panel');
  const liveEl = document.getElementById('stpg-live');
  const previewPanel = document.getElementById('stpg-preview-panel');
  const turnPanel = document.getElementById('stpg-turn-panel');
  const turnIndicator = document.getElementById('stpg-turn-indicator');
  const juiceTimerEl = document.getElementById('stpj-timer');
  const juicePortraitEl = document.getElementById('stpj-portrait');
  /* اتصال لایهٔ «حس زنده‌بودن». HUD را لایهٔ بیرونی (پیش‌نمایش) مالک است،
   * پس اینجا فقط تایمر و پرتره را می‌دهیم و پیکربندی را. */
  juice('attach', CFG, {
    root: root.querySelector('.stpg-shell'),
    timer: juiceTimerEl,
    portrait: juicePortraitEl,
  });
  juice('setVariables', Object.assign({}, FLOW_VARIABLES));
  function updateTurnIndicator(){
    if (!groupMode) { turnIndicator.hidden = true; turnIndicator.textContent = ''; return; }
    turnIndicator.hidden = false;
    turnIndicator.textContent = 'نوبت بازیکن ' + groupTurn + ' از ' + groupPlayerCount;
  }
  function showTurnHandoff(continuation){
    if (!groupMode) { if (typeof continuation === 'function') continuation(); return; }
    groupTurn = (groupTurn % groupPlayerCount) + 1;
    updateTurnIndicator();
    logEvent('turn_handoff', { player_number: groupTurn });
    turnContinuation = typeof continuation === 'function' ? continuation : null;
    document.getElementById('stpg-turn-title').textContent = 'نوبت بازیکن ' + groupTurn;
    pauseBtn.disabled = true;
    turnPanel.hidden = false;
    document.getElementById('stpg-turn-resume').focus();
  }
  document.querySelectorAll('input[name="stpg-preview-mode"]').forEach(input => input.addEventListener('change', () => {
    document.getElementById('stpg-player-count').disabled = input.value !== 'pass' || !input.checked;
  }));
  document.getElementById('stpg-preview-start').addEventListener('click', () => {
    groupMode = localPreview && document.querySelector('input[name="stpg-preview-mode"]:checked').value === 'pass';
    groupPlayerCount = Math.max(2, Math.min(4, Number(document.getElementById('stpg-player-count').value) || 2));
    groupTurn = 1;
    previewPanel.hidden = true;
    pauseBtn.disabled = false;
    updateTurnIndicator();
    logEvent(groupMode ? 'group_preview_start' : 'solo_preview_start', groupMode ? { player_count: groupPlayerCount } : {});
    next();
  });
  document.getElementById('stpg-turn-resume').addEventListener('click', () => {
    turnPanel.hidden = true;
    pauseBtn.disabled = false;
    const resume = turnContinuation;
    turnContinuation = null;
    if (resume) resume();
    else {
      const focusable = activityEl.querySelector('button:not(:disabled),[tabindex="0"]');
      if (focusable) focusable.focus();
    }
  });
  function trapFocusIn(panel, event){
    if (event.key !== 'Tab' || panel.hidden) return;
    const focusable = Array.from(panel.querySelectorAll('button:not(:disabled),input:not(:disabled),select:not(:disabled)'));
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!panel.contains(document.activeElement)) { event.preventDefault(); first.focus(); return; }
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  }
  [previewPanel, turnPanel].forEach(panel => panel.addEventListener('keydown', event => trapFocusIn(panel, event)));
  function setPaused(value) {
    paused = !!value;
    logEvent(paused ? 'pause' : 'resume');
    pausePanel.hidden = !paused;
    pauseBtn.setAttribute('aria-pressed', paused ? 'true' : 'false');
    pauseBtn.textContent = paused ? 'در مکث' : 'مکث';
    if (paused) document.getElementById('stpg-resume').focus();
    else {
      pauseBtn.focus();
      if (pendingAdvance) { pendingAdvance = false; next(); }
      while (deferredCallbacks.length) deferredCallbacks.shift()();
    }
  }
  function schedule(callback, delay) {
    return window.setTimeout(() => {
      if (paused) { deferredCallbacks.push(callback); return; }
      callback();
    }, delay);
  }
  pauseBtn.addEventListener('click', () => setPaused(!paused));
  document.getElementById('stpg-resume').addEventListener('click', () => setPaused(false));
  document.getElementById('stpg-exit-open').addEventListener('click', () => {
    document.getElementById('stpg-exit-confirm').hidden = false;
    document.getElementById('stpg-exit-cancel').focus();
  });
  document.getElementById('stpg-exit-cancel').addEventListener('click', () => {
    document.getElementById('stpg-exit-confirm').hidden = true;
    document.getElementById('stpg-exit-open').focus();
  });
  document.getElementById('stpg-exit-yes').addEventListener('click', () => {
    logEvent('exit_requested');
    if (window.parent !== window) window.parent.postMessage({ type: 'STP_GAME_EXIT_REQUEST' }, CFG.parentOrigin || '*');
    document.getElementById('stpg-exit-status').textContent = 'از بازی خارج شدی؛ نتیجهٔ این اجرای ناتمام ذخیره نشد.';
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && paused) setPaused(false); });

  function addDelta(deltas){
    if (!deltas || typeof deltas !== 'object') return;
    const entries = Object.keys(deltas).map(k => [k, Number(deltas[k])]).filter(([, value]) => Number.isFinite(value));
    if (!entries.length) return;
    if (!scoresInitialized) {
      Object.keys(DIMS).forEach(k => { scores[k] = 0; });
      scoresInitialized = true;
    }
    entries.forEach(([k, value]) => { scores[k] = (scores[k] || 0) + value; });
  }
  function logEvent(type, data){
    log.push(Object.assign({ sec: Math.round((Date.now()-t0)/1000), type }, data||{}));
  }
  logEvent('game_start', { schema_version: String(CFG.schema_version || 'legacy') });

  let stepIdx = -1;
  let flowNextNodeId = FLOW_MODE ? String(CFG.flow.start_node_id || '') : '';
  let flowCurrentNode = null;
  let flowEndAfterDialogue = false;
  let flowVisitCount = 0;
  /* گرهٔ choice که منتظر اتمام متن است تا تایمرش شروع شود (عنصر ۱). */
  let flowPendingTimer = null;
  function advanceStep(){
    stepIdx++;
    progressEl.style.width = Math.round((stepIdx / Math.max(1, CFG.steps.length)) * 100) + '%';
    progressEl.setAttribute('aria-valuenow', String(stepIdx));
    if (stepIdx >= CFG.steps.length) { finish(); return; }
    logEvent('step_start', { step_index: stepIdx, step_type: String(CFG.steps[stepIdx].type || 'unknown') });
    runStep(CFG.steps[stepIdx]);
  }
  function next(){
    if (paused) { pendingAdvance = true; return; }
    const canContinue = FLOW_MODE ? !!flowNextNodeId && !flowEndAfterDialogue : stepIdx + 1 < CFG.steps.length;
    if (groupMode && turnAfterAction && canContinue) {
      turnAfterAction = false;
      showTurnHandoff(FLOW_MODE ? advanceFlow : advanceStep);
      return;
    }
    turnAfterAction = false;
    if (FLOW_MODE) {
      if (flowEndAfterDialogue) { flowEndAfterDialogue = false; flowNextNodeId = ''; finish(); return; }
      advanceFlow();
      return;
    }
    advanceStep();
  }

  function advanceFlow(){
    let hops = 0;
    /* محافظِ حلقه: پیش‌تر یک شمارندهٔ **تجمعی** (flowVisitCount) با تعداد
     * گره‌ها مقایسه می‌شد. آن منطق غلط بود: مسیری که در کل نشست بیش از
     * تعداد گره‌ها گام برمی‌داشت (مثل عبور از یک گره در دو نوبت) به‌غلط
     * «حلقه» تشخیص داده می‌شد. حالا در **هر پیمایش** گره‌های دیده‌شده را
     * نگه می‌داریم و فقط عبور دوباره از همان گره در همان پیمایش را حلقه
     * می‌شماریم — که تعریف درست حلقه است. */
    const seenThisRun = Object.create(null);
    while (flowNextNodeId && hops <= CFG.flow.nodes.length) {
      const node = FLOW_NODES[flowNextNodeId];
      if (!node) { flowNextNodeId = ''; activityEl.style.display='block'; activityEl.textContent='مسیر گراف به گرهٔ نامعتبر رسید؛ نتیجه ثبت نشد.'; liveEl.textContent='خطای مسیر'; return; }
      flowVisitCount += 1;
      if (seenThisRun[node.id]) { flowNextNodeId=''; activityEl.style.display='block'; activityEl.textContent='گراف بیش از یک‌بار از یک گره عبور کرد؛ نتیجه ثبت نشد.'; liveEl.textContent='حلقهٔ گراف متوقف شد'; return; }
      seenThisRun[node.id] = true;
      flowCurrentNode = node;
      if (node.type === 'router') {
        const routes = Array.isArray(node.routes) ? node.routes : [];
        const route = routes.find(item => item && item.default !== true && item.when && FLOW_VARIABLES[item.when.var] === item.when.value) || routes.find(item => item && item.default === true);
        if (!route) { flowNextNodeId=''; activityEl.style.display='block'; activityEl.textContent='مسیر پیش‌فرض برای این گره پیدا نشد؛ نتیجه ثبت نشد.'; return; }
        logEvent('router', { node_id: node.id, target_node_id: route.target_node_id });
        flowNextNodeId = String(route.target_node_id || '');
        hops += 1;
        continue;
      }
      stepIdx += 1;
      progressEl.style.width = Math.min(100, Math.round((stepIdx / Math.max(1, CFG.flow.nodes.length)) * 100)) + '%';
      progressEl.setAttribute('aria-valuenow', String(Math.min(stepIdx, CFG.flow.nodes.length)));
      logEvent('node_start', { node_id: node.id, node_type: node.type, visit_index: stepIdx });
      // عناصر ۲، ۳، ۸: صدای ورود، انتقال نرم، و پرترهٔ گره تازه.
      juice('audio', 'node');
      juice('transition');
      juice('renderPortrait', node, Object.assign({}, FLOW_VARIABLES));
      if (node.type === 'dialogue') {
        flowNextNodeId = String(node.next_node_id || '');
        return runDialogue(node);
      }
      if (node.type === 'choice') {
        flowNextNodeId = '';
        const options = (node.choices||[]).map(choice => ({ id:choice.id, label:choice.label_fa, feedback:choice.feedback_fa, target_node_id:choice.target_node_id, effects:choice.effects||[] }));
        /* عنصر ۱: اگر گره تایمر دارد، آن را «در انتظار» می‌گذاریم و پس از
         * اتمام انیمیشن متن prompt شروع می‌کنیم — نه الان. */
        const hasTimer = (node.choices||[]).some(c => c && typeof c.timer_sec === 'number');
        flowPendingTimer = hasTimer ? { node, options } : null;
        const step = { type:'choice', key:node.id, prompt:node.prompt_fa, options };
        if (hasTimer) {
          // متن prompt با تایپ نمایش داده می‌شود؛ تایمر بعد از آن شروع می‌شود.
          activityEl.style.display = 'block';
          renderChoiceWithTypedPrompt(step);
          return;
        }
        return runChoice(step);
      }
      if (node.type === 'quran_card') {
        const anchor = CFG.quran_anchor || {};
        flowNextNodeId = String(node.next_node_id || '');
        logEvent('quran_card_shown', { node_id:node.id });
        /* کارگاه داستان: کارت تک‌پرده‌ای — چهار خط پشت‌سرهم، یک کلیک.
         * backward-compatible: فقط با flag کارگاه. بدون آن، همان چهار پردهٔ
         * امروز می‌ماند تا دانش‌آموزانِ فعلی چیز متفاوتی نبینند. */
        if (workshopPreview) return renderQuranCard(anchor);
        return runDialogue({ type:'dialogue', lines:[
          { speaker:'پیام قرآنی', text:String(anchor.arabic || '') },
          { speaker:'ترجمه', text:String(anchor.translation_fa || '') },
          { speaker:'منبع', text:String(anchor.reference || '') },
          { speaker:'پیوند با موقعیت', text:String(anchor.connection_fa || '') }
        ].filter(line => line.text.trim()) });
      }
      if (node.type === 'reflection') {
        flowNextNodeId = String(node.next_node_id || '');
        return runReflection({ type:'reflection', prompt:(CFG.reflection||{}).prompt_fa || 'دربارهٔ انتخابت فکر کن:' });
      }
      if (node.type === 'ending') {
        flowNextNodeId = '';
        flowEndAfterDialogue = true;
        return runDialogue({ type:'dialogue', lines:[{ speaker:'پایان مسیر', text:String(node.text_fa || '') }] });
      }
      flowNextNodeId = '';
      activityEl.style.display='block';
      activityEl.textContent='نوع گره در runtime پشتیبانی نمی‌شود؛ نتیجه ثبت نشد.';
      liveEl.textContent='گره پشتیبانی‌نشده';
      return;
    }
    flowNextNodeId = '';
    activityEl.style.display='block';
    activityEl.textContent='حلقه یا مسیر بیش از حد طولانی در گراف شناسایی شد؛ نتیجه ثبت نشد.';
    liveEl.textContent='مسیر گراف متوقف شد';
  }

  function runStep(step){
    dialogEl.style.display = 'none';
    activityEl.style.display = 'none';
    activityEl.innerHTML = '';
    const sceneBackground = safeSceneBackground(step.background);
    if (sceneBackground) sceneEl.style.background = sceneBackground;

    switch (step.type) {
      case 'dialogue':    return runDialogue(step);
      case 'choice':       return runChoice(step);
      case 'finder':        return runFinder(step);
      case 'verse_puzzle':   return runVersePuzzle(step);
      case 'reflection':      return runReflection(step);
      case 'quiz':              return runQuiz(step);
      case 'match':               return runMatch(step);
      case 'water_garden': return runWaterGarden(step);
      default:
        activityEl.style.display = 'block';
        activityEl.textContent = 'این مرحله در این نسخه از بازی در دسترس نیست. می‌توانی بازی را دوباره شروع کنی یا از مربی کمک بخواهی.';
        liveEl.textContent = 'مرحله پشتیبانی نمی‌شود؛ بازی به‌صورت خودکار از آن عبور نکرد.';
        break;
    }
  }

  /* ── ۱. گفت‌وگو ─────────────────────────────────────────────── */
  let dlgLines = [], dlgIdx = 0, typer = null;
  function runDialogue(step){
    dlgLines = step.lines || [];
    dlgIdx = 0;
    dialogEl.style.display = 'block';
    renderLine();
  }
  /* «کارگاه داستان» — کارت تک‌پرده‌ای آیه.
   * چرا: امروز هر خط یک کلیک جدا می‌خواهد (چهار پرده). برای مربی‌ای که
   * داستان را مرور می‌کند آزاردهنده است. اینجا هر چهار بخش در یک کارت
   * پشت‌سرهم نشان داده می‌شوند و **یک** کلیک برای عبور کافی است.
   *
   * این تابع هیچ تصمیمی از بازی نمی‌گیرد و هیچ رویدادی را عوض نمی‌کند:
   * فقط نحوهٔ نمایش است. بدون flag کارگاه هرگز صدا زده نمی‌شود.
   * خط‌های خالی حذف می‌شوند تا کارتِ نیمه‌خالی ساخته نشود. */
  function renderQuranCard(anchor){
    const rows = [
      { key:'arabic',        label:'متن آیه',   text:String(anchor.arabic || '') },
      { key:'translation_fa',label:'ترجمه',      text:String(anchor.translation_fa || '') },
      { key:'reference',     label:'منبع',       text:String(anchor.reference || '') },
      { key:'connection_fa', label:'پیام',       text:String(anchor.connection_fa || '') }
    ].filter(row => row.text.trim());
    if (!rows.length) { next(); return; }
    if (typer) { clearInterval(typer); typer = null; }
    dlgLines = [];
    dlgIdx = 0;
    speakerEl.textContent = '';
    dialogEl.style.display = 'block';
    textEl.textContent = '';
    textEl.innerHTML = '';
    const card = document.createElement('div');
    card.className = 'stpq-card';
    rows.forEach(row => {
      const line = document.createElement('p');
      line.className = 'stpq-card-row';
      line.dataset.stpqRow = row.key;
      const label = document.createElement('b');
      label.className = 'stpq-card-label';
      label.textContent = row.label + ': ';
      const body = document.createElement('span');
      body.className = 'stpq-card-text';
      /* متن آیه با dir=rtl و فونت مناسب؛ متن عربی جدا از فارسی */
      if (row.key === 'arabic') { body.setAttribute('dir','rtl'); body.lang = 'ar'; }
      body.textContent = row.text;
      line.appendChild(label);
      line.appendChild(body);
      card.appendChild(line);
    });
    textEl.appendChild(card);
    /* یک کلیک برای عبور — همان دکمهٔ «ادامه» که کاربر می‌شناسد.
     * توجه: متن دکمه دست‌کاری نمی‌شود. اگر عوضش کنیم، renderLine() آن را
     * برنمی‌گرداند و دکمه برای همیشه متنِ کارت آیه را نگه می‌دارد
     * (قاعدهٔ ۱۴: رفع ناقص، باگ تازه است). */
    contBtn.classList.add('ready');
    logEvent('quran_card_compact', { rows: rows.length });
  }
  function renderLine(){
    if (dlgIdx >= dlgLines.length) { next(); return; }
    const ln = dlgLines[dlgIdx];
    speakerEl.textContent = ln.speaker ? ln.speaker + ':' : '';
    textEl.textContent = '';
    contBtn.classList.remove('ready');
    if (typer) clearInterval(typer);
    let ci = 0; const txt = ln.text || '';
    // عنصر ۴: سرعت متن از لایهٔ juice می‌آید (پیش‌فرض ~۳۰ms). اگر لایه نباشد،
    // همان ۲۰ms قدیم می‌ماند تا رفتار قبلی دست‌نخورده بماند.
    const speed = (JUICE && JUICE.DEFAULTS && JUICE.DEFAULTS.typeMs) || 20;
    typer = setInterval(() => {
      ci++; textEl.textContent = txt.slice(0, ci);
      if (ci >= txt.length) { clearInterval(typer); typer = null; finishTyping(); }
    }, speed);
  }
  contBtn.addEventListener('click', () => {
    if (typer) { clearInterval(typer); typer = null; textEl.textContent = dlgLines[dlgIdx].text || ''; finishTyping(); return; }
    dlgIdx++; renderLine();
  });
  /* لحظهٔ «متن تمام شد» — دقیقاً همان‌جایی که تایمر باید شروع شود (عنصر ۱).
   * چرا اینجا و نه در ورود به گره: اگر تایمر از ورود گره شروع شود، بخشی از
   * ۵ ثانیه صرف خواندن متن می‌شود و بازیکن سزاوار زمانِ خواندن نیست. */
  function finishTyping(){
    contBtn.classList.add('ready');
    if (flowPendingTimer && FLOW_MODE) {
      const pending = flowPendingTimer; flowPendingTimer = null;
      juice('startTimer', pending.node, function () { autoSelectDefault(pending); });
    }
  }
  /* اتمام تایمر ⇒ انتخاب گزینهٔ پیش‌فرض به‌جای سقوط پنهان (قرارداد صریح). */
  function autoSelectDefault(pending){
    const node = pending && pending.node;
    const defId = node && node.default_choice_id;
    if (!defId) return;   // validator باید جلوی این را گرفته باشد؛ اینجا سکوت می‌کنیم
    /* نکته: به‌جای تکیه بر ترتیبِ دکمه‌ها، خودِ دکمه را با data-i پیدا
     * می‌کنیم. ترتیب DOM هرگز قرارداد نیست. */
    const idx = (pending.options || []).findIndex(o => String(o.id) === String(defId));
    if (idx < 0) return;
    let target = null;
    activityEl.querySelectorAll('.stpg-choice').forEach(btn => {
      if (String(btn.dataset.i) === String(idx)) target = btn;
    });
    if (!target) return;
    logEvent('timer_autoselect', { node_id: node.id, choice_id: String(defId) });
    logEvent('timer_autoselect_applied', { node_id: node.id, index: idx });
    // .click() در همهٔ محیط‌ها موجود نیست؛ به listener مستقیم تکیه می‌کنیم.
    if (typeof target.click === 'function') { target.click(); return; }
    const handlers = target._listeners && target._listeners.click;
    if (handlers) handlers.forEach(fn => fn({ target: target }));
  }

  /* ── ۲. انتخاب/تصمیمِ اخلاقی ────────────────────────────────── */
  /* گرهٔ choice با تایمر: prompt اول حرف‌به‌حرف نوشته می‌شود، بعد تایمر
   * شروع می‌شود. این تابع فقط ظرف را می‌سازد؛ تایمر در finishTyping راه
   * می‌افتد تا زمانِ خواندن از زمانِ تصمیم جدا بماند. */
  let choiceTyper = null;
  function renderChoiceWithTypedPrompt(step){
    const opts = step.options || [];
    activityEl.innerHTML = `
      <p class="stpg-prompt" id="stpj-prompt"></p>
      <div class="stpg-choices">${opts.map((o,i)=>`<button class="stpg-btn stpg-choice" data-i="${i}">${escapeHtml(o.label||'')}</button>`).join('')}</div>
      <p class="stpg-feedback" id="stpg-choice-fb" style="display:none"></p>
    `;
    const pEl = document.getElementById('stpj-prompt');
    const txt = String(step.prompt || '');
    const speed = (JUICE && JUICE.DEFAULTS && JUICE.DEFAULTS.typeMs) || 20;
    let ci = 0;
    if (choiceTyper) clearInterval(choiceTyper);
    if (!txt) { onPromptTyped(step); return; }
    choiceTyper = setInterval(() => {
      ci++; pEl.textContent = txt.slice(0, ci);
      if (ci >= txt.length) { clearInterval(choiceTyper); choiceTyper = null; onPromptTyped(step); }
    }, speed);
  }
  function onPromptTyped(step){
    wireChoiceButtons(step);
    if (flowPendingTimer) {
      const pending = flowPendingTimer; flowPendingTimer = null;
      juice('startTimer', pending.node, function () { autoSelectDefault(pending); });
    }
  }
  function runChoice(step){
    activityEl.style.display = 'block';
    const opts = step.options || [];
    activityEl.innerHTML = `
      <p class="stpg-prompt">${escapeHtml(step.prompt||'')}</p>
      <div class="stpg-choices">${opts.map((o,i)=>`<button class="stpg-btn stpg-choice" data-i="${i}">${escapeHtml(o.label||'')}</button>`).join('')}</div>
      <p class="stpg-feedback" id="stpg-choice-fb" style="display:none"></p>
    `;
    wireChoiceButtons(step);
  }
  /* منطق مشترک کلیک روی گزینه — هم مسیر عادی و هم مسیر تایمری از این
   * استفاده می‌کنند تا رفتار هرگز دو شاخه‌ای و ناهماهنگ نشود. */
  function wireChoiceButtons(step){
    const opts = step.options || [];
    activityEl.querySelectorAll('.stpg-choice').forEach(btn => {
      btn.addEventListener('click', () => {
        // عنصر ۱: با انتخاب دستی، تایمر باید فوراً بایستد.
        juice('stopTimer');
        const o = opts[Number(btn.dataset.i)];
        addDelta(o.deltas);
        const optionId = String(o.id || ('option-' + (Number(btn.dataset.i) + 1)));
        decisions[step.key || ('step'+stepIdx)] = optionId;
        if (FLOW_MODE && flowCurrentNode && flowCurrentNode.type === 'choice') {
          flowNextNodeId = String(o.target_node_id || '');
          (o.effects || []).forEach(effect => {
            if (effect && effect.op === 'set' && Object.prototype.hasOwnProperty.call(FLOW_VARIABLES, effect.var)) FLOW_VARIABLES[effect.var] = effect.value;
          });
        }
        logEvent('choice', { step_key: step.key || ('step'+stepIdx), option_id: optionId });
        // عنصر ۲: صدای کلیک انتخاب.
        juice('audio', 'click');
        // قلابِ فقط‌خواندنی برای نمایشِ زندهٔ متغیرها (HUD).
        // توجه: متغیرهای ۱٫۲ هنوز جایی ذخیره نمی‌شوند؛ این رویداد فقط برای
        // پیش‌نمایش/بازبینی است و در payloadِ ارسالی هیچ نقشی ندارد.
        if (FLOW_MODE && typeof window.dispatchEvent === 'function' && typeof window.CustomEvent === 'function') {
          try {
            window.dispatchEvent(new window.CustomEvent('stp:flow-state', { detail: {
              variables: Object.assign({}, FLOW_VARIABLES),
              decisions: Object.assign({}, decisions),
              node_id: flowCurrentNode ? String(flowCurrentNode.id || '') : '',
              node: flowCurrentNode || null,
              auto: !!step._auto,
            } }));
          } catch (e) { /* نمایش نباید هرگز بازی را بشکند */ }
        }
        activityEl.querySelectorAll('.stpg-choice').forEach(b=>b.disabled=true);
        const fb = document.getElementById('stpg-choice-fb');
        if (o.feedback) { fb.style.display='block'; fb.textContent = o.feedback; }
        turnAfterAction = true;
        schedule(next, o.feedback ? 1600 : 500);
      });
    });
  }

  /* ── ۳. پیداکردنِ آیتمِ درست (Finder) ───────────────────────── */
  function runFinder(step){
    activityEl.style.display = 'block';
    const items = step.items || [];
    activityEl.innerHTML = `
      <p class="stpg-prompt">${escapeHtml(step.prompt||'')}</p>
      <div class="stpg-finder-canvas" id="stpg-finder-canvas"></div>
      <p class="stpg-hint" id="stpg-finder-hint">${escapeHtml(step.hint||'')}</p>
    `;
    const canvas = document.getElementById('stpg-finder-canvas');
    items.forEach((item, i) => {
      const el = document.createElement('div');
      el.className = 'stpg-finder-item';
      el.textContent = item.emoji || '❓';
      el.style.left = (item.x||50) + '%';
      el.style.top  = (item.y||50) + '%';
      const onHit = () => {
        if (item.correct) {
          el.classList.add('stpg-removed');
          logEvent('finder_found');
          turnAfterAction = true;
          schedule(next, 350);
        } else {
          el.classList.add('stpg-shake');
          document.getElementById('stpg-finder-hint').textContent = step.wrong_hint || 'این نبود، دوباره بگرد…';
          schedule(()=>el.classList.remove('stpg-shake'), 400);
        }
      };
      el.setAttribute('role', 'button');
      el.setAttribute('tabindex', '0');
      el.addEventListener('click', onHit);
      el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onHit(); } });
      canvas.appendChild(el);
    });
  }

  /* ── ۴. پازلِ آیه (پرکردنِ جای‌خالی) ────────────────────────── */
  function runVersePuzzle(step){
    activityEl.style.display = 'block';
    const fixed  = step.fixed_parts || [];
    const blanks = step.blanks || [];
    const wordBank = step.options || blanks.map(b=>b.answer);
    let filled = 0, selected = null;
    activityEl.innerHTML = `
      <p class="stpg-prompt">${escapeHtml(step.prompt||'کلماتِ گم‌شده‌ی آیه را سرِ جایشان بگذار:')}</p>
      <div class="stpg-verse" id="stpg-verse" dir="rtl"></div>
      <div class="stpg-word-bank" id="stpg-word-bank"></div>
    `;
    const verseEl = document.getElementById('stpg-verse');
    verseEl.innerHTML =
      fixed.map(t=>`<span class="stpg-word-fixed">${escapeHtml(t)}</span>`).join(' ') + ' ' +
      blanks.map((b,i)=>`<span class="stpg-word-blank" data-i="${i}" data-ans="${escapeHtml(b.answer)}">${'…'.repeat(3)}</span>`).join(' ');
    const bankEl = document.getElementById('stpg-word-bank');
    bankEl.innerHTML = wordBank.map(w=>`<button class="stpg-btn stpg-word-opt" data-w="${escapeHtml(w)}">${escapeHtml(w)}</button>`).join('');
    bankEl.querySelectorAll('.stpg-word-opt').forEach(btn=>{
      btn.addEventListener('click', ()=>{
        selected = btn.dataset.w;
        bankEl.querySelectorAll('.stpg-word-opt').forEach(b=>b.classList.remove('stpg-selected'));
        btn.classList.add('stpg-selected');
      });
    });
    verseEl.querySelectorAll('.stpg-word-blank').forEach(span=>{
      span.addEventListener('click', ()=>{
        if (!selected || span.classList.contains('stpg-filled')) return;
        if (selected === span.dataset.ans) {
          span.textContent = selected; span.classList.add('stpg-filled');
          filled++;
          bankEl.querySelectorAll('.stpg-word-opt').forEach(b=>{ if (b.dataset.w===selected) b.style.display='none'; });
          selected = null;
          if (filled >= blanks.length) { logEvent('verse_puzzle_done'); turnAfterAction = true; schedule(next, 900); }
          else if (groupMode) showTurnHandoff(() => { const option = bankEl.querySelector('.stpg-word-opt:not([style*="display: none"])'); if (option) option.focus(); });
        } else {
          span.classList.add('stpg-shake');
          schedule(()=>span.classList.remove('stpg-shake'), 400);
        }
      });
    });
  }

  /* ── ۵. تأملِ پایانی (سؤالی که برای مربی نوشته می‌شود) ───────── */
  function runReflection(step){
    activityEl.style.display = 'block';
    if (groupMode) {
      activityEl.innerHTML = `
        <p class="stpg-prompt">${escapeHtml(step.prompt||'دربارهٔ راهی که پیدا کردید گفت‌وگو کنید:')}</p>
        <p class="stpg-hint">در پیش‌نمایش نوبتی، نوشتهٔ شخصی جمع یا ارسال نمی‌شود. می‌توانید فقط با هم گفت‌وگو کنید.</p>
        <button type="button" class="stpg-btn" id="stpg-group-reflection-done">پایان گفت‌وگو و ادامه</button>
      `;
      document.getElementById('stpg-group-reflection-done').addEventListener('click', () => {
        finalReflection = ''; mentorQuestion = '';
        logEvent('group_debrief_complete');
        turnAfterAction = true;
        next();
      });
      return;
    }
    const minWords = step.min_words || 3;
    activityEl.innerHTML = `
      <p class="stpg-prompt">${escapeHtml(step.prompt||'یک سؤال یا فکرت را برای مربی بنویس:')}</p>
      <textarea class="stpg-textarea" id="stpg-reflect-ta" rows="3"></textarea>
      <p class="stpg-hint" id="stpg-reflect-hint">۰ کلمه / حداقل ${minWords}</p>
      <p class="stpg-hint">نوشتن اختیاری است. متن فقط اگر در پایان «ارسال نتیجه و پاسخ تأمل» را انتخاب کنی برای مربی فرستاده می‌شود؛ اطلاعات شخصی ننویس.</p>
      <button class="stpg-btn" id="stpg-reflect-btn" disabled>ادامه ›</button>
      <button type="button" class="stpg-replay" id="stpg-reflect-skip">عبور بدون نوشتن</button>
    `;
    const ta = document.getElementById('stpg-reflect-ta');
    const btn = document.getElementById('stpg-reflect-btn');
    ta.addEventListener('input', ()=>{
      const words = ta.value.trim().split(/\s+/).filter(Boolean).length;
      document.getElementById('stpg-reflect-hint').textContent = words + ' کلمه / حداقل ' + minWords;
      btn.disabled = words < minWords;
    });
    btn.addEventListener('click', ()=>{
      if (step.key === 'mentor_question') mentorQuestion = ta.value.trim();
      else finalReflection = ta.value.trim();
      next();
    });
    document.getElementById('stpg-reflect-skip').addEventListener('click', ()=>{
      if (step.key === 'mentor_question') mentorQuestion = '';
      else finalReflection = '';
      next();
    });
  }

  /* ── ۶. آزمونِ دانستنی (تک‌پاسخِ درست) ──────────────────────── */
  function runQuiz(step){
    activityEl.style.display = 'block';
    const opts = step.options || [];
    activityEl.innerHTML = `
      <p class="stpg-prompt">${escapeHtml(step.prompt||'')}</p>
      <div class="stpg-choices">${opts.map((o,i)=>`<button class="stpg-btn stpg-choice" data-i="${i}">${escapeHtml(o.label||'')}</button>`).join('')}</div>
      <p class="stpg-feedback" id="stpg-quiz-fb" style="display:none"></p>
    `;
    activityEl.querySelectorAll('.stpg-choice').forEach(btn => {
      btn.addEventListener('click', () => {
        const o = opts[Number(btn.dataset.i)];
        const fb = document.getElementById('stpg-quiz-fb');
        const optionId = String(o.id || ('option-' + (Number(btn.dataset.i) + 1)));
        logEvent('choice', { step_key: step.key || ('step'+stepIdx), option_id: optionId });
        fb.style.display = 'block';
        fb.setAttribute('aria-live', 'polite');
        if (o.correct) {
          activityEl.querySelectorAll('.stpg-choice').forEach(b=>b.disabled=true);
          btn.classList.add('stpg-choice--selected');
          fb.textContent = step.explanation || 'این مسیر را پیدا کردی؛ اگر دوست داری، نتیجه را هم ببین.';
          turnAfterAction = true;
          schedule(next, 1100);
        } else {
          fb.textContent = o.feedback || step.try_again || 'این راه هم چیزی به ما یاد داد؛ یک گزینهٔ دیگر را هم امتحان کن.';
          liveEl.textContent = fb.textContent;
        }
      });
    });
  }

  /* ── ۷. جورکردن (تشخیصِ زوج‌های درست) ──────────────────────── */
  function runMatch(step){
    activityEl.style.display = 'block';
    const pairs = step.pairs || [];
    const lefts  = pairs.map((p,i)=>({ i, text: p.left }));
    const rights = pairs.map((p,i)=>({ i, text: p.right }));
    // به‌هم‌ریختنِ ستونِ راست تا حفظِ ترتیب، بازی را بی‌معنا نکند
    for (let i = rights.length-1; i>0; i--){ const j = Math.floor(Math.random()*(i+1)); [rights[i],rights[j]]=[rights[j],rights[i]]; }
    activityEl.innerHTML = `
      <p class="stpg-prompt">${escapeHtml(step.prompt||'زوج‌های درست را به‌هم وصل کن:')}</p>
      <div class="stpg-match-cols" style="display:flex;gap:10px">
        <div class="stpg-match-col" id="stpg-match-left" style="flex:1"></div>
        <div class="stpg-match-col" id="stpg-match-right" style="flex:1"></div>
      </div>
    `;
    const leftCol = document.getElementById('stpg-match-left');
    const rightCol = document.getElementById('stpg-match-right');
    let selectedLeft = null, solved = 0;
    lefts.forEach(l => {
      const b = document.createElement('button');
      b.className = 'stpg-btn stpg-match-item'; b.textContent = l.text; b.dataset.i = l.i;
      b.addEventListener('click', () => {
        leftCol.querySelectorAll('button').forEach(x=>x.classList.remove('stpg-selected'));
        b.classList.add('stpg-selected'); selectedLeft = l.i;
      });
      leftCol.appendChild(b);
    });
    rights.forEach(r => {
      const b = document.createElement('button');
      b.className = 'stpg-btn stpg-match-item'; b.textContent = r.text; b.dataset.i = r.i;
      b.addEventListener('click', () => {
        if (selectedLeft === null || b.disabled) return;
        if (selectedLeft === r.i) {
          b.disabled = true; b.style.background = '#2e7d32';
          leftCol.querySelector('[data-i="'+selectedLeft+'"]').disabled = true;
          leftCol.querySelector('[data-i="'+selectedLeft+'"]').style.background = '#2e7d32';
          solved++; selectedLeft = null; logEvent('match_found');
          if (solved >= pairs.length) { turnAfterAction = true; schedule(next, 700); }
          else if (groupMode) showTurnHandoff(() => { const nextPair = leftCol.querySelector('button:not(:disabled)'); if (nextPair) nextPair.focus(); });
        } else {
          liveEl.textContent = 'هنوز جفت نشده؛ می‌توانی دوباره تلاش کنی.';
          b.classList.add('stpg-shake'); schedule(()=>b.classList.remove('stpg-shake'), 400);
        }
      });
      rightCol.appendChild(b);
    });
  }

  /* ── پازل محیطیِ چشمه: مقصدهای واقعیِ صحنه با لمس تغییر می‌کنند ─── */
  function runWaterGarden(step){
    const targets = Array.isArray(step.targets) ? step.targets.slice(0,3) : [];
    const total = Math.max(3, Math.min(8, Number(step.total_drops) || 5));
    const targetKeys = targets.map(target => String(target && target.key || '').toLowerCase());
    if (targets.length !== 3 || targetKeys.some(key => !/^[a-z0-9_-]{1,80}$/.test(key)) || new Set(targetKeys).size !== 3 || targets.some(target => !target || !String(target.label || '').trim())) { activityEl.style.display='block'; activityEl.textContent='این نقشه کامل نیست؛ از مربی بخواهید بسته را بررسی کند.'; return; }
    let remaining = total;
    const allocations = targets.map(() => 0);
    activityEl.style.display='block';
    activityEl.innerHTML = `
      <section class="stpg-water-game" aria-labelledby="stpg-water-title">
        <div class="stpg-water-intro"><span class="stpg-kicker">مأموریت چشمه</span><h2 id="stpg-water-title">${escapeHtml(step.prompt || 'قطره‌ها را میان سه نیاز تقسیم کن.')}</h2><p>هر قطره را با انتخاب یک مقصد جابه‌جا کن. لازم نیست همه‌چیز یک‌باره حل شود.</p></div>
        <div class="stpg-water-map" aria-label="نقشهٔ باغچه، پرنده‌ها و جوی آب">
          <svg class="stpg-water-landscape" viewBox="0 0 600 210" role="img" aria-label="جوی باریک از چشمه به باغچه می‌رسد">
            <path class="stpg-hill" d="M0 125 Q100 42 210 112 T410 95 T600 90 V210 H0Z"/><path class="stpg-stream" d="M-10 166 C120 130 155 182 260 151 S430 130 610 174"/>
            <circle cx="70" cy="80" r="23" class="stpg-sun"/><path class="stpg-cloud" d="M370 58c4-18 33-21 43-4 15-8 33 5 28 20h-67c-12-2-14-13-4-16z"/>
            <path class="stpg-hill-line" d="M0 137Q105 62 205 126T410 110T600 105" fill="none"/>
          </svg>
          <div class="stpg-reservoir" aria-label="قطره‌های باقی‌مانده"><span aria-hidden="true">💧</span><strong id="stpg-water-remaining">${remaining}</strong><small>قطره مانده</small></div>
          <div class="stpg-water-targets" id="stpg-water-targets"></div>
        </div>
        <div class="stpg-water-footer"><p id="stpg-water-feedback" class="stpg-water-feedback" aria-live="polite">هنوز ${remaining} قطره برای تقسیم داریم.</p><button type="button" class="stpg-btn stpg-water-finish" id="stpg-water-finish" disabled>پایان تقسیم</button></div>
      </section>`;
    const targetsEl = document.getElementById('stpg-water-targets');
    function focusWaterControl(){
      const control = targetsEl.querySelector('.stpg-drop-add:not(:disabled)') || document.getElementById('stpg-water-finish');
      if (control) control.focus();
    }
    function render(){
      document.getElementById('stpg-water-remaining').textContent = String(remaining);
      targetsEl.innerHTML = targets.map((target, i) => `
        <div class="stpg-water-target stpg-water-target--${i+1}">
          <div class="stpg-water-target-art" aria-hidden="true">${escapeHtml(target.icon || ['🌱','🐦','💧'][i])}</div>
          <strong>${escapeHtml(target.label || ['نهال‌ها','پرنده‌ها','جوی آب'][i])}</strong>
          <span class="stpg-water-count" id="stpg-water-count-${i}" aria-label="${allocations[i]} قطره">${allocations[i]}</span>
          <span class="stpg-target-drops" aria-hidden="true">${'💧'.repeat(Math.min(allocations[i], 8))}</span>
          <div class="stpg-water-actions"><button type="button" class="stpg-drop-add" data-target="${i}" aria-label="یک قطره به ${escapeHtml(target.label || 'این مقصد')} بده" ${remaining<1?'disabled':''}>+ یک قطره</button><button type="button" class="stpg-drop-remove" data-target="${i}" aria-label="یک قطره از ${escapeHtml(target.label || 'این مقصد')} بردار" ${allocations[i]<1?'disabled':''}>− برداشتن</button></div>
        </div>`).join('');
      const ready = remaining === 0 && allocations.every(n => n > 0);
      const finish = document.getElementById('stpg-water-finish');
      finish.disabled = !ready;
      targetsEl.querySelectorAll('.stpg-drop-add').forEach(btn => btn.addEventListener('click', () => {
        const i=Number(btn.dataset.target); if (remaining<1 || !targets[i]) return;
        allocations[i]++; remaining--; logEvent('interaction', { step_key: step.key || ('step'+stepIdx), target_id: String(targets[i].key || ('target-'+(i+1))), action: 'add_drop' });
        render();
        const area=document.getElementById('stpg-water-feedback'); area.textContent=remaining ? `یک قطره به ${targets[i].label} رسید؛ ${remaining} قطره مانده.` : 'همهٔ قطره‌ها تقسیم شدند؛ هر سه مقصد سهمی دارند.';
        if (groupMode) showTurnHandoff(focusWaterControl);
      }));
      targetsEl.querySelectorAll('.stpg-drop-remove').forEach(btn => btn.addEventListener('click', () => {
        const i=Number(btn.dataset.target); if (allocations[i]<1) return;
        allocations[i]--; remaining++; logEvent('interaction', { step_key: step.key || ('step'+stepIdx), target_id: String(targets[i].key || ('target-'+(i+1))), action: 'move_drop_back' });
        render(); document.getElementById('stpg-water-feedback').textContent='می‌توانی سهم‌ها را جابه‌جا کنی؛ نقشه هنوز تغییرپذیر است.';
        if (groupMode) showTurnHandoff(focusWaterControl);
      }));
      targetsEl.querySelectorAll('.stpg-water-count').forEach((el,i)=>{ el.textContent=String(allocations[i]); el.setAttribute('aria-label', `${allocations[i]} قطره`); });
      targetsEl.querySelectorAll('.stpg-water-target').forEach((el,i)=>{ el.dataset.drops=String(allocations[i]); });
      document.querySelector('.stpg-water-map').dataset.ready = ready ? 'true' : 'false';
    }
    render();
    document.getElementById('stpg-water-finish').addEventListener('click', () => {
      if (remaining !== 0 || !allocations.every(n => n > 0)) return;
      logEvent('interaction_complete', { step_key: step.key || ('step'+stepIdx) });
      document.getElementById('stpg-water-feedback').textContent = step.complete_feedback || 'جوی دوباره راه افتاد؛ گروه می‌تواند فردا نیازها را دوباره ببیند.';
      document.getElementById('stpg-water-finish').disabled = true;
      turnAfterAction = true;
      schedule(next, 950);
    });
  }

  /* ── پایانِ بازی + ارسال به مربی ────────────────────────────── */
  function finish(){
    logEvent('game_complete');
    if (FLOW_MODE) { progressEl.style.width='100%'; progressEl.setAttribute('aria-valuenow',String(CFG.flow.nodes.length)); }
    dialogEl.style.display = 'none';
    activityEl.style.display = 'block';
    if (groupMode) {
      activityEl.innerHTML = `
        <div class="stpg-ending">
          <div class="stpg-ending-orb" aria-hidden="true">🌿</div>
          <p class="stpg-ending-title">${escapeHtml(CFG.title || CFG.title_fa || 'داستان شما')} — پایان</p>
          <p class="stpg-ending-copy">از گفت‌وگو و تصمیم‌های گروهی‌تان ممنونیم. در این پیش‌نمایش هیچ نام، نوشته، امتیاز یا نتیجه‌ای ذخیره یا ارسال نمی‌شود.</p>
          <button type="button" class="stpg-btn" id="stpg-replay">شروع دوباره</button>
        </div>`;
      document.getElementById('stpg-replay').addEventListener('click', () => window.location.reload());
      return;
    }
    const includesReflection = !!(finalReflection || mentorQuestion);
    activityEl.innerHTML = `
      <div class="stpg-ending">
        <div class="stpg-ending-orb" aria-hidden="true">🌿</div>
        <p class="stpg-ending-title">${escapeHtml(CFG.title || CFG.title_fa || 'داستان شما')} — پایان</p>
        <p class="stpg-ending-copy">${FLOW_MODE ? 'هر انتخاب مسیری را در داستان باز کرد. دربارهٔ چیزی که آموختی و رفتاری که می‌توانی در زندگی روزمره به کار ببری فکر کن.' : 'هر انتخاب، راهی برای دیدنِ نیازهای مختلف بود. برنامه می‌تواند با دیدنِ وضعیت فردا دوباره تغییر کند.'}</p>
        <button class="stpg-btn" id="stpg-send-btn">${includesReflection ? 'ارسال نتیجه و پاسخ تأمل به مربی' : 'ارسال نتیجهٔ بازی (بدون نوشتهٔ بازتاب)'}</button>
        <p class="stpg-hint" id="stpg-send-status"></p>
        <button type="button" class="stpg-replay" id="stpg-replay">شروع دوباره</button>
      </div>
    `;
    document.getElementById('stpg-send-btn').addEventListener('click', sendResults);
    document.getElementById('stpg-replay').addEventListener('click', () => window.location.reload());
  }

  function sendResults(){
    const statusEl = document.getElementById('stpg-send-status');
    if (sending) return;
    if (!pendingPayload) pendingPayload = {
      session: {
        skill_id: CFG.skill_id || 0,
        lesson_id: CFG.lesson_id || 0,
        date: new Date().toISOString(),
        duration_sec: Math.round((Date.now()-t0)/1000),
        completed: true,
      },
      idempotency_key: idempotencyKey,
      scores: scores,
      decisions: decisions,
      reflections: { final_reflection: finalReflection, mentor_question: mentorQuestion },
      events: log,
    };
    const api = window.STP_API || {};
    if (!api.url) {
      statusEl.textContent = 'در حالتِ پیش‌نمایش — نتیجه ذخیره نمی‌شود.';
      return;
    }
    sending = true;
    const sendBtn = document.getElementById('stpg-send-btn');
    sendBtn.disabled = true;
    statusEl.textContent = 'در حالِ ارسال…';
    fetch(api.url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': api.nonce || '' },
      body: JSON.stringify(pendingPayload),
    }).then(async r => {
      const data = await r.json().catch(() => ({}));
      if (!r.ok || data.ok !== true) throw new Error(data.message || 'save_failed');
      return data;
    }).then(() => {
      statusEl.textContent = '✅ برای مربی‌ات ارسال شد!';
      sendBtn.textContent = 'نتیجه ثبت شد';
      try { sessionStorage.removeItem(sessionStorageKey); } catch (e) {}
    }).catch(() => {
      sending = false;
      sendBtn.disabled = false;
      sendBtn.textContent = 'تلاش دوباره برای ثبت نتیجه';
      statusEl.textContent = '⚠️ ارسال ناموفق بود؛ دوباره امتحان کن.';
    });
  }

  function escapeHtml(s){
    /* در iframeِ srcdoc، entityِ دارای apostrophe دوباره decode می‌شود و
     * متن JavaScript را می‌شکند؛ آن را بدون literalِ &#39; تولید کن. */
    const apos = String.fromCharCode(38) + '#39;';
    return String(s==null?'':s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":apos}[c]));
  }

  function safeSceneBackground(value){
    const bg = String(value || '').trim();
    const literal = /^(?:#[0-9a-f]{3,8}|[a-z]{3,20}|(?:rgb|rgba|hsl|hsla)\([\d\s.,%+-]+\))$/i;
    const gradient = /^linear-gradient\(\s*(?:\d{1,3}deg\s*,\s*)?(?:#[0-9a-f]{3,8}|[a-z]{3,20})(?:\s+\d{1,3}%?)?(?:\s*,\s*(?:#[0-9a-f]{3,8}|[a-z]{3,20})(?:\s+\d{1,3}%?)?){1,3}\s*\)$/i;
    return literal.test(bg) || gradient.test(bg) ? bg : '';
  }

  /* شروع */
  window.addEventListener('message', function(e){
    if (!e || e.source !== window.parent) return;
    const d = e.data || {};
    if (d.type === 'STP_CONFIG') {
      let expected = window.location.origin;
      try { if (document.referrer) expected = new URL(document.referrer).origin; } catch (_) {}
      if (e.origin !== (d.parentOrigin || expected) && e.origin !== window.location.origin && e.origin !== 'null') return;
      window.STP_API = { url: d.url, nonce: d.nonce, userName: d.userName || '' };
      return;
    }
    /* ── کارگاه داستان: پرش به یک صحنهٔ مشخص ─────────────────────────────
     * چرا: مربی ممکن است «پردهٔ آخر» را ویرایش کند و نخواهد پنج پردهٔ قبلی
     * را یکی‌یکی رد کند. کارگاه با postMessage می‌گوید «برو به گرهٔ X» و
     * صحنه **بی‌درنگ** عوض می‌شود، بدون بازسازی srcdoc (که حالت را از صفر
     * می‌کرد و کند بود).
     *
     * 🔒 قید امنیتی (نقض‌نشدنی): این شاخه **فقط** وقتی فعال است که
     * `STP_WORKSHOP_PREVIEW` صریحاً ست شده باشد. بدون آن، هیچ پیامی — از
     * هیچ مبدأیی — نمی‌تواند داستانِ یک دانش‌آموز واقعی را بپرد.
     * بازگشت به رفتار امروز: مو‌به‌مو. */
    if (d.type === 'STP_JUMP_TO_NODE') {
      if (!workshopPreview) return;
      if (!FLOW_MODE) return;
      const targetId = String(d.nodeId || '');
      if (!targetId || !FLOW_NODES[targetId]) return;
      /* پاک‌سازی وضعیت نیمه‌کارهٔ صحنهٔ فعلی: تایپ متن، تایپ prompt، و
       * تایمر معلق انتخاب. بدون این، تایپِ قبلی روی صحنهٔ تازه ادامه
       * می‌یافت و متن دو صحنه قاطی می‌شد. */
      if (typer) { clearInterval(typer); typer = null; }
      if (choiceTyper) { clearInterval(choiceTyper); choiceTyper = null; }
      flowPendingTimer = null;
      if (paused) { paused = false; pauseBtn.disabled = false; }
      pendingAdvance = false;
      /* پرش: از گرهٔ خواسته‌شده شروع کن. `advanceFlow` خودش گره را از
       * FLOW_NODES برمی‌دارد و همهٔ انواع (dialogue/choice/quran_card/…)
       * را با همان مسیر عادی رندر می‌کند — پس هیچ منطق تازه‌ای لازم نیست. */
      flowNextNodeId = targetId;
      flowEndAfterDialogue = false;
      flowCurrentNode = null;
      logEvent('workshop_preview_jump', { node_id: targetId });
      advanceFlow();
      return;
    }
  }, false);
  function startRuntime(){
    /* کارگاه داستان: اجرای بی‌درنگ، بدون پنل شروع و بدون کلیک.
     * چرا پیش از بررسی localPreview: کارگاه می‌خواهد داستان فوراً دیده شود.
     * این شاخه فقط وقتی وارد می‌شود که flag کارگاه صریحاً ست شده باشد. */
    if (workshopPreview) {
      previewPanel.hidden = true;
      groupMode = false;
      pauseBtn.disabled = false;
      updateTurnIndicator();
      logEvent('workshop_preview_start', {});
      next();
      return;
    }
    if (localPreview) {
      previewPanel.hidden = false;
      pauseBtn.disabled = true;
      document.getElementById('stpg-preview-start').focus();
      return;
    }
    next();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startRuntime);
  } else {
    startRuntime();
  }
})();
