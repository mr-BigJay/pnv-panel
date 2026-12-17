#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-dashboard-menu.sh'; exit 1; }
ROOT=/var/www/html
[[ -f $ROOT/admin/sms-inbox.php && -f $ROOT/bigjay_controller/sms-inbox.php ]] || { echo 'STOP: Direct SMS pages missing'; exit 1; }
B=$(mktemp -d /root/pnv-direct-menu-backup.XXXXXX)
FILES=("$ROOT/admin/index.php" "$ROOT/admin/admin_nav.php")
for f in "${FILES[@]}"; do
    [[ -f "$f" && ! -L "$f" ]] || { echo "STOP: unsupported file $f"; exit 1; }
done
# A standard controller shim delegates to admin/index.php. A full copied dashboard
# can also be supported when it has the same recognizable sidebar.
C=$ROOT/bigjay_controller/index.php
[[ -f "$C" && ! -L "$C" ]] || { echo 'STOP: unknown controller layout'; exit 1; }
if grep -Fq 'id="adminSidebar"' "$C"; then
    FILES+=("$C")
elif ! grep -Fq "/admin/index.php" "$C"; then
    echo 'STOP: unknown controller dashboard layout'; exit 1
fi
STAGES=()
applied=0
committed=0
cleanup(){
    local rc=$?
    if ((committed==0 && applied>0)); then
        for ((j=applied-1;j>=0;j--)); do cp -a -- "$B/$j.original" "${FILES[$j]}" || echo "RESTORE FAILED: ${FILES[$j]}"; done
    fi
    for stage in "${STAGES[@]}"; do rm -f -- "$stage"; done
    exit "$rc"
}
trap cleanup EXIT
for i in "${!FILES[@]}"; do
    f=${FILES[$i]}
    cp -a -- "$f" "$B/$i.original"
    t=$(mktemp "$(dirname "$f")/.direct-menu-XXXXXX")
    STAGES+=("$t")
    if [[ "$f" == */admin_nav.php ]]; then
        python3 patch-nav.py "$f" "$t"
    else
        python3 patch-nav.py --sidebar "$f" "$t"
    fi
    chown --reference="$f" "$t"
    chmod --reference="$f" "$t"
    php -l "$t"
    diff -u "$f" "$t" > "$B/$i.diff" || [[ $? = 1 ]]
done
for i in "${!FILES[@]}"; do
    if ! cmp -s "${FILES[$i]}" "$B/$i.original"; then
        echo 'STOP: dashboard changed while staging'; exit 1
    fi
done
for i in "${!FILES[@]}"; do
    mv -fT -- "${STAGES[$i]}" "${FILES[$i]}"
    applied=$((i+1))
done
committed=1
printf '\nDIRECT SMS DASHBOARD MENU UPGRADE COMPLETE\nBackup: %s\n' "$B"
echo 'Only menu links changed. No service restart or payment changes.'
