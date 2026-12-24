<?php
defined('ABSPATH') || exit;
$states=[''=>'جميع العائلات','open'=>'عليها رصيد','unpaid'=>'لم تسدد','partial'=>'سداد جزئي','settled'=>'مسددة','credit'=>'رصيد دائن','unbilled'=>'غير مفوترة'];
$state=sanitize_key($_GET['collection_state']??'');
if (!isset($states[$state])) $state='';
$search=trim(sanitize_text_field(wp_unslash($_GET['collection_search']??'')));
$phone=static function($value) {
    $digits=preg_replace('/[^0-9+]/','',(string)$value);
    if (!$digits) return '—';
    return '<a dir="ltr" href="'.esc_url('tel:'.$digits).'">'.esc_html($value).'</a>';
};
$amount=static fn($cents)=>esc_html(number_format($cents/100,2));
?>
<style>
.oc-filters,.oc-summary{display:flex;align-items:end;flex-wrap:wrap;gap:12px;padding:14px}
.oc-filters label{display:grid;gap:5px}.oc-summary div{background:#eff4fc;padding:12px;border-radius:7px;flex:1;min-width:125px}
.oc-summary strong{display:block;margin-top:6px;font-size:18px;color:#1d3457}
.oc-table small{display:block;color:#546378}.oc-table td{font-variant-numeric:tabular-nums}
.oc-table progress{display:block;width:80px;accent-color:#13745c;margin:4px auto}
@media print{.no-print,.oc-filters,.olama-reg-report-tabs,#adminmenumain,#wpadminbar,#wpfooter{display:none!important}
.oc-table{overflow:visible!important}.oc-table table{min-width:0!important}.oc-table td,.oc-table th{font-size:10px!important;padding:4px!important}.oc-table tr{break-inside:avoid}.oc-table progress{display:none}}
</style>
<section class="olama-reg-section">
<h2 class="olama-reg-section-title">تحصيل عقود العائلات</h2>
<form class="oc-filters" method="get">
<input type="hidden" name="page" value="olama-registration-reports">
<input type="hidden" name="report_tab" value="collection">
<?php Olama_Reg_Fiscal_Year::selector($year_id); ?>
<label>حالة السداد<select name="collection_state">
<?php foreach ($states as $key=>$name) echo '<option value="'.esc_attr($key).'" '.selected($state,$key,false).'>'.esc_html($name).'</option>'; ?>
</select></label>
<label>بحث<input name="collection_search" placeholder="الاسم أو الهاتف أو رقم العائلة أو العقد" size="34" value="<?php echo esc_attr($search); ?>"></label>
<button class="olama-reg-btn olama-reg-btn--primary">عرض التقرير</button>
<button type="button" class="button" onclick="window.print()">طباعة</button>
</form>
<?php
try {
    $report=Olama_Reg_Billing_Reports::family_collection($year_id,$search,$state);
} catch (RuntimeException $e) {
    echo '<p role="alert">'.esc_html($e->getMessage()).'</p></section>';
    return;
}
$billed=$report['billed'];
$paid=$report['paid'];
?>
<p><?php echo esc_html(implode(' · ',array_filter([$year_id?$year_label:'جميع السنوات',$states[$state],$search,current_time('Y-m-d')]))); ?></p>
<div class="oc-summary">
<div>عدد العائلات<strong><?php echo count($report['rows']); ?></strong></div>
<div>صافي الفواتير<strong><?php echo $amount($billed); ?></strong></div>
<div>صافي المسدد<strong><?php echo $amount($paid); ?></strong></div>
<div>صافي الرصيد<strong><?php echo $amount($billed-$paid); ?></strong></div>
<div>نسبة التحصيل<strong dir="ltr"><?php echo $billed>0?esc_html(number_format(100*$paid/$billed,2)).'%':'—'; ?></strong></div>
</div>
<p>تشمل القائمة العقود المكتملة لسنة العقد المختارة. نسبة السداد هي صافي المقبوض بعد العكس حتى اليوم مقسوماً على صافي فواتير العقود بعد الإشعارات. لا تشمل الفواتير الإضافية. الرصيد بالدينار ويشمل الأقساط التي لم يحِن موعدها.</p>
<div class="olama-reg-table-wrap oc-table"><table class="olama-reg-fin-table">
<thead><tr><th>رقم العائلة</th><th>العائلة والعقود</th><th>هاتف الأب</th><th>هاتف الأم</th><th>صافي الفواتير</th><th>المسدد</th><th>الرصيد</th><th>نسبة السداد</th><th>الحالة</th></tr></thead>
<tbody>
<?php if (!$report['rows']) echo '<tr><td colspan="9">لا توجد عائلات مطابقة.</td></tr>';
foreach ($report['rows'] as $r) : ?>
<tr>
<td><?php echo esc_html($r['number']); ?></td>
<td><?php echo esc_html($r['name']); ?><small dir="ltr"><?php echo esc_html(implode(' · ',$r['contracts'])); ?></small></td>
<td><?php echo $phone($r['father']); ?></td><td><?php echo $phone($r['mother']); ?></td>
<td><?php echo $amount($r['billed']); ?></td><td><?php echo $amount($r['paid']); ?></td><td dir="ltr"><?php echo $amount($r['balance']); ?></td>
<td dir="ltr"><?php if ($r['rate']===null) echo '—'; else {
    echo esc_html(number_format($r['rate'],2)).'%<progress aria-label="نسبة السداد" max="100" value="'.esc_attr(max(0,min(100,$r['rate']))).'"></progress>';
} ?></td>
<td><?php echo esc_html($states[$r['state']]); ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
</section>
