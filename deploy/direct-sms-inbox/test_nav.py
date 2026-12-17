import importlib.util
from pathlib import Path
import unittest

here=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('patch_nav', here/'patch-nav.py')
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class MenuTests(unittest.TestCase):
    def test_existing_install(self):
        old=('prefix\n'+m.BALE+'\n'+m.OLD+'\n')*2
        expected=('prefix\n'+m.BALE+'\n'+m.NAV+'\n')*2
        self.assertEqual(m.patch_nav(old),expected)
        self.assertEqual(m.patch_nav(expected),expected)

    def test_uninstalled_source(self):
        old=(m.BALE+'\n')*2
        self.assertEqual(m.patch_nav(old),(m.BALE+'\n'+m.NAV+'\n')*2)

    def test_sidebar(self):
        old="""<div class="sidebar" id="adminSidebar">
<a href="<?php echo htmlspecialchars(pnvAdminUrl('bale.php'), ENT_QUOTES, 'UTF-8'); ?>">

بله — پرداخت آنی

</a>
<p>unrelated</p>
</div>"""
        out=m.patch_sidebar(old)
        self.assertEqual(out.replace('\n\n'+m.SIDEBAR,''),old)
        self.assertEqual(m.patch_sidebar(out),out)
        self.assertIn("sms-inbox.php?tab=device",out)

    def test_unknown_structure_stops(self):
        with self.assertRaises(ValueError): m.patch_sidebar('unrelated')
        with self.assertRaises(ValueError): m.patch_nav(m.BALE)
        with self.assertRaises(ValueError): m.patch_nav(m.BALE+'\n'+m.OLD+'\n'+m.BALE)

if __name__=='__main__': unittest.main()
