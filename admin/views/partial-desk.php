<?php
defined('ABSPATH') || exit;
$key=substr($active_tab,5);
$report=Olama_Reg_Reports_Desk::report($key,$_GET);
if (is_wp_error($report)) {echo '<p role="alert">'.esc_html($report->get_error_message()).'</p>';return;}
?>
<div class="wrap" dir="rtl">
<h1><?= esc_html(Olama_Reg_Reports_Desk::TITLES[$key]) ?></h1>
<nav class="of-filter no-print"><?php foreach (Olama_Reg_Reports_Desk::TITLES as $k=>$label) {
    if ($k!=='person' && (Olama_Reg_Cash_Session::blind() || !current_user_can('olama_view_cash_reports'))) continue;
    echo '<a class="button" href="'.esc_url(add_query_arg('report_tab','desk_'.$k)).'">'.esc_html($label).'</a>';
} ?></nav>
<form method="get" class="of-card of-filter">
<input type="hidden" name="page" value="olama-registration-reports">
<input type="hidden" name="report_tab" value="<?= esc_attr($active_tab) ?>">
<?php Olama_Reg_Fiscal_Year::selector(absint($_GET['year_id']??Olama_Reg_Fiscal_Year::active()));
$fields=['date_from'=>'من','date_to'=>'إلى'];
if ($key==='person') $fields+=['uid'=>'ملف العائلة','student_uid'=>'رمز الطالب الاختياري'];
foreach ($fields as $field=>$caption): ?>
<label><?= esc_html($caption) ?> <input type="<?= str_starts_with($field,'date_')?'date':'text' ?>" name="<?= esc_attr($field) ?>" value="<?= esc_attr(sanitize_text_field($_GET[$field]??'')) ?>" <?= $field==='uid'?'required':'' ?>></label>
<?php endforeach; ?>
<button class="button button-primary">عرض التقرير</button>
<a class="button" href="<?= esc_url(wp_nonce_url(add_query_arg('of_excel',$key),'of_excel')) ?>">تصدير Excel</a>
<button class="button" type="button" onclick="window.print()">طباعة</button></form>
<?php if (in_array($key,['age','paper'],true)) echo '<p>الفترة حسب تاريخ الاستحقاق. الأرصدة والحالات كما هي الآن.</p>'; ?>
<div class="of-scroll"><table class="widefat striped"><thead><tr>
<?php foreach($report['headers'] as $label) echo '<th scope="col">'.esc_html($label).'</th>'; ?>
</tr></thead><tbody>
<?php foreach($report['rows'] as $row) {
    echo '<tr>';
    foreach ($report['headers'] as $field=>$label) {
        $value=$row->$field??'';
        if (is_numeric($value) && in_array($field,['net','incoming','outgoing','amount','variance','posted','movement','debit_amount','credit_amount','running_balance'],true)) $value=number_format($value,2);
        echo '<td><bdi>'.esc_html($value).'</bdi></td>';
    }
    echo '</tr>';
} ?>
</tbody></table></div>
<?php if (!$report['rows']) echo '<p class="of-empty">لا توجد نتائج. راجع معايير البحث.</p>'; ?>
</div>
