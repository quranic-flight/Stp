<?php
/**
 * STP_Student_Profile — منبع واحد داده‌های حداقلی دانش‌آموز و رضایت والد.
 *
 * این برش عمداً جدول تازه نمی‌سازد: usermeta برای داده‌های یک‌به‌یک پروفایل
 * کافی است و مسیرهای خواندن قدیمیِ stp_age/stp_gender را حفظ می‌کند.
 */
defined( 'ABSPATH' ) || exit;

class STP_Student_Profile {

    public const META_BIRTH_DATE = 'stp_birth_date';
    public const META_AGE        = 'stp_age';
    public const META_GENDER     = 'stp_gender';
    public const META_CONSENT   = 'stp_parent_consent';

    public static function init(): void {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
        add_action( 'admin_post_stp_save_student_profile', [ __CLASS__, 'handle_save_profile' ] );
        add_action( 'admin_post_stp_save_parent_consent', [ __CLASS__, 'handle_save_consent' ] );
        add_shortcode( 'stp_student_profile', [ __CLASS__, 'shortcode_profile' ] );
        add_shortcode( 'stp_parent_consent', [ __CLASS__, 'shortcode_parent_consent' ] );
    }

    public static function register_routes(): void {
        register_rest_route( 'stp/v2', '/me/profile', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'rest_get_profile' ],
            'permission_callback' => [ __CLASS__, 'rest_permission' ],
        ] );
        register_rest_route( 'stp/v2', '/me/profile', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'rest_save_profile' ],
            'permission_callback' => [ __CLASS__, 'rest_permission' ],
        ] );
        register_rest_route( 'stp/v2', '/students/(?P<id>\d+)/consent', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'rest_save_consent' ],
            'permission_callback' => [ __CLASS__, 'rest_permission' ],
        ] );
    }

    public static function rest_permission(): bool {
        return is_user_logged_in() && get_current_user_id() > 0;
    }

    /** @return array{birth_date:string,age:?int,gender:string,consent:string,may_record:bool} */
    public static function get( int $user_id ): array {
        $birth_date = self::normalize_birth_date( get_user_meta( $user_id, self::META_BIRTH_DATE, true ) );
        $age = $birth_date !== '' ? self::age_from_birth_date( $birth_date ) : null;
        $gender = self::normalize_gender( get_user_meta( $user_id, self::META_GENDER, true ) );
        $consent = self::consent_status( $user_id );

        return [
            'birth_date'  => $birth_date,
            'age'         => $age,
            'gender'      => $gender,
            'consent'     => $consent,
            'may_record'  => $consent === 'granted',
        ];
    }

    /**
     * ذخیرهٔ پروفایل خود کاربر. سن هرگز از ورودی خام گرفته نمی‌شود؛ از تاریخ تولد
     * محاسبه و به‌عنوان cache سازگار در stp_age نگه‌داری می‌شود.
     * @return true|WP_Error
     */
    public static function save_self( int $user_id, $birth_date, $gender ) {
        if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
            return new WP_Error( 'invalid_user', 'کاربر معتبر نیست.' );
        }
        $birth_date = self::normalize_birth_date( $birth_date );
        if ( $birth_date === '' ) {
            return new WP_Error( 'invalid_birth_date', 'تاریخ تولد باید به‌صورت معتبر وارد شود.' );
        }
        $gender = self::normalize_gender( $gender );
        update_user_meta( $user_id, self::META_BIRTH_DATE, $birth_date );
        update_user_meta( $user_id, self::META_AGE, self::age_from_birth_date( $birth_date ) );
        if ( $gender === '' ) {
            delete_user_meta( $user_id, self::META_GENDER );
        } else {
            update_user_meta( $user_id, self::META_GENDER, $gender );
        }
        return true;
    }

    /** آیا این والد رابطهٔ فعال با این دانش‌آموز دارد؟ */
    public static function can_manage_consent( int $parent_id, int $student_id ): bool {
        if ( $parent_id < 1 || $student_id < 1 ) return false;
        if ( user_can( $parent_id, 'manage_stp_users' ) ) return true;
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND student_id=%d AND status='active'",
            $parent_id, $student_id
        ) );
    }

    /** @return true|WP_Error */
    public static function save_consent( int $actor_id, int $student_id, $status ) {
        if ( ! self::can_manage_consent( $actor_id, $student_id ) ) {
            return new WP_Error( 'forbidden', 'این والد به اطلاعات این دانش‌آموز دسترسی ندارد.' );
        }
        $status = sanitize_key( (string) $status );
        if ( ! in_array( $status, [ 'granted', 'denied', 'unset' ], true ) ) {
            return new WP_Error( 'invalid_consent', 'وضعیت رضایت معتبر نیست.' );
        }
        if ( $status === 'unset' ) {
            delete_user_meta( $student_id, self::META_CONSENT );
            return true;
        }
        update_user_meta( $student_id, self::META_CONSENT, [
            'status'     => $status,
            'granted_by' => $actor_id,
            'updated_at' => current_time( 'mysql', true ),
        ] );
        return true;
    }

    public static function consent_status( int $student_id ): string {
        $raw = get_user_meta( $student_id, self::META_CONSENT, true );
        $status = is_array( $raw ) ? (string) ( $raw['status'] ?? '' ) : (string) $raw;
        return in_array( $status, [ 'granted', 'denied', 'unset' ], true ) ? $status : 'unset';
    }

    public static function may_record( int $student_id ): bool {
        return self::consent_status( $student_id ) === 'granted';
    }

    /**
     * قاعدهٔ مشترک ثبت‌نام. دورهٔ mixed به جنسیت نیاز ندارد؛ دورهٔ محدود برای
     * سن نامعلوم اجازهٔ عبور خاموش نمی‌دهد.
     * @return array{ok:bool,code:string}
     */
    public static function enrollment_gate( int $student_id, string $course_gender ): array {
        $course_gender = self::normalize_gender( $course_gender );
        if ( $course_gender === '' || $course_gender === 'mixed' ) return [ 'ok' => true, 'code' => '' ];
        $profile = self::get( $student_id );
        if ( $profile['age'] === null ) return [ 'ok' => false, 'code' => 'birth_date_required' ];
        if ( $profile['age'] >= 13 && ( $profile['gender'] === '' || $profile['gender'] === 'unknown' ) ) {
            return [ 'ok' => false, 'code' => 'gender_required' ];
        }
        if ( $profile['age'] >= 13 && $profile['gender'] !== $course_gender ) {
            return [ 'ok' => false, 'code' => 'gender_mismatch' ];
        }
        return [ 'ok' => true, 'code' => '' ];
    }

    public static function normalize_birth_date( $value ): string {
        $value = sanitize_text_field( (string) $value );
        $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
        $errors = DateTimeImmutable::getLastErrors();
        if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d' ) !== $value ) return '';
        $today = new DateTimeImmutable( 'today' );
        if ( $date > $today ) return '';
        return $value;
    }

    public static function age_from_birth_date( string $birth_date ): int {
        try {
            $birth = new DateTimeImmutable( $birth_date );
            return max( 0, (int) $birth->diff( new DateTimeImmutable( 'today' ) )->y );
        } catch ( Exception $e ) {
            return 0;
        }
    }

    public static function normalize_gender( $value ): string {
        $value = sanitize_key( (string) $value );
        return in_array( $value, [ 'male', 'female', 'mixed', 'unknown' ], true ) ? $value : '';
    }

    public static function rest_get_profile( WP_REST_Request $request ): WP_REST_Response {
        return new WP_REST_Response( [ 'ok' => true, 'data' => self::get( get_current_user_id() ) ], 200 );
    }

    public static function rest_save_profile( WP_REST_Request $request ) {
        $result = self::save_self( get_current_user_id(), $request->get_param( 'birth_date' ), $request->get_param( 'gender' ) );
        if ( is_wp_error( $result ) ) return $result;
        return new WP_REST_Response( [ 'ok' => true, 'data' => self::get( get_current_user_id() ) ], 200 );
    }

    public static function rest_save_consent( WP_REST_Request $request ) {
        $result = self::save_consent( get_current_user_id(), (int) $request['id'], $request->get_param( 'status' ) );
        if ( is_wp_error( $result ) ) return $result;
        return new WP_REST_Response( [ 'ok' => true, 'status' => self::consent_status( (int) $request['id'] ) ], 200 );
    }

    public static function handle_save_profile(): void {
        if ( ! is_user_logged_in() ) wp_die( 'وارد نشده‌اید.' );
        check_admin_referer( 'stp_save_student_profile' );
        $result = self::save_self( get_current_user_id(), $_POST['birth_date'] ?? '', $_POST['gender'] ?? '' );
        self::redirect_form_result( $result );
    }

    public static function handle_save_consent(): void {
        if ( ! is_user_logged_in() ) wp_die( 'وارد نشده‌اید.' );
        check_admin_referer( 'stp_save_parent_consent' );
        $result = self::save_consent( get_current_user_id(), (int) ( $_POST['student_id'] ?? 0 ), $_POST['status'] ?? '' );
        self::redirect_form_result( $result );
    }

    private static function redirect_form_result( $result ): void {
        $back = wp_get_referer() ?: home_url( '/' );
        $args = is_wp_error( $result )
            ? [ 'stp_profile_error' => $result->get_error_code() ]
            : [ 'stp_profile_saved' => 1 ];
        wp_safe_redirect( add_query_arg( $args, $back ) );
        exit;
    }

    public static function shortcode_profile(): string {
        if ( ! is_user_logged_in() ) return '<p>برای تنظیم پروفایل ابتدا وارد شوید.</p>';
        $profile = self::get( get_current_user_id() );
        ob_start();
        ?>
        <form class="stp-student-profile" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:480px;padding:18px;border:1px solid #dbe7d8;border-radius:14px;background:#fbfdf9">
            <input type="hidden" name="action" value="stp_save_student_profile">
            <?php wp_nonce_field( 'stp_save_student_profile' ); ?>
            <p><label for="stp-birth-date"><strong>تاریخ تولد</strong></label><br><input id="stp-birth-date" type="date" name="birth_date" value="<?php echo esc_attr( $profile['birth_date'] ); ?>" required></p>
            <p><label for="stp-gender"><strong>جنسیت</strong></label><br><select id="stp-gender" name="gender"><option value="">اعلام‌نشده</option><option value="male" <?php selected( $profile['gender'], 'male' ); ?>>پسر</option><option value="female" <?php selected( $profile['gender'], 'female' ); ?>>دختر</option></select></p>
            <p><button type="submit">ذخیرهٔ پروفایل</button></p>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    public static function shortcode_parent_consent( $atts ): string {
        if ( ! is_user_logged_in() ) return '<p>برای ثبت رضایت ابتدا وارد شوید.</p>';
        $atts = shortcode_atts( [ 'student_id' => 0 ], $atts, 'stp_parent_consent' );
        $student_id = (int) $atts['student_id'];
        if ( ! self::can_manage_consent( get_current_user_id(), $student_id ) ) return '<p>این ارتباط والد و دانش‌آموز تأیید نشده است.</p>';
        $status = self::consent_status( $student_id );
        ob_start();
        ?>
        <form class="stp-parent-consent" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:480px;padding:18px;border:1px solid #dbe7d8;border-radius:14px;background:#fbfdf9">
            <input type="hidden" name="action" value="stp_save_parent_consent"><input type="hidden" name="student_id" value="<?php echo (int) $student_id; ?>">
            <?php wp_nonce_field( 'stp_save_parent_consent' ); ?>
            <p><strong>رضایت ثبت نتیجهٔ فعالیت</strong></p><p style="line-height:1.9">بازی بدون رضایت هم اجرا می‌شود؛ با رضایت شما، نتیجهٔ فعالیت و تأمل‌های مجاز در گزارش رشد ثبت می‌شود.</p>
            <p><label><input type="radio" name="status" value="granted" <?php checked( $status, 'granted' ); ?>> اجازه می‌دهم نتیجهٔ فعالیت ثبت و گزارش شود.</label><br><label><input type="radio" name="status" value="denied" <?php checked( $status, 'denied' ); ?>> فعلاً اجازه نمی‌دهم.</label></p>
            <p><button type="submit">ذخیرهٔ انتخاب</button></p>
        </form>
        <?php
        return (string) ob_get_clean();
    }
}
