<?php
/**
 * Plugin Name:  شجره طیبه
 * Plugin URI:   https://shajareh-tayyebah.ir
 * Description:  سیستم یادگیری تعاملی قرآنی — بازی‌محور، چندنقشه، کلاس مجازی، بانک ایده
 * Version:      3.38.9
 * Author:       تیم شجره طیبه
 * Text Domain:  shajareh-tayyebah
 * Domain Path:  /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:      GPLv2 or later
 */
defined( 'ABSPATH' ) || exit;

define( 'STP_VERSION',    '3.38.9' );
define( 'STP_DB_VERSION', '38' );
define( 'STP_PATH',       plugin_dir_path( __FILE__ ) );
define( 'STP_URL',        plugin_dir_url(  __FILE__ ) );
define( 'STP_BASENAME',   plugin_basename( __FILE__ ) );

/* Student/parent portal polish: remove the WP admin bar for these roles and
 * load a tiny nav cleanup only on STP portal pages. */
add_filter( 'show_admin_bar', function( $show ) {
    if ( ! is_user_logged_in() ) return $show;
    $roles = (array) wp_get_current_user()->roles;
    if ( array_intersect( [ 'administrator', 'stp_admin' ], $roles ) ) return $show;
    if ( array_intersect( [ 'stp_student', 'stp_parent' ], $roles ) ) return false;
    return $show;
}, 99 );
add_action( 'wp_enqueue_scripts', function() {
    if ( is_admin() || ! is_user_logged_in() ) return;
    $roles = (array) wp_get_current_user()->roles;
    if ( ! array_intersect( [ 'stp_student', 'stp_parent' ], $roles ) ) return;
    $post_id = (int) get_queried_object_id();
    $content = $post_id ? get_post_field( 'post_content', $post_id ) : '';
    $is_portal = ! empty( $_GET['stp_view'] ) || ( $post_id > 0 && is_string( $content ) && (
        has_shortcode( $content, 'stp_app' ) ||
        has_shortcode( $content, 'stp_student_dashboard' ) ||
        has_shortcode( $content, 'stp_parent_dashboard' )
    ) );
    if ( ! $is_portal ) return;
    wp_enqueue_script( 'stp-portal-polish', STP_URL . 'public/js/stp-portal-polish.js', [], STP_VERSION, true );
}, 30 );

/* کاربران آموزشی پس از ورود باید وارد اپ نقش‌محور شوند، نه wp-admin.
 * فقط مدیر کل و مدیر شجره‌طیبه به backend بازمی‌گردند. */
add_filter( 'login_redirect', function( $redirect_to, $requested_redirect_to, $user ) {
    if ( ! $user instanceof WP_User ) return home_url( '/' );
    $roles = (array) $user->roles;
    if ( in_array( 'administrator', $roles, true ) || in_array( 'stp_admin', $roles, true ) ) {
        return $redirect_to;
    }
    $app_pages = get_posts( [
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        's'              => '[stp_app',
        'fields'         => 'ids',
    ] );
    return ! empty( $app_pages ) ? get_permalink( (int) $app_pages[0] ) : home_url( '/' );
}, 10, 3 );

/* لینک‌های قدیمیِ /wp-admin/stp-* را به dispatcher رسمی WordPress هدایت کن. */
add_action( 'init', function() {
    if ( ! empty( $_GET['page'] ) || empty( $_SERVER['REQUEST_URI'] ) ) return;
    $path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
    if ( preg_match( '#/wp-admin/(stp-(?:audit|revisions|performance))/?$#', (string) $path, $match ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=' . $match[1] ) );
        exit;
    }
}, 1 );

/* Existing staging installs may retain a Validator role created by an older
 * release whose capabilities were incomplete. Repair both capability layers
 * before admin_menu and current_user_can() run, without granting access to
 * users outside that role. */
$stp_is_validator = static function( $user ): bool {
    if ( ! $user ) return false;
    $roles = (array) $user->roles;
    $stored = get_user_meta( $user->ID, 'wp_capabilities', true );
    if ( ! is_array( $stored ) ) {
        global $wpdb;
        $stored = get_user_meta( $user->ID, $wpdb->prefix . 'capabilities', true );
    }
    return in_array( 'stp_validator', $roles, true ) || ( is_array( $stored ) && isset( $stored['stp_validator'] ) );
};
add_filter( 'map_meta_cap', function( $caps, $cap, $user_id ) use ( $stp_is_validator ) {
    if ( in_array( $cap, [ 'stp_validate_content', 'stp_view_reports' ], true ) && $stp_is_validator( get_userdata( $user_id ) ) ) {
        return [];
    }
    return $caps;
}, 999, 3 );
add_filter( 'user_has_cap', function( $allcaps, $caps, $args, $user ) use ( $stp_is_validator ) {
    if ( $stp_is_validator( $user ) ) {
        $allcaps['stp_validate_content'] = true;
        $allcaps['stp_view_reports']     = true;
    }
    if ( $user && ( in_array( 'administrator', (array) $user->roles, true ) || in_array( 'stp_admin', (array) $user->roles, true ) ) ) {
        $allcaps['manage_stp_users'] = true;
        $allcaps['stp_manage_contents'] = true;
        $allcaps['stp_validate_content'] = true;
        $allcaps['stp_view_reports'] = true;
    }
    return $allcaps;
}, 999, 4 );

/* ── فعال‌سازی ─────────────────────────────────────────────────── */
register_activation_hook( __FILE__, function() {
    require_once STP_PATH . 'includes/class-stp-activator.php';
    STP_Activator::run();
} );

/**
 * چک‌لیست محتوایی کارخانه در `includes/class-stp-game-quality.php` است (منبع واحد).
 * تعریفِ درون‌خطیِ این کلاس از این فایل حذف شد تا هر کلاس فقط یک تعریف داشته باشد.
 * فایل includes/ پیش از مصرف‌کننده‌ها (class-stp-course-admin.php) بارگذاری می‌شود.
 */
/* قالب‌های آمادهٔ Course Factory: به includes/class-stp-age-templates.php منتقل شد (منبع واحد). */

/* ── غیرفعال‌سازی ───────────────────────────────────────────────── */
register_deactivation_hook( __FILE__, function() {
    flush_rewrite_rules();
    foreach ( ['stp_unlock_lesson','stp_session_reminder','stp_ask_parent_growth','stp_media_gc'] as $hook ) {
        wp_clear_scheduled_hook( $hook );
    }
} );

/* ── راه‌اندازی ─────────────────────────────────────────────────── */
add_action( 'wp_enqueue_scripts', function() {
    wp_register_style( 'stp-base', STP_URL . 'public/css/stp-base.css', [], STP_VERSION );
}, 5 );

/* رمز مشترک فقط برای حساب‌های نمونهٔ staging است و فقط در Wizard با capability
 * manage_stp_users نمایش داده می‌شود؛ با purge دیتای نمونه حذف خواهد شد. */
add_action( 'admin_init', function() {
    // این ترمیم عمداً idempotent است؛ option قدیمی نباید capability ناقص را پنهان کند.
    // وابستگی صریح: این کلاس معمولاً در plugins_loaded بارگذاری می‌شود، اما اینجا
    // دوباره تضمین می‌کنیم تا ترتیب هوک‌ها عامل شکست نباشد.
    if ( ! class_exists( 'STP_Activator' ) ) {
        require_once STP_PATH . 'includes/class-stp-activator.php';
    }
    /* منبع حقیقت: STP_Activator::ROLE_CAPS.
     * اگر نقشی اضافه شود، فقط در آن ثابت تغییر بده، نه اینجا.
     *
     * ⚠️ COACH-006 (باگ بحرانی، رفع‌شده): پیش‌تر اینجا حلقه‌ای دستی فقط
     * ['administrator','stp_admin'] را ترمیم می‌کرد، در حالی که ترمیمِ جامعِ
     * هر ۶ نقش فقط داخل STP_Activator::register_roles() بود — و آن تابع
     * صرفاً از register_activation_hook اجرا می‌شود. نتیجه: روی نصب‌های
     * موجود، نقشی مثل stp_coach هیچ‌وقت capability تازه نمی‌گرفت مگر افزونه
     * دوباره فعال می‌شد. این همان الگوی COACH-003 است: «منطق درست، اجرا نشده».
     * حالا هر دو مسیر از یک ثابت می‌خوانند تا واگرا نشوند. */
    $changed = false;
    foreach ( STP_Activator::ROLE_CAPS as $role_name => $caps ) {
        $role = get_role( $role_name );
        if ( ! $role ) continue;
        foreach ( $caps as $cap ) {
            if ( ! $role->has_cap( $cap ) ) {
                $role->add_cap( $cap );
                $changed = true;
            }
        }
    }
    // تازه‌سازی اجباری capabilityهای کاربر جاری پس از تغییر نقش.
    // بدون این، WP_User جاری که پیش‌تر بارگذاری شده، تا درخواست بعدی
    // capability تازه را نمی‌بیند و مدیر کل در همین درخواست ۴۰۳ می‌گیرد.
    if ( $changed ) {
        $current_user = wp_get_current_user();
        if ( $current_user && $current_user->ID ) {
            $current_user->get_role_caps();
        }
    }
    // اطمینان از وجود نقش ناظر روی سایت‌های به‌روزشده (بدون آسیب به نقش‌های موجود).
    // توجه: ساختِ خودِ نقش همچنان لازم است، چون ROLE_CAPS فقط capability
    // نقش‌های موجود را ترمیم می‌کند و نقشی نمی‌سازد.
    if ( ! get_role( 'stp_validator' ) ) {
        add_role( 'stp_validator', 'ناظر (تأییدکننده صحت دینی)', [
            'read' => true, 'stp_validate_content' => true, 'stp_view_reports' => true,
        ] );
    }
    // نوشتن در DB فقط وقتی چیزی واقعاً تغییر کرده باشد (نه در هر بار admin_init).
    if ( $changed || get_option( 'stp_caps_synced' ) !== STP_VERSION ) {
        update_option( 'stp_caps_synced', STP_VERSION );
    }
} );

add_action( 'plugins_loaded', function() {

    /* migration خودکار دیتابیس؛ کامل‌بودن ستون‌ها و indexهای نسخهٔ جاری ملاک است. */
    require_once STP_PATH . 'includes/class-stp-activator.php';
    require_once STP_PATH . 'includes/class-stp-schema.php';
    require_once STP_PATH . 'includes/class-stp-progress-state.php';
    $stp_missing = array_merge( STP_Schema::missing_325(), STP_Schema::missing_37(), STP_Schema::missing_38() );
    if ( ( get_option('stp_db_version') !== STP_DB_VERSION || ! empty( $stp_missing ) ) && ! get_transient( 'stp_migration_backoff' ) ) {
        $stp_mig = STP_Activator::migrate();
        if ( ! empty( $stp_mig['ok'] ) ) {
            update_option( 'stp_db_version', STP_DB_VERSION );
        } else {
            /* شکست migration: نسخهٔ DB ثبت نمی‌شود، سرویس‌های نوشتن refuse می‌کنند (database_failure)،
               و تلاش مجدد ۵ دقیقه به تعویق می‌افتد تا هر درخواست migration سنگین اجرا نکند. */
            set_transient( 'stp_migration_backoff', 1, 300 );
            add_action( 'admin_notices', function() {
                echo '<div class="notice notice-error"><p>شجره طیبه: migration پایگاه داده کامل نشد و ثبت نتیجه/بازخورد موقتاً غیرفعال است. گزارش در گزینهٔ stp_migration_324 ثبت شده است.</p></div>';
            } );
        }
    }
	/* هسته */
	require_once STP_PATH . 'includes/class-stp-validator-messages.php';
	$stp_missing = array_merge( STP_Schema::missing_325(), STP_Schema::missing_37(), STP_Schema::missing_38() );
    STP_Validator_Messages::init();
    require_once STP_PATH . 'includes/class-stp-ownership.php';
    require_once STP_PATH . 'includes/class-stp-db-v2.php';
	require_once STP_PATH . 'includes/class-stp-config.php';
	require_once STP_PATH . 'includes/class-stp-access-policy.php';
	require_once STP_PATH . 'includes/class-stp-authorization.php';
	require_once STP_PATH . 'includes/class-stp-student-profile.php';
	STP_Student_Profile::init();
	require_once STP_PATH . 'includes/class-stp-observability.php';
	require_once STP_PATH . 'includes/class-stp-pilot-health.php';
    require_once STP_PATH . 'includes/class-stp-performance.php';
    require_once STP_PATH . 'includes/class-stp-cache.php';
    STP_Performance::init();
    require_once STP_PATH . 'includes/class-stp-content-revisions.php';
    require_once STP_PATH . 'includes/class-stp-graph-validator-v12.php';
    require_once STP_PATH . 'includes/class-stp-branching-package.php';
	/* چک‌لیست کیفیت محتوا: منبع واحد در includes/ (پیش از مصرف‌کننده‌ها بار می‌شود). */
	require_once STP_PATH . 'includes/class-stp-game-quality.php';
    /* قرارداد بازیِ خارجی (v1): هویت بازی، قاعدهٔ مسیر، فیلتر کلیدهای مانیفست. */
    require_once STP_PATH . 'includes/class-stp-game-packages.php';
    require_once STP_PATH . 'includes/class-stp-ai-workshop.php';
    /* قالب‌های سنی: منبع واحد. پیش از class-stp-course-admin.php و class-stp-app.php بار می‌شود
     * چون هر دو در متدهای خود STP_Age_Templates را صدا می‌زنند. */
    require_once STP_PATH . 'includes/class-stp-age-templates.php';
    /* قالب‌های آمادهٔ داستان شاخه‌ای (مسیر C): منبع واحد. پیش از class-stp-app.php
     * بار می‌شود چون ویرایشگر گراف در «درس تازه» این قالب‌ها را تزریق می‌کند. */
    require_once STP_PATH . 'includes/class-stp-game-templates.php';
    require_once STP_PATH . 'includes/class-stp-lesson-tabs.php';
    STP_AI_Workshop::init();
    STP_Content_Revisions::migrate_existing();
    STP_Content_Revisions::backfill_component_payload();

    require_once STP_PATH . 'includes/class-stp-reflection-db.php';
	require_once STP_PATH . 'includes/class-stp-room-db.php';
	require_once STP_PATH . 'includes/class-stp-consultations.php';
	STP_Consultations::init();
	require_once STP_PATH . 'includes/class-stp-creative-db.php';
    require_once STP_PATH . 'includes/class-stp-sms-hooks.php';
    require_once STP_PATH . 'includes/class-stp-notify.php';
    require_once STP_PATH . 'includes/class-stp-market.php';
    require_once STP_PATH . 'includes/class-stp-leaderboard.php';
    require_once STP_PATH . 'includes/class-stp-session-notifications.php';
    require_once STP_PATH . 'includes/class-stp-notification-bell.php';
    require_once STP_PATH . 'includes/class-stp-rest-api.php';
    require_once STP_PATH . 'includes/class-stp-garden.php';
    require_once STP_PATH . 'includes/class-stp-api-contract.php';
    STP_Garden::init();
    require_once STP_PATH . 'includes/class-stp-test-tools.php';
    STP_Test_Tools::init();
    require_once STP_PATH . 'includes/class-stp-review-service.php';
    require_once STP_PATH . 'includes/class-stp-review-ui.php';
    STP_Review_Service::init();
    require_once STP_PATH . 'includes/class-stp-play-session.php';
    STP_Play_Session::init();
	require_once STP_PATH . 'public/class-stp-play-shortcode.php';
	STP_Play_Shortcode::init();
	require_once STP_PATH . 'public/class-stp-core-shortcodes.php';
	STP_Core_Shortcodes::init();
	require_once STP_PATH . 'includes/class-stp-media-gc.php';
    STP_Media_GC::init();
    require_once STP_PATH . 'includes/class-stp-badge-curve.php';
    require_once STP_PATH . 'includes/class-stp-economy.php';
    require_once STP_PATH . 'includes/class-stp-role-requests.php';
    require_once STP_PATH . 'public/class-stp-wallet.php';
    require_once STP_PATH . 'public/class-stp-app.php';
    STP_App::init();
    /* مسیر تولید یکپارچه: پیش‌تر اینجا تولیدکننده از stp-factory و stp-courses به
     * اپ نقش‌محور (STP_App، stp_view=workshop) ریدایرکت می‌شد. آن ریدایرکت حذف شد
     * تا دو مسیر موازی نباشد و تولیدکننده از همان ویزارد پیشخوان استفاده کند.
     * توجه: یکپارچه‌سازی کامل این دو مسیر تسک جداگانه‌ای است. */
    require_once STP_PATH . 'admin/class-stp-roadmap.php';

    /* پیشخوان */
    if ( is_admin() ) {
        require_once STP_PATH . 'admin/class-stp-users-admin.php';
        STP_Users_Admin::init();
        require_once STP_PATH . 'admin/class-stp-workshop.php';
        STP_Workshop::init();
        require_once STP_PATH . 'admin/class-stp-validator.php';
        STP_Validator::init();
        require_once STP_PATH . 'admin/class-stp-economy-admin.php';
        STP_Economy_Admin::init();
        require_once STP_PATH . 'admin/class-stp-wizard.php';
        STP_Wizard::init();
        require_once STP_PATH . 'admin/class-stp-admin-core.php';
        require_once STP_PATH . 'admin/class-stp-audit-admin.php';
        STP_Audit_Admin::init();
        require_once STP_PATH . 'admin/class-stp-revisions-admin.php';
        STP_Revisions_Admin::init();
        require_once STP_PATH . 'admin/class-stp-performance-admin.php';
        STP_Performance_Admin::init();
        require_once STP_PATH . 'admin/class-stp-course-admin.php';
        /* ⚠️ این فراخوانی حیاتی است و تا پیش از این دور **وجود نداشت**.
         * کلاس دو بخش دارد و هر دو در همین فایل‌اند:
         *   • STP_Course_Admin::init()  → admin_menu ⇒ add_menus() ⇒ زیرمنوهای
         *     «➕ ثبت‌نامِ دانش‌آموز» (stp-enroll) و «🧭 آمادگی پیش از جلسه» (stp-coach-plans)
         *   • STP_Course_Factory::init() → کارخانهٔ تولید محتوا
         * فقط دومی صدا زده می‌شد؛ پس دو زیرمنوی بالا هرگز ثبت نمی‌شدند و هر کاربری
         * (از جمله مربی) با کلیک روی لینکشان، ۴۰۳ وردپرس را می‌گرفت — بدون هیچ
         * سرنخی که گناه از نبودِ ثبت است، نه از capability. */
        /* ⚠️ این تنها مسیر ثبت STP_Course_Admin::init() است.
         * حذفش نکنید. کلاس دیگر خود-ثبت‌کننده نیست
         * (add_action در admin/class-stp-course-admin.php حذف شد).
         * دلیل: ثبت دوگانه روی هوک init، ریسک اجرای دوگانه add_menus() در آینده. */
        STP_Course_Admin::init();
        STP_Course_Factory::init();
        require_once STP_PATH . 'admin/class-stp-reflection-admin.php';
        require_once STP_PATH . 'admin/class-stp-room-admin.php';
        require_once STP_PATH . 'admin/class-stp-creative-admin.php';
        require_once STP_PATH . 'admin/class-stp-game-packages-admin.php';
        STP_Game_Packages_Admin::init();
        require_once STP_PATH . 'admin/class-stp-pilot-fixture.php';
        STP_Pilot_Fixture::init();

        require_once STP_PATH . 'admin/class-stp-organizations-admin.php';
        STP_Organizations_Admin::init();

        /* ابزارهای staging — فقط برای مدیر.
         *
         * ⚠️ COACH-004 (باگ بحرانی، رفع‌شده): شرط قبلی فقط
         * `WP_DEBUG && ! wp_doing_ajax()` بود. کافی نبود، چون این بلاک داخل
         * is_admin() است و روی **هر** درخواست پیشخوان اجرا می‌شود.
         * tests/smoke-test.php در خط ۳۰–۳۱ خود یک wp_die **سطح‌بالا** دارد:
         *     if ( ! current_user_can('manage_options') )
         *         wp_die( 'دسترسی ندارید. این صفحه فقط برای مدیر کل است.' );
         * پس هر کاربر بدون manage_options — از جمله مربی که `read` دارد و
         * باید وارد شود — روی هر صفحهٔ wp-admin همین پیام را می‌گرفت و
         * عملاً از کل پیشخوان بیرون می‌ماند.
         *
         * راه‌حل: manage_options **پیش از** require_once بررسی می‌شود، نه داخل
         * فایل. مزیت: هر دو ابزار (smoke-test و caps-debug) خودبه‌خود پوشش
         * می‌یابند و اگر روزی ابزار سومی اضافه شود که همین الگوی خطرناک را
         * داشته باشد، دیگر لازم نیست یادمان باشد داخلش گارد بگذاریم.
         *
         * wp_doing_ajax() لازم است چون is_admin() برای admin-ajax.php هم true
         * است و درخواست‌های AJAX فرانت‌اند نباید این فایل‌ها را بار کنند. */
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ! wp_doing_ajax() && current_user_can( 'manage_options' ) ) {
            $stp_smoke = STP_PATH . 'tests/smoke-test.php';
            if ( file_exists( $stp_smoke ) ) {
                require_once $stp_smoke;
            }
            /* ابزار تشخیصی capabilityها — همان شرط بارگذاری، چون فقط ابزار staging است. */
            $stp_caps = STP_PATH . 'tests/caps-debug.php';
            if ( file_exists( $stp_caps ) ) {
                require_once $stp_caps;
                if ( class_exists( 'STP_Caps_Debug' ) ) {
                    STP_Caps_Debug::init();
                }
            }
        }

    }

    /* فرانت‌اند */
    require_once STP_PATH . 'public/class-stp-tree-renderer.php';
    require_once STP_PATH . 'public/class-stp-reflection-public.php';
    require_once STP_PATH . 'public/class-stp-room-public.php';
    require_once STP_PATH . 'public/class-stp-creative-public.php';
    require_once STP_PATH . 'public/class-stp-game-shortcode.php';
    STP_Game_Shortcode::init();
    /* توجه: داشبورد دانش‌آموز و والدین در class-stp-notification-bell.php ثبت می‌شوند */

    /* یکپارچه‌سازی‌های اختیاری */
    if ( function_exists('sfwd_lms_init') ) {
        require_once STP_PATH . 'integrations/learndash.php';
    }
    if ( class_exists('GamiPress') ) {
        require_once STP_PATH . 'integrations/gamipress.php';
    }
    require_once STP_PATH . 'integrations/class-stp-jitsi.php';
	require_once STP_PATH . 'includes/class-stp-bricks-b2b-landing.php';

    require_once STP_PATH . 'integrations/class-stp-bricks-element.php';

}, 10 );

/* غیرفعال‌سازیِ تبدیلِ ایموجیِ وردپرس به تصویرِ آنلاینِ s.w.org —
   این تصاویر در محیطِ محلی/آفلاین (مثلِ LocalWP) لود نمی‌شوند و ایموجی‌ها
   به‌شکلِ آیکونِ شکسته دیده می‌شوند. با این کار، ایموجی‌ها به‌صورتِ کاراکترِ
   بومی (native emoji) نمایش داده می‌شوند که همیشه و همه‌جا کار می‌کند. */
add_action( 'init', function () {
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    remove_action( 'admin_print_styles', 'print_emoji_styles' );
    remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
    remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
    remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
    remove_filter( 'the_content', 'wp_staticize_emoji' );
    remove_filter( 'widget_text_content', 'wp_staticize_emoji' );
}, 20 );
