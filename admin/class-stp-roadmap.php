<?php
/**
 * class-stp-roadmap.php — «درختِ نقشه‌ی راه» (Roadmap Tree)
 *
 * هر دوره = یک درخت. هر درس/مهارت = یک میوه. میوه‌ها بر اساس «رسیدگی»
 * (نمره/پیشرفتِ کسب‌شده) از کم‌رنگ تا پررنگِ رسیده تغییر رنگ می‌دهند.
 * هر نقش، درخت‌های مرتبط با خودش را به‌عنوان نقشه‌ی راه می‌بیند.
 *
 * @package ShajarehTayyebah
 * @since   2.2.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Roadmap {

	/* ── ظاهرِ میوه: رنگ فقط با نمره‌ی سه‌سطحیِ مربی تعیین می‌شود ──────
	   grade: -2 هنوز خریداری/بازنشده (خاکستری) · -1 خریده‌شده/در‌جریان (سبز) ·
	           55=متوسط(زرد) · 75=خوب(نارنجی) · 95=عالی(قرمز) */
	public static function fruit_style( float $grade ): array {
		if ( $grade <= -3 ) return ['fill'=>'#f6b93b','stroke'=>'#d99a12','op'=>0.95,'glow'=>false,'r'=>10, 'leaf'=>false]; // منتظر بازخورد مربی (کهربایی، متمایز از «در مسیر»)
		if ( $grade <= -2 ) return ['fill'=>'#d7e0d8','stroke'=>'#c2cdc4','op'=>0.45,'glow'=>false,'r'=>7,  'leaf'=>false]; // هنوز خریداری نشده
		if ( $grade < 0 )   return ['fill'=>'#66bb6a','stroke'=>'#43a047','op'=>0.85,'glow'=>false,'r'=>9,  'leaf'=>false]; // خریده‌شده/در‌جریان، هنوز نمره ندارد
		if ( $grade >= 90 ) return ['fill'=>'#c62828','stroke'=>'#d4a017','op'=>1.0, 'glow'=>true, 'r'=>13, 'leaf'=>true ]; // عالی → قرمز
		if ( $grade >= 65 ) return ['fill'=>'#e0552b','stroke'=>'#c1441f','op'=>0.95,'glow'=>false,'r'=>11, 'leaf'=>true ]; // خوب → نارنجی
		return                      ['fill'=>'#f2c811','stroke'=>'#c9a30e','op'=>0.9, 'glow'=>false,'r'=>10, 'leaf'=>false]; // متوسط → زرد
	}

	/** تبدیلِ نمره‌ی سه‌سطحیِ مربی به عددِ رنگ */
	public static function grade_to_num( $mentor_grade ): float {
		// 3.24: مقدار رنگ از پیکربندی (STP_Config) می‌آید؛ ناشناخته ⇒ -1 (در جریان)
		return class_exists( 'STP_Config' ) ? STP_Config::grade_fruit_value( $mentor_grade ) : -1.0;
	}

	/**
	 * رندر یک درخت SVG.
	 * @param array $fruits هر عضو: ['n'=>int,'label'=>string,'pct'=>0..100,'href'=>?string]
	 */
	public static function render_tree( string $title, array $fruits, string $subtitle = '', string $href = '' ): string {
		$W = 300; $H = 340;
		$cx = $W/2; $canopyCy = 130; $canopyR = 120;
		$n = max( 1, count( $fruits ) );

		// چیدمان میوه‌ها در تاج درخت با مارپیچِ زاویه‌ی طلایی (ارگانیک و پایدار)
		$ga = 2.399963; // زاویه طلایی
		$dots = '';
		foreach ( array_values($fruits) as $i => $f ) {
			$t = ($i + 0.5) / $n;
			$r = $canopyR * 0.82 * sqrt($t);
			$ang = $i * $ga;
			$x = round( $cx + $r * cos($ang), 1 );
			$y = round( $canopyCy + $r * sin($ang) * 0.78, 1 );
			$grade = isset($f['grade']) ? (float)$f['grade'] : ( isset($f['pct']) ? (float)$f['pct'] : -1 );
			$st = self::fruit_style($grade);
			$rad = $st['r'];
			$glow = $st['glow'] ? "filter:drop-shadow(0 0 5px rgba(212,160,23,.85));" : '';
			$num = esc_html( $f['n'] ?? ($i+1) );
			// 3.24: برچسب از mapper مرکزی؛ درسِ دارای completion هرگز «هنوز انجام نشده» نمی‌شود
			if ( ! empty($f['ui_state']) ) {
				$gtxt = STP_Progress_State::label( $f['ui_state'] ) . ( $f['ui_state'] === 'approved' && $grade >= 0 ? ' — کیفیت: '.round($grade).'٪' : '' );
			} else {
				$gtxt = $grade < 0 ? 'شروع نشده' : ('کیفیت: '.round($grade).'٪');
			}
			$lbl = esc_attr( ($f['label'] ?? '') . ' — ' . $gtxt );
			$tnum = $grade >= 55 ? '#fff' : '#5a6b5e';
			$ready = ! empty($f['ready']);

			// برگِ کوچک برای میوه‌های باکیفیت (حسِ سیبِ رسیده)
			$leaf = ! empty($st['leaf']) ? "<path d='M".($x+$rad*0.5)." ".($y-$rad)." q5 -6 11 -3 q-3 6 -11 3 Z' fill='#4caf50' opacity='0.9'/>" : '';
			// هاله‌ی «آماده‌به‌درس» — مستقل از رنگِ کیفیت
			$ring = $ready ? "<circle cx='{$x}' cy='{$y}' r='".($rad+4)."' fill='none' stroke='#2e7d32' stroke-width='2' opacity='0.9'><animate attributeName='r' values='".($rad+2).";".($rad+9).";".($rad+2)."' dur='1.6s' repeatCount='indefinite'/><animate attributeName='opacity' values='0.85;0;0.85' dur='1.6s' repeatCount='indefinite'/></circle>" : '';

			$inner = "<title>{$lbl}</title>{$ring}"
			       . "<circle cx='{$x}' cy='{$y}' r='{$rad}' fill='{$st['fill']}' stroke='{$st['stroke']}' stroke-width='1.5' opacity='{$st['op']}'/>"
			       . $leaf
			       . "<text x='{$x}' y='".($y+3.5)."' text-anchor='middle' font-size='9' font-family='Vazirmatn,sans-serif' fill='{$tnum}' opacity='".max(.5,$st['op'])."'>{$num}</text>";

			if ( ! empty($f['href']) ) {
				$lid = (int) ($f['lesson_id'] ?? 0);
				$dots .= "<a href='".esc_url($f['href'])."' data-stp-fruit='{$lid}' style='cursor:pointer;{$glow}'><g class='stp-fruit'>{$inner}</g></a>";
			} else {
				$dots .= "<g style='{$glow}'>{$inner}</g>";
			}
		}

		$tag_open  = $href ? "<a class='stp-tree-card' href='".esc_url($href)."'>" : "<div class='stp-tree-card'>";
		$tag_close = $href ? "</a>" : "</div>";

		$svg = "<svg viewBox='0 0 {$W} {$H}' xmlns='http://www.w3.org/2000/svg' class='stp-tree-svg'>"
		     . "<defs><radialGradient id='cg' cx='50%' cy='40%' r='60%'>"
		     . "<stop offset='0%' stop-color='#f1f8e9'/><stop offset='100%' stop-color='#e2efe4'/>"
		     . "</radialGradient><linearGradient id='tg' x1='0' y1='0' x2='0' y2='1'>"
		     . "<stop offset='0%' stop-color='#8d6e4f'/><stop offset='100%' stop-color='#5d4633'/></linearGradient></defs>"
		     // تاج
		     . "<ellipse cx='{$cx}' cy='{$canopyCy}' rx='".($canopyR+8)."' ry='".($canopyR-6)."' fill='url(#cg)'/>"
		     // تنه و شاخه‌ها
		     . "<path d='M".($cx-13)." {$H} C".($cx-10)." 250 ".($cx-8)." 210 {$cx} 175 C".($cx+8)." 210 ".($cx+10)." 250 ".($cx+13)." {$H} Z' fill='url(#tg)'/>"
		     . "<path d='M{$cx} 200 C".($cx-40)." 175 ".($cx-60)." 150 ".($cx-78)." 120' stroke='#6b5037' stroke-width='6' fill='none' stroke-linecap='round'/>"
		     . "<path d='M{$cx} 200 C".($cx+40)." 175 ".($cx+60)." 150 ".($cx+78)." 120' stroke='#6b5037' stroke-width='6' fill='none' stroke-linecap='round'/>"
		     . $dots
		     . "</svg>";

		$done = count( array_filter( $fruits, fn($f)=>( ($f['ui_state']??'')==='approved' || ($f['state']??'')==='graded' || ($f['pct']??-1) >= 100 ) ) );
		ob_start(); ?>
		<?php echo $tag_open; ?>
			<?php echo $svg; ?>
			<div class="stp-tree-meta">
				<h3><?php echo esc_html( $title ); ?></h3>
				<?php if ( $subtitle ): ?><p><?php echo esc_html( $subtitle ); ?></p><?php endif; ?>
				<div class="stp-tree-prog">
					<span><?php echo $done; ?> / <?php echo $n; ?> میوه رسیده</span>
					<div class="bar"><i style="width:<?php echo $n? round($done/$n*100) : 0; ?>%"></i></div>
				</div>
			</div>
		<?php echo $tag_close;
		return ob_get_clean();
	}

	/* ── محاسبه‌ی میوه‌های یک دوره (تجمیعی) برای مدیر/مربی ──────────
	 * pct هر درس = نسبتِ دانش‌آموزانِ «فعالِ همین دوره (و همین مربی)» که آن درس را approved دارند.
	 * 3.24: دو query ثابت (بدون N+1) و شمارش فقط روی enrollment فعال همان دوره/مربی.
	 */
	public static function course_fruits_aggregate( int $course_id, int $coach_id = 0 ): array {
		global $wpdb;
		$lessons = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, lesson_number, title FROM {$wpdb->prefix}stp_lessons
			 WHERE course_id = %d ORDER BY lesson_number ASC", $course_id
		) );

		$enr_sql = "SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE course_id = %d AND status='active'";
		$params  = [ $course_id ];
		if ( $coach_id ) { $enr_sql .= " AND coach_id = %d"; $params[] = $coach_id; }
		$enrolled = (int) $wpdb->get_var( $wpdb->prepare( $enr_sql, $params ) );

		$approved_by_lesson = [];
		if ( $enrolled > 0 ) {
			$args = [ $course_id ];
			$coach_sql = '';
			if ( $coach_id ) { $coach_sql = ' AND e.coach_id = %d'; $args[] = $coach_id; }
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT lp.lesson_id, COUNT(*) AS c
				 FROM {$wpdb->prefix}stp_lesson_progress lp
				 JOIN {$wpdb->prefix}stp_enrollments e ON e.id = lp.enrollment_id AND e.status = 'active'
				 WHERE e.course_id = %d{$coach_sql} AND " . STP_Progress_State::sql_in( STP_Progress_State::APPROVED, 'lp.status' ) . "
				 GROUP BY lp.lesson_id", ...$args ) ) ?: [];
			foreach ( $rows as $r ) $approved_by_lesson[ (int) $r->lesson_id ] = (int) $r->c;
		}

		$fruits = [];
		foreach ( $lessons as $L ) {
			$pct = $enrolled > 0 ? min( 100, round( ( $approved_by_lesson[ (int) $L->id ] ?? 0 ) / max( 1, $enrolled ) * 100 ) ) : 0;
			$fruits[] = [ 'n'=>$L->lesson_number, 'label'=>$L->title, 'pct'=>$pct ];
		}
		// اگر دوره هنوز درسی ندارد، ۲۱ میوه‌ی خالی نشان بده (افقِ پیش‌رو)
		if ( ! $fruits ) {
			for ( $i=1; $i<=21; $i++ ) $fruits[] = [ 'n'=>$i, 'label'=>'درس '.$i, 'pct'=>0 ];
		}
		return $fruits;
	}

	/* ── میوه‌های یک دوره برای یک دانش‌آموزِ مشخص (پیشرفت خودش) ─────
	 * 3.24: وضعیت فقط از STP_Progress_State (mapper مرکزی) مشتق می‌شود. «کلاس زمان‌بندی‌شده» دیگر
	 * جایگزین وضعیت progress نمی‌شود؛ صفتِ مستقل `session_status` است (none|scheduled|completed).
	 * تعداد query ثابت است (۲) و به تعداد درس وابسته نیست. */
	public static function course_fruits_for_student( int $course_id, int $student_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT l.id AS lesson_id, l.lesson_number, l.title, l.price,
			        lp.id AS progress_id, lp.status, lp.real_growth, lp.score, lp.mentor_grade, lp.session_id, lp.approved_at
			 FROM {$wpdb->prefix}stp_lessons l
			 LEFT JOIN {$wpdb->prefix}stp_lesson_progress lp
			   ON lp.lesson_id = l.id AND lp.student_id = %d
			 WHERE l.course_id = %d ORDER BY l.lesson_number ASC, lp.id ASC",
			$student_id, $course_id
		) );

		// اگر چند progress برای یک درس بود (چند enrollment)، بالاترین رتبهٔ وضعیت انتخاب می‌شود.
		$rank = [ 'not_started'=>1, 'in_progress'=>2, 'pending_review'=>3, 'approved'=>4, 'invalid'=>0 ];
		$by_lesson = []; $order = [];
		foreach ( (array) $rows as $r ) {
			$lid = (int) $r->lesson_id;
			if ( ! isset( $by_lesson[ $lid ] ) ) { $by_lesson[ $lid ] = $r; $order[] = $lid; continue; }
			$cur = STP_Progress_State::ui_state( $by_lesson[ $lid ]->progress_id ? $by_lesson[ $lid ] : null );
			$new = STP_Progress_State::ui_state( $r->progress_id ? $r : null );
			if ( ( $rank[ $new ] ?? 0 ) > ( $rank[ $cur ] ?? 0 ) ) $by_lesson[ $lid ] = $r;
		}

		// جلسات مجازیِ همین دانش‌آموز برای همهٔ درس‌های دوره — یک query
		$sessions = [];
		if ( $order ) {
			$ph = implode( ',', array_fill( 0, count( $order ), '%d' ) );
			$srows = $wpdb->get_results( $wpdb->prepare(
				"SELECT s.lesson_id, s.id, s.scheduled_at, s.status FROM {$wpdb->prefix}stp_sessions s
				 WHERE s.lesson_id IN ({$ph})
				   AND s.room_id IN ( SELECT room_id FROM {$wpdb->prefix}stp_room_members WHERE student_id = %d )
				 ORDER BY s.scheduled_at ASC", ...array_merge( $order, [ $student_id ] ) ) ) ?: [];
			foreach ( $srows as $sr ) {
				$lid = (int) $sr->lesson_id;
				$is_open = in_array( $sr->status, [ 'scheduled', 'live' ], true );
				if ( $is_open && ( ! isset( $sessions[ $lid ] ) || $sessions[ $lid ]['status'] !== 'scheduled' ) ) {
					$sessions[ $lid ] = [ 'status' => 'scheduled', 'time' => $sr->scheduled_at ];
				} elseif ( ! $is_open && ! isset( $sessions[ $lid ] ) ) {
					$sessions[ $lid ] = [ 'status' => 'completed', 'time' => $sr->scheduled_at ];
				}
			}
		}

		$fruits = [];
		$prev_done = true;      // درسِ اول، نوبتِ شروع است
		$next_marked = false;
		foreach ( $order as $lid ) {
			$r  = $by_lesson[ $lid ];
			$ui = STP_Progress_State::ui_state( $r->progress_id ? $r : null );

			// وضعیت ناوبری (تنها مشتق از ui_state + ترتیب)
			if ( $ui === 'approved' )            $state = 'graded';
			elseif ( $ui === 'pending_review' )  $state = 'pending_review';
			elseif ( $ui === 'in_progress' )     $state = 'available';
			elseif ( $prev_done && ! $next_marked && $ui !== 'invalid' ) $state = 'next';
			else                                  $state = 'locked';

			// رنگ: خاکستری=شروع‌نشده · سبز=در مسیر · کهربایی=منتظر بازخورد · زرد/نارنجی/قرمز=ارزیابی مربی
			if ( $ui === 'approved' ) {
				$grade = self::grade_to_num( $r->mentor_grade );
				if ( $grade < 0 ) $grade = 75;   // approvalِ بدون سطح (قدیمی) = قابل قبول
			} elseif ( $ui === 'pending_review' ) { $grade = -3; }
			elseif ( $ui === 'in_progress' )      { $grade = -1; }
			else                                  { $grade = -2; }

			$ready = in_array( $state, ['next','available'], true );
			if ( $state === 'next' ) $next_marked = true;

			$sess = $sessions[ (int) $r->lesson_id ] ?? [ 'status' => 'none', 'time' => null ];
			$fruits[] = [
				'n'              => $r->lesson_number,
				'label'          => $r->title,
				'grade'          => $grade,
				'lesson_id'      => (int) $r->lesson_id,
				'progress_id'    => (int) $r->progress_id,
				'price'          => (int) $r->price,
				'state'          => $state,
				'ui_state'       => $ui,
				'ready'          => $ready,
				'session_status' => $sess['status'],
				'session_time'   => $sess['status'] === 'scheduled' ? $sess['time'] : null,
			];
			$prev_done = ( $ui === 'approved' );
		}
		return $fruits;
	}
}
