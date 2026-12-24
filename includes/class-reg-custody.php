<?php
defined('ABSPATH') || exit;

use Olama_Reg_Finance as Ledger;

final class Olama_Reg_Custody {
    private const MANAGER='olama_manage_financial_accounts';

    public static function account(int $user): int {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare("SELECT account_id FROM {$wpdb->prefix}olama_cash_owners WHERE user_id=%d",$user));
    }

    public static function ready(): bool {
        global $wpdb;
        $p=$wpdb->prefix.'olama_';
        $users=get_users(['capability'=>'olama_record_payments','fields'=>'ID']);
        if (!$users) return false;
        foreach ($users as $uid) {
            $id=self::account((int)$uid);
            if (!$id || !user_can($uid,'olama_open_cash_session') ||
                !$wpdb->get_var("SELECT id FROM {$p}financial_accounts WHERE id=$id AND type='cash' AND is_active=1")
                || $wpdb->get_var("SELECT id FROM {$p}cash_sessions WHERE account_id=$id AND (status IN ('pending_review','rejected') OR (status='open' AND cashier_id<>".(int)$uid."))") || $wpdb->last_error) return false;
        }
        return true;
    }

    public static function assign(int $user,int $account) {
        return Ledger::run(self::MANAGER,'assign_cash','',static function($p)use($user,$account){
            global $wpdb;
            Ledger::ensure($user>0 && (!function_exists('user_can') || user_can($user,'olama_record_payments')));
            Ledger::ensure($wpdb->get_var("SELECT id FROM {$p}financial_accounts WHERE id=$account AND is_active=1 AND currency='JOD' AND type='cash' FOR UPDATE"));
            $prior=$wpdb->get_row("SELECT * FROM {$p}cash_owners WHERE account_id=$account OR user_id=$user FOR UPDATE");
            Ledger::ensure(!$prior && !$wpdb->last_error,'الحساب أو المستخدم مرتبط مسبقاً.');
            Ledger::ensure(!$wpdb->get_var("SELECT id FROM {$p}cash_sessions WHERE account_id=$account AND status<>'closed' AND cashier_id<>$user FOR UPDATE")&&!$wpdb->last_error);
            Ledger::ensure($wpdb->insert($p.'cash_owners',['user_id'=>$user,'account_id'=>$account]));
            Ledger::audit('cash_assignment',$user,'cash_assigned',null,['account'=>$account]);
            return true;
        });
    }

    private static function book(string $p,int $id): int {
        global $wpdb;
        $total=$wpdb->get_var("SELECT (a.opening_balance+COALESCE((SELECT SUM(IF(direction='in',amount,-amount)) FROM {$p}cash_bank_movements WHERE account_id=a.id AND status='posted'),0))*100 FROM {$p}financial_accounts a WHERE a.id=$id");
        Ledger::ensure($total!==null);
        return (int)$total;
    }

    public static function correct(int $cashier,string $date,string $sourceCount,string $verifiedCash,string $confirmation='',bool $undo=false) {
        return Ledger::run(self::MANAGER,'cash_correction',$date,static function($p,$year,$lock)use($cashier,$date,$sourceCount,$verifiedCash,$confirmation,$undo){
            global $wpdb;
            Ledger::ensure(current_user_can('olama_transfer_cash_bank') && current_user_can('olama_review_cash_session') && $date!=='');
            $s=$wpdb->get_row("SELECT * FROM {$p}cash_sessions WHERE session_no='CSH-2026-00001' AND status='open' AND posting_year_id=$year $lock");
            Ledger::ensure($s && (int)$s->cashier_id!==$cashier && $s->opened_at && Olama_Reg_Payment_Policy::is_held($s));
            $source=(int)$s->account_id;
            $target=self::account($cashier);
            Ledger::ensure($target && $target!==$source && count($wpdb->get_col("SELECT id FROM {$p}financial_accounts WHERE id IN ($source,$target) AND type='cash' AND currency='JOD' AND is_active=1 ORDER BY id $lock"))===2);
            Ledger::ensure(!$wpdb->get_var("SELECT id FROM {$p}cash_sessions WHERE account_id=$target AND status<>'closed' $lock")&&!$wpdb->last_error,'أغلق جلسة الحساب المستلم أولاً.');
            $state=$undo?'IS NOT NULL':'IS NULL';
            $rows=$wpdb->get_results($wpdb->prepare("SELECT m.id,m.movement_no,m.movement_date,m.direction,m.amount,m.source_id,r.payment_no,c.transfer_id
                FROM {$p}cash_bank_movements m JOIN {$p}payments r ON r.id=m.source_id
                LEFT JOIN {$p}cash_corrections c ON c.movement_id=m.id
                WHERE m.account_id=%d AND m.created_by=%d AND m.posting_year_id=%d AND m.created_at>=%s AND m.movement_date<=%s
                AND m.source_type='payment' AND m.status='posted' AND COALESCE(m.cash_session_id,0)=0
                AND r.account_id=m.account_id AND r.received_by=m.created_by AND r.posting_year_id=m.posting_year_id
                AND COALESCE(r.cash_session_id,0)=0 AND r.status IN ('posted','reversed')
                AND r.method IN ('cash','reversal') AND r.amount=IF(m.direction='in',m.amount,-m.amount)
                AND c.transfer_id $state ORDER BY m.id $lock",$source,$cashier,$year,$s->opened_at,$date),ARRAY_A);
            Ledger::ensure($rows && !$wpdb->last_error,'لا توجد حركات مؤهلة.');
            $amount=0;
            foreach ($rows as $row) $amount+=($row['direction']==='in'?1:-1)*Ledger::cents($row['amount']);
            $inventory=Olama_Reg_Cash_Bank_Movement::get_open_cash_inventory_balance($source);
            $sourceBook=self::book($p,$source);
            $targetBook=self::book($p,$target);
            Ledger::ensure($inventory!==null && $amount>0 && Ledger::cents($verifiedCash)===$amount &&
                Ledger::cents($sourceCount)===Ledger::cents($inventory) &&
                $sourceBook===Ledger::cents($sourceCount)+($undo?0:$amount) && (!$undo||$targetBook>=$amount),'الجرد الفعلي لا يطابق الحركات والدفتر.');
            [$from,$to]=$undo?[$target,$source]:[$source,$target];
            $plan=compact('cashier','year','from','to','date','undo','sourceCount','sourceBook','targetBook','rows');
            $plan['amount']=Ledger::money($amount);
            $plan['token']=hash('sha256',wp_json_encode($plan));
            if (!$confirmation) return $plan;
            Ledger::ensure(hash_equals($plan['token'],$confirmation),'أعد المعاينة قبل الاعتماد.');
            $id=self::transfer($p,$year,$from,$to,$plan['amount'],$date,'CORR-'.$confirmation,null);
            foreach ($rows as $row) {
                $key=['movement_id'=>$row['id']];
                Ledger::ensure(1===($undo?$wpdb->delete($p.'cash_corrections',$key):$wpdb->insert($p.'cash_corrections',$key+['transfer_id'=>$id])));
            }
            Ledger::audit('account_transfer',$id,$undo?'cash_correction_undone':'cash_corrected',$plan,['transfer_id'=>$id]);
            return $plan+['transfer_id'=>$id];
        },$confirmation==='');
    }

    private static function transfer($p,$year,$from,$to,$amount,$date,$reference,$session): int {
        global $wpdb;
        $no='TR-'.str_replace('-','',$_POST['finance_request_id']);
        $base=['posting_year_id'=>$year,'amount'=>$amount,'created_by'=>get_current_user_id(),'status'=>'posted'];
        Ledger::ensure($wpdb->insert($p.'account_transfers',$base+['transfer_no'=>$no,'from_account_id'=>$from,'to_account_id'=>$to,
            'transfer_date'=>$date,'reference'=>$reference,'notes'=>$session?'إيداع نقدي':'تصحيح عهدة نقدية']));
        $id=(int)$wpdb->insert_id;
        foreach (['out'=>$from,'in'=>$to] as $direction=>$account) {
            Ledger::ensure($wpdb->insert($p.'cash_bank_movements',$base+['movement_no'=>$no.'-'.$direction,'account_id'=>$account,
                'cash_session_id'=>$direction==='out'?$session:null,'movement_type'=>'transfer_'.$direction,'source_type'=>'account_transfer',
                'source_id'=>$id,'direction'=>$direction,'movement_date'=>$date,'notes'=>$reference]));
        }
        return $id;
    }

    public static function release(string $count,string $reason) {
        return Ledger::run(self::MANAGER,'release_hold','',static function($p,$year)use($count,$reason){
            global $wpdb;
            Ledger::ensure(current_user_can('olama_review_cash_session') && trim($reason)!=='');
            $s=$wpdb->get_row("SELECT * FROM {$p}cash_sessions WHERE session_no='CSH-2026-00001' AND status='open' AND posting_year_id=$year FOR UPDATE");
            Ledger::ensure($s && Olama_Reg_Payment_Policy::is_held($s));
            $id=(int)$s->account_id;
            Ledger::ensure($wpdb->get_var("SELECT id FROM {$p}financial_accounts WHERE id=$id FOR UPDATE"));
            $report=Olama_Reg_Cash_Ownership::unlinked($year);
            Ledger::ensure($report);
            $verified=[];
            foreach ($report['rows'] as $row) {
                if ($row->account_id!=$id || $row->status!=='posted' || $row->source_type!=='payment' || $row->movement_date<$s->session_date) continue;
                $transfer=$wpdb->get_var($wpdb->prepare("SELECT transfer_id FROM {$p}cash_corrections WHERE movement_id=%d",$row->id));
                Ledger::ensure($transfer,'توجد حركات غير مطابقة.');
                $verified[$row->id]=$transfer;
            }
            $inventory=Olama_Reg_Cash_Bank_Movement::get_open_cash_inventory_balance($id);
            Ledger::ensure($verified && $inventory!==null && Ledger::cents($count)===self::book($p,$id) && Ledger::cents($inventory)===Ledger::cents($count),'الجرد غير مطابق.');
            Ledger::audit('cash_session',(int)$s->id,'cash_hold_released',['held'=>true],compact('verified','count','reason'));
            return true;
        });
    }

    public static function deposit(int $session,int $bank,string $amount,string $date,string $slip) {
        return Ledger::run('olama_transfer_cash_bank','deposit_cash',$date,static function($p,$year)use($session,$bank,$amount,$date,$slip){
            global $wpdb;
            $slip=trim(sanitize_text_field($slip));
            Ledger::ensure($slip!=='' && $date!=='' && Ledger::cents($amount)>0);
            Ledger::ensure(Olama_Reg_Payment_Policy::validate_references(['reference'=>$slip]));
            $s=$wpdb->get_row("SELECT * FROM {$p}cash_sessions WHERE id=$session AND status='open' AND posting_year_id=$year FOR UPDATE");
            Ledger::ensure($s && !Olama_Reg_Payment_Policy::is_held($s) && $s->session_date<=$date && self::account($s->cashier_id)==$s->account_id);
            $id=(int)$s->account_id;
            Ledger::ensure(count($wpdb->get_col("SELECT id FROM {$p}financial_accounts WHERE is_active=1 AND currency='JOD' AND ((id=$id AND type='cash') OR (id=$bank AND type='bank')) ORDER BY id FOR UPDATE"))===2);
            Ledger::ensure(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}account_transfers WHERE to_account_id=%d AND reference=%s FOR UPDATE",$bank,$slip)) && !$wpdb->last_error,'رقم الإيداع مستخدم.');
            Ledger::ensure(Ledger::cents(Olama_Reg_Cash_Bank_Movement::get_account_balance($id))>=Ledger::cents($amount) && self::book($p,$id)>=Ledger::cents($amount));
            $tid=self::transfer($p,$year,$id,$bank,$amount,$date,$slip,$session);
            $totals=Olama_Reg_Cash_Session::refresh_totals($session);
            Ledger::ensure(!$wpdb->last_error);
            Ledger::audit('account_transfer',$tid,'cash_deposit',$s,compact('slip','amount','bank','totals'));
            return true;
        });
    }
}
