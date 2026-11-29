<?php
defined( 'ABSPATH' ) || exit;
/**
 * Reference PHP counterpart for stp-graph-validator-1.2.js.
 * Framework-independent: returns the same {valid, issues, nodeCount, edgeCount} shape.
 * Do not use as the only package validator; combine with strict package/schema validation.
 */
final class STP_Graph_Validator_V12 {
	public const MAX_NODES = 500;
	public const MAX_EDGES = 5000;
    private const MAX_VARIABLES = 12;
    private const ID_PATTERN = '/^[a-z][a-z0-9_-]{0,63}$/D';

    private const LINEAR_TYPES = [
        'dialogue' => true,
        'quran_card' => true,
        'reflection' => true,
    ];

    private static function issue( string $code, string $path, string $message ): array {
        return [ 'severity' => 'error', 'code' => $code, 'path' => $path, 'message' => $message ];
    }

    private static function is_object_array( $value ): bool {
        return is_array( $value );
    }

    private static function is_list_array( $value ): bool {
        if ( ! is_array( $value ) ) return false;
        if ( $value === [] ) return true;
        return array_keys( $value ) === range( 0, count( $value ) - 1 );
    }

    private static function valid_id( $value ): bool {
        return is_string( $value ) && 1 === preg_match( self::ID_PATTERN, $value );
    }

    private static function value_matches_variable( $variable, $value ): bool {
        if ( ! is_array( $variable ) ) return false;
        if ( ( $variable['type'] ?? null ) === 'boolean' ) return is_bool( $value );
        if ( ( $variable['type'] ?? null ) === 'integer' ) {
            return is_int( $value ) && is_int( $variable['min'] ?? null ) && is_int( $variable['max'] ?? null )
                && $value >= $variable['min'] && $value <= $variable['max'];
        }
        if ( ( $variable['type'] ?? null ) === 'enum' ) {
            return is_string( $value ) && self::is_list_array( $variable['values'] ?? null )
                && in_array( $value, $variable['values'], true );
        }
        return false;
    }

    /**
     * Validate graph-level invariants. Input should be json_decode(..., true) output.
     * Package metadata and node-specific content still require the package validator.
     */
    public static function validate_flow( $flow ): array {
        $issues = [];
        $report = static function( string $code, string $path, string $message ) use ( &$issues ): void {
            $issues[] = self::issue( $code, $path, $message );
        };

        if ( ! self::is_object_array( $flow ) ) {
            $report( 'flow_not_object', 'flow', 'ساختار flow باید یک شیء باشد.' );
            return [ 'valid' => false, 'issues' => $issues, 'nodeCount' => 0, 'edgeCount' => 0 ];
        }
        if ( ! self::is_list_array( $flow['nodes'] ?? null ) || empty( $flow['nodes'] ) ) {
            $report( 'nodes_missing', 'flow.nodes', 'گراف دست‌کم به یک گره نیاز دارد.' );
            return [ 'valid' => false, 'issues' => $issues, 'nodeCount' => 0, 'edgeCount' => 0 ];
        }
        if ( count( $flow['nodes'] ) > self::MAX_NODES ) {
            $report( 'node_limit', 'flow.nodes', 'تعداد گره‌ها از سقف مجاز ' . self::MAX_NODES . ' بیشتر است.' );
            return [ 'valid' => false, 'issues' => $issues, 'nodeCount' => count( $flow['nodes'] ), 'edgeCount' => 0 ];
        }

        $node_by_id = [];
        $node_ids = [];
        $supported_types = self::LINEAR_TYPES + [ 'choice' => true, 'router' => true, 'ending' => true ];
        foreach ( $flow['nodes'] as $index => $node ) {
            $base = 'flow.nodes[' . $index . ']';
            if ( ! self::is_object_array( $node ) ) {
                $report( 'node_not_object', $base, 'هر گره باید یک شیء معتبر باشد.' );
                continue;
            }
            if ( ! self::valid_id( $node['id'] ?? null ) ) {
                $report( 'invalid_node_id', $base . '.id', 'شناسه باید با حرف کوچک لاتین شروع شود و فقط حروف، عدد، خط تیره یا زیرخط داشته باشد.' );
            } elseif ( array_key_exists( $node['id'], $node_by_id ) ) {
                $report( 'duplicate_node_id', $base . '.id', 'شناسهٔ گره تکراری است: ' . $node['id'] );
            } else {
                $node_by_id[ $node['id'] ] = $node;
                $node_ids[] = $node['id'];
            }
            if ( ! is_string( $node['type'] ?? null ) || ! isset( $supported_types[ $node['type'] ] ) ) {
                $report( 'unsupported_node_type', $base . '.type', 'نوع گره در قرارداد 1.2 پشتیبانی نمی‌شود.' );
            }
        }

        $start_id = $flow['start_node_id'] ?? null;
        if ( ! self::valid_id( $start_id ) || ! array_key_exists( $start_id, $node_by_id ) ) {
            $report( 'start_node_missing', 'flow.start_node_id', 'گرهٔ شروع باید به یک گرهٔ موجود اشاره کند.' );
        }
        if ( self::valid_id( $start_id ) && isset( $node_by_id[ $start_id ] ) && ( $node_by_id[ $start_id ]['type'] ?? '' ) === 'ending' ) {
            $report( 'start_is_ending', 'flow.start_node_id', 'گرهٔ شروع نمی‌تواند یک پایان باشد.' );
        }

        $variables = [];
        if ( ! self::is_list_array( $flow['variables'] ?? null ) ) {
            $report( 'variables_not_array', 'flow.variables', 'متغیرهای گراف باید به‌صورت فهرست تعریف شوند.' );
        } else {
            if ( count( $flow['variables'] ) > self::MAX_VARIABLES ) {
                $report( 'variable_limit', 'flow.variables', 'تعداد متغیرها از سقف 12 بیشتر است.' );
            }
            foreach ( $flow['variables'] as $index => $variable ) {
                $path = 'flow.variables[' . $index . ']';
                if ( ! self::is_object_array( $variable ) || ! self::valid_id( $variable['key'] ?? null ) ) {
                    $report( 'invalid_variable', $path, 'تعریف متغیر یا کلید آن معتبر نیست.' );
                    continue;
                }
                if ( array_key_exists( $variable['key'], $variables ) ) {
                    $report( 'duplicate_variable', $path . '.key', 'کلید متغیر تکراری است: ' . $variable['key'] );
                    continue;
                }
                $variables[ $variable['key'] ] = $variable;
                if ( ! self::value_matches_variable( $variable, $variable['initial'] ?? null ) ) {
                    $report( 'invalid_variable_initial', $path . '.initial', 'مقدار اولیه با نوع یا دامنهٔ متغیر سازگار نیست.' );
                }
                if ( ( $variable['type'] ?? '' ) === 'enum' ) {
                    $values = $variable['values'] ?? null;
                    if ( ! self::is_list_array( $values ) || count( $values ) < 2 || count( $values ) > 12 || count( array_unique( $values, SORT_REGULAR ) ) !== count( $values ) ) {
                        $report( 'invalid_enum_values', $path . '.values', 'مقادیر enum باید یکتا و بین 2 تا 12 مورد باشند.' );
                    }
                }
                if ( ( $variable['type'] ?? '' ) === 'integer' && ( ! is_int( $variable['min'] ?? null ) || ! is_int( $variable['max'] ?? null ) || $variable['min'] > $variable['max'] ) ) {
                    $report( 'invalid_integer_bounds', $path, 'دامنهٔ متغیر integer معتبر نیست.' );
                }
                if ( ! in_array( $variable['type'] ?? '', [ 'boolean', 'integer', 'enum' ], true ) ) {
                    $report( 'unsupported_variable_type', $path . '.type', 'نوع متغیر فقط می‌تواند boolean، integer یا enum باشد.' );
                }
            }
        }

        $outgoing = [];
        $incoming = [];
        $edge_count = 0;
        $add_edge = static function( string $source_id, $target_id, string $path, string $label = '' ) use ( &$outgoing, &$incoming, &$edge_count, &$report, $node_by_id ): void {
            if ( ! isset( $outgoing[ $source_id ] ) ) $outgoing[ $source_id ] = [];
            $target_key = is_string( $target_id ) ? $target_id : '';
            $outgoing[ $source_id ][] = [ 'from' => $source_id, 'to' => $target_key, 'path' => $path, 'label' => $label ];
            $edge_count++;
            if ( ! self::valid_id( $target_id ) || ! array_key_exists( $target_id, $node_by_id ) ) {
                $report( 'missing_target', $path, 'مقصد به گرهٔ موجودی اشاره نمی‌کند: ' . ( is_scalar( $target_id ) ? (string) $target_id : 'نامعتبر' ) );
            } else {
                if ( ! isset( $incoming[ $target_key ] ) ) $incoming[ $target_key ] = [];
                $incoming[ $target_key ][] = $source_id;
            }
        };

        foreach ( $flow['nodes'] as $node ) {
            if ( ! self::is_object_array( $node ) || ! self::valid_id( $node['id'] ?? null ) || ! isset( $node_by_id[ $node['id'] ] ) || $node_by_id[ $node['id'] ] !== $node ) continue;
            $id = $node['id'];
            $base = 'flow.nodes[' . $id . ']';
            $outgoing[ $id ] = [];
            $type = is_string( $node['type'] ?? null ) ? $node['type'] : '';

            if ( $type === 'ending' ) {
                if ( array_key_exists( 'next_node_id', $node ) || array_key_exists( 'choices', $node ) || array_key_exists( 'routes', $node ) ) {
                    $report( 'ending_has_outgoing', $base, 'گرهٔ ending نباید مسیر خروجی داشته باشد.' );
                }
                continue;
            }

            if ( $type === 'choice' ) {
                if ( ! self::is_list_array( $node['choices'] ?? null ) || count( $node['choices'] ) < 2 ) {
                    $report( 'choice_needs_options', $base . '.choices', 'گرهٔ choice باید دست‌کم دو گزینه داشته باشد.' );
                    continue;
                }
                if ( count( $node['choices'] ) > 16 ) $report( 'choice_limit', $base . '.choices', 'گرهٔ choice حداکثر می‌تواند 16 گزینه داشته باشد.' );
                $choice_ids = [];
                foreach ( $node['choices'] as $choice_index => $choice ) {
                    $path = $base . '.choices[' . $choice_index . ']';
                    if ( ! self::is_object_array( $choice ) ) {
                        $report( 'choice_not_object', $path, 'گزینه باید یک شیء باشد.' );
                        continue;
                    }
                    if ( ! self::valid_id( $choice['id'] ?? null ) ) {
                        $report( 'invalid_choice_id', $path . '.id', 'شناسهٔ گزینه معتبر نیست.' );
                    } elseif ( array_key_exists( $choice['id'], $choice_ids ) ) {
                        $report( 'duplicate_choice_id', $path . '.id', 'شناسهٔ گزینه در همین گره تکراری است.' );
                    } else {
                        $choice_ids[ $choice['id'] ] = true;
                    }
                    $choice_label = is_string( $choice['label_fa'] ?? null ) ? $choice['label_fa'] : '';
                    $add_edge( $id, $choice['target_node_id'] ?? null, $path . '.target_node_id', $choice_label );
                    $effects = $choice['effects'] ?? [];
                    if ( ! self::is_list_array( $effects ) ) {
                        $report( 'unsupported_effect', $path . '.effects', 'فهرست اثرها معتبر نیست.' );
                        continue;
                    }
                    if ( count( $effects ) > 8 ) $report( 'effect_limit', $path . '.effects', 'هر گزینه حداکثر می‌تواند 8 اثر داشته باشد.' );
                    foreach ( $effects as $effect_index => $effect ) {
                        $effect_path = $path . '.effects[' . $effect_index . ']';
                        if ( ! self::is_object_array( $effect ) || ( $effect['op'] ?? '' ) !== 'set' ) {
                            $report( 'unsupported_effect', $effect_path, 'در نسخهٔ 1.2 فقط اثر set مجاز است.' );
                            continue;
                        }
                        $effect_var = is_string( $effect['var'] ?? null ) ? $effect['var'] : '';
                        $variable = $variables[ $effect_var ] ?? null;
                        if ( ! $variable ) $report( 'effect_variable_missing', $effect_path . '.var', 'متغیر این اثر تعریف نشده است.' );
                        elseif ( ! self::value_matches_variable( $variable, $effect['value'] ?? null ) ) $report( 'effect_type_mismatch', $effect_path . '.value', 'مقدار اثر با نوع یا دامنهٔ متغیر سازگار نیست.' );
                    }
                }
                continue;
            }

            if ( $type === 'router' ) {
                if ( ! self::is_list_array( $node['routes'] ?? null ) || count( $node['routes'] ) < 2 ) {
                    $report( 'router_needs_routes', $base . '.routes', 'router باید دست‌کم یک شرط و یک مقصد پیش‌فرض داشته باشد.' );
                    continue;
                }
                if ( count( $node['routes'] ) > 13 ) $report( 'router_limit', $base . '.routes', 'router حداکثر می‌تواند 13 مسیر داشته باشد.' );
                $default_indexes = [];
                foreach ( $node['routes'] as $route_index => $route ) {
                    $path = $base . '.routes[' . $route_index . ']';
                    if ( ! self::is_object_array( $route ) ) {
                        $report( 'route_not_object', $path, 'هر route باید یک شیء باشد.' );
                        continue;
                    }
                    if ( ( $route['default'] ?? false ) === true ) $default_indexes[] = $route_index;
                    if ( ( $route['default'] ?? false ) === true && ! empty( $route['when'] ) ) {
                        $report( 'route_shape_invalid', $path, 'route نمی‌تواند هم‌زمان default و شرط‌دار باشد.' );
                    }
                    if ( ( $route['default'] ?? false ) !== true ) {
                        $condition = $route['when'] ?? null;
                        if ( ! self::is_object_array( $condition ) || ( $condition['op'] ?? '' ) !== 'eq' ) {
                            $report( 'condition_invalid', $path . '.when', 'در نسخهٔ 1.2 شرط باید با عملگر eq تعریف شود.' );
                        } else {
                            $condition_var = is_string( $condition['var'] ?? null ) ? $condition['var'] : '';
                            $variable = $variables[ $condition_var ] ?? null;
                            if ( ! $variable ) $report( 'condition_variable_missing', $path . '.when.var', 'متغیر شرط تعریف نشده است.' );
                            elseif ( ! self::value_matches_variable( $variable, $condition['value'] ?? null ) ) $report( 'condition_type_mismatch', $path . '.when.value', 'مقدار شرط با نوع یا دامنهٔ متغیر سازگار نیست.' );
                        }
                    }
                    $add_edge( $id, $route['target_node_id'] ?? null, $path . '.target_node_id', ( ( $route['default'] ?? false ) === true ) ? 'در غیر این صورت' : 'شرط' );
                }
                if ( count( $default_indexes ) !== 1 ) $report( 'router_default_count', $base . '.routes', 'router باید دقیقاً یک route پیش‌فرض داشته باشد.' );
                elseif ( $default_indexes[0] !== count( $node['routes'] ) - 1 ) $report( 'router_default_not_last', $base . '.routes[' . $default_indexes[0] . ']', 'route پیش‌فرض باید آخرین route باشد.' );
                continue;
            }

            if ( isset( self::LINEAR_TYPES[ $type ] ) ) {
                if ( $type === 'dialogue' && ( ! self::is_list_array( $node['lines'] ?? null ) || count( $node['lines'] ) < 1 || count( $node['lines'] ) > 40 ) ) {
                    $report( 'dialogue_line_limit', $base . '.lines', 'dialogue باید بین 1 تا 40 خط داشته باشد.' );
                }
                if ( ! array_key_exists( 'next_node_id', $node ) ) $report( 'next_target_missing', $base . '.next_node_id', 'این گره باید مقصد بعدی مشخصی داشته باشد.' );
                else $add_edge( $id, $node['next_node_id'], $base . '.next_node_id', 'ادامه' );
            }
        }

        if ( $edge_count > self::MAX_EDGES ) $report( 'edge_limit', 'flow.nodes', 'تعداد انتقال‌ها از سقف مجاز ' . self::MAX_EDGES . ' بیشتر است.' );
        $has_ending = false;
        foreach ( $node_ids as $id ) if ( ( $node_by_id[ $id ]['type'] ?? '' ) === 'ending' ) { $has_ending = true; break; }
        if ( ! $has_ending ) $report( 'ending_missing', 'flow.nodes', 'گراف باید دست‌کم یک گرهٔ ending داشته باشد.' );

        $reachable = [];
        if ( self::valid_id( $start_id ) && array_key_exists( $start_id, $node_by_id ) ) {
            $queue = [ $start_id ];
            $reachable[ $start_id ] = true;
            for ( $q = 0; $q < count( $queue ); $q++ ) {
                $current = $queue[ $q ];
                foreach ( $outgoing[ $current ] ?? [] as $edge ) {
                    if ( array_key_exists( $edge['to'], $node_by_id ) && ! isset( $reachable[ $edge['to'] ] ) ) {
                        $reachable[ $edge['to'] ] = true;
                        $queue[] = $edge['to'];
                    }
                }
            }
        }
        foreach ( $node_ids as $id ) if ( ! isset( $reachable[ $id ] ) ) $report( 'unreachable_node', 'flow.nodes[' . $id . ']', 'این گره از گرهٔ شروع قابل‌دسترسی نیست.' );

        $colors = [];
        $has_cycle = false;
        foreach ( $node_ids as $root_id ) {
            if ( $has_cycle ) break;
            if ( isset( $colors[ $root_id ] ) ) continue;
            $colors[ $root_id ] = 1;
            $path_stack = [ $root_id ];
            $dfs_stack = [ [ 'id' => $root_id, 'next' => 0 ] ];
            while ( $dfs_stack && ! $has_cycle ) {
                $frame_index = count( $dfs_stack ) - 1;
                $id = $dfs_stack[ $frame_index ]['id'];
                $edges = $outgoing[ $id ] ?? [];
                if ( $dfs_stack[ $frame_index ]['next'] >= count( $edges ) ) {
                    array_pop( $dfs_stack );
                    array_pop( $path_stack );
                    $colors[ $id ] = 2;
                    continue;
                }
                $edge_index = $dfs_stack[ $frame_index ]['next'];
                $dfs_stack[ $frame_index ]['next']++;
                $target = $edges[ $edge_index ]['to'];
                if ( ! array_key_exists( $target, $node_by_id ) ) continue;
                if ( ! isset( $colors[ $target ] ) ) {
                    $colors[ $target ] = 1;
                    $path_stack[] = $target;
                    $dfs_stack[] = [ 'id' => $target, 'next' => 0 ];
                } elseif ( $colors[ $target ] === 1 ) {
                    $has_cycle = true;
                    $offset = array_search( $target, $path_stack, true );
                    $cycle = array_slice( $path_stack, $offset === false ? 0 : $offset );
                    $cycle[] = $target;
                    $has_cycle = true;
                    $report( 'cycle_detected', 'flow.nodes[' . $id . ']', 'چرخهٔ داستانی در مسیر ' . implode( ' → ', $cycle ) . ' دیده شد؛ نسخهٔ 1.2 چرخه را نمی‌پذیرد.' );
                }
            }
        }

        foreach ( $node_ids as $id ) {
            $node = $node_by_id[ $id ];
            if ( ( $node['type'] ?? '' ) !== 'ending' && count( $outgoing[ $id ] ?? [] ) === 0 ) {
                $report( 'dead_end', 'flow.nodes[' . $id . ']', 'این گره پایان نیست و هیچ مسیر خروجی ندارد.' );
            }
        }

        if ( ! $has_cycle && self::valid_id( $start_id ) && array_key_exists( $start_id, $node_by_id ) ) {
            // Reverse fixed-point: a non-ending node is safe only after every
            // outgoing edge has reached a node already known to terminate.
            // This is iterative, O(V+E), and uses no PHP recursion stack.
            $remaining = [];
            $terminates = [];
            $queue = [];
            foreach ( $node_ids as $id ) {
                if ( ( $node_by_id[ $id ]['type'] ?? '' ) === 'ending' ) {
                    $terminates[ $id ] = true;
                    $queue[] = $id;
                } else {
                    $remaining[ $id ] = count( $outgoing[ $id ] ?? [] );
                }
            }
            for ( $q = 0; $q < count( $queue ); $q++ ) {
                $safe_target = $queue[ $q ];
                foreach ( $incoming[ $safe_target ] ?? [] as $parent_id ) {
                    if ( isset( $terminates[ $parent_id ] ) || ! array_key_exists( $parent_id, $remaining ) ) continue;
                    $remaining[ $parent_id ]--;
                    if ( $remaining[ $parent_id ] === 0 ) {
                        $terminates[ $parent_id ] = true;
                        $queue[] = $parent_id;
                    }
                }
            }
            if ( ! isset( $terminates[ $start_id ] ) ) {
                $report( 'non_terminating_path', 'flow.start_node_id', 'دست‌کم یک مسیر از شروع به پایان معتبر نمی‌رسد؛ مسیرهای choice و route پیش‌فرض را هم بررسی کن.' );
            }
        }

        return [
            'valid' => count( $issues ) === 0,
            'issues' => $issues,
            'nodeCount' => count( $node_ids ),
            'edgeCount' => $edge_count,
        ];
    }
}
