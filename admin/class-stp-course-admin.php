<?php
/**
 * STP_Course_Admin — مدیریت دوره‌ها و درس‌ها در پیشخوان
 */
defined( 'ABSPATH' ) || exit;

class STP_Course_Admin {

    public static function init(): void {
        add_action( 'admin_menu',              [ __CLASS__, 'add_menus' ] );
        add_action( 'admin_post_stp_save_course', [ __CLASS__, 'handle_save_course' ] );
        add_action( 'admin_post_stp_save_lesson', [ __CLASS__, 'handle_save_lesson' ] );
        add_action( 'admin_post_stp_save_plan',   [ __CLASS__, 'handle_save_plan' ] );
        add_action( 'admin_post_stp_enroll_student_direct', [ __CLASS__, 'handle_enroll_student_direct' ] );
        add_action( 'admin_post_stp_assign_enrollment_coach', [ __CLASS__, 'handle_assign_enrollment_coach' ] );
        add_action( 'wp_ajax_stp_enroll_student', [ __CLASS__, 'ajax_enroll_student' ] );
        add_action( 'wp_ajax_stp_approve_lesson', [ __CLASS__, 'ajax_approve_lesson' ] );
    }

    // ────────────────────────────────────────────────────────────────
    // منوها
    // ────────────────────────────────────────────────────────────────

    public static function add_menus(): void {
        /* دروازهٔ هر زیرمنو باید با capability ثبت همان زیرمنو یکی باشد.
         * پیش‌تر اینجا یک دروازهٔ واحد manage_stp_users بود، در حالی که سه زیرمنو
         * با سه capability متفاوت ثبت می‌شدند؛ نتیجه: مربی (stp_view_all_attempts)
         * هرگز «ثبت‌نام دانش‌آموز» و «آمادگی پیش از جلسه» را نمی‌دید. */
        if ( current_user_can('stp_manage_contents') ) {
            add_submenu_page(
                'stp-dashboard',
                'دوره‌ها',
                '📚 دوره‌ها',
                'stp_manage_contents',
                'stp-courses',
                [ __CLASS__, 'page_courses' ]
            );
        }

        /* فاز ۲ نقشه‌راه: ثبت‌نامِ مستقیمِ دانش‌آموز — بدونِ نیاز به ساختنِ اتاق.
         * برای مربی (stp_view_all_attempts) و مدیر (manage_stp_users) در دسترس است. */
        $can_view_attempts = current_user_can( 'stp_view_all_attempts' );
        $can_manage_users  = current_user_can( 'manage_stp_users' );
        if ( $can_view_attempts || $can_manage_users ) {
            // مدیر صفحه را با capability خودش می‌بیند؛ مربی همچنان با مجوز اختصاصی خودش.
            $enroll_capability = $can_manage_users ? 'manage_stp_users' : 'stp_view_all_attempts';
            add_submenu_page(
                'stp-dashboard',
                'ثبت‌نامِ مستقیمِ دانش‌آموز',
                '➕ ثبت‌نامِ دانش‌آموز',
                $enroll_capability,
                'stp-enroll',
                [ __CLASS__, 'page_enroll' ]
            );
        }

        if ( $can_view_attempts ) {
            // نمای آماده‌سازی جلسه برای مربی: فقط خواندنی و محدود به دوره‌های assigned.
            add_submenu_page(
                'stp-dashboard',
                'آمادگی پیش از جلسه',
                '🧭 آمادگی پیش از جلسه',
                'stp_view_all_attempts',
                'stp-coach-plans',
                [ __CLASS__, 'page_coach_plans' ]
            );
        }
    }

    // ────────────────────────────────────────────────────────────────
    // صفحه لیست دوره‌ها
    // ────────────────────────────────────────────────────────────────

    public static function page_courses(): void {
        if ( ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' );
        $action = $_GET['stp_action'] ?? 'list';
        switch ( $action ) {
            case 'edit':        self::page_edit_course(); break;
            case 'lessons':     self::page_lessons();     break;
            case 'edit_lesson': self::page_edit_lesson(); break;
            case 'plan':        self::page_lesson_plan(); break;
            default:            self::page_list_courses();
        }
    }

    // ── لیست دوره‌ها ────────────────────────────────────────────────
    private static function page_list_courses(): void {
        $args = [ 'status' => 'all' ];
        if ( ! current_user_can( 'manage_stp_users' ) ) $args['created_by'] = get_current_user_id();
        $data = STP_DB_V2::get_courses( $args );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1 class="wp-heading-inline">📚 دوره‌ها</h1>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-courses&stp_action=edit' ) ); ?>"
               class="page-title-action">+ دوره جدید</a>
            <hr class="wp-header-end">

            <?php if ( empty( $data['items'] ) ) : ?>
                <div class="notice notice-info"><p>هنوز هیچ دوره‌ای ساخته نشده. دوره اول را بسازید!</p></div>
            <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:16px">
                <thead><tr>
                    <th style="width:50px">ID</th>
                    <th>عنوان دوره</th>
                    <th>گروه سنی</th>
                    <th>جنسیت</th>
                    <th>درس‌ها</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr></thead>
                <tbody>
                <?php foreach ( $data['items'] as $course ) : ?>
                    <tr>
                        <td><code><?php echo $course->id; ?></code></td>
                        <td><strong><?php echo esc_html( $course->title ); ?></strong></td>
                        <td><?php echo esc_html( $course->age_group ); ?></td>
                        <td><?php echo $course->gender === 'mixed' ? 'مختلط' : 'تک‌جنس'; ?></td>
                        <td><?php echo (int) $course->total_lessons; ?></td>
                        <td>
                            <span style="
                                padding:2px 10px;border-radius:12px;font-size:12px;
                                background:<?php echo $course->status==='active'?'#EAF3DE':'#f0f0f0'; ?>;
                                color:<?php echo $course->status==='active'?'#27500A':'#666'; ?>;
                            "><?php echo $course->status === 'active' ? 'فعال' : 'پیش‌نویس'; ?></span>
                            <?php if ( $course->validation_status === 'needs_reapproval' ) : ?>
                                <span title="پس از تأییدِ ناظر ویرایش شده و منتظرِ بازبینیِ مجدد است" style="
                                    padding:2px 10px;border-radius:12px;font-size:12px;
                                    background:#fff3cd;color:#856404;margin-inline-start:4px;
                                ">⚠️ نیازمندِ بازبینیِ مجدد</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=edit&id={$course->id}"); ?>">ویرایش</a>
                            &nbsp;|&nbsp;
                            <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=lessons&course_id={$course->id}"); ?>">درس‌ها</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── فرم ویرایش/ساخت دوره ───────────────────────────────────────
    private static function page_edit_course(): void {
        $id     = intval( $_GET['id'] ?? 0 );
        $course = $id ? STP_DB_V2::get_course( $id ) : null;
        if ( $id && ( ! $course || ( ! current_user_can( 'manage_stp_users' ) && (int) $course->created_by !== get_current_user_id() ) ) ) wp_die( 'دوره پیدا نشد یا مالکیت آن معتبر نیست.' );
        $title  = $course ? 'ویرایش دوره' : 'دوره جدید';

        // لیست مهارت‌ها برای dropdown
        $skills = STP_DB_V2::get_skills_simple();
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:780px">
            <h1><?php echo $title; ?></h1>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field( 'stp_save_course' ); ?>
                <input type="hidden" name="action" value="stp_save_course">
                <?php if ( $id ) : ?>
                    <input type="hidden" name="course_id" value="<?php echo $id; ?>">
                <?php endif; ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th><label>عنوان دوره *</label></th>
                        <td><input type="text" name="title" class="large-text" required
                            value="<?php echo esc_attr( $course->title ?? '' ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>توضیحات</label></th>
                        <td><textarea name="description" class="large-text" rows="4"><?php
                            echo esc_textarea( $course->description ?? '' );
                        ?></textarea></td>
                    </tr>
                    <tr>
                        <th><label>مهارت اصلی</label></th>
                        <td>
                            <select name="skill_id" class="regular-text">
                                <option value="0">— انتخاب کنید —</option>
                                <?php foreach ( $skills as $skill ) : ?>
                                    <option value="<?php echo $skill->id; ?>"
                                        <?php selected( $course->skill_id ?? 0, $skill->id ); ?>>
                                        <?php echo esc_html( $skill->title ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>گروه سنی</label></th>
                        <td>
                            <select name="age_group" class="regular-text">
                                <?php foreach ( [ '7-9','10-12','13-15','16-18' ] as $ag ) : ?>
                                    <option value="<?php echo $ag; ?>"
                                        <?php selected( $course->age_group ?? '7-9', $ag ); ?>>
                                        <?php echo $ag; ?> سال
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>جنسیت کلاس</label></th>
                        <td>
                            <select name="gender" class="regular-text">
                                <option value="mixed" <?php selected( $course->gender ?? 'mixed', 'mixed' ); ?>>مختلط (زیر ۱۳ سال)</option>
                                <option value="male"  <?php selected( $course->gender ?? '', 'male' ); ?>>پسرانه</option>
                                <option value="female"<?php selected( $course->gender ?? '', 'female' ); ?>>دخترانه</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>قالب درخت</label></th>
                        <td>
                            <select name="tree_style" class="regular-text">
                                <option value="default"  <?php selected( $course->tree_style ?? 'default', 'default' ); ?>>درخت پایه</option>
                                <option value="palm"     <?php selected( $course->tree_style ?? '', 'palm' ); ?>>نخل</option>
                                <option value="olive"    <?php selected( $course->tree_style ?? '', 'olive' ); ?>>زیتون</option>
                                <option value="pomegranate" <?php selected( $course->tree_style ?? '', 'pomegranate' ); ?>>انار</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>قهرمان قرآنی</label></th>
                        <td>
                            <input type="text" name="quranic_hero" class="regular-text"
                                value="<?php echo esc_attr( $course->quranic_hero ?? '' ); ?>"
                                placeholder="مثال: حضرت یوسف (ع) — الگوی عفو و پاکدامنی">
                            <p class="description">الگوی قرآنی/روایی این مهارت که دانش‌آموز با او همذات‌پنداری می‌کند (مثلاً صداقت ← پیامبر امین، صبر ← حضرت ایوب).</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label>راهنمای والدین (تب همراهی)</label></th>
                        <td>
                            <textarea name="parent_guidance" class="large-text" rows="4"
                                placeholder="چند جمله‌ی گرم و عملی برای والدین: در طول این دوره چطور فرزندشان را همراهی کنند؟ چه بگویند، چه نگویند؟"><?php echo esc_textarea( $course->parent_guidance ?? '' ); ?></textarea>
                            <p class="description">این متن در پنل والدین، تب «همراهی» نمایش داده می‌شود تا والدین، همیارِ تربیتی باشند نه فقط ناظر.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label>تعداد درس‌ها</label></th>
                        <td><input type="number" name="total_lessons" min="1" max="100"
                            value="<?php echo intval( $course->total_lessons ?? 21 ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>فاصله زمانی بین درس‌ها</label></th>
                        <td>
                            <input type="number" name="pace_days" min="0" max="7"
                                value="<?php echo intval( $course->pace_days ?? 1 ); ?>">
                            <p class="description">روز — ۱ = یک روز بین هر درس (توصیه‌شده)</p>
                        </td>
                    </tr>
                    <?php if ( $id ) : ?>
                    <tr>
                        <th><label>وضعیت</label></th>
                        <td>
                            <select name="status" class="regular-text">
                                <option value="draft"  <?php selected( $course->status, 'draft' ); ?>>پیش‌نویس</option>
                                <option value="active" <?php selected( $course->status, 'active' ); ?>>فعال</option>
                                <option value="archived" <?php selected( $course->status, 'archived' ); ?>>بایگانی</option>
                            </select>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>

                <?php submit_button( $id ? 'ذخیره تغییرات' : 'ساخت دوره' ); ?>
                <a href="<?php echo admin_url('admin.php?page=stp-courses'); ?>" class="button">انصراف</a>
            </form>
        </div>
        <?php
    }

    // ── لیست درس‌های یک دوره ────────────────────────────────────────
    private static function page_lessons(): void {
        $course_id = intval( $_GET['course_id'] ?? 0 );
        $course    = STP_DB_V2::get_course( $course_id );
        if ( ! $course || ( ! current_user_can( 'manage_stp_users' ) && (int) $course->created_by !== get_current_user_id() ) ) { echo '<div class="wrap stp-admin"><p>دوره پیدا نشد یا دسترسی ندارید.</p></div>'; return; }

        $lessons = STP_DB_V2::get_lessons_by_course( $course_id );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>📖 درس‌های دوره: <?php echo esc_html( $course->title ); ?></h1>
            <?php if ( ! empty( $course->quranic_hero ) ) : ?>
                <p style="background:#fff8e1;border-right:4px solid #ffb300;padding:8px 14px;border-radius:4px;display:inline-block;margin:6px 0">
                    🕌 قهرمان قرآنی این مهارت: <strong><?php echo esc_html( $course->quranic_hero ); ?></strong>
                </p>
            <?php endif; ?>
            <br>
            <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=edit_lesson&course_id={$course_id}"); ?>"
               class="page-title-action">+ درس جدید</a>
            <hr class="wp-header-end">

            <?php if ( empty( $lessons ) ) : ?>
                <div class="notice notice-info"><p>هنوز هیچ درسی برای این دوره اضافه نشده.</p></div>
            <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:16px">
                <thead><tr>
                    <th style="width:50px">شماره</th>
                    <th>عنوان درس</th>
                    <th style="width:90px">مرحله</th>
                    <th>محتوای بازی</th>
                    <th>طرح درس</th>
                    <th>عملیات</th>
                </tr></thead>
                <tbody>
                <?php
                $stage_labels = STP_DB_V2::stages();
                $stage_colors = ['awakening'=>'#42a5f5','recognition'=>'#66bb6a','practice'=>'#ffa726','consolidation'=>'#ab47bc'];
                foreach ( $lessons as $lesson ) : ?>
                    <tr>
                        <td style="font-weight:bold;color:#2271b1"><?php echo $lesson->lesson_number; ?></td>
                        <td><?php echo esc_html( $lesson->title ); ?></td>
                        <td>
                            <?php $st = $lesson->stage ?? 'awakening'; ?>
                            <span style="background:<?php echo $stage_colors[$st] ?? '#999'; ?>;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px">
                                <?php echo esc_html( $stage_labels[$st] ?? $st ); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ( $lesson->content_id ) : ?>
                                <code>#<?php echo $lesson->content_id; ?></code>
                            <?php else : ?>
                                <span style="color:#ccc">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ( $lesson->goals ) : ?>
                                <span style="color:#27500A">✓ تکمیل</span>
                            <?php else : ?>
                                <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=plan&lesson_id={$lesson->id}"); ?>"
                                   style="color:#d63638">⚠ ناقص</a>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=edit_lesson&course_id={$course_id}&lesson_id={$lesson->id}"); ?>">ویرایش</a>
                            &nbsp;|&nbsp;
                            <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=plan&lesson_id={$lesson->id}"); ?>">طرح درس</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <p style="margin-top:16px">
                <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=edit&id={$course_id}"); ?>"
                   class="button">← برگشت به دوره</a>
            </p>
        </div>
        <?php
    }

    // ── فرم افزودن/ویرایش درس ──────────────────────────────────────
    private static function page_edit_lesson(): void {
        global $wpdb;
        $course_id = intval( $_GET['course_id'] ?? 0 );
        $lesson_id = intval( $_GET['lesson_id'] ?? 0 );
        $course    = STP_DB_V2::get_course( $course_id );
        if ( ! $course || ( ! current_user_can( 'manage_stp_users' ) && (int) $course->created_by !== get_current_user_id() ) ) { echo '<div class="wrap stp-admin"><p>دوره پیدا نشد یا دسترسی ندارید.</p></div>'; return; }

        $lesson  = $lesson_id ? STP_DB_V2::get_lesson( $lesson_id ) : null;
        $stages  = STP_DB_V2::stages();
		$game_packages = [];
		if ( class_exists( 'STP_Schema' ) && STP_Schema::table_exists( 'stp_game_packages' ) ) {
			$game_packages = $wpdb->get_results( "SELECT id, slug, title FROM {$wpdb->prefix}stp_game_packages WHERE review_status = 'approved' ORDER BY title ASC" ) ?: [];
		}

        // مرحله‌ی پیشنهادی برای درس جدید بر اساس شماره و الگوی ۵+۵+۷+۴
        $next_num = $lesson->lesson_number ?? ( count( STP_DB_V2::get_lessons_by_course( $course_id ) ) + 1 );
        $cur_stage = $lesson->stage ?? STP_DB_V2::suggest_stage( $next_num, intval( $course->total_lessons ?: 21 ) );
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:700px">
            <h1><?php echo $lesson_id ? '✏️ ویرایش درس' : '➕ درس جدید'; ?></h1>
            <p style="color:#666">دوره: <strong><?php echo esc_html( $course->title ); ?></strong></p>

            <div style="background:#e8f5e9;border-right:4px solid #28a745;padding:10px 15px;margin-bottom:20px;border-radius:4px;font-size:13px">
                🌱 <strong>مدل چهار مرحله‌ای دوره (۲۱ درس):</strong>
                بیداری (درس ۱–۵) ← شناخت (۶–۱۰) ← تمرین (۱۱–۱۷) ← تثبیت (۱۸–۲۱).
                مرحله‌ی پیشنهادی برای این درس به‌صورت خودکار انتخاب شده؛ در صورت نیاز تغییر دهید.
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field( 'stp_save_lesson' ); ?>
                <input type="hidden" name="action"    value="stp_save_lesson">
                <input type="hidden" name="course_id" value="<?php echo $course_id; ?>">
                <?php if ( $lesson_id ) : ?>
                    <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">
                <?php endif; ?>

                <table class="form-table">
                    <tr>
                        <th><label>شماره درس</label></th>
                        <td><input type="number" name="lesson_number" min="1" max="100" required
                            value="<?php echo intval( $lesson->lesson_number ?? $next_num ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>عنوان درس</label></th>
                        <td><input type="text" name="title" class="large-text" required
                            value="<?php echo esc_attr( $lesson->title ?? '' ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>مرحله‌ی دوره</label></th>
                        <td>
                            <select name="stage" class="regular-text">
                                <?php foreach ( $stages as $val => $label ) : ?>
                                    <option value="<?php echo $val; ?>" <?php selected( $cur_stage, $val ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">جایگاه این درس در قوس تربیتی دوره.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label>شناسه محتوای بازی</label></th>
                        <td><input type="number" name="content_id" min="0"
                            value="<?php echo intval( $lesson->content_id ?? 0 ); ?>">
                            <p class="description">۰ یعنی هنوز محتوایی متصل نشده.</p></td>
                    </tr>
                    <tr>
                        <th><label for="content_type">نوع اجرای درس</label></th>
                        <td><select name="content_type" id="content_type" class="regular-text">
                            <option value="inline" <?php selected( (string) ( $lesson->content_type ?? 'inline' ), 'inline' ); ?>>محتوای تعاملی داخلی</option>
                            <option value="external" <?php selected( (string) ( $lesson->content_type ?? 'inline' ), 'external' ); ?>>بازی خارجیِ تأییدشده</option>
                        </select><p class="description">برای بازی خارجی، محتوای داخلی درس حفظ می‌شود اما هنگام اجرای دانش‌آموز، بستهٔ تأییدشده اجرا خواهد شد.</p></td>
                    </tr>
                    <tr>
                        <th><label for="game_package_id">بستهٔ بازی</label></th>
                        <td><select name="game_package_id" id="game_package_id" class="regular-text">
                            <option value="0">— انتخاب بستهٔ تأییدشده —</option>
                            <?php foreach ( $game_packages as $game_package ) : ?>
                                <option value="<?php echo (int) $game_package->id; ?>" <?php selected( (int) ( $lesson->game_package_id ?? 0 ), (int) $game_package->id ); ?>><?php echo esc_html( $game_package->title . ' (' . $game_package->slug . ')' ); ?></option>
                            <?php endforeach; ?>
                        </select><?php if ( empty( $game_packages ) ) : ?><p class="description">هنوز بستهٔ تأییدشده‌ای وجود ندارد. ابتدا بسته را ثبت و تأیید کنید.</p><?php endif; ?></td>
                    </tr>
                    <tr>
                        <th><label>قفل تا درس شماره</label></th>
                        <td><input type="number" name="unlock_after" min="0"
                            value="<?php echo intval( $lesson->unlock_after ?? max(0,$next_num-1) ); ?>"></td>
                    </tr>
                </table>

                <?php submit_button( $lesson_id ? 'ذخیره تغییرات' : 'افزودن درس' ); ?>
                <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=lessons&course_id={$course_id}"); ?>"
                   class="button">← انصراف</a>
            </form>
        </div>
        <?php
    }

    public static function handle_save_lesson(): void {
        check_admin_referer( 'stp_save_lesson' );
        if ( ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' );

        global $wpdb;
        $course_id = intval( $_POST['course_id'] );
        $course = STP_DB_V2::get_course( $course_id );
        if ( ! $course || ( ! current_user_can( 'manage_stp_users' ) && (int) $course->created_by !== get_current_user_id() ) ) wp_die( 'مالکیت دوره معتبر نیست.' );
        $lesson_id = intval( $_POST['lesson_id'] ?? 0 );
		$content_type = sanitize_key( $_POST['content_type'] ?? 'inline' );
		if ( ! in_array( $content_type, [ 'inline', 'external' ], true ) ) wp_die( 'نوع محتوای درس نامعتبر است.' );
		$game_package_id = absint( $_POST['game_package_id'] ?? 0 );
		if ( $content_type === 'external' ) {
			$package = $wpdb->get_row( $wpdb->prepare( "SELECT id, slug, base_path, entry FROM {$wpdb->prefix}stp_game_packages WHERE id = %d AND review_status = 'approved'", $game_package_id ) );
			if ( ! $package || ! STP_Game_Packages::is_runnable( $game_package_id ) || ! STP_Game_Packages::is_safe_path( (string) $package->base_path, (string) $package->entry ) || ! is_file( STP_PATH . (string) $package->base_path . ltrim( (string) $package->entry, '/' ) ) ) wp_die( 'برای اتصال درس باید یک بستهٔ بازیِ تأییدشده و قابل اجرا انتخاب شود.' );
		} else {
			$game_package_id = 0;
		}
        $data = [
            'course_id'     => $course_id,
            'lesson_number' => intval( $_POST['lesson_number'] ),
            'title'         => sanitize_text_field( $_POST['title'] ),
            'stage'         => sanitize_text_field( $_POST['stage'] ?? 'awakening' ),
            'content_id'    => intval( $_POST['content_id']   ?? 0 ),
            'content_type'  => $content_type,
            'game_package_id' => $game_package_id,
            'unlock_after'  => intval( $_POST['unlock_after'] ?? 1 ),
        ];

        if ( $lesson_id ) {
            STP_DB_V2::update_lesson( $lesson_id, $data );
            /* اصلاحِ این دور: علاوه‌بر پرچمِ سطحِ دوره، خودِ درس هم اگر approved
             * بود، به pending برمی‌گردد — این همان گلوگاهِ واقعی است که
             * enroll_student() به آن نگاه می‌کند. */
            STP_DB_V2::flag_lesson_edited( $lesson_id );
        } else {
            STP_DB_V2::insert_lesson( $data );
        }
        self::flag_for_reapproval_if_needed( $course_id );
        wp_redirect( admin_url( "admin.php?page=stp-courses&stp_action=lessons&course_id={$course_id}&saved=1" ) );
        exit;
    }

    /**
     * نمای خواندنیِ مربی برای آماده‌سازی جلسه.
     * دامنهٔ خواندن فقط enrollmentهای فعالِ همین مربی است؛ هیچ فرم ویرایشی در این نما نیست.
     */
    public static function page_coach_plans(): void {
        if ( ! current_user_can( 'stp_view_all_attempts' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی ندارید' );
        }
        global $wpdb;
        $uid = get_current_user_id();
        $courses = $wpdb->get_results( $wpdb->prepare(
            "SELECT DISTINCT c.id,c.title,c.age_group
             FROM {$wpdb->prefix}stp_courses c
             JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id=c.id
             WHERE e.coach_id=%d AND e.status='active' ORDER BY c.title ASC", $uid
        ) ) ?: [];
        ?>
        <div class="wrap stp-admin stp-coach-prep" dir="rtl" style="max-width:1100px">
            <h1>🧭 آمادگی پیش از جلسه</h1>
            <p style="color:#58675d">اینجا خلاصهٔ عملی هر درس را پیش از جلسه می‌بینید: پرسش‌هایی که باید آماده پاسخ‌گویی به آن‌ها باشید، چالش‌های ذهنی و پاسخ‌های ثبت‌شدهٔ دانش‌آموزان.</p>
            <?php if ( ! $courses ) : ?>
                <div class="notice notice-info"><p>هنوز دوره‌ای با دانش‌آموز فعال به شما سپرده نشده است.</p></div>
            <?php endif; ?>
            <?php foreach ( $courses as $course ) :
                $lessons = $wpdb->get_results( $wpdb->prepare(
                    "SELECT id,lesson_number,title FROM {$wpdb->prefix}stp_lessons
                     WHERE course_id=%d AND status='active' ORDER BY lesson_number ASC", $course->id
                ) ) ?: [];
            ?>
            <section class="stp-coach-prep-course" style="background:#fff;border:1px solid #dce9de;border-radius:14px;padding:16px 18px;margin:0 0 18px;box-shadow:0 3px 12px rgba(20,83,42,.07)">
                <h2 style="margin:0 0 12px;color:#14532a;font-size:18px">🌳 <?php echo esc_html($course->title); ?> <small style="font-size:12px;color:#708176;font-weight:400">گروه <?php echo esc_html($course->age_group); ?></small></h2>
                <?php if ( ! $lessons ) : ?><p style="color:#77857c">برای این دوره هنوز درس فعالی ثبت نشده است.</p><?php endif; ?>
                <?php foreach ( $lessons as $lesson ) :
                    $plan = STP_DB_V2::get_lesson_plan( (int) $lesson->id );
                    $questions = $wpdb->get_results( $wpdb->prepare(
                        "SELECT q.question,q.hint,q.question_type
                         FROM {$wpdb->prefix}stp_open_questions q
                         WHERE q.lesson_id=%d AND q.is_active=1 ORDER BY q.id ASC", $lesson->id
                    ) ) ?: [];
                    $responses = $wpdb->get_results( $wpdb->prepare(
                        "SELECT DISTINCT r.response,q.question,u.display_name,r.created_at
                         FROM {$wpdb->prefix}stp_oq_responses r
                         JOIN {$wpdb->prefix}stp_open_questions q ON q.id=r.question_id
                         JOIN {$wpdb->users} u ON u.ID=r.student_id
                         JOIN {$wpdb->prefix}stp_enrollments e ON e.student_id=r.student_id AND e.course_id=%d
                         WHERE r.lesson_id=%d AND e.coach_id=%d AND e.status='active'
                         ORDER BY r.created_at DESC LIMIT 12", $course->id, $lesson->id, $uid
                    ) ) ?: [];
                    $challenges = $wpdb->get_results( $wpdb->prepare(
                        "SELECT DISTINCT c.title,c.description,c.challenge_type,c.real_world
                         FROM {$wpdb->prefix}stp_challenges c WHERE c.lesson_id=%d AND c.is_active=1 ORDER BY c.id ASC", $lesson->id
                    ) ) ?: [];
                    $submissions = $wpdb->get_results( $wpdb->prepare(
                        "SELECT DISTINCT s.content_text,c.title AS challenge_title,u.display_name,s.created_at,s.status
                         FROM {$wpdb->prefix}stp_challenge_submissions s
                         JOIN {$wpdb->prefix}stp_challenges c ON c.id=s.challenge_id
                         JOIN {$wpdb->users} u ON u.ID=s.student_id
                         JOIN {$wpdb->prefix}stp_enrollments e ON e.student_id=s.student_id AND e.course_id=%d
                         WHERE s.lesson_id=%d AND e.coach_id=%d AND e.status='active'
                         ORDER BY s.created_at DESC LIMIT 12", $course->id, $lesson->id, $uid
                    ) ) ?: [];
                    $plan_sections = [
                        'probable_questions' => [ '❓', 'پرسش‌های احتمالی و پاسخ پیشنهادی' ],
                        'understanding_signals' => [ '🔍', 'نشانهٔ فهم یا سردرگمی' ],
                        'learner_profile' => [ '👤', 'شناخت یادگیرنده' ],
                        'goals' => [ '🎯', 'هدف جلسه' ],
                        'emotional_map' => [ '💓', 'نقشهٔ احساسی' ],
                        'real_world_bridge' => [ '🌍', 'پل به زندگی واقعی' ],
                    ];
                ?>
                <details class="stp-coach-prep-lesson" style="border:1px solid #e5eee6;border-radius:10px;margin:0 0 10px;background:#fbfefb">
                    <summary style="cursor:pointer;padding:12px 14px;font-weight:700;color:#1b5e20">📘 درس <?php echo (int)$lesson->lesson_number; ?>: <?php echo esc_html($lesson->title); ?> <span style="float:left;font-size:12px;color:#75857a;font-weight:400">باز کردن برگهٔ جلسه</span></summary>
                    <div style="padding:0 14px 14px">
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:9px;margin-top:10px">
                        <?php foreach ( $plan_sections as $key => $label ) : $value = trim((string)($plan->$key ?? '')); if ( $value === '' ) continue; ?>
                            <div style="background:#fff;border:1px solid #e3ece5;border-radius:8px;padding:9px 10px"><strong style="font-size:12px;color:#14532a"><?php echo esc_html($label[0].' '.$label[1]); ?></strong><div style="font-size:12px;line-height:1.8;margin-top:4px"><?php echo wp_kses_post(wpautop($value)); ?></div></div>
                        <?php endforeach; ?>
                        </div>
                        <?php if ( ! $plan || (string)($plan->probable_questions ?? '') === '' ) : ?><p style="font-size:12px;color:#9a6a00;background:#fff8e1;border-radius:7px;padding:8px;margin:10px 0 0">برای این درس پاسخ پیشنهادیِ مربی ثبت نشده است؛ پرسش‌های زیر را برای شروع گفت‌وگو مرور کنید.</p><?php endif; ?>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:10px;margin-top:12px">
                            <div style="background:#f2f8ff;border-right:4px solid #4b8bd8;border-radius:8px;padding:10px"><strong>🧠 پرسش‌های آمادهٔ درس (<?php echo number_format_i18n(count($questions)); ?>)</strong><?php if($questions): ?><ul style="font-size:12px;line-height:1.8;margin:7px 0 0;padding-right:18px"><?php foreach($questions as $q): ?><li><?php echo esc_html($q->question); ?><?php if($q->hint): ?><br><small style="color:#55708e">راهنما: <?php echo esc_html($q->hint); ?></small><?php endif; ?></li><?php endforeach; ?></ul><?php else: ?><p style="font-size:12px;color:#667;margin-bottom:0">سؤال باز ثبت نشده است.</p><?php endif; ?></div>
                            <div style="background:#fff8ee;border-right:4px solid #d69e2e;border-radius:8px;padding:10px"><strong>🧩 چالش‌های ذهنی (<?php echo number_format_i18n(count($challenges)); ?>)</strong><?php if($challenges): ?><ul style="font-size:12px;line-height:1.8;margin:7px 0 0;padding-right:18px"><?php foreach($challenges as $c): ?><li><b><?php echo esc_html($c->title); ?></b><?php if($c->description): ?> — <?php echo esc_html(wp_trim_words(wp_strip_all_tags($c->description),24)); ?><?php endif; ?></li><?php endforeach; ?></ul><?php else: ?><p style="font-size:12px;color:#667;margin-bottom:0">چالش فعالی ثبت نشده است.</p><?php endif; ?></div>
                        </div>
                        <div style="margin-top:12px;background:#f7f5ff;border-right:4px solid #8064a2;border-radius:8px;padding:10px"><strong>💬 آنچه دانش‌آموزان نوشته‌اند (<?php echo number_format_i18n(count($responses)); ?>)</strong><?php if($responses): ?><div style="margin-top:7px"><?php foreach($responses as $r): ?><div style="border-top:1px solid #e5def1;padding:6px 0;font-size:12px"><b><?php echo esc_html($r->display_name); ?>:</b> <?php echo esc_html(wp_trim_words($r->response,40)); ?><br><small style="color:#756982">در پاسخ به: <?php echo esc_html(wp_trim_words($r->question,16)); ?></small></div><?php endforeach; ?></div><?php else: ?><p style="font-size:12px;color:#667;margin-bottom:0">هنوز پاسخی از دانش‌آموزان این مربی برای این درس ثبت نشده است.</p><?php endif; ?></div>
                        <?php if ( $submissions ) : ?><div style="margin-top:10px;background:#f4fbf4;border-right:4px solid #3d8b50;border-radius:8px;padding:10px"><strong>📮 پاسخ‌های چالش (<?php echo number_format_i18n(count($submissions)); ?>)</strong><?php foreach($submissions as $sub): ?><div style="border-top:1px solid #dcebdd;padding:6px 0;font-size:12px"><b><?php echo esc_html($sub->display_name); ?></b> — <?php echo esc_html($sub->challenge_title); ?>: <?php echo esc_html(wp_trim_words($sub->content_text,36)); ?></div><?php endforeach; ?></div><?php endif; ?>
                    </div>
                </details>
                <?php endforeach; ?>
            </section>
            <?php endforeach; ?>
        </div>
        <?php
    }

    // ── فرم طرح درس ────────────────────────────────────────────────
    private static function page_lesson_plan(): void {
        $lesson_id = intval( $_GET['lesson_id'] ?? 0 );
        $lesson    = STP_DB_V2::get_lesson( $lesson_id );
        if ( ! $lesson ) { echo '<div class="wrap stp-admin"><p>درس پیدا نشد.</p></div>'; return; }

        $plan   = STP_DB_V2::get_lesson_plan( $lesson_id );
        $course = STP_DB_V2::get_course( $lesson->course_id );
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:900px">
            <h1>📋 طرح درس: <?php echo esc_html( $lesson->title ); ?></h1>
            <p style="color:#666">دوره: <strong><?php echo esc_html( $course->title ?? '—' ); ?></strong>
               — درس شماره <strong><?php echo $lesson->lesson_number; ?></strong></p>

            <div style="background:#fff8e1;border-right:4px solid #ffb300;padding:10px 15px;margin-bottom:20px;border-radius:4px">
                💡 این سند <strong>فقط برای مربی</strong> نمایش داده می‌شود و کاربر آن را نمی‌بیند.
                قبل از شروع نشست آنلاین، مربی باید این طرح را کاملاً مطالعه کرده باشد.
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field( 'stp_save_plan' ); ?>
                <input type="hidden" name="action"    value="stp_save_plan">
                <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">

                <?php
                $sections = [
                    'learner_profile' => [
                        'title' => '۱. پروفایل یادگیرنده',
                        'icon'  => '👤',
                        'desc'  => 'کاربر در این سن چه درکی از موضوع دارد؟ کجا احتمال مقاومت یا خجالت دارد؟ چه تجربه واقعی از این مهارت داشته؟',
                    ],
                    'goals' => [
                        'title' => '۲. هدف درس و خروجی مورد انتظار',
                        'icon'  => '🎯',
                        'desc'  => 'مربی این نشست را از کجا شروع می‌کند و به کجا باید برسد؟ کاربر در پایان باید چه چیزی بگوید یا انجام دهد؟',
                    ],
                    'emotional_map' => [
                        'title' => '۳. نقشه احساسی درس',
                        'icon'  => '💓',
                        'desc'  => 'درس از کجا شروع می‌شود؟ اوج احساسی کجاست؟ کاربر کجا خسته یا گیج می‌شود؟ چطور درس بسته شود تا در ذهن بماند؟',
                    ],
                    'probable_questions' => [
                        'title' => '۴. سوالات احتمالی کاربران',
                        'icon'  => '❓',
                        'desc'  => 'چه سوالاتی ممکن است کاربران بپرسند؟ پاسخ پیشنهادی به هر کدام چیست؟',
                    ],
                    'understanding_signals' => [
                        'title' => '۵. نشانه‌های فهمیدن / نفهمیدن',
                        'icon'  => '🔍',
                        'desc'  => 'اگر کاربر این را گفت یعنی فهمیده: ... اگر این را گفت یعنی هنوز نفهمیده و باید این مسیر را بروی: ...',
                    ],
                    'real_world_bridge' => [
                        'title' => '۶. پل به دنیای واقعی',
                        'icon'  => '🌍',
                        'desc'  => 'یک موقعیت ملموس از زندگی روزمره همین سن که این مهارت در آن ظاهر می‌شود — نه مثال کتابی.',
                    ],
                    'between_session_task' => [
                        'title' => '۷. مأموریت بین‌جلسه‌ای',
                        'icon'  => '🎯',
                        'desc'  => 'یک کار کوچک در دنیای واقعی که کاربر تا جلسه بعد انجام می‌دهد و عکس یا صدایش را می‌فرستد.',
                    ],
                    'approval_criteria' => [
                        'title' => '۸. معیار تأیید نهایی (چک‌لیست مربی)',
                        'icon'  => '✅',
                        'desc'  => 'مربی چه زمانی این درس را برای یک کاربر «تکمیل‌شده» می‌داند؟ صریح و دقیق بنویسید.',
                    ],
                    'prev_lesson_link' => [
                        'title' => '۹. ارتباط با درس قبلی',
                        'icon'  => '←',
                        'desc'  => 'این درس روی چه پایه‌ای بنا می‌شود؟ اگر کاربر درس قبل را خوب نفهمیده، ابتدا چه سوالی بپرس؟',
                    ],
                    'next_lesson_link' => [
                        'title' => '۱۰. ارتباط با درس بعدی',
                        'icon'  => '→',
                        'desc'  => 'این درس پایه کدام درس بعدی است؟ اگر وقت دارید کدام نکته را هم لمس کنید؟',
                    ],
                    'mother_ayah' => [
                        'title' => '۱۱. آیه/روایت مادر',
                        'icon'  => '🕌',
                        'desc'  => 'آیه یا روایتِ محوریِ این مهارت که ریشه‌ی دینی آن است. (متن، ترجمه، و یک جمله توضیح کاربردی برای همین سن.) این لنگرگاه معنویِ درس است.',
                    ],                    'moral_traps' => [
                        'title' => '۱۲. دام‌های اخلاقی رایج این سن',
                        'icon'  => '⚠️',
                        'desc'  => 'برداشت‌های غلط یا کج‌فهمی‌های شایع این مهارت در این سن چیست؟ (مثلاً صداقت ≠ بی‌ادبی، شجاعت ≠ بی‌پروایی.) مربی چطور این دام‌ها را خنثی کند؟',
                    ],
                ];

                foreach ( $sections as $key => $sec ) :
                    $value = $plan->$key ?? '';
                    ?>
                    <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:16px 20px;margin-bottom:16px">
                        <h3 style="margin:0 0 6px;color:#1B5E20;font-size:15px">
                            <?php echo $sec['icon']; ?> <?php echo $sec['title']; ?>
                        </h3>
                        <p style="margin:0 0 10px;color:#666;font-size:12px"><?php echo $sec['desc']; ?></p>
                        <textarea name="<?php echo $key; ?>" class="large-text" rows="5"
                            style="font-family:inherit;font-size:13px;line-height:1.7"
                        ><?php echo esc_textarea( $value ); ?></textarea>

                        <?php if ( $key === 'mother_ayah' ) :
                            /* اصلاح ۱ نقدِ آموزشی: استنادِ ساختاریافته — سوره:آیه + منبع/درجه‌ی حدیث،
                             * تا بازبینیِ ناظر روی یک شناسه‌ی مشخص انجام شود، نه فقط متنِ آزاد. */
                        ?>
                        <div style="margin-top:14px;padding-top:14px;border-top:1px dashed #cfd8cf;
                                    display:grid;grid-template-columns:1fr 1fr;gap:12px">
                            <div>
                                <label style="font-size:12px;color:#444;display:block;margin-bottom:4px">
                                    نشانیِ دقیقِ آیه (سوره:آیه) — مثلاً <code>ابراهیم:24</code>
                                </label>
                                <input type="text" name="ayah_reference" class="regular-text"
                                    style="width:100%" placeholder="نام سوره:شماره آیه"
                                    value="<?php echo esc_attr( $plan->ayah_reference ?? '' ); ?>">
                            </div>
                            <div>
                                <label style="font-size:12px;color:#444;display:block;margin-bottom:4px">
                                    منبعِ حدیث (اگر روایتی هست) — مثلاً «صحیح بخاری، ۱۲۳»
                                </label>
                                <input type="text" name="hadith_source" class="regular-text"
                                    style="width:100%"
                                    value="<?php echo esc_attr( $plan->hadith_source ?? '' ); ?>">
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="font-size:12px;color:#444;display:block;margin-bottom:4px">
                                    درجه‌ی صحتِ روایت
                                </label>
                                <select name="hadith_grade" style="width:100%">
                                    <?php foreach ( STP_DB_V2::hadith_grades() as $gk => $gl ) : ?>
                                        <option value="<?php echo esc_attr($gk); ?>"
                                            <?php selected( $plan->hadith_grade ?? '', $gk ); ?>>
                                            <?php echo esc_html($gl); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p style="margin:6px 0 0;font-size:11.5px;color:#888">
                                    این سه فیلد جداگانه در صفِ ناظر برجسته نشان داده می‌شوند تا بازبینیِ
                                    دینی روی یک منبعِ مشخص انجام شود، نه حدسِ متن.
                                </p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php
                endforeach;
                ?>

                <?php submit_button( 'ذخیره طرح درس' ); ?>
                <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=lessons&course_id={$lesson->course_id}"); ?>"
                   class="button">← برگشت به درس‌ها</a>
            </form>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // ذخیره فرم‌ها
    // ────────────────────────────────────────────────────────────────

    public static function handle_save_course(): void {
        check_admin_referer( 'stp_save_course' );
        if ( ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' );

        $id = intval( $_POST['course_id'] ?? 0 );
        $data = [
            'title'         => sanitize_text_field( $_POST['title'] ),
            'description'   => wp_kses_post( $_POST['description'] ?? '' ),
            'skill_id'      => intval( $_POST['skill_id'] ?? 0 ),
            'age_group'     => sanitize_text_field( $_POST['age_group'] ),
            'gender'        => sanitize_text_field( $_POST['gender'] ),
            'tree_style'    => sanitize_text_field( $_POST['tree_style'] ),
            'quranic_hero'  => sanitize_text_field( $_POST['quranic_hero'] ?? '' ),
            'parent_guidance' => wp_kses_post( $_POST['parent_guidance'] ?? '' ),
            'total_lessons' => intval( $_POST['total_lessons'] ),
            'pace_days'     => intval( $_POST['pace_days'] ),
        ];
        if ( $id ) {
            $data['status'] = sanitize_text_field( $_POST['status'] ?? 'draft' );
            STP_DB_V2::update_course( $id, $data );
            self::flag_for_reapproval_if_needed( $id );
            wp_redirect( admin_url( "admin.php?page=stp-courses&stp_action=edit&id={$id}&updated=1" ) );
        } else {
            $new_id = STP_DB_V2::insert_course( $data );
            wp_redirect( admin_url( "admin.php?page=stp-courses&stp_action=lessons&course_id={$new_id}&created=1" ) );
        }
        exit;
    }

    public static function handle_save_plan(): void {
        check_admin_referer( 'stp_save_plan' );
        if ( ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' );

        $lesson_id = intval( $_POST['lesson_id'] );
        $fields    = [
            'learner_profile','goals','expected_output','emotional_map',
            'probable_questions','understanding_signals','real_world_bridge',
            'between_session_task','approval_criteria','prev_lesson_link','next_lesson_link',
            'mother_ayah','moral_traps',
        ];
        $data = [];
        foreach ( $fields as $f ) {
            $data[ $f ] = wp_kses_post( $_POST[ $f ] ?? '' );
        }
        /* اصلاح ۱ نقدِ آموزشی */
        $data['ayah_reference'] = sanitize_text_field( $_POST['ayah_reference'] ?? '' );
        $data['hadith_source']  = sanitize_text_field( $_POST['hadith_source']  ?? '' );
        $data['hadith_grade']   = sanitize_text_field( $_POST['hadith_grade']   ?? '' );
        STP_DB_V2::save_lesson_plan( $lesson_id, $data );

        /* اصلاح ۲ نقدِ آموزشی + یافته‌ی این دور: ویرایشِ طرحِ درسِ یک دوره‌ی
         * تأییدشده، هم دوره و هم خودِ درس را برایِ بازبینیِ مجدد پرچم‌گذاری
         * می‌کند — بدونِ این‌کار، محتوای دینی می‌توانست بعد از تأیید
         * بی‌سروصدا تغییر کند و همچنان برایِ ثبت‌نامِ دانش‌آموزانِ جدید مجاز بماند. */
        $lesson = STP_DB_V2::get_lesson( $lesson_id );
        if ( $lesson ) self::flag_for_reapproval_if_needed( (int) $lesson->course_id );
        STP_DB_V2::flag_lesson_edited( $lesson_id );

        wp_redirect( admin_url( "admin.php?page=stp-courses&stp_action=plan&lesson_id={$lesson_id}&saved=1" ) );
        exit;
    }

    /**
     * اصلاح ۲ نقدِ آموزشی — گلوگاهِ بازبینیِ مجدد.
     * اگر دوره از قبل توسطِ ناظر تأیید شده، هر ویرایشِ محتوایی آن را به
     * «نیازمندِ بازبینیِ مجدد» می‌برد و به همه‌ی ناظران اعلان می‌فرستد.
     * دوره تا زمانِ بازبینی همچنان برایِ دانش‌آموزانِ فعلی در دسترس می‌ماند
     * (status تغییر نمی‌کند)، فقط برچسبِ اعتبارسنجی به‌روز می‌شود.
     */
    private static function flag_for_reapproval_if_needed( int $course_id ): void {
        global $wpdb;
        if ( ! $course_id ) return;

        $course = $wpdb->get_row( $wpdb->prepare(
            "SELECT validation_status, title FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id
        ) );
        if ( ! $course || $course->validation_status !== 'approved' ) return;

        $wpdb->update( $wpdb->prefix . 'stp_courses', [
            'validation_status' => 'needs_reapproval',
            'validator_note'    => 'محتوا پس از تأییدِ قبلی ویرایش شده و نیازمندِ بازبینیِ مجدد است.',
        ], [ 'id' => $course_id ] );

        if ( class_exists( 'STP_Notify' ) ) {
            $validators = get_users( [ 'role' => 'stp_validator', 'fields' => 'ID' ] );
            foreach ( $validators as $vid ) {
                STP_Notify::push(
                    (int) $vid,
                    '⚠️ محتوایِ تأییدشده ویرایش شد',
                    sprintf( 'دوره‌ی «%s» پس از تأییدِ قبلی تغییر کرده و نیازمندِ بازبینیِ مجدد است.', $course->title ),
                    'warning'
                );
            }
        }
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX — تأیید درس توسط مربی
    // ────────────────────────────────────────────────────────────────

    // ────────────────────────────────────────────────────────────────
    // فاز ۲ نقشه‌راه — ثبت‌نامِ مستقیمِ دانش‌آموز (بدونِ نیاز به اتاق)
    // ────────────────────────────────────────────────────────────────

    public static function page_enroll(): void {
        /* COACH-001 — defense-in-depth: تا پیش از این، این صفحه فقط به capability
         * ثبتِ زیرمنو تکیه داشت (خط ۴۱–۴۹). اگر روزی مسیر ثبت عوض شود یا صفحه از
         * راه دیگری فراخوانی شود، خودش را محافظت می‌کند. دروازهٔ اینجا عمداً با
         * capability ثبتِ زیرمنو یکی است (همان اصل خط ۲۴–۲۷ همین فایل). */
        if ( ! current_user_can( 'stp_view_all_attempts' ) && ! current_user_can( 'manage_stp_users' ) ) {
            wp_die( 'دسترسی ندارید.' );
        }
        global $wpdb;
        $is_admin  = current_user_can( 'manage_stp_users' );
        $coach_uid = get_current_user_id();
        $msg       = sanitize_text_field( $_GET['msg'] ?? '' );

        $courses = STP_DB_V2::get_courses( [ 'status' => 'active', 'per_page' => 200 ] )['items'] ?? [];

        $search = sanitize_text_field( $_GET['s'] ?? '' );
        $like   = '%' . $wpdb->esc_like( $search ) . '%';
        /* نقش‌ها در usermeta به‌صورت serialized ذخیره می‌شوند و نام کلید
         * capabilities نیز در نصب‌های مختلف می‌تواند با prefix متفاوت باشد.
         * get_users نقش را از API وردپرس می‌گیرد و به همین دلیل فهرستِ فرم
         * ثبت‌نام بین نصب‌های معمولی و multisite خالی نمی‌ماند. */
        $student_args = [
            'number'     => 200,
            'orderby'    => 'display_name',
            'order'      => 'ASC',
            'fields'     => 'all',
        ];
        if ( $search !== '' ) {
            $student_args['search'] = '*' . $search . '*';
            $student_args['search_columns'] = [ 'user_login', 'user_email', 'display_name' ];
        }
        $students = array_values( array_filter(
            get_users( $student_args ),
            static function ( $user ) use ( $search ): bool {
                $is_student = in_array( 'stp_student', (array) $user->roles, true );
                if ( ! $is_student ) {
                    /* در multisite ممکن است capabilities با prefix دیگری
                     * ذخیره شده باشد؛ همهٔ metaهای کاربر را نیز بررسی کن. */
                    foreach ( (array) get_user_meta( $user->ID ) as $meta_key => $meta_values ) {
                        if ( strpos( (string) $meta_key, 'capabilities' ) === false ) continue;
                        foreach ( (array) $meta_values as $meta_value ) {
                            $caps = is_array( $meta_value ) ? $meta_value : maybe_unserialize( $meta_value );
                            if ( is_array( $caps ) && array_key_exists( 'stp_student', $caps ) ) { $is_student = true; break 2; }
                        }
                    }
                }
                if ( ! $is_student ) return false;
                if ( $search === '' ) return true;
                $haystack = strtolower( $user->display_name . ' ' . $user->user_email . ' ' . $user->user_login );
                return strpos( $haystack, strtolower( $search ) ) !== false;
            }
        ) );
        if ( empty( $students ) ) {
            /* fallback برای سایت‌هایی که نقش سفارشی روی blog دیگری ثبت شده
             * اما کاربر در جدول فعلی users قابل انتخاب است. */
            $meta_like = '%' . $wpdb->esc_like( 'capabilities' );
            $role_like = '%' . $wpdb->esc_like( 'stp_student' ) . '%';
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT DISTINCT u.ID, u.display_name, u.user_email
                 FROM {$wpdb->users} u
                 JOIN {$wpdb->usermeta} um ON um.user_id=u.ID
                 WHERE um.meta_key LIKE %s AND um.meta_value LIKE %s
                   AND ( u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s )
                 ORDER BY u.display_name ASC LIMIT 50",
                $meta_like, $role_like, $like, $like, $like
            ) );
        }

        $coaches = $is_admin ? $wpdb->get_results(
            "SELECT u.ID, u.display_name FROM {$wpdb->prefix}users u
             JOIN {$wpdb->prefix}usermeta um ON um.user_id=u.ID
                  AND um.meta_key='{$wpdb->prefix}capabilities'
                  AND um.meta_value LIKE '%stp_coach%'
             ORDER BY u.display_name ASC LIMIT 100"
        ) : [];

        // فهرستِ ثبت‌نام‌های اخیر — برای مربی فقط دانش‌آموزانِ خودش، برای مدیر همه
        $where_recent = $is_admin ? '' : $wpdb->prepare( 'WHERE e.coach_id=%d', $coach_uid );
        $recent = $wpdb->get_results(
            "SELECT e.*, c.title AS course_title, u.display_name AS student_name,
                    assigned_coach.display_name AS coach_name
             FROM {$wpdb->prefix}stp_enrollments e
             JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
             JOIN {$wpdb->prefix}users u ON u.ID=e.student_id
             LEFT JOIN {$wpdb->prefix}users assigned_coach ON assigned_coach.ID=e.coach_id
             $where_recent
             ORDER BY e.enrolled_at DESC LIMIT 20"
        );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1 class="wp-heading-inline">➕ ثبت‌نامِ مستقیمِ دانش‌آموز</h1>
            <p class="description">دانش‌آموز را بدونِ نیاز به ساختنِ یک اتاق/کلاسِ آنلاین، مستقیماً در یک دوره ثبت‌نام کنید.</p>
            <hr class="wp-header-end">

            <?php if ( $msg === 'done' ) : ?>
                <div class="notice notice-success is-dismissible"><p>دانش‌آموز با موفقیت ثبت‌نام شد و درسِ اول برایش باز شد.</p></div>
            <?php elseif ( $msg === 'exists' ) : ?>
                <div class="notice notice-info is-dismissible"><p>این دانش‌آموز از قبل در این دوره ثبت‌نام دارد.</p></div>
            <?php elseif ( $msg === 'gender' ) : ?>
                <div class="notice notice-error is-dismissible"><p>به‌دلیلِ قانونِ جنسیتیِ سنینِ ۱۳+، این دانش‌آموز نمی‌تواند در این دوره ثبت‌نام شود.</p></div>
            <?php elseif ( $msg === 'error' ) : ?>
                <div class="notice notice-error is-dismissible"><p>ثبت‌نام انجام نشد؛ اطلاعاتِ فرم را بررسی کنید.</p></div>
            <?php elseif ( $msg === 'coach_assigned' ) : ?>
                <div class="notice notice-success is-dismissible"><p>مربی برای ثبت‌نامِ موجود تعیین شد؛ پیشرفتِ دانش‌آموز حفظ شده است.</p></div>
            <?php elseif ( $msg === 'coach_unassigned' ) : ?>
                <div class="notice notice-success is-dismissible"><p>واگذاریِ مربی برداشته شد؛ ثبت‌نام و پیشرفتِ دانش‌آموز حفظ شده است.</p></div>
            <?php elseif ( $msg === 'coach_unchanged' ) : ?>
                <div class="notice notice-info is-dismissible"><p>این مربی از قبل برای همین ثبت‌نام تعیین شده بود؛ تغییری ایجاد نشد.</p></div>
            <?php elseif ( $msg === 'coach_invalid' ) : ?>
                <div class="notice notice-error is-dismissible"><p>مربی یا شناسهٔ ثبت‌نام معتبر نیست؛ فقط ثبت‌نامِ فعال و کاربرِ دارای نقشِ مربی پذیرفته می‌شود.</p></div>
            <?php elseif ( $msg === 'coach_conflict' ) : ?>
                <div class="notice notice-warning is-dismissible"><p>این ثبت‌نام هم‌زمان تغییر کرده است؛ صفحه را تازه و دوباره بررسی کنید.</p></div>
            <?php elseif ( $msg === 'coach_error' ) : ?>
                <div class="notice notice-error is-dismissible"><p>واگذاریِ مربی انجام نشد؛ ثبت‌نامِ فعال و وضعیت پایگاه داده را بررسی کنید.</p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="max-width:520px;background:#fff;padding:20px;border:1px solid #dcdcde;border-radius:8px;margin-top:12px">
                <input type="hidden" name="action" value="stp_enroll_student_direct">
                <?php wp_nonce_field( 'stp_enroll_student_direct' ); ?>

                <p>
                    <label><strong>دانش‌آموز</strong></label><br>
                    <select name="student_id" required style="width:100%">
                        <option value="">— انتخاب کنید —</option>
                        <?php foreach ( $students as $s ) : ?>
                            <option value="<?php echo (int) $s->ID; ?>">
                                <?php echo esc_html( $s->display_name . ' (' . $s->user_email . ')' ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <p>
                    <label><strong>دوره</strong></label><br>
                    <select name="course_id" required style="width:100%">
                        <option value="">— انتخاب کنید —</option>
                        <?php foreach ( $courses as $c ) : ?>
                            <option value="<?php echo (int) $c->id; ?>"><?php echo esc_html( $c->title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <?php if ( $is_admin ) : ?>
                <p>
                    <label><strong>مربیِ مسئول (اختیاری)</strong></label><br>
                    <select name="coach_id" style="width:100%">
                        <option value="0">— بدونِ مربیِ مشخص —</option>
                        <?php foreach ( $coaches as $co ) : ?>
                            <option value="<?php echo (int) $co->ID; ?>"><?php echo esc_html( $co->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <?php else : ?>
                    <p class="description">این دانش‌آموز زیرِ نظرِ شما ثبت‌نام خواهد شد.</p>
                <?php endif; ?>

                <p><button type="submit" class="button button-primary">ثبت‌نام</button></p>
            </form>

            <h2 style="margin-top:28px">ثبت‌نام‌های اخیر</h2>
            <?php if ( $is_admin ) : ?>
                <p class="description">در ستونِ واگذاری می‌توانید مربیِ ثبت‌نامِ فعالِ موجود را تعیین یا بردارید؛ این کار ثبت‌نامِ تکراری نمی‌سازد و پیشرفتِ درس‌ها را تغییر نمی‌دهد.</p>
            <?php endif; ?>
            <?php if ( empty( $recent ) ) : ?>
                <p class="description">هنوز هیچ ثبت‌نامی از این طریق انجام نشده.</p>
            <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="max-width:1100px">
                <thead><tr><th>دانش‌آموز</th><th>دوره</th><th>تاریخ</th><?php if ( $is_admin ) : ?><th>مربیِ فعلی</th><th>واگذاری</th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ( $recent as $r ) : ?>
                    <tr>
                        <td><?php echo esc_html( $r->student_name ); ?></td>
                        <td><?php echo esc_html( $r->course_title ); ?></td>
                        <td><?php echo esc_html( $r->enrolled_at ); ?></td>
                        <?php if ( $is_admin ) : ?>
                            <td><?php echo esc_html( $r->coach_name ?: 'بدون مربی' ); ?></td>
                            <td>
                                <?php if ( $r->status === 'active' ) : ?>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:6px;align-items:center">
                                        <input type="hidden" name="action" value="stp_assign_enrollment_coach">
                                        <input type="hidden" name="enrollment_id" value="<?php echo (int) $r->id; ?>">
                                        <?php wp_nonce_field( 'stp_assign_enrollment_coach_' . (int) $r->id ); ?>
                                        <select name="coach_id" aria-label="مربیِ این ثبت‌نام">
                                            <option value="0" <?php selected( (int) $r->coach_id, 0 ); ?>>بدون مربی</option>
                                            <?php foreach ( $coaches as $co ) : ?>
                                                <option value="<?php echo (int) $co->ID; ?>" <?php selected( (int) $r->coach_id, (int) $co->ID ); ?>><?php echo esc_html( $co->display_name ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="button button-secondary">ذخیره</button>
                                    </form>
                                <?php else : ?>
                                    <span class="description">ثبت‌نام فعال نیست</span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function handle_enroll_student_direct(): void {
        check_admin_referer( 'stp_enroll_student_direct' );

        $is_admin = current_user_can( 'manage_stp_users' );
        if ( ! current_user_can( 'stp_view_all_attempts' ) && ! $is_admin ) {
            wp_die( 'دسترسی ندارید' );
        }

        $student_id = intval( $_POST['student_id'] ?? 0 );
        $course_id  = intval( $_POST['course_id']  ?? 0 );
        if ( ! $student_id || ! $course_id ) {
            wp_redirect( admin_url( 'admin.php?page=stp-enroll&msg=error' ) );
            exit;
        }

        // مطمئن شو کاربرِ انتخاب‌شده واقعاً نقشِ دانش‌آموز دارد
        $student = get_userdata( $student_id );
        if ( ! $student || ! in_array( 'stp_student', (array) $student->roles, true ) ) {
            wp_redirect( admin_url( 'admin.php?page=stp-enroll&msg=error' ) );
            exit;
        }

        /* اصلاحِ این دور: قانونِ جنسیتیِ ۱۳+ که در مسیرِ اتاق (STP_Room_DB::add_member)
         * از قبل رعایت می‌شد، در این مسیرِ ثبت‌نامِ مستقیم (که در فازِ ۲ اضافه شد)
         * اعمال نمی‌شد. برای این‌که این قاعده به شکلِ سیستمی و بدونِ استثنا اجرا
         * شود، همینجا هم تکرار می‌شود. */
		$course = STP_DB_V2::get_course( $course_id );
		$gate   = $course ? STP_Student_Profile::enrollment_gate( $student_id, (string) $course->gender ) : [ 'ok' => false, 'code' => 'course_not_found' ];
		if ( empty( $gate['ok'] ) ) {
			wp_redirect( admin_url( 'admin.php?page=stp-enroll&msg=' . rawurlencode( (string) $gate['code'] ) ) );
			exit;
		}

        if ( STP_DB_V2::get_enrollment( $student_id, $course_id ) ) {
            wp_redirect( admin_url( 'admin.php?page=stp-enroll&msg=exists' ) );
            exit;
        }

        if ( $is_admin ) {
            $coach_id = intval( $_POST['coach_id'] ?? 0 );
        } else {
            $coach_id = get_current_user_id();
        }

        $result = STP_DB_V2::enroll_student_result( $student_id, $course_id, $coach_id );
        wp_redirect( admin_url( 'admin.php?page=stp-enroll&msg=' . ( ! empty( $result['ok'] ) ? 'done' : 'error' ) ) );
        exit;
    }

    /** Manager-only reassignment for an existing enrollment; never creates or resets progress. */
    public static function handle_assign_enrollment_coach(): void {
        if ( ! current_user_can( 'manage_stp_users' ) ) {
            wp_die( 'دسترسی ندارید' );
        }

        $enrollment_id = isset( $_POST['enrollment_id'] ) ? absint( wp_unslash( $_POST['enrollment_id'] ) ) : 0;
        if ( $enrollment_id < 1 ) {
            wp_die( 'شناسهٔ ثبت‌نام نامعتبر است.' );
        }
        check_admin_referer( 'stp_assign_enrollment_coach_' . $enrollment_id );

        $raw_coach_id = isset( $_POST['coach_id'] ) ? (string) wp_unslash( $_POST['coach_id'] ) : '';
        if ( ! preg_match( '/^\d+$/D', $raw_coach_id ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=stp-enroll&msg=coach_invalid' ) );
            exit;
        }

        $result = STP_DB_V2::assign_enrollment_coach_result( $enrollment_id, (int) $raw_coach_id );
        $messages = [
            'assigned'            => 'coach_assigned',
            'unassigned'          => 'coach_unassigned',
            'unchanged'           => 'coach_unchanged',
            'invalid_input'       => 'coach_invalid',
            'invalid_coach'       => 'coach_invalid',
            'enrollment_not_found'=> 'coach_error',
            'assignment_conflict' => 'coach_conflict',
            'database_error'      => 'coach_error',
            'permission_denied'   => 'coach_error',
        ];
        $message = $messages[ $result['code'] ?? '' ] ?? 'coach_error';
        wp_safe_redirect( admin_url( 'admin.php?page=stp-enroll&msg=' . rawurlencode( $message ) ) );
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX — ثبت‌نامِ دستیِ دانش‌آموز در دوره (میان‌بر برای مدیر/مربی)
    // ────────────────────────────────────────────────────────────────

    public static function ajax_enroll_student(): void {
        check_ajax_referer( 'stp_coach_nonce', 'nonce' );
        if ( ! current_user_can( 'stp_view_all_attempts' ) && ! current_user_can( 'manage_stp_users' ) ) {
            wp_send_json_error( 'دسترسی ندارید' );
        }

        $student_id = intval( $_POST['student_id'] ?? 0 );
        $course_id  = intval( $_POST['course_id']  ?? 0 );
        if ( ! $student_id || ! $course_id ) wp_send_json_error( 'اطلاعات ناقص است' );

		if ( STP_DB_V2::get_enrollment( $student_id, $course_id ) ) {
			wp_send_json_success( [ 'message' => 'دانش‌آموز از قبل در این دوره ثبت‌نام شده است.' ] );
		}

		$course = STP_DB_V2::get_course( $course_id );
		$gate   = $course ? STP_Student_Profile::enrollment_gate( $student_id, (string) $course->gender ) : [ 'ok' => false, 'code' => 'course_not_found' ];
		if ( empty( $gate['ok'] ) ) {
			wp_send_json_error( [ 'message' => 'اطلاعات پروفایل برای این ثبت‌نام کامل نیست.', 'code' => (string) $gate['code'] ] );
		}

		$coach_id = current_user_can( 'stp_view_all_attempts' ) ? get_current_user_id() : 0;
        $result = STP_DB_V2::enroll_student_result( $student_id, $course_id, $coach_id );
        if ( ! empty( $result['ok'] ) ) {
            wp_send_json_success( [ 'message' => $result['message'] ?? 'ثبت‌نام انجام شد.', 'result' => $result ] );
        } else {
            wp_send_json_error( [ 'message' => $result['message'] ?? 'خطا در ثبت‌نام', 'code' => $result['code'] ?? 'enrollment_failed' ] );
        }
    }

    /**
     * تأیید درس از پنل قدیمی — 3.24: به سرویس واحد Review واگذار شد (assigned-only، nonce، اتمیک،
     * exactly-once). ارزیابی صریح `grade` الزامی است؛ مقدار پیش‌فرض ناخواسته وجود ندارد.
     */
    public static function ajax_approve_lesson(): void {
        check_ajax_referer( 'stp_coach_nonce', 'nonce' );
        $res = STP_Review_Service::approve(
            get_current_user_id(),
            intval( $_POST['student_id'] ?? 0 ),
            intval( $_POST['lesson_id'] ?? 0 ),
            sanitize_key( (string) ( $_POST['grade'] ?? '' ) ),
            wp_unslash( (string) ( $_POST['feedback'] ?? '' ) ),
            intval( $_POST['progress_id'] ?? 0 )
        );
        if ( $res['ok'] ) {
            wp_send_json_success( [ 'message' => $res['message'], 'code' => $res['code'], 'data' => $res['data'] ] );
        }
        wp_send_json_error( [ 'message' => $res['message'], 'code' => $res['code'], 'reason' => $res['reason'] ], STP_API_Contract::http_status( $res['code'] ) );
    }
}

/* توجه: STP_Course_Admin خود-ثبت‌کننده نیست.
 * مسیر ثبت آن shajareh-tayyebah.php ⇒ plugins_loaded ⇒ STP_Course_Admin::init() است.
 * پیش‌تر اینجا یک add_action( 'init', [ 'STP_Course_Admin', 'init' ] ) هم بود که
 * ثبت را دوگانه می‌کرد؛ حذف شد (cleanup، نه رفع باگ). */



/**
 * STP Course Factory Core — فرم‌ساز مرحله‌ای دوره برای تولیدکنندگان.
 */
defined( 'ABSPATH' ) || exit;

class STP_Course_Factory {
    public static function init(): void {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 25 );
        add_action( 'admin_post_stp_factory_save_course', [ __CLASS__, 'save_course' ] );
        add_action( 'admin_post_stp_factory_add_lesson', [ __CLASS__, 'add_lesson' ] );
        add_action( 'admin_post_stp_factory_save_policy', [ __CLASS__, 'save_policy' ] );
        add_action( 'admin_post_stp_factory_submit', [ __CLASS__, 'submit' ] );
    }

    public static function menu(): void {
        /* دروازهٔ ثبت باید با capability ثبت add_submenu_page یکی باشد.
         * پیش‌تر اینجا manage_stp_users بود ولی ثبت با stp_manage_contents انجام
         * می‌شد؛ نتیجه این بود که کاربر دارای stp_manage_contents (تولیدکننده)
         * منو را می‌دید اما هنگام کلیک ۴۰۳ می‌گرفت. */
        if ( ! current_user_can('stp_manage_contents') ) return;
        add_submenu_page(
            'stp-dashboard', 'کارخانهٔ تولید و کارگاه من', '🏭 کارخانهٔ تولید و کارگاه من',
            'stp_manage_contents', 'stp-factory', [ __CLASS__, 'page' ]
        );
    }

    private static function allowed( int $course_id = 0 ): bool {
        if ( current_user_can( 'manage_stp_users' ) ) return true;
        if ( ! current_user_can( 'stp_manage_contents' ) ) return false;
        if ( ! $course_id ) return true;
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id
        ) ) === get_current_user_id();
    }

    private static function course( int $id ) {
        return $id ? STP_DB_V2::get_course( $id ) : null;
    }

    private static function url( int $id, int $step ): string {
        return admin_url( 'admin.php?page=stp-factory&course_id=' . $id . '&step=' . $step );
    }

    /* ────────────────────────────────────────────────────────────────
     * Idempotency فرم‌های کارخانه (شکاف #۴).
     *
     * هر فرم یک توکن یکتا می‌گیرد که در user meta ذخیره می‌شود؛ هنگام پردازش،
     * توکن مصرف (حذف) می‌شود. ارسال دوبارهٔ همان فرم یا دوبار کلیک، توکن
     * مصرف‌شده را می‌آورد و رد می‌شود.
     *
     * دامنه: per-user + per-course + per-action ⇒ دو تب روی دو دورهٔ مختلف
     * یکدیگر را مسدود نمی‌کنند.
     *
     * user meta به‌جای transient: transient روی هاست‌های دارای object cache
     * خارجی ممکن است پیش از موعد ناپدید شود و محافظت را از بین ببرد.
     * ──────────────────────────────────────────────────────────────── */

    /** مدت اعتبار توکن (ثانیه) — تب رهاشده پس از این مدت بی‌اعتبار می‌شود. */
    private const IDEM_TTL = 3600;

    /** کلید user meta برای یک action و دورهٔ مشخص. */
    private static function idem_key( string $action, int $course_id ): string {
        return 'stp_idem_' . $action . '_' . $course_id;
    }

    /**
     * ساخت و ذخیرهٔ توکن تازه برای یک فرم. در رندر فرم صدا زده می‌شود.
     * توکن قبلی (اگر بود) بازنویسی می‌شود تا بارگذاری دوبارهٔ فرم، توکن تازه بدهد.
     */
    private static function idem_issue( string $action, int $course_id ): string {
        $token = wp_generate_password( 32, false );
        update_user_meta( get_current_user_id(), self::idem_key( $action, $course_id ), [
            'token'      => $token,
            'created_at' => time(),
        ] );
        return $token;
    }

    /**
     * بررسی و مصرف توکن. در هندلر صدا زده می‌شود.
     *
     * @return string '' در صورت موفقیت؛ در غیر این صورت کد خطا برای query param.
     */
    private static function idem_verify( string $action, int $course_id ): string {
        $posted = sanitize_text_field( wp_unslash( $_POST['stp_idem'] ?? '' ) );
        if ( $posted === '' ) return 'token_missing';

        $stored = get_user_meta( get_current_user_id(), self::idem_key( $action, $course_id ), true );
        if ( ! is_array( $stored ) || empty( $stored['token'] ) || empty( $stored['created_at'] ) ) {
            return 'token_invalid';
        }

        // مقایسهٔ زمان‌ثابت تا نشت اطلاعات از طریق زمان‌سنجی رخ ندهد.
        if ( ! hash_equals( (string) $stored['token'], $posted ) ) return 'token_invalid';

        if ( time() - (int) $stored['created_at'] > self::IDEM_TTL ) {
            delete_user_meta( get_current_user_id(), self::idem_key( $action, $course_id ) );
            return 'token_expired';
        }

        // مصرف یک‌باره: پیش از انجام عملیات حذف می‌شود تا ارسال هم‌زمان هم رد شود.
        delete_user_meta( get_current_user_id(), self::idem_key( $action, $course_id ) );
        return '';
    }

    /** پیام فارسی برای کد خطای توکن. */
    private static function idem_message( string $reason ): string {
        $messages = [
            'token_missing' => 'توکن این فرم پیدا نشد؛ لطفاً صفحه را دوباره بارگذاری کنید.',
            'token_invalid' => 'این درخواست نامعتبر است؛ لطفاً صفحه را دوباره بارگذاری کنید.',
            'token_expired' => 'این فرم منقضی شده است (بیش از یک ساعت). لطفاً صفحه را دوباره بارگذاری کنید و از نو ارسال کنید.',
            'duplicate'     => 'این درخواست قبلاً ثبت شده است.',
            'duplicate_lesson' => 'این درس قبلاً ساخته شده است؛ فهرست درس‌ها را ببینید.',
            'duplicate_policy' => 'این قرارداد قبلاً ثبت شده است. برای تغییر، مقادیر را ویرایش و دوباره ذخیره کنید.',
            'insert_failed' => 'ساخت درس ناموفق بود. لطفاً دوباره تلاش کنید.',
            'split_sum'     => 'جمع درصدهای تقسیم باید دقیقاً ۱۰۰ باشد. مقادیر را اصلاح و دوباره ذخیره کنید.',
            'no_lessons'    => 'حداقل یک درس بسازید. تا زمانی که دوره درسی نداشته باشد، برای نظارت ارسال نمی‌شود.',
            'quality_incomplete' => 'ارسال متوقف شد: چک‌لیست محتوایی کامل نیست؛ برای هر درس تعامل واقعی، زمینهٔ داستانی و تأمل لازم است. زمان تخمینی صرفاً راهنماست.',
        ];
        return $messages[ $reason ] ?? 'درخواست انجام نشد.';
    }

    /**
     * ریدایرکت به فرم با یک پیام وضعیت. هرگز wp_die نمی‌زنیم تا کاربر
     * بتواند به کارش برگردد و بفهمد چه شد.
     */
    private static function idem_redirect( int $course_id, int $step, string $status, string $reason = '', array $extra = [] ): void {
        $args = array_merge( [ 'course_id' => $course_id, 'step' => $step, 'stp_status' => $status ], $extra );
        if ( $reason !== '' ) $args['stp_reason'] = $reason;
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=stp-factory' ) ) );
        exit;
    }

    /** نمایش notice بر پایهٔ query param — بالای صفحهٔ کارخانه. */
    private static function render_status_notice(): void {
        $status = sanitize_key( $_GET['stp_status'] ?? '' );
        if ( $status === '' ) return;
        $reason  = sanitize_key( $_GET['stp_reason'] ?? '' );
        $lesson  = absint( $_GET['stp_lesson'] ?? 0 );
        $is_ok   = ( $status === 'success' );
        $class   = $is_ok ? 'notice-success' : 'notice-error';
        if ( $is_ok ) {
            $text = 'عملیات با موفقیت ثبت شد.';
        } elseif ( $reason === 'duplicate_lesson' && $lesson ) {
            $text = sprintf( 'این درس قبلاً ساخته شده است (درس شمارهٔ %d). فهرست را ببینید.', $lesson );
        } else {
            $text = self::idem_message( $reason );
        }
        echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
    }

    public static function page(): void {
        if ( ! self::allowed() ) wp_die( 'دسترسی ندارید.' );
        $id = absint( $_GET['course_id'] ?? 0 );
        $step = max( 1, min( 4, absint( $_GET['step'] ?? ( $id ? 2 : 1 ) ) ) );
        $course = self::course( $id );
        if ( $id && ( ! $course || ! self::allowed( $id ) ) ) wp_die( 'دوره پیدا نشد یا مالکیت آن معتبر نیست.' );
        echo '<div class="wrap stp-admin" dir="rtl" style="max-width:1080px">';
        echo '<h1>🏭 کارخانهٔ تولید دوره</h1><p style="color:#666">ساخت دوره بدون کدنویسی؛ از مشخصات دوره تا ارسال برای نظارت.</p>';
        self::render_status_notice();
        self::steps( $id, $step );
        if ( ! $id || $step === 1 ) self::step_course( $course );
        elseif ( $step === 2 ) self::step_lessons( $course );
        elseif ( $step === 3 ) self::step_policy( $course );
        else self::step_review( $course );
        echo '</div>';
    }

    private static function steps( int $id, int $current ): void {
        $labels = [ 1 => 'مشخصات دوره', 2 => 'مسیر درس‌ها', 3 => 'قرارداد درآمد', 4 => 'بازبینی و ارسال' ];
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin:18px 0 24px">';
        foreach ( $labels as $n => $label ) {
            $active = $n === $current ? 'background:#2271b1;color:#fff' : 'background:#f0f0f1;color:#50575e';
            $href = $id ? self::url( $id, $n ) : '#';
            echo '<a href="' . esc_url( $href ) . '" style="padding:9px 14px;border-radius:20px;text-decoration:none;' . $active . '">' . $n . '. ' . esc_html( $label ) . '</a>';
        }
        echo '</div>';
    }

    private static function step_course( $course ): void {
        $id = (int) ( $course->id ?? 0 );
        echo '<div class="stp-card" style="padding:22px"><h2>۱. مشخصات دوره</h2><p>اطلاعات پایه را وارد کنید؛ بعداً می‌توانید آن را ویرایش کنید.</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'stp_factory_save_course' );
        echo '<input type="hidden" name="action" value="stp_factory_save_course"><input type="hidden" name="course_id" value="' . $id . '">';
        echo '<table class="form-table"><tr><th><label>عنوان دوره *</label></th><td><input class="large-text" required name="title" value="' . esc_attr( $course->title ?? '' ) . '"></td></tr>';
        echo '<tr><th><label>توضیح کوتاه</label></th><td><textarea class="large-text" rows="4" name="description">' . esc_textarea( $course->description ?? '' ) . '</textarea></td></tr>';
        echo '<tr><th><label>گروه سنی *</label></th><td><select name="age_group">';
        foreach ( [ '7-9'=>'۷ تا ۹ سال','10-12'=>'۱۰ تا ۱۲ سال','13-15'=>'۱۳ تا ۱۵ سال','16-18'=>'۱۶ تا ۱۸ سال' ] as $v => $l ) echo '<option value="' . esc_attr( $v ) . '" ' . selected( $course->age_group ?? '7-9', $v, false ) . '>' . esc_html( $l ) . '</option>';
        echo '</select></td></tr><tr><td colspan="2"><div id="stp-age-template" style="background:#f0f7f2;border-right:4px solid #2e7d32;padding:12px 14px;border-radius:8px;margin:8px 0 14px;font-size:12.5px"></div><script>const stpAgeTemplates='.wp_json_encode(class_exists("STP_Age_Templates")?STP_Age_Templates::all():[],JSON_UNESCAPED_UNICODE).';function stpRenderAgeTemplate(){const a=document.querySelector("select[name=age_group]").value,t=stpAgeTemplates[a]||{};document.getElementById("stp-age-template").innerHTML="<strong>🎮 قالب پیشنهادی: "+(t.name||"")+"</strong><br>سبک: "+(t.tone||"")+" · زمان: "+(t.duration||"")+"<br>زنجیرهٔ آماده: "+(t.steps||"");}document.querySelector("select[name=age_group]").addEventListener("change",stpRenderAgeTemplate);stpRenderAgeTemplate();</script></td></tr><tr><th><label>هدف تربیتی</label></th><td><textarea class="large-text" rows="3" name="parent_guidance" placeholder="این دوره چه تغییری را دنبال می‌کند؟">' . esc_textarea( $course->parent_guidance ?? '' ) . '</textarea></td></tr>';
        echo '<tr><th><label>تعداد درس هدف</label></th><td><input type="number" min="1" max="100" name="total_lessons" value="' . (int) ( $course->total_lessons ?? 5 ) . '"></td></tr></table>';
        submit_button( $id ? 'ذخیره و رفتن به درس‌ها' : 'ساخت دوره و رفتن به درس‌ها', 'primary' );
        echo '</form></div>';
    }

    private static function step_lessons( $course ): void {
        $lessons = STP_DB_V2::get_lessons_by_course( (int) $course->id );
        echo '<div class="stp-card" style="padding:22px"><h2>۲. مسیر درس‌ها</h2><p>درس‌ها را به ترتیب اضافه کنید. قالب بازی و محتوای تعاملی از صفحهٔ ویرایش هر درس تکمیل می‌شود.</p>';
        if ( $lessons ) { echo '<table class="wp-list-table widefat striped"><thead><tr><th>شماره</th><th>عنوان</th><th>مرحله</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>'; foreach ( $lessons as $l ) { echo '<tr><td>' . (int)$l->lesson_number . '</td><td>' . esc_html($l->title) . '</td><td>' . esc_html(STP_DB_V2::stages()[$l->stage] ?? $l->stage) . '</td><td>' . esc_html($l->validation_status ?? 'draft') . '</td><td><a href="' . esc_url(admin_url('admin.php?page=stp-courses&stp_action=edit_lesson&course_id='.(int)$course->id.'&lesson_id='.(int)$l->id)) . '">ویرایش محتوا</a></td></tr>'; } echo '</tbody></table>'; }
        else echo '<div class="notice notice-info"><p>هنوز درسی اضافه نشده است.</p></div>';
        /* COACH-011 — شمارهٔ نمایشی از همان منبعِ سرور می‌آید.
         * پیش‌تر count($lessons)+1 بود که با حذفِ یک درس واگرا می‌شد: از ۳ درس
         * اگر درس ۲ حذف شود، count=۲ ⇒ «افزودن درس ۳» نمایش داده می‌شد در حالی
         * که شمارهٔ واقعیِ بعدی ۳ نبود. اکنون هر دو از MAX+1 می‌خوانند. */
        $next = STP_DB_V2::next_lesson_number( (int) $course->id );
        echo '<h3 style="margin-top:24px">افزودن درس ' . $next . '</h3><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field( 'stp_factory_add_lesson' );
        /* lesson_number عمداً دیگر ارسال نمی‌شود؛ سرور خودش MAX+1 را حساب می‌کند. */
        echo '<input type="hidden" name="action" value="stp_factory_add_lesson"><input type="hidden" name="course_id" value="' . (int)$course->id . '">';
        echo '<input type="hidden" name="stp_idem" value="' . esc_attr( self::idem_issue( 'add_lesson', (int) $course->id ) ) . '">';
        echo '<table class="form-table"><tr><th><label>عنوان درس *</label></th><td><input class="regular-text" required name="title" placeholder="مثلاً: یک انتخاب مهربانانه"></td></tr><tr><th><label>الگوی بازی</label></th><td>';
        echo '<p style="margin:0 0 8px;color:#50575e;font-size:12.5px">با انتخاب الگو، یک اسکلت اولیه ساخته می‌شود. سپس در ویرایشگر درس، محتوای هر مرحله را کامل کنید.</p>';
        $templates    = class_exists( 'STP_Age_Templates' ) ? STP_Age_Templates::all() : [];
        $course_age   = (string) ( $course->age_group ?? '' );
        if ( ! isset( $templates[ $course_age ] ) ) $course_age = '10-12';
        echo '<select name="game_template" id="stp-game-template" style="min-width:340px">';
        foreach ( $templates as $key => $tpl ) {
            $count = count( (array) ( $tpl['types'] ?? [] ) );
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( $course_age, $key, false ) . '>'
                . esc_html( $tpl['name'] ?? $key ) . ' — ' . esc_html( $tpl['duration'] ?? '' ) . ' — ' . $count . ' مرحله</option>';
        }
        echo '</select>';
        $selected = $templates[ $course_age ] ?? null;
        if ( $selected ) echo '<p style="margin:8px 0 0;color:#2e7d32;font-size:12.5px">زنجیرهٔ مراحل: ' . esc_html( (string) ( $selected['steps'] ?? '' ) ) . '</p>';
        echo '</td></tr></table>';
        submit_button( 'افزودن درس', 'secondary', 'submit', false ); echo '</form><p style="margin-top:18px"><a class="button button-primary" href="' . esc_url(self::url((int)$course->id,3)) . '">ادامه به قرارداد درآمد ←</a></p></div>';
    }

    private static function step_policy( $course ): void {
        global $wpdb; $policy = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_revenue_policies WHERE course_id=%d AND status='draft' ORDER BY id DESC LIMIT 1",(int)$course->id));
        $values = [ 'creator'=>55, 'coach'=>25, 'validator'=>10, 'waqf'=>0, 'platform'=>10 ];
        if ( $policy ) { $rows=$wpdb->get_results($wpdb->prepare("SELECT beneficiary_type,percent_bps FROM {$wpdb->prefix}stp_revenue_policy_lines WHERE policy_id=%d",$policy->id)); foreach($rows as $r)$values[$r->beneficiary_type]=(int)$r->percent_bps/100; }
        echo '<div class="stp-card" style="padding:22px"><h2>۳. قرارداد قیمت و تقسیم درآمد</h2><p>درصدها باید دقیقاً ۱۰۰٪ شوند. این مرحله فقط قرارداد داخلی را ثبت می‌کند؛ پرداخت واقعی در فاز اتصال درگاه انجام می‌شود.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'; wp_nonce_field('stp_factory_save_policy'); echo '<input type="hidden" name="action" value="stp_factory_save_policy"><input type="hidden" name="course_id" value="'.(int)$course->id.'"><input type="hidden" name="stp_idem" value="'.esc_attr( self::idem_issue( 'save_policy', (int) $course->id ) ).'"><table class="form-table"><tr><th>قیمت دوره (اعتبار داخلی)</th><td><input type="number" min="0" name="price" value="'.(int)($policy->price ?? 0).'"></td></tr>';
        $labels=['creator'=>'تولیدکننده','coach'=>'مربی/مجری','validator'=>'ناظر','waqf'=>'وقف','platform'=>'پلتفرم']; foreach($labels as $k=>$label) echo '<tr><th>'.esc_html($label).' (%)</th><td><input type="number" min="0" max="100" step="0.01" name="split_'.esc_attr($k).'" value="'.esc_attr($values[$k]).'"></td></tr>';
        echo '</table><p><strong>جمع فعلی: <span id="stp-sum">'.esc_html(number_format(array_sum($values),2)).'</span>٪</strong></p>'; submit_button('ذخیره قرارداد و ادامه','primary'); echo '</form></div>';
    }

    private static function step_review( $course ): void {
        global $wpdb; $n=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d",(int)$course->id)); $has=(bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}stp_revenue_policies WHERE course_id=%d AND status='draft' LIMIT 1",(int)$course->id));
        $quality = class_exists('STP_Game_Quality') ? STP_Game_Quality::assess_course((int)$course->id) : ['ok'=>true,'issues'=>[],'reports'=>[]];
        echo '<div class="stp-card" style="padding:22px"><h2>۴. بازبینی و ارسال برای نظارت</h2><ul><li>عنوان: <strong>'.esc_html($course->title).'</strong></li><li>گروه سنی: '.esc_html($course->age_group).'</li><li>تعداد درس ساخته‌شده: '.$n.'</li><li>قرارداد درآمد: '.($has?'✓ ثبت شده':'⚠ ثبت نشده').'</li></ul>';
        echo '<h3>🎮 آمادگی بازی‌ها</h3><ul style="font-size:13px">'; foreach ( (array)$quality['reports'] as $qr ) { $r=$qr['report']; echo '<li>درس '.(int)$qr['lesson_number'].' — '.esc_html($qr['title']).': <strong>'.esc_html(STP_Game_Quality::summary($r)).'</strong> '.($r['ok']?'✅':'⚠️').'</li>'; } echo '</ul>';
        if ( ! empty($quality['issues']) ) { echo '<div class="notice notice-warning" style="padding:8px 12px"><p><strong>برای بازبینی محتوا تکمیل شود:</strong> چک‌لیست، وجود تعامل واقعی، زمینهٔ داستانی و فرصت تأمل را بررسی می‌کند؛ تعداد مرحله و زمان تخمینی شرط سخت نیستند.</p><ul>'; foreach(array_slice($quality['issues'],0,8) as $issue) echo '<li>'.esc_html($issue).'</li>'; echo '</ul></div>'; }
        echo '<p>پس از تکمیل کیفیت بازی، ناظر می‌تواند محتوا و قرارداد را بررسی کند.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'; wp_nonce_field('stp_factory_submit'); echo '<input type="hidden" name="action" value="stp_factory_submit"><input type="hidden" name="course_id" value="'.(int)$course->id.'">'; if ( ! empty($quality['issues']) ) echo '<button class="button" disabled>ابتدا کیفیت بازی را تکمیل کنید</button>'; else submit_button('ارسال دوره برای نظارت','primary', 'submit', false); echo '</form></div>';
    }

    public static function save_course(): void {
        check_admin_referer('stp_factory_save_course'); if(!self::allowed())wp_die('دسترسی ندارید'); global $wpdb; $id=absint($_POST['course_id']??0); $data=['title'=>sanitize_text_field(wp_unslash($_POST['title']??'')),'description'=>wp_kses_post(wp_unslash($_POST['description']??'')),'age_group'=>sanitize_text_field($_POST['age_group']??'7-9'),'parent_guidance'=>wp_kses_post(wp_unslash($_POST['parent_guidance']??'')),'total_lessons'=>max(1,min(100,absint($_POST['total_lessons']??5)))]; if($data['title']==='')wp_die('عنوان دوره الزامی است.'); if($id){if(!self::allowed($id))wp_die('مالکیت معتبر نیست');STP_DB_V2::update_course($id,$data);}else{$id=(int)STP_DB_V2::insert_course($data);} if(!$id)wp_die('ساخت دوره ناموفق بود.'); wp_safe_redirect(self::url($id,2));exit;
    }
    public static function add_lesson(): void {
        check_admin_referer('stp_factory_add_lesson'); $cid=absint($_POST['course_id']??0); if(!self::allowed($cid))wp_die('دسترسی ندارید');
        $title=sanitize_text_field(wp_unslash($_POST['title']??''));
        if($title==='')wp_die('عنوان درس الزامی است.');

        /* idempotency: توکن فرم باید معتبر و مصرف‌نشده باشد (ضد دوبار کلیک/refresh). */
        $idem_error = self::idem_verify( 'add_lesson', $cid );
        if ( $idem_error !== '' ) self::idem_redirect( $cid, 2, 'error', $idem_error );

        /* COACH-011 — شمارهٔ درس سمت سرور تعیین می‌شود، نه از $_POST.
         * پیش‌تر $num از کلاینت می‌آمد (خط قدیمی: absint($_POST['lesson_number']??1)).
         * دو ایراد داشت: (۱) با دو تبِ باز روی یک دوره، هر دو تب همان شماره را
         * می‌فرستادند و تبِ دوم به UNIQUE می‌خورد؛ (۲) عددِ کلاینت قابل دست‌کاری بود.
         * الگو از class-stp-app.php:347 (MAX+1) گرفته شده. */
        $num = STP_DB_V2::next_lesson_number( $cid );

        /* الگوی بازی: کلید ارسالی هرگز به‌عنوان مقدار ذخیره نمی‌شود؛ فقط با فهرست مجاز
         * STP_Age_Templates تطبیق داده می‌شود و سپس به اسکلت {steps:[...]} بسط می‌یابد. */
        $templates = class_exists('STP_Age_Templates') ? STP_Age_Templates::all() : [];
        $tpl_key   = sanitize_key( wp_unslash( $_POST['game_template'] ?? '' ) );
        $course    = self::course($cid);
        if ( $tpl_key === '' || ! isset( $templates[ $tpl_key ] ) ) {
            $course_age = (string) ( $course->age_group ?? '' );
            $tpl_key    = isset( $templates[ $course_age ] ) ? $course_age : '10-12';
        }
        $data = ['course_id'=>$cid,'lesson_number'=>$num,'title'=>$title,'stage'=>STP_DB_V2::suggest_stage($num,(int)($course->total_lessons ?? 5)),'unlock_after'=>max(0,$num-1)];
        if ( isset( $templates[ $tpl_key ] ) ) {
            $data['game_config'] = wp_json_encode( [ 'steps' => STP_Age_Templates::starter_steps( $tpl_key ) ], JSON_UNESCAPED_UNICODE );
        }

        $result = STP_DB_V2::insert_lesson_with_result($data);
        if ( ! $result['ok'] ) {
            /* COACH-011 — علت از خودِ خطای دیتابیس خوانده می‌شود، نه با SELECT حدسی.
             * پیش‌تر اینجا یک SELECT جدا می‌زد تا «درس تکراری» را حدس بزند؛ آن کد
             * به فرضِ ضمنیِ وجود UNIQUE وابسته بود و اگر UNIQUE برداشته می‌شد
             * بی‌صدا پیام غلط می‌داد. */
            if ( $result['code'] === 'duplicate' ) {
                self::idem_redirect( $cid, 2, 'error', 'duplicate_lesson', [ 'stp_lesson' => $num ] );
            }
            self::idem_redirect( $cid, 2, 'error', 'insert_failed' );
        }
        self::idem_redirect( $cid, 2, 'success' );
    }
    public static function save_policy(): void {
        check_admin_referer( 'stp_factory_save_policy' );
        $cid = absint( $_POST['course_id'] ?? 0 );
        if ( ! self::allowed( $cid ) ) wp_die( 'دسترسی ندارید' );
        global $wpdb;

        /* اعتبارسنجی مجموع **پیش از** مصرف توکن.
         * دلیل: idem_verify توکن را یک‌بارمصرف می‌کند. اگر اعتبارسنجی بعد از آن
         * باشد، کاربر با ورودی نامعتبر توکنش را از دست می‌دهد و برای تلاش دوباره
         * باید صفحه را از نو بارگذاری کند (پیش‌تر wp_die خام هم می‌گرفت). */
        $parts = [];
        $sum   = 0;
        foreach ( [ 'creator', 'coach', 'validator', 'waqf', 'platform' ] as $k ) {
            $v         = max( 0, min( 100, (float) ( $_POST[ 'split_' . $k ] ?? 0 ) ) );
            $parts[$k] = $v;
            $sum      += $v;
        }
        /* تلورانس ۰.۰۰۱ برای خطای گردکردن اعشاری؛ در غیر این صورت ۳۳.۳۳×۳ رد می‌شد. */
        if ( abs( $sum - 100 ) > 0.001 ) {
            self::idem_redirect( $cid, 3, 'error', 'split_sum' );
        }

        /* idempotency **پیش از** هر نوشتن. مهم است چون این تابع ابتدا سیاست draft قبلی
         * را superseded می‌کند؛ اگر توکن بعد از آن بررسی شود، ارسال تکراری قرارداد
         * قبلی را بی‌اعتبار کرده و سپس رد می‌شود. */
        $idem_error = self::idem_verify( 'save_policy', $cid );
        if ( $idem_error !== '' ) self::idem_redirect( $cid, 3, 'error', $idem_error );

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}stp_revenue_policies SET status='superseded' WHERE course_id=%d AND status='draft'",
            $cid
        ) );

        $wpdb->insert( $wpdb->prefix . 'stp_revenue_policies', [
            'course_id'  => $cid,
            'version'    => 1,
            'price'      => max( 0, absint( $_POST['price'] ?? 0 ) ),
            'currency'   => 'credit',
            'status'     => 'draft',
            'created_by' => get_current_user_id(),
            'created_at' => current_time( 'mysql' ),
        ] );
        $pid = (int) $wpdb->insert_id;

        foreach ( $parts as $k => $v ) {
            $wpdb->insert( $wpdb->prefix . 'stp_revenue_policy_lines', [
                'policy_id'        => $pid,
                'beneficiary_type' => $k,
                'beneficiary_id'   => $k === 'creator' ? (int) get_current_user_id() : 0,
                'percent_bps'      => (int) round( $v * 100 ),
                'created_at'       => current_time( 'mysql' ),
            ] );
        }

        self::idem_redirect( $cid, 4, 'success' );
    }
    /**
     * ارسال دوره برای نظارت.
     *
     * COACH-013 — پیش‌تر این تابع دو اعتبارسنجیِ محتوایی را با `wp_die` خام
     * انجام می‌داد. چون این یک handler از نوع `admin_post_` است، `wp_die` هیچ
     * پوستهٔ پیشخوانی ندارد و به کاربر یک صفحهٔ سفید خام نشان می‌داد («حداقل یک
     * درس بسازید.»). حالا با همان الگوی COACH-012 به notice پیشخوان تبدیل شده
     * است: `idem_redirect` + `render_status_notice` + `idem_message`.
     *
     * `wp_die('دسترسی ندارید')` عمداً دست‌نخورده ماند — آن یک دروازهٔ مجوز است،
     * نه اعتبارسنجی محتوایی؛ و در COACH-013 هم شکایت کاربر نبود.
     */
    public static function submit(): void {
        check_admin_referer( 'stp_factory_submit' );
        $cid = absint( $_POST['course_id'] ?? 0 );
        if ( ! self::allowed( $cid ) ) wp_die( 'دسترسی ندارید' );
        global $wpdb;

        /* دکمهٔ ارسال در step_review با نبود درس غیرفعال نیست، پس این شرط
         * در مسیر عادی UI واقعاً قابل برخورد است. */
        $n = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d", $cid
        ) );
        if ( ! $n ) self::idem_redirect( $cid, 4, 'error', 'no_lessons' );

        $quality = class_exists( 'STP_Game_Quality' )
            ? STP_Game_Quality::assess_course( $cid )
            : [ 'ok' => true, 'issues' => [] ];
        if ( ! $quality['ok'] ) self::idem_redirect( $cid, 4, 'error', 'quality_incomplete' );

        $wpdb->update(
            $wpdb->prefix . 'stp_courses',
            [ 'validation_status' => 'pending', 'status' => 'draft', 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $cid ]
        );

        /* همان مسیر پیام سبز save_policy تا هر دو فرم یک شکل بازخورد بدهند. */
        self::idem_redirect( $cid, 4, 'success' );
    }
}
