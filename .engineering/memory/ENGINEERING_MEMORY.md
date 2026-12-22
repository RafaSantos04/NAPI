# NAPI — Engineering Memory

> Version 1, 2026-12-21 (AGENT-INFRA-04). Evidence, not authority. A pattern
> here summarizes what repeated comparable evidence suggests; it is never a
> rule, never a Governance decision, and cannot lower a floor. The
> comparability key, the thresholds, the pattern format, the downgrade and
> invalidation rule and the rules for use are in
> [LEARNING_POLICY.md](LEARNING_POLICY.md) (§5 to §7), not here. Facts:
> [README.md](README.md), `execution-history.jsonl`.

## 1. Status of this file

**No pattern exists yet.** Every comparison available in the history is
`n = 1`, or the executions are not comparable (different tasks, modes, classes
and change types; B.1 and B.2 rows were recorded in pilots that did not aim
at statistics). The list of patterns is empty.

### 1.1 P4-T05 baseline (Engineering Owner condition of 2026-12-22)

The first supervised WRITE on a product task stays `n = 1`, an observation
(OBS-002), and supports no pattern. A question such as "is Opus required for
R3?" or "is Opus best for Laravel Testing?" is answered:

```text
Engineering Memory:
INSUFFICIENT EVIDENCE
```

Facts of that sample, as recorded:

- EXEC-024: R3, E3, `claude-opus-5-5`, one WRITE session, 279 s, USD 1.32
  (`tool-reported`), 0 rework rounds at hand-off, 0 divergences. "Applied
  unchanged" is in the Engineering Manager hand-off row of EXECUTION_MATRIX
  Appendix B.6, which has no line of its own here. "Laravel Testing" names the
  Specialist of that run (B.6, first rows); the history has no domain field.
- Reviews: QE EXEC-025 PASS WITH NOTES; Engineering Assurance EXEC-026 PASS
  WITH NOTES after a CHANGES REQUESTED round, and its fresh-instance re-check
  EXEC-027 CHANGES REQUESTED on Engineering Manager text only, then fixed; the
  B.6 row records a spot-check of the fixes as PASS WITH NOTES, not attributed
  to an instance (README §2.1); Security Assurance EXEC-028 PASS WITH NOTES
  after a CHANGES REQUESTED round on tooling and records.

## 2. Observations

Each entry is an observation, not a pattern. `n` counts comparable
executions under the comparability key of LEARNING_POLICY.md §7, and here none
qualifies. Entries are neutral and are not recommendations. "Related, not
comparable" lists lines that a reader might wrongly group with the
observation, each with the reason.

| Id | Observation | Executions |
|---|---|---|
| OBS-001 | The P4-T04 Backend Engineer unit (Sonnet, E2, WRITE) was recorded with 8 continuation rounds. | EXEC-007 |
| OBS-002 | The first Alethe WRITE session on a product task (P4-T05; Opus, E3) was recorded with 0 divergences and 0 rework rounds at hand-off, with a 411-line patch. | EXEC-024 |
| OBS-003 | The Execution Advisory of the P4-T05 preliminary run, of AGENT-INFRA-02 and of AGENT-INFRA-03 were each recorded as ADJUSTED. Different tasks: task nature, change type and technical domain differ, so the key does not match. Contrary line: the P4-T06 Advisory of 2026-12-21 was ACCEPTED (EXEC-030); the AGENT-INFRA-04 Advisory of the same day was ADJUSTED (EXEC-031). | EXEC-006, EXEC-013, EXEC-021; contrary EXEC-030; also EXEC-031 |
| OBS-004 | Engineering Assurance and Security Assurance units were recorded with a CHANGES REQUESTED round before the final verdict in P4-T04, AGENT-INFRA-02 and AGENT-INFRA-03. Different tasks (task nature, technical domain, change type differ), and the required reviewer differs between the Engineering Assurance and Security Assurance lines. | EXEC-009, EXEC-010, EXEC-019, EXEC-020, EXEC-026, EXEC-028 |

### OBS-001: related, not comparable

- EXEC-011: Backend Engineer WRITE of a test fix (FIX ENG-FIND-040, R1, E1); different Risk Level and Class, and its rework was not recorded.
- EXEC-015 and EXEC-017: one resumed Platform / Release Engineer instance on sandbox tooling; different role, domain and change type, and its rounds are in `result`, not in `rework_rounds`.
- EXEC-023: Platform / Release Engineer on sandbox tooling in P4-T05; different role, domain and change type, rework not recorded.

### OBS-002: related, not comparable

OBS-002 is about patch figures only. The defects found in that pilot were in the barrier and sandbox tooling, not in the patch.

- EXEC-023: the sandbox tooling unit of the same pilot; tooling change, not the product patch, and its rework was not recorded.
- EXEC-029: the tooling rework after Security Assurance; tooling change, not the product patch.
- EXEC-028: the Security Assurance review whose findings concerned the tooling and records; a review, not a WRITE, and not about the patch.

`rework_rounds` of EXEC-024 has the B.6 hand-off scope (README §2.1): rework counted at hand-off, before QE, EA and SA.

## 3. Review log

| Date | Change | Reviewer |
|---|---|---|
| 2026-12-21 | Created with observations only | pending Engineering Assurance and Security Assurance |
| 2026-12-21 | After the Engineering Assurance review: rules moved to LEARNING_POLICY.md; "related, not comparable" lists added; OBS-003 note on the P4-T06 Advisory (ACCEPTED); EM appended EXEC-030 to EXEC-037 (units of 2026-12-21) and set `advisory_override_reason` to `N/A` where `advisory_decision` is `N/A` | pending re-review by Engineering Assurance and Security Assurance |
| 2026-12-22 | Engineering Manager: §1.1 P4-T05 baseline added (Engineering Owner condition of 2026-12-22); no pattern, no status change | pending Engineering Assurance and Security Assurance review of the 2026-12-22 delta |
