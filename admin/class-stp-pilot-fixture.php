<?php
/**
 * STP_Pilot_Fixture — fixture ایزوله برای staging پایلوت ۲۱ درسی.
 * فقط رکوردهای دارای marker همین fixture قابل پاک‌سازی هستند.
 */
defined( 'ABSPATH' ) || exit;

class STP_Pilot_Fixture {
	const OPTION = 'stp_pilot_fixture';
	const OWNER_META = 'stp_pilot_fixture_owner';

	public static function init(): void {
		add_action( 'admin_post_stp_pilot_seed', [ __CLASS__, 'handle_seed' ] );
		add_action( 'admin_post_stp_pilot_smoke', [ __CLASS__, 'handle_smoke' ] );
		add_action( 'admin_post_stp_pilot_purge', [ __CLASS__, 'handle_purge' ] );
	}

	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'دسترسی ندارید.' );
	}
	private static function user( string $login, string $name, string $role, string $run_id, string $pass ): int {
		if ( get_user_by( 'login', $login ) ) return 0;
		$id = wp_insert_user( [ 'user_login' => $login, 'user_pass' => $pass, 'display_name' => $name, 'role' => $role ] );
		if ( is_wp_error( $id ) || ! $id ) return 0;
		update_user_meta( (int) $id, self::OWNER_META, $run_id );
		return (int) $id;
	}
	private static function lesson_html( int $number, string $title ): string {
		return '<div dir="rtl" style="max-width:620px;margin:20px auto;padding:24px;border-radius:16px;background:#f1f8e9;font-family:Tahoma;line-height:2"><h2>درس '.$number.': '.esc_html( $title ).'</h2><p>این محتوای نمونه برای تست مسیر پایلوت است. دانش‌آموز پس از خواندن، یک تأمل کوتاه ثبت می‌کند.</p><label>تأمل من<br><textarea name="reflection" rows="4" style="width:100%;padding:10px"></textarea></label></div>';
	}
	public static function state(): array { return (array) get_option( self::OPTION, [] ); }
	public static function run(): array {
		if ( self::state() ) return [ 'ok' => false, 'message' => 'دادهٔ نمونهٔ پایلوت از قبل ساخته شده است.' ];
		global $wpdb;
		if ( ! class_exists( 'STP_DB_V2' ) || ! class_exists( 'STP_Schema' ) ) return [ 'ok' => false, 'message' => 'هستهٔ دیتابیس آماده نیست.' ];
		$run = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'pilot21-', true );
		foreach ( [ 'stp_pilot21_student', 'stp_pilot21_parent', 'stp_pilot21_coach', 'stp_pilot21_creator', 'stp_pilot21_validator' ] as $login ) {
			if ( get_user_by( 'login', $login ) ) return [ 'ok' => false, 'message' => 'ساخت دادهٔ نمونه متوقف شد؛ نام کاربری «'.$login.'» از قبل وجود دارد.' ];
		}
		$credentials = [
			'student' => [ 'login' => 'stp_pilot21_student', 'pass' => wp_generate_password( 14, false ) ],
			'parent'  => [ 'login' => 'stp_pilot21_parent', 'pass' => wp_generate_password( 14, false ) ],
			'coach'   => [ 'login' => 'stp_pilot21_coach', 'pass' => wp_generate_password( 14, false ) ],
			'creator' => [ 'login' => 'stp_pilot21_creator', 'pass' => wp_generate_password( 14, false ) ],
			'validator' => [ 'login' => 'stp_pilot21_validator', 'pass' => wp_generate_password( 14, false ) ],
		];
		$student = self::user( $credentials['student']['login'], 'دانش‌آموز پایلوت ۲۱ درس', 'stp_student', $run, $credentials['student']['pass'] );
		$parent  = self::user( $credentials['parent']['login'], 'والد پایلوت ۲۱ درس', 'stp_parent', $run, $credentials['parent']['pass'] );
		$coach   = self::user( $credentials['coach']['login'], 'مربی پایلوت ۲۱ درس', 'stp_coach', $run, $credentials['coach']['pass'] );
		$creator = self::user( $credentials['creator']['login'], 'تولیدکنندهٔ پایلوت ۲۱ درس', 'stp_creator', $run, $credentials['creator']['pass'] );
		$validator = self::user( $credentials['validator']['login'], 'ناظر پایلوت ۲۱ درس', 'stp_validator', $run, $credentials['validator']['pass'] );
		if ( ! $student || ! $parent || ! $coach || ! $creator || ! $validator ) return [ 'ok' => false, 'message' => 'ساخت دادهٔ نمونه متوقف شد؛ یکی از نام‌های کاربری پایلوت از قبل وجود دارد.' ];
		STP_Student_Profile::save_self( $student, '2015-04-04', 'mixed' );
		$wpdb->insert( $wpdb->prefix . 'stp_relationships', [ 'parent_id' => $parent, 'student_id' => $student, 'status' => 'active', 'created_at' => current_time( 'mysql' ) ] );
		STP_Student_Profile::save_consent( $parent, $student, 'granted' );
		$now = current_time( 'mysql' );
		$wpdb->insert( $wpdb->prefix . 'stp_courses', [
			'title' => 'پایلوت شجره طیبه — ۲۱ درس', 'slug' => 'stp-pilot-21', 'description' => 'دورهٔ نمونهٔ کنترل‌شده برای پذیرش staging.',
			'age_group' => '10-12', 'gender' => 'mixed', 'tree_style' => 'classic', 'total_lessons' => 21, 'pace_days' => 1,
			'status' => 'active', 'validation_status' => 'approved', 'created_by' => $coach, 'created_at' => $now, 'updated_at' => $now,
		] );
		$course = (int) $wpdb->insert_id;
		if ( ! $course ) return [ 'ok' => false, 'message' => 'ساخت دورهٔ پایلوت ناموفق بود.' ];
		$lesson_ids = [];
		$stages = [ 'awakening', 'recognition', 'practice', 'consolidation' ];
		for ( $n = 1; $n <= 21; $n++ ) {
			$title = 'گام رشد پایلوت '.$n;
			$wpdb->insert( $wpdb->prefix . 'stp_lessons', [
				'course_id' => $course, 'lesson_number' => $n, 'title' => $title, 'stage' => $stages[ ( $n - 1 ) % 4 ],
				'content_html' => self::lesson_html( $n, $title ), 'dimensions' => wp_json_encode( [ 'empathy' => [ 'label' => 'همدلی', 'icon' => '💗' ], 'honesty' => [ 'label' => 'صداقت', 'icon' => '🕊️' ] ], JSON_UNESCAPED_UNICODE ),
				'unlock_after' => $n === 1 ? 0 : 1, 'status' => 'active', 'content_type' => 'inline', 'validation_status' => 'approved', 'created_at' => $now,
			] );
			$lesson_ids[] = (int) $wpdb->insert_id;
		}
		$wpdb->insert( $wpdb->prefix . 'stp_courses', [
			'title' => 'دورهٔ در انتظار بازبینی — تولیدکنندهٔ پایلوت', 'slug' => 'stp-pilot-review-course',
			'description' => 'محتوای نمونه برای آزمون ارتباط تولیدکننده و ناظر.', 'age_group' => '10-12', 'gender' => 'mixed',
			'tree_style' => 'classic', 'total_lessons' => 1, 'pace_days' => 1, 'status' => 'draft',
			'validation_status' => 'pending', 'created_by' => $creator, 'created_at' => $now, 'updated_at' => $now,
		] );
		$review_course = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'stp_lessons', [
			'course_id' => $review_course, 'lesson_number' => 1, 'title' => 'درس نمونهٔ در انتظار بازبینی', 'stage' => 'awakening',
			'content_html' => self::lesson_html( 1, 'درس نمونهٔ در انتظار بازبینی' ), 'dimensions' => wp_json_encode( [ 'honesty' => [ 'label' => 'صداقت', 'icon' => '🕊️' ] ], JSON_UNESCAPED_UNICODE ),
			'unlock_after' => 0, 'status' => 'draft', 'content_type' => 'inline', 'validation_status' => 'pending', 'created_at' => $now,
		] );
		$review_lesson = (int) $wpdb->insert_id;
		$enroll = STP_DB_V2::enroll_student_result( $student, $course, $coach );
		if ( empty( $enroll['ok'] ) ) return [ 'ok' => false, 'message' => 'ثبت‌نام دادهٔ نمونه ناموفق بود.' ];
		$state = [ 'run_id' => $run, 'student_id' => $student, 'parent_id' => $parent, 'coach_id' => $coach, 'creator_id' => $creator, 'validator_id' => $validator, 'course_id' => $course, 'review_course_id' => $review_course, 'review_lesson_id' => $review_lesson, 'lesson_ids' => $lesson_ids, 'enrollment_id' => (int) $enroll['enrollment_id'], 'credentials' => $credentials, 'created_at' => $now ];
		update_option( self::OPTION, $state, false );
		return [ 'ok' => true, 'message' => 'دورهٔ ۲۱ درسی، حساب‌های پنج نقش، صف بازبینی، رابطهٔ والد و ثبت‌نام ساخته شد.', 'state' => $state ];
	}
	public static function smoke(): array {
		$state = self::state();
		if ( empty( $state['student_id'] ) || empty( $state['course_id'] ) || empty( $state['lesson_ids'][0] ) ) return [ 'ok' => false, 'message' => 'ابتدا دادهٔ نمونه را بسازید.' ];
		$checks = [];
		$enroll = STP_DB_V2::enroll_student_result( (int) $state['student_id'], (int) $state['course_id'], (int) $state['coach_id'] );
		$checks['ثبت‌نام_بدون_تکرار'] = ! empty( $enroll['ok'] ) && in_array( $enroll['code'], [ 'already_enrolled', 'created' ], true );
		$lesson_id = (int) $state['lesson_ids'][0];
		$access = STP_Authorization::student_lesson_access( (int) $state['student_id'], $lesson_id );
		$checks['دسترسی_به_درس'] = ! empty( $access['ok'] );
		$key = (string) ( self::state()['smoke_key'] ?? 'pilot21-smoke-' . $state['run_id'] );
		$record = STP_Play_Session::record( (int) $state['student_id'], [ 'session' => [ 'lesson_id' => $lesson_id, 'idempotency_key' => $key, 'duration_sec' => 45, 'completed' => true ], 'scores' => [ 'empathy' => 82, 'honesty' => 76 ], 'reflections' => [ 'final_reflection' => 'در این فعالیت یاد گرفتم با دقت‌تر انتخاب کنم.' ], 'events' => [] ], $lesson_id );
		$checks['ثبت_اجرای_درس'] = ! empty( $record['ok'] );
		$current_state = self::state();
		if ( empty( $current_state['smoke_key'] ) ) { $state['smoke_key'] = $key; update_option( self::OPTION, $state, false ); }
		$report = STP_Reflection_DB::lesson_report( (int) $state['student_id'], $lesson_id );
		$checks['دریافت_کارنامه'] = ! empty( $report['has_data'] ) && ! empty( $report['session']['completed'] );
		$checks['دسترسی_تولیدکننده'] = ! empty( $state['creator_id'] ) && user_can( (int) $state['creator_id'], 'stp_manage_contents' );
		$checks['دسترسی_ناظر'] = ! empty( $state['validator_id'] ) && user_can( (int) $state['validator_id'], 'stp_validate_content' );
		global $wpdb;
		$checks['دوره_در_صف_بازبینی'] = ! empty( $state['review_course_id'] ) && 'pending' === (string) $wpdb->get_var( $wpdb->prepare( "SELECT validation_status FROM {$wpdb->prefix}stp_courses WHERE id=%d", (int) $state['review_course_id'] ) );
		$checks['درس_در_صف_بازبینی'] = ! empty( $state['review_lesson_id'] ) && 'pending' === (string) $wpdb->get_var( $wpdb->prepare( "SELECT validation_status FROM {$wpdb->prefix}stp_lessons WHERE id=%d", (int) $state['review_lesson_id'] ) );
		return [ 'ok' => ! in_array( false, $checks, true ), 'message' => 'آزمون مسیر ثبت‌نام، دسترسی، اجرای درس، کارنامه و صف تولیدکننده/ناظر اجرا شد.', 'checks' => $checks, 'record_code' => $record['code'] ?? '' ];
	}
	public static function purge(): array {
		global $wpdb; $state = self::state(); if ( empty( $state ) ) return [ 'ok' => true, 'message' => 'دادهٔ نمونه‌ای برای پاک‌سازی وجود ندارد.' ];
		$ids = array_map( 'intval', (array) ( $state['lesson_ids'] ?? [] ) ); $csv = implode( ',', array_filter( $ids ) );
		if ( $csv ) { $wpdb->query( "DELETE FROM {$wpdb->prefix}stp_reflections WHERE lesson_id IN ({$csv})" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}stp_game_pledges WHERE lesson_id IN ({$csv})" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}stp_report_events WHERE lesson_id IN ({$csv})" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}stp_play_sessions WHERE lesson_id IN ({$csv})" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}stp_lesson_progress WHERE lesson_id IN ({$csv})" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}stp_lessons WHERE id IN ({$csv})" ); }
		if ( ! empty( $state['parent_id'] ) && ! empty( $state['student_id'] ) ) $wpdb->delete( $wpdb->prefix . 'stp_relationships', [ 'parent_id' => (int) $state['parent_id'], 'student_id' => (int) $state['student_id'] ] );
		foreach ( [ 'review_lesson_id' ] as $key ) { $id = (int) ( $state[$key] ?? 0 ); if ( $id ) $wpdb->delete( $wpdb->prefix . 'stp_lessons', [ 'id' => $id ] ); }
		foreach ( [ 'course_id', 'review_course_id' ] as $key ) { $id = (int) ( $state[$key] ?? 0 ); if ( $id ) { $wpdb->delete( $wpdb->prefix . 'stp_enrollments', [ 'course_id' => $id ] ); $wpdb->delete( $wpdb->prefix . 'stp_courses', [ 'id' => $id ] ); } }
		foreach ( [ 'student_id', 'parent_id', 'coach_id', 'creator_id', 'validator_id' ] as $key ) { $id = (int) ( $state[$key] ?? 0 ); if ( $id && (string) get_user_meta( $id, self::OWNER_META, true ) === (string) $state['run_id'] ) wp_delete_user( $id ); }
		delete_option( self::OPTION ); return [ 'ok' => true, 'message' => 'دادهٔ نمونهٔ پایلوت پاک شد.' ];
	}
	public static function handle_seed(): void { self::guard(); check_admin_referer( 'stp_pilot_seed' ); $r = self::run(); set_transient( 'stp_pilot_msg', $r, 60 ); wp_safe_redirect( admin_url( 'admin.php?page=stp-pilot-fixture' ) ); exit; }
	public static function handle_smoke(): void { self::guard(); check_admin_referer( 'stp_pilot_smoke' ); $r = self::smoke(); set_transient( 'stp_pilot_msg', $r, 60 ); wp_safe_redirect( admin_url( 'admin.php?page=stp-pilot-fixture' ) ); exit; }
	public static function handle_purge(): void { self::guard(); check_admin_referer( 'stp_pilot_purge' ); $r = self::purge(); set_transient( 'stp_pilot_msg', $r, 60 ); wp_safe_redirect( admin_url( 'admin.php?page=stp-pilot-fixture' ) ); exit; }
	public static function page(): void {
		self::guard(); $state = self::state(); $msg = get_transient( 'stp_pilot_msg' ); if ( $msg ) delete_transient( 'stp_pilot_msg' );
		echo '<div class="wrap stp-admin" dir="rtl"><h1>🧪 دادهٔ نمونهٔ پایلوت ۲۱ درسی</h1><p>این ابزار فقط برای محیط آزمایشی است. داده‌ها با نشانهٔ اختصاصی ساخته می‌شوند و فقط همان‌ها پاک خواهند شد.</p>';
		if ( is_array( $msg ) ) { echo '<div class="notice notice-'.( ! empty( $msg['ok'] ) ? 'success' : 'warning' ).'"><p>'.esc_html( $msg['message'] ?? '' ).'</p>'; if ( ! empty( $msg['checks'] ) ) echo '<pre>'.esc_html( print_r( $msg['checks'], true ) ).'</pre>'; echo '</div>'; }
		if ( $state ) { echo '<div class="notice notice-success"><p>دورهٔ پایلوت فعال است: <code>'.esc_html( $state['course_id'] ).'</code> — ۲۱ درس — صف بازبینی: <code>'.esc_html( $state['review_course_id'] ?? '—' ).'</code></p><table class="widefat striped" style="max-width:760px"><thead><tr><th>نقش</th><th>نام کاربری</th><th>رمز موقت آزمایشی</th></tr></thead><tbody>'; foreach ( [ 'student' => 'دانش‌آموز', 'parent' => 'والد', 'coach' => 'مربی', 'creator' => 'تولیدکننده', 'validator' => 'ناظر' ] as $key => $label ) { $credential = (array) ( $state['credentials'][$key] ?? [] ); echo '<tr><td>'.esc_html( $label ).'</td><td><code>'.esc_html( $credential['login'] ?? '' ).'</code></td><td><code>'.esc_html( $credential['pass'] ?? 'در دسترس نیست' ).'</code></td></tr>'; } echo '</tbody></table></div>'; }
		echo '<p><strong>ترتیب پیشنهادی:</strong> ساخت دادهٔ نمونه، اجرای آزمون سریع، سپس ورود دستی با حساب‌های نشانه‌گذاری‌شده و اجرای چک‌لیست محیط آزمایشی.</p><div style="display:flex;gap:8px;flex-wrap:wrap">';
		if ( ! $state ) { echo '<form method="post" action="'.esc_url( admin_url( 'admin-post.php' ) ).'">'.wp_nonce_field( 'stp_pilot_seed', '_wpnonce', true, false ).'<input type="hidden" name="action" value="stp_pilot_seed"><button class="button button-primary">ساخت دادهٔ نمونهٔ ۲۱ درسی</button></form>'; }
		if ( $state ) { echo '<form method="post" action="'.esc_url( admin_url( 'admin-post.php' ) ).'">'.wp_nonce_field( 'stp_pilot_smoke', '_wpnonce', true, false ).'<input type="hidden" name="action" value="stp_pilot_smoke"><button class="button button-primary">اجرای آزمون سریع</button></form>'; echo '<form method="post" action="'.esc_url( admin_url( 'admin-post.php' ) ).'" onsubmit="return confirm(\'دادهٔ نمونهٔ پایلوت پاک شود؟\')">'.wp_nonce_field( 'stp_pilot_purge', '_wpnonce', true, false ).'<input type="hidden" name="action" value="stp_pilot_purge"><button class="button">پاک‌سازی دادهٔ نمونه</button></form>'; }
		echo '</div></div>';
	}
}
