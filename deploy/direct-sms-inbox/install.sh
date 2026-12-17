#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash install.sh'; exit 1; }
ROOT=/var/www/html
OPT=/opt/pnv-direct-sms
STATE=/var/lib/pnv-direct-sms
NAV=$ROOT/admin/admin_nav.php
[[ -f $NAV && ! -L $NAV && -f $ROOT/admin/auth.php && -d $ROOT/bigjay_controller ]] || { echo 'STOP: unsupported admin layout'; exit 1; }
for f in "$OPT" "$STATE" "$ROOT/admin/sms-inbox.php" "$ROOT/bigjay_controller/sms-inbox.php" "$ROOT/sms-direct-ingest.php"; do
 [[ ! -e $f && ! -L $f ]] || { echo "STOP: existing path $f; do not overwrite"; exit 1; }
done
for f in inbox.php sms-direct-ingest.php admin-sms-inbox.php controller-sms-inbox.php payment.php tests.php test_payment.php; do php -l "$f"; done
php tests.php
php test_payment.php
B=$(mktemp -d /root/pnv-direct-sms-backup.XXXXXX)
cp -a "$NAV" "$B/admin_nav.php"
python3 patch-nav.py "$NAV" "$B/admin_nav.staged.php"
php -l "$B/admin_nav.staged.php"
: > "$B/protected.sha256"
for d in "$ROOT" "$ROOT/bigjay_controller"; do
 for n in bale.php bale_lib.php bale-webhook.php postbank-ingest.php instant_pay_lib.php xui_lib.php renew_reserve_lib.php; do
  [[ ! -f $d/$n ]] || sha256sum "$d/$n" >> "$B/protected.sha256"
 done
done
[[ ! -f $ROOT/tools/postbank_bale_listener.py ]] || sha256sum "$ROOT/tools/postbank_bale_listener.py" >> "$B/protected.sha256"
for f in /opt/pnv-bale-manager/api.php /opt/pnv-bale-manager/widget.php /opt/pnv-bale-manager/manager.py /opt/pnv-bale-manager/health.py; do
 [[ ! -f $f ]] || sha256sum "$f" >> "$B/protected.sha256"
done
rollback(){ rc=$?;trap - ERR;set +e;echo "INSTALL FAILED; restoring navigation from $B";cp -a "$B/admin_nav.php" "$NAV";rm -f "$ROOT/admin/sms-inbox.php" "$ROOT/bigjay_controller/sms-inbox.php" "$ROOT/sms-direct-ingest.php";echo "Private state retained at $STATE if created";exit "$rc"; }
trap rollback ERR
install -d -o root -g root -m 0755 "$OPT"
install -o root -g root -m 0644 inbox.php "$OPT/inbox.php"
install -o root -g root -m 0644 payment.php "$OPT/payment.php"
install -d -o www-data -g www-data -m 0700 "$STATE"
php -r "require '$OPT/inbox.php';echo json_encode(dsInitial(),JSON_THROW_ON_ERROR);" > "$B/state.initial.json"
install -o www-data -g www-data -m 0600 "$B/state.initial.json" "$STATE/state.json"
runuser -u www-data -- php -r "require '$OPT/inbox.php';dsState(fn(array &\$s)=>\$s,false);echo 'PRIVATE STATE OK'.PHP_EOL;"
install -o root -g root -m 0644 admin-sms-inbox.php "$ROOT/admin/sms-inbox.php"
install -o root -g root -m 0644 controller-sms-inbox.php "$ROOT/bigjay_controller/sms-inbox.php"
install -o root -g root -m 0644 sms-direct-ingest.php "$ROOT/sms-direct-ingest.php"
T=$(mktemp "$ROOT/admin/.sms-nav-XXXXXX")
cat "$B/admin_nav.staged.php" > "$T";chown --reference="$NAV" "$T";chmod --reference="$NAV" "$T";mv -fT "$T" "$NAV"
sha256sum -c "$B/protected.sha256"
trap - ERR
printf '\nDIRECT SMS INBOX INSTALL COMPLETE\nBackup: %s\n' "$B"
echo 'No Bale or payment service restarted. Open /bigjay_controller/sms-inbox.php and pair the Direct app.'
echo 'Payment execution is disabled by default; configure mapping and opt in via dashboard.'
