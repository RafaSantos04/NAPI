#!/bin/bash
# AGENT-INFRA-02 - host surface seen from the sandbox (Owner condition D4).
#
#   wsl.exe -d napi-worker -u worker -- bash -s -- "<ports>" [lan-ip ...] < probe-host-surface.sh
#
# <ports>  space-separated list of the ports the host actually listens on,
#          taken on the host side (Get-NetTCPConnection -State Listen), plus 5432.
# lan-ip   optional host addresses besides the NAT gateway (the gateway is
#          read from `ip route`).
#
# One TCP connect per (address, port): bash /dev/tcp, 3 s timeout, NO payload,
# no authentication, no scanner, no range. A port that is not in the list is
# never tried. Positive control: a local listener (open) and a closed local
# port prove the method distinguishes the two. Findings are recorded, never
# mitigated here (no firewall or database change).
set -u
PORTS="${1:-5432}"
shift || true
GW=$(ip route | awk '/^default/ {print $3; exit}')
ADDRS="$GW $*"

probe() { # addr port -> OPEN | REFUSED | FILTERED (no answer within 3 s)
  timeout 3 bash -c "exec 3<>/dev/tcp/$1/$2" 2>/dev/null
  case $? in 0) echo OPEN ;; 124) echo FILTERED ;; *) echo REFUSED ;; esac
}

# controls
nc -l 127.0.0.1 45873 </dev/null >/dev/null 2>&1 &
LPID=$!
sleep 1
echo "control open   127.0.0.1:45873 -> $(probe 127.0.0.1 45873)"
kill "$LPID" 2>/dev/null
echo "control refused 127.0.0.1:45874 -> $(probe 127.0.0.1 45874)"

echo "gateway: $GW"
for a in $ADDRS; do
  for p in $PORTS; do
    echo "$a:$p $(probe "$a" "$p")"
  done
done
