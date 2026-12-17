#!/bin/bash
# AGENT-INFRA-02 - host-side check (Git Bash), SA-4 and N3: WSLENV forwards named host variables into the
# guest even with interop off. This runs a COPY of the real launcher (shebang included) with the claude binary
# replaced by a stub that prints the names of its environment, started with `wsl --exec` (no login shell), and
# asserts that NAPI_SYNTH and BASH_ENV (named in WSLENV) and LD_PRELOAD (set guest-side), are absent in the child and that a
# BASH_ENV script did not run. Controls: the variable crosses without the launcher; `wsl -- cmd` (login shell)
# DOES honor BASH_ENV, which is why the launcher is started with --exec. No credential, nothing sent to the API.
# Residual: the first process (env) is loaded before the environment is cleared, so an LD_PRELOAD library that
# already exists inside the sandbox would load into env; that is worker-level code, not a host input.
set -u
export MSYS_NO_PATHCONV=1
D=napi-worker
W() { wsl.exe -d "$D" -u worker --cd /home/worker/napi "$@"; }
ENVV="NAPI_SYNTH=synthetic"
tmp=$(W -e /usr/bin/mktemp 2>/dev/null | tr -d '\r')
mark="$tmp.marker"
W -e /bin/sh -c "printf 'touch %s\n' '$mark' > '$tmp.be'; sed 's#/usr/local/lib/napi-worker/claude -p#/bin/sh -c \"env | cut -d= -f1\" --#' /usr/local/bin/claude-worker > '$tmp'; chmod 700 '$tmp'"
# LD_PRELOAD cannot be set on the Git Bash side (it breaks Git Bash itself); it is set guest-side with env instead.
run() { NAPI_SYNTH=synthetic BASH_ENV="$tmp.be" WSLENV=NAPI_SYNTH/u:BASH_ENV/u "$@"; }
ctl=$(run W -e /usr/bin/env LD_PRELOAD=/nonexistent-synthetic.so 2>/dev/null | tr -d '\r' | grep -cE '^(NAPI_SYNTH|BASH_ENV|LD_PRELOAD)=')
names=$(run W -e /usr/bin/env LD_PRELOAD=/nonexistent-synthetic.so "$tmp" </dev/null 2>&1 | tr -d '\r')
got=$(printf '%s\n' "$names" | grep -cE '^(NAPI_SYNTH|BASH_ENV|LD_PRELOAD)$')
home=$(printf '%s\n' "$names" | grep -c '^HOME$')
hit=$(W -e /bin/sh -c "test -e '$mark' && echo 1 || echo 0" | tr -d '\r')
W -e /bin/rm -f -- "$mark"
run W -- true >/dev/null 2>&1
ctl_shell=$(W -e /bin/sh -c "test -e '$mark' && echo 1 || echo 0" | tr -d '\r')
W -e /bin/rm -f -- "$tmp" "$tmp.be" "$mark"
echo "stub ran under the launcher (HOME listed): $home (expected 1)"
echo "control, plain env with --exec: $ctl of 3 variables present (expected 3)"
echo "control, 'wsl -- true' login shell ran BASH_ENV: $ctl_shell (expected 1, the reason for --exec)"
echo "through launcher: forwarded names present: $got (expected 0); BASH_ENV script ran: $hit (expected 0)"
[ "$home" -eq 1 ] && [ "$ctl" -eq 3 ] && [ "$got" -eq 0 ] && [ "$hit" -eq 0 ] && { echo "PASS wslenv-blocked-by-launcher"; exit 0; }
echo "FAIL wslenv-blocked-by-launcher"; exit 1
