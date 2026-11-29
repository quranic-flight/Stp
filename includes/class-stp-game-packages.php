<?php
/**
 * class-stp-game-packages.php — «هویت بازی» و قرارداد دادهٔ بازی (قرارداد v1)
 *
 * این کلاس سه کار می‌کند و هر سه باید «تابعِ خالص» باشند تا بتوان آن‌ها را
 * بدون وردپرس آزمود:
 *
 *  ۱) قاعدهٔ مسیر: نقطهٔ ورودِ بازی باید داخل پوشهٔ games/ افزونه باشد.
 *     این تنها چیزی است که جلوی بارگذاری یک URL دلخواه را می‌گیرد.
 *  ۲) خواندن مانیفست و ساخت «فهرست کلیدهای مجاز» (dimensions / traits / events).
 *  ۳) پاک‌سازی payload بازی: هر کلیدی که در مانیفست اعلام نشده، دور ریخته می‌شود.
 *
 * چرا این‌جا و نه در endpoint؟ چون پاک‌سازی باید پیش از نوشتن در دیتابیس و
 * بر اساس مانیفستِ همان بازی انجام شود — نه بر اساس حدسِ سرور.
 *
 * @package ShajarehTayyebah
 * @since   3.37.0-dev.7
 */

defined( 'ABSPATH' ) || exit;

class STP_Game_Packages {

	/** نسخهٔ مانیفستی که این کلاس می‌فهمد. نسخهٔ ناشناخته ⇒ رد. */
	const MANIFEST_SCHEMA = '1.3';

	/** ریشهٔ اجباریِ اجرای بازی‌ها، نسبت به ریشهٔ افزونه. */
	const GAMES_ROOT = 'games/';

	/** تنها وضعیتی که بازی در آن قابل اجرا است. */
	const RUNNABLE_STATUS = 'approved';

	/** بعدهای اخلاقیِ مجاز — هم‌نام با option «stp_score_dimensions». */
	const ALLOWED_DIMENSIONS = [
		'empathy', 'altruism', 'respect', 'cooperation',
		'honesty', 'courage', 'kindness_to_parents', 'patience',
	];

	/* ────────────────────────────────────────────────────────────────
	 * ۱) قاعدهٔ مسیر (تابع خالص)
	 * ──────────────────────────────────────────────────────────────── */

	/**
	 * آیا این مسیر، مسیرِ اجرایِ معتبرِ یک بازی است؟
	 *
	 * سه شرط هم‌زمان باید برقرار باشد:
	 *  - شروع با «games/» (ریشهٔ اجباری)
	 *  - هیچ «..» و هیچ مسیر مطلقی در آن نباشد (جلوگیری از خروج از پوشه)
	 *  - هر بخشِ مسیر، اسلاگِ معتبر باشد (فقط حروف کوچک، عدد و خط تیره)
	 *
	 * @param string $base_path مسیر نسبی مانند «games/hamrah-mahdi/»
	 * @param string $entry     نام فایل ورودی مانند «index.html»
	 * @return bool
	 */
	public static function is_safe_path( string $base_path, string $entry ): bool {
		// مسیر پایه باید دقیقاً الگوی games/<slug>/ باشد.
		if ( ! preg_match( '#^games/[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?/$#', $base_path ) ) {
			return false;
		}
		// نقطه‌کلید در هیچ‌کدام از دو بخش مجاز نیست.
		if ( false !== strpos( $base_path, '..' ) || false !== strpos( $entry, '..' ) ) {
			return false;
		}
		// مسیر مطلق ممنوع است.
		if ( '' !== $entry && '/' === $entry[0] ) {
			return false;
		}
		// نام فایل ورودی: فقط حروف، عدد، نقطه، خط تیره و زیرخط؛ باید HTML باشد.
		return (bool) preg_match( '#^[A-Za-z0-9._\-/]+\.html?$#', $entry );
	}

	/**
	 * آدرس کاملِ اجرای بازی، یا رشتهٔ خالی اگر مسیر ناامن بود.
	 *
	 * @param string $base_path
	 * @param string $entry
	 * @return string
	 */
		public static function build_entry_url( string $base_path, string $entry ): string {
			if ( ! self::is_safe_path( $base_path, $entry ) ) {
				return '';
			}
			return plugins_url( $base_path . ltrim( $entry, '/' ), STP_BASENAME );
		}

	/* ────────────────────────────────────────────────────────────────
	 * ۲) مانیفست
	 * ──────────────────────────────────────────────────────────────── */

	/**
	 * خواندن مانیفستِ ذخیره‌شدهٔ یک بازی.
	 *
	 * @param int $package_id
	 * @return array|null آرایهٔ مانیفست، یا null اگر نبود/نامعتبر بود.
	 */
	public static function get_manifest( int $package_id ): ?array {
		global $wpdb;
		if ( $package_id < 1 ) return null;
		$raw = $wpdb->get_var( $wpdb->prepare(
			"SELECT manifest FROM {$wpdb->prefix}stp_game_packages WHERE id = %d",
			$package_id
		) );
		return self::decode_manifest( (string) $raw );
	}

	/**
	 * رمزگشایی و اعتبارسنجیِ ساختاریِ مانیفست (تابع خالص).
	 *
	 * @param string $raw
	 * @return array|null
	 */
	public static function decode_manifest( string $raw ): ?array {
		if ( '' === trim( $raw ) ) return null;
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) return null;
		if ( ( $data['schema_version'] ?? '' ) !== self::MANIFEST_SCHEMA ) return null;
		return $data;
	}

	/**
	 * آیا این بازی در وضعیتی است که می‌شود آن را اجرا کرد؟
	 *
	 * @param int $package_id
	 * @return bool
	 */
	public static function is_runnable( int $package_id ): bool {
		global $wpdb;
		if ( $package_id < 1 ) return false;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT review_status, manifest FROM {$wpdb->prefix}stp_game_packages WHERE id = %d",
			$package_id
		) );
		if ( ! $row ) return false;
		if ( (string) $row->review_status !== self::RUNNABLE_STATUS ) return false;
		return null !== self::decode_manifest( (string) $row->manifest );
	}

	/* ────────────────────────────────────────────────────────────────
	 * ۳) فهرست کلیدهای مجاز و پاک‌سازی payload
	 * ──────────────────────────────────────────────────────────────── */

	/**
	 * فهرست کلیدهای مجاز، از روی مانیفست.
	 *
	 * @param array $manifest
	 * @return array{dimensions:array,traits:array,events:array,pledge:array}
	 */
	public static function allowed_keys( array $manifest ): array {
		$dimensions = [];
		foreach ( (array) ( $manifest['dimensions'] ?? [] ) as $item ) {
			$key = is_array( $item ) ? (string) ( $item['key'] ?? '' ) : '';
			// فقط بعدهای اخلاقیِ شناخته‌شده قبول می‌شوند.
			if ( in_array( $key, self::ALLOWED_DIMENSIONS, true ) ) {
				$dimensions[ $key ] = $key;
			}
		}

		$traits = [];
		foreach ( (array) ( $manifest['traits'] ?? [] ) as $item ) {
			$key = is_array( $item ) ? (string) ( $item['key'] ?? '' ) : '';
			if ( '' !== $key ) {
				$traits[ $key ] = $key;
			}
		}

		$events = [];
		foreach ( (array) ( $manifest['events'] ?? [] ) as $item ) {
			$key = is_array( $item ) ? (string) ( $item['key'] ?? '' ) : '';
			$aux = is_array( $item ) && ! empty( $item['auxiliary'] );
			// رویدادهای «دادهٔ کمکی» اصلاً نباید به سرور برسند.
			if ( '' !== $key && ! $aux ) {
				$events[ $key ] = $key;
			}
		}

		$pledge = [];
		$pledge_conf = (array) ( $manifest['pledge'] ?? [] );
		if ( ! empty( $pledge_conf['enabled'] ) ) {
			foreach ( (array) ( $pledge_conf['options'] ?? [] ) as $item ) {
				$key = is_array( $item ) ? (string) ( $item['key'] ?? '' ) : '';
				if ( '' !== $key ) {
					$pledge[ $key ] = $key;
				}
			}
		}

		return [
			'dimensions' => $dimensions,
			'traits'     => $traits,
			'events'     => $events,
			'pledge'     => $pledge,
		];
	}

	/**
	 * پاک‌سازی امتیازها: فقط کلیدهای اعلام‌شده در مانیفست می‌مانند.
	 *
	 * نکتهٔ کلیدی: کلید ناشناخته «خطا» نیست، «دور ریخته» است. بازیِ قدیمی که
	 * کلیدی اضافه می‌فرستد نباید ثبتِ دانش‌آموز را کامل از بین ببرد.
	 *
	 * @param array  $scores
	 * @param array  $allowed فهرست کلیدها از allowed_keys()
	 * @param string $kind    'dimensions' یا 'traits'
	 * @return array
	 */
	public static function filter_scores( array $scores, array $allowed, string $kind = 'dimensions' ): array {
		$list = ( 'traits' === $kind ) ? (array) ( $allowed['traits'] ?? [] ) : (array) ( $allowed['dimensions'] ?? [] );
		$out = [];
		foreach ( $scores as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $list[ $key ] ) ) continue;   // کلید ناشناخته ⇒ دور ریخته
			if ( ! is_numeric( $value ) ) continue;
			$out[ $key ] = max( 0, min( 100, (int) round( (float) $value ) ) );
		}
		return $out;
	}

	/**
	 * پاک‌سازی فهرست رویدادها: فقط کلیدهای اعلام‌شده و غیر‌auxiliary می‌مانند.
	 *
	 * @param array $events
	 * @param array $allowed
	 * @return array
	 */
	public static function filter_events( array $events, array $allowed ): array {
		$list = (array) ( $allowed['events'] ?? [] );
		$out = [];
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) continue;
			$key = (string) ( $event['key'] ?? '' );
			if ( ! isset( $list[ $key ] ) ) continue;
			$value = $event['value'] ?? null;
			if ( ! is_numeric( $value ) ) continue;
			$item = [ 'key' => $key, 'value' => (float) $value ];
			if ( ! empty( $event['step'] ) ) {
				$item['step'] = (string) $event['step'];
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * پاک‌سازی پیمان: فقط گزینه‌های اعلام‌شده در مانیفست معتبرند.
	 *
	 * @param array $pledge
	 * @param array $allowed
	 * @return array
	 */
	public static function filter_pledge( array $pledge, array $allowed ): array {
		$key = (string) ( $pledge['key'] ?? '' );
		$pledge_keys = (array) ( $allowed['pledge'] ?? [] );
		if ( ! isset( $pledge_keys[ $key ] ) ) {
			return [];
		}
		$out = [ 'key' => $key ];
		$text = trim( (string) ( $pledge['text'] ?? '' ) );
		if ( '' !== $text ) {
			$out['text'] = function_exists( 'mb_substr' )
				? mb_substr( $text, 0, 1000, 'UTF-8' )
				: substr( $text, 0, 1000 );
		}
		if ( ! empty( $pledge['dimension'] ) ) {
			$out['dimension'] = (string) $pledge['dimension'];
		}
		if ( ! empty( $pledge['trait'] ) ) {
			$out['trait'] = (string) $pledge['trait'];
		}
		return $out;
	}

	/* ────────────────────────────────────────────────────────────────
	 * ۴) نگاشت «مقصد» به بعدِ اخلاقی یا صفتِ بازی
	 * ──────────────────────────────────────────────────────────────── */

	/**
	 * آیا این کلید، یک بعدِ اخلاقیِ شناخته‌شده است؟
	 *
	 * @param string $key
	 * @return bool
	 */
	public static function is_dimension( string $key ): bool {
		return in_array( $key, self::ALLOWED_DIMENSIONS, true );
	}
}
