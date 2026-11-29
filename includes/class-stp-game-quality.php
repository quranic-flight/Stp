<?php
/**
 * چک‌لیست محتوایی کارخانه؛ زمان فقط تخمین ایستاست و آزمون کاربر نیست.
 */
defined( 'ABSPATH' ) || exit;

class STP_Game_Quality {
	public static function assess( $steps ): array {
		if ( is_array( $steps ) && is_array( $steps['steps'] ?? null ) ) $steps = $steps['steps'];
		$steps = is_array( $steps ) ? array_values( $steps ) : [];
		$interactive = [ 'choice', 'finder', 'verse_puzzle', 'quiz', 'match', 'water_garden' ];
		$interaction_count = 0; $reflection_count = 0; $dialogue_count = 0; $seconds = 0;
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) continue;
			$type = sanitize_key( (string) ( $step['type'] ?? '' ) );
			if ( in_array( $type, $interactive, true ) ) $interaction_count++;
			if ( 'reflection' === $type ) $reflection_count++;
			if ( 'dialogue' === $type ) $dialogue_count++;
			switch ( $type ) {
				case 'dialogue': $seconds += max( 12, count( (array) ( $step['lines'] ?? [] ) ) * 12 ); break;
				case 'choice': case 'quiz': $seconds += 28; break;
			case 'finder': case 'match': $seconds += 35; break;
			case 'water_garden': $seconds += 55; break;
				case 'water_garden': $seconds += 55; break;
				case 'verse_puzzle': $seconds += 45; break;
				case 'reflection': $seconds += 55; break;
				default: $seconds += 15;
			}
		}
		$checks = [
			'interactions' => $interaction_count >= 1,
			'reflection' => $reflection_count >= 1,
			'story' => $dialogue_count >= 1,
		];
		$score = (int) round( count( array_filter( $checks ) ) / count( $checks ) * 100 );
		$issues = [];
		if ( ! $checks['interactions'] ) $issues[] = 'دست‌کم یک تعامل واقعی از نوع انتخاب، پازل، آزمون، جورکردن یا جست‌وجو لازم است.';
		if ( ! $checks['reflection'] ) $issues[] = 'حداقل یک مرحلهٔ تأمل پایانی برای پاسخ شخصی دانش‌آموز اضافه کنید.';
		if ( ! $checks['story'] ) $issues[] = 'بازی باید یک زمینهٔ داستانی/گفت‌وگویی داشته باشد.';
		$suggestions = $seconds < 180 ? [ 'تخمین ایستای runtime زیر ۳ دقیقه است؛ طول تجربه را فقط اگر با هدف آموزشی سازگار است افزایش دهید. زمان هنوز با دانش‌آموز آزموده نشده است.' ] : [];
			return [ 'ok' => empty( $issues ), 'score' => $score, 'steps' => count($steps), 'interactions' => $interaction_count, 'reflection' => $reflection_count, 'seconds' => $seconds, 'estimated_seconds' => $seconds, 'duration_tested' => false, 'checks' => $checks, 'issues' => $issues, 'suggestions' => $suggestions ];
		}
	
		/**
		 * Check an external package's technical readiness without pretending its
		 * HTML gameplay has the inline game's structured step list. The actual
		 * lesson still goes through the normal Validator review after submission.
		 */
		private static function assess_external_package( int $package_id ): array {
			global $wpdb;
			$checks = [ 'package_approved' => false, 'manifest_matches' => false, 'entry_safe' => false ];
			$issues = [];
			$package = null;

			if ( $package_id < 1 ) {
				$issues[] = 'به این درس بستهٔ بازی خارجی متصل نشده است.';
			} elseif ( ! class_exists( 'STP_Game_Packages' ) ) {
				$issues[] = 'بررسی فنی بستهٔ بازی در این نسخه در دسترس نیست.';
			} else {
				$package = $wpdb->get_row( $wpdb->prepare(
					"SELECT slug, version, entry, base_path, manifest, review_status FROM {$wpdb->prefix}stp_game_packages WHERE id=%d",
					$package_id
				) );
				if ( ! $package ) {
					$issues[] = 'بستهٔ متصل‌شده در فهرست بسته‌های بازی پیدا نشد.';
				} else {
					$checks['package_approved'] = (string) $package->review_status === STP_Game_Packages::RUNNABLE_STATUS;
					if ( ! $checks['package_approved'] ) $issues[] = 'بستهٔ بازی هنوز تأیید فنی نشده است.';

					$manifest = STP_Game_Packages::decode_manifest( (string) $package->manifest );
					$checks['manifest_matches'] = is_array( $manifest )
						&& (string) ( $manifest['slug'] ?? '' ) === (string) $package->slug
						&& (string) ( $manifest['version'] ?? '' ) === (string) $package->version;
					if ( ! $checks['manifest_matches'] ) $issues[] = 'مانیفست بسته نامعتبر است یا شناسه/نسخهٔ آن با رکورد بسته تطبیق ندارد.';

					$expected_base_path = 'games/' . (string) $package->slug . '/';
					$path_safe = (string) $package->base_path === $expected_base_path
						&& STP_Game_Packages::is_safe_path( (string) $package->base_path, (string) $package->entry );
					$entry_exists = false;
					if ( $path_safe && defined( 'STP_PATH' ) ) {
						$plugin_root = rtrim( STP_PATH, '/\\' );
						$games_root = realpath( $plugin_root . DIRECTORY_SEPARATOR . 'games' );
						$package_path = $plugin_root . DIRECTORY_SEPARATOR . trim( (string) $package->base_path, '/\\' );
						$package_root = realpath( $package_path );
						$entry_path = realpath( $plugin_root . DIRECTORY_SEPARATOR . trim( (string) $package->base_path, '/\\' ) . DIRECTORY_SEPARATOR . ltrim( (string) $package->entry, '/\\' ) );
						if ( false !== $games_root && false !== $package_root && false !== $entry_path ) {
							$expected_package_root = rtrim( $games_root, '/\\' ) . DIRECTORY_SEPARATOR . (string) $package->slug;
							$package_prefix = rtrim( $expected_package_root, '/\\' ) . DIRECTORY_SEPARATOR;
							$package_is_canonical = $package_root === $expected_package_root;
							$entry_exists = $package_is_canonical && is_file( $entry_path ) && 0 === strpos( $entry_path, $package_prefix );
						}
					}
					$checks['entry_safe'] = $path_safe && $entry_exists;
					if ( ! $checks['entry_safe'] ) $issues[] = 'فایل ورودی بسته وجود ندارد یا مسیر آن امن نیست.';
				}
			}

			return [
				'ok' => empty( $issues ),
				'mode' => 'external_package',
				'score' => null,
				'steps' => 0,
				'interactions' => 0,
				'reflection' => 0,
				'seconds' => 0,
				'estimated_seconds' => 0,
				'duration_tested' => false,
				'checks' => $checks,
				'issues' => $issues,
				'suggestions' => [],
				'educational_review_required' => true,
			];
		}

		public static function assess_course( int $course_id ): array {
			global $wpdb;
			$has_external_schema = class_exists( 'STP_Schema' )
				&& STP_Schema::table_exists( 'stp_game_packages' )
				&& STP_Schema::column_exists( 'stp_lessons', 'content_type' )
				&& STP_Schema::column_exists( 'stp_lessons', 'game_package_id' );
			$columns = 'id, lesson_number, title, game_config';
			if ( $has_external_schema ) $columns .= ', content_type, game_package_id';
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d ORDER BY lesson_number ASC", $course_id ) ) ?: [];
			$issues = []; $reports = [];
			foreach ( $rows as $row ) {
				$report = $has_external_schema && 'external' === (string) ( $row->content_type ?? '' )
					? self::assess_external_package( (int) ( $row->game_package_id ?? 0 ) )
					: self::assess( json_decode( (string) $row->game_config, true ) );
				$reports[] = [ 'lesson_id'=>(int)$row->id, 'lesson_number'=>(int)$row->lesson_number, 'title'=>(string)$row->title, 'report'=>$report ];
				if ( ! $report['ok'] ) $issues[] = 'درس '.$row->lesson_number.' «'.$row->title.'»: '.implode(' ', $report['issues']);
		}
		return [ 'ok' => !empty($rows) && empty($issues), 'lessons' => count($rows), 'issues' => $issues, 'reports' => $reports ];
		}
	
		public static function summary( array $report ): string {
			if ( 'external_package' === ( $report['mode'] ?? '' ) ) {
				if ( ! empty( $report['ok'] ) ) return 'بستهٔ بازی خارجی تأیید فنی شده و مانیفست/مسیر آن معتبر است؛ بازبینی محتوایی ناظر همچنان لازم است.';
				return 'بستهٔ بازی خارجی آماده نیست: ' . implode( ' ', (array) ( $report['issues'] ?? [] ) );
			}
			return sprintf( 'چک‌لیست %d%% · %d مرحله · تخمین ایستای %d دقیقه (آزمون‌نشده)', (int)$report['score'], (int)$report['steps'], max(1, (int)ceil($report['seconds']/60)) );
		}
}
