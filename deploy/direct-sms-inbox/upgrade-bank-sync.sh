#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-bank-sync.sh'; exit 1; }
FILES=(payment.php inbox.php sms-direct-ingest.php admin-sms-inbox.php)
TARGETS=(/opt/pnv-direct-sms/payment.php /opt/pnv-direct-sms/inbox.php /var/www/html/sms-direct-ingest.php /var/www/html/admin/sms-inbox.php)
OLD=(36a92343c74c716059fa46e559551a116f396c43 a1828bf4514346b5c79f459e1b3dcd82cdadce1e 6af6f99377c0f708b5da5bac610e708d097a9543 5bb2541dfc909849b5a27f679ec9d501676f2adb)
same=1
for i in "${!FILES[@]}"; do
    f=${FILES[$i]}
    t=${TARGETS[$i]}
    [[ -f "$t" && ! -L "$t" ]] || { echo "STOP: missing regular target $t"; exit 1; }
    php -l "$f"
    if ! cmp -s "$f" "$t"; then same=0; fi
done
php tests.php
php test_payment.php
if ((same)); then echo 'V0.9 already installed'; exit 0; fi
for i in "${!FILES[@]}"; do
    t=${TARGETS[$i]}
    [[ $(git hash-object "$t") = "${OLD[$i]}" ]] || { echo "STOP: $t differs from expected V0.8"; exit 1; }
done
B=$(mktemp -d /root/pnv-direct-bank-sync-backup.XXXXXX)
STAGES=()
applied=0
committed=0
cleanup() {
    local rc=$?
    if ((committed==0 && applied>0)); then
        echo 'Upgrade incomplete; restoring changed files.'
        for ((j=applied-1;j>=0;j--)); do
            cp -a -- "$B/${FILES[$j]}" "${TARGETS[$j]}" || echo "RESTORE FAILED: ${TARGETS[$j]}"
        done
    fi
    for stage in "${STAGES[@]}"; do rm -f -- "$stage"; done
    exit "$rc"
}
trap cleanup EXIT
for i in "${!FILES[@]}"; do
    f=${FILES[$i]}
    t=${TARGETS[$i]}
    cp -a -- "$t" "$B/$f"
    stage=$(mktemp "$(dirname "$t")/.bank-sync-XXXXXX")
    STAGES+=("$stage")
    cp -- "$f" "$stage"
    chown --reference="$t" "$stage"
    chmod --reference="$t" "$stage"
    php -l "$stage"
done
for i in "${!FILES[@]}"; do
    mv -fT -- "${STAGES[$i]}" "${TARGETS[$i]}"
    applied=$((i+1))
done
committed=1
printf '\nDIRECT PAYMENT V0.9 BANK SYNC UPGRADE COMPLETE\nBackup: %s\n' "$B"
echo 'Existing PostBank settings and state preserved. No payment replay, service restart or core engine change.'
