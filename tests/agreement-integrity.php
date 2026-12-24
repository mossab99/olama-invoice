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
