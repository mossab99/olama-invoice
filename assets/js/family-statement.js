(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const {rows, bills, names, opening, from, to, student, family, standalone} = JSON.parse($('ledger').textContent);
    const money = cents => (cents / 100).toFixed(2);
    const sum = (list, fn = r => r.amount) => list.reduce((n, r) => n + fn(r), 0);
    const isPayment = r => ['payment', 'payment_reversal'].includes(r.type);
    const debit = r => Math.max(0, r.amount);
    const credit = r => Math.max(0, -r.amount);
    const byId = new Map(rows.filter(r => r.type === 'payment').map(r => [r.id, r]));
    // Suppress only exact, one-to-one reversals on the same invoice.
    for (const r of rows.filter(r => r.type === 'payment_reversal')) {
        const original = byId.get(r.original);
        if (original && !original.pair && original.invoice === r.invoice && original.amount === -r.amount) {
            original.pair = r;
            r.pair = original;
        }
    }
    const types = {
        agreement: ['فاتورة عقد', 'blue'], service: ['فاتورة خدمة', 'purple'],
        payment: ['سند قبض', 'green'], reversed: ['سند معكوس', 'muted'],
        payment_reversal: ['عكس قبض', 'red'], debit: ['إشعار مدين', 'red'], credit: ['إشعار دائن', 'green']
    };
    const kind = r => r.type === 'invoice' ? r.subtype : r.type === 'payment' && r.pair ? 'reversed' : r.type;
    const escape = value => {
        const text = document.createElement('span');
        text.textContent = value ?? '';
        return text.innerHTML;
    };
    const ref = entry => {
        const a = document.createElement(entry.url ? 'a' : 'bdi');
        if (entry.url) {
            a.href = entry.url;
            a.target = '_blank';
            a.rel = 'noopener';
            a.className = 'ref';
        }
        a.dir = 'ltr';
        a.textContent = entry.ref;
        return a.outerHTML;
    };
    const num = (value, cls = '') => `<td dir="ltr" class="${cls}">${value === null ? '—' : money(value)}</td>`;
    const tag = (text, cls) => `<span class="tag ${cls}">${escape(text)}</span>`;
    function table(title, heads, body, foot) {
        return `<section><h2>${title}</h2><div class="scroll"><table>
            <thead><tr>${heads.map(h => '<th>' + h + '</th>').join('')}</tr></thead>
            <tbody>${body.join('') || '<tr><td colspan="7">لا توجد حركات مطابقة.</td></tr>'}</tbody>
            <tfoot><tr>${foot}</tr></tfoot></table></div></section>`;
    }
    function options(id, first, fields) {
        $(id).add(new Option(first, ''));
        for (const [key, value] of Object.entries(fields)) $(id).add(new Option(value, key));
    }
    options('child', 'جميع الطلاب', names);
    options('inv', 'جميع الفواتير', Object.fromEntries(Object.entries(bills).map(([k,b]) => [k,b.ref])));
    options('kind', 'كل الحركات', Object.fromEntries(Object.entries(types).map(([k,v]) => [k,v[0]])));
    $('child').parentElement.hidden = !family;
    if (!family) $('simple').textContent = 'كشف العميل';
    if (student && family) {
        if (!Object.hasOwn(names, student)) $('child').add(new Option(student, student));
        $('child').value = student;
    }
    $('from').value = from;
    $('to').value = to;
    let full = standalone;
    function render() {
        $('simple').classList.toggle('active', !full);
        $('full').classList.toggle('active', full);
        $('mode').textContent = full ? 'كشف محاسبي تفصيلي' : (family ? 'كشف مبسّط لولي الأمر' : 'كشف مبسّط للعميل');
        const start = $('from').value, end = $('to').value;
        const child = $('child').value, invoice = $('inv').value;
        const filter = $('kind').value, q = $('search').value.trim().toLowerCase();
        const scoped = !!(child || invoice);
        const matches = b => !child || b.students.includes(child);
        $('period').textContent = [start || 'البداية', end || 'نهاية الفترة', child && $('child').selectedOptions[0].text,
            invoice && bills[invoice].ref].filter(Boolean).join(' · ');
        const error = start && end && start > end ? 'تاريخ البداية بعد تاريخ النهاية.'
            : invoice && !matches(bills[invoice]) ? 'الفاتورة لا تتبع الطالب المختار.' : '';
        $('error').textContent = error;
        for (const id of ['excel','printFull','printSimple']) $(id).disabled = !!error;
        if (error) {
            $('report').replaceChildren();
            return;
        }
        const all = rows.filter(r => (!invoice || String(r.invoice) === invoice)
            && matches(bills[r.invoice]) && (!end || r.date <= end));
        const period = all.filter(r => !start || r.date >= start);
        const inPeriod = new Set(period);
        const previous = scoped ? 0 : opening;
        const initial = previous + sum(all) - sum(period);
        const billed = sum(period, r => isPayment(r) ? 0 : r.amount);
        const paid = sum(period, r => isPayment(r) ? -r.amount : 0);
        const closing = initial + billed - paid;
        const shown = period.filter(r => full || !inPeriod.has(r.pair));
        let balance = initial;
        const movements = [];
        for (const r of shown) {
            balance += r.amount;
            const bill = bills[r.invoice];
            const original = byId.get(r.original);
            const students = family ? bill.students.map(s => names[s]).join('، ') : '';
            const description = r.type === 'invoice' ? [bill.name, students].filter(Boolean).join(' · ') :
                [r.description, r.type === 'payment_reversal' && original?.ref, bill.ref, students].filter(Boolean).join(' · ');
            if (filter && filter !== kind(r)) continue;
            if (q && ![r.ref, bill.ref, description].join(' ').toLowerCase().includes(q)) continue;
            movements.push({r, description, balance});
        }
        const cards = [
            ['الرصيد الافتتاحي', initial, 'blue'], ['صافي فواتير الفترة', billed, 'purple'],
            ['صافي المقبوضات', paid, 'green'], ['الرصيد الختامي', closing, closing > 0 ? 'red' : 'green']
        ];
        let html = '<div class="cards">' + cards.map(([t,v,c]) =>
            `<div class="card ${c}">${t}<b dir="ltr">${money(v)}</b></div>`).join('') + '</div>';
        const due = initial + billed;
        if (due > 0 && paid >= 0) {
            html += `<div class="line"><small>نسبة السداد من الرصيد الافتتاحي وفواتير الفترة</small>
                <b class="green">${(100 * paid / due).toFixed(1)}%</b></div><progress value="${paid}" max="${due}"></progress>`;
        }
        if (scoped) html += '<p class="note">الأرصدة للفواتير المختارة فقط، دون الرصيد المرحّل للعائلة.</p>';
        if (child && all.some(r => bills[r.invoice].students.length > 1)) {
            html += '<p class="note">يشمل الكشف الفواتير المشتركة بكامل قيمتها وحركاتها.</p>';
        }
        const totals = new Map();
        for (const r of all) {
            if (!totals.has(r.invoice)) totals.set(r.invoice, {net:0, received:0});
            const t = totals.get(r.invoice);
            if (isPayment(r)) t.received -= r.amount;
            else t.net += r.amount;
        }
        const list = [];
        let net = 0, received = 0;
        for (const [id, t] of totals) {
            const b = bills[id], left = t.net - t.received;
            net += t.net;
            received += t.received;
            const status = left < 0 ? tag('رصيد دائن','green') : !left ? tag('مسددة','green')
                : t.received ? tag('سداد جزئي','purple') : tag('غير مسددة','red');
            list.push(`<tr><td>${ref(b)}</td><td>${escape(b.name)}</td>
                <td>${family ? escape(b.students.map(s => names[s]).join('، ')) : '—'}</td>
                ${num(t.net)}${num(t.received,'green')}${num(left,left > 0 ? 'red' : 'green')}<td>${status}</td></tr>`);
        }
        if (previous) list.push(`<tr><td colspan="5">رصيد السنوات السابقة</td>${num(previous)}<td></td></tr>`);
        html += table('أرصدة الفواتير حتى نهاية الفترة', ['الفاتورة','الخدمة','الطالب','الصافي','المدفوع','المتبقي','الحالة'],
            list, '<td colspan="3">الإجمالي التراكمي</td>' + num(net) + num(received) + num(net - received + previous) + '<td></td>');
        if (shown.length < period.length) html += `<p class="note">أُخفيت عمليات قبض مع قيود عكسها المتعادلة (${(period.length-shown.length)/2}). تظهر في الكشف المحاسبي.</p>`;
        if (filter || q) html += `<p class="note">تصفية السجل فقط · ${escape($('kind').selectedOptions[0].text)} ${escape(q)} · الرصيد يشمل جميع حركات الفترة.</p>`;
        const visible = movements.map(m => m.r);
        html += table('سجل الحركات المالية · ' + visible.length,
            ['التاريخ','نوع الحركة','المرجع','البيان',full?'مدين':'زيادة الذمة',full?'دائن':'تخفيض الذمة','الرصيد'],
            movements.map(({r, description, balance}) => `<tr><td dir="ltr">${escape(r.date)}</td>
                <td>${tag(...types[kind(r)])}</td><td>${ref(r)}</td><td>${escape(description)}</td>
                ${num(debit(r)||null,'red')}${num(credit(r)||null,'green')}${num(balance)}</tr>`),
            '<td colspan="4">إجمالي الحركات المعروضة</td>' + num(sum(visible,debit)) + num(sum(visible,credit)) + num(filter || q ? null : closing));
        if (full) {
            const audit = [['المدين',sum(period,debit)],['الدائن',sum(period,credit)],
                ['عكس القبض',sum(period,r=>r.type==='payment_reversal'?r.amount:0)],['صافي المقبوضات',paid],
                ['الرصيد الختامي',closing],['فرق المطابقة',balance-(net-received+previous)]];
            html += '<details open><summary>المطابقة المحاسبية للفترة</summary><div class="line">' +
                audit.map(([t,v])=>`<div><small>${t}</small><br><b dir="ltr">${money(v)}</b></div>`).join('') + '</div></details>';
        }
        $('report').innerHTML = html;
    }
    function mode(value) {
        full = value;
        render();
    }
    $('simple').onclick = () => mode(false);
    $('full').onclick = () => mode(true);
    document.querySelector('.tools').oninput = render;
    $('reset').onclick = () => {
        document.querySelectorAll('input,select').forEach(x => x.value = '');
        render();
    };
    function printMode(value) {
        const before = full;
        mode(value);
        window.addEventListener('afterprint', () => mode(before), {once:true});
        window.print();
    }
    $('printSimple').onclick = () => printMode(false);
    $('printFull').onclick = () => printMode(true);
    $('excel').onclick = () => {
        const xmlText = s => escape(s).replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g,'');
        const row = cells => '<Row>' + cells.map(x => '<Cell><Data ss:Type="' +
            (/^-?\d+\.\d{2}$/.test(x) ? 'Number' : 'String') + '">' + xmlText(x) + '</Data></Cell>').join('') + '</Row>';
        const sheets = Array.from(document.querySelectorAll('table'), (table,i) => {
            let content = row([document.querySelector('h1').textContent, $('identity').textContent, $('mode').textContent, $('period').textContent]);
            content += row(Array.from(document.querySelectorAll('.card'), c => c.firstChild.textContent));
            content += row(Array.from(document.querySelectorAll('.card b'), c => c.textContent));
            if (i) content += row([$('kind').selectedOptions[0].text, $('search').value]);
            for (const tr of table.rows) {
                content += row(Array.from(tr.cells).flatMap(c => [c.textContent.trim(), ...Array(c.colSpan-1).fill('')]));
            }
            return '<Worksheet ss:Name="' + (i ? 'الحركات' : 'الفواتير') + '"><Table>' +
                '<Column ss:Width="145"/>'.repeat(7) + content + '</Table>' +
                '<WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><DisplayRightToLeft/></WorksheetOptions></Worksheet>';
        });
        const xml = '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>' +
            '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' +
            sheets.join('') + '</Workbook>';
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([xml], {type:'application/xml'}));
        a.download = 'statement.xml';
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 1500);
    };
    render();
    if (window.frameElement) {
        new ResizeObserver(() => {
            if (window.frameElement) window.frameElement.style.height = Math.ceil(document.querySelector('main').getBoundingClientRect().height + 4) + 'px';
        }).observe(document.querySelector('main'));
    }
})();