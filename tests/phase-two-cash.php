<?php
if (PHP_SAPI!=='cli'||!defined('DB_NAME')||DB_NAME!=='olama_audit_test'||!isset($created)) exit(1);
use Olama_Reg_Cash_Bank_Movement as Movements;
use Olama_Reg_Fiscal_Year as Fiscal;
function wp_load_translations_early(){}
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
    sql("INSERT INTO @cash_bank_movements(account_id,source_type,source_id,direction,amount,status,posting_year_id,created_by,movement_date,created_at)
        VALUES(41,'payment',$id,'in',$amount,'posted',1,32,'2027-09-02','2027-09-02 09:00:00')");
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

sql("ALTER TABLE @account_transfers CONVERT TO CHARACTER SET utf8mb4, MODIFY id int AUTO_INCREMENT, ADD transfer_no varchar(50) UNIQUE, ADD from_account_id int, ADD to_account_id int, ADD transfer_date date, ADD reference varchar(190), ADD notes text, ADD status varchar(30), ADD created_by int");
sql("ALTER TABLE @cash_sessions ADD opened_at datetime");
sql("ALTER TABLE @cash_bank_movements MODIFY movement_no varchar(50)");
sql("UPDATE @cash_sessions SET opened_at='2027-09-01 08:00:00' WHERE id=41");
sql("UPDATE @cash_bank_movements SET created_at='2027-09-02 09:00:00' WHERE account_id=41");
require_once dirname(__DIR__).'/includes/class-reg-finance.php';
require_once dirname(__DIR__).'/includes/class-reg-custody.php';
use Olama_Reg_Custody as Custody;
use Olama_Reg_Finance as Finance;
Finance::install();
array_push($created,'cash_owners','cash_corrections');
function request_test(){$_POST['finance_request_id']=sprintf('a0767980-2e93-4a57-a31d-%012d',++$GLOBALS['req']);}
$req=0;
request_test();
check(Custody::assign(32,42)===true && Custody::account(32)===42,'cash account assigned');
request_test();
check(is_wp_error(Custody::assign(31,42)),'no shared cash account');
$preview=Custody::correct(32,'2027-09-03','0.00','3835.00');
if(is_wp_error($preview)) throw new Exception($preview->get_error_message());
check(is_array($preview)&&count($preview['rows'])===76 && $preview['amount']==='3835.00' && !Olama_Reg_Reconciliation::compare($prior,Olama_Reg_Reconciliation::snapshot()),'correction dry run unchanged');
request_test();
check(is_wp_error(Custody::correct(32,'2027-09-03','0.00','3835.00','wrong')),'stale preview denied');
request_test();
$done=Custody::correct(32,'2027-09-03','0.00','3835.00',$preview['token']);
if(is_wp_error($done)) throw new Exception($done->get_error_message());
check(is_array($done)&&Movements::get_account_balance(42)==3835 && Movements::get_account_balance(41)==0 && $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}cash_bank_movements WHERE cash_session_id=41")==0,'visible correction outside held session');
request_test();
check(is_wp_error(Custody::correct(32,'2027-09-03','0.00','3835.00',$preview['token'])),'duplicate correction denied');
$undo=Custody::correct(32,'2027-09-04','0.00','3835.00','',true);
request_test();
check(is_array(Custody::correct(32,'2027-09-04','0.00','3835.00',$undo['token'],true))&&Movements::get_account_balance(42)==0,'compensating transfer reverses correction');
check(Olama_Reg_Reconciliation::snapshot()['payments']===$prior['payments'],'source payments untouched');
check(!Finance::precision(['items'=>[['unit_price'=>'5.001']]]) && Finance::precision(['amount'=>'0.25']),'reject sub-cent prices');

request_test();
$redo=Custody::correct(32,'2027-09-05','0.00','3835.00');
check(is_array(Custody::correct(32,'2027-09-05','0.00','3835.00',$redo['token'])),'correction may be applied again after undo');
request_test();
check(is_wp_error(Custody::release('1.00','counted')),'hold remains on count mismatch');
request_test();
check(Custody::release('0.00','matched')===true && !Olama_Reg_Payment_Policy::is_held(Olama_Reg_Cash_Session::get(41)),'release after reconciliation');
sql("INSERT INTO @cash_sessions(id,session_no,account_id,status,posting_year_id,cashier_id,session_date,opening_balance) VALUES(42,'C-42',42,'open',1,32,'2027-09-05',3835)");
request_test();
check(Custody::deposit(42,3,'125.00','2027-09-06','SLIP-1')===true && Movements::get_account_balance(42)==3710,'session deposit reduces cash');
request_test();
check(is_wp_error(Custody::deposit(42,3,'125.00','2027-09-06','SLIP-1')),'duplicate deposit denied');
