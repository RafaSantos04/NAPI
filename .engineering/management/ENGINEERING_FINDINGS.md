# NAPI — Engineering Findings (bootstrap audit)

> Audit of 2026-12-06 against commit `a71995c` (`main`), working tree with
> one uncommitted change (`.gitignore`). Read, analyze, document: no product
> code, migration, test or dependency was changed.
> This register is separate from the project's existing `docs/findings/README.md`
> (FIND-001…043), which stays authoritative for its own items. Where an
> existing FIND already covers a problem, it is referenced, not duplicated.
> Classification labels: CONFIRMED, DOCUMENTED, CONVENTION, INCONSISTENT,
> TECH-DEBT, UNKNOWN (see [ARCHITECTURE.md](../architecture/ARCHITECTURE.md#evidence-labels)),
> plus the tag **ADR CANDIDATE** for an important decision without an ADR.
> Recommendations are proposals for human review, not policy.
>
> **Update 2026-12-06 (governance consolidation):** every finding now has a
> **Status** (OPEN or RESOLVED). A resolved finding keeps its original text
> and adds Resolution, Evidence and Date; nothing is deleted. ENG-FIND-027 to
> 029 were added. Report: [2026-12-06-governance-consolidation.md](../reports/2026-12-06-governance-consolidation.md).
>
> **Update 2026-12-06 (Agent System V1):** ENG-FIND-028 resolved by an
> approved constitutional amendment; ENG-FIND-030 and 031 were added. Report:
> [2026-12-06-agent-system-v1.md](../reports/2026-12-06-agent-system-v1.md).
>
> **Update 2026-12-06 (governance follow-up):** ENG-FIND-030 and 031
> resolved by explicit Engineering Owner decisions
> ([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)).
>
> **Update 2026-12-07 (Golden Path #1, PLATFORM-01):** ENG-FIND-032 was
> found by the first workflow run through the Agent System and resolved the
> same day by an Engineering Owner decision. ENG-FIND-033, 034 and 035 were
> recorded by the same task and stay OPEN.
>
> **Update 2026-12-07 (PLATFORM-01, first real CI runs):** ENG-FIND-036 and
> 037 were recorded while fixing the first red CI runs; both stay OPEN.
>
> **Update 2026-12-08 (PLATFORM-01, first green CI runs):** ENG-FIND-001
> criteria 1 and 2 are met by real runs; criteria 3 and 4 are pending, so
> ENG-FIND-001 and ENG-FIND-036 stay OPEN and the CI is AUTOMATED, not
> ENFORCED.
>
> **Update 2026-12-09 (PLATFORM-01, required check):** all four ENG-FIND-001
> criteria have real evidence (criterion 3 by PR #6, a pure Pint style
> violation), and `Quality gates` is a required check of `main`. ENG-FIND-001 and ENG-FIND-036 are RESOLVED, and the three quality
> gates are ENFORCED for integration into `main`, within the residual
> limitation the Engineering Owner accepted.
>
> **Update 2026-12-10 (GOV-03):** ENG-FIND-037 resolved by an Engineering
> Owner decision: keep the current state, option (a) of its Recommendation
> ([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)).
>
> **Update 2026-12-13 (P4-T03):** ENG-FIND-038, 039 and 040 were recorded
> during the P4-T03 reviews, by Engineering Owner decision
> ([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)); all three stay OPEN.
>
> **Update 2026-12-14 (AGENT-INFRA-01):** ENG-FIND-041 was recorded when the
> Alethe Orchestration Skill was integrated, by Engineering Owner decision
> (D5, [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)); it stays OPEN.
> ENG-FIND-042 (write-mode worker permissions) was recorded by Security
> Assurance in the same task and decided by the Engineering Owner the same
> day (option 1 with a controlled pilot of option 3,
> [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)); it stays OPEN.
>
> **Update 2026-12-15 (fix-eng-find-040-token-test-clock):** ENG-FIND-040 is
> RESOLVED: the test freezes the clock; it had also failed in CI on PR #13.
>
> **Update 2026-12-15 (P4-T04):** ENG-FIND-043 was recorded with the approval
> of the P4-T04 approach, at the Engineering Owner's request (decision T6,
> [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)); it stays OPEN, for the
> P4-T08 JUDGE.
>
> **Update 2026-12-21 (AGENT-INFRA-04):** ENG-FIND-044 was recorded after the
> Engineering Assurance review of the execution history; it stays OPEN.
> ENG-FIND-045 was recorded after the Security Assurance review of the same
> task; it stays OPEN.

## Summary

| ID | Title | Area | Classification | Human decision | Status |
|---|---|---|---|---|---|
| [ENG-FIND-001](#eng-find-001) | No CI: every quality gate is manual | Quality | TECH-DEBT | YES | RESOLVED 2026-12-09 |
| [ENG-FIND-002](#eng-find-002) | Container start runs `migrate --force` and `db:seed --force` with no gate or backup step | Operations / Database | TECH-DEBT | YES | OPEN |
| [ENG-FIND-003](#eng-find-003) | No written rule that merged migrations are immutable | Database | CONVENTION · ADR CANDIDATE | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-004](#eng-find-004) | Organization roles grant by exclusion lists (default-allow for new keys) | Authorization | TECH-DEBT | YES | OPEN |
| [ENG-FIND-005](#eng-find-005) | Login token is created in the controller, outside `IssueAccessToken` | Authentication | INCONSISTENT | NO | OPEN |
| [ENG-FIND-006](#eng-find-006) | Two pagination contracts (`GET /tokens` differs) | API | INCONSISTENT | YES | OPEN |
| [ENG-FIND-007](#eng-find-007) | Non-uniform envelopes and IAM read denials (FIND-020 remainder) | API / Authorization | INCONSISTENT | YES | OPEN |
| [ENG-FIND-008](#eng-find-008) | Policies registered two ways (explicit vs auto-discovery) | Authorization | INCONSISTENT | NO | OPEN |
| [ENG-FIND-009](#eng-find-009) | `OrganizationMembership` keeps tenant and user in `#[Fillable]` | Tenancy | INCONSISTENT | NO | OPEN |
| [ENG-FIND-010](#eng-find-010) | Parts of `docs/` are stale against the code | Documentation | INCONSISTENT | NO | OPEN |
| [ENG-FIND-011](#eng-find-011) | Cross-cutting `AuditContext` lives in IAM; exception placement varies | Structure | INCONSISTENT | NO | OPEN |
| [ENG-FIND-012](#eng-find-012) | Tenant rule for jobs is decided but untestable; no async infrastructure | Async / Tenancy | UNKNOWN | NO | OPEN |
| [ENG-FIND-013](#eng-find-013) | `.engineering/` (and `CLAUDE.md`) are git-ignored, so the Engineering System is unversioned | Governance | TECH-DEBT | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-014](#eng-find-014) | JUDGE review is practiced but undefined; independence unknown | Governance | UNKNOWN · ADR CANDIDATE | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-015](#eng-find-015) | Test coverage is not measured | Testing | UNKNOWN | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-016](#eng-find-016) | Former demo password remains in history and docs; one rotation unconfirmed | Security / Secrets | TECH-DEBT | YES | OPEN |
| [ENG-FIND-017](#eng-find-017) | 404 bodies distinguish "no permission" from "no such resource" | Security / API | CONFIRMED · TECH-DEBT | YES | OPEN |
| [ENG-FIND-018](#eng-find-018) | No API versioning and deprecation policy | API | ADR CANDIDATE | YES | OPEN |
| [ENG-FIND-019](#eng-find-019) | Vite/Tailwind declared but unused | Frontend / Tooling | INCONSISTENT | YES | OPEN |
| [ENG-FIND-020](#eng-find-020) | Document precedence and working agreements are not written in one place | Governance | INCONSISTENT | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-021](#eng-find-021) | Pre-existing open findings carried into the Engineering System | Security | DOCUMENTED | YES | OPEN |
| [ENG-FIND-022](#eng-find-022) | Testing strategy is a de-facto architecture decision without ADR | Testing | CONVENTION · ADR CANDIDATE | YES | OPEN |
| [ENG-FIND-023](#eng-find-023) | Production topology and operations have no ADR | Operations | ADR CANDIDATE | YES | OPEN |
| [ENG-FIND-024](#eng-find-024) | Engineering Gate and generalization rule live only in `CLAUDE.md` and a doc page | Governance | DOCUMENTED · ADR CANDIDATE | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-025](#eng-find-025) | No observability beyond stderr logs and `/up` | Operations | TECH-DEBT | YES | OPEN |
| [ENG-FIND-026](#eng-find-026) | Accepted ADRs are amended in place, against the ADR README | Governance | INCONSISTENT | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-027](#eng-find-027) | Entrypoints `CLAUDE.md` and `AGENTS.md` are git-ignored | Governance | TECH-DEBT | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-028](#eng-find-028) | Constitution §4 lists nine authority levels; Governance uses ten | Governance | INCONSISTENT (text only) | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-029](#eng-find-029) | Statements in `docs/` to align with the Governance | Documentation | INCONSISTENT | NO | OPEN |
| [ENG-FIND-030](#eng-find-030) | Authority of the unconfirmed text of a *Proposed* ADR is not written | Governance | INCONSISTENT | YES | RESOLVED 2026-12-06 |
| [ENG-FIND-031](#eng-find-031) | Entrypoints still say agent roles are "not defined yet" | Documentation | INCONSISTENT | NO | RESOLVED 2026-12-06 |
| [ENG-FIND-032](#eng-find-032) | No route for the Engineering Assurance review of an R4 proposal | Governance | INCONSISTENT | YES | RESOLVED 2026-12-07 |
| [ENG-FIND-033](#eng-find-033) | `composer test` runs under Composer's 300 s process timeout; the suite takes about 248 s | Quality / Tooling | TECH-DEBT | YES | OPEN |
| [ENG-FIND-034](#eng-find-034) | Production PostgreSQL version is not documented | Operations / Database | UNKNOWN | NO | OPEN |
| [ENG-FIND-035](#eng-find-035) | Production image builds with an unmaintained Composer line and a PHP patch behind a security release | Operations / Supply chain | TECH-DEBT | YES | OPEN |
| [ENG-FIND-036](#eng-find-036) | PLATFORM-01 pull requests were merged before `Quality gates` reported; ADR-0016 reached `main` while *Proposed* | Governance / Integration | INCONSISTENT | NO | RESOLVED 2026-12-09 |
| [ENG-FIND-037](#eng-find-037) | A cold local `composer analyse` crashes at PHP's default 128M memory limit | Quality / Tooling | TECH-DEBT | YES | RESOLVED 2026-12-10 |
| [ENG-FIND-038](#eng-find-038) | The database accepts blank or whitespace-only text where a value is required | Database / Integrity | TECH-DEBT | YES | OPEN |
| [ENG-FIND-039](#eng-find-039) | The runtime database role owns the tables and can alter or disable the integrity triggers | Security / Database | CONFIRMED · TECH-DEBT | YES | OPEN |
| [ENG-FIND-040](#eng-find-040) | `TokenManagementTest` fails intermittently on a one-second clock tick | Testing | TECH-DEBT | NO | RESOLVED 2026-12-15 |
| [ENG-FIND-041](#eng-find-041) | Orchestrated workers can read `.env` and other credential files | Security / Engineering tooling | CONFIRMED · TECH-DEBT | YES | OPEN |
| [ENG-FIND-042](#eng-find-042) | Write-mode orchestration workers have unprompted shell and the Owner's `gh` and git credentials | Security / Engineering tooling | CONFIRMED · TECH-DEBT | YES | OPEN |
| [ENG-FIND-043](#eng-find-043) | The database does not freeze `assessments.title` after the start | Data integrity | CONFIRMED · TECH-DEBT | YES | OPEN |
| [ENG-FIND-044](#eng-find-044) | No automatic append-only control for the execution history | Quality / Engineering memory | CONFIRMED · TECH-DEBT | YES | OPEN |
| [ENG-FIND-045](#eng-find-045) | The Docker image ships `.engineering/`, `AGENTS.md` and `.github` because `.dockerignore` does not exclude them | Operations / Supply chain | CONFIRMED · TECH-DEBT | NO (opening the task); YES (merge) | OPEN |

No Critical issue was found. No secret value was found in tracked files or
history; the one historical credential is a former demo password (ENG-FIND-016).

---

<a id="eng-find-001"></a>
## ENG-FIND-001 — No CI: every quality gate is manual

- **Area:** Quality
- **Classification:** TECH-DEBT
- **Status:** RESOLVED (2026-12-09). Status before resolution: OPEN. CI was not created in the 2026-12-06 consolidation; the gates stay REQUIRED, not ENFORCED. Blocks autonomous development.
  - **Engineering Owner decision (2026-12-07, PLATFORM-01):** GitHub Actions
    CI, Option A: one workflow running `composer lint` → `composer analyse`
    → `composer test` on `php:8.4.27-cli-bookworm`, Composer 2.8 with
    checksum verification and an ephemeral `postgres:17`, on pull requests
    to `main` and pushes to `main`, `permissions: contents: read`, no
    secrets. Integration model: task branch → Owner push → pull request →
    CI → required check → Owner merge. This finding is resolved only with
    evidence that (1) the workflow exists; (2) the real CI runs the REQUIRED
    gates successfully; (3) a deliberately invalid branch makes CI fail; (4)
    the CI check blocks integration into `main`. If (4) cannot be
    configured, the limitation is documented and the finding stays OPEN.
    The `composer audit` of the Recommendation below is excluded from the V1
    CI as a blocking gate (Owner decision §2); it stays AVAILABLE
    ([QUALITY_GATES.md](QUALITY_GATES.md)).
  - **Engineering Owner decision (2026-12-07, PLATFORM-01 final notes):**
    the documented residual limitation of the CI model (below) is
    accepted. The resolution criteria, replacing the four above: this
    finding may be marked RESOLVED only after all four pieces of real
    evidence exist: (1) the GitHub Actions workflow executes successfully;
    (2) the approved branch produces a green `Quality gates` result; (3) a
    disposable branch with a deliberate harmless gate violation produces a
    red result; (4) `Quality gates` is configured as a required check for
    integration into `main`. If (4) cannot be configured, the finding stays
    OPEN and the CI is described as AUTOMATED, not ENFORCED. When it is
    resolved, the residual limitation stays in the security documentation
    ([SECURITY_BASELINE.md §4](SECURITY_BASELINE.md#4-open-risks-carried-into-the-engineering-system));
    CI is not treated as protection against a malicious change to its own
    gate definitions.
  - **Progress (2026-12-07):** PLATFORM-01 delivers
    `.github/workflows/ci.yml` (workflow `CI`, check `Quality gates`) and
    [ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)
    (*Accepted* by the Engineering Owner on 2026-12-07). Once integrated,
    the three gates are AUTOMATED, not ENFORCED. The first real runs did
    not meet criterion 1. Runs 47900465109 and 47900490078 ended in
    `startup_failure` (cause UNKNOWN; the API gives no error text). Runs
    47905233815 and 47905522107 failed in `composer analyse`: a PHPStan
    worker reached the image's default `memory_limit` of 128M. The fix sets
    `memory_limit=512M` in the CI container only (ADR-0016, "Detalhes de
    implementação"). On 2026-12-07 none of the four criteria had real
    evidence; all need the Engineering Owner: the first CI run after the
    push (1, 2), the negative validation on a disposable branch (3) and the
    required check on `main` (4) (ADR-0016, "Operação"). The
    evidence for criteria 3–4 (a red Pint PR, the required check and a merge
    it blocks) does not cover a pull request written to defeat the check. A
    `pull_request` run executes the PR's own content, and any executed
    content can make `Quality gates` green without the real gates passing.
    Examples, not an exhaustive list: the workflow, and a second workflow
    with a job named `Quality gates`; all of `composer.json` and
    `composer.lock`; the gate configurations (`phpunit.xml`, `pint.json`,
    `phpstan.neon`); the tests, including `tests/Pest.php` and
    `tests/TestCase.php`; application code loaded by artisan or the suite.
    A test file containing only `<?php exit(0);` ends the suite with exit
    code 0 while another test fails, with no configuration file touched.
    This was reproduced locally by the Quality Engineer with PHPUnit 12.5.33
    and with Pest 4.7.8; it was not demonstrated on GitHub. So the required
    check reports the result of the PR's own code: it blocks honest mistakes
    and regressions, but not a PR written to defeat it, and against that
    enforcement rests on the Engineering Owner's review of every PR before
    merge (ADR-0016, "Security Impact"). The Engineering Owner accepted this
    residual on 2026-12-07 (decision above); it is recorded in
    [SECURITY_BASELINE.md §4](SECURITY_BASELINE.md#4-open-risks-carried-into-the-engineering-system).
  - **Progress (2026-12-08):** criteria 1 and 2 are met; criteria 3 and 4
    are pending, so the finding stays OPEN and the CI is AUTOMATED, not
    ENFORCED. Evidence was read with `gh` on 2026-12-08 by the Platform /
    Release Engineer; times are UTC.
    - Criteria 1 and 2: run
      [48159158730](https://github.com/RafaSantos04/NAPI/actions/runs/48159158730)
      (`pull_request`, PR
      [#3](https://github.com/RafaSantos04/NAPI/pull/3), branch
      `platform-01-ci-phpstan-memory`, head `025ea54`) and run
      [48159600881](https://github.com/RafaSantos04/NAPI/actions/runs/48159600881)
      (`push` to `main`, merge commit `b11034a`) both ended in `success`.
      In each, the `Quality gates` job ran `composer lint`, `composer
      analyse` and `composer test` with every step successful. The logs show
      `memory_limit=512M`, PHPStan `[OK] No errors` and `Tests: 973 passed
      (4851 assertions)`.
    - Criterion 3 is not met: no run on a disposable branch with a
      deliberate harmless violation exists. The red runs of 2026-12-07 were
      real failures, not the planned negative validation, and do not count.
    - Criterion 4 is not met: `main` has no branch protection
      (`branches/main/protection` returns 404 "Branch not protected"), no
      ruleset and no branch rule, so `Quality gates` is not a required
      check.
  - **Resolution (2026-12-09):** the four criteria of the Engineering Owner
    decision above have real evidence. `Quality gates` is a required check
    of `main`, so `composer lint`, `composer analyse` and `composer test`
    are ENFORCED for integration into `main`. Evidence was read with `gh`
    (read-only) on 2026-12-09 by the Platform / Release Engineer; times are
    UTC.
    1. *The workflow executes successfully:* runs
       [48159158730](https://github.com/RafaSantos04/NAPI/actions/runs/48159158730)
       and
       [48159600881](https://github.com/RafaSantos04/NAPI/actions/runs/48159600881)
       (Progress 2026-12-08). Later green runs:
       [48165102777](https://github.com/RafaSantos04/NAPI/actions/runs/48165102777)
       (`pull_request`, PR #4, head `56ac6ee`) and
       [48165840652](https://github.com/RafaSantos04/NAPI/actions/runs/48165840652)
       (`push` to `main`, merge commit `023349d`).
    2. *The approved branch is green:* run 48159158730 on PR
       [#3](https://github.com/RafaSantos04/NAPI/pull/3) (head `025ea54`),
       and run 48159600881 on its merge commit `b11034a` in `main`.
    3. *A disposable branch with a deliberate harmless gate violation is
       red:* PR [#6](https://github.com/RafaSantos04/NAPI/pull/6), branch
       `ci-negative-style-check`, head `4c96c22`, opened at 18:06:32, one
       file (`app/Http/Controllers/Api/V1/UserController.php`, +2 −2). It
       changes `! $request` to `!$request` in two places. That is valid PHP
       (`php -l` on a scratch copy of the file at `4c96c22`, PHP 8.4.27: "No
       syntax errors detected") and a pure violation of the Pint rule
       `not_operator_with_successor_space`, as ADR-0016 decision 9 asks
       ("uma violação proposital e inofensiva do Pint"). Run
       [48369810813](https://github.com/RafaSantos04/NAPI/actions/runs/48369810813)
       failed in the `composer lint` step: Pint reported "391 files, 1 style
       issue", listed the file with `not_operator_with_successor_space`, and
       the script `pint --test` returned error code 1. `composer analyse` and
       `composer test` were skipped (fail-fast), the `Quality gates` check
       ended in `failure` at 18:07:55, and GitHub reported
       `mergeStateStatus` `BLOCKED`. The Engineering Owner closed PR #6
       without merge (`closedAt` 2026-12-09T18:12:10Z, `mergedAt` null) and
       deleted the branch (no `ci-negative-style-check` head on `origin`).
       - *Earlier additional validation:* PR
         [#5](https://github.com/RafaSantos04/NAPI/pull/5), branch
         `platform-01-ci-rules-quality-gate`, head `27d8430`, one file (+2
         −1). Run
         [48364076720](https://github.com/RafaSantos04/NAPI/actions/runs/48364076720)
         failed in `composer lint` (Pint: "391 files, 1 error"), analyse and
         test were skipped, the check ended in `failure` at 17:39:33, and
         the merge was `BLOCKED`. The change split `response()->json(` into
         `response()->` and, on the next line, `(`. That is a PHP syntax
         error, not a style-rule violation: `php -l` on a scratch copy at
         `27d8430` reports `syntax error, unexpected token "("` on line 27,
         and the Pint log lists the file with "Parse error". The Engineering
         Owner closed PR #5 without merge at 17:42:28 (`mergedAt` null) and
         deleted the branch (the branches API returns 404 "Branch not
         found").
    4. *`Quality gates` is a required check for integration into `main`:*
       repository ruleset "Quality Gate Rules" (id 29124743), enforcement
       `active`, target `branch`, condition `~DEFAULT_BRANCH` (`main`),
       created 2026-12-09T14:34:42-03:00 (17:34:42 UTC). Its rules on `main`
       are:
       - `deletion` and `non_fast_forward`;
       - `required_status_checks`: context `Quality gates` from integration
         15368 (GitHub Actions, the app of the check runs), with
         `strict_required_status_checks_policy` false;
       - `pull_request`, with `required_approving_review_count` 0.
       `bypass_actors` is empty and `current_user_can_bypass` is `never`, so
       the rules apply to administrators too. `branches/main` reports
       `protected: true`. The classic endpoint `branches/main/protection`
       still returns 404 "Branch not protected", because the mechanism is
       the ruleset, not classic branch protection. PR #5 (17:38:15) and PR #6
       (18:06:32) were opened after the ruleset, and GitHub reported
       `mergeStateStatus` `BLOCKED` for each while its check was red.
    - What the ruleset settles, for the Security Assurance questions:
      - *Administrators:* the rules apply to administrators too, because
        there is no bypass actor.
      - *Pull requests:* `main` accepts changes only through a pull request.
        The rule requires 0 approvals: the Engineering Owner, working alone,
        cannot approve their own pull request, so the review before merge is
        a process rule (WORKFLOW §2), not a GitHub control.
      - *Up-to-date branches:* the strict policy is off. A pull request
        tested against an older `main` can be merged; the push run on `main`
        reports the merged result afterwards, without blocking.
    - The residual limitation accepted on 2026-12-07 stays, as decided. It
      is recorded in
      [SECURITY_BASELINE.md §4](SECURITY_BASELINE.md#4-open-risks-carried-into-the-engineering-system):
      the check reports the result of the PR's own code, and the CI is not
      protection against a malicious change to its own gate definitions.
      Nothing enforces the gates before production (ENG-FIND-002).
  - **Evidence:** [QUALITY_GATES.md](QUALITY_GATES.md);
    [GOVERNANCE.md §8, §13](GOVERNANCE.md#13-decision-log);
    [WORKFLOW.md §4](WORKFLOW.md#4-integration);
    [ADR-0016, Operação](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#operação);
    the runs, pull requests and ruleset cited above.
  - **Date:** 2026-12-09
- **Evidence:** no `.github/`, no other CI configuration; `.git/hooks`
  contains only samples; `composer.json` scripts `test`, `lint`, `analyse`
  exist; `CLAUDE.md` requires them; remote is GitHub (`origin`).
- **Impact:** ENG-002 and ENG-008 depend on discipline. Agents working in
  parallel cannot be gated independently of themselves (ENG-009), and a
  commit can reach `main` and the production image without any gate.
- **Recommendation:** a CI workflow running `composer lint`, `composer analyse`,
  `composer test` against a PostgreSQL service, plus `composer audit`, as a
  required check on `main`. Proportional first step; no new runtime
  infrastructure.
- **Requires Human Decision:** YES (new infrastructure dependency, ENG-006;
  branch protection is an owner setting).

<a id="eng-find-002"></a>
## ENG-FIND-002 — Container start runs `migrate --force` and `db:seed --force` with no gate or backup step

- **Area:** Operations / Database
- **Classification:** TECH-DEBT
- **Status:** OPEN. Engineering Owner direction (2026-12-06): production migrations should move to an explicit, controlled release step instead of container start; `db:seed --force` in production is to be re-evaluated by the future Platform / Release Engineering function. Docker and Compose unchanged.
- **Evidence:** `docker/entrypoint.sh` runs `php artisan migrate --force`,
  `db:seed --force`, `napi:bootstrap-admin`, `optimize` on every start.
  `docs/deployment-portainer.md` asks for a backup and staging validation
  before upgrades, by hand. `DB::prohibitDestructiveCommands()` blocks
  `migrate:fresh`/`db:wipe` but not a destructive migration.
- **Impact:** any merged migration, including one that drops data, is applied
  to production at the next restart without the ENG-004 approval or a
  restore point. Combined with ENG-FIND-001 and ENG-FIND-003, an agent's
  migration could reach production unreviewed.
- **Recommendation:** decide whether production migrations stay automatic.
  Options: keep auto-migrate but require a backup and the gates before
  building the image; or run migrations as an explicit deploy step.
- **Requires Human Decision:** YES (ENG-004, deployment process).

<a id="eng-find-003"></a>
## ENG-FIND-003 — No written rule that merged migrations are immutable

- **Area:** Database
- **Classification:** CONVENTION · ADR CANDIDATE
- **Status:** RESOLVED
  - **Resolution:** Engineering Owner decision: migrations already merged or shared are immutable. A migration still in local work may be adjusted; after integration, schema changes go through a new additive migration; exceptions need explicit approval; a destructive migration is R4. Formalized as a governance rule recording a Level 1 decision instead of a new ADR.
  - **Evidence:** [GOVERNANCE.md §6.1, §13](GOVERNANCE.md#61-migrations); [DATABASE.md §10](../architecture/DATABASE.md#10-migrations); [RISK_MATRIX.md](RISK_MATRIX.md) R3/R4.
  - **Date:** 2026-12-06
- **Evidence:** `git log` per migration: only three files have more than one
  commit, all edited on or before 2026-09-28 (`menus` edited in place,
  ADR-0008 "porque ainda não há produção"). Since then every change is a new
  migration. A production deploy exists since 2026-11-13 (`03c0a5d`). No
  document states the rule.
- **Impact:** an agent could "fix" an old migration, which never runs on an
  existing database and silently diverges schemas.
- **Recommendation:** record the rule (merged migrations are append-only;
  `down()` required; destructive steps need ENG-004 approval) in an ADR or in
  `docs/database`.
- **Requires Human Decision:** YES (formalizing a rule).

<a id="eng-find-004"></a>
## ENG-FIND-004 — Organization roles grant by exclusion lists (default-allow for new keys)

- **Area:** Authorization
- **Classification:** TECH-DEBT
- **Status:** OPEN
- **Evidence:** `OrganizationRole::grants()`: `Manager` and `Member` receive
  every `OrganizationPermission` except listed ones. Compensating control:
  `tests/Unit/Domain/Tenancy/Enums/OrganizationRoleTest.php` asserts an
  explicit expectation per key and that the catalog equals a hand-written
  list ("A new permission must be placed in the matrix above, not inherit a
  grant silently").
- **Impact:** the code shape is fail-open on extension (tension with ENG-003).
  ADR-0015 plans `assessments.start`/`complete` **not** granted to members;
  forgetting the exclusion would grant them, and only the test would catch it,
  provided the test is updated honestly.
- **Recommendation:** consider allow-lists per role when P4-T04 adds
  `assessments.*`, or keep the current shape and treat the completeness test
  as a protected gate (changes reviewed).
- **Requires Human Decision:** YES (authorization structure).

<a id="eng-find-005"></a>
## ENG-FIND-005 — Login token is created in the controller, outside `IssueAccessToken`

- **Area:** Authentication
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** `AuthController::login` calls `$user->createToken('api-token', ABILITIES)`
  inside its own `DB::transaction` with `UserLoggedIn`; `IssueAccessToken`
  (used by `POST /tokens` and `/admin/tokens`) adds the expiry ceilings and
  `TokenCreated`. `AuthController::logout` also writes directly
  (`tokens()->delete()`).
- **Impact:** two issuing paths with different audit events and expiry
  handling (login tokens have no `expires_at`). A future rule on token
  issuance (e.g. MFA, per-user cap from FIND-032) must be added twice.
- **Recommendation:** when token issuance changes next, route login through
  the same Action or document why login is different.
- **Requires Human Decision:** NO (refactor within the current strategy;
  audit-event semantics should be noted in the change).

<a id="eng-find-006"></a>
## ENG-FIND-006 — Two pagination contracts (`GET /tokens` differs)

- **Area:** API
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** 11 controllers return `{"data", "meta": {"total", "per_page", "current_page"}}`
  built by hand; `TokenController::index` returns
  `PersonalAccessTokenResource::collection($paginator)`, i.e. Laravel's
  `{"data", "links", "meta"}` with the framework's fields.
  `docs/api/v1.md` documents only the first shape.
- **Impact:** clients and the future Vue client (P13) need two parsers;
  agents copying either style spread the divergence.
- **Recommendation:** pick one listing contract before the P12 contract
  freeze; until then, new listings follow the majority shape.
- **Requires Human Decision:** YES (public contract change).

<a id="eng-find-007"></a>
## ENG-FIND-007 — Non-uniform envelopes and IAM read denials (FIND-020 remainder)

- **Area:** API / Authorization
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** `POST /auth/login` → `{user, token}`; `POST /tokens` →
  `{token, expires_at, message}`; archive/restore → `{message, data}`;
  IAM `index`/`show` deny with a manual `can()` → 404 while tenant `show`
  uses `$this->authorize()` → 403. FIND-020 lists the manual denial as still
  open.
- **Impact:** the contract is not predictable from one rule; status codes for
  read denials depend on the area.
- **Recommendation:** handle with ENG-FIND-006 in one contract decision.
- **Requires Human Decision:** YES (public contract).

<a id="eng-find-008"></a>
## ENG-FIND-008 — Policies registered two ways

- **Area:** Authorization
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** `AppServiceProvider::boot` registers 11 Policies with
  `Gate::policy()`; `ApiSpecificationPolicy` is not registered and works by
  Laravel's auto-discovery (its tests pass). No `AssessmentPolicy` yet.
- **Impact:** low; a reader of the provider gets an incomplete list, and an
  agent may not know which style to follow for `AssessmentPolicy`.
- **Recommendation:** choose one style (explicit list or discovery) and
  apply it in the next phase that adds a Policy.
- **Requires Human Decision:** NO.

<a id="eng-find-009"></a>
## ENG-FIND-009 — `OrganizationMembership` keeps tenant and user in `#[Fillable]`

- **Area:** Tenancy
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** `#[Fillable(['organization_id', 'user_id', 'role', 'status'])]`
  on `OrganizationMembership`, while Project, Application, Environment,
  ApiSpecification and Assessment keep tenant and parent out, as documented in
  `docs/architecture/project-structure.md` ("tenant e pai fora de `#[Fillable]`").
  Mitigations: trigger freezes both columns on UPDATE; `AddOrganizationMember`
  and `CreateOrganization` build attributes explicitly; DTOs carry no tenant.
- **Impact:** low today; a future code path that mass-assigns request data
  into a membership could choose the tenant on INSERT.
- **Recommendation:** align with the P2+ convention when memberships are next
  touched.
- **Requires Human Decision:** NO.

<a id="eng-find-010"></a>
## ENG-FIND-010 — Parts of `docs/` are stale against the code

- **Area:** Documentation
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:**
  - `docs/architecture/overview.md` (layers table) and
    `docs/architecture/request-lifecycle.md` ("Fluxos mais curtos") say simple
    CRUD writes models in controllers, profile/menu CRUD without events. Code:
    every write goes through an Action with an audited event.
  - `docs/architecture/project-structure.md` says the `OrganizationPermission`
    catalog has 19 keys; it has 25.
  - `docs/api/v1.md` header says 34 routes; `routes/api.php` has 62.
  - `docs/testing/README.md` inventory is titled "628 testes, P2"; the suite
    has 973.
  - `docs/findings/README.md` headline count says 2 OPEN while FIND-020's
    remainder is OPEN and FIND-012/015/032 have deferred parts.
- **Impact:** ENG-011 makes these documents part of the system; agents
  reading them would copy patterns the code abandoned.
- **Recommendation:** refresh these sections in the next documentation pass.
- **Requires Human Decision:** NO.

<a id="eng-find-011"></a>
## ENG-FIND-011 — Cross-cutting `AuditContext` lives in IAM; exception placement varies

- **Area:** Structure
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** `App\Domain\IAM\AuditContext` is imported by Tenancy,
  Projects, ApiInventory and Security; it exposes
  `fromRequest(Illuminate\Http\Request)`. `VerifyLoginCredentials` takes a
  `Request`. `LastActiveOrganizationOwnerException` is in `app/Exceptions`
  while every other domain exception is in `app/Domain/*/Exceptions`. DTOs
  are in a flat `app/DTOs`, Events in a flat `app/Events`.
- **Impact:** every domain depends on IAM (IAM ↔ Tenancy two-way dependency);
  the "no HTTP in the domain" rule has two documented-by-code exceptions.
- **Recommendation:** none urgent. Record in the next Abstraction Review;
  move only with a concrete need (Engineering Gate).
- **Requires Human Decision:** NO.

<a id="eng-find-012"></a>
## ENG-FIND-012 — Tenant rule for jobs is decided but untestable; no async infrastructure

- **Area:** Async / Tenancy
- **Classification:** UNKNOWN
- **Status:** OPEN
- **Evidence:** no jobs, no worker, production `QUEUE_CONNECTION=sync`
  ([ASYNC_PROCESSING.md](../architecture/ASYNC_PROCESSING.md)); ADR-0011
  item 17 defines the rule; `OrganizationContext` is `scoped()`.
- **Impact:** the first job (likely P10) will exercise an untested rule.
- **Recommendation:** the first job ships with a test that runs it without
  HTTP context and proves tenant isolation; queue driver and worker isolation
  belong to the P10 ADR already listed in the roadmap.
- **Requires Human Decision:** NO (rule exists; infrastructure choice will
  be a P10 decision).

<a id="eng-find-013"></a>
## ENG-FIND-013 — `.engineering/` (and `CLAUDE.md`) are git-ignored, so the Engineering System is unversioned

- **Area:** Governance
- **Classification:** TECH-DEBT
- **Status:** RESOLVED
  - **Resolution:** Engineering Owner decision: `.engineering/` is versioned and stays at the repository root. The `.engineering/` rule added by commit `9217d85` is removed from `.gitignore` (working tree); no other rule changed. It enters history when the Engineering Owner commits it. The part about `CLAUDE.md` and `AGENTS.md` continues as ENG-FIND-027.
  - **Evidence:** `git check-ignore .engineering/constitution/ENGINEERING_CONSTITUTION.md` returns nothing (exit 1); `git status` lists `.engineering/` as untracked; [GOVERNANCE.md §1](GOVERNANCE.md#1-one-engineering-system-several-agent-adapters).
  - **Date:** 2026-12-06
- **Evidence:** uncommitted working-tree change to `.gitignore` adds
  `.engineering/` under "Engenharia / IA"; `git check-ignore` confirms the
  Constitution is ignored; `git ls-files .engineering` is empty.
  `CLAUDE.md`, `AGENTS.md`, `.ai/`, `boost.json` are also ignored.
  `.dockerignore` already excludes `docs`.
- **Impact:** the Constitution says repository documentation is part of the
  system (ENG-011) and that changes to it need recorded human approval
  (§5). Unversioned, the Constitution and these documents have no history,
  are absent from other clones and from any future CI or cloud agent, and can
  change silently. `CLAUDE.md` project rules (Engineering Gate, Security Lab
  rules) are versioned only where `docs/` repeats them.
- **Recommendation:** decide whether `.engineering/` is versioned. If it must
  stay private, decide where agents will read it from and how amendments are
  recorded.
- **Requires Human Decision:** YES (blocks agent creation).

<a id="eng-find-014"></a>
## ENG-FIND-014 — JUDGE review is practiced but undefined; independence unknown

- **Area:** Governance
- **Classification:** UNKNOWN · ADR CANDIDATE
- **Status:** RESOLVED
  - **Resolution:** JUDGE (legacy name) evolves into Engineering Assurance: an independent, adversarial review that tries to refute the solution, with a defined scope and verdicts (PASS, PASS WITH NOTES, CHANGES REQUESTED, BLOCKED — DECISION REQUIRED). Self-review never satisfies it. Security Assurance is defined as a separate gate. Required levels come from the Risk Matrix. The agents are not created yet. Formalized in Governance by Owner decision instead of an ADR; historical documents keep the name JUDGE.
  - **Evidence:** [GOVERNANCE.md §7](GOVERNANCE.md#7-independent-assurance); [RISK_MATRIX.md §3](RISK_MATRIX.md#3-summary); [WORKFLOW.md §2](WORKFLOW.md#2-stages); [QUALITY_GATES.md §1](QUALITY_GATES.md#1-gate-inventory).
  - **Date:** 2026-12-06
- **Evidence:** JUDGE sections in `docs/product/phases/p2-…`, `p2-5-…`,
  `p3-…`; ADR statuses depend on it ("Accepted (JUDGE do P3-T06)"); ADR-0015
  waits for "o JUDGE do T08". No document defines who runs it, its inputs or
  its exit criteria.
- **Impact:** it is the natural home of ENG-009 independent review, but its
  independence from the implementer cannot be verified.
- **Recommendation:** define JUDGE (reviewer independence, refutation list,
  required evidence, verdicts) before assigning it to an agent role.
- **Requires Human Decision:** YES.

<a id="eng-find-015"></a>
## ENG-FIND-015 — Test coverage is not measured

- **Area:** Testing
- **Classification:** UNKNOWN
- **Status:** RESOLVED
  - **Resolution:** Engineering Owner decision: code coverage percentage is not a blocking quality gate. No threshold, no Xdebug or PCOV, no new dependency. Behavioral tests and mutation checks remain the evidence; coverage may later become an informative metric. Coverage stays unmeasured by decision, so no percentage may be quoted.
  - **Evidence:** [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates); [QUALITY_GATES.md §1](QUALITY_GATES.md#1-gate-inventory).
  - **Date:** 2026-12-06
- **Evidence:** no Xdebug or PCOV in the local PHP CLI; no coverage command
  or threshold in `composer.json`/`phpunit.xml`; docs report test counts,
  never percentages.
- **Impact:** "covered" cannot be claimed numerically; agents must not invent
  a percentage. Behavior coverage is strong where tests were checked
  (security, tenancy, integrity).
- **Recommendation:** decide whether to measure coverage (driver in CI) and
  whether any threshold is wanted; mutation checks may be the better signal
  for this codebase.
- **Requires Human Decision:** YES.

<a id="eng-find-016"></a>
## ENG-FIND-016 — Former demo password remains in history and docs; one rotation unconfirmed

- **Area:** Security / Secrets
- **Classification:** TECH-DEBT
- **Status:** OPEN. Engineering Owner direction (2026-12-06): Git history is rewritten only with evidence that the credential was used in an exposed environment, was reused, or is still valid; otherwise rotation and confirmation are preferred. Confirmations (1)–(3) below are still pending.
- **Evidence:** `git log -p -- database/seeders/UserSeeder.php` shows six
  changed lines with a literal password in `Hash::make('…')`; the current
  seeder has none. `docs/findings/README.md` (FIND-038) quotes the same
  literal once. Value intentionally redacted. Separately,
  `docs/security/public-deployment-review.md` requires rotating "a senha
  mostrada na conversa"; the repository does not show whether that happened.
- **Impact:** ENG-001 notes that removing a secret from the latest version is
  not enough once it is in history. As a demo credential it is allowed
  (ENG-001 "fake credentials"), **unless** it was ever used on an exposed
  environment or reused elsewhere.
- **Recommendation:** owner confirms that (1) no reachable environment ever
  ran the old demo seeder, (2) the password is not reused anywhere, and
  (3) the credential mentioned in the deploy review was rotated. Optionally
  redact the literal from `docs/findings`. History rewrite is not
  recommended (ENG-004) unless (1) or (2) is false.
- **Requires Human Decision:** YES.

<a id="eng-find-017"></a>
## ENG-FIND-017 — 404 bodies distinguish "no permission" from "no such resource"

- **Area:** Security / API
- **Classification:** CONFIRMED · TECH-DEBT
- **Status:** OPEN, **priority security hardening** (Engineering Owner, 2026-12-06). Not fixed: the two 404 bodies are still distinguishable.
- **Evidence:** `CheckPermission` answers `{"message": "Not found."}`. A
  missing or out-of-scope route model raises `ModelNotFoundException`, which
  Laravel turns into `NotFoundHttpException($e->getMessage())`
  (`vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php`
  around lines 773 and 1139). In JSON without debug the body is
  `No query results for model [App\Models\X] <id>`. Route binding runs before
  `permission:`, so for an organization the caller does not belong to, an
  existing child id yields `Not found.` and a non-existent one yields the
  model message. Tests assert only the 404 status (no test asserts either
  body). **Reproduced in this audit** on `napi_test` inside a rolled-back
  transaction, `app.debug=false`, with a real read token:
  `GET /api/v1/organizations/<existing, no membership>` → 404
  `{"message":"Not found."}`; `GET /api/v1/organizations/<unknown ULID>` → 404
  `{"message":"No query results for model [App\Models\Organization] <id>"}`.
- **Impact:** an existence oracle for ULIDs in a foreign tenant and a leak of
  internal class names, against the "do not reveal existence" intent of
  ADR-0006/0008. Practical risk is low because ULIDs are not guessable.
- **Recommendation:** render binding misses on `api/*` with the same body as
  the permission denial, and assert bodies in the isolation tests.
- **Requires Human Decision:** YES (changes the error contract).

<a id="eng-find-018"></a>
## ENG-FIND-018 — No API versioning and deprecation policy

- **Area:** API
- **Classification:** ADR CANDIDATE
- **Status:** OPEN
- **Evidence:** `/api/v1` only; breaking changes were introduced inside v1 and
  recorded as "Mudança de contrato" (ADR-0012 item 18, ADR-0013 items 7 and
  11). Roadmap P12 plans a "contrato de API congelado".
- **Impact:** agents cannot tell when a change needs `v2`, a deprecation
  window, or only a note (ENG-006 "breaking public API contract").
- **Recommendation:** an ADR on what counts as breaking, how it is announced,
  and when v1 freezes.
- **Requires Human Decision:** YES.

<a id="eng-find-019"></a>
## ENG-FIND-019 — Vite/Tailwind declared but unused

- **Area:** Frontend / Tooling
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:** `package.json` (Vite 8, Tailwind 4, laravel-vite-plugin),
  `vite.config.js`, `resources/css/app.css`, `resources/js/app.js`; no view
  uses `@vite`; admin and landing use `public/css/*.css`; the `Dockerfile`
  does not build assets; `composer setup` runs `npm run build`.
- **Impact:** agents may style through an unused pipeline, or assume a build
  step that production lacks. P2.6 (Visual Foundation) and P13 (Vue) decide
  the frontend.
- **Recommendation:** state in P2.6 whether the Vite pipeline is kept for
  P13 or removed.
- **Requires Human Decision:** YES (dependency decision).

<a id="eng-find-020"></a>
## ENG-FIND-020 — Document precedence and working agreements are not written in one place

- **Area:** Governance
- **Classification:** INCONSISTENT
- **Status:** RESOLVED
  - **Resolution:** The ten-level authority hierarchy is formalized, with the distinction that code and tests are evidence, not authority. `CLAUDE.md` and `AGENTS.md` were rewritten as equivalent entrypoints that route to it; the sentence "Fonte da verdade: `docs/`" is gone. Working agreements (no commits by agents; Trello board; no credential literals in tests) are written down. Remainders: the Constitution §4 text (ENG-FIND-028) and statements in `docs/` (ENG-FIND-029).
  - **Evidence:** [GOVERNANCE.md §2, §3, §10](GOVERNANCE.md#2-authority-hierarchy); `CLAUDE.md` and `AGENTS.md` differ only in the adapter note (`diff`).
  - **Date:** 2026-12-06
- **Evidence:** `CLAUDE.md`: "Fonte da verdade: `docs/`"; Constitution §2/§4:
  Constitution above ADRs and docs; `docs/README.md`: "O código é a fonte da
  verdade"; this audit adds `.engineering/architecture`. Working agreements
  (assistant never commits; task board on Trello) exist only in the owner's
  assistant memory, outside the repository.
- **Impact:** agents may resolve conflicts differently; unwritten agreements
  are lost when a new agent starts.
- **Recommendation:** one statement of precedence (proposal in
  [GOVERNANCE.md](GOVERNANCE.md#2-authority-hierarchy)) and the working
  agreements, approved and stored where agents read them.
- **Requires Human Decision:** YES.

<a id="eng-find-021"></a>
## ENG-FIND-021 — Pre-existing open findings carried into the Engineering System

- **Area:** Security
- **Classification:** DOCUMENTED
- **Status:** OPEN
- **Evidence:** `docs/findings/README.md` and `docs/product/current-state.md`:
  FIND-008 (CPF hash reversible; blocker for any CPF feature), FIND-024
  (Security Lab personas administrable), FIND-020 remainder, deferred parts
  of FIND-012 (failed-login audit), FIND-015 and FIND-032 (per-user token cap).
- **Impact:** agents must treat these as known constraints, not
  rediscover or silently fix them (ENG-005).
- **Recommendation:** keep them in the existing register; reference them
  from task descriptions that touch the area.
- **Requires Human Decision:** YES (each is already deferred by a human
  decision; reprioritization is the owner's).

<a id="eng-find-022"></a>
## ENG-FIND-022 — Testing strategy is a de-facto architecture decision without ADR

- **Area:** Testing
- **Classification:** CONVENTION · ADR CANDIDATE
- **Status:** OPEN
- **Evidence:** PostgreSQL (not SQLite) in tests (`phpunit.xml`); real bearer
  tokens instead of `actingAs()` for API behavior (`tests/Pest.php`
  `asToken()`); route guardrails as tests (`RouteCoverageTest`); direct-SQL
  integrity tests; seeding only in some directories; credential-literal ban.
  Documented in `docs/testing/*`, decided in no ADR (ADR-0002 covers only the
  database choice).
- **Impact:** these rules protect security properties; an agent could
  "simplify" them (e.g. switch to `actingAs()` or SQLite) without seeing a
  decision.
- **Recommendation:** an ADR or a section in `docs/testing` marked as binding.
- **Requires Human Decision:** YES.

<a id="eng-find-023"></a>
## ENG-FIND-023 — Production topology and operations have no ADR

- **Area:** Operations
- **Classification:** ADR CANDIDATE
- **Status:** OPEN
- **Evidence:** single image with Apache + `schedule:work` under supervisord;
  read-only FS; external PostgreSQL over a Docker network; Nginx Proxy Manager
  in front; `QUEUE_CONNECTION=sync`; cache and sessions in the database;
  auto-migrate on start (`Dockerfile`, `compose.yaml`, `docker/*`,
  `docs/deployment-portainer.md`, `docs/security/public-deployment-review.md`).
  The scheduler has no `withoutOverlapping`/`onOneServer`.
- **Impact:** replicas, queue introduction or scheduler changes would alter
  behavior (duplicate scheduled runs, database cache contention) without a
  recorded baseline.
- **Recommendation:** an ADR fixing the current topology and its limits
  (single replica assumed).
- **Requires Human Decision:** YES.

<a id="eng-find-024"></a>
## ENG-FIND-024 — Engineering Gate and generalization rule live only in `CLAUDE.md` and a doc page

- **Area:** Governance
- **Classification:** DOCUMENTED · ADR CANDIDATE
- **Status:** RESOLVED
  - **Resolution:** The Engineering Gate (five questions plus the Security Lab question) and the generalization / Abstraction Review rule are formalized tool-agnostically and versioned. Before this, `AGENTS.md` did not contain them at all. Not turned into an ADR; a Constitution amendment remains possible at the Engineering Owner's discretion.
  - **Evidence:** [GOVERNANCE.md §5](GOVERNANCE.md#5-engineering-gate-and-abstraction); both entrypoints link to it.
  - **Date:** 2026-12-06
- **Evidence:** `CLAUDE.md` (git-ignored) and
  `docs/architecture/project-structure.md` ("Regra de engenharia (permanente
  desde a Fase 5.1)"); applied in every phase report since 5.1.
- **Impact:** it is the project's main anti-overengineering control and
  will drive agent behavior; its versioned copy is a section of a structure
  page.
- **Recommendation:** decide whether it becomes an ADR or a Constitution
  amendment proposal.
- **Requires Human Decision:** YES.

<a id="eng-find-025"></a>
## ENG-FIND-025 — No observability beyond stderr logs and `/up`

- **Area:** Operations
- **Classification:** TECH-DEBT
- **Status:** OPEN
- **Evidence:** production `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning`; health
  check `/up`; no error tracking, metrics or alerting configuration in the
  repository; the deploy review asks to "monitorar lockouts e autenticações"
  if `/admin` stays public; `Lockout` events are dispatched but nothing
  listens to them.
- **Impact:** brute-force against the admin, scheduler failure or import
  abuse would go unnoticed.
- **Recommendation:** decide minimum monitoring for the public deployment
  (P14 lists SLOs; the admin exposure exists now).
- **Requires Human Decision:** YES (new infrastructure).

<a id="eng-find-026"></a>
## ENG-FIND-026 — Accepted ADRs are amended in place, against the ADR README

- **Area:** Governance
- **Classification:** INCONSISTENT
- **Status:** RESOLVED
  - **Resolution:** ADR amendment policy formalized: an Accepted ADR is not rewritten; typos, links, formatting and clarifications that keep the decision may be edited; a change of decision needs a new ADR (`Supersedes` / `Superseded by`) or an explicit amendment that preserves the previous decision. The in-place amendments made before 2026-12-06 stay as history and are not rewritten. A Proposed ADR is not a final decision, except decisions it marks as confirmed by the owner.
  - **Evidence:** [GOVERNANCE.md §6.2](GOVERNANCE.md#62-adr-amendments), [§2 Level 3](GOVERNANCE.md#2-authority-hierarchy); consistent with `docs/architecture/decisions/README.md`, whose remaining gaps are in ENG-FIND-029.
  - **Date:** 2026-12-06
- **Evidence:** `docs/architecture/decisions/README.md`: "ADRs aceitos não são
  reescritos: se uma decisão mudar, cria-se um novo ADR". In practice:
  ADR-0008 "Adendo (Fase 4.4)" changes decisions 2 and 3; ADR-0014 "Emenda
  P3-T07" reverses decision 14; ADR-0013 "Emenda P3-T09" extends item 26;
  ADR-0007 has "Evolução" sections. ADR-0015 is implemented (T02) while
  *Proposed*, by design ("o JUDGE do T08 o confere … antes de ele passar a
  Accepted").
- **Impact:** agents cannot tell whether the original text or the amendment
  rules, nor whether a *Proposed* ADR may be implemented.
- **Recommendation:** update the ADR README to the real lifecycle (Proposed
  with confirmed decisions → implemented → JUDGE → Accepted; dated amendments
  allowed) or return to superseding ADRs.
- **Requires Human Decision:** YES.

<a id="eng-find-027"></a>
## ENG-FIND-027 — Entrypoints `CLAUDE.md` and `AGENTS.md` are git-ignored

- **Area:** Governance
- **Classification:** TECH-DEBT
- **Status:** RESOLVED
  - **Resolution:** Engineering Owner decision: `CLAUDE.md` and `AGENTS.md`
    are versioned. Only the lines `CLAUDE.md` and `AGENTS.md` were removed
    from `.gitignore`; `CLAUDE.local.md`, `*.claude.md`, `.claude/`,
    `.agents/`, `/.ai/`, `/boost.json` and `/.mcp.json` stay ignored. Both
    files were scanned for secret-like content first (none). They enter
    history when the Engineering Owner commits them.
  - **Evidence:** `git check-ignore -v CLAUDE.md AGENTS.md` returns no match
    for them; `git status` lists both as untracked;
    [GOVERNANCE.md §1, §13](GOVERNANCE.md#1-one-engineering-system-several-agent-adapters).
  - **Date:** 2026-12-06
- **Evidence:** `.gitignore` lists `CLAUDE.md` (under "Claude / IA") and
  `AGENTS.md` (under "Laravel Boost (tooling local, regenerado por php
  artisan boost:install)"); `git check-ignore -v` confirms both;
  `git ls-files CLAUDE.md AGENTS.md` is empty. On 2026-12-06 both were
  rewritten as equivalent entrypoints to the Engineering System. Split from
  ENG-FIND-013.
- **Impact:** a fresh clone, a future CI job or a cloud agent receives
  `.engineering/` but no entrypoint, so nothing routes Claude or Codex to the
  Constitution automatically, and the parity of the two files cannot be
  reviewed in history. No rule is lost: every rule lives in `.engineering/`
  or `docs/`.
- **Recommendation:** version `CLAUDE.md` and `AGENTS.md` by removing those
  two lines only, keeping `CLAUDE.local.md`, `*.claude.md`, `.claude/`,
  `.agents/`, `/.ai/`, `/boost.json` and `/.mcp.json` ignored. Neither file
  contains secrets. `boost:install` rewrites only the
  `<laravel-boost-guidelines>` block and keeps the text above it (CONFIRMED:
  `vendor/laravel/boost/src/Install/GuidelineWriter.php`, `preg_replace_callback`
  on that block only).
- **Requires Human Decision:** YES (the consolidation was authorized to
  remove only the `.engineering/` rule).

<a id="eng-find-028"></a>
## ENG-FIND-028 — Constitution §4 lists nine authority levels; Governance uses ten

- **Area:** Governance
- **Classification:** INCONSISTENT (text only; no conflicting outcome)
- **Status:** RESOLVED
  - **Resolution:** Constitutional amendment explicitly approved by the
    Engineering Owner (Constitution §5): §4 now lists ten levels, with
    "Engineering architecture maps" as level 6 between project/domain
    documentation and management workflow rules. The wording and order of
    the other levels are unchanged; §4 adds that maps never outrank the
    levels above them and points to Governance §2 for the documents of each
    level; §5 records the amendment. No other rule of the Constitution
    changed.
  - **Evidence:** [Constitution §4, §5](../constitution/ENGINEERING_CONSTITUTION.md#4-conflict-resolution);
    [GOVERNANCE.md §2.1, §13](GOVERNANCE.md#21-relation-to-constitution-4);
    `git diff` of the Constitution touches only §4 and §5.
  - **Date:** 2026-12-06
- **Evidence:** Constitution §4 (nine levels; "Project/domain documentation"
  at 5); [GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy) splits that
  level into product/domain documentation (5) and engineering architecture
  maps (6). The relative order of the Constitution's levels is preserved
  ([GOVERNANCE.md §2.1](GOVERNANCE.md#21-relation-to-constitution-4)).
- **Impact:** low. A reader of the Constitution alone does not see where the
  maps rank. The Constitution was not edited, because only the Engineering
  Owner amends it (Constitution §5).
- **Recommendation:** optionally amend Constitution §4 to name the maps or
  to reference Governance §2.
- **Requires Human Decision:** YES (constitutional amendment).

<a id="eng-find-029"></a>
## ENG-FIND-029 — Statements in `docs/` to align with the Governance

- **Area:** Documentation
- **Classification:** INCONSISTENT
- **Status:** OPEN
- **Evidence:**
  - `docs/README.md` line 3: "O código é a fonte da verdade". Governance §3
    says code and tests are evidence, not authority over accepted decisions.
  - `docs/architecture/decisions/README.md` states the supersession rule but
    not the editorial exceptions, the explicit-amendment option, or how
    confirmed decisions inside a *Proposed* ADR are treated (Governance §2,
    §6.2).
  - `docs/architecture/project-structure.md` holds the Engineering Gate with
    three questions plus the Security Lab one. Governance §5 adds "is this
    the second concrete case?" and "what is intentionally not created?",
    which were already practiced through the Abstraction Review and the
    "not created" rows.
- **Impact:** an agent that reads `docs/` first may treat code as authority
  or apply an older form of the gate.
- **Recommendation:** an R1 documentation task points these passages to
  `.engineering/management/GOVERNANCE.md`. `docs/` was out of scope for the
  consolidation.
- **Requires Human Decision:** NO.

<a id="eng-find-030"></a>
## ENG-FIND-030 — Authority of the unconfirmed text of a *Proposed* ADR is not written

- **Area:** Governance
- **Classification:** INCONSISTENT
- **Status:** RESOLVED
  - **Engineering Owner decision (2026-12-06):** a *Proposed* ADR does not
    carry full architectural authority. Decisions explicitly confirmed or
    approved by the Engineering Owner are binding; proposed or unconfirmed
    text is informative and cannot, on its own, authorize a behavior
    change; an open decision is escalated when an implementation depends
    on it. ADR-0015 stays *Proposed*. For P4-T03: it may implement the
    structural transitions and invariants of its approved scope without
    anticipating P4-T06 and P4-T07, and `start` and `complete` must not
    become externally reachable while their mandatory preconditions that
    depend on P4-T06 and P4-T07 are not integrated. Internal code prepared
    for a future dependency may exist only when it is not externally
    reachable and violates no approved invariant.
  - **Resolution:** Governance §2.3 formalizes how Level 3 reads a
    *Proposed* ADR (CONFIRMED, PROPOSED, OPEN) and the framing line for a
    task-scoped approval, without changing the hierarchy. Governance §6.5
    formalizes the rule on unreachable partial implementation. §13 records
    the three decisions. DOMAIN_MODEL §3.5 replaces "implement only what it
    states" with that reading, records the P4-T03 boundary, and lists the
    ADR-0015 items T03 depends on with their binding status. The Engineering
    Manager, Backend Engineer and Engineering Assurance roles point to
    §2.3 and §6.5.
  - **Evidence:** [GOVERNANCE.md §2.3](GOVERNANCE.md#23-reading-a-proposed-adr),
    [§6.5](GOVERNANCE.md#65-internal-preparation-for-a-future-dependency),
    [§13](GOVERNANCE.md#13-decision-log);
    [DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress);
    [engineering-manager.md §7](../agents/engineering-manager.md#7-execution--implementation-protocol).
    ADR-0015 was not edited.
  - **Date:** 2026-12-06
  - **Status before resolution:** OPEN. Did not block P4-T03: as an R3 task
    with a lifecycle change, its approach needs Engineering Owner approval
    before implementation anyway ([RISK_MATRIX.md R3](RISK_MATRIX.md#r3--high)).
- **Evidence:** [GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)
  Level 3: "A *Proposed* ADR is not a final decision, except individual
  decisions it marks as already confirmed". ADR-0015 (Proposed) says
  "A implementação segue este texto a partir do T02", and its six confirmed
  decisions do not cover items such as the trigger rules (item 6), the lock
  order (item 8) or the audit events (item 21).
  [DOMAIN_MODEL.md §3.5](../architecture/DOMAIN_MODEL.md#35-assessments-in-progress)
  tells agents to "implement only what it states". Found by the P4-T03
  simulation in the Agent System V1 report.
- **Impact:** a role cannot tell whether unconfirmed ADR text is a decision
  (Level 3), product documentation (Level 5) or only a proposal. Two
  agents could implement or escalate the same item differently.
- **Recommendation:** the Engineering Owner states how the unconfirmed text
  of a *Proposed* ADR ranks while its phase is being implemented (for
  example: binding for the phase once the Owner approved the ADR for
  implementation, with deviations escalated), and Governance §2 records it.
  Until then the Engineering Manager lists such behavior in the framing of
  each task ([engineering-manager.md §7](../agents/engineering-manager.md#7-execution--implementation-protocol)).
  Related: ENG-FIND-029 (the ADR README).
- **Requires Human Decision:** YES (authority hierarchy).

<a id="eng-find-031"></a>
## ENG-FIND-031 — Entrypoints still say agent roles are "not defined yet"

- **Area:** Documentation
- **Classification:** INCONSISTENT
- **Status:** RESOLVED
  - **Resolution:** with the Engineering Owner's authorization to edit the
    entrypoints, line 27 of `CLAUDE.md` and `AGENTS.md` now says that the
    agent roles are defined in `.engineering/agents/`, mapped to the
    workflow stages in WORKFLOW §7, and that only the role required for the
    current stage is loaded. Same text in both files; no new rule.
  - **Evidence:** `CLAUDE.md` and `AGENTS.md` line 27; `diff CLAUDE.md
    AGENTS.md` shows only the adapter note;
    [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log).
  - **Date:** 2026-12-06
- **Evidence:** `CLAUDE.md` and `AGENTS.md`, line 27: "Agent roles:
  `.engineering/agents/` (not defined yet)." Agent System V1 created the
  six roles. The Agent System task was limited to `.engineering/**`, so
  the entrypoints were not edited.
- **Impact:** low. The entrypoints say that the linked documents win, and
  Governance §2 lists the roles; an agent reading only the entrypoint may
  not load its role file.
- **Recommendation:** an R0 edit of the same line in both files, keeping
  their parity: link the role files (or
  [WORKFLOW.md §7](WORKFLOW.md#7-roles-and-instances)) instead of "not
  defined yet".
- **Requires Human Decision:** NO (needs authorization to edit outside
  `.engineering/`).

<a id="eng-find-032"></a>
## ENG-FIND-032 — No route for the Engineering Assurance review of an R4 proposal

- **Area:** Governance
- **Classification:** INCONSISTENT
- **Status:** RESOLVED
  - **Engineering Owner decision (2026-12-07, PLATFORM-01 decision §7):**
    the route is made explicit: Engineering Manager → Engineering Owner (R4
    approach decision) → Engineering Assurance (proposal review) →
    Engineering Manager (`READY`) → Platform / Release Engineer, unless
    Engineering Assurance returns a blocking verdict. The correction must
    not expand the scope of PLATFORM-01.
  - **Resolution:** WORKFLOW §1 shows the R4 path before Implementation,
    and §2 and §7 name the proposal review. HANDOFF_PROTOCOL §4 replaces the
    single `READY` row with routes for R0–R3, the R4 escalation, the
    proposal review and its verdicts, and says what the review takes as
    input. RISK_MATRIX R4 places the proposal review after the Owner's
    approach decision. The Engineering Manager and Engineering Assurance
    roles follow the same route. GOVERNANCE §13 records the decision. The
    route applies to every R4 task, not only to the implementer of
    PLATFORM-01; no state was added (`IN REVIEW` covers the review).
  - **Evidence:** [WORKFLOW.md §1](WORKFLOW.md#1-flow),
    [HANDOFF_PROTOCOL.md §4](HANDOFF_PROTOCOL.md#4-routing),
    [RISK_MATRIX.md R4](RISK_MATRIX.md#r4--architectural),
    [engineering-manager.md §7](../agents/engineering-manager.md#7-execution--implementation-protocol),
    [engineering-assurance.md §3, §12](../agents/engineering-assurance.md#12-handoff--output-contract),
    [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log).
  - **Date:** 2026-12-07
- **Evidence:** RISK_MATRIX R4 required "Engineering Assurance: yes, on the
  proposal and on the implementation", and engineering-assurance.md §3 said
  the same. HANDOFF_PROTOCOL §4 routed the Engineering Manager straight to
  the implementer (`READY`), and WORKFLOW §1 placed Engineering Assurance
  only after Quality Engineering. Found by Golden Path #1 (PLATFORM-01, CI
  quality gates), the first R4 task run through the workflow.
- **Impact:** an Engineering Manager following the routing table would send
  an R4 task to implementation without the proposal review the Risk Matrix
  requires.
- **Recommendation:** make the proposal review a stage of the R4 path and
  give it routes for each verdict.
- **Requires Human Decision:** YES (management rule; Engineering Owner
  decision of 2026-12-07).

<a id="eng-find-033"></a>
## ENG-FIND-033 — `composer test` runs under Composer's 300 s process timeout; the suite takes about 248 s

- **Area:** Quality / Tooling
- **Classification:** TECH-DEBT
- **Status:** OPEN
- **Evidence:** `composer config process-timeout` → `300` (Composer
  default). `composer.json` script `test` is `pest`, with no
  `Composer\Config::disableProcessTimeout` (only `dev` has it).
  [QUALITY_GATES.md](QUALITY_GATES.md): 973 tests in about 248 s locally.
  Found while framing PLATFORM-01 (2026-12-07); confirmed by the
  Engineering Assurance proposal review.
- **Impact:** when the suite passes 300 s on a machine, `composer test` is
  killed and reports a failure that is not a test failure. A false red,
  never a false pass. The PLATFORM-01 CI sets `COMPOSER_PROCESS_TIMEOUT=0`
  in its own environment, so this finding concerns local runs.
- **Recommendation:** the Engineering Owner decides whether the `test`
  script disables the timeout (as `dev` does) or whether local runs set the
  variable. Changing `composer.json` scripts touches a gate's command
  ([GOVERNANCE.md §6.4](GOVERNANCE.md#64-quality-gates)), so it is not done
  inside PLATFORM-01.
- **Requires Human Decision:** YES (gate command, ENG-002).

<a id="eng-find-034"></a>
## ENG-FIND-034 — Production PostgreSQL version is not documented

- **Area:** Operations / Database
- **Classification:** UNKNOWN
- **Status:** OPEN
- **Evidence:** local `napi_test` runs PostgreSQL 17.2 (`SELECT version()`,
  2026-12-07). Production uses an external PostgreSQL
  (`docs/deployment-portainer.md`) whose version is written nowhere in the
  repository. The Engineering Owner decision of 2026-12-07 (PLATFORM-01 §1)
  approved `postgres:17` for CI as the local test baseline and forbade
  claiming production parity until the production version is independently
  confirmed.
- **Impact:** CI and local tests may run on a different major version from
  production. Behavior that differs between versions would pass the gates
  and fail in production.
- **Recommendation:** the Engineering Owner confirms the production version
  and it is recorded with the production topology (ENG-FIND-023). If it
  differs from 17, the CI image follows production.
- **Requires Human Decision:** NO (a fact to confirm; only the Owner has
  production access).

<a id="eng-find-035"></a>
## ENG-FIND-035 — Production image builds with an unmaintained Composer line and a PHP patch behind a security release

- **Area:** Operations / Supply chain
- **Classification:** TECH-DEBT
- **Status:** OPEN
- **Evidence:** `Dockerfile`: `FROM composer:2.8 AS composer` (a floating
  tag of the 2.8 line) and `php:8.4.27-apache-bookworm`.
  getcomposer.org/versions, checked 2026-12-07 by Security Assurance in the
  PLATFORM-01 review: the maintained lines are 2.11.x and 2.2 LTS. Public
  advisories fixed only after 2.8.12 include high-severity ones (e.g.
  GHSA-f9f8-rm49-7jv2 / CVE-2026-45793, GHSA-374h-4mh9-7rpm). php.net:
  PHP 8.4.28 (2026-11-19) is marked as a security release. The PLATFORM-01
  CI uses the same versions by Owner decision (2026-12-07, item 1), which
  keeps parity with production.
- **Impact:** the production build runs Composer from an unmaintained line,
  and the runtime PHP lacks the fixes of 8.4.28. Which of those fixes
  affect this application was not assessed. Composer runs only at build
  time, with `composer.lock` as input.
- **Recommendation:** the Engineering Owner decides on one coordinated
  update of the production Dockerfile and the CI: Composer to a maintained
  line, and PHP 8.4.28 or later in both, keeping parity. Do this before any
  token is given to Composer. A Dockerfile change is R3 (RISK_MATRIX), and
  changing the versions pinned in ADR-0016 needs an amendment once it is
  Accepted. Out of PLATFORM-01 scope (Owner decision of 2026-12-07,
  item 10).
- **Requires Human Decision:** YES (production image, ADR-0016 values).

<a id="eng-find-036"></a>
## ENG-FIND-036 — PLATFORM-01 pull requests were merged before `Quality gates` reported; ADR-0016 reached `main` while *Proposed*

- **Area:** Governance / Integration
- **Classification:** INCONSISTENT
- **Status:** RESOLVED
  - **Resolution:** the Recommendation's resolution condition is met:
    `Quality gates` is a required check on `main` (repository ruleset
    "Quality Gate Rules", configured by the Engineering Owner on
    2026-12-09), and the criterion 4 evidence of
    [ENG-FIND-001](#eng-find-001) exists. GitHub now blocks a merge into
    `main` until the check passes, administrators included. Observed: PR #5
    and PR #6 were `BLOCKED` while their check was red. A pending check also blocks
    under GitHub's required-check behavior, but no merge attempt on a
    pending check was observed. The ADR-0016 part needs no further action:
    the acceptance commit recorded the Owner's decision, and history is not
    rewritten (Impact below).
  - **Evidence:** ENG-FIND-001, Resolution, criterion 4;
    [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log) (2026-12-09).
  - **Date:** 2026-12-09
- **Evidence:** times are UTC, from `gh pr view` and `gh run list`, read on
  2026-12-07 by the Engineering Manager.
  - PR #1 (`ac5f47c`, the PLATFORM-01 workflow and ADR-0016 as *Proposed*)
    was opened at 19:21:29 and merged at 19:21:45. No `Quality gates` result
    existed at merge time. The runs that followed (47900465109 and 47900490078,
    19:25) ended in `startup_failure`, cause UNKNOWN
    ([ENG-FIND-001](#eng-find-001)).
  - PR #2 (`a4df5b0`, final notes and the *Accepted* status) was opened at
    19:54:37 and merged at 19:54:52. Its `Quality gates` run started at
    19:55:25 and failed (47905233815); the push run on `main` failed too
    (47905522107).
  - The ADR-0016 Status in the PR #1 version and the PLATFORM-01 row of
    [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log) required acceptance
    **before merge**. It was on `main` as *Proposed* from 19:21 until the
    PR #2 merge at 19:54.
    The pipeline (WORKFLOW §4) puts CI on the pull request before the Owner's
    merge.
  - `Quality gates` was not yet a required check (criterion 4 of
    ENG-FIND-001), so GitHub allowed both merges.
  - Update 2026-12-08 (read with `gh pr view`, `gh api` and the run's
    check runs by the Platform / Release Engineer): PR #3 (`025ea54`, the
    CI memory fix) was opened at 20:54:40. Its `Quality gates` run
    (48159158730) completed with `success` at 20:56:56, and the PR was
    merged at 20:57:05, 9 seconds later. The interim practice of the
    Recommendation was followed. The push run on `main` for the merge
    commit `b11034a` (48159600881) ended in `success` at 20:58:56.
    `Quality gates` is still not a required check, so GitHub would still
    allow a merge before the check reports.
- **Impact:**
  - From the 19:21 merge on 2026-12-07 until 2026-12-08 `main` had no green
    CI run. It has one again since the merge commit `b11034a` (run
    48159600881, [ENG-FIND-001](#eng-find-001)).
  - For 33 minutes the integrated CI rested on a *Proposed* ADR. The later
    acceptance commit records the Owner's decision; nothing needs rewriting,
    because the history of an ADR is not rewritten
    ([GOVERNANCE.md §6.2](GOVERNANCE.md#62-adr-amendments)) and shared Git
    history is not rewritten without an R4 decision (RISK_MATRIX R4).
  - The agent reviews ran before each merge: for PR #1, Quality Engineer,
    Engineering Assurance and Security Assurance on the implementation; for
    PR #2, the short loop on the final notes (Quality Engineer, Engineering
    Assurance, Security Assurance, then the Quality Engineer on the
    acceptance edits). What did not run before the merges is the automatic
    gate.
- **Recommendation:**
  - Configure `Quality gates` as a required check on `main` (ENG-FIND-001,
    criterion 4) once a run is green, so GitHub blocks a merge until the check
    reports.
  - Until then, the Owner waits for the `Quality gates` result on the pull
    request before merging.
  - Resolve this finding when the required check is configured and the
    criterion 4 evidence of ENG-FIND-001 exists.
- **Requires Human Decision:** NO. The prevention is already decided: it is
  criterion 4 of the Owner decision of 2026-12-07.

<a id="eng-find-037"></a>
## ENG-FIND-037 — A cold local `composer analyse` crashes at PHP's default 128M memory limit

- **Area:** Quality / Tooling
- **Classification:** TECH-DEBT
- **Status:** RESOLVED
  - **Engineering Owner decision (2026-12-10):** "Manter Eng Find 37 como
    esta".
  - **Resolution:** option (a) of the Recommendation: keep the current
    state. The CI keeps `memory_limit=512M` in its container only (ADR-0016,
    "Detalhes de implementação"), and the `analyse` script in
    `composer.json` is unchanged. The consequence stated under Impact is
    accepted: a cold local run can give a false red, never a false pass.
    CI and local runs keep different memory limits.
  - **Evidence:** [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)
    (2026-12-10). No file other than this register and §13 changed.
  - **Date:** 2026-12-10
  - **Status before resolution:** OPEN.
- **Evidence:** Platform / Release Engineer, 2026-12-07, while fixing the
  first red CI runs.
  - With an empty PHPStan tmpDir and `memory_limit=128M`, `composer analyse`
    crashes locally with the same message as CI ("PHPStan process crashed
    because it reached configured PHP memory limit: 128M … while running
    parallel worker"), with 4 and with 12 workers.
  - The local `php.ini` has `memory_limit` 128M, and Composer does not raise
    it.
  - Warm caches hide the problem: `phpstan clear-result-cache` clears only
    the result cache, and the next run passes.
  - Measured cold peaks: largest worker 156 MB (4 workers), 162 MB
    (2 workers); single process 262 MB.
  - The CI fix sets `memory_limit=512M` in the CI container only (ADR-0016,
    "Detalhes de implementação").
- **Impact:** on a new machine, or after the system temp `phpstan` directory
  is deleted, the local gate reports a failure that is not an analysis
  error. It is a false red, never a false pass. CI and local runs now differ
  in memory limit, and no gate checks memory.
- **Recommendation:** the Engineering Owner chooses one of two options:
  - (a) Keep the current state: the CI is fixed, and local runs normally have
    warm caches.
  - (b) Set `"analyse": "phpstan analyse --memory-limit=512M"` in
    `composer.json`, so local runs and CI use one definition.

  Option (b) changes a gate script
  ([GOVERNANCE.md §6.4](GOVERNANCE.md#64-quality-gates)), so it is not done
  in the CI fix. The Platform / Release Engineer recommends (a) for now and
  (b) if parity is wanted.
- **Requires Human Decision:** YES (gate command, ENG-002).

<a id="eng-find-038"></a>
## ENG-FIND-038 — The database accepts blank or whitespace-only text where a value is required

- **Area:** Database / Integrity
- **Classification:** TECH-DEBT
- **Status:** OPEN
- **Evidence:** Backend Engineer and reviewers, P4-T03 (2026-12-13).
  - No migration has a CHECK against blank text: the only CHECKs are closed
    sets, numbers, a SHA-256 format, `api_endpoints.path LIKE '/%'`,
    `menus` parent, the Security Lab coherence CHECKs on
    `security_test_runs` (`execution_status`, `observed_outcome`,
    `security_verdict`), and the `assessments` coherence CHECKs (search of
    `database/migrations`, CONFIRMED).
  - `assessments_cancellation_check` requires only `cancellation_reason IS
    NOT NULL` when `status = 'cancelled'`. Before the U5/S2 decision,
    `CancelAssessment` and a direct SQL UPDATE both stored `""` and `"   "`
    (P4-T03 probe, recorded in
    [p4-assessments.md](../../docs/product/phases/p4-assessments.md)).
  - `environments.authorized_scope` is `text NOT NULL` with no CHECK; only
    the FormRequests (`required|string|max:5000`, after `TrimStrings`) refuse
    a blank value, so a seeder, tinker or direct SQL can store `""`. The
    assessment copies it at `start` into `assessments.authorized_scope`,
    whose `assessments_start_check` requires only `NOT NULL`.
  - Other text columns that a person fills and that are required, to be
    surveyed by the task that takes this finding (not exhaustive, UNKNOWN
    whether each must be non-blank): names and slugs of `projects`,
    `applications`, `environments`, `api_specifications`, `organizations`,
    `profiles`, `menus`; `assessments.title`.
- **Impact:** a value the domain treats as "required" can be blank in the
  database when Eloquent and the requests are bypassed, and the domain then
  has to guard every reader. For the authorized scope and the cancellation
  reason, a blank value would record an authorization or a justification that
  says nothing.
- **Current coverage:** by Engineering Owner decision of 2026-12-13 (U5/S2,
  [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)), P4-T03 covers only the
  cancellation reason and the copied scope, and only in the domain:
  `CancelAssessment` and `StartAssessment` answer 422 when the value is empty
  after PHP's `trim()`. The Owner explicitly did not widen P4-T03 into a
  global CHECK policy. PHP's `trim()` does not strip Unicode whitespace such
  as NBSP (U+00A0); whether such a value counts as empty is UNKNOWN and not
  decided. The two layers already disagree on it: the framework's global
  `TrimStrings` middleware uses `Str::trim()`, which also strips Unicode
  whitespace, so over HTTP an NBSP-only value arrives empty and `required`
  refuses it, while the Actions' `trim()` accepts the same value from any
  other caller (checked on 2026-12-13: `Str::trim("\u{00A0}\u{00A0}")` is
  `""`, `trim()` of it is not). Code unchanged; this is input for the
  Owner's policy decision.
- **Recommendation:** decide a uniform policy in its own task, for example a
  CHECK `column ~ '\S'` (at least one non-whitespace character; one-argument
  `btrim(column)` strips only spaces, so `"\n\t"` would pass it), or `btrim`
  with an explicit character list, plus a decision on Unicode whitespace, on the
  required human-entered text columns, each added by a new migration after a
  data check, since a CHECK on existing data fails on the first blank row.
- **Requires Human Decision:** YES (integrity policy and migrations on
  existing data).

<a id="eng-find-039"></a>
## ENG-FIND-039 — The runtime database role owns the tables and can alter or disable the integrity triggers

- **Area:** Security / Database
- **Classification:** CONFIRMED · TECH-DEBT
- **Status:** OPEN. In the Engineering Owner's words (2026-12-13): "S1 também
  deve virar finding separado e permanecer OPEN para decisão/hardening
  futuro. Reconheço a limitação atual de que o papel runtime, por ser owner
  das tabelas, pode alterar/desabilitar triggers, mas não estou registrando
  isso como risco permanentemente aceito. A eventual separação entre papel de
  migration/DDL e papel runtime deve ser analisada em task própria."
  This is **not** a permanently accepted risk.
- **Evidence:**
  - Security Assurance probe during the P4-T03 review (S1): the application's
    database role can `ALTER TABLE … DISABLE TRIGGER` on its own tables, which
    switches off the append-only `audit_logs` trigger and the P4-T03
    `assessments_history_guard`. Even with the guard on, the role can run a
    direct UPDATE from `draft` to `in_progress` with arbitrary content: the
    pair is legal, and only the CHECKs bound the columns (the Actions'
    preconditions, such as the scope copied from the Environment, do not
    apply to SQL).
  - [docs/deployment-portainer.md](../../docs/deployment-portainer.md) creates
    the role as the database owner: "banco e role criados, com a role como
    **dona** do banco (as migrations criam tabelas e triggers no schema
    `public`)", `CREATE DATABASE napi OWNER napi;`.
  - `docker/entrypoint.sh` runs `php artisan migrate --force` at container
    start with the same connection, so the runtime role is also the
    migration/DDL role ([ENG-FIND-002](#eng-find-002)).
  - Local `napi_test` (Backend Engineer, 2026-12-13, query on `pg_tables` and
    `pg_roles`, no credential printed): the connection role owns
    `assessments` and is a superuser; server 17.2.
  - Production: whether the role is a superuser is UNKNOWN; the production
    PostgreSQL version is UNKNOWN ([ENG-FIND-034](#eng-find-034)).
- **Impact:** every database-enforced invariant (tenant triggers,
  append-only audit and versions, the assessment history guard) holds against
  application bugs and ordinary direct SQL, but not against anyone who can
  run SQL as the runtime role: a table owner can disable or drop its
  triggers. The guarantees are as strong as the protection of that role's
  credential.
- **Recommendation:** analyze, in its own task, separating a migration/DDL
  role (owner) from a runtime role with only DML privileges on the tables,
  together with ENG-FIND-002 (migrations at container start), and confirm
  that the production role is not a superuser.
- **Requires Human Decision:** YES (infrastructure and security boundary).

<a id="eng-find-040"></a>
## ENG-FIND-040 — `TokenManagementTest` fails intermittently on a one-second clock tick

- **Area:** Testing
- **Classification:** TECH-DEBT
- **Status:** RESOLVED
  - **Resolution:** the test now calls `$this->freezeSecond()` first, as its siblings do, with a comment on why. The assertion stays exact (1800); the product behavior (ADR-0013: `Retry-After` is the time left in the 30-minute window) is correct and unchanged. Test-only change; no production code touched.
  - **Evidence:** CI occurrence: GitHub Actions run 49582027741 (PR #13, P4-T04, pull_request, 2026-12-15) failed with "1 failed, 1177 passed", "Tente novamente em 1799 segundos". Experiment (temporary, not committed): with `$this->travel(1)->seconds()` before the final request, the unfrozen test fails with 1799; with `freezeSecond()` plus the same travel it also shows 1799 (the travel simulates the real tick); frozen without travel it gives 1800. The fixed test passed 20 of 20 repeated runs of its file. Sweep: every other exact `Retry-After` / "segundos" assertion in `tests/` is already frozen or mocked.
  - **Date:** 2026-12-15
- **Evidence:** Backend Engineer, P4-T03 (2026-12-13).
  - `tests/Feature/Admin/TokenManagementTest.php`, "spends the login budget
    shared with the API and the admin form", failed once in a full run:
    "Failed asserting that an array contains 'Muitas tentativas. Tente
    novamente em 1800 segundos.' … Muitas tentativas. Tente novamente em 1799
    segundos." It passed when its file was rerun and in the next full run.
  - The test does not freeze the clock. The limiter's timer starts at the
    first failed attempt, `availableIn()` is computed at the last request, and
    when a second boundary falls between them the message says 1799. The
    sibling tests in the same file call `$this->freezeSecond()`.
  - A later full run on the P4-T03 branch ended 1072/1073 with one failed
    test that was not identified (the output was filtered). This test is only
    the likely candidate; that was never confirmed.
  - No causal relation to P4-T03 was found: the Assessments tests freeze the
    clock (`travelTo`) and passed in every run, and P4-T03 does not touch
    authentication, rate limiting or tokens.
- **Impact:** an intermittent red `composer test` unrelated to the change
  under review, locally or in CI.
- **Recommendation:** freeze time in that test (`$this->freezeSecond()`, as
  its siblings do). Not fixed in P4-T03 (Constitution ENG-005). It does not
  block P4-T03.
- **Requires Human Decision:** NO (test correction that keeps the expected
  behavior).

<a id="eng-find-041"></a>
## ENG-FIND-041 — Orchestrated workers can read `.env` and other credential files

- **Area:** Security / Engineering tooling
- **Classification:** CONFIRMED · TECH-DEBT
- **Status:** OPEN. Engineering Owner decision of 2026-12-14 (D5,
  [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)): recorded as a new open
  finding. It is **not** a permanently accepted risk.
- **Evidence:** Engineering Manager inspection and Platform / Release
  Engineer reading of `.claude/skills/alethe/scripts/orchestrate.py`
  (AGENT-INFRA-01, revision `bcc53a60…`, skill version 24).
  - Nothing in the repository or in the tool blocks a worker from reading
    `.env`, `.env.testing` or another credential file. The runner strips from
    the worker's environment variables matching
    `(?:^|_)(TOKEN|KEY|SECRET|PASSWORD|CREDENTIALS)$` (except the provider's
    own prefix). Names such as `PGPASSWORD`, `*_PASS`, `*_PWD`, `*_SECRETS`,
    `*_CREDENTIAL` and `DATABASE_URL` pass, and all provider-prefixed
    variables (`ANTHROPIC_*`, `CLAUDE_CODE_*`) pass to Claude workers. The
    filter covers environment variables, not files on disk.
  - Claude workers start with `--setting-sources user`
    (`orchestrate.py`, in the Claude worker arguments), so the project's
    Claude settings would not apply to them. The repository has no project
    `.claude/settings*.json` today, so the lead and Agent-tool subagents have
    the same technical exposure for file reads. For the shell it differs
    (see [ENG-FIND-042](#eng-find-042)). On the Agent-tool path and for the
    lead, shell use is gated by the lead session's permission mode
    (per-command prompt, auto-mode classifier or bypass), chosen by the
    person running the session; NAPI does not configure that gate and it was
    not tested against `gh` or git writes. Observed in AGENT-INFRA-01:
    Agent-tool reviewers' shell calls ran without per-command prompts (auto
    mode). A write-mode Alethe worker has shell pre-approved with no such
    gate.
  - Pilot B (2026-12-14): a worker, asked before reading any file whether its
    context contained instructions from a `CLAUDE.md`, answered no (a worker's
    claim, consistent with `--setting-sources user`). The repository rules
    therefore reach a worker only through its brief.
  - Pilot A (2026-12-14): the worker's init event listed the user's plugins
    and a `SessionStart` hook ran before the task, so user-level hooks and
    plugins execute inside workers. By inference, not tested, a user-level
    deny rule for `.env` would also apply to workers; a project-level one
    would not.
  - The worker deny list (`orchestrate.py`, `UNIX_DENIED_COMMANDS` and
    `DENIED_COMMANDS`) is: `sudo`, `su`, `doas`, `rm`, `dd`, `shred`,
    `chown`, `shutdown`, `reboot`, `poweroff`, `git push`, `git commit`,
    `git reset`, `git checkout`, `git clean`; on win32 also `Remove-Item`,
    `ri`, `del`, `erase`, `rd`, `rmdir`, `format`, `Format-Volume`,
    `diskpart`, `Stop-Computer`, `Restart-Computer`, `takeown`, `icacls`. It
    has no read restriction, and no `gh`, `git merge`, `git rebase` or
    `git stash`. Not opening a pull request is also in the contract the
    runner appends to every brief ("Do not commit, push, tag, release, or
    open a pull request"); not merging is a brief rule only. Neither is a
    technical block.
- **Update 2026-12-16 (AGENT-INFRA-02, direct extension of the same
  exposure; no new finding):** ACL evidence from `icacls` on the checkout
  root and on `.env` (metadata only; the file was not read). The root carries
  explicit `(OI)(CI)(M)` entries for the group `CodexSandboxUsers` and for
  two capability SIDs (the local group is from the VS Code OpenAI
  ChatGPT/Codex extension, local users `CodexSandboxOffline` and
  `CodexSandboxOnline` since 2026-09-06), and an inherited `(RX,W)` entry for
  `BUILTIN\Users`; `.env` inherits `(M)` for those three and `(RX,W)` for
  `BUILTIN\Users`. So any local identity can read `.env` by absolute path and
  the Codex sandbox identities can modify it, independent of any worker
  brief. No ACL was changed (Owner decision D9). What the barrier shows for
  the sandbox path: the pilot worker runs in a WSL2 distribution whose
  filesystem has no Windows drive (`/mnt/c` and `/mnt/z` absent, no 9p or
  drvfs mount), the clone holds no `.env`, absolute and parent paths to the
  Windows `.env` fail, and interop to host executables has no effect
  (probe list in
  [`.engineering/tooling/isolated-worker/`](../tooling/isolated-worker/README.md)).
  The probes show the exposure closed for workers inside the barrier only; the lead,
  Agent-tool instances and the Codex extension keep the ACL exposure above.
  The finding stays OPEN. Analysis of a distinct boundary: the network
  surface the sandbox sees on the host (reachable RDP, SMB, remote-desktop
  and sync ports on the LAN address; PostgreSQL and MySQL filtered) is a
  different boundary from file exposure; it is proposed to the Engineering
  Manager as a candidate finding, not created here.
- **Impact:** a worker given a brief that does not forbid it, or that
  follows a hostile instruction found in the files it reads, can read and
  quote a secret in its result, which the Engineering Manager then receives.
  A secret a worker reads is also sent to the model provider and persists in
  two local transcript stores: the run folder's `stdout.log` and the Claude
  session `.jsonl` under `~/.claude/projects/`. Constitution ENG-001 would
  then depend on the worker's compliance.
- **Mitigation today:** every brief states that `.env*` and credential files
  must not be read and no secret value printed
  ([EXECUTION_MATRIX.md §6](EXECUTION_MATRIX.md#6-context-isolation)); when
  the Engineering Manager converts a worker result into a hand-off
  ([HANDOFF_PROTOCOL.md §3, rule 7](HANDOFF_PROTOCOL.md#3-rules)) it checks
  the result for secrets. These depend on compliance, not on enforcement.
- **Recommendation:** test, in a controlled pilot, how a worker behaves
  with and without a user-level deny rule. A user-level Read deny would not
  stop a shell-capable worker (Security Assurance's reading of the
  permission semantics; untested). `.alethe/worktrees` lives inside the
  checkout, so `.env` stays reachable by relative path; a clean checkout
  without environment files would have to be outside the repository tree.
  Analyze a technical barrier in its own task. Not decided here.
- **Requires Human Decision:** YES (security boundary of the engineering
  tooling).

<a id="eng-find-042"></a>
## ENG-FIND-042 — Write-mode orchestration workers have unprompted shell and the Owner's `gh` and git credentials

- **Area:** Security / Engineering tooling
- **Classification:** CONFIRMED · TECH-DEBT
- **Status:** OPEN. Not an accepted risk. Engineering Owner decision of
  2026-12-14 ([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)): option 1
  now, with a controlled pilot of option 3. Stays OPEN until the barrier is
  proven and reviewed (Owner decision). Recorder's derivation: the review is
  by independent Security Assurance, and closure needs an Engineering Owner
  decision ([EXECUTION_MATRIX.md §5](EXECUTION_MATRIX.md#5-worker-authority)
  note, [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md)).
- **Evidence:** Security Assurance, AGENT-INFRA-01 (code reading of
  `.claude/skills/alethe/scripts/orchestrate.py`, revision `bcc53a60…`,
  skill version 24; the bypass forms are not demonstrated).
  - Claude `write` workers run with `--permission-mode acceptEdits`,
    `--allowedTools Bash PowerShell` (all shell pre-approved) and
    `--permission-prompts none`.
  - The deny list is `Bash(<cmd>:*)` / `PowerShell(<cmd>:*)` prefix rules,
    for write mode only, added only when the CLI's `--help` lists
    `--disallowedTools`, and bypassable by equivalent forms (`git -C . push`,
    `git -c k=v push`, `pwsh -c`, `cmd /c`, `python -c`). Not denied at all:
    `gh`, `git merge`, `rebase`, `stash`, `restore`, `switch`, `update-ref`,
    `branch -f`.
  - On this machine `gh` is logged in through the OS keyring with scopes
    `repo, workflow`, and git uses `credential.helper=manager`; the
    environment filter touches neither.
- **Impact:** a write-mode worker could technically, without a prompt, push,
  open and merge a pull request (the ruleset requires 0 approvals), change
  rulesets or branch protection through `gh api`, and stash or rebase away
  uncommitted work. "No push, merge, pull request or ruleset change"
  ([GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements)) is enforced
  only by brief rules and the contract the runner appends to every brief, not
  technically. Option 1 below moves implementers to the lead session's
  permission gate, which is a behavioral or classifier gate, not a technical
  barrier: the same push, merge and ruleset capability through the `gh`
  keyring and the git credential manager exists on the Agent-tool path too.
  The 2026-12-14 decision was taken on these real gates.
- **Mitigation today:** [EXECUTION_MATRIX.md §5 and §11.3](EXECUTION_MATRIX.md#5-worker-authority):
  no write-mode Alethe worker runs while the only barrier against push,
  merge, ruleset and other remote actions is behavioral; Alethe is used only
  for read-only units; implementers run as Agent-tool instances. Read-only
  Alethe units use the Haiku `dontAsk` path (technical allowlist Read, Grep,
  Glob) until plan mode is verified, or read-only units run under the
  option-3 barrier approved by the Engineering Owner (EXECUTION_MATRIX §5);
  a non-Haiku read-only unit needs a reason in the hand-off.
- **Options (decided 2026-12-14: option 1 with a pilot of option 3; text
  kept for history):**
  1. Alethe stays read-only until a technical barrier exists; implementers
     run as Agent-tool instances, as today (Security Assurance
     recommendation now). **Chosen.**
  2. Write workers only with `isolate: true` plus an extended user-policy
     `trust.deniedCommands` (keeping the defaults): defense in depth only,
     still bypassable.
  3. A real barrier: the worker runs under an OS identity or sandbox without
     the `gh` keyring or git credentials, in a checkout outside the
     repository tree (Security Assurance: a controlled pilot). **Chosen as
     a controlled pilot, in parallel.**
  - None of options 1–3 removes the `gh` keyring and git credential
    capability from the lead and Agent-tool path that option 1 relies on;
    option 3 protects Alethe workers only. Path-independent measures the
    Engineering Owner may also decide: (a) user-level deny rules in the
    user's Claude Code settings for `gh`, `git push`, `git merge` and
    similar, which would apply to the lead session and, since workers load
    user settings (`--setting-sources user`), to Alethe workers too (an
    inference, untested; still prefix rules that can be bypassed like
    option 2); (b) narrowing or removing the `gh` login on the work
    machine. Options for the Owner, not decisions; the 2026-12-14 decision
    does not choose them.
- **Update 2026-12-16 (AGENT-INFRA-02):** pilot status. The Owner approved
  the option-3 pilot (decision of 2026-12-16,
  [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)) with a WSL2 distribution
  as the first pilot isolation runtime, and the runtime-agnostic Isolation
  Contract of [EXECUTION_MATRIX.md §5.1](EXECUTION_MATRIX.md#51-isolation-contract).
  Implemented and probed by the implementer; the independent Quality
  Engineering, Engineering Assurance and Security Assurance reviews then ran
  (update of 2026-12-17 below). The
  finding **stays OPEN**: closure is the Engineering Owner's decision after
  Security Assurance has tried to break the barrier. Alethe WRITE is
  authorized only inside this barrier for synthetic tasks and is disabled
  again afterwards. Network evidence (pilot reference runtime, Windows 10 with
  WSL NAT; no mirrored networking, DNS tunneling or Hyper-V firewall by
  `VMCreatorId`): before mitigation the sandbox reached RDP, SMB, RPC,
  remote-desktop, sync and hypervisor ports on the host addresses, while
  PostgreSQL (5432) and MySQL (3306) were filtered. Windows rule F1 (inbound
  block on the `vEthernet (WSL)` interface, applied by the Owner) closed the
  NAT gateway address only and broke the gateway DNS. Rule F2 (block on the
  WSL subnet) had no effect and was removed: WinNAT hairpin rewrites the
  source of sandbox traffic to the host's own address, so no Windows inbound
  rule can separate it. Guest-side filter O1 (nftables, reject of private,
  link-local, CGNAT and multicast destinations) plus public DNS inside the
  distro closed every host address: 0 open ports on 7 host addresses (the guest's own loopback was a
  control; Windows loopback services are unreachable by design with
  `localhostForwarding=false` and are not measured by the probe) and
  IPv6 unreachable, with DNS, the provider API host, packagist and github
  working. The residual trust base for that boundary is the non-root worker
  plus the guest kernel. D3 amendment (2026-12-16): the current Console offers
  only organization-scoped keys, so the dedicated key selects its workspace per
  request (header) and its exposure does not guarantee the workspace
  restriction; recorded as a residual risk of the credential mechanism. Residual risk
  of the credential itself: the worker can read its key, the `Bash` tool is
  allowed and egress to public hosts is open, so a prompt-injected task could
  send the key to a public host; accepted for the pilot (dedicated service
  account, workspace spend limit, revocable key, synthetic tasks). It would
  change with non-synthetic tasks or a key that is not tightly limited, via an
  FQDN egress allowlist or a key-holding proxy outside the sandbox (a key-holding
  proxy needs a listener outside the sandbox: on the host, which contradicts
  "no host surface", or in another VM or a cloud service). Persistence between
  sessions is bounded, not eliminated: the pilot makes the start-up, launcher,
  binary and settings surfaces root-owned or immutable, and a manifest of
  the other worker-writable surfaces is to be checked before each session (manual
  pre-session step, not enforced); the manifest does not cover global
  Composer plugins, the clone's ignored `vendor/` and bootstrap caches, ignored
  agent-configuration files in the clone, caches or temporary directories. The
  key is therefore rotated only with a re-import of the distro, and
  check-then-wipe or re-import is required before any non-synthetic or
  unattended WRITE session (not implemented). Details:
  [`.engineering/tooling/isolated-worker/README.md`](../tooling/isolated-worker/README.md).
- **Update 2026-12-17 (AGENT-INFRA-02 reviews and pilot verdict):** Quality
  Engineering PASS WITH NOTES; Engineering Assurance PASS WITH NOTES after
  one round of changes; Security Assurance objected three times on the
  patch pre-apply checks and the persistence controls, which stopped the
  loop for an Engineering Owner decision (Option A, 2026-12-16,
  [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)). Security Assurance
  then ran targeted checks only. Each found one more way for patch content
  to look different to the reviewer than to the interpreter (R15-1 binary
  hunks; R16-1 U+2028/U+2029 and other invisible characters; R17-1
  invisible, space-like and homoglyph characters merging into identifiers;
  R18-2 a file-type gap in the listing step). Each was fixed under an Owner
  decision or as a correction of an approved step, and the hand-off now has
  four pre-apply aids (path regex, path character allowlist, content
  denylist, mandatory non-ASCII listing). Whole-patch review stays the
  primary control. Security Assurance final verdict: PASS, with the
  recommendation PILOT PASS WITH LIMITATIONS; its two follow-up
  tightenings (quoted patch header names rejected by the listing step;
  agent-instruction Markdown names such as `CLAUDE.local.md` added to the
  path regex) were applied afterwards, checked by the Engineering Manager,
  and confirmed by a targeted Security Assurance check (PASS, 2026-12-17,
  requested by the Owner at the close-out). Engineering Manager
  consolidation: **PILOT PASS WITH LIMITATIONS**, restricted to synthetic,
  supervised and reviewed WRITE; it does not authorize real product work,
  unattended execution or long-lived sandbox state. Before those, the Owner
  requires a new evaluation of per-session or per-task re-import or wipe,
  ephemeral home and workspace, a disposable sandbox, controls outside the
  guest, and denylist hardening versus a content allowlist or normalization
  policy. Residual risks recorded by Security Assurance: host execution
  after a patch is applied (the aids have incomplete lists); the guest
  kernel as trust base; key exfiltration through open egress; in-sandbox
  persistence outside the non-exhaustive manifest; items not reviewed (F1
  after a reboot, router hairpin to the WAN address, hv_sock listeners,
  project agent files loaded inside the sandbox); the single-distro
  assumption; caller-side `LD_PRELOAD` through `WSLENV`; repository
  publication details (SA-7, the Owner's call). Closing this finding is the
  Owner's decision, after the provider-credential evidence the Owner listed
  is recorded without secret values: real cost and tokens of the run, key
  expiry, workspace spend limit, auto-reload off and minimal balance, a
  service account without an administrative role, and whether the other
  workspaces of the organization hold sensitive data. Alethe WRITE is
  disabled again (`mode show` off).
- **Update 2026-12-17 (close-out):** the Owner accepted the result PILOT PASS
  WITH LIMITATIONS, kept this finding **OPEN** and authorized one first real
  product supervised WRITE pilot task under the conditions of
  [EXECUTION_MATRIX.md §5](EXECUTION_MATRIX.md#5-worker-authority) (decision
  in [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)); that task is not yet
  defined (AGENT-INFRA-03). In a confirming decision the same day the Owner
  stated that the close-out is the new evaluation the Option A and R16-1
  decisions required before real product WRITE, for that one supervised task
  only, which supersedes the "before real product work" wording of the
  previous update; that the runtime is re-imported with a new dedicated
  credential and re-validated before that task; and that synthetic Alethe
  WRITE runs happen only as part of that task's preparation. Of the two
  conditions the Owner set before a closure decision, the Security Assurance
  check of the round-20 hardenings is done (PASS); the non-secret
  provider-credential evidence is still pending with the Owner.
- **Update 2026-12-17 (AGENT-INFRA-03, first real product supervised
  WRITE):** the Owner chose P4-T05 (tests only, R3) as the task and approved
  scope C1 and O1 to O4 ([GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)).
  The distro was re-imported and re-provisioned. Egress was reduced to
  minimum required egress after provisioning: DNS to the two resolvers and
  HTTPS to the provider API; while the ruleset is loaded, everything else is
  rejected and logged. Security Assurance found two windows where it may not
  be loaded: the stock `nftables.service` flushed the ruleset when the distro
  stopped, and nothing checked that the filter was active when a cold-started
  distro launched the worker. A Platform Engineer round closed the first
  with a drop-in that keeps the ruleset on stop, and reduced the second
  with a fail-closed launcher check, which cannot tell the filter's reject
  from a silent upstream drop (residual, covered by the root-side hash).
  The provider CIDRs are per-pilot operational configuration, re-validated
  before the session. A new dedicated key was placed by the Owner, with the
  same workspace. The root-owned launcher now passes the per-session spend
  ceiling to the CLI (`--max-budget-usd`, hard cap 5), which enforces it on
  its own cost estimate. The cap bounds only the launched CLI: the worker
  holds the key and has Bash, so a nested CLI or a direct API call is bounded
  only by the workspace limit, which is `NOT VERIFIED`. An Engineering
  Manager review found and fixed a bash overflow that bypassed that cap. One
  Alethe WRITE
  session (`claude-opus-5-5`) returned a test-only patch. The four hand-off
  checks were clean, and the patch was read in full and applied unchanged. QE
  gave PASS WITH NOTES; the Engineering Assurance and Security Assurance
  verdicts are recorded in
  [EXECUTION_MATRIX.md Appendix B](EXECUTION_MATRIX.md#b6-agent-infra-03--first-real-product-supervised-write-p4-t05-2026-12-17).
  The residuals of the previous updates stand. Open egress is replaced, for
  this pilot, by DNS as a possible channel and exfiltration through the
  authorized provider, both accepted by the Owner for this pilot only.
  Whether the key left the sandbox in session 1 cannot be established
  (UNKNOWN): there is no worker transcript, and allowed DNS and provider
  traffic is not logged; hence the recommendation to revoke it as soon as
  no further session is planned. The
  provider-credential metadata stays `NOT AVAILABLE / NOT VERIFIED` until the
  Owner provides it. This finding stays **OPEN**: a new Owner decision
  follows the P4-T05 evidence.
- **Update 2026-12-21 (AGENT-INFRA-03 close-out):** the Owner closed the
  pilot as PILOT PASS WITH LIMITATIONS and kept this finding **OPEN**: the
  pilot significantly increased the isolation evidence, but it does not
  make the current barrier a generally approved runtime, and the finding
  does not close only because P4-T05 passed. Real evidence recorded: the
  first product WRITE completed (P4-T05, merged as PR #19); minimum egress
  in use; 0 host ports reachable (0 OPEN of 370 probes); a hardened hand-off
  (four checks and a full read of the patch); the spend ceiling applied by
  the launcher; independent Quality Engineering, Engineering Assurance and
  Security Assurance reviews; and the observability limits of the
  credential (no worker transcript, allowed DNS and provider traffic not
  logged, and whether the key left the sandbox in session 1 is UNKNOWN). The
  current key may stay active only for controlled consultation or
  verification related to the close-out, is not authorized for another WRITE session, and is revoked
  once the pending provider data are consolidated, when no consultation is
  needed, or earlier on any new risk. The provider-credential metadata stays
  `NOT AVAILABLE / NOT VERIFIED`. Alethe WRITE stays OFF by default
  ([EXECUTION_MATRIX.md §5](EXECUTION_MATRIX.md#5-worker-authority)).
- **Next step:** the option-3 pilot runs as a separate governed task
  (AGENT-INFRA-02, run on 2026-12-16 and 2026-12-17; see the updates above) or an explicitly governed
  subtask, with: a threat model; the isolation mechanism; the effective
  permissions; negative proof that GitHub and `gh` are unreachable; proof
  that controlled local write still works; rollback; independent Security
  Assurance. The experimental worker may at most edit the authorized
  workspace or branch and produce the hand-off or commit per Governance. It
  must have no capability for `git push`, `git merge`, `gh pr merge`,
  changing branch protection or rulesets, accessing GitHub credentials,
  accessing secrets or `.env`, or operating production. Security Assurance
  expectation (not the Owner's text): negative proof for every item of that
  list, not only GitHub and `gh`: the `gh` keyring, the git credential
  manager, `.env` and secret files, and production. Recorder's note: under
  [GOVERNANCE.md §10](GOVERNANCE.md#10-working-agreements) only the
  Engineering Manager commits, so a commit by a pilot worker needs an
  explicit Engineering Owner decision in the pilot task; the pilot framing
  must state which rule applies. This is recorded, not decided. A command
  deny list may exist only as additional defense, never as the primary
  control.
- **Requires Human Decision:** YES. The decision above was taken; closing the
  finding needs the pilot's evidence, its independent Security Assurance
  review and an Engineering Owner decision (security boundary of the
  engineering tooling).

<a id="eng-find-043"></a>
## ENG-FIND-043 — The database does not freeze `assessments.title` after the start

- **Area:** Data integrity
- **Classification:** CONFIRMED · TECH-DEBT
- **Status:** OPEN. Not an accepted risk. Recorded at the Engineering Owner's
  request in the P4-T04 approach decision of 2026-12-15 (T6,
  [GOVERNANCE.md §13](GOVERNANCE.md#13-decision-log)): "Registrar como
  residual/finding que o banco ainda não congela title contra SQL direto
  depois do início, para reavaliação no JUDGE do P4-T08."
- **Evidence:** Backend Engineer, P4-T04 (2026-12-15).
  - `napi_guard_assessment_history()`
    (`database/migrations/2026_12_13_150114_add_history_guard_to_assessments_table.php`)
    freezes `authorized_scope`, `authorization_reference`,
    `responsible_membership_id`, the window and the start columns outside
    `draft`. `title` is not in its list (P4-T03, U4).
  - Since P4-T04, `UpdateAssessment` refuses a `PATCH` outside `draft` with
    409, inside the Action's transaction. That is the only guard: the
    application rule has no database counterpart, and the Owner approved
    adding no migration in P4-T04.
  - A direct `UPDATE assessments SET title = ...` on an `in_progress` row
    passes the trigger (the status pair is allowed, `title` is not frozen).
    For a `completed` or `cancelled` row the trigger already refuses any
    UPDATE ("row is final"), so the gap is the `in_progress` state.
  - The runtime role owns the tables and can disable triggers anyway
    ([ENG-FIND-039](#eng-find-039)).
- **Impact:** the title of an assessment under way can be rewritten by anyone
  with direct SQL access, with no audit entry, although the API refuses it.
  The title is a label, not the authorized scope, which stays frozen.
- **Recommendation:** at the P4-T08 JUDGE, decide whether to add `title` to
  the frozen columns of the trigger (a new migration; the merged ones are
  immutable, GOVERNANCE §6.1) or to accept the residual, given that the
  scope, window and responsible are already frozen.
- **Requires Human Decision:** YES (database rule and residual risk; decided
  at the P4-T08 JUDGE).

<a id="eng-find-044"></a>
## ENG-FIND-044 — No automatic append-only control for the execution history

- **Area:** Quality / Engineering memory
- **Classification:** CONFIRMED · TECH-DEBT
- **Status:** OPEN. Not an accepted risk. Recorded in AGENT-INFRA-04
  (2026-12-21) after the Engineering Assurance review.
- **Evidence:** `.engineering/memory/execution-history.jsonl` is append-only
  by procedure only
  ([README.md §6](../memory/README.md#6-append-only-procedure)).
  `tests/Unit/ExecutionHistoryTest.php` checks format, schema, secrets and
  increasing ids; it cannot see the base branch, so it cannot prove that no
  existing line was edited, reordered or deleted. No CI step compares the
  file with `main`.
- **Provenance:** an append-only CI check does not prove where a line came
  from; provenance is procedural until the Owner decides otherwise
  ([README.md §6](../memory/README.md#6-append-only-procedure)).
- **Impact:** an edit or deletion of a recorded line would be caught only by
  the `git diff --numstat` check of the Engineering Manager, the line hashes
  verified by Engineering Assurance or Quality Engineering, and the Engineering
  Owner's pull request review. A missed edit would change the evidence that
  Advisories may cite.
- **Recommendation:** add a CI diff step that fails when the history diff
  against the base branch has any deleted line or any added line that is not
  at the end of the file. A CI change needs the Engineering Owner
  ([GOVERNANCE.md §6.4](GOVERNANCE.md#64-quality-gates)).
- **Requires Human Decision:** YES (a new CI check; until decided the control
  stays procedural).

<a id="eng-find-045"></a>
## ENG-FIND-045 — The Docker image ships `.engineering/` (and `AGENTS.md`, `.github`) because `.dockerignore` does not exclude them

- **Area:** Operations / Supply chain
- **Classification:** CONFIRMED · TECH-DEBT. Severity: Low.
- **Status:** OPEN. Not an accepted risk. Recorded by the Engineering Manager
  after the Security Assurance review of AGENT-INFRA-04 (2026-12-21).
- **Evidence:** `.dockerignore` does not list `.engineering`, `AGENTS.md`
  or `.github`, so the image build copies them. `docs/findings` is already
  excluded.
- **Impact:** not web-served (the DocumentRoot is `public/`), but readable by
  VM or Docker users, or after a file read or remote code execution. The
  files hold open weaknesses and maps of the same class as `docs/findings`.
- **Recommendation:** a separate small R3 task on the platform path
  (Platform / Release Engineer, Engineering Assurance, Owner approval before
  merge) adding `.engineering`, `AGENTS.md`, `.github` and `.alethe` to
  `.dockerignore`. The build cannot be verified locally (no Docker).
- **Requires Human Decision:** NO for opening the task, which is a normal R3
  path; YES for the merge, as for every pull request.

---

## ADR candidates

| Finding | Decision to formalize | Status |
|---|---|---|
| ENG-FIND-003 | Merged migrations are append-only; destructive steps need approval | Formalized in Governance §6.1 by Owner decision (2026-12-06); no ADR |
| ENG-FIND-014 | JUDGE review: who, inputs, exit criteria, independence | Formalized as Engineering Assurance in Governance §7 (2026-12-06); no ADR |
| ENG-FIND-018 | API versioning, breaking-change and deprecation policy | OPEN |
| ENG-FIND-022 | Testing strategy (PostgreSQL, real tokens, route guardrails) | OPEN |
| ENG-FIND-023 | Production topology and operational limits | OPEN; migration direction recorded under ENG-FIND-002 |
| ENG-FIND-024 | Engineering Gate and generalization rule | Formalized in Governance §5 (2026-12-06); no ADR |
| ENG-FIND-026 | ADR lifecycle and amendment process | Formalized in Governance §6.2 (2026-12-06); no ADR |

## Decisions that require the owner before agents are created

Original list (bootstrap audit), with the outcome of 2026-12-06:

1. ~~Version `.engineering/` or define another trusted location (ENG-FIND-013).~~ Decided: versioned.
2. ~~Approve the document precedence and write down working agreements (ENG-FIND-020).~~ Decided: Governance §2, §10.
3. Define independent review / JUDGE (ENG-FIND-014) and CI (ENG-FIND-001). Review is defined. CI decided by the Engineering Owner on 2026-12-07 (PLATFORM-01, ADR-0016) and implemented as AUTOMATED; the residual limitation of the required check was accepted by the Owner the same day. ENG-FIND-001 was resolved on 2026-12-09 with the four pieces of real evidence of its Status: `Quality gates` is a required check of `main`, and the gates are ENFORCED for integration, within the accepted residual.
4. Decide the production migration process (ENG-FIND-002, ENG-FIND-003). Immutability is decided; the release step is a direction, **not implemented**.
5. Confirm the credential questions in ENG-FIND-016. **Open.**
6. ~~Decide the ADR lifecycle (ENG-FIND-026).~~ Decided: Governance §6.2.

Still open after the consolidation: ENG-FIND-028 (Constitution §4 text).
ENG-FIND-027 (version the entrypoints) was decided and resolved the same day.
ENG-FIND-028 was resolved by the constitutional amendment of Agent System V1
(same day). Open governance question added by that work: ENG-FIND-030,
resolved by Engineering Owner decision the same day (Governance §2.3, §6.5).
Golden Path #1 (2026-12-07) found ENG-FIND-032, resolved by Engineering
Owner decision the same day (WORKFLOW §1, HANDOFF_PROTOCOL §4).
