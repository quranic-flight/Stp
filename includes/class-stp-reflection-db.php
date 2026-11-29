<?php
/**
 * STP_Reflection_DB — لایه داده برای سرنخ‌های تفکر و کارنامه
 *
 * جداول:
 *   stp_lesson_clues    — سرنخ‌های هر درس (ساخته‌شده توسط تولیدکننده)
 *   stp_reflections     — پاسخ‌های دانش‌آموز به سرنخ‌ها
 *   stp_report_events   — تمام رویدادهای کارنامه
 */
defined( 'ABSPATH' ) || exit;

class STP_Reflection_DB {

	/** طرحِ درسِ عمومی برای نمایش در جلسه (اگر نبود، null) */
	public static function get_lesson_plan_public( int $lesson_id ) {
		global $wpdb;
		$t = $wpdb->prefix.'stp_lesson_plans';
		if ( $wpdb->get_var( $wpdb->prepare("SHOW TABLES LIKE %s", $t) ) !== $t ) return null;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE lesson_id=%d ORDER BY id DESC LIMIT 1", $lesson_id ) );
	}

	/* ── فرهنگِ ابعادِ سنجش (کلیدِ خام → برچسبِ فارسی + آیکون) ─────── */

	/** برچسب‌های استانداردِ پیش‌فرض برای ابعادِ پرتکرار */
	public static function default_dimensions(): array {
		return [
			'speed_action' => [ 'label'=>'سرعتِ عمل', 'icon'=>'⚡' ],
			'empathy'      => [ 'label'=>'همدلی',      'icon'=>'💗' ],
			'altruism'     => [ 'label'=>'ایثار',       'icon'=>'🤲' ],
			'honesty'      => [ 'label'=>'صداقت',       'icon'=>'🕊️' ],
			'courage'      => [ 'label'=>'شجاعت',       'icon'=>'🦁' ],
			'patience'     => [ 'label'=>'صبر',          'icon'=>'🌿' ],
			'responsibility'=>[ 'label'=>'مسئولیت‌پذیری','icon'=>'🎯' ],
		];
	}

	/** کلِ فرهنگِ ابعاد (پیش‌فرض + افزوده‌های ذخیره‌شده) */
	public static function dimensions_dict(): array {
		$saved = get_option( 'stp_score_dimensions', [] );
		if ( ! is_array($saved) ) $saved = [];
		return array_merge( self::default_dimensions(), $saved );
	}

	/** برچسبِ فارسیِ یک بُعد (اگر نبود، خودِ کلید) */
	public static function dim_label( string $key ): string {
		$d = self::dimensions_dict();
		return $d[$key]['label'] ?? $key;
	}

	public static function dim_icon( string $key ): string {
		$d = self::dimensions_dict();
		return $d[$key]['icon'] ?? '•';
	}

	/** افزودنِ خودکارِ کلیدهای تازه به فرهنگ (با برچسبِ خام تا مدیر کاملش کند) */
	public static function ensure_dimensions( array $keys ): void {
		$saved = get_option( 'stp_score_dimensions', [] );
		if ( ! is_array($saved) ) $saved = [];
		$defaults = self::default_dimensions();
		$changed = false;
		foreach ( $keys as $k ) {
			$k = sanitize_key( $k );
			if ( $k === '' ) continue;
			if ( isset($defaults[$k]) || isset($saved[$k]) ) continue;
			$saved[$k] = [ 'label'=>$k, 'icon'=>'•' ]; // برچسبِ خام؛ مدیر بعداً کامل می‌کند
			$changed = true;
		}
		if ( $changed ) update_option( 'stp_score_dimensions', $saved );
	}

	/* ── کارنامه‌ی درس‌نامه و تنظیماتِ کلاس ─────────────────────────── */

	/** گزارشِ یک (کاربر × درس): ابعاد+تصمیم‌ها (از آخرین جلسه) + پاسخ‌های متنی */
	public static function lesson_report( int $student_id, int $lesson_id ): array {
		global $wpdb;
		$sess = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, scores, decisions, events, duration_sec, completed, package_version, created_at FROM {$wpdb->prefix}stp_play_sessions
			 WHERE student_id=%d AND lesson_id=%d ORDER BY id DESC LIMIT 1",
			$student_id, $lesson_id ) );

		$scores = $sess ? (array) json_decode( (string)$sess->scores, true ) : [];
		$decisions = $sess ? (array) json_decode( (string)$sess->decisions, true ) : [];
		$events = $sess ? (array) json_decode( (string)$sess->events, true ) : [];
		$pledge = null;
		if ( $sess && (int) $sess->id > 0 && ( ! class_exists( 'STP_Schema' ) || STP_Schema::table_exists( 'stp_game_pledges' ) ) ) {
			$pledge = $wpdb->get_row( $wpdb->prepare(
				"SELECT pledge_key, pledge_text, dimension_key, trait_key, created_at FROM {$wpdb->prefix}stp_game_pledges
				 WHERE student_id=%d AND lesson_id=%d AND play_session_id=%d ORDER BY id DESC LIMIT 1",
				$student_id, $lesson_id, (int) $sess->id ) );
		}

		// برچسب‌گذاریِ ابعاد: اولویت با ابعادِ خودِ درس، سپس فرهنگِ سراسری
		$lesson_dims = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare(
			"SELECT dimensions FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) ), true );
		$dims = [];
		foreach ( $scores as $key => $val ) {
			if ( ! is_numeric($val) ) continue;
			$label = $lesson_dims[$key]['label'] ?? self::dim_label($key);
			$icon  = $lesson_dims[$key]['icon']  ?? self::dim_icon($key);
			$dims[] = [ 'key'=>$key, 'label'=>$label, 'icon'=>$icon, 'value'=>max(0,min(100,(int)$val)) ];
		}

		$all_refl = $wpdb->get_results( $wpdb->prepare(
			"SELECT response, media_url, media_type, created_at, clue_id, play_session_id, reflection_key FROM {$wpdb->prefix}stp_reflections
			 WHERE student_id=%d AND lesson_id=%d ORDER BY id ASC",
			$student_id, $lesson_id ) ) ?: [];
		/* 3.24: پاسخ‌های نهایی (clue_id=0) فقط از آخرین session نمایش داده می‌شوند تا اجراهای تکراری، کارنامه را انباشته نکنند. */
		$latest_ps = 0;
		foreach ( $all_refl as $r ) { if ( (int) $r->clue_id === 0 && (int) $r->play_session_id > $latest_ps ) $latest_ps = (int) $r->play_session_id; }
		$refl = [];
		foreach ( $all_refl as $r ) {
			if ( (int) $r->clue_id === 0 && (int) $r->play_session_id !== $latest_ps ) continue;
			$refl[] = $r;
		}

		return [
			'has_data'    => (bool) $sess,
			'dimensions'  => $dims,
			'decisions'   => $decisions,
			'reflections' => $refl,
			'played_at'   => $sess ? $sess->created_at : null,
			'session'     => $sess ? [
				'id'              => (int) $sess->id,
				'completed'       => (bool) $sess->completed,
				'duration_sec'    => (int) $sess->duration_sec,
				'package_version' => (string) $sess->package_version,
				'events_count'    => count( $events ),
				'pledge'          => $pledge ? [
					'key'       => (string) $pledge->pledge_key,
					'text'      => (string) $pledge->pledge_text,
					'dimension' => (string) $pledge->dimension_key,
					'trait'     => (string) $pledge->trait_key,
				] : null,
			] : null,
		];
	}

	/** تنظیماتِ کارنامه‌ی یک کلاس/گروه (room) — با پیش‌فرض */
	public static function class_settings( int $room_id ): array {
		$all = get_option( 'stp_report_settings', [] );
		if ( ! is_array($all) ) $all = [];
		$def = [ 'touch'=>'report', 'score_mode'=>'qualitative', 'parent_sees'=>'yes' ];
		return array_merge( $def, (array)($all[$room_id] ?? []) );
	}

	public static function save_class_settings( int $room_id, array $s ): void {
		$all = get_option( 'stp_report_settings', [] );
		if ( ! is_array($all) ) $all = [];
		$all[$room_id] = [
			'touch'       => in_array($s['touch']??'', ['report','answers','both'], true) ? $s['touch'] : 'report',
			'score_mode'  => in_array($s['score_mode']??'', ['numeric','qualitative'], true) ? $s['score_mode'] : 'qualitative',
			'parent_sees' => in_array($s['parent_sees']??'', ['yes','no'], true) ? $s['parent_sees'] : 'yes',
		];
		update_option( 'stp_report_settings', $all );
	}

	/** یافتنِ کلاس/گروهِ کاربر برای یک دوره (بر اساسِ ثبت‌نام) */
	public static function room_for_student_course( int $student_id, int $course_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT r.id FROM {$wpdb->prefix}stp_rooms r
			 JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id=r.course_id AND e.coach_id=r.coach_id
			 WHERE e.student_id=%d AND r.course_id=%d LIMIT 1",
			$student_id, $course_id ) );
	}

	/** برچسبِ کیفیِ یک امتیاز (وقتی مربی حالتِ کیفی را انتخاب کرده) */
	public static function quality_label( int $v ): string {
		if ( $v >= 85 ) return 'عالی';
		if ( $v >= 70 ) return 'خوب';
		if ( $v >= 50 ) return 'متوسط';
		if ( $v > 0 )   return 'در حالِ رشد';
		return '—';
	}

	/* ─────────────────────────────────────────────────────────────── */

    // ────────────────────────────────────────────────────────────────
    // ۱. ساخت جداول
    // ────────────────────────────────────────────────────────────────

    public static function create_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        /* سرنخ‌های درس */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_lesson_clues (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            lesson_id   bigint(20)   NOT NULL,
            clue_order  tinyint(3)   NOT NULL DEFAULT 1,
            clue_text   longtext     NOT NULL,
            clue_type   varchar(30)  NOT NULL DEFAULT 'open',
            is_active   tinyint(1)   NOT NULL DEFAULT 1,
            created_by  bigint(20)   NOT NULL DEFAULT 0,
            created_at  datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_lesson (lesson_id)
        ) $charset;" );

        /* پاسخ دانش‌آموز به سرنخ */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_reflections (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            clue_id     bigint(20)   NOT NULL,
            lesson_id   bigint(20)   NOT NULL,
            student_id  bigint(20)   NOT NULL,
            response    longtext,
            media_url   varchar(500) DEFAULT NULL,
            media_type  varchar(20)  DEFAULT NULL,
            flagged     tinyint(1)   NOT NULL DEFAULT 0,
            best_q      tinyint(1)   NOT NULL DEFAULT 0,
            created_at  datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_clue    (clue_id),
            KEY idx_lesson  (lesson_id),
            KEY idx_student (student_id),
            KEY idx_flagged (flagged)
        ) $charset;" );

        /* رویدادهای کارنامه */
        dbDelta( "CREATE TABLE {$wpdb->prefix}stp_report_events (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            student_id  bigint(20)   NOT NULL,
            course_id   bigint(20)   NOT NULL DEFAULT 0,
            lesson_id   bigint(20)   NOT NULL DEFAULT 0,
            event_type  varchar(50)  NOT NULL,
            event_data  longtext,
            score       tinyint(3)   NOT NULL DEFAULT 0,
            created_at  datetime     DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_student (student_id),
            KEY idx_course  (course_id),
            KEY idx_event   (event_type)
        ) $charset;" );
    }

    // ────────────────────────────────────────────────────────────────
    // ۲. CRUD سرنخ
    // ────────────────────────────────────────────────────────────────

    /**
     * ذخیرهٔ سرنخ‌ها — غیرمخرب (3.24). سرنخ‌های بدون تغییر همان id را حفظ می‌کنند؛
     * سرنخ حذف/ویرایش‌شده فقط غیرفعال می‌شود (is_active=0) تا پاسخ‌های ثبت‌شدهٔ
     * دانش‌آموزان یتیم نشوند. سرنخ جدید/ویرایش‌شده ردیف تازه می‌گیرد.
     */
    public static function save_clues( int $lesson_id, array $clues ): void {
        global $wpdb;
        $t = $wpdb->prefix . 'stp_lesson_clues';
        $active = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, clue_text, clue_type FROM {$t} WHERE lesson_id = %d AND is_active = 1 ORDER BY clue_order ASC, id ASC", $lesson_id ) ) ?: [];
        $keep = [];
        $order = 0;
        foreach ( $clues as $clue ) {
            $text = wp_kses_post( trim( (string) ( $clue['text'] ?? '' ) ) );
            if ( $text === '' ) continue;
            $type = sanitize_text_field( $clue['type'] ?? 'open' );
            $order++;
            $match = null;
            foreach ( $active as $a ) {
                if ( isset( $keep[ (int) $a->id ] ) ) continue;
                if ( (string) $a->clue_text === $text && (string) $a->clue_type === $type ) { $match = $a; break; }
            }
            if ( $match ) {
                $keep[ (int) $match->id ] = true;
                $wpdb->update( $t, [ 'clue_order' => $order ], [ 'id' => (int) $match->id ] );
                continue;
            }
            $wpdb->insert( $t, [
                'lesson_id'  => $lesson_id,
                'clue_order' => $order,
                'clue_text'  => $text,
                'clue_type'  => $type,
                'is_active'  => 1,
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ] );
            $keep[ (int) $wpdb->insert_id ] = true;
        }
        foreach ( $active as $a ) {
            if ( ! isset( $keep[ (int) $a->id ] ) ) {
                $wpdb->update( $t, [ 'is_active' => 0 ], [ 'id' => (int) $a->id ] );
            }
        }
    }

    public static function get_clues( int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_lesson_clues
             WHERE lesson_id = %d AND is_active = 1
             ORDER BY clue_order ASC",
            $lesson_id
        ) ) ?: [];
    }

    // ────────────────────────────────────────────────────────────────
    // ۳. CRUD پاسخ دانش‌آموز
    // ────────────────────────────────────────────────────────────────

    public static function save_reflection( array $data ) {
        global $wpdb;

        $lesson_id = (int) ( $data['lesson_id'] ?? 0 );
        $student_id = (int) ( $data['student_id'] ?? 0 );
        $valid = $wpdb->get_row( $wpdb->prepare(
            "SELECT c.id, e.id AS enrollment_id
             FROM {$wpdb->prefix}stp_lesson_clues c
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=c.lesson_id
             JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id=l.course_id
             WHERE c.id=%d AND c.lesson_id=%d AND e.student_id=%d AND e.status='active'
             LIMIT 1",
            (int) ( $data['clue_id'] ?? 0 ), $lesson_id, $student_id
        ) );
        if ( ! $valid ) return false;
        if ( class_exists( 'STP_Access_Policy' ) && ! STP_Access_Policy::can_student_access_lesson( $student_id, (int) $valid->enrollment_id, $lesson_id ) ) {
            return false;
        }

        /* اگر قبلاً پاسخ داده، update کن */
        $existing = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}stp_reflections
             WHERE clue_id = %d AND student_id = %d",
            $data['clue_id'], $data['student_id']
        ) );

        if ( $existing ) {
            $wpdb->update(
                $wpdb->prefix . 'stp_reflections',
                [
                    'response'   => wp_kses_post( $data['response'] ?? '' ),
                    'media_url'  => esc_url_raw( $data['media_url'] ?? '' ),
                    'media_type' => sanitize_text_field( $data['media_type'] ?? '' ),
                ],
                [ 'id' => $existing ]
            );
            return (int) $existing;
        }

        $wpdb->suppress_errors( true );
        $ok = $wpdb->insert( $wpdb->prefix . 'stp_reflections', [
            'dedupe_key' => 'clue:' . $student_id . ':' . intval( $data['clue_id'] ),
            'clue_id'    => intval( $data['clue_id'] ),
            'lesson_id'  => $lesson_id,
            'student_id' => $student_id,
            'response'   => wp_kses_post( $data['response'] ?? '' ),
            'media_url'  => esc_url_raw( $data['media_url'] ?? '' ),
            'media_type' => sanitize_text_field( $data['media_type'] ?? '' ),
            'created_at' => current_time('mysql'),
        ] );

        $wpdb->suppress_errors( false );
        if ( ! $ok ) {
            /* race: درخواست همزمان قبل از ما درج کرده (UNIQUE dedupe_key) → همان رکورد را به‌روز کن */
            $race_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}stp_reflections WHERE clue_id = %d AND student_id = %d",
                (int) $data['clue_id'], $student_id ) );
            if ( $race_id ) {
                $wpdb->update( $wpdb->prefix . 'stp_reflections', [ 'response' => wp_kses_post( $data['response'] ?? '' ) ], [ 'id' => $race_id ] );
                return $race_id;
            }
            return false;
        }
        $id = $wpdb->insert_id;

        /* ثبت رویداد کارنامه — exactly-once با dedupe_key */
        self::log_event( $student_id, [
            'event_type' => 'reflection_submitted',
            'lesson_id'  => $lesson_id,
            'event_data' => wp_json_encode( [ 'clue_id' => $data['clue_id'] ] ),
            'score'      => 1,
            'dedupe_key' => 'reflection_submitted:' . $student_id . ':' . intval( $data['clue_id'] ),
        ] );

        /* Fire hook برای مربی */
        do_action( 'stp_reflection_submitted', $id, $data['student_id'], $data['lesson_id'] );

        return $id;
    }

    /** پاسخ‌های یک دانش‌آموز برای یک درس */
    public static function get_student_reflections( int $student_id, int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT r.*, c.clue_text, c.clue_type, c.clue_order
             FROM {$wpdb->prefix}stp_reflections r
             JOIN {$wpdb->prefix}stp_lesson_clues c ON c.id = r.clue_id
             WHERE r.student_id = %d AND r.lesson_id = %d
             ORDER BY c.clue_order ASC",
            $student_id, $lesson_id
        ) ) ?: [];
    }

    /** همه پاسخ‌های یک درس — فقط برای مربیِ مسئول همان دوره */
    public static function get_lesson_reflections_for_coach( int $lesson_id, int $coach_id = 0 ): array {
        global $wpdb;
        $coach_sql = '';
        $params = [ $lesson_id ];
        if ( $coach_id > 0 ) {
            $coach_sql = " JOIN {$wpdb->prefix}stp_enrollments e
                              ON e.student_id=r.student_id AND e.course_id=l.course_id
                             AND e.coach_id=%d AND e.status='active' ";
            $params[] = $coach_id;
        }
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT r.*, c.clue_text, c.clue_order,
                    u.display_name AS student_name,
                    um.meta_value  AS student_avatar
             FROM {$wpdb->prefix}stp_reflections r
             JOIN {$wpdb->prefix}stp_lesson_clues c ON c.id = r.clue_id
             JOIN {$wpdb->prefix}stp_lessons l ON l.id = r.lesson_id
             $coach_sql
             JOIN {$wpdb->prefix}users u            ON u.ID = r.student_id
             LEFT JOIN {$wpdb->prefix}usermeta um   ON um.user_id = r.student_id
                                                   AND um.meta_key = 'stp_avatar'
             WHERE r.lesson_id = %d
             ORDER BY c.clue_order ASC, r.created_at ASC",
            ...array_reverse( $params )
        ) ) ?: [];
    }

    /**
     * نتیجهٔ تکمیل درس برای مربی — از 3.24 به سرویس واحد Review واگذار شده است تا
     * counter، فهرست، کارنامه و approval از یک predicate مشترک استفاده کنند.
     */
    public static function get_lesson_results_for_coach( int $lesson_id, int $coach_id ): array {
        if ( $lesson_id < 1 || $coach_id < 1 || ! class_exists( 'STP_Review_Service' ) ) return [];
        return STP_Review_Service::list_for_lesson( $coach_id, $lesson_id );
    }

    /** آیا این reflection در دوره‌ای است که مربیِ مشخص مسئول آن است؟ */
    public static function coach_can_access_reflection( int $reflection_id, int $coach_id ): bool {
        global $wpdb;
        if ( $reflection_id < 1 || $coach_id < 1 ) return false;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->prefix}stp_reflections r
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=r.lesson_id
             JOIN {$wpdb->prefix}stp_enrollments e ON e.student_id=r.student_id
                                                   AND e.course_id=l.course_id
                                                   AND e.coach_id=%d
                                                   AND e.status='active'
             WHERE r.id=%d",
            $coach_id, $reflection_id
        ) );
    }

    /** Flag کردن پاسخ برجسته توسط مربی — نمایش به کلاس */
    public static function flag_reflection( int $reflection_id, bool $flag ): bool {
        global $wpdb;
        return (bool) $wpdb->update(
            $wpdb->prefix . 'stp_reflections',
            [ 'flagged' => $flag ? 1 : 0 ],
            [ 'id' => $reflection_id ]
        );
    }

    /** انتخاب «بهترین سوال» جلسه توسط مربی */
    public static function set_best_question( int $reflection_id, int $lesson_id ): bool {
        global $wpdb;

        /* پاک کردن انتخاب قبلی در همین درس */
        $wpdb->update(
            $wpdb->prefix . 'stp_reflections',
            [ 'best_q' => 0 ],
            [ 'lesson_id' => $lesson_id ]
        );

        $ok = (bool) $wpdb->update(
            $wpdb->prefix . 'stp_reflections',
            [ 'best_q' => 1 ],
            [ 'id' => $reflection_id ]
        );

        if ( $ok ) {
            /* پیدا کردن student_id */
            $student_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT student_id FROM {$wpdb->prefix}stp_reflections WHERE id = %d",
                $reflection_id
            ) );

            /* ثبت رویداد کارنامه */
            self::log_event( $student_id, [
                'event_type' => 'best_question_awarded',
                'lesson_id'  => $lesson_id,
                'score'      => 5,
            ] );

            do_action( 'stp_best_question_awarded', $reflection_id, $student_id, $lesson_id );
        }
        return $ok;
    }

    // ────────────────────────────────────────────────────────────────
    // ۴. کارنامه — log و query
    // ────────────────────────────────────────────────────────────────

    /**
     * ثبت رویداد کارنامه. با `dedupe_key` دقیقاً یک‌بار (UNIQUE) ثبت می‌شود.
     * @return bool true اگر رکورد جدید ساخته شد؛ false اگر تکراری بود یا درج ناموفق.
     */
    public static function log_event( int $student_id, array $data ): bool {
        global $wpdb;
        $row = [
            'student_id' => $student_id,
            'course_id'  => intval( $data['course_id']  ?? 0 ),
            'lesson_id'  => intval( $data['lesson_id']  ?? 0 ),
            'event_type' => sanitize_text_field( $data['event_type'] ),
            'event_data' => $data['event_data'] ?? null,
            'score'      => intval( $data['score'] ?? 0 ),
            'created_at' => current_time('mysql'),
        ];
        if ( ! empty( $data['dedupe_key'] ) ) {
            $row['dedupe_key'] = substr( sanitize_text_field( (string) $data['dedupe_key'] ), 0, 80 );
            $exists = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}stp_report_events WHERE dedupe_key = %s LIMIT 1", $row['dedupe_key'] ) );
            if ( $exists ) return false;
        }
        $wpdb->suppress_errors( true );
        $ok = $wpdb->insert( $wpdb->prefix . 'stp_report_events', $row );
        $wpdb->suppress_errors( false );
        return (bool) $ok;
    }

    /**
     * کارنامه کامل یک دانش‌آموز
     * برگشت: آرایه‌ای از رویدادها + خلاصه امتیاز
     */
    public static function get_report_card( int $student_id, int $course_id = 0 ): array {
        global $wpdb;

        $where  = "WHERE student_id = %d";
        $params = [ $student_id ];
        if ( $course_id ) {
            $where   .= " AND course_id = %d";
            $params[] = $course_id;
        }

        $events = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT e.*, l.title AS lesson_title
                 FROM {$wpdb->prefix}stp_report_events e
                 LEFT JOIN {$wpdb->prefix}stp_lessons l ON l.id = e.lesson_id
                 $where
                 ORDER BY e.created_at DESC
                 LIMIT 200",
                ...$params
            )
        ) ?: [];

        /* خلاصه امتیاز */
        $summary = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total_events,
                    SUM(score) AS total_score,
                    SUM(CASE WHEN event_type='lesson_approved'     THEN 1 ELSE 0 END) AS lessons_done,
                    SUM(CASE WHEN event_type='reflection_submitted' THEN 1 ELSE 0 END) AS reflections,
                    SUM(CASE WHEN event_type='best_question_awarded' THEN 1 ELSE 0 END) AS best_questions,
                    SUM(CASE WHEN event_type='real_growth_confirmed' THEN 1 ELSE 0 END) AS real_growth,
                    SUM(CASE WHEN event_type='session_attended'      THEN 1 ELSE 0 END) AS sessions_attended,
                    SUM(CASE WHEN event_type='creative_submitted'    THEN 1 ELSE 0 END) AS creatives
                 FROM {$wpdb->prefix}stp_report_events
                 $where",
                ...$params
            )
        );

        // شاهد رشد از آخرین جلسه بازی
        $growth_witness = self::get_growth_witness( $student_id );

        return [
            'events'         => $events,
            'summary'        => $summary,
            'growth_witness' => $growth_witness,
        ];
    }

    /**
     * تجمیع سرنخ‌ها برای مربی — گروه‌بندی بر اساس درس
     * آماری: چند نفر پاسخ دادند، کدام سرنخ بیشترین پاسخ داشته
     */
    public static function get_clue_stats( int $lesson_id, int $coach_id = 0 ): array {
        global $wpdb;
        /* 3.24: آمار فقط برای دانش‌آموزان assigned به همین مربی (coach_id>0)؛ مدیر با coach_id=0 همه را می‌بیند. */
        $scope = '';
        $params = [];
        if ( $coach_id > 0 ) {
            $scope = " AND r.student_id IN ( SELECT e.student_id FROM {$wpdb->prefix}stp_enrollments e
                        JOIN {$wpdb->prefix}stp_lessons l2 ON l2.course_id = e.course_id AND l2.id = %d
                        WHERE e.coach_id = %d AND e.status = 'active' )";
            $params[] = $lesson_id; $params[] = $coach_id;
        }
        $params[] = $lesson_id;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT c.id, c.clue_text, c.clue_order,
                    COUNT(r.id) AS response_count,
                    SUM(r.flagged) AS flagged_count
             FROM {$wpdb->prefix}stp_lesson_clues c
             LEFT JOIN {$wpdb->prefix}stp_reflections r ON r.clue_id = c.id {$scope}
             WHERE c.lesson_id = %d AND c.is_active = 1
             GROUP BY c.id, c.clue_text, c.clue_order
             ORDER BY c.clue_order ASC",
            ...$params
        ) ) ?: [];
    }

    /**
     * تولید «شاهد رشد» بر اساس آخرین جلسه بازی
     * @param int $student_id
     * @return array شامل متن‌های قابل نمایش برای والد و مربی
     */
    public static function get_growth_witness( int $student_id ): array {
        global $wpdb;
        // آخرین جلسه بازی
        $session = $wpdb->get_row( $wpdb->prepare(
            "SELECT scores, decisions, lesson_id, completed, created_at
             FROM {$wpdb->prefix}stp_play_sessions
             WHERE student_id = %d
             ORDER BY id DESC LIMIT 1",
            $student_id
        ) );
        if ( ! $session ) {
            return [ 'has_data' => false ];
        }
        $scores = $session->scores ? (array) json_decode( (string) $session->scores, true ) : [];
        $decisions = $session->decisions ? (array) json_decode( (string) $session->decisions, true ) : [];
        $lesson_id = (int) $session->lesson_id;
        
        $messages = [];
        // تحلیل scores
        $dimensions = self::dimensions_dict();
        foreach ( $scores as $key => $value ) {
            if ( ! is_numeric( $value ) || $value <= 0 ) continue;
            $label = $dimensions[ $key ]['label'] ?? $key;
            $icon  = $dimensions[ $key ]['icon'] ?? '•';
            // تولید پیام بر اساس مقدار
            if ( $value >= 80 ) {
                $messages[] = sprintf( '%s رشد قابل توجه در «%s» نشان داده است.', $icon, $label );
            } elseif ( $value >= 50 ) {
                $messages[] = sprintf( '%s در «%s» پیشرفت داشته است.', $icon, $label );
            } else {
                $messages[] = sprintf( '%s شروع به تمرین «%s» کرده است.', $icon, $label );
            }
        }
        // تحلیل decisions (پیمان)
        if ( isset( $decisions['pledge_type'] ) ) {
            $pledge_type = $decisions['pledge_type'];
            $pledge_text = $decisions['pledge_text'] ?? '';
            if ( $pledge_text ) {
                $messages[] = sprintf( 'پیمان بسته: «%s»', wp_kses_post( $pledge_text ) );
            } elseif ( $pledge_type ) {
                $map = [
                    'sacrifice' => 'ایثار',
                    'humility'  => 'فروتنی',
                    'honesty'   => 'صداقت',
                ];
                $pledge_label = $map[ $pledge_type ] ?? $pledge_type;
                $messages[] = sprintf( 'پیمان بسته: تقویت «%s»', $pledge_label );
            }
        }
        // اگر بازی کامل شده است
        if ( $session->completed ) {
            $messages[] = 'این بازی را با موفقیت به پایان رسانده است.';
        }
        return [
            'has_data'   => true,
            'lesson_id'  => $lesson_id,
            'played_at'  => $session->created_at,
            'messages'   => $messages,
            'scores'     => $scores,
            'decisions'  => $decisions,
        ];
    }
}
