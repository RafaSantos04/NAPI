# Report — Engineering Governance Consolidation

> 2026-12-06 · branch `main`, base commit `9217d85` · Engineering System work
> only. This report is history, not authority
> ([GOVERNANCE.md §1](../management/GOVERNANCE.md#1-one-engineering-system-several-agent-adapters)).
> It follows the bootstrap audit of the same day.

## 1. Scope

Goal: consolidate the Engineering System before any specialized agent is
created. One Engineering System with several agent adapters: `CLAUDE.md` and
`AGENTS.md` route to `.engineering/`; `docs/` keeps explaining the product
and its decisions.

**Allowed:** `.engineering/**`, `CLAUDE.md`, `AGENTS.md`, `.gitignore`.

**Not touched:** `app/`, `bootstrap/`, `config/`, `database/`, `resources/`,
`routes/`, `tests/`, `docs/`, `Dockerfile`, `compose.yaml`, `composer.json`,
`package.json`, migrations, ADRs, Git history.

**Not created:** agent roles in `.engineering/agents/`, CI, and fixes for any
finding.

## 2. Process

1. **Read**, in this order: the Constitution, the bootstrap Governance,
   ENGINEERING_FINDINGS, `CLAUDE.md` and `AGENTS.md`. Then QUALITY_GATES,
   SECURITY_BASELINE, the architecture maps, the ADR README,
   `docs/architecture/project-structure.md` and `docs/README.md`.
2. **State of `.gitignore`.** Commit `9217d85` added `.engineering/` to
   `.gitignore`. The working tree already held the change that removes that
   rule, and no other rule was touched. No further edit was needed.
3. **Gaps found before writing:**
   - `AGENTS.md` lacked the Engineering Gate, the generalization rule and the
     Security Lab rules, which existed only in `CLAUDE.md`. Different agents
     received different rules.
   - `CLAUDE.md` said "Fonte da verdade: `docs/`". `docs/README.md` says "O
     código é a fonte da verdade". The Constitution puts itself above both.
   - Both entrypoints are git-ignored.
   - Constitution §4 has nine levels; the approved hierarchy has ten.
4. **Wrote the Governance** (version 1) as the single home of:
   - the authority order;
   - the Engineering Owner role;
   - the Engineering Gate;
   - the change rules;
   - the assurance functions;
   - the working agreements and the dated decision log.
5. **Created** RISK_MATRIX, ESCALATION_MATRIX and WORKFLOW as organizational
   frameworks with no agent prompts.
6. **Rewrote the entrypoints.** The text above the generated
   `<laravel-boost-guidelines>` block is identical in both files except a
   two-line adapter note. The Boost block was preserved byte for byte.
   `vendor/laravel/boost/src/Install/GuidelineWriter.php` confirms that
   `boost:install` replaces only that block.
7. **Repointed the maps.** References to `CLAUDE.md` as a source in the
   architecture maps, QUALITY_GATES and SECURITY_BASELINE now point to the
   Governance.
8. **Updated the findings:**
   - every finding has a Status;
   - seven findings are resolved, each with Resolution, Evidence and Date;
   - three findings were added;
   - nothing was deleted.
9. **Consistency and duplication review** (§9, §10). It found one gap: who
   performs the ENG-009 independent check at R0 and R1 while no roles exist.
   RISK_MATRIX §4 and WORKFLOW §7 now answer it.
10. **Validation** (§11).

## 3. Files changed

| File | Change |
|---|---|
| `CLAUDE.md` | Rewritten above the Boost block as the Engineering System entrypoint. The old Portuguese project rules moved to GOVERNANCE.md. Git-ignored (ENG-FIND-027) |
| `AGENTS.md` | Same text as `CLAUDE.md` except the adapter note. Git-ignored (ENG-FIND-027) |
| `.gitignore` | No edit in this run. The pending removal of the `.engineering/` rule is kept (3 deleted lines against `HEAD`) |
| `.engineering/management/GOVERNANCE.md` | Rewritten as version 1 (372 lines) |
| `.engineering/management/RISK_MATRIX.md` | **New**: R0–R4 |
| `.engineering/management/ESCALATION_MATRIX.md` | **New**: AUTO-RESOLVE, INFORM, APPROVAL REQUIRED, report format |
| `.engineering/management/WORKFLOW.md` | **New**: stages, hand-offs, failure loops, states |
| `.engineering/management/ENGINEERING_FINDINGS.md` | Status for all; 7 resolved; ENG-FIND-027 to 029 added; one broken anchor fixed |
| `.engineering/management/QUALITY_GATES.md` | Evidence-not-enforcement rule; Engineering and Security Assurance rows; coverage decision |
| `.engineering/management/SECURITY_BASELINE.md` | Level 4 note; ENG-FIND-017 marked as priority; history-rewrite criteria; rule 8 |
| `.engineering/architecture/ARCHITECTURE.md` | Level 6 note; `CLAUDE.md` references repointed |
| `.engineering/architecture/AUTHORIZATION.md`, `DOMAIN_MODEL.md` | `CLAUDE.md` references repointed |
| `.engineering/architecture/DATABASE.md` | Migration immutability rule; release-step direction |
| `.engineering/reports/2026-12-06-governance-consolidation.md` | **New**: this report |

The Constitution was not modified.

## 4. Engineering hierarchy

| Level | Source |
|---|---|
| 1 | Explicit human decision (Engineering Owner) |
| 2 | Engineering Constitution |
| 3 | Accepted ADRs (*Proposed* only for decisions marked as confirmed) |
| 4 | Security policies: `docs/security/*`, SECURITY_BASELINE |
| 5 | Product and domain documentation: `docs/**` |
| 6 | Engineering architecture maps: `.engineering/architecture/*` |
| 7 | Management and governance: `.engineering/management/*` |
| 8 | Agent role instructions: `.engineering/agents/*` (none yet) |
| 9 | Task instructions |
| 10 | Agent implementation preference, including the generated Boost guidance |

- Code and tests are evidence of implemented behavior, not authority. A
  divergence from an accepted decision is a finding.
- The order of Constitution §4 is preserved. Its level 5 is split into the
  table's Levels 5 and 6 (ENG-FIND-028).

## 5. CLAUDE.md / AGENTS.md parity

- **Same text.** `diff CLAUDE.md AGENTS.md` shows four lines: the two-line
  adapter note in each file. Everything else, including the Boost block, is
  identical.
- **No rule of their own.** Each statement in the entrypoints links to its
  source in `.engineering/` or names an ADR. The former project rules of
  `CLAUDE.md` now live in GOVERNANCE.md:
  - Engineering Gate, generalization and the Security Lab question: §5;
  - comments and documentation overrides of the Boost guidance: §2.2;
  - authorization shortcuts: §12;
  - quality commands: §8.
- **Same reading order** in both:
  1. Constitution;
  2. Governance;
  3. the task's documentation;
  4. related ADRs;
  5. architecture maps;
  6. domain documentation;
  7. quality and security documents as needed.
- **Generated tool guidance** has the lowest authority. Its known conflicts
  are listed with the rule that wins (GOVERNANCE §2.2).

## 6. Governance decisions formalized

| Decision (Engineering Owner, 2026-12-06) | Where |
|---|---|
| `.engineering/` is versioned and stays at the root, separate from `docs/` | GOVERNANCE §1, §13 |
| The ten-level hierarchy; entrypoints are adapters | GOVERNANCE §2 |
| Code and tests are evidence, not automatic authority; existing labels kept; UNKNOWN never becomes a rule | GOVERNANCE §3 |
| The Engineering Owner role: what it decides and what it need not approve | GOVERNANCE §4 |
| Engineering Gate (five questions plus the Security Lab question) and abstraction only after concrete evidence | GOVERNANCE §5 |
| Merged or shared migrations are immutable | GOVERNANCE §6.1, DATABASE §10 |
| ADR amendment policy | GOVERNANCE §6.2 |
| JUDGE (legacy name) becomes Engineering Assurance; Security Assurance is a separate gate; four verdicts; self-review never counts | GOVERNANCE §7 |
| The three gates are REQUIRED, not ENFORCED; an agent's report is evidence, not enforcement | GOVERNANCE §8, QUALITY_GATES |
| Coverage percentage is not a blocking gate | GOVERNANCE §8 |
| Direction only: production migrations move to an explicit release step; `db:seed --force` to be re-evaluated | GOVERNANCE §13, ENG-FIND-002 |
| History is rewritten only with evidence of exposure, reuse or validity | GOVERNANCE §13, ENG-FIND-016 |
| ENG-FIND-017 is priority security hardening | GOVERNANCE §13, SECURITY_BASELINE |
| R0–R4, the three escalation classes, the workflow, failure loops, veto power | RISK_MATRIX, ESCALATION_MATRIX, WORKFLOW |

The commit agreement written in GOVERNANCE §10 comes from the Engineering
Owner's standing instruction to AI assistants: agents do not commit, and they
hand over grouped commands. Correct the wording there if it differs from your
intent.

## 7. Findings resolved

| Finding | Resolution |
|---|---|
| ENG-FIND-003 | Migration immutability rule (GOVERNANCE §6.1) |
| ENG-FIND-013 | `.engineering/` is no longer ignored. The entrypoint part continues as ENG-FIND-027 |
| ENG-FIND-014 | Engineering Assurance defined (GOVERNANCE §7) |
| ENG-FIND-015 | Coverage is not a blocking gate, by decision |
| ENG-FIND-020 | One written hierarchy; entrypoints aligned; working agreements written |
| ENG-FIND-024 | Engineering Gate formalized tool-agnostically |
| ENG-FIND-026 | ADR amendment policy formalized; past amendments kept as history |

**New findings:**

| Finding | Issue | Needs Owner decision |
|---|---|---|
| ENG-FIND-027 | Entrypoints are git-ignored | YES |
| ENG-FIND-028 | Constitution §4 text has nine levels | YES (amendment) |
| ENG-FIND-029 | Passages in `docs/` to align with the Governance | NO (R1 documentation task) |

## 8. Findings still blocking autonomy

| Finding | Why it blocks |
|---|---|
| **ENG-FIND-001** | No CI. Every gate is run by hand, so "before merge" depends on the Engineering Owner |
| **ENG-FIND-002** | Production runs `migrate --force` and `db:seed --force` at container start. A merged migration reaches production at the next restart. Direction decided, nothing implemented |
| ENG-FIND-027 | A fresh clone has no entrypoint routing agents to the Constitution |
| ENG-FIND-016 | Credential confirmations pending |
| ENG-FIND-017 | Existence oracle in 404 bodies; open security hardening |
| ENG-FIND-018 | No API versioning policy: R4 "breaking contract" has no written threshold |
| ENG-FIND-022 | Testing strategy has no binding record |
| ENG-FIND-023 | Production topology has no binding record |
| — | Assurance functions exist only as definitions; no agent performs them yet |

## 9. Consistency review

Compared: `CLAUDE.md`, `AGENTS.md`, ENGINEERING_CONSTITUTION, GOVERNANCE,
QUALITY_GATES, SECURITY_BASELINE and ARCHITECTURE.

| Check | Result |
|---|---|
| Authority order | Same in Governance and both entrypoints. Compatible with Constitution §4; only the text differs (ENG-FIND-028) |
| Quality gates | REQUIRED everywhere; no document calls them ENFORCED; coverage non-blocking in both Governance and QUALITY_GATES |
| Security | SECURITY_BASELINE rule 8, RISK_MATRIX R3 and GOVERNANCE §7.2 name the same triggers for Security Assurance |
| ENG-009 | **Gap found and fixed:** R0 and R1 had no named independent check while roles are missing. It is now the Engineering Owner's integration step (RISK_MATRIX §4, WORKFLOW §7) |
| ARCHITECTURE | Says it maps and does not replace ADRs, matching Level 6 |
| `CLAUDE.md` as a source | No `.engineering/` document cites it as a source any more |
| Boost guidance | Conflicts listed with the winning rule (GOVERNANCE §2.2) |

> Could two different engineering agents read `CLAUDE.md` and `AGENTS.md`
> respectively and arrive at materially different governance or architecture
> decisions?

**NO.** The two files are textually identical apart from the adapter note,
link to the same documents, and hold no rule of their own.

Residual caveat, outside the repository: each tool may also load private
context, such as Claude's user memory or `CLAUDE.local.md`. Governance treats
that context as Level 10 at most.

## 10. Duplication review

- The entrypoints summarize the guardrails in one line each, with a link to
  the source; the full text stays in GOVERNANCE §12 and the ADRs.
- The Engineering Gate exists in GOVERNANCE §5 and, historically, in
  `docs/architecture/project-structure.md`. That doc page is older and has
  fewer questions; aligning it is ENG-FIND-029, and `docs/` was out of scope.
- Entrypoint size: 106 lines above the Boost block, which is itself 160
  lines of generated content.

## 11. Validation

```text
git check-ignore .engineering/constitution/ENGINEERING_CONSTITUTION.md
  → no output, exit 1 (not ignored)

git status --short
  M .gitignore
  ?? .engineering/

git diff --check
  → no output, exit 0 (untracked files scanned for trailing whitespace: none)

git status --short -- app bootstrap config database resources routes tests \
  Dockerfile compose.yaml composer.json package.json docker docs
  → no output (no product code changed)

link check (relative links and anchors in CLAUDE.md, AGENTS.md, .engineering/**)
  → 0 broken after fixes
```

**Files that become versionable** (from `git status --untracked-files=all`):

- **architecture:** `API_CONTRACT.md`, `ARCHITECTURE.md`,
  `ASYNC_PROCESSING.md`, `AUTHENTICATION.md`, `AUTHORIZATION.md`,
  `DATABASE.md`, `DOMAIN_MODEL.md`, `TENANCY.md`;
- **constitution:** `ENGINEERING_CONSTITUTION.md`;
- **management:** `ENGINEERING_FINDINGS.md`, `ESCALATION_MATRIX.md`,
  `GOVERNANCE.md`, `QUALITY_GATES.md`, `RISK_MATRIX.md`,
  `SECURITY_BASELINE.md`, `WORKFLOW.md`;
- **reports:** `2026-12-06-governance-consolidation.md`.

All are under `.engineering/`. `.engineering/agents/` is empty, and Git does
not track empty folders, so it appears in history only when the first role
file is added.

**Tests:** `composer test`, `composer lint` and `composer analyse` were not
run. No file read at runtime changed. The last measured baseline is from the
bootstrap audit of the same day: lint and analyse passed, and 973 tests
passed with 4,851 assertions.

## 12. Agent readiness

| Area | Bootstrap | Now | Evidence |
|---|---|---|---|
| Architecture Documentation | HIGH | **HIGH** | Unchanged content. The maps now have a defined rank (Level 6) and a rule for conflicts with ADRs |
| Security Documentation | HIGH | **HIGH** | Unchanged controls. Security Assurance triggers are defined. ENG-FIND-017 is still open |
| Testing Maturity | HIGH (with caveat) | **HIGH (with caveat)** | Same 973 behavioral tests. Still no CI; coverage unmeasured by decision |
| Agent Readiness | MEDIUM | **MEDIUM** | The governance blockers named by the bootstrap (013, 014, 020, 026) are resolved. Not raised, because the system is not yet committed, the entrypoints are absent from clones (027), and no workflow has been exercised by a real task |
| Autonomous Development Readiness | LOW | **LOW** | No CI (001), migrations at container start (002), assurance not yet performed by anyone but the implementer's session |

Agent Readiness can move to HIGH when the Engineering Owner commits
`.engineering/`, decides ENG-FIND-027, and the first agent roles run one task
through the workflow with an independent assurance verdict.

## 13. Next recommended step

Governance, Risk Matrix, Escalation Matrix and Workflow are coherent with
each other and with the Constitution (§9), so the next step is the **formal
creation of the agent roles** in `.engineering/agents/`. Before that:

1. The Engineering Owner commits `.gitignore` and `.engineering/`.
2. Decide ENG-FIND-027, so the entrypoints reach every clone.

In parallel, and independent of the roles: CI for the three gates
(ENG-FIND-001). It is the main condition for raising Autonomous Development
Readiness.

## 14. Addendum — entrypoints versioned (same day)

After this report, the Engineering Owner decided to version `CLAUDE.md` and
`AGENTS.md` as well. This addendum supersedes the items about ENG-FIND-027
in §3, §7, §8, §12 and §13; the text above is kept as written.

- **`.gitignore`:** removed only the lines `CLAUDE.md` and `AGENTS.md`.
  `CLAUDE.local.md`, `*.claude.md`, `.claude/`, `.agents/`, `/.ai/`,
  `/boost.json` and `/.mcp.json` remain ignored (`git check-ignore -v`).
- **Secret scan:** both files scanned for passwords, keys, tokens, private
  keys and e-mail addresses; no match (ENG-001).
- **Result:** `git status` lists `CLAUDE.md` and `AGENTS.md` as untracked,
  ready to be committed. ENG-FIND-027 is **RESOLVED**.
- **Readiness:** Agent Readiness stays **MEDIUM**. Raising it to HIGH still
  needs the commit of these files and one real task run through the
  workflow with an independent assurance verdict.
- **Next step:** unchanged: commit, then create the agent roles. ENG-FIND-027
  is no longer a precondition.
