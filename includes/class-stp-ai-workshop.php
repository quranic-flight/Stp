<?php
/**
 * STP_AI_Workshop — مسیر کنترل‌شدهٔ تولید درس با بستهٔ ساختاریافتهٔ هوش مصنوعی.
 * ورودی خام هرگز اجرا نمی‌شود؛ فقط بستهٔ معتبر، پاک‌سازی‌شده و قابل‌ردیابی کامپایل می‌شود.
 */
defined( 'ABSPATH' ) || exit;

class STP_AI_Workshop {
    public const SCHEMA = 'stp-game-package-1';
    public const SCHEMA_1_1 = 'stp-game-package-1.1';
    private const REVIEW_REQUIRED = 'human_review_required';
    private const ALLOWED_STEPS = [ 'dialogue', 'choice', 'finder', 'verse_puzzle', 'reflection', 'quiz', 'match', 'water_garden' ];
    private const TOP_LEVEL = [
        'schema_version', 'title_fa', 'lesson_title_fa', 'age_group', 'ethical_concept_fa',
        'behavioral_outcome_fa', 'review_status', 'quran_anchor', 'steps', 'reflection',
        'real_world_action', 'skills', 'mentor_evidence_labels_fa', 'parent_summary_template_fa',
    ];

    public static function init(): void {
        add_action( 'admin_post_stp_creator_import_ai_package', [ __CLASS__, 'handle_import' ] );
    }

    public static function prompt( array $brief = [] ): string {
        $v = static function( string $key ) use ( $brief ): string {
            return isset( $brief[ $key ] ) ? (string) $brief[ $key ] : '[' . strtoupper( $key ) . ']';
        };
        return <<<PROMPT
You are a senior instructional designer and secure HTML5 learning-game designer for the Shajareh Tayyebah Virtual Quranic School.
Generate one practical, mobile-first, indirect-learning lesson for children.

All visible learner, teacher, and parent text MUST be Persian (Farsi), RTL-friendly, warm, short, respectful, and age-appropriate. Technical instructions and JSON keys remain English. Never begin with a lecture: begin with a realistic situation, then a meaningful interaction or choice, show a visible consequence, briefly reveal the ethical discovery, show a short Quranic anchor, invite reflection, and finish with one safe optional real-world mission.

INPUT BRIEF
Course: {$v('course_title')}
Lesson: {$v('lesson_title')}
Age group: {$v('age_group')}
Ethical concept: {$v('ethical_concept')}
Observable behavioral outcome: {$v('behavioral_outcome')}
Real-life situation: {$v('real_life_situation')}
Preferred game format: {$v('game_format')}
Quranic verse/reference supplied by creator: {$v('quran_anchor')}

RELIGIOUS-CONTENT SAFETY
Keep Arabic verse, Persian translation, exact reference, gameplay connection, and review_status as separate fields. Do not invent, paraphrase, or claim approval for Quranic text or translation. If anything is uncertain, use review_status="human_review_required" and a respectful Persian placeholder. The plugin validator will require human review before publication.

RETURN ONLY ONE VALID JSON OBJECT. Do not use Markdown fences, explanations, comments, HTML, JavaScript, CSS, URLs, external assets, trackers, telemetry, credentials, or network calls. Do not add unknown fields.

Required top-level shape:
{
  "schema_version":"stp-game-package-1.1",
  "title_fa":"",
  "lesson_title_fa":"",
  "age_group":"",
  "ethical_concept_fa":"",
  "behavioral_outcome_fa":"",
  "review_status":"human_review_required",
  "quran_anchor":{"arabic":"","translation_fa":"","reference":"","connection_fa":"","review_status":"human_review_required"},
  "steps":[
    {"type":"dialogue","lines":[{"speaker":"","text":"موقعیت واقعی و کوتاه را نشان بده."}]},
    {"type":"water_garden","prompt":"قطره‌ها را میان نهال، پرنده و جوی تقسیم کن.","total_drops":5,"targets":[{"key":"seedlings","label":"نهال‌ها","icon":"🌱"},{"key":"birds","label":"پرنده‌ها","icon":"🐦"},{"key":"stream","label":"جوی آب","icon":"💧"}]},
    {"type":"dialogue","lines":[{"speaker":"راوی","text":"کشف اخلاقی را کوتاه و پس از تجربه آشکار کن."}]},
    {"type":"dialogue","lines":[{"speaker":"آیه","text":"کارت کوتاه آیه را نشان بده."}]},
    {"type":"reflection","prompt":"","min_words":3}
  ],
  "reflection":{"prompt_fa":"","response_type":"short_text"},
  "real_world_action":{"instruction_fa":"","evidence_type":"self_report","optional":true},
  "skills":[{"key":"","label_fa":"","icon":""}],
  "mentor_evidence_labels_fa":[],
  "parent_summary_template_fa":""
}

CONTRACT RULES
- Use only step types: dialogue, choice, finder, verse_puzzle, reflection, quiz, match, water_garden. Use water_garden only with schema_version stp-game-package-1.1; it accepts only total_drops and three labeled targets (key, label, icon), never code or custom assets.
- Include at least one meaningful interaction, one visible consequence, one brief discovery after interaction, one Quranic anchor after discovery, and one reflection step.
- Include a safe, age-appropriate, respectful real_world_action. It may be optional; never require disclosure of sensitive information.
- Do not use shame, fear, public ranking, punishment, or numeric score as the only evidence of growth.
- Put all scoring deltas inside structured option data only; never include executable code.
PROMPT;
    }

    private static function fail( string $message, string $field = '' ): array {
        return [ 'ok' => false, 'message' => $field ? 'در بخش «' . $field . '»: ' . $message : $message ];
    }

    private static function text( $value, int $limit = 20000 ): string {
        return function_exists( 'mb_substr' ) ? mb_substr( wp_strip_all_tags( (string) $value ), 0, $limit ) : substr( wp_strip_all_tags( (string) $value ), 0, $limit );
    }

    private static function contains_unsafe( $value ): bool {
        if ( is_array( $value ) ) { foreach ( $value as $v ) if ( self::contains_unsafe( $v ) ) return true; return false; }
        if ( ! is_string( $value ) ) return false;
        return (bool) preg_match( '/<\/?(script|iframe|object|embed|style|link|form)\b|javascript\s*:|data\s*:\s*(text|application)\/|https?:\/\/|on[a-z]+\s*=|(?:api[_-]?key|secret|password|credential|token)\s*:/i', $value );
    }

    public static function validate_package( $package ): array {
        if ( ! is_array( $package ) ) return self::fail( 'خروجی باید فقط یک شیء JSON معتبر باشد.' );
        foreach ( array_keys( $package ) as $key ) if ( ! in_array( (string) $key, self::TOP_LEVEL, true ) ) return self::fail( 'فیلد ناشناخته یا فنی را حذف کنید.', (string) $key );
        $schema = (string) ( $package['schema_version'] ?? '' );
        if ( ! in_array( $schema, [ self::SCHEMA, self::SCHEMA_1_1 ], true ) ) return self::fail( 'نسخهٔ قرارداد بسته معتبر نیست.' );
        foreach ( [ 'title_fa' => 'عنوان', 'lesson_title_fa' => 'عنوان درس', 'age_group' => 'گروه سنی', 'ethical_concept_fa' => 'مفهوم اخلاقی', 'behavioral_outcome_fa' => 'رفتار قابل مشاهده' ] as $key => $label ) if ( trim( self::text( $package[ $key ] ?? '' ) ) === '' ) return self::fail( 'این مورد را کوتاه و روشن تکمیل کنید.', $label );
        if ( (string) ( $package['review_status'] ?? '' ) !== self::REVIEW_REQUIRED ) return self::fail( 'وضعیت اولیه باید human_review_required باشد.', 'وضعیت بررسی' );
        if ( self::contains_unsafe( $package ) ) return self::fail( 'HTML، کد، نشانی اینترنتی، tracker یا اطلاعات محرمانه مجاز نیست.' );
        $anchor = $package['quran_anchor'] ?? null;
        if ( ! is_array( $anchor ) ) return self::fail( 'این بخش باید جداگانه وجود داشته باشد.', 'آیه و منبع' );
        foreach ( [ 'arabic' => 'متن عربی', 'translation_fa' => 'ترجمه فارسی', 'reference' => 'نشانی دقیق', 'connection_fa' => 'ارتباط آیه با بازی' ] as $key => $label ) if ( trim( self::text( $anchor[ $key ] ?? '' ) ) === '' ) return self::fail( 'این مورد را وارد کنید یا placeholder محترمانه بنویسید.', $label );
        if ( (string) ( $anchor['review_status'] ?? '' ) !== self::REVIEW_REQUIRED ) return self::fail( 'آیه تا بررسی انسانی باید human_review_required باشد.', 'وضعیت بررسی آیه' );
        if ( empty( $package['steps'] ) || ! is_array( $package['steps'] ) || count( $package['steps'] ) < 5 ) return self::fail( 'برای تجربهٔ کامل دست‌کم پنج مرحلهٔ مرتب لازم است.', 'مراحل بازی' );
        $has_interaction = false; $has_reflection = false; $interaction_at = -1; $discovery_at = -1; $quran_at = -1; $reflection_at = -1; $consequence = false;
        foreach ( $package['steps'] as $i => $step ) {
            if ( ! is_array( $step ) || ! in_array( (string) ( $step['type'] ?? '' ), self::ALLOWED_STEPS, true ) ) return self::fail( 'نوع مرحله پشتیبانی نمی‌شود؛ یکی از انواع مجاز prompt را انتخاب کنید.', 'مرحله ' . ( $i + 1 ) );
            $type = (string) $step['type'];
            if ( $type === 'water_garden' ) {
                $targets = $step['targets'] ?? null;
                $target_keys = is_array( $targets ) ? array_map( static fn( $t ) => is_array( $t ) ? sanitize_key( $t['key'] ?? '' ) : '', $targets ) : [];
                if ( $schema !== self::SCHEMA_1_1 || ! is_array( $targets ) || count( $targets ) !== 3 || in_array( '', $target_keys, true ) || count( array_unique( $target_keys ) ) !== 3 || (int) ( $step['total_drops'] ?? 0 ) < 3 || (int) ( $step['total_drops'] ?? 0 ) > 8 ) return self::fail( 'پازل آب به schema 1.1، سه مقصد با کلید یکتا و ۳ تا ۸ قطره نیاز دارد.', 'پازل محیطی' );
                foreach ( $targets as $target ) if ( ! is_array( $target ) || trim( self::text( $target['key'] ?? '' ) ) === '' || trim( self::text( $target['label'] ?? '' ) ) === '' ) return self::fail( 'هر مقصد باید کلید و برچسب داشته باشد.', 'پازل محیطی' );
            }
            if ( $type === 'dialogue' ) {
                if ( empty( $step['lines'] ) || ! is_array( $step['lines'] ) ) return self::fail( 'گفت‌وگو باید دست‌کم یک خط داشته باشد.', 'مرحلهٔ ' . ( $i + 1 ) );
                foreach ( $step['lines'] as $line ) if ( ! is_array( $line ) || trim( self::text( $line['text'] ?? '' ) ) === '' ) return self::fail( 'هر خط گفت‌وگو باید متن داشته باشد.', 'مرحلهٔ ' . ( $i + 1 ) );
            }
            if ( $type === 'finder' && ( ! is_array( $step['items'] ?? null ) || count( $step['items'] ) < 1 ) ) return self::fail( 'جست‌وجو دست‌کم به یک شیء نیاز دارد.', 'مرحلهٔ ' . ( $i + 1 ) );
            if ( $type === 'verse_puzzle' && ( ! is_array( $step['blanks'] ?? null ) || count( $step['blanks'] ) < 1 || ! is_array( $step['fixed_parts'] ?? null ) ) ) return self::fail( 'پازل آیه باید بخش‌های ثابت و دست‌کم یک جای خالی داشته باشد.', 'مرحلهٔ ' . ( $i + 1 ) );
            if ( $type === 'match' && ( ! is_array( $step['pairs'] ?? null ) || count( $step['pairs'] ) < 2 ) ) return self::fail( 'بازی جورکردن به دست‌کم دو زوج نیاز دارد.', 'مرحلهٔ ' . ( $i + 1 ) );
            if ( in_array( $type, [ 'choice', 'quiz' ], true ) && ( ! is_array( $step['options'] ?? null ) || count( $step['options'] ) < 2 ) ) return self::fail( 'مرحلهٔ انتخابی دست‌کم به دو گزینه نیاز دارد.', 'مرحلهٔ ' . ( $i + 1 ) );
            if ( in_array( $type, [ 'choice', 'quiz', 'match', 'water_garden' ], true ) && trim( self::text( $step['prompt'] ?? '' ) ) === '' ) return self::fail( 'صورت سؤال یا دستور این مرحله را بنویسید.', 'مرحله ' . ( $i + 1 ) );
            if ( $type === 'choice' && ( empty( $step['options'] ) || ! is_array( $step['options'] ) ) ) return self::fail( 'مرحلهٔ انتخاب باید دست‌کم یک گزینه داشته باشد.', 'مرحله ' . ( $i + 1 ) );
            if ( $type === 'reflection' && trim( self::text( $step['prompt'] ?? '' ) ) === '' ) return self::fail( 'پرسش تأمل را کوتاه و فارسی بنویسید.', 'مرحلهٔ تأمل' );
            if ( in_array( $type, [ 'choice', 'finder', 'verse_puzzle', 'quiz', 'match', 'water_garden' ], true ) ) { $has_interaction = true; if ( $interaction_at < 0 ) $interaction_at = $i; }
            if ( $type === 'reflection' ) { $has_reflection = true; if ( $reflection_at < 0 ) $reflection_at = $i; }
            /* «انتخاب» و «پیامد» در معرفی موقعیت هم طبیعی‌اند؛ فقط عبارت‌های
             * صریحِ کشف اخلاقی را نشانهٔ مرحلهٔ پس از تعامل بدان. */
            if ( $type === 'dialogue' && ! empty( $step['lines'] ) ) foreach ( (array) $step['lines'] as $line ) if ( preg_match( '/کشف|فهمید|نتیجه گرفت|مفهوم اخلاقی/u', self::text( is_array( $line ) ? ( $line['text'] ?? '' ) : '' ) ) ) { if ( $discovery_at < 0 ) $discovery_at = $i; }
            if ( $type === 'choice' && ! empty( $step['options'] ) ) foreach ( (array) $step['options'] as $option ) if ( is_array( $option ) && trim( self::text( $option['feedback'] ?? '' ) ) !== '' ) $consequence = true;
            if ( $type === 'water_garden' ) $consequence = true; // تغییر سهم آب در صحنه پیامد قابل مشاهده است.
            if ( $type === 'dialogue' && ! empty( $step['lines'] ) ) foreach ( (array) $step['lines'] as $line ) if ( is_array( $line ) && preg_match( '/آیه|سوره|قرآن/u', self::text( $line['text'] ?? '' ) ) ) { if ( $quran_at < 0 ) $quran_at = $i; }
        }
        if ( ! $has_interaction ) return self::fail( 'یک انتخاب یا چالش معنادار اضافه کنید.', 'تعامل بازی' );
        if ( ! $consequence ) return self::fail( 'برای دست‌کم یک انتخاب، پیامد قابل مشاهده بنویسید.', 'پیامد انتخاب' );
        if ( ! $has_reflection || ! is_array( $package['reflection'] ?? null ) || trim( self::text( $package['reflection']['prompt_fa'] ?? '' ) ) === '' ) return self::fail( 'یک مرحلهٔ تأمل کوتاه با پرسش فارسی اضافه کنید.', 'تأمل' );
        if ( $interaction_at < 0 || $reflection_at <= $interaction_at ) return self::fail( 'تأمل باید پس از تجربه و تعامل بیاید.', 'ترتیب مراحل' );
        if ( $discovery_at < 0 ) return self::fail( 'یک گفت‌وگوی کوتاه برای کشف اخلاقی پس از تعامل اضافه کنید.', 'کشف اخلاقی' );
        if ( $discovery_at <= $interaction_at ) return self::fail( 'کشف اخلاقی باید پس از تعامل و پیامد بیاید.', 'ترتیب مراحل' );
        if ( ! is_array( $package['real_world_action'] ?? null ) || trim( self::text( $package['real_world_action']['instruction_fa'] ?? '' ) ) === '' ) return self::fail( 'یک مأموریت کوتاه، امن و اختیاری برای زندگی واقعی اضافه کنید.', 'کنش واقعی' );
        if ( $quran_at < 0 ) return self::fail( 'یک مرحلهٔ کوتاه برای نمایش پیام قرآنی اضافه کنید.', 'پیام قرآنی' );
        if ( $quran_at < $discovery_at ) return self::fail( 'کارت آیه باید پس از کشف اخلاقی نمایش داده شود.', 'ترتیب مراحل' );
        return [ 'ok' => true, 'message' => 'بستهٔ معتبر برای پیش‌نمایش و بازبینی انسانی آماده است.' ];
    }

    public static function sanitize_package( array $package, int $lesson_id ): array {
        $schema = (string) ( $package['schema_version'] ?? self::SCHEMA );
        if ( ! in_array( $schema, [ self::SCHEMA, self::SCHEMA_1_1 ], true ) ) $schema = self::SCHEMA;
        $out = [ 'schema_version' => $schema, 'title_fa' => self::text( $package['title_fa'] ?? '', 255 ), 'lesson_title_fa' => self::text( $package['lesson_title_fa'] ?? '', 255 ), 'age_group' => self::text( $package['age_group'] ?? '', 80 ), 'ethical_concept_fa' => self::text( $package['ethical_concept_fa'] ?? '', 255 ), 'behavioral_outcome_fa' => self::text( $package['behavioral_outcome_fa'] ?? '', 1000 ), 'review_status' => self::REVIEW_REQUIRED, 'quran_anchor' => [], 'steps' => [], 'reflection' => [], 'real_world_action' => [], 'skills' => [], 'mentor_evidence_labels_fa' => [], 'parent_summary_template_fa' => self::text( $package['parent_summary_template_fa'] ?? '', 1500 ) ];
        $anchor = is_array( $package['quran_anchor'] ?? null ) ? $package['quran_anchor'] : [];
        foreach ( [ 'arabic' => 4000, 'translation_fa' => 4000, 'reference' => 255, 'connection_fa' => 1500 ] as $key => $limit ) $out['quran_anchor'][ $key ] = self::text( $anchor[ $key ] ?? '', $limit );
        $out['quran_anchor']['review_status'] = self::REVIEW_REQUIRED;
        foreach ( (array) $package['steps'] as $step ) {
            if ( ! is_array( $step ) ) continue;
            $type = sanitize_key( $step['type'] ?? '' );
            if ( ! in_array( $type, self::ALLOWED_STEPS, true ) || ( $type === 'water_garden' && $schema !== self::SCHEMA_1_1 ) ) continue;
            $s = [ 'type' => $type ];
            foreach ( [ 'prompt' => 3000, 'background' => 1000, 'hint' => 1000, 'wrong_hint' => 1000, 'fixed' => 1000, 'key' => 80, 'complete_feedback' => 1000, 'explanation' => 1000, 'try_again' => 1000 ] as $key => $limit ) if ( isset( $step[ $key ] ) ) $s[ $key ] = self::text( $step[ $key ], $limit );
            if ( isset( $step['min_words'] ) ) $s['min_words'] = max( 1, min( 100, (int) $step['min_words'] ) );
            if ( isset( $step['lines'] ) && is_array( $step['lines'] ) ) { $s['lines'] = []; foreach ( $step['lines'] as $line ) if ( is_array( $line ) ) $s['lines'][] = [ 'speaker' => self::text( $line['speaker'] ?? '', 100 ), 'text' => self::text( $line['text'] ?? '', 3000 ) ]; }
            if ( isset( $step['options'] ) && is_array( $step['options'] ) ) {
                $s['options'] = [];
                foreach ( $step['options'] as $option ) {
                    if ( $type === 'verse_puzzle' && is_scalar( $option ) ) { $s['options'][] = self::text( $option, 300 ); continue; }
                    if ( ! is_array( $option ) ) continue;
                    $clean_option = [ 'label' => self::text( $option['label'] ?? '', 500 ), 'feedback' => self::text( $option['feedback'] ?? '', 1000 ) ];
                    if ( isset( $option['correct'] ) ) $clean_option['correct'] = (bool) $option['correct'];
                    if ( isset( $option['id'] ) ) $clean_option['id'] = sanitize_key( $option['id'] );
                    $clean_option['deltas'] = is_array( $option['deltas'] ?? null ) ? array_map( 'intval', $option['deltas'] ) : [];
                    $s['options'][] = $clean_option;
                }
            }
            if ( isset( $step['items'] ) && is_array( $step['items'] ) ) { $s['items'] = []; foreach ( $step['items'] as $item ) if ( is_array( $item ) ) $s['items'][] = [ 'emoji' => self::text( $item['emoji'] ?? '•', 10 ), 'x' => max( 0, min( 100, (float) ( $item['x'] ?? 50 ) ) ), 'y' => max( 0, min( 100, (float) ( $item['y'] ?? 50 ) ) ), 'correct' => ! empty( $item['correct'] ) ]; }
            if ( isset( $step['fixed_parts'] ) && is_array( $step['fixed_parts'] ) ) $s['fixed_parts'] = array_map( static fn( $v ) => self::text( $v, 300 ), array_slice( $step['fixed_parts'], 0, 40 ) );
            if ( isset( $step['blanks'] ) && is_array( $step['blanks'] ) ) { $s['blanks'] = []; foreach ( array_slice( $step['blanks'], 0, 20 ) as $blank ) if ( is_array( $blank ) ) $s['blanks'][] = [ 'answer' => self::text( $blank['answer'] ?? '', 300 ) ]; }
            if ( isset( $step['pairs'] ) && is_array( $step['pairs'] ) ) { $s['pairs'] = []; foreach ( array_slice( $step['pairs'], 0, 20 ) as $pair ) if ( is_array( $pair ) ) $s['pairs'][] = [ 'left' => self::text( $pair['left'] ?? '', 300 ), 'right' => self::text( $pair['right'] ?? '', 300 ) ]; }
            if ( $type === 'water_garden' ) {
                $s['total_drops'] = max( 3, min( 8, (int) ( $step['total_drops'] ?? 5 ) ) );
                $s['targets'] = [];
                foreach ( array_slice( (array) ( $step['targets'] ?? [] ), 0, 3 ) as $target ) if ( is_array( $target ) ) $s['targets'][] = [ 'key' => sanitize_key( $target['key'] ?? '' ), 'label' => self::text( $target['label'] ?? '', 80 ), 'icon' => self::text( $target['icon'] ?? '•', 8 ) ];
            }
            $out['steps'][] = $s;
        }
        $reflection = is_array( $package['reflection'] ?? null ) ? $package['reflection'] : []; $out['reflection'] = [ 'prompt_fa' => self::text( $reflection['prompt_fa'] ?? '', 2000 ), 'response_type' => sanitize_key( $reflection['response_type'] ?? 'short_text' ) ];
        $action = is_array( $package['real_world_action'] ?? null ) ? $package['real_world_action'] : []; $out['real_world_action'] = [ 'instruction_fa' => self::text( $action['instruction_fa'] ?? '', 2000 ), 'evidence_type' => sanitize_key( $action['evidence_type'] ?? 'self_report' ), 'optional' => array_key_exists( 'optional', $action ) ? (bool) $action['optional'] : true ];
        foreach ( (array) $package['skills'] as $skill ) if ( is_array( $skill ) ) $out['skills'][] = [ 'key' => sanitize_key( $skill['key'] ?? '' ), 'label_fa' => self::text( $skill['label_fa'] ?? '', 100 ), 'icon' => self::text( $skill['icon'] ?? '•', 10 ) ];
        foreach ( (array) $package['mentor_evidence_labels_fa'] as $label ) $out['mentor_evidence_labels_fa'][] = self::text( $label, 120 );
        return $out;
    }

    public static function import_package( int $lesson_id, array $package ) {
        global $wpdb;
        $valid = self::validate_package( $package ); if ( ! $valid['ok'] ) return new WP_Error( 'invalid_ai_package', $valid['message'] );
        $clean = self::sanitize_package( $package, $lesson_id ); $dims = [];
        foreach ( $clean['skills'] as $skill ) if ( $skill['key'] !== '' ) $dims[ $skill['key'] ] = [ 'label' => $skill['label_fa'] ?: $skill['key'], 'icon' => $skill['icon'] ?: '•' ];
        $config = [ 'schema_version' => $clean['schema_version'], 'title' => $clean['lesson_title_fa'], 'lesson_title_fa' => $clean['lesson_title_fa'], 'dimensions' => $dims, 'lesson_id' => $lesson_id, 'skill_id' => 0, 'steps' => $clean['steps'] ];
        $compiled = STP_DB_V2::compile_game_html( $config ); $old = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) ); if ( ! $old ) return new WP_Error( 'lesson_not_found', 'درس پیدا نشد.' );
        $package_json = wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ); $component = wp_json_encode( [ 'package' => $clean, 'source' => [ 'kind' => 'ai_import', 'schema' => $clean['schema_version'], 'sha256' => hash( 'sha256', wp_json_encode( $package, JSON_UNESCAPED_UNICODE ) ), 'imported_at' => current_time( 'mysql' ) ] ], JSON_UNESCAPED_UNICODE );
        $wpdb->query( 'START TRANSACTION' );
        $updated = STP_DB_V2::update_lesson( $lesson_id, [ 'game_config' => $package_json, 'content_html' => $compiled, 'dimensions' => wp_json_encode( $dims, JSON_UNESCAPED_UNICODE ), 'validation_status' => 'draft', 'validator_note' => 'بستهٔ AI وارد شد و نیازمند بازبینی انسانی است.' ] );
        if ( ! $updated ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'lesson_update_failed', 'ذخیرهٔ کامل درس انجام نشد؛ هیچ بخش ناقصی باقی نماند.' ); }
        $revision = STP_Content_Revisions::create_revision( $lesson_id, [ 'content_html' => $compiled, 'game_config' => $package_json, 'dimensions' => wp_json_encode( $dims, JSON_UNESCAPED_UNICODE ), 'component_payload' => $component, 'review_note' => 'ai_package_imported' ], 'draft' );
        if ( is_wp_error( $revision ) ) { $wpdb->query( 'ROLLBACK' ); return $revision; }
        $wpdb->query( 'COMMIT' ); if ( class_exists( 'STP_Observability' ) ) STP_Observability::log( 'ai_package_imported', [ 'lesson_id' => $lesson_id, 'revision_id' => (int) $revision ] ); return [ 'revision_id' => (int) $revision, 'package' => $clean ];
    }

    public static function handle_import(): void {
        if ( ! is_user_logged_in() || ! current_user_can( 'stp_manage_contents' ) ) wp_die( 'دسترسی ندارید' ); check_admin_referer( 'stp_ai_import' ); $lesson_id = (int) ( $_POST['lesson_id'] ?? 0 ); global $wpdb;
        $course_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) ); if ( ! $lesson_id || ! $course_id || ! self::owns_course( $course_id ) ) wp_die( 'درس یا مالکیت آن معتبر نیست' );
        $raw = (string) wp_unslash( $_POST['package_json'] ?? '' ); $decoded = json_decode( $raw, true ); $result = self::import_package( $lesson_id, is_array( $decoded ) ? $decoded : [] ); $back = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ) ?: wp_get_referer() ?: home_url( '/' );
        $args = is_wp_error( $result ) ? [ 'ai_error' => rawurlencode( $result->get_error_message() ) ] : [ 'ai_imported' => 1, 'revision_id' => (int) $result['revision_id'] ]; wp_safe_redirect( add_query_arg( $args, remove_query_arg( [ 'ai_imported', 'ai_error', 'revision_id' ], $back ) ) ); exit;
    }

    private static function owns_course( int $course_id ): bool { global $wpdb; if ( current_user_can( 'manage_stp_users' ) ) return true; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id ) ) === get_current_user_id(); }
}
