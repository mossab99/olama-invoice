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
function get_current_user_id() { return 1; }
function get_option($key, $default = false) { return $GLOBALS["options"][$key] ?? $default; }
function sanitize_key($s) { return $s; }
function sanitize_text_field($s) { return $s; }
function sanitize_textarea_field($s) { return $s; }
function current_time($fmt) { return $fmt==='mysql'?'2027-10-01 12:00:00':'2027-10-01'; }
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
function update_option($key,$value,...$args){$GLOBALS['options'][$key]=$value;}
function current_user_can($cap){return $GLOBALS['allowed'] ?? true;}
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
    sql("INSERT INTO @payments VALUES(2,1,1,200,'posted',1),(3,2,1,300,'posted',1)");
    sql("INSERT INTO @payment_allocations VALUES(2,2,200),(3,3,300)");
    sql("INSERT INTO @cash_bank_movements VALUES(2,1,2,'payment','in',200,'posted',1),(3,1,3,'payment','in',300,'posted',1)");
    sql("UPDATE @invoices SET total=1001 WHERE id=1");
    check(array_sum(FY::summary(1)['checks'])===1 && array_sum(FY::summary(2)['checks'])===1,'opening and closing drift detected');
    sql("UPDATE @invoices SET total=1000 WHERE id=1");
    $now=FY::summary(1);
    check(FY::summary(2)['closing']===200.0 && $now['opening']===200.0 && $now['closing']===600.0 && $now['prior_collections']===200.0,'prior debt collected once');
    check($now['accounts'][0]['opening']==850 && $now['accounts'][0]['closing']==1350,'cash carry forward');
    $wpdb->users=$prefix.'users';
    sql("ALTER TABLE @payments ADD payment_date date, ADD payment_no varchar(20), ADD received_by int, ADD cash_session_id int, ADD method varchar(20), ADD reversed_payment_id int");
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
} finally {
    foreach ($created as $table) sql("DROP TABLE IF EXISTS @$table");
}
