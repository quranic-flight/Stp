<?php
/**
 * STP_Room_DB — لایه داده کلاس مجازی
 *
 * جداول:
 *   stp_rooms        — اتاق‌های کلاس
 *   stp_room_members — عضویت دانش‌آموز در اتاق
 *   stp_sessions     — جلسات زنده
 *   stp_attendance   — حضور و غیاب
 *   stp_live_qa      — سوال‌های زنده جلسه
 */
defined( 'ABSPATH' ) || exit;

class STP_Room_DB {

    // ── ۱. ساخت جداول ──────────────────────────────────────────────

    public static function create_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_rooms (
            id           bigint(20)   NOT NULL AUTO_INCREMENT,
            course_id    bigint(20)   NOT NULL,
            coach_id     bigint(20)   NOT NULL DEFAULT 0,
            name         varchar(255) NOT NULL,
            age_group    varchar(20)  NOT NULL DEFAULT '7-9',
            gender       varchar(10)  NOT NULL DEFAULT 'mixed',
            max_students tinyint(3)   NOT NULL DEFAULT 15,
            jitsi_room   varchar(100) NOT NULL DEFAULT '',
            status       varchar(20)  NOT NULL DEFAULT 'active',
            created_at   datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_course (course_id),
            KEY idx_coach  (coach_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_room_members (
            id         bigint(20) NOT NULL AUTO_INCREMENT,
            room_id    bigint(20) NOT NULL,
            student_id bigint(20) NOT NULL,
            joined_at  datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY room_student (room_id, student_id),
            KEY idx_room    (room_id),
            KEY idx_student (student_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_sessions (
            id            bigint(20)   NOT NULL AUTO_INCREMENT,
            room_id       bigint(20)   NOT NULL,
            course_id     bigint(20)   NOT NULL DEFAULT 0,
            lesson_id     bigint(20)   NOT NULL DEFAULT 0,
            coach_id      bigint(20)   NOT NULL,
            title         varchar(255) NOT NULL,
            jitsi_room    varchar(100) NOT NULL,
            token         varchar(64)  NOT NULL,
            scheduled_at  datetime     DEFAULT NULL,
            started_at    datetime     DEFAULT NULL,
            ended_at      datetime     DEFAULT NULL,
            recording_url varchar(500) DEFAULT NULL,
            status        varchar(20)  NOT NULL DEFAULT 'scheduled',
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            KEY idx_room   (room_id),
            KEY idx_coach  (coach_id),
            KEY idx_lesson (lesson_id),
            KEY idx_status (status)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_attendance (
            id           bigint(20)  NOT NULL AUTO_INCREMENT,
            session_id   bigint(20)  NOT NULL,
            student_id   bigint(20)  NOT NULL,
            joined_at    datetime    DEFAULT NULL,
            left_at      datetime    DEFAULT NULL,
            duration_min smallint    NOT NULL DEFAULT 0,
            status       varchar(20) NOT NULL DEFAULT 'absent',
            PRIMARY KEY  (id),
            UNIQUE KEY session_student (session_id, student_id),
            KEY idx_session (session_id),
            KEY idx_student (student_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_live_qa (
            id          bigint(20) NOT NULL AUTO_INCREMENT,
            session_id  bigint(20) NOT NULL,
            student_id  bigint(20) NOT NULL,
            question    longtext   NOT NULL,
            is_pinned   tinyint(1) NOT NULL DEFAULT 0,
            pinned_at   datetime   DEFAULT NULL,
            reactions   int(11)    NOT NULL DEFAULT 0,
            created_at  datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_session (session_id),
            KEY idx_student (student_id),
            KEY idx_pinned  (is_pinned)
        ) $charset;" );
    }

    // ── ۲. اتاق‌ها ─────────────────────────────────────────────────

    public static function create_room( array $data ) {
        global $wpdb;

        $age_group = sanitize_text_field( $data['age_group'] ?? '7-9' );
        $gender    = sanitize_text_field( $data['gender']    ?? 'mixed' );

        // قانون: ۱۳+ حتماً تک‌جنس
        if ( in_array( $age_group, ['13-15','16-18'], true ) && $gender === 'mixed' ) {
            return new WP_Error( 'gender_rule',
                'برای گروه سنی ۱۳ سال به بالا، کلاس باید تک‌جنس باشد.' );
        }

        // قانون: برای سنین بالای ۱۲ سال، مربی باید هم‌جنس دانش‌آموزان باشد
        if ( in_array( $age_group, ['13-15','16-18'], true ) ) {
            $coach_id     = intval( $data['coach_id'] ?? get_current_user_id() );
            $coach_gender = get_user_meta( $coach_id, 'stp_gender', true ) ?: 'unknown';

            if ( $coach_gender === 'unknown' ) {
                return new WP_Error( 'coach_gender_unset',
                    'برای کلاس‌های ۱۳ سال به بالا، ابتدا جنسیت مربی باید در پروفایل ثبت شود.' );
            }
            if ( $coach_gender !== $gender ) {
                return new WP_Error( 'coach_gender_mismatch',
                    'برای گروه سنی ۱۳ سال به بالا، مربی باید هم‌جنس دانش‌آموزان باشد.' );
            }
        }

        $jitsi_room = 'stp-' . sanitize_title( $data['name'] ?? 'room' )
                    . '-' . wp_generate_password( 8, false );

        $ok = $wpdb->insert( $wpdb->prefix . 'stp_rooms', [
            'course_id'    => intval( $data['course_id'] ),
            'coach_id'     => intval( $data['coach_id']     ?? get_current_user_id() ),
            'name'         => sanitize_text_field( $data['name'] ),
            'age_group'    => $age_group,
            'gender'       => $gender,
            'max_students' => intval( $data['max_students'] ?? 15 ),
            'jitsi_room'   => $jitsi_room,
            'status'       => 'active',
            'created_at'   => current_time('mysql'),
        ] );

        return $ok ? $wpdb->insert_id : new WP_Error('db', 'خطا در ذخیره');
    }

    public static function get_room( int $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_rooms WHERE id = %d", $id
        ) );
    }

    public static function get_rooms_by_coach( int $coach_id ): array {
        global $wpdb;
        $scope = current_user_can('manage_options') || current_user_can('manage_stp_users')
            ? '' : $wpdb->prepare(' AND r.coach_id = %d ', $coach_id);
        return $wpdb->get_results(
            "SELECT r.*, c.title AS course_title,
                    COUNT(rm.student_id) AS member_count
             FROM {$wpdb->prefix}stp_rooms r
             LEFT JOIN {$wpdb->prefix}stp_courses c       ON c.id = r.course_id
             LEFT JOIN {$wpdb->prefix}stp_room_members rm ON rm.room_id = r.id
             WHERE 1=1 {$scope} AND r.status = 'active'
             GROUP BY r.id ORDER BY r.created_at DESC"
        ) ?: [];
    }

    // ── ۳. عضویت ───────────────────────────────────────────────────

    public static function add_member( int $room_id, int $student_id ) {
        global $wpdb;

        $room = self::get_room( $room_id );
        if ( ! $room ) return new WP_Error('not_found', 'اتاق پیدا نشد');

        // ظرفیت
        $count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_room_members WHERE room_id = %d", $room_id
        ) );
        if ( $count >= $room->max_students ) {
            return new WP_Error('full', 'ظرفیت اتاق پر است');
        }

        // قانون جنسیت ۱۳+
        $age    = intval( get_user_meta( $student_id, 'stp_age',    true ) ?: 0 );
        $gender = get_user_meta( $student_id, 'stp_gender', true ) ?: 'unknown';

        if ( $age >= 13 && $room->gender !== 'mixed' && $gender !== $room->gender ) {
            return new WP_Error( 'gender_mismatch',
                'دانش‌آموز به دلیل قانون جنسیت نمی‌تواند به این اتاق اضافه شود.' );
        }

        $wpdb->replace( $wpdb->prefix . 'stp_room_members', [
            'room_id'    => $room_id,
            'student_id' => $student_id,
            'joined_at'  => current_time('mysql'),
        ] );

        /* اقدام اصلاحی: افزودن به اتاق باید ثبت‌نامِ دوره را هم تضمین کند —
         * وگرنه دانش‌آموز عضو کلاس می‌شود اما درخت/درس‌هایش هرگز باز نمی‌شود. */
        if ( class_exists('STP_DB_V2') ) {
            $enroll = STP_DB_V2::enroll_student_result( $student_id, (int) $room->course_id, (int) $room->coach_id );
            if ( empty( $enroll['ok'] ) ) {
                $wpdb->delete( $wpdb->prefix . 'stp_room_members', [ 'room_id' => $room_id, 'student_id' => $student_id ] );
                return new WP_Error( $enroll['code'] ?? 'enrollment_failed', $enroll['message'] ?? 'ثبت‌نام دوره ناموفق بود.' );
            }
        }

        return true;
    }

    public static function get_room_members( int $room_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT rm.student_id, u.display_name,
                    um_age.meta_value AS age,
                    um_gen.meta_value AS gender
             FROM {$wpdb->prefix}stp_room_members rm
             JOIN {$wpdb->prefix}users u              ON u.ID  = rm.student_id
             LEFT JOIN {$wpdb->prefix}usermeta um_age ON um_age.user_id = rm.student_id
                                                     AND um_age.meta_key = 'stp_age'
             LEFT JOIN {$wpdb->prefix}usermeta um_gen ON um_gen.user_id = rm.student_id
                                                     AND um_gen.meta_key = 'stp_gender'
             WHERE rm.room_id = %d ORDER BY u.display_name ASC",
            $room_id
        ) ) ?: [];
    }

    /**
     * پیدا کردن اتاق مناسب برای دانش‌آموز بر اساس سن و جنسیت
     */
    public static function find_room_for_student( int $student_id, int $course_id ) {
        global $wpdb;

        $age    = intval( get_user_meta( $student_id, 'stp_age',    true ) ?: 0 );
        $gender = get_user_meta( $student_id, 'stp_gender', true ) ?: 'unknown';

        $age_group = '7-9';
        if      ( $age >= 16 && $age <= 18 ) $age_group = '16-18';
        elseif  ( $age >= 13 && $age <= 15 ) $age_group = '13-15';
        elseif  ( $age >= 10 && $age <= 12 ) $age_group = '10-12';
        elseif  ( $age >= 7  && $age <= 9  ) $age_group = '7-9';

        $extra = '';
        if ( $age >= 13 ) {
            $extra = $wpdb->prepare( " AND r.gender = %s", $gender );
        }

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT r.*
             FROM {$wpdb->prefix}stp_rooms r
             LEFT JOIN {$wpdb->prefix}stp_room_members rm ON rm.room_id = r.id
             WHERE r.course_id = %d AND r.age_group = %s AND r.status = 'active' $extra
             GROUP BY r.id HAVING COUNT(rm.student_id) < r.max_students
             ORDER BY COUNT(rm.student_id) DESC LIMIT 1",
            $course_id, $age_group
        ) );
    }

    // ── ۴. جلسات ───────────────────────────────────────────────────

    public static function create_session( array $data ) {
        global $wpdb;

        $room = self::get_room( intval( $data['room_id'] ) );
        if ( ! $room ) return false;

        $token      = wp_generate_password( 32, false );
        $jitsi_room = $room->jitsi_room . '-' . date('Ymd-Hi');

        $ok = $wpdb->insert( $wpdb->prefix . 'stp_sessions', [
            'room_id'      => intval( $data['room_id'] ),
            'course_id'    => intval( $data['course_id']  ?? $room->course_id ),
            'lesson_id'    => intval( $data['lesson_id']  ?? 0 ),
            'coach_id'     => intval( $data['coach_id'] ?? get_current_user_id() ),
            'title'        => sanitize_text_field( $data['title'] ),
            'jitsi_room'   => $jitsi_room,
            'token'        => $token,
            'scheduled_at' => sanitize_text_field( $data['scheduled_at'] ?? current_time('mysql') ),
            'status'       => 'scheduled',
        ] );
        if ( ! $ok ) return false;

        $session_id = $wpdb->insert_id;

        // پیش‌ساخت ردیف حضور برای همه اعضا
        foreach ( self::get_room_members( intval($data['room_id']) ) as $m ) {
            $wpdb->insert( $wpdb->prefix . 'stp_attendance', [
                'session_id' => $session_id,
                'student_id' => $m->student_id,
                'status'     => 'absent',
            ] );
        }

        do_action( 'stp_session_created', $session_id, $data );
        return $session_id;
    }

    public static function get_session( int $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT s.*, r.age_group, r.gender, r.name AS room_name
             FROM {$wpdb->prefix}stp_sessions s
             JOIN {$wpdb->prefix}stp_rooms r ON r.id = s.room_id
             WHERE s.id = %d",
            $id
        ) );
    }

    /** بررسی دسترسی دانش‌آموز به جلسه برای همهٔ عملیات عمومی جلسه. */
    public static function can_student_access_session( int $session_id, int $student_id ): bool {
        global $wpdb;
        if ( $session_id < 1 || $student_id < 1 ) return false;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT 1
             FROM {$wpdb->prefix}stp_sessions s
             JOIN {$wpdb->prefix}stp_room_members rm ON rm.room_id = s.room_id
             WHERE s.id = %d AND rm.student_id = %d
               AND s.status IN ('scheduled','live')",
            $session_id, $student_id
        ) );
    }

    /** یافتن جلسهٔ متعلق به یک پرسش برای جلوگیری از IDOR در واکنش‌ها. */
    public static function get_question_session_id( int $qa_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT session_id FROM {$wpdb->prefix}stp_live_qa WHERE id = %d",
            $qa_id
        ) );
    }

    /** بررسی مدیریت جلسه برای مربی مالک یا مدیر کل. */
    public static function can_manage_session( int $session_id, int $user_id ): bool {
        if ( $session_id < 1 || $user_id < 1 ) return false;
        $session = self::get_session( $session_id );
        return (bool) $session && ( (int) $session->coach_id === $user_id || current_user_can( 'manage_options' ) );
    }

    /** یافتن رکورد سوال برای بررسی مالکیت پیش از pin. */
    public static function get_question( int $qa_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_live_qa WHERE id = %d",
            $qa_id
        ) );
    }

    /** تاریخچه‌ی کاملِ جلساتِ یک مربی (گذشته/حال/آینده) با تعدادِ حاضرین */
    public static function get_session_history( int $coach_id, int $limit = 30 ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT s.*, r.name AS room_name,
                    (SELECT COUNT(*) FROM {$wpdb->prefix}stp_attendance a WHERE a.session_id=s.id) AS attend_count
             FROM {$wpdb->prefix}stp_sessions s
             JOIN {$wpdb->prefix}stp_rooms r ON r.id = s.room_id
             WHERE s.coach_id = %d
             ORDER BY s.scheduled_at DESC LIMIT %d",
            $coach_id, $limit
        ) ) ?: [];
    }

    public static function get_upcoming_sessions( int $coach_id = 0, int $student_id = 0 ): array {
        global $wpdb;

        if ( $coach_id ) {
            $scope = current_user_can('manage_options') || current_user_can('manage_stp_users')
                ? '' : $wpdb->prepare(' AND s.coach_id = %d ', $coach_id);
            return $wpdb->get_results(
                "SELECT s.*, r.name AS room_name, l.title AS lesson_title FROM {$wpdb->prefix}stp_sessions s
                 JOIN {$wpdb->prefix}stp_rooms r ON r.id = s.room_id
                 LEFT JOIN {$wpdb->prefix}stp_lessons l ON l.id = s.lesson_id
                 WHERE 1=1 {$scope} AND s.status IN ('scheduled','live')
                 ORDER BY s.scheduled_at ASC LIMIT 20"
            ) ?: [];
        }

        if ( $student_id ) {
            return $wpdb->get_results( $wpdb->prepare(
                "SELECT s.*, r.name AS room_name, l.title AS lesson_title FROM {$wpdb->prefix}stp_sessions s
                 JOIN {$wpdb->prefix}stp_rooms r ON r.id = s.room_id
                 JOIN {$wpdb->prefix}stp_room_members rm ON rm.room_id = r.id
                 LEFT JOIN {$wpdb->prefix}stp_lessons l ON l.id = s.lesson_id
                 WHERE rm.student_id = %d AND s.status IN ('scheduled','live')
                 ORDER BY s.scheduled_at ASC LIMIT 20",
                $student_id
            ) ) ?: [];
        }

        return [];
    }

    public static function start_session( int $id ): bool {
        global $wpdb;
        $session = self::get_session( $id );
        if ( ! $session || $session->status !== 'scheduled' ) return false;
        $ok = (bool) $wpdb->update(
            $wpdb->prefix . 'stp_sessions',
            [ 'status' => 'live', 'started_at' => current_time('mysql') ],
            [ 'id' => $id ]
        );
        if ( $ok ) do_action( 'stp_session_started', $id );
        return $ok;
    }

    public static function end_session( int $id, string $recording_url = '' ): bool {
        global $wpdb;
        $session = self::get_session( $id );
        if ( ! $session || ! in_array($session->status, ['scheduled','live'], true) ) return false;
        $ok = (bool) $wpdb->update(
            $wpdb->prefix . 'stp_sessions',
            [ 'status' => 'ended', 'ended_at' => current_time('mysql'),
              'recording_url' => esc_url_raw($recording_url) ],
            [ 'id' => $id ]
        );
        if ( $ok ) {
            self::finalize_attendance( $id );
            do_action( 'stp_session_ended', $id, $recording_url );
        }
        return $ok;
    }

    // ── ۵. حضور ────────────────────────────────────────────────────

    public static function mark_joined( int $session_id, int $student_id ): void {
        global $wpdb;
        $session = self::get_session( $session_id );
        if ( ! $session || $session->status !== 'live' ) return;
        $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->prefix}stp_attendance
             (session_id, student_id, status) VALUES (%d, %d, 'absent')",
            $session_id, $student_id
        ) );
        $wpdb->update(
            $wpdb->prefix . 'stp_attendance',
            [ 'status' => 'present', 'joined_at' => current_time('mysql') ],
            [ 'session_id' => $session_id, 'student_id' => $student_id ]
        );
        $__sess = self::get_session($session_id);
        STP_Reflection_DB::log_event( $student_id, [
            'event_type' => 'session_attended',
            'lesson_id'  => (int) ( $__sess ? $__sess->lesson_id : 0 ),
            'score'      => 3,
            'dedupe_key' => 'session_attended:' . $session_id . ':' . $student_id,   // 3.24: ورود/خروج/refresh امتیاز حضور را تکرار نکند
        ] );
    }

    public static function mark_left( int $session_id, int $student_id ): void {
        global $wpdb;
        $joined = $wpdb->get_var( $wpdb->prepare(
            "SELECT joined_at FROM {$wpdb->prefix}stp_attendance
             WHERE session_id=%d AND student_id=%d",
            $session_id, $student_id
        ) );
        $dur = $joined
            ? intval( ( strtotime(current_time('mysql')) - strtotime($joined) ) / 60 )
            : 0;
        $wpdb->update( $wpdb->prefix . 'stp_attendance',
            [ 'left_at' => current_time('mysql'), 'duration_min' => $dur ],
            [ 'session_id' => $session_id, 'student_id' => $student_id ]
        );
    }

    private static function finalize_attendance( int $session_id ): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}stp_attendance
             SET duration_min = TIMESTAMPDIFF(MINUTE, joined_at, COALESCE(left_at,NOW()))
             WHERE session_id=%d AND status='present' AND joined_at IS NOT NULL",
            $session_id
        ) );
    }

    public static function get_attendance( int $session_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT a.*, u.display_name FROM {$wpdb->prefix}stp_attendance a
             JOIN {$wpdb->prefix}users u ON u.ID = a.student_id
             WHERE a.session_id=%d ORDER BY a.status DESC, u.display_name ASC",
            $session_id
        ) ) ?: [];
    }

    // ── ۶. سوال‌های زنده ───────────────────────────────────────────

    public static function post_question( int $session_id, int $student_id, string $q ) {
        global $wpdb;
        $count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_live_qa
             WHERE session_id=%d AND student_id=%d",
            $session_id, $student_id
        ) );
        if ( $count >= 5 ) return false;

        $ok = $wpdb->insert( $wpdb->prefix . 'stp_live_qa', [
            'session_id' => $session_id,
            'student_id' => $student_id,
            'question'   => sanitize_textarea_field( $q ),
            'created_at' => current_time('mysql'),
        ] );
        return $ok ? $wpdb->insert_id : false;
    }

    public static function pin_question( int $qa_id ): bool {
        global $wpdb;
        $sid = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT session_id FROM {$wpdb->prefix}stp_live_qa WHERE id=%d", $qa_id
        ) );
        $wpdb->update( $wpdb->prefix.'stp_live_qa', ['is_pinned'=>0], ['session_id'=>$sid] );
        return (bool) $wpdb->update( $wpdb->prefix.'stp_live_qa',
            ['is_pinned'=>1,'pinned_at'=>current_time('mysql')], ['id'=>$qa_id] );
    }

    public static function react_question( int $qa_id ): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}stp_live_qa SET reactions=reactions+1 WHERE id=%d", $qa_id
        ) );
    }

    public static function get_session_questions( int $session_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT q.*, u.display_name AS student_name
             FROM {$wpdb->prefix}stp_live_qa q
             JOIN {$wpdb->prefix}users u ON u.ID=q.student_id
             WHERE q.session_id=%d
             ORDER BY q.is_pinned DESC, q.reactions DESC, q.created_at ASC",
            $session_id
        ) ) ?: [];
    }

    public static function validate_session_token( string $token, int $student_id ) {
        global $wpdb;
        $session = $wpdb->get_row( $wpdb->prepare(
            "SELECT s.*, r.id AS room_id, r.name AS room_name FROM {$wpdb->prefix}stp_sessions s
             JOIN {$wpdb->prefix}stp_rooms r ON r.id=s.room_id
             WHERE s.token=%s AND s.status IN ('scheduled','live')",
            $token
        ) );
        if ( ! $session ) return false;

        // لینک مربی از داشبورد اپ به همین مسیر می‌آید؛ مربی مالک جلسه
        // نباید عضو دانش‌آموزیِ جداگانه داشته باشد.
        if ( (int) $session->coach_id === $student_id
             && current_user_can('stp_manage_room') ) return $session;

        $is_member = (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}stp_room_members
             WHERE room_id=%d AND student_id=%d",
            $session->room_id, $student_id
        ) );
        return $is_member ? $session : false;
    }
}
