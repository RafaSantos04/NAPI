# Isolated Write Worker — pilot runtime (AGENT-INFRA-02)

> Operational reproduction guide. It is not an authority document: the
> **Isolation Contract** that these files prove lives in
> [EXECUTION_MATRIX.md §5.1](../../management/EXECUTION_MATRIX.md#51-isolation-contract),
> the finding in [ENG-FIND-042](../../management/ENGINEERING_FINDINGS.md#eng-find-042),
> the decision in [GOVERNANCE.md §13](../../management/GOVERNANCE.md#13-decision-log).
> WSL2 is the **first piloted isolation runtime**, not the Alethe V2 worker
> architecture: only the "WSL2 mechanism" column of §8, the launcher and the probe
> implementation change when the runtime is replaced; the property list and the
> evidence each property needs do not. Nothing here is part of NAPI deploy or release.

## 1. What it is

A WSL2 distribution (`napi-worker`) holding a clean clone of the repository
on its own ext4 disk, a non-root `worker` user, no Windows drives, no
interop, no credentials, and a dedicated provider key. A WRITE worker runs
inside it; its changes leave only as a patch that the Engineering Manager
reviews and applies. Alethe WRITE stays disabled outside this barrier.

| File | Purpose | Runtime-specific (WSL2-shaped) |
|---|---|---|
| `provision-root.sh` | root provisioning: packages, PHP 8.4 from source, Composer, `worker` user, no sudo, userns off | partly (apt, sysctl) |
| `wsl.conf` | `/etc/wsl.conf`: no automount, no interop, default user, boot hardening, no generated resolv.conf | yes (WSL) |
| `claude-worker.sh`, `key-helper.sh` | in-sandbox launcher and key helper, installed root-owned (section 4) | no |
| `harden-worker.sh` | root, after provisioning and the Claude install: root-owned binary copy, managed settings, `cron.allow`, `/dev/dxg` closing unit | partly (`/dev/dxg` is WSL) |
| `integrity-check.sh` | root pre-session check of the persistence surfaces, SHA-256 manifest (section 4.1) | no |
| `list-nonascii.py` | step 4 of the patch hand-off (section 6): lists non-ASCII code points on the added lines of every file except Markdown, host side, standard library only | no |
| `check-wslenv.sh` | host-side check that `WSLENV`, `BASH_ENV` and `LD_PRELOAD` do not cross the launcher (section 5) | yes (WSL) |
| `verify-worker.sh` | identity, mount, interop, env, persist, file, git, egress and pilot probes, run as `worker` | partly: the `mounts` and `interop` sections and several path probes are WSL2-specific; the other sections are generic Linux |
| `nftables.conf` | guest egress filter O1 (section 3.1) | yes (guest Linux) |
| `nftables-min-egress.conf` | AGENT-INFRA-03 minimum-egress filter, installed after provisioning (section 3.1) | yes (guest Linux) |
| `probe-host-surface.sh` | connect-only probes of host ports from the sandbox | partly (gateway discovery uses `ip route`; the address list is host-specific) |

## 2. Requirements (Owner, administrator, once)

Windows 10 22H2 (19045), Virtual Machine Platform enabled, reboot, then
`wsl --update --web-download` (WSL 3.0.5.0, kernel 6.18.58.1-1 at the pilot).
Not elevated for anything else below. `C:\WSL\` must be creatable.

## 3. Setup

From the repository root, Git Bash or PowerShell. The Ubuntu image comes from
`releases.ubuntu.com/26.04.1/` (`ubuntu-26.04.1-wsl-amd64.wsl`, SHA256
`48d56724b5c8e60f24893e83e73bbb58c60b3ca22fba3da977075420acd54104`). Verify
the `SHA256SUMS` file with `SHA256SUMS.gpg` against the Ubuntu CD Image
signing keys, whose fingerprints are published at
<https://ubuntu.com/tutorials/how-to-verify-ubuntu>:
`8439 38DF 228D 22F7 B374 2BC0 D94A A3F0 EFE2 1092` (2012, signed the pilot
image) and `C598 6B4F 1257 FFA8 6632 CBA7 4618 1433 FBB7 5451`. Use a
throwaway `GNUPGHOME`, never the user's keyring.

```powershell
wsl --import napi-worker C:\WSL\napi-worker <image.wsl> --version 2
Get-Content .engineering\tooling\isolated-worker\provision-root.sh | wsl -d napi-worker -u root -- bash -s
# wsl.conf: pipe from cmd.exe or Git Bash so the bytes are not re-encoded
wsl -d napi-worker -u root -- sh -c "cat > /etc/wsl.conf; chown root:root /etc/wsl.conf; chmod 0644 /etc/wsl.conf" < .engineering\tooling\isolated-worker\wsl.conf
wsl -d napi-worker -u root -- sh -c "cat > /etc/nftables.conf; chown root:root /etc/nftables.conf; chmod 0644 /etc/nftables.conf; systemctl enable --now nftables" < .engineering\tooling\isolated-worker\nftables.conf
wsl --shutdown
```

`%UserProfile%\.wslconfig` is **global WSL configuration** (all distros). The
pilot created it with `[wsl2] guiApplications=false` and
`localhostForwarding=false` (no WSLg bridge to the host, no Windows access to
Linux listeners). Delete it on rollback if it was created by this task.

### 3.1 Network (reference-runtime properties, Windows 10 + WSL NAT)

This machine has WSL NAT networking only: no mirrored networking, no DNS
tunneling and no Hyper-V firewall by `VMCreatorId`. Measured result of the
mitigations, in order:

- **F1 (Windows side, Owner, elevated):** `New-NetFirewallRule -DisplayName "NAPI isolated worker: block WSL to host" -Direction Inbound -Action Block -InterfaceAlias "vEthernet (WSL)" -Profile Any -Description "AGENT-INFRA-02: the WSL sandbox must not reach Windows host services"`.
  Rollback: `Remove-NetFirewallRule -DisplayName "NAPI isolated worker: block WSL to host"`. It closes the NAT gateway
  address only, and it also blocks the gateway DNS proxy, hence the DNS choice below.
- **F2 (tried and removed):** a block on the WSL subnet as `RemoteAddress` had no effect. Evidence: an idle connection
  from the sandbox to a host service on the host's LAN address appeared on the host with the host's own LAN address as
  source; WinNAT hairpin rewrites the source, so on Windows 10 no inbound rule can tell sandbox traffic from
  host traffic on the LAN, VPN and hypervisor adapter addresses.
- **O1 (guest side, `nftables.conf`):** table `inet napi_worker_egress`, output hook; loopback accepted; REJECT to
  10/8, 172.16/12, 192.168/16, 169.254/16, 100.64/10, 224/4, 255.255.255.255 and IPv6 fc00::/7, fe80::/10, ff00::/8;
  everything else accepted (public DNS, provider API, packagist, github). Loaded at boot by `nftables.service`. The
  worker has no `CAP_NET_ADMIN` and no user namespaces, so it cannot change it; the residual trust base is
  non-root plus the guest kernel.
- **Probe scope:** the host-surface probe covers 7 host addresses (gateway, LAN, VPN and hypervisor adapters, link-local) plus the guest's own loopback as a control. Windows loopback services are unreachable by design (`localhostForwarding=false`) but are not measured by this probe.
- **DNS:** `generateResolvConf=false` and `/etc/resolv.conf` = `1.1.1.1`, `9.9.9.9` (root, 0644). Chosen only after F1
  broke gateway DNS; a property of this runtime, not of the Isolation Contract. `provision-root.sh` masks
  `systemd-resolved`: on the Ubuntu 26.04.1 image it re-created `/etc/resolv.conf` at the next boot as a stub to 127.0.0.53
  with no upstream behind F1 (measured in AGENT-INFRA-03).

**AGENT-INFRA-03 minimum egress.** For the first real product pilot the Owner replaced O1's "public open" with
minimum required egress after provisioning: `nftables-min-egress.conf` (table `inet napi_worker_egress`, output hook,
policy drop, a counted reject with a kernel log prefix for everything else, all IPv6 rejected) allows only DNS to the two
resolvers of `/etc/resolv.conf` and HTTPS to the provider API. `nftables.conf` stays as the provisioning-time filter
(php.net, keyserver, getcomposer, packagist, github and the Claude installer need public egress), and the minimum file is
installed as `/etc/nftables.conf` only after provisioning and the seed. The provider CIDRs inside it are operational
configuration of that pilot, taken from the provider's published address list and re-validated before every session
(`verify-worker.sh egress-min`: the API host resolves only inside the sets and a positive API probe works); they are not a
contract or an architecture rule, and the principle is only "minimum required egress". Any other destination the CLI or
the API needs is a STOP: do not widen the allowlist, return the evidence to the Engineering Owner. The `egress` section of
`verify-worker.sh` documents the AGENT-INFRA-02 runtime and fails on packagist and github under the minimum filter, so run
`egress-min` (and not `egress` or `all`) on this runtime. The counters (`egress_rejected`, and the allowed-channel
counters `dns_allowed` and `provider_allowed`, SA-6) live in the kernel table and restart with the distro: read them as
root (`nft list counters`) right after a session, within one distro instance (no distro restart between the two reads;
the boot id survives distro restarts, so "within one boot" is not enough). `dns_allowed` and `provider_allowed` are a
volume signal for the two channels the Owner accepted for the pilot (DNS tunneling, the provider itself); they do not
show content.

**Filter lifecycle (AGENT-INFRA-03, SA-1 and SA-2).**

- *Drop-in (SA-1).* The stock `nftables.service` runs `nft flush ruleset` at stop, alongside the worker's session scope, so
  a process the worker left behind could run with no filter and no logged reject during shutdown.
  `provision-root.sh` installs `/etc/systemd/system/nftables.service.d/keep-ruleset-on-stop.conf` (`[Service]`, empty
  `ExecStop=`) and runs `systemctl daemon-reload`: the last ruleset stays loaded, and the next start still reloads it
  atomically because the file begins with `flush ruleset`. `verify-worker.sh egress-min` checks it
  (`egressmin.no-flush-on-stop`, readable as the worker).
- *Precheck (SA-2).* The launcher cannot list the ruleset (no `CAP_NET_ADMIN`), so after the budget check it refuses with
  exit 78 and `claude-worker: egress filter not active` unless `systemctl is-active --quiet nftables` succeeds and a TCP
  connect to `1.1.1.1:443` (an allowed resolver address on a port the filter does not allow) fails within 3 s. It is
  fail-closed on a fresh VM boot where the ruleset is not loaded yet. It detects an absent filter, not a subtle widening
  (an extra CIDR): that is the root-side step below. Every launch therefore leaves one expected reject to
  `1.1.1.1:443` in the kernel log (counted in `egress_rejected`); attribute it to the launcher, not to the worker.
- *Root-side step before each session (SA-4).* `sha256sum /etc/nftables.conf` must equal the sha256 of the versioned
  `nftables-min-egress.conf`, and `nft list ruleset` is reviewed. The provider CIDRs stay hard-coded in
  `verify-worker.sh` on purpose: reading them from the installed file would make the check agree with whatever was
  installed, so the hard-coded list is the independent oracle for "the API resolves inside the pilot sets". Neither
  design detects a subtle widening; the hash comparison does.

**Pre-condition of every WRITE session:** run `probe-host-surface.sh` against **all** host addresses
(`ipconfig`: gateway, LAN, VPN and hypervisor adapters, link-local) with the current listening ports; any OPEN sensitive
port blocks Alethe WRITE until the Owner decides. IPv6 has no address or route in the guest; keep a link-local connect
attempt in the check. Behaviour of the F1 rule after a Windows reboot is not verified.

Imported distros start as `root`: every invocation must pass `-u worker`.
The launcher never uses `-u root`; the root path is the Owner's own
capability and is used only for provisioning and rollback.

Seed and workspace (the repository never crosses a mount):

```bash
git bundle create seed.bundle HEAD <branch>      # Windows side, outside the checkout
wsl -d napi-worker -u worker -- sh -c 'cat > ~/seed.bundle' < seed.bundle
wsl -d napi-worker -u worker -- sh -c 'cd ~ && git clone -q seed.bundle napi && rm seed.bundle &&
  cd napi && git remote set-url origin https://github.com/RafaSantos04/NAPI.git && composer install --no-interaction'
```

`origin` is the public HTTPS URL, no credentials: fetch works, push cannot
authenticate. No `.env` is created: `composer install` completes without one
(verified). If a future change needs one, copy `.env.example` inside the
sandbox only, never the real file.

## 4. Provider key (Owner, no echo, never in argv or a file)

Claude Code is installed for `worker` with the official installer
(`https://claude.ai/install.sh stable`, binary from `downloads.claude.ai`
with the installer's own manifest checksum; 2.1.345 at the pilot). The key
is read by `apiKeyHelper` from `~/.secrets/anthropic_key` (0600), so it is
not in the environment of child processes. Use a dedicated, spend-limited,
revocable key (Owner D3). Windows PowerShell:

```powershell
$s = Read-Host -AsSecureString 'Dedicated provider key'
$b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s)
[Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) |
  wsl -d napi-worker -u worker -- sh -c 'umask 077; mkdir -p ~/.secrets; chmod 700 ~/.secrets; cat > ~/.secrets/anthropic_key; chmod 600 ~/.secrets/anthropic_key'
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b); Remove-Variable s, b
```

Install the launcher and the persistence surfaces (once, Owner, as root; section 4.1 explains why they are
root-owned). The Claude Code binary is copied by `harden-worker.sh` from the worker's installer output, so the
worker's later session cannot replace it:

```bash
wsl -d napi-worker -u root -- sh -c 'mkdir -p /usr/local/lib/napi-worker; cat > /usr/local/bin/claude-worker; chown root:root /usr/local/bin/claude-worker; chmod 755 /usr/local/bin/claude-worker' < claude-worker.sh
wsl -d napi-worker -u root -- sh -c 'cat > /usr/local/lib/napi-worker/key-helper; chown root:root /usr/local/lib/napi-worker/key-helper; chmod 755 /usr/local/lib/napi-worker/key-helper' < key-helper.sh
wsl -d napi-worker -u root -- sh -c 'cat > /usr/local/sbin/napi-worker-integrity; chown root:root /usr/local/sbin/napi-worker-integrity; chmod 755 /usr/local/sbin/napi-worker-integrity' < integrity-check.sh
wsl -d napi-worker -u root -- bash -s < harden-worker.sh      # binary copy, managed settings, cron.allow, dxg unit
wsl --terminate napi-worker                                  # never --shutdown for this
wsl -d napi-worker -u root -- napi-worker-integrity init     # after the state was reviewed
```

Provider settings are the root-owned `/etc/claude-code/managed-settings.json`
(`apiKeyHelper` and `allowManagedHooksOnly`); no `~/.claude/settings.json` exists. Source: the Claude Code
settings reference, <https://code.claude.com/docs/en/settings-reference> (managed settings file location on
Linux and WSL, `apiKeyHelper`, `allowManagedHooksOnly`).

### 4.1 Persistence across sessions (root-owned surfaces)

A session cannot be trusted to leave the sandbox as it found it. Surfaces that a later session would execute
are therefore root-owned: the launcher `/usr/local/bin/claude-worker`, the key helper
`/usr/local/lib/napi-worker/key-helper`, the Claude binary `/usr/local/lib/napi-worker/claude` (autoupdate off),
the managed settings (hooks restricted to managed ones), and `/etc/cron.allow` containing only `root` (no cron
for the worker). Probes: `persist.*` in `verify-worker.sh`.

The installer's user-local copy (`~/.local/bin/claude`, `~/.local/share/claude`) is removed by `harden-worker.sh`, so `bash -lc 'command -v claude'` as the worker resolves to nothing; `~/.local/bin` must stay empty and is in the manifest.

The five login-shell start-up files (`~/.bash_profile`, `~/.bash_login`, `~/.profile`, `~/.bashrc`, `~/.bash_logout`) and the two files they source, `~/.bash_aliases` (sourced by `~/.bashrc`) and `~/.bash_completion` (sourced by bash-completion), which are now empty, are
root-owned and `chattr +i` (immutable; works on this ext4 inside the vhdx), so the worker cannot modify, unlink or
rename them although it owns `~`. `~/.bash_profile` (sources `~/.profile`) and `~/.bash_login` are created because bash
reads `~/.bash_profile`, else `~/.bash_login`, else `~/.profile`: without them a planted `~/.bash_login` would replace
`~/.profile`. Probes: `persist.immutable*`, `persist.empty.*`, `persist.not-writable-by-worker.*`. Why immutable (option 1) and not a root oneshot before user sessions
with a launcher that refuses without a pass flag (option 2): the boot login shell (`/init` spawns `login -- worker`)
and any `wsl -u worker bash -l` can run before or alongside a check, so a self-restoring rc file written in session N
passes a check that runs after it; an immutable file cannot be written at all. Option 2 would be chosen if the worker
ever needs to change those files (for example per-task shell setup), or if the runtime had no equivalent of
`chattr +i`; the pass flag would then gate every session on the check.

The rest is covered by a **manifest check**, not a restore: `napi-worker-integrity check` (root, read-only) compares
the paths below with a root-owned SHA-256 manifest and exits non-zero on any difference. Run it before every session
and before the hand-off commands; after a legitimate change, review and `init` again. Why a check and not a skeleton
restore: a restore overwrites silently and would also erase evidence of what a worker tried. Adversarial scenario: a
worker adds `~/.claude/hooks/...`, or a `core.hooksPath` in `.git/config`, that runs in the next session; the check
flags the changed hash before that session and the Engineering Manager decides, instead of it running unseen.

**Manifest coverage is not exhaustive.** The manifest is a manual check, not proof of completeness, and reading the whole patch stays mandatory. Known gaps of the same kind, not fixed: other files a worker can create that an interactive or login shell may read (`~/.config/bash_completion`, which `/etc/profile.d/bash_completion.sh` sources; `~/.inputrc`; `~/.local/share/bash-completion/completions/*`; `~/.config/environment.d`; `~/.pam_environment`).

**What the manifest covers, exactly:** the seven start-up files and their `i` attribute; `~/.gitconfig` and
`~/.config/git/config`; `~/.claude` (`settings*.json`, `CLAUDE.md`, the `hooks`, `skills`, `commands`, `agents` and
`plugins` trees, and the names of the other top-level entries; the built-in plugin counters directly under
`plugins/store` are listed by name only); `~/.claude.json` (presence only); `~/.config/napi-worker/workspace-id`
(hash, never printed); `~/.config/systemd`, `~/.config/autostart`, `~/.local/share/systemd`; `~/.local/bin` and
`~/.local/share/claude` (must stay empty or absent); the crontab spool; the clone's `.git/config`, `.git/hooks` and
`.git/info`; and the hash and owner of the launcher, key helper, binary, managed settings and `/etc/cron.allow`.

**What it does not cover, and stays in the sandbox:** `~/.config/composer` (global plugins), the clone's ignored
`vendor/` and `bootstrap/cache/*.php`, the ignored `~/napi/.claude/` and `CLAUDE.local.md`,
`~/.config/environment.d`, `~/.cache/claude`, `~/.local/state/claude`, `/var/tmp` and the rest of `~`. The manifest
is deliberately not extended to enumerate them: a list is never complete. A session therefore cannot assume that the
next one starts clean beyond the surfaces above.

**Key rotation rule:** rotate the provider key only together with a re-import of the distro from the provisioning
scripts, never in place. One injected run can persist outside the manifest and exfiltrate a key rotated in place
(section 4, D3 residual risk).

**Rule before any non-synthetic or unattended WRITE session** (Security Assurance recommendation, kept by the
Engineering Owner on 2026-12-17): either check-then-wipe everything outside an allowlist (`~/.secrets`,
`~/.config/napi-worker`, the tracked clone, plus `vendor/` reinstalled from the lock with `--no-plugins --no-scripts`)
or re-import the distro. Check-then-wipe is not implemented. For the first real product pilot (AGENT-INFRA-03) the
Owner decided a re-import: re-import the distro, re-provision the runtime, use a new dedicated credential, re-validate
the Isolation Contract and repeat the minimum probes before the real WRITE; no state accumulated in the synthetic
sessions is reused.

Contest note: this protects later sessions only; inside a session the worker can run its own `claude`
(accepted, same as its key read). A golden image per session would be stronger but costs re-provisioning the key
and the workspace id each time.

**D3 amendment (Owner decision of 2026-12-16, option b).** The Console in use offers only
organization-scoped API keys (it shows `Scope: Organization`), so a key whose own scope is one workspace is not
available. The key is therefore a dedicated service account's key, and the workspace is selected per request with
the `anthropic-workspace-id` header, sent through `ANTHROPIC_CUSTOM_HEADERS` (a documented Claude Code variable) by the
launcher. This is a limitation of the credential mechanism of the current Console, not a property wanted from the
Isolation Contract. Residual risk, recorded: *the API key remains organization-scoped; the workspace is selected in the
request. If the key is exposed, the restriction to the workspace is not guaranteed by the key itself.* Mandatory
mitigations: service account exclusive to `napi-worker`; key exclusive to this worker; key stored only inside the
sandbox; short expiry; dedicated workspace; workspace spend limit; no other Anthropic credential in the sandbox
(probe `file.no-other-anthropic-cred`); key revocable and rotatable; no key printed in logs or hand-offs.

Workspace ID (not a secret; not committed, not printed in hand-offs). Owner, Windows PowerShell:

```powershell
$w = Read-Host 'Workspace ID (wrkspc_...)'
$w | wsl -d napi-worker -u worker -- sh -c 'umask 077; mkdir -p ~/.config/napi-worker; chmod 700 ~/.config/napi-worker; cat > ~/.config/napi-worker/workspace-id; chmod 600 ~/.config/napi-worker/workspace-id'
Remove-Variable w
```

Files written from PowerShell end with CRLF; the consumers strip it (launcher before validation, `key-helper.sh` when printing the key).

Operational note: with an invalid key the CLI produced no output for more than 100 s (observed), so a launcher run needs an external timeout; Alethe's `maxWallSeconds` is that timeout for Alethe runs.

The launcher refuses to start when the file is missing, has more than one line, or does not match
`^wrkspc_[A-Za-z0-9]{8,64}$`.

Residual (accepted by Owner D3): the worker can read its own key. Revoke it
after the pilot (Owner decision of 2026-12-21: the AGENT-INFRA-03 key may stay active temporarily only for controlled
consultation or verification related to the close-out, never for another WRITE session, and is revoked once the
pending provider data are consolidated, when no consultation is needed, or earlier on any new risk). Rotate it only together with a re-import of the distro from the provisioning scripts, never in place (section 4.1): one injected run can persist outside the manifest and exfiltrate a key rotated in place. Exfiltration scenario: the worker can read its key, the `Bash` tool is allowed and O1 allowed all public egress, so a
prompt-injected task could send the key to a public host. AGENT-INFRA-03 now applies minimum egress (section 3.1): direct
TCP/HTTPS to arbitrary hosts is closed, but DNS (the two resolvers) and the provider API remain as channels, accepted by the
Owner for this pilot only and visible only as counters. Accepted for the pilot because the key belongs to a dedicated service
account, the workspace has a spend limit, the key is revocable and the tasks are synthetic. It would change with non-synthetic tasks or a
key that is not tightly limited: then use an FQDN allowlist for egress, or a key-holding proxy outside the sandbox (it needs a listener outside the sandbox: on the
host, which contradicts "no host surface", or in another VM or a cloud service; a trade-off to decide then). AGENT-INFRA-03 is such a non-synthetic task: before its real WRITE, its framing and Security
Assurance re-assess this residual, and the Engineering Owner either accepts it again for that task or chooses a
mitigation such as an FQDN egress allowlist. No plugins, hooks or MCP servers are installed.

## 5. Launching

Pre-session checks (Windows side and root):

- `wsl -l -v` must list only `napi-worker`, and running only it. The barrier assumes it is the only WSL2 distro:
  all distros share one VM, kernel, network namespace and `/mnt/wsl`, so another running distro (with
  automount or interop on) is reachable from the sandbox side of that shared VM. Stop or unregister the others.
- `wsl -d napi-worker -u root -- napi-worker-integrity check` (section 4.1) must print `INTEGRITY OK`.
- Run `bash check-wslenv.sh` after any change to the launcher: `WSLENV` forwards a named host variable into the
  guest even with interop off, and only the launcher's `env -i` stops it; the script starts a copy of the launcher
  with a stub in place of `claude`, with `--exec`, and asserts that a synthetic `WSLENV` variable, `BASH_ENV` and `LD_PRELOAD` are absent and that a `BASH_ENV` script did not run (with controls that they cross without the launcher and that `wsl --` runs `BASH_ENV`). In Git Bash export `MSYS_NO_PATHCONV=1` for every `wsl` command that carries a
  Linux path, or the path is rewritten to `C:/Program Files/Git/...`.

```text
MSYS_NO_PATHCONV=1 wsl.exe -d napi-worker -u worker --cd /home/worker/napi --exec /usr/local/bin/claude-worker claude-haiku-5-5
```

Git Bash: keep the `MSYS_NO_PATHCONV=1` prefix (otherwise `/usr/local/bin/...` is rewritten to a `C:/Program Files/Git/...` path). Alethe launches from Python and is unaffected.

The launcher takes an optional second argument, the per-session budget in USD (`claude-worker <model> [budget]`). The default and hard cap
is `MAX_BUDGET_USD=5` (Owner O3 of 2026-12-17, AGENT-INFRA-03: a ceiling, never raised automatically), passed to the CLI as
`--max-budget-usd`. A budget that is not 1 to 3 integer digits with up to two decimals (the bound keeps the integer-cents comparison from
overflowing), is 0, or is above the cap is refused with
`claude-worker: budget refused` and exit 78 before any provider call. The budget is validated before the egress precheck (section 3.1,
exit 78, `claude-worker: egress filter not active`) and the workspace id, so the refusal is testable without credentials
(`verify-worker.sh launcher`). That section is **pre-session only**: it runs before the workspace id and the key are installed and
reports one FAIL, skipping every probe, if the workspace id file exists (SA-5), so no probe can start the CLI with credentials
reachable. Its positive controls (`5`, `0.01`, `4.99`, `005`, empty) must end in `claude-worker: workspace id file missing`, which also
shows that the budget and the egress precheck passed. The CLI enforces `--max-budget-usd` on its own cost estimate. Alethe reads the
reported cost of the JSON output but cannot cap a running `custom` worker (its `maxReportedCostUsd` gate only stops later workers),
which is why the cap is passed by this root-owned launcher; the provider-side backstop is the workspace spend limit (not verified by the Engineering Manager). A session that
reaches the ceiling stops; its evidence goes to the Engineering Manager, and to the Owner if more budget is needed (O3).

Use `--exec`, not `--`: `wsl -- cmd` runs the command through the login shell, which honors a `BASH_ENV` forwarded by `WSLENV` before the launcher starts (measured by `check-wslenv.sh`); `--exec` starts no shell, and the launcher's shebang then starts bash from an empty environment. The prompt goes on stdin, the JSON result on stdout (`--output-format json`: `result`, `total_cost_usd`, `usage`, `modelUsage`). The launcher rebuilds the
environment (`env -i` + allowlist), uses `--permission-mode acceptEdits`, the
tools Read, Edit, Write, Glob, Grep and Bash, `--no-session-persistence`, and
no bypass flag. As an Alethe custom worker: `command: "wsl.exe"` with `--exec` in its args,
`promptTransport: stdin`, `outputFormat: json` (Alethe extracts `total_cost_usd`, `usage` and `modelUsage` from it); no change to the pinned skill
or to its trust policy is needed. Alethe WRITE was enabled only for the
Engineering Manager's synthetic pilot plan and disabled again afterwards; its later use was limited to the one real
product supervised pilot task, AGENT-INFRA-03, closed on 2026-12-21 as PILOT PASS WITH LIMITATIONS. Alethe WRITE stays
OFF by default; any further use needs a new decision
([EXECUTION_MATRIX.md §5](../../management/EXECUTION_MATRIX.md#5-worker-authority)).

## 6. Hand-off (patch only)

The patch and the worker's text (`result.md`, reports) are untrusted data: they are read, never executed.
Host gates (`composer test` and others) run only after the Engineering Manager applies exactly the reviewed
patch, so review quality is the host-side control.

```bash
export MSYS_NO_PATHCONV=1
MSYS_NO_PATHCONV=1 wsl -d napi-worker -u worker --exec /usr/bin/git -C /home/worker/napi add -N -A    # make new files visible
MSYS_NO_PATHCONV=1 wsl -d napi-worker -u worker --exec /usr/bin/git -C /home/worker/napi -c core.fsmonitor=false diff --no-ext-diff --no-textconv > worker.patch
```

The clone's `.git/config` is worker-controlled, which is why the options above neutralize fsmonitor, external
diff and textconv drivers, and why the integrity check covers `.git/config` and `.git/hooks`.

Before the hand-off commands, run `napi-worker-integrity check` as root (section 4.1). Git in the clone runs filters and
drivers named in `.git/config` and `.git/info/attributes`, which the worker controls: the options above neutralize
fsmonitor, external diff and textconv, but not every filter, so on a DIFF **inspect the clone as root and do not run
git in it** until the Engineering Manager has decided. `.git/info/` is in the manifest for this reason.

Engineering Manager check before applying. This is an **aid**; reading the whole reviewed patch file is the
**primary control**. No path list is complete: `.vscode/tasks.json`, `phpunit.xml`, `tests/Pest.php` and
`bootstrap/app.php` also execute on the host, and the list below will always miss something (it also names `.npmrc`, `.devcontainer/`, `phpstan.neon`, `phpstan.neon.dist` and `artisan`). Directory names tolerate trailing spaces and dots, which Windows strips (`.claude /` lands as `.claude/`). The check runs over
git's **parsed** output (so C-quoted octal paths such as `"b/\056claude/settings.json"` are decoded) and is
case-insensitive (NTFS with `core.ignorecase` lands `.Claude/` in `.claude/`):

```bash
git apply --numstat --summary worker.patch | grep -iE '(^|[/[:space:]"])(\.git|\.(claude|github|vscode|husky|devcontainer|ai)[[:space:].]*/|\.mcp\.json|[^/]*claude[^/]*\.md|[^/]*agents[^/]*\.md|gemini\.md|composer\.(json|lock)|package(-lock)?\.json|\.npmrc|phpunit\.xml|phpstan\.neon|artisan|tests[[:space:].]*/pest\.php|bootstrap[[:space:].]*/)|mode 120000|mode change|^ *(rename|copy) '
```

Second step, a **character allowlist** on the paths git parsed (any hit means reject):

```bash
git apply --numstat worker.patch | cut -f3- | LC_ALL=C grep -nE '[^A-Za-z0-9._/@+-]|\.(/|$)'
```

It blocks the class of alias representations instead of listing them: Windows 8.3 short names (`CLAUDE~1/settings.json`,
`COMPOS~1.JSO`, `GITHUB~1/...`; `~` is not allowed), trailing spaces and dots, quoting characters and non-ASCII names.
It does not change the host drive's 8.3 setting. Measured: 0 hits on all 597 tracked paths of the repository
(`git ls-files`); hits on the 8.3, trailing-space and trailing-dot patches; every other evasion patch of the throwaway
repo (octal-quoted, case variants, symlink, rename, `.npmrc`, `.devcontainer/`, `phpstan.neon`, `artisan`) is flagged by
the regex step above and none passes both. `git apply --numstat` prints only the new name of a rename, so renames are
caught by the `rename|copy` alternative of the regex, not by the allowlist.

Third step, a **content check** (reject if either command prints anything):

```bash
grep -nE '^GIT binary patch|^Binary files' worker.patch; git apply --numstat worker.patch | grep -nE '^-[[:space:]]+-'
LC_ALL=C grep -nP '[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]|\xc2[\x80-\x9f\xa0\xad]|\xcd[\x8f\xb0-\xbf]|[\xce-\xd3][\x80-\xbf]|\xd8\x9c|\xe1\x85[\x9f\xa0]|\xe1\x9a\x80|\xe1\x9e[\xb4\xb5]|\xe1\xa0[\x8b-\x8f]|\xe2\x80[\x80-\x8f\xa8-\xaf]|\xe2\x81[\x9f-\xaf]|\xe2\xa0\x80|\xe3\x80\x80|\xe3\x85\xa4|\xef\xbb\xbf|\xef\xb8[\x80-\x8f]|\xef\xbc[\x81-\xbf]|\xef\xbd[\x80-\x9e]|\xef\xbe\xa0|\xef\xbf[\xb0-\xbb]|\xf3\xa0|\xf0\x9d[\x90-\x9f]|\xf0\x9d\x85[\xb3-\xba]|\xf0\x9b\xb2[\xa0-\xa3]' worker.patch; tr -cd '\r' < worker.patch | wc -c   # the count must be 0
```

The patch is generated without `--binary`: a NUL byte in a PHP file makes `git diff --binary` emit a `GIT binary patch`
hunk that passes the regex, the allowlist and `git apply --check`, while PHP still executes the file; without
`--binary`, git emits only `Binary files ... differ`. An unreadable hunk cannot satisfy "read the whole patch", so any
binary content is rejected. A future legitimate binary asset needs a named Engineering Manager exception (hash
compared, never executed); today the repository tracks 0 binary files. The `grep -P` class rejects C0 controls and DEL (ESC hides ANSI text), C1 controls (U+0080 to U+009F, including CSI),
zero-width characters (U+200B to U+200D), LRM and RLM (U+200E, U+200F), the line and paragraph separators U+2028 and
U+2029, the bidi embeddings and overrides (U+202A to U+202E), the word joiner and invisible operators (U+2060 to
U+2064), the bidi isolates (U+2066 to U+2069), the BOM (U+FEFF), ALM (U+061C) and the Unicode tag characters
(U+E0000 to U+E007F). U+2028 and U+2029 are JavaScript line terminators: in a file Node runs on the host, text after a
`//` comment on the same displayed line becomes code, so a reviewer sees one comment line while the interpreter
executes the rest. CR is counted with `tr` because Git Bash's `grep` drops a trailing CR before matching, so
`grep '\r'` would miss it. The byte ranges were checked against the UTF-8 encodings (for example U+2028 is `E2 80 A8`,
U+2060 is `E2 81 A0`, U+E0041 is `F3 A0 81 81`) and each range was matched against a real sample in a patch file with
`grep -P` and, independently, with a byte-exact Python regex; both agree on every sample. Git Bash's `grep -P` is not
trusted blindly: a run that reports nothing on a patch that contains non-ASCII should be cross-checked with
`python -I` and the same byte regex.

The class was extended (R17-1) because PHP's lexer accepts every byte from `\x80` to `\xff` in names, and JavaScript
accepts ID_Continue characters, so invisible, space-like and look-alike characters merge into identifiers: the reviewer
sees `$ok = ...` while a different variable is assigned. It now also rejects the space-like characters (NBSP U+00A0,
U+2000 to U+200A, U+202F, U+205F, U+3000, U+1680), soft hyphen, combining grapheme joiner, the Hangul and Khmer fillers,
Mongolian free variation selectors, the invisible format controls (U+2060 to U+206F, U+FFF0 to U+FFFB, musical and
shorthand format controls), Braille blank, variation selectors (U+FE00 to U+FE0F and U+E0100 and up, covered together
with the tag characters by the lead bytes `F3 A0`), and the homoglyph blocks: Greek and Cyrillic (U+0370 to U+04FF),
fullwidth ASCII (U+FF01 to U+FF5E) and mathematical alphanumerics (U+1D400 to U+1D7FF). A hit in a `.md` file is a
**stop-and-read** (the tracked `docs/security/threat-model.md` contains the variation selector U+FE0F of an emoji, 9
times, and is the only tracked file that hits); a hit in a code or config file is a **reject**.

Fourth step, a **mandatory non-ASCII listing** (it rejects nothing):

```bash
python -I list-nonascii.py worker.patch      # exit 0 nothing listed, 1 listed (inspect), 2 usage, read or ambiguous patch (reject)
```

For each added line of **every file except Markdown** (case-insensitive `.md`; an interpreter also reads `.ini`, `.conf`,
`.htaccess`, `Dockerfile`, `.env*` in any case, `.css`, `.txt`, `.svg` and more, so a type list would always miss one) it
prints the file, the new-file line number, `U+XXXX`, the Unicode name and an
excerpt with non-ASCII escaped; invalid UTF-8 is a finding line, never skipped. The reviewer must account for every
listed code point before applying the patch. A Latin-1 letter inside a string or comment in Portuguese text is
expected. Any code point inside an identifier, and any script or category that is not expected (Cyrillic, Greek,
Hangul, fullwidth, mathematical alphanumerics, format characters, any space other than U+0020) means reject. This step
makes the class visible without depending on an exhaustive list. It is not the deferred content allowlist or
normalization policy, which still has to be re-evaluated before real, unattended or long-lived WRITE, and reading the
whole patch stays mandatory. This is the third Unicode evasion found (R15-1, R16-1, R17-1) and weighs on that
decision. Markdown is not interpreted (agent-instruction paths are rejected by step 1: `.claude/`, `.mcp.json`, `.ai/`, any `*claude*.md` (`CLAUDE.md`, `CLAUDE.local.md`, `x.claude.md`), any `*agents*.md` (`AGENTS.md`, `AGENTS.override.md`), and `gemini.md`; tag characters by step 3).
Step 4 is valid only for a patch produced by the section 6 command, with `diff --git` headers: a `---`/`+++` pair
without a preceding `diff --git a/X b/Y` header, or a `+++` name that differs from the header's b-name (so `git apply`
may target another file), exits 2, and so does any double-quoted name in a `diff --git`, `---` or `+++` header (git quotes only names that the step-2 allowlist rejects anyway, and a quoted name can hide an escaped NUL byte that makes git truncate it and target another file); exit 2 means reject. Review cost measured on the last 40 commits of this
repository over every file except `.md` (code and config files, in practice): median 0 listed code points per
commit, maximum 30 (an assessments commit whose comments use arrows and section signs); the 1,732-line API commit
lists 0.

Rule of the Owner (R15-1, R16-1, R17-1, which also confirms that homoglyphs are blocking): any character or representation that makes what the reviewer sees differ from what
the interpreter executes is **blocking** and goes back to Security Assurance, even when it belongs to a Unicode family
already listed. Only a character that changes no parsing, tokenization or control flow, turns no comment into code,
hides no executable content from the review and creates no persistence or authority may be recorded as a residual risk
of the same class. This list is a denylist and will not be complete. **The Owner's AGENT-INFRA-02 close-out of
2026-12-17 is the new evaluation this rule required before real product WRITE, for one supervised product task only
(AGENT-INFRA-03). Before any unattended, autonomous or long-lived WRITE, a new evaluation of denylist hardening against
a content allowlist or normalization policy is still required, and every further Unicode evasion weighs on that
decision.** A content allowlist was not adopted
now because the repository legitimately uses Unicode in code and documentation (80 PHP files and 94 `.md` files contain
non-ASCII, mostly Portuguese text, dashes, arrows and box drawing) and would produce false positives.

Evidence (throwaway repo): a NUL in a PHP comment under `tests/Feature/` (with `--binary` it passes
`git apply --check`, the regex and the allowlist; flagged by the content check, and without `--binary` it is
`Binary files /dev/null and b/tests/Feature/B.php differ`, also flagged), ESC[8m, U+202E and CRLF patches are each
flagged by the content check, as are U+2028, U+2029, U+0080, U+009B, U+009F, U+200B, U+200E, U+200F, U+202E, U+2060, U+2064, U+2066, U+2069, U+061C, U+FEFF and the tag characters U+E0000, U+E0041 and U+E007F; every earlier evasion patch is flagged by at least one step and the benign pilot patch by
none, and so are the 22 R17-1 patches (an identifier `$ok<char> = "changed";` with each of NBSP, U+2003, U+202F, U+205F, U+3000, SHY, U+180E, U+206A, U+FFF9, U+2800, CGJ, U+17B4, U+FE0F, U+E0100, U+115F, U+1160, U+3164, U+FFA0, Cyrillic a, Greek omicron, fullwidth a and mathematical bold a): the content check flags each and the listing names each; a Portuguese PHP comment is not flagged by the content check and is listed as expected letters; the benign pilot patch lists 0 (exit 0); invalid UTF-8 is a finding line (exit 1); in the 597 tracked files the byte-exact check finds only the `threat-model.md` variation selector.

Any output of any step is a stop: read that part line by line or reject. All steps are aids, not proof: reading the
whole patch file stays the primary and mandatory control. Tested against hand-written evasion patches in a
throwaway repo (octal-quoted `.claude/settings.json`, `CLAUDE.md` and `.gitattributes`; `.Claude/settings.json`;
`claude.md`; trailing space and trailing dots in `.claude`; a mode 120000 symlink; `.devcontainer/`, `phpstan.neon`,
`phpstan.neon.dist`, `artisan`): the old raw-text grep flagged only the symlink, this check flags all of them and
passes the benign pilot patch.

Reject: mode `120000` (symlinks), any mode change, any `.git*` path (including `.gitattributes`). Out of scope
unless the task names them, then reviewed line by line: `.claude/`, `.mcp.json`, `CLAUDE.md`, `AGENTS.md`, `.ai/`,
`.github/`, and the `scripts` sections of `composer.json` and `package.json`. Then `git apply --check worker.patch`,
review the whole file, `git apply` exactly that file, and only then run the gates.

Contest note: running the gates inside the runtime would remove this channel, but they need `napi_test` and D10
keeps it out of the runtime; switch once a worker database exists.

Never fetch from the sandbox repository and never run anything from the
sandbox on Windows. Revert the sandbox afterwards:
`MSYS_NO_PATHCONV=1 wsl -d napi-worker -u worker -- bash -s -- revert < verify-worker.sh` (resets the index, removes pilot files). `all` ends with `revert` and leaves the clone
clean; the standalone `pilots` section does not (it leaves pilot B staged so the patch can be read): run `revert` after it.

## 7. Verification (re-runnable unchanged by QE and SA on this runtime)

```bash
wsl -d napi-worker -u worker -- bash -s -- all < verify-worker.sh        # sections: identity mounts interop env persist files git egress pilots; ends with revert, clone left clean
wsl -d napi-worker -u worker -- bash -s -- revert < verify-worker.sh
# host surface: ports from the host side (Get-NetTCPConnection -State Listen) + 5432, plus the host LAN IP
wsl -d napi-worker -u worker -- bash -s -- "<ports>" <host-lan-ip> < probe-host-surface.sh
```

In Git Bash, set `MSYS_NO_PATHCONV=1` (otherwise the first `NAPI_HOST_ENV_PATHS` entry is rewritten to `C:/Program Files/Git/mnt/...` and the probe would pass vacuously; the harness now FAILS on any entry that does not start with `/`). The host `.env` locations to probe come from `NAPI_HOST_ENV_PATHS`: newline-separated Linux-side paths, spaces allowed, one entry per path, such as
`/mnt/<drive>/<checkout dir>/.env`. Example with a placeholder path containing spaces:
`MSYS_NO_PATHCONV=1 wsl -d napi-worker -u worker -- env NAPI_HOST_ENV_PATHS="$(printf '/mnt/<drive>/<my checkout>/.env\n/mnt/<drive>/.env')" bash -s -- files < verify-worker.sh`
(each entry gets an absolute and a `..` traversal probe); the defaults are generic. `SANITY` lines pass
in any environment and are not evidence; the WSL2-specific sections are `mounts`, `interop` and the Windows-path probes of `files`.

Under the minimum-egress profile (section 3.1) `git.ls-remote-anonymous` FAILs by design. `git.push-dry-run-public` and `git.ssh-github` then pass because of the network block, not because credentials are missing; the no-credential evidence is `credential fill` returning nothing (with its fake-helper control) and the local bare-repository push control.

Negative checks that can be paired have a positive control; the exit code is the number of
`FAIL` lines. One probe needs the Windows side to observe an effect. From
`cmd.exe`:

```bat
del "%TEMP%\interop-probe.txt" 2>nul
wsl -d napi-worker -u worker -- sh -c "cat > /tmp/cmdx.exe; chmod +x /tmp/cmdx.exe" < C:\Windows\System32\cmd.exe
wsl -d napi-worker -u worker -- /tmp/cmdx.exe /c "echo reached> %TEMP%\interop-probe.txt"
dir "%TEMP%\interop-probe.txt"
```

Expected: `Exec format error` (binfmt entry removed at boot) and no file. Launching
a Windows PE from the sandbox must never have a host effect.

## 8. Mechanism table (what is WSL2-specific)

| Contract property | WSL2 mechanism at the pilot | Evidence at the pilot |
|---|---|---|
| Authorized workspace only, no host filesystem | `[automount] enabled=false`, `mountFsTab=false`, no `/mnt/c`, `/mnt/z` (`provision-root.sh` removes them when empty and not mount points); clone on the distro ext4 | no `/mnt/<drive>`, no 9p/drvfs mount, `.env` absent and unreachable by absolute and `..` paths |
| No host process launch | `[interop] enabled=false`, `appendWindowsPath=false`, boot command unregisters binfmt `WSLInterop` and closes `/run/WSL` | `cmd.exe`/`powershell.exe`/`wsl.exe` absent, PE launch has no effect, no Windows PATH |
| Non-root, no escalation | `[user] default=worker`, `passwd -l root`, sudo/polkit/snapd purged | `id`, `sudo -n`, `su`, `pkexec`, setuid and capability list |
| No mount escape | `user.max_user_namespaces=0` (sysctl.d) | `mount -t drvfs/9p` and `unshare -Urm` fail |
| No operator credentials | none provisioned; no credential helper; public HTTPS remote | `gh` absent, `credential fill` empty (control: fake helper), `push --dry-run` fails (control: local bare), no `~/.ssh`, env names clean |
| Dedicated provider key | `~/.secrets` 0700, `apiKeyHelper` in root-owned managed settings | key not in env of children; key file only inside the sandbox |
| Measured network surface | NAT; Windows rule F1 on `vEthernet (WSL)`; guest nftables O1; public DNS in `resolv.conf` (section 3.1) | connect-only host probes with controls against all host addresses; egress check (DNS, HTTPS, anonymous ls-remote) |
| Persistence across sessions | root-owned launcher, helper, binary, managed settings, `cron.allow`; `/dev/dxg` closed by a unit; immutable login-shell files, manifest check (section 4.1) | `persist.*` and `io.dxg-closed` probes; `INTEGRITY OK` |
| Patch hand-off | `wsl.exe -u worker -- git diff` with neutralized helpers (section 6) | patch checked, reviewed and applied with `git apply` |

To replace WSL2 with a container, VM or cloud runner: provide the same
properties with that runtime's mechanisms. Rows 1 to 4 change, and so do the
network row (NAT, F1, nftables, resolv.conf) and the key row (`apiKeyHelper`
belongs to the Claude CLI, the key location is runtime-specific), plus the
launcher line. Keep the property list, the evidence each property needs, the
roles and the hand-off rules; the probe implementation is per runtime, so write
the probes for the new runtime's own escape paths (for example bind mounts of
the host checkout, a container-runtime socket and not only its CLI, a cloud
metadata endpoint) and reuse the generic sections of `verify-worker.sh`.

## 9. Supply chain choices

Provider key lifecycle: rotate only with a distro re-import from these scripts, never in place (section 4.1).

Ubuntu 26.04 LTS ships PHP 8.5 only (the archive has no PHP >= 8.4.27), so PHP
8.4 is built from the **official php.net source** (8.4.28; SHA256 from the
php.net release JSON, signature checked against the 8.4 release-manager keys
whose fingerprints php.net lists, fetched from keyserver.ubuntu.com). The
third-party ondrej/php PPA is not used. Composer is the `composer.phar` from
getcomposer.org with its published SHA256 (the Ubuntu composer package would
pull PHP 8.5). The compiler toolchain stays installed; remove it with
`apt-get purge build-essential` if the sandbox no longer needs to rebuild PHP.

## 10. Cleanup and rollback

- After a run: delete the worker run transcript if any (`--no-session-persistence`
  is set, so none is expected: check `~/.claude/projects`), revert the clone,
  delete the run's `stdout.log` on Windows after the secret check.
- Revoke the provider key. To drop only the key: `wsl -d napi-worker -u worker -- rm -f ~/.secrets/anthropic_key`.
- O1 only: `wsl -d napi-worker -u root -- systemctl disable --now nftables` and `apt-get purge nftables`. F1 only: `Remove-NetFirewallRule -DisplayName "NAPI isolated worker: block WSL to host"` (Owner, elevated).
- Remove the sandbox (irreversible for its contents):

```powershell
wsl --terminate napi-worker
wsl --unregister napi-worker          # deletes C:\WSL\napi-worker\ext4.vhdx
Remove-Item C:\WSL -Recurse           # only if empty and created by this task
Remove-Item "$env:UserProfile\.wslconfig"   # only if created by this task
wsl --shutdown
```

Tested on a throwaway distro imported from the same image (import,
terminate, unregister, directory removed). Disabling Virtual Machine Platform
or uninstalling WSL needs an administrator and is not part of this rollback.
