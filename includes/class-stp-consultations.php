<?php
/**
 * مشاورهٔ والد و مربی: گفتگو، توافق اعتبار/زمان، تأیید ناظر و نشست خصوصی Jitsi.
 * کسر اعتبار فقط پس از توافق دو طرف و تأیید ناظر انجام می‌شود.
 */
defined('ABSPATH') || exit;

class STP_Consultations {
    private const OPEN_STATUSES = ['pending','awaiting_parent','negotiating','awaiting_admin','approved'];

    public static function init(): void {
        add_action('admin_post_stp_consult_send_message', [__CLASS__, 'send_message']);
        add_action('admin_post_stp_consult_coach_offer', [__CLASS__, 'coach_offer']);
        add_action('admin_post_stp_consult_parent_decide', [__CLASS__, 'parent_decide']);
        add_action('admin_post_stp_consult_coach_decide', [__CLASS__, 'coach_decide']);
        add_action('admin_post_stp_consult_complete', [__CLASS__, 'complete_meeting']);
        add_action('admin_post_stp_consult_admin_decide', [__CLASS__, 'admin_decide']);
        add_action('wp_ajax_stp_consult_chat_poll', [__CLASS__, 'ajax_chat_poll']);
        add_action('admin_menu', [__CLASS__, 'admin_menu'], 35);
    }

    public static function request(int $requester = 0, int $student = 0, string $message = ''): array {
        global $wpdb;
        $requester = $requester ?: get_current_user_id();
        $student = $student ?: $requester;
        $message = trim($message);
        if (!$requester || !$student || $message === '') return ['ok'=>false,'msg'=>'موضوعِ مشاوره را بنویسید.'];
        if (!class_exists('STP_Authorization') || (!STP_Authorization::can_view_student($requester, $student) && $requester !== $student)) {
            return ['ok'=>false,'msg'=>'دسترسی به این دانش‌آموز مجاز نیست.'];
        }
        $coach = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT coach_id FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND status='active' AND coach_id>0 ORDER BY enrolled_at DESC LIMIT 1", $student));
        if (!$coach) return ['ok'=>false,'msg'=>'مربیِ فعال پیدا نشد.'];
        $statuses = implode("','", self::OPEN_STATUSES);
        $exists = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}stp_consultations WHERE requester_id=%d AND student_id=%d AND coach_id=%d AND status IN ('{$statuses}') LIMIT 1",
            $requester, $student, $coach));
        if ($exists) return ['ok'=>false,'msg'=>'یک گفتگوی مشاورهٔ باز از قبل دارید؛ از همان گفتگو ادامه دهید.'];
        $now = current_time('mysql');
        $ok = $wpdb->insert($wpdb->prefix.'stp_consultations', [
            'requester_id'=>$requester, 'student_id'=>$student, 'coach_id'=>$coach,
            'message'=>self::clip($message,1000), 'status'=>'pending', 'price'=>0, 'offer_by'=>'',
            'created_at'=>$now, 'updated_at'=>$now,
        ]);
        if (!$ok) return ['ok'=>false,'msg'=>'ثبتِ درخواست ناموفق بود.'];
        $id = (int)$wpdb->insert_id;
        self::add_system_message($id, 'درخواست مشاوره ثبت شد؛ مربی موضوع را می‌بیند و مبلغ و زمان پیشنهادی را می‌فرستد.');
        self::notify_safely($coach, '💬 درخواستِ مشاورهٔ تازه', 'والد درخواست مشاوره فرستاد؛ برای گفتگو و پیشنهاد مبلغ/زمان وارد پنل مربی شو.', 'info', self::chat_url($id, 'coach'));
        self::notify_safely($requester, '✅ درخواستِ مشاوره ثبت شد', 'تا توافق والد و مربی و تأیید ناظر، اعتباری کسر نمی‌شود.', 'success', self::chat_url($id, 'parent'));
        return ['ok'=>true,'id'=>$id,'msg'=>'درخواست ثبت شد و گفتگوی شما با مربی آماده است.'];
    }

    private static function clip(string $value, int $limit): string {
        return function_exists('mb_substr') ? mb_substr($value, 0, $limit, 'UTF-8') : substr($value, 0, $limit * 3);
    }

    private static function notify_safely(int $user_id, string $title, string $message, string $type='info', string $link=''): void {
        if (!class_exists('STP_Notify')) return;
        try { STP_Notify::push($user_id, $title, $message, $type, $link); }
        catch (\Throwable $e) { error_log('STP consultation: notification dispatch failed.'); }
    }

    private static function get(int $id) {
        global $wpdb;
        if ($id < 1) return null;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}stp_consultations WHERE id=%d", $id));
    }

    /** والدِ ثبت‌کننده و مربیِ منتسب فعلی؛ یا همان دانش‌آموز برای سازگاری با فرم قدیمی. */
    private static function can_participate($row, int $uid): bool {
        if (!$row || $uid < 1) return false;
        global $wpdb;
        if ((int)$row->requester_id === $uid) {
            if ((int)$row->student_id === $uid) return true;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND student_id=%d AND status='active' LIMIT 1",
                $uid, (int)$row->student_id));
        }
        if ((int)$row->coach_id === $uid) {
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND coach_id=%d AND status='active' LIMIT 1",
                (int)$row->student_id, $uid));
        }
        return false;
    }

    private static function date_from_post($value): ?string {
        $value = sanitize_text_field(wp_unslash((string)$value));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, wp_timezone());
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) return null;
        if ($date->getTimestamp() < current_datetime()->getTimestamp() + 300) return null;
        return $date->format('Y-m-d H:i:s');
    }

    private static function format_date(string $mysql): string {
        $ts = strtotime($mysql);
        return $ts ? date_i18n('j F Y — H:i', $ts) : $mysql;
    }

    private static function chat_url(int $id, string $role): string {
        $base = self::app_url($role === 'coach' ? 'students' : 'more');
        return add_query_arg(['stp_view'=>'consult_chat','consult_id'=>$id], $base);
    }

    private static function app_url(string $view): string {
        $pages = get_posts(['post_type'=>'page','post_status'=>'publish','posts_per_page'=>1,'s'=>'[stp_app','fields'=>'ids']);
        $base = $pages ? get_permalink((int)$pages[0]) : home_url('/');
        return add_query_arg('stp_view', $view, $base);
    }

    private static function meeting_url(int $id): string {
        return add_query_arg(['stp_view'=>'consult_meeting','consult_id'=>$id], self::app_url('more'));
    }

    private static function redirect_chat(int $id, string $role): void {
        wp_safe_redirect(self::chat_url($id, $role));
        exit;
    }

    public static function send_message(): void {
        if (!is_user_logged_in()) wp_die('وارد نشده‌اید');
        $id = absint($_POST['consult_id'] ?? 0);
        check_admin_referer('stp_consult_send_'.$id);
        $row = self::get($id); $uid = get_current_user_id();
        $body = sanitize_textarea_field(wp_unslash($_POST['body'] ?? ''));
        if (!self::can_participate($row, $uid) || !in_array($row->status, self::OPEN_STATUSES, true) || trim($body) === '') wp_die('گفتگو یا پیام معتبر نیست.');
        global $wpdb;
        $body = self::clip(trim($body),1000);
        $ok = $wpdb->insert($wpdb->prefix.'stp_consult_chat_messages', [
            'consult_id'=>$id, 'sender_id'=>$uid, 'body'=>$body, 'created_at'=>current_time('mysql'),
        ]);
        if (!$ok) wp_die('ذخیرهٔ پیام ناموفق بود.');
        $other = $uid === (int)$row->requester_id ? (int)$row->coach_id : (int)$row->requester_id;
        self::notify_safely($other, '💬 پیام تازه در گفتگوی مشاوره', self::clip($body,120), 'info', self::chat_url($id, $other === (int)$row->coach_id ? 'coach' : 'parent'));
        $wpdb->update($wpdb->prefix.'stp_consultations', ['updated_at'=>current_time('mysql')], ['id'=>$id]);
        self::redirect_chat($id, $uid === (int)$row->coach_id ? 'coach' : 'parent');
    }

    /** پیشنهاد اولیهٔ مربی یا پیشنهاد تازه در پاسخ به پیشنهاد والد. */
    public static function coach_offer(): void {
        if (!is_user_logged_in() || !current_user_can('stp_view_all_attempts')) wp_die('دسترسی ندارید');
        $id=absint($_POST['consult_id']??0); check_admin_referer('stp_consult_coach_offer_'.$id);
        $row=self::get($id); $uid=get_current_user_id();
        $price=absint($_POST['price']??0); $when=self::date_from_post($_POST['scheduled_at']??'');
        if (!self::can_participate($row,$uid) || !in_array($row->status,['pending','negotiating'],true) || $price<1 || !$when) wp_die('مبلغ، زمان یا وضعیت گفتگو معتبر نیست. زمان باید دست‌کم ۵ دقیقه در آینده باشد.');
        global $wpdb; $from=$row->status;
        $updated=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}stp_consultations SET price=%d,scheduled_at=%s,offer_by='coach',status='awaiting_parent',updated_at=%s WHERE id=%d AND status=%s",$price,$when,current_time('mysql'),$id,$from));
        if (!$updated) wp_die('پیشنهاد هم‌زمان تغییر کرده است؛ صفحه را تازه کنید.');
        self::add_system_message($id,sprintf('مربی پیشنهاد داد: %s اعتبار؛ زمان پیشنهادی %s.',number_format_i18n($price),self::format_date($when)));
        self::notify_safely((int)$row->requester_id,'💠 پیشنهاد مشاوره آماده است','مربی مبلغ و زمان پیشنهادی را فرستاد؛ می‌توانی بپذیری یا پیشنهاد کمتر/زمان دیگری بدهی.','info',self::chat_url($id,'parent'));
        self::redirect_chat($id,'coach');
    }

    public static function parent_decide(): void {
        if (!is_user_logged_in()) wp_die('وارد نشده‌اید');
        $id=absint($_POST['consult_id']??0); check_admin_referer('stp_consult_parent_decide_'.$id);
        $row=self::get($id); $uid=get_current_user_id(); $decision=sanitize_key($_POST['decision']??'');
        if (!self::can_participate($row,$uid) || $uid !== (int)$row->requester_id || $row->status !== 'awaiting_parent') wp_die('این پیشنهاد برای شما یا این وضعیت معتبر نیست.');
        global $wpdb;
        if ($decision==='accept') {
            $ok=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}stp_consultations SET status='awaiting_admin',updated_at=%s WHERE id=%d AND status='awaiting_parent'",current_time('mysql'),$id));
            if (!$ok) wp_die('پیشنهاد هم‌زمان تغییر کرده است.');
            self::add_system_message($id,'والد مبلغ و زمان پیشنهادی مربی را پذیرفت؛ توافق برای تأیید ناظر فرستاده شد. تا تأیید ناظر اعتباری کسر نمی‌شود.');
            self::notify_safely((int)$row->coach_id,'🤝 والد پیشنهاد را پذیرفت','توافق برای تأیید ناظر ارسال شد.','success',self::chat_url($id,'coach'));
        } elseif ($decision==='counter') {
            $price=absint($_POST['price']??0); $when=self::date_from_post($_POST['scheduled_at']??'');
            if ($price<1 || $price >= (int)$row->price || !$when) wp_die('برای پیشنهاد کمتر، مبلغ باید از پیشنهاد مربی کمتر باشد و زمان آینده انتخاب شود.');
            $ok=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}stp_consultations SET price=%d,scheduled_at=%s,offer_by='parent',status='negotiating',updated_at=%s WHERE id=%d AND status='awaiting_parent'",$price,$when,current_time('mysql'),$id));
            if (!$ok) wp_die('پیشنهاد هم‌زمان تغییر کرده است.');
            self::add_system_message($id,sprintf('والد پیشنهاد متقابل داد: %s اعتبار؛ زمان پیشنهادی %s.',number_format_i18n($price),self::format_date($when)));
            self::notify_safely((int)$row->coach_id,'↔️ پیشنهاد متقابل والد','والد مبلغ/زمان دیگری پیشنهاد کرده؛ قبول یا پیشنهاد تازه بفرست.','info',self::chat_url($id,'coach'));
        } else wp_die('عملیات نامعتبر است.');
        self::redirect_chat($id,'parent');
    }

    public static function coach_decide(): void {
        if (!is_user_logged_in() || !current_user_can('stp_view_all_attempts')) wp_die('دسترسی ندارید');
        $id=absint($_POST['consult_id']??0); check_admin_referer('stp_consult_coach_decide_'.$id);
        $row=self::get($id); $uid=get_current_user_id(); $decision=sanitize_key($_POST['decision']??'');
        if (!self::can_participate($row,$uid) || $uid !== (int)$row->coach_id || $row->status !== 'negotiating') wp_die('این پیشنهاد متقابل برای شما یا این وضعیت معتبر نیست.');
        global $wpdb;
        if ($decision==='accept') {
            $ok=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}stp_consultations SET status='awaiting_admin',updated_at=%s WHERE id=%d AND status='negotiating'",current_time('mysql'),$id));
            if (!$ok) wp_die('پیشنهاد هم‌زمان تغییر کرده است.');
            self::add_system_message($id,'مربی پیشنهاد متقابل والد را پذیرفت؛ توافق برای تأیید ناظر ارسال شد. تا تأیید ناظر اعتباری کسر نمی‌شود.');
            self::notify_safely((int)$row->requester_id,'🤝 مربی با پیشنهادت موافقت کرد','مبلغ و زمان برای تأیید ناظر فرستاده شد.','success',self::chat_url($id,'parent'));
        } elseif ($decision==='counter') {
            $price=absint($_POST['price']??0); $when=self::date_from_post($_POST['scheduled_at']??'');
            if ($price<1 || !$when) wp_die('مبلغ و زمان معتبر نیست.');
            $ok=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}stp_consultations SET price=%d,scheduled_at=%s,offer_by='coach',status='awaiting_parent',updated_at=%s WHERE id=%d AND status='negotiating'",$price,$when,current_time('mysql'),$id));
            if (!$ok) wp_die('پیشنهاد هم‌زمان تغییر کرده است.');
            self::add_system_message($id,sprintf('مربی پیشنهاد تازه داد: %s اعتبار؛ زمان پیشنهادی %s.',number_format_i18n($price),self::format_date($when)));
            self::notify_safely((int)$row->requester_id,'💠 پیشنهاد تازهٔ مربی','مربی مبلغ/زمان دیگری فرستاد؛ آن را در گفتگو ببین.','info',self::chat_url($id,'parent'));
        } else wp_die('عملیات نامعتبر است.');
        self::redirect_chat($id,'coach');
    }

    public static function complete_meeting(): void {
        if (!is_user_logged_in()) wp_die('وارد نشده‌اید');
        $id=absint($_POST['consult_id']??0); check_admin_referer('stp_consult_complete_'.$id);
        $row=self::get($id); $uid=get_current_user_id();
        if (!self::can_participate($row,$uid) || $row->status!=='approved' || empty($row->meeting_room)) wp_die('این نشست برای شما فعال نیست.');
        global $wpdb;
        $changed=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}stp_consultations SET status='completed',updated_at=%s WHERE id=%d AND status='approved'",current_time('mysql'),$id));
        if (!$changed) wp_die('وضعیت جلسه هم‌زمان تغییر کرده است.');
        self::add_system_message($id,'یکی از طرفین پایان نشست و بستن این مشاوره را ثبت کرد. برای مشاورهٔ بعدی می‌توانید درخواست تازه بسازید.');
        $other=$uid===(int)$row->requester_id?(int)$row->coach_id:(int)$row->requester_id;
        self::notify_safely($other,'نشست مشاوره پایان یافت','این پرونده بسته شد؛ برای درخواست جدید می‌توانید گفتگوی تازه باز کنید.','info',self::chat_url($id,$other===(int)$row->coach_id?'coach':'parent'));
        self::redirect_chat($id,$uid===(int)$row->coach_id?'coach':'parent');
    }

    /** تأیید ناظر تنها نقطهٔ کسر اعتبار و ساخت لینک نشست است. */
    public static function admin_decide(): void {
        if (!current_user_can('manage_stp_users')) wp_die('دسترسی ندارید');
        $id=absint($_POST['consult_id']??0); check_admin_referer('stp_consult_admin_decide_'.$id);
        $decision=sanitize_key($_POST['decision']??''); global $wpdb; $table=$wpdb->prefix.'stp_consultations';
        $wpdb->query('START TRANSACTION');
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND status='awaiting_admin' FOR UPDATE",$id));
        if (!$row) { $wpdb->query('ROLLBACK'); wp_die('توافقِ در انتظار یافت نشد.'); }
        if ($decision!=='approve') {
            $wpdb->update($table,['status'=>'rejected','admin_id'=>get_current_user_id(),'admin_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')],['id'=>$id]);
            $wpdb->query('COMMIT'); self::add_system_message($id,'ناظر توافق را تأیید نکرد؛ هیچ اعتباری کسر نشد.');
            self::notify_safely((int)$row->requester_id,'توافق مشاوره تأیید نشد','هیچ اعتباری کسر نشد.','warning',self::chat_url($id,'parent'));
            self::notify_safely((int)$row->coach_id,'توافق مشاوره تأیید نشد','هیچ اعتباری منتقل نشد.','warning',self::chat_url($id,'coach'));
        } else {
            if (!class_exists('STP_Economy') || STP_Economy::balance((int)$row->requester_id)<(int)$row->price) { $wpdb->query('ROLLBACK'); wp_die('اعتبار والد کافی نیست؛ مبلغ کسر نشد.'); }
            $room='stp-consult-'.$id.'-'.strtolower(wp_generate_password(40,false,false));
            $debit=STP_Economy::add((int)$row->requester_id,-(int)$row->price,'consultation',(int)$row->id,'مصرف اعتبار مشاورهٔ توافق‌شده',false,false);
            $credit=$debit ? STP_Economy::add((int)$row->coach_id,(int)$row->price,'consultation_earning',(int)$row->id,'درآمد مشاوره پس از تأیید ناظر',true,false) : false;
            if (!$debit || !$credit) { $wpdb->query('ROLLBACK'); wp_die('ثبت دفترکل ناموفق بود؛ هیچ تغییری انجام نشد.'); }
            $changed=$wpdb->update($table,['status'=>'approved','admin_id'=>get_current_user_id(),'admin_at'=>current_time('mysql'),'charged_at'=>current_time('mysql'),'meeting_room'=>$room,'updated_at'=>current_time('mysql')],['id'=>$id,'status'=>'awaiting_admin']);
            if (!$changed) { $wpdb->query('ROLLBACK'); wp_die('وضعیت توافق تغییر کرد؛ عملیات لغو شد.'); }
            $wpdb->query('COMMIT');
            update_user_meta((int)$row->requester_id,'stp_credit',STP_Economy::balance((int)$row->requester_id));
            update_user_meta((int)$row->coach_id,'stp_credit',STP_Economy::balance((int)$row->coach_id));
            self::add_system_message($id,'ناظر توافق را تأیید کرد؛ اعتبار ثبت شد و نشست در زمان توافق‌شده آماده است.');
            self::notify_safely((int)$row->requester_id,'✅ مشاوره تأیید شد',number_format_i18n((int)$row->price).' اعتبار مصرف شد؛ لینک نشست برای هر دو طرف فعال است.','success',self::meeting_url($id));
            self::notify_safely((int)$row->coach_id,'✅ مشاوره تأیید شد','مبلغ به کیف‌پولت افزوده شد؛ نشست در زمان توافق‌شده برگزار می‌شود.','success',self::meeting_url($id));
        }
        wp_safe_redirect(wp_get_referer()?:admin_url('admin.php?page=stp-consultations')); exit;
    }

    private static function add_system_message(int $id,string $body): void {
        global $wpdb;
        $wpdb->insert($wpdb->prefix.'stp_consult_chat_messages',['consult_id'=>$id,'sender_id'=>0,'body'=>self::clip($body,1000),'created_at'=>current_time('mysql')]);
    }

    public static function ajax_chat_poll(): void {
        check_ajax_referer('stp_consult_chat','nonce');
        if (!is_user_logged_in()) wp_send_json_error('وارد نشده‌اید',403);
        $id=absint($_POST['consult_id']??0); $after=absint($_POST['after']??0); $row=self::get($id);
        if (!self::can_participate($row,get_current_user_id())) wp_send_json_error('دسترسی ندارید',403);
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT m.*,u.display_name FROM {$wpdb->prefix}stp_consult_chat_messages m LEFT JOIN {$wpdb->users} u ON u.ID=m.sender_id WHERE m.consult_id=%d AND m.id>%d ORDER BY m.id ASC LIMIT 50",$id,$after))?:[];
        $html=''; $last=$after;
        foreach($rows as $m){$html.=self::message_html($m,get_current_user_id());$last=max($last,(int)$m->id);}
        wp_send_json_success(['html'=>$html,'last_id'=>$last]);
    }

    private static function message_html($m,int $uid): string {
        $system=(int)$m->sender_id===0; $mine=(int)$m->sender_id===$uid;
        $name=$system?'سامانه':($mine?'شما':(string)($m->display_name??'طرف گفتگو'));
        return '<div class="stp-consult-msg '.($system?'system':($mine?'mine':'theirs')).'" data-mid="'.(int)$m->id.'"><strong>'.esc_html($name).'</strong><div>'.nl2br(esc_html((string)$m->body)).'</div><small>'.esc_html(self::format_date((string)$m->created_at)).'</small></div>';
    }

    private static function render_history(int $id,int $uid): void {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT m.*,u.display_name FROM {$wpdb->prefix}stp_consult_chat_messages m LEFT JOIN {$wpdb->users} u ON u.ID=m.sender_id WHERE m.consult_id=%d ORDER BY m.id DESC LIMIT 100",$id))?:[];
        $rows=array_reverse($rows); $last=0;
        echo '<div id="stp-consult-thread" class="stp-consult-thread" data-last="0">';
        foreach($rows as $m){echo self::message_html($m,$uid);$last=max($last,(int)$m->id);}
        echo '</div><script>document.addEventListener("DOMContentLoaded",function(){var box=document.getElementById("stp-consult-thread");if(!box)return;box.dataset.last="'.$last.'";var nonce='.wp_json_encode(wp_create_nonce('stp_consult_chat')).',ajax='.wp_json_encode(admin_url('admin-ajax.php')).',id='.absint($id).';function poll(){if(document.hidden)return;var fd=new FormData();fd.append("action","stp_consult_chat_poll");fd.append("nonce",nonce);fd.append("consult_id",id);fd.append("after",box.dataset.last||0);fetch(ajax,{method:"POST",credentials:"same-origin",body:fd}).then(function(r){return r.json()}).then(function(d){if(d.success&&d.data.html){box.insertAdjacentHTML("beforeend",d.data.html);box.dataset.last=d.data.last_id;box.scrollTop=box.scrollHeight;}}).catch(function(){});}setInterval(poll,12000);});</script>';
    }

    public static function chat_screen(int $id): void {
        $row=self::get($id); $uid=get_current_user_id();
        if (!is_user_logged_in() || !self::can_participate($row,$uid)) { echo '<div class="stp-c-card">این گفتگو در دسترس شما نیست.</div>'; return; }
        $is_parent=$uid===(int)$row->requester_id; $other=get_userdata($is_parent?(int)$row->coach_id:(int)$row->requester_id);
        $status=['pending'=>'در انتظار پیشنهاد مربی','awaiting_parent'=>'منتظر پاسخ شما','negotiating'=>'منتظر پاسخ مربی به پیشنهاد والد','awaiting_admin'=>'توافق شد؛ در انتظار تأیید ناظر','approved'=>'تأیید و زمان‌بندی شد','completed'=>'جلسه پایان یافته','rejected'=>'ردشده'][$row->status]??$row->status;
        echo '<div class="stp-c-card"><h3>💬 گفتگوی مشاوره با '.esc_html($other?$other->display_name:'طرف گفتگو').'</h3><p>موضوع: '.esc_html((string)$row->message).'</p><p>وضعیت: <strong>'.esc_html($status).'</strong></p>';
        if ((int)$row->price>0) echo '<p>پیشنهاد فعلی: <strong>'.number_format_i18n((int)$row->price).' اعتبار</strong> — زمان: <strong>'.esc_html(self::format_date((string)$row->scheduled_at)).'</strong></p>';
        self::render_history($id,$uid);
        if (in_array($row->status,self::OPEN_STATUSES,true)) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="stp-consult-send">'.wp_nonce_field('stp_consult_send_'.$id,'_wpnonce',true,false).'<input type="hidden" name="action" value="stp_consult_send_message"><input type="hidden" name="consult_id" value="'.$id.'"><textarea name="body" rows="2" maxlength="1000" required placeholder="پیام شما (حداکثر ۱۰۰۰ نویسه)"></textarea><button class="stp-c-btn">ارسال پیام</button></form>';
        }
        if ($row->status==='pending' && !$is_parent) self::render_offer_form($id,'stp_consult_coach_offer','پیشنهاد مبلغ و زمان جلسه');
        if ($row->status==='awaiting_parent' && $is_parent) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="stp-consult-action">'.wp_nonce_field('stp_consult_parent_decide_'.$id,'_wpnonce',true,false).'<input type="hidden" name="action" value="stp_consult_parent_decide"><input type="hidden" name="consult_id" value="'.$id.'"><button class="stp-c-btn" name="decision" value="accept">پذیرش مبلغ و زمان</button></form><h4>پیشنهاد مبلغ کمتر یا زمان دیگر</h4>';
            self::render_offer_form($id,'stp_consult_parent_decide','ارسال پیشنهاد متقابل',(int)$row->price,'counter');
        }
        if ($row->status==='negotiating' && !$is_parent) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="stp-consult-action">'.wp_nonce_field('stp_consult_coach_decide_'.$id,'_wpnonce',true,false).'<input type="hidden" name="action" value="stp_consult_coach_decide"><input type="hidden" name="consult_id" value="'.$id.'"><button class="stp-c-btn" name="decision" value="accept">پذیرش پیشنهاد والد؛ ارسال برای ناظر</button></form><h4>ارسال پیشنهاد تازه از طرف مربی</h4>';
            self::render_offer_form($id,'stp_consult_coach_decide','ارسال پیشنهاد تازه',null,'counter');
        }
        if ($row->status==='awaiting_admin') echo '<p class="stp-consult-note">تا تأیید ناظر، هیچ اعتباری کسر نمی‌شود.</p>';
        if ($row->status==='approved') echo '<div class="stp-consult-note">جلسهٔ خصوصی دو نفره — '.esc_html(self::format_date((string)$row->scheduled_at)).'</div><a class="stp-c-btn" href="'.esc_url(self::meeting_url($id)).'">ورود به نشست مجازی</a><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:10px" onsubmit="return confirm(\'نشست پایان یافته و پرونده برای هر دو طرف بسته شود؟\')">'.wp_nonce_field('stp_consult_complete_'.$id,'_wpnonce',true,false).'<input type="hidden" name="action" value="stp_consult_complete"><input type="hidden" name="consult_id" value="'.$id.'"><button class="stp-c-btn" style="background:#607d66">پایان نشست و بستن پرونده</button></form>';
        if ($row->status==='completed') echo '<p class="stp-consult-note">این جلسه پایان یافته است. برای نوبت تازه درخواست جدید ثبت کنید.</p>';
        echo '</div><style>.stp-consult-thread{max-height:360px;overflow:auto;padding:10px;background:#f7faf7;border:1px solid var(--stp-line);border-radius:12px;margin:12px 0}.stp-consult-msg{max-width:88%;padding:9px 12px;margin:8px 0;border-radius:12px;background:white;border:1px solid var(--stp-line);white-space:normal}.stp-consult-msg.mine{margin-right:auto;background:#eaf6eb}.stp-consult-msg.theirs{margin-left:auto}.stp-consult-msg.system{max-width:100%;text-align:center;background:#fff8e1}.stp-consult-msg small{display:block;color:#789;font-size:10px;margin-top:4px}.stp-consult-send textarea,.stp-consult-action input[type=number],.stp-consult-action input[type=datetime-local]{width:100%;padding:10px;border:1px solid var(--stp-line);border-radius:8px;margin:4px 0 8px}.stp-consult-note{padding:10px;background:#fff8e1;border-radius:8px}</style>';
    }

    private static function render_offer_form(int $id,string $action,string $label,$max_price=null,string $decision=''): void {
        $hook=$action==='stp_consult_coach_offer'?'stp_consult_coach_offer':($action==='stp_consult_parent_decide'?'stp_consult_parent_decide':'stp_consult_coach_decide');
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="stp-consult-action">'.wp_nonce_field($hook.'_'.$id,'_wpnonce',true,false).'<input type="hidden" name="action" value="'.$action.'"><input type="hidden" name="consult_id" value="'.$id.'">';
        if ($decision!=='') echo '<input type="hidden" name="decision" value="'.esc_attr($decision).'">';
        echo '<label>اعتبار پیشنهادی<input type="number" name="price" min="1" '.($max_price!==null?'max="'.max(1,(int)$max_price-1).'"':'').' required placeholder="مثلاً ۱۰"></label><label>زمان پیشنهادی<input type="datetime-local" name="scheduled_at" required></label><button class="stp-c-btn">'.esc_html($label).'</button></form>';
    }

    public static function meeting_screen(int $id): void {
        $row=self::get($id); $uid=get_current_user_id();
        if (!is_user_logged_in() || !self::can_participate($row,$uid) || !$row || $row->status!=='approved' || !$row->meeting_room) { echo '<div class="stp-c-card">نشست در دسترس نیست؛ توافق والد و مربی باید تأیید شده باشد.</div>'; return; }
        $domain=preg_replace('/[^a-zA-Z0-9.-]/','',(string)get_option('stp_jitsi_domain','meet.jit.si'));
        if ($domain==='') $domain='meet.jit.si';
        $user=get_userdata($uid); $room=(string)$row->meeting_room;
        echo '<div class="stp-c-card"><h3>🎥 نشست خصوصی مشاوره</h3><p>زمان توافق‌شده: '.esc_html(self::format_date((string)$row->scheduled_at)).'</p><div id="stp-consult-jitsi" style="height:min(72vh,650px);min-height:420px;border-radius:12px;overflow:hidden;background:#14251b"></div></div>';
        echo '<script src="https://'.esc_attr($domain).'/external_api.js" defer></script><script>(function(){var tries=0;function start(){if(typeof JitsiMeetExternalAPI==="undefined"){if(++tries<240)return setTimeout(start,250);document.getElementById("stp-consult-jitsi").textContent="اتصال تصویری بارگذاری نشد؛ صفحه را تازه کنید.";return;}new JitsiMeetExternalAPI('.wp_json_encode($domain).',{roomName:'.wp_json_encode($room).',parentNode:document.getElementById("stp-consult-jitsi"),width:"100%",height:"100%",lang:"fa",userInfo:{displayName:'.wp_json_encode($user?$user->display_name:'کاربر').'},configOverwrite:{prejoinPageEnabled:true,startWithAudioMuted:true,startWithVideoMuted:true,disableDeepLinking:true,enableWelcomePage:false},interfaceConfigOverwrite:{SHOW_JITSI_WATERMARK:false,SHOW_BRAND_WATERMARK:false,TOOLBAR_ALWAYS_VISIBLE:true,DEFAULT_REMOTE_DISPLAY_NAME:"طرف مشاوره"}});}document.addEventListener("DOMContentLoaded",start);})();</script>';
    }

    public static function parent_box(int $uid): void {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT x.*,s.display_name AS student_name,c.display_name AS coach_name FROM {$wpdb->prefix}stp_consultations x JOIN {$wpdb->prefix}stp_relationships rel ON rel.student_id=x.student_id AND rel.parent_id=%d AND rel.status='active' JOIN {$wpdb->users} s ON s.ID=x.student_id JOIN {$wpdb->users} c ON c.ID=x.coach_id WHERE x.requester_id=%d ORDER BY x.id DESC LIMIT 50",$uid,$uid))?:[];
        self::render_list($rows,'parent');
    }

    public static function student_box(int $uid): void {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT x.*,s.display_name AS student_name,c.display_name AS coach_name FROM {$wpdb->prefix}stp_consultations x JOIN {$wpdb->users} s ON s.ID=x.student_id JOIN {$wpdb->users} c ON c.ID=x.coach_id WHERE x.requester_id=%d AND x.student_id=%d ORDER BY x.id DESC LIMIT 50",$uid,$uid))?:[];
        self::render_list($rows,'student');
    }

    private static function render_list(array $rows,string $role): void {
        echo '<div class="stp-c-card"><h4>📚 گفتگوهای مشاوره با مربی</h4>';
        if (!$rows) { echo '<p>هنوز درخواست مشاوره‌ای ثبت نشده است.</p></div>'; return; }
        foreach($rows as $r){
            $label=['pending'=>'در انتظار پیشنهاد مربی','awaiting_parent'=>'منتظر پاسخ شما','negotiating'=>'منتظر پاسخ مربی','awaiting_admin'=>'توافق؛ منتظر تأیید ناظر','approved'=>'تأیید و زمان‌بندی‌شده','completed'=>'جلسه پایان یافته','rejected'=>'ردشده'][$r->status]??$r->status;
            echo '<div style="padding:10px 0;border-bottom:1px solid var(--stp-line)"><strong>'.esc_html($r->student_name).' — '.esc_html($r->coach_name).'</strong><br><small>'.esc_html($label).($r->price?' — '.number_format_i18n((int)$r->price).' اعتبار · '.esc_html(self::format_date((string)$r->scheduled_at)):'').'</small><p>'.esc_html((string)$r->message).'</p><a class="stp-c-btn" href="'.esc_url(self::chat_url((int)$r->id,$role)).'">بازکردن گفتگو</a>';
            if($r->status==='approved' && !empty($r->meeting_room)) echo ' <a href="'.esc_url(self::meeting_url((int)$r->id)).'">ورود به جلسه</a>';
            elseif($r->status==='approved') echo ' <small>این پرونده از نسخهٔ قبلی است و نشست زمان‌بندی‌شده ندارد.</small>';
            echo '</div>';
        }
        echo '</div>';
    }

    public static function coach_box(int $uid): void {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT x.*,s.display_name AS student_name,p.display_name AS parent_name FROM {$wpdb->prefix}stp_consultations x JOIN {$wpdb->users} s ON s.ID=x.student_id JOIN {$wpdb->users} p ON p.ID=x.requester_id WHERE x.coach_id=%d AND x.status IN ('pending','awaiting_parent','negotiating','awaiting_admin','approved') ORDER BY x.id DESC LIMIT 30",$uid))?:[];
        echo '<div class="stp-c-card" style="border-right:4px solid #6f42c1"><h4>💬 گفتگوهای مشاوره</h4>';
        if(!$rows){echo '<p>درخواست مشاوره‌ای ندارید.</p></div>';return;}
        foreach($rows as $r){
            $label=['pending'=>'نیازمند پیشنهاد مبلغ/زمان','awaiting_parent'=>'منتظر پاسخ والد','negotiating'=>'پیشنهاد متقابل والد؛ پاسخ شما','awaiting_admin'=>'توافق؛ منتظر تأیید ناظر','approved'=>'تأیید و زمان‌بندی‌شده','completed'=>'جلسه پایان یافته'][$r->status]??$r->status;
            echo '<div style="padding:10px 0;border-bottom:1px solid var(--stp-line)"><strong>'.esc_html($r->parent_name).' — والدِ '.esc_html($r->student_name).'</strong><br><small>'.esc_html($label).($r->price?' — '.number_format_i18n((int)$r->price).' اعتبار · '.esc_html(self::format_date((string)$r->scheduled_at)):'').'</small><p>'.esc_html((string)$r->message).'</p><a class="stp-c-btn" href="'.esc_url(self::chat_url((int)$r->id,'coach')).'">بازکردن گفتگو</a>';
            if($r->status==='approved' && !empty($r->meeting_room)) echo ' <a href="'.esc_url(self::meeting_url((int)$r->id)).'">ورود به جلسه</a>';
            elseif($r->status==='approved') echo ' <small>این پرونده از نسخهٔ قبلی است و نشست زمان‌بندی‌شده ندارد.</small>';
            echo '</div>';
        }
        echo '<small>اعتبار فقط بعد از پذیرش شرایط توسط والد و مربی و تأیید ناظر جابه‌جا می‌شود.</small></div>';
    }

    public static function admin_menu(): void {
        if(current_user_can('manage_stp_users')) add_submenu_page('stp-economy','مشاوره‌ها','💬 مشاوره‌ها','manage_stp_users','stp-consultations',[__CLASS__,'admin_page']);
    }

    public static function admin_page(): void {
        global $wpdb; $rows=$wpdb->get_results("SELECT x.*,u.display_name AS student_name,c.display_name AS coach_name,p.display_name AS parent_name FROM {$wpdb->prefix}stp_consultations x JOIN {$wpdb->users} u ON u.ID=x.student_id JOIN {$wpdb->users} c ON c.ID=x.coach_id JOIN {$wpdb->users} p ON p.ID=x.requester_id ORDER BY (x.status='awaiting_admin') DESC,x.id DESC LIMIT 100")?:[];
        echo '<div class="wrap stp-admin" dir="rtl"><h1>💬 گفتگوهای مشاوره</h1><p>تأیید توافق، اعتبار را از والد کم و به مربی اضافه می‌کند؛ رد توافق هیچ اعتباری جابه‌جا نمی‌کند.</p><table class="wp-list-table widefat striped"><thead><tr><th>والد/دانش‌آموز</th><th>مربی</th><th>موضوع</th><th>مبلغ و زمان</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>';
        foreach($rows as $r){
            echo '<tr><td>'.esc_html($r->parent_name).' / '.esc_html($r->student_name).'</td><td>'.esc_html($r->coach_name).'</td><td>'.esc_html((string)$r->message).'</td><td>'.number_format_i18n((int)$r->price).' اعتبار<br>'.esc_html(self::format_date((string)$r->scheduled_at)).'</td><td>'.esc_html($r->status).'</td><td>';
            if($r->status==='awaiting_admin') echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.wp_nonce_field('stp_consult_admin_decide_'.(int)$r->id,'_wpnonce',true,false).'<input type="hidden" name="action" value="stp_consult_admin_decide"><input type="hidden" name="consult_id" value="'.(int)$r->id.'"><button name="decision" value="approve" class="button button-primary">تأیید و کسر اعتبار</button> <button name="decision" value="reject" class="button">رد بدون کسر</button></form>';
            else echo '—';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
