<?php
defined('ABSPATH') || exit;
global $wpdb;
use Olama_Reg_Cheque_Book as Book;
$manage=!empty($cheque_manage) && current_user_can('olama_manage_cheques');
if (!$manage && !current_user_can('olama_manage_registration_reports')) return;
$p=$wpdb->prefix.'olama_';
$banks=$manage?$wpdb->get_results("SELECT id,account_name FROM {$p}financial_accounts WHERE type='bank' AND currency='JOD' AND is_active=1"):[];
$scope=!empty($year_id)?" WHERE b.received_year=".(int)$year_id." OR b.cleared_year=".(int)$year_id." OR b.status IN ('received','deposited')":"";
$rows=$wpdb->get_results("SELECT b.*,i.invoice_number FROM {$p}cheque_book b JOIN {$p}invoices i ON i.id=b.invoice_id $scope ORDER BY b.due_date,b.id");
$today=current_time('Y-m-d');
?>
<section class="olama-reg-section" id="cheque-book">
<h2>سجل الشيكات</h2>
<p>لا تخصم الشيكات غير المحصّلة من المديونية.</p>
<details><summary>مستحق خلال سبعة أيام أو متأخر</summary>
<?php foreach ($rows as $c) if (in_array($c->status,['received','deposited'],true) && $c->due_date<=gmdate('Y-m-d',strtotime($today.' +7 days'))) echo '<p>'.esc_html("$c->due_date · $c->check_no · $c->amount").'</p>'; ?>
</details>
<div style="overflow:auto"><table class="widefat striped"><thead><tr><th>الشيك والفاتورة</th><th>البنك</th><th>المبلغ</th><th>استلام</th><th>استحقاق</th><th>إيداع</th><th>تحصيل</th><th>الحالة</th><th>الإجراء</th></tr></thead><tbody>
<?php foreach ($rows as $c) : ?>
<tr><?php foreach ([$c->check_no.' / '.$c->invoice_number,$c->bank_name,$c->amount,$c->received_on,$c->due_date,$c->deposited_on,$c->cleared_on,Book::LABELS[$c->status]] as $value) echo '<td>'.esc_html($value??'—').'</td>'; ?>
<td><?php if ($manage && isset(Book::STATES[$c->status])) : ?>
<form method="post"><?php wp_nonce_field('olama_cheque'); Olama_Reg_Request::field(); ?>
<input type="hidden" name="cheque_id" value="<?php echo (int)$c->id; ?>">
<label>التاريخ<input type="date" name="event_date" value="<?php echo esc_attr($today); ?>" required></label>
<?php if ($c->status==='received') : ?><select name="bank" aria-label="حساب الإيداع"><option value="">اختر حساب الإيداع</option>
<?php foreach ($banks as $b) echo '<option value="'.(int)$b->id.'">'.esc_html($b->account_name).'</option>'; ?></select><?php endif; ?>
<label>السبب<input name="reason"></label>
<?php foreach (Book::STATES[$c->status] as $next) if ($next!=='returned'||current_user_can('olama_reverse_payments')) echo '<button class="button" name="cheque_action" value="'.esc_attr($next).'">'.esc_html(Book::LABELS[$next]).'</button>'; ?>
</form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<details><summary>شيكات سابقة احتفظت بمعالجتها الأصلية</summary>
<?php foreach ($wpdb->get_results("SELECT c.*,r.payment_no FROM {$p}cheques c JOIN {$p}payments r ON r.id=c.payment_id LEFT JOIN {$p}cheque_book b ON b.payment_id=r.id WHERE b.id IS NULL") as $old) echo '<p>'.esc_html("$old->check_no · $old->payment_no · $old->bank_name · $old->amount · $old->status").'</p>'; ?>
</details></section>
