"""Install only the admin UI. Dry run by default. Never write the live database."""
import argparse, fcntl, hashlib, json, os, shutil, subprocess, tempfile
from pathlib import Path

SOURCE = '394429fc9ce409c794c90b93ee2c50b359ce47cb'
FILES = {
    "assets/admin/OFL.txt": "e6f4ce7b6c830d5a25a4f8ac777c267cd7d3c180bc2a7150ca57cbb9b280c4b7",
    "assets/admin/Vazirmatn.ttf": "696249a2c74b39ffdef55de4df2809c5b639d3ff80d618d8160a095d2fd49dca",
    "assets/admin/panel.css": "a3d616277611c23f40eefd809f16fa6f3cb2ed5fc9ce5358caf5679e97421341",
    "assets/admin/panel.js": "c04a9863aacc7f04f4f8cbe2ef4c4cbdafd46cbcdd41cd41ce8c9e5e027998c0",
    "admin/panel-overview.php": "c15dd1419a5892f3d4f08dee51c6eaece5d481ffbb4d5f396a298326588fd69e"
}
ROOT = Path('/var/www/html')
STORE = Path('/root')
HEAD = b'<link rel="stylesheet" href="/assets/admin/panel.css?v=1">\n<script defer src="/assets/admin/panel.js?v=1"'
MARKER = STORE/'pnv-admin-ui-last'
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
    fd,tmp = tempfile.mkstemp(dir=path.parent,prefix='.pnv-ui-')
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

def update(rel, data):
    if rel in FILES:
        if digest(data)==FILES[rel]:
            return data
        require(data is None,'custom asset '+rel)
        result = subprocess.check_output(['curl','-fsSL','--retry','3','--max-time','90',
            'https://raw.githubusercontent.com/mr-BigJay/pnv-panel/'+SOURCE+'/'+rel])
        require(digest(result)==FILES[rel],'checksum '+rel)
        return result
    name = Path(rel).name
    crlf = b'\r\n' in data
    text = data.replace(b'\r\n',b'\n')
    if name=='dashboard.php':
        if b'panel-overview.php' not in text:
            anchor = b'<div class="statsSplitGrid">'
            require(text.count(anchor)==1,'dashboard block '+rel)
            text=text.replace(anchor,b'<?php require __DIR__ . "/panel-overview.php"; ?>\n'+anchor)
    elif name=='renews.php':
        anchor=b'<div class="renewCard">'
        if b'data-reserve=' not in text and text.count(anchor)==1 and b'$renewReserveDetail =' in text:
            text=text.replace(anchor,"""<div class="renewCard" data-reserve="<?php echo strpos($renewReserveDetail, 'رزرو: reserved') === 0 ? 'yes' : 'no'; ?>">""".encode())
    else:
        if name=='downloads.php' and digest(data)=='3d66940ebf7f609c5fd8d472451f56b7e777ce945811d6a030da89129c3449df':
            text=text.replace(b"if(isset($_GET['delete'])){", b"}\n\nif(isset($_GET['delete'])){")
        if HEAD not in text:
            count=text.count(b'</head>')
            require(count>0,rel)
            if name=='index.php' and count==2:
                text=text.replace(b'</head>',HEAD+b' data-login></script>\n@@END@@',1)
            text=text.replace(b'</head>',HEAD+b'></script>\n</head>').replace(b'@@END@@',b'</head>')
        require(text.count(HEAD)==text.count(b'</head>'),'incomplete markup '+rel)
    return text.replace(b'\n',b'\r\n') if crlf else text

def targets():
    yield from FILES
    pages = 'index dashboard users renews payments plans backup downloads bale telegram campaigns campaign-discounts campaign-announcements sms sms-inbox xui-servers support bank-connection user-profile cards upload'.split()
    for folder in ('admin','bigjay_controller'):
        for page in pages:
            rel=folder+'/'+page+'.php'
            data=read(ROOT/rel)
            if not data:
                continue
            if b'</head>' in data or (page=='dashboard' and b'statsSplitGrid' in data) or (page=='renews' and b'renewCard' in data):
                yield rel

def run(mode):
    os.umask(0o077)
    lock=open(STORE/'.pnv-admin-ui.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    require((ROOT/'admin/index.php').is_file() and (ROOT/'assets').is_dir(),ROOT)
    allowed=set(targets())
    if mode=='rollback':
        require(MARKER.is_file(),'no UI backup')
        folder=Path(MARKER.read_text().strip())
        require(folder.parent==STORE and folder.name.startswith('pnv-ui-') and folder.resolve()==folder,folder)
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
        folder=Path(tempfile.mkdtemp(prefix='pnv-ui-',dir=STORE))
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
