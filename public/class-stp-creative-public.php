<?php
/**
 * STP_Creative_Public — فرانت‌اند لایه ۴
 *
 * شورت‌کدها:
 *   [stp_lesson_challenges lesson_id="X"]  — چالش‌های یک درس
 *   [stp_open_questions    lesson_id="X"]  — ذهن‌آزمای
 *   [stp_idea_bank         course_id="X"]  — بانک ایده کلاس
 *   [stp_monthly_winner]                   — برترین ایده ماه
 */
defined( 'ABSPATH' ) || exit;

class STP_Creative_Public {

    public static function init(): void {
        add_shortcode( 'stp_lesson_challenges', [ __CLASS__, 'render_challenges' ] );
        add_shortcode( 'stp_open_questions',    [ __CLASS__, 'render_open_questions' ] );
        add_shortcode( 'stp_idea_bank',         [ __CLASS__, 'render_idea_bank' ] );
        add_shortcode( 'stp_monthly_winner',    [ __CLASS__, 'render_monthly_winner' ] );

        add_action( 'wp_enqueue_scripts',                   [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_stp_submit_challenge',         [ __CLASS__, 'ajax_submit_challenge' ] );
        add_action( 'wp_ajax_stp_upload_challenge_media',   [ __CLASS__, 'ajax_upload_media' ] );
        add_action( 'wp_ajax_stp_submit_oq_response',       [ __CLASS__, 'ajax_submit_oq' ] );
        add_action( 'wp_ajax_stp_vote_idea',                [ __CLASS__, 'ajax_vote_idea' ] );
    }

    public static function enqueue(): void {
        if ( ! is_singular() ) return;
        global $post;
        $content = $post->post_content ?? '';
        $needs   = has_shortcode($content,'stp_lesson_challenges')
                || has_shortcode($content,'stp_open_questions')
                || has_shortcode($content,'stp_idea_bank')
                || has_shortcode($content,'stp_monthly_winner')
                || ( sanitize_key($_GET['stp_view'] ?? '') === 'play'
                     && intval($_GET['lesson'] ?? 0) > 0 );
        if ( ! $needs ) return;

        wp_enqueue_style(
            'stp-creative',
            STP_URL . 'public/css/stp-creative.css',
            ['stp-base'], STP_VERSION
        );
        wp_enqueue_script(
            'stp-creative',
            STP_URL . 'public/js/stp-creative.js',
            ['jquery'], STP_VERSION, true
        );
        wp_localize_script( 'stp-creative', 'stpCreative', [
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('stp_creative_public'),
            'maxFileMB' => 25,
            'strings'   => [
                'sending'      => 'در حال ارسال...',
                'sent'         => '✓ چالش ارسال شد! مربی آن را بررسی می‌کند.',
                'uploading'    => 'در حال آپلود...',
                'uploaded'     => '✓ فایل آپلود شد',
                'error'        => 'خطا — دوباره امتحان کنید',
                'voted'        => '❤️ رأی شما ثبت شد',
                'alreadyVoted' => 'قبلاً رأی داده‌اید',
                'ownIdea'      => 'نمی‌توانید به ایده خودتان رأی دهید',
                'oqSent'       => '✓ پاسخ شما ثبت شد — فقط مربی آن را می‌بیند',
            ],
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ۱. چالش‌های درس
    // ────────────────────────────────────────────────────────────────

    public static function render_challenges( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<p class="stp-cr-notice">برای دیدن چالش‌ها ابتدا وارد شوید.</p>';
        }

        $atts      = shortcode_atts(['lesson_id' => 0], $atts);
        $lesson_id = intval( $atts['lesson_id'] );
        $student   = wp_get_current_user();
        $challenges = class_exists('STP_Content_Revisions') ? STP_Content_Revisions::public_component_rows( $lesson_id, 'challenges' ) : [];

        if ( empty($challenges) ) return '';

        ob_start();
        ?>
        <div class="stp-challenges-wrap" dir="rtl">
            <div class="stp-cr-header">
                <span class="stp-cr-icon">✨</span>
                <div>
                    <h3 class="stp-cr-title">چالش‌های خلاق این درس</h3>
                    <p class="stp-cr-intro">
                        یکی از چالش‌های زیر را انجام بده. هر نوع پاسخی قابل قبول است —
                        متن، صدا، تصویر، یا حتی یک کار در دنیای واقعی.
                    </p>
                </div>
            </div>

            <?php foreach ( $challenges as $ch ) :
                $prev = STP_Creative_DB::get_student_submission( $ch->id, $student->ID );
                ?>
                <div class="stp-challenge-card <?php echo $prev ? 'stp-challenge--done' : ''; ?>"
                     id="stp-challenge-<?php echo $ch->id; ?>">

                    <!-- هدر چالش -->
                    <div class="stp-ch-head">
                        <span class="stp-ch-type-badge">
                            <?php echo self::type_badge( $ch->challenge_type, (bool)$ch->real_world ); ?>
                        </span>
                        <?php if ( $ch->real_world ) : ?>
                            <span class="stp-rw-badge">🌍 دنیای واقعی</span>
                        <?php endif; ?>
                    </div>

                    <h4 class="stp-ch-title"><?php echo esc_html( $ch->title ); ?></h4>

                    <?php if ( $ch->description ) : ?>
                        <p class="stp-ch-desc"><?php echo esc_html( $ch->description ); ?></p>
                    <?php endif; ?>

                    <?php if ( $prev ) : ?>
                        <!-- پاسخ قبلی -->
                        <div class="stp-ch-submitted">
                            <?php if ( $prev->content_text ) : ?>
                                <p class="stp-ch-prev-text">
                                    <?php echo esc_html( mb_substr(wp_strip_all_tags($prev->content_text), 0, 200) ); ?>
                                </p>
                            <?php endif; ?>
                            <?php if ( $prev->media_url ) : ?>
                                <?php echo self::render_media( $prev->media_url, $prev->media_type ); ?>
                            <?php endif; ?>

                            <div class="stp-ch-status-row">
                                <?php if ( $prev->status === 'approved' ) : ?>
                                    <span class="stp-badge stp-badge--green">✓ تأیید شد</span>
                                    <?php if ( $prev->special_badge ) : ?>
                                        <span class="stp-badge stp-badge--gold">✦ کشف ویژه</span>
                                    <?php endif; ?>
                                    <?php if ( $prev->in_idea_bank ) : ?>
                                        <span class="stp-badge stp-badge--purple">💡 در بانک ایده</span>
                                    <?php endif; ?>
                                    <?php if ( $prev->coach_note ) : ?>
                                        <div class="stp-coach-note">
                                            💬 <?php echo esc_html( $prev->coach_note ); ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span class="stp-badge stp-badge--amber">⏳ در انتظار تأیید مربی</span>
                                <?php endif; ?>

                                <button class="stp-edit-sub-btn" data-challenge="<?php echo $ch->id; ?>">
                                    ✏️ ویرایش
                                </button>
                            </div>
                        </div>

                        <!-- فرم ویرایش — مخفی -->
                        <div class="stp-ch-edit-form" style="display:none">
                            <?php self::render_challenge_form( $ch, $lesson_id, $prev ); ?>
                        </div>

                    <?php else : ?>
                        <!-- فرم اول‌بار -->
                        <?php self::render_challenge_form( $ch, $lesson_id, null ); ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    // ── فرم ارسال پاسخ ──────────────────────────────────────────────

    private static function render_challenge_form(
        object $ch, int $lesson_id, ?object $prev
    ): void {
        $type = $ch->challenge_type;
        ?>
        <div class="stp-ch-form"
             data-challenge="<?php echo $ch->id; ?>"
             data-lesson="<?php echo $lesson_id; ?>"
             data-type="<?php echo esc_attr($type); ?>">

            <!-- متن (برای همه انواع) -->
            <textarea class="stp-ch-text" rows="4"
                      placeholder="<?php echo self::text_placeholder($type, (bool)$ch->real_world); ?>"
            ><?php echo esc_textarea( $prev->content_text ?? '' ); ?></textarea>

            <!-- آپلود یا ضبط -->
            <?php if ( in_array($type, ['image','audio','real_world'], true) ) : ?>
            <div class="stp-ch-media-row">
                <?php if ( $type === 'audio' ) : ?>
                    <button type="button" class="stp-record-btn stp-ch-record">
                        🎙️ ضبط صدا
                    </button>
                <?php endif; ?>
                <label class="stp-upload-label">
                    <?php echo $type === 'image' || $type === 'real_world' ? '📷 آپلود تصویر/ویدیو' : '📎 آپلود فایل'; ?>
                    <input type="file" class="stp-ch-file"
                           accept="<?php echo self::accepted_files($type); ?>"
                           style="display:none">
                </label>
                <div class="stp-ch-media-preview">
                    <?php if ( $prev && $prev->media_url ) : ?>
                        <?php echo self::render_media( $prev->media_url, $prev->media_type ); ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- پرامپت AI -->
            <?php if ( $type === 'ai' ) : ?>
            <div class="stp-ai-box">
                <p class="stp-ai-hint">
                    🤖 از یک ابزار هوش مصنوعی مثل ChatGPT یا Bing Image Creator کمک بگیر.
                    پرامپتی که نوشتی را اینجا بنویس:
                </p>
                <textarea class="stp-ai-prompt" rows="2"
                          placeholder="پرامپتی که به AI دادی..."
                ><?php echo esc_textarea( $prev->ai_prompt ?? '' ); ?></textarea>
                <label class="stp-upload-label">
                    📎 آپلود خروجی AI
                    <input type="file" class="stp-ch-file"
                           accept="image/*,audio/*,video/*,text/*"
                           style="display:none">
                </label>
                <div class="stp-ch-media-preview"></div>
            </div>
            <?php endif; ?>

            <!-- ۴.۳ نیت‌آموزی: لحظه‌ی نیت پیش از ارسال -->
            <label class="stp-ch-niyyah" style="display:flex;align-items:center;gap:8px;margin:14px 0;padding:10px 12px;background:#f1f8e9;border-right:3px solid #28a745;border-radius:6px;font-size:13px;cursor:pointer">
                <input type="checkbox" class="stp-ch-niyyah-check" style="width:18px;height:18px;flex:none">
                <span>🌱 پیش از ارسال، در دل می‌گویم: <strong>«این کار را برای رضای خدا انجام می‌دهم.»</strong></span>
            </label>

            <button type="button" class="stp-ch-submit-btn">
                ارسال چالش →
            </button>
            <div class="stp-ch-status"></div>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // ۲. ذهن‌آزمای
    // ────────────────────────────────────────────────────────────────

    public static function render_open_questions( array $atts ): string {
        if ( ! is_user_logged_in() ) return '';

        $atts      = shortcode_atts(['lesson_id' => 0], $atts);
        $lesson_id = intval( $atts['lesson_id'] );
        $student_id = get_current_user_id();

        $questions = STP_Creative_DB::get_open_questions_for_student( $lesson_id, $student_id );
        if ( empty($questions) ) return '';

        $shared = STP_Creative_DB::get_shared_oq_responses( $lesson_id, $student_id );

        ob_start();
        ?>
        <div class="stp-oq-wrap" dir="rtl">
            <div class="stp-oq-header">
                <span class="stp-oq-icon">🧩</span>
                <div>
                    <h3 class="stp-oq-title">ذهن‌آزمای</h3>
                    <p class="stp-oq-intro">
                        این سوال‌ها جواب درست ندارند — فقط فکر کن و بنویس.
                        پاسخت مستقیم به مربی می‌رسد.
                    </p>
                </div>
            </div>

            <?php foreach ( $questions as $q ) :
                global $wpdb;
                $prev_response = $wpdb->get_var( $wpdb->prepare(
                    "SELECT response FROM {$wpdb->prefix}stp_oq_responses
                     WHERE question_id=%d AND student_id=%d",
                    $q->id, $student_id
                ) );
                ?>
                <div class="stp-oq-card" id="stp-oq-<?php echo $q->id; ?>">
                    <p class="stp-oq-question"><?php echo esc_html( $q->question ); ?></p>

                    <?php if ( $q->hint ) : ?>
                        <p class="stp-oq-hint">💡 <?php echo esc_html( $q->hint ); ?></p>
                    <?php endif; ?>

                    <div class="stp-oq-form"
                         data-qid="<?php echo $q->id; ?>"
                         data-lesson="<?php echo $lesson_id; ?>">
                        <textarea class="stp-oq-text" rows="4"
                                  placeholder="فکرت را بنویس..."
                        ><?php echo esc_textarea( $prev_response ?? '' ); ?></textarea>
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px">
                            <p class="stp-oq-privacy">
                                🔒 فقط مربی پاسخ شما را می‌بیند
                            </p>
                            <button type="button" class="stp-oq-submit-btn">
                                <?php echo $prev_response ? 'به‌روزرسانی' : 'ارسال'; ?> →
                            </button>
                        </div>
                        <div class="stp-oq-status"></div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- پاسخ‌های به‌اشتراک‌گذاشته (بدون نام) -->
            <?php if ( ! empty($shared) ) : ?>
                <div class="stp-oq-shared">
                    <h4>💬 از کلاس شما (بدون نام)</h4>
                    <?php foreach ( $shared as $s ) : ?>
                        <div class="stp-shared-card">
                            <p class="stp-shared-q">
                                <?php echo esc_html( mb_substr($s->question, 0, 80) ); ?>...
                            </p>
                            <p class="stp-shared-r"><?php echo esc_html( $s->response ); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // ۳. بانک ایده
    // ────────────────────────────────────────────────────────────────

    public static function render_idea_bank( array $atts ): string {
        $atts      = shortcode_atts(['course_id' => 0, 'per_page' => 12], $atts);
        $course_id = intval( $atts['course_id'] );
        $page_num  = max(1, intval($_GET['idea_page'] ?? 1));
        $month     = sanitize_text_field($_GET['idea_month'] ?? date('Y-m'));

        $data      = STP_Creative_DB::get_idea_bank($course_id, $month, intval($atts['per_page']), $page_num);
        $voter_id  = get_current_user_id();

        /* ماه‌های موجود برای تب‌ها */
        global $wpdb;
        $months = $wpdb->get_col(
            "SELECT DISTINCT month_key FROM {$wpdb->prefix}stp_idea_bank ORDER BY month_key DESC LIMIT 6"
        ) ?: [date('Y-m')];

        ob_start();
        ?>
        <div class="stp-ideabank-wrap" dir="rtl">
            <div class="stp-ib-header">
                <h3>💡 بانک ایده</h3>
                <p>بهترین ایده‌های خلاقانه کلاس — رأی بدهید!</p>
            </div>

            <!-- تب ماه‌ها -->
            <div class="stp-ib-months">
                <?php foreach ( $months as $m ) : ?>
                    <a href="<?php echo esc_url( add_query_arg('idea_month', $m) ); ?>"
                       class="stp-month-tab <?php echo $m === $month ? 'active' : ''; ?>">
                        <?php echo esc_html($m); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ( empty($data['items']) ) : ?>
                <p class="stp-ib-empty">هنوز ایده‌ای در این ماه ثبت نشده.</p>
            <?php else : ?>

            <!-- گرید ایده‌ها -->
            <div class="stp-ib-grid">
                <?php foreach ( $data['items'] as $idea ) :
                    /* بررسی رأی قبلی */
                    $voted = $voter_id ? (bool) $wpdb->get_var( $wpdb->prepare(
                        "SELECT 1 FROM {$wpdb->prefix}stp_idea_votes WHERE idea_id=%d AND voter_id=%d",
                        $idea->id, $voter_id
                    ) ) : false;
                    $is_own = $voter_id && intval($idea->student_id) === $voter_id;
                    ?>
                    <div class="stp-idea-card <?php echo $idea->featured ? 'stp-idea--featured' : ''; ?>"
                         id="idea-<?php echo $idea->id; ?>">

                        <?php if ( $idea->featured ) : ?>
                            <div class="stp-featured-label">🏆 برتر ماه</div>
                        <?php endif; ?>

                        <?php if ( $idea->media_url && $idea->media_type === 'image' ) : ?>
                            <img src="<?php echo esc_url($idea->media_url); ?>"
                                 class="stp-idea-img" alt="" loading="lazy">
                        <?php endif; ?>

                        <div class="stp-idea-body">
                            <h4 class="stp-idea-title"><?php echo esc_html($idea->title); ?></h4>
                            <?php if ( $idea->preview_text ) : ?>
                                <p class="stp-idea-preview">
                                    <?php echo esc_html( mb_substr($idea->preview_text, 0, 120) ); ?>...
                                </p>
                            <?php endif; ?>

                            <?php if ( $idea->media_url && $idea->media_type === 'audio' ) : ?>
                                <audio controls src="<?php echo esc_url($idea->media_url); ?>"
                                       class="stp-idea-audio"></audio>
                            <?php endif; ?>

                            <div class="stp-idea-footer">
                                <span class="stp-idea-author">
                                    <?php echo esc_html($idea->student_name); ?>
                                    <?php if ($idea->room_name) : ?>
                                        <span class="stp-idea-room">
                                            — <?php echo esc_html($idea->room_name); ?>
                                        </span>
                                    <?php endif; ?>
                                </span>

                                <button class="stp-vote-btn <?php echo ($voted||$is_own)?'stp-voted':''; ?>"
                                        data-id="<?php echo $idea->id; ?>"
                                        <?php echo ($voted||$is_own)?'disabled':''; ?>>
                                    ❤️ <span class="stp-vote-count"><?php echo (int)$idea->votes; ?></span>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- صفحه‌بندی -->
            <?php if ( $data['total'] > intval($atts['per_page']) ) :
                $total_pages = ceil( $data['total'] / intval($atts['per_page']) );
                ?>
                <div class="stp-pagination">
                    <?php for ($p = 1; $p <= $total_pages; $p++) : ?>
                        <a href="<?php echo esc_url( add_query_arg(['idea_page'=>$p,'idea_month'=>$month]) ); ?>"
                           class="stp-page-btn <?php echo $p === $page_num ? 'active' : ''; ?>">
                            <?php echo $p; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // ۴. برترین ایده ماه — ویجت
    // ────────────────────────────────────────────────────────────────

    public static function render_monthly_winner( array $atts ): string {
        $winner = STP_Creative_DB::get_monthly_winner();
        if ( ! $winner ) return '';

        ob_start();
        ?>
        <div class="stp-winner-widget" dir="rtl">
            <div class="stp-winner-crown">🏆</div>
            <h4 class="stp-winner-label">ایده برتر <?php echo date('F Y'); ?></h4>
            <h3 class="stp-winner-title"><?php echo esc_html($winner->title); ?></h3>
            <?php if ($winner->preview_text): ?>
                <p class="stp-winner-preview"><?php echo esc_html(mb_substr($winner->preview_text,0,150)); ?>...</p>
            <?php endif; ?>
            <div class="stp-winner-meta">
                <span><?php echo esc_html($winner->student_name); ?></span>
                <?php if($winner->room_name): ?>
                    <span>— <?php echo esc_html($winner->room_name); ?></span>
                <?php endif; ?>
                <span class="stp-winner-votes">❤️ <?php echo (int)$winner->votes; ?> رأی</span>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX
    // ────────────────────────────────────────────────────────────────

    public static function ajax_submit_challenge(): void {
        check_ajax_referer('stp_creative_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید');

        $challenge_id = intval( $_POST['challenge_id'] );
        $lesson_id    = intval( $_POST['lesson_id'] );
        $text         = wp_kses_post( $_POST['content_text']  ?? '' );
        $media_url    = esc_url_raw( $_POST['media_url']      ?? '' );
        $media_type   = sanitize_text_field( $_POST['media_type']   ?? '' );
        $ai_prompt    = sanitize_textarea_field( $_POST['ai_prompt'] ?? '' );

        if ( ! $text && ! $media_url ) {
            wp_send_json_error('متن یا فایل الزامی است');
        }

        $id = STP_Creative_DB::submit_challenge([
            'challenge_id' => $challenge_id,
            'lesson_id'    => $lesson_id,
            'student_id'   => get_current_user_id(),
            'content_text' => $text,
            'media_url'    => $media_url,
            'media_type'   => $media_type,
            'ai_prompt'    => $ai_prompt,
        ]);

        $id !== false
            ? wp_send_json_success(['id' => $id])
            : wp_send_json_error('خطا در ذخیره');
    }

    public static function ajax_upload_media(): void {
        check_ajax_referer('stp_creative_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید');
        if ( empty($_FILES['file']) ) wp_send_json_error('فایل ارسال نشده');

        $file      = $_FILES['file'];
        $max_bytes = 25 * MB_IN_BYTES;
        if ( $file['size'] > $max_bytes ) wp_send_json_error('حجم بیش از ۲۵ مگابایت');

        /* اقدام ۶: Fallback برای سرورهایی که fileinfo ندارند */
        $mime = '';
        if ( function_exists('finfo_open') ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime  = finfo_file( $finfo, $file['tmp_name'] );
            finfo_close( $finfo );
        }
        if ( empty($mime) ) {
            /* Fallback: wp_check_filetype از پسوند فایل استفاده می‌کند */
            $checked = wp_check_filetype( $file['name'] );
            $mime    = $checked['type'] ?? '';
        }
        if ( empty($mime) ) {
            wp_send_json_error('نوع فایل قابل تشخیص نیست');
        }

        $allowed = [
            'image/jpeg','image/png','image/webp','image/gif',
            'audio/mpeg','audio/ogg','audio/wav','audio/webm',
            'video/mp4','video/webm',
        ];
        if ( ! in_array($mime, $allowed, true) ) wp_send_json_error('نوع فایل مجاز نیست');

        $upload  = wp_upload_dir();
        $subdir  = '/stp-creative/'.get_current_user_id().'/'.date('Y-m').'/';
        $dir     = $upload['basedir'].$subdir;
        wp_mkdir_p($dir);
        /* اقدام ۳: htaccess کامل — جلوگیری از اجرای PHP و نمایش فایل‌ها */
        $htaccess = "Options -Indexes\n"
                  . "<FilesMatch \"\\.(php|phtml|php5|php7|php8|cgi|pl|py|sh)\">\n"
                  . "Order Deny,Allow\n"
                  . "Deny from all\n"
                  . "</FilesMatch>";
        file_put_contents( $dir . '.htaccess', $htaccess );

        $filename = time().'_'.sanitize_file_name($file['name']);
        move_uploaded_file($file['tmp_name'], $dir.$filename);

        $url        = $upload['baseurl'].$subdir.$filename;
        $media_type = strstr($mime,'image') ? 'image'
                    : (strstr($mime,'audio') ? 'audio' : 'video');

        wp_send_json_success(['url' => $url, 'type' => $media_type]);
    }

    public static function ajax_submit_oq(): void {
        check_ajax_referer('stp_creative_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید');

        $q_id      = intval($_POST['question_id']);
        $lesson_id = intval($_POST['lesson_id']);
        $text      = wp_kses_post($_POST['response'] ?? '');
        if ( strlen(trim($text)) < 5 ) wp_send_json_error('پاسخ خیلی کوتاه است');

        $ok = STP_Creative_DB::save_oq_response($q_id, $lesson_id, get_current_user_id(), $text);
        $ok ? wp_send_json_success() : wp_send_json_error('خطا در ذخیره');
    }

    public static function ajax_vote_idea(): void {
        check_ajax_referer('stp_creative_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('برای رأی دادن وارد شوید');

        $idea_id  = intval($_POST['idea_id']);
        $voter_id = get_current_user_id();

        /* ── اقدام ۱: بررسی IDOR — آیا کاربر عضو دوره این ایده است؟ ── */
        global $wpdb;
        $idea_course = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT course_id FROM {$wpdb->prefix}stp_idea_bank WHERE id = %d",
            $idea_id
        ) );
        if ( ! $idea_course ) {
            wp_send_json_error('ایده پیدا نشد');
        }
        $is_enrolled = (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}stp_enrollments
             WHERE student_id = %d AND course_id = %d AND status = 'active'",
            $voter_id, $idea_course
        ) );
        if ( ! $is_enrolled ) {
            wp_send_json_error('شما عضو این دوره نیستید');
        }
        /* ──────────────────────────────────────────────────────────── */

        $result = STP_Creative_DB::vote_idea($idea_id, $voter_id);

        if ( $result === true ) {
            global $wpdb;
            $votes = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT votes FROM {$wpdb->prefix}stp_idea_bank WHERE id=%d", $idea_id
            ) );
            wp_send_json_success(['votes' => $votes]);
        } elseif ( $result === 'already_voted' ) {
            wp_send_json_error('already_voted');
        } elseif ( $result === 'own_idea' ) {
            wp_send_json_error('own_idea');
        } else {
            wp_send_json_error('خطا');
        }
    }

    // ── helpers ─────────────────────────────────────────────────────

    private static function type_badge( string $type, bool $real_world ): string {
        if ( $real_world ) return '🌍 دنیای واقعی';
        switch ( $type ) {
            case 'image':
                return '🎨 تصویری';
            case 'audio':
                return '🎙️ صوتی';
            case 'ai':
                return '🤖 هوش مصنوعی';
            default: return '✍️ نوشتاری';
        }
    }

    private static function text_placeholder( string $type, bool $real_world ): string {
        if ( $real_world ) {
            return 'توضیح بده چه کار کردی — و اگر عکس داری آپلود کن...';
        }
        switch ( $type ) {
            case 'image':
                return 'توضیح تصویرت را اینجا بنویس (اختیاری)...';
            case 'audio':
                return 'اگر چیزی می‌خواهی اضافه کنی بنویس (اختیاری)...';
            case 'ai':
                return 'نتیجه کار با AI را اینجا توضیح بده...';
            default: return 'داستان، شعر، یا هر چیزی که در ذهن داری...';
        }
    }

    private static function accepted_files( string $type ): string {
        switch ( $type ) {
            case 'image':
            case 'real_world':
                return 'image/*,video/*';
            case 'audio':
                return 'audio/*,video/*';
            default: return 'image/*,audio/*,video/*';
        }
    }

    private static function render_media( string $url, string $type ): string {
        switch ( $type ) {
            case 'audio':
                return '<audio controls src="'.esc_url($url).'" class="stp-media-player"></audio>';
            case 'video':
                return '<video controls src="'.esc_url($url).'" class="stp-media-player" style="max-height:200px"></video>';
            case 'image':
                return '<img src="'.esc_url($url).'" class="stp-media-img" alt="">';
            default: return '';
        }
    }
}

add_action('init', ['STP_Creative_Public','init']);
