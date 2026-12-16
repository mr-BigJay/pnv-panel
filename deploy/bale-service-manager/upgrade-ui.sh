#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Usage: root bash upgrade-ui.sh'; exit 1; }
ROOT=/var/www/html
OPT=/opt/pnv-bale-manager
TARGET=$OPT/widget.php
PAGE=$ROOT/admin/bale.php
[[ -f $TARGET && ! -L $TARGET && -f $PAGE && -f $OPT/api.php ]] || { echo 'STOP: V1.1 installation not found'; exit 1; }
grep -Fq "require '/opt/pnv-bale-manager/widget.php';" "$PAGE" || { echo 'STOP: expected page include missing'; exit 1; }
grep -Fq "require '/opt/pnv-bale-manager/api.php';" "$PAGE" || { echo 'STOP: expected API include missing'; exit 1; }
grep -Fq 'name="bsm_csrf"' "$PAGE" || { echo 'STOP: expected CSRF field missing'; exit 1; }
[[ $(stat -c '%u:%a' "$OPT") = 0:755 && $(stat -c '%u:%a' "$TARGET") = 0:644 ]] || { echo 'STOP: unexpected installation permissions'; exit 1; }
php -l widget.php
python3 -m unittest -v test_ui
if cmp -s widget.php "$TARGET"; then echo 'UI V1.2 already installed'; exit 0; fi
[[ $(git hash-object "$TARGET") = ba1a6905e32baad36f20be7801780fd56ac1fefb ]] || { echo 'STOP: installed widget differs from V1.1; review local changes'; exit 1; }
B=$(mktemp -d /root/pnv-bale-ui-backup.XXXXXX)
cp -a "$TARGET" "$B/widget.php"
: > "$B/protected.sha256"
for file in "$PAGE" "$ROOT/bigjay_controller/bale.php" "$ROOT/tools/postbank_bale_listener.py" "$OPT/api.php" "$OPT/manager.py" "$OPT/health.py" /etc/systemd/system/pnv-bale-manager.service /etc/sudoers.d/pnv-bale-manager; do
  [[ ! -f $file ]] || sha256sum "$file" >> "$B/protected.sha256"
done
for dir in "$ROOT" "$ROOT/bigjay_controller"; do
  for name in bale_lib.php bale-webhook.php postbank-ingest.php instant_pay_lib.php xui_lib.php renew_reserve_lib.php; do
    [[ ! -f $dir/$name ]] || sha256sum "$dir/$name" >> "$B/protected.sha256"
  done
done
TEMP=$(mktemp "$OPT/.widget-XXXXXX")
trap 'rm -f -- "$TEMP"' EXIT
install -o root -g root -m 0644 widget.php "$TEMP"
php -l "$TEMP"
mv -fT "$TEMP" "$TARGET"
if ! sha256sum -c "$B/protected.sha256"; then
  install -o root -g root -m 0644 "$B/widget.php" "$TEMP"
  mv -fT "$TEMP" "$TARGET"
  echo 'STOP: a protected file changed; UI reverted'; exit 1
fi
printf '\nUI V1.2 UPGRADE COMPLETE\nBackup: %s\n' "$B"
printf 'Rollback: install -o root -g root -m 0644 %q %q\n' "$B/widget.php" "$TARGET"
echo 'No service restarted; refresh the Bale settings page.'
