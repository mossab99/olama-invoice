<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Payment_Correction {
    public const TYPES = ['cash'=>'cash','online'=>'electronic','bank_transfer'=>'bank'];
    private const DETAILS = ['online'=>'epayment_details','bank_transfer'=>'bank_transfer_details'];

    public static function permitted(): bool {
        return current_user_can('olama_correct_payment_method');
    }

    public static function request(int $id,int $account,string $reference,string $reason) {
        return Olama_Reg_Finance::run('olama_correct_payment_method','request_cash_fix','',static function($p,$year) use ($id,$account,$reference,$reason) {
            global $wpdb;
            $r=$wpdb->get_row("SELECT * FROM {$p}payments WHERE id=$id FOR UPDATE");
            $target=$wpdb->get_var("SELECT type FROM {$p}financial_accounts WHERE id=$account AND is_active=1 FOR UPDATE");
            $reference=trim(sanitize_text_field($reference));
            $reason=trim(sanitize_textarea_field($reason));
            Olama_Reg_Finance::ensure($r && $r->method==='cash' && self::eligible($r) && $r->posting_year_id==$year && $r->cash_session_id && $reason!=='' && in_array($target,['bank','electronic'],true));
            Olama_Reg_Finance::ensure(Olama_Reg_Finance::reference($target==='bank'?'bank_transfer':'online',$account,$reference,true));
            Olama_Reg_Finance::ensure(stripos($reference,'REVERSAL-')!==0);
            $snapshot=self::snapshot($p,$r);
            $pending=$wpdb->get_var("SELECT COUNT(*) FROM {$p}billing_audit q WHERE q.entity_type='payment' AND q.entity_id=$id AND q.action='cash_fix_requested' AND NOT EXISTS (SELECT 1 FROM {$p}billing_audit d WHERE d.entity_type='cash_fix' AND d.entity_id=q.id)");
            Olama_Reg_Finance::ensure($pending==='0','يوجد طلب قيد المراجعة.');
            Olama_Reg_Finance::audit('payment',$id,'cash_fix_requested',null,compact('account','reference','reason','snapshot','target'));
            return true;
        });
    }

    private static function snapshot($p,$r) {
        global $wpdb;
        $moves=$wpdb->get_results("SELECT * FROM {$p}cash_bank_movements WHERE source_type='payment' AND source_id=".(int)$r->id." FOR UPDATE");
        $s=$wpdb->get_row("SELECT * FROM {$p}cash_sessions WHERE id=".(int)$r->cash_session_id." FOR UPDATE");
        Olama_Reg_Finance::ensure(count($moves)===1 && $s && $s->status==='open' && $s->account_id==$r->account_id && $s->cashier_id==$r->received_by && $s->posting_year_id==$r->posting_year_id && !Olama_Reg_Payment_Policy::is_held($s),'الجلسة موقوفة أو لا تطابق السند.');
        return hash('sha256',wp_json_encode([$r,$moves,$s->session_no]));
    }

    public static function approve(int $ticket,bool $reject=false) {
        return Olama_Reg_Finance::run('olama_approve_payment_correction','review_cash_fix','',static function($p,$year) use ($ticket,$reject) {
            global $wpdb;
            $q=$wpdb->get_row("SELECT * FROM {$p}billing_audit WHERE id=$ticket AND entity_type='payment' AND action='cash_fix_requested' FOR UPDATE");
            Olama_Reg_Finance::ensure($q && $q->actor_id!=get_current_user_id() && $q->posting_year_id==$year && '0'===$wpdb->get_var("SELECT COUNT(*) FROM {$p}billing_audit WHERE entity_type='cash_fix' AND entity_id=$ticket FOR UPDATE"));
            $data=json_decode($q->after_state);
            if (!$reject) {
                $id=(int)$q->entity_id;
                $r=$wpdb->get_row("SELECT * FROM {$p}payments WHERE id=$id FOR UPDATE");
                Olama_Reg_Finance::ensure($r && $r->method==='cash' && self::snapshot($p,$r)===$data->snapshot && $data->target===$wpdb->get_var("SELECT type FROM {$p}financial_accounts WHERE id=".(int)$data->account." FOR UPDATE"));
                Olama_Reg_Finance::ensure(self::apply($id,'cash',$data->account,$data->reference,$data->reason,true));
            }
            Olama_Reg_Finance::audit('cash_fix',$ticket,$reject?'cash_fix_rejected':'cash_fix_approved',null,['payment'=>$q->entity_id]);
            return true;
        });
    }

    public static function eligible(object $r): bool {
        return (!class_exists('Olama_Reg_Collection') || count(Olama_Reg_Collection::parts((int)$r->id))===1) && $r->status==='posted' && $r->amount>0 && isset(self::TYPES[$r->method])
            && empty($r->reversed_payment_id) && empty($r->oracle_receipt_id)
            && $r->oracle_sync_status==='not_required';
    }

    public static function change(int $id,string $expected,int $account,string $reference,string $reason): true|WP_Error {
        return self::apply($id,$expected,$account,$reference,$reason,false);
    }

    private static function apply(int $id,string $expected,int $account,string $reference,string $reason,bool $approved): true|WP_Error {
        global $wpdb;
        $p=$wpdb->prefix.'olama_';
        $reference=trim(sanitize_text_field($reference));
        $reason=trim(sanitize_textarea_field($reason));
        if (!$approved && !self::permitted()) return new WP_Error('forbidden','لا تملك صلاحية إدارة السندات.');
        $valid = Olama_Reg_Payment_Policy::validate_references( ['reference'=>$reference] );
        if ( is_wp_error( $valid ) ) return $valid;
        if (!$id || !$account || $reason==='') return new WP_Error('missing','اختر الحساب وأدخل سبب التصحيح.');
        $guard=Olama_Reg_Fiscal_Year::guard('payment',$id);
        if (is_wp_error($guard)) return $guard;
        $error='تعذر حفظ التصحيح. لم يتم تعديل السند.';
        if (!$approved && false===$wpdb->query('START TRANSACTION')) return new WP_Error('transaction',$error);
        try {
            if (!$approved && isset($_POST['save_correction'])) {
                $claim=Olama_Reg_Request::claim('payment_correction');
                if (is_wp_error($claim)) throw new RuntimeException($claim->get_error_message());
            }
            $r=$wpdb->get_row("SELECT * FROM {$p}payments WHERE id=$id FOR UPDATE");
            if (!$approved && $r && $r->method==='cash') throw new RuntimeException('تغيير السند النقدي معطل لحين تفعيل الموافقة الثانية.');
            if (!$r || !self::eligible($r) || $expected!==$r->method || (int)$r->posting_year_id!==Olama_Reg_Fiscal_Year::active()) {
                throw new RuntimeException('تغيّر السند أو لا يقبل التصحيح المباشر.');
            }
            $old=(int)$r->account_id;
            $year=(int)$r->posting_year_id;
            $target=$wpdb->get_row("SELECT t.* FROM {$p}financial_accounts t JOIN {$p}financial_accounts s
                ON s.id=$old AND s.currency=t.currency WHERE t.id=$account AND t.is_active=1 FOR UPDATE");
            $method=$target ? array_search($target->type,self::TYPES,true) : false;
            if (!$method || $method===$r->method) throw new RuntimeException('اختر حساباً نشطاً بنفس العملة لطريقة دفع مختلفة.');
            if ($method==='cash') $reference='';
            else {
                if ($reference==='' || stripos($reference,'REVERSAL-')===0) throw new RuntimeException('أدخل مرجع العملية الصحيح.');
                $option=$method==='online'?'olama_epayment_immediate_posting':'olama_bank_transfer_immediate_posting';
                if (get_option($option,'1')!=='1' && !Olama_Reg_Payment_Policy::current_user_can_any(['olama_confirm_bank_payments'])) {
                    throw new RuntimeException('هذه الطريقة تتطلب صلاحية اعتماد الدفعات.');
                }
                $duplicate=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}payments
                    WHERE id<>%d AND account_id=%d AND reference=%s AND status IN ('posted','pending_review')",$id,$account,$reference));
                if ($duplicate===null || $duplicate) throw new RuntimeException('تعذر تأكيد أن المرجع غير مستخدم في هذا الحساب.');
            }
            $moves=$wpdb->get_results("SELECT * FROM {$p}cash_bank_movements WHERE source_type='payment' AND source_id=$id FOR UPDATE");
            $m=$moves[0]??null;
            if (!$m || count($moves)!==1 || $m->status!=='posted' || $m->direction!=='in' || $m->movement_type!=='receipt'
                || $m->amount!=$r->amount || $m->account_id!=$old || $m->posting_year_id!=$year
                || $m->movement_date!==$r->payment_date || (int)$m->cash_session_id!==(int)$r->cash_session_id) {
                throw new RuntimeException('راجع مطابقة السند مع حركة الحساب قبل التصحيح.');
            }
            $session=(int)$r->cash_session_id;
            $newSession=null;
            if ($approved && (!$session || Olama_Reg_Cash_Bank_Movement::get_account_balance($old)<$r->amount)) throw new RuntimeException($error);
            if (!$approved && $session) throw new RuntimeException('السند مرتبط بجلسة صندوق.');
            if ($method==='cash') {
                $cash=$account;
                $later=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cash_sessions WHERE account_id=%d
                    AND (session_date>%s OR (session_date=%s AND status<>'open'))",$cash,$r->payment_date,$r->payment_date));
                if ($later===null || $later) throw new RuntimeException('يتعارض التصحيح مع جرد صندوق سابق.');
                $destination=$wpdb->get_row($wpdb->prepare("SELECT id, session_no FROM {$p}cash_sessions WHERE account_id=%d
                    AND cashier_id=%d AND posting_year_id=%d AND status='open' FOR UPDATE",$cash,$r->received_by,$year));
                if ($wpdb->last_error) throw new RuntimeException($error);
                if ($destination && Olama_Reg_Payment_Policy::is_held($destination)) {
                    throw new RuntimeException('تعذر التصحيح إلى جلسة موقوفة.');
                }
                $newSession=$destination->id ?? null;
                $openCount=$wpdb->get_var("SELECT COUNT(*) FROM {$p}cash_sessions WHERE account_id=$cash AND status='open'");
                if ($openCount===null || (!$newSession && ($openCount || get_option('olama_require_cash_session','0')==='1'))) {
                    throw new RuntimeException('يلزم وجود جلسة مفتوحة لمستلم السند في الحساب المحدد.');
                }
                $session=(int)$newSession;
            }
            $detail=Olama_Reg_Payment_Method_Details::get_payment_details($id,$r->method);
            if ($wpdb->last_error || !empty($detail->raw_payload) || !empty($detail->gateway_reference)
                || !empty($r->external_reference) || (float)($detail->fee_amount??0)!==0.0) {
                throw new RuntimeException('راجع بيانات بوابة الدفع والعمولات قبل أي تصحيح.');
            }
            if (Olama_Reg_Payment_Method_Details::get_payment_details($id,$method) || $wpdb->last_error) throw new RuntimeException($error);
            $before=['method'=>$r->method,'account_id'=>$old,'cash_session_id'=>$r->cash_session_id,'reference'=>$r->reference,'details'=>$detail];
            $fields=['method'=>$method,'account_id'=>$account,'cash_session_id'=>$newSession,'reference'=>$reference!==''?$reference:null];
            $after=$fields+['reason'=>$reason];
            $audit=['entity_type'=>'payment','entity_id'=>$id,'actor_id'=>get_current_user_id(),'posting_year_id'=>$year,
                'action'=>'payment_method_corrected','created_at'=>current_time('mysql'),
                'before_state'=>wp_json_encode($before),'after_state'=>wp_json_encode($after)];
            if (!$audit['before_state'] || !$audit['after_state'] || !$wpdb->insert($p.'billing_audit',$audit)) throw new RuntimeException($error);
            // Archive the previous manual detail in the audit before replacing the active detail.
            if ($detail && 1!==$wpdb->delete($p.self::DETAILS[$r->method],['payment_id'=>$id])) throw new RuntimeException($error);
            if (1!==$wpdb->update($p.'payments',$fields,['id'=>$id])
                || 1!==$wpdb->update($p.'cash_bank_movements',['account_id'=>$account,'cash_session_id'=>$newSession],['id'=>$m->id])
                || is_wp_error(Olama_Reg_Payment_Method_Details::save_for_payment($id))) throw new RuntimeException($error);
            if ($session) {
                $totals=$wpdb->get_row("SELECT COALESCE(SUM(IF(direction='in',amount,0)),0) incoming,
                    COALESCE(SUM(IF(direction='out',amount,0)),0) outgoing FROM {$p}cash_bank_movements
                    WHERE cash_session_id=$session AND status='posted'");
                if (!$totals || false===$wpdb->query($wpdb->prepare("UPDATE {$p}cash_sessions SET cash_in_total=%s,cash_out_total=%s,
                    expected_closing_balance=opening_balance+cash_in_total-cash_out_total WHERE id=%d",
                    $totals->incoming,$totals->outgoing,$session))) throw new RuntimeException($error);
            }
            if (!$approved && false===$wpdb->query('COMMIT')) throw new RuntimeException($error);
            return true;
        } catch (Throwable $e) {
            if (!$approved) $wpdb->query('ROLLBACK');
            return new WP_Error('correction_failed',$e instanceof RuntimeException?$e->getMessage():$error);
        }
    }
}
