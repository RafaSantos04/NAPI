# NAPI — Engineering Governance

> Version 1, 2026-12-06. Consolidates the bootstrap baseline of the same date
> and records the Engineering Owner's decisions of that day (§13). Updated
> the same day for the Constitution amendment of §4 and Agent System V1, and
> for the Owner decisions on *Proposed* ADRs, partial implementation and
> P4-T03 (§2.3, §6.5, §13; ENG-FIND-030, ENG-FIND-031). Updated on
> 2026-12-07 for the R4 proposal review route (§13; ENG-FIND-032).
> Updated the same day for PLATFORM-01, the CI of the quality gates and the
> integration model (§8, §10, §13, §14; ADR-0016, ENG-FIND-001).
> Updated on 2026-12-09: `Quality gates` is a required check of `main`
> (§8, §13, §14; ENG-FIND-001 and ENG-FIND-036 resolved). Updated the same
> day for the commit authorization of 2026-12-07 (§10, §13; GOV-01).
> Updated on 2026-12-10 for two Engineering Owner decisions (§13;
> ENG-FIND-037, GOV-03). Updated on 2026-12-14 for the Engineering Owner
> decisions on AGENT-INFRA-01 (§2, §13; EXECUTION_MATRIX.md, ENG-FIND-041;
> ENG-FIND-042 recorded by Security Assurance and decided by the Engineering
> Owner the same day: option 1 with a pilot of option 3; it stays OPEN). Updated on
> 2026-12-15 for the Engineering Owner's approval of the P4-T04 approach
> (§13; ENG-FIND-043 recorded). Updated on 2026-12-15 for the Engineering
> Owner's decisions on AGENT-INFRA-01B, Execution Advisory V1.1 (§1, §2,
> §2.2, §13; EXECUTION_MATRIX.md, engineering-specialist.md).
> Authority: Level 7 (§2), subordinate to the
> [Constitution](../constitution/ENGINEERING_CONSTITUTION.md). The decisions
> in §13 are explicit human decisions (Level 1); this file is only where they
> are written down. Where this file and the Constitution differ, the
> Constitution wins.

## 1. One Engineering System, several agent adapters

| Location | Answers | Authority |
|---|---|---|
| `docs/` | **What NAPI is and why** decisions were taken: product, requirements, roadmap, phases, ADRs, API, schema, security, findings, history | Levels 3–5 |
| `.engineering/` | **How engineering work is performed** in this repository: Constitution, governance, risk, escalation, workflow, quality gates, security baseline, confirmed architecture maps, handoff protocol, agent roles | Levels 2, 4, 6–8 |
| `CLAUDE.md`, `AGENTS.md` | **Entrypoints only**, versioned. They introduce the project, give the reading order and point here. They hold no rule that is not written in `.engineering/` or `docs/` | none of their own |

- `.engineering/` stays at the repository root and is versioned (decision
  2026-12-06). It does not replace `docs/`; ADRs remain the record of
  architectural decisions.
- `CLAUDE.md` and `AGENTS.md` carry the same text except one adapter note,
  so Claude, Codex or any other agent receive the same rules. A rule that
  exists only in an entrypoint is a defect: move it here or to the right
  document in `docs/`.
- `.engineering/reports/` holds dated reports of engineering-system work.
  They are history, not authority.

Layout:

```text
.engineering/
├── constitution/ENGINEERING_CONSTITUTION.md   Level 2
├── architecture/*.md                          Level 6, maps ADRs + docs + code + tests
├── management/                                Level 7 (SECURITY_BASELINE also Level 4)
│   ├── GOVERNANCE.md            this file
│   ├── RISK_MATRIX.md           R0–R4
│   ├── ESCALATION_MATRIX.md     AUTO-RESOLVE / INFORM / APPROVAL REQUIRED
│   ├── WORKFLOW.md              states, hand-offs, failure loops
│   ├── HANDOFF_PROTOCOL.md      handoff format, verdicts, routing
│   ├── EXECUTION_MATRIX.md      execution classes, routing defaults, concurrency, orchestration tool
│   ├── QUALITY_GATES.md         gate inventory and status
│   ├── SECURITY_BASELINE.md     controls mapped to code
│   └── ENGINEERING_FINDINGS.md  ENG-FIND register
├── agents/                                    Level 8, Agent Team V1 (six roles) and the Engineering Specialist
└── reports/                                   history, no authority
```

## 2. Authority hierarchy

When instructions conflict, the higher level wins. If the conflict cannot be
resolved with this order, stop that part of the work and escalate
([ESCALATION_MATRIX.md](ESCALATION_MATRIX.md)).

| Level | Source | Files | Notes |
|---|---|---|---|
| 1 | **Explicit human decision** | decision of the Engineering Owner (§4); recorded in ADRs ("Decisões do usuário", "Decisões confirmadas"), phase reports and §13 | Overrides any agent instruction, workflow or task. Constitution changes still follow Constitution §5. Silence is never a decision (ENG-012) |
| 2 | **Engineering Constitution** | [`.engineering/constitution/ENGINEERING_CONSTITUTION.md`](../constitution/ENGINEERING_CONSTITUTION.md) | Universal, non-negotiable. No agent, task or tool overrides it |
| 3 | **Accepted architecture decisions** | `docs/architecture/decisions/ADR-*.md` with status *Accepted* | A *Proposed* ADR is not a final decision, except individual decisions it marks as already confirmed by the owner (e.g. ADR-0015's six confirmed decisions); how the rest is read: §2.3. *Superseded* ADRs are history |
| 4 | **Security policies** | `docs/security/*`, [SECURITY_BASELINE.md](SECURITY_BASELINE.md) | The baseline summarizes and maps real controls; the more specific document in `docs/security/` keeps precedence for detail |
| 5 | **Product / domain documentation** | `docs/**` not covered above | Requirements, expected behavior, product context, documented decisions |
| 6 | **Engineering architecture maps** | [`.engineering/architecture/*`](../architecture/ARCHITECTURE.md) | Map ADRs + docs + code + tests so agents can read the system. They do not replace ADRs: if a map contradicts an accepted ADR, the ADR wins and the divergence is recorded as a finding |
| 7 | **Management / governance rules** | `.engineering/management/*` | This file, [QUALITY_GATES.md](QUALITY_GATES.md), [RISK_MATRIX.md](RISK_MATRIX.md), [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md), [WORKFLOW.md](WORKFLOW.md), [HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md), [EXECUTION_MATRIX.md](EXECUTION_MATRIX.md) |
| 8 | **Agent role instructions** | `.engineering/agents/*`: [engineering-manager](../agents/engineering-manager.md), [backend-engineer](../agents/backend-engineer.md), [quality-engineer](../agents/quality-engineer.md), [engineering-assurance](../agents/engineering-assurance.md), [security-assurance](../agents/security-assurance.md), [platform-release-engineer](../agents/platform-release-engineer.md), [engineering-specialist](../agents/engineering-specialist.md) (consultative, no verdict) | Define responsibility, not architecture. A role never redefines a higher level. A role is not an instance: each instance receives its task, branch or worktree, context and state separately |
| 9 | **Task instructions** | Trello card, issue, implementation plan, task description | |
| 10 | **Agent implementation preference** | the agent's own choices; generic tool guidance | Lowest authority |

### 2.1 Relation to Constitution §4

Constitution §4 lists the same ten levels in the same order. Until
2026-12-06 it listed nine, with architecture maps inside "Project/domain
documentation"; the Engineering Owner approved the amendment that made them
a separate level (Constitution §5, ENG-FIND-028). No outcome changed: a map
never outranks `docs/`, an ADR or the Constitution. This table names the
documents of each level; where its wording and the Constitution's differ,
the Constitution's text wins.

### 2.2 Generated tool guidance

The `<laravel-boost-guidelines>` block in `CLAUDE.md` and `AGENTS.md` is
generated by `php artisan boost:install` (dev tooling, `require-dev`). It is
generic Laravel advice at Level 10: it applies only where nothing above
decides. Known overrides:

| Boost guidance | NAPI rule | Source |
|---|---|---|
| Prefer PHPDoc over inline comments | Short inline comments that explain *why*; PHPDoc where types need it | CONVENTION in the codebase; [ARCHITECTURE.md §6](../architecture/ARCHITECTURE.md) |
| Create documentation files only on request | Every task updates the documentation it affects (ENG-011, §9) | Constitution |
| Default to API versioning | `/api/v1` only; no versioning policy yet | ENG-FIND-018 |
| Laravel Cloud deployment | NAPI deploys a Docker image behind Portainer | `docs/deployment-portainer.md`, ENG-FIND-023 |
| Any skill's instructions (repository-declared, personal or plugin) | Level 10 execution guidance, below task instructions (Level 9): NAPI decisions, documents and rules win, and a material divergence is a finding | [EXECUTION_MATRIX.md §16](EXECUTION_MATRIX.md#16-skills) |
| Alethe skill description: use proactively; passive mode on by default | Used only on an explicit Engineering Manager decision, never proactively or passively; mode off in this project | [EXECUTION_MATRIX.md §11.3](EXECUTION_MATRIX.md#113-when-it-runs) |

### 2.3 Reading a *Proposed* ADR

Decision of the Engineering Owner, 2026-12-06 (ENG-FIND-030): **a
*Proposed* ADR does not carry full architectural authority.** This explains
how Level 3 reads a *Proposed* ADR; the hierarchy itself does not change.

```text
Accepted ADR
→ binding as a whole

Proposed ADR
├── explicitly confirmed decisions
│   → binding
│
├── proposed / unconfirmed text
│   → informative only
│
└── open decisions
    → escalation required if needed by implementation
```

| Part of a *Proposed* ADR | What it is | How it is used |
|---|---|---|
| **CONFIRMED** | A decision explicitly marked as confirmed or approved by the Engineering Owner: the ADR's "Decisões confirmadas" or "Decisões do usuário", a list the ADR gives as already decided with the Owner, an entry in §13, or a task-scoped approval (below) | Binding. Agents may implement it as authority |
| **PROPOSED** | Text describing a candidate solution, a rule still under evaluation or an unconfirmed design | Informative only. On its own it never authorizes a behavior change; it guides the framing and the proposal to the Owner |
| **OPEN** | A question the ADR leaves undecided or does not address | When an implementation depends on it, the work escalates to the Engineering Owner (ENG-007, [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md#approval-required)) |

- A PROPOSED item binds a task only after an explicit Engineering Owner
  approval for that task. The Engineering Manager writes each such item in
  the framing:

  ```text
  Decision:        ADR-NNNN item X
  ADR status:      Proposed
  Binding status:  Approved for <task> by Engineering Owner on <date>
  ```

  Without that line the item stays PROPOSED and the work that depends on it
  is paused (APPROVAL REQUIRED). At R3, the approach approval before
  implementation ([RISK_MATRIX.md R3](RISK_MATRIX.md#r3--high)) is where it
  is normally given.
- An approval for one task does not make the ADR *Accepted* and does not
  bind other tasks. Only the Engineering Owner accepts an ADR (§4).
- Code that already implements PROPOSED text is evidence (§3); it does not
  confirm the text.
- ADR-0015 and P4-T03:
  [DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress).

## 3. Code and tests are evidence, not authority

**Code and tests are evidence of implemented behavior, not automatic
authority over documented architectural decisions.**

When the code diverges from an accepted ADR or a higher-level document, the
divergence is labeled **INCONSISTENT** or **TECH-DEBT** and recorded as a
finding. It is never read as a new permission. Example: ADR-0007 places
business rules in Actions; a controller holding a business rule is a finding,
not evidence that controllers may now hold business rules.

The evidence labels of [ARCHITECTURE.md](../architecture/ARCHITECTURE.md#evidence-labels)
apply everywhere in `.engineering/`: CONFIRMED, DOCUMENTED, CONVENTION,
INCONSISTENT, TECH-DEBT, UNKNOWN. **UNKNOWN never becomes a rule.**

## 4. Engineering Owner

The **Engineering Owner** is NAPI's final human authority (Level 1).

Decides:

- product intent and business-rule clarification (ENG-007);
- architectural decisions (ENG-006) and ADR acceptance;
- risk acceptance, including security risk;
- Constitution amendments (Constitution §5);
- approval of destructive operations (ENG-004);
- release authority: what is integrated and deployed;
- every change that [RISK_MATRIX.md](RISK_MATRIX.md) or
  [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md) marks as requiring human
  authorization.

Does **not** need to approve: typos, lint or syntax corrections, formatting,
test corrections that keep the expected business behavior, and implementation
iterations contained in an already-approved design. The Escalation Matrix
refines this.

## 5. Engineering Gate and abstraction

### 5.1 Engineering Gate

Before creating a class, table, column or abstraction, answer:

1. **Does this component need to exist?** Is there a real, independent
   responsibility?
2. **Does an equivalent already exist?** Reuse or extend before duplicating.
3. **Does Laravel, PHP or PostgreSQL already solve it adequately?** Policy,
   FormRequest, enum, FK, CHECK, transaction, native pagination first.
4. **Is this the second concrete case that justifies an abstraction?** (§5.2)
5. **What is intentionally NOT being created?**

In the Security Lab, also: **must this really be vulnerable, or can it be
demonstrated inside the controlled runner?** Insecure code lives only inside
a use case in `app/Domain/Security`, on synthetic targets and actors, behind
`security.lab.enabled` (off by default); no real model, route or
configuration is weakened for a test; a test that writes rolls back, and only
`security_test_runs` and `audit_logs` remain (ADR-0010).

Record the answers in the delivery report as the **Engineering Gate** table
(component, needs to exist, already existed, framework solves, decision;
plus "must be vulnerable?" in the Security Lab), including what was evaluated
and not created. A change that creates no class, table, column or
abstraction needs no table.

Origin: rule in force since Phase 5.1 (`docs/architecture/project-structure.md`,
"Regra de engenharia"); first applied in
`docs/phases/phase-05-1-security-lab-idor.md`.

### 5.2 Generalization and Abstraction Review

- Abstraction comes **after concrete evidence**, never in advance because it
  might be useful later.
- Generalize only after **two concrete cases**, and never in the same phase
  in which the repetition appears.
- With the second case implemented and green, answer in the report as an
  **Abstraction Review**: (1) what actually repeated? (2) what deserves an
  abstraction (reduces relevant duplication, stable meaning, simpler
  maintenance, hides no important difference)? (3) what stays specific? The
  answer guides the next phase.
- Patterns are tools: Action for a real use case, DTO for a real boundary,
  event when there is a consumer (ADR-0007).
- Avoid without a concrete problem: Repository pattern, Services duplicating
  Actions, interfaces without a second implementation, speculative
  abstractions, premature infrastructure. Architecture stays proportional to
  the problem.

## 6. Change rules

### 6.1 Migrations

Decision of 2026-12-06: **migrations already merged or shared are
immutable.**

- A migration that exists only in local work in progress may still be
  adjusted.
- Once integrated into a shared branch, schema changes happen through a new,
  additive migration.
- Exceptions need explicit Engineering Owner approval. A destructive
  migration is R4 and needs a recovery strategy (ENG-004).
- Mapped in [DATABASE.md §10](../architecture/DATABASE.md#10-migrations).

### 6.2 ADR amendments

An *Accepted* ADR is a historical decision. Its history is not rewritten.

| Change | How |
|---|---|
| Typo, broken link, formatting, clarification that does not change the decision | Edit the existing ADR |
| Any change of decision | A new ADR, or an explicit amendment that preserves the previous decision |

Preferred form: the original gets `Status: Superseded by ADR-YYYY` and the
new one states `Supersedes: ADR-XXXX`. This matches
`docs/architecture/decisions/README.md`. The in-place amendments made before
this date (ADR-0007, ADR-0008, ADR-0013, ADR-0014) stay as they are; they are
history and are not rewritten (ENG-FIND-026).

### 6.3 Constitution

Only the Engineering Owner amends the Constitution (Constitution §5). Agents
may propose amendments with evidence; they never edit it while implementing
a task.

### 6.4 Quality gates

Changing, disabling or weakening a gate is APPROVAL REQUIRED (ENG-002). This
includes `phpstan.neon`, `pint.json`, `phpunit.xml`, `tests/Pest.php`, the
expectations of an existing test, and `RouteCoverageTest` allowlists.

### 6.5 Internal preparation for a future dependency

Decision of 2026-12-06 (ENG-FIND-030): **internal code partially prepared
for a future dependency may exist only when it is not externally reachable
and does not violate the invariants already approved.**

This does not authorize:

- improvised feature flags;
- incomplete endpoints;
- bypasses;
- temporary public behavior;
- invented business rules (ENG-007).

If the partial implementation can be reached through the API, the admin UI,
a job, an Artisan command or any other entrypoint, it must respect every
invariant the public behavior requires. Whether the code is reachable is a
claim of the handoff, backed by evidence and reviewed like any other.
Tinker is a privileged operational interface, not a public application
entrypoint for this rule (Engineering Owner decision of 2026-12-13, §13).

First application: P4-T03 (§13,
[DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress)).

## 7. Independent assurance

ENG-009: the implementer is never the only approver. **Self-review by the
implementer does not satisfy any assurance requirement.** Two independent
assurance functions exist, performed by the roles
[engineering-assurance.md](../agents/engineering-assurance.md) and
[security-assurance.md](../agents/security-assurance.md), always in an
instance other than the implementer's.
[RISK_MATRIX.md](RISK_MATRIX.md) says when each is required.

### 7.1 Engineering Assurance

**JUDGE (legacy name) → Engineering Assurance.** Phase reports and ADRs that
say "JUDGE" keep that name; they are not rewritten.

Engineering Assurance is an **independent, adversarial review that tries to
refute the solution.** It is performed by an agent or person other than the
implementer and evaluates:

correctness · architecture · domain rules · coupling · cohesion ·
duplication · maintainability · API contracts · regression risk ·
overengineering · underengineering · documentation consistency · evidence
quality.

Output: the refutation attempts, the evidence for each, and a verdict.

### 7.2 Security Assurance

Engineering Assurance asks whether the solution is good engineering.
**Security Assurance** asks whether it preserves the security boundaries:
authentication, authorization layers, tenant isolation, credential handling,
input limits, secrets, error contracts that could reveal existence, Security
Lab confinement. Different questions, different reviewer; the same reviewer
may not do both on the same change. Required by risk level
([RISK_MATRIX.md](RISK_MATRIX.md)).

### 7.3 Verdicts

Both functions, and Quality Engineering, use the same verdicts
([HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md)):

| Verdict | Meaning | Next step |
|---|---|---|
| **PASS** | No objection | Continue the workflow |
| **PASS WITH NOTES** | No blocking issue; notes are recorded | Continue; notes go to the report or the findings register |
| **CHANGES REQUESTED** | Fixable within the approved design | Back to implementation, no human needed ([WORKFLOW.md](WORKFLOW.md#5-failure-loops)) |
| **BLOCKED — DECISION REQUIRED** | Needs a decision beyond delegated authority | Engineering Owner (APPROVAL REQUIRED) |

An assurance verdict is a veto: work does not move past a CHANGES REQUESTED
or BLOCKED verdict.

## 8. Evidence and quality gates

- `composer test`, `composer lint` and `composer analyse` are mandatory
  before a code task is declared complete ([QUALITY_GATES.md](QUALITY_GATES.md)).
- Their status is **REQUIRED**, and **ENFORCED** for integration into
  `main`: CI runs them on every pull request to `main` and every push to
  `main`
  ([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)),
  and since 2026-12-09 the CI check `Quality gates` is a required status
  check of `main`, configured by the Engineering Owner (ENG-FIND-001,
  resolved). **An agent-reported test success is evidence, not independent
  enforcement.** The enforcement holds only within the limit in
  [ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact),
  and nothing enforces the gates before production (ENG-FIND-002).
- **Code coverage percentage is not a blocking gate** (decision 2026-12-06).
  No threshold, no coverage driver, no new dependency. Behavioral tests and
  mutation checks remain the relevant evidence; coverage may later be added as
  an informative metric.
- Reports state which validations ran, their output, and what did not run
  and why (ENG-008, ENG-010).
- Uncertainty is labeled (UNKNOWN), never filled in.

## 9. Documentation in the same delivery

When an implementation changes architecture, security behavior, public
contracts, domain rules or engineering workflow, the authoritative
documentation is updated in the same delivery (Constitution ENG-011):

| Change | Update |
|---|---|
| Architectural decision | ADR (§6.2) and the affected `.engineering/architecture/*` map |
| Security behavior | `docs/security/*`, [SECURITY_BASELINE.md](SECURITY_BASELINE.md) |
| Public API contract | `docs/api/*`, [API_CONTRACT.md](../architecture/API_CONTRACT.md) |
| Domain rule | `docs/` domain or phase document, [DOMAIN_MODEL.md](../architecture/DOMAIN_MODEL.md) |
| Schema | `docs/database/*`, [DATABASE.md](../architecture/DATABASE.md) |
| Engineering workflow or gate | `.engineering/management/*` (gates: §6.4) |
| Problem found and not fixed | `docs/findings/README.md` (product) or [ENGINEERING_FINDINGS.md](ENGINEERING_FINDINGS.md) (engineering system) |

Findings are never deleted: they change status with a resolution, evidence
and date.

## 10. Working agreements

| Agreement | Source |
|---|---|
| The Engineering Manager commits; no other role commits. It commits only after every verdict the risk level requires is collected, only on a task branch, never on `main`. Before each commit it checks with `git status` that no `.env`, other environment file or secret is staged (ENG-001). Commit messages follow `type(scope): summary` (scope optional), in Portuguese, naming the task or finding code where there is one, as in `git log`, and end with the AI assistant's `Co-Authored-By` trailer (Engineering Owner confirmation of 2026-12-09). A commit already pushed to GitHub is never amended, rebased or force-pushed. Exception: the Engineering Owner may ask for a commit before the reviews; the handoff then names the commit and states that the reviews cover it afterwards. No agent pushes, merges, or changes branch protection or rulesets. The Engineering Owner pushes the branch, opens the pull request to `main` and merges it; `main` accepts changes only through a pull request with the `Quality gates` check green (repository ruleset "Quality Gate Rules") ([WORKFLOW.md §4](WORKFLOW.md#4-integration)) | Engineering Owner decision of 2026-12-07 (§13): Claude may commit following the established pattern and does not merge; push stays with the Owner. Application rules (who commits, when, the exception, pushed commits, message pattern and trailer): Engineering Owner confirmation of 2026-12-09 (§13, GOV-01). Together they replace the standing instruction, written here on 2026-12-06, that agents do not commit. Integration model: Engineering Owner decision of 2026-12-07 (§13) |
| Tasks are tracked on the NAPI Trello board ("quadro", "card"); Linear does not hold this project | Standing instruction of the Engineering Owner; phase reports |
| No credential literals in tests: use `UserFactory::password()`, `UserSeeder::DEMO_PASSWORD` or `Str::password()` | `tests/Unit/TestCredentialsTest.php` enforces it |
| `docs/` is written in Portuguese; `.engineering/` in English | CONVENTION |

## 11. Least privilege

- **Product:** functional permissions by profile, contextual permissions by
  role, token abilities that only narrow, short-lived privileged tokens,
  Security Lab off by default ([AUTHORIZATION.md](../architecture/AUTHORIZATION.md)).
- **Engineering work:** an agent works in the repository and the local test
  database. It does not need production credentials, the production `.env`,
  Portainer or the database server. It never reads aloud, prints or copies a
  secret value; it reports only the location (ENG-001).
- **Seeds and bootstrap:** demo accounts are refused outside `local` and
  `testing`; the bootstrap administrator comes from environment variables
  only when none exists.

## 12. Boundaries that must be preserved

Changing any of these is an architectural decision (ENG-006, R4), not an
implementation detail:

1. Layered authorization with `User::hasPermission()` as the single
   functional source; no shortcuts such as `is_admin`, e-mail lists or slug
   checks outside the IAM domain (ADR-0008).
2. Two adapters, one domain: API (Sanctum bearer) and admin (Blade, `web`
   session); rules live in Policies and Actions, never duplicated in
   controllers; no session on the API (ADR-0009).
3. Organization explicit in the URL, membership-based contextual permissions,
   no Global Scope, global admin without implicit tenant access (ADR-0011).
4. Tenant integrity also in PostgreSQL: composite FKs, immutability triggers,
   archive instead of delete where defined (ADR-0012).
5. One credential check with shared counters; privileged accounts get tokens
   only in the admin area (ADR-0013).
6. Expensive operations: limits before work, synchronous until measured, no
   network from user input (ADR-0013, ADR-0014).
7. Security Lab confinement (ADR-0010).
8. Audit through synchronous events inside the operation's transaction;
   audit is append-only (ADR-0005, ADR-0011).
9. Actions are the home of business rules and writes are transactional where
   the domain requires it; controllers stay thin; no abstraction without a
   concrete problem (ADR-0007, §5).

Full maps: [`.engineering/architecture/`](../architecture/ARCHITECTURE.md).

## 13. Decision log

Explicit Engineering Owner decisions (Level 1) recorded in this file.

| Date | Decision | Recorded in |
|---|---|---|
| 2026-12-06 | `.engineering/` is versioned in Git and stays at the repository root, separate from `docs/` | §1; ENG-FIND-013 |
| 2026-12-06 | The ten-level authority hierarchy, with `CLAUDE.md` and `AGENTS.md` as equivalent entrypoints | §1, §2; ENG-FIND-020 |
| 2026-12-06 | `CLAUDE.md` and `AGENTS.md` are versioned in Git; local-only Claude and Boost artifacts stay ignored | §1; ENG-FIND-027 |
| 2026-12-06 | Code and tests are evidence, not automatic authority | §3 |
| 2026-12-06 | The Engineering Owner role | §4 |
| 2026-12-06 | Engineering Gate and abstraction rule formalized tool-agnostically | §5; ENG-FIND-024 |
| 2026-12-06 | Merged or shared migrations are immutable | §6.1; ENG-FIND-003 |
| 2026-12-06 | ADR amendment policy: no silent rewrite; change of decision by new ADR or explicit amendment | §6.2; ENG-FIND-026 |
| 2026-12-06 | JUDGE evolves into Engineering Assurance; Security Assurance is a separate gate | §7; ENG-FIND-014 |
| 2026-12-06 | Code coverage percentage is not a blocking gate | §8; ENG-FIND-015 |
| 2026-12-06 | Direction: production migrations should move to an explicit, controlled release step instead of container start; `db:seed --force` in production is to be re-evaluated by the future Platform / Release Engineering function. Infrastructure unchanged for now | ENG-FIND-002 |
| 2026-12-06 | Git history is rewritten only with evidence that the credential was used in an exposed environment, reused, or is still valid; otherwise rotation and confirmation are preferred | ENG-FIND-016 |
| 2026-12-06 | ENG-FIND-017 stays open as priority security hardening | ENG-FIND-017 |
| 2026-12-06 | Constitution §4 amended to the same ten levels as §2 (constitutional amendment, Constitution §5) | §2.1; ENG-FIND-028 |
| 2026-12-06 | Agent Team V1: Engineering Manager, Backend Engineer, Quality Engineer, Engineering Assurance, Security Assurance, Platform / Release Engineer. Frontend, data, DevOps and product roles are intentionally not created until a concrete need exists (§5) | §2 Level 8; `.engineering/agents/` |
| 2026-12-06 | Handoff Protocol: one handoff format for every role; only the four verdicts of §7.3 | [HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md) |
| 2026-12-06 | A *Proposed* ADR does not carry full architectural authority: explicitly confirmed decisions bind, proposed text is informative, open decisions are escalated when an implementation needs them. The hierarchy is unchanged | §2.3; ENG-FIND-030 |
| 2026-12-06 | Internal code prepared for a future dependency may exist only when it is not externally reachable and violates no approved invariant; no improvised flags, incomplete endpoints, bypasses, temporary public behavior or invented rules | §6.5; ENG-FIND-030 |
| 2026-12-06 | P4-T03 may implement the structural transitions and invariants of its approved scope without anticipating P4-T06 (scope hash) and P4-T07 (checklist). `start` and `complete` must not become externally reachable while their mandatory preconditions that depend on P4-T06 and P4-T07 are not integrated, so P4-T04 does not expose them before that. ADR-0015 stays *Proposed*; this decision does not confirm its other items | [DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress); ENG-FIND-030 |
| 2026-12-06 | `CLAUDE.md` and `AGENTS.md` say that the agent roles are defined in `.engineering/agents/` | §1; ENG-FIND-031 |
| 2026-12-07 | R4 route before implementation: Engineering Manager → Engineering Owner (approach decision) → Engineering Assurance (proposal review) → Engineering Manager (`READY`) → implementer, unless the review returns a blocking verdict. The Owner's text named the Platform / Release Engineer (PLATFORM-01); the route applies to every R4 task because RISK_MATRIX R4 requires the proposal review for all of them. Not a scope change of any task | [WORKFLOW.md §1](WORKFLOW.md#1-flow), [HANDOFF_PROTOCOL.md §4](HANDOFF_PROTOCOL.md#4-routing); ENG-FIND-032 |
| 2026-12-07 | PLATFORM-01: GitHub Actions CI (Option A). One workflow runs `composer lint` → `composer analyse` → `composer test`, fail-fast, on `php:8.4.27-cli-bookworm` with Composer 2.8 (checksum verified) and an ephemeral `postgres:17`, on pull requests to `main` and pushes to `main`; `permissions: contents: read`, no secrets, no `pull_request_target`; no production PostgreSQL parity claim. V1 runs only these three gates. Integration model: task branch → Engineering Owner push → pull request → CI → required check → Engineering Owner merge; agents still do not push, merge or change branch protection. The gates are ENFORCED only with the required check; ENG-FIND-001 is resolved only by the four criteria in its Status. ADR-0016 records the decision and becomes *Accepted* by Owner approval before merge. Out of scope: ENG-FIND-002, production migrations, `db:seed --force`, deploy and release automation | [ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md); §8, §10; [WORKFLOW.md §4](WORKFLOW.md#4-integration); [QUALITY_GATES.md](QUALITY_GATES.md); ENG-FIND-001 |
| 2026-12-07 | PLATFORM-01 final notes: the residual limitation of the CI model is accepted (a pull request runs its own workflow, gate definitions, tests and code, so it can attempt to neutralize `Quality gates`). ENG-FIND-001 may be marked RESOLVED only with four pieces of real evidence: the workflow executes successfully; the approved branch is green; a disposable branch with a deliberate harmless gate violation is red; `Quality gates` is a required check for `main`. Without the required check it stays OPEN and the CI is AUTOMATED, not ENFORCED. On resolution, the residual stays in the security documentation. PLATFORM-01 uses GitHub-hosted runners; a self-hosted runner is a new infrastructure and security decision (R4). No gate-definition hardening, Composer or PHP upgrade, or digest pinning in PLATFORM-01 | ENG-FIND-001; [SECURITY_BASELINE.md §4](SECURITY_BASELINE.md#4-open-risks-carried-into-the-engineering-system); [ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact) |
| 2026-12-07 | Commit authorization, in the Engineering Owner's words: "neste projeto NAPI, o claude pode realizar os commits (no padrão estabelecido) mas não pode realizar o merge". Push was not authorized and stays with the Engineering Owner. Written here on 2026-12-09 (GOV-01); the application rules are the 2026-12-09 row below | §10 |
| 2026-12-09 | PLATFORM-01, required check: the Engineering Owner configured the repository ruleset "Quality Gate Rules" (id 29124743, active, target the default branch `main`). As read on 2026-12-09 it blocks deletion and non-fast-forward pushes, requires a pull request with 0 approvals, and requires the status check `Quality gates` from GitHub Actions, with the strict up-to-date policy off. It has no bypass actor, so it applies to administrators too. With 0 approvals, review before merge stays a process rule: the Engineering Owner, working alone, cannot approve their own pull request. The three quality gates are ENFORCED for integration into `main`, within the accepted residual of 2026-12-07. ENG-FIND-001 is resolved with the four pieces of real evidence (criterion 3: PR #6, a pure Pint style violation, red and blocked); ENG-FIND-036 is resolved by the same required check | ENG-FIND-001, ENG-FIND-036; §8; [QUALITY_GATES.md](QUALITY_GATES.md); [SECURITY_BASELINE.md §4](SECURITY_BASELINE.md#4-open-risks-carried-into-the-engineering-system); [WORKFLOW.md §4](WORKFLOW.md#4-integration) |
| 2026-12-09 | GOV-01: the Engineering Owner, answering the Engineering Manager's direct question, confirmed as the Owner's decision the application of the commit authorization of 2026-12-07: (1) only the Engineering Manager role commits; (2) commits only after the verdicts the risk level requires; (3) exception: the Owner may ask for a commit before the reviews, and the handoff names it and states that the reviews cover it afterwards; (4) a commit already pushed to GitHub is never amended, rebased or force-pushed; (5) commit messages follow `type(scope): summary` in Portuguese, with the `Co-Authored-By` trailer. Agents still do not push, merge or change branch protection or rulesets | §10; [WORKFLOW.md §4](WORKFLOW.md#4-integration); [HANDOFF_PROTOCOL.md §4](HANDOFF_PROTOCOL.md#4-routing); [engineering-manager.md](../agents/engineering-manager.md) |
| 2026-12-10 | ENG-FIND-037, in the Engineering Owner's words: "Manter Eng Find 37 como esta". Recorded as option (a) of the finding's Recommendation: keep the current state; the CI keeps `memory_limit=512M` in its container only, and the `analyse` script in `composer.json` is unchanged | ENG-FIND-037; [ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md) |
| 2026-12-10 | Agent System V1 status, in the Engineering Owner's words: "AGENT SYSTEM V1 / Status: OPERATIONAL / VALIDATED / Next: P4-T03 — first governed product delivery". Recorder's note: this row states no Agent Readiness level and changes none | [`.engineering/agents/`](../agents/engineering-manager.md); [WORKFLOW.md](WORKFLOW.md) |
| 2026-12-13 | P4-T03 approach, in the Engineering Owner's words: "Aprovo A1–A7, opção A, U1–U6 e aceito RK1–RK2 conforme recomendado. Para RK2, fica explícito que tinker é uma interface operacional privilegiada e não é considerado um entrypoint público da aplicação para fins da GOVERNANCE §6.5. Em U5, aprovo deixar o tamanho máximo para o FormRequest do T04. Durante QA/Engineering Assurance do T03, validar se "cancel exige motivo" requer proteção adicional contra string vazia no domínio; não inventar a regra sem novo finding/decisão." Recorder's summary, not the Owner's text: A1–A7 are the ADR-0015 rows marked T03 in DOMAIN_MODEL §3.5, approved for P4-T03 only (ADR-0015 stays *Proposed*); option A answers the OPEN row (the internal `start` copies the Environment's current scope, reference and responsible under lock, without the hash, which P4-T06 adds); U1–U6 and the accepted residuals RK1 (direct INSERT bounded only by the CHECKs) and RK2 (tinker) are listed in the phase report | [DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress); §6.5; [p4-assessments.md](../../docs/product/phases/p4-assessments.md) |
| 2026-12-13 | P4-T03, U5/S2, S1 and the unstable test, in the Engineering Owner's words: "U5/S2: aprovo a opção (b) no P4-T03, com resposta 422 para motivo de cancelamento vazio após `trim` e para `authorized_scope` semanticamente vazio no `start`. A política geral de integridade para valores textuais não vazios no banco deve virar finding separado; não ampliar o T03 com uma política global de CHECKs. S1 também deve virar finding separado e permanecer OPEN para decisão/hardening futuro. Reconheço a limitação atual de que o papel runtime, por ser owner das tabelas, pode alterar/desabilitar triggers, mas não estou registrando isso como risco permanentemente aceito. A eventual separação entre papel de migration/DDL e papel runtime deve ser analisada em task própria. Registre também o `TokenManagementTest` instável como finding independente, sem bloquear o P4-T03, desde que não haja evidência de relação causal com esta implementação. Proceda com o ciclo curto Backend Engineer → Quality Engineer → Engineering Assurance → Security Assurance e um novo commit na mesma branch. Não reescreva `c22ff5f`." Recorder's note: `CancelAssessment` and `StartAssessment` answer 422 when the reason or the copied scope is empty after PHP's `trim()`, with no database CHECK; the general policy is ENG-FIND-038, S1 is ENG-FIND-039 (OPEN, not an accepted risk), the unstable test is ENG-FIND-040 | [p4-assessments.md](../../docs/product/phases/p4-assessments.md); [ENGINEERING_FINDINGS.md](ENGINEERING_FINDINGS.md) (ENG-FIND-038, 039, 040) |
| 2026-12-14 | AGENT-INFRA-01 task decision, in the Engineering Owner's words: "Integrar primeiro apenas a Alethe Orchestration Skill, e não o desktop completo da Alethe." / "Alethe será exclusivamente uma camada de execução/orquestração abaixo do Engineering Manager." / "Alethe não recebe autoridade para redefinir Governance, Risk Matrix, Workflow, Escalation Matrix, role requirements ou decisões do Engineering Owner." / "Após esta integração ser validada, o P4-T04 será a primeira task de produto executada através da nova camada de orquestração." "A hierarquia obrigatória é: Engineering Owner ↓ Engineering Constitution / Governance ↓ Engineering Manager ↓ Risk Matrix + Workflow + Escalation Matrix ↓ Execution policy ↓ Alethe Orchestration ↓ Claude / Codex workers". Recorder's note: line breaks collapsed to fit the table; read as the chain of direction for execution, not the document authority order; GOVERNANCE §2 / Constitution §4 unchanged; written as [EXECUTION_MATRIX.md](EXECUTION_MATRIX.md) §1 | [EXECUTION_MATRIX.md](EXECUTION_MATRIX.md) |
| 2026-12-14 | AGENT-INFRA-01 approach, in the Engineering Owner's words: "Aprovo D1 a D6 conforme recomendado, pode prosseguir". Recorder's summary, not the Owner's text: D1 risk R3; D2 install with the official installer pinned to revision `bcc53a604edafdcbf41973e6690af889f85c919a` and `skills@1.11.0`, project scope, `--copy`, with `skills-lock.json` versioned; D3 passive and proactive mode off in this project (`mode off`, local state) and Alethe runs only on an explicit Engineering Manager decision, the plugin and its hook not installed; D4 Codex is the documented V1 default implementation worker when available, not installed on this machine, so Claude workers are used until it is; D5 a worker can technically read `.env`, recorded as ENG-FIND-041 (OPEN, not a permanently accepted risk); D6 local state outside the repository (`%APPDATA%\Alethe`, `%TEMP%\alethe-orchestrate-*`, `.alethe/worktrees` through `.git/info/exclude`) is accepted as unversioned and documented in the rollback | [EXECUTION_MATRIX.md §4, §11](EXECUTION_MATRIX.md#11-alethe-orchestration-skill-v1-tool); ENG-FIND-041 |
| 2026-12-14 | ENG-FIND-042 decision, in the Engineering Owner's words: "ENG-FIND-042: escolho a opção 1 com piloto da opção 3." / "Alethe permanece restrita a unidades somente leitura." / "Workers Alethe não podem ser usados para implementação enquanto dependerem apenas de instrução comportamental para não fazer `git push`, `git merge`, alterações de ruleset ou outras ações remotas." / "Implementações continuam sendo executadas pelos subagentes conforme o modelo atual e as permissões já definidas pelo Engineering System." / "Não usar blacklist de comandos como controle principal. Ela pode existir como defesa adicional, mas não substitui isolamento de identidade/permissões." / "O ENG-FIND-042 permanece OPEN até essa barreira técnica ser comprovada e revisada." / "A implementação do P4-T04 continua fora dos workers Alethe até o piloto da opção 3 ser aprovado." / "Pode registrar esta decisão na Governance e seguir com a integração do AGENT-INFRA-01." Recorder's note: the bold markers of the source (option 1 with the option-3 pilot; OPEN) are dropped inside the quotes; no other change to the quoted words. Recorder's note: the Owner wrote that the experimental worker may "produzir o handoff/commit conforme a Governance"; under §10 only the Engineering Manager commits, so a commit by a pilot worker needs an explicit Engineering Owner decision in the pilot task, and the pilot framing must state which rule applies; recorded, not decided. Recorder's summary, not the Owner's text: in V1 Alethe is used only for read-only units, and implementers stay Agent-tool instances (subagents) under the current permissions. The Owner authorized in parallel a controlled pilot of option 3: workers with write access under a separate identity or sandbox, with no keyring and no `gh` credentials. Its goal is a technical barrier between "write to task workspace" and "remote integration authority". The experimental worker may at most edit the authorized workspace or branch and produce the hand-off or commit per Governance; it must have no capability for `git push`, `git merge`, `gh pr merge`, changing branch protection or rulesets, accessing GitHub credentials, accessing secrets or `.env`, or operating production. The pilot is a separate task or an explicitly governed subtask with a threat model, the isolation mechanism, effective permissions, negative proof that GitHub and `gh` are unreachable, proof that controlled local write still works, rollback, and independent Security Assurance. ENG-FIND-042 stays OPEN until the barrier is proven and reviewed. For P4-T04, V1 Alethe may be used for scouting, code and documentation exploration, read-only reviews, evidence aggregation and other E0/E1 units that do not need to write; P4-T04 implementation stays outside Alethe workers until the pilot is approved | ENG-FIND-042; [EXECUTION_MATRIX.md §5, §11.3](EXECUTION_MATRIX.md#113-when-it-runs) |
| 2026-12-15 | P4-T04 approach, in the Engineering Owner's words: "Aprovo T1–T10 conforme recomendado, com as seguintes qualificações:" / "T3: aprovo 404 na camada de permissão/tenant e 403 quando a Policy contextual nega um recurso que o caller tinha permissão funcional para alcançar. Registrar explicitamente esta decisão para o P4-T04, pois ela resolve uma divergência com a leitura literal do item 19 do ADR-0015 Proposed." / "T6: aprovo título e janela editáveis somente em draft, com 409 fora de draft, sem migration adicional neste T04. Registrar como residual/finding que o banco ainda não congela title contra SQL direto depois do início, para reavaliação no JUDGE do P4-T08." / "T7: aprovo title máximo 150 e cancellation_reason máximo 2000, registrando 2000 como decisão explícita do Owner para o contrato do T04, e não como consequência implícita do schema." / "Para a implementação e as revisões, quero também que cada recomendação relevante seja contestada por pelo menos um cenário adversarial concreto. Quando uma opção for mantida, registrar por que ela continua preferível e o que faria escolher a alternativa." / "Pode liberar a implementação do P4-T04." Recorder's note: line breaks collapsed to fit the table; the slashes separate the Owner's paragraphs. Recorder's summary, not the Owner's text: T1 five routes (create, list, show, `PATCH`, `cancel`) and five permissions (`assessments.view`, `create`, `update`, `cancel`, `cancel_own`), none for `start` or `complete` (§6.5); T2 `cancel` follows `archive_own` (route `cancel_own`, Policy `cancel` or own, member holds `cancel_own` but not `cancel`); T3 status codes: 404 permission and tenant and 403 contextual Policy as quoted, and as recommended 409 invalid state and 422 validation; T4 shallow routes of ADR-0015 item 20, filters `status`, `environment` and `application` (a foreign id gives an empty list), 15 per page, newest first; T5 create payload and 409 for archived ancestors, environment and version never change; T6 `PATCH` in `draft` only, no migration, residual recorded as ENG-FIND-043 (OPEN, not an accepted risk); T7 title 150 and reason 2000; T8 `show` before and after the start (ADR-0015 item 10), no hash; T9 audit events `assessment_created` and `assessment_updated` without the reason or notes; T10 no index migration, listing plan measured. The approvals bind P4-T04 only; ADR-0015 stays *Proposed* | [DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress); §6.5; [p4-assessments.md](../../docs/product/phases/p4-assessments.md); [ENGINEERING_FINDINGS.md](ENGINEERING_FINDINGS.md#eng-find-043) |
| 2026-12-15 | AGENT-INFRA-01B approach and D11, in the Engineering Owner's words: "Aprovo D1–D10 conforme recomendado. / Quero acrescentar uma decisão para esta V1.1: / D11 — Engineering Specialist / consulta especializada. / O Execution Advisory pode recomendar uma consulta a um Engineering Specialist quando conhecimento especializado ou uma skill disponível puder reduzir materialmente exploração genérica, consumo de contexto ou risco técnico. / O Engineering Specialist é um papel consultivo, não uma nova autoridade de aprovação. / Cada instância deve declarar sua especialização, por exemplo: / Laravel; / Laravel Testing; / Laravel Security; / PostgreSQL; / outra especialidade realmente disponível e pertinente à task. / O Specialist pode utilizar as skills relevantes disponíveis através do Agent tool. Alethe continua sem precisar executar skills diretamente. / A consulta deve ser opcional e justificada pelo Execution Advisory. Não criar Specialist automaticamente para toda task. / O Specialist: / não decide Risk Level; / não altera Workflow; / não aprova implementação; / não emite PASS/CHANGES REQUESTED como reviewer; / não substitui Backend Engineer, Quality Engineer, Engineering Assurance ou Security Assurance; / não decide arquitetura ou regra de negócio do NAPI; / não recebe autoridade maior por possuir uma skill. / Seu papel é fornecer conhecimento especializado sobre a tecnologia/ecossistema e sua aplicabilidade ao contexto apresentado. / Exemplo: / Engineering Specialist / Specialization: Laravel Security / Skills: laravel-best-practices + skill de segurança disponível / → advisory técnico / Security Assurance / → usa ou contesta essa evidência / → mantém autoridade sobre o verdict de segurança / A saída mínima da consulta deve conter: / specialization; / skills efetivamente usadas; / framework/technology evidence; / aplicabilidade ao NAPI; / recommendation; / strongest counterargument; / confidence; / pontos que permanecem para o role principal decidir. / Skills declaradas pelo repositório formam a capacidade reproduzível. Skills pessoais/plugins podem ser usadas opcionalmente, mas não podem ser requisito para reproduzir o workflow e devem ser registradas como capability local quando utilizadas. / A hierarquia continua a mesma: qualquer skill ou resultado do Specialist permanece abaixo das decisões, documentos e regras do NAPI. / Inclua o Specialist no Execution Advisory como uma propriedade opcional da unidade: / Specialist Consultation: / NONE \| &lt;specialization&gt; / Não criar uma coleção de cargos por framework. Usar um único papel `Engineering Specialist`, parametrizado pela especialização necessária. / Com D11 incorporado, pode liberar a implementação do AGENT-INFRA-01B.". Recorder's note: line breaks collapsed to fit the table; the slashes separate the Owner's lines. Not the Owner's text, and the only changes to the quoted words: the bold markers, the list dashes and the code fences of the source are dropped, a pipe is written `\|` and angle brackets `&lt;` `&gt;` so the table renders. Recorder's summary, not the Owner's text: D1 risk R3, Execution Class E2, Security Assurance review at E3; D2 the change lives in [EXECUTION_MATRIX.md](EXECUTION_MATRIX.md) (new sections and Appendix B) with short edits elsewhere and no new document, plus one role file for D11; D3 the Execution Mode is the unit's primary purpose and concurrency comes from the declared resources and §8; D4 the Execution Advisory is produced by a read-only orchestration unit under a bounded brief, the Engineering Manager decides ACCEPTED, ADJUSTED or REJECTED, with fixed floors it cannot undercut; D5 Alethe Claude workers are launched so that they are not expected to invoke skills (the runner passes `--disable-slash-commands`, not verified in a worker), Agent-tool instances can; D6 the reproducible skill inventory is what `boost.json` and `skills-lock.json` declare, personal and plugin skills are optional; D7 skills are Level 10 of the authority order, which is unchanged; D8 no new hand-off field; D9 historical evidence in Appendix B, real data only; D10 a pilot Advisory for P4-T05, read-only, later; D11 one consultative role, Engineering Specialist, parametrized by specialization, optional and justified by the Advisory, with no verdict or approval authority. Recorder's note: the Agent Team V1 row of 2026-12-06 listed six roles; D11 adds a seventh role file, the Engineering Specialist, and extends that row without replacing it; the original specification said no new role for the Advisory, and D11 is the later explicit decision. Engineering Manager rule (restricting only; same form as EXECUTION_MATRIX §11.3), not the Owner's text and not part of D11, under the Engineering Manager's authority to choose instances: an instance does not hold both the Specialist role and a Quality Engineer, Engineering Assurance or Security Assurance role on the same change, in either order. ENG-FIND-041 and ENG-FIND-042 stay OPEN and WRITE via Alethe stays disabled | [EXECUTION_MATRIX.md §12–§18, Appendix B](EXECUTION_MATRIX.md#12-execution-mode); [engineering-specialist.md](../agents/engineering-specialist.md); §2 Level 8 and §2.2 |
| 2026-12-16 | AGENT-INFRA-02 approach (D1–D10) and additional decision, in the Engineering Owner's words: "Aprovo D1–D10 conforme recomendado, com as seguintes ressalvas e decisões adicionais. /  / **D1 — aprovado.**   / Classificação R3, com Execution Class E2 e Security Assurance em E3, mantendo pausa obrigatória para decisão do Engineering Owner quando a Security Boundary exigir. /  / **D2 — aprovado com ressalva arquitetural importante.**   / Autorizo o uso de **WSL2 como implementação de referência do piloto AGENT-INFRA-02 nesta workstation Windows**. /  / O WSL2 deve ser tratado como: /  / ```text / pilot isolation runtime / ``` /  / e não como: /  / ```text / final Alethe V2 worker architecture / ``` /  / O objetivo do piloto não é padronizar WSL2. O objetivo é provar o seguinte contrato de isolamento: /  / ```text / Worker may: / - read the authorized task workspace; / - write inside the authorized workspace; / - execute approved local development commands. /  / Worker must not: / - access the Owner's .env or secret-bearing files; / - access the Owner's keyring; / - use the Owner's gh authentication; / - use Git Credential Manager credentials; / - push; / - merge remotely; / - alter rulesets or branch protection; / - access production credentials; / - operate production. / ``` /  / Esse contrato deve permanecer **tool/runtime agnostic**. /  / Uma futura V2 deve poder substituir WSL2 por outro mecanismo, como container, VM, cloud sandbox ou runner efêmero, sem exigir mudança em: /  / - Governance; / - roles; / - Execution Advisory; / - Execution Modes; / - handoff; / - security requirements; / - authority boundaries. /  / Portanto, não introduzir dependência conceitual da forma: /  / ```text / WRITE worker = WSL2 / ``` /  / Preferir conceitualmente: /  / ```text / WRITE worker / → approved isolation runtime / ``` /  / sendo WSL2 apenas o primeiro runtime pilotado. /  / Se a implementação exigir abstração em código apenas para antecipar providers futuros, não faça agora. Mantenha a arquitetura documentalmente substituível sem overengineering. /  / **D3 — aprovado.**   / Autorizo uma credencial dedicada do provider dentro da sandbox, com menor privilégio possível e limite de gasto. Ela deve ser independente das credenciais do GitHub, produção ou infraestrutura. /  / A credencial do provider é um risco residual aceito exclusivamente para permitir o worker executar o modelo. Ela deve ser: /  / - revogável; / - limitada; / - armazenada somente no ambiente isolado; / - inacessível ao repositório; / - nunca impressa em logs, handoffs ou evidências. /  / Não utilizar login pessoal completo se uma credencial dedicada e de menor escopo atender. /  / **D4 — aprovado para o piloto, com condição.**   / Saída de rede aberta pode ser usada inicialmente para provider e dependências necessárias. /  / Porém, o piloto deve testar explicitamente a superfície acessível a partir da sandbox, incluindo o PostgreSQL do host. /  / O fato de o banco exigir autenticação é defesa adicional, não isolamento. /  / Se qualquer serviço sensível do host estiver alcançável de forma que aumente materialmente o risco, parar a parte dependente e apresentar mitigação antes de continuar. /  / Não alterar firewall da máquina sem minha autorização explícita. /  / **D5 — aprovado.**   / O worker não faz commit nesta fase. /  / Fluxo: /  / ```text / worker / → local edits / → patch/handoff / → Engineering Manager reviews/applies / → Engineering Manager commits / ``` /  / Commit por worker fica reservado para uma decisão futura, caso haja necessidade real na V2. /  / **D6 — aprovado.**   / Autorizo workers Alethe em WRITE **somente dentro da barreira deste piloto**, somente para tasks sintéticas e provas controladas. /  / Não habilitar WRITE como comportamento geral da V1.1. /  / Depois dos pilotos: /  / ```text / Alethe WRITE = disabled / ``` /  / até: /  / - QE concluir; / - EA concluir; / - SA tentar quebrar a barreira; / - Engineering Manager consolidar as evidências; / - Engineering Owner decidir o estado do ENG-FIND-042. /  / Não alterar a skill pinada ou sua trust policy silenciosamente. Qualquer necessidade desse tipo deve voltar como decisão. /  / **D7 — aprovado.**   / Pode criar: /  / ```text / .engineering/tooling/isolated-worker/ / ``` /  / para os artefatos reproduzíveis do piloto, incluindo quando necessários: /  / - configuração; / - setup; / - verification; / - rollback; / - documentação operacional. /  / Evite transformar isso em framework próprio de sandboxing. /  / Criar somente o necessário para reproduzir a solução aprovada. /  / **D8 — aprovado com registro explícito de dívida.**   / Mantenha o Apêndice B dentro da EXECUTION_MATRIX durante a V1.1, conforme decisão anterior. /  / Registre, porém, que o primeiro gatilho objetivo de extração já foi atingido: /  / ```text / EXECUTION_MATRIX > ~800 lines / ``` /  / Não extrair durante AGENT-INFRA-02 apenas para ampliar o escopo. /  / Criar um item separado de backlog para tratar N9. /  / A futura extração deve separar claramente: /  / ```text / Execution Policy / ≠ / Execution History / ``` /  / e deve ser considerada antes ou durante a futura Execution Memory. /  / **D9 — aprovado com separação de evidências.**   / Registrar: /  / 1. a divergência factual sobre Codex na EXECUTION_MATRIX; / 2. a evidência das ACLs no finding apropriado; / 3. sem alterar ACLs da workstation nesta task. /  / O texto deve distinguir claramente: /  / ```text / Codex extension/runtime exists on this workstation / ``` /  / de: /  / ```text / Codex is an approved/available NAPI execution worker / ``` /  / A existência local não significa autorização de uso. /  / Sobre finding: manter ENG-FIND-041 se os fatos forem extensão direta da exposição já registrada. Criar novo finding somente se a análise mostrar uma boundary distinta que mereça ciclo próprio. /  / **D10 — aprovado.**   / Não usar `napi_test` dentro da sandbox nesta task. /  / O piloto deve provar apenas: /  / - isolamento; / - local WRITE; / - comandos locais aprovados; / - handoff; / - provas negativas. /  / Comandos permitidos podem incluir: /  / ```text / php / composer / git local / composer lint / composer analyse / ``` /  / quando aplicável. /  / Execução de testes dependentes de PostgreSQL continua pelo fluxo atual e serializado. /  / Banco próprio para workers isolados fica como eixo futuro e não deve entrar silenciosamente neste escopo. /  / --- /  / ## Decisão adicional — relação com a arquitetura futura de release /  / Registrar explicitamente que o WSL2 desta task não faz parte do desenho de deploy/release do NAPI. /  / Uma futura arquitetura envolvendo: /  / ```text / GitHub / → artifact/package/image / → Oracle VM / → controlled release/update mechanism / ``` /  / é uma preocupação de Platform / Release Engineering e deve ser tratada em task própria. /  / O runtime de workers de engenharia e o runtime de produção devem permanecer separados. /  / Não colocar worker autônomo de desenvolvimento dentro do mesmo ambiente que possui autoridade de produção. /  / --- /  / ## Critério arquitetural adicional /  / Ao final do AGENT-INFRA-02, quero que o handoff responda explicitamente: /  / ```text / Which security properties were proven? /  / Which properties depend specifically on WSL2? /  / Which properties are portable to another sandbox runtime? /  / What would be required to replace WSL2 later? / ``` /  / A meta é sair desta task com um **Isolation Contract** reutilizável, não com dependência arquitetural em WSL. /  / --- /  / ## Ordem autorizada /  / Pode seguir com: /  / ```text / 1. Engineering Specialist / 2. Platform / Release Engineer implementation / 3. Pilots and negative proofs / 4. Quality Engineer / 5. Engineering Assurance / 6. Security Assurance / 7. Engineering Manager consolidation / ``` /  / Tudo em série conforme as regras atuais de recurso compartilhado. /  / Nenhum push, merge ou alteração remota pelo agente. /  / --- /  / ## Condição antes da instalação local /  / Antes de eu executar qualquer comando elevado ou reiniciar a máquina, me entregue apenas: /  / ```text / - comandos exatos; / - impacto esperado; / - se exige reboot; / - rollback/desinstalação; / - confirmação de que não altera produto nem produção. / ``` /  / Depois disso eu executo manualmente os passos que exigem administrador. /  / Com estas ressalvas, o AGENT-INFRA-02 está aprovado para implementação." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: D1 R3, Execution Class E2, Security Assurance E3; D2 WSL2 is the pilot isolation runtime and the first piloted runtime of the runtime-agnostic Isolation Contract ([EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract)); D3 dedicated, revocable, spend-limited provider key inside the sandbox, an accepted residual risk; D4 open egress with explicit probing of the host surface, no firewall change without the Owner; D5 the worker does not commit, patch hand-off; D6 Alethe WRITE only inside the pilot barrier, only for synthetic tasks, disabled again afterwards until Quality Engineering, Engineering Assurance and Security Assurance conclude, the Engineering Manager consolidates and the Owner decides ENG-FIND-042, without silently changing the pinned skill or its trust policy; D7 `.engineering/tooling/isolated-worker/`; D8 Appendix B stays, first extraction trigger already met, separate backlog item; D9 Codex divergence and ACL evidence recorded, no ACL change; D10 no `napi_test` in the sandbox. Additional decision, recorded explicitly: the WSL2 worker runtime of AGENT-INFRA-02 is not part of the NAPI deploy and release design; a future GitHub, artifact or image, Oracle VM and controlled update mechanism is a Platform / Release Engineering concern for its own task; engineering worker runtimes and the production runtime stay separate, and no autonomous development worker is placed in an environment that holds production authority. Authorized order: Engineering Specialist, Platform / Release Engineer implementation, pilots and negative proofs, Quality Engineer, Engineering Assurance, Security Assurance, Engineering Manager consolidation, in series; no push, merge or remote change by an agent. The handoff must answer: which security properties were proven, which depend on WSL2, which are portable, and what replacing WSL2 would require (answered in the AGENT-INFRA-02 hand-off and in [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) section 8) | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-041](ENGINEERING_FINDINGS.md#eng-find-041); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042) |
| 2026-12-16 | AGENT-INFRA-02, amendment to D3 (provider credential), in the Engineering Owner's words: "A interface atual do Claude Console foi conferida. /  / A nova chave está vinculada à service account dedicada do `napi-worker`, porém o Console continua mostrando: /  / ```text / Scope: Organization / ``` /  / Portanto, não há evidência de que a UI atual ofereça uma API key cujo próprio escopo seja tecnicamente restrito a um único workspace. /  / Não vamos continuar recriando chaves esperando obter uma propriedade que o Console não está oferecendo. /  / Aprovo a alternativa **(b)**: /  / ```text / dedicated service account / + / dedicated API key / + / dedicated workspace / + / anthropic-workspace-id header / ``` /  / O launcher pode passar o workspace explicitamente através de: /  / ```text / ANTHROPIC_CUSTOM_HEADERS / ``` /  / ou mecanismo equivalente suportado pelo CLI. /  / Registrar como risco residual: /  / > a API key continua sendo organization-scoped; o workspace é selecionado na requisição. Portanto, se a chave for exposta, a restrição ao workspace não é garantida pela própria chave. /  / Mitigações obrigatórias: /  / - service account exclusiva para o `napi-worker`; / - chave exclusiva para esse worker; / - chave armazenada somente dentro da sandbox; / - expiração curta; / - workspace dedicado; / - spend limit do workspace; / - nenhuma outra credencial Anthropic dentro da sandbox; / - chave revogável e rotacionável; / - nenhuma chave impressa em logs ou handoffs. /  / Também registrar no AGENT-INFRA-02 que esta é uma limitação do mecanismo de credenciais disponível no Console atual, não uma propriedade desejada do Isolation Contract. /  / Pode implementar o header de workspace e repetir o piloto." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: amendment to D3 of the 2026-12-16 AGENT-INFRA-02 decision. The current Claude Console offers only organization-scoped keys, so the provider credential is a dedicated service account, a dedicated key and a dedicated workspace, with the workspace selected per request by the `anthropic-workspace-id` header (launcher, `ANTHROPIC_CUSTOM_HEADERS`). Residual risk recorded: the key stays organization-scoped, so its exposure does not guarantee the workspace restriction. This is a limitation of the credential mechanism of the current Console, not a property of the Isolation Contract | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-16 | AGENT-INFRA-02, provider credit for the pilot (option (a)), in the Engineering Owner's words: "Aprovo a opção **(a)**. /  / Para o AGENT-INFRA-02, quero manter a credencial dedicada da API e adicionar apenas o crédito mínimo necessário para concluir o piloto sintético. /  / A decisão é motivada por segurança e isolamento, não por preferência de billing. /  / O objetivo desta task é provar: /  / ```text id="mpqu3d" / Rafael identity /         ≠ / isolated worker identity / ``` /  / Portanto, não quero utilizar nesta fase: /  / ```text id="ymw71e" / claude setup-token / personal Claude account token / personal subscription identity / ``` /  / dentro da sandbox. /  / Embora isso possa reaproveitar a assinatura existente, introduziria novamente uma identidade pessoal privilegiada no ambiente que estamos tentando isolar. /  / ## Credencial aprovada para o piloto /  / Manter: /  / ```text id="d7t7k6" / dedicated service account / + / dedicated API key / + / dedicated workspace / + / anthropic-workspace-id / + / workspace spend limit / ``` /  / A chave nova já demonstrou que: /  / - é aceita pela API; / - o workspace header é aceito; / - a falha atual é exclusivamente por falta de saldo da organização da API. /  / Portanto, não alterar novamente o mecanismo de autenticação. /  / ## Billing /  / Vou adicionar um crédito mínimo à organização da API. /  / Manter o limite de gasto do workspace o mais baixo possível, suficiente apenas para: /  / ```text id="6xasrt" / Haiku / + / synthetic WRITE task / + / bounded execution / + / timeout / ``` /  / A intenção é concluir a prova end-to-end com custo mínimo. /  / Não aumentar limites automaticamente caso o worker ultrapasse o esperado. /  / Se o piloto atingir o limite ou consumir de forma anormal, interromper e apresentar a evidência antes de continuar. /  / ## Critério de segurança /  / A credencial dedicada do provider continua sendo o único secret necessário ao worker. /  / Ela: /  / - não dá acesso ao GitHub; / - não dá acesso à produção; / - não dá acesso à workstation; / - não substitui o Isolation Contract; / - não deve ser repassada para processos filhos desnecessariamente; / - não deve aparecer em logs, transcripts, patches ou handoffs. /  / O piloto deve continuar verificando que a chave não é exposta além do processo que realmente precisa dela. /  / ## Opção sem modelo /  / A opção **(b)** continua válida apenas como fallback técnico. /  / Se houver um problema independente de billing/provider, um worker determinístico pode ser usado para provar: /  / - lançamento pela Alethe; / - execução via `wsl.exe -u worker`; / - escrita no workspace isolado; / - geração de patch; / - ausência de alteração no checkout principal. /  / Mas essa prova não substitui o critério end-to-end do AGENT-INFRA-02. /  / Para considerar a integração completa validada, quero ao menos uma execução real com modelo dentro da sandbox. /  / ## Assinatura pessoal no futuro /  / Não estou proibindo o uso da assinatura pessoal do Claude em todo o Engineering System. /  / Depois do AGENT-INFRA-02, a Execution Advisory poderá avaliar dois caminhos distintos: /  / ```text id="p4oc5c" / trusted / interactive execution / → subscription-backed Claude Code /  / isolated autonomous worker / → dedicated API/service identity / ``` /  / Isso deve ser uma decisão futura baseada em: /  / - custo; / - isolamento; / - autonomia; / - risco; / - necessidade da task. /  / Não misturar essa discussão com o objetivo atual do piloto. /  / ## Próximo passo /  / Após o crédito mínimo ser adicionado: /  / 1. repetir o teste rápido da API; / 2. confirmar autenticação e workspace; / 3. executar o piloto sintético WRITE via Alethe; / 4. manter timeout; / 5. registrar tokens/custo/duração; / 6. verificar exposição da credencial; / 7. seguir para QE; / 8. depois EA; / 9. depois SA. /  / Se o modelo executar normalmente dentro da barreira, prosseguir conforme o fluxo aprovado. /  / Se surgir qualquer necessidade de ampliar credenciais, limites ou autoridade, parar e voltar para decisão. /  / Pode prosseguir dessa forma. /  /  /  / O CREDITO JA FOI INCLUIDO TAMBÉM PODE DAR CONTINUIDADE TOTAL" Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: the pilot keeps the authentication mechanism unchanged (dedicated service account, key and workspace, `anthropic-workspace-id` header); a minimal API credit is added and the workspace spend limit stays as low as possible, only enough for a bounded, time-limited synthetic Haiku WRITE task; no personal or subscription token enters the sandbox; limits are never raised automatically and abnormal consumption stops the pilot for a decision; the model-free worker is only a technical fallback and does not satisfy the end-to-end criterion, which needs at least one real model run inside the sandbox; a future choice between subscription-backed trusted execution and a dedicated identity for isolated workers is out of scope of this task | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-16 | AGENT-INFRA-02, Option A after the third Security Assurance objection on the same points (SA-1 patch pre-apply checks, SA-2 persistence), and the residual rule for same-class findings, in the Engineering Owner's words: "Aprovo a **Opção A** para o AGENT-INFRA-02. /  / Pode aplicar: /  / - correção do R1-bis com allowlist de caracteres para paths/patches; / - correção do R2-bis cobrindo `~/.bash_aliases` e `~/.bash_completion`; / - inclusão de `.npmrc` na proteção aplicável; / - uso de `--exec` nos comandos de hand-off; / - conferência pontual dessas mudanças pela Security Assurance. /  / Não é necessário reiniciar um ciclo completo QE → EA → SA se o diff permanecer estritamente limitado a essas correções e documentação associada. /  / ## Regra para novos achados da mesma classe /  / Aceito que novos achados **da mesma classe já identificada** possam ser registrados como risco residual deste piloto, sem bloquear automaticamente o fechamento. /  / Porém, isso só vale quando: /  / ```text / - o mecanismo raiz já é conhecido; / - o impacto não ultrapassa o impacto residual já documentado; / - o achado não cria nova autoridade; / - o achado não rompe um controle principal do Isolation Contract. / ``` /  / Não tratar como residual automático qualquer achado que permita: /  / - alteração não supervisionada do checkout do host; / - execução de código no Windows/host; / - acesso a credenciais ou secrets; / - persistência que sobreviva ao mecanismo de reimportação previsto; / - bypass material da leitura integral do patch; / - escalada para root/CAP_NET_ADMIN; / - acesso remoto/produção; / - qualquer nova classe de escape da sandbox. /  / Nesses casos: /  / ```text / ENG-FIND-042 reopens / remains blocking / → Security Assurance / → Engineering Owner decision / ``` /  / ## R1-bis /  / A allowlist de caracteres é aprovada como correção preferida. /  / Ela é melhor que tentar enumerar aliases 8.3 individualmente, porque bloqueia a classe de representação problemática e já demonstrou zero falsos positivos sobre os arquivos versionados atuais. /  / Não alterar configuração 8.3 do drive do host. /  / ## R2-bis /  / A correção dos arquivos carregados pelo shell é aprovada. /  / O manifesto continua sendo um controle manual e, portanto, não deve ser apresentado como prova de completude. /  / A documentação deve declarar explicitamente: /  / ```text / manifest coverage is not exhaustive / ``` /  / e a inspeção integral do patch continua obrigatória. /  / ## Limite do piloto /  / Para esta V1/V2 pilot: /  / ```text / synthetic + supervised WRITE / ``` /  / o risco residual é aceitável se as correções acima passarem pela SA. /  / Antes de permitir: /  / ```text / real product work / unattended execution / long-lived sandbox state / ``` /  / quero uma nova avaliação. /  / Nesse estágio devemos reconsiderar pelo menos: /  / - reimportação/limpeza por sessão ou por task; / - HOME efêmero; / - workspace efêmero; / - sandbox descartável; / - controles externos ao guest quando disponíveis. /  / Portanto, um PASS deste piloto não significa que a sandbox atual já está autorizada para execução autônoma irrestrita. /  / ## Chave / provider /  / Antes da decisão final sobre o estado do ENG-FIND-042, registrar as evidências pedidas pela SA: /  / - custo real da execução; / - tokens utilizados; / - data de expiração da chave; / - limite de gasto do workspace; / - confirmação de recarga automática desligada; / - saldo mantido no mínimo operacional; / - service account sem papel administrativo; / - presença ou ausência de dados sensíveis nos demais workspaces da organização. /  / Não colocar valores secretos no hand-off. /  / Esses dados servem para medir o impacto caso a credencial dedicada seja comprometida. /  / ## Fechamento /  / Depois das duas correções: /  / ```text / Security Assurance / → targeted verification / → final verdict / → Engineering Manager consolidation / → Engineering Owner decision on ENG-FIND-042 / ``` /  / Se a SA confirmar as correções e não encontrar nova classe de escape, pode consolidar o AGENT-INFRA-02 como: /  / ```text / PILOT PASS / ``` /  / ou: /  / ```text / PILOT PASS WITH LIMITATIONS / ``` /  / conforme os riscos residuais documentados. /  / A Opção A está aprovada." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: apply the R1-bis character allowlist on patch paths, neutralize `~/.bash_aliases` and `~/.bash_completion`, add `.npmrc`, use `--exec` in the hand-off commands, with a targeted Security Assurance check instead of a full loop; a new finding of an already identified class may be recorded as a pilot residual only under the four listed conditions, and never when it allows the listed effects (host checkout change, host code execution, credential access, persistence surviving re-import, material bypass of whole-patch review, root or CAP_NET_ADMIN, remote or production access, a new escape class); the documentation states that manifest coverage is not exhaustive; the pilot scope is synthetic and supervised WRITE, and real product work, unattended execution or long-lived sandbox state need a new evaluation; the provider-credential evidence is recorded before the ENG-FIND-042 decision, without secret values | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-16 | AGENT-INFRA-02, fix of finding R15-1 (binary hunks and control characters defeating whole-patch review), in the Engineering Owner's words: "Aprovo a correção do R15-1, pode seguir" Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: the patch is generated without `--binary` and a third pre-apply step rejects binary hunks and control, bidi and CR characters, followed by a targeted Security Assurance check | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-16 | AGENT-INFRA-02, fix of finding R16-1 (U+2028/U+2029 and other invisible characters) and the refined residual rule, in the Engineering Owner's words: "Aprovo a **Opção A** para o R16-1. /  / A evidência confirma que `U+2028` e `U+2029` pertencem à mesma classe já identificada no R15-1: /  / ```text / visual representation / ≠ / interpreter semantics / ``` /  / e, neste caso específico, podem alterar a execução de JavaScript de forma escondida de quem lê o patch. /  / Portanto, autoriza-se estender a terceira checagem para rejeitar também: /  / - C1 controls; / - zero-width characters definidos pela implementação; / - LRM/RLM; / - U+2028; / - U+2029; / - word joiner; / - BOM; / - ALM; / - Unicode tag characters. /  / A Security Assurance deve fazer apenas uma **verificação pontual** dessa alteração. /  / Não é necessário reiniciar QE → EA → SA desde o início se o diff permanecer restrito a essa correção e à documentação associada. /  / ## Limite para classificação como risco residual /  / A regra anterior continua, mas com este refinamento: /  / Um caractere ou representação pode ser tratado como residual da mesma classe somente quando: /  / ```text / - não altera parsing; / - não altera tokenização; / - não altera controle de fluxo; / - não transforma comentário em código; / - não permite execução oculta; / - não esconde conteúdo executável do patch review; / - não cria nova persistência ou autoridade. / ``` /  / Se qualquer novo caractere Unicode produzir diferença entre: /  / ```text / what the reviewer sees / ``` /  / e: /  / ```text / what the interpreter executes / ``` /  / isso continua sendo **bloqueante** e deve voltar para Security Assurance, mesmo que pertença conceitualmente à mesma família de Unicode/display ambiguity. /  / ## Allowlist estrutural /  / Não implementar a Opção B nesta task. /  / Uma allowlist estrutural de conteúdo é uma mudança mais ampla e pode gerar falsos positivos relevantes, já que o repositório utiliza legitimamente Unicode em código e documentação. /  / Porém, registrar explicitamente como condição antes de: /  / ```text / real product WRITE / unattended WRITE / long-lived autonomous WRITE / ``` /  / uma nova avaliação entre: /  / ```text / denylist hardening / vs / content allowlist / normalization policy / ``` /  / A existência de mais uma evasão Unicode deve pesar nessa decisão futura. /  / ## Estado esperado após a correção /  / Se a SA confirmar: /  / - U+2028/U+2029 bloqueados; / - C1/tag/invisible characters previstos bloqueados; / - evasões anteriores ainda bloqueadas; / - nenhuma nova classe de escape encontrada; /  / o resultado esperado do AGENT-INFRA-02 é: /  / ```text / PILOT PASS WITH LIMITATIONS / ``` /  / restrito a: /  / ```text / synthetic / + / supervised / + / reviewed WRITE / ``` /  / Não interpretar esse verdict como autorização para trabalho real de produto ou execução autônoma irrestrita. /  / ## ENG-FIND-042 /  / O finding permanece dependente da decisão final do Engineering Owner. /  / Antes do fechamento, ainda devem constar as evidências da credencial do provider: /  / - custo real da execução; / - tokens usados; / - data de expiração da chave; / - limite do workspace; / - recarga automática desligada; / - saldo mínimo; / - service account sem papel administrativo; / - existência ou não de dados sensíveis em outros workspaces. /  / Sem valores secretos. /  / Com essas condições, a Opção A está aprovada." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: the third step also rejects C1 controls, zero-width characters, LRM/RLM, U+2028, U+2029, word joiner, BOM, ALM and tag characters; a character is a same-class residual only if it changes neither parsing, tokenization nor control flow, turns no comment into code, allows no hidden execution, hides no executable content from patch review and creates no persistence or authority, and any difference between what the reviewer sees and what the interpreter executes stays blocking; no structural content allowlist in this task, but before real product, unattended or long-lived autonomous WRITE a new evaluation of denylist hardening versus a content allowlist or normalization policy is required; the expected verdict is PILOT PASS WITH LIMITATIONS restricted to synthetic, supervised and reviewed WRITE, not an authorization for real product work or unrestricted autonomous execution | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-17 | AGENT-INFRA-02, fix of finding R17-1 (invisible, space-like and homoglyph characters merging into identifiers), Option B, in the Engineering Owner's words: "Aprovo a Opção B, pode continuar e me comunicar quando acabar." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: Option B as presented by the Engineering Manager, that is the third-step denylist is extended (including homoglyph script ranges, which the Owner confirmed as blocking) and a mandatory fourth step lists every non-ASCII code point on added lines by Unicode name for the reviewer to account for, without rejecting by itself; the Engineering Manager then applied the Security Assurance follow-up fixes to that fourth step (all files except Markdown; ambiguous patch headers rejected) as corrections of the approved step, recorded in the AGENT-INFRA-02 hand-off | [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-17 | AGENT-INFRA-02 close-out (result PILOT PASS WITH LIMITATIONS) and the next stage, a first real product supervised WRITE pilot, in the Engineering Owner's words: "O PR e o merge do AGENT-INFRA-02 foram concluídos, com os checks verdes. /  / Pode mover o card **AGENT-INFRA-02** para **Concluído**, registrando o resultado final como: /  / ```text / PILOT PASS WITH LIMITATIONS / ``` /  / O piloto comprovou capacidade de `WRITE` sintético, supervisionado e revisado dentro do Isolation Contract. /  / Mantenha, porém: /  / ```text / ENG-FIND-042 = OPEN / ``` /  / Antes de qualquer decisão de fechamento desse finding, conclua ainda: /  / 1. os dados não secretos da credencial do provider: /    - custo e tokens da execução; /    - data de expiração; /    - limite de gasto do workspace; /    - recarga automática desligada; /    - saldo mínimo; /    - confirmação de que a service account não possui papel administrativo; /    - existência ou não de dados sensíveis em outros workspaces; /  / 2. uma conferência pontual da Security Assurance sobre os dois últimos hardenings da rodada 20: /    - rejeição de nomes entre aspas nos headers de patch; /    - proteção de `CLAUDE.local.md`, `AGENTS.override.md` e `GEMINI.md`. /  / Não é necessário reabrir um ciclo completo de QE → EA → SA para essas duas conferências. /  / ## Próximo estágio /  / Considero que já temos evidência suficiente para evoluir do: /  / ```text / synthetic supervised WRITE / ``` /  / para um primeiro: /  / ```text / real product supervised WRITE / ``` /  / Essa evolução não significa liberar WRITE irrestrito ou autônomo. /  / Quero que o próximo uso real continue: /  / - explicitamente autorizado por task; / - supervisionado pelo Engineering Manager; / - com Execution Advisory; / - com escopo pequeno e reversível; / - com sandbox revalidada antes da execução; / - com patch integralmente revisado antes de aplicação; / - sem commit pelo worker; / - sem push ou merge pelo worker; / - com QE, EA e SA conforme o Risk Level da task; / - com métricas registradas no Execution History. /  / Alethe WRITE continua desligado como comportamento geral. /  / A autorização é apenas para uma primeira task de produto escolhida especificamente como piloto supervisionado. /  / ## Limites que continuam válidos /  / Ainda não estão autorizados: /  / ```text / unattended WRITE / long-lived autonomous WRITE / persistent autonomous sandbox state / direct product commit by worker / remote integration authority / ``` /  / Também permanece obrigatória, antes de qualquer etapa autônoma ou sem supervisão, a reavaliação de: /  / - HOME efêmero; / - workspace efêmero; / - sandbox descartável ou reimportada por task/sessão; / - controles externos ao guest; / - política estrutural de Unicode: denylist versus allowlist/normalização. /  / As três evasões Unicode encontradas no piloto devem ser tratadas como evidência favorável a uma solução estrutural antes de autonomia maior. /  / Com isso, encerre administrativamente o AGENT-INFRA-02 e prepare o próximo estágio sem iniciá-lo até a definição da task de produto que será usada como primeiro piloto de `real product supervised WRITE`." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: AGENT-INFRA-02 closes as PILOT PASS WITH LIMITATIONS (synthetic, supervised and reviewed WRITE inside the Isolation Contract); ENG-FIND-042 stays OPEN, and before any closure decision the non-secret provider-credential evidence is recorded and Security Assurance spot-checks the two round-20 hardenings, without a full QE, EA and SA cycle; one first real product task, chosen specifically as a supervised pilot, may run as Alethe WRITE under the listed conditions, which the Engineering Manager copied into EXECUTION_MATRIX §5; Alethe WRITE stays disabled as general behavior; unattended, long-lived autonomous, persistent autonomous sandbox state, direct product commit by a worker and remote integration authority stay unauthorized; the listed re-evaluation stays mandatory before any autonomous or unattended stage, with the three Unicode evasions counting as evidence for a structural solution; the next stage is prepared but not started until the Owner defines the product task | [EXECUTION_MATRIX.md §5](EXECUTION_MATRIX.md#5-worker-authority); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |
| 2026-12-17 | AGENT-INFRA-02 close-out confirmation (the close-out as the new evaluation for one real product supervised task, re-import before it, synthetic runs restricted), in the Engineering Owner's words: "Aprovo as três recomendações. /  / ## 1. Closeout como nova avaliação para uma única task supervisionada /  / Confirmo explicitamente que a decisão de encerramento do AGENT-INFRA-02 constitui a **nova avaliação exigida pela Opção A e pelo R16-1**, exclusivamente para permitir o primeiro: /  / ```text / real product supervised WRITE / ``` /  / Essa autorização vale para **uma única task de produto**, ainda a ser escolhida e formalmente enquadrada no AGENT-INFRA-03. /  / Ela não autoriza: /  / ```text / general product WRITE / unattended WRITE / autonomous WRITE / long-lived WRITE sessions / persistent sandbox reuse across tasks / ``` /  / Portanto, alinhe o README e a documentação aplicável para remover a ambiguidade entre a regra anterior e a decisão de closeout. /  / A interpretação oficial passa a ser: /  / ```text / synthetic supervised WRITE /         ↓ / AGENT-INFRA-02 closeout + new evaluation /         ↓ / one real product supervised WRITE task /         ↓ / new evidence /         ↓ / future decision / ``` /  / Antes de qualquer etapa autônoma, sem supervisão ou de longa duração, continuam obrigatórias novas avaliações de: /  / - HOME efêmero; / - workspace efêmero; / - sandbox descartável; / - controles externos ao guest; / - política estrutural de Unicode; / - persistence boundaries. /  / ## 2. Reimportação da sandbox antes do piloto real /  / Aprovo e mantenho a regra já existente em §5.1: /  / ```text / non-synthetic session / → clean/re-imported sandbox / ``` /  / Antes do primeiro piloto de produto: /  / - reimporte a distro; / - reprovisione o runtime; / - gere/use nova credencial dedicada; / - revalide o Isolation Contract; / - repita os probes mínimos necessários antes do WRITE real. /  / Não usar apenas o estado acumulado das sessões sintéticas. /  / O motivo é exatamente o registrado: qualquer persistência fora do manifesto durante os testes anteriores não deve atravessar a fronteira para trabalho real de produto. /  / O custo operacional adicional é aceitável neste primeiro piloto. /  / ## 3. Execuções sintéticas /  / Aprovo restringir execuções sintéticas. /  / Até o AGENT-INFRA-03: /  / ```text / Alethe WRITE synthetic / ≠ / free-standing capability / ``` /  / Execuções sintéticas só estão autorizadas quando fizerem parte da: /  / ```text / sandbox revalidation / + / product-pilot preparation / ``` /  / da task AGENT-INFRA-03. /  / Não usar a conclusão do AGENT-INFRA-02 como autorização para rodar workers WRITE sintéticos de forma independente. /  / ## ENG-FIND-042 /  / Permanece: /  / ```text / OPEN / ``` /  / A conferência pontual da Security Assurance sobre os dois hardenings da rodada 20 está concluída com PASS. /  / Falta apenas consolidar os dados não secretos da credencial/provider: /  / - custo da execução; / - tokens utilizados; / - data de expiração da chave; / - limite de gasto do workspace; / - confirmação de recarga automática desligada; / - saldo mínimo; / - confirmação de que a service account não possui papel administrativo; / - existência ou não de dados sensíveis nos demais workspaces. /  / Esses dados são necessários antes da decisão final sobre o ENG-FIND-042. /  / ## AGENT-INFRA-03 /  / O card pode permanecer: /  / ```text / Backlog / Prepared / Not Started / ``` /  / até a escolha da task de produto. /  / Quando a task for escolhida, ela deve passar normalmente por: /  / ```text / Engineering Manager framing / → Risk classification / → Execution Advisory / → Specialist consultation if useful / → sandbox re-import/revalidation / → supervised real-product WRITE / → full patch review / → QE / → EA / → SA when required / → Engineering Owner / ``` /  / O AGENT-INFRA-03 será o primeiro experimento real da capability, não uma liberação geral da capability. /  / Com essas condições, as três recomendações estão aprovadas." Recorder's note: line breaks of the Owner's text collapsed to fit the table (each line break is replaced by the three characters " / ", so a blank line shows as two slashes; every other character is as written; the quotation marks around the text are the Recorder's). Recorder's summary, not the Owner's text: the close-out decision above is the new evaluation that the Option A and R16-1 decisions required before real product WRITE, only for one product task to be framed in AGENT-INFRA-03; it authorizes no general, unattended, autonomous or long-lived WRITE and no sandbox reuse across tasks; before that task the distro is re-imported, the runtime re-provisioned with a new dedicated credential, the Isolation Contract re-validated and the minimum probes repeated; synthetic Alethe WRITE runs are allowed only as part of that task's sandbox re-validation and preparation; ENG-FIND-042 stays OPEN pending the provider-credential evidence; the README and EXECUTION_MATRIX §5 were aligned | [EXECUTION_MATRIX.md §5](EXECUTION_MATRIX.md#5-worker-authority); [ENG-FIND-042](ENGINEERING_FINDINGS.md#eng-find-042); [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md) |

## 14. Open governance questions

Tracked in [ENGINEERING_FINDINGS.md](ENGINEERING_FINDINGS.md) with
"Requires Human Decision: YES". Most relevant to agent autonomy:
ENG-FIND-002 (migrations at container start). ENG-FIND-001 (CI) was
resolved on 2026-12-09: its check is required on `main`.
