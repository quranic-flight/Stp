<?php
/**
 * STP_Tree_Renderer — رندر درخت تعاملی
 * شورت‌کد: [stp_course_tree course_id="X"]
 */
defined( 'ABSPATH' ) || exit;

class STP_Tree_Renderer {

    /* موقعیت ۲۱ میوه روی درخت — قابل توسعه برای قالب‌های مختلف */
    private const FRUIT_POSITIONS = [
        'default' => [
            [170,125],[130,155],[210,150],[100,190],[240,182],[160,175],[195,170],
            [118,218],[218,212],[170,205],[88,250],[252,244],[145,235],[195,230],[170,262],
            [112,282],[228,275],[153,298],[188,292],[138,318],[200,312],
        ],
        'palm' => [
            [170,110],[125,145],[215,140],[90,180],[250,172],[155,168],[190,164],
            [108,210],[228,205],[170,200],[80,245],[258,238],[140,230],[200,225],[170,258],
            [105,278],[232,270],[148,295],[192,288],[132,315],[205,308],
        ],
    ];

    private const FRUIT_COLORS = [
        ['fill'=>'#E24B4A','stroke'=>'#A32D2D','shine'=>'rgba(255,255,255,0.35)'],
        ['fill'=>'#EF9F27','stroke'=>'#854F0B','shine'=>'rgba(255,255,255,0.3)'],
        ['fill'=>'#D4537E','stroke'=>'#993556','shine'=>'rgba(255,255,255,0.3)'],
        ['fill'=>'#1D9E75','stroke'=>'#0F6E56','shine'=>'rgba(255,255,255,0.35)'],
        ['fill'=>'#7F77DD','stroke'=>'#534AB7','shine'=>'rgba(255,255,255,0.3)'],
        ['fill'=>'#D85A30','stroke'=>'#993C1D','shine'=>'rgba(255,255,255,0.3)'],
        ['fill'=>'#378ADD','stroke'=>'#185FA5','shine'=>'rgba(255,255,255,0.35)'],
    ];

    public static function init(): void {
        add_shortcode( 'stp_course_tree', [ __CLASS__, 'render_shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_stp_tree_data', [ __CLASS__, 'ajax_tree_data' ] );
    }

    public static function enqueue(): void {
        if ( ! is_singular() ) return;
        global $post;
        if ( ! has_shortcode( $post->post_content ?? '', 'stp_course_tree' ) ) return;
        wp_enqueue_style(
            'stp-tree',
            STP_URL . 'public/css/stp-tree.css',
            ['stp-base'], STP_VERSION
        );
        wp_enqueue_script(
            'stp-tree',
            STP_URL . 'public/js/stp-tree.js',
            ['jquery'], STP_VERSION, true
        );
        wp_localize_script( 'stp-tree', 'stpTree', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('stp_tree_nonce'),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // شورت‌کد اصلی
    // ────────────────────────────────────────────────────────────────

    public static function render_shortcode( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<p class="stp-login-notice">برای مشاهده درخت پیشرفت خود ابتدا وارد شوید.</p>';
        }

        $atts      = shortcode_atts( [ 'course_id' => 0 ], $atts );
        $course_id = intval( $atts['course_id'] );
          if ( $course_id <= 0 && isset( $_GET['cid'] ) ) {
      $course_id = absint( $_GET['cid'] );
  }
        $student   = wp_get_current_user();

        $data = STP_DB_V2::get_tree_data( $student->ID, $course_id );
        if ( empty( $data ) ) {
            return '<p class="stp-notice">شما در این دوره ثبت‌نام نکرده‌اید.</p>';
        }

        $course  = STP_DB_V2::get_course( $course_id );
        $style   = $course->tree_style ?? 'default';
        $leaders = STP_DB_V2::get_session_leaders( $course_id, $data['completed'], 3 );

        ob_start();
        ?>
        <div class="stp-tree-wrap" dir="rtl" data-course="<?php echo $course_id; ?>">

            <!-- ── آمار بالا ── -->
            <div class="stp-stats-row">
                <span class="stp-stat-pill">
                    <strong><?php echo $data['completed']; ?></strong> درس کامل از
                    <strong><?php echo $data['total']; ?></strong>
                </span>
                <?php
                $pct = $data['total'] > 0
                    ? round( $data['completed'] / $data['total'] * 100 )
                    : 0;
                ?>
                <div class="stp-progress-bar">
                    <div class="stp-progress-fill" style="width:<?php echo $pct; ?>%"></div>
                </div>
                <span class="stp-stat-pill"><?php echo $pct; ?>٪</span>
            </div>

            <!-- ── درخت SVG ── -->
            <div class="stp-tree-svg-wrap">
                <?php echo self::render_svg( $data['lessons'], $style, $course->total_lessons ); ?>
            </div>

            <!-- ── لیست درس‌ها ── -->
            <div class="stp-lesson-list">
                <p class="stp-list-title">درس‌های دوره</p>
                <div class="stp-lessons" id="stp-lessons-<?php echo $course_id; ?>">
                    <?php foreach ( $data['lessons'] as $lesson ) : ?>
                        <?php self::render_lesson_row( $lesson ); ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ── برترین‌های آخرین جلسه — اقدام ۷: نشان خصوصی ── -->
            <?php if ( ! empty( $leaders ) ) :
                $current_uid = get_current_user_id();
                /* فقط رتبه نمایش داده می‌شود — نام فقط برای خود کاربر، بقیه ناشناس */
                ?>
            <div class="stp-leaders">
                <p class="stp-list-title">🌟 برترین‌های آخرین جلسه</p>
                <div class="stp-leader-cards">
                    <?php foreach ( $leaders as $i => $leader ) :
                        $medals  = ['🥇','🥈','🥉'];
                        $is_self = intval($leader->student_id) === $current_uid;
                        /* نام: برای خود کاربر نمایش، برای بقیه فقط «عضو کلاس» */
                        $display = $is_self
                            ? esc_html( $leader->display_name )
                            : 'عضو کلاس';
                        ?>
                        <div class="stp-leader-card <?php echo $is_self ? 'stp-leader-card--self' : ''; ?>">
                            <span class="stp-medal"><?php echo $medals[$i] ?? ''; ?></span>
                            <span class="stp-leader-name">
                                <?php echo $display; ?>
                                <?php if ( $is_self ) : ?>
                                    <span style="font-size:11px;color:#27500A"> (شما)</span>
                                <?php endif; ?>
                            </span>
                            <?php
                            /* نشان‌های ویژه فقط برای خود کاربر نمایش داده می‌شوند */
                            if ( $is_self ) :
                                if ( $leader->real_growth ) : ?>
                                    <span class="stp-badge-rg" title="رشد واقعی">🌱</span>
                                <?php endif;
                                if ( $leader->special_badge ) : ?>
                                    <span class="stp-badge-sp" title="کشف ویژه">✨</span>
                                <?php endif;
                            endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p style="font-size:11px;color:#aaa;margin-top:6px;text-align:right">
                    نام سایر دانش‌آموزان برای حفظ حریم خصوصی نمایش داده نمی‌شود
                </p>
            </div>
            <?php endif; ?>

        </div>

        <!-- toast پیام -->
        <div id="stp-toast" class="stp-toast" role="status" aria-live="polite"></div>
        <?php
        return ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // رندر SVG درخت
    // ────────────────────────────────────────────────────────────────

    private static function render_svg( array $lessons, string $style, int $total ): string {
        $positions = self::FRUIT_POSITIONS[ $style ] ?? self::FRUIT_POSITIONS['default'];
        $status_map = [];
        foreach ( $lessons as $l ) {
            $idx = intval( $l->lesson_number ) - 1;
            $status_map[ $idx ] = [
                'status'       => STP_Progress_State::normalize( $l->status ),   // 3.24: mapper مرکزی (pending_unlock→locked ...)
                'title'        => $l->title,
                'real_growth'  => (bool) $l->real_growth,
                'special_badge'=> (bool) $l->special_badge,
            ];
        }

        ob_start();
        ?>
        <svg class="stp-tree-svg" viewBox="0 0 340 560"
             xmlns="http://www.w3.org/2000/svg"
             role="img"
             aria-label="درخت پیشرفت شما — <?php echo array_sum(array_map(fn($s)=>$s['status']==='approved'?1:0, $status_map)); ?> از <?php echo $total; ?> درس تکمیل شده">

            <?php if ( $style === 'palm' ) : ?>
                <!-- ── تنه نخل ── -->
                <path d="M162 400 Q158 370 155 340 Q152 300 158 260 Q162 230 168 200"
                      fill="none" stroke="#7A4A12" stroke-width="18" stroke-linecap="round"/>
                <!-- برگ‌های نخل -->
                <ellipse cx="130" cy="150" rx="55" ry="20" fill="#2E6B0F" opacity="0.7"
                         transform="rotate(-30 130 150)"/>
                <ellipse cx="205" cy="145" rx="55" ry="20" fill="#2E6B0F" opacity="0.7"
                         transform="rotate(30 205 145)"/>
                <ellipse cx="168" cy="130" rx="40" ry="18" fill="#3B7A1A" opacity="0.8"
                         transform="rotate(-5 168 130)"/>
                <!-- ریشه -->
                <path d="M155 400 Q140 420 120 430" fill="none" stroke="#6B3A0A" stroke-width="8" stroke-linecap="round"/>
                <path d="M168 405 Q168 425 160 440" fill="none" stroke="#6B3A0A" stroke-width="8" stroke-linecap="round"/>
                <path d="M178 400 Q195 418 215 428" fill="none" stroke="#6B3A0A" stroke-width="8" stroke-linecap="round"/>
            <?php else : ?>
                <!-- ── درخت پایه ── -->
                <rect x="158" y="400" width="24" height="130" rx="6" fill="#854F0B" opacity="0.7"/>
                <rect x="152" y="490" width="36" height="14" rx="4" fill="#633806" opacity="0.5"/>
                <!-- تاج درخت — چند لایه -->
                <?php
                $layers = [
                    [95,115,290],  // [rx,ry,cy]
                    [85,100,270],
                    [72,85,250],
                    [58,70,230],
                    [46,56,215],
                    [34,42,195],
                ];
                $opacities = [0.15,0.20,0.26,0.46,0.66,0.82];
                foreach ( $layers as $k => [$rx,$ry,$cy] ) :
                ?>
                    <ellipse cx="170" cy="<?php echo $cy; ?>"
                             rx="<?php echo $rx; ?>" ry="<?php echo $ry; ?>"
                             fill="#3B6D11" opacity="<?php echo $opacities[$k]; ?>"/>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- ── میوه‌ها ── -->
            <?php for ( $i = 0; $i < $total && $i < count($positions); $i++ ) :
                [$cx,$cy] = $positions[$i];
                $info   = $status_map[$i] ?? ['status'=>'locked','title'=>'','real_growth'=>false,'special_badge'=>false];
                $done   = $info['status'] === 'approved';
                $active = $info['status'] === 'unlocked' || $info['status'] === 'submitted';
                $color  = self::FRUIT_COLORS[ $i % count(self::FRUIT_COLORS) ];
                $fill   = $done ? $color['fill'] : ( $active ? '#A0A09A' : '#C8C7C0' );
                $stroke = $done ? $color['stroke'] : ( $active ? '#7A7A74' : '#9A9990' );
                $opacity = $done ? '1' : ( $active ? '0.55' : '0.22' );
            ?>
                <g class="stp-fruit <?php echo $done ? 'stp-fruit--done' : ($active ? 'stp-fruit--active' : 'stp-fruit--locked'); ?>"
                   data-lesson="<?php echo $i; ?>"
                   data-title="<?php echo esc_attr( $info['title'] ); ?>"
                   data-status="<?php echo $info['status']; ?>"
                   <?php if ( $done || $active ) : ?>role="button" tabindex="0"<?php endif; ?>
                   aria-label="درس <?php echo $i+1; ?>: <?php echo esc_attr($info['title']); ?> — <?php echo $info['status']==='approved'?'بازخورد تأیید شد':($info['status']==='submitted'?'منتظر بازخورد مربی':($active?'در مسیر':'شروع نشده')); ?>">

                    <circle cx="<?php echo $cx; ?>" cy="<?php echo $cy; ?>"
                            r="12" fill="<?php echo $fill; ?>"
                            stroke="<?php echo $stroke; ?>" stroke-width="1"
                            opacity="<?php echo $opacity; ?>"/>

                    <!-- دسته میوه -->
                    <line x1="<?php echo $cx; ?>" y1="<?php echo $cy-12; ?>"
                          x2="<?php echo $cx+4; ?>" y2="<?php echo $cy-18; ?>"
                          stroke="<?php echo $done?'#3B6D11':'#888'; ?>"
                          stroke-width="1.5" stroke-linecap="round" opacity="<?php echo $opacity; ?>"/>

                    <?php if ( $done ) : ?>
                        <!-- درخشش -->
                        <circle cx="<?php echo $cx-4; ?>" cy="<?php echo $cy-4; ?>"
                                r="3" fill="white" opacity="0.35"/>

                        <?php if ( $info['real_growth'] ) : ?>
                            <!-- برگ رشد واقعی -->
                            <ellipse cx="<?php echo $cx+10; ?>" cy="<?php echo $cy-14; ?>"
                                     rx="5" ry="3" fill="#FFD700" opacity="0.9"
                                     transform="rotate(-30 <?php echo $cx+10; ?> <?php echo $cy-14; ?>)"/>
                        <?php endif; ?>

                        <?php if ( $info['special_badge'] ) : ?>
                            <!-- ستاره کشف ویژه -->
                            <text x="<?php echo $cx+8; ?>" y="<?php echo $cy-10; ?>"
                                  font-size="8" fill="#FFD700" opacity="0.95">✦</text>
                        <?php endif; ?>
                    <?php endif; ?>

                </g>
            <?php endfor; ?>

            <!-- برچسب دوره -->
            <text x="170" y="548" text-anchor="middle"
                  style="font-size:11px;fill:rgba(128,128,128,0.7);font-family:inherit">
                <?php echo esc_html( $GLOBALS['stp_tree_course_title'] ?? '' ); ?>
            </text>
        </svg>
        <?php
        return ob_get_clean();
    }

    private static function render_lesson_row( object $lesson ): void {
        $status    = STP_Progress_State::normalize( $lesson->status ?? 'locked' );
        $is_done   = $status === 'approved';
        $is_active = $status === 'unlocked';
        $is_submit = $status === 'submitted';
        ?>
        <div class="stp-lesson-row stp-lesson--<?php echo $status; ?>"
             data-lesson-id="<?php echo $lesson->lesson_id; ?>">
            <span class="stp-lesson-num"><?php echo $lesson->lesson_number; ?></span>
            <span class="stp-lesson-title"><?php echo esc_html( $lesson->title ); ?></span>
            <span class="stp-lesson-status">
                <?php if ( $is_done ) : ?>
                    <span class="stp-badge stp-badge--green">✓ تکمیل</span>
                <?php elseif ( $is_submit ) : ?>
                    <span class="stp-badge stp-badge--amber">⏳ منتظر بازخورد مربی</span>
                <?php elseif ( $is_active ) : ?>
                    <a href="#stp-lesson-<?php echo $lesson->lesson_id; ?>"
                       class="stp-badge stp-badge--blue">▶ شروع</a>
                <?php else : ?>
                    <span class="stp-badge stp-badge--gray">🔒</span>
                <?php endif; ?>
            </span>
        </div>
        <?php
    }

    // ────────────────────────────────────────────────────────────────
    // AJAX — داده درخت برای به‌روزرسانی زنده
    // ────────────────────────────────────────────────────────────────

    public static function ajax_tree_data(): void {
        check_ajax_referer( 'stp_tree_nonce', 'nonce' );
        $course_id  = intval( $_POST['course_id'] );
        $student_id = get_current_user_id();
        $data       = STP_DB_V2::get_tree_data( $student_id, $course_id );
        if ( empty( $data ) ) {
            wp_send_json_error( 'داده پیدا نشد' );
        }

        /* ارسال وضعیت هر درس به JavaScript */
        $statuses = [];
        foreach ( $data['lessons'] as $lesson ) {
            $statuses[ $lesson->lesson_number - 1 ] = [
                'status'        => STP_Progress_State::normalize( $lesson->status ),
                'real_growth'   => (bool) $lesson->real_growth,
                'special_badge' => (bool) $lesson->special_badge,
            ];
        }
        wp_send_json_success([
            'completed' => $data['completed'],
            'total'     => $data['total'],
            'statuses'  => $statuses,
        ]);
    }
}

add_action( 'init', [ 'STP_Tree_Renderer', 'init' ] );
