<?php
/**
 * STP_API_Contract — قرارداد رسمی JSON (course, lesson, completion, progress, feedback, growth, notification)
 *
 * هدف: اپ آیندهٔ Flutter/Node.js نباید به HTML، selector، PHP session یا localStorage وابسته باشد.
 * همهٔ endpointهای جدید 3.24 یک envelope ثابت برمی‌گردانند:
 *
 *   { "contract_version": "1.0", "ok": bool, "code": string, "message": string,
 *     "data": object|null, "error": { "code": string, "details": object }|null }
 *
 * کدهای موفق:  recorded | recorded_incomplete | duplicate | approved | listed | fetched
 * کدهای خطا:   not_found | unauthorized | forbidden | already_reviewed | invalid_state | invalid_input | database_failure
 *
 * @since 3.24.0
 */
defined( 'ABSPATH' ) || exit;

class STP_API_Contract {

	const VERSION = '1.0';

	public static function http_status( string $code ): int {
		$map = [
			'recorded' => 200, 'recorded_incomplete' => 200, 'duplicate' => 200, 'approved' => 200, 'listed' => 200, 'fetched' => 200,
			'invalid_input' => 400, 'unauthorized' => 401, 'forbidden' => 403, 'not_found' => 404,
			'already_reviewed' => 409, 'invalid_state' => 409, 'database_failure' => 500,
		];
		return $map[ $code ] ?? 500;
	}

	/** پیام‌های پیش‌فرض فارسی (هر کد پیام متمایز دارد؛ هیچ پیام عمومیِ پنهان‌کنندهٔ علت وجود ندارد). */
	public static function default_message( string $code ): string {
		$m = [
			'recorded'            => 'نتیجهٔ درس ثبت شد و منتظر بازخورد مربی است.',
			'recorded_incomplete' => 'اجرای ناتمام ثبت شد؛ درس هنوز برای مربی ارسال نشده است.',
			'duplicate'           => 'این نتیجه قبلاً ثبت شده بود؛ رکورد جدیدی ساخته نشد.',
			'approved'            => 'بازخورد ثبت شد و وضعیت درس تأیید شد.',
			'listed'              => 'فهرست دریافت شد.',
			'fetched'             => 'اطلاعات دریافت شد.',
			'not_found'           => 'این مورد پیدا نشد.',
			'unauthorized'        => 'برای این عملیات باید وارد شوید یا دسترسی لازم را داشته باشید.',
			'forbidden'           => 'این مورد در حوزهٔ مسئولیت شما نیست.',
			'already_reviewed'    => 'این نتیجه قبلاً بررسی شده است؛ تغییری ثبت نشد.',
			'invalid_state'       => 'وضعیت فعلی درس اجازهٔ این عملیات را نمی‌دهد.',
			'invalid_input'       => 'اطلاعات ارسالی نامعتبر است.',
			'database_failure'    => 'ذخیره‌سازی در پایگاه داده ناموفق بود؛ چیزی ثبت‌شده اعلام نمی‌شود.',
		];
		return $m[ $code ] ?? 'خطای ناشناخته.';
	}

	public static function envelope( bool $ok, string $code, string $message = '', $data = null, array $details = [] ): array {
		return [
			'contract_version' => self::VERSION,
			'ok'      => $ok,
			'code'    => $code,
			'message' => $message !== '' ? $message : self::default_message( $code ),
			'data'    => $ok ? $data : null,
			'error'   => $ok ? null : [ 'code' => $code, 'details' => (object) $details ],
		];
	}

	public static function success( string $code, $data, string $message = '', array $extra_top_level = [] ): WP_REST_Response {
		$body = array_merge( self::envelope( true, $code, $message, $data ), $extra_top_level );
		return new WP_REST_Response( $body, self::http_status( $code ) );
	}

	public static function error( string $code, string $message = '', array $details = [], array $extra_top_level = [] ): WP_REST_Response {
		$body = array_merge( self::envelope( false, $code, $message, null, $details ), $extra_top_level );
		return new WP_REST_Response( $body, self::http_status( $code ) );
	}

	public static function iso( $mysql ): ?string {
		$mysql = (string) $mysql;
		if ( $mysql === '' || strpos( $mysql, '0000-00-00' ) === 0 ) return null;
		if ( function_exists( 'wp_timezone' ) ) {
			try {
				$dt = new DateTime( $mysql, wp_timezone() );
				return $dt->format( 'c' );
			} catch ( Exception $e ) { /* پایین‌تر */ }
		}
		return str_replace( ' ', 'T', $mysql );
	}

	/* ── سازنده‌های شیء ─────────────────────────────────────────── */

	public static function progress( $row, $review = null ): ?array {
		if ( ! $row ) return null;
		$ui = STP_Progress_State::ui_state( $row );
		return [
			'progress_id'   => (int) $row->id,
			'enrollment_id' => (int) ( $row->enrollment_id ?? 0 ),
			'lesson_id'     => (int) $row->lesson_id,
			'student_id'    => (int) $row->student_id,
			'status'        => STP_Progress_State::normalize( $row->status ),   // canonical ذخیره‌شده
			'state'         => $ui,                                             // not_started|in_progress|pending_review|approved
			'label'         => STP_Progress_State::label( $ui ),
			'session_id'    => (int) ( $row->session_id ?? 0 ),
			'score'         => (int) ( $row->score ?? 0 ),
			'submitted_at'  => self::iso( $row->submitted_at ?? '' ),
			'approved_at'   => self::iso( $row->approved_at ?? '' ),
			'feedback'      => $review ? self::feedback( $review ) : null,
		];
	}

	public static function feedback( $review ): ?array {
		if ( ! $review ) return null;
		return [
			'review_id'   => (int) ( $review->id ?? 0 ),
			'coach_id'    => (int) ( $review->coach_id ?? 0 ),
			'grade'       => (string) $review->grade,
			'grade_label' => STP_Config::grade_label( $review->grade ),
			'text'        => (string) ( $review->feedback ?? '' ),
			'reviewed_at' => self::iso( $review->created_at ?? '' ),
		];
	}

	public static function growth( string $grade ): array {
		$g = STP_Config::grade( $grade );
		return [
			'grade'          => $grade,
			'real_growth'    => $g ? (bool) $g['real_growth'] : false,
			'points_awarded' => $g && $g['real_growth'] ? (int) $g['growth_points'] : 0,
			'fruit_value'    => $g ? (int) $g['fruit_value'] : 0,
		];
	}

	public static function completion( array $r ): array {
		return [
			'session_id'          => (int) $r['session_id'],
			'lesson_id'           => (int) $r['lesson_id'],
			'enrollment_id'       => (int) $r['enrollment_id'],
			'idempotency_key'     => (string) $r['idempotency_key'],
			'duplicate'           => (bool) $r['duplicate'],
			'completed'           => (bool) $r['completed'],
			'reflections_saved'   => (int) $r['reflections_saved'],
			'progress'            => $r['progress'],
		];
	}

	public static function course( $c ): array {
		return [
			'course_id'   => (int) $c->id,
			'title'       => (string) $c->title,
			'age_group'   => (string) ( $c->age_group ?? '' ),
			'total_lessons' => (int) ( $c->total_lessons ?? 0 ),
			'validation_status' => (string) ( $c->validation_status ?? '' ),
		];
	}

	public static function lesson( $l ): array {
		return [
			'lesson_id'     => (int) $l->id,
			'course_id'     => (int) $l->course_id,
			'lesson_number' => (int) $l->lesson_number,
			'title'         => (string) $l->title,
			'stage'         => (string) ( $l->stage ?? '' ),
		];
	}

	public static function notification( array $n ): array {
		return [
			'title'   => (string) ( $n['title'] ?? '' ),
			'message' => (string) ( $n['message'] ?? '' ),
			'type'    => (string) ( $n['type'] ?? 'info' ),
			'link'    => (string) ( $n['link'] ?? '' ),
			'read'    => (bool) ( $n['read'] ?? false ),
			'time'    => (int) ( $n['time'] ?? 0 ),
		];
	}
}
