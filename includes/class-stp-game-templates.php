<?php
defined( 'ABSPATH' ) || exit;

/**
 * قالب‌های آمادهٔ داستان شاخه‌ای — schema 1.2 (مسیر C).
 *
 * منبع واحد قالب‌ها. هر قالب یک «بستهٔ کامل و معتبر 1.2» است، نه فهرست فیلد
 * و نه اسکلت خالی. تولیدکننده هرگز JSON نمی‌بیند: ویرایشگر گراف این بسته را
 * به‌عنوان نقطهٔ شروع بارگذاری می‌کند و مربی فقط متن را ویرایش می‌کند.
 *
 * ── قید طراحی (تصمیم مالک، این نشست) ────────────────────────────────────
 * قالب‌ها عمداً «بدون router» و «بدون variables» هستند.
 * دلیل: در نسخهٔ فعلی ویرایشگر گراف، شرط‌های router و تعریف متغیرها فقط با
 * textarea خام JSON ویرایش می‌شوند (شکاف #۶). با نبودِ router/variables آن
 * شکاف در مسیر قالب «اصلاً دیده نمی‌شود».
 *
 * ⚠️ این «دور زدن» است، نه «حل کردن». شکاف #۶ همچنان باز است.
 * نخستین کسی که examples/branching-narrative-1.2.json را قالب کند، بلافاصله
 * شکاف #۶ را می‌بیند — آن فایل یک گره router و یک متغیر enum دارد.
 *
 * قالب‌ها timer_sec و default_choice_id هم ندارند تا ویرایشگر گراف و اعتبارسنج
 * در ساده‌ترین مسیر خود بمانند؛ هر دو فیلد در schema اختیاری‌اند.
 *
 * ── آیه ────────────────────────────────────────────────────────────────
 * همهٔ قالب‌ها placeholder محترمانه دارند و review_status آن‌ها
 * human_review_required است (تصمیم ۱ نشست پیش: quran_anchor اجباری می‌ماند).
 * هیچ قالب متنی از قرآن یا ترجمهٔ آن را جعل نمی‌کند؛ تکمیل با مالک و ناظر قرآنی.
 */
final class STP_Game_Templates {

	/** شناسهٔ قالب پیش‌فرض (نقطهٔ شروع ویرایشگر گراف). */
	public const DEFAULT_KEY = 'friend_choice';

	/** قالب اثبات‌مفهوم — متن و آیه‌اش در بازبینی کامل مالک است. */
	public const STATUS_POC = 'poc';

	/** قالب پیش‌نویس — فقط عنوان و ساختار تأیید شده؛ متن و آیه بازبینی نشده. */
	public const STATUS_DRAFT = 'draft';

	/** برچسب فارسی وضعیت، برای نمایش در رابط مربی. */
	public const STATUS_LABELS = [
		self::STATUS_POC   => '✅ اثبات‌مفهوم — آمادهٔ بازبینی مالک',
		self::STATUS_DRAFT => '⚠️ پیش‌نویس — متن و آیه بازبینی نشده',
	];

	/** بازهٔ سنی مجاز — هم‌خوان با بستهٔ 1.2 و STP_Age_Templates. */
	private const AGE_GROUPS = [ '7-9', '10-12', '13-15', '16-18' ];

	/**
	 * فهرست شناسه‌های قالب، به ترتیب نمایش.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array_keys( self::catalog() );
	}

	/**
	 * همهٔ قالب‌ها با فرادادهٔ نمایشی (فارسی، برای رابط مربی).
	 *
	 * خروجی برای مصرف در رابط است؛ «بستهٔ» خام را با package() بگیرید.
	 *
	 * @return array<string,array{key:string,title_fa:string,summary_fa:string,age_group:string,icon:string,steps_fa:string,status:string,status_label_fa:string,package:array}>
	 */
	public static function all(): array {
		$out = [];
		foreach ( self::catalog() as $key => $template ) {
			$status = $template['status'] ?? self::STATUS_DRAFT;
			$out[ $key ] = [
				'key'             => $key,
				'title_fa'        => $template['title_fa'],
				'summary_fa'      => $template['summary_fa'],
				'age_group'       => $template['age_group'],
				'icon'            => $template['icon'],
				'steps_fa'        => $template['steps_fa'],
				'status'          => $status,
				'status_label_fa' => self::STATUS_LABELS[ $status ] ?? self::STATUS_LABELS[ self::STATUS_DRAFT ],
				'package'         => $template['package'],
			];
		}
		return $out;
	}

	/**
	 * فرادادهٔ نمایشی یک قالب، بدون بستهٔ کامل.
	 *
	 * @return array{key:string,title_fa:string,summary_fa:string,age_group:string,icon:string,steps_fa:string,status:string,status_label_fa:string}|null
	 */
	public static function get_meta( string $key ): ?array {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) return null;
		unset( $all[ $key ]['package'] );
		return $all[ $key ];
	}

	/**
	 * بستهٔ کامل یک قالب، آمادهٔ بارگذاری در ویرایشگر گراف.
	 *
	 * هر قالب در «هرساخت» دوباره ساخته می‌شود تا مصرف‌کننده نتواند با تغییر
	 * خروجی، منبع واحد را آلوده کند (قالب‌ها بدون حالت‌اند).
	 *
	 * @return array|null بستهٔ 1.2، یا null اگر کلید ناشناخته باشد.
	 */
	public static function package( string $key ): ?array {
		$catalog = self::catalog();
		if ( ! isset( $catalog[ $key ] ) ) return null;
		return self::normalize_package( $catalog[ $key ]['package'] );
	}

	/**
	 * بستهٔ قالب پیش‌فرض — جانشین امن برای زمانی که کلید نامعتبر است.
	 *
	 * @return array
	 */
	public static function default_package(): array {
		$package = self::package( self::DEFAULT_KEY );
		return is_array( $package ) ? $package : self::normalize_package( self::catalog()[ self::DEFAULT_KEY ]['package'] );
	}

	/**
	 * کلید قالب پیش‌فرض برای یک بازهٔ سنی.
	 *
	 * @return string
	 */
	public static function default_choice_key( string $age_group ): string {
		$match = null;
		foreach ( self::catalog() as $key => $template ) {
			if ( $template['age_group'] !== $age_group ) continue;
			if ( $key === self::DEFAULT_KEY ) return $key;
			if ( $match === null ) $match = $key;
		}
		return $match ?? self::DEFAULT_KEY;
	}

	/**
	 * بستهٔ همهٔ قالب‌ها به‌صورت نقشهٔ key => package.
	 * برای تزریق در صفحه به‌شکل window.STP_BRANCHING_TEMPLATES.
	 *
	 * @return array<string,array>
	 */
	public static function packages(): array {
		$out = [];
		foreach ( self::keys() as $key ) {
			$package = self::package( $key );
			if ( is_array( $package ) ) $out[ $key ] = $package;
		}
		return $out;
	}

	/**
	 * فرادادهٔ قالب‌ها بدون بسته — سبک، برای فهرست کشویی رابط.
	 *
	 * @return array<string,array>
	 */
	public static function catalog_meta(): array {
		$out = [];
		foreach ( self::keys() as $key ) {
			$meta = self::get_meta( $key );
			if ( is_array( $meta ) ) $out[ $key ] = $meta;
		}
		return $out;
	}

	// ─────────────────────────────────────────────────────────────────────
	// درونی
	// ─────────────────────────────────────────────────────────────────────

	/**
	 * ساخت تازهٔ بستهٔ یک قالب (بدون حالت مشترک).
	 *
	 * @return array
	 */
	private static function normalize_package( array $package ): array {
		$package['review_status'] = 'human_review_required';
		if ( ! isset( $package['quran_anchor'] ) || ! is_array( $package['quran_anchor'] ) ) {
			$package['quran_anchor'] = self::anchor_placeholder( '' );
		}
		$package['quran_anchor']['review_status'] = 'human_review_required';
		if ( ! isset( $package['flow']['variables'] ) || ! is_array( $package['flow']['variables'] ) ) {
			$package['flow']['variables'] = [];
		}
		if ( ! isset( $package['flow']['layout'] ) || ! is_array( $package['flow']['layout'] ) ) {
			$package['flow']['layout'] = [ 'positions' => [] ];
		}
		return $package;
	}

	/**
	 * placeholder محترمانهٔ آیه.
	 *
	 * ⚠️ هیچ متن قرآنی یا ترجمه‌ای اینجا ساخته نمی‌شود. همهٔ فیلدها صریحاً
	 * «تکمیل‌نشده» هستند تا اعتبارسنج (که متن خالی را رد می‌کند) بگذرد و
	 * ناظر قرآنی آن‌ها را پر کند.
	 *
	 * @return array{arabic:string,translation_fa:string,reference:string,connection_fa:string,review_status:string}
	 */
	private static function anchor_placeholder( string $connection_fa ): array {
		return [
			'arabic'         => '[متن عربی آیه پس از بررسی منبع معتبر درج شود]',
			'translation_fa' => '[ترجمهٔ معتبر فارسی پس از بررسی انسانی درج شود]',
			'reference'      => '[نام سوره و شمارهٔ آیه پس از تطبیق با منبع معتبر درج شود]',
			'connection_fa'  => $connection_fa !== '' ? $connection_fa : '[ارتباط آیه با مفهوم اخلاقی داستان پس از بررسی محتوایی تکمیل شود]',
			'review_status'  => 'human_review_required',
		];
	}

	/**
	 * چیدمان مشبک برای گره‌ها — همان الگوی positionFor() در ویرایشگر گراف.
	 *
	 * ⚠️ از نظر فنی لازم نیست: اگر layout نباشد، ویرایشگر خودش چیدمان مشبک
	 * می‌سازد. این «بهبود آرایش» است، نه «رفع ریسک» — چیدمان صریح برای
	 * داستان‌های خطی خواناتر است.
	 *
	 * @param string[] $node_ids
	 * @return array{positions:array<int,array{node_id:string,x:int,y:int}>}
	 */
	private static function layout_for( array $node_ids ): array {
		$positions = [];
		foreach ( array_values( $node_ids ) as $index => $node_id ) {
			$positions[] = [
				'node_id' => $node_id,
				'x'       => 24 + ( $index % 3 ) * 270,
				'y'       => 24 + intdiv( $index, 3 ) * 160,
			];
		}
		return [ 'positions' => $positions ];
	}

	/**
	 * دفتر قالب‌ها — دادهٔ خالص، بدون I/O و بدون وابستگی وردپرس.
	 *
	 * هر بسته باید از STP_Branching_Package::validate() کامل بگذرد
	 * (tests/test-game-templates.php همین را می‌سنجد).
	 *
	 * @return array<string,array>
	 */
	private static function catalog(): array {
		static $catalog = null;
		if ( is_array( $catalog ) ) return $catalog;

		$catalog = [
			// ── POC این فاز — «انتخاب دوست» ──────────────────────────────
			// ✅ STATUS: POC — متن و آیه نیازمند بازبینی کامل مالک است.
			// زنجیرهٔ ۶ مرحله‌ای: روایت → انتخاب → تغییر مسیر → بازخورد بدون
			// تحقیر → پیام تربیتی → شروع دوباره.
			// آیه: placeholder محترمانه؛ مالک و ناظر قرآنی تکمیل می‌کنند.
			'friend_choice' => [
				'title_fa'   => 'انتخاب دوست',
				'summary_fa' => 'کسی را به بازی دعوت کن یا رد شو — پیامد هر دو راه دیده می‌شود.',
				'age_group'  => '7-9',
				'icon'       => '🤝',
				'steps_fa'   => 'روایت → انتخاب → تغییر مسیر → بازخورد → پیام تربیتی → شروع دوباره',
				'status'     => self::STATUS_POC,
				'package'    => [
					'schema_version'        => 'stp-game-package-1.2',
					'title_fa'              => 'انتخاب دوست',
					'lesson_title_fa'       => 'همراه‌کردن دیگران در بازی گروهی',
					'age_group'             => '7-9',
					'ethical_concept_fa'    => 'همراه‌کردن کسی که تنها مانده و توجه به احساس دیگران',
					'behavioral_outcome_fa' => 'دانش‌آموز در زنگ تفریح کسی را که تنها مانده به بازی دعوت می‌کند.',
					'review_status'         => 'human_review_required',
					'quran_anchor'          => self::anchor_placeholder( 'ارتباط این داستان با مفهوم همراهی و توجه به دیگران، پس از بررسی ناظر قرآنی تکمیل شود.' ),
					'flow'                  => [
						'start_node_id' => 'intro',
						'variables'     => [],
						'nodes'         => [
							[
								'id'   => 'intro',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'زنگ تفریح است. بچه‌ها دو تیم شده‌اند و بازی شروع می‌شود.' ],
									[ 'speaker' => 'راوی', 'text' => 'کنار دیوار، هم‌کلاسی‌ات ایستاده و به بازی نگاه می‌کند. کسی او را به تیم خودش دعوت نکرده است.' ],
									[ 'speaker' => 'راوی', 'text' => 'جای او در هیچ تیمی خالی نشده.' ],
									[ 'speaker' => 'راوی', 'text' => 'تو باید تصمیم بگیری.' ],
								],
								'next_node_id' => 'first_choice',
							],
							[
								'id'        => 'first_choice',
								'type'      => 'choice',
								'prompt_fa' => 'چه کار می‌کنی؟',
								'choices'   => [
									[
										'id'             => 'invite',
										'label_fa'       => 'صدایش می‌زنم و به تیم خودم دعوتش می‌کنم',
										'feedback_fa'    => 'بازی گرم‌تر شد. دو نفر به‌جای یک نفر می‌خندیدند.',
										'target_node_id' => 'path_together',
										'effects'        => [],
									],
									[
										'id'             => 'join_other',
										'label_fa'       => 'خودم به بازی ادامه می‌دهم',
										'feedback_fa'    => 'بازی خوب بود. و جای خالی کنار دیوار را یادت ماند.',
										'target_node_id' => 'path_alone',
										'effects'        => [],
									],
								],
							],
							[
								'id'   => 'path_together',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'نامش را صدا می‌زنی و می‌گویی جای تو هم در تیم ما هست.' ],
									[ 'speaker' => 'راوی', 'text' => 'اول کمی خجالت می‌کشد. بعد می‌آید.' ],
								],
								'next_node_id' => 'together_look',
							],
							[
								'id'   => 'path_alone',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'بازی را شروع می‌کنی.' ],
									[ 'speaker' => 'راوی', 'text' => 'چند دقیقه بعد برمی‌گردی و می‌بینی کنار دیوار نیست — رفته است.' ],
								],
								'next_node_id' => 'alone_look',
							],
							// مرحلهٔ ۴ زنجیره: بازخورد بدون تحقیر. نشان می‌دهد «چه شد»،
							// نه «خوب بود یا بد». هیچ «آفرین» یا «اشتباه» در متن نیست.
							//
							// ⚠️ توجه: جملهٔ بازخورد اینجا **تکرار نمی‌شود**. موتور
							// بازی، feedback_fa گزینه را ۱۶۰۰ms نشان می‌دهد و بعد به
							// این گره می‌رود (stp-game-runtime.js:550-552). پس این
							// گره باید «ادامهٔ داستان» باشد، نه تکرار بازخورد.
							[
								'id'   => 'together_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'تیم شما آن بازی را برد. و این بار برد، مزهٔ دیگری داشت.' ],
									[ 'speaker' => 'راوی', 'text' => 'آخر زنگ، خودش آمد و گفت: «فردا هم با هم بازی کنیم؟»' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'   => 'alone_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'تیم شما آن بازی را برد. ولی جای خالی، برد را کامل نکرد.' ],
									[ 'speaker' => 'راوی', 'text' => 'آخر زنگ، کنار دیوار را نگاه کردی. دیگر آنجا نبود.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'           => 'quran',
								'type'         => 'quran_card',
								'anchor_ref'   => 'quran_anchor',
								'next_node_id' => 'reflection',
							],
							[
								'id'             => 'reflection',
								'type'           => 'reflection',
								'reflection_ref' => 'reflection',
								'next_node_id'   => 'ending',
							],
							[
								'id'      => 'ending',
								'type'    => 'ending',
								'text_fa' => 'داستان تمام شد. می‌توانی یک بار دیگر بازی کنی و راه دیگری را امتحان کنی.',
							],
						],
						'layout' => self::layout_for( [ 'intro', 'first_choice', 'path_together', 'path_alone', 'together_look', 'alone_look', 'quran', 'reflection', 'ending' ] ),
					],
					'reflection' => [
						'prompt_fa'     => 'اگر فردا کسی را در این موقعیت دیدی، چه می‌کنی؟',
						'response_type' => 'short_text',
					],
					'real_world_action' => [
						'instruction_fa' => 'یک بار در این هفته کسی را که تنها مانده به بازی یا کار گروهی دعوت کن.',
						'evidence_type'  => 'self_report',
						'optional'       => true,
					],
					'skills'                      => [],
					'mentor_evidence_labels_fa'   => [ 'دعوت‌کردن دیگران', 'توجه به احساس دیگران' ],
					'parent_summary_template_fa'  => 'دربارهٔ لحظه‌ای که کسی را به بازی دعوت کرد با هم گفت‌وگو کنید.',
				],
			],

			// ── DRAFT — owner review pending ──────────────────────────────
			// ⚠️ DRAFT — owner review pending
			// فقط «عنوان و ساختار» تأیید شده است. متن داستان و آیه بازبینی
			// نشده‌اند و باید پیش از استفادهٔ واقعی توسط مالک و ناظر قرآنی
			// بازبینی شوند. این قالب‌ها POC نیستند.
			'honesty_choice' => [
				'title_fa'   => 'راست‌گویی در اشتباه گروهی',
				'summary_fa' => 'اشتباهی رخ داده و فقط تو می‌دانی — حقیقت را بگو یا پنهان کن.',
				'age_group'  => '10-12',
				'icon'       => '🧭',
				'steps_fa'   => 'روایت → انتخاب → تغییر مسیر → بازخورد → پیام تربیتی → شروع دوباره',
				'status'     => self::STATUS_DRAFT,
				'package'    => [
					'schema_version'        => 'stp-game-package-1.2',
					'title_fa'              => 'راست‌گویی در اشتباه گروهی',
					'lesson_title_fa'       => 'راست‌گویی و امانت در گفتار',
					'age_group'             => '10-12',
					'ethical_concept_fa'    => 'راست‌گویی محترمانه و پذیرفتن مسئولیت اشتباه',
					'behavioral_outcome_fa' => 'دانش‌آموز در موقعیت دشوار، گفتن حقیقت محترمانه را از پنهان‌کاری تشخیص می‌دهد.',
					'review_status'         => 'human_review_required',
					'quran_anchor'          => self::anchor_placeholder( 'ارتباط این داستان با مفهوم راست‌گویی، پس از بررسی ناظر قرآنی تکمیل شود.' ),
					'flow'                  => [
						'start_node_id' => 'intro',
						'variables'     => [],
						'nodes'         => [
							[
								'id'   => 'intro',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'در بازی گروهی، توپ به پنجرهٔ اتاق کنار حیاط می‌خورد و شیشه ترک می‌خورد.' ],
									[ 'speaker' => 'راوی', 'text' => 'بچه‌ها پراکنده می‌شوند. فقط تو دیدی چه کسی توپ را زد — و آن شخص دوست نزدیک توست.' ],
									[ 'speaker' => 'معلم', 'text' => 'کسی می‌داند چه اتفاقی افتاد؟' ],
								],
								'next_node_id' => 'first_choice',
							],
							[
								'id'        => 'first_choice',
								'type'      => 'choice',
								'prompt_fa' => 'چه کار می‌کنی؟',
								'choices'   => [
									[
										'id'             => 'tell_truth',
										'label_fa'       => 'حقیقت را محترمانه می‌گویم',
										'feedback_fa'    => 'فضای کلاس سنگین شد. و بعد سبک شد.',
										'target_node_id' => 'path_truth',
										'effects'        => [],
									],
									[
										'id'             => 'stay_silent',
										'label_fa'       => 'چیزی نمی‌گویم',
										'feedback_fa'    => 'زنگ تمام شد. و موضوع هم تمام نشد.',
										'target_node_id' => 'path_silent',
										'effects'        => [],
									],
								],
							],
							[
								'id'   => 'path_truth',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'می‌گویی: «من دیدم چه شد. نمی‌خواهم اسم کسی را بیاورم، ولی می‌دانم چه کسی توپ را زد.»' ],
									[ 'speaker' => 'معلم', 'text' => 'ممنون که گفتی. این کار آسان نبود.' ],
								],
								'next_node_id' => 'truth_look',
							],
							[
								'id'   => 'path_silent',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'ساکت می‌مانی. دوستت به تو نگاه می‌کند و چیزی نمی‌گوید.' ],
									[ 'speaker' => 'راوی', 'text' => 'بعدازظهر، همهٔ کلاس تا پایان هفته دربارهٔ شیشه حرف می‌زنند.' ],
								],
								'next_node_id' => 'silent_look',
							],
							[
								'id'   => 'truth_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'دوستت اول ناراحت شد.' ],
									[ 'speaker' => 'راوی', 'text' => 'بعد خودش توپ را برداشت و رفت عذرخواهی کند.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'   => 'silent_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'شیشه تعمیر شد. هیچ‌کس هم نفهمید چه کسی توپ را زده بود.' ],
									[ 'speaker' => 'راوی', 'text' => 'فقط تو می‌دانی. و این دانستن، هر روز کمی سنگین‌تر می‌شود.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'           => 'quran',
								'type'         => 'quran_card',
								'anchor_ref'   => 'quran_anchor',
								'next_node_id' => 'reflection',
							],
							[
								'id'             => 'reflection',
								'type'           => 'reflection',
								'reflection_ref' => 'reflection',
								'next_node_id'   => 'ending',
							],
							[
								'id'      => 'ending',
								'type'    => 'ending',
								'text_fa' => 'داستان تمام شد. می‌توانی یک بار دیگر بازی کنی و راه دیگری را امتحان کنی.',
							],
						],
						'layout' => self::layout_for( [ 'intro', 'first_choice', 'path_truth', 'path_silent', 'truth_look', 'silent_look', 'quran', 'reflection', 'ending' ] ),
					],
					'reflection' => [
						'prompt_fa'     => 'اگر دوباره در چنین موقعیتی باشی، چه انتخابی می‌کنی و چرا؟',
						'response_type' => 'short_text',
					],
					'real_world_action' => [
						'instruction_fa' => 'اگر این هفته اشتباهی کردی، آن را محترمانه بگو و مسئولیتش را بپذیر.',
						'evidence_type'  => 'self_report',
						'optional'       => true,
					],
					'skills'                     => [],
					'mentor_evidence_labels_fa'  => [ 'گفتن حقیقت', 'پذیرفتن مسئولیت' ],
					'parent_summary_template_fa' => 'دربارهٔ تفاوت پنهان‌کاری و راست‌گویی محترمانه با هم گفت‌وگو کنید.',
				],
			],

			// ⚠️ DRAFT — owner review pending (متن و آیه بازبینی نشده)
			'forgiveness_bridge' => [
				'title_fa'   => 'پل آشتی',
				'summary_fa' => 'دوستت حرفی زده که ناراحتت کرده — روز بعد دوباره روبه‌رو می‌شوید.',
				'age_group'  => '13-15',
				'icon'       => '🌉',
				'steps_fa'   => 'روایت → انتخاب → تغییر مسیر → بازخورد → پیام تربیتی → شروع دوباره',
				'status'     => self::STATUS_DRAFT,
				'package'    => [
					'schema_version'        => 'stp-game-package-1.2',
					'title_fa'              => 'پل آشتی',
					'lesson_title_fa'       => 'گذشت و اصلاح رابطه',
					'age_group'             => '13-15',
					'ethical_concept_fa'    => 'گذشت، بیان محترمانهٔ آسیب و اصلاح رابطه',
					'behavioral_outcome_fa' => 'دانش‌آموز میان انتقام، گفت‌وگوی محترمانه و درخواست اصلاح تفاوت می‌گذارد.',
					'review_status'         => 'human_review_required',
					'quran_anchor'          => self::anchor_placeholder( 'ارتباط این داستان با مفهوم گذشت و اصلاح رابطه، پس از بررسی ناظر قرآنی تکمیل شود.' ),
					'flow'                  => [
						'start_node_id' => 'intro',
						'variables'     => [],
						'nodes'         => [
							[
								'id'   => 'intro',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'دیروز، جلوی بقیه، دوستت حرفی زد که ناراحتت کرد.' ],
									[ 'speaker' => 'راوی', 'text' => 'همه خندیدند. تو چیزی نگفتی و به خانه رفتی.' ],
									[ 'speaker' => 'راوی', 'text' => 'امروز صبح، او سر میز کنار تو نشسته است.' ],
								],
								'next_node_id' => 'first_choice',
							],
							[
								'id'        => 'first_choice',
								'type'      => 'choice',
								'prompt_fa' => 'چه کار می‌کنی؟',
								'choices'   => [
									[
										'id'             => 'talk_respectfully',
										'label_fa'       => 'می‌گویم آن حرف ناراحتم کرد',
										'feedback_fa'    => 'اول سکوت شد. و بعد او چیزی گفت که انتظارش را نداشتی.',
										'target_node_id' => 'path_talk',
										'effects'        => [],
									],
									[
										'id'             => 'get_back',
										'label_fa'       => 'من هم حرفی می‌زنم که او بفهمد',
										'feedback_fa'    => 'او خندید. و بقیه هم خندیدند.',
										'target_node_id' => 'path_revenge',
										'effects'        => [],
									],
								],
							],
							[
								'id'   => 'path_talk',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'تو', 'text' => 'دیروز آن حرف جلوی بقیه ناراحتم کرد. می‌خواستم بدانی.' ],
									[ 'speaker' => 'دوست', 'text' => 'نمی‌دانستم این‌قدر ناراحت شدی. من فقط می‌خواستم بخندیم.' ],
								],
								'next_node_id' => 'talk_look',
							],
							[
								'id'   => 'path_revenge',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'حرفی می‌زنی که او را هم ناراحت می‌کند. حالا هر دو ناراحتید.' ],
									[ 'speaker' => 'راوی', 'text' => 'ناهار را جدا می‌خورید.' ],
								],
								'next_node_id' => 'revenge_look',
							],
							[
								'id'   => 'talk_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'گفت خودش هم دیروز حال خوبی نداشت و نباید آن حرف را می‌زد.' ],
									[ 'speaker' => 'راوی', 'text' => 'ناهار را دوباره با هم خوردید.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'   => 'revenge_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'حالا هر دو ساکتید. هیچ‌کدام حرفی برای گفتن ندارید.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'           => 'quran',
								'type'         => 'quran_card',
								'anchor_ref'   => 'quran_anchor',
								'next_node_id' => 'reflection',
							],
							[
								'id'             => 'reflection',
								'type'           => 'reflection',
								'reflection_ref' => 'reflection',
								'next_node_id'   => 'ending',
							],
							[
								'id'      => 'ending',
								'type'    => 'ending',
								'text_fa' => 'داستان تمام شد. می‌توانی یک بار دیگر بازی کنی و راه دیگری را امتحان کنی.',
							],
						],
						'layout' => self::layout_for( [ 'intro', 'first_choice', 'path_talk', 'path_revenge', 'talk_look', 'revenge_look', 'quran', 'reflection', 'ending' ] ),
					],
					'reflection' => [
						'prompt_fa'     => 'این بار چه تفاوتی در رفتارت خواهی داشت؟',
						'response_type' => 'short_text',
					],
					'real_world_action' => [
						'instruction_fa' => 'اگر کسی را ناراحت کرده‌ای، این هفته محترمانه اصلاحش کن.',
						'evidence_type'  => 'self_report',
						'optional'       => true,
					],
					'skills'                     => [],
					'mentor_evidence_labels_fa'  => [ 'بیان محترمانهٔ احساس', 'گذشت و اصلاح رابطه' ],
					'parent_summary_template_fa' => 'دربارهٔ تفاوت انتقام و گفت‌وگوی محترمانه با هم گفت‌وگو کنید.',
				],
			],

			// ⚠️ DRAFT — owner review pending (متن و آیه بازبینی نشده)
			'promise_keeping' => [
				'title_fa'   => 'قولی که یادم رفت',
				'summary_fa' => 'به دوستت قول داده بودی — حالا وقت عمل است و مانع پیش آمده.',
				'age_group'  => '10-12',
				'icon'       => '🛠️',
				'steps_fa'   => 'روایت → انتخاب → تغییر مسیر → بازخورد → پیام تربیتی → شروع دوباره',
				'status'     => self::STATUS_DRAFT,
				'package'    => [
					'schema_version'        => 'stp-game-package-1.2',
					'title_fa'              => 'قولی که یادم رفت',
					'lesson_title_fa'       => 'وفای به قول و مسئولیت‌پذیری',
					'age_group'             => '10-12',
					'ethical_concept_fa'    => 'وفای به قول و اطلاع‌دادن هنگام ناتوانی',
					'behavioral_outcome_fa' => 'دانش‌آموز هنگام ناتوانی از انجام قول، به‌جای فراموش‌کردن، اطلاع می‌دهد.',
					'review_status'         => 'human_review_required',
					'quran_anchor'          => self::anchor_placeholder( 'ارتباط این داستان با مفهوم وفای به عهد، پس از بررسی ناظر قرآنی تکمیل شود.' ),
					'flow'                  => [
						'start_node_id' => 'intro',
						'variables'     => [],
						'nodes'         => [
							[
								'id'   => 'intro',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'دیروز به دوستت قول دادی امروز کتاب کتابخانه را برایش ببری.' ],
									[ 'speaker' => 'راوی', 'text' => 'اما امروز مهمانی خانوادگی پیش آمده و وقت نمی‌رسد.' ],
									[ 'speaker' => 'راوی', 'text' => 'او منتظر است.' ],
								],
								'next_node_id' => 'first_choice',
							],
							[
								'id'        => 'first_choice',
								'type'      => 'choice',
								'prompt_fa' => 'چه کار می‌کنی؟',
								'choices'   => [
									[
										'id'             => 'tell_early',
										'label_fa'       => 'همین حالا خبر می‌دهم که نمی‌رسم',
										'feedback_fa'    => 'انتظارش کوتاه شد. و راه دیگری پیدا کرد.',
										'target_node_id' => 'path_tell',
										'effects'        => [],
									],
									[
										'id'             => 'say_nothing',
										'label_fa'       => 'چیزی نمی‌گویم؛ شاید فراموش کند',
										'feedback_fa'    => 'او تا شب منتظر ماند. و کتاب را نگرفت.',
										'target_node_id' => 'path_silent',
										'effects'        => [],
									],
								],
							],
							[
								'id'   => 'path_tell',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'تو', 'text' => 'امروز نمی‌رسم بیاورم. فردا صبح اول وقت می‌آورم.' ],
									[ 'speaker' => 'دوست', 'text' => 'خوب شد گفتی. من هم برای امروز دنبالش نگشتم.' ],
								],
								'next_node_id' => 'tell_look',
							],
							[
								'id'   => 'path_silent',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'به مهمانی می‌روی و موضوع را فراموش می‌کنی.' ],
									[ 'speaker' => 'راوی', 'text' => 'شب، پیام او را می‌بینی: «امروز نیامدی؟»' ],
								],
								'next_node_id' => 'silent_look',
							],
							[
								'id'   => 'tell_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'فردا صبح کتاب را می‌بری و او لبخند می‌زند.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'   => 'silent_look',
								'type' => 'dialogue',
								'lines' => [
									[ 'speaker' => 'راوی', 'text' => 'فردا صبح کتاب را می‌بری. او لبخند می‌زند. دیشب اما طولانی بود.' ],
								],
								'next_node_id' => 'quran',
							],
							[
								'id'           => 'quran',
								'type'         => 'quran_card',
								'anchor_ref'   => 'quran_anchor',
								'next_node_id' => 'reflection',
							],
							[
								'id'             => 'reflection',
								'type'           => 'reflection',
								'reflection_ref' => 'reflection',
								'next_node_id'   => 'ending',
							],
							[
								'id'      => 'ending',
								'type'    => 'ending',
								'text_fa' => 'داستان تمام شد. می‌توانی یک بار دیگر بازی کنی و راه دیگری را امتحان کنی.',
							],
						],
						'layout' => self::layout_for( [ 'intro', 'first_choice', 'path_tell', 'path_silent', 'tell_look', 'silent_look', 'quran', 'reflection', 'ending' ] ),
					],
					'reflection' => [
						'prompt_fa'     => 'اگر دوباره نتوانی به قولی عمل کنی، چه کار می‌کنی؟',
						'response_type' => 'short_text',
					],
					'real_world_action' => [
						'instruction_fa' => 'اگر این هفته نتوانستی به قولی عمل کنی، پیش از موعد اطلاع بده.',
						'evidence_type'  => 'self_report',
						'optional'       => true,
					],
					'skills'                     => [],
					'mentor_evidence_labels_fa'  => [ 'وفای به قول', 'اطلاع‌دادن به‌موقع' ],
					'parent_summary_template_fa' => 'دربارهٔ اینکه چرا گفتن «نمی‌رسم» از سکوت بهتر است گفت‌وگو کنید.',
				],
			],
		];

		return $catalog;
	}
}
