# NAPI — Security Baseline

> Bootstrap audit, 2026-12-06, commit `a71995c`. Architectural review by
> reading code, configuration and tests, plus a run of the existing suite; no
> penetration test was performed.
> Constitution references: ENG-001 (secrets), ENG-002 (gates), ENG-003
> (fail-closed), ENG-004 (destructive changes), ENG-006 (authentication and
> tenancy strategy are human decisions). This file does not restate them.
> Existing security documentation stays authoritative for detail:
> `docs/security/*` (threat model, policies, authentication, authorization,
> audit, public deployment review) and `docs/findings/README.md`.
> Authority: Level 4 together with `docs/security/*`
> ([GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)). This file
> summarizes and maps real controls; it does not replace the more specific
> documents.

## 1. Principles the code already sustains

Each principle is CONFIRMED in code and covered by tests unless marked.

| # | Principle | Where it lives |
|---|---|---|
| P1 | **Deny by default.** Missing matrix row, false `can_*`, unknown permission key, missing or disabled membership, Policy without a rule → denial | `User::hasPermission`, `OrganizationMembership::grants`, Policies |
| P2 | **Layered authorization, one functional source.** No layer grants what another denied | ADR-0008; [AUTHORIZATION.md](../architecture/AUTHORIZATION.md) |
| P3 | **Do not reveal existence** on functional denial (404) | `CheckPermission`; partial gap ENG-FIND-017 |
| P4 | **Explicit tenant, no implicit privilege.** Global admin has no tenant access | ADR-0011; [TENANCY.md](../architecture/TENANCY.md) |
| P5 | **Integrity in the database**, not only in the app | composite FKs, CHECKs, triggers; [DATABASE.md](../architecture/DATABASE.md) |
| P6 | **One place checks a password**, with shared atomic counters | `VerifyLoginCredentials`, ADR-0013 |
| P7 | **Privileged credentials are short-lived and re-authenticated** | admin-only privileged tokens, `password.confirm` 5 min |
| P8 | **Limits before work**: body size, UTF-8/NUL, list/string `max:`, per-user and per-tenant quotas | ADR-0013, ADR-0014 |
| P9 | **No network from user-controlled input** (no `$ref` fetch, no outbound HTTP) | `OpenApiParser`, ADR-0013 item 34 |
| P10 | **Auditable, append-only history**, atomic with the operation | `RecordAuditLog`, triggers |
| P11 | **Insecure code is quarantined** in the Security Lab, off by default | ADR-0010 |
| P12 | **Secrets stay out of the repository**; demo and bootstrap credentials come from the environment | `.gitignore`, `config/security.php` |

## 2. Control review by threat

| Threat | Control observed | Status |
|---|---|---|
| Broken authentication | Sanctum hashed tokens with prefix, 7-day global expiry, per-token `expires_at`, inactive owner refused on every request; session regenerate on login, invalidate on logout | CONFIRMED |
| Credential stuffing / brute force | three counters (identity+IP, identity, IP), increment before hash, `Timebox` equalized timing, 429 + `Retry-After` | CONFIRMED (`Security/LoginThrottleTest`) |
| Account enumeration at login | same response for unknown e-mail, inactive account and wrong password | CONFIRMED |
| Privilege escalation | anti-escalation in `UserPolicy`/`ProfilePolicy`; token abilities only narrow; derived tokens capped; privileged accounts cannot mint tokens through the API | CONFIRMED (`PrivilegeEscalationTest`, `TokenAbilityTest`, `PrivilegedTokenBoundaryTest`) |
| IDOR / BOLA | scoped bindings, Policy chain re-check, tenant-scoped validation, composite FKs | CONFIRMED (`TenantIsolationTest`, `ProjectTreeSecurityTest`) |
| Mass assignment | `#[Fillable]` allowlists, DTOs built from `validated()`, tenant/parent not fillable (except memberships, ENG-FIND-009), strict mode outside production | CONFIRMED |
| CSRF | admin in the `web` group with Laravel's CSRF middleware and no exceptions; API is bearer-only and never reads the session | CONFIRMED (`RouteCoverageTest`) |
| XSS | Blade escaped output only (no `{!! !!}` in `resources/views`); CSP, `X-Frame-Options DENY`, `nosniff` in Apache; CSP still allows `'unsafe-inline'` | CONFIRMED; residual risk DOCUMENTED |
| SQL injection | Eloquent/query builder; one static `selectRaw` without interpolation (`Profile.php`); search escapes `%`, `_`, `\` | CONFIRMED |
| Malformed input / 500s | 400 on invalid UTF-8 and NUL; 413 on body size; `max:` everywhere; parser maps errors to 422 without internals | CONFIRMED (`MalformedInputTest`, `InputLimitsTest`) |
| Uploads / path traversal | no multipart upload and no filesystem write; the OpenAPI original is stored in PostgreSQL; the `local` disk is not served | CONFIRMED; DOCUMENTED (FIND-037) |
| SSRF | no outbound HTTP client in `app/`; external `$ref` refused, never fetched | CONFIRMED |
| Insecure deserialization | no `unserialize()`; YAML parsed without PHP objects or custom tags, invalid types rejected | CONFIRMED (FIND-040 resolved) |
| Denial of service | per-user limiter (120/min), import quotas and organization lock, parser ceilings | CONFIRMED; authenticated-route race accepted (ADR-0013 item 20) |
| Sensitive logging | no `Log::` calls in `app/`; audit meta never holds passwords, tokens, documents, notes or scope text; production `LOG_LEVEL=warning` to stderr | CONFIRMED |
| Debug exposure | `APP_DEBUG` defaults to `false`; production forces `"false"`; `display_errors=Off`, `expose_php=Off`, `zend.exception_ignore_args=On` | CONFIRMED |
| Destructive operations | `DB::prohibitDestructiveCommands()` in production; no DELETE in the tenant tree; append-only history | CONFIRMED |
| Demo credentials | demo users only in `local`/`testing`, password from env; bootstrap admin from env, never resets a password | CONFIRMED (FIND-038 resolved) |
| Proxy / client IP | `TRUSTED_PROXIES` required in production compose, never `*` | CONFIRMED |
| Container hardening | read-only root FS, `no-new-privileges`, PID limit, tmpfs `noexec`, scheduler as `www-data` | CONFIRMED (`compose.yaml`) |
| Transport to the database | `DB_SSLMODE` defaults to `prefer` | CONFIRMED; deploy doc asks for `require` when remote |

## 3. Secrets review

Performed without printing any value.

| Check | Result |
|---|---|
| `.env` tracked? | No. Ignored by `.gitignore` (`.env`, `.env.*` with `!.env.example`) and by `.dockerignore` |
| `.env` ever committed? | No. Only `.env.example` appears in history |
| `.env.testing` | Exists locally, ignored, untracked |
| `.env.example` | Secret keys are empty or the literal `null` |
| `docker/stack.env.example` | Secret keys hold placeholders |
| Key-like strings in tracked files (private keys, `base64:` app keys, `napi_` tokens, AWS/GitHub/Slack/Stripe patterns) | None found in the working tree or in history (excluding `vendor/`, `composer.lock`) |
| Key files (`*.pem`, `*.key`, `id_rsa`, …) tracked | None |
| Hardcoded credentials in tests | Barred by `TestCredentialsTest` |
| Historical demo password | A former demo-seed password literal remains in git history and in `docs/findings/README.md` (FIND-038 evidence). Value intentionally redacted. See ENG-FIND-016. History is rewritten only with evidence that it was used in an exposed environment, reused, or is still valid; otherwise rotation and confirmation are preferred (decision 2026-12-06) |
| Credential exposed outside the repo | `docs/security/public-deployment-review.md` asks to rotate a password "shown in the conversation". Whether that rotation happened is UNKNOWN (ENG-FIND-016) |

## 4. Open risks carried into the Engineering System

| Risk | Source | Status |
|---|---|---|
| No MFA for administrator accounts; provoked lockout possible | ADR-0013 item 9, deploy review | DOCUMENTED, accepted until MFA |
| CPF stored with a hash that is reversible by brute force | FIND-008 | OPEN, deferred; blocker for any CPF feature |
| Security Lab personas are administrable accounts | FIND-024 | OPEN, deferred; lab off in production |
| Remaining part of FIND-020 (manual 404 in IAM `index`/`show`) | FIND-020 | OPEN (partial) |
| 404 bodies distinguish "no permission" from "no such resource" | ENG-FIND-017 | OPEN, **priority security hardening** (Engineering Owner, 2026-12-06); not fixed yet |
| Read isolation relies on application code (no RLS) | ADR-0012 | DOCUMENTED, P12 candidate |
| CSP `'unsafe-inline'` | deploy review | DOCUMENTED |
| No gate blocks production; migrations auto-run. Residual of the CI model: a pull request able to modify the workflow or gate definitions can attempt to neutralize the `Quality gates` check | ENG-FIND-001 (resolved 2026-12-09), ENG-FIND-002 | OPEN for production: no deploy depends on CI; direction for migrations decided 2026-12-06 (explicit release step), infrastructure unchanged (ENG-FIND-002). Integration into `main` is gated since 2026-12-09: the repository ruleset "Quality Gate Rules" requires a pull request and the `Quality gates` check from GitHub Actions ([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)), with no bypass actor, so it applies to administrators too. This is as read with `gh` on 2026-12-09: the ruleset lives outside the repository and holds only while it stays active as recorded; re-read it with `gh` before relying on ENFORCED. It requires 0 approvals: the Engineering Owner, working alone, cannot approve their own pull request, so review before merge is a process rule, not a GitHub control. The strict up-to-date policy is off: a pull request tested against an older `main` can be merged, and the push run on `main` reports the merged result afterwards without blocking anything. **Residual, accepted by the Engineering Owner on 2026-12-07 and kept in this row after ENG-FIND-001 is resolved:** the required check protects normal integration against failing gates, but a `pull_request` run executes the PR's own workflow, gate definitions, tests and code, so a pull request able to modify the workflow or gate definitions can attempt to neutralize the check ([ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact)). The ruleset accepts a `Quality gates` result from any GitHub Actions workflow, including one the pull request adds (GitHub behavior, not demonstrated in this repository). The CI is not protection against a malicious change to its own gate definitions; that rests on the Engineering Owner's review of every PR. No technical mitigation in PLATFORM-01 |
| Backup and restore are outside the repository | deploy review | DOCUMENTED, operator responsibility, UNKNOWN status |

## 5. Security rules for agents (restating existing decisions)

1. Never add a route without the layers checked by `RouteCoverageTest`.
2. Never test a role, a profile slug or an e-mail to authorize outside the
   IAM/Tenancy domain methods.
3. Never read or write tenant data without the organization scope.
4. Never fetch a remote resource from user input before the P10 egress ADR.
5. Never add insecure behavior outside `app/Domain/Security` use cases, and
   never weaken a real model for the lab (ADR-0010).
6. Never print, copy or commit a secret value; report its location only.
7. Any change to authentication, tenancy or the layer order is an escalation
   (ENG-006).
8. A change touching authentication, authorization, tenancy, credentials,
   secrets, security-sensitive input, error contracts or the Security Lab is
   at least R3 and needs Security Assurance
   ([RISK_MATRIX.md](RISK_MATRIX.md), [GOVERNANCE.md §7.2](GOVERNANCE.md#72-security-assurance)).
