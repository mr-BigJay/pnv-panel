import unittest, tempfile, pathlib, time, asyncio, json, os
from unittest.mock import patch, AsyncMock
import manager as m
import health as h

class ManagerTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory(); p=pathlib.Path(self.tmp.name)
        self.r=p/'run'; self.d=p/'data'; self.r.mkdir(); self.d.mkdir()
        self.session=p/'session.bale'; self.session.write_bytes(b'old-session-content')
        self.patch=patch.multiple(m,R=self.r,D=self.d,SESSION=self.session);self.patch.start()
        m.login.clear(); m.events.clear()
    def tearDown(self): self.patch.stop();self.tmp.cleanup()
    def test_running_not_healthy_without_poll(self):
        with patch.object(m,'unit',return_value={'ActiveState':'active','MainPID':'10'}):
            self.assertFalse(m.status()['poll_healthy'])
    def test_live_poll_and_stale_pid_and_error(self):
        with patch.object(m,'unit',return_value={'ActiveState':'active','MainPID':'10'}):
            for pid,age,error,expected in [(10,2,None,True),(11,2,None,False),(10,120,None,False),(10,2,'ConnectionResetError',False)]:
                m.atomic(self.r/'listener.json',{'pid':pid,'last_poll':time.time()-age,'poll_error':error})
                self.assertEqual(m.status()['poll_healthy'],expected)
    def test_no_arbitrary_systemctl(self):
        with self.assertRaises(ValueError): m.ctl('daemon-reload')
        with self.assertRaises(ValueError): m.perform('shell',{})
    def test_otp_owner_and_stage(self):
        m.login.update(owner='a',stage='code')
        with self.assertRaises(ValueError):m.perform('login_code',{'owner':'b','code':'123456'})
        with self.assertRaises(ValueError):m.perform('login_code',{'owner':'a','code':'bad'})
    def test_session_replace_private(self):
        new=self.d/'new.bale';new.write_bytes(b'new-session-content');m.replace_session(new)
        self.assertEqual(self.session.read_bytes(),new.read_bytes());self.assertEqual(self.session.stat().st_mode&0o777,0o600)
    def test_test_queue_requires_healthy(self):
        with patch.object(m,'status',return_value={'poll_healthy':False}):
            with self.assertRaises(ValueError):m.perform('test_all',{})
        with patch.object(m,'status',return_value={'poll_healthy':True}):
            m.perform('test_all',{});q=m.read(self.r/'request.json');self.assertEqual(q['action'],'test_all')
            with self.assertRaises(ValueError):m.perform('test_all',{})
    def test_repair_does_not_restart_healthy(self):
        with patch.object(m,'status',return_value={'poll_healthy':True,'health':{}}),patch.object(m,'ctl') as ctl:
            m.perform('repair',{});ctl.assert_not_called()
    def test_busy_protects_manual_restart(self):
        with patch.object(m,'status',return_value={'poll_healthy':False,'health':{'busy':1}}),patch.object(m,'ctl') as ctl:
            with self.assertRaisesRegex(ValueError,'payment_processing'):m.perform('restart',{})
            ctl.assert_not_called()
    def test_only_fixed_nonfinancial_message_sent(self):
        class Client: send_message=AsyncMock()
        with patch.object(h,'R',self.r),patch.object(h,'LAST_TEST',''):
            m.atomic(self.r/'request.json',{'action':'test_all','id':'a','at':time.time()})
            resolve=AsyncMock(return_value=(123,'BOT'));post=AsyncMock(return_value={'_http':200,'ignored':True})
            asyncio.run(h.test(Client(),None,'bot','url','secret',resolve,post))
            self.assertEqual(Client.send_message.call_args.kwargs['text'],'PNV HEALTHCHECK')
            self.assertEqual(post.call_args.args[2],'PNV HEALTHCHECK')
            self.assertEqual(m.read(self.r/'result.json')['ingest'],'safe_ignored')
            asyncio.run(h.test(Client(),None,'bot','url','secret',resolve,post));self.assertEqual(post.call_count,1)
    def test_interactive_login_pty_simulation(self):
        import sys
        script=self.d/'fake_login.py'
        script.write_text("import argparse\nfrom pathlib import Path\np=argparse.ArgumentParser();p.add_argument('--session');p.add_argument('--login',action='store_true');a=p.parse_args()\ninput('Phone number: ')\nprint('Verification code sent!',flush=True)\ncode=input('Enter code: ')\nif code!='123456':\n print('Invalid code',flush=True)\n code=input('Enter code: ')\nif code=='123456':\n Path(a.session).write_bytes(b'new-session-content')\n print('Login successful!',flush=True)\n")
        def wait(stage):
            end=time.monotonic()+5
            while time.monotonic()<end:
                with m.LOCK:
                    if m.login.get('stage')==stage:return
                time.sleep(.025)
            self.fail('expected '+stage+' got '+str(m.login.get('stage')))
        with patch.multiple(m,PY=pathlib.Path(sys.executable),LISTENER=script,ROOT=self.d):
            try:
                with m.LOCK:m.begin('09123456789','owner')
                wait('code')
                with m.LOCK:
                    m.login['stage']='verifying';os.write(m.login['fd'],b'111111\n')
                wait('code')
                with m.LOCK:
                    m.login['stage']='verifying';os.write(m.login['fd'],b'123456\n')
                wait('ready')
                self.assertEqual(self.session.read_bytes(),b'old-session-content')
                self.assertTrue((m.login['folder']/'candidate.bale').is_file())
            finally:
                with m.LOCK:m.clean_login()
    def test_ingest_paid_not_pass(self):
        class Client: pass
        with patch.object(h,'R',self.r),patch.object(h,'LAST_TEST',''):
            m.atomic(self.r/'request.json',{'action':'test_ingest','id':'b','at':time.time()})
            asyncio.run(h.test(Client(),None,'bot','url','secret',None,AsyncMock(return_value={'_http':200,'paid':True})))
            self.assertEqual(m.read(self.r/'result.json')['ingest'],'unexpected_response')
if __name__=='__main__':unittest.main()
