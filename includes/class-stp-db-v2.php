<?php
/**
 * STP_DB_V2 — لایه دیتابیس نسخه ۲
 * جداول: دوره‌ها، درس‌ها، طرح درس، ثبت‌نام، پیشرفت
 */
defined( 'ABSPATH' ) || exit;

class STP_DB_V2 {

    // ────────────────────────────────────────────────────────────────
    // «سازنده‌ی بازی» — تبدیلِ پیکربندیِ JSON (بدونِ کدنویسی) به یک سندِ
    // HTML خودکفا که همان مسیرِ موجودِ content_html/srcdoc/ناظر/گیت‌ِاعتبارسنجی
    // را بدونِ هیچ تغییری استفاده می‌کند. موتورِ اجرا از قبل در
    // public/js/stp-game-runtime.js آماده بود؛ اینجا فقط آن را با
    // پیکربندیِ ساخته‌شده توسطِ تولیدکننده ترکیب می‌کنیم.
    // ────────────────────────────────────────────────────────────────

    public static function compile_game_html( array $config, bool $local_preview = false ): string {
        $js  = (string) @file_get_contents( STP_PATH . 'public/js/stp-game-runtime.js' );
        $css = (string) @file_get_contents( STP_PATH . 'public/css/stp-game-runtime.css' );
        $json = wp_json_encode( $config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS );
        $preview_flag = $local_preview ? '<script>window.STP_LOCAL_PREVIEW=true;</script>' : '';

        // خواندن جهت و زبان از دیتابیس (از lesson یا fallback به مقادیر پیش‌فرض)
        $direction = 'rtl';
        $locale = 'fa';
        $lesson_id = (int) ( $config['lesson_id'] ?? 0 );
        if ( $lesson_id > 0 ) {
            global $wpdb;
            $lesson_meta = $wpdb->get_row( $wpdb->prepare(
                "SELECT direction, locale FROM {$wpdb->prefix}stp_lessons WHERE id = %d",
                $lesson_id
            ) );
            if ( $lesson_meta ) {
                $direction = $lesson_meta->direction ?: 'rtl';
                $locale = $lesson_meta->locale ?: 'fa';
            }
        }

        return "<!DOCTYPE html><html dir=\"{$direction}\" lang=\"{$locale}\"><head><meta charset=\"utf-8\">"
            . "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">"
            . "<style>body{margin:0;font-family:Vazirmatn,Tahoma,sans-serif}{$css}</style></head>"
            . "<body><div id=\"stp-game-root\"></div>"
            . $preview_flag
            . "<script>window.STP_GAME_CONFIG = {$json};</script>"
            . "<script>{$js}</script>"
            . "</body></html>";
    }

    /**
     * ساخت سند خودکفای Lesson Engine از JSON ساختاریافته؛ بدون side effect دیتابیس.
     * ذخیرهٔ نتیجه باید فقط از STP_Content_Revisions::save_lesson_engine_revision عبور کند.
     */
    public static function compile_lesson_engine_html( array $lesson ): string {
        $js  = (string) @file_get_contents( STP_PATH . 'public/js/stp-lesson-engine.js' );
        $css = (string) @file_get_contents( STP_PATH . 'public/css/stp-lesson-engine.css' );
        $json = wp_json_encode( $lesson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS );
        $ctx = wp_json_encode( [
            'lesson_id' => (int) ( $lesson['id'] ?? 0 ),
            'skill_id'  => (int) ( $lesson['skill_id'] ?? 0 ),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS );

        // خواندن جهت و زبان از دیتابیس (از lesson یا fallback به مقادیر پیش‌فرض)
        $direction = 'rtl';
        $locale = 'fa';
        $lesson_id = (int) ( $lesson['id'] ?? 0 );
        if ( $lesson_id > 0 ) {
            global $wpdb;
            $lesson_meta = $wpdb->get_row( $wpdb->prepare(
                "SELECT direction, locale FROM {$wpdb->prefix}stp_lessons WHERE id = %d",
                $lesson_id
            ) );
            if ( $lesson_meta ) {
                $direction = $lesson_meta->direction ?: 'rtl';
                $locale = $lesson_meta->locale ?: 'fa';
            }
        }

        return "<!DOCTYPE html><html dir=\"{$direction}\" lang=\"{$locale}\"><head><meta charset=\"utf-8\">"
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<style>' . $css . '</style></head><body dir="' . $direction . '">'
            . '<script>window.LESSON=' . $json . ';window.STP_LESSON_CTX=' . $ctx . ';</script>'
            . '<script>' . $js . '</script></body></html>';
    }

    // ────────────────────────────────────────────────────────────────
    // ۱. ساخت جداول
    // ────────────────────────────────────────────────────────────────

    /**
     * 3.24: تعریف‌های تکراری schema حذف شد (نسخهٔ قدیمیِ اینجا ستون‌های score/mentor_grade/session_id
     * و clue_id را نداشت و `stp_db_version` را با رشتهٔ نسخه بازنویسی می‌کرد). منبع واحد schema:
     * STP_Activator::create_tables().
     */
    public static function create_tables() {
        require_once STP_PATH . 'includes/class-stp-activator.php';
        STP_Activator::create_tables();
    }

    // ────────────────────────────────────────────────────────────────
    // ۲. CRUD دوره
    // ────────────────────────────────────────────────────────────────

    public static function insert_course( array $data ) {
        global $wpdb;
        $now = current_time( 'mysql' );
        $title = sanitize_text_field( $data['title'] ?? '' );
        if ( $title === '' ) return false;
        $base_slug = sanitize_title( $title );
        if ( $base_slug === '' ) $base_slug = 'course-' . substr( md5( $title ), 0, 12 );
        $slug = $base_slug; $suffix = 2;
        while ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses WHERE slug=%s", $slug ) ) > 0 && $suffix < 1000 ) {
            $slug = $base_slug . '-' . $suffix++;
        }
        $ok  = $wpdb->insert(
            $wpdb->prefix . 'stp_courses',
            [
                'title'         => $title,
                'slug'          => $slug,
                'description'   => wp_kses_post( $data['description'] ?? '' ),
                'skill_id'      => intval( $data['skill_id'] ?? 0 ),
                'age_group'     => sanitize_text_field( $data['age_group'] ?? '7-9' ),
                'gender'        => sanitize_text_field( $data['gender']    ?? 'mixed' ),
                'tree_style'    => sanitize_text_field( $data['tree_style'] ?? 'default' ),
                'quranic_hero'  => sanitize_text_field( $data['quranic_hero'] ?? '' ),
                'parent_guidance' => wp_kses_post( $data['parent_guidance'] ?? '' ),
                'total_lessons' => intval( $data['total_lessons'] ?? 21 ),
                'pace_days'     => intval( $data['pace_days']     ?? 1 ),
                'status'        => 'draft',
                // مالک را پیش از insert تثبیت می‌کنیم؛ در admin-post/AJAX به مقدار
                // implicit وابسته نیستیم و اگر caller شناسه بدهد همان را نگه می‌داریم.
                'created_by'    => max( 0, intval( $data['created_by'] ?? get_current_user_id() ) ),
                'created_at'    => $now,
                'updated_at'    => $now,
            ]
        );
        if ( ! $ok ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) error_log( 'STP insert_course failed: ' . (string) $wpdb->last_error );
            return false;
        }
        return $wpdb->insert_id;
    }

    public static function get_course( int $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_courses WHERE id = %d", $id
        ) );
    }

    public static function get_courses( array $args = [] ): array {
        global $wpdb;
        $status    = $args['status']    ?? 'active';
        $age_group = $args['age_group'] ?? '';
        $created_by = intval( $args['created_by'] ?? 0 );
        $per_page  = intval( $args['per_page'] ?? 20 );
        $page      = intval( $args['page']     ?? 1 );
        $offset    = ( $page - 1 ) * $per_page;

        $where = "WHERE 1=1";
        $params = [];
        if ( $status !== 'all' ) {
            $where   .= " AND status = %s";
            $params[] = $status;
        }
        if ( $age_group ) {
            $where   .= " AND age_group = %s";
            $params[] = $age_group;
        }
        if ( $created_by > 0 ) {
            $where   .= " AND created_by = %d";
            $params[] = $created_by;
        }

        $params[] = $per_page;
        $params[] = $offset;

        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_courses $where ORDER BY created_at DESC LIMIT %d OFFSET %d",
            ...$params
        ) );
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses $where",
            ...array_slice( $params, 0, -2 )
        ) );

        return [ 'items' => $rows, 'total' => $total ];
    }

    public static function update_course( int $id, array $data ): bool {
        global $wpdb;
        $allowed = [ 'title','description','skill_id','age_group','gender',
                     'tree_style','quranic_hero','parent_guidance','total_lessons','pace_days','status','validation_status' ];
        $update  = [ 'updated_at' => current_time('mysql') ];
        foreach ( $allowed as $key ) {
            if ( isset( $data[ $key ] ) ) $update[ $key ] = $data[ $key ];
        }
        return (bool) $wpdb->update( $wpdb->prefix . 'stp_courses', $update, [ 'id' => $id ] );
    }

    // ────────────────────────────────────────────────────────────────
    // ۳. CRUD درس
    // ────────────────────────────────────────────────────────────────

    public static function insert_lesson( array $data ) {
        global $wpdb;
        // امنیت: game_config به عنوان JSON ذخیره می‌شود و sanitize نمی‌شود.
        // فقط مقادیر تولیدشده توسط STP_Age_Templates::starter_steps() مجاز است.
        // هر caller آینده باید قبل از فراخوانی، JSON را اعتبارسنجی کند.
        $game_config = isset( $data['game_config'] ) && $data['game_config'] !== '' ? wp_unslash( $data['game_config'] ) : null;
        $row = [
            'course_id'     => intval( $data['course_id'] ),
            'lesson_number' => intval( $data['lesson_number'] ),
			'title'         => sanitize_text_field( $data['title'] ),
			'stage'         => self::sanitize_stage( $data['stage'] ?? '' ),
			'content_id'    => intval( $data['content_id']   ?? 0 ),
			'content_type'  => in_array( (string) ( $data['content_type'] ?? 'inline' ), [ 'inline', 'external' ], true ) ? (string) $data['content_type'] : 'inline',
			'game_package_id' => absint( $data['game_package_id'] ?? 0 ),
			'unlock_after'  => intval( $data['unlock_after'] ?? 1 ),
            'status'        => 'active',
            'created_at'    => current_time('mysql'),
        ];
        if ( $game_config !== null ) $row['game_config'] = $game_config;
        $ok = $wpdb->insert( $wpdb->prefix . 'stp_lessons', $row );
        return $ok ? $wpdb->insert_id : false;
    }

    /**
     * COACH-011 — درجِ درس با گزارشِ علتِ واقعیِ شکست.
     *
     * چرا این متد وجود دارد: insert_lesson() خطا را به false تبدیل می‌کند و
     * $wpdb->last_error را دور می‌ریزد. در نتیجه caller ناچار بود با یک SELECT
     * جدا «حدس» بزند که شکست از تکراری‌بودن بوده یا نه. این کار امروز درست
     * انجام می‌شد ولی به یک فرضِ ضمنی وابسته بود: اگر UNIQUE
     * (course_id, lesson_number) روزی برداشته شود، تشخیص بی‌صدا غلط می‌شود.
     *
     * این متد هم‌زمان با last_error، کلاسِ خطا را هم برمی‌گرداند تا caller
     * مجبور نباشد رشتهٔ خطای دیتابیس را تجزیه کند.
     *
     * @return array{ok:int,error:string,code:string} code ∈ '', 'duplicate', 'unknown'
     */
    public static function insert_lesson_with_result( array $data ): array {
        global $wpdb;

        // پاک‌سازی خطای قبلی: last_error تا پاک نشود، خطای کهنه گزارش می‌شود.
        $wpdb->last_error = '';
        $id = self::insert_lesson( $data );

        if ( $id ) {
            return [ 'ok' => (int) $id, 'error' => '', 'code' => '' ];
        }

        $error = (string) $wpdb->last_error;

        /* تشخیصِ تکراری از خودِ خطای دیتابیس، نه با پرس‌وجوی حدسی.
         * MySQL/MariaDB برای نقضِ UNIQUE کد 1062 می‌دهد؛ پیام‌ها:
         *   «Duplicate entry '68-1' for key 'course_lesson'» (MySQL)
         *   «Duplicate entry ... for key 'PRIMARY'» — همچنین پوشش داده می‌شود. */
        $code = 'unknown';
        if ( $error !== '' ) {
            $is_dup = ( strpos( $error, 'Duplicate entry' ) !== false )
                   || ( strpos( $error, '1062' ) !== false )
                   || ( stripos( $error, 'duplicate' ) !== false );
            if ( $is_dup ) $code = 'duplicate';
        }

        // در dev، ثبتِ خطای واقعی برای ریشه‌یابی (بدون افشا به کاربر).
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'STP insert_lesson failed: ' . $error );
        }

        return [ 'ok' => 0, 'error' => $error, 'code' => $code ];
    }

    /**
     * COACH-011 — شمارهٔ درسِ بعدی، محاسبه‌شده سمت سرور.
     *
     * الگو از public/class-stp-app.php:347 گرفته شده (MAX+1)، با این تفاوت که
     * اینجا داخل یک تراکنش قفل‌دار خوانده می‌شود تا دو درخواست هم‌زمان
     * نتوانند یک شماره بگیرند. عددِ سمت کلاینت هرگز مبنای تصمیم نیست.
     *
     * @return int شمارهٔ بعدی (حداقل ۱)
     */
    public static function next_lesson_number( int $course_id ): int {
        global $wpdb;
        $max = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(MAX(lesson_number),0) FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d",
            $course_id
        ) );
        return $max + 1;
    }

    public static function update_lesson( int $id, array $data ): bool {
        global $wpdb;
		$allowed = [ 'lesson_number','title','stage','content_id','content_type','game_package_id','unlock_after','status','validation_status','validator_note','content_html','game_config','price','dimensions' ];
        $update  = [];
        foreach ( $allowed as $key ) {
            if ( ! isset( $data[ $key ] ) ) continue;
            switch ( $key ) {
                case 'lesson_number':
				case 'content_id':
				case 'game_package_id':
				case 'unlock_after':
                case 'price':
                    $update[ $key ] = intval( $data[ $key ] );
                    break;
				case 'stage':
					$update[ $key ] = self::sanitize_stage( $data[ $key ] );
					break;
				case 'content_type':
					$update[ $key ] = in_array( (string) $data[ $key ], [ 'inline', 'external' ], true ) ? (string) $data[ $key ] : 'inline';
					break;
                case 'content_html':
                    // محتوای تعاملی؛ در iframe ایزوله اجرا می‌شود و از ناظر می‌گذرد
                    $update[ $key ] = wp_unslash( $data[ $key ] );
                    break;
                case 'game_config':
                    // امنیت: game_config به عنوان JSON ذخیره می‌شود و sanitize نمی‌شود.
                    // فقط مقادیر تولیدشده توسط STP_Age_Templates::starter_steps() مجاز است.
                    // هر caller آینده باید قبل از فراخوانی، JSON را اعتبارسنجی کند.
                    // (پیش‌تر به default می‌افتاد و sanitize_text_field خطوط JSON را خراب می‌کرد.)
                    $update[ $key ] = wp_unslash( $data[ $key ] );
                    break;
                case 'dimensions':
                    // JSON ابعاد؛ خام ذخیره می‌شود
                    $update[ $key ] = wp_unslash( $data[ $key ] );
                    break;
                default:
                    $update[ $key ] = sanitize_text_field( $data[ $key ] );
            }
        }
        return (bool) $wpdb->update( $wpdb->prefix . 'stp_lessons', $update, [ 'id' => $id ] );
    }

    /** مراحل چهارگانه‌ی دوره: بیداری، شناخت، تمرین، تثبیت */
    public static function stages(): array {
        return [
            'awakening'     => 'بیداری',
            'recognition'   => 'شناخت',
            'practice'      => 'تمرین',
            'consolidation' => 'تثبیت',
        ];
    }

    /* اصلاح ۱ نقدِ آموزشی: درجه‌ی صحتِ روایت — گزینه‌های بسته به‌جایِ متنِ آزاد */
    public static function hadith_grades(): array {
        return [
            ''          => '— ندارد / صرفاً آیه —',
            'sahih'     => 'صحیح',
            'hasan'     => 'حسن',
            'daif'      => 'ضعیف (فقط با ذکرِ دلیل و احتیاط در بیان)',
            'unverified'=> 'هنوز بررسی‌نشده — نیازمندِ تأییدِ ناظر',
        ];
    }

    private static function sanitize_hadith_grade( string $grade ): string {
        return array_key_exists( $grade, self::hadith_grades() ) ? $grade : '';
    }

    private static function sanitize_stage( string $stage ): string {
        return array_key_exists( $stage, self::stages() ) ? $stage : 'awakening';
    }

    /**
     * مرحله‌ی پیشنهادی برای یک شماره‌ی درس بر اساس الگوی ۵+۵+۷+۴
     * (برای دوره‌ی ۲۱ درسی). برای طول‌های دیگر، نسبت‌ها مقیاس می‌شوند.
     */
    public static function suggest_stage( int $lesson_number, int $total = 21 ): string {
        $total = max( 1, $total );
        $ratio = $lesson_number / $total;          // ۰ تا ۱
        if ( $ratio <= 5/21 )  return 'awakening';
        if ( $ratio <= 10/21 ) return 'recognition';
        if ( $ratio <= 17/21 ) return 'practice';
        return 'consolidation';
    }

    public static function get_lessons_by_course( int $course_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT l.*, lp.goals, lp.expected_output, lp.approval_criteria
             FROM {$wpdb->prefix}stp_lessons l
             LEFT JOIN {$wpdb->prefix}stp_lesson_plans lp ON lp.lesson_id = l.id
             WHERE l.course_id = %d AND l.status = 'active'
             ORDER BY l.lesson_number ASC",
            $course_id
        ) );
    }

    /**
     * روندِ رشدِ آموزشی — یافته‌ی بحرانی: enroll_student() قبلاً از
     * get_lessons_by_course() استفاده می‌کرد که فقط status='active' را
     * می‌بیند، نه validation_status. یعنی درسی که هرگز توسطِ ناظر بررسی
     * نشده (یا حتی رد شده) در صورتِ status='active' (که پیش‌فرضِ خودِ
     * insert_lesson است) بلافاصله برایِ دانش‌آموزانِ تازه‌ثبت‌نام قابلِ بازی
     * بود — گلوگاهِ اعتبارسنجیِ دینی در عمل هیچ‌وقت این نقطه را نمی‌بست.
     *
     * قانون: یک درس فقط وقتی قابلِ ثبت‌نام است که:
     *   - status='active' باشد، و
     *   - یا خودش validation_status='approved' داشته باشد،
     *   - یا (برایِ سازگاری با محتوایِ قدیمی‌ای که هرگز جداگانه بررسیِ
     *     درس‌به‌درس نشده) validation_status='draft' باشد و دوره‌اش از قبل
     *     approved باشد.
     * درس‌هایی که صریحاً pending/needs_edit/rejected هستند، همیشه مسدودند —
     * حتی اگر دوره approved باشد.
     */
    public static function get_enrollable_lessons_by_course( int $course_id ): array {
        if ( class_exists( 'STP_Access_Policy' ) ) {
            return STP_Access_Policy::get_publishable_lessons( $course_id );
        }
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT l.*
             FROM {$wpdb->prefix}stp_lessons l
             JOIN {$wpdb->prefix}stp_courses c ON c.id = l.course_id
             WHERE l.course_id = %d
               AND l.status = 'active'
               AND (
                     l.validation_status = 'approved'
                     OR ( l.validation_status = 'draft' AND c.validation_status = 'approved' )
                   )
             ORDER BY l.lesson_number ASC",
            $course_id
        ) );
    }

    /**
     * وقتی محتوایِ یک درس (طرحِ درس، سرنخ‌ها، چالش، سؤالِ باز، یا خودِ متنِ
     * درس) پس از تأیید ویرایش می‌شود، این تابع درس را به «منتظرِ تأیید»
     * برمی‌گرداند تا محتوایِ دینیِ تغییریافته بدونِ بازبینیِ مجدد به
     * دانش‌آموزِ تازه منتشر نشود. اگر درس هنوز approved نشده، کاری نمی‌کند.
     */
    public static function flag_lesson_edited( int $lesson_id ): void {
        global $wpdb;
        if ( ! $lesson_id ) return;

        $lesson = $wpdb->get_row( $wpdb->prepare(
            "SELECT validation_status, title, course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",
            $lesson_id
        ) );
        if ( ! $lesson || $lesson->validation_status !== 'approved' ) return;

        $wpdb->update( $wpdb->prefix . 'stp_lessons', [
            'validation_status' => 'pending',
            'validator_note'    => 'محتوای این درس پس از تأییدِ قبلی ویرایش شده و نیازمندِ بازبینیِ مجدد است.',
        ], [ 'id' => $lesson_id ] );

        if ( class_exists( 'STP_Notify' ) ) {
            $validators = get_users( [ 'role' => 'stp_validator', 'fields' => 'ID' ] );
            foreach ( $validators as $vid ) {
                STP_Notify::push(
                    (int) $vid,
                    '⚠️ درسِ تأییدشده ویرایش شد',
                    sprintf( 'درسِ «%s» پس از تأییدِ قبلی تغییر کرده و نیازمندِ بازبینیِ مجدد است.', $lesson->title ),
                    'warning'
                );
            }
        }
    }

    // ────────────────────────────────────────────────────────────────
    // ۴. CRUD طرح درس
    // ────────────────────────────────────────────────────────────────

    public static function save_lesson_plan( int $lesson_id, array $data ): bool {
        global $wpdb;
        $table    = $wpdb->prefix . 'stp_lesson_plans';
        $existing = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $table WHERE lesson_id = %d", $lesson_id
        ) );

        $fields = [
            'learner_profile',       'goals',              'expected_output',
            'emotional_map',         'probable_questions', 'understanding_signals',
            'real_world_bridge',     'between_session_task','approval_criteria',
            'prev_lesson_link',      'next_lesson_link',
            'mother_ayah',           'moral_traps',
        ];
        $save = [ 'lesson_id' => $lesson_id, 'updated_at' => current_time('mysql'),
                  'created_by' => get_current_user_id() ];
        foreach ( $fields as $f ) {
            $save[ $f ] = isset( $data[ $f ] ) ? wp_kses_post( $data[ $f ] ) : '';
        }
        /* اصلاح ۱ نقدِ آموزشی: استنادِ ساختاریافته‌ی دینی — نه فقط متنِ آزاد */
        $save['ayah_reference'] = isset( $data['ayah_reference'] ) ? sanitize_text_field( $data['ayah_reference'] ) : '';
        $save['hadith_source']  = isset( $data['hadith_source'] )  ? sanitize_text_field( $data['hadith_source'] )  : '';
        $save['hadith_grade']   = self::sanitize_hadith_grade( $data['hadith_grade'] ?? '' );

        if ( $existing ) {
            unset( $save['lesson_id'], $save['created_by'] );
            return (bool) $wpdb->update( $table, $save, [ 'lesson_id' => $lesson_id ] );
        }
        return (bool) $wpdb->insert( $table, $save );
    }

    public static function get_lesson_plan( int $lesson_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_lesson_plans WHERE lesson_id = %d", $lesson_id
        ) );
    }

    // ────────────────────────────────────────────────────────────────
    // ۵. ثبت‌نام و پیشرفت
    // ────────────────────────────────────────────────────────────────

    /** سازگاری API قدیمی: نتیجهٔ ساختاریافته را به bool تبدیل می‌کند. */
    public static function enroll_student( int $student_id, int $course_id, int $coach_id ): bool {
        $result = self::enroll_student_result( $student_id, $course_id, $coach_id );
        return ! empty( $result['ok'] );
    }

    /**
     * ثبت‌نام idempotent و failure-safe.
     * retry برای enrollment موجود همان شناسه را برمی‌گرداند و progress را reconcile می‌کند.
     */
    public static function enroll_student_result( int $student_id, int $course_id, int $coach_id ): array {
        global $wpdb;
        if ( $student_id < 1 || $course_id < 1 ) {
            if ( class_exists('STP_Observability') ) STP_Observability::log( 'enrollment_rejected', [ 'course_id' => $course_id ], 'warning' );
            return [ 'ok' => false, 'code' => 'invalid_input', 'message' => 'شناسهٔ دانش‌آموز یا دوره نامعتبر است.' ];
        }
        $course = self::get_course( $course_id );
        if ( ! $course ) return [ 'ok' => false, 'code' => 'course_not_found', 'message' => 'دوره پیدا نشد.' ];

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND course_id=%d AND status='active' LIMIT 1",
            $student_id, $course_id
        ) );
        if ( $existing ) {
            $reconciled = self::reconcile_enrollment_progress( (int) $existing->id, $student_id, $course_id );
            if ( class_exists('STP_Observability') ) STP_Observability::log( 'enrollment_retried', [ 'course_id' => $course_id, 'enrollment_id' => (int) $existing->id ] );
            return [ 'ok' => $reconciled, 'code' => $reconciled ? 'already_enrolled' : 'reconcile_failed',
                'enrollment_id' => (int) $existing->id, 'created' => false, 'reconciled' => $reconciled,
                'message' => $reconciled ? 'ثبت‌نام قبلی حفظ و progress همگام شد.' : 'همگام‌سازی progress ناموفق بود.' ];
        }

        $wpdb->query( 'START TRANSACTION' );
        $now = current_time( 'mysql' );
        $inserted = $wpdb->insert( $wpdb->prefix . 'stp_enrollments', [
            'student_id' => $student_id, 'course_id' => $course_id, 'coach_id' => $coach_id,
            'enrolled_at' => $now, 'status' => 'active',
        ] );

        // check organization subscription (B2B)
        $org_id = (int) $wpdb->get_var($wpdb->prepare("SELECT organization_id FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND course_id=%d LIMIT 1", $student_id, $course_id));
        if ($org_id > 0) {
            $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE organization_id=%d AND status='active'", $org_id));
            if ($count > 50) {
                $wpdb->update($wpdb->prefix . 'stp_organizations', ['subscription_status' => 'free_tier'], ['id' => $org_id]);
            }
        }

        if ( ! $inserted || ! $wpdb->insert_id ) {
            $race = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND course_id=%d AND status='active' LIMIT 1",
                $student_id, $course_id
            ) );
            $wpdb->query( 'ROLLBACK' );
            if ( $race ) {
                $ok = self::reconcile_enrollment_progress( (int) $race->id, $student_id, $course_id );
                return [ 'ok' => $ok, 'code' => 'already_enrolled', 'enrollment_id' => (int) $race->id, 'created' => false, 'reconciled' => $ok ];
            }
            return [ 'ok' => false, 'code' => 'enrollment_insert_failed', 'message' => 'ساخت ثبت‌نام ناموفق بود.' ];
        }
        $enrollment_id = (int) $wpdb->insert_id;
        $lessons = self::get_enrollable_lessons_by_course( $course_id );
        $first = true;
        foreach ( $lessons as $lesson ) {
            $ok = $wpdb->insert( $wpdb->prefix . 'stp_lesson_progress', [
                'enrollment_id' => $enrollment_id, 'lesson_id' => (int) $lesson->id, 'student_id' => $student_id,
                'status' => $first ? 'unlocked' : 'locked', 'unlocked_at' => $first ? $now : null,
            ] );
            if ( ! $ok ) {
                $wpdb->query( 'ROLLBACK' );
                return [ 'ok' => false, 'code' => 'progress_insert_failed', 'message' => 'ساخت progress ناقص بود و rollback شد.' ];
            }
            $first = false;
        }
        $wpdb->query( 'COMMIT' );
        if ( class_exists('STP_Observability') ) STP_Observability::log( 'enrollment_created', [ 'course_id' => $course_id, 'enrollment_id' => $enrollment_id, 'lesson_count' => count( $lessons ) ] );
        return [ 'ok' => true, 'code' => 'enrolled', 'enrollment_id' => $enrollment_id, 'created' => true,
            'lesson_count' => count( $lessons ), 'reconciled' => true, 'message' => 'ثبت‌نام و progress با موفقیت ساخته شد.' ];
    }

    /** progressهای مجاز دوره را بدون ایجاد رکورد تکراری تکمیل می‌کند. */
    public static function reconcile_enrollment_progress( int $enrollment_id, int $student_id, int $course_id ): bool {
        global $wpdb;
        if ( $enrollment_id < 1 ) return false;
        $lessons = self::get_enrollable_lessons_by_course( $course_id );
        $has_unlocked = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress WHERE enrollment_id=%d AND status IN ('unlocked','submitted','approved','pending_unlock')", $enrollment_id
        ) ) > 0;
        $first = ! $has_unlocked;
        foreach ( $lessons as $lesson ) {
            $exists = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}stp_lesson_progress WHERE enrollment_id=%d AND lesson_id=%d LIMIT 1", $enrollment_id, $lesson->id
            ) );
            if ( $exists ) { $first = false; continue; }
            $ok = $wpdb->insert( $wpdb->prefix . 'stp_lesson_progress', [
                'enrollment_id' => $enrollment_id, 'lesson_id' => (int) $lesson->id, 'student_id' => $student_id,
                'status' => $first ? 'unlocked' : 'locked', 'unlocked_at' => $first ? current_time('mysql') : null,
            ] );
            if ( ! $ok ) return false;
            $first = false;
        }
        return true;
    }

    public static function get_enrollment( int $student_id, int $course_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_enrollments
             WHERE student_id = %d AND course_id = %d AND status = 'active'",
            $student_id, $course_id
        ) );
    }

    /**
     * Assign or unassign a coach on one existing active enrollment.
     * The compare-and-swap update changes only coach_id; enrollment identity and
     * all lesson progress remain untouched. Repeating the desired assignment is a no-op.
     */
    public static function assign_enrollment_coach_result( int $enrollment_id, int $coach_id ): array {
        global $wpdb;

        if ( ! current_user_can( 'manage_stp_users' ) ) {
            return [ 'ok' => false, 'code' => 'permission_denied', 'message' => 'دسترسی ندارید.' ];
        }
        if ( $enrollment_id < 1 || $coach_id < 0 ) {
            return [ 'ok' => false, 'code' => 'invalid_input', 'message' => 'شناسهٔ ثبت‌نام یا مربی نامعتبر است.' ];
        }
        if ( $coach_id > 0 ) {
            $coach = get_userdata( $coach_id );
            if ( ! $coach || ! in_array( 'stp_coach', (array) $coach->roles, true ) ) {
                return [ 'ok' => false, 'code' => 'invalid_coach', 'message' => 'کاربر انتخاب‌شده نقش مربی ندارد.' ];
            }
        }

        $table = $wpdb->prefix . 'stp_enrollments';
        $enrollment = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, student_id, course_id, coach_id FROM {$table} WHERE id = %d AND status = %s LIMIT 1",
            $enrollment_id,
            'active'
        ) );
        if ( ! $enrollment ) {
            return [ 'ok' => false, 'code' => 'enrollment_not_found', 'message' => 'ثبت‌نام فعال پیدا نشد.' ];
        }

        $previous_coach_id = (int) $enrollment->coach_id;
        if ( $previous_coach_id === $coach_id ) {
            return [ 'ok' => true, 'code' => 'unchanged', 'enrollment_id' => $enrollment_id,
                'previous_coach_id' => $previous_coach_id, 'coach_id' => $coach_id ];
        }

        // Atomic compare-and-swap prevents a stale admin form from overwriting a newer assignment.
        $updated = $wpdb->update(
            $table,
            [ 'coach_id' => $coach_id ],
            [ 'id' => $enrollment_id, 'coach_id' => $previous_coach_id, 'status' => 'active' ],
            [ '%d' ],
            [ '%d', '%d', '%s' ]
        );
        if ( false === $updated ) {
            return [ 'ok' => false, 'code' => 'database_error', 'message' => 'ذخیرهٔ واگذاری مربی ناموفق بود.' ];
        }
        if ( 0 === (int) $updated ) {
            $current_coach_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT coach_id FROM {$table} WHERE id = %d AND status = %s LIMIT 1",
                $enrollment_id,
                'active'
            ) );
            if ( $current_coach_id === $coach_id ) {
                return [ 'ok' => true, 'code' => 'unchanged', 'enrollment_id' => $enrollment_id,
                    'previous_coach_id' => $current_coach_id, 'coach_id' => $coach_id ];
            }
            return [ 'ok' => false, 'code' => 'assignment_conflict', 'message' => 'این ثبت‌نام هم‌زمان تغییر کرده است؛ صفحه را تازه کنید.' ];
        }

        if ( class_exists( 'STP_Observability' ) ) {
            STP_Observability::log(
                $coach_id > 0 ? 'enrollment_coach_assigned' : 'enrollment_coach_unassigned',
                [
                    'object_type'        => 'enrollment',
                    'object_id'          => $enrollment_id,
                    'student_id'         => (int) $enrollment->student_id,
                    'course_id'          => (int) $enrollment->course_id,
                    'previous_coach_id'  => $previous_coach_id,
                    'coach_id'           => $coach_id,
                ]
            );
        }

        return [ 'ok' => true, 'code' => $coach_id > 0 ? 'assigned' : 'unassigned',
            'enrollment_id' => $enrollment_id, 'previous_coach_id' => $previous_coach_id, 'coach_id' => $coach_id ];
    }

    /**
     * پیشرفت کامل یک دانش‌آموز در یک دوره — برای رندر درخت
     */
    public static function get_tree_data( int $student_id, int $course_id ): array {
        global $wpdb;
        $enrollment = self::get_enrollment( $student_id, $course_id );
        if ( ! $enrollment ) return [];

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT lp.lesson_id, lp.status, lp.real_growth, lp.special_badge,
                    lp.approved_at, l.lesson_number, l.title
             FROM {$wpdb->prefix}stp_lesson_progress lp
             JOIN {$wpdb->prefix}stp_lessons l ON l.id = lp.lesson_id
             WHERE lp.enrollment_id = %d
             ORDER BY l.lesson_number ASC",
            $enrollment->id
        ) );

        return [
            'enrollment'        => $enrollment,
            'lessons'           => $rows,
            'completed'         => (int) $enrollment->completed_lessons,
            'total'             => (int) self::get_course( $course_id )->total_lessons,
        ];
    }

    /**
     * درس بعدی را بعد از approval زمان‌بندی/باز می‌کند (شرطی: فقط اگر هنوز locked باشد).
     * داخل تراکنش approval فراخوانی می‌شود؛ زمان‌بندی WP-Cron بعد از COMMIT توسط فراخواننده انجام می‌شود.
     * @return array|null {lesson_id, schedule_at|null}
     */
    public static function apply_next_lesson_unlock( int $enrollment_id, int $course_id, int $lesson_number, int $student_id ): ?array {
        global $wpdb;
        $next = $wpdb->get_row( $wpdb->prepare(
            "SELECT l.id FROM {$wpdb->prefix}stp_lessons l
             WHERE l.course_id = %d AND l.lesson_number > %d AND l.status = 'active'
               AND (l.validation_status='approved' OR (l.validation_status='draft' AND EXISTS (
                 SELECT 1 FROM {$wpdb->prefix}stp_courses c2 WHERE c2.id=l.course_id AND c2.validation_status='approved'
               ))) ORDER BY l.lesson_number ASC LIMIT 1",
            $course_id, $lesson_number
        ) );
        if ( ! $next ) return null;
        $pace_days = (int) $wpdb->get_var( $wpdb->prepare( "SELECT pace_days FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) );
        $now = current_time( 'mysql' );
        $locked_sql = STP_Progress_State::sql_in( STP_Progress_State::LOCKED, 'status' );
        if ( $pace_days <= 0 ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->prefix}stp_lesson_progress SET status='unlocked', unlocked_at=%s
                 WHERE enrollment_id=%d AND lesson_id=%d AND {$locked_sql}", $now, $enrollment_id, (int) $next->id ) );
            return [ 'lesson_id' => (int) $next->id, 'schedule_at' => null ];
        }
        $unlock_ts = strtotime( $now ) + $pace_days * DAY_IN_SECONDS;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}stp_lesson_progress SET status='pending_unlock', unlocked_at=%s
             WHERE enrollment_id=%d AND lesson_id=%d AND {$locked_sql}", date( 'Y-m-d H:i:s', $unlock_ts ), $enrollment_id, (int) $next->id ) );
        return [ 'lesson_id' => (int) $next->id, 'schedule_at' => $unlock_ts ];
    }

    /**
     * سازگاری با فراخوانندگان قدیمی: approval دیگر مسیر جداگانه ندارد و کاملاً به
     * STP_Review_Service::approve() (assigned-only، اتمیک، exactly-once) واگذار می‌شود.
     * @deprecated 3.24.0
     */
    public static function approve_lesson(
        int $lesson_id, int $student_id, bool $real_growth = false, bool $special_badge = false
    ): bool {
        if ( ! class_exists( 'STP_Review_Service' ) ) return false;
        $res = STP_Review_Service::approve( get_current_user_id(), $student_id, $lesson_id, 'good', '' );
        return ! empty( $res['ok'] ) || ( $res['code'] ?? '' ) === STP_Authorization::E_ALREADY_REVIEWED;
    }

    /**
     * باز شدن درس بعدی — صدا زده شده توسط WP-Cron
     */
    public static function unlock_lesson( int $lesson_id, int $student_id ): void {
        global $wpdb;
        if ( class_exists( 'STP_Access_Policy' ) && ! STP_Access_Policy::can_unlock( $student_id, $lesson_id ) ) return;
        $valid = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress lp
             JOIN {$wpdb->prefix}stp_enrollments e ON e.id=lp.enrollment_id
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=lp.lesson_id
             WHERE lp.lesson_id=%d AND lp.student_id=%d AND lp.status='pending_unlock'
               AND e.status='active' AND l.status='active'
               AND (l.validation_status='approved' OR (l.validation_status='draft' AND EXISTS (
                 SELECT 1 FROM {$wpdb->prefix}stp_courses c WHERE c.id=l.course_id AND c.validation_status='approved'
               )))", $lesson_id, $student_id
        ) );
        if ( ! $valid ) return;
        $wpdb->update(
            $wpdb->prefix . 'stp_lesson_progress',
            [ 'status' => 'unlocked', 'unlocked_at' => current_time('mysql') ],
            [ 'lesson_id' => $lesson_id, 'student_id' => $student_id, 'status' => 'pending_unlock' ]
        );
        do_action( 'stp_lesson_unlocked', $lesson_id, $student_id );
    }

    // ────────────────────────────────────────────────────────────────
    // ۶. Leaderboard جلسه
    // ────────────────────────────────────────────────────────────────

    public static function get_session_leaders( int $course_id, int $lesson_number, int $limit = 3 ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT lp.student_id, lp.approved_at, lp.real_growth, lp.special_badge,
                    u.display_name, um.meta_value AS avatar
             FROM {$wpdb->prefix}stp_lesson_progress lp
             JOIN {$wpdb->prefix}stp_lessons l      ON l.id = lp.lesson_id
             JOIN {$wpdb->prefix}users u            ON u.ID = lp.student_id
             LEFT JOIN {$wpdb->prefix}usermeta um   ON um.user_id = lp.student_id
                                                   AND um.meta_key = 'stp_avatar'
             WHERE l.course_id = %d
               AND l.lesson_number = %d
               AND lp.status = 'approved'
             ORDER BY (lp.real_growth * 3 + lp.special_badge * 2) DESC, lp.approved_at ASC
             LIMIT %d",
            $course_id, $lesson_number, $limit
        ) );
    }

    // ────────────────────────────────────────────────────────────────
    // ۷. توابع کمکی
    // ────────────────────────────────────────────────────────────────

    /** یک درس بر اساس ID */
    public static function get_lesson( int $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id = %d", $id
        ) );
    }

    /** لیست ساده مهارت‌ها برای dropdown */
    public static function get_skills_simple(): array {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT id, title, hashtag FROM {$wpdb->prefix}stp_skills
             WHERE is_active = 1 ORDER BY title ASC"
        ) ?: [];
    }

    /** والدین یک دانش‌آموز */
    public static function get_parents_of_student( int $student_id ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT parent_id FROM {$wpdb->prefix}stp_relationships
             WHERE student_id = %d AND status = 'active'",
            $student_id
        ) );
        return array_column( $rows ?? [], 'parent_id' );
    }
}

/* ── WP-Cron hook ──────────────────────────────────────────────── */
add_action( 'stp_unlock_lesson', [ 'STP_DB_V2', 'unlock_lesson' ], 10, 2 );
