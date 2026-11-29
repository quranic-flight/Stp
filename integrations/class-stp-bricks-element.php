<?php
/**
 * المان سفارشی Bricks: «باغ شخصی»
 *
 * - این فایل را خود Bricks (از طریق \Bricks\Elements::register_element) لود می‌کند، نه افزونه.
 * - داده‌ی باغ سمت مرورگر از /wp-json/stp/v2/garden/me گرفته می‌شود (garden.js)؛ اینجا فقط یک نقطه‌ی نصب سبک رندر می‌شود.
 * - داخل ادیتور Bricks فقط placeholder نشان داده می‌شود (بدون صدا زدن API).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! class_exists( '\Bricks\Element' ) ) return;   // اگر Bricks فعال نبود، بی‌سروصدا کنار می‌رود

class STP_Bricks_Garden_Element extends \Bricks\Element {

	public $category = 'general';
	public $name     = 'stp-garden';
	public $icon     = 'ti-heart';

	public function get_label() {
		return 'باغ شخصی';
	}

	public function get_keywords() {
		return [ 'باغ', 'garden', 'شجره', 'درخت', 'ستاره', 'stp' ];
	}

	public function set_controls() {
		$this->controls['courseUrl'] = [
			'tab'         => 'content',
			'label'       => 'الگوی نشانی صفحه‌ی دوره (درخت)',
			'type'        => 'text',
			'placeholder' => '/course-tree/?cid={course_id}',
			'description' => 'با کلیک روی درخت یا تابلوی نام دوره به این نشانی می‌رود. {course_id} جایگزین می‌شود. فقط نشانی همین سایت پذیرفته می‌شود. اگر خالی بماند، کلیک روی درخت جایی نمی‌رود.',
		];
		$this->controls['lessonUrl'] = [
			'tab'         => 'content',
			'label'       => 'الگوی نشانی درس',
			'type'        => 'text',
			'placeholder' => '/lesson/{lesson_id}/',
			'description' => 'اختیاری. {lesson_id} و {course_id} جایگزین می‌شوند. فقط نشانی همین سایت پذیرفته می‌شود. اگر خالی بماند، دکمه‌ی «برو به درس» نمایش داده نمی‌شود.',
		];
		$this->controls['gardenHeight'] = [
			'tab'     => 'content',
			'label'   => 'ارتفاع باغ',
			'type'    => 'number',
			'units'   => true,
			'css'     => [ [ 'property' => 'height' ] ],
		];
	}

	public function enqueue_scripts() {
		$css = STP_PATH . 'public/css/garden.css';
		$js  = STP_PATH . 'public/js/garden.js';
		wp_enqueue_style( 'stp-garden', STP_URL . 'public/css/garden.css', [], file_exists( $css ) ? filemtime( $css ) : STP_VERSION );
		wp_enqueue_script( 'stp-garden', STP_URL . 'public/js/garden.js', [], file_exists( $js ) ? filemtime( $js ) : STP_VERSION, true );
	}

	private function in_builder(): bool {
		foreach ( [ 'bricks_is_builder', 'bricks_is_builder_main', 'bricks_is_builder_iframe', 'bricks_is_builder_call' ] as $fn ) {
			if ( function_exists( $fn ) && $fn() ) return true;
		}
		return false;
	}

	public function render() {
		$settings = $this->settings;
		$this->set_attribute( '_root', 'class', 'stp-garden' );

		if ( $this->in_builder() ) {
			echo '<div ' . $this->render_attributes( '_root' ) . '><div class="stp-g-msg"><p>🌳 باغ شخصی<br><small>در صفحه‌ی اصلی سایت و برای دانش‌آموز واردشده نمایش داده می‌شود.</small></p></div></div>';
			return;
		}

		if ( ! is_user_logged_in() ) {
			$login = esc_url( wp_login_url( get_permalink() ?: home_url( '/' ) ) );
			echo '<div ' . $this->render_attributes( '_root' ) . '><div class="stp-g-msg"><p>برای دیدن باغت اول وارد شو 🌱</p><a class="stp-g-btn" href="' . $login . '">ورود</a></div></div>';
			return;
		}

		$this->set_attribute( '_root', 'data-api', esc_url_raw( rest_url( 'stp/v2/garden' ) ) );
		$this->set_attribute( '_root', 'data-nonce', wp_create_nonce( 'wp_rest' ) );
		if ( ! empty( $settings['courseUrl'] ) ) {
			$this->set_attribute( '_root', 'data-course-url', sanitize_text_field( $settings['courseUrl'] ) );
		}
		if ( ! empty( $settings['lessonUrl'] ) ) {
			$this->set_attribute( '_root', 'data-lesson-url', sanitize_text_field( $settings['lessonUrl'] ) );
		}

		echo '<div ' . $this->render_attributes( '_root' ) . '><div class="stp-g-msg"><p>در حال آماده کردن باغ… 🌱</p></div></div>';
	}
}
