<?php
/**
 * STP_SMS_Hooks — پیامک‌های خودکار شجره طیبه
 * وابستگی: افزونه WSMS (WP SMS)
 */
defined( 'ABSPATH' ) || exit;

class STP_SMS_Hooks {

    public static function init(): void {
        /* تأیید درس → پیامک به دانش‌آموز + والدین */
        add_action( 'stp_lesson_approved', [ __CLASS__, 'on_lesson_approved' ], 10, 4 );

        /* باز شدن درس بعدی → پیامک به دانش‌آموز */
        add_action( 'stp_lesson_unlocked', [ __CLASS__, 'on_lesson_unlocked' ], 10, 2 );

        /* ارسال استعلام رشد واقعی (۴۸ ساعت بعد از تأیید) */
        add_action( 'stp_ask_parent_growth', [ __CLASS__, 'ask_parent_real_growth' ], 10, 3 );

        /* پاسخ والدین به استعلام رشد — از لینک پیامک */
        add_action( 'init', [ __CLASS__, 'handle_parent_growth_response' ] );

        /* اصلاح: وقتی والد تأیید کرد، مربی باید مطلع شود — قبلاً این رویداد به هیچ‌جا وصل نبود */
        add_action( 'stp_parent_confirmed_growth', [ __CLASS__, 'on_parent_confirmed_growth' ], 10, 2 );
    }

    // ────────────────────────────────────────────────────────────────
    // اطلاع به مربی پس از تأییدِ رشدِ واقعی توسط والد
    // ────────────────────────────────────────────────────────────────

    public static function on_parent_confirmed_growth( int $lesson_id, int $student_id ): void {
        if ( ! class_exists('STP_Notify') || ! class_exists('STP_DB_V2') ) return;

        $lesson = STP_DB_V2::get_lesson( $lesson_id );
        if ( ! $lesson ) return;

        $enrollment = STP_DB_V2::get_enrollment( $student_id, (int) $lesson->course_id );
        $coach_id   = $enrollment ? (int) $enrollment->coach_id : 0;
        if ( ! $coach_id ) return;

        $student = get_user_by( 'id', $student_id );
        STP_Notify::push(
            $coach_id,
            '🌱 والد رشدِ واقعی را تأیید کرد',
            sprintf(
                'والدِ «%s» تأیید کرد که رشدِ واقعی در درسِ «%s» را در رفتار روزمره دیده‌اند. برای اعطای نشانِ «رشد واقعی» این درس را بررسی و تأیید کنید.',
                $student ? $student->display_name : '',
                $lesson->title ?? ''
            ),
            'success'
        );
    }

    // ────────────────────────────────────────────────────────────────
    // تأیید درس
    // ────────────────────────────────────────────────────────────────

    public static function on_lesson_approved(
        int $lesson_id, int $student_id, bool $real_growth, bool $special_badge
    ): void {
        if ( ! self::wsms_active() ) return;

        $lesson  = STP_DB_V2::get_lesson( $lesson_id );
        $student = get_user_by( 'id', $student_id );
        if ( ! $lesson || ! $student ) return;

        $skill_name = $lesson->title ?? 'این درس';

        /* پیامک به دانش‌آموز */
        $student_phone = get_user_meta( $student_id, 'stp_phone', true );
        if ( $student_phone ) {
            $msg = sprintf(
                'آفرین %s! درس «%s» با موفقیت تأیید شد. یک میوه جدید روی درختت روشن شد 🌳',
                $student->display_name,
                $skill_name
            );
            self::send( $student_phone, $msg );
        }

        /* پیامک به والدین */
        $parent_ids = STP_DB_V2::get_parents_of_student( $student_id );
        foreach ( $parent_ids as $parent_id ) {
            $parent_phone = get_user_meta( $parent_id, 'stp_phone', true );
            if ( ! $parent_phone ) continue;

            $msg = sprintf(
                'فرزند شما درک خوبی از موضوع «%s» داشت ✨ پیشرفت او را در سایت ببینید.',
                $skill_name
            );
            self::send( $parent_phone, $msg );
        }

        /* زمان‌بندی استعلام رشد ۴۸ ساعت بعد */
        if ( ! wp_next_scheduled( 'stp_ask_parent_growth', [ $lesson_id, $student_id ] ) ) {
            wp_schedule_single_event(
                time() + 2 * DAY_IN_SECONDS,
                'stp_ask_parent_growth',
                [ $lesson_id, $student_id, $skill_name ]
            );
        }
    }

    // ────────────────────────────────────────────────────────────────
    // باز شدن درس جدید
    // ────────────────────────────────────────────────────────────────

    public static function on_lesson_unlocked( int $lesson_id, int $student_id ): void {
        if ( ! self::wsms_active() ) return;

        $lesson        = STP_DB_V2::get_lesson( $lesson_id );
        $student_phone = get_user_meta( $student_id, 'stp_phone', true );
        if ( ! $lesson || ! $student_phone ) return;

        $msg = sprintf(
            '🌱 درس جدید «%s» برای شما باز شد! وارد سایت شوید و ادامه دهید.',
            $lesson->title
        );
        self::send( $student_phone, $msg );
    }

    // ────────────────────────────────────────────────────────────────
    // استعلام رشد واقعی از والدین
    // ────────────────────────────────────────────────────────────────

    public static function ask_parent_real_growth(
        int $lesson_id, int $student_id, string $skill_name
    ): void {
        if ( ! self::wsms_active() ) return;

        $parent_ids = STP_DB_V2::get_parents_of_student( $student_id );
        $student    = get_user_by( 'id', $student_id );

        foreach ( $parent_ids as $parent_id ) {
            $parent_phone = get_user_meta( $parent_id, 'stp_phone', true );
            if ( ! $parent_phone ) continue;

            /* توکن یکبارمصرف */
            $token = wp_generate_password( 16, false );
            set_transient(
                "stp_growth_{$token}",
                [ 'lesson_id' => $lesson_id, 'student_id' => $student_id, 'parent_id' => $parent_id ],
                7 * DAY_IN_SECONDS
            );

            $yes_url = add_query_arg([
                'stp_growth' => 'yes',
                'token'      => $token,
            ], home_url('/') );

            $no_url  = add_query_arg([
                'stp_growth' => 'no',
                'token'      => $token,
            ], home_url('/') );

            $msg = sprintf(
                "والدین گرامی %s،\n«%s» موضوع درس اخیر فرزندتان بود.\nآیا در رفتار روزانه او تفاوتی دیده‌اید؟\n✅ بله: %s\n❌ خیر: %s",
                $student ? $student->display_name : '',
                $skill_name,
                $yes_url,
                $no_url
            );
            self::send( $parent_phone, $msg );
        }
    }

    // ────────────────────────────────────────────────────────────────
    // پردازش پاسخ والدین
    // ────────────────────────────────────────────────────────────────

    public static function handle_parent_growth_response(): void {
        if ( empty( $_GET['stp_growth'] ) || empty( $_GET['token'] ) ) return;

        $response = sanitize_text_field( $_GET['stp_growth'] );
        $token    = sanitize_text_field( $_GET['token'] );
        $data     = get_transient( "stp_growth_{$token}" );

        if ( ! $data ) {
            wp_die( 'این لینک منقضی شده یا قبلاً استفاده شده است.' );
        }

        delete_transient( "stp_growth_{$token}" );

        if ( $response === 'yes' ) {
            /* ثبت رشد واقعی — در انتظار تأیید مربی */
            update_user_meta(
                $data['student_id'],
                "stp_growth_pending_{$data['lesson_id']}",
                [ 'confirmed_by_parent' => $data['parent_id'], 'time' => time() ]
            );

            /* اطلاع به مربی */
            do_action( 'stp_parent_confirmed_growth', $data['lesson_id'], $data['student_id'] );

            wp_die(
                '✅ ممنون از پاسخ شما. پاسخ شما برای مربی ارسال شد و در صورت تأیید، نشان «رشد واقعی» به فرزندتان اعطا می‌شود.',
                'ثبت شد'
            );
        } else {
            wp_die(
                'ممنون از صداقت شما. این اطلاعات به مربی کمک می‌کند تا سیر آموزشی بهتری طراحی کند.',
                'ثبت شد'
            );
        }
    }

    // ────────────────────────────────────────────────────────────────
    // Helper — ارسال پیامک از طریق WSMS
    // ────────────────────────────────────────────────────────────────

    private static function send( string $phone, string $message ): void {
        /* WSMS action */
        do_action( 'wp_sms_send', $phone, $message );
    }

    private static function wsms_active(): bool {
        return function_exists( 'wp_sms_send' )
            || has_action( 'wp_sms_send' );
    }
}

add_action( 'plugins_loaded', [ 'STP_SMS_Hooks', 'init' ] );
