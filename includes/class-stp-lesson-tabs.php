<?php
/** Pure decisions and asset loading for the lesson workshop tabs. */

final class STP_Lesson_Tabs {
	public const WORKSHOP = 'workshop';
	public const ADVANCED = 'advanced';

	/** Return true when the package contains graph features the workshop cannot edit. */
	public static function needs_advanced_tab( array $pkg ): bool {
		$flow = $pkg['flow'] ?? null;
		if ( ! is_array( $flow ) ) return false;
		if ( ! empty( $flow['variables'] ) ) return true;

		$nodes = $flow['nodes'] ?? null;
		if ( ! is_array( $nodes ) ) return false;
		foreach ( $nodes as $node ) {
			if ( is_array( $node ) && ( $node['type'] ?? '' ) === 'router' ) return true;
		}
		return false;
	}

	/**
	 * Select the safe initial tab for raw lesson data.
	 *
	 * Empty data is a new lesson. Legacy steps and malformed non-empty data stay
	 * in the advanced surface so the workshop cannot silently replace them.
	 */
	public static function default_tab( string $raw, $decoded, bool $is_branching ): string {
		if ( trim( $raw ) === '' || $decoded === [] ) return self::WORKSHOP;
		if ( ! is_array( $decoded ) ) return self::ADVANCED;
		if ( is_array( $decoded['steps'] ?? null ) ) return self::ADVANCED;
		if ( $is_branching ) return self::needs_advanced_tab( $decoded ) ? self::ADVANCED : self::WORKSHOP;
		return self::ADVANCED;
	}

	/**
	 * Read all runtime assets or return null. No WordPress calls are allowed.
	 */
	public static function inline_runtime( string $base_path ): ?array {
		$paths = [
			'css'   => rtrim( $base_path, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'stp-game-runtime.css',
			'juice' => rtrim( $base_path, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'stp-game-juice.js',
			'js'    => rtrim( $base_path, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'stp-game-runtime.js',
		];
		$previous = set_error_handler(
			static function ( $severity, $message, $file, $line ): void {
				if ( $severity & ( E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE ) ) {
					throw new \ErrorException( $message, 0, $severity, $file, $line );
				}
			},
			E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
		);
		try {
			$contents = [];
			foreach ( $paths as $key => $path ) {
				if ( ! is_file( $path ) || ! is_readable( $path ) ) return null;
				$value = file_get_contents( $path );
				if ( ! is_string( $value ) || $value === '' ) return null;
				$contents[ $key ] = $value;
			}
			return [
				'css' => $contents['css'],
				'js'  => $contents['juice'] . "\n;\n" . $contents['js'],
			];
		} catch ( \Throwable $e ) {
			return null;
		} finally {
			restore_error_handler();
		}
	}
}
