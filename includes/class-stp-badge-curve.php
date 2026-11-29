<?php
/**
 * class-stp-badge-curve.php — منحنی کاهش نشان (۴.۱)
 *
 * فلسفه: در هفته‌های نخست، نشان و امتیاز نقش جرقه‌ی انگیزش بیرونی را دارند.
 * اما هدف غاییِ شجره طیبه، حق‌الیقین و انگیزه‌ی درونی («برای رضای خدا») است.
 * پس از یک نقطه (پیش‌فرض هفته‌ی ۸)، آرام‌آرام از برجستگیِ نشان‌ها کاسته می‌شود
 * و جای آن را «گفتگوی تأملی» می‌گیرد تا کودک از «برای نشان» به «برای خدا» برسد.
 *
 * این کلاس هیچ نشانی را حذف نمی‌کند؛ فقط «وزن بصری» و «روایت» را جابه‌جا می‌کند.
 *
 * @package ShajarehTayyebah
 * @since   2.1.2
 */

defined( 'ABSPATH' ) || exit;

class STP_Badge_Curve {

	/** هفته‌ای که از آن به بعد، تمرکز از نشان به تأمل منتقل می‌شود */
	const SHIFT_WEEK = 8;

	/* ── هفته‌ی سفر دانش‌آموز از نخستین ثبت‌نام فعال ───────────────── */
	public static function journey_week( int $student_id ): int {
		global $wpdb;
		$start = $wpdb->get_var( $wpdb->prepare(
			"SELECT MIN(enrolled_at) FROM {$wpdb->prefix}stp_enrollments
			 WHERE student_id = %d AND enrolled_at IS NOT NULL",
			$student_id
		) );
		if ( ! $start ) {
			return 1;
		}
		$days = ( current_time( 'timestamp' ) - strtotime( $start ) ) / DAY_IN_SECONDS;
		return max( 1, (int) floor( $days / 7 ) + 1 );
	}

	/** آیا دانش‌آموز وارد فاز تأمل (کاهش نشان) شده است؟ */
	public static function is_reflection_phase( int $student_id ): bool {
		$shift = (int) get_option( 'stp_badge_shift_week', self::SHIFT_WEEK );
		return self::journey_week( $student_id ) >= max( 1, $shift );
	}

	/**
	 * ضریب برجستگیِ نشان (۱.۰ = کامل، به‌تدریج تا ۰.۴ کاهش می‌یابد).
	 * برای کوچک‌تر کردن تدریجیِ اندازه/شفافیت نشان‌ها در رابط کاربری.
	 */
	public static function badge_scale( int $student_id ): float {
		$shift = (int) get_option( 'stp_badge_shift_week', self::SHIFT_WEEK );
		$week  = self::journey_week( $student_id );
		if ( $week < $shift ) {
			return 1.0;
		}
		// هر هفته پس از نقطه‌ی گذار، ۰.۱ کم می‌شود تا کف ۰.۴
		$decay = ( $week - $shift ) * 0.1;
		return max( 0.4, 1.0 - $decay );
	}

	/* ── گفتگوی تأملی (جایگزین تدریجیِ نشان) ───────────────────────── */
	private const PROMPTS = [
		'وقتی کار خوبی می‌کنی و هیچ‌کس نمی‌بیند، چه حسی داری؟',
		'فکر می‌کنی خدا کدام کارِ این هفته‌ات را بیشتر دوست داشت؟ چرا؟',
		'اگر هیچ امتیاز و نشانی در کار نبود، باز هم این کار خوب را می‌کردی؟',
		'این هفته کجا توانستی بدون اینکه کسی بخواهد، خودت کار درست را انتخاب کنی؟',
		'به نظرت فرقِ «خوب بودن برای جایزه» با «خوب بودن برای خدا» چیست؟',
		'کدام مهارت این هفته کم‌کم دارد بخشی از خودِ تو می‌شود، نه فقط یک تکلیف؟',
	];

	public static function reflective_prompt( int $student_id ): string {
		$week = self::journey_week( $student_id );
		$idx  = $week % count( self::PROMPTS );
		return self::PROMPTS[ $idx ];
	}
}
