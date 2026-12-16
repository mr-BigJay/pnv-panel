#!/bin/bash
set -euo pipefail
[[ $EUID = 0 && $# = 1 && $1 = /root/pnv-bale-manager-backup.* ]] || { echo 'Usage: root bash rollback.sh /root/pnv-bale-manager-backup.XXXXXX'; exit 1; }
B=$1
[[ -f $B/pages.list && -f $B/listener.original.py ]] || { echo 'Invalid backup'; exit 1; }
systemctl stop pnv-bale-manager.service || true
systemctl disable pnv-bale-manager.service || true
# Do not replay financial history; retain current session and all payment data.
systemctl stop postbank-listener.service || true
p=/var/www/html/tools/postbank_bale_listener.py
cp -a "$B/listener.original.py" "$p.rollback"
mv -fT "$p.rollback" "$p"
i=0
while IFS= read -r p; do
  case "$p" in /var/www/html/admin/bale.php|/var/www/html/bigjay_controller/bale.php|/var/www/html/bigjay_controller/admin/bale.php) ;; *) echo 'Unexpected path'; exit 1;; esac
  i=$((i+1)); cp -a "$B/page.$i.original.php" "$p.rollback"; mv -fT "$p.rollback" "$p"
done < "$B/pages.list"
rm -f /etc/systemd/system/pnv-bale-manager.service /etc/sudoers.d/pnv-bale-manager
rm -rf /opt/pnv-bale-manager
systemctl daemon-reload
systemctl reset-failed postbank-listener.service || true
if [[ $(cat "$B/active-state") = active ]]; then systemctl start postbank-listener.service; fi
echo 'Rollback completed. Current Bale session and payment data preserved.'
