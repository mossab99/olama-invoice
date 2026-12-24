<?php
defined( 'ABSPATH' ) || exit;

class Olama_Reg_Receipt_Repair {
    public static function run( array $options ): array|\WP_Error {
        return new \WP_Error( 'repair_disabled', 'إصلاح الحركات معطل.' );
    }
}
