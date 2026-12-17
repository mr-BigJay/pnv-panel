#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-payment.sh'; exit 1; }
ROOT=/var/www/html
OPT=/opt/pnv-direct-sms
STATE=/var/lib/pnv-direct-sms
[[ -d $OPT && ! -L $OPT && -d $STATE && ! -L $STATE && -f $STATE/state.json ]] || { echo 'STOP: Direct SMS Inbox not installed'; exit 1; }
SOURCES=(inbox.php sms-direct-ingest.php admin-sms-inbox.php payment.php)
TARGETS=("$OPT/inbox.php" "$ROOT/sms-direct-ingest.php" "$ROOT/admin/sms-inbox.php" "$OPT/payment.php")
OLD05=(a75857f63af828b438c1aa07c3797f15bda382c6 a27d5c5cecbed5a0c09d945b8750f6c1ba0c07e3 af276eac9e9eccf0e2b33d0f1d383c75b7457469)
OLD06=(9f1bd84c3e9ef745db7efec778fe5a422fb92f6f 7643cab571d1b358ac8741498545c1f22fdc584b 6e03326a051ba4cc50430294b482e807ee954561)
for f in "${SOURCES[@]}" tests.php test_payment.php; do php -l "$f"; done
php tests.php
php test_payment.php
already=1
for i in 0 1 2 3; do
 if [[ -e ${TARGETS[i]} || -L ${TARGETS[i]} ]]; then
  [[ -f ${TARGETS[i]} && ! -L ${TARGETS[i]} && $(stat -c '%u:%a' "${TARGETS[i]}") = 0:644 ]] || { echo 'STOP: unexpected file permissions'; exit 1; }
 else
  [[ $i = 3 ]] || { echo 'STOP: missing Direct Inbox file'; exit 1; }
 fi
 if ! cmp -s "${SOURCES[i]}" "${TARGETS[i]}"; then already=0; fi
done
if [[ $already = 1 ]]; then echo 'V0.7 already installed'; exit 0; fi
[[ ! -e ${TARGETS[3]} && ! -L ${TARGETS[3]} ]] || { echo 'STOP: unexpected payment adapter exists'; exit 1; }
v05=1;v06=1
for i in 0 1 2; do
 h=$(git hash-object "${TARGETS[i]}")
 [[ $h = "${OLD05[i]}" ]] || v05=0
 [[ $h = "${OLD06[i]}" ]] || v06=0
done
[[ $v05 = 1 || $v06 = 1 ]] || { echo 'STOP: installed version differs from 0.5/0.6; review first'; exit 1; }
B=$(mktemp -d /root/pnv-direct-payment-backup.XXXXXX)
: > "$B/protected.sha256"
for i in 0 1 2; do cp -a "${TARGETS[i]}" "$B/${SOURCES[i]}"; done
for d in "$ROOT" "$ROOT/bigjay_controller"; do
 for n in bale.php bale_lib.php bale-webhook.php postbank-ingest.php instant_pay_lib.php xui_lib.php renew_reserve_lib.php date_lib.php; do
  [[ ! -f $d/$n ]] || sha256sum "$d/$n" >> "$B/protected.sha256"
 done
done
for f in "$ROOT/admin/admin_nav.php" "$ROOT/bigjay_controller/sms-inbox.php" "$ROOT/tools/postbank_bale_listener.py" /opt/pnv-bale-manager/api.php /opt/pnv-bale-manager/widget.php /opt/pnv-bale-manager/manager.py /opt/pnv-bale-manager/health.py; do
 [[ ! -f $f ]] || sha256sum "$f" >> "$B/protected.sha256"
done
put(){ local src=$1 dest=$2 temp; temp=$(mktemp "$(dirname "$dest")/.ds-XXXXXX"); install -o root -g root -m 0644 "$src" "$temp"; mv -fT "$temp" "$dest"; }
rollback(){ rc=$?;trap - ERR;set +e;echo "Upgrade failed; restoring files from $B";for i in 2 1 0; do put "$B/${SOURCES[i]}" "${TARGETS[i]}";done;rm -f -- "${TARGETS[3]}";exit "$rc"; }
trap rollback ERR
for i in 0 3 1 2; do put "${SOURCES[i]}" "${TARGETS[i]}"; done
sha256sum -c "$B/protected.sha256"
runuser -u www-data -- php -r "require '$OPT/inbox.php';require '$OPT/payment.php';dsState(function(array &\$s){\$p=dsPayPolicy(\$s);if(\$p['manual']||\$p['auto'])throw new RuntimeException('Unexpected enabled payment policy');echo 'PRIVATE STATE OK; PAYMENT OFF BY DEFAULT'.PHP_EOL;},false);"
# Verify existing API, store, date and engine functions without touching real orders.
runuser -u www-data -- php -r "require '$ROOT/instant_pay_lib.php'; foreach(['instantPayMarkPaid','instantPayWithStoreLock','instantPayMatchGraceSeconds','xuiLoadPayments','pnvParseJalaliDateTime'] as \$f)if(!function_exists(\$f))exit(1); echo 'EXISTING ENGINE AVAILABLE'.PHP_EOL;"
trap - ERR
printf '\nDIRECT PAYMENT V0.7 UPGRADE COMPLETE\nBackup: %s\n' "$B"
echo 'No state reset, service restart or existing payment file change. Configure account mapping and opt in via dashboard.'
