<?php
/**
 * STP_Room_Admin — مدیریت اتاق‌ها و جلسات در پیشخوان
 */
defined( 'ABSPATH' ) || exit;

class STP_Room_Admin {

    public static function init(): void {
        add_action( 'admin_menu',                   [ __CLASS__, 'add_menus' ] );
        add_action( 'admin_post_stp_save_room',     [ __CLASS__, 'handle_save_room' ] );
        add_action( 'admin_post_stp_save_session',  [ __CLASS__, 'handle_save_session' ] );
        add_action( 'admin_post_stp_add_member',    [ __CLASS__, 'handle_add_member' ] );
        add_action( 'wp_ajax_stp_start_session',    [ __CLASS__, 'ajax_start_session' ] );
        add_action( 'wp_ajax_stp_end_session',      [ __CLASS__, 'ajax_end_session' ] );
        add_action( 'wp_ajax_stp_pin_question',     [ __CLASS__, 'ajax_pin_question' ] );
        add_action( 'wp_ajax_stp_get_live_qa',      [ __CLASS__, 'ajax_get_live_qa' ] );
        add_action( 'admin_enqueue_scripts',        [ __CLASS__, 'enqueue' ] );
    }

    public static function add_menus(): void {
        add_submenu_page(
            'stp-dashboard', 'کلاس مجازی', '🎤 کلاس مجازی',
            'stp_view_all_attempts', 'stp-rooms', [ __CLASS__, 'page_router' ]
        );
    }

    public static function enqueue( string $hook ): void {
        if ( strpos($hook,'stp-rooms') === false ) return;
        wp_enqueue_script( 'stp-room-admin', STP_URL.'admin/js/stp-room-admin.js',
            ['jquery'], STP_VERSION, true );
        wp_localize_script( 'stp-room-admin', 'stpRoom', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('stp_room_nonce'),
        ]);
    }

    public static function gender_label( $g ) {
        if ( $g === 'male' )   return '👦 پسرانه';
        if ( $g === 'female' ) return '👧 دخترانه';
        return '👥 مختلط';
    }

    public static function page_router(): void {
        $action = sanitize_key( $_GET['stp_action'] ?? 'list' );
        switch ( $action ) {
            case 'new_room':    self::page_new_room();       break;
            case 'members':     self::page_members();        break;
            case 'new_session': self::page_new_session();    break;
            case 'session':     self::page_session_detail(); break;
            default:            self::page_list();
        }
    }

    // ── لیست اتاق‌ها ────────────────────────────────────────────────

    private static function page_list(): void {
        $coach_id = get_current_user_id();
        $rooms    = STP_Room_DB::get_rooms_by_coach( $coach_id );
        $upcoming = STP_Room_DB::get_upcoming_sessions( $coach_id );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>🎤 کلاس‌های مجازی</h1>
            <a href="<?php echo admin_url('admin.php?page=stp-rooms&stp_action=new_room'); ?>"
               class="page-title-action">+ اتاق جدید</a>
            <hr class="wp-header-end">

            <?php if ( ! empty($upcoming) ) : ?>
            <div style="background:#e8f5e9;border-radius:8px;padding:14px 16px;margin:16px 0">
                <h3 style="margin:0 0 10px;color:#1b5e20">📅 جلسات آینده</h3>
                <?php foreach ( $upcoming as $ses ) : ?>
                    <div style="display:flex;gap:12px;align-items:center;padding:8px 0;
                                border-bottom:1px solid #c8e6c9">
                        <strong><?php echo esc_html($ses->title); ?></strong>
                        <span style="color:#666;font-size:12px">
                            <?php echo esc_html($ses->room_name); ?> —
                            <?php echo date_i18n('j F H:i', strtotime($ses->scheduled_at)); ?>
                        </span>
                        <?php if ( $ses->status === 'live' ) : ?>
                            <span style="background:#e53935;color:#fff;padding:2px 8px;
                                         border-radius:10px;font-size:11px">🔴 زنده</span>
                        <?php endif; ?>
                        <a href="<?php echo admin_url("admin.php?page=stp-rooms&stp_action=session&id={$ses->id}"); ?>"
                           class="button button-small">ورود</a>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ( empty($rooms) ) : ?>
                <div class="notice notice-info" style="margin-top:16px">
                    <p>هنوز هیچ اتاقی ندارید. اتاق اول را بسازید!</p></div>
            <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:16px">
                <thead><tr>
                    <th>نام اتاق</th>
                    <th>دوره</th>
                    <th>گروه سنی</th>
                    <th>جنسیت</th>
                    <th>اعضا</th>
                    <th>عملیات</th>
                </tr></thead>
                <tbody>
                <?php foreach ( $rooms as $room ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html($room->name); ?></strong></td>
                        <td><?php echo esc_html($room->course_title ?? '—'); ?></td>
                        <td><?php echo esc_html($room->age_group); ?> سال</td>
                        <td><?php echo self::gender_label($room->gender); ?></td>
                        <td><?php echo (int)$room->member_count; ?> / <?php echo $room->max_students; ?></td>
                        <td>
                            <a href="<?php echo admin_url("admin.php?page=stp-rooms&stp_action=members&room_id={$room->id}"); ?>">اعضا</a>
                            &nbsp;|&nbsp;
                            <a href="<?php echo admin_url("admin.php?page=stp-rooms&stp_action=new_session&room_id={$room->id}"); ?>">+ جلسه</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── ساخت اتاق جدید ──────────────────────────────────────────────

    private static function page_new_room(): void {
        $courses = STP_DB_V2::get_courses(['status'=>'active']);
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:600px">
            <h1>اتاق جدید</h1>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('stp_save_room'); ?>
                <input type="hidden" name="action" value="stp_save_room">
                <table class="form-table">
                    <tr>
                        <th>نام اتاق *</th>
                        <td><input type="text" name="name" class="regular-text" required></td>
                    </tr>
                    <tr>
                        <th>دوره</th>
                        <td>
                            <select name="course_id" class="regular-text">
                                <option value="0">— انتخاب کنید —</option>
                                <?php foreach ( ($courses['items']??[]) as $c ) : ?>
                                    <option value="<?php echo $c->id; ?>">
                                        <?php echo esc_html($c->title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>گروه سنی</th>
                        <td>
                            <select name="age_group" id="stp-age-group" class="regular-text">
                                <?php foreach ( ['7-9','10-12','13-15','16-18'] as $ag ) : ?>
                                    <option value="<?php echo $ag; ?>"><?php echo $ag; ?> سال</option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr id="stp-gender-row">
                        <th>جنسیت کلاس</th>
                        <td>
                            <select name="gender" class="regular-text" id="stp-gender">
                                <option value="mixed">مختلط (فقط زیر ۱۳ سال)</option>
                                <option value="male">پسرانه</option>
                                <option value="female">دخترانه</option>
                            </select>
                            <p class="description" id="stp-gender-note" style="display:none;color:#c62828">
                                ⚠️ برای این گروه سنی، کلاس باید تک‌جنس باشد.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th>حداکثر دانش‌آموز</th>
                        <td><input type="number" name="max_students" value="15" min="2" max="30"></td>
                    </tr>
                </table>
                <?php submit_button('ساخت اتاق'); ?>
            </form>
        </div>
        <script>
        document.getElementById('stp-age-group').addEventListener('change', function(){
            const restricted = ['13-15','16-18'].includes(this.value);
            const genderSel  = document.getElementById('stp-gender');
            const note       = document.getElementById('stp-gender-note');
            note.style.display = restricted ? 'block' : 'none';
            if (restricted) {
                genderSel.value = genderSel.value === 'mixed' ? 'male' : genderSel.value;
                Array.from(genderSel.options).forEach(o => {
                    o.disabled = o.value === 'mixed';
                });
            } else {
                Array.from(genderSel.options).forEach(o => { o.disabled = false; });
            }
        });
        </script>
        <?php
    }

    // ── مدیریت اعضا ─────────────────────────────────────────────────

    private static function page_members(): void {
        $room_id = intval( $_GET['room_id'] ?? 0 );
        $room    = STP_Room_DB::get_room( $room_id );
        if ( ! $room ) { echo '<div class="wrap stp-admin"><p>اتاق پیدا نشد.</p></div>'; return; }

        $members = STP_Room_DB::get_room_members( $room_id );

        // لیست دانش‌آموزانی که هنوز عضو نیستند
        global $wpdb;
        $existing_ids = array_column($members, 'student_id') ?: [0];
        $ph = implode(',', array_fill(0, count($existing_ids), '%d'));
        $students_pool = $wpdb->get_results( $wpdb->prepare(
            "SELECT u.ID, u.display_name,
                    um_a.meta_value AS age,
                    um_g.meta_value AS gender
             FROM {$wpdb->prefix}users u
             JOIN {$wpdb->prefix}usermeta um_cap ON um_cap.user_id=u.ID
                  AND um_cap.meta_key='{$wpdb->prefix}capabilities'
                  AND um_cap.meta_value LIKE '%stp_student%'
             LEFT JOIN {$wpdb->prefix}usermeta um_a ON um_a.user_id=u.ID AND um_a.meta_key='stp_age'
             LEFT JOIN {$wpdb->prefix}usermeta um_g ON um_g.user_id=u.ID AND um_g.meta_key='stp_gender'
             WHERE u.ID NOT IN ($ph)
             ORDER BY u.display_name ASC LIMIT 100",
            ...$existing_ids
        ) ) ?: [];
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>اعضای اتاق: <?php echo esc_html($room->name); ?></h1>
            <p>گروه سنی: <strong><?php echo $room->age_group; ?></strong> —
               جنسیت: <strong><?php echo self::gender_label($room->gender); ?></strong></p>

            <!-- اعضای فعلی -->
            <h3>اعضای فعلی (<?php echo count($members); ?>)</h3>
            <?php if (empty($members)) : ?>
                <p style="color:#999">هنوز کسی عضو نشده.</p>
            <?php else : ?>
            <table class="wp-list-table widefat" style="max-width:500px">
                <tbody>
                <?php foreach ($members as $m) : ?>
                    <tr>
                        <td><?php echo esc_html($m->display_name); ?></td>
                        <td style="color:#999;font-size:12px">
                            سن: <?php echo intval($m->age); ?> —
                            <?php echo $m->gender === 'male' ? '👦' : ($m->gender === 'female' ? '👧' : '—'); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <!-- افزودن عضو -->
            <h3 style="margin-top:24px">افزودن دانش‌آموز</h3>
            <?php if ( ! empty( $students_pool ) ) : ?>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="max-width:400px">
                <?php wp_nonce_field('stp_add_member'); ?>
                <input type="hidden" name="action"  value="stp_add_member">
                <input type="hidden" name="room_id" value="<?php echo $room_id; ?>">
                <select name="student_id" class="regular-text" required>
                    <option value="">— انتخاب کنید —</option>
                    <?php foreach ($students_pool as $s) : ?>
                        <option value="<?php echo $s->ID; ?>">
                            <?php echo esc_html($s->display_name); ?>
                            (<?php echo intval($s->age); ?> سال,
                             <?php echo $s->gender === 'male' ? 'پسر' : ($s->gender === 'female' ? 'دختر' : '?'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php submit_button('افزودن به اتاق', 'secondary', 'submit', false); ?>
            </form>
            <?php else : ?>
                <p style="color:#999">همه دانش‌آموزان قبلاً عضو شده‌اند.</p>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── ساخت جلسه ───────────────────────────────────────────────────

    private static function page_new_session(): void {
        $room_id = intval( $_GET['room_id'] ?? 0 );
        $room    = STP_Room_DB::get_room( $room_id );
        if ( ! $room ) { echo '<div class="wrap stp-admin"><p>اتاق پیدا نشد.</p></div>'; return; }

        $lessons = STP_DB_V2::get_lessons_by_course( $room->course_id );
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:600px">
            <h1>جلسه جدید — <?php echo esc_html($room->name); ?></h1>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('stp_save_session'); ?>
                <input type="hidden" name="action"  value="stp_save_session">
                <input type="hidden" name="room_id" value="<?php echo $room_id; ?>">
                <table class="form-table">
                    <tr>
                        <th>عنوان جلسه *</th>
                        <td><input type="text" name="title" class="large-text" required
                                   placeholder="مثال: نشست درس ۵ — راستگویی در عمل"></td>
                    </tr>
                    <tr>
                        <th>درس مرتبط</th>
                        <td>
                            <select name="lesson_id" class="regular-text">
                                <option value="0">— انتخاب کنید —</option>
                                <?php foreach ($lessons as $l) : ?>
                                    <option value="<?php echo $l->id; ?>">
                                        درس <?php echo $l->lesson_number; ?>:
                                        <?php echo esc_html($l->title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>زمان جلسه *</th>
                        <td>
                            <input type="datetime-local" name="scheduled_at"
                                   value="<?php echo date('Y-m-d\TH:i', strtotime('+1 hour')); ?>"
                                   required>
                        </td>
                    </tr>
                </table>
                <p style="background:#fff3e0;border-right:4px solid #ff9800;padding:10px 14px;
                           border-radius:4px;font-size:13px;color:#e65100">
                    ⚠️ بعد از ساخت جلسه، لینک‌های ورود به‌صورت خودکار به همه اعضا ارسال می‌شود.
                </p>
                <?php submit_button('ساخت جلسه و ارسال اعلان'); ?>
            </form>
        </div>
        <?php
    }

    // ── صفحه جلسه — کنترل زنده برای مربی ───────────────────────────

    private static function page_session_detail(): void {
        $session_id = intval( $_GET['id'] ?? 0 );
        $session    = STP_Room_DB::get_session( $session_id );
        if ( ! $session ) { echo '<div class="wrap stp-admin"><p>جلسه پیدا نشد.</p></div>'; return; }
        if ( ! STP_Room_DB::can_manage_session( $session_id, get_current_user_id() ) ) {
            wp_die('دسترسی به این جلسه مجاز نیست.');
        }

        $attendance = STP_Room_DB::get_attendance( $session_id );
        $questions  = STP_Room_DB::get_session_questions( $session_id );
        $jitsi_url  = get_option('stp_jitsi_domain','meet.jit.si');
        $is_live    = $session->status === 'live';
        $is_ended   = $session->status === 'ended';
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:960px">
            <h1>
                <?php echo esc_html($session->title); ?>
                <?php if ($is_live) : ?>
                    <span style="background:#e53935;color:#fff;padding:3px 10px;
                                 border-radius:10px;font-size:13px;margin-right:8px">🔴 زنده</span>
                <?php elseif ($is_ended) : ?>
                    <span style="background:#9e9e9e;color:#fff;padding:3px 10px;
                                 border-radius:10px;font-size:13px;margin-right:8px">پایان یافته</span>
                <?php endif; ?>
            </h1>

            <!-- دکمه‌های کنترل -->
            <?php if ( ! $is_ended ) : ?>
            <div style="display:flex;gap:10px;margin:16px 0;flex-wrap:wrap">
                <?php if ( ! $is_live ) : ?>
                    <button id="stp-start-btn" class="button button-primary"
                            data-id="<?php echo $session_id; ?>">
                        ▶ شروع جلسه
                    </button>
                <?php else : ?>
                    <a href="https://<?php echo esc_attr($jitsi_url); ?>/<?php echo esc_attr($session->jitsi_room); ?>"
                       target="_blank" class="button button-primary">
                        🎤 ورود به تماس ویدیویی
                    </a>
                    <button id="stp-end-btn" class="button"
                            data-id="<?php echo $session_id; ?>">
                        ⏹ پایان جلسه
                    </button>
                <?php endif; ?>

                <a href="<?php echo home_url('/stp-join/?token='.$session->token); ?>"
                   class="button button-secondary" target="_blank">
                    🔗 لینک ورود دانش‌آموزان
                </a>
            </div>
            <?php endif; ?>

            <!-- ضبط جلسه -->
            <?php if ($is_ended && $session->recording_url) : ?>
            <div style="background:#e8f5e9;border-radius:8px;padding:12px 16px;margin-bottom:16px">
                <strong>🎬 ضبط جلسه:</strong>
                <a href="<?php echo esc_url($session->recording_url); ?>" target="_blank">
                    دانلود / مشاهده
                </a>
            </div>
            <?php endif; ?>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">

                <!-- حضور و غیاب -->
                <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:14px">
                    <h3 style="margin:0 0 10px">حضور و غیاب</h3>
                    <?php if (empty($attendance)) : ?>
                        <p style="color:#999">کسی هنوز وارد نشده.</p>
                    <?php else : foreach ($attendance as $att) : ?>
                        <div style="display:flex;align-items:center;gap:8px;padding:5px 0;
                                    border-bottom:1px solid #f5f5f5">
                            <span style="<?php echo $att->status==='present'?'color:#27500A':'color:#ccc'; ?>">
                                <?php echo $att->status==='present'?'●':'○'; ?>
                            </span>
                            <span style="flex:1;font-size:13px"><?php echo esc_html($att->display_name); ?></span>
                            <?php if ($att->duration_min > 0) : ?>
                                <span style="font-size:11px;color:#999"><?php echo $att->duration_min; ?> دقیقه</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; endif; ?>
                </div>

                <!-- سوال‌های زنده -->
                <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:14px">
                    <h3 style="margin:0 0 10px">سوال‌های دانش‌آموزان</h3>
                    <div id="stp-qa-list">
                    <?php if (empty($questions)) : ?>
                        <p style="color:#999;font-size:13px">هنوز سوالی مطرح نشده.</p>
                    <?php else : foreach ($questions as $q) : ?>
                        <div id="qa-<?php echo $q->id; ?>" style="
                            padding:8px 10px;border-radius:6px;margin-bottom:6px;
                            background:<?php echo $q->is_pinned?'#fffde7':'#f9f9f9'; ?>;
                            border:1px solid <?php echo $q->is_pinned?'#f9a825':'#e0e0e0'; ?>">
                            <div style="font-size:12px;color:#888;margin-bottom:3px">
                                <?php echo esc_html($q->student_name); ?>
                                <?php if ($q->is_pinned) : ?>
                                    <span style="color:#f9a825">📌 پین شده</span>
                                <?php endif; ?>
                            </div>
                            <p style="margin:0 0 6px;font-size:13px"><?php echo esc_html($q->question); ?></p>
                            <div style="display:flex;gap:6px;align-items:center">
                                <span style="font-size:12px;color:#999">❤️ <?php echo $q->reactions; ?></span>
                                <?php if (!$q->is_pinned) : ?>
                                    <button class="button button-small stp-pin-btn"
                                            data-id="<?php echo $q->id; ?>">📌 پین</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                    </div>
                    <?php if ($is_live) : ?>
                        <p style="font-size:11px;color:#999;margin-top:8px" id="stp-qa-refresh">
                            هر ۱۰ ثانیه به‌روز می‌شود...
                        </p>
                    <?php endif; ?>
                </div>

            </div>
        </div>
        <?php
    }

    // ── ذخیره فرم‌ها ────────────────────────────────────────────────

    public static function handle_save_room(): void {
        check_admin_referer('stp_save_room');
        if ( ! current_user_can('stp_view_all_attempts') ) wp_die('دسترسی ندارید');

        $result = STP_Room_DB::create_room( [
            'name'         => sanitize_text_field( $_POST['name'] ),
            'course_id'    => intval( $_POST['course_id'] ),
            'age_group'    => sanitize_text_field( $_POST['age_group'] ),
            'gender'       => sanitize_text_field( $_POST['gender'] ),
            'max_students' => intval( $_POST['max_students'] ),
        ] );

        if ( is_wp_error($result) ) {
            wp_die( $result->get_error_message() );
        }
        wp_redirect( admin_url("admin.php?page=stp-rooms&stp_action=members&room_id={$result}&created=1") );
        exit;
    }

    public static function handle_save_session(): void {
        check_admin_referer('stp_save_session');
        if ( ! current_user_can('stp_view_all_attempts') ) wp_die('دسترسی ندارید');

        $dt  = sanitize_text_field( $_POST['scheduled_at'] ?? '' );
        $dt_mysql = $dt ? date('Y-m-d H:i:s', strtotime($dt)) : current_time('mysql');

        $id = STP_Room_DB::create_session( [
            'room_id'      => intval( $_POST['room_id'] ),
            'lesson_id'    => intval( $_POST['lesson_id'] ?? 0 ),
            'title'        => sanitize_text_field( $_POST['title'] ),
            'scheduled_at' => $dt_mysql,
        ] );

        wp_redirect( admin_url("admin.php?page=stp-rooms&stp_action=session&id={$id}&created=1") );
        exit;
    }

    public static function handle_add_member(): void {
        check_admin_referer('stp_add_member');
        if ( ! current_user_can('stp_manage_room') && ! current_user_can('manage_stp_users') ) wp_die('دسترسی ندارید');
        $room_id    = intval( $_POST['room_id'] );
        $student_id = intval( $_POST['student_id'] );
        $result     = STP_Room_DB::add_member( $room_id, $student_id );
        if ( is_wp_error($result) ) wp_die( $result->get_error_message() );
        wp_redirect( admin_url("admin.php?page=stp-rooms&stp_action=members&room_id={$room_id}&added=1") );
        exit;
    }

    // ── AJAX ─────────────────────────────────────────────────────────

    public static function ajax_start_session(): void {
        check_ajax_referer('stp_room_nonce','nonce');
        if ( ! current_user_can('stp_manage_room') ) wp_send_json_error('دسترسی ندارید');
        $id = intval($_POST['id']);
        if ( ! STP_Room_DB::can_manage_session( $id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        if ( ! STP_Room_DB::start_session($id) ) wp_send_json_error('وضعیت جلسه برای شروع مناسب نیست');
        wp_send_json_success();
    }

    public static function ajax_end_session(): void {
        check_ajax_referer('stp_room_nonce','nonce');
        if ( ! current_user_can('stp_manage_room') ) wp_send_json_error('دسترسی ندارید');
        $id  = intval($_POST['id']);
        $url = esc_url_raw($_POST['recording_url'] ?? '');
        if ( ! STP_Room_DB::can_manage_session( $id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        if ( ! STP_Room_DB::end_session($id, $url) ) wp_send_json_error('وضعیت جلسه برای پایان مناسب نیست');
        wp_send_json_success();
    }

    public static function ajax_pin_question(): void {
        check_ajax_referer('stp_room_nonce','nonce');
        if ( ! current_user_can('stp_manage_room') ) wp_send_json_error('دسترسی ندارید', 403);
        $qa_id = intval($_POST['id']);
        $question = STP_Room_DB::get_question( $qa_id );
        if ( ! $question || ! STP_Room_DB::can_manage_session( (int) $question->session_id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این سوال مجاز نیست', 403);
        }
        $ok = STP_Room_DB::pin_question( $qa_id );
        wp_send_json_success(['ok'=>$ok]);
    }

    public static function ajax_get_live_qa(): void {
        check_ajax_referer('stp_room_nonce','nonce');
        if ( ! current_user_can('stp_manage_room') ) wp_send_json_error('دسترسی ندارید', 403);
        $session_id = intval($_POST['session_id']);
        $session = STP_Room_DB::get_session( $session_id );
        if ( ! $session || ! STP_Room_DB::can_manage_session( $session_id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        $questions  = STP_Room_DB::get_session_questions($session_id);
        wp_send_json_success($questions);
    }
}

add_action('init', ['STP_Room_Admin','init']);
