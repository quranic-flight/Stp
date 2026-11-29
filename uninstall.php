<?php
/**
 * uninstall.php — پاک‌سازی افزونه فقط با opt-in صریح.
 *
 * حذف افزونه به‌صورت پیش‌فرض داده‌های آموزشی، نقش‌ها و usermeta را حذف نمی‌کند.
 * برای حذف کامل، مدیر باید قبل از حذف یکی از این دو گزینه را فعال کند:
 * - option: stp_delete_data_on_uninstall = 1
 * - constant: STP_DELETE_DATA_ON_UNINSTALL = true
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$delete_data = ( defined( 'STP_DELETE_DATA_ON_UNINSTALL' ) && STP_DELETE_DATA_ON_UNINSTALL )
	|| get_option( 'stp_delete_data_on_uninstall', '0' ) === '1';

if ( ! $delete_data ) {
	/* حذف نکردن داده‌ها رفتار پیش‌فرض و قابل‌بازگشت است. */
	return;
}

global $wpdb;

$tables = [
	'stp_skills', 'stp_courses', 'stp_lessons', 'stp_lesson_revisions', 'stp_lesson_plans',
	'stp_enrollments', 'stp_lesson_progress', 'stp_lesson_clues', 'stp_reflections',
	'stp_report_events', 'stp_play_sessions', 'stp_progress_reviews', 'stp_rooms',
	'stp_room_members', 'stp_sessions', 'stp_attendance', 'stp_live_qa', 'stp_challenges',
	'stp_challenge_submissions', 'stp_idea_bank', 'stp_idea_votes', 'stp_open_questions',
	'stp_oq_responses', 'stp_relationships',
];

foreach ( $tables as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
}

$options = [
	'stp_db_version', 'stp_schema_migrations', 'stp_jitsi_domain', 'stp_video_provider',
	'stp_sms_enabled', 'stp_notify_coach', 'stp_notify_parent', 'stp_notify_student',
	'stp_pace_lock', 'stp_student_page_id', 'stp_parent_page_id', 'stp_join_page_id',
	'stp_idea_bank_page_id', 'stp_media_gc_days', 'stp_media_gc_last', 'stp_badge_shift_week',
	'stp_migration_324', 'stp_review_config', 'stp_delete_data_on_uninstall',
];
foreach ( $options as $opt ) {
	delete_option( $opt );
}

$roles = [ 'stp_student', 'stp_parent', 'stp_coach', 'stp_creator', 'stp_admin' ];
foreach ( $roles as $role ) {
	remove_role( $role );
}

$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'stp_%'" );

$hooks = [ 'stp_unlock_lesson', 'stp_session_reminder', 'stp_ask_parent_growth', 'stp_media_gc', 'stp_unlock_lesson' ];
foreach ( array_unique( $hooks ) as $hook ) {
	wp_clear_scheduled_hook( $hook );
}

/* فایل‌های uploads عمداً حذف نمی‌شوند؛ پاک‌سازی رسانه باید مسیر جداگانه و قابل‌تأیید داشته باشد. */
