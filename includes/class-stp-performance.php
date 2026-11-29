<?php
defined( 'ABSPATH' ) || exit;

class STP_Performance {
    private static array $metrics = [];
    private static bool $registered = false;

    public static function init(): void {
        if ( self::$registered ) return;
        self::$registered = true;
        add_action( 'shutdown', [ __CLASS__, 'flush' ], 999 );
    }
    public static function metric( string $name, float $value = 1, array $context = [] ): void {
        self::init(); $key = sanitize_key($name);
        if ( ! isset(self::$metrics[$key]) ) self::$metrics[$key] = [ 'count'=>0, 'sum'=>0, 'context'=>$context ];
        self::$metrics[$key]['count']++; self::$metrics[$key]['sum'] += $value;
    }
    public static function time( string $name, callable $callback ) {
        $start = microtime(true); try { return $callback(); } finally { self::metric($name . '_ms', (microtime(true)-$start)*1000); }
    }
    public static function flush(): void {
        if ( ! self::$metrics || ! function_exists('get_current_user_id') ) return;
        global $wpdb;
        $table = $wpdb->prefix . 'stp_performance_metrics';
        foreach ( self::$metrics as $name => $data ) {
            $wpdb->insert( $table, [ 'metric_name'=>$name, 'sample_count'=>(int)$data['count'], 'value_sum'=>(float)$data['sum'], 'context_json'=>wp_json_encode($data['context']), 'created_at'=>current_time('mysql') ] );
        }
        self::$metrics = [];
    }
    public static function summary( int $hours = 24 ): array {
        global $wpdb; $since = current_datetime()->modify( '-' . max(1, $hours) . ' hours' )->format( 'Y-m-d H:i:s' ); $t=$wpdb->prefix.'stp_performance_metrics';
        return $wpdb->get_results($wpdb->prepare("SELECT metric_name,SUM(sample_count) sample_count,SUM(value_sum) value_sum FROM $t WHERE created_at >= %s GROUP BY metric_name ORDER BY value_sum DESC",$since), ARRAY_A) ?: [];
    }
}
