<?php
defined( 'ABSPATH' ) || exit;

class STP_Cache {
    private const GROUP = 'stp';
    private const VERSION = 'v1';

    public static function key( string $name, $id = '' ): string { return self::VERSION . ':' . sanitize_key($name) . ( '' === (string)$id ? '' : ':' . absint($id) ); }
    public static function get( string $key, &$found = null ) {
        $value = wp_cache_get( $key, self::GROUP, false, $found );
        if ( $found ) STP_Performance::metric( 'cache_hit', 1, [ 'key' => $key ] );
        else STP_Performance::metric( 'cache_miss', 1, [ 'key' => $key ] );
        return $value;
    }
    public static function set( string $key, $value, int $ttl = 300 ): bool {
        return (bool) wp_cache_set( $key, $value, self::GROUP, max(1, $ttl) );
    }
    public static function delete( string $key ): bool { return (bool) wp_cache_delete( $key, self::GROUP ); }
    public static function forget_lesson( int $lesson_id ): void {
        foreach ( [ 'approved_revision', 'approved_components', 'publishable' ] as $name ) self::delete( self::key($name, $lesson_id) );
    }
}
