<?php
/**
 * STP_Content_Revisions — نسخه‌گذاری و چرخهٔ بازبینی محتوای lesson.
 * این سرویس از progress دانش‌آموز جداست و فقط وضعیت انتشار محتوا را مدیریت می‌کند.
 */
defined( 'ABSPATH' ) || exit;

class STP_Content_Revisions {

    private const TABLE = 'stp_lesson_revisions';
    private const SEEDED_OPTION = 'stp_revisions_seeded_v1';

    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    /** ساخت revision جدید از payload فعلی lesson. */
    public static function create_revision( int $lesson_id, array $overrides = [], string $state = 'draft', int $supersedes_id = 0 ) {
        global $wpdb;
        if ( $lesson_id < 1 || ! in_array( $state, [ 'draft', 'pending', 'approved', 'rejected', 'needs_edit', 'needs_reapproval', 'superseded' ], true ) ) {
            return new WP_Error( 'invalid_revision', 'اطلاعات revision نامعتبر است.' );
        }

        $lesson = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_lessons WHERE id = %d", $lesson_id
        ) );
        if ( ! $lesson ) return new WP_Error( 'lesson_not_found', 'درس پیدا نشد.' );

        $revision_no = (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COALESCE(MAX(revision_no),0) FROM ' . self::table() . ' WHERE lesson_id = %d', $lesson_id
        ) ) + 1;

        $content_html = array_key_exists( 'content_html', $overrides ) ? (string) $overrides['content_html'] : (string) ( $lesson->content_html ?? '' );
        $game_config  = array_key_exists( 'game_config', $overrides ) ? (string) $overrides['game_config'] : (string) ( $lesson->game_config ?? '' );
        $dimensions   = array_key_exists( 'dimensions', $overrides ) ? (string) $overrides['dimensions'] : (string) ( $lesson->dimensions ?? '' );
        $plan         = self::lesson_plan_payload( $lesson_id );
        $component_payload = array_key_exists( 'component_payload', $overrides )
            ? (string) $overrides['component_payload']
            : wp_json_encode( self::component_snapshot( $lesson_id ), JSON_UNESCAPED_UNICODE );
        $canonical = wp_json_encode( [ $content_html, $game_config, $dimensions, $component_payload ], JSON_UNESCAPED_UNICODE );

        $ok = $wpdb->insert( self::table(), [
            'lesson_id'         => $lesson_id,
            'revision_no'       => $revision_no,
            'state'             => $state,
            'content_html'      => $content_html,
            'game_config'       => $game_config,
            'dimensions'        => $dimensions,
            'component_payload' => $component_payload,
            'content_hash'      => hash( 'sha256', (string) $canonical ),
            'created_by'        => get_current_user_id(),
            'reviewed_by'       => $state === 'approved' ? get_current_user_id() : 0,
            'review_note'       => sanitize_textarea_field( $overrides['review_note'] ?? '' ),
            'created_at'        => current_time( 'mysql' ),
            'reviewed_at'       => $state === 'approved' ? current_time( 'mysql' ) : null,
            'supersedes_id'     => $supersedes_id,
        ] );

        if ( $ok && class_exists('STP_Cache') ) STP_Cache::forget_lesson( $lesson_id );
        return $ok ? (int) $wpdb->insert_id : new WP_Error( 'revision_insert_failed', 'ساخت revision ناموفق بود.' );
    }

    /** ذخیرهٔ طرح درس از یک مسیر مرکزی و ثبت snapshot پس از mutation. */
    public static function save_lesson_plan( int $lesson_id, array $data ): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'stp_lesson_plans';
        $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE lesson_id=%d", $lesson_id ) );
        $save = [ 'updated_at' => current_time( 'mysql' ), 'created_by' => get_current_user_id() ];
        foreach ( [ 'learner_profile','goals','expected_output','emotional_map','probable_questions',
            'understanding_signals','real_world_bridge','between_session_task','approval_criteria',
            'prev_lesson_link','next_lesson_link','mother_ayah','ayah_reference','hadith_source','hadith_grade','moral_traps' ] as $field ) {
            if ( array_key_exists( $field, $data ) ) $save[ $field ] = is_string( $data[ $field ] ) ? wp_kses_post( $data[ $field ] ) : '';
        }
        $ok = $existing
            ? (bool) $wpdb->update( $table, $save, [ 'id' => $existing ] )
            : (bool) $wpdb->insert( $table, array_merge( [ 'lesson_id' => $lesson_id ], $save ) );
        if ( ! $ok && $existing ) return true; // no-op update is still a successful save
        if ( ! $ok ) return false;
        self::flag_edited( $lesson_id, 'lesson_plan_saved' );
        return true;
    }

    /** ارسال revision فعلی برای بازبینی، بدون تغییر progress. */
    public static function submit_for_review( int $lesson_id, string $note = '' ): bool {
        global $wpdb;
        $revision = self::get_active_revision( $lesson_id );
        if ( $revision && in_array( $revision->state, [ 'pending', 'needs_edit', 'needs_reapproval' ], true ) ) {
            return true;
        }
        $new_id = self::create_revision( $lesson_id, [ 'review_note' => $note ], 'pending', $revision ? (int) $revision->id : 0 );
        if ( is_wp_error( $new_id ) ) return false;
        return (bool) $wpdb->update( $wpdb->prefix . 'stp_lessons', [
            'validation_status' => 'pending',
            'validator_note'    => sanitize_textarea_field( $note ),
        ], [ 'id' => $lesson_id ] );
    }

    /** تصمیم ناظر روی revision محتوا. */
    public static function transition( int $revision_id, string $decision, string $note = '' ): bool {
        global $wpdb;
        $map = [ 'approve' => 'approved', 'reject' => 'rejected', 'needs_edit' => 'needs_edit' ];
        if ( ! isset( $map[ $decision ] ) ) return false;
        $revision = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', $revision_id ) );
        if ( ! $revision ) return false;
        if ( ! in_array( (string) $revision->state, [ 'pending', 'needs_reapproval' ], true ) ) return false;
        $next = $map[ $decision ];
        if ( in_array( $decision, [ 'reject', 'needs_edit' ], true ) && trim( $note ) === '' ) return false;
        $ok = (bool) $wpdb->query( $wpdb->prepare(
            "UPDATE " . self::table() . "
             SET state=%s, reviewed_by=%d, review_note=%s, reviewed_at=%s
             WHERE id=%d AND state IN ('pending','needs_reapproval')",
            $next, get_current_user_id(), sanitize_textarea_field( $note ), current_time( 'mysql' ), $revision_id
        ) );
        if ( ! $ok ) return false;

        if ( 'approved' === $next ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE " . self::table() . " SET state='superseded' WHERE lesson_id=%d AND state='approved' AND id<>%d",
                (int) $revision->lesson_id, $revision_id
            ) );
        }
        $lesson_ok = (bool) $wpdb->update( $wpdb->prefix . 'stp_lessons', [
            'validation_status' => $next,
            'validator_note'    => sanitize_textarea_field( $note ),
            'validated_by'      => get_current_user_id(),
            'validated_at'      => current_time( 'mysql' ),
        ], [ 'id' => (int) $revision->lesson_id ] );
        if ( $lesson_ok && class_exists('STP_Cache') ) STP_Cache::forget_lesson( (int)$revision->lesson_id );
        return $lesson_ok;
    }

    /** snapshot approved قبلی را حفظ و lesson را برای بازبینی علامت‌گذاری می‌کند. */
    public static function flag_edited( int $lesson_id, string $source = 'lesson_edited' ): void {
        global $wpdb;
        if ( $lesson_id < 1 ) return;
        $lesson = $wpdb->get_row( $wpdb->prepare(
            "SELECT validation_status FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id
        ) );
        if ( ! $lesson || 'approved' !== $lesson->validation_status ) return;
        $approved = self::get_approved_revision( $lesson_id );
        if ( $approved ) {
            // نسخهٔ approved قبلی تا تأیید نسخهٔ جدید فعال باقی می‌ماند.
            self::create_revision( $lesson_id, [ 'review_note' => $source ], 'pending', (int) $approved->id );
        }
        $wpdb->update( $wpdb->prefix . 'stp_lessons', [
            'validation_status' => 'pending',
            'validator_note'    => 'محتوا پس از تأیید تغییر کرده و نیازمند بازبینی مجدد است.',
        ], [ 'id' => $lesson_id ] );
    }

    public static function get_active_revision( int $lesson_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::table() . " WHERE lesson_id=%d AND state IN ('pending','approved','needs_edit','rejected') ORDER BY revision_no DESC LIMIT 1", $lesson_id
        ) );
    }

    public static function get_approved_revision( int $lesson_id ) {
        global $wpdb;
        $key = STP_Cache::key('approved_revision', $lesson_id); $found = false; $cached = STP_Cache::get($key, $found);
        if ( $found ) return $cached;
        $value = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::table() . " WHERE lesson_id=%d AND state='approved' ORDER BY revision_no DESC LIMIT 1", $lesson_id
        ) );
        STP_Cache::set($key, $value, 180); return $value;
    }

    public static function get_revision( int $revision_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', $revision_id ) );
    }

    public static function list_revisions( int $lesson_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE lesson_id=%d ORDER BY revision_no DESC', $lesson_id ) ) ?: [];
    }

    public static function compare( int $left_id, int $right_id ): array {
        $left = self::get_revision( $left_id ); $right = self::get_revision( $right_id );
        if ( ! $left || ! $right || (int)$left->lesson_id !== (int)$right->lesson_id ) return [];
        $out = [];
        foreach ( [ 'content_html', 'game_config', 'dimensions', 'component_payload' ] as $field ) {
            $out[ $field ] = [ 'left' => (string)$left->$field, 'right' => (string)$right->$field, 'changed' => (string)$left->$field !== (string)$right->$field ];
        }
        return [ 'left' => $left, 'right' => $right, 'fields' => $out ];
    }

    /** بازگردانی immutable: از payload نسخهٔ هدف، نسخهٔ approved جدید می‌سازد. */
    public static function rollback( int $target_revision_id, string $note = '' ) {
        global $wpdb;
        $target = self::get_revision( $target_revision_id );
        if ( ! $target || ! in_array( $target->state, [ 'approved', 'superseded' ], true ) ) return new WP_Error( 'invalid_rollback_target', 'نسخهٔ هدف برای rollback معتبر نیست.' );
        $current = self::get_approved_revision( (int)$target->lesson_id );
        $new_id = self::create_revision( (int)$target->lesson_id, [
            'content_html' => $target->content_html, 'game_config' => $target->game_config,
            'dimensions' => $target->dimensions, 'component_payload' => $target->component_payload,
            'review_note' => $note ?: 'rollback_to_revision_' . (int)$target->revision_no,
        ], 'approved', $current ? (int)$current->id : (int)$target->id );
        if ( is_wp_error( $new_id ) ) return $new_id;
        $wpdb->query( $wpdb->prepare( "UPDATE " . self::table() . " SET state='superseded' WHERE lesson_id=%d AND id<>%d AND state='approved'", (int)$target->lesson_id, (int)$new_id ) );
        $wpdb->update( $wpdb->prefix . 'stp_lessons', [ 'validation_status'=>'approved', 'validator_note'=>sanitize_textarea_field($note ?: 'rollback انجام شد'), 'validated_by'=>get_current_user_id(), 'validated_at'=>current_time('mysql') ], [ 'id'=>(int)$target->lesson_id ] );
        if ( class_exists('STP_Observability') ) STP_Observability::log( 'revision_rollback', [ 'object_type'=>'lesson', 'object_id'=>(int)$target->lesson_id, 'target_revision_id'=>(int)$target->id, 'new_revision_id'=>(int)$new_id ] );
        return (int)$new_id;
    }

    public static function get_approved_components( int $lesson_id ): array {
        $key = STP_Cache::key('approved_components', $lesson_id); $found = false; $cached = STP_Cache::get($key, $found);
        if ( $found ) return is_array($cached) ? $cached : [];
        $revision = self::get_approved_revision( $lesson_id );
        if ( ! $revision ) { STP_Cache::set($key, [], 180); return []; }
        $payload = json_decode( (string) $revision->component_payload, true );
        $payload = is_array( $payload ) ? $payload : []; STP_Cache::set($key, $payload, 180); return $payload;
    }

    public static function public_component_rows( int $lesson_id, string $component ): array {
        $payload = self::get_approved_components( $lesson_id );
        $rows = $payload[ $component ] ?? [];
        return is_array( $rows ) ? array_map( static function( $row ) { return (object) $row; }, $rows ) : [];
    }

    public static function component_snapshot( int $lesson_id ): array {
        global $wpdb;
        return [
            'schema' => 1,
            'lesson_plan' => self::lesson_plan_payload( $lesson_id ),
            'clues' => $wpdb->get_results( $wpdb->prepare(
                "SELECT id,clue_order,clue_text,clue_type,is_active FROM {$wpdb->prefix}stp_lesson_clues WHERE lesson_id=%d ORDER BY clue_order ASC", $lesson_id
            ), ARRAY_A ) ?: [],
            'challenges' => $wpdb->get_results( $wpdb->prepare(
                "SELECT id,title,description,challenge_type,real_world,is_active FROM {$wpdb->prefix}stp_challenges WHERE lesson_id=%d ORDER BY id ASC", $lesson_id
            ), ARRAY_A ) ?: [],
            'open_questions' => $wpdb->get_results( $wpdb->prepare(
                "SELECT id,question,question_type,hint,is_active FROM {$wpdb->prefix}stp_open_questions WHERE lesson_id=%d ORDER BY id ASC", $lesson_id
            ), ARRAY_A ) ?: [],
        ];
    }

    public static function save_component_revision( int $lesson_id, string $source = 'component_edited' ): bool {
        global $wpdb;
        if ( $lesson_id < 1 ) return false;
        $lesson = $wpdb->get_row( $wpdb->prepare( "SELECT validation_status FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ) );
        if ( ! $lesson ) return false;
        $approved = self::get_approved_revision( $lesson_id );
        $state = ( $approved && 'approved' === $lesson->validation_status ) ? 'pending' : 'draft';
        $id = self::create_revision( $lesson_id, [
            'component_payload' => wp_json_encode( self::component_snapshot( $lesson_id ), JSON_UNESCAPED_UNICODE ),
            'review_note' => $source,
        ], $state, $approved ? (int) $approved->id : 0 );
        if ( is_wp_error( $id ) ) return false;
        if ( 'pending' === $state ) {
            $wpdb->update( $wpdb->prefix . 'stp_lessons', [ 'validation_status' => 'pending', 'validator_note' => 'componentهای درس پس از تأیید ویرایش شده‌اند.' ], [ 'id' => $lesson_id ] );
        }
        return true;
    }

    /** ذخیرهٔ snapshot موتور درس تعاملی؛ هرگز content_html/game_config را مستقیم در lesson نمی‌نویسد. */
    public static function save_lesson_engine_revision( int $lesson_id, string $content_html, string $game_config, string $source = 'lesson_engine_saved' ): bool {
        global $wpdb;
        if ( $lesson_id < 1 ) return false;
        $lesson = $wpdb->get_row( $wpdb->prepare(
            "SELECT validation_status, dimensions FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id
        ) );
        if ( ! $lesson ) return false;
        $approved = self::get_approved_revision( $lesson_id );
        $state = ( $approved && 'approved' === $lesson->validation_status ) ? 'pending' : 'draft';
        $id = self::create_revision( $lesson_id, [
            'content_html' => $content_html,
            'game_config'  => $game_config,
            'dimensions'   => (string) ( $lesson->dimensions ?? '' ),
            'review_note'  => $source,
        ], $state, $approved ? (int) $approved->id : 0 );
        if ( is_wp_error( $id ) ) return false;
        if ( 'pending' === $state ) {
            $wpdb->update( $wpdb->prefix . 'stp_lessons', [
                'validation_status' => 'pending',
                'validator_note'    => 'محتوای موتور درس پس از تأیید ویرایش شده و نیازمند بازبینی است.',
            ], [ 'id' => $lesson_id ] );
        }
        if ( class_exists('STP_Observability') ) STP_Observability::log( 'lesson_engine_revision_saved', [ 'lesson_id' => $lesson_id, 'revision_id' => (int) $id, 'state' => $state ] );
        return true;
    }

    public static function backfill_component_payload(): void {
        if ( get_option( 'stp_components_backfilled_v1' ) === STP_VERSION ) return;
        global $wpdb;
        $rows = $wpdb->get_results( "SELECT id,lesson_id,content_html,game_config,dimensions,component_payload FROM " . self::table() . " WHERE state='approved' ORDER BY lesson_id ASC, revision_no DESC" ) ?: [];
        $seen = [];
        foreach ( $rows as $row ) {
            if ( isset( $seen[ (int) $row->lesson_id ] ) ) continue;
            $seen[ (int) $row->lesson_id ] = true;
            $payload = wp_json_encode( self::component_snapshot( (int) $row->lesson_id ), JSON_UNESCAPED_UNICODE );
            if ( false !== strpos( (string) $row->component_payload, '"schema":1' ) ) {
                continue;
            }
            $new_id = self::create_revision( (int) $row->lesson_id, [
                'content_html' => $row->content_html, 'game_config' => $row->game_config,
                'dimensions' => $row->dimensions, 'component_payload' => $payload,
                'review_note' => 'c2_component_backfill',
            ], 'approved', (int) $row->id );
            if ( ! is_wp_error( $new_id ) ) $wpdb->update( self::table(), [ 'state' => 'superseded' ], [ 'id' => (int) $row->id ] );
        }
        update_option( 'stp_components_backfilled_v1', STP_VERSION );
    }

    /**
     * محتوای قابل‌نمایش را بر اساس context برمی‌گرداند.
     * Public Reader هرگز pending را نمی‌خواند؛ preview ناظر می‌تواند pending را ببیند.
     */
    public static function get_reader_content( int $lesson_id, bool $allow_pending = false ): string {
        global $wpdb;
        if ( ! $allow_pending && class_exists( 'STP_Access_Policy' ) && ! STP_Access_Policy::is_lesson_publishable( $lesson_id ) ) return '';
        $revision = $allow_pending ? self::get_active_revision( $lesson_id ) : self::get_approved_revision( $lesson_id );
        if ( $revision && trim( (string) $revision->content_html ) !== '' ) {
            return (string) $revision->content_html;
        }
        // اگر migration برای این lesson revision ساخته، نبودن approved باید محتوای public را ببندد.
        $revision_count = (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE lesson_id=%d', $lesson_id
        ) );
        if ( $revision_count > 0 ) return '';
        // fallback فقط برای دادهٔ legacy که هنوز migration نشده است؛ pending به‌صورت ضمنی public نمی‌شود.
        return (string) $wpdb->get_var( $wpdb->prepare(
            "SELECT content_html FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id
        ) );
    }

    /** ساخت revision اولیه از محتوای legacy؛ در هر اجرا فقط lessonهای فاقد revision را تکمیل می‌کند. */
    public static function migrate_existing(): void {
        global $wpdb;
        $lessons = $wpdb->get_results( "SELECT id, validation_status FROM {$wpdb->prefix}stp_lessons" ) ?: [];
        foreach ( $lessons as $lesson ) {
            $exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE lesson_id=%d', $lesson->id ) );
            if ( $exists ) continue;
            $state = 'approved' === $lesson->validation_status ? 'approved' : 'draft';
            self::create_revision( (int) $lesson->id, [], $state );
        }
        update_option( self::SEEDED_OPTION, STP_VERSION );
    }

    private static function lesson_plan_payload( int $lesson_id ): array {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}stp_lesson_plans WHERE lesson_id=%d", $lesson_id ), ARRAY_A );
        return is_array( $row ) ? $row : [];
    }
}
