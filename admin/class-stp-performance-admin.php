<?php
defined( 'ABSPATH' ) || exit;

class STP_Performance_Admin {
    public static function init(): void { add_action('admin_menu',[__CLASS__,'menu']); }
    public static function menu(): void {
        // این ابزار از صفحهٔ «ابزارهای تخصصی مدیر» باز می‌شود؛ route مستقیم حفظ است.
    }
    public static function page(): void {
        if ( ! current_user_can('manage_stp_users') && ! current_user_can('manage_options') ) wp_die('دسترسی ندارید.');
        $hours=max(1,min(720,intval($_GET['hours']??24))); $rows=STP_Performance::summary($hours); $total=0; $hits=0; $misses=0;
        foreach($rows as $r){$total+=(int)$r['sample_count']; if($r['metric_name']==='cache_hit')$hits+=(int)$r['sample_count']; if($r['metric_name']==='cache_miss')$misses+=(int)$r['sample_count'];}
        $ratio=($hits+$misses)>0?round($hits/($hits+$misses)*100,1):0;
        ?><div class="wrap" dir="rtl"><h1>⚡ مانیتورینگ عملکرد و Cache</h1><p>متریک‌ها در پایان هر request به‌صورت aggregate ذخیره می‌شوند؛ contextهای محتوایی در این داشبورد نمایش داده نمی‌شوند.</p>
        <form method="get"><input type="hidden" name="page" value="stp-performance"><label>بازه: <select name="hours"><?php foreach([1=>'۱ ساعت',24=>'۲۴ ساعت',72=>'۳ روز',168=>'۷ روز',720=>'۳۰ روز'] as $v=>$l): ?><option value="<?php echo $v; ?>" <?php selected($hours,$v); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label> <?php submit_button('به‌روزرسانی','secondary','',false); ?></form>
        <div style="display:flex;gap:12px;margin:18px 0;flex-wrap:wrap"><?php self::card('Cache hit rate',$ratio.'%','#1A4331'); self::card('Cache hits',$hits,'#1A4331'); self::card('Cache misses',$misses,'#9a6700'); self::card('Metric samples',$total,'#444'); ?></div>
        <table class="widefat striped"><thead><tr><th>Metric</th><th>Samples</th><th>Value sum</th><th>Average</th></tr></thead><tbody><?php foreach($rows as $r): $avg=((int)$r['sample_count'])>0?(float)$r['value_sum']/(int)$r['sample_count']:0; ?><tr><td><code><?php echo esc_html($r['metric_name']); ?></code></td><td><?php echo (int)$r['sample_count']; ?></td><td><?php echo esc_html(number_format((float)$r['value_sum'],2)); ?></td><td><?php echo esc_html(number_format($avg,2)); ?></td></tr><?php endforeach; ?></tbody></table></div><?php
    }
    private static function card(string $label,$value,string $color):void{echo '<div style="min-width:170px;padding:15px 20px;border-top:4px solid '.esc_attr($color).';background:#f5f7f6"><strong style="display:block;font-size:27px;color:'.esc_attr($color).'">'.esc_html($value).'</strong><span>'.esc_html($label).'</span></div>';}
}
