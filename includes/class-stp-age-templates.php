<?php
defined( 'ABSPATH' ) || exit;

/** قالب‌های آمادهٔ Course Factory برای چهار بازهٔ سنی. */
class STP_Age_Templates {
	public static function all(): array {
		return [
			'7-9' => [ 'label'=>'۷ تا ۹ سال', 'name'=>'جست‌وجوی تصویری و داستان کوتاه', 'duration'=>'۳ تا ۴ دقیقه', 'tone'=>'تصویری، کوتاه، تکرارپذیر و شاد', 'steps'=>'داستان کوتاه → انتخاب ساده → پیدا کردن نشانه → جورکردن تصویر → تأمل صوتی/کوتاه → مأموریت خانه', 'types'=>['dialogue','choice','finder','match','reflection','choice'] ],
			'10-12' => [ 'label'=>'۱۰ تا ۱۲ سال', 'name'=>'ماجراجویی شاخه‌ای', 'duration'=>'۴ تا ۵ دقیقه', 'tone'=>'داستان چندمرحله‌ای، کشف و پیامد انتخاب', 'steps'=>'ورود داستانی → انتخاب اخلاقی → پازل آیه → کشف سرنخ → انتخاب دوم → reflection → مأموریت واقعی', 'types'=>['dialogue','choice','verse_puzzle','finder','choice','reflection','quiz'] ],
			'13-15' => [ 'label'=>'۱۳ تا ۱۵ سال', 'name'=>'آزمایشگاه دوراهی', 'duration'=>'۵ تا ۶ دقیقه', 'tone'=>'تحلیل موقعیت، مقایسهٔ دیدگاه و پیامد اجتماعی', 'steps'=>'موقعیت واقعی → مقایسهٔ دو دیدگاه → quiz مفهومی → گفت‌وگوی شاخه‌ای → تصمیم با پیامد → reflection → سؤال مربی', 'types'=>['dialogue','choice','quiz','dialogue','choice','reflection','match'] ],
			'16-18' => [ 'label'=>'۱۶ تا ۱۸ سال', 'name'=>'مأموریت اجتماعی و مناظره', 'duration'=>'۶ تا ۸ دقیقه', 'tone'=>'مسئله‌محور، مستدل، مشارکتی و متصل به زندگی', 'steps'=>'طرح مسئله → تحلیل شواهد → مناظرهٔ کوتاه → تصمیم‌گیری → برنامهٔ عمل → گزارش تجربه → reflection → بازخورد مربی', 'types'=>['dialogue','finder','choice','match','choice','reflection','quiz','reflection'] ],
		];
	}
	public static function get( string $age ): array { $all=self::all(); return $all[$age] ?? $all['10-12']; }
	public static function starter_steps( string $age ): array { return array_map( static fn($type)=>['type'=>$type], self::get($age)['types'] ); }
}
