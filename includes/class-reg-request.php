<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Request {
    public static function install(): void {
        global $wpdb;
        if (get_option('olama_request_schema_v1')) return;
        if (false!==$wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}olama_finance_requests (
            actor_id bigint unsigned NOT NULL, request_id char(36) NOT NULL, operation varchar(80) NOT NULL,
            created_at datetime NOT NULL, PRIMARY KEY(actor_id,request_id)
        ) ENGINE=InnoDB")) update_option('olama_request_schema_v1',1,false);
    }

    public static function field(): void {
        echo '<input type="hidden" name="finance_request_id" value="'.esc_attr(wp_generate_uuid4()).'">';
    }

    // Call inside the transaction that posts the event. The unique key serializes concurrent requests.
    public static function claim(string $operation): true|WP_Error {
        global $wpdb;
        $id=$_POST['finance_request_id']??'';
        if (!is_string($id)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD',$id)) {
            return new WP_Error('request_missing','حدّث الصفحة ثم أعد المحاولة.');
        }
        $ok=$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}olama_finance_requests
            (actor_id,request_id,operation,created_at) VALUES (%d,%s,%s,%s)
            ON DUPLICATE KEY UPDATE request_id=request_id",get_current_user_id(),strtolower($id),$operation,current_time('mysql')));
        return $ok===1?true:new WP_Error('request_duplicate','تعذر تنفيذ الطلب أو سبق تسجيله. تحقق من السجل.');
    }
}
