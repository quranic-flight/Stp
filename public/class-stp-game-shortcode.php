<?php
/**
 * class-stp-game-shortcode.php — شورت‌کد نمایش بازی‌های خارجی
 *
 * استفاده:
 *   [stp_game slug="hamrah-mahdi" lesson_id="123" student_id="456"]
 *
 * بازی را در یک iframe بارگذاری و پُل ارتباطی (adapter) را تزریق می‌کند.
 *
 * @package ShajarehTayyebah
 * @since   3.37.0-dev.7
 */

defined( 'ABSPATH' ) || exit;

class STP_Game_Shortcode {

	public static function init(): void {
		add_shortcode( 'stp_game', [ __CLASS__, 'render' ] );
	}

	public static function render( $atts ): string {
		$a = shortcode_atts( [
			'slug'       => '',
			'lesson_id'   => '0',
			'student_id'  => '0',
			'height'      => '600',
			'width'       => '100%',
		], $atts );

		$slug = sanitize_text_field( $a['slug'] );
		if ( ! $slug ) {
			return '<p style="color:#b71c1c">⚠️ اسلاگ بازی مشخص نشده است.</p>';
		}

		// بررسی وضعیت بازی در دیتابیس
		global $wpdb;
		$package = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, review_status, version, entry, base_path, manifest FROM {$wpdb->prefix}stp_game_packages WHERE slug = %s",
			$slug
		) );

		if ( ! $package ) {
			return '<p style="color:#b71c1c">⚠️ بسته بازی با این اسلاگ یافت نشد.</p>';
		}

		if ( $package->review_status !== 'approved' ) {
			return '<p style="color:#b71c1c">⚠️ این بازی هنوز تأیید نشده است و قابل اجرا نیست.</p>';
		}

		$lesson_id  = intval( $a['lesson_id'] );
		$student_id = get_current_user_id();
		if ( current_user_can( 'manage_options' ) && intval( $a['student_id'] ) > 0 ) $student_id = intval( $a['student_id'] );
		if ( $lesson_id < 1 || $student_id < 1 ) return '<p style="color:#b71c1c">⚠️ درس یا کاربر برای اجرای بازی مشخص نیست.</p>';

		$lesson = $wpdb->get_row( $wpdb->prepare(
			"SELECT content_type, game_package_id FROM {$wpdb->prefix}stp_lessons WHERE id = %d",
			$lesson_id
		) );
		if ( ! $lesson || 'external' !== (string) $lesson->content_type || (int) $lesson->game_package_id !== (int) $package->id ) {
			return '<p style="color:#b71c1c">⚠️ این بازی به درس انتخاب‌شده متصل نیست.</p>';
		}
		if ( ! current_user_can( 'manage_options' ) && class_exists( 'STP_Authorization' ) ) {
			$access = STP_Authorization::student_lesson_access( $student_id, $lesson_id );
			if ( empty( $access['ok'] ) ) return '<p style="color:#b71c1c">⚠️ دسترسی شما به این درس تأیید نشد.</p>';
		}

		// ساخت URL بازی
		$base_path = (string) ( $package->base_path ?: "games/{$slug}/" );
		$entry_path = (string) ( $package->entry ?: 'index.html' );
		$entry_url = STP_Game_Packages::build_entry_url( $base_path, $entry_path );
		if ( ! $entry_url ) {
			return '<p style="color:#b71c1c">⚠️ مسیر بازی نامعتبر است.</p>';
		}

		// تولید nonce برای درخواست‌های REST
	$nonce = wp_create_nonce( 'wp_rest' );
	$api_base = rest_url( 'stp/v2/' );
	$report_url = add_query_arg( [ 'stp_view' => 'report_card', 'lesson' => $lesson_id ], remove_query_arg( [ 'stp_view', 'lesson', 'student' ] ) );

		// بارگذاری adapter
		$adapter_url = STP_URL . 'public/games/stp-game-adapter.js';
		wp_enqueue_script( 'stp-game-adapter', $adapter_url, [], STP_VERSION, true );

		$container_id = 'stp-game-container-' . esc_attr( $slug );
		$iframe_id    = 'stp-game-frame-' . esc_attr( $slug );

		ob_start();
		?>
<div id="<?php echo $container_id; ?>" class="stp-game-container"
	data-lesson-id="<?php echo esc_attr( $lesson_id ); ?>"
	data-student-id="<?php echo esc_attr( $student_id ); ?>"
	data-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-api-base="<?php echo esc_attr( $api_base ); ?>"
	data-report-url="<?php echo esc_attr( $report_url ); ?>"
		data-game-slug="<?php echo esc_attr( $slug ); ?>"
	data-package-version="<?php echo esc_attr( (string) ( $package->version ?? '' ) ); ?>"
	style="position:relative; max-width:<?php echo esc_attr( $a['width'] ); ?>; margin:0 auto;">
	<div class="stp-game-status" role="status" aria-live="polite" style="display:none;margin:0 0 10px;padding:10px 12px;border-radius:10px;font-size:13px;line-height:1.8"></div>
	<iframe id="<?php echo $iframe_id; ?>" class="stp-game-frame"
		src="<?php echo esc_url( $entry_url ); ?>"
		style="width:100%; height:<?php echo esc_attr( $a['height'] ); ?>px; border:1px solid #ccc; border-radius:8px;"
		allowfullscreen
		allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
		title="بازی خارجی <?php echo esc_attr( $slug ); ?>">
	</iframe>
	<noscript>
		<p style="color:#b71c1c">⚠️ برای اجرای بازی باید جاوااسکریپت فعال باشد.</p>
	</noscript>
</div>
		<?php
		return ob_get_clean();
	}
}
