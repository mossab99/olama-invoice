<?php
defined('ABSPATH') || exit;
global $wpdb;
use Olama_Reg_Fiscal_Year as Period;
?>
<h2>السنة المالية والدراسية</h2>
<form method="get">
    <input type="hidden" name="page" value="olama-registration-reports">
    <input type="hidden" name="report_tab" value="fiscal">
    <?php Period::selector($year_id); ?>
    <button class="button">عرض</button>
</form>
<?php
if (!$year_id || !get_option('olama_invoice_fiscal_schema_v1')) {
    echo '<p>اختر سنة محددة بعد اكتمال الترحيل.</p>';
    return;
}
if (isset($_POST['period_action'])) {
    check_admin_referer('period_'.$year_id);
    try {
        Period::transition($year_id,sanitize_key($_POST['period_action']),sanitize_textarea_field(wp_unslash($_POST['reason'] ?? '')));
        echo '<p role="status">تم تحديث حالة السنة وتسجيل الإجراء.</p>';
    } catch (RuntimeException $e) {
        echo '<p role="alert">'.esc_html($e->getMessage()).'</p>';
    }
}
try {
    $totals = Period::summary($year_id);
    $debts = Period::debts($year_id);
} catch (RuntimeException $e) {
    echo '<p role="alert">'.esc_html($e->getMessage()).'</p>';
    return;
}
$closed = Period::closed($year_id);
$is_current = Period::active() === $year_id;
$money = static fn($v)=>esc_html(number_format((float)$v,2));
$events = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}olama_fiscal_events WHERE year_id=%d ORDER BY id DESC",$year_id));
?>
<h3><?php echo $closed ? 'مقفلة مالياً' : ($is_current ? 'مفتوحة للترحيل' : 'غير نشطة في النظام المركزي'); ?></h3>
<p>تُرحّل الأرصدة حسابياً من المستندات الأصلية. تحصيل دين قديم يُسجّل في سنة التحصيل ويُبقي الفاتورة في سنتها.</p>
<table class="widefat striped"><thead><tr><th>ذمم أول السنة</th><th>صافي فواتير السنة</th><th>صافي التحصيل</th><th>منه عن سنوات سابقة</th><th>ذمم آخر السنة</th></tr></thead><tbody><tr>
<?php foreach (['opening','current','collected','prior_collections','closing'] as $k) echo '<td>'.$money($totals[$k]).'</td>'; ?>
</tr></tbody></table>
<h3>الصناديق والبنوك</h3>
<table class="widefat striped"><thead><tr><th>الحساب</th><th>العملة</th><th>افتتاحي</th><th>وارد</th><th>صادر</th><th>ختامي</th></tr></thead><tbody>
<?php foreach ($totals['accounts'] as $a) {
    echo '<tr><td>'.esc_html($a['account_name']).'</td><td>'.esc_html($a['currency']).'</td>';
    foreach (['opening','incoming','outgoing','closing'] as $k) echo '<td>'.$money($a[$k]).'</td>';
    echo '</tr>';
} ?>
</tbody></table>
<h3>فحوصات الإقفال</h3>
<ul><?php foreach ($totals['checks'] as $label=>$count) echo '<li>'.esc_html($label).' — <strong>'.(int)$count.'</strong></li>'; ?></ul>
<?php if ($is_current && (current_user_can('manage_options') || current_user_can('olama_close_financial_year'))) : ?>
<form method="post">
    <?php wp_nonce_field('period_'.$year_id); ?>
    <label>سبب الإجراء <input type="text" name="reason" required></label>
    <label><input type="checkbox" required> أؤكد تغيير حالة هذه السنة</label>
    <button class="button button-primary" name="period_action" value="<?php echo $closed?'reopen':'close'; ?>" <?php disabled(!$closed && array_sum($totals['checks'])>0); ?>><?php echo $closed?'إعادة فتح السنة':'إقفال السنة'; ?></button>
</form>
<?php endif; ?>
<h3>سجل السنة</h3>
<table class="widefat striped"><thead><tr><th>التاريخ</th><th>الإجراء</th><th>المستخدم</th><th>السبب</th><th>الذمم وقت الإجراء</th></tr></thead><tbody>
<?php foreach ($events as $event) {
    $snapshot = json_decode($event->snapshot,true);
    $label = ['migration'=>'ترحيل البيانات','close'=>'إقفال','reopen'=>'إعادة فتح','switch'=>'تغيير السنة'][$event->action] ?? $event->action;
    echo '<tr><td>'.esc_html($event->created_at).'</td><td>'.esc_html($label).'</td><td>'.esc_html(get_userdata($event->actor_id)->display_name ?? $event->actor_id).'</td><td>'.esc_html($event->reason).'</td><td>'.(isset($snapshot['closing'])?$money($snapshot['closing']):'—').'</td></tr>';
} ?>
</tbody></table>
<details><summary>تفاصيل الذمم والتحصيل حسب الفاتورة</summary>
<table class="widefat striped"><thead><tr><th>السنة</th><th>الفاتورة</th><th>العميل</th><th>افتتاحي</th><th>صافي الفاتورة خلال السنة</th><th>التحصيل</th><th>ختامي</th></tr></thead><tbody>
<?php foreach ($debts as $d) {
    if (!$d['opening'] && !$d['current'] && !(float)$d['collected']) continue;
    echo '<tr><td>'.esc_html($d['year_name']).'</td><td>'.esc_html($d['invoice_number']).'</td><td>'.esc_html($d['payer_name_snapshot']).'</td>';
    foreach (['opening','current','collected','closing'] as $k) echo '<td>'.$money($d[$k]).'</td>';
    echo '</tr>';
} ?>
</tbody></table></details>

<?php include __DIR__.'/partial-cheque-book.php'; ?>
