from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
php=r'''
define('ABSPATH', __DIR__);
function esc_html($s){return htmlspecialchars($s);}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function esc_html_e($s){echo esc_html($s);}
function esc_attr_e($s){echo esc_html($s);}
function __($s){return $s;}
function get_option($key,$default){return $default;}
function admin_url($s){return $s;}
function add_query_arg($args,$url){return $url.'&'.http_build_query($args);}
require 'includes/class-reg-status-labels.php';
$is_hub=true;
foreach([1,2] as $id) $invoices[]=(object)['id'=>$id,'invoice_number'=>'INV-2099-0000'.$id,'family_uid'=>'TEST','oracle_family_id'=>'TEST','father_first_name'=>'عائلة اختبار الواجهة','father_family_name'=>'التجريبية','covered_children_names'=>['طالب تجريبي'],'agreement_id'=>$id===2?7:null,'agreement_number'=>'AGR-00007','fee_template_name'=>'رسوم خدمة تعليمية تجريبية','fee_subject_type'=>'service','issue_date'=>'2099-01-01','total'=>1500,'discount'=>10,'amount_paid'=>$id===2?500:0,'balance'=>$id===2?1000:1500,'status'=>$id===2?'partial':'issued'];
require 'admin/views/partial-invoices-table.php';
'''
html=subprocess.check_output(['php'],cwd=root,input=('<?php '+php).encode()).decode()
with sync_playwright() as pw:
    browser=pw.chromium.launch(channel='chrome',headless=True)
    page=browser.new_page()
    page.set_content('<body dir="rtl" class="wp-admin"><main id="wpbody"><div class="wrap olama-reg-wrap"><div id="os-hub-tile-panel-invoices">'+html+'</div></div></main>')
    for name in ['olama-reg','os-hub','finance']:
        page.add_style_tag(path=root/'assets/css'/(name+'.css'))
    page.add_style_tag(content='#os-hub-tile-panel-invoices{display:block!important;width:100%} .wrap{max-width:100%;margin:0!important;padding:0!important}')
    for w,inner in [(1366,918),(768,660),(390,310)]:
        page.set_viewport_size({'width':w,'height':900})
        page.locator('main').evaluate('(e,w)=>e.style.width=w+"px"',inner)
        overflow=page.locator('#os-hub-tile-panel-invoices, #os-hub-tile-panel-invoices *').evaluate_all('els=>els.filter(e=>e.clientWidth && e.scrollWidth>e.clientWidth+2).map(e=>e.className)')
        assert not overflow,(w,overflow)
        assert page.locator('.os-hub-pay-invoice-btn').count()==2
        assert page.locator('.olama-reg-cancel-invoice-btn').count()==1
        assert page.locator('a[target="_blank"]').count()==2
        assert page.locator('.olama-reg-view-invoice-btn').count()==2
        assert "1,000.00" in page.locator("main").inner_text()
        print('PASS',w)
    browser.close()
