"""Run with the support-media-telegram-cbea checkout as the sole argument."""
import runpy, sys, shutil, tempfile
from pathlib import Path

base = Path(__file__).resolve().parents[1]
src = Path(sys.argv[1])
with tempfile.TemporaryDirectory() as work:
    home = Path(work)
    root = home/'html'
    (root/'assets').mkdir(parents=True)
    (root/'admin').mkdir()
    for path in ['support.php','admin/support.php']:
        shutil.copy2(src/path,root/path)
    sentinel = root/'db/support.json'
    sentinel.parent.mkdir()
    sentinel.write_bytes(b'untouched')
    tools = runpy.run_path(str(base/'scripts/deploy-support-webk.py'))
    tools['apply'].__globals__.update(root=root,home=home,latest=home/'last')
    tools['apply']()
    assert not tools['plan']()
    assert sentinel.read_bytes()==b'untouched'
    tools['rollback']()
    for path in ['support.php','admin/support.php']:
        assert (src/path).read_bytes()==(root/path).read_bytes()
    assert not list((root/'assets/support-webk').iterdir())
