<?php
/**
 * Custom Bricks element for B2B Landing Page — «طرح خادم-مربی».
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! class_exists( '\\Bricks\\Element' ) ) return;

class STP_Bricks_B2B_Landing_Element extends \Bricks\Element {

	public $category = 'general';
	public $name     = 'stp-b2b-landing';
	public $icon     = 'ti-school';

	public function get_label() {
		return 'صفحهٔ فرود B2B (طرح خادم-مربی)';
	}

	public function get_keywords() {
		return [ 'مدارس', 'مرکز', 'B2B', 'landing', 'ثبت‌نام', 'stp' ];
	}

	public function set_controls() {
		$this->controls['heroTitle'] = [
			'tab'         => 'content',
			'label'       => 'تیتر هیرو',
			'type'        => 'text',
			'default'     => 'ب škol بگذارید، crianças بزرگ بشوند',
		];
		$this->controls['heroSubtitle'] = [
			'tab'         => 'content',
			'label'       => 'زیرعنوان هیرو',
			'type'        => 'text',
			'default'     => 'طرح خادم-مربی: монаهایی برایلمونان و مربیان سر کلاس',
		];
	}

	public function enqueue_scripts() {
		$css = STP_PATH . 'public/css/b2b-landing.css';
		$js  = STP_PATH . 'public/js/b2b-landing.js';
		wp_enqueue_style( 'stp-b2b-landing', STP_URL . 'public/css/b2b-landing.css', [], file_exists( $css ) ? filemtime( $css ) : STP_VERSION );
		wp_enqueue_script( 'stp-b2b-landing', STP_URL . 'public/js/b2b-landing.js', [], file_exists( $js ) ? filemtime( $js ) : STP_VERSION, true );
		wp_localize_script( 'stp-b2b-landing', 'stpB2BLanding', [
			'apiUrl'  => rest_url( 'stp/v2/b2b/request' ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		] );
	}

	private function in_builder(): bool {
		foreach ( [ 'bricks_is_builder', 'bricks_is_builder_main', 'bricks_is_builder_iframe', 'bricks_is_builder_call' ] as $fn ) {
			if ( function_exists( $fn ) && $fn() ) return true;
		}
		return false;
	}

	public function render() {
		$heroTitle = trim( (string) ( $this->settings['heroTitle'] ?? '' ) );
		$heroSubtitle = trim( (string) ( $this->settings['heroSubtitle'] ?? '' ) );
		if ( $heroTitle === '' ) $heroTitle = 'طرح خادم-مربی';
		if ( $heroSubtitle === '' ) $heroSubtitle = 'با ما در تربیت نسل قرآنی همراه شوید';

		if ( $this->in_builder() ) {
			echo '<section ' . $this->render_attributes( '_root' ) . '><p class="stp-b2b-landing__message">صفحهٔ فرود B2B — برای بازدید، در محیط سایت باز کنید.</p></section>';
			return;
		}

		$this->set_attribute( '_root', 'class', 'stp-b2b-landing' );
		?>
		<section <?php echo $this->render_attributes( '_root' ); ?> aria-labelledby="stp-b2b-landing-hero-title">
			<header class="stp-b2b-landing__hero">
				<div class="stp-b2b-landing__hero-inner">
					<h1 id="stp-b2b-landing-hero-title" class="stp-b2b-landing__hero-title"><?php echo esc_html( $heroTitle ); ?></h1>
					<p class="stp-b2b-landing__hero-subtitle"><?php echo esc_html( $heroSubtitle ); ?></p>
				</div>
			</header>
			<section class="stp-b2b-landing__problem">
				<div class="stp-b2b-landing__container">
					<h2 class="stp-b2b-landing__section-title">چالش‌های centrosی</h2>
					<div class="stp-b2b-landing__problem-grid">
						<div class="stp-b2b-landing__problem-card">
							<div class="stp-b2b-landing__problem-icon">⚠️</div>
							<h3 class="stp-b2b-landing__problem-title">نقص در ردیابی رشد</h3>
							<p class="stp-b2b-landing__problem-desc">بدون پنل مربی، پیشرفت دانش‌آموزان در سایه می‌ماند.</p>
						</div>
						<div class="stp-b2b-landing__problem-card">
							<div class="stp-b2b-landing__problem-icon">📊</div>
							<h3 class="stp-b2b-landing__problem-title">فقدان گزارشات یکپارچه</h3>
							<p class="stp-b2b-landing__problem-desc">مطالب monkeysizzati و فراگیر وجود ندارد.</p>
						</div>
						<div class="stp-b2b-landing__problem-card">
							<div class="stp-b2b-landing__problem-icon">📱</div>
							<h3 class="stp-b2b-landing__problem-title">اتصال ضعیف با والدین</h3>
							<p class="stp-b2b-landing__problem-desc">همکاری منزل-مدرسه ضعیف است.</p>
						</div>
					</div>
				</div>
			</section>
			<section class="stp-b2b-landing__solution">
				<div class="stp-b2b-landing__container">
					<h2 class="stp-b2b-landing__section-title">راه‌حل: پنل مربی</h2>
					<div class="stp-b2b-landing__solution-content">
						<div class="stp-b2b-landing__solution-visual">
							<div class="stp-b2b-landing__coach-icon">👨‍🏫</div>
							<p class="stp-b2b-landing__solution-caption">مربی لیست دانش‌آموزان، استریک و پایبندی را در یک پنل یکسان می‌بیند.</p>
						</div>
						<div class="stp-b2b-landing__solution-list">
							<ul class="stp-b2b-landing__benefits">
								<li>نمایش فهرست دانش‌آموزان متصل به مربی</li>
								<li>شاخص‌های رشد: روزهای مرور، استریک، پایبندی</li>
								<li>доступ امن با بررسی نقش و مجوز</li>
							</ul>
						</div>
					</div>
				</div>
			</section>
			<section class="stp-b2b-landing__offer">
				<div class="stp-b2b-landing__container">
					<div class="stp-b2b-landing__highlight-box">
						<h3 class="stp-b2b-landing__offer-title">طرح خادم-مربی</h3>
						<p class="stp-b2b-landing__offer-desc">پیشنهاد ویژه برای مدارس و مراکز تربیتی که می‌خواهند با مربی خادم،ologia رشد دانش‌آموزان را-track کنند.</p>
					</div>
				</div>
			</section>
			<section class="stp-b2b-landing__form">
				<div class="stp-b2b-landing__container">
					<h2 class="stp-b2b-landing__section-title">ثبت‌نام برای دریافتANO طرح</h2>
					<form id="stp-b2b-landing-form" novalidate>
						<div class="stp-b2b-landing__form-row stp-b2b-landing__form-grid">
							<div class="stp-b2b-landing__form-group">
								<label class="stp-b2b-landing__form-label">نام مرکز</label>
								<input type="text" name="center_name" required placeholder="مثلا مدرسه ارشاد امین">
							</div>
							<div class="stp-b2b-landing__form-group">
								<label class="stp-b2b-landing__form-label">نام مدیر</label>
								<input type="text" name="director_name" required placeholder="مثلا احمد احمدی">
							</div>
						</div>
						<div class="stp-b2b-landing__form-row stp-b2b-landing__form-grid">
							<div class="stp-b2b-landing__form-group">
								<label class="stp-b2b-landing__form-label">شهر</label>
								<input type="text" name="city" required placeholder="مثلا تهران">
							</div>
							<div class="stp-b2b-landing__form-group">
								<label class="stp-b2b-landing__form-label">تعداد تقریبی دانش‌آموز</label>
								<input type="number" name="student_count" min="1" required placeholder="مثلا 250">
							</div>
						</div>
						<div class="stp-b2b-landing__form-row">
							<div class="stp-b2b-landing__form-group">
								<label class="stp-b2b-landing__form-label">شماره تماس</label>
								<input type="tel" name="phone" required placeholder="مثلا 09123456789">
							</div>
						</div>
						<button type="submit" class="stp-b2b-landing__submit-btn" id="stp-b2b-landing-submit">ارسال درخواست</button>
						<input type="text" name="website_url" tabindex="-1" autocomplete="off" style="display:none !important; visibility:hidden !important; position:absolute !important; left:-9999px !important;">
						<p class="stp-b2b-landing__form-message" id="stp-b2b-landing-message" role="status" aria-live="polite"></p>
					</form>
				</div>
			</section>
		</section>
		<?php
	}
}


