<?php
/**
 * STP_Reflection_Admin — پیشخوان سرنخ‌ها و پنل مربی
 */
defined( 'ABSPATH' ) || exit;

class STP_Reflection_Admin {

    public static function init(): void {
        add_action( 'admin_menu',                    [ __CLASS__, 'add_menus' ] );
        add_action( 'admin_post_stp_save_clues',     [ __CLASS__, 'handle_save_clues' ] );
        add_action( 'wp_ajax_stp_flag_reflection',   [ __CLASS__, 'ajax_flag' ] );
        add_action( 'wp_ajax_stp_best_question',     [ __CLASS__, 'ajax_best_question' ] );
        add_action( 'wp_ajax_stp_get_report_card',   [ __CLASS__, 'ajax_report_card' ] );
        add_action( 'admin_enqueue_scripts',         [ __CLASS__, 'enqueue' ] );
    }

    public static function add_menus(): void {
        /* زیرمنو — فقط مربی و مدیر */
        if ( current_user_can('stp_view_all_attempts') ) {
            add_submenu_page(
                'stp-dashboard',
                'سرنخ‌ها و تأمل',
                '🧠 سرنخ‌ها',
                'stp_view_all_attempts',
                'stp-reflections',
                [ __CLASS__, 'page_router' ]
            );
        }
    }

    public static function enqueue( string $hook ): void {
        if ( strpos( $hook, 'stp-reflections' ) === false ) return;
        wp_enqueue_script(
            'stp-reflection-admin',
            STP_URL . 'admin/js/stp-reflection-admin.js',
            [ 'jquery' ], STP_VERSION, true
        );
        wp_localize_script( 'stp-reflection-admin', 'stpRef', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('stp_reflection_nonce'),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // Router
    // ────────────────────────────────────────────────────────────────

    public static function page_router(): void {
        $action = sanitize_key( $_GET['stp_action'] ?? 'coach' );
        switch ( $action ) {
            case 'edit_clues': self::page_edit_clues();  break;
            case 'pending':    self::page_pending();     break;
            case 'coach':      self::page_coach_view();  break;
            case 'report':     self::page_report_card(); break;
            default:           self::page_coach_view();
        }
    }

    // ────────────────────────────────────────────────────────────────
    // صفحه ویرایش سرنخ‌های درس — برای تولیدکننده محتوا
    // ────────────────────────────────────────────────────────────────

    private static function page_edit_clues(): void {
        $lesson_id = intval( $_GET['lesson_id'] ?? 0 );
        if ( ! STP_Authorization::can_edit_clues( get_current_user_id(), $lesson_id ) ) {
            wp_die( 'ویرایش سرنخ‌ها فقط برای مدیر یا تولیدکنندهٔ همین دوره مجاز است.', 403 );
        }
        $lesson    = STP_DB_V2::get_lesson( $lesson_id );
        if ( ! $lesson ) { echo '<div class="wrap stp-admin"><p>درس پیدا نشد.</p></div>'; return; }

        $clues = STP_Reflection_DB::get_clues( $lesson_id );

        /* اطمینان از ۳ سرنخ پیش‌فرض */
        while ( count( $clues ) < 3 ) {
            $clues[] = (object)[ 'id' => 0, 'clue_text' => '', 'clue_type' => 'open', 'clue_order' => count($clues)+1 ];
        }
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:780px">
            <h1>🧠 سرنخ‌های تفکر — <?php echo esc_html( $lesson->title ); ?></h1>

            <div style="background:#e8f5e9;border-right:4px solid #2e7d32;padding:12px 16px;
                        border-radius:4px;margin-bottom:20px;font-size:13px;color:#1b5e20">
                <strong>سرنخ چیست؟</strong> یک سوال یا جمله ناتمام که ذهن دانش‌آموز را تحریک می‌کند —
                بدون جواب درست، بدون امتیاز. هدف فقط جوشش فکری است.
                <br><br>
                <strong>مثال خوب:</strong> «در داستان یوسف، یک لحظه بود که می‌توانست دروغ بگوید. کجا بود؟»<br>
                <strong>مثال ضعیف:</strong> «راستگویی یعنی چی؟» (جواب آموختنی دارد — سرنخ نیست)
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <?php wp_nonce_field('stp_save_clues'); ?>
                <input type="hidden" name="action"    value="stp_save_clues">
                <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">

                <div id="stp-clues-list">
                <?php foreach ( $clues as $i => $clue ) : ?>
                    <div class="stp-clue-row" style="
                        background:#fff;border:1px solid #e0e0e0;border-radius:8px;
                        padding:14px 16px;margin-bottom:12px;position:relative">

                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                            <span style="
                                background:#1b5e20;color:#fff;border-radius:50%;
                                width:24px;height:24px;display:flex;align-items:center;
                                justify-content:center;font-size:12px;font-weight:bold;flex-shrink:0">
                                <?php echo $i+1; ?>
                            </span>
                            <select name="clues[<?php echo $i; ?>][type]" style="width:160px">
                                <option value="open"      <?php selected($clue->clue_type,'open'); ?>>سوال باز</option>
                                <option value="scenario"  <?php selected($clue->clue_type,'scenario'); ?>>سناریو تخیلی</option>
                                <option value="incomplete"<?php selected($clue->clue_type,'incomplete'); ?>>جمله ناتمام</option>
                                <option value="why"       <?php selected($clue->clue_type,'why'); ?>>چرا؟</option>
                            </select>
                        </div>

                        <textarea name="clues[<?php echo $i; ?>][text]"
                                  class="large-text" rows="3"
                                  placeholder="سرنخ را اینجا بنویسید..."
                                  style="font-size:14px;line-height:1.7"
                        ><?php echo esc_textarea( $clue->clue_text ); ?></textarea>
                    </div>
                <?php endforeach; ?>
                </div>

                <button type="button" id="stp-add-clue" class="button button-secondary">
                    + سرنخ جدید
                </button>

                <p style="margin-top:20px">
                    <?php submit_button( 'ذخیره سرنخ‌ها', 'primary', 'submit', false ); ?>
                    <a href="<?php echo admin_url("admin.php?page=stp-courses&stp_action=lessons&course_id={$lesson->course_id}"); ?>"
                       class="button" style="margin-right:8px">انصراف</a>
                </p>
            </form>

            <script>
            let clueCount = <?php echo count($clues); ?>;
            document.getElementById('stp-add-clue').addEventListener('click', function(){
                const list = document.getElementById('stp-clues-list');
                const div  = document.createElement('div');
                div.className = 'stp-clue-row';
                div.style.cssText = 'background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:14px 16px;margin-bottom:12px';
                div.innerHTML = `
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                        <span style="background:#1b5e20;color:#fff;border-radius:50%;width:24px;height:24px;
                              display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:bold">${clueCount+1}</span>
                        <select name="clues[${clueCount}][type]" style="width:160px">
                            <option value="open">سوال باز</option>
                            <option value="scenario">سناریو تخیلی</option>
                            <option value="incomplete">جمله ناتمام</option>
                            <option value="why">چرا؟</option>
                        </select>
                    </div>
                    <textarea name="clues[${clueCount}][text]" class="large-text" rows="3"
                              placeholder="سرنخ را اینجا بنویسید..."
                              style="font-size:14px;line-height:1.7"></textarea>`;
                list.appendChild(div);
                clueCount++;
            });
            </script>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // پنل مربی — تجمیع پاسخ‌ها
    // ────────────────────────────────────────────────────────────────

    private static function page_coach_view(): void {
        /* انتخاب درس */
        $lesson_id = intval( $_GET['lesson_id'] ?? 0 );

        /* لیست دوره‌هایی که این مربی تدریس می‌کند (مدیر: همه) */
        $coach_id  = get_current_user_id();
        $scope     = STP_Review_Service::coach_scope( $coach_id );   // null=بدون دسترسی، 0=مدیر، >0=مربی
        if ( $scope === null ) {
            wp_die( STP_Review_Service::messages()['unauthorized'], 403 );
        }
        $courses   = self::get_coach_courses( (int) $scope );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>🧠 بازخورد درس‌ها — مربی</h1>

            <?php echo STP_Review_UI::notice_from_request( 'admin' ); ?>

            <?php
            /* کارت «منتظر بازخورد من» — همان counter/predicate سرویس Review؛ با لینک مستقیم به صف کار */
            $pending_total = STP_Review_Service::count_pending( (int) $scope );
            ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-reflections&stp_action=pending' ) ); ?>"
               style="display:inline-flex;align-items:center;gap:8px;text-decoration:none;background:<?php echo $pending_total > 0 ? '#fff8e1' : '#f5f5f5'; ?>;border:1px solid <?php echo $pending_total > 0 ? '#f6b93b' : '#ddd'; ?>;border-radius:8px;padding:10px 14px;margin-bottom:14px;color:#333">
                <span style="font-size:20px">⏳</span>
                <strong style="font-size:18px"><?php echo (int) $pending_total; ?></strong>
                <span>منتظر بازخورد من — مشاهدهٔ صف</span>
            </a>

            <?php if ( empty( $courses ) ) : ?>
                <div class="notice notice-info"><p>هنوز هیچ کلاسی به شما اختصاص نیافته.</p></div>
                <?php return; ?>
            <?php endif; ?>

            <!-- فیلتر درس -->
            <?php
            /* اقدام ۵: رفع N+1 — همه درس‌ها با یک کوئری IN(...) گرفته می‌شوند */
            $course_ids  = array_column( $courses, 'id' );
            $all_lessons = [];
            if ( ! empty( $course_ids ) ) {
                global $wpdb;
                $placeholders = implode( ',', array_fill( 0, count($course_ids), '%d' ) );
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT id, course_id, lesson_number, title
                     FROM {$wpdb->prefix}stp_lessons
                     WHERE course_id IN ($placeholders) AND status = 'active'
                     ORDER BY course_id ASC, lesson_number ASC",
                    ...$course_ids
                ) ) ?: [];
                foreach ( $rows as $row ) {
                    $all_lessons[ $row->course_id ][] = $row;
                }
            }
            $courses_map = array_column( $courses, null, 'id' );
            ?>
            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;
                        padding:14px 16px;margin-bottom:20px">
                <form method="get" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                    <input type="hidden" name="page" value="stp-reflections">
                    <select name="lesson_id" style="min-width:260px" onchange="this.form.submit()">
                        <option value="">— یک درس انتخاب کنید —</option>
                        <?php foreach ( $all_lessons as $cid => $lessons ) :
                            $course = $courses_map[ $cid ] ?? null;
                            if ( ! $course || empty($lessons) ) continue;
                        ?>
                            <optgroup label="<?php echo esc_attr($course->title); ?>">
                            <?php foreach ( $lessons as $lesson ) : ?>
                                <option value="<?php echo $lesson->id; ?>"
                                    <?php selected( $lesson_id, $lesson->id ); ?>>
                                    <?php echo "درس {$lesson->lesson_number}: " . esc_html($lesson->title); ?>
                                </option>
                            <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <?php if ( $lesson_id && STP_Authorization::can_edit_clues( get_current_user_id(), $lesson_id ) ) : ?>
                        <a href="<?php echo admin_url("admin.php?page=stp-reflections&stp_action=edit_clues&lesson_id={$lesson_id}"); ?>"
                           class="button button-secondary">ویرایش سرنخ‌ها</a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ( ! $lesson_id ) return; ?>

            <?php
            /* object-level: lesson_id از URL به‌تنهایی مجوز نیست — باید در دوره‌ای باشد که مربی دانش‌آموز assigned دارد */
            $allowed_lesson = false;
            foreach ( $all_lessons as $cid => $lessons_in_course ) {
                foreach ( $lessons_in_course as $lrow ) { if ( (int) $lrow->id === $lesson_id ) { $allowed_lesson = true; break 2; } }
            }
            if ( ! $allowed_lesson ) {
                echo STP_Review_UI::notice( 'forbidden', '', 'admin' );
                return;
            }
            $stats       = STP_Reflection_DB::get_clue_stats( $lesson_id, (int) $scope );
            $reflections = STP_Reflection_DB::get_lesson_reflections_for_coach( $lesson_id, (int) $scope );
            $lesson_results = STP_Review_Service::list_for_lesson( (int) $scope, $lesson_id );

            /* گروه‌بندی پاسخ‌ها بر اساس سرنخ */
            $by_clue = [];
            foreach ( $reflections as $r ) {
                $by_clue[ $r->clue_order ][] = $r;
            }
            ?>

            <!-- آمار کلی -->
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px">
                <?php foreach ( $stats as $stat ) : ?>
                    <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;
                                padding:12px 16px;min-width:150px">
                        <div style="font-size:12px;color:#666;margin-bottom:4px">
                            سرنخ <?php echo $stat->clue_order; ?>
                        </div>
                        <div style="font-size:20px;font-weight:700;color:#1b5e20">
                            <?php echo $stat->response_count; ?>
                        </div>
                        <div style="font-size:12px;color:#999">پاسخ دریافت شده</div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div style="margin-bottom:24px">
                <h3 style="border-bottom:2px solid #e0e0e0;padding-bottom:8px;color:#1b5e20">
                    نتیجهٔ تکمیل درس — بازخورد و بررسی مربی
                </h3>
                <?php if ( empty( $lesson_results ) ) : ?>
                    <p style="color:#777;font-style:italic">هنوز نتیجه‌ای برای بررسی در این درس ثبت نشده است. وقتی دانش‌آموزِ assigned درس را کامل کند، اینجا با وضعیت «<?php echo esc_html( STP_Progress_State::label( 'pending_review' ) ); ?>» ظاهر می‌شود.</p>
                <?php else : ?>
                <div style="display:grid;gap:10px">
                <?php foreach ( $lesson_results as $result ) :
                    $meta = STP_Progress_State::ui_meta( $result['state'] ); ?>
                    <div class="stp-ref-card" id="progress-<?php echo (int) $result['progress_id']; ?>" style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:12px 16px">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;gap:8px;flex-wrap:wrap">
                            <strong style="font-size:13px"><?php echo esc_html( $result['student_name'] ); ?></strong>
                            <span style="font-size:11px;padding:2px 8px;border-radius:10px;background:<?php echo esc_attr( $meta['color'] ); ?>22;color:#333;border:1px solid <?php echo esc_attr( $meta['color'] ); ?>">
                                <?php echo esc_html( $meta['icon'] . ' ' . $meta['label'] ); ?>
                            </span>
                            <span style="font-size:11px;color:#999">ارسال: <?php echo $result['submitted_at'] ? esc_html( wp_date( 'Y/m/d H:i', strtotime( $result['submitted_at'] ) ) ) : '—'; ?></span>
                        </div>
                        <?php if ( empty( $result['texts'] ) ) : ?>
                            <p style="margin:0 0 8px;font-size:12px;color:#999;font-style:italic">متن تأمل ثبت‌شده‌ای برای این نتیجه وجود ندارد.</p>
                        <?php else : foreach ( $result['texts'] as $t ) : ?>
                            <div style="margin:0 0 8px">
                                <div style="font-size:11px;color:#777"><?php echo esc_html( $t['label'] ); ?></div>
                                <p style="margin:2px 0 0;font-size:13px;line-height:1.8;color:#222"><?php echo nl2br( esc_html( $t['text'] ) ); ?></p>
                            </div>
                        <?php endforeach; endif; ?>
                        <?php if ( $result['state'] === 'approved' ) :
                            echo STP_Review_UI::result_block( $result['review'], $result['approved_at'], 'admin' );
                        elseif ( $result['state'] === 'pending_review' && current_user_can( 'stp_approve_attempt' ) ) :
                            echo STP_Review_UI::form( (int) $result['student_id'], $lesson_id, (int) $result['progress_id'], 'admin' );
                        endif; ?>
                        <div style="margin-top:8px"><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=stp-reflections&stp_action=report&student_id=' . (int) $result['student_id'] ) ); ?>">کارنامه</a></div>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- پاسخ‌ها گروه‌بندی‌شده -->
            <?php foreach ( $stats as $stat ) : ?>
                <div style="margin-bottom:24px">
                    <h3 style="border-bottom:2px solid #e0e0e0;padding-bottom:8px;color:#1b5e20">
                        سرنخ <?php echo $stat->clue_order; ?>:
                        <span style="font-weight:normal;color:#444">
                            <?php echo esc_html( $stat->clue_text ); ?>
                        </span>
                    </h3>

                    <?php if ( empty( $by_clue[ $stat->clue_order ] ) ) : ?>
                        <p style="color:#999;font-style:italic">هنوز کسی پاسخ نداده.</p>
                    <?php else : ?>
                        <div style="display:grid;gap:10px">
                        <?php foreach ( $by_clue[ $stat->clue_order ] as $ref ) : ?>
                            <div id="ref-<?php echo $ref->id; ?>" class="stp-ref-card" style="
                                background:<?php echo $ref->best_q ? '#fffde7' : ($ref->flagged?'#e8f5e9':'#fff'); ?>;
                                border:1px solid <?php echo $ref->best_q ? '#f9a825' : ($ref->flagged?'#66bb6a':'#e0e0e0'); ?>;
                                border-radius:8px;padding:12px 16px">

                                <div style="display:flex;justify-content:space-between;
                                            align-items:center;margin-bottom:8px">
                                    <strong style="font-size:13px">
                                        <?php echo esc_html($ref->student_name); ?>
                                        <?php if ( $ref->best_q ) : ?>
                                            <span title="بهترین سوال" style="color:#f9a825">⭐</span>
                                        <?php endif; ?>
                                        <?php
                                        /* فاز ۳ نقشه‌راه: نشانِ تأییدِ رشدِ واقعی توسطِ والد */
                                        $growth_pending = get_user_meta( $ref->student_id, "stp_growth_pending_{$lesson_id}", true );
                                        if ( $growth_pending ) : ?>
                                            <span title="والد رشدِ واقعی را تأیید کرده — هنگامِ تأییدِ درس، «رشد واقعی» را بزنید" style="color:#2e7d32">🌱</span>
                                        <?php endif; ?>
                                    </strong>
                                    <span style="font-size:11px;color:#999">
                                        <?php echo date_i18n('j F', strtotime($ref->created_at)); ?>
                                    </span>
                                </div>

                                <?php if ( $ref->response ) : ?>
                                    <p style="margin:0 0 10px;font-size:13px;line-height:1.7;color:#222">
                                        <?php echo esc_html( $ref->response ); ?>
                                    </p>
                                <?php endif; ?>

                                <?php if ( $ref->media_url ) : ?>
                                    <div style="margin-bottom:10px">
                                        <?php if ( $ref->media_type === 'audio' ) : ?>
                                            <audio controls src="<?php echo esc_url($ref->media_url); ?>"
                                                   style="width:100%;max-width:340px"></audio>
                                        <?php elseif ( $ref->media_type === 'video' ) : ?>
                                            <video controls src="<?php echo esc_url($ref->media_url); ?>"
                                                   style="max-width:100%;max-height:200px;border-radius:6px"></video>
                                        <?php elseif ( $ref->media_type === 'image' ) : ?>
                                            <img src="<?php echo esc_url($ref->media_url); ?>"
                                                 style="max-width:100%;max-height:200px;border-radius:6px;object-fit:cover" alt="">
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- دکمه‌های مربی -->
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    <button class="button button-small stp-btn-flag"
                                            data-id="<?php echo $ref->id; ?>"
                                            data-flag="<?php echo $ref->flagged ? '0':'1'; ?>"
                                            style="<?php echo $ref->flagged?'color:#27500A;background:#dcfce7':''; ?>">
                                        <?php echo $ref->flagged ? '✓ برجسته' : 'برجسته کن'; ?>
                                    </button>
                                    <?php if ( ! $ref->best_q ) : ?>
                                        <button class="button button-small stp-btn-best"
                                                data-id="<?php echo $ref->id; ?>"
                                                data-lesson="<?php echo $lesson_id; ?>">
                                            ⭐ بهترین سوال
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?php echo admin_url("admin.php?page=stp-reflections&stp_action=report&student_id={$ref->student_id}"); ?>"
                                       class="button button-small">کارنامه</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // صف «منتظر بازخورد من» — همان predicate شمارندهٔ داشبورد
    // ────────────────────────────────────────────────────────────────

    private static function page_pending(): void {
        $uid   = get_current_user_id();
        $scope = STP_Review_Service::coach_scope( $uid );
        if ( $scope === null ) wp_die( STP_Review_Service::messages()['unauthorized'], 403 );
        $items = STP_Review_Service::list_pending( (int) $scope, 200 );
        ?>
        <div class="wrap stp-admin" dir="rtl">
            <h1>⏳ منتظر بازخورد من (<?php echo count( $items ); ?>)</h1>
            <?php echo STP_Review_UI::notice_from_request( 'admin' ); ?>
            <?php if ( empty( $items ) ) : ?>
                <div class="notice notice-info inline"><p>هیچ نتیجه‌ای در انتظار بازخورد شما نیست.</p></div>
            <?php else : ?>
                <table class="widefat striped" style="max-width:900px">
                    <thead><tr><th>دانش‌آموز</th><th>درس</th><th>تاریخ ارسال</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ( $items as $it ) : ?>
                        <tr>
                            <td><?php echo esc_html( $it['student_name'] ); ?></td>
                            <td><?php echo esc_html( 'درس ' . $it['lesson_number'] . ': ' . $it['lesson_title'] ); ?></td>
                            <td><?php echo $it['submitted_at'] ? esc_html( wp_date( 'Y/m/d H:i', strtotime( $it['submitted_at'] ) ) ) : '—'; ?></td>
                            <td><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=stp-reflections&lesson_id=' . (int) $it['lesson_id'] . '#progress-' . (int) $it['progress_id'] ) ); ?>">بررسی و ثبت بازخورد</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // کارنامه دانش‌آموز
    // ────────────────────────────────────────────────────────────────

    private static function page_report_card(): void {
        $student_id = intval( $_GET['student_id'] ?? 0 );
        if ( ! $student_id ) { echo '<div class="wrap stp-admin"><p>دانش‌آموز مشخص نشده.</p></div>'; return; }

        $student = get_user_by( 'id', $student_id );
        if ( ! $student ) { echo '<div class="wrap stp-admin"><p>کاربر پیدا نشد.</p></div>'; return; }
        /* object-level: مربی فقط کارنامهٔ دانش‌آموز assigned را می‌بیند (IDOR بسته شد) */
        if ( ! STP_Authorization::can_view_student( get_current_user_id(), $student_id ) ) {
            echo '<div class="wrap stp-admin">' . STP_Review_UI::notice( 'forbidden', '', 'admin' ) . '</div>';
            return;
        }

        $report  = STP_Reflection_DB::get_report_card( $student_id );
        $summary = $report['summary'];
        $events  = $report['events'];

        /* نگاشت رویداد به فارسی */
        $event_labels = [
            'lesson_approved'       => [ 'label' => 'درس تأیید شد',      'icon' => '🌿', 'color' => '#dcfce7' ],
            'reflection_submitted'  => [ 'label' => 'پاسخ سرنخ ارسال شد','icon' => '💭', 'color' => '#dbeafe' ],
            'best_question_awarded' => [ 'label' => 'بهترین سوال جلسه',  'icon' => '⭐', 'color' => '#fef9c3' ],
            'real_growth_confirmed' => [ 'label' => 'رشد واقعی تأیید شد','icon' => '🌱', 'color' => '#ecfdf5' ],
            'session_attended'      => [ 'label' => 'حضور در نشست',      'icon' => '🎤', 'color' => '#f3e8ff' ],
            'creative_submitted'    => [ 'label' => 'چالش خلاق ارسال شد','icon' => '🎨', 'color' => '#fff7ed' ],
        ];
        ?>
        <div class="wrap stp-admin" dir="rtl" style="max-width:860px">
            <h1>📋 کارنامه — <?php echo esc_html( $student->display_name ); ?></h1>

            <!-- خلاصه امتیاز -->
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));
                        gap:12px;margin-bottom:24px">
                <?php
                $stats_items = [
                    [ 'value' => $summary->total_score,      'label' => 'امتیاز کل',     'color' => '#1b5e20', 'bg' => '#e8f5e9' ],
                    [ 'value' => $summary->lessons_done,     'label' => 'درس تکمیل',     'color' => '#0d47a1', 'bg' => '#e3f2fd' ],
                    [ 'value' => $summary->reflections,      'label' => 'پاسخ سرنخ',     'color' => '#4527a0', 'bg' => '#ede7f6' ],
                    [ 'value' => $summary->best_questions,   'label' => 'بهترین سوال',   'color' => '#e65100', 'bg' => '#fff3e0' ],
                    [ 'value' => $summary->real_growth,      'label' => 'رشد واقعی',     'color' => '#1b5e20', 'bg' => '#f0fdf4' ],
                    [ 'value' => $summary->sessions_attended,'label' => 'حضور نشست',     'color' => '#880e4f', 'bg' => '#fce4ec' ],
                ];
                foreach ( $stats_items as $item ) : ?>
                    <div style="background:<?php echo $item['bg']; ?>;border-radius:10px;
                                padding:14px 16px;text-align:center">
                        <div style="font-size:26px;font-weight:700;color:<?php echo $item['color']; ?>">
                            <?php echo intval($item['value']); ?>
                        </div>
                        <div style="font-size:12px;color:#555;margin-top:2px">
                            <?php echo $item['label']; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- نوار پیشرفت رشد واقعی -->
            <?php
            $growth_score = min( 100, intval($summary->real_growth) * 20 );
            $q_score      = min( 100, intval($summary->best_questions) * 25 );
            ?>
            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;
                        padding:14px 16px;margin-bottom:20px">
                <p style="margin:0 0 12px;font-size:13px;font-weight:500">شاخص‌های کیفی</p>
                <div style="margin-bottom:10px">
                    <div style="display:flex;justify-content:space-between;font-size:12px;
                                color:#666;margin-bottom:4px">
                        <span>🌱 رشد در دنیای واقعی</span>
                        <span><?php echo intval($summary->real_growth); ?> بار تأیید</span>
                    </div>
                    <div style="height:8px;background:#e0e0e0;border-radius:4px;overflow:hidden">
                        <div style="height:100%;width:<?php echo $growth_score; ?>%;
                                    background:linear-gradient(90deg,#2e7d32,#66bb6a);
                                    border-radius:4px;transition:width .6s"></div>
                    </div>
                </div>
                <div>
                    <div style="display:flex;justify-content:space-between;font-size:12px;
                                color:#666;margin-bottom:4px">
                        <span>⭐ کیفیت سوال‌پرسی</span>
                        <span><?php echo intval($summary->best_questions); ?> بار انتخاب</span>
                    </div>
                    <div style="height:8px;background:#e0e0e0;border-radius:4px;overflow:hidden">
                        <div style="height:100%;width:<?php echo $q_score; ?>%;
                                    background:linear-gradient(90deg,#f9a825,#fdd835);
                                    border-radius:4px;transition:width .6s"></div>
                    </div>
                </div>
            </div>

            <!-- تاریخچه رویدادها -->
            <h3 style="margin-bottom:12px">تاریخچه فعالیت‌ها</h3>
            <?php if ( empty($events) ) : ?>
                <p style="color:#999">هنوز هیچ فعالیتی ثبت نشده.</p>
            <?php else : ?>
                <div style="display:flex;flex-direction:column;gap:6px">
                <?php foreach ( $events as $event ) :
                    $meta = $event_labels[ $event->event_type ] ?? [ 'label' => $event->event_type, 'icon' => '•', 'color' => '#f5f5f5' ];
                ?>
                    <div style="display:flex;align-items:center;gap:12px;padding:10px 14px;
                                background:<?php echo $meta['color']; ?>;border-radius:8px">
                        <span style="font-size:18px"><?php echo $meta['icon']; ?></span>
                        <div style="flex:1">
                            <span style="font-size:13px;font-weight:500">
                                <?php echo $meta['label']; ?>
                            </span>
                            <?php if ( $event->lesson_title ) : ?>
                                <span style="font-size:12px;color:#666"> — <?php echo esc_html($event->lesson_title); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( $event->score > 0 ) : ?>
                            <span style="font-size:12px;color:#1b5e20;font-weight:600">
                                +<?php echo $event->score; ?> امتیاز
                            </span>
                        <?php endif; ?>
                        <span style="font-size:11px;color:#999;white-space:nowrap">
                            <?php echo date_i18n('j F Y', strtotime($event->created_at)); ?>
                        </span>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // ذخیره سرنخ‌ها
    // ────────────────────────────────────────────────────────────────

    public static function handle_save_clues(): void {
        check_admin_referer('stp_save_clues');
        $lesson_id = intval( $_POST['lesson_id'] ?? 0 );
        if ( ! STP_Authorization::can_edit_clues( get_current_user_id(), $lesson_id ) ) wp_die('دسترسی ندارید', 403);

        $clues     = $_POST['clues'] ?? [];

        $clean = [];
        foreach ( $clues as $c ) {
            if ( ! empty( trim($c['text'] ?? '') ) ) {
                $clean[] = [ 'text' => $c['text'], 'type' => $c['type'] ?? 'open' ];
            }
        }

        STP_Reflection_DB::save_clues( $lesson_id, $clean );
        /* ویرایش سرنخِ محتوای approved باید revision جدید بسازد و از approval محتوا عبور کند */
        if ( class_exists( 'STP_Content_Revisions' ) ) STP_Content_Revisions::save_component_revision( $lesson_id, 'clues_saved' );

        $lesson = STP_DB_V2::get_lesson( $lesson_id );
        wp_redirect( admin_url("admin.php?page=stp-reflections&stp_action=edit_clues&lesson_id={$lesson_id}&saved=1") );
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX
    // ────────────────────────────────────────────────────────────────

    public static function ajax_flag(): void {
        check_ajax_referer('stp_reflection_nonce','nonce');
        if ( ! current_user_can('stp_view_all_attempts') ) wp_send_json_error('دسترسی ندارید');

        $id   = intval( $_POST['id'] );
        $flag = intval( $_POST['flag'] ) === 1;
        if ( ! current_user_can('manage_stp_users') && ! STP_Reflection_DB::coach_can_access_reflection( $id, get_current_user_id() ) ) {
            wp_send_json_error('این پاسخ در حوزهٔ مسئولیت شما نیست', 403);
        }
        STP_Reflection_DB::flag_reflection( $id, $flag );
        wp_send_json_success( [ 'flagged' => $flag ] );
    }

    public static function ajax_best_question(): void {
        check_ajax_referer('stp_reflection_nonce','nonce');
        if ( ! current_user_can('stp_view_all_attempts') ) wp_send_json_error('دسترسی ندارید');

        $id        = intval( $_POST['id'] );
        $lesson_id = intval( $_POST['lesson_id'] );
        if ( ! current_user_can('manage_stp_users') && ! STP_Reflection_DB::coach_can_access_reflection( $id, get_current_user_id() ) ) {
            wp_send_json_error('این پاسخ در حوزهٔ مسئولیت شما نیست', 403);
        }
        $ok = STP_Reflection_DB::set_best_question( $id, $lesson_id );
        wp_send_json_success( [ 'ok' => $ok ] );
    }

    public static function ajax_report_card(): void {
        check_ajax_referer('stp_reflection_nonce','nonce');
        if ( ! current_user_can('stp_view_all_attempts') ) {
            wp_send_json_error('دسترسی ندارید', 403);
        }
        $student_id = intval( $_POST['student_id'] );
        if ( $student_id < 1 ) {
            wp_send_json_error('شناسهٔ دانش‌آموز نامعتبر است', 400);
        }
        if ( ! STP_Authorization::can_view_student( get_current_user_id(), $student_id ) ) {
            wp_send_json_error( 'این دانش‌آموز در حوزهٔ مسئولیت شما نیست', 403 );
        }
        $report     = STP_Reflection_DB::get_report_card( $student_id );
        wp_send_json_success( $report );
    }

    // ── helper ──────────────────────────────────────────────────────

    private static function get_coach_courses( int $coach_id ): array {
        global $wpdb;
        /* دوره‌هایی که این مربی در آن‌ها دانش‌آموز دارد (coach_id=0 ⇒ مدیر: همهٔ دوره‌های دارای ثبت‌نام فعال) */
        if ( $coach_id > 0 ) {
            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT course_id FROM {$wpdb->prefix}stp_enrollments
                 WHERE coach_id = %d AND status = 'active'",
                $coach_id
            ) );
        } else {
            $ids = $wpdb->get_col( "SELECT DISTINCT course_id FROM {$wpdb->prefix}stp_enrollments WHERE status = 'active'" );
        }
        if ( empty($ids) ) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}stp_courses WHERE id IN ($placeholders)",
            ...$ids
        ) ) ?: [];
    }
}

add_action( 'init', [ 'STP_Reflection_Admin', 'init' ] );
