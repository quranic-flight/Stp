<?php
/**
 * STP_GamiPress_Integration — اتصال به GamiPress
 * Badge خودکار هنگام تأیید درس و نشان کشف ویژه
 */
defined( 'ABSPATH' ) || exit;
if ( ! class_exists('GamiPress') ) return;

class STP_GamiPress_Integration {

    public static function init(): void {
        add_action( 'stp_lesson_approved',      [ __CLASS__, 'on_lesson_approved' ], 10, 4 );
        add_action( 'stp_submission_approved',  [ __CLASS__, 'on_submission_approved' ], 10, 3 );
        add_action( 'gamipress_register_achievement_types', [ __CLASS__, 'register_types' ] );
    }

    /** ثبت انواع دستاورد اختصاصی */
    public static function register_types(): void {
        gamipress_register_achievement_type( 'stp-skill', [
            'singular_name' => 'مهارت شجره طیبه',
            'plural_name'   => 'مهارت‌های شجره طیبه',
            'slug'          => 'stp-skill',
        ]);
        gamipress_register_achievement_type( 'stp-discovery', [
            'singular_name' => 'کشف ویژه',
            'plural_name'   => 'کشف‌های ویژه',
            'slug'          => 'stp-discovery',
        ]);
    }

    /** هنگام تأیید درس — badge مهارت اعطا می‌شود */
    public static function on_lesson_approved(
        int $lesson_id, int $student_id, bool $real_growth, bool $special_badge
    ): void {
        /* پیدا کردن achievement متناظر با این درس */
        $achievement_id = self::find_achievement( $lesson_id, 'stp-skill' );
        if ( $achievement_id ) {
            gamipress_award_achievement_to_user( $achievement_id, $student_id );
        }

        if ( $real_growth ) {
            /* امتیاز اضافه برای رشد واقعی */
            gamipress_award_points_to_user( $student_id, 10, 'stp-points', 'رشد واقعی در درس' );
        }
    }

    /** هنگام تأیید چالش با نشان کشف ویژه */
    public static function on_submission_approved(
        int $sub_id, bool $special_badge, bool $to_bank
    ): void {
        if ( ! $special_badge ) return;
        global $wpdb;
        $student_id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT student_id FROM {$wpdb->prefix}stp_challenge_submissions WHERE id=%d", $sub_id
        ) );
        if ( ! $student_id ) return;

        $achievement_id = self::find_achievement_by_type('stp-discovery');
        if ( $achievement_id ) {
            gamipress_award_achievement_to_user($achievement_id, $student_id);
        }
    }

    private static function find_achievement( int $lesson_id, string $type ): int {
        $posts = get_posts([
            'post_type'  => $type,
            'meta_query' => [['key'=>'stp_lesson_id','value'=>$lesson_id]],
            'numberposts'=> 1,
        ]);
        return $posts ? $posts[0]->ID : 0;
    }

    private static function find_achievement_by_type( string $type ): int {
        $posts = get_posts(['post_type'=>$type,'numberposts'=>1,'orderby'=>'rand']);
        return $posts ? $posts[0]->ID : 0;
    }
}

add_action('init', ['STP_GamiPress_Integration','init']);
