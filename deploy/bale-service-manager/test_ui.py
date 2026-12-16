"""Static contract tests; optional real-browser checks are separate."""
import re
import unittest
from html.parser import HTMLParser
from pathlib import Path

HERE=Path(__file__).resolve().parent
WIDGET=(HERE/'widget.php').read_text()
MARKUP=WIDGET.split('<script>',1)[0]
JS=WIDGET.split('<script>',1)[1]
class Parser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.tags=[]
    def handle_starttag(self,tag,attrs):
        self.tags.append((tag,dict(attrs)))

class UiTests(unittest.TestCase):
    def setUp(self):
        p=Parser();p.feed(MARKUP);self.tags=p.tags
    def test_six_tabs_and_panels(self):
        names=['overview','service','session','tests','events','settings']
        tabs=[a for t,a in self.tags if a.get('role')=='tab']
        panels=[a for t,a in self.tags if a.get('role')=='tabpanel']
        self.assertEqual([a['data-tab'] for a in tabs],names)
        self.assertEqual([a['id'] for a in panels],['bsPanel-'+n for n in names])
        for a,b in zip(tabs,panels):
            self.assertEqual(a['aria-controls'],b['id'])
            self.assertEqual(b['aria-labelledby'],a['id'])
        self.assertEqual(sum(a['aria-selected']=='true' for a in tabs),1)
        self.assertEqual(sum('hidden' not in a for a in panels),1)
    def test_unique_ids_and_live_elements(self):
        ids=[a['id'] for _,a in self.tags if 'id' in a]
        self.assertEqual(len(ids),len(set(ids)))
        for key in re.findall(r"\$\('([^']+)'\)",JS):
            if key=='bsStep':continue
            self.assertIn(key,ids)
    def test_original_actions_preserved(self):
        expected={'diagnose','repair','start','stop','restart','login_begin','login_code','login_resend','login_apply','login_cancel','restore','test_forward','test_ingest','admin_test'}
        actions=[a for _,a in self.tags if 'data-a' in a]
        self.assertEqual({a['data-a'] for a in actions},expected)
        self.assertTrue(all(a.get('type')=='button' for a in actions))
        self.assertIn("call('auto'",JS)
    def test_csrf_and_same_origin(self):
        self.assertIn("$_SESSION['bsm_csrf']",JS)
        self.assertIn("'X-BSM-CSRF':csrf",JS)
        self.assertIn("credentials:'same-origin'",JS)
        self.assertIn("form.querySelector('[name=\"bsm_csrf\"]')",JS)
    def test_settings_form_moved_not_cloned(self):
        self.assertIn("DOMContentLoaded",JS)
        self.assertIn("dest.append(form,guide)",JS)
        self.assertNotIn("cloneNode",JS)
        self.assertIn("form.querySelector('[name=\"save\"]')",JS)
        self.assertIn("form.addEventListener('submit'",JS)
    def test_mobile_and_keyboard(self):
        self.assertIn('@media(max-width:600px)',MARKUP)
        self.assertIn('overflow-x:auto',MARKUP)
        self.assertIn('grid-template-columns:minmax(0,1fr)',MARKUP)
        self.assertIn('ArrowLeft',JS)
        self.assertIn('ArrowRight',JS)
        self.assertIn("history.replaceState",JS)

if __name__=='__main__':unittest.main()
