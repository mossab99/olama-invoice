<?php
defined('ABSPATH') || exit;
$actions=[
    'assign_cash'=>['تخصيص حساب نقدي',['cashier'=>'رقم المستخدم','cash_account'=>'رقم حساب الصندوق']],
    'release_hold'=>['رفع إيقاف CSH-2026-00001 بعد المطابقة',['counted'=>'الجرد الفعلي','reason'=>'محضر المطابقة']],
];
if (current_user_can('olama_transfer_cash_bank')) $actions['deposit_cash']=['إيداع نقدي',['session'=>'معرف الجلسة','bank'=>'رقم حساب البنك','date'=>'تاريخ الإيداع','amount'=>'المبلغ','slip'=>'رقم القسيمة']];
foreach ($actions as $key=>[$label,$inputs]) : ?>
<details class="olama-reg-section">
    <summary><?php echo esc_html($label); ?></summary>
    <form method="post">
        <?php wp_nonce_field('olama_financial_accounts_action','olama_financial_accounts_nonce'); Olama_Reg_Request::field(); ?>
        <?php foreach ($inputs as $name=>$title) : ?>
        <label><?php echo esc_html($title); ?>
            <input required name="<?php echo esc_attr($name); ?>" type="<?php echo $name==='date'?'date':'text'; ?>">
        </label>
        <?php endforeach; ?>
        <button class="button" name="financial_action" value="<?php echo esc_attr($key); ?>">تأكيد</button>
    </form>
</details>
<?php endforeach; ?>
<details><summary>فحص سلامة السندات والحركات</summary>
<?php try {
    $issues=Olama_Reg_Finance::integrity($posting_year);
    echo '<p>'.count($issues).' ملاحظات</p>';
    foreach ($issues as $issue) echo '<p>'.esc_html($issue).'</p>';
} catch (Throwable $e) { echo '<p>تعذر فحص الحركات.</p>'; } ?>
</details>
