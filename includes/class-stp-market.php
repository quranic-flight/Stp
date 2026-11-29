<?php
/**
 * STP_Market — سنجه‌های چندمحورِ بازارچه + بازخوردِ بهره‌مندان.
 * فلسفه: کیفیت و اثر محورند؛ فروش/محبوبیت فقط سیگنالِ فرعی (رقابتِ سالم، نه ریا).
 */
defined( 'ABSPATH' ) || exit;

class STP_Market {

	/** سنجه‌های یک دوره (محاسبه‌ی زنده از داده‌ی موجود) */
	public static function course_metrics( int $course_id ): array {
		/* فاز ۵ نقشه‌راه: این تابع تا ۴+۶×تعداد‌درس‌ها کوئری می‌زند و در marketplace()
		 * برای هر دوره صدا زده می‌شود — روی یک صفحه‌ی بازارچه با ۶۰ دوره این می‌توانست
		 * هزاران کوئری بشود. چون این سنجه‌ها لحظه‌به‌لحظه نیاز به دقت ندارند، با
		 * transient کش می‌شوند. */
		$cache_key = 'stp_course_metrics_' . $course_id;
		$cached    = get_transient( $cache_key );
		if ( $cached !== false ) return $cached;

		global $wpdb;
		$p = $wpdb->prefix;

		$uses = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_enrollments WHERE course_id=%d", $course_id ) );

		// میانگینِ کیفیتِ عملکردِ یادگیرندگان (از کارنامه‌ها)
		$avg_quality = (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT AVG(lp.score) FROM {$p}stp_lesson_progress lp
			 JOIN {$p}stp_lessons l ON l.id=lp.lesson_id
			 WHERE l.course_id=%d AND lp.score>0", $course_id ) );

		// نرخِ رشدِ واقعی = نسبتِ درس‌های تأییدشده به درس‌های انجام‌شده
		$played = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_lesson_progress lp
			 JOIN {$p}stp_lessons l ON l.id=lp.lesson_id
			 WHERE l.course_id=%d AND (lp.score>0 OR " . STP_Progress_State::sql_in( STP_Progress_State::PENDING_REVIEW, 'lp.status' ) . " OR " . STP_Progress_State::sql_in( STP_Progress_State::APPROVED, 'lp.status' ) . ")", $course_id ) );
		$grown = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_lesson_progress lp
			 JOIN {$p}stp_lessons l ON l.id=lp.lesson_id
			 WHERE l.course_id=%d AND lp.real_growth=1", $course_id ) );
		$growth_rate = $played > 0 ? ($grown / $played) : 0.0;

		// رضایت (میانگینِ ستاره‌ها) + تعداد بازخورد
		$sat = $wpdb->get_row( $wpdb->prepare(
			"SELECT AVG(stars) avg_s, COUNT(*) cnt FROM {$p}stp_ratings WHERE course_id=%d AND stars>0", $course_id ) );
		$satisfaction = $sat ? (float) $sat->avg_s : 0.0;
		$rating_count = $sat ? (int) $sat->cnt : 0;

		// نرخِ غنی‌سازی: طرحِ درس + سرنخ + چالش + سؤالِ باز — اختیاری، ولی روی رتبه اثر دارد
		$lesson_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$p}stp_lessons WHERE course_id=%d", $course_id ) );
		$total_l = count($lesson_ids); $enrich_points = 0;
		if ( $total_l > 0 ) {
			foreach ( $lesson_ids as $lid ) {
				$lid = (int)$lid;
				$plan = $wpdb->get_row( $wpdb->prepare(
					"SELECT learner_profile,goals,expected_output,emotional_map,probable_questions,
					        understanding_signals,real_world_bridge,between_session_task,approval_criteria,mother_ayah
					 FROM {$p}stp_lesson_plans WHERE lesson_id=%d", $lid ) );
				$pf = 0; if ( $plan ) foreach ( (array)$plan as $v ) if ( trim((string)$v) !== '' ) $pf++;
				if ( $pf >= 7 ) $enrich_points++;
				if ( (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM {$p}stp_lesson_clues WHERE lesson_id=%d",$lid) ) > 0 ) $enrich_points++;
				if ( (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM {$p}stp_challenges WHERE lesson_id=%d",$lid) ) > 0 ) $enrich_points++;
				if ( (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM {$p}stp_open_questions WHERE lesson_id=%d",$lid) ) > 0 ) $enrich_points++;
			}
		}
		$enrichment_rate = $total_l > 0 ? ( $enrich_points / ($total_l*4) ) : 0.0; // ۰..۱

		$result = [
			'uses'             => $uses,
			'avg_quality'      => round( $avg_quality, 1 ),
			'growth_rate'      => round( $growth_rate, 3 ),
			'satisfaction'     => round( $satisfaction, 2 ),
			'rating_count'     => $rating_count,
			'enrichment_rate'  => round( $enrichment_rate, 3 ),
		];
		set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );
		return $result;
	}

	/** امتیازِ ترکیبیِ چندمحور (۰..۱۰۰) — کیفیت/اثرمحور، فروش فرعی، غنی‌سازیِ اختیاری */
	public static function composite_score( array $m ): float {
		$quality = min( 100, (float)$m['avg_quality'] );          // ۰..۱۰۰
		$impact  = min( 100, (float)$m['growth_rate'] * 100 );    // ۰..۱۰۰
		$satis   = $m['satisfaction'] > 0 ? ($m['satisfaction']/5*100) : 0; // ۰..۱۰۰
		$pop     = min( 100, (float)$m['uses'] * 4 );             // سیگنالِ فرعیِ محبوبیت
		$enrich  = min( 100, (float)($m['enrichment_rate'] ?? 0) * 100 ); // طرحِ‌درس/سرنخ/چالش/سؤال
		$score = 0.36*$quality + 0.27*$impact + 0.18*$satis + 0.09*$pop + 0.10*$enrich;
		return round( $score, 1 );
	}

	/** برچسبِ کیفیِ سنجه (برای نمایشِ تشویقی، نه نمره‌ی خشک) */
	public static function grade_badge( float $score ): string {
		if ( $score >= 80 ) return '🌟 درخشان';
		if ( $score >= 65 ) return '✨ باکیفیت';
		if ( $score >= 45 ) return '🌱 در حالِ رشد';
		if ( $score > 0 )   return '🌰 نوپا';
		return '— هنوز داده‌ای نیست';
	}

	/** ثبت/به‌روزرسانیِ بازخوردِ یک بهره‌مند */
	public static function add_rating( int $course_id, int $rater_id, string $role, int $stars, string $comment ): void {
		global $wpdb;
		$stars = max( 0, min( 5, $stars ) );
		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}stp_ratings WHERE course_id=%d AND rater_id=%d", $course_id, $rater_id ) );
		$data = [
			'course_id'=>$course_id, 'rater_id'=>$rater_id, 'rater_role'=>$role,
			'stars'=>$stars, 'comment'=>mb_substr($comment,0,500), 'created_at'=>current_time('mysql'),
		];
		if ( $existing ) $wpdb->update( $wpdb->prefix.'stp_ratings', $data, ['id'=>$existing] );
		else             $wpdb->insert( $wpdb->prefix.'stp_ratings', $data );
	}

	/** بازخوردهای یک دوره */
	public static function ratings( int $course_id, int $limit = 20 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT r.*, u.display_name FROM {$wpdb->prefix}stp_ratings r
			 LEFT JOIN {$wpdb->users} u ON u.ID=r.rater_id
			 WHERE r.course_id=%d AND (r.comment<>'' OR r.stars>0) ORDER BY r.id DESC LIMIT %d",
			$course_id, $limit ) ) ?: [];
	}

	/** آیا این کاربر از این دوره بهره برده و مجاز به بازخورد است؟ */
	public static function may_rate( int $course_id, int $user_id ): bool {
		global $wpdb; $p = $wpdb->prefix;
		// دانش‌آموزِ ثبت‌نام‌شده
		$enrolled = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_enrollments WHERE course_id=%d AND (student_id=%d OR coach_id=%d)", $course_id, $user_id, $user_id ) );
		if ( $enrolled ) return true;
		// والدِ یک دانش‌آموزِ ثبت‌نام‌شده
		$as_parent = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$p}stp_enrollments e
			 JOIN {$p}stp_relationships r ON r.student_id=e.student_id
			 WHERE e.course_id=%d AND r.parent_id=%d AND r.status='active'", $course_id, $user_id ) );
		return $as_parent > 0;
	}

	/** دوره‌های بازارچه (تأییدشده و فهرست‌شده) + سنجه‌ها */
	public static function marketplace( array $args = [] ): array {
		global $wpdb; $p = $wpdb->prefix;
		$age = $args['age'] ?? '';
		$where = "WHERE c.validation_status='approved' AND c.listed=1";
		$params = [];
		if ( $age ) { $where .= " AND c.age_group=%s"; $params[] = $age; }
		$sql = "SELECT c.*, u.display_name AS creator_name FROM {$p}stp_courses c
		        LEFT JOIN {$wpdb->users} u ON u.ID=c.created_by {$where} ORDER BY c.featured DESC, c.id DESC LIMIT 60";
		$rows = $params ? $wpdb->get_results( $wpdb->prepare($sql,$params) ) : $wpdb->get_results( $sql );
		$out = [];
		foreach ( (array)$rows as $c ) {
			$m = self::course_metrics( (int)$c->id );
			$c->metrics = $m;
			$c->score = self::composite_score( $m );
			$out[] = $c;
		}
		// اگر مرتب‌سازیِ کیفیت خواسته شد
		if ( ($args['sort'] ?? '') === 'quality' ) {
			usort( $out, fn($a,$b)=> $b->score <=> $a->score );
		}
		return $out;
	}

	/** آثارِ برتر: برجسته‌های دستیِ مدیر + برترهای خودکار بر اساسِ امتیاز */
	public static function top_works( int $limit = 6 ): array {
		$all = self::marketplace( ['sort'=>'quality'] );
		$featured = array_filter( $all, fn($c)=> (int)$c->featured === 1 );
		$auto = array_filter( $all, fn($c)=> (int)$c->featured !== 1 );
		$merged = array_merge( array_values($featured), array_values($auto) );
		return array_slice( $merged, 0, $limit );
	}

	/** رتبه‌بندیِ تولیدکنندگان — بر پایه‌ی همان اصلِ کیفیت/اثر (نه صرفِ فروش) */
	public static function producer_ranking(): array {
		global $wpdb;
		$creators = $wpdb->get_results(
			"SELECT DISTINCT c.created_by, u.display_name FROM {$wpdb->prefix}stp_courses c
			 JOIN {$wpdb->users} u ON u.ID=c.created_by
			 WHERE c.validation_status='approved' AND c.created_by>0"
		) ?: [];
		$rows = [];
		foreach ( $creators as $cr ) {
			$courses = self::marketplace_by_creator( (int)$cr->created_by );
			if ( ! $courses ) continue;
			$best = 0; $total_uses = 0;
			foreach ( $courses as $co ) { $best = max($best, $co->score); $total_uses += $co->metrics['uses']; }
			$rows[] = [
				'creator_id'  => (int)$cr->created_by,
				'name'        => $cr->display_name,
				'best_score'  => $best,
				'course_count'=> count($courses),
				'total_uses'  => $total_uses,
			];
		}
		usort( $rows, fn($a,$b)=> $b['best_score'] <=> $a['best_score'] );
		foreach ( $rows as $i => &$r ) $r['rank'] = $i+1;
		return $rows;
	}

	/** دوره‌های یک تولیدکننده‌ی مشخص با سنجه‌ها (کمکیِ producer_ranking) */
	private static function marketplace_by_creator( int $creator_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}stp_courses WHERE created_by=%d AND validation_status='approved'", $creator_id ) ) ?: [];
		$out = [];
		foreach ( $rows as $c ) {
			$m = self::course_metrics( (int)$c->id );
			$c->metrics = $m; $c->score = self::composite_score($m);
			$out[] = $c;
		}
		return $out;
	}
}
