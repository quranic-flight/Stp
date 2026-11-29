<?php
/**
 * STP_Observability — لاگ ساختاریافتهٔ رویدادهای حساس برای staging و production.
 */
defined( 'ABSPATH' ) || exit;

class STP_Observability {
    public static function log( string $event, array $context = [], string $level = 'info' ): void {
        $payload = [
            'source' => 'shajareh-tayyebah',
            'version' => defined('STP_VERSION') ? STP_VERSION : '',
            'event' => sanitize_key( $event ),
            'level' => sanitize_key( $level ),
            'user_id' => get_current_user_id(),
            'request_id' => self::request_id(),
            'time' => gmdate('c'),
            'context' => self::sanitize_context( $context ),
        ];
        self::persist( $payload );
        do_action( 'stp_observability_event', $payload );
        if ( defined('WP_DEBUG_LOG') && WP_DEBUG_LOG ) {
            error_log( '[STP] ' . wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
        }
    }

    public static function request_id(): string {
        static $id = null;
        if ( null === $id ) $id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('stp-', true);
        return $id;
    }

    private static function sanitize_context( array $context ): array {
        $blocked = [ 'password', 'token', 'secret', 'authorization', 'content_html', 'game_config' ];
        foreach ( $blocked as $key ) unset( $context[ $key ] );
        return array_slice( $context, 0, 30, true );
    }

    private static function persist( array $payload ): void {
        global $wpdb;
        $wpdb->insert( $wpdb->prefix . 'stp_audit_events', [
            'event_name' => $payload['event'], 'level' => $payload['level'],
            'user_id' => (int) $payload['user_id'], 'request_id' => $payload['request_id'],
            'object_type' => sanitize_key( $payload['context']['object_type'] ?? '' ),
            'object_id' => (int) ( $payload['context']['object_id'] ?? 0 ),
            'context_json' => wp_json_encode( $payload['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            'created_at' => current_time( 'mysql' ),
        ] );
    }

    public static function summary( int $hours = 24 ): array {
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', time() - max(1, $hours) * HOUR_IN_SECONDS );
        $table = $wpdb->prefix . 'stp_audit_events';
        return [
            'total' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE created_at >= %s", $since ) ),
            'errors' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE created_at >= %s AND level IN ('error','critical')", $since ) ),
            'warnings' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE created_at >= %s AND level='warning'", $since ) ),
        ];
    }

    public static function recent( int $limit = 50 ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT id,event_name,level,user_id,request_id,object_type,object_id,context_json,created_at FROM {$wpdb->prefix}stp_audit_events ORDER BY id DESC LIMIT %d", max(1, min(200, $limit))
        ) ) ?: [];
    }
}
