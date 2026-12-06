# NAPI — Quality Gates

> Bootstrap audit, 2026-12-06, commit `a71995c`; updated the same day by the
> governance consolidation ([GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates)).
> Constitution: ENG-002 (gates are never weakened to pass), ENG-008 (evidence
> for completion), ENG-010 (failures reported, not hidden).
> Only commands that exist in the repository are listed.

**An agent-reported test success is evidence, not independent enforcement.**
No gate below is ENFORCED before code reaches `main` until CI exists
(ENG-FIND-001). Which review gates a change needs depends on its risk level
([RISK_MATRIX.md](RISK_MATRIX.md)).

## Status vocabulary

| Status | Meaning |
|---|---|
| **ENFORCED** | Runs automatically and blocks delivery (CI, hook, deploy step) |
| **REQUIRED** | Mandatory by written project rule, but run by hand; nothing blocks a delivery that skips it |
| **AVAILABLE** | Exists and works, not required by any rule |
| **OPTIONAL** | Practiced in some phases, not systematically |
| **MISSING** | Does not exist |

## 1. Gate inventory

| Gate | Command | Config | Status | Evidence |
|---|---|---|---|---|
| Test suite (Pest 4, PostgreSQL) | `composer test` (= `pest`) or `php artisan test --compact` | `phpunit.xml`, `tests/Pest.php` | **REQUIRED** | [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates); every phase report records the run |
| Formatting (Pint, `laravel` preset) | `composer lint` (= `pint --test`); fix with `vendor/bin/pint --dirty --format agent` | `pint.json` | **REQUIRED** | [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates), phase reports |
| Static analysis (Larastan level 6, `app/`, model casts) | `composer analyse` (= `phpstan analyse`) | `phpstan.neon` | **REQUIRED** | [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates), phase reports |
| Route architecture guardrails | part of the suite: `tests/Feature/Security/RouteCoverageTest.php` | — | REQUIRED (via suite) | see AUTHORIZATION.md §8 |
| Credential-literal ban in tests | part of the suite: `tests/Unit/TestCredentialsTest.php` | — | REQUIRED (via suite) | file |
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
| CI pipeline | — | — | **MISSING** | no `.github/`, no CI config (ENG-FIND-001) |
| Git hooks (pre-commit / pre-push) | — | — | **MISSING** | `.git/hooks` has only samples |
| Code coverage measurement | `php artisan test --coverage` needs Xdebug or PCOV | — | **MISSING**, and **not a blocking gate** by decision of 2026-12-06: no threshold, no driver, no new dependency; may become an informative metric later | ENG-FIND-015, [GOVERNANCE.md §8](GOVERNANCE.md#8-evidence-and-quality-gates) |
| Pest `arch()` tests | — | — | MISSING (route-level guardrails exist instead) | search |
| Secret scanning / SAST | — | — | MISSING in repo; tokens use the `napi_` prefix for host-side scanners; whether the GitHub remote has push protection is UNKNOWN | `config/sanctum.php` |
| `npm audit` | — | — | MISSING (no npm dependency is shipped) | — |
| Static analysis of `tests/` and `database/` | — | — | MISSING (`phpstan.neon` paths: `app` only) | `phpstan.neon` |

No gate is enforced before code reaches `main` or production. The
production image runs migrations on start without any of the gates above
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
