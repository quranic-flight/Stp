<?php
/**
 * STP_Creative_Admin — پنل مربی برای لایه ۴
 */
defined( 'ABSPATH' ) || exit;

class STP_Creative_Admin {

    public static function init(): void {
        add_action( 'admin_menu',                       [ __CLASS__, 'add_menus' ] );
        add_action( 'admin_post_stp_save_challenge',    [ __CLASS__, 'handle_save_challenge' ] );
        add_action( 'admin_post_stp_save_open_q',       [ __CLASS__, 'handle_save_open_q' ] );
        add_action( 'wp_ajax_stp_approve_submission',   [ __CLASS__, 'ajax_approve' ] );
        add_action( 'wp_ajax_stp_share_oq_response',    [ __CLASS__, 'ajax_share_oq' ] );
        add_action( 'wp_ajax_stp_feature_idea',         [ __CLASS__, 'ajax_feature_idea' ] );
        add_action( 'admin_enqueue_scripts',            [ __CLASS__, 'enqueue' ] );
    }

    public static function add_menus(): void {
        add_submenu_page(
            'stp-dashboard', 'چالش خلاق', '✨ چالش خلاق',
            'stp_manage_contents', 'stp-creative', [ __CLASS__, 'page_router' ]
        );
    }

    public static function enqueue( string $hook ): void {
        if ( strpos($hook,'stp-creative') === false ) return;
        wp_enqueue_script( 'stp-creative-admin',
            STP_URL.'admin/js/stp-creative-admin.js',
            ['jquery'], STP_VERSION, true );
        wp_localize_script( 'stp-creative-admin', 'stpCreative', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('stp_creative_nonce'),
        ]);
    }

    public static function page_router(): void {
        $action = sanitize_key( $_GET['stp_action'] ?? 'list' );
        switch ( $action ) {
            case 'edit_challenge': self::page_edit_challenge(); break;
            case 'edit_open_q':    self::page_edit_open_q();    break;
            case 'submissions':    self::page_submissions();    break;
            case 'oq_responses':   self::page_oq_responses();   break;
            case 'idea_bank':      self::page_idea_bank();      break;
            default:               self::page_list();
        }
    }

    // ── لیست اصلی ───────────────────────────────────────────────────

    private static function page_list(): void {
        $winner = STP_Creative_DB::get_monthly_winner();
        $challenges = STP_Creative_DB::get_all_challenges();
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>✨ چالش خلاق و بانک ایده</h1>
            <hr class="wp-header-end">

            <!-- ایده برتر ماه -->
            <?php if ( $winner ) : ?>
            <div style="background:linear-gradient(135deg,#1b5e20,#388e3c);
                        color:#fff;border-radius:12px;padding:20px 24px;margin:16px 0;
                        display:flex;align-items:center;gap:16px">
                <span style="font-size:40px">🏆</span>
                <div>
                    <p style="margin:0 0 4px;font-size:12px;opacity:.75">ایده برتر این ماه</p>
                    <h3 style="margin:0 0 4px;font-size:17px"><?php echo esc_html($winner->title); ?></h3>
                    <p style="margin:0;font-size:13px;opacity:.85">
                        <?php echo esc_html($winner->student_name); ?>
                        <?php if($winner->room_name) echo '— '.esc_html($winner->room_name); ?>
                        &nbsp;·&nbsp; ❤️ <?php echo (int)$winner->votes; ?> رأی
                    </p>
                </div>
            </div>
            <?php endif; ?>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:16px">
                <a href="<?php echo admin_url('admin.php?page=stp-creative&stp_action=edit_challenge'); ?>"
                   class="stp-action-card" style="background:#e8f5e9">
                    <span class="stp-ac-icon">🎨</span>
                    <span class="stp-ac-title">چالش جدید</span>
                    <span class="stp-ac-sub">برای یک درس چالش بساز</span>
                </a>
                <a href="<?php echo admin_url('admin.php?page=stp-creative&stp_action=edit_open_q'); ?>"
                   class="stp-action-card" style="background:#e3f2fd">
                    <span class="stp-ac-icon">🧩</span>
                    <span class="stp-ac-title">ذهن‌آزمای جدید</span>
                    <span class="stp-ac-sub">سوال باز برای تفکر عمیق</span>
                </a>
                <a href="<?php echo admin_url('admin.php?page=stp-creative&stp_action=submissions'); ?>"
                   class="stp-action-card" style="background:#fff3e0">
                    <span class="stp-ac-icon">📥</span>
                    <span class="stp-ac-title">پاسخ‌های دریافتی</span>
                    <span class="stp-ac-sub">بررسی و تأیید چالش‌ها</span>
                </a>
                <a href="<?php echo admin_url('admin.php?page=stp-creative&stp_action=idea_bank'); ?>"
                   class="stp-action-card" style="background:#f3e5f5">
                    <span class="stp-ac-icon">💡</span>
                    <span class="stp-ac-title">بانک ایده</span>
                    <span class="stp-ac-sub">رقابت بین‌کلاسی</span>
                </a>
            </div>

            <?php if ( $challenges ) : ?>
            <h2 style="margin-top:28px">چالش‌های ساخته‌شده</h2>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>عنوان</th><th>درس</th><th>دوره</th><th>وضعیت</th><th>عملیات</th></tr></thead>
                <tbody>
                <?php foreach ( $challenges as $challenge ) : ?>
                    <tr>
                        <td><?php echo esc_html($challenge->title); ?></td>
                        <td><?php echo esc_html('درس '.$challenge->lesson_number.' — '.$challenge->lesson_title); ?></td>
                        <td><?php echo esc_html($challenge->course_title); ?></td>
                        <td><?php echo $challenge->is_active ? 'فعال' : 'غیرفعال'; ?></td>
                        <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=stp-creative&stp_action=edit_challenge&challenge_id='.(int)$challenge->id)); ?>">ویرایش</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <style>
        .stp-action-card{display:flex;flex-direction:column;gap:4px;padding:18px 20px;
            border-radius:10px;border:1px solid rgba(0,0,0,.08);text-decoration:none;
            transition:transform .15s,box-shadow .15s}
        .stp-action-card:hover{transform:translateY(-2px);box-shadow:0 4px 16px rgba(0,0,0,.1)}
        .stp-ac-icon{font-size:28px}
        .stp-ac-title{font-size:14px;font-weight:600;color:#1a1a1a}
        .stp-ac-sub{font-size:12px;color:#666}
        </style>
        <?php
    }

    // ── فرم چالش ────────────────────────────────────────────────────

    private static function page_edit_challenge(): void {
        $lesson_id = intval($_GET['lesson_id'] ?? 0);
        $challenge_id = intval($_GET['challenge_id'] ?? 0);
        $challenge = $challenge_id ? STP_Creative_DB::get_challenge( $challenge_id ) : null;
        if ( $challenge_id && ! $challenge ) {
            wp_die('چالش پیدا نشد.');
        }
        if ( $challenge ) {
            $lesson_id = (int) $challenge->lesson_id;
        }

        $lessons = self::get_all_lessons();
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:700px">
            <h1>🎨 <?php echo $challenge_id ? 'ویرایش چالش' : 'چالش جدید'; ?></h1>

            <div style="background:#fff8e1;border-right:4px solid #f9a825;
                        padding:12px 16px;border-radius:4px;margin-bottom:20px;font-size:13px">
                <strong>انواع چالش:</strong>
                ✍️ متن/داستان &nbsp;|&nbsp; 🎨 نقاشی/تصویر &nbsp;|&nbsp;
                🎙️ صوت/ویدیو &nbsp;|&nbsp; 🤖 با هوش مصنوعی &nbsp;|&nbsp;
                🌍 در دنیای واقعی
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('stp_save_challenge'); ?>
                <input type="hidden" name="action" value="stp_save_challenge">
                <?php if($challenge_id): ?>
                    <input type="hidden" name="challenge_id" value="<?php echo $challenge_id; ?>">
                <?php endif; ?>

                <table class="form-table">
                    <tr>
                        <th>درس *</th>
                        <td>
                            <select name="lesson_id" class="regular-text" required>
                                <option value="">— انتخاب کنید —</option>
                                <?php foreach($lessons as $l): ?>
                                    <option value="<?php echo $l->id; ?>"
                                        <?php selected($lesson_id, $l->id); ?>>
                                        <?php echo esc_html($l->course_title.' — درس '.$l->lesson_number.': '.$l->title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>عنوان چالش *</th>
                        <td>
                            <input type="text" name="title" class="large-text" required
                                   value="<?php echo esc_attr($challenge->title ?? ''); ?>"
                                   placeholder="مثال: یک داستان کوتاه بنویس که در آن صادق بودی">
                        </td>
                    </tr>
                    <tr>
                        <th>توضیحات</th>
                        <td>
                            <textarea name="description" class="large-text" rows="4"
                                      placeholder="راهنمایی بیشتر برای دانش‌آموز..."><?php
                                echo esc_textarea($challenge->description ?? ''); ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th>نوع چالش</th>
                        <td>
                            <select name="challenge_type" class="regular-text">
                                <?php
                                $types = [
                                    'text'       => '✍️ متن / داستان / شعر',
                                    'image'      => '🎨 نقاشی / تصویر',
                                    'audio'      => '🎙️ صدا / ویدیو',
                                    'ai'         => '🤖 با هوش مصنوعی',
                                    'real_world' => '🌍 در دنیای واقعی',
                                ];
                                foreach($types as $val => $label):
                                ?>
                                    <option value="<?php echo $val; ?>"
                                        <?php selected($challenge->challenge_type ?? 'text', $val); ?>>
                                        <?php echo $label; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>چالش دنیای واقعی؟</th>
                        <td>
                            <label>
                                <input type="checkbox" name="real_world" value="1"
                                    <?php checked($challenge->real_world ?? 0, 1); ?>>
                                بله — دانش‌آموز باید این را در زندگی واقعی انجام دهد
                            </label>
                            <p class="description">مثال: «برای یک نیازمند کمک کن و عکس بفرست»</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('ذخیره چالش'); ?>
                <a href="<?php echo admin_url('admin.php?page=stp-creative'); ?>" class="button">انصراف</a>
            </form>
        </div>
        <?php
    }

    // ── فرم ذهن‌آزمای ────────────────────────────────────────────────

    private static function page_edit_open_q(): void {
        $lessons = self::get_all_lessons();
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:700px">
            <h1>🧩 ذهن‌آزمای جدید</h1>

            <div style="background:#e3f2fd;border-right:4px solid #1565c0;
                        padding:12px 16px;border-radius:4px;margin-bottom:20px;font-size:13px;color:#0d47a1">
                <strong>ذهن‌آزمای چیست؟</strong>
                یک سوال کاملاً باز که جواب درست ندارد — فقط برای مربی ارسال می‌شود.
                هدف: کشف عمق تفکر دانش‌آموز، نه ارزیابی حفظیات.
                <br><br>
                <strong>مثال خوب:</strong> «اگر همه مردم دنیا یک روز کاملاً صادق بودند، چه اتفاقی می‌افتاد؟»
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('stp_save_open_q'); ?>
                <input type="hidden" name="action" value="stp_save_open_q">

                <table class="form-table">
                    <tr>
                        <th>درس *</th>
                        <td>
                            <select name="lesson_id" class="regular-text" required>
                                <option value="">— انتخاب کنید —</option>
                                <?php foreach($lessons as $l): ?>
                                    <option value="<?php echo $l->id; ?>">
                                        <?php echo esc_html($l->course_title.' — درس '.$l->lesson_number.': '.$l->title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>سوال ذهن‌آزمای *</th>
                        <td>
                            <textarea name="question" class="large-text" rows="3" required
                                      placeholder="سوال باز تفکری..."></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th>نوع سوال *</th>
                        <td>
                            <select name="question_type" class="regular-text">
                                <option value="positive">ایجابی — «چرا خوب است که راست بگوییم؟» (همه‌ی سنین)</option>
                                <option value="hypothetical">فرضی — «اگر دروغ‌گفتن اشکالی نداشت چه می‌شد؟» (فقط ۱۳ سال به بالا)</option>
                            </select>
                            <p class="description">
                                ⚠️ سوال‌های فرضی برای کودکان زیر ۱۳ سال نمایش داده نمی‌شوند؛ در این سن فقط سوال ایجابی مناسب است.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th>راهنمای فکر</th>
                        <td>
                            <textarea name="hint" class="large-text" rows="2"
                                      placeholder="اختیاری: یک نکته برای کمک به شروع تفکر..."></textarea>
                            <p class="description">این راهنما را دانش‌آموز می‌بیند</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('ذخیره ذهن‌آزمای'); ?>
            </form>
        </div>
        <?php
    }

    // ── پاسخ‌های دریافتی چالش ───────────────────────────────────────

    private static function page_submissions(): void {
        $lesson_id = intval($_GET['lesson_id'] ?? 0);
        $lessons   = self::get_all_lessons();
        $subs      = $lesson_id
            ? STP_Creative_DB::get_submissions_for_coach($lesson_id)
            : [];
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>📥 پاسخ‌های چالش خلاق</h1>

            <form method="get" style="margin:16px 0;display:flex;gap:10px;align-items:center">
                <input type="hidden" name="page"       value="stp-creative">
                <input type="hidden" name="stp_action" value="submissions">
                <select name="lesson_id" onchange="this.form.submit()" style="min-width:280px">
                    <option value="">— درس را انتخاب کنید —</option>
                    <?php foreach($lessons as $l): ?>
                        <option value="<?php echo $l->id; ?>" <?php selected($lesson_id,$l->id); ?>>
                            <?php echo esc_html($l->course_title.' — درس '.$l->lesson_number.': '.$l->title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if (!$lesson_id): ?>
                <p style="color:#999">یک درس انتخاب کنید.</p>
            <?php elseif(empty($subs)): ?>
                <p style="color:#999">هنوز هیچ پاسخی دریافت نشده.</p>
            <?php else: ?>
            <div style="display:grid;gap:12px">
            <?php foreach($subs as $sub): ?>
                <div class="stp-sub-card" id="sub-<?php echo $sub->id; ?>" style="
                    background:<?php echo $sub->status==='approved'?'#f0fdf4':'#fff'; ?>;
                    border:1px solid <?php echo $sub->status==='approved'?'#86efac':'#e0e0e0'; ?>;
                    border-radius:10px;padding:16px 18px">

                    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px">
                        <div>
                            <strong><?php echo esc_html($sub->student_name); ?></strong>
                            <span style="font-size:12px;color:#888;margin-right:8px">
                                <?php echo self::challenge_type_label($sub->challenge_type); ?>
                                <?php if($sub->real_world): ?> 🌍<?php endif; ?>
                            </span>
                        </div>
                        <span style="font-size:12px;color:#999">
                            <?php echo date_i18n('j F', strtotime($sub->created_at)); ?>
                        </span>
                    </div>

                    <?php if($sub->content_text): ?>
                        <p style="margin:0 0 10px;font-size:13px;line-height:1.7;color:#222">
                            <?php echo esc_html(mb_substr(wp_strip_all_tags($sub->content_text), 0, 300)); ?>
                        </p>
                    <?php endif; ?>

                    <?php if($sub->media_url): ?>
                        <?php echo self::render_media_preview($sub->media_url, $sub->media_type); ?>
                    <?php endif; ?>

                    <?php if($sub->ai_prompt): ?>
                        <div style="background:#f0f4ff;border-radius:6px;padding:8px 10px;
                                    margin:8px 0;font-size:12px;color:#3949ab">
                            🤖 پرامپت AI: <?php echo esc_html(mb_substr($sub->ai_prompt,0,150)); ?>
                        </div>
                    <?php endif; ?>

                    <?php if($sub->status !== 'approved'): ?>
                    <!-- فرم تأیید -->
                    <div class="stp-approve-form" style="margin-top:12px;padding-top:12px;
                                border-top:1px solid #f0f0f0">
                        <textarea class="stp-coach-note large-text" rows="2"
                                  placeholder="یادداشت مربی (اختیاری)..."
                                  style="margin-bottom:8px;font-size:13px"></textarea>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button class="button button-primary stp-approve-btn"
                                    data-id="<?php echo $sub->id; ?>"
                                    data-badge="0" data-bank="0">
                                ✓ تأیید
                            </button>
                            <button class="button stp-approve-btn"
                                    data-id="<?php echo $sub->id; ?>"
                                    data-badge="1" data-bank="0"
                                    style="background:#fffde7;border-color:#f9a825">
                                ✦ تأیید + کشف ویژه
                            </button>
                            <button class="button stp-approve-btn"
                                    data-id="<?php echo $sub->id; ?>"
                                    data-badge="1" data-bank="1"
                                    style="background:#e8f5e9;border-color:#66bb6a">
                                💡 تأیید + بانک ایده
                            </button>
                        </div>
                        <div class="stp-approve-status" style="font-size:12px;margin-top:6px"></div>
                    </div>
                    <?php else: ?>
                        <div style="font-size:12px;color:#27500A;margin-top:8px">
                            ✓ تأیید شده
                            <?php if($sub->special_badge): ?> ✦ کشف ویژه<?php endif; ?>
                            <?php if($sub->in_idea_bank):   ?> 💡 در بانک ایده<?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── بانک ایده ───────────────────────────────────────────────────

    private static function page_idea_bank(): void {
        $month    = sanitize_text_field($_GET['month'] ?? date('Y-m'));
        $page_num = max(1, intval($_GET['paged'] ?? 1));
        $data     = STP_Creative_DB::get_idea_bank(0, $month, 20, $page_num);
        $months   = self::get_active_months();
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>💡 بانک ایده — رقابت بین‌کلاسی</h1>

            <!-- فیلتر ماه -->
            <form method="get" style="margin:16px 0;display:flex;gap:10px;align-items:center">
                <input type="hidden" name="page"       value="stp-creative">
                <input type="hidden" name="stp_action" value="idea_bank">
                <label style="font-size:13px">ماه:</label>
                <select name="month" onchange="this.form.submit()">
                    <?php foreach($months as $m): ?>
                        <option value="<?php echo $m; ?>" <?php selected($month,$m); ?>>
                            <?php echo $m; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span style="font-size:13px;color:#666">
                    <?php echo $data['total']; ?> ایده ثبت شده
                </span>
            </form>

            <?php if(empty($data['items'])): ?>
                <p style="color:#999">هنوز ایده‌ای در این ماه ثبت نشده.</p>
            <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th>ایده</th>
                    <th>دانش‌آموز</th>
                    <th>کلاس</th>
                    <th>رأی</th>
                    <th>عملیات</th>
                </tr></thead>
                <tbody>
                <?php foreach($data['items'] as $idea): ?>
                    <tr style="<?php echo $idea->featured?'background:#fffde7':'' ?>">
                        <td>
                            <strong><?php echo esc_html($idea->title); ?></strong>
                            <?php if($idea->featured): ?>
                                <span style="color:#f9a825;font-size:12px"> 🏆 برتر ماه</span>
                            <?php endif; ?>
                            <?php if($idea->preview_text): ?>
                                <br><span style="font-size:12px;color:#666">
                                    <?php echo esc_html(mb_substr($idea->preview_text,0,80)); ?>...
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($idea->student_name); ?></td>
                        <td><?php echo esc_html($idea->room_name ?? '—'); ?></td>
                        <td><strong>❤️ <?php echo (int)$idea->votes; ?></strong></td>
                        <td>
                            <?php if(!$idea->featured): ?>
                                <button class="button button-small stp-feature-btn"
                                        data-id="<?php echo $idea->id; ?>">
                                    🏆 انتخاب برتر
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── ذخیره فرم‌ها ────────────────────────────────────────────────

    public static function handle_save_challenge(): void {
        check_admin_referer('stp_save_challenge');
        if ( ! current_user_can('stp_manage_contents') && ! current_user_can('manage_stp_users') ) wp_die('دسترسی ندارید');
        $lesson_id = intval($_POST['lesson_id']);
        STP_Creative_DB::save_challenge($lesson_id, [
            'id'          => intval($_POST['challenge_id'] ?? 0),
            'title'       => sanitize_text_field($_POST['title']),
            'description' => wp_kses_post($_POST['description'] ?? ''),
            'type'        => sanitize_text_field($_POST['challenge_type']),
            'real_world'  => !empty($_POST['real_world']),
        ]);
        wp_redirect(admin_url('admin.php?page=stp-creative&saved=1'));
        exit;
    }

    public static function handle_save_open_q(): void {
        check_admin_referer('stp_save_open_q');
        if ( ! current_user_can('stp_manage_contents') && ! current_user_can('manage_stp_users') ) {
            wp_die('دسترسی ندارید');
        }
        $lesson_id = intval($_POST['lesson_id']);
        STP_Creative_DB::save_open_question($lesson_id, [
            'question'      => wp_kses_post($_POST['question']),
            'question_type' => sanitize_text_field($_POST['question_type'] ?? 'positive'),
            'hint'          => wp_kses_post($_POST['hint'] ?? ''),
        ]);
        wp_redirect(admin_url('admin.php?page=stp-creative&saved=1'));
        exit;
    }

    // ── AJAX ─────────────────────────────────────────────────────────

    public static function ajax_approve(): void {
        check_ajax_referer('stp_creative_nonce','nonce');
        if (!current_user_can('stp_view_all_attempts')) wp_send_json_error('دسترسی ندارید');

        $id     = intval($_POST['id']);
        $badge  = !empty($_POST['special_badge']);
        $bank   = !empty($_POST['to_bank']);
        $note   = sanitize_textarea_field($_POST['coach_note'] ?? '');

        STP_Creative_DB::approve_submission($id, $badge, $bank, $note);
        wp_send_json_success(['badge'=>$badge,'bank'=>$bank]);
    }

    public static function ajax_share_oq(): void {
        check_ajax_referer('stp_creative_nonce','nonce');
        if (!current_user_can('stp_view_all_attempts')) wp_send_json_error('دسترسی ندارید');
        STP_Creative_DB::share_oq_response(intval($_POST['id']));
        wp_send_json_success();
    }

    public static function ajax_feature_idea(): void {
        check_ajax_referer('stp_creative_nonce','nonce');
        if (!current_user_can('stp_view_all_attempts')) wp_send_json_error('دسترسی ندارید');
        global $wpdb;
        $id    = intval($_POST['id']);
        $month = date('Y-m');
        $wpdb->update($wpdb->prefix.'stp_idea_bank',['featured'=>0],['month_key'=>$month]);
        $wpdb->update($wpdb->prefix.'stp_idea_bank',['featured'=>1],['id'=>$id]);
        wp_send_json_success();
    }

    // ── helpers ─────────────────────────────────────────────────────

    private static function get_all_lessons(): array {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT l.id, l.lesson_number, l.title, c.title AS course_title
             FROM {$wpdb->prefix}stp_lessons l
             JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id
             WHERE l.status='active' ORDER BY c.title ASC, l.lesson_number ASC"
        ) ?: [];
    }

    private static function challenge_type_label( string $type ): string {
        switch ( $type ) {
            case 'image':      return '🎨';
            case 'audio':      return '🎙️';
            case 'ai':         return '🤖';
            case 'real_world': return '🌍';
            default:           return '✍️';
        }
    }

    private static function render_media_preview( string $url, string $type ): string {
        switch ( $type ) {
            case 'audio':
                return '<audio controls src="'.esc_url($url).'" style="width:100%;max-width:320px;margin:8px 0"></audio>';
            case 'video':
                return '<video controls src="'.esc_url($url).'" style="max-width:100%;max-height:200px;border-radius:6px;margin:8px 0"></video>';
            case 'image':
                return '<img src="'.esc_url($url).'" style="max-width:100%;max-height:200px;border-radius:6px;margin:8px 0;object-fit:cover" alt="">';
            default: return '';
        }
    }

    private static function get_active_months(): array {
        global $wpdb;
        $rows = $wpdb->get_col(
            "SELECT DISTINCT month_key FROM {$wpdb->prefix}stp_idea_bank ORDER BY month_key DESC LIMIT 12"
        ) ?: [];
        if ( ! in_array(date('Y-m'), $rows) ) array_unshift($rows, date('Y-m'));
        return $rows;

    }

    private static function page_oq_responses(): void {
        $lesson_id = intval($_GET['lesson_id'] ?? 0);
        $lessons   = self::get_all_lessons();
        $responses = $lesson_id
            ? STP_Creative_DB::get_oq_responses_for_coach($lesson_id)
            : [];
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>🧩 پاسخ‌های ذهن‌آزمای</h1>
            <form method="get" style="margin:16px 0;display:flex;gap:10px">
                <input type="hidden" name="page"       value="stp-creative">
                <input type="hidden" name="stp_action" value="oq_responses">
                <select name="lesson_id" onchange="this.form.submit()" style="min-width:280px">
                    <option value="">— درس انتخاب کنید —</option>
                    <?php foreach($lessons as $l): ?>
                        <option value="<?php echo $l->id; ?>" <?php selected($lesson_id,$l->id); ?>>
                            <?php echo esc_html($l->course_title.' — درس '.$l->lesson_number.': '.$l->title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if ($lesson_id && empty($responses)): ?>
                <p style="color:#999">هنوز پاسخی دریافت نشده.</p>
            <?php elseif ($lesson_id): ?>
                <div style="display:grid;gap:10px">
                <?php foreach($responses as $r): ?>
                    <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:14px 16px">
                        <p style="font-size:12px;color:#888;margin:0 0 4px"><?php echo esc_html($r->question); ?></p>
                        <p style="font-size:13px;color:#222;margin:0 0 8px;line-height:1.7"><?php echo esc_html($r->response); ?></p>
                        <div style="display:flex;justify-content:space-between;align-items:center">
                            <span style="font-size:12px;color:#999"><?php echo esc_html($r->student_name); ?></span>
                            <?php if(!$r->shared): ?>
                                <button class="button button-small stp-share-oq-btn"
                                        data-id="<?php echo $r->id; ?>">
                                    اشتراک‌گذاری (بدون نام)
                                </button>
                            <?php else: ?>
                                <span style="font-size:12px;color:#27500A">✓ به اشتراک گذاشته شد</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}

add_action('init', ['STP_Creative_Admin','init']);
