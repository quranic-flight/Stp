<?php
/**
 * class-stp-workshop.php — کارگاهِ تولیدکننده (مارکت‌پلیس) — فاز C
 *
 * فضای اختصاصیِ تولیدکننده: فقط محتوای خودش، وضعیتِ تأیید، آمارِ اثرگذاری،
 * گردش‌کارِ «ارسال برای تأیید»، برترین تولیدکنندگان و ملاک‌های داوری.
 *
 * @package ShajarehTayyebah
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Workshop {

	const STATUS = [
		'draft'             => ['✏️ پیش‌نویس', 'stp-pill--off'],
		'pending'           => ['⏳ منتظر تأیید ناظر', 'stp-pill--gold'],
		'approved'          => ['✅ تأییدشده و منتشر', 'stp-pill--on'],
		'needs_edit'        => ['✍️ نیازمند اصلاح', 'stp-pill--gold'],
		'rejected'          => ['❌ ردشده', 'stp-pill--off'],
		/* شکاف #۸: needs_reapproval از قبل توسط STP_Course_Admin::flag_for_reapproval_if_needed
		 * و STP_Validator تولید و مصرف می‌شد، اما در این نقشه نبود؛ نتیجه: محتوایی که
		 * پس از تأیید ویرایش شده بود، در کارگاه به‌عنوان «پیش‌نویس» نمایش داده می‌شد
		 * و تولیدکننده نمی‌فهمید در صف بازبینی مجدد است. */
		'needs_reapproval'  => ['🔁 نیازمند بازبینیِ مجدد', 'stp-pill--gold'],
	];

	/* شکاف #۸ — چهار حالت ویترین از دو محور موجود (validation_status + listed).
	 * محور «listed» از قبل در STP_Market::marketplace() رعایت می‌شود؛ اینجا فقط
	 * خوانده و قابل‌تغییر می‌شود. مقدار تازه‌ای به validation_status اضافه نشد. */
	const SHELF_DRAFT     = 'draft';
	const SHELF_PENDING   = 'pending';
	const SHELF_PUBLISHED = 'published';
	const SHELF_SUSPENDED = 'suspended';

	/** نگاشت دو محور به یکی از چهار حالت ویترین. */
	public static function shelf_state( $course ): string {
		$vs     = (string) ( $course->validation_status ?: 'draft' );
		$listed = isset( $course->listed ) ? (int) $course->listed : 1;

		if ( $vs === 'approved' ) {
			return $listed === 1 ? self::SHELF_PUBLISHED : self::SHELF_SUSPENDED;
		}
		if ( in_array( $vs, [ 'pending', 'needs_reapproval' ], true ) ) {
			return self::SHELF_PENDING;
		}
		return self::SHELF_DRAFT;
	}

	/** برچسب فارسی + رنگ چهار حالت ویترین. */
	public static function shelf_badge( string $state ): array {
		$map = [
			self::SHELF_DRAFT     => [ '✏️ پیش‌نویس',              'stp-pill--off'  ],
			self::SHELF_PENDING   => [ '⏳ در انتظار تأیید',        'stp-pill--gold' ],
			self::SHELF_PUBLISHED => [ '✅ منتشرشده',              'stp-pill--on'   ],
			self::SHELF_SUSPENDED => [ '⏸️ متوقف (خارج از بازارچه)', 'stp-pill--off'  ],
		];
		return $map[ $state ] ?? $map[ self::SHELF_DRAFT ];
	}

	/**
	 * شکاف #۸: در حالت توقف، ویرایش محتوا و درج تازه ممنوع است.
	 *
	 * چرا فقط توقف؟ حالت‌های pending/needs_edit عمداً ویرایش‌پذیر می‌مانند:
	 * تولیدکننده باید بتواند ایراد ناظر را رفع کند. منع ویرایش در آن حالت‌ها
	 * چرخهٔ اصلاح را قفل می‌کرد. توقف حالتی است که مالک/مدیر آگاهانه انتخاب
	 * کرده اثر از دسترس خارج شود، پس تغییر محتوای آن هم بی‌معنا و هم پرخطر است.
	 */
	public static function is_edit_locked( $course ): bool {
		return self::shelf_state( $course ) === self::SHELF_SUSPENDED;
	}

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 21 );
		add_action( 'admin_post_stp_submit_for_review', [ __CLASS__, 'handle_submit' ] );
		add_action( 'admin_post_stp_toggle_listing', [ __CLASS__, 'handle_toggle_listing' ] );
	}

	/**
	 * COACH-009 — پیش‌تر این تابع عمداً خالی بود با این استدلال که «کارگاه و
	 * کارخانه یک ورودی واحد دارند». اما `admin.php?page=stp-workshop` هیچ‌جا با
	 * add_submenu_page ثبت نمی‌شد، در حالی که **هشت** نقطه به آن اشاره می‌کردند:
	 * کارت هاب (`class-stp-admin-core.php:464` از طریق `feat()`) و شش ریدایرکت
	 * همین فایل (خطوط ۱۰۷، ۱۱۹، ۱۲۵، ۱۵۳، ۱۷۴، ۱۸۰).
	 *
	 * نتیجه یک ۴۰۳ خام بود — و بدتر: بلوک notice همین صفحه (خط ۲۲۲–۲۳۲) که پنج
	 * پیام فارسی توقف/لغو توقف را می‌سازد (شکاف #۸)، هرگز به چشم کاربر نمی‌رسید.
	 * یعنی «شکاف #۸» نوشته شده بود ولی مرده بود.
	 *
	 * چرا ثبت، نه حذف اسلاگ: صفحهٔ `page()` از قبل کامل است و مقصد ریدایرکت‌ها
	 * هم همین صفحه است. ثبت، هر هشت نقطه را بدون تغییر یک ریدایرکت زنده می‌کند.
	 *
	 * **چرا والد `null` و نه `stp-dashboard`:** ثبت ساده در منو یک نقص تازه
	 * می‌ساخت — دو ورودی با آیکون 🏭 و نام تقریباً یکسان («کارخانهٔ تولید و
	 * کارگاه من» و «کارگاه تولید محتوا») و هر دو با capability یکسان، که
	 * تولیدکننده را گیج می‌کرد. این دقیقاً همان نگرانیِ کامنت اصلی بود.
	 * با `null` صفحه **ثبت می‌شود ولی در منو دیده نمی‌شود**، پس هر سه هدف با هم
	 * برآورده می‌شود: رفع ۴۰۳، زنده‌شدن شکاف #۸، و منوی تک‌ورودیِ کارخانه.
	 * این الگو در همین کدبیس جاافتاده است — `stp-manifesto`، `stp-audit`،
	 * `stp-revisions`، `stp-performance` و `stp-settings` در
	 * `class-stp-admin-core.php` (خطوط ۷۹، ۸۸–۹۱) همه با `null` ثبت می‌شوند.
	 *
	 * capability عمداً `stp_manage_contents` است — **همان** capability ثبتِ
	 * `stp-factory` (خط ۱۱۰۴ فایل کارخانه) و همان capability دروازهٔ handler
	 * `handle_toggle_listing()` (خط ۱۲۴). علت ریشه‌ای COACH-003 ناسازگاری همین
	 * capability میان «ثبت» و «دروازه» بود؛ اینجا یکسان است، پس تکرار نمی‌شود.
	 *
	 * ترتیب هوک هم بررسی شد: والد `stp-dashboard` در اولویت ۵ ثبت می‌شود
	 * (`class-stp-admin-core.php:17`) و این تابع در اولویت ۲۱ اجرا می‌شود.
	 */
	public static function menu(): void {
		/* پارامتر ۳ (عنوان منو) عمداً رشتهٔ غیرخالی است تا وردپرس یک ورودی
		 * سرگردان نسازد؛ با `null` به‌عنوان والد، این صفحه فقط از طریق لینک
		 * مستقیم و کارت هاب در دسترس است. */
		add_submenu_page(
			null,
			'کارگاه تولید محتوا',
			'🏭 کارگاه تولید محتوا',
			'stp_manage_contents',
			'stp-workshop',
			[ __CLASS__, 'page' ]
		);
	}

	/**
	 * شکاف #۸ — توقف/لغو توقف نمایش اثر («متوقف» ⇄ «منتشرشده»).
	 *
	 * این تصمیم عملیاتی است، نه داوری محتوایی؛ پس ستون listed تغییر می‌کند و
	 * validation_status دست‌نخورده می‌ماند. اگر حالت توقف را در validation_status
	 * می‌نوشتیم، اطلاعِ «ناظر این را تأیید کرده» از بین می‌رفت و پس از لغو توقف
	 * سیستم نمی‌دانست اثر قبلاً approved بوده یا هرگز تأیید نشده.
	 *
	 * فقط مالک اثر (یا مدیر) می‌تواند توقف/لغو کند — از همان STP_Ownership که
	 * بقیهٔ مسیرهای تولید استفاده می‌کنند.
	 */
	public static function handle_toggle_listing(): void {
		if ( ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_toggle_listing' );

		global $wpdb;
		$course_id = intval( $_POST['course_id'] ?? 0 );
		$target    = sanitize_key( wp_unslash( $_POST['target'] ?? '' ) ); // suspend | resume

		$course = $course_id ? $wpdb->get_row( $wpdb->prepare(
			"SELECT id, validation_status, listed FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) ) : null;

		if ( ! $course ) {
			wp_safe_redirect( admin_url( 'admin.php?page=stp-workshop&toggle=notfound' ) );
			exit;
		}

		$can = class_exists( 'STP_Ownership' )
			? STP_Ownership::can_manage_course( $course_id )
			: current_user_can( 'manage_stp_users' );
		if ( ! $can ) wp_die( 'دسترسی ندارید' );

		/* فقط اثری که تأیید شده معنا دارد توقف/لغو شود؛ پیش‌نویس و در‌انتظار
		 * از قبل منتشر نشده‌اند و تغییر listed روی آن‌ها اثر واقعی ندارد. */
		if ( (string) $course->validation_status !== 'approved' ) {
			wp_safe_redirect( admin_url( 'admin.php?page=stp-workshop&toggle=not_approved' ) );
			exit;
		}

		$listed = ( $target === 'suspend' ) ? 0 : ( ( $target === 'resume' ) ? 1 : -1 );
		if ( $listed < 0 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=stp-workshop&toggle=bad_target' ) );
			exit;
		}

		$wpdb->update( $wpdb->prefix . 'stp_courses',
			[ 'listed' => $listed, 'updated_at' => current_time( 'mysql' ) ],
			[ 'id' => $course_id ], [ '%d', '%s' ], [ '%d' ] );

		/* کش انتشار باید پاک شود، وگرنه دانش‌آموز تا انقضای کش همان درس را
		 * در دسترس می‌بیند و «توقف» بی‌اثر به‌نظر می‌رسد. */
		if ( class_exists( 'STP_Cache' ) ) {
			$lesson_ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d", $course_id ) );
			foreach ( (array) $lesson_ids as $lid ) {
				if ( method_exists( 'STP_Cache', 'forget_lesson' ) ) STP_Cache::forget_lesson( (int) $lid );
			}
		}

		if ( class_exists( 'STP_Notify' ) ) {
			$owner = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) );
			if ( $owner && $owner !== get_current_user_id() ) {
				STP_Notify::push( $owner, 'وضعیت نمایش اثرت تغییر کرد',
					$listed === 1 ? 'اثر شما دوباره در بازارچه نمایش داده می‌شود.' : 'اثر شما از بازارچه خارج (متوقف) شد.',
					'info' );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=stp-workshop&toggle=' . ( $listed === 1 ? 'resumed' : 'suspended' ) ) );
		exit;
	}

	/* ارسالِ یک دوره برای تأیید ناظر */
	public static function handle_submit(): void {
		if ( ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_submit_review' );
		global $wpdb;
		$course_id = intval( $_POST['course_id'] ?? 0 );
		$uid       = get_current_user_id();
		// فقط مالکِ محتوا (یا مدیر) می‌تواند ارسال کند
		$owner = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) );
		if ( $course_id && ( $owner === $uid || current_user_can('manage_stp_users') ) ) {
			/* شکاف #۸: اثری که در حالت توقف است نباید به صف ناظر برگردد.
			 * وگرنه «توقف» با یک کلیک دور زده می‌شد و اثر متوقف‌شده می‌توانست
			 * پس از تأیید دوباره بدون رفع توقف منتشر شود. */
			$course = $wpdb->get_row( $wpdb->prepare(
				"SELECT validation_status, listed FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) );
			if ( $course && self::is_edit_locked( $course ) ) {
				wp_safe_redirect( admin_url('admin.php?page=stp-workshop&toggle=not_approved') );
					exit;
			}
				/* مسیر قدیمی کارگاه نباید کنترل‌های کارخانه را دور بزند.
				 * دورهٔ بدون درس یا درسِ فاقد تعامل/روایت/تأمل به صف ناظر نمی‌رود. */
				$lesson_count = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d", $course_id
				) );
				if ( ! $lesson_count ) {
					wp_safe_redirect( admin_url('admin.php?page=stp-workshop&submit=no_lessons') );
					exit;
				}
				$quality = class_exists( 'STP_Game_Quality' )
					? STP_Game_Quality::assess_course( $course_id )
					: [ 'ok' => true ];
				if ( empty( $quality['ok'] ) ) {
					wp_safe_redirect( admin_url('admin.php?page=stp-workshop&submit=quality_incomplete') );
					exit;
				}
				$wpdb->update( $wpdb->prefix.'stp_courses',
					[ 'validation_status' => 'pending' ], [ 'id' => $course_id ] );
			}
			wp_safe_redirect( admin_url('admin.php?page=stp-workshop&submitted=1') );
			exit;
	}

	public static function page(): void {
		global $wpdb;
		$uid     = get_current_user_id();
		$is_admin = current_user_can('manage_stp_users');

		// محتوای خودِ تولیدکننده (مدیر همه را می‌بیند)
		$where = $is_admin ? '' : $wpdb->prepare( 'WHERE c.created_by=%d', $uid );
		$courses = $wpdb->get_results(
			"SELECT c.*,
			        (SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments e WHERE e.course_id=c.id) AS uses,
			        (SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons l WHERE l.course_id=c.id) AS lessons
			 FROM {$wpdb->prefix}stp_courses c $where ORDER BY c.id DESC"
		) ?: [];

			// آمار اثرگذاریِ کلی و صفِ اقدامِ تولیدکننده
			$total_uses = 0; $published = 0; $status_counts = array_fill_keys( array_keys( self::STATUS ), 0 );
			foreach ( $courses as $c ) {
				$total_uses += (int) $c->uses;
				if ( $c->validation_status === 'approved' ) $published++;
				$status = (string) ( $c->validation_status ?: 'draft' );
				if ( isset( $status_counts[ $status ] ) ) $status_counts[ $status ]++;
			}
			$credit = class_exists( 'STP_Economy' ) ? STP_Economy::balance( $uid ) : (int) get_user_meta( $uid, 'stp_credit', true );
			$withdrawable = class_exists( 'STP_Economy' ) ? STP_Economy::withdrawable_balance( $uid ) : 0;
		?>
		<div class="wrap stp-admin" dir="rtl">
			<div class="stp-hero">
				<h1>🏭 کارگاه تولید محتوا</h1>
				<p class="stp-sub">اینجا می‌سازی، اثرش را می‌بینی، و از زحمتت بهره می‌بری.</p>
				<div class="stp-badges">
					<span class="stp-chip">محتوای من: <b><?php echo count($courses); ?></b></span>
					<span class="stp-chip">منتشرشده: <b><?php echo $published; ?></b></span>
					<span class="stp-chip">کل استفاده: <b><?php echo number_format_i18n($total_uses); ?></b></span>
					<span class="stp-chip">اعتبار من: <b><?php echo number_format_i18n($credit); ?></b></span>
					<span class="stp-chip">قابل برداشت: <b><?php echo number_format_i18n($withdrawable); ?></b></span>
				</div>
			</div>
			<div class="stp-card" style="margin:14px 0;padding:14px 16px">
				<strong>گام بعدی شما</strong>
				<span style="margin-right:12px;color:var(--stp-muted)">
					<?php if ( $status_counts['needs_edit'] + $status_counts['rejected'] > 0 ) : ?>
						ابتدا نظر ناظر را در محتوای نیازمند اصلاح بررسی کنید.
					<?php elseif ( $status_counts['draft'] > 0 ) : ?>
						پیش‌نویس‌های ناتمام را کامل کنید و برای بازبینی بفرستید.
					<?php elseif ( $status_counts['pending'] + $status_counts['needs_reapproval'] > 0 ) : ?>
						محتوا در صف بررسی ناظر است؛ پس از تصمیم او وضعیت را دنبال کنید.
					<?php else : ?>
						یک دورهٔ تازه بسازید یا کیفیت آثار منتشرشده را بهتر کنید.
					<?php endif; ?>
				</span>
			</div>

			<?php if ( isset($_GET['submitted']) ): ?>
				<div class="notice notice-success is-dismissible"><p>محتوا برای تأیید ناظر ارسال شد. 🛡️</p></div>
			<?php endif; ?>
			<?php
			$submit_status = sanitize_key( wp_unslash( $_GET['submit'] ?? '' ) );
			$submit_messages = [
				'no_lessons'         => 'این دوره هنوز هیچ درسی ندارد؛ دست‌کم یک درس کامل اضافه کنید.',
				'quality_incomplete'  => 'همهٔ درس‌ها آمادهٔ ارسال نیستند؛ برای هر درس دست‌کم یک تعامل، یک روایت و یک مرحلهٔ تأمل لازم است.',
			];
			if ( isset( $submit_messages[ $submit_status ] ) ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php echo esc_html( $submit_messages[ $submit_status ] ); ?></p></div>
			<?php endif; ?>

			<?php
			/* شکاف #۸ — بازخورد عملیات توقف/لغو توقف. */
			$toggle = sanitize_key( wp_unslash( $_GET['toggle'] ?? '' ) );
			$toggle_msgs = [
				'suspended'    => [ 'success', 'نمایش اثر متوقف شد؛ از بازارچه و ثبت‌نام تازه خارج شد. محتوای تأییدشده و تاریخچه دست‌نخورده است.' ],
				'resumed'      => [ 'success', 'نمایش اثر دوباره فعال شد.' ],
				'not_approved' => [ 'warning', 'فقط اثر تأییدشده را می‌توان متوقف یا فعال کرد؛ این اثر در وضعیت تأییدشده نیست.' ],
				'bad_target'   => [ 'error',   'درخواست نامعتبر بود؛ هیچ تغییری ثبت نشد.' ],
				'notfound'     => [ 'error',   'اثر پیدا نشد.' ],
			];
			if ( isset( $toggle_msgs[ $toggle ] ) ):
				list( $tclass, $tmsg ) = $toggle_msgs[ $toggle ]; ?>
				<div class="notice notice-<?php echo esc_attr( $tclass ); ?> is-dismissible"><p><?php echo esc_html( $tmsg ); ?></p></div>
			<?php endif; ?>

			<div class="stp-section-title">محتوای من</div>
			<a href="<?php echo admin_url('admin.php?page=stp-courses&stp_action=edit'); ?>" class="button button-primary" style="margin-bottom:14px">➕ ساخت درس‌نامه/دوره‌ی جدید</a>

			<?php if ( $courses ): ?>
			<table class="wp-list-table widefat fixed striped">
				<thead><tr><th>عنوان</th><th>درس‌ها</th><th>استفاده</th><th>وضعیت ویترین</th><th>عملیات</th></tr></thead>
				<tbody>
				<?php foreach ( $courses as $c ):
					$vs     = $c->validation_status ?: 'draft';
					$shelf  = self::shelf_state( $c );
					$badge  = self::shelf_badge( $shelf );
					$locked = self::is_edit_locked( $c ); ?>
					<tr>
						<td><strong><?php echo esc_html($c->title); ?></strong>
							<?php if ( $locked ): ?>
								<div style="font-size:11.5px;color:#8a1f11;margin-top:3px">🔒 ویرایش و ارسال تا لغو توقف ممکن نیست.</div>
							<?php endif; ?>
						</td>
						<td><?php echo intval($c->lessons); ?></td>
						<td><?php echo number_format_i18n((int)$c->uses); ?></td>
						<td><span class="stp-pill <?php echo esc_attr($badge[1]); ?>"><?php echo esc_html($badge[0]); ?></span>
							<?php if ( in_array($vs,['needs_edit','rejected'],true) && ! empty($c->validator_note) ): ?>
								<div style="font-size:11.5px;color:#8a5b00;background:var(--stp-gold-l);border-radius:6px;padding:4px 8px;margin-top:4px">🛡️ ناظر: <?php echo esc_html($c->validator_note); ?></div>
							<?php endif; ?>
							<?php if ( $vs === 'needs_reapproval' ): ?>
								<div style="font-size:11.5px;color:#8a5b00;margin-top:4px">پس از تأیید ویرایش شده و در صف بازبینی مجدد است.</div>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $locked ): ?>
								<?php /* شکاف #۸: در حالت توقف، لینک ویرایش عمداً رندر نمی‌شود. */ ?>
								<span style="color:var(--stp-muted)">—</span>
							<?php else: ?>
								<a href="<?php echo admin_url('admin.php?page=stp-courses&stp_action=lessons&course_id='.$c->id); ?>">ویرایش</a>
							<?php endif; ?>
							<?php if ( ! $locked && in_array($vs, ['draft','needs_edit','rejected'], true) ): ?>
								<span class="stp-rowsep">|</span>
								<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:inline">
									<?php wp_nonce_field('stp_submit_review'); ?>
									<input type="hidden" name="action" value="stp_submit_for_review">
									<input type="hidden" name="course_id" value="<?php echo $c->id; ?>">
									<button type="submit" class="button button-small">ارسال برای تأیید</button>
								</form>
							<?php endif; ?>
							<?php if ( $vs === 'approved' ): ?>
								<span class="stp-rowsep">|</span>
								<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:inline">
									<?php wp_nonce_field('stp_toggle_listing'); ?>
									<input type="hidden" name="action" value="stp_toggle_listing">
									<input type="hidden" name="course_id" value="<?php echo (int) $c->id; ?>">
									<input type="hidden" name="target" value="<?php echo $locked ? 'resume' : 'suspend'; ?>">
									<button type="submit" class="button button-small"><?php echo $locked ? '▶️ لغو توقف' : '⏸️ توقف نمایش'; ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php else: ?>
				<div class="stp-empty"><div class="big">🌱</div><h3>هنوز محتوایی نساخته‌اید</h3>
				<p>اولین درس‌نامه را بسازید تا خونِ تازه به این درخت‌ها تزریق شود.</p></div>
			<?php endif; ?>

			<!-- ملاک‌های داوری -->
			<div class="stp-section-title">🎯 ملاک‌های داوریِ درس‌نامه</div>
			<div class="stp-card">
				<ul style="margin:0;padding-right:18px;line-height:2.1;font-size:13.5px;color:#333">
					<li><strong>وفاداری به فلسفه:</strong> دانش از درون بجوشد؛ با سؤال شروع کند نه سخنرانی.</li>
					<li><strong>تمرکز:</strong> یک مهارتِ محوریِ عمیق، نه چند پیامِ پراکنده.</li>
					<li><strong>رفتارمحوری:</strong> خروجی، تغییرِ رفتار باشد نه نمره‌ی آزمون.</li>
					<li><strong>تناسبِ سنی:</strong> لحن و مثال‌ها مناسبِ گروهِ سنی هدف.</li>
					<li><strong>رعایتِ خط قرمز:</strong> استنادهای دینی به‌صورت placeholder برای تأییدِ ناظر.</li>
					<li><strong>کیفیتِ تعامل:</strong> مکانیک‌های تعاملیِ متنوع و معنادار.</li>
				</ul>
			</div>

			<!-- برترین تولیدکنندگان -->
			<div class="stp-section-title">🏆 برترین تولیدکنندگان</div>
			<?php
			$top = $wpdb->get_results(
				"SELECT c.created_by AS uid,
				        COUNT(DISTINCT c.id) AS made,
				        (SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments e
				         JOIN {$wpdb->prefix}stp_courses cc ON cc.id=e.course_id
				         WHERE cc.created_by=c.created_by) AS uses
				 FROM {$wpdb->prefix}stp_courses c
				 WHERE c.created_by>0 AND c.validation_status='approved'
				 GROUP BY c.created_by ORDER BY uses DESC, made DESC LIMIT 5"
			) ?: [];
			?>
			<div class="stp-card">
				<?php if ($top): $rank=1; foreach ($top as $t): $u=get_userdata($t->uid); ?>
					<div style="display:flex;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid var(--stp-line)">
						<span style="font-size:18px"><?php echo ['🥇','🥈','🥉','🏅','🏅'][$rank-1] ?? '🏅'; ?></span>
						<span style="flex:1;font-weight:600"><?php echo esc_html($u ? $u->display_name : 'کاربر'); ?></span>
						<span style="font-size:12px;color:var(--stp-muted)"><?php echo intval($t->made); ?> درس‌نامه · <?php echo number_format_i18n((int)$t->uses); ?> استفاده</span>
					</div>
				<?php $rank++; endforeach; else: ?>
					<p style="color:var(--stp-muted);margin:0">وقتی درس‌نامه‌ها منتشر و استفاده شوند، برترین‌ها اینجا معرفی می‌شوند.</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
