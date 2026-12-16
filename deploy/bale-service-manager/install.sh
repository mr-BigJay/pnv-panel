#!/bin/bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "$0")"
ROOT=/var/www/html
OPT=/opt/pnv-bale-manager
UNIT=/etc/systemd/system/pnv-bale-manager.service
SUDO=/etc/sudoers.d/pnv-bale-manager
SRC=$ROOT/tools/postbank_bale_listener.py
PY=$ROOT/tools/postbank-venv/bin/python
[[ $EUID = 0 ]] || { echo 'Run as root'; exit 1; }
[[ $# = 0 || ( $# = 1 && $1 = --activate ) ]] || { echo 'Usage: bash install.sh [--activate]'; exit 1; }
[[ ! -e $OPT && ! -e $UNIT && ! -e $SUDO ]] || { echo 'STOP: manager already exists; use rollback before reinstall'; exit 1; }
[[ $(systemctl show postbank-listener.service -p User --value) = www-data ]] || { echo 'STOP: listener must run as www-data'; exit 1; }
[[ $(systemctl show postbank-listener.service -p WorkingDirectory --value) = "$ROOT" ]] || { echo 'STOP: unexpected working directory'; exit 1; }
[[ $(systemctl show postbank-listener.service -p ExecStart --value) = *"$SRC"* ]] || { echo 'STOP: unexpected listener script'; exit 1; }
[[ -f $SRC && ! -L $SRC && -x $PY && -f $ROOT/admin/bale.php ]] || { echo 'STOP: missing source'; exit 1; }
for x in /usr/bin/sudo /usr/bin/systemctl /usr/sbin/visudo /usr/bin/python3; do test -x "$x"; done
B=$(mktemp -d /root/pnv-bale-manager-backup.XXXXXX)
chmod 700 "$B"
echo "Backup: $B"
ACTIVE=$(systemctl show postbank-listener.service -p ActiveState --value)
printf '%s\n' "$ACTIVE" > "$B/active-state"
# Select actual settings pages; do not patch the known controller forwarding shim.
PAGE_LIST=$(python3 page_targets.py "$ROOT")
mapfile -t PAGES <<< "$PAGE_LIST"
[[ ${#PAGES[@]} -ge 1 && ${PAGES[0]} = "$ROOT/admin/bale.php" ]] || { echo 'STOP: no primary page'; exit 1; }
printf 'Settings pages selected:\n'; printf '%s\n' "${PAGES[@]}"
# All staging and linting before deployment. No credentials copied to package.
cp -a "$SRC" "$B/listener.original.py"
python3 patch.py listener "$SRC" "$B/listener.staged.py"
/usr/bin/python3 -m py_compile "$B/listener.staged.py"
runuser -u www-data -- "$PY" "$SRC" --self-test
: > "$B/pages.list"
i=0
for p in "${PAGES[@]}"; do
  [[ ! -L $p && -f $(dirname "$p")/auth.php ]] || { echo "STOP: unsupported admin page $p"; exit 1; }
  i=$((i+1)); printf '%s\n' "$p" >> "$B/pages.list"
  cp -a "$p" "$B/page.$i.original.php"
  python3 patch.py page "$p" "$B/page.$i.staged.php"
  php -l "$B/page.$i.staged.php"
done
php -l api.php; php -l widget.php
python3 -m py_compile manager.py health.py
/usr/sbin/visudo -cf sudoers.pnv-bale-manager
# Record baseline checksums of protected modules, if present.
: > "$B/protected.sha256"
for d in "$ROOT" "$ROOT/bigjay_controller"; do
  for n in bale_lib.php bale-webhook.php postbank-ingest.php instant_pay_lib.php xui_lib.php renew_reserve_lib.php; do
    if [[ -f $d/$n ]]; then sha256sum "$d/$n" >> "$B/protected.sha256"; fi
  done
done
install -m 700 rollback.sh "$B/rollback.sh"
# If deployment fails, restore only files changed by this installer.
rollback_on_error(){ rc=$?; trap - ERR; echo "INSTALL FAILED; restoring from $B"; bash "$B/rollback.sh" "$B" || echo "Rollback needs review: $B"; exit "$rc"; }
trap rollback_on_error ERR
install -d -o root -g root -m 0755 "$OPT"
for f in manager.py health.py api.php widget.php; do install -o root -g root -m 0644 "$f" "$OPT/$f"; done
install -o root -g root -m 0440 sudoers.pnv-bale-manager "$SUDO"
/usr/sbin/visudo -cf "$SUDO"
install -o root -g root -m 0644 pnv-bale-manager.service "$UNIT"
systemctl daemon-reload
systemctl enable --now pnv-bale-manager.service
for _ in {1..20}; do [[ -S /run/pnv-bale-manager/manager.sock ]] && break; sleep .25; done
runuser -u www-data -- python3 - <<'PY'
import socket,json
with socket.socket(socket.AF_UNIX) as s:
    s.settimeout(8);s.connect('/run/pnv-bale-manager/manager.sock');s.sendall(b'{"action":"status"}\n');r=json.loads(s.makefile().readline());assert r['ok'],r
print('MANAGER IPC: OK')
PY
# Replace atomically with original owner/group/mode.
put(){ local source=$1 target=$2 tmp; tmp=$(mktemp "$(dirname "$target")/.bsm-XXXXXX"); cat "$source" > "$tmp"; chown --reference="$target" "$tmp"; chmod --reference="$target" "$tmp"; mv -fT "$tmp" "$target"; }
put "$B/listener.staged.py" "$SRC"
i=0; for p in "${PAGES[@]}"; do i=$((i+1)); put "$B/page.$i.staged.php" "$p"; done
# Restart only this service when explicitly requested. Do not restart PHP/Nginx.
if [[ ${1:-} = --activate ]]; then
  systemctl reset-failed postbank-listener.service
  systemctl restart postbank-listener.service
  echo 'Listener restarted. Verify live polling in dashboard; startup alone is not proof.'
else
  echo 'Listener not restarted. Use Start/Restart from dashboard when ready.'
fi
sha256sum -c "$B/protected.sha256"
trap - ERR
printf '\nINSTALL COMPLETE\nBackup: %s\nRollback: bash %q %q\n' "$B" "$B/rollback.sh" "$B"
printf 'Patched pages:\n'; printf '%s\n' "${PAGES[@]}"
