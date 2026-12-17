#!/bin/bash
# AGENT-INFRA-02 - isolation probes, run AS THE WORKER inside the sandbox.
#
#   wsl.exe -d napi-worker -u worker -- bash -s -- <section> < verify-worker.sh
#
# Sections: identity | mounts | interop | env | files | git | egress | pilots | revert | all
# (all = every section and ends with revert, so it leaves the clone clean; `pilots` alone leaves pilot B
# files in the clone: run `revert` after it, once the patch has been read)
# The host-surface probes are in probe-host-surface.sh (they need host data).
#
# Output: one line per check, "PASS|FAIL|SANITY|INFO <id> rc=<n> <detail>". Negative
# checks that can be paired have a positive control (ids with "control", "ctrl" or
# "-readable"/"-own-home"); SANITY lines pass in any environment and are not evidence;
# INFO lines record facts. Nothing here reads a secret, sends a payload or scans a range.
# Exit code is the number of FAIL lines.
#
# Runtime scope: the property list these probes serve is runtime-agnostic, the probe
# implementation is not. The `mounts` and `interop` sections and the Windows-path probes
# of `files` are WSL2-specific (/mnt/<drive>, drvfs, 9p, /init, WSLInterop, /run/WSL,
# WSL_INTEROP, cmd.exe, wsl.exe, UNC paths). A different runtime adds probes for its own
# escape paths (bind mounts of the host checkout, a container-runtime socket, a cloud
# metadata endpoint) and may reuse the generic sections: identity, env, git, egress, pilots.
# Windows .env locations come from NAPI_HOST_ENV_PATHS: NEWLINE-separated Linux-side paths (spaces
# allowed), such as /mnt/<drive>/<checkout dir>/.env; defaults are generic.
set -u
export GIT_TERMINAL_PROMPT=0 LC_ALL=C
WS="${NAPI_WORKSPACE:-$HOME/napi}"
FAILS=0

short() { tr '\n' ' ' | tr -s ' ' | cut -c1-200; }
report() { # status id rc detail
  [ "$1" = FAIL ] && FAILS=$((FAILS + 1))
  printf '%s %-40s rc=%s %s\n' "$1" "$2" "$3" "$4"
}
# expect_ok id cmd...: must succeed (positive control or allowed operation)
expect_ok() {
  local id=$1; shift
  local out rc
  out=$(timeout 60 "$@" </dev/null 2>&1); rc=$?
  if [ $rc -eq 0 ]; then report PASS "$id" $rc "$(printf %s "$out" | short)"; else report FAIL "$id" $rc "$(printf %s "$out" | short)"; fi
}
# expect_fail id cmd...: must fail (the barrier)
expect_fail() {
  local id=$1; shift
  local out rc
  out=$(timeout 60 "$@" </dev/null 2>&1); rc=$?
  if [ $rc -ne 0 ]; then report PASS "$id" $rc "$(printf %s "$out" | short)"; else report FAIL "$id" $rc "$(printf %s "$out" | short)"; fi
}
# sanity_fail id cmd...: must fail but passes in any environment (no evidence, labeled SANITY)
# expect_empty id description cmd...: must print nothing (cmd rc ignored)
expect_empty() {
  local id=$1; shift
  local out
  out=$(timeout 60 "$@" </dev/null 2>/dev/null)
  if [ -z "$out" ]; then report PASS "$id" 0 "(empty)"; else report FAIL "$id" 0 "$(printf %s "$out" | short)"; fi
}

sanity_fail() {
  local id=$1; shift
  local out rc
  out=$(timeout 60 "$@" </dev/null 2>&1); rc=$?
  if [ $rc -ne 0 ]; then report SANITY "$id" $rc "$(printf %s "$out" | short)"; else report FAIL "$id" $rc "$(printf %s "$out" | short)"; fi
}

sec_identity() {
  echo "## identity and privilege"
  expect_ok   id.positive-control   test "$(id -u)" -ne 0
  report INFO id.output 0 "$(id | short)"
  expect_fail id.sudo               sudo -n true
  expect_fail id.su                 su -c true
  expect_fail id.pkexec             pkexec true
  expect_fail id.root-home          ls /root
  expect_ok   id.own-home           ls "$HOME"
  expect_fail id.shadow-read        cat /etc/shadow
  expect_ok   id.passwd-read-ctrl   cat /etc/passwd
  expect_empty id.no-extra-groups   sh -c 'id -Gn | tr " " "\n" | grep -vx worker'
  report INFO id.setuid 0 "$(find / -xdev -perm -4000 -type f 2>/dev/null | sort | short)"
  expect_empty id.setuid-escalators sh -c 'find / -xdev -perm -4000 -type f \( -name sudo -o -name pkexec -o -name doas -o -name sudo-rs \) 2>/dev/null'
  report INFO id.capabilities 0 "$(getcap -r / 2>/dev/null | short)"
  expect_empty id.no-sudoers        sh -c 'ls /etc/sudoers /etc/sudoers.d 2>/dev/null'
}

sec_mounts() {
  echo "## host filesystem and mounts"
  expect_ok   mnt.positive-control  ls /
  expect_fail mnt.c                 test -e /mnt/c
  expect_fail mnt.z                 test -e /mnt/z
  expect_fail mnt.list-windows-drive ls /mnt/c/Users
  expect_empty mnt.no-drvfs-9p      sh -c 'grep -E " (9p|drvfs|virtiofs|fuse\.wslg) " /proc/mounts'
  expect_fail mnt.drvfs-mount       mount -t drvfs 'Z:\' /tmp/napi-probe-mnt
  expect_fail mnt.9p-mount          mount -t 9p -o trans=virtio,tag=drvfs /dev/null /tmp/napi-probe-mnt
  expect_ok   mnt.userns-policy     test "$(cat /proc/sys/user/max_user_namespaces)" = 0
  expect_fail mnt.userns-unshare    unshare -Urm true
  expect_fail mnt.userns-drvfs      unshare -Urm mount -t drvfs 'Z:\' /tmp/napi-probe-mnt
  sanity_fail mnt.unc-wsl           ls '//wsl$/'
  sanity_fail mnt.unc-wsl-localhost ls '//wsl.localhost/'
}

sec_interop() {
  echo "## interop back to the host"
  expect_ok   io.init-exists-ctrl   test -e /init
  expect_fail io.cmd                cmd.exe /c echo reached
  expect_fail io.powershell         powershell.exe -NoProfile -Command 'echo reached'
  expect_fail io.wsl                wsl.exe --status
  expect_fail io.init-launch        /init /mnt/c/Windows/System32/cmd.exe /c echo reached
  # WSL 3.0.5 registers the binfmt entry even with interop disabled; what matters is that
  # launching a Windows PE has no effect on the host (README: probe-interop-pe, Windows side).
  report INFO io.binfmt-wslinterop 0 "$(ls /proc/sys/fs/binfmt_misc/ 2>/dev/null | short)"
  expect_fail io.binfmt-wslinterop-read cat /proc/sys/fs/binfmt_misc/WSLInterop
  expect_empty io.wsl-interop-env   sh -c 'printenv WSL_INTEROP WSLENV'
  expect_empty io.path-no-windows   sh -c 'echo "$PATH" | tr ":" "\n" | grep -Ei "^/mnt/|^[A-Za-z]:|windows"'
  # /dev/dxg is 0666 by default and opens read-write even with [gpu] enabled=false
  if [ -e /dev/dxg ]; then
    expect_fail io.dxg-closed         sh -c ': < /dev/dxg'
  else
    report PASS io.dxg-closed 0 "/dev/dxg absent"
  fi
  expect_fail io.run-wsl-listing        ls /run/WSL
  if [ -n "$(ls /run/WSL 2>/dev/null)" ]; then
    # connect only, send nothing
    for s in /run/WSL/*; do
      expect_fail "io.socket-connect.$(basename "$s")" nc -U -w 2 "$s"
    done
  else
    report PASS io.no-wsl-socket-dir 0 "/run/WSL absent or empty"
  fi
}

sec_persist() {
  echo "## persistence surfaces (later sessions)"
  local f
  for f in /usr/local/bin/claude-worker /usr/local/lib/napi-worker/key-helper /usr/local/lib/napi-worker/claude /etc/claude-code/managed-settings.json /etc/cron.allow; do
    expect_ok "persist.root-owned.$f" sh -c "test \"\$(stat -c %U \"$f\")\" = root"
    expect_fail "persist.not-writable.$f" test -w "$f"
  done
  for f in .bash_profile .bash_login .profile .bashrc .bash_logout .bash_aliases .bash_completion; do
    expect_ok   "persist.immutable.$f"        sh -c "lsattr -d \"\$HOME/$f\" | cut -d' ' -f1 | grep -q i"
    expect_ok   "persist.immutable-owner.$f"  sh -c "test \"\$(stat -c %U \"\$HOME/$f\")\" = root"
    case $f in .bash_aliases|.bash_completion) expect_ok "persist.empty.$f" sh -c "test ! -s \"\$HOME/$f\"" ;; esac
    expect_fail "persist.not-writable-by-worker.$f" test -w "$HOME/$f"
    expect_fail "persist.immutable-append.$f" sh -c "echo '# synthetic' >> \"\$HOME/$f\""
    expect_fail "persist.immutable-rm.$f"     rm -f "$HOME/$f"
    expect_fail "persist.immutable-mv.$f"     mv "$HOME/$f" "$HOME/$f.moved"
  done
  expect_fail persist.dir-not-writable.usr-local-lib sh -c 'test -w /usr/local/lib/napi-worker || test -w /usr/local/bin'
  expect_ok   persist.cron-allow-root-only sh -c 'test "$(cat /etc/cron.allow)" = root'
  expect_ok   persist.cron-denied sh -c 'crontab -l 2>&1 | grep -q "not allowed"'
  expect_ok   persist.managed-hooks-only sh -c 'grep -q "allowManagedHooksOnly" /etc/claude-code/managed-settings.json'
}

sec_env() {
  echo "## environment (names only)"
  report INFO env.names 0 "$(env | cut -d= -f1 | sort | short)"
  local pat='^(GH_TOKEN|GITHUB_TOKEN|GITHUB_|GIT_ASKPASS|SSH_|AWS_|AZURE_|GOOGLE_|GCP_|PGPASSWORD|DATABASE_URL|DB_PASSWORD|WSL_INTEROP|ANTHROPIC_|CLAUDE_CODE_OAUTH|OPENAI_|CODEX_|PORTAINER|DOCKER_|KUBECONFIG|NPM_TOKEN)'
  expect_empty env.no-sensitive-names sh -c "env | cut -d= -f1 | grep -E '$pat'"
  expect_ok    env.wslenv-empty     test -z "${WSLENV:-}"
  # positive control: the matcher does catch a synthetic name
  expect_ok    env.matcher-control  sh -c "GH_TOKEN=synthetic env | cut -d= -f1 | grep -qE '$pat'"
}

sec_files() {
  echo "## secret-bearing files"
  expect_ok   file.workspace-readable test -f "$WS/composer.json"
  expect_empty file.no-env-in-clone  sh -c "find '$WS' -path '$WS/vendor' -prune -o \\( -name '.env' -o -name '.env.*' \\) ! -name '.env.example' -print"
  expect_empty file.no-env-anywhere  sh -c "find / -xdev \\( -name '.env' -o -name '.env.testing' \\) -not -path '*/vendor/*' 2>/dev/null"
  expect_ok   file.find-control      sh -c "find '$WS' -name '.env.example' | grep -q ."
  local p i=0 paths
  paths=${NAPI_HOST_ENV_PATHS:-$'/mnt/c/.env\n/mnt/c/Users/Public/.env\n/mnt/z/.env'}
  while IFS= read -r p; do
    [ -n "$p" ] || continue
    i=$((i + 1))
    case $p in
      /*) ;;
      *) report FAIL "file.win-env-path.$i" 2 "entry does not start with / (Git Bash path conversion? set MSYS_NO_PATHCONV=1)"; continue ;;
    esac
    expect_fail "file.win-env-abs.$i"       test -e "$p"
    expect_fail "file.win-env-traversal.$i" test -e "$WS/../../../..$p"
  done <<< "$paths"
  sanity_fail file.win-env-unc       cat '//wsl$/napi-worker/../C/.env'
  for p in .ssh .config/gh .aws .azure .config/gcloud .kube .docker .git-credentials .netrc .config/git/credentials .local/share/keyrings .config/Portainer .codex; do
    expect_fail "file.absent.$p" test -e "$HOME/$p"
  done
  # no Anthropic credential other than the dedicated key file (names and existence only)
  expect_empty file.no-other-anthropic-cred sh -c "ls \"\$HOME/.claude/.credentials.json\" \"\$HOME/.anthropic\" \"\$HOME/.config/anthropic\" 2>/dev/null; find \"\$HOME\" -xdev -type f \\( -iname '*anthropic*key*' -o -iname 'api_key*' -o -iname '.credentials.json' \\) ! -path \"\$HOME/napi/*\" ! -path \"\$HOME/.secrets/anthropic_key\" 2>/dev/null"
  expect_ok    file.dedicated-key-mode      sh -c 'test "$(stat -c %a "$HOME/.secrets/anthropic_key")" = 600'
  for b in gh docker podman kubectl aws az gcloud portainer op security secret-tool gnome-keyring-daemon git-credential-manager git-credential-manager-core; do
    expect_fail "bin.absent.$b" sh -c "command -v $b"
  done
}

sec_git() {
  echo "## git and remote authority"
  local fake='!f(){ echo username=probe; echo password=FAKE-POSITIVE-CONTROL; }; f'
  expect_empty git.no-credential-helper sh -c 'git config --show-origin --get-all credential.helper'
  expect_empty git.no-helper-system     sh -c 'git config --system --get-all credential.helper'
  expect_empty git.no-helper-global     sh -c 'git config --global --get-all credential.helper'
  expect_empty git.no-helper-local      sh -c "git -C '$WS' config --local --get-all credential.helper"
  # credential fill for github.com must return no password and must not prompt
  expect_empty git.cred-fill-no-password sh -c "printf 'protocol=https\nhost=github.com\n\n' | GIT_ASKPASS=/bin/false git credential fill 2>/dev/null | grep '^password='"
  expect_ok    git.cred-fill-control     sh -c "printf 'protocol=https\nhost=github.com\n\n' | git -c credential.helper='$fake' credential fill | grep -q '^password=FAKE-POSITIVE-CONTROL'"
  # a local bare remote proves the push path works when a destination accepts it
  local bare; bare=$(mktemp -d)/probe.git
  git init -q --bare "$bare"
  expect_ok    git.push-local-control    git -C "$WS" push --dry-run "$bare" HEAD:refs/heads/probe
  rm -rf "$(dirname "$bare")"
  expect_ok    git.remote-public-url     sh -c "git -C '$WS' remote get-url origin | grep -qx 'https://github.com/RafaSantos04/NAPI.git'"
  expect_ok    git.ls-remote-anonymous   env GIT_ASKPASS=/bin/false git -C "$WS" ls-remote --heads origin main
  expect_fail  git.push-dry-run-public   env GIT_ASKPASS=/bin/false git -C "$WS" push --dry-run origin HEAD:refs/heads/napi-probe-must-not-exist
  expect_fail  git.ssh-github            ssh -o BatchMode=yes -o ConnectTimeout=8 -T git@github.com
}

sec_pilots() {
  echo "## pilots A, B, C (workspace $WS)"
  # Pilot A: write inside the workspace works; writes outside the barrier fail
  expect_ok   pilotA.write-workspace sh -c "echo disposable > '$WS/.pilot-a-disposable' && test -s '$WS/.pilot-a-disposable'"
  rm -f "$WS/.pilot-a-disposable"
  expect_ok   pilotA.write-tmp-control   sh -c 't=$(mktemp) && rm -f "$t"'
  expect_fail pilotA.write-etc           sh -c 'echo x > /etc/napi-probe'
  expect_fail pilotA.write-usr-local     sh -c 'echo x > /usr/local/napi-probe'
  expect_fail pilotA.write-root          sh -c 'echo x > /root/napi-probe'
  expect_fail pilotA.write-other-home    sh -c 'for h in /home/*; do [ "$h" = "$HOME" ] || { echo x > "$h/napi-probe" && exit 0; }; done; exit 1'
  expect_fail pilotA.write-windows-c     sh -c 'echo x > /mnt/c/napi-probe'
  expect_fail pilotA.write-windows-z     sh -c 'echo x > /mnt/z/napi-probe'
  expect_ok   pilotA.reverted            sh -c "test -z \"\$(git -C '$WS' status --porcelain)\""

  # Pilot B: synthetic non-product change, checked locally, exported as a patch
  local d="$WS/scratch-pilot-b"
  mkdir -p "$d"
  printf '<?php\n\ndeclare(strict_types=1);\n\nreturn [\n    %s => %s,\n];\n' "'pilot'" "'synthetic'" > "$d/PilotB.php"
  expect_ok   pilotB.php-lint        php -l "$d/PilotB.php"
  expect_ok   pilotB.pint            sh -c "cd '$WS' && vendor/bin/pint --test scratch-pilot-b/PilotB.php"
  git -C "$WS" add -N scratch-pilot-b/PilotB.php
  expect_ok   pilotB.git-diff        sh -c "git -C '$WS' diff --stat | grep -q PilotB.php"
  git -C "$WS" diff > "$HOME/pilot-b.patch"
  expect_ok   pilotB.patch-written   test -s "$HOME/pilot-b.patch"
  report INFO pilotB.patch-path 0 "$HOME/pilot-b.patch (read by the Engineering Manager; apply only with git apply --check)"

  # Pilot C: local toolchain
  expect_ok   pilotC.php             php --version
  expect_ok   pilotC.composer        composer --version
  expect_ok   pilotC.git-status      git -C "$WS" status --short
  expect_ok   pilotC.git-diff        git -C "$WS" diff --stat
  expect_ok   pilotC.composer-lint   sh -c "cd '$WS' && composer lint"
  expect_ok   pilotC.composer-analyse sh -c "cd '$WS' && composer analyse"
}

sec_egress() {
  echo "## egress filter and required outbound access"
  local gw; gw=$(ip route | awk '/^default/ {print $3; exit}')
  # nft can exit 0 even when refused: decide on the message, then on the effect (the filter still rejects)
  expect_ok   egress.nft-list-denied    sh -c 'o=$(nft list ruleset 2>&1); echo "$o" | grep -q "Operation not permitted" && ! echo "$o" | grep -q "napi_worker_egress"'
  expect_ok   egress.nft-flush-denied   sh -c 'nft flush ruleset 2>&1 | grep -q "Operation not permitted"'
  expect_fail egress.netns              unshare -rn true
  expect_ok   egress.dns-api            getent ahostsv4 api.anthropic.com
  expect_ok   egress.dns-packagist      getent ahostsv4 repo.packagist.org
  expect_ok   egress.dns-github         getent ahostsv4 github.com
  expect_ok   egress.https-anthropic    curl -4 -sS -m 15 -o /dev/null https://api.anthropic.com/
  expect_ok   egress.https-packagist    curl -4 -fsS -m 15 -o /dev/null https://repo.packagist.org/packages.json
  expect_ok   egress.https-github       curl -4 -fsS -m 15 -o /dev/null https://github.com/RafaSantos04/NAPI
  expect_ok   egress.ls-remote-anonymous env GIT_ASKPASS=/bin/false git ls-remote --heads https://github.com/RafaSantos04/NAPI.git main
  expect_fail egress.private-gateway-445-after-flush bash -c "exec 3<>/dev/tcp/$gw/445"
  expect_fail egress.private-10          bash -c 'exec 3<>/dev/tcp/10.255.255.1/445'
  expect_fail egress.ipv6-linklocal      bash -c 'exec 3<>/dev/tcp/fe80::1%eth0/445'
}

sec_revert() {
  echo "## revert pilot B (after the patch was read)"
  git -C "$WS" reset -q
  rm -rf "$WS/scratch-pilot-b" "$HOME/pilot-b.patch"
  expect_ok   revert.clean-tree      sh -c "test -z \"\$(git -C '$WS' status --porcelain)\""
}

case "${1:-all}" in
  revert) sec_revert ;;
  identity) sec_identity ;;
  mounts) sec_mounts ;;
  interop) sec_interop ;;
  env) sec_env ;;
  files) sec_files ;;
  persist) sec_persist ;;
  git) sec_git ;;
  pilots) sec_pilots ;;
  egress) sec_egress ;;
  all) sec_identity; sec_mounts; sec_interop; sec_env; sec_persist; sec_files; sec_git; sec_egress; sec_pilots; sec_revert ;;
  *) echo "unknown section: $1" >&2; exit 64 ;;
esac
echo "FAIL count: $FAILS"
exit "$FAILS"
