<?php
/**
 * Custom Bricks element for coach student habit summaries.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! class_exists( '\\Bricks\\Element' ) ) return;

class STP_Bricks_Coach_Panel_Element extends \Bricks\Element {

	public $category = 'general';
	public $name     = 'stp-coach-panel';
	public $icon     = 'ti-user';

	public function get_label() {
		return 'پنل مربی';
	}

	public function get_keywords() {
		return [ 'مربی', 'coach', 'دانش‌آموز', 'students', 'habits', 'گزارش', 'stp' ];
	}

	public function set_controls() {
		$this->controls['title'] = [
			'tab'   => 'content',
			'label' => 'عنوان',
			'type'  => 'text',
			'default' => 'پنل مربی',
		];
	}

	public function enqueue_scripts() {
		$css = STP_PATH . 'public/css/coach-panel.css';
		$js  = STP_PATH . 'public/js/coach-panel.js';
		wp_enqueue_script( 'chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', [], '4.4.1', true );
		wp_enqueue_style( 'stp-coach-panel', STP_URL . 'public/css/coach-panel.css', [], file_exists( $css ) ? filemtime( $css ) : STP_VERSION );
		wp_enqueue_script( 'stp-coach-panel', STP_URL . 'public/js/coach-panel.js', [ 'chartjs' ], file_exists( $js ) ? filemtime( $js ) : STP_VERSION, true );
	}

	private function in_builder(): bool {
		foreach ( [ 'bricks_is_builder', 'bricks_is_builder_main', 'bricks_is_builder_iframe', 'bricks_is_builder_call' ] as $fn ) {
			if ( function_exists( $fn ) && $fn() ) return true;
		}
		return false;
	}

	public function render() {
		$this->set_attribute( '_root', 'class', 'stp-coach-panel' );

		$title = trim( (string) ( $this->settings['title'] ?? 'پنل مربی' ) );
		if ( $title === '' ) $title = 'پنل مربی';

		if ( $this->in_builder() ) {
			echo '<section ' . $this->render_attributes( '_root' ) . '><p class="stp-coach-panel__message">پنل مربی<br><small>فهرست دانش‌آموزان و شاخص‌های رشد در صفحهٔ سایت نمایش داده می‌شود.</small></p></section>';
			return;
		}

		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		if ( ! is_user_logged_in() || ( ! in_array( 'stp_coach', $roles, true ) && ! current_user_can( 'manage_options' ) ) ) {
			echo '<section ' . $this->render_attributes( '_root' ) . '><p class="stp-coach-panel__message">این پنل فقط برای مربیان و مدیران در دسترس است.</p></section>';
			return;
		}

		$this->set_attribute( '_root', 'data-students-api', esc_url( rest_url( 'stp/v2/garden/coach-students' ) ) );
		$this->set_attribute( '_root', 'data-habits-api', esc_url( rest_url( 'stp/v2/garden/habits' ) ) );
		$this->set_attribute( '_root', 'data-nonce', wp_create_nonce( 'wp_rest' ) );
		$this->set_attribute( '_root', 'data-title', esc_attr( $title ) );
		?>
		<section <?php echo $this->render_attributes( '_root' ); ?> aria-labelledby="stp-coach-panel-title">
			<header class="stp-coach-panel__header">
				<div>
					<p class="stp-coach-panel__eyebrow">پنل مربی</p>
					<h2 id="stp-coach-panel-title"><?php echo esc_html( $title ); ?></h2>
				</div>
				<span class="stp-coach-panel__status" data-status role="status" aria-live="polite">در حال دریافت…</span>
			</header>
			<div class="stp-coach-panel__body">
				<aside class="stp-coach-panel__students">
					<h3>دانش‌آموزان من</h3>
					<ul class="stp-coach-panel__student-list" data-student-list></ul>
				</aside>
				<section class="stp-coach-panel__detail" data-detail hidden>
					<header class="stp-coach-panel__detail-header">
						<h3 data-student-name>—</h3>
						<span class="stp-coach-panel__status" data-detail-status role="status" aria-live="polite"></span>
					</header>
					<div class="stp-coach-panel__metrics" data-metrics hidden>
						<div class="stp-coach-panel__metric stp-coach-panel__metric--days">
							<div class="stp-coach-panel__metric-heading"><span>روزهای مرور ثبت‌شده</span><strong data-days>۰</strong></div>
							<div class="stp-coach-panel__bar" role="progressbar" aria-label="روزهای مرور ثبت‌شده؛ نمایش تا ۱۰۰ روز" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-days-bar><span></span></div>
							<p data-days-caption>نوار تا ۱۰۰ روز نمایش داده می‌شود.</p>
						</div>
						<div class="stp-coach-panel__metric stp-coach-panel__metric--streak">
							<span>استریک مرور</span>
							<strong data-streak>۰</strong>
							<small>روز پیاپی</small>
						</div>
						<div class="stp-coach-panel__metric stp-coach-panel__metric--ratio">
							<div class="stp-coach-panel__metric-heading"><span>عمل به پیمان</span><strong data-ratio>۰٪</strong></div>
							<div class="stp-coach-panel__bar" role="progressbar" aria-label="نسبت عمل به پیمان" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-ratio-bar><span></span></div>
						</div>
					</div>
					<div class="stp-coach-panel__charts" data-charts hidden>
						<canvas data-days-chart height="160"></canvas>
						<canvas data-ratio-chart height="160"></canvas>
					</div>

				</section>
			</div>
		</section>
		<?php
	}
}
