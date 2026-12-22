# NAPI — Engineering Memory area

> Version 1, 2026-12-21 (AGENT-INFRA-04). Evidence, not authority: this area
> sits below the management rules of
> [GOVERNANCE.md §2](../management/GOVERNANCE.md#2-authority-hierarchy). A
> divergence between a record here and a higher document is a finding, never a
> new rule. Owner decisions M1 to M5 of 2026-12-21 and the Owner conditions of
> 2026-12-22 ([GOVERNANCE.md §13](../management/GOVERNANCE.md#13-decision-log)).

## 1. The three layers

| Layer | File | Role | Authority |
|---|---|---|---|
| Execution History | `execution-history.jsonl` (schema: `execution-history.schema.json`) | Records what happened | Evidence |
| Engineering Memory | [ENGINEERING_MEMORY.md](ENGINEERING_MEMORY.md) | Summarizes what repeated evidence suggests | Evidence |
| Learning Policy | [LEARNING_POLICY.md](LEARNING_POLICY.md) | Defines how suggestions may use that evidence | Management rule (Level 7) |

Governance remains the authority: the principle that AI executes and the
Engineering Owner governs (GOVERNANCE §2).

> AI executes.
> Rafael governs.
>
> Engineering Owner decision of 2026-12-22.

The memory improves the quality of future recommendations. It does not
transfer authority to the system, and no layer creates new authority.

## 2. Execution history

One JSON object per line, one line per completed execution unit, UTF-8, no
blank line inside the file. Append-only from the merge into `main`: once
merged, a line is never edited, reordered or deleted, and its id is never
reused. Before the merge, a line of the open delivery may still take the
rounds of a resumed run (§2.1). A correction is a new line (§6).

### 2.1 Fields (schema version 1)

Every field is required. A value that does not apply or was not recorded is
written as described in §3, never omitted and never guessed.

| Field | Type, unit | Source |
|---|---|---|
| `schema_version` | integer, `1` | this file |
| `execution_id` | `EXEC-nnn`, unique, never reused | assigned in order of appending |
| `task` | string, task id as in the record | hand-off or source row |
| `timestamp` | `YYYY-MM-DD` for backfilled lines; full ISO 8601 datetime for new lines | a backfilled timestamp is the date of the Appendix B section heading, not a measured start time, and is written as a date only; `NOT AVAILABLE` when the section states none. New lines (`source_ref` not starting with "Appendix B") record a full ISO 8601 datetime with a timezone |
| `role` | string, the role or unit description of the record | hand-off or source row |
| `risk_level` | `R0` to `R4` | the task's level, as recorded |
| `execution_class` | `E0` to `E3` | the unit's class, as recorded |
| `execution_mode` | `READ`, `WRITE`, `REVIEW`, `TEST`, `SECURITY_PROBE` | EXECUTION_MATRIX §12 |
| `worker` | string | EXECUTION_MATRIX §13 |
| `model` | string, the model id as recorded, with the record's own caveat | hand-off or source row |
| `provider` | string | hand-off |
| `specialist` | specialization, or `NONE` when the record says so | hand-off |
| `context_profile` | string | hand-off |
| `duration` | string, verbatim from the record with its unit; never summed or converted | hand-off or source row |
| `input_tokens`, `output_tokens` | integer | only as in §4 |
| `reported_cost` | number, USD, as reported | the tool or the provider Console |
| `cost_source` | `tool-reported` or `provider-console` | record |
| `patch_files` | integer | the figure labelled as such in the record |
| `patch_lines` | integer | the figure labelled "patch lines" (or equivalent) in the record. Never derived: not `added + removed`, not `+x/-y` |
| `rework_rounds` | integer | the figure the record labels as rework, with the scope of its source (below) |
| `divergences` | integer | the figure the record labels as divergences |
| `human_interventions` | integer | the record |
| `qe_verdict`, `ea_verdict`, `sa_verdict` | a verdict of GOVERNANCE §7.3, or `N/A` | the verdict issued **by this unit** when it is that role; `N/A` otherwise. When a unit issued several, the last one |
| `findings` | string, finding ids exactly as the source row writes them (for example `R18-1/2` stays as written). For a reviewer, the ids it issued; for an implementer, the ids addressed by its output (findings raised against its work); `N/A` for roles that neither issue nor address findings (Advisory producers, Specialists) | hand-off |
| `advisory_decision` | `ACCEPTED`, `ADJUSTED`, `REJECTED`, `N/A` | the Engineering Manager's decision on the Advisory this unit produced. `N/A` for a unit that is not an Advisory producer; `NOT AVAILABLE` only for an Advisory with no recorded decision |
| `advisory_override_reason` | string | the reason recorded with ADJUSTED or REJECTED |
| `result` | string, short outcome as recorded; no prompt, transcript or product content | hand-off |
| `source_ref` | where the line comes from: `Appendix B.n, row m` for backfill; `handoff: <reference>` for a new line | EM-added, approved by the Engineering Owner on 2026-12-22 as part of schema v1 (traceability only) |
| `token_source` | `tool-reported` or `harness-reported` | EM-added, approved by the Engineering Owner on 2026-12-22 as part of schema v1: the two counts are not comparable (EXECUTION_MATRIX B.2) |
| `total_tokens` | integer | EM-added, approved by the Engineering Owner on 2026-12-22 as part of schema v1: one cumulative counter, where a row gives a single total and no input/output split. Never a sum of legend parts; `token_source` states its origin |

No other field is allowed. The three additive fields (`source_ref`,
`token_source`, `total_tokens`) were approved by the Engineering Owner on
2026-12-22 as part of schema v1. They do not replace or rename any field of
decision M1. Changing a field, adding one or renaming one needs the
Engineering Owner (decision M1) and follows §2.2. Loosening the schema or the check
`tests/Unit/ExecutionHistoryTest.php` falls under
[GOVERNANCE.md §6.4](../management/GOVERNANCE.md#64-quality-gates).

`rework_rounds` has a different scope per source, and figures with different
scopes are not comparable:

- B.2: continuation rounds after QE, EA and SA findings.
- B.6 hand-off row: rework counted at hand-off, before QE, EA and SA.
- B.1: the header value.
- `handoff:` lines (granularity: one line per instance; a resumed run adds
  its rounds, findings and duration to that line, the token counter is the
  last cumulative value, and `rework_rounds` counts the rounds the unit was
  sent back; backfill lines follow their Appendix B rows, and EXEC-015 and
  EXEC-017 carry overlap marks; this holds only until the line is merged into
  `main`: after the merge, a resumed run gets a new line whose `result` names
  the earlier line and notes the overlap of the cumulative counter): the
  rounds in which the unit was sent back to change its
  own output after its hand-off, whether by Engineering Manager decision or
  review findings; continuations count.

`advisory_decision` was `NOT AVAILABLE` on the lines of units that are not
Advisory producers in the first V1 draft; after the Engineering Assurance
review those lines carry `N/A` and the schema enum was extended.

Verdict fields keep the verdict of the unit's own row. Where a row gives a
verdict without attributing it to an instance (the "Spot-check of the fixes:
PASS WITH NOTES" of B.6 row 8), the verdict fields are not changed and
`result` says it is not attributed.

### 2.2 Schema evolution

Any future field, and any change to the meaning, unit or allowed values of a
field that changes how executions are interpreted, requires an explicit
`schema_version` increment with an Engineering Owner decision. It is never a
silent change. Existing lines keep their `schema_version` and are not
rewritten.

## 3. NOT AVAILABLE and UNKNOWN

Every field except `schema_version`, `execution_id`, `task`, `source_ref`
accepts both strings.

- `NOT AVAILABLE`: the value was not recorded, or the record does not allow
  it to be read without calculation. Nothing was estimated.
- `UNKNOWN`: only where the source record itself says UNKNOWN.
- `N/A`: the role issues no such value, for example `findings` for a
  Specialist or an Advisory producer (roles that neither issue nor address
  findings), and `advisory_override_reason`
  when `advisory_decision` is `N/A` or `ACCEPTED`. It is not a missing value.
  The fields that use it: `qe_verdict`, `ea_verdict`, `sa_verdict`,
  `advisory_decision`, `advisory_override_reason`, `findings`.

### 3.1 Evidence classes

The history distinguishes how a value is known. Vocabulary:

| Class | Meaning |
|---|---|
| observed | The Engineering Manager saw it in an artifact that can be re-checked, such as a diff, numstat, commit or file |
| reported by tool | Emitted by an orchestration tool, the harness or a provider: cost, tokens, durations from notifications, worker STATUS claims |
| verified | A reported value checked against an independent source, with the check named |
| derived | Computed from other values. Forbidden in the history (nothing is derived, §2.1); allowed only in Memory patterns, for example `sample_size` and `confidence` |
| unknown | `UNKNOWN` (§3) |
| not available | `NOT AVAILABLE` (§3) |

Rule: a value reported by a tool or a provider is never relabelled as
verified without a recorded check. Until schema v2, free text in `result`
may add a caveat that weakens a value's class; it never strengthens it (never
verified or observed).

Mapping of the schema v1 fields. Every value in a field can also be `UNKNOWN`
or `NOT AVAILABLE` where §3 allows it. No V1 field is `verified`. No V1 field is derived in the history itself; values derived upstream in Appendix B are copied as recorded and flagged in the rows below.

| Field | Class in V1 | What carries a per-line variation |
|---|---|---|
| `schema_version`, `execution_id`, `task`, `source_ref` | observed (identifiers and references written by the Engineering Manager) | none |
| `timestamp` | observed for backfilled lines (the date of the Appendix B heading); reported by tool for new lines (start time from the tool or harness) | `source_ref` (Appendix B prefix or `handoff:`) |
| `role`, `risk_level`, `execution_class`, `worker`, `specialist`, `context_profile` | observed (the Engineering Manager's recorded decision or the hand-off) | none |
| `execution_mode` | observed for new lines; for the B.1 lines the mode was assigned after the fact, so it is derived upstream (Appendix B.1) | `source_ref` (Appendix B.1) |
| `model`, `provider` | reported by tool (id as the tool or harness records it, with the record's caveat). `model` on EXEC-009 and EXEC-010 is an EM inference ("inherited from the lead, not confirmed by billing"), as their `result` says | `result` caveat on those lines |
| `duration` | reported by tool, in every line, by design: no duration is cross-checked in V1. Values marked "in total" or "(n runs)" are sums taken as recorded in Appendix B; whether the harness produced them is not verified | none |
| `input_tokens`, `output_tokens`, `total_tokens` | reported by tool | `token_source` (`tool-reported`, `harness-reported`) |
| `reported_cost` | reported by tool or provider | `cost_source` (`tool-reported`, `provider-console`) |
| `patch_files`, `patch_lines` | observed where the record cites a diff or numstat; reported by tool where it is a worker claim | `source_ref` names the record |
| `rework_rounds`, `human_interventions`, `qe_verdict`, `ea_verdict`, `sa_verdict`, `findings`, `advisory_decision`, `advisory_override_reason` | observed (the Engineering Manager's record of rounds, verdicts and decisions) | none |
| `divergences` | reported by tool (the worker's STATUS claim) | none |
| `result` | observed, except a worker claim such as "DONE", which is reported by tool | `source_ref` names the record |

Decision (Engineering Manager, 2026-12-22): no per-line verification field is
added in V1. The static mapping plus the existing `cost_source`,
`token_source` and `source_ref` carry the class. Adversarial case: a reader
cannot tell from one line whether a duration was cross-checked; in V1 every
duration is reported, by design. What would flip it: a need to record
verified values per line. That would be schema v2 under §2.2.

## 4. Tokens

Counts are not interchangeable and are never added across sources.

- `tool-reported`: from an orchestration-tool worker, in the order of the
  Appendix B.4 legend "output / cache read / cache write / input".
  `output_tokens` is the first figure; `input_tokens` is the legend's
  "input" figure only. It excludes cache reads and cache writes, which have
  no field, and is not a measure of context size.
- `harness-reported`: one cumulative counter of an Agent-tool instance,
  meaning not verified (B.2, B.4). It is not an input or output split, so both
  fields are `NOT AVAILABLE`; the single figure is recorded in `total_tokens`.
- No token figure: `token_source` is `NOT AVAILABLE`, and then every token
  field is `NOT AVAILABLE`.
- Never add `total_tokens` across lines of one resumed instance: the
  cumulative counter of a later line includes the earlier ones.

## 5. What must never be recorded

API keys, secrets, `.env` content, credentials, full transcripts, prompts
that contain sensitive data, and product content that the record does not
need. The check `tests/Unit/ExecutionHistoryTest.php` looks for common
secret shapes. It is a net, not a guarantee: the author and the reviewers
read the line before it is committed. If a secret-looking value is found, do
not copy it; report "Potential secret detected in <path>. Value
intentionally redacted." and record nothing.

Shapes the check still misses:

- mixed-case tokens with digits below 40 characters, for example 39-character
  keys;
- `sk_live`-style and `xapp-` prefixes, short JWTs and passwords inside DSNs;
- uppercase hexadecimal and 32-character hexadecimal values, and a
  40-character hexadecimal token (it looks like a commit SHA);
- a long token without a digit, an uppercase or a lowercase letter;
- a value split by spaces or line breaks, or in an unusual encoding;
- any credential whose label is not in the detector: the labelled detector
  covers only the listed labels (secret, token, password, passwd, pwd,
  senha, chave, credencial, api key, access key, bearer, authorization).

The check scans each raw line and every decoded string value, and also looks
for e-mail addresses, CPF numbers and `Bearer` headers. A reading by a person
stays required.

## 6. Append-only procedure

Only the Engineering Manager writes `execution-history.jsonl` and the entries
and review log of ENGINEERING_MEMORY.md. No worker does, including workers of
an orchestration tool, and a worker patch that touches those files is
refused. Any automated append needs an Engineering Owner decision. This file,
LEARNING_POLICY.md and the schema follow the normal change process:
implementer, then the reviews the Risk Level requires; a field change also
needs the Engineering Owner (M1)
([LEARNING_POLICY.md §2](LEARNING_POLICY.md#2-who-does-what)).

1. The Engineering Manager appends lines at the hand-off or close-out of a
   unit ([WORKFLOW.md §3](../management/WORKFLOW.md#3-hand-off-package)),
   never earlier; QE, EA, SA, Platform and Specialists provide evidence.
   Named exception (EM decision, 2026-12-22): EXEC-030, EXEC-033 and EXEC-034
   are P4-T06 units completed before V1 was adopted and are recorded facts.
   The remaining P4-T06 units are appended only after P4-T06 closes, is
   abandoned or is cancelled, one line per unit, including CHANGES REQUESTED
   rounds, each with its own `handoff:` `source_ref`. The general rule applies
   from adoption on
   ([LEARNING_POLICY.md §3](LEARNING_POLICY.md#3-what-patterns-may-influence-and-how-they-may-be-used)).
2. Before committing, the Engineering Manager runs
   `git diff --cached --numstat -- .engineering/memory/execution-history.jsonl`.
   On the branch, the check is
   `git diff --numstat $(git merge-base origin/main HEAD)...HEAD -- .engineering/memory/execution-history.jsonl`.
   In both cases the output must be non-empty when lines were appended, and
   the deletion column must be 0. Empty output means "no change", never "0
   deletions". Append-only and never-reuse apply from the merge into `main`,
   which is what this merge-base check measures.
3. The hand-off lists the SHA-256 of each appended line (bytes without the
   newline). The line hashes of the existing lines are verified against the
   base branch by Engineering Assurance where the risk level requires it,
   otherwise by Quality Engineering.
4. A correction is a new line with a new `execution_id`, with
   `source_ref` naming the corrected one. The old line stays.
5. The JSONL diff of the pull request contains only `+` lines at the end of
   the file. Any `-` line, or a `+` line that is not at the end, stops the
   merge. The Engineering Owner reviews this in the pull request review,
   which exists at every risk level.
6. Provenance of appended lines:
   (a) the number of added lines in the numstat must equal the number of
   lines the Engineering Manager appended in that delivery, as listed in its
   hand-off;
   (b) Engineering Assurance, or Quality Engineering where no Engineering
   Assurance is required, checks every added line against the hand-off hash
   list, not only the existing lines;
   (c) each `handoff:` `source_ref` must resolve to an existing report
   section or row;
   (d) the Engineering Manager runs `git status -- .engineering/memory`
   after each worker unit and before its own append, and refuses any worker
   change there.
7. `ExecutionHistoryTest` does not and cannot prove append-only. No CI step
   enforces it in V1 ([ENG-FIND-044](../management/ENGINEERING_FINDINGS.md#eng-find-044));
   adding one needs Engineering Owner approval.

## 7. Backfill rules (V1, 2026-12-21)

- Source: one line per completed unit recorded in a row of
  [EXECUTION_MATRIX.md Appendix B](../management/EXECUTION_MATRIX.md#appendix-b--historical-execution-evidence-2026-12-15)
  (B.1, B.2, B.4, B.6). B.3 has no row of its own: its unit is the B.1
  `advisory-p4-t05` row, and B.3 supplies its date and its ADJUSTED decision.
- Excluded, because they are not units: the B.4 "Provider cost of the model
  runs" row (a pending figure); the Engineering Manager rows B.6 "Pre-session
  checks" and B.6 "Hand-off and gates"; and the minimal Haiku smoke calls
  of B.4 (probes). Numbering in `source_ref` counts every table row, so these
  row numbers are skipped (B.4 row 9, B.6 rows 4 and 6).
- Criterion: an Engineering Manager row is not an execution unit. Its figures
  that describe a unit's output go on that unit's line, with both rows in
  `source_ref` (the patch figures and the rework count of B.6 row 6 are on
  the line of B.6 row 5).
- A row that describes a distinct instance, such as the re-check of B.6 row 8
  by a fresh instance, has its own line, placed after its parent.
- Lines of one resumed instance overlap, and `result` says so (§4: never add
  `total_tokens` across lines).
- B.1 modes were assigned after the fact (Appendix B.1: "Modes of the
  pre-V1.1 rows were assigned after the fact"). A sandbox WRITE is not comparable with a checkout WRITE. The lines
  that carry the qualifier at the start of `result` are EXEC-016 and EXEC-024
  ("WRITE (isolated worker sandbox): ", barrier sessions that produce a
  patch), EXEC-023 ("WRITE (sandbox): ") and EXEC-029 ("WRITE (sandbox
  tooling): ").
- Values are copied exactly. Nothing is estimated, summed or derived. Where a
  row does not give a value, the field is `NOT AVAILABLE`.
- `execution_id`s follow the order of the Appendix B rows.
- Appendix B rows were not modified. The Appendix is closed to new
  structured data from 2026-12-21 and stays as the historical record.
- "Capability" (EXECUTION_MATRIX §14.5) has no field in M1 and was not
  recorded.

## 8. Comparability and n = 1

`n = 1` is an observation, not a pattern. The single P4-T05 WRITE sample
(EXEC-024) supports no conclusion; the Advisory answer is `INSUFFICIENT
EVIDENCE` ([LEARNING_POLICY.md §5](LEARNING_POLICY.md#5-citation-format)). Lines are not comparable unless
the comparability key of
[LEARNING_POLICY.md §7](LEARNING_POLICY.md#7-comparability-thresholds-and-pattern-format)
matches. The
backfilled lines come from six differently scoped pilots and were not
recorded for statistics.

## 9. Version history

| Version | Date | Change |
|---|---|---|
| 1 | 2026-12-21 | Schema v1, 29 backfilled lines, AGENT-INFRA-04; `total_tokens` added (EM decision, continuation round 1). After the Engineering Assurance review: `advisory_decision` `N/A`, `findings` and `result` corrections on EXEC-016, 017, 020, 024, 026, 027, procedure and scope rules. Bootstrap exception: the backfill and its fixes were written by two Agent-tool implementer instances under Engineering Manager briefs; they were reviewed by Quality Engineering, Engineering Assurance and Security Assurance, with the final test round spot-checked by Quality Engineering and the final texts by Engineering Assurance (LEARNING_POLICY §2). The Engineering Manager then set `advisory_override_reason` to `N/A` wherever `advisory_decision` is `N/A`, and appended EXEC-030 to EXEC-037, the units of 2026-12-21 up to the Engineering Assurance fix round; `handoff:` line granularity and provenance rules, detector widened (SA notes) |
| 1 | 2026-12-22 | Owner conditions of 2026-12-22 applied before merge; still version 1 |
