<?php
/**
 * STP_Admin_Core — منوی اصلی، داشبورد، تنظیمات
 */
defined( 'ABSPATH' ) || exit;

class STP_Admin_Core {

    public static function init(): void {
        /* ⚠️ اولویت ۵ عمدی است (نه پیش‌فرض ۱۰).
         * STP_Admin_Core خود-ثبت‌کننده روی init است، اما STP_Course_Admin در
         * plugins_loaded مستقیماً init می‌شود — یعنی add_menus زودتر به صف
         * admin_menu می‌نشیند. نتیجه: add_submenu_page('stp-dashboard', ...)
         * قبل از add_menu_page اجرا می‌شد و hook نامش admin_page_stp-* می‌شد
         * به جای stp-dashboard_page_stp-*. با priority 5، والد قبل از همه
         * فرزندان ثبت می‌شود. (COACH-007) */
        add_action( 'admin_menu',            [ __CLASS__, 'register_menus' ], 5 );
        add_action( 'admin_init',            [ __CLASS__, 'register_settings' ] );
        add_action( 'admin_init',            [ __CLASS__, 'check_coach_manifesto' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_global' ] );
        add_action( 'admin_bar_menu',        [ __CLASS__, 'add_admin_bar_bell' ], 100 );
        add_action( 'wp_ajax_stp_mark_notifications_read', [ __CLASS__, 'ajax_mark_read' ] );
        add_action( 'admin_post_stp_agree_manifesto',      [ __CLASS__, 'handle_agree_manifesto' ] );
    }

    // ── اقدام ۸: بررسی تأیید منشور مربی ────────────────────────────

    public static function check_coach_manifesto(): void {
        $user = wp_get_current_user();
        /* فقط برای مربیان اجرا شود */
        if ( ! in_array('stp_coach', $user->roles) ) return;

        /* اگر قبلاً تأیید کرده، رد شو */
        $agreed = get_user_meta( $user->ID, 'stp_manifesto_agreed', true );
        if ( $agreed ) return;

        /* اگر الان در صفحه منشور است یا در حالِ ارسالِ خودِ فرمِ تأیید (admin-post.php)، رد شو —
           وگرنه این هوک قبل از رسیدنِ درخواست به هندلرِ ذخیره، آن را ریدایرکت می‌کند و تأیید هرگز ذخیره نمی‌شود */
        $current_page = $_GET['page'] ?? '';
        if ( $current_page === 'stp-manifesto' ) return;
        if ( ( $_POST['action'] ?? '' ) === 'stp_agree_manifesto' ) return;
        if ( strpos( $_SERVER['PHP_SELF'] ?? '', 'admin-post.php' ) !== false ) return;

        /* هدایت به صفحه منشور */
        wp_redirect( admin_url('admin.php?page=stp-manifesto') );
        exit;
    }

    public static function handle_agree_manifesto(): void {
        check_admin_referer('stp_manifesto_agree');
        $uid = get_current_user_id();
        if ( ! $uid ) wp_die('خطا');

        update_user_meta( $uid, 'stp_manifesto_agreed', [
            'agreed_at' => current_time('mysql'),
            'ip'        => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);

        wp_redirect( admin_url('admin.php?page=stp-dashboard&manifesto=agreed') );
        exit;
    }

    // ── منوها ────────────────────────────────────────────────────────

    public static function register_menus(): void {
        add_menu_page(
            'شجره طیبه', 'شجره طیبه',
            'read', 'stp-dashboard',
            [ __CLASS__, 'page_dashboard' ],
            'data:image/svg+xml;base64,' . base64_encode(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1C6 1 3 5 3 9c0 3 2 5 4 6v3h6v-3c2-1 4-3 4-6 0-4-3-8-7-8z"/></svg>'
            ),
            25
        );

        add_submenu_page( 'stp-dashboard', 'داشبورد', 'داشبورد', 'read', 'stp-dashboard', [ __CLASS__, 'page_dashboard' ] );

        /* صفحه منشور — مخفی از منو ولی قابل دسترسی */
        add_submenu_page( null, 'منشور اخلاق مربیگری', 'منشور', 'stp_manage_room', 'stp-manifesto', [ __CLASS__, 'page_manifesto' ] );

        if ( current_user_can('manage_stp_users') ) {
            add_submenu_page( 'stp-dashboard', 'روابط', '👥 روابط', 'manage_stp_users', 'stp-relationships', [ __CLASS__, 'page_relationships' ] );
            add_submenu_page( 'stp-dashboard', 'ابزارهای تخصصی مدیر', '🛠️ ابزارهای تخصصی مدیر', 'manage_options', 'stp-special-tools', [ __CLASS__, 'page_special_tools' ] );
        }

        // این routeها عمداً در منوی جداگانه نمایش داده نمی‌شوند؛ اما WordPress
        // باید page hook آن‌ها را ثبت کند تا لینک‌های ابزارهای تخصصی 403 کاذب ندهند.
        add_submenu_page( null, 'خطاها و Audit Trail', 'Audit Trail', 'manage_options', 'stp-audit', [ 'STP_Audit_Admin', 'page' ] );
        add_submenu_page( null, 'نسخه‌های محتوا', 'نسخه‌های محتوا', 'manage_options', 'stp-revisions', [ 'STP_Revisions_Admin', 'page' ] );
		add_submenu_page( null, 'عملکرد و ذخیره‌سازی موقت', 'عملکرد و ذخیره‌سازی موقت', 'manage_options', 'stp-performance', 'STP_Performance_Admin::page' );
		add_submenu_page( null, 'سلامت پایلوت', 'سلامت پایلوت', 'manage_options', 'stp-pilot-health', [ 'STP_Pilot_Health', 'page' ] );
		add_submenu_page( null, 'دادهٔ نمونهٔ پایلوت', 'دادهٔ نمونهٔ پایلوت', 'manage_options', 'stp-pilot-fixture', [ 'STP_Pilot_Fixture', 'page' ] );
		add_submenu_page( null, 'تنظیمات تخصصی', 'تنظیمات تخصصی', 'manage_options', 'stp-settings', [ __CLASS__, 'page_settings' ] );
    }

    /** راهنمای متمرکز ابزارهای فنی؛ مسیرهای قدیمی هر ابزار همچنان حفظ می‌شوند. */
    public static function page_special_tools(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'دسترسی ندارید.' );
        $tools = [
            [ 'stp-audit', '🧭 خطاها و گزارش رویدادها', 'گزارش خطاها و رویدادهای فنی.' ],
            [ 'stp-revisions', '🧬 نسخه‌های محتوا', 'بازبینی و بازگردانی نسخه‌های محتوایی.' ],
			[ 'stp-performance', '⚡ عملکرد و ذخیره‌سازی موقت', 'پایش عملکرد و ذخیره‌سازی موقت سامانه.' ],
			[ 'stp-pilot-health', '🩺 سلامت پایلوت', 'بررسی فقط‌خواندنی پایگاه داده، قرارداد بازی و شاخص‌های اجرای پایلوت.' ],
			[ 'stp-pilot-fixture', '🧪 دادهٔ نمونهٔ پایلوت', 'ساخت دادهٔ کنترل‌شدهٔ ۲۱ درسی و اجرای آزمون سریع مسیر کامل.' ],
			[ 'stp-settings', '⚙️ تنظیمات تخصصی', 'تنظیمات اتصال‌ها، نگه‌داری و رفتار سیستم.' ],
        ];
        echo '<div class="wrap stp-admin" dir="rtl"><h1>🛠️ ابزارهای تخصصی مدیر</h1><p>این بخش برای توسعه‌دهنده و مدیر متخصص شجره طیبه است.</p><div class="stp-hub">';
        foreach ( $tools as $tool ) {
            echo '<a class="stp-feat" href="' . esc_url( admin_url( 'admin.php?page=' . $tool[0] ) ) . '"><div class="fic">🛠️</div><h3>' . esc_html( $tool[1] ) . '</h3><p>' . esc_html( $tool[2] ) . '</p><div class="ftop"><span class="go">ورود ←</span></div></a>';
        }
        echo '</div></div>';
    }

    // ── اقدام ۸: صفحه منشور اخلاق مربیگری ─────────────────────────

    public static function page_manifesto(): void {
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:700px">

            <div style="text-align:center;padding:24px 0 16px">
                <span style="font-size:48px">📜</span>
                <h1 style="margin:8px 0 4px;color:#1b5e20">منشور اخلاق مربیگری</h1>
                <p style="color:#666;font-size:14px">شجره طیبه — پیش از شروع فعالیت، این منشور را با دقت بخوانید</p>
            </div>

            <div style="background:#e8f5e9;border-right:4px solid #2e7d32;
                        border-radius:8px;padding:16px 20px;margin-bottom:24px">
                <p style="margin:0;font-size:14px;color:#1b5e20;line-height:1.9">
                    <strong>«وَقُل رَّبِّ زِدْنِی عِلْمًا»</strong> — طه ۱۱۴
                    <br>
                    مربی در این پلتفرم نقش یک «مزکی» دارد، نه فقط معلم.
                    مسئولیت شما در برابر رشد اخلاقی کودکان امانتی الهی است.
                </p>
            </div>

            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;
                        padding:20px 24px;margin-bottom:20px">
                <h3 style="margin:0 0 16px;color:#1b5e20;font-size:15px">تعهدات اخلاقی مربی</h3>

                <?php
                $items = [
                    [ '🤝', 'ادب و کرامت', 'در تمام تعاملات متنی و تصویری، حیا، ادب و کرامت انسانی را رعایت می‌کنم.' ],
                    [ '🔒', 'حریم خصوصی', 'اطلاعات دانش‌آموزان و خانواده‌هایشان را کاملاً محرمانه نگه می‌دارم و به هیچ شخص ثالثی منتقل نمی‌کنم.' ],
                    [ '📱', 'ارتباط در بستر پلتفرم', 'هیچ ارتباطی خارج از این پلتفرم با دانش‌آموزان برقرار نمی‌کنم. تعاملات محدود به ساعات اداری مشخص است.' ],
                    [ '🚫', 'عدم سوءاستفاده', 'از موقعیت مربیگری برای اهداف شخصی، مالی، سیاسی یا هیچ هدف غیرتربیتی استفاده نمی‌کنم.' ],
                    [ '🚨', 'گزارش تخلف', 'هرگونه تخلف از سایر مربیان یا اعضا را فوراً به مدیر گزارش می‌دهم و از سکوت در برابر آسیب به کودکان خودداری می‌کنم.' ],
                    [ '📚', 'رشد مستمر', 'برای ارتقای مهارت‌های تربیتی خود تلاش مستمر می‌کنم و از دانش روز در تعلیم و تربیت اسلامی بهره می‌گیرم.' ],
                    [ '🎯', 'تمرکز بر تزکیه', 'هدف اصلی من «تزکیه» است، نه فقط آموزش. موفقیت واقعی دانش‌آموز را در رشد اخلاقی او می‌بینم، نه در نمره یا نشان.' ],
                    [ '🤲', 'اخلاص در نیت', 'فعالیتم را با نیت خالص برای رضای خدا و خدمت به کودکان شروع می‌کنم، نه برای مطرح شدن یا منافع دیگر.' ],
                ];
                foreach ( $items as [$icon, $title, $text] ) : ?>
                    <div style="display:flex;gap:12px;align-items:flex-start;
                                padding:10px 0;border-bottom:1px solid #f5f5f5">
                        <span style="font-size:20px;width:28px;flex-shrink:0"><?php echo $icon; ?></span>
                        <div>
                            <strong style="font-size:13px;color:#222"><?php echo $title; ?></strong>
                            <p style="margin:3px 0 0;font-size:13px;color:#555;line-height:1.65">
                                <?php echo $text; ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- فرم تأیید -->
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('stp_manifesto_agree'); ?>
                <input type="hidden" name="action" value="stp_agree_manifesto">

                <div style="background:#fff8e1;border:1px solid #f9a825;border-radius:8px;
                            padding:14px 18px;margin-bottom:16px">
                    <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer">
                        <input type="checkbox" name="confirm" value="1" required
                               style="margin-top:3px;width:16px;height:16px;flex-shrink:0">
                        <span style="font-size:13px;color:#333;line-height:1.7">
                            من <strong><?php echo esc_html(wp_get_current_user()->display_name); ?></strong>،
                            تمام بندهای منشور بالا را با دقت خواندم، درک کردم و متعهد می‌شوم
                            که در تمام فعالیت‌هایم در پلتفرم شجره طیبه به آن‌ها پایبند باشم.
                            می‌دانم که نقض این منشور می‌تواند منجر به لغو دسترسی من شود.
                        </span>
                    </label>
                </div>

                <div style="display:flex;gap:10px;align-items:center">
                    <?php submit_button( '✅ تأیید منشور و ورود به پیشخوان', 'primary', 'submit', false,
                        ['style' => 'background:#1b5e20;border-color:#1b5e20;height:40px;font-size:14px', 'disabled'=>'disabled', 'id'=>'stp-manifesto-submit'] ); ?>
                    <span id="stp-manifesto-countdown" style="font-size:12px;color:#999">⏳ فرصتِ مطالعه: <strong id="stp-cd-num">30</strong> ثانیه</span>
                </div>
                <script>
                (function(){
                    var n=30, num=document.getElementById('stp-cd-num'), lbl=document.getElementById('stp-manifesto-countdown'), btn=document.getElementById('stp-manifesto-submit');
                    var t=setInterval(function(){
                        n--; if(num) num.textContent=n;
                        if(n<=0){ clearInterval(t); if(btn) btn.removeAttribute('disabled'); if(lbl) lbl.textContent='می‌توانید تأیید کنید.'; }
                    },1000);
                })();
                </script>
            </form>
        </div>
        <?php
    }

    /** فهرست مدیریتیِ مربیانی که منشور را تأیید کرده‌اند؛ بدون نمایش متن منشور در پنل مدیر. */
    public static function page_manifesto_approvals(): void {
        if ( ! current_user_can('manage_stp_users') ) wp_die('دسترسی ندارید.', 403);
        $coaches = get_users([
            'role'       => 'stp_coach',
            'meta_key'   => 'stp_manifesto_agreed',
            'number'     => 500,
            'orderby'    => 'display_name',
            'order'      => 'ASC',
        ]);
        $rows = [];
        foreach ( $coaches as $coach ) {
            $meta = get_user_meta( $coach->ID, 'stp_manifesto_agreed', true );
            if ( ! is_array($meta) || empty($meta['agreed_at']) ) continue;
            $rows[] = [ 'user' => $coach, 'agreed_at' => (string) $meta['agreed_at'] ];
        }
        usort( $rows, static function( $a, $b ) { return strcmp($b['agreed_at'], $a['agreed_at']); } );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>📜 مربیانِ تأییدکنندهٔ منشور</h1>
            <p>این فهرست فقط وضعیت تأیید و زمان ثبت آن را نشان می‌دهد؛ متن منشور در پنل مدیریت نمایش داده نمی‌شود.</p>
            <?php if ( empty($rows) ) : ?>
                <div class="notice notice-info inline"><p>هنوز هیچ مربی‌ای منشور را تأیید نکرده است.</p></div>
            <?php else : ?>
                <table class="widefat striped" style="max-width:900px">
                    <thead><tr><th>نام مربی</th><th>نام کاربری</th><th>زمان تأیید</th><th>وضعیت</th></tr></thead>
                    <tbody>
                    <?php foreach ( $rows as $row ) : $coach = $row['user']; ?>
                        <tr>
                            <td><?php echo esc_html($coach->display_name); ?></td>
                            <td><code><?php echo esc_html($coach->user_login); ?></code></td>
                            <td><?php echo esc_html(wp_date('Y/m/d H:i', strtotime($row['agreed_at']))); ?></td>
                            <td><span style="color:#1b5e20">✓ تأیید شده</span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── داشبورد اصلی — بر اساس نقش ──────────────────────────────────

    public static function page_dashboard(): void {
        $user  = wp_get_current_user();
        $roles = (array) $user->roles;
        $is_admin = in_array('administrator',$roles,true) || in_array('stp_admin',$roles,true) || current_user_can('manage_options');
        $is_coach = in_array('stp_coach',$roles,true);

        // عنوان نقش برای هدر
        $role_label = $is_admin ? 'مرکز مدیریت پلتفرم'
                    : ($is_coach ? 'پنل مربی — نقشه‌ی راه شما'
                    : (in_array('stp_creator',$roles,true) ? 'پنل تولیدکننده محتوا'
                    : (in_array('stp_student',$roles,true) ? 'مسیر رشد من' : 'مدرسه مجازی قرآن')));
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <div class="stp-hero">
                <h1>🌳 شجره طیبه</h1>
                <p class="stp-sub"><?php echo esc_html($role_label); ?></p>
                <div class="stp-badges">
                    <span class="stp-chip">خوش آمدید، <b><?php echo esc_html($user->display_name); ?></b></span>
                    <?php if ($is_admin): ?><span class="stp-chip">نسخه <b><?php echo esc_html(STP_VERSION); ?></b></span><?php endif; ?>
                </div>
            </div>
            <?php
            if      ( $is_admin ) self::dash_admin();
            elseif  ( $is_coach ) self::dash_coach( $user->ID );
            elseif  ( in_array('stp_student',$roles,true) ) self::dash_student( $user->ID );
            else    self::dash_light( $roles );
            ?>
        </div>
        <?php
    }

    /* راهنمای رنگ میوه‌ها */
    private static function tree_legend(): void { ?>
        <div class="stp-legend">
            <b>راهنمای درخت:</b>
            <span><i class="dot" style="background:#dfe9e0"></i> شروع‌نشده</span>
            <span><i class="dot" style="background:#9ccc9e"></i> در مسیر</span>
            <span><i class="dot" style="background:#28a745"></i> نزدیک تکمیل</span>
            <span><i class="dot" style="background:#1b7a33;box-shadow:0 0 4px #d4a017"></i> رسیده (۱۰۰٪)</span>
        </div>
    <?php }

    /* ── داشبورد مدیر ─────────────────────────────────────────── */
    private static function dash_admin(): void {
        global $wpdb;
        $cap_key = $wpdb->prefix . 'capabilities';
        $c = [
            'students' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}usermeta WHERE meta_key=%s AND meta_value LIKE %s", $cap_key, '%stp_student%' ) ),
            'coaches'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}usermeta WHERE meta_key=%s AND meta_value LIKE %s", $cap_key, '%stp_coach%' ) ),
            'creators' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}usermeta WHERE meta_key=%s AND meta_value LIKE %s", $cap_key, '%stp_creator%' ) ),
            'validators' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}usermeta WHERE meta_key=%s AND meta_value LIKE %s", $cap_key, '%stp_validator%' ) ),
            'courses'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses"),
            'lessons'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons"),
            'plays'    => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_play_sessions"),
            'ideas'    => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_idea_bank"),
            'pending'  => STP_Review_Service::count_pending( 0 ),   // 3.24: همان predicate سرویس Review
        ];
        $cards = [
            ['👨‍🎓',$c['students'],'دانش‌آموز','',admin_url('admin.php?page=stp-users')],
            ['🧑‍🏫',$c['coaches'],'مربی','',admin_url('admin.php?page=stp-users')],
            ['📚',$c['courses'],'دوره','',admin_url('admin.php?page=stp-courses')],
            ['📝',$c['lessons'],'درس','',admin_url('admin.php?page=stp-courses')],
            ['🎮',$c['plays'],'اجرای درس','',admin_url('admin.php?page=stp-reflections')],
            ['💡',$c['ideas'],'ایده','',admin_url('admin.php?page=stp-creative&stp_action=idea_bank')],
            ['⏳',$c['pending'],'در انتظار تأیید',$c['pending']>0?'alert':'',admin_url('admin.php?page=stp-reflections&stp_action=pending')],
        ];
        echo '<div class="stp-stats">';
        foreach ($cards as $cd){ list($ic,$v,$l,$cls,$href)=$cd;
            $inner = '<span class="ic">'.$ic.'</span><div class="n">'.number_format_i18n($v).'</div><div class="l">'.$l.'</div>';
            echo '<a class="stp-stat '.$cls.'" style="text-decoration:none;color:inherit" href="'.esc_url($href).'">'.$inner.'</a>';
        }
        echo '</div>';

        $control = [
            'creators'      => $c['creators'],
            'validators'    => $c['validators'],
            'course_review' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses WHERE validation_status IN ('pending','needs_reapproval')" ),
            'lesson_review' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_revisions WHERE state IN ('pending','needs_reapproval')" ),
            'withdrawals'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}stp_withdrawals WHERE status='pending'" ),
        ];
        $health = class_exists( 'STP_Pilot_Health' ) ? STP_Pilot_Health::report() : [ 'ok' => false ];
        echo '<div class="stp-section-title">🧭 مرکز کنترل امروز</div><div class="stp-stats">';
        $control_cards = [
            ['✍️', $control['creators'], 'تولیدکننده', '', admin_url('admin.php?page=stp-users&role=stp_creator')],
            ['🛡️', $control['validators'], 'ناظر', '', admin_url('admin.php?page=stp-users&role=stp_validator')],
            ['⏳', $control['course_review'], 'دورهٔ منتظر بازبینی', $control['course_review'] > 0 ? 'alert' : '', admin_url('admin.php?page=stp-validate')],
            ['📄', $control['lesson_review'], 'نسخهٔ درس منتظر بازبینی', $control['lesson_review'] > 0 ? 'alert' : '', admin_url('admin.php?page=stp-revisions')],
            ['💵', $control['withdrawals'], 'برداشتِ منتظر بررسی', $control['withdrawals'] > 0 ? 'alert' : '', admin_url('admin.php?page=stp-economy')],
        ];
        foreach ( $control_cards as $cd ) {
            list( $ic, $value, $label, $class, $href ) = $cd;
            echo '<a class="stp-stat '.esc_attr($class).'" style="text-decoration:none;color:inherit" href="'.esc_url($href).'">'
                .'<span class="ic">'.esc_html($ic).'</span><div class="n">'.number_format_i18n($value).'</div><div class="l">'.esc_html($label).'</div></a>';
        }
        $health_url = admin_url('admin.php?page=stp-pilot-health');
        echo '<a class="stp-stat '.( $health['ok'] ? '' : 'alert' ).'" style="text-decoration:none;color:inherit" href="'.esc_url($health_url).'">'
            .'<span class="ic">🩺</span><div class="n">'.( $health['ok'] ? '✓' : '!' ).'</div><div class="l">'.( $health['ok'] ? 'سلامت پایلوت آماده' : 'سلامت پایلوت نیازمند بررسی' ).'</div></a></div>';

        // درخت‌های همه‌ی دوره‌ها (تجمیعی)
        echo '<div class="stp-section-title">🌳 درخت‌های دوره‌ها (نمای کلان)</div>';
        $per_page = 5;
        $course_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses" );
        $course_pages = max( 1, (int) ceil( $course_total / $per_page ) );
        $course_page = max( 1, absint( $_GET['stp_course_page'] ?? 1 ) );
        $course_page = min( $course_page, $course_pages );
        $course_offset = ( $course_page - 1 ) * $per_page;
        $courses = $wpdb->get_results( $wpdb->prepare(
            "SELECT id,title,age_group FROM {$wpdb->prefix}stp_courses ORDER BY id DESC LIMIT %d OFFSET %d",
            $per_page, $course_offset
        ) );
        if ( $courses ) {
            self::tree_legend();
            echo '<div class="stp-trees">';
            foreach ($courses as $co){
                $fruits = STP_Roadmap::course_fruits_aggregate( (int)$co->id );
                echo STP_Roadmap::render_tree( $co->title, $fruits, 'گروه سنی: '.$co->age_group,
                    admin_url('admin.php?page=stp-courses&stp_action=lessons&course_id='.$co->id) );
            }
            echo '</div>';
            if ( $course_pages > 1 ) {
                $first = $course_offset + 1;
                $last  = min( $course_offset + $per_page, $course_total );
                $prev_url = add_query_arg( [ 'page' => 'stp-dashboard', 'stp_course_page' => $course_page - 1 ], admin_url( 'admin.php' ) );
                $next_url = add_query_arg( [ 'page' => 'stp-dashboard', 'stp_course_page' => $course_page + 1 ], admin_url( 'admin.php' ) );
                echo '<div style="display:flex;gap:8px;align-items:center;justify-content:center;flex-wrap:wrap;margin:18px 0 8px">';
                if ( $course_page > 1 ) echo '<a class="button" href="'.esc_url( $prev_url ).'">← ۵ دورهٔ قبلی</a>';
                echo '<span style="font-size:13px;color:#666">نمایش دوره‌های '.$first.' تا '.$last.' از '.$course_total.'</span>';
                if ( $course_page < $course_pages ) echo '<a class="button button-primary" href="'.esc_url( $next_url ).'">۵ دورهٔ بعدی →</a>';
                echo '</div>';
            }
        } else {
            echo '<div class="stp-empty"><div class="big">🌱</div><h3>هنوز درختی کاشته نشده</h3>'
               . '<p>اولین دوره را بسازید تا نخستین درختِ شجره طیبه جوانه بزند.</p>'
               . '<a class="button button-primary" href="'.admin_url('admin.php?page=stp-courses&stp_action=edit').'">+ ساخت اولین دوره</a></div>';
        }

        self::feature_hub($c);

        $gc = get_option('stp_media_gc_last', []);
        echo '<div class="stp-sysbar"><span>📦 نسخه: <b>'.esc_html(STP_VERSION).'</b></span>'
           . '<span>🗄️ دیتابیس: v<b>'.esc_html(STP_DB_VERSION).'</b></span>'
           . '<span>🎮 کل اجراها: <b>'.number_format_i18n($c['plays']).'</b></span>'
           . (!empty($gc['time'])?'<span>🧹 آخرین پاک‌سازی: <b>'.esc_html($gc['time']).'</b></span>':'')
           . '</div>';
    }

    /* ── داشبورد مربی ─────────────────────────────────────────── */
    private static function dash_coach( int $uid ): void {
        global $wpdb;
        // دوره‌هایی که این مربی در آن‌ها دانش‌آموز دارد یا سازنده‌ی آن‌هاست
        $course_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT course_id FROM {$wpdb->prefix}stp_enrollments WHERE coach_id = %d", $uid
        ) );
        $own = $wpdb->get_col( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}stp_courses WHERE created_by = %d", $uid
        ) );
        $course_ids = array_unique( array_map('intval', array_merge($course_ids ?: [], $own ?: [])) );

        $my_students = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT student_id) FROM {$wpdb->prefix}stp_enrollments WHERE coach_id = %d AND status='active'", $uid
        ) );
        $my_pending = STP_Review_Service::count_pending( $uid );   // 3.24: تنها منبع counter

        $cards = [
            ['👨‍🎓',$my_students,'دانش‌آموزان من',''],
            ['📚',count($course_ids),'دوره‌های من',''],
            ['⏳',$my_pending,'منتظر بازخورد من',$my_pending>0?'alert':'', admin_url('admin.php?page=stp-reflections&stp_action=pending')],
        ];
        echo '<div class="stp-stats">';
        foreach ($cards as $cd){ list($ic,$v,$l,$cls)=$cd; $href = $cd[4] ?? '';
            $inner = '<span class="ic">'.$ic.'</span><div class="n">'.number_format_i18n($v).'</div><div class="l">'.$l.'</div>';
            // کارت pending یا واقعاً لینک کار می‌کند (صف کار مربی) یا اصلاً کلیک‌پذیر نیست
            if ( $href ) echo '<a class="stp-stat '.$cls.'" style="text-decoration:none;color:inherit" href="'.esc_url($href).'">'.$inner.'</a>';
            else         echo '<div class="stp-stat '.$cls.'">'.$inner.'</div>';
        }
        echo '</div>';

        echo '<div class="stp-section-title">🌳 نقشه‌ی راه دوره‌های من</div>';
        if ( $course_ids ) {
            self::tree_legend();
            echo '<div class="stp-trees">';
            foreach ($course_ids as $cid){
                $co = $wpdb->get_row( $wpdb->prepare("SELECT id,title,age_group FROM {$wpdb->prefix}stp_courses WHERE id=%d",$cid) );
                if (!$co) continue;
                $fruits = STP_Roadmap::course_fruits_aggregate( (int)$co->id, $uid );
                echo STP_Roadmap::render_tree( $co->title, $fruits, 'کلاس شما — گروه '.$co->age_group,
                    admin_url('admin.php?page=stp-coach-plans') );
            }
            echo '</div>';
        } else {
            echo '<div class="stp-empty"><div class="big">🌱</div><h3>هنوز دوره‌ای به شما سپرده نشده</h3>'
               . '<p>وقتی دانش‌آموزی به کلاس شما اضافه شود، درختِ دوره‌اش اینجا ظاهر می‌شود.</p></div>';
        }

        // امکاناتِ مربی
        echo '<div class="stp-section-title">ابزارهای من</div><div class="stp-hub">';
        self::feat('stp-coach-plans','📚','is-blue','آمادگی پیش از جلسه','مرور پرسش‌ها، چالش‌ها و نکات هر درس پیش از جلسهٔ آنلاین.','stp_view_all_attempts','');
        /* COACH-001: پیش‌تر زیرمنوی stp-enroll ثبت می‌شد اما از هیچ هابی لینک نداشت؛
         * یعنی مربی فقط با تایپِ دستیِ URL به آن می‌رسید. این ورودی همان حلقهٔ گمشده است.
         * عنوان باید با عنوانِ add_submenu_page در class-stp-course-admin.php یکی بماند. */
        self::feat('stp-enroll','➕','','ثبت‌نام دانش‌آموز','ثبت‌نامِ مستقیمِ دانش‌آموز در یک دوره، بدونِ نیاز به ساختنِ اتاق یا کلاسِ آنلاین.','stp_view_all_attempts','');
        self::feat('stp-rooms','🎤','is-cyan','کلاس مجازی و حضور و غیاب','برگزاری جلسات زنده، اتاق‌بندی، و بررسی حضور دانش‌آموزان.','stp_view_all_attempts','');
        self::feat('stp-reflections','🧠','is-amber','تأمل‌ها و بازخورد','دیدن تأمل‌های دانش‌آموزان و ثبت بازخورد و تأیید رشد.','stp_view_all_attempts','');
        echo '</div>';
    }

    /* ── داشبورد دانش‌آموز (نمای ساده) ─────────────────────────── */
    private static function dash_student( int $uid ): void {
        global $wpdb;
        $enr = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.id,c.title,c.age_group FROM {$wpdb->prefix}stp_enrollments e
             JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
             WHERE e.student_id=%d AND e.status='active'", $uid
        ) );
        echo '<div class="stp-section-title">🌳 درخت‌های من</div>';
        if ( $enr ) {
            self::tree_legend();
            echo '<div class="stp-trees">';
            foreach ($enr as $co){
                $fruits = STP_Roadmap::course_fruits_for_student( (int)$co->id, $uid );
                echo STP_Roadmap::render_tree( $co->title, $fruits, 'گروه '.$co->age_group );
            }
            echo '</div>';
        } else {
            echo '<div class="stp-empty"><div class="big">🌱</div><h3>هنوز در دوره‌ای ثبت‌نام نکرده‌ای</h3><p>به‌زودی مربی تو را به یک دوره اضافه می‌کند.</p></div>';
        }
    }

    /* ── داشبورد سبک برای سایر نقش‌ها ──────────────────────────── */
    private static function dash_light( array $roles ): void {
        echo '<div class="stp-hub">';
        if ( current_user_can('stp_manage_contents') ){
            self::feat('stp-courses','📚','is-blue','دوره‌ها و درس‌نامه‌ها','ساخت و مدیریت محتوای آموزشی.','stp_manage_contents','');
            self::feat('stp-creative','✨','is-purple','چالش خلاق','ساخت چالش‌ها و سوالات باز.','stp_manage_contents','');
        }
        if ( current_user_can('stp_view_child_progress') ){
            self::feat('stp-reflections','🧠','is-amber','پیشرفت فرزندم','دیدن رشد و تأمل‌های فرزندتان.','stp_view_child_progress','');
        }
        echo '</div>';
        if ( ! current_user_can('stp_manage_contents') && ! current_user_can('stp_view_child_progress') ) {
            echo '<div class="stp-empty"><div class="big">🌳</div><h3>به شجره طیبه خوش آمدید</h3><p>به‌زودی بخش‌های مرتبط با نقش شما اینجا ظاهر می‌شود.</p></div>';
        }
    }

    /* شبکه‌ی کاملِ امکانات (مدیر) */
    private static function feature_hub( array $c ): void {
        echo '<div class="stp-section-title">همه‌ی امکانات</div><div class="stp-hub">';
        self::feat('stp-wizard','🚀','is-blue','شروع به کار','راه‌اندازیِ سریع + ساختِ دیتای نمونه برای دیدنِ کلِ چرخه.','manage_stp_users','');
        self::feat('stp-users','👤','is-cyan','کاربران و نقش‌ها','اعطای نقش به کاربران به‌صورت تک یا گروهی، با جست‌وجوی سریع.','manage_stp_users','');
        self::feat('stp-workshop','🏭','is-purple','کارگاه تولید محتوا','محتوای تولیدکنندگان، وضعیت تأیید، آمار اثرگذاری و برترین‌ها.','stp_manage_contents','');
        self::feat('stp-validate','🛡️','is-amber','بازبینی ناظر','صفِ تأییدِ صحتِ دینی: تأیید، رد، یا درخواست اصلاح محتوا.','stp_validate_content','');
        self::feat('stp-economy','💎','is-purple','اقتصاد و وقف','گردشِ اعتبار، دفترِ شفافِ وقف، و درخواست‌های برداشت.','manage_stp_users','');
        self::feat('stp-courses','📚','is-blue','دوره‌ها و درس‌ها','ساخت دوره، درس‌نامه، طرح درس ۱۲-بخشی، مرحله‌ها و قهرمان قرآنی.','stp_manage_contents',$c['courses'].' دوره');
        self::feat('stp-creative','✨','is-purple','چالش خلاق و ذهن‌آزمای','مدیریت چالش‌ها، سوالات باز سنی، بانک ایده و بازبینی پاسخ‌ها.','stp_manage_contents',$c['ideas'].' ایده');
        self::feat('stp-rooms','🎤','is-cyan','کلاس مجازی','اتاق‌های Jitsi، اتاق‌بندی سن/جنسیت، جلسات زنده و حضور و غیاب.','stp_view_all_attempts','');
        self::feat('stp-reflections','🧠','is-amber','سرنخ‌ها و تأمل','سرنخ‌های تفکر، کارنامه‌ی زنده، و بازخورد مربی بر تأمل‌ها.','stp_view_all_attempts','');
        self::feat('stp-relationships','👨‍👩‍👧','is-rose','روابط خانواده','اتصال والدین به دانش‌آموزان برای حلقه‌ی بازخورد سه‌منبعی.','manage_stp_users','');
        self::feat('stp-settings','⚙️','','تنظیمات','Jitsi، پیامک، منحنی کاهش نشان، نگه‌داری دیسک و پاک‌سازی رسانه.','manage_stp_users','');
        self::feat('stp-manifesto-approvals','📜','is-amber','تأیید منشور مربیان','فهرست مربیانی که منشور را تأیید کرده‌اند، همراه با زمان تأیید.','manage_stp_users','');
        echo '</div>';
    }

    private static function feat( $page, $icon, $color, $title, $desc, $cap, $count ): void {
        if ( ! current_user_can($cap) && ! current_user_can('manage_options') ) {
            return;
        }
        $url = admin_url('admin.php?page=' . $page);
        ?>
        <a class="stp-feat <?php echo esc_attr($color); ?>" href="<?php echo esc_url($url); ?>">
            <div class="fic"><?php echo $icon; ?></div>
            <h3><?php echo esc_html($title); ?></h3>
            <p><?php echo esc_html($desc); ?></p>
            <div class="ftop">
                <span class="go">ورود ←</span>
                <?php if ($count): ?><span class="fcount"><?php echo esc_html($count); ?></span><?php endif; ?>
            </div>
        </a>
        <?php
    }

    private static function dashboard_creator(): void {
        global $wpdb;
        $courses  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses");
        $lessons  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons");
        $plans    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_plans");
        $missing  = $lessons - $plans;
        ?>
        <div class="stp-dash-grid">
            <div class="stp-dash-card">
                <div class="stp-dc-num"><?php echo $courses; ?></div>
                <div class="stp-dc-label">دوره</div>
            </div>
            <div class="stp-dash-card">
                <div class="stp-dc-num"><?php echo $lessons; ?></div>
                <div class="stp-dc-label">درس</div>
            </div>
            <div class="stp-dash-card <?php echo $missing > 0 ? 'stp-dc--warn' : ''; ?>">
                <div class="stp-dc-num"><?php echo $missing; ?></div>
                <div class="stp-dc-label">طرح درس ناقص</div>
            </div>
        </div>
        <div class="stp-dash-actions">
            <a href="<?php echo admin_url('admin.php?page=stp-courses&stp_action=edit'); ?>" class="button button-primary">+ دوره جدید</a>
            <a href="<?php echo admin_url('admin.php?page=stp-creative&stp_action=edit_challenge'); ?>" class="button">+ چالش خلاق</a>
        </div>
        <?php
    }

    private static function dashboard_coach(): void {
        global $wpdb;
        $coach_id    = get_current_user_id();
        $pending     = STP_Review_Service::count_pending( $coach_id );   // 3.24: همان predicate
        $sessions    = STP_Room_DB::get_upcoming_sessions( $coach_id );
        ?>
        <div class="stp-dash-grid">
            <a class="stp-dash-card <?php echo $pending > 0 ? 'stp-dc--alert' : ''; ?>" style="text-decoration:none;color:inherit"
               href="<?php echo esc_url( admin_url( 'admin.php?page=stp-reflections&stp_action=pending' ) ); ?>">
                <div class="stp-dc-num"><?php echo (int) $pending; ?></div>
                <div class="stp-dc-label">منتظر بازخورد من</div>
            </a>
            <div class="stp-dash-card">
                <div class="stp-dc-num"><?php echo count($sessions); ?></div>
                <div class="stp-dc-label">جلسه آینده</div>
            </div>
        </div>
        <?php if ( ! empty($sessions) ) : ?>
        <h3>جلسات آینده</h3>
        <ul>
            <?php foreach($sessions as $s): ?>
                <li>
                    <a href="<?php echo admin_url("admin.php?page=stp-rooms&stp_action=session&id={$s->id}"); ?>">
                        <?php echo esc_html($s->title); ?>
                    </a>
                    — <?php echo date_i18n('j F H:i', strtotime($s->scheduled_at)); ?>
                    <?php if($s->status==='live'): ?>
                        <span style="color:#e53935;font-weight:600">🔴 زنده</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php
    }

    private static function dashboard_admin(): void {
        global $wpdb;
        $stats = [
            'دانش‌آموز'       => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}users u JOIN {$wpdb->prefix}usermeta m ON m.user_id=u.ID WHERE m.meta_key='wp_capabilities' AND m.meta_value LIKE '%stp_student%'"),
            'مربی'           => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}users u JOIN {$wpdb->prefix}usermeta m ON m.user_id=u.ID WHERE m.meta_key='wp_capabilities' AND m.meta_value LIKE '%stp_coach%'"),
            'دوره فعال'      => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses WHERE status='active'"),
            'درس کامل‌شده'   => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress WHERE status='approved'"),
            'ایده در بانک'   => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_idea_bank"),
        ];
        ?>
        <div class="stp-dash-grid">
            <?php foreach($stats as $label => $val): ?>
                <div class="stp-dash-card">
                    <div class="stp-dc-num"><?php echo intval($val); ?></div>
                    <div class="stp-dc-label"><?php echo $label; ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    // ── صفحه روابط ───────────────────────────────────────────────────

    public static function page_relationships(): void {
        global $wpdb;

        if ( isset($_POST['stp_add_relation']) && check_admin_referer('stp_relation') ) {
            $parent_id  = intval($_POST['parent_id']);
            $student_id = intval($_POST['student_id']);
            if ( $parent_id && $student_id ) {
                $wpdb->replace( $wpdb->prefix.'stp_relationships', [
                    'parent_id'  => $parent_id,
                    'student_id' => $student_id,
                    'status'     => 'active',
                    'created_at' => current_time('mysql'),
                ]);
            }
        }

        $relations = $wpdb->get_results(
            "SELECT r.*, up.display_name AS parent_name, us.display_name AS student_name
             FROM {$wpdb->prefix}stp_relationships r
             JOIN {$wpdb->prefix}users up ON up.ID=r.parent_id
             JOIN {$wpdb->prefix}users us ON us.ID=r.student_id
             WHERE r.status='active' ORDER BY up.display_name ASC"
        ) ?: [];

        $parents  = get_users(['role'=>'stp_parent']);
        $students = get_users(['role'=>'stp_student']);
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>👥 روابط والد — دانش‌آموز</h1>

            <form method="post" style="background:#fff;border:1px solid #e0e0e0;
                border-radius:8px;padding:16px 20px;max-width:500px;margin:16px 0">
                <?php wp_nonce_field('stp_relation'); ?>
                <input type="hidden" name="stp_add_relation" value="1">
                <table class="form-table">
                    <tr>
                        <th>والد</th>
                        <td>
                            <select name="parent_id" class="regular-text" required>
                                <option value="">— انتخاب کنید —</option>
                                <?php foreach($parents as $p): ?>
                                    <option value="<?php echo $p->ID; ?>"><?php echo esc_html($p->display_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>دانش‌آموز</th>
                        <td>
                            <select name="student_id" class="regular-text" required>
                                <option value="">— انتخاب کنید —</option>
                                <?php foreach($students as $s): ?>
                                    <option value="<?php echo $s->ID; ?>"><?php echo esc_html($s->display_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                </table>
                <?php submit_button('افزودن رابطه', 'secondary', 'submit', false); ?>
            </form>

            <?php if(!empty($relations)): ?>
            <table class="wp-list-table widefat" style="max-width:600px">
                <thead><tr><th>والد</th><th>دانش‌آموز</th></tr></thead>
                <tbody>
                <?php foreach($relations as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r->parent_name); ?></td>
                        <td><?php echo esc_html($r->student_name); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── صفحه تنظیمات ─────────────────────────────────────────────────

    public static function page_settings(): void {

        // اجرای دستی پاک‌سازی رسانه (با بررسی nonce و دسترسی)
        $gc_notice = '';
        if ( isset( $_POST['stp_run_media_gc'] )
            && current_user_can( 'manage_stp_users' )
            && check_admin_referer( 'stp_media_gc_now', 'stp_media_gc_nonce' ) ) {

            if ( class_exists( 'STP_Media_GC' ) ) {
                $r = STP_Media_GC::run_gc();
                $gc_notice = sprintf(
                    'پاک‌سازی انجام شد: %d فایل بررسی، %d فایل یتیم حذف، %s آزاد شد.',
                    $r['scanned'], $r['deleted'], size_format( $r['freed'] )
                );
            }
        }
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:700px">
            <h1>⚙️ تنظیمات شجره طیبه</h1>

            <?php if ( $gc_notice ): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html( $gc_notice ); ?></p></div>
            <?php endif; ?>

            <!-- وضعیت سیستم -->
            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:16px 20px;margin-bottom:24px">
                <h3 style="margin:0 0 12px">📊 وضعیت سیستم</h3>
                <table style="width:100%;border-collapse:collapse">
                    <?php
                    $status_items = [
                        ['نسخه افزونه',  STP_VERSION],
                        ['نسخه دیتابیس', get_option('stp_db_version','—')],
                        ['LearnDash',    function_exists('sfwd_lms_init') ? '✅ فعال' : '⭕ نصب نشده'],
                        ['GamiPress',    class_exists('GamiPress') ? '✅ فعال' : '⭕ نصب نشده'],
                        ['WSMS / SMS',   (function_exists('wp_sms_send')||has_action('wp_sms_send')) ? '✅ فعال' : '⭕ نصب نشده'],
                        ['PHP',          PHP_VERSION],
                        ['WordPress',    get_bloginfo('version')],
                    ];
                    foreach($status_items as [$label,$val]):
                    ?>
                        <tr style="border-bottom:1px solid #f5f5f5">
                            <td style="padding:7px 0;color:#666;font-size:13px"><?php echo $label; ?></td>
                            <td style="padding:7px 0;font-weight:500;font-size:13px"><?php echo is_callable($val)?$val():esc_html($val); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('stp_settings_group'); ?>
                <table class="form-table">
                    <tr>
                        <th>دامنه Jitsi</th>
                        <td>
                            <input type="text" name="stp_jitsi_domain"
                                   value="<?php echo esc_attr(get_option('stp_jitsi_domain','meet.jit.si')); ?>"
                                   class="regular-text">
                            <p class="description">پیش‌فرض: meet.jit.si — اگر سرور اختصاصی دارید آدرس آن را وارد کنید</p>
                        </td>
                    </tr>
                    <tr>
                        <th>قفل زمانی درس‌ها</th>
                        <td>
                            <label>
                                <input type="checkbox" name="stp_pace_lock" value="1"
                                    <?php checked(get_option('stp_pace_lock','1'), '1'); ?>>
                                فعال — یک درس در روز (کیفیت بر کمیت)
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th>پیامک</th>
                        <td>
                            <label>
                                <input type="checkbox" name="stp_sms_enabled" value="1"
                                    <?php checked(get_option('stp_sms_enabled','0'), '1'); ?>>
                                فعال (نیاز به نصب افزونه WSMS دارد)
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th>صفحه داشبورد دانش‌آموز</th>
                        <td>
                            <?php
                            $pid = get_option('stp_student_page_id');
                            wp_dropdown_pages(['name'=>'stp_student_page_id','selected'=>$pid,'show_option_none'=>'— انتخاب کنید —']);
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>صفحه داشبورد والدین</th>
                        <td>
                            <?php
                            $pid = get_option('stp_parent_page_id');
                            wp_dropdown_pages(['name'=>'stp_parent_page_id','selected'=>$pid,'show_option_none'=>'— انتخاب کنید —']);
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>صفحه ورود به جلسه</th>
                        <td>
                            <?php
                            $pid = get_option('stp_join_page_id');
                            wp_dropdown_pages(['name'=>'stp_join_page_id','selected'=>$pid,'show_option_none'=>'— انتخاب کنید —']);
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>دوره‌ی امان پاک‌سازی رسانه</th>
                        <td>
                            <input type="number" name="stp_media_gc_days" min="1" max="365"
                                   value="<?php echo esc_attr(get_option('stp_media_gc_days','30')); ?>"
                                   class="small-text"> روز
                            <p class="description">فایل‌های رسانه‌ای یتیم قدیمی‌تر از این مدت، هفتگی پاک‌سازی می‌شوند (پیش‌فرض ۳۰ روز).</p>
                        </td>
                    </tr>
                    <tr>
                        <th>هفته‌ی گذار نشان به تأمل</th>
                        <td>
                            <input type="number" name="stp_badge_shift_week" min="1" max="52"
                                   value="<?php echo esc_attr(get_option('stp_badge_shift_week','8')); ?>"
                                   class="small-text"> هفته
                            <p class="description">از این هفته‌ی سفرِ دانش‌آموز به بعد، نشان‌ها کم‌رنگ‌تر و گفتگوی تأملی جایگزین می‌شود (منحنی کاهش نشان — پیش‌فرض ۸).</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('ذخیره تنظیمات'); ?>
            </form>

            <!-- نگه‌داری دیسک -->
            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:16px 20px;margin-top:24px">
                <h3 style="margin:0 0 12px">🧹 نگه‌داری دیسک (پاک‌سازی رسانه‌های یتیم)</h3>
                <?php
                $last = class_exists('STP_Media_GC') ? STP_Media_GC::last_report() : [];
                $next = wp_next_scheduled('stp_media_gc');
                ?>
                <p style="font-size:13px;color:#666;margin:0 0 10px">
                    <?php if ( $last ): ?>
                        آخرین اجرا: <strong><?php echo esc_html($last['time']); ?></strong> —
                        <?php echo intval($last['deleted']); ?> فایل حذف،
                        <?php echo size_format(intval($last['freed'])); ?> آزاد شد.
                    <?php else: ?>
                        هنوز اجرا نشده است.
                    <?php endif; ?>
                    <br>
                    اجرای خودکار بعدی: <strong><?php echo $next ? esc_html( wp_date('Y-m-d H:i', $next) ) : 'زمان‌بندی نشده'; ?></strong>
                </p>
                <form method="post">
                    <?php wp_nonce_field('stp_media_gc_now','stp_media_gc_nonce'); ?>
                    <button type="submit" name="stp_run_media_gc" value="1" class="button">
                        🧹 اجرای دستی پاک‌سازی هم‌اکنون
                    </button>
                </form>
            </div>
        </div>
        <?php
    }

    public static function register_settings(): void {
        $opts = ['stp_jitsi_domain','stp_pace_lock','stp_sms_enabled',
                 'stp_student_page_id','stp_parent_page_id','stp_join_page_id',
                 'stp_media_gc_days','stp_badge_shift_week'];
        foreach($opts as $o) {
            register_setting('stp_settings_group', $o, ['sanitize_callback'=>'sanitize_text_field']);
        }
    }

    // ── notification bell در admin bar ──────────────────────────────

    public static function add_admin_bar_bell( WP_Admin_Bar $bar ): void {
        if ( ! is_user_logged_in() ) return;
        $notifs   = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        $unread   = count(array_filter($notifs, fn($n) => !$n['read']));

        $bar->add_node([
            'id'    => 'stp-bell',
            'title' => '🔔' . ($unread > 0 ? " <span class='stp-bell-count'>{$unread}</span>" : ''),
            'href'  => admin_url('admin.php?page=stp-dashboard'),
            'meta'  => ['class' => 'stp-bell-node'],
        ]);
    }

    public static function ajax_mark_read(): void {
        check_ajax_referer('stp_mark_read','nonce');
        $notifs = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        foreach($notifs as &$n) $n['read'] = true;
        update_user_meta(get_current_user_id(),'stp_notifications',$notifs);
        wp_send_json_success();
    }

    // ── global admin CSS ─────────────────────────────────────────────

    public static function enqueue_global(): void {
        // فقط در صفحات شجره طیبه، استایل اختصاصی را بارگذاری کن
        $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
        if ( strpos($page, 'stp-') === 0 ) {
            wp_enqueue_style(
                'stp-admin',
                STP_URL . 'admin/css/stp-admin.css',
                [],
                STP_VERSION
            );
        }
    }
}

add_action('init', ['STP_Admin_Core','init']);
