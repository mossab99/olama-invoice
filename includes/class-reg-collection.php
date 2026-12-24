<?php
defined('ABSPATH') || exit;

use Olama_Reg_Finance as Ledger;

final class Olama_Reg_Collection {
    private static bool $reversing=false;

    public static function install(): void {
        global $wpdb;
        if (get_option('olama_receipt_groups_v1')) return;
        $p=$wpdb->prefix.'olama_';
        if (false!==$wpdb->query("CREATE TABLE IF NOT EXISTS {$p}receipt_parts (
            payment_id bigint unsigned PRIMARY KEY, root_id bigint unsigned NOT NULL, KEY root_id(root_id)
        ) ENGINE=InnoDB") && false!==$wpdb->query("CREATE TABLE IF NOT EXISTS {$p}receipt_dues (
            kind varchar(10) NOT NULL, record_id bigint unsigned NOT NULL, selection text NOT NULL, PRIMARY KEY(kind,record_id)
        ) ENGINE=InnoDB")) update_option('olama_receipt_groups_v1',1,false);
    }

    public static function selection(string $kind,int $id): ?array {
        global $wpdb;
        $value=$wpdb->get_var($wpdb->prepare("SELECT selection FROM {$wpdb->prefix}olama_receipt_dues WHERE kind=%s AND record_id=%d",$kind,$id));
        if ($wpdb->last_error) return [];
        if ($value===null) return null;
        return json_decode($value,true)?:[];
    }

    public static function parts(int $id): array {
        global $wpdb;
        $t=$wpdb->prefix.'olama_receipt_parts';
        $ids=$wpdb->get_col("SELECT payment_id FROM $t WHERE root_id=(SELECT root_id FROM $t WHERE payment_id=$id) ORDER BY payment_id");
        return $wpdb->last_error?[]:array_map('intval',$ids?:[$id]);
    }

    private static function group(array $ids): void {
        global $wpdb;
        if (count($ids)<2) return;
        foreach ($ids as $id) Ledger::ensure($wpdb->insert($wpdb->prefix.'olama_receipt_parts',['payment_id'=>$id,'root_id'=>$ids[0]]));
        Ledger::audit('receipt_group',$ids[0],'receipt_group_created',null,$ids);
    }

    public static function collapse(array $rows,bool $statement=false): array {
        global $wpdb;
        $key=$statement?'sort_id':'id';
        $ids=[];
        foreach($rows as $r) if (!$statement || in_array($r->entry_type,['payment','payment_reversal'],true)) $ids[]=(int)$r->$key;
        if (!$ids) return $rows;
        $p=$wpdb->prefix.'olama_';
        $map=$wpdb->get_results("SELECT g.payment_id,g.root_id,r.payment_no FROM {$p}receipt_parts g JOIN {$p}payments r ON r.id=g.root_id WHERE g.payment_id IN (".implode(',',$ids).")",OBJECT_K);
        $out=[];
        foreach($rows as $r) {
            $m=$map[$r->$key]??null;
            if (!$m || ($statement && !in_array($r->entry_type,['payment','payment_reversal'],true))) { $out[]=$r; continue; }
            $index='group'.$m->root_id;
            if (!isset($out[$index])) {
                $out[$index]=clone $r;
                $out[$index]->$key=$m->root_id;
                $out[$index]->{$statement?'reference_no':'payment_no'}=$m->payment_no;
                continue;
            }
            foreach ($statement?['credit_amount','debit_amount']:['amount','payment_amount'] as $field)
                if (isset($r->$field)) $out[$index]->$field=round($out[$index]->$field+$r->$field,2);
            if (isset($r->invoice_number)) $out[$index]->invoice_number.='، '.$r->invoice_number;
        }
        return array_values($out);
    }

    public static function reversing(): bool { return self::$reversing; }

    public static function reverse(int $id,string $reason) {
        return Ledger::run('olama_reverse_payments','group_reverse',current_time('Y-m-d'),static function($p)use($id,$reason) {
            global $wpdb;
            $ids=self::parts($id);
            Ledger::ensure(count($ids)>1 && trim($reason)!=='');
            $rows=$wpdb->get_results("SELECT * FROM {$p}payments WHERE id IN (".implode(',',$ids).") ORDER BY id FOR UPDATE");
            Ledger::ensure(count($rows)===count($ids));
            $out=[];
            self::$reversing=true;
            try {
                foreach ($rows as $r) {
                    Ledger::ensure($r->status==='posted' && $r->amount>0);
                    $part=Olama_Reg_Billing_Payment::reverse((int)$r->id,$reason);
                    Ledger::ensure($part);
                    $out[]=$part;
                }
                self::group($out);
                return $out[0];
            } finally { self::$reversing=false; }
        });
    }

    public static function post(array $data) {
        $date=$data['payment_date']??'';
        return Ledger::run('olama_record_payments','collect_dues',$date,static function($p,$year)use($data,$date) {
            global $wpdb;
            $method=$data['method']??'';
            $amount=Ledger::cents($data['amount']??'');
            $payer=trim((string)($data['payer']??''));
            $external=(int)($data['external']??0);
            Ledger::ensure($date!=='' && $amount>0 && $payer!=='' && in_array($method,['cash','online','bank_transfer','cheque'],true));
            $wanted=[];
            foreach ((array)($data['dues']??[]) as $key) {
                Ledger::ensure(is_string($key) && preg_match('/^([1-9][0-9]*):([0-9]+)$/D',$key,$m));
                Ledger::ensure(!isset($wanted[(int)$m[1]][(int)$m[2]]));
                $wanted[(int)$m[1]][(int)$m[2]]=true;
            }
            Ledger::ensure($wanted && count($wanted)<=100,'اختر مستحقات الدافع.');
            ksort($wanted,SORT_NUMERIC);
            $rows=[];
            foreach ($wanted as $id=>$dues) {
                $i=$wpdb->get_row("SELECT * FROM {$p}invoices WHERE id=$id FOR UPDATE");
                Ledger::ensure($i && (int)$i->ext_customer_id===$external && ($external>0
                    ? $payer===$wpdb->get_var("SELECT customer_uid FROM {$p}customers WHERE id=$external AND is_active=1 FOR UPDATE")
                    : $i->family_uid===$payer) && in_array($i->status,['issued','partial','overdue'],true),'تغيّر الدافع أو الفاتورة.');
                $all=$wpdb->get_results("SELECT * FROM {$p}invoice_installments WHERE invoice_id=$id ORDER BY id FOR UPDATE");
                Ledger::ensure(!$wpdb->last_error);
                $left=Ledger::cents($i->balance);
                if (!$all && isset($dues[0])) {
                    $rows[]=[$i->due_date?:'9999-12-31',$id,0,$left];
                    unset($dues[0]);
                }
                foreach ($all as $d) {
                    if (!isset($dues[$d->id])) continue;
                    $net=Ledger::cents($d->amount_due)-Ledger::cents($d->amount_paid);
                    Ledger::ensure($net>0 && !in_array($d->status,['cancelled','paid'],true));
                    $rows[]=[$d->due_date?:'9999-12-31',$id,(int)$d->id,$net];
                    unset($dues[$d->id]);
                }
                Ledger::ensure(!$dues && $left>0,'تغيرت الأقساط. حدّث الصفحة.');
                $limits[$id]=$left;
            }
            sort($rows);
            $plans=[];
            foreach ($rows as [,$id,$due,$net]) {
                $take=min($amount,$net,$limits[$id]);
                if ($take>0) $plans[$id][$due]=$take;
                $amount-=$take;
                $limits[$id]-=$take;
            }
            Ledger::ensure(!$amount,'المبلغ أكبر من المستحقات المحددة.');
            $immediate=match($method) {
                'bank_transfer'=>get_option('olama_bank_transfer_immediate_posting','1')==='1',
                'online'=>get_option('olama_epayment_immediate_posting','1')==='1',
                default=>$method==='cash'
            };
            Ledger::ensure($immediate || count($plans)===1,'الشيكات وطرق الدفع المؤجلة تتطلب فاتورة واحدة لكل عملية.');
            $ids=[];
            $ref=trim(sanitize_text_field($data['reference']??''));
            foreach ($plans as $id=>$plan) {
                $part=['invoice_id'=>$id,'payment_date'=>$date,'amount'=>Ledger::money(array_sum($plan)),'method'=>$method,
                    'account_id'=>in_array($method,['cash','cheque'],true)?0:absint($data['account_id']??0),
                    'reference'=>$method==='cash'?'':($ids?$ref.'-INV-'.$id:$ref),
                    'bank_name'=>sanitize_text_field($data['bank_name']??''),'cheque_due'=>$data['cheque_due']??'',
                    'notes'=>sanitize_textarea_field($data['notes']??''),'selected_dues'=>$plan];
                if ($method==='cheque') {
                    $cid=Olama_Reg_Cheque_Book::receive($part);
                    Ledger::ensure($cid);
                    Ledger::ensure($wpdb->insert($p.'receipt_dues',['kind'=>'cheque','record_id'=>$cid,'selection'=>wp_json_encode($plan)]));
                    return ['cheque_id'=>$cid];
                }
                $pid=Olama_Reg_Billing_Payment::record($part);
                Ledger::ensure($pid);
                Ledger::ensure($wpdb->insert($p.'receipt_dues',['kind'=>'payment','record_id'=>$pid,'selection'=>wp_json_encode($plan)]));
                $ids[]=$pid;
            }
            self::group($ids);
            return ['payment_id'=>$ids[0]];
        });
    }
}
