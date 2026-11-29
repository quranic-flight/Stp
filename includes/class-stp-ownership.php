<?php
/** Central ownership checks for creator-owned courses and lessons. */
defined( 'ABSPATH' ) || exit;

final class STP_Ownership {
    public static function can_manage_course( int $course_id, int $user_id = 0 ): bool {
        if ( $course_id <= 0 ) return false;
        $user_id = $user_id ?: get_current_user_id();
        if ( $user_id <= 0 ) return false;
        if ( user_can( $user_id, 'manage_stp_users' ) || user_can( $user_id, 'manage_options' ) ) return true;
        global $wpdb;
        $owner = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id
        ) );
        return $owner > 0 && $owner === $user_id;
    }

    public static function can_manage_lesson( int $lesson_id, int $user_id = 0 ): bool {
        if ( $lesson_id <= 0 ) return false;
        global $wpdb;
        $course_id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id
        ) );
        return $course_id > 0 && self::can_manage_course( $course_id, $user_id );
    }

    public static function transfer_course( int $course_id, int $new_owner ): bool {
        if ( ! current_user_can( 'manage_stp_users' ) || $course_id <= 0 || $new_owner <= 0 ) return false;
        if ( ! get_userdata( $new_owner ) ) return false;
        global $wpdb;
        return false !== $wpdb->update(
            $wpdb->prefix . 'stp_courses',
            [ 'created_by' => $new_owner, 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $course_id ], [ '%d', '%s' ], [ '%d' ]
        );
    }
}
