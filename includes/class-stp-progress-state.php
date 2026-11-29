<?php
/**
 * STP_Progress_State — state machine و mapper مرکزیِ وضعیت progress درس (3.24)
 *
 * تنها مرجع تعریف statusهای progress. هیچ query یا handlerی نباید status را
 * به‌صورت literal پراکنده (مثل `status='submitted'`) بخواند؛ همه از این کلاس
 * مقدارهای معادل (canonical + alias) را می‌گیرند.
 *
 * وضعیت‌های canonical (مقدار ذخیره‌شده در stp_lesson_progress.status):
 *   locked      ⇐ alias: not_started, pending_unlock (قفل زمانی/pace)
 *   unlocked    ⇐ alias: in_progress
 *   submitted   ⇐ alias: pending_review   («منتظر بازخورد مربی»)
 *   approved    ⇐ alias: reviewed          («بازخورد تأیید شد»)
 *
 * @package ShajarehTayyebah
 * @since   3.24.0
 */
defined( 'ABSPATH' ) || exit;

class STP_Progress_State {

	const LOCKED         = 'locked';
	const UNLOCKED       = 'unlocked';
	const PENDING_REVIEW = 'submitted';
	const APPROVED       = 'approved';
	const INVALID        = 'invalid';

	/** alias → canonical. تنها جایی که aliasها تعریف می‌شوند. */
	public static function alias_map(): array {
		return [
			'locked'         => self::LOCKED,
			'not_started'    => self::LOCKED,
			'pending_unlock' => self::LOCKED,
			'unlocked'       => self::UNLOCKED,
			'in_progress'    => self::UNLOCKED,
			'submitted'      => self::PENDING_REVIEW,
			'pending_review' => self::PENDING_REVIEW,
			'approved'       => self::APPROVED,
			'reviewed'       => self::APPROVED,
		];
	}

	/** وضعیت canonical برای یک مقدار خام؛ مقدار ناشناخته ⇒ INVALID (هرگز حدس زده نمی‌شود). */
	public static function normalize( $raw ): string {
		$raw = strtolower( trim( (string) $raw ) );
		if ( $raw === '' ) return self::LOCKED; // ستون NOT NULL DEFAULT 'locked' است؛ خالی = پیش‌فرض
		$map = self::alias_map();
		return $map[ $raw ] ?? self::INVALID;
	}

	public static function canonical_states(): array {
		return [ self::LOCKED, self::UNLOCKED, self::PENDING_REVIEW, self::APPROVED ];
	}

	/** همهٔ مقدارهای خام (canonical + alias) که به یک وضعیت canonical نگاشت می‌شوند. */
	public static function raw_values( string $canonical ): array {
		$out = [];
		foreach ( self::alias_map() as $raw => $c ) {
			if ( $c === $canonical ) $out[] = $raw;
		}
		return $out;
	}

	/**
	 * قطعهٔ SQL امن `col IN ('a','b')` برای یک وضعیت canonical.
	 * مقدارها ثابت‌های داخلی‌اند (نه ورودی کاربر).
	 */
	public static function sql_in( string $canonical, string $column = 'lp.status' ): string {
		$vals = self::raw_values( $canonical );
		if ( ! $vals ) return '1=0';
		$quoted = array_map( static function ( $v ) { return "'" . $v . "'"; }, $vals );
		return $column . ' IN (' . implode( ',', $quoted ) . ')';
	}

	/** انتقال‌های مجاز. approved نهایی است (بازگشایی فقط با policy رسمی و auditشده — در 3.24 پیاده‌سازی نشده). */
	public static function transitions(): array {
		return [
			self::LOCKED         => [ self::UNLOCKED ],
			self::UNLOCKED       => [ self::PENDING_REVIEW ],
			self::PENDING_REVIEW => [ self::PENDING_REVIEW, self::APPROVED ],
			self::APPROVED       => [],
		];
	}

	public static function can_transition( $from_raw, string $to ): bool {
		$from = self::normalize( $from_raw );
		if ( $from === self::INVALID ) return false;
		$t = self::transitions();
		return in_array( $to, $t[ $from ] ?? [], true );
	}

	public static function is_reviewable( $raw ): bool {
		return self::normalize( $raw ) === self::PENDING_REVIEW;
	}

	public static function is_approved( $raw ): bool {
		return self::normalize( $raw ) === self::APPROVED;
	}

	/** آیا دانش‌آموز اجازهٔ اجرای درس را دارد (بدون درنظرگرفتن enrollment/محتوا)؟ */
	public static function student_may_play( $raw ): bool {
		$c = self::normalize( $raw );
		return $c === self::UNLOCKED || $c === self::PENDING_REVIEW;
	}

	/**
	 * وضعیت مؤثر برای UI. ورودی: ردیف progress (یا null برای «ردیفی وجود ندارد»).
	 * خروجی: یکی از  not_started | in_progress | pending_review | approved | invalid
	 * (نام‌های UI؛ همه‌ی صفحات فقط از همین تابع استفاده می‌کنند.)
	 */
	public static function ui_state( $row ): string {
		if ( ! $row ) return 'not_started';
		$c = self::normalize( $row->status ?? '' );
		switch ( $c ) {
			case self::APPROVED:       return 'approved';
			case self::PENDING_REVIEW: return 'pending_review';
			case self::UNLOCKED:       return 'in_progress';
			case self::LOCKED:         return 'not_started';
		}
		return 'invalid';
	}

	/** واژه‌نامهٔ رسمی UI (فارسی) — یک‌جا تا همهٔ صفحات یکسان باشند. */
	public static function ui_meta( string $ui_state ): array {
		$all = [
			'not_started'    => [ 'label' => 'شروع نشده',            'icon' => '🔒', 'css' => 'gray',  'color' => '#9A9990' ],
			'in_progress'    => [ 'label' => 'در مسیر',              'icon' => '▶',  'css' => 'blue',  'color' => '#43a047' ],
			'pending_review' => [ 'label' => 'منتظر بازخورد مربی',   'icon' => '⏳', 'css' => 'amber', 'color' => '#f6b93b' ],
			'approved'       => [ 'label' => 'بازخورد تأیید شد',     'icon' => '✅', 'css' => 'green', 'color' => '#2e7d32' ],
			'invalid'        => [ 'label' => 'وضعیت نامعتبر',        'icon' => '⚠️', 'css' => 'red',   'color' => '#c62828' ],
		];
		$all = apply_filters( 'stp_progress_ui_meta', $all );
		return $all[ $ui_state ] ?? $all['invalid'];
	}

	public static function label( string $ui_state ): string {
		return self::ui_meta( $ui_state )['label'];
	}
}
