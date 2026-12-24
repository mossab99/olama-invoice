<?php
defined( 'ABSPATH' ) || exit;

final class Olama_Reg_Financial_Settings {
    // Each caller also verifies its form-specific nonce.
    public static function save( array $values ): void {
        global $wpdb;
        if ( ! current_user_can( 'olama_manage_financial_settings' ) ) {
            wp_die( 'لا تملك صلاحية تعديل الإعدادات المالية.', '', [ 'response' => 403 ] );
        }
        $before = $after = [];
        foreach ( $values as $key => $value ) {
            if ( $key === 'olama_cheque_financial_effect' && $value === get_option( $key, 'on_receive' ) ) continue;
            $valid = match ( $key ) {
                'olama_legacy_layout', 'olama_require_cash_session', 'olama_bank_transfer_immediate_posting',
                'olama_epayment_immediate_posting' => in_array( $value, ['0','1'], true ),
                'olama_reg_custom_services', 'olama_reg_agreement_natures',
                'olama_reg_agreement_nature_installments' => is_array( $value ),
                'olama_reg_agreement_first_payment_amount' => is_numeric( $value ) && $value >= 0,
                default => false,
            };
            if ( ! $valid ) wp_die( 'تغيير هذا الإعداد غير مسموح.', '', [ 'response' => 400 ] );
            $old = get_option( $key, null );
            if ($key==='olama_require_cash_session' && $old!=='1' && $value==='1' && class_exists('Olama_Reg_Custody') && !Olama_Reg_Custody::ready()) {
                wp_die('يلزم تخصيص حساب متاح لكل أمين صندوق.', '', ['response'=>409]);
            }
            if ( $old === $value || ( is_scalar($old) && is_scalar($value) && (string)$old === (string)$value ) ) continue;
            $before[$key] = $old;
            $after[$key] = $value;
        }
        if ( ! $after ) return;
        $year = Olama_Reg_Fiscal_Year::active();
        $failure = 'تعذر حفظ الإعدادات وسجل التدقيق.';
        if ( ! $year || false === $wpdb->query( 'START TRANSACTION' ) ) wp_die( $failure );
        try {
            foreach ( $after as $key => $value ) {
                if ( ! update_option( $key, $value ) ) throw new RuntimeException();
            }
            if ( 1 !== $wpdb->insert( $wpdb->prefix . 'olama_billing_audit', [
                'posting_year_id' => $year, 'entity_type' => 'financial_settings', 'entity_id' => 0,
                'actor_id' => get_current_user_id(), 'action' => 'financial_settings_changed',
                'created_at' => current_time( 'mysql' ),
                'before_state' => wp_json_encode( $before ), 'after_state' => wp_json_encode( $after ),
            ] ) || false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException();
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );
            foreach ( array_merge( array_keys( $after ), ['alloptions','notoptions'] ) as $key ) {
                wp_cache_delete( $key, 'options' );
            }
            wp_die( $failure, '', [ 'response' => 500 ] );
        }
    }
}
