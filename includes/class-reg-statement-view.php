<?php
defined('ABSPATH') || exit;

/** Shared standalone print document and embedded statement for the dashboard and reports. */
final class Olama_Reg_Statement_View {
    public static function render(array $report, bool $standalone = false): string {
        global $wpdb;
        $entity = $report['entity'];
        if ($entity['uid'] === '') {
            return '<p>اختر العائلة أو العميل لعرض كشف الحساب.</p>';
        }
        $filters = $report['filters'];
        $year = (int) $filters['year_id'];
        $school = get_option('olama_school_settings', []);
        $names = ['general' => 'خدمات عامة للعائلة'];
        $aliases = [];
        if ($entity['type'] === 'family') {
            foreach (Olama_Reg_Core_Gateway::students_for_family($entity['uid']) as $student) {
                $names[$student->student_uid] = $student->display_name ?: $student->student_uid;
                if ($student->oracle_student_id) {
                    $aliases[$student->oracle_student_id] = $student->student_uid;
                }
            }
        }
        $bills = [];
        $rows = [];
        $admin = current_user_can('manage_options');
        $can_invoice = $admin || current_user_can('olama_manage_registration_invoices');
        $can_pay = $admin || current_user_can('olama_manage_registration_payments');
        foreach ($report['rows'] as $row) {
            $id = (int) $row->invoice_id;
            $type = $row->entry_type;
            $payment = in_array($type, ['payment', 'payment_reversal'], true);
            $url = '';
            if ($payment && $can_pay) {
                $url = admin_url('admin.php?page=olama-registration-payments&action=print_receipt&id=' . (int) $row->sort_id);
            } elseif ($can_invoice && !$payment) {
                $url = admin_url('admin.php?page=olama-registration-invoices&action=print&id=' . $id);
            }
            if ($type === 'invoice') {
                $bills[$id] = [
                    'ref' => $row->reference_no, 'url' => $url, 'students' => [], 'items' => [],
                    'fallback' => $row->details ?: self::label($row),
                ];
            }
            $rows[] = [
                'date' => $row->movement_date, 'type' => $type, 'subtype' => $row->entry_subtype,
                'ref' => $row->reference_no, 'id' => (int) $row->sort_id, 'invoice' => $id,
                'original' => (int) $row->original_id, 'url' => $url,
                'amount' => (int) round(($row->debit_amount - $row->credit_amount) * 100),
                'description' => $payment ? self::label($row) : $row->details,
            ];
        }
        if (!empty($report['failed']) || ($rows && !$bills)) {
            return '<p role="alert">تعذّر تحميل كامل كشف الحساب.</p>';
        }
        // Only query invoice IDs already selected by the authorized report.
        if ($bills) {
            $ids = implode(',', array_keys($bills));
            $lines = $wpdb->get_results(
                "SELECT i.id, d.description, COALESCE(NULLIF(d.student_uid,''), NULLIF(f.student_uid,''),
                    NULLIF(f.child_id,''), i.student_uid) AS student
                 FROM {$wpdb->prefix}olama_invoices i
                 LEFT JOIN {$wpdb->prefix}olama_invoice_items d ON d.invoice_id=i.id
                 LEFT JOIN {$wpdb->prefix}olama_agreement_fees f ON f.id=d.agreement_fee_id
                 WHERE i.id IN ($ids) ORDER BY i.id, d.id"
            );
            if ($wpdb->last_error) return '<p role="alert">تعذّر تحميل تفاصيل الفواتير.</p>';
            foreach ($lines as $line) {
                $bill = &$bills[$line->id];
                if ($line->description) $bill['items'][] = $line->description;
                $student = $aliases[$line->student] ?? $line->student;
                if ($student) $bill['students'][] = (string) $student;
                unset($bill);
            }
            $legacy = $wpdb->get_results(
                "SELECT invoice_id, COALESCE(NULLIF(student_uid,''),child_id) AS student
                 FROM {$wpdb->prefix}olama_agreement_fees WHERE invoice_id IN ($ids)
                 AND COALESCE(status,'') NOT IN ('cancelled','cancelled_by_adjustment')"
            );
            if ($wpdb->last_error) return '<p role="alert">تعذّر تحميل بيانات رسوم العقود.</p>';
            $fallback = [];
            foreach ($legacy as $fee) {
                if ($fee->student) $fallback[$fee->invoice_id][] = (string) ($aliases[$fee->student] ?? $fee->student);
            }
            foreach ($bills as $id => &$bill) {
                $bill['students'] = array_values(array_unique($bill['students'] ?: ($fallback[$id] ?? ['general'])));
                foreach ($bill['students'] as $student) $names[$student] ??= $student;
                $bill['name'] = implode('، ', array_unique($bill['items'])) ?: $bill['fallback'];
                unset($bill['items'], $bill['fallback']);
            }
            unset($bill);
        }
        $payload = [
            'bills' => $bills, 'rows' => $rows, 'names' => $names,
            'opening' => (int) round($report['summary']['opening_balance'] * 100),
            'from' => $filters['date_from'], 'to' => $filters['date_to'],
            'student' => $aliases[$filters['student_uid']] ?? $filters['student_uid'],
            'family' => $entity['type'] === 'family', 'standalone' => $standalone,
        ];
        ob_start();
        include OLAMA_REG_PATH . 'admin/views/partial-family-statement.php';
        $document = ob_get_clean();
        if ($standalone) return $document;
        // srcdoc isolates the A4 stylesheet. Preserve entities through the second HTML parse.
        return '<iframe title="كشف الحساب" style="width:100%;height:750px;border:0" srcdoc="' .
            htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></iframe>';
    }

    private static function label(object $row): string {
        return Olama_Reg_Billing_Reports::format_statement_entry_type($row->entry_type, (string) $row->entry_subtype);
    }
}
