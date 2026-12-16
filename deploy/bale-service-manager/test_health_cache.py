"""Run real PHP cache helpers in an isolated temporary directory."""
import json
import subprocess
import tempfile
import unittest
from pathlib import Path
HERE=Path(__file__).resolve().parent
API=(HERE/'api.php').read_text()
WIDGET=(HERE/'widget.php').read_text()
HELPERS=API[API.index('function bsmHealthFingerprint'):API.index("if($a==='api_check')")]
class CacheTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.dir=Path(self.tmp.name)
        self.php=self.dir/'test.php'
        self.php.write_text("<?php\nfunction baleAdminChatIds($c){return $c['admins']??[];}\n"+HELPERS.replace('/var/lib/pnv-bale-manager',str(self.dir))+"""
$c=['enabled'=>true,'bot_token'=>'private-token','bot_username'=>'bot','ingest_secret'=>'private-secret','admins'=>['1']];
$op=$argv[1];
if($op==='write'){echo json_encode(bsmHealthWrite($c,['api'=>true,'webhook'=>true,'checked_at'=>time()+(int)$argv[2]]));}
else{if($op==='changed')$c['bot_token']='different';echo json_encode(bsmHealthRead($c));}
""")
    def tearDown(self): self.tmp.cleanup()
    def php_call(self,*args):
        return json.loads(subprocess.check_output(['php',str(self.php),*map(str,args)],text=True))
    def test_persistence_across_processes(self):
        self.assertTrue(self.php_call('write',0))
        v=self.php_call('read')
        self.assertTrue(v['api']);self.assertTrue(v['webhook']);self.assertFalse(v['stale'])
    def test_configuration_change_invalidates(self):
        self.assertTrue(self.php_call('write',0))
        self.assertIsNone(self.php_call('changed'))
    def test_expired_result_not_fresh(self):
        self.assertTrue(self.php_call('write',-301))
        self.assertTrue(self.php_call('read')['stale'])
    def test_missing_corrupt_future_cache(self):
        self.assertIsNone(self.php_call('read'))
        (self.dir/'api-health.json').write_text('broken')
        self.assertIsNone(self.php_call('read'))
        self.assertTrue(self.php_call('write',60))
        self.assertIsNone(self.php_call('read'))
    def test_private_and_no_plaintext_credentials(self):
        self.assertTrue(self.php_call('write',0))
        f=self.dir/'api-health.json'
        self.assertEqual(f.stat().st_mode&0o777,0o600)
        self.assertNotIn('private-token',f.read_text())
        self.assertNotIn('private-secret',f.read_text())
    def test_readonly_refresh_and_display_contract(self):
        self.assertIn("api=state.api_health||{}",WIDGET)
        self.assertIn("await call('api_check',{force})",WIDGET)
        self.assertIn("if(api.stale)",WIDGET)
        self.assertIn("t.ingest==='safe_ignored'&&t.ingest_http===200",WIDGET)
        self.assertIn("$v['data']['api_health']=bsmHealthRead($current)",API)
        self.assertIn('LOCK_EX|LOCK_NB',API)
        self.assertIn("if(!hash_equals(bsmHealthFingerprint($c),bsmHealthFingerprint(baleLoadConfig())))",API)
if __name__=='__main__': unittest.main()
