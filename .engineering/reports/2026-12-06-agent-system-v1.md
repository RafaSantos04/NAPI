# Report — Agent System V1

> 2026-12-06 · branch `main`, base commit `589eec4` · Engineering System work
> only. This report is history, not authority
> ([GOVERNANCE.md §1](../management/GOVERNANCE.md#1-one-engineering-system-several-agent-adapters)).
> It follows the [governance consolidation](2026-12-06-governance-consolidation.md)
> of the same day.

## 1. Scope

Goal: create NAPI's first agent team on top of the consolidated Engineering
System. One Engineering System, multiple specialized roles.

**Allowed:** `.engineering/**`. The Constitution, only for the amendment of
ENG-FIND-028 explicitly approved by the Engineering Owner.

**Not touched:** `app/`, `bootstrap/`, `config/`, `database/`, `resources/`,
`routes/`, `tests/`, `docs/`, `Dockerfile`, `compose.yaml`, `composer.json`,
`package.json`, `CLAUDE.md`, `AGENTS.md`, `.gitignore`. No feature was
implemented.

**Read before changing anything:** the Constitution; `GOVERNANCE`,
`RISK_MATRIX`, `ESCALATION_MATRIX`, `WORKFLOW`, `QUALITY_GATES`,
`SECURITY_BASELINE`, `ENGINEERING_FINDINGS`; the eight architecture maps;
`CLAUDE.md` and `AGENTS.md`. For the simulation only:
`docs/product/phases/p4-assessments.md` and ADR-0015.

Files:

| File | Change |
|---|---|
| `constitution/ENGINEERING_CONSTITUTION.md` | §4 ten levels; §5 amendment record |
| `management/HANDOFF_PROTOCOL.md` | new |
| `agents/engineering-manager.md` | new |
| `agents/backend-engineer.md` | new |
| `agents/quality-engineer.md` | new |
| `agents/engineering-assurance.md` | new |
| `agents/security-assurance.md` | new |
| `agents/platform-release-engineer.md` | new |
| `management/GOVERNANCE.md` | layout, §2 Level 7–8, §2.1, §7, §7.3, §13 decisions, §14 |
| `management/WORKFLOW.md` | header; Quality Engineering output uses the verdicts; §3 points to the protocol; §5 loops; §7 rewritten as "Roles and instances" |
| `management/RISK_MATRIX.md` | header; §4 assurance and R0/R1 independent check name the roles |
| `management/ESCALATION_MATRIX.md` | header; "Quality Engineering FAIL" → "CHANGES REQUESTED" |
| `management/QUALITY_GATES.md` | assurance rows name their roles |
| `management/ENGINEERING_FINDINGS.md` | ENG-FIND-028 resolved; ENG-FIND-030 and 031 added |
| `reports/2026-12-06-agent-system-v1.md` | this report |

## 2. Constitution Amendment

**What changed.** §4 "Conflict Resolution" lists ten levels instead of nine.
The former level 5 "Project/domain documentation" stays as level 5, and
"Engineering architecture maps" becomes level 6. The levels after it move
down by one, with the same wording. Two sentences were added under the list:
maps never outrank the levels above them, and Governance §2 lists the
documents of each level. §5 now records the amendment with its date and
approval.

**Why.** ENG-FIND-028: Governance §2 used ten levels and the Constitution
nine. The order was already compatible, so no outcome changes. The
Engineering Owner approved the amendment explicitly. Constitution §5
requires that approval and requires the change to be recorded. It is
recorded in Governance §13, in ENG-FIND-028 and in the Constitution itself.

**What did not change.** ENG-001 to ENG-012, §1, §2, §3 and the wording of
the nine original levels. "Approved Architecture Decisions" keeps its
wording. Governance §2 says which ADRs count (*Accepted*, plus decisions
marked as confirmed). Governance §2.1 now says that the Constitution's text
wins where the wording of the two differs.

## 3. Handoff Protocol

[HANDOFF_PROTOCOL.md](../management/HANDOFF_PROTOCOL.md) is the contract
between roles. It formalizes the hand-off package of WORKFLOW §3.

| Section | Content |
|---|---|
| Format | HANDOFF: Task, From, To, Risk Level, Workflow State, Verdict, Scope (In/Out), Work Performed, Files / Areas Affected, Decisions Made (each with its authority), Assumptions, Evidence (including "Not run"), Quality Gates (each gate), Findings / Known Concerns, Escalations, Requested Action |
| Field rules | Nine critical fields can never be `None`. Other fields say `None` explicitly. No field is omitted |
| Rules | Incomplete handoffs go back. Evidence is not verification. No success without evidence, no hidden failure, no secret values. Concise |
| Routing | Each verdict or event, and the role it goes to. The loops follow WORKFLOW §5 |
| Review handoffs | Checks / refutation attempts and a mandatory "Not reviewed" list |
| Role status | The short ROLE STATUS format for progress between handoffs |
| Where handoffs live | Passed as input to the next instance. What must survive goes into versioned documents. The implementer writes the Engineering Gate table; the Engineering Manager quotes the verdicts in the delivery report. No handoff files in the repository |

Verdicts: only PASS, PASS WITH NOTES, CHANGES REQUESTED and BLOCKED —
DECISION REQUIRED (Governance §7.3). Quality Engineering now uses the same
four. The old "PASS / FAIL" of WORKFLOW and ESCALATION_MATRIX was aligned.

## 4. Agent Roles Created

Each role has the same twelve sections: Identity & Mission; Scope &
Non-Goals; Authority & Allowed Decisions; Forbidden Decisions; Security &
Data Boundaries; Required Reading & Context; Execution & Implementation
Protocol; Testing & Required Evidence; Failure Handling & Rollback Protocol;
State & Memory Hygiene; Definition of Done; Handoff & Output Contract. Each
opens with the same Level 8 statement and the same "Role ≠ instance"
paragraph. There are no per-instance files.

| Role | Responsibility | Is not |
|---|---|---|
| [Engineering Manager](../agents/engineering-manager.md) | Frames the task, classifies the risk, routes, controls state, checks handoffs, tracks findings, escalates, writes the final report and the grouped commit commands | An implementer, a reviewer or an approver |
| [Backend Engineer](../agents/backend-engineer.md) | Implements approved backend behavior in the existing architecture (Actions, FormRequests, DTOs, Policies, Resources, events, audit, Pest) | The author of product intent or architecture |
| [Quality Engineer](../agents/quality-engineer.md) | Reviews behavior independently and tries to refute it; until CI exists, runs the gates on the state it verifies | A product-code fixer; Engineering Assurance |
| [Engineering Assurance](../agents/engineering-assurance.md) | Adversarial engineering review: correctness, architecture, coupling, complexity, over- and underengineering, documentation, evidence. Successor of the legacy JUDGE | A fixer; Security Assurance |
| [Security Assurance](../agents/security-assurance.md) | Verifies the security boundaries the change touches, with the maps as source | A fixer; a risk acceptor |
| [Platform / Release Engineer](../agents/platform-release-engineer.md) | Implements approved CI, Docker, runtime, scheduler, migration-process and release-gate changes. Narrow autonomy; knows ENG-FIND-001 and 002 | A decider of infrastructure; an operator of production |

Not created: frontend, data, DevOps and product roles. Their absence is
intentional: no concrete need exists yet (Engineering Gate, Governance §5).
It is recorded in Governance §13.

Size: 200 to 266 lines per role. Each role links to the authoritative
rules and does not copy them.

## 5. Authority Review

Checked across the Constitution, Governance, Risk Matrix, Escalation Matrix,
Workflow, the Handoff Protocol and the six roles.

| Check | Result |
|---|---|
| 1. No role has more authority than Governance | Holds. Each role is Level 8 and states that the higher level wins. Approval, risk acceptance, release authority and Constitution changes stay with the Engineering Owner. No role may commit or push (Governance §10, unchanged) |
| 2. Risk Matrix read the same way | Holds. Implementers: R0/R1 autonomous, R2 inside the approved design with review before merge, R3 after Owner approval of semantic changes, R4 never. Reviewers may raise the level. Nobody may lower it to avoid a review; the Engineering Manager lowers it only with a written reason (RISK_MATRIX §1) |
| 3. Escalation Matrix consistent | Holds after one fix: "Quality Engineering FAIL" became CHANGES REQUESTED. Every role uses the report of ESCALATION_MATRIX §4 and the loop limit of §3. No role sets its own retry number |
| 4. Verdicts equal | Holds. The four verdicts everywhere, including Quality Engineering |
| 5. Handoff fields consistent | Holds. Every role's §12 points to the same protocol and ROLE STATUS |
| 6. Independent review preserved | Holds. See §6 |
| 7. Security boundaries coherent | Holds. Backend, Quality and Security Assurance describe authentication, authorization, IDOR/BOLA, tenant isolation, mass assignment, input validation, credential handling and privilege escalation from the same maps, with the same status codes (404 functional, 403 contextual, 409 invariant) |
| 8. No architecture invented | Holds. Roles cite existing patterns and ADRs. The two assignments that are new are assignments of existing stages to roles, not new rules: Automated Gates by the Quality Engineer until CI exists, and verdicts quoted in the report by the Engineering Manager |
| 9. No tool-specific rule | Holds. Roles say "The Backend Engineer must…". No assistant or product is named. `CLAUDE.md` and `AGENTS.md` stay the adapters |

Commit authority: unchanged. "Agents do not commit; they hand over grouped
commands" is preserved in every role. The Engineering Manager hands the
commands to the Engineering Owner. No ambiguity was found, so no finding was
needed.

## 6. Independence Review

How self-approval is prevented:

- **ENG-009 in every role.** No role reviews a change it implemented. Self
  Review is a stage, never an approval.
- **Separate verdicts.** A Quality Engineering verdict does not count as
  Engineering Assurance, and neither counts as Security Assurance
  (WORKFLOW §7). The same instance never does Engineering Assurance and
  Security Assurance on the same change (Governance §7.2).
- **Quality Engineer test additions** are part of the diff. Engineering
  Assurance reviews them at R2 and above; at R0–R1 they are checked at the
  Owner's integration. The Quality Engineer does not approve them alone.
- **Engineering Manager:** does not implement, review or approve, and cannot
  move a task to `APPROVED` without the required verdicts. When the
  implementing instance also frames the task, the classification is written
  and can be challenged (WORKFLOW §7).
- **Reviewers do not fix.** A fix goes back to the implementer. The loop then
  passes through Quality Engineering again when behavior may be affected.
- **Veto.** CHANGES REQUESTED and BLOCKED stop the work (Governance §7.3).
- **Final approval** is human: Engineering Owner review from R2, and at R3/R4
  decision points.

## 7. Simulation — P4-T03

Document-only. **Nothing was implemented.** The goal was to find
inconsistencies in the Agent System. Classifications below are hypotheses
of a simulated run, not decisions.

Task (from `docs/product/phases/p4-assessments.md`): **P4-T03 — transitions
through Actions and `napi_guard_assessment_history()`**.

### 7.1 Reading per role

| Role | Reads |
|---|---|
| Engineering Manager | Constitution, Governance, the Trello card; Risk / Escalation / Workflow / Handoff; P4 phase document; ADR-0015 (*Proposed*, six confirmed decisions), ADR-0012 (locks, archived ancestor); DOMAIN_MODEL §3.5 and §5; DATABASE §7, §9, §10, §12; open findings of the area |
| Backend Engineer | Constitution, Governance, handoff; ADR-0015 items 2 and 5–9 and 21; ADR-0012 items on lock order; DOMAIN_MODEL §3.5; DATABASE §9–10; TENANCY §9; ARCHITECTURE §6–7 (Action pattern, 409 mapping); siblings: `ApiSpecificationLifecycleException`, archive Actions, `ProjectTreeLock`, the T02 migration and `AssessmentIntegrityTest` |
| Quality Engineer | Constitution, Governance, handoff, diff; ADR-0015 items 5–9 and Security Impact; DATABASE §9; QUALITY_GATES; existing assessment tests |
| Engineering Assurance | Constitution, Governance, handoffs, diff; ADR-0015, ADR-0012; ARCHITECTURE §6; DATABASE §10; Governance §5 (Engineering Gate); open findings |
| Security Assurance | Constitution, Governance, handoffs, diff; SECURITY_BASELINE; TENANCY §3–4; DATABASE §9; ADR-0015 items 6, 8, 21 and Security Impact |
| Engineering Owner | final handoff and the escalations |

### 7.2 Probable classification (hypothesis)

**R3 — High.**

- **Why R3:** a new migration (trigger) and a sensitive lifecycle transition.
  "Assessment states" is an explicit R3 example. The Actions write tenant
  data under locks.
- **Not R4:** no new pattern (Actions with `match` on the enum; ADR-0015
  item 7 rules out a state-machine library), no destructive change, no new
  dependency.
- **Owner approval before implementation:** yes. The change introduces
  lifecycle semantics, and part of them rests on the unconfirmed text of a
  *Proposed* ADR (§7.4).
- **Security Assurance:** probably required. The Actions write tenant data,
  and `start` records the authorization to test. When unsure, the higher
  option applies (RISK_MATRIX §1).
- **Production impact:** the trigger migration reaches production at the
  next container start after integration (ENG-FIND-002).

### 7.3 Example handoffs (simulated)

Engineering Manager → Engineering Owner (escalation before implementation):

```text
HANDOFF

Task:            P4-T03 — Assessment transitions by Actions and napi_guard_assessment_history()
From:            Engineering Manager
To:              Engineering Owner
Risk Level:      R3 — new migration (trigger) and assessment lifecycle (RISK_MATRIX R3 examples)
Workflow State:  BLOCKED — DECISION REQUIRED
Verdict:         N/A

Scope
  In:   StartAssessment, CompleteAssessment, CancelAssessment; AssessmentLifecycleException (409);
        napi_guard_assessment_history() in a new migration; lock order of ADR-0015 item 8;
        archived ancestor → 409 (item 9); audit events of item 21 for these transitions
  Out:  permissions, Policy, API (T04); scope hash confirmation (T06); checklist (T07); JUDGE (T08)

Work Performed
  Framed the task; classified the risk; checked dependencies between T03, T06 and T07.

Files / Areas Affected
  None (framing only)

Decisions Made
  Trigger goes in a new migration — authority: GOVERNANCE §6.1 (T02 migration is merged)

Assumptions
  None

Evidence
  ADR-0015 item 5: start "cria o checklist"; complete requires "nenhum item do checklist pendente"
  ADR-0015 items 11, 21: start confirms authorized_scope_sha256 and audits the scope hash
  p4-assessments.md: checklist is T07, hash confirmation is T06

Quality Gates
  N/A: no code changed

Findings / Known Concerns
  ENG-FIND-030 — unconfirmed ADR-0015 text (items 6, 8, 21) has no written rank

Escalations
  APPROVAL REQUIRED — report below

Requested Action
  Approve the T03 approach and answer the sequencing question.
```

```text
Problem
  T03 implements start and complete, but their ADR conditions depend on T06 (scope hash)
  and T07 (checklist). Implementing them without those conditions means deciding an
  interim behavior that no document defines (ENG-007).

Evidence
  ADR-0015 items 5, 11, 21; p4-assessments.md task table.

Option A
  T03 implements the transitions without hash and checklist conditions; T06 and T07 add them.
  Benefits: follows the phase plan; no route exists until T04, so nothing is reachable.
  Risks: if T04 ships before T06/T07, the API can start without the hash and complete
  without a checklist, and production migrates on start (ENG-FIND-002).

Option B
  T03 includes the hash check, and complete is written against the checklist contract
  delivered later; or T04 does not expose start/complete until T06/T07.
  Benefits: no interim behavior ever reachable.
  Risks: changes the task split of the phase plan.

Recommendation
  A for T03, with the condition that start/complete are not exposed by T04 before T06
  and T07 are integrated.

Risk Level
  R3 — lifecycle semantics.

Required Decision
  Which interim behavior is approved for start and complete in T03, and does the
  ADR-0015 text beyond the six confirmed decisions bind T03?
```

Backend Engineer → Quality Engineer (after Owner approval, hypothetical):

```text
HANDOFF

Task:            P4-T03 — Assessment transitions …
From:            Backend Engineer
To:              Quality Engineer
Risk Level:      R3 — unchanged
Workflow State:  IN REVIEW
Verdict:         N/A

Scope
  In:   as approved by the Engineering Owner (Option A)
  Out:  T04, T06, T07

Work Performed
  Three Actions, lifecycle exception, guard trigger in a new migration, tests.

Files / Areas Affected
  app/Domain/Assessments/Actions/* — transitions
  app/Domain/Assessments/Exceptions/AssessmentLifecycleException.php — 409
  bootstrap/app.php — dontReport for the new exception
  database/migrations/<new>_guard_assessment_history.php — trigger
  tests/Feature/Assessments/* — lifecycle tests; AssessmentIntegrityTest — trigger by direct SQL
  docs/product/phases/p4-assessments.md — T03 section with Engineering Gate table

Decisions Made
  Lock order Project → Application → specification → Environment FOR SHARE, assessment FOR UPDATE
    — authority: ADR-0015 item 8, approved for T03 by the Engineering Owner

Assumptions
  None

Evidence
  php artisan test --compact tests/Feature/Assessments → <result>
  migrate / rollback --step=1 / migrate on napi_test → <result>

Quality Gates
  composer test:     <result>
  composer lint:     <result>
  composer analyse:  <result>
  other required:    migration up/rollback/re-run → <result>

Findings / Known Concerns
  Concurrent start (200 + 409) not provable with RefreshDatabase; manual check recorded

Escalations
  None

Requested Action
  Verify every state × transition, the trigger by direct SQL, and the archived-ancestor freeze.
```

Quality Engineer → Engineering Assurance (review handoff, abbreviated):

```text
Verdict:         PASS WITH NOTES
Evidence
  Checks / refutation attempts
    completed → start, cancelled → complete, … (all 8 forbidden pairs) → 409 → holds
    UPDATE status back to draft by direct SQL → trigger refuses → holds
    start outside the window, inactive responsible, archived Project → 409, no audit → holds
  Not reviewed
    HTTP-level tenant isolation — no route until T04
    real concurrency — manual check by the implementer, not reproduced
Quality Gates
  composer test / lint / analyse: run independently on this state → <results>
```

Engineering Assurance → Backend Engineer (hypothetical CHANGES REQUESTED,
to exercise the loop):

```text
Verdict:         CHANGES REQUESTED
Findings / Known Concerns
  Docs: DOMAIN_MODEL §5 still labels the assessment state machine "partially CONFIRMED";
  ENG-011 requires the map update in the same delivery
Requested Action
  Update the map; then Quality Engineer only if behavior changed (it did not), then Engineering Assurance.
```

Security Assurance → Engineering Manager: PASS WITH NOTES. Its "Not
reviewed" list includes route-level IDOR, which is deferred to T04, where
Security Assurance is again required. Engineering Manager → Engineering
Owner: the final handoff with the quoted verdicts and the grouped commit
commands. The Owner decides the merge and knows that integrating the
migration schedules it for production (WORKFLOW §4).

### 7.4 Inconsistencies found and fixed

| # | Found in the simulation | Fix |
|---|---|---|
| 1 | Quality Engineering used "PASS / FAIL", while the rest used four verdicts | WORKFLOW §2/§5 and ESCALATION_MATRIX §2 use CHANGES REQUESTED; Governance §7.3 says Quality Engineering uses the same verdicts |
| 2 | Nobody was assigned the Automated Gates stage while there is no CI | WORKFLOW §7: the Quality Engineer, on the state it verifies; any later code change returns through it |
| 3 | An implementer escalating mid-work had no routing row (implementers issue no verdict) | HANDOFF_PROTOCOL §4: an APPROVAL REQUIRED escalation goes to the Engineering Manager, who sets `BLOCKED — DECISION REQUIRED` |
| 4 | Verdicts had to go into the delivery report, but reviewers may not edit the documentation of the change they review | HANDOFF_PROTOCOL §7: the Engineering Manager quotes the verdicts; the implementer writes the Engineering Gate table |
| 5 | WORKFLOW §7 still read "Until agent roles exist" | Rewritten as "Roles and instances", with the stage-to-role table and the existing fallbacks |
| 6 | The rank of unconfirmed *Proposed* ADR text is not written (ADR-0015 items 6, 8, 21) | Not fixable without an Owner decision: recorded as **ENG-FIND-030**. The Engineering Manager lists such behavior in the framing; at R3 the Owner's approach approval covers it |
| 7 | The EA example shows a documentation gap the Backend Engineer could miss | No change needed: Backend DoD and Engineering Assurance §8 both cover ENG-011 |

## 8. Findings Updated

| Finding | Change |
|---|---|
| **ENG-FIND-028** | **RESOLVED.** Approved constitutional amendment, with Resolution, Evidence and Date. History kept |
| ENG-FIND-030 (new) | Authority of the unconfirmed text of a *Proposed* ADR is not written. Human decision YES |
| ENG-FIND-031 (new) | `CLAUDE.md` / `AGENTS.md` line 27 still says agent roles are "not defined yet". Not edited, because the task was limited to `.engineering/`. R0, needs authorization |

Unchanged, because writing roles does not resolve them: ENG-FIND-001, 002,
016, 017, 018, 022, 023, and every other open finding. ENG-FIND-014 keeps
its resolution text ("The agents are not created yet") as history.

## 9. Remaining Autonomy Blockers

| Blocker | Why |
|---|---|
| **ENG-FIND-001** | No CI. Gates are REQUIRED, not ENFORCED. Independence of the gate run depends on a separate instance running it |
| **ENG-FIND-002** | Production migrates and seeds at container start. An integrated migration reaches production at the next restart |
| ENG-FIND-030 | Agents may read unconfirmed *Proposed* ADR text differently. It affects the whole of P4 |
| ENG-FIND-016 | Credential confirmations pending |
| ENG-FIND-017 | Existence oracle in 404 bodies; priority hardening still open |
| ENG-FIND-018 | No written threshold for a "breaking contract" (R4) |
| ENG-FIND-022 | The testing strategy (PostgreSQL, real tokens, route guardrails) has no binding record |
| ENG-FIND-023 | Production topology has no binding record |
| — | No real task has run through the roles yet. Role independence exists on paper only |

## 10. Validation

```text
git diff --check                                   → clean
link check, CLAUDE.md, AGENTS.md, .engineering/ (relative links + anchors) → 438 links, 0 broken
product paths (app bootstrap config database resources routes tests docs
  Dockerfile compose.yaml composer.json package.json CLAUDE.md AGENTS.md .gitignore)
  git status / git diff                            → no changes
role structure: 12 required sections in each of the 6 roles → present, same order
tool-specific wording in roles ("Claude", "Codex", …) → none
```

No product code changed. The test suite was not run, because no runtime
code changed. The baseline stays at 973 tests.

## 11. Readiness

| Area | Before | Now | Evidence |
|---|---|---|---|
| Architecture Documentation | HIGH | **HIGH** | Maps unchanged; their rank is now also in the Constitution |
| Security Documentation | HIGH | **HIGH** | Security Assurance has an operational boundary table based on the maps; ENG-FIND-017 still open |
| Testing Maturity | HIGH (with caveat) | **HIGH (with caveat)** | Same 973 tests; still no CI; coverage unmeasured by decision |
| Agent Readiness | MEDIUM | **MEDIUM (upper)** | Committed Engineering System, versioned entrypoints, six coherent roles, one protocol. Not HIGH: no real task has run through the roles with an independent verdict, and ENG-FIND-030 can split interpretations in the current phase |
| Autonomous Development Readiness | LOW | **LOW** | No CI (001), migrations at container start (002). Roles alone do not enforce anything |

## 12. Recommended Next Step

The Agent Roles are coherent with the Constitution, Governance, the
matrices, the Workflow and the Handoff Protocol (§5, §7). So:

> **Implement CI for the REQUIRED quality gates before the first official
> Golden Path.**

This is a Platform / Release Engineer task. It is R4 (a new infrastructure
dependency, ENG-FIND-001), so the Engineering Owner decides first.

Before or alongside it:

1. Answer ENG-FIND-030, because P4-T03 depends on it.
2. Authorize the R0 edit of ENG-FIND-031 (one line in `CLAUDE.md` and
   `AGENTS.md`).
3. Run P4-T03 as the first real task through the roles. It is the evidence
   needed to raise Agent Readiness.
