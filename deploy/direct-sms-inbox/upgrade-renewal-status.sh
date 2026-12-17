#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-renewal-status.sh'; exit 1; }
OPT=/opt/pnv-direct-sms
TARGET=$OPT/payment.php
[[ -f $TARGET && ! -L $TARGET && $(stat -c '%u:%a' "$TARGET") = 0:644 ]] || { echo 'STOP: V0.7 payment adapter missing or permissions differ'; exit 1; }
[[ $(git hash-object "$OPT/inbox.php") = c97699377b177ceb559b47076dcd67ad5b471129 ]] || { echo 'STOP: expected V0.7 inbox differs'; exit 1; }
php -l payment.php
php tests.php
php test_payment.php
if cmp -s payment.php "$TARGET"; then echo 'V0.7.2 already installed'; exit 0; fi
[[ $(git hash-object "$TARGET") = 1341fb95f503f54f241bcdf71e93e6f0f326c878 ]] || { echo 'STOP: local payment adapter differs from V0.7.1'; exit 1; }
B=$(mktemp -d /root/pnv-direct-renewal-status-backup.XXXXXX)
cp -a "$TARGET" "$B/payment.php"
T=$(mktemp "$OPT/.minute-XXXXXX")
trap 'rm -f -- "$T"' EXIT
install -o root -g root -m 0644 payment.php "$T"
php -l "$T"
mv -fT "$T" "$TARGET"
printf '\nDIRECT PAYMENT V0.7.2 UPGRADE COMPLETE\nBackup: %s\n' "$B"
printf 'Rollback: install -o root -g root -m 0644 %q %q\n' "$B/payment.php" "$TARGET"
echo 'Only payment.php changed. No service restart, state reset or payment replay.'
