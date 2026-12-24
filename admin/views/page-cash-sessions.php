<?php
/**
 * Cash sessions and daily closing.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$notice = '';
$error  = '';

if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
    check_admin_referer( 'olama_cash_sessions_action', 'olama_cash_sessions_nonce' );

    $cash_action = sanitize_key( $_POST['cash_action'] ?? '' );
    if ( $cash_action === 'save_settings' ) {
        Olama_Reg_Financial_Settings::save( [ 'olama_require_cash_session' => !empty($_POST['require_cash_session']) ? '1' : '0' ] );
        $notice = __( 'تم حفظ إعدادات جلسات الصندوق.', 'olama-registration' );
    } elseif ( $cash_action === 'open_session' ) {
        $result = Olama_Reg_Cash_Session::open( $_POST );
        $notice = is_wp_error( $result ) ? '' : __( 'تم فتح جلسة الصندوق بنجاح.', 'olama-registration' );
        $error  = is_wp_error( $result ) ? $result->get_error_message() : '';
    } elseif ( in_array( $cash_action, ['close_session','recount_session'], true ) ) {
        $method = $cash_action === 'close_session' ? 'close' : 'resubmit_count';
        $result = Olama_Reg_Cash_Session::$method(
            absint( $_POST['session_id'] ?? 0 ),
            (array)($_POST['counts'] ?? []),
            sanitize_textarea_field( $_POST['notes'] ?? '' )
        );
        $notice = is_wp_error( $result ) ? '' : __( 'تم إغلاق الجلسة وإرسالها للمراجعة.', 'olama-registration' );
        $error  = is_wp_error( $result ) ? $result->get_error_message() : '';
    } elseif ( $cash_action === 'review_session' ) {
        $result = Olama_Reg_Cash_Session::review(
            absint( $_POST['session_id'] ?? 0 ),
            (string) ( $_POST['decision'] ?? '' ),
            sanitize_textarea_field( $_POST['notes'] ?? '' ),
            absint( $_POST['count_id'] ?? 0 )
        );
        $notice = is_wp_error( $result ) ? '' : __( 'تم تحديث مراجعة جلسة الصندوق.', 'olama-registration' );
        $error  = is_wp_error( $result ) ? $result->get_error_message() : '';
    }
}

$cash_accounts = array_filter(Olama_Reg_Cash_Session::get_cash_accounts(),fn($a)=>(int)$a->id===Olama_Reg_Custody::account(get_current_user_id()));
$posting_year = absint($_GET['year_id'] ?? Olama_Reg_Fiscal_Year::active());
$sessions = Olama_Reg_Cash_Session::get_sessions(['year_id'=>$posting_year]);
$require_cash_session = get_option( 'olama_require_cash_session', '0' ) === '1';
$money = static function ( $amount ): string {
    return number_format( (float) $amount, 2 );
};
?>
<div class="wrap olama-reg-wrap" dir="rtl">
    <form method="get" class="no-print">
        <input type="hidden" name="page" value="<?php echo esc_attr(sanitize_key($_GET['page'])); ?>">
        <?php Olama_Reg_Fiscal_Year::selector($posting_year); ?>
        <button class="button">تصفية الجلسات</button>
    </form>
    <div class="olama-reg-page-header">
        <h1>
            <span class="dashicons dashicons-portfolio"></span>
            <?php esc_html_e( 'الصناديق والجرد اليومي', 'olama-registration' ); ?>
        </h1>
    </div>

    <?php if ( $notice ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
    <?php endif; ?>
    <?php if ( $error ) : ?>
        <div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
    <?php endif; ?>

    <?php if ( current_user_can('olama_manage_financial_settings') && ($require_cash_session || Olama_Reg_Custody::ready()) ) : ?>
    <div class="olama-reg-section">
        <h3 class="olama-reg-section-title">
            <span class="dashicons dashicons-admin-settings"></span>
            <?php esc_html_e( 'إعدادات جلسات الصندوق', 'olama-registration' ); ?>
        </h3>
        <form method="post" class="olama-reg-grid olama-reg-grid--compact">
            <?php Olama_Reg_Request::field(); wp_nonce_field('olama_cash_sessions_action', 'olama_cash_sessions_nonce' ); ?>
            <input type="hidden" name="cash_action" value="save_settings">
            <label style="display:flex; gap:8px; align-items:center; font-weight:800;">
                <input type="checkbox" name="require_cash_session" value="1" <?php checked( $require_cash_session ); ?>>
                <?php esc_html_e( 'منع تسجيل سندات نقدية بدون جلسة صندوق مفتوحة', 'olama-registration' ); ?>
            </label>
            <div style="display:flex; align-items:flex-end;">
                <button type="submit" class="olama-reg-btn olama-reg-btn--secondary">
                    <span class="dashicons dashicons-saved"></span>
                    <?php esc_html_e( 'حفظ الإعدادات', 'olama-registration' ); ?>
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>
<?php
global $wpdb;
$blind=Olama_Reg_Cash_Session::blind();
$actor=get_current_user_id();
$fields=static function($action,$id=0) {
    Olama_Reg_Request::field();
    wp_nonce_field('olama_cash_sessions_action','olama_cash_sessions_nonce');
    echo '<input type="hidden" name="cash_action" value="'.esc_attr($action).'"><input type="hidden" name="session_id" value="'.(int)$id.'">';
};
if ($cash_accounts && current_user_can('olama_open_cash_session')): ?>
<form method="post" class="olama-reg-section"><?php $fields('open_session'); ?>
<h2>فتح جلسة صندوق</h2>
<label>الحساب <select name="account_id"><?php foreach($cash_accounts as $a) echo '<option value="'.(int)$a->id.'">'.esc_html($a->account_name).'</option>'; ?></select></label>
<label>التاريخ <input type="date" name="session_date" required value="<?= esc_attr(current_time('Y-m-d')) ?>"></label>
<label>النقد المعدود عند الفتح <input type="number" name="opening_balance" min="0" step=".01" required></label>
<label>ملاحظة <input name="notes"></label><button class="button">فتح الجلسة</button></form>
<?php endif;
foreach($sessions as $s):
$mine=in_array($actor,[(int)$s->cashier_id,(int)$s->closed_by],true);
if ($blind && !$mine) continue;
?>
<section class="olama-reg-section">
<h2><?= esc_html("$s->session_no · $s->account_name · $s->cashier_name · $s->session_date") ?></h2>
<p><?= esc_html(['open'=>'مفتوحة','pending_review'=>'بانتظار المراجعة','rejected'=>'مطلوب إعادة الجرد','closed'=>'معتمدة'][$s->status]??$s->status) ?></p>
<?php if (Olama_Reg_Payment_Policy::is_held($s)): ?>جلسة موقوفة للمطابقة
<?php elseif (in_array($s->status,['open','rejected'],true) && true===Olama_Reg_Payment_Policy::can_close_cash_session($s)): ?>
<form method="post" oninput="this.sum.value=(Array.from(this.querySelectorAll('[data-unit]')).reduce((n,i)=>n+i.value*i.dataset.unit,0)/100).toFixed(2)">
<?php $fields($s->status==='open'?'close_session':'recount_session',$s->id); ?>
<h3>عدّ النقد حسب الفئة</h3>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:12px">
<?php foreach(Olama_Reg_Cash_Session::VALUES as $v): ?>
<label><?= $money($v/100) ?> د.أ <input style="width:100%" type="number" min="0" max="999999" required step="1" name="counts[<?= $v ?>]" data-unit="<?= $v ?>"></label>
<?php endforeach; ?></div>
<p>إجمالي العدّ <output name="sum">0.00</output> د.أ</p>
<label>ملاحظة اختيارية <textarea name="notes"></textarea></label>
<button class="button button-primary">إرسال الجرد للمراجعة</button></form>
<?php elseif (!$blind && !$mine && in_array($s->status,['pending_review','closed'],true)):
$parts=$wpdb->get_row($wpdb->prepare("SELECT SUM(IF(source_type='payment' AND direction='in',amount,0)) receipts,SUM(IF(source_type='payment' AND direction='out',amount,0)) reversals,SUM(IF(source_type<>'payment' AND direction='out' AND source_type<>'cash_session',amount,0)) deposits FROM {$wpdb->prefix}olama_cash_bank_movements WHERE cash_session_id=%d AND status='posted'",$s->id));
if (!$parts) { echo 'تعذر تحميل الحركات</section>'; continue; }
foreach(['الافتتاح'=>$s->opening_balance,'فرق الافتتاح'=>$s->opening_difference_amount,'المقبوض'=>$parts->receipts,'المعكوس'=>$parts->reversals,'المودع'=>$parts->deposits,'المتوقع'=>$s->expected_closing_balance,'المعدود'=>$s->actual_closing_balance,'الفرق'=>$s->difference_amount] as $label=>$value)
echo '<p>'.esc_html($label.' · '.$money($value)).'</p>';
echo esc_html($s->closing_notes??'');
if ($s->status==='pending_review'): ?>
<form method="post"><?php $fields('review_session',$s->id); ?>
<input type="hidden" name="count_id" value="<?= (int)$s->count_id ?>">
<label>سبب الفرق أو إعادة الجرد <textarea name="notes"></textarea></label>
<button class="button" name="decision" value="approve">اعتماد</button>
<button class="button" name="decision" value="reject">طلب إعادة الجرد</button></form>
<?php endif; endif; ?></section><?php endforeach; ?></div>
