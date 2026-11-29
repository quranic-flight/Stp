<?php
/**
 * STP_Reflection_Public — نمایش سرنخ‌ها در فرانت و ارسال پاسخ
 * شورت‌کد: [stp_lesson_clues lesson_id="X"]
 */
defined( 'ABSPATH' ) || exit;

class STP_Reflection_Public {

    public static function init(): void {
        add_shortcode( 'stp_lesson_clues',  [ __CLASS__, 'render_clues' ] );
        add_shortcode( 'stp_report_card',   [ __CLASS__, 'render_report_card' ] );
        add_action( 'wp_ajax_stp_submit_reflection',       [ __CLASS__, 'ajax_submit' ] );
        add_action( 'wp_ajax_stp_upload_reflection_media', [ __CLASS__, 'ajax_upload_media' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
    }

    public static function enqueue(): void {
        if ( ! is_singular() ) return;
        global $post;
        $has_clues  = has_shortcode( $post->post_content ?? '', 'stp_lesson_clues' );
        $has_report = has_shortcode( $post->post_content ?? '', 'stp_report_card' );
        // اپ نقش‌محور شورت‌کدها را داخل play_screen می‌سازد، نه در post_content.
        $app_view    = sanitize_key( $_GET['stp_view'] ?? '' );
        $has_dynamic = in_array( $app_view, [ 'play', 'report_card' ], true );
        if ( ! $has_clues && ! $has_report && ! $has_dynamic ) return;

        wp_enqueue_style(
            'stp-reflection',
            STP_URL . 'public/css/stp-reflection.css',
            ['stp-base'], STP_VERSION
        );
        wp_enqueue_script(
            'stp-reflection',
            STP_URL . 'public/js/stp-reflection.js',
            [ 'jquery' ], STP_VERSION, true
        );
        wp_localize_script( 'stp-reflection', 'stpReflection', [
            'ajaxUrl'    => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('stp_reflection_submit'),
            'maxFileMB'  => 25,
            'strings'    => [
                'sending'    => 'در حال ارسال...',
                'sent'       => '✓ پاسخ ثبت شد',
                'uploading'  => 'در حال آپلود...',
                'uploaded'   => '✓ فایل آپلود شد',
                'error'      => 'خطا — دوباره امتحان کنید',
                'textOrMedia'=> 'لطفاً متن بنویسید یا یک فایل آپلود کنید.',
            ],
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // شورت‌کد سرنخ‌های درس
    // ────────────────────────────────────────────────────────────────

    public static function render_clues( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<p class="stp-login-notice">برای مشاهده سرنخ‌ها ابتدا وارد شوید.</p>';
        }

        $atts      = shortcode_atts( [ 'lesson_id' => 0 ], $atts );
        $lesson_id = intval( $atts['lesson_id'] );
        $student   = wp_get_current_user();

        $clues = class_exists('STP_Content_Revisions') ? STP_Content_Revisions::public_component_rows( $lesson_id, 'clues' ) : [];
        if ( empty( $clues ) ) return '';

        /* پاسخ‌های قبلی این دانش‌آموز */
        $prev_map = [];
        $prev     = STP_Reflection_DB::get_student_reflections( $student->ID, $lesson_id );
        foreach ( $prev as $p ) {
            $prev_map[ $p->clue_id ] = $p;
        }

        /* پاسخ‌های flagged کلاس — برای نشان دادن به همه */
        $flagged = self::get_flagged_for_lesson( $lesson_id, $student->ID );

        ob_start();
        ?>
        <div class="stp-clues-wrap" dir="rtl" data-lesson="<?php echo $lesson_id; ?>">

            <div class="stp-clues-intro">
                <span class="stp-clues-icon">💭</span>
                <p>پس از مطالعه درس، به این سرنخ‌ها فکر کن و پاسخت را بنویس یا ضبط کن.
                   هیچ جواب درستی وجود ندارد — فقط فکرهای تو ارزشمند است.</p>
            </div>

            <?php foreach ( $clues as $clue ) :
                $answered = isset( $prev_map[ $clue->id ] );
                $prev_r   = $prev_map[ $clue->id ] ?? null;
            ?>
                <div class="stp-clue-card <?php echo $answered ? 'stp-clue--answered' : ''; ?>"
                     id="stp-clue-<?php echo $clue->id; ?>">

                    <!-- سرنخ -->
                    <div class="stp-clue-question">
                        <span class="stp-clue-type-badge">
                            <?php echo self::clue_type_label( $clue->clue_type ); ?>
                        </span>
                        <p class="stp-clue-text"><?php echo esc_html( $clue->clue_text ); ?></p>
                    </div>

                    <!-- فرم پاسخ -->
                    <div class="stp-clue-form">
                        <?php if ( $answered && $prev_r ) : ?>
                            <!-- پاسخ قبلی -->
                            <div class="stp-prev-answer">
                                <?php if ( $prev_r->response ) : ?>
                                    <p class="stp-prev-text"><?php echo esc_html( $prev_r->response ); ?></p>
                                <?php endif; ?>
                                <?php if ( $prev_r->media_url ) : ?>
                                    <?php echo self::render_media( $prev_r->media_url, $prev_r->media_type ); ?>
                                <?php endif; ?>
                                <?php if ( $prev_r->best_q ) : ?>
                                    <div class="stp-best-q-badge">⭐ مربی این را بهترین سوال جلسه انتخاب کرد!</div>
                                <?php endif; ?>
                                <button class="stp-edit-answer-btn" data-clue="<?php echo $clue->id; ?>">
                                    ✏️ ویرایش پاسخ
                                </button>
                            </div>
                            <!-- فرم ویرایش (مخفی) -->
                            <div class="stp-edit-form" style="display:none">
                                <?php self::render_answer_form( $clue, $lesson_id, $prev_r ); ?>
                            </div>
                        <?php else : ?>
                            <!-- فرم اول‌بار -->
                            <?php self::render_answer_form( $clue, $lesson_id, null ); ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- پاسخ‌های برجسته کلاس -->
            <?php if ( ! empty( $flagged ) ) : ?>
                <div class="stp-flagged-section">
                    <h4>💬 از کلاس شما</h4>
                    <p class="stp-flagged-note">پاسخ‌هایی که مربی برجسته کرده (بدون نام)</p>
                    <?php foreach ( $flagged as $f ) : ?>
                        <div class="stp-flagged-card">
                            <p><?php echo esc_html( $f->response ); ?></p>
                            <?php if ( $f->media_url ) : ?>
                                <?php echo self::render_media( $f->media_url, $f->media_type ); ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
        <?php
        return ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // فرم پاسخ
    // ────────────────────────────────────────────────────────────────

    private static function render_answer_form( object $clue, int $lesson_id, ?object $prev ): void {
        ?>
        <div class="stp-answer-form" data-clue="<?php echo $clue->id; ?>" data-lesson="<?php echo $lesson_id; ?>">

            <!-- متن -->
            <label class="stp-sr-only" for="stp-answer-<?php echo (int) $clue->id; ?>">پاسخ شما</label>
            <textarea id="stp-answer-<?php echo (int) $clue->id; ?>" class="stp-answer-text" rows="4"
                      aria-describedby="stp-status-<?php echo (int) $clue->id; ?>"
                      placeholder="فکرت را اینجا بنویس..."><?php
                echo esc_textarea( $prev->response ?? '' );
            ?></textarea>

            <!-- ضبط یا آپلود -->
            <div class="stp-media-row">
                <button type="button" class="stp-record-btn" title="ضبط صدا">
                    🎙️ ضبط صدا
                </button>
                <label class="stp-upload-label" for="stp-file-<?php echo (int) $clue->id; ?>" title="آپلود فایل">
                    📎 آپلود
                    <input id="stp-file-<?php echo (int) $clue->id; ?>" type="file" class="stp-file-input stp-sr-only"
                           aria-label="انتخاب فایل برای پاسخ" accept="image/*,audio/*,video/*">
                </label>
                <div class="stp-media-preview"></div>
            </div>

            <!-- ارسال -->
            <button type="button" class="stp-submit-btn">
                ارسال پاسخ →
            </button>
            <div id="stp-status-<?php echo (int) $clue->id; ?>" class="stp-submit-status" role="status" aria-live="polite"></div>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // شورت‌کد کارنامه دانش‌آموز (نسخه عمومی)
    // ────────────────────────────────────────────────────────────────

    public static function render_report_card( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<p class="stp-login-notice">برای مشاهده کارنامه ابتدا وارد شوید.</p>';
        }

        $student_id = get_current_user_id();
        $report     = STP_Reflection_DB::get_report_card( $student_id );
        $summary    = $report['summary'];
        $events     = $report['events'];

        /* نگاشت رویداد به فارسی */
        $labels = [
            'lesson_approved'       => [ 'icon' => '🌿', 'text' => 'درس تأیید شد' ],
            'reflection_submitted'  => [ 'icon' => '💭', 'text' => 'به سرنخ پاسخ دادی' ],
            'best_question_awarded' => [ 'icon' => '⭐', 'text' => 'بهترین سوال جلسه شدی' ],
            'real_growth_confirmed' => [ 'icon' => '🌱', 'text' => 'رشد واقعی تأیید شد' ],
            'session_attended'      => [ 'icon' => '🎤', 'text' => 'در نشست شرکت کردی' ],
            'creative_submitted'    => [ 'icon' => '🎨', 'text' => 'چالش خلاق فرستادی' ],
        ];

        ob_start();
        ?>
        <div class="stp-report-wrap" dir="rtl">

            <!-- کارت‌های خلاصه -->
            <div class="stp-report-stats">
                <?php
                $cards = [
                    [ 'v' => $summary->total_score,      'l' => 'امتیاز کل',   'color' => '#1b5e20' ],
                    [ 'v' => $summary->lessons_done,     'l' => 'درس کامل',    'color' => '#0d47a1' ],
                    [ 'v' => $summary->reflections,      'l' => 'پاسخ سرنخ',  'color' => '#4527a0' ],
                    [ 'v' => $summary->best_questions,   'l' => 'بهترین سوال','color' => '#e65100' ],
                    [ 'v' => $summary->real_growth,      'l' => 'رشد واقعی',  'color' => '#1b5e20' ],
                ];
                foreach ( $cards as $c ) : ?>
                    <div class="stp-stat-card">
                        <div class="stp-stat-num" style="color:<?php echo $c['color']; ?>">
                            <?php echo intval($c['v']); ?>
                        </div>
                        <div class="stp-stat-label"><?php echo $c['l']; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- تاریخچه -->
            <div class="stp-report-timeline">
                <?php if ( empty($events) ) : ?>
                    <p class="stp-empty">هنوز فعالیتی ثبت نشده — اولین درسنامه را شروع کن!</p>
                <?php else : foreach ( $events as $event ) :
                    $meta = $labels[ $event->event_type ] ?? [ 'icon' => '•', 'text' => '' ];
                    if ( ! $meta['text'] ) continue;
                    ?>
                    <div class="stp-timeline-item">
                        <span class="stp-tl-icon"><?php echo $meta['icon']; ?></span>
                        <div class="stp-tl-body">
                            <span class="stp-tl-text"><?php echo $meta['text']; ?></span>
                            <?php if ( $event->lesson_title ) : ?>
                                <span class="stp-tl-lesson"> — <?php echo esc_html($event->lesson_title); ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="stp-tl-date">
                            <?php echo date_i18n('j F', strtotime($event->created_at)); ?>
                        </span>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX — ارسال پاسخ
    // ────────────────────────────────────────────────────────────────

    public static function ajax_submit(): void {
        check_ajax_referer('stp_reflection_submit','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید');

        $clue_id   = intval( $_POST['clue_id'] );
        $lesson_id = intval( $_POST['lesson_id'] );
        $response  = sanitize_textarea_field( $_POST['response'] ?? '' );
        $media_url = esc_url_raw( $_POST['media_url'] ?? '' );
        $media_type= sanitize_text_field( $_POST['media_type'] ?? '' );

        if ( ! $response && ! $media_url ) {
            wp_send_json_error( 'متن یا فایل الزامی است' );
        }

        $id = STP_Reflection_DB::save_reflection( [
            'clue_id'    => $clue_id,
            'lesson_id'  => $lesson_id,
            'student_id' => get_current_user_id(),
            'response'   => $response,
            'media_url'  => $media_url,
            'media_type' => $media_type,
        ] );

        $id
            ? wp_send_json_success( [ 'id' => $id ] )
            : wp_send_json_error( 'خطا در ذخیره' );
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX — آپلود رسانه
    // ────────────────────────────────────────────────────────────────

    public static function ajax_upload_media(): void {
        check_ajax_referer('stp_reflection_submit','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید');

        if ( empty( $_FILES['file'] ) ) wp_send_json_error('فایل ارسال نشده');

        $file      = $_FILES['file'];
        $max_bytes = 25 * MB_IN_BYTES;

        if ( $file['size'] > $max_bytes ) {
            wp_send_json_error('حجم فایل بیشتر از ۲۵ مگابایت است');
        }

        $allowed_mime = [
            'image/jpeg','image/png','image/webp','image/gif',
            'audio/mpeg','audio/ogg','audio/wav','audio/webm',
            'video/mp4','video/webm',
        ];

        /* اقدام ۶: Fallback برای سرورهایی که fileinfo ندارند */
        $mime = '';
        if ( function_exists('finfo_open') ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime  = finfo_file( $finfo, $file['tmp_name'] );
            finfo_close( $finfo );
        }
        if ( empty($mime) ) {
            $checked = wp_check_filetype( $file['name'] );
            $mime    = $checked['type'] ?? '';
        }
        if ( empty($mime) ) {
            wp_send_json_error('نوع فایل قابل تشخیص نیست');
        }

        if ( ! in_array( $mime, $allowed_mime, true ) ) {
            wp_send_json_error('نوع فایل مجاز نیست');
        }

        /* ذخیره در پوشه اختصاصی دانش‌آموز */
        $upload   = wp_upload_dir();
        $subdir   = '/stp-reflections/' . get_current_user_id() . '/' . date('Y-m') . '/';
        $dir      = $upload['basedir'] . $subdir;
        wp_mkdir_p( $dir );
        /* اقدام ۳: htaccess کامل — جلوگیری از اجرای PHP و نمایش فایل‌ها */
        $htaccess = "Options -Indexes\n"
                  . "<FilesMatch \"\\.(php|phtml|php5|php7|php8|cgi|pl|py|sh)\">\n"
                  . "Order Deny,Allow\n"
                  . "Deny from all\n"
                  . "</FilesMatch>";
        file_put_contents( $dir . '.htaccess', $htaccess );

        $filename = time() . '_' . sanitize_file_name( $file['name'] );
        move_uploaded_file( $file['tmp_name'], $dir . $filename );

        $url        = $upload['baseurl'] . $subdir . $filename;
        $media_type = strstr( $mime, 'image' ) ? 'image'
                    : ( strstr($mime,'audio') ? 'audio' : 'video' );

        wp_send_json_success( [ 'url' => $url, 'type' => $media_type ] );
    }

    // ── helpers ─────────────────────────────────────────────────────

    private static function clue_type_label( string $type ): string {
        switch ( $type ) {
            case 'scenario':
                return '🌐 سناریو تخیلی';
            case 'incomplete':
                return '✏️ جمله ناتمام';
            case 'why':
                return '❓ چرا؟';
            default: return '💭 سوال باز';
        }
    }

    private static function render_media( string $url, string $type ): string {
        switch ( $type ) {
            case 'audio':
                return '<audio controls src="' . esc_url($url) . '" class="stp-media-player"></audio>';
            case 'video':
                return '<video controls src="' . esc_url($url) . '" class="stp-media-player" style="max-height:200px"></video>';
            case 'image':
                return '<img src="' . esc_url($url) . '" class="stp-media-img" alt="">';
            default: return '';
        }
    }

    private static function get_flagged_for_lesson( int $lesson_id, int $exclude_student_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT response, media_url, media_type
             FROM {$wpdb->prefix}stp_reflections
             WHERE lesson_id = %d AND flagged = 1 AND student_id != %d
             ORDER BY RAND() LIMIT 5",
            $lesson_id, $exclude_student_id
        ) ) ?: [];
    }
}

add_action( 'init', [ 'STP_Reflection_Public', 'init' ] );
