#!/bin/bash
# AGENT-INFRA-02 - root hardening of the worker's persistence surfaces (SA-2) and /dev/dxg (SA-3 via wsl.conf).
# Run as root AFTER provision-root.sh and the Claude Code install for `worker`, from Windows (Owner capability):
#   wsl.exe -d napi-worker -u root -- bash -s < harden-worker.sh
# Then install the launcher, key helper and integrity script (README section 4) and run
#   napi-worker-integrity init
# The worker keeps read access to its own key (Owner D3); nothing here widens its authority.
set -euo pipefail
SRC=$(readlink -f /home/worker/.local/bin/claude 2>/dev/null || true)
install -d -m 0755 -o root -g root /usr/local/lib/napi-worker /etc/claude-code
if [ -n "$SRC" ] && [ -f "$SRC" ]; then install -m 0755 -o root -g root "$SRC" /usr/local/lib/napi-worker/claude; fi
test -x /usr/local/lib/napi-worker/claude
# the installer's user-local copy is worker-writable and first in the login PATH: remove it (QE N2)
rm -rf /home/worker/.local/share/claude
rm -f /home/worker/.local/bin/claude
# managed settings (Claude Code settings reference: https://code.claude.com/docs/en/settings-reference):
# apiKeyHelper from a root-owned helper; only hooks deployed as managed settings may run (allowManagedHooksOnly).
cat > /etc/claude-code/managed-settings.json <<'S'
{
  "apiKeyHelper": "/usr/local/lib/napi-worker/key-helper",
  "allowManagedHooksOnly": true
}
S
chown root:root /etc/claude-code/managed-settings.json; chmod 0644 /etc/claude-code/managed-settings.json
# cron: only root
echo root > /etc/cron.allow; chown root:root /etc/cron.allow; chmod 0644 /etc/cron.allow
rm -f /etc/cron.deny
# /dev/dxg (GPU paravirtualization) is 0666 even with [gpu] enabled=false and appears after the wsl.conf boot
# command has run, so a oneshot unit closes it to non-root at every start
cat > /etc/systemd/system/napi-dxg-close.service <<'S'
[Unit]
Description=Close /dev/dxg to non-root (AGENT-INFRA-02)
After=systemd-udev-trigger.service systemd-udevd.service
[Service]
Type=oneshot
ExecStart=/bin/sh -c 'udevadm settle -t 20; [ ! -e /dev/dxg ] || chmod 0600 /dev/dxg'
[Install]
WantedBy=multi-user.target
S
systemctl daemon-reload; systemctl enable --now napi-dxg-close.service >/dev/null 2>&1
# login-shell start-up files (R2): bash reads ~/.bash_profile, else ~/.bash_login, else ~/.profile. All five are
# root-owned and immutable (chattr +i), so the worker cannot modify, unlink or rename them even though it owns ~.
# Option 1 (immutable) was chosen over a root pre-session oneshot plus a launcher pass flag: see README 4.1.
H=/home/worker
for f in .bash_profile .bash_login .profile .bashrc .bash_logout .bash_aliases .bash_completion; do chattr -i "$H/$f" 2>/dev/null || true; done
cp /etc/skel/.profile /etc/skel/.bashrc /etc/skel/.bash_logout "$H/"
printf '# ~/.bash_profile (root-owned, immutable): login shells read ~/.profile as usual\n[ -f "$HOME/.profile" ] && . "$HOME/.profile"\n' > "$H/.bash_profile"
printf '# ~/.bash_login (root-owned, immutable): intentionally empty; ~/.bash_profile exists, so bash never reads this file\n' > "$H/.bash_login"
# ~/.bashrc sources ~/.bash_aliases, and bash-completion sources ~/.bash_completion: neutralized as empty files
: > "$H/.bash_aliases"; : > "$H/.bash_completion"
for f in .bash_profile .bash_login .profile .bashrc .bash_logout .bash_aliases .bash_completion; do chown root:root "$H/$f"; chmod 0644 "$H/$f"; chattr +i "$H/$f"; done
echo "harden-worker: done"
