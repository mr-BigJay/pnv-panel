"""Selective deployment for PNV #97, 3263ea9c995b31c6a7a15bbe5413ae3b339d3bff."""
import base64,zlib,re
import fcntl, hashlib, json, os, shutil, subprocess, sys, tempfile
from pathlib import Path

root = Path('/var/www/html')
home = Path('/root')
latest = home/'pnv-free97-last'
assets,chunks=json.loads(zlib.decompress(base64.b64decode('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')))
def need(ok, msg):
    if not ok:
        raise SystemExit('STOP ' + msg)

def sha(b):
    return hashlib.sha256(b).hexdigest() if b is not None else None

def read(name):
    p = root/name
    need(p.resolve() == p and not p.is_symlink(), 'linked path '+name)
    return p.read_bytes() if p.exists() else None

targets = set(assets) | set(chunks) | {'bigjay_controller/instant_pay_lib.php'}

def patch(file, data):
    text=data.decode()
    crlf='\r\n' in text
    if crlf:
        need('\n' not in text.replace('\r\n',''),file+' mixed line endings')
        text=text.replace('\r\n','\n')
    key=file.split('/')[-1]
    if key=='instant_pay_lib.php':
        for name in ['instantPayWithStoreLock','instantPayCreateLocked','instantPayMarkPaidLocked','instantPayOrderBindsCsv']:
            need('function '+name+'(' in text,file+' missing '+name)
    if key in ['buy.php','renew.php']:
        for name in ['couponForPlan','showStep','fillResult','payCreateInFlight','couponResult','checkoutPost','const subname = document.getElementById' if key=='buy.php' else 'const subInput = document.getElementById']:
            need(name in text,file+' missing '+name)
    if key=='instant-pay-api.php':
        need('pnv_campaign_bootstrap.php' in text and 'coupon_lib.php' in text,file+' coupon bootstrap')
    # Scope each fragment to its original function. Check all postimages before skipping.
    def bounds(fn):
        if not fn: return 0,len(text)
        parts=list(re.finditer(r'^    function '+fn+r'\(.*?^    \}',text,re.S|re.M))
        need(len(parts)==1,file+' boundary '+fn)
        return parts[0].span()
    def locations(part,fn):
        i,j=bounds(fn)
        return [(i+m.start(),i+m.end()) for m in re.finditer(r'(?m)^'+re.escape(part),text[i:j])]
    patches=list(chunks[key])
    if key=='instant_pay_lib.php':
        # The live checkout predates the supersede helper call. Preserve the
        # complete paid-only reuse/cancellation block without guessing its body.
        fn,old,new=patches[6]
        if not locations(old,fn) and not locations(new,fn):
            start=patches[5][1]
            end='        $code = instantPayAllocateCode($items);\n'
            marker='        if(!$free){ // PR97: existing paid checkout only\n'
            close='        } // PR97: end paid checkout\n'
            i,j=bounds(fn)
            block=text[i:j]
            if marker in block:
                need(block.count(marker)==1 and block.count(close+end)==1,file+' paid block')
                a=block.index(marker)+len(marker)
                b=block.index(close+end)
            else:
                need(block.count(start)==1 and block.count(end)==1,file+' checkout anchors')
                a=block.index(start)
                b=block.index(end)
            original=block[a:b]
            need(original.startswith(start) and len(original.splitlines())<=20 and
                 'instantPayPublicView($reusable)' in original and
                 original.count('{')==original.count('}') and
                 not re.search(r'\b(?:require|include|function|eval|exit|die)\b|<\?|\?>',original),
                 file+' unsupported paid block')
            if marker not in block:
                tail=original[original.rfind('}')+1:]
                tail=re.sub(r'(?m)^\s*//[^\n]*','',tail).strip()
                known=re.fullmatch(r'(?:\$items\s*=\s*)?instantPay(?:CancelUserWaiting|CloseUserMatchable|SupersedeUserWaiting)\([\w$, ]+\);',tail)
                need(not tail or known or sha(data)=='e06abbaf5df85932f209fb196bf30abbeb89898aeaee9a87139a9589b0f6c68f',
                     file+' unrecognized local checkout')
            patches[5:7]=[(fn,original,marker+original+close)]
        # Filter the local order list before matching, even with multiple
        # loops or reverse for() iteration. Never persist the filtered list.
        for index,(fn,old,new) in enumerate(patches):
            if fn not in ('instantPayMatchAmount','instantPayMatchAmountExact'): continue
            if locations(old,fn) or locations(new,fn): continue
            i,j=bounds(fn)
            block=text[i:j]
            need(not re.search(r'\b(?:instantPaySave|xuiSavePayments|file_put_contents|fwrite)\s*\(',block),
                 file+' non-readonly matcher '+fn)
            # Some controllers delegate both lookups to a shared deposit matcher.
            # Preserve the exact arguments, including bank metadata, and evaluate once.
            delegate=re.fullmatch(
                r'    function \w+\([^{};]*\)\s*\{\s*?\n'
                r'(?P<indent>[ \t]*)(?:return[ \t]+|\$pnv97Match[ \t]*=[ \t]*)'
                r'(?P<call>instantPay(?:FindUniqueOrderForDeposit|MatchAmount)\s*\([^;{}]*\))'
                r'[ \t]*;[ \t]*\n(?:[ \t]*return [^;]+;[ \t]*\n)?\s*\}',block)
            if delegate:
                indent,call=delegate.groups()
                guard=(indent+'$pnv97Match = '+call+';\n'+indent+
                       "return is_array($pnv97Match) && !empty($pnv97Match['free_request']) ? null : $pnv97Match;\n")
                line=block[delegate.start('indent'):block.index('\n',delegate.end('call'))+1]
                if guard in block: line=indent+'return '+call+';\n'
                if guard not in block:
                    need(line.lstrip().startswith('return ') and block.count('return ')==1 and
                         '$pnv97Match' not in block,file+' unexpected delegation '+fn)
                patches[index]=(fn,line,guard)
                continue
            source=r'instantPay(?:Load|ExpireDue)\s*\(\s*\)'
            loads=list(re.finditer(r'(?m)^([ \t]*)(\$\w+)\s*=\s*('+source+r')\s*;[^\n]*\n',block))
            marker='// PR97: exclude free orders'
            if len(loads)==1 and len(re.findall(source,block))==1:
                load=loads[0]
                line=load[0]
                need(re.fullmatch(r'[ \t]*(?://[^\n]*)?\n',line.split(';',1)[1]),file+' inline order loading '+fn)
                var=load[2]
                guard=load[1]+var+" = array_values(array_filter("+var+", static fn($order) => empty($order['free_request']))); "+marker+"\n"
                patches[index]=(fn,line,line+guard)
                continue
            loops=list(re.finditer(r'(?m)^([ \t]*)foreach\s*\(\s*(?:'+source+r'|\$(?:items|orders|payments))\s+as\s+(?:\$\w+\s*=>\s*)?\$(\w+)\s*\)\s*\{[ \t]*\n',block))
            if len(loops)==1:
                loop=loops[0]
                line=loop[0]
                guard=loop[1]+"    if(!empty($"+loop[2]+"['free_request'])) continue;\n"
                patches[index]=(fn,line,line+guard)
                continue
            print('DIAGNOSTIC',fn,'loads',len(loads),'loops',len(loops))
            for line in block.splitlines():
                if re.search(r'\b(?:for|foreach|instantPay\w*)\s*\(',line):
                    print(re.sub(r"""(['"]).*?\1""","'...'",line.strip())[:140])
            need(False,file+' unknown order source '+fn)
    def verify():
        for fn,old,new in patches:
            if new and len(locations(new,fn))!=1: return False
        return True
    if verify(): return data
    edits=[]
    for number,(fn,old,new) in enumerate(patches,1):
        hits=locations(old,fn)
        need(len(hits)==1,file+' section '+str(number)+' '+fn+' expected unique match')
        i,j=hits[0]
        edits.append((i,j,new))
    last=len(text)
    for i,j,new in sorted(edits,reverse=True):
        need(j<=last,file+' overlap')
        text=text[:i]+new+text[j:]
        last=i
    need(verify(),file+' verification')
    return (text.replace('\n','\r\n') if crlf else text).encode()

def plan():
    files={n:b.encode() for n,b in assets.items()}
    for n in files:
        need(read(n) in (None,files[n]),'custom '+n)
    for n,tokens in {
        'campaign_lib.php':['campaignDiscountValidate','campaignDiscountReleaseUsage','checkoutCalculateDiscountCode'],
        'coupon_lib.php':['couponApplyDiscountThousands','couponPreviewForPlans'],
        'assets/orbit/orbit.js':['checkoutPost']
    }.items():
        data=read(n) or b''
        for token in tokens: need(token.encode() in data,n+' missing '+token)
    for n in ['instant_pay_lib.php','bigjay_controller/instant_pay_lib.php','instant-pay-api.php','buy.php','renew.php']:
        data=read(n)
        if n.startswith('bigjay_controller/') and (not data or b'function instantPayPath(' not in data): continue
        need(data,'missing '+n)
        files[n]=patch(n,data)
    changes={}
    for n,new in files.items():
        old=read(n)
        if n.endswith('.php'):
            subprocess.run(['php','-l'],input=new,check=True,stdout=subprocess.DEVNULL)
        elif shutil.which('node'):
            subprocess.run(['node','--check'],input=new,check=True)
        if old!=new:
            changes[n]=old,new
            print('READY',n)
        else: print('CURRENT',n)
    print('PRECHECK OK | CHANGES',len(changes))
    return changes

def write(name, data):
    p = root/name
    if data is None:
        p.unlink()
        return
    p.parent.mkdir(mode=0o755,exist_ok=True)
    fd,tmp = tempfile.mkstemp(dir=p.parent,prefix='.free97-',suffix=p.suffix)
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
    d = Path(tempfile.mkdtemp(dir=home,prefix='pnv-free97-'))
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
    need(d.parent==home and d.name.startswith('pnv-free97-'),'backup path')
    changes = {}
    for name,(a,b) in reversed(json.loads((d/'manifest.json').read_text()).items()):
        need(name in targets,'invalid target')
        current = read(name)
        old = (d/name).read_bytes() if a else None
        need(sha(current)==b and sha(old)==a,'rollback conflict '+name)
        changes[name] = current,old
    change(changes,lambda:None)
    print('ROLLBACK OK')

if __name__=='__main__':
    os.umask(0o022)
    need(len(sys.argv)==2 and sys.argv[1] in ('check','apply','rollback'),'use check, apply or rollback')
    with (home/'.pnv-free97.lock').open('a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        {'check':plan,'apply':apply,'rollback':rollback}[sys.argv[1]]()
