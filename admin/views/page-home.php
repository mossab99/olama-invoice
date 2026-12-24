<?php
defined('ABSPATH') || exit;
global $wpdb;
$p=$wpdb->prefix.'olama_';
$year=(int)Olama_Reg_Fiscal_Year::active();
$today=current_time('Y-m-d');
$user=(int)get_current_user_id();
$blind=Olama_Reg_Cash_Session::blind();
$scope=$blind?" AND received_by=$user":'';
$tasks=[];
$add=static function($cap,$title,$route,$sql)use(&$tasks,$wpdb) {
    if (!current_user_can($cap)) return;
    $n=$wpdb->get_var($sql);
    if ($n===null || (int)$n>0) $tasks[]=[$title,$route,$n??'تعذر العد'];
};
$pay='olama_manage_registration_payments';
$add('olama_manage_registration_reports','عائلات متأخرة','reports&report_tab=collection',"SELECT COUNT(DISTINCT i.family_uid) FROM {$p}invoices i LEFT JOIN {$p}invoice_installments d ON d.invoice_id=i.id WHERE i.academic_year_id=$year AND i.balance>0 AND i.status IN ('issued','partial','overdue') AND COALESCE(i.ext_customer_id,0)=0 AND COALESCE(d.due_date,i.due_date)<'$today' AND (d.id IS NULL OR d.amount_due>d.amount_paid)");
$add($pay,'شيكات خلال سبعة أيام','payment-review',"SELECT COUNT(*) FROM {$p}cheque_book WHERE status IN ('received','deposited') AND due_date BETWEEN '$today' AND DATE_ADD('$today',INTERVAL 7 DAY)");
$add($pay,'سندات دون مرجع','payments&missing=1',"SELECT COUNT(*) FROM {$p}payments WHERE posting_year_id=$year AND method IN ('online','bank_transfer') AND TRIM(COALESCE(reference,''))='' $scope");
$add('olama_manage_registration_agreements','عقود غير مكتملة','agreements&status=draft',"SELECT COUNT(*) FROM {$p}agreements WHERE academic_year_id=$year AND status='draft'");
if (!$blind) $add('olama_review_cash_session','جلسات تنتظر المراجعة','cash-sessions',"SELECT COUNT(*) FROM {$p}cash_sessions WHERE posting_year_id=$year AND status='pending_review'");
$add($pay,'تسويات معلقة','settlements',"SELECT COUNT(*) FROM {$p}settlement_receipts WHERE posting_year_id=$year AND status='pending_settlement'");
?>
<div class="wrap" dir="rtl"><h1>الرئيسية · <?= esc_html($today) ?></h1>
<?php if (current_user_can($pay)):
$session=$wpdb->get_row("SELECT session_no,status FROM {$p}cash_sessions WHERE cashier_id=$user AND posting_year_id=$year ORDER BY id DESC LIMIT 1"); ?>
<a class="button" href="<?= esc_url(admin_url('admin.php?page=olama-registration-cash-sessions')) ?>">الصندوق · <?= esc_html($session?($session->session_no.' '.(['open'=>'مفتوح','closed'=>'مغلق','pending_review'=>'بانتظار المراجعة','rejected'=>'إعادة العد'][$session->status]??'')):'لا توجد جلسة') ?></a>
<?php endif; ?>
<div class="of-grid"><section class="of-card"><h2>تحتاج إلى إجراء</h2>
<?php if (!$tasks) echo '<p class="of-empty">لا مهام ظاهرة</p>';
foreach ($tasks as [$title,$route,$n]) echo '<p><a href="'.esc_url(admin_url('admin.php?page=olama-registration-'.$route)).'">'.esc_html("$title · $n").'</a></p>'; ?>
</section>
<?php if (current_user_can($pay)): ?>
<section class="of-card"><h2>أحدث سندات اليوم</h2><table class="widefat"><thead><tr><th>السند</th><th>الحساب</th><th>المبلغ</th></tr></thead><tbody>
<?php foreach ($wpdb->get_results("SELECT payment_no,family_uid,amount FROM {$p}payments WHERE posting_year_id=$year AND payment_date='$today' $scope ORDER BY id DESC LIMIT 15") as $row)
echo '<tr><td><a href="'.esc_url(add_query_arg(['page'=>'olama-registration-payments','s'=>$row->payment_no],admin_url('admin.php'))).'">'.esc_html($row->payment_no).'</a></td><td>'.esc_html($row->family_uid).'</td><td><bdi>'.number_format($row->amount,2).'</bdi></td></tr>'; ?>
</tbody></table></section><?php endif; ?></div></div>
