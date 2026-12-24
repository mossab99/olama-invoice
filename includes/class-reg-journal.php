<?php
defined('ABSPATH') || exit;

/** Operational journal. Receivable changes and account flows are separate measures. */
final class Olama_Reg_Journal {
    public const TYPES = [
        'invoice'=>'فاتورة','credit'=>'إشعار دائن','debit'=>'إشعار مدين',
        'receipt'=>'قبض','reversal'=>'عكس سند','transfer'=>'تحويل داخلي',
        'variance'=>'فرق جرد','settlement'=>'تسوية خارجية','other'=>'حركة أخرى',
    ];

    public static function report(array $f): array {
        global $wpdb;
        $p = $wpdb->prefix.'olama_';
        $from = $f['from'];
        $to = $f['to'] ?: $from;
        foreach ([$from,$to] as $date) {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$day || $day->format('Y-m-d')!==$date) throw new RuntimeException('اختر تاريخاً صحيحاً.');
        }
        if ($from>$to) throw new RuntimeException('تاريخ النهاية يسبق البداية.');
        $year = absint($f['year_id']);
        $parts = [];
        $add = static function($sql,$date,$period) use (&$parts,$wpdb,$from,$to,$year) {
            $parts[] = $wpdb->prepare("$sql AND $date >= %s AND $date < DATE_ADD(%s,INTERVAL 1 DAY)"
                .($year?" AND $period=$year":''),$from,$to);
        };
        $add("SELECT 'invoice' kind,i.issue_date day,i.created_at recorded,i.academic_year_id yr,
            i.invoice_number ref,i.id invoice_id,0 payment_id,i.created_by actor,0 account_id,
            i.total amount,i.total debt,0 flow,'' method,'' related,'' problem
            FROM {$p}invoices i WHERE i.status NOT IN ('draft','cancelled')",'i.issue_date','i.academic_year_id');
        $add("SELECT j.type,DATE(j.created_at),j.created_at,j.posting_year_id,j.adjustment_no,j.invoice_id,0,
            j.created_by,0,j.amount,IF(j.type='credit',-j.amount,j.amount),0,'',j.reason,''
            FROM {$p}invoice_adjustments j WHERE j.status='issued'",'j.created_at','j.posting_year_id');
        $add("SELECT IF(b.amount<0,'reversal','receipt'),b.payment_date,b.created_at,b.posting_year_id,
            b.payment_no,b.invoice_id,b.id,b.received_by,b.account_id,ABS(b.amount),-b.amount,0,
            COALESCE(orig.method,b.method),CONCAT_WS(' · ',orig.payment_no,b.reference,m.movement_no),
            CONCAT_WS(' / ',
                IF(al.net IS NULL OR al.net<>b.amount OR al.other_invoice,CONCAT('التوزيع ',COALESCE(al.net,0)),NULL),
                IF(m.n IS NULL OR m.n<>1 OR m.net<>b.amount OR b.account_id IS NULL OR NOT (m.account_id<=>b.account_id)
                OR NOT (m.yr<=>b.posting_year_id) OR NOT (m.day<=>b.payment_date),CONCAT('حركة الحساب ',COALESCE(m.net,0)),NULL))
            FROM {$p}payments b LEFT JOIN {$p}payments orig ON orig.id=b.reversed_payment_id
            LEFT JOIN (SELECT a.payment_id,SUM(a.amount) net,MAX(NOT (a.invoice_id<=>x.invoice_id)) other_invoice
                FROM {$p}payment_allocations a JOIN {$p}payments x ON x.id=a.payment_id GROUP BY a.payment_id) al ON al.payment_id=b.id
            LEFT JOIN (SELECT source_id,COUNT(*) n,MAX(posting_year_id) yr,MAX(account_id) account_id,
                MAX(movement_no) movement_no,MAX(movement_date) day,SUM(IF(direction='in',amount,-amount)) net
                FROM {$p}cash_bank_movements WHERE source_type='payment' AND status='posted' GROUP BY source_id) m ON m.source_id=b.id
            WHERE COALESCE(b.status,'') IN ('','posted','reversed')",'b.payment_date','b.posting_year_id');
        $add("SELECT CASE c.source_type WHEN 'account_transfer' THEN 'transfer' WHEN 'cash_session' THEN 'variance' ELSE 'other' END,
            c.movement_date,c.created_at,c.posting_year_id,c.movement_no,0,0,c.created_by,c.account_id,
            c.amount,0,IF(c.direction='in',c.amount,-c.amount),'',CONCAT('#',c.source_id),
            IF(c.source_type='payment','حركة بلا سند مرحّل','')
            FROM {$p}cash_bank_movements c LEFT JOIN {$p}payments b ON c.source_type='payment' AND b.id=c.source_id
            AND COALESCE(b.status,'') IN ('','posted','reversed')
            WHERE c.status='posted' AND b.id IS NULL",'c.movement_date','c.posting_year_id');
        $add("SELECT 'settlement',s.settlement_date,s.created_at,s.posting_year_id,s.receipt_number,0,0,s.settled_by,0,
            s.settled_amount,0,0,'',CONCAT_WS(' · ',s.family_id,s.oracle_receipt_number),''
            FROM {$p}settlement_receipts s WHERE s.status='settled'",'s.settlement_date','s.posting_year_id');

        $sql = "SELECT j.*,i.invoice_number,i.payer_name_snapshot,i.family_uid,i.oracle_family_id,
            y.year_name,u.display_name,a.account_name,a.currency,
            IF(j.payment_id>0 AND (i.id IS NULL OR i.status IN ('cancelled','draft')),CONCAT('فاتورة غير صالحة ',j.problem),j.problem) warning
            FROM (".implode(' UNION ALL ',$parts).") j
            LEFT JOIN {$p}invoices i ON i.id=j.invoice_id
            LEFT JOIN {$p}financial_accounts a ON a.id=j.account_id
            LEFT JOIN {$p}academic_years y ON y.id=j.yr
            LEFT JOIN {$wpdb->users} u ON u.ID=j.actor ORDER BY j.day DESC,j.recorded DESC,j.ref DESC";
        $data = $wpdb->get_results($sql);
        if ($wpdb->last_error) throw new RuntimeException('تعذر تحميل الحركات. لا تعتمد التقرير قبل التحقق من قاعدة البيانات.');
        $rows = [];
        $totals = ['receipts'=>0,'reversals'=>0,'debt'=>0,'warnings'=>0];
        foreach ($data as $r) {
            if (!empty($f['kind']) && $r->kind!==$f['kind']) continue;
            if (!empty($f['account']) && (int)$r->account_id!==(int)$f['account']) continue;
            if (!empty($f['issues']) && !$r->warning) continue;
            $text = implode(' ',[$r->ref,$r->invoice_number,$r->related,$r->payer_name_snapshot,$r->family_uid,$r->oracle_family_id,$r->display_name,$r->account_name,$r->amount]);
            if (($f['q']??'')!=='' && stripos($text,$f['q'])===false) continue;
            $rows[]=$r;
            if ($r->kind==='receipt') $totals['receipts']+=round($r->amount*100);
            if ($r->kind==='reversal') $totals['reversals']+=round($r->amount*100);
            $totals['debt']+=round($r->debt*100);
            if ($r->warning) ++$totals['warnings'];
        }
        foreach (['receipts','reversals','debt'] as $key) $totals[$key]/=100;
        $totals['net']=round($totals['receipts']-$totals['reversals'],2);
        return compact('rows','totals');
    }
}