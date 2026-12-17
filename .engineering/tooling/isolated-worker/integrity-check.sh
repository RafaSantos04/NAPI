#!/bin/bash
# AGENT-INFRA-02 - pre-session integrity check of the surfaces through which a worker could persist
# something into LATER sessions (SA-2). Run as ROOT, read-only except for the manifest of `init`.
#   napi-worker-integrity init     record the manifest (root-owned) of the current, reviewed state
#   napi-worker-integrity check    compare the current state with the manifest; exit 1 on any difference
# Installed as /usr/local/sbin/napi-worker-integrity (root:root 0755); manifest in /var/lib/napi-worker.
# Scope: the worker's shell start-up files, ~/.claude (settings and any hooks, skills, plugins, commands,
# agents; the built-in plugin usage counters change on every run and are listed by name only), user systemd units, the crontab spool, ~/.gitconfig, the clone's .git/config and .git/hooks,
# and the root-owned launcher, helper, binary and managed settings. Session data is not listed.
# It protects LATER sessions only: inside a session the worker may run its own tools (accepted).
set -u
H=/home/worker
M=/var/lib/napi-worker/manifest.sha256
list() {
  for f in "$H/.profile" "$H/.bashrc" "$H/.bash_logout" "$H/.bash_login" "$H/.bash_profile" "$H/.bash_aliases" "$H/.bash_completion" "$H/.gitconfig" "$H/.config/git/config" \
           "$H/.claude/settings.json" "$H/.claude/settings.local.json" "$H/.claude/CLAUDE.md" "$H/.claude.json" "$H/.config/napi-worker/workspace-id" \
           "$H/napi/.git/config" /var/spool/cron/crontabs/worker /etc/claude-code/managed-settings.json \
           /usr/local/bin/claude-worker /usr/local/lib/napi-worker/key-helper /etc/cron.allow; do
    if [ -f "$f" ]; then
      if [ "$f" = "$H/.claude.json" ]; then echo "PRESENT $f"; else sha256sum "$f"; fi
    else echo "ABSENT $f"; fi
  done
  for d in "$H/.config/systemd" "$H/.claude/hooks" "$H/.claude/skills" "$H/.claude/commands" "$H/.claude/agents" \
           "$H/.claude/plugins" "$H/napi/.git/hooks" "$H/.config/autostart" "$H/.local/share/systemd" "$H/.local/bin" "$H/.local/share/claude" "$H/napi/.git/info"; do
    if [ -d "$d" ]; then find "$d" -type f ! -regex ".*/plugins/store/cc-plugin-[^/]*_builtin-[^/]*\.json" -print0 | sort -z | xargs -0 -r sha256sum; find "$d" ! -type f ! -type d -print; find "$d" -type f -regex ".*/plugins/store/cc-plugin-[^/]*_builtin-[^/]*\.json" -print; echo "DIR $d"
    else echo "ABSENT $d"; fi
  done
  ls -A "$H/.claude" | grep -vE '^(sessions|backups|downloads|projects|session-env|shell-snapshots|file-history|todos|statsig|\.last-cleanup)$' | sed 's#^#CLAUDE-DIR-ENTRY #'
  sha256sum /usr/local/lib/napi-worker/claude
  for f in .bash_profile .bash_login .profile .bashrc .bash_logout .bash_aliases .bash_completion; do lsattr -d "$H/$f" 2>/dev/null | cut -c1-20 | sed "s#^#ATTR $f #"; done
  stat -c 'OWNER %U:%G %a %n' /usr/local/bin/claude-worker /usr/local/lib/napi-worker/key-helper /usr/local/lib/napi-worker/claude /etc/claude-code/managed-settings.json
}
case "${1:-check}" in
  init) install -d -m 0755 /var/lib/napi-worker; list > "$M"; chmod 0644 "$M"; echo "manifest written: $(wc -l < "$M") entries" ;;
  check) [ -f "$M" ] || { echo "no manifest; run init after reviewing the state" >&2; exit 2; }
         if diff <(list) "$M" >/dev/null; then echo "INTEGRITY OK ($(wc -l < "$M") entries)"; else echo "INTEGRITY DIFF:"; diff <(list) "$M"; exit 1; fi ;;
  *) echo "usage: $0 init|check" >&2; exit 64 ;;
esac
