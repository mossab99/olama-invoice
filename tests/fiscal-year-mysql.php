<?php
// CLI only. Use a dedicated local MySQL database named olama_audit_test.
// Set OLAMA_TEST_PORT and optionally OLAMA_TEST_USER and OLAMA_TEST_PASSWORD.
if (PHP_SAPI !== 'cli' || defined('ABSPATH') || !getenv('OLAMA_TEST_PORT')) exit(1);
define('ABSPATH', dirname(__DIR__, 4) . '/');
define('WPINC', 'wp-includes');
define('WP_DEBUG', false);
define('DB_CHARSET', 'utf8mb4');
require ABSPATH . WPINC . '/plugin.php';
require ABSPATH . WPINC . '/class-wpdb.php';
require ABSPATH . WPINC . '/class-wp-error.php';
function is_wp_error($e) { return $e instanceof WP_Error; }
function mbstring_binary_safe_encoding() {}
function reset_mbstring_encoding() {}
function __($s) { return $s; }
function wp_json_encode($o) { return json_encode($o); }
function get_current_user_id() { return $GLOBALS['actor'] ?? 1; }
function get_option($key, $default = false) { return $GLOBALS["options"][$key] ?? $default; }
function sanitize_key($s) { return $s; }
function sanitize_text_field($s) { return $s; }
function sanitize_textarea_field($s) { return $s; }
function current_time($fmt) { if ($fmt==='Y') return '2027'; return $fmt==='mysql'?'2027-10-01 12:00:00':'2027-10-01'; }
function absint($id) { return abs((int)$id); }
function wp_debug_backtrace_summary() { return 'test'; }
function check($ok, $name) {
    global $wpdb;
    if (!$ok || $wpdb->last_error) throw new Exception($name . ' ' . $wpdb->last_error);
    echo "PASS $name\n";
}
$wpdb = new wpdb(getenv('OLAMA_TEST_USER') ?: 'root', getenv('OLAMA_TEST_PASSWORD') ?: '', 'olama_audit_test', '127.0.0.1:' . (int)getenv('OLAMA_TEST_PORT'));
$wpdb->prefix = 'audit_' . bin2hex(random_bytes(5)) . '_';
$prefix = $wpdb->prefix . 'olama_';

define('DB_NAME','olama_audit_test');
function update_option($key,$value,...$args){$GLOBALS['options'][$key]=$value;return true;}
function current_user_can($cap){return $cap !== ($GLOBALS['denied'] ?? '') && ($GLOBALS['allowed'] ?? true);}
class Olama_Reg_Academic_Year_Context {
    static function assert_writable($id){return true;}
}
require dirname(__DIR__).'/includes/class-reg-fiscal-year.php';
use Olama_Reg_Fiscal_Year as FY;
require dirname(__DIR__).'/includes/class-reg-billing-reports.php';
use Olama_Reg_Billing_Reports as Reports;
function olama_core(){
    return new class {
        function read_models(){return $this;}
        function table($name){return $GLOBALS['prefix'].$name;}
    };
}
function sql($query) {
    global $wpdb,$prefix;
    if ($wpdb->query(str_replace('@',$prefix,$query))===false) throw new Exception($wpdb->last_error);
}
function denied($action) {
    try {FY::transition(2,$action,'test');} catch (RuntimeException $e) {return true;}
    return false;
}
$tables=[
'academic_years'=>'year_name varchar(20),code varchar(20),start_date date,end_date date,is_active int,lifecycle_status varchar(15)',
'core_academic_context'=>'academic_year_id int,semester_id int',
'agreements'=>'academic_year_id int,study_year varchar(20)',
'invoices'=>'academic_year_id int,study_year varchar(20),family_uid varchar(40),oracle_family_id varchar(40),invoice_number varchar(30),payer_name_snapshot varchar(50),total decimal(14,2),status varchar(30)',
'payments'=>'invoice_id int,account_id int,amount decimal(14,2),status varchar(30)',
'payment_allocations'=>'payment_id int,amount decimal(14,2)',
'cash_bank_movements'=>'account_id int,source_id int,source_type varchar(30),direction varchar(10),amount decimal(14,2),status varchar(30)',
'invoice_adjustments'=>'invoice_id int,type varchar(20),amount decimal(14,2),status varchar(30)',
'financial_accounts'=>'account_name varchar(30),currency varchar(10),opening_balance decimal(14,2)',
'cash_sessions'=>'status varchar(30)',
'settlement_receipts'=>'status varchar(30)',
'agreement_amendments'=>'agreement_id int,status varchar(30)',
'billing_audit'=>'entity_id int',
'account_transfers'=>'amount decimal(14,2)',
'families'=>'family_uid varchar(40),oracle_family_id varchar(40),sponsor_full_name varchar(40),father_name varchar(40),mother_name varchar(40),father_mobile varchar(40),mother_mobile varchar(40)',
'users'=>'display_name varchar(40)',
];
$created=[];
try {
    foreach ($tables as $table=>$spec) {
        sql("CREATE TABLE @$table (id int primary key,$spec) ENGINE=InnoDB");
        $created[]=$table;
    }
    sql("INSERT INTO @academic_years VALUES (2,'2026-2027','26','2026-08-30','2027-05-31',1,'open'),(1,'2027-2028','27','2027-08-30','2028-05-31',0,'closed')");
    sql("INSERT INTO @core_academic_context VALUES(1,2,1)");
    $created[]='fiscal_events';
    if (in_array('--sample',$argv,true)) {
        $sample=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        foreach ($sample as $table=>$rows) {
            if (!isset($tables[$table])) throw new Exception('unknown table');
            foreach ($rows as $row) if (!$wpdb->insert($prefix.$table,$row)) throw new Exception($wpdb->last_error);
        }
        FY::install();
        check(get_option('olama_invoice_fiscal_schema_v1'),'sample migration');
        $result=FY::summary(2);
        unset($result['accounts']);
        echo json_encode($result,JSON_UNESCAPED_UNICODE).PHP_EOL;
        check($result['closing']===26045.31,'sample closing');
        return;
    }
    sql("ALTER TABLE @invoices ADD updated_at datetime ON UPDATE CURRENT_TIMESTAMP");
    sql("INSERT INTO @invoices(id,total,status,updated_at) VALUES(1,1000,'issued','2026-07-10 12:30:00')");
    sql("INSERT INTO @financial_accounts VALUES(1,'Cash','JOD',50)");
    sql("INSERT INTO @cash_sessions VALUES(1,'open')");
    sql("INSERT INTO @payments VALUES(1,1,1,800,'posted')");
    sql("INSERT INTO @payment_allocations VALUES(1,1,800)");
    sql("INSERT INTO @cash_bank_movements VALUES(1,1,1,'payment','in',800,'posted')");
    sql("ALTER TABLE @payments ADD reversed_payment_id int");
    FY::install();
    FY::install();
    check(get_option('olama_invoice_fiscal_schema_v1') && $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}fiscal_events")==1,'idempotent migration');
    check($wpdb->get_var("SELECT updated_at FROM {$prefix}invoices WHERE id=1")==='2026-07-10 12:30:00','preserve original timestamp');
    check(FY::posting('2026-07-10')===2 && FY::guard('invoice',1)===true,'early receipt and linked invoice');
    check(denied('close'),'open session blocks close');
    sql("UPDATE @cash_sessions SET status='closed'");
    $allowed=false;
    check(denied('close'),'permission');
    $allowed=true;
    FY::transition(2,'close','test');
    check(is_wp_error(FY::posting()),'closed period');
    FY::transition(2,'reopen','correction');
    check(FY::posting()===2,'reopen');
    FY::transition(2,'close','final');
    sql("UPDATE @academic_years SET is_active=(id=1), lifecycle_status=IF(id=1,'open','closed')");
    sql("UPDATE @core_academic_context SET academic_year_id=1");
    FY::switched((object)['academic_year_id'=>1],(object)['academic_year_id'=>2]);
    check(is_wp_error(FY::guard('invoice',1)) && FY::collectible(2,1) && !FY::collectible(1,2),'prior invoice locked but collectible');
    check(is_wp_error(FY::posting('2027-05-31')) && FY::posting('2027-07-01')===1,'period boundaries');
    sql("INSERT INTO @invoices(id,total,status,academic_year_id) VALUES(2,900,'issued',1)");
    sql("INSERT INTO @payments(id,invoice_id,account_id,amount,status,posting_year_id) VALUES(2,1,1,200,'posted',1),(3,2,1,300,'posted',1)");
    sql("INSERT INTO @payment_allocations VALUES(2,2,200),(3,3,300)");
    sql("INSERT INTO @cash_bank_movements VALUES(2,1,2,'payment','in',200,'posted',1),(3,1,3,'payment','in',300,'posted',1)");
    sql("UPDATE @invoices SET total=1001 WHERE id=1");
    check(array_sum(FY::summary(1)['checks'])===1 && array_sum(FY::summary(2)['checks'])===1,'opening and closing drift detected');
    sql("UPDATE @invoices SET total=1000 WHERE id=1");
    $now=FY::summary(1);
    check(FY::summary(2)['closing']===200.0 && $now['opening']===200.0 && $now['closing']===600.0 && $now['prior_collections']===200.0,'prior debt collected once');
    check($now['accounts'][0]['opening']==850 && $now['accounts'][0]['closing']==1350,'cash carry forward');
    $wpdb->users=$prefix.'users';
    sql("ALTER TABLE @payments ADD payment_date date, ADD payment_no varchar(20), ADD received_by int, ADD cash_session_id int, ADD method varchar(20)");
    sql("ALTER TABLE @financial_accounts ADD account_code varchar(20), ADD type varchar(20)");
    sql("ALTER TABLE @cash_sessions ADD session_no varchar(20)");
    sql("ALTER TABLE @cash_bank_movements ADD movement_date date");
    sql("ALTER TABLE @agreements ADD payer_type varchar(20), ADD payer_id varchar(40), ADD oracle_family_id varchar(40), ADD status varchar(20)");
    sql("ALTER TABLE @invoices ADD payer_type varchar(20)");
    sql("UPDATE @invoices SET family_uid=CONCAT('F',id),payer_type='family'");
    sql("UPDATE @cash_bank_movements SET movement_date=IF(id=2,'2027-08-01','2027-09-01')");
    $ledger=Reports::get_account_ledger_report(['year_id'=>1,'date_from'=>'2027-09-01']);
    check(count($ledger['rows'])===1 && $ledger['rows'][0]->running_balance===1350.0,'filtered ledger carries prior and earlier receipts');
    check(count(Reports::get_receipts_report(['year_id'=>1])['rows'])===2,'posting year receipts');
    check(count(Reports::get_receipts_report(['year_id'=>1,'basis'=>'document'])['rows'])===1,'document year receipts');
    $balances=Reports::get_family_balances_report(['year_id'=>1]);
    check($balances['summary']['family_count']===2 && $balances['summary']['balance']===600.0,'family without new agreement included');
    sql("UPDATE @payments SET status='reversed' WHERE id=1");
    sql("INSERT INTO @payments(id,invoice_id,account_id,amount,status,posting_year_id) VALUES(4,1,1,-800,'posted',1)");
    check(FY::summary(2)['closing']===200.0 && FY::summary(1)['closing']===1400.0,'reversal affects current year only');
    check(array_sum(FY::summary(1)['checks'])===1,'missing movement and allocation detected');
    require dirname(__DIR__).'/includes/class-reg-journal.php';
    sql("ALTER TABLE @payments ADD created_at datetime, ADD reference varchar(40)");
    sql("ALTER TABLE @payment_allocations ADD invoice_id int");
    sql("ALTER TABLE @invoices ADD issue_date date, ADD created_at datetime, ADD created_by int");
    sql("ALTER TABLE @invoice_adjustments ADD adjustment_no varchar(30), ADD reason varchar(60), ADD created_at datetime, ADD created_by int");
    sql("ALTER TABLE @cash_bank_movements ADD movement_no varchar(50), ADD created_at datetime, ADD created_by int");
    sql("ALTER TABLE @settlement_receipts ADD receipt_number varchar(20), ADD created_at datetime, ADD settlement_date date, ADD settled_by int, ADD settled_amount decimal(12,2), ADD family_id varchar(30), ADD oracle_receipt_number varchar(30)");
    sql("UPDATE @payments SET payment_no=CONCAT('REC-',id),payment_date=IF(id=2,'2027-08-01','2027-09-01')");
    sql("UPDATE @payment_allocations SET invoice_id=IF(payment_id=3,2,1)");
    sql("UPDATE @payment_allocations SET amount=180 WHERE payment_id=3");
    sql("INSERT INTO @payment_allocations VALUES(5,3,120,2)");
    sql("UPDATE @invoices SET issue_date='2027-09-01' WHERE id=2");
    $f=['year_id'=>1,'from'=>'2027-09-01','to'=>''];
    $j=Olama_Reg_Journal::report($f);
    check(count($j['rows'])===3 && $j['totals']['net']==-500 && $j['totals']['debt']==1400,'daily journal counts split receipt once and signs reversal');
    check(count(Olama_Reg_Journal::report($f+['issues'=>1])['rows'])===1,'isolate unmatched reversal');
    $f['from']='2027-08-01';
    $f['to']='2027-09-01';
    check(count(Olama_Reg_Journal::report($f+['q'=>'REC-2'])['rows'])===1,'search across date interval');
    sql("ALTER TABLE @agreements ADD agreement_number varchar(30)");
    sql("ALTER TABLE @invoices ADD agreement_id int");
    sql("CREATE TABLE @agreement_fees (id int primary key,invoice_id int,agreement_id int)");
    $created[]='agreement_fees';
    sql("CREATE TABLE @invoice_items (invoice_id int,agreement_fee_id int)");
    $created[]='invoice_items';
    sql("INSERT INTO @families VALUES (1,'F2','1288','Test family','Dad','Mom','079111','077222')");
    sql("INSERT INTO @agreements(id,payer_type,payer_id,status,academic_year_id,agreement_number) VALUES
        (1,'family','F2','completed',1,'AGR1'),(2,'family','1288','completed',1,'AGR2'),
        (3,'family','F3','completed',1,'AGR3'),(4,'family','F4','cancelled',1,'AGR4'),
        (5,'family','F5','completed',2,'AGR5')");
    sql("UPDATE @invoices SET agreement_id=1 WHERE id=2");
    sql("INSERT INTO @invoices(id,family_uid,total,status,academic_year_id) VALUES(3,'F2',150,'issued',1),(4,'F2',500,'issued',1)");
    sql("INSERT INTO @agreement_fees VALUES(1,3,2),(2,3,2)");
    sql("INSERT INTO @invoice_items VALUES(3,1),(3,2)");
    sql("INSERT INTO @invoice_adjustments(id,invoice_id,type,amount,status) VALUES(1,3,'credit',50,'issued')");
    sql("INSERT INTO @payments(id,invoice_id,amount,status,posting_year_id) VALUES(5,3,100,'reversed',1),(6,3,-100,'posted',1),(7,4,500,'posted',1)");
    $collection=Reports::family_collection(1);
    check(count($collection['rows'])===2 && $collection['billed']===100000 && $collection['paid']===30000,'family collection excludes extras and deduplicates fee links');
    $row=$collection['rows'][0];
    check(count($row['contracts'])===2 && $row['rate']===30.0 && $row['father']==='079111' && $row['mother']==='077222','one family with both phones and weighted rate');
    check(count(Reports::family_collection(1,'077222','partial')['rows'])===1 && $collection['rows'][1]['rate']===null,'mother phone search and unbilled contract');
    foreach (['payment-policy','payment-method-details','payment-correction'] as $class) require dirname(__DIR__)."/includes/class-reg-$class.php";
    sql("ALTER TABLE @billing_audit MODIFY id int AUTO_INCREMENT, ADD entity_type varchar(30), ADD action varchar(60), ADD actor_id int, ADD created_at datetime, ADD before_state text, ADD after_state text");
    sql("ALTER TABLE @payments ADD oracle_receipt_id varchar(30), ADD oracle_sync_status varchar(30) DEFAULT 'not_required', ADD external_reference varchar(30)");
    sql("ALTER TABLE @cash_bank_movements ADD cash_session_id int, ADD movement_type varchar(30) DEFAULT 'receipt'");
    sql("ALTER TABLE @cash_sessions ADD account_id int, ADD cashier_id int, ADD session_date date, ADD opening_balance decimal(12,2), ADD cash_in_total decimal(12,2), ADD cash_out_total decimal(12,2), ADD expected_closing_balance decimal(12,2)");
    sql("ALTER TABLE @financial_accounts ADD is_active int DEFAULT 1");
    sql("UPDATE @financial_accounts SET type='cash' WHERE id=1");
    sql("INSERT INTO @financial_accounts(id,currency,type,posting_year_id) VALUES(2,'JOD','electronic',1)");
    sql("CREATE TABLE @epayment_details(id int AUTO_INCREMENT PRIMARY KEY,payment_id int,provider varchar(30),transaction_id varchar(30) UNIQUE,gateway_reference varchar(30),gross_amount decimal(12,2),fee_amount decimal(12,2),net_amount decimal(12,2),status varchar(30),confirmed_at datetime,raw_payload text) ENGINE=InnoDB");
    $created[]='epayment_details';
    sql("INSERT INTO @cash_sessions(id,account_id,status,posting_year_id,cashier_id,session_date,opening_balance,cash_in_total) VALUES(2,1,'closed',1,1,'2027-09-01',50,300)");
    sql("UPDATE @payments SET method='cash',received_by=1,cash_session_id=2 WHERE id=3");
    sql("UPDATE @cash_bank_movements SET cash_session_id=2 WHERE id=3");
    $change=fn()=>Olama_Reg_Payment_Correction::change(3,'cash',2,'REF1','entry correction');
    check(is_wp_error($change()),'closed session blocks correction');
    sql("UPDATE @cash_sessions SET status='open' WHERE id=2");
    check(is_wp_error($change()),'no unilateral cash correction even for an administrator');
    sql("INSERT INTO @financial_accounts(id,currency,type,posting_year_id) VALUES(3,'JOD','bank',1)");
    sql("CREATE TABLE @bank_transfer_details(id int AUTO_INCREMENT PRIMARY KEY,payment_id int,bank_account_id int,transfer_reference varchar(40),transfer_date date,sender_name varchar(40),attachment_id int,status varchar(20),confirmed_by int,confirmed_at datetime,notes text)");
    $created[]='bank_transfer_details';
    sql("UPDATE @payments SET method='bank_transfer',account_id=3,cash_session_id=NULL WHERE id=3");
    sql("UPDATE @cash_bank_movements SET account_id=3,cash_session_id=NULL WHERE id=3");
    sql("UPDATE @cash_sessions SET expected_closing_balance=50 WHERE id=2");
    $change=fn()=>Olama_Reg_Payment_Correction::change(3,'bank_transfer',2,'REF1','entry correction');
    $denied='olama_correct_payment_method';
    check(is_wp_error($change()),'payment management alone cannot correct methods');
    unset($denied);
    check(is_wp_error(Olama_Reg_Payment_Correction::change(3,'bank_transfer',2,' reversal-99','test')),'reserved correction reference');
    sql("INSERT INTO @epayment_details(payment_id,transaction_id) VALUES(99,'REF1')");
    $wpdb->suppress_errors(true);
    $failed=$change();
    $wpdb->suppress_errors(false);
    check(is_wp_error($failed) && $wpdb->get_var("SELECT method FROM {$prefix}payments WHERE id=3")==='bank_transfer'
        && $wpdb->get_var("SELECT account_id FROM {$prefix}cash_bank_movements WHERE id=3")==3
        && !$wpdb->get_var("SELECT COUNT(*) FROM {$prefix}billing_audit"),'detail write failure rolls back receipt movement and audit');
    sql("DELETE FROM @epayment_details WHERE payment_id=99");
    $result=$change();
    check($result===true,is_wp_error($result)?$result->get_error_message():'bank to online');
    check($wpdb->get_var("SELECT expected_closing_balance FROM {$prefix}cash_sessions WHERE id=2")==50
        && $wpdb->get_var("SELECT account_id FROM {$prefix}cash_bank_movements WHERE id=3 AND cash_session_id IS NULL")==2
        && $wpdb->get_var("SELECT SUM(amount) FROM {$prefix}payment_allocations WHERE payment_id=3")==300
        && $wpdb->get_var("SELECT transaction_id FROM {$prefix}epayment_details WHERE payment_id=3")==='REF1'
        && $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}billing_audit WHERE action='payment_method_corrected'")==1,'session, account, detail, allocations, audit');
    check(is_wp_error($change()),'stale correction rejected');
    sql("UPDATE @payments SET oracle_receipt_id='O1' WHERE id=3");
    check(is_wp_error(Olama_Reg_Payment_Correction::change(3,'online',1,'','test')),'Oracle linked receipt locked');
    sql("UPDATE @payments SET oracle_receipt_id=NULL WHERE id=3");
    sql("UPDATE @cash_sessions SET session_no='CSH-2026-00001' WHERE id=2");
    check(is_wp_error(Olama_Reg_Payment_Correction::change(3,'online',1,'','test')),'held destination blocked');
    sql("UPDATE @cash_sessions SET session_no='CSH-2026-00002' WHERE id=2");
    check(Olama_Reg_Payment_Correction::change(3,'online',1,'','correct again')===true
        && $wpdb->get_var("SELECT expected_closing_balance FROM {$prefix}cash_sessions WHERE id=2")==350,'restore cash to original open session');
    require __DIR__.'/phase-one-cash.php';
    require __DIR__.'/phase-two-cash.php';
} finally {
    foreach ($created as $table) sql("DROP TABLE IF EXISTS @$table");
}
