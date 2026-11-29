<?php
/**
 * STP_Review_UI — اجزای UI مشترک برای review (3.24)
 *
 * فرم بازخورد، پیام‌های موفق/خطا، و کارت نتیجهٔ تأییدشده فقط اینجا تعریف می‌شوند؛
 * پنل مربی در wp-admin، کارنامهٔ اپ (front) و کارنامهٔ دانش‌آموز از همین اجزا استفاده
 * می‌کنند تا label، value و اثر سه سطح ارزیابی در همه‌جا یکسان باشد.
 *
 * @since 3.24.0
 */
defined( 'ABSPATH' ) || exit;

class STP_Review_UI {

	/** نوع notice برای هر کد. */
	private static function notice_type( string $code ): string {
		if ( $code === 'approved' ) return 'success';
		if ( $code === 'already_reviewed' ) return 'info';
		if ( $code === 'database_failure' || $code === 'forbidden' || $code === 'unauthorized' ) return 'error';
		return 'warning';
	}

	/** پیام موفق/خطا بر اساس پارامترهای redirect (stp_review, stp_review_reason). */
	public static function notice_from_request( string $context = 'admin' ): string {
		$code = isset( $_GET['stp_review'] ) ? sanitize_key( wp_unslash( $_GET['stp_review'] ) ) : '';
		if ( $code === '' ) return '';
		$reason = isset( $_GET['stp_review_reason'] ) ? sanitize_key( wp_unslash( $_GET['stp_review_reason'] ) ) : '';
		return self::notice( $code, $reason, $context );
	}

	public static function notice( string $code, string $reason = '', string $context = 'admin' ): string {
		$msgs = STP_Review_Service::messages();
		$rs   = STP_Review_Service::reason_messages();
		// «failed» قدیمی 3.23 دیگر تولید نمی‌شود؛ اگر نشانی قدیمی باز شد، پیام صریح می‌دهیم.
		if ( $code === 'failed' ) return self::wrap( 'warning', 'نتیجهٔ ثبت‌نشده: علت دقیق در این نشانی موجود نیست؛ دوباره تلاش کنید.', $context );
		if ( ! isset( $msgs[ $code ] ) ) return '';
		$text = ( $reason !== '' && isset( $rs[ $reason ] ) ) ? $rs[ $reason ] : $msgs[ $code ];
		return self::wrap( self::notice_type( $code ), $text, $context );
	}

	private static function wrap( string $type, string $text, string $context ): string {
		if ( $context === 'front' ) {
			$colors = [ 'success' => '#2e7d32', 'info' => '#1565c0', 'warning' => '#e6a100', 'error' => '#c62828' ];
			return '<div class="stp-c-card stp-review-notice" role="status" style="border-right:4px solid ' . esc_attr( $colors[ $type ] ?? '#888' ) . '">' . esc_html( $text ) . '</div>';
		}
		return '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible" role="status"><p>' . esc_html( $text ) . '</p></div>';
	}

	/** فرم بازخورد + سه سطح ارزیابی (label از STP_Config). */
	public static function form( int $student_id, int $lesson_id, int $progress_id, string $context = 'admin' ): string {
		$max = STP_Config::feedback_max_len();
		$cfg = STP_Config::all();
		$req = $cfg['feedback_required'] ? ' required' : '';
		$btn = $context === 'front' ? 'stp-c-btn' : 'button';
		$action = esc_url( admin_url( 'admin-post.php' ) );
		$draft = function_exists( 'get_transient' ) ? (string) get_transient( self::draft_key( get_current_user_id(), $student_id, $lesson_id ) ) : '';
		ob_start(); ?>
		<form method="post" action="<?php echo $action; ?>" class="stp-review-form" style="margin-top:10px;padding-top:10px;border-top:1px solid #eee"
		      onsubmit="var f=this;setTimeout(function(){var b=f.querySelectorAll('button');for(var i=0;i<b.length;i++){b[i].disabled=true;}},0);">
			<?php echo wp_nonce_field( 'stp_mentor_growth', '_wpnonce', true, false ); ?>
			<input type="hidden" name="action" value="stp_mentor_confirm_growth">
			<input type="hidden" name="student_id"  value="<?php echo (int) $student_id; ?>">
			<input type="hidden" name="lesson_id"   value="<?php echo (int) $lesson_id; ?>">
			<input type="hidden" name="progress_id" value="<?php echo (int) $progress_id; ?>">
			<label style="display:block;font-size:12px;color:#555;margin-bottom:5px">بازخورد کوتاه مربی (حداکثر <?php echo (int) $max; ?> نویسه)</label>
				<textarea name="feedback" rows="3" maxlength="<?php echo (int) $max; ?>"<?php echo $req; ?> dir="rtl" style="width:100%;box-sizing:border-box"
				          placeholder="یک نکتهٔ سازنده برای دانش‌آموز بنویسید..."><?php echo esc_textarea( $draft ); ?></textarea>
			<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px">
				<?php foreach ( $cfg['grades'] as $value => $g ) : ?>
					<button type="submit" name="grade" value="<?php echo esc_attr( $value ); ?>"
					        class="<?php echo esc_attr( $btn . ( $value === 'good' && $context !== 'front' ? ' button-primary' : '' ) ); ?>"
					        style="<?php echo $context === 'front' ? 'flex:1;min-width:110px' : ''; ?>"><?php echo esc_html( $g['label'] ); ?></button>
				<?php endforeach; ?>
			</div>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	public static function draft_key( int $actor_id, int $student_id, int $lesson_id ): string {
		return 'stp_review_draft_' . $actor_id . '_' . $student_id . '_' . $lesson_id;
	}

	/** کارت نتیجهٔ تأییدشده: وضعیت، سطح، متن، زمان بررسی. */
	public static function result_block( $review, string $approved_at, string $context = 'admin' ): string {
		$label = STP_Progress_State::label( 'approved' );
		$grade = $review ? STP_Config::grade_label( $review->grade ) : '';
		$text  = $review ? trim( (string) $review->feedback ) : '';
		$when  = $approved_at !== '' ? wp_date( 'Y/m/d H:i', strtotime( $approved_at ) ) : '';
		$style = 'margin-top:10px;padding:10px;background:#f1f8e9;border-right:3px solid #2e7d32;color:#245b2a';
		$h  = '<div class="stp-review-result" style="' . esc_attr( $style ) . '">';
		$h .= '<strong>✅ ' . esc_html( $label ) . '</strong>';
		if ( $grade !== '' ) $h .= '<div style="font-size:12px;margin-top:4px">ارزیابی: ' . esc_html( $grade ) . '</div>';
		if ( $text !== '' )  $h .= '<div style="font-size:13px;margin-top:5px;line-height:1.9">' . nl2br( esc_html( $text ) ) . '</div>';
		if ( $when !== '' )  $h .= '<div style="font-size:11px;margin-top:6px;color:#5f7f63">زمان بررسی: ' . esc_html( $when ) . '</div>';
		return $h . '</div>';
	}

	/** پیام وضعیت pending برای دانش‌آموز/والد. */
	public static function pending_notice( string $back_url ): string {
		$meta = STP_Progress_State::ui_meta( 'pending_review' );
		return '<div class="stp-play-msg"><div class="ic">' . esc_html( $meta['icon'] ) . '</div><h3>' . esc_html( $meta['label'] ) . '</h3>'
			. '<p>آفرین، این درس‌نامه را تمام کردی! پاسخ‌ها و تصمیم‌هایت روی سرور ثبت شد. مربی به‌زودی آن‌ها را می‌بیند و بازخوردش را همین‌جا می‌خوانی.</p>'
			. '<a href="' . esc_url( $back_url ) . '" class="stp-c-btn">بازگشت</a></div>';
	}
}
