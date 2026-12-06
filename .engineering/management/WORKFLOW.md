# NAPI — Engineering Workflow

> Version 1, 2026-12-06. Conceptual workflow: stages, states and hand-offs.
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

## 2. Stages

| Stage | Purpose | Input | Output (hand-off) | Exit criterion |
|---|---|---|---|---|
| **Task** | A unit of work | Trello card, issue or Owner request | Task statement | Goal and acceptance criteria are stated, or the gap is escalated (ENG-007) |
| **Engineering Management** | Frame the work | Task statement | Scope, out-of-scope, related documents, acceptance criteria | Scope is controlled (ENG-005); unknowns listed |
| **Context / Risk Classification** | Load only the needed context and classify | Framed task | Risk level R0–R4 with reason; documents read; required gates ([RISK_MATRIX.md](RISK_MATRIX.md)) | R4: paused until Owner decision. R3 with semantic change: approach approved |
| **Implementation** | Build the change inside the approved design | Classified task | Code, tests, documentation (ENG-011), Engineering Gate table when components are created | Narrowest tests green |
| **Self Review** | The implementer checks its own work | Diff | Notes, corrections | Done; it is **not** an approval (ENG-009) |
| **Quality Engineering** | Verify behavior and evidence independently | Diff and hand-off | Verdict ([GOVERNANCE.md §7.3](GOVERNANCE.md#73-verdicts)) with evidence | Expected behavior proven by tests that would fail without the change |
| **Engineering Assurance** | Adversarial refutation of the solution ([GOVERNANCE.md §7.1](GOVERNANCE.md#71-engineering-assurance)) | Diff, evidence, documents | Verdict and refutation list | PASS or PASS WITH NOTES. Required from R2 |
| **Security Assurance** | Verify security boundaries ([GOVERNANCE.md §7.2](GOVERNANCE.md#72-security-assurance)) | Diff, evidence, security docs | Verdict | PASS or PASS WITH NOTES. Required per [RISK_MATRIX.md](RISK_MATRIX.md) |
| **Automated Gates** | Run `composer test`, `composer lint`, `composer analyse` on the final state | Final diff | Verbatim results | All pass. Today run by hand (REQUIRED, not ENFORCED); CI later |
| **Browser / E2E** | Check user-visible flows | Running app | What was checked and observed | Applicable to `/admin` views and flows; no E2E tooling exists, so it is a manual check recorded in the report |
| **Engineering Owner Review** | Human approval | Final report | Approved / changes / rejected | Required from R2 (before merge) and at the decision points of R3/R4 |
| **PR / Integration** | Bring the change into the shared branch | Approved change | Commit(s) | §4 |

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

## 4. Integration

- Agents do not commit or push. They hand over grouped
  `git add … && git commit -m "…"` commands; the Engineering Owner runs them
  ([GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements)).
- Before handing over commands, check that no secret or environment file is
  staged (ENG-001).
- There is no CI and no protected branch yet (ENG-FIND-001): integration is
  where the Engineering Owner exercises release authority.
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
| `INTEGRATED` | Committed to the shared branch by the Engineering Owner |

## 7. Roles and instances

| Stage | Role |
|---|---|
| Engineering Management, Context / Risk Classification | [Engineering Manager](../agents/engineering-manager.md) |
| Implementation, Self Review | [Backend Engineer](../agents/backend-engineer.md); [Platform / Release Engineer](../agents/platform-release-engineer.md) for CI, Docker, runtime and release work |
| Quality Engineering | [Quality Engineer](../agents/quality-engineer.md) |
| Engineering Assurance | [Engineering Assurance](../agents/engineering-assurance.md) |
| Security Assurance | [Security Assurance](../agents/security-assurance.md) |
| Automated Gates | the Quality Engineer, on the state it verifies, until CI exists (ENG-FIND-001) |
| Engineering Owner Review, PR / Integration | the Engineering Owner (human) |

A role is not an instance. An instance is one agent session performing one
role for one task; it receives the task, branch or worktree, context and
state separately. Role files are never copied per instance.

- One instance may perform several functions, but **never implementation and
  assurance on the same change** (ENG-009), and never Engineering Assurance
  and Security Assurance on the same change
  ([GOVERNANCE.md §7.2](GOVERNANCE.md#72-security-assurance)). Assurance runs
  in a separate instance or by a person, with only the hand-off package and
  the repository as input.
- A Quality Engineering verdict does not count as an Engineering Assurance
  verdict, and neither counts as a Security Assurance verdict.
- At R0 and R1, when no separate Quality Engineering instance is available,
  the Engineering Owner's integration step (§4) is the independent check
  ([RISK_MATRIX.md §4](RISK_MATRIX.md#4-known-limits-of-this-version)).
- Engineering Management and Context / Risk Classification may be performed
  by the implementing instance when no separate Engineering Manager instance
  is available, provided the classification is written in the hand-off and
  can be challenged by assurance.
