"""Select real Bale settings pages, excluding the known PHP forwarding shim."""
from pathlib import Path
import re
import sys

WRAPPER = """<?php
$target = dirname(__DIR__) . '/admin/bale.php';
if(is_file($target)){
    require $target;
    return;
}
if(is_file(__DIR__ . '/../admin/bale.php')){
    require __DIR__ . '/../admin/bale.php';
    return;
}
http_response_code(404);
echo 'bale.php not found';
"""

def normalized(text):
    return re.sub(r'\s+', ' ', text.strip())

def select_pages(root):
    root = Path(root)
    primary = root / 'admin/bale.php'
    if not primary.is_file():
        raise ValueError('Primary Bale page missing')
    pages = [primary]
    for rel in ('bigjay_controller/bale.php', 'bigjay_controller/admin/bale.php'):
        candidate = root / rel
        if not candidate.is_file():
            continue
        if candidate.resolve() == primary.resolve():
            continue
        if rel == 'bigjay_controller/bale.php' and not candidate.is_symlink() and normalized(candidate.read_text()) == normalized(WRAPPER):
            continue
        pages.append(candidate)
    return pages

if __name__ == '__main__':
    for page in select_pages(sys.argv[1]):
        print(page)
