"""Install only the admin UI. Dry run by default. Never write the live database."""
import argparse, fcntl, hashlib, json, os, shutil, subprocess, tempfile
from pathlib import Path

import re
FILES = {
  "admin/order_time.php": "<?php\nrequire_once dirname(__DIR__).'/pnv_date_bootstrap.php';\nrequire_once dirname(__DIR__).'/date_lib.php';\n\nfunction pnvOrderClock(array $row): array {\n    $day = trim(pnvDigitsToLatin((string)($row[4] ?? '')));\n    $clock = trim(pnvDigitsToLatin((string)($row[5] ?? '')));\n    $ts = 0;\n    $seconds = false;\n    if (preg_match('~^(\\d{4})[/-](\\d{1,2})[/-](\\d{1,2})$~D', $day, $m)\n        && preg_match('/^(?:[01]?\\d|2[0-3]):[0-5]\\d(?::[0-5]\\d)?$/D', $clock)) {\n        $day = sprintf('%04d/%02d/%02d', $m[1], $m[2], $m[3]);\n        $ts = pnvParseDateTimeToTimestamp($day.' '.$clock);\n        if ($ts <= 0 || ($m[1] >= 1700 ? date('Y/m/d',$ts) : pnvFormatJalaliDate($ts)) !== $day) $ts = 0;\n        $seconds = substr_count($clock, ':') === 2;\n    }\n    $deposit = $ts > 0;\n    if (!$deposit) $ts = max(0, (int)($row[8] ?? 0));\n    return [\n        'ts'=>$ts, 'deposit'=>$deposit,\n        'date'=>$ts ? pnvFormatJalaliDate($ts) : '—',\n        'time'=>$ts ? pnvFormatTehranTime($ts, $deposit && $seconds) : '—'\n    ];\n}\n\nfunction pnvNewestOrders(array &$orders): void {\n    foreach ($orders as &$entry) $entry['order_clock'] = pnvOrderClock($entry['data']);\n    unset($entry);\n    usort($orders, static function($a,$b){\n        return ($b['order_clock']['ts'] <=> $a['order_clock']['ts'])\n            ?: ((int)$b['index'] <=> (int)$a['index']);\n    });\n}\n\nfunction pnvOrderStamp(array $when): string {\n    if (!$when['ts']) return '<span class=\"pnvStamp\">زمان نامشخص</span>';\n    return '<span class=\"pnvStamp\">'.($when['deposit'] ? 'واریز' : 'ثبت درخواست')\n        .'<bdi dir=\"ltr\">'.$when['date'].' · '.$when['time'].'</bdi></span>';\n}\n\nfunction pnvOrderKey($link): string {\n    if (!preg_match('~^https?://([a-z0-9.-]+)(?::\\d+)?/sub/([a-z0-9_-]+)(?:[/?#]|$)~i',trim((string)$link),$m)) return '';\n    return strtolower($m[1]).'|'.$m[2];\n}\n\nfunction pnvOrderNames(array $payments): array {\n    $names = [];\n    foreach ($payments as $p) {\n        $key = pnvOrderKey($p[7] ?? '');\n        if ($key && trim($p[9] ?? '') !== 'تمدید' && trim($p[6] ?? '') === 'تایید شد') {\n            $names[$p[0]][$key] = trim($p[1] ?? '');\n        }\n    }\n    $file = dirname(__DIR__).'/db/sub_usage_cache.json';\n    $cache = is_readable($file) ? json_decode(file_get_contents($file),true) : [];\n    return [$names,$cache];\n}\n\nfunction pnvOrderIdentity(array $p, bool $renew, array $lookup): string {\n    [$names,$cache] = $lookup;\n    $key = pnvOrderKey($p[$renew ? 1 : 7] ?? '');\n    [$host,$id] = explode('|',$key.'|');\n    $email = $key ? trim($cache[strtolower($key)]['email'] ?? '') : '';\n    $name = $email ?: ($renew ? ($names[$p[0]][$key] ?? '') : trim($p[1] ?? ''));\n    if (!$name || preg_match('~^https?://~i',$name)) $name = 'نام نامشخص';\n    $escape = static fn($s)=>htmlspecialchars($s,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');\n    $label = $id ? explode('.',$host)[0].'-'.$id : 'بدون شناسه';\n    $sub = $renew && $id\n        ? '<button type=\"button\" class=\"subCopyBtn\" title=\"کپی SubID\" onclick=\"copyRenewSubId(this)\" data-subid=\"'.$escape($id).'\">'.$escape($label).'</button>'\n        : '<bdi>'.$escape($label).'</bdi>';\n    return '<div class=\"pnvIdentity\"><bdi title=\"'.($email ? 'email پنل' : 'نام ثبت‌شده').'\">'.$escape($name).'</bdi>'.$sub.'</div>';\n}\n",
  "admin/order_tabs.css": "body.pnvUI :is(.renewsPage,.paymentsPage) :is(.payViewTabs,.pnvTabs){\n    display:grid!important;\n    grid-template-columns:repeat(auto-fit,minmax(min(126px,100%),1fr));\n    gap:8px;\n    margin:16px 0;\n    padding:0;\n    max-width:100%;\n    overflow:visible;\n    direction:rtl;\n}\nbody.pnvUI :is(.renewsPage,.paymentsPage) :is(.payViewTabs .payViewTab,.pnvTabs button){\n    box-sizing:border-box;\n    display:flex;\n    align-items:center;\n    justify-content:center;\n    flex-wrap:wrap;\n    gap:7px;\n    width:100%;\n    min-width:0;\n    margin:0;\n    min-height:46px;\n    padding:8px 5px;\n    border-radius:13px;\n    font:600 14px/1.6 PNVAdmin,Tahoma,sans-serif;\n    color:#e0eafa;\n    white-space:normal;\n    text-align:center;\n    background:#18283e;\n    border:1px solid #354c68;\n}\nbody.pnvUI :is(.renewsPage,.paymentsPage) :is(.payViewTabs .payViewTab.is-active,.payViewTabs [aria-selected=true],.pnvTabs button[aria-pressed=true]){\n    background:#145fc2;\n    color:#fff;\n    border-color:#539fff;\n    box-shadow:0 3px 12px #146ae42b;\n}\nbody.pnvUI .payViewTabs .payViewTabCount{\n    padding:1px 7px;\n    border-radius:9px;\n    background:#ffffff19;\n    color:inherit;\n    font-size:13px;\n    opacity:1;\n}\nbody .pnvStamp{\n    display:flex;\n    flex-wrap:wrap;\n    align-items:center;\n    gap:8px;\n    margin-top:7px;\n    color:#aabed9;\n    font-size:13px;\n    line-height:1.75;\n    direction:rtl;\n}\nbody .pnvStamp bdi{color:#d5e6ff;font-variant-numeric:tabular-nums;font-weight:600}\n@media(max-width:520px){\n    body.pnvUI :is(.renewsPage,.paymentsPage) :is(.payViewTabs,.pnvTabs){grid-template-columns:repeat(2,minmax(0,1fr))}\n    body.pnvUI :is(.renewsPage,.paymentsPage) :is(.payViewTabs,.pnvTabs)>:last-child:nth-child(odd){grid-column:1/-1}\n}\nbody.pnvUI :is(.renewColPlan,.payColPlan){\n    display:grid;direction:rtl;grid-template-columns:repeat(2,minmax(0,1fr));\n    gap:0;width:100%;box-sizing:border-box;padding:0;\n    border:0;border-top:1px solid rgba(180,185,194,.35)\n}\nbody.pnvUI :is(.pnvIdentity,.pnvOffer){display:contents}\nbody.pnvUI :is(.pnvIdentity,.pnvOffer)>*{\n    display:flex;align-items:center;justify-content:center;text-align:center;\n    padding:8px 5px!important;margin:0!important;min-width:0;box-sizing:border-box;\n    overflow-wrap:anywhere;white-space:normal;line-height:1.65\n}\nbody.pnvUI .pnvIdentity>*{grid-column:1;color:#a7cbff;font-size:12px;direction:ltr}\nbody.pnvUI .pnvIdentity bdi:first-child{color:#f3f8ff;font-size:15px;font-weight:750}\nbody.pnvUI .pnvOffer>*{grid-column:2;border-right:1px solid rgba(180,185,194,.35)}\nbody.pnvUI :is(.pnvIdentity,.pnvOffer)>:first-child{grid-row:1}\nbody.pnvUI :is(.pnvIdentity,.pnvOffer)>:last-child{grid-row:2;border-top:1px solid rgba(180,185,194,.13)}\nbody.pnvUI .pnvOffer :is(.payPlanLine,.renewPlanLine){font-size:14px}\nbody.pnvUI .pnvOffer .pnvStamp{font-size:11.5px;gap:0 5px}\nbody.pnvUI .pnvStamp bdi{color:inherit;white-space:normal}\nbody.pnvUI :is(.renewColPlan,.payColPlan)>:is(.renewPlanLine,.payPlanLine){grid-column:1/-1}\n"
}
PAGES = ['admin/backup.php', 'admin/bale.php', 'admin/campaign-announcements.php', 'admin/campaign-discounts.php', 'admin/campaigns.php', 'admin/downloads.php', 'admin/index.php', 'admin/plans.php', 'admin/sms.php', 'admin/telegram.php', 'admin/users.php', 'admin/xui-servers.php']
ROOT = Path('/var/www/html')
STORE = Path('/root')
MARKER = STORE/'pnv-orders-last'
def require(ok, message):
    if not ok:
        raise SystemExit('STOP '+str(message))

def digest(data):
    return hashlib.sha256(data).hexdigest() if data is not None else None

def read(path):
    require(not path.is_symlink() and path.resolve()==path and (not path.exists() or path.is_file()), path)
    return path.read_bytes() if path.exists() else None

def save(path, data, attrs):
    if data is None:
        path.unlink()
        return
    if not path.parent.exists():
        path.parent.mkdir()
        path.parent.chmod(0o755)
    fd,tmp = tempfile.mkstemp(dir=path.parent,prefix='.pnv-orders-')
    try:
        with os.fdopen(fd,'wb') as stream:
            stream.write(data)
            os.fchown(fd,*attrs[:2])
            os.fchmod(fd,attrs[2])
            os.fsync(fd)
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def targets():
    yield from FILES
    yield 'assets/admin/panel.js'
    yield 'admin/payments.php'
    yield 'admin/renews.php'
    yield from PAGES

def update(rel,data):
    if rel in FILES:
        new=FILES[rel].encode()
        require(data in (None,new) or (rel=='admin/order_tabs.css' and digest(data)=='169c238d3ba8b3c96a81a7185f0ca6714a06c78703557e2da3f601a0eae40098'),'unexpected existing '+rel)
        return new
    require(data is not None,rel)
    s=data.decode()
    if rel in PAGES:
        return s.replace('/assets/admin/panel.js?v=1"', '/assets/admin/panel.js?v=2"').encode()
    if rel.endswith('.js'):
        old="['dashboard','users','renews','support']"
        new="['dashboard','renews','payments','support']"
        require(s.count(old)+s.count(new)==1,'unexpected navigation')
        return s.replace(old,new).encode()
    renew=rel.endswith('renews.php')
    kind='renew' if renew else 'pay'
    if 'pnvOrderIdentity(' in s:
        require(all(k in s for k in ('pnvNewestOrders(', 'order_tabs.css','pnvOrderStamp(')),rel)
        return data
    page=re.search(r'(?m)^\s*\$totalPages\s*=.*ceil.*\$perPage',s)
    rows=re.search(r'array_slice\(\s*(\$\w+)\s*,\s*\$start\s*,\s*\$perPage\s*\)',s)
    require(page and rows and page.start()<rows.start() and '$payments' in s,'pagination '+rel)
    pre="\nrequire_once __DIR__ . '/order_time.php';\n$pnvNames = pnvOrderNames($payments);\n$perPage = 20;\npnvNewestOrders("+rows[1]+");\n"
    s=s[:page.start()]+pre+s[page.start():]
    s=s.replace('$allowedPerPage = [20, 50, 100];','$allowedPerPage = [20];')
    require('<style>' in s and '$payWhen = pnvFormatPaymentRowDateTime($p);' in s,'clock '+rel)
    s=s.replace('<style>',"<style>\n<?php readfile(__DIR__ . '/order_tabs.css'); ?>",1)
    s=s.replace('$payWhen = pnvFormatPaymentRowDateTime($p);','$payWhen = pnvOrderClock($p);')
    start='<div class="'+kind+'ColPlan">'
    line='<span class="'+kind+'PlanLine">'
    require(s.count(start)==1 and s.count(line+'<?php echo htmlspecialchars($planLine,')==1,'card '+rel)
    a=s.index(start)+len(start)
    b=s.index(line,a)
    c=s.index('</span>',b)+7
    require(b-a<950 and ('subCopyBtn' if renew else 'payConfigName') in s[a:b] and '$planLine' in s[b:c],'unexpected markup '+rel)
    return (s[:a]+'\n<?= pnvOrderIdentity($p, '+str(renew).lower()+', $pnvNames) ?>\n<div class="pnvOffer">\n'+s[b:c]+'\n<?= pnvOrderStamp($payWhen) ?>\n</div>'+s[c:]).encode()

def run(mode):
    os.umask(0o077)
    lock=open(STORE/'.pnv-admin-ui.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    require((ROOT/'admin/index.php').is_file() and (ROOT/'assets').is_dir(),ROOT)
    allowed=set(targets())
    if mode=='rollback':
        require(MARKER.is_file(),'no UI backup')
        folder=Path(MARKER.read_text().strip())
        require(folder.parent==STORE and folder.name.startswith('pnv-orders-') and folder.resolve()==folder,folder)
        saved=json.loads((folder/'manifest.json').read_text())
        require(set(saved)<=allowed,'unknown paths in backup')
        names=reversed(saved)
    else:
        names=targets()
        require(b'</head>' in read(ROOT/'admin/index.php'),'admin/index.php')
    before, after, attrs = {}, {}, {}
    for rel in names:
        path=ROOT/rel
        data=read(path)
        stat=path.stat() if data is not None else None
        attrs[rel]=[stat.st_uid,stat.st_gid,stat.st_mode&0o777] if stat else [os.getuid(),os.getgid(),0o644]
        if mode=='rollback':
            old,new,attrs[rel]=saved[rel]
            result=read(folder/rel)
            require(digest(result)==old,'backup damaged '+rel)
            require(digest(data) in (old,new),'changed since install '+rel)
        else:
            result=update(rel,data)
        if result==data:
            continue
        if mode!='rollback' and rel.endswith('.php'):
            subprocess.run(['php','-l'],input=result,check=True,stdout=subprocess.DEVNULL)
        before[rel],after[rel]=data,result
        print('READY',rel)
    if not after:
        print('Already up to date.')
        return
    if mode=='check':
        print('PRECHECK OK')
        return
    if mode=='apply':
        folder=Path(tempfile.mkdtemp(prefix='pnv-orders-',dir=STORE))
        for rel,data in before.items():
            if data is not None:
                p=folder/rel
                p.parent.mkdir(parents=True,exist_ok=True)
                p.write_bytes(data)
                require(p.read_bytes()==data,rel)
        manifest={k:[digest(v),digest(after[k]),attrs[k]] for k,v in before.items()}
        (folder/'manifest.json').write_text(json.dumps(manifest))
        save(MARKER,str(folder).encode(),[os.getuid(),os.getgid(),0o600])
        print('UI BACKUP',folder)
    done=[]
    try:
        for rel,data in after.items():
            path=ROOT/rel
            require(read(path)==before[rel],'concurrent update '+rel)
            save(path,data,attrs[rel])
            done.append(rel)
            require(read(path)==data,rel)
            if mode=='apply' and os.getuid()==0:
                subprocess.run(['runuser','-u','www-data','--','test','-r',str(path)],check=True)
    except BaseException:
        if mode=='apply':
            for rel in reversed(done):
                save(ROOT/rel,before[rel],attrs[rel])
        raise
    print(mode.upper()+' OK')

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('mode',choices=['check','apply','rollback'],nargs='?',default='check')
    run(parser.parse_args().mode)
