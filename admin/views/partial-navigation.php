<?php
defined('ABSPATH') || exit;
// $pages is the permission-filtered WordPress menu captured during registration.
$modern=!function_exists('get_option') || get_option('olama_legacy_layout','0')!=='1';
$restricted=class_exists('Olama_Reg_Cash_Session') && Olama_Reg_Cash_Session::blind();
$root = 'olama-registration';
$reports = $root.'-reports';
$year = Olama_Reg_Academic_Year_Context::current();
$tab = $page === $reports ? sanitize_key($_GET['report_tab'] ?? 'dashboard') : '';
$groups = [
    'الخدمات والعملاء'=>['home'=>'admin-home','hub'=>'store','contacts'=>'groups'],
    'العقود والفوترة'=>['agreements'=>'media-document','invoices'=>'media-text','fees'=>'list-view'],
    'القبض والحسابات'=>['payments'=>'money-alt','financial-accounts'=>'bank',
        'cash-sessions'=>'calculator','payment-review'=>'controls-repeat','settlements'=>'yes-alt'],
    'الإدارة'=>['settings'=>'admin-generic'],
];
$sections = [
    'التقارير اليومية'=>[
        'dashboard'=>['لوحة التقارير','chart-bar'],'journal'=>['كشف الحركات اليومية','calendar-alt'],
        'cash_register'=>['جرد الصندوق','portfolio'],'account_ledger'=>['كشف حركة الحسابات','book-alt'],
        'receipts'=>['تقرير الإيصالات','media-text'],'cheques'=>['تقرير الشيكات','tickets-alt']],
    'التحصيل والذمم'=>[
        'collection'=>['تحصيل عقود العائلات','groups'],'family_balances'=>['كشف أرصدة العائلات','businessperson'],
        'family_statement'=>['كشف الحساب','media-spreadsheet'],'allocations'=>['تخصيصات الدفعات','networking'],
        'agreement_dues'=>['استحقاقات العقود الشهرية','calendar']],
    'الإقفال المالي'=>['fiscal'=>['الإقفال وترحيل الذمم','lock']],
];
if (class_exists('Olama_Reg_Reports_Desk')) {
    foreach (Olama_Reg_Reports_Desk::TITLES as $k=>$title)
        if ($k==='person' || (!$restricted && current_user_can('olama_view_cash_reports'))) $sections['المطابقة والتصدير']['desk_'.$k]=[$title,'analytics'];
}
$links = [];
$menu = [];
$active = '';
$crumb = '';
foreach ($groups as $group=>$items) {
    foreach ($items as $key=>$icon) {
        $slug = $key==='hub' ? $root : $root.'-'.$key;
        if (($restricted && $key==='financial-accounts') || !isset($pages[$slug])) continue;
        $links[$key] = [$pages[$slug],$icon,admin_url('admin.php?page='.$slug)];
        $menu[$group][] = $key;
        if ($page===$slug) { $active=$key; $crumb=$group; }
    }
}
$reportUrl = admin_url('admin.php?page='.$reports);
if (isset($pages[$reports])) {
    foreach ($sections as $group=>$items) {
        foreach ($items as $key=>[$label,$icon]) {
            if ($restricted && !in_array($key,['collection','family_balances','family_statement','agreement_dues','desk_person'],true)) continue;
            $args = ['report_tab'=>$key];
            if ($page===$reports && isset($_GET['year_id'])) $args['year_id']=absint($_GET['year_id']);
            $links[$key] = [$label,$icon,add_query_arg($args,$reportUrl)];
            $menu[$group][] = $key;
            if ($tab===$key) { $active=$key; $crumb=$group; }
        }
    }
}
$link = static function($key, $short='') use ($links,$active) {
    if (!isset($links[$key])) return;
    [$label,$icon,$url]=$links[$key];
    ?>
    <a href="<?= esc_url($url) ?>" <?= $key===$active?'aria-current="page"':'' ?>>
        <span class="dashicons dashicons-<?= esc_attr($icon) ?>" aria-hidden="true"></span><?= esc_html($short ?: $label) ?>
    </a>
    <?php
};
$user = wp_get_current_user();
?>
<div class="oin" dir="rtl" id="oin">
    <?php if ($modern): ?>
    <nav class="of-bar" aria-label="المالية">
    <strong dir="ltr">Olama Invoice</strong>
    <?php $link('home','الرئيسية'); $link('hub','لوحة الخدمات'); $link(isset($links['agreements'])?'agreements':'invoices','العقود والفواتير');
    $link('payments','السندات'); $link('cash-sessions','الصندوق'); $link($restricted?'collection':'dashboard','التقارير'); ?>
    <button type="button" data-oin="all" aria-keyshortcuts="/">بحث عن عائلة، طالب أو رقم سند　/</button>
    <?php if (isset($links['payments']) && current_user_can('olama_record_payments')): ?>
    <a class="of-primary" href="<?= esc_url($links['payments'][2].'&collect=1') ?>">قبض دفعة</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <div class="oin-top">
        <?php if (!$modern): ?>
        <strong dir="ltr"><svg aria-hidden="true" width="34" height="34" viewBox="0 0 34 34"><rect width="34" height="34" rx="9" fill="#ffbe57"/><path d="M9 25V8h16v17l-4-2-4 2-4-2zM13 13h8m-8 5h5" stroke="#142841" fill="none" stroke-width="2"/></svg>Olama Invoice</strong><?php endif; ?>
        <button type="button" data-oin="all" aria-haspopup="dialog"><span class="dashicons dashicons-menu" aria-hidden="true"></span>كل الأقسام</button>
        <?php if (!empty($year->year_name)) : ?><span class="oin-year" title="السنة النشطة" dir="ltr"><?= esc_html($year->year_name) ?> <?= class_exists("Olama_Reg_Fiscal_Year") && Olama_Reg_Fiscal_Year::closed(Olama_Reg_Fiscal_Year::active())?"🔒 مغلقة":"" ?></span><?php endif; ?>
        <?php if ($modern): $link('settings','الإعدادات'); else: ?>
        <button type="button" class="oin-search"  data-oin="all" aria-haspopup="dialog" aria-keyshortcuts="/">
            <span class="dashicons dashicons-search" aria-hidden="true"></span>ابحث عن صفحة أو تقرير<kbd>/</kbd>
        </button>
        <?php endif; if (isset($links['journal'])) : ?>
            <a class="oin-today" href="<?= esc_url(add_query_arg(['report_tab'=>'journal'],$reportUrl)) ?>"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>كشف اليوم</a>
        <?php endif; ?>
        <details class="oin-account">
            <summary><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?= esc_html($user->display_name) ?></summary>
            <div><a href="<?= esc_url(wp_logout_url(home_url('/'))) ?>">تسجيل الخروج</a></div>
        </details>
    </div>
    <?php if (!$modern): ?><nav class="oin-quick" aria-label="اختصارات المالية">
        <?php foreach (['hub','agreements','invoices','payments','collection','dashboard'] as $key) $link($key,$key==='dashboard'?'التقارير':''); ?>
    </nav>
    <?php endif; ?><div class="oin-context">
        <span>المالية　/　<?= esc_html($crumb) ?>　/　<b><?= esc_html($links[$active][0]??$pages[$page]) ?></b></span>
        <?php if (isset($links['dashboard'])) : ?>
            <button type="button" data-oin="reports" aria-haspopup="dialog">كل التقارير <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
        <?php endif; ?>
    </div>
    <dialog aria-labelledby="oin-title">
        <div class="oin-head"><strong id="oin-title">خريطة المالية</strong><button type="button" aria-label="إغلاق" class="oin-close">×</button></div>
        <input type="search" aria-label="بحث في القائمة" placeholder="عائلة، هاتف، طالب، فاتورة، عقد، سند أو صفحة" autocomplete="off">
        <nav aria-label="أقسام المالية"><div id="of-found" aria-live="polite"></div>
        <?php foreach ($menu as $group=>$keys) : ?>
            <section data-report="<?= isset($sections[$group])?'1':'0' ?>">
                <h3><?= esc_html($group) ?></h3>
                <?php foreach ($keys as $key) $link($key); ?>
            </section>
        <?php endforeach; ?>
        <p hidden role="status">لا توجد نتائج مطابقة.</p>
        </nav>
    </dialog>
    <noscript><details><summary>خريطة المالية</summary><?php foreach (array_keys($links) as $key) $link($key); ?></details></noscript>
</div>
