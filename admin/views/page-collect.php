<?php
defined('ABSPATH') || exit;
global $wpdb;
if (!current_user_can('olama_record_payments')) wp_die('غير مصرح');
$p=$wpdb->prefix.'olama_';
$today=current_time('Y-m-d');
$year=Olama_Reg_Fiscal_Year::active();
$invoice=absint($_GET['invoice']??0);
$file=trim(sanitize_text_field($_GET['family_uid']??''));
$client=trim(sanitize_text_field($_GET['customer_uid']??''));
if ($invoice) {
    $row=$wpdb->get_row("SELECT i.family_uid,c.customer_uid FROM {$p}invoices i LEFT JOIN {$p}customers c ON c.id=i.ext_customer_id WHERE i.id=$invoice");
    $file=$row->family_uid??'';
    $client=$row->customer_uid??'';
}
$ext=0;
$uid='';
$name='';
if ($client!=='') {
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}customers WHERE customer_uid=%s AND is_active=1",$client));
    if ($row) { $ext=(int)$row->id; $name=$row->customer_name; $uid=$client; }
} elseif ($file!=='') {
    $family=Olama_Reg_Core_Gateway::family($file);
    if ($family) { $uid=$family->family_uid; $name=$family->display_name; }
}
?>
<div class="wrap of-payment" dir="rtl">
<h1>قبض دفعة <?= esc_html($name) ?> <bdi dir="ltr"><?= esc_html($uid) ?></bdi></h1>
<details <?= !$uid?'open':'' ?>><summary><?= $uid?'تغيير العميل':'اختيار العميل' ?></summary>
<form class="of-filter" method="get"><input type="hidden" name="page" value="olama-registration-payments"><input type="hidden" name="collect" value="1">
<label>رقم ملف العائلة <input name="family_uid"></label> أو <label>رمز العميل الخارجي <input name="customer_uid"></label><button class="button">عرض المستحقات</button>
<a href="<?= esc_url(admin_url('admin.php?page=olama-registration')) ?>">البحث عن عميل</a></form></details>
<?php
if (!$uid) { echo '<p>اختر ملفاً صالحاً للمتابعة.</p></div>'; return; }
if (isset($_POST['of_collect'])) {
    check_admin_referer('collect_'.$uid.'_'.$ext);
    $data=['payer'=>$uid,'external'=>$ext,'dues'=>(array)($_POST['dues']??[]),'amount'=>sanitize_text_field($_POST['amount']??''),'method'=>sanitize_key($_POST['method']??''),'payment_date'=>sanitize_text_field($_POST['payment_date']??''),'reference'=>sanitize_text_field($_POST['reference']??''),'account_id'=>absint($_POST['account_id']??0),'cheque_due'=>sanitize_text_field($_POST['cheque_due']??''),'bank_name'=>sanitize_text_field($_POST['bank_name']??''),'notes'=>sanitize_textarea_field($_POST['notes']??'')];
    if (in_array($data['method'],['cash','cheque'],true)) $data['account_id']=0;
    if (!empty($_POST['standalone'])) {
        $desc=trim(sanitize_text_field($_POST['service_name']??''));
        if (!$desc || !in_array($data['method'],['cash','online','bank_transfer','cheque'],true) || (float)$data['amount']<=0) wp_die('تحقق من الخدمة والمبلغ.');
        $result=Olama_Reg_Finance::collectService(['family_uid'=>$uid,'ext_customer_id'=>$ext,'academic_year_id'=>$year,'issue_date'=>$data['payment_date'],'due_date'=>sanitize_text_field($_POST['due_date']??''),'status'=>'issued','items'=>[['description'=>$desc,'quantity'=>1,'unit_price'=>$data['amount']]]],$data);
    } else $result=Olama_Reg_Collection::post($data);
    if (is_wp_error($result)) echo '<p class="of-issue">'.esc_html($result->get_error_message()).'</p>';
    else {
        echo '<p class="of-ok">'.(isset($result['cheque_id'])?'تم تسجيل الشيك بانتظار التحصيل.':'تم تسجيل الدفعة.').'</p>';
        if (isset($result['payment_id'])) echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=olama-registration-payments&action=print_receipt&id='.(int)$result['payment_id'])).'">عرض السند</a>';
        echo '</div>';
        return;
    }
}
$scope=$ext?"i.ext_customer_id=$ext":$wpdb->prepare("i.family_uid=%s AND COALESCE(i.ext_customer_id,0)=0",$uid);
$dues=$wpdb->get_results("SELECT i.id,i.invoice_number,i.academic_year_id,COALESCE(d.id,0) due_id,COALESCE(d.due_date,i.due_date) day,IF(d.id IS NULL,i.balance,d.amount_due-d.amount_paid) amount FROM {$p}invoices i LEFT JOIN {$p}invoice_installments d ON d.invoice_id=i.id WHERE $scope AND i.status IN ('issued','overdue','partial') AND i.balance>0 HAVING amount>0 ORDER BY day IS NULL,day,i.id,due_id");
?>
<form method="post" id="of-collect" class="of-grid">
<div class="of-card"><?php wp_nonce_field('collect_'.$uid.'_'.$ext); Olama_Reg_Request::field(); ?>
<input type="hidden" name="of_collect" value="1">
<h2>المستحقات</h2>
<?php $visible=0; foreach ($dues as $r):
if (!Olama_Reg_Fiscal_Year::collectible((int)$r->academic_year_id,$year)) continue;
$visible++;
$late=$r->day && $r->day<$today; ?>
<label class="of-due">
<input type="checkbox" name="dues[]" value="<?= (int)$r->id.':'.(int)$r->due_id ?>" data-value="<?= esc_attr($r->amount) ?>" <?php checked($invoice?$invoice==$r->id:$late); ?>>
<span><bdi dir="ltr"><?= esc_html($r->invoice_number) ?></bdi>
<small>الاستحقاق <bdi dir="ltr"><?= esc_html($r->day?:'غير محدد') ?></bdi>
<?= $late?'<span class="of-issue">متأخر</span>':'' ?></small></span>
<strong><bdi dir="ltr"><?= number_format($r->amount,2) ?></bdi> د.أ</strong>
</label>
<?php endforeach; if (!$visible) echo '<p class="of-empty">لا توجد مستحقات متاحة للقبض.</p>'; ?>
<label class="of-service"><input type="checkbox" name="standalone" value="1" <?php checked(!empty($_GET['service'])); ?>>خدمة مستقلة بفاتورة جديدة</label>
<div class="of-fields">
<label>اسم الخدمة <input name="service_name"></label>
<label>استحقاق الخدمة <input type="date" name="due_date" value="<?= esc_attr($today) ?>"></label>
</div>
<h2>طريقة الدفع</h2>
<div class="of-methods">
<?php foreach(['cash'=>'نقدي','online'=>'إلكتروني','bank_transfer'=>'تحويل بنكي','cheque'=>'شيك'] as $code=>$label): ?>
<label><input type="radio" name="method" value="<?= esc_attr($code) ?>" <?php checked($code==='cash'); ?>><span><?= esc_html($label) ?></span></label>
<?php endforeach; ?>
</div>
<div class="of-fields">
<label>الحساب <select name="account_id"><option value="">الحساب الافتراضي</option>
<?php foreach($wpdb->get_results("SELECT id,account_name,type FROM {$p}financial_accounts WHERE is_active=1 AND type IN ('electronic','bank')") as $a) echo '<option data-type="'.esc_attr($a->type).'" value="'.(int)$a->id.'">'.esc_html($a->account_name).'</option>'; ?>
</select></label>
<label>المرجع أو رقم الشيك <input name="reference" dir="ltr"></label>
<label>البنك <input name="bank_name"></label>
<label>استحقاق الشيك <input type="date" name="cheque_due"></label>
</div>
</div>
<div class="of-card of-summary">
<label>المبلغ المقبوض (د.أ)<input required name="amount" type="number" step=".01" min=".01" dir="ltr"></label>
<p id="of-selection">مجموع المحدد <b><output id="of-total"></output> د.أ</b></p>
<label>تاريخ القبض <input required type="date" name="payment_date" max="<?= esc_attr($today) ?>" value="<?= esc_attr($today) ?>"></label>
<label>ملاحظة اختيارية <textarea rows="2" name="notes"></textarea></label>
<button type="submit" class="button button-primary">تأكيد القبض</button>
</div></form></div>
<script>
(()=>{
 const form=document.querySelector('#of-collect'),f=form.elements;
 function toggle(field,show,required=false){
   field.closest('label').hidden=!show;
   field.disabled=!show;
   field.required=show&&required;
 }
 function method(){
   const m=f.namedItem('method').value;
   toggle(f.bank_name,m==='cheque',true);
   toggle(f.cheque_due,m==='cheque',true);
   toggle(f.reference,m!=='cash',true);
   toggle(f.account_id,m==='online'||m==='bank_transfer');
   const type=m==='online'?'electronic':'bank';
   for(const opt of f.account_id.options) opt.hidden=!!opt.value&&opt.dataset.type!==type;
   if(f.account_id.disabled||f.account_id.selectedOptions[0]?.hidden) f.account_id.value='';
 }
 function selection(){
   let sum=0;
   for(const box of form.querySelectorAll('[data-value]')){
      box.disabled=f.standalone.checked;
      if(box.checked&&!box.disabled) sum+=Math.round(100*Number(box.dataset.value));
   }
   document.querySelector('#of-total').value=(sum/100).toFixed(2);
   document.querySelector('#of-selection').hidden=f.standalone.checked;
   f.amount.max=f.standalone.checked?'':(sum/100).toFixed(2);
   f.amount.value=f.amount.max;
   toggle(f.service_name,f.standalone.checked,true);
   toggle(f.due_date,f.standalone.checked,true);
 }
 form.addEventListener('change',e=>{
    if(e.target.type==='checkbox') selection();
    if(e.target.name==='method') method();
 });
 form.onsubmit=e=>{if(!confirm('تأكيد تسجيل '+f.amount.value+' د.أ؟'))e.preventDefault();else form.querySelector('button').disabled=true;};
 selection();
 method();
})();
</script>
