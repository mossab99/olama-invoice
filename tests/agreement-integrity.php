<?php
// Run with php tests/agreement-integrity.php. No WordPress installation or database required.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit;
}
define('ABSPATH', __DIR__);
require __DIR__.'/open-period-fixture.php';
require dirname(__DIR__) . '/includes/class-reg-billing-invoice.php';
require dirname(__DIR__) . '/includes/class-reg-agreement-invoice.php';
require dirname(__DIR__) . '/includes/class-reg-agreement-policy.php';
require dirname(__DIR__) . '/admin/class-reg-ajax.php';

class WP_Error {
    public function __construct(public string $code, public string $message) {}
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($message) { return $message; }
function current_time($format) { return date($format); }
function get_current_user_id() { return 1; }
function sanitize_text_field($text) { return $text; }
function wp_json_encode($data) { return json_encode($data); }
function sanitize_key($key) { return $key; }
function wp_unslash($data) { return $data; }
function check_ajax_referer() {}
function current_user_can() { return true; }
function wp_send_json_error($error) { throw new RuntimeException($error['message']); }
class Olama_Reg_Access {
    static function can_any() { return true; }
}
class Olama_Reg_Agreement {
    static function get($id) { return (object) ['id' => $id, 'status' => 'completed']; }
    static function update($id, $data) {
        global $wpdb;
        return $wpdb->update('wp_olama_agreements', $data, ['id' => $id]) !== false;
    }
}
class TestDatabase {
    public $prefix = 'wp_', $last_error = '', $writes = [], $queries = [], $ids = [1];
    public $paidSchedule = false;
    public $agreement = 7, $fail = '', $active = false, $linked = 1;
    function prepare($sql, ...$args) { return vsprintf($sql, $args); }
    function suppress_errors($flag) { return false; }
    function query($sql) {
        $this->queries[] = $sql;
        if (str_starts_with($sql, 'RELEASE SAVEPOINT')) return $this->active;
        if ($sql === 'START TRANSACTION') $this->active = true;
        if (in_array($sql, ['COMMIT', 'ROLLBACK'], true)) $this->active = false;
        return true;
    }
    function get_var($sql) {
        if (str_contains($sql, 'amount_paid > 0')) return (int) $this->paidSchedule;
        if (str_contains($sql, 'SELECT EXISTS')) return $this->linked;
        return str_contains($sql, 'FOR UPDATE') ? 1 : 0;
    }
    function get_col($sql) { return $this->ids; }
    function get_row($sql) {
        return (object) ['id' => 1, 'agreement_id' => $this->agreement, 'amount_paid' => 0,
            'status' => 'issued', 'total' => 100, 'balance' => 100];
    }
    function get_results($sql) { return []; }
    function insert($table, $data) { return 1; }
    function update($table, $data, $where) {
        $this->writes[$table] = $data;
        return $table !== $this->fail;
    }
}
function check($condition, $description) {
    if (!$condition) throw new Exception($description);
    echo "PASS $description\n";
}
$wpdb = new TestDatabase();
check(Olama_Reg_Billing_Invoice::cancel(1)->code === 'linked_agreement', 'direct cancellation blocked');
check(Olama_Reg_Billing_Invoice::update(1, ['status' => 'cancelled'])->code === 'use_cancel', 'status bypass blocked');
check(Olama_Reg_Billing_Invoice::update(1, ['discount' => 10])->code === 'linked_agreement', 'linked amount protected');
check(!$wpdb->writes && !array_filter($wpdb->queries, fn($sql) => str_starts_with($sql, 'UPDATE')), 'no implicit schedule changes');
check(Olama_Reg_Agreement_Invoice::cancel_agreement(7) === true && count($wpdb->writes) === 3
    && end($wpdb->queries) === 'COMMIT', 'agreement, invoice and installments cancelled together');
foreach (['wp_olama_invoices', 'wp_olama_invoice_installments', 'wp_olama_agreements'] as $table) {
    $wpdb = new TestDatabase();
    $wpdb->fail = $table;
    check(is_wp_error(Olama_Reg_Agreement_Invoice::cancel_agreement(7)) && end($wpdb->queries) === 'ROLLBACK', "rollback on $table failure");
}
$wpdb = new TestDatabase();
$wpdb->paidSchedule = true;
check(Olama_Reg_Agreement_Invoice::cancel_agreement(7)->code === 'agreement_cancel_locked' && !$wpdb->writes, 'paid schedule blocks cancellation');
$wpdb->paidSchedule = false;
$wpdb->ids = [1, 2];
check(Olama_Reg_Agreement_Invoice::cancel_agreement(7)->code === 'invoice_conflict', 'duplicate invoices blocked');
$wpdb->agreement = null;
check(Olama_Reg_Billing_Invoice::cancel(1) === true, 'standalone cancellation allowed');
check(Olama_Reg_Billing_Invoice::can_cancel((object) ['id' => 1, 'amount_paid' => 10])->code === 'has_payments', 'paid invoice protected');
$ajax = (new ReflectionClass(Olama_Reg_Ajax::class))->newInstanceWithoutConstructor();
$_REQUEST['action'] = 'olama_reg_reset_system';
foreach (['reset_transactions', 'reset_agreements'] as $option) {
    $wpdb = new TestDatabase();
    $_POST = ['confirm_reset' => 'RESET', $option => 1];
    try {
        $ajax->ajax_reset_system();
        throw new Exception('Unexpected reset');
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), 'لم يتم مسح') && !$wpdb->queries, "$option blocked before writes");
    }
}

$_REQUEST['action']='olama_reg_save_custom_payment';
foreach (['linked_agreement_id','linked_fee_ids','agreement_id','fee_ids','from_agreement','agreement_fee_id'] as $field) {
    $_POST=[$field=>7];
    try { $ajax->ajax_save_custom_payment(); throw new Exception('linked custom payment accepted'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(),'فاتورة العقد') && !$wpdb->queries, "custom payment rejects $field"); }
}
foreach (['receipt-repair','activator','payment-policy','payment-method-details','billing-payment'] as $file) require_once dirname(__DIR__)."/includes/class-reg-$file.php";
check(is_wp_error(Olama_Reg_Activator::reset_demo_data('RESET-OLAMA-INVOICE-DEMO-DATA')) && !$wpdb->queries,'direct reset disabled');
check(is_wp_error(Olama_Reg_Receipt_Repair::run(['apply'=>true])) && !$wpdb->queries,'direct movement repair disabled');
foreach (['reference','check_no','cheque_no','transfer_reference','transaction_id','gateway_reference','external_reference'] as $field) {
    $input=[$field=>'  rEvErSaL-123'];
    check(Olama_Reg_Billing_Payment::record($input)->code==='reserved_reference' &&
        Olama_Reg_Payment_Method_Details::save_for_payment(1,$input)->code==='reserved_reference' && !$wpdb->queries,"reserved $field denied before queries");
}
check(Olama_Reg_Payment_Policy::validate_references(['reference'=>'NORMAL-1'])===true,'ordinary reference accepted');

foreach (['test-db.php','fix-db.php'] as $file) check(!file_exists(dirname(__DIR__).'/'.$file),"$file removed");
check(!preg_match('/force_db_create|olama_db_cleanup/',file_get_contents(dirname(__DIR__).'/olama-registration.php')),'no maintenance query switches');

check(is_wp_error(Olama_Reg_Payment_Policy::can_open_cash_session(1,2)),'cannot impersonate another cashier');
check(is_wp_error(Olama_Reg_Payment_Policy::validate_references(['reference'=>' REVERSAL - 9'])),'spaces in reserved prefix');
$bootstrap=file_get_contents(dirname(__DIR__).'/olama-registration.php');
check(!str_contains($bootstrap,'Olama_Reg_Activator::upgrade()'),'no generic release backfill');
