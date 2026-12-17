#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-multibank.sh'; exit 1; }
FILES=(payment.php inbox.php sms-direct-ingest.php admin-sms-inbox.php)
TARGETS=(/opt/pnv-direct-sms/payment.php /opt/pnv-direct-sms/inbox.php /var/www/html/sms-direct-ingest.php /var/www/html/admin/sms-inbox.php)
OLD=(b2c05ae42dea6de0e8e5e217cd4f005e7c793efe c97699377b177ceb559b47076dcd67ad5b471129 cad860afb91c060a180d29c2673f6428cc4d0d77 d24db913b4801950b4c99fb80f12405b7f599312)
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
if ((same)); then echo 'V0.8 already installed'; exit 0; fi
for i in "${!FILES[@]}"; do
    t=${TARGETS[$i]}
    [[ $(git hash-object "$t") = "${OLD[$i]}" ]] || { echo "STOP: $t differs from expected V0.7.3"; exit 1; }
done
B=$(mktemp -d /root/pnv-direct-multibank-backup.XXXXXX)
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
    stage=$(mktemp "$(dirname "$t")/.multibank-XXXXXX")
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
printf '\nDIRECT PAYMENT V0.8 MULTIBANK UPGRADE COMPLETE\nBackup: %s\n' "$B"
echo 'Existing PostBank settings and state preserved. No payment replay, service restart or core engine change.'
