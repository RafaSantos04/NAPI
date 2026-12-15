# NAPI — Handoff Protocol

> Version 1, 2026-12-06; amended 2026-12-07 with the R4 proposal review
> routes (§4, ENG-FIND-032); amended 2026-12-09 for the commit authorization
> of 2026-12-07 (§4, GOV-01); amended 2026-12-14 for orchestrated results
> (§3, AGENT-INFRA-01); amended 2026-12-15 for the Execution Advisory and
> the Engineering Specialist (§2, §3, AGENT-INFRA-01B). The contract for
> passing work from one role to the next. Authority: Level 7 ([GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)),
> subordinate to the [Constitution](../constitution/ENGINEERING_CONSTITUTION.md).
> It formalizes the hand-off package of [WORKFLOW.md §3](WORKFLOW.md#3-hand-off-package).
> Verdicts: [GOVERNANCE.md §7.3](GOVERNANCE.md#73-verdicts). Risk:
> [RISK_MATRIX.md](RISK_MATRIX.md). Escalation:
> [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md). Roles: [`.engineering/agents/`](../agents/engineering-manager.md).

A handoff is a contract, not a narrative. It lets the next role answer six
questions without asking:

1. What changed?
2. Why?
3. Under which authority?
4. What evidence exists?
5. What remains uncertain?
6. What must I do next?

## 1. Format

```text
HANDOFF

Task:            <card or task id> — <title>
From:            <role>
To:              <role | Engineering Owner>
Risk Level:      <R0–R4> — <one-line reason>
Workflow State:  <state from WORKFLOW.md §6>
Verdict:         <PASS | PASS WITH NOTES | CHANGES REQUESTED | BLOCKED — DECISION REQUIRED | N/A>

Scope
  In:   <what this task covers>
  Out:  <what it intentionally does not cover>

Work Performed
  <what this role did, in a few lines>

Files / Areas Affected
  <path> — <why>

Decisions Made
  <decision> — authority: <document and level, or the delegated risk level>

Assumptions
  <assumption> — <how it can be checked>

Evidence
  <command or check> → <result, verbatim where it matters>
  Not run: <what> — <why>

Quality Gates
  composer test:     <result | not run: reason | N/A: reason>
  composer lint:     <...>
  composer analyse:  <...>
  other required:    <migration up/rollback/re-run, link check, ... | None>

Findings / Known Concerns
  <id or short title> — <severity, status, where recorded>

Escalations
  <None | status — Escalation report (ESCALATION_MATRIX.md §4) or its reference>

Requested Action
  <the one thing the receiver must do next>
```

## 2. Field rules

| Field | Rule | May be `None` |
|---|---|---|
| Task | Card or task id and title, as in the task source (Trello card, issue, Owner request) | no |
| From / To | Role names from `.engineering/agents/`, or `Engineering Owner`. A role, not an instance name | no |
| Risk Level | R0–R4 with the reason ([RISK_MATRIX.md §1](RISK_MATRIX.md#1-how-to-classify)). A change of level says from what, to what and why | no |
| Workflow State | One state of [WORKFLOW.md §6](WORKFLOW.md#6-task-states) | no |
| Verdict | Only the four verdicts of [GOVERNANCE.md §7.3](GOVERNANCE.md#73-verdicts). `N/A` when the sender does not review (Engineering Manager framing, implementer delivery) | `N/A` |
| Scope | In and Out. Out lists what was noticed and deliberately left (ENG-005) | no |
| Work Performed | What this role did, not what the whole task did | no |
| Files / Areas Affected | Every path changed by this role, or `None (review only)` | yes, for reviews |
| Decisions Made | Each decision with its authority: a document and level, or the risk level that delegated it. A decision without authority is an escalation, not a decision. It also carries the route, the Execution Advisory summary with the Engineering Manager's decision and reason, and `Skills used` ([EXECUTION_MATRIX.md §14.5, §16.6](EXECUTION_MATRIX.md#145-engineering-manager-decision)) | yes |
| Assumptions | Each assumption with how it can be checked. An unverifiable assumption that changes behavior is an escalation (ENG-007) | yes |
| Evidence | Commands with their results, and what did not run and why (ENG-008, ENG-010) | no |
| Quality Gates | Each REQUIRED gate with its result, `not run` and the reason, or `N/A` and the reason ([QUALITY_GATES.md](QUALITY_GATES.md)) | no |
| Findings / Known Concerns | Open problems, including those recorded and not fixed | yes |
| Escalations | Open or answered escalations, with the [ESCALATION_MATRIX.md §4](ESCALATION_MATRIX.md#4-escalation-report) report or a reference to it | yes |
| Requested Action | One concrete action for the receiver | no |

`None` is written explicitly. A field is never omitted. The fields marked
"no" are **critical**: a handoff without one of them is incomplete.

## 3. Rules

1. **Incomplete handoffs go back.** The receiver returns a handoff that lacks
   a critical field. It does not fill the gap by assumption
   ([WORKFLOW.md §3](WORKFLOW.md#3-hand-off-package)).
2. **Evidence is not verification.** A sender's test result is evidence. A
   reviewing role verifies on its own (GOVERNANCE.md §8, ENG-009).
3. **No success without evidence.** "Done", "works" or "should pass" without
   a command and its result is not evidence (ENG-008, ENG-010).
4. **No hidden failure.** A failing or skipped gate appears in Quality Gates
   with its output or its reason (ENG-010).
5. **No secret values.** A handoff names the location of a secret, never its
   value (ENG-001).
6. **Concise.** Facts, paths, commands and results. No retelling of the
   conversation. Long output is summarized, with the decisive lines kept
   verbatim.
7. **A worker's raw transcript is not a handoff.** When work runs through an
   orchestration tool ([EXECUTION_MATRIX.md](EXECUTION_MATRIX.md)), the
   Engineering Manager converts the worker's result into this protocol
   before it moves on, and returns an incomplete result under rule 1. While
   converting, the Engineering Manager checks the result for secrets; if one
   is found, the hand-off says only "Potential secret detected in <path>.
   Value intentionally redacted.", and the Engineering Manager follows
   ENG-001 steps 1–5 (stop; keep the value out of the hand-off and of any
   tracked content; report; determine exposure, noting that the value
   already reached the model provider; require rotation: once the value has
   reached the model provider, exposure is treated as possible, so rotation
   is required unless the Engineering Owner decides otherwise), then deletes that run's `stdout.log` and Claude session
   `.jsonl` ([EXECUTION_MATRIX.md §11.6](EXECUTION_MATRIX.md#116-rollback),
   step 3) after the exposure assessment.
8. **Advisory and Specialist output.** An Execution Advisory is
   recommendation, not authority. The hand-off that uses one states, in
   **Decisions Made**, its summary, the Engineering Manager's decision
   (ACCEPTED, ADJUSTED or REJECTED, with the reason for the last two) and
   `Skills used: <names>` or `Skills used: None`; a personal or plugin skill
   is also recorded as `Local capability: <name>, not reproducible`. The
   protocol has no new field for them. A consultation of an Engineering
   Specialist returns this format with `Verdict: N/A`, never a verdict. A role that used a Specialist result names it in
   **Decisions Made**, and the Engineering Manager passes it to the later
   reviewers as evidence
   ([EXECUTION_MATRIX.md §17](EXECUTION_MATRIX.md#17-engineering-specialist)).

## 4. Routing

| From | Verdict or event | To |
|---|---|---|
| Engineering Manager | task framed and classified R0–R3 (`READY`) | Backend Engineer or Platform / Release Engineer |
| Engineering Manager | task framed and classified R4 (`BLOCKED — DECISION REQUIRED`) | Engineering Owner, with the escalation report: approach decision |
| Engineering Manager | R4 approach approved by the Engineering Owner (`IN REVIEW`) | Engineering Assurance: proposal review |
| Engineering Assurance, R4 proposal review | PASS, or PASS WITH NOTES that needs no new Owner decision | Engineering Manager, who sets `READY` and routes to the implementer |
| Engineering Assurance, R4 proposal review | CHANGES REQUESTED | Engineering Manager, who revises the proposal inside the approved decision, then Engineering Assurance again; a revision that changes the approved approach goes to the Engineering Owner |
| Implementer | delivery (`IN REVIEW`) | Quality Engineer |
| Engineering Specialist | consultation result (`Verdict: N/A`) | Engineering Manager, who passes it to the requesting role |
| Quality Engineer | CHANGES REQUESTED | the implementer |
| Quality Engineer | PASS / PASS WITH NOTES, R2–R4 | Engineering Assurance |
| Quality Engineer | PASS / PASS WITH NOTES, R0–R1 | Engineering Manager |
| Engineering Assurance | CHANGES REQUESTED | the implementer, then Quality Engineer when behavior may be affected, then Engineering Assurance |
| Engineering Assurance | PASS / PASS WITH NOTES | Security Assurance when required ([RISK_MATRIX.md](RISK_MATRIX.md)), otherwise Engineering Manager |
| Security Assurance | CHANGES REQUESTED | the implementer, then Quality Engineer, then Security Assurance; Engineering Assurance again when the fix touches what it reviewed |
| Security Assurance | PASS / PASS WITH NOTES | Engineering Manager |
| Any role | BLOCKED — DECISION REQUIRED verdict, or an APPROVAL REQUIRED escalation raised during the work | Engineering Manager, who sets `BLOCKED — DECISION REQUIRED` and escalates to the Engineering Owner |
| Engineering Manager | all required verdicts collected | Engineering Owner (final handoff with the report and the commits (hashes) on the task branch, ready to push; [GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements)) |

The R4 proposal review takes as input the Owner decision, quoted, the
framing handoff and the repository; there is no diff yet. It does not
replace the Engineering Assurance review of the implementation
([RISK_MATRIX.md R4](RISK_MATRIX.md#r4--architectural)).

The loops follow [WORKFLOW.md §5](WORKFLOW.md#5-failure-loops). They need no
human while the expected behavior is defined, no business rule is invented
and no R3/R4 decision arises. A loop that does not converge is escalated
([ESCALATION_MATRIX.md §3](ESCALATION_MATRIX.md#3-non-converging-loops)).

## 5. Review handoffs

Quality Engineer, Engineering Assurance and Security Assurance add, inside
**Evidence**:

```text
Checks / refutation attempts
  <what was tried> → <observed result> → <holds | fails>

Not reviewed
  <area or question> — <why>
```

"Not reviewed" is mandatory. A verdict covers only what was reviewed; the
absence of findings is not proof of correctness or security.

## 6. Role status

For short progress reports between handoffs, every role uses:

```text
ROLE STATUS

Task:
Role:
State:
Risk:

Completed:
Pending:

Findings:

Escalation:      None | Required — <one line>

Next:            <role | Engineering Owner>
```

A role status never replaces a handoff when work changes hands.

## 7. Where handoffs live

- A handoff is passed to the next role instance as its input, together with
  the repository.
- What must survive the task goes into versioned sources: decisions into the
  document of the right level ([GOVERNANCE.md §9](GOVERNANCE.md#9-documentation-in-the-same-delivery));
  verdicts, Engineering Gate table and validations into the delivery report
  (the phase document in `docs/` or the report the task names); unresolved
  engineering problems into [ENGINEERING_FINDINGS.md](ENGINEERING_FINDINGS.md).
- The implementer writes the Engineering Gate table and its validations.
  The Engineering Manager writes the verdicts of the reviewing roles into
  the delivery report, quoting them; reviewers do not edit the
  documentation of the change they review.
- No handoff files, state directories or logs are created in the repository.
