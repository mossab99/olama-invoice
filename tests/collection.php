<?php
use Olama_Reg_Collection as Batch;
if (!class_exists(Batch::class)) throw new Exception('missing selected dues service');
Batch::install();
$service['issue_date']='2026-10-03';
$service['academic_year_id']=2;
$service['due_date']='2026-10-07';
$service['installments']=2;
$make=static function()use($service,$wpdb,$p){
    gate_request();
    $id=must_pass(Olama_Reg_Billing_Invoice::create($service),'test invoice');
    $ids=$wpdb->get_col("SELECT id FROM {$p}invoice_installments WHERE invoice_id=$id ORDER BY id");
    if (!$ids) {
        foreach ([1,2] as $n) {
            must_pass($wpdb->insert($p.'invoice_installments',['invoice_id'=>$id,'installment_no'=>$n,'amount_due'=>6,'due_date'=>'2026-10-07']),'fixture due');
            $ids[]=$wpdb->insert_id;
        }
    }
    must_pass(count($ids)===2,'two dues');
    return [$id,$ids[0],$ids[1]];
};
[$a,$first,$last]=$make();
[$b,$other]=$make();
$wpdb->query("UPDATE {$p}invoice_installments SET due_date='2026-12-30' WHERE id=$other");
$input=['payer'=>'FTEST','dues'=>["$a:$last","$b:$other"],'method'=>'bank_transfer','account_id'=>$bank,'reference'=>'SPLIT','amount'=>'10.00','payment_date'=>'2026-10-06'];
gate_request();
must_pass(is_wp_error(Batch::post(['amount'=>13]+$input)),'over selection');
must_pass(is_wp_error(Batch::post(['payer'=>'OTHER']+$input)),'wrong payer');
$before=Olama_Reg_Reconciliation::snapshot();
$wpdb->query("CREATE TRIGGER {$prefix}reject_second BEFORE INSERT ON {$p}payments FOR EACH ROW BEGIN IF NEW.invoice_id=$b THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'; END IF; END");
must_pass(!$wpdb->last_error,'failure fixture');
$prior=$wpdb->suppress_errors();
$failure=Batch::post($input);
$wpdb->suppress_errors($prior);
$wpdb->query("DROP TRIGGER {$prefix}reject_second");
must_pass(is_wp_error($failure) && !Olama_Reg_Reconciliation::compare($before,Olama_Reg_Reconciliation::snapshot()),'rollback group');
$batch=must_pass(Batch::post($input),'group retry');
must_pass(is_wp_error(Batch::post($input)),'double submit');
$ids=Batch::parts($batch['payment_id']);
must_pass(count($ids)===2 && $wpdb->get_var("SELECT amount_paid FROM {$p}invoice_installments WHERE id=$first")==='0.00' && $wpdb->get_var("SELECT amount_paid FROM {$p}invoice_installments WHERE id=$last")==6,'exact selection');
must_pass($wpdb->get_var("SELECT COUNT(*) FROM {$p}cash_bank_movements WHERE source_type='payment' AND source_id IN (".implode(',',$ids).")")==2,'movement per invoice');
$grouped=Batch::collapse($wpdb->get_results("SELECT * FROM {$p}payments WHERE id IN (".implode(',',$ids).")"));
must_pass(count($grouped)===1 && $grouped[0]->amount==10,'customer group');
gate_request();
must_pass(Olama_Reg_Billing_Payment::reverse(end($ids),'test reverse'),'reverse all');
must_pass($wpdb->get_var("SELECT SUM(balance) FROM {$p}invoices WHERE id IN ($a,$b)")==24,'full reversal');
echo "PASS selected dues and grouped posting, retry, replay, forced rollback and full reversal\n";

$second=get_user_by('login','olama_finance_manager');
$second->add_cap('olama_record_payments');
$wpdb->get_var("SELECT RELEASE_ALL_LOCKS()");
$jobs=[];
foreach([$operator,$second->ID] as $cashier) {
    $proc=proc_open([PHP_BINARY,__DIR__.'/race.php',WP_CONTENT_DIR,$prefix,$cashier,"$a:$first",$bank],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $jobs[$cashier]=[$proc,$pipes];
}
foreach ($jobs as $cashier=>$job) {
    for ($n=0;$n<1000 && !file_exists(WP_CONTENT_DIR.'/ready'.$cashier);$n++) usleep(20000);
    must_pass(file_exists(WP_CONTENT_DIR.'/ready'.$cashier),'cashier ready');
}
touch(WP_CONTENT_DIR.'/go');
$out=[];
foreach($jobs as [$proc,$pipes]) {
    $out[]=stream_get_contents($pipes[1]);
    $error=stream_get_contents($pipes[2]);
    must_pass(proc_close($proc)===0 && !$error,'race worker '.$error);
}
must_pass(count(array_keys($out,'posted'))===1 && $wpdb->get_var("SELECT SUM(amount) FROM {$p}payments WHERE reference LIKE 'RACE%'")==6,'race '.implode(' / ',$out));
echo "PASS simultaneous cashier processes, one committed payment\n";
