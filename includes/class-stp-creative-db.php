<?php
/**
 * STP_Creative_DB — لایه داده لایه ۴
 *
 * جداول:
 *   stp_challenges      — تعریف چالش برای هر درس
 *   stp_challenge_submissions — پاسخ دانش‌آموز به چالش
 *   stp_idea_bank       — ایده‌های برگزیده در بانک کلاس
 *   stp_idea_votes      — رأی‌گیری بین‌کلاسی
 *   stp_open_questions  — ذهن‌آزمای (سوال‌های باز)
 *   stp_oq_responses    — پاسخ به ذهن‌آزمای
 */
defined( 'ABSPATH' ) || exit;

class STP_Creative_DB {

    // ── ۱. ساخت جداول ──────────────────────────────────────────────

    public static function create_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        /* تعریف چالش */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_challenges (
            id           bigint(20)   NOT NULL AUTO_INCREMENT,
            lesson_id    bigint(20)   NOT NULL,
            title        varchar(255) NOT NULL,
            description  longtext,
            challenge_type varchar(30) NOT NULL DEFAULT 'text',
            real_world   tinyint(1)  NOT NULL DEFAULT 0,
            is_active    tinyint(1)  NOT NULL DEFAULT 1,
            created_by   bigint(20)  NOT NULL DEFAULT 0,
            created_at   datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id),
            KEY idx_type   (challenge_type)
        ) $charset;" );

        /* پاسخ دانش‌آموز */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_challenge_submissions (
            id           bigint(20)   NOT NULL AUTO_INCREMENT,
            challenge_id bigint(20)   NOT NULL,
            lesson_id    bigint(20)   NOT NULL,
            student_id   bigint(20)   NOT NULL,
            content_text longtext,
            media_url    varchar(500) DEFAULT NULL,
            media_type   varchar(20)  DEFAULT NULL,
            ai_prompt    longtext,
            status       varchar(20)  NOT NULL DEFAULT 'pending',
            special_badge tinyint(1)  NOT NULL DEFAULT 0,
            in_idea_bank  tinyint(1)  NOT NULL DEFAULT 0,
            coach_note   longtext,
            created_at   datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_challenge (challenge_id),
            KEY idx_student   (student_id),
            KEY idx_status    (status),
            KEY idx_bank      (in_idea_bank)
        ) $charset;" );

        /* بانک ایده */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_idea_bank (
            id              bigint(20)  NOT NULL AUTO_INCREMENT,
            submission_id   bigint(20)  NOT NULL,
            student_id      bigint(20)  NOT NULL,
            room_id         bigint(20)  NOT NULL DEFAULT 0,
            course_id       bigint(20)  NOT NULL DEFAULT 0,
            lesson_id       bigint(20)  NOT NULL DEFAULT 0,
            title           varchar(255) NOT NULL,
            preview_text    longtext,
            media_url       varchar(500) DEFAULT NULL,
            media_type      varchar(20)  DEFAULT NULL,
            votes           int(11)      NOT NULL DEFAULT 0,
            month_key       varchar(7)   NOT NULL DEFAULT '',
            featured        tinyint(1)   NOT NULL DEFAULT 0,
            created_at      datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_submission (submission_id),
            KEY idx_room       (room_id),
            KEY idx_course     (course_id),
            KEY idx_month      (month_key),
            KEY idx_featured   (featured)
        ) $charset;" );

        /* رأی‌گیری */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_idea_votes (
            id       bigint(20) NOT NULL AUTO_INCREMENT,
            idea_id  bigint(20) NOT NULL,
            voter_id bigint(20) NOT NULL,
            room_id  bigint(20) NOT NULL DEFAULT 0,
            voted_at datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY idea_voter (idea_id, voter_id),
            KEY idx_idea  (idea_id),
            KEY idx_voter (voter_id)
        ) $charset;" );

        /* ذهن‌آزمای */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_open_questions (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            lesson_id   bigint(20)   NOT NULL,
            question    longtext     NOT NULL,
            question_type varchar(20) NOT NULL DEFAULT 'positive',
            hint        longtext,
            is_active   tinyint(1)   NOT NULL DEFAULT 1,
            created_by  bigint(20)   NOT NULL DEFAULT 0,
            created_at  datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id)
        ) $charset;" );

        /* پاسخ به ذهن‌آزمای */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_oq_responses (
            id          bigint(20) NOT NULL AUTO_INCREMENT,
            question_id bigint(20) NOT NULL,
            lesson_id   bigint(20) NOT NULL,
            student_id  bigint(20) NOT NULL,
            response    longtext,
            shared      tinyint(1) NOT NULL DEFAULT 0,
            created_at  datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY q_student (question_id, student_id),
            KEY idx_question (question_id),
            KEY idx_student  (student_id),
            KEY idx_shared   (shared)
        ) $charset;" );
    }

    // ── ۲. چالش ────────────────────────────────────────────────────

    public static function save_challenge( int $lesson_id, array $data ) {
        global $wpdb;
        $id = intval( $data['id'] ?? 0 );
        $type = sanitize_key( $data['type'] ?? 'text' );
        if ( ! in_array( $type, ['text','image','audio','ai','real_world'], true ) ) {
            $type = 'text';
        }
        $fields = [
            'lesson_id'       => $lesson_id,
            'title'           => sanitize_text_field( $data['title'] ),
            'description'     => wp_kses_post( $data['description'] ?? '' ),
            'challenge_type'  => $type,
            'real_world'      => ! empty( $data['real_world'] ) ? 1 : 0,
            'is_active'       => 1,
            'created_by'      => get_current_user_id(),
            'created_at'      => current_time('mysql'),
        ];
        if ( $id ) {
            unset( $fields['lesson_id'], $fields['created_by'], $fields['created_at'] );
            $wpdb->update( $wpdb->prefix.'stp_challenges', $fields, ['id'=>$id] );
            return $id;
        }
        return $wpdb->insert( $wpdb->prefix.'stp_challenges', $fields )
            ? $wpdb->insert_id : false;
    }

    public static function get_challenges( int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_challenges
             WHERE lesson_id=%d AND is_active=1 ORDER BY id ASC",
            $lesson_id
        ) ) ?: [];
    }

    public static function get_challenge( int $challenge_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_challenges WHERE id=%d LIMIT 1",
            $challenge_id
        ) );
    }

    public static function get_all_challenges(): array {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT c.*, l.title AS lesson_title, l.lesson_number,
                    co.title AS course_title
             FROM {$wpdb->prefix}stp_challenges c
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=c.lesson_id
             JOIN {$wpdb->prefix}stp_courses co ON co.id=l.course_id
             ORDER BY co.title ASC, l.lesson_number ASC, c.id ASC"
        ) ?: [];
    }

    // ── ۳. ارسال پاسخ چالش ─────────────────────────────────────────

    public static function submit_challenge( array $data ) {
        global $wpdb;

        $challenge_id = (int) ( $data['challenge_id'] ?? 0 );
        $lesson_id = (int) ( $data['lesson_id'] ?? 0 );
        $student_id = (int) ( $data['student_id'] ?? 0 );
        $valid = $wpdb->get_var( $wpdb->prepare(
            "SELECT c.id
             FROM {$wpdb->prefix}stp_challenges c
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=c.lesson_id
             JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id=l.course_id
             WHERE c.id=%d AND c.lesson_id=%d AND e.student_id=%d AND e.status='active'
             LIMIT 1",
            $challenge_id, $lesson_id, $student_id
        ) );
        if ( ! $valid ) return false;

        $existing = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}stp_challenge_submissions
             WHERE challenge_id=%d AND student_id=%d",
            $challenge_id, $student_id
        ) );

        $fields = [
            'content_text' => wp_kses_post( $data['content_text'] ?? '' ),
            'media_url'    => esc_url_raw( $data['media_url']    ?? '' ),
            'media_type'   => sanitize_text_field( $data['media_type']  ?? '' ),
            'ai_prompt'    => sanitize_textarea_field( $data['ai_prompt'] ?? '' ),
            'status'       => 'pending',
        ];

        if ( $existing ) {
            $wpdb->update( $wpdb->prefix.'stp_challenge_submissions', $fields, ['id'=>$existing] );
            $id = $existing;
        } else {
            $ok = $wpdb->insert( $wpdb->prefix.'stp_challenge_submissions', array_merge( $fields, [
                'challenge_id' => $challenge_id,
                'lesson_id'    => $lesson_id,
                'student_id'   => $student_id,
                'created_at'   => current_time('mysql'),
            ]));
            if ( ! $ok ) return false;
            $id = $wpdb->insert_id;
        }

        /* ثبت در کارنامه */
        STP_Reflection_DB::log_event( $student_id, [
            'event_type' => 'creative_submitted',
            'lesson_id'  => $lesson_id,
            'score'      => 2,
        ]);

        do_action( 'stp_challenge_submitted', $id, $student_id, $challenge_id );
        return $id;
    }

    public static function get_submissions_for_coach( int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT s.*, c.title AS challenge_title, c.challenge_type, c.real_world,
                    u.display_name AS student_name
             FROM {$wpdb->prefix}stp_challenge_submissions s
             JOIN {$wpdb->prefix}stp_challenges c ON c.id = s.challenge_id
             JOIN {$wpdb->prefix}users u          ON u.ID = s.student_id
             WHERE s.lesson_id=%d
             ORDER BY c.id ASC, s.created_at DESC",
            $lesson_id
        ) ) ?: [];
    }

    /** همه‌ی ارسال‌های در‌انتظارِ دانش‌آموزانِ یک مربی (بدونِ محدودیتِ درس) */
    public static function get_pending_submissions_for_coach( int $coach_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT DISTINCT s.*, c.title AS challenge_title, c.challenge_type, c.real_world,
                    u.display_name AS student_name, l.title AS lesson_title
             FROM {$wpdb->prefix}stp_challenge_submissions s
             JOIN {$wpdb->prefix}stp_challenges c ON c.id = s.challenge_id
             JOIN {$wpdb->prefix}users u          ON u.ID = s.student_id
             JOIN {$wpdb->prefix}stp_lessons l    ON l.id = s.lesson_id
             JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id = l.course_id AND e.student_id = s.student_id
             WHERE s.status = 'pending' AND e.coach_id = %d
             ORDER BY s.created_at DESC LIMIT 30",
            $coach_id
        ) ) ?: [];
    }

    public static function get_student_submission( int $challenge_id, int $student_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_challenge_submissions
             WHERE challenge_id=%d AND student_id=%d",
            $challenge_id, $student_id
        ) );
    }

    /** تأیید + نشان ویژه + ورود به بانک ایده */
    public static function approve_submission(
        int $sub_id, bool $special_badge, bool $to_bank, string $coach_note = ''
    ): bool {
        global $wpdb;

        $wpdb->update( $wpdb->prefix.'stp_challenge_submissions', [
            'status'        => 'approved',
            'special_badge' => $special_badge ? 1 : 0,
            'in_idea_bank'  => $to_bank ? 1 : 0,
            'coach_note'    => sanitize_textarea_field( $coach_note ),
        ], ['id' => $sub_id] );

        if ( $special_badge ) {
            $sub = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}stp_challenge_submissions WHERE id=%d", $sub_id
            ) );
            if ( $sub ) {
                STP_Reflection_DB::log_event( $sub->student_id, [
                    'event_type' => 'special_badge_awarded',
                    'lesson_id'  => $sub->lesson_id,
                    'score'      => 5,
                ]);
            }
        }

        if ( $to_bank ) {
            self::add_to_idea_bank( $sub_id );
        }

        do_action( 'stp_submission_approved', $sub_id, $special_badge, $to_bank );
        return true;
    }

    // ── ۴. بانک ایده ───────────────────────────────────────────────

    public static function add_to_idea_bank( int $sub_id ) {
        global $wpdb;

        $sub = $wpdb->get_row( $wpdb->prepare(
            "SELECT s.*, c.title AS challenge_title
             FROM {$wpdb->prefix}stp_challenge_submissions s
             JOIN {$wpdb->prefix}stp_challenges c ON c.id=s.challenge_id
             WHERE s.id=%d",
            $sub_id
        ) );
        if ( ! $sub ) return false;

        /* پیدا کردن room_id و course_id از enrollment */
        $enrollment = $wpdb->get_row( $wpdb->prepare(
            "SELECT l.course_id, rm.room_id
             FROM {$wpdb->prefix}stp_lessons l
             JOIN {$wpdb->prefix}stp_enrollments e
               ON e.course_id=l.course_id AND e.student_id=%d AND e.status='active'
             LEFT JOIN {$wpdb->prefix}stp_room_members rm ON rm.student_id=e.student_id
             WHERE l.id=%d
             LIMIT 1",
            $sub->student_id, $sub->lesson_id
        ) );
        if ( ! $enrollment ) return false;

        $already = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}stp_idea_bank WHERE submission_id=%d", $sub_id
        ) );
        if ( $already ) return $already;

        $ok = $wpdb->insert( $wpdb->prefix.'stp_idea_bank', [
            'submission_id' => $sub_id,
            'student_id'    => $sub->student_id,
            'room_id'       => intval( $enrollment->room_id  ?? 0 ),
            'course_id'     => intval( $enrollment->course_id ?? 0 ),
            'lesson_id'     => $sub->lesson_id,
            'title'         => $sub->challenge_title,
            'preview_text'  => mb_substr( wp_strip_all_tags($sub->content_text ?? ''), 0, 200 ),
            'media_url'     => $sub->media_url  ?? '',
            'media_type'    => $sub->media_type ?? '',
            'month_key'     => date('Y-m'),
            'created_at'    => current_time('mysql'),
        ]);

        return $ok ? $wpdb->insert_id : false;
    }

    /** بانک ایده کلاس — فیلتر ماه و course */
    public static function get_idea_bank(
        int $course_id = 0, string $month = '', int $per_page = 20, int $page = 1
    ): array {
        global $wpdb;
        $where  = "WHERE 1=1";
        $params = [];
        if ( $course_id ) { $where .= " AND ib.course_id=%d"; $params[] = $course_id; }
        if ( $month )     { $where .= " AND ib.month_key=%s"; $params[] = $month; }

        $offset    = ($page-1) * $per_page;
        $params[]  = $per_page;
        $params[]  = $offset;

        $items = $wpdb->get_results( $wpdb->prepare(
            "SELECT ib.*, u.display_name AS student_name,
                    r.name AS room_name,
                    c.title AS course_title
             FROM {$wpdb->prefix}stp_idea_bank ib
             JOIN {$wpdb->prefix}users u         ON u.ID   = ib.student_id
             LEFT JOIN {$wpdb->prefix}stp_rooms r  ON r.id   = ib.room_id
             LEFT JOIN {$wpdb->prefix}stp_courses c ON c.id  = ib.course_id
             $where ORDER BY ib.votes DESC, ib.created_at DESC
             LIMIT %d OFFSET %d",
            ...$params
        ) ) ?: [];

        $total_params = array_slice($params, 0, -2);
        $total = (int) $wpdb->get_var(
            $total_params
                ? $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}stp_idea_bank ib $where", ...$total_params)
                : "SELECT COUNT(*) FROM {$wpdb->prefix}stp_idea_bank"
        );

        return ['items' => $items, 'total' => $total];
    }

    /** رأی دادن به یک ایده */
    public static function vote_idea( int $idea_id, int $voter_id ) {
        global $wpdb;

        /* هر کاربر فقط یک بار در هر ماه رأی می‌دهد */
        $voted = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_idea_votes
             WHERE idea_id=%d AND voter_id=%d",
            $idea_id, $voter_id
        ) );
        if ( $voted ) return 'already_voted';

        /* دانش‌آموز به ایده خودش رأی نمی‌دهد */
        $owner = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT student_id FROM {$wpdb->prefix}stp_idea_bank WHERE id=%d", $idea_id
        ) );
        if ( $owner === $voter_id ) return 'own_idea';

        $wpdb->insert( $wpdb->prefix.'stp_idea_votes', [
            'idea_id'  => $idea_id,
            'voter_id' => $voter_id,
            'voted_at' => current_time('mysql'),
        ]);
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}stp_idea_bank SET votes=votes+1 WHERE id=%d", $idea_id
        ) );

        return true;
    }

    /** برترین ایده ماه — برای صفحه اصلی */
    public static function get_monthly_winner( string $month = '' ): ?object {
        global $wpdb;
        $month = $month ?: date('Y-m');
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT ib.*, u.display_name AS student_name, r.name AS room_name
             FROM {$wpdb->prefix}stp_idea_bank ib
             JOIN {$wpdb->prefix}users u ON u.ID=ib.student_id
             LEFT JOIN {$wpdb->prefix}stp_rooms r ON r.id=ib.room_id
             WHERE ib.month_key=%s ORDER BY ib.votes DESC LIMIT 1",
            $month
        ) );
    }

    // ── ۵. ذهن‌آزمای ────────────────────────────────────────────────

    public static function save_open_question( int $lesson_id, array $data ) {
        global $wpdb;
        $id = intval($data['id'] ?? 0);
        $type = in_array( $data['question_type'] ?? '', ['positive','hypothetical'], true )
              ? $data['question_type'] : 'positive';
        $fields = [
            'question'      => wp_kses_post( $data['question'] ),
            'question_type' => $type,
            'hint'          => wp_kses_post( $data['hint'] ?? '' ),
            'is_active'     => 1,
        ];
        if ( $id ) {
            $wpdb->update( $wpdb->prefix.'stp_open_questions', $fields, ['id'=>$id] );
            return $id;
        }
        $ok = $wpdb->insert( $wpdb->prefix.'stp_open_questions', array_merge($fields, [
            'lesson_id'  => $lesson_id,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]));
        return $ok ? $wpdb->insert_id : false;
    }

    public static function get_open_questions( int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_open_questions
             WHERE lesson_id=%d AND is_active=1 ORDER BY id ASC",
            $lesson_id
        ) ) ?: [];
    }

    /**
     * ۳.۴ — ذهن‌آزمای سنی: سوال‌های «فرضی» فقط برای ۱۳ سال به بالا نمایش داده می‌شوند.
     * زیر ۱۳ سال فقط سوال‌های «ایجابی» دیده می‌شوند.
     */
    public static function get_open_questions_for_student( int $lesson_id, int $student_id ): array {
        $all = self::get_open_questions( $lesson_id );
        $age = (int) get_user_meta( $student_id, 'stp_age', true );

        if ( $age >= 13 ) {
            return $all;   // همه‌ی انواع مجاز است
        }
        return array_values( array_filter( $all, fn( $q ) =>
            ( $q->question_type ?? 'positive' ) !== 'hypothetical'
        ) );
    }

    public static function save_oq_response( int $q_id, int $lesson_id, int $student_id, string $text ): bool {
        global $wpdb;
        $valid = $wpdb->get_var( $wpdb->prepare(
            "SELECT q.id
             FROM {$wpdb->prefix}stp_open_questions q
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=q.lesson_id
             JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id=l.course_id
             WHERE q.id=%d AND q.lesson_id=%d AND e.student_id=%d AND e.status='active'
             LIMIT 1",
            $q_id, $lesson_id, $student_id
        ) );
        if ( ! $valid ) return false;
        $existing = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}stp_oq_responses WHERE question_id=%d AND student_id=%d",
            $q_id, $student_id
        ) );
        if ( $existing ) {
            return (bool) $wpdb->update( $wpdb->prefix.'stp_oq_responses',
                ['response'=>wp_kses_post($text)], ['id'=>$existing] );
        }
        return (bool) $wpdb->insert( $wpdb->prefix.'stp_oq_responses', [
            'question_id' => $q_id,
            'lesson_id'   => $lesson_id,
            'student_id'  => $student_id,
            'response'    => wp_kses_post($text),
            'created_at'  => current_time('mysql'),
        ]);
    }

    /** پاسخ‌های ذهن‌آزمای — فقط برای مربی */
    public static function get_oq_responses_for_coach( int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT r.*, q.question, q.hint, u.display_name AS student_name
             FROM {$wpdb->prefix}stp_oq_responses r
             JOIN {$wpdb->prefix}stp_open_questions q ON q.id=r.question_id
             JOIN {$wpdb->prefix}users u              ON u.ID=r.student_id
             WHERE r.lesson_id=%d ORDER BY q.id ASC, r.created_at ASC",
            $lesson_id
        ) ) ?: [];
    }

    /** اشتراک‌گذاری یک پاسخ در کلاس (بدون نام) */
    public static function share_oq_response( int $response_id ): bool {
        global $wpdb;
        return (bool) $wpdb->update( $wpdb->prefix.'stp_oq_responses',
            ['shared'=>1], ['id'=>$response_id] );
    }

    /** پاسخ‌های به‌اشتراک‌گذاشته‌شده برای نمایش در کلاس */
    public static function get_shared_oq_responses( int $lesson_id, int $exclude_student = 0 ): array {
        global $wpdb;
        $extra = $exclude_student ? $wpdb->prepare(" AND r.student_id!=%d", $exclude_student) : '';
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT r.response, q.question
             FROM {$wpdb->prefix}stp_oq_responses r
             JOIN {$wpdb->prefix}stp_open_questions q ON q.id=r.question_id
             WHERE r.lesson_id=%d AND r.shared=1 $extra
             ORDER BY RAND() LIMIT 4",
            $lesson_id
        ) ) ?: [];
    }
}
