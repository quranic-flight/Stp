<?php
/**
 * class-stp-media-gc.php — جمع‌آوری زباله‌ی رسانه (Media Garbage Collection)
 *
 * فایل‌های صوتی/تصویری/عکسی که کاربران آپلود کرده‌اند ولی دیگر در دیتابیس
 * به آن‌ها ارجاعی نیست (مثلاً پاسخ بازنگری‌شده یا چالش حذف‌شده) را به‌صورت
 * هفتگی پاک‌سازی می‌کند تا فضای دیسک سرور بی‌جهت پر نشود.
 *
 * اصول ایمنی:
 *   - فقط فایل‌های قدیمی‌تر از «دوره‌ی امان» (پیش‌فرض ۳۰ روز) بررسی می‌شوند،
 *     تا فایلی که تازه آپلود شده و هنوز در حال ثبت در دیتابیس است حذف نشود.
 *   - فقط فایل‌هایی حذف می‌شوند که در هیچ ستون media_url/recording_url نباشند.
 *   - فقط دو پوشه‌ی اختصاصی افزونه اسکن می‌شوند؛ هرگز کل کتابخانه‌ی رسانه.
 *   - فایل‌های محافظ مثل .htaccess و index.html هرگز حذف نمی‌شوند.
 *
 * @package ShajarehTayyebah
 * @since   2.1.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Media_GC {

	/** نام رویداد کرون هفتگی */
	const CRON_HOOK = 'stp_media_gc';

	/** پوشه‌های اختصاصی افزونه (نسبت به uploads/basedir) */
	const DIRS = [ '/stp-reflections/', '/stp-creative/' ];

	/** فایل‌هایی که هرگز نباید حذف شوند */
	const PROTECTED = [ '.htaccess', 'index.html', 'index.php', '.', '..' ];

	/* ── راه‌اندازی ─────────────────────────────────────────────── */
	public static function init(): void {
		add_action( self::CRON_HOOK, [ __CLASS__, 'run_gc' ] );

		// اطمینان از زمان‌بندی (اگر به هر دلیل پاک شده باشد دوباره برنامه‌ریزی می‌شود)
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule();
		}
	}

	/* ── زمان‌بندی هفتگی ────────────────────────────────────────── */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			// زمان‌بندی برای ساعت کم‌ترافیک (۳ بامداد فردا)
			$first = strtotime( 'tomorrow 3:00am' );
			wp_schedule_event( $first, 'weekly', self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/* ── دوره‌ی امان (روز) ──────────────────────────────────────── */
	private static function grace_days(): int {
		$days = (int) get_option( 'stp_media_gc_days', 30 );
		return max( 1, $days );      // حداقل ۱ روز، برای جلوگیری از حذف فایل تازه
	}

	/* ── اجرای اصلی پاک‌سازی ─────────────────────────────────────
	 * @param bool $dry_run اگر true باشد فقط شمارش می‌کند و چیزی حذف نمی‌شود.
	 * @return array{scanned:int,deleted:int,freed:int,kept:int}
	 */
	public static function run_gc( bool $dry_run = false ): array {
		$upload  = wp_upload_dir();
		$basedir = trailingslashit( $upload['basedir'] );
		$baseurl = trailingslashit( $upload['baseurl'] );

		$referenced = self::collect_referenced_urls();
		$cutoff     = time() - ( self::grace_days() * DAY_IN_SECONDS );

		$stats = [ 'scanned' => 0, 'deleted' => 0, 'freed' => 0, 'kept' => 0 ];

		foreach ( self::DIRS as $rel_dir ) {
			$root = $basedir . ltrim( $rel_dir, '/' );
			if ( ! is_dir( $root ) ) {
				continue;
			}

			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
			);

			foreach ( $iterator as $fileinfo ) {
				if ( ! $fileinfo->isFile() ) {
					continue;
				}

				$name = $fileinfo->getFilename();
				if ( in_array( $name, self::PROTECTED, true ) ) {
					continue;
				}

				$stats['scanned']++;
				$path = $fileinfo->getPathname();

				// فقط فایل‌های قدیمی‌تر از دوره‌ی امان
				if ( $fileinfo->getMTime() > $cutoff ) {
					$stats['kept']++;
					continue;
				}

				// ساخت URL متناظر این فایل برای بررسی ارجاع در دیتابیس
				$rel_path = str_replace( $basedir, '', $path );
				$file_url = $baseurl . str_replace( DIRECTORY_SEPARATOR, '/', $rel_path );

				if ( isset( $referenced[ $file_url ] ) ) {
					$stats['kept']++;
					continue;   // هنوز استفاده می‌شود — دست نزن
				}

				// فایل یتیم است
				$size = $fileinfo->getSize();
				if ( $dry_run ) {
					$stats['deleted']++;
					$stats['freed'] += $size;
				} elseif ( @unlink( $path ) ) {
					$stats['deleted']++;
					$stats['freed'] += $size;
				}
			}
		}

		if ( ! $dry_run ) {
			update_option( 'stp_media_gc_last', [
				'time'    => current_time( 'mysql' ),
				'scanned' => $stats['scanned'],
				'deleted' => $stats['deleted'],
				'freed'   => $stats['freed'],
				'kept'    => $stats['kept'],
			], false );
		}

		return $stats;
	}

	/* ── جمع‌آوری همه‌ی URLهای رسانه‌ای ارجاع‌شده در دیتابیس ──────
	 * خروجی یک آرایه با کلیدِ URL برای جستجوی O(1) است.
	 */
	private static function collect_referenced_urls(): array {
		global $wpdb;
		$p   = $wpdb->prefix;
		$set = [];

		$columns = [
			"SELECT media_url    AS u FROM {$p}stp_reflections            WHERE media_url    <> ''",
			"SELECT media_url    AS u FROM {$p}stp_challenge_submissions  WHERE media_url    <> ''",
			"SELECT media_url    AS u FROM {$p}stp_idea_bank              WHERE media_url    <> ''",
			"SELECT recording_url AS u FROM {$p}stp_sessions             WHERE recording_url <> ''",
		];

		foreach ( $columns as $sql ) {
			// جدول ممکن است در نسخه‌های قدیمی نباشد؛ خطا را بی‌صدا رد می‌کنیم
			$rows = $wpdb->get_col( $sql );
			if ( $rows ) {
				foreach ( $rows as $url ) {
					if ( $url ) {
						$set[ $url ] = true;
					}
				}
			}
		}

		return $set;
	}

	/* ── گزارش آخرین اجرا (برای صفحه‌ی تنظیمات) ─────────────────── */
	public static function last_report(): array {
		return get_option( 'stp_media_gc_last', [] );
	}
}
