<?php
use Olama_Reg_Reports_Desk as Desk;
if(!class_exists(Desk::class)) throw new Exception('missing shared report and export service');
$filters=['year_id'=>2,'account'=>$bank,'date_from'=>'2026-10-06','date_to'=>'2026-10-06'];
$limited=Desk::receipts($filters);
must_pass(!isset($limited['totals']) && count($limited['rows'])===1,'cashier no totals');
must_pass(is_wp_error(Desk::report('daily',$filters)),'no cash export');
wp_set_current_user($second->ID);
foreach (['olama_manage_registration_payments','olama_manage_registration_reports','olama_review_cash_session','olama_view_cash_reports'] as $cap) wp_get_current_user()->add_cap($cap);
$receipts=Desk::receipts($filters);
must_pass(count($receipts['rows'])===1 && $receipts['totals']->gross==10 && $receipts['totals']->net==10,'group counted once');
$all=Desk::receipts(['year_id'=>2],true);
must_pass($all['totals']->net==$wpdb->get_var("SELECT SUM(amount) FROM {$p}payments WHERE posting_year_id=2 AND status IN ('posted','reversed')"),'year ledger net');
must_pass(count(Desk::receipts(['year_id'=>2,'reversed'=>1],true)['rows'])===2,'reversal pair');
must_pass(!Desk::receipts(['year_id'=>2,'missing'=>1],true)['rows'],'missing reference');
$bankRows=Desk::report('bank',['year_id'=>2])['rows'];
must_pass(count($bankRows)>3 && array_sum(array_map('abs',array_column($bankRows,'variance')))==0,'bank signed equality');
must_pass(array_sum(array_column(Desk::report('paper',['year_id'=>2])['rows'],'posted'))==10,'cleared cheque ledger');
must_pass(count(Desk::report('changes',['year_id'=>2])['rows'])>=2,'reversal and correction history');
must_pass(count(Desk::receipts(['year_id'=>2,'s'=>'SPLIT'],true)['rows'])===1,'group reference search');
foreach(Desk::TITLES as $key=>$title) {
    $report=must_pass(Desk::report($key,['year_id'=>2,'uid'=>'FTEST']),'report '.$key);
    must_pass(!$wpdb->last_error && isset($report['rows']),'query '.$key);
    $file=Desk::xlsx($report['headers'],$report['rows']);
    $z=new ZipArchive;
    must_pass($z->open($file)===true && simplexml_load_string($z->getFromName('xl/worksheets/sheet1.xml')),'spreadsheet '.$key);
    $z->close();
    unlink($file);
}
echo "PASS receipt totals and scope, reversal filters and report workbooks\n";
