<?php
defined('ABSPATH') || exit;
$user_id=absint($_GET['movement_user']??0);
$from=sanitize_text_field($_GET['movement_from']??'');
$to=sanitize_text_field($_GET['movement_to']??'');
?>
<details class="olama-reg-section" <?php if (isset($_GET['unlinked'])) echo 'open'; ?>>
    <summary>مطابقة الحركات النقدية غير المرتبطة بجلسة</summary>
    <p>يعرض التقرير الحركات حسب منفذ التسجيل، بما فيها العكس والتحويلات والفروقات. الصافي للحركات المرحلة فقط، ولا يثبت حيازة النقد.</p>
    <form method="get">
        <input type="hidden" name="page" value="olama-registration-financial-accounts">
        <input type="hidden" name="year_id" value="<?php echo esc_attr($posting_year); ?>">
        <label>رقم المستخدم <input name="movement_user" type="number" min="1" value="<?php echo esc_attr($user_id?:''); ?>"></label>
        <label>من <input type="date" name="movement_from" value="<?php echo esc_attr($from); ?>"></label>
        <label>إلى <input type="date" name="movement_to" value="<?php echo esc_attr($to); ?>"></label>
        <button class="button" name="unlinked" value="1">عرض الحركات</button>
    </form>
    <?php if (isset($_GET['unlinked'])) :
        $report=Olama_Reg_Cash_Ownership::unlinked($posting_year,$user_id,$from,$to);
        if (is_wp_error($report)) : ?>
            <p role="alert"><?php echo esc_html($report->get_error_message()); ?></p>
        <?php else : ?>
            <p>عدد الحركات <?php echo count($report['rows']); ?> · صافي المرحّل <?php echo esc_html($money($report['net_minor']/100)); ?> د.أ</p>
            <table class="widefat striped">
                <thead><tr><th>المستخدم</th><th>التاريخ</th><th>الحساب</th><th>الحركة</th><th>المصدر</th><th>الحالة</th><th>المبلغ</th></tr></thead>
                <tbody>
                <?php foreach ($report['rows'] as $row) : ?>
                    <tr>
                        <?php foreach ([$row->display_name.' #'.$row->created_by,$row->movement_date,$row->account_name,
                            $row->movement_no.' #'.$row->id,$row->source_type.' #'.$row->source_id,$row->status,
                            ($row->direction==='out'?'−':'+').$money($row->amount)] as $cell) : ?>
                            <td><?php echo esc_html($cell); ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</details>
