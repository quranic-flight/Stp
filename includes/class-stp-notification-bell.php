<?php
/**
 * STP_Notification_Bell — اعلان داخلی سایت
 */
defined( 'ABSPATH' ) || exit;

class STP_Notification_Bell {

    public static function init(): void {
        // دیگر روی هر صفحه شناور نیست؛ داخلِ پوسته‌ی اپ نمایش داده می‌شود
        add_action( 'wp_enqueue_scripts',           [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_stp_get_notifications',[ __CLASS__, 'ajax_get' ] );
        add_action( 'wp_ajax_stp_mark_notif_read',  [ __CLASS__, 'ajax_mark_read' ] );
        add_action( 'wp_ajax_stp_submit_report',    [ __CLASS__, 'ajax_submit_report' ] );
    }

    public static function enqueue(): void {
        if ( ! is_user_logged_in() ) return;
        wp_add_inline_style( 'wp-block-library', '
        .stp-bell-fab{position:fixed;bottom:24px;left:24px;z-index:9999;
            background:#1b5e20;color:#fff;width:48px;height:48px;border-radius:50%;
            border:none;cursor:pointer;font-size:20px;display:flex;align-items:center;
            justify-content:center;box-shadow:0 4px 16px rgba(0,0,0,.25);transition:transform .15s}
        .stp-bell-fab:hover{transform:scale(1.1)}
        .stp-bell-badge{position:absolute;top:-2px;left:-2px;background:#e53935;
            color:#fff;border-radius:50%;width:18px;height:18px;font-size:10px;
            display:flex;align-items:center;justify-content:center;font-weight:700}
        .stp-notif-panel{position:fixed;bottom:80px;left:24px;width:300px;
            background:#fff;border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,.18);
            z-index:9998;max-height:400px;overflow-y:auto;display:none;direction:rtl}
        .stp-notif-panel.open{display:block}
        .stp-notif-item{padding:12px 14px;border-bottom:1px solid #f5f5f5;font-size:13px}
        .stp-notif-item.unread{background:#e8f5e9}
        .stp-notif-title{font-weight:500;color:#1a1a1a;margin:0 0 3px}
        .stp-notif-msg{color:#666;font-size:12px;margin:0}
        .stp-notif-meta{display:flex;justify-content:space-between;gap:8px;color:#90a4ae;font-size:10px;margin-top:5px}
        .stp-notif-action{border:0;background:transparent;color:#1b5e20;cursor:pointer;font:inherit;font-size:11px;padding:3px 0}
        .stp-notif-empty{padding:20px;text-align:center;color:#bbb;font-size:13px}
        ' );
        wp_add_inline_script( 'jquery-core', '
        jQuery(function($){
            const $bell  = $("#stp-bell-fab");
            const $panel = $("#stp-notif-panel");
            if(!$bell.length) return;

            $bell.on("click", function(){
                $panel.toggleClass("open");
                if($panel.hasClass("open")){
                    $.post(stpBell.ajaxUrl,{action:"stp_get_notifications",nonce:stpBell.nonce},
                    function(res){
                        if(!res.success) return;
                        $panel.empty();
                        const $head=$("<div>",{css:{padding:"8px 14px",borderBottom:"1px solid #e0e0e0",display:"flex",justifyContent:"space-between",alignItems:"center"}});
                        $("<strong>",{text:"🔔 اعلان‌های من",css:{fontSize:"13px",color:"#1b5e20"}}).appendTo($head);
                        if(res.data.unread>0){ $("<button>",{class:"stp-notif-action",text:"همه را خواندم"}).on("click",function(){ $.post(stpBell.ajaxUrl,{action:"stp_mark_notif_read",nonce:stpBell.nonce},function(){ $panel.find(".unread").removeClass("unread"); $panel.find(".stp-notif-action").remove(); $bell.find(".stp-bell-badge").remove(); }); }).appendTo($head); }
                        $panel.append($head);
                        if(!res.data.items.length){ $panel.append($("<p>",{class:"stp-notif-empty",text:"اعلانی ندارید"})); }
                        res.data.items.forEach(n=>{
                            const $item=$("<div>",{class:"stp-notif-item"+(n.read?"":" unread")});
                            $("<p>",{class:"stp-notif-title",text:n.title||"اعلان شجره طیبه"}).appendTo($item);
                            $("<p>",{class:"stp-notif-msg",text:n.message||""}).appendTo($item);
                            const stamp=n.time?new Date(Number(n.time)*1000).toLocaleString("fa-IR"):"";
                            const labels={success:"انجام شد",warning:"نیازمند توجه",error:"خطا",info:"اطلاع‌رسانی",consultation:"مشاوره",report:"گزارش"};
                            $("<div>",{class:"stp-notif-meta",html:"<span>"+(labels[n.type]||"اطلاع‌رسانی")+"</span><time>"+stamp+"</time>"}).appendTo($item);
                            if(n.link){ $("<a>",{href:n.link,text:"مشاهده و اقدام ←",rel:"noopener"}).css({display:"block",marginTop:"6px",fontSize:"12px",color:"#1b5e20",fontWeight:"600",textDecoration:"none"}).appendTo($item); }
                            $panel.append($item);
                        });
                    });
                }
            });

            $(document).on("click", function(e){
                if(!$(e.target).closest("#stp-bell-fab,#stp-notif-panel").length){
                    $panel.removeClass("open");
                }
            });
        });
        ' );

        $notifs = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        wp_localize_script('jquery-core','stpBell',[
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('stp_bell_nonce'),
            'unread'  => count(array_filter($notifs, fn($n)=>!($n['read']??false))),
        ]);
    }

    public static function render_bell(): void {
        if ( ! is_user_logged_in() ) return;
        $notifs = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        $unread = count(array_filter($notifs, fn($n)=>!($n['read']??false)));

        /* ── bell ── */
        echo '<button id="stp-bell-fab" class="stp-bell-fab" aria-label="اعلان‌ها">
            🔔'
            .($unread > 0 ? "<span class='stp-bell-badge'>{$unread}</span>" : '')
            .'</button>
            <div id="stp-notif-panel" class="stp-notif-panel"></div>';

        /* ── اقدام ۸: دکمه گزارش تخلف ── */
        echo '<button id="stp-report-fab" class="stp-report-fab"
                aria-label="گزارش تخلف"
                title="گزارش رفتار نامناسب">🚨</button>

            <div id="stp-report-modal" class="stp-report-modal" style="display:none" dir="rtl">
                <div class="stp-report-box">
                    <h3 style="margin:0 0 8px;color:#c62828">🚨 گزارش تخلف</h3>
                    <p style="font-size:13px;color:#555;margin:0 0 12px">
                        گزارش شما مستقیماً و محرمانه به مدیر ارسال می‌شود.
                        نامت پیش مدیر محفوظ می‌ماند.
                    </p>
                    <select id="stp-report-type" style="width:100%;margin-bottom:8px;padding:7px;font-size:13px;direction:rtl">
                        <option value="">— نوع تخلف را انتخاب کنید —</option>
                        <option value="inappropriate_content">محتوای نامناسب</option>
                        <option value="inappropriate_behavior">رفتار نامناسب</option>
                        <option value="privacy_violation">نقض حریم خصوصی</option>
                        <option value="other">سایر موارد</option>
                    </select>
                    <textarea id="stp-report-text" rows="4" placeholder="توضیح دهید چه اتفاقی افتاده..."
                              style="width:100%;padding:8px;font-size:13px;direction:rtl;
                                     border:1px solid #e0e0e0;border-radius:6px;
                                     box-sizing:border-box;font-family:inherit;resize:none"></textarea>
                    <div style="display:flex;gap:8px;margin-top:10px;justify-content:flex-end">
                        <button id="stp-report-cancel"
                                style="padding:6px 16px;border:1px solid #ccc;background:#fff;
                                       border-radius:6px;cursor:pointer;font-size:13px">
                            انصراف
                        </button>
                        <button id="stp-report-send"
                                style="padding:6px 16px;background:#c62828;color:#fff;
                                       border:none;border-radius:6px;cursor:pointer;font-size:13px">
                            ارسال گزارش
                        </button>
                    </div>
                    <div id="stp-report-status" style="font-size:12px;margin-top:8px;min-height:18px"></div>
                </div>
            </div>';

        /* CSS و JS دکمه گزارش — inline برای کمینه کردن درخواست‌ها */
        echo '<style>
        .stp-report-fab{position:fixed;bottom:80px;left:24px;z-index:9999;
            background:#c62828;color:#fff;width:42px;height:42px;border-radius:50%;
            border:none;cursor:pointer;font-size:18px;display:flex;align-items:center;
            justify-content:center;box-shadow:0 3px 12px rgba(0,0,0,.22);transition:transform .15s}
        .stp-report-fab:hover{transform:scale(1.1)}
        .stp-report-modal{position:fixed;inset:0;background:rgba(0,0,0,.45);
            z-index:10000;display:flex;align-items:center;justify-content:center}
        .stp-report-box{background:#fff;border-radius:12px;padding:22px 24px;
            width:90%;max-width:400px;box-shadow:0 8px 32px rgba(0,0,0,.2)}
        </style>
        <script>
        (function(){
            var fab    = document.getElementById("stp-report-fab");
            var modal  = document.getElementById("stp-report-modal");
            var cancel = document.getElementById("stp-report-cancel");
            var send   = document.getElementById("stp-report-send");
            var status = document.getElementById("stp-report-status");
            if(!fab) return;

            fab.addEventListener("click", function(){ modal.style.display="flex"; });
            cancel.addEventListener("click", function(){ modal.style.display="none"; });
            modal.addEventListener("click", function(e){
                if(e.target===modal) modal.style.display="none";
            });

            send.addEventListener("click", function(){
                var type = document.getElementById("stp-report-type").value;
                var text = document.getElementById("stp-report-text").value.trim();
                if(!type){ status.textContent="لطفاً نوع تخلف را انتخاب کنید"; status.style.color="#c62828"; return; }
                if(text.length < 10){ status.textContent="توضیح باید حداقل ۱۰ کاراکتر باشد"; status.style.color="#c62828"; return; }

                send.disabled = true;
                status.textContent = "در حال ارسال...";
                status.style.color = "#555";

                var fd = new FormData();
                fd.append("action", "stp_submit_report");
                fd.append("nonce", "' . wp_create_nonce('stp_report_nonce') . '");
                fd.append("type", type);
                fd.append("message", text);
                fd.append("url", window.location.href);

                fetch("' . admin_url('admin-ajax.php') . '", {method:"POST", body:fd})
                    .then(r=>r.json())
                    .then(function(res){
                        if(res.success){
                            status.textContent="✓ گزارش ارسال شد. متشکریم.";
                            status.style.color="#2e7d32";
                            setTimeout(function(){ modal.style.display="none"; send.disabled=false; }, 2000);
                        } else {
                            status.textContent="خطا — دوباره امتحان کنید";
                            status.style.color="#c62828";
                            send.disabled=false;
                        }
                    });
            });
        })();
        </script>';
    }

    public static function ajax_get(): void {
        check_ajax_referer('stp_bell_nonce','nonce');
        $notifs = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        $unread = count( array_filter( $notifs, static fn($n) => empty($n['read']) ) );
        wp_send_json_success( [ 'items' => array_slice($notifs, 0, 30), 'unread' => $unread ] );
    }

    public static function ajax_mark_read(): void {
        check_ajax_referer('stp_bell_nonce','nonce');
        $notifs = get_user_meta(get_current_user_id(),'stp_notifications',true) ?: [];
        foreach($notifs as &$n) $n['read'] = true;
        update_user_meta(get_current_user_id(),'stp_notifications',$notifs);
        wp_send_json_success();
    }

    /** اقدام ۸: دریافت گزارش تخلف و ارسال به مدیر */
    public static function ajax_submit_report(): void {
        check_ajax_referer('stp_report_nonce','nonce');
        if ( ! is_user_logged_in() ) wp_send_json_error('وارد نشده‌اید');

        $reporter = wp_get_current_user();
        $type     = sanitize_text_field( $_POST['type']    ?? '' );
        $message  = sanitize_textarea_field( $_POST['message'] ?? '' );
        $url      = esc_url_raw( $_POST['url'] ?? '' );

        if ( ! $type || strlen($message) < 10 ) {
            wp_send_json_error('اطلاعات ناقص است');
        }

        $type_labels = [
            'inappropriate_content'  => 'محتوای نامناسب',
            'inappropriate_behavior' => 'رفتار نامناسب',
            'privacy_violation'      => 'نقض حریم خصوصی',
            'other'                  => 'سایر موارد',
        ];

        /* ارسال ایمیل به ادمین‌ها */
        $admins = get_users(['role' => 'stp_admin']);
        if ( empty($admins) ) {
            $admins = get_users(['role' => 'administrator']);
        }

        $subject = '[شجره طیبه] گزارش تخلف: ' . ($type_labels[$type] ?? $type);
        $body    = "گزارش تخلف دریافت شد:\n\n"
                 . "نوع: " . ($type_labels[$type] ?? $type) . "\n"
                 . "گزارش‌دهنده: " . $reporter->display_name . " (ID: {$reporter->ID})\n"
                 . "صفحه: " . $url . "\n"
                 . "زمان: " . current_time('mysql') . "\n\n"
                 . "توضیح:\n" . $message;

        foreach ( $admins as $admin ) {
            wp_mail( $admin->user_email, $subject, $body );
        }

        /* ذخیره در usermeta مدیر برای notification bell */
        foreach ( $admins as $admin ) {
            $existing = get_user_meta($admin->ID,'stp_notifications',true) ?: [];
            array_unshift($existing, [
                'type'    => 'report',
                'title'   => '🚨 گزارش تخلف: ' . ($type_labels[$type] ?? $type),
                'message' => mb_substr($message, 0, 100) . '...',
                'url'     => admin_url('admin.php?page=stp-dashboard'),
                'time'    => time(),
                'read'    => false,
            ]);
            update_user_meta($admin->ID,'stp_notifications',array_slice($existing,0,20));
        }

        /* اگر گزارش‌دهنده کاربر/والد است، مربیِ او را هم فوراً مطلع کن */
        if ( class_exists('STP_Notify') ) {
            global $wpdb;
            $coach_id = 0;
            if ( in_array('stp_student', (array)$reporter->roles, true) ) {
                $coach_id = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT coach_id FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND status='active' AND coach_id>0 ORDER BY enrolled_at DESC LIMIT 1", $reporter->ID ) );
            } elseif ( in_array('stp_parent', (array)$reporter->roles, true) ) {
                $child_id = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT student_id FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND status='active' LIMIT 1", $reporter->ID ) );
                if ( $child_id ) {
                    $coach_id = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT coach_id FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND status='active' AND coach_id>0 ORDER BY enrolled_at DESC LIMIT 1", $child_id ) );
                }
            }
            if ( $coach_id ) {
                STP_Notify::push( $coach_id, '🚨 گزارشی از یکی از اعضایِ کلاست',
                    'گزارشی از نوعِ «'.($type_labels[$type] ?? $type).'» ثبت شد. برایِ جزئیات با مدیر هماهنگ کن.',
                    'warning' );
            }
        }

        wp_send_json_success();
    }

}

add_action('init',['STP_Notification_Bell','init']);


/* ═══════════════════════════════════════════════════════════════
   داشبوردهای دانش‌آموز و والدین
   ═══════════════════════════════════════════════════════════════ */

class STP_Student_Dashboard {
    public static function init(): void {
        add_shortcode('stp_student_dashboard', [__CLASS__,'render']);
        add_action('admin_post_stp_request_certificate', [__CLASS__,'handle_certificate']);
    }

    public static function handle_certificate(): void {
        if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
        check_admin_referer('stp_request_cert');
        if ( class_exists('STP_Economy') ) {
            $res = STP_Economy::issue_certificate( get_current_user_id(), 'level', 'گواهیِ تکمیلِ سطح' );
            set_transient( 'stp_cert_msg_'.get_current_user_id(), $res, 30 );
        }
        wp_safe_redirect( wp_get_referer() ?: home_url('/') );
        exit;
    }
    public static function render(): string {
        wp_enqueue_style('stp-base');
        if (!is_user_logged_in()) return '<p class="stp-cr-notice">ابتدا وارد شوید.</p>';

        // صفحهٔ قدیمیِ [stp_student_dashboard] ممکن است همچنان در سایت‌های
        // موجود استفاده شود. مسیرهای اجرای درس و کارنامه در STP_App رندر
        // می‌شوند؛ بنابراین درخواست‌های پویا را به همان اپ می‌سپاریم تا
        // کلیک روی درس در صفحهٔ قدیمی بی‌اثر نماند.
        $requested_view = sanitize_key( $_GET['stp_view'] ?? '' );
        if ( in_array( $requested_view, [ 'play', 'report_card' ], true ) && class_exists( 'STP_App' ) ) {
            return STP_App::render();
        }

        $uid  = get_current_user_id();
        $user = wp_get_current_user();
        global $wpdb;

        $progress = $wpdb->get_results($wpdb->prepare(
            "SELECT lp.status, lp.real_growth, lp.special_badge,
                    l.title AS lesson_title, l.lesson_number, c.title AS course_title
             FROM {$wpdb->prefix}stp_lesson_progress lp
             JOIN {$wpdb->prefix}stp_lessons l  ON l.id  = lp.lesson_id
             JOIN {$wpdb->prefix}stp_enrollments e ON e.id = lp.enrollment_id
             JOIN {$wpdb->prefix}stp_courses c  ON c.id  = e.course_id
             WHERE lp.student_id=%d ORDER BY lp.approved_at DESC LIMIT 5",
            $uid
        )) ?: [];

        $report   = STP_Reflection_DB::get_report_card($uid);
        $summary  = $report['summary'];
        if ( class_exists('STP_Economy') ) {
            STP_Economy::check_gifts( $uid, (int) $summary->total_score );
        }
        $sessions = STP_Room_DB::get_upcoming_sessions(0,$uid);

        $courses = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id,c.title,c.age_group FROM {$wpdb->prefix}stp_enrollments e
             JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
             WHERE e.student_id=%d AND e.status='active'", $uid
        )) ?: [];

        $ripe = 0; $trees_data = [];
        $base_url = remove_query_arg( ['stp_view','lesson'] );
        foreach ($courses as $co) {
            $fruits = STP_Roadmap::course_fruits_for_student((int)$co->id, $uid);
            // هر میوه لمس‌پذیر: بازی‌شده(هر ۳ زیرمرحله) → کارنامه، انجام‌نشده → بازی
            foreach ($fruits as &$fr) {
                if ( ! empty($fr['lesson_id']) ) {
                    $done = in_array( ($fr['state']??''), ['pending_review','graded'], true );
                    $target = $done
                        ? ['stp_view'=>'report_card','lesson'=>$fr['lesson_id']]
                        : ['stp_view'=>'play','lesson'=>$fr['lesson_id']];
                    $fr['href'] = add_query_arg( $target, $base_url );
                }
            }
            unset($fr);
            $trees_data[] = ['co'=>$co, 'fruits'=>$fruits];
            foreach ($fruits as $f) { if (($f['state']??'')==='graded') $ripe++; }
        }

        $credit = (int) get_user_meta($uid, 'stp_credit', true);
        $streak = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT DATE(created_at)) FROM {$wpdb->prefix}stp_play_sessions WHERE student_id=%d", $uid
        ));

        $done = (int) $summary->lessons_done;
        if     ($done >= 13) $tier = ['🌟','پربار و رسیده'];
        elseif ($done >= 5)  $tier = ['🌳','در حال رشد'];
        elseif ($done >= 1)  $tier = ['🌿','جوانه‌زده'];
        else                 $tier = ['🌱','نهالِ نوپا'];

        ob_start();
        $reflection = STP_Badge_Curve::is_reflection_phase($uid);
        ?>
        <div class="stp-home stp-std-dash" dir="rtl">

            <div class="stp-home-hero">
                <h2>سلام <?php echo esc_html($user->display_name); ?> 🌳</h2>
                <p>به خانه‌ی رشدِ خودت خوش آمدی. این نقشه‌ی راهِ توست.</p>
            </div>

            <div class="stp-rank"><?php echo $tier[0]; ?> جایگاه تو: <?php echo esc_html($tier[1]); ?></div>

            <?php if ($reflection): ?>
            <div style="background:linear-gradient(135deg,#e8f5e9,#f1f8e9);border:1px solid #c8e6c9;border-radius:12px;padding:18px 20px;margin:0 0 18px">
                <div style="font-size:14px;color:#1b5e20;font-weight:600;margin-bottom:8px">🌱 لحظه‌ی تأمل این هفته</div>
                <p style="font-size:15px;color:#33691e;line-height:1.9;margin:0"><?php echo esc_html( STP_Badge_Curve::reflective_prompt($uid) ); ?></p>
                <p style="font-size:12px;color:#7cb342;margin:10px 0 0">دیگر برای جایزه نیست؛ حالا برای خودت و برای خداست. 💚</p>
            </div>
            <?php endif; ?>

            <div class="stp-home-stats">
                <div class="stp-hs"><span class="ic">🍎</span><div class="n"><?php echo $ripe; ?></div><div class="l">میوه رسیده</div></div>
                <div class="stp-hs"><span class="ic">⭐</span><div class="n"><?php echo intval($summary->total_score); ?></div><div class="l">امتیاز</div></div>
                <div class="stp-hs"><span class="ic">🌱</span><div class="n"><?php echo intval($summary->real_growth); ?></div><div class="l">رشد واقعی</div></div>
                <div class="stp-hs"><span class="ic">🔥</span><div class="n"><?php echo $streak; ?></div><div class="l">روز همراهی</div></div>
                <div class="stp-hs"><span class="ic">💎</span><div class="n"><?php echo number_format_i18n($credit); ?></div><div class="l">اعتبار</div></div>
            </div>

            <h4>🌳 درخت‌های من</h4>
            <?php if ($trees_data): ?>
                <div class="stp-tree-legend-c">
                    <span><i class="dot" style="background:#d7e0d8"></i>هنوز خریداری نشده</span>
                    <span><i class="dot" style="background:#66bb6a"></i>خریده‌شده/در‌جریان</span>
                    <span><i class="dot" style="background:#f2c811"></i>متوسط</span>
                    <span><i class="dot" style="background:#e0552b"></i>خوب</span>
                    <span><i class="dot" style="background:#c62828"></i>عالی</span>
                </div>
                <p style="font-size:12px;color:var(--stp-muted);margin:0 0 10px;text-align:center">رنگِ میوه = نمره‌ای که مربی پس از دیدنِ پاسخ‌ها و کلاسِ آنلاین می‌دهد 🍎 · هاله‌ی نبض‌دار = درسِ بعدیِ آماده</p>
                <div class="stp-trees-c">
                    <?php foreach ($trees_data as $t) {
                        echo STP_Roadmap::render_tree($t['co']->title, $t['fruits'], 'گروه '.$t['co']->age_group);
                    } ?>
                </div>

                <?php if ( class_exists('STP_Leaderboard') && ! empty($courses) ) {
                    $lb_room = STP_Reflection_DB::room_for_student_course( $uid, (int)$courses[0]->id );
                    if ( $lb_room ) echo STP_Leaderboard::render_student_widget( (int)$lb_room, $uid );
                } ?>

                <!-- modal آنیِ لمسِ میوه (قفل/خرید) -->
                <div id="stp-fruit-modal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(10,26,18,.55);align-items:center;justify-content:center;padding:24px">
                    <div style="background:#fff;border-radius:18px;max-width:340px;width:100%;padding:24px;text-align:center;box-shadow:0 12px 40px rgba(0,0,0,.3)">
                        <div id="stp-fm-icon" style="font-size:48px">🍎</div>
                        <h3 id="stp-fm-title" style="margin:8px 0;color:#1b5e20"></h3>
                        <p id="stp-fm-body" style="color:#555;font-size:14px;line-height:1.9;margin:0 0 16px"></p>
                        <a id="stp-fm-shop" href="#" style="display:none;background:#28a745;color:#fff;text-decoration:none;padding:9px 18px;border-radius:9px;font-weight:600;font-size:14px">🛒 رفتن به فروشگاه</a>
                        <button id="stp-fm-close" style="display:block;margin:10px auto 0;background:none;border:none;color:#888;font-size:13px;cursor:pointer">بستن</button>
                    </div>
                </div>
                <script>
                (function(){
                    var ajax = "<?php echo esc_js( admin_url('admin-ajax.php') ); ?>";
                    var nonce = "<?php echo esc_js( wp_create_nonce('stp_fruit') ); ?>";
                    var modal = document.getElementById('stp-fruit-modal');
                    function closeM(){ modal.style.display='none'; }
                    document.getElementById('stp-fm-close').addEventListener('click', closeM);
                    modal.addEventListener('click', function(e){ if(e.target===modal) closeM(); });
                    document.querySelectorAll('a[data-stp-fruit]').forEach(function(a){
                        a.addEventListener('click', function(ev){
                            var lid = a.getAttribute('data-stp-fruit');
                            var realHref = a.getAttribute('href'); // در SVG، a.href یک رشته نیست (SVGAnimatedString)؛ همیشه getAttribute بگیر
                            if(!lid || lid==='0') return;
                            ev.preventDefault();
                            var fd = new FormData();
                            fd.append('action','stp_fruit'); fd.append('nonce',nonce); fd.append('lesson_id',lid);
                            fd.append('page', window.location.href);
                            fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'})
                            .then(function(r){return r.json();})
                            .then(function(res){
                                if(!res || !res.success){ if(realHref) window.location = realHref; return; }
                                var d = res.data;
                                if(d.action==='navigate'){ if(realHref) window.location = realHref; return; }
                                // پیامِ آنی
                                document.getElementById('stp-fm-icon').textContent = d.icon||'🍎';
                                document.getElementById('stp-fm-title').textContent = d.title||'';
                                document.getElementById('stp-fm-body').textContent = d.body||'';
                                var shop = document.getElementById('stp-fm-shop');
                                if(d.shop_url){ shop.style.display='inline-block'; shop.href=d.shop_url; }
                                else { shop.style.display='none'; }
                                modal.style.display='flex';
                            })
                            .catch(function(){ if(realHref) window.location = realHref; });
                        });
                    });
                })();
                </script>
            <?php else: ?>
                <div style="background:#fff;border:1px dashed var(--stp-green);border-radius:14px;padding:24px;text-align:center;color:var(--stp-muted)">
                    <div style="font-size:34px">🌱</div>
                    <p>هنوز در دوره‌ای ثبت‌نام نکرده‌ای. به‌زودی مربی تو را به یک درخت اضافه می‌کند.</p>
                </div>
            <?php endif; ?>

            <?php
            /* گواهیِ ۸ درخت */
            if ( class_exists('STP_Economy') ):
                $completed = STP_Economy::completed_trees($uid);
                $cert = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_certificates WHERE user_id=%d ORDER BY id DESC LIMIT 1",$uid));
                $cmsg = get_transient('stp_cert_msg_'.$uid); if($cmsg) delete_transient('stp_cert_msg_'.$uid);
                if ( $cert ): ?>
                    <div style="background:linear-gradient(135deg,#fff8e1,#fffde7);border:1px solid #ffe082;border-radius:14px;padding:18px 20px;margin-top:16px;text-align:center">
                        <div style="font-size:32px">🎓</div>
                        <h4 style="margin:6px 0;color:#8a6100">گواهیِ تو صادر شده است</h4>
                        <p style="font-size:13px;color:#9a6b00;margin:0">شماره‌ی گواهی: <strong><?php echo esc_html($cert->serial); ?></strong></p>
                    </div>
                <?php elseif ( $completed >= 8 ): ?>
                    <div style="background:linear-gradient(135deg,#e8f5e9,#f1f8e9);border:1px solid #a5d6a7;border-radius:14px;padding:18px 20px;margin-top:16px;text-align:center">
                        <div style="font-size:32px">🏆</div>
                        <h4 style="margin:6px 0;color:#1b5e20">۸ درختت کامل شد! آماده‌ی گواهی هستی</h4>
                        <?php if(is_array($cmsg) && !$cmsg['ok']): ?><p style="color:#c0392b;font-size:13px"><?php echo esc_html($cmsg['msg']); ?></p><?php endif; ?>
                        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="margin-top:8px">
                            <?php wp_nonce_field('stp_request_cert'); ?>
                            <input type="hidden" name="action" value="stp_request_certificate">
                            <button class="stp-c-btn">🎓 دریافتِ گواهی</button>
                        </form>
                    </div>
                <?php elseif ( $completed > 0 ): ?>
                    <div style="background:#fff;border:1px solid var(--stp-line);border-radius:12px;padding:14px 18px;margin-top:16px;font-size:13px;color:var(--stp-muted)">
                        🌳 <?php echo $completed; ?> درخت از ۸ درختِ این سطح کامل شده. <?php echo (8-$completed); ?> درختِ دیگر تا گواهی!
                    </div>
                <?php endif;
            endif; ?>

            <?php if(!empty($progress)): ?>
            <h4>آخرین فعالیت‌ها</h4>
            <?php foreach($progress as $p): ?>
                <div style="display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid #f1f5f2;font-size:13px">
                    <span><?php echo $p->status==='approved'?'✅':'⏳'; ?></span>
                    <span style="flex:1"><?php echo esc_html($p->course_title.' — '.$p->lesson_title); ?></span>
                    <?php if($p->real_growth): ?><span title="رشد واقعی">🌱</span><?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php endif; ?>

            <?php if(!empty($sessions)): ?>
            <h4>📅 جلسات آینده</h4>
            <?php foreach($sessions as $s):
                $url = add_query_arg('token',$s->token,home_url('/stp-join/')); ?>
                <div style="display:flex;gap:10px;align-items:center;padding:8px 0;font-size:13px">
                    <span style="flex:1"><?php echo esc_html($s->title); ?></span>
                    <a href="<?php echo esc_url($url); ?>" class="stp-c-btn" style="padding:6px 14px;font-size:13px"><?php echo $s->status==='live'?'🔴 زنده':'ورود'; ?></a>
                </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

}
add_action('init',['STP_Student_Dashboard','init']);


class STP_Parent_Dashboard {
    public static function init(): void {
        add_shortcode('stp_parent_dashboard', [__CLASS__,'render']);
        add_action('admin_post_stp_parent_confirm_growth', [__CLASS__,'handle_confirm_growth']);
        add_action('admin_post_stp_parent_define_gift', [__CLASS__,'handle_define_gift']);
    }

    /* تعریفِ هدیه (محرمانه یا آشکار) */
    public static function handle_define_gift(): void {
        if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
        check_admin_referer('stp_parent_gift');
        if ( class_exists('STP_Economy') ) {
            STP_Economy::define_gift(
                get_current_user_id(),
                intval($_POST['student_id'] ?? 0),
                intval($_POST['threshold'] ?? 0),
                intval($_POST['reward_credit'] ?? 0),
                sanitize_text_field($_POST['reward_note'] ?? ''),
                ! empty($_POST['confidential'])
            );
        }
        wp_safe_redirect( wp_get_referer() ?: home_url('/') );
        exit;
    }

    /* ثبتِ تأییدِ رشد توسط والد (تعاملِ صمیمی، نه دکمه‌ی خشک) */
    public static function handle_confirm_growth(): void {
        if ( ! is_user_logged_in() ) wp_die('وارد نشده‌اید');
        check_admin_referer('stp_parent_growth');
        $parent_id  = get_current_user_id();
        $student_id = intval($_POST['student_id'] ?? 0);
        $lesson_id  = intval($_POST['lesson_id'] ?? 0); // ۰ = رشدِ کلی (بدونِ درس)
        $note       = sanitize_textarea_field($_POST['note'] ?? '');

        // بررسی اینکه این کودک واقعاً فرزندِ این والد است
        global $wpdb;
        $ok = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships
             WHERE parent_id=%d AND student_id=%d AND status='active'",
            $parent_id, $student_id
        ));

        // course_id را از روی درس پیدا کن (اگر درس انتخاب شده)
        $course_id = 0;
        if ( $lesson_id ) {
            $course_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT course_id FROM {$wpdb->prefix}stp_lessons WHERE id=%d", $lesson_id ));
        }

        if ( $ok && $note !== '' && class_exists('STP_Reflection_DB') && method_exists('STP_Reflection_DB','log_event') ) {
            STP_Reflection_DB::log_event($student_id, [
                'event_type' => 'parent_growth_observed',
                'course_id'  => $course_id,
                'lesson_id'  => $lesson_id,
                'event_data' => wp_json_encode(['by'=>$parent_id,'note'=>$note], JSON_UNESCAPED_UNICODE),
                'score'      => 2,
            ]);
        }
        wp_safe_redirect( wp_get_referer() ?: home_url('/') );
        exit;
    }

    /** اعلان‌های والد با عنوان دسته، زمان، وضعیت خوانده‌شدن و لینک اقدام. */
    private static function parent_notifications(): string {
        $items = get_user_meta( get_current_user_id(), 'stp_notifications', true );
        $items = is_array( $items ) ? array_slice( $items, 0, 8 ) : [];
        $labels = [ 'success'=>'انجام شد', 'warning'=>'نیازمند توجه', 'error'=>'خطا', 'info'=>'اطلاع‌رسانی', 'consultation'=>'مشاوره' ];
        $unread = count( array_filter( $items, static fn($n) => empty($n['read']) ) );
        ob_start(); ?>
        <section class="stp-parent-notifications" aria-labelledby="stp-parent-notifications-title" style="background:#fff;border:1px solid #dce8df;border-radius:12px;padding:14px 16px;margin:0 0 18px;box-shadow:0 2px 8px rgba(27,94,32,.05)">
            <div style="display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap">
                <h3 id="stp-parent-notifications-title" style="margin:0;color:#1b5e20;font-size:16px">🔔 اعلان‌های همراهی</h3>
                <span style="font-size:12px;color:#607d68"><?php echo $unread ? esc_html(number_format_i18n($unread).' اعلانِ خوانده‌نشده') : 'همه اعلان‌ها دیده شده‌اند'; ?></span>
            </div>
            <p style="font-size:12.5px;color:#607d68;line-height:1.8;margin:6px 0 10px">اینجا خبرها و کارهای مربوط به مسیر فرزندتان را می‌بینید؛ برای جزئیات روی خود اعلان بزنید.</p>
            <?php if ( ! $items ) : ?>
                <div style="padding:12px;border-radius:8px;background:#f7fbf8;color:#78909c;font-size:13px">هنوز اعلان تازه‌ای برای شما ثبت نشده است.</div>
            <?php else : foreach ( $items as $n ) :
                $type = sanitize_key( (string)($n['type'] ?? 'info') );
                $title = trim( (string)($n['title'] ?? 'اعلان شجره طیبه') );
                $message = trim( (string)($n['message'] ?? '') );
                $time = ! empty($n['time']) ? wp_date('Y/m/d H:i', (int)$n['time']) : '';
                $link = ! empty($n['link']) ? esc_url($n['link']) : '';
                $tone = $type === 'success' ? '#2e7d32' : ($type === 'warning' ? '#a66a00' : ($type === 'error' ? '#c62828' : '#326b6b'));
                ?>
                <article style="border-top:1px solid #edf2ee;padding:10px 0;<?php echo empty($n['read']) ? 'background:#fffdf0;border-radius:8px;padding-right:8px;padding-left:8px;' : ''; ?>">
                    <div style="display:flex;gap:7px;align-items:center;flex-wrap:wrap"><strong style="color:<?php echo esc_attr($tone); ?>;font-size:13px"><?php echo esc_html($title); ?></strong><span style="font-size:11px;color:#78909c"><?php echo esc_html($labels[$type] ?? 'اطلاع‌رسانی'); ?></span><?php if ( empty($n['read']) ) : ?><span style="font-size:11px;color:#8a6100">● تازه</span><?php endif; ?></div>
                    <?php if ( $message !== '' ) : ?><p style="font-size:12.5px;color:#455a64;line-height:1.8;margin:3px 0"><?php echo esc_html($message); ?></p><?php endif; ?>
                    <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap">
                        <?php if ( $time ) : ?><time style="font-size:11px;color:#90a4ae" datetime="<?php echo esc_attr(wp_date('c',(int)$n['time'])); ?>"><?php echo esc_html($time); ?></time><?php endif; ?>
                        <?php if ( $link ) : ?><a href="<?php echo $link; ?>" style="font-size:12px;color:#1b5e20;font-weight:600;text-decoration:none">مشاهده و اقدام ←</a><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; endif; ?>
        </section>
        <?php return (string)ob_get_clean();
    }

    public static function render(): string {
        wp_enqueue_style('stp-base');
        if (!is_user_logged_in()) return '<p class="stp-cr-notice">ابتدا وارد شوید.</p>';
        $parent_id = get_current_user_id();
        global $wpdb;

        $children = $wpdb->get_results($wpdb->prepare(
            "SELECT r.student_id, u.display_name FROM {$wpdb->prefix}stp_relationships r
             JOIN {$wpdb->prefix}users u ON u.ID=r.student_id
             WHERE r.parent_id=%d AND r.status='active'",
            $parent_id
        )) ?: [];

        if(empty($children)) return '<p class="stp-cr-notice">هیچ دانش‌آموزی به حساب شما متصل نشده. با مربی تماس بگیرید.</p>';

        ob_start();
        ?>
        <div class="stp-parent-dash stp-home" dir="rtl">
            <div class="stp-home-hero">
                <h2>پنل همراهیِ والدین 🌳</h2>
                <p>شما همیارِ تربیتیِ فرزندتان هستید — نه فقط ناظر. این مسیرِ رشدِ اوست.</p>
            </div>
            <?php echo self::parent_notifications(); ?>
            <?php foreach($children as $child):
                $report  = STP_Reflection_DB::get_report_card($child->student_id);
                $summary = $report['summary'];

                /* دوره‌ی فعال فرزند + راهنمای والدینِ همان مهارت */
                $active = $wpdb->get_row($wpdb->prepare(
                    "SELECT c.title, c.parent_guidance, c.quranic_hero
                     FROM {$wpdb->prefix}stp_enrollments e
                     JOIN {$wpdb->prefix}stp_courses c ON c.id = e.course_id
                     WHERE e.student_id=%d AND e.status='active'
                     ORDER BY e.enrolled_at DESC LIMIT 1",
                    $child->student_id
                ));
                $week = class_exists('STP_Badge_Curve') ? STP_Badge_Curve::journey_week($child->student_id) : 1;

                /* درختِ همراهی: درختِ دوره‌ی فعالِ فرزند */
                $child_course = $wpdb->get_row($wpdb->prepare(
                    "SELECT c.id,c.title,c.age_group FROM {$wpdb->prefix}stp_enrollments e
                     JOIN {$wpdb->prefix}stp_courses c ON c.id=e.course_id
                     WHERE e.student_id=%d AND e.status='active' ORDER BY e.enrolled_at DESC LIMIT 1",
                    $child->student_id
                ));

                /* نکته‌ی همراهیِ هفتگی (عمومی) */
                $companion_tips = [
                    'به‌جای «چند امتیاز گرفتی؟»، بپرس «امروز کجا توانستی کار درست را انتخاب کنی؟»',
                    'وقتی فرزندتان کار خوبی کرد، به‌جای جایزه‌ی مادی، با یک نگاهِ تأییدآمیز و کلمه‌ی محبت او را ببینید.',
                    'رشد اخلاقی آهسته است؛ اگر این هفته تغییری ندیدید، نگران نشوید. ریشه پیش از میوه رشد می‌کند.',
                    'خودتان الگوی همان مهارت باشید؛ کودک بیش از آنکه به حرف شما گوش دهد، رفتار شما را می‌بیند.',
                    'برای لغزش‌ها سرزنش نکنید؛ بپرسید «دفعه‌ی بعد دوست داری چطور عمل کنی؟»',
                ];
                $tip = $companion_tips[ $week % count($companion_tips) ];
                ?>
                <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;
                            padding:16px 18px;margin-bottom:16px">
                    <h3 style="margin:0 0 12px"><?php echo esc_html($child->display_name); ?>
                        <span style="font-size:12px;color:#999;font-weight:400">— هفته‌ی <?php echo intval($week); ?> سفر</span>
                    </h3>

                    <!-- ۱) projection امنِ والد؛ بدون score خام یا رتبه‌بندی -->
                    <div style="background:#f5f9f5;border:1px solid #d7e6da;border-radius:8px;padding:12px 14px;margin-bottom:16px">
                        <div style="font-size:13px;color:#1b5e20;font-weight:600;margin-bottom:6px">🧭 مسیر فعلی</div>
                        <?php if ( $active ) : ?>
                            <p style="font-size:13px;color:#33691e;line-height:1.8;margin:0">
                                فرزند شما اکنون در مسیر «<?php echo esc_html($active->title); ?>» است. در اینجا مهارت تمرین‌شده، مأموریت و راه همراهی را ببینید؛ این گزارش برای رتبه‌بندی یا برچسب‌زدن شخصیت طراحی نشده است.
                            </p>
                        <?php else : ?>
                            <p style="font-size:13px;color:#666;line-height:1.8;margin:0">هنوز مسیر فعالی برای این دانش‌آموز ثبت نشده است.</p>
                        <?php endif; ?>
                    </div>

                    <!-- درختِ همراهی -->
                    <?php if ($child_course):
                        $cf = STP_Roadmap::course_fruits_for_student((int)$child_course->id, $child->student_id);
                        $pbase = remove_query_arg(['stp_view','lesson','student']);
                        foreach ($cf as &$pfr) {
                            if ( ! empty($pfr['lesson_id']) && in_array(($pfr['state']??''),['pending_review','graded'],true) ) {
                                $pfr['href'] = add_query_arg(['stp_view'=>'report_card','lesson'=>$pfr['lesson_id'],'student'=>$child->student_id], $pbase);
                            }
                        }
                        unset($pfr); ?>
                        <div style="text-align:center;max-width:260px;margin:0 auto 14px">
                            <?php echo STP_Roadmap::render_tree($child_course->title, $cf, 'سفرِ فرزند شما'); ?>
                        </div>
                    <?php endif; ?>

                    <!-- ۲) همراهی -->
                    <div style="background:#f1f8e9;border-right:3px solid #28a745;border-radius:8px;padding:12px 14px;margin-bottom:14px">
                        <div style="font-size:13px;color:#1b5e20;font-weight:600;margin-bottom:6px">🤝 همراهی</div>
                        <?php if ( $active && ! empty($active->parent_guidance) ) : ?>
                            <p style="font-size:13px;color:#33691e;line-height:1.9;margin:0 0 8px">
                                <strong>برای دوره‌ی «<?php echo esc_html($active->title); ?>»:</strong><br>
                                <?php echo wp_kses_post( nl2br($active->parent_guidance) ); ?>
                            </p>
                        <?php endif; ?>
                        <?php if ( $active && ! empty($active->quranic_hero) ) : ?>
                            <p style="font-size:12px;color:#558b2f;margin:0 0 8px">🕌 قهرمان این مهارت: <strong><?php echo esc_html($active->quranic_hero); ?></strong> — می‌توانید داستان او را با هم مرور کنید.</p>
                        <?php endif; ?>
                        <p style="font-size:13px;color:#33691e;line-height:1.8;margin:0">💡 <?php echo esc_html($tip); ?></p>
                    </div>

                    <!-- ۳) ثبت مشاهدهٔ والد، بدون ادعای تشخیص قطعی رشد -->
                    <div style="background:#f9fbe7;border-radius:8px;padding:12px 14px">
                        <div style="font-size:13px;color:#1b5e20;font-weight:600;margin-bottom:6px">🌱 مشاهده و همراهی</div>
                        <p style="font-size:13px;color:#555;line-height:1.8;margin:0">
                            اگر در محیط واقعی تغییری دیدید، آن را کوتاه و توصیفی برای مربی بنویسید. این ثبت، «مشاهدهٔ والد» است و به‌تنهایی تشخیص قطعی رشد یا ویژگی شخصیتی کودک نیست.
                        </p>
                        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="margin-top:10px">
                            <?php wp_nonce_field('stp_parent_growth'); ?>
                            <input type="hidden" name="action" value="stp_parent_confirm_growth">
                            <input type="hidden" name="student_id" value="<?php echo intval($child->student_id); ?>">
                            <?php
                            // درس‌های دوره‌ی فعالِ فرزند برای انتخاب (اختیاری)
                            $child_lessons = [];
                            if ( $child_course ) {
                                $child_lessons = $wpdb->get_results($wpdb->prepare(
                                    "SELECT id, lesson_number, title FROM {$wpdb->prefix}stp_lessons WHERE course_id=%d ORDER BY lesson_number",
                                    $child_course->id )) ?: [];
                            }
                            ?>
                            <select name="lesson_id" style="width:100%;border:1px solid #d7e6da;border-radius:8px;padding:8px 10px;font-size:13px;margin-bottom:8px">
                                <option value="0">🌿 رشدِ کلی (مربوط به درسِ خاصی نیست)</option>
                                <?php foreach ($child_lessons as $cl): ?>
                                    <option value="<?php echo (int)$cl->id; ?>">درس <?php echo intval($cl->lesson_number).' — '.esc_html($cl->title); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <textarea name="note" rows="2" placeholder="این هفته چه تغییرِ خوبی در رفتار فرزندتان دیدید؟ (مثلاً: امروز بدون اینکه بگویم به برادرش کمک کرد)"
                                style="width:100%;border:1px solid #d7e6da;border-radius:8px;padding:8px 10px;font-size:13px;font-family:inherit"></textarea>
                            <button type="submit" class="stp-c-btn" style="margin-top:8px;font-size:13px;padding:8px 16px">🌱 ثبتِ این رشد</button>
                        </form>
                        <?php
                        // مشاهداتِ اخیرِ والد (با درسِ مربوطه)
                        $my_obs = $wpdb->get_results($wpdb->prepare(
                            "SELECT re.lesson_id, re.event_data, l.title AS lesson_title, l.lesson_number
                             FROM {$wpdb->prefix}stp_report_events re
                             LEFT JOIN {$wpdb->prefix}stp_lessons l ON l.id=re.lesson_id
                             WHERE re.student_id=%d AND re.event_type='parent_growth_observed'
                             ORDER BY re.id DESC LIMIT 5", $child->student_id )) ?: [];
                        if ( $my_obs ): ?>
                            <div style="margin-top:10px">
                                <div style="font-size:12px;color:var(--stp-muted);margin-bottom:4px">مشاهداتِ اخیرِ شما:</div>
                                <?php foreach ($my_obs as $o):
                                    $d = json_decode((string)$o->event_data, true); $txt = is_array($d) ? ($d['note'] ?? '') : '';
                                    if ($txt==='') continue;
                                    $lbl = $o->lesson_id ? ('درس '.intval($o->lesson_number).': '.$o->lesson_title) : 'رشدِ کلی'; ?>
                                    <div style="font-size:12px;padding:5px 8px;background:#fafdfb;border:1px solid var(--stp-line);border-radius:6px;margin-bottom:4px">
                                        <span style="color:var(--stp-green-d)">🌱 <?php echo esc_html($lbl); ?>:</span> <?php echo esc_html($txt); ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- هدیه‌ی والد (محرمانه/آشکار) -->
                        <div style="margin-top:14px;border-top:1px dashed var(--stp-line);padding-top:12px">
                            <div style="font-size:13px;color:#1b5e20;font-weight:600;margin-bottom:6px">🎁 یک هدیه برای انگیزه</div>
                            <p style="font-size:12px;color:var(--stp-muted);margin:0 0 8px">تعریف کن اگر فرزندت به امتیازی رسید، اعتباری به او هدیه شود — می‌توانی محرمانه باشد (نداند از طرفِ توست).</p>
                            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                                <?php wp_nonce_field('stp_parent_gift'); ?>
                                <input type="hidden" name="action" value="stp_parent_define_gift">
                                <input type="hidden" name="student_id" value="<?php echo intval($child->student_id); ?>">
                                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                                    <input type="number" name="threshold" min="1" placeholder="اگر امتیاز رسید به…" required style="flex:1;min-width:130px;border:1px solid var(--stp-line);border-radius:8px;padding:7px 9px">
                                    <input type="number" name="reward_credit" min="1" placeholder="این‌قدر اعتبار هدیه بده" required style="flex:1;min-width:130px;border:1px solid var(--stp-line);border-radius:8px;padding:7px 9px">
                                </div>
                                <label style="display:block;font-size:12.5px;margin:8px 0;color:#555">
                                    <input type="checkbox" name="confidential" value="1" checked> محرمانه باشد (فرزندم نداند از طرفِ من است)
                                </label>
                                <button type="submit" class="stp-c-btn stp-c-btn--gold" style="font-size:13px;padding:8px 16px">🎁 ثبتِ هدیه</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_action('init',['STP_Parent_Dashboard','init']);
