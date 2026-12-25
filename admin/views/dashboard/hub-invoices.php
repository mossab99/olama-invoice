<?php
defined('ABSPATH') || exit;
if (!$invoices) {
    echo '<p class="of-empty">لا توجد فواتير مطابقة.</p>';
    return;
}
?>
<div class="of-bills" dir="rtl">
<?php foreach ($invoices as $inv):
    $agreement=!empty($inv->agreement_id);
    $kind=$agreement?'عقد':(['service'=>'خدمة','agreement'=>'عقد','general'=>'عام'][$inv->fee_subject_type??'']??'فاتورة');
    $name=$inv->fee_template_name ?: ($inv->fee_subject_value??'');
    $payer=trim($inv->father_first_name.' '.$inv->father_family_name);
?>
<article class="of-bill">
    <header>
        <strong><bdi dir="ltr"><?= esc_html($inv->invoice_number) ?></bdi></strong>
        <span class="olama-reg-badge olama-reg-badge--<?= esc_attr(Olama_Reg_Status_Labels::badge_class($inv->status,'invoice')) ?>"><?= esc_html(Olama_Reg_Status_Labels::label($inv->status,'invoice')) ?></span>
        <time><?= esc_html($inv->issue_date) ?></time>
        <div class="of-bill-actions"><?php require __DIR__.'/../partial-invoice-actions.php'; ?></div>
    </header>
    <div class="of-bill-body">
        <div>
            <strong><?= esc_html($kind.($name?' · '.$name:'')) ?></strong>
            <?php if ($agreement && !empty($inv->agreement_number)): ?>
                <a href="<?= esc_url(admin_url('admin.php?page=olama-registration-agreements&action=edit&id='.(int)$inv->agreement_id)) ?>"><bdi><?= esc_html($inv->agreement_number) ?></bdi></a>
            <?php endif; ?>
            <div><?= esc_html($payer) ?> · ملف <bdi><?= esc_html($inv->oracle_family_id ?: $inv->family_uid) ?></bdi></div>
            <?php if (!empty($inv->covered_children_names)): ?><div>الأبناء · <?= esc_html(implode('، ',$inv->covered_children_names)) ?></div><?php endif; ?>
        </div>
        <dl>
            <?php foreach (['الإجمالي'=>$inv->effective_total??$inv->total,'الخصم'=>$inv->discount??0,'المدفوع'=>$inv->amount_paid,'المتبقي'=>$inv->balance] as $label=>$amount): ?>
            <div><dt><?= esc_html($label) ?></dt><dd><bdi dir="ltr"><?= number_format((float)$amount,2) ?></bdi></dd></div>
            <?php endforeach; ?>
        </dl>
    </div>
    <?php if (!empty($inv->debit_notes_total)||!empty($inv->credit_notes_total)): ?><small>الإجمالي يشمل الإشعارات المالية</small><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
