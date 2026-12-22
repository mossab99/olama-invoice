/* Customer audit. All rows have already been scoped by the reports endpoint. */
(function () {
    'use strict';
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({
        '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'
    }[c]));
    const money = n => Number(n).toFixed(2);
    const amount = row => row.impact == null ? 'غير متاح' : row.impact === 0 ? '—' :
        (row.impact > 0 ? '+' : '−') + money(Math.abs(row.impact) / 100);
    const normalize = s => String(s ?? '').toLowerCase().replace(/[٠-٩]/g, x => '٠١٢٣٤٥٦٧٨٩'.indexOf(x))
        .replace(/[أإآ]/g,'ا').replace(/[\u064b-\u065fـ]/g,'').trim();
    const categories = [
        ['all','كل العمليات', () => true],
        ['finance','مؤثرة على الذمة', r => !!r.impact],
        ['edit','تعديلات', r => /updated|changed|rescheduled|amendment|note_issued/.test(r.action)],
        ['cancel','إلغاءات وحذف', r => /cancelled|deleted/.test(r.action)],
        ['reverse','عمليات معكوسة', r => /reversed/.test(r.action)]
    ];
    const doc = link => {
        const name = '<bdi dir="ltr">' + escape(link.number) + '</bdi>';
        return link.url ? '<a target="_blank" rel="noopener noreferrer" href="' + escape(link.url) + '">' + name + '</a>' : name;
    };
    const fields = [
        ['kind','نوع المستند'],['label','الإجراء'],['actor','المستخدم'],['students','الطالب'],
        ['nature','طبيعة العقد'],['service','طبيعة الخدمة']
    ];
    const heads = ['التاريخ والوقت','الإجراء','المستند','المستخدم','الأثر على الذمة (د.أ)'];
    function rowHtml(r, i, print = false) {
        const color = r.impact > 0 ? 'up' : r.impact < 0 ? 'down' : 'neutral';
        const tag = /reversed/.test(r.action) ? 'reverse' : /cancelled|deleted/.test(r.action) ? 'cancel' :
            categories[2][2](r) ? 'edit' : 'normal';
        return '<tr><td><bdi dir="ltr">' + escape(r.date || 'غير مسجل').replace(' ', '<br>') + '</bdi></td>' +
            '<td><span class="oa-tag ' + tag + '">' + escape(r.label) + '</span>' +
            (r.summary ? '<small>' + escape(r.summary) + '</small>' : '') + '</td><td>' +
            (r.links[0] ? doc(r.links[0]) : '—') + '<small>' + escape(r.kind) + '</small></td>' +
            '<td>' + escape(r.actor) + '</td><td class="oa-value ' + color + '"><bdi dir="ltr">' + amount(r) + '</bdi></td>' +
            (print ? '' : '<td><button type="button" data-detail="' + i + '" aria-label="تفاصيل ' + escape(r.label) + '">التفاصيل</button></td>') + '</tr>';
    }
    function table(list,print = false) {
        return '<table><thead><tr>' + heads.map(s => '<th>' + s + '</th>').join('') +
            (print ? '' : '<th>التفاصيل</th>') + '</tr></thead><tbody>' +
            list.map((r,i) => rowHtml(r,i,print)).join('') + '</tbody></table>';
    }
    function details(dialog, r) {
        const props = [
            ['وقت التسجيل',r.date], ['المستخدم',r.actor], ['الحالة وقت العملية',r.status],
            ['قيمة المستند أو البند',r.value == null ? '' : money(r.value) + ' د.أ'],
            ['الأثر على الذمة',amount(r) + (r.impact ? ' د.أ' : '')],
            ['الطالب',r.students.join('، ')], ['الخدمة',r.service], ['طبيعة العقد',r.nature],
            ['السبب المدون',r.reason || 'غير مسجل'], ['مزامنة Oracle وقت العملية',r.sync], ['مزامنة Oracle حالياً',r.currentSync]
        ];
        dialog.innerHTML = '<header><div><small>' + (r.id ? 'عملية رقم ' + r.id : 'حالة محفوظة من آخر تحديث') +
            '</small><h2>' + escape(r.label) + '</h2></div><button type="button" data-close>إغلاق ×</button></header>' +
            '<dl>' + props.filter(p => p[1]).map(p => '<div><dt>' + p[0] + '</dt><dd>' + escape(p[1]) + '</dd></div>').join('') +
            '</dl><h3>المستندات المرتبطة</h3><div class="oa-links">' +
            r.links.map(l => '<span>' + escape(l.type) + ' ' + doc(l) + '</span>').join('') + '</div>' +
            '<h3>التغييرات المسجلة</h3>' +
            (r.changes.length ? '<table><thead><tr><th>الحقل</th><th>قبل</th><th>بعد</th></tr></thead><tbody>' +
            r.changes.map(line => '<tr>' + line.map(v => '<td>' + escape(v === '' ? '—' : v) + '</td>').join('') + '</tr>').join('') +
            '</tbody></table>' : '<p>لا تتوفر فروق محفوظة لهذه العملية.</p>') +
            '<p>الشرطة تعني عدم وجود قيمة مسجلة. المبالغ بالدينار الأردني.</p>';
        dialog.querySelector('[data-close]').onclick = () => dialog.close();
        dialog.showModal();
        dialog.scrollTop = 0;
    }
    function mount(root,data) {
        if (!root) return;
        if (data.failed) {
            root.textContent = 'تعذر تحميل السجل كاملاً. يرجى إعادة المحاولة.';
            return;
        }
        const rows = data.rows;
        const title = 'سجل العمليات · ملف ' + data.owner + ' · ' + data.year;
        const option = v => '<option value="' + escape(v) + '">' + escape(v) + '</option>';
        const select = ([key,label]) => {
            const values = [...new Set(rows.flatMap(r => r[key]).filter(Boolean))].sort((a,b) => a.localeCompare(b,'ar'));
            return '<label>' + label + '<select name="' + key + '"><option value="">الكل</option>' + values.map(option).join('') + '</select></label>';
        };
        root.innerHTML = '<header><h2>' + escape(title) + '</h2><div class="oa-tools">' +
            '<button type="button" data-export>تصدير Excel</button><button type="button" data-print>طباعة</button></div></header>' +
            '<div class="oa-stats"></div><form class="oa-form"><label class="oa-search">بحث<input type="search" name="q" placeholder="رقم المستند أو اسم الطالب أو وصف العملية"></label>' +
            '<label>من تاريخ<input type="date" name="from"></label><label>إلى تاريخ<input type="date" name="to"></label>' +
            '<label>الترتيب<select name="sort"><option value="latest">الأحدث أولاً</option><option value="oldest">الأقدم أولاً</option>' +
            '<option value="highest">الأكبر أثراً</option><option value="lowest">الأقل أثراً</option></select></label>' +
            '<details><summary>تصفية متقدمة</summary><div>' + fields.map(select).join('') +
            '<label>الأثر من (د.أ)<input name="min" type="number" min="0" step="0.01"></label>' +
            '<label>الأثر إلى (د.أ)<input name="max" type="number" min="0" step="0.01"></label>' +
            '<label>طبيعة الأثر<select name="sign"><option value="">الكل</option><option value="+">زيادة</option><option value="-">تخفيض</option>' +
            '<option value="0">دون أثر</option></select></label></div></details>' +
            '<div class="oa-tools"><button class="oa-primary" type="submit">تطبيق</button><button type="reset">مسح الفلاتر</button></div></form>' +
            '<p class="oa-message" role="status"></p><div class="oa-results"></div><nav aria-label="صفحات السجل"></nav>' +
            '<p class="oa-hint">+ زيادة المستحقات · − تخفيض المستحقات · — دون أثر مباشر على الذمة. نطاق المبلغ يعتمد على القيمة المطلقة للأثر. ' +
            'تتبع العمليات سنة المستند، وتُصنّف التسويات القديمة حسب تاريخ الإنشاء عند توفر حدود السنة.</p><dialog aria-label="تفاصيل العملية"></dialog>';
        const $ = selector => root.querySelector(selector);
        const form = $('form');
        let category = 'all', page = 1, filtered = [], slice = [];
        const size = 15;
        function draw(reset = true) {
            if (reset) page = 1;
            const f = Object.fromEntries(new FormData(form));
            const q = normalize(f.q);
            const invalid = (f.from && f.to && f.from > f.to) || (f.min && f.max && +f.min > +f.max) || !form.checkValidity();
            const base = invalid ? [] : rows.filter(r => {
                const date = r.date.slice(0,10);
                if ((f.from && date < f.from) || (f.to && date > f.to)) return false;
                if (fields.some(([k]) => f[k] && !(Array.isArray(r[k]) ? r[k].includes(f[k]) : r[k] === f[k]))) return false;
                if (f.sign && (r.impact == null || f.sign !== (r.impact > 0 ? '+' : r.impact < 0 ? '-' : '0'))) return false;
                const v = Math.abs(r.impact);
                if ((f.min || f.max) && (r.impact == null || (f.min && v < Math.round(f.min * 100)) || (f.max && v > Math.round(f.max * 100)))) return false;
                return !q || normalize([r.label,r.kind,r.summary,r.status,r.actor,r.reason,r.students,r.service,r.nature,r.sync,r.currentSync,r.id,
                    ...r.links.flatMap(l => [l.number,'#'+l.id]),...r.changes.flat()].join(' ')).includes(q);
            });
            $('.oa-stats').innerHTML = categories.map(([key,label,test]) =>
                '<button type="button" data-cat="' + key + '" aria-pressed="' + (key === category) + '">' +
                label + '<strong>' + base.filter(test).length + '</strong></button>').join('');
            filtered = base.filter(categories.find(c => c[0] === category)[2]).sort((a,b) => {
                const time = b.date.localeCompare(a.date) || b.id-a.id;
                if (f.sort === 'latest') return time;
                if (f.sort === 'oldest') return -time;
                if ((a.impact == null) !== (b.impact == null)) return a.impact == null ? 1 : -1;
                return (Math.abs(a.impact)-Math.abs(b.impact)) * (f.sort === 'highest' ? -1 : 1) || time;
            });
            const n = filtered.length, pages = Math.ceil(n/size);
            slice = filtered.slice((page-1)*size,page*size);
            $('.oa-message').textContent = invalid ? 'تحقق من ترتيب التواريخ ونطاق المبلغ.' :
                n ? 'عرض ' + ((page-1)*size+1) + '–' + Math.min(n,page*size) + ' من ' + n + ' عملية' :
                rows.length ? 'لا توجد عمليات مطابقة. جرّب مسح الفلاتر.' : 'لا توجد عمليات مسجلة لهذه الفترة.';
            $('.oa-results').innerHTML = n ? table(slice) : '';
            $('nav').innerHTML = pages <= 1 ? '' : '<button data-page="-1" ' + (page===1?'disabled':'') +
                '>السابق</button> صفحة ' + page + ' من ' + pages + ' <button data-page="1" ' + (page===pages?'disabled':'') + '>التالي</button>';
            $('[data-print]').disabled = $('[data-export]').disabled = !n;
        }
        form.onsubmit = e => { e.preventDefault(); draw(); };
        form.onreset = () => { category = 'all'; setTimeout(draw,0); };
        form.onchange = () => draw();
        form.oninput = e => { if (e.target.type === 'number') draw(); };
        form.elements.q.oninput = () => draw();
        root.onclick = event => {
            const btn = event.target.closest('button');
            if (!btn) return;
            const d = btn.dataset;
            if (d.cat) { category = d.cat; draw(); $('.oa-stats [aria-pressed=true]').focus({preventScroll:true}); }
            if (d.page) { page += Number(d.page); draw(false); }
            if ('detail' in d) details($('dialog'),slice[+d.detail]);
            if ('export' in d) exportExcel(title,filtered);
            if ('print' in d) {
                const w = window.open('','_blank');
                if (!w) { $('.oa-message').textContent = 'اسمح بالنوافذ المنبثقة للطباعة.'; return; }
                w.opener = null;
                w.document.write('<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>' + escape(title) +
                    '</title><style>body{font:12px Arial}table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;text-align:right;padding:7px}small{display:block}tr{break-inside:avoid}a{color:inherit;text-decoration:none}</style><h2>' +
                    escape(title) + '</h2><p>عدد العمليات ' + filtered.length + ' · + زيادة المستحقات · − تخفيض المستحقات · — دون أثر مباشر</p>' + table(filtered,true) + '</html>');
                w.document.close();
                w.focus();
                w.print();
            }
        };
        draw();
    }


    // Small uncompressed ZIP for the five OOXML parts. No external CDN or customer data uploads.
    function workbook(parts) {
        const enc = new TextEncoder(), entries = [], directory = [];
        const word = n => [n & 255, (n >>> 8) & 255];
        const long = n => [...word(n), ...word(n >>> 16)];
        let offset = 0, length = 0;
        for (const [path,xml] of Object.entries(parts)) {
            const name = enc.encode(path), bytes = enc.encode(xml);
            let crc = -1;
            for (const byte of bytes) {
                crc ^= byte;
                for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xedb88320 : 0);
            }
            const common = [20,0,0,0,0,0,0,0,33,0,...long(~crc),...long(bytes.length),...long(bytes.length),...word(name.length),0,0];
            const header = new Uint8Array([80,75,3,4,...common,...name]);
            const index = new Uint8Array([80,75,1,2,20,0,...common,0,0,0,0,0,0,0,0,0,0,...long(offset),...name]);
            entries.push(header,bytes);
            directory.push(index);
            offset += header.length + bytes.length;
            length += index.length;
        }
        const end = new Uint8Array([80,75,5,6,0,0,0,0,...word(directory.length),...word(directory.length),...long(length),...long(offset),0,0]);
        return new Blob([...entries,...directory,end],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
    }

    function exportExcel(title,rows) {
        const ns = 'http://schemas.openxmlformats.org/';
        const rel = ns + 'officeDocument/2006/relationships';
        const sheet = ns + 'spreadsheetml/2006/main';
        const records = [[title],[...heads,'نوع المستند','الطالب','السبب','التفاصيل','رقم العملية','التغييرات المسجلة','قيمة المستند أو البند','الحالة']];
        for (const r of rows) {
            records.push([r.date,r.label,r.links.map(l=>l.number).join(' / '),r.actor,
                r.impact == null ? 'غير متاح' : r.impact / 100,r.kind,r.students.join('، '),r.reason,r.summary,r.id || '',
                r.changes.map(([key,a,b])=> key + ' (' + (a || '—') + ' ← ' + (b || '—') + ')').join(' | '), r.value,r.status]);
        }
        // Explicit inline strings keep references and user-entered text out of formulas.
        const xml = records.map(row => '<row>' + row.map(v => typeof v === 'number' ?
            '<c><v>' + v + '</v></c>' : '<c t="inlineStr"><is><t>' +
            escape(String(v ?? '').slice(0,32767)).replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g,'') + '</t></is></c>').join('') + '</row>').join('');
        const link = (type,target) => '<Relationships xmlns="' + ns + 'package/2006/relationships"><Relationship Id="rId1" Type="' + rel + '/' + type + '" Target="' + target + '"/></Relationships>';
        const blob = workbook({
            '[Content_Types].xml':'<Types xmlns="' + ns + 'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels':link('officeDocument','xl/workbook.xml'),
            'xl/workbook.xml':'<workbook xmlns="' + sheet + '" xmlns:r="' + rel + '"><sheets><sheet name="سجل العمليات" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels':link('worksheet','worksheets/sheet1.xml'),
            'xl/worksheets/sheet1.xml':'<worksheet xmlns="' + sheet + '"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"><pane ySplit="2" topLeftCell="A3" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="13" width="26" customWidth="1"/></cols><sheetData>' + xml + '</sheetData><autoFilter ref="A2:M' + records.length + '"/></worksheet>'
        });
        const anchor = document.createElement('a');
        anchor.href = URL.createObjectURL(blob);
        anchor.download = 'سجل-العمليات.xlsx';
        anchor.click();
        setTimeout(() => URL.revokeObjectURL(anchor.href),30000);
    }
    window.OlamaAudit = {mount};
})();

