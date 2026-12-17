#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-conversation.sh'; exit 1; }
ROOT=/var/www/html
OPT=/opt/pnv-direct-sms
STATE=/var/lib/pnv-direct-sms
[[ -d $OPT && ! -L $OPT && -d $STATE && ! -L $STATE && -f $STATE/state.json ]] || { echo 'STOP: Direct V0.5 not installed'; exit 1; }
SOURCES=(inbox.php sms-direct-ingest.php admin-sms-inbox.php)
TARGETS=("$OPT/inbox.php" "$ROOT/sms-direct-ingest.php" "$ROOT/admin/sms-inbox.php")
OLD=(a75857f63af828b438c1aa07c3797f15bda382c6 a27d5c5cecbed5a0c09d945b8750f6c1ba0c07e3 af276eac9e9eccf0e2b33d0f1d383c75b7457469)
for f in "${SOURCES[@]}" tests.php; do php -l "$f"; done
php tests.php
already=1
for i in 0 1 2; do
 [[ -f ${TARGETS[i]} && ! -L ${TARGETS[i]} && $(stat -c '%u:%a' "${TARGETS[i]}") = 0:644 ]] || { echo 'STOP: unexpected file permissions'; exit 1; }
 if ! cmp -s "${SOURCES[i]}" "${TARGETS[i]}"; then already=0; fi
done
if [[ $already = 1 ]]; then echo 'V0.6 already installed'; exit 0; fi
for i in 0 1 2; do
 [[ $(git hash-object "${TARGETS[i]}") = "${OLD[i]}" ]] || { echo "STOP: local file differs: ${TARGETS[i]}"; exit 1; }
done
B=$(mktemp -d /root/pnv-direct-conversation-backup.XXXXXX)
: > "$B/protected.sha256"
for i in 0 1 2; do cp -a "${TARGETS[i]}" "$B/${SOURCES[i]}"; done
for d in "$ROOT" "$ROOT/bigjay_controller"; do
 for n in bale.php bale_lib.php bale-webhook.php postbank-ingest.php instant_pay_lib.php xui_lib.php renew_reserve_lib.php; do
  [[ ! -f $d/$n ]] || sha256sum "$d/$n" >> "$B/protected.sha256"
 done
done
for f in "$ROOT/admin/admin_nav.php" "$ROOT/bigjay_controller/sms-inbox.php" "$ROOT/tools/postbank_bale_listener.py" /opt/pnv-bale-manager/api.php /opt/pnv-bale-manager/widget.php /opt/pnv-bale-manager/manager.py /opt/pnv-bale-manager/health.py; do
 [[ ! -f $f ]] || sha256sum "$f" >> "$B/protected.sha256"
done
put(){ local src=$1 dest=$2 temp; temp=$(mktemp "$(dirname "$dest")/.ds-XXXXXX"); install -o root -g root -m 0644 "$src" "$temp"; mv -fT "$temp" "$dest"; }
rollback(){ rc=$?;trap - ERR;set +e;echo "Upgrade failed; restoring files from $B";for i in 2 1 0; do put "$B/${SOURCES[i]}" "${TARGETS[i]}";done;exit "$rc"; }
trap rollback ERR
for i in 0 1 2; do put "${SOURCES[i]}" "${TARGETS[i]}"; done
sha256sum -c "$B/protected.sha256"
runuser -u www-data -- php -r "require '$OPT/inbox.php';dsState(fn(array &\$s)=>\$s,false);echo 'EXISTING PRIVATE STATE OK'.PHP_EOL;"
trap - ERR
printf '\nDIRECT CONVERSATION V0.6 UPGRADE COMPLETE\nBackup: %s\n' "$B"
echo 'No state reset, service restart or payment logic change. Existing pairing remains valid.'
