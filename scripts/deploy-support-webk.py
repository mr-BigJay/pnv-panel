"""Install only the support UI on a v22/v23 server from an extracted checkout."""
import fcntl, hashlib, json, os, shutil, subprocess, sys, tempfile
from pathlib import Path

root = Path('/var/www/html')
home = Path('/root')
folder = 'assets/support-webk'
source = Path(__file__).resolve().parents[1] / folder
latest = home/'pnv-webk-last'
pages = {'support.php':'msgApp msgApp--user', 'admin/support.php':'supportPage'}
hook = b'<link rel="stylesheet" href="/assets/support-webk/chat.css?v=1">\n<script type="module" src="/assets/support-webk/chat.js?v=1"></script>\n'

def need(ok, msg):
    if not ok:
        raise SystemExit('STOP ' + msg)

def sha(b):
    return hashlib.sha256(b).hexdigest() if b is not None else None

def read(name):
    p = root/name
    need(p.resolve() == p and not p.is_symlink(), 'linked path '+name)
    return p.read_bytes() if p.exists() else None

def patch(name, old):
    marker = ('<div class="'+pages[name]+' ').encode()
    need(old and old.count(marker)==1 and b'pnv-chat' in old, 'expected support v22/v23 '+name)
    installed = hook+marker+b'webk '
    if installed not in old:
        need(b'/assets/support-webk/' not in old, 'unexpected hook '+name)
        old = old.replace(marker, installed)
    if name == 'support.php':
        target = b'/assets/support-webk/media23.js?v=1'
        for v in (b'22', b'23'):
            old = old.replace(b'/assets/support-chat/pnv-support-media.js?v='+v+b'"', target+b'"')
    else:
        target = b"'/assets/support-webk/media23.js?v=1'"
        for ref in (b"$chatAssetBase . 'pnv-support-media.js?v=' . $chatAssetVer", b"$chatAssetBase . 'pnv-support-media.js?v=23'"):
            old = old.replace(ref, target)
    need(old.count(target)==1, 'unknown media hook '+name)
    subprocess.run(['php','-l'], input=old, check=True)
    return old

def plan():
    need(source.is_dir() and source.resolve() != (root/folder).resolve(), 'extract release outside web root')
    files = {folder+'/'+p.name:p.read_bytes() for p in source.iterdir() if p.is_file()}
    for n in ('chat.js','chat.css','media23.js','pattern.svg','liveWaveform.js','samplesPeak.js','LICENSE.txt'):
        need(files.get(folder+'/'+n),'missing '+n)
    for name in pages:
        files[name] = patch(name, read(name))
    changes = {}
    for name, new in files.items():
        old = read(name)
        if old != new:
            need(name in pages or old is None,'local change '+name)
            changes[name] = old,new
    print('PRECHECK OK | CHANGES',len(changes))
    return changes

def write(name, data):
    p = root/name
    if data is None:
        p.unlink()
        return
    p.parent.mkdir(mode=0o755,exist_ok=True)
    fd,tmp = tempfile.mkstemp(dir=p.parent,prefix='.webk-',suffix=p.suffix)
    try:
        with os.fdopen(fd,'wb') as out:
            out.write(data)
            out.flush()
            os.fsync(out.fileno())
        if p.exists():
            st = p.stat()
            os.chown(tmp,st.st_uid,st.st_gid)
            shutil.copymode(p,tmp)
        else:
            os.chmod(tmp,0o644)
        os.replace(tmp,p)
    finally:
        Path(tmp).unlink(missing_ok=True)

def change(changes, validate):
    done = []
    try:
        for name,(old,new) in changes.items():
            need(read(name)==old,'changed '+name)
            write(name,new)
            done.append(name)
        validate()
    except BaseException:
        for name in reversed(done):
            write(name, changes[name][0])
        raise

def apply():
    changes = plan()
    if not changes:
        return
    d = Path(tempfile.mkdtemp(dir=home,prefix='pnv-webk-'))
    meta = {}
    for name,(old,new) in changes.items():
        if old is not None:
            dest = d/name
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(root/name,dest)
            need(dest.read_bytes()==old,'backup mismatch')
        meta[name] = [sha(old),sha(new)]
    (d/'manifest.json').write_text(json.dumps(meta))
    print('BACKUP',d)
    def verify():
        need(not plan(),'post-check')
        latest.write_text(str(d))
    change(changes,verify)
    print('APPLY OK')

def rollback():
    d = Path(latest.read_text().strip())
    need(d.parent==home and d.name.startswith('pnv-webk-'),'backup path')
    changes = {}
    for name,(a,b) in reversed(json.loads((d/'manifest.json').read_text()).items()):
        need(name in pages or Path(name).parent==Path(folder),'invalid target')
        current = read(name)
        old = (d/name).read_bytes() if a else None
        need(sha(current)==b and sha(old)==a,'rollback conflict '+name)
        changes[name] = current,old
    change(changes,lambda:None)
    print('ROLLBACK OK')

if __name__=='__main__':
    os.umask(0o022)
    need(len(sys.argv)==2 and sys.argv[1] in ('check','apply','rollback'),'use check, apply or rollback')
    with (home/'.pnv-webk.lock').open('a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        {'check':plan,'apply':apply,'rollback':rollback}[sys.argv[1]]()
