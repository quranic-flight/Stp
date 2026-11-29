<?php
/**
 * Shortcodes مستقل هستهٔ شجره طیبه.
 * Bricks فقط یک integration اختیاری است؛ این rendererها به Bricks وابسته نیستند.
 */
defined( 'ABSPATH' ) || exit;

class STP_Core_Shortcodes {

    public static function init(): void {
        add_shortcode( 'stp_garden', [ __CLASS__, 'garden' ] );
        add_shortcode( 'stp_parent_panel', [ __CLASS__, 'parent_panel' ] );
    }

    private static function assets( string $kind ): void {
        wp_enqueue_style( 'stp-base' );
        if ( 'garden' === $kind ) {
            $css = STP_PATH . 'public/css/garden.css';
            $js  = STP_PATH . 'public/js/garden.js';
            wp_enqueue_style( 'stp-garden', STP_URL . 'public/css/garden.css', [], file_exists( $css ) ? filemtime( $css ) : STP_VERSION );
            wp_enqueue_script( 'stp-garden', STP_URL . 'public/js/garden.js', [], file_exists( $js ) ? filemtime( $js ) : STP_VERSION, true );
        } else {
            $css = STP_PATH . 'public/css/parent-panel.css';
            $js  = STP_PATH . 'public/js/parent-panel.js';
            wp_enqueue_style( 'stp-parent-panel', STP_URL . 'public/css/parent-panel.css', [], file_exists( $css ) ? filemtime( $css ) : STP_VERSION );
            wp_enqueue_script( 'stp-parent-panel', STP_URL . 'public/js/parent-panel.js', [], file_exists( $js ) ? filemtime( $js ) : STP_VERSION, true );
        }
    }

    public static function garden( $atts ): string {
        if ( ! is_user_logged_in() ) {
            return '<section class="stp-garden"><div class="stp-g-msg"><p>برای دیدن باغت اول وارد شو.</p><a class="stp-g-btn" href="' . esc_url( wp_login_url( get_permalink() ?: home_url( '/' ) ) ) . '">ورود</a></div></section>';
        }
        self::assets( 'garden' );
        $a = shortcode_atts( [ 'course_url' => '', 'lesson_url' => '' ], $atts, 'stp_garden' );
        $attrs = [
            'class'    => 'stp-garden',
            'data-api' => esc_url( rest_url( 'stp/v2/garden' ) ),
            'data-nonce'=> wp_create_nonce( 'wp_rest' ),
        ];
        if ( $a['course_url'] !== '' ) $attrs['data-course-url'] = sanitize_text_field( $a['course_url'] );
        if ( $a['lesson_url'] !== '' ) $attrs['data-lesson-url'] = sanitize_text_field( $a['lesson_url'] );
        $html = '<section';
        foreach ( $attrs as $key => $value ) $html .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
        return $html . '><div class="stp-g-msg"><p>در حال آماده کردن باغ… 🌱</p></div></section>';
    }

    public static function parent_panel( $atts ): string {
        if ( ! is_user_logged_in() ) return '<section class="stp-parent-panel"><p class="stp-parent-panel__message">برای دیدن پنل والدین باید وارد شوید.</p></section>';
        $user = wp_get_current_user();
        if ( ! in_array( 'stp_parent', (array) $user->roles, true ) && ! current_user_can( 'manage_options' ) ) {
            return '<section class="stp-parent-panel"><p class="stp-parent-panel__message">این پنل فقط برای والدین و مدیران در دسترس است.</p></section>';
        }
        self::assets( 'parent' );
        $a = shortcode_atts( [ 'student_id' => '0' ], $atts, 'stp_parent_panel' );
        $student_id = absint( $a['student_id'] );
        if ( ! $student_id ) return '<section class="stp-parent-panel"><p class="stp-parent-panel__message">برای نمایش گزارش، شناسهٔ دانش‌آموز مجاز را در shortcode مشخص کنید.</p></section>';
        $root = 'stp-parent-panel-' . wp_rand( 1000, 999999 );
        ob_start();
        ?>
        <section id="<?php echo esc_attr( $root ); ?>" class="stp-parent-panel" data-api="<?php echo esc_url( rest_url( 'stp/v2/garden/habits' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-student-id="<?php echo esc_attr( $student_id ); ?>" aria-labelledby="<?php echo esc_attr( $root ); ?>-title">
            <header class="stp-parent-panel__header"><div><p class="stp-parent-panel__eyebrow">باغ شخصی</p><h2 id="<?php echo esc_attr( $root ); ?>-title">رشد عادت‌ها</h2></div><span class="stp-parent-panel__status" data-status role="status" aria-live="polite">در حال دریافت…</span></header>
            <div class="stp-parent-panel__metrics" data-metrics hidden>
                <div class="stp-parent-panel__metric stp-parent-panel__metric--days"><div class="stp-parent-panel__metric-heading"><span>روزهای مرور ثبت‌شده</span><strong data-days>۰</strong></div><div class="stp-parent-panel__bar" role="progressbar" aria-label="روزهای مرور ثبت‌شده؛ نمایش تا ۱۰۰ روز" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-days-bar><span></span></div><p data-days-caption>نوار تا ۱۰۰ روز نمایش داده می‌شود.</p></div>
                <div class="stp-parent-panel__metric stp-parent-panel__metric--streak"><span>استریک مرور</span><strong data-streak>۰</strong><small>روز پیاپی</small></div>
                <div class="stp-parent-panel__metric stp-parent-panel__metric--ratio"><div class="stp-parent-panel__metric-heading"><span>عمل به پیمان</span><strong data-ratio>۰٪</strong></div><div class="stp-parent-panel__bar" role="progressbar" aria-label="نسبت عمل به پیمان" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-ratio-bar><span></span></div></div>
            </div>
            <div class="stp-parent-panel__charts" data-charts hidden><canvas data-days-chart height="160"></canvas><canvas data-ratio-chart height="160"></canvas></div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
