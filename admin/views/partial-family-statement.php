<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>كشف الحساب | <?php echo esc_html($entity['uid']); ?></title>
<style>

*{box-sizing:border-box}
body{margin:0;background:#f1f4f9;color:#192f4d;font:14px/1.6 Tahoma,Arial}
main{max-width:1140px;margin:auto;padding:8px}
header,nav,.line,.tools,footer{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
header{border-top:5px solid #ed991f;padding:20px 0}
h1,h2,p{margin:0}
h1{font-size:23px}
h2{font-size:16px}
small,label,.muted{color:#546682;font-size:12px}
button,input,select{font:inherit;border:1px solid #d4dce8;border-radius:7px;padding:7px 11px;background:white;color:inherit;cursor:pointer}
button:hover,button:focus{border-color:#6750af}
.active,.primary{background:#493991;color:white;border-color:#493991}
section,details,.card,.tools{background:white;border:1px solid #dfe5ee;border-radius:12px;padding:16px;margin:14px 0}
.tools{align-items:end;gap:8px}
.tools label{flex:1}
.tools select,.tools input{display:block;width:100%;margin-top:4px;min-width:120px;font-size:13px}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
.card{margin:0;border-right:4px solid currentColor}
.card b{display:block;font-size:23px;font-family:Arial}
.card b:after{content:' د.أ';font:12px Tahoma}
.green{color:#087656}
.red{color:#b42e43}
.purple{color:#6143ae}
.blue{color:#175db3}
progress{width:100%;accent-color:#138864;height:10px}
table{min-width:760px;width:100%;border-collapse:collapse;font-size:13px;overflow-wrap:anywhere;font-variant-numeric:tabular-nums;text-align:right}
th,td{padding:9px;border-bottom:1px solid #e8edf3}
th,tfoot{background:#f3f6fb;color:#314665;font-weight:bold}
td[dir=ltr],th.num{text-align:center}
tbody tr:hover{background:#faf9ff}
section h2{margin-bottom:9px}
.scroll{overflow:auto}
.tag{border-radius:5px;padding:3px 7px;font-size:12px;background:#f3f5fa;font-weight:bold}
.green.tag{background:#e7f7f1}
.red.tag{background:#ffedef}
.purple.tag{background:#f1eefe}
.blue.tag{background:#eaf3ff}
.ref{border:0;background:none;color:#3956a3;padding:0;text-decoration:underline;text-underline-offset:3px;font:12px Arial}
.ref:hover{color:#943368}
summary{cursor:pointer;font-weight:bold}
.note{font-size:12px;margin-top:6px;color:#596981}
dialog{border:0;border-radius:14px;color:inherit;padding:24px;min-width:min(400px,92vw)}
dialog::backdrop{background:#14274277}
dialog p{margin:12px 0}
footer{font-size:12px;color:#546682}
#error{color:#af192f}
 [hidden]{display:none!important}

@media(max-width:740px){.cards{grid-template-columns:1fr 1fr}
.card b{font-size:19px}
main{margin:8px auto;padding:0 8px}
.card,section{padding:10px}
}

@page{size:A4 portrait;margin:10mm}

@media print{table{min-width:0}body{background:white;font-size:9pt}
main{margin:0;padding:0}
nav,.tools,dialog,.noPrint{display:none!important}
.cards{grid-template-columns:repeat(4,1fr);gap:2mm}
.card,section,details{padding:2mm;border-radius:0;margin:2mm 0}
header{padding:2mm 0}
h1{font-size:14pt}
h2,.card b{font-size:11pt}
th,td{padding:1mm}
.scroll{overflow:visible}
table,.ref,.tag,small,.note,footer{font:8.5pt/1.45 Arial;white-space:normal}
.tag{padding:0}
.ref{text-decoration:none}
tr,.cards,details{break-inside:avoid}
thead{display:table-header-group}
tfoot{display:table-row-group}
h2{break-after:avoid}
*{print-color-adjust:exact}
}


.scroll td:nth-child(3),.scroll td:nth-child(4){max-width:245px}
td[dir=ltr],.ref{white-space:nowrap}
@media print{.scroll td:nth-child(3),.scroll td:nth-child(4){max-width:48mm}.ref{white-space:normal}}
</style>
</head>
<body>
<main>
<header>
    <div>
        <small><?php echo esc_html($school['school_name_ar'] ?? get_bloginfo('name')); ?> / <?php echo esc_html($year ? (Olama_Reg_Academic_Year_Context::core_study_year($year) ?: $year) : 'جميع السنوات'); ?></small>
        <h1>كشف حساب <?php echo $payload['family'] ? 'العائلة' : 'العميل'; ?> <bdi><?php echo esc_html($entity['uid']); ?></bdi></h1>
        <div id="identity"><?php echo esc_html($entity['name']); ?></div>
    </div>
    <div><b class="purple" id="mode"></b><p id="period"></p><small>المبالغ بالدينار الأردني</small></div>
</header>
<nav><div><button id="simple">كشف ولي الأمر</button>
 <button id="full">الكشف المحاسبي</button>
</div><div><button id="excel">تصدير Excel</button>
 <button id="printSimple">طباعة مبسطة</button>
 <button class="primary" id="printFull">طباعة تفصيلية</button>
</div></nav>
<div class="tools"><label>الطالب<select id="child"></select></label>
<label>الفاتورة<select id="inv"></select></label>
<label>من تاريخ<input id="from" type="date"></label>
<label>إلى تاريخ<input id="to" type="date"></label>
<label>نوع الحركة<select id="kind"></select></label>
<label>بحث<input type="search" placeholder="السند أو الفاتورة" id="search"></label>
<button id="reset">مسح</button>
</div>
<div id="error" role="alert"></div><div id="report" aria-live="polite"></div>

<footer>تاريخ الإصدار <bdi><?php echo esc_html(current_time('Y-m-d H:i')); ?></bdi></footer>
</main>
<script type="application/json" id="ledger"><?php echo wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<script src="<?php echo esc_url(OLAMA_REG_URL . 'assets/js/family-statement.js?v=' . filemtime(OLAMA_REG_PATH . 'assets/js/family-statement.js')); ?>"></script>
</body></html>