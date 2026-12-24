<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Finance {
    private static bool $posting=false;

    public static function nested(): bool { return self::$posting; }

    public static function due(array $data): bool {
        $date=$data['due_date']??'';
        return is_string($date) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$date,$m)
            && checkdate($m[2],$m[3],$m[1]) && $date>=($data['issue_date']??'');
    }

    public static function collectService(array $invoice,array $payment) {
        if (!empty($invoice['linked_agreement_id']) || !empty($invoice['agreement_id']) || !self::due($invoice)) {
            return new WP_Error('service','اختر خدمة مستقلة وتاريخ استحقاق صالح.');
        }
        return self::run('olama_record_payments','service_receipt',$invoice['issue_date']??'',static function()use($invoice,$payment){
            $id=Olama_Reg_Billing_Invoice::create($invoice);
            self::ensure($id);
            $row=Olama_Reg_Billing_Invoice::get_invoice($id);
            self::ensure($row && $row->balance>0);
            if (($payment['method']??'')==='cheque') {
                $cheque=Olama_Reg_Cheque_Book::receive(['invoice_id'=>$id,'amount'=>$row->balance]+$payment);
                self::ensure($cheque);
                return ['invoice_id'=>$id,'cheque_id'=>$cheque];
            }
            $receipt=Olama_Reg_Billing_Payment::record(['invoice_id'=>$id,'amount'=>$row->balance]+$payment);
            self::ensure($receipt);
            return ['invoice_id'=>$id,'payment_id'=>$receipt];
        });
    }

    public static function install(): void {
        global $wpdb;
        if (get_option('olama_custody_schema_v1')) return;
        $p=$wpdb->prefix.'olama_';
        foreach ([
            'cash_owners'=>'user_id bigint unsigned PRIMARY KEY, account_id bigint unsigned UNIQUE NOT NULL',
            'cash_corrections'=>'movement_id bigint unsigned PRIMARY KEY, transfer_id bigint unsigned NOT NULL, KEY transfer_id (transfer_id)'
        ] as $table=>$schema) {
            if (false===$wpdb->query("CREATE TABLE IF NOT EXISTS $p$table ($schema) ENGINE=InnoDB")) return;
        }
        Olama_Reg_Cash_Bank_Movement::install_transfers();
        if (!$wpdb->last_error) update_option('olama_custody_schema_v1',1,false);
    }

    public static function precision(array $data): bool {
        foreach ($data as $key=>$value) {
            if (is_string($value) && in_array($key,['items','lines','installments','schedule'],true) && str_starts_with(trim($value),'[')) {
                $value=json_decode(stripslashes($value),true);
                if (!is_array($value)) return false;
            }
            if (is_array($value)) {
                if (!self::precision($value)) return false;
            } elseif ($value!==null && $value!=='' && preg_match('/(?:^|_)(amount|amount_due|amount_paid|quantity|price|cost|total|balance|discount|counted|fee|value_jod|cash_count)$/i',(string)$key)
                && !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',trim((string)$value))) return false;
        }
        return true;
    }

    public static function cents($value): int {
        if (!is_scalar($value)||trim((string)$value)===''||!self::precision(['amount'=>$value])) throw new RuntimeException('أدخل مبلغاً بمنزلتين عشريتين كحد أقصى.');
        return (int)round((float)$value*100);
    }

    public static function money(int $n): string { return number_format($n/100,2,'.',''); }

    public static function ensure($ok,string $message='تعذر تنفيذ العملية المالية.'): void {
        if (is_wp_error($ok)) throw new RuntimeException($ok->get_error_message());
        if (!$ok) throw new RuntimeException($message);
    }

    public static function audit(string $type,int $id,string $action,$before,$after): void {
        global $wpdb;
        self::ensure(1===$wpdb->insert($wpdb->prefix.'olama_billing_audit',[
            'posting_year_id'=>Olama_Reg_Fiscal_Year::active(),'entity_type'=>$type,'entity_id'=>$id,
            'action'=>$action,'actor_id'=>get_current_user_id(),'created_at'=>current_time('mysql'),
            'before_state'=>wp_json_encode($before),'after_state'=>wp_json_encode($after)
        ]));
    }

    public static function run(string $permission,string $action,string $date,callable $callback,bool $preview=false) {
        global $wpdb;
        if (!current_user_can($permission)||!get_current_user_id()) return new WP_Error('forbidden','غير مصرح.');
        $year=Olama_Reg_Fiscal_Year::posting($date);
        if (is_wp_error($year)) return $year;
        if ($date!=='' && (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$date,$m)||!checkdate($m[2],$m[3],$m[1]))) return new WP_Error('date','تاريخ غير صالح');
        if (false===$wpdb->query($preview?'START TRANSACTION READ ONLY':'START TRANSACTION')) return new WP_Error('transaction','تعذر بدء العملية.');
        try {
            if (!$preview) self::ensure(Olama_Reg_Request::claim($action));
            self::$posting=!$preview;
            $result=$callback($wpdb->prefix.'olama_',$year,$preview?'':' FOR UPDATE');
            self::ensure($result);
            self::ensure(false!==$wpdb->query($preview?'ROLLBACK':'COMMIT'));
            return $result;
        } catch(Throwable $error) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('finance_failed',$error instanceof RuntimeException?$error->getMessage():'تعذر إتمام العملية.');
        } finally { self::$posting=false; }
    }

    // The residual bucket contains every amount that cannot be attributed by a line or allocation.
    public static function share(string $student,bool $payment=false): string {
        global $wpdb;
        $p=$wpdb->prefix.'olama_';
        $base=$payment?'p.amount':'i.total';
        if ($student==='') return $base;
        $residual=$student==='__unassigned__';
        $criterion=$residual?"IS NOT NULL":"=UNHEX('".bin2hex($student)."')";
        $table=$payment?'payment_allocations':'invoice_items';
        $sum=$payment?'amount':'line_total';
        $link=$payment?'x.payment_id=p.id AND x.invoice_id=p.invoice_id':'x.invoice_id=i.id';
        $part="COALESCE((SELECT SUM(x.$sum) FROM $p$table x WHERE $link AND NULLIF(x.student_uid,'') $criterion),0)";
        return $residual?"($base-$part)":$part;
    }

    public static function checkPost(): void {
        $action=sanitize_key($_REQUEST['action']??'');
        $page=sanitize_key($_GET['page']??$_POST['page']??'');
        if (!$_POST || (!str_starts_with($action,'olama_reg_') && !str_starts_with($action,'os_hub_') && !str_starts_with($page,'olama-registration'))) return;
        if (!self::precision($_POST)) {
            $msg='أدخل المبلغ بمنزلتين عشريتين كحد أقصى.';
            if (wp_doing_ajax()) wp_send_json_error(['message'=>$msg],422);
            wp_die($msg,'',['response'=>422]);
        }
    }

    public static function reference(string $method,int $account,string $value,bool $lock=false): true|WP_Error {
        global $wpdb;
        if (!in_array($method,['online','bank_transfer'],true)) return true;
        $value=trim(sanitize_text_field($value));
        if (!$account || $value==='' || mb_strlen($value)>100) return new WP_Error('reference_required','أدخل مرجع العملية.');
        $p=$wpdb->prefix.'olama_';
        if ($lock && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}financial_accounts WHERE id=%d AND is_active=1 FOR UPDATE",$account))) return new WP_Error('account','الحساب غير متاح.');
        $duplicate=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}payments WHERE account_id=%d AND LOWER(TRIM(reference))=LOWER(%s) LIMIT 1".($lock?' FOR UPDATE':''),$account,$value));
        if ($duplicate || $wpdb->last_error) return new WP_Error('duplicate_reference','تعذر التحقق من المرجع أو أنه مستخدم في الحساب.');
        return true;
    }

    public static function integrity(int $year): array {
        global $wpdb;
        self::ensure(current_user_can('olama_manage_financial_accounts'));
        $p=$wpdb->prefix.'olama_';
        $rows=$wpdb->get_results("SELECT r.id,r.payment_no,r.amount,
            COALESCE(SUM(IF(m.direction='in',m.amount,-m.amount)),0) net,
            COUNT(m.id) movements,MAX(m.account_id) account_id,r.account_id expected_account,
            (SELECT SUM(a.amount) FROM {$p}payment_allocations a WHERE a.payment_id=r.id AND a.invoice_id=r.invoice_id) allocated,
            (r.method IN ('online','bank_transfer') AND TRIM(COALESCE(r.reference,''))='') missing_ref,
            IF(r.status='reversed',(SELECT COUNT(*) FROM {$p}payments b WHERE b.reversed_payment_id=r.id AND b.status='posted' AND b.amount=-r.amount AND b.invoice_id=r.invoice_id),
                IF(r.amount<0,(SELECT COUNT(*) FROM {$p}payments b WHERE b.id=r.reversed_payment_id AND b.status='reversed' AND b.amount=-r.amount AND b.invoice_id=r.invoice_id),1)) paired
            FROM {$p}payments r LEFT JOIN {$p}cash_bank_movements m ON m.source_type='payment' AND m.source_id=r.id AND m.status='posted' AND m.posting_year_id=r.posting_year_id
            WHERE r.posting_year_id=$year AND r.status IN ('posted','reversed') GROUP BY r.id");
        self::ensure(!$wpdb->last_error);
        $issues=[];
        foreach ($rows as $r) {
            $why=[];
            if ($r->movements!=1 || $r->account_id!=$r->expected_account || $r->net!=$r->amount) $why[]='حركة الحساب';
            if ($r->allocated===null || $r->allocated!=$r->amount) $why[]='التوزيع';
            if ($r->paired!=1) $why[]='العكس';
            if ($r->missing_ref) $why[]='مرجع مفقود';
            if ($why) $issues[$r->id]=($r->payment_no?:$r->id).' · '.implode(' / ',$why);
        }
        $orphans=$wpdb->get_col("SELECT m.id FROM {$p}cash_bank_movements m LEFT JOIN {$p}payments r ON r.id=m.source_id AND r.status IN ('posted','reversed') WHERE m.source_type='payment' AND m.status='posted' AND m.posting_year_id=$year AND r.id IS NULL");
        self::ensure(!$wpdb->last_error);
        foreach ($orphans as $id) $issues['m'.$id]='حركة بلا سند #'.$id;
        return $issues;
    }
}
