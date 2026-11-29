<?php
/**
 * class-stp-app.php — پوسته‌ی اپلیکیشنِ سمت کاربر
 *
 * یک شورت‌کدِ واحد [stp_app] که یک اپِ تک‌صفحه‌ایِ نقش‌محور می‌سازد:
 * هدرِ برند + ناحیه‌ی صفحه + ناوبریِ پایین. هیچ کاربری (جز مدیرِ کل)
 * نیازی به ورود به wp-admin ندارد.
 *
 * @package ShajarehTayyebah
 * @since   3.0.0
 */

defined( 'ABSPATH' ) || exit;

class STP_App {

	public static function init(): void {
		add_shortcode( 'stp_app', [ __CLASS__, 'render' ] );
		add_action( 'admin_post_stp_role_request', [ __CLASS__, 'handle_role_request' ] );
		add_action( 'admin_post_stp_mentor_approve_parent', [ __CLASS__, 'handle_mentor_approve' ] );
		add_action( 'admin_post_stp_creator_new', [ __CLASS__, 'handle_creator_new' ] );
		add_action( 'admin_post_stp_mentor_new_session', [ __CLASS__, 'handle_mentor_session' ] );
		add_action( 'admin_post_stp_creator_add_lesson', [ __CLASS__, 'handle_add_lesson' ] );
		add_action( 'admin_post_stp_creator_save_lesson', [ __CLASS__, 'handle_save_lesson' ] );
		add_action( 'admin_post_stp_creator_save_game_builder', [ __CLASS__, 'handle_save_game_builder' ] );
		add_action( 'admin_post_stp_creator_save_branching_game', [ __CLASS__, 'handle_save_branching_game' ] );
		add_action( 'admin_post_stp_creator_save_lesson_engine', [ __CLASS__, 'handle_save_lesson_engine' ] );
		add_action( 'admin_post_stp_creator_save_plan', [ __CLASS__, 'handle_save_lesson_plan' ] );
		add_action( 'wp_ajax_stp_creator_set_cover', [ __CLASS__, 'ajax_set_cover' ] );
		add_action( 'wp_ajax_stp_upload_zip', [ __CLASS__, 'ajax_upload_zip' ] );
		add_action( 'admin_post_stp_creator_save_clues', [ __CLASS__, 'handle_save_clues' ] );
		add_action( 'admin_post_stp_creator_save_challenge', [ __CLASS__, 'handle_save_challenge' ] );
		add_action( 'admin_post_stp_creator_save_open_q', [ __CLASS__, 'handle_save_open_question' ] );
		add_action( 'admin_post_stp_creator_submit_lesson', [ __CLASS__, 'handle_submit_lesson_for_review' ] );
		add_action( 'admin_post_stp_validate_lesson_action', [ __CLASS__, 'handle_validate_lesson' ] );
		add_action( 'wp_ajax_stp_upload_media', [ __CLASS__, 'ajax_upload_media' ] );
		add_action( 'admin_post_stp_buy_lesson', [ __CLASS__, 'handle_buy_lesson' ] );
		add_action( 'admin_post_stp_buy_tree', [ __CLASS__, 'handle_buy_tree' ] );
		add_action( 'admin_post_stp_mentor_confirm_growth', [ __CLASS__, 'handle_mentor_confirm_growth' ] );
		add_action( 'admin_post_stp_save_report_settings', [ __CLASS__, 'handle_report_settings' ] );
		add_action( 'wp_ajax_stp_fruit', [ __CLASS__, 'ajax_fruit' ] );
		add_action( 'admin_post_stp_save_contacts', [ __CLASS__, 'handle_save_contacts' ] );
		add_action( 'admin_post_stp_save_sms_prefs', [ __CLASS__, 'handle_save_sms_prefs' ] );
		add_action( 'admin_post_stp_self_enroll', [ __CLASS__, 'handle_self_enroll' ] );
		add_action( 'admin_post_stp_rate_course', [ __CLASS__, 'handle_rate_course' ] );
		add_action( 'admin_post_stp_toggle_featured', [ __CLASS__, 'handle_toggle_featured' ] );
		add_action( 'admin_post_stp_consult_request', [ __CLASS__, 'handle_consult_request' ] );
		add_action( 'admin_post_stp_review_submission', [ __CLASS__, 'handle_review_submission' ] );
		add_action( 'admin_post_stp_game_package_upload', [ __CLASS__, 'handle_game_package_upload' ] );
		add_action( 'admin_post_stp_game_package_submit_review', [ __CLASS__, 'handle_game_package_submit_review' ] );
	}

	/** مربی: تأییدِ ارسالِ خلاقانه‌ی یکی از دانش‌آموزانِ خودش */
	public static function handle_review_submission(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_approve_attempt') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_review_submission');
		global $wpdb;
		$uid = get_current_user_id();
		$sub_id = intval( $_POST['sub_id'] ?? 0 );
		$sub = $wpdb->get_row( $wpdb->prepare(
			"SELECT s.student_id FROM {$wpdb->prefix}stp_challenge_submissions s WHERE s.id=%d", $sub_id ) );
		$owns = $sub && (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND coach_id=%d AND status='active'",
			(int)$sub->student_id, $uid ) );
		if ( $owns && class_exists('STP_Creative_DB') ) {
			STP_Creative_DB::approve_submission( $sub_id,
				! empty($_POST['special_badge']), ! empty($_POST['to_bank']),
				sanitize_textarea_field( wp_unslash($_POST['coach_note'] ?? '') ) );
			if ( class_exists('STP_Notify') ) {
				STP_Notify::push( (int)$sub->student_id, '✨ ارسالِ خلاقانه‌ات تأیید شد',
					'مربی ارسالِ تو را دید و تأیید کرد. آفرین!', 'success' );
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** والد: درخواستِ مشاوره از مربیِ فرزند */
	public static function handle_consult_request(): void {
		if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
		check_admin_referer('stp_consult_request');
		$uid = get_current_user_id();
		$student = intval( $_POST['student_id'] ?? 0 );
		$msg = sanitize_textarea_field( wp_unslash($_POST['message'] ?? '') );
		$back = wp_get_referer() ?: home_url('/');
		if ( $student && $msg && self::may_buy_for($uid,$student) && class_exists('STP_Consultations') ) {
			$result = STP_Consultations::request( $uid, $student, $msg );
			$back = add_query_arg( 'stp_consult', !empty($result['ok']) ? 'sent' : 'error', $back );
			if ( empty($result['ok']) && !empty($result['msg']) ) $back = add_query_arg( 'stp_consult_msg', rawurlencode($result['msg']), $back );
		} else {
			$back = add_query_arg( 'stp_consult', 'error', $back );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/** مدیر: برجسته/عادی‌کردنِ یک دوره */
	public static function handle_toggle_featured(): void {
		if ( ! current_user_can('manage_stp_users') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_toggle_featured');
		global $wpdb;
		$cid = intval($_POST['course_id'] ?? 0);
		if ( $cid ) {
			$cur = (int)$wpdb->get_var($wpdb->prepare("SELECT featured FROM {$wpdb->prefix}stp_courses WHERE id=%d",$cid));
			$wpdb->update( $wpdb->prefix.'stp_courses', ['featured'=>$cur?0:1], ['id'=>$cid] );
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** بازارِ باز: کاربر/والد خودش واردِ یک درختِ تازه می‌شود */
	public static function handle_self_enroll(): void {
		if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
		check_admin_referer('stp_self_enroll');
		$uid = get_current_user_id();
		$course_id = intval($_POST['course_id'] ?? 0);
		$child = intval($_POST['child'] ?? 0);
		$student = ( $child && self::may_buy_for($uid,$child) ) ? $child : $uid;
		global $wpdb;
		$c = $wpdb->get_row($wpdb->prepare("SELECT id,validation_status,listed,gender FROM {$wpdb->prefix}stp_courses WHERE id=%d",$course_id));
		if ( $c && $c->validation_status==='approved' && (int)$c->listed===1 ) {
			$gate = STP_Student_Profile::enrollment_gate( $student, (string) $c->gender );
			if ( empty( $gate['ok'] ) ) {
				set_transient( 'stp_buy_msg_'.$uid, [ 'ok' => false, 'code' => $gate['code'], 'msg' => self::profile_gate_message( $gate['code'] ) ], 60 );
				wp_safe_redirect( wp_get_referer() ?: home_url('/') );
				exit;
			}
			/* اصلاح: به‌جای insert مستقیم، از STP_DB_V2::enroll_student استفاده کن تا
			 * ردیف‌های stp_lesson_progress هم ساخته شوند — وگرنه درخت همیشه خالی می‌ماند. */
			if ( ! STP_DB_V2::get_enrollment( $student, $course_id ) ) {
				STP_DB_V2::enroll_student( $student, $course_id, 0 );
				set_transient('stp_buy_msg_'.$uid, ['ok'=>true,'msg'=>'به این درخت خوش آمدی! مسیرِ تازه‌ات آغاز شد. 🌳'], 60);
			} else {
				set_transient('stp_buy_msg_'.$uid, ['ok'=>true,'msg'=>'از قبل در این درخت بودی.'], 60);
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	private static function profile_gate_message( string $code ): string {
		$messages = [
			'birth_date_required' => 'برای دسترسی به این دوره، ابتدا تاریخ تولد دانش‌آموز را در پروفایل ثبت کنید.',
			'gender_required'     => 'برای دسترسی به این دوره، ابتدا جنسیت دانش‌آموز را در پروفایل تنظیم کنید.',
			'gender_mismatch'     => 'این دوره برای جنسیت انتخاب‌شده قابل ثبت‌نام نیست.',
		];
		return $messages[ $code ] ?? 'اطلاعات پروفایل برای ثبت‌نام کامل نیست.';
	}

	/** بازخوردِ بهره‌مند به دوره */
	public static function handle_rate_course(): void {
		if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
		check_admin_referer('stp_rate_course');
		$uid = get_current_user_id();
		$course_id = intval($_POST['course_id'] ?? 0);
		if ( $course_id && class_exists('STP_Market') && STP_Market::may_rate($course_id,$uid) ) {
			$role = self::primary_role_of($uid);
			$stars = intval($_POST['stars'] ?? 0);
			$comment = sanitize_textarea_field($_POST['comment'] ?? '');
			STP_Market::add_rating( $course_id, $uid, $role, $stars, $comment );
			global $wpdb;
			$owner = (int) $wpdb->get_var( $wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id) );
			$title = (string) $wpdb->get_var( $wpdb->prepare("SELECT title FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id) );
			if ( $owner && class_exists('STP_Notify') ) {
				$labels = ['student'=>'دانش‌آموز','parent'=>'والد','coach'=>'مربی'];
				STP_Notify::push( $owner, '💬 بازخورد تازه برای اثر تو', 'یک '.$labels[$role].' به «'.$title.'» بازخورد داد.', 'info', self::link('course_feedback').'&cid='.$course_id, false, 'rating_'.$course_id.'_'.$uid );
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	private static function primary_role_of( int $uid ): string {
		$u = get_userdata($uid); $roles = $u ? (array)$u->roles : [];
		if ( in_array('stp_coach',$roles,true) ) return 'coach';
		if ( in_array('stp_parent',$roles,true) ) return 'parent';
		return 'student';
	}

	/** مربی: ذخیره‌ی شماره‌ی دانش‌آموز + شماره و نسبتِ والد */
	public static function handle_save_contacts(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_room') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_contacts');
		$uid     = get_current_user_id();
		$student = intval( $_POST['student_id'] ?? 0 );
		global $wpdb;
		// دانش‌آموزِ همین مربی باشد
		$ok = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND coach_id=%d AND status='active'", $student, $uid ) );
		if ( $ok || current_user_can('manage_stp_users') ) {
			$sphone = preg_replace('/\D/', '', $_POST['student_phone'] ?? '');
			if ( $sphone !== '' ) update_user_meta( $student, 'stp_phone', $sphone );
			// والدین
			$pids = array_map('intval', (array)($_POST['parent_id'] ?? []));
			foreach ( $pids as $pid ) {
				$pphone = preg_replace('/\D/', '', $_POST['parent_phone'][$pid] ?? '');
				$prel   = sanitize_text_field( $_POST['parent_relation'][$pid] ?? '' );
				if ( $pphone !== '' ) update_user_meta( $pid, 'stp_phone', $pphone );
				if ( $prel !== '' ) $wpdb->update( $wpdb->prefix.'stp_relationships',
					[ 'relation'=>$prel ], [ 'parent_id'=>$pid, 'student_id'=>$student ] );
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** ذخیره‌ی ترجیحاتِ پیامک — مربی (کاربر/والد) یا مدیر (نقش‌های خدمت‌دهنده) */
	public static function handle_save_sms_prefs(): void {
		if ( ! is_user_logged_in() ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_sms_prefs');
		$scope = sanitize_key( $_POST['scope'] ?? '' );
		$events = array_map('sanitize_key', array_keys( (array)($_POST['ev'] ?? []) ));
		if ( $scope === 'admin' && current_user_can('manage_stp_users') ) {
			// رویدادهای نقش‌های خدمت‌دهنده (سراسری)
			$svc = ['share_received','content_approved','content_rejected','withdrawal_done','role_approved'];
			$global = get_option('stp_sms_events', []); if(!is_array($global)) $global=[];
			foreach ( $svc as $e ) $global[$e] = in_array($e,$events,true);
			update_option('stp_sms_events', $global);
		} elseif ( $scope === 'coach' && current_user_can('stp_manage_room') ) {
			$room_id = intval($_POST['room_id'] ?? 0);
			global $wpdb;
			$owns = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}stp_rooms WHERE id=%d AND coach_id=%d",$room_id,get_current_user_id()));
			if ( $room_id && ($owns || current_user_can('manage_stp_users')) ) {
				$usr = ['purchase','gift_received','growth_confirmed','payment_confirmed','session_created'];
				$rooms = get_option('stp_sms_events_room', []); if(!is_array($rooms)) $rooms=[];
				if ( ! isset($rooms[$room_id]) || ! is_array($rooms[$room_id]) ) $rooms[$room_id]=[];
				foreach ( $usr as $e ) $rooms[$room_id][$e] = in_array($e,$events,true);
				update_option('stp_sms_events_room', $rooms);
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** AJAX: وضعیتِ یک میوه را برمی‌گرداند تا لمس، آنی و بدونِ ریلود پاسخ دهد */
	public static function ajax_fruit(): void {
		if ( ! is_user_logged_in() ) wp_send_json_error( ['msg'=>'وارد نشده‌اید'] );
		check_ajax_referer( 'stp_fruit', 'nonce' );
		$uid       = get_current_user_id();
		$lesson_id = intval( $_POST['lesson_id'] ?? 0 );
		global $wpdb;
		$lesson = $lesson_id ? $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) ) : null;
		if ( ! $lesson ) wp_send_json_error( ['msg'=>'درس یافت نشد'] );

		// آدرسِ پایه = صفحه‌ی اپ (از POSTِ صفحه، سپس referer)، نه admin-ajax.php — وگرنه مقصد «۰» می‌شود
		$page = isset($_POST['page']) ? esc_url_raw( wp_unslash($_POST['page']) ) : '';
		$ref  = $page ?: wp_get_referer();
		$base = $ref ? remove_query_arg( ['stp_view','lesson','student'], $ref ) : home_url('/');

		// وضعیتِ این میوه برای این کاربر
		$fruits = STP_Roadmap::course_fruits_for_student( (int)$lesson->course_id, $uid );
		$state = 'locked'; $session_time = null;
		foreach ( $fruits as $f ) { if ( (int)($f['lesson_id']??0) === $lesson_id ) { $state = $f['state']; $session_time = $f['session_time'] ?? null; break; } }

		$owned = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress WHERE student_id=%d AND lesson_id=%d", $uid, $lesson_id ) );
		$price = (int) $lesson->price;

		// مرحله‌ی ۴: نمره‌گذاری‌شده → کارنامه‌ی کامل + لینکِ درسِ بعدی
		if ( $state === 'graded' ) {
			wp_send_json_success([ 'action'=>'navigate',
				'url'=> add_query_arg( ['stp_view'=>'report_card','lesson'=>$lesson_id], $base ) ]);
		}
		// مرحله‌ی ۲: بازی تمام شده، منتظرِ مربی و اعلامِ زمانِ کلاس
		if ( $state === 'pending_review' ) {
			wp_send_json_success([ 'action'=>'navigate',
				'url'=> add_query_arg( ['stp_view'=>'report_card','lesson'=>$lesson_id], $base ) ]);
		}
		// قفلِ ترتیبی → پیامِ آنی
		if ( $state === 'locked' ) {
			wp_send_json_success([ 'action'=>'message', 'icon'=>'🔒',
				'title'=>'هنوز نوبتِ این میوه نرسیده',
				'body'=>'برای رسیدن به این درس، اول درس‌های قبلی را کامل کن. رشد، قدم‌به‌قدم است. 🌱' ]);
		}
		// مرحله‌ی ۰: نوبت‌رسیده ولی قیمت‌دار و خریده‌نشده → پیام + دکمه‌ی فروشگاه
		if ( ! $owned && $price > 0 && $state === 'next' ) {
			wp_send_json_success([ 'action'=>'message', 'icon'=>'🍎',
				'title'=>'این میوه آماده‌ی چیدن است',
				'body'=>'برای باز کردنِ این درس‌نامه، آن را از فروشگاه تهیه کن. (قیمت: '.number_format_i18n($price).' اعتبار)',
				'shop_url'=> add_query_arg( ['stp_view'=>'shop'], $base ) ]);
		}
		// مرحله‌ی ۱: آماده/رایگان/خریده‌شده و بازی‌نشده → ورود به بازی
		wp_send_json_success([ 'action'=>'navigate',
			'url'=> add_query_arg( ['stp_view'=>'play','lesson'=>$lesson_id], $base ) ]);
	}

	/** مربی: ذخیره‌ی تنظیماتِ کارنامه‌ی یک کلاس/گروه */
	public static function handle_report_settings(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_room') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_report_settings');
		$uid = get_current_user_id();
		$room_id = intval( $_POST['room_id'] ?? 0 );
		global $wpdb;
		$owns = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_rooms WHERE id=%d AND coach_id=%d", $room_id, $uid ) );
		if ( $room_id && ($owns || current_user_can('manage_stp_users')) && class_exists('STP_Reflection_DB') ) {
			STP_Reflection_DB::save_class_settings( $room_id, [
				'touch'       => sanitize_key( $_POST['touch'] ?? 'report' ),
				'score_mode'  => sanitize_key( $_POST['score_mode'] ?? 'qualitative' ),
				'parent_sees' => sanitize_key( $_POST['parent_sees'] ?? 'yes' ),
			] );
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** مربی نتیجهٔ درس را فقط یک‌بار برای دانش‌آموز assigned تأیید می‌کند.
	 *  از 3.24 همهٔ منطق (مجوز object-level، state machine، تراکنش، exactly-once، پیام‌های متمایز)
	 *  در STP_Review_Service است؛ این تابع فقط نقطهٔ ورود admin-post را نگه می‌دارد. */
	public static function handle_mentor_confirm_growth(): void {
		STP_Review_Service::handle_post();
	}

	/** بررسیِ اینکه آیا پرداخت‌کننده مجاز است برای این کاربر بخرد */
	private static function may_buy_for( int $payer, int $student ): bool {
		if ( $payer === $student ) return true;
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND student_id=%d AND status='active'",
			$payer, $student ) );
	}

	public static function handle_buy_lesson(): void {
		if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
		check_admin_referer('stp_buy');
		$payer   = get_current_user_id();
		$lesson  = intval( $_POST['lesson_id'] ?? 0 );
		$student = intval( $_POST['student_id'] ?? 0 ) ?: $payer;
		if ( $lesson && self::may_buy_for($payer,$student) ) {
			$res = STP_Economy::purchase_lesson( $student, $lesson, $payer );
			set_transient( 'stp_buy_msg_'.$payer, $res, 30 );
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	public static function handle_buy_tree(): void {
		if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
		check_admin_referer('stp_buy');
		$payer   = get_current_user_id();
		$course  = intval( $_POST['course_id'] ?? 0 );
		$student = intval( $_POST['student_id'] ?? 0 ) ?: $payer;
		if ( $course && self::may_buy_for($payer,$student) ) {
			$res = STP_Economy::purchase_tree( $student, $course, $payer );
			set_transient( 'stp_buy_msg_'.$payer, $res, 30 );
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** بررسیِ مالکیتِ دوره (تولیدکننده فقط محتوای خودش، مدیر همه) */
	private static function owns_course( int $course_id ): bool {
        return class_exists('STP_Ownership') && STP_Ownership::can_manage_course( $course_id );
	}

	public static function handle_add_lesson(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_lesson_edit');
		$cid = intval( $_POST['course_id'] ?? 0 );
		$new_lid = 0;
		if ( $cid && self::owns_course($cid) && class_exists('STP_DB_V2') ) {
			global $wpdb;
			$next = 1 + (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COALESCE(MAX(lesson_number),0) FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d", $cid ) );
			$new_lid = STP_DB_V2::insert_lesson([
				'course_id'=>$cid, 'lesson_number'=>$next,
				'title'=>sanitize_text_field($_POST['title'] ?? ('درس '.$next)),
				'stage'=>sanitize_key($_POST['stage'] ?? 'awakening'),
			]);
		}
		$base = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		$base = remove_query_arg( ['stp_view','lid','cid'], $base );
		if ( $new_lid ) {
			wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$new_lid,'is_new'=>1], $base ) );
		} else {
			wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_course','cid'=>$cid], $base ) );
		}
		exit;
	}

	public static function handle_save_lesson(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_lesson_edit');
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		global $wpdb;
		$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
		if ( $lid && $cid && self::owns_course($cid) && class_exists('STP_DB_V2') ) {
			$price = max( 0, intval($_POST['price'] ?? 0) );
			$cap   = (int) (STP_Economy::settings()['price_cap'] ?? 0);
			if ( $cap > 0 && $price > $cap ) $price = $cap; // مهارِ سقفِ قیمت

			// تجزیه‌ی ابعاد: هر خط «کلید | برچسب | آیکون»
			$dims = [];
			$raw_dims = wp_unslash( $_POST['dimensions'] ?? '' );
			foreach ( preg_split('/\r?\n/', $raw_dims) as $line ) {
				$line = trim($line);
				if ( $line === '' ) continue;
				$parts = array_map('trim', explode('|', $line));
				$key = sanitize_key( $parts[0] ?? '' );
				if ( $key === '' ) continue;
				$dims[$key] = [
					'label' => sanitize_text_field( $parts[1] ?? $key ),
					'icon'  => sanitize_text_field( $parts[2] ?? '•' ),
				];
			}
			// این ابعاد را به فرهنگِ سراسری هم اضافه کن (تا یکدست بماند)
			if ( $dims && class_exists('STP_Reflection_DB') ) {
				$saved = get_option('stp_score_dimensions', []);
				if ( ! is_array($saved) ) $saved = [];
				foreach ( $dims as $k=>$meta ) $saved[$k] = $meta;
				update_option( 'stp_score_dimensions', $saved );
			}

			STP_DB_V2::update_lesson( $lid, [
				'title'        => sanitize_text_field( wp_unslash($_POST['title'] ?? '') ),
				'stage'        => sanitize_key($_POST['stage'] ?? 'awakening'),
				'price'        => $price,
				'content_html' => $_POST['content_html'] ?? '',
				'dimensions'   => wp_json_encode( $dims, JSON_UNESCAPED_UNICODE ),
			] );
			/* یافته‌ی بحرانیِ این دور: این مسیرِ ذخیره (ویزاردِ تولیدکننده) قبلاً
			 * وضعیتِ اعتبارسنجی را دست‌نخورده می‌گذاشت — یعنی یک درسِ approved
			 * می‌توانست بی‌سروصدا بازنویسی شود بدونِ بازگشت به صفِ ناظر. */
			STP_DB_V2::flag_lesson_edited( $lid );
		}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'saved'=>1], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/**
	 * ذخیره‌ی «سازنده‌ی بازی» — بدونِ نوشتنِ حتی یک خط کد، تولیدکننده مراحل
	 * را می‌سازد و اینجا به یک content_html خودکفا کامپایل می‌شود، دقیقاً با
	 * همان مکانیزمِ موجودِ srcdoc/ناظر/گیتِ اعتبارسنجی که برایِ HTMLِ دستی
	 * هم استفاده می‌شود — پس هیچ مسیرِ دیگری نیاز به تغییر ندارد.
	 */
	public static function handle_save_game_builder(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_lesson_edit');
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		global $wpdb;
		$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );

		if ( $lid && $cid && self::owns_course($cid) && class_exists('STP_DB_V2') ) {
			$active_revision = class_exists( 'STP_Content_Revisions' ) ? STP_Content_Revisions::get_active_revision( $lid ) : null;
			$stored_raw = $active_revision && '' !== (string) ( $active_revision->game_config ?? '' ) ? (string) $active_revision->game_config : (string) $wpdb->get_var( $wpdb->prepare( "SELECT game_config FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lid ) );
			$stored_game = json_decode( $stored_raw, true );
			if ( is_array( $stored_game ) && ( $stored_game['schema_version'] ?? '' ) === STP_Branching_Package::SCHEMA ) {
				$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url( '/' );
				wp_safe_redirect( add_query_arg( [ 'stp_view'=>'edit_lesson', 'lid'=>$lid, 'builder_error'=>'branching_editor_required' ], $back_url ) );
				exit;
			}
			$raw = wp_unslash( $_POST['game_config'] ?? '' );
			$steps = json_decode( $raw, true );
			// هر دو قرارداد قدیمی (آرایهٔ مستقیم) و بستهٔ کامل را به یک ورودی runtime نگاشت کن.
			if ( is_array( $steps ) && isset( $steps['steps'] ) && is_array( $steps['steps'] ) ) $steps = $steps['steps'];

			if ( is_array( $steps ) ) {
				// پاک‌سازیِ سطحِ اول برایِ جلوگیری از تزریقِ HTML/اسکریپتِ دلخواه در متن‌ها
				$clean_steps = self::sanitize_game_steps( $steps );
					$lesson = $wpdb->get_row( $wpdb->prepare("SELECT title, dimensions, game_config FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
				$dims = json_decode( (string) ($lesson->dimensions ?? ''), true ) ?: [];

				$config = [
					'title'      => $lesson->title ?? '',
					'dimensions' => is_array($dims) ? array_map( fn($d)=>$d['label'] ?? '', $dims ) : [],
					'lesson_id'  => $lid,
					'skill_id'   => 0,
					'steps'      => $clean_steps,
				];
						$existing_config = json_decode( (string) ( $lesson->game_config ?? '' ), true );
						$stored_config = $clean_steps;
						$has_water_garden = (bool) count( array_filter( $clean_steps, static fn( $step ) => ( $step['type'] ?? '' ) === 'water_garden' ) );
						$has_versioned_package = is_array( $existing_config ) && isset( $existing_config['schema_version'] ) && is_array( $existing_config['steps'] ?? null );
						if ( $has_versioned_package ) {
							$stored_config = $existing_config;
							$stored_config['steps'] = $clean_steps;
							if ( $has_water_garden ) $stored_config['schema_version'] = class_exists( 'STP_AI_Workshop' ) ? STP_AI_Workshop::SCHEMA_1_1 : 'stp-game-package-1.1';
							$config = array_merge( $stored_config, $config );
							$config['steps'] = $clean_steps;
						} elseif ( $has_water_garden ) {
							$stored_config = [ 'schema_version' => class_exists( 'STP_AI_Workshop' ) ? STP_AI_Workshop::SCHEMA_1_1 : 'stp-game-package-1.1', 'steps' => $clean_steps ];
							$config['schema_version'] = $stored_config['schema_version'];
						}
					$compiled = STP_DB_V2::compile_game_html( $config );

					STP_DB_V2::update_lesson( $lid, [
						'game_config'  => wp_json_encode( $stored_config, JSON_UNESCAPED_UNICODE ),
						'content_html' => $compiled,
					] );
					STP_DB_V2::flag_lesson_edited( $lid );
			}
		}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'saved'=>1], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/** Save an allowlisted v1.2 branching package as a new review revision. */
	public static function handle_save_branching_game(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'stp_manage_contents' ) ) {
			wp_send_json_error( [ 'code' => 'forbidden', 'message' => 'دسترسی ندارید.' ], 403 );
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'stp_lesson_edit' ) ) {
			wp_send_json_error( [ 'code' => 'nonce', 'message' => 'نشست ویرایش منقضی شده است؛ صفحه را تازه‌سازی کنید.' ], 403 );
		}
		$content_length = absint( $_SERVER['CONTENT_LENGTH'] ?? 0 );
		$post_max_raw = (string) ini_get( 'post_max_size' );
		$post_max_bytes = function_exists( 'wp_convert_hr_to_bytes' ) ? (int) wp_convert_hr_to_bytes( $post_max_raw ) : 0;
		if ( $content_length > 0 && $post_max_bytes > 0 && $content_length > $post_max_bytes ) {
			wp_send_json_error( [ 'code' => 'server_post_limit', 'message' => 'PHP درخواست را پیش از رسیدن به افزونه کوتاه کرده است؛ مقدار post_max_size باید دست‌کم ۵ MiB باشد.' ], 413 );
		}
		if ( $content_length > STP_Branching_Package::MAX_BYTES + 16384 ) {
			wp_send_json_error( [ 'code' => 'request_too_large', 'message' => 'حجم درخواست از سقف ۴ MiB به‌علاوهٔ سربار فرم بیشتر است.' ], 413 );
		}
		$raw = isset( $_POST['package_json'] ) ? wp_unslash( $_POST['package_json'] ) : '';
		if ( ! is_string( $raw ) || strlen( $raw ) > STP_Branching_Package::MAX_BYTES ) {
			wp_send_json_error( [ 'code' => 'payload_too_large', 'message' => 'حجم بسته از سقف ۴ MiB بیشتر است.' ], 413 );
		}
		$package = json_decode( $raw, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $package ) ) {
			wp_send_json_error( [ 'code' => 'invalid_json', 'message' => 'JSON بسته خوانده نمی‌شود؛ خطا: ' . json_last_error_msg() ], 400 );
		}
		$validation = STP_Branching_Package::validate( $package );
		if ( empty( $validation['ok'] ) ) {
			wp_send_json_error( $validation, 422 );
		}
		$clean = STP_Branching_Package::sanitize( $package );
		if ( ! $clean ) wp_send_json_error( [ 'code' => 'sanitize_failed', 'message' => 'پاک‌سازی امن بسته انجام نشد.' ], 422 );

		$lesson_id = absint( $_POST['lesson_id'] ?? 0 );
		global $wpdb;
		$lesson = $lesson_id ? $wpdb->get_row( $wpdb->prepare(
			"SELECT id, course_id, title, dimensions FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id
		) ) : null;
		if ( ! $lesson || ! self::owns_course( (int) $lesson->course_id ) || ! class_exists( 'STP_Content_Revisions' ) || ! class_exists( 'STP_DB_V2' ) ) {
			wp_send_json_error( [ 'code' => 'lesson_access', 'message' => 'درس پیدا نشد یا اجازهٔ ویرایش آن را ندارید.' ], 403 );
		}
		$dimensions = json_decode( (string) $lesson->dimensions, true );
		$dimension_labels = [];
		foreach ( is_array( $dimensions ) ? $dimensions : [] as $key => $dimension ) {
			$dimension_labels[ sanitize_key( (string) $key ) ] = is_array( $dimension ) ? (string) ( $dimension['label'] ?? $key ) : (string) $dimension;
		}
		$config = array_merge( $clean, [
			'title'      => (string) $clean['title_fa'],
			'dimensions' => $dimension_labels,
			'lesson_id'  => (int) $lesson->id,
			'skill_id'   => 0,
		] );
		$html = STP_DB_V2::compile_game_html( $config );
		$stored = wp_json_encode( $clean, JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $stored ) || strlen( $stored ) > STP_Branching_Package::MAX_BYTES ) {
			wp_send_json_error( [ 'code' => 'serialized_too_large', 'message' => 'حجم بستهٔ پاک‌شده از سقف ۴ MiB بیشتر است.' ], 413 );
		}
		if ( ! STP_Content_Revisions::save_lesson_engine_revision( (int) $lesson->id, $html, $stored, 'branching_package_1_2_saved' ) ) {
			wp_send_json_error( [ 'code' => 'revision_failed', 'message' => 'ساخت revision پیش‌نویس ناموفق بود؛ نسخهٔ قبلی دست‌نخورده ماند.' ], 500 );
		}
		wp_send_json_success( [
			'message' => 'بستهٔ شاخه‌ای به‌عنوان revision پیش‌نویس ذخیره شد و برای انتشار نیازمند بازبینی ناظر است.',
			'node_count' => (int) $validation['node_count'],
			'edge_count' => (int) $validation['edge_count'],
		] );
	}

	/** پاک‌سازیِ حداقلیِ مراحلِ بازی: فقط نوع‌های شناخته‌شده و فیلدهایِ متنیِ امن */
	/** ذخیرهٔ Lesson Engine فقط به‌صورت revision؛ هرگز مستقیماً content_html را mutate نمی‌کند. */
	public static function handle_save_lesson_engine(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_lesson_engine_edit');
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		global $wpdb;
		$lesson = $lid ? $wpdb->get_row( $wpdb->prepare("SELECT id, course_id, title FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lid) ) : null;
		if ( ! $lesson || ! self::owns_course( (int) $lesson->course_id ) || ! class_exists('STP_Content_Revisions') || ! class_exists('STP_DB_V2') ) wp_die('درس یا مالکیت آن معتبر نیست');
		$config = json_decode( wp_unslash( $_POST['lesson_engine_json'] ?? '' ), true );
		if ( ! is_array( $config ) ) wp_die('ساختار JSON موتور درس معتبر نیست');
		$config = self::sanitize_lesson_engine_config( $config );
		$config['id'] = 'stp-lesson-' . (int) $lesson->id;
		$config['title'] = $config['title'] ?? (string) $lesson->title;
		$config['lesson_id'] = (int) $lesson->id;
		$config['slides'] = isset( $config['slides'] ) && is_array( $config['slides'] ) ? array_values( $config['slides'] ) : [];
		if ( ! $config['slides'] ) wp_die('موتور درس حداقل به یک اسلاید نیاز دارد');
		$compiled = STP_DB_V2::compile_lesson_engine_html( $config );
		$stored = wp_json_encode( $config, JSON_UNESCAPED_UNICODE );
		if ( ! STP_Content_Revisions::save_lesson_engine_revision( (int) $lesson->id, $compiled, $stored, 'lesson_engine_saved' ) ) wp_die('ساخت revision موتور درس ناموفق بود');
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( [ 'stp_view'=>'edit_lesson', 'lid'=>$lid, 'saved'=>1, 'engine_saved'=>1 ], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/** پاک‌سازی محتوای ساختاریافته؛ HTML/JS آزاد از مسیر engine عبور نمی‌کند. */
	private static function sanitize_lesson_engine_config( array $value, int $depth = 0, string $parent_key = '' ): array {
		if ( $depth > 8 ) return [];
		$out = [];
		foreach ( $value as $k => $v ) {
			$k = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $k );
			if ( $k === '' ) continue;
			if ( is_array( $v ) ) $out[ $k ] = self::sanitize_lesson_engine_config( $v, $depth + 1, $k );
			elseif ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) $out[ $k ] = $v;
			else {
				$s = wp_strip_all_tags( (string) $v );
				if ( $parent_key === 'theme' && ! preg_match( '/^[#a-zA-Z0-9(),.%\s-]+$/', $s ) ) $s = '';
				$out[ $k ] = mb_substr( $s, 0, 20000 );
			}
		}
		return $out;
	}

		private static function sanitize_game_steps( array $steps ): array {
			$allowed_types = [ 'dialogue', 'choice', 'finder', 'verse_puzzle', 'reflection', 'quiz', 'match', 'water_garden' ];
			$text = static function( $value, int $limit = 3000 ): string { $clean = wp_strip_all_tags( (string) $value ); return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $limit, 'UTF-8' ) : substr( $clean, 0, $limit ); };
			$out = [];
			foreach ( $steps as $step ) {
				if ( ! is_array( $step ) || ! in_array( (string) ( $step['type'] ?? '' ), $allowed_types, true ) ) continue;
				$type = (string) $step['type'];
				$s = [ 'type' => $type ];
				foreach ( [ 'key' => 80, 'prompt' => 3000, 'background' => 1000, 'hint' => 1000, 'wrong_hint' => 1000, 'complete_feedback' => 1000, 'fixed' => 1000 ] as $key => $limit ) if ( isset( $step[ $key ] ) ) $s[ $key ] = $text( $step[ $key ], $limit );
				if ( isset( $step['min_words'] ) ) $s['min_words'] = max( 1, min( 100, (int) $step['min_words'] ) );
				if ( isset( $step['lines'] ) && is_array( $step['lines'] ) ) { $s['lines'] = []; foreach ( $step['lines'] as $line ) if ( is_array( $line ) ) $s['lines'][] = [ 'speaker' => $text( $line['speaker'] ?? '', 100 ), 'text' => $text( $line['text'] ?? '', 3000 ) ]; }
				if ( isset( $step['options'] ) && is_array( $step['options'] ) ) {
					$s['options'] = [];
					foreach ( $step['options'] as $option ) {
						if ( $type === 'verse_puzzle' && is_scalar( $option ) ) { $s['options'][] = $text( $option, 300 ); continue; }
						if ( ! is_array( $option ) ) continue;
						$item = [ 'label' => $text( $option['label'] ?? '', 500 ), 'feedback' => $text( $option['feedback'] ?? '', 1000 ) ];
						if ( isset( $option['correct'] ) ) $item['correct'] = (bool) $option['correct'];
						if ( isset( $option['id'] ) ) $item['id'] = sanitize_key( $option['id'] );
						$item['deltas'] = is_array( $option['deltas'] ?? null ) ? array_map( 'intval', $option['deltas'] ) : [];
						$s['options'][] = $item;
					}
				}
				if ( isset( $step['items'] ) && is_array( $step['items'] ) ) { $s['items'] = []; foreach ( $step['items'] as $item ) if ( is_array( $item ) ) $s['items'][] = [ 'emoji' => $text( $item['emoji'] ?? '•', 10 ), 'x' => max( 0, min( 100, (float) ( $item['x'] ?? 50 ) ) ), 'y' => max( 0, min( 100, (float) ( $item['y'] ?? 50 ) ) ), 'correct' => ! empty( $item['correct'] ) ]; }
				if ( isset( $step['fixed_parts'] ) && is_array( $step['fixed_parts'] ) ) $s['fixed_parts'] = array_map( static fn( $v ) => $text( $v, 300 ), array_slice( $step['fixed_parts'], 0, 40 ) );
				if ( isset( $step['blanks'] ) && is_array( $step['blanks'] ) ) { $s['blanks'] = []; foreach ( array_slice( $step['blanks'], 0, 20 ) as $blank ) if ( is_array( $blank ) ) $s['blanks'][] = [ 'answer' => $text( $blank['answer'] ?? '', 300 ) ]; }
				if ( isset( $step['pairs'] ) && is_array( $step['pairs'] ) ) { $s['pairs'] = []; foreach ( array_slice( $step['pairs'], 0, 20 ) as $pair ) if ( is_array( $pair ) ) $s['pairs'][] = [ 'left' => $text( $pair['left'] ?? '', 300 ), 'right' => $text( $pair['right'] ?? '', 300 ) ]; }
				if ( $type === 'water_garden' ) { $s['total_drops'] = max( 3, min( 8, (int) ( $step['total_drops'] ?? 5 ) ) ); $s['targets'] = []; foreach ( array_slice( (array) ( $step['targets'] ?? [] ), 0, 3 ) as $target ) if ( is_array( $target ) ) $s['targets'][] = [ 'key' => sanitize_key( $target['key'] ?? '' ), 'label' => $text( $target['label'] ?? '', 80 ), 'icon' => $text( $target['icon'] ?? '•', 8 ) ]; }
				$out[] = $s;
			}
			return $out;
		}


	/** ذخیره‌ی طرحِ درس (تولیدکننده) — قبلاً هیچ‌جا این ابزار وجود نداشت */
	public static function handle_save_lesson_plan(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		global $wpdb;
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
		if ( $lid && $cid && self::owns_course($cid) ) {
			$fields = ['learner_profile','goals','expected_output','emotional_map','probable_questions',
				'understanding_signals','real_world_bridge','between_session_task','approval_criteria',
				'prev_lesson_link','next_lesson_link','mother_ayah','moral_traps'];
			$data = [ 'lesson_id'=>$lid, 'created_by'=>get_current_user_id(), 'updated_at'=>current_time('mysql') ];
			foreach ( $fields as $f ) $data[$f] = sanitize_textarea_field( wp_unslash($_POST[$f] ?? '') );
			if ( class_exists('STP_Content_Revisions') ) {
				STP_Content_Revisions::save_lesson_plan( $lid, $data );
			} else {
				STP_DB_V2::save_lesson_plan( $lid, $data );
			}
		}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'saved'=>2], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/** سرنخ‌های تفکر (پیش‌تر فقط در wp-admin بود؛ حالا در دسترسِ تولیدکننده) */
	public static function handle_save_clues(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_clues_edit');
		global $wpdb;
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
		if ( $lid && $cid && self::owns_course($cid) && class_exists('STP_Reflection_DB') ) {
			$texts = (array) ( $_POST['clue_text'] ?? [] );
			$clues = [];
			foreach ( $texts as $t ) { $t = sanitize_textarea_field( wp_unslash($t) ); if ( $t !== '' ) $clues[] = ['text'=>$t,'type'=>'open']; }
				STP_Reflection_DB::save_clues( $lid, $clues );
				if ( class_exists('STP_Content_Revisions') ) STP_Content_Revisions::save_component_revision( $lid, 'clues_saved' );
		}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'saved'=>3], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/** چالشِ خلاقانه (پیش‌تر فقط در wp-admin بود؛ حالا در دسترسِ تولیدکننده) */
	public static function handle_save_challenge(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_challenge_edit');
		global $wpdb;
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
		if ( $lid && $cid && self::owns_course($cid) && class_exists('STP_Creative_DB') && trim((string)($_POST['title']??''))!=='' ) {
			STP_Creative_DB::save_challenge( $lid, [
				'id'          => intval($_POST['challenge_id'] ?? 0),
				'title'       => sanitize_text_field( wp_unslash($_POST['title'] ?? '') ),
				'description' => wp_kses_post( wp_unslash($_POST['description'] ?? '') ),
				'type'        => sanitize_text_field( $_POST['type'] ?? 'text' ),
					'real_world'  => ! empty($_POST['real_world']),
				] );
				if ( class_exists('STP_Content_Revisions') ) STP_Content_Revisions::save_component_revision( $lid, 'challenge_saved' );
		}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'saved'=>4], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/** سؤالِ باز (پیش‌تر فقط در wp-admin بود؛ حالا در دسترسِ تولیدکننده) */
	public static function handle_save_open_question(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_openq_edit');
		global $wpdb;
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
		if ( $lid && $cid && self::owns_course($cid) && class_exists('STP_Creative_DB') && trim((string)($_POST['question']??''))!=='' ) {
			STP_Creative_DB::save_open_question( $lid, [
				'id'            => intval($_POST['q_id'] ?? 0),
				'question'      => wp_kses_post( wp_unslash($_POST['question'] ?? '') ),
					'question_type' => $_POST['question_type'] ?? 'positive',
					'hint'          => wp_kses_post( wp_unslash($_POST['hint'] ?? '') ),
				] );
				if ( class_exists('STP_Content_Revisions') ) STP_Content_Revisions::save_component_revision( $lid, 'open_question_saved' );
		}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'saved'=>5], remove_query_arg(['stp_view','lid','saved'], $back_url) ) );
		exit;
	}

	/* ── هندلرهای بستهٔ بازی برای تولیدکننده ────────────────────── */
	public static function handle_game_package_upload(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_game_package_upload');
		global $wpdb;
		$uid = get_current_user_id();
		$title = sanitize_text_field( $_POST['title'] ?? '' );
		$slug = sanitize_text_field( $_POST['slug'] ?? '' );
		$version = sanitize_text_field( $_POST['version'] ?? '' );
		if ( empty($title) || empty($slug) || empty($version) ) wp_die('پر کردن همهٔ فیلدها الزامی است');
		if ( ! preg_match('/^[a-z0-9\-]+$/', $slug) ) wp_die('نام پوشه نامعتبر');
		if ( ! preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $version) ) wp_die('فرمت نسخه نامعتبر');
		$exists = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}stp_game_packages WHERE slug = %s",
			$slug
		) );
		if ( $exists ) wp_die('این نام پوشه قبلاً استفاده شده است');
		// آپلود فایل HTML
		if ( ! isset($_FILES['game_file']) || $_FILES['game_file']['error'] !== UPLOAD_ERR_OK ) wp_die('بارگذاری فایل HTML ضروری است');
		$html_file = $_FILES['game_file'];
		$ext = strtolower(pathinfo($html_file['name'], PATHINFO_EXTENSION));
		if ( ! in_array($ext, ['html','htm'], true) ) wp_die('فایل باید با پسوند .html یا .htm باشد');
		// ایجاد پوشه games/<slug>
		$games_root = STP_PATH . 'games/';
		if ( ! is_dir($games_root) && ! wp_mkdir_p($games_root) ) wp_die('پوشهٔ games ایجاد نشد');
		$package_dir = $games_root . $slug . '/';
		if ( ! is_dir($package_dir) && ! wp_mkdir_p($package_dir) ) wp_die('پوشهٔ بازی ایجاد نشد');
		$html_path = $package_dir . 'index.html';
		if ( ! move_uploaded_file($html_file['tmp_name'], $html_path) ) wp_die('خطا در ذخیرهٔ فایل بازی');
		// مانیفست پیش‌فرض
		$manifest = [
			'schema_version' => '1.3',
			'slug' => $slug,
			'title' => $title,
			'version' => $version,
			'locale' => 'fa',
			'direction' => 'rtl',
			'age_group' => '12-15',
			'source' => [ 'origin' => 'creator_upload', 'review_status' => 'draft', 'author_id' => $uid ],
			'entry' => 'index.html',
			'base_path' => 'games/' . $slug . '/',
			'runtime' => [ 'type' => 'static_html', 'server_side' => false, 'offline_capable' => false ],
			'steps' => [ [ 'key' => 'start', 'order' => 1, 'title' => 'شروع بازی', 'estimated_minutes' => 10 ] ],
			'dimensions' => [],
			'traits' => [],
			'events' => [],
			'review' => [ 'required' => true, 'max_score' => 100 ],
			'limits' => [ 'max_payload_bytes' => 102400, 'max_duration_sec' => 3600, 'max_events' => 50, 'max_decisions' => 30 ],
			'compliance' => [ 'sends_player_name' => false, 'sends_device_info' => false, 'sends_telemetry' => false, 'offline_capable' => false, 'parent_consent_required' => true ],
			'assets' => [ 'total_bytes' => filesize($html_path), 'external' => [] ],
			'content' => [ 'min_age' => 12, 'max_age' => 15, 'violence' => 'none', 'assets_license' => 'reviewed' ],
		];
		$manifest_json = wp_json_encode($manifest, JSON_UNESCAPED_UNICODE);
		$manifest_hash = hash('sha256', $manifest_json);
		$wpdb->insert(
			$wpdb->prefix . 'stp_game_packages',
			[
				'slug' => $slug,
				'title' => $title,
				'version' => $version,
				'locale' => $manifest['locale'],
				'direction' => $manifest['direction'],
				'age_group' => $manifest['age_group'],
				'source_origin' => $manifest['source']['origin'],
				'author_id' => $uid,
				'entry' => $manifest['entry'],
				'base_path' => $manifest['base_path'],
				'manifest' => $manifest_json,
				'manifest_hash' => $manifest_hash,
				'review_status' => 'draft',
				'created_at' => current_time('mysql'),
				'updated_at' => current_time('mysql'),
			]
		);
		$back_url = add_query_arg( ['stp_view'=>'game_packages','created'=>1], home_url('/') );
		wp_safe_redirect( $back_url );
		exit;
	}

	public static function handle_game_package_submit_review(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		$package_id = intval( $_POST['package_id'] ?? 0 );
		check_admin_referer('stp_game_package_submit_review_' . $package_id);
		global $wpdb;
		$uid = get_current_user_id();
		$owned = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}stp_game_packages WHERE id = %d AND author_id = %d",
			$package_id, $uid
		) );
		if ( ! $owned ) wp_die('شما مالک این بسته نیستید');
		$wpdb->update(
			$wpdb->prefix . 'stp_game_packages',
			[ 'review_status' => 'pending_review', 'updated_at' => current_time('mysql') ],
			[ 'id' => $package_id ]
		);
		$back_url = add_query_arg( ['stp_view'=>'game_packages','submitted'=>1], home_url('/') );
		wp_safe_redirect( $back_url );
		exit;
	}

	/** ارسالِ همین درس (نه کلِ دوره) برایِ تأییدِ ناظر */
	public static function handle_submit_lesson_for_review(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_submit_lesson');
		global $wpdb;
			$lid = intval( $_POST['lesson_id'] ?? 0 );
			$cid = (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) );
			if ( $lid && $cid && self::owns_course($cid) && class_exists('STP_Content_Revisions') ) {
				$active = STP_Content_Revisions::get_active_revision( $lid );
				if ( $active && (string) $active->game_config !== '' ) {
					$package = json_decode( (string) $active->game_config, true );
					if ( is_array( $package ) && isset( $package['schema_version'] ) && class_exists('STP_AI_Workshop') ) {
						$check = STP_AI_Workshop::validate_package( $package );
						if ( empty( $check['ok'] ) ) wp_die( esc_html( 'پیش از ارسال، خطای بسته را اصلاح کنید: ' . $check['message'] ) );
					}
				}
				STP_Content_Revisions::submit_for_review( $lid );
			}
		$back_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url('/');
		wp_safe_redirect( add_query_arg( ['stp_view'=>'edit_lesson','lid'=>$lid,'submitted'=>1], remove_query_arg(['stp_view','lid','submitted'], $back_url) ) );
		exit;
	}

	/** تصمیمِ ناظر روی یک درسِ تکی */
	public static function handle_validate_lesson(): void {
		if ( ! current_user_can('stp_validate_content') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_validate_lesson');
		global $wpdb;
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		$decision = sanitize_key( $_POST['decision'] ?? '' );
		$note = sanitize_textarea_field( wp_unslash($_POST['note'] ?? '') );
		$map = [ 'approve'=>'approved', 'reject'=>'rejected', 'needs_edit'=>'needs_edit' ];
		if ( in_array( $decision, [ 'reject', 'needs_edit' ], true ) && trim( $note ) === '' ) {
			wp_die( 'برای رد یا درخواست اصلاح، نوشتنِ یادداشت برای تولیدکننده الزامی است.' );
		}
				if ( $lid && isset($map[$decision]) ) {
					$revision = class_exists('STP_Content_Revisions') ? STP_Content_Revisions::get_active_revision( $lid ) : null;
					$transitioned = false;
					if ( $revision && class_exists('STP_Content_Revisions') && in_array( (string) $revision->state, [ 'pending', 'needs_reapproval' ], true ) ) {
						$transitioned = STP_Content_Revisions::transition( (int) $revision->id, $decision, $note );
					} elseif ( class_exists('STP_Content_Revisions') ) {
						// The lesson row may be pending while its latest snapshot is missing or already closed.
						// Snapshot the current stored lesson payload, then apply this explicit human decision.
						$pending_revision = STP_Content_Revisions::create_revision(
							$lid,
							[],
							'pending',
							$revision ? (int) $revision->id : 0
						);
						if ( ! is_wp_error( $pending_revision ) ) {
							$transitioned = STP_Content_Revisions::transition( (int) $pending_revision, $decision, $note );
						}
					} else {
						// Last-resort legacy path if the revision service is unavailable.
						$updated = $wpdb->update(
						$wpdb->prefix . 'stp_lessons',
						[
							'validation_status' => $map[$decision],
							'validator_note'    => $note,
							'validated_by'      => get_current_user_id(),
							'validated_at'      => current_time('mysql'),
						],
						[ 'id' => $lid, 'validation_status' => 'pending' ],
						[ '%s', '%s', '%d', '%s' ],
						[ '%d', '%s' ]
					);
					$transitioned = (int) $updated > 0;
					if ( $transitioned && class_exists('STP_Cache') ) STP_Cache::forget_lesson( $lid );
				}
				if ( $transitioned && class_exists('STP_Notify') ) {
				$row = $wpdb->get_row( $wpdb->prepare(
					"SELECT l.title, c.created_by FROM {$wpdb->prefix}stp_lessons l
					 JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id WHERE l.id=%d", $lid ) );
				if ( $row && $row->created_by ) {
					$labels = ['approved'=>'✅ تأیید شد','rejected'=>'رد شد','needs_edit'=>'✍️ نیازِ به اصلاح دارد'];
					STP_Notify::push( (int)$row->created_by, 'نتیجه‌ی بازبینیِ درس',
						'درسِ «'.$row->title.'» '.($labels[$map[$decision]]??'').($note?' — '.$note:''), 'info' );
				}
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** آپلودِ عکس/صوت با کنترلِ حجم — برمی‌گرداند URL */
	public static function ajax_upload_media(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_send_json_error('دسترسی ندارید');
		check_ajax_referer('stp_upload_media','nonce');
		if ( empty($_FILES['file']) ) wp_send_json_error('فایلی ارسال نشد');

		$file = $_FILES['file'];
		$max  = 20 * 1024 * 1024; // ۲۰ مگابایت (برای ویدیوهای کوتاه؛ فایلِ سنگین‌تر را جای دیگر میزبانی کن)
		if ( $file['size'] > $max ) wp_send_json_error('حجمِ فایل بیش از ۲۰ مگابایت است');
		$allowed = ['jpg','jpeg','png','gif','webp','mp3','m4a','ogg','wav','mp4','webm'];
		$ext = strtolower( pathinfo($file['name'], PATHINFO_EXTENSION) );
		if ( ! in_array($ext,$allowed,true) ) wp_send_json_error('فقط عکس، صوت، و ویدیوی کوتاه مجاز است');

		require_once ABSPATH.'wp-admin/includes/file.php';
		require_once ABSPATH.'wp-admin/includes/media.php';
		require_once ABSPATH.'wp-admin/includes/image.php';
		$id = media_handle_upload('file', 0);
		if ( is_wp_error($id) ) wp_send_json_error('آپلود ناموفق بود');
		$type = in_array($ext,['jpg','jpeg','png','gif','webp'],true) ? 'image'
			  : ( in_array($ext,['mp4','webm'],true) ? 'video' : 'audio' );
		$url = wp_get_attachment_url($id);
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		if ( $lid ) self::log_lesson_media( $lid, $url, $file['name'], $type );
		wp_send_json_success([ 'url' => $url, 'type' => $type ]);
	}

	/** ثبتِ یک آپلود در تاریخچه‌ی رسانه‌ی درس */
	private static function log_lesson_media( int $lesson_id, string $url, string $filename, string $type ): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix.'stp_lesson_media', [
			'lesson_id'=>$lesson_id, 'url'=>$url, 'filename'=>sanitize_file_name($filename),
			'media_type'=>$type, 'uploaded_by'=>get_current_user_id(), 'created_at'=>current_time('mysql'),
		] );
	}

	/**
	 * آپلودِ یک فایلِ ZIP شاملِ HTML + رسانه‌های جانبی (عکس/صوت/ویدیو/CSS/JS).
	 * افزونه خودش: (۱) هر فایلِ رسانه/کد را در کتابخانه‌ی رسانه‌ی وردپرس آپلود می‌کند،
	 * (۲) اولین فایلِ .html را پیدا می‌کند، (۳) ارجاعاتِ نسبی (src="..."، href="...")
	 * را با آدرسِ نهاییِ آپلودشده جایگزین می‌کند، و نتیجه را برمی‌گرداند.
	 */
	public static function ajax_upload_zip(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_send_json_error('دسترسی ندارید');
		check_ajax_referer('stp_upload_media','nonce');
		if ( empty($_FILES['file']) ) wp_send_json_error('فایلی ارسال نشد');
		if ( ! class_exists('ZipArchive') ) wp_send_json_error('پشتیبانیِ ZIP روی این سرور فعال نیست؛ فایل‌ها را جداگانه آپلود کن.');

		global $wpdb;
		$lid = intval( $_POST['lesson_id'] ?? 0 );
		$cid = $lid ? (int) $wpdb->get_var( $wpdb->prepare("SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) ) : 0;
		if ( ! $lid || ! $cid || ! self::owns_course($cid) ) wp_send_json_error('درسِ نامعتبر');

		$file = $_FILES['file'];
		$max  = 40 * 1024 * 1024; // ۴۰ مگابایت برای بسته‌ی کامل
		if ( $file['size'] > $max ) wp_send_json_error('حجمِ بسته بیش از ۴۰ مگابایت است');
		if ( strtolower(pathinfo($file['name'],PATHINFO_EXTENSION)) !== 'zip' ) wp_send_json_error('فقط فایلِ ZIP مجاز است');

		$zip = new ZipArchive();
		if ( $zip->open( $file['tmp_name'] ) !== true ) wp_send_json_error('بازکردنِ ZIP ناموفق بود');

		/* پوشه‌ی اختصاصیِ همین درس — تا فایل‌ها کنارِ هم و با نامِ اصلی بمانند
		   (نه در کتابخانه‌ی پراکنده‌ی رسانه‌ی وردپرس با نامِ تصادفی) */
		$upload_dir = wp_upload_dir();
		$lesson_dir_rel = 'stp-lessons/' . $lid;
		$lesson_dir_abs = trailingslashit($upload_dir['basedir']) . $lesson_dir_rel;
		$lesson_dir_url = trailingslashit($upload_dir['baseurl']) . $lesson_dir_rel;
		if ( ! wp_mkdir_p( $lesson_dir_abs ) ) wp_send_json_error('ساختِ پوشه‌ی درس ناموفق بود');

		$asset_exts = ['jpg','jpeg','png','gif','webp','mp3','m4a','ogg','wav','mp4','webm','css','js'];
		$url_map = []; // basename => آدرسِ نهایی
		$html_content = null; $html_name = null;
		$meta_json = null; // اطلاعاتِ طرحِ‌درس/سرنخ/چالش/سؤال/ابعاد از فایلِ lesson.json (اگر بود)

		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex($i);
			if ( substr($name,-1) === '/' ) continue; // پوشه
			$base = basename($name);
			if ( $base === '' || $base[0] === '.' ) continue; // فایل‌های مخفی/سیستمی (مثلِ __MACOSX)
			$ext = strtolower( pathinfo($base, PATHINFO_EXTENSION) );

			if ( $ext === 'html' || $ext === 'htm' ) {
				if ( $html_content === null ) { // اولین HTML را بردار (طبقِ توافق)
					$html_content = $zip->getFromIndex($i);
					$html_name = $base;
				}
				continue;
			}
			if ( $ext === 'json' ) {
				// فایلِ متادیتا: طرحِ‌درس/سرنخ/چالش/سؤالِ باز/ابعاد (نامِ فایل مهم نیست)
				$raw = $zip->getFromIndex($i);
				$parsed = json_decode( (string)$raw, true );
				if ( is_array($parsed) ) $meta_json = $parsed;
				continue;
			}
			if ( ! in_array($ext,$asset_exts,true) ) continue; // فایلِ ناشناخته را رد کن

			$content = $zip->getFromIndex($i);
			if ( $content === false ) continue;
			$safe_name = sanitize_file_name($base);
			file_put_contents( trailingslashit($lesson_dir_abs) . $safe_name, $content );
			$url = trailingslashit($lesson_dir_url) . $safe_name;
			$url_map[ $base ] = $url;
			$type = in_array($ext,['jpg','jpeg','png','gif','webp'],true) ? 'image'
				  : ( in_array($ext,['mp4','webm'],true) ? 'video'
				  : ( in_array($ext,['css','js'],true) ? 'code' : 'audio' ) );
			self::log_lesson_media( $lid, $url, $base, $type );
		}
		$zip->close();

		if ( $html_content === null ) {
			wp_send_json_error('هیچ فایلِ HTML ای در بسته پیدا نشد.');
		}

		// ── اگر lesson.json داشت، طرحِ‌درس/سرنخ/چالش/سؤال/ابعاد را خودکار ذخیره کن ──
		$meta_saved = [];
		$dims_from_json = null;
		if ( $meta_json ) {
			if ( ! empty($meta_json['dimensions']) && is_array($meta_json['dimensions']) ) {
				$dims_from_json = $meta_json['dimensions']; // بعداً همراهِ content_html ذخیره می‌شود
				$meta_saved[] = 'ابعادِ سنجش';
			}
			if ( ! empty($meta_json['lesson_plan']) && is_array($meta_json['lesson_plan']) ) {
				$pf = ['learner_profile','goals','expected_output','emotional_map','probable_questions',
					'understanding_signals','real_world_bridge','between_session_task','approval_criteria',
					'prev_lesson_link','next_lesson_link','mother_ayah','moral_traps'];
				$pdata = [ 'lesson_id'=>$lid, 'created_by'=>get_current_user_id(), 'updated_at'=>current_time('mysql') ];
				foreach ( $pf as $f ) $pdata[$f] = sanitize_textarea_field( (string)($meta_json['lesson_plan'][$f] ?? '') );
				$pexists = (int) $wpdb->get_var( $wpdb->prepare("SELECT id FROM {$wpdb->prefix}stp_lesson_plans WHERE lesson_id=%d",$lid) );
				if ( $pexists ) $wpdb->update( $wpdb->prefix.'stp_lesson_plans', $pdata, ['id'=>$pexists] );
				else            $wpdb->insert( $wpdb->prefix.'stp_lesson_plans', $pdata );
				$meta_saved[] = 'طرحِ درس';
			}
			if ( ! empty($meta_json['clues']) && is_array($meta_json['clues']) && class_exists('STP_Reflection_DB') ) {
				$clues = [];
				foreach ( $meta_json['clues'] as $ct ) { $ct = sanitize_textarea_field((string)$ct); if($ct!=='') $clues[] = ['text'=>$ct,'type'=>'open']; }
				if ( $clues ) { STP_Reflection_DB::save_clues( $lid, $clues ); $meta_saved[] = 'سرنخ‌های تفکر'; }
			}
			if ( ! empty($meta_json['challenge']) && is_array($meta_json['challenge']) && class_exists('STP_Creative_DB') && ! empty($meta_json['challenge']['title']) ) {
				STP_Creative_DB::save_challenge( $lid, [
					'id'          => 0,
					'title'       => sanitize_text_field( (string)$meta_json['challenge']['title'] ),
					'description' => wp_kses_post( (string)($meta_json['challenge']['description'] ?? '') ),
					'type'        => sanitize_text_field( (string)($meta_json['challenge']['type'] ?? 'text') ),
					'real_world'  => ! empty($meta_json['challenge']['real_world']),
				] );
				$meta_saved[] = 'چالشِ خلاقانه';
			}
			if ( ! empty($meta_json['open_question']) && is_array($meta_json['open_question']) && class_exists('STP_Creative_DB') && ! empty($meta_json['open_question']['question']) ) {
				STP_Creative_DB::save_open_question( $lid, [
					'id'            => 0,
					'question'      => wp_kses_post( (string)$meta_json['open_question']['question'] ),
					'question_type' => (string)($meta_json['open_question']['question_type'] ?? 'positive'),
					'hint'          => wp_kses_post( (string)($meta_json['open_question']['hint'] ?? '') ),
				] );
				$meta_saved[] = 'سؤالِ باز';
			}
		}

		/* ── بازنویسیِ ارجاعات (سه لایه‌ای، برای مقاومتِ واقعی) ──────────
		   لایه‌ی ۱: ارجاعاتِ مستقیم و کاملِ src="..."/href="..." — جایگزینیِ
		   امن، چون کلِ ارجاع همین‌جاست و جای دیگری دوباره ساخته نمی‌شود.
		   لایه‌ی ۲: خیلی از درس‌نامه‌ها مسیر را در جاوااسکریپت با یک پیشوندِ
		   ثابت پیش از یک متغیر می‌سازند (مثلِ `assets/x/audio/${file}`).
		   اگر اینجا فقط نامِ فایل را با URLِ کامل جایگزین کنیم، پیشوند رویش
		   دوباره اضافه و لینک خراب می‌شود — پس به‌جایش خودِ «پیشوندِ پیش از
		   ${...}» را با آدرسِ پایه جایگزین می‌کنیم تا متغیر دست‌نخورده بماند.
		   لایه‌ی ۳: <base href> به پوشه‌ی همین درس، برایِ هر ارجاعِ سادهٔ
		   نسبیِ باقی‌مانده که لایه‌های بالا نگرفتند. */
		$rewritten = $html_content;

		// لایه‌ی ۱: src="..."/href="..." مستقیم
		foreach ( $url_map as $base => $url ) {
			$rewritten = preg_replace(
				'/((?:src|href)\s*=\s*["\'])(?:[^"\']*\/)?' . preg_quote($base,'/') . '(["\'])/i',
				'$1' . str_replace('$','\$', esc_url_raw($url)) . '$2',
				$rewritten
			);
		}

		// لایه‌ی ۲: پیشوندِ مسیر پیش از ${...} در تمپلیت‌لیترالِ جاوااسکریپت
		$lesson_dir_url_esc = str_replace('$','\$', esc_url_raw( trailingslashit($lesson_dir_url) ) );
		$rewritten = preg_replace(
			'/`(?:[\w.\-]+\/)+(?=\$\{)/',
			'`' . $lesson_dir_url_esc,
			$rewritten
		);

		// لایه‌ی ۳: <base href> برایِ هر ارجاعِ سادهٔ باقی‌مانده
		$base_tag = '<base href="' . esc_url( trailingslashit($lesson_dir_url) ) . '">';
		if ( stripos($rewritten, '<head>') !== false ) {
			$rewritten = preg_replace( '/<head>/i', '<head>' . $base_tag, $rewritten, 1 );
		} else {
			$rewritten = $base_tag . $rewritten;
		}

		self::log_lesson_media( $lid, '', $html_name ?: 'content.html', 'html' );

		wp_send_json_success([
			'content_html' => $rewritten,
			'assets_count' => count($url_map),
			'html_name'    => $html_name,
			'dimensions'   => $dims_from_json,
			'meta_saved'   => $meta_saved,
		]);
	}

	/** ذخیره‌ی تصویرِ جلدِ دوره (پس از آپلود) */
	public static function ajax_set_cover(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_send_json_error('دسترسی ندارید');
		check_ajax_referer('stp_upload_media','nonce');
		$cid = intval( $_POST['course_id'] ?? 0 );
		$url = esc_url_raw( wp_unslash( $_POST['cover_url'] ?? '' ) );
		if ( ! $cid || ! self::owns_course($cid) || ! $url ) wp_send_json_error('نامعتبر');
		global $wpdb;
		$wpdb->update( $wpdb->prefix.'stp_courses', ['cover_image'=>$url], ['id'=>$cid] );
		wp_send_json_success();
	}

	/** تولیدکننده: ساختِ پیش‌نویسِ دوره از داخلِ اپ */
	public static function handle_creator_new(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_contents') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_creator_new');
		$title = sanitize_text_field( $_POST['title'] ?? '' );

		/* شکاف #۴ در مسیر فرانت‌اند: preflightهای قابل‌اقدام باید ریدایرکت با
		 * پیام فارسی بدهند، نه صفحهٔ مرگ. سه مورد نخست پیش از هر نوشتن بررسی
		 * می‌شوند، پس هیچ رکورد نیمه‌ساخته‌ای باقی نمی‌گذارند. */
		if ( $title === '' ) {
			self::creator_redirect( 'empty_title' );
		}
		if ( ! class_exists('STP_DB_V2') ) {
			if ( defined('WP_DEBUG') && WP_DEBUG ) error_log( 'STP creator_new: STP_DB_V2 در دسترس نیست.' );
			self::creator_redirect( 'db_unavailable' );
		}
		$uid = get_current_user_id();
		if ( $uid <= 0 ) {
			self::creator_redirect( 'session_invalid' );
		}

		/* توکن یک‌بارمصرف **پیش از** insert بررسی و مصرف می‌شود. اگر پس از
		 * insert بررسی شود، دوبارکلیک دو دوره می‌سازد و بعد توکن را رد می‌کند. */
		$idem_error = self::idem_verify( 'creator_new' );
		if ( $idem_error !== '' ) {
			self::creator_redirect( $idem_error );
		}

		$course_id = STP_DB_V2::insert_course([
				'title'      => $title,
				'age_group'  => sanitize_text_field( $_POST['age_group'] ?? '10-12' ),
				'created_by' => $uid,
		]);
		if ( ! $course_id ) {
			if ( defined('WP_DEBUG') && WP_DEBUG ) error_log( 'STP creator_new: insert_course ناموفق بود.' );
			self::creator_redirect( 'create_failed' );
		}
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'stp_courses', [ 'created_by' => $uid ], [ 'id' => (int) $course_id ], [ '%d' ], [ '%d' ] );
		update_user_meta( $uid, 'stp_last_created_course_id', (int) $course_id );
		wp_safe_redirect( self::app_url( [ 'stp_view' => 'edit_course', 'cid' => (int) $course_id, 'created' => 1 ] ) );
		exit;
	}

	/** مربی: ساختِ جلسه‌ی کلاس از داخلِ اپ (اتاق در صورت نبود ساخته می‌شود) */
	public static function handle_mentor_session(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_manage_room') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_mentor_session');
		$uid       = get_current_user_id();
		$course_id = intval( $_POST['course_id'] ?? 0 );
		$lesson_id = intval( $_POST['lesson_id'] ?? 0 );
		$title     = sanitize_text_field( $_POST['title'] ?? '' );
		$when      = sanitize_text_field( $_POST['scheduled_at'] ?? '' );
		if ( $course_id && $lesson_id && $title !== '' && class_exists('STP_Room_DB') ) {
			global $wpdb;
			$lesson_belongs = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons WHERE id=%d AND course_id=%d", $lesson_id, $course_id
			) );
			if ( ! $lesson_belongs ) wp_die('درس انتخاب‌شده به این دوره تعلق ندارد.', 400);
			// اتاقِ این مربی برای این دوره را بیاب یا بساز
			$room_id = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}stp_rooms WHERE course_id=%d AND coach_id=%d LIMIT 1", $course_id, $uid
			) );
			if ( ! $room_id ) {
				$course = class_exists('STP_DB_V2') ? STP_DB_V2::get_course($course_id) : null;
				$res = STP_Room_DB::create_room([
					'course_id' => $course_id,
					'coach_id'  => $uid,
					'name'      => $course ? $course->title : 'کلاس',
					'age_group' => $course->age_group ?? '10-12',
					'gender'    => 'mixed',
				]);
				$room_id = is_wp_error($res) ? 0 : (int) $res;
			}
			if ( $room_id ) {
				STP_Room_DB::create_session([
					'room_id'      => $room_id,
					'course_id'    => $course_id,
					'lesson_id'    => $lesson_id,
					'title'        => $title,
					'scheduled_at' => $when ?: current_time('mysql'),
				]);
				// اعلان به دانش‌آموزانِ این دوره
				if ( class_exists('STP_Notify') ) {
					$students = $wpdb->get_col( $wpdb->prepare(
						"SELECT DISTINCT student_id FROM {$wpdb->prefix}stp_enrollments WHERE course_id=%d AND coach_id=%d AND status='active'",
						$course_id, $uid ) );
					foreach ( (array)$students as $sid ) {
						STP_Notify::push( (int)$sid, '🎥 کلاسِ تازه',
							'جلسه‌ی «'.$title.'» دربارهٔ درسِ انتخاب‌شده برایت ساخته شد.', 'info', '', STP_Notify::sms_on('session_created', $room_id) );
					}
				}
			}
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** مربی رابطه‌ی والد↔فرزند را برای دانش‌آموزِ خودش تأیید می‌کند */
	public static function handle_mentor_approve(): void {
		if ( ! is_user_logged_in() || ! current_user_can('stp_link_family') ) wp_die('دسترسی ندارید');
		check_admin_referer('stp_mentor_approve');
		$parent_uid = intval( $_POST['parent_uid'] ?? 0 );
		// فقط اگر این والد واقعاً درخواستی برای دانش‌آموزِ این مربی دارد
		$valid = STP_Role_Requests::pending_parent_for_coach( get_current_user_id() );
		$allowed = false;
		foreach ( $valid as $v ) { if ( $v['uid'] === $parent_uid ) { $allowed = true; break; } }
		if ( $allowed ) {
			if ( sanitize_key($_POST['decision'] ?? '') === 'approve' ) STP_Role_Requests::approve( $parent_uid );
			else STP_Role_Requests::reject( $parent_uid );
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/** نقشِ اصلیِ کاربر (به ترتیبِ اولویت) */
	private static function primary_role(): string {
		$r = (array) wp_get_current_user()->roles;
		foreach ( ['stp_admin','stp_coach','stp_creator','stp_validator','stp_parent','stp_student'] as $role ) {
			if ( in_array( $role, $r, true ) ) return $role;
		}
		return in_array('administrator',$r,true) ? 'stp_admin' : 'stp_student';
	}

	/** تب‌های ناوبری برای هر نقش: [view, icon, label] */
	private static function nav_for( string $role ): array {
		$nav = [
			'stp_student' => [
				['home','🌳','خانه'], ['wallet','💎','کیف‌پول'],
				['sessions','🎥','کلاس‌ها'], ['more','☰','بیشتر'],
			],
			'stp_parent' => [
				['home','👨‍👩‍👧','فرزندم'], ['wallet','💎','کیف‌پول'],
				['more','☰','بیشتر'],
			],
				'stp_coach' => [
					['coach_tools','🏠','خانه مربی'], ['students','👨‍🎓','دانش‌آموزان'], ['lessons','📋','طرح‌درس‌ها'],
					['enroll_student','➕','ثبت‌نام'], ['classes','🎥','کلاس'], ['coach_settings','⚙️','تنظیمات'], ['wallet','💎','درآمد'], ['more','☰','بیشتر'],
			],
			'stp_creator' => [
				['workshop','🏭','تولید'], ['notifications','🔔','اعلان‌ها'], ['wallet','💎','درآمد'], ['more','☰','بیشتر'],
			],
			'stp_validator' => [
				['queue','🛡️','بازبینی'], ['wallet','💎','درآمد'], ['notifications','🔔','اعلان‌ها'], ['messages','💬','پیام‌ها'], ['more','☰','بیشتر'],
			],
			'stp_admin' => [
				['home','🌳','نمای کل'], ['admin','⚙️','مدیریت'], ['more','☰','بیشتر'],
			],
		];
		return $nav[ $role ] ?? $nav['stp_student'];
	}

	public static function render(): string {
		wp_enqueue_style('stp-base');
		if ( ! is_user_logged_in() ) {
			return '<div class="stp-app"><div class="stp-app-body" style="text-align:center;padding:40px">'
				. '<div style="font-size:40px">🌳</div><h3>به شجره طیبه خوش آمدید</h3>'
				. '<p>برای ورود به مسیرِ رشد، ابتدا وارد شوید.</p>'
				. '<a class="stp-c-btn" href="'.esc_url(wp_login_url(get_permalink())).'">ورود / ثبت‌نام</a></div></div>';
		}

		$user = wp_get_current_user();
		$role = self::primary_role();
		$nav  = self::nav_for( $role );
		$view = isset($_GET['stp_view']) ? sanitize_key($_GET['stp_view']) : $nav[0][0];

		// اطمینان از معتبربودنِ view برای این نقش
		$valid = array_map( fn($n)=>$n[0], $nav );
		if ( ! in_array($view, $valid, true) && ! in_array($view, ['report','notifications','edit_course','edit_lesson','shop','play','report_card','session','market','course_page','course_feedback','consult_chat','consult_meeting'], true) ) {
			$view = $nav[0][0];
		}

		// نمای پخشِ درس‌نامه: تمام‌صفحه اما درونِ اپ (بدونِ نوار و منو)
		if ( $view === 'play' ) {
			ob_start();
			self::play_screen( $user->ID );
			self::styles();
			return ob_get_clean();
		}

		// کارنامه‌ی درس‌نامه: تمام‌صفحه درونِ اپ
		if ( $view === 'report_card' ) {
			ob_start();
			self::report_card_screen( $user, $role );
			self::styles();
			return ob_get_clean();
		}

		// جلسه‌ی زنده: تمام‌صفحه درونِ اپ (اگر مدیر اجازه داده)
		if ( $view === 'session' && get_option('stp_join_in_app','1') === '1' ) {
			ob_start();
			$back = esc_url( remove_query_arg( ['stp_view','token'] ) );
			echo '<div class="stp-play-full" dir="rtl">';
			echo '<div class="stp-play-bar"><a href="'.$back.'" class="stp-play-back">→ بازگشت</a>'
			   . '<span class="stp-play-title">🎥 کلاسِ زنده</span></div>';
			echo '<div class="stp-session-stage">' . do_shortcode('[stp_join_session]') . '</div>';
			echo '</div>';
			self::styles();
			return ob_get_clean();
		}

		ob_start();
		?>
		<div class="stp-app" dir="rtl">

			<!-- هدر -->
			<header class="stp-app-head">
				<div class="stp-app-brand">🌳 شجره طیبه</div>
				<div class="stp-app-tools">
					<a class="stp-app-icon" href="<?php echo esc_url( self::link('notifications') ); ?>" title="اعلان‌ها">🔔</a>
					<a class="stp-app-icon" href="<?php echo esc_url( wp_logout_url( home_url('/') ) ); ?>" title="خروج">🚪</a>
				</div>
			</header>

			<!-- بدنه -->
			<main class="stp-app-body">
				<?php self::screen( $view, $role, $user ); ?>
			</main>

			<!-- ناوبریِ پایین -->
			<nav class="stp-app-nav">
				<?php foreach ( $nav as $item ):
					list($v,$ic,$lbl) = $item;
					$active = ($v === $view) ? 'active' : ''; ?>
					<a class="stp-nav-item <?php echo $active; ?>" href="<?php echo esc_url( self::link($v) ); ?>">
						<span class="ic"><?php echo $ic; ?></span>
						<span class="lb"><?php echo esc_html($lbl); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
		self::styles();
		return ob_get_clean();
	}

    public static function app_url( array $args = [] ): string {
        $pages = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 1, 's' => '[stp_app', 'fields' => 'ids' ] );
        // در نسخه‌های قدیمی ممکن است صفحهٔ مستقلِ اپ ساخته نشده باشد؛
        // صفحهٔ داشبورد دانش‌آموز مقصد امنی است چون shortcode قدیمی اکنون
        // viewهای play و report_card را به همین اپ واگذار می‌کند.
        if ( $pages ) {
            $url = get_permalink( (int) $pages[0] );
        } else {
            $student_page_id = (int) get_option( 'stp_student_page_id', 0 );
            $url = $student_page_id ? get_permalink( $student_page_id ) : home_url( '/' );
        }
        $args = array_merge( [ 'stp_view' => 'workshop' ], $args );
        return esc_url_raw( add_query_arg( $args, $url ) );
    }

    /* ────────────────────────────────────────────────────────────────
     * Idempotency فرم‌های تولیدکننده در فرانت‌اند (شکاف #۴).
     *
     * مسیر پیشخوان (STP_Course_Factory) از کامیت eaa9328 توکن یک‌بارمصرف
     * دارد؛ مسیر فرانت‌اند نداشت. پیامدِ واقعی: جدول stp_courses فقط
     * UNIQUE KEY روی slug دارد و insert_course پسوند -۲/-۳ می‌سازد، پس دو
     * ارسال پیاپی دو ردیف دورهٔ مستقل با عنوان یکسان تولید می‌کند.
     *
     * توکن در user meta نگه‌داری می‌شود (نه transient) — چون transient روی
     * هاست‌های دارای object cache خارجی می‌تواند پیش از موعد ناپدید شود.
     * ──────────────────────────────────────────────────────────────── */

    /** مدت اعتبار توکن فرم (ثانیه) — تب رهاشده پس از این مدت بی‌اعتبار می‌شود. */
    private const IDEM_TTL = 3600;

    /** کلید user meta برای یک action مشخص (کاربر از سشن گرفته می‌شود). */
    private static function idem_key( string $action ): string {
        return 'stp_app_idem_' . $action;
    }

    /** ساخت و ذخیرهٔ توکن تازه. در رندر فرم صدا زده می‌شود. */
    private static function idem_issue( string $action ): string {
        $token = wp_generate_password( 32, false );
        update_user_meta( get_current_user_id(), self::idem_key( $action ), [
            'token'      => $token,
            'created_at' => time(),
        ] );
        return $token;
    }

    /**
     * بررسی و مصرف توکن. در هندلر صدا زده می‌شود.
     *
     * @return string '' در صورت موفقیت؛ در غیر این صورت کد خطا.
     */
    private static function idem_verify( string $action ): string {
        $posted = sanitize_text_field( wp_unslash( $_POST['stp_idem'] ?? '' ) );
        if ( $posted === '' ) return 'token_missing';

        $stored = get_user_meta( get_current_user_id(), self::idem_key( $action ), true );
        if ( ! is_array( $stored ) || empty( $stored['token'] ) || empty( $stored['created_at'] ) ) {
            return 'token_invalid';
        }

        // مقایسهٔ زمان‌ثابت تا نشت اطلاعات از طریق زمان‌سنجی رخ ندهد.
        if ( ! hash_equals( (string) $stored['token'], $posted ) ) return 'token_invalid';

        if ( time() - (int) $stored['created_at'] > self::IDEM_TTL ) {
            delete_user_meta( get_current_user_id(), self::idem_key( $action ) );
            return 'token_expired';
        }

        // مصرف یک‌باره: پیش از انجام عملیات حذف می‌شود تا ارسال هم‌زمان هم رد شود.
        delete_user_meta( get_current_user_id(), self::idem_key( $action ) );
        return '';
    }

    /** پیام فارسی قابل‌اقدام برای کد خطای فرم تولیدکننده. */
    private static function creator_message( string $reason ): string {
        $messages = [
            'token_missing'    => 'توکن این فرم پیدا نشد؛ لطفاً صفحه را دوباره بارگذاری کنید.',
            'token_invalid'    => 'این درخواست نامعتبر است؛ لطفاً صفحه را دوباره بارگذاری کنید.',
            'token_expired'    => 'این فرم منقضی شده است (بیش از یک ساعت). لطفاً صفحه را دوباره بارگذاری کنید و از نو ارسال کنید.',
            'duplicate_submit' => 'این پیش‌نویس همین حالا ساخته شد؛ برای جلوگیری از رکورد تکراری، ارسال دوباره انجام نشد. فهرست «محتوای من» را ببینید.',
            'empty_title'      => 'عنوان پیش‌نویس الزامی است؛ یک عنوان بنویسید و دوباره ارسال کنید.',
            'db_unavailable'   => 'ماژول دیتابیس افزونه بارگذاری نشده است؛ این خطا نیازمند بررسی مدیر سایت است.',
            'session_invalid'  => 'نشست شما معتبر نیست؛ لطفاً یک بار خارج و دوباره وارد شوید.',
            'create_failed'    => 'ساخت پیش‌نویس ناموفق بود و هیچ تغییری ثبت نشد. لطفاً دوباره تلاش کنید؛ اگر تکرار شد با مدیر سایت تماس بگیرید.',
        ];
        return $messages[ $reason ] ?? 'درخواست انجام نشد.';
    }

    /**
     * ذخیرهٔ پیام یک‌بارمصرف برای نمایش پس از ریدایرکت.
     *
     * چرا transient و نه query param؟ مسیر فرانت‌اند از قبل همین الگو را برای
     * پیام‌های پس از ریدایرکت پذیرفته است (stp_buy_msg_*) و app_url() صفحه را
     * بدون کوئری‌های تشخیصی می‌سازد؛ پیام خطا هم نباید قابل‌بازپخش در URL باشد.
     */
    private static function creator_flash( int $uid, bool $ok, string $message ): void {
        set_transient( 'stp_creator_msg_' . $uid, [ 'ok' => $ok, 'msg' => $message ], 60 );
    }

    /** ریدایرکت به مسیر تولید با پیام وضعیت. هرگز wp_die نمی‌زنیم. */
    private static function creator_redirect( string $reason = '', bool $ok = false, array $args = [] ): void {
        $uid = get_current_user_id();
        if ( $uid > 0 && $reason !== '' ) {
            self::creator_flash( $uid, $ok, self::creator_message( $reason ) );
        }
        wp_safe_redirect( self::app_url( $args ) );
        exit;
    }

	private static function link( string $view ): string {
        return self::app_url( [ 'stp_view' => $view ] );
	}

	/* ── مسیریابیِ صفحات ─────────────────────────────────────────── */
	private static function screen( string $view, string $role, $user ): void {
		switch ( $view ) {
			case 'home':
				if ( $role === 'stp_parent' )      echo do_shortcode('[stp_parent_dashboard]');
				elseif ( $role === 'stp_admin' )   self::admin_overview();
				else                               echo do_shortcode('[stp_student_dashboard]');
				break;
			case 'wallet':    echo do_shortcode('[stp_wallet]'); break;
			case 'shop':      self::shop_screen( $user->ID ); break;
			case 'market':    self::market_screen( $user->ID ); break;
			case 'course_page': self::course_page_screen( $user ); break;
			case 'course_feedback': self::course_feedback_screen( $user->ID ); break;
			case 'sessions':  echo do_shortcode('[stp_my_sessions]'); break;
			case 'students':  self::coach_students( $user->ID ); break;
			case 'lessons':   self::coach_lessons(); break;
			case 'enroll_student': self::coach_enroll_screen( $user->ID ); break;
			case 'classes':   self::coach_classes( $user->ID ); break;
			case 'coach_tools': self::coach_tools( $user->ID ); break;
			case 'coach_settings': self::coach_report_settings( $user->ID ); break;
			case 'workshop':  self::creator_workshop( $user->ID ); break;
			case 'game_packages': self::creator_game_packages( $user->ID ); break;
			case 'edit_course': self::edit_course_screen(); break;
			case 'edit_lesson': self::edit_lesson_screen(); break;
			case 'queue':     self::validator_queue(); break;
			case 'admin':     self::admin_links(); break;
			case 'report':    self::report_screen(); break;
			case 'notifications': self::notifications_screen( $user->ID ); break;
			case 'messages': STP_Validator_Messages::screen( $user->ID ); break;
			case 'consult_chat': STP_Consultations::chat_screen( absint($_GET['consult_id'] ?? 0) ); break;
			case 'consult_meeting': STP_Consultations::meeting_screen( absint($_GET['consult_id'] ?? 0) ); break;
			case 'more':      self::more_screen( $role, $user ); break;
			default:
				if ( in_array( $role, ['stp_student','stp_parent'], true ) ) {
					echo '<a class="stp-c-card stp-discover-card" href="'.esc_url(self::link('market')).'" style="display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit;background:linear-gradient(135deg,#fffdf0,#f1faed);border-color:#e4d28a">'
						. '<span style="font-size:30px">🏛️</span><span><strong>کشفِ درخت‌های تازه</strong><br><small style="font-weight:400;color:var(--stp-muted)">دوره‌های تولیدکنندگانِ دیگر را ببین و مسیرِ تازه‌ای شروع کن ←</small></span></a>';
				}
				echo do_shortcode('[stp_student_dashboard]');
		}
	}

	/* ── صفحه‌ی «بیشتر» (پروفایل + پیشنهادِ نقش + گزارش + خروج) ────── */
	private static function more_screen( string $role, $user ): void {
		$labels = [
			'stp_student'=>'دانش‌آموز','stp_parent'=>'والد','stp_coach'=>'مربی',
			'stp_creator'=>'تولیدکننده','stp_validator'=>'ناظر','stp_admin'=>'مدیر',
		];
		$req = get_user_meta( $user->ID, 'stp_role_request', true );
		?>
			<div class="stp-c-card" style="text-align:center">
				<div style="font-size:40px">👤</div>
				<h3 style="margin:6px 0 2px"><?php echo esc_html($user->display_name); ?></h3>
				<span class="stp-c-pill"><?php echo esc_html($labels[$role] ?? 'کاربر'); ?></span>
			</div>

			<?php if ( $role === 'stp_parent' && isset($_GET['stp_consult']) ): ?>
				<div class="stp-c-card" style="background:<?php echo $_GET['stp_consult']==='sent' ? '#edf8ef' : '#fff3f0'; ?>;color:#333">
					<?php echo $_GET['stp_consult']==='sent' ? '✅ درخواست مشاوره ثبت شد و برای مربی ارسال گردید.' : '⚠️ درخواست ثبت نشد؛ لطفاً متن درخواست و ارتباط فرزند با مربی را بررسی کنید.'; ?>
					<?php if ( !empty($_GET['stp_consult_msg']) ) echo '<br><small>'.esc_html(rawurldecode(sanitize_text_field(wp_unslash($_GET['stp_consult_msg'])))).'</small>'; ?>
				</div>
			<?php endif; ?>

		<?php if ( $role === 'stp_coach' ): ?>
			<?php $manifesto_meta = get_user_meta( $user->ID, 'stp_manifesto_agreed', true ); ?>
			<a class="stp-c-card" href="<?php echo esc_url( admin_url('admin.php?page=stp-manifesto') ); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
				<span style="font-size:22px">📜</span>
				<span>منشورِ اخلاقِ مربی‌گری<br>
				<small style="font-weight:400;color:var(--stp-muted)">
					<?php echo ( is_array($manifesto_meta) && ! empty($manifesto_meta['agreed_at']) )
						? 'تأییدشده در: '.esc_html(date_i18n('j F Y — H:i', strtotime($manifesto_meta['agreed_at'])))
						: 'هنوز تأیید نشده'; ?>
				</small></span>
			</a>
		<?php endif; ?>

		<?php if ( $role === 'stp_creator' ): ?>
			<?php /* COACH-015 — پیش‌تر تنها نقشی که در این صفحه هیچ کارتی نداشت تولیدکننده بود،
			 * در حالی که مربی/دانش‌آموز/والد/ناظر هرکدام کارت داشتند. تولیدکننده مسیر
			 * جایگزین داشت (تبِ «تولید» و سایدبار stp-factory) پس مسدود نبود، اما بی‌تقارن بود.
			 * لینک عمداً self::link() است نه admin_url('admin.php?page=stp-factory'):
			 * (۱) تولیدکننده را درونِ اپ نگه می‌دارد، هم‌شکل با تبِ ناوبری خط ۱۱۲۲؛
			 * (۲) الگوی شکستهٔ COACH-005 (پلِ فرانت‌اند به پیشخوان) را تکرار نمی‌کند؛
			 * (۳) هیچ capability تازه‌ای لازم ندارد، پس ۴۰۳ نمی‌دهد. */ ?>
			<a class="stp-c-card" href="<?php echo esc_url(self::link('workshop')); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
				<span style="font-size:22px">🏭</span>
				<span>کارخانهٔ تولید محتوا<br>
				<small style="font-weight:400;color:var(--stp-muted)">درس‌نامه بساز، بازی‌ها را کامل کن و اثرت را برای نظارت بفرست</small></span>
			</a>
		<?php endif; ?>

		<?php if ( in_array($role, ['stp_student','stp_parent'], true) ): ?>
			<a class="stp-c-card" href="<?php echo esc_url(self::link('market')); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
				<span style="font-size:22px">🏛️</span><span>کشفِ درخت‌های تازه<br><small style="font-weight:400;color:var(--stp-muted)">دوره‌های تولیدکنندگانِ دیگر را ببین و مسیرِ تازه‌ای شروع کن</small></span>
			</a>
		<?php endif; ?>

		<?php if ( $role === 'stp_student' ): ?>
			<a class="stp-c-card" href="<?php echo esc_url(self::link('shop')); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
				<span style="font-size:22px">🛒</span><span>خریدِ درسِ بعدیِ درختِ من<br><small style="font-weight:400;color:var(--stp-muted)">میوه‌ی قفل‌شده‌ی همین درختی که در آن هستی را باز کن</small></span>
			</a>
				<div class="stp-c-card">
					<h4 style="margin:0 0 8px;color:var(--stp-green-dd)">💬 درخواستِ مشاوره با مربی</h4>
					<p style="font-size:12px;color:var(--stp-muted);margin:0 0 8px">پس از ارسال، در گفتگو دربارهٔ مبلغ و زمان به توافق می‌رسید؛ اعتبار فقط پس از پذیرش هر دو نفر و تأیید ناظر کسر می‌شود.</p>
				<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
					<?php wp_nonce_field('stp_consult_request'); ?>
					<input type="hidden" name="action" value="stp_consult_request">
					<input type="hidden" name="student_id" value="<?php echo (int)$user->ID; ?>">
					<textarea name="message" rows="3" required placeholder="سؤال یا موضوعت را برای مربی بنویس..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:10px;margin-bottom:8px"></textarea>
					<button class="stp-c-btn" style="font-size:13px">ارسالِ درخواست به مربی</button>
					</form>
				</div>
				<?php STP_Consultations::student_box( $user->ID ); ?>
			<?php endif; ?>

		<?php if ( $role === 'stp_parent' ):
			global $wpdb;
			$kids = $wpdb->get_results( $wpdb->prepare(
				"SELECT r.student_id, u.display_name FROM {$wpdb->prefix}stp_relationships r
				 JOIN {$wpdb->users} u ON u.ID=r.student_id WHERE r.parent_id=%d AND r.status='active'", $user->ID ) ) ?: [];
			foreach ( $kids as $k ): ?>
				<a class="stp-c-card" href="<?php echo esc_url(self::link('shop').'&child='.(int)$k->student_id); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
					<span style="font-size:22px">🛒</span><span>خریدِ درس‌نامه برای <?php echo esc_html($k->display_name); ?></span>
				</a>
				<div class="stp-c-card">
					<h4 style="margin:0 0 8px;color:var(--stp-green-dd)">💬 درخواستِ مشاوره با مربیِ <?php echo esc_html($k->display_name); ?></h4>
						<p style="font-size:12px;color:var(--stp-muted);margin:0 0 8px">در گفتگو مبلغ و زمان را با مربی توافق می‌کنید؛ اعتبار تنها پس از پذیرش هر دو طرف و تأیید ناظر کسر می‌شود.</p>
					<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
						<?php wp_nonce_field('stp_consult_request'); ?>
						<input type="hidden" name="action" value="stp_consult_request">
						<input type="hidden" name="student_id" value="<?php echo (int)$k->student_id; ?>">
						<textarea name="message" rows="3" required placeholder="موضوعِ مشاوره یا سؤالت را برای مربی بنویس..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:10px;margin-bottom:8px"></textarea>
						<button class="stp-c-btn" style="font-size:13px">ارسالِ درخواست به مربی</button>
					</form>
				</div>
				<?php endforeach;
				STP_Consultations::parent_box( $user->ID );
			endif; ?>

		<?php if ( $role === 'stp_student' ): ?>
			<div class="stp-c-card">
				<h4 style="margin:0 0 8px;color:var(--stp-green-dd)">🎭 می‌خواهی نقشِ دیگری داشته باشی؟</h4>
				<?php if ( is_array($req) && ($req['status'] ?? '')==='pending' ): ?>
					<p style="color:#8a6100;background:var(--stp-gold-l);border-radius:8px;padding:10px 12px;font-size:13px">
						⏳ درخواستِ نقشِ «<?php echo esc_html($labels[$req['role']] ?? $req['role']); ?>» ثبت شده و در انتظارِ تأیید است.
					</p>
				<?php else: ?>
					<p style="font-size:12.5px;color:var(--stp-muted);margin:0 0 10px">نقشِ موردنظرت را انتخاب کن؛ پس از تأییدِ مدیر یا مربی فعال می‌شود.</p>
					<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
						<?php wp_nonce_field('stp_role_request'); ?>
						<input type="hidden" name="action" value="stp_role_request">
						<select name="role" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">
							<option value="">— انتخابِ نقش —</option>
							<option value="stp_parent">👨‍👩‍👧 والد (می‌خواهم رشدِ فرزندم را همراهی کنم)</option>
							<option value="stp_creator">✍️ تولیدکننده (می‌خواهم درس‌نامه بسازم)</option>
							<option value="stp_coach">🧑‍🏫 مربی (می‌خواهم راهبرِ رشد باشم)</option>
							<option value="stp_validator">🛡️ ناظر (می‌خواهم صحتِ دینی را بررسی کنم)</option>
						</select>
						<input type="text" name="child_login" placeholder="(برای والد) نام‌کاربریِ فرزند" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">
						<input type="text" name="note" placeholder="توضیحِ کوتاه (اختیاری)" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">
						<button class="stp-c-btn">ثبتِ درخواست</button>
					</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( in_array($role, ['stp_student','stp_parent','stp_coach'], true) ): ?>
		<a class="stp-c-card" href="<?php echo esc_url(self::link('report')); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
			<span style="font-size:22px">🚨</span><span>گزارشِ رفتارِ نامناسب</span>
		</a>
		<?php endif; ?>
		<?php if ( $role === 'stp_validator' ): ?>
		<a class="stp-c-card" href="<?php echo esc_url(self::link('messages')); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit"><span style="font-size:22px">💬</span><span>پیام‌ها با تولیدکنندگان</span></a>
		<?php endif; ?>
		<a class="stp-c-card" href="<?php echo esc_url(self::link('notifications')); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
			<span style="font-size:22px">🔔</span><span>اعلان‌های من</span>
		</a>
		<?php if ( current_user_can('manage_options') ): ?>
			<a class="stp-c-card" href="<?php echo admin_url('admin.php?page=stp-dashboard'); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">
				<span style="font-size:22px">⚙️</span><span>پنل مدیریت (wp-admin)</span>
			</a>
		<?php endif; ?>
		<a class="stp-c-card" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:#c0392b">
			<span style="font-size:22px">🚪</span><span>خروج</span>
		</a>
		<?php
	}

	/* ── صفحه‌ی گزارش تخلف (داخلِ اپ، نه شناور) ──────────────────── */
	private static function report_screen(): void {
		?>
		<div class="stp-c-card">
			<h3 style="margin:0 0 6px;color:#c0392b">🚨 گزارشِ تخلف</h3>
			<p style="font-size:13px;color:var(--stp-muted)">هر رفتارِ نامناسب از مربیان یا اعضا را گزارش بده. سکوت در برابرِ آسیب به کودکان جایز نیست.</p>
			<div id="stp-report-box">
				<select id="stp-report-type" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">
					<option value="inappropriate_content">محتوای نامناسب</option>
					<option value="inappropriate_behavior">رفتارِ نامناسب</option>
					<option value="privacy_violation">نگرانیِ ایمنی/حریمِ خصوصی</option>
					<option value="other">سایر</option>
				</select>
				<textarea id="stp-report-text" rows="4" placeholder="توضیح دهید..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px"></textarea>
				<button class="stp-c-btn" onclick="stpSendReport()">ارسالِ گزارش</button>
				<p id="stp-report-msg" style="margin-top:8px;font-size:13px"></p>
			</div>
		</div>
		<script>
		function stpSendReport(){
			var fd=new FormData();
			fd.append('action','stp_submit_report');
			fd.append('nonce','<?php echo wp_create_nonce('stp_report_nonce'); ?>');
			fd.append('type',document.getElementById('stp-report-type').value);
			fd.append('message',document.getElementById('stp-report-text').value);
			fetch('<?php echo admin_url('admin-ajax.php'); ?>',{method:'POST',body:fd,credentials:'same-origin'})
			.then(r=>r.json()).then(d=>{
				document.getElementById('stp-report-msg').textContent = d.success ? 'گزارشِ شما ثبت شد. متشکریم.' : 'خطا در ارسال.';
				if(d.success) document.getElementById('stp-report-box').style.opacity=.5;
			});
		}
		</script>
		<?php
	}

	private static function notifications_screen( int $uid ): void {
		$notifs = get_user_meta( $uid, 'stp_notifications', true ) ?: [];
		$unread = count( array_filter( (array)$notifs, static function( $n ){ return empty( $n['read'] ); } ) );
		echo '<div class="stp-c-card"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><h3 style="margin:0 0 10px">🔔 اعلان‌های من</h3>'
			. ( $unread ? '<span style="font-size:12px;color:#8a6100;background:#fff4cc;border-radius:99px;padding:4px 9px">'.number_format_i18n($unread).' خوانده‌نشده</span>' : '' ) . '</div>';
		if ( $notifs ) {
			foreach ( $notifs as $n ) {
				$type = sanitize_key( $n['type'] ?? 'info' );
				$colors = [ 'success'=>'#287d3c', 'warning'=>'#a66a00', 'error'=>'#b23c17', 'info'=>'#326b9b' ];
				$color = $colors[$type] ?? $colors['info'];
				$time = ! empty($n['time']) ? wp_date('Y/m/d H:i', (int)$n['time']) : '';
				$content = '<strong style="font-size:13.5px;color:'.esc_attr($color).'">'.esc_html($n['title'] ?? '').'</strong>'
					. '<p style="margin:3px 0 0;font-size:12.5px;color:var(--stp-muted)">'.esc_html($n['message'] ?? '').'</p>'
					. ( $time ? '<small style="display:block;margin-top:5px;color:#999">'.esc_html($time).'</small>' : '' );
				if ( ! empty($n['link']) ) $content = '<a href="'.esc_url($n['link']).'" style="text-decoration:none;color:inherit;display:block">'.$content.'</a>';
				echo '<div style="padding:10px 0;border-bottom:1px solid var(--stp-line);'.(empty($n['read'])?'background:#fffdf0;border-radius:8px;padding-right:8px;padding-left:8px':'').'">'.$content.'</div>';
			}
		} else {
			echo '<p style="color:var(--stp-muted)">اعلانی نداری.</p>';
		}
		echo '</div>';
		update_user_meta( $uid, 'stp_notifications', array_map( function($n){ $n['read']=true; return $n; }, $notifs ) );
	}

	/* ── نماهای نقش‌ها (فرانت‌اند) ───────────────────────────────── */
	private static function coach_students( int $uid ): void {
		global $wpdb;
		if ( class_exists('STP_Consultations') ) STP_Consultations::coach_box( $uid );

		// درخواست‌های والدینِ مرتبط با دانش‌آموزانِ این مربی
		$preqs = STP_Role_Requests::pending_parent_for_coach( $uid );
		if ( $preqs ) {
			echo '<div class="stp-c-card" style="border-right:4px solid var(--stp-gold)">';
			echo '<h4 style="margin:0 0 8px;color:#8a6100">🤝 تأییدِ رابطه‌ی والد و فرزند</h4>';
			foreach ( $preqs as $p ) {
				echo '<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--stp-line);flex-wrap:wrap">'
				   . '<span style="flex:1;font-size:13px"><strong>'.esc_html($p['user']->display_name).'</strong> می‌گوید والدِ <strong>'.esc_html($p['child']->display_name).'</strong> است.</span>'
				   . '<form method="post" action="'.admin_url('admin-post.php').'" style="display:inline">'
				   . wp_nonce_field('stp_mentor_approve','_wpnonce',true,false)
				   . '<input type="hidden" name="action" value="stp_mentor_approve_parent"><input type="hidden" name="parent_uid" value="'.$p['uid'].'">'
				   . '<button name="decision" value="approve" class="stp-c-btn" style="font-size:12px;padding:6px 12px">تأیید</button> '
				   . '<button name="decision" value="reject" class="stp-c-btn" style="font-size:12px;padding:6px 12px;background:#c0392b">رد</button>'
				   . '</form></div>';
			}
			echo '</div>';
		}

		$students = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT e.student_id, u.display_name
			 FROM {$wpdb->prefix}stp_enrollments e
			 JOIN {$wpdb->users} u ON u.ID=e.student_id
			 WHERE e.coach_id=%d AND e.status='active'", $uid
		) ) ?: [];
		echo '<h4 style="color:var(--stp-green-dd)">👨‍🎓 دانش‌آموزانِ من</h4>';
		if ( ! $students ) { echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز دانش‌آموزی به کلاسِ شما اضافه نشده.</div>'; return; }
		foreach ( $students as $s ) {
			$courses = $wpdb->get_results( $wpdb->prepare(
				"SELECT c.id,c.title FROM {$wpdb->prefix}stp_enrollments e
				 JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
				 WHERE e.student_id=%d AND e.coach_id=%d AND e.status='active'", $s->student_id, $uid
			) ) ?: [];
				echo '<div class="stp-c-card stp-coach-student-card">';
				echo '<details class="stp-coach-student-accordion">'
				   . '<summary><span class="stp-coach-student-name">👨‍🎓 '.esc_html($s->display_name).'</span>'
				   . '<span class="stp-coach-student-meta">'.number_format_i18n(count($courses)).' دوره · نمایش جزئیات</span></summary>'
				   . '<div class="stp-coach-student-details">';

			// مشاهداتِ «کلیِ» والد (بدونِ درسِ مشخص) — تا برای مربی گم نشوند
			$gen_obs = $wpdb->get_results( $wpdb->prepare(
				"SELECT event_data FROM {$wpdb->prefix}stp_report_events
				 WHERE student_id=%d AND lesson_id=0 AND event_type='parent_growth_observed' ORDER BY id DESC LIMIT 3",
				$s->student_id ) ) ?: [];
			if ( $gen_obs ) {
				echo '<div style="margin-top:6px">';
				foreach ( $gen_obs as $o ) {
					$d = json_decode( (string)$o->event_data, true );
					$txt = is_array($d) ? ($d['note'] ?? '') : '';
					if ( $txt !== '' ) {
						echo '<div style="font-size:11.5px;color:#6b5b00;background:var(--stp-gold-l);border-radius:6px;padding:4px 8px;margin-top:4px">👨‍👩‍👧 مشاهده‌ی کلیِ والد: '.esc_html($txt).'</div>';
					}
				}
				echo '</div>';
			}

			// ── مخاطبین (شماره‌ی دانش‌آموز + والدین و نسبتشان) — مربی مدیریت می‌کند ──
			$sphone = get_user_meta( $s->student_id, 'stp_phone', true );
			$parents = $wpdb->get_results( $wpdb->prepare(
				"SELECT r.parent_id, r.relation, u.display_name FROM {$wpdb->prefix}stp_relationships r
				 JOIN {$wpdb->users} u ON u.ID=r.parent_id WHERE r.student_id=%d AND r.status='active'", $s->student_id ) ) ?: [];
			echo '<details style="margin-top:8px"><summary style="cursor:pointer;font-size:12.5px;color:var(--stp-green-d)">📞 مخاطبین و شماره‌ها</summary>';
			echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px">'
			   . wp_nonce_field('stp_contacts','_wpnonce',true,false)
			   . '<input type="hidden" name="action" value="stp_save_contacts"><input type="hidden" name="student_id" value="'.(int)$s->student_id.'">';
			echo '<label style="font-size:12px;display:block;margin:4px 0">موبایلِ دانش‌آموز: '
			   . '<input type="text" name="student_phone" value="'.esc_attr($sphone).'" dir="ltr" placeholder="0912..." style="border:1px solid var(--stp-line);border-radius:6px;padding:5px 8px;width:150px"></label>';
			foreach ( $parents as $p ) {
				echo '<div style="border-top:1px solid var(--stp-line);margin-top:6px;padding-top:6px">'
				   . '<input type="hidden" name="parent_id[]" value="'.(int)$p->parent_id.'">'
				   . '<span style="font-size:12px;font-weight:600">'.esc_html($p->display_name).'</span>'
				   . '<label style="font-size:12px;display:block;margin:3px 0">موبایل: <input type="text" dir="ltr" name="parent_phone['.(int)$p->parent_id.']" value="'.esc_attr(get_user_meta($p->parent_id,'stp_phone',true)).'" placeholder="0912..." style="border:1px solid var(--stp-line);border-radius:6px;padding:5px 8px;width:150px"></label>'
				   . '<label style="font-size:12px;display:block;margin:3px 0">نسبت: '
				   . '<select name="parent_relation['.(int)$p->parent_id.']" style="border:1px solid var(--stp-line);border-radius:6px;padding:4px 8px">';
				$rel_opts = [ ''=>'—', 'پدر'=>'پدر', 'مادر'=>'مادر', 'سرپرست'=>'سرپرست' ];
				foreach ( $rel_opts as $rv=>$rl ) {
					echo '<option value="'.esc_attr($rv).'"'.selected($p->relation,$rv,false).'>'.esc_html($rl).'</option>';
				}
				echo '</select></label></div>';
			}
			echo '<button class="stp-c-btn" style="font-size:12px;padding:6px 14px;margin-top:8px">ذخیره‌ی مخاطبین</button></form></details>';

			foreach ( $courses as $co ) {
				$fruits = STP_Roadmap::course_fruits_for_student( (int)$co->id, (int)$s->student_id );
				$ripe = count( array_filter( $fruits, fn($f)=>(($f['state']??'')==='graded') ) );
				echo '<div style="display:flex;align-items:center;gap:8px;margin-top:10px;font-size:13px;font-weight:600">'
				   . '<span style="flex:1">🌳 '.esc_html($co->title).'</span>'
				   . '<span class="stp-c-pill">'.$ripe.'/'.count($fruits).' میوه</span></div>';

				// درس‌های این دوره با مشاهداتِ والد + تأییدِ رشد
				$lessons = $wpdb->get_results( $wpdb->prepare(
					"SELECT l.id,l.lesson_number,l.title,
					        (SELECT lp.real_growth FROM {$wpdb->prefix}stp_lesson_progress lp WHERE lp.lesson_id=l.id AND lp.student_id=%d LIMIT 1) AS rg
					 FROM {$wpdb->prefix}stp_lessons l WHERE l.course_id=%d ORDER BY l.lesson_number",
					$s->student_id, $co->id ) ) ?: [];

				foreach ( $lessons as $l ) {
					// مشاهداتِ والد برای این درس
					$obs = $wpdb->get_results( $wpdb->prepare(
						"SELECT event_data FROM {$wpdb->prefix}stp_report_events
						 WHERE student_id=%d AND lesson_id=%d AND event_type='parent_growth_observed' ORDER BY id DESC LIMIT 3",
						$s->student_id, $l->id ) ) ?: [];
					$confirmed = (int)$l->rg > 0;

					echo '<div style="margin-top:6px;padding:7px 10px;background:#fafdfb;border:1px solid var(--stp-line);border-radius:8px">';
					echo '<div style="display:flex;align-items:center;gap:8px;font-size:12.5px">'
					   . '<a href="'.esc_url(self::link('report_card').'&lesson='.(int)$l->id.'&student='.(int)$s->student_id).'" style="flex:1;text-decoration:none;color:var(--stp-green-d)">📊 '.esc_html($l->lesson_number.'. '.$l->title).'</a>';
					if ( $confirmed ) {
						echo '<span class="stp-c-pill" style="background:var(--stp-green-l);color:var(--stp-green-dd)">🌱 نمره ثبت شد</span>';
					} else {
						echo '<a class="stp-c-btn" style="font-size:11px;padding:5px 10px" href="'.esc_url(self::link('report_card').'&lesson='.(int)$l->id.'&student='.(int)$s->student_id).'">نمره‌دهی</a>';
					}
					echo '</div>';
					// مشاهداتِ والد
					if ( $obs ) {
						foreach ( $obs as $o ) {
							$d = json_decode( (string)$o->event_data, true );
							$txt = is_array($d) ? ($d['note'] ?? '') : '';
							if ( $txt !== '' ) {
								echo '<div style="font-size:11.5px;color:#6b5b00;background:var(--stp-gold-l);border-radius:6px;padding:4px 8px;margin-top:4px">👨‍👩‍👧 مشاهده‌ی والد: '.esc_html($txt).'</div>';
							}
						}
					}
					echo '</div>';
				}
				}
				echo '</div></details></div>';
			}
		}

		private static function coach_classes( int $uid ): void {
		global $wpdb;
		// دوره‌هایی که این مربی در آن‌ها دانش‌آموز دارد
		$courses = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT c.id,c.title FROM {$wpdb->prefix}stp_enrollments e
			 JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
			 WHERE e.coach_id=%d AND e.status='active'", $uid
		) ) ?: [];
		echo '<h4 style="color:var(--stp-green-dd)">🎥 برگزاریِ کلاس</h4>';
		if ( $courses ) {
			echo '<div class="stp-c-card"><form id="stp-session-form" method="post" action="'.admin_url('admin-post.php').'">'
			   . wp_nonce_field('stp_mentor_session','_wpnonce',true,false)
			   . '<input type="hidden" name="action" value="stp_mentor_new_session">'
			   . '<select id="stp-session-course" name="course_id" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">';
			foreach ( $courses as $co ) echo '<option value="'.(int)$co->id.'">'.esc_html($co->title).'</option>';
			echo '</select>'
			   . '<select id="stp-session-lesson" name="lesson_id" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">';
			foreach ( $courses as $co ) {
				$course_lessons = $wpdb->get_results( $wpdb->prepare(
					"SELECT id,lesson_number,title FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d ORDER BY lesson_number ASC", (int)$co->id
				) ) ?: [];
				foreach ( $course_lessons as $lesson ) echo '<option data-course="'.(int)$co->id.'" value="'.(int)$lesson->id.'">'.esc_html($co->title.' — درس '.$lesson->lesson_number.': '.$lesson->title).'</option>';
			}
			echo '</select>'
			   . '<input type="text" name="title" placeholder="عنوانِ جلسه" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">'
			   . '<input type="datetime-local" name="scheduled_at" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">'
			   . '<button class="stp-c-btn">🎥 ساختِ جلسه</button></form>'
			   . '<script>(function(){var c=document.getElementById("stp-session-course"),l=document.getElementById("stp-session-lesson");if(!c||!l)return;function f(){var first=null;Array.prototype.forEach.call(l.options,function(o){var ok=o.getAttribute("data-course")===c.value;o.hidden=!ok;if(ok&&!first)first=o;});if(first){l.value=first.value;}}c.addEventListener("change",f);f();})();</script></div>';
		} else {
			echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز دانش‌آموزی نداری تا برایش کلاس بسازی.</div>';
		}
		echo do_shortcode('[stp_my_sessions]');

		// کنترلِ جلساتِ زنده‌ی مربی (زنده‌کردن/پایان/ورود) — بدونِ wp-admin
		$my_sessions = class_exists('STP_Room_DB') ? STP_Room_DB::get_upcoming_sessions( $uid, 0 ) : [];
		if ( $my_sessions ) {
			$rn = wp_create_nonce('stp_room_nonce');
			echo '<h4 style="color:var(--stp-green-dd);margin-top:16px">🎬 مدیریتِ جلسات</h4>';
			foreach ( $my_sessions as $ses ) {
				$live = $ses->status === 'live';
				$join = get_option('stp_join_in_app','1')==='1'
					? add_query_arg(['stp_view'=>'session','token'=>$ses->token], remove_query_arg(['stp_view','token']))
					: add_query_arg('token',$ses->token, home_url('/stp-join/'));
				echo '<div class="stp-c-card" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">'
				   . '<span style="flex:1;font-size:13px"><strong>'.esc_html($ses->title).'</strong><br><span style="color:var(--stp-muted);font-size:11.5px">'.esc_html(date_i18n('j F H:i', strtotime($ses->scheduled_at))).'</span></span>';
				if ( $live ) {
					echo '<a class="stp-c-btn" style="font-size:12px;padding:6px 12px" href="'.esc_url($join).'">🔴 ورود</a>'
					   . '<button class="stp-c-btn stp-sess-btn" style="font-size:12px;padding:6px 12px;background:#c0392b" data-sid="'.(int)$ses->id.'" data-act="end" data-nonce="'.esc_attr($rn).'">پایانِ کلاس</button>';
				} else {
					echo '<button class="stp-c-btn stp-sess-btn" style="font-size:12px;padding:6px 12px" data-sid="'.(int)$ses->id.'" data-act="start" data-nonce="'.esc_attr($rn).'">🎬 شروعِ کلاس</button>';
				}
				echo '</div>';
			}
			echo '<script>
			document.querySelectorAll(".stp-sess-btn").forEach(function(btn){
				btn.addEventListener("click", function(){
					btn.disabled = true; var orig = btn.textContent; btn.textContent = "در حالِ انجام...";
					var fd = new FormData();
					fd.append("action", "stp_" + btn.getAttribute("data-act") + "_session");
					fd.append("id", btn.getAttribute("data-sid"));
					fd.append("nonce", btn.getAttribute("data-nonce"));
					fetch("'.esc_js(admin_url('admin-ajax.php')).'", {method:"POST", body:fd, credentials:"same-origin"})
						.then(function(r){ return r.json(); })
						.then(function(res){
							if (!res || !res.success) { btn.disabled=false; btn.textContent=orig; alert("عملیات ناموفق بود؛ دوباره تلاش کن."); return; }
							location.reload();
						})
						.catch(function(){ btn.disabled=false; btn.textContent=orig; alert("خطا در ارتباط با سرور."); });
				});
			});
			</script>';
		}

		// تاریخچه‌ی کاملِ جلسات (گذشته/حال/آینده) با ضبط و حضوروغیاب
		if ( class_exists('STP_Room_DB') ) {
			$history = STP_Room_DB::get_session_history( $uid, 30 );
			if ( $history ) {
				echo '<h4 style="color:var(--stp-green-dd);margin-top:18px">🎞️ تاریخچه‌ی جلسات</h4>';
				foreach ( $history as $h ) {
					$badge = ['scheduled'=>'⏳ زمان‌بندی‌شده','live'=>'🔴 در‌حالِ برگزاری','ended'=>'✅ برگزار شده'][$h->status] ?? $h->status;
					echo '<div class="stp-c-card" style="font-size:12.5px">'
					   . '<div style="display:flex;justify-content:space-between"><strong>'.esc_html($h->title).'</strong><span class="stp-c-pill">'.esc_html($badge).'</span></div>'
					   . '<div style="color:var(--stp-muted);margin-top:3px">'.esc_html($h->room_name).' — '.esc_html(date_i18n('j F H:i', strtotime($h->scheduled_at))).' · 👥 '.(int)$h->attend_count.' حاضر</div>';
					if ( $h->status === 'ended' && ! empty($h->recording_url) ) {
						echo '<a href="'.esc_url($h->recording_url).'" target="_blank" style="font-size:12px;color:var(--stp-green-d)">🎥 مشاهده‌ی ضبط</a>';
					}
					echo '</div>';
				}
			}
		}


	}

	private static function coach_tools( int $uid ): void {
		global $wpdb;
		echo '<p style="font-size:12.5px;color:var(--stp-muted)">ابزارهای پیگیری رشد، مشاهدهٔ همراهی والدین و بازبینیِ کارهای خلاقانهٔ دانش‌آموزان.</p>';

		/* COACH-001: نقطهٔ ورودِ ثبت‌نام در اپ. پیش‌تر زیرمنوی stp-enroll در پیشخوان
		 * ثبت می‌شد اما هیچ لینکی به آن نبود؛ مربی عملاً راهی به آن نداشت. */
		echo '<h4 style="color:var(--stp-green-dd)">➕ ثبت‌نامِ دانش‌آموز</h4>'
		   . '<div class="stp-c-card"><div style="font-size:12.5px;color:var(--stp-muted);line-height:1.9">'
		   . 'دانش‌آموز را مستقیم در یکی از دوره‌های خودت ثبت‌نام کن — بدونِ نیاز به ساختنِ اتاق یا کلاسِ آنلاین. '
		   . 'با ثبت‌نام، درسِ اول برای او باز می‌شود.</div>'
		   . '<a class="stp-c-btn" style="display:inline-block;margin-top:10px;text-decoration:none" href="'
		   . esc_url( admin_url('admin.php?page=stp-enroll') ) . '">➕ رفتن به فرمِ ثبت‌نام</a></div>';

		echo '<h4 style="color:var(--stp-green-dd)">🏠 ابزارهای همراهی کلاس</h4>';
		if ( class_exists('STP_Creative_DB') ) {
			$pending_subs = STP_Creative_DB::get_pending_submissions_for_coach( $uid );
			if ( $pending_subs ) {
				echo '<h4 style="color:var(--stp-green-dd);margin-top:18px">✨ بازبینیِ ارسال‌های خلاقانه</h4>';
				foreach ( $pending_subs as $sub ) {
					echo '<div class="stp-c-card">'
					   . '<div style="font-size:12.5px;color:var(--stp-muted)">'.esc_html($sub->student_name).' — «'.esc_html($sub->lesson_title).'» — '.esc_html($sub->challenge_title).'</div>'
					   . '<p style="font-size:13px;margin:6px 0">'.esc_html(mb_substr((string)$sub->content_text,0,300)).'</p>';
					if ( ! empty($sub->media_url) ) echo '<a href="'.esc_url($sub->media_url).'" target="_blank" style="font-size:12px">📎 مشاهده‌ی فایل</a>';
					echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px">'
					   . wp_nonce_field('stp_review_submission','_wpnonce',true,false)
					   . '<input type="hidden" name="action" value="stp_review_submission"><input type="hidden" name="sub_id" value="'.(int)$sub->id.'">'
					   . '<label style="font-size:12px;display:block;margin-bottom:4px"><input type="checkbox" name="special_badge" value="1"> نشانِ ویژه بده</label>'
					   . '<label style="font-size:12px;display:block;margin-bottom:6px"><input type="checkbox" name="to_bank" value="1"> به بانکِ ایده بفرست</label>'
					   . '<textarea name="coach_note" rows="2" placeholder="یادداشت (اختیاری)" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:6px;margin-bottom:6px"></textarea>'
					   . '<button class="stp-c-btn" style="font-size:12px;padding:6px 14px">✅ تأیید</button></form>'
					   . '</div>';
				}
			}
		}


		$rooms = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id, r.name, c.title FROM {$wpdb->prefix}stp_rooms r
			 JOIN {$wpdb->prefix}stp_courses c ON c.id=r.course_id
			 WHERE r.coach_id=%d ORDER BY r.id DESC", $uid ) ) ?: [];
		if ( $rooms && class_exists('STP_Leaderboard') ) {
			echo '<h4 style="color:var(--stp-green-dd);margin-top:18px">🏅 برترین‌های کلاس</h4>';
			foreach ( $rooms as $rm ) {
				echo '<div style="font-size:12.5px;color:var(--stp-muted);margin:6px 0 -4px">'.esc_html($rm->name.' — '.$rm->title).'</div>';
				$ranking = STP_Leaderboard::class_ranking( (int)$rm->id );
				if ( ! $ranking ) { echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز عضوی نیست.</div>'; continue; }
				echo '<div class="stp-c-card">';
				foreach ( $ranking as $r ) {
					echo '<div style="display:flex;justify-content:space-between;padding:4px 0;font-size:12.5px;border-bottom:1px solid var(--stp-line)">'
					   . '<span>#'.$r['rank'].' '.esc_html($r['name']).'</span><span>'.$r['score'].' امتیاز</span></div>';
				}
				echo '</div>';
				echo STP_Leaderboard::render_parent_widget( (int)$rm->id );
			}
		}

	}

	private static function coach_report_settings( int $uid ): void {
		global $wpdb;
		echo '<h4 style="color:var(--stp-green-dd)">⚙️ تنظیماتِ کارنامهٔ کلاس‌ها</h4>';
		$rooms = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id, r.name, c.title FROM {$wpdb->prefix}stp_rooms r
			 JOIN {$wpdb->prefix}stp_courses c ON c.id=r.course_id
			 WHERE r.coach_id=%d ORDER BY r.id DESC", $uid ) ) ?: [];
		if ( $rooms ) {
			echo '<h4 style="color:var(--stp-green-dd);margin-top:18px">⚙️ تنظیماتِ کارنامه‌ی هر کلاس</h4>';
			echo '<p style="font-size:12px;color:var(--stp-muted);margin:0 0 8px">تعیین کن نتیجه‌ی هر درس چطور و به چه کسی نشان داده شود.</p>';
			foreach ( $rooms as $rm ) {
				$cs = STP_Reflection_DB::class_settings( (int)$rm->id );
				echo '<div class="stp-c-card"><strong style="font-size:13px">'.esc_html($rm->name.' — '.$rm->title).'</strong>'
				   . '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px">'
				   . wp_nonce_field('stp_report_settings','_wpnonce',true,false)
				   . '<input type="hidden" name="action" value="stp_save_report_settings"><input type="hidden" name="room_id" value="'.(int)$rm->id.'">'
				   . '<label style="font-size:12px;display:block;margin:4px 0">لمسِ میوه‌ی انجام‌شده نشان دهد: '
				   . '<select name="touch" style="border:1px solid var(--stp-line);border-radius:6px;padding:4px 8px">'
				   . '<option value="report"'.selected($cs['touch'],'report',false).'>کارنامه</option>'
				   . '<option value="answers"'.selected($cs['touch'],'answers',false).'>فقط پاسخ‌ها</option>'
				   . '<option value="both"'.selected($cs['touch'],'both',false).'>هر دو</option></select></label>'
				   . '<label style="font-size:12px;display:block;margin:4px 0">نمایشِ امتیاز: '
				   . '<select name="score_mode" style="border:1px solid var(--stp-line);border-radius:6px;padding:4px 8px">'
				   . '<option value="qualitative"'.selected($cs['score_mode'],'qualitative',false).'>کیفی (خوب/عالی)</option>'
				   . '<option value="numeric"'.selected($cs['score_mode'],'numeric',false).'>عددی (درصد)</option></select></label>'
				   . '<label style="font-size:12px;display:block;margin:4px 0">والد پاسخ‌های کاربر را ببیند؟ '
				   . '<select name="parent_sees" style="border:1px solid var(--stp-line);border-radius:6px;padding:4px 8px">'
				   . '<option value="yes"'.selected($cs['parent_sees'],'yes',false).'>بله</option>'
				   . '<option value="no"'.selected($cs['parent_sees'],'no',false).'>خیر</option></select></label>'
				   . '<button class="stp-c-btn" style="font-size:12px;padding:6px 14px;margin-top:6px">ذخیره</button>'
				   . '</form>';

				// کلیدهای پیامکِ رویدادهای کاربر/والد (اختیارِ مربی)
				$roomsms = get_option('stp_sms_events_room', []); $rs = is_array($roomsms) ? ($roomsms[(int)$rm->id] ?? []) : [];
				$usr_events = [
					'purchase'=>'خریدِ درس‌نامه','gift_received'=>'دریافتِ هدیه',
					'growth_confirmed'=>'تأییدِ رشد','payment_confirmed'=>'تأییدِ شارژ','session_created'=>'ساختِ جلسه',
				];
				echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px;border-top:1px dashed var(--stp-line);padding-top:8px">'
				   . wp_nonce_field('stp_sms_prefs','_wpnonce',true,false)
				   . '<input type="hidden" name="action" value="stp_save_sms_prefs"><input type="hidden" name="scope" value="coach"><input type="hidden" name="room_id" value="'.(int)$rm->id.'">'
				   . '<div style="font-size:12px;font-weight:600;margin-bottom:4px">📱 پیامک برای این رویدادها (کاربر/والد):</div>';
				foreach ( $usr_events as $ek=>$el ) {
					$on = ! empty($rs[$ek]);
					echo '<label style="font-size:12px;display:inline-flex;align-items:center;gap:4px;margin:2px 8px 2px 0"><input type="checkbox" name="ev['.$ek.']" value="1"'.checked($on,true,false).'>'.esc_html($el).'</label>';
				}
				echo '<button class="stp-c-btn" style="display:block;font-size:12px;padding:6px 14px;margin-top:8px">ذخیره‌ی پیامک</button></form>';

				echo '</div>';
			}
		}
	}

	private static function coach_lessons(): void {
		global $wpdb;
		$uid = get_current_user_id();
		/* COACH-002: پیش‌تر این کوئری هیچ فیلترِ مربی نداشت و هر مربی طرح‌درسِ
		 * همهٔ دوره‌های فعالِ سیستم را می‌دید — نقضِ حریم خصوصی و منطقِ محصولی.
		 *
		 * توجه: از stp_courses.created_by استفاده نکنید. آن «پدیدآورنده» است،
		 * نه «مدرس». مدل صحیح: stp_enrollments.coach_id.
		 *
		 * هم‌راستا با coach_students()، coach_classes() و page_coach_plans().
		 * مدیر (coach_scope()==0) عمداً همهٔ دوره‌ها را می‌بیند. */
		$scope = class_exists( 'STP_Review_Service' ) ? STP_Review_Service::coach_scope( $uid ) : $uid;

		if ( $scope === 0 ) {
			$courses = $wpdb->get_results(
				"SELECT id,title FROM {$wpdb->prefix}stp_courses WHERE status='active' ORDER BY id DESC LIMIT 20"
			) ?: [];
		} elseif ( $scope === null ) {
			$courses = [];
		} else {
			$courses = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT c.id,c.title FROM {$wpdb->prefix}stp_courses c
				 JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id=c.id
				 WHERE e.coach_id=%d AND e.status='active' AND c.status='active'
				 ORDER BY c.title ASC", $scope
			) ) ?: [];
		}

		echo '<h4 style="color:var(--stp-green-dd)">📋 طرح‌درس‌ها (آمادگیِ پیش از جلسه)</h4>';
		echo '<p style="font-size:12.5px;color:var(--stp-muted)">پیش از هر جلسه، طرحِ درس و سوالاتِ محتمل را مرور کن تا جلسه‌ی خوبی برگزار کنی.</p>';
		if ( ! $courses ) {
			/* همسان با متنِ page_coach_plans() در پیشخوان — یکپارچگیِ UX */
			echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز دوره‌ای به شما سپرده نشده</div>';
			return;
		}
		foreach ( $courses as $co ) {
			$lessons = $wpdb->get_results( $wpdb->prepare(
				"SELECT title,stage,lesson_number FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d ORDER BY lesson_number", $co->id
			) ) ?: [];
			echo '<div class="stp-c-card"><strong>'.esc_html($co->title).'</strong>';
			if ( ! $lessons ) {
				echo '<div style="font-size:12.5px;color:var(--stp-muted)">برای این دوره هنوز درسی ثبت نشده است.</div>';
			}
			foreach ( $lessons as $l ) {
				echo '<div style="font-size:13px;padding:4px 0;border-bottom:1px solid var(--stp-line)">'
				   . esc_html($l->lesson_number.'. '.$l->title).' <span style="color:var(--stp-muted);font-size:11px">('.esc_html($l->stage).')</span></div>';
			}
			echo '</div>';
		}
	}

	/**
	 * COACH-001 — صفحهٔ «ثبت‌نام دانش‌آموز» در اپ.
	 *
	 * فرمِ واقعی در پیشخوان است (STP_Course_Admin::page_enroll) و عمداً بازنویسی
	 * نشد: منطقِ ثبت‌نام، قانونِ جنسیتیِ ۱۳+ و پیام‌های وضعیت همه در
	 * handle_enroll_student_direct() متمرکزند. تکرارِ آن‌ها در اینجا یعنی دو مسیرِ
	 * واگرا که بعداً ناسازگار می‌شوند. این صفحه فقط یک پلِ آگاهانه است.
	 */
	private static function coach_enroll_screen( int $uid ): void {
		global $wpdb;
		$courses = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT c.id, c.title FROM {$wpdb->prefix}stp_courses c
			 JOIN {$wpdb->prefix}stp_enrollments e ON e.course_id = c.id
			 WHERE e.coach_id = %d AND e.status = 'active' ORDER BY c.title ASC", $uid
		) ) ?: [];
		$count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT student_id) FROM {$wpdb->prefix}stp_enrollments
			 WHERE coach_id = %d AND status = 'active'", $uid
		) );

		echo '<h4 style="color:var(--stp-green-dd)">➕ ثبت‌نامِ دانش‌آموز</h4>';
		echo '<p style="font-size:12.5px;color:var(--stp-muted)">دانش‌آموز را مستقیم در یک دوره ثبت‌نام کن؛ بدونِ نیاز به ساختنِ اتاق یا کلاسِ آنلاین. با ثبت‌نام، درسِ اول برای او باز می‌شود.</p>';

		echo '<div class="stp-c-card">'
		   . '<div style="font-size:13px;line-height:2">'
		   . '<div>👨‍🎓 دانش‌آموزانِ فعالِ تو: <strong>' . number_format_i18n( $count ) . '</strong></div>'
		   . '<div>📚 دوره‌های سپرده‌شده به تو: <strong>' . number_format_i18n( count( $courses ) ) . '</strong></div>'
		   . '</div>'
		   . '<a class="stp-c-btn" style="display:inline-block;margin-top:12px;text-decoration:none" href="'
		   . esc_url( admin_url( 'admin.php?page=stp-enroll' ) ) . '">➕ باز کردنِ فرمِ ثبت‌نام</a>'
		   . '<div style="font-size:11.5px;color:var(--stp-muted);margin-top:8px">فرم در پیشخوان باز می‌شود؛ همان‌جا دانش‌آموز و دوره را انتخاب کن.</div>'
		   . '</div>';

		if ( $courses ) {
			echo '<div class="stp-c-card"><strong style="font-size:13px">دوره‌های سپرده‌شده</strong>';
			foreach ( $courses as $c ) {
				echo '<div style="font-size:12.5px;padding:4px 0;border-bottom:1px solid var(--stp-line)">🌳 ' . esc_html( $c->title ) . '</div>';
			}
			echo '</div>';
		} else {
			echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز دوره‌ای به شما سپرده نشده</div>';
		}
	}

	private static function creator_workshop( int $uid ): void {
		global $wpdb;

		// 🏆 رتبه‌بندیِ تولیدکنندگان (کیفیت/اثرمحور — همان اصلِ رقابتِ سالم)
		if ( class_exists('STP_Market') ) {
			$ranking = STP_Market::producer_ranking();
			if ( $ranking ) {
				$self_rank = null;
				foreach ( $ranking as $r ) if ( $r['creator_id']===$uid ) { $self_rank = $r; break; }
				echo '<div class="stp-c-card"><h4 style="margin:0 0 8px;color:var(--stp-green-dd)">🏆 رتبه‌بندیِ تولیدکنندگان</h4>';
				if ( $self_rank ) {
					echo '<div style="font-size:13px;margin-bottom:8px">جایگاهِ تو: <strong>رتبه‌ی '.esc_html($self_rank['rank']).' از '.count($ranking).'</strong> · بر پایه‌ی کیفیت و اثرِ واقعی، نه فقط فروش</div>';
				}
				foreach ( array_slice($ranking,0,5) as $r ) {
					$is_self = $r['creator_id']===$uid;
					echo '<div style="display:flex;justify-content:space-between;padding:5px 8px;border-radius:6px;margin:2px 0;'
					   . ($is_self?'background:#e8f5e9;font-weight:700':'').'font-size:12.5px">'
					   . '<span>#'.$r['rank'].' '.esc_html($is_self?'تو':$r['name']).'</span><span>'.esc_html($r['best_score']).' امتیاز · '.esc_html($r['course_count']).' اثر</span></div>';
				}
				echo '</div>';
			}
		}

		$last_course = (int) get_user_meta( $uid, 'stp_last_created_course_id', true );
		if ( $last_course > 0 ) {
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->prefix}stp_courses SET created_by=%d WHERE id=%d AND created_by=0 AND status='draft'", $uid, $last_course
			) );
		}
		$owner_fallback = (int) get_user_meta( $uid, 'stp_last_created_course_id', true );
		// هستهٔ فهرست باید فقط به جدول دوره وابسته باشد. زیرکوئری‌های مالی
		// اختیاری‌اند و خرابی/قدیمی‌بودن هر جدول جانبی نباید فهرست دوره را تهی کند.
		$courses = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.* FROM {$wpdb->prefix}stp_courses c
			 WHERE c.created_by=%d OR (%d > 0 AND c.id=%d)
			 ORDER BY c.id DESC", $uid, $owner_fallback, $owner_fallback
		) );
		if ( ! is_array( $courses ) ) $courses = [];
		foreach ( $courses as $course_row ) {
			$course_row->uses = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE course_id=%d", (int) $course_row->id
			) );
			$course_row->spent_credits = 0;
			$course_row->creator_earnings = 0;
		}
		$credit = class_exists('STP_Economy') ? STP_Economy::balance($uid) : 0;
		echo '<div class="stp-c-card" style="text-align:center"><div style="font-size:13px;color:var(--stp-muted)">درآمدِ من</div>'
		   . '<div style="font-size:30px;font-weight:800;color:var(--stp-green-dd)">'.number_format_i18n($credit).'</div><div style="font-size:12px;color:var(--stp-muted)">اعتبار</div></div>';
		echo '<h4 style="color:var(--stp-green-dd)">🏭 محتوای من</h4>';
			echo '<div class="stp-c-card stp-creator-guide" style="border-right:4px solid #6f42c1;background:#faf7ff"><strong>مسیر یکتای تولید</strong><div style="font-size:12.5px;color:var(--stp-muted);margin-top:5px;line-height:1.9">۱) دوره و تصویر جلد ← ۲) افزودن درس ← ۳) ساخت بازی و محتوای درس ← ۴) طرح درس و چالش‌ها ← ۵) بازبینی و ارسال برای ناظر</div><small style="display:block;margin-top:5px;color:#6f42c1">برای هر اثر فقط از دکمهٔ «ورود به مسیر تولید» استفاده کن؛ ابزارهای قدیمی و پراکنده دیگر لازم نیستند.</small></div>';

		/* پیام یک‌بارمصرف پس از ریدایرکت — success یا خطای قابل‌اقدام.
		 * پیش‌تر خطاهای این فرم با wp_die به صفحهٔ مرگ می‌رسید و کاربر
		 * هیچ راه بازگشتی نداشت. */
		$flash = get_transient( 'stp_creator_msg_' . $uid );
		if ( is_array( $flash ) && ! empty( $flash['msg'] ) ) {
			delete_transient( 'stp_creator_msg_' . $uid );
			$flash_ok = ! empty( $flash['ok'] );
			echo '<div class="stp-c-card" style="border-right:4px solid '.($flash_ok?'var(--stp-green)':'#c0392b').';color:'.($flash_ok?'var(--stp-green-dd)':'#8a1f11').'">'
			   . ($flash_ok?'✅ ':'⚠️ ').esc_html( (string) $flash['msg'] )
			   . '</div>';
		}

		// ساختِ پیش‌نویسِ تازه از داخلِ اپ
		echo '<div class="stp-c-card">'
		   . '<form method="post" action="'.admin_url('admin-post.php?action=stp_creator_new').'">'
		   . wp_nonce_field('stp_creator_new','_wpnonce',true,false)
		   . '<input type="hidden" name="stp_idem" value="'.esc_attr( self::idem_issue( 'creator_new' ) ).'">'
		   . '<input type="text" name="title" placeholder="عنوانِ درس‌نامه/دوره‌ی جدید" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">'
		   . '<select name="age_group" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">'
		   . '<option value="7-9">۷ تا ۹ سال</option><option value="10-12" selected>۱۰ تا ۱۲ سال</option><option value="13-15">۱۳ تا ۱۵ سال</option><option value="16-18">۱۶ تا ۱۸ سال</option></select>'
		   . '<button type="submit" class="stp-c-btn">➕ ساختِ پیش‌نویس</button>'
		   . '</form></div>';

		if ( ! $courses ) { echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز محتوایی نساخته‌ای. اولین درس‌نامه را بالا بساز.</div>'; return; }
		/* شکاف #۸ — نگاشت وضعیت از منبع واحد STP_Workshop تا دو UI واگرا نشوند.
		 * پیش‌تر این نقشه اینجا تکرار شده بود و needs_reapproval در آن نبود. */
		$st = class_exists('STP_Workshop')
			? [ 'draft'=>'پیش‌نویس','pending'=>'منتظر تأیید','approved'=>'منتشر','needs_edit'=>'نیازمند اصلاح','rejected'=>'ردشده','needs_reapproval'=>'🔁 نیازمند بازبینی مجدد' ]
			: [ 'draft'=>'پیش‌نویس','pending'=>'منتظر تأیید','approved'=>'منتشر','needs_edit'=>'نیازمند اصلاح','rejected'=>'ردشده' ];
		foreach ( $courses as $c ) {
			$m = class_exists('STP_Market') ? STP_Market::course_metrics((int)$c->id) : [];
			$score = class_exists('STP_Market') ? STP_Market::composite_score($m) : 0;
			$badge = class_exists('STP_Market') ? STP_Market::grade_badge($score) : '';
			echo '<div class="stp-c-card">'
			   . ( ! empty($c->cover_image) ? '<img src="'.esc_url($c->cover_image).'" alt="تصویر دورهٔ '.esc_attr($c->title).'" style="width:100%;max-height:120px;object-fit:cover;border-radius:9px;margin-bottom:8px;display:block">' : '' )
			   . '<div style="display:flex;align-items:center;gap:8px">'
			   . '<strong style="flex:1">'.esc_html($c->title).'</strong>'
			   . '<span class="stp-c-pill">'.esc_html($st[$c->validation_status] ?? $c->validation_status).'</span></div>';

			// ── داشبوردِ عملکرد (چندمحور) ──
			if ( $c->validation_status === 'approved' && $m ) {
				echo '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">'
				   . '<span class="stp-metric">'.$badge.' · امتیاز '.esc_html($score).'</span>'
				   . '<span class="stp-metric">👥 '.number_format_i18n($m['uses']).' یادگیرنده</span>'
				   . '<span class="stp-metric">🌟 کیفیت '.esc_html($m['avg_quality']).'٪</span>'
				   . '<span class="stp-metric">🌱 رشد '.esc_html(round($m['growth_rate']*100)).'٪</span>'
				   . '<span class="stp-metric">💬 رضایت '.($m['rating_count']?esc_html($m['satisfaction']).'/۵':'—').'</span>'
				   . '<span class="stp-metric">📋 غنی‌سازی '.esc_html(round(($m['enrichment_rate']??0)*100)).'٪</span>'
				   . '</div>';
				// راهنماییِ سازنده برای بهترشدن (نه رتبه‌ی خام)
				$tip = self::creator_tip($m);
				if ( $tip ) echo '<div style="font-size:12px;color:#2e5b34;background:#eef7ef;border-radius:8px;padding:6px 10px;margin-top:6px">💡 '.esc_html($tip).'</div>';
				echo '<a class="stp-c-btn" href="'.esc_url(self::link('course_feedback').'&cid='.(int)$c->id).'" style="font-size:12px;padding:6px 12px;margin-top:6px;background:#6c757d">💬 خواندنِ بازخوردها</a> ';
			} else {
				echo '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">'
				   . '<span class="stp-metric">👥 '.number_format_i18n((int)$c->uses).' یادگیرنده</span>'
				   . '<span class="stp-metric" style="color:#0b7285">💠 '.number_format_i18n((int)$c->spent_credits).' اعتبارِ مصرف‌شده</span>'
				   . '<span class="stp-metric" style="color:var(--stp-green-d)">💰 +'.number_format_i18n((int)$c->creator_earnings).' سهمِ تو</span></div>';
			}

			if ( ! empty($c->validator_note) && in_array($c->validation_status,['needs_edit','rejected'],true) ) {
				echo '<div style="font-size:12px;color:#8a5b00;background:var(--stp-gold-l);border-radius:6px;padding:5px 8px;margin-top:5px">🛡️ '.esc_html($c->validator_note).'</div>';
			}
			if ( $c->validation_status === 'needs_reapproval' ) {
				echo '<div style="font-size:12px;color:#8a5b00;background:var(--stp-gold-l);border-radius:6px;padding:5px 8px;margin-top:5px">🔁 این اثر پس از تأیید ویرایش شده و در صف بازبینی مجدد ناظر است. تا بازبینی، برای دانش‌آموزان تازه منتشر نمی‌شود.</div>';
			}
			/* شکاف #۸ — حالت «متوقف»: اثر تأییدشده اما خارج از بازارچه و ثبت‌نام تازه.
			 * مالک می‌تواند از همین‌جا نمایش را دوباره فعال کند. */
			$is_suspended = ( $c->validation_status === 'approved' && isset($c->listed) && (int)$c->listed === 0 );
			if ( $is_suspended ) {
				echo '<div style="font-size:12px;color:#8a1f11;background:#f8d7da;border-radius:6px;padding:5px 8px;margin-top:5px">⏸️ نمایش این اثر متوقف است: در بازارچه دیده نمی‌شود و ثبت‌نام تازه نمی‌گیرد. محتوای تأییدشده و تاریخچه دست‌نخورده است.</div>';
			}
			echo '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:9px">'
			   . ( $is_suspended
					? '<span class="stp-c-btn" style="font-size:13px;padding:7px 14px;background:#adb5bd;cursor:not-allowed" title="برای ویرایش، ابتدا نمایش را دوباره فعال کن">🔒 ویرایش در حالت توقف ممکن نیست</span>'
					: '<a class="stp-c-btn" href="'.esc_url( self::link('edit_course').'&cid='.(int)$c->id ).'" style="font-size:13px;padding:7px 14px;background:#0d6efd">📝 ورود به مسیر تولید</a>' )
			   . ( $c->validation_status === 'approved' ? '<a class="stp-c-btn" href="'.esc_url(self::link('course_feedback').'&cid='.(int)$c->id).'" style="font-size:12px;padding:7px 12px;background:#6c757d">💬 بازخوردها</a>' : '' )
			   . ( $c->validation_status === 'approved'
					? '<form method="post" action="'.admin_url('admin-post.php').'" style="margin:0">'
					   . wp_nonce_field('stp_toggle_listing','_wpnonce',true,false)
					   . '<input type="hidden" name="action" value="stp_toggle_listing"><input type="hidden" name="course_id" value="'.(int)$c->id.'">'
					   . '<input type="hidden" name="target" value="'.($is_suspended?'resume':'suspend').'">'
					   . '<button class="stp-c-btn" style="font-size:12px;padding:7px 12px;background:'.($is_suspended?'#198754':'#b02a37').'">'.($is_suspended?'▶️ لغو توقف نمایش':'⏸️ توقف نمایش').'</button></form>'
					: '' )
			   . '</div>';
			if ( ! $is_suspended && in_array($c->validation_status,['draft','needs_edit','rejected'],true) ) {
				echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px">'
				   . wp_nonce_field('stp_submit_review','_wpnonce',true,false)
				   . '<input type="hidden" name="action" value="stp_submit_for_review"><input type="hidden" name="course_id" value="'.(int)$c->id.'">'
				   . '<button class="stp-c-btn" style="font-size:13px;padding:7px 14px">🛡️ ارسال برای تأیید</button></form>';
			}
			echo '</div>';
		}
	}

	/** راهنماییِ سازنده برای تولیدکننده بر اساسِ ضعیف‌ترین محور */
	private static function creator_tip( array $m ): string {
		if ( ($m['rating_count'] ?? 0) === 0 && ($m['uses'] ?? 0) < 3 ) return 'هنوز داده‌ی کافی نیست؛ با معرفیِ اثرت به مربیان، بازخورد جمع کن.';
		$axes = [
			'کیفیتِ تجربه' => min(100,(float)($m['avg_quality']??0)),
			'اثرِ رشد'      => min(100,(float)($m['growth_rate']??0)*100),
			'رضایت'         => ($m['satisfaction']??0)>0 ? ($m['satisfaction']/5*100) : 50,
		];
		asort( $axes );
		$weak = array_key_first( $axes );
		$tips = [
			'کیفیتِ تجربه' => 'بازیِ درس‌نامه را جذاب‌تر و تعاملی‌تر کن تا عملکردِ یادگیرندگان بالاتر رود.',
			'اثرِ رشد'      => 'چالش‌های دنیای واقعی اضافه کن تا رشد از صفحه به رفتار برسد و مربیان بیشتر تأیید کنند.',
			'رضایت'         => 'به بازخوردها پاسخ بده و نقاطِ مبهم را روشن‌تر کن تا رضایت بالا برود.',
		];
		return $tips[$weak] ?? '';
	}

	private static function validator_queue(): void {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT c.*, u.display_name AS author FROM {$wpdb->prefix}stp_courses c LEFT JOIN {$wpdb->users} u ON u.ID=c.created_by WHERE c.validation_status='pending' ORDER BY c.id DESC" ) ?: [];
		echo '<h4 style="color:var(--stp-green-dd)">🛡️ صفِ بازبینی</h4>';
		foreach ( $rows as $c ) {
			echo '<div class="stp-c-card"><strong>'.esc_html($c->title).'</strong>'
			   . '<div style="font-size:12px;color:var(--stp-muted);margin:4px 0 8px">تولیدکننده: '.esc_html($c->author ?: '—').'</div>'
			   . '<form method="post" action="'.admin_url('admin-post.php').'">'
			   . wp_nonce_field('stp_validate','_wpnonce',true,false)
			   . '<input type="hidden" name="action" value="stp_validate_action"><input type="hidden" name="course_id" value="'.(int)$c->id.'">'
			   . '<textarea name="note" rows="2" placeholder="یادداشت..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:6px"></textarea>'
			   . '<div style="display:flex;gap:6px;flex-wrap:wrap">'
			   . '<button name="decision" value="approve" class="stp-c-btn" style="font-size:13px;padding:7px 12px">✅ تأیید</button>'
			   . '<button name="decision" value="needs_edit" class="stp-c-btn" style="font-size:13px;padding:7px 12px;background:#b8860b">✍️ اصلاح</button>'
			   . '<button name="decision" value="reject" class="stp-c-btn" style="font-size:13px;padding:7px 12px;background:#c0392b">❌ رد</button>'
			   . '</div></form></div>';
		}

		// درس‌های تکی که برایِ تأیید ارسال شده‌اند (جدا از کلِ دوره)
		$lrows = $wpdb->get_results(
			"SELECT l.*, c.title AS course_title, u.display_name AS author
			 FROM {$wpdb->prefix}stp_lessons l
			 JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id
			 LEFT JOIN {$wpdb->users} u ON u.ID=c.created_by
			 WHERE l.validation_status='pending' ORDER BY l.id DESC"
		) ?: [];
		if ( $lrows ) {
			echo '<h4 style="color:var(--stp-green-dd);margin-top:18px">📄 درس‌های تکیِ در‌انتظار</h4>';
			foreach ( $lrows as $l ) {
				echo '<div class="stp-c-card"><strong>'.esc_html($l->title).'</strong>'
				   . '<div style="font-size:12px;color:var(--stp-muted);margin:4px 0 8px">درختِ «'.esc_html($l->course_title).'» — تولیدکننده: '.esc_html($l->author ?: '—').'</div>';
				$review_content = class_exists('STP_Content_Revisions')
					? STP_Content_Revisions::get_reader_content( (int) $l->id, true )
					: (string) $l->content_html;
				if ( trim($review_content) !== '' ) {
					echo '<iframe sandbox="allow-scripts" style="width:100%;height:280px;border:1px solid var(--stp-line);border-radius:8px;margin-bottom:8px" srcdoc="'.esc_attr($review_content).'"></iframe>';
				}
				echo '<form method="post" action="'.admin_url('admin-post.php').'">'
				   . wp_nonce_field('stp_validate_lesson','_wpnonce',true,false)
				   . '<input type="hidden" name="action" value="stp_validate_lesson_action"><input type="hidden" name="lesson_id" value="'.(int)$l->id.'">'
				   . '<textarea name="note" rows="2" placeholder="یادداشت..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:6px"></textarea>'
				   . '<div style="display:flex;gap:6px;flex-wrap:wrap">'
				   . '<button name="decision" value="approve" class="stp-c-btn" style="font-size:13px;padding:7px 12px">✅ تأیید</button>'
				   . '<button name="decision" value="needs_edit" class="stp-c-btn" style="font-size:13px;padding:7px 12px;background:#b8860b">✍️ اصلاح</button>'
				   . '<button name="decision" value="reject" class="stp-c-btn" style="font-size:13px;padding:7px 12px;background:#c0392b">❌ رد</button>'
				   . '</div></form></div>';
			}
		}

		if ( ! $rows && ! $lrows ) {
			echo '<div class="stp-c-card" style="color:var(--stp-muted)">صف خالی است. 🌿</div>';
		}
	}

	private static function admin_overview(): void {
		echo '<div class="stp-c-card" style="text-align:center"><div style="font-size:38px">🌳</div>'
		   . '<h3>نمای کلانِ پلتفرم</h3><p style="color:var(--stp-muted);font-size:13px">برای مدیریتِ کامل، به پنل مدیریت بروید.</p>'
		   . '<a class="stp-c-btn" href="'.admin_url('admin.php?page=stp-dashboard').'">⚙️ پنل مدیریت</a></div>';
	}

	private static function admin_links(): void {
		$links = [
			['stp-users','👤','کاربران و نقش‌ها'], ['stp-courses','📚','دوره‌ها'],
			['stp-validate','🛡️','بازبینی ناظر'], ['stp-economy','💎','اقتصاد و وقف'],
			['stp-wizard','🚀','شروع به کار'],
		];
		foreach ( $links as $l ) {
			echo '<a class="stp-c-card" href="'.admin_url('admin.php?page='.$l[0]).'" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit">'
			   . '<span style="font-size:22px">'.$l[1].'</span><span>'.esc_html($l[2]).'</span></a>';
		}
	}

	/* ── درخواستِ نقش (پیشنهادِ کاربر، در انتظارِ تأیید) ──────────── */
	public static function handle_role_request(): void {
		if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
		check_admin_referer('stp_role_request');
		$uid  = get_current_user_id();
		$role = sanitize_key( $_POST['role'] ?? '' );
		$allowed = ['stp_parent','stp_creator','stp_coach','stp_validator'];
		if ( in_array($role,$allowed,true) ) {
			update_user_meta( $uid, 'stp_role_request', [
				'role'        => $role,
				'child_login' => sanitize_text_field( $_POST['child_login'] ?? '' ),
				'note'        => sanitize_text_field( $_POST['note'] ?? '' ),
				'status'      => 'pending',
				'at'          => current_time('mysql'),
			] );
		}
		wp_safe_redirect( wp_get_referer() ?: home_url('/') );
		exit;
	}

	/* ── ادیتورِ درس‌ها (فرانت) ──────────────────────────────────── */
	/** نوارِ پیشرفتِ ویزاردِ تولیدِ محتوا — همه‌جا یکسان، تا مسیر برای تولیدکننده روشن بماند */
	private static function wizard_steps( int $current ): void {
		$steps = [1=>'دوره و تصویر', 2=>'افزودنِ درس‌ها', 3=>'محتوای درس', 4=>'طرحِ درس', 5=>'بازبینی و ارسال'];
		echo '<div style="display:flex;gap:4px;margin-bottom:14px;overflow-x:auto">';
		foreach ( $steps as $n => $label ) {
			$state = $n < $current ? 'done' : ( $n === $current ? 'now' : 'later' );
			$bg = $state==='done' ? 'var(--stp-green)' : ( $state==='now' ? 'var(--stp-gold,#d4a017)' : '#e9edea' );
			$fg = $state==='later' ? '#94a396' : '#fff';
			echo '<div style="flex:1;min-width:70px;text-align:center;background:'.$bg.';color:'.$fg.';border-radius:8px;padding:6px 4px;font-size:10.5px;font-weight:700">'
			   . ($state==='done'?'✓ ':'').$n.'. '.esc_html($label).'</div>';
		}
		echo '</div>';
	}

	private static function edit_course_screen(): void {
		global $wpdb;
		$cid = intval( $_GET['cid'] ?? 0 );
		if ( ! $cid || ! self::owns_course($cid) ) { echo '<div class="stp-c-card">دسترسی به این دوره ندارید.</div>'; return; }
		$course  = STP_DB_V2::get_course($cid);
		$lessons = $wpdb->get_results( $wpdb->prepare(
			"SELECT id,lesson_number,title,stage,content_html FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d ORDER BY lesson_number", $cid
		) ) ?: [];
		echo '<a href="'.esc_url(self::link('workshop')).'" style="font-size:13px;color:var(--stp-green-d);text-decoration:none">→ بازگشت به مسیر تولید</a>';

        self::wizard_steps( $lessons ? 2 : 1 );

        if ( isset( $_GET['created'] ) ) {
            echo '<div class="stp-c-card" style="border-right:4px solid var(--stp-green);color:var(--stp-green-dd)">✅ پیش‌نویس ساخته شد. حالا مشخصات اثر و تصویر جلد را تکمیل کن و سپس به ساخت درس‌ها برو.</div>';
        }

		echo '<h4 style="color:var(--stp-green-dd)">📝 درس‌های «'.esc_html($course ? $course->title : '').'»</h4>';

		// ── گامِ ۱: تصویرِ جلدِ دوره ──
		$cover_nonce = wp_create_nonce('stp_upload_media');
		echo '<div class="stp-c-card">'
		   . '<h4 style="margin:0 0 8px">🖼️ تصویرِ جلدِ دوره</h4>';
		if ( ! empty($course->cover_image) ) {
			echo '<img src="'.esc_url($course->cover_image).'" style="max-width:100%;max-height:160px;border-radius:8px;margin-bottom:8px;display:block">';
		}
		echo '<input type="file" id="stp-cover-file" accept="image/*" style="margin-bottom:8px">'
		   . '<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 14px" onclick="stpUploadCover('.$cid.',\'' . $cover_nonce . '\')">آپلود و تنظیمِ تصویرِ جلد</button>'
		   . '<div id="stp-cover-result" style="margin-top:6px;font-size:12px"></div>'
		   . '</div>
		<script>
		function stpUploadCover(cid, nonce){
			var f = document.getElementById("stp-cover-file").files[0];
			if(!f){ return; }
			var fd = new FormData();
			fd.append("action","stp_upload_media"); fd.append("nonce",nonce); fd.append("file",f);
			document.getElementById("stp-cover-result").textContent = "در حال آپلود...";
			fetch("'.admin_url('admin-ajax.php').'", {method:"POST", body:fd, credentials:"same-origin"})
			.then(r=>r.json()).then(d=>{
				if(!d.success){ document.getElementById("stp-cover-result").textContent="❌ "+(d.data||"خطا"); return; }
				var fd2 = new FormData();
				fd2.append("action","stp_creator_set_cover"); fd2.append("nonce", nonce);
				fd2.append("course_id", cid); fd2.append("cover_url", d.data.url);
				fetch("'.admin_url('admin-ajax.php').'", {method:"POST", body:fd2, credentials:"same-origin"})
				.then(r=>r.json()).then(function(){ location.reload(); });
			});
		}
		</script>';

		// نوارِ آمادگیِ کلی
		$total = count($lessons); $ready_count = 0;
		foreach ( $lessons as $lchk ) {
			$has_c = trim((string)$lchk->content_html) !== '';
			$pr = $wpdb->get_row( $wpdb->prepare(
				"SELECT learner_profile,goals,expected_output,emotional_map,probable_questions,
				        understanding_signals,real_world_bridge,between_session_task,approval_criteria,mother_ayah
				 FROM {$wpdb->prefix}stp_lesson_plans WHERE lesson_id=%d", $lchk->id ) );
			$pf = 0; if ( $pr ) foreach ( (array)$pr as $v ) if ( trim((string)$v) !== '' ) $pf++;
			if ( $has_c && $pf >= 7 ) $ready_count++;
		}
		if ( $total > 0 ) {
			$all_ready = $ready_count === $total;
			echo '<div class="stp-c-card" style="border-right:4px solid '.($all_ready?'var(--stp-green)':'#d4a017').'">'
			   . ($all_ready
			      ? '✅ همه‌ی '.$total.' درس آماده‌اند (محتوا + طرحِ درس کامل). می‌توانی برای تأیید ارسال کنی.'
			      : '⏳ '.$ready_count.' از '.$total.' درس کامل است. برای هر درسِ ناقص، هم «محتوای HTML» و هم «طرحِ درس» را کامل کن.')
			   . '</div>';
		}

		foreach ( $lessons as $l ) {
			$has = trim((string)$l->content_html) !== '';
			$plan_row = $wpdb->get_row( $wpdb->prepare(
				"SELECT learner_profile,goals,expected_output,emotional_map,probable_questions,
				        understanding_signals,real_world_bridge,between_session_task,approval_criteria,mother_ayah
				 FROM {$wpdb->prefix}stp_lesson_plans WHERE lesson_id=%d", $l->id ) );
			$plan_filled = 0;
			if ( $plan_row ) foreach ( (array)$plan_row as $v ) if ( trim((string)$v) !== '' ) $plan_filled++;
			$has_plan = $plan_filled >= 6; // اکثرِ فیلدها پر شده باشد
			echo '<div class="stp-c-card" style="display:flex;align-items:center;gap:8px">'
			   . '<span style="flex:1"><strong>'.esc_html($l->lesson_number.'. '.$l->title).'</strong><br>'
			   . '<span class="stp-c-pill" style="background:'.($has?'var(--stp-green-l)':'#f0f0f0').';color:'.($has?'var(--stp-green-dd)':'#888').'">'.($has?'✅ محتوا':'❌ محتوا').'</span> '
			   . '<span class="stp-c-pill" style="background:'.($has_plan?'var(--stp-green-l)':'#f0f0f0').';color:'.($has_plan?'var(--stp-green-dd)':'#888').'">'.($has_plan?'✅ طرحِ درس':'❌ طرحِ درس ('.$plan_filled.'/۹)').'</span></span>'
			   . '<a class="stp-c-btn" href="'.esc_url(self::link('edit_lesson').'&lid='.(int)$l->id).'" style="font-size:12px;padding:6px 12px">ویرایش</a>'
			   . '</div>';
		}

		// افزودنِ درس
		echo '<div class="stp-c-card"><h4 style="margin:0 0 8px">➕ افزودنِ درس</h4>'
		   . '<form method="post" action="'.admin_url('admin-post.php').'">'
		   . wp_nonce_field('stp_lesson_edit','_wpnonce',true,false)
		   . '<input type="hidden" name="action" value="stp_creator_add_lesson"><input type="hidden" name="course_id" value="'.$cid.'">'
		   . '<input type="hidden" name="return_url" value="'.esc_url(self::link('edit_course').'&cid='.$cid).'">'
		   . '<input type="text" name="title" placeholder="عنوانِ درس" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">'
		   . '<select name="stage" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">'
		   . '<option value="awakening">بیداری</option><option value="recognition">شناخت</option><option value="practice">تمرین</option><option value="consolidation">تثبیت</option></select>'
		   . '<button class="stp-c-btn">افزودنِ درس</button></form></div>';
	}

	private static function edit_lesson_screen(): void {
		global $wpdb;
		$lid = intval( $_GET['lid'] ?? 0 );
		$lesson = $lid ? $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id=%d",$lid) ) : null;
		if ( ! $lesson || ! self::owns_course((int)$lesson->course_id) ) { echo '<div class="stp-c-card">دسترسی ندارید.</div>'; return; }
		$nonce_media = wp_create_nonce('stp_upload_media');
		?>
		<a href="<?php echo esc_url(self::link('edit_course').'&cid='.(int)$lesson->course_id); ?>" style="font-size:13px;color:var(--stp-green-d);text-decoration:none">→ بازگشت به درس‌ها</a>

			<?php self::wizard_steps( trim((string)$lesson->content_html)==='' ? 3 : 4 ); ?>

			<?php $age_group = (string) $wpdb->get_var( $wpdb->prepare( "SELECT age_group FROM {$wpdb->prefix}stp_courses WHERE id=%d", (int) $lesson->course_id ) ); $age_template = class_exists('STP_Age_Templates') ? STP_Age_Templates::get($age_group) : null; if ( $age_template ) : ?>
			<div class="stp-c-card" style="border-right:4px solid #2e7d32;background:#f0f7f2;font-size:12.5px">
				<strong>🎯 قالب سنی فعال: <?php echo esc_html($age_template['label'].' — '.$age_template['name']); ?></strong><br>
				<span><?php echo esc_html($age_template['tone']); ?> · هدف طراحیِ زمان (آزمون‌نشده): <?php echo esc_html($age_template['duration']); ?></span><br>
				<span style="color:var(--stp-muted)">ترتیب پیشنهادی: <?php echo esc_html($age_template['steps']); ?></span>
			</div>
			<?php endif; ?>

			<h4 style="color:var(--stp-green-dd)">✏️ ویرایشِ درس</h4>

		<?php
		$vstatus = $lesson->validation_status ?? 'draft';
		$vlabels = ['draft'=>['پیش‌نویس','#888'], 'pending'=>['⏳ در‌انتظارِ بازبینی','#d4a017'], 'approved'=>['✅ تأییدشده','var(--stp-green-dd)'], 'needs_edit'=>['✍️ نیازِ به اصلاح','#b8860b'], 'rejected'=>['❌ ردشده','#c0392b']];
		list($vlabel,$vcolor) = $vlabels[$vstatus] ?? $vlabels['draft'];
		?>
		<div class="stp-c-card" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
			<span style="flex:1;font-size:12.5px">وضعیتِ تأییدِ این درس: <strong style="color:<?php echo $vcolor; ?>"><?php echo esc_html($vlabel); ?></strong></span>
			<?php if ( in_array($vstatus,['draft','needs_edit','rejected'],true) && trim((string)$lesson->content_html)!=='' ): ?>
				<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
					<?php wp_nonce_field('stp_submit_lesson'); ?>
					<input type="hidden" name="action" value="stp_creator_submit_lesson">
					<input type="hidden" name="lesson_id" value="<?php echo (int)$lesson->id; ?>">
					<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
					<button class="stp-c-btn" style="font-size:12px;padding:6px 14px">🛡️ ارسالِ همین درس برایِ تأیید</button>
				</form>
			<?php endif; ?>
		</div>
		<?php if ( $vstatus !== 'draft' && ! empty($lesson->validator_note) ): ?>
			<div class="stp-c-card" style="border-right:4px solid <?php echo $vcolor; ?>;font-size:12.5px">🛡️ یادداشتِ ناظر: <?php echo esc_html($lesson->validator_note); ?></div>
		<?php endif; ?>
		<?php if ( isset($_GET['submitted']) ): ?>
			<div class="stp-c-card" style="border-right:4px solid var(--stp-green);color:var(--stp-green-dd)">✅ این درس برایِ بازبینیِ ناظر ارسال شد.</div>
		<?php endif; ?>

		<?php if ( isset($_GET['is_new']) ): ?>
			<div class="stp-c-card" style="border-right:4px solid var(--stp-gold,#d4a017)">
				👋 درست ساخته شد! حالا محتوای بازیِ تعاملی را زیر بنویس (یا از دستیارِ هوش مصنوعی با پرامپتِ راهنما بگیر)، سپس طرحِ درس را کامل کن.
			</div>
		<?php endif; ?>

			<?php if ( isset($_GET['saved']) ): ?>
				<div class="stp-c-card" style="border-right:4px solid var(--stp-green);color:var(--stp-green-dd)">
					✅ <?php echo intval($_GET['saved'])===2 ? 'طرحِ درس ذخیره شد.' : 'محتوای درس ذخیره شد.'; ?>
				<?php if ( intval($_GET['saved'])===1 ): ?>
					<a href="#stp-plan-anchor" style="color:var(--stp-green-dd);font-weight:700">← حالا طرحِ درس را کامل کن</a>
				<?php else: ?>
					<a href="<?php echo esc_url(self::link('edit_course').'&cid='.(int)$lesson->course_id); ?>" style="color:var(--stp-green-dd);font-weight:700">← بازگشت برای افزودنِ درسِ بعدی یا ارسال برای تأیید</a>
				<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( isset($_GET['ai_imported']) ): ?>
				<div class="stp-c-card" style="border-right:4px solid var(--stp-green);color:var(--stp-green-dd)">
					✅ بستهٔ هوش مصنوعی وارد شد و به‌صورت یک revision پیش‌نویس ذخیره شد. اکنون پیش‌نمایش را بررسی و برای تأیید ارسال کن.
				</div>
				<?php elseif ( isset($_GET['ai_error']) ): ?>
					<div class="stp-c-card" style="border-right:4px solid #c0392b;color:#8a1f11">
						❌ <?php echo esc_html( rawurldecode( (string) wp_unslash( $_GET['ai_error'] ) ) ); ?>
					</div>
				<?php endif; ?>

			<?php $ai_course = STP_DB_V2::get_course( (int) $lesson->course_id ); ?>
			<div class="stp-c-card" id="stp-ai-workshop-card" style="border-right:4px solid #6f42c1">
					<h4 style="margin:0 0 4px">🎮 مسیر ساخت بازی: هدف ← قالب ← ساخت ← پیش‌نمایش ← بازبینی انسانی</h4>
						<p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px">
							هدف و موقعیت را کوتاه مشخص کن؛ دستور آماده را کپی کن و به دستیار هوش مصنوعی بده. بستهٔ ساختاریافته فقط پس از اعتبارسنجی وارد می‌شود و تا تأیید ناظر، پیش‌نویس می‌ماند.
				</p>
				<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-bottom:8px;padding:8px 10px;background:#faf7ff;border:1px solid #e2d5f5;border-radius:8px">
					<label for="stp-ai-series" style="font-size:12px;font-weight:600">🎮 شروع سریع از یک سری بازی:</label>
					<select id="stp-ai-series" style="min-width:220px;border:1px solid #cdb8e8;border-radius:7px;padding:6px;font-size:12px">
						<option value="">— یک نمونهٔ آماده برای پر کردن فرم —</option>
						<option value="kindness">🌱 زنجیرهٔ مهربانی</option>
						<option value="gratitude">🌿 مأموریت قدردانی</option>
						<option value="honesty">🧭 قطب‌نمای راستگویی</option>
						<option value="patience">⏳ بازی نوبت و صبر</option>
						<option value="responsibility">🛠️ امانت‌دار کوچک</option>
						<option value="forgiveness">🤝 پل آشتی</option>
					</select>
					<button type="button" class="stp-c-btn" style="font-size:11px;padding:6px 10px;background:#8a5bb3" onclick="stpApplyAISeries()">پر کردن فرم</button>
					<span style="font-size:11px;color:var(--stp-muted)">قالب فقط فرم را پر می‌کند؛ آیه و خروجی نهایی همچنان باید توسط ناظر بررسی شود.</span>
					<span style="font-size:11px;color:#6f42c1;background:#faf7ff;border-radius:6px;padding:4px 7px">برای داستان شاخه‌ای با انتخاب‌های واقعی، از «ویرایشگر گراف روایت شاخه‌ای» پایین‌تر استفاده کنید.</span>
				</div>
					<?php $ai_defaults = [ 'age_group' => (string) ( $ai_course->age_group ?? '7-9' ), 'ethical_concept' => '', 'behavioral_outcome' => '', 'real_life_situation' => '', 'game_format' => 'پازل محیطی و تقسیم منبع مشترک', 'quran_anchor' => 'متن و مرجع فقط پس از بررسی انسانی تکمیل شود.' ]; ?>
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:6px;margin-bottom:8px">
					<?php foreach ( [
						'age_group'=>'گروه سنی', 'ethical_concept'=>'مفهوم اخلاقی', 'behavioral_outcome'=>'رفتار قابل مشاهده',
						'real_life_situation'=>'موقعیت واقعی', 'game_format'=>'نوع بازی', 'quran_anchor'=>'آیه یا سورهٔ پیشنهادی'
					] as $ai_key => $ai_label ) : ?>
						<input type="text" data-stp-ai-key="<?php echo esc_attr($ai_key); ?>" value="<?php echo esc_attr( $ai_defaults[ $ai_key ] ?? '' ); ?>" placeholder="<?php echo esc_attr($ai_label); ?>" style="width:100%;border:1px solid var(--stp-line);border-radius:7px;padding:7px;font-size:12px">
					<?php endforeach; ?>
				</div>
						<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px;background:#6f42c1;margin-bottom:8px" onclick="stpBuildAIPrompt()">⚙️ ساخت دستور از فرم کوتاه</button>
					<textarea id="stp-ai-prompt" rows="8" readonly dir="ltr" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;font-size:11px;font-family:monospace"><?php echo esc_textarea( STP_AI_Workshop::prompt( [ 'lesson_title' => $lesson->title, 'course_title' => (string) ( $ai_course->title ?? '' ), 'age_group' => $ai_defaults['age_group'], 'ethical_concept' => '[ETHICAL_CONCEPT]', 'behavioral_outcome' => '[BEHAVIORAL_OUTCOME]', 'real_life_situation' => '[REAL_LIFE_SITUATION]', 'game_format' => $ai_defaults['game_format'], 'quran_anchor' => $ai_defaults['quran_anchor'] ] ) ); ?></textarea>
				<script>
				var stpAISeries = <?php echo wp_json_encode( [
					'kindness' => [ 'age_group'=>'7-9', 'ethical_concept'=>'مهربانی و همدلی', 'behavioral_outcome'=>'دانش‌آموز در یک موقعیت روزمره راهی برای همراه‌کردن دیگران انتخاب می‌کند.', 'real_life_situation'=>'در زنگ تفریح، یک هم‌کلاسی تنها مانده و گروه برای بازی آماده می‌شود.', 'game_format'=>'انتخاب اخلاقی و پیامد قابل مشاهده', 'quran_anchor'=>'مفهوم نیکی و رفتار شایسته؛ متن و مرجع پس از بررسی ناظر تکمیل شود.' ],
					'gratitude' => [ 'age_group'=>'7-10', 'ethical_concept'=>'شکرگزاری و قدردانی عملی', 'behavioral_outcome'=>'دانش‌آموز یک کار کوچک و محترمانه برای قدردانی از زحمت دیگران انتخاب می‌کند.', 'real_life_situation'=>'در خانه یا مدرسه، کسی برای آسایش تو کاری انجام داده اما هنوز از او تشکر نکرده‌ای.', 'game_format'=>'مأموریت کوتاه و انتخاب مسیر', 'quran_anchor'=>'مفهوم شکرگزاری؛ متن و مرجع پس از بررسی ناظر تکمیل شود.' ],
					'honesty' => [ 'age_group'=>'10-12', 'ethical_concept'=>'راستگویی و امانت در گفتار', 'behavioral_outcome'=>'دانش‌آموز در یک موقعیت دشوار، گفتن حقیقت محترمانه را از پنهان‌کاری تشخیص می‌دهد.', 'real_life_situation'=>'در بازی گروهی اشتباهی رخ داده و فقط تو می‌دانی چه اتفاقی افتاده است.', 'game_format'=>'قطب‌نمای انتخاب و بازخورد', 'quran_anchor'=>'مفهوم راستگویی؛ متن و مرجع پس از بررسی ناظر تکمیل شود.' ],
					'patience' => [ 'age_group'=>'7-10', 'ethical_concept'=>'صبر و رعایت نوبت', 'behavioral_outcome'=>'دانش‌آموز هنگام انتظار، یک واکنش آرام و منصفانه انتخاب می‌کند.', 'real_life_situation'=>'چند نفر منتظر نوبت بازی یا استفاده از یک وسیله هستند و زمان انتظار طولانی شده است.', 'game_format'=>'بازی نوبتی و چالش زمان', 'quran_anchor'=>'مفهوم صبر؛ متن و مرجع پس از بررسی ناظر تکمیل شود.' ],
					'responsibility' => [ 'age_group'=>'10-14', 'ethical_concept'=>'مسئولیت‌پذیری و امانت‌داری', 'behavioral_outcome'=>'دانش‌آموز برای نگهداری و بازگرداندن یک وسیلهٔ امانتی تصمیم درست می‌گیرد.', 'real_life_situation'=>'دوستت وسیله‌ای را برای مدتی به تو سپرده و حالا آن وسیله آسیب دیده یا گم شده است.', 'game_format'=>'کارآگاه انتخاب و حل مسئله', 'quran_anchor'=>'مفهوم امانت‌داری؛ متن و مرجع پس از بررسی ناظر تکمیل شود.' ],
					'forgiveness' => [ 'age_group'=>'12-16', 'ethical_concept'=>'گذشت و اصلاح رابطه', 'behavioral_outcome'=>'دانش‌آموز میان انتقام، گفت‌وگوی محترمانه و درخواست اصلاح تفاوت می‌گذارد.', 'real_life_situation'=>'دوستت حرفی زده که ناراحتت کرده و روز بعد دوباره با هم روبه‌رو می‌شوید.', 'game_format'=>'شبیه‌سازی گفت‌وگو و انتخاب پاسخ', 'quran_anchor'=>'مفهوم گذشت و اصلاح؛ متن و مرجع پس از بررسی ناظر تکمیل شود.' ],
					], JSON_UNESCAPED_UNICODE ); ?>;
					var stpAIPromptTemplate = document.getElementById('stp-ai-prompt').value;
					function stpApplyAISeries(){
					var key=document.getElementById('stp-ai-series').value, preset=stpAISeries[key]; if(!preset) return;
					document.querySelectorAll('[data-stp-ai-key]').forEach(function(el){ var k=el.getAttribute('data-stp-ai-key'); if(preset[k]!==undefined) el.value=preset[k]; });
					stpBuildAIPrompt();
				}
					function stpBuildAIPrompt(){
						var ta=document.getElementById('stp-ai-prompt'); if(!ta) return;
						ta.value = stpAIPromptTemplate;
						document.querySelectorAll('[data-stp-ai-key]').forEach(function(el){
						var key=String(el.getAttribute('data-stp-ai-key')||'').toUpperCase();
						var re=new RegExp('\\['+key+'\\]','g'); ta.value=ta.value.replace(re, el.value.trim()||'['+key+']');
						});
					}
					stpBuildAIPrompt();
					</script>
					<form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="margin-top:10px">
					<details>
					<summary style="cursor:pointer;font-weight:700;font-size:13px">ورود JSON بسته از دستیار بیرونی (پیشرفته)</summary>
					<p style="font-size:12px;color:var(--stp-muted)">فقط JSON ساختاریافته پذیرفته می‌شود؛ HTML و JavaScript دلخواه اجرا نمی‌شوند.</p>
						<?php wp_nonce_field('stp_ai_import'); ?>
					<input type="hidden" name="action" value="stp_creator_import_ai_package">
					<input type="hidden" name="lesson_id" value="<?php echo (int) $lesson->id; ?>">
					<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson').'&lid='.(int)$lesson->id ); ?>">
					<label for="stp-ai-package-json" style="font-size:13px;font-weight:600;display:block;margin-bottom:5px">JSON بستهٔ بازی</label>
						<textarea name="package_json" id="stp-ai-package-json" rows="10" dir="ltr" required placeholder="خروجی JSON دستیار هوش مصنوعی را اینجا بچسبان..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;font-family:monospace;font-size:11px"></textarea>
						<button class="stp-c-btn" style="background:#6f42c1;margin-top:8px">📥 ورود بسته و ساخت پیش‌نویس</button>
					</details>
					</form>
			</div>
			<?php
			$ai_preview_revision = class_exists('STP_Content_Revisions') ? STP_Content_Revisions::get_active_revision( (int) $lesson->id ) : null;
			$ai_preview = json_decode( (string) ( $ai_preview_revision->game_config ?? '' ), true );
			if ( is_array( $ai_preview ) && isset( $ai_preview['schema_version'] ) && $ai_preview['schema_version'] !== STP_Branching_Package::SCHEMA ):
				$ai_preview = STP_AI_Workshop::sanitize_package( $ai_preview, (int) $lesson->id );
				$ai_preview_dims = [];
				foreach ( (array) ( $ai_preview['skills'] ?? [] ) as $skill ) if ( ! empty( $skill['key'] ) ) $ai_preview_dims[ $skill['key'] ] = [ 'label' => $skill['label_fa'] ?: $skill['key'], 'icon' => $skill['icon'] ?: '•' ];
                $student_preview_html = STP_DB_V2::compile_game_html( [ 'schema_version' => $ai_preview['schema_version'], 'title' => $ai_preview['lesson_title_fa'], 'lesson_title_fa' => $ai_preview['lesson_title_fa'], 'dimensions' => $ai_preview_dims, 'lesson_id' => (int) $lesson->id, 'skill_id' => 0, 'steps' => $ai_preview['steps'] ], true );
				$ai_anchor = is_array( $ai_preview['quran_anchor'] ?? null ) ? $ai_preview['quran_anchor'] : [];
				$ai_action = is_array( $ai_preview['real_world_action'] ?? null ) ? $ai_preview['real_world_action'] : [];
			?>
			<div class="stp-c-card" style="border-right:4px solid #198754">
				<h4 style="margin:0 0 8px">👁️ پیش‌نمایش و کنترل آمادگی</h4>
				<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:8px;font-size:12.5px">
					<div style="background:#f7fbf7;border-radius:8px;padding:8px"><strong>دانش‌آموز</strong><br><?php echo esc_html( $ai_preview['lesson_title_fa'] ?? '' ); ?><br><span style="color:var(--stp-muted)"><?php echo count( (array) ( $ai_preview['steps'] ?? [] ) ); ?> مرحله، یک انتخاب و یک تأمل</span></div>
					<div style="background:#f7fbf7;border-radius:8px;padding:8px"><strong>مربی</strong><br><?php echo esc_html( implode( '، ', array_slice( (array) ( $ai_preview['mentor_evidence_labels_fa'] ?? [] ), 0, 4 ) ) ?: 'شواهد تعامل و تأمل پس از اجرا نمایش داده می‌شود.' ); ?></div>
					<div style="background:#f7fbf7;border-radius:8px;padding:8px"><strong>والد</strong><br><?php echo esc_html( $ai_preview['parent_summary_template_fa'] ?? 'خلاصهٔ کوتاه پس از اجرای درس ساخته می‌شود.' ); ?></div>
				</div>
					<p style="font-size:12px;margin:8px 0 0;color:#7a5b00;background:#fff8e1;padding:8px;border-radius:8px">بررسی قرآنی: <?php echo esc_html( (string) ( $ai_anchor['review_status'] ?? 'نیازمند بررسی انسانی' ) ); ?> — منبع: <?php echo esc_html( $ai_anchor['reference'] ?? 'ثبت نشده' ); ?><br>کنش واقعی: <?php echo esc_html( $ai_action['instruction_fa'] ?? 'ثبت نشده' ); ?></p>
				</div>
				<details class="stp-c-card" style="padding:0;overflow:hidden">
					<summary style="padding:12px;cursor:pointer;font-weight:700">اجرای پیش‌نمایش دانش‌آموز (بدون ذخیرهٔ نتیجه)</summary>
					<p style="margin:0 12px 8px;font-size:12px;color:var(--stp-muted)">این preview از schema پاک‌شده دوباره ساخته می‌شود؛ کد ورودی اجرا نمی‌شود. متن/منبع قرآنی همچنان نیازمند بازبینی انسانی است.</p>
					<div style="max-width:430px;margin:0 auto 12px;border:1px solid var(--stp-line);border-radius:16px;overflow:hidden">
						<iframe id="stp-ai-runtime-preview" title="پیش‌نمایش بازی برای دانش‌آموز" sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $student_preview_html ); ?>" style="display:block;width:100%;height:560px;border:0;background:#edf5ed"></iframe>
					</div>
						<div style="padding:0 12px 12px"><button type="button" class="stp-c-btn" onclick="var f=document.getElementById('stp-ai-runtime-preview');f.style.display='block';if(f.nextElementSibling&amp;&amp;f.nextElementSibling.dataset.stpGameExit)f.nextElementSibling.remove();f.srcdoc=f.srcdoc">شروع دوبارهٔ پیش‌نمایش</button></div>
				</details>
			<?php endif; ?>

			<?php
			$branch_revision = class_exists( 'STP_Content_Revisions' ) ? STP_Content_Revisions::get_active_revision( (int) $lesson->id ) : null;
			/* همه‌ی تصمیم‌های تب و دارایی‌های کارگاه باید پیش از خروجی HTML گرفته
			 * شوند تا هر دو پنل دقیقاً از یک بسته‌ی خام استفاده کنند. */
			$branch_raw = (string) ( $branch_revision->game_config ?? $lesson->game_config ?? '' );
			$branch_initial = json_decode( $branch_raw, true );
			$is_branching_package = is_array( $branch_initial ) && ( $branch_initial['schema_version'] ?? '' ) === STP_Branching_Package::SCHEMA;
			$lesson_default_tab = class_exists( 'STP_Lesson_Tabs' )
				? STP_Lesson_Tabs::default_tab( $branch_raw, $branch_initial, $is_branching_package )
				: 'advanced';
			$workshop_runtime = class_exists( 'STP_Lesson_Tabs' )
				? STP_Lesson_Tabs::inline_runtime( STP_PATH )
				: null;
			$workshop_runtime_json = $workshop_runtime
				? wp_json_encode( $workshop_runtime, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS )
				: false;
			/* قالب‌های آماده (مسیر C) — فقط برای «درس تازه»، نه درس موجود.
			   دلیل: درس موجود باید بی‌تغییر و دقیقاً همان‌طور که ذخیره شده باز شود.
			   اگر قالبی در دسترس باشد، خطر بازنویسی کار مربی پیش می‌آید. */
			$branch_templates        = [];
			$branch_template_default = '';
			if ( ! $is_branching_package && class_exists( 'STP_Game_Templates' ) ) {
				$branch_templates = STP_Game_Templates::packages();
				$branch_age       = (string) ( $ai_course->age_group ?? '' );
				$branch_template_default = $branch_age !== ''
					? STP_Game_Templates::default_choice_key( $branch_age )
					: STP_Game_Templates::DEFAULT_KEY;
			}
			?>
			<?php if ( sanitize_key( wp_unslash( $_GET['builder_error'] ?? '' ) ) === 'branching_editor_required' ) : ?>
				<div class="notice notice-warning" role="status"><p>این درس با schema 1.2 شاخه‌ای است؛ ذخیرهٔ فرم خطی برای جلوگیری از حذف مسیرها مسدود شد. ویرایش را در گراف‌نگار بالا انجام دهید.</p></div>
			<?php endif; ?>
			<div class="stp-lt" id="stp-lesson-tabs" data-default-tab="<?php echo esc_attr( $lesson_default_tab ); ?>">
				<div class="stp-lt-bar" role="tablist" aria-label="شیوهٔ ساخت داستان">
					<button type="button" role="tab" id="stp-lt-tab-workshop" aria-controls="stp-lt-panel-workshop" aria-selected="false" data-lt-tab="workshop">📖 کارگاه داستان</button>
					<button type="button" role="tab" id="stp-lt-tab-advanced" aria-controls="stp-lt-panel-advanced" aria-selected="false" data-lt-tab="advanced">🕸️ حالت پیشرفته</button>
				</div>
				<section class="stp-lt-panel" role="tabpanel" id="stp-lt-panel-workshop" aria-labelledby="stp-lt-tab-workshop" data-lt-panel="workshop">
					<div id="stp-story-workshop" data-runtime-css="<?php echo esc_url( STP_URL . 'public/css/stp-game-runtime.css' ); ?>" data-runtime-js="<?php echo esc_url( STP_URL . 'public/js/stp-game-runtime.js' ); ?>"></div>
				</section>
				<section class="stp-lt-panel" role="tabpanel" id="stp-lt-panel-advanced" aria-labelledby="stp-lt-tab-advanced" data-lt-panel="advanced">
					<?php if ( is_array( $branch_initial ) && isset( $branch_initial['steps'] ) && is_array( $branch_initial['steps'] ) ) : ?>
						<div class="stp-lt-warning" role="alert">⚠️ این درس از schema قدیمی است. ذخیره، آن را به ۱٫۲ تبدیل می‌کند.</div>
					<?php endif; ?>
					<details class="stp-c-card" id="stp-branching-card" style="border-right:4px solid #3b4bb8">
						<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">🕸️ ویرایشگر گراف روایت شاخه‌ای — schema 1.2</h4></summary>
						<p style="font-size:12px;color:var(--stp-muted);margin:8px 0">برای داستانی که انتخاب‌های واقعی و مسیرهای متفاوت دارد. نسخهٔ خطی پایین‌تر همچنان جداگانه در دسترس است؛ اگر بستهٔ 1.2 فعلی باشد، ذخیره از ویرایشگر خطی در سرور مسدود می‌شود.</p>
						<div id="stp-branching-editor" data-runtime-css="<?php echo esc_url( STP_URL . 'public/css/stp-game-runtime.css' ); ?>" data-runtime-js="<?php echo esc_url( STP_URL . 'public/js/stp-game-runtime.js' ); ?>"></div>
				<script>
				window.STP_BRANCHING_INITIAL = <?php echo wp_json_encode( $is_branching_package ? $branch_initial : [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS ); ?>;
				window.STP_BRANCHING_NONCE = <?php echo wp_json_encode( wp_create_nonce( 'stp_lesson_edit' ) ); ?>;
				window.STP_BRANCHING_LESSON_ID = <?php echo (int) $lesson->id; ?>;
				window.STP_BRANCHING_POST_URL = <?php echo wp_json_encode( admin_url( 'admin-post.php' ) ); ?>;
				/* قالب‌های آماده (مسیر C). فقط وقتی تزریق می‌شوند که درس، بستهٔ 1.2 نباشد؛
				   برای درس موجود، ویرایشگر باید **دقیقاً** همان بستهٔ خودش را باز کند و
				   هیچ قالبی نباید در دسترس باشد. */
				window.STP_BRANCHING_TEMPLATES = <?php echo wp_json_encode( $is_branching_package ? [] : $branch_templates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS ); ?>;
				window.STP_BRANCHING_TEMPLATE_DEFAULT = <?php echo wp_json_encode( $is_branching_package ? '' : $branch_template_default ); ?>;
				</script>
				<link rel="stylesheet" href="<?php echo esc_url( STP_URL . 'public/css/stp-branching-editor.css?ver=' . rawurlencode( STP_VERSION ) ); ?>">
				<script src="<?php echo esc_url( STP_URL . 'public/js/stp-graph-validator-v12.js?ver=' . rawurlencode( STP_VERSION ) ); ?>"></script>
				<script src="<?php echo esc_url( STP_URL . 'public/js/stp-branching-editor.js?ver=' . rawurlencode( STP_VERSION ) ); ?>"></script>
					</details>
			<?php if ( ! $is_branching_package ) : ?>
			<details class="stp-c-card" id="stp-builder-card">
				<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">🎮 ساخت دستی بازی با فرم — بدون کدنویسی</h4></summary>
				<p style="font-size:12px;color:var(--stp-muted);margin:8px 0 10px">برای ساخت یا ویرایش مرحله‌ای از فرم‌های زیر استفاده کن؛ ورود JSON فقط برای انتقال بسته از دستیار بیرونی است.</p>
			<h4 style="margin:0 0 4px">🧰 سازندهٔ مرحله‌ای بازی</h4>
			<p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px">
				گفت‌وگو، انتخاب، پیداکردنِ آیتم، پازل، جورکردن یا تأمل را اضافه و مرتب کن. برای هر گزینه، بازخورد کوتاه و محترمانه بنویس.
			</p>
			<div id="stp-builder-local-note" role="note" style="font-size:12px;color:#5b4a00;background:#fff8e1;border:1px solid #f0df9a;border-radius:8px;padding:9px 11px;margin:0 0 10px">در این نسخه مرحله‌ها به‌ترتیب اجرا می‌شوند؛ گزینه‌ها می‌توانند بازخورد متفاوت داشته باشند، اما هنوز مسیر داستانیِ شاخه‌ای نمی‌سازند. پیش‌نمایش محلی است و نتیجه‌ای ثبت نمی‌کند. ذخیره، محتوای درس را به‌روزرسانی می‌کند؛ درسِ قبلاً تأییدشده برای بازبینی دوباره به صف ناظر برمی‌گردد.</div>
			<p id="stp-builder-checks" role="status" aria-live="polite" aria-atomic="true" style="font-size:12px;color:var(--stp-muted);margin:0 0 8px"></p>
			<div id="stp-steps-list" style="margin-bottom:10px"></div>
			<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('dialogue')">💬 + گفت‌وگو</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('choice')">🤔 + انتخابِ اخلاقی</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('finder')">🔍 + پیداکردنِ آیتم</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('verse_puzzle')">🧩 + پازلِ آیه</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('reflection')">✍️ + تأمل</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('quiz')">❓ + آزمون دانستنی</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('match')">🔗 + جورکردن</button>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:6px 12px" onclick="stpAddStep('water_garden')">💧 + پازل تقسیم آب</button>
			</div>
			<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
				<button type="button" class="stp-c-btn" style="background:#198754" onclick="stpSaveBuilder()" aria-describedby="stp-builder-checks stp-builder-local-note">💾 ذخیرهٔ بازی</button>
				<button type="button" class="stp-c-btn" style="background:#6c757d" onclick="stpPreviewBuilder()" aria-describedby="stp-builder-local-note">👁️ پیش‌نمایش محلی</button>
				<span id="stp-builder-status" role="status" aria-live="polite" aria-atomic="true" style="font-size:12px;color:var(--stp-muted)"></span>
			</div>
				<iframe id="stp-builder-preview" sandbox="allow-scripts" title="پیش‌نمایش محلی سازندهٔ بازی؛ نتیجه ذخیره نمی‌شود" aria-describedby="stp-builder-local-note" tabindex="0" style="width:100%;height:520px;border:1px solid var(--stp-line);border-radius:10px;margin-top:10px;display:none"></iframe>
			</details>
			<?php endif; ?>
				</section>
			</div>
			<script>
			window.STP_WORKSHOP_INITIAL = <?php echo wp_json_encode( $is_branching_package ? $branch_initial : [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS ); ?>;
			window.STP_WORKSHOP_NONCE = <?php echo wp_json_encode( wp_create_nonce( 'stp_lesson_edit' ) ); ?>;
			window.STP_WORKSHOP_LESSON_ID = <?php echo (int) $lesson->id; ?>;
			window.STP_WORKSHOP_POST_URL = <?php echo wp_json_encode( admin_url( 'admin-post.php' ) ); ?>;
			</script>
			<?php if ( is_string( $workshop_runtime_json ) ) : ?>
			<script>window.STP_WORKSHOP_RUNTIME = <?php echo $workshop_runtime_json; ?>;</script>
			<?php endif; ?>
			<link rel="stylesheet" href="<?php echo esc_url( STP_URL . 'public/css/stp-story-workshop.css?ver=' . rawurlencode( STP_VERSION ) ); ?>">
			<script src="<?php echo esc_url( STP_URL . 'public/js/stp-story-workshop.js?ver=' . rawurlencode( STP_VERSION ) ); ?>"></script>
			<script src="<?php echo esc_url( STP_URL . 'public/js/stp-lesson-tabs.js?ver=' . rawurlencode( STP_VERSION ) ); ?>"></script>

			<?php
		$engine_revision = class_exists('STP_Content_Revisions') ? STP_Content_Revisions::get_active_revision( (int) $lesson->id ) : null;
		$engine_config = json_decode( (string) ( $engine_revision->game_config ?? '' ), true );
		if ( ! is_array( $engine_config ) || empty( $engine_config['slides'] ) ) $engine_config = [ 'title' => (string) $lesson->title, 'slides' => [ [ 'type' => 'content', 'title' => 'شروع درس', 'body' => 'متن آموزشی را اینجا بنویس.' ] ] ];
		?>
			<details class="stp-c-card" id="stp-lesson-engine-card" style="border-right:4px solid #3b4bb8">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">🧰 ابزارهای پیشرفته — موتور درس و HTML دستی</h4></summary>
			<div style="margin-top:8px">
			<h4 style="margin:0 0 4px">🧭 موتورِ کلاسِ زنده — درسِ تشخیصی</h4>
			<p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px">JSON ساختاریافته را وارد کن. این مسیر یک revision تازه می‌سازد و نسخهٔ تأییدشدهٔ قبلی را تا approval ناظر حفظ می‌کند.</p>
			<form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
				<?php wp_nonce_field('stp_lesson_engine_edit'); ?>
				<input type="hidden" name="action" value="stp_creator_save_lesson_engine">
				<input type="hidden" name="lesson_id" value="<?php echo (int) $lesson->id; ?>">
				<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
				<label for="stp-lesson-engine-json" style="font-size:13px;font-weight:600">پیکربندی JSON موتور درس</label>
				<textarea name="lesson_engine_json" id="stp-lesson-engine-json" rows="14" dir="ltr" required aria-describedby="stp-lesson-engine-help" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:10px;font-family:monospace;font-size:12px"><?php echo esc_textarea( wp_json_encode( $engine_config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ); ?></textarea>
				<p id="stp-lesson-engine-help" style="font-size:11.5px;color:var(--stp-muted);margin:5px 0">انواع اصلی: <code dir="ltr">content</code>، <code dir="ltr">steps</code>، <code dir="ltr">mcq</code>، <code dir="ltr">sort</code>، <code dir="ltr">order</code>، <code dir="ltr">input</code>، <code dir="ltr">poll</code> و <code dir="ltr">report</code>. متن دینی و برچسب‌های بدفهمی باید انسانی تهیه و پیش از approval بررسی شوند.</p>
				<button class="stp-c-btn" type="submit" style="background:#3b4bb8">💾 ذخیره به‌عنوان revision</button>
			</form>
			</div>
			</details>
			<details class="stp-c-card">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">📦 بارگذاریِ بسته‌ی کاملِ HTML (ZIP) — روشِ پیشرفته/دستی</h4></summary>
			<p style="font-size:12px;color:var(--stp-muted);margin:8px 0">برایِ بازی‌هایِ کاملاً سفارشی که «سازنده‌ی بازی» پوشش نمی‌دهد (مثلاً موتورِ دویدن یا زنگِ ضرب‌آهنگی)، فایلِ HTML به‌همراهِ عکس/صوت/ویدیو/CSS/JSِ مکمل را در یک ZIP بگذار. توجه: اگر این روش را استفاده کنی، محتوایِ «سازنده‌ی بازی» رونویسی می‌شود.</p>
			<input type="file" id="stp-zip-file" accept=".zip" style="margin-bottom:8px">
			<button type="button" class="stp-c-btn" style="font-size:13px;padding:7px 14px;background:#6f42c1" onclick="stpUploadZip()">بازکردن و جای‌گذاریِ خودکار</button>
			<div id="stp-zip-result" style="margin-top:8px;font-size:12px"></div>
		</details>

		<?php
		$media_history = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_lesson_media WHERE lesson_id=%d ORDER BY id DESC LIMIT 30", $lesson->id ) ) ?: [];
		if ( $media_history ):
		?>
		<details class="stp-c-card">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">🗂️ تاریخچه‌ی فایل‌های این درس <span class="stp-c-pill"><?php echo count($media_history); ?></span></h4></summary>
			<div style="margin-top:10px">
				<?php foreach ( $media_history as $m ): ?>
					<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--stp-line);font-size:12px">
						<span><?php echo esc_html($m->filename ?: '—'); ?> <span class="stp-c-pill"><?php echo esc_html($m->media_type); ?></span></span>
						<?php if ( $m->url ): ?>
							<a href="<?php echo esc_url($m->url); ?>" target="_blank" style="color:var(--stp-green-d)">مشاهده</a>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</details>
		<?php endif; ?>

		<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
			<?php wp_nonce_field('stp_lesson_edit'); ?>
			<input type="hidden" name="action" value="stp_creator_save_lesson">
			<input type="hidden" name="lesson_id" value="<?php echo (int)$lesson->id; ?>">
			<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
			<div class="stp-c-card">
				<label style="font-size:13px;font-weight:600">عنوان</label>
				<input type="text" name="title" value="<?php echo esc_attr($lesson->title); ?>" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin:6px 0 12px">
				<label style="font-size:13px;font-weight:600">مرحله</label>
				<select name="stage" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin:6px 0 12px">
					<?php foreach (['awakening'=>'بیداری','recognition'=>'شناخت','practice'=>'تمرین','consolidation'=>'تثبیت'] as $k=>$v): ?>
						<option value="<?php echo $k; ?>" <?php selected($lesson->stage,$k); ?>><?php echo $v; ?></option>
					<?php endforeach; ?>
				</select>
				<label style="font-size:13px;font-weight:600">قیمت (اعتبار) — ۰ یعنی رایگان/وقفی</label>
				<?php $cap = (int)(STP_Economy::settings()['price_cap'] ?? 0); $is_free = (int)($lesson->price ?? 0) === 0; ?>
				<input type="number" id="stp-price-input" name="price" min="0" value="<?php echo esc_attr($lesson->price ?? 0); ?>" <?php echo $is_free ? 'readonly' : ''; ?> style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin:6px 0 4px">
				<label style="font-size:12px;display:flex;align-items:center;gap:6px;margin:6px 0 4px;background:#fff8e1;border-radius:8px;padding:8px 10px">
					<input type="checkbox" id="stp-free-toggle" <?php checked($is_free); ?> onclick="var p=document.getElementById('stp-price-input'); if(this.checked){p.value=0;p.setAttribute('readonly','readonly');}else{p.removeAttribute('readonly');}">
					این درس را رایگان/وقفی کن
				</label>
				<p style="font-size:11px;color:#8a6d00;margin:0 0 12px">💡 پیشنهاد: درسِ اولِ هر دوره را رایگان بگذار — این کار خانواده‌ها را به امتحان‌کردنِ اثرِ تو ترغیب می‌کند و معمولاً به ثبت‌نامِ بیشتر در ادامه‌ی دوره می‌انجامد.
				<?php echo $cap>0 ? ' سقفِ مجازِ درسِ غیررایگان: '.number_format_i18n($cap).' (زیرِ نظارتِ مدیر/ناظر).' : ''; ?></p>
				<label style="font-size:13px;font-weight:600">ابعادِ سنجش (این درس چه چیزهایی را می‌سنجد؟)</label>
				<p style="font-size:11.5px;color:var(--stp-muted);margin:4px 0 8px">هر بازی، امتیازِ هرکدام از این ابعاد (۰ تا ۱۰۰) را برای کاربر می‌فرستد. این امتیازها در «کارنامه» به‌صورتِ نوارهای رنگی به کاربر، والد، و مربی نمایش داده می‌شوند — پس کلیدها را دقیق و همیشه یکسان بنویس (مثلاً همیشه <code>empathy</code>، نه یک‌بار <code>empathy</code> و بارِ دیگر <code>Empathy</code>).</p>
				<p style="font-size:11.5px;color:var(--stp-muted);margin:4px 0">هر خط یک بُعد: <code dir="ltr">کلید | برچسبِ فارسی | آیکون</code> — مثال: <code dir="ltr">empathy | همدلی | 💗</code>. کلید باید با همان چیزی که بازی می‌فرستد یکی باشد.</p>
				<?php
					$dims = json_decode( (string)($lesson->dimensions ?? ''), true );
					if ( ! is_array($dims) ) $dims = [];
				?>
				<div id="stp-dims-rows" style="margin-bottom:8px"></div>
				<button type="button" class="stp-c-btn" style="font-size:12px;padding:5px 12px;background:#6c757d;margin-bottom:8px" onclick="stpAddDim('','','🔹')">+ ردیفِ تازه</button>
				<textarea name="dimensions" id="stp-dims" style="display:none"></textarea>
				<p style="font-size:11.5px;color:var(--stp-muted);margin:0 0 4px">افزودنِ سریع:</p>
				<div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:12px">
					<?php foreach ([
						'empathy|همدلی|💗','altruism|ایثار|🤲','honesty|صداقت|🕊️','courage|شجاعت|🦁',
						'patience|صبر|🌿','responsibility|مسئولیت‌پذیری|🎯',
					] as $qd): list($qk,$ql,$qi) = explode('|',$qd); ?>
						<button type="button" class="stp-c-btn" style="font-size:11px;padding:4px 10px;background:#6c757d" onclick="stpAddDim('<?php echo esc_js($qk); ?>','<?php echo esc_js($ql); ?>','<?php echo esc_js($qi); ?>')"><?php echo esc_html($qi.' '.$ql); ?></button>
					<?php endforeach; ?>
				</div>
				<script>var STP_DIMS_INITIAL = <?php echo wp_json_encode( $dims, JSON_UNESCAPED_UNICODE ); ?>;</script>
				<script>var STP_GAME_STEPS_INITIAL = <?php
						$existing_steps = json_decode( (string) ($lesson->game_config ?? ''), true );
						// AI package wrapper و آرایهٔ مستقیم قدیمی هر دو برای editor به فهرست step تبدیل شوند.
						if ( is_array( $existing_steps ) && isset( $existing_steps['steps'] ) && is_array( $existing_steps['steps'] ) ) $existing_steps = $existing_steps['steps'];
						echo wp_json_encode( is_array($existing_steps) ? array_values( $existing_steps ) : [], JSON_UNESCAPED_UNICODE );
				?>;</script>
				<script>var STP_BUILDER_NONCE = <?php echo wp_json_encode( wp_create_nonce('stp_lesson_edit') ); ?>;</script>

				<label style="font-size:13px;font-weight:600">محتوای HTML (درس‌نامه‌ی تعاملی)</label>
				<p style="font-size:11.5px;color:var(--stp-muted);margin:4px 0">کدِ HTML کاملِ درس را اینجا بچسبان. در یک قابِ ایزوله اجرا و پیش از انتشار توسط ناظر بررسی می‌شود.</p>
				<div style="margin-bottom:6px">
					<button type="button" class="stp-c-btn" style="font-size:11px;padding:5px 12px;background:#343a40" onclick="stpInsertCode()">{ } افزودنِ بلاکِ کدِ JS/CSS</button>
				</div>
				<textarea name="content_html" id="stp-content" rows="12" dir="ltr" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:10px;font-family:monospace;font-size:12px"><?php echo esc_textarea($lesson->content_html); ?></textarea>
				<button class="stp-c-btn" style="margin-top:10px">💾 ذخیره</button>
			</div>
		</form>

		<?php
		$plan = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_lesson_plans WHERE lesson_id=%d", $lesson->id) );
		$plan_fields = [
			'learner_profile'       => ['این درس برای چه کودکی/چه سنی است؟', 'مثلاً: کودکِ ۱۰ تا ۱۲ ساله که تازه با مفهومِ همدلی آشنا می‌شود...'],
			'goals'                 => ['اهداف — بعد از این درس، کودک چه چیزی را بهتر می‌فهمد/انجام می‌دهد؟', ''],
			'expected_output'       => ['خروجیِ موردِانتظار — چه رفتار یا تأملی نشانه‌ی موفقیت است؟', ''],
			'emotional_map'         => ['نقشه‌ی احساسی — کودک در طولِ درس چه حس‌هایی را تجربه می‌کند؟', ''],
			'probable_questions'    => ['سؤالاتِ محتمل — کودک احتمالاً چه می‌پرسد؟', ''],
			'understanding_signals' => ['نشانه‌های فهم — از کجا بفهمیم کودک واقعاً گرفت؟', ''],
			'real_world_bridge'     => ['پلِ دنیای واقعی — چه کنشی در زندگیِ روزمره؟', ''],
			'between_session_task'  => ['تکلیفِ بین‌جلسه‌ای — تا جلسه‌ی بعد چه کند؟', ''],
			'approval_criteria'     => ['معیارهای تأیید — مربی با چه نشانه‌ای «رشدِ واقعی» را تأیید کند؟', ''],
			'prev_lesson_link'      => ['پیوند با درسِ قبل', ''],
			'next_lesson_link'      => ['پیوند با درسِ بعد', ''],
			'mother_ayah'            => ['آیه/حدیثِ محوریِ این درس — اگر مطمئن نیستی، بنویس [[آیه‌ای مناسب درباره‌ی ...]] تا ناظر آن را با منبعِ معتبر پر کند', 'مثلاً: [[آیه‌ای درباره‌ی صداقت]]'],
			'moral_traps'            => ['تله‌های اخلاقی — برداشت‌های غلطِ محتمل که باید مراقبشان بود', ''],
		];
		$plan_filled = 0;
		foreach ( $plan_fields as $pf => $meta ) if ( $plan && trim((string)($plan->$pf ?? '')) !== '' ) $plan_filled++;
		?>
		<details id="stp-plan-anchor" class="stp-c-card" style="border-right:4px solid <?php echo $plan_filled>=7 ? 'var(--stp-green)' : '#d4a017'; ?>">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">📋 طرحِ درس <span class="stp-c-pill"><?php echo $plan_filled; ?>/<?php echo count($plan_fields); ?> تکمیل</span> <span style="font-size:11px;color:var(--stp-muted);font-weight:400">— اختیاری، ولی به رتبه‌ات کمک می‌کند</span></h4></summary>
			<p style="font-size:12px;color:var(--stp-muted);margin:10px 0 10px">این طرح، مربی را برای برگزاریِ کلاسِ خوب آماده می‌کند — نشان می‌دهد تو هم توانمندی، هم دغدغه‌مند. هر چه کامل‌تر، اعتمادِ مدیر و ناظر به تو بیشتر می‌شود.</p>
			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
				<?php wp_nonce_field('stp_lesson_plan_edit'); ?>
				<input type="hidden" name="action" value="stp_creator_save_plan">
				<input type="hidden" name="lesson_id" value="<?php echo (int)$lesson->id; ?>">
				<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
				<?php foreach ( $plan_fields as $pf => $meta ): ?>
					<label style="font-size:12.5px;font-weight:600;display:block;margin:10px 0 4px"><?php echo esc_html($meta[0]); ?></label>
					<textarea name="<?php echo esc_attr($pf); ?>" rows="2" placeholder="<?php echo esc_attr($meta[1]); ?>" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;font-size:13px"><?php echo esc_textarea( $plan->$pf ?? '' ); ?></textarea>
				<?php endforeach; ?>
				<button class="stp-c-btn" style="margin-top:10px">💾 ذخیره‌ی طرحِ درس</button>
			</form>
		</details>

		<?php
		$saved_flag = intval($_GET['saved'] ?? 0);
		$existing_clues = class_exists('STP_Reflection_DB') ? STP_Reflection_DB::get_clues($lesson->id) : [];
		?>
		<details class="stp-c-card">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">🧠 سرنخ‌های تفکر <?php echo $existing_clues ? '<span class="stp-c-pill">'.count($existing_clues).' سرنخ</span>' : ''; ?> <span style="font-size:11px;color:var(--stp-muted);font-weight:400">— اختیاری، ولی به رتبه‌ات کمک می‌کند</span></h4></summary>
			<p style="font-size:12px;color:var(--stp-muted);margin:10px 0 10px">سؤال‌های کوتاهی که در طولِ درس، ذهنِ کودک را به تأمل وادار می‌کند.</p>
			<?php if ( $saved_flag === 3 ): ?><div style="color:var(--stp-green-dd);font-size:12.5px;margin-bottom:8px">✅ سرنخ‌ها ذخیره شدند.</div><?php endif; ?>
			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
				<?php wp_nonce_field('stp_clues_edit'); ?>
				<input type="hidden" name="action" value="stp_creator_save_clues">
				<input type="hidden" name="lesson_id" value="<?php echo (int)$lesson->id; ?>">
				<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
				<div id="stp-clues-rows">
					<?php if ( $existing_clues ): foreach ( $existing_clues as $c ): ?>
						<textarea name="clue_text[]" rows="2" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:6px"><?php echo esc_textarea($c->clue_text); ?></textarea>
					<?php endforeach; else: ?>
						<textarea name="clue_text[]" rows="2" placeholder="مثلاً: به‌نظرت اگر جایِ او بودی چه حسی داشتی؟" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:6px"></textarea>
					<?php endif; ?>
				</div>
				<button type="button" class="stp-c-btn" style="font-size:11px;padding:5px 12px;background:#6c757d;margin-bottom:8px" onclick="stpAddClueRow()">+ سرنخِ تازه</button>
				<button class="stp-c-btn" style="display:block">💾 ذخیره‌ی سرنخ‌ها</button>
			</form>
		</details>

		<?php
		$existing_ch = class_exists('STP_Creative_DB') ? STP_Creative_DB::get_challenges($lesson->id) : [];
		$ch = $existing_ch[0] ?? null;
		?>
		<details class="stp-c-card">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">🎯 چالشِ خلاقانه <?php echo $ch ? '<span class="stp-c-pill">ثبت‌شده</span>' : ''; ?> <span style="font-size:11px;color:var(--stp-muted);font-weight:400">— اختیاری، ولی به رتبه‌ات کمک می‌کند</span></h4></summary>
			<p style="font-size:12px;color:var(--stp-muted);margin:10px 0 10px">یک کنشِ دنیای‌واقعی که کاربر پس از این درس انجام دهد و روایتش را بفرستد.</p>
			<?php if ( $saved_flag === 4 ): ?><div style="color:var(--stp-green-dd);font-size:12.5px;margin-bottom:8px">✅ چالش ذخیره شد.</div><?php endif; ?>
			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
				<?php wp_nonce_field('stp_challenge_edit'); ?>
				<input type="hidden" name="action" value="stp_creator_save_challenge">
				<input type="hidden" name="lesson_id" value="<?php echo (int)$lesson->id; ?>">
				<input type="hidden" name="challenge_id" value="<?php echo (int)($ch->id ?? 0); ?>">
				<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
				<input type="text" name="title" placeholder="عنوانِ چالش" value="<?php echo esc_attr($ch->title ?? ''); ?>" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">
				<textarea name="description" rows="2" placeholder="توضیح: کاربر دقیقاً چه کاری انجام دهد؟" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:8px"><?php echo esc_textarea($ch->description ?? ''); ?></textarea>
				<label style="font-size:12px;display:flex;align-items:center;gap:6px;margin-bottom:8px">
					<input type="checkbox" name="real_world" value="1" <?php checked(!empty($ch->real_world)); ?>> این چالش یک کنشِ دنیای واقعی است
				</label>
				<button class="stp-c-btn">💾 ذخیره‌ی چالش</button>
			</form>
		</details>

		<?php
		$existing_oq = class_exists('STP_Creative_DB') ? STP_Creative_DB::get_open_questions($lesson->id) : [];
		$oq = $existing_oq[0] ?? null;
		?>
		<details class="stp-c-card">
			<summary style="cursor:pointer;list-style:none"><h4 style="display:inline;margin:0">💭 سؤالِ باز <?php echo $oq ? '<span class="stp-c-pill">ثبت‌شده</span>' : ''; ?> <span style="font-size:11px;color:var(--stp-muted);font-weight:400">— اختیاری، ولی به رتبه‌ات کمک می‌کند</span></h4></summary>
			<p style="font-size:12px;color:var(--stp-muted);margin:10px 0 10px">سؤالی که پس از درس پرسیده می‌شود و کاربر با متن پاسخ می‌دهد.</p>
			<?php if ( $saved_flag === 5 ): ?><div style="color:var(--stp-green-dd);font-size:12.5px;margin-bottom:8px">✅ سؤالِ باز ذخیره شد.</div><?php endif; ?>
			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
				<?php wp_nonce_field('stp_openq_edit'); ?>
				<input type="hidden" name="action" value="stp_creator_save_open_q">
				<input type="hidden" name="lesson_id" value="<?php echo (int)$lesson->id; ?>">
				<input type="hidden" name="q_id" value="<?php echo (int)($oq->id ?? 0); ?>">
				<input type="hidden" name="return_url" value="<?php echo esc_url( self::link('edit_lesson') ); ?>">
				<textarea name="question" rows="2" placeholder="متنِ سؤال" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:8px"><?php echo esc_textarea($oq->question ?? ''); ?></textarea>
				<select name="question_type" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">
					<option value="positive" <?php selected(($oq->question_type??'positive'),'positive'); ?>>مثبت (تجربه‌ی واقعی)</option>
					<option value="hypothetical" <?php selected(($oq->question_type??''),'hypothetical'); ?>>فرضی (اگر...؟)</option>
				</select>
				<textarea name="hint" rows="1" placeholder="راهنمایی (اختیاری)" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:8px"><?php echo esc_textarea($oq->hint ?? ''); ?></textarea>
				<button class="stp-c-btn">💾 ذخیره‌ی سؤال</button>
			</form>
		</details>

		<script>
		function stpAddClueRow(){
			var box = document.getElementById('stp-clues-rows');
			var ta = document.createElement('textarea');
			ta.name = 'clue_text[]'; ta.rows = 2;
			ta.style.cssText = 'width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;margin-bottom:6px';
			box.appendChild(ta);
		}
		</script>

		<?php if ( trim((string)$lesson->content_html) !== '' ): ?>
		<div class="stp-c-card">
			<h4 style="margin:0 0 8px">👁️ پیش‌نمایش</h4>
			<iframe sandbox="allow-scripts" style="width:100%;height:420px;border:1px solid var(--stp-line);border-radius:10px" srcdoc="<?php echo esc_attr($lesson->content_html); ?>"></iframe>
		</div>
		<?php endif; ?>

		<script>
		var stpDimRows = [];
		(function(){
			if (typeof STP_DIMS_INITIAL === 'object' && STP_DIMS_INITIAL) {
				for (var k in STP_DIMS_INITIAL) {
					if (Object.prototype.hasOwnProperty.call(STP_DIMS_INITIAL,k)) {
						stpDimRows.push({key:k, label:STP_DIMS_INITIAL[k].label||k, icon:STP_DIMS_INITIAL[k].icon||'🔹'});
					}
				}
			}
		})();
		function stpRenderDims(){
			var box = document.getElementById('stp-dims-rows');
			box.innerHTML = '';
			stpDimRows.forEach(function(row, idx){
				var div = document.createElement('div');
				div.style.cssText = 'display:flex;gap:6px;align-items:center;margin-bottom:6px';
				div.innerHTML =
					'<input type="text" value="'+row.icon.replace(/"/g,'')+'" style="width:44px;text-align:center;border:1px solid var(--stp-line);border-radius:6px;padding:6px" data-f="icon">' +
					'<input type="text" value="'+row.label.replace(/"/g,'')+'" placeholder="برچسبِ فارسی" style="flex:1;border:1px solid var(--stp-line);border-radius:6px;padding:6px" data-f="label">' +
					'<input type="text" value="'+row.key.replace(/"/g,'')+'" placeholder="کلیدِ لاتین (empathy)" dir="ltr" style="flex:1;border:1px solid var(--stp-line);border-radius:6px;padding:6px;font-family:monospace;font-size:11.5px" data-f="key">' +
					'<button type="button" style="border:none;background:#f8d7da;color:#842029;border-radius:6px;padding:6px 10px;cursor:pointer">✕</button>';
				var inputs = div.querySelectorAll('input');
				inputs[0].addEventListener('input', function(){ row.icon=this.value; stpSyncDims(); });
				inputs[1].addEventListener('input', function(){ row.label=this.value; stpSyncDims(); });
				inputs[2].addEventListener('input', function(){ row.key=this.value; stpSyncDims(); });
				div.querySelector('button').addEventListener('click', function(){ stpDimRows.splice(idx,1); stpRenderDims(); });
				box.appendChild(div);
			});
			stpSyncDims();
		}
		function stpSyncDims(){
			var lines = stpDimRows.filter(function(r){return r.key;}).map(function(r){ return r.key+' | '+r.label+' | '+r.icon; });
			document.getElementById('stp-dims').value = lines.join('\n');
		}
		function stpAddDim(k,l,i){
			if (k && stpDimRows.some(function(r){return r.key===k;})) return; // تکراری نباشد
			stpDimRows.push({key:k, label:l||'', icon:i||'🔹'});
			stpRenderDims();
		}
		stpRenderDims();

		/* ══════════════ سازنده‌ی بازی (بدونِ کدنویسی) ══════════════ */
		var stpSteps = (typeof STP_GAME_STEPS_INITIAL === 'object' && STP_GAME_STEPS_INITIAL) ? STP_GAME_STEPS_INITIAL : [];
			var STP_TYPE_LABELS = { dialogue:'💬 گفت‌وگو', choice:'🤔 انتخابِ اخلاقی', finder:'🔍 پیداکردنِ آیتم', verse_puzzle:'🧩 پازلِ آیه', reflection:'✍️ تأمل', quiz:'❓ آزمونِ دانستنی', match:'🔗 جورکردن', water_garden:'💧 پازلِ تقسیم آب' };

			function stpEsc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;'); }

			// تبدیلِ خط‌به‌خطِ متن به لیستِ خطوطِ غیرِخالی
			function stpLines(v){ return String(v||'').split('\n').map(function(s){return s.trim();}).filter(Boolean); }

		function stpStepToText(step){
			// از شکلِ JSONِ داخلی، به متنِ ساده‌ی قابلِ‌ویرایش برایِ فرم برمی‌گردد
			switch(step.type){
				case 'dialogue':
					return (step.lines||[]).map(function(l){ return (l.speaker||'')+' | '+(l.text||''); }).join('\n');
				case 'choice':
					return (step.options||[]).map(function(o){
						var d = Object.keys(o.deltas||{}).map(function(k){return k+':'+o.deltas[k];}).join(',');
						return (o.label||'')+' | '+(o.feedback||'')+' | '+d;
					}).join('\n');
				case 'finder':
					return (step.items||[]).map(function(it){ return (it.emoji||'')+' | '+(it.x||0)+' | '+(it.y||0)+' | '+(it.correct?1:0); }).join('\n');
				case 'verse_puzzle':
					return (step.blanks||[]).map(function(b){ return b.answer||''; }).join('\n');
				case 'reflection':
					return '';
				case 'quiz':
					return (step.options||[]).map(function(o){ return (o.label||'')+' | '+(o.correct?1:0); }).join('\n');
				case 'match':
					return (step.pairs||[]).map(function(p){ return (p.left||'')+' | '+(p.right||''); }).join('\n');
				case 'water_garden':
					return (step.targets||[]).map(function(t){ return (t.key||'')+' | '+(t.label||'')+' | '+(t.icon||''); }).join('\n');
			}
			return '';
		}

		function stpTextToStep(type, prompt, body, extra){
			extra = extra || {};
			switch(type){
				case 'dialogue':
					return { type:'dialogue', background: extra.background||'', lines: stpLines(body).map(function(l){
						var p = l.split('|'); return { speaker: (p[0]||'').trim(), text: (p[1]||'').trim() };
					}) };
				case 'choice':
					return { type:'choice', key: extra.key||'', prompt: prompt, options: stpLines(body).map(function(l){
						var p = l.split('|'); var deltas = {};
						(p[2]||'').split(',').forEach(function(pair){
							var kv = pair.split(':'); if (kv[0] && kv[0].trim()) deltas[kv[0].trim()] = Number(kv[1])||0;
						});
						return { label:(p[0]||'').trim(), feedback:(p[1]||'').trim(), deltas: deltas };
					}) };
				case 'finder':
					return { type:'finder', prompt: prompt, hint: extra.hint||'', wrong_hint: extra.wrong_hint||'', items: stpLines(body).map(function(l){
						var p = l.split('|');
						return { emoji:(p[0]||'❓').trim(), x:Number(p[1])||50, y:Number(p[2])||50, correct: (p[3]||'').trim()==='1' };
					}) };
				case 'verse_puzzle':
					var answers = stpLines(body);
					return { type:'verse_puzzle', prompt: prompt, fixed_parts: stpLines(extra.fixed||''), blanks: answers.map(function(a){return {answer:a};}), options: answers };
				case 'reflection':
					return { type:'reflection', prompt: prompt, min_words: Number(extra.min_words)||3, key: extra.key||'' };
				case 'quiz':
					return { type:'quiz', prompt: prompt, options: stpLines(body).map(function(l){ var p=l.split('|'); return { label:(p[0]||'').trim(), correct:(p[1]||'').trim()==='1' }; }) };
				case 'match':
					return { type:'match', prompt: prompt, pairs: stpLines(body).map(function(l){ var p=l.split('|'); return { left:(p[0]||'').trim(), right:(p[1]||'').trim() }; }) };
				case 'water_garden':
					return { type:'water_garden', key:extra.key||'', prompt:prompt, total_drops:Number(extra.total_drops)||5, targets:stpLines(body).map(function(l){ var p=l.split('|'); return { key:(p[0]||'').trim(), label:(p[1]||'').trim(), icon:(p[2]||'💧').trim() }; }) };
			}
				return { type:type };
			}

			function stpMarkBuilderDirty(){
				var status=document.getElementById('stp-builder-status');
				if(status) status.textContent='تغییرات ذخیره‌نشده‌اند.';
			}

			function stpAddStep(type){
				stpSteps.push( stpTextToStep(type, '', '', {}) );
				stpRenderSteps(); stpMarkBuilderDirty();
			}
			function stpMove(idx, dir){
				var j = idx+dir; if (j<0 || j>=stpSteps.length) return;
				var tmp = stpSteps[idx]; stpSteps[idx]=stpSteps[j]; stpSteps[j]=tmp;
				stpRenderSteps(); stpMarkBuilderDirty();
			}
			function stpRemoveStep(idx){ stpSteps.splice(idx,1); stpRenderSteps(); stpMarkBuilderDirty(); }

		function stpUpdateBuilderChecks(){
			var box = document.getElementById('stp-builder-checks'); if(!box) return;
			var issues = [];
			if(!stpSteps.length) issues.push('هنوز مرحله‌ای اضافه نشده است.');
			stpSteps.forEach(function(step,i){
				var n=i+1, type=step.type, prompt=String(step.prompt||'').trim();
				if(['choice','finder','verse_puzzle','reflection','quiz','match','water_garden'].indexOf(type)!==-1 && !prompt) issues.push('مرحلهٔ '+n+': سؤال یا دستور را بنویس.');
				if(type==='dialogue' && !(step.lines||[]).some(function(line){return String(line.text||'').trim();})) issues.push('مرحلهٔ '+n+': دست‌کم یک خط گفت‌وگو اضافه کن.');
				if((type==='choice'||type==='quiz') && (step.options||[]).length<2) issues.push('مرحلهٔ '+n+': دست‌کم دو گزینه لازم است.');
				if(type==='choice' && (step.options||[]).some(function(option){return !String(option.feedback||'').trim();})) issues.push('مرحلهٔ '+n+': برای هر گزینه بازخورد کوتاه بنویس.');
				if(type==='finder' && !(step.items||[]).length) issues.push('مرحلهٔ '+n+': دست‌کم یک آیتم اضافه کن.');
				if(type==='verse_puzzle' && !(step.blanks||[]).length) issues.push('مرحلهٔ '+n+': دست‌کم یک پاسخ برای پازل وارد کن.');
				if(type==='match' && (step.pairs||[]).length<2) issues.push('مرحلهٔ '+n+': دست‌کم دو جفت برای جورکردن لازم است.');
				if(type==='water_garden' && (step.targets||[]).length!==3) issues.push('مرحلهٔ '+n+': پازل تقسیم آب به سه مقصد نیاز دارد.');
			});
			box.textContent = issues.length ? 'پیش‌بررسی — '+issues.length+' نکته: '+issues.join(' ') : 'پیش‌بررسی ساختاری: مورد آشکاری پیدا نشد؛ مسیر را در پیش‌نمایش هم بیازمای. این بررسی، تأیید انسانی یا اثربخشی آموزشی را تضمین نمی‌کند.';
		}

		function stpRenderSteps(){
			var box = document.getElementById('stp-steps-list');
			if (!box) return;
			box.innerHTML = '';
			stpSteps.forEach(function(step, idx){
				var wrap = document.createElement('div');
				wrap.style.cssText = 'border:1px solid var(--stp-line);border-radius:10px;padding:10px;margin-bottom:8px;background:#fafafa';
				wrap.setAttribute('role','group');
				wrap.setAttribute('aria-labelledby','stp-builder-step-title-'+idx);
				var needsPrompt = ['choice','finder','verse_puzzle','reflection','quiz','match','water_garden'].indexOf(step.type) !== -1;
				var extraFieldsHtml = '';
				if (step.type==='dialogue') extraFieldsHtml = '<input type="text" data-f="background" aria-label="پس‌زمینهٔ اختیاری مرحلهٔ '+(idx+1)+'" placeholder="پس‌زمینه (اختیاری — مثلاً یک رنگ یا gradient)" value="'+stpEsc(step.background)+'" style="width:100%;border:1px solid var(--stp-line);border-radius:6px;padding:6px;margin-bottom:6px;font-size:12px">';
				if (step.type==='finder') extraFieldsHtml = '<input type="text" data-f="hint" aria-label="راهنمای مرحلهٔ '+(idx+1)+'" placeholder="راهنما" value="'+stpEsc(step.hint)+'" style="width:100%;border:1px solid var(--stp-line);border-radius:6px;padding:6px;margin-bottom:4px;font-size:12px"><input type="text" data-f="wrong_hint" aria-label="بازخورد انتخاب نادرست مرحلهٔ '+(idx+1)+'" placeholder="پیامِ اشتباه" value="'+stpEsc(step.wrong_hint)+'" style="width:100%;border:1px solid var(--stp-line);border-radius:6px;padding:6px;margin-bottom:6px;font-size:12px">';
				if (step.type==='verse_puzzle') extraFieldsHtml = '<input type="text" data-f="fixed" aria-label="بخش‌های ثابت پازل مرحلهٔ '+(idx+1)+'" placeholder="بخشِ ثابتِ آیه (بدونِ جای‌خالی)" value="'+stpEsc((step.fixed_parts||[]).join(' '))+'" style="width:100%;border:1px solid var(--stp-line);border-radius:6px;padding:6px;margin-bottom:6px;font-size:12px">';
				if (step.type==='water_garden') extraFieldsHtml = '<label style="display:block;font-size:12px;margin:4px 0">تعداد قطره‌ها <input type="number" min="3" max="8" data-f="total_drops" aria-label="تعداد قطره‌های مرحلهٔ '+(idx+1)+'" value="'+(step.total_drops||5)+'" style="width:72px;border:1px solid var(--stp-line);border-radius:6px;padding:6px"></label>';
				if (step.type==='reflection') extraFieldsHtml = '<input type="number" data-f="min_words" aria-label="حداقل واژهٔ پاسخ تأمل مرحلهٔ '+(idx+1)+'" placeholder="حداقل کلمه" value="'+(step.min_words||3)+'" style="width:120px;border:1px solid var(--stp-line);border-radius:6px;padding:6px;margin-bottom:6px;font-size:12px">';

				var bodyPlaceholders = {
					dialogue:'گوینده | متن\nگوینده | متن بعدی',
					choice:'برچسبِ گزینه | بازخورد | کلید:مقدار,کلید:مقدار',
					finder:'ایموجی | x(٪) | y(٪) | درست؟(۱/۰)',
					verse_puzzle:'پاسخِ درستِ هر جای‌خالی، یک خط',
					quiz:'متنِ گزینه | درست؟ (۱/۰)',
					match:'متنِ سمتِ چپ | متنِ سمتِ راست',
					water_garden:'کلید لاتین | نام مقصد | نماد (سه خط: seedlings/نهال‌ها/🌱، birds/پرنده‌ها/🐦، stream/جوی آب/💧)',
				};
				var bodyHtml = step.type==='reflection' ? '' :
					'<label style="display:block;font-size:12px;margin:0 0 5px">محتوا و گزینه‌ها <span style="font-weight:400;color:var(--stp-muted)">(هر مورد در یک خط)</span><textarea data-f="body" aria-label="محتوا و گزینه‌های مرحلهٔ '+(idx+1)+'" rows="3" dir="auto" placeholder="'+ (bodyPlaceholders[step.type]||'') +'" style="display:block;width:100%;border:1px solid var(--stp-line);border-radius:6px;padding:8px;font-family:var(--stp-font);font-size:13px;margin-top:4px;margin-bottom:4px">'+stpEsc(stpStepToText(step))+'</textarea></label>';

				wrap.innerHTML =
					'<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">' +
						'<strong id="stp-builder-step-title-'+idx+'" style="font-size:12.5px">'+(STP_TYPE_LABELS[step.type]||step.type)+' — مرحله‌ی '+(idx+1)+'</strong>' +
						'<span>' +
							'<button type="button" aria-label="انتقال مرحلهٔ '+(idx+1)+' به بالا" title="انتقال به بالا" '+(idx===0?'disabled':'')+' onclick="stpMove('+idx+',-1)" style="border:none;background:#eee;border-radius:5px;padding:7px 10px;cursor:pointer">▲</button> ' +
							'<button type="button" aria-label="انتقال مرحلهٔ '+(idx+1)+' به پایین" title="انتقال به پایین" '+(idx===stpSteps.length-1?'disabled':'')+' onclick="stpMove('+idx+',1)" style="border:none;background:#eee;border-radius:5px;padding:7px 10px;cursor:pointer">▼</button> ' +
							'<button type="button" aria-label="حذف مرحلهٔ '+(idx+1)+'" title="حذف مرحله" onclick="stpRemoveStep('+idx+')" style="border:none;background:#f8d7da;color:#842029;border-radius:5px;padding:7px 10px;cursor:pointer">حذف</button>' +
						'</span>' +
					'</div>' +
					(needsPrompt ? '<label style="display:block;font-size:12px;margin:0 0 6px">سؤال یا دستور این مرحله<input type="text" data-f="prompt" aria-label="سؤال یا دستور مرحلهٔ '+(idx+1)+'" placeholder="مثلاً: چه کاری می‌توانی انجام دهی؟" value="'+stpEsc(step.prompt)+'" style="display:block;width:100%;border:1px solid var(--stp-line);border-radius:6px;padding:8px;margin-top:4px;font-size:13px"></label>' : '') +
					extraFieldsHtml + bodyHtml;

				wrap.querySelectorAll('[data-f]').forEach(function(el){
					el.addEventListener('input', function(){
						var extra = {
							background: wrap.querySelector('[data-f="background"]') ? wrap.querySelector('[data-f="background"]').value : '',
							hint: wrap.querySelector('[data-f="hint"]') ? wrap.querySelector('[data-f="hint"]').value : '',
							wrong_hint: wrap.querySelector('[data-f="wrong_hint"]') ? wrap.querySelector('[data-f="wrong_hint"]').value : '',
							fixed: wrap.querySelector('[data-f="fixed"]') ? wrap.querySelector('[data-f="fixed"]').value : '',
							min_words: wrap.querySelector('[data-f="min_words"]') ? wrap.querySelector('[data-f="min_words"]').value : 3,
							key: step.key || '',
							total_drops: wrap.querySelector('[data-f="total_drops"]') ? wrap.querySelector('[data-f="total_drops"]').value : (step.total_drops||5),
						};
							var prompt = wrap.querySelector('[data-f="prompt"]') ? wrap.querySelector('[data-f="prompt"]').value : '';
							var body = wrap.querySelector('[data-f="body"]') ? wrap.querySelector('[data-f="body"]').value : '';
							stpSteps[idx] = stpTextToStep(step.type, prompt, body, extra);
							stpMarkBuilderDirty(); stpUpdateBuilderChecks();
						});
				});
				box.appendChild(wrap);
			});
			stpUpdateBuilderChecks();
		}

		function stpSaveBuilder(){
			var status = document.getElementById('stp-builder-status');
			status.textContent = 'در حالِ ذخیره…';
			var fd = new FormData();
			fd.append('action','stp_creator_save_game_builder');
			fd.append('_wpnonce', STP_BUILDER_NONCE);
			fd.append('lesson_id', '<?php echo (int)$lesson->id; ?>');
			fd.append('return_url', location.href);
			fd.append('game_config', JSON.stringify(stpSteps));
			fetch('<?php echo admin_url('admin-post.php'); ?>', { method:'POST', body:fd, credentials:'same-origin' })
				.then(function(response){ if(!response.ok) throw new Error('save_failed'); location.reload(); })
				.catch(function(){ status.textContent = '❌ ذخیره انجام نشد؛ اتصال و دسترسی را بررسی کن و دوباره تلاش کن.'; });
		}

		function stpPreviewBuilder(){
			var frame = document.getElementById('stp-builder-preview');
			if (frame.nextElementSibling && frame.nextElementSibling.dataset.stpGameExit) frame.nextElementSibling.remove();
			frame.style.display = 'block';
			var css = '<link rel="stylesheet" href="<?php echo esc_url(STP_URL.'public/css/stp-game-runtime.css'); ?>">';
			var js  = '<script src="<?php echo esc_url(STP_URL.'public/js/stp-game-runtime.js'); ?>"><\/script>';
				var cfg = { schema_version:stpSteps.some(function(s){return s.type==='water_garden';})?'stp-game-package-1.1':'legacy', title:'پیش‌نمایش', dimensions:{}, lesson_id:0, skill_id:0, steps: stpSteps };
				var safeConfig = JSON.stringify(cfg).replace(/</g, '\\u003c');
				var doc = '<!DOCTYPE html><html dir="rtl" lang="fa"><head><meta charset="utf-8">'+css+'</head><body><div id="stp-game-root"></div>'+
	                    '<script>window.STP_LOCAL_PREVIEW=true;window.STP_GAME_CONFIG='+safeConfig+';<\/script>'+js+'</body></html>';
			frame.srcdoc = doc;
				var status=document.getElementById('stp-builder-status'); if(status) status.textContent='پیش‌نمایش محلی شروع شد؛ نتیجه‌ای ذخیره نمی‌شود.';
		}
		window.addEventListener('message', function(e){
			if (!e.data || e.data.type !== 'STP_GAME_EXIT_REQUEST') return;
			var frame = ['stp-ai-runtime-preview','stp-builder-preview'].map(function(id){ return document.getElementById(id); }).filter(function(el){ return el && el.contentWindow === e.source; })[0];
			if (!frame) return;
			frame.style.display = 'none';
			var notice = document.createElement('p'); notice.dataset.stpGameExit = '1'; notice.setAttribute('role','status'); notice.setAttribute('aria-live','polite');
			notice.textContent = 'از پیش‌نمایش خارج شدی؛ هیچ نتیجه‌ای ذخیره نشده است. برای اجرای دوباره، پیش‌نمایش را شروع کن.';
			frame.parentNode.insertBefore(notice, frame.nextSibling);
		});

		stpRenderSteps();

		function stpInsertCode(){
			var ta = document.getElementById('stp-content');
			var block = '\n<script>\n// کدِ دلخواهِ تو اینجا\n<\/script>\n<style>\n/* استایلِ دلخواهِ تو اینجا */\n<\/style>\n';
			ta.value = ta.value + block;
			ta.focus();
		}
		function stpUploadZip(){
			var f = document.getElementById('stp-zip-file').files[0];
			if(!f){ return; }
			var fd = new FormData();
			fd.append('action','stp_upload_zip');
			fd.append('nonce','<?php echo $nonce_media; ?>');
			fd.append('lesson_id','<?php echo (int)$lesson->id; ?>');
			fd.append('file',f);
			document.getElementById('stp-zip-result').textContent = 'در حالِ بازکردن و آپلودِ فایل‌ها... کمی صبر کن.';
			fetch('<?php echo admin_url('admin-ajax.php'); ?>',{method:'POST',body:fd,credentials:'same-origin'})
			.then(function(r){return r.json();})
			.then(function(d){
				if(!d.success){ document.getElementById('stp-zip-result').textContent = '❌ '+(d.data||'خطا'); return; }
				document.getElementById('stp-content').value = d.data.content_html;
				var msg = '✅ «'+d.data.html_name+'» بارگذاری شد و '+d.data.assets_count+' فایلِ جانبی آپلود و در HTML جایگزین شد.';
				if (d.data.dimensions) {
					for (var k in d.data.dimensions) {
						if (Object.prototype.hasOwnProperty.call(d.data.dimensions,k)) {
							stpAddDim(k, d.data.dimensions[k].label||k, d.data.dimensions[k].icon||'🔹');
						}
					}
				}
				if (d.data.meta_saved && d.data.meta_saved.length) {
					msg += '<br>📋 همچنین خودکار ذخیره شد: '+d.data.meta_saved.join('، ')+' (پایینِ همین صفحه ببین).';
				}
				msg += '<br>حتماً «💾 ذخیره» را هم بزن.';
				document.getElementById('stp-zip-result').innerHTML = msg;
			})
			.catch(function(){ document.getElementById('stp-zip-result').textContent = '❌ خطا در ارتباط با سرور.'; });
		}
		</script>
		<?php
	}

	/* ── بازارچه: کشفِ دوره‌ها از همه‌ی تولیدکنندگان ─────────────────── */
	private static function market_screen( int $uid ): void {
		if ( ! class_exists('STP_Market') ) { echo '<div class="stp-c-card">بازارچه در دسترس نیست.</div>'; return; }
		$msg = get_transient('stp_buy_msg_'.$uid); if ($msg) delete_transient('stp_buy_msg_'.$uid);
		if ( is_array($msg) ) echo '<div class="stp-c-card" style="border-right:4px solid '.($msg['ok']?'var(--stp-green)':'#e0a800').'">'.esc_html($msg['msg']).'</div>';

		echo '<h4 style="color:var(--stp-green-dd)">🏛️ کشفِ درخت‌های تازه</h4>';
		echo '<p style="font-size:12.5px;color:var(--stp-muted);margin:0 0 10px">این‌جا درخت‌های جدید از تولیدکنندگانِ دیگر را ببین و ثبت‌نام کن. برای بازکردنِ درسِ بعدیِ درختی که الان در آن هستی، از «خریدِ درسِ بعدی» در بخشِ بیشتر استفاده کن.</p>';

		// آثارِ برتر
		$top = STP_Market::top_works(3);
		if ( $top ) {
			echo '<div style="font-weight:700;color:var(--stp-gold-d,#8a6d00);margin:6px 0">🏆 آثارِ برتر</div>';
			foreach ( $top as $c ) self::market_card( $c, true );
		}
		echo '<div style="font-weight:700;color:var(--stp-green-dd);margin:12px 0 6px">همه‌ی درس‌نامه‌ها</div>';
		$all = STP_Market::marketplace( ['sort'=>'quality'] );
		if ( ! $all ) { echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز درس‌نامه‌ی منتشرشده‌ای نیست.</div>'; return; }
		foreach ( $all as $c ) self::market_card( $c, false );
	}

	private static function market_card( $c, bool $highlight ): void {
		$badge = STP_Market::grade_badge( (float)$c->score );
		$url = esc_url( self::link('course_page').'&cid='.(int)$c->id );
		$border = $highlight ? 'border:1.5px solid var(--stp-gold,#d4a017)' : '';
		echo '<a href="'.$url.'" style="text-decoration:none;color:inherit"><div class="stp-c-card" style="'.$border.';overflow:hidden">'
		   . ( ! empty($c->cover_image) ? '<img src="'.esc_url($c->cover_image).'" alt="تصویر دورهٔ '.esc_attr($c->title).'" style="width:100%;height:120px;object-fit:cover;border-radius:9px;margin:-2px 0 9px;display:block">' : '<div style="height:58px;border-radius:9px;margin:-2px 0 9px;background:linear-gradient(135deg,#dff3e4,#fff4c2);display:flex;align-items:center;justify-content:center;font-size:30px">🌳</div>' )
		   . ( (int)$c->featured===1 ? '<span class="stp-c-pill" style="background:#fff3cd;color:#8a6d00">✨ منتخبِ مدیر</span> ' : '' )
		   . '<strong>'.esc_html($c->title).'</strong>'
		   . '<div style="font-size:12px;color:var(--stp-muted);margin:3px 0">تولیدکننده: '.esc_html($c->creator_name ?: '—').' · گروهِ '.esc_html($c->age_group).'</div>'
		   . '<div style="display:flex;flex-wrap:wrap;gap:5px;margin-top:4px">'
		   . '<span class="stp-metric">'.$badge.'</span>'
		   . '<span class="stp-metric">🌟 کیفیت '.esc_html($c->metrics['avg_quality']).'٪</span>'
		   . '<span class="stp-metric">🌱 رشد '.esc_html(round($c->metrics['growth_rate']*100)).'٪</span>'
		   . ( $c->metrics['rating_count'] ? '<span class="stp-metric">💬 '.esc_html($c->metrics['satisfaction']).'/۵</span>' : '' )
		   . '</div></div></a>';
	}

	/* ── صفحه‌ی دوره: جزئیات + ثبت‌نامِ باز + بازخورد ─────────────────── */
	private static function course_page_screen( $user ): void {
		global $wpdb; $uid = $user->ID;
		$cid = intval($_GET['cid'] ?? 0);
		$c = $cid ? $wpdb->get_row( $wpdb->prepare("SELECT c.*, u.display_name creator_name FROM {$wpdb->prefix}stp_courses c LEFT JOIN {$wpdb->users} u ON u.ID=c.created_by WHERE c.id=%d", $cid) ) : null;
		if ( ! $c ) { echo '<div class="stp-c-card">دوره یافت نشد.</div>'; return; }
		$m = STP_Market::course_metrics($cid);
		$score = STP_Market::composite_score($m);
		$back = esc_url( self::link('market') );

		echo '<a href="'.$back.'" style="font-size:13px;color:var(--stp-green-d);text-decoration:none">→ بازگشت به بازارچه</a>';
		echo '<div class="stp-c-card" style="margin-top:8px">'
		   . ( ! empty($c->cover_image) ? '<img src="'.esc_url($c->cover_image).'" alt="تصویر دورهٔ '.esc_attr($c->title).'" style="width:100%;max-height:220px;object-fit:cover;border-radius:10px;margin-bottom:10px;display:block">' : '' )
		   . '<h3 style="margin:0 0 4px">'.esc_html($c->title).'</h3>'
		   . '<div style="font-size:12.5px;color:var(--stp-muted)">تولیدکننده: '.esc_html($c->creator_name ?: '—').' · گروهِ '.esc_html($c->age_group).'</div>'
		   . '<p style="font-size:13.5px;margin:8px 0">'.esc_html($c->description ?: '').'</p>'
		   . '<div style="display:flex;flex-wrap:wrap;gap:6px">'
		   . '<span class="stp-metric">'.STP_Market::grade_badge($score).' · امتیاز '.esc_html($score).'</span>'
		   . '<span class="stp-metric">👥 '.number_format_i18n($m['uses']).'</span>'
		   . '<span class="stp-metric">🌟 کیفیت '.esc_html($m['avg_quality']).'٪</span>'
		   . '<span class="stp-metric">🌱 رشد '.esc_html(round($m['growth_rate']*100)).'٪</span>'
		   . '</div>';

		// برجسته‌سازیِ دستیِ مدیر
		if ( current_user_can('manage_stp_users') ) {
			$is_f = (int)$c->featured === 1;
			echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px">'
			   . wp_nonce_field('stp_toggle_featured','_wpnonce',true,false)
			   . '<input type="hidden" name="action" value="stp_toggle_featured"><input type="hidden" name="course_id" value="'.$cid.'">'
			   . '<button class="stp-c-btn" style="font-size:12px;padding:6px 12px;background:'.($is_f?'#c0392b':'#d4a017').'">'
			   . ($is_f?'حذف از منتخب':'✨ برجسته‌کردن (منتخبِ مدیر)').'</button></form>';
		}

		// ثبت‌نامِ باز (اگر هنوز ثبت‌نام نشده)
		$student = $uid; $for = 'برای خودم';
		$child = intval($_GET['child'] ?? 0);
		if ( $child && self::may_buy_for($uid,$child) ) { $student=$child; $cu=get_userdata($child); $for='برای '.($cu?$cu->display_name:'فرزند'); }
		$enrolled = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE course_id=%d AND student_id=%d", $cid, $student));
		if ( $enrolled ) {
			echo '<div style="margin-top:8px;color:var(--stp-green-dd);font-size:13px">✅ در این درخت ثبت‌نام شده‌ای ('.esc_html($for).').</div>';
		} else {
			echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin-top:8px">'
			   . wp_nonce_field('stp_self_enroll','_wpnonce',true,false)
			   . '<input type="hidden" name="action" value="stp_self_enroll"><input type="hidden" name="course_id" value="'.$cid.'"><input type="hidden" name="child" value="'.$child.'">'
			   . '<button class="stp-c-btn">🌳 آغازِ این مسیر ('.esc_html($for).')</button></form>';
		}
		echo '</div>';

		// بازخوردها + فرمِ بازخورد (اگر بهره‌مند باشد)
		echo '<h4 style="color:var(--stp-green-dd)">💬 بازخوردها</h4>';
		if ( STP_Market::may_rate($cid,$uid) ) {
			$mine = $wpdb->get_row($wpdb->prepare("SELECT stars,comment FROM {$wpdb->prefix}stp_ratings WHERE course_id=%d AND rater_id=%d",$cid,$uid));
			echo '<form method="post" action="'.admin_url('admin-post.php').'" class="stp-c-card">'
			   . wp_nonce_field('stp_rate_course','_wpnonce',true,false)
			   . '<input type="hidden" name="action" value="stp_rate_course"><input type="hidden" name="course_id" value="'.$cid.'">'
			   . '<label style="font-size:12.5px;display:block;margin-bottom:4px">امتیازِ تو: '
			   . '<select name="stars" style="border:1px solid var(--stp-line);border-radius:6px;padding:4px 8px">';
			for ( $s=5; $s>=1; $s-- ) echo '<option value="'.$s.'"'.selected($mine->stars??5,$s,false).'>'.str_repeat('⭐',$s).'</option>';
			echo '</select></label>'
			   . '<textarea name="comment" rows="2" placeholder="تجربه‌ات را بنویس..." style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px">'.esc_textarea($mine->comment??'').'</textarea>'
			   . '<button class="stp-c-btn" style="font-size:12px;padding:6px 14px;margin-top:6px">ثبتِ بازخورد</button></form>';
		}
		$ratings = STP_Market::ratings($cid, 15);
		if ( ! $ratings ) echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز بازخوردی ثبت نشده.</div>';
		foreach ( $ratings as $r ) {
			echo '<div class="stp-c-card"><div style="font-size:12px">'.str_repeat('⭐',(int)$r->stars).' <span style="color:var(--stp-muted)">— '.esc_html($r->display_name ?: 'کاربر').' · '.esc_html(['student'=>'دانش‌آموز','parent'=>'والد','coach'=>'مربی'][$r->rater_role] ?? 'کاربر').'</span></div>';
			if ( trim((string)$r->comment)!=='' ) echo '<div style="font-size:13px;margin-top:3px">'.esc_html($r->comment).'</div>';
			echo '</div>';
		}
	}

	/* ── تولیدکننده: خواندنِ بازخوردهای یک دوره ─────────────────────── */
	private static function course_feedback_screen( int $uid ): void {
		global $wpdb;
		$cid = intval($_GET['cid'] ?? 0);
		if ( ! $cid || ! self::owns_course($cid) ) { echo '<div class="stp-c-card">دسترسی ندارید.</div>'; return; }
		$c = $wpdb->get_row($wpdb->prepare("SELECT title FROM {$wpdb->prefix}stp_courses WHERE id=%d",$cid));
		echo '<a href="'.esc_url(self::link('workshop')).'" style="font-size:13px;color:var(--stp-green-d);text-decoration:none">→ بازگشت به مسیر تولید</a>';
		echo '<h4 style="color:var(--stp-green-dd);margin-top:8px">💬 بازخوردهای «'.esc_html($c->title ?? '').'»</h4>';
		echo '<div class="stp-c-card" style="font-size:12.5px;color:var(--stp-muted);border-right:3px solid var(--stp-gold,#d4a017)">این بازخوردها از سه گروه می‌آیند: <strong>دانش‌آموزان</strong> تجربهٔ بازی را می‌گویند، <strong>والدین</strong> اثر و تناسب را می‌سنجند، و <strong>مربیان</strong> رشد و قابلیت اجرای آموزشی را بررسی می‌کنند.</div>';
		$ratings = class_exists('STP_Market') ? STP_Market::ratings($cid, 50) : [];
		if ( ! $ratings ) { echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز بازخوردی نیست.</div>'; return; }
		foreach ( $ratings as $r ) {
			$role = ['student'=>'دانش‌آموز','parent'=>'والد','coach'=>'مربی'][$r->rater_role] ?? 'کاربر';
			echo '<div class="stp-c-card"><div style="font-size:12px">'.str_repeat('⭐',(int)$r->stars).' <span style="color:var(--stp-muted)">— '.esc_html($role).'</span></div>';
			if ( trim((string)$r->comment)!=='' ) echo '<div style="font-size:13px;margin-top:3px">'.esc_html($r->comment).'</div>';
			echo '</div>';
		}
	}

	/* ── فروشگاهِ درس‌نامه (خریدِ کاربر یا والد برای فرزند) ─────────── */
	private static function shop_screen( int $uid ): void {
		global $wpdb;
		$msg = get_transient('stp_buy_msg_'.$uid); if ($msg) delete_transient('stp_buy_msg_'.$uid);

		// تعیینِ «بهره‌مند»: خودِ کاربر، یا فرزند (اگر والد و پارامتر داده شده)
		$student = $uid; $for_label = 'برای خودم';
		$child = intval($_GET['child'] ?? 0);
		if ( $child && self::may_buy_for($uid,$child) ) {
			$student = $child;
			$cu = get_userdata($child);
			$for_label = 'برای ' . ($cu ? $cu->display_name : 'فرزند');
		}

		echo '<h4 style="color:var(--stp-green-dd)">🛒 خریدِ درسِ بعدیِ درختِ من <span style="font-size:12px;color:var(--stp-muted)">('.esc_html($for_label).')</span></h4>';
		if ( is_array($msg) ) {
			echo '<div class="stp-c-card" style="border-right:4px solid '.($msg['ok']?'var(--stp-green)':'#e0a800').'">'.esc_html($msg['msg']).'</div>';
		}

		// درخت‌های ثبت‌نام‌شده‌ی بهره‌مند
		$courses = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id,c.title FROM {$wpdb->prefix}stp_enrollments e
			 JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
			 WHERE e.student_id=%d AND e.status='active'", $student ) ) ?: [];

		if ( ! $courses ) { echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز در درختی ثبت‌نام نشده. مربی باید کاربر را به یک درخت اضافه کند.</div>'; return; }

		$bal = STP_Economy::balance($uid);
		echo '<div class="stp-c-card" style="text-align:center;padding:10px"><span style="font-size:12px;color:var(--stp-muted)">موجودیِ شما: </span><strong style="color:var(--stp-green-dd)">'.number_format_i18n($bal).' اعتبار</strong></div>';

		foreach ( $courses as $co ) {
			$lessons = $wpdb->get_results( $wpdb->prepare(
				"SELECT l.id,l.lesson_number,l.title,l.price,
				        (SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress lp WHERE lp.lesson_id=l.id AND lp.student_id=%d) AS owned
				 FROM {$wpdb->prefix}stp_lessons l WHERE l.course_id=%d ORDER BY l.lesson_number",
				$student, $co->id ) ) ?: [];
			if ( ! $lessons ) continue;
			$tree_price = STP_Economy::tree_price((int)$co->id);

			echo '<div class="stp-c-card">';
			echo '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px"><strong style="flex:1">🌳 '.esc_html($co->title).'</strong>';
			if ( $tree_price > 0 ) {
				echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin:0">'
				   . wp_nonce_field('stp_buy','_wpnonce',true,false)
				   . '<input type="hidden" name="action" value="stp_buy_tree"><input type="hidden" name="course_id" value="'.(int)$co->id.'"><input type="hidden" name="student_id" value="'.$student.'">'
				   . '<button class="stp-c-btn" style="font-size:12px;padding:6px 12px">خریدِ کلِ درخت ('.number_format_i18n($tree_price).')</button></form>';
			}
			echo '</div>';

			foreach ( $lessons as $l ) {
				$owned = (int)$l->owned > 0;
				$price = (int)$l->price;
				echo '<div style="display:flex;align-items:center;gap:8px;padding:7px 0;border-bottom:1px solid var(--stp-line);font-size:13px">';
				echo '<span style="flex:1">'.esc_html($l->lesson_number.'. '.$l->title).'</span>';
				if ( $owned ) {
					echo '<span class="stp-c-pill" style="background:var(--stp-green-l);color:var(--stp-green-dd)">✅ باز</span>';
				} elseif ( $price <= 0 ) {
					echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin:0">'
					   . wp_nonce_field('stp_buy','_wpnonce',true,false)
					   . '<input type="hidden" name="action" value="stp_buy_lesson"><input type="hidden" name="lesson_id" value="'.(int)$l->id.'"><input type="hidden" name="student_id" value="'.$student.'">'
					   . '<button class="stp-c-btn" style="font-size:12px;padding:5px 12px;background:#6c757d">🌿 رایگان — باز کن</button></form>';
				} else {
					echo '<form method="post" action="'.admin_url('admin-post.php').'" style="margin:0">'
					   . wp_nonce_field('stp_buy','_wpnonce',true,false)
					   . '<input type="hidden" name="action" value="stp_buy_lesson"><input type="hidden" name="lesson_id" value="'.(int)$l->id.'"><input type="hidden" name="student_id" value="'.$student.'">'
					   . '<button class="stp-c-btn" style="font-size:12px;padding:5px 12px">خرید ('.number_format_i18n($price).')</button></form>';
				}
				echo '</div>';
			}
			echo '</div>';
		}
	}

	/* ── پخشِ درس‌نامه: تمام‌صفحه درونِ اپ، با منطقِ ترتیب/خرید ───── */
	private static function play_screen( int $uid ): void {
		global $wpdb;
		$lesson_id = intval( $_GET['lesson'] ?? 0 );
		$back = esc_url( remove_query_arg( ['stp_view','lesson'] ) );

		$lesson = $lesson_id ? $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) ) : null;

		echo '<div class="stp-play-full" dir="rtl">';
		echo '<div class="stp-play-bar"><a href="'.$back.'" class="stp-play-back">→ بازگشت به درخت</a>'
		   . '<span class="stp-play-title">'.($lesson ? esc_html($lesson->title) : 'درس‌نامه').'</span></div>';

		if ( ! $lesson ) {
			echo '<div class="stp-play-msg"><div class="ic">🌳</div><p>درس‌نامه یافت نشد.</p></div></div>';
			return;
		}

		// وضعیتِ این میوه برای این کاربر (ترتیبِ اجباری از روی نقشه‌ی راه)
		$fruits = STP_Roadmap::course_fruits_for_student( (int)$lesson->course_id, $uid );
		$state = 'locked';
		foreach ( $fruits as $f ) { if ( (int)($f['lesson_id']??0) === $lesson_id ) { $state = $f['state']; break; } }

		$owned = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress WHERE student_id=%d AND lesson_id=%d", $uid, $lesson_id ) );
		$price = (int) $lesson->price;

		// قفلِ ترتیبی: نوبتِ این درس نرسیده
		if ( $state === 'locked' ) {
			echo '<div class="stp-play-msg"><div class="ic">🔒</div>'
			   . '<h3>هنوز نوبتِ این میوه نرسیده</h3>'
			   . '<p>برای رسیدن به این درس‌نامه، اول درس‌های قبلی را کامل کن. رشد، قدم‌به‌قدم است. 🌱</p>'
			   . '<a href="'.$back.'" class="stp-c-btn">بازگشت به درخت</a></div></div>';
			return;
		}

		// نوبتش رسیده ولی قیمت‌دار و خریده‌نشده: اول پیام، بعد فروشگاه
			if ( $price > 0 && $state === 'next' ) {
			$shop = esc_url( add_query_arg( ['stp_view'=>'shop'], remove_query_arg(['stp_view','lesson']) ) );
			echo '<div class="stp-play-msg"><div class="ic">🍎</div>'
			   . '<h3>این میوه آماده‌ی چیدن است</h3>'
			   . '<p>برای باز کردنِ این درس‌نامه، آن را از فروشگاه تهیه کن. (قیمت: '.number_format_i18n($price).' اعتبار)</p>'
			   . '<a href="'.$shop.'" class="stp-c-btn">🛒 رفتن به فروشگاه</a> '
			   . '<a href="'.$back.'" class="stp-c-btn" style="background:#6c757d">بازگشت</a></div></div>';
			return;
		}

		// رایگانِ نوبت‌رسیده و هنوز باز نشده: خودکار باز کن
			/* رکوردِ progress در enrollment از ابتدا ساخته می‌شود؛ پس «رکورد دارد» لزوماً
			 * به‌معنای بازبودن نیست. برای درسِ رایگانِ آماده، purchase_lesson فقط همان
			 * رکوردِ locked را به unlocked انتقال می‌دهد و هیچ هزینه‌ای ثبت نمی‌کند. */
			if ( $price <= 0 && in_array( $state, ['next','available'], true ) ) {
				if ( class_exists('STP_Economy') ) STP_Economy::purchase_lesson( $uid, $lesson_id );
			}

		$is_external_game = (string) ( $lesson->content_type ?? 'inline' ) === 'external';
		$external_game_slug = '';
		if ( $is_external_game && (int) ( $lesson->game_package_id ?? 0 ) > 0 ) {
			$external_game_slug = sanitize_key( (string) $wpdb->get_var( $wpdb->prepare(
				"SELECT slug FROM {$wpdb->prefix}stp_game_packages WHERE id = %d",
				(int) $lesson->game_package_id
			) ) );
		}

		// محتوای داخلی یا بستهٔ بازیِ خارجی باید موجود باشد.
		if ( $is_external_game && $external_game_slug === '' ) {
			echo '<div class="stp-play-msg"><div class="ic">🎮</div><h3>بازی این درس متصل نیست</h3><p>مدیر دوره باید یک بستهٔ تأییدشده را به این درس متصل کند.</p><a href="'.$back.'" class="stp-c-btn">بازگشت به درخت</a></div></div>';
			return;
		}
		if ( ! $is_external_game && trim( (string)$lesson->content_html ) === '' ) {
			echo '<div class="stp-play-msg"><div class="ic">🛠️</div>'
			   . '<h3>این درس‌نامه هنوز محتوایی ندارد</h3>'
			   . '<p>تولیدکننده هنوز محتوای تعاملیِ این درس را کامل نکرده است.</p>'
			   . '<a href="'.$back.'" class="stp-c-btn">بازگشت به درخت</a></div></div>';
			return;
		}

		// پخشِ بازیِ درس‌نامه (تمام‌صفحه)
		echo '<div class="stp-play-stage">';
		if ( $is_external_game ) {
			echo do_shortcode( '[stp_game slug="'.$external_game_slug.'" lesson_id="'.$lesson_id.'" height="640"]' );
		} else {
			echo do_shortcode( '[stp_play_lesson lesson_id="'.$lesson_id.'" height="640"]' );
		}
		echo '</div>';

		// سرنخ‌های تفکر بخشی از مسیر واقعی درس‌اند، نه فقط یک شورت‌کدِ جداگانه.
		if ( shortcode_exists('stp_lesson_clues') ) {
			echo '<div class="stp-lesson-reflections" style="max-width:900px;margin:18px auto">';
			echo do_shortcode( '[stp_lesson_clues lesson_id="'.(int)$lesson_id.'"]' );
			echo '</div>';
		}

		// محتوای خلاق باید در همان مسیرِ بازشدهٔ درس در دسترس دانش‌آموز باشد؛
		// پیش از این فقط با درج دستیِ shortcode در یک برگه نمایش داده می‌شد.
		if ( shortcode_exists('stp_lesson_challenges') ) {
			echo '<div class="stp-lesson-creative" style="max-width:900px;margin:18px auto">';
			echo do_shortcode( '[stp_lesson_challenges lesson_id="'.(int)$lesson_id.'"]' );
			echo do_shortcode( '[stp_open_questions lesson_id="'.(int)$lesson_id.'"]' );
			echo do_shortcode( '[stp_idea_bank course_id="'.(int)$lesson->course_id.'"]' );
			echo '</div>';
		}

		// جلسهٔ گفت‌وگو باید به همین درس وصل باشد تا دانش‌آموز بداند دربارهٔ چه موضوعی است.
		if ( class_exists('STP_Room_DB') ) {
			$lesson_sessions = $wpdb->get_results( $wpdb->prepare(
				"SELECT s.*, r.name AS room_name FROM {$wpdb->prefix}stp_sessions s
				 JOIN {$wpdb->prefix}stp_rooms r ON r.id=s.room_id
				 JOIN {$wpdb->prefix}stp_room_members rm ON rm.room_id=r.id AND rm.student_id=%d
				 WHERE s.lesson_id=%d AND s.status IN ('scheduled','live') ORDER BY s.scheduled_at ASC LIMIT 3",
				$uid, $lesson_id
			) ) ?: [];
			if ( $lesson_sessions ) {
				echo '<div class="stp-lesson-sessions" dir="rtl"><h3>🎙️ گفت‌وگو دربارهٔ این درس</h3>';
				foreach ( $lesson_sessions as $session ) {
					$join_url = add_query_arg( ['stp_view'=>'session','token'=>$session->token], remove_query_arg(['stp_view','token','lesson']) );
					echo '<div class="stp-c-card"><strong>'.esc_html($session->title).'</strong><div style="color:var(--stp-muted);font-size:12px;margin:5px 0">'.esc_html(date_i18n('l j F — H:i', strtotime($session->scheduled_at))).' · '.esc_html($session->room_name).'</div><a class="stp-c-btn" href="'.esc_url($join_url).'">'.($session->status === 'live' ? '🔴 ورود به گفت‌وگوی زنده' : '⏰ مشاهدهٔ زمان جلسه').'</a></div>';
				}
				echo '</div>';
			}
		}
		echo '</div>';
	}

	/* ── کارنامه‌ی درس‌نامه (کاربر/والد/مربی، بر اساسِ تنظیماتِ کلاس) ───
	 * 3.24: دسترسی object-level (مربی فقط assigned)، وضعیت از mapper مرکزی، فرم/بازخورد از STP_Review_UI. */
	private static function report_card_screen( $user, string $role ): void {
		global $wpdb;
		$lesson_id  = intval( $_GET['lesson'] ?? 0 );
		$student_id = intval( $_GET['student'] ?? 0 ) ?: $user->ID;
		$back = esc_url( remove_query_arg( ['stp_view','lesson','student','stp_review','stp_review_reason'] ) );

		$lesson = $lesson_id ? $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) ) : null;

		// کنترلِ دسترسیِ سطح-شیء: خودش، والدِ متصل، مربیِ assigned، مدیر — شناسهٔ URL به‌تنهایی مجوز نیست
		$allowed = $lesson && STP_Authorization::can_view_student( (int) $user->ID, $student_id, $lesson_id );

		echo '<div class="stp-play-full" dir="rtl">';
		echo '<div class="stp-play-bar"><a href="'.$back.'" class="stp-play-back">→ بازگشت</a>'
		   . '<span class="stp-play-title">کارنامه'.($lesson?' — '.esc_html($lesson->title):'').'</span></div>';

		if ( ! $lesson || ! $allowed ) {
			echo '<div class="stp-play-msg"><div class="ic">🚫</div><p>دسترسی به این کارنامه ممکن نیست.</p></div></div>';
			return;
		}

		$view     = STP_Review_Service::progress_view( $student_id, $lesson_id );
		$progress = $view['progress'];
		$review   = $view['review'];
		$ui       = STP_Progress_State::ui_state( $progress );
		$can_review = (bool) STP_Authorization::review_enrollment( (int) $user->ID, $student_id, $lesson_id );
		$is_mentor_viewer = $can_review || ( $student_id !== (int) $user->ID && in_array( $role, ['stp_coach','stp_admin'], true ) );

		// جلسهٔ مجازی: صفتِ مستقل (نه جایگزین وضعیت progress)
		$fruits = STP_Roadmap::course_fruits_for_student( (int)$lesson->course_id, $student_id );
		$fstate = ''; $session_time = null;
		foreach ( $fruits as $f ) { if ( (int)($f['lesson_id']??0) === $lesson_id ) { $fstate = $f['state']; $session_time = $f['session_time'] ?? null; break; } }

		$rep = STP_Reflection_DB::lesson_report( $student_id, $lesson_id );
		echo STP_Review_UI::notice_from_request( 'front' );

		if ( empty($rep['has_data']) && ! in_array( $ui, ['pending_review','approved'], true ) ) {
			echo '<div class="stp-play-msg"><div class="ic">🌱</div><h3>هنوز کارنامه‌ای نیست</h3>'
			   . '<p>این درس‌نامه هنوز انجام نشده یا نتیجه‌ای ثبت نشده است.</p>'
			   . '<a href="'.$back.'" class="stp-c-btn">بازگشت</a></div></div>';
			return;
		}

		// دانش‌آموز/والد: منتظر بازخورد مربی
		if ( $ui === 'pending_review' && ! $is_mentor_viewer ) {
			echo STP_Review_UI::pending_notice( $back );
			if ( $session_time ) {
				$dt = date_i18n( 'l j F ساعت H:i', strtotime($session_time) );
				echo '<div class="stp-rc-card">🎥 کلاسِ مجازیِ این درس: <strong>'.esc_html($dt).'</strong></div>';
			}
			echo '</div>';
			return;
		}

		// بازخورد تأییدشده برای همهٔ بینندگان (متن، سطح، زمان)
		if ( $ui === 'approved' ) {
			echo STP_Review_UI::result_block( $review, (string) ( $progress->approved_at ?? '' ), 'front' );
		}

		// مربی: وضعیت pending + فرم (فقط اگر assigned/مدیر باشد)
		if ( $is_mentor_viewer && $ui === 'pending_review' ) {
			$meta = STP_Progress_State::ui_meta( 'pending_review' );
			echo '<div class="stp-c-card" style="border-right:4px solid var(--stp-gold,#d4a017)">'.esc_html($meta['icon'].' '.$meta['label']).' — این درس تمام شده و منتظرِ بازخوردِ توست.'
			   . ( $session_time ? ' 🎥 کلاس: <strong>'.esc_html( date_i18n( 'l j F ساعت H:i', strtotime($session_time) ) ).'</strong>' : '' ).'</div>';
		}

		// تنظیماتِ کلاس (مربی تعیین می‌کند)
		$room_id = STP_Reflection_DB::room_for_student_course( $student_id, (int)$lesson->course_id );
		$cs = STP_Reflection_DB::class_settings( $room_id );
		$numeric   = ( $cs['score_mode'] === 'numeric' );
		$show_answers_to_parent = ( $cs['parent_sees'] === 'yes' );
		$viewer_is_parent = ( $role === 'stp_parent' && $student_id !== $user->ID );
		$is_self = ( $student_id === $user->ID && $role === 'stp_student' );
		$show_dims = ! $is_self || in_array( $cs['touch'], ['report','both'], true );
		$touch_answers = ! $is_self || in_array( $cs['touch'], ['answers','both'], true );

		echo '<div class="stp-rc-body">';

		// ابعادِ عملکرد
		if ( $show_dims && ! empty($rep['dimensions']) ) {
			echo '<div class="stp-rc-card"><h4>🌟 عملکرد در این درس</h4>';
			foreach ( $rep['dimensions'] as $d ) {
				$v = (int)$d['value'];
				$disp = $numeric ? ($v.'٪') : STP_Reflection_DB::quality_label($v);
				$col = $v>=85?'#c62828':($v>=70?'#e0552b':($v>=50?'#cddc39':'#66bb6a'));
				echo '<div class="stp-rc-dim">'
				   . '<span class="stp-rc-dlabel">'.esc_html($d['icon'].' '.$d['label']).'</span>'
				   . '<span class="stp-rc-bar"><span style="width:'.$v.'%;background:'.$col.'"></span></span>'
				   . '<span class="stp-rc-dval">'.esc_html($disp).'</span></div>';
			}
			echo '</div>';
		}
		// شاهدِ قابل‌فهمِ اجرای بازی: بدون نمایش payload خام یا رتبه‌بندی اخلاقی.
		$session_evidence = (array) ( $rep['session'] ?? [] );
		if ( ! empty( $session_evidence ) && ! empty( $session_evidence['completed'] ) ) {
			echo '<div class="stp-rc-card" style="border-right:4px solid var(--stp-green,#6aa84f);background:#fbfdf9">';
			echo '<h4>🧭 شاهدِ این فعالیت</h4>';
		$evidence_bits = [];
		if ( ! empty( $rep['played_at'] ) ) {
			$evidence_bits[] = 'انجام‌شده در '.date_i18n( 'j F Y، H:i', strtotime( (string) $rep['played_at'] ) );
		}
		if ( (int) ( $session_evidence['duration_sec'] ?? 0 ) > 0 ) {
			$seconds = (int) $session_evidence['duration_sec'];
			$evidence_bits[] = 'مدت فعالیت '.( $seconds >= 60 ? floor( $seconds / 60 ).' دقیقه و '.( $seconds % 60 ).' ثانیه' : $seconds.' ثانیه' );
		}
		if ( (int) ( $session_evidence['events_count'] ?? 0 ) > 0 ) {
			$evidence_bits[] = (int) $session_evidence['events_count'].' نشانهٔ رفتاری در مسیر بازی ثبت شد';
		}
		if ( $evidence_bits ) echo '<p style="margin:0 0 8px;color:var(--stp-muted);font-size:12.5px">'.esc_html( implode( ' · ', $evidence_bits ) ).'</p>';
		$pledge = (array) ( $session_evidence['pledge'] ?? [] );
		$pledge_display = trim( (string) ( $pledge['text'] ?? '' ) );
		if ( $pledge_display === '' ) $pledge_display = trim( (string) ( $pledge['key'] ?? '' ) );
		if ( $pledge_display !== '' ) {
			echo '<div style="padding:9px 11px;background:#fff8e1;border-radius:9px;color:#6d4c00;font-size:13px;line-height:1.9">🌱 <strong>انتخاب پایانی:</strong> '.esc_html( $pledge_display ).'</div>';
		}
		echo '</div>';
		}

		// پاسخ‌های متنیِ کاربر — طبقِ تنظیمِ لمس و اجازه‌ی والد
		$can_see_answers = $touch_answers && ( ! $viewer_is_parent || $show_answers_to_parent );
		if ( ! empty($rep['reflections']) && $can_see_answers ) {
			echo '<div class="stp-rc-card"><h4>✍️ پاسخ‌ها و تأمل‌های کاربر</h4>';
			foreach ( $rep['reflections'] as $r ) {
				$txt = preg_replace( '/^\[[^\]]+\]\s*/u', '', (string) $r->response );
				if ( trim($txt) === '' ) continue;
				echo '<div class="stp-rc-refl">'.esc_html($txt).'</div>';
			}
			echo '</div>';
		} elseif ( ! empty($rep['reflections']) && $viewer_is_parent && ! $show_answers_to_parent ) {
			echo '<div class="stp-rc-card" style="color:var(--stp-muted);font-size:13px">پاسخ‌های متنیِ کاربر طبقِ تنظیمِ مربی برای والدین نمایش داده نمی‌شود.</div>';
		}

		// ابزارِ همکاری: والد → ثبتِ مشاهده؛ مربی → فرم بازخورد (فقط pending و فقط assigned)
		if ( $viewer_is_parent ) {
			echo '<a class="stp-c-btn" style="display:block;text-align:center;margin-top:6px" href="'.esc_url(self::link('home')).'">↩ ثبتِ مشاهده‌ی رشد در پنلِ من</a>';
		}
		if ( $can_review && $ui === 'pending_review' ) {
			echo '<div class="stp-c-card"><div style="font-size:13px;font-weight:600;margin-bottom:6px">🌱 پس از دیدنِ پاسخ‌ها، بازخورد و ارزیابی را ثبت کن:</div>'
			   . STP_Review_UI::form( $student_id, $lesson_id, (int) ( $progress->id ?? 0 ), 'front' ) . '</div>';
		}

		// مرحله‌ی ۴: تأییدشده → لینکِ درسِ بعدی
		if ( $fstate === 'graded' && $is_self ) {
			$next = null;
			foreach ( $fruits as $i => $f ) {
				if ( (int)($f['lesson_id']??0) === $lesson_id && isset($fruits[$i+1]) ) { $next = $fruits[$i+1]; break; }
			}
			if ( $next && ! empty($next['lesson_id']) ) {
				$nurl = esc_url( add_query_arg( ['stp_view'=>'play','lesson'=>$next['lesson_id']], $back ) );
				echo '<a class="stp-c-btn" style="display:block;text-align:center;margin-top:10px;background:var(--stp-gold-d,#8a6d00)" href="'.$nurl.'">🍏 رفتن به درسِ بعدی: '.esc_html($next['label']).'</a>';
			} else {
				echo '<div class="stp-c-card" style="text-align:center;color:var(--stp-green-dd)">🌳 تبریک! این آخرین درسِ این درخت بود.</div>';
			}
		}

		// اگر تنظیم = «هر دو»، دکمه‌ی بازیِ دوباره (فقط پیش از approval؛ پس از approval نتیجهٔ جدید ثبت نمی‌شود)
		if ( $cs['touch'] === 'both' && $student_id === $user->ID && $ui !== 'approved' ) {
			$play = esc_url( add_query_arg( ['stp_view'=>'play','lesson'=>$lesson_id], remove_query_arg(['stp_view','lesson','student']) ) );
			echo '<a class="stp-c-btn" style="display:block;text-align:center;margin-top:6px;background:#6c757d" href="'.$play.'">🔁 انجامِ دوباره‌ی درس</a>';
		}

		echo '</div></div>';
	}

	/* ── بازی‌های من برای تولیدکننده ────────────────────────────── */
	private static function creator_game_packages( int $uid ): void {
		global $wpdb;
		// لیست بازی‌های تولیدشده توسط این کاربر
		$packages = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_game_packages WHERE author_id = %d ORDER BY created_at DESC",
			$uid
		) );
		$status_labels = [
			'draft'          => 'پیش‌نویس',
			'pending_review' => 'در انتظار بازبینی',
			'approved'       => 'تأیید شده',
			'rejected'       => 'رد شده',
			'superseded'     => 'جایگزین شده',
		];
		echo '<h4 style="color:var(--stp-green-dd)">🎮 بازی‌های من</h4>';
		echo '<div class="stp-c-card" style="border-right:4px solid #6f42c1;background:#faf7ff">';
		echo '<strong>راهنمای بارگذاری بازی</strong>';
		echo '<div style="font-size:12.5px;color:var(--stp-muted);margin-top:5px;line-height:1.9">';
		echo '۱) یک پوشه با نام انگلیسی برای بازی خود انتخاب کن.<br>';
		echo '۲) فایل اصلی بازی را (با پسوند .html) در آن پوشه قرار بده.<br>';
		echo '۳) مشخصات بازی را در فرم زیر وارد کن و فایل را بارگذاری کن.<br>';
		echo '۴) پس از بارگذاری، بازی برای بازبینی ارسال می‌شود.<br>';
		echo '</div>';
		echo '</div>';

		// فرم ثبت بازی جدید
		echo '<div class="stp-c-card">';
		echo '<form method="post" action="' . admin_url('admin-post.php') . '" enctype="multipart/form-data">';
		wp_nonce_field('stp_game_package_upload', '_stp_nonce');
		echo '<input type="hidden" name="action" value="stp_game_package_upload">';
		echo '<input type="text" name="title" placeholder="عنوان بازی (مثال: همراه مهدی)" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">';
		echo '<input type="text" name="slug" placeholder="نام پوشه بازی (فقط حروف کوچک انگلیسی و خط تیره)" required pattern="[a-z0-9\\-]+" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">';
		echo '<input type="text" name="version" placeholder="نسخه (مثال: 1.0.0)" required pattern="[0-9]+\\.[0-9]+\\.[0-9]+" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:9px 10px;margin-bottom:8px">';
		echo '<div style="margin-bottom:8px"><label style="font-size:12px;color:var(--stp-muted);display:block;margin-bottom:4px">فایل اصلی بازی (HTML)</label>';
		echo '<input type="file" name="game_file" accept=".html,.htm" required style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;"></div>';
		echo '<div style="margin-bottom:8px"><label style="font-size:12px;color:var(--stp-muted);display:block;margin-bottom:4px">فایل مانیفست (JSON) - اختیاری (اگر نباشد، از مشخصات فرم ساخته می‌شود)</label>';
		echo '<input type="file" name="manifest_file" accept=".json" style="width:100%;border:1px solid var(--stp-line);border-radius:8px;padding:8px;"></div>';
		echo '<button type="submit" class="stp-c-btn">📤 بارگذاری بازی</button>';
		echo '</form>';
		echo '</div>';

		if ( empty($packages) ) {
			echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز بازی‌ای بارگذاری نکرده‌ای.</div>';
			return;
		}

		foreach ( $packages as $pkg ) {
			$status = $pkg->review_status ?? 'draft';
			$status_label = $status_labels[$status] ?? $status;
			$color = 'var(--stp-muted)';
			if ( $status === 'approved' ) $color = 'var(--stp-green)';
			if ( $status === 'rejected' ) $color = '#c0392b';
			if ( $status === 'pending_review' ) $color = '#b8860b';
			echo '<div class="stp-c-card">';
			echo '<div style="display:flex;align-items:center;gap:8px">';
			echo '<strong style="flex:1">' . esc_html($pkg->title) . '</strong>';
			echo '<span class="stp-c-pill" style="background:' . $color . '">' . esc_html($status_label) . '</span>';
			echo '</div>';
			echo '<div style="font-size:12px;color:var(--stp-muted);margin:4px 0">نام پوشه: ' . esc_html($pkg->slug) . ' • نسخه: ' . esc_html($pkg->version) . '</div>';
			if ( ! empty($pkg->review_note) ) {
				echo '<div style="font-size:12px;color:#8a5b00;background:var(--stp-gold-l);border-radius:6px;padding:5px 8px;margin-top:5px">🛡️ ' . esc_html($pkg->review_note) . '</div>';
			}
			echo '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:9px">';
			if ( $status === 'draft' || $status === 'rejected' ) {
				echo '<form method="post" action="' . admin_url('admin-post.php') . '" style="margin:0">';
				wp_nonce_field('stp_game_package_submit_review_' . $pkg->id, '_stp_nonce');
				echo '<input type="hidden" name="action" value="stp_game_package_submit_review">';
				echo '<input type="hidden" name="package_id" value="' . (int) $pkg->id . '">';
				echo '<button type="submit" class="stp-c-btn" style="font-size:13px;padding:7px 14px;background:#0d6efd">📤 ارسال برای بازبینی</button>';
				echo '</form>';
			}
			if ( $status === 'pending_review' ) {
				echo '<span class="stp-c-btn" style="font-size:13px;padding:7px 14px;background:#adb5bd;cursor:not-allowed">⏳ در صف بازبینی</span>';
			}
			if ( $status === 'approved' ) {
				echo '<span class="stp-c-btn" style="font-size:13px;padding:7px 14px;background:var(--stp-green)">✅ تأیید شده</span>';
			}
			// پیش‌نمایش
			if ( class_exists('STP_Game_Packages') ) {
				$url = STP_Game_Packages::build_entry_url( $pkg->base_path, $pkg->entry );
				if ( $url !== '' ) {
					echo '<a href="' . esc_url($url) . '" target="_blank" class="stp-c-btn" style="font-size:13px;padding:7px 14px;background:#6c757d">👁️ پیش‌نمایش</a>';
				}
			}
			echo '</div>';
			echo '</div>';
		}
	}

	/* ── استایلِ پوسته ───────────────────────────────────────────── */
	private static function styles(): void {
		?>
		<style>
		.stp-app{max-width:520px;margin:0 auto;min-height:80vh;background:#f6faf7;border-radius:18px;
			overflow:hidden;box-shadow:0 8px 40px rgba(20,83,42,.10);position:relative;padding-bottom:74px;font-family:var(--stp-font)}
		.stp-app-head{display:flex;align-items:center;justify-content:space-between;
			background:linear-gradient(135deg,var(--stp-green-d),var(--stp-green-dd));color:#fff;padding:14px 18px;position:sticky;top:0;z-index:20}
		.stp-app-brand{font-weight:800;font-size:17px}
		.stp-app-tools{display:flex;gap:8px}
		.stp-app-icon{width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.15);
			display:flex;align-items:center;justify-content:center;text-decoration:none;font-size:17px}
		.stp-app-body{padding:16px}
		.stp-app-nav{position:absolute;bottom:0;left:0;right:0;display:flex;background:#fff;
			border-top:1px solid var(--stp-line);box-shadow:0 -4px 20px rgba(0,0,0,.05)}
		.stp-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;gap:2px;
			padding:10px 4px;text-decoration:none;color:var(--stp-muted);font-size:11px;transition:color .15s}
		.stp-nav-item .ic{font-size:20px;filter:grayscale(.4);opacity:.7}
		.stp-nav-item.active{color:var(--stp-green-d);font-weight:700}
		.stp-nav-item.active .ic{filter:none;opacity:1;transform:translateY(-1px)}
		@media(max-width:540px){.stp-app{border-radius:0;box-shadow:none;min-height:100vh}}
		.stp-fruit{cursor:pointer;transition:transform .12s;transform-box:fill-box;transform-origin:center}
		.stp-fruit:hover{transform:scale(1.18)}
		.stp-play-full{max-width:520px;margin:0 auto;min-height:100vh;background:#0e1a12;display:flex;flex-direction:column}
		.stp-play-bar{display:flex;align-items:center;gap:10px;padding:12px 16px;background:linear-gradient(135deg,var(--stp-green-d),var(--stp-green-dd));color:#fff;position:sticky;top:0;z-index:30}
		.stp-play-back{color:#fff;text-decoration:none;font-size:13px;font-weight:600;background:rgba(255,255,255,.15);padding:6px 12px;border-radius:8px}
		.stp-play-title{flex:1;text-align:center;font-weight:700;font-size:14px}
		.stp-play-stage{flex:1;display:flex;align-items:center;justify-content:center;padding:8px}
		.stp-session-stage{flex:1;overflow-y:auto;padding:8px;background:#0e1a12}
		.stp-metric{display:inline-block;font-size:11.5px;background:#eef7ef;color:#2e5b34;border:1px solid #d6e9d8;border-radius:20px;padding:2px 10px}
		.stp-session-stage .stp-room-wrap{max-width:100%;color:#e8f5e9}
		.stp-play-msg{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;text-align:center;color:#e8f5e9;padding:40px 24px}
		.stp-play-msg .ic{font-size:54px}
		.stp-play-msg h3{margin:4px 0;color:#fff}
		.stp-play-msg p{color:#b8d8c0;font-size:14px;line-height:1.9;max-width:340px}
		.stp-rc-body{flex:1;overflow-y:auto;padding:14px;background:#f4f8f5}
		.stp-rc-card{background:#fff;border:1px solid var(--stp-line);border-radius:14px;padding:14px;margin-bottom:12px}
		.stp-rc-card h4{margin:0 0 10px;color:var(--stp-green-dd)}
		.stp-rc-dim{display:flex;align-items:center;gap:8px;margin:7px 0;font-size:13px}
		.stp-rc-dlabel{flex:0 0 40%;font-weight:600}
		.stp-rc-bar{flex:1;height:9px;background:#eef2ee;border-radius:6px;overflow:hidden}
		.stp-rc-bar>span{display:block;height:100%;border-radius:6px}
		.stp-rc-dval{flex:0 0 auto;font-weight:700;color:var(--stp-green-dd);min-width:52px;text-align:left}
		.stp-rc-refl{background:#f1f8e9;border-right:3px solid var(--stp-green);border-radius:8px;padding:8px 10px;margin:6px 0;font-size:13px;line-height:1.9}
		</style>
		<?php
	}
}
add_action( 'init', [ 'STP_App', 'init' ] );
