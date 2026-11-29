<?php
/**
 * STP_Migration_324 — migration داده برای نسخهٔ 3.25
 * additive · idempotent · بدون حذف داده · با dedupe و healing محدود به همان enrollment.
 */
defined( 'ABSPATH' ) || exit;

class STP_Migration_324 {

	const BATCH = 500;

	/** @return array{ok:bool, backfilled:int, deduped:int} */
	public static function prepare(): array {
		global $wpdb;
		$out = [ 'ok' => true, 'backfilled' => 0, 'deduped' => 0 ];

		// play-session idempotency: فقط وقتی ستون/شاخص هنوز آماده نیست، داده را آماده کن.
		$t = $wpdb->prefix . 'stp_play_sessions';
		if ( STP_Schema::table_exists( 'stp_play_sessions' ) && STP_Schema::column_exists( 'stp_play_sessions', 'idempotency_key' ) && ! STP_Schema::index_exists( 'stp_play_sessions', 'uq_student_idem' ) ) {
			do {
				$ids = $wpdb->get_col( "SELECT id FROM {$t} WHERE idempotency_key = '' OR idempotency_key IS NULL ORDER BY id ASC LIMIT " . (int) self::BATCH );
				foreach ( (array) $ids as $id ) {
					$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET idempotency_key = %s WHERE id = %d", 'legacy-row-' . (int) $id, (int) $id ) );
					$out['backfilled']++;
				}
			} while ( ! empty( $ids ) && count( $ids ) === self::BATCH );

			$dups = $wpdb->get_results( "SELECT student_id, idempotency_key, MIN(id) AS keep_id FROM {$t} GROUP BY student_id, idempotency_key HAVING COUNT(*) > 1" );
			foreach ( (array) $dups as $d ) {
				$others = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE student_id = %d AND idempotency_key = %s AND id <> %d ORDER BY id ASC", (int) $d->student_id, (string) $d->idempotency_key, (int) $d->keep_id ) );
				foreach ( (array) $others as $oid ) {
					$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET idempotency_key = %s WHERE id = %d", substr( 'dup-' . (int) $oid . '-' . $d->idempotency_key, 0, 64 ), (int) $oid ) );
					$out['deduped']++;
				}
			}
		}

		// reflection dedupe: مقدار خالی و duplicate پیش از unique index یکتا می‌شود.
		$rf = $wpdb->prefix . 'stp_reflections';
		if ( STP_Schema::table_exists( 'stp_reflections' ) && STP_Schema::column_exists( 'stp_reflections', 'dedupe_key' ) && ! STP_Schema::index_exists( 'stp_reflections', 'uq_dedupe' ) ) {
			do {
				$rows = $wpdb->get_results( "SELECT id FROM {$rf} WHERE dedupe_key = '' OR dedupe_key IS NULL ORDER BY id ASC LIMIT " . (int) self::BATCH );
				foreach ( (array) $rows as $r ) {
					$wpdb->query( $wpdb->prepare( "UPDATE {$rf} SET dedupe_key = %s WHERE id = %d", 'legacy-reflection-' . (int) $r->id, (int) $r->id ) );
					$out['backfilled']++;
				}
			} while ( ! empty( $rows ) && count( $rows ) === self::BATCH );
			$dups = $wpdb->get_results( "SELECT dedupe_key, MIN(id) AS keep_id FROM {$rf} WHERE dedupe_key <> '' GROUP BY dedupe_key HAVING COUNT(*) > 1" );
			foreach ( (array) $dups as $d ) {
				$others = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$rf} WHERE dedupe_key = %s AND id <> %d ORDER BY id ASC", (string) $d->dedupe_key, (int) $d->keep_id ) );
				foreach ( (array) $others as $oid ) {
					$wpdb->query( $wpdb->prepare( "UPDATE {$rf} SET dedupe_key = %s WHERE id = %d", 'dup-reflection-' . (int) $oid, (int) $oid ) );
					$out['deduped']++;
				}
			}
		}
		return $out;
	}

	/** @return array{ok:bool, normalized:int, healed:int, keys_backfilled:int, error?:string} */
	public static function finalize(): array {
		global $wpdb;
		$out = [ 'ok' => true, 'normalized' => 0, 'healed' => 0, 'keys_backfilled' => 0 ];
		$missing = STP_Schema::missing_325();
		if ( $missing ) return [ 'ok' => false, 'normalized' => 0, 'healed' => 0, 'keys_backfilled' => 0, 'error' => 'schema_incomplete: ' . implode( ',', $missing ) ];
		$lp = $wpdb->prefix . 'stp_lesson_progress';

		foreach ( [ 'not_started' => 'locked', 'in_progress' => 'unlocked', 'pending_review' => 'submitted', 'reviewed' => 'approved' ] as $alias => $canon ) {
			$n = $wpdb->query( $wpdb->prepare( "UPDATE {$lp} SET status = %s WHERE status = %s", $canon, $alias ) );
			if ( is_numeric( $n ) ) $out['normalized'] += (int) $n;
		}

		// فقط completion متصل به همان enrollment معتبر است؛ reflection orphan دلیل healing نیست.
		$unlocked_sql = STP_Progress_State::sql_in( STP_Progress_State::UNLOCKED, 'lp.status' );
		$candidates = $wpdb->get_results(
			"SELECT lp.id, lp.enrollment_id, lp.student_id, lp.lesson_id, lp.status, lp.session_id
			 FROM {$lp} lp
			 WHERE {$unlocked_sql}
			   AND ( EXISTS ( SELECT 1 FROM {$wpdb->prefix}stp_play_sessions ps
			                  WHERE ps.student_id = lp.student_id AND ps.lesson_id = lp.lesson_id AND ps.completed = 1
			                    AND ( ps.enrollment_id = lp.enrollment_id OR ps.enrollment_id = 0 ) )
			      OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}stp_reflections r
			                  JOIN {$wpdb->prefix}stp_play_sessions ps2 ON ps2.id = r.play_session_id AND ps2.completed = 1
			                  WHERE r.student_id = lp.student_id AND r.lesson_id = lp.lesson_id AND r.clue_id = 0
			                    AND ( ps2.enrollment_id = lp.enrollment_id OR ps2.enrollment_id = 0 ) ) )
			 ORDER BY lp.id ASC" );
		foreach ( (array) $candidates as $c ) {
			$sess = $wpdb->get_row( $wpdb->prepare( "SELECT id, created_at FROM {$wpdb->prefix}stp_play_sessions WHERE student_id = %d AND lesson_id = %d AND completed = 1 AND ( enrollment_id = %d OR enrollment_id = 0 ) ORDER BY id DESC LIMIT 1", (int) $c->student_id, (int) $c->lesson_id, (int) $c->enrollment_id ) );
			$session_sql = $sess && (int) $c->session_id === 0 ? ', session_id = ' . (int) $sess->id : '';
			$affected = $wpdb->query( $wpdb->prepare( "UPDATE {$lp} SET status = %s, submitted_at = COALESCE(submitted_at, %s){$session_sql} WHERE id = %d AND " . STP_Progress_State::sql_in( STP_Progress_State::UNLOCKED, 'status' ), STP_Progress_State::PENDING_REVIEW, $sess ? (string) $sess->created_at : current_time( 'mysql' ), (int) $c->id ) );
			if ( (int) $affected === 1 ) {
				$out['healed']++;
				if ( class_exists( 'STP_Observability' ) ) STP_Observability::log( 'legacy_progress_healed', [ 'object_type' => 'lesson_progress', 'object_id' => (int) $c->id, 'prior_status' => (string) $c->status, 'new_status' => STP_Progress_State::PENDING_REVIEW, 'student_id' => (int) $c->student_id, 'lesson_id' => (int) $c->lesson_id ], 'warning' );
			}
		}

		$rf = $wpdb->prefix . 'stp_reflections';
		do {
			$rows = $wpdb->get_results( "SELECT id, response, dedupe_key FROM {$rf} WHERE clue_id = 0 AND ( reflection_key = '' OR dedupe_key = '' OR dedupe_key IS NULL ) ORDER BY id ASC LIMIT " . (int) self::BATCH );
			$progress = 0;
			foreach ( (array) $rows as $r ) {
				$key = 'legacy';
				if ( preg_match( '/^\[([a-z_]{1,40})\]/', (string) $r->response, $m ) ) $key = $m[1];
				$wpdb->query( $wpdb->prepare( "UPDATE {$rf} SET reflection_key = CASE WHEN reflection_key = '' THEN %s ELSE reflection_key END, dedupe_key = CASE WHEN dedupe_key = '' OR dedupe_key IS NULL THEN %s ELSE dedupe_key END WHERE id = %d", $key, 'legacy-reflection-' . (int) $r->id, (int) $r->id ) );
				$out['keys_backfilled']++; $progress++;
			}
		} while ( ! empty( $rows ) && $progress === self::BATCH );
		return $out;
	}
}
