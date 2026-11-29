<?php
/**
 * class-stp-wallet.php — کیفِ اعتبار (شورت‌کدِ کلاینت) — فاز E
 *
 * [stp_wallet] : موجودی، انتقال، وقفِ هدفمند، درخواستِ برداشت، و تاریخچه.
 *
 * @package ShajarehTayyebah
 * @since   2.7.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Wallet {

	public static function init(): void {
		add_shortcode( 'stp_wallet', [ __CLASS__, 'render' ] );
		add_action( 'admin_post_stp_wallet_action', [ __CLASS__, 'handle' ] );
	}

	public static function handle(): void {
		if ( ! is_user_logged_in() ) wp_die( 'وارد نشده‌اید' );
		check_admin_referer( 'stp_wallet' );
		$uid = get_current_user_id();
		$op  = sanitize_key( $_POST['op'] ?? '' );
		$amount = intval( $_POST['amount'] ?? 0 );
		$note   = sanitize_text_field( $_POST['note'] ?? '' );
		$res = ['ok'=>false,'msg'=>'عملیات نامعتبر است.'];

		if ( $op === 'charge' ) {
			$money = floatval( $_POST['amount'] ?? 0 );
			$cur   = sanitize_text_field( $_POST['currency'] ?? '' );
			$s     = STP_Economy::settings();
			$min   = (float) ($s['min_charge'] ?? 0);
			if ( $money < $min ) {
				$res = ['ok'=>false,'msg'=>'حداقلِ مبلغِ شارژ '.number_format_i18n($min).' است.'];
			} else {
				$pid = STP_Economy::record_payment( $uid, $money, $cur );
				$res = $pid
					? ['ok'=>true,'msg'=>'درخواستِ شارژ ثبت شد. پس از تأییدِ مدیر، اعتبار اضافه می‌شود.']
					: ['ok'=>false,'msg'=>'ثبتِ پرداخت ناموفق بود.'];
			}
		} elseif ( $op === 'transfer' ) {
			$to = 0;
			$login = sanitize_text_field( $_POST['to_user'] ?? '' );
			if ( $login !== '' ) {
				$u = get_user_by('login',$login) ?: get_user_by('email',$login);
				$to = $u ? (int)$u->ID : 0;
			}
			$res = $to ? STP_Economy::transfer( $uid, $to, $amount, $note )
			           : ['ok'=>false,'msg'=>'کاربرِ گیرنده یافت نشد.'];
		} elseif ( $op === 'endow' ) {
			$purpose = sanitize_text_field( $_POST['purpose'] ?? '' );
			$res = STP_Economy::endow( $uid, $amount, $purpose, 'general', 0, $note );
		} elseif ( $op === 'withdraw' ) {
			$res = STP_Economy::request_withdrawal( $uid, $amount, $note );
		}

		set_transient( 'stp_wallet_msg_'.$uid, $res, 30 );
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	public static function render(): string {
		wp_enqueue_style('stp-base');
		if ( ! is_user_logged_in() ) return '<p class="stp-cr-notice">ابتدا وارد شوید.</p>';
		$uid = get_current_user_id();
		global $wpdb;

		$balance = STP_Economy::balance( $uid );
		$history = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_credit_ledger WHERE user_id=%d ORDER BY id DESC LIMIT 12", $uid
		) ) ?: [];
			$payments = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}stp_payments WHERE user_id=%d ORDER BY id DESC LIMIT 12", $uid
			) ) ?: [];
			$withdrawals = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}stp_withdrawals WHERE user_id=%d ORDER BY id DESC LIMIT 12", $uid
			) ) ?: [];
		$roles = (array) wp_get_current_user()->roles;
		$provider_role = in_array( 'stp_creator', $roles, true ) ? 'creator' : ( in_array( 'stp_coach', $roles, true ) ? 'coach' : ( in_array( 'stp_validator', $roles, true ) ? 'validator' : '' ) );
			$earnings = [ 'posted' => 0, 'pending' => 0, 'settled' => 0, 'sales' => 0, 'spent' => 0 ];
			$earning_rows = [];
			if ( $provider_role ) {
			$earnings['posted'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_revenue_allocations WHERE beneficiary_type=%s AND beneficiary_id=%d AND status IN ('pending','posted','settled')", $provider_role, $uid ) );
			$earnings['pending'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_revenue_allocations WHERE beneficiary_type=%s AND beneficiary_id=%d AND status='pending'", $provider_role, $uid ) );
				$earnings['settled'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_revenue_allocations WHERE beneficiary_type=%s AND beneficiary_id=%d AND status='settled'", $provider_role, $uid ) );
				$earnings['sales'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT sale_id) FROM {$wpdb->prefix}stp_revenue_allocations WHERE beneficiary_type=%s AND beneficiary_id=%d", $provider_role, $uid ) );
				$earnings['spent'] = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COALESCE(SUM(s.gross_amount),0) FROM {$wpdb->prefix}stp_revenue_allocations ra JOIN {$wpdb->prefix}stp_marketplace_sales s ON s.id=ra.sale_id WHERE ra.beneficiary_type=%s AND ra.beneficiary_id=%d", $provider_role, $uid
				) );
				$earning_rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT ra.amount AS share_amount, ra.status AS share_status, ra.created_at AS share_created,
						ra.settled_at, s.gross_amount, s.currency, s.buyer_id, s.course_id,
						buyer.display_name AS buyer_name, c.title AS course_title
					 FROM {$wpdb->prefix}stp_revenue_allocations ra
					 JOIN {$wpdb->prefix}stp_marketplace_sales s ON s.id=ra.sale_id
					 LEFT JOIN {$wpdb->users} buyer ON buyer.ID=s.buyer_id
					 LEFT JOIN {$wpdb->prefix}stp_courses c ON c.id=s.course_id
					 WHERE ra.beneficiary_type=%s AND ra.beneficiary_id=%d
					 ORDER BY ra.id DESC LIMIT 30", $provider_role, $uid
				) ) ?: [];
			}

		$msg = get_transient( 'stp_wallet_msg_'.$uid );
		if ( $msg ) delete_transient( 'stp_wallet_msg_'.$uid );

		$type_label = [
			'charge'=>'افزایشِ اعتبارِ تأییدشده','earn'=>'کسبِ اعتبار','transfer_in'=>'دریافتِ انتقال','transfer_out'=>'انتقال به دیگری',
			'waqf'=>'وقف','withdraw'=>'برداشت','gift'=>'هدیه',
		];
			$payment_status = [ 'pending'=>'در انتظار تأیید مدیر', 'confirmed'=>'تأیید و افزوده شد', 'failed'=>'ردشده' ];
			$withdrawal_status = [ 'pending'=>'در انتظار بررسی', 'paid'=>'پرداخت‌شده', 'rejected'=>'ردشده' ];
		$post = admin_url('admin-post.php');
		ob_start(); ?>
		<div class="stp-home" dir="rtl">
			<div class="stp-home-hero">
				<h2>💎 کیفِ اعتبارِ من</h2>
				<p>اعتبارت را می‌بینی، می‌بخشی، وقف می‌کنی، یا برداشت می‌کنی.</p>
			</div>

			<?php if ( is_array($msg) ): ?>
				<div class="stp-c-card" style="border-right:4px solid <?php echo $msg['ok']?'var(--stp-green)':'#e0a800'; ?>">
					<?php echo esc_html($msg['msg']); ?>
				</div>
			<?php endif; ?>

			<div class="stp-c-card" style="text-align:center">
				<div style="font-size:13px;color:var(--stp-muted)">موجودیِ فعلی</div>
				<div style="font-size:38px;font-weight:800;color:var(--stp-green-dd)"><?php echo number_format_i18n($balance); ?></div>
				<div style="font-size:12px;color:var(--stp-muted)">اعتبار</div>
				<?php $wb = STP_Economy::withdrawable_balance($uid); ?>
					<div style="margin-top:8px;font-size:12px;color:var(--stp-green-d)">از این مقدار، <strong><?php echo number_format_i18n($wb); ?></strong> قابلِ برداشت است</div>
				</div>

				<?php if ( $provider_role ) : ?>
				<div class="stp-c-card" style="border-right:4px solid #6f42c1">
					<h4 style="margin:0 0 10px;color:#51358b">📊 درآمدِ <?php echo $provider_role === 'creator' ? 'تولیدکننده' : ( $provider_role === 'coach' ? 'مربی' : 'ناظر' ); ?></h4>
					<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;text-align:center">
						<div><strong style="font-size:22px"><?php echo number_format_i18n($earnings['posted']); ?></strong><br><small>کل سهم ثبت‌شده</small></div>
						<div><strong style="font-size:22px;color:#b26a00"><?php echo number_format_i18n($earnings['pending']); ?></strong><br><small>در انتظار تسویه</small></div>
						<div><strong style="font-size:22px;color:#287d3c"><?php echo number_format_i18n($earnings['settled']); ?></strong><br><small>تسویه‌شده</small></div>
						<div><strong style="font-size:22px;color:#0b7285"><?php echo number_format_i18n($earnings['spent']); ?></strong><br><small>اعتبارِ مصرف‌شده توسط یادگیرندگان</small></div>
					</div>
						<p style="font-size:12px;color:var(--stp-muted);margin:10px 0 0">فروش‌ها/تخصیص‌های مؤثر: <?php echo number_format_i18n($earnings['sales']); ?> — برای ناظر، درآمد فقط وقتی نمایش داده می‌شود که سهم او در سیاست درآمد دوره و تخصیص نهایی ثبت شده باشد.</p>
					</div>
					<?php if ( $earning_rows ) : ?>
					<div class="stp-c-card" style="border-right:4px solid #6f42c1;padding:12px 14px">
						<h4 style="margin:0 0 8px;color:#51358b">🧾 درآمد به تفکیک خریدار و دوره</h4>
						<p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px">هر ردیف نشان می‌دهد این سهم از کدام خرید ایجاد شده است؛ مبلغ خرید کل با سهم اختصاص‌یافته به شما جدا نمایش داده می‌شود.</p>
						<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:12px;min-width:560px"><thead><tr style="border-bottom:2px solid var(--stp-line)"><th style="text-align:right;padding:7px">خریدار</th><th style="text-align:right;padding:7px">دوره</th><th style="text-align:right;padding:7px">مبلغ خرید</th><th style="text-align:right;padding:7px">سهم شما</th><th style="text-align:right;padding:7px">وضعیت / زمان</th></tr></thead><tbody>
						<?php foreach ( $earning_rows as $er ) :
							$status_label = [ 'pending'=>'در انتظار تسویه', 'posted'=>'ثبت‌شده', 'settled'=>'تسویه‌شده' ][ $er->share_status ] ?? $er->share_status;
							$status_color = $er->share_status === 'settled' ? 'var(--stp-green-d)' : '#a66a00';
						?>
						<tr style="border-bottom:1px solid var(--stp-line)"><td style="padding:8px 7px"><strong><?php echo esc_html( $er->buyer_name ?: 'خریدار ثبت‌نشده' ); ?></strong></td><td style="padding:8px 7px"><?php echo esc_html( $er->course_title ?: 'دوره حذف‌شده/نامشخص' ); ?></td><td style="padding:8px 7px"><?php echo number_format_i18n((int)$er->gross_amount); ?> <?php echo esc_html($er->currency); ?></td><td style="padding:8px 7px;color:var(--stp-green-d);font-weight:700">+<?php echo number_format_i18n((int)$er->share_amount); ?> اعتبار</td><td style="padding:8px 7px;color:<?php echo esc_attr($status_color); ?>"><strong><?php echo esc_html($status_label); ?></strong><br><small><?php echo esc_html( mysql2date('Y/m/d H:i', $er->settled_at ?: $er->share_created) ); ?></small></td></tr>
						<?php endforeach; ?></tbody></table></div>
					</div>
					<?php endif; ?>
					<?php endif; ?>

				<!-- شارژِ کیف‌پول (افزایشِ اعتبار با پول) -->
			<div class="stp-c-card">
				<h4 style="margin:0 0 10px;color:var(--stp-green-dd)">➕ افزایشِ اعتبار</h4>
				<?php $s = STP_Economy::settings(); $cur = $s['default_currency']; $rate = $s['currencies'][$cur] ?? 1000; ?>
				<p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px">هر <?php echo number_format_i18n($rate); ?> <?php echo esc_html($cur==='IRT'?'تومان':$cur); ?> = ۱ اعتبار. پس از پرداخت و تأییدِ مدیر، اعتبار اضافه می‌شود.</p>
				<form method="post" action="<?php echo $post; ?>">
					<?php wp_nonce_field('stp_wallet'); ?>
					<input type="hidden" name="action" value="stp_wallet_action">
					<input type="hidden" name="op" value="charge">
					<input type="hidden" name="currency" value="<?php echo esc_attr($cur); ?>">
					<input type="number" name="amount" min="1" placeholder="مبلغ (<?php echo esc_attr($cur==='IRT'?'تومان':$cur); ?>)" required style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<button class="stp-c-btn">ثبتِ درخواستِ شارژ</button>
				</form>
			</div>

			<?php if ( $payments ): ?>
			<h4>🧾 سوابق افزایشِ اعتبار</h4>
			<div class="stp-c-card" style="padding:6px 14px">
				<?php foreach ( $payments as $p ): $ps = $p->status; $pc = $ps === 'confirmed' ? 'var(--stp-green-d)' : ( $ps === 'pending' ? '#a66a00' : '#b23c17' ); ?>
				<div style="display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid var(--stp-line);font-size:13px;flex-wrap:wrap">
					<span style="flex:1;min-width:170px"><strong>➕ <?php echo number_format_i18n((int)$p->amount_money); ?> <?php echo esc_html($p->currency); ?></strong><br><span style="color:var(--stp-muted);font-size:11.5px">کد پیگیری: <?php echo esc_html($p->ref_code ?: '—'); ?> — <?php echo esc_html(mysql2date('Y/m/d H:i', $p->created_at)); ?></span></span>
					<span style="color:<?php echo esc_attr($pc); ?>;font-weight:700;text-align:left"><?php echo esc_html($payment_status[$ps] ?? $ps); ?><br><small><?php echo number_format_i18n((int)$p->credit_equiv); ?> اعتبار</small></span>
				</div>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

			<!-- انتقال -->
			<div class="stp-c-card">
				<h4 style="margin:0 0 10px;color:var(--stp-green-dd)">🤝 انتقالِ اعتبار</h4>
				<form method="post" action="<?php echo $post; ?>">
					<?php wp_nonce_field('stp_wallet'); ?>
					<input type="hidden" name="action" value="stp_wallet_action">
					<input type="hidden" name="op" value="transfer">
					<input type="text" name="to_user" placeholder="نام‌کاربری یا ایمیلِ گیرنده" required style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<input type="number" name="amount" min="1" placeholder="مقدار اعتبار" required style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<button class="stp-c-btn">انتقال</button>
				</form>
			</div>

			<!-- وقف -->
			<div class="stp-c-card">
				<h4 style="margin:0 0 10px;color:var(--stp-green-dd)">🌿 وقفِ هدفمند</h4>
				<p style="font-size:12.5px;color:var(--stp-muted);margin:0 0 10px">اعتبارت را برای هدفی که خودت می‌پسندی وقف کن؛ مثلاً هزینه‌ی آموزشِ یک کودکِ نیازمند.</p>
				<form method="post" action="<?php echo $post; ?>">
					<?php wp_nonce_field('stp_wallet'); ?>
					<input type="hidden" name="action" value="stp_wallet_action">
					<input type="hidden" name="op" value="endow">
					<input type="text" name="purpose" placeholder="هدفِ وقف (مثلاً: آموزشِ یک یتیم)" required style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<input type="number" name="amount" min="1" placeholder="مقدار اعتبار" required style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<button class="stp-c-btn stp-c-btn--gold">ثبتِ وقف</button>
				</form>
			</div>

				<!-- برداشت -->
				<div class="stp-c-card">
					<h4 style="margin:0 0 10px;color:var(--stp-green-dd)">💵 درخواستِ برداشت</h4>
					<p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px">فقط سهم‌های قابلِ برداشت را درخواست کن. پس از ثبت، مدیر درخواست را بررسی و نتیجه را همین‌جا نمایش می‌دهد.</p>
					<form method="post" action="<?php echo $post; ?>">
					<?php wp_nonce_field('stp_wallet'); ?>
					<input type="hidden" name="action" value="stp_wallet_action">
					<input type="hidden" name="op" value="withdraw">
					<input type="number" name="amount" min="1" placeholder="مقدار برداشت" required style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<input type="text" name="note" placeholder="توضیح/شماره‌ی کارت (اختیاری)" style="width:100%;margin-bottom:8px;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px">
					<button class="stp-c-btn">ثبتِ درخواست</button>
					</form>
				</div>

				<?php if ( $withdrawals ): ?>
				<div class="stp-c-card" style="border-right:4px solid #0b7285">
					<h4 style="margin:0 0 8px;color:#0b7285">📬 پیگیریِ درخواست‌های برداشت</h4>
					<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:12.5px;min-width:420px"><thead><tr style="border-bottom:2px solid var(--stp-line)"><th style="text-align:right;padding:7px">مبلغ</th><th style="text-align:right;padding:7px">وضعیت</th><th style="text-align:right;padding:7px">توضیح</th><th style="text-align:right;padding:7px">تاریخ</th></tr></thead><tbody>
					<?php foreach ( $withdrawals as $wd ):
						$wd_status = (string) $wd->status;
						$wd_color = $wd_status === 'paid' ? 'var(--stp-green-d)' : ( $wd_status === 'rejected' ? '#b23c17' : '#a66a00' );
					?>
					<tr style="border-bottom:1px solid var(--stp-line)"><td style="padding:8px 7px;font-weight:700"><?php echo number_format_i18n((int)$wd->amount); ?> اعتبار</td><td style="padding:8px 7px;color:<?php echo esc_attr($wd_color); ?>;font-weight:700"><?php echo esc_html( $withdrawal_status[$wd_status] ?? 'در حال بررسی' ); ?></td><td style="padding:8px 7px;color:var(--stp-muted)"><?php echo esc_html( $wd->note ?: '—' ); ?></td><td style="padding:8px 7px;color:var(--stp-muted)"><?php echo esc_html( mysql2date('Y/m/d H:i', $wd->created_at) ); ?></td></tr>
					<?php endforeach; ?></tbody></table></div>
				</div>
				<?php endif; ?>

				<!-- تاریخچه -->
			<?php if ( $history ): ?>
			<h4>📜 تاریخچه‌ی اخیر</h4>
			<div class="stp-c-card" style="padding:6px 14px">
				<?php foreach ( $history as $h ):
					$amt = (int)$h->amount; $pos = $amt >= 0; ?>
					<div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--stp-line);font-size:13px">
						<span style="flex:1"><?php echo esc_html( $type_label[$h->type] ?? $h->type ); ?>
							<?php if($h->note): ?><span style="color:var(--stp-muted);font-size:11.5px">— <?php echo esc_html($h->note); ?></span><?php endif; ?>
						</span>
						<strong style="color:<?php echo $pos?'var(--stp-green-d)':'#c0392b'; ?>"><?php echo ($pos?'+':'').number_format_i18n($amt); ?></strong>
					</div>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
add_action( 'init', [ 'STP_Wallet', 'init' ] );
