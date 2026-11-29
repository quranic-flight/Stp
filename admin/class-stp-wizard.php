<?php
/**
 * class-stp-wizard.php — ویزاردِ شروع به کار (فاز F)
 *
 * صفحه‌ای که وضعیتِ راه‌اندازی را نشان می‌دهد و با یک کلیک دیتای نمونه می‌سازد،
 * تا مدیرِ تازه‌نصب فوراً بفهمد روابط چیست و چطور از افزونه بهره بگیرد.
 *
 * @package ShajarehTayyebah
 * @since   2.8.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Wizard {

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 24 );
		add_action( 'admin_post_stp_seed', [ __CLASS__, 'handle_seed' ] );
		add_action( 'admin_post_stp_purge', [ __CLASS__, 'handle_purge' ] );
	}

	public static function menu(): void {
		add_submenu_page(
			'stp-dashboard', 'شروع به کار', '🚀 شروع به کار',
			'manage_stp_users', 'stp-wizard', [ __CLASS__, 'page' ]
		);
	}

	public static function handle_seed(): void {
		if ( ! current_user_can('manage_stp_users') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_seed');
		require_once STP_PATH.'admin/class-stp-seeder.php';
		// همیشه دیتای تازه: اگر قبلاً ساخته شده، اول پاک کن
		if ( STP_Seeder::is_seeded() ) STP_Seeder::purge();
		$res = STP_Seeder::run();
			unset( $res['demo_password'] );
		set_transient( 'stp_seed_msg', $res, 60 );
		wp_redirect( admin_url('admin.php?page=stp-wizard') );
		exit;
	}

	public static function handle_purge(): void {
		if ( ! current_user_can('manage_stp_users') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_purge');
		require_once STP_PATH.'admin/class-stp-seeder.php';
		STP_Seeder::purge();
		wp_redirect( admin_url('admin.php?page=stp-wizard&purged=1') );
		exit;
	}

	public static function page(): void {
		require_once STP_PATH.'admin/class-stp-seeder.php';
		global $wpdb;
		$n_courses = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses");
		$n_coach   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}usermeta WHERE meta_key='{$wpdb->prefix}capabilities' AND meta_value LIKE '%stp_coach%'");
		$n_lessons = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons");
		$seeded    = STP_Seeder::is_seeded();
		$msg       = get_transient('stp_seed_msg'); if ($msg) delete_transient('stp_seed_msg');
		$demo_password = current_user_can( 'manage_stp_users' ) ? (string) get_option( 'stp_demo_pass', '' ) : '';

		$steps = [
			['🌳','تعریفِ درخت‌ها (دوره‌ها)', $n_courses > 0, 'admin.php?page=stp-courses&stp_action=edit', 'ساخت دوره'],
			['📝','افزودنِ درس‌نامه‌ها',       $n_lessons > 0, 'admin.php?page=stp-courses', 'مدیریت درس‌ها'],
			['🧑‍🏫','افزودنِ مربی',            $n_coach > 0,   'admin.php?page=stp-users', 'اعطای نقش مربی'],
		];
		?>
		<div class="wrap stp-admin" dir="rtl">
			<div class="stp-hero">
				<h1>🚀 شروع به کار</h1>
				<p class="stp-sub">در چند گام، شجره طیبه را برای مدرسه‌ی خود آماده کنید.</p>
			</div>

			<?php if ( isset($_GET['purged']) ): ?><div class="notice notice-success is-dismissible"><p>دیتای نمونه پاک شد.</p></div><?php endif; ?>
				<?php if ( is_array($msg) ): ?>
					<div class="notice notice-<?php echo $msg['ok']?'success':'warning'; ?> is-dismissible"><p><?php echo esc_html($msg['msg']); ?></p></div>
				<?php endif; ?>
					<?php if ( $demo_password !== '' ): ?>
						<div class="notice notice-success" style="padding:12px 16px">
							<p><strong>🔑 رمزِ مشترک حساب‌های نمونه</strong></p>
							<p style="margin-bottom:8px">این رمز فقط برای مدیر افزونه در همین ویزارد نمایش داده می‌شود و برای staging/آزمایش است. پیش از بهره‌برداری واقعی، حساب‌های نمونه را حذف یا رمز آن‌ها را عوض کنید.</p>
							<table class="widefat striped" style="max-width:620px"><thead><tr><th>نقش</th><th>نام کاربری</th><th>رمز موقت</th></tr></thead><tbody>
							<?php foreach ( [ 'دانش‌آموز' => 'stp_demo_student', 'والد' => 'stp_demo_parent', 'مربی' => 'stp_demo_coach', 'تولیدکننده' => 'stp_demo_creator', 'ناظر' => 'stp_demo_validator' ] as $role => $login ): ?><tr><td><?php echo esc_html( $role ); ?></td><td><code><?php echo esc_html( $login ); ?></code></td><td><code><?php echo esc_html( $demo_password ); ?></code></td></tr><?php endforeach; ?>
						</tbody></table>
					</div>
				<?php endif; ?>

			<!-- گام‌های راه‌اندازی -->
			<div class="stp-section-title">گام‌های راه‌اندازی</div>
			<div class="stp-hub">
				<?php foreach ( $steps as $s ): list($ic,$label,$done,$url,$cta)=$s; ?>
					<div class="stp-feat">
						<div class="fic"><?php echo $done?'✅':$ic; ?></div>
						<h3><?php echo esc_html($label); ?></h3>
						<p><?php echo $done ? 'انجام شده 🌿' : 'هنوز انجام نشده.'; ?></p>
						<a class="go" href="<?php echo admin_url($url); ?>"><?php echo esc_html($cta); ?> ←</a>
					</div>
				<?php endforeach; ?>
			</div>

			<!-- دیتای نمونه -->
			<div class="stp-section-title">🌱 دیتای نمونه</div>
			<div class="stp-card">
				<?php if ( ! $seeded ): ?>
					<p style="margin:0 0 12px;line-height:2">
						با یک کلیک، یک <strong>سطحِ کاملِ نمونه</strong> ساخته می‌شود: ۸ درختِ نام‌دار (یکی با درس‌های واقعی)،
						به‌علاوه‌ی یک <strong>دانش‌آموز</strong>، <strong>والد</strong> و <strong>مربیِ</strong> نمونه با روابطشان —
						تا فوراً ببینید همه‌چیز چطور کنار هم کار می‌کند.
					</p>
					<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
						<?php wp_nonce_field('stp_seed'); ?>
						<input type="hidden" name="action" value="stp_seed">
						<button class="button button-primary">🌱 ساختِ دیتای نمونه</button>
					</form>
					<?php else: ?>
						<p style="margin:0 0 10px;color:var(--stp-green-dd);font-weight:600">✅ دیتای نمونه ساخته شده است.</p>
						<p style="font-size:12.5px;color:#c0392b;margin-top:10px">⚠️ این حساب‌ها فقط برای آزمایش‌اند و رمز آن‌ها در option خصوصی افزونه نگه‌داری می‌شود تا مدیر بتواند همیشه برای تست استفاده کند. پیش از بهره‌برداری واقعی، کاربران نمونه را پاک کنید یا برای هر حساب رمز تازه تعیین کنید.</p>
					<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" onsubmit="return confirm('دیتای نمونه (کاربران و درخت‌های نمونه) حذف شود؟');" style="margin-top:8px">
						<?php wp_nonce_field('stp_purge'); ?>
						<input type="hidden" name="action" value="stp_purge">
						<button class="button">🗑️ حذفِ دیتای نمونه</button>
					</form>
				<?php endif; ?>
			</div>

			<!-- راهنمای شورت‌کدها -->
			<div class="stp-section-title">🧩 شورت‌کدهای کلیدی</div>
			<div class="stp-card">
				<p style="margin:0 0 10px;color:var(--stp-muted,#666)">این‌ها همان شورت‌کدهایی‌اند که خودِ اپ (<code>[stp_app]</code>) پشتِ‌صحنه به‌کار می‌گیرد. معمولاً نیازی به استفاده‌ی دستی‌شان نیست — فقط برای مواردِ خاص یا صفحه‌سازیِ سفارشی.</p>

				<details style="margin-bottom:6px">
					<summary style="cursor:pointer;font-weight:600;padding:6px 0">🌳 پوسته‌ی اصلی</summary>
					<table class="form-table" style="margin:0 0 10px">
						<tr><th style="width:220px"><code>[stp_app]</code></th><td>پوسته‌ی کاملِ اپ — تنها شورت‌کدی که کاربر مستقیم می‌بیند؛ نقش‌آگاه است و همه‌ی نماها را خودش مسیریابی می‌کند.</td></tr>
					</table>
				</details>

				<details style="margin-bottom:6px">
					<summary style="cursor:pointer;font-weight:600;padding:6px 0">👨‍🎓 داشبوردها</summary>
					<table class="form-table" style="margin:0 0 10px">
						<tr><th style="width:220px"><code>[stp_student_dashboard]</code></th><td>خانه‌ی دانش‌آموز — درخت‌ها، میوه‌ها، تابلوی قهرمانان، اعلان‌ها.</td></tr>
						<tr><th><code>[stp_parent_dashboard]</code></th><td>پنلِ والد — سفرِ فرزند، ثبتِ مشاهده‌ی رشد، تابلویِ والدینِ همراه.</td></tr>
						<tr><th><code>[stp_course_tree]</code></th><td>نمایشِ مستقلِ یک درخت (خارج از پوسته‌ی اصلی).</td></tr>
					</table>
				</details>

				<details style="margin-bottom:6px">
					<summary style="cursor:pointer;font-weight:600;padding:6px 0">🎮 یادگیری و کارنامه</summary>
					<table class="form-table" style="margin:0 0 10px">
						<tr><th style="width:220px"><code>[stp_play_lesson lesson_id="X"]</code></th><td>پخشِ درس‌نامه‌ی تعاملی در قابِ ایزوله.</td></tr>
						<tr><th><code>[stp_report_card]</code></th><td>کارنامه‌ی یک درس (ابعادِ سنجش، تصمیم‌ها، تأمل‌ها).</td></tr>
						<tr><th><code>[stp_lesson_clues]</code></th><td>سرنخ‌های تفکرِ یک درس.</td></tr>
					</table>
				</details>

				<details style="margin-bottom:6px">
					<summary style="cursor:pointer;font-weight:600;padding:6px 0">🎥 کلاسِ مجازی</summary>
					<table class="form-table" style="margin:0 0 10px">
						<tr><th style="width:220px"><code>[stp_join_session]</code></th><td>پیوستن به جلسه‌ی زنده (Jitsi + پرسش‌وپاسخ).</td></tr>
						<tr><th><code>[stp_my_sessions]</code></th><td>فهرستِ جلساتِ پیشِ‌رو با شمارنده‌ی معکوس.</td></tr>
					</table>
				</details>

				<details style="margin-bottom:6px">
					<summary style="cursor:pointer;font-weight:600;padding:6px 0">✨ خلاقیت</summary>
					<table class="form-table" style="margin:0 0 10px">
						<tr><th style="width:220px"><code>[stp_lesson_challenges]</code></th><td>چالش‌های خلاقانه‌ی یک درس + فرمِ ارسال.</td></tr>
						<tr><th><code>[stp_open_questions]</code></th><td>سؤالاتِ بازِ یک درس.</td></tr>
						<tr><th><code>[stp_idea_bank]</code></th><td>گالریِ ایده‌ها با رأی‌گیری.</td></tr>
						<tr><th><code>[stp_monthly_winner]</code></th><td>ایده‌ی برترِ ماه.</td></tr>
					</table>
				</details>

				<details>
					<summary style="cursor:pointer;font-weight:600;padding:6px 0">💎 اقتصاد</summary>
					<table class="form-table" style="margin:0">
						<tr><th style="width:220px"><code>[stp_wallet]</code></th><td>کیفِ اعتبار — شارژ، انتقال، وقف، برداشت، تاریخچه.</td></tr>
					</table>
				</details>
			</div>
		</div>
		<?php
	}
}
