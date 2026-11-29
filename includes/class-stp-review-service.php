<?php
/**
 * STP_Review_Service — سرویس واحد review مربی (3.24)
 *
 * «یک predicate، چهار مصرف‌کننده»: counter داشبورد، فهرست پنل مربی، کارنامه و approval
 * همگی از همین کلاس می‌خوانند/می‌نویسند؛ بنابراین دیگر ممکن نیست نتیجه‌ای در UI دیده شود
 * ولی handler «پیدایش نکند».
 *
 * تعریف «قابل‌review» (reviewable):
 *   canonical(progress.status) = submitted (شامل aliasها)  AND  enrollment.status = active
 *   AND enrollment.student_id = progress.student_id  AND  lesson.course_id = enrollment.course_id
 *   AND enrollment.coach_id = مربی (مدیر: هر مربی)
 *
 * approval اتمیک و exactly-once است:
 *   START TRANSACTION → UPDATE شرطی (status ∈ submitted) → INSERT در stp_progress_reviews
 *   (UNIQUE progress_id) → شمارندهٔ enrollment → eventهای dedupe‌دار → COMMIT
 *   و فقط پس از COMMIT: unlock درس بعد، hook، اعلان. هر شکست ⇒ ROLLBACK و هیچ اثر جانبی.
 *
 * @since 3.25.0
 */
defined( 'ABSPATH' ) || exit;

class STP_Review_Service {

	public static function init(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	/* ══════════════════════════════════════════════════════════════
	 * ۱. predicate و queryهای مشترک
	 * ══════════════════════════════════════════════════════════════ */

	/** FROM/JOIN مشترک برای همهٔ queryهای review. */
	private static function base_from(): string {
		global $wpdb; $p = $wpdb->prefix;
		return "FROM {$p}stp_lesson_progress lp
			JOIN {$p}stp_enrollments e ON e.id = lp.enrollment_id AND e.student_id = lp.student_id AND e.status = 'active'
			JOIN {$p}stp_lessons l ON l.id = lp.lesson_id AND l.course_id = e.course_id
			JOIN {$p}users u ON u.ID = lp.student_id";
	}

	/** scope مربی برای کاربر: مدیر ⇒ همه (0)، مربی ⇒ خودش، غیر ⇒ null (بدون دسترسی). */
	public static function coach_scope( int $user_id ): ?int {
		if ( $user_id < 1 ) return null;
		if ( STP_Authorization::is_manager( $user_id ) ) return 0;
		if ( user_can( $user_id, 'stp_approve_attempt' ) || user_can( $user_id, 'stp_view_all_attempts' ) ) return $user_id;
		return null;
	}

	/** شمارندهٔ «منتظر بازخورد من» — coach_id=0 یعنی همهٔ مربی‌ها (مدیر). */
	public static function count_pending( int $coach_id = 0 ): int {
		global $wpdb;
		$where = STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'lp.status' );
		$args = [];
		if ( $coach_id > 0 ) { $where .= ' AND e.coach_id = %d'; $args[] = $coach_id; }
		$sql = "SELECT COUNT(*) " . self::base_from() . " WHERE {$where}";
		return (int) $wpdb->get_var( $args ? $wpdb->prepare( $sql, ...$args ) : $sql );
	}

	/** صف کار مربی: همهٔ نتیجه‌های pending (قدیمی‌ترین اول). */
	public static function list_pending( int $coach_id = 0, int $limit = 100 ): array {
		global $wpdb;
		$where = STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'lp.status' );
		$args = [];
		if ( $coach_id > 0 ) { $where .= ' AND e.coach_id = %d'; $args[] = $coach_id; }
		$args[] = max( 1, min( 500, $limit ) );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT lp.id AS progress_id, lp.student_id, lp.lesson_id, lp.enrollment_id, lp.status, lp.submitted_at, lp.session_id,
			        u.display_name AS student_name, l.title AS lesson_title, l.lesson_number
			 " . self::base_from() . " WHERE {$where}
			 ORDER BY lp.submitted_at ASC, lp.id ASC LIMIT %d", ...$args ) ) ?: [];
		$out = [];
		foreach ( $rows as $r ) {
			$out[] = [
				'progress_id' => (int) $r->progress_id, 'student_id' => (int) $r->student_id, 'student_name' => (string) $r->student_name,
				'lesson_id' => (int) $r->lesson_id, 'lesson_title' => (string) $r->lesson_title, 'lesson_number' => (int) $r->lesson_number,
				'enrollment_id' => (int) $r->enrollment_id, 'submitted_at' => (string) $r->submitted_at, 'session_id' => (int) $r->session_id,
				'state' => STP_Progress_State::ui_state( $r ),
			];
		}
		return $out;
	}

	/** تعداد pending به تفکیک درس (برای نمایش کنار انتخاب درس). یک query. */
	public static function pending_counts_by_lesson( int $coach_id = 0 ): array {
		global $wpdb;
		$where = STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'lp.status' );
		$args = [];
		if ( $coach_id > 0 ) { $where .= ' AND e.coach_id = %d'; $args[] = $coach_id; }
		$sql = "SELECT lp.lesson_id, COUNT(*) AS c " . self::base_from() . " WHERE {$where} GROUP BY lp.lesson_id";
		$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, ...$args ) : $sql ) ?: [];
		$out = [];
		foreach ( $rows as $r ) $out[ (int) $r->lesson_id ] = (int) $r->c;
		return $out;
	}

	/**
	 * نتیجه‌های یک درس برای مربی (pending و reviewed)، با متن نهایی و feedback.
	 * تعداد query ثابت است (۳) و به تعداد دانش‌آموز وابسته نیست (بدون N+1).
	 */
	public static function list_for_lesson( int $coach_id, int $lesson_id ): array {
		global $wpdb; $p = $wpdb->prefix;
		if ( $lesson_id < 1 ) return [];
		$states = "(" . STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'lp.status' )
			. " OR " . STP_Progress_State::sql_in( STP_Progress_State::APPROVED, 'lp.status' ) . ")";
		$args = [ $lesson_id ];
		$coach_sql = '';
		if ( $coach_id > 0 ) { $coach_sql = ' AND e.coach_id = %d'; $args[] = $coach_id; }
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT lp.id AS progress_id, lp.student_id, lp.lesson_id, lp.enrollment_id, lp.status, lp.submitted_at, lp.approved_at,
			        lp.session_id, lp.score, lp.mentor_grade, lp.notes,
			        u.display_name AS student_name,
			        pr.id AS review_id, pr.grade AS review_grade, pr.feedback AS review_feedback, pr.created_at AS review_at, pr.coach_id AS review_coach
			 " . self::base_from() . "
			 LEFT JOIN {$p}stp_progress_reviews pr ON pr.progress_id = lp.id
			 WHERE lp.lesson_id = %d AND {$states}{$coach_sql}
			 ORDER BY (CASE WHEN " . STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'lp.status' ) . " THEN 0 ELSE 1 END) ASC,
			          lp.submitted_at ASC, lp.id ASC", ...$args ) ) ?: [];
		if ( ! $rows ) return [];

		// همهٔ متن‌های نهایی (clue_id=0) در یک query
		$student_ids = array_values( array_unique( array_map( static function ( $r ) { return (int) $r->student_id; }, $rows ) ) );
		$ph = implode( ',', array_fill( 0, count( $student_ids ), '%d' ) );
		$texts = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, student_id, response, play_session_id, reflection_key, created_at
			 FROM {$p}stp_reflections WHERE lesson_id = %d AND clue_id = 0 AND student_id IN ({$ph}) ORDER BY id ASC",
			$lesson_id, ...$student_ids ) ) ?: [];
		$by_student = [];
		foreach ( $texts as $t ) $by_student[ (int) $t->student_id ][] = $t;

		$out = [];
		foreach ( $rows as $r ) {
			$review = null;
			if ( $r->review_id ) {
				$review = (object) [ 'id' => (int) $r->review_id, 'grade' => $r->review_grade, 'feedback' => $r->review_feedback,
					'created_at' => $r->review_at, 'coach_id' => (int) $r->review_coach ];
			} elseif ( STP_Progress_State::is_approved( $r->status ) && ! empty( $r->mentor_grade ) ) {
				// approvalهای قبل از 3.24 (بدون ردیف review): از خود progress خوانده می‌شود
				$review = (object) [ 'id' => 0, 'grade' => $r->mentor_grade, 'feedback' => (string) $r->notes,
					'created_at' => $r->approved_at, 'coach_id' => 0 ];
			}
			$out[] = [
				'progress_id' => (int) $r->progress_id, 'student_id' => (int) $r->student_id, 'student_name' => (string) $r->student_name,
				'lesson_id' => (int) $r->lesson_id, 'enrollment_id' => (int) $r->enrollment_id,
				'state' => STP_Progress_State::ui_state( $r ),
				'submitted_at' => (string) $r->submitted_at, 'approved_at' => (string) $r->approved_at,
				'session_id' => (int) $r->session_id, 'score' => (int) $r->score,
				'texts' => self::group_final_texts( $by_student[ (int) $r->student_id ] ?? [], (int) $r->session_id ),
				'review' => $review,
			];
		}
		return $out;
	}

	/** یک progress برای نمایش (کارنامه/REST): ردیف + review. */
	public static function progress_view( int $student_id, int $lesson_id ): array {
		global $wpdb; $p = $wpdb->prefix;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT lp.* FROM {$p}stp_lesson_progress lp
			 JOIN {$p}stp_enrollments e ON e.id = lp.enrollment_id AND e.student_id = lp.student_id
			 WHERE lp.student_id = %d AND lp.lesson_id = %d
			 ORDER BY (CASE WHEN e.status='active' THEN 0 ELSE 1 END) ASC, lp.id DESC LIMIT 1", $student_id, $lesson_id ) );
		$review = null;
		if ( $row ) {
			$review = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$p}stp_progress_reviews WHERE progress_id = %d", (int) $row->id ) );
			if ( ! $review && STP_Progress_State::is_approved( $row->status ) && ! empty( $row->mentor_grade ) ) {
				$review = (object) [ 'id' => 0, 'coach_id' => 0, 'grade' => $row->mentor_grade, 'feedback' => (string) $row->notes, 'created_at' => $row->approved_at ];
			}
		}
		return [ 'progress' => $row ?: null, 'review' => $review ];
	}

	public static function text_labels(): array {
		return [
			'final_reflection'      => 'تأمل نهایی',
			'mentor_question'       => 'پرسش از مربی',
			'gift_message'          => 'پیام هدیه',
			'empathy_text'          => 'متن همدلی',
			'misconception_summary' => 'نکته‌های مرور',
			'legacy'                => 'پاسخ ثبت‌شده',
		];
	}

	/** متن‌های نهایی همان session مرتبط با progress (یا آخرین گروه legacy). */
	public static function group_final_texts( array $rows, int $preferred_session_id ): array {
		if ( ! $rows ) return [];
		$sessions = [];
		foreach ( $rows as $r ) $sessions[ (int) $r->play_session_id ] = true;
		if ( $preferred_session_id > 0 && ! isset( $sessions[ $preferred_session_id ] ) ) return [];
		$pick = $preferred_session_id > 0 ? $preferred_session_id : max( array_keys( $sessions ) );
		$labels = self::text_labels();
		$out = [];
		foreach ( $rows as $r ) {
			if ( (int) $r->play_session_id !== $pick ) continue;
			$key  = (string) ( $r->reflection_key ?: 'legacy' );
			$text = preg_replace( '/^\[[^\]]+\]\s*/u', '', (string) $r->response );
			if ( trim( $text ) === '' ) continue;
			$out[] = [ 'key' => $key, 'label' => $labels[ $key ] ?? $labels['legacy'], 'text' => $text ];
		}
		return $out;
	}

	/* ══════════════════════════════════════════════════════════════
	 * ۲. approval — اتمیک و exactly-once
	 * ══════════════════════════════════════════════════════════════ */

	public static function messages(): array {
		return [
			'approved'         => 'بازخورد شما ثبت شد و وضعیت درس تأیید شد.',
			'already_reviewed' => 'این نتیجه قبلاً بررسی و تأیید شده است؛ تغییری ثبت نشد.',
			'not_found'        => 'نتیجهٔ درس برای این دانش‌آموز پیدا نشد.',
			'forbidden'        => 'این دانش‌آموز به شما assigned نیست؛ اجازهٔ بررسی ندارید.',
			'unauthorized'     => 'برای ثبت بازخورد باید با نقش مربی وارد شده باشید.',
			'invalid_state'    => 'این درس هنوز در وضعیت «منتظر بازخورد مربی» نیست؛ تغییری ثبت نشد.',
			'invalid_input'    => 'اطلاعات فرم نامعتبر است؛ تغییری ثبت نشد.',
			'database_failure' => 'ثبت در پایگاه داده ناموفق بود؛ هیچ تغییری اعمال نشد. لطفاً بعداً دوباره تلاش کنید.',
		];
	}

	public static function reason_messages(): array {
		return [
			'grade_invalid'      => 'سطح ارزیابی نامعتبر است. یکی از سه گزینه را انتخاب کنید.',
			'feedback_too_long'  => 'متن بازخورد از حد مجاز طولانی‌تر است.',
			'feedback_required'  => 'نوشتن یک بازخورد کوتاه الزامی است.',
			'progress_mismatch'  => 'شناسهٔ ارسالی با دانش‌آموز/درس همخوانی ندارد.',
			'not_completed'      => 'دانش‌آموز هنوز این درس را کامل نکرده است.',
			'not_started'        => 'این درس هنوز شروع نشده است.',
			'schema_not_ready'   => 'به‌روزرسانی پایگاه داده کامل نشده است.',
			'status_invalid'     => 'وضعیت ثبت‌شدهٔ درس ناشناخته است و باید توسط مدیر بررسی شود.',
		];
	}

	public static function sanitize_feedback( $raw ): string {
		$t = sanitize_textarea_field( (string) $raw );  // unslash فقط در مسیر فرم انجام می‌شود (process_form)
		$t = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $t );
		$t = preg_replace( "/\n{3,}/", "\n\n", (string) $t );
		return trim( (string) $t );
	}

	private static function fail( string $code, string $reason = '', array $extra = [] ): array {
		$msgs = self::messages(); $r = self::reason_messages();
		return array_merge( [ 'ok' => false, 'code' => $code, 'reason' => $reason,
			'message' => ( $reason !== '' && isset( $r[ $reason ] ) ) ? $r[ $reason ] : ( $msgs[ $code ] ?? STP_API_Contract::default_message( $code ) ),
			'data' => null ], $extra );
	}

	/** شواهد وجود completion واقعی (session کامل‌شده یا reflection نهایی). */
	public static function has_completion_evidence( $lp ): bool {
		global $wpdb; $p = $wpdb->prefix;
		if ( (int) $lp->session_id > 0 ) {
			$ok = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$p}stp_play_sessions WHERE id = %d AND student_id = %d AND lesson_id = %d AND completed = 1",
				(int) $lp->session_id, (int) $lp->student_id, (int) $lp->lesson_id ) );
			if ( $ok ) return true;
		}
		$s = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_play_sessions WHERE student_id = %d AND lesson_id = %d AND completed = 1
			 AND ( enrollment_id = %d OR enrollment_id = 0 )", (int) $lp->student_id, (int) $lp->lesson_id, (int) $lp->enrollment_id ) );
		if ( $s ) return true;
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_reflections r
			 JOIN {$p}stp_play_sessions ps ON ps.id = r.play_session_id AND ps.completed = 1
			 WHERE r.student_id = %d AND r.lesson_id = %d AND r.clue_id = 0
			   AND ( ps.enrollment_id = %d OR ps.enrollment_id = 0 )",
			(int) $lp->student_id, (int) $lp->lesson_id, (int) $lp->enrollment_id ) );
	}

	/** progress legacy (unlocked) با شواهد completion → submitted؛ اتمیک، شرطی و auditشده. */
	private static function heal_legacy( $lp, int $actor_id ): bool {
		global $wpdb;
		$n = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}stp_lesson_progress SET status = %s, submitted_at = COALESCE(submitted_at, %s)
			 WHERE id = %d AND " . STP_Progress_State::sql_in( STP_Progress_State::UNLOCKED, 'status' ),
			STP_Progress_State::PENDING_REVIEW, current_time( 'mysql' ), (int) $lp->id ) );
		if ( (int) $n === 1 && class_exists( 'STP_Observability' ) ) {
			STP_Observability::log( 'legacy_progress_healed', [ 'object_type' => 'lesson_progress', 'object_id' => (int) $lp->id,
				'prior_status' => (string) $lp->status, 'new_status' => STP_Progress_State::PENDING_REVIEW, 'actor_id' => $actor_id ], 'warning' );
		}
		return (int) $n === 1;
	}

	/** رویداد را دقیقاً یک‌بار ثبت می‌کند؛ true یعنی «الان یا قبلاً ثبت شده». */
	private static function event_once( int $student_id, array $data ): bool {
		global $wpdb;
		STP_Reflection_DB::log_event( $student_id, $data );
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_report_events WHERE dedupe_key = %s", substr( (string) $data['dedupe_key'], 0, 80 ) ) );
	}

	/**
	 * تأیید نتیجهٔ یک دانش‌آموز توسط مربی assigned (یا مدیر).
	 * @return array{ok:bool, code:string, reason:string, message:string, data:?array}
	 */
	public static function approve( int $actor_id, int $student_id, int $lesson_id, string $grade, $feedback_raw = '', int $expected_progress_id = 0 ): array {
		global $wpdb; $p = $wpdb->prefix;

		if ( ! STP_Schema::is_ready() ) return self::fail( STP_Authorization::E_DATABASE, 'schema_not_ready' );
		if ( $actor_id < 1 ) return self::fail( STP_Authorization::E_UNAUTHORIZED );
		if ( ! STP_Authorization::is_manager( $actor_id ) && ! user_can( $actor_id, 'stp_approve_attempt' ) ) {
			return self::fail( STP_Authorization::E_UNAUTHORIZED );
		}
		if ( $student_id < 1 || $lesson_id < 1 ) return self::fail( STP_Authorization::E_INVALID_INPUT );
		if ( ! STP_Config::is_valid_grade( $grade ) ) return self::fail( STP_Authorization::E_INVALID_INPUT, 'grade_invalid' );

		$cfg = STP_Config::all();
		$feedback = self::sanitize_feedback( $feedback_raw );
		if ( $cfg['feedback_required'] && $feedback === '' ) return self::fail( STP_Authorization::E_INVALID_INPUT, 'feedback_required' );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $feedback, 'UTF-8' ) : strlen( $feedback );
		if ( $len > $cfg['feedback_max_len'] ) return self::fail( STP_Authorization::E_INVALID_INPUT, 'feedback_too_long' );

		// ۱) یافتن progress؛ در لینک صف، progress_id selector اصلی است.
		$progress_where = $expected_progress_id > 0 ? 'lp.id = %d' : 'lp.student_id = %d AND lp.lesson_id = %d';
		$progress_args  = $expected_progress_id > 0 ? [ $expected_progress_id ] : [ $student_id, $lesson_id ];
		$lp = $wpdb->get_row( $wpdb->prepare(
			"SELECT lp.*, e.course_id, e.coach_id AS enrollment_coach, l.lesson_number, l.title AS lesson_title
			 FROM {$p}stp_lesson_progress lp
			 JOIN {$p}stp_enrollments e ON e.id = lp.enrollment_id AND e.student_id = lp.student_id AND e.status = 'active'
			 JOIN {$p}stp_lessons l ON l.id = lp.lesson_id AND l.course_id = e.course_id
			 WHERE {$progress_where} ORDER BY lp.id DESC LIMIT 1", ...$progress_args ) );
		if ( ! $lp ) return self::fail( STP_Authorization::E_NOT_FOUND );
		if ( (int) $lp->student_id !== $student_id || (int) $lp->lesson_id !== $lesson_id ) return self::fail( STP_Authorization::E_INVALID_INPUT, 'progress_mismatch' );

		// ۲) مجوز سطح-شیء (رابطهٔ assigned)
		if ( ! STP_Authorization::review_enrollment( $actor_id, $student_id, $lesson_id ) ) {
			if ( class_exists( 'STP_Observability' ) ) STP_Observability::log( 'review_denied', [ 'object_type' => 'lesson_progress', 'object_id' => (int) $lp->id, 'actor_id' => $actor_id ], 'warning' );
			return self::fail( STP_Authorization::E_FORBIDDEN );
		}

		// ۳) state machine
		$canon = STP_Progress_State::normalize( $lp->status );
		if ( $canon === STP_Progress_State::APPROVED ) return self::fail( STP_Authorization::E_ALREADY_REVIEWED );
		if ( $canon === STP_Progress_State::INVALID )  return self::fail( STP_Authorization::E_INVALID_STATE, 'status_invalid' );
		if ( $canon === STP_Progress_State::LOCKED )   return self::fail( STP_Authorization::E_INVALID_STATE, 'not_started' );
		if ( $canon === STP_Progress_State::UNLOCKED ) {
			if ( ! self::has_completion_evidence( $lp ) ) return self::fail( STP_Authorization::E_INVALID_STATE, 'not_completed' );
				if ( ! self::heal_legacy( $lp, $actor_id ) ) return self::fail( STP_Authorization::E_INVALID_STATE, 'not_completed' );
				$lp->status = STP_Progress_State::PENDING_REVIEW; // همان درخواست می‌تواند approval را کامل کند.
		}

		// ۴) تراکنش
		$g   = STP_Config::grade( $grade );
		$now = current_time( 'mysql' );
		$real_growth = $g['real_growth'] ? 1 : 0;
		$wpdb->query( 'START TRANSACTION' );

		$upd = $wpdb->query( $wpdb->prepare(
			"UPDATE {$p}stp_lesson_progress
			 SET status = %s, approved_at = %s, mentor_grade = %s, notes = %s, real_growth = %d
			 WHERE id = %d AND " . STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'status' ),
			STP_Progress_State::APPROVED, $now, $grade, $feedback, $real_growth, (int) $lp->id ) );
		if ( $upd === false ) { $wpdb->query( 'ROLLBACK' ); return self::fail( STP_Authorization::E_DATABASE ); }
		if ( (int) $upd !== 1 ) {
			// شکست شرطی: درخواست دیگری زودتر تأیید کرده یا وضعیت عوض شده
			$wpdb->query( 'ROLLBACK' );
			$now_row = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$p}stp_lesson_progress WHERE id = %d", (int) $lp->id ) );
			return ( $now_row && STP_Progress_State::is_approved( $now_row->status ) )
				? self::fail( STP_Authorization::E_ALREADY_REVIEWED )
				: self::fail( STP_Authorization::E_INVALID_STATE );
		}

		$wpdb->suppress_errors( true );
		$ins = $wpdb->insert( $p . 'stp_progress_reviews', [
			'progress_id' => (int) $lp->id, 'enrollment_id' => (int) $lp->enrollment_id, 'lesson_id' => $lesson_id,
			'student_id' => $student_id, 'coach_id' => $actor_id, 'grade' => $grade, 'feedback' => $feedback,
			'prior_status' => (string) $lp->status, 'play_session_id' => (int) $lp->session_id, 'created_at' => $now,
		] );
		$wpdb->suppress_errors( false );
		if ( ! $ins ) {
			$wpdb->query( 'ROLLBACK' );
			$dup = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}stp_progress_reviews WHERE progress_id = %d", (int) $lp->id ) );
			return $dup ? self::fail( STP_Authorization::E_ALREADY_REVIEWED ) : self::fail( STP_Authorization::E_DATABASE );
		}
		$review_id = (int) $wpdb->insert_id;

		$c = $wpdb->query( $wpdb->prepare(
			"UPDATE {$p}stp_enrollments SET completed_lessons = completed_lessons + 1, last_lesson_at = %s WHERE id = %d",
			$now, (int) $lp->enrollment_id ) );
		if ( $c !== 1 ) { $wpdb->query( 'ROLLBACK' ); return self::fail( STP_Authorization::E_DATABASE ); }

		$ok_events = self::event_once( $student_id, [
			'event_type' => 'lesson_approved', 'course_id' => (int) $lp->course_id, 'lesson_id' => $lesson_id, 'score' => 0,
			'dedupe_key' => 'lesson_approved:' . (int) $lp->id ] );
		if ( $ok_events && $real_growth ) {
			$ok_events = self::event_once( $student_id, [
				'event_type' => 'real_growth_confirmed', 'course_id' => (int) $lp->course_id, 'lesson_id' => $lesson_id,
				'score' => (int) $g['growth_points'], 'dedupe_key' => 'real_growth_confirmed:' . (int) $lp->id ] );
		}
		if ( ! $ok_events ) { $wpdb->query( 'ROLLBACK' ); return self::fail( STP_Authorization::E_DATABASE ); }

		$next = class_exists( 'STP_DB_V2' ) ? STP_DB_V2::apply_next_lesson_unlock( (int) $lp->enrollment_id, (int) $lp->course_id, (int) $lp->lesson_number, $student_id ) : null;
		$wpdb->query( 'COMMIT' );

		// ۵) اثرهای بعد از COMMIT — فقط یک‌بار (چون تنها مسیرِ موفقِ transition همین‌جاست)
		if ( $next && ! empty( $next['schedule_at'] ) ) {
			if ( ! wp_next_scheduled( 'stp_unlock_lesson', [ (int) $next['lesson_id'], $student_id ] ) ) {
				wp_schedule_single_event( (int) $next['schedule_at'], 'stp_unlock_lesson', [ (int) $next['lesson_id'], $student_id ] );
			}
		}
		delete_user_meta( $student_id, "stp_growth_pending_{$lesson_id}" );
		do_action( 'stp_lesson_approved', $lesson_id, $student_id, (bool) $real_growth, false );
		if ( $cfg['notify_student_on_review'] && class_exists( 'STP_Notify' ) ) {
			STP_Notify::push( $student_id, '✅ بازخورد مربی ثبت شد',
				sprintf( 'بازخورد مربی برای درس «%s» تأیید شد: %s', (string) $lp->lesson_title, $g['label'] ),
				'success', '', false, 'review_approved:' . (int) $lp->id );
		}
		if ( class_exists( 'STP_Observability' ) ) {
			STP_Observability::log( 'lesson_review_approved', [ 'object_type' => 'lesson_progress', 'object_id' => (int) $lp->id,
				'student_id' => $student_id, 'lesson_id' => $lesson_id, 'grade' => $grade, 'review_id' => $review_id, 'prior_status' => (string) $lp->status ] );
		}

		$view = self::progress_view( $student_id, $lesson_id );
		return [ 'ok' => true, 'code' => 'approved', 'reason' => '', 'message' => self::messages()['approved'],
			'data' => [
				'progress' => STP_API_Contract::progress( $view['progress'], $view['review'] ),
				'growth'   => STP_API_Contract::growth( $grade ),
				'review_id' => $review_id,
			] ];
	}

	/* ══════════════════════════════════════════════════════════════
	 * ۳. مسیر فرم (admin-post) — nonce + redirect
	 * ══════════════════════════════════════════════════════════════ */

	/** منطق فرم بدون nonce/redirect تا قابل‌تست باشد. */
	public static function process_form( int $actor_id, array $post ): array {
		return self::approve(
			$actor_id,
			(int) ( $post['student_id'] ?? 0 ),
			(int) ( $post['lesson_id'] ?? 0 ),
			sanitize_key( (string) ( $post['grade'] ?? '' ) ),
			wp_unslash( (string) ( $post['feedback'] ?? '' ) ),
			(int) ( $post['progress_id'] ?? 0 )
		);
	}

	public static function handle_post(): void {
		if ( ! is_user_logged_in() ) wp_die( 'وارد نشده‌اید', 401 );
		check_admin_referer( 'stp_mentor_growth' );
		$res = self::process_form( get_current_user_id(), $_POST );
		$draft_key = class_exists( 'STP_Review_UI' ) ? STP_Review_UI::draft_key(
			get_current_user_id(), (int) ( $_POST['student_id'] ?? 0 ), (int) ( $_POST['lesson_id'] ?? 0 )
		) : '';
		if ( $draft_key !== '' && function_exists( 'set_transient' ) && ! $res['ok'] ) {
			$raw_draft = wp_unslash( (string) ( $_POST['feedback'] ?? '' ) );
			$max_draft = STP_Config::feedback_max_len();
			$draft = function_exists( 'mb_substr' ) ? mb_substr( $raw_draft, 0, $max_draft ) : substr( $raw_draft, 0, $max_draft * 4 );
			set_transient( $draft_key, $draft, 30 * MINUTE_IN_SECONDS );
		} elseif ( $draft_key !== '' && function_exists( 'delete_transient' ) && $res['ok'] ) {
			delete_transient( $draft_key );
		}
		$back = wp_get_referer() ?: home_url( '/' );
		$back = remove_query_arg( [ 'stp_review', 'stp_review_reason' ], $back );
		$args = [ 'stp_review' => $res['ok'] ? 'approved' : $res['code'] ];
		if ( ! $res['ok'] && $res['reason'] !== '' ) $args['stp_review_reason'] = $res['reason'];
		wp_safe_redirect( add_query_arg( $args, $back ) );
		exit;
	}

	/* ══════════════════════════════════════════════════════════════
	 * ۴. REST
	 * ══════════════════════════════════════════════════════════════ */
	public static function rest_logged_in(): bool {
		return is_user_logged_in() && get_current_user_id() > 0;
	}

	public static function rest_coach(): bool {
		return self::rest_logged_in() && self::coach_scope( get_current_user_id() ) !== null;
	}

	public static function rest_student_or_coach(): bool {
		return self::rest_logged_in();
	}

	public static function register_routes(): void {
		register_rest_route( 'stp/v2', '/reviews/pending', [
			'methods' => 'GET', 'callback' => [ __CLASS__, 'rest_pending' ], 'permission_callback' => [ __CLASS__, 'rest_coach' ],
		] );
		register_rest_route( 'stp/v2', '/reviews', [
			'methods' => 'POST', 'callback' => [ __CLASS__, 'rest_approve' ], 'permission_callback' => [ __CLASS__, 'rest_coach' ],
		] );
		register_rest_route( 'stp/v2', '/progress/(?P<lesson_id>\d+)', [
			'methods' => 'GET', 'callback' => [ __CLASS__, 'rest_progress' ], 'permission_callback' => [ __CLASS__, 'rest_student_or_coach' ],
		] );
	}

	public static function rest_pending( $req ) {
		$uid = get_current_user_id();
		if ( $uid < 1 ) return STP_API_Contract::error( 'unauthorized' );
		$scope = self::coach_scope( $uid );
		if ( $scope === null ) return STP_API_Contract::error( 'unauthorized' );
		return STP_API_Contract::success( 'listed', [
			'count' => self::count_pending( $scope ),
			'items' => self::list_pending( $scope, 100 ),
		] );
	}

	public static function rest_approve( $req ) {
		$uid = get_current_user_id();
		if ( $uid < 1 ) return STP_API_Contract::error( 'unauthorized' );
		$b = $req->get_json_params();
		if ( ! is_array( $b ) ) $b = (array) $req->get_body_params();
		$res = self::approve( $uid, (int) ( $b['student_id'] ?? 0 ), (int) ( $b['lesson_id'] ?? 0 ),
			sanitize_key( (string) ( $b['grade'] ?? '' ) ), $b['feedback'] ?? '', (int) ( $b['progress_id'] ?? 0 ) );
		if ( $res['ok'] ) return STP_API_Contract::success( 'approved', $res['data'], $res['message'] );
		return STP_API_Contract::error( $res['code'], $res['message'], $res['reason'] !== '' ? [ 'reason' => $res['reason'] ] : [] );
	}

	public static function rest_progress( $req ) {
		$uid = get_current_user_id();
		if ( $uid < 1 ) return STP_API_Contract::error( 'unauthorized' );
		$lesson_id  = (int) $req['lesson_id'];
		$student_id = (int) ( $req->get_param( 'student_id' ) ?: $uid );
		if ( ! STP_Authorization::can_view_student( $uid, $student_id, $lesson_id ) ) return STP_API_Contract::error( 'forbidden' );
		$v = self::progress_view( $student_id, $lesson_id );
		if ( ! $v['progress'] ) return STP_API_Contract::error( 'not_found' );
		$review = STP_Progress_State::is_approved( $v['progress']->status ) ? $v['review'] : null;   // feedback فقط پس از approval
		return STP_API_Contract::success( 'fetched', [ 'progress' => STP_API_Contract::progress( $v['progress'], $review ) ] );
	}
}
