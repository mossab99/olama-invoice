(() => {
    const root = document.getElementById('oin');
    if (!root) return;
    const drawer = root.querySelector('dialog');
    const input = drawer.querySelector('input');
    const account = root.querySelector('details');
    const panel = account.querySelector('div');
    // Reuse signed links supplied by Olama Login and User Switching.
    const portal = document.querySelector('nav.ol-portal');
    if (portal?.querySelector('a')) panel.replaceChildren(portal);
    const notice = document.getElementById('user_switching');
    const back = notice?.querySelector('a[href*="switch_to_olduser"]');
    if (back) {
        if (!panel.querySelector('.ol-switch-back')) {
            back.classList.add('ol-switch-back');
            panel.prepend(back);
        }
        if (!new URLSearchParams(location.search).has('user_switched')) notice.hidden = true;
    }
    const normalize = s => s.toLowerCase().replace(/[أإآ]/g,'ا').replace(/[\u064B-\u065F]/g,'').trim();
    let reportsOnly = false;
    function filter() {
        const term = normalize(input.value);
        let count = 0;
        drawer.querySelectorAll('section').forEach(section => {
            const skip = reportsOnly && section.dataset.report !== '1';
            const title = section.querySelector('h3').textContent;
            let visible = false;
            section.querySelectorAll('a').forEach(link => {
                link.hidden = skip || !normalize(title+' '+link.textContent).includes(term);
                if (!link.hidden) { visible = true; count++; }
            });
            section.hidden = !visible;
        });
        drawer.querySelector('p').hidden = count > 0;
        drawer.querySelector('nav').scrollTop = 0;
    }
    function open(mode) {
        account.open = false;
        reportsOnly = mode === 'reports';
        drawer.querySelector('strong').textContent = reportsOnly ? 'كل التقارير' : 'خريطة المالية';
        input.value = '';
        filter();
        drawer.showModal();
        input.focus();
    }
    root.querySelectorAll('[data-oin]').forEach(btn => btn.addEventListener('click', () => open(btn.dataset.oin)));
    input.addEventListener('input', filter);
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            e.preventDefault();
            drawer.close();
            return;
        }
        if (e.key === 'Enter' && !e.isComposing) {
            e.preventDefault();
            drawer.querySelector('a:not([hidden])')?.click();
        }
    });
    drawer.querySelector('.oin-close').onclick = () => drawer.close();
    drawer.addEventListener('click', e => {
        if (e.target === drawer && e.clientX < drawer.getBoundingClientRect().left) drawer.close();
    });
    document.addEventListener('click', e => {
        if (!account.contains(e.target)) account.open = false;
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && account.open) {
            account.open = false;
            account.querySelector('summary').focus();
        }
        if (e.key !== '/' || e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey || drawer.open ||
            e.target.isContentEditable || e.target.closest('input,textarea,select,[role="textbox"],[role="dialog"],dialog')) return;
        e.preventDefault();
        open('all');
    });
})();
