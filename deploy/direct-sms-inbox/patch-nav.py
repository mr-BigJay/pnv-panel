"""Install the Direct SMS navigation entries without replacing unrelated menu code."""
import sys
import re
from pathlib import Path

BALE = "            ['key' => 'bale', 'label' => 'بله', 'href' => pnvAdminUrl('bale.php')],"
OLD = "            ['key' => 'direct_sms', 'label' => 'واریز بانکی', 'href' => pnvAdminUrl('sms-inbox.php')],"
NAV = """            ...(is_file(__DIR__ . '/sms-inbox.php') ? [
                ['key' => 'direct_sms', 'label' => 'واریزهای بانکی', 'href' => pnvAdminUrl('sms-inbox.php')],
                ['key' => 'direct_sms_device', 'label' => 'اتصال گوشی و بانک‌ها', 'href' => pnvAdminUrl('sms-inbox.php?tab=device')],
            ] : []),"""
SIDEBAR = """<?php if(is_file(__DIR__ . '/sms-inbox.php')){ ?>
<a href="<?php echo htmlspecialchars(pnvAdminUrl('sms-inbox.php'), ENT_QUOTES, 'UTF-8'); ?>">
واریزهای بانکی
</a>
<a href="<?php echo htmlspecialchars(pnvAdminUrl('sms-inbox.php?tab=device'), ENT_QUOTES, 'UTF-8'); ?>">
اتصال گوشی و بانک‌ها
</a>
<?php } ?>"""

def patch_nav(s):
    if s.count(BALE) != 2:
        raise ValueError('unknown shared navigation structure')
    if s.count(NAV) == 2:
        if s.count("'key' => 'direct_sms'") != 2 or s.count("'key' => 'direct_sms_device'") != 2:
            raise ValueError('duplicate shared navigation')
        return s
    if s.count(NAV) != 0:
        raise ValueError('partial shared navigation patch')
    if s.count(OLD) not in (0, 2):
        raise ValueError('unknown existing SMS links')
    s = s.replace("\n" + OLD, "")
    if "'key' => 'direct_sms'" in s or "'key' => 'direct_sms_device'" in s:
        raise ValueError('unexpected existing SMS navigation')
    return s.replace(BALE, BALE + "\n" + NAV)

def patch_sidebar(s):
    if s.count(SIDEBAR) == 1:
        return s
    if "pnvAdminUrl('sms-inbox.php" in s:
        raise ValueError('unexpected existing sidebar SMS link')
    start = s.find('<div class="sidebar" id="adminSidebar">')
    if start < 0:
        raise ValueError('dashboard sidebar not found')
    pattern = r"""<a\s+href="<\?php echo htmlspecialchars\(pnvAdminUrl\('bale\.php'\), ENT_QUOTES, 'UTF-8'\); \?>">\s*بله — پرداخت آنی\s*</a>"""
    matches = list(re.finditer(pattern, s[start:]))
    if len(matches) != 1:
        raise ValueError('expected one dashboard Bale link')
    end = start + matches[0].end()
    return s[:end] + "\n\n" + SIDEBAR + s[end:]

def main():
    args = sys.argv[1:]
    sidebar = bool(args and args[0] == '--sidebar')
    if sidebar:
        args = args[1:]
    if len(args) != 2:
        raise SystemExit('usage: patch-nav.py [--sidebar] SOURCE DEST')
    src, dest = map(Path, args)
    try:
        result = (patch_sidebar if sidebar else patch_nav)(src.read_text(encoding='utf-8'))
    except ValueError as exc:
        raise SystemExit('STOP: ' + str(exc))
    dest.write_text(result, encoding='utf-8')

if __name__ == '__main__':
    main()
