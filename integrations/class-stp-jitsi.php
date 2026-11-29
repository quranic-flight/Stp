<?php
/**
 * STP_Jitsi_Integration — تنظیمات و راهنمای یکپارچه‌سازی Jitsi Meet
 *
 * دو گزینه:
 *   1. Jitsi self-hosted روی سرور خودتان (توصیه‌شده برای کنترل کامل)
 *   2. Whereby Embedded رایگان (اگر سرور محدودیت دارد)
 */
defined( 'ABSPATH' ) || exit;

class STP_Jitsi_Integration {

    public static function init(): void {
        add_action( 'admin_menu',              [ __CLASS__, 'add_settings_section' ] );
        add_action( 'admin_init',              [ __CLASS__, 'register_settings' ] );
    }

    public static function add_settings_section(): void {
        /* این بخش داخل صفحه تنظیمات اصلی افزونه نمایش می‌یابد */
        add_settings_section(
            'stp_jitsi_section',
            '🎤 تنظیمات ویدیوکنفرانس',
            [ __CLASS__, 'render_section_header' ],
            'stp-settings'
        );

        add_settings_field(
            'stp_video_provider',
            'سرویس ویدیو',
            [ __CLASS__, 'render_provider_field' ],
            'stp-settings',
            'stp_jitsi_section'
        );

        add_settings_field(
            'stp_jitsi_domain',
            'دامنه Jitsi',
            [ __CLASS__, 'render_domain_field' ],
            'stp-settings',
            'stp_jitsi_section'
        );

        add_settings_field(
            'stp_whereby_key',
            'کلید API Whereby',
            [ __CLASS__, 'render_whereby_field' ],
            'stp-settings',
            'stp_jitsi_section'
        );
    }

    public static function register_settings(): void {
        register_setting( 'stp_settings_group', 'stp_video_provider', [
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'jitsi_public',
        ]);
        register_setting( 'stp_settings_group', 'stp_jitsi_domain', [
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'meet.jit.si',
        ]);
        register_setting( 'stp_settings_group', 'stp_whereby_key', [
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ]);
        register_setting( 'stp_settings_group', 'stp_join_in_app', [
            'sanitize_callback' => function( $v ){ return $v ? '1' : '0'; },
            'default'           => '1',
        ]);
    }

    public static function render_section_header(): void {
        echo '<p style="direction:rtl;color:#555;font-size:13px">
            سه گزینه برای ویدیوکنفرانس وجود دارد — بسته به امکانات سرور خود انتخاب کنید.
        </p>';
    }

    public static function render_provider_field(): void {
        $v = get_option('stp_video_provider','jitsi_public');
        ?>
        <select name="stp_video_provider" id="stp_video_provider"
                onchange="stpToggleVideoFields(this.value)" style="min-width:220px">
            <option value="jitsi_public" <?php selected($v,'jitsi_public'); ?>>
                Jitsi رایگان عمومی (meet.jit.si)
            </option>
            <option value="jitsi_self" <?php selected($v,'jitsi_self'); ?>>
                Jitsi نصب روی سرور خودم
            </option>
            <option value="whereby" <?php selected($v,'whereby'); ?>>
                Whereby Embedded
            </option>
        </select>
        <script>
        function stpToggleVideoFields(v) {
            document.getElementById('stp-jitsi-domain-row').style.display =
                v.startsWith('jitsi') ? 'table-row' : 'none';
            document.getElementById('stp-whereby-row').style.display =
                v === 'whereby' ? 'table-row' : 'none';
        }
        document.addEventListener('DOMContentLoaded', function(){
            stpToggleVideoFields(document.getElementById('stp_video_provider').value);
        });
        </script>
        <?php
    }

    public static function render_domain_field(): void {
        $v = get_option('stp_jitsi_domain','meet.jit.si');
        $in_app = get_option('stp_join_in_app','1') === '1';
        ?>
        <tr id="stp-jitsi-domain-row">
            <input type="text" name="stp_jitsi_domain" value="<?php echo esc_attr($v); ?>"
                   class="regular-text" placeholder="meet.jit.si">
            <p class="description">
                اگر سرور خودتان دارید: jitsi.yoursite.com<br>
                برای نسخه رایگان عمومی: meet.jit.si
            </p>
            <p style="margin-top:10px">
                <label><input type="checkbox" name="stp_join_in_app" value="1" <?php checked($in_app); ?>>
                ورود به جلسه درونِ اپ باز شود (توصیه‌شده). اگر خاموش باشد، صفحه‌ی جدای <code>/stp-join/</code> استفاده می‌شود.</label>
            </p>
        </tr>
        <?php
    }

    public static function render_whereby_field(): void {
        $v = get_option('stp_whereby_key','');
        ?>
        <tr id="stp-whereby-row" style="display:none">
            <input type="text" name="stp_whereby_key" value="<?php echo esc_attr($v); ?>"
                   class="regular-text" placeholder="کلید API Whereby">
            <p class="description">
                از <a href="https://whereby.com/information/embedded" target="_blank">whereby.com</a>
                دریافت کنید — رایگان تا ۲۰۰۰ دقیقه در ماه
            </p>
        </tr>
        <?php
    }
}

add_action('init', ['STP_Jitsi_Integration','init']);


/*
 * ═══════════════════════════════════════════════════════════════════
 * راهنمای نصب Jitsi Meet روی سرور اختصاصی
 * ═══════════════════════════════════════════════════════════════════
 *
 * پیش‌نیاز سرور:
 *   - Ubuntu 20.04 یا 22.04
 *   - حداقل ۴GB RAM (۸GB توصیه‌شده)
 *   - دامنه مجزا مثل jitsi.yoursite.com
 *   - پورت‌های 80، 443، 4443 (TCP) و 10000 (UDP) باز باشند
 *
 * مراحل نصب:
 *
 * ۱. اضافه کردن مخزن Jitsi:
 *    curl https://download.jitsi.org/jitsi-key.gpg.key | sudo sh -c 'gpg --dearmor > /usr/share/keyrings/jitsi-keyring.gpg'
 *    echo 'deb [signed-by=/usr/share/keyrings/jitsi-keyring.gpg] https://download.jitsi.org stable/' | sudo tee /etc/apt/sources.list.d/jitsi-stable.list
 *
 * ۲. نصب:
 *    sudo apt update && sudo apt install -y jitsi-meet
 *    (در پرامپت، دامنه خود را وارد کنید: jitsi.yoursite.com)
 *    (گزینه Let's Encrypt را انتخاب کنید)
 *
 * ۳. محدود کردن ورود به اتاق (اختیاری ولی توصیه‌شده):
 *    فایل /etc/jitsi/jicofo/sip-communicator.properties را ویرایش کنید:
 *    org.jitsi.jicofo.auth.URL=XMPP:jitsi.yoursite.com
 *
 * ۴. ری‌استارت:
 *    sudo systemctl restart jitsi-videobridge2 jicofo prosody
 *
 * بعد از نصب:
 *   - در تنظیمات افزونه: «Jitsi نصب روی سرور خودم» انتخاب کنید
 *   - دامنه: jitsi.yoursite.com
 *
 * ═══════════════════════════════════════════════════════════════════
 * گزینه سریع‌تر: Whereby Embedded
 * ═══════════════════════════════════════════════════════════════════
 *
 * اگر سرور کافی ندارید:
 *   ۱. به whereby.com بروید و حساب Embedded بسازید
 *   ۲. کلید API را در تنظیمات افزونه وارد کنید
 *   ۳. رایگان تا ۲۰۰۰ دقیقه در ماه
 *   ۴. فقط یک <iframe> ساده است — هیچ نصبی لازم ندارد
 *
 * ═══════════════════════════════════════════════════════════════════
 */
