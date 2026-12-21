# Report — AGENT-INFRA-04, Engineering Memory / Learning Policy V1

> 2026-12-21 · branch `agent-infra-04-engineering-memory`, base `e3cd5dc` ·
> Engineering System work only. This report is history, not authority
> ([GOVERNANCE.md §1](../management/GOVERNANCE.md#1-one-engineering-system-several-agent-adapters)).
> It is the durable source the `handoff:` lines of the execution history cite
> ([README.md](../memory/README.md)).

## 1. Scope

The Engineering Owner's decisions M1 to M5 of 2026-12-21 are recorded
verbatim in [GOVERNANCE.md §13](../management/GOVERNANCE.md#13-decision-log).
This task formalizes three layers below Governance:

- **Execution History:** facts, recorded in `.engineering/memory/execution-history.jsonl` (schema v1).
- **Engineering Memory:** derived patterns, in `ENGINEERING_MEMORY.md`. It holds observations only and no pattern.
- **Learning Policy:** how patterns may inform an Execution Advisory, in `LEARNING_POLICY.md` (Level 7).

**Classification:** Risk R3, Execution E2. Alethe WRITE is not authorized for V1; Alethe READ is allowed for analysis.

**Not touched:**
- `app/`, `routes/`, `database/`, `config/`;
- dependencies and CI;
- the Appendix B rows (Appendix B is closed to new structured data but kept);
- the earlier GOVERNANCE §13 rows;
- `CLAUDE.md` and `AGENTS.md`.

## 2. Decisions

- **Execution Advisory (Alethe READ, Haiku):** ADJUSTED, capability: no. The adjustments:
  - fields `source_ref` and `token_source`;
  - the EM verified that the check does not touch the database;
  - full Appendix B reading;
  - the append-only procedure.
- **Later Engineering Manager decisions:**
  - field `total_tokens`;
  - backfilled timestamps are the date of the section heading;
  - Engineering Manager rows of Appendix B are not execution units;
  - the fixes after each review (§4).
- **Specialist trigger of the Advisory (test over about 150 lines):** no Specialist. The test checks schema, format and regex only. The Quality Engineer ran 51 mutation runs, and Engineering Assurance reviewed the test. A Specialist would be needed if the test gained logic beyond those checks.
- **Pending the Engineering Owner's confirmation at merge:**
  - the three fields beyond the M1 list;
  - in V1, Owner approval for every promotion to SUPPORTED;
  - whether to add a CI append-only check (ENG-FIND-044);
  - whether `CLAUDE.md` and `AGENTS.md` should list `LEARNING_POLICY.md` among the management rules (EA-14).

## 3. Units

Notes on the table:

- **Durations:** Alethe durations come from the orchestration `state.json`. Agent-tool durations and token counters come from the harness notification of each run; a resumed instance's counter is cumulative.
- **Start times:** Alethe start times come from `state.json`. Agent-tool start times come from the creation time of the harness task output file. A resumed run's start was not recorded, so its line carries the instance start.
- **Execution Class:**
  - A1 and A2: EXECUTION_MATRIX §14.6.
  - U0a and U0b: the P4-T06 Advisory plan, which the Engineering Manager accepted.
  - U2: this task's Advisory.
  - U3: this task's Advisory.
  - U4: the §14.6 floor.
  - U2b: the Engineering Manager's fix brief.
- **Provider:** `claude` for all units. Alethe runs the `claude` provider, and the Agent tool runs inside Claude Code.
- **One line per instance:** in the execution history each Agent-tool instance has one line; a resumed run adds its rounds, findings and duration to that line, and the counter is the last cumulative value. Units A1 to U2b map to EXEC-030 to EXEC-037, and Security Assurance to EXEC-038.
- **No commit:** no unit committed, pushed or opened a pull request.

| Unit | Task | Role | Model | Class / Mode | Start (UTC) | Duration | Tokens and cost | Result |
|---|---|---|---|---|---|---|---|---|
| A1 | P4-T06 | Execution Advisory (Alethe orchestration `20261221-145642-p4-t06-and-agent-infra-04-execution-advi`, worker `advisory-p4-t06`) | claude-haiku-5-5 | E1 / READ | 2026-12-21T17:56:44Z | 99.984 s | tool-reported: input 8, output 21,418, cache read 75,256, cache write 47,366; USD 0.02171656 | DONE; EM decision ACCEPTED |
| A2 | AGENT-INFRA-04 | Execution Advisory (same orchestration, worker `advisory-agent-infra-04`) | claude-haiku-5-5 | E1 / READ | 2026-12-21T17:56:44Z | 102.953 s | tool-reported: input 6, output 21,534, cache read 32,636, cache write 32,823; USD 0.01824366 | DONE_WITH_CONCERNS; EM decision ADJUSTED, capability: no |
| U2 | AGENT-INFRA-04 | Backend Engineer (implementer); brief: framing, M1 to M5, Appendix B | claude-sonnet-5-5 | E2 / WRITE | 2026-12-21T18:02:28Z | 1,580.6 s over the first run, one continuation and two fix rounds | harness-reported, cumulative: 191,697 | DONE; 3 rounds sent back: continuation (EM decisions), fix 1 (QE-1 to QE-11), fix 2 (QE-12, QE-13) |
| U0a | P4-T06 | Engineering Specialist, Laravel; brief: D2, ADR-0015, the start Action and its event | claude-sonnet-5-5 | E2 / READ | 2026-12-21T18:06:36Z | 122.3 s | harness-reported: 100,213 | DONE; input to the P4-T06 implementer, not a decision |
| U0b | P4-T06 | Engineering Specialist, Laravel Testing; brief: D3, D4, SA-3, the assessment tests | claude-opus-5-5 | E2 / READ | 2026-12-21T18:06:36Z | 449.9 s | harness-reported: 159,425 | DONE; input to the P4-T06 implementer, not a decision |
| U3 | AGENT-INFRA-04 | Quality Engineer; brief: the change, Appendix B, M1 to M5 | claude-sonnet-5-5 | E2 / TEST | 2026-12-21T18:15:59Z | 386.3 s review + 181.6 s re-check + 312.1 s final test spot-check (same instance, resumed) | harness-reported, cumulative: 184,305 after the re-check, 214,147 after the spot-check | CHANGES REQUESTED (QE-1 to QE-11), then PASS WITH NOTES (QE-12, QE-13), then a final spot-check of the reworked test PASS WITH NOTES (QE-14 to QE-16, fixed in round T1 to T3). The EM's brief named the verdict "APPROVED WITH NOTES", which is not a §7.3 name. 51 mutation runs on scratch copies |
| U4 | AGENT-INFRA-04 | Engineering Assurance; brief: the change, M1 to M5, the EM records | claude-opus-5-5 | E3 / REVIEW | 2026-12-21T18:30:02Z | 732.4 s review; re-check 278.9 s and final spot-check 195.4 s (same instance, resumed) | harness-reported, cumulative: 207,676 after the review, 266,760 after the re-check, 303,016 after the spot-check | CHANGES REQUESTED (EA-1 to EA-14), then PASS WITH NOTES (N1 to N8), then PASS WITH NOTES (spot-check F1 to F5) |
| U2b | AGENT-INFRA-04 | Backend Engineer (implementer, fresh instance); brief: EM fix brief H1 to H13, then notes N1 to N8, S1 to S6, T1 to T3 and F1, F3, F5 | claude-sonnet-5-5 | E2 / WRITE | 2026-12-21T18:43:22Z | 231.4 s for H1 to H13; 67.8 s for N1 to N8, 74.1 s for S1 to S6, 50.7 s for T1 to T3 and 32.0 s for F1, F3, F5 (same instance, resumed) | harness-reported, cumulative: 143,243 after H1 to H13, 157,163 after N1 to N8, 172,259 after S1 to S6, 180,367 after T1 to T3, 186,513 after F1, F3, F5 | DONE |
| U5 | AGENT-INFRA-04 | Security Assurance; brief: the change, this report, M1 to M5 | claude-opus-5-5 | E3 / SECURITY_PROBE | 2026-12-21T18:56:30Z | first run not recorded (stopped by a provider rate limit); 93.4 s after resume (same instance) | harness-reported, cumulative: 181,981 | PASS WITH NOTES (SA-1 to SA-6) |

The U2b, U3 and U4 rows include their resumed rounds up to the final spot-checks (§4).

## 4. Reviews

- **Quality Engineer (U3).**
  - Findings: one wrong verdict value (QE-1); patch figures on an Engineering Manager row (QE-2); interpretive rework; overlapping cumulative counters; token semantics; omitted nested units; mode caveats; the observation header; Advisory process gaps; wording; test blind spots.
  - Outcome: all fixed (F1 to F11, G1 to G3).
- **Engineering Assurance (U4).**
  - Findings: the append-only command returned empty output (EA-1); rules in an evidence file (EA-2); observations without their related lines and an unclear rework scope (EA-3); the citation check (EA-4); facts vs pattern citations (EA-5); reviewer wording (EA-6); detector false positives (EA-7); the gate inventory (EA-8); the writer rule (EA-9); the proposal safeguards (EA-10); attributions (EA-11); unenforced rules (EA-12); the records (EA-13); entrypoints (EA-14, with the Owner).
  - Outcome: fixed through H1 to H13 and EM edits; the re-check notes N1 to N8 were fixed in the next round.
- **Security Assurance (U5).**
  - Verdict: PASS WITH NOTES. No secret and no personal data; no document lets a pattern lower a floor, remove Security Assurance or authorize WRITE.
  - Notes: appended lines have no provenance check (SA-1); detector misses (SA-2); memory text not declared data (SA-3); `.engineering/` ships in the image, not web-served (SA-4); inconsistent line granularity (SA-5); the Security Assurance trigger and the Execution Class left to the proposer (SA-6).
  - Outcome: S1 to S6 (provenance steps, wider detector with decoded-value scan, data-not-instructions rule, mechanical Security Assurance trigger and Class never-list item, one line per instance until merge). SA-4 becomes ENG-FIND-045 (OPEN), for a separate R3 platform task.
- **Final spot-checks.**
  - Quality Engineer on the reworked test: PASS WITH NOTES (QE-14 to QE-16), fixed in T1 to T3.
  - Engineering Assurance on the texts and records: PASS WITH NOTES (F1 to F5): the one-line-per-instance rule bounded at the merge into `main`, this report refreshed, `findings` defined per role, the post-spot-check history edits listed below, the §13 list completed. These fixes were made after the spot-check and are visible in the pull request.

### History state reviewed and edited after review

Engineering Assurance verified the history at 38 lines, SHA-256 `407f7f9f67f1d530cc8c1143421553738222608f1e516c0f81f7082984cf6667`. After that review the Engineering Manager changed only these fields:

- EXEC-032 and EXEC-037 `findings`: from `N/A` to the ids addressed by their output (F3).
- EXEC-036: duration, counter and `result` extended with the final spot-check; verdict stays PASS WITH NOTES; `findings` adds F1 to F5.
- EXEC-037: the final wording round added (rework 4, counter 186,513, duration, `result`).
- EXEC-038 `result`: its hash check names the r4 list.


## 5. Engineering Gate

| Component | Concrete problem | Simpler alternative considered | Decision |
|---|---|---|---|
| `execution-history.jsonl` and schema v1 | Execution facts were spread over Appendix B tables that are hard to query and to extend (N9, B.5) | Keep adding Appendix B rows | Owner decision M1 |
| `tests/Unit/ExecutionHistoryTest.php` | The dataset needs a mechanical check for format, schema and secret-looking values; a review alone misses them | A review checklist only | Kept. It is database-free and adds no dependency, and it reads only the supported schema keywords |
| `ENGINEERING_MEMORY.md`, `LEARNING_POLICY.md` | Owner decisions M2 to M4 need a place for patterns and for the rules on their use | Put both in EXECUTION_MATRIX | Kept separate. History and memory are evidence; the policy is a Level 7 rule |
