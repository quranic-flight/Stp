<?php
/**
 * STP_Authorization — مجوز سطح-شیء (object-level) و ماتریس دسترسی نقش‌ها — 3.24
 *
 * قاعدهٔ اصلی: شناسهٔ lesson_id / student_id / progress_id در URL یا payload هرگز
 * به‌تنهایی مجوز نیست. رابطهٔ معتبر همیشه از مسیر
 *     enrollment (فعال) → course → lesson   و   enrollment.coach_id
 * تأیید می‌شود. یک تعریف واحد برای read و write استفاده می‌شود.
 *
 * @since 3.24.0
 */
defined( 'ABSPATH' ) || exit;

class STP_Authorization {

	/* ── کدهای خطای قرارداد (تنها فهرست رسمی) ───────────────────────── */
	const E_NOT_FOUND        = 'not_found';
	const E_UNAUTHORIZED     = 'unauthorized';      // ورود نکرده یا capability ندارد (401/403)
	const E_FORBIDDEN        = 'forbidden';         // شیء وجود دارد ولی رابطهٔ مجاز ندارد (403)
	const E_ALREADY_REVIEWED = 'already_reviewed';  // 409
	const E_INVALID_STATE    = 'invalid_state';     // 409
	const E_INVALID_INPUT    = 'invalid_input';     // 400
	const E_DATABASE         = 'database_failure';  // 500

	public static function error_codes(): array {
		return [ self::E_NOT_FOUND, self::E_UNAUTHORIZED, self::E_FORBIDDEN, self::E_ALREADY_REVIEWED,
			self::E_INVALID_STATE, self::E_INVALID_INPUT, self::E_DATABASE ];
	}

	/** کاربر «مدیر شجره‌طیبه» است؟ (به user_id صریح وابسته است تا قابل‌تست باشد.) */
	public static function is_manager( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'manage_stp_users' );
	}

	/**
	 * enrollment فعالِ دانش‌آموز در دورهٔ این درس که به این مربی assigned است.
	 * @return object|null  {id, course_id, coach_id}
	 */
	public static function coach_assigned_enrollment( int $coach_id, int $student_id, int $lesson_id ) {
		global $wpdb;
		if ( $coach_id < 1 || $student_id < 1 || $lesson_id < 1 ) return null;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT e.id, e.course_id, e.coach_id
			 FROM {$wpdb->prefix}stp_enrollments e
			 JOIN {$wpdb->prefix}stp_lessons l ON l.course_id = e.course_id
			 WHERE e.student_id = %d AND l.id = %d AND e.coach_id = %d AND e.status = 'active'
			 LIMIT 1",
			$student_id, $lesson_id, $coach_id
		) );
		return $row ?: null;
	}

	/** enrollment فعال بدون توجه به مربی (برای مدیر). */
	public static function active_enrollment_for_lesson( int $student_id, int $lesson_id ) {
		global $wpdb;
		if ( $student_id < 1 || $lesson_id < 1 ) return null;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT e.id, e.course_id, e.coach_id
			 FROM {$wpdb->prefix}stp_enrollments e
			 JOIN {$wpdb->prefix}stp_lessons l ON l.course_id = e.course_id
			 WHERE e.student_id = %d AND l.id = %d AND e.status = 'active'
			 ORDER BY e.id DESC LIMIT 1",
			$student_id, $lesson_id
		) );
		return $row ?: null;
	}

	/**
	 * آیا user می‌تواند نتیجهٔ (student × lesson) را بررسی/تأیید کند؟
	 * مدیر: هر enrollment فعال. مربی: فقط assigned.
	 * @return object|null enrollment در صورت مجاز بودن
	 */
	public static function review_enrollment( int $user_id, int $student_id, int $lesson_id ) {
		if ( $user_id < 1 ) return null;
		if ( self::is_manager( $user_id ) ) return self::active_enrollment_for_lesson( $student_id, $lesson_id );
		if ( ! user_can( $user_id, 'stp_approve_attempt' ) ) return null;
		return self::coach_assigned_enrollment( $user_id, $student_id, $lesson_id );
	}

	/** آیا user می‌تواند نتیجه/کارنامهٔ این دانش‌آموز را ببیند؟ (خودش، والدِ متصل، مربی assigned، مدیر) */
	public static function can_view_student( int $user_id, int $student_id, int $lesson_id = 0 ): bool {
		global $wpdb;
		if ( $user_id < 1 || $student_id < 1 ) return false;
		if ( $user_id === $student_id ) return true;
		if ( self::is_manager( $user_id ) ) return true;
		// والد ↔ فرزند
		$is_parent = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND student_id=%d AND status='active'",
			$user_id, $student_id ) );
		if ( $is_parent ) return true;
		// مربی assigned: اگر lesson مشخص است همان درس؛ وگرنه هر enrollment فعالِ این مربی
		if ( user_can( $user_id, 'stp_view_all_attempts' ) ) {
			if ( $lesson_id > 0 ) return (bool) self::coach_assigned_enrollment( $user_id, $student_id, $lesson_id );
			return (bool) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND coach_id=%d AND status='active'",
				$student_id, $user_id ) );
		}
		return false;
	}

	/**
	 * دسترسی دانش‌آموز به اجرای یک درس.
	 * @return array{ok:bool, code:string, reason:string, enrollment_id:int, course_id:int, progress:?object, ui_state:string}
	 */
	public static function student_lesson_access( int $student_id, int $lesson_id ): array {
		global $wpdb;
		$deny = static function ( string $code, string $reason, $progress = null, int $enr = 0 ): array {
			return [ 'ok' => false, 'code' => $code, 'reason' => $reason, 'enrollment_id' => $enr, 'course_id' => 0,
				'progress' => $progress, 'ui_state' => STP_Progress_State::ui_state( $progress ) ];
		};
		if ( $student_id < 1 ) return $deny( self::E_UNAUTHORIZED, 'not_logged_in' );
		if ( $lesson_id < 1 ) return $deny( self::E_INVALID_INPUT, 'lesson_required' );

		$lesson = $wpdb->get_row( $wpdb->prepare( "SELECT id, course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) );
		if ( ! $lesson ) return $deny( self::E_NOT_FOUND, 'lesson_not_found' );

		$enr = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, course_id FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND course_id=%d AND status='active' LIMIT 1",
			$student_id, (int) $lesson->course_id ) );
		if ( ! $enr ) return $deny( self::E_FORBIDDEN, 'not_enrolled' );

		$get_progress = static function () use ( $wpdb, $enr, $student_id, $lesson_id ) {
			return $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}stp_lesson_progress WHERE enrollment_id=%d AND student_id=%d AND lesson_id=%d LIMIT 1",
				(int) $enr->id, $student_id, $lesson_id ) );
		};
		$progress = $get_progress();
		if ( ! $progress && class_exists( 'STP_DB_V2' ) ) {
			// progress برای درس‌هایی که بعد از ثبت‌نام منتشر شده‌اند: همگام‌سازی بدون ایجاد رکورد تکراری
			STP_DB_V2::reconcile_enrollment_progress( (int) $enr->id, $student_id, (int) $enr->course_id );
			$progress = $get_progress();
		}
		if ( ! $progress ) return $deny( self::E_INVALID_STATE, 'progress_missing', null, (int) $enr->id );

		if ( class_exists( 'STP_Access_Policy' ) && ! STP_Access_Policy::can_public_read( $lesson_id ) ) {
			return $deny( self::E_FORBIDDEN, 'lesson_not_approved', $progress, (int) $enr->id );
		}
		$ui = STP_Progress_State::ui_state( $progress );
		if ( $ui === 'invalid' ) return $deny( self::E_INVALID_STATE, 'progress_status_invalid', $progress, (int) $enr->id );
		if ( $ui === 'not_started' ) return $deny( self::E_INVALID_STATE, 'lesson_locked', $progress, (int) $enr->id );

		return [ 'ok' => true, 'code' => '', 'reason' => 'ok', 'enrollment_id' => (int) $enr->id,
			'course_id' => (int) $enr->course_id, 'progress' => $progress, 'ui_state' => $ui ];
	}

	/** پیش‌نمایش محتوای approved برای کارکنان (بدون امکان ثبت نتیجه). */
	public static function can_preview_content( int $user_id ): bool {
		if ( $user_id < 1 ) return false;
		foreach ( [ 'manage_stp_users', 'stp_view_all_attempts', 'stp_manage_contents', 'stp_validate_content' ] as $cap ) {
			if ( user_can( $user_id, $cap ) ) return true;
		}
		return false;
	}

	/**
	 * ویرایش سرنخ‌ها: مدیر، یا تولیدکنندهٔ همان دوره. مربی عادی هرگز — مگر policy صریح
	 * از طریق فیلتر `stp_coach_can_edit_clues` (پیش‌فرض false).
	 */
	public static function can_edit_clues( int $user_id, int $lesson_id ): bool {
		global $wpdb;
		if ( $user_id < 1 || $lesson_id < 1 ) return false;
		if ( self::is_manager( $user_id ) ) return true;
		$owner = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT c.created_by FROM {$wpdb->prefix}stp_lessons l JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id WHERE l.id=%d", $lesson_id ) );
		if ( user_can( $user_id, 'stp_manage_contents' ) && $owner === $user_id ) return true;
		return (bool) apply_filters( 'stp_coach_can_edit_clues',
			false, $user_id, $lesson_id );
	}

	/* ── ماتریس نقش‌ها ────────────────────────────────────────────────
	 * scope: none | own | assigned | linked | all
	 * cap: capability وردپرسی لازم برای عمل (علاوه بر object-level). */
	public static function capability_matrix(): array {
		$m = static function ( string $cap, array $scopes ): array { return [ 'cap' => $cap, 'scope' => $scopes ]; };
		$none = [ 'read' => 'none', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ];
		return [
			'course_content' => [
				'administrator' => $m( 'stp_manage_contents', [ 'read' => 'all', 'create' => 'all', 'update' => 'all', 'approve' => 'none' ] ),
				'creator'       => $m( 'stp_manage_contents', [ 'read' => 'own', 'create' => 'own', 'update' => 'own', 'approve' => 'none' ] ),
				'validator'     => $m( 'stp_validate_content', [ 'read' => 'all', 'create' => 'none', 'update' => 'none', 'approve' => 'all' ] ),
				'coach'         => $m( 'stp_view_all_attempts', [ 'read' => 'assigned', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'student'       => $m( 'stp_play_content', [ 'read' => 'own', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'parent'        => $m( 'stp_manage_contents', $none ),
			],
			'completion' => [
				'administrator' => $m( 'manage_stp_users', [ 'read' => 'all', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'creator'       => $m( 'stp_submit_attempt', $none ),
				'validator'     => $m( 'stp_submit_attempt', $none ),
				'coach'         => $m( 'stp_view_all_attempts', [ 'read' => 'assigned', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'student'       => $m( 'stp_submit_attempt', [ 'read' => 'own', 'create' => 'own', 'update' => 'none', 'approve' => 'none' ] ),
				'parent'        => $m( 'stp_view_child_progress', [ 'read' => 'linked', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
			],
			'review_feedback' => [
				'administrator' => $m( 'stp_approve_attempt', [ 'read' => 'all', 'create' => 'all', 'update' => 'none', 'approve' => 'all' ] ),
				'creator'       => $m( 'stp_approve_attempt', $none ),
				'validator'     => $m( 'stp_approve_attempt', $none ),
				'coach'         => $m( 'stp_approve_attempt', [ 'read' => 'assigned', 'create' => 'assigned', 'update' => 'none', 'approve' => 'assigned' ] ),
				'student'       => $m( 'stp_view_own_progress', [ 'read' => 'own', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'parent'        => $m( 'stp_view_child_progress', [ 'read' => 'linked', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
			],
			'growth_points_fruit' => [
				// فقط سرویس approval می‌نویسد؛ هیچ نقشی مستقیم mutation نمی‌زند.
				'administrator' => $m( 'manage_stp_users', [ 'read' => 'all', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'creator'       => $m( 'stp_view_own_progress', $none ),
				'validator'     => $m( 'stp_view_own_progress', $none ),
				'coach'         => $m( 'stp_view_all_attempts', [ 'read' => 'assigned', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'student'       => $m( 'stp_view_own_progress', [ 'read' => 'own', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
				'parent'        => $m( 'stp_view_child_progress', [ 'read' => 'linked', 'create' => 'none', 'update' => 'none', 'approve' => 'none' ] ),
			],
		];
	}

	/** اسم نقش‌های ماتریس → slug نقش وردپرس. */
	public static function role_slugs(): array {
		return [ 'administrator' => 'stp_admin', 'creator' => 'stp_creator', 'validator' => 'stp_validator',
			'coach' => 'stp_coach', 'student' => 'stp_student', 'parent' => 'stp_parent' ];
	}
}
