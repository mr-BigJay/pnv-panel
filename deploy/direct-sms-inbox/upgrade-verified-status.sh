#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID = 0 && $# = 0 ]] || { echo 'Run as root: bash upgrade-verified-status.sh'; exit 1; }
OPT=/opt/pnv-direct-sms
TARGET=$OPT/payment.php
ENDPOINT=/var/www/html/sms-direct-ingest.php
[[ -f $TARGET && ! -L $TARGET && $(stat -c '%u:%a' "$TARGET") = 0:644 ]] || { echo 'STOP: payment adapter permissions differ'; exit 1; }
[[ -f $ENDPOINT && ! -L $ENDPOINT ]] || { echo 'STOP: direct endpoint missing'; exit 1; }
[[ $(git hash-object "$OPT/inbox.php") = c97699377b177ceb559b47076dcd67ad5b471129 ]] || { echo 'STOP: inbox differs'; exit 1; }
php -l payment.php
php -l sms-direct-ingest.php
php tests.php
php test_payment.php
if cmp -s payment.php "$TARGET" && cmp -s sms-direct-ingest.php "$ENDPOINT"; then echo 'V0.7.3 already installed'; exit 0; fi
[[ $(git hash-object "$TARGET") = f5665939910cea24c0ebf4ea8342417d690d81be ]] || { echo 'STOP: local payment adapter differs from V0.7.2'; exit 1; }
[[ $(git hash-object "$ENDPOINT") = cf14f0c9173372e9f0f00643e77fa6d2a72eeb59 ]] || { echo 'STOP: local direct endpoint differs'; exit 1; }
B=$(mktemp -d /root/pnv-direct-verified-status-backup.XXXXXX)
cp -a "$TARGET" "$B/payment.php"
cp -a "$ENDPOINT" "$B/sms-direct-ingest.php"
T=$(mktemp "$OPT/.verified-status-XXXXXX")
E=$(mktemp "$(dirname "$ENDPOINT")/.verified-status-XXXXXX")
trap 'rm -f -- "$T" "$E"' EXIT
install -o root -g root -m 0644 payment.php "$T"
cp -- sms-direct-ingest.php "$E"
chown --reference="$ENDPOINT" "$E"
chmod --reference="$ENDPOINT" "$E"
php -l "$T"
php -l "$E"
mv -fT "$T" "$TARGET"
if ! mv -fT "$E" "$ENDPOINT"; then
    install -o root -g root -m 0644 "$B/payment.php" "$TARGET"
    echo 'STOP: endpoint upgrade failed; payment adapter restored'
    exit 1
fi
printf '\nDIRECT PAYMENT V0.7.3 UPGRADE COMPLETE\nBackup: %s\n' "$B"
printf 'Rollback: cp -a %q %q && cp -a %q %q\n' "$B/sms-direct-ingest.php" "$ENDPOINT" "$B/payment.php" "$TARGET"
echo 'Only direct payment adapter and endpoint changed. No service restart, state reset, order mutation or payment replay.'
