<?php
/**
 * class-stp-seeder.php — بذرپاشِ دیتای نمونه (فاز F)
 *
 * یک سطحِ کاملِ نمونه می‌سازد: ۸ درختِ نام‌دار (یکی با درس‌های واقعی)،
 * کاربر/والد/مربیِ نمونه و روابطشان، تا کاربرِ تازه‌نصب کلِ چرخه را زنده ببیند.
 * بی‌خطر و تکرارپذیر (اگر قبلاً اجرا شده، دوباره نمی‌سازد).
 *
 * @package ShajarehTayyebah
 * @since   2.8.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Seeder {

	/** درس‌نامه‌ی تعاملیِ نمونه: از کاربر انتخاب و تأمل می‌گیرد و به سرور می‌فرستد */
	public static function demo_lesson_html( string $title ): string {
		$t = esc_html($title);
		return <<<HTML
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
:root{--g:#28a745;--gd:#1b7a33;--gold:#d4a017}
*{box-sizing:border-box}
body{font-family:Vazirmatn,Tahoma,sans-serif;margin:0;background:linear-gradient(160deg,#e8f5e9,#f1f8e9);color:#173a24;padding:14px;line-height:1.95}
.card{background:#fff;border-radius:18px;padding:20px;max-width:480px;margin:0 auto;box-shadow:0 6px 24px rgba(0,0,0,.09)}
h2{color:var(--gd);margin:0 0 6px;font-size:20px}
.tag{display:inline-block;background:#e8f5e9;color:var(--gd);border-radius:20px;padding:3px 12px;font-size:12px;margin-bottom:10px}
.scene{font-size:16px;margin:10px 0 14px}
.opt{display:block;width:100%;text-align:right;background:#f7fbf7;border:1.5px solid #cde5cf;border-radius:12px;padding:13px 14px;margin:9px 0;font-size:15px;cursor:pointer;transition:.15s}
.opt:hover{background:#e8f5e9;border-color:var(--g);transform:translateX(-2px)}
.opt.sel{background:#e8f5e9;border-color:var(--g)}
textarea{width:100%;border:1.5px solid #cde5cf;border-radius:12px;padding:12px;font-family:inherit;font-size:15px;resize:vertical}
.btn{background:var(--g);color:#fff;border:none;border-radius:12px;padding:13px 26px;font-size:16px;cursor:pointer;margin-top:12px;width:100%;font-weight:600}
.btn:disabled{opacity:.5}
.prog{height:7px;background:#e0efe2;border-radius:4px;margin-bottom:16px;overflow:hidden}
.prog>span{display:block;height:100%;background:linear-gradient(90deg,var(--g),var(--gold));width:0;transition:.4s}
.hidden{display:none}
.done{text-align:center}.done .em{font-size:60px}
.q{font-weight:600;color:var(--gd);margin:12px 0 6px}
.fb{background:#fff8e1;border-right:3px solid var(--gold);border-radius:8px;padding:9px 12px;margin:8px 0;font-size:13.5px}
</style></head><body>
<div class="card">
  <div class="prog"><span id="pbar"></span></div>
  <span class="tag">🌳 درس‌نامه‌ی تعاملی</span>
  <h2>$t</h2>

  <div id="s1">
    <p class="scene">🏫 زنگِ تفریح است. می‌بینی «علی» تنها گوشه‌ی حیاط نشسته و بقیه او را بازی نمی‌دهند. تو با دوستانت مشغولِ فوتبالی. چه می‌کنی؟</p>
    <button class="opt" data-empathy="90" data-altruism="80">می‌روم و علی را به بازی دعوت می‌کنم.</button>
    <button class="opt" data-empathy="55" data-altruism="40">به دوستانم می‌گویم شاید بهتر باشد علی هم بازی کند.</button>
    <button class="opt" data-empathy="25" data-altruism="15">به بازیِ خودم ادامه می‌دهم؛ به من ربطی ندارد.</button>
  </div>

  <div id="s2" class="hidden">
    <p class="scene">🍎 وقتِ ناهار است. علی می‌گوید غذایش را جا گذاشته و گرسنه است. تو دو ساندویچ داری. چه می‌کنی؟</p>
    <button class="opt" data-altruism="95" data-honesty="80">یکی از ساندویچ‌هایم را به او می‌دهم.</button>
    <button class="opt" data-altruism="55" data-honesty="60">می‌گویم کمی از مالِ من بخور.</button>
    <button class="opt" data-altruism="20" data-honesty="40">می‌گویم خودم گرسنه‌ام، ببخشید.</button>
  </div>

  <div id="s3" class="hidden">
    <p class="scene">🤝 معلم می‌پرسد چه کسی شیشه را شکسته. تو دیدی که دوستت اشتباهی شکست، ولی او ترسیده و ساکت است. چه می‌کنی؟</p>
    <button class="opt" data-honesty="90" data-courage="85">آرام به دوستم می‌گویم بهتر است خودش راستش را بگوید و کنارش می‌ایستم.</button>
    <button class="opt" data-honesty="60" data-courage="45">چیزی نمی‌گویم تا خودش تصمیم بگیرد.</button>
    <button class="opt" data-honesty="30" data-courage="20">وانمود می‌کنم چیزی ندیده‌ام.</button>
  </div>

  <div id="s4" class="hidden">
    <p class="q">✍️ چرا این کارها برایت درست بود؟ برای علی چه حسی داشتی؟</p>
    <textarea id="refl1" rows="3" placeholder="پاسخِ تو..."></textarea>
    <p class="q">🤔 اگر یک بارِ دیگر همین اتفاق بیفتد، چه‌کارِ بهتری می‌توانی بکنی؟</p>
    <textarea id="refl2" rows="2" placeholder="پاسخِ تو..."></textarea>
    <button class="btn" id="fin">پایانِ درس و ثبتِ نتیجه</button>
  </div>

  <div id="s5" class="hidden done">
    <div class="em">🍎</div>
    <h2>آفرین! درس تمام شد</h2>
    <p>نتیجه‌ات ثبت شد. مربی و والدت می‌توانند رشدِ تو را ببینند.</p>
    <div class="fb" id="sum"></div>
  </div>
</div>
<script>
	var cfg=null, S={empathy:0,altruism:0,honesty:0,courage:0}, started=Date.now(), D={}, step=0, total=3;
	window.addEventListener('message',function(e){
		if(!e || e.source !== window.parent || !e.data || e.data.type !== 'STP_CONFIG') return;
		var expected=window.location.origin;
		try{ if(document.referrer) expected=new URL(document.referrer).origin; }catch(_){ }
		if(e.origin !== (e.data.parentOrigin || expected) && e.origin !== window.location.origin && e.origin !== 'null') return;
		cfg=e.data;
	});
function bar(){document.getElementById('pbar').style.width=Math.round(step/ (total+1)*100)+'%';}
function wire(sel,next,key){
  document.querySelectorAll(sel+' .opt').forEach(function(b){
    b.addEventListener('click',function(){
      ['empathy','altruism','honesty','courage'].forEach(function(k){
        if(b.dataset[k]) S[k]=Math.max(S[k],+b.dataset[k]);
      });
      D[key]=b.textContent.trim();
      document.getElementById(sel.slice(1)).classList.add('hidden');
      document.getElementById(next).classList.remove('hidden');
      step++; bar();
    });
  });
}
wire('#s1','s2','scene1'); wire('#s2','s3','scene2'); wire('#s3','s4','scene3');
document.getElementById('fin').addEventListener('click',function(){
  var r1=document.getElementById('refl1').value||'', r2=document.getElementById('refl2').value||'';
  document.getElementById('s4').classList.add('hidden');
  document.getElementById('s5').classList.remove('hidden');
  step=total+1; bar();
  document.getElementById('sum').innerHTML='💗 همدلی: '+S.empathy+'٪ &nbsp; 🤲 ایثار: '+S.altruism+'٪ &nbsp; 🕊️ صداقت: '+S.honesty+'٪ &nbsp; 🦁 شجاعت: '+S.courage+'٪';
	  var sessionKey='demo-'+(cfg&&cfg.lessonId?cfg.lessonId:'lesson')+'-'+started;
	  var payload={
	    idempotency_key:sessionKey,
	    session:{skill_id:1,lesson_id:(cfg&&cfg.lessonId?Number(cfg.lessonId):0),idempotency_key:sessionKey,date:new Date().toISOString(),duration_sec:Math.round((Date.now()-started)/1000),completed:true},
    scores:{empathy:S.empathy,altruism:S.altruism,honesty:S.honesty,courage:S.courage},
    decisions:D,
    reflections:{final_reflection:r1,improve_reflection:r2},
    events:[]
  };
	  if(cfg&&cfg.url){
	    fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.nonce},body:JSON.stringify(payload)})
	      .then(function(r){if(!r.ok) throw new Error('HTTP '+r.status); return r.json();})
	      .then(function(){})
	      .catch(function(){document.getElementById('sum').innerHTML+=' <br><small style="color:#b71c1c">ثبت سروری ناموفق بود؛ لطفاً دوباره تلاش کنید.</small>';});
	  } else {
	    document.getElementById('sum').innerHTML+=' <br><small style="color:#b71c1c">اتصال ثبت نتیجه آماده نیست.</small>';
	  }
});
bar();
</script></body></html>
HTML;
	}

	const TREES = [
		['مهارت‌های خانوادگی و اجتماعی', 'fam'],
		['روابط اجتماعی',               'soc'],
		['خودشناسی قرآنی',              'self'],
		['مدیریت احساس و رفتار',        'emo'],
		['اخلاق فردی',                  'eth'],
		['ارتباط با قرآن',              'quran'],
		['حکمت',                        'wis'],
		['اثرگذاری و خدمت',             'serve'],
	];

	const LESSONS = [
		['قدرشناسی از والدین',     'awakening'],
		['دیدنِ زحمت‌های پنهان',   'awakening'],
		['زبانِ سپاس',             'recognition'],
		['کمکِ بی‌منت',            'practice'],
		['مهربانی در سختی',        'consolidation'],
	];

	/**
	 * نشانِ مالکیتِ seeder روی داده‌های نمونه (SEC-001).
	 *
	 * فقط کاربرانی که این متا را با مقدار {@see self::MARKER_VERSION} دارند
	 * «کاربرِ ساختِ seeder» شمرده می‌شوند؛ purge هیچ‌گاه به کاربر دیگری دست نمی‌زند.
	 */
	const OWNER_META    = 'stp_seed_owner';
	const MARKER_VERSION = '1';

	/** شناسه‌ی seed فعلی؛ برای اثبات این‌که رکورد در همین اجرا ساخته شده است. */
	const SEED_META     = 'stp_seed_run';

	public static function is_seeded(): bool {
		return (bool) get_option( 'stp_seeded' );
	}

	/** آیا این کاربر را seeder ساخته است؟ تنها ملاکِ مجاز برای حذف. */
	public static function is_seed_owned_user( int $user_id ): bool {
		if ( $user_id <= 0 ) return false;
		return (string) get_user_meta( $user_id, self::OWNER_META, true ) === self::MARKER_VERSION;
	}

	/** همهٔ loginهایی که seeder استفاده می‌کند. */
	public static function demo_logins(): array {
		$logins = [ 'stp_demo_student','stp_demo_parent','stp_demo_coach','stp_demo_creator','stp_demo_validator','stp_demo_rival_creator' ];
		for ( $i = 1; $i <= 11; $i++ ) $logins[] = 'stp_classmate' . $i;
		return $logins;
	}

	/**
	 * حساب‌های «نمونه‌ی قدیمی»: login نمونه دارند ولی نشان مالکیت ندارند.
	 *
	 * این‌ها پیش از اصلاح SEC-001 ساخته شده‌اند. purge عمداً آن‌ها را حذف
	 * نمی‌کند (چون مالکیتشان اثبات‌شده نیست) و ادمین باید یک بار seeder را
	 * دوباره اجرا کند تا نشان‌دار شوند.
	 *
	 * @return array فهرست [ 'login' => string, 'user_id' => int ].
	 */
	public static function unowned_demo_accounts(): array {
		$found = [];
		foreach ( self::demo_logins() as $login ) {
			$u = get_user_by( 'login', $login );
			if ( ! $u ) continue;
			if ( self::is_seed_owned_user( (int) $u->ID ) ) continue;
			$found[] = [ 'login' => $login, 'user_id' => (int) $u->ID ];
		}
		return $found;
	}

	/** آیا نصب، حساب نمونهٔ بدونِ نشان مالکیت دارد؟ (برای هشدار ادمین) */
	public static function needs_reseed_for_ownership(): bool {
		return ! empty( self::unowned_demo_accounts() );
	}

	/**
	 * ساختِ کاربرِ نمونه.
	 *
	 * قرارداد امنیتی (SEC-001): اگر حسابی با همین login از قبل وجود داشته باشد،
	 * **هرگز** تغییر نمی‌کند، نقش/رمز آن دست‌کاری نمی‌شود و به‌عنوان کاربرِ seed هم
	 * نشان‌دار نمی‌شود؛ چون مالکیتش اثبات‌شده نیست و purge نباید آن را حذف کند.
	 *
	 * @return int شناسه‌ی کاربرِ ساخته‌شده، یا 0 در صورت برخورد/خطا.
	 */
	private static function ensure_user( string $login, string $name, string $role, string $pass ): int {
		$existing = get_user_by( 'login', $login );
		if ( $existing ) {
			// برخورد هویت: حساب متعلق به کاربر واقعی است. دست نمی‌زنیم و نشان هم نمی‌زنیم.
			if ( ! self::is_seed_owned_user( (int) $existing->ID ) ) {
				self::log_collision( $login, (int) $existing->ID );
			}
			return 0;
		}
		$uid = wp_insert_user([
			'user_login'   => $login,
			'user_pass'    => $pass,
			'display_name' => $name,
			'role'         => $role,
		]);
		if ( is_wp_error( $uid ) || ! $uid ) return 0;

		// نشانِ مالکیت فقط روی کاربری که خودمان ساختیم.
		update_user_meta( (int) $uid, self::OWNER_META, self::MARKER_VERSION );
		update_user_meta( (int) $uid, self::SEED_META, self::current_seed_id() );
		return (int) $uid;
	}

	/** شناسهٔ یکتای این اجرای seed (برای ردیابی رکوردهای همان اجرا). */
	private static function current_seed_id(): string {
		$id = (string) get_option( 'stp_seed_run_id', '' );
		if ( '' === $id ) {
			$id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'stp', true );
			update_option( 'stp_seed_run_id', $id, false );
		}
		return $id;
	}

	/** ثبتِ برخوردِ هویت برای ممیزی؛ هیچ داده‌ای تغییر نمی‌کند. */
	private static function log_collision( string $login, int $user_id ): void {
		$log = (array) get_option( 'stp_seed_collisions', [] );
		$log[] = [ 'login' => $login, 'user_id' => $user_id, 'at' => current_time( 'mysql' ) ];
		update_option( 'stp_seed_collisions', array_slice( $log, -50 ), false );
	}

	public static function run(): array {
		if ( self::is_seeded() ) {
			return ['ok'=>false,'msg'=>'دیتای نمونه قبلاً ساخته شده است.'];
		}
		global $wpdb;
		$admin = get_current_user_id();
		$now   = current_time('mysql');
		$pass  = wp_generate_password( 10, false );
		$skill_id = class_exists('STP_Activator') ? STP_Activator::ensure_vertical_slice_skill() : 0;

		// ۱) کاربرانِ نمونه
		$student = self::ensure_user( 'stp_demo_student', 'دانش‌آموزِ نمونه', 'stp_student', $pass );
		$parent  = self::ensure_user( 'stp_demo_parent',  'والدِ نمونه',      'stp_parent',  $pass );
		$coach   = self::ensure_user( 'stp_demo_coach',   'مربیِ نمونه',      'stp_coach',   $pass );
		$creator = self::ensure_user( 'stp_demo_creator', 'تولیدکننده‌ی نمونه', 'stp_creator', $pass );
		$validator = self::ensure_user( 'stp_demo_validator', 'ناظرِ نمونه', 'stp_validator', $pass );
		if ( ! $student || ! $coach ) {
			/* برخوردِ هویت: حسابی با login نمونه از قبل وجود دارد و به کاربر واقعی
			 * تعلق دارد. seed را متوقف می‌کنیم تا هیچ داده‌ای به حساب واقعی نچسبد. */
			$collisions = (array) get_option( 'stp_seed_collisions', [] );
			$names = array_slice( array_column( $collisions, 'login' ), -5 );
			return [
				'ok'  => false,
				'msg' => 'seed متوقف شد: این login ها از قبل متعلق به کاربران واقعی‌اند و تغییر داده نشدند: '
					. implode( ', ', $names ) . '. لطفاً آن‌ها را تغییر نام دهید یا حذف کنید.',
			];
		}

		// ۲) رابطه‌ی والد ↔ فرزند
		if ( $parent ) {
			$wpdb->insert( $wpdb->prefix.'stp_relationships', [
				'parent_id'=>$parent, 'student_id'=>$student, 'status'=>'active', 'created_at'=>$now,
			] );
		}

		// ۳) ۸ درخت (دوره)
		$course_ids = [];
		foreach ( self::TREES as $i => $tree ) {
			list($title,$key) = $tree;
			$wpdb->insert( $wpdb->prefix.'stp_courses', [
				'title'             => $title,
				'slug'              => 'stp-demo-'.$key,
					'description'       => 'درختِ نمونه برای سطحِ ۱۰ تا ۱۲ سال.',
					'skill_id'          => ($i === 0 ? $skill_id : 0),
				'age_group'         => '10-12',
				'gender'            => 'unknown',
				'tree_style'        => 'classic',
				'total_lessons'     => ($i === 0 ? count(self::LESSONS) : 21),
				'pace_days'         => 1,
				'status'            => 'active',
				'validation_status' => 'approved',
				'created_by'        => ($i === 0 && $creator) ? $creator : $admin,
				'created_at'        => $now,
				'updated_at'        => $now,
			] );
			$course_ids[$i] = (int) $wpdb->insert_id;
		}
		// ثبتِ مالکیتِ دوره‌های ساخته‌شده، تا purge فقط همین‌ها را حذف کند.
		update_option( 'stp_seed_course_ids', array_values( array_filter( $course_ids ) ), false );

		// ۴) درس‌های واقعی برای درختِ اول
		$first = $course_ids[0];
		$lesson_ids = [];
		// قیمتِ نمونه: درسِ اول رایگان (وقفی)، بقیه قیمت‌دار — مثل مثالِ واقعی
		$prices = [ 0, 50, 50, 50, 70 ];
		foreach ( self::LESSONS as $n => $L ) {
			list($lt,$stage) = $L;
			$wpdb->insert( $wpdb->prefix.'stp_lessons', [
				'course_id'    => $first,
				'lesson_number'=> $n+1,
				'title'        => $lt,
				'stage'        => $stage,
				'price'        => $prices[$n] ?? 50,
				'content_html' => $n <= 4 ? self::demo_lesson_html($lt) : '',
				'dimensions'   => $n <= 4 ? wp_json_encode([
					'empathy'  => ['label'=>'همدلی','icon'=>'💗'],
					'altruism' => ['label'=>'ایثار','icon'=>'🤲'],
					'honesty'  => ['label'=>'صداقت','icon'=>'🕊️'],
					'courage'  => ['label'=>'شجاعت','icon'=>'🦁'],
				], JSON_UNESCAPED_UNICODE) : null,
				'unlock_after' => $n === 0 ? 0 : 1,
				'status'       => 'active',
				'created_at'   => $now,
				] );
				$lesson_ids[] = (int) $wpdb->insert_id;
				if ( $n <= 4 && ! empty( $lesson_ids[ $n ] ) && class_exists( 'STP_Content_Revisions' ) ) {
					STP_Content_Revisions::create_revision( (int) $lesson_ids[ $n ], [], 'approved' );
				}
			}

		// ۵) ثبت‌نامِ دانش‌آموز در ۳ درختِ اول، با مربیِ نمونه
		$enroll_first = 0;
		foreach ( [0,1,2] as $ci ) {
			if ( empty($course_ids[$ci]) ) continue;
			$wpdb->insert( $wpdb->prefix.'stp_enrollments', [
				'student_id'=>$student, 'course_id'=>$course_ids[$ci], 'coach_id'=>$coach,
				'enrolled_at'=>$now, 'status'=>'active',
			] );
			if ( $ci === 0 ) $enroll_first = (int) $wpdb->insert_id;
		}

		// ۶) پنج درسِ اولِ درختِ اول را در پنج «حالتِ چرخه‌ی زندگی» می‌گذاریم تا هر پنج حالت قابلِ‌تست باشد:
		// درسِ ۱=۰(نخریده) · ۲=۱(خریده/بازی‌نشده) · ۳=۲(بازی‌شده،منتظرِمربی) · ۴=۳(کلاس زمان‌بندی‌شده) · ۵=۴(نمره‌دارشده)
		$L = array_slice( $lesson_ids, 0, 5 );
		$first_lesson = $L[0] ?? 0;

		// حالتِ ۰ (درسِ ۱): عمداً دست‌نخورده می‌ماند (نه ردیفی در lesson_progress) تا در فروشگاه بماند.

		// حالتِ ۱ (درسِ ۲): خریده/بازشده، هنوز بازی نشده
		if ( ! empty($L[1]) ) {
			$wpdb->insert( $wpdb->prefix.'stp_lesson_progress', [
				'student_id'=>$student, 'lesson_id'=>$L[1], 'enrollment_id'=>$enroll_first,
				'status'=>'unlocked', 'unlocked_at'=>$now,
			] );
		}

		// حالتِ ۲ (درسِ ۳): بازی تمام شده، نتیجه ثبت شده، هنوز مربی ندیده/کلاسی نیست
		if ( ! empty($L[2]) ) {
			$wpdb->insert( $wpdb->prefix.'stp_lesson_progress', [
				'student_id'=>$student, 'lesson_id'=>$L[2], 'enrollment_id'=>$enroll_first,
				'status'=>'submitted', 'unlocked_at'=>$now, 'submitted_at'=>$now, 'score'=>78,
			] );
			$wpdb->insert( $wpdb->prefix.'stp_play_sessions', [
				'student_id'=>$student, 'skill_id'=>1, 'lesson_id'=>$L[2], 'enrollment_id'=>$enroll_first,
				'duration_sec'=>190, 'completed'=>1,
				'scores'=>wp_json_encode(['empathy'=>78,'altruism'=>70,'honesty'=>75,'courage'=>65], JSON_UNESCAPED_UNICODE),
				'decisions'=>wp_json_encode(['scene1'=>'کمک کردم','scene2'=>'راستش را گفتم'], JSON_UNESCAPED_UNICODE),
				'events'=>wp_json_encode([], JSON_UNESCAPED_UNICODE), 'created_at'=>$now,
			] );
			$wpdb->insert( $wpdb->prefix.'stp_reflections', [
				'clue_id'=>0, 'lesson_id'=>$L[2], 'student_id'=>$student,
				'response'=>'یاد گرفتم که راستگویی حتی وقتی سخت است، آدم را سبک می‌کند.',
				'media_type'=>'text', 'created_at'=>$now,
			] );
		}

		// حالتِ ۳ (درسِ ۴): بازی تمام شده + کلاسِ مجازی زمان‌بندی شده، هنوز نمره ندارد
		$room_id = 0;
		if ( class_exists('STP_Room_DB') ) {
			$room = STP_Room_DB::create_room([
				'course_id'=>$first, 'coach_id'=>$coach,
				'name'=>'کلاسِ نمونه', 'age_group'=>'10-12', 'gender'=>'mixed',
			]);
			$room_id = is_wp_error($room) ? 0 : (int)$room;
			if ( $room_id ) STP_Room_DB::add_member( $room_id, $student );

			// ۱۱ هم‌کلاسیِ نمونه (جمعاً ۱۲ نفر) با امتیازهای متفاوت — برای تستِ واقعیِ رتبه‌بندی
			if ( $room_id ) {
				$classmate_names = ['علی رضایی','محمد کریمی','حسین احمدی','امیر موسوی','رضا صادقی',
					'مهدی نوری','یاسین جعفری','امین قاسمی','آرش حیدری','سینا رحیمی','بهنام یوسفی'];
				$grades_pool = ['excellent','excellent','good','good','good','medium','medium','excellent','good','medium','good'];
				foreach ( $classmate_names as $ci => $cname ) {
					$cuid = self::ensure_user( 'stp_classmate'.($ci+1), $cname, 'stp_student', wp_generate_password(14) );
					if ( ! $cuid ) continue;
					STP_Room_DB::add_member( $room_id, $cuid );
					$wpdb->insert( $wpdb->prefix.'stp_enrollments', [
						'student_id'=>$cuid, 'course_id'=>$first, 'coach_id'=>$coach,
						'enrolled_at'=>$now, 'status'=>'active',
					] );
					// امتیازِ متفاوت: هرکس روی ۱ تا ۳ درسِ اول نمره می‌گیرد (تنوعِ رتبه)
					$n_lessons = 1 + ($ci % 3);
					for ( $li = 0; $li < $n_lessons && $li < count($L); $li++ ) {
						$wpdb->insert( $wpdb->prefix.'stp_lesson_progress', [
							'student_id'=>$cuid, 'lesson_id'=>$L[$li], 'enrollment_id'=>0,
							'status'=>'approved', 'real_growth'=>1,
							'mentor_grade'=>$grades_pool[$ci] ?? 'good', 'approved_at'=>$now, 'unlocked_at'=>$now,
						] );
					}
				}
			}
		}
		if ( ! empty($L[3]) ) {
			$wpdb->insert( $wpdb->prefix.'stp_lesson_progress', [
				'student_id'=>$student, 'lesson_id'=>$L[3], 'enrollment_id'=>$enroll_first,
				'status'=>'submitted', 'unlocked_at'=>$now, 'submitted_at'=>$now, 'score'=>81,
			] );
			$wpdb->insert( $wpdb->prefix.'stp_play_sessions', [
				'student_id'=>$student, 'skill_id'=>1, 'lesson_id'=>$L[3], 'enrollment_id'=>$enroll_first,
				'duration_sec'=>205, 'completed'=>1,
				'scores'=>wp_json_encode(['empathy'=>85,'altruism'=>80,'honesty'=>78,'courage'=>82], JSON_UNESCAPED_UNICODE),
				'decisions'=>wp_json_encode(['scene1'=>'صبر کردم و گوش دادم'], JSON_UNESCAPED_UNICODE),
				'events'=>wp_json_encode([], JSON_UNESCAPED_UNICODE), 'created_at'=>$now,
			] );
			if ( $room_id ) {
				STP_Room_DB::create_session([
					'room_id'=>$room_id, 'course_id'=>$first, 'lesson_id'=>$L[3], 'coach_id'=>$coach,
					'title'=>'جلسه‌ی گفت‌وگو دربارهٔ صبر',
					'scheduled_at'=>date('Y-m-d H:i:s', current_time('timestamp') + 3600),
				]);
			}
		}

		// حالتِ ۴ (درسِ ۵): کلاس برگزار شده و مربی نمره داده (رنگِ کامل + کارنامه + لینکِ درسِ بعدی)
		if ( ! empty($L[4]) ) {
			$wpdb->insert( $wpdb->prefix.'stp_lesson_progress', [
				'student_id'=>$student, 'lesson_id'=>$L[4], 'enrollment_id'=>$enroll_first,
				'status'=>'approved', 'unlocked_at'=>$now, 'submitted_at'=>$now, 'approved_at'=>$now,
				'score'=>90, 'real_growth'=>1, 'mentor_grade'=>'excellent',
			] );
			$wpdb->insert( $wpdb->prefix.'stp_play_sessions', [
				'student_id'=>$student, 'skill_id'=>1, 'lesson_id'=>$L[4], 'enrollment_id'=>$enroll_first,
				'duration_sec'=>214, 'completed'=>1,
				'scores'=>wp_json_encode(['empathy'=>90,'altruism'=>95,'honesty'=>80,'courage'=>85], JSON_UNESCAPED_UNICODE),
				'decisions'=>wp_json_encode([
					'scene1'=>'می‌روم و علی را به بازی دعوت می‌کنم.',
					'scene2'=>'یکی از ساندویچ‌هایم را به او می‌دهم.',
					'scene3'=>'آرام به دوستم می‌گویم بهتر است خودش راستش را بگوید و کنارش می‌ایستم.',
				], JSON_UNESCAPED_UNICODE),
				'events'=>wp_json_encode([], JSON_UNESCAPED_UNICODE), 'created_at'=>$now,
			] );
			$wpdb->insert( $wpdb->prefix.'stp_reflections', [
				'clue_id'=>0, 'lesson_id'=>$L[4], 'student_id'=>$student,
				'response'=>'چون علی هم مثلِ من دوست دارد بازی کند و تنها ماندن حسِ بدی دارد. خواستم خوشحال شود.',
				'media_type'=>'text', 'created_at'=>$now,
			] );
			$wpdb->insert( $wpdb->prefix.'stp_reflections', [
				'clue_id'=>0, 'lesson_id'=>$L[4], 'student_id'=>$student,
				'response'=>'دفعه‌ی بعد از همان اول او را صدا می‌زنم تا اصلاً تنها نماند.',
				'media_type'=>'text', 'created_at'=>$now,
			] );
			if ( class_exists('STP_Reflection_DB') ) {
				STP_Reflection_DB::ensure_dimensions(['empathy','altruism','honesty','courage']);
				STP_Reflection_DB::log_event( $student, [
					'event_type'=>'real_growth_confirmed', 'course_id'=>$first, 'lesson_id'=>$L[4], 'score'=>5,
				] );
			}
		}

		// ۶.۲) والد یک مشاهده‌ی رشد ثبت کرده (تا در پنلِ مربی دیده شود)
		if ( $first_lesson && class_exists('STP_Reflection_DB') ) {
			STP_Reflection_DB::log_event( $student, [
				'event_type'=>'parent_growth_observed', 'course_id'=>$first, 'lesson_id'=>$L[4] ?: $first_lesson,
				'event_data'=>wp_json_encode(['note'=>'دیروز بدونِ اینکه بگویم، به برادر کوچکش در تکالیف کمک کرد.'], JSON_UNESCAPED_UNICODE),
			] );
		}

		// ۶.۵) چالشِ خلاقانه + یک ارسالِ در‌انتظار (برای تستِ بازبینیِ مربی)
		if ( $first_lesson ) {
			$wpdb->insert( $wpdb->prefix.'stp_challenges', [
				'lesson_id'=>$first_lesson, 'title'=>'یک کارِ مهربانانه در دنیای واقعی',
				'description'=>'این هفته یک کارِ مهربانانه برای کسی انجام بده و روایتش را بنویس.',
				'challenge_type'=>'real_action', 'real_world'=>1, 'is_active'=>1,
				'created_by'=>$coach, 'created_at'=>$now,
			] );
			$challenge_id = (int) $wpdb->insert_id;
			if ( $challenge_id ) {
				$wpdb->insert( $wpdb->prefix.'stp_challenge_submissions', [
					'challenge_id'=>$challenge_id, 'lesson_id'=>$first_lesson, 'student_id'=>$student,
					'content_text'=>'به همسایه‌مان که پایش شکسته بود کمک کردم خریدهایش را ببرد بالا.',
					'status'=>'pending', 'created_at'=>$now,
				] );
			}
		}

		// ۶.۶) یک جلسه‌ی «برگزارشده» با ضبط (برای تستِ تاریخچه‌ی مربی)
		if ( $room_id && ! empty($L[2]) ) {
			STP_Room_DB::create_session([
				'room_id'=>$room_id, 'course_id'=>$first, 'lesson_id'=>$L[2], 'coach_id'=>$coach,
				'title'=>'جلسه‌ی گفت‌وگو دربارهٔ صداقت (برگزارشده)',
				'scheduled_at'=>date('Y-m-d H:i:s', current_time('timestamp') - 86400),
			]);
			$ended_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}stp_sessions" );
			if ( $ended_id ) {
				$wpdb->update( $wpdb->prefix.'stp_sessions',
					[ 'status'=>'ended', 'ended_at'=>$now, 'recording_url'=>'https://example.com/demo-recording.mp4' ],
					[ 'id'=>$ended_id ] );
				$wpdb->insert( $wpdb->prefix.'stp_attendance', [
					'session_id'=>$ended_id, 'student_id'=>$student, 'joined_at'=>$now, 'status'=>'present',
				] );
			}
		}

		// ۶.۴) بازارچه: چند بازخورد + یک اثرِ برجسته (تا بازارچه واقعی دیده شود)
		$wpdb->update( $wpdb->prefix.'stp_courses', ['featured'=>1,'listed'=>1], ['id'=>$first] );
		$now2 = current_time('mysql');
		$wpdb->insert( $wpdb->prefix.'stp_ratings', [
			'course_id'=>$first, 'rater_id'=>$student, 'rater_role'=>'student', 'stars'=>5,
			'comment'=>'خیلی دوستش داشتم! داستانِ علی واقعی بود و یاد گرفتم چطور مهربان باشم.', 'created_at'=>$now2,
		] );
		$wpdb->insert( $wpdb->prefix.'stp_ratings', [
			'course_id'=>$first, 'rater_id'=>$parent, 'rater_role'=>'parent', 'stars'=>5,
			'comment'=>'تغییرِ رفتارِ فرزندم را در خانه دیدم. سپاسگزارم.', 'created_at'=>$now2,
		] );
		$wpdb->insert( $wpdb->prefix.'stp_ratings', [
			'course_id'=>$first, 'rater_id'=>$coach, 'rater_role'=>'coach', 'stars'=>4,
			'comment'=>'محتوای خوبی است؛ اگر چالشِ دنیای واقعی بیشتری داشته باشد عالی می‌شود.', 'created_at'=>$now2,
		] );

		// یک تولیدکننده‌ی رقیب + دوره‌ی دوم (برای تابلوی رتبه‌بندیِ واقعیِ تولیدکنندگان)
		if ( ! empty($course_ids[1]) ) {
			$rival = self::ensure_user( 'stp_demo_rival_creator', 'تولیدکننده‌ی دیگر', 'stp_creator', wp_generate_password(14) );
			if ( $rival ) {
				$wpdb->update( $wpdb->prefix.'stp_courses', ['created_by'=>$rival,'featured'=>0], ['id'=>$course_ids[1]] );
				$wpdb->insert( $wpdb->prefix.'stp_ratings', [
					'course_id'=>$course_ids[1], 'rater_id'=>$student, 'rater_role'=>'student', 'stars'=>4,
					'comment'=>'خوب بود.', 'created_at'=>$now2,
				] );
			}
		}

		// ۷) کمی اعتبارِ نمونه برای دانش‌آموز و مربی
		if ( class_exists('STP_Economy') ) {
			STP_Economy::add( $student, 300, 'earn', 0, 'اعتبارِ خوشامدِ نمونه' );
			STP_Economy::add( $coach,   120, 'earn', 0, 'سهمِ نمونه‌ی مربی' );
		}

            /* این حساب‌ها صراحتاً برای staging و تست مدیر افزونه‌اند؛ رمز مشترک آن‌ها
             * در option خصوصی نگه داشته می‌شود تا مدیر بتواند در Wizard همیشه آن را ببیند. */
            update_option( 'stp_demo_pass', $pass, false );
            update_option( 'stp_seeded', 1 );
            /* برای سازگاری با handler فعلی، رمز را به caller برمی‌گردانیم؛ منبع پایدار
             * نمایش Wizard همان option محدود به مدیر افزونه است. */
            return ['ok'=>true,'msg'=>'دیتای نمونه با موفقیت ساخته شد.','demo_password'=>$pass];
	}

	/**
	 * حذفِ دیتای نمونه (پاک‌سازی پیش از تولید).
	 *
	 * قرارداد امنیتی (SEC-001): فقط رکوردهایی حذف می‌شوند که marker مالکیتِ seeder
	 * را دارند. هیچ کاربری صرفاً به‌دلیل «نامِ login مشابه» حذف نمی‌شود.
	 */
	public static function purge(): void {
		global $wpdb;
		$demo_logins = self::demo_logins();

		$demo_ids = [];
		foreach ( $demo_logins as $login ) {
			$u = get_user_by('login',$login);
			if ( ! $u ) continue;
			// تنها کاربری که خودِ seeder ساخته، قابلِ حذف است.
			if ( ! self::is_seed_owned_user( (int) $u->ID ) ) {
				self::log_collision( $login, (int) $u->ID );
				continue;
			}
			$demo_ids[] = (int)$u->ID;
			delete_user_meta( $u->ID, 'stp_notifications' );
			delete_user_meta( $u->ID, 'stp_phone' );
		}
		// پاک‌سازیِ دادهٔ وابسته‌ی کاربرانِ نمونه (فقط همان شناسه‌های مالکیت‌دار)
		foreach ( $demo_ids as $uid ) {
			$wpdb->delete( $wpdb->prefix.'stp_lesson_progress', ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_play_sessions',   ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_reflections',     ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_credit_ledger',   ['user_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_enrollments',     ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_relationships',   ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_report_events',   ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_room_members',    ['student_id'=>$uid] );
			$wpdb->delete( $wpdb->prefix.'stp_ratings',         ['rater_id'=>$uid] );
		}
		/* دوره‌ها/درس‌ها/اتاق‌ها/جلساتِ نمونه — فقط دوره‌هایی که خودِ seeder ساخته
		 * و شناسه‌شان در فهرست مالکیت ثبت شده است.
		 *
		 * هیچ fallback مبتنی بر slug وجود ندارد: حذف بر اساس نام/پیشوند، همان
		 * آسیبِ SEC-001 را به دوره‌ها منتقل می‌کند (یک دورهٔ واقعی با slug
		 * `stp-demo-*` نابود می‌شد). اگر فهرست مالکیت خالی باشد، هیچ دوره‌ای حذف
		 * نمی‌شود و ادمین باید یک بار seeder را دوباره اجرا کند. */
		$owned = array_map( 'intval', (array) get_option( 'stp_seed_course_ids', [] ) );
		$ids   = array_values( array_filter( $owned, static function ( $cid ) use ( $wpdb ) {
			return (bool) $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}stp_courses WHERE id=%d", $cid
			) );
		} ) );
		foreach ( $ids as $cid ) {
			$rooms = $wpdb->get_col( $wpdb->prepare("SELECT id FROM {$wpdb->prefix}stp_rooms WHERE course_id=%d",$cid) );
			foreach ( $rooms as $rid ) {
				$wpdb->delete( $wpdb->prefix.'stp_sessions', ['room_id'=>$rid] );
			}
			$wpdb->delete( $wpdb->prefix.'stp_rooms',       ['course_id'=>$cid] );
			$wpdb->delete( $wpdb->prefix.'stp_lessons',     ['course_id'=>$cid] );
			$wpdb->delete( $wpdb->prefix.'stp_enrollments', ['course_id'=>$cid] );
			$wpdb->delete( $wpdb->prefix.'stp_courses',     ['id'=>$cid] );
		}
		foreach ( $demo_ids as $uid ) {
			require_once ABSPATH.'wp-admin/includes/user.php';
			wp_delete_user($uid);
		}
		delete_option( 'stp_seeded' );
		delete_option( 'stp_demo_pass' );
		delete_option( 'stp_seed_run_id' );
		delete_option( 'stp_seed_course_ids' );
	}
}
