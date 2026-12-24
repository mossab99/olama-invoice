<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Cash_Ownership {
    /** Movement author is evidence of who recorded the event, not proof of physical custody. */
    public static function unlinked(int $year, int $user=0, string $from='', string $to=''): array|WP_Error {
        global $wpdb;
        if (!current_user_can('olama_manage_financial_accounts') || !current_user_can('olama_review_cash_session')) {
            return new WP_Error('forbidden','لا تملك صلاحية مطابقة النقد.');
        }
        foreach ([$from,$to] as $date) {
            if ($date!=='' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$parts) ||
                !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]))) {
                return new WP_Error('date','تحقق من تاريخ الحركة.');
            }
        }
        if ($year<1 || ($from && $to && $from>$to)) return new WP_Error('period','تحقق من السنة والفترة.');
        $args=[$year];
        $filters=["m.posting_year_id=%d","a.type='cash'","COALESCE(m.cash_session_id,0)=0"];
        if ($user) { $filters[]='m.created_by=%d'; $args[]=$user; }
        if ($from) { $filters[]='m.movement_date >= %s'; $args[]=$from; }
        if ($to) { $filters[]='m.movement_date <= %s'; $args[]=$to; }
        $p=$wpdb->prefix.'olama_';
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT m.id,m.movement_no,m.movement_date,m.account_id,a.account_name,m.created_by,u.display_name,
                m.source_type,m.source_id,m.movement_type,m.direction,m.status,m.amount,
                CASE WHEN m.status<>'posted' THEN 0 WHEN m.direction='in' THEN m.amount*100
                    WHEN m.direction='out' THEN -m.amount*100 ELSE 0 END signed_minor
             FROM {$p}cash_bank_movements m JOIN {$p}financial_accounts a ON a.id=m.account_id
             LEFT JOIN {$wpdb->users} u ON u.ID=m.created_by WHERE ".implode(' AND ',$filters).
             " ORDER BY m.created_by,m.movement_date,m.id",...$args));
        if ($wpdb->last_error) return new WP_Error('report_failed','تعذر قراءة سجل الحركات.');
        $groups=[];
        foreach ($rows as $row) {
            $group=$row->created_by.' / '.$row->movement_date.' / '.$row->account_id;
            $groups[$group]=($groups[$group]??0)+(int)$row->signed_minor;
        }
        return ['rows'=>$rows,'groups'=>$groups,'net_minor'=>array_sum($groups)];
    }
}
