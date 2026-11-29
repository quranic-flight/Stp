<?php
/**
 * class-stp-economy-admin.php — اقتصاد و وقف (پنل مدیر) — فاز E
 *
 * دفترِ شفافِ وقف + مدیریتِ درخواست‌های برداشت + نمای کلانِ اعتبار.
 *
 * @package ShajarehTayyebah
 * @since   2.7.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Economy_Admin {

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 23 );
		add_action( 'admin_post_stp_withdraw_process', [ __CLASS__, 'handle_withdraw' ] );
		add_action( 'admin_post_stp_payment_confirm', [ __CLASS__, 'handle_payment' ] );
		add_action( 'admin_post_stp_economy_settings', [ __CLASS__, 'handle_settings' ] );
		add_action( 'admin_post_stp_waqf_allocate', [ __CLASS__, 'handle_waqf_allocate' ] );
	}

	public static function handle_payment(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_payment_confirm' );
		$id = intval( $_POST['payment_id'] ?? 0 );
		if ( sanitize_key($_POST['decision'] ?? '') === 'confirm' ) {
			STP_Economy::confirm_payment( $id );
		} else {
			global $wpdb;
			$wpdb->update( $wpdb->prefix.'stp_payments', ['status'=>'failed'], ['id'=>$id,'status'=>'pending'] );
		}
		wp_redirect( admin_url('admin.php?page=stp-economy&done=1') );
		exit;
	}

	public static function handle_settings(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_economy_settings' );
		$s = STP_Economy::settings();
		$s['default_currency'] = sanitize_text_field( $_POST['default_currency'] ?? 'IRT' );
		$s['min_charge']       = max( 0, intval( $_POST['min_charge'] ?? 0 ) );
		$s['price_cap']        = max( 0, intval( $_POST['price_cap'] ?? 0 ) );
		$s['tree_discount']    = max( 0, min( 90, intval( $_POST['tree_discount'] ?? 0 ) ) );
		// نرخِ ارزها
		$rate_irt = floatval( $_POST['rate_IRT'] ?? 1000 );
		$rate_usd = floatval( $_POST['rate_USD'] ?? 0.1 );
		$s['currencies'] = [ 'IRT' => $rate_irt, 'USD' => $rate_usd ];
		// تقسیمِ درآمد (جمع باید ۱۰۰)
		$split = [
			'creator'   => intval($_POST['split_creator'] ?? 0),
			'coach'     => intval($_POST['split_coach'] ?? 0),
			'validator' => intval($_POST['split_validator'] ?? 0),
			'platform'  => intval($_POST['split_platform'] ?? 0),
		];
		if ( array_sum($split) === 100 ) $s['split'] = $split;
		STP_Economy::save_settings( $s );
		wp_redirect( admin_url('admin.php?page=stp-economy&saved='.(array_sum($split)===100?'1':'split')) );
		exit;
	}

	public static function menu(): void {
		add_submenu_page(
			'stp-dashboard', 'اقتصاد و وقف', '💎 اقتصاد و وقف',
			'manage_stp_users', 'stp-economy', [ __CLASS__, 'page' ]
		);
	}

	public static function handle_waqf_allocate(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_waqf_allocate' );
		global $wpdb; $id=absint($_POST['waqf_id']??0); $type=sanitize_key($_POST['target_type']??''); $target=absint($_POST['target_id']??0);
		if ( ! in_array($type,['user','course'],true) || !$target ) wp_die('مقصد وقف نامعتبر است.');
		$wpdb->query('START TRANSACTION');
		$waqf=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_waqf WHERE id=%d AND status='active' AND target_type='general' AND target_id=0 FOR UPDATE",$id));
		if(!$waqf) { $wpdb->query('ROLLBACK'); wp_die('این وقف قبلاً تخصیص یافته یا یافت نشد.'); }
		if($type==='user' && !get_userdata($target)){ $wpdb->query('ROLLBACK'); wp_die('دانش‌آموز انتخاب‌شده یافت نشد.'); }
		if($type==='course' && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}stp_courses WHERE id=%d",$target))){ $wpdb->query('ROLLBACK'); wp_die('دوره انتخاب‌شده یافت نشد.'); }
		$updated=$wpdb->update($wpdb->prefix.'stp_waqf',['target_type'=>$type,'target_id'=>$target,'status'=>'allocated'],['id'=>$id,'status'=>'active','target_type'=>'general','target_id'=>0]);
		if(!$updated){$wpdb->query('ROLLBACK');wp_die('تخصیص انجام نشد؛ احتمالاً هم‌زمان تغییر کرده است.');}
		if($type==='user'){
			$ok=$wpdb->insert($wpdb->prefix.'stp_credit_ledger',['user_id'=>$target,'amount'=>(int)$waqf->amount,'type'=>'gift','withdrawable'=>0,'ref_id'=>$id,'note'=>'تحویل وقفِ تخصیص‌یافته','created_at'=>current_time('mysql')]);
			if(!$ok){$wpdb->query('ROLLBACK');wp_die('ثبت تحویل وقف در دفترکل ناموفق بود.');}
		}
		$wpdb->query('COMMIT');
		if(class_exists('STP_Notify') && $type==='user') STP_Notify::push($target,'🌿 اعتبار وقفی دریافت شد',number_format_i18n((int)$waqf->amount).' اعتبار از یک وقف به کیف‌پولت اضافه شد.','success');
		wp_safe_redirect(admin_url('admin.php?page=stp-economy&done=1')); exit;
	}
	public static function handle_withdraw(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_withdraw_process' );
		STP_Economy::process_withdrawal( intval($_POST['id'] ?? 0), sanitize_key($_POST['decision'] ?? '') );
		wp_redirect( admin_url('admin.php?page=stp-economy&done=1') );
		exit;
	}

	public static function page(): void {
		global $wpdb;
		$total_credit = (int) $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_credit_ledger WHERE amount>0");
		$total_waqf   = (int) $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_waqf");
		$pending_wd   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}stp_withdrawals WHERE status='pending'");
		?>
		<div class="wrap stp-admin" dir="rtl">
			<div class="stp-hero">
				<h1>💎 اقتصاد و وقف</h1>
				<p class="stp-sub">گردشِ اعتبار، دفترِ شفافِ وقف، و درخواست‌های برداشت.</p>
			</div>

			<?php if ( isset($_GET['done']) ): ?><div class="notice notice-success is-dismissible"><p>انجام شد.</p></div><?php endif; ?>

			<div class="stp-stats">
				<div class="stp-stat"><span class="ic">💎</span><div class="n"><?php echo number_format_i18n($total_credit); ?></div><div class="l">کلِ اعتبارِ کسب‌شده</div></div>
				<div class="stp-stat"><span class="ic">🌿</span><div class="n"><?php echo number_format_i18n($total_waqf); ?></div><div class="l">کلِ وقف</div></div>
				<div class="stp-stat <?php echo $pending_wd>0?'alert':''; ?>"><span class="ic">💵</span><div class="n"><?php echo number_format_i18n($pending_wd); ?></div><div class="l">برداشتِ منتظر</div></div>
			</div>

			<!-- درخواست‌های برداشت -->
			<div class="stp-section-title">💵 درخواست‌های برداشت</div>
			<?php
			$wds = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}stp_withdrawals ORDER BY (status='pending') DESC, id DESC LIMIT 30") ?: [];
			if ( $wds ): ?>
			<table class="wp-list-table widefat fixed striped">
				<thead><tr><th>کاربر</th><th>مبلغ</th><th>توضیح</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr></thead>
				<tbody>
				<?php foreach ( $wds as $w ): $u=get_userdata($w->user_id); ?>
					<tr>
						<td><?php echo esc_html($u?$u->display_name:'—'); ?></td>
						<td><strong><?php echo number_format_i18n((int)$w->amount); ?></strong></td>
						<td style="font-size:12px"><?php echo esc_html($w->note); ?></td>
						<td><span class="stp-pill <?php echo $w->status==='pending'?'stp-pill--gold':($w->status==='paid'?'stp-pill--on':'stp-pill--off'); ?>"><?php echo esc_html(STP_Economy::status_label($w->status)); ?></span></td>
						<td style="font-size:12px"><?php echo esc_html($w->created_at); ?></td>
						<td>
							<?php if ( $w->status==='pending' ): ?>
							<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:inline">
								<?php wp_nonce_field('stp_withdraw_process'); ?>
								<input type="hidden" name="action" value="stp_withdraw_process">
								<input type="hidden" name="id" value="<?php echo $w->id; ?>">
								<button name="decision" value="paid" class="button button-small button-primary">پرداخت شد</button>
								<button name="decision" value="reject" class="button button-small">رد</button>
							</form>
							<?php else: echo '—'; endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php else: ?>
				<div class="stp-card" style="color:var(--stp-muted)">درخواستِ برداشتی ثبت نشده.</div>
			<?php endif; ?>

			<?php if ( isset($_GET['saved']) ): ?><div class="notice notice-<?php echo $_GET['saved']==='split'?'error':'success'; ?> is-dismissible"><p><?php echo $_GET['saved']==='split'?'جمعِ درصدهای تقسیم باید ۱۰۰ باشد — تقسیم ذخیره نشد.':'تنظیمات ذخیره شد.'; ?></p></div><?php endif; ?>

			<!-- درخواست‌های شارژ (پرداخت) -->
			<div class="stp-section-title">➕ درخواست‌های شارژِ کیف‌پول</div>
			<?php
			$pays = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}stp_payments ORDER BY (status='pending') DESC, id DESC LIMIT 30") ?: [];
			if ( $pays ): ?>
			<table class="wp-list-table widefat fixed striped">
				<thead><tr><th>کاربر</th><th>مبلغ</th><th>ارز</th><th>اعتبار معادل</th><th>کد</th><th>وضعیت</th><th>عملیات</th></tr></thead>
				<tbody>
				<?php foreach ( $pays as $p ): $u=get_userdata($p->user_id); ?>
					<tr>
						<td><?php echo esc_html($u?$u->display_name:'—'); ?></td>
						<td><strong><?php echo number_format_i18n((int)$p->amount_money); ?></strong></td>
						<td><?php echo esc_html($p->currency); ?></td>
						<td><?php echo number_format_i18n((int)$p->credit_equiv); ?></td>
						<td style="font-size:11px"><?php echo esc_html($p->ref_code); ?></td>
						<td><span class="stp-pill <?php echo $p->status==='pending'?'stp-pill--gold':($p->status==='confirmed'?'stp-pill--on':'stp-pill--off'); ?>"><?php echo esc_html(STP_Economy::status_label($p->status)); ?></span></td>
						<td>
							<?php if ( $p->status==='pending' ): ?>
							<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:inline">
								<?php wp_nonce_field('stp_payment_confirm'); ?>
								<input type="hidden" name="action" value="stp_payment_confirm">
								<input type="hidden" name="payment_id" value="<?php echo $p->id; ?>">
								<button name="decision" value="confirm" class="button button-small button-primary">تأیید و افزودن</button>
								<button name="decision" value="fail" class="button button-small">رد</button>
							</form>
							<?php else: echo '—'; endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php else: ?>
				<div class="stp-card" style="color:var(--stp-muted)">درخواستِ شارژی ثبت نشده.</div>
			<?php endif; ?>

			<!-- تنظیماتِ اقتصاد -->
			<div class="stp-section-title">⚙️ تنظیماتِ اقتصاد</div>
			<?php $s = STP_Economy::settings(); ?>
			<div class="stp-card">
				<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
					<?php wp_nonce_field('stp_economy_settings'); ?>
					<input type="hidden" name="action" value="stp_economy_settings">
					<table class="form-table">
						<tr><th>نرخِ تومان (هر چند تومان = ۱ اعتبار)</th><td><input type="number" step="any" name="rate_IRT" value="<?php echo esc_attr($s['currencies']['IRT'] ?? 1000); ?>"></td></tr>
						<tr><th>نرخِ دلار (هر چند دلار = ۱ اعتبار)</th><td><input type="number" step="any" name="rate_USD" value="<?php echo esc_attr($s['currencies']['USD'] ?? 0.1); ?>"> <span style="color:#888;font-size:12px">مثلاً ۰٫۱ یعنی هر ۱ دلار = ۱۰ اعتبار</span></td></tr>
						<tr><th>ارزِ پیش‌فرض</th><td><input type="text" name="default_currency" value="<?php echo esc_attr($s['default_currency']); ?>"></td></tr>
						<tr><th>حداقلِ شارژ</th><td><input type="number" name="min_charge" value="<?php echo esc_attr($s['min_charge']); ?>"></td></tr>
						<tr><th>سقفِ قیمتِ هر درس‌نامه</th><td><input type="number" name="price_cap" value="<?php echo esc_attr($s['price_cap']); ?>"></td></tr>
						<tr><th>تخفیفِ خریدِ کلِ درخت (٪)</th><td><input type="number" name="tree_discount" value="<?php echo esc_attr($s['tree_discount'] ?? 0); ?>"></td></tr>
					</table>
					<h4 style="margin:14px 0 6px">تقسیمِ درآمدِ پیش‌فرض (جمع باید ۱۰۰ شود)</h4>
					<div style="display:flex;gap:10px;flex-wrap:wrap">
						<label>تولیدکننده <input type="number" name="split_creator" value="<?php echo esc_attr($s['split']['creator'] ?? 55); ?>" style="width:70px"></label>
						<label>مربی <input type="number" name="split_coach" value="<?php echo esc_attr($s['split']['coach'] ?? 25); ?>" style="width:70px"></label>
						<label>ناظر <input type="number" name="split_validator" value="<?php echo esc_attr($s['split']['validator'] ?? 10); ?>" style="width:70px"></label>
						<label>پلتفرم <input type="number" name="split_platform" value="<?php echo esc_attr($s['split']['platform'] ?? 10); ?>" style="width:70px"></label>
					</div>
					<p style="font-size:12px;color:#888;margin:6px 0">وقف جزوِ این تقسیم نیست؛ حسابِ داوطلبانه‌ی جداست.</p>
					<button class="button button-primary" style="margin-top:10px">ذخیره‌ی تنظیمات</button>
				</form>
			</div>

			<!-- کلیدهای پیامکِ نقش‌های خدمت‌دهنده (اختیارِ مدیر) -->
			<div class="stp-section-title">📱 پیامکِ رویدادهای خدمت‌دهندگان</div>
			<?php
			$g = get_option('stp_sms_events', []); if(!is_array($g)) $g=[];
			$svc = [
				'share_received'=>'دریافتِ سهمِ فروش','content_approved'=>'تأییدِ محتوا',
				'content_rejected'=>'ردِ محتوا','withdrawal_done'=>'پرداختِ برداشت','role_approved'=>'تأییدِ نقش',
			];
			$sms_ready = ( function_exists('wp_sms_send') || has_action('wp_sms_send') );
			?>
			<div class="stp-card">
				<p style="margin:0 0 8px;color:<?php echo $sms_ready?'#2e7d32':'#b23c17'; ?>">
					<?php echo $sms_ready ? '✅ افزونه‌ی WP SMS فعال است.' : '⚠️ افزونه‌ی WP SMS نصب/فعال نیست؛ پیامک ارسال نمی‌شود (اعلانِ درون‌برنامه‌ای کار می‌کند).'; ?>
				</p>
				<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
					<?php wp_nonce_field('stp_sms_prefs'); ?>
					<input type="hidden" name="action" value="stp_save_sms_prefs">
					<input type="hidden" name="scope" value="admin">
					<?php foreach ( $svc as $ek=>$el ): ?>
						<label style="display:inline-flex;align-items:center;gap:5px;margin:4px 14px 4px 0">
							<input type="checkbox" name="ev[<?php echo $ek; ?>]" value="1" <?php checked(!empty($g[$ek])); ?>><?php echo esc_html($el); ?>
						</label>
					<?php endforeach; ?>
					<button class="button button-primary" style="display:block;margin-top:10px">ذخیره‌ی پیامکِ خدمت‌دهندگان</button>
				</form>
			</div>

			<!-- گزارشِ تخصیصِ وقف -->
			<div class="stp-section-title">🌿 گزارشِ تخصیصِ وقف</div>
			<div class="stp-card" style="border-right:4px solid #2e7d32">
				<strong>این اعتبار دقیقاً کجا رفته است؟</strong>
				<p style="margin:6px 0 0;font-size:12.5px;color:var(--stp-muted)">«تحویل‌شده» فقط از روی تراکنش ثبت‌شده در دفترکل محاسبه می‌شود. وقف عمومی یا دوره‌ای که هنوز تخصیص نهایی ندارد، با برچسب «هنوز تخصیص نیافته» نمایش داده می‌شود؛ هیچ مقصدی حدس زده نمی‌شود.</p>
			</div>
			<?php
			$waqfs = $wpdb->get_results("SELECT w.*, u.display_name AS donor_name FROM {$wpdb->prefix}stp_waqf w LEFT JOIN {$wpdb->users} u ON u.ID=w.donor_id ORDER BY w.id DESC LIMIT 100") ?: [];
			$students = $wpdb->get_results("SELECT u.ID, u.display_name FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} um ON um.user_id=u.ID AND um.meta_key='{$wpdb->prefix}capabilities' WHERE um.meta_value LIKE '%stp_student%' ORDER BY u.display_name LIMIT 200") ?: [];
			$courses = $wpdb->get_results("SELECT id,title FROM {$wpdb->prefix}stp_courses WHERE status='active' ORDER BY title LIMIT 200") ?: [];
			if ( $waqfs ): ?>
			<table class="wp-list-table widefat fixed striped">
				<thead><tr><th>واقف</th><th>مبلغ وقف</th><th>مقصد واقعی</th><th>دانش‌آموز گیرنده</th><th>تحویل‌شده</th><th>مانده</th><th>عملیات</th><th>وضعیت / تاریخ</th></tr></thead>
				<tbody>
				<?php foreach ( $waqfs as $w ):
					$target = 'صندوق عمومی — هنوز تخصیص نیافته'; $student = '—';
					if ( $w->target_type === 'user' && (int)$w->target_id ) { $tu=get_userdata((int)$w->target_id); $target='تحویل مستقیم به کاربر'; $student=$tu ? $tu->display_name.' (#'.(int)$w->target_id.')' : 'کاربر حذف‌شده/نامشخص'; }
					elseif ( $w->target_type === 'course' && (int)$w->target_id ) { $course=$wpdb->get_row($wpdb->prepare("SELECT title FROM {$wpdb->prefix}stp_courses WHERE id=%d",(int)$w->target_id)); $target=$course ? 'دوره: '.$course->title : 'دوره حذف‌شده/نامشخص'; }
					elseif ( $w->target_type === 'lesson' && (int)$w->target_id ) { $lesson=$wpdb->get_row($wpdb->prepare("SELECT l.title, c.title AS course_title FROM {$wpdb->prefix}stp_lessons l LEFT JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id WHERE l.id=%d",(int)$w->target_id)); $target=$lesson ? 'درس: '.$lesson->title.' — دوره: '.$lesson->course_title : 'درس حذف‌شده/نامشخص'; }
					$delivered = (int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_credit_ledger WHERE type='gift' AND ref_id=%d AND amount>0",(int)$w->id));
					$remaining=max(0,(int)$w->amount-$delivered); $state=$delivered>0?'تحویل ثبت شده':($w->target_type==='course'?'رزرو شده برای دوره':'هنوز تخصیص نیافته');
				?>
					<tr>
						<td><?php echo esc_html($w->donor_name ?: 'واقف حذف‌شده/نامشخص'); ?></td>
						<td><strong style="color:var(--stp-green-d)"><?php echo number_format_i18n((int)$w->amount); ?></strong><br><small><?php echo esc_html($w->purpose); ?></small></td>
						<td><?php echo esc_html($target); ?></td><td><?php echo esc_html($student); ?></td>
						<td style="color:#287d3c;font-weight:700"><?php echo number_format_i18n($delivered); ?></td><td><?php echo number_format_i18n($remaining); ?></td>
						<td><?php if($w->target_type==='general' && $w->target_id==0): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="min-width:180px"><?php wp_nonce_field('stp_waqf_allocate'); ?><input type="hidden" name="action" value="stp_waqf_allocate"><input type="hidden" name="waqf_id" value="<?php echo (int)$w->id; ?>"><select name="target_type" required style="max-width:180px"><option value="user">دانش‌آموز</option><option value="course">دوره</option></select><select name="target_id" required style="max-width:180px"><option value="">انتخاب مقصد</option><?php foreach($students as $st): ?><option data-kind="user" value="<?php echo (int)$st->ID; ?>"><?php echo esc_html($st->display_name); ?></option><?php endforeach; ?><?php foreach($courses as $co): ?><option data-kind="course" value="<?php echo (int)$co->id; ?>"><?php echo esc_html($co->title); ?></option><?php endforeach; ?></select><button class="button button-small button-primary" style="margin-top:4px">تخصیص</button></form><?php else: ?>—<?php endif; ?></td>
						<td><span class="stp-pill <?php echo $delivered?'stp-pill--on':'stp-pill--gold'; ?>"><?php echo esc_html($state); ?></span><br><small><?php echo esc_html($w->created_at); ?></small></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<script>(function(){document.querySelectorAll('select[name="target_type"]').forEach(function(t){var id=t.parentNode.querySelector('select[name="target_id"]');if(!id)return;function f(){var k=t.value;Array.from(id.options).forEach(function(o){o.hidden=o.value && o.dataset.kind!==k;});id.value='';}t.addEventListener('change',f);f();});})();</script>
			<p style="font-size:12.5px;color:var(--stp-muted);margin-top:8px">💡 وقف‌های ثبت‌شده پیش از نسخهٔ ردیابی ممکن است شناسهٔ اتصال به تحویل نداشته باشند؛ آن‌ها عمداً «تحویل ثبت نشده» نمایش داده می‌شوند تا گزارش خلاف واقع تولید نشود.</p>
			<?php else: ?>
				<div class="stp-empty"><div class="big">🌿</div><h3>هنوز وقفی ثبت نشده</h3><p>نخستین وقف که ثبت شود، اینجا مقصد، گیرنده و ماندهٔ آن قابلِ‌ردیابی نمایش داده می‌شود.</p></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
