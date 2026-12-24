<?php
if (PHP_SAPI!=='cli'||!defined('DB_NAME')||DB_NAME!=='olama_audit_test'||!isset($created)) exit(1);
use Olama_Reg_Cash_Bank_Movement as Movements;
use Olama_Reg_Fiscal_Year as Fiscal;
// Reproduce the two balance definitions with a synthetic manager and cashier.
sql("INSERT INTO @financial_accounts(id,account_name,currency,type,posting_year_id,opening_balance)
    VALUES(41,'Source','JOD','cash',1,0),(42,'Destination','JOD','cash',1,0)");
sql("INSERT INTO @cash_sessions(id,session_no,account_id,status,posting_year_id,cashier_id,session_date,opening_balance)
    VALUES(41,'CSH-2026-00001',41,'open',1,31,'2027-09-01',0)");
for ($i=1;$i<=76;$i++) {
    $amount=$i===76?85:50;
    $id=500+$i;
    sql("INSERT INTO @payments(id,invoice_id,method,received_by,amount,status,account_id,posting_year_id)
        VALUES($id,3,'cash',32,$amount,'posted',41,1)");
    sql("INSERT INTO @cash_bank_movements(account_id,source_type,source_id,direction,amount,status,posting_year_id,created_by,movement_date)
        VALUES(41,'payment',$id,'in',$amount,'posted',1,32,'2027-09-02')");
}
$actor=31;
$book=array_column(Fiscal::accounts(1),'closing','id')[41];
$inventory=Movements::get_account_balance(41);
check($book==3835 && $inventory==0,'unlinked book cash 3835.00, session inventory 0.00');
$prior=Olama_Reg_Reconciliation::snapshot();
$transfer=Movements::record_transfer(41,42,3835,['transfer_date'=>'2027-09-03','reference'=>'TEST']);
check(is_wp_error($transfer) && $transfer->get_error_code()==='insufficient_funds','normal transfer cannot spend unlinked cash');
check(!Olama_Reg_Reconciliation::compare($prior,Olama_Reg_Reconciliation::snapshot()),'no side effects from blocked transfer');
require_once dirname(__DIR__).'/includes/class-reg-cash-ownership.php';
$denied='olama_review_cash_session';
check(is_wp_error(Olama_Reg_Cash_Ownership::unlinked(1)),'restricted unlinked report');
unset($denied);
check(is_wp_error(Olama_Reg_Cash_Ownership::unlinked(1,0,'2027-02-31')),'invalid report date');
check(!Olama_Reg_Cash_Ownership::unlinked(1,32,'2027-09-03')['rows'],'date isolation');
$report=Olama_Reg_Cash_Ownership::unlinked(1,32,'2027-09-02','2027-09-02');
check(count($report['rows'])===76 && $report['net_minor']===383500,'cashier report lists all unlinked movements');
