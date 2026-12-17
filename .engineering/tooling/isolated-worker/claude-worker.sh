#!/usr/bin/env -S -i HOME=/home/worker PATH=/usr/local/bin:/usr/bin:/bin /bin/bash
# AGENT-INFRA-02 - in-sandbox launcher: runs one Claude Code print-mode session as the worker.
# Installed as /usr/local/bin/claude-worker, root-owned (see README). The shebang starts bash from an empty
# environment, so BASH_ENV, LD_PRELOAD and other caller variables never reach it; launch it with `wsl --exec`
# (README section 5), because `wsl -- cmd` runs it through the login shell, which honors BASH_ENV first. The prompt arrives on stdin and the
# answer goes to stdout as JSON (result, total_cost_usd, usage, modelUsage; Alethe outputFormat json). The environment is rebuilt from nothing (env -i + allowlist);
# the provider key is NOT in it: Claude Code reads it through apiKeyHelper from ~/.secrets.
# No bypass or skip-permissions flag is used; edits are accepted, everything else is limited to
# the tool list below. The isolation barrier, not this list, is the security control.
set -euo pipefail
# Per-session spend ceiling in USD. Owner decision O3 of 2026-12-17 (AGENT-INFRA-03): a ceiling, never raised
# automatically; changing it is an Owner decision. Alethe cannot enforce maxReportedCostUsd for a custom
# worker, so this root-owned launcher enforces it inside the sandbox with --max-budget-usd.
MAX_BUDGET_USD=5
MODEL="${1:-claude-haiku-5-5}"
# An explicitly empty second argument is treated as unset by :- and falls back to the cap (accepted).
BUDGET="${2:-$MAX_BUDGET_USD}"

# Order of refusals (all exit 78, all before any provider call and without a key): 1. budget, 2. egress filter,
# 3. workspace id. The budget is validated first and the egress check second, so both refusal paths are testable
# without the workspace-id file.
# Accepted: 1 to 3 integer digits (bounded so the cents arithmetic cannot overflow) with up to two decimals, > 0 and <= MAX_BUDGET_USD, compared as integer cents (no bc).
[[ "$BUDGET" =~ ^[0-9]{1,3}(\.[0-9]{1,2})?$ ]] || { echo "claude-worker: budget refused" >&2; exit 78; }
_int=${BUDGET%%.*}
_frac=""; [[ "$BUDGET" == *.* ]] && _frac=${BUDGET#*.}
_frac=${_frac}00; _frac=${_frac:0:2}
BUDGET_CENTS=$(( 10#$_int * 100 + 10#$_frac ))
{ [ "$BUDGET_CENTS" -gt 0 ] && [ "$BUDGET_CENTS" -le $(( MAX_BUDGET_USD * 100 )) ]; } || { echo "claude-worker: budget refused" >&2; exit 78; }

# Fail-closed egress precheck (SA-2). The launcher has no CAP_NET_ADMIN and cannot list the ruleset, so the check is
# unprivileged: the nftables unit must be active AND a TCP connect to 1.1.1.1:443 (a resolver address on a port the
# minimum filter does not allow) must fail. If the filter is not loaded yet (fresh VM boot) the connect succeeds and
# the session is refused. Offline, the connect also fails and the session fails later, which is safe.
{ systemctl is-active --quiet nftables && ! timeout 3 bash -c 'exec 3<>/dev/tcp/1.1.1.1/443' 2>/dev/null; } \
  || { echo "claude-worker: egress filter not active" >&2; exit 78; }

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
    --max-budget-usd "$BUDGET" \
    --output-format json
