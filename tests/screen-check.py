from pathlib import Path
from playwright.sync_api import sync_playwright
import sys,re
folder=Path(sys.argv[1])
assert re.fullmatch('olama-gate-[a-f0-9]{12}',folder.parent.name) and folder.name=='ui'
base=folder.parent/'plugins/olama-invoice/assets'
def luminance(hexcolor):
    rgb=[int(hexcolor[i:i+2],16)/255 for i in (0,2,4)]
    return sum(w*(v/12.92 if v<=0.04045 else ((v+.055)/1.055)**2.4) for v,w in zip(rgb,[.2126,.7152,.0722]))
for fg,bg in [('14263f','f5a623'),('ffffff','12304f'),('55657a','f3f6f9'),('0d5a42','dff1e9'),('a33a16','fdece4')]:
    a,b=sorted([luminance(fg),luminance(bg)])
    assert (b+.05)/(a+.05)>=4.5
files=list(folder.glob('*.html'))
assert len(files)==18
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=r'C:\Program Files\Google\Chrome\Application\chrome.exe',headless=True)
    page=browser.new_page()
    page.route('**/*',lambda route:route.continue_() if route.request.url.startswith('file:') else route.abort())
    page.set_default_timeout(2500)
    errors=[]
    css=''.join('<link rel="stylesheet" href="'+(base/'css'/name).as_uri()+'">' for name in ['olama-reg.css','invoice-nav.css','os-hub.css','finance.css'])
    for file in files:
        source=re.sub(r'<script\b.*?</script>','',file.read_text(encoding='utf-8'),flags=re.S|re.I)
        out=folder/'preview.htm'
        out.write_text('<!doctype html><html dir="rtl" lang="ar"><meta charset="UTF-8">'+css+'<body class="wp-admin"><main id="wpbody">'+source+'</main><script src="'+(base/'js/invoice-nav.js').as_uri()+'"></script></body></html>',encoding='utf-8')
        page.goto(out.as_uri())
        for width in [390,768,1366]:
            page.set_viewport_size({'width':width,'height':900})
            if page.evaluate('document.documentElement.scrollWidth')>width+2:errors.append((file.name,width,page.evaluate('document.documentElement.scrollWidth')))
            assert page.evaluate("getComputedStyle(document.body).direction")=='rtl'
        page.keyboard.press('/')
        assert page.locator('dialog input').evaluate('e=>e===document.activeElement')
        page.keyboard.press('Escape')
        assert not page.locator('dialog').is_visible()
        page.emulate_media(media='print')
        assert not page.locator('#oin').is_visible()
        assert len(page.pdf(format='A4'))>1000
        page.emulate_media(media='screen')
    browser.close()
    assert not errors,errors
print('PASS 18 rendered views x 3 widths, RTL, search focus, Escape, print generation and palette contrast')
