# NAPI — Engineering Workflow

> Version 1, 2026-12-06; amended 2026-12-07 with the R4 proposal review
> route (§1, ENG-FIND-032). Conceptual workflow: stages, states and hand-offs.
> Amended the same day for PLATFORM-01, the CI of the quality gates and the
> integration model (§2, §4, §6, §7; ADR-0016, ENG-FIND-001). Amended
> 2026-12-09: `Quality gates` is a required check of `main` (§2, §4;
> ENG-FIND-001 resolved). Amended the same day for the commit
> authorization of 2026-12-07 (§4; GOV-01). Amended 2026-12-14: routes,
> briefs and test concurrency (§7; AGENT-INFRA-01). Amended 2026-12-15:
> optional Execution Advisory and Engineering Specialist (§7;
> AGENT-INFRA-01B). Amended 2026-12-21: the execution history append at
> hand-off (§3; AGENT-INFRA-04).
> It names **functions**; §7 maps them to the roles of
> [`.engineering/agents/`](../agents/engineering-manager.md). Handoff format:
> [HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md). Authority: Level 7
> ([GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)).
> Risk levels: [RISK_MATRIX.md](RISK_MATRIX.md). Escalation:
> [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md).

## 1. Flow

```text
Task
 ↓
Engineering Management
 ↓
Context / Risk Classification
 ↓
Implementation
 ↓
Self Review
 ↓
Quality Engineering
 ↓
Engineering Assurance
 ↓
Security Assurance            (when required)
 ↓
Automated Gates
 ↓
Browser / E2E                 (when applicable)
 ↓
Engineering Owner Review      (when required)
 ↓
PR / Integration
```

Any stage may stop the flow with an escalation
([ESCALATION_MATRIX.md](ESCALATION_MATRIX.md)).

At **R4**, Context / Risk Classification does not lead straight to
Implementation ([RISK_MATRIX.md R4](RISK_MATRIX.md#r4--architectural)):

```text
Context / Risk Classification
 ↓
Engineering Owner             approach decision (APPROVAL REQUIRED, pause)
 ↓
Engineering Assurance         proposal review
 ↓
Engineering Manager           READY
 ↓
Implementation
```

A proposal review verdict other than PASS, or PASS WITH NOTES that needs no
new Owner decision, stops this path; routing is in
[HANDOFF_PROTOCOL.md §4](HANDOFF_PROTOCOL.md#4-routing).

## 2. Stages

| Stage | Purpose | Input | Output (hand-off) | Exit criterion |
|---|---|---|---|---|
| **Task** | A unit of work | Trello card, issue or Owner request | Task statement | Goal and acceptance criteria are stated, or the gap is escalated (ENG-007) |
| **Engineering Management** | Frame the work | Task statement | Scope, out-of-scope, related documents, acceptance criteria | Scope is controlled (ENG-005); unknowns listed |
| **Context / Risk Classification** | Load only the needed context and classify | Framed task | Risk level R0–R4 with reason; documents read; required gates ([RISK_MATRIX.md](RISK_MATRIX.md)) | R4: paused until Owner decision, then the proposal review (§1). R3 with semantic change: approach approved |
| **Implementation** | Build the change inside the approved design | Classified task | Code, tests, documentation (ENG-011), Engineering Gate table when components are created | Narrowest tests green |
| **Self Review** | The implementer checks its own work | Diff | Notes, corrections | Done; it is **not** an approval (ENG-009) |
| **Quality Engineering** | Verify behavior and evidence independently | Diff and hand-off | Verdict ([GOVERNANCE.md §7.3](GOVERNANCE.md#73-verdicts)) with evidence | Expected behavior proven by tests that would fail without the change |
| **Engineering Assurance** | Adversarial refutation of the solution ([GOVERNANCE.md §7.1](GOVERNANCE.md#71-engineering-assurance)) | Diff, evidence, documents; for the R4 proposal review: the Owner decision, the framing hand-off and the repository | Verdict and refutation list | PASS or PASS WITH NOTES. Required from R2; at R4 also on the proposal, before implementation (§1) |
| **Security Assurance** | Verify security boundaries ([GOVERNANCE.md §7.2](GOVERNANCE.md#72-security-assurance)) | Diff, evidence, security docs | Verdict | PASS or PASS WITH NOTES. Required per [RISK_MATRIX.md](RISK_MATRIX.md) |
| **Automated Gates** | Run `composer test`, `composer lint`, `composer analyse` on the final state | Final diff | Verbatim results | All pass. Run by hand on the verified state (REQUIRED), and by CI on the pull request after the Engineering Owner's push ([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)); ENFORCED for integration into `main` since 2026-12-09, because the CI check `Quality gates` is required on `main` (ENG-FIND-001), within the limit in [ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact) |
| **Browser / E2E** | Check user-visible flows | Running app | What was checked and observed | Applicable to `/admin` views and flows; no E2E tooling exists, so it is a manual check recorded in the report |
| **Engineering Owner Review** | Human approval | Final report | Approved / changes / rejected | Required from R2 (before merge) and at the decision points of R3/R4 |
| **PR / Integration** | Bring the change into the shared branch | Approved change | Commit(s) on a task branch, pull request, CI result, merge | §4 |

## 3. Hand-off package

The format is [HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md). Each stage passes
on at least:

1. task reference and acceptance criteria;
2. risk level and its reason;
3. files changed and why;
4. evidence so far: commands run with their output, and what did not run and
   why (ENG-008, ENG-010);
5. documentation updated, or the reason none was needed;
6. findings recorded, open questions and escalations with their status.

A stage that receives an incomplete package returns it; it does not fill
the gaps by assumption.

At the hand-off or close-out of an execution unit, the Engineering Manager
appends one line to the execution history
([`.engineering/memory/README.md`](../memory/README.md#6-append-only-procedure)).
The record is evidence, not authority.

## 4. Integration

Integration model, decided by the Engineering Owner on 2026-12-07
([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md),
[GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)):

```text
task branch (commits by the Engineering Manager)
 ↓
Engineering Owner push
 ↓
Pull Request to main
 ↓
CI: job "Quality gates" (composer lint → composer analyse → composer test)
 ↓
required check
 ↓
Engineering Owner merge
 ↓
main
```

- The Engineering Manager commits on the task branch after the required
  verdicts, never on `main`, in the commit message pattern of
  [GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements); a commit already
  pushed to GitHub is never amended, rebased or force-pushed. A commit
  before the reviews happens only at the Engineering Owner's request, and
  the handoff says the reviews cover it afterwards. No agent pushes, merges or changes
  branch protection or rulesets; the Engineering Owner pushes the branch,
  opens the pull request and merges it
  ([GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements)).
- Before each commit, the Engineering Manager checks with `git status` that
  no secret or environment file is staged (ENG-001).
- CI runs only after the Engineering Owner's push. Its result is evidence
  added to the Quality Engineer's local gate run, which stays required
  (§2, §7).
- Since 2026-12-09 `Quality gates` is a required status check of `main`
  (repository ruleset "Quality Gate Rules", configured by the Engineering
  Owner; ENG-FIND-001 resolved), so CI is ENFORCED for integration: `main`
  accepts changes only through a pull request, a red or missing check
  blocks the merge, and the ruleset has no bypass actor, administrators
  included. It requires 0 approvals, so the review before merge stays a
  process rule (§2), not a GitHub control. The branch need not be up to
  date with `main` before merge (strict policy off); the push run on `main`
  reports the merged result afterwards. The check reports the result of
  the PR's own code
  ([ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact)),
  so the Engineering Owner's review of every pull request stays the defense
  against a change written to defeat it.
- CI also runs on every push to `main`. It builds, releases and deploys
  nothing.
- Production applies migrations at container start (ENG-FIND-002): integrating
  a migration is effectively scheduling it for production.

## 5. Failure loops

```text
Quality Engineering CHANGES REQUESTED
        ↓
Implementation
        ↓
fix
        ↓
Quality Engineering again
```

```text
Engineering Assurance  → CHANGES REQUESTED → Implementation → Quality Engineering* → Engineering Assurance
Security Assurance     → CHANGES REQUESTED → Implementation → Quality Engineering  → Security Assurance
```

\* when the fix may affect behavior.

These loops need **no human** while:

- the expected behavior is already defined;
- no R3/R4 decision arises;
- no business rule has to be invented.

If any of these stops being true, or the loop does not converge
([ESCALATION_MATRIX.md §3](ESCALATION_MATRIX.md#3-non-converging-loops)),
escalate. **BLOCKED — DECISION REQUIRED** always goes to the Engineering
Owner.

After a fix, the stages already passed are re-run when the fix touches what
they verified: a fix requested by Security Assurance goes back through
Quality Engineering before returning.

## 6. Task states

| State | Meaning |
|---|---|
| `READY` | Framed and classified |
| `IN PROGRESS` | Being implemented |
| `IN REVIEW` | In Quality Engineering or assurance |
| `CHANGES REQUESTED` | Returned to implementation through a failure loop |
| `BLOCKED — DECISION REQUIRED` | Waiting for the Engineering Owner; dependent work paused |
| `APPROVED` | All required gates and approvals passed |
| `INTEGRATED` | Merged into `main` by the Engineering Owner (§4) |

## 7. Roles and instances

| Stage | Role |
|---|---|
| Engineering Management, Context / Risk Classification | [Engineering Manager](../agents/engineering-manager.md) |
| Implementation, Self Review | [Backend Engineer](../agents/backend-engineer.md); [Platform / Release Engineer](../agents/platform-release-engineer.md) for CI, Docker, runtime and release work |
| Quality Engineering | [Quality Engineer](../agents/quality-engineer.md) |
| Engineering Assurance, including the R4 proposal review (§1) | [Engineering Assurance](../agents/engineering-assurance.md) |
| Security Assurance | [Security Assurance](../agents/security-assurance.md) |
| Automated Gates | the Quality Engineer, on the state it verifies (local run, still required); then CI, on the pull request after the Engineering Owner's push, as additional evidence ([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)) |
| Engineering Owner Review, PR / Integration | the Engineering Owner (human) |
| Optional consultation, at any stage, not a stage of its own | [Engineering Specialist](../agents/engineering-specialist.md): advice only, no verdict |

A role is not an instance. An instance is one agent session performing one
role for one task; it receives the task, branch or worktree, context and
state separately. Role files are never copied per instance.

- One instance may perform several functions, but **never implementation and
  assurance on the same change** (ENG-009), and never Engineering Assurance
  and Security Assurance on the same change
  ([GOVERNANCE.md §7.2](GOVERNANCE.md#72-security-assurance)). Assurance runs
  in a separate instance or by a person, with only the hand-off package and
  the repository as input.
- Routes and briefs follow [EXECUTION_MATRIX.md](EXECUTION_MATRIX.md): the
  Engineering Manager chooses the Execution Class, the Execution Mode and
  the worker, and bounds each brief. For a complex task or unit the
  Engineering Manager may request an Execution Advisory
  ([§14](EXECUTION_MATRIX.md#14-execution-advisory)): a recommendation that
  the Engineering Manager accepts, adjusts or rejects, never a stage and
  never authority. A role's stage and the reviews the risk level requires
  do not change with the tool or the worker.
- Every DB-test worker, as defined in
  [EXECUTION_MATRIX.md §8](EXECUTION_MATRIX.md#8-concurrency-policy-v1)
  (implementers, reviewers and the Engineering Manager's gate runs that use
  `napi_test`), runs sequentially, never at the same time: Quality Engineer,
  then Engineering Assurance, then Security Assurance database probes
  (deadlocks and a failed run in P4-T03). Overlap is allowed only for
  independent read-only sub-units inside a stage, never against the stage
  order of [HANDOFF_PROTOCOL.md §4](HANDOFF_PROTOCOL.md#4-routing), and
  their brief forbids running tests.
- A Quality Engineering verdict does not count as an Engineering Assurance
  verdict, and neither counts as a Security Assurance verdict.
- An Engineering Specialist consultation is optional, justified by the
  Advisory and never automatic
  ([EXECUTION_MATRIX.md §17](EXECUTION_MATRIX.md#17-engineering-specialist)).
  It issues no verdict, approves nothing and changes neither the Risk Level
  nor the workflow, so it counts as no stage and no required review.
- At R0 and R1, when no separate Quality Engineering instance is available,
  the Engineering Owner's integration step (§4) is the independent check
  ([RISK_MATRIX.md §4](RISK_MATRIX.md#4-known-limits-of-this-version)).
- Engineering Management and Context / Risk Classification may be performed
  by the implementing instance when no separate Engineering Manager instance
  is available, provided the classification is written in the hand-off and
  can be challenged by assurance.
