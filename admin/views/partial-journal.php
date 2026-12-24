<?php
defined('ABSPATH') || exit;
require_once OLAMA_REG_PATH.'includes/class-reg-journal.php';
global $wpdb;
$input = static fn($key,$default='')=>sanitize_text_field(wp_unslash($_GET[$key] ?? $default));
$f = [
    'year_id'=>$year_id,'from'=>$input('date_from',current_time('Y-m-d')),'to'=>$input('date_to'),
    'kind'=>$input('kind'),'q'=>$input('q'),'issues'=>!empty($_GET['issues']),'account'=>absint($_GET['account_id']??0)
];
$accounts = $wpdb->get_results("SELECT id,account_name FROM {$wpdb->prefix}olama_financial_accounts ORDER BY account_name");
$types = Olama_Reg_Journal::TYPES;
$document = static function($type,$id,$number) {
    if (!$id || !current_user_can('olama_manage_registration_'.$type)) return esc_html($number??("#".$id));
    $url = add_query_arg(['page'=>'olama-registration-'.$type,'id'=>$id,'action'=>$type==='payments'?'print_receipt':'print'],admin_url('admin.php'));
    return '<a target="_blank" rel="noopener" href="'.esc_url($url).'">'.esc_html($number??('#'.$id)).'</a>';
};
?>
<style>
.oj-form,.oj-totals{display:flex;flex-wrap:wrap;gap:12px;align-items:end;padding:14px}
.oj-form label,.oj-totals div{display:grid;gap:5px}
.oj-totals div{flex:1;min-width:120px;background:#edf3fa;border-radius:8px;padding:12px;color:#182744}
.oj-totals b{font-size:18px;font-variant-numeric:tabular-nums}
.oj-alert{background:#fff2dd!important;color:#832d08}
.oj-journal small{display:block;margin-top:5px;color:#485770}
@media print{.oj-form,.no-print,.olama-reg-report-tabs,#wpadminbar,#adminmenumain,#wpfooter{display:none!important}
.oj-journal .olama-reg-table-wrap{overflow:visible!important}.oj-journal table{min-width:0!important;font-size:10px}.oj-journal tr{break-inside:avoid}}
</style>
<section class="olama-reg-section oj-journal">
<h2 class="olama-reg-section-title">كشف الحركات اليومية</h2>
<form class="oj-form" method="get">
<input type="hidden" name="page" value="olama-registration-reports"><input type="hidden" name="report_tab" value="journal">
<?php Olama_Reg_Fiscal_Year::selector($year_id); ?>
<label>تاريخ الحركة<input type="date" required name="date_from" value="<?php echo esc_attr($f['from']); ?>"></label>
<label>حتى تاريخ (اختياري)<input type="date" name="date_to" value="<?php echo esc_attr($f['to']); ?>"></label>
<label>الحركة<select name="kind"><option value="">الكل</option>
<?php foreach ($types as $key=>$name) echo '<option value="'.esc_attr($key).'" '.selected($f['kind'],$key,false).'>'.esc_html($name).'</option>'; ?>
</select></label>
<label>الحساب<select name="account_id"><option value="0">كل الحسابات</option>
<?php foreach ($accounts as $a) echo '<option value="'.(int)$a->id.'" '.selected($f['account'],$a->id,false).'>'.esc_html($a->account_name).'</option>'; ?>
</select></label>
<label>بحث عن عملية<input name="q" placeholder="رقم، اسم، مبلغ أو مستخدم" value="<?php echo esc_attr($f['q']); ?>"></label>
<label style="display:block"><input type="checkbox" name="issues" value="1" <?php checked($f['issues']); ?>> الفروقات فقط</label>
<button class="olama-reg-btn olama-reg-btn--primary">عرض الكشف</button>
</form>
<?php
try {
    $journal = Olama_Reg_Journal::report($f);
} catch (RuntimeException $e) {
    echo '<p role="alert">'.esc_html($e->getMessage()).'</p></section>';
    return;
}
$t = $journal['totals'];
$caption = [$f['from'],$f['to']?'حتى '.$f['to']:'يوم واحد',$types[$f['kind']]??'جميع الحركات',
    array_column($accounts,'account_name','id')[$f['account']]??'كل الحسابات',$f['q'],$f['issues']?'الفروقات فقط':''];
?>
<p><?php echo esc_html(implode(' · ',array_filter($caption))); ?> <button type="button" class="button no-print" onclick="window.print()">طباعة الكشف</button></p>
<div class="oj-totals">
<div>عدد الحركات<b><?php echo count($journal['rows']); ?></b></div>
<?php foreach (['receipts'=>'القبض','reversals'=>'العكس','net'=>'صافي التحصيل','debt'=>'التغير في الذمم'] as $key=>$title) {
    echo '<div>'.esc_html($title).'<b dir="ltr">'.esc_html(number_format($t[$key],2)).'</b></div>';
} ?>
<div class="<?php echo $t['warnings']?'oj-alert':''; ?>">فروقات المطابقة<b><?php echo (int)$t['warnings']; ?></b></div>
</div>
<p>الإجماليات بالدينار للحركات المعروضة حسب تاريخ المستند وحالته الحالية. تُستبعد المسودات والملغاة والسندات غير المرحّلة. يظهر العكس في تاريخه. التحويلات وفروق الجرد والتسويات الخارجية لا تدخل في صافي التحصيل.</p>
<div class="olama-reg-table-wrap"><table class="olama-reg-fin-table">
<thead><tr><th>التاريخ والسنة</th><th>الحركة</th><th>المستند والمرجع</th><th>العميل والفاتورة</th><th>الحساب والطريقة</th><th>المستخدم</th><th>قيمة الحركة</th><th>تغيّر الذمم</th><th>المطابقة</th></tr></thead>
<tbody>
<?php if (!$journal['rows']) echo '<tr><td colspan="9">لا توجد حركات مطابقة. تحقق من السنة والتاريخ والفلاتر.</td></tr>';
foreach ($journal['rows'] as $r) : ?>
<tr class="<?php echo $r->warning?'oj-alert':''; ?>">
<td dir="ltr"><?php echo esc_html($r->day); ?><small><?php echo esc_html($r->year_name); ?></small></td>
<td><?php echo esc_html($types[$r->kind]??$r->kind); ?></td>
<td><?php echo $r->payment_id?$document('payments',$r->payment_id,$r->ref):esc_html($r->ref); ?><small><?php echo esc_html($r->related); ?></small></td>
<td><?php echo esc_html($r->payer_name_snapshot?:$r->family_uid); ?><small><?php if ($r->invoice_id) echo $document('invoices',$r->invoice_id,$r->invoice_number??'#'.$r->invoice_id); ?></small></td>
<td><?php echo esc_html($r->account_name??'—'); ?><small><?php echo esc_html($method_labels[$r->method]??$r->method); ?></small></td>
<td><?php echo esc_html($r->display_name??'#'.$r->actor); ?></td>
<td dir="ltr"><?php echo esc_html(number_format($r->kind==='reversal'?-$r->amount:($r->flow!=0?$r->flow:$r->amount),2).' '.($r->currency??'')); ?></td>
<td dir="ltr"><?php echo esc_html(number_format($r->debt,2)); ?></td>
<td><?php echo esc_html($r->warning?:($r->payment_id?'مطابق':'—')); ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
</section>
