<?php
/** پیام‌های ناظر و تولیدکننده؛ گفت‌وگوی محدود به دوره و بدون اطلاعات حساس. */
defined('ABSPATH') || exit;
class STP_Validator_Messages {
    public static function init(): void { add_action('admin_post_stp_validator_message', [__CLASS__, 'send']); }
    private static function key(int $uid): string { return 'stp_validator_messages_'.$uid; }
    private static function allowed(int $uid, int $course_id): ?object {
        global $wpdb;
        $course = $wpdb->get_row($wpdb->prepare("SELECT id,created_by,title FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id));
        if (!$course) return null;
        if ((int)$course->created_by === $uid || current_user_can('manage_stp_users')) return $course;
        if (current_user_can('stp_validate_content')) {
            $status = $wpdb->get_var($wpdb->prepare("SELECT validation_status FROM {$wpdb->prefix}stp_courses WHERE id=%d", $course_id));
            if (in_array($status, ['pending','needs_reapproval','needs_edit','approved','rejected'], true)) return $course;
        }
        return null;
    }
    public static function send(): void {
        if (!is_user_logged_in()) wp_die('وارد نشده‌اید');
        check_admin_referer('stp_validator_message');
        $uid = get_current_user_id(); $course_id = absint($_POST['course_id'] ?? 0);
        $body = sanitize_textarea_field($_POST['message'] ?? ''); $course = self::allowed($uid, $course_id);
        if (!$course || strlen($body) < 2 || strlen($body) > 2000) wp_die('پیام یا دوره نامعتبر است.');
        $to = ((int)$course->created_by === $uid) ? absint($_POST['to_user'] ?? 0) : (int)$course->created_by;
        if (!$to || $to === $uid) wp_die('گیرنده پیام نامعتبر است.');
        $record = ['course_id'=>$course_id,'from'=>$uid,'to'=>$to,'message'=>$body,'at'=>current_time('mysql'),'read'=>false];
        foreach ([$uid,$to] as $owner) { $items=get_user_meta($owner,self::key($owner),true); $items=is_array($items)?$items:[]; array_unshift($items,$record); update_user_meta($owner,self::key($owner),array_slice($items,0,100)); }
        if (class_exists('STP_Notify')) STP_Notify::push($to,'💬 پیام دربارهٔ دوره',mb_substr($body,0,120),'info',function_exists('stp_app_url') ? stp_app_url('messages') : home_url('/'));
        wp_safe_redirect(wp_get_referer() ?: home_url('/')); exit;
    }
    public static function screen(int $uid): void {
        global $wpdb; $items=get_user_meta($uid,self::key($uid),true); $items=is_array($items)?$items:[];
        echo '<h4 style="color:var(--stp-green-dd)">💬 پیام‌ها</h4><p style="font-size:12px;color:var(--stp-muted)">گفت‌وگوی کاری دربارهٔ دوره‌ها؛ هر پیام به همان دوره و طرف گفت‌وگو محدود است.</p>';
        $seen=[];
        foreach ($items as $m) {
            $cid=(int)($m['course_id']??0); if(isset($seen[$cid])) continue; $seen[$cid]=true;
            $course=$wpdb->get_row($wpdb->prepare("SELECT id,title,created_by FROM {$wpdb->prefix}stp_courses WHERE id=%d",$cid)); if(!$course) continue;
            $other=(int)($m['from']??0)===$uid?(int)($m['to']??0):(int)($m['from']??0); $u=get_userdata($other);
            echo '<div class="stp-c-card"><strong>📚 '.esc_html($course->title).'</strong><div style="font-size:12px;color:var(--stp-muted);margin:4px 0">با: '.esc_html($u?$u->display_name:'کاربر').'</div>';
            echo '<div style="font-size:13px;white-space:pre-wrap">'.esc_html($m['message']??'').'</div><small style="color:var(--stp-muted)">'.esc_html($m['at']??'').'</small>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:8px"><input type="hidden" name="action" value="stp_validator_message"><input type="hidden" name="course_id" value="'.$cid.'"><input type="hidden" name="to_user" value="'.$other.'">'.wp_nonce_field('stp_validator_message','_wpnonce',true,false).'<textarea name="message" rows="2" required placeholder="پاسخ کوتاه دربارهٔ همین دوره" style="width:100%;padding:7px"></textarea><button class="stp-c-btn" style="margin-top:5px">ارسال پیام</button></form></div>';
        }
        if (!$seen) echo '<div class="stp-c-card" style="color:var(--stp-muted)">هنوز گفت‌وگویی ثبت نشده است.</div>';
        if (current_user_can('stp_validate_content')) {
            $courses=$wpdb->get_results("SELECT id,title,created_by FROM {$wpdb->prefix}stp_courses WHERE validation_status IN ('pending','needs_reapproval','needs_edit') ORDER BY id DESC LIMIT 30")?:[];
            echo '<div class="stp-c-card"><h4>✉️ پیام تازه به تولیدکننده</h4><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="stp_validator_message">'.wp_nonce_field('stp_validator_message','_wpnonce',true,false).'<select name="course_id" required style="width:100%;padding:7px;margin-bottom:6px"><option value="">انتخاب دوره</option>';
            foreach($courses as $c) echo '<option value="'.(int)$c->id.'">'.esc_html($c->title).'</option>';
            echo '</select><textarea name="message" rows="3" required placeholder="سؤال یا اصلاح لازم را بنویسید" style="width:100%;padding:7px"></textarea><button class="stp-c-btn" style="margin-top:6px">ارسال به تولیدکننده</button></form></div>';
        }
        update_user_meta($uid,self::key($uid),array_map(function($m){$m['read']=true;return $m;},$items));
    }
}
