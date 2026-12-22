<?php
defined('ABSPATH') || exit;

/** Build a customer-scoped projection. Never send raw audit snapshots to the browser. */
final class Olama_Reg_Customer_Audit {
    private const TYPES = [
        'invoice'=>'فاتورة', 'payment'=>'سند قبض', 'agreement'=>'عقد',
        'agreement_amendment'=>'تعديل عقد', 'invoice_adjustment'=>'إشعار مالي',
        'settlement'=>'إيصال تسوية', 'cheque'=>'شيك',
    ];
    private const ACTIONS = [
        'completed'=>'إتمام العقد', 'status_changed'=>'تغيير الحالة', 'fee_added'=>'إضافة بند رسوم',
        'fee_updated'=>'تعديل بند رسوم', 'fee_deleted'=>'حذف بند رسوم', 'fee_cancelled'=>'إلغاء بند رسوم',
        'template_applied'=>'تطبيق نموذج رسوم', 'schedule_created'=>'إنشاء جدول الأقساط',
        'schedule_updated'=>'تعديل جدول الأقساط', 'agreement_installments_rescheduled'=>'إعادة توزيع الأقساط',
        'payment_created'=>'تسجيل سند قبض', 'payment_confirmed'=>'اعتماد سند قبض',
        'payment_rejected'=>'رفض سند قبض', 'payment_reversed'=>'عكس سند قبض', 'reversed'=>'عكس دفعة',
        'credit_note_issued'=>'إصدار إشعار دائن', 'debit_note_issued'=>'إصدار إشعار مدين',
        'adjustment_cancelled'=>'إلغاء إشعار مالي', 'agreement_amendment_created'=>'إنشاء تعديل عقد',
        'agreement_amendment_approved'=>'اعتماد تعديل العقد', 'agreement_amendment_rejected'=>'رفض تعديل العقد',
        'agreement_amendment_cancelled'=>'إلغاء تعديل العقد', 'agreement_amendment_posted'=>'ترحيل تعديل العقد',
        'agreement_amount_increased'=>'زيادة قيمة العقد', 'agreement_amount_decreased'=>'تخفيض قيمة العقد',
        'agreement_credit_created'=>'ربط إشعار دائن بالعقد', 'agreement_debit_created'=>'ربط إشعار مدين بالعقد',
        'settlement_created'=>'إنشاء إيصال تسوية', 'settlement_settled'=>'تسوية الإيصال وربطه بسند Oracle',
        'settlement_cancelled'=>'إلغاء إيصال تسوية', 'settlement_snapshot'=>'حالة إيصال سابق',
        'cheque_cleared'=>'تحصيل شيك', 'cheque_bounced'=>'ارتجاع شيك', 'cheque_cancelled'=>'إلغاء شيك',
        'cheque_deposited'=>'إيداع شيك', 'cheque_received'=>'استلام شيك',
        'oracle_sync_success'=>'نجاح مزامنة Oracle', 'oracle_sync_failed'=>'فشل مزامنة Oracle',
        'oracle_sync_retry'=>'إعادة محاولة مزامنة Oracle',
    ];
    private const FIELDS = [
        'status'=>'الحالة', 'label'=>'البند', 'description'=>'الوصف', 'amount'=>'المبلغ',
        'subtotal'=>'الإجمالي قبل الخصم', 'discount'=>'الخصم', 'net_amount'=>'الصافي',
        'total_amount'=>'قيمة العقد', 'total'=>'قيمة الفاتورة', 'effective_total'=>'بعد الإشعارات',
        'amount_paid'=>'المدفوع', 'balance'=>'الرصيد', 'old_total'=>'الإجمالي السابق',
        'new_total'=>'الإجمالي الجديد', 'difference_amount'=>'فرق التعديل', 'quantity'=>'الكمية',
        'unit_price'=>'سعر الوحدة', 'line_total'=>'إجمالي البند', 'amount_due'=>'المستحق',
        'due_date'=>'تاريخ الاستحقاق', 'issue_date'=>'تاريخ الإصدار', 'payment_date'=>'تاريخ السند',
        'start_date'=>'بداية العقد', 'end_date'=>'نهاية العقد', 'activity_type'=>'طبيعة العقد',
        'method'=>'طريقة الدفع', 'payment_method'=>'طريقة الدفع', 'reference'=>'المرجع',
        'original_amount'=>'قيمة الإيصال', 'settled_amount'=>'المبلغ المسوّى', 'remaining_balance'=>'المتبقي',
        'oracle_receipt_number'=>'سند Oracle', 'oracle_sync_status'=>'مزامنة Oracle',
        'reason'=>'السبب', 'cancellation_reason'=>'سبب الإلغاء', 'notes'=>'الملاحظات',
        'template_name'=>'النموذج', 'student_name_snapshot'=>'الطالب', 'effective_date'=>'تاريخ السريان',
    ];
    private const WORDS = [
        'draft'=>'مسودة','issued'=>'صادرة','paid'=>'مدفوع','partial'=>'مدفوع جزئياً','partially_paid'=>'مدفوع جزئياً',
        'overdue'=>'متأخر','pending'=>'معلّق','unpaid'=>'غير مدفوع','cancelled'=>'ملغى','cancelled_by_adjustment'=>'ملغى بتعديل',
        'posted'=>'مرحّل','completed'=>'مكتمل','reversed'=>'معكوس','active'=>'نشط','approved'=>'معتمد',
        'pending_review'=>'قيد المراجعة','pending_approval'=>'بانتظار الاعتماد','rejected'=>'مرفوض',
        'failed'=>'فشل','not_required'=>'غير مطلوب','synced'=>'تمت المزامنة','success'=>'ناجح',
        'cash'=>'نقدي','bank_transfer'=>'تحويل بنكي','online'=>'دفع إلكتروني','cheque'=>'شيك',
        'pending_settlement'=>'بانتظار التسوية','settled'=>'تمت التسوية','reversal'=>'عكس دفعة',
    ];

    private array $docs = [];
    private array $names = [];
    private array $students = [];
    private array $events = [];
    private string $yearName = '';
    private string $owner;
    private bool $failed = false;

    private function query(string $sql): array {
        global $wpdb;
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if ($wpdb->last_error) $this->failed = true;
        return $rows ?: [];
    }

    private function ids(string $kind): string {
        return implode(',', array_map('intval', array_keys($this->docs[$kind] ?? []))) ?: '0';
    }

    private function load(string $kind, string $sql): void {
        foreach ($this->query($sql) as $row) $this->docs[$kind][$row['id']] = $row;
    }

    public function __construct(string $uid, string $type, int $year, bool $countOnly = false) {
        global $wpdb;
        $p = $wpdb->prefix . 'olama_';
        $this->owner = $uid;
        $yr = $year ? ' AND academic_year_id = ' . (int)$year : '';
        $family = null;
        if ($type === 'family') {
            $family = Olama_Reg_Core_Gateway::family($uid);
            if (!$family) return;
            $uid = (string)$family->family_uid;
            $this->owner = (string)(($family->oracle_family_id ?? '') ?: $uid);
            $inv = $wpdb->prepare("family_uid = %s AND COALESCE(payer_type,'family') != 'customer'", $uid);
            $agr = $wpdb->prepare("payer_type = 'family' AND payer_id = %s", $uid);
        } elseif ($type === 'external') {
            $cid = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}customers WHERE customer_uid = %s", $uid));
            if (!$cid) return;
            $inv = $wpdb->prepare("(ext_customer_id = %d OR (payer_type = 'customer' AND family_uid = %s))", $cid, $uid);
            $agr = $wpdb->prepare("payer_type = 'customer' AND payer_id IN (%s,%s)", (string)$cid, $uid);
        } else {
            return;
        }
        $this->load('agreement', "SELECT id,agreement_number AS number,activity_type,academic_year_id FROM {$p}agreements WHERE $agr $yr");
        $this->load('invoice', "SELECT id,invoice_number AS number,agreement_id,ext_child_id,student_uid,student_name_snapshot,notes,academic_year_id FROM {$p}invoices WHERE $inv $yr");
        $ii = $this->ids('invoice');
        $aa = $this->ids('agreement');
        $this->load('payment', "SELECT id,payment_no AS number,invoice_id,oracle_sync_status,reversed_payment_id,notes FROM {$p}payments WHERE invoice_id IN ($ii)");
        $this->load('invoice_adjustment', "SELECT id,adjustment_no AS number,invoice_id,reason,type,amount FROM {$p}invoice_adjustments WHERE invoice_id IN ($ii)");
        $this->load('agreement_amendment', "SELECT id,amendment_no AS number,agreement_id,invoice_id,reason FROM {$p}agreement_amendments WHERE agreement_id IN ($aa)");
        $this->load('cheque', "SELECT id,check_no AS number,payment_id FROM {$p}cheques WHERE payment_id IN ({$this->ids('payment')})");
        $calendar = $year ? Olama_Reg_Academic_Year_Context::get($year) : null;
        $this->yearName = $year ? (($calendar->canonical_code ?? null) ?: ($calendar->year_name ?? "#$year")) : 'جميع السنوات';
        if ($family) {
            $where = $wpdb->prepare("(family_uid = %s OR ((family_uid IS NULL OR family_uid = '') AND family_id IN (%s,%s)))", $uid, $uid, $this->owner);
            $columns = $wpdb->get_col("SHOW COLUMNS FROM {$p}settlement_receipts");
            if ($wpdb->last_error) $this->failed = true;
            if ($year && in_array('academic_year_id', $columns, true)) {
                $where .= $yr;
            } elseif ($year) {
                // Older receipts have no year key. Do not assign undated receipts to every year.
                $where .= !empty($calendar->start_date) && !empty($calendar->end_date)
                    ? $wpdb->prepare(' AND DATE(created_at) BETWEEN %s AND %s', $calendar->start_date, $calendar->end_date)
                    : ' AND 1=0';
            }
            $this->load('settlement', "SELECT id,receipt_number AS number,student_id,original_amount,settled_amount,remaining_balance,payment_method,oracle_receipt_number,status,created_at,updated_at,updated_by FROM {$p}settlement_receipts WHERE $where");
        }

        $conditions = [];
        foreach ($this->docs as $kind => $rows) {
            $extra = $kind === 'agreement_amendment' ? " AND action NOT IN ('agreement_amount_increased','agreement_amount_decreased')" : '';
            $conditions[] = "(entity_type = '$kind' AND entity_id IN ({$this->ids($kind)})$extra)";
        }
        if (!$conditions) return;
        // Earlier versions keyed these two amendment actions by agreement ID.
        $conditions[] = "(entity_type='agreement_amendment' AND action IN ('agreement_amount_increased','agreement_amount_decreased') AND entity_id IN ($aa))";
        $fields = $countOnly ? 'entity_type,entity_id,action' : 'id,entity_type,entity_id,action,actor_id,created_at,before_state,after_state';
        $this->events = $this->query("SELECT $fields FROM {$p}billing_audit WHERE ".implode(' OR ', $conditions).' ORDER BY id DESC');
        $seen = [];
        foreach ($this->events as $e) {
            if ($e['entity_type'] === 'settlement') $seen[$e['entity_id']] = true;
        }
        foreach ($this->docs['settlement'] ?? [] as $id => $receipt) {
            if (isset($seen[$id])) continue;
            $this->events[] = ['entity_type'=>'settlement','entity_id'=>$id,'action'=>'settlement_snapshot',
                'id'=>0,'actor_id'=>$receipt['updated_by'],'created_at'=>$receipt['updated_at'] ?: $receipt['created_at'],
                'after_state'=>wp_json_encode($receipt)];
        }
        if ($countOnly) return;
        if ($family) {
            foreach (Olama_Reg_Core_Gateway::students_for_family($uid, $year) as $student) {
                foreach (['student_uid','oracle_student_id'] as $key) {
                    if (!empty($student->$key)) $this->names[$student->$key] = $student->display_name;
                }
            }
        } else {
            foreach ($this->query("SELECT id,child_name FROM {$p}customer_children WHERE customer_id = $cid") as $child) {
                $this->names[$child['id']] = $child['child_name'];
            }
        }
        foreach ($this->query("SELECT agreement_id,invoice_id,student_uid,child_id FROM {$p}agreement_fees WHERE agreement_id IN ($aa)") as $fee) {
            $name = $this->names[$fee['student_uid']] ?? $this->names[$fee['child_id']] ?? $fee['student_uid'] ?: $fee['child_id'];
            if ($name) $this->students['agreement'][$fee['agreement_id']][] = $name;
        }
        foreach ($this->query("SELECT invoice_id,student_uid,student_name_snapshot FROM {$p}invoice_items WHERE invoice_id IN ($ii)") as $item) {
            $name = $item['student_name_snapshot'] ?: ($this->names[$item['student_uid']] ?? $item['student_uid']);
            if ($name) $this->students['invoice'][$item['invoice_id']][] = $name;
        }
    }

    public function count(): int {
        return count($this->events);
    }


    /** Signed change in receivables, in hundredths of a dinar. Null means insufficient evidence. */
    public static function impact(string $kind, string $action, array $old, array $new, array $doc = []): ?int {
        $cents = static fn($v) => is_numeric($v) ? (int)round((float)$v * 100) : null;
        if ($kind === 'invoice' && in_array($action, ['created','updated','cancelled','status_changed'], true)) {
            $value = static function ($s) use ($cents) {
                if (empty($s['status'])) return null;
                if (in_array($s['status'], ['draft','cancelled'], true)) return 0;
                return $cents($s['effective_total'] ?? $s['total'] ?? null);
            };
            $before = $action === 'created' ? 0 : $value($old);
            $after = $action === 'cancelled' ? 0 : $value($new);
            return $after === null || $before === null ? null : $after - $before;
        }
        if ($kind === 'payment') {
            $amount = $cents($new['amount'] ?? $old['amount'] ?? null);
            if (in_array($action, ['payment_reversed','reversed'], true)) return $amount === null ? null : abs($amount);
            if (in_array($action, ['payment_created','created','payment_confirmed'], true)) {
                if (!in_array($new['status'] ?? 'posted', ['','posted'], true)) return 0;
                if ($action === 'payment_confirmed' && ($old['status'] ?? '') === 'posted') return 0;
                return $amount === null ? null : -$amount;
            }
        }
        if ($kind === 'invoice_adjustment' && in_array($action, ['credit_note_issued','debit_note_issued','adjustment_cancelled'], true)) {
            $amount = $cents($doc['amount'] ?? null);
            if ($amount === null || !in_array($doc['type'] ?? '', ['debit','credit'], true)) return null;
            return $amount * ($doc['type'] === 'credit' ? -1 : 1) * ($action === 'adjustment_cancelled' ? -1 : 1);
        }
        // Contract, fee, schedule and settlement events never duplicate invoices or receipts.
        return 0;
    }

    private static function diff(array $old, array $new, string $prefix = ''): array {
        $lines = [];
        foreach (self::FIELDS as $key => $label) {
            $a = $old[$key] ?? '';
            $b = $new[$key] ?? '';
            if (!is_scalar($a) || !is_scalar($b) || (string)$a === (string)$b) continue;
            if (is_numeric($a) && is_numeric($b) && (float)$a === (float)$b) continue;
            $translate = in_array($key, ['method','payment_method','status','oracle_sync_status'], true);
            $lines[] = [$prefix.$label, $translate ? (self::WORDS[$a] ?? $a) : (string)$a, $translate ? (self::WORDS[$b] ?? $b) : (string)$b];
        }
        if (!$prefix) {
            foreach (['items'=>'البند','installments'=>'القسط'] as $key => $label) {
                $a = array_values((array)($old[$key] ?? []));
                $b = array_values((array)($new[$key] ?? []));
                for ($i=0; $i<max(count($a),count($b)); $i++) {
                    $lines = array_merge($lines, self::diff((array)($a[$i] ?? []), (array)($b[$i] ?? []), $label.' '.($i+1).' · '));
                }
            }
        }
        return $lines;
    }

    private function document(string $kind, int $id): ?array {
        if (!$id || !isset($this->docs[$kind][$id])) return null;
        $number = $this->docs[$kind][$id]['number'] ?: "#$id";
        $pages = [
            'invoice'=>['invoices','print','invoices'], 'payment'=>['payments','print_receipt','payments'],
            'agreement'=>['agreements','edit','agreements'], 'settlement'=>['settlements','print','payments'],
        ];
        $url = '';
        if (isset($pages[$kind])) {
            [$page,$action,$cap] = $pages[$kind];
            if (Olama_Reg_Access::can_any(['olama_manage_registration_'.$cap])) {
                $url = admin_url("admin.php?page=olama-registration-$page&action=$action&id=$id");
            }
        }
        return ['number'=>$number,'type'=>self::TYPES[$kind],'url'=>$url,'id'=>$id];
    }

    public function report(): array {
        $out = [];
        $actors = [0=>'النظام'];
        $ids = array_unique(array_filter(array_map('intval',array_column($this->events,'actor_id'))));
        if ($ids) {
            foreach (get_users(['include'=>$ids,'fields'=>['ID','display_name']]) as $user) {
                $actors[$user->ID] = $user->display_name;
            }
        }
        foreach ($this->events as $e) {
            $kind = $e['entity_type'];
            $action = $e['action'];
            $id = (int)$e['entity_id'];
            $old = (array)json_decode($e['before_state'] ?? '', true);
            $new = (array)json_decode($e['after_state'] ?? '', true);
            if (in_array($action, ['agreement_amount_increased','agreement_amount_decreased'], true)) $kind = 'agreement';
            if ($action === 'agreement_installments_rescheduled') {
                if (!isset($new['installments'])) $new = ['installments'=>$new];
                if ($old && !isset($old['installments'])) $old = ['installments'=>$old];
            }
            $doc = $this->docs[$kind][$id] ?? [];
            $payment = $kind === 'payment' ? $id : (int)($doc['payment_id'] ?? 0);
            $invoice = $kind === 'invoice' ? $id : (int)($doc['invoice_id'] ?? $this->docs['payment'][$payment]['invoice_id'] ?? 0);
            $agreement = $kind === 'agreement' ? $id : (int)($doc['agreement_id'] ?? $this->docs['invoice'][$invoice]['agreement_id'] ?? 0);
            $links = [];
            $related = [$kind=>$id] + ['payment'=>$payment,'invoice'=>$invoice,'agreement'=>$agreement];
            if ($action === 'fee_cancelled') {
                $related['agreement_amendment'] = (int)($new['cancellation_amendment_id'] ?? 0);
            }
            if ($kind === 'agreement_amendment') {
                $related['invoice_adjustment'] = (int)($new['adjustment_id'] ?? $new['credit_adjustment_id'] ?? $new['debit_adjustment_id'] ?? 0);
            }
            foreach ($related as $key=>$ref) {
                $link = $this->document($key, $ref);
                if ($link) $links[] = $link;
            }
            if ($kind === 'agreement') {
                foreach ($this->docs['invoice'] ?? [] as $ref=>$inv) {
                    if ((int)$inv['agreement_id'] === $id) $links[] = $this->document('invoice', $ref);
                }
            }
            $reversalReason = '';
            if ($action === 'payment_reversed') {
                foreach ($this->docs['payment'] ?? [] as $ref=>$pay) {
                    if ((int)$pay['reversed_payment_id'] === $payment) {
                        $links[] = $this->document('payment', $ref);
                        $reversalReason = $pay['notes'] ?? '';
                    }
                }
            }
            $label = self::ACTIONS[$action] ?? ([
                'created'=>($kind === 'invoice' && ($new['status'] ?? '') !== 'draft' ? 'إصدار ' : 'إنشاء ').self::TYPES[$kind],
                'updated'=>'تعديل '.self::TYPES[$kind], 'cancelled'=>'إلغاء '.self::TYPES[$kind],
            ][$action] ?? 'عملية أخرى');
            $impact = self::impact($kind,$action,$old,$new,$doc);
            $method = $new['method'] ?? $new['payment_method'] ?? '';
            if ($action === 'payment_created' && $method) $label .= ' · '.(self::WORDS[$method] ?? $method);
            $service = '';
            if (preg_match('/^(?:طبيعة الخدمة|رسوم خدمة|رسوم خدمة إضافية):\s*(.+)$/mu', (string)($this->docs['invoice'][$invoice]['notes'] ?? ''), $match)) {
                $service = trim($match[1]);
            }
            $nature = $new['activity_type'] ?? $old['activity_type'] ?? $this->docs['agreement'][$agreement]['activity_type'] ?? '';
            $students = $this->students['invoice'][$invoice] ?? $this->students['agreement'][$agreement] ?? [];
            $student = $new['student_uid'] ?? $old['student_uid'] ?? $doc['student_id'] ?? $this->docs['invoice'][$invoice]['student_uid'] ?? '';
            if (!$student) $student = $new['child_id'] ?? $old['child_id'] ?? $this->docs['invoice'][$invoice]['ext_child_id'] ?? '';
            if ($student) $students = [$this->names[$student] ?? $new['student_name_snapshot'] ?? $this->docs['invoice'][$invoice]['student_name_snapshot'] ?? $student];
            $reason = $new['cancellation_reason'] ?? $new['reason'] ?? $doc['reason'] ?? '';
            if ($action === 'payment_reversed') $reason = $reversalReason;
            if (in_array($action, ['payment_rejected','payment_confirmed'], true)) $reason = $new['admin_notes'] ?? '';
            $sync = $new['oracle_sync_status'] ?? '';
            $currentSync = $this->docs['payment'][$payment]['oracle_sync_status'] ?? '';
            $value = $kind === 'invoice_adjustment' ? $doc['amount'] : ($new['net_amount'] ?? $new['amount'] ?? $new['original_amount'] ?? $new['total'] ?? $new['total_amount'] ?? $new['new_total'] ?? $old['net_amount'] ?? null);
            $out[] = [
                'id'=>(int)$e['id'], 'date'=>(string)$e['created_at'], 'actor'=>$actors[$e['actor_id']] ?? 'مستخدم سابق #'.$e['actor_id'],
                'actorId'=>(int)$e['actor_id'], 'kind'=>self::TYPES[$kind], 'action'=>$action, 'label'=>$label,
                'links'=>$links, 'impact'=>$impact, 'value'=>is_numeric($value) ? (float)$value : null,
                'students'=>array_values(array_unique(array_filter($students))), 'service'=>$service,'nature'=>$nature,
                'reason'=>$reason, 'changes'=>self::diff($old,$new),
                'summary'=>$new['label'] ?? $old['label'] ?? $reason ?: ($new['items'][0]['description'] ?? $service),
                'currentSync'=>$currentSync && $currentSync !== 'not_required' ? (self::WORDS[$currentSync] ?? $currentSync) : '',
                'sync'=>$sync && $sync !== 'not_required' ? (self::WORDS[$sync] ?? $sync) : '',
                'status'=>self::WORDS[$new['status'] ?? ''] ?? ($new['status'] ?? ''),
            ];
        }
        return ['count'=>count($out),'rows'=>$out,'owner'=>$this->owner,'year'=>$this->yearName,'failed'=>$this->failed];
    }
}

