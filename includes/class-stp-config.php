<?php
/**
 * STP_Config — قرارداد پیکربندی‌پذیر (label، rubric، امتیاز، rule میوه) — 3.24
 *
 * اصل: «محتوای آموزشی و برچسب‌ها» قابل‌پیکربندی‌اند؛ «امنیت، idempotency، audit و
 * integrity» نه. یعنی اینجا فقط برچسب/امتیاز/rule تعریف می‌شود و هیچ گزینه‌ای برای
 * خاموش‌کردن exactly-once، authorization یا transaction وجود ندارد.
 *
 * مقدار (value) سه سطح ارزیابی قرارداد ثابت API است: medium | good | excellent.
 * فقط label/امتیاز/rule آن‌ها از طریق option `stp_review_config` یا فیلتر `stp_review_config`
 * قابل تغییر است.
 *
 * @since 3.24.0
 */
defined( 'ABSPATH' ) || exit;

class STP_Config {

	public static function defaults(): array {
		return [
			'grades' => [
				'medium' => [
					'label'       => 'در مسیر رشد',
					'fruit_value' => 55,    // رنگ میوه (زرد)
					'leaderboard' => 1,
					'real_growth' => true,  // رفتار 3.23.1: هر approval رشد را ثبت می‌کرد
					'growth_points' => 5,
				],
				'good' => [
					'label'       => 'خوب و قابل قبول',
					'fruit_value' => 75,    // نارنجی
					'leaderboard' => 2,
					'real_growth' => true,
					'growth_points' => 5,
				],
				'excellent' => [
					'label'       => 'عالی و آمادهٔ ادامه',
					'fruit_value' => 95,    // قرمز
					'leaderboard' => 3,
					'real_growth' => true,
					'growth_points' => 5,
				],
			],
			'feedback_max_len'  => 500,
			'feedback_required' => false,
			'notify_student_on_review' => true,
			'notify_coach_on_completion' => true,
		];
	}

	public static function all(): array {
		$cfg = self::defaults();
		$saved = get_option( 'stp_review_config', [] );
		if ( is_array( $saved ) ) {
			foreach ( [ 'feedback_max_len', 'feedback_required', 'notify_student_on_review', 'notify_coach_on_completion' ] as $k ) {
				if ( array_key_exists( $k, $saved ) ) $cfg[ $k ] = $saved[ $k ];
			}
			if ( ! empty( $saved['grades'] ) && is_array( $saved['grades'] ) ) {
				foreach ( $saved['grades'] as $value => $over ) {
					if ( ! isset( $cfg['grades'][ $value ] ) || ! is_array( $over ) ) continue; // مقدارهای جدید ساخته نمی‌شوند
					foreach ( [ 'label', 'fruit_value', 'leaderboard', 'real_growth', 'growth_points' ] as $f ) {
						if ( array_key_exists( $f, $over ) ) $cfg['grades'][ $value ][ $f ] = $over[ $f ];
					}
				}
			}
		}
		$cfg = apply_filters( 'stp_review_config', $cfg );
		// اعتبارسنجی نهایی: کلیدهای قرارداد همیشه وجود دارند و نوع‌ها اجباری می‌شوند.
		$clean = self::defaults();
		foreach ( $clean['grades'] as $value => $def ) {
			$g = isset( $cfg['grades'][ $value ] ) && is_array( $cfg['grades'][ $value ] ) ? $cfg['grades'][ $value ] : [];
			$label = isset( $g['label'] ) ? sanitize_text_field( (string) $g['label'] ) : '';
			$clean['grades'][ $value ] = [
				'label'         => $label !== '' ? $label : $def['label'],
				'fruit_value'   => max( 0, min( 100, (int) ( $g['fruit_value'] ?? $def['fruit_value'] ) ) ),
				'leaderboard'   => max( 0, min( 10, (int) ( $g['leaderboard'] ?? $def['leaderboard'] ) ) ),
				'real_growth'   => (bool) ( $g['real_growth'] ?? $def['real_growth'] ),
				'growth_points' => max( 0, min( 100, (int) ( $g['growth_points'] ?? $def['growth_points'] ) ) ),
			];
		}
		$clean['feedback_max_len']  = max( 20, min( 2000, (int) ( $cfg['feedback_max_len'] ?? 500 ) ) );
		$clean['feedback_required'] = (bool) ( $cfg['feedback_required'] ?? false );
		$clean['notify_student_on_review']   = (bool) ( $cfg['notify_student_on_review'] ?? true );
		$clean['notify_coach_on_completion'] = (bool) ( $cfg['notify_coach_on_completion'] ?? true );
		return $clean;
	}

	/** مقدارهای معتبر ارزیابی به ترتیب قرارداد. */
	public static function grade_values(): array {
		return array_keys( self::defaults()['grades'] );
	}

	public static function is_valid_grade( $value ): bool {
		return is_string( $value ) && in_array( $value, self::grade_values(), true );
	}

	public static function grade( string $value ): ?array {
		$all = self::all();
		return $all['grades'][ $value ] ?? null;
	}

	/** برچسب فارسی یک سطح (یا خودِ مقدار اگر ناشناخته باشد). */
	public static function grade_label( $value ): string {
		$g = is_string( $value ) ? self::grade( $value ) : null;
		return $g ? $g['label'] : (string) $value;
	}

	/** عدد رنگ میوه (0–100) برای یک سطح؛ -1 برای ناشناخته. */
	public static function grade_fruit_value( $value ): float {
		$g = is_string( $value ) ? self::grade( $value ) : null;
		return $g ? (float) $g['fruit_value'] : -1.0;
	}

	public static function feedback_max_len(): int { return self::all()['feedback_max_len']; }
}
