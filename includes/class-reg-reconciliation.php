<?php
defined('ABSPATH') || exit;

/** CLI only. Amounts are integer hundredths of JOD. Avoid storing personal details. */
final class Olama_Reg_Reconciliation {
    public static function snapshot(): array {
        global $wpdb;
        if (PHP_SAPI !== 'cli') throw new LogicException('CLI only');
        $p = $wpdb->prefix.'olama_';
        $result = [];
        if ($wpdb->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY') === false) throw new RuntimeException('snapshot');
        try {
            foreach (['agreements','invoices','payments','payment_allocations','cash_bank_movements','financial_accounts','invoice_adjustments'] as $table) {
                $rows = $wpdb->get_results("SELECT * FROM $p$table ORDER BY id", ARRAY_A);
                if ($wpdb->last_error) throw new RuntimeException($wpdb->last_error);
                $result[$table] = array_column($rows,null,'id');
                $result['counts'][$table] = count($rows);
            }
            $sql = [
                'families'=>"SELECT COALESCE(NULLIF(i.family_uid,''),CONCAT('other-',i.id)) owner,
                    SUM(i.total+COALESCE(a.net,0))*100 billed,SUM(COALESCE(r.net,0))*100 paid
                    FROM {$p}invoices i LEFT JOIN (SELECT invoice_id,SUM(IF(type='credit',-amount,amount)) net
                    FROM {$p}invoice_adjustments WHERE status='issued' GROUP BY invoice_id) a ON a.invoice_id=i.id
                    LEFT JOIN (SELECT invoice_id,SUM(amount) net FROM {$p}payments
                    WHERE COALESCE(status,'') IN ('','posted','reversed') GROUP BY invoice_id) r ON r.invoice_id=i.id
                    WHERE i.status NOT IN ('draft','cancelled') GROUP BY owner",
                'accounts'=>"SELECT a.id owner,(a.opening_balance+COALESCE(SUM(IF(m.direction='in',m.amount,-m.amount)),0))*100 billed,0 paid
                    FROM {$p}financial_accounts a LEFT JOIN {$p}cash_bank_movements m ON m.account_id=a.id AND m.status='posted'
                    GROUP BY a.id,a.opening_balance"
            ];
            $result['totals']=['invoiced'=>0,'collected'=>0,'outstanding'=>0];
            foreach ($sql as $key=>$query) {
                $result[$key]=[];
                foreach ($wpdb->get_results($query) as $r) {
                    $net=(int)$r->billed-(int)$r->paid;
                    $result[$key][$r->owner]=$net;
                    if ($key==='families') {
                        $result['totals']['invoiced']+=(int)$r->billed;
                        $result['totals']['collected']+=(int)$r->paid;
                        $result['totals']['outstanding']+=$net;
                    }
                }
                if ($wpdb->last_error) throw new RuntimeException($wpdb->last_error);
            }
            return $result;
        } finally {
            $wpdb->query('ROLLBACK');
        }
    }

    public static function compare(array $before,array $after): array {
        $diff=[];
        foreach ($before+$after as $table=>$_) {
            foreach (($before[$table]??[])+($after[$table]??[]) as $id=>$row) {
                $old=$before[$table][$id]??null;
                $new=$after[$table][$id]??null;
                if ($old!==$new) $diff[]=compact('table','id','old','new');
            }
        }
        return $diff;
    }
}
