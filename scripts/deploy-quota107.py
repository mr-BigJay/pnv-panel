#!/usr/bin/env python3
"""PNV #107 self-contained installer, source 7ee1b0f4f92581bafd8ff2f896775c25c8892a9b."""
import base64,zlib,json,sys,os,re,shutil,tempfile,subprocess,hashlib,fcntl
from pathlib import Path
root=Path('/var/www/html')
payload=json.loads(zlib.decompress(base64.b64decode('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')))
paths=['quota_lib.php','admin/quota.php','assets/admin/panel.js','admin/index.php']
marker=Path('/root/pnv107-backup-path')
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
                if k in paths:check(not old[k] or old[k]==digest(dest),'different existing '+k)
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
        b=Path(tempfile.mkdtemp(prefix='pnv107-before-',dir='/root'))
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
