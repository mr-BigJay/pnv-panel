#!/usr/bin/env python3
"""PNV #108 self-contained installer, source 9dca43e8a5f7aa7a35afe6c4afa99fda24186a61."""
import base64,zlib,json,sys,os,re,shutil,tempfile,subprocess,hashlib,fcntl
from pathlib import Path
root=Path('/var/www/html')
previous={'quota_lib.php': '1b8951a12c769e2e134f49517f6e64eab268d83ea42ff97101fcd8a3007a9d0b', 'admin/quota.php': 'cda83ceb1912bbf6bfa0cfca3a3bfd7b78f086e696c80e7734ba2dadaef4e530', 'tests/quota_test.php': '85b365737314f7560c80e7791e3b86dddf77e580c7c1322524f0dbef9371b53d'}
payload=json.loads(zlib.decompress(base64.b64decode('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')))
paths=['quota_lib.php','admin/quota.php','assets/admin/panel.js','admin/index.php']
marker=Path('/root/pnv108-backup-path')
def check(ok,msg):
    if not ok: raise SystemExit('STOP '+msg)
def patch(path,s):
    def one(pattern,insert):
        nonlocal s
        hits=list(re.finditer(pattern,s,re.M))
        check(len(hits)==1,'unexpected anchor in '+path+' '+pattern)
        a=hits[0].start()
        s=s[:a]+insert+s[a:]
    if path=='admin/index.php':
        if 'PNV_QUOTA_PAGE' not in s:
            one(r"^\$pnvRootDir\s*=\s*dirname\(__DIR__\);", """if($page==='quota'){
    define('PNV_QUOTA_PAGE',true);
    if($_SERVER['REQUEST_METHOD']==='POST')require __DIR__.'/quota.php';
}
""")
        if 'index.php?page=quota' not in s:
            one(r'^<a href=.*pnvAdminUrl\(.xui-servers\.php', '<a href="index.php?page=quota">مدیریت فریز حجم</a>\n')
        tag="<?php if($page==='quota')require __DIR__.'/quota.php'; ?>"
        if tag not in s:
            one(r"^<\?php if\(\$page\s*==+\s*'dashboard'\)",tag+'\n')
        check(s.count("require __DIR__.'/quota.php'")==2 and 'pnvAdminIsLoggedIn' in s and '$page = $_GET' in s,'admin routing')
        s,n=re.subn(r'/assets/admin/panel\.js(?:\?v=[^"\s]+)?','/assets/admin/panel.js?v=quota107',s)
        check(n>0,'panel.js')
    else:
        if 'index.php?page=quota' not in s:
            one(r"\['plans\.php',", "['index.php?page=quota','مدیریت فریز حجم'],")
        if 'quota:' not in s:
            one(r'^ +plans:',"        quota:'M4 5h16M12 9v12m-5-5 5 5 5-5',\n")
        if "'plans','quota'" not in s:
            one(r"'campaigns','cards'", "'quota',")
        check("'plans','quota'" in s,'menu')
    return s
def install(p,src):
    fd,name=tempfile.mkstemp(dir=p.parent,suffix='.php' if p.suffix=='.php' else '.js')
    os.close(fd)
    try:
        subprocess.run(['cp','-a',str(src),name],check=True)
        os.replace(name,p)
    finally:Path(name).unlink(missing_ok=True)
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.exists() else None
def revert(b):
    meta=json.loads((b/'manifest.json').read_text())
    for k in paths:
        check(digest(b/k)==meta[k][0] and digest(root/k) in meta[k],'changed since backup '+k)
    for k in reversed(paths):
        if meta[k][0]:install(root/k,b/k)
        else:(root/k).unlink(missing_ok=True)
    print('ROLLBACK OK')
def main():
    os.umask(0o077)
    check(os.geteuid()==0,'run as root')
    mode=sys.argv[1] if len(sys.argv)==2 else ''
    check(mode in ['check','apply','rollback'],'check | apply | rollback')
    lock=open('/root/.pnv107.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    for k in paths:
        p=root/k
        check(not p.is_symlink() and p.resolve()==p and (not p.exists() or p.is_file()),k)
    if mode=='rollback':return revert(Path(marker.read_text().strip()))
    for d in ['db/locks','invoices/payments.csv']:
        subprocess.run(['runuser','-u','www-data','--','test','-w' if d=='db/locks' else '-r',str(root/d)],check=True)
    with tempfile.TemporaryDirectory(dir='/root') as tmp:
        stage=Path(tmp)
        old={k:digest(root/k) for k in paths}
        for k in paths+['tests/quota_test.php']:
            dest=stage/k
            dest.parent.mkdir(parents=True,exist_ok=True)
            if k in payload:
                dest.write_text(payload[k])
                if k in paths:check(not old[k] or old[k] in [digest(dest),previous[k]],'different existing '+k)
                dest.chmod(0o644)
            else:
                subprocess.run(['cp','-a',str(root/k),str(dest)],check=True)
                dest.write_text(patch(k,dest.read_text()))
            if k.endswith('.php'):subprocess.run(['php','-l',str(dest)],check=True)
            elif shutil.which('node'):subprocess.run(['node','--check',str(dest)],check=True)
        for k in ['xui_lib.php','subscription_lib.php','renew_reserve_lib.php']:
            shutil.copyfile(root/k,stage/k)
        check('xuiTestApiRequest' in (stage/'xui_lib.php').read_text(),'missing isolated test hook')
        subprocess.run(['php','tests/quota_test.php'],cwd=stage,check=True)
        changes=[k for k in paths if old[k]!=digest(stage/k)]
        print('PRECHECK OK | CHANGES',len(changes))
        if mode=='check' or not changes:return
        b=Path(tempfile.mkdtemp(prefix='pnv108-before-',dir='/root'))
        for k in paths:
            check(old[k]==digest(root/k),'concurrent edit '+k)
            if old[k]:
                (b/k).parent.mkdir(parents=True,exist_ok=True)
                subprocess.run(['cp','-a',str(root/k),str(b/k)],check=True)
                check(old[k]==digest(b/k),'backup '+k)
        (b/'manifest.json').write_text(json.dumps({k:[old[k],digest(stage/k)] for k in paths}))
        marker.write_text(str(b)+'\n')
        print('BACKUP',b)
        try:
            for k in changes:
                install(root/k,stage/k)
                check(digest(root/k)==digest(stage/k),'verify '+k)
                subprocess.run(['runuser','-u','www-data','--','test','-r',str(root/k)],check=True)
        except BaseException:
            revert(b)
            raise
        print('APPLY OK')
if __name__=='__main__':main()
