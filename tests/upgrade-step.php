<?php
// Boot the WordPress distribution directly, without wp-config.php or the site's content.
if (PHP_SAPI!=='cli'||defined('ABSPATH')||!getenv('OLAMA_TEST_PORT')||empty($argv[3])) exit(1);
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
define('WP_CONTENT_DIR',$argv[1]);
define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');
define('WP_ADMIN',true);


$table_prefix=$argv[2];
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

if (!preg_match('/olama-gate-[a-f0-9]{12}$/D',WP_CONTENT_DIR)) exit(2);
$plugin=WP_PLUGIN_DIR.'/olama-invoice/';
require $plugin.'olama-registration.php';

if (OLAMA_REG_VERSION!==$argv[3]) throw new Exception('version');
foreach(['activator','fiscal-year','request','cash-bank-movement','reconciliation','finance','cheque-book','collection'] as $n) {
    $file=$plugin."includes/class-reg-$n.php";
    if(is_file($file)) require_once $file;
}
$prior=$argv[3]==='2.2.3'?null:Olama_Reg_Reconciliation::snapshot();
Olama_Reg_Activator::activate();
foreach(['Olama_Reg_Request','Olama_Reg_Fiscal_Year','Olama_Reg_Finance','Olama_Reg_Cheque_Book','Olama_Reg_Collection'] as $class)
    if (method_exists($class,'install')) $class::install();
if (!$prior) {
    if (!$wpdb->query("INSERT INTO {$prefix}olama_invoices(invoice_number,family_uid,status,total,balance) VALUES('CHAIN','TEST','issued',125,125)")) throw new Exception('seed');
} elseif(Olama_Reg_Reconciliation::compare($prior,Olama_Reg_Reconciliation::snapshot())) throw new Exception('changed ledger');
echo 'PASS install '.OLAMA_REG_VERSION."\n";
