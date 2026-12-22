# Report — P4-T06, authorization and scope confirmation (close-out)

> Evidence, not authority. Task P4-T06, risk R3. Branch
> `p4-t06-authorization-scope`, merged into `main` by the Engineering Owner
> through PR #22 on 2026-12-22. The decisions are recorded in
> [GOVERNANCE.md §13](../management/GOVERNANCE.md#13-decision-log); the product
> record is the T06 section of
> [p4-assessments.md](../../docs/product/phases/p4-assessments.md).

## 1. Scope

P4-T06 delivers the confirmation of the frozen authorization at the start of
an assessment:

- the `show` and the index return `authorized_scope_sha256`;
- the internal start takes the confirmation and recomputes the hash on the
  locked state;
- a mismatch is a 409 with no write, no event and no audit row;
- the `assessment_started` audit row records the hash of the frozen copy.

The route `POST .../start` and the permission `assessments.start` stay with
P4-T07 (decision D1).

Two commits, kept separate by the Engineering Owner's decision of 2026-12-22:

| Commit | Content |
|---|---|
| `7d29f17` | algorithm v1: scope, reference and responsible |
| `3075ebf` | algorithm v2: v1 plus `authorized_from` and `authorized_until`, replacing v1 before the merge |

Merge commit: `7d5fee60b4371446365e604c98e1348665e54ab1`.

## 2. Decisions

| Date | Decision | Record |
|---|---|---|
| 2026-12-21 | Framing R3 and D1 to D4 | GOVERNANCE §13 |
| 2026-12-21 | Execution via the Agent tool, without Alethe WRITE | Trello card, EXEC-030 |
| 2026-12-22 | Algorithm v2 with the window, in P4-T06 before the merge | GOVERNANCE §13 |
| 2026-12-22 | P4-T06 approved for PR; both commits kept; field name `authorized_scope_sha256` kept; merge by the Engineering Owner | GOVERNANCE §13 |

## 3. Units

Notes on the table:

- **Before this report:** units A1, U0a and U0b are EXEC-030, EXEC-033 and
  EXEC-034. They are described in the AGENT-INFRA-04 report §3.
- **This report:** the rows below are the remaining P4-T06 units. Under the
  named exception of the memory README §6, step 1, their lines are appended
  only after the close-out: EXEC-039 to EXEC-047, in the order of the table.
- **Durations and token counters:** from the harness notification of each run.
  A resumed instance's counter is cumulative. No figure is summed or converted
  except milliseconds to seconds.
- **Start times:** the creation time of the harness task output file. A
  resumed run's line carries the instance start.
- **Execution Class:**
  - U1, U2, U3 and U4: as written in their briefs.
  - U1b, U5, U6, U7 and U8: no class was written in their briefs, so the class
    is `NOT AVAILABLE`.
- **Execution Mode:**
  - U1 and U2: as written in their briefs.
  - U3, U4, U1b and U5 to U8: no brief set a mode. The EM assigned each mode
    after the fact, from the unit's role and report, and each line's `result`
    says so. These modes are therefore not observed values.
- **Gap in the briefs:** 5 of 9 briefs recorded no class and 7 of 9 no mode,
  although EXECUTION_MATRIX §13 asks the EM to record both in the plan. So no
  one can check U5, a Sonnet WRITE unit, against the §14.6 E3 floor. U5's
  delta was reviewed by Opus QE, EA and SA. For P4-T07, the EM writes class
  and mode in every brief. If the gap repeats, the EM opens a finding.
- **Model floor:** the Engineering Assurance and Security Assurance units ran
  on `claude-opus-5-5` (EXECUTION_MATRIX §14.6).
- **Provider and worker:** `claude` and the Agent tool for all units. No unit
  committed, pushed or opened a pull request.
- **Patch figures:** no unit recorded a figure labelled as patch files or
  patch lines, so both are `NOT AVAILABLE`.

| Unit | Role | Model | Class / Mode | Start (UTC) | Duration | Tokens (harness-reported) | Result |
|---|---|---|---|---|---|---|---|
| U1 | Backend Engineer (implementer); brief: D1 to D4, the EM decisions, the advice of U0a and U0b | claude-opus-5-5 | E3 / WRITE | 2026-12-21T22:02:19Z | 1,502.2 s | 224,748 | DONE; not sent back. Of the findings against its output (QE-1 to QE-4, EA-1 to EA-7, SA-1 to SA-4), the fresh instance U1b fixed QE-1, QE-3, QE-4, EA-3, EA-6, SA-1 and SA-3. Algorithm v2 (U5) resolved EA-1. The EM recorded EA-7. Security Assurance decided EA-2 as docs only. QE-2 and EA-4 got no change. EA-5, SA-2 and SA-4 became P4-T07 notes |
| U2 | Quality Engineer; brief: the change, D1 to D4, the algorithm v1 text | claude-sonnet-5-5 | E2 / TEST | 2026-12-21T22:28:03Z | 1,406.9 s | 147,032 | PASS WITH NOTES (QE-1 to QE-4); 42 mutations, 40 killed, 2 survivors explained; not resumed |
| U3 | Engineering Assurance; brief: the change, D1 to D4, the EM decisions | claude-opus-5-5 | E2 / REVIEW | 2026-12-21T22:52:48Z | 410.7 s review + 93.5 s fix-round spot-check (same instance, resumed) | cumulative: 156,937 after the review, 177,615 after the spot-check | PASS WITH NOTES (EA-1 to EA-7; EA-1 went to the Engineering Owner and was resolved by algorithm v2), then spot-check PASS WITH NOTES (EA-8, EA-9). The EM applied both at the gate: EA-8 by adding the two new tests to the phase-doc test table, EA-9 by citing audit.md by section, not by line, in threat-model row 139 |
| U4 | Security Assurance; brief: the change, EA-2, the security references | claude-opus-5-5 | E2 / SECURITY_PROBE | 2026-12-21T23:00:14Z | first run not recorded (the session ended first); 61.3 s after resume + 55.5 s re-check (same instance, resumed) | cumulative: 140,865 after the review, 152,910 after the re-check | CHANGES REQUESTED (SA-1, documentation only; SA-2 to SA-4 notes; EA-2 decided "docs now, no code"), then re-check PASS WITH NOTES |
| U1b | Backend Engineer (implementer, fresh instance); brief: the EM fix brief QE-1, QE-3, QE-4, EA-3, EA-6, SA-1, SA-3 and the P4-T07 notes | claude-sonnet-5-5 | NOT AVAILABLE / WRITE | 2026-12-22T13:03:53Z | 852.5 s | 104,840 | DONE; two tests (QE-1, QE-3), the comment (QE-4), the docs and docblocks; the QE-1 test fails under its mutation |
| U5 | Backend Engineer (implementer, algorithm v2); brief: the EM framing V2-1 to V2-8 and the Engineering Owner decision of 2026-12-22 | claude-sonnet-5-5 | NOT AVAILABLE / WRITE | 2026-12-22T15:06:17Z | 344.5 s + 156.9 s (QE2-1 to QE2-7) + 162.6 s (final notes), same instance, resumed | cumulative: 126,718 after the first run, 141,816 after round 2, 168,552 after round 3 | DONE. Sent back twice. The final round changed `app/` only in comments, checked by the EM with a token comparison |
| U6 | Quality Engineer (algorithm v2); brief: the v2 delta, V2-1 to V2-8 | claude-opus-5-5 | NOT AVAILABLE / TEST | 2026-12-22T15:12:34Z | 2,165.7 s for the review, which includes waiting on its own background mutation run; 2,469.5 s reported at the re-check | cumulative: 183,554 after the review, 208,020 after the re-check | CHANGES REQUESTED (QE2-1 and QE2-2 required; 20 mutants, 19 killed), then re-check PASS WITH NOTES (QE2-8, QE2-9) |
| U7 | Engineering Assurance (algorithm v2); brief: the v2 delta, the Engineering Owner decision | claude-opus-5-5 | NOT AVAILABLE / REVIEW | 2026-12-22T15:54:04Z | 450.5 s | 165,002 | PASS WITH NOTES (EA2-1 to EA2-7, EA2-O1); not resumed |
| U8 | Security Assurance (algorithm v2); brief: the v2 delta, the audit and threat-model records | claude-opus-5-5 | NOT AVAILABLE / REVIEW | 2026-12-22T16:02:06Z | 374.7 s | 147,855 | PASS WITH NOTES (SA2-1 to SA2-5); no Owner decision; not resumed |

**U6 durations:** the re-check was requested while the instance was still
running its background work. The second figure is the harness value at that
notification and may include the review time. The two figures are not summed.

**U8 mode:** U8 ran 274 existing targeted tests on `napi_test` and no probe
script. Its report records attack scenarios but no probe run, so the EM
assigned REVIEW after the fact. Running tests does not make a unit a probe
(EXECUTION_MATRIX §12). The v1 Security Assurance (U4) ran a probe script.

## 4. Reviews and outcome

| Round | QE | EA | SA |
|---|---|---|---|
| v1 | PASS WITH NOTES | PASS WITH NOTES, spot-check PASS WITH NOTES | CHANGES REQUESTED, re-check PASS WITH NOTES |
| v2 | CHANGES REQUESTED, re-check PASS WITH NOTES | PASS WITH NOTES | PASS WITH NOTES |

Gates:

| Run | Result |
|---|---|
| Engineering Manager, final tree of PR #22 | `composer test` 1281 passed, 6162 assertions; `composer lint` and `composer analyse` passed |
| Engineering Manager, close-out tree | `composer test` 1281 passed; `composer lint` and `composer analyse` passed |
| PR #22 | "Quality gates" and "GitGuardian Security Checks" passed |
| `main` CI on the merge commit | passed |

Open after the close-out, not resolved by P4-T06:

- RK4 stays OPEN until the P4-T08 JUDGE.
- The P4-T07 notes in the phase doc: EA-4, EA-5, SA-2, SA-4, SA2-3 and SA2-5.
- SADR-1 to SADR-4 stay with AGENT-INFRA-04B.
- An Engineering Owner question: should ADR-0015 point to algorithm v2 when it
  is accepted?
- A verifier outside PHP must reproduce the PHP `json_encode` behaviour and the
  six-digit instant format. Supporting one is a v3 and needs an Owner
  decision.

## 5. History lines appended

The Engineering Manager appended EXEC-039 to EXEC-047, one line per unit of
§3, in table order. SHA-256 of each line, over its bytes without the newline:

| Line | Unit | SHA-256 |
|---|---|---|
| EXEC-039 | U1 | `65bcb7164d35e804e1ef2c50d12cbbdf4b8c8f61347970123ae90c4375bc73d2` |
| EXEC-040 | U2 | `2140919e1476b35cee14cf10cdc6144b73d002fe5d424326efb796de90c0b964` |
| EXEC-041 | U3 | `cc4148506d56f967abcaf7c04b494db09110801b0cd719e9793347abddbefd5b` |
| EXEC-042 | U4 | `4df1af761324a8b180a1406dcaafbe09e95115e85c362a2a365245dae54603b9` |
| EXEC-043 | U1b | `267bf08072a182df2ad6ba94017f0c3a2217f445c38ebef013c97a208b400029` |
| EXEC-044 | U5 | `56a75ebaf993762c3f351419727232e5b2d94bda29bbe6ffdbe5796d12e37c4c` |
| EXEC-045 | U6 | `572f3c564a1ac42161cf3652a2616c57a9cf46209a016d2fe17679847477f058` |
| EXEC-046 | U7 | `63ded88f1d11e80ee1384e3adf2b2d5bd7d7bc48b618b0e981d64697db5e7b89` |
| EXEC-047 | U8 | `3ef4d64c07f675d83f7d9eae53050ffb52bf49f38a1a6bda7ffc207baf28cc30` |
