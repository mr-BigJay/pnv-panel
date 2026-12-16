#!/usr/bin/env python3
import os, sys, json, time, socketserver, subprocess, threading, tempfile, shutil, pathlib, pty, select, re, signal, stat
from collections import deque
R=pathlib.Path('/run/pnv-bale-manager'); D=pathlib.Path('/var/lib/pnv-bale-manager'); ROOT=pathlib.Path('/var/www/html')
SESSION=ROOT/'db/bale_user_session.bale'; PY=ROOT/'tools/postbank-venv/bin/python'; LISTENER=ROOT/'tools/postbank_bale_listener.py'; UNIT='postbank-listener.service'
LOCK=threading.RLock(); login={}; events=deque(maxlen=50); recovery_attempts=[]

def atomic(p,v):
    fd,n=tempfile.mkstemp(dir=p.parent,prefix='.tmp-');
    try:
        with os.fdopen(fd,'w') as f: json.dump(v,f); f.flush(); os.fsync(f.fileno())
        os.replace(n,p)
    finally:
        if os.path.exists(n): os.unlink(n)
def read(p):
    try: return json.loads(p.read_text())
    except (OSError,ValueError): return {}
def event(s):
    events.append({'at':int(time.time()),'event':s})
    atomic(D/'events.json',{'items':list(events)})
def ctl(a):
    if a not in ('start','stop','restart','reset-failed'): raise ValueError('action')
    r=subprocess.run(['/usr/bin/sudo','-n','/usr/bin/systemctl',a,UNIT],capture_output=True,timeout=35)
    if r.returncode: raise RuntimeError('service_action_failed')
def unit():
    r=subprocess.run(['/usr/bin/systemctl','show',UNIT,'-p','ActiveState','-p','SubState','-p','MainPID','-p','NRestarts'],capture_output=True,text=True,timeout=4)
    return dict(x.split('=',1) for x in r.stdout.splitlines() if '=' in x)
def status():
    u=unit(); h=read(R/'listener.json'); now=time.time(); current=h.get('pid')==int(u.get('MainPID','0') or 0) and u.get('ActiveState')=='active'; h=h if current else {}
    last=h.get('last_poll',0); healthy=bool(last and now-last<100 and not h.get('poll_error'))
    return {'unit':u,'health':h,'poll_healthy':healthy,'session_file':SESSION.is_file(),'login':login.get('stage','idle'),'login_error':login.get('error',''),'backup_exists':(D/'previous.bale').is_file(),'events':list(events),'auto_repair':bool(read(D/'settings.json').get('auto_repair')),'test':read(R/'result.json')}
def stop_child():
    p=login.get('proc')
    if p and p.poll() is None:
        try: os.killpg(p.pid,signal.SIGTERM); p.wait(timeout=4)
        except subprocess.TimeoutExpired: os.killpg(p.pid,signal.SIGKILL); p.wait(timeout=4)
        except ProcessLookupError: pass
    if 'fd' in login:
        try: os.close(login.pop('fd'))
        except OSError: pass

def clean_login():
    stop_child(); folder=login.get('folder');
    if folder: shutil.rmtree(folder,ignore_errors=True)
    login.clear()
def login_reader(p,fd):
    buf=''; deadline=time.monotonic()+600
    while time.monotonic()<deadline:
        with LOCK:
            if login.get('proc') is not p: return
        try:
            if not select.select([fd],[],[],.5)[0]:
                if p.poll() is not None: break
                continue
            chunk=os.read(fd,4096).decode('utf-8','replace')
        except OSError: break
        if not chunk: break
        buf=(buf+chunk)[-8000:]; plain=re.sub(r'\x1b\[[0-?]*[ -/]*[@-~]','',buf).lower()
        with LOCK:
            if login.get('proc') is not p: return
            if 'login successful' in plain:
                login['stage']='saving'; break
            if 'verification code sent' in plain or 'enter code:' in plain:
                if login.get('stage') in ('phone_sent','resending'): login['stage']='code'; login['sent_at']=time.time()
            if any(x in plain for x in ('invalid code','incorrect code','wrong code','invalid verification code')) and login.get('stage')=='verifying': login['stage']='code'; login['error']='invalid_code'
            if 'phone number:' in plain and login.get('stage')=='starting': login['stage']='phone'; os.write(fd,(login.pop('phone')+'\n').encode()); login['stage']='phone_sent'
        # Avoid old prompt text satisfying later stages.
        if '\n' in buf: buf=buf.rsplit('\n',1)[-1][-400:]
    with LOCK:
        if login.get('proc') is not p: return
        if login.get('stage')=='saving':
            target=login['folder']/'candidate.bale'
            # The library writes the session around successful authorization.
            for _ in range(25):
                if target.is_file() and target.stat().st_size>8:
                    time.sleep(.5); stop_child()
                    if target.is_file() and target.stat().st_size>8:
                        os.chmod(target,0o600); login['stage']='ready'; event('login_candidate_ready'); return
                    break
                time.sleep(.2)
        stop_child(); login['stage']='failed'; login['error']='login_failed_or_timeout'; event('login_failed')
def begin(phone,owner):
    if not re.fullmatch(r'(?:09\d{9}|98\d{10})',phone): raise ValueError('invalid_phone')
    if login.get('stage') not in (None,'failed'): raise ValueError('login_in_progress')
    if time.time()-read(D/'last_login.json').get('at',0)<30: raise ValueError('login_rate_limited')
    clean_login(); atomic(D/'last_login.json',{'at':time.time()}); folder=pathlib.Path(tempfile.mkdtemp(dir=D,prefix='login-')); master,slave=pty.openpty()
    try:
        p=subprocess.Popen([str(PY),str(LISTENER),'--session',str(folder/'candidate.bale'),'--login'],stdin=slave,stdout=slave,stderr=slave,cwd=ROOT,start_new_session=True,env={**os.environ,'PYTHONUNBUFFERED':'1','TERM':'dumb'})
    finally: os.close(slave)
    login.update(stage='starting',proc=p,fd=master,folder=folder,phone=phone,owner=owner,created=time.time()); threading.Thread(target=login_reader,args=(p,master),daemon=True).start(); event('login_started')
def replace_session(src):
    if not src.is_file() or src.stat().st_size<8: raise ValueError('session_missing')
    fd,tmp=tempfile.mkstemp(dir=SESSION.parent,prefix='.bsm-session-')
    try:
        with os.fdopen(fd,'wb') as f: f.write(src.read_bytes()); f.flush(); os.fsync(f.fileno())
        os.replace(tmp,SESSION)
    finally:
        if os.path.exists(tmp): os.unlink(tmp)
def perform(a,d):
    owner=d.get('owner','');
    if a=='status': return status()
    if a=='login_begin': begin(str(d.get('phone','')),owner)
    elif a.startswith('login_'):
        if login.get('owner')!=owner: raise ValueError('login_owner_mismatch')
        stage=login.get('stage')
        if a=='login_code':
            code=str(d.get('code',''))
            if stage!='code' or not re.fullmatch(r'\d{4,8}',code): raise ValueError('invalid_stage_or_code')
            login['stage']='verifying'; login['error']=''; os.write(login['fd'],(code+'\n').encode())
        elif a=='login_resend':
            if stage!='code' or time.time()-login.get('sent_at',0)<60: raise ValueError('resend_cooldown')
            login['stage']='resending'; os.write(login['fd'],b'resend\n')
        elif a=='login_cancel': clean_login(); event('login_cancelled')
        elif a=='login_apply':
            if stage!='ready': raise ValueError('candidate_not_ready')
            if status()['health'].get('busy'): raise ValueError('payment_processing')
            ctl('stop'); u=unit()
            if u.get('MainPID')!='0' or u.get('ActiveState') not in ('inactive','failed'): raise RuntimeError('listener_not_stopped')
            if SESSION.is_file():
                shutil.copyfile(SESSION,D/'previous.bale'); os.chmod(D/'previous.bale',0o600)
            replace_session(login['folder']/'candidate.bale'); clean_login(); event('session_installed'); ctl('reset-failed'); ctl('start'); event('listener_started_verify_poll')
        else: raise ValueError('unknown_action')
    elif a in ('start','stop','restart','restore','repair'):
        if login.get('stage') not in (None,'failed'): raise ValueError('login_in_progress')
        if a in ('stop','restart','restore','repair') and status()['health'].get('busy'): raise ValueError('payment_processing')
        if a=='restore':
            if not (D/'previous.bale').is_file(): raise ValueError('backup_missing')
            ctl('stop'); u=unit()
            if u.get('MainPID')!='0' or u.get('ActiveState') not in ('inactive','failed'): raise RuntimeError('listener_not_stopped')
            replace_session(D/'previous.bale'); ctl('reset-failed'); ctl('start'); event('backup_restored_verify_poll')
        elif a=='repair':
            s=status()
            if not s['poll_healthy']:
                if not SESSION.is_file(): raise ValueError('login_required')
                ctl('reset-failed'); ctl('restart'); event('repair_restart_verify_poll')
            else: event('repair_no_restart_healthy')
        else:
            if a in ('start','restart'): ctl('reset-failed')
            ctl(a); event('listener_'+a)
    elif a in ('test_ingest','test_forward','test_all'):
        if not status()['poll_healthy']: raise ValueError('listener_not_healthy')
        pending=read(R/'request.json')
        if pending and time.time()-pending.get('at',0)<100 and read(R/'result.json').get('id')!=pending.get('id'): raise ValueError('test_in_progress')
        atomic(R/'request.json',{'action':a,'id':os.urandom(8).hex(),'at':time.time()}); event('test_queued')
    elif a=='auto': atomic(D/'settings.json',{'auto_repair':d.get('enabled') is True}); event('auto_repair_changed')
    else: raise ValueError('unknown_action')
    return status()
class Handler(socketserver.StreamRequestHandler):
    def handle(self):
        self.connection.settimeout(4)
        try:
            raw=self.rfile.readline(4097)
            if len(raw)>4096: raise ValueError('request_too_large')
            d=json.loads(raw); a=d.get('action')
            with LOCK: out={'ok':True,'data':perform(a,d)}
        except (ValueError,RuntimeError) as e: out={'ok':False,'error':str(e) if re.fullmatch(r'[a-z_]+',str(e)) else 'request_failed'}
        except Exception: out={'ok':False,'error':'operation_failed'}
        try: self.wfile.write(json.dumps(out).encode()+b'\n')
        except OSError: pass
class Server(socketserver.ThreadingUnixStreamServer): daemon_threads=True

def watchdog():
    while True:
        time.sleep(20)
        try:
            with LOCK:
                if login and time.time()-login.get('created',0)>900: clean_login(); event('login_expired')
                if not read(D/'settings.json').get('auto_repair') or login: continue
                s=status(); u=s['unit']; h=s['health']; now=time.time()
                if u.get('ActiveState')!='active' or s['poll_healthy']: continue
                # No auto-restart while financial processing is in progress. Never retry auth indefinitely.
                if not h or h.get('busy') or now-h.get('last_poll',h.get('started',now))<180: continue
                recovery_attempts[:]=[t for t in read(D/'recovery.json').get('attempts',[]) if now-t<3600]
                if len(recovery_attempts)>=2 or (recovery_attempts and now-recovery_attempts[-1]<900): continue
                recovery_attempts.append(now); atomic(D/'recovery.json',{'attempts':recovery_attempts}); ctl('restart'); event('watchdog_restart_verify_poll')
        except Exception: pass
if __name__=='__main__':
    os.umask(0o077); R.mkdir(exist_ok=True); D.mkdir(exist_ok=True); events.extend(read(D/'events.json').get('items',[])[-50:]);
    for folder in D.glob('login-*'):
        if folder.is_dir() and not folder.is_symlink(): shutil.rmtree(folder,ignore_errors=True)
    sock=R/'manager.sock'; sock.unlink(missing_ok=True)
    threading.Thread(target=watchdog,daemon=True).start()
    with Server(str(sock),Handler) as server:
        os.chmod(sock,0o600); server.serve_forever()
