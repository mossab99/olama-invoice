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

foreach (['2.2.3','2.3.0','2.4.0','2.5.0','2.6.0','2.7.0','2.8.0','2.9.0','2.10.0'] as $version) {
    $zip=new ZipArchive;
    $path=dirname($argv[1])."/olama-invoice-$version.zip";
    if($zip->open($path)!==true || !$zip->extractTo(WP_PLUGIN_DIR)) throw new Exception('package '.$version);
    $zip->close();
    $job=proc_open([PHP_BINARY,__DIR__.'/upgrade-step.php',WP_CONTENT_DIR,$prefix,$version],[], $pipes);
    if(proc_close($job)!==0) throw new Exception('install '.$version);
}
