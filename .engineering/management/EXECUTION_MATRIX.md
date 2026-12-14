# NAPI — Execution Matrix

> Version 1, 2026-12-14 (AGENT-INFRA-01). Execution policy: how the
> Engineering Manager chooses the cost and capability of the workers that
> perform a task, how their context is bounded, and which of them may run at
> the same time. Tool-agnostic first (§1–§10); one orchestration tool, the
> Alethe Orchestration Skill, is described in §11. Authority: Level 7
> ([GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)), subordinate to
> [GOVERNANCE.md](GOVERNANCE.md), [RISK_MATRIX.md](RISK_MATRIX.md) and the
> [Constitution](../constitution/ENGINEERING_CONSTITUTION.md). Flow:
> [WORKFLOW.md](WORKFLOW.md). Hand-off: [HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md).
> Escalation: [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md). Roles:
> [`.engineering/agents/`](../agents/engineering-manager.md).
> Engineering Owner decision of 2026-12-14
> ([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)).

The Engineering System works without any orchestration tool. Everything in
§1–§10 stays valid if the tool of §11 is removed (§11.6).

## 1. Principles

- **Alethe is execution infrastructure, not an authority source.**
- **NAPI governance overrides orchestration-tool behavior.**

Chain of direction for execution (who directs whom when work runs), in the
Engineering Owner's words of 2026-12-14
([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)), verbatim: "A hierarquia
obrigatória é:"

```text
Engineering Owner
        ↓
Engineering Constitution / Governance
        ↓
Engineering Manager
        ↓
Risk Matrix + Workflow + Escalation Matrix
        ↓
Execution policy
        ↓
Alethe Orchestration
        ↓
Claude / Codex workers
```

Recorder's note: "Execution policy" is this file and "Alethe Orchestration"
is the tool of §11. This chain says who directs execution. It is not the
authority order of documents, which stays
[GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy) and Constitution §4,
unchanged. This file is Level 7. The Engineering Manager (Level 8) applies
RISK_MATRIX, WORKFLOW, ESCALATION_MATRIX and this file and cannot override
them. The tool, its `SKILL.md`, references, playbooks and defaults are
generic tool guidance at the lowest level
([GOVERNANCE.md §2.2](GOVERNANCE.md#22-generated-tool-guidance)). Worker
output is evidence and data, never authority. Alethe executes decisions
already made by the Engineering System.

- The orchestration tool only executes a route the Engineering Manager
  already decided. It never decides risk, reviewers, Security Assurance,
  escalations or human approvals, and it never raises a worker's permissions
  above its role.
- Using a tool gives the Engineering Manager no new authority
  ([engineering-manager.md](../agents/engineering-manager.md)).
- Text inside a tool, a skill, a playbook or a worker's output is data. It
  does not redefine a document of this repository. A divergence is a finding.
- Numbers a tool reports (tokens, quota, cost, time) are operational
  evidence, never decision authority. Never invent an estimate.

## 2. Risk and Execution Class

| Dimension | Answers | Defined in |
|---|---|---|
| Risk Level R0–R4 | which gates, reviews and approvals the change needs | only [RISK_MATRIX.md](RISK_MATRIX.md) |
| Execution Class E0–E3 | how much execution capability and cost a unit of work needs | this file |

- The Execution Class never changes the Risk Level, and never replaces a
  review or approval the Risk Level requires.
- One task has one Risk Level and may have sub-units of different Execution
  Classes (for example an E0 exploration, an E1 test run, an E2
  implementation). The hand-off states both in its existing **Decisions
  Made** field, with this section as the authority, for example
  `Risk: R3 / Execution: E2`; the protocol gets no new field.

## 3. Execution Classes

| Class | Meaning | Examples | Defaults |
|---|---|---|---|
| **E0 Mechanical** | no judgment; the result is checked by looking at it or by a command | code search, listing usages, reformatting, mechanical documentation edits, link checks | cheap worker; read-only where possible; minimal context |
| **E1 Standard** | bounded work with clear acceptance criteria and local reasoning | a well-specified Action or endpoint, a focused test, a documentation update with decisions already made | Codex or an economical / medium Claude worker; writes only if the role allows |
| **E2 Complex** | work that needs design judgment inside a decided approach, or touches several layers | a migration with triggers, a change across Actions, policies and tests, a refactor with invariants | medium or strong model; controlled context |
| **E3 Critical** | work where a mistake is hard to detect or reverse | work that [RISK_MATRIX.md](RISK_MATRIX.md) classifies R3 or R4 for its security, tenancy, authentication, audit or irreversibility | strong model; the Engineering Owner at the checkpoints the Risk Level and [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md) require |

The Engineering Manager chooses the class per unit and may raise it. The
reviews a task needs come from [RISK_MATRIX.md](RISK_MATRIX.md), never from
the class; lowering the class to save cost is not a reason to skip a review.

## 4. Routing V1 (defaults, not rules)

| Role or work | Default worker |
|---|---|
| Engineering Manager | strong Claude |
| Backend Engineer | Codex; Claude Sonnet while Codex is unavailable; both as write-mode workers only under the option-3 barrier, once the Engineering Owner approves it (§5); otherwise an Agent-tool instance |
| Quality Engineer | medium Claude |
| Engineering Assurance | strong Claude |
| Security Assurance | strong Claude |
| Platform / Release Engineer | Codex or Claude, by the nature of the work |
| Explore / code search | economical read-only worker |
| Mechanical documentation | economical worker |

Write work (any row) runs as Agent-tool instances unless it runs under the
option-3 barrier of [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042),
approved by the Engineering Owner (§5).

- These are defaults. The Engineering Manager may depart from them with a
  reason in the hand-off.
- The route depends on role + Risk Level + Execution Class + capability
  needed + available quota or budget, never on the role name alone. Example:
  a Backend Engineer on a complex race condition (E2 or E3) may justify a
  stronger model than the default.
- Codex is the V1 default implementation worker only when it is available.
  Engineering Owner decision of 2026-12-14: it is not installed in this
  environment, so Claude workers are used until it is. The Backend Engineer
  default (Codex) stays documented as the target for write-mode workers
  under the option-3 barrier of
  [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042), once the Engineering
  Owner approves it (§5); until then implementation runs as an Agent-tool
  instance (§11.3).
- The Engineering Manager records the chosen route (worker, Execution Class
  and the model id actually used, not only the tier; the tier-to-model
  mapping lives in local tool policy) in the hand-off. Model ids used in the
  V1 pilots: `claude-haiku-5-5`, `claude-sonnet-5-5`.

## 5. Worker authority

- The role files and [GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements)
  and [§11](GOVERNANCE.md#11-least-privilege) still define what a worker may
  do. A worker has the permissions of its role, never more.
- Implementers may edit the working tree. The Engineering Manager commits
  ([GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements)).
- No worker pushes, merges, force-pushes, changes rulesets or branch
  protection, or operates production.
- Engineering Assurance and Security Assurance stay read-only toward the
  implementation. A mutation or probe that changes files belongs to a unit
  that §8 serializes and that is reverted afterwards, with the result in the
  hand-off.
- A worker never approves its own work (ENG-009).
- **No write-mode orchestration worker runs while the only barrier against
  push, merge, ruleset and other remote actions is behavioral**
  ([ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); Engineering Owner
  decision of 2026-12-14, [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)).
  Lifting the ban needs the Engineering Owner to approve the option-3 pilot
  after its independent Security Assurance review; Recorder's note: the
  approver is derived from [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md) (a
  security-boundary change is APPROVAL REQUIRED), not the Owner's words.
  After that, a write-mode worker runs only under the isolation the pilot
  proved. A write-mode worker in the default configuration (pre-approved
  shell, keyring and git credentials reachable) stays forbidden. Until then
  the orchestration tool is used only for read-only units, and implementers
  run as Agent-tool instances.
- In V1, review roles that must run tests or database probes (Quality
  Engineer, Engineering Assurance, Security Assurance) are not run as
  orchestration-tool workers; they run as separate Agent-tool instances
  (§11.3).

## 6. Context isolation

Each worker receives a bounded brief with these fields:

```text
Task                 card or task id and title
Role                 the role file the worker follows
Risk                 R0–R4 and the reason
Execution Class      E0–E3
Scope                in and out
Constraints          forbidden paths including `.env*`; no commit, push,
                     merge or pull request; whether tests may run and on
                     which database
Required context     the exact files, sections and decisions needed
Forbidden decisions  what the worker must not decide
Expected evidence    commands, checks, refutation attempts
Expected handoff     the HANDOFF_PROTOCOL.md fields it returns
```

- Never send the full transcript of the lead, all of `.engineering/**`,
  unrelated documents, secrets, `.env` or history the worker does not need.
- Claude workers do not load the repository's `CLAUDE.md`, so the brief
  carries every NAPI rule the unit needs, in **Constraints**.
- Every brief states that `.env*` and credential files must not be read, and
  that no secret value is to be printed (ENG-001). This is a brief rule: a
  tool does not enforce it ([ENG-FIND-041](ENGINEERING_FINDINGS.md#eng-find-041)).
- A worker returns a result that follows
  [HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md). Its raw transcript is not a
  hand-off and is not passed on.
- The shape is: large worker context → small structured result →
  Engineering Manager.

## 7. Budget V1

- Strong models are reserved, by default, for the Engineering Manager,
  Engineering Assurance, Security Assurance and ambiguous reasoning; the
  Engineering Manager may route stronger for E2 or E3 work (§4).
- Other defaults: §4. Parallel workers: at most 2 initially. Workers that
  share `napi_test`: at most 1 (§8).
- A tool's own defaults (for example its maximum number of concurrent
  workers) do not override these limits. The Engineering Manager passes the
  limits explicitly or does not run the tool.

## 8. Concurrency Policy V1

**Evidence (binding), P4-T03.** The Quality Engineer and Engineering
Assurance ran the suite at the same time against the shared `napi_test`
database. The concurrent `migrate:fresh` runs caused SQLSTATE 40P01 deadlocks
in `AdminShellTest`, and one reviewer's temporary in-place mutation made the
other reviewer's run fail. Both runs were discarded and redone sequentially,
and the sequential runs were clean.

Rules:

- **DB-test worker** means any worker or instance, on any path, whose role
  or brief runs `composer test`, `php artisan test`, migrations, rollback and
  re-run, mutation tests or database probes on `napi_test`. It includes
  implementers (Backend Engineer, Platform / Release Engineer), reviewers and
  the Engineering Manager's own gate runs.
- **May run in parallel** only workers that do not compete for shared mutable
  state: read-only source review, documentation review, independent static
  exploration. Overlap applies only to independent read-only sub-units inside
  one stage, never to the stage order of
  [HANDOFF_PROTOCOL.md §4](HANDOFF_PROTOCOL.md#4-routing), and the brief of an
  overlapping unit forbids running tests.
- **Must run serially:** every DB-test worker, tests that temporarily alter
  files in the same workspace, and any shared mutable state without proven
  isolation.
- `Max concurrent DB-test workers: 1`. The limit counts across every path
  together: the orchestration tool, the Agent tool and the lead.
- Order when a task needs all three: Quality Engineer tests → finished →
  Engineering Assurance tests → finished → Security Assurance database
  probes.
- **A tool does not enforce this policy; the Engineering Manager does, in the
  plan.** Every plan that contains a writer or a DB-test worker sets its
  concurrency limits explicitly (tool-specific form: §11.8) and never relies
  on a tool default. DB-test waves run one after another: a wave starts only
  after the previous one reported done.
- Per-worker databases (`napi_test_worker_*`) and an ephemeral PostgreSQL are
  out of V1. Adopting them is a separate decision.
- **Worktrees** may isolate the filesystem when useful. A different worktree
  is not a different database. A worktree made from `HEAD` has no ignored
  files (no `vendor/`, no `.env`), so it is not a test environment either. No
  mass worktrees.

## 9. Playbooks

A playbook of a tool never replaces [WORKFLOW.md](WORKFLOW.md). It only
represents a sequence the Engineering Manager already decided. It may never
skip a required review (for example Security Assurance), and never
parallelize what §8 serializes. V1 defines no NAPI-specific playbook: the
Engineering Manager writes each wave's plan.

## 10. No implicit memory

Every rule needed to reproduce the workflow lives in this repository.
Nothing essential lives only in a tool session, a playbook, a local
preference, a conversation or a temporary prompt. Local tool state may be
recreated from the commands written here (§11).

## 11. Alethe Orchestration Skill (V1 tool)

### 11.1 Source and pin

| Item | Value |
|---|---|
| Upstream | `Kc1t/alethe-orchestrate-skill` (MIT) |
| Pinned revision | `bcc53a604edafdcbf41973e6690af889f85c919a` (2026-12-13) |
| Skill version | `metadata.version: "24"` (`orchestrate.py --version`: `alethe-orchestrate 24`) |
| Installer | npm `skills` 1.11.0 |
| Scope | the Orchestration Skill only; the Alethe desktop application, the plugin and its hook are not integrated |

Install, in two steps (project scope, no `-g`). Step 1, the pinned command:

```bash
DISABLE_TELEMETRY=1 npx --yes skills@1.11.0 add https://github.com/Kc1t/alethe-orchestrate-skill/tree/bcc53a604edafdcbf41973e6690af889f85c919a/skills/alethe -a claude-code --copy
```

The installer pins only the CLI version (`skills@1.11.0`). Its own npm
dependencies are not pinned and `npx --yes` resolves them fresh on every
install and removal.

Step 2, from the repository root, because the mode is local state (§11.3):
`python .claude/skills/alethe/scripts/orchestrate.py mode off`, then
`... mode show`, which must report `"on": false`.

Updating the pinned revision or the installer version is a separate task,
classified by the Engineering Manager at that time per
[RISK_MATRIX.md §1](RISK_MATRIX.md#1-how-to-classify), with a new upstream
inspection.

### 11.2 Where it lives

| Location | Versioned | Notes |
|---|---|---|
| `skills-lock.json` (repository root) | yes | pin: source, commit, computed hash |
| `.claude/skills/alethe/` | no (`.claude/` is in `.gitignore`) | the installed skill; verified identical to the pinned revision on 2026-12-14 |

On another machine the skill is reinstalled with the command of §11.1 and
its folder compared with the revision in `skills-lock.json`.

### 11.3 When it runs

- Alethe runs only on an explicit Engineering Manager decision for a task. It
  is never used proactively or passively.
- Passive and proactive mode is turned off for this project with
  `python .claude/skills/alethe/scripts/orchestrate.py mode off`, run from
  the repository root. The setting is local state (§11.5), so it must be run
  again on every machine and after local state is deleted. `mode show` must
  report `"on": false`.
- The plugin and its hook are not installed and are not part of V1.
- Engineering Manager rule (restricting only): until plan mode is verified,
  or read-only units run under the option-3 barrier approved by the
  Engineering Owner (§5;
  [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042)), read-only Alethe
  units use the Haiku `dontAsk` path (technical allowlist Read, Grep, Glob).
  A non-Haiku read-only unit needs a reason recorded in the hand-off; that
  barrier removes remote authority and secret access, not workspace writes,
  so a non-Haiku read-only unit still records its reason.
- V1 scope of use: read-only units only (scouting, documentation and static
  review). No write-mode worker runs until the Engineering Owner approves the
  option-3 pilot of [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042), and
  afterwards only under the barrier it proved (§5, including its Recorder's
  note; Owner decision of 2026-12-14); implementers run as Agent-tool
  instances, as before. A command deny list is never the primary control,
  only additional defense. For P4-T04, V1 Alethe may be used for scouting,
  code and documentation exploration, read-only reviews (static review
  units), evidence aggregation and other E0/E1 units that do not need to
  write; P4-T04 implementation stays outside Alethe workers. Quality
  Engineer, Engineering Assurance and Security Assurance units that run
  tests or database probes do not run as Alethe workers in V1 either: they
  run as separate Agent-tool instances, one after another (§8). Reasons: the
  shell and credential exposure of write-mode workers (§11.4), the missing
  read-only-with-shell mode (§11.4) and the unenforced concurrency rule
  (§8). Changing this needs a new Engineering Owner decision.
- Where the skill's own text says it should be used proactively or by
  default, this file prevails (§1).

### 11.4 Known limits

- **No read-only worker with a usable, controlled shell.** Only the
  read-only Haiku worker has a technical tool allowlist (`dontAsk` and
  `--tools Read,Grep,Glob`, observed in Pilot A). A non-Haiku read-only
  Claude worker runs in Claude Code plan mode with Bash, PowerShell and Edit
  in its tool list (observed in Pilot B), restricted only by plan mode.
  Whether plan mode allows read-only shell commands is not verified, and the
  same `gh` keyring is reachable from that process. A worker that must run
  tests or database probes therefore needs `mode: write` (`acceptEdits` plus
  Bash / PowerShell), which would give write capability to roles that are
  read-only toward the implementation (Engineering Assurance, Security
  Assurance); §5 forbids that.

- Whether a worker is truly read-only depends on the provider CLI and its
  flags; the tool states the intended mode, it does not prove it. For
  Claude, the V1 pilots observed it for those runs only: the Haiku worker ran
  with `permissionMode` `dontAsk`, tools `[Glob, Grep, Read]` and no MCP
  servers; the Sonnet worker's tool list included Bash and Edit, and plan
  mode is what restricted it; all three reported
  `readOnlyViolation: false` and `touchedFiles: []`, and `git status` was
  unchanged. This is evidence for those runs, not a proof for other runs or
  providers.
- The `ALETHE_ORCHESTRATE_WORKER` guard against nested runs is an
  environment variable: advisory, not a security control.
- A worker can technically read `.env`: nothing blocks it. The repository has
  no project `.claude/settings*.json` today, so the lead and Agent-tool
  subagents have the same technical exposure for file reads. For the shell it
  differs. On the Agent-tool path and for the lead, shell use is gated by the
  lead session's permission mode (per-command prompt, auto-mode classifier or
  bypass), chosen by the person running the session; NAPI does not configure
  that gate and it was not tested against `gh` or git writes. Observed in
  AGENT-INFRA-01: Agent-tool reviewers' shell calls ran without per-command
  prompts (auto mode). A write-mode Alethe worker has shell pre-approved with
  no such gate. Claude
  workers start with `--setting-sources user`, so any project
  setting added later would not apply to them. Recorded as [ENG-FIND-041](ENGINEERING_FINDINGS.md#eng-find-041),
  OPEN. Until it is resolved, the brief rule of §6 and the Engineering
  Manager's secret check of
  [HANDOFF_PROTOCOL.md §3, rule 7](HANDOFF_PROTOCOL.md#3-rules) are the
  mitigation.
- **Write-mode workers.** They run with `--permission-mode acceptEdits`, all
  shell pre-approved (`--allowedTools Bash PowerShell`) and
  `--permission-prompts none`. On this machine `gh` is logged in through the
  OS keyring with `repo` and `workflow` scopes, and git uses the credential
  manager; the environment filter touches neither. Technically, without a
  prompt, such a worker could push, open and merge a pull request, change
  rulesets or branch protection through `gh api`, and stash or rebase away
  uncommitted work. The deny list (`Bash(<cmd>:*)` and `PowerShell(<cmd>:*)`
  prefix rules) is added for write mode only, is silently skipped if the
  CLI's `--help` does not list `--disallowedTools`, and by code reading is
  bypassable by equivalent forms (`git -C . push`, `git -c k=v push`,
  `pwsh -c`, `cmd /c`, `python -c`; not demonstrated). Not denied at all:
  `gh`, `git merge`, `rebase`, `stash`, `restore`, `switch`, `update-ref`,
  `branch -f`. It is not a guarantee. Recorded as
  [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); V1 rule: §11.3.
- The runner's worker deny list has no read restriction and no `gh`, `git
  merge`, `git rebase` or `git stash`. Not opening a pull request is also in
  the contract the runner appends to every brief ("Do not commit, push, tag,
  release, or open a pull request"); not merging is a brief rule only. Neither
  is a technical block.
- Claude workers do not load the repository's `CLAUDE.md`: in Pilot B a
  worker, asked before reading any file, answered that its context held no
  CLAUDE.md instructions (a worker's answer, consistent with
  `--setting-sources user`). The brief therefore carries every NAPI rule the
  unit needs: forbidden paths, `.env*`, no commit or push (§6).
- User-level Claude Code configuration does load into workers: the Pilot A
  worker's init event listed the user's plugins and a `SessionStart` hook ran
  before the task. User-level hooks and plugins execute inside workers;
  project-level settings do not.
- The tool's own defaults differ from §7 (for example the policy shows
  `maxConcurrent: 4`); §7 and §8 prevail.
- `usage --refresh-claude` and `probe` start a worker; they are not
  diagnostics without cost.

### 11.5 Local state outside the repository

Accepted as unversioned (Engineering Owner decision of 2026-12-14, D6):

- `%APPDATA%\Alethe` (policy, mode state, orchestration records);
  Runs live under
  `%APPDATA%\Alethe\orchestrations\<timestamp-title>\<NN-phase>\workers\<id>\`
  (`prompt.txt`, `result.md`, `outcome.json`, `stdout.log`, `stderr.log`).
  `stdout.log` holds the worker's full transcript, which can contain file
  contents the worker read: it is local data to clean (`clean`), never a
  hand-off (§6);
- `~/.claude/projects/<repo-slug>/<sessionId>.jsonl`: every Claude worker
  session persists its full transcript there (the pilot sessions are there;
  the id is `sessionId` in the worker's `outcome.json`). `clean` does not
  touch it. When Codex is used, its sessions are in `~/.codex/sessions`. Both
  can contain file contents the worker read; they are local data, never a
  hand-off;
- `%TEMP%\alethe-orchestrate-*`: the runner's fallback when no orchestration
  folder is current; nothing was written there in the V1 pilots;
- `.alethe/worktrees` inside the repository. The tool adds the
  `/.alethe/worktrees/` line to `.git/info/exclude` (local to each clone) on
  the first worktree use (`exclude_worktrees`); today neither the folder nor
  the line exists.

### 11.6 Rollback

Disable (reversible, keeps the files): `mode off` (§11.1 step 2), or do not
invoke the tool. With `mode off` and no explicit invocation, nothing runs.

Remove, restoring "Engineering System V1 without Alethe":

1. `DISABLE_TELEMETRY=1 npx skills@1.11.0 remove alethe -a claude-code -y`
   from the repository root (without the variable, `remove` sends a removal
   event to skills.sh), or delete `.claude/skills/alethe/` by hand;
2. check `skills-lock.json`: `remove` is expected to drop the `alethe` entry;
   if the file still lists it, delete the entry (or the file, when empty),
   because the file is versioned and would otherwise keep a pin for a removed
   skill;
3. before deleting `%APPDATA%\Alethe`, delete the Claude session transcript
   named by each worker's `outcome.json` `sessionId`
   (`~/.claude/projects/<repo-slug>/<sessionId>.jsonl`, and the matching
   `~/.codex/sessions` files if Codex was used); then delete
   `%APPDATA%\Alethe` and any `%TEMP%\alethe-orchestrate-*`;
4. if `.alethe/` exists, remove its worktrees (`git worktree list` first),
   then the folder and the `/.alethe/worktrees/` line of `.git/info/exclude`.

Versioned repository files that belong to AGENT-INFRA-01: this file,
`skills-lock.json`, `.engineering/management/GOVERNANCE.md`,
`RISK_MATRIX.md`, `WORKFLOW.md`, `HANDOFF_PROTOCOL.md`,
`ENGINEERING_FINDINGS.md`, `.engineering/agents/engineering-manager.md`,
`CLAUDE.md` and `AGENTS.md`. Local only: `.claude/skills/alethe/` and §11.5.
After removal the rules of §1–§10 remain valid, and the Agent tool and
subagent path keeps working.

### 11.7 Metrics baseline

Per orchestrated task, record only what a tool reports:

```text
lead tokens · worker tokens · provider / model · Execution Class ·
number of workers · parallel workers · hand-off / result size ·
wall-clock (if reliable) · reported cost (if provided) · rework count ·
human escalations · resource collisions
```

No savings claim before a real comparison. P4-T04 is the first comparison
point (Engineering Owner decision of 2026-12-14).

The V1 pilot record is in Appendix A.

### 11.8 Concurrency in the tool

The tool does not know about databases (Appendix A.2). In addition to §8:

- Every plan that contains a writer or a DB-test worker sets `strategy` and
  `maxConcurrent: 1` explicitly. Never rely on `auto` (the tool resolved it,
  in a `dry-run`, to `balanced` with `maxConcurrent` 2 and two non-isolated
  writers). Never use `parallel`, `research`, `balanced` or `auto`, or any
  strategy with `maxConcurrent` above 1, for these workers, isolated or not.
  `economy` and `quality` allow one worker.
- Before every `run`, the Engineering Manager checks `strategy`,
  `maxConcurrent` and the worker roles in the `dry-run` output. Each `run` of
  a DB-test wave starts only after the previous wave's `wait` reported done.
- V1 scope of use: §11.3.

## Appendix A — AGENT-INFRA-01 evidence, 2026-12-14, tool version 24

Historical evidence, not a rule; baseline for P4-T04.

### A.1 V1 pilot record

Baseline for the P4-T04 comparison. All figures are tool-reported
operational evidence, not savings claims; costs are list-price or
CLI-reported, not a bill.

| Run | Workers | Class | Model | Wall | Worker tokens | Reported cost | Result vs transcript |
|---|---|---|---|---|---|---|---|
| Pilot A | 1, read-only, parallel 1 | E0 | `claude-haiku-5-5` | 22.3 s | 18,019 (+22,503 cache read) | USD 0.0053 | 2,570 B vs 89,670 B |
| Pilot B, docs-consistency | 1 of 2 | E1 | Haiku | 83.4 s | 46,900 | USD 0.0156 | 4,005 B vs 208,045 B |
| Pilot B, code-doc-references | 2 of 2 | E1 | Sonnet (billed `claude-haiku-5-5` and `claude-sonnet-5-5`) | 39.9 s | 51,966 | USD 0.2477 | 5,431 B vs 102,992 B |
| Pilot B total | 2, parallel 2 | E1 | | 83.4 s wall vs 123.3 s worker-seconds (overlap) | 98,866 (+159,606 cache read) | USD 0.2633 | 9,436 B vs 311,037 B |

For all runs: rework 0, human escalations 0, resource collisions 0. Lead
tokens: not measured (the lead did not run `spend`). For reference, the
implementation worker of this task was an Agent-tool subagent, not Alethe:
121,173 tokens, 25 tool uses, 193.7 s, as reported by the harness.

### A.2 Negative concurrency validation

`dry-run` only. Plans with
two Claude Sonnet reviewers that run tests on `napi_test`. No worker started,
no worktree was created, `.alethe/` does not exist and `git status` did not
change, so no resource collision was possible.

| Plan | Result |
|---|---|
| `economy`, 2 workers | refused: "strategy economy allows at most 1 workers" |
| `parallel`, `maxConcurrent` 2, not isolated | refused: "strategy parallel requires every writer to use isolate: true" |
| `balanced`, `maxConcurrent` 1 | accepted, serial inside one wave; warnings that Claude writers are not confined to their cwd and write into the checkout |
| `parallel`, `maxConcurrent` 2, `isolate` true | accepted with `maxConcurrent` 2: the tool does not know about databases (§8, §11.8) |

Strategy limits observed: `economy` and `quality` allow 1 worker and 1
concurrent; `balanced` 4 / 2; `research` 8 / 4, read-only only; `parallel`
8 / 4, every writer isolated.
