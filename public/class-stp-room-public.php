<?php
/**
 * STP_Room_Public — صفحه ورود دانش‌آموز به جلسه + فرم Q&A زنده
 * شورت‌کد: [stp_join_session]  — در صفحه /stp-join/ استفاده می‌شود
 */
defined( 'ABSPATH' ) || exit;

class STP_Room_Public {

    public static function init(): void {
        add_shortcode( 'stp_join_session',      [ __CLASS__, 'render_join' ] );
        add_shortcode( 'stp_my_sessions',       [ __CLASS__, 'render_my_sessions' ] );
        add_action( 'wp_enqueue_scripts',       [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_stp_post_question',[ __CLASS__, 'ajax_post_question' ] );
        add_action( 'wp_ajax_stp_react_qa',     [ __CLASS__, 'ajax_react' ] );
        add_action( 'wp_ajax_stp_poll_qa',      [ __CLASS__, 'ajax_poll_qa' ] );
        add_action( 'wp_ajax_stp_mark_joined',  [ __CLASS__, 'ajax_mark_joined' ] );
        add_action( 'wp_ajax_stp_mark_left',    [ __CLASS__, 'ajax_mark_left' ] );
    }

    public static function enqueue(): void {
        if ( ! is_singular() ) return;
        global $post;
        $has_join    = has_shortcode( $post->post_content ?? '', 'stp_join_session' );
        $has_my      = has_shortcode( $post->post_content ?? '', 'stp_my_sessions' );
        // در اپ نقش‌محور، این شورت‌کدها داخل screen() ساخته می‌شوند و
        // در post_content صفحه وجود ندارند.
        $app_view    = sanitize_key( $_GET['stp_view'] ?? '' );
        $has_dynamic = in_array( $app_view, ['session', 'sessions', 'classes'], true );
        if ( ! $has_join && ! $has_my && ! $has_dynamic ) return;

        wp_enqueue_style( 'stp-room', STP_URL.'public/css/stp-room.css', ['stp-base'], STP_VERSION );
        wp_enqueue_script( 'stp-room', STP_URL.'public/js/stp-room.js',
            ['jquery'], STP_VERSION, true );
        wp_localize_script( 'stp-room', 'stpRoom', [
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'nonce'       => wp_create_nonce('stp_room_public'),
            'jitsiDomain' => get_option('stp_jitsi_domain', 'meet.jit.si'),
            'serverTime'  => time(), /* اقدام ۴: ساعت سرور برای همگام‌سازی شمارش معکوس */
            'strings'     => [
                'sending'   => 'در حال ارسال...',
                'sent'      => '✓ سوال ارسال شد',
                'maxQ'      => 'حداکثر ۵ سوال در هر جلسه مجاز است',
                'empty'     => 'لطفاً سوال را بنویسید',
            ],
        ]);
    }

    // ── شورت‌کد ورود به جلسه ────────────────────────────────────────

    public static function render_join( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<div class="stp-room-notice">برای ورود به جلسه ابتدا وارد شوید.</div>';
        }

        $token      = sanitize_text_field( $_GET['token'] ?? '' );
        $student_id = get_current_user_id();

        if ( ! $token ) {
            return '<div class="stp-room-notice">لینک ورود نامعتبر است.</div>';
        }

        $session = STP_Room_DB::validate_session_token( $token, $student_id );
        if ( ! $session ) {
            return '<div class="stp-room-notice error">شما عضو این کلاس نیستید یا جلسه منقضی شده.</div>';
        }

        $jitsi_domain = get_option('stp_jitsi_domain', 'meet.jit.si');
        $is_live      = $session->status === 'live';
        $is_ended     = $session->status === 'ended';

        // طرح درس — اگر lesson_id دارد
        $lesson_plan  = $session->lesson_id
            ? STP_Reflection_DB::get_lesson_plan_public( $session->lesson_id )
            : null;

        $questions    = STP_Room_DB::get_session_questions( $session->id );

        ob_start();
        ?>
        <div class="stp-room-wrap" dir="rtl"
             data-session="<?php echo $session->id; ?>"
             data-token="<?php echo esc_attr($token); ?>">

            <!-- هدر جلسه -->
            <div class="stp-room-header">
                <h2><?php echo esc_html($session->title); ?></h2>
                <div class="stp-room-meta">
                    <span class="stp-room-name"><?php echo esc_html($session->room_name); ?></span>
                    <?php if ($is_live) : ?>
                        <span class="stp-live-badge">🔴 زنده</span>
                    <?php elseif ($is_ended) : ?>
                        <span class="stp-ended-badge">پایان یافته</span>
                    <?php else : ?>
                        <span class="stp-scheduled-badge">
                            📅 <?php echo date_i18n('j F — H:i', strtotime($session->scheduled_at)); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($is_ended) : ?>
                <!-- جلسه تمام شده — نمایش ضبط -->
                <?php if ($session->recording_url) : ?>
                <div class="stp-recording-box">
                    <h3>🎬 ضبط این جلسه</h3>
                    <video controls src="<?php echo esc_url($session->recording_url); ?>"
                           style="width:100%;border-radius:8px;max-height:400px"></video>
                    <p class="stp-recording-note">
                        ⚠️ چون در این جلسه حضور نداشتید، نمره حضور ثبت نشده —
                        اما می‌توانید محتوا را مرور کنید.
                    </p>
                </div>
                <?php else : ?>
                <div class="stp-room-notice">این جلسه پایان یافته. ضبطی موجود نیست.</div>
                <?php endif; ?>

            <?php elseif ($is_live) : ?>
                <!-- جلسه زنده -->
                <div class="stp-live-layout">

                    <!-- Jitsi embed -->
                    <div class="stp-jitsi-wrap" id="stp-jitsi-container">
                        <div id="stp-jitsi-mount" style="height:420px;border-radius:8px;overflow:hidden;background:#1a1a2e"></div>
                        <input type="hidden" id="stp-jitsi-room" value="<?php echo esc_attr($session->jitsi_room); ?>">
                        <input type="hidden" id="stp-jitsi-domain" value="<?php echo esc_attr($jitsi_domain); ?>">
                    </div>

                    <!-- پنل Q&A -->
                    <div class="stp-qa-panel">

                        <!-- طرح درس خلاصه (اگر وجود دارد) -->
                        <?php if ($lesson_plan) : ?>
                        <div class="stp-lesson-hint">
                            <h4>📋 موضوع این جلسه</h4>
                            <p><?php echo esc_html($lesson_plan->goals ?? ''); ?></p>
                        </div>
                        <?php endif; ?>

                        <!-- فرم سوال -->
                        <div class="stp-qa-form">
                            <textarea id="stp-q-input" rows="3"
                                      placeholder="سوال یا فکرت را اینجا بنویس..."
                                      maxlength="400"></textarea>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px">
                                <span id="stp-q-counter" style="font-size:11px;color:#999">۰/۴۰۰</span>
                                <button id="stp-q-submit" class="stp-q-btn">ارسال سوال →</button>
                            </div>
                            <div id="stp-q-status"></div>
                        </div>

                        <!-- لیست سوال‌ها -->
                        <div class="stp-qa-list" id="stp-qa-list">
                            <?php foreach ($questions as $q) : ?>
                                <?php self::render_qa_card($q); ?>
                            <?php endforeach; ?>
                            <?php if (empty($questions)) : ?>
                                <p class="stp-qa-empty">اولین نفری باش که سوال می‌پرسد!</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

            <?php else : ?>
                <!-- جلسه هنوز شروع نشده -->
                <div class="stp-waiting-box">
                    <div class="stp-waiting-icon">⏰</div>
                    <h3>جلسه هنوز شروع نشده</h3>
                    <p>زمان جلسه: <?php echo date_i18n('l j F — ساعت H:i', strtotime($session->scheduled_at)); ?></p>
                    <div id="stp-countdown" class="stp-countdown"
                         data-time="<?php echo strtotime($session->scheduled_at); ?>"></div>
                </div>
            <?php endif; ?>

        </div>

        <?php if ($is_live) : ?>
        <!-- Jitsi Meet External API -->
        <script src="https://<?php echo esc_attr($jitsi_domain); ?>/external_api.js" defer></script>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }

    // ── کارت Q&A ────────────────────────────────────────────────────

    public static function render_qa_card( object $q, bool $echo = true ): string {
        ob_start();
        $is_mine = $q->student_id == get_current_user_id();
        ?>
        <div class="stp-qa-card <?php echo $q->is_pinned ? 'stp-qa-pinned' : ''; ?>"
             id="qa-<?php echo $q->id; ?>">
            <?php if ($q->is_pinned) : ?>
                <div class="stp-pin-label">📌 مربی این را پین کرد</div>
            <?php endif; ?>
            <p class="stp-qa-text"><?php echo esc_html($q->question); ?></p>
            <div class="stp-qa-footer">
                <span class="stp-qa-name"><?php echo $is_mine ? 'سوال شما' : '👤'; ?></span>
                <button class="stp-react-btn" data-id="<?php echo $q->id; ?>">
                    ❤️ <span class="stp-react-count"><?php echo $q->reactions; ?></span>
                </button>
            </div>
        </div>
        <?php
        $html = ob_get_clean();
        if ($echo) echo $html;
        return $html;
    }

    // ── شورت‌کد جلسات من ─────────────────────────────────────────────

    public static function render_my_sessions( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<div class="stp-room-notice">ابتدا وارد شوید.</div>';
        }
        $student_id = get_current_user_id();
        $sessions   = STP_Room_DB::get_upcoming_sessions( 0, $student_id );

        if ( empty($sessions) ) {
            return '<p style="color:#999;direction:rtl">جلسه‌ای پیدا نشد.</p>';
        }

        ob_start();
        ?>
        <div class="stp-my-sessions" dir="rtl">
            <h3>📅 جلسات پیش‌رو</h3>
            <?php foreach ($sessions as $ses) :
                if ( get_option('stp_join_in_app','1') === '1' ) {
                    $join_url = add_query_arg( ['stp_view'=>'session','token'=>$ses->token], remove_query_arg(['stp_view','token']) );
                } else {
                    $join_url = add_query_arg('token', $ses->token, home_url('/stp-join/'));
                }
            ?>
                <div class="stp-session-card">
                    <div class="stp-sc-title"><?php echo esc_html($ses->title); ?></div>
                    <?php if ( ! empty($ses->lesson_title) ) : ?><div class="stp-sc-lesson">💬 دربارهٔ: <?php echo esc_html($ses->lesson_title); ?></div><?php endif; ?>
                    <div class="stp-sc-meta">
                        <?php echo esc_html($ses->room_name); ?> —
                        <?php echo date_i18n('l j F — H:i', strtotime($ses->scheduled_at)); ?>
                    </div>
                    <?php if ($ses->status !== 'live') : ?>
                        <div class="stp-sc-countdown" data-stp-countdown="<?php echo esc_attr( strtotime($ses->scheduled_at) * 1000 ); ?>" style="font-size:13px;font-weight:700;color:var(--stp-green-dd,#1b7a33);margin:4px 0"></div>
                    <?php endif; ?>
                    <?php if ($ses->status === 'live') : ?>
                        <a href="<?php echo esc_url($join_url); ?>" class="stp-join-btn stp-join-btn--live">
                            🔴 ورود به جلسه زنده
                        </a>
                    <?php else : ?>
                        <a href="<?php echo esc_url($join_url); ?>" class="stp-join-btn">
                            ورود به جلسه
                        </a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <script>
        (function(){
            function tick(){
                document.querySelectorAll('[data-stp-countdown]').forEach(function(el){
                    var target = parseInt(el.getAttribute('data-stp-countdown'), 10);
                    var diff = target - Date.now();
                    if (diff <= 0) { el.textContent = '🔴 اکنون در حالِ برگزاری یا اتمام'; return; }
                    var d = Math.floor(diff/86400000), h = Math.floor(diff%86400000/3600000),
                        m = Math.floor(diff%3600000/60000), s = Math.floor(diff%60000/1000);
                    var parts = [];
                    if (d>0) parts.push(d+' روز');
                    parts.push((h<10?'0':'')+h+':'+(m<10?'0':'')+m+':'+(s<10?'0':'')+s);
                    el.textContent = '⏳ ' + parts.join(' و ') + ' تا شروعِ کلاس';
                });
            }
            tick(); setInterval(tick, 1000);
        })();
        </script>
        <?php
        return ob_get_clean();
    }

    // ── AJAX ─────────────────────────────────────────────────────────

    public static function ajax_post_question(): void {
        check_ajax_referer('stp_room_public','nonce');
        if (!is_user_logged_in()) wp_send_json_error('وارد نشده‌اید');

        $session_id = intval($_POST['session_id']);
        if ( ! STP_Room_DB::can_student_access_session( $session_id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        $question   = sanitize_textarea_field($_POST['question'] ?? '');
        if (strlen($question) < 3) wp_send_json_error('سوال خیلی کوتاه است');

        $id = STP_Room_DB::post_question($session_id, get_current_user_id(), $question);
        $id !== false
            ? wp_send_json_success(['id' => $id, 'html' => self::render_qa_card(
                (object)['id'=>$id,'question'=>$question,'is_pinned'=>0,'reactions'=>0,
                         'student_id'=>get_current_user_id(),'student_name'=>'شما'], false)])
            : wp_send_json_error('به حداکثر سوال رسیده‌اید');
    }

    public static function ajax_react(): void {
        check_ajax_referer('stp_room_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید', 401);
        $id = intval($_POST['id']);
        $session_id = STP_Room_DB::get_question_session_id( $id );
        if ( ! $session_id || ! STP_Room_DB::can_student_access_session( $session_id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی مجاز نیست', 403);
        }
        STP_Room_DB::react_question($id);
        wp_send_json_success();
    }

    public static function ajax_poll_qa(): void {
        check_ajax_referer('stp_room_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید', 401);
        $session_id = intval($_POST['session_id']);
        $can_view = STP_Room_DB::can_student_access_session( $session_id, get_current_user_id() )
                 || STP_Room_DB::can_manage_session( $session_id, get_current_user_id() );
        if ( ! $can_view ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        $questions = STP_Room_DB::get_session_questions($session_id);
        $html = '';
        foreach ($questions as $q) $html .= self::render_qa_card($q, false);
        wp_send_json_success(['html'=>$html, 'count'=>count($questions)]);
    }

    public static function ajax_mark_joined(): void {
        check_ajax_referer('stp_room_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید', 401);
        $session_id = intval($_POST['session_id']);
        if ( ! STP_Room_DB::can_student_access_session( $session_id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        STP_Room_DB::mark_joined($session_id, get_current_user_id());
        wp_send_json_success();
    }

    public static function ajax_mark_left(): void {
        check_ajax_referer('stp_room_public','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید', 401);
        $session_id = intval($_POST['session_id']);
        if ( ! STP_Room_DB::can_student_access_session( $session_id, get_current_user_id() ) ) {
            wp_send_json_error('دسترسی به این جلسه مجاز نیست', 403);
        }
        STP_Room_DB::mark_left($session_id, get_current_user_id());
        wp_send_json_success();
    }
}

add_action('init', ['STP_Room_Public','init']);
