<?php
/**
 * STP_REST_API — REST endpoints برای اپ موبایل
 * Base: /wp-json/stp/v2/
 */
defined( 'ABSPATH' ) || exit;

class STP_REST_API {

    public static function init(): void {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    public static function register_routes(): void {
        $ns = 'stp/v2';

        /* ── احراز هویت ───────────────────────────────────────────── */
        register_rest_route( $ns, '/auth/me', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_me' ],
            'permission_callback' => '__return_true',
        ]);

        /* ── دوره‌ها ───────────────────────────────────────────────── */
        register_rest_route( $ns, '/courses', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_courses' ],
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);

        register_rest_route( $ns, '/courses/(?P<id>\d+)/tree', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_tree' ],
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);

        /* ── درس‌ها ────────────────────────────────────────────────── */
        register_rest_route( $ns, '/lessons/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_lesson' ],
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);

        /* ── کارنامه ───────────────────────────────────────────────── */
        register_rest_route( $ns, '/report-card', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_report_card' ],
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);

        /* ── جلسات ─────────────────────────────────────────────────── */
        register_rest_route( $ns, '/sessions', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_sessions' ],
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);

        /* ── اعلان‌ها ──────────────────────────────────────────────── */
        register_rest_route( $ns, '/notifications', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_notifications' ],
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);

        /* ── بانک ایده ─────────────────────────────────────────────── */
        register_rest_route( $ns, '/idea-bank', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_idea_bank' ],
            /* ایده‌ها شامل نام دانش‌آموز و media_url هستند؛ عمومی‌سازی بدون consent مجاز نیست. */
            'permission_callback' => [ __CLASS__, 'is_logged_in' ],
        ]);
    }

    // ── callbacks ────────────────────────────────────────────────────

    public static function get_me( WP_REST_Request $req ): WP_REST_Response {
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response(['logged_in' => false], 200);
        }
        $user = wp_get_current_user();
        return new WP_REST_Response([
            'logged_in'    => true,
            'id'           => $user->ID,
            'name'         => $user->display_name,
            'email'        => $user->user_email,
            'roles'        => $user->roles,
            'avatar'       => get_avatar_url($user->ID, ['size'=>80]),
        ], 200);
    }

    public static function get_courses( WP_REST_Request $req ): WP_REST_Response {
        $started = microtime(true);
        $data = STP_DB_V2::get_courses(['status'=>'active','per_page'=>50]);
        $data['items'] = array_values( array_filter( $data['items'], static function( $course ) {
            return 'approved' === (string) $course->validation_status;
        } ) );
        STP_Performance::metric('rest_courses_ms', (microtime(true)-$started)*1000); return new WP_REST_Response($data['items'], 200);
    }

    public static function get_tree( WP_REST_Request $req ): WP_REST_Response {
        $started = microtime(true);
        $course_id  = intval( $req['id'] );
        $student_id = get_current_user_id();
        $data       = STP_DB_V2::get_tree_data($student_id, $course_id);
        if ( empty($data) ) {
            STP_Performance::metric('rest_tree_ms', (microtime(true)-$started)*1000); return new WP_REST_Response(['error'=>'ثبت‌نام نشده‌اید'], 403);
        }
        STP_Performance::metric('rest_tree_ms', (microtime(true)-$started)*1000); return new WP_REST_Response($data, 200);
    }

    public static function get_lesson( WP_REST_Request $req ): WP_REST_Response {
        $started = microtime(true);
        $lesson = STP_DB_V2::get_lesson( intval($req['id']) );
        if ( ! $lesson ) return new WP_REST_Response(['error'=>'پیدا نشد'], 404);

        /* اصلاح IDOR: کاربر باید در دورهٔ این درس ثبت‌نام فعال داشته باشد یا مدیر/مربی باشد */
        $uid = get_current_user_id();
        $enrollment = STP_DB_V2::get_enrollment( $uid, (int) $lesson->course_id );
        $has_access = current_user_can('manage_stp_users') || current_user_can('stp_view_all_attempts')
            || ( $enrollment && class_exists('STP_Access_Policy') && STP_Access_Policy::can_student_access_lesson( $uid, (int) $enrollment->id, (int) $lesson->id ) );
        if ( ! $has_access ) {
            if ( class_exists('STP_Observability') ) STP_Observability::log( 'rest_lesson_denied', [ 'lesson_id' => (int) $lesson->id ], 'warning' );
            STP_Performance::metric('rest_lesson_ms', (microtime(true)-$started)*1000); return new WP_REST_Response(['error'=>'در این دوره ثبت‌نام نکرده‌اید'], 403);
        }

        if ( class_exists('STP_Observability') ) STP_Observability::log( 'rest_lesson_read', [ 'lesson_id' => (int) $lesson->id ] );

        $plan = STP_Reflection_DB::get_lesson_plan( $lesson->id );
        $approved_revision = class_exists('STP_Content_Revisions') ? STP_Content_Revisions::get_approved_revision( (int) $lesson->id ) : null;
        STP_Performance::metric('rest_lesson_ms', (microtime(true)-$started)*1000); return new WP_REST_Response([
            'lesson' => [
                'id' => (int) $lesson->id,
                'course_id' => (int) $lesson->course_id,
                'lesson_number' => (int) $lesson->lesson_number,
                'title' => $lesson->title,
                'stage' => $lesson->stage,
                'content_html' => class_exists('STP_Content_Revisions') ? STP_Content_Revisions::get_reader_content( (int) $lesson->id ) : '',
                'game_config' => $approved_revision ? $approved_revision->game_config : '',
            ],
            'plan'   => $plan,
            'clues'  => class_exists('STP_Content_Revisions') ? STP_Content_Revisions::public_component_rows( (int) $lesson->id, 'clues' ) : [],
        ], 200);
    }

    public static function get_report_card( WP_REST_Request $req ): WP_REST_Response {
        $report = STP_Reflection_DB::get_report_card( get_current_user_id() );
        return new WP_REST_Response($report, 200);
    }

    public static function get_sessions( WP_REST_Request $req ): WP_REST_Response {
        $sessions = STP_Room_DB::get_upcoming_sessions(0, get_current_user_id());
        return new WP_REST_Response($sessions, 200);
    }

    public static function get_notifications( WP_REST_Request $req ): WP_REST_Response {
        $notifs = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        return new WP_REST_Response(array_slice($notifs,0,20), 200);
    }

    public static function get_idea_bank( WP_REST_Request $req ): WP_REST_Response {
        $month = sanitize_text_field($req->get_param('month') ?? date('Y-m'));
        $data  = STP_Creative_DB::get_idea_bank(0, $month, 20, 1);
        return new WP_REST_Response($data, 200);
    }

    // ── permission ───────────────────────────────────────────────────

    public static function is_logged_in(): bool {
        return is_user_logged_in();
    }
}

add_action('init', ['STP_REST_API','init']);
