<?php
defined('ABSPATH') || exit;
use Olama_Reg_Finance as Books;

final class Olama_Reg_Cheque_Book {
    public const STATES=['received'=>['deposited','bounced','cancelled'],'deposited'=>['cleared','bounced','cancelled'],'cleared'=>['returned']];
    public const LABELS=['received'=>'مستلم','deposited'=>'مودع','cleared'=>'محصّل','bounced'=>'مرتجع','cancelled'=>'ملغى','returned'=>'مرتجع بعد التحصيل'];
    private static bool $settling=false;
    public static function settling(): bool { return self::$settling; }

    public static function install(): void {
        global $wpdb;
        if (get_option('olama_cheque_book_v1')) return;
        if (false!==$wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}olama_cheque_book (
            id bigint unsigned AUTO_INCREMENT PRIMARY KEY, invoice_id bigint unsigned NOT NULL,
            check_no varchar(100) NOT NULL,bank_name varchar(190) NOT NULL,amount decimal(12,2) NOT NULL,
            received_on date NOT NULL,due_date date NOT NULL,deposited_on date NULL,cleared_on date NULL,
            bounced_on date NULL,cancelled_on date NULL,returned_on date NULL,received_by bigint unsigned NOT NULL,
            received_year bigint unsigned NOT NULL,cleared_year bigint unsigned NULL,account_id bigint unsigned NULL,
            payment_id bigint unsigned NULL UNIQUE,reversal_id bigint unsigned NULL,status varchar(25) NOT NULL,
            KEY due (status,due_date),KEY invoice_id(invoice_id)
        ) ENGINE=InnoDB ".$wpdb->get_charset_collate())) update_option('olama_cheque_book_v1',1,false);
    }

    public static function receive(array $data) {
        $date=$data['payment_date']??current_time('Y-m-d');
        $work=static function($p,$year)use($data,$date){
            global $wpdb;
            $id=absint($data['invoice_id']??0);
            $invoice=$wpdb->get_row("SELECT * FROM {$p}invoices WHERE id=$id FOR UPDATE");
            Books::ensure($invoice && Olama_Reg_Fiscal_Year::collectible((int)$invoice->academic_year_id,$year));
            Books::ensure(Olama_Reg_Payment_Policy::can_create_payment($invoice,'cheque'));
            Books::ensure(Olama_Reg_Payment_Policy::validate_references($data));
            $number=trim(sanitize_text_field($data['reference']??$data['check_no']??''));
            $bank=trim(sanitize_text_field($data['bank_name']??''));
            $amount=Books::cents($data['amount']??0);
            $due=$data['cheque_due']??$data['due_date']??'';
            Books::ensure($date!=='' && $number!=='' && $bank!=='' && empty($data['account_id']) && empty($data['bank_account_id'])
                && Books::due(['due_date'=>$due]) && $amount>0 && $amount<=Books::cents($invoice->balance),'تحقق من الرقم والبنك والاستحقاق والمبلغ. يحدد حساب البنك عند الإيداع.');
            $row=['invoice_id'=>$id,'check_no'=>$number,'bank_name'=>$bank,'amount'=>Books::money($amount),
                'received_on'=>$date,'due_date'=>$due,'received_by'=>get_current_user_id(),'received_year'=>$year,'status'=>'received'];
            Books::ensure($wpdb->insert($p.'cheque_book',$row));
            $key=(int)$wpdb->insert_id;
            Books::audit('cheque',$key,'cheque_received',null,$row);
            return $key;
        };
        return Books::nested()?$work($GLOBALS['wpdb']->prefix.'olama_',Olama_Reg_Fiscal_Year::active()):Books::run('olama_record_payments','cheque_received',$date,$work);
    }

    public static function transition(int $id,string $next,string $date,int $bank=0,string $reason='') {
        return Books::run('olama_manage_cheques','cheque_'.$next,$date,static function($p,$year)use($id,$next,$date,$bank,$reason){
            global $wpdb;
            $r=$wpdb->get_row("SELECT * FROM {$p}cheque_book WHERE id=$id FOR UPDATE");
            Books::ensure($r && in_array($next,self::STATES[$r->status]??[],true) &&
                $date>=($r->cleared_on?:$r->deposited_on?:$r->received_on),'تغيرت حالة الشيك أو التاريخ غير صالح.');
            $fields=['status'=>$next,$next.'_on'=>$date];
            if (in_array($next,['bounced','returned','cancelled'],true)) Books::ensure(trim($reason)!=='','أدخل السبب.');
            if ($next==='deposited') {
                Books::ensure($wpdb->get_var("SELECT id FROM {$p}financial_accounts WHERE id=$bank AND type='bank' AND is_active=1 AND currency='JOD' FOR UPDATE"),'اختر حساب البنك.');
                $fields['account_id']=$bank;
            }
            if ($next==='cleared'||$next==='returned') {
                self::$settling=true;
                try {
                    if ($next==='cleared') {
                        Books::ensure($date>=$r->due_date,'لم يحن استحقاق الشيك.');
                        $payment=Olama_Reg_Billing_Payment::record(['invoice_id'=>$r->invoice_id,'payment_date'=>$date,
                            'selected_dues'=>class_exists('Olama_Reg_Collection')?Olama_Reg_Collection::selection('cheque',(int)$r->id):null,
                            'method'=>'cheque','amount'=>$r->amount,'account_id'=>$r->account_id,'reference'=>$r->check_no,
                            'due_date'=>$r->due_date,'check_date'=>$r->received_on,'bank_name'=>$r->bank_name]);
                        Books::ensure($payment);
                        $fields['payment_id']=$payment;
                        $fields['cleared_year']=$year;
                        $changes=['status'=>'cleared','deposited_at'=>$r->deposited_on,'cleared_at'=>$date];
                    } else {
                        Books::ensure($date===current_time('Y-m-d') && current_user_can('olama_reverse_payments'),'الإرجاع يتطلب صلاحية العكس وتاريخ اليوم.');
                        $payment=(int)$r->payment_id;
                        $reverse=Olama_Reg_Billing_Payment::reverse($payment,$reason);
                        Books::ensure($reverse);
                        $fields['reversal_id']=$reverse;
                        $changes=['status'=>'returned','bounced_at'=>$date];
                    }
                    Books::ensure(1===$wpdb->update($p.'cheques',$changes,['payment_id'=>$payment]));
                } finally { self::$settling=false; }
            }
            Books::ensure(1===$wpdb->update($p.'cheque_book',$fields,['id'=>$id,'status'=>$r->status]));
            Books::audit('cheque',$id,'cheque_'.$next,$r,$fields+['reason'=>$reason]);
            return true;
        });
    }
}
