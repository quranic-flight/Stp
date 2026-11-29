<?php
/**
 * STP_Pilot_Health — گزارش تشخیصی read-only برای پذیرش staging پایلوت.
 */
defined( 'ABSPATH' ) || exit;

class STP_Pilot_Health {

	public static function report(): array {
		global $wpdb;
		$requirements = [
			'stp_game_packages.table'       => [ 'table', 'stp_game_packages', '' ],
			' stp_game_packages.slug'        => [ 'index', 'stp_game_packages', 'slug' ],
			'stp_game_pledges.table'         => [ 'table', 'stp_game_pledges', '' ],
			'stp_lessons.content_type'       => [ 'column', 'stp_lessons', 'content_type' ],
			'stp_lessons.game_package_id'    => [ 'column', 'stp_lessons', 'game_package_id' ],
			'stp_play_sessions.game_package_id' => [ 'column', 'stp_play_sessions', 'game_package_id' ],
			'stp_play_sessions.package_version' => [ 'column', 'stp_play_sessions', 'package_version' ],
			'stp_play_sessions.uq_student_idem' => [ 'index', 'stp_play_sessions', 'uq_student_idem' ],
		];
		$checks = [];
		foreach ( $requirements as $label => $req ) {
			list( $kind, $table, $name ) = $req;
			$ok = $kind === 'table' ? STP_Schema::table_exists( $table ) : ( $kind === 'column' ? STP_Schema::column_exists( $table, $name ) : STP_Schema::index_exists( $table, $name ) );
			$checks[ trim( $label ) ] = [ 'ok' => (bool) $ok, 'kind' => $kind, 'table' => $table, 'name' => $name ];
		}
		$counts = [];
		$count_specs = [
			'approved_games' => [ 'stp_game_packages', "review_status = 'approved'" ],
			'game_lessons' => [ 'stp_lessons', "content_type = 'external' AND game_package_id > 0" ],
			'unapproved_game_lessons' => [ 'stp_lessons', "content_type = 'external' AND game_package_id > 0 AND COALESCE(validation_status, '') <> 'approved'" ],
			'completed_sessions' => [ 'stp_play_sessions', 'completed = 1' ],
			'pending_reviews' => [ 'stp_lesson_progress', "status = 'pending_review'" ],
			'pledges' => [ 'stp_game_pledges', '1=1' ],
		];
		foreach ( $count_specs as $key => $spec ) {
			$table = $spec[0];
			$column_ready = true;
			if ( $key === 'approved_games' ) $column_ready = STP_Schema::column_exists( $table, 'review_status' );
			if ( $key === 'game_lessons' ) $column_ready = STP_Schema::column_exists( $table, 'content_type' ) && STP_Schema::column_exists( $table, 'game_package_id' );
			if ( $key === 'unapproved_game_lessons' ) $column_ready = STP_Schema::column_exists( $table, 'content_type' ) && STP_Schema::column_exists( $table, 'game_package_id' ) && STP_Schema::column_exists( $table, 'validation_status' );
			if ( $key === 'completed_sessions' ) $column_ready = STP_Schema::column_exists( $table, 'completed' );
			if ( $key === 'pending_reviews' ) $column_ready = STP_Schema::column_exists( $table, 'status' );
			$where = $spec[1];
			if ( $key === 'pending_reviews' && class_exists( 'STP_Progress_State' ) ) {
				$where = STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'status' );
			}
			$counts[ $key ] = ( STP_Schema::table_exists( $table ) && $column_ready ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE {$where}" ) : null;
		}
			$content = self::content_integrity();
			$issues = [];
			if ( null !== $counts[ 'approved_games' ] && (int) $counts[ 'approved_games' ] < 1 ) $issues[] = 'no_approved_games';
			if ( null !== $counts[ 'game_lessons' ] && (int) $counts[ 'game_lessons' ] < 1 ) $issues[] = 'no_game_lessons';
			if ( null !== $counts[ 'unapproved_game_lessons' ] && (int) $counts[ 'unapproved_game_lessons' ] > 0 ) $issues[] = 'unapproved_game_lessons';
			foreach ( $checks as $label => $check ) if ( ! $check['ok'] ) $issues[] = $label;
		if ( get_option( 'stp_db_version' ) !== STP_DB_VERSION ) $issues[] = 'db_version';
		foreach ( $content['issues'] as $issue ) $issues[] = $issue['code'];
		return [
			'ok' => empty( $issues ),
			'db_version' => (string) get_option( 'stp_db_version', '' ),
			'expected_db_version' => defined( 'STP_DB_VERSION' ) ? (string) STP_DB_VERSION : '',
			'checks' => $checks,
			'counts' => $counts,
			'content' => $content,
			'issues' => $issues,
			'generated_at' => current_time( 'mysql' ),
		];
	}

	/** کنترل read-only قرارداد محتوا؛ هیچ repair یا migration انجام نمی‌دهد. */
	private static function content_integrity(): array {
		global $wpdb;
		$out = [ 'packages_checked' => 0, 'lessons_checked' => 0, 'issues' => [] ];
		$packages_table = $wpdb->prefix . 'stp_game_packages';
		$lessons_table  = $wpdb->prefix . 'stp_lessons';
		if ( ! STP_Schema::table_exists( 'stp_game_packages' ) || ! STP_Schema::table_exists( 'stp_lessons' ) ) return $out;
		$packages = $wpdb->get_results( "SELECT id, slug, version, entry, base_path, manifest, review_status FROM {$packages_table}" ) ?: [];
		$package_map = [];
		foreach ( $packages as $package ) {
			$package_map[ (int) $package->id ] = $package;
			$out['packages_checked']++;
			$is_runnable_candidate = (string) $package->review_status === STP_Game_Packages::RUNNABLE_STATUS;
			$manifest = STP_Game_Packages::decode_manifest( (string) $package->manifest );
			if ( ! $manifest ) {
				if ( $is_runnable_candidate ) $out['issues'][] = [ 'code' => 'package_manifest_invalid_'.$package->id, 'message' => 'بستهٔ «'.$package->slug.'» مانیفست معتبر قرارداد ۱٫۳ ندارد.' ];
				continue;
			}
			if ( $is_runnable_candidate && ( (string) ( $manifest['slug'] ?? '' ) !== (string) $package->slug || (string) ( $manifest['version'] ?? '' ) !== (string) $package->version ) ) {
				$out['issues'][] = [ 'code' => 'package_manifest_identity_'.$package->id, 'message' => 'slug یا version مانیفست بستهٔ «'.$package->slug.'» با رکورد دیتابیس یکسان نیست.' ];
			}
			if ( $is_runnable_candidate && ! STP_Game_Packages::is_safe_path( (string) $package->base_path, (string) $package->entry ) ) {
				$out['issues'][] = [ 'code' => 'package_path_unsafe_'.$package->id, 'message' => 'مسیر اجرای بستهٔ «'.$package->slug.'» ناامن یا خارج از قرارداد games/ است.' ];
			} elseif ( $is_runnable_candidate && defined( 'STP_PATH' ) && ! is_file( STP_PATH . (string) $package->base_path . ltrim( (string) $package->entry, '/' ) ) ) {
				$out['issues'][] = [ 'code' => 'package_entry_missing_'.$package->id, 'message' => 'فایل ورودی بستهٔ «'.$package->slug.'» روی دیسک پیدا نشد.' ];
			}
		}
		$lessons = $wpdb->get_results( "SELECT id, title, game_package_id, content_type FROM {$lessons_table} WHERE content_type = 'external' OR game_package_id > 0" ) ?: [];
		foreach ( $lessons as $lesson ) {
			$out['lessons_checked']++;
			$package_id = (int) $lesson->game_package_id;
			if ( $package_id < 1 || ! isset( $package_map[ $package_id ] ) ) {
				$out['issues'][] = [ 'code' => 'lesson_package_missing_'.$lesson->id, 'message' => 'درس #'.$lesson->id.' («'.$lesson->title.'») به بستهٔ موجود متصل نیست.' ];
				continue;
			}
			if ( (string) $lesson->content_type === 'external' && (string) $package_map[ $package_id ]->review_status !== STP_Game_Packages::RUNNABLE_STATUS ) {
				$out['issues'][] = [ 'code' => 'lesson_package_not_approved_'.$lesson->id, 'message' => 'درس #'.$lesson->id.' به بستهٔ «'.$package_map[ $package_id ]->slug.'» متصل است اما بسته تأیید نشده.' ];
			}
		}
		return $out;
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'دسترسی ندارید.' );
		$report = self::report();
		echo '<div class="wrap stp-admin" dir="rtl"><h1>🩺 سلامت پایلوت</h1>';
		echo '<p>این گزارش فقط برای مشاهده است و هیچ داده‌ای را تغییر نمی‌دهد. پیش از اجرای دورهٔ ۲۱ درسی در محیط آزمایشی از آن استفاده کنید.</p>';
		$color = $report['ok'] ? '#1b5e20' : '#b71c1c';
		$bg = $report['ok'] ? '#e8f5e9' : '#ffebee';
		echo '<div style="padding:14px 18px;background:'.$bg.';border-right:4px solid '.$color.';margin:16px 0"><strong style="color:'.$color.'">'.( $report['ok'] ? 'آمادهٔ بررسی پایلوت' : 'نیازمند اصلاح پیش از پایلوت' ).'</strong><br><span>نسخهٔ پایگاه داده: '.esc_html( $report['db_version'] ?: 'ثبت نشده' ).' — نسخهٔ مورد انتظار: '.esc_html( $report['expected_db_version'] ).'</span></div>';
		echo '<h2>شاخص‌های داده</h2><div style="display:flex;flex-wrap:wrap;gap:10px">';
		$labels = [ 'approved_games'=>'بازی تأییدشده', 'game_lessons'=>'درس متصل به بازی', 'unapproved_game_lessons'=>'درس بازیِ تأییدنشده', 'completed_sessions'=>'اجرای کامل ثبت‌شده', 'pending_reviews'=>'در انتظار بازبینی', 'pledges'=>'پیمان ثبت‌شده' ];
		foreach ( $labels as $key => $label ) echo '<div style="min-width:145px;padding:14px;background:#fff;border:1px solid #d9e2d8;border-radius:8px"><div style="font-size:12px;color:#667">'.esc_html( $label ).'</div><strong style="font-size:24px">'.esc_html( $report['counts'][$key] === null ? '—' : (string) $report['counts'][$key] ).'</strong></div>';
		echo '</div><h2>کنترل‌های سامانه</h2><table class="widefat striped"><thead><tr><th>مورد بررسی</th><th>وضعیت</th><th>توضیح</th></tr></thead><tbody>';
		$check_labels = [ 'stp_game_packages.table' => 'جدول بسته‌های بازی', 'stp_game_packages.slug' => 'شناسهٔ یکتای بسته‌های بازی', 'stp_game_pledges.table' => 'جدول پیمان‌ها', 'stp_lessons.content_type' => 'نوع محتوای درس', 'stp_lessons.game_package_id' => 'اتصال درس به بستهٔ بازی', 'stp_play_sessions.game_package_id' => 'اتصال اجرای بازی به بسته', 'stp_play_sessions.package_version' => 'نسخهٔ بسته در اجرای بازی', 'stp_play_sessions.uq_student_idem' => 'جلوگیری از ثبت اجرای تکراری' ];
		foreach ( $report['checks'] as $label => $check ) echo '<tr><td>'.esc_html( $check_labels[ $label ] ?? 'کنترل ساختار پایگاه داده' ).'</td><td style="color:'.( $check['ok'] ? '#1b5e20' : '#b71c1c' ).'">'.( $check['ok'] ? '✓ آماده' : '✕ ناقص' ).'</td><td>'.( $check['ok'] ? 'ساختار لازم وجود دارد.' : 'ساختار لازم پیدا نشد یا کامل نیست.' ).'</td></tr>';
		echo '</tbody></table><h2>یکپارچگی محتوای بازی</h2>';
		echo '<p>بسته‌های بازی بررسی‌شده: '.(int) $report['content']['packages_checked'].' — درس‌های بررسی‌شده: '.(int) $report['content']['lessons_checked'].' — خطاهای محتوایی: '.(int) count( $report['content']['issues'] ).'</p>';
		if ( $report['content']['issues'] ) { echo '<ul style="color:#b71c1c">'; foreach ( $report['content']['issues'] as $issue ) echo '<li>'.esc_html( $issue['message'] ).'</li>'; echo '</ul>'; } else echo '<p style="color:#1b5e20">✓ اتصال درس‌ها، بسته‌های بازی، شناسنامه‌های محتوا و فایل‌های ورودی معتبر است.</p>';
		if ( $report['issues'] ) {
				$issue_labels = [ 'no_approved_games' => 'هیچ بازی تأییدشده‌ای برای آزمون وجود ندارد.', 'no_game_lessons' => 'هیچ درسی به بازی خارجی تأییدشده متصل نیست.', 'unapproved_game_lessons' => 'یک یا چند درسِ بازی هنوز از بازبینیِ انسانی عبور نکرده‌اند؛ تا تأیید درس، دسترسی دانش‌آموز مسدود می‌ماند.' ];
				echo '<h2 style="color:#b71c1c">موارد نیازمند بررسی</h2><ul>';
				foreach ( $report['issues'] as $issue ) echo '<li>' . esc_html( $issue_labels[ $issue ] ?? ( 'یکی از کنترل‌های سامانه نیازمند بررسی است: ' . $issue ) ) . '</li>';
				echo '</ul>';
			}
		echo '<p style="color:#667">آخرین بررسی: '.esc_html( $report['generated_at'] ).'</p></div>';
	}
}
