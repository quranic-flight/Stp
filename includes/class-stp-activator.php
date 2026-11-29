<?php
/**
 * STP_Activator — فعال‌ساز یکپارچه
 * همه جداول، نقش‌ها، صفحات و تنظیمات پیش‌فرض را یکجا می‌سازد
 */
defined( 'ABSPATH' ) || exit;

class STP_Activator {

    /**
     * همهٔ capabilityهای سفارشی افزونه — تک‌مرجع (single source of truth).
     *
     * نقش‌های administrator و stp_admin هر دو این فهرست را می‌گیرند.
     * اگر capability تازه‌ای اضافه شد، فقط همین‌جا اضافه کنید تا هم نقش‌های
     * زمان فعال‌سازی و هم ترمیم نقش‌های موجود آن را بگیرند.
     */
    public const ALL_CAPS = [
        'stp_play_content', 'stp_submit_attempt', 'stp_view_own_progress',
        'stp_view_child_progress', 'stp_approve_child',
        'stp_view_all_attempts', 'stp_approve_attempt', 'stp_view_reports', 'stp_manage_room',
        'stp_manage_skills', 'stp_manage_contents', 'stp_manage_methods', 'manage_stp_users',
        'stp_validate_content', 'stp_link_family',
    ];

    /**
     * نشانهٔ تشخیصی: آیا نقش administrator در حلقهٔ ترمیم register_roles() هست؟
     *
     * این ثابت جای Reflection شکننده را می‌گیرد. اگر روزی administrator را از
     * حلقهٔ ترمیم بردارید، این را هم false کنید تا ابزار تشخیصی
     * (tests/caps-debug.php) هشدار درست بدهد.
     */
    public const ADMIN_IN_REPAIR_LOOP = true;

    public static function run(): void {
        self::migrate();
        self::register_roles();
        self::create_default_pages();
        self::set_default_options();
        self::schedule_media_gc();
        flush_rewrite_rules();
    }

    // زمان‌بندی هفتگی پاک‌سازی رسانه‌های یتیم
    public static function schedule_media_gc(): void {
        if ( ! wp_next_scheduled( 'stp_media_gc' ) ) {
            wp_schedule_event( strtotime( 'tomorrow 3:00am' ), 'weekly', 'stp_media_gc' );
        }
    }

    /**
     * migration کامل و failure-safe (3.24): پیش‌آماده‌سازی داده ← dbDelta (additive) ← نهایی‌سازی.
     * idempotent است (روی نصب تازه، ارتقا از schema قدیمی، و اجرای مجدد).
     * @return array{ok:bool, missing:array, steps:array}
     */
    public static function migrate(): array {
        require_once STP_PATH . 'includes/class-stp-schema.php';
        require_once STP_PATH . 'includes/class-stp-progress-state.php';
        require_once STP_PATH . 'includes/class-stp-migration-324.php';
        $steps = [];
        $steps['prepare'] = STP_Migration_324::prepare();
        self::create_tables();
        self::migrate_consultations_37();
        $missing = array_merge( STP_Schema::missing_325(), STP_Schema::missing_37(), STP_Schema::missing_38() );
        if ( $missing || ! self::schema_ready() ) {
            $result = [ 'ok' => false, 'missing' => $missing, 'steps' => $steps ];
            update_option( 'stp_migration_324', [ 'status' => 'failed', 'missing' => $missing, 'time' => current_time( 'mysql' ) ], false );
            return $result;
        }
        $steps['finalize'] = STP_Migration_324::finalize();
        $ok = ! empty( $steps['finalize']['ok'] );
        update_option( 'stp_migration_324', [ 'status' => $ok ? 'done' : 'failed', 'steps' => $steps, 'time' => current_time( 'mysql' ) ], false );
        return [ 'ok' => $ok, 'missing' => [], 'steps' => $steps ];
    }

    // ────────────────────────────────────────────────────────────────
    // ۱. همه جداول
    // ────────────────────────────────────────────────────────────────

    public static function create_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        /* ── لایه ۱: دوره‌ها و پیشرفت ─────────────────────────── */

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_skills (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            title       varchar(255) NOT NULL,
            slug        varchar(255) NOT NULL,
            hashtag     varchar(80)  NOT NULL DEFAULT '',
            description longtext,
            is_active   tinyint(1)   NOT NULL DEFAULT 1,
            created_by  bigint(20)   NOT NULL DEFAULT 0,
            created_at  datetime     DEFAULT NULL,
            updated_at  datetime     DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            KEY idx_active (is_active)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_courses (
            id            bigint(20)   NOT NULL AUTO_INCREMENT,
            title         varchar(255) NOT NULL,
            slug          varchar(255) NOT NULL,
            description   longtext,
            skill_id      bigint(20)   NOT NULL DEFAULT 0,
            age_group     varchar(20)  NOT NULL DEFAULT '7-9',
            gender        varchar(10)  NOT NULL DEFAULT 'mixed',
            tree_style    varchar(50)  NOT NULL DEFAULT 'default',
            quranic_hero  varchar(255) DEFAULT NULL,
            parent_guidance longtext,
            total_lessons tinyint(3)   NOT NULL DEFAULT 21,
            pace_days     tinyint(3)   NOT NULL DEFAULT 1,
            status        varchar(20)  NOT NULL DEFAULT 'draft',
            validation_status varchar(20) NOT NULL DEFAULT 'draft',
            validator_note longtext,
            validated_by  bigint(20)   NOT NULL DEFAULT 0,
            validated_at  datetime     DEFAULT NULL,
            revenue_policy varchar(255) DEFAULT NULL,
            created_by    bigint(20)   NOT NULL DEFAULT 0,
            created_at    datetime     DEFAULT NULL,
            updated_at    datetime     DEFAULT NULL,
            featured      tinyint(1)   NOT NULL DEFAULT 0,
            listed        tinyint(1)   NOT NULL DEFAULT 1,
            cover_image   varchar(500) DEFAULT NULL,
            locale        varchar(10)  NOT NULL DEFAULT 'fa',
            direction     varchar(10)  NOT NULL DEFAULT 'rtl',
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY idx_skill  (skill_id),
            KEY idx_age    (age_group),
            KEY idx_status (status)
        ) $charset;" );

        /* ── سازمان‌ها (مدارس، مساجد، مؤسسات) و اشتراک B2B ───────────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_organizations (
            id                   bigint(20)   NOT NULL AUTO_INCREMENT,
            name                 varchar(255) NOT NULL,
            type                 varchar(50)  NOT NULL DEFAULT 'school',
            manager_id           bigint(20)   NOT NULL DEFAULT 0,
            subscription_status  varchar(20)  NOT NULL DEFAULT 'inactive',
            subscription_plan    varchar(30)  NOT NULL DEFAULT 'free',
            subscription_start   datetime     DEFAULT NULL,
            subscription_end     datetime     DEFAULT NULL,
            student_cap          int(11)      NOT NULL DEFAULT 0,
            created_at           datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_manager (manager_id),
            KEY idx_subscription_status (subscription_status),
            KEY idx_subscription_end (subscription_end)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lessons (
            id            bigint(20)   NOT NULL AUTO_INCREMENT,
            course_id     bigint(20)   NOT NULL,
            lesson_number tinyint(3)   NOT NULL,
            title         varchar(255) NOT NULL,
            stage         varchar(20)  NOT NULL DEFAULT 'awakening',
            content_id    bigint(20)   NOT NULL DEFAULT 0,
            content_html  longtext,
            game_config   longtext,
            price         bigint(20)   NOT NULL DEFAULT 0,
            dimensions    longtext,
            unlock_after  tinyint(3)   NOT NULL DEFAULT 1,
			status        varchar(20)  NOT NULL DEFAULT 'active',
            content_type  varchar(20)  NOT NULL DEFAULT 'inline',
            game_package_id bigint(20) NOT NULL DEFAULT 0,
            validation_status varchar(20) NOT NULL DEFAULT 'draft',
            validator_note    text,
            validated_by      bigint(20)  DEFAULT NULL,
            validated_at      datetime    DEFAULT NULL,
            created_at    datetime     DEFAULT NULL,
            locale        varchar(10)  NOT NULL DEFAULT 'fa',
            direction     varchar(10)  NOT NULL DEFAULT 'rtl',
            PRIMARY KEY  (id),
            UNIQUE KEY course_lesson (course_id, lesson_number),
            KEY idx_course  (course_id),
            KEY idx_content (content_id)
        ) $charset;" );

        /* ── بسته‌های بازیِ خارجی (قرارداد v1) ─────────────────────
         * هر «بازی» یک رکورد در این جدول است. مانیفست JSON همان چیزی است
         * که در docs/GAME-PACKAGE-CONTRACT-v1.md تعریف شده است.
         * فقط state=approved قابل اجرا است (تصمیم D1 و چرخهٔ بازبینی). */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_game_packages (
            id            bigint(20)   NOT NULL AUTO_INCREMENT,
            slug          varchar(64)  NOT NULL DEFAULT '',
            title         varchar(255) NOT NULL DEFAULT '',
            version       varchar(20)  NOT NULL DEFAULT '0.0.0',
            locale        varchar(10)  NOT NULL DEFAULT 'fa',
            direction     varchar(10)  NOT NULL DEFAULT 'rtl',
            age_group     varchar(40)  NOT NULL DEFAULT '',
            source_origin varchar(20)  NOT NULL DEFAULT 'creator_upload',
            author_id     bigint(20)   NOT NULL DEFAULT 0,
            entry         varchar(255) NOT NULL DEFAULT 'index.html',
            base_path     varchar(255) NOT NULL DEFAULT '',
            manifest      longtext,
            manifest_hash varchar(64)  NOT NULL DEFAULT '',
            review_status varchar(20)  NOT NULL DEFAULT 'draft',
            reviewed_by   bigint(20)   NOT NULL DEFAULT 0,
            reviewed_at   datetime     DEFAULT NULL,
            review_note   text,
            created_at    datetime     DEFAULT NULL,
            updated_at    datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY idx_review (review_status),
            KEY idx_author (author_id)
        ) $charset;" );

        /* ── پیمانِ پایانیِ بازی (جدا از پیمانِ باغ) ──────────────
         * تصمیم D3: پیمانِ بازی «پیمان با خودم» است، نه «پیمان با شهید»؛
         * پس جدول stp_user_pledges (وابسته به martyr_id) را آلوده نمی‌کنیم.
         * student_id و play_session_id برای حذف/خروجی داده لازم‌اند
         * (قاعدهٔ ۴ سند PRIVACY-MINIMUM-v1.md). */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_game_pledges (
            id              bigint(20)   NOT NULL AUTO_INCREMENT,
            student_id      bigint(20)   NOT NULL,
            play_session_id bigint(20)   NOT NULL DEFAULT 0,
            package_id      bigint(20)   NOT NULL DEFAULT 0,
            lesson_id       bigint(20)   NOT NULL DEFAULT 0,
            pledge_key      varchar(64)  NOT NULL DEFAULT '',
            pledge_text     longtext,
            dimension_key   varchar(64)  NOT NULL DEFAULT '',
            trait_key       varchar(64)  NOT NULL DEFAULT '',
            created_at      datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_student (student_id),
            KEY idx_session (play_session_id),
            KEY idx_package (package_id)
        ) $charset;" );

        /* ── نسخه‌های محتوای درس؛ migration افزایشی و قابل تکرار ─────── */
        /* ── نسخه‌های محتوای درس؛ migration افزایشی و قابل تکرار ─────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lesson_revisions (
            id                bigint(20) NOT NULL AUTO_INCREMENT,
            lesson_id         bigint(20) NOT NULL,
            revision_no       int(11) NOT NULL DEFAULT 1,
            state             varchar(20) NOT NULL DEFAULT 'draft',
            content_html      longtext,
            game_config       longtext,
            dimensions        longtext,
            component_payload longtext,
            content_hash      char(64) NOT NULL DEFAULT '',
            created_by        bigint(20) NOT NULL DEFAULT 0,
            reviewed_by       bigint(20) NOT NULL DEFAULT 0,
            review_note       longtext,
            created_at        datetime DEFAULT NULL,
            reviewed_at       datetime DEFAULT NULL,
            supersedes_id     bigint(20) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY lesson_revision (lesson_id, revision_no),
            KEY idx_lesson_state (lesson_id, state),
            KEY idx_hash (content_hash)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lesson_plans (
            id                      bigint(20) NOT NULL AUTO_INCREMENT,
            lesson_id               bigint(20) NOT NULL,
            learner_profile         longtext,
            goals                   longtext,
            expected_output         longtext,
            emotional_map           longtext,
            probable_questions      longtext,
            understanding_signals   longtext,
            real_world_bridge       longtext,
            between_session_task    longtext,
            approval_criteria       longtext,
            mother_ayah             longtext,
            ayah_reference          varchar(50)  DEFAULT NULL,
            hadith_source           varchar(255) DEFAULT NULL,
            hadith_grade            varchar(20)  DEFAULT NULL,
            moral_traps             longtext,
            prev_lesson_link        longtext,
            next_lesson_link        longtext,
            created_by              bigint(20) NOT NULL DEFAULT 0,
            updated_at              datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY lesson_id (lesson_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_enrollments (
            id                bigint(20)  NOT NULL AUTO_INCREMENT,
            student_id        bigint(20)  NOT NULL,
            course_id         bigint(20)  NOT NULL,
            coach_id          bigint(20)  NOT NULL DEFAULT 0,
            organization_id   bigint(20)  NOT NULL DEFAULT 0,
            enrolled_at       datetime    DEFAULT NULL,
            completed_lessons tinyint(3)  NOT NULL DEFAULT 0,
            last_lesson_at    datetime    DEFAULT NULL,
            status            varchar(20) NOT NULL DEFAULT 'active',
            PRIMARY KEY  (id),
            UNIQUE KEY student_course (student_id, course_id),
            KEY idx_student (student_id),
            KEY idx_course  (course_id),
            KEY idx_coach   (coach_id),
            KEY idx_organization (organization_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lesson_progress (
            id             bigint(20)  NOT NULL AUTO_INCREMENT,
            enrollment_id  bigint(20)  NOT NULL,
            lesson_id      bigint(20)  NOT NULL,
            student_id     bigint(20)  NOT NULL,
            status         varchar(30) NOT NULL DEFAULT 'locked',
            unlocked_at    datetime    DEFAULT NULL,
            submitted_at   datetime    DEFAULT NULL,
            approved_at    datetime    DEFAULT NULL,
            real_growth    tinyint(1)  NOT NULL DEFAULT 0,
            score          tinyint(3)  NOT NULL DEFAULT 0,
            mentor_grade   varchar(12) DEFAULT NULL,
            session_id     bigint(20)  NOT NULL DEFAULT 0,
            special_badge  tinyint(1)  NOT NULL DEFAULT 0,
            notes          longtext,
            PRIMARY KEY  (id),
            UNIQUE KEY enrollment_lesson (enrollment_id, lesson_id),
            KEY idx_student (student_id),
            KEY idx_lesson  (lesson_id),
            KEY idx_status  (status),
            KEY idx_enrollment_status (enrollment_id, status),
            KEY idx_student_lesson (student_id, lesson_id)
        ) $charset;" );

        /* ── لایه ۲: تأمل و کارنامه ─────────────────────────────── */

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lesson_clues (
            id         bigint(20)   NOT NULL AUTO_INCREMENT,
            lesson_id  bigint(20)   NOT NULL,
            clue_order tinyint(3)   NOT NULL DEFAULT 1,
            clue_text  longtext     NOT NULL,
            clue_type  varchar(30)  NOT NULL DEFAULT 'open',
            is_active  tinyint(1)   NOT NULL DEFAULT 1,
            created_by bigint(20)   NOT NULL DEFAULT 0,
            created_at datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_reflections (
            id         bigint(20)   NOT NULL AUTO_INCREMENT,
            clue_id    bigint(20)   NOT NULL,
            lesson_id  bigint(20)   NOT NULL,
            student_id bigint(20)   NOT NULL,
            response   longtext,
            media_url  varchar(500) DEFAULT NULL,
            media_type varchar(20)  DEFAULT NULL,
            flagged    tinyint(1)   NOT NULL DEFAULT 0,
            best_q     tinyint(1)   NOT NULL DEFAULT 0,
            created_at datetime     DEFAULT NULL,
            play_session_id bigint(20) NOT NULL DEFAULT 0,
            reflection_key  varchar(40) NOT NULL DEFAULT '',
            dedupe_key      varchar(80) DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_dedupe (dedupe_key),
            KEY idx_clue    (clue_id),
            KEY idx_lesson  (lesson_id),
            KEY idx_student (student_id),
            KEY idx_student_lesson_clue (student_id, lesson_id, clue_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_report_events (
            id         bigint(20)  NOT NULL AUTO_INCREMENT,
            student_id bigint(20)  NOT NULL,
            course_id  bigint(20)  NOT NULL DEFAULT 0,
            lesson_id  bigint(20)  NOT NULL DEFAULT 0,
            event_type varchar(50) NOT NULL,
            event_data longtext,
            score      tinyint(3)  NOT NULL DEFAULT 0,
            created_at datetime    DEFAULT NULL,
            dedupe_key varchar(80) DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_dedupe (dedupe_key),
            KEY idx_student (student_id),
            KEY idx_course  (course_id),
            KEY idx_event   (event_type),
            KEY idx_student_type_lesson (student_id, event_type, lesson_id)
        ) $charset;" );

        /* ── 3.24: ثبت رسمی review مربی — هر progress دقیقاً یک review (exactly-once) ── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_progress_reviews (
            id            bigint(20)  NOT NULL AUTO_INCREMENT,
            progress_id   bigint(20)  NOT NULL,
            enrollment_id bigint(20)  NOT NULL DEFAULT 0,
            lesson_id     bigint(20)  NOT NULL,
            student_id    bigint(20)  NOT NULL,
            coach_id      bigint(20)  NOT NULL,
            grade         varchar(12) NOT NULL,
            feedback      longtext,
            prior_status  varchar(30) NOT NULL DEFAULT '',
            play_session_id bigint(20) NOT NULL DEFAULT 0,
            created_at    datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_progress (progress_id),
            KEY idx_student_lesson (student_id, lesson_id),
            KEY idx_coach (coach_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_audit_events (
            id            bigint(20) NOT NULL AUTO_INCREMENT,
            event_name    varchar(80) NOT NULL,
            level         varchar(20) NOT NULL DEFAULT 'info',
            user_id       bigint(20) NOT NULL DEFAULT 0,
            request_id    varchar(64) NOT NULL DEFAULT '',
            object_type   varchar(40) NOT NULL DEFAULT '',
            object_id     bigint(20) NOT NULL DEFAULT 0,
            idempotency_key varchar(64) NOT NULL DEFAULT '',
            duration_sec  int(11)     NOT NULL DEFAULT 0,
            completed     tinyint(1)  NOT NULL DEFAULT 0,
            game_package_id bigint(20) NOT NULL DEFAULT 0,
            package_version varchar(20) NOT NULL DEFAULT '',
            context_json  longtext,
            created_at    datetime NOT NULL,
            PRIMARY KEY (id),
            KEY idx_event (event_name),
            KEY idx_level (level),
            KEY idx_user (user_id),
            KEY idx_request (request_id),
            KEY idx_created (created_at)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_performance_metrics (
            id           bigint(20) NOT NULL AUTO_INCREMENT,
            metric_name  varchar(80) NOT NULL,
            sample_count int(11) NOT NULL DEFAULT 0,
            value_sum    double NOT NULL DEFAULT 0,
            context_json longtext,
            created_at   datetime NOT NULL,
            PRIMARY KEY (id),
            KEY idx_metric (metric_name),
            KEY idx_created (created_at)
        ) $charset;" );

        /* ── بازخوردِ بهره‌مندان به درس‌نامه/دوره (بازارچه) ─────────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_ratings (
            id         bigint(20)  NOT NULL AUTO_INCREMENT,
            course_id  bigint(20)  NOT NULL,
            rater_id   bigint(20)  NOT NULL,
            rater_role varchar(20) NOT NULL DEFAULT 'student',
            stars      tinyint(1)  NOT NULL DEFAULT 0,
            comment    text,
            created_at datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY rater_course (course_id, rater_id),
            KEY idx_course (course_id)
        ) $charset;" );

        /* ── تاریخچه‌ی رسانه‌های آپلودشده برایِ هر درس (تصویر/صوت/ویدیو/کد) ── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lesson_media (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            lesson_id   bigint(20)   NOT NULL,
            url         varchar(500) NOT NULL,
            filename    varchar(255) DEFAULT NULL,
            media_type  varchar(20)  NOT NULL DEFAULT 'image',
            uploaded_by bigint(20)   NOT NULL DEFAULT 0,
            created_at  datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id)
        ) $charset;" );

        /* ── جلسه‌ی بازیِ تعاملی (نتیجه‌ی هر اجرای درسنامه) ──────────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_play_sessions (
            id            bigint(20)  NOT NULL AUTO_INCREMENT,
            student_id    bigint(20)  NOT NULL,
            skill_id      bigint(20)  NOT NULL DEFAULT 0,
            lesson_id     bigint(20)  NOT NULL DEFAULT 0,
            enrollment_id bigint(20)  NOT NULL DEFAULT 0,
            game_package_id bigint(20) NOT NULL DEFAULT 0,
            package_version varchar(20) NOT NULL DEFAULT '',
            idempotency_key varchar(64) NOT NULL DEFAULT '',
            duration_sec  int(11)     NOT NULL DEFAULT 0,
            completed     tinyint(1)  NOT NULL DEFAULT 0,
            scores        longtext,
            decisions     longtext,
            events        longtext,
            created_at    datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_student (student_id),
            KEY idx_skill   (skill_id),
            KEY idx_lesson  (lesson_id),
            KEY idx_student_idempotency (student_id, idempotency_key),
            UNIQUE KEY uq_student_idem (student_id, idempotency_key)
        ) $charset;" );

        /* ── لایه ۳: کلاس مجازی ─────────────────────────────────── */

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_rooms (
            id           bigint(20)   NOT NULL AUTO_INCREMENT,
            course_id    bigint(20)   NOT NULL,
            coach_id     bigint(20)   NOT NULL DEFAULT 0,
            organization_id bigint(20) NOT NULL DEFAULT 0,
            name         varchar(255) NOT NULL,
            age_group    varchar(20)  NOT NULL DEFAULT '7-9',
            gender       varchar(10)  NOT NULL DEFAULT 'mixed',
            max_students tinyint(3)   NOT NULL DEFAULT 15,
            jitsi_room   varchar(100) NOT NULL DEFAULT '',
            status       varchar(20)  NOT NULL DEFAULT 'active',
            created_at   datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_course (course_id),
            KEY idx_coach  (coach_id),
            KEY idx_organization (organization_id)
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
            id         bigint(20) NOT NULL AUTO_INCREMENT,
            session_id bigint(20) NOT NULL,
            student_id bigint(20) NOT NULL,
            question   longtext   NOT NULL,
            is_pinned  tinyint(1) NOT NULL DEFAULT 0,
            pinned_at  datetime   DEFAULT NULL,
            reactions  int(11)    NOT NULL DEFAULT 0,
            created_at datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_session (session_id),
            KEY idx_student (student_id)
        ) $charset;" );

        /* ── لایه ۴: چالش خلاق ──────────────────────────────────── */

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_challenges (
            id               bigint(20)   NOT NULL AUTO_INCREMENT,
            lesson_id        bigint(20)   NOT NULL,
            title            varchar(255) NOT NULL,
            description      longtext,
            challenge_type   varchar(30)  NOT NULL DEFAULT 'text',
            real_world       tinyint(1)   NOT NULL DEFAULT 0,
            is_active        tinyint(1)   NOT NULL DEFAULT 1,
            created_by       bigint(20)   NOT NULL DEFAULT 0,
            created_at       datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id),
            KEY idx_type   (challenge_type)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_challenge_submissions (
            id             bigint(20)   NOT NULL AUTO_INCREMENT,
            challenge_id   bigint(20)   NOT NULL,
            lesson_id      bigint(20)   NOT NULL,
            student_id     bigint(20)   NOT NULL,
            content_text   longtext,
            media_url      varchar(500) DEFAULT NULL,
            media_type     varchar(20)  DEFAULT NULL,
            ai_prompt      longtext,
            status         varchar(20)  NOT NULL DEFAULT 'pending',
            special_badge  tinyint(1)   NOT NULL DEFAULT 0,
            in_idea_bank   tinyint(1)   NOT NULL DEFAULT 0,
            coach_note     longtext,
            created_at     datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_challenge (challenge_id),
            KEY idx_student   (student_id),
            KEY idx_status    (status)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_idea_bank (
            id            bigint(20)   NOT NULL AUTO_INCREMENT,
            submission_id bigint(20)   NOT NULL,
            student_id    bigint(20)   NOT NULL,
            room_id       bigint(20)   NOT NULL DEFAULT 0,
            course_id     bigint(20)   NOT NULL DEFAULT 0,
            lesson_id     bigint(20)   NOT NULL DEFAULT 0,
            title         varchar(255) NOT NULL,
            preview_text  longtext,
            media_url     varchar(500) DEFAULT NULL,
            media_type    varchar(20)  DEFAULT NULL,
            votes         int(11)      NOT NULL DEFAULT 0,
            month_key     varchar(7)   NOT NULL DEFAULT '',
            featured      tinyint(1)   NOT NULL DEFAULT 0,
            created_at    datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_room     (room_id),
            KEY idx_course   (course_id),
            KEY idx_month    (month_key),
            KEY idx_featured (featured)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_idea_votes (
            id       bigint(20) NOT NULL AUTO_INCREMENT,
            idea_id  bigint(20) NOT NULL,
            voter_id bigint(20) NOT NULL,
            voted_at datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY idea_voter (idea_id, voter_id),
            KEY idx_idea  (idea_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_open_questions (
            id         bigint(20) NOT NULL AUTO_INCREMENT,
            lesson_id  bigint(20) NOT NULL,
            question   longtext   NOT NULL,
            question_type varchar(20) NOT NULL DEFAULT 'positive',
            hint       longtext,
            is_active  tinyint(1) NOT NULL DEFAULT 1,
            created_by bigint(20) NOT NULL DEFAULT 0,
            created_at datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id)
        ) $charset;" );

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
            KEY idx_student  (student_id)
        ) $charset;" );

        /* ── جدول روابط والد-فرزند ───────────────────────────────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_relationships (
            id         bigint(20)  NOT NULL AUTO_INCREMENT,
            parent_id  bigint(20)  NOT NULL,
            student_id bigint(20)  NOT NULL,
            relation   varchar(20) DEFAULT NULL,
            status     varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY parent_student (parent_id, student_id),
            KEY idx_parent  (parent_id),
            KEY idx_student (student_id)
        ) $charset;" );

        /* ── مشاوره: درخواست، قیمت مربی، نظارت مدیر و تسویه ─────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_consultations (
            id           bigint(20) NOT NULL AUTO_INCREMENT,
            requester_id bigint(20) NOT NULL,
            student_id   bigint(20) NOT NULL,
            coach_id     bigint(20) NOT NULL,
            message      longtext,
            coach_response longtext,
            price        bigint(20) NOT NULL DEFAULT 0,
            scheduled_at datetime DEFAULT NULL,
            offer_by     varchar(12) NOT NULL DEFAULT '',
            meeting_room varchar(191) DEFAULT NULL,
            status       varchar(24) NOT NULL DEFAULT 'pending',
            admin_id     bigint(20) NOT NULL DEFAULT 0,
            admin_at     datetime DEFAULT NULL,
            charged_at   datetime DEFAULT NULL,
            created_at   datetime DEFAULT NULL,
            updated_at   datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_coach_status (coach_id, status),
            KEY idx_requester (requester_id),
            KEY idx_student (student_id),
            KEY idx_status (status)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_consult_chat_messages (
            id         bigint(20) NOT NULL AUTO_INCREMENT,
            consult_id bigint(20) NOT NULL,
            sender_id  bigint(20) NOT NULL DEFAULT 0,
            body       longtext NOT NULL,
            created_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_consult_id (consult_id),
            KEY idx_sender (sender_id)
        ) $charset;" );

        /* ── فاز E: اقتصاد، وقف، هدیه، گواهی ───────────────────── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_credit_ledger (
            id         bigint(20)  NOT NULL AUTO_INCREMENT,
            user_id    bigint(20)  NOT NULL,
            amount     bigint(20)  NOT NULL DEFAULT 0,
            type       varchar(20) NOT NULL DEFAULT 'earn',
            withdrawable tinyint(1) NOT NULL DEFAULT 0,
            ref_id     bigint(20)  NOT NULL DEFAULT 0,
            note       varchar(255) DEFAULT NULL,
            created_at datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_user (user_id),
            KEY idx_type (type)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_waqf (
            id          bigint(20)  NOT NULL AUTO_INCREMENT,
            donor_id    bigint(20)  NOT NULL,
            amount      bigint(20)  NOT NULL DEFAULT 0,
            purpose     varchar(255) NOT NULL,
            target_type varchar(30) NOT NULL DEFAULT 'general',
            target_id   bigint(20)  NOT NULL DEFAULT 0,
            status      varchar(20) NOT NULL DEFAULT 'active',
            note        varchar(255) DEFAULT NULL,
            created_at  datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_donor (donor_id),
            KEY idx_status (status)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_withdrawals (
            id           bigint(20)  NOT NULL AUTO_INCREMENT,
            user_id      bigint(20)  NOT NULL,
            amount       bigint(20)  NOT NULL DEFAULT 0,
            status       varchar(20) NOT NULL DEFAULT 'pending',
            note         varchar(255) DEFAULT NULL,
            created_at   datetime    DEFAULT NULL,
            processed_at datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_user (user_id),
            KEY idx_status (status)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_gifts (
            id             bigint(20)  NOT NULL AUTO_INCREMENT,
            parent_id      bigint(20)  NOT NULL,
            student_id     bigint(20)  NOT NULL,
            condition_type varchar(20) NOT NULL DEFAULT 'score',
            threshold      bigint(20)  NOT NULL DEFAULT 0,
            reward_credit  bigint(20)  NOT NULL DEFAULT 0,
            reward_note    varchar(255) DEFAULT NULL,
            is_confidential tinyint(1) NOT NULL DEFAULT 1,
            status         varchar(20) NOT NULL DEFAULT 'active',
            created_at     datetime    DEFAULT NULL,
            granted_at     datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_parent  (parent_id),
            KEY idx_student (student_id)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_certificates (
            id         bigint(20)  NOT NULL AUTO_INCREMENT,
            user_id    bigint(20)  NOT NULL,
            level_key  varchar(50) NOT NULL,
            title      varchar(255) NOT NULL,
            serial     varchar(40) NOT NULL,
            issued_at  datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_user (user_id),
            UNIQUE KEY uniq_user_level (user_id, level_key)
        ) $charset;" );

        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_payments (
            id           bigint(20)  NOT NULL AUTO_INCREMENT,
            user_id      bigint(20)  NOT NULL,
            amount_money bigint(20)  NOT NULL DEFAULT 0,
            currency     varchar(10) NOT NULL DEFAULT 'IRT',
            credit_equiv bigint(20)  NOT NULL DEFAULT 0,
            method       varchar(30) NOT NULL DEFAULT 'manual',
            status       varchar(20) NOT NULL DEFAULT 'pending',
            ref_code     varchar(60) DEFAULT NULL,
            created_at   datetime    DEFAULT NULL,
            confirmed_at datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_user (user_id),
            KEY idx_status (status)
        ) $charset;" );

$row = $wpdb->get_results( "SHOW COLUMNS FROM {$wpdb->prefix}stp_rooms LIKE 'organization_id'" );
        if ( empty( $row ) ) {
            $wpdb->query( "ALTER TABLE {$wpdb->prefix}stp_rooms ADD organization_id bigint(20) DEFAULT 0;" );
        }

        $row = $wpdb->get_results( "SHOW COLUMNS FROM {$wpdb->prefix}stp_enrollments LIKE 'organization_id'" );
        if ( empty( $row ) ) {
            $wpdb->query( "ALTER TABLE {$wpdb->prefix}stp_enrollments ADD organization_id bigint(20) DEFAULT 0;" );
        }

        /* ── Course Factory Core: قرارداد درآمد و دفتر مالی بازارگاه ── */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_revenue_policies (
            id          bigint(20) NOT NULL AUTO_INCREMENT,
            course_id   bigint(20) NOT NULL,
            version     int(11) NOT NULL DEFAULT 1,
            price       bigint(20) NOT NULL DEFAULT 0,
            currency    varchar(10) NOT NULL DEFAULT 'credit',
            status      varchar(20) NOT NULL DEFAULT 'draft',
            created_by  bigint(20) NOT NULL DEFAULT 0,
            approved_by bigint(20) NOT NULL DEFAULT 0,
            created_at  datetime DEFAULT NULL,
            approved_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY course_version (course_id, version),
            KEY idx_course_status (course_id, status)
        ) $charset;" );
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_revenue_policy_lines (
            id               bigint(20) NOT NULL AUTO_INCREMENT,
            policy_id        bigint(20) NOT NULL,
            beneficiary_type varchar(30) NOT NULL,
            beneficiary_id   bigint(20) NOT NULL DEFAULT 0,
            percent_bps      int(11) NOT NULL DEFAULT 0,
            fixed_amount     bigint(20) NOT NULL DEFAULT 0,
            created_at       datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY policy_beneficiary (policy_id, beneficiary_type, beneficiary_id),
            KEY idx_policy (policy_id),
            KEY idx_beneficiary (beneficiary_type, beneficiary_id)
        ) $charset;" );
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_marketplace_sales (
            id           bigint(20) NOT NULL AUTO_INCREMENT,
            sale_key     varchar(80) NOT NULL,
            buyer_id     bigint(20) NOT NULL DEFAULT 0,
            course_id    bigint(20) NOT NULL,
            policy_id    bigint(20) NOT NULL DEFAULT 0,
            gross_amount bigint(20) NOT NULL DEFAULT 0,
            currency     varchar(10) NOT NULL DEFAULT 'credit',
            status       varchar(20) NOT NULL DEFAULT 'pending',
            payment_id   bigint(20) NOT NULL DEFAULT 0,
            created_at   datetime DEFAULT NULL,
            confirmed_at datetime DEFAULT NULL,
            split_json   longtext,
            PRIMARY KEY (id),
            UNIQUE KEY sale_key (sale_key),
            KEY idx_buyer (buyer_id),
            KEY idx_course_status (course_id, status)
        ) $charset;" );
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_revenue_allocations (
            id               bigint(20) NOT NULL AUTO_INCREMENT,
            sale_id          bigint(20) NOT NULL,
            policy_line_id   bigint(20) NOT NULL,
            beneficiary_type varchar(30) NOT NULL,
            beneficiary_id   bigint(20) NOT NULL DEFAULT 0,
            amount           bigint(20) NOT NULL DEFAULT 0,
            status           varchar(20) NOT NULL DEFAULT 'pending',
            ledger_entry_id  bigint(20) NOT NULL DEFAULT 0,
            created_at       datetime DEFAULT NULL,
            settled_at       datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY sale_line (sale_id, policy_line_id),
            KEY idx_beneficiary_status (beneficiary_id, status),
            KEY idx_sale (sale_id)
        ) $charset;" );
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_financial_transactions (
            id               bigint(20) NOT NULL AUTO_INCREMENT,
            transaction_key  varchar(100) NOT NULL,
            transaction_type varchar(30) NOT NULL,
            user_id          bigint(20) NOT NULL DEFAULT 0,
            course_id        bigint(20) NOT NULL DEFAULT 0,
            sale_id          bigint(20) NOT NULL DEFAULT 0,
            amount           bigint(20) NOT NULL DEFAULT 0,
            currency         varchar(10) NOT NULL DEFAULT 'credit',
            direction        varchar(10) NOT NULL DEFAULT 'credit',
            status           varchar(20) NOT NULL DEFAULT 'posted',
            metadata         longtext,
            created_at       datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY transaction_key (transaction_key),
            KEY idx_user_type (user_id, transaction_type),
            KEY idx_sale (sale_id),
            KEY idx_course (course_id)
        ) $charset;" );
    }

    /** مهارت پایهٔ vertical slice؛ قابل تکرار و بدون ایجاد رکورد تکراری. */
    public static function ensure_vertical_slice_skill(): int {
        global $wpdb;
        $table = $wpdb->prefix . 'stp_skills';
        $slug  = 'gratitude-kindness-to-parents';
        $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug=%s LIMIT 1", $slug ) );
        if ( $id ) return $id;
        $wpdb->insert( $table, [
            'title'       => 'قدردانی و احسان به والدین',
            'slug'        => $slug,
            'hashtag'     => '#قدردانی_و_احسان',
            'description' => 'تمرین دیدن زحمت والدین، تشکر آگاهانه و یک اقدام کوچک و امن در خانه برای گروه سنی ۱۰ تا ۱۲ سال.',
            'is_active'   => 1,
            'created_by'  => get_current_user_id(),
            'created_at'  => current_time( 'mysql' ),
            'updated_at'  => current_time( 'mysql' ),
        ] );
        return (int) $wpdb->insert_id;
    }

    public static function schema_ready(): bool {
        global $wpdb;
        foreach ( [ 'stp_skills', 'stp_courses', 'stp_lessons', 'stp_lesson_revisions', 'stp_enrollments', 'stp_lesson_progress', 'stp_audit_events', 'stp_performance_metrics', 'stp_consult_chat_messages', 'stp_game_packages', 'stp_game_pledges' ] as $table ) {
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $table ) ) !== $wpdb->prefix . $table ) return false;
        }
        return true;
    }

    /** DB 37: transfer legacy coach replies, and re-open unaccepted offers without charging. */
    private static function migrate_consultations_37(): void {
        global $wpdb;
        $consult = $wpdb->prefix . 'stp_consultations';
        $chat = $wpdb->prefix . 'stp_consult_chat_messages';
        $legacy_note = 'پیشنهاد قدیمی فاقد پذیرش والد و زمان جلسه بود؛ برای جلوگیری از کسر اعتبار، دوباره برای توافق ارسال شود.';
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$chat} (consult_id,sender_id,body,created_at)
             SELECT c.id,0,%s,COALESCE(c.updated_at,NOW()) FROM {$consult} c
             LEFT JOIN {$chat} m ON m.consult_id=c.id AND m.sender_id=0 AND m.body=%s
             WHERE c.status='awaiting_admin' AND (c.scheduled_at IS NULL OR c.offer_by='') AND m.id IS NULL",
            $legacy_note, $legacy_note
        ) );
        $wpdb->query( "UPDATE {$consult} SET status='pending',price=0,scheduled_at=NULL,offer_by='' WHERE status='awaiting_admin' AND (scheduled_at IS NULL OR offer_by='')" );
        $wpdb->query(
            "INSERT INTO {$chat} (consult_id,sender_id,body,created_at)
             SELECT c.id,c.coach_id,c.coach_response,COALESCE(c.updated_at,NOW()) FROM {$consult} c
             LEFT JOIN {$chat} m ON m.consult_id=c.id AND m.sender_id=c.coach_id AND m.body=c.coach_response
             WHERE c.coach_response IS NOT NULL AND c.coach_response<>'' AND m.id IS NULL"
        );
    }

    public static function register_roles(): void {

        add_role( 'stp_student', 'دانش‌آموز', [
            'read'                  => true,
            'stp_play_content'      => true,
            'stp_submit_attempt'    => true,
            'stp_view_own_progress' => true,
        ]);

        add_role( 'stp_parent', 'والدین', [
            'read'                   => true,
            'stp_view_child_progress'=> true,
            'stp_approve_child'      => true,
        ]);

        add_role( 'stp_coach', 'مربی', [
            'read'                   => true,
            'stp_view_all_attempts'  => true,
            'stp_approve_attempt'    => true,
            'stp_view_reports'       => true,
            'stp_manage_room'        => true,
            'stp_link_family'        => true,   // اتصال والد↔فرزند و ارتقا به والد
        ]);

        add_role( 'stp_creator', 'تولیدکننده محتوا', [
            'read'                   => true,
            'stp_manage_skills'      => true,
            'stp_manage_contents'    => true,
            'stp_manage_methods'     => true,
        ]);

        add_role( 'stp_validator', 'ناظر (تأییدکننده صحت دینی)', [
            'read'                   => true,
            'stp_validate_content'   => true,
            'stp_view_reports'       => true,
        ]);

        // توجه: تعریف stp_admin عمداً دست‌نخورده مانده است. اگر آن را به
        // array_fill_keys( self::ALL_CAPS ) تغییر دهیم، پنج capability دانش‌آموزی/والدی
        // (stp_play_content, stp_submit_attempt, stp_view_own_progress,
        // stp_view_child_progress, stp_approve_child) هم به این نقش داده می‌شود —
        // که گسترش اختیارات است و باید آگاهانه تصمیم گرفته شود، نه ضمنی.
        add_role( 'stp_admin', 'مدیر شجره طیبه', [
            'read'                   => true,
            'stp_manage_skills'      => true,
            'stp_manage_contents'    => true,
            'stp_manage_methods'     => true,
            'stp_view_all_attempts'  => true,
            'stp_approve_attempt'    => true,
            'stp_view_reports'       => true,
            'stp_manage_room'        => true,
            'stp_validate_content'   => true,
            'stp_link_family'        => true,
            'manage_stp_users'       => true,
        ]);

        // add_role() does not update an already-existing role.  Staging sites
        // often keep demo roles across plugin upgrades, so explicitly repair
        // capabilities here; otherwise Validator can receive a 403 forever.
        //
        // administrator هم عمداً در همین حلقه ترمیم می‌شود: نقش administrator
        // capabilityهای سفارشی stp_* را به‌طور پیش‌فرض ندارد و اگر ترمیم فقط روی
        // admin_init انجام شود، تا اجرای آن هوک، مدیر کل به کارخانه دسترسی ندارد.
        //
        // ⚠️ این ثابت تنها منبع حقیقتِ «نقش ← capability» است. هم
        // register_roles() هنگام فعال‌سازی از آن می‌خواند و هم حلقهٔ ترمیمِ
        // admin_init در shajareh-tayyebah.php. دلیل استخراج (COACH-006): پیش‌تر
        // این فهرست متغیر محلی بود و حلقهٔ admin_init فقط دو نقش را دستی ترمیم
        // می‌کرد؛ نتیجه آنکه نقشی مثل stp_coach روی نصب‌های موجود هرگز
        // capability تازه نمی‌گرفت. اگر نقشی اضافه شد، فقط همین‌جا اضافه کنید.
        foreach ( self::ROLE_CAPS as $role_name => $caps ) {
            $role = get_role( $role_name );
            if ( ! $role ) continue;
            foreach ( $caps as $cap ) $role->add_cap( $cap );
        }
    }

    /**
     * منبع حقیقتِ نگاشت «نام نقش ← فهرست capability».
     *
     * ⚠️ چرا ثابت و نه متغیر محلی: ترمیم باید در دو مسیر اجرا شود — هنگام
     * فعال‌سازی (register_roles) و روی هر درخواست پیشخوان (admin_init در فایل
     * اصلی). اگر دو نسخه داشته باشند، حتماً واگرا می‌شوند و باگی مثل COACH-006
     * برمی‌گردد. این ثابت جای Reflection شکننده را می‌گیرد؛ عمداً عمومی است.
     *
     * ترتیب کلیدها: administrator اول، سپس نقش‌های سفارشی به همان ترتیبی که
     * در register_roles() ساخته می‌شوند.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_CAPS = [
        'administrator' => self::ALL_CAPS,
        // stp_admin دقیقاً همان ده capability قبلی را نگه می‌دارد (بدون پنج
        // capability دانش‌آموز/والد) تا رفتار این نقش تغییر نکند.
        // ⚠️ این را به array_fill_keys( self::ALL_CAPS ) تغییر ندهید: آن کار
        // پنج capability دانش‌آموزی/والدی (stp_play_content, stp_submit_attempt,
        // stp_view_own_progress, stp_view_child_progress, stp_approve_child) را
        // هم به این نقش می‌دهد که گسترش اختیارات است و باید آگاهانه تصمیم
        // گرفته شود، نه ضمنی.
        'stp_admin'     => [ 'stp_manage_skills', 'stp_manage_contents', 'stp_manage_methods', 'stp_view_all_attempts', 'stp_approve_attempt', 'stp_view_reports', 'stp_manage_room', 'stp_validate_content', 'stp_link_family', 'manage_stp_users' ],
        'stp_validator' => [ 'stp_validate_content', 'stp_view_reports' ],
        'stp_creator'   => [ 'stp_manage_skills', 'stp_manage_contents', 'stp_manage_methods' ],
        'stp_coach'     => [ 'stp_view_all_attempts', 'stp_approve_attempt', 'stp_view_reports', 'stp_manage_room', 'stp_link_family' ],
        'stp_parent'    => [ 'stp_view_child_progress', 'stp_approve_child' ],
        'stp_student'   => [ 'stp_play_content', 'stp_submit_attempt', 'stp_view_own_progress' ],
    ];

    // ────────────────────────────────────────────────────────────────
    // ۳. صفحات پیش‌فرض
    // ────────────────────────────────────────────────────────────────

    public static function create_default_pages(): void {
        $pages = [
            [
                'slug'    => 'stp-student',
                'title'   => 'داشبورد دانش‌آموز',
                'content' => '[stp_app]',
                'option'  => 'stp_student_page_id',
            ],
            [
                'slug'    => 'stp-parent',
                'title'   => 'داشبورد والدین',
                'content' => '[stp_parent_dashboard]',
                'option'  => 'stp_parent_page_id',
            ],
            [
                'slug'    => 'stp-join',
                'title'   => 'ورود به جلسه',
                'content' => '[stp_join_session]',
                'option'  => 'stp_join_page_id',
            ],
            [
                'slug'    => 'stp-idea-bank',
                'title'   => 'بانک ایده',
                'content' => '[stp_monthly_winner]' . "\n\n" . '[stp_idea_bank]',
                'option'  => 'stp_idea_bank_page_id',
            ],
        ];

        foreach ( $pages as $p ) {
            /* اگر صفحه از قبل وجود دارد (از طریقِ گزینه)، دوباره نساز */
            $existing = get_option( $p['option'] );
            if ( $existing && get_post($existing) ) continue;

            /* لایه‌ی دوم: حتی اگر گزینه پاک شده بود (مثلاً بعد از حذفِ کاملِ افزونه)،
               با جست‌وجوی اسلاگ از ساختِ صفحه‌ی تکراری جلوگیری کن */
            $by_slug = get_page_by_path( $p['slug'], OBJECT, 'page' );
            if ( $by_slug ) {
                update_option( $p['option'], $by_slug->ID );
                continue;
            }

            $page_id = wp_insert_post([
                'post_title'   => $p['title'],
                'post_name'    => $p['slug'],
                'post_content' => $p['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_author'  => 1,
            ]);

            if ( $page_id && ! is_wp_error($page_id) ) {
                update_option( $p['option'], $page_id );
            }
        }
    }

    // ────────────────────────────────────────────────────────────────
    // ۴. تنظیمات پیش‌فرض
    // ────────────────────────────────────────────────────────────────

    public static function set_default_options(): void {
        $defaults = [
            'stp_db_version'      => STP_DB_VERSION,
            'stp_jitsi_domain'    => 'meet.jit.si',
            'stp_video_provider'  => 'jitsi_public',
            'stp_sms_enabled'     => '0',
            'stp_notify_coach'    => '1',
            'stp_notify_parent'   => '1',
            'stp_notify_student'  => '1',
            'stp_pace_lock'       => '1',
            'stp_media_gc_days'   => '30',
            'stp_badge_shift_week'=> '8',
        ];
        foreach ( $defaults as $key => $value ) {
            add_option( $key, $value );
        }
    }
}
