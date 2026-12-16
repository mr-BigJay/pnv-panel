#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Usage: root bash upgrade-health.sh'; exit 1; }
ROOT=/var/www/html
OPT=/opt/pnv-bale-manager
PAGE=$ROOT/admin/bale.php
[[ -d $OPT && ! -L $OPT && $(stat -c '%u:%a' "$OPT") = 0:755 ]] || { echo 'STOP: manager not installed or permissions differ'; exit 1; }
for f in widget.php api.php; do
  [[ -f $OPT/$f && ! -L $OPT/$f && $(stat -c '%u:%a' "$OPT/$f") = 0:644 ]] || { echo "STOP: invalid $f"; exit 1; }
  php -l "$f"
done
python3 -m unittest -v test_ui test_health_cache
if cmp -s widget.php "$OPT/widget.php" && cmp -s api.php "$OPT/api.php"; then echo 'V1.3 already installed'; exit 0; fi
[[ $(git hash-object "$OPT/widget.php") = d4bd0c8db7f8c7a80bfe677bb9449d9ab1cf3acc && $(git hash-object "$OPT/api.php") = d4971357d2cdf3db990c88424e7d7872c76390f2 ]] || { echo 'STOP: expected V1.2 files differ; review first'; exit 1; }
grep -Fq "require '/opt/pnv-bale-manager/widget.php';" "$PAGE"
grep -Fq "require '/opt/pnv-bale-manager/api.php';" "$PAGE"
runuser -u www-data -- test -w /var/lib/pnv-bale-manager
B=$(mktemp -d /root/pnv-bale-health-backup.XXXXXX)
cp -a "$OPT/widget.php" "$OPT/api.php" "$B/"
: > "$B/protected.sha256"
for file in "$PAGE" "$ROOT/bigjay_controller/bale.php" "$ROOT/tools/postbank_bale_listener.py" "$OPT/manager.py" "$OPT/health.py" /etc/systemd/system/pnv-bale-manager.service /etc/sudoers.d/pnv-bale-manager; do
  [[ ! -f $file ]] || sha256sum "$file" >> "$B/protected.sha256"
done
for dir in "$ROOT" "$ROOT/bigjay_controller"; do
  for name in bale_lib.php bale-webhook.php postbank-ingest.php instant_pay_lib.php xui_lib.php renew_reserve_lib.php; do
    [[ ! -f $dir/$name ]] || sha256sum "$dir/$name" >> "$B/protected.sha256"
  done
done
T=$(mktemp -d "$OPT/.health-stage-XXXXXX")
trap 'rm -rf -- "$T"' EXIT
for f in widget.php api.php; do install -o root -g root -m 0644 "$f" "$T/$f"; php -l "$T/$f"; done
put(){ local source=$1 target=$2 tmp; tmp=$(mktemp "$OPT/.health-swap-XXXXXX"); install -o root -g root -m 0644 "$source" "$tmp"; mv -fT "$tmp" "$target"; }
rollback(){ rc=$?; trap - ERR; set +e; echo "Upgrade failed; restoring files from $B"; put "$B/widget.php" "$OPT/widget.php"; put "$B/api.php" "$OPT/api.php"; exit "$rc"; }
trap rollback ERR
mv -fT "$T/api.php" "$OPT/api.php"
mv -fT "$T/widget.php" "$OPT/widget.php"
sha256sum -c "$B/protected.sha256"
trap - ERR
printf '\nHEALTH V1.3 UPGRADE COMPLETE\nBackup: %s\n' "$B"
printf 'Rollback: install -o root -g root -m 0644 %q %q && install -o root -g root -m 0644 %q %q\n' "$B/widget.php" "$OPT/widget.php" "$B/api.php" "$OPT/api.php"
echo 'No service restarted; refresh the Bale settings page.'
