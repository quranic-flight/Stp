<?php
/**
 * STP_Schema — ابزار بازرسی schema برای migration و gate آمادگی (3.25)
 * @since 3.25.0
 */
defined( 'ABSPATH' ) || exit;

class STP_Schema {

	/** gate ارزان: schema 3.24 فقط وقتی «آماده» است که migration کامل شده و نسخهٔ DB ثبت شده باشد. */
	public static function is_ready(): bool {
		return defined( 'STP_DB_VERSION' ) && (string) get_option( 'stp_db_version' ) === (string) STP_DB_VERSION
			&& empty( self::missing_325() ) && empty( self::missing_37() ) && empty( self::missing_38() );
	}

	public static function table( string $short ): string {
		global $wpdb;
		return $wpdb->prefix . $short;
	}

	public static function table_exists( string $short ): bool {
		global $wpdb;
		$t = self::table( $short );
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t;
	}

	public static function column_exists( string $short, string $column ): bool {
		global $wpdb;
		if ( ! self::table_exists( $short ) ) return false;
		$t = self::table( $short );
		return (bool) $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$t}` LIKE %s", $column ) );
	}

	public static function index_exists( string $short, string $index ): bool {
		global $wpdb;
		if ( ! self::table_exists( $short ) ) return false;
		$t = self::table( $short );
		return (bool) $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM `{$t}` WHERE Key_name = %s", $index ) );
	}

	/** فهرست الزامات schema نسخهٔ 3.24: [ 'کلید توصیفی' => [نوع, جدول, نام] ]. */
		public static function requirements_324(): array {
			return [
				'consultations.coach_response'  => [ 'column', 'stp_consultations', 'coach_response' ],
				'play_sessions.uq_student_idem' => [ 'index',  'stp_play_sessions',   'uq_student_idem' ],
			'reflections.play_session_id'   => [ 'column', 'stp_reflections',     'play_session_id' ],
			'reflections.reflection_key'    => [ 'column', 'stp_reflections',     'reflection_key' ],
			'reflections.dedupe_key'        => [ 'column', 'stp_reflections',     'dedupe_key' ],
			'reflections.uq_dedupe'         => [ 'index',  'stp_reflections',     'uq_dedupe' ],
			'report_events.dedupe_key'      => [ 'column', 'stp_report_events',   'dedupe_key' ],
			'report_events.uq_dedupe'       => [ 'index',  'stp_report_events',   'uq_dedupe' ],
			'progress_reviews.table'        => [ 'table',  'stp_progress_reviews', '' ],
			'progress_reviews.uq_progress'  => [ 'index',  'stp_progress_reviews', 'uq_progress' ],
		];
	}

	/** موارد غایب schema 3.24 (لیست خالی = آماده). */
	public static function missing_324(): array {
		$missing = [];
		foreach ( self::requirements_324() as $label => $req ) {
			list( $kind, $table, $name ) = $req;
			if ( $kind === 'table' )       $ok = self::table_exists( $table );
			elseif ( $kind === 'column' )  $ok = self::column_exists( $table, $name );
			else                           $ok = self::index_exists( $table, $name );
			if ( ! $ok ) $missing[] = $label;
		}
		return $missing;
	}

	/** نسخهٔ 3.25 همان الزامات ذخیره‌سازی 3.24 را حفظ می‌کند. */
	public static function missing_325(): array {
		return self::missing_324();
	}

	/** موارد لازم برای گفتگو و مذاکرهٔ مشاوره در DB 37. */
	public static function missing_37(): array {
		$requirements = [
			'consultations.scheduled_at'  => [ 'column', 'stp_consultations', 'scheduled_at' ],
			'consultations.offer_by'      => [ 'column', 'stp_consultations', 'offer_by' ],
			'consultations.meeting_room'  => [ 'column', 'stp_consultations', 'meeting_room' ],
			'consult_chat_messages.table' => [ 'table', 'stp_consult_chat_messages', '' ],
		];
		$missing = [];
		foreach ( $requirements as $label => $req ) {
			list( $kind, $table, $name ) = $req;
			if ( $kind === 'table' ) $ok = self::table_exists( $table );
			elseif ( $kind === 'column' ) $ok = self::column_exists( $table, $name );
			else $ok = self::index_exists( $table, $name );
			if ( ! $ok ) $missing[] = $label;
		}
		return $missing;
	}
	

	/**
	 * موارد لازم برای قرارداد بازیِ خارجی (DB 38).
	 *
	 * بدون این‌ها، بازی‌های خارجی نه ثبت می‌شوند و نه نسخه‌شان ردیابی می‌شود؛
	 * بنابراین این‌ها شرطِ «آماده بودنِ اکوسیستمِ تولید بازی» هستند.
	 */
	public static function missing_38(): array {
		$requirements = [
			'game_packages.table'          => [ 'table', 'stp_game_packages', '' ],
			'game_packages.slug'           => [ 'index', 'stp_game_packages', 'slug' ],
			'game_pledges.table'           => [ 'table', 'stp_game_pledges', '' ],
			'game_pledges.idx_student'     => [ 'index', 'stp_game_pledges', 'idx_student' ],
			'lessons.content_type'         => [ 'column', 'stp_lessons', 'content_type' ],
			'lessons.game_package_id'      => [ 'column', 'stp_lessons', 'game_package_id' ],
			'play_sessions.game_package_id' => [ 'column', 'stp_play_sessions', 'game_package_id' ],
			'play_sessions.package_version' => [ 'column', 'stp_play_sessions', 'package_version' ],
		];
		$missing = [];
		foreach ( $requirements as $label => $req ) {
			list( $kind, $table, $name ) = $req;
			if ( $kind === 'table' )       $ok = self::table_exists( $table );
			elseif ( $kind === 'column' )  $ok = self::column_exists( $table, $name );
			else                          $ok = self::index_exists( $table, $name );
			if ( ! $ok ) $missing[] = $label;
		}
		return $missing;
	}
}
