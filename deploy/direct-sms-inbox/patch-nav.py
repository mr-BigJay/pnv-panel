import sys
from pathlib import Path
src,dest=map(Path,sys.argv[1:])
s=src.read_text()
needle="            ['key' => 'bale', 'label' => 'بله', 'href' => pnvAdminUrl('bale.php')],"
addition="\n            ['key' => 'direct_sms', 'label' => 'واریز بانکی', 'href' => pnvAdminUrl('sms-inbox.php')],"
if 'direct_sms' in s or s.count(needle)!=2:
    raise SystemExit('STOP: unknown navigation structure or link already installed')
dest.write_text(s.replace(needle,needle+addition))
