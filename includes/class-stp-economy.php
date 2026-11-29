<?php
/**
 * class-stp-economy.php — موتورِ اقتصادِ زحمت‌محور (فاز E)
 *
 * اعتبار (credit)، وقفِ هدفمند (waqf)، درخواستِ برداشت، هدیه‌ی والد
 * (محرمانه/آشکار)، و صدورِ گواهیِ ۸ درخت.
 *
 * منبعِ حقیقتِ موجودی = جمعِ دفترِ کل (stp_credit_ledger).
 * متاکاربر stp_credit صرفاً کشِ خواندنِ سریع است.
 *
 * @package ShajarehTayyebah
 * @since   2.7.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Economy {

	/** برچسبِ فارسیِ وضعیت‌ها (پرداخت/برداشت) */
	public static function status_label( string $status ): string {
		$map = [
			'pending'   => 'در انتظار',
			'confirmed' => 'تأییدشده',
			'paid'      => 'پرداخت‌شده',
			'failed'    => 'ناموفق',
			'rejected'  => 'ردشده',
			'active'    => 'فعال',
			'approved'  => 'تأییدشده',
		];
		return $map[ $status ] ?? $status;
	}

	/* ── اعتبار ─────────────────────────────────────────────────── */

	public static function balance( int $uid ): int {
		global $wpdb;
		$bal = $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_credit_ledger WHERE user_id=%d", $uid
		) );
		return (int) $bal;
	}

	/** موجودیِ قابلِ‌برداشت (فقط حرکت‌های withdrawable=1) */
	public static function withdrawable_balance( int $uid ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}stp_credit_ledger WHERE user_id=%d AND withdrawable=1", $uid
		) );
	}

	/** ثبتِ یک حرکتِ اعتبار در دفترِ کل + کشِ متاکاربر. $withdrawable: آیا این مبلغ نقدشدنی است؟ */
	public static function add( int $uid, int $amount, string $type = 'earn', int $ref = 0, string $note = '', bool $withdrawable = false, bool $sync_meta = true ): bool {
		global $wpdb;
		$inserted = $wpdb->insert( $wpdb->prefix.'stp_credit_ledger', [
			'user_id'      => $uid,
			'amount'       => $amount,
			'type'         => $type,
			'withdrawable' => $withdrawable ? 1 : 0,
			'ref_id'       => $ref,
			'note'         => mb_substr( $note, 0, 240 ),
			'created_at'   => current_time('mysql'),
		] );
		if ( ! $inserted ) return false;
		if ( $sync_meta ) update_user_meta( $uid, 'stp_credit', self::balance( $uid ) );
		return true;
	}

	/** انتقالِ اعتبار از یک کاربر به کاربرِ دیگر */
	public static function transfer( int $from, int $to, int $amount, string $note = '' ): array {
		if ( $amount <= 0 )                 return ['ok'=>false,'msg'=>'مبلغ نامعتبر است.'];
		if ( $from === $to )                return ['ok'=>false,'msg'=>'انتقال به خودتان ممکن نیست.'];
		if ( self::balance($from) < $amount ) return ['ok'=>false,'msg'=>'موجودیِ شما کافی نیست.'];
		if ( ! get_userdata($to) )          return ['ok'=>false,'msg'=>'گیرنده یافت نشد.'];

		self::add( $from, -$amount, 'transfer_out', $to, $note );
		self::add( $to,    $amount, 'transfer_in',  $from, $note );
		return ['ok'=>true,'msg'=>'انتقال با موفقیت انجام شد.'];
	}

	/* ── وقف ────────────────────────────────────────────────────── */

	public static function endow( int $donor, int $amount, string $purpose, string $target_type = 'general', int $target_id = 0, string $note = '' ): array {
		if ( $amount <= 0 )                  return ['ok'=>false,'msg'=>'مبلغ نامعتبر است.'];
		if ( $purpose === '' )               return ['ok'=>false,'msg'=>'هدفِ وقف را بنویسید.'];
		if ( self::balance($donor) < $amount ) return ['ok'=>false,'msg'=>'موجودیِ شما برای وقف کافی نیست.'];

		global $wpdb;
		// ابتدا رکورد وقف را بساز تا همهٔ حرکت‌های دفترکل به همین شناسه قابلِ ردیابی باشند.
		$inserted = $wpdb->insert( $wpdb->prefix.'stp_waqf', [
			'donor_id'    => $donor,
			'amount'      => $amount,
			'purpose'     => mb_substr( $purpose, 0, 240 ),
			'target_type' => $target_type,
			'target_id'   => $target_id,
			'status'      => 'active',
			'note'        => mb_substr( $note, 0, 240 ),
			'created_at'  => current_time('mysql'),
		] );
		if ( ! $inserted ) return ['ok'=>false,'msg'=>'ثبتِ دفترِ وقف ناموفق بود.'];
		$waqf_id = (int) $wpdb->insert_id;
		self::add( $donor, -$amount, 'waqf', $waqf_id, $purpose );
		// اگر وقف برای یک کاربرِ مشخص است، اعتبار به او می‌رسد و با شناسه وقف ثبت می‌شود.
		if ( $target_type === 'user' && $target_id && get_userdata($target_id) ) {
			self::add( $target_id, $amount, 'gift', $waqf_id, 'وقفِ هدفمند: '.$purpose );
			if ( class_exists('STP_Notify') ) {
				STP_Notify::push( $target_id, '🌿 وقفی به نامِ شما رسید',
					number_format_i18n($amount).' اعتبار به‌عنوانِ وقف به کیف‌پولت اضافه شد.', 'success' );
			}
		}
		if ( class_exists('STP_Notify') ) {
			STP_Notify::push( $donor, '🌿 وقفِ شما ثبت شد',
				number_format_i18n($amount).' اعتبار برای «'.$purpose.'» وقف شد. خداوند قبول کند.', 'success' );
		}
		return ['ok'=>true,'msg'=>'وقفِ شما ثبت شد. خداوند قبول کند. 🌿'];
	}

	/* ── برداشت ─────────────────────────────────────────────────── */

	public static function request_withdrawal( int $uid, int $amount, string $note = '' ): array {
		if ( $amount <= 0 )                 return ['ok'=>false,'msg'=>'مبلغ نامعتبر است.'];
		if ( self::withdrawable_balance($uid) < $amount ) return ['ok'=>false,'msg'=>'موجودیِ قابلِ‌برداشتِ شما کافی نیست. (هدیه/وقفِ دریافتی نقدشدنی نیست.)'];
		global $wpdb;
		// اعتبارِ نقدشدنی را تا تعیینِ تکلیف کسر می‌کنیم
		self::add( $uid, -$amount, 'withdraw', 0, 'درخواستِ برداشت', true );
		$wpdb->insert( $wpdb->prefix.'stp_withdrawals', [
			'user_id'    => $uid,
			'amount'     => $amount,
			'status'     => 'pending',
			'note'       => mb_substr( $note, 0, 240 ),
			'created_at' => current_time('mysql'),
		] );
		if ( class_exists('STP_Notify') ) {
			STP_Notify::push( $uid, '💸 درخواستِ برداشت ثبت شد',
				number_format_i18n($amount).' اعتبار کسر و درخواستِ برداشت ثبت شد؛ منتظرِ بررسیِ مدیر بمان.', 'info' );
		}
		return ['ok'=>true,'msg'=>'درخواستِ برداشت ثبت شد و در انتظارِ بررسیِ مدیر است.'];
	}

	/** مدیر: تعیینِ تکلیفِ درخواستِ برداشت */
	public static function process_withdrawal( int $id, string $decision ): void {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}stp_withdrawals WHERE id=%d", $id ) );
		if ( ! $row || $row->status !== 'pending' ) return;
		if ( $decision === 'paid' || $decision === 'approved' ) {
			$wpdb->update( $wpdb->prefix.'stp_withdrawals',
				[ 'status' => 'paid', 'processed_at' => current_time('mysql') ], [ 'id' => $id ] );
			if ( class_exists('STP_Notify') ) {
				STP_Notify::push( (int)$row->user_id, '💸 برداشت پرداخت شد',
					'درخواستِ برداشتِ '.number_format_i18n((int)$row->amount).' اعتباریِ تو پرداخت شد.',
					'success', '', STP_Notify::sms_on('withdrawal_done') );
			}
		} elseif ( $decision === 'reject' ) {
			// اعتبارِ کسرشده را برگردان (همچنان نقدشدنی)
			self::add( (int)$row->user_id, (int)$row->amount, 'earn', $id, 'بازگشتِ برداشتِ ردشده', true );
			$wpdb->update( $wpdb->prefix.'stp_withdrawals',
				[ 'status' => 'rejected', 'processed_at' => current_time('mysql') ], [ 'id' => $id ] );
			if ( class_exists('STP_Notify') ) {
				STP_Notify::push( (int)$row->user_id, 'برداشت رد شد',
					'درخواستِ برداشتت رد شد و اعتبار به کیف‌پولت بازگشت.', 'info' );
			}
		}
	}

	/* ── هدیه‌ی والد (محرمانه/آشکار) ─────────────────────────────── */

	public static function define_gift( int $parent, int $student, int $threshold, int $reward_credit, string $reward_note, bool $confidential ): array {
		global $wpdb;
		$ok = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND student_id=%d AND status='active'",
			$parent, $student
		) );
		if ( ! $ok ) return ['ok'=>false,'msg'=>'این دانش‌آموز فرزندِ شما نیست.'];
		if ( $threshold <= 0 ) return ['ok'=>false,'msg'=>'حدِ امتیاز را مشخص کنید.'];

		$wpdb->insert( $wpdb->prefix.'stp_gifts', [
			'parent_id'      => $parent,
			'student_id'     => $student,
			'condition_type' => 'score',
			'threshold'      => $threshold,
			'reward_credit'  => max(0,$reward_credit),
			'reward_note'    => mb_substr( $reward_note, 0, 240 ),
			'is_confidential'=> $confidential ? 1 : 0,
			'status'         => 'active',
			'created_at'     => current_time('mysql'),
		] );
		return ['ok'=>true,'msg'=>'هدیه ثبت شد. وقتی فرزندتان به این امتیاز برسد، اعمال می‌شود.'];
	}

	/** بررسی و اعطای هدیه‌های واجدِ شرط برای یک دانش‌آموز (بر اساس امتیاز) */
	public static function check_gifts( int $student_id, int $current_score ): void {
		global $wpdb;
		$gifts = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_gifts WHERE student_id=%d AND status='active' AND threshold<=%d",
			$student_id, $current_score
		) ) ?: [];
		foreach ( $gifts as $g ) {
			if ( (int)$g->reward_credit > 0 ) {
				$note = $g->is_confidential ? 'هدیه‌ای از یک فرشته‌ی مهربان 🎁' : 'هدیه‌ای از طرفِ والدینتان 🎁';
				self::add( $student_id, (int)$g->reward_credit, 'gift', (int)$g->id, $note );
				if ( class_exists('STP_Notify') ) {
					STP_Notify::push( $student_id, '🎁 هدیه گرفتی!',
						number_format_i18n((int)$g->reward_credit).' اعتبار هدیه به کیف‌پولت اضافه شد. '.$note,
						'success', '', STP_Notify::sms_on('gift_received') );
				}
			}
			$wpdb->update( $wpdb->prefix.'stp_gifts',
				[ 'status' => 'granted', 'granted_at' => current_time('mysql') ], [ 'id' => $g->id ] );
		}
	}

	/* ── تنظیماتِ اقتصاد (همه از پنل، هیچ‌چیز ثابت) ──────────────── */

	public static function settings(): array {
		$defaults = [
			'currencies'     => [ 'IRT' => 1000, 'USD' => 0.1 ], // هر ۱۰۰۰ تومان=۱ ، هر ۱ دلار=۱۰ اعتبار (یعنی واحدِ پول÷این عدد)
			'default_currency' => 'IRT',
			'min_charge'     => 10000,    // به واحدِ ارزِ پیش‌فرض
			'price_cap'      => 100000,   // سقفِ قیمتِ هر درس‌نامه (به ارزِ پیش‌فرض)
			'tree_discount'  => 0,        // درصد تخفیفِ خریدِ کلِ درخت
			'split'          => [ 'creator'=>55, 'coach'=>25, 'validator'=>10, 'platform'=>10 ],
		];
		$saved = get_option( 'stp_economy_settings', [] );
		if ( ! is_array($saved) ) $saved = [];
		return array_merge( $defaults, $saved );
	}

	public static function save_settings( array $s ): void {
		update_option( 'stp_economy_settings', $s );
	}

	/** تبدیلِ پول به اعتبار طبق ارز. نرخ: «به‌ازای هر X واحدِ پول، ۱ اعتبار». */
	public static function money_to_credit( float $amount, string $currency = '' ): int {
		$s = self::settings();
		$currency = $currency ?: $s['default_currency'];
		$rate = $s['currencies'][ $currency ] ?? 1000;
		if ( $rate <= 0 ) $rate = 1;
		return (int) floor( $amount / $rate );
	}

	/* ── پرداخت (شارژِ کیف‌پول) ──────────────────────────────────── */

	public static function record_payment( int $uid, float $amount_money, string $currency = '' ): int {
		$s = self::settings();
		$currency = $currency ?: $s['default_currency'];
		global $wpdb;
		$wpdb->insert( $wpdb->prefix.'stp_payments', [
			'user_id'      => $uid,
			'amount_money' => (int) round($amount_money),
			'currency'     => $currency,
			'credit_equiv' => self::money_to_credit( $amount_money, $currency ),
			'method'       => 'manual',
			'status'       => 'pending',
			'ref_code'     => 'PAY-'.strtoupper( wp_generate_password(8,false) ),
			'created_at'   => current_time('mysql'),
		] );
		return (int) $wpdb->insert_id;
	}

	/** تأییدِ پرداخت → اعتبارِ نقدشدنی به کیف‌پول اضافه می‌شود */
	public static function confirm_payment( int $payment_id ): array {
		global $wpdb;
		$p = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_payments WHERE id=%d", $payment_id) );
		if ( ! $p || $p->status !== 'pending' ) return ['ok'=>false,'msg'=>'پرداختِ معتبرِ در انتظار یافت نشد.'];
		// اعتبارِ خریداری‌شده → نقدشدنی (حقِ خودِ کاربر)
		self::add( (int)$p->user_id, (int)$p->credit_equiv, 'charge', $payment_id, 'شارژِ کیف‌پول', true );
		$wpdb->update( $wpdb->prefix.'stp_payments',
			[ 'status'=>'confirmed', 'confirmed_at'=>current_time('mysql') ], [ 'id'=>$payment_id ] );
		if ( class_exists('STP_Notify') ) {
			STP_Notify::push( (int)$p->user_id, '✅ شارژ تأیید شد',
				number_format_i18n((int)$p->credit_equiv).' اعتبار به کیف‌پولت اضافه شد.',
				'success', '', STP_Notify::sms_on('payment_confirmed') );
		}
		return ['ok'=>true,'msg'=>'پرداخت تأیید و اعتبار اضافه شد.'];
	}

	/* ── قیمت‌گذاری ──────────────────────────────────────────────── */

	public static function lesson_price( int $lesson_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT price FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) );
	}

	public static function tree_price( int $course_id ): int {
		global $wpdb;
		$sum = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(price),0) FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d", $course_id ) );
		$s = self::settings();
		$disc = max( 0, min( 90, (int)($s['tree_discount'] ?? 0) ) );
		return (int) round( $sum * (100 - $disc) / 100 );
	}

	/** سیاستِ تقسیمِ این دوره (اختصاصی یا پیش‌فرض) */
	public static function course_split( int $course_id ): array {
		$s = self::settings();
		$split = $s['split'];
		global $wpdb;
		$policy = $wpdb->get_var( $wpdb->prepare(
			"SELECT revenue_policy FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) );
		if ( $policy ) {
			$dec = json_decode( $policy, true );
			if ( is_array($dec) && array_sum($dec) > 0 ) $split = $dec;
		}
		return $split;
	}

	/* ── خریدِ درس‌نامه (مصرف + تقسیمِ سهم) ──────────────────────── */

	public static function purchase_lesson( int $student, int $lesson_id, int $payer = 0 ): array {
		$payer = $payer ?: $student;
		global $wpdb;
		$lesson = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id) );
		if ( ! $lesson ) return ['ok'=>false,'msg'=>'درس یافت نشد.'];
		if ( class_exists('STP_Access_Policy') && ! STP_Access_Policy::is_lesson_publishable( $lesson_id ) ) {
			return ['ok'=>false,'msg'=>'این درس هنوز برای انتشار و خرید آماده نیست.','code'=>'lesson_not_publishable'];
		}

		/* رکوردِ progress هنگام enrollment برای همهٔ درس‌ها ساخته می‌شود. بنابراین
		 * وجودِ ردیفِ locked نشانهٔ خرید/بازبودن نیست؛ فقط وضعیت‌های قابل‌اجرا یا
		 * نهایی را «قبلاً باز شده» بدان تا unlock_lesson بتواند locked را انتقال دهد. */
		$progress = $wpdb->get_row( $wpdb->prepare(
			"SELECT status FROM {$wpdb->prefix}stp_lesson_progress WHERE student_id=%d AND lesson_id=%d ORDER BY id DESC LIMIT 1", $student, $lesson_id ) );
		if ( $progress && STP_Progress_State::normalize( $progress->status ) !== STP_Progress_State::LOCKED ) {
			return ['ok'=>true,'msg'=>'این درس‌نامه قبلاً برای این کاربر باز شده است.','already'=>true];
		}

		$price = (int) $lesson->price;

		// درس‌نامه‌ی وقفی/رایگان
		if ( $price <= 0 ) {
			self::unlock_lesson( $student, $lesson_id );
			return ['ok'=>true,'msg'=>'این درس‌نامه رایگان است و باز شد. 🌿','free'=>true];
		}
		if ( self::balance($payer) < $price ) {
			return ['ok'=>false,'msg'=>'اعتبارِ کافی موجود نیست. لطفاً کیف‌پول را شارژ کنید.'];
		}
		// کسر از پرداخت‌کننده (مصرف)
		self::add( $payer, -$price, 'spend', $lesson_id, 'خریدِ درس‌نامه: '.$lesson->title, false );
		// تقسیمِ سهم بین خدمت‌دهندگان
			self::distribute_sale( $price, (int)$lesson->course_id, $lesson_id, $payer );
		// بازکردنِ درس برای کاربرِ بهره‌مند
		self::unlock_lesson( $student, $lesson_id );
		if ( class_exists('STP_Notify') ) {
			STP_Notify::push( $payer, '🎉 خرید انجام شد',
				'درس‌نامه‌ی «'.$lesson->title.'» باز شد.', 'success', '', STP_Notify::sms_on('purchase') );
			if ( $student !== $payer ) {
				STP_Notify::push( $student, '🎁 یک درس‌نامه برایت باز شد',
					'درس‌نامه‌ی «'.$lesson->title.'» برایت تهیه شد. لمسش کن و شروع کن!', 'success' );
			}
		}
		return ['ok'=>true,'msg'=>'خرید انجام شد و درس‌نامه باز شد. 🎉'];
	}

	/** خریدِ کلِ یک درخت (همه‌ی میوه‌های قیمت‌دار) */
	public static function purchase_tree( int $student, int $course_id, int $payer = 0 ): array {
		$payer = $payer ?: $student;
		global $wpdb;
		$lessons = class_exists('STP_Access_Policy')
			? STP_Access_Policy::get_publishable_lessons( $course_id )
			: ( $wpdb->get_results( $wpdb->prepare( "SELECT id, price FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d", $course_id ) ) ?: [] );
		$total = self::tree_price( $course_id );
		if ( self::balance($payer) < $total ) {
			return ['ok'=>false,'msg'=>'اعتبارِ کافی برای خریدِ کلِ درخت موجود نیست.'];
		}
		$bought = 0;
		foreach ( $lessons as $l ) {
			$owned = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress WHERE student_id=%d AND lesson_id=%d", $student, $l->id ) );
			if ( $owned ) continue;
			$res = self::purchase_lesson( $student, (int)$l->id, $payer );
			if ( ! empty($res['ok']) ) $bought++;
		}
		return ['ok'=>true,'msg'=>"خریدِ درخت کامل شد ($bought درس‌نامه باز شد). 🌳"];
	}

	/** تقسیمِ مبلغِ فروش بین تولیدکننده/مربی/ناظر/پلتفرم به‌صورتِ «سهمِ» نقدشدنی */
	public static function distribute_sale( int $amount, int $course_id, int $lesson_id = 0, int $buyer_id = 0 ): void {
		global $wpdb;
		$buyer_id = max( 0, $buyer_id );
		$sale_key = 'lesson:' . $buyer_id . ':' . (int) $lesson_id;
		$existing_sale = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}stp_marketplace_sales WHERE sale_key=%s", $sale_key ) );
		if ( $existing_sale ) return; // idempotent: retry خرید نباید سهم دوم بسازد.
		$split = self::course_split( $course_id );
		$course = $wpdb->get_row( $wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id) );
		$policy = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}stp_revenue_policies WHERE course_id=%d ORDER BY (status='approved') DESC, id DESC LIMIT 1", $course_id ) );
		$wpdb->insert( $wpdb->prefix . 'stp_marketplace_sales', [ 'sale_key'=>$sale_key, 'buyer_id'=>$buyer_id, 'course_id'=>$course_id, 'policy_id'=>(int)($policy->id ?? 0), 'gross_amount'=>$amount, 'currency'=>'credit', 'status'=>'confirmed', 'confirmed_at'=>current_time('mysql'), 'created_at'=>current_time('mysql'), 'split_json' => wp_json_encode( $split ), 'meta_json' => wp_json_encode($sale_meta) ] );
        $producer_share = (int) round($amount * 0.8);
        $platform_share_val = (int) ($amount - $producer_share);
        
        $sale_meta = [
            'producer_share' => $producer_share,
            'platform_share' => $platform_share_val
        ];

		$sale_id = (int) $wpdb->insert_id;
		if ( ! $sale_id ) return;
		$creator = $course ? (int)$course->created_by : 0;
		$coach = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT coach_id FROM {$wpdb->prefix}stp_enrollments WHERE course_id=%d AND coach_id>0 ORDER BY id DESC LIMIT 1", $course_id ) );
		$validator = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT validated_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) );

		$targets = [
			'creator'   => $creator,
			'coach'     => $coach,
			'validator' => $validator,
		];
		$platform_share = (int) ($split['platform'] ?? 0);
		$line_index = 0;
		foreach ( $targets as $role => $uid ) {
			$pct = (int) ($split[$role] ?? 0);
			if ( $pct <= 0 ) { $platform_share += $pct; continue; }
			$share = (int) round( $amount * $pct / 100 );
				if ( $uid && $share > 0 ) {
					self::add( $uid, $share, 'earning', $lesson_id, 'سهمِ فروشِ درس‌نامه', true );
					$line_id = $policy ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}stp_revenue_policy_lines WHERE policy_id=%d AND beneficiary_type=%s ORDER BY id ASC LIMIT 1", (int)$policy->id, $role ) ) : 0;
					if ( ! $line_id ) $line_id = ( $sale_id * 10 ) + (++$line_index);
					$ledger_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}stp_credit_ledger WHERE user_id=%d AND ref_id=%d AND type='earning' ORDER BY id DESC LIMIT 1", $uid, $lesson_id ) );
					$wpdb->insert( $wpdb->prefix . 'stp_revenue_allocations', [ 'sale_id'=>$sale_id, 'policy_line_id'=>$line_id, 'beneficiary_type'=>$role, 'beneficiary_id'=>$uid, 'amount'=>$share, 'status'=>'settled', 'ledger_entry_id'=>$ledger_id, 'created_at'=>current_time('mysql'), 'settled_at'=>current_time('mysql') ] );
					$wpdb->insert( $wpdb->prefix . 'stp_financial_transactions', [ 'transaction_key'=>'sale-share:'.$sale_id.':'.$role.':'.$uid, 'transaction_type'=>'revenue_share', 'user_id'=>$uid, 'course_id'=>$course_id, 'sale_id'=>$sale_id, 'amount'=>$share, 'currency'=>'credit', 'direction'=>'credit', 'status'=>'posted', 'metadata'=>wp_json_encode(['lesson_id'=>$lesson_id,'role'=>$role],JSON_UNESCAPED_UNICODE), 'created_at'=>current_time('mysql') ] );
				if ( class_exists('STP_Notify') ) {
					STP_Notify::push( $uid, '💰 سهمِ فروش',
						number_format_i18n($share).' اعتبار بابتِ فروشِ درس‌نامه به حسابت اضافه شد.',
						'success', '', STP_Notify::sms_on('share_received') );
				}
			} else {
				$platform_share += $pct; // اگر گیرنده نبود، به پلتفرم می‌رود
			}
		}
		// سهمِ پلتفرم در حسابِ پلتفرم (آپشن) — فعلاً فقط ثبتِ آماری در دفترِ کلِ کاربرِ ۰ نمی‌کنیم
		// (در فازِ پنلِ اقتصاد، گزارشِ سهمِ پلتفرم از مجموع نمایش داده می‌شود)
	}

	private static function unlock_lesson( int $student, int $lesson_id ): void {
		global $wpdb;
		$enr = $wpdb->get_row( $wpdb->prepare(
			"SELECT e.id, e.course_id FROM {$wpdb->prefix}stp_enrollments e
			 JOIN {$wpdb->prefix}stp_lessons l ON l.course_id=e.course_id
			 WHERE l.id=%d AND e.student_id=%d AND e.status='active' LIMIT 1", $lesson_id, $student ) );
		if ( ! $enr ) return;
		$exists = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}stp_lesson_progress WHERE enrollment_id=%d AND lesson_id=%d LIMIT 1", $enr->id, $lesson_id ) );
		if ( $exists ) {
			// 3.24: فقط قفل‌شده باز می‌شود؛ submitted/approved هرگز به unlocked برنمی‌گردد
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->prefix}stp_lesson_progress SET status='unlocked', unlocked_at=%s WHERE id=%d AND student_id=%d AND " . STP_Progress_State::sql_in( STP_Progress_State::LOCKED, 'status' ),
				current_time('mysql'), $exists, $student ) );
			return;
		}
		if ( class_exists('STP_DB_V2') ) {
			STP_DB_V2::reconcile_enrollment_progress( (int) $enr->id, $student, (int) $enr->course_id );
		}
	}

	/* ── گواهیِ ۸ درخت ──────────────────────────────────────────── */

	/** آیا کاربر همه‌ی ۸ درختِ یک سطح را کامل کرده؟ (۸ دوره‌ی تأییدشده‌ی تکمیل‌شده) */
	public static function completed_trees( int $uid ): int {
		global $wpdb;
		// درختِ کامل = دوره‌ای که همه‌ی درس‌هایش برای این کاربر approved شده
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM (
			   SELECT e.course_id,
			          (SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons l WHERE l.course_id=e.course_id) AS total,
			          (SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress lp
			            JOIN {$wpdb->prefix}stp_lessons l2 ON l2.id=lp.lesson_id
			            WHERE l2.course_id=e.course_id AND lp.student_id=%d AND lp.status='approved') AS done
			   FROM {$wpdb->prefix}stp_enrollments e WHERE e.student_id=%d AND e.status='active'
			   GROUP BY e.course_id
			 ) t WHERE t.total>0 AND t.done>=t.total",
			$uid, $uid
		) );
	}

	public static function issue_certificate( int $uid, string $level_key = 'level', string $title = '' ): array {
		if ( self::completed_trees($uid) < 8 ) {
			return ['ok'=>false,'msg'=>'برای دریافتِ گواهی باید هر ۸ درختِ این سطح را کامل کنی.'];
		}
		global $wpdb;
		$exists = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_certificates WHERE user_id=%d AND level_key=%s", $uid, $level_key
		) );
		if ( $exists ) return ['ok'=>false,'msg'=>'گواهیِ این سطح قبلاً صادر شده است.'];

		$serial = 'STP-' . strtoupper( wp_generate_password(8, false) );
		$wpdb->insert( $wpdb->prefix.'stp_certificates', [
			'user_id'   => $uid,
			'level_key' => $level_key,
			'title'     => $title ?: 'گواهیِ تکمیلِ سطح',
			'serial'    => $serial,
			'issued_at' => current_time('mysql'),
		] );
		return ['ok'=>true,'msg'=>'تبریک! گواهیِ شما با شماره‌ی '.$serial.' صادر شد. 🎓'];
	}
}
