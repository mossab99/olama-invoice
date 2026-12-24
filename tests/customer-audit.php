<?php
// Run against the same isolated MySQL fixture as financial-mysql.php.
if (PHP_SAPI !== 'cli' || defined('ABSPATH') || !getenv('OLAMA_TEST_PORT')) exit(1);
require __DIR__ . '/financial-mysql.php';
require dirname(__DIR__) . '/includes/class-reg-customer-audit.php';
require dirname(__DIR__) . '/includes/class-reg-settlement.php';
class Olama_Reg_Access { static function can_any($caps) { return true; } }
class Olama_Reg_Core_Gateway {
    static function family($uid) { return (object)['family_uid'=>$uid,'oracle_family_id'=>'1288']; }
    static function students_for_family($uid,$year) { return []; }
}
class Olama_Reg_Academic_Year_Context {
    static function get($id) {
        return (object)['canonical_code'=>'2026-2027','start_date'=>'2026-01-01','end_date'=>'2027-12-31'];
    }
}
class Olama_Reg_Receipt_Statement { static function for_settlement($id) { return null; } }
function get_users($args) { return [(object)['ID'=>1,'display_name'=>'Auditor']]; }
function admin_url($page) { return 'https://example.invalid/'.$page; }
$wpdb->prefix = substr($prefix,0,-6);
sql("ALTER TABLE @billing_audit MODIFY created_at datetime DEFAULT CURRENT_TIMESTAMP");
sql("ALTER TABLE @invoices ADD family_uid varchar(50), ADD payer_type varchar(20) DEFAULT 'family', ADD invoice_number varchar(30), ADD student_name_snapshot varchar(50), ADD notes text, ADD ext_customer_id int");
sql("ALTER TABLE @agreements ADD academic_year_id int, ADD agreement_number varchar(30), ADD activity_type varchar(30)");
sql("ALTER TABLE @payments ADD payment_no varchar(30), ADD notes text, ADD oracle_sync_status varchar(30)");
sql("ALTER TABLE @agreement_amendments ADD amendment_no varchar(30)");
sql("ALTER TABLE @agreement_fees ADD student_uid varchar(30)");
sql("ALTER TABLE @invoice_items ADD student_uid varchar(30), ADD student_name_snapshot varchar(50)");
sql("CREATE TEMPORARY TABLE @cheques(id int,check_no varchar(30),payment_id int)");
sql("CREATE TEMPORARY TABLE @customer_children(id int,child_name varchar(50),customer_id int)");
sql("CREATE TEMPORARY TABLE @customers(id int,customer_uid varchar(50))");
sql("CREATE TEMPORARY TABLE @settlement_receipts(posting_year_id int default 2,id int auto_increment primary key, receipt_number varchar(50), family_id varchar(50), family_uid varchar(50), student_id varchar(50), payment_category varchar(50), payment_method varchar(50), status varchar(50), original_amount decimal(10,2), settled_amount decimal(10,2), remaining_balance decimal(10,2), notes text, oracle_receipt_number varchar(30), created_by int,updated_by int,settled_by int,cancelled_by int,settlement_date date,created_at datetime default current_timestamp,updated_at datetime default current_timestamp)");
sql("INSERT INTO @customers VALUES(456,'CUST-A')");
sql("INSERT INTO @invoices(id,invoice_number,academic_year_id,family_uid,payer_type,ext_customer_id,agreement_id) VALUES
(74,'INV-74',2,'F','family',NULL,85),(84,'INV-84',2,'F','family',NULL,NULL),(85,'INV-85',3,'F','family',NULL,NULL),(86,'INV-86',2,'G','family',NULL,NULL),(87,'INV-87',2,'CUST-A','customer',456,NULL)");
sql("INSERT INTO @agreements(id,agreement_number,payer_type,payer_id,academic_year_id) VALUES(85,'AGR-85','family',1288,2)");
sql("ALTER TABLE @agreements MODIFY payer_id varchar(50)");
sql("UPDATE @agreements SET payer_id='F' WHERE id=85");
sql("INSERT INTO @payments(id,invoice_id,payment_no) VALUES(80,74,'REC-80'),(81,74,'REC-81')");
function eventRow($kind,$id,$action,$new,$old=null) {
    global $wpdb,$prefix;
    $wpdb->insert($prefix.'billing_audit', ['posting_year_id'=>($kind==='invoice' && $id===85 ? 3 : 2),'entity_type'=>$kind,'entity_id'=>$id,'action'=>$action,'actor_id'=>1,
        'before_state'=>json_encode($old),'after_state'=>json_encode($new),'created_at'=>'2026-10-12 11:01:01']);
}
foreach ([74=>600,84=>10,85=>50,86=>60,87=>100] as $id=>$n) eventRow('invoice',$id,'created',['status'=>'issued','total'=>$n]);
eventRow('agreement',85,'created',['total_amount'=>0]);
eventRow('agreement',85,'fee_added',['amount'=>750,'discount'=>150,'net_amount'=>600]);
eventRow('agreement',85,'completed',['total_amount'=>600]);
foreach ([80=>100,81=>50] as $id=>$n) eventRow('payment',$id,'payment_created',['amount'=>$n,'status'=>'posted']);
$report = (new Olama_Reg_Customer_Audit('F','family',2))->report();
check(!$report['failed'] && $report['count']===7 && array_sum(array_column($report['rows'],'impact'))===46000,'7 events / 460 JOD');
check((new Olama_Reg_Customer_Audit('F','family',0,true))->count()===8,'all years with owner isolation');
check((new Olama_Reg_Customer_Audit('CUST-A','external',2,true))->count()===1,'external customer isolation');
check(Olama_Reg_Customer_Audit::impact('invoice','updated',['status'=>'issued','total'=>600],['status'=>'issued','total'=>650])===5000,'only changed amount');
check(Olama_Reg_Customer_Audit::impact('payment','payment_created',[],['amount'=>10,'status'=>'pending_review'])===0,'pending is neutral');
check(Olama_Reg_Customer_Audit::impact('payment','payment_reversed',[],['amount'=>10])===1000,'reversed payment increases debt');
check(Olama_Reg_Customer_Audit::impact('invoice_adjustment','adjustment_cancelled',[],[],['type'=>'credit','amount'=>10])===1000,'credit cancellation increases debt');
$payload = ['family_id'=>'1288','payment_category'=>'fees','original_amount'=>20];
$id = Olama_Reg_Settlement::create_receipt($payload);
check(is_int($id) && Olama_Reg_Settlement::settle_receipt($id,'ORA-1')===true,'settlement posted');
$id = Olama_Reg_Settlement::create_receipt($payload);
check(is_int($id) && Olama_Reg_Settlement::cancel_receipt($id)===true,'settlement cancelled');
$report = (new Olama_Reg_Customer_Audit('F','family',0))->report();
check($report['count']===12 && $report['count']===(new Olama_Reg_Customer_Audit('F','family',0,true))->count(),'audit tile count agrees with log including settlement lifecycle');
if (getenv('OLAMA_TEST_JSON')) file_put_contents('php://stdout',json_encode($report));

