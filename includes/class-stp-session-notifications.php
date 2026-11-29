<?php
/**
 * STP_Session_Notifications — اعلان جلسات
 * پیامک هنگام ساخت جلسه + یادآوری ۳۰ دقیقه قبل
 */
defined( 'ABSPATH' ) || exit;

class STP_Session_Notifications {

    public static function init(): void {
        add_action( 'stp_session_created', [ __CLASS__, 'on_session_created' ], 10, 2 );
        add_action( 'stp_session_started', [ __CLASS__, 'on_session_started' ], 10, 1 );
        add_action( 'stp_session_ended',   [ __CLASS__, 'on_session_ended' ],   10, 2 );
        add_action( 'stp_session_reminder',[ __CLASS__, 'send_reminder' ],      10, 1 );
    }

    // ── ساخته شدن جلسه → پیامک به همه اعضا ────────────────────────

    public static function on_session_created( int $session_id, array $data ): void {
        $session = STP_Room_DB::get_session( $session_id );
        if ( ! $session ) return;

        $members  = STP_Room_DB::get_room_members( $session->room_id );
        $join_url = add_query_arg( 'token', $session->token, home_url('/stp-join/') );
        $date_fa  = date_i18n( 'l j F — ساعت H:i', strtotime($session->scheduled_at) );

        foreach ( $members as $member ) {
            $phone = get_user_meta( $member->student_id, 'stp_phone', true );
            if ( ! $phone ) continue;

            $msg = sprintf(
                "📅 جلسه «%s» برگزار می‌شود.\n⏰ %s\n🔗 لینک ورود:\n%s",
                $session->title,
                $date_fa,
                $join_url
            );
            self::sms( $phone, $msg );
        }

        /* زمان‌بندی یادآوری ۳۰ دقیقه قبل */
        $remind_at = strtotime( $session->scheduled_at ) - ( 30 * MINUTE_IN_SECONDS );
        if ( $remind_at > time() ) {
            wp_schedule_single_event(
                $remind_at,
                'stp_session_reminder',
                [ $session_id ]
            );
        }

        /* ثبت اعلان داخلی */
        foreach ( $members as $member ) {
            self::internal_notify( $member->student_id, [
                'type'    => 'session_created',
                'title'   => 'جلسه جدید: ' . $session->title,
                'message' => 'زمان: ' . $date_fa,
                'url'     => $join_url,
            ] );
        }
    }

    // ── شروع جلسه → پیامک فوری ─────────────────────────────────────

    public static function on_session_started( int $session_id ): void {
        $session  = STP_Room_DB::get_session( $session_id );
        if ( ! $session ) return;

        $members  = STP_Room_DB::get_room_members( $session->room_id );
        $join_url = add_query_arg( 'token', $session->token, home_url('/stp-join/') );

        foreach ( $members as $member ) {
            $phone = get_user_meta( $member->student_id, 'stp_phone', true );
            if ( ! $phone ) continue;

            $msg = sprintf(
                "🔴 جلسه «%s» همین الان شروع شد!\n🔗 همین حالا وارد شو:\n%s",
                $session->title,
                $join_url
            );
            self::sms( $phone, $msg );
        }

        /* اعلان داخلی */
        foreach ( $members as $member ) {
            self::internal_notify( $member->student_id, [
                'type'    => 'session_live',
                'title'   => '🔴 جلسه زنده است: ' . $session->title,
                'message' => 'همین الان وارد شو!',
                'url'     => $join_url,
            ] );
        }
    }

    // ── پایان جلسه → اطلاع‌رسانی ضبط ──────────────────────────────

    public static function on_session_ended( int $session_id, string $recording_url ): void {
        if ( ! $recording_url ) return;

        $session = STP_Room_DB::get_session( $session_id );
        if ( ! $session ) return;

        /* پیدا کردن کسانی که غیبت داشتند */
        global $wpdb;
        $absent = $wpdb->get_col( $wpdb->prepare(
            "SELECT student_id FROM {$wpdb->prefix}stp_attendance
             WHERE session_id=%d AND status='absent'",
            $session_id
        ) );

        foreach ( $absent as $student_id ) {
            $phone = get_user_meta( $student_id, 'stp_phone', true );
            if ( ! $phone ) continue;

            $join_url = add_query_arg( 'token', $session->token, home_url('/stp-join/') );
            $msg = sprintf(
                "جلسه «%s» پایان یافت.\nضبط آن در دسترس است:\n%s\n⚠️ نمره حضور برای شما ثبت نشد.",
                $session->title,
                $join_url
            );
            self::sms( $phone, $msg );
        }
    }

    // ── یادآوری ۳۰ دقیقه قبل ───────────────────────────────────────

    public static function send_reminder( int $session_id ): void {
        $session = STP_Room_DB::get_session( $session_id );
        if ( ! $session || $session->status === 'ended' ) return;

        $members  = STP_Room_DB::get_room_members( $session->room_id );
        $join_url = add_query_arg( 'token', $session->token, home_url('/stp-join/') );

        foreach ( $members as $member ) {
            $phone = get_user_meta( $member->student_id, 'stp_phone', true );
            if ( ! $phone ) continue;

            $msg = sprintf(
                "⏰ یادآوری: جلسه «%s» ۳۰ دقیقه دیگر شروع می‌شود.\n🔗 %s",
                $session->title,
                $join_url
            );
            self::sms( $phone, $msg );
        }
    }

    // ── helpers ─────────────────────────────────────────────────────

    private static function sms( string $phone, string $msg ): void {
        if ( has_action('wp_sms_send') ) {
            do_action( 'wp_sms_send', $phone, $msg );
        }
    }

    private static function internal_notify( int $user_id, array $data ): void {
        /* ذخیره در usermeta برای notification bell */
        $existing = get_user_meta( $user_id, 'stp_notifications', true ) ?: [];
        array_unshift( $existing, array_merge( $data, [
            'time' => time(),
            'read' => false,
        ] ) );
        /* نگهداری آخرین ۲۰ اعلان */
        update_user_meta( $user_id, 'stp_notifications', array_slice($existing, 0, 20) );
    }
}

add_action( 'plugins_loaded', [ 'STP_Session_Notifications', 'init' ] );
add_action( 'stp_session_reminder', [ 'STP_Session_Notifications', 'send_reminder' ], 10, 1 );
