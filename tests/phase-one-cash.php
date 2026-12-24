<?php
if (PHP_SAPI !== 'cli' || !defined('DB_NAME') || DB_NAME !== 'olama_audit_test' || !isset($created)) exit(1);
use Olama_Reg_Cash_Session as Sessions;
foreach (['activator','cash-session','cash-bank-movement','financial-settings'] as $file) require dirname(__DIR__)."/includes/class-reg-$file.php";
sql("ALTER TABLE @cash_sessions ADD closed_at datetime, ADD actual_closing_balance decimal(12,2), ADD difference_amount decimal(12,2), ADD closing_notes text, ADD notes text, ADD reviewed_by int, ADD reviewed_at datetime, ADD review_notes text");
sql("ALTER TABLE @billing_audit ADD ip_address varchar(50)");
require_once dirname(__DIR__).'/includes/class-reg-reconciliation.php';
$baseline=Olama_Reg_Reconciliation::snapshot();
Olama_Reg_Activator::install_phase_one();
check(Olama_Reg_Reconciliation::compare($baseline,Olama_Reg_Reconciliation::snapshot())===[], 'no financial differences on migration');
$changed=$baseline;
$changed['payments'][3]['amount']='0.00';
check(count(Olama_Reg_Reconciliation::compare($baseline,$changed))===1,'detect changed receipt even if summary unchanged');
Olama_Reg_Activator::install_phase_one();
check(get_option('olama_invoice_closer_schema')==='1' && Sessions::get(2)->closed_by===null,'nullable closer migration leaves old identities unknown');
sql("UPDATE @cash_sessions SET session_no='CSH-2026-00001' WHERE id=2");
Sessions::install_hold();
Sessions::install_hold();
check($wpdb->get_var("SELECT COUNT(*) FROM {$prefix}billing_audit WHERE action='cash_session_held' AND entity_id=2")==1,'one audited hold');
check(is_wp_error(Sessions::close(2,350)) && Sessions::get(2)->status==='open','held session stays open');
sql("UPDATE @cash_sessions SET session_no='CSH-2026-00002' WHERE id=2");
$actor=2;
$result=Sessions::close(2,349,'short');
check($result===true && Sessions::get(2)->closed_by==2,is_wp_error($result)?$result->get_error_message():'closer recorded');
foreach ([1,2] as $actor) foreach (['approve','reject'] as $decision) {
    check(is_wp_error(Sessions::review(2,$decision,'test')) && Sessions::get(2)->status==='pending_review',"actor $actor blocked from $decision even with admin rights");
}
$actor=3;
check(is_wp_error(Sessions::review(2,'')) && is_wp_error(Sessions::review(2,'reject')), 'decision and rejection reason required');
$count=fn()=>$wpdb->get_var("SELECT COUNT(*) FROM {$prefix}cash_bank_movements");
$n=$count();
check(Sessions::review(2,'reject','repeat')===true && Sessions::get(2)->status==='rejected' && $count()==$n,'reject without variance posting');
check(is_wp_error(Sessions::resubmit_count(2,350)) && is_wp_error(Sessions::review(2,'approve','retry')), 'reviewer cannot recount or approve rejected count');
check(is_wp_error(Olama_Reg_Cash_Bank_Movement::record_cash_session_variance(2,1,-1,'closing','2027-09-01')),'direct variance on rejection blocked');
$oldCount=(int)$wpdb->get_var("SELECT MAX(id) FROM {$prefix}billing_audit WHERE action='cash_session_closed'");
$actor=2;
check(Sessions::resubmit_count(2,350)===true && Sessions::get(2)->reviewed_by===null,'original closer recount');
$previous=json_decode($wpdb->get_var("SELECT before_state FROM {$prefix}billing_audit WHERE action='cash_session_recounted'"));
check($previous->actual_closing_balance==349 && $previous->review_notes==='repeat' && $previous->reviewed_by==3,'prior count and rejection retained');
$actor=3;
check(is_wp_error(Sessions::review(2,'approve','',$oldCount)), 'stale review rejected after recount');
$newCount=(int)Sessions::get_sessions(['year_id'=>1,'status'=>'pending_review'])[0]->count_id;
check(Sessions::review(2,'approve','',$newCount)===true && is_wp_error(Sessions::review(2,'approve')) && $count()==$n,'independent approval once with corrected balance');
sql("ALTER TABLE @cash_bank_movements MODIFY id int AUTO_INCREMENT, ADD notes text");
sql("INSERT INTO @cash_sessions(id,session_no,account_id,status,posting_year_id,cashier_id,session_date,opening_balance) VALUES(3,'CSH-2026-00003',1,'open',1,1,'2027-09-01',50)");
$actor=1;
check(Sessions::close(3,45,'short')===true,'submit real shortage');
$actor=3;
sql("ALTER TABLE @billing_audit RENAME COLUMN before_state TO unavailable_before_state");
$wpdb->suppress_errors(true);
$failed=Sessions::review(3,'approve','verified');
$wpdb->suppress_errors(false);
check(is_wp_error($failed) && Sessions::get(3)->status==='pending_review' && $count()==$n,'audit failure rolls back variance and approval');
sql("ALTER TABLE @billing_audit RENAME COLUMN unavailable_before_state TO before_state");
$result=Sessions::review(3,'approve','verified');
check($result===true && $count()==$n+1 && $wpdb->get_var("SELECT amount FROM {$prefix}cash_bank_movements WHERE source_type='cash_session' AND source_id=3 AND direction='out'")==5,is_wp_error($result)?$result->get_error_message():'approved shortage posted once');
function wp_die($message,$title='',$args=[]){throw new RuntimeException($message,$args['response']??0);}
$denied='olama_manage_financial_settings';
foreach (['olama_require_cash_session','olama_epayment_immediate_posting','olama_reg_agreement_first_payment_amount','olama_bank_transfer_immediate_posting'] as $key) {
    try { Olama_Reg_Financial_Settings::save([$key=>'1']); throw new Exception('unauthorized save'); }
    catch (RuntimeException $e) { check($e->getCode()===403,"settings blocked $key"); }
}
unset($denied);
try { Olama_Reg_Financial_Settings::save(['olama_cheque_financial_effect'=>'on_clear']); throw new Exception('cheque policy changed'); }
catch (RuntimeException $e) { check($e->getCode()===400,'cheque policy frozen'); }
Olama_Reg_Financial_Settings::save(['olama_require_cash_session'=>'1']);
check($wpdb->get_var("SELECT COUNT(*) FROM {$prefix}billing_audit WHERE action='financial_settings_changed' AND actor_id=3")==1,'authorized setting audited');

require_once dirname(__DIR__).'/includes/class-reg-request.php';
Olama_Reg_Request::install();
$_POST['finance_request_id']='d1767980-2e93-4a57-a31d-da64ec9286f6';
$created[]='finance_requests';
sql('START TRANSACTION');
check(Olama_Reg_Request::claim('close')===true,'first request accepted');
sql('ROLLBACK');
sql('START TRANSACTION');
check(Olama_Reg_Request::claim('close')===true,'failed transaction can be retried');
sql('COMMIT');
check(is_wp_error(Olama_Reg_Request::claim('close')),'duplicate cannot execute');
