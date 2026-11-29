<?php
/**
 * class-stp-users-admin.php — مدیریت کاربران و نقش‌ها (فاز A)
 *
 * صفحه‌ای روان برای مدیر: دیدن کاربران، جست‌وجو، و اعطای نقش به‌صورت
 * تک یا گروهی (انتخابِ چند کاربر و ارتقای هم‌زمان).
 *
 * @package ShajarehTayyebah
 * @since   2.3.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Users_Admin {

	const ROLES = [
		'stp_student'   => '🎓 دانش‌آموز',
		'stp_parent'    => '👨‍👩‍👧 والد',
		'stp_coach'     => '🧑‍🏫 مربی',
		'stp_creator'   => '✍️ تولیدکننده',
		'stp_validator' => '🛡️ ناظر',
		'stp_admin'     => '👑 مدیر شجره طیبه',
	];

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 20 );
		add_action( 'admin_post_stp_assign_role', [ __CLASS__, 'handle_assign' ] );
		add_action( 'admin_post_stp_req_decide', [ __CLASS__, 'handle_request_decision' ] );
	}

	public static function handle_request_decision(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_req_decide' );
		$uid = intval( $_POST['uid'] ?? 0 );
		if ( sanitize_key($_POST['decision'] ?? '') === 'approve' ) {
			STP_Role_Requests::approve( $uid );
		} else {
			STP_Role_Requests::reject( $uid );
		}
		wp_redirect( admin_url('admin.php?page=stp-users&req=done') );
		exit;
	}

	public static function menu(): void {
		add_submenu_page(
			'stp-dashboard', 'کاربران و نقش‌ها', '👤 کاربران و نقش‌ها',
			'manage_stp_users', 'stp-users', [ __CLASS__, 'page' ]
		);
	}

	/* ── اعمالِ اعطای نقش (تک یا گروهی) ─────────────────────────── */
	public static function handle_assign(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_assign_role' );

		$role = sanitize_key( $_POST['role'] ?? '' );
		if ( ! array_key_exists( $role, self::ROLES ) ) {
			self::redirect( 'bad_role' ); return;
		}
		$ids = array_map( 'intval', (array) ( $_POST['user_ids'] ?? [] ) );
		$ids = array_filter( $ids );
		if ( ! $ids ) { self::redirect( 'no_user' ); return; }

		$mode = sanitize_key( $_POST['mode'] ?? 'set' ); // set | add
		$count = 0;
		foreach ( $ids as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u ) continue;
			// از تنزّلِ ناخواسته‌ی مدیرانِ کل وردپرس جلوگیری کن
			if ( in_array( 'administrator', (array) $u->roles, true ) && $mode === 'set' ) {
				$u->add_role( $role );
			} elseif ( $mode === 'add' ) {
				$u->add_role( $role );
			} else {
				$u->set_role( $role );
			}
			$count++;
		}
		self::redirect( 'done', $count );
	}

	private static function redirect( string $msg, int $n = 0 ): void {
		wp_redirect( add_query_arg(
			[ 'page' => 'stp-users', 'stp_msg' => $msg, 'n' => $n ],
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/* ── صفحه ───────────────────────────────────────────────────── */
	public static function page(): void {
		$search = isset($_GET['s']) ? sanitize_text_field( wp_unslash($_GET['s']) ) : '';
		$args = [ 'number' => 50, 'orderby' => 'registered', 'order' => 'DESC' ];
		if ( $search !== '' ) $args['search'] = '*' . $search . '*';
		$users = get_users( $args );
		?>
		<div class="wrap stp-admin" dir="rtl">
			<h1 class="wp-heading-inline">👤 کاربران و نقش‌ها</h1>
			<hr class="wp-header-end">

			<?php self::notice(); ?>

			<?php self::legacy_seed_notice(); ?>

			<?php
			/* درخواست‌های نقشِ در انتظار */
			$reqs = STP_Role_Requests::pending();
			if ( $reqs ):
				$rl = ['stp_parent'=>'👨‍👩‍👧 والد','stp_creator'=>'✍️ تولیدکننده','stp_coach'=>'🧑‍🏫 مربی','stp_validator'=>'🛡️ ناظر'];
			?>
			<div class="stp-card" style="border-right:4px solid var(--stp-gold)">
				<h3 style="margin:0 0 10px">🎭 درخواست‌های نقش (در انتظار تأیید)</h3>
				<table class="wp-list-table widefat striped">
					<thead><tr><th>کاربر</th><th>نقشِ درخواستی</th><th>فرزند (برای والد)</th><th>توضیح</th><th>عملیات</th></tr></thead>
					<tbody>
					<?php foreach ( $reqs as $p ): $r=$p['req']; ?>
						<tr>
							<td><strong><?php echo esc_html($p['user']->display_name); ?></strong><br><span style="font-size:12px;color:var(--stp-muted)"><?php echo esc_html($p['user']->user_login); ?></span></td>
							<td><span class="stp-pill stp-pill--gold"><?php echo esc_html($rl[$r['role']] ?? $r['role']); ?></span></td>
							<td style="font-size:12px"><?php echo esc_html($r['child_login'] ?? '—'); ?></td>
							<td style="font-size:12px"><?php echo esc_html($r['note'] ?? ''); ?></td>
							<td>
								<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:inline">
									<?php wp_nonce_field('stp_req_decide'); ?>
									<input type="hidden" name="action" value="stp_req_decide">
									<input type="hidden" name="uid" value="<?php echo $p['uid']; ?>">
									<button name="decision" value="approve" class="button button-small button-primary">تأیید</button>
									<button name="decision" value="reject" class="button button-small">رد</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php endif; ?>

			<div class="stp-card">
				<form method="get" style="display:flex;gap:8px;align-items:center;margin:0">
					<input type="hidden" name="page" value="stp-users">
					<input type="search" name="s" value="<?php echo esc_attr($search); ?>"
						placeholder="جست‌وجوی نام، نام‌کاربری یا ایمیل..." class="regular-text">
					<button class="button">جست‌وجو</button>
					<?php if ($search): ?><a class="button" href="<?php echo admin_url('admin.php?page=stp-users'); ?>">پاک کردن</a><?php endif; ?>
				</form>
			</div>

			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
				<?php wp_nonce_field('stp_assign_role'); ?>
				<input type="hidden" name="action" value="stp_assign_role">

				<!-- نوار عملیاتِ گروهی -->
				<div class="stp-card" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
					<strong>اعطای گروهی:</strong>
					<span style="color:var(--stp-muted);font-size:13px">کاربرانِ تیک‌خورده →</span>
					<select name="role" required>
						<option value="">— انتخاب نقش —</option>
						<?php foreach (self::ROLES as $r=>$label): ?>
							<option value="<?php echo esc_attr($r); ?>"><?php echo esc_html($label); ?></option>
						<?php endforeach; ?>
					</select>
					<label style="font-size:13px"><input type="radio" name="mode" value="set" checked> جایگزینی نقش</label>
					<label style="font-size:13px"><input type="radio" name="mode" value="add"> افزودن نقش</label>
					<button type="submit" class="button button-primary">اعمال بر انتخاب‌شده‌ها</button>
				</div>

				<table class="wp-list-table widefat fixed striped">
					<thead><tr>
						<td style="width:30px"><input type="checkbox" onclick="document.querySelectorAll('.stp-uchk').forEach(c=>c.checked=this.checked)"></td>
						<th>کاربر</th>
						<th>ایمیل</th>
						<th>نقش فعلی</th>
						<th style="width:90px">عملیات سریع</th>
					</tr></thead>
					<tbody>
					<?php if ( ! $users ): ?>
						<tr><td colspan="5" style="text-align:center;padding:24px">کاربری یافت نشد.</td></tr>
					<?php else: foreach ( $users as $u ):
						$current = array_values( array_intersect( array_keys(self::ROLES), (array)$u->roles ) );
						$cur_labels = array_map( fn($r)=>self::ROLES[$r], $current );
						?>
						<tr>
							<td><input type="checkbox" class="stp-uchk" name="user_ids[]" value="<?php echo $u->ID; ?>"></td>
							<td><strong><?php echo esc_html($u->display_name); ?></strong><br>
								<span style="color:var(--stp-muted);font-size:12px"><?php echo esc_html($u->user_login); ?></span></td>
							<td style="font-size:12px"><?php echo esc_html($u->user_email); ?></td>
							<td>
								<?php if ($cur_labels): ?>
									<?php foreach ($cur_labels as $cl): ?>
										<span class="stp-pill stp-pill--on"><?php echo esc_html($cl); ?></span>
									<?php endforeach; ?>
								<?php else: ?>
									<span class="stp-pill stp-pill--off"><?php echo esc_html( implode('، ', (array)$u->roles) ?: '—' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<select onchange="if(this.value){this.closest('tr').querySelector('.stp-uchk').checked=true; var f=this.closest('form'); f.querySelector('[name=role]').value=this.value; f.querySelector('[name=mode][value=set]').checked=true; f.submit();}">
									<option value="">تغییر به…</option>
									<?php foreach (self::ROLES as $r=>$label): ?>
										<option value="<?php echo esc_attr($r); ?>"><?php echo esc_html($label); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; endif; ?>
					</tbody>
				</table>
			</form>

			<p style="color:var(--stp-muted);font-size:12.5px;margin-top:10px">
				💡 «جایگزینی» نقش قبلی را عوض می‌کند؛ «افزودن» نقش جدید را کنار نقش فعلی می‌گذارد (مثلاً کاربری که هم والد است هم دانش‌آموز).
			</p>
		</div>
		<?php
	}

	private static function notice(): void {
		$msg = isset($_GET['stp_msg']) ? sanitize_key($_GET['stp_msg']) : '';
		if ( ! $msg ) return;
		$n = intval( $_GET['n'] ?? 0 );
		$map = [
			'done'     => ['success', "نقش با موفقیت به {$n} کاربر اعمال شد."],
			'no_user'  => ['warning', 'هیچ کاربری انتخاب نشده بود.'],
			'bad_role' => ['warning', 'نقش نامعتبر است.'],
		];
		if ( isset($map[$msg]) ) {
			printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr($map[$msg][0]), esc_html($map[$msg][1]));
		}
	}

	/**
	 * هشدارِ SEC-001: حساب‌های نمونه‌ای که پیش از افزودنِ نشان مالکیت ساخته
	 * شده‌اند، نشان ندارند و purge عمداً آن‌ها را حذف نمی‌کند.
	 */
	private static function legacy_seed_notice(): void {
		require_once STP_PATH . 'admin/class-stp-seeder.php';
		if ( ! class_exists( 'STP_Seeder' ) ) return;
		$legacy = STP_Seeder::unowned_demo_accounts();
		if ( empty( $legacy ) ) return;

		$logins = implode( '، ', array_column( $legacy, 'login' ) );
		?>
		<div class="notice notice-warning" dir="rtl">
			<p>
				<strong>⚠️ حساب‌های نمونهٔ قدیمی بدونِ نشان مالکیت</strong><br>
				<?php echo esc_html( count( $legacy ) ); ?> حساب نمونه (<?php echo esc_html( $logins ); ?>)
				پیش از نسخهٔ دارای نشان مالکیت ساخته شده‌اند و نشان <code>stp_seed_owner</code> ندارند.
				برای فعال‌شدنِ پاک‌سازیِ ایمن، یک بار seeder را دوباره اجرا کنید.
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=stp-wizard' ) ); ?>">
					رفتن به ویزارد و اجرای مجدد seeder
				</a>
			</p>
		</div>
		<?php
	}
}
