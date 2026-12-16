import tempfile
import unittest
from pathlib import Path
from page_targets import select_pages, WRAPPER

class PageTargetsTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)
        self.primary = self.root / 'admin/bale.php'
        self.primary.parent.mkdir()
        self.primary.write_text('<?php echo "settings";')
        self.controller = self.root / 'bigjay_controller/bale.php'
        self.controller.parent.mkdir()
    def tearDown(self):
        self.temp.cleanup()
    def test_exact_production_wrapper_is_not_patched(self):
        self.controller.write_text(WRAPPER)
        self.assertEqual(select_pages(self.root), [self.primary])
    def test_distinct_settings_page_is_retained(self):
        self.controller.write_text('<?php echo "independent settings";')
        self.assertEqual(select_pages(self.root), [self.primary,self.controller])
    def test_unknown_wrapper_is_not_silently_skipped(self):
        self.controller.write_text(WRAPPER.replace("require $target;", "require 'other.php';"))
        self.assertEqual(select_pages(self.root), [self.primary,self.controller])
    def test_symlink_alias_is_not_patched_twice(self):
        self.controller.symlink_to(self.primary)
        self.assertEqual(select_pages(self.root), [self.primary])
    def test_nested_controller_page_is_retained(self):
        self.controller.write_text(WRAPPER)
        nested=self.controller.parent/'admin/bale.php'
        nested.parent.mkdir()
        nested.write_text('<?php echo "independent";')
        self.assertEqual(select_pages(self.root), [self.primary,nested])
    def test_missing_primary_fails(self):
        self.primary.unlink()
        with self.assertRaises(ValueError):
            select_pages(self.root)

if __name__ == '__main__': unittest.main()
