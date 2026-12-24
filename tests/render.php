<?php
if (PHP_SAPI!=='cli' || DB_NAME!=='olama_audit_test') exit(1);
foreach (['status-labels','agreement-renderer','financial-account','billing-fees','settlement'] as $mod) require_once $plugin."includes/class-reg-$mod.php";
foreach (['olama_manage_financial_accounts','olama_manage_financial_settings','olama_manage_cheques','olama_reverse_payments','olama_manage_registration_families','olama_manage_registration_invoices'] as $cap) wp_get_current_user()->add_cap($cap);
$wpdb->query("ALTER TABLE {$prefix}fixture_families CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci");
$wpdb->query("CREATE TABLE {$prefix}fixture_students(id int,student_name varchar(80),student_uid varchar(50),oracle_student_id varchar(50),family_uid varchar(50),oracle_family_id varchar(50)) ".$wpdb->get_charset_collate());
$views=['home','payments','cash-sessions','payment-review','fee-templates','settings','financial-accounts','settlements','invoices','collect','html-agreements-list','dashboard/customer-hub'];
foreach(Olama_Reg_Reports_Desk::TITLES as $key=>$title) $views[]='desk_'.$key;
$_POST=[];
$folder=WP_CONTENT_DIR.'/ui';
mkdir($folder);
$render=static function($v)use($plugin,$folder) {
    global $wpdb;
    $_GET=['page'=>'olama-registration-payments','year_id'=>2,'uid'=>'FTEST'];
    if ($v==='collect') $_GET['family_uid']='FTEST';
    $active_tab=$v;
    $src=str_starts_with($v,'desk_')?'partial-desk':(in_array($v,['html-agreements-list','dashboard/customer-hub'])?$v:'page-'.$v);
    $pages=[];
    foreach(['','-payments','-invoices','-home','-agreements','-cash-sessions','-reports','-settings'] as $part) $pages['olama-registration'.$part]='صفحة';
    $page=$_GET['page'];
    ob_start();
    require $plugin.'admin/views/partial-navigation.php';
    require $plugin.'admin/views/'.$src.'.php';
    $html=ob_get_clean();
    must_pass(!str_contains($html,'Warning:') && !str_contains($html,'Fatal error') && !str_contains($html,'database error') && !str_contains($html,'Deprecated:'),'view '.$v.' '.substr(strip_tags($html),-240));
    file_put_contents($folder.'/'.basename($v).'.html',$html);
};
set_error_handler(static function($level,$message,$file,$line){
    if ($level===E_DEPRECATED) throw new ErrorException($message,0,$level,$file,$line);
    return false;
});
foreach($views as $v) $render($v);
restore_error_handler();
echo 'PASS PHP views '.count($views).' '.$folder."\n";
