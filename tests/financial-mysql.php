<?php
// CLI only. Use a dedicated local MySQL database named olama_audit_test.
// Set OLAMA_TEST_PORT and optionally OLAMA_TEST_USER and OLAMA_TEST_PASSWORD.
if (PHP_SAPI !== 'cli' || defined('ABSPATH') || !getenv('OLAMA_TEST_PORT')) exit(1);
define('ABSPATH', dirname(__DIR__, 4) . '/');
define('WPINC', 'wp-includes');
define('WP_DEBUG', false);
define('DB_CHARSET', 'utf8mb4');
require ABSPATH . WPINC . '/plugin.php';
require ABSPATH . WPINC . '/class-wpdb.php';
require ABSPATH . WPINC . '/class-wp-error.php';
function is_wp_error($e) { return $e instanceof WP_Error; }
function mbstring_binary_safe_encoding() {}
function reset_mbstring_encoding() {}
function __($s) { return $s; }
function wp_json_encode($o) { return json_encode($o); }
function get_current_user_id() { return 1; }
function current_user_can($cap) { return $cap !== ($GLOBALS['denied'] ?? ''); }
function get_option($key, $default = false) { return $default; }
function sanitize_key($s) { return $s; }
function sanitize_text_field($s) { return $s; }
function sanitize_textarea_field($s) { return $s; }
function current_time($fmt) { return date($fmt === 'mysql' ? 'Y-m-d H:i:s' : $fmt); }
function absint($id) { return abs((int)$id); }
function wp_debug_backtrace_summary() { return 'test'; }
function check($ok, $name) {
    global $wpdb;
    if (!$ok || $wpdb->last_error) throw new Exception($name . ' ' . $wpdb->last_error);
    echo "PASS $name\n";
}
$wpdb = new wpdb(getenv('OLAMA_TEST_USER') ?: 'root', getenv('OLAMA_TEST_PASSWORD') ?: '', 'olama_audit_test', '127.0.0.1:' . (int)getenv('OLAMA_TEST_PORT'));
$wpdb->prefix = 'audit_' . bin2hex(random_bytes(5)) . '_';
$prefix = $wpdb->prefix . 'olama_';
require __DIR__.'/open-period-fixture.php';
foreach (['billing-invoice','billing-payment','cash-bank-movement','agreement-amendment','agreement-invoice','billing-reports'] as $file) {
    require dirname(__DIR__) . "/includes/class-reg-$file.php";
}
// Isolate identity resolution and contract rendering from the financial SQL.
class Olama_Reg_Agreement {
    static function get($id) {
        global $wpdb, $prefix;
        return $wpdb->get_row("SELECT * FROM {$prefix}agreements WHERE id = $id");
    }
    static function update($id, $data) {
        global $wpdb, $prefix;
        return false !== $wpdb->update($prefix.'agreements', $data, ['id'=>$id]);
    }
}
$columns = [
'invoices'=>"agreement_id int, total decimal(12,2), subtotal decimal(12,2), discount decimal(12,2) default 0, amount_paid decimal(12,2) default 0, balance decimal(12,2), status varchar(20), student_uid varchar(20), ext_child_id int, due_date date",
'invoice_items'=>"invoice_id int, line_total decimal(12,2), description varchar(40)",
'invoice_adjustments'=>"invoice_id int, adjustment_no varchar(40), type varchar(20), amount decimal(12,2), reason text, notes text, status varchar(20), created_by int, cancelled_by int, cancelled_at datetime",
'invoice_installments'=>"invoice_id int, agreement_id int, installment_no int, status varchar(30), amount_due decimal(12,2), amount_paid decimal(12,2), due_date date",
'payments'=>"invoice_id int, method varchar(20), amount decimal(12,2), account_id int, cash_session_id int, payment_date date, status varchar(20), reversed_payment_id int",
'payment_allocations'=>"payment_id int, invoice_id int, installment_id int, amount decimal(12,2), allocation_date date, type varchar(20), student_uid varchar(20), fee_category varchar(40), created_by int, reversed_allocation_id int",
'cash_sessions'=>"account_id int, opening_balance decimal(12,2), cash_in_total decimal(12,2), cash_out_total decimal(12,2), expected_closing_balance decimal(12,2), status varchar(20)",
'cash_bank_movements'=>"account_id int, cash_session_id int, movement_no varchar(30), movement_type varchar(40), source_type varchar(20), source_id int, direction varchar(10), amount decimal(12,2), movement_date date, status varchar(20), created_by int, notes text",
'agreements'=>"payer_type varchar(30), payer_id int, status varchar(20), total_amount decimal(12,2), end_date date",
'agreement_fees'=>"invoice_id int, agreement_id int, net_amount decimal(12,2), child_id int, fee_category varchar(30), status varchar(30), cancelled_at datetime, cancelled_by int, cancellation_reason text, cancellation_amendment_id int",
'agreement_amendments'=>"invoice_id int, agreement_id int, amendment_type varchar(30), status varchar(20), old_total decimal(12,2), new_total decimal(12,2), difference_amount decimal(12,2), reason text, admin_notes text, effective_date date, debit_adjustment_id int, credit_adjustment_id int, posted_at datetime, posted_by int",
'agreement_amendment_lines'=>"amendment_id int, related_fee_id int, line_type varchar(30)",
'billing_audit'=>"entity_type varchar(60), entity_id int, action varchar(100), actor_id int, before_state text, after_state text, ip_address varchar(60), created_at datetime"
];
function sql($s) {
    global $wpdb, $prefix;
    if (false === $wpdb->query(str_replace('@', $prefix, $s))) throw new Exception($wpdb->last_error);
}
function value($s) {
    global $wpdb, $prefix;
    $v = $wpdb->get_var(str_replace('@', $prefix, $s));
    if ($wpdb->last_error) throw new Exception($wpdb->last_error);
    return $v;
}
foreach ($columns as $table=>$spec) {
    if (in_array($table,['payments','invoice_adjustments','cash_sessions','cash_bank_movements','billing_audit'])) $spec .= ', posting_year_id int default 2';
    if ($table==='invoices') $spec .= ', academic_year_id int default 2';
    sql("CREATE TEMPORARY TABLE @$table (id int auto_increment primary key, $spec) ENGINE=InnoDB");
}
sql("INSERT INTO @invoices(id,agreement_id,total,balance,status) VALUES(1,NULL,100,100,'issued'),(2,7,100,100,'issued')");
sql("INSERT INTO @invoice_items(invoice_id,line_total) VALUES(1,100),(2,100)");
sql("INSERT INTO @cash_sessions(id,account_id,opening_balance,status) VALUES(1,1,5,'open')");
sql("INSERT INTO @payments(id,invoice_id,method,amount,account_id,cash_session_id,payment_date,status) VALUES(1,1,'cash',20,1,1,CURDATE(),'posted')");
check(Olama_Reg_Billing_Payment::allocate_to_installments(1), 'standalone allocation');
check(Olama_Reg_Billing_Invoice::recalculate_totals(1) && value("SELECT balance FROM @invoices WHERE id=1") == 80, 'receipt balance');
check(Olama_Reg_Cash_Bank_Movement::record_receipt_movement(1) === 1 && value("SELECT expected_closing_balance FROM @cash_sessions") == 25, 'cash receipt');
sql("INSERT INTO @payments(id,invoice_id,method,amount,account_id,cash_session_id,payment_date,status,reversed_payment_id) VALUES(2,1,'reversal',-20,1,1,CURDATE(),'posted',1)");
sql("UPDATE @payments SET status='reversed' WHERE id=1");
check(Olama_Reg_Cash_Bank_Movement::record_reversal_movement(2,1) === 2 && value("SELECT expected_closing_balance FROM @cash_sessions") == 5, 'cash reversal');
check(Olama_Reg_Billing_Invoice::recalculate_totals(1) && value("SELECT balance FROM @invoices WHERE id=1") == 100, 'reversal restores invoice');
$note = Olama_Reg_Billing_Invoice::create_adjustment(1,'credit',10,'test');
check(is_int($note) && value("SELECT balance FROM @invoices WHERE id=1") == 90, 'credit note');
check(is_wp_error(Olama_Reg_Billing_Invoice::create_adjustment(1,'credit',91,'test')), 'excess credit refused');
check(Olama_Reg_Billing_Invoice::cancel_adjustment($note) === true && value("SELECT balance FROM @invoices WHERE id=1") == 100, 'cancel credit');
check(is_wp_error(Olama_Reg_Billing_Invoice::create_adjustment(2,'debit',10,'test')), 'direct agreement note blocked');
sql("INSERT INTO @agreements(id,payer_type,payer_id,status,total_amount,end_date) VALUES(7,'family',2,'completed',100,'2027-09-01')");
sql("INSERT INTO @agreement_fees(id,invoice_id,agreement_id,net_amount,status) VALUES(1,2,7,20,'active'),(2,2,7,80,'active')");
sql("INSERT INTO @invoice_installments(invoice_id,agreement_id,installment_no,amount_due,amount_paid,status,due_date) VALUES(2,7,1,100,0,'unpaid','2027-05-01')");
sql("INSERT INTO @agreement_amendments(id,invoice_id,agreement_id,amendment_type,status,old_total,new_total,difference_amount,reason,admin_notes,effective_date) VALUES(1,2,7,'decrease_amount','approved',100,80,-20,'test','','2027-01-01'),(2,2,7,'decrease_amount','approved',100,80,-20,'test','','2027-01-01')");
sql("INSERT INTO @agreement_amendment_lines(amendment_id,related_fee_id,line_type) VALUES(1,1,'cancel_fee')");
foreach (['olama_approve_agreement_amendment','olama_post_agreement_amendment','olama_create_agreement_amendment','olama_cancel_financial_agreement'] as $denied) {
    $before = $wpdb->num_queries;
    if ($denied !== 'olama_cancel_financial_agreement') {
        check(is_wp_error(Olama_Reg_Agreement_Amendment::add_fee_and_post(1, [], 'test')), "add denied without $denied");
    }
    check(is_wp_error(Olama_Reg_Agreement_Amendment::cancel_fee_and_post(1, [])) && $before === $wpdb->num_queries, "cancel denied before writes without $denied");
}
require_once dirname(__DIR__).'/includes/class-reg-agreement-fees.php';
$denied='olama_cancel_financial_agreement';
$before=$wpdb->num_queries;
check(is_wp_error(Olama_Reg_Agreement_Fees::cancel_fee_item(7,1,[])) && $before===$wpdb->num_queries,'direct cancellation blocked before queries');
require_once dirname(__DIR__).'/includes/class-reg-financial-account.php';
check(is_wp_error(Olama_Reg_Agreement_Invoice::cancel_agreement(7)) && $before===$wpdb->num_queries,'direct agreement cancellation protected');
$denied='olama_manage_financial_accounts';
check(is_wp_error(Olama_Reg_Financial_Account::set_active(1,false)) && $before===$wpdb->num_queries,'account toggle protected');
check(is_wp_error(Olama_Reg_Financial_Account::save([])) && $before===$wpdb->num_queries,'account save protected');
unset($denied);
$r = Olama_Reg_Agreement_Amendment::post(1);
if (is_wp_error($r)) throw new Exception($r->get_error_message());
check(value("SELECT total_amount FROM @agreements") == 80 && value("SELECT SUM(net_amount) FROM @agreement_fees WHERE status='active'") == 80, 'fee deducted once');
check(value("SELECT balance FROM @invoices WHERE id=2") == 80 && value("SELECT SUM(amount_due) FROM @invoice_installments") == 80, 'invoice and schedule agree');
check(is_wp_error(Olama_Reg_Agreement_Amendment::post(1)), 'duplicate posting refused');
check(is_wp_error(Olama_Reg_Agreement_Amendment::post(2)), 'stale amendment refused');
check(is_wp_error(Olama_Reg_Billing_Invoice::cancel_adjustment((int)value("SELECT credit_adjustment_id FROM @agreement_amendments WHERE id=1"))), 'posted amendment note protected');
sql("INSERT INTO @agreement_amendments(id,invoice_id,agreement_id,amendment_type,status,old_total,new_total,difference_amount,reason,admin_notes,effective_date) VALUES(3,2,7,'decrease_amount','approved',80,60,-20,'test','','2027-01-01')");
sql("INSERT INTO @agreement_amendment_lines(amendment_id,related_fee_id,line_type) VALUES(3,1,'cancel_fee')");
check(is_wp_error(Olama_Reg_Agreement_Amendment::post(3)) && value("SELECT balance FROM @invoices WHERE id=2") == 80 && value("SELECT count(*) FROM @invoice_adjustments WHERE invoice_id=2") == 1, 'failed amendment rolls back nested note');
sql("UPDATE @cash_sessions SET status='pending_review'");
sql("INSERT INTO @payments(id,invoice_id,method,amount,account_id,cash_session_id,payment_date,status) VALUES(3,2,'cash',25,1,1,CURDATE(),'posted')");
check(is_wp_error(Olama_Reg_Cash_Bank_Movement::record_receipt_movement(3)), 'closed session refuses movement');
check(Olama_Reg_Billing_Payment::allocate_to_installments(3) && value("SELECT amount_paid FROM @invoice_installments") == 25, 'installment allocation');
sql("INSERT INTO @invoice_installments(invoice_id,installment_no,amount_due,amount_paid,status) VALUES(1,1,50,0,'unpaid'),(1,2,50,0,'unpaid')");
$debit = Olama_Reg_Billing_Invoice::create_adjustment(1,'debit',10.15,'test');
check(is_int($debit) && value("SELECT amount_due FROM @invoice_installments WHERE invoice_id=1 AND installment_no=2") == 60.15, 'debit increases final installment');
check(Olama_Reg_Billing_Invoice::cancel_adjustment($debit) === true && value("SELECT SUM(amount_due) FROM @invoice_installments WHERE invoice_id=1") == 100, 'debit cancellation restores total');
$credit = Olama_Reg_Billing_Invoice::create_adjustment(1,'credit',75,'test');
check(is_int($credit) && value("SELECT SUM(amount_due) FROM @invoice_installments WHERE invoice_id=1") == 25, 'credit spans multiple installments');
check(Olama_Reg_Billing_Invoice::cancel_adjustment($credit) === true && value("SELECT SUM(amount_due) FROM @invoice_installments WHERE invoice_id=1") == 100, 'credit cancellation restores total');
check(value("SELECT MIN(amount_due) FROM @invoice_installments WHERE invoice_id=1") == 50, 'credit cancellation restores original split');
$reverse = new ReflectionMethod(Olama_Reg_Billing_Payment::class, 'reverse_allocations');
check($reverse->invoke(null, 3, 4) && value("SELECT amount_paid FROM @invoice_installments WHERE invoice_id=2") == 0, 'reversal removes installment payment');
check(value("SELECT SUM(amount) FROM @payment_allocations WHERE invoice_id=2") == 0, 'reversal balances allocations');
sql("UPDATE @agreements SET total_amount=0 WHERE id=7");
check(Olama_Reg_Agreement_Invoice::redistribute_unpaid_balance(7, '2027-01-01') === true
    && value("SELECT COUNT(*) FROM @invoice_installments WHERE invoice_id=2 AND amount_due=0") == 1, 'reversed allocation keeps installment history');
check(is_wp_error(Olama_Reg_Agreement_Amendment::cancel(1, 'test')), 'posted amendment is immutable');
sql("INSERT INTO @invoices(id,total,subtotal,balance,status) VALUES(90,100,100,100,'issued')");
sql("INSERT INTO @invoice_items(invoice_id,line_total) VALUES(90,100)");
sql("INSERT INTO @invoice_installments(invoice_id,installment_no,amount_due,amount_paid,status,due_date) VALUES(90,1,50,0,'pending','2027-01-01'),(90,2,50,0,'pending','2027-02-01')");
$edit=Olama_Reg_Billing_Invoice::update(90,['discount'=>15]);
check($edit===true && value("SELECT SUM(amount_due) FROM @invoice_installments WHERE invoice_id=90")==85,'unpaid edit keeps installment totals');
// MySQL cannot self-join a temporary table. Use a unique test-only copy for this report.
$source = $prefix . 'payments';
$wpdb->prefix .= 'report_';
$reportTable = $wpdb->prefix . 'olama_payments';
sql("CREATE TABLE $reportTable AS SELECT * FROM $source");
try {
    $data = Olama_Reg_Billing_Reports::get_payment_method_breakdown(0);
    check(count($data) === 1 && $data[0]['method'] === 'cash' && $data[0]['amount'] === 25.0 && $data[0]['count'] === 3, 'reversal netted under original method');
} finally {
    sql("DROP TABLE $reportTable");
}

