#!/usr/bin/env -S -i HOME=/home/worker PATH=/usr/local/bin:/usr/bin:/bin /bin/bash
# AGENT-INFRA-02 - in-sandbox launcher: runs one Claude Code print-mode session as the worker.
# Installed as /usr/local/bin/claude-worker, root-owned (see README). The shebang starts bash from an empty
# environment, so BASH_ENV, LD_PRELOAD and other caller variables never reach it; launch it with `wsl --exec`
# (README section 5), because `wsl -- cmd` runs it through the login shell, which honors BASH_ENV first. The prompt arrives on stdin and the
# answer goes to stdout as text. The environment is rebuilt from nothing (env -i + allowlist);
# the provider key is NOT in it: Claude Code reads it through apiKeyHelper from ~/.secrets.
# No bypass or skip-permissions flag is used; edits are accepted, everything else is limited to
# the tool list below. The isolation barrier, not this list, is the security control.
set -euo pipefail
MODEL="${1:-claude-haiku-5-5}"
cd "${NAPI_WORKSPACE:-$HOME/napi}"

# The provider key is organization-scoped (Console limitation, README section 4); the workspace is
# chosen per request with the anthropic-workspace-id header. The ID is read from a sandbox-only
# file, never from the repository, and validated strictly. It is not a secret, but it is not printed.
WS_FILE="$HOME/.config/napi-worker/workspace-id"
[ -f "$WS_FILE" ] || { echo "claude-worker: workspace id file missing" >&2; exit 78; }
[ "$(wc -l < "$WS_FILE")" -le 1 ] || { echo "claude-worker: workspace id file must be one line" >&2; exit 78; }
WS_ID=$(tr -d '\r\n' < "$WS_FILE")
[[ "$WS_ID" =~ ^wrkspc_[A-Za-z0-9]{8,64}$ ]] || { echo "claude-worker: workspace id has an invalid format" >&2; exit 78; }

exec env -i \
  HOME="$HOME" \
  PATH="/usr/local/bin:/usr/bin:/bin" \
  LANG=C.UTF-8 TERM=dumb \
  GIT_TERMINAL_PROMPT=0 \
  ANTHROPIC_CUSTOM_HEADERS="anthropic-workspace-id: $WS_ID" \
  DISABLE_AUTOUPDATER=1 DISABLE_TELEMETRY=1 CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC=1 \
  /usr/local/lib/napi-worker/claude -p \
    --model "$MODEL" \
    --permission-mode acceptEdits \
    --tools "Read,Edit,Write,Glob,Grep,Bash" \
    --allowedTools "Read" "Edit" "Write" "Glob" "Grep" "Bash" \
    --setting-sources user \
    --strict-mcp-config \
    --disable-slash-commands \
    --no-session-persistence \
    --output-format text
