<?php
/**
 * class-stp-play-session.php — پل میان «درسنامه‌ی تعاملی» و پلاگین (بازنویسی 3.24)
 *
 * ثبت completion دانش‌آموز:
 *  - فقط برای enrollment فعال + lesson دارای نسخهٔ approved + progress باز (unlocked/submitted)؛
 *  - همهٔ نوشتن‌ها در یک تراکنش (session + reflectionها + progress + event)؛ یا همه یا هیچ؛
 *  - idempotency: کلید (student_id, idempotency_key) با UNIQUE index (race-safe) — retry هیچ
 *    رکورد جدیدی نمی‌سازد؛
 *  - progress هرگز از approved به submitted برنمی‌گردد (UPDATE شرطی)؛
 *  - پاسخ ظاهراً موفقِ ذخیره‌نشده وجود ندارد: اگر progress نتواند ثبت شود، خطای صریح برمی‌گردد.
 *
 * @package ShajarehTayyebah
 * @since   2.1.3 (بازنویسی 3.24.0)
 */

defined( 'ABSPATH' ) || exit;

class STP_Play_Session {

	const MAX_TEXT_LEN     = 5000;
	const MAX_PAYLOAD_JSON = 102400; // 100KB برای decisions/events

	public static function init(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	public static function register_routes(): void {
		$args = [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'handle' ],
			'permission_callback' => [ __CLASS__, 'rest_permission' ], // object-level داخل handle نیز تکرار می‌شود
		];
		register_rest_route( 'stp/v2', '/play-session', $args );
		register_rest_route( 'shajareh/v1', '/session', $args );
	}

	public static function rest_permission(): bool {
		return is_user_logged_in() && get_current_user_id() > 0;
	}

	public static function is_logged_in(): bool {
		return is_user_logged_in();
	}

	public static function reason_messages(): array {
		return [
			'not_logged_in'          => 'برای ثبت جلسه باید وارد شده باشید.',
			'consent_required'       => 'رضایت والد برای ثبت نتیجهٔ بازی هنوز ثبت نشده است.',
			'lesson_required'        => 'شناسهٔ درس برای ثبت جلسه الزامی است.',
			'lesson_not_found'       => 'درس پیدا نشد.',
			'not_enrolled'           => 'برای اجرای این درس ثبت‌نام فعال ندارید.',
			'lesson_not_approved'    => 'نسخهٔ تأییدشده‌ای از این درس برای اجرا وجود ندارد.',
			'lesson_locked'          => 'این درس هنوز برای شما باز نشده است.',
			'progress_missing'       => 'وضعیت پیشرفت شما برای این درس ساخته نشده است؛ با پشتیبانی تماس بگیرید.',
			'progress_status_invalid'=> 'وضعیت ثبت‌شدهٔ این درس نامعتبر است؛ با پشتیبانی تماس بگیرید.',
			'invalid_duration'       => 'مدت جلسه نامعتبر است.',
			'invalid_score'          => 'یکی از امتیازها خارج از بازهٔ مجاز است.',
			'payload_too_large'      => 'حجم داده‌های ارسالی بیش از حد مجاز است.',
			'bad_payload'            => 'دادهٔ ارسالی نامعتبر است.',
			'key_reuse'              => 'این شناسهٔ یکتا قبلاً برای درس دیگری استفاده شده است.',
			'schema_not_ready'       => 'به‌روزرسانی پایگاه داده کامل نشده است؛ ثبت نتیجه موقتاً غیرفعال است.',
			'session_insert_failed'  => 'ذخیرهٔ جلسه انجام نشد؛ نتیجه ذخیره‌شده اعلام نمی‌شود.',
			'reflection_insert_failed' => 'ذخیرهٔ پاسخ‌های متنی انجام نشد؛ نتیجه ذخیره‌شده اعلام نمی‌شود.',
			'progress_update_failed' => 'به‌روزرسانی وضعیت پیشرفت انجام نشد؛ نتیجه ذخیره‌شده اعلام نمی‌شود.',
			'already_reviewed'       => 'این درس قبلاً توسط مربی تأیید شده است؛ نتیجهٔ جدیدی ثبت نشد.',
		];
	}

	private static function fail( string $code, string $reason ): array {
		$m = self::reason_messages();
		return [ 'ok' => false, 'code' => $code, 'reason' => $reason, 'message' => $m[ $reason ] ?? STP_API_Contract::default_message( $code ), 'data' => null ];
	}

	/** نرمال‌سازی کلید idempotency (کلید صریح کلاینت، یا hash قدیمی برای بازی‌های بدون کلید). */
	public static function resolve_key( array $body, int $student_id, int $lesson_id, array $scores, array $decisions, array $reflections ): string {
		$session = (array) ( $body['session'] ?? [] );
		$raw = sanitize_text_field( (string) ( $body['idempotency_key'] ?? $session['idempotency_key'] ?? '' ) );
		if ( $raw === '' ) {
			$raw = 'legacy-' . hash( 'sha256', wp_json_encode( [ $student_id, $lesson_id, $scores, $decisions, $reflections ], JSON_UNESCAPED_UNICODE ) );
		}
		return substr( preg_replace( '/[^A-Za-z0-9_.:-]/', '-', $raw ), 0, 64 );
	}

	/**
	 * نرمال‌سازی و اعتبارسنجی payload جلسه — تابعِ خالص، بدون $wpdb و بدون side effect.
	 *
	 * چرا جدا شد: پیش‌تر این منطق درونِ record() و آمیخته با نوشتنِ دیتابیس بود،
	 * پس فقط با وردپرسِ واقعی آزمون‌پذیر بود. حالا تصمیم از نوشتن جدا است و
	 * می‌توان آن را مستقل آزمود (مثل resolve_key که از قبل خالص بود).
	 *
	 * رفتار عیناً همان بلوکِ پیشین است؛ هیچ قاعده‌ای تغییر نکرده.
	 *
	 * @return array{ok:bool, reason:string, session:array, scores:array, decisions:array, reflections:array, events:array, skill_id:int, lesson_id:int, duration:int, completed:int, decisions_json:string, events_json:string}
	 */
	public static function normalize_payload( array $body, int $ctx_lesson = 0, string $source = '' ): array {
		$session     = (array) ( $body['session']     ?? [] );
		$scores      = (array) ( $body['scores']      ?? [] );
		$decisions   = (array) ( $body['decisions']   ?? [] );
		$reflections = (array) ( $body['reflections'] ?? [] );
		$events      = (array) ( $body['events']      ?? [] );

		$invalid = static function( string $reason ) use ( $session, $scores, $decisions, $reflections, $events ): array {
			return [ 'ok' => false, 'reason' => $reason, 'session' => $session, 'scores' => $scores,
				'decisions' => $decisions, 'reflections' => $reflections, 'events' => $events,
				'skill_id' => 0, 'lesson_id' => 0, 'duration' => 0, 'completed' => 0,
				'decisions_json' => '', 'events_json' => '' ];
		};

		$skill_id  = intval( $session['skill_id'] ?? 0 );
		$lesson_id = intval( $session['lesson_id'] ?? 0 );
		if ( ! $lesson_id ) $lesson_id = intval( $body['lesson_id'] ?? 0 );
		if ( ! $lesson_id ) $lesson_id = $ctx_lesson;
		if ( $lesson_id < 1 ) return $invalid( 'lesson_required' );

		$duration = intval( $session['duration_sec'] ?? 0 );
		if ( $duration < 0 || $duration > 7200 ) return $invalid( 'invalid_duration' );

		if ( count( $scores ) > 30 ) return $invalid( 'payload_too_large' );
		$normalized_scores = [];
		foreach ( $scores as $key => $value ) {
			if ( ! is_numeric( $value ) || (float) $value < 0 || (float) $value > 100 ) return $invalid( 'invalid_score' );
			$normalized_scores[ sanitize_key( (string) $key ) ] = max( 0, min( 100, (int) round( (float) $value ) ) );
		}
		$scores = $normalized_scores;
		$decisions_json = wp_json_encode( $decisions, JSON_UNESCAPED_UNICODE );
		$events_json    = wp_json_encode( $events, JSON_UNESCAPED_UNICODE );
		if ( strlen( (string) $decisions_json ) > self::MAX_PAYLOAD_JSON || strlen( (string) $events_json ) > self::MAX_PAYLOAD_JSON ) {
			return $invalid( 'payload_too_large' );
		}

		return [
			'ok' => true, 'reason' => '',
			'session' => $session, 'scores' => $scores, 'decisions' => $decisions,
			'reflections' => $reflections, 'events' => $events,
			'skill_id' => $skill_id, 'lesson_id' => $lesson_id, 'duration' => $duration,
			'completed' => ! empty( $session['completed'] ) ? 1 : 0,
			'decisions_json' => $decisions_json, 'events_json' => $events_json,
		];
	}

	/**
	 * بستهٔ بازیِ خارجیِ متصل به این درس (اگر درس external باشد).
	 *
	 * فقط وقتی چیزی برمی‌گرداند که:
	 *  - درس واقعاً content_type=external باشد،
	 *  - game_package_id معتبر داشته باشد،
	 *  - بسته در وضعیت approved باشد (تصمیم D1).
	 *
	 * @param int $lesson_id
	 * @return array{id:int,manifest:array,version:string}|null
	 */
	private static function external_package_for_lesson( int $lesson_id ): ?array {
		global $wpdb;
		if ( $lesson_id < 1 ) return null;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT l.game_package_id, l.content_type, p.manifest, p.version, p.review_status
			 FROM {$wpdb->prefix}stp_lessons l
			 LEFT JOIN {$wpdb->prefix}stp_game_packages p ON p.id = l.game_package_id
			 WHERE l.id = %d LIMIT 1",
			$lesson_id
		) );
		if ( ! $row ) return null;
		if ( 'external' !== (string) $row->content_type ) return null;
		if ( (int) $row->game_package_id < 1 ) return null;
		if ( 'approved' !== (string) $row->review_status ) return null;
		$manifest = STP_Game_Packages::decode_manifest( (string) $row->manifest );
		if ( ! $manifest ) return null;
		return [
			'id'       => (int) $row->game_package_id,
			'manifest' => $manifest,
			'version'  => (string) $row->version,
		];
	}

	/**
	 * ثبت پیمانِ پایانیِ بازی در جدول مستقل (تصمیم D3).
	 *
	 * این جدول جدا از stp_user_pledges است، چون پیمانِ بازی «پیمان با خودم»
	 * است و به شهید ربطی ندارد.
	 *
	 * @param int $student_id
	 * @param int $play_id
	 * @param int $package_id
	 * @param int $lesson_id
	 * @param array $pledge
	 */
	private static function save_game_pledge( int $student_id, int $play_id, int $package_id, int $lesson_id, array $pledge ): void {
		global $wpdb;
		if ( empty( $pledge['key'] ) || $play_id < 1 ) return;
		$wpdb->insert( $wpdb->prefix . 'stp_game_pledges', [
			'student_id'      => $student_id,
			'play_session_id' => $play_id,
			'package_id'      => $package_id,
			'lesson_id'       => $lesson_id,
			'pledge_key'      => (string) $pledge['key'],
			'pledge_text'     => (string) ( $pledge['text'] ?? '' ),
			'dimension_key'   => (string) ( $pledge['dimension'] ?? '' ),
			'trait_key'       => (string) ( $pledge['trait'] ?? '' ),
			'created_at'      => current_time( 'mysql' ),
		] );
	}

	/**
	 * منطق اصلی (مستقل از REST تا قابل‌تست باشد).
	 * @return array{ok:bool, code:string, reason:string, message:string, data:?array, legacy?:array}
	 */
	public static function record( int $student_id, array $body, int $ctx_lesson = 0 ): array {
		global $wpdb; $p = $wpdb->prefix;

		if ( ! STP_Schema::is_ready() ) return self::fail( STP_Authorization::E_DATABASE, 'schema_not_ready' );
		if ( $student_id < 1 ) return self::fail( STP_Authorization::E_UNAUTHORIZED, 'not_logged_in' );
		if ( class_exists( 'STP_Student_Profile' ) && ! STP_Student_Profile::may_record( $student_id ) ) {
			return self::fail( STP_Authorization::E_FORBIDDEN, 'consent_required' );
		}

		// تصمیم و اعتبارسنجی payload در تابعِ خالصِ normalize_payload انجام می‌شود
		// (آزمون‌پذیر بدون دیتابیس)؛ اینجا فقط نتیجه گرفته و خطا نگاشت می‌شود.
		$norm = self::normalize_payload( $body, $ctx_lesson );
		if ( empty( $norm['ok'] ) ) return self::fail( STP_Authorization::E_INVALID_INPUT, $norm['reason'] );
		$session        = $norm['session'];
		$scores         = $norm['scores'];
		$decisions      = $norm['decisions'];
		$reflections    = $norm['reflections'];
		$events         = $norm['events'];
		$skill_id       = $norm['skill_id'];
		$lesson_id      = $norm['lesson_id'];
		$duration       = $norm['duration'];
		$completed      = $norm['completed'];
		$decisions_json = $norm['decisions_json'];
		$events_json    = $norm['events_json'];

		$key = self::resolve_key( $body, $student_id, $lesson_id, $scores, $decisions, $reflections );

		// ── retry با همان کلید: هیچ mutation دیگری ───────────────────
		$dup = self::duplicate_response( $student_id, $key, $lesson_id );
		if ( $dup ) return $dup;

		// ── مجوز object-level ────────────────────────────────────────
		$access = STP_Authorization::student_lesson_access( $student_id, $lesson_id );
		if ( ! $access['ok'] ) return self::fail( $access['code'], $access['reason'] );
		if ( $access['ui_state'] === 'approved' ) return self::fail( STP_Authorization::E_ALREADY_REVIEWED, 'already_reviewed' );
		$enrollment_id = (int) $access['enrollment_id'];
		$progress      = $access['progress'];

		if ( ! empty( $scores ) && class_exists( 'STP_Reflection_DB' ) ) STP_Reflection_DB::ensure_dimensions( array_keys( $scores ) );

		/* ── فیلتر مانیفست (فقط برای بازیِ خارجی) ─────────────────────
		 * اگر این درس به یک بازیِ خارجی وصل است، سرور باید فقط کلیدهایی
		 * را بپذیرد که در مانیفستِ همان بازی اعلام شده‌اند. کلیدِ ناشناخته
		 * «خطا» نیست، «دور ریخته» است تا ثبتِ دانش‌آموز از بین نرود.
		 * درس‌های داخلی (inline/package) دست‌نخورده می‌مانند. */
		$package_id = 0;
		$traits     = [];
		$pledge     = [];
		if ( class_exists( 'STP_Game_Packages' ) ) {
			$pkg = self::external_package_for_lesson( $lesson_id );
			if ( $pkg ) {
				$package_id = (int) $pkg['id'];
				$allowed    = STP_Game_Packages::allowed_keys( (array) $pkg['manifest'] );
				$scores     = STP_Game_Packages::filter_scores( $scores, $allowed, 'dimensions' );
				$traits     = STP_Game_Packages::filter_scores( (array) ( $body['traits'] ?? [] ), $allowed, 'traits' );
				$events     = STP_Game_Packages::filter_events( $events, $allowed );
				$pledge     = STP_Game_Packages::filter_pledge( (array) ( $body['pledge'] ?? [] ), $allowed );
				$events_json = wp_json_encode( $events, JSON_UNESCAPED_UNICODE );
				// صفت‌های بازی جدا از بعدها نگه داشته می‌شوند (پیشوند trait_)،
				// چون «صفت بازی» ادعای اخلاقیِ قابل‌اندازه‌گیری نیست (تصمیم D5).
				foreach ( $traits as $trait_key => $trait_value ) {
					$scores[ 'trait_' . $trait_key ] = $trait_value;
				}
			}
		}

		// ── تراکنش ───────────────────────────────────────────────────
		$now = current_time( 'mysql' );
		$wpdb->query( 'START TRANSACTION' );

			$wpdb->suppress_errors( true );
			$inserted = $wpdb->insert( $p . 'stp_play_sessions', [
				'student_id' => $student_id, 'skill_id' => $skill_id, 'lesson_id' => $lesson_id, 'enrollment_id' => $enrollment_id,
				'idempotency_key' => $key, 'duration_sec' => $duration, 'completed' => $completed,
				'game_package_id' => $package_id, 'package_version' => (string) ( $session['package_version'] ?? '' ),
				'scores' => wp_json_encode( $scores, JSON_UNESCAPED_UNICODE ), 'decisions' => $decisions_json, 'events' => $events_json,
				'created_at' => $now,
			] );
			$wpdb->suppress_errors( false );
		$play_id = $inserted ? (int) $wpdb->insert_id : 0;
		if ( ! $play_id ) {
			$wpdb->query( 'ROLLBACK' );
			// race: درخواست همزمان با همان کلید زودتر نوشت (UNIQUE) ⇒ duplicate، نه خطا
			$dup = self::duplicate_response( $student_id, $key, $lesson_id );
			return $dup ?: self::fail( STP_Authorization::E_DATABASE, 'session_insert_failed' );
		}

		// پیمانِ پایانیِ بازی (جدول مستقل — تصمیم D3). در همان تراکنش.
		if ( ! empty( $pledge ) ) {
			self::save_game_pledge( $student_id, $play_id, $package_id, $lesson_id, $pledge );
		}

		$saved_reflections = 0;
		$progress_updated  = false;
		if ( $completed ) {
			$texts = [];
			foreach ( [ 'final_reflection', 'mentor_question', 'gift_message', 'empathy_text', 'misconception_summary' ] as $k ) {
				$t = trim( (string) ( $reflections[ $k ] ?? '' ) );
				if ( $t === '' ) continue;
				$texts[ $k ] = function_exists( 'mb_substr' ) ? mb_substr( $t, 0, self::MAX_TEXT_LEN, 'UTF-8' ) : substr( $t, 0, self::MAX_TEXT_LEN );
			}
			foreach ( $texts as $k => $t ) {
				$wpdb->suppress_errors( true );
				$ok = $wpdb->insert( $p . 'stp_reflections', [
					'clue_id' => 0, 'lesson_id' => $lesson_id, 'student_id' => $student_id,
					'response' => wp_kses_post( "[{$k}] " . $t ), 'created_at' => $now,
					'play_session_id' => $play_id, 'reflection_key' => $k, 'dedupe_key' => 'ps' . $play_id . ':' . $k,
				] );
				$wpdb->suppress_errors( false );
				if ( ! $ok ) { $wpdb->query( 'ROLLBACK' ); return self::fail( STP_Authorization::E_DATABASE, 'reflection_insert_failed' ); }
				$saved_reflections++;
			}

			$perf = $scores ? max( 0, min( 100, (int) round( array_sum( $scores ) / count( $scores ) ) ) ) : 0;
			$open_sql = '(' . STP_Progress_State::sql_in( STP_Progress_State::UNLOCKED, 'status' ) . ' OR ' . STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'status' ) . ')';
			$upd = $wpdb->query( $wpdb->prepare(
				"UPDATE {$p}stp_lesson_progress
				 SET status = %s, submitted_at = COALESCE(submitted_at, %s), session_id = %d,
				     score = CASE WHEN score > %d THEN score ELSE %d END
				 WHERE id = %d AND {$open_sql}",
				STP_Progress_State::PENDING_REVIEW, $now, $play_id, $perf, $perf, (int) $progress->id ) );
			if ( $upd === false ) { $wpdb->query( 'ROLLBACK' ); return self::fail( STP_Authorization::E_DATABASE, 'progress_update_failed' ); }
			if ( (int) $upd !== 1 ) {
				// progress در فاصلهٔ بررسی و نوشتن تأیید شده (یا تغییر کرده): approved هرگز برنمی‌گردد
				$wpdb->query( 'ROLLBACK' );
				$cur = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$p}stp_lesson_progress WHERE id = %d", (int) $progress->id ) );
				return ( $cur && STP_Progress_State::is_approved( $cur->status ) )
					? self::fail( STP_Authorization::E_ALREADY_REVIEWED, 'already_reviewed' )
					: self::fail( STP_Authorization::E_INVALID_STATE, 'progress_update_failed' );
			}
			$progress_updated = true;
		}

		if ( class_exists( 'STP_Reflection_DB' ) ) {
			STP_Reflection_DB::log_event( $student_id, [
				'event_type' => 'play_session_completed', 'lesson_id' => $lesson_id,
				'event_data' => wp_json_encode( [ 'skill_id' => $skill_id, 'scores' => $scores, 'play_id' => $play_id, 'completed' => (bool) $completed ], JSON_UNESCAPED_UNICODE ),
				'dedupe_key' => 'play_session_completed:' . $play_id,
			] );
		}
		$wpdb->query( 'COMMIT' );

		// ── بعد از COMMIT ────────────────────────────────────────────
		if ( $progress_updated ) {
			$cfg = STP_Config::all();
			if ( $cfg['notify_coach_on_completion'] && class_exists( 'STP_Notify' ) ) {
				$coach_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT coach_id FROM {$p}stp_enrollments WHERE id = %d", $enrollment_id ) );
				if ( $coach_id > 0 ) {
					$sname = (string) $wpdb->get_var( $wpdb->prepare( "SELECT display_name FROM {$wpdb->users} WHERE ID = %d", $student_id ) );
					$ltitle = (string) $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$p}stp_lessons WHERE id = %d", $lesson_id ) );
					STP_Notify::push( $coach_id, '⏳ نتیجهٔ جدید منتظر بازخورد شماست',
						sprintf( '«%s» درس «%s» را کامل کرد.', $sname, $ltitle ), 'info',
						admin_url( 'admin.php?page=stp-reflections&lesson_id=' . $lesson_id ), false, 'pending_review:' . (int) $progress->id );
				}
			}
			do_action( 'stp_lesson_completed', $student_id, $lesson_id, (int) $progress->id, $play_id );
		}
		if ( class_exists( 'STP_Observability' ) ) {
			STP_Observability::log( 'play_session_recorded', [ 'object_type' => 'play_session', 'object_id' => $play_id,
				'lesson_id' => $lesson_id, 'enrollment_id' => $enrollment_id, 'completed' => (bool) $completed ] );
		}

		return self::success_result( $student_id, $lesson_id, $enrollment_id, $key, $play_id, false, (bool) $completed, $saved_reflections, $progress_updated );
	}

	/** پاسخ duplicate (بدون هیچ mutation) اگر کلید قبلاً ثبت شده باشد. */
	private static function duplicate_response( int $student_id, string $key, int $lesson_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, lesson_id, enrollment_id, completed FROM {$wpdb->prefix}stp_play_sessions
			 WHERE student_id = %d AND idempotency_key = %s ORDER BY id ASC LIMIT 1", $student_id, $key ) );
		if ( ! $row ) return null;
		if ( (int) $row->lesson_id !== $lesson_id ) return self::fail( STP_Authorization::E_INVALID_INPUT, 'key_reuse' );
		$saved = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_reflections WHERE play_session_id = %d", (int) $row->id ) );
		return self::success_result( $student_id, $lesson_id, (int) $row->enrollment_id, $key, (int) $row->id, true, (bool) $row->completed, $saved, false );
	}

	private static function success_result( int $student_id, int $lesson_id, int $enrollment_id, string $key, int $play_id, bool $duplicate, bool $completed, int $saved, bool $progress_updated ): array {
		$view = STP_Review_Service::progress_view( $student_id, $lesson_id );
		$progress = STP_API_Contract::progress( $view['progress'], STP_Progress_State::is_approved( $view['progress']->status ?? '' ) ? $view['review'] : null );
		$code = $duplicate ? 'duplicate' : ( $completed ? 'recorded' : 'recorded_incomplete' );
		return [ 'ok' => true, 'code' => $code, 'reason' => '', 'message' => STP_API_Contract::default_message( $code ),
			'data' => STP_API_Contract::completion( [
				'session_id' => $play_id, 'lesson_id' => $lesson_id, 'enrollment_id' => $enrollment_id, 'idempotency_key' => $key,
				'duplicate' => $duplicate, 'completed' => $completed, 'reflections_saved' => $saved, 'progress' => $progress ] ),
			// فیلدهای legacy برای بازی‌های کامپایل‌شده‌ی قبلی و اسکریپت‌های staging
			'legacy' => [ 'id' => $play_id, 'duplicate' => $duplicate, 'enrollment_found' => true,
				'reflections' => $saved, 'progress_updated' => $progress_updated ],
		];
	}

	/** ثبت یک اجرای بازی‌درس (REST). */
	public static function handle( WP_REST_Request $req ) {
		$student_id = get_current_user_id();
		if ( ! $student_id ) return STP_API_Contract::error( 'unauthorized', self::reason_messages()['not_logged_in'] );
		// بررسی امنیتی origin: فقط درخواست‌های هم‌دامنه پذیرفته می‌شوند
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( $origin ) {
			$site_origin = home_url( '', is_ssl() ? 'https' : 'http' );
			// حذف trailing slash برای مقایسه یکسان
			$site_origin = untrailingslashit( $site_origin );
			$origin = untrailingslashit( $origin );
			if ( $origin !== $site_origin ) {
				// در حالت debug جزئیات بیشتری log شود
				if ( class_exists( 'STP_Observability' ) ) {
					STP_Observability::log( 'origin_mismatch', [ 'received' => $origin, 'expected' => $site_origin ] );
				}
				return STP_API_Contract::error( 'forbidden', 'درخواست از دامنه غیرمجاز ارسال شده است.' );
			}
		}
		// اگر هدر Origin وجود نداشت، می‌توانیم هدر Referer را نیز چک کنیم (اختیاری)
		// زیرا درخواست‌های same-origin ممکن است Origin نداشته باشند.
		$body = $req->get_json_params();
		if ( ! is_array( $body ) ) return STP_API_Contract::error( 'invalid_input', self::reason_messages()['bad_payload'] );
		$res = self::record( $student_id, $body, intval( $req->get_param( 'ctx_lesson' ) ) );
		if ( $res['ok'] ) return STP_API_Contract::success( $res['code'], $res['data'], $res['message'], $res['legacy'] );
		return STP_API_Contract::error( $res['code'], $res['message'], [ 'reason' => $res['reason'] ] );
	}

	/**
	 * پیشنهاد درس بعدی بر اساس آخرین جلسه تکمیل شده
	 * @param int $student_id
	 * @return array{ok:bool, lesson_id:int, title:string, reason:string}
	 */
	public static function suggest_next_lesson( int $student_id ): array {
		global $wpdb;
		$p = $wpdb->prefix;
		// آخرین جلسه بازی تکمیل شده
		$last = $wpdb->get_row( $wpdb->prepare(
			"SELECT lesson_id FROM {$p}stp_play_sessions WHERE student_id = %d AND completed = 1 ORDER BY created_at DESC LIMIT 1",
			$student_id
		) );
		if ( ! $last ) {
			// اگر هیچ جلسه‌ای ندارد، اولین درس منتشر شده
			$first = $wpdb->get_row( "SELECT id, title FROM {$p}stp_lessons WHERE status = 'published' ORDER BY course_id, lesson_number ASC LIMIT 1" );
			if ( $first ) {
				return [ 'ok' => true, 'lesson_id' => (int) $first->id, 'title' => (string) $first->title, 'reason' => 'اولین درس پیشنهادی' ];
			}
			return [ 'ok' => false, 'lesson_id' => 0, 'title' => '', 'reason' => 'هیچ درسی یافت نشد' ];
		}
		$last_lesson_id = (int) $last->lesson_id;
		// اطلاعات درس آخر
		$lesson_info = $wpdb->get_row( $wpdb->prepare(
			"SELECT course_id, lesson_number FROM {$p}stp_lessons WHERE id = %d",
			$last_lesson_id
		) );
		if ( ! $lesson_info ) {
			// fallback به اولین درس منتشر شده
			$first = $wpdb->get_row( "SELECT id, title FROM {$p}stp_lessons WHERE status = 'published' ORDER BY course_id, lesson_number ASC LIMIT 1" );
			if ( $first ) {
				return [ 'ok' => true, 'lesson_id' => (int) $first->id, 'title' => (string) $first->title, 'reason' => 'درس بعدی (fallback)' ];
			}
			return [ 'ok' => false, 'lesson_id' => 0, 'title' => '', 'reason' => 'هیچ درسی یافت نشد' ];
		}
		$course_id = (int) $lesson_info->course_id;
		$last_number = (int) $lesson_info->lesson_number;
		// یافتن درس بعدی در همان دوره با شماره درس بالاتر
		$next = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, title FROM {$p}stp_lessons WHERE course_id = %d AND lesson_number > %d AND status = 'published' ORDER BY lesson_number ASC LIMIT 1",
			$course_id, $last_number
		) );
		if ( $next ) {
			return [ 'ok' => true, 'lesson_id' => (int) $next->id, 'title' => (string) $next->title, 'reason' => 'درس بعدی در همین دوره' ];
		}
		// اگر درس بعدی در این دوره نبود، اولین درس از دوره بعدی (با course_id بالاتر) را پیدا کن
		$next_course = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, title FROM {$p}stp_lessons WHERE course_id > %d AND status = 'published' ORDER BY course_id, lesson_number ASC LIMIT 1",
			$course_id
		) );
		if ( $next_course ) {
			return [ 'ok' => true, 'lesson_id' => (int) $next_course->id, 'title' => (string) $next_course->title, 'reason' => 'درس بعدی در دوره بعد' ];
		}
		// اگر هیچ دوره بعدی نیست، به اولین درس برگرد
		$first = $wpdb->get_row( "SELECT id, title FROM {$p}stp_lessons WHERE status = 'published' ORDER BY course_id, lesson_number ASC LIMIT 1" );
		if ( $first ) {
			return [ 'ok' => true, 'lesson_id' => (int) $first->id, 'title' => (string) $first->title, 'reason' => 'اولین درس (چرخه کامل)' ];
		}
		return [ 'ok' => false, 'lesson_id' => 0, 'title' => '', 'reason' => 'هیچ درسی یافت نشد' ];
	}
}
