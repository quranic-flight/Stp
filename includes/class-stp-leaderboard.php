<?php
/**
 * STP_Leaderboard — تابلوی قهرمانان: امتیازِ چندشاخصیِ وزنی برای کاربران، و درجه‌ی
 * والدینِ پیگیر. هدف: رقابتِ سالم — هر کس نسبت به رتبه‌ی خودش، نه فقط ۵ نفرِ اولِ مطلق.
 */
defined( 'ABSPATH' ) || exit;

class STP_Leaderboard {

	/** وزن‌های امتیازِ کاربر (قابلِ تنظیم از اینجا) */
	const W_MENTOR   = [ 'excellent'=>3, 'good'=>2, 'medium'=>1 ]; // نمره‌ی مربی به هر درس
	const W_SPECIAL  = 2;  // نشانِ ویژه/کشفِ ویژه (به یک درس)
	const W_BEST_Q   = 2;  // بهترین‌سؤال/تأمل
	const W_IDEA_VOTE= 1;  // هر رأیی که ایده‌ی کاربر در بانکِ ایده گرفته
	const W_CHALLENGE= 2;  // هر ارسالِ چالشِ پذیرفته‌شده

	/** امتیازِ کلیِ یک کاربر (مجموعِ همه‌ی منابع) */
	public static function student_score( int $student_id ): int {
		global $wpdb; $p = $wpdb->prefix;

		$mentor = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(CASE mentor_grade
				WHEN 'excellent' THEN %d WHEN 'good' THEN %d WHEN 'medium' THEN %d ELSE 0 END),0)
			 FROM {$p}stp_lesson_progress WHERE student_id=%d",
			self::W_MENTOR['excellent'], self::W_MENTOR['good'], self::W_MENTOR['medium'], $student_id ) );

		$special = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_lesson_progress WHERE student_id=%d AND special_badge=1", $student_id ) ) * self::W_SPECIAL;

		$bestq = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_reflections WHERE student_id=%d AND best_q=1", $student_id ) ) * self::W_BEST_Q;

		$ideavotes = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(votes),0) FROM {$p}stp_idea_bank WHERE student_id=%d", $student_id ) ) * self::W_IDEA_VOTE;

		$challenge = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_challenge_submissions WHERE student_id=%d AND status='approved'", $student_id ) ) * self::W_CHALLENGE;

		return $mentor + $special + $bestq + $ideavotes + $challenge;
	}

	/** رتبه‌بندیِ همه‌ی اعضای یک کلاس (room) بر اساسِ امتیاز، نزولی */
	public static function class_ranking( int $room_id ): array {
		global $wpdb;
		$students = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT rm.student_id, u.display_name FROM {$wpdb->prefix}stp_room_members rm
			 JOIN {$wpdb->users} u ON u.ID=rm.student_id WHERE rm.room_id=%d", $room_id ) ) ?: [];
		$rows = []; $seen = [];
		foreach ( $students as $s ) {
			$student_id = (int) $s->student_id;
			if ( ! $student_id || isset( $seen[ $student_id ] ) ) continue;
			$seen[ $student_id ] = true;
			$rows[] = [ 'student_id'=>$student_id, 'name'=>(string)$s->display_name, 'score'=>self::student_score($student_id) ];
		}
		usort( $rows, static function( $a, $b ) {
			$by_score = $b['score'] <=> $a['score'];
			if ( $by_score ) return $by_score;
			$by_name = strnatcasecmp( $a['name'], $b['name'] );
			return $by_name ?: ( $a['student_id'] <=> $b['student_id'] );
		} );
		$rank = 0; $last_score = null;
		foreach ( $rows as $i => &$r ) {
			if ( null === $last_score || $r['score'] !== $last_score ) $rank = $i + 1;
			$r['rank'] = $rank;
			$last_score = $r['score'];
		}
		return $rows;
	}

	/** پنجره‌ی نسبی: رتبه‌ی خودِ کاربر + چند نفرِ بالا/پایین (حداقل یک بلوکِ ۵تایی) */
	public static function windowed_view( int $room_id, int $student_id, int $span = 2 ): array {
		$all = self::class_ranking( $room_id );
		$idx = null;
		foreach ( $all as $i => $r ) if ( $r['student_id'] === $student_id ) { $idx = $i; break; }
		if ( $idx === null ) return [ 'rows'=>[], 'total'=>count($all), 'self_rank'=>null, 'top3'=>array_slice($all,0,3) ];
		$start = max( 0, $idx - $span );
		$end   = min( count($all)-1, $idx + $span );
		// اگر نزدیکِ ابتدا/انتها بودیم، پنجره را برای پرشدن به ۵ عضو گسترش بده
		while ( ($end - $start + 1) < min(5, count($all)) ) {
			if ( $start > 0 ) $start--; elseif ( $end < count($all)-1 ) $end++; else break;
		}
		return [
			'rows'      => array_slice( $all, $start, $end - $start + 1 ),
			'total'     => count($all),
			'self_rank' => (int) $all[ $idx ]['rank'],
			'top3'      => array_slice( $all, 0, 3 ),
		];
	}

	/* ── تابلوی والدینِ پیگیر: امتیاز بر اساسِ پیگیریِ رشدِ فرزند ─────── */

	public static function parent_score( int $parent_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_report_events
			 WHERE event_type='parent_growth_observed' AND student_id IN (
			   SELECT student_id FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND status='active'
			 ) AND created_at > DATE_SUB(NOW(), INTERVAL 90 DAY)", $parent_id ) );
	}

	/** درجه‌ی والد بر اساسِ امتیازِ پیگیری (تعابیرِ محترمانه، نه رقابتِ خشن) */
	public static function parent_title( int $score ): string {
		if ( $score >= 8 ) return 'والدِ پیگیر 🌟';
		if ( $score >= 4 ) return 'والدِ مطلع 🌿';
		if ( $score >= 1 ) return 'والدِ همراه 🌱';
		return '';
	}

	/** نامِ مستعارِ محترمانه برای تابلوی والدین: «والدِ [نامِ کوچکِ فرزند]» */
	public static function parent_alias( int $parent_id, int $student_id ): string {
		$child = get_userdata( $student_id );
		$first = $child ? explode( ' ', trim($child->display_name) )[0] : 'دانش‌آموز';
		return 'والدِ ' . $first;
	}

	/** تابلوی والدینِ یک کلاس، رتبه‌بندی‌شده */
	public static function parent_class_ranking( int $room_id ): array {
		global $wpdb; $p = $wpdb->prefix;
		$parents = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT r.parent_id, r.student_id FROM {$p}stp_relationships r
			 JOIN {$p}stp_room_members rm ON rm.student_id=r.student_id
			 WHERE rm.room_id=%d AND r.status='active'", $room_id ) ) ?: [];
		$rows = [];
		foreach ( $parents as $pr ) {
			$score = self::parent_score( (int)$pr->parent_id );
			$rows[] = [
				'parent_id'=>(int)$pr->parent_id, 'student_id'=>(int)$pr->student_id,
				'alias'=>self::parent_alias((int)$pr->parent_id,(int)$pr->student_id),
				'score'=>$score, 'title'=>self::parent_title($score),
			];
		}
		usort( $rows, fn($a,$b)=> $b['score'] <=> $a['score'] );
		foreach ( $rows as $i => &$r ) $r['rank'] = $i+1;
		return $rows;
	}

		/** لیدربورد رقابتیِ دانش‌آموز در محدودهٔ همان اتاق/کلاس، با برجسته‌سازی جایگاه خود دانش‌آموز. */
		public static function render_student_widget( int $room_id, int $student_id, string $self_label = '' ): string {
			if ( ! $room_id ) return '';
			// بررسی نقش کاربر
			$user = get_userdata( $student_id );
			if ( ! $user ) return '';
			$producer_roles = [ 'administrator', 'editor', 'author', 'contributor', 'producer', 'stp_creator' ];
			$is_producer = false;
			foreach ( $producer_roles as $role ) {
				if ( in_array( $role, $user->roles, true ) ) {
					$is_producer = true;
					break;
				}
			}
			// اگر کاربر تولیدکننده محتوا نیست، فقط پیشرفت شخصی را نمایش بده
			if ( ! $is_producer ) {
				$score = self::student_score( $student_id );
				ob_start();
				echo '<div class="stp-c-card"><h4 style="margin:0 0 8px;color:var(--stp-green-dd)">📈 پیشرفت شخصی</h4>';
				echo '<div style="font-size:13px;color:var(--stp-muted);margin-bottom:6px">امتیاز شما در این کلاس</div>';
				echo '<div style="text-align:center;padding:12px;background:#e8f5e9;border-radius:8px;font-size:24px;font-weight:bold">' . (int) $score . '</div>';
				echo '<div style="font-size:12px;color:var(--stp-muted);margin-top:6px">این امتیاز بر اساس عملکرد شما در درس‌ها محاسبه شده است.</div>';
				echo '</div>';
				return ob_get_clean();
			}
			$w = self::windowed_view( $room_id, $student_id, 2 );
			if ( empty( $w['rows'] ) ) return '';
			ob_start();
			echo '<div class="stp-c-card"><h4 style="margin:0 0 8px;color:var(--stp-green-dd)">🏅 موقعیتِ من در کلاس</h4>';
			if ( $w['top3'] ) {
				echo '<div style="display:flex;gap:6px;margin-bottom:8px">';
				$medals = [ 1 => '🥇', 2 => '🥈', 3 => '🥉' ];
				foreach ( $w['top3'] as $i => $t ) {
					$name = ( $t['student_id'] === $student_id ) ? ( $self_label ?: 'تو' ) : $t['name'];
					$short_name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 10 ) : substr( $name, 0, 10 );
				echo '<div style="flex:1;text-align:center;background:#fff8e1;border-radius:8px;padding:6px;font-size:11.5px">'
						. ( $medals[ (int) $t['rank'] ] ?? '' ) . '<br>' . esc_html( $short_name ) . '<br><strong>' . (int) $t['score'] . '</strong></div>';
				}
				echo '</div>';
			}
			echo '<div style="font-size:12.5px;color:var(--stp-muted);margin-bottom:6px">جایگاهِ تو: رتبه‌ی '
				. esc_html( (string) $w['self_rank'] ) . ' از ' . esc_html( (string) $w['total'] ) . '</div>';
			foreach ( $w['rows'] as $r ) {
				$is_self = ( $r['student_id'] === $student_id );
				$name = $is_self ? ( $self_label ?: 'تو' ) : $r['name'];
				echo '<div style="display:flex;justify-content:space-between;padding:5px 8px;border-radius:6px;margin:2px 0;'
					. ( $is_self ? 'background:#e8f5e9;font-weight:700' : '' ) . 'font-size:12.5px">'
					. '<span>#' . (int) $r['rank'] . ' ' . esc_html( $name ) . '</span><span>' . (int) $r['score'] . ' امتیاز</span></div>';
			}
			echo '</div>';
			return ob_get_clean();
		}

	/** ویجتِ تابلوی والدینِ پیگیر برای یک کلاس */
	public static function render_parent_widget( int $room_id, int $highlight_parent_id = 0 ): string {
		if ( ! $room_id ) return '';
		$rows = self::parent_class_ranking( $room_id );
		if ( ! $rows ) return '';
		ob_start();
		echo '<div class="stp-c-card"><h4 style="margin:0 0 8px;color:var(--stp-green-dd)">🌟 تابلوی والدینِ همراه</h4>';
		foreach ( $rows as $r ) {
			if ( ! $r['title'] ) continue; // بدونِ پیگیری، در تابلو نمی‌آید (رقابتِ فشارآور نمی‌خواهیم)
			$is_self = ($r['parent_id']===$highlight_parent_id);
			echo '<div style="display:flex;justify-content:space-between;padding:5px 8px;border-radius:6px;margin:2px 0;'
			   . ($is_self ? 'background:#e8f5e9;font-weight:700' : '').'font-size:12.5px">'
			   . '<span>'.esc_html($r['alias']).'</span><span>'.esc_html($r['title']).'</span></div>';
		}
		echo '</div>';
		return ob_get_clean();
	}
}
