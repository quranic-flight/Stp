<?php
/**
 * class-stp-validator.php — صفِ بازبینیِ ناظر (تأییدکننده‌ی صحت دینی) — فاز D
 *
 * گلوگاهِ ایمنیِ سیستم: محتوای منتظرِ تأیید را بازبینی می‌کند، استنادهای دینیِ
 * ساختاریافته (آیه: سوره:آیه، حدیث: منبع+درجه) را می‌بیند، و تأیید/رد/نیازمندِ
 * اصلاح می‌زند با یادداشت برای تولیدکننده. اگر محتوای یک دوره‌ی تأییدشده بعداً
 * ویرایش شود، خودکار به وضعیتِ «نیازمندِ بازبینیِ مجدد» می‌رود (رجوع کنید به
 * STP_Course_Admin::flag_for_reapproval_if_needed). مدیر هم می‌تواند برای
 * تسریع، مستقیم اعمالِ نظر کند.
 *
 * @package ShajarehTayyebah
 * @since   2.6.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Validator {

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 22 );
		add_action( 'admin_post_stp_validate_action', [ __CLASS__, 'handle' ] );
	}

	public static function menu(): void {
		global $wpdb;
		$pending = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses WHERE validation_status IN ('pending','needs_reapproval')"
		);
		$title = '🛡️ بازبینی ناظر';
		if ( $pending > 0 ) $title .= ' <span class="stp-bell-count">'.$pending.'</span>';
		add_submenu_page(
			'stp-dashboard', 'بازبینی ناظر', $title,
			'stp_validate_content', 'stp-validate', [ __CLASS__, 'page' ]
		);
	}

	/* اعمالِ تصمیمِ ناظر */
	public static function handle(): void {
		if ( ! current_user_can( 'stp_validate_content' ) ) wp_die( 'دسترسی ندارید' );
		check_admin_referer( 'stp_validate' );
		global $wpdb;

		$course_id = intval( $_POST['course_id'] ?? 0 );
		$decision  = sanitize_key( $_POST['decision'] ?? '' );
		$note      = sanitize_textarea_field( $_POST['note'] ?? '' );

		$map = [ 'approve' => 'approved', 'reject' => 'rejected', 'needs_edit' => 'needs_edit' ];
		if ( in_array( $decision, [ 'reject', 'needs_edit' ], true ) && trim( $note ) === '' ) {
			wp_die( 'برای رد یا درخواست اصلاح، نوشتنِ یادداشت برای تولیدکننده الزامی است.' );
		}
		if ( $course_id && isset( $map[ $decision ] ) ) {
			/* اگر lessonهای این دوره revision منتظر بررسی دارند، تصمیم باید روی
			 * همان revision ثبت شود؛ تأیید aggregate نباید گلوگاه انسانی را دور بزند. */
			$pending_revisions = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*)
				 FROM {$wpdb->prefix}stp_lesson_revisions r
				 JOIN {$wpdb->prefix}stp_lessons l ON l.id=r.lesson_id
				 WHERE l.course_id=%d AND r.state IN ('pending','needs_reapproval')",
				$course_id
			) );
			if ( $pending_revisions > 0 ) {
				wp_safe_redirect( admin_url( 'admin.php?page=stp-validate&done=revision_required' ) );
				exit;
			}
			$wpdb->update( $wpdb->prefix.'stp_courses', [
				'validation_status' => $map[ $decision ],
				'validator_note'    => $note,
				'validated_by'      => get_current_user_id(),
				'validated_at'      => current_time( 'mysql' ),
			], [ 'id' => $course_id ] );
			// تأییدشده‌ها برای انتشار، status را هم فعال کن
			if ( $decision === 'approve' ) {
				$wpdb->update( $wpdb->prefix.'stp_courses', [ 'status' => 'active' ], [ 'id' => $course_id ] );
			}
			// اعلان به تولیدکننده
			if ( class_exists('STP_Notify') ) {
				$course = $wpdb->get_row( $wpdb->prepare("SELECT title, created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id) );
				$creator = $course ? (int)$course->created_by : 0;
				$ctitle  = $course ? $course->title : 'محتوا';
				if ( $creator ) {
					if ( $decision === 'approve' ) {
						STP_Notify::push( $creator, '✅ محتوا تأیید شد',
							'«'.$ctitle.'» توسطِ ناظر تأیید و منتشر شد.', 'success', '', STP_Notify::sms_on('content_approved') );
					} elseif ( $decision === 'reject' ) {
						STP_Notify::push( $creator, 'محتوا رد شد',
							'«'.$ctitle.'» رد شد.'.($note?' یادداشت: '.$note:''), 'info', '', STP_Notify::sms_on('content_rejected') );
					} else {
						STP_Notify::push( $creator, '✏️ نیازمندِ اصلاح',
							'«'.$ctitle.'» نیازِ به اصلاح دارد.'.($note?' یادداشت: '.$note:''), 'info', '', STP_Notify::sms_on('content_rejected') );
					}
				}
			}
		}
		wp_redirect( admin_url( 'admin.php?page=stp-validate&done='.$decision ) );
		exit;
	}

	public static function page(): void {
		global $wpdb;
		$filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : 'pending';
		$allowed = ['pending','needs_reapproval','approved','needs_edit','rejected','all'];
		if ( ! in_array($filter,$allowed,true) ) $filter = 'pending';

		$where = $filter === 'all' ? '' : $wpdb->prepare('WHERE c.validation_status=%s', $filter);
		$rows = $wpdb->get_results(
			"SELECT c.*, (SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons l WHERE l.course_id=c.id) AS lessons
			 FROM {$wpdb->prefix}stp_courses c $where ORDER BY c.id DESC"
		) ?: [];
		?>
		<div class="wrap stp-admin" dir="rtl">
			<div class="stp-hero">
				<h1>🛡️ صفِ بازبینیِ صحتِ دینی</h1>
				<p class="stp-sub">گلوگاهِ ایمنیِ سیستم — هیچ محتوای دینی بدونِ تأییدِ شما منتشر نمی‌شود.</p>
			</div>

				<?php if ( isset($_GET['done']) ): ?>
					<div class="notice <?php echo sanitize_key($_GET['done']) === 'revision_required' ? 'notice-warning' : 'notice-success'; ?> is-dismissible"><p><?php echo sanitize_key($_GET['done']) === 'revision_required' ? 'برای این دوره revision منتظر بررسی وجود دارد؛ ابتدا همان revision را در صفحهٔ نسخه‌های محتوا بررسی کنید.' : 'تصمیمِ شما ثبت شد. ✅'; ?></p></div>
			<?php endif; ?>

			<!-- فیلترها -->
			<div class="stp-card" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
				<?php
				$labels = ['pending'=>'⏳ منتظر تأیید','needs_reapproval'=>'⚠️ نیازمندِ بازبینیِ مجدد','approved'=>'✅ تأییدشده','needs_edit'=>'✍️ نیازمند اصلاح','rejected'=>'❌ ردشده','all'=>'همه'];
				foreach ($labels as $k=>$lbl):
					$cnt = (int) $wpdb->get_var( $k==='all'
						? "SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses"
						: $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}stp_courses WHERE validation_status=%s",$k) );
					$active = $filter===$k ? 'button-primary' : '';
					?>
					<a class="button <?php echo $active; ?>" href="<?php echo admin_url('admin.php?page=stp-validate&filter='.$k); ?>"><?php echo $lbl.' ('.$cnt.')'; ?></a>
				<?php endforeach; ?>
			</div>

			<?php if ( ! $rows ): ?>
				<div class="stp-empty"><div class="big">🌿</div><h3>صف خالی است</h3><p>محتوایی در این وضعیت برای بازبینی نیست.</p></div>
			<?php else: foreach ( $rows as $c ):
				$author = get_userdata( $c->created_by );
				/* اصلاح ۱ نقدِ آموزشی: استنادِ ساختاریافته — سوره:آیه + منبع/درجه‌ی حدیث،
				 * به‌جایِ فقط متنِ آزادِ mother_ayah. */
				$citations = $wpdb->get_results( $wpdb->prepare(
					"SELECT l.title, lp.mother_ayah, lp.ayah_reference, lp.hadith_source, lp.hadith_grade
					 FROM {$wpdb->prefix}stp_lesson_plans lp
					 JOIN {$wpdb->prefix}stp_lessons l ON l.id=lp.lesson_id
					 WHERE l.course_id=%d AND ( lp.mother_ayah IS NOT NULL AND lp.mother_ayah<>'' )",
					$c->id
				) ) ?: [];
					$grades = STP_DB_V2::hadith_grades();
					$ai_revisions = $wpdb->get_results( $wpdb->prepare(
						"SELECT r.id,r.lesson_id,r.revision_no,r.state,r.game_config,l.title
						 FROM {$wpdb->prefix}stp_lesson_revisions r
						 JOIN {$wpdb->prefix}stp_lessons l ON l.id=r.lesson_id
						 WHERE l.course_id=%d AND r.state IN ('pending','needs_reapproval') ORDER BY r.revision_no DESC", $c->id ) ) ?: [];
					?>
				<div class="stp-card">
					<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px">
						<h3 style="margin:0;flex:1"><?php echo esc_html($c->title); ?></h3>
						<?php if ( $c->validation_status === 'needs_reapproval' ) : ?>
							<span class="stp-pill" style="background:#fff3cd;color:#856404">⚠️ ویرایش‌شده پس از تأیید</span>
						<?php endif; ?>
						<span class="stp-pill stp-pill--gold"><?php echo intval($c->lessons); ?> درس</span>
						<span style="font-size:12px;color:var(--stp-muted)">تولیدکننده: <?php echo esc_html($author ? $author->display_name : '—'); ?></span>
					</div>

					<?php if ($citations): ?>
						<div style="background:var(--stp-gold-l);border-radius:10px;padding:10px 14px;margin-bottom:10px">
							<strong style="font-size:13px">📌 استنادهای دینیِ نیازمندِ بررسی:</strong>
							<ul style="margin:6px 0 0;padding-right:18px;font-size:12.5px;color:#7a5b00;line-height:1.9">
								<?php foreach ($citations as $a): ?>
									<li>
										<strong><?php echo esc_html($a->title); ?>:</strong>
										<?php if ( $a->ayah_reference ) : ?>
											<span style="background:#fff;border-radius:4px;padding:1px 6px;margin-inline-start:4px">📖 <?php echo esc_html($a->ayah_reference); ?></span>
										<?php else: ?>
											<span style="color:#c0392b">⚠️ بدونِ نشانیِ دقیقِ آیه</span>
										<?php endif; ?>
										<?php if ( $a->hadith_source ) : ?>
											— حدیث: <?php echo esc_html($a->hadith_source); ?>
											(<?php echo esc_html( $grades[ $a->hadith_grade ?? '' ] ?? $a->hadith_grade ); ?>)
											<?php if ( ($a->hadith_grade ?? '') === 'unverified' ) : ?>
												<span style="color:#c0392b">— نیازمندِ بررسیِ شما</span>
											<?php endif; ?>
										<?php endif; ?>
										<br><span style="color:#555"><?php echo esc_html( wp_trim_words($a->mother_ayah, 24) ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php else: ?>
						<p style="font-size:12.5px;color:var(--stp-muted)">— طرح‌درسی با استنادِ دینی برای این دوره ثبت نشده (یا هنوز خالی است).</p>
					<?php endif; ?>

					<?php if ( $ai_revisions ): foreach ( $ai_revisions as $ar ):
						$pkg = json_decode( (string) $ar->game_config, true );
						$qa = is_array( $pkg['quran_anchor'] ?? null ) ? $pkg['quran_anchor'] : [];
					?>
					<div style="background:#f5f2ff;border-right:4px solid #6f42c1;border-radius:10px;padding:10px 14px;margin-bottom:10px;font-size:12.5px">
						<strong>🤖 revision <?php echo (int) $ar->revision_no; ?> — <?php echo esc_html( $ar->title ); ?></strong>
						<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:7px;margin-top:7px">
						<div><b>متن عربی:</b><br><?php echo esc_html( wp_trim_words( (string) ( $qa['arabic'] ?? '' ), 26 ) ?: 'ثبت نشده' ); ?></div>
						<div><b>ترجمه فارسی:</b><br><?php echo esc_html( wp_trim_words( (string) ( $qa['translation_fa'] ?? '' ), 26 ) ?: 'ثبت نشده' ); ?></div>
							<div><b>مرجع دقیق:</b><br><?php echo esc_html( (string) ( $qa['reference'] ?? 'ثبت نشده' ) ); ?></div>
						<div><b>ارتباط با بازی:</b><br><?php echo esc_html( wp_trim_words( (string) ( $qa['connection_fa'] ?? '' ), 26 ) ?: 'ثبت نشده' ); ?></div>
						</div>
						<p style="margin:7px 0 0;color:#7a5b00">وضعیت بررسی: <?php echo esc_html( (string) ( $qa['review_status'] ?? 'ثبت نشده' ) ); ?> — تأیید این revision فقط پس از بررسی انسانی مجاز است.</p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-revisions&lesson_id=' . (int) $ar->lesson_id ) ); ?>" class="button button-small" style="margin-top:7px">بازکردن صفحهٔ revision</a>
					</div>
					<?php endforeach; endif; ?>

					<?php if ( ! empty($c->validator_note) ): ?>
						<p style="font-size:12.5px;color:#555;background:#f6f8f6;border-radius:8px;padding:8px 12px">یادداشتِ قبلی: <?php echo esc_html($c->validator_note); ?></p>
					<?php endif; ?>

					<a href="<?php echo admin_url('admin.php?page=stp-courses&stp_action=lessons&course_id='.$c->id); ?>" class="button" style="margin-bottom:10px">مشاهده‌ی کاملِ درس‌ها</a>

					<?php if ( in_array($c->validation_status, ['pending','needs_edit','needs_reapproval'], true) || current_user_can('manage_stp_users') ): ?>
					<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="border-top:1px solid var(--stp-line);padding-top:12px">
						<?php wp_nonce_field('stp_validate'); ?>
						<input type="hidden" name="action" value="stp_validate_action">
						<input type="hidden" name="course_id" value="<?php echo $c->id; ?>">
						<textarea name="note" rows="2" placeholder="یادداشت برای تولیدکننده (اختیاری برای تأیید، لازم برای اصلاح/رد)..."
							style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px 10px;font-size:13px;font-family:inherit;margin-bottom:8px"></textarea>
						<div style="display:flex;gap:8px;flex-wrap:wrap">
							<button type="submit" name="decision" value="approve" class="button button-primary">✅ تأیید و انتشار</button>
							<button type="submit" name="decision" value="needs_edit" class="button">✍️ نیازمند اصلاح</button>
							<button type="submit" name="decision" value="reject" class="button" style="color:#c0392b">❌ رد</button>
						</div>
					</form>
					<?php else: ?>
						<span class="stp-pill stp-pill--on">وضعیت: <?php echo esc_html($c->validation_status); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; endif; ?>
		</div>
		<?php
	}
}
