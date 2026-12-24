<?php
defined('ABSPATH') || exit;
// $pages is the permission-filtered WordPress menu captured during registration.
$root = 'olama-registration';
$reports = $root.'-reports';
$year = Olama_Reg_Academic_Year_Context::current();
$tab = $page === $reports ? sanitize_key($_GET['report_tab'] ?? 'dashboard') : '';
$groups = [
    'الخدمات والعملاء'=>['hub'=>'store','contacts'=>'groups'],
    'العقود والفوترة'=>['agreements'=>'media-document','invoices'=>'media-text','fees'=>'list-view'],
    'القبض والحسابات'=>['payments'=>'money-alt','custom-payments'=>'plus-alt2','financial-accounts'=>'bank',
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
$links = [];
$menu = [];
$active = '';
$crumb = '';
foreach ($groups as $group=>$items) {
    foreach ($items as $key=>$icon) {
        $slug = $key==='hub' ? $root : $root.'-'.$key;
        if (!isset($pages[$slug])) continue;
        $links[$key] = [$pages[$slug],$icon,admin_url('admin.php?page='.$slug)];
        $menu[$group][] = $key;
        if ($page===$slug) { $active=$key; $crumb=$group; }
    }
}
$reportUrl = admin_url('admin.php?page='.$reports);
if (isset($pages[$reports])) {
    foreach ($sections as $group=>$items) {
        foreach ($items as $key=>[$label,$icon]) {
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
    <div class="oin-top">
        <strong dir="ltr"><svg aria-hidden="true" width="34" height="34" viewBox="0 0 34 34"><rect width="34" height="34" rx="9" fill="#ffbe57"/><path d="M9 25V8h16v17l-4-2-4 2-4-2zM13 13h8m-8 5h5" stroke="#142841" fill="none" stroke-width="2"/></svg>Olama Invoice</strong>
        <button type="button" data-oin="all" aria-haspopup="dialog"><span class="dashicons dashicons-menu" aria-hidden="true"></span>كل الأقسام</button>
        <?php if (!empty($year->year_name)) : ?><span class="oin-year" title="السنة النشطة" dir="ltr"><?= esc_html($year->year_name) ?></span><?php endif; ?>
        <button type="button" class="oin-search" data-oin="all" aria-haspopup="dialog" aria-keyshortcuts="/">
            <span class="dashicons dashicons-search" aria-hidden="true"></span>ابحث عن صفحة أو تقرير<kbd>/</kbd>
        </button>
        <?php if (isset($links['journal'])) : ?>
            <a class="oin-today" href="<?= esc_url(add_query_arg(['report_tab'=>'journal'],$reportUrl)) ?>"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>كشف اليوم</a>
        <?php endif; ?>
        <details class="oin-account">
            <summary><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?= esc_html($user->display_name) ?></summary>
            <div><a href="<?= esc_url(wp_logout_url(home_url('/'))) ?>">تسجيل الخروج</a></div>
        </details>
    </div>
    <nav class="oin-quick" aria-label="اختصارات المالية">
        <?php foreach (['hub','agreements','invoices','payments','collection','dashboard'] as $key) $link($key,$key==='dashboard'?'التقارير':''); ?>
    </nav>
    <div class="oin-context">
        <span>المالية　/　<?= esc_html($crumb) ?>　/　<b><?= esc_html($links[$active][0]??$pages[$page]) ?></b></span>
        <?php if (isset($links['dashboard'])) : ?>
            <button type="button" data-oin="reports" aria-haspopup="dialog">كل التقارير <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
        <?php endif; ?>
    </div>
    <dialog aria-labelledby="oin-title">
        <div class="oin-head"><strong id="oin-title">خريطة المالية</strong><button type="button" aria-label="إغلاق" class="oin-close">×</button></div>
        <input type="search" aria-label="بحث في القائمة" placeholder="اسم الصفحة أو التقرير" autocomplete="off">
        <nav aria-label="أقسام المالية">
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
