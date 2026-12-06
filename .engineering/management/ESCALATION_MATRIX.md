# NAPI — Escalation Matrix

> Version 1, 2026-12-06. Organizational framework; the roles that apply it
> are in [`.engineering/agents/`](../agents/engineering-manager.md), and
> escalations travel in handoffs ([HANDOFF_PROTOCOL.md](HANDOFF_PROTOCOL.md)).
> Authority: Level 7 ([GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)).
> The Engineering Owner is the only escalation target
> ([GOVERNANCE.md §4](GOVERNANCE.md#4-engineering-owner)).
> Risk levels: [RISK_MATRIX.md](RISK_MATRIX.md). Flow: [WORKFLOW.md](WORKFLOW.md).

**Escalation is preferable to invention.** Agents follow rules; they do not
redefine them to finish work.

## 1. Classes

### AUTO-RESOLVE

The work returns to implementation without calling the Engineering Owner.

- **Examples:** syntax; lint; missing import; formatter; obvious type
  mismatch; a regression introduced by the current implementation; a local
  test failure whose expected behavior is already defined.
- **Flow:** Quality Engineering → implementation → Quality Engineering
  (failure loop, [WORKFLOW.md §5](WORKFLOW.md#5-failure-loops)).
- **Condition:** the fix changes no expected behavior, needs no new business
  rule and raises no R3/R4 decision. Otherwise the case moves to APPROVAL
  REQUIRED.

### INFORM

The agent continues and reports what it did in the hand-off and the final
report.

- **Examples:** a small supporting change directly required by the task
  (ENG-005); a local inconsistency fixed within the existing architecture; an
  additional regression test; documentation synchronization; an unrelated
  problem noticed and **recorded** as a finding instead of fixed.

### APPROVAL REQUIRED

The work **pauses at the decision point**. Work that does not depend on the
decision may continue; the dependent part does not.

- **Examples:** business ambiguity (ENG-007); architecture change (ENG-006);
  security boundary change; destructive operation (ENG-004); public API
  breaking change; tenancy strategy; authentication strategy; new
  infrastructure dependency; changing or weakening a quality gate (ENG-002);
  risk acceptance; a Constitution conflict; any R3 item that alters
  semantics; any R4 item; an assurance verdict **BLOCKED — DECISION
  REQUIRED**.
- **Silence is not approval** (ENG-012). Without an answer, the dependent
  work stays paused.

## 2. Mapping to risk levels

| Situation | Class |
|---|---|
| R0 | AUTO-RESOLVE |
| R1 | INFORM |
| R2 | INFORM during the work; human review before merge |
| R3 | APPROVAL REQUIRED at the appropriate gate ([RISK_MATRIX.md §2](RISK_MATRIX.md#r3--high)) |
| R4 | APPROVAL REQUIRED before implementation |
| Quality Engineering CHANGES REQUESTED with defined expected behavior | AUTO-RESOLVE |
| Engineering or Security Assurance CHANGES REQUESTED inside the approved design | AUTO-RESOLVE |
| Engineering or Security Assurance BLOCKED — DECISION REQUIRED | APPROVAL REQUIRED |
| A failure loop that does not converge (§3) | APPROVAL REQUIRED |
| Conflict between documents that the hierarchy does not settle | APPROVAL REQUIRED |
| A missing dependency (database down, tool unavailable) | INFORM; reported as unavailable, never as a pass (ENG-010) |

## 3. Non-converging loops

Initial value, adjustable by the Engineering Owner: when the same gate or
the same assurance objection fails **three times** on the same point, or when
the only fix would change expected behavior, stop and escalate with the
report below.

## 4. Escalation report

Every escalation carries:

```text
Problem
  What blocks the work, in one or two sentences.

Evidence
  Files, lines, test output, documents and the levels that conflict.

Option A
  Benefits
  Risks

Option B
  Benefits
  Risks

Recommendation
  Which option and why.

Risk Level
  R0–R4, with the reason.

Required Decision
  The exact question the Engineering Owner must answer.
```

Never escalate with only "What should I do?".

## 5. What the Engineering Owner does not need to see

Typos, lint, syntax and formatting fixes; test corrections that keep the
expected business behavior; implementation iterations inside an approved
design. These are reported in the final report (INFORM or AUTO-RESOLVE), not
escalated.
