<?php
/**
 * Custom Bricks element for parent habit summaries.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! class_exists( '\Bricks\Element' ) ) return;

class STP_Bricks_Parent_Panel_Element extends \Bricks\Element {

	public $category = 'general';
	public $name     = 'stp-parent-panel';
	public $icon     = 'ti-chart-bar';

	public function get_label() {
		return 'پنل والدین';
	}

	public function get_keywords() {
		return [ 'والدین', 'parent', 'habits', 'گزارش', 'stp' ];
	}

	public function set_controls() {
		$this->controls['studentId'] = [
			'tab'         => 'content',
			'label'       => 'شناسه دانش‌آموز',
			'type'        => 'number',
			'min'         => 1,
			'description' => 'شناسه فرزند را وارد کنید. دسترسی همچنان در سرور با رابطه‌ی والد و دانش‌آموز بررسی می‌شود.',
		];
	}

	public function enqueue_scripts() {
		$css = STP_PATH . 'public/css/parent-panel.css';
		$js  = STP_PATH . 'public/js/parent-panel.js';
		wp_enqueue_script( 'chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', [], '4.4.1', true );
		wp_enqueue_style( 'stp-parent-panel', STP_URL . 'public/css/parent-panel.css', [], file_exists( $css ) ? filemtime( $css ) : STP_VERSION );
		wp_enqueue_script( 'stp-parent-panel', STP_URL . 'public/js/parent-panel.js', [ 'chartjs' ], file_exists( $js ) ? filemtime( $js ) : STP_VERSION, true );
	}

	private function in_builder(): bool {
		foreach ( [ 'bricks_is_builder', 'bricks_is_builder_main', 'bricks_is_builder_iframe', 'bricks_is_builder_call' ] as $fn ) {
			if ( function_exists( $fn ) && $fn() ) return true;
		}
		return false;
	}

	public function render() {
		$this->set_attribute( '_root', 'class', 'stp-parent-panel' );

		if ( $this->in_builder() ) {
			echo '<section ' . $this->render_attributes( '_root' ) . '><p class="stp-parent-panel__message">پنل والدین<br><small>خلاصه‌ی شاخص‌های مرور فرزند در صفحه‌ی سایت نمایش داده می‌شود.</small></p></section>';
			return;
		}

		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		if ( ! is_user_logged_in() || ( ! in_array( 'stp_parent', $roles, true ) && ! current_user_can( 'manage_options' ) ) ) {
			echo '<section ' . $this->render_attributes( '_root' ) . '><p class="stp-parent-panel__message">این پنل فقط برای والدین و مدیران در دسترس است.</p></section>';
			return;
		}

		$student_id = absint( $this->settings['studentId'] ?? 0 );
		if ( ! $student_id ) {
			echo '<section ' . $this->render_attributes( '_root' ) . '><p class="stp-parent-panel__message">شناسه‌ی دانش‌آموز را در تنظیمات این المان وارد کنید.</p></section>';
			return;
		}

		$this->set_attribute( '_root', 'data-api', esc_url( rest_url( 'stp/v2/garden/habits' ) ) );
		$this->set_attribute( '_root', 'data-nonce', wp_create_nonce( 'wp_rest' ) );
		$this->set_attribute( '_root', 'data-student-id', (string) $student_id );
		?>
		<section <?php echo $this->render_attributes( '_root' ); ?> aria-labelledby="stp-parent-panel-title">
			<header class="stp-parent-panel__header">
				<div>
					<p class="stp-parent-panel__eyebrow">باغ شخصی</p>
					<h2 id="stp-parent-panel-title">رشد عادت‌ها</h2>
				</div>
				<span class="stp-parent-panel__status" data-status role="status" aria-live="polite">در حال دریافت…</span>
			</header>
			<div class="stp-parent-panel__metrics" data-metrics hidden>
				<div class="stp-parent-panel__metric stp-parent-panel__metric--days">
					<div class="stp-parent-panel__metric-heading"><span>روزهای مرور ثبت‌شده</span><strong data-days>۰</strong></div>
					<div class="stp-parent-panel__bar" role="progressbar" aria-label="روزهای مرور ثبت‌شده؛ نمایش تا ۱۰۰ روز" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-days-bar><span></span></div>
					<p data-days-caption>نوار تا ۱۰۰ روز نمایش داده می‌شود.</p>
				</div>
				<div class="stp-parent-panel__metric stp-parent-panel__metric--streak">
					<span>استریک مرور</span>
					<strong data-streak>۰</strong>
					<small>روز پیاپی</small>
				</div>
				<div class="stp-parent-panel__metric stp-parent-panel__metric--ratio">
					<div class="stp-parent-panel__metric-heading"><span>عمل به پیمان</span><strong data-ratio>۰٪</strong></div>
					<div class="stp-parent-panel__bar" role="progressbar" aria-label="نسبت عمل به پیمان" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-ratio-bar><span></span></div>
				</div>
			</div>
			<div class="stp-parent-panel__charts" data-charts hidden>
				<canvas data-days-chart height="160"></canvas>
				<canvas data-ratio-chart height="160"></canvas>
			</div>

		</section>
		<?php
	}
}
