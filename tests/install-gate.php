<?php
// Boot the WordPress distribution directly, without wp-config.php or the site's content.
if (PHP_SAPI!=='cli'||defined('ABSPATH')||!getenv('OLAMA_TEST_PORT')||empty($argv[1])) exit(1);
define('ABSPATH',dirname(__DIR__,4).'/');
define('DB_HOST','127.0.0.1:'.(int)getenv('OLAMA_TEST_PORT'));
define('DB_NAME','olama_audit_test');
define('DB_USER',getenv('OLAMA_TEST_USER')?:'root');
define('DB_PASSWORD',getenv('OLAMA_TEST_PASSWORD')?:'');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_INSTALLING',true);
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('WP_DEBUG',true);
define('WP_DEBUG_DISPLAY',true);
define('WP_CONTENT_DIR',sys_get_temp_dir().'/olama-gate-'.bin2hex(random_bytes(6)));
define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');
define('WP_ADMIN',true);
mkdir(WP_PLUGIN_DIR,0700,true);
mkdir(WP_CONTENT_DIR.'/themes',0700,true);
$table_prefix='gate_'.bin2hex(random_bytes(6)).'_';
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
$_SERVER['REQUEST_URI']='/';
$_SERVER['SERVER_NAME']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
if ($wpdb->get_var('SELECT DATABASE()')!==DB_NAME) throw new Exception('wrong database');
$prefix=$wpdb->prefix;
if (!preg_match('/^gate_[a-f0-9]{12}_$/D',$prefix)) throw new Exception('wrong prefix');
register_shutdown_function(static function()use($wpdb,$prefix){
    foreach ($wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($prefix).'%')) as $t) {
        if (str_starts_with($t,$prefix)&&preg_match('/^\w+$/D',$t)) $wpdb->query("DROP TABLE IF EXISTS $t");
    }
});
make_db_current_silent();
populate_options();
$wpdb->query("CREATE TABLE {$prefix}olama_academic_years (id int PRIMARY KEY,code varchar(30),year_name varchar(30),start_date date,end_date date,is_active int,lifecycle_status varchar(20))");
$zip=new ZipArchive;
if ($zip->open($argv[1])!==true || !$zip->extractTo(WP_PLUGIN_DIR)) throw new Exception('zip');
$plugin=WP_PLUGIN_DIR.'/olama-invoice/';
require $plugin.'olama-registration.php';
require_once $plugin.'includes/class-reg-activator.php';
require_once $plugin.'includes/class-reg-fiscal-year.php';
require_once $plugin.'includes/class-reg-reconciliation.php';
$wpdb->flush();
$GLOBALS['EZSQL_ERROR']=[];
Olama_Reg_Activator::activate();
require_once $plugin.'includes/class-reg-request.php';
Olama_Reg_Request::install();
require_once $plugin.'includes/class-reg-cash-bank-movement.php';
require_once $plugin.'includes/class-reg-finance.php';
Olama_Reg_Finance::install();
if (!get_option('olama_custody_schema_v1')) throw new Exception('custody schema');
Olama_Reg_Fiscal_Year::install();
foreach ($GLOBALS['EZSQL_ERROR'] as $error) {
    // dbDelta probes a missing table with DESCRIBE before creating it.
    if (preg_match('/^DESCRIBE (gate_[a-f0-9]{12}_olama_\w+);$/D',$error['query'],$m)
        && str_contains($error['error_str'],"doesn't exist")
        && $wpdb->get_var("DESCRIBE {$m[1]}")) continue;
    throw new Exception(json_encode($error));
}
if (!get_option('olama_invoice_fiscal_schema_v1')||!get_option('olama_invoice_closer_schema')) throw new Exception('fresh install failed');
$wpdb->query("INSERT INTO {$prefix}olama_invoices(invoice_number,family_uid,status,total,balance) VALUES('TEST-1','SYNTH','issued',125,125)");
$old=Olama_Reg_Reconciliation::snapshot();
if ($old['totals']['outstanding']!==12500) throw new Exception('missing fixture');
update_option('olama_reg_version','2.2.1');
update_option('olama_registration_db_version','3.1.0');
$wpdb->query("ALTER TABLE {$prefix}olama_cash_sessions DROP COLUMN closed_by");
delete_option('olama_invoice_closer_schema');
Olama_Reg_Activator::activate();
Olama_Reg_Activator::activate();
if (!get_option('olama_invoice_closer_schema')||Olama_Reg_Reconciliation::compare($old,Olama_Reg_Reconciliation::snapshot())) throw new Exception('upgrade mismatch');
echo "PASS extracted ZIP, WordPress fresh activation, repeat activation and financial comparison\n";

require_once dirname(__DIR__,2).'/olama-users/includes/class-olama-users-roles.php';
require_once dirname(__DIR__,2).'/olama-users/includes/class-olama-users-registry.php';
function olama_users_register_module(array $definition){return Olama_Users_Registry::register($definition);}
require_once $plugin.'includes/class-reg-access.php';
require_once $plugin.'includes/class-reg-finance-roles.php';
Olama_Reg_Access::register_with_olama_users();
update_option(Olama_Users_Roles::APPROVED_OPTION,['olama_accountant','olama_finance_manager']);
add_role('administrator','Test operator',['read'=>true,'manage_options'=>true]);
add_role('olama_accountant','Test accountant',['read'=>true,'olama_access_registration'=>true,'olama_reverse_payments'=>true,'olama_manage_registration_fees'=>true]);
add_role('olama_finance_manager','Test manager',['read'=>true]);
foreach (['administrator','olama_finance_manager'] as $role) {
    $uid=wp_insert_user(['user_login'=>$role,'user_pass'=>wp_generate_password(),'role'=>$role]);
    if (is_wp_error($uid)) throw new Exception($uid->get_error_message());
    if ($role==='administrator') wp_set_current_user($uid);
}
$wpdb->query("CREATE TABLE {$prefix}olama_core_academic_context (id int,academic_year_id int,semester_id int)");
$wpdb->query("INSERT INTO {$prefix}olama_core_academic_context VALUES (1,1,1)");
$wpdb->query("INSERT INTO {$prefix}olama_academic_years VALUES(1,'2026-2027','2026-2027','2026-09-01','2027-08-31',1,'open')");
$run=fn($mode)=>Olama_Reg_Finance_Roles::run('olama_accountant','olama_finance_manager',$mode);
$plan=$run('preview');
$run('apply');
if (get_role('olama_accountant')->has_cap('olama_reverse_payments') || !get_role('olama_finance_manager')->has_cap('olama_close_financial_year')) throw new Exception('matrix');
$run('rollback');
if ($run('preview')['before']!=$plan['before']) throw new Exception('rollback');
echo "PASS actual Olama Users registry and role round trip\n";

class Olama_Reg_Academic_Year_Context {
    static function current(){return (object)['year_name'=>'NEXT'];}
    static function core_study_year($id){return '2026-2027';}
    static function assert_writable($id){return true;}
}
class Olama_Reg_Core_Gateway {
    static function family($ref){return (object)['family_uid'=>'FTEST','oracle_family_id'=>'TEST','display_name'=>'Synthetic'];}
    static function student($ref){return (object)['family_uid'=>'OTHER','student_uid'=>$ref];}
}
foreach (['billing-invoice','billing-payment','payment-policy','payment-method-details','cash-session','custody'] as $file) require_once $plugin."includes/class-reg-$file.php";
wp_get_current_user()->add_cap('olama_record_payments');
$service=['family_uid'=>'FTEST','issue_date'=>'2026-09-01','due_date'=>'2026-10-01','academic_year_id'=>1,'status'=>'issued','items'=>[['description'=>'service','quantity'=>1,'unit_price'=>12]]];
$_POST['finance_request_id']=wp_generate_uuid4();
$baseline=Olama_Reg_Reconciliation::snapshot();
$bad=$service;
$bad['items'][0]['student_uid']='WRONG';
if (!is_wp_error(Olama_Reg_Billing_Invoice::create($bad))) throw new Exception('foreign student');
$result=Olama_Reg_Finance::collectService($service,['method'=>'online','payment_date'=>'2026-09-01']);
if (!is_wp_error($result) || Olama_Reg_Reconciliation::compare($baseline,Olama_Reg_Reconciliation::snapshot())) throw new Exception('orphan invoice');
$ok=Olama_Reg_Billing_Invoice::create($service);
if(is_wp_error($ok)) throw new Exception($ok->get_error_message());
echo "PASS service creation, foreign student denial and receipt failure rollback\n";

require_once $plugin.'includes/class-reg-cheque-book.php';
require_once $plugin.'includes/class-reg-receipt-statement.php';
Olama_Reg_Cheque_Book::install();
foreach (['olama_manage_cheques','olama_reverse_payments'] as $cap) wp_get_current_user()->add_cap($cap);
$p=$prefix.'olama_';
$wpdb->insert($p.'financial_accounts',['account_name'=>'Bank','type'=>'bank','currency'=>'JOD','account_code'=>'TEST-BANK','is_active'=>1,'opening_balance'=>0,'posting_year_id'=>1]);
$bank=$wpdb->insert_id;
$cheque=['invoice_id'=>$ok,'reference'=>'CHK-TEST','bank_name'=>'Test','cheque_due'=>'2026-09-05','payment_date'=>'2026-09-02','amount'=>'10.00'];
function gate_request(){$_POST['finance_request_id']=wp_generate_uuid4();}
function must_pass($v,$label){if(is_wp_error($v)||!$v)throw new Exception($label.' '.(is_wp_error($v)?$v->get_error_message():''));return $v;}
gate_request();
must_pass(is_wp_error(Olama_Reg_Cheque_Book::receive($cheque+['account_id'=>$bank])),'premature bank');
gate_request();
$cid=must_pass(Olama_Reg_Cheque_Book::receive($cheque),'receive');
$act=static function($state,$date,$bank=0)use($cid){gate_request();return Olama_Reg_Cheque_Book::transition($cid,$state,$date,$bank,'test');};
must_pass(is_wp_error($act('cleared','2026-09-05')),'no skipping deposit');
must_pass($act('deposited','2026-09-04',$bank),'deposit');
must_pass(Olama_Reg_Billing_Invoice::get_invoice($ok)->balance==12 && Olama_Reg_Cash_Bank_Movement::get_account_balance($bank)==0,'no early credit');
must_pass($act('cleared','2026-09-06'),'clear');
must_pass(Olama_Reg_Billing_Invoice::get_invoice($ok)->balance==2 && Olama_Reg_Cash_Bank_Movement::get_account_balance($bank)==10,'credit once');
must_pass(is_wp_error($act('cleared','2026-09-07')),'duplicate clear');
must_pass($act('returned',current_time('Y-m-d')),'return');
must_pass(Olama_Reg_Billing_Invoice::get_invoice($ok)->balance==12 && Olama_Reg_Cash_Bank_Movement::get_account_balance($bank)==0,'restore balances');
echo "PASS cheque receipt, deposit, clearance and return balances\n";

foreach (['cancelled','bounced'] as $terminal) {
    gate_request();
    $new=must_pass(Olama_Reg_Cheque_Book::receive(['reference'=>$terminal]+$cheque),'new');
    gate_request();
    must_pass(Olama_Reg_Cheque_Book::transition($new,$terminal,'2026-09-04',0,'reason'),'terminal');
    gate_request();
    must_pass(is_wp_error(Olama_Reg_Cheque_Book::transition($new,'deposited','2026-09-05',$bank)),'terminal lock');
}
gate_request();
$new=must_pass(Olama_Reg_Cheque_Book::receive(['reference'=>'NEXT']+$cheque),'cross period cheque');
gate_request();
must_pass(Olama_Reg_Cheque_Book::transition($new,'deposited','2026-09-05',$bank),'deposit prior');
must_pass(!$wpdb->get_var("SELECT COUNT(*) FROM {$p}payments WHERE status IN ('pending_review','draft')"),'no closing blocker');
$wpdb->query("UPDATE {$p}academic_years SET is_active=0,lifecycle_status='closed',end_date='2026-09-30'");
$wpdb->query("INSERT INTO {$p}academic_years VALUES(2,'NEXT','NEXT','2026-10-01','2027-08-31',1,'open')");
$wpdb->query("UPDATE {$p}core_academic_context SET academic_year_id=2");
gate_request();
must_pass(Olama_Reg_Cheque_Book::transition($new,'cleared','2026-10-03'),'clear later');
must_pass($wpdb->get_var("SELECT posting_year_id FROM {$p}payments WHERE reference='NEXT'")==2,'year of clearance');
echo "PASS cancellation, bounce, terminal locks and next-year clearance\n";

$legacyId=$wpdb->get_var("SELECT id FROM {$p}cheques WHERE check_no='NEXT'");
must_pass(is_wp_error(Olama_Reg_Payment_Method_Details::transition_cheque((int)$legacyId,'deposit')),'legacy command cannot rewrite new cheque');
echo "PASS legacy command blocked for cleared cheque\n";

require_once $plugin.'includes/class-reg-payment-correction.php';
foreach (['olama_correct_payment_method','olama_approve_payment_correction','olama_review_cash_session'] as $cap) wp_get_current_user()->add_cap($cap);
$operator=get_current_user_id();
must_pass($wpdb->insert($p.'financial_accounts',['account_name'=>'Drawer','type'=>'cash','currency'=>'JOD','account_code'=>'DRAWER','is_active'=>1,'opening_balance'=>0,'posting_year_id'=>2]),'drawer');
$drawer=$wpdb->insert_id;
must_pass($wpdb->insert($p.'cash_owners',['user_id'=>$operator,'account_id'=>$drawer]),'owner');
gate_request();
$sid=must_pass(Olama_Reg_Cash_Session::open(['account_id'=>$drawer,'opening_balance'=>'5.00','session_date'=>'2026-10-05']),'blind opening');
must_pass(Olama_Reg_Cash_Session::blind(),'admin cashier blind');
gate_request();
$pid=must_pass(Olama_Reg_Billing_Payment::record(['invoice_id'=>$ok,'payment_date'=>'2026-10-05','amount'=>1,'method'=>'cash']),'receipt');
gate_request();
class Olama_Reg_Family { static function get_family($uid){return (object)['family_uid'=>$uid,'family_name'=>'Test'];} }
$dto=Olama_Reg_Billing_Payment::generate_receipt_data($pid);
must_pass(!empty($dto['cash_session']) && !isset($dto['cash_session']->expected_closing_balance) && !isset($dto['account']->opening_balance),'safe receipt payload');
must_pass(Olama_Reg_Payment_Correction::request($pid,$bank,'NEWREF','mistake'),'cash request');
$ticket=$wpdb->get_var("SELECT MAX(id) FROM {$p}billing_audit WHERE action='cash_fix_requested'");
gate_request();
must_pass(is_wp_error(Olama_Reg_Payment_Correction::approve($ticket)),'self approval');
wp_set_current_user(get_user_by('login','olama_finance_manager')->ID);
wp_get_current_user()->add_cap('olama_approve_payment_correction');
$movement="UPDATE {$p}cash_bank_movements SET amount=%d WHERE source_type='payment' AND source_id=$pid";
$wpdb->query(sprintf($movement,2));
gate_request();
must_pass(is_wp_error(Olama_Reg_Payment_Correction::approve($ticket)),'changed movement');
$wpdb->query(sprintf($movement,1));
gate_request();
must_pass(Olama_Reg_Payment_Correction::approve($ticket),'independent approval');
gate_request();
must_pass(is_wp_error(Olama_Reg_Payment_Correction::approve($ticket)) && $wpdb->get_var("SELECT method FROM {$p}payments WHERE id=$pid")==='bank_transfer','single correction');
wp_set_current_user($operator);
gate_request();
$pieces=array_fill_keys(Olama_Reg_Cash_Session::VALUES,0);
must_pass(Olama_Reg_Cash_Session::close($sid,$pieces),'blind shortage');
must_pass(is_wp_error(Olama_Reg_Cash_Session::close($sid,$pieces)),'immutable count');
echo "PASS blind opening, shortage and cash correction with independent approval\n";

require_once $plugin.'includes/class-reg-collection.php';
Olama_Reg_Collection::install();
require_once $plugin.'admin/class-reg-ajax.php';
$hub=(new ReflectionClass(Olama_Reg_Ajax::class))->newInstanceWithoutConstructor();
$panel=(new ReflectionMethod($hub,'hub_tile_dues'))->invoke($hub,'FTEST','family',1);
must_pass($panel['meta']['remaining']==='1.00' && str_contains($panel['html'],'المستحقات'),'hub amount');
foreach (['olama_manage_registration_payments','olama_manage_registration_reports','olama_manage_registration_agreements'] as $cap) wp_get_current_user()->add_cap($cap);
ob_start();
include $plugin.'admin/views/page-home.php';
$home=ob_get_clean();
must_pass(str_contains($home,'سندات اليوم') && !str_contains($home,'جلسات تنتظر'),'home cashier scope');
echo "PASS hub due reconciliation and home scope\n";

require_once $plugin.'includes/class-reg-collection.php';
require __DIR__.'/collection.php';

if (!function_exists('olama_core')) { function olama_core(){return new class {
    function read_models(){return $this;}
    function table($name){global $wpdb;return $wpdb->prefix.'fixture_'.$name;}
};} }
require_once $plugin.'includes/class-reg-billing-reports.php';
require_once $plugin.'includes/class-reg-reports-desk.php';
$wpdb->query("CREATE TABLE {$prefix}fixture_families (id int,family_uid varchar(50),oracle_family_id varchar(50),sponsor_full_name varchar(50),father_name varchar(50),mother_name varchar(50))");
require __DIR__.'/reports.php';
require __DIR__.'/render.php';
