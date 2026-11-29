/* ─────────────────────────────────────────────────────────────────────────
 * کارگاه داستان — لایهٔ سادهٔ تولید روی همان معماری موجود.
 *
 * اصل حاکم (قاعدهٔ ۱۷ — تصمیم مالک):
 *   «ساده‌سازی پیش‌فرض، اختیار کامل در صورت نیاز.»
 *   هر بخش در حالت پیش‌فرض ساده و خودکار است، ولی هر بخش را می‌توان باز
 *   کرد و ویرایش کرد — هیچ‌چیز قفل نیست، فقط پنهان.
 *
 * قیدهای نقض‌نشدنی این فایل:
 *   ۱. هیچ فیلدی از بستهٔ ۱٫۲ دور ریخته نمی‌شود. کارگاه روی **همان شئ**
 *      ویرایش می‌کند؛ فقط فیلدهایی را که مربی دید و عوض کرد می‌نویسد.
 *   ۲. کارگاه فقط قالب‌های **بدون** router و **بدون** variables را می‌پذیرد.
 *      اگر درس router/variables داشته باشد، کارگاه نمایش داده نمی‌شود.
 *   ۳. مسیر ذخیره یکی است: stp_creator_save_branching_game (بدون تغییر سرور).
 *   ۴. هیچ واژهٔ فنی (schema، گره، router، JSON) به مربی نشان داده نمی‌شود.
 *
 * این فایل هیچ وابستگی‌ای به ویرایشگر گراف ندارد و ویرایشگر گراف هیچ
 * وابستگی‌ای به این فایل ندارد. هر دو مستقل روی یک بسته کار می‌کنند.
 * ───────────────────────────────────────────────────────────────────────── */
(function () {
  'use strict';

  /* ── ابزارهای کوچک ─────────────────────────────────────────────────── */
  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
    });
  }
  function text(value) { return String(value == null ? '' : value); }
  function linesToText(lines) {
    return (Array.isArray(lines) ? lines : []).map(function (line) {
      return text(line && line.text);
    }).join('\n');
  }
  /* متن چندخطی → خط‌های گفت‌وگو. گوینده از خط اصلی حفظ می‌شود تا کارگاه
     چیزی را که نمی‌فهمد از دست ندهد (مثلاً «راوی» یا «مربی»). */
  function textToLines(value, previous) {
    var keep = Array.isArray(previous) ? previous : [];
    var speakers = keep.map(function (line) { return text(line && line.speaker); });
    var fallbackSpeaker = speakers.length ? speakers[0] : 'راوی';
    return text(value).split('\n').map(function (part, index) {
      return {
        speaker: speakers[index] !== undefined ? speakers[index] : fallbackSpeaker,
        text: part.trim()
      };
    }).filter(function (line) { return line.text !== ''; });
  }

  /* ── جای‌نگهدارهای آیه ──────────────────────────────────────────────────
     این‌ها **همان** مقادیری هستند که قالب‌های سرور می‌سازند
     (class-stp-game-templates.php: anchor_placeholder). کارگاه آن‌ها را
     خودکار می‌گذارد تا مربی هرگز متن عربی از خودش ننویسد. */
  var ANCHOR_PLACEHOLDERS = {
    arabic: '[متن عربی آیه پس از بررسی منبع معتبر درج شود]',
    translation_fa: '[ترجمهٔ معتبر فارسی پس از بررسی انسانی درج شود]',
    reference: '[نام سوره و شمارهٔ آیه پس از تطبیق با منبع معتبر درج شود]'
  };

  /* ── قالب خالی کارگاه ──────────────────────────────────────────────────
     فقط وقتی درس هیچ بستهٔ ۱٫۲ نداشته باشد ساخته می‌شود.
     این تابع **جایگزین** makeDefaultPackage در ویرایشگر گراف نیست؛
     آن دست‌نخورده است. کارگاه شکل داستانی خودش را می‌سازد. */
  function workshopDraftPackage() {
    return {
      schema_version: 'stp-game-package-1.2',
      title_fa: 'داستان تازه',
      lesson_title_fa: '',
      age_group: '7-9',
      ethical_concept_fa: '',
      behavioral_outcome_fa: '',
      review_status: 'human_review_required',
      quran_anchor: {
        arabic: ANCHOR_PLACEHOLDERS.arabic,
        translation_fa: ANCHOR_PLACEHOLDERS.translation_fa,
        reference: ANCHOR_PLACEHOLDERS.reference,
        connection_fa: '',
        review_status: 'human_review_required'
      },
      flow: {
        start_node_id: 'intro',
        variables: [],
        nodes: [
          { id: 'intro', type: 'dialogue', lines: [{ speaker: 'راوی', text: '' }], next_node_id: 'first_choice' },
          { id: 'first_choice', type: 'choice', prompt_fa: 'چه کار می‌کنی؟', choices: [
            { id: 'option_a', label_fa: '', feedback_fa: '', target_node_id: 'path_a', effects: [] },
            { id: 'option_b', label_fa: '', feedback_fa: '', target_node_id: 'path_b', effects: [] }
          ] },
          { id: 'path_a', type: 'dialogue', lines: [{ speaker: 'راوی', text: '' }], next_node_id: 'look_a' },
          { id: 'path_b', type: 'dialogue', lines: [{ speaker: 'راوی', text: '' }], next_node_id: 'look_b' },
          { id: 'look_a', type: 'dialogue', lines: [{ speaker: 'راوی', text: '' }], next_node_id: 'quran' },
          { id: 'look_b', type: 'dialogue', lines: [{ speaker: 'راوی', text: '' }], next_node_id: 'quran' },
          { id: 'quran', type: 'quran_card', anchor_ref: 'quran_anchor', next_node_id: 'reflection' },
          { id: 'reflection', type: 'reflection', reflection_ref: 'reflection', next_node_id: 'ending' },
          { id: 'ending', type: 'ending', text_fa: '' }
        ],
        layout: { positions: [] }
      },
      reflection: { prompt_fa: '', response_type: 'short_text' },
      real_world_action: { instruction_fa: '', evidence_type: 'self_report', optional: true },
      skills: [],
      mentor_evidence_labels_fa: [],
      parent_summary_template_fa: ''
    };
  }

  /* ── پذیرش: آیا این بسته برای کارگاه مناسب است؟ ─────────────────────────
     قاعده: router یا variables ⇒ کارگاه نمایش داده نمی‌شود.
     دلیل: کارگاه این دو را «نمی‌فهمد» و اگر نمایش داده شود، مربی ممکن است
     بی‌خبر مسیر شرطی را خراب کند. */
  function packageHasAdvancedGraph(pkg) {
    if (!pkg || !pkg.flow) return false;
    if (Array.isArray(pkg.flow.variables) && pkg.flow.variables.length > 0) return true;
    return (Array.isArray(pkg.flow.nodes) ? pkg.flow.nodes : []).some(function (node) {
      return node && node.type === 'router';
    });
  }

  /* ── نگاشت دوطرفه: بسته → فرم ───────────────────────────────────────────
     حیاتی: این تابع **خواندنی** است و هیچ فیلدی را حذف نمی‌کند.
     اگر ساختار قالب متفاوت باشد (مثلاً گره‌های مسیر نام دیگری داشته باشند)،
     کارگاه با احتیاط برمی‌گردد و چیزی نمی‌نویسد. */
  function findNode(pkg, id) {
    return (pkg.flow.nodes || []).filter(function (n) { return n && n.id === id; })[0] || null;
  }
  function choiceNode(pkg) {
    return (pkg.flow.nodes || []).filter(function (n) {
      return n && n.type === 'choice' && Array.isArray(n.choices) && n.choices.length >= 2;
    })[0] || null;
  }
  /* گره‌های «متن مسیر»: مقصد هر گزینه و سپس گرهٔ بعدی‌اش.
     دقیقاً همان الگوی قالب‌های مسیر C: path_x → look_x. */
  function pathChain(pkg, startId) {
    var first = findNode(pkg, startId);
    var second = first && first.next_node_id ? findNode(pkg, first.next_node_id) : null;
    return { first: first, second: second };
  }

  /* ── ریشهٔ واقعی: از بسته به مدل ساده ─────────────────────────────────── */
  function toForm(pkg) {
    var intro = findNode(pkg, pkg.flow.start_node_id) || findNode(pkg, 'intro');
    var choice = choiceNode(pkg);
    var form = {
      title_fa: text(pkg.title_fa),
      lesson_title_fa: text(pkg.lesson_title_fa),
      ethical_concept_fa: text(pkg.ethical_concept_fa),
      behavioral_outcome_fa: text(pkg.behavioral_outcome_fa),
      parent_summary_template_fa: text(pkg.parent_summary_template_fa),
      reflection_prompt_fa: text((pkg.reflection || {}).prompt_fa),
      action_instruction_fa: text((pkg.real_world_action || {}).instruction_fa),
      connection_fa: text((pkg.quran_anchor || {}).connection_fa),
      arabic: text((pkg.quran_anchor || {}).arabic),
      translation_fa: text((pkg.quran_anchor || {}).translation_fa),
      reference: text((pkg.quran_anchor || {}).reference),
      intro_text: intro ? linesToText(intro.lines) : '',
      prompt_fa: choice ? text(choice.prompt_fa) : '',
      ending_text: text((findNode(pkg, 'ending') || {}).text_fa),
      /* ── شناسهٔ گره‌ها برای دکمهٔ «👁️ ببین» (گام ۳) ────────────────────
         ⚠️ اینها **فقط برای نمایش**‌اند و هرگز به بسته نوشته نمی‌شوند
         (applyForm فقط کلیدهای شناخته‌شده را می‌نویسد؛ و exact_keys سرور
         هر کلید ناشناخته را رد می‌کند). صفر تغییر در schema.
         منبع: خودِ بسته. اگر گره‌ای نبود، رشتهٔ خالی می‌ماند و دکمه ساخته
         نمی‌شود. */
      jump: {
        intro: intro ? text(intro.id) : '',
        choice: choice ? text(choice.id) : '',
        quran: (findNode(pkg, 'quran') || {}).id ? text(findNode(pkg, 'quran').id) : '',
        reflection: (findNode(pkg, 'reflection') || {}).id ? text(findNode(pkg, 'reflection').id) : '',
        ending: (findNode(pkg, 'ending') || {}).id ? text(findNode(pkg, 'ending').id) : ''
      },
      options: []
    };
    if (choice) {
      choice.choices.forEach(function (option) {
        var chain = pathChain(pkg, option.target_node_id);
        form.options.push({
          id: text(option.id),
          label_fa: text(option.label_fa),
          feedback_fa: text(option.feedback_fa),
          target_node_id: text(option.target_node_id),
          /* مسیر = متن گرهٔ اول + متن گرهٔ دوم، در **یک کادر** */
          path_text: [chain.first, chain.second].map(function (node) {
            return node ? linesToText(node.lines) : '';
          }).filter(function (part) { return part !== ''; }).join('\n')
        });
      });
    }
    return form;
  }

  /* ── نگاشت دوطرفه: فرم → بسته ───────────────────────────────────────────
     ⚠️ مهم‌ترین تابع این فایل.
     pkg را **در جا** ویرایش می‌کند و هیچ کلید تازه‌ای اضافه نمی‌کند.
     هر فیلدی که مربی ندیده، دست‌نخورده می‌ماند — از جمله:
     review_status · skills · mentor_evidence_labels_fa · flow.layout ·
     anchor_ref · reflection_ref · effects · و همهٔ گره‌های دیگر. */
  function applyForm(pkg, form) {
    pkg.title_fa = form.title_fa;
    pkg.lesson_title_fa = form.lesson_title_fa || form.title_fa;
    pkg.ethical_concept_fa = form.ethical_concept_fa || form.connection_fa || form.title_fa;
    pkg.behavioral_outcome_fa = form.behavioral_outcome_fa;
    pkg.parent_summary_template_fa = form.parent_summary_template_fa;

    var anchor = pkg.quran_anchor;
    anchor.connection_fa = form.connection_fa;
    /* سه فیلد پنهان: اگر مربی بازشان نکرده، مقدار خودکار می‌ماند.
       اگر باز کرد و خالی گذاشت، جای‌نگهدار برمی‌گردد تا اعتبارسنج سرور
       (که این سه را اجباری می‌داند) رد نکند. */
    anchor.arabic = text(form.arabic).trim() || ANCHOR_PLACEHOLDERS.arabic;
    anchor.translation_fa = text(form.translation_fa).trim() || ANCHOR_PLACEHOLDERS.translation_fa;
    anchor.reference = text(form.reference).trim() || ANCHOR_PLACEHOLDERS.reference;
    anchor.review_status = 'human_review_required';

    pkg.reflection.prompt_fa = form.reflection_prompt_fa;
    pkg.real_world_action.instruction_fa = form.action_instruction_fa;

    var intro = findNode(pkg, pkg.flow.start_node_id) || findNode(pkg, 'intro');
    if (intro) intro.lines = textToLines(form.intro_text, intro.lines);

    var choice = choiceNode(pkg);
    if (choice) {
      choice.prompt_fa = form.prompt_fa;
      /* گزینه‌ها را با شناسه به‌روزرسانی می‌کنیم، نه با ایندکس — تا اگر
         ترتیب عوض شد یا گزینه‌ای حذف شد، مقصد اشتباه نگیرد. */
      form.options.forEach(function (option) {
        var target = (choice.choices || []).filter(function (c) { return c && c.id === option.id; })[0];
        if (!target) return;
        target.label_fa = option.label_fa;
        target.feedback_fa = option.feedback_fa;
        if (!Array.isArray(target.effects)) target.effects = [];
        var chain = pathChain(pkg, target.target_node_id);
        /* متن مسیر در «یک کادر» بود؛ آن را به همان دو گره برگردان.
           خط‌ها به‌نسبت تقسیم می‌شوند: اگر گرهٔ دوم وجود داشته باشد،
           بخش دوم به آن می‌رود؛ وگرنه همه به گرهٔ اول. */
        var parts = text(option.path_text).split('\n');
        if (chain.first && chain.second) {
          var originalFirst = (chain.first.lines || []).length;
          var head = parts.slice(0, originalFirst);
          var tail = parts.slice(originalFirst);
          if (head.length) chain.first.lines = textToLines(head.join('\n'), chain.first.lines);
          if (tail.length) chain.second.lines = textToLines(tail.join('\n'), chain.second.lines);
        } else if (chain.first) {
          chain.first.lines = textToLines(option.path_text, chain.first.lines);
        }
      });
    }

    var ending = findNode(pkg, 'ending');
    if (ending) ending.text_fa = form.ending_text;
    return pkg;
  }

  /* ── اعتبارسنجی سمت مربی — با واژگان ساده ───────────────────────────────
     هیچ‌کدام از این پیام‌ها واژهٔ فنی ندارد. */
  function validateSimple(form) {
    var issues = [];
    if (!text(form.title_fa).trim()) issues.push('اسم داستان را بنویس.');
    if (!text(form.intro_text).trim()) issues.push('بنویس داستان چطور شروع می‌شود.');
    if (!text(form.prompt_fa).trim()) issues.push('بنویس از دانش‌آموز چه می‌پرسی.');
    if (!text(form.ending_text).trim()) issues.push('بنویس داستان چطور تمام می‌شود.');
    if (!text(form.reflection_prompt_fa).trim()) issues.push('سؤالی که آخر می‌پرسیم را بنویس.');
    if (!text(form.behavioral_outcome_fa).trim()) issues.push('بنویس دانش‌آموز در دنیای واقعی چه کار کند.');
    if (!text(form.connection_fa).trim()) issues.push('پیام این داستان را بنویس.');
    if (!form.options.length) issues.push('داستان باید دست‌کم دو انتخاب داشته باشد.');
    form.options.forEach(function (option, index) {
      var n = index + 1;
      if (!text(option.label_fa).trim()) issues.push('انتخاب ' + n + ' را بنویس.');
      if (!text(option.feedback_fa).trim()) issues.push('بنویس اگر دانش‌آموز انتخاب ' + n + ' را بکند، چه می‌شود.');
      if (!text(option.path_text).trim()) issues.push('مسیر انتخاب ' + n + ' را بنویس.');
    });
    return issues;
  }

  /* ── ساخت DOM ────────────────────────────────────────────────────────────
     همهٔ بخش‌ها با «ساده‌سازی پیش‌فرض، اختیار کامل» ساخته می‌شوند. */
  function field(id, label, value, options) {
    options = options || {};
    var tag = options.multiline ? 'textarea' : 'input';
    var hint = options.hint ? '<span class="stp-ws-hint">' + esc(options.hint) + '</span>' : '';
    var attrs = 'id="' + esc(id) + '" data-ws="' + esc(options.key || id) + '"';
    if (options.multiline) attrs += ' rows="' + (options.rows || 3) + '"';
    if (options.placeholder) attrs += ' placeholder="' + esc(options.placeholder) + '"';
    var control = options.multiline
      ? '<textarea ' + attrs + '>' + esc(value) + '</textarea>'
      : '<input ' + attrs + ' value="' + esc(value) + '">';
    return '<label class="stp-ws-field"><span class="stp-ws-label">' + esc(label) + '</span>' + control + hint + '</label>';
  }
  /* بخش اختیاری: پیش‌فرض بسته، با کلیک باز می‌شود.
     HTML بومی <details> — بدون جاوااسکریپت اضافه، و دسترس‌پذیر. */
  function optionalSection(title, help, body) {
    return '<details class="stp-ws-optional"><summary>' + esc(title) + '</summary>'
      + '<p class="stp-ws-optional-help">' + esc(help) + '</p>' + body + '</details>';
  }

  /* ── دکمهٔ «👁️ ببین» (گام ۳) ─────────────────────────────────────────
     چرا کنار هر بخش و نه یک نوار ابزار جدا: **مجاورت**. دکمه دقیقاً کنار
     فیلدی است که ویرایش می‌کنید، پس پیدا کردنش صفر تلاش است. با قاعدهٔ ۱۷
     هم‌خوان است: پیش‌فرض هیچ دکمه‌ای لازم نیست، ولی هر بخش «راه فرار»
     خودش را دارد.
     ⚠️ اگر مقصد تعیین نشده باشد، دکمه **ساخته نمی‌شود** — دکمهٔ بی‌اثر
     بدتر از نبودِ دکمه است. */
  function seeBtn(label, nodeId) {
    var id = text(nodeId);
    if (!id) return '';
    return '<button type="button" class="stp-ws-see" data-ws-see="' + esc(id) + '"'
      + ' title="نمایش این صحنه در پیش‌نمایش">👁️ ببین</button>'
      + (label ? '' : '');
  }

  function buildShell(host, form, state) {
    var jump = form.jump || {};
    var optionsHtml = form.options.map(function (option, index) {
      /* دکمهٔ گزینه به **مقصد** آن اشاره می‌کند تا مربی ببیند بعد از این
         انتخاب چه می‌شود. (صحنهٔ خودِ انتخاب با دکمهٔ بخش «انتخاب‌ها» دیده
         می‌شود — وگرنه مربی پرسش را نمی‌دید.) */
      return '<fieldset class="stp-ws-option" data-ws-option="' + esc(option.id) + '">'
        + '<legend>انتخاب ' + (index + 1) + seeBtn('', option.target_node_id) + '</legend>'
        + field('ws-opt-label-' + index, 'دانش‌آموز چه انتخاب‌هایی دارد؟', option.label_fa, { key: 'label_fa' })
        + field('ws-opt-feedback-' + index, 'اگر این را انتخاب کند، چه بازخوردی می‌بیند؟', option.feedback_fa, { key: 'feedback_fa', multiline: true, rows: 2 })
        + field('ws-opt-path-' + index, 'اگر این را انتخاب کند، چه می‌شود؟', option.path_text, { key: 'path_text', multiline: true, rows: 4, hint: 'متن مسیر این انتخاب — همان‌طور که دانش‌آموز می‌خواند.' })
        + '</fieldset>';
    }).join('');

    host.innerHTML = ''
      + '<div class="stp-ws">'
      + '<div class="stp-ws-col">'
      + '<div class="stp-ws-card">'
      + '<h4 class="stp-ws-title">📖 داستان' + seeBtn('', jump.intro) + '</h4>'
      + field('ws-title', 'اسم داستان', form.title_fa, { key: 'title_fa' })
      + field('ws-intro', 'این داستان چطور شروع می‌شود؟', form.intro_text, { key: 'intro_text', multiline: true, rows: 5 })
      + field('ws-prompt', 'از دانش‌آموز چه می‌پرسی؟', form.prompt_fa, { key: 'prompt_fa', multiline: true, rows: 2 })
      + '</div>'
      + '<div class="stp-ws-card"><h4 class="stp-ws-title">🔀 انتخاب‌ها و مسیرها' + seeBtn('', jump.choice) + '</h4>' + optionsHtml + '</div>'
      + '<div class="stp-ws-card"><h4 class="stp-ws-title">🏁 پایان' + seeBtn('', jump.ending) + '</h4>'
      + field('ws-ending', 'داستان چطور تمام می‌شود؟', form.ending_text, { key: 'ending_text', multiline: true, rows: 3 })
      + '</div>'
      + '</div>'
      + '<div class="stp-ws-col">'
      + '<div class="stp-ws-card"><h4 class="stp-ws-title">🌿 پیام و کنش' + seeBtn('', jump.quran) + '</h4>'
      + field('ws-connection', 'پیام این داستان', form.connection_fa, { key: 'connection_fa', multiline: true, rows: 3 })
      + optionalSection('ویرایش متن آیه و ترجمه (اختیاری)',
          'این سه بخش را ناظر قرآنی تکمیل می‌کند. اگر خودتان مطمئن هستید، می‌توانید ویرایش کنید.',
          field('ws-arabic', 'متن عربی', form.arabic, { key: 'arabic', multiline: true, rows: 3 })
          + field('ws-translation', 'ترجمهٔ فارسی', form.translation_fa, { key: 'translation_fa', multiline: true, rows: 3 })
          + field('ws-reference', 'منبع (سوره و شمارهٔ آیه)', form.reference, { key: 'reference' }))
      + field('ws-reflection', 'سؤالی که آخر می‌پرسیم', form.reflection_prompt_fa, { key: 'reflection_prompt_fa', multiline: true, rows: 2 })
      + seeBtn('', jump.reflection)
      + field('ws-outcome', 'دانش‌آموز در دنیای واقعی چه رفتار مشخصی نشان دهد؟', form.behavioral_outcome_fa, { key: 'behavioral_outcome_fa', multiline: true, rows: 2 })
      + '</div>'
      + '<div class="stp-ws-card">'
      + '<h4 class="stp-ws-title">👁️ دانش‌آموز چه می‌بیند</h4>'
      + '<p class="stp-ws-hint">با هر تغییر، خودبه‌خود به‌روز می‌شود.</p>'
      + '<iframe class="stp-ws-frame" id="ws-frame" title="پیش‌نمایش داستان برای دانش‌آموز؛ هیچ نتیجه‌ای ذخیره نمی‌شود" sandbox="allow-scripts"></iframe>'
      + '</div>'
      + optionalSection('تنظیم‌های بیشتر (اختیاری)',
          'این‌ها برای اجرای داستان لازم نیستند. اگر نیاز شد، اینجا هست.',
          field('ws-lesson-title', 'عنوان درس', form.lesson_title_fa, { key: 'lesson_title_fa' })
          + field('ws-concept', 'مفهوم اخلاقی', form.ethical_concept_fa, { key: 'ethical_concept_fa' })
          + field('ws-action', 'راهنمای انجام کنش (اختیاری)', form.action_instruction_fa, { key: 'action_instruction_fa', multiline: true, rows: 2 })
          + field('ws-parent', 'خلاصه برای والد', form.parent_summary_template_fa, { key: 'parent_summary_template_fa', multiline: true, rows: 2 }))
      + '<div class="stp-ws-actions">'
      + '<button type="button" class="stp-c-btn stp-ws-save" id="ws-save">💾 ذخیره</button>'
      + '<span class="stp-ws-status" id="ws-status" role="status" aria-live="polite"></span>'
      + '</div>'
      + '<div class="stp-ws-issues" id="ws-issues" role="status" aria-live="polite"></div>'
      + '</div>'
      + '</div>';
  }

  /* ── راه‌اندازی ──────────────────────────────────────────────────────── */
  function init() {
    var host = document.getElementById('stp-story-workshop');
    if (!host) return;

    var initial = window.STP_WORKSHOP_INITIAL;
    var hasPackage = initial && initial.schema_version === 'stp-game-package-1.2' && initial.flow;
    /* ── مالکیت بسته: کپی یک‌بار در ساخت ────────────────────────────────
       ⚠️ `window.STP_WORKSHOP_INITIAL` یک **global مشترک** است. اگر کارگاه
       آن را در جا ویرایش کند، هر خوانندهٔ دیگری هم دادهٔ تغییر‌یافته را
       می‌بیند: ویرایشگر گراف در تب کنار، یک `init()` دوم، یا هر بازخوانی.
       این همان الگوی باگ «یک منبع حقیقت که با اثر جانبی آلوده می‌شود» است.

       پس **یک بار در ساخت** کپی می‌گیریم و از آن پس `state.pkg` تنها منبع
       حقیقت است — برای پیش‌نمایش و برای ذخیره. دو شیء واگرا نمی‌سازیم
       (که همان باگ «پیش‌نمایش از منبع اشتباه می‌خواند» را برمی‌گرداند).
       `JSON.parse(JSON.stringify(...))` کافی است: بسته فقط دادهٔ JSON است. */
    var pkg = hasPackage ? JSON.parse(JSON.stringify(initial)) : workshopDraftPackage();

    /* قاعدهٔ پذیرش: گراف پیشرفته ⇒ کارگاه نمایش داده نمی‌شود. */
    if (packageHasAdvancedGraph(pkg)) {
      host.innerHTML = '<div class="stp-ws-blocked" role="status">'
        + 'این درس از گراف پیشرفته استفاده می‌کند. برای ویرایش آن، «حالت پیشرفته» را باز کن.'
        + '</div>';
      return;
    }

    var form = toForm(pkg);
    var state = { host: host, form: form, pkg: pkg, timer: 0, frameReady: false };

    buildShell(host, form, state);
    bind(host, state);
    updateIssues(state);
    schedulePreview(state);
  }

  /* ── اتصال رویدادها ──────────────────────────────────────────────────── */
  function bind(host, state) {
    host.querySelectorAll('[data-ws]').forEach(function (el) {
      el.addEventListener('input', function () {
        var key = el.getAttribute('data-ws');
        /* گزینه‌ها با data-ws-option مشخص می‌شوند */
        var optionEl = el.closest ? el.closest('[data-ws-option]') : null;
        if (optionEl) {
          var optionId = optionEl.getAttribute('data-ws-option');
          var target = state.form.options.filter(function (o) { return o.id === optionId; })[0];
          if (target) target[key] = el.value;
        } else {
          state.form[key] = el.value;
        }
        updateIssues(state);
        schedulePreview(state);
      });
    });
    var save = host.querySelector('#ws-save');
    if (save) save.addEventListener('click', function () { savePackage(state); });

    /* ── دکمه‌های «👁️ ببین» (گام ۳) ─────────────────────────────────────
       پرش **بدون** بازسازی srcdoc انجام می‌شود، پس اگر پیش‌نمایش هنوز
       بارگذاری نشده باشد، پیام بی‌اثر می‌ماند. برای همین: اگر درخواستی
       در انتظار است و فریم بعداً آماده شد، همان‌جا تکرار می‌شود. */
    host.querySelectorAll('[data-ws-see]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-ws-see');
        if (!id) return;
        jumpPreviewTo(id);
        state.pendingJump = id;
        var t = window.setTimeout(function () {
          jumpPreviewTo(id);
          if (state.pendingJump === id) state.pendingJump = '';
        }, 400);
        if (t && typeof t === 'number') { /* مرورگر واقعی: تایمر آزاد */ }
      });
    });
  }

  /* ── به‌روزرسانی پیش‌نمایش با تأخیر ──────────────────────────────────────
     ۷۰۰ms تأخیر تا با هر حرف، داستان از ابتدا شروع نشود.
     این تصمیم مالک است (گزینهٔ الف). */
  var PREVIEW_DEBOUNCE_MS = 700;
  function schedulePreview(state) {
    if (state.timer) window.clearTimeout(state.timer);
    state.timer = window.setTimeout(function () { state.timer = 0; renderPreview(state); }, PREVIEW_DEBOUNCE_MS);
  }

  /* ── پرش به یک صحنهٔ مشخص (گام ۲) ──────────────────────────────────────
     چرا postMessage و نه بازسازی srcdoc: مربی که پردهٔ آخر را ویرایش می‌کند
     نمی‌خواهد پنج پردهٔ قبلی را یکی‌یکی رد کند. با postMessage صحنه
     **بی‌درنگ** عوض می‌شود و حالت حفظ می‌ماند؛ بازسازی srcdoc هم کندتر است
     و هم حس «از صفر» می‌دهد.
     ⚠️ این فقط یک **درخواست** است: موتور خودش قید امنیتی را اعمال می‌کند و
     بدون flag کارگاه، پیام را نادیده می‌گیرد. */
  function jumpPreviewTo(nodeId) {
    var frame = document.getElementById('ws-frame');
    if (!frame || !frame.contentWindow) return;
    var id = text(nodeId);
    if (!id) return;
    frame.contentWindow.postMessage({ type: 'STP_JUMP_TO_NODE', nodeId: id }, '*');
  }

  function renderPreview(state) {
    var frame = document.getElementById('ws-frame');
    if (!frame) return;

    /* ── دو منبع برای دارایی‌های موتور ─────────────────────────────────────
       (۱) `window.STP_WORKSHOP_RUNTIME = {css, js}` — **درون‌خطی**.
           این مسیر ترجیحی است، چون داخل iframeِ `sandbox="allow-scripts"`
           بدون `allow-same-origin` قابل استفاده است.
       (۲) `data-runtime-css/js` روی میزبان — آدرس‌های http وردپرس.

       🔴 چرا ترتیب مهم است (باگ واقعی این نشست):
       پیش‌تر فقط مسیر (۲) بود و پیش‌نمایش مستقل از **blob: URL** استفاده
       می‌کرد. iframe با `allow-scripts` و بدون `allow-same-origin` یک
       origin مبهم (opaque) دارد؛ مرورگر بارگذاری زیرمنبعِ `blob:` را در آن
       **بی‌صدا مسدود می‌کند** — نه محتوا، نه پیام خطا. نتیجه: پیش‌نمایش خالی.
       شاهد بیرونی: Safari/Chrome اسکریپت از `blob:` را در iframe سندباکس‌شده
       اجرا نمی‌کنند (stackoverflow.com/q/68702222).

       راه‌حل درست **inlining** است، نه `allow-same-origin`: اگر آن را اضافه
       کنیم، runtime می‌تواند به DOM والد دست بزند و جداسازی از بین می‌رود. */
    var rt = window.STP_WORKSHOP_RUNTIME || {};
    var inlineCss = text(rt.css);
    var inlineJs = text(rt.js);
    var urlCss = text(state.host.dataset.runtimeCss);
    var urlJs = text(state.host.dataset.runtimeJs);

    var useInline = !!(inlineCss && inlineJs);
    var useUrl = !!(urlCss && urlJs);

    if (!useInline && !useUrl) {
      frame.removeAttribute('srcdoc');
      frame.hidden = true;
      var note = document.getElementById('ws-status');
      if (note) note.textContent = 'پیش‌نمایش در این صفحه در دسترس نیست.';
      return;
    }
    frame.hidden = false;

    /* ── 🔴 پل فرم → بسته (باگ واقعی، کشف مالک) ──────────────────────────
       پیش‌تر `config` از `state.pkg` ساخته می‌شد، ولی `state.pkg` **هرگز**
       با تایپ مربی به‌روز نمی‌شد: تایپ فقط `state.form` را عوض می‌کرد و پل
       (`applyForm`) تنها در `savePackage` صدا زده می‌شد.
       نتیجه: پیش‌نمایش همیشه بستهٔ **اولیه** را نشان می‌داد.

       این باگ کلاسیک «دو منبع حالت» بود. رفع: پیش از ساختن سند، فرم را روی
       همان بسته اعمال می‌کنیم. پس `state.pkg` تنها منبع حقیقت می‌ماند و
       پیش‌نمایش و ذخیره **قطعاً** یک چیز را می‌بینند.
       `applyForm` خودتوان (idempotent) است: اجرای دوباره‌اش در `savePackage`
       بی‌خطر است. */
    applyForm(state.pkg, state.form);

    /* بستهٔ پیش‌نمایش: همان بسته، بدون ذخیرهٔ نتیجه. */
    var config = {};
    Object.keys(state.pkg).forEach(function (key) { config[key] = state.pkg[key]; });
    config.title = config.title_fa;
    config.lesson_id = 0;
    config.skill_id = 0;
    config.dimensions = {};
    var json = JSON.stringify(config).replace(/</g, '\\u003c');

    /* توالی `</style>` و `</script>` درون متن، سند را زودتر می‌بندد و بقیهٔ
       کد به‌عنوان HTML تفسیر می‌شود. شکستن با `\/` در JS همان `/` است و
       معنا را عوض نمی‌کند، ولی تگ را نمی‌بندد. */
    var head, body;
    if (useInline) {
      head = '<style>' + inlineCss.replace(/<\/style/gi, '<\\/style') + '</style>';
      body = '<script>' + inlineJs.replace(/<\/script/gi, '<\\/script') + '<\/script>';
    } else {
      head = '<link rel="stylesheet" href="' + esc(urlCss) + '">';
      body = '<script src="' + esc(urlJs) + '"><\/script>';
    }

    frame.srcdoc = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
      + '<meta name="viewport" content="width=device-width,initial-scale=1">'
      + head + '</head>'
      + '<body><div id="stp-game-root"></div>'
      + '<script>window.STP_LOCAL_PREVIEW=true;window.STP_WORKSHOP_PREVIEW=true;window.STP_GAME_CONFIG=' + json + ';<\/script>'
      + body + '</body></html>';
  }

  /* ── نمایش مشکلات با واژگان ساده ──────────────────────────────────────── */
  function updateIssues(state) {
    var box = document.getElementById('ws-issues');
    var save = document.getElementById('ws-save');
    if (!box) return;
    /* اعتبارسنجی روی نسخهٔ اعمال‌شده انجام می‌شود تا همان چیزی سنجیده شود
       که ذخیره خواهد شد. */
    var issues = validateSimple(state.form);
    state.issues = issues;
    if (issues.length) {
      box.className = 'stp-ws-issues is-invalid';
      box.innerHTML = '<b>برای ذخیره، این‌ها را کامل کن:</b><ul>'
        + issues.map(function (item) { return '<li>' + esc(item) + '</li>'; }).join('') + '</ul>';
      if (save) save.disabled = true;
    } else {
      box.className = 'stp-ws-issues is-valid';
      box.textContent = 'داستان کامل است و آمادهٔ ذخیره.';
      if (save) save.disabled = false;
    }
  }

  /* ── ذخیره از مسیر موجود — بدون تغییر سرور ────────────────────────────── */
  function savePackage(state) {
    var status = document.getElementById('ws-status');
    var save = document.getElementById('ws-save');
    var issues = validateSimple(state.form);
    if (issues.length) { updateIssues(state); return; }
    /* ⚠️ اینجا فقط فیلدهایی که مربی دید روی **همان بسته** نوشته می‌شوند.
       هیچ کلید تازه‌ای اضافه نمی‌شود (سرور با exact_keys رد می‌کند). */
    applyForm(state.pkg, state.form);
    if (status) status.textContent = 'در حال ذخیره…';
    if (save) save.disabled = true;
    var fd = new FormData();
    fd.append('action', 'stp_creator_save_branching_game');
    fd.append('_wpnonce', text(window.STP_WORKSHOP_NONCE));
    fd.append('lesson_id', text(window.STP_WORKSHOP_LESSON_ID));
    fd.append('package_json', JSON.stringify(state.pkg));
    fetch(text(window.STP_WORKSHOP_POST_URL), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (response) {
        return response.json().then(function (data) {
          if (!response.ok || !data.success) throw new Error((data.data && data.data.message) || 'ذخیره انجام نشد.');
          return data.data;
        });
      })
      .then(function () {
        if (status) status.textContent = '✅ ذخیره شد. برای انتشار، ناظر باید تأیید کند.';
      })
      .catch(function (error) {
        if (status) status.textContent = 'خطا: ' + error.message;
      })
      .finally(function () {
        if (save) save.disabled = validateSimple(state.form).length > 0;
      });
  }

  /* ── API برای آزمون (بدون هیچ اثر جانبی در مرورگر) ──────────────────────
     آزمون باید بتواند منطق را بدون DOM بسنجد. این خروجی فقط‌خواندنی است
     و روی رفتار مرورگر اثری ندارد. */
  window.STP_STORY_WORKSHOP = {
    workshopDraftPackage: workshopDraftPackage,
    packageHasAdvancedGraph: packageHasAdvancedGraph,
    toForm: toForm,
    applyForm: applyForm,
    validateSimple: validateSimple,
    linesToText: linesToText,
    textToLines: textToLines,
    ANCHOR_PLACEHOLDERS: ANCHOR_PLACEHOLDERS,
    PREVIEW_DEBOUNCE_MS: PREVIEW_DEBOUNCE_MS,
    init: init
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
}());
