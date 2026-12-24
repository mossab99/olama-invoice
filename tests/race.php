<?php
// Boot the WordPress distribution directly, without wp-config.php or the site's content.
if (PHP_SAPI!=='cli'||defined('ABSPATH')||!getenv('OLAMA_TEST_PORT')||empty($argv[5])) exit(1);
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
foreach(['fiscal-year','request','cash-bank-movement','finance','receipt-statement','collection'] as $n) require_once $plugin."includes/class-reg-$n.php";
class Olama_Reg_Academic_Year_Context {
    static function core_study_year($id){return '2026-2027';}
    static function assert_writable($id){return true;}
}
class Olama_Reg_Core_Gateway {
    static function family($ref){return (object)['family_uid'=>'FTEST','oracle_family_id'=>'TEST','display_name'=>'Synthetic'];}
    static function student($ref){return (object)['family_uid'=>'OTHER','student_uid'=>$ref];}
}
foreach (['billing-invoice','billing-payment','payment-policy','payment-method-details','cash-session','custody'] as $file) require_once $plugin."includes/class-reg-$file.php";

wp_set_current_user((int)$argv[3]);
$_POST['finance_request_id']=wp_generate_uuid4();
file_put_contents(WP_CONTENT_DIR.'/ready'.$argv[3],'1');
$start=microtime(true);
while (!file_exists(WP_CONTENT_DIR.'/go')) { if (microtime(true)-$start>30) exit(3); usleep(15000); }
$result=Olama_Reg_Collection::post(['payer'=>'FTEST','dues'=>[$argv[4]],'method'=>'bank_transfer','account_id'=>(int)$argv[5],'reference'=>'RACE'.$argv[3],'amount'=>'6.00','payment_date'=>'2026-10-07']);
echo is_wp_error($result)?$result->get_error_message():'posted';
