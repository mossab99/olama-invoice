<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Finance {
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
            if (is_array($value)) {
                if (!self::precision($value)) return false;
            } elseif ($value!==null && $value!=='' && preg_match('/(?:^|_)(amount|amount_due|price|cost|total|balance|discount|counted|fee|value_jod|cash_count)$/i',(string)$key)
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
            $result=$callback($wpdb->prefix.'olama_',$year,$preview?'':' FOR UPDATE');
            self::ensure($result);
            self::ensure(false!==$wpdb->query($preview?'ROLLBACK':'COMMIT'));
            return $result;
        } catch(Throwable $error) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('finance_failed',$error instanceof RuntimeException?$error->getMessage():'تعذر إتمام العملية.');
        }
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
}
