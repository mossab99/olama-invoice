<?php
if (PHP_SAPI!=='cli'||defined('ABSPATH')) exit(1);
define('ABSPATH',__DIR__);
function __($s){return $s;}
function olama_users_register_module($data){$GLOBALS['registry']=$data;}
function get_role($key){return $GLOBALS['roles'][$key]??null;}
function get_users($args){return $GLOBALS['assigned']?[9]:[];}
function current_user_can($cap){return true;}
function get_current_user_id(){return 9;}
function is_wp_error($r){return false;}
function update_option($k,$v,...$args){$GLOBALS['options'][$k]=$v;return true;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function wp_json_encode($v){return json_encode($v);}
function current_time($v){return '2026-12-24 12:00:00';}
class Olama_Reg_Fiscal_Year {static function active(){return 1;}}
class Olama_Users_Registry {
    static function module_capabilities($name){
        $caps=[];
        array_walk_recursive($GLOBALS['registry'],static function($v,$k)use(&$caps){if($k==='capability')$caps[$v]=1;});
        return $caps;
    }
}
class Olama_Users_Roles {
    static function save_plugin_capabilities($key,$name,$submitted){
        $r=get_role($key);
        $r->capabilities=array_diff_key($r->capabilities,Olama_Users_Registry::module_capabilities($name))+array_fill_keys($submitted,true);
        return ['granted'=>$submitted];
    }
}
$wpdb=new class {
    public $prefix='test_',$audit=[];
    function query($q){return 1;}
    function get_var($q){return 1;}
    function insert($table,$row){$this->audit[]=$row;return 1;}
};
require dirname(__DIR__).'/includes/class-reg-access.php';
Olama_Reg_Access::register_with_olama_users();
require dirname(__DIR__).'/includes/class-reg-finance-roles.php';
$roles=['accountant'=>(object)['capabilities'=>['read'=>true,'olama_access_registration'=>true,'olama_manage_registration_fees'=>true,'olama_reverse_payments'=>true]],'manager'=>(object)['capabilities'=>['read'=>true]]];
$run=fn($mode)=>Olama_Reg_Finance_Roles::run('accountant','manager',$mode);
$assigned=false;
try {$run('apply');throw new Exception('manager check');} catch(RuntimeException $error){if ($error->getMessage()!=='Assign a finance manager first') throw $error;}
$assigned=true;
$before=serialize($roles);
$plan=$run('preview');
if ($before!==serialize($roles)||!empty($wpdb->audit)) throw new Exception('preview wrote');
$run('apply');
if (isset($roles['accountant']->capabilities['olama_reverse_payments'])||empty($roles['manager']->capabilities['olama_close_financial_year'])||empty($roles['accountant']->capabilities['olama_manage_registration_fees'])||empty($roles['accountant']->capabilities['olama_confirm_bank_payments']))throw new Exception('wrong matrix');
$run('rollback');
if ($before!==serialize($roles)||count($wpdb->audit)!==2) throw new Exception('rollback');
echo "PASS assigned manager, preview, merged grants, audit and rollback\n";
