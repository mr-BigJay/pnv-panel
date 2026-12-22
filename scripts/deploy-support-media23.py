#!/usr/bin/env python3
"""Selective server3 Support v22 media fix. No messages, upload files or other assets touched."""
from pathlib import Path
import base64,zlib,os,sys,hashlib,subprocess,tempfile,shutil,json,fcntl
root=Path('/var/www/html')
home=Path('/root')
media='assets/support-chat/pnv-support-media.js'
paths=[media,'support.php','admin/support.php']
latest=home/'pnv-media23-last'
js=zlib.decompress(base64.b64decode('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'))
def sha(b):return hashlib.sha256(b).hexdigest()
def need(ok,msg):
    if not ok: raise SystemExit('STOP '+msg)
def plan():
    before={}
    after={}
    for n in paths:
        f=root/n
        need(f.is_file() and f.resolve()==f,'missing or linked '+n)
        old=before[n]=f.read_bytes()
        if n==media:
            need(old==js or sha(old)=='747186780de2a9ecea70a8d286e58f902b3b6519db16a53e565d8175a25d11b6','media script changed')
            new=js
        else:
            a,b=(b'pnv-support-media.js?v=22',b'pnv-support-media.js?v=23') if n=='support.php' else (b"'pnv-support-media.js?v=' . $chatAssetVer",b"'pnv-support-media.js?v=23'")
            need(old.count(a)+old.count(b)==1,'media reference '+n)
            new=old.replace(a,b)
            subprocess.run(['php','-l'],input=new,check=True)
        if old!=new:after[n]=new
    print('PRECHECK OK | CHANGES',len(after))
    return before,after
def write(n,b):
    f=root/n
    fd,tmp=tempfile.mkstemp(dir=f.parent,prefix='.media23-')
    try:
        with os.fdopen(fd,'wb') as out:
            out.write(b)
            out.flush()
            os.fsync(out.fileno())
        stat=f.stat()
        os.chown(tmp,stat.st_uid,stat.st_gid)
        shutil.copymode(f,tmp)
        os.replace(tmp,f)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def deploy():
    before,after=plan()
    if not after:return
    d=Path(tempfile.mkdtemp(prefix='pnv-media23-',dir=home))
    meta={}
    for n,b in after.items():
        p=d/n
        p.parent.mkdir(parents=True,exist_ok=True)
        shutil.copy2(root/n,p)
        need(p.read_bytes()==before[n],'backup mismatch '+n)
        meta[n]=[sha(before[n]),sha(b)]
    (d/'manifest.json').write_text(json.dumps(meta))
    print('BACKUP',d)
    done=[]
    try:
        for n,b in after.items():
            need((root/n).read_bytes()==before[n],'source changed '+n)
            write(n,b)
            done.append(n)
        need(not plan()[1],'post-check')
        latest.write_text(str(d))
    except BaseException:
        for n in reversed(done):write(n,before[n])
        raise
    print('APPLY OK')
def rollback():
    d=Path(latest.read_text().strip())
    need(d.parent==home and d.name.startswith('pnv-media23-'),'backup path')
    meta=json.loads((d/'manifest.json').read_text())
    for n,(old,new) in meta.items():
        need(n in paths and sha((root/n).read_bytes())==new and sha((d/n).read_bytes())==old,'changed file '+n)
    for n in reversed(list(meta)):write(n,(d/n).read_bytes())
    print('ROLLBACK OK')
if __name__=='__main__':
    need(len(sys.argv)==2 and sys.argv[1] in ('check','apply','rollback'),'use check, apply or rollback')
    with (home/'.pnv-media23.lock').open('a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        {'check':plan,'apply':deploy,'rollback':rollback}[sys.argv[1]]()
