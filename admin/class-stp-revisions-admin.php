<?php
defined( 'ABSPATH' ) || exit;

class STP_Revisions_Admin {
    public static function init(): void {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
        add_action( 'admin_post_stp_revision_rollback', [ __CLASS__, 'rollback' ] );
        add_action( 'admin_post_stp_revision_decision', [ __CLASS__, 'decision' ] );
    }

    public static function menu(): void {
        // این ابزار از صفحهٔ «ابزارهای تخصصی مدیر» باز می‌شود؛ route مستقیم حفظ است.
    }

    public static function rollback(): void {
        if ( ! current_user_can('stp_validate_content') && ! current_user_can('manage_stp_users') && ! current_user_can('manage_options') ) wp_die('دسترسی ندارید');
        check_admin_referer( 'stp_revision_rollback' );
        $target = absint( $_POST['target_revision_id'] ?? 0 );
        $new_id = STP_Content_Revisions::rollback( $target, sanitize_textarea_field( wp_unslash($_POST['note'] ?? '') ) );
        $revision = STP_Content_Revisions::get_revision( $target );
        $lesson_id = $revision ? (int)$revision->lesson_id : 0;
        $url = admin_url( 'admin.php?page=stp-revisions&lesson_id=' . $lesson_id . '&rolled_back=' . ( is_wp_error($new_id) ? 0 : 1 ) );
        wp_safe_redirect( $url ); exit;
    }

    /** تصمیم انسانی روی revision مشخص؛ محتوای approved قبلی overwrite نمی‌شود. */
    public static function decision(): void {
        if ( ! current_user_can('stp_validate_content') && ! current_user_can('manage_stp_users') && ! current_user_can('manage_options') ) wp_die('دسترسی ندارید');
        check_admin_referer( 'stp_revision_decision' );
        $revision_id = absint( $_POST['revision_id'] ?? 0 );
        $decision    = sanitize_key( $_POST['decision'] ?? '' );
        $note        = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
        if ( in_array( $decision, [ 'needs_edit', 'reject' ], true ) && $note === '' ) wp_die('برای رد یا نیازمند اصلاح، یادداشت الزامی است.');
        $ok = $revision_id && class_exists('STP_Content_Revisions')
            ? STP_Content_Revisions::transition( $revision_id, $decision, $note )
            : false;
        $revision = $revision_id ? STP_Content_Revisions::get_revision( $revision_id ) : null;
        $lesson_id = $revision ? (int) $revision->lesson_id : 0;
        wp_safe_redirect( admin_url( 'admin.php?page=stp-revisions&lesson_id=' . $lesson_id . '&decision=' . ( $ok ? 'saved' : 'failed' ) ) );
        exit;
    }

    public static function page(): void {
        if ( ! current_user_can('stp_validate_content') && ! current_user_can('manage_stp_users') && ! current_user_can('manage_options') ) wp_die('دسترسی ندارید');
        $lesson_id = absint( $_GET['lesson_id'] ?? 0 );
        if ( ! $lesson_id ) { echo '<div class="wrap" dir="rtl"><h1>نسخه‌های محتوا</h1><p>شناسهٔ lesson را برای مشاهدهٔ تاریخچه انتخاب کنید.</p></div>'; return; }
        $rows = STP_Content_Revisions::list_revisions( $lesson_id );
        $left_id = absint($_GET['left'] ?? 0); $right_id = absint($_GET['right'] ?? 0);
        $comparison = ( $left_id && $right_id ) ? STP_Content_Revisions::compare($left_id,$right_id) : [];
        ?>
        <div class="wrap" dir="rtl"><h1>🧬 تاریخچه و مقایسهٔ نسخه‌ها</h1>
        <?php if ( isset($_GET['rolled_back']) ) : ?><div class="notice notice-success"><p>Rollback با ساخت revision جدید انجام شد؛ تاریخچهٔ قبلی overwrite نشده است.</p></div><?php endif; ?>
        <?php if ( isset($_GET['decision']) ) : ?><div class="notice notice-<?php echo $_GET['decision'] === 'saved' ? 'success' : 'error'; ?>"><p><?php echo $_GET['decision'] === 'saved' ? 'تصمیم روی revision مشخص ثبت شد.' : 'ثبت تصمیم ناموفق بود.'; ?></p></div><?php endif; ?>
        <p>Lesson #<?php echo $lesson_id; ?> — نسخهٔ عمومی همیشه از آخرین revision approved خوانده می‌شود.</p>
        <table class="widefat striped"><thead><tr><th>Revision</th><th>شماره</th><th>وضعیت</th><th>ایجادکننده</th><th>یادداشت</th><th>مقایسه</th><th>Rollback</th></tr></thead><tbody>
        <?php foreach ( $rows as $row ) : ?><tr><td>#<?php echo (int)$row->id; ?></td><td><?php echo (int)$row->revision_no; ?></td><td><?php echo esc_html($row->state); ?></td><td><?php echo (int)$row->created_by; ?></td><td><?php echo esc_html($row->review_note); ?></td>
        <td><form method="get"><input type="hidden" name="page" value="stp-revisions"><input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>"><select name="left"><?php self::options($rows,$left_id); ?></select><select name="right"><?php self::options($rows,$right_id); ?></select><button class="button">مقایسه</button></form></td>
        <td>
        <?php if ( in_array($row->state,['pending','needs_reapproval'],true) ) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:8px"><?php wp_nonce_field('stp_revision_decision'); ?><input type="hidden" name="action" value="stp_revision_decision"><input type="hidden" name="revision_id" value="<?php echo (int)$row->id; ?>"><textarea name="note" rows="2" placeholder="یادداشت ناظر؛ برای رد یا اصلاح الزامی" style="width:100%;margin-bottom:4px"></textarea><button class="button button-primary" name="decision" value="approve">تأیید همین نسخه</button> <button class="button" name="decision" value="needs_edit">نیازمند اصلاح</button> <button class="button" name="decision" value="reject">رد</button></form><?php endif; ?>
        <?php if ( in_array($row->state,['approved','superseded'],true) ) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('یک revision جدید از این نسخه ساخته شود؟');"><?php wp_nonce_field('stp_revision_rollback'); ?><input type="hidden" name="action" value="stp_revision_rollback"><input type="hidden" name="target_revision_id" value="<?php echo (int)$row->id; ?>"><button class="button">بازگردانی به این نسخه</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
        <?php if ( $comparison ) : ?><h2>مقایسه #<?php echo (int)$comparison['left']->id; ?> با #<?php echo (int)$comparison['right']->id; ?></h2><table class="widefat"><thead><tr><th>فیلد</th><th>نسخهٔ چپ</th><th>نسخهٔ راست</th></tr></thead><tbody><?php foreach($comparison['fields'] as $field=>$values): ?><tr><th><?php echo esc_html($field); ?> <?php echo $values['changed'] ? '<span style="color:#b3261e">تغییر کرده</span>' : '<span style="color:#1A4331">بدون تغییر</span>'; ?></th><td><pre style="max-height:260px;overflow:auto;white-space:pre-wrap"><?php echo esc_html($values['left']); ?></pre></td><td><pre style="max-height:260px;overflow:auto;white-space:pre-wrap"><?php echo esc_html($values['right']); ?></pre></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
        <?php
    }
    private static function options( array $rows, int $selected ): void { echo '<option value="0">— انتخاب —</option>'; foreach($rows as $row) echo '<option value="'.(int)$row->id.'" '.selected($selected,(int)$row->id,false).'>#'.(int)$row->id.' / '.esc_html($row->state).'</option>'; }
}
