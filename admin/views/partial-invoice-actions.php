<?php defined('ABSPATH') || exit; ?>
<?php if (!(!empty($inv->ext_customer_id) && $inv->status === 'partial')): ?>
<button class="button button-small olama-reg-view-invoice-btn"
         data-id="<?php echo esc_attr( $inv->id ); ?>"
         title="<?php esc_attr_e( 'عرض التفاصيل', 'olama-registration' ); ?>">
    <span class="dashicons dashicons-visibility"></span>
</button>
<?php endif; ?>

<?php if ( isset( $is_hub ) && $is_hub && (float)$inv->balance > 0 && $inv->status !== 'cancelled' && $inv->status !== 'draft' ): ?>
    <button type="button" class="button button-small button-primary os-hub-pay-invoice-btn"
            data-id="<?php echo esc_attr($inv->id); ?>"
            title="<?php esc_attr_e('دفع الفاتورة', 'olama-registration'); ?>"
            style="background:#16a34a; border-color:#16a34a; color:#fff; margin-left: 2px;">
        <?php esc_html_e('دفع', 'olama-registration'); ?>
    </button>
<?php endif; ?>

<a href="<?php echo esc_url( add_query_arg( [ 'action' => 'print', 'id' => $inv->id ], admin_url( 'admin.php?page=olama-registration-invoices' ) ) ); ?>"
   target="_blank" class="button button-small"
   title="<?php esc_attr_e( 'طباعة الفاتورة', 'olama-registration' ); ?>">
    <span class="dashicons dashicons-printer"></span>
</a>

<?php if ( empty( $inv->agreement_id ) && (float)$inv->amount_paid == 0 && $inv->status !== 'cancelled' ): ?>
    <button class="button button-small olama-reg-cancel-invoice-btn"
            data-id="<?php echo esc_attr( $inv->id ); ?>"
            title="<?php esc_attr_e( 'إلغاء الفاتورة', 'olama-registration' ); ?>"
            style="color:#c62828;">
        <span class="dashicons dashicons-dismiss"></span>
    </button>
<?php endif; ?>
