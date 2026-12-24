<?php
// Render the real registered menu without loading WordPress or touching a database.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(1);
define('ABSPATH',__DIR__);
define('OLAMA_REG_PATH',dirname(__DIR__).'/');
function add_action(...$args){}
function add_filter(...$args){}
function add_menu_page(...$args){}
function add_submenu_page($parent,$title,$name,$cap,$slug,...$args){
    $GLOBALS['submenu'][$parent][]=[$name,$cap,$slug];
}
function __($value){ return $value; }
function current_user_can($cap){return !$GLOBALS['limited'] || $cap==='olama_manage_registration_invoices';}
function wp_strip_all_tags($value){return strip_tags($value);}
function sanitize_key($value){return $value;}
function admin_url($value){return '/'.$value;}
function home_url($value){return $value;}
function wp_logout_url($value){return '/logout';}
function wp_get_current_user(){return (object)['display_name'=>'محاسب المدرسة'];}
function absint($n){return abs((int)$n);}
function esc_attr($s){return htmlspecialchars($s);}
function esc_html($s){return htmlspecialchars($s);}
function esc_url($s){return htmlspecialchars($s);}
function add_query_arg($args,$url){return $url.'&'.http_build_query($args);}
class Olama_Reg_Academic_Year_Context {
    static function current(){return (object)['year_name'=>'2026-2027'];}
}
require OLAMA_REG_PATH.'admin/class-reg-admin.php';
foreach ([false,true] as $limited) {
    $submenu=[];
    $admin=new Olama_Reg_Admin();
    $admin->register_menu();
    $registered=$submenu['olama-registration'];
    $submenu=[];
    foreach ($registered as [$label,$cap,$slug]) {
        $_GET=['page'=>$slug,'report_tab'=>'collection','year_id'=>7];
        ob_start();
        $admin->finance_navigation();
        $html=ob_get_clean();
        if ($limited && !current_user_can($cap)) {
            if ($html!=='') throw new Exception('Unexpected navigation on restricted page');
            continue;
        }
        if (!str_contains($html,'aria-current="page"')) throw new Exception($slug);
        if ($limited && (str_contains($html,'report_tab') || str_contains($html,'registration-settings'))) throw new Exception('Restricted link');
        if ($slug==='olama-registration-reports') {
            if (!str_contains($html,'registration-home')) throw new Exception('missing home');
            if (!str_contains($html,'قبض دفعة') || !str_contains($html,'العقود والفواتير')) throw new Exception('modern navigation missing');
            if (substr_count($html,'year_id=7')<12 || !str_contains($html,'report_tab=journal"')) throw new Exception('Year routing');
            if (in_array('--html',$argv,true)) echo $html;
        }
    }
}
if (!in_array('--html',$argv,true)) echo "PASS navigation, page access and year routing\n";
function olama_users_register_module($module){ $GLOBALS['module']=$module; }
require_once OLAMA_REG_PATH.'includes/class-reg-access.php';
Olama_Reg_Access::register_with_olama_users();
$registered=[];
array_walk_recursive($module,static function($v,$k) use (&$registered){ if ($k==='capability') $registered[]=$v; });
foreach (['olama_manage_financial_settings','olama_correct_payment_method','olama_approve_payment_correction'] as $cap) {
    if ($module['default_grant'] || !in_array($cap,$registered,true)) throw new Exception($cap);
}
echo "PASS dedicated capabilities registered without automatic role grants\n";

if (!in_array('olama_close_financial_year',$registered,true)) throw new Exception('missing close year capability');
