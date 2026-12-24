<?php
defined( 'ABSPATH' ) || exit;
?>
<table class="family-ledger">
    <caption>ملخص فواتير العائلة بعد الخصومات والإشعارات (د.أ)</caption>
    <thead><tr>
        <th>الفاتورة</th><th>السنة</th><th>الخدمة</th><th>الصافي</th><th>المدفوع</th><th>المتبقي</th>
    </tr></thead>
    <tbody>
        <?php foreach ( $statement->invoices as $row ) : ?>
            <tr class="<?php echo $row === $selected ? 'current' : ''; ?>">
                <td><bdi><?php echo esc_html( $row->invoice_number ); ?></bdi>

                </td>
                <td dir="ltr"><?php echo esc_html( $row->school_year ?: '—' ); ?></td>
                <td><?php echo esc_html( $row->description ?: '—' ); ?></td>
                <td dir="ltr"><?php echo number_format( $row->total, 2 ); ?></td>
                <td dir="ltr"><?php echo number_format( $row->paid, 2 ); ?></td>
                <td dir="ltr"><?php echo number_format( $row->balance, 2 ); ?></td>
            </tr>
        <?php endforeach; ?>
        <tr class="sum">
            <td colspan="3">إجمالي العائلة</td>
            <td dir="ltr"><?php echo number_format( $statement->total, 2 ); ?></td>
            <td dir="ltr"><?php echo number_format( $statement->paid, 2 ); ?></td>
            <td dir="ltr"><?php echo number_format( $statement->balance, 2 ); ?></td>
        </tr>
    </tbody>
</table>
<?php if ( $selected ) : ?>
    <div class="allocation">
        <?php echo $reversal ? 'عكس دفعة الفاتورة' : 'الفاتورة المرتبطة بهذا السند'; ?>
        <bdi><?php echo esc_html( $selected->invoice_number ); ?></bdi>
        · المتبقي منها <strong><bdi dir="ltr"><?php echo number_format( $selected->balance, 2 ); ?></bdi> د.أ</strong>
    </div>
<?php endif; ?>
<table class="family-ledger">
    <caption>حركات الدفع المرحّلة للعائلة (د.أ)</caption>
    <thead><tr>
        <th>رقم السند</th><th>التاريخ</th><th>الفاتورة</th><th>طريقة الدفع</th><th>المبلغ</th>
    </tr></thead>
    <tbody>
        <?php foreach ( Olama_Reg_Collection::collapse($statement->payments) as $p ) :
            $current = (int) $p->id === (int) $payment->id;
            ?>
            <tr class="<?php echo $current ? 'current' : ''; ?>">
                <td><bdi><?php echo esc_html( Olama_Reg_Billing_Payment::get_receipt_number( $p ) ); ?></bdi>
                    <?php if ( $current ) echo ' • هذا السند'; ?>
                </td>
                <td dir="ltr"><?php echo esc_html( $p->payment_date ); ?></td>
                <td dir="ltr"><?php echo esc_html( $statement->invoices->{$p->invoice_id}->invoice_number ); ?></td>
                <td><?php echo esc_html( $methods[$p->method] ?? $p->method ); ?></td>
                <td dir="ltr" class="<?php echo $p->amount < 0 ? 'negative' : ''; ?>"><?php echo number_format( $p->amount, 2 ); ?></td>
            </tr>
        <?php endforeach; ?>
        <tr class="sum"><td colspan="4">صافي المدفوعات</td><td dir="ltr"><?php echo number_format( $statement->paid, 2 ); ?></td></tr>
    </tbody>
</table>
