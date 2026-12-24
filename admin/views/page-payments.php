<?php
/**
 * Payments Ledger and Receipt View
 */
if (!defined('ABSPATH'))
    exit;

global $wpdb;

$action = sanitize_text_field($_GET['action'] ?? '');
$payment_id = absint($_GET['id'] ?? 0);

// ── RECEIPT PRINT VIEW ────────────────────────────────────────────────────────
if (!empty($_GET['collect']) || $action==='new') {
    require __DIR__.'/page-collect.php';
    return;
}
if ($action === 'print_receipt' && $payment_id) {
    $ids=Olama_Reg_Collection::parts($payment_id);
    if (!$ids) wp_die('تعذر تحديد السند');
    if (count($ids)>1) {
        $p=$wpdb->prefix.'olama_';
        $parts=$wpdb->get_results("SELECT r.*,i.invoice_number FROM {$p}payments r JOIN {$p}invoices i ON i.id=r.invoice_id WHERE r.id IN (".implode(',',$ids).") ORDER BY r.id");
        if (count($parts)!==count($ids) || (Olama_Reg_Cash_Session::blind() && $parts[0]->received_by!=get_current_user_id())) wp_die('غير متاح');
        $r=$parts[0];
        echo '<!DOCTYPE html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>سند</title><body><h1>'.esc_html("سند $r->payment_no").'</h1><p>'.esc_html("$r->family_uid · $r->payment_date · $r->method · $r->status · $r->reference").'</p><table><tr><th>الفاتورة</th><th>القيمة</th></tr>';
        foreach($parts as $part) echo '<tr><td>'.esc_html($part->invoice_number).'</td><td>'.esc_html($part->amount).'</td></tr>';
        echo '</table><h2>الإجمالي '.number_format(array_sum(array_column($parts,'amount')),2).' د.أ</h2><button onclick="window.print()">طباعة</button></body></html>';
        exit;
    }
    $receipt = Olama_Reg_Billing_Payment::generate_receipt_data($payment_id);
    if (empty($receipt)) {
        wp_die(esc_html__('Receipt data not found.', 'olama-registration'));
    }

    $payment = $receipt['payment'];
    $invoice = $receipt['invoice'];
    $family = $receipt['family'];
    $statement = $invoice && !empty($payment->family_uid) && $invoice->family_uid === $payment->family_uid
        ? Olama_Reg_Receipt_Statement::for_payment($payment) : null;
    $selected = $statement->invoices->{$payment->invoice_id} ?? null;
    $receipt_items = array_values($statement->items ?? $invoice->items ?? []);
    $receipt_discount = $selected->discount ?? $invoice->discount ?? 0;
    $reversal = (float) $payment->amount < 0;
    $account = $receipt['account'] ?? null;
    $cash_session = $receipt['cash_session'] ?? null;
    $method_details = $receipt['method_details'] ?? null;
    $ext_customer_name = $receipt['ext_customer_name'] ?? null;
    $received_by_name = $receipt['received_by_name'];
    $receipt_no = Olama_Reg_Billing_Payment::get_receipt_number($payment);
    $status_label = Olama_Reg_Billing_Payment::get_status_label($payment);
    $school = get_option('olama_school_settings', []);
    $school_name = $school['school_name_ar'] ?? 'مدارس أوتاد الإبداع';
    $methods = [
        'cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'cheque' => 'شيك',
        'online' => 'دفع إلكتروني', 'reversal' => 'عكس قيد',
    ];
    $agreement = !empty($invoice->agreement_id) ? Olama_Reg_Agreement::get($invoice->agreement_id) : null;
    $fields = [
        $ext_customer_name ? 'العميل' : 'ولي الأمر' => $family->family_name ?? $ext_customer_name ?? $payment->family_uid,
        'تاريخ القبض' => $payment->payment_date,
        'طريقة الدفع' => $methods[$payment->method] ?? $payment->method,
        'الحساب' => $account->account_name ?? null,
        'رقم العقد' => $agreement->agreement_number ?? null,
        'الفاتورة' => $selected->invoice_number ?? $invoice->invoice_number ?? null,
        'رقم المرجع' => $payment->reference,
        'جلسة الصندوق' => $cash_session->session_no ?? null,
        'عكس السند رقم' => $payment->reversed_payment_id ?? null,
    ];
    if ($method_details && $payment->method === 'cheque') {
        $fields['حالة الشيك'] = Olama_Reg_Status_Labels::label($method_details->status, 'cheque');
        $fields['الاستحقاق'] = $method_details->due_date ?? null;
    } elseif ($method_details && $payment->method === 'bank_transfer') {
        $fields['حالة التحويل'] = Olama_Reg_Status_Labels::label($method_details->status, 'bank_transfer');
    } elseif ($method_details && $payment->method === 'online') {
        $fields['مزود الدفع'] = $method_details->provider ?? null;
        $fields['رقم العملية'] = $method_details->transaction_id ?? null;
    }

    $cards = [];
    if ($statement) {
        $cards[] = $statement->historical
            ? ['رصيد العائلة قبل الحركة', $statement->balance + $payment->amount, '']
            : ['صافي فواتير العائلة', $statement->total, ''];
    } elseif ($invoice) {
        $cards[] = ['إجمالي الفاتورة', $invoice->total, ''];
    }
    $cards[] = [$reversal ? 'قيمة العكس' : 'مبلغ هذا السند', $payment->amount, 'green'];
    if ($statement) {
        $cards[] = [$statement->historical ? 'متبقي العائلة بعد الحركة' : 'المتبقي على العائلة حالياً', $statement->balance, 'red'];
    } elseif ($invoice) {
        $cards[] = ['متبقي الفاتورة فقط', $invoice->balance, 'red'];
    }
    ?>
    <!doctype html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8">
        <title>سند قبض | <?php echo esc_html($receipt_no); ?></title>
        <style>
            @page{size:A4 portrait;margin:10mm}
            *{box-sizing:border-box}
            body{background:#edf1f5;color:#152e48;font:10pt/1.45 Tahoma,Arial;margin:0}
            main{width:210mm;min-height:297mm;background:white;padding:10mm;margin:6mm auto;box-shadow:0 6px 25px #16335419}
            nav{width:210mm;margin:5mm auto}
            button{background:#153653;color:white;border:0;border-radius:6px;font:inherit;padding:2mm 6mm;cursor:pointer}
            header,nav,footer,.sign{display:flex;justify-content:space-between;align-items:center}
            header{border-top:1mm solid #dd850f;padding:3mm 0;border-bottom:1px solid #cad4de}
            h1,h2{margin:0;font-size:15pt}
            h2{font-size:14pt;color:#173451}
            small,span{color:#50677b;font-size:9pt}
            .info,.cards{display:grid;grid-template-columns:1fr 1fr;gap:1.6mm 5mm;margin:3mm 0}
            .info span{display:inline-block;width:26mm}
            .cards{grid-template-columns:repeat(3,1fr);gap:3mm;margin-bottom:1mm}
            .cards div{padding:2mm;text-align:center;border:1px solid currentColor;border-radius:2mm;font-weight:bold}
            .cards b{display:block;font:700 16pt Arial}
            caption{text-align:right;font-weight:bold;font-size:10.5pt;margin:3mm 0 1.5mm;border-right:1mm solid #df8b1b;padding-right:2mm}
            table{width:100%;border-collapse:collapse;text-align:center;font:9.5pt/1.4 Arial}
            td,th{padding:1.25mm 1mm;border-bottom:1px solid #d6dfe6}
            th{background:#f0f4f7;border-top:1px solid #c0cdd7}
            tr{break-inside:avoid}
            .current{background:#ecf8f0;color:#075937;font-weight:bold;border-right:1mm solid}
            .sum{font-weight:bold;background:#fff7e8;border-bottom:1px solid #d19239}
            .sign{margin:6mm 8mm 4mm;text-align:center}
            .sign div{width:60mm}
            .line{margin-top:7mm;border-top:1px dashed #8293a2}
            footer{padding-top:2mm;border-top:1px solid #bac6ce;color:#536679;font-size:8.5pt}
            @media print{nav{display:none}
            main{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}
            body{background:white}
            caption{break-after:avoid}
            }
            header svg{margin-left:3mm}
            header div:first-of-type{margin-left:auto}
            h1,h2{margin-bottom:1mm}
            em{font: bold 9pt Tahoma;color:#13654b;border:1px solid #a2d3c2;padding:.3mm 2mm;border-radius:5mm}
            .cards div{border-width:0 0 .7mm;background:#fff7e9;color:#884400}
            .cards .green{background:#edf9f3;color:#096844}
            .cards .red{background:#fff0f1;color:#a22631}
            .cards b:after{content:" د.أ";font:9pt Tahoma}
            .allocation{padding:2mm 0;font-size:9.5pt;color:#173451}
            .info>div{padding:1mm 0;border-bottom:1px dotted #cdd6de}
            td,th{font-family:Tahoma,Arial;font-variant-numeric:tabular-nums}
            td:last-child{font-weight:bold}
            th{color:#173451}
            thead{display:table-header-group}
            button:hover{background:#285a82}
            @media screen{main{min-height:auto;border-radius:3mm}
            nav{font-weight:bold}
            }
            @media print{*{print-color-adjust:exact}
            header,.cards,.sign,footer{break-inside:avoid}
            .sum{break-before:avoid}
            }
            .negative{color:#a22631}
            td,.info>div{overflow-wrap:anywhere}
            .info>div{break-inside:avoid}
            .info .notes{grid-column:1/-1}
            .sign,.sign div{max-width:100%}
            tr:has(+ .sum){break-after:avoid}
        </style>
    </head>
    <body>
    <nav>معاينة السند <button onclick="window.print()">طباعة أو حفظ PDF</button></nav>
    <main>
        <header>
            <svg width="52" height="52" viewBox="0 0 56 56" aria-hidden="true"><rect width="56" height="56" rx="14" fill="#173451"/><path d="M9 23 Q18 21 28 28 Q38 21 47 23 V41 Q37 39 28 45 Q19 39 9 41Z M28 28V45" stroke="white" stroke-width="2" fill="none"/><path fill="#ffae35" d="M28 5L31 13L40 14L33 19L35 26L28 21L21 26L23 19L16 14L25 13Z"/></svg>
            <div>
                <h2><?php echo esc_html($school_name); ?></h2>
                <?php if ($payment->family_uid): ?>
                    رقم الملف <bdi><?php echo esc_html($payment->family_uid); ?></bdi>
                <?php endif; ?>
            </div>
            <div style="text-align:left">
                <h1><?php echo $reversal ? 'سند عكس قبض' : 'سند قبض مالي'; ?></h1>
                <bdi><?php echo esc_html($receipt_no); ?></bdi> | <em><?php echo esc_html($status_label); ?></em>
            </div>
        </header>
        <section class="info">
            <?php foreach ($fields as $label => $value):
                if (trim((string) $value) === '') continue; ?>
                <div><span><?php echo esc_html($label); ?></span><bdi><?php echo esc_html($value); ?></bdi></div>
            <?php endforeach; ?>
            <?php if ($payment->notes): ?>
                <div class="notes"><span>ملاحظات</span><?php echo esc_html($payment->notes); ?></div>
            <?php endif; ?>
        </section>
        <section class="cards">
            <?php foreach ($cards as [$label, $amount, $color]): ?>
                <div class="<?php echo esc_attr($color); ?>"><?php echo esc_html($label); ?>
                    <b><bdi dir="ltr"><?php echo number_format($amount, 2); ?></bdi></b>
                </div>
            <?php endforeach; ?>
        </section>
        <?php if ($statement): ?>
            <small>
                <?php echo $statement->historical ? 'أرصدة جميع السنوات عند الترحيل' : 'أرصدة جميع السنوات وقت الطباعة (لا يتوفر كشف محفوظ عند الترحيل)'; ?>
                <bdi dir="ltr"><?php echo esc_html($statement->as_of); ?></bdi> · المبالغ بالدينار الأردني
            </small>
        <?php endif; ?>

        <?php if ($receipt_items && (!$selected || count($receipt_items) > 1 || $receipt_discount > 0
            || (float) $receipt_items[0]->quantity !== 1.0 || !$selected->description
            || round($receipt_items[0]->line_total, 2) !== round($selected->total, 2))): ?>
            <table>
                <caption>تفاصيل الفاتورة والخدمات</caption>
                <thead><tr><th>الخدمة</th><th>العدد</th><th>القيمة</th></tr></thead>
                <tbody>
                <?php foreach ($receipt_items as $item): ?>
                    <tr><td><?php echo esc_html($item->description); ?></td>
                        <td><?php echo esc_html($item->quantity); ?></td>
                        <td><?php echo number_format($item->line_total, 2); ?></td></tr>
                <?php endforeach; ?>
                <?php if ($receipt_discount > 0): ?>
                    <tr><td colspan="2">الخصم الممنوح</td><td dir="ltr"><?php echo number_format(-$receipt_discount, 2); ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($statement):
            include __DIR__ . '/partial-receipt-statement.php';
        elseif ($invoice):
            $all_payments = Olama_Reg_Billing_Payment::get_invoice_payments((int) $invoice->id); ?>
            <table>
                <caption>سجل دفعات الفاتورة (د.أ)</caption>
                <thead><tr><th>السند</th><th>التاريخ</th><th>طريقة الدفع</th><th>المبلغ</th></tr></thead>
                <tbody>
                <?php foreach ($all_payments as $p):
                    $current = (int) $p->id === $payment_id; ?>
                    <tr class="<?php echo $current ? 'current' : ''; ?>">
                        <td><?php echo esc_html(Olama_Reg_Billing_Payment::get_receipt_number($p)); ?>
                            <?php if ($current) echo ' • هذا السند'; ?></td>
                        <td dir="ltr"><?php echo esc_html($p->payment_date); ?></td>
                        <td><?php echo esc_html($methods[$p->method] ?? $p->method); ?></td>
                        <td dir="ltr" class="<?php echo $p->amount < 0 ? 'negative' : ''; ?>"><?php echo number_format($p->amount, 2); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <section class="sign">
            <div>أمين الصندوق · <?php echo esc_html($received_by_name ?: 'المحاسب المسؤول'); ?><div class="line"></div></div>
            <div>توقيع <?php echo $ext_customer_name ? 'العميل' : 'ولي الأمر'; ?><div class="line"></div></div>
        </section>
        <footer><?php echo esc_html($school_name); ?><bdi><?php echo esc_html($receipt_no); ?></bdi></footer>
    </main>
    </body>

    </html>
    <?php
    exit;
}

// ── REGULAR LIST VIEW ─────────────────────────────────────────────────────────
require_once OLAMA_REG_PATH.'includes/class-reg-payment-correction.php';
$can_correct=Olama_Reg_Payment_Correction::permitted();
$correction=null;
$correct_id=absint($_GET['correct_method']??0);
if ($correct_id && isset($_POST['save_correction'])) {
    check_admin_referer('correct_payment_'.$correct_id);
    $correction=($_POST['old_method']??'')==='cash'
        ? Olama_Reg_Payment_Correction::request($correct_id,absint($_POST['new_account']??0),wp_unslash($_POST['new_reference']??''),wp_unslash($_POST['correction_reason']??''))
        : Olama_Reg_Payment_Correction::change($correct_id,sanitize_key($_POST['old_method']??''),
        absint($_POST['new_account']??0),wp_unslash($_POST['new_reference']??''),wp_unslash($_POST['correction_reason']??''));
}
$active_period=Olama_Reg_Fiscal_Year::active();
$can_correct=$can_correct && $active_period && !Olama_Reg_Fiscal_Year::closed($active_period);
$posting_year = absint($_GET['year_id'] ?? Olama_Reg_Fiscal_Year::active());
$filter_method = sanitize_text_field($_GET['method'] ?? '');
$search_q = sanitize_text_field($_GET['s'] ?? '');

$blind=Olama_Reg_Cash_Session::blind();
$where = $blind?'p.received_by='.(int)get_current_user_id():'1=1';
if (!empty($_GET['missing'])) $where.=" AND p.method IN ('online','bank_transfer') AND TRIM(COALESCE(p.reference,''))=''";
$params = [];

if ($posting_year) {
    $where .= ' AND p.posting_year_id=%d';
    $params[] = $posting_year;
}
if ($filter_method) {
    $where .= " AND p.method = %s";
    $params[] = $filter_method;
}
if ($search_q) {
    $like = '%' . $wpdb->esc_like($search_q) . '%';
    $where .= " AND (p.payment_no LIKE %s OR p.family_uid LIKE %s OR i.invoice_number LIKE %s OR f.sponsor_full_name LIKE %s OR f.father_name LIKE %s OR c.customer_name LIKE %s OR c.customer_uid LIKE %s)";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query = "SELECT p.*, i.invoice_number, COALESCE(f.sponsor_full_name, f.father_name, f.mother_name, c.customer_name, '') AS father_first_name, '' AS father_family_name, u.display_name AS received_by_name, a.account_name, cs.session_no
          FROM " . $wpdb->prefix . "olama_payments p
          LEFT JOIN " . $wpdb->prefix . "olama_invoices i ON i.id = p.invoice_id
          LEFT JOIN " . olama_core()->read_models()->table( 'families' ) . " f
            ON f.family_uid = p.family_uid
            OR (f.oracle_family_id = COALESCE(NULLIF(p.oracle_family_id, ''), p.family_uid))
          LEFT JOIN " . $wpdb->prefix . "olama_customers c ON c.customer_uid = p.family_uid OR c.id = i.ext_customer_id
          LEFT JOIN {$wpdb->users} u ON u.ID = p.received_by
          LEFT JOIN " . $wpdb->prefix . "olama_financial_accounts a ON a.id = p.account_id
          LEFT JOIN " . $wpdb->prefix . "olama_cash_sessions cs ON cs.id = p.cash_session_id
          WHERE {$where}
          ORDER BY p.payment_date DESC, p.id DESC";

if (!empty($params)) {
    $payments = $wpdb->get_results($wpdb->prepare($query, ...$params)) ?: [];
} else {
    $payments = $wpdb->get_results($query) ?: [];
}
?>
<?php
// Aggregate totals for the current filter
 $payments=Olama_Reg_Collection::collapse($payments);
$_pay_total_query = "SELECT COALESCE(SUM(p.amount),0)
          FROM " . $wpdb->prefix . "olama_payments p
          LEFT JOIN " . $wpdb->prefix . "olama_invoices i ON i.id = p.invoice_id
          LEFT JOIN " . olama_core()->read_models()->table( 'families' ) . " f
            ON f.family_uid = p.family_uid
            OR (f.oracle_family_id = COALESCE(NULLIF(p.oracle_family_id, ''), p.family_uid))
          LEFT JOIN " . $wpdb->prefix . "olama_customers c ON c.customer_uid = p.family_uid OR c.id = i.ext_customer_id
          WHERE {$where}
            AND (p.status IS NULL OR p.status = '' OR p.status IN ('posted','reversed'))";
$_pay_total = ! empty( $params )
    ? $wpdb->get_var( $wpdb->prepare( $_pay_total_query, ...$params ) )
    : $wpdb->get_var( $_pay_total_query );
?>
<div class="wrap olama-reg-wrap" dir="rtl">

    <div class="olama-reg-page-header">
        <h1>
            <span class="dashicons dashicons-money-alt"></span>
            <?php esc_html_e('سجل السندات والمدفوعات المستلمة', 'olama-registration'); ?>
        </h1>
        <div style="display:flex; gap:12px; align-items:center;">
            <?php if (!$blind): ?><span class="olama-reg-uid-badge olama-reg-uid-badge--lg"
                style="background:linear-gradient(135deg,#2E7D32,#1B5E20);">
                <?php echo esc_html(number_format((float) $_pay_total, 2)); ?>
                <?php esc_html_e('إجمالي المحصل', 'olama-registration'); ?>
            </span><?php endif; ?>
            <button class="olama-reg-btn olama-reg-btn--primary" id="olama-reg-open-general-payment-btn">
                <span class="dashicons dashicons-plus"></span>
                <?php esc_html_e('تسجيل دفعة', 'olama-registration'); ?>
            </button>
        </div>
    </div>

    <?php if (current_user_can('olama_approve_payment_correction')):
    if (isset($_POST['ticket'])) {
        check_admin_referer('cash_fix');
        $decision=Olama_Reg_Payment_Correction::approve(absint($_POST['ticket']),isset($_POST['decline']));
        echo esc_html(is_wp_error($decision)?$decision->get_error_message():'تم تسجيل القرار');
    }
    $p=$wpdb->prefix.'olama_';
    foreach ($wpdb->get_results("SELECT q.*,r.payment_no,r.amount FROM {$p}billing_audit q JOIN {$p}payments r ON r.id=q.entity_id WHERE q.action='cash_fix_requested' AND q.actor_id<>".(int)get_current_user_id()." AND NOT EXISTS (SELECT 1 FROM {$p}billing_audit d WHERE d.entity_type='cash_fix' AND d.entity_id=q.id)") as $q):
    $d=json_decode($q->after_state); ?>
    <form method="post"><?php wp_nonce_field('cash_fix'); Olama_Reg_Request::field(); ?>
    <input type="hidden" name="ticket" value="<?= (int)$q->id ?>">
    <?= esc_html("تصحيح نقدي · $q->payment_no · $q->amount · $d->target #$d->account · $d->reference · $d->reason") ?>
    <button>اعتماد</button><button name="decline">رفض</button></form>
    <?php endforeach; endif; if ($correction===true) : ?>
        <div role="status" class="notice notice-success inline"><p>تم تسجيل العملية. تصحيح النقد ينتظر موافقة مستخدم آخر.</p></div>
    <?php elseif ($correct_id && $can_correct) : ?>
        <?php if (is_wp_error($correction)) echo '<div class="notice notice-error inline"><p>'.esc_html($correction->get_error_message()).'</p></div>';
        $selected_payment=$wpdb->get_row("SELECT * FROM {$wpdb->prefix}olama_payments WHERE id=$correct_id");
        if ($selected_payment && (int)$selected_payment->posting_year_id===$active_period && Olama_Reg_Payment_Correction::eligible($selected_payment)) :
            $methods=Olama_Reg_Billing_Reports::get_method_labels();
            $choices=$wpdb->get_results("SELECT id,account_name,type FROM {$wpdb->prefix}olama_financial_accounts WHERE is_active=1 ORDER BY account_name");
        ?>
        <form method="post" class="olama-reg-section" id="correct-receipt">
            <?php Olama_Reg_Request::field(); wp_nonce_field('correct_payment_'.$correct_id); ?>
            <input type="hidden" name="old_method" value="<?php echo esc_attr($selected_payment->method); ?>">
            <h3 class="olama-reg-section-title">تصحيح طريقة الدفع · <?php echo esc_html(Olama_Reg_Billing_Payment::get_receipt_number($selected_payment)); ?></h3>
            <div style="padding:16px">
                <p>الطريقة الحالية <strong><?php echo esc_html($methods[$selected_payment->method]); ?></strong> · المبلغ <strong><?php echo esc_html(number_format($selected_payment->amount,2)); ?></strong> · <?php echo esc_html($selected_payment->payment_date); ?></p>
                <p>سيُنقل المبلغ إلى الحساب المختار بنفس تاريخ القبض دون تغيير رصيد الفاتورة. هذا تصحيح لسند مسجل ولا ينفّذ تحويلاً أو تحصيلاً فعلياً.</p>
                <label>الطريقة والحساب الجديدان
                    <select required name="new_account" onchange="this.form.new_reference.required=this.selectedOptions[0].dataset.method!=='cash'; this.form.new_reference.disabled=!this.form.new_reference.required">
                        <option value="">اختر الحساب</option>
                        <?php foreach ($choices as $choice) {
                            $key=array_search($choice->type,Olama_Reg_Payment_Correction::TYPES,true);
                            if (!$key || $key===$selected_payment->method) continue;
                            echo '<option data-method="'.esc_attr($key).'" value="'.(int)$choice->id.'">'.esc_html($methods[$key].' · '.$choice->account_name).'</option>';
                        } ?>
                    </select>
                </label>
                <label>مرجع الدفع غير النقدي <input name="new_reference" maxlength="150"></label>
                <p><label>سبب التصحيح <input class="regular-text" name="correction_reason" required></label></p>
                <button class="button button-primary" name="save_correction" value="1">إرسال التصحيح</button>
                <a class="button" href="<?php echo esc_url(remove_query_arg('correct_method')); ?>">إلغاء</a>
            </div>
        </form>
        <?php else : ?><p>هذا السند غير متاح للتصحيح المباشر.</p><?php endif; ?>
    <?php endif; ?>
    <!-- Notice area -->
    <div id="olama-reg-notice" class="olama-reg-notice" style="display:none;"></div>

    <!-- ── FILTERS BAR ─────────────────────────────────────────────── -->
    <div class="olama-reg-filter-bar">
        <form method="get" class="olama-reg-filter-form">
            <?php Olama_Reg_Fiscal_Year::selector($posting_year); ?>
            <input type="hidden" name="page" value="olama-registration-payments">

            <div class="olama-reg-filter-group">
                <label><?php esc_html_e('بحث في المدفوعات', 'olama-registration'); ?></label>
                <input type="text" name="s" value="<?php echo esc_attr($search_q); ?>"
                    placeholder="<?php esc_attr_e('اسم ولي الأمر، رقم الملف...', 'olama-registration'); ?>"
                    class="olama-reg-filter-input">
            </div>

            <div class="olama-reg-filter-group">
                <label><?php esc_html_e('طريقة السداد', 'olama-registration'); ?></label>
                <select name="method" class="olama-reg-filter-input">
                    <option value=""><?php esc_html_e('جميع الطرق', 'olama-registration'); ?></option>
                    <option value="cash" <?php selected($filter_method, 'cash'); ?>>
                        <?php esc_html_e('نقدي (كاش)', 'olama-registration'); ?></option>
                    <option value="bank_transfer" <?php selected($filter_method, 'bank_transfer'); ?>>
                        <?php esc_html_e('تحويل بنكي', 'olama-registration'); ?></option>
                    <option value="cheque" <?php selected($filter_method, 'cheque'); ?>>
                        <?php esc_html_e('شيك', 'olama-registration'); ?></option>
                    <option value="online" <?php selected($filter_method, 'online'); ?>>
                        <?php esc_html_e('دفع إلكتروني', 'olama-registration'); ?></option>
                </select>
            </div>

            <div class="olama-reg-filter-group">
                <button type="submit" class="olama-reg-btn olama-reg-btn--primary">
                    <span class="dashicons dashicons-search"></span>
                    <?php esc_html_e('تصفية', 'olama-registration'); ?>
                </button>
            </div>
        </form>
    </div>

    <!-- ── PAYMENTS GRID TABLE ────────────────────────────────────── -->
    <div class="olama-reg-section">
        <h3 class="olama-reg-section-title">
            <span class="dashicons dashicons-list-view"></span>
            <?php esc_html_e('عمليات القبض المسجلة', 'olama-registration'); ?>
        </h3>
        <div class="olama-reg-table-wrap">
            <table class="olama-reg-fin-table">
                <thead>
                    <tr>
                        <th style="width:70px;"><?php esc_html_e('رقم السند', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('تاريخ القبض', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('رقم الفاتورة', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('رقم الملف', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('ولي الأمر', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('القيمة المقبوضة', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('طريقة الدفع', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('الحالة', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('الحساب المالي', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('جلسة الصندوق', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('رقم المرجع / الشيك', 'olama-registration'); ?></th>
                        <th><?php esc_html_e('المستلم', 'olama-registration'); ?></th>
                        <th style="width:60px;"><?php esc_html_e('إيصال', 'olama-registration'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="13" class="olama-reg-empty-state">
                                <span class="dashicons dashicons-info"></span><br>
                                <?php esc_html_e('لا يوجد أي عمليات دفع مسجلة مطابقة.', 'olama-registration'); ?>
                            </td>
                        </tr>
                    <?php else: 
                        $reversed_ids = [];
                        foreach ($payments as $p) {
                            if (!empty($p->reversed_payment_id)) {
                                $reversed_ids[] = (int) $p->reversed_payment_id;
                            } elseif (strpos($p->reference ?? '', 'REVERSAL-') === 0) {
                                $reversed_ids[] = (int) str_replace('REVERSAL-', '', $p->reference);
                            }
                        }
                    ?>
                        <?php foreach ($payments as $pay):
                            $method_cfg = [
                                'cash' => ['label' => 'نقدي', 'class' => 'reg-method-pill--cash'],
                                'bank_transfer' => ['label' => 'تحويل بنكي', 'class' => 'reg-method-pill--transfer'],
                                'cheque' => ['label' => 'شيك بنكي', 'class' => 'reg-method-pill--cheque'],
                                'online' => ['label' => 'دفع إلكتروني', 'class' => 'reg-method-pill--online'],
                            ];
                            $m = $method_cfg[$pay->method] ?? ['label' => $pay->method, 'class' => 'reg-method-pill--cash'];
                            $is_reversal = (float) $pay->amount < 0;
                            ?>
                            <tr<?php echo $is_reversal ? ' class="os-hub-row--reversal"' : ''; ?>>
                                <td><span
                                        style="font-weight:700; color:var(--reg-text-muted);"><?php echo esc_html(Olama_Reg_Billing_Payment::get_receipt_number($pay)); ?></span>
                                </td>
                                <td style="color:var(--reg-text-muted);"><?php echo esc_html($pay->payment_date); ?></td>
                                <td><strong><?php echo esc_html($pay->invoice_number ?: '—'); ?></strong></td>
                                <td><span class="olama-reg-uid-badge"><?php echo esc_html($pay->family_uid); ?></span></td>
                                <td><?php echo esc_html($pay->father_first_name . ' ' . $pay->father_family_name); ?></td>
                                <td style="color:var(--reg-success); font-weight:800; font-size:15px;">
                                    <?php echo esc_html(number_format($pay->amount, 2)); ?>
                                </td>
                                <td>
                                    <span class="reg-method-pill <?php echo esc_attr($m['class']); ?>">
                                        <?php echo esc_html($m['label']); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html(Olama_Reg_Billing_Payment::get_status_label($pay)); ?></td>
                                <td><?php echo esc_html($pay->account_name ?: '—'); ?></td>
                                <td><?php echo esc_html($pay->session_no ?: '—'); ?></td>
                                <td><?php echo esc_html($pay->reference ?: '—'); ?></td>
                                <td><?php echo esc_html($pay->received_by_name); ?></td>
                                <td style="text-align:center;">
                                    <a href="<?php echo esc_url(add_query_arg(['action' => 'print_receipt', 'id' => $pay->id], admin_url('admin.php?page=olama-registration-payments'))); ?>"
                                        target="_blank" class="button button-small"
                                        title="<?php esc_attr_e('طباعة سند القبض', 'olama-registration'); ?>">
                                        <span class="dashicons dashicons-printer"></span>
                                    </a>
                                    <?php if ($can_correct && (int)$pay->posting_year_id===$active_period && Olama_Reg_Payment_Correction::eligible($pay)) : ?>
                                        <a class="button button-small" href="<?php echo esc_url(add_query_arg('correct_method',(int)$pay->id).'#correct-receipt'); ?>">تصحيح طريقة الدفع</a>
                                    <?php endif; ?>
                                    <?php if ((float) $pay->amount > 0 && $pay->method !== 'reversal'): 
                                        $is_already_reversed = in_array((int) $pay->id, $reversed_ids, true) || (string)($pay->status ?? '') === 'reversed';
                                        if ($is_already_reversed):
                                    ?>
                                        <button class="button button-small" disabled
                                            style="opacity:0.5; cursor:not-allowed;"
                                            title="<?php esc_attr_e('هذا السند معكوس مسبقاً', 'olama-registration'); ?>">
                                            <span class="dashicons dashicons-undo"></span>
                                        </button>
                                    <?php else: ?>
                                        <button class="button button-small olama-reg-reverse-payment-btn"
                                            data-id="<?php echo esc_attr($pay->id); ?>"
                                            title="<?php esc_attr_e('عكس السند', 'olama-registration'); ?>"
                                            style="color:#c62828;">
                                            <span class="dashicons dashicons-undo"></span>
                                        </button>
                                    <?php endif; endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
