<?php
/** STP_Audit_Admin — داشبورد خطا و audit trail برای مدیر پلتفرم. */
defined( 'ABSPATH' ) || exit;

class STP_Audit_Admin {
    public static function init(): void {
        add_action( 'admin_menu', [ __CLASS__, 'register_menu' ] );
    }

    public static function register_menu(): void {
        // این ابزار از صفحهٔ «ابزارهای تخصصی مدیر» باز می‌شود؛ route مستقیم حفظ است.
    }

    public static function page(): void {
        if ( ! current_user_can( 'manage_stp_users' ) && ! current_user_can( 'manage_options' ) ) wp_die( 'دسترسی ندارید.' );
        $hours = max( 1, min( 720, intval( $_GET['hours'] ?? 24 ) ) );
        $summary = class_exists('STP_Observability') ? STP_Observability::summary( $hours ) : [ 'total'=>0, 'errors'=>0, 'warnings'=>0 ];
        $rows = class_exists('STP_Observability') ? STP_Observability::recent( 100 ) : [];
        ?>
        <div class="wrap" dir="rtl">
            <h1>🧭 خطاها و Audit Trail</h1>
            <p>رویدادهای ساختاریافتهٔ مسیرهای حساس افزونه؛ payloadهای خصوصی در این صفحه نمایش داده نمی‌شوند.</p>
            <form method="get" style="margin:14px 0">
                <input type="hidden" name="page" value="stp-audit">
                <label>بازهٔ زمانی: <select name="hours">
                    <?php foreach ( [1=>'۱ ساعت',24=>'۲۴ ساعت',72=>'۳ روز',168=>'۷ روز',720=>'۳۰ روز'] as $value=>$label ) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($hours,$value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <?php submit_button( 'به‌روزرسانی', 'secondary', '', false ); ?>
            </form>
            <div style="display:flex;gap:12px;margin:18px 0;flex-wrap:wrap">
                <?php self::metric( 'کل رویدادها', $summary['total'], '#1A4331' ); ?>
                <?php self::metric( 'خطاهای critical/error', $summary['errors'], '#b3261e' ); ?>
                <?php self::metric( 'هشدارها', $summary['warnings'], '#9a6700' ); ?>
            </div>
            <table class="widefat striped"><thead><tr><th>ID</th><th>زمان</th><th>سطح</th><th>Event</th><th>کاربر</th><th>Request ID</th><th>Object</th><th>Context امن</th></tr></thead><tbody>
            <?php if ( ! $rows ) : ?><tr><td colspan="8">رویدادی ثبت نشده است.</td></tr><?php endif; ?>
            <?php foreach ( $rows as $row ) : $context = json_decode( (string) $row->context_json, true ); if ( ! is_array($context) ) $context = []; ?>
                <tr>
                    <td><?php echo (int) $row->id; ?></td><td><?php echo esc_html($row->created_at); ?></td>
                    <td><strong style="color:<?php echo in_array($row->level,['error','critical'],true)?'#b3261e':($row->level==='warning'?'#9a6700':'#1A4331'); ?>"><?php echo esc_html($row->level); ?></strong></td>
                    <td><code><?php echo esc_html($row->event_name); ?></code></td><td><?php echo (int) $row->user_id; ?></td>
                    <td><code><?php echo esc_html(substr((string)$row->request_id,0,18)); ?></code></td>
                    <td><?php echo esc_html($row->object_type . ( $row->object_id ? ':' . $row->object_id : '' )); ?></td>
                    <td><code><?php echo esc_html(wp_json_encode($context, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)); ?></code></td>
                </tr>
            <?php endforeach; ?></tbody></table>
        </div>
        <?php
    }

    private static function metric( string $label, int $value, string $color ): void {
        echo '<div style="min-width:180px;padding:16px 20px;border-top:4px solid '.esc_attr($color).';background:#f5f7f6"><strong style="display:block;font-size:28px;color:'.esc_attr($color).'">'.number_format_i18n($value).'</strong><span>'.esc_html($label).'</span></div>';
    }
}
