<?php
/** Strict server-side contract for the branching narrative package 1.2. */
defined( 'ABSPATH' ) || exit;

final class STP_Branching_Package {
    public const SCHEMA = 'stp-game-package-1.2';
    public const MAX_BYTES = 4194304; // 4 MiB, including UTF-8 JSON bytes.

    private static function fail( string $code, string $message, string $path = '' ): array {
        return [ 'ok' => false, 'code' => $code, 'message' => $message, 'path' => $path ];
    }

    private static function exact_keys( $value, array $required, array $optional = [] ): bool {
        if ( ! is_array( $value ) ) return false;
        foreach ( $required as $key ) if ( ! array_key_exists( $key, $value ) ) return false;
        $allowed = array_merge( $required, $optional );
        foreach ( array_keys( $value ) as $key ) if ( ! in_array( (string) $key, $allowed, true ) ) return false;
        return true;
    }

    private static function text_ok( $value, int $max, bool $required = false ): bool {
        $length = is_string( $value ) && function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : ( is_string( $value ) ? strlen( $value ) : 0 );
        if ( ! is_string( $value ) || $length > $max ) return false;
        if ( $required && trim( $value ) === '' ) return false;
        return true;
    }

    private static function is_list_array( $value ): bool {
        if ( ! is_array( $value ) ) return false;
        return $value === [] || array_keys( $value ) === range( 0, count( $value ) - 1 );
    }

    private static function unsafe( $value ): bool {
        if ( is_array( $value ) ) {
            foreach ( $value as $item ) if ( self::unsafe( $item ) ) return true;
            return false;
        }
        if ( ! is_string( $value ) ) return false;
        return (bool) preg_match( '/<\/?(script|iframe|object|embed|style|link|form)\b|javascript\s*:|data\s*:\s*(text|application)\/|https?:\/\/|on[a-z]+\s*=|(?:api[_-]?key|secret|password|credential|token)\s*:/i', $value );
    }

    public static function validate( $package ): array {
        if ( ! class_exists( 'STP_Graph_Validator_V12' ) ) return self::fail( 'validator_unavailable', 'اعتبارسنج گراف بارگذاری نشده است.' );
        $top = [ 'schema_version','title_fa','lesson_title_fa','age_group','ethical_concept_fa','behavioral_outcome_fa','review_status','quran_anchor','flow','reflection','real_world_action','skills','mentor_evidence_labels_fa','parent_summary_template_fa' ];
        $required = $top;
        if ( ! self::exact_keys( $package, $required ) ) return self::fail( 'package_shape', 'ساختار بسته ناقص است یا فیلد ناشناخته دارد.' );
        if ( $package['schema_version'] !== self::SCHEMA ) return self::fail( 'schema_version', 'فقط بستهٔ stp-game-package-1.2 پذیرفته می‌شود.', 'schema_version' );
        foreach ( [ 'title_fa' => 255, 'lesson_title_fa' => 255, 'age_group' => 80, 'ethical_concept_fa' => 255, 'behavioral_outcome_fa' => 1000, 'parent_summary_template_fa' => 1500 ] as $key => $max ) {
            if ( ! self::text_ok( $package[ $key ], $max, true ) ) return self::fail( 'text_field', 'فیلد متنی خالی یا بیش از حد مجاز است.', $key );
        }
        if ( ( $package['review_status'] ?? '' ) !== 'human_review_required' ) return self::fail( 'review_status', 'وضعیت اولیهٔ بسته باید human_review_required باشد.', 'review_status' );
        if ( self::unsafe( $package ) ) return self::fail( 'unsafe_content', 'HTML، اسکریپت، URL یا محتوای فنی/محرمانه در بسته مجاز نیست.' );

        $anchor = $package['quran_anchor'];
        if ( ! self::exact_keys( $anchor, [ 'arabic','translation_fa','reference','connection_fa','review_status' ] ) ) return self::fail( 'anchor_shape', 'ساختار آیه یا منبع معتبر نیست.', 'quran_anchor' );
        foreach ( [ 'arabic' => 4000, 'translation_fa' => 4000, 'reference' => 255, 'connection_fa' => 1500 ] as $key => $max ) {
            if ( ! self::text_ok( $anchor[ $key ], $max, true ) ) return self::fail( 'anchor_text', 'متن آیه، ترجمه، مرجع و ارتباط باید تکمیل شوند.', 'quran_anchor.' . $key );
        }
        if ( $anchor['review_status'] !== 'human_review_required' ) return self::fail( 'anchor_review_status', 'آیه تا بررسی انسانی باید در انتظار بررسی بماند.', 'quran_anchor.review_status' );

        $flow = $package['flow'];
        if ( ! self::exact_keys( $flow, [ 'start_node_id','variables','nodes' ], [ 'layout' ] ) ) return self::fail( 'flow_shape', 'ساختار flow ناقص است یا فیلد ناشناخته دارد.', 'flow' );
        if ( ! self::is_list_array( $flow['nodes'] ) || count( $flow['nodes'] ) > STP_Graph_Validator_V12::MAX_NODES ) return self::fail( 'node_limit', 'گراف حداکثر می‌تواند ' . STP_Graph_Validator_V12::MAX_NODES . ' گره داشته باشد.', 'flow.nodes' );
        if ( ! self::is_list_array( $flow['variables'] ) ) return self::fail( 'variables_shape', 'variables باید آرایهٔ فهرستی باشد.', 'flow.variables' );
        foreach ( $flow['variables'] as $i => $variable ) {
            if ( ! is_array( $variable ) || ! isset( $variable['type'] ) ) return self::fail( 'variable_shape', 'تعریف متغیر معتبر نیست.', 'flow.variables[' . $i . ']' );
            $variable_keys = [ 'boolean' => [ 'key','type','initial' ], 'integer' => [ 'key','type','initial','min','max' ], 'enum' => [ 'key','type','initial','values' ] ];
            if ( ! isset( $variable_keys[ $variable['type'] ] ) || ! self::exact_keys( $variable, $variable_keys[ $variable['type'] ] ) ) return self::fail( 'variable_keys', 'فیلدهای متغیر با schema سازگار نیستند.', 'flow.variables[' . $i . ']' );
            if ( $variable['type'] === 'enum' && ! self::is_list_array( $variable['values'] ) ) return self::fail( 'variable_values', 'مقادیر enum باید آرایهٔ فهرستی باشند.', 'flow.variables[' . $i . '].values' );
        }
        $node_fields = [
            'dialogue' => [ [ 'id','type','lines','next_node_id' ], [] ],
            'choice' => [ [ 'id','type','prompt_fa','choices' ], [] ],
            'router' => [ [ 'id','type','routes' ], [] ],
            'quran_card' => [ [ 'id','type','anchor_ref','next_node_id' ], [] ],
            'reflection' => [ [ 'id','type','reflection_ref','next_node_id' ], [] ],
            'ending' => [ [ 'id','type','text_fa' ], [] ],
        ];
        foreach ( $flow['nodes'] as $i => $node ) {
            if ( ! is_array( $node ) || ! isset( $node['type'] ) || ! isset( $node_fields[ $node['type'] ] ) ) return self::fail( 'node_type', 'نوع گره معتبر نیست.', 'flow.nodes[' . $i . ']' );
            [ $node_required, $node_optional ] = $node_fields[ $node['type'] ];
            if ( ! self::exact_keys( $node, $node_required, $node_optional ) ) return self::fail( 'node_shape', 'گره ناقص است یا فیلد ناشناخته دارد.', 'flow.nodes[' . $i . ']' );
            if ( $node['type'] === 'dialogue' ) {
                if ( ! self::is_list_array( $node['lines'] ) || count( $node['lines'] ) < 1 || count( $node['lines'] ) > 40 ) return self::fail( 'dialogue_lines', 'گفت‌وگو باید ۱ تا ۴۰ خط داشته باشد.', 'flow.nodes[' . $i . '].lines' );
                foreach ( $node['lines'] as $j => $line ) if ( ! self::exact_keys( $line, [ 'speaker','text' ] ) || ! self::text_ok( $line['speaker'], 100 ) || ! self::text_ok( $line['text'], 3000, true ) ) return self::fail( 'dialogue_line', 'خط گفت‌وگو معتبر نیست.', 'flow.nodes[' . $i . '].lines[' . $j . ']' );
            }
            if ( $node['type'] === 'choice' ) {
                if ( ! self::text_ok( $node['prompt_fa'], 3000, true ) || ! self::is_list_array( $node['choices'] ) || count( $node['choices'] ) < 2 || count( $node['choices'] ) > 16 ) return self::fail( 'choice_shape', 'انتخاب باید پرسش و ۲ تا ۱۶ گزینه داشته باشد.', 'flow.nodes[' . $i . ']' );
                foreach ( $node['choices'] as $j => $choice ) {
                    if ( ! self::exact_keys( $choice, [ 'id','label_fa','feedback_fa','target_node_id' ], [ 'effects' ] ) || ! self::text_ok( $choice['label_fa'], 500, true ) || ! self::text_ok( $choice['feedback_fa'], 1000, true ) ) return self::fail( 'choice_option', 'ساختار گزینه معتبر نیست.', 'flow.nodes[' . $i . '].choices[' . $j . ']' );
                    if ( isset( $choice['effects'] ) ) {
                        if ( ! is_array( $choice['effects'] ) || count( $choice['effects'] ) > 8 ) return self::fail( 'choice_effects', 'فهرست اثر گزینه معتبر نیست.', 'flow.nodes[' . $i . '].choices[' . $j . '].effects' );
                        foreach ( $choice['effects'] as $effect ) if ( ! self::exact_keys( $effect, [ 'op','var','value' ] ) ) return self::fail( 'choice_effect', 'ساختار effect معتبر نیست.' );
                    }
                }
            }
            if ( $node['type'] === 'router' ) {
                if ( ! self::is_list_array( $node['routes'] ) || count( $node['routes'] ) < 2 || count( $node['routes'] ) > 13 ) return self::fail( 'router_shape', 'router باید بین ۲ تا ۱۳ مسیر داشته باشد.', 'flow.nodes[' . $i . '].routes' );
                foreach ( $node['routes'] as $j => $route ) {
                    if ( ! is_array( $route ) ) return self::fail( 'route_shape', 'ساختار route معتبر نیست.', 'flow.nodes[' . $i . '].routes[' . $j . ']' );
                    if ( ( $route['default'] ?? false ) === true ) { if ( ! self::exact_keys( $route, [ 'default','target_node_id' ] ) ) return self::fail( 'route_default', 'مسیر پیش‌فرض معتبر نیست.' ); }
                    else if ( ! self::exact_keys( $route, [ 'when','target_node_id' ] ) || ! self::exact_keys( $route['when'], [ 'var','op','value' ] ) ) return self::fail( 'route_condition', 'شرط route معتبر نیست.' );
                }
            }
            if ( $node['type'] === 'quran_card' && $node['anchor_ref'] !== 'quran_anchor' ) return self::fail( 'anchor_ref', 'quran_card باید به quran_anchor اشاره کند.' );
            if ( $node['type'] === 'reflection' && $node['reflection_ref'] !== 'reflection' ) return self::fail( 'reflection_ref', 'گرهٔ reflection باید به reflection اصلی اشاره کند.' );
            if ( $node['type'] === 'ending' && ! self::text_ok( $node['text_fa'], 3000, true ) ) return self::fail( 'ending_text', 'متن پایان باید تکمیل شود.' );
        }
        $graph = STP_Graph_Validator_V12::validate_flow( $flow );
        if ( empty( $graph['valid'] ) ) return self::fail( 'graph_invalid', (string) ( $graph['issues'][0]['message'] ?? 'گراف معتبر نیست.' ), (string) ( $graph['issues'][0]['path'] ?? 'flow' ) );
        if ( isset( $flow['layout'] ) && ! self::valid_layout( $flow['layout'], $flow['nodes'] ) ) return self::fail( 'layout_invalid', 'چیدمان دیداری گراف معتبر نیست.', 'flow.layout' );

        if ( ! self::exact_keys( $package['reflection'], [ 'prompt_fa','response_type' ] ) || ! self::text_ok( $package['reflection']['prompt_fa'], 2000, true ) || ! in_array( $package['reflection']['response_type'], [ 'short_text','private_thought' ], true ) ) return self::fail( 'reflection_shape', 'ساختار reflection معتبر نیست.', 'reflection' );
        if ( ! self::exact_keys( $package['real_world_action'], [ 'instruction_fa','evidence_type','optional' ] ) || ! self::text_ok( $package['real_world_action']['instruction_fa'], 2000, true ) || ! in_array( $package['real_world_action']['evidence_type'], [ 'self_report','coach_observation' ], true ) || ! is_bool( $package['real_world_action']['optional'] ) ) return self::fail( 'action_shape', 'ساختار کنش دنیای واقعی معتبر نیست.', 'real_world_action' );
        if ( ! self::is_list_array( $package['skills'] ) || count( $package['skills'] ) > 12 || ! self::is_list_array( $package['mentor_evidence_labels_fa'] ) || count( $package['mentor_evidence_labels_fa'] ) > 20 ) return self::fail( 'list_limit', 'تعداد مهارت‌ها یا شواهد از سقف مجاز بیشتر است.' );
        foreach ( $package['skills'] as $skill ) if ( ! self::exact_keys( $skill, [ 'key','label_fa','icon' ] ) || ! self::text_ok( $skill['key'], 40, true ) || ! self::text_ok( $skill['label_fa'], 100, true ) || ! self::text_ok( $skill['icon'], 10 ) ) return self::fail( 'skill_shape', 'ساختار مهارت معتبر نیست.', 'skills' );
        foreach ( $package['mentor_evidence_labels_fa'] as $label ) if ( ! self::text_ok( $label, 120, true ) ) return self::fail( 'evidence_shape', 'برچسب شاهد معتبر نیست.' );
        return [ 'ok' => true, 'message' => 'بسته و گراف معتبرند.', 'node_count' => count( $flow['nodes'] ), 'edge_count' => $graph['edgeCount'] ];
    }

    private static function valid_layout( $layout, array $nodes ): bool {
        if ( ! self::exact_keys( $layout, [ 'positions' ] ) || ! is_array( $layout['positions'] ) || count( $layout['positions'] ) > STP_Graph_Validator_V12::MAX_NODES ) return false;
        $ids = [];
        foreach ( $nodes as $node ) $ids[ $node['id'] ] = true;
        $seen = [];
        foreach ( $layout['positions'] as $position ) {
            if ( ! self::exact_keys( $position, [ 'node_id','x','y' ] ) || ! is_string( $position['node_id'] ) || ! isset( $ids[ $position['node_id'] ] ) || isset( $seen[ $position['node_id'] ] ) || ! is_int( $position['x'] ) || ! is_int( $position['y'] ) || $position['x'] < 0 || $position['x'] > 5000 || $position['y'] < 0 || $position['y'] > 5000 ) return false;
            $seen[ $position['node_id'] ] = true;
        }
        return true;
    }

    private static function sanitize_recursive( $value ) {
        if ( is_array( $value ) ) { $out = []; foreach ( $value as $key => $item ) $out[ $key ] = self::sanitize_recursive( $item ); return $out; }
        if ( is_string( $value ) ) return sanitize_textarea_field( $value );
        return $value;
    }

    public static function sanitize( array $package ): array {
        // validate before and after sanitizing: no silent dropping of unsupported fields.
        $before = self::validate( $package );
        if ( empty( $before['ok'] ) ) return [];
        $clean = self::sanitize_recursive( $package );
        $after = self::validate( $clean );
        return ! empty( $after['ok'] ) ? $clean : [];
    }
}
