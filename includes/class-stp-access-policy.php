<?php
/**
 * STP_Access_Policy — مرجع واحد برای انتشار محتوا، دسترسی enrollment و unlock.
 */
defined( 'ABSPATH' ) || exit;

class STP_Access_Policy {
    /**
     * شرط واحد انتشار محتوا — «آیا این درس برای دانش‌آموزِ تازه قابل عرضه است؟»
     *
     * شکاف #۸: فقط شرط `c.listed=1` اضافه شد و بقیهٔ عبارت دست‌نخورده ماند.
     *
     * این تابع مرجع «عرضهٔ تازه» است: بازارچه، خرید درس، و فهرست درس‌های
     * قابل ثبت‌نام. عمداً در `can_student_access_lesson()` استفاده **نمی‌شود**
     * (به آن تابع نگاه کنید) تا «توقف» دانش‌آموزِ وسط دوره را بیرون نیندازد.
     *
     * عمداً شرط «درسِ مستقلاً approved حتی اگر دوره approved نباشد» حفظ شد؛
     * آن یک مسیر بازبینیِ درسی مستقل است و تغییرش خارج از دامنهٔ شکاف #۸ بود.
     */
    public static function publishable_sql( string $alias = 'l', string $course_alias = 'c' ): string {
        return "{$alias}.status='active' AND {$course_alias}.listed=1 AND ({$alias}.validation_status='approved' OR ({$alias}.validation_status='draft' AND {$course_alias}.validation_status='approved'))";
    }

    /**
     * شرط دسترسی دانش‌آموزی که از قبل enrolled است — «توقف» را نادیده می‌گیرد.
     *
     * چرا جدا از publishable_sql؟ «توقف» یک تصمیم عملیاتی برای عرضهٔ تازه است،
     * نه ابطال دسترسی. اگر listed=0 دسترسی جاری را هم قطع می‌کرد:
     *   • دانش‌آموزِ وسط دوره بی‌دلیل بیرون می‌افتاد؛
     *   • ارسال تأمل او در STP_Reflection_DB::save_reflection() بی‌صدا
     *     رد می‌شد (تابع فقط false برمی‌گرداند و خطایی نشان داده نمی‌شود)؛
     *   • خرید انجام‌شدهٔ قبلی عملاً بی‌ارزش می‌شد.
     *
     * پس اینجا فقط وضعیت تأیید محتوا ملاک است، نه listed.
     */
    public static function enrolled_access_sql( string $alias = 'l', string $course_alias = 'c' ): string {
        return "{$alias}.status='active' AND ({$alias}.validation_status='approved' OR ({$alias}.validation_status='draft' AND {$course_alias}.validation_status='approved'))";
    }

    public static function is_lesson_publishable( int $lesson_id ): bool {
        global $wpdb;
        $key = STP_Cache::key('publishable', $lesson_id); $found = false; $cached = STP_Cache::get($key, $found);
        if ( $found ) return (bool)$cached;
        $value = (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lessons l JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id WHERE l.id=%d AND " . self::publishable_sql(), $lesson_id
        ) );
        STP_Cache::set($key, $value, 120); return $value;
    }

    public static function get_publishable_lessons( int $course_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT l.* FROM {$wpdb->prefix}stp_lessons l JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id WHERE l.course_id=%d AND " . self::publishable_sql() . " ORDER BY l.lesson_number ASC",
            $course_id
        ) ) ?: [];
    }

    public static function can_student_access_lesson( int $student_id, int $enrollment_id, int $lesson_id ): bool {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress lp
             JOIN {$wpdb->prefix}stp_enrollments e ON e.id=lp.enrollment_id
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=lp.lesson_id
             JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id
             WHERE lp.enrollment_id=%d AND lp.student_id=%d AND lp.lesson_id=%d
               AND e.status='active' AND " . self::enrolled_access_sql(), $enrollment_id, $student_id, $lesson_id
        ) );
    }

    public static function can_unlock( int $student_id, int $lesson_id ): bool {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}stp_lesson_progress lp
             JOIN {$wpdb->prefix}stp_enrollments e ON e.id=lp.enrollment_id
             JOIN {$wpdb->prefix}stp_lessons l ON l.id=lp.lesson_id
             JOIN {$wpdb->prefix}stp_courses c ON c.id=l.course_id
             WHERE lp.lesson_id=%d AND lp.student_id=%d AND lp.status='pending_unlock'
               AND e.status='active' AND " . self::enrolled_access_sql(), $lesson_id, $student_id
        ) );
    }

    public static function can_public_read( int $lesson_id ): bool {
        return self::is_lesson_publishable( $lesson_id ) && class_exists( 'STP_Content_Revisions' ) && (bool) STP_Content_Revisions::get_approved_revision( $lesson_id );
    }
}
