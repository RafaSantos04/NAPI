# NAPI — Quality Gates

> Bootstrap audit, 2026-12-06, commit `a71995c`; updated the same day by the
> governance consolidation ([GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates)).
> Updated 2026-12-07 for the CI of PLATFORM-01
> ([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)).
> Updated 2026-12-09: `Quality gates` is a required check of `main`
> (ENG-FIND-001 resolved).
> Constitution: ENG-002 (gates are never weakened to pass), ENG-008 (evidence
> for completion), ENG-010 (failures reported, not hidden).
> Only commands that exist in the repository are listed.

**An agent-reported test success is evidence, not independent enforcement.**
CI runs `composer lint`, `composer analyse` and `composer test` on every pull
request to `main` and every push to `main`. Since 2026-12-09 the CI check
**`Quality gates`** is a required status check of `main` (repository ruleset
"Quality Gate Rules", ENG-FIND-001), so these three gates are ENFORCED for
integration into `main`, only within the limit in
[ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact):
the check reports the result of the PR's own code. Which review gates a change
needs depends on its risk level ([RISK_MATRIX.md](RISK_MATRIX.md)).

## Status vocabulary

| Status | Meaning |
|---|---|
| **ENFORCED** | Runs automatically and blocks delivery (CI, hook, deploy step) |
| **AUTOMATED** | Runs automatically (CI on a pull request to `main` and on a push to `main`), but does not block integration without a required check |
| **REQUIRED** | Mandatory by written project rule, but run by hand; nothing blocks a delivery that skips it |
| **AVAILABLE** | Exists and works, not required by any rule |
| **OPTIONAL** | Practiced in some phases, not systematically |
| **MISSING** | Does not exist |

## 1. Gate inventory

| Gate | Command | Config | Status | Evidence |
|---|---|---|---|---|
| Test suite (Pest 4, PostgreSQL) | `composer test` (= `pest`) or `php artisan test --compact` | `phpunit.xml`, `tests/Pest.php` | **REQUIRED**; **ENFORCED** for integration into `main` (CI required check) | [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates); every phase report records the run; CI job `Quality gates` |
| Formatting (Pint, `laravel` preset) | `composer lint` (= `pint --test`); fix with `vendor/bin/pint --dirty --format agent` | `pint.json` | **REQUIRED**; **ENFORCED** for integration into `main` (CI required check) | [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates), phase reports; CI job `Quality gates` |
| Static analysis (Larastan level 6, `app/`, model casts) | `composer analyse` (= `phpstan analyse`) | `phpstan.neon` | **REQUIRED**; **ENFORCED** for integration into `main` (CI required check) | [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates), phase reports; CI job `Quality gates` |
| Route architecture guardrails | part of the suite: `tests/Feature/Security/RouteCoverageTest.php` | — | REQUIRED (via suite) | see AUTHORIZATION.md §8 |
| Credential-literal ban in tests | part of the suite: `tests/Unit/TestCredentialsTest.php` | — | REQUIRED (via suite) | file |
| Execution history schema and hygiene | part of the suite: `tests/Unit/ExecutionHistoryTest.php` | `.engineering/memory/execution-history.schema.json` | REQUIRED (via suite) | file |
| Role × permission completeness | part of the suite: `OrganizationRoleTest` | — | REQUIRED (via suite) | file |
| Engineering Gate table / Abstraction Review | delivery report section | [GOVERNANCE.md §5](GOVERNANCE.md#5-engineering-gate-and-abstraction) | REQUIRED (process) when a component is created | phase reports in `docs/` |
| Engineering Assurance (legacy name: JUDGE): independent adversarial review | verdict in the delivery report | [GOVERNANCE.md §7.1](GOVERNANCE.md#71-engineering-assurance) | REQUIRED (process) from R2 ([RISK_MATRIX.md](RISK_MATRIX.md)); role [engineering-assurance.md](../agents/engineering-assurance.md); never satisfied by self-review | JUDGE sections in P2, P2.5, P3 reports; ENG-FIND-014 resolved |
| Security Assurance: independent security-boundary review | verdict in the delivery report | [GOVERNANCE.md §7.2](GOVERNANCE.md#72-security-assurance) | REQUIRED (process) for R3 security-boundary changes and R4 ([RISK_MATRIX.md](RISK_MATRIX.md)); role [security-assurance.md](../agents/security-assurance.md) | — |
| Migration up/down verification | `php artisan migrate:fresh`, `migrate:rollback --step=N`, `migrate`, `migrate:fresh --seed` on `napi_test` | — | OPTIONAL (recorded in phase reports) | phase docs |
| Manual mutation testing | mutate code, confirm a test fails, revert | — | OPTIONAL (e.g. 27 mutations in P4-T02) | `docs/product/phases/p4-assessments.md` |
| Dependency audit | `composer audit` (Composer built-in) | — | AVAILABLE (run once for the 2026-11-13 deploy review; not scripted) | `docs/security/public-deployment-review.md` |
| Frontend build | `npm run build` | `vite.config.js` | AVAILABLE, unused: no view uses `@vite`, the image does not build assets | ENG-FIND-019 |
| Container build | `docker compose build` | `Dockerfile`, `compose.yaml` | AVAILABLE | files |
| Health check | `GET /up` | `bootstrap/app.php`, `compose.yaml` healthcheck | **ENFORCED** at runtime (container restarts) | `compose.yaml` |
| Destructive DB commands in production | `DB::prohibitDestructiveCommands()` | `AppServiceProvider` | **ENFORCED** at runtime | file |
| CI pipeline | GitHub Actions workflow `CI`, job and check **`Quality gates`**: `composer lint` → `composer analyse` → `composer test`, fail-fast, on `php:8.4.27-cli-bookworm` with an ephemeral `postgres:17`; on a pull request to `main` and a push to `main` | `.github/workflows/ci.yml` | **ENFORCED** for integration into `main` since 2026-12-09: the repository ruleset "Quality Gate Rules" (id 29124743, configured by the Engineering Owner) requires a pull request and the `Quality gates` check from GitHub Actions on `main`, with no bypass actor (administrators included); the branch need not be up to date with `main` before merge (strict policy off). Only within the limit in ADR-0016 Security Impact (the check reports the result of the PR's own code). Renaming the workflow or the job breaks that check | [ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md), ENG-FIND-001 |
| Git hooks (pre-commit / pre-push) | — | — | **MISSING** | `.git/hooks` has only samples |
| Code coverage measurement | `php artisan test --coverage` needs Xdebug or PCOV | — | **MISSING**, and **not a blocking gate** by decision of 2026-12-06: no threshold, no driver, no new dependency; may become an informative metric later | ENG-FIND-015, [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates) |
| Pest `arch()` tests | — | — | MISSING (route-level guardrails exist instead) | search |
| Secret scanning / SAST | — | — | MISSING in repo; tokens use the `napi_` prefix for host-side scanners; whether the GitHub remote has push protection is UNKNOWN | `config/sanctum.php` |
| `npm audit` | — | — | MISSING (no npm dependency is shipped) | — |
| Static analysis of `tests/` and `database/` | — | — | MISSING (`phpstan.neon` paths: `app` only) | `phpstan.neon` |

`composer lint`, `composer analyse` and `composer test` are ENFORCED before
code reaches `main`, within the limit above; the other REQUIRED gates of this
table are not checked by CI, except those that run inside the suite. No gate
is enforced before production: no deploy depends on CI, and the production
image runs migrations on start without any of the gates above
(ENG-FIND-002).

## 2. Baseline measured in this audit (2026-12-06)

Run on the developer machine against the local PostgreSQL `napi_test`:

```text
composer lint      → passed (Pint)
composer analyse   → passed, 0 errors (Larastan level 6)
php artisan test   → 973 passed, 4,851 assertions, ~248 s
```

These numbers match `docs/product/current-state.md` (973 tests, 4,851
assertions after P4-T02). Coverage percentage is **not measured** and must
not be quoted.

## 3. When each gate must run

Derived from [GOVERNANCE.md](GOVERNANCE.md), the Boost guidelines and phase
practice. Review gates by risk level are in [RISK_MATRIX.md](RISK_MATRIX.md).

| Moment | Gates |
|---|---|
| After editing PHP | `vendor/bin/pint --dirty --format agent` |
| While iterating | the narrowest tests: `php artisan test --compact <file>` or `--filter=` |
| Before declaring a task complete (ENG-008) | `composer test`, `composer lint`, `composer analyse`; report results verbatim |
| Pull request to `main`, push to `main` | CI job `Quality gates` runs the same three gates ([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)). It runs after the Engineering Owner's push, so its result is evidence added to the local runs, not a replacement ([WORKFLOW.md §4](WORKFLOW.md#4-integration)) |
| New or changed migration | up, rollback and re-run on `napi_test`, plus the integrity tests of the table |
| New route | `RouteCoverageTest` must pass without editing its allowlists; an allowlist edit is an authorization change and needs review |
| New tenant permission | `OrganizationRoleTest` matrix updated deliberately |
| Phase end | Engineering Gate table, Abstraction Review when applicable, Engineering Assurance verdict, findings update, docs update (ENG-011) |
| Before a production deploy | the three gates, `composer audit --no-dev`, migrations in staging, backup (DOCUMENTED in `docs/deployment-portainer.md`; not automated) |

## 4. Rules for agents

- A failing gate is fixed in the code, not in the gate (ENG-002). Changing
  `phpstan.neon`, `pint.json`, `phpunit.xml`, `tests/Pest.php`, a test's
  expectations or a `RouteCoverageTest` allowlist is an escalation, not a fix.
- Run the full suite only when needed; it takes about four minutes and needs
  PostgreSQL. A failure caused by a missing database is reported as an
  unavailable dependency (ENG-010), never as a pass.
- Report which gates ran, with their output, and which did not run and why.
