from pathlib import Path
from playwright.sync_api import sync_playwright
import subprocess
root=Path(__file__).resolve().parents[1]
php='''<?php
define('ABSPATH',__DIR__);
function current_user_can($cap){return true;}
function current_time($f){return '2099-01-01';}
function absint($v){return abs((int)$v);}
function sanitize_text_field($v){return $v;}
function esc_attr($v){return htmlspecialchars($v);}
function esc_html($v){return esc_attr($v);}
function esc_url($v){return esc_attr($v);}
function admin_url($v){return $v;}
function checked($v){if($v) echo 'checked';}
function wp_nonce_field($v){}
class Olama_Reg_Fiscal_Year{static function active(){return 1;}static function collectible(){return true;}}
class Olama_Reg_Request{static function field(){}}
class Olama_Reg_Core_Gateway{static function family($v){return (object)['family_uid'=>'TEST','display_name'=>'عائلة تجريبية'];}}
$wpdb=new class{
 public $prefix='test_';
 function prepare($s,$v){return $s;}
 function get_results($sql){
 if(str_contains($sql,'financial_accounts')) return [(object)['id'=>4,'account_name'=>'بنك','type'=>'bank']];
 return array_map(fn($id)=>(object)['day'=>$id===1?'2098-12-30':'2099-01-05','id'=>1,'due_id'=>$id,'invoice_number'=>'INV-2098-01000','academic_year_id'=>1,'amount'=>'43.75'],range(1,5));
 }
};
$_GET=['family_uid'=>'TEST'];
require 'admin/views/page-collect.php';
'''
html=subprocess.check_output(['php'],cwd=root,input=php.encode()).decode()
with sync_playwright() as pw:
    browser=pw.chromium.launch(channel='chrome',headless=True)
    page=browser.new_page()
    page.set_default_timeout(2500)
    errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    for width,room in [(1366,1170),(768,708),(390,350)]:
        page.set_viewport_size({'width':width,'height':950})
        page.set_content('<body class="wp-admin"><main id="wpbody" style="width:'+str(room)+'px">'+html+'</main>')
        for name in ['finance','olama-reg']:
            page.add_style_tag(path=root/'assets/css'/(name+'.css'))
        field=lambda key:page.locator('[name="'+key+'"]')
        assert field('amount').input_value()=='43.75'
        for m in ['cash','online','cheque','bank_transfer']:
            page.locator('[name=method][value='+m+'] + span').click()
            assert field('reference').is_visible()==(m!='cash')
            assert field('bank_name').is_visible()==(m=='cheque')
            assert field('account_id').is_visible()==(m in ['bank_transfer','online'])
            assert page.locator('#of-collect').evaluate('e=>e.scrollWidth<=e.clientWidth+1')
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
        field('account_id').select_option('4')
        page.locator('[data-value]').nth(1).check()
        assert field('account_id').input_value()=='4' and field('amount').input_value()=='87.50'
        field('standalone').check()
        assert field('service_name').is_visible() and field('amount').input_value()==''
        assert not errors,errors
        print('PASS',width)
    browser.close()
