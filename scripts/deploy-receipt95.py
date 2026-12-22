#!/usr/bin/env python3
"""PR 95 targeted deployment for server3. No database or financial changes."""
import sys, os, re, json, shutil, tempfile, subprocess, hashlib, fcntl
from pathlib import Path
ROOT = Path('/var/www/html')
HOME = Path('/root')
LAST = HOME/'pnv95-last'
FILES = {'checkout_receipt_lib.php': '<?php\n// The receipt is browser telemetry only. Never write to the order or payment stores.\nfunction checkoutReceiptPath(array $order): string {\n    $key = hash(\'sha256\', serialize([$order[\'user\'], $order[\'id\'], $order[\'created_at\'] ?? 0]));\n    return xuiLocksDir() . \'/checkout-\' . $key . \'.json\';\n}\n\nfunction checkoutReceiptRecord(?array $order, string $user, string $event, string $kind): bool {\n    if (!$order || $user === \'\' || ($order[\'user\'] ?? \'\') !== $user ||\n        empty($order[\'id\']) || ($order[\'status\'] ?? \'\') !== \'paid\' ||\n        !in_array($event, [\'displayed\',\'returned\'], true)) return false;\n\n    if (($order[\'type\'] ?? \'\') === \'خرید\') {\n        $expected = \'purchase\';\n    } elseif (($order[\'type\'] ?? \'\') === \'تمدید\') {\n        $public = instantPayPublicView($order);\n        $expected = ($public[\'renew_outcome\'] ?? \'\') === \'reserved\' ? \'reserved\' : \'renewal\';\n    } else return false;\n    if ($kind !== $expected) return false;\n\n    $path = checkoutReceiptPath($order);\n    $lock = @fopen(xuiLocksDir().\'/checkout-receipts.lock\', \'c\');\n    if (!$lock) throw new RuntimeException();\n    try {\n        if (!flock($lock, LOCK_EX)) throw new RuntimeException();\n        $data = is_file($path) ? json_decode(file_get_contents($path), true) : [];\n        if (!is_array($data)) throw new RuntimeException();\n        if (isset($data[$kind][$event])) return true;\n        $data[$kind][$event] = time();\n        $tmp = $path.\'.tmp\';\n        $json = json_encode($data, JSON_THROW_ON_ERROR);\n        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) {\n            @unlink($tmp);\n            throw new RuntimeException();\n        }\n        return true;\n    } finally { fclose($lock); }\n}\n\nfunction checkoutReceiptData(array $row): array {\n    if (trim($row[6] ?? \'\') !== \'تایید شد\' || !function_exists(\'instantPayOrderBindsCsv\')) return [];\n    static $index = null;\n    if ($index === null) {\n        $index = [];\n        foreach (instantPayLoad() as $o) {\n            if (is_array($o)) $index[(int)($o[\'created_at\'] ?? 0)][] = $o;\n        }\n    }\n    $matches = [];\n    foreach ($index[(int)($row[8] ?? 0)] ?? [] as $o) {\n        if (instantPayOrderBindsCsv($o,$row)) $matches[] = $o;\n    }\n    if (count($matches) !== 1) return [];\n    $order = $matches[0];\n    $path = checkoutReceiptPath($order);\n    $data = is_file($path) ? json_decode(@file_get_contents($path) ?: \'{}\', true) : [];\n\n    return is_array($data) ? $data : [];\n}\n\nfunction checkoutReceiptBadge(array $row): string {\n    $data = checkoutReceiptData($row);\n    $html = \'<small class="pnvReceipt" dir="ltr">\';\n    foreach ([\'displayed\'=>[\'index\',\'نمایش پیام مرحله سوم\'], \'returned\'=>[\'check\',\'کلیک روی بازگشت مرحله سوم\']] as $event=>[$name,$label]) {\n        $times = [];\n        foreach ([\'reserved\'=>\'رزرو\',\'renewal\'=>\'تمدید\',\'purchase\'=>\'خرید\'] as $kind=>$type) {\n            $at = $data[$kind][$event] ?? null;\n            if (is_int($at) && $at > 0) $times[$at] = $type;\n        }\n        $title = $label.\' · ثبت نشده\';\n        if ($times) {\n            $at = min(array_keys($times));\n            $clock = (new DateTimeImmutable(\'@\'.$at))->setTimezone(new DateTimeZone(\'Asia/Tehran\'));\n            $title = $label.\' · \'.$times[$at].\' · \'.$clock->format(\'Y/m/d H:i:s\');\n        }\n        $html .= \'<span role="checkbox" aria-readonly="true" aria-checked="\'.($times ? \'true\' : \'false\')\n            .\'" aria-label="\'.$name.\' · \'.$title.\'" title="\'.$title.\'">\'.$name.\'</span>\';\n    }\n    return $html.\'</small>\';\n}\n', 'checkout-receipt.php': "<?php\nheader('Cache-Control: no-store');\nif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||\n    ($_SERVER['HTTP_X_CHECKOUT_RECEIPT'] ?? '') !== '1' ||\n    ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {\n    http_response_code(403);\n    exit;\n}\nsession_start(['read_and_close'=>true]);\n$user = $_SESSION['user'] ?? '';\nif (!is_string($user) || $user === '') { http_response_code(401); exit; }\nforeach (['id','event','kind'] as $field) {\n    if (!is_string($_POST[$field] ?? null) || strlen($_POST[$field]) > 80) {\n        http_response_code(400);\n        exit;\n    }\n}\nrequire_once __DIR__.'/instant_pay_lib.php';\nrequire_once __DIR__.'/checkout_receipt_lib.php';\ntry {\n    $ok = checkoutReceiptRecord(instantPayGet($_POST['id']), $user, $_POST['event'], $_POST['kind']);\n    http_response_code($ok ? 204 : 404);\n} catch (Throwable $e) {\n    http_response_code(503);\n}\n", 'assets/js/checkout-receipt.js': "(() => {\n    let dispose;\n    window.trackCheckoutReceipt = (order, kind) => {\n        if (dispose) dispose();\n        const step = document.getElementById('step3');\n        const message = step?.querySelector('.resultSuccessText');\n        if (!message || !order?.id || order.status !== 'paid') return;\n        const id = order.id;\n        let timer, since;\n        const resetVisibility = () => { since = null; };\n        document.addEventListener('visibilitychange', resetVisibility);\n        const stopWatching = () => {\n            clearInterval(timer);\n            document.removeEventListener('visibilitychange', resetVisibility);\n        };\n        // Leave the return listener active after the display timer finishes.\n        const back = document.querySelector('.topBar a.userBack');\n        const onReturn = e => {\n            if (!e.isTrusted || e.defaultPrevented || !step.classList.contains('is-active')\n                || !message.isConnected || back.getAttribute('href') !== 'dashboard.php') return;\n            // Keepalive lets the normal navigation proceed immediately.\n            report('returned');\n        };\n        back?.addEventListener('click', onReturn);\n        dispose = () => {\n            stopWatching();\n            back?.removeEventListener('click', onReturn);\n        };\n\n        async function report(event) {\n            for (const delay of [0, 1200, 3500]) {\n                if (delay) await new Promise(resolve => setTimeout(resolve,delay));\n                const abort = new AbortController();\n                const timeout = setTimeout(()=>abort.abort(),6000);\n                try {\n                    const response = await fetch('checkout-receipt.php', {\n                        method:'POST', credentials:'same-origin', keepalive:true,\n                        headers:{'X-Checkout-Receipt':'1'},\n                        body:new URLSearchParams({id, kind, event}), signal:abort.signal\n                    });\n                    if (response.status === 204) return true;\n                    if (response.status >= 400 && response.status < 500) break;\n                } catch (_) { /* A missing report must never block access to the subscription. */ }\n                finally { clearTimeout(timeout); }\n            }\n            return false;\n        }\n        function visible() {\n            if (document.visibilityState !== 'visible' || !step.classList.contains('is-active')) return false;\n            for (const selector of ['strong','span']) {\n                const part = message.querySelector(selector);\n                if (!part?.innerText.trim() || !part.getClientRects().length) return false;\n                const style = getComputedStyle(part);\n                if (style.visibility !== 'visible' || Number(style.opacity) < 0.9) return false;\n            }\n            for (let el=message; el; el=el.parentElement) {\n                const css = getComputedStyle(el);\n                if (css.visibility !== 'visible' || Number(css.opacity) < 0.9) return false;\n            }\n            const r = message.getBoundingClientRect();\n            const v = window.visualViewport;\n            const x = v?.offsetLeft || 0, y = v?.offsetTop || 0;\n            if (!r.width || !r.height || r.left<x || r.top<y ||\n                r.right>x+(v?.width||innerWidth)+1 || r.bottom>y+(v?.height||innerHeight)+1) return false;\n            return [0.15,0.5,0.85].every(t => message.contains(document.elementFromPoint(\n                r.left+r.width/2, r.top+r.height*t)));\n        }\n        let last = 0;\n        timer = setInterval(() => {\n            if (!message.isConnected || !step.classList.contains('is-active')) return dispose();\n            const now = performance.now();\n            if (now-last > 350 || !visible()) since = null;\n            else if (since == null) since = now;\n            last = now;\n            if (since != null && now-since >= 1000) {\n                stopWatching();\n                report('displayed');\n            }\n        },150);\n    };\n})();\n"}
CSS = '/* Read-only receipt flags at the lower left of the order details. */\n.pnvReceipt{\n    grid-column:1/-1;display:flex;align-items:center;justify-content:flex-start;\n    width:100%;gap:10px;padding:4px 0 0;color:#aab4c2;\n    font:500 10px/1.4 system-ui,sans-serif;white-space:nowrap\n}\n.pnvReceipt [role="checkbox"]{display:inline-flex;align-items:center;gap:4px}\n.pnvReceipt [role="checkbox"]::before{\n    content:"";display:grid;place-items:center;box-sizing:border-box;\n    width:11px;height:11px;border:1px solid currentColor;border-radius:3px\n}\n.pnvReceipt [aria-checked="true"]::before{content:"✓";font:bold 10px/1 sans-serif}\n'
NAMES = set(FILES)|{'buy.php','renew.php','admin/order_tabs.css','admin/payments.php','admin/renews.php'}

def require(ok,msg):
    if not ok: raise SystemExit('STOP '+msg)

def read(name):
    p=ROOT/name
    require(p.resolve()==p and p.parent.is_dir(), 'path '+name)
    return p.read_bytes() if p.exists() else None

def digest(b):
    return hashlib.sha256(b).hexdigest() if b is not None else None

def insert(s,anchor,addition,name,before=False):
    require(s.count(anchor)==1,'ambiguous or missing '+name+' '+anchor[:45])
    joined=addition+anchor if before else anchor+addition
    if joined in s: return s
    require(addition.strip() not in s, 'unexpected edit '+name)
    return s.replace(anchor,joined)

def plan():
    for lib,funcs in [('instant_pay_lib.php',['instantPayOrderBindsCsv','instantPayGet','instantPayPublicView']),('xui_lib.php',['xuiLocksDir'])]:
        content=(read(lib) or b'').decode()
        for f in funcs: require('function '+f+'(' in content,'requires PR92 '+f)
    before={n:read(n) for n in NAMES}
    out={}
    for n,v in FILES.items():
        require(before[n] in (None,v.encode()),'different file '+n)
        out[n]=v.encode()
    texts={n:(before[n] or b'').decode() for n in NAMES-set(FILES)}
    css='admin/order_tabs.css'
    shared=any('order_tabs.css' in texts[n] for n in ('admin/payments.php','admin/renews.php'))
    if shared:
        s=texts[css]
        require(s.strip(),'missing '+css)
        if CSS not in s:
            require('.pnvReceipt' not in s,'unknown receipt CSS')
            s=s.rstrip('\n')+'\n'+CSS
        out[css]=s.encode()
    for n,key in [('admin/payments.php','pay'),('admin/renews.php','renew')]:
        s=texts[n]
        anchor="if (is_file(__DIR__ . '/../instant_pay_lib.php')) {"
        inc="if (is_file(__DIR__ . '/../checkout_receipt_lib.php')) {\n    require_once __DIR__ . '/../checkout_receipt_lib.php';\n}\n"
        if anchor in s:
            s=insert(s,anchor,inc,n,True)
        else:
            require('instant_pay_lib.php' in s,'missing instant_pay_lib '+n)
        if 'order_tabs.css' not in s:
            require('</style>' in s,'missing styles '+n)
            if CSS not in s:
                i=s.rindex('</style>')
                s=s[:i]+CSS+s[i:]
        col='<div class="'+key+'ColPlan">'
        require(s.count(col)==1,'plan column '+n)
        end=list(re.finditer(r'</div>\s*<div class="'+key+r'Actions">',s))
        require(len(end)==1 and end[0].start()>s.index(col),'actions '+n)
        i=end[0].start()
        require('$p[' in s[:i] and '$planLine' in s[s.index(col):i], 'order variables '+n)
        line="<?php if (function_exists('checkoutReceiptBadge')) echo checkoutReceiptBadge($p); ?>\n"
        if anchor not in s: line="<?php require_once dirname(__DIR__).'/checkout_receipt_lib.php'; ?>\n"+line
        if not s[:i].endswith(line):
            require('checkoutReceiptBadge' not in s,'unexpected badge '+n)
            s=s[:i]+line+s[i:]
        out[n]=s.encode()
    for n in ('buy.php','renew.php'):
        s=texts[n]
        for k in ['class="resultSuccessText"','class="userBack"','dashboard.php','id="step3"','class="topBar"']:
            require(k in s,n+' missing '+k)
        s=insert(s,'<script src="assets/orbit/orbit.js?v=2"></script>','\n<script src="assets/js/checkout-receipt.js?v=2"></script>',n)
        require(re.search(r'showStep\(3\);\s*fillResult\(confirmed\);',s),'step3 '+n)
        kind="'purchase'" if n=='buy.php' else "confirmed.renew_outcome === 'reserved' ? 'reserved' : 'renewal'"
        s=insert(s,'fillResult(confirmed);','\n            window.trackCheckoutReceipt?.(confirmed, '+kind+');',n)
        require(s.count('trackCheckoutReceipt')==1,n+' duplicate hook')
        out[n]=s.encode()
    for n,v in out.items():
        if n.endswith('.php'):
            result=subprocess.run(['php','-l'],input=v,capture_output=True)
            require(result.returncode==0,n+' '+result.stdout.decode()+result.stderr.decode())
    changes={n:v for n,v in out.items() if before[n]!=v}
    for n in changes: print('READY',n)
    print('PRECHECK OK | CHANGES',len(changes))
    return before,changes

def put(n,b,meta=None):
    p=ROOT/n
    if b is None:
        p.unlink()
        return
    fd,t=tempfile.mkstemp(dir=p.parent,prefix='.pnv95-')
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(b)
            f.flush()
            os.fsync(f.fileno())
        src=meta or p
        if src.exists():
            st=src.stat()
            os.chown(t,st.st_uid,st.st_gid)
            shutil.copymode(src,t)
        else: os.chmod(t,0o644)
        os.replace(t,p)
    finally:
        if os.path.exists(t): os.unlink(t)

def restore(d,n,record):
    b=(d/n).read_bytes() if record[0] else None
    require(digest(b)==record[0],'backup checksum '+n)
    put(n,b,d/n)

def apply():
    before,changes=plan()
    if not changes: return
    d=Path(tempfile.mkdtemp(prefix='pnv95-code-',dir=HOME))
    manifest={}
    for n,v in changes.items():
        if before[n] is not None:
            (d/n).parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(ROOT/n,d/n)
            st=(ROOT/n).stat()
            os.chown(d/n,st.st_uid,st.st_gid)
            require((d/n).read_bytes()==before[n],'backup mismatch '+n)
        manifest[n]=[digest(before[n]),digest(v)]
    (d/'manifest.json').write_text(json.dumps(manifest))
    print('BACKUP',d)
    done=[]
    try:
        for n,v in changes.items():
            require(read(n)==before[n],'file changed '+n)
            put(n,v)
            done.append(n)
            require(read(n)==v,'verification '+n)
        require(not plan()[1],'post-check failed')
        LAST.write_text(str(d)+'\n')
    except BaseException:
        for n in reversed(done): restore(d,n,manifest[n])
        raise
    print('APPLY OK')

def rollback():
    d=Path(LAST.read_text().strip())
    require(d.parent==HOME and d.name.startswith('pnv95-code-'),'backup path')
    manifest=json.loads((d/'manifest.json').read_text())
    for n,r in manifest.items():
        require(n in NAMES and digest(read(n))==r[1],'changed since apply '+n)
        if r[0]: require(digest((d/n).read_bytes())==r[0],'bad backup '+n)
    for n in reversed(list(manifest)): restore(d,n,manifest[n])
    print('ROLLBACK OK')

if __name__=='__main__':
    require(len(sys.argv)==2 and sys.argv[1] in ('check','apply','rollback'),'use check, apply or rollback')
    with (HOME/'.pnv95-deploy.lock').open('a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        dict(check=plan,apply=apply,rollback=rollback)[sys.argv[1]]()
