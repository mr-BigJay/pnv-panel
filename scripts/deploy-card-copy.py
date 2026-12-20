import os, tempfile, shutil, subprocess
from pathlib import Path
root = Path('/var/www/html')
old = "document.getElementById('copyCardBtn').addEventListener('click', function(){\n    const raw = (selectedCardInput && selectedCardInput.value) || payCardNumber.textContent.replace(/\\s+/g, '');\n    copyText(String(raw).replace(/\\D+/g, ''), 'شماره کارت کپی شد');\n});".encode()
new = "<?php require __DIR__ . '/assets/js/card-copy.js'; ?>".encode()
js = "// Shared by the buy and renewal checkout.\n(() => {\n    const button = document.getElementById('copyCardBtn');\n    const status = document.createElement('span');\n    status.setAttribute('role', 'status');\n    status.dir = 'rtl';\n    button.style.position = 'relative';\n    status.style.cssText = 'position:absolute;left:0;bottom:calc(100% + 6px);white-space:nowrap;pointer-events:none;border-radius:10px;padding:4px 10px;font:700 12px OrbitFa,Tahoma,sans-serif;opacity:0;transition:opacity .15s';\n    button.append(status);\n    let timer, attempt = 0;\n    function clear() {\n        attempt++;\n        clearTimeout(timer);\n        status.style.opacity = '0';\n        button.style.background = '';\n        button.style.color = '';\n        button.removeAttribute('data-card-feedback');\n        timer = setTimeout(() => { status.textContent = ''; }, 160);\n    }\n    const number = () => String((selectedCardInput && selectedCardInput.value) ||\n        payCardNumber.textContent).replace(/\\D+/g, '');\n    new MutationObserver(clear).observe(payCardNumber, {childList:true, characterData:true, subtree:true});\n    button.addEventListener('click', async () => {\n        clear();\n        const token = attempt;\n        const value = number();\n        if (!value) return;\n        let ok = false;\n        try {\n            await navigator.clipboard.writeText(value);\n            ok = true;\n        } catch {\n            if (token !== attempt || number() !== value) return;\n            const field = document.createElement('textarea');\n            field.value = value;\n            field.readOnly = true;\n            field.style.cssText = 'position:fixed;top:0;left:0;opacity:0;font-size:16px';\n            document.body.append(field);\n            try {\n                field.select();\n                field.setSelectionRange(0, value.length);\n                ok = document.execCommand('copy');\n            } catch { ok = false; }\n            finally { field.remove(); button.focus({preventScroll:true}); }\n        }\n        if (token !== attempt || number() !== value) return;\n        clearTimeout(timer);\n        status.style.background = ok ? '#83edab' : '#fee2e2';\n        status.style.color = ok ? '#072e19' : '#7f1d1d';\n        status.textContent = ok ? '✓ کپی شد' : 'کپی نشد';\n        status.style.opacity = '1';\n        button.dataset.cardFeedback = ok ? 'ok' : 'error';\n        if (ok) {\n            button.style.background = '#83edab';\n            button.style.color = '#072e19';\n        }\n        timer = setTimeout(clear, 1150);\n    });\n})();\n".encode()
changes = {}
original = {}
for rel in ['assets/js/card-copy.js','buy.php','renew.php']:
    p = root/rel
    if p.resolve()!=p or p.is_symlink(): raise SystemExit('STOP unsafe path '+rel)
    before = p.read_bytes() if p.exists() else None
    if rel.endswith('.js'):
        if before == js: continue
        if before is not None: raise SystemExit('STOP existing '+rel)
        result = js
    else:
        text = before.replace(b'\r\n',b'\n')
        if text.count(new)==1 and old not in text: continue
        if text.count(old)!=1 or new in text: raise SystemExit('STOP incompatible '+rel)
        result = text.replace(old,new)
        if b'\r\n' in before: result=result.replace(b'\n',b'\r\n')
        subprocess.run(['php','-l'],input=result,check=True)
    changes[p]=result
    original[p]=before
if not changes: print('Already installed'); raise SystemExit
backup=Path(tempfile.mkdtemp(prefix='pnv-card-',dir='/root'))
for p,content in original.items():
    if content is not None:
        shutil.copy2(p,backup/p.name)
        if (backup/p.name).read_bytes()!=content: raise SystemExit('STOP changed file')
print('BACKUP',backup)
def put(p,data):
    if data is None: p.unlink(); return
    fd,tmp=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(data)
            if p.exists():
                st=p.stat()
                os.fchown(fd,st.st_uid,st.st_gid)
                os.fchmod(fd,st.st_mode&0o777)
            else: os.fchmod(fd,0o644)
        os.replace(tmp,p)
    finally:
        if os.path.exists(tmp): os.unlink(tmp)
done=[]
try:
    for p,data in changes.items():
        if (p.read_bytes() if p.exists() else None)!=original[p]: raise SystemExit('STOP changed '+str(p))
        put(p,data)
        done.append(p)
        subprocess.run(['runuser','-u','www-data','--','test','-r',str(p)],check=True)
        if p.read_bytes()!=data: raise SystemExit('STOP verification')
except BaseException:
    for p in reversed(done): put(p,original[p])
    raise
print('CARD COPY FIX OK')
