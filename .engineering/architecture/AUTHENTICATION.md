# NAPI — Authentication

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels).
> Decisions: ADR-0003 (Sanctum), ADR-0009 (session and bearer adapters),
> ADR-0013 (credential protection, privileged accounts). Changing the
> authentication strategy requires human approval (Constitution ENG-006).

## 1. Mechanisms

| Adapter | Guard / mechanism | Credential | Lifetime | Evidence |
|---|---|---|---|---|
| REST API `/api/v1` | `auth:sanctum`, personal access tokens | `Authorization: Bearer napi_…`, stored as SHA-256 hash in `personal_access_tokens` | global 7 days (`config/sanctum.php` `expiration`), plus per-token `expires_at` | CONFIRMED |
| Admin `/admin` | `web` session guard, Eloquent `users` provider | session cookie (`database` driver), CSRF | 120 min (`SESSION_LIFETIME`) | CONFIRMED |

The two adapters are **independent** (ADR-0009, CONFIRMED):

- the web login does not issue a token, the web logout does not revoke tokens;
- the API never reads the web session: no `statefulApi()`, no `StartSession`
  on API routes (`RouteCoverageTest`);
- Sanctum's `guard` config is `['web']`, but without a session on the `api`
  group the bearer token is the only working credential on the API (CONFIRMED
  by the route test above; `EnsureTokenAbility` documents that a session
  `TransientToken` would hold every ability).

There is no "remember me" (`User::getRememberTokenName()` returns `''`,
`users` has no `remember_token`), no password reset, no e-mail verification
(`MustVerifyEmail` commented out) and **no MFA** (CONFIRMED by code and
routes; MFA absence DOCUMENTED as residual risk in
`docs/security/public-deployment-review.md`).

## 2. Single credential check

`App\Domain\IAM\Actions\VerifyLoginCredentials` is the only place that checks
a password (CONFIRMED; the P2.5 JUDGE searched for `Hash::check`, `attempt(`,
`validate(`, `once(` and found no other). It is called by:

| Route | Caller |
|---|---|
| `POST /api/v1/auth/login` | `Api\V1\Auth\AuthController::login` |
| `POST /admin/login` | `Web\Admin\Auth\LoginRequest::authenticate` |
| `POST /admin/confirm-password` | `Web\Admin\Auth\ConfirmPasswordRequest::confirm`, called by `ConfirmPasswordController` |

Behavior (CONFIRMED in the Action, DOCUMENTED in ADR-0013 items 1–9):

1. Identity = `sha256(mb_strtolower(email))` (same comparison as `citext`).
2. Three counters shared by all three routes, incremented **before** the
   hash, decided on the value returned by the atomic `RateLimiter::increment()`:

   | Counter | Quota | Reset on success |
   |---|---|---|
   | identity + IP | 5 / 30 min | yes |
   | identity | 20 / hour | no |
   | IP | 100 / hour | no |

3. Over quota: Laravel `Lockout` event, `TooManyLoginAttemptsException`
   (API 429 with `Retry-After`; admin form error).
4. Password checked with `Auth::guard('web')->validate()` including
   `is_active => true`, inside the guard's `Timebox`: unknown e-mail, inactive
   account and wrong password return the same `null` and the same message.
5. Rehash on login when the cost changed.

## 3. API login and tokens

- **Login** (`POST /auth/login`, public, no route throttle; limits are inside
  the Action). Response `200 {user, token}`. The token is created **in the
  controller** with abilities `read`, `write`, `delete` and **no `expires_at`**
  (lives by the global 7 days), with `UserLoggedIn` audited in the same
  transaction (CONFIRMED: `AuthController::login`; ENG-FIND-005).
- **Privileged accounts cannot log in to the API**: after a correct password,
  `PersonalAccessTokenPolicy::issueViaApi` denies (403, no token) any user for
  whom `AdminNavigation::allows()` is true (ADR-0013 items 10–11;
  `Security/PrivilegedTokenBoundaryTest`).
- **Derived tokens** (`POST /tokens`): `TokenStoreRequest` limits abilities to
  a subset of the calling token's abilities and `expires_in_days` to a
  maximum; `IssueAccessToken` caps `expires_at` at the parent token's
  effective expiry and the global ceiling; refused for privileged accounts
  (ADR-0013 items 12, 15, 16).
- **Privileged tokens** are issued only in `/admin/tokens`, behind
  `RequirePassword::using('admin.password.confirm', 300)` (password confirmed
  in the last 5 minutes), with chosen abilities and a lifetime from a fixed
  list (`StoreTokenRequest::LIFETIME_HOURS`); the plain token is shown once in
  the POST response (ADR-0013 items 13–14; `Admin/TokenManagementTest`).
- **Revocation:** `DELETE /tokens/{id}` (own tokens only, 404 otherwise) and
  `/admin/tokens/{token}` through `RevokeAccessToken`; `POST /auth/logout`
  deletes **all** of the user's tokens.
- **Expiry cleanup:** `sanctum:prune-expired --hours=24` daily
  (`routes/console.php`); expired tokens are already refused before pruning.
- **Prefix** `napi_` for secret scanning (`config/sanctum.php`).

## 4. Active-account enforcement

| Point | Rule | Evidence |
|---|---|---|
| Bearer | `Sanctum::authenticateAccessTokensUsing`: valid token **and** owner is a `User` **and** `is_active` | `AppServiceProvider::boot`, `DisabledUserAuthenticationTest` |
| Session | `EnsureUserIsActive` (appended to `web`) logs out and invalidates the session of an inactive user | `bootstrap/app.php` |
| Session | `EnsureUserCanAccessAdmin` (`admin.access`) logs out a user who lost every admin section | `app/Http/Middleware/EnsureUserCanAccessAdmin.php` |
| Deactivation | `DeactivateUser` deletes tokens and sessions; `User::booted` also deletes tokens on `is_active` → false (hygiene) | `app/Domain/IAM/Actions/DeactivateUser.php`, `app/Models/User.php` |
| Soft delete | Soft-deleted users are excluded by the `SoftDeletes` scope on token resolution and route binding | ADR-0008, `docs/architecture/request-lifecycle.md` |

## 5. Admin session

- Login opens a session **only** for an account that passes
  `AdminNavigation::allows()`, checked before `Auth::login`; the session is
  regenerated (`LoginController::store`, `LoginRequest::authenticate`).
- Logout invalidates the session and regenerates the CSRF token.
- Production cookies: `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`
  (overridable), `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`,
  `napi_session` (`compose.yaml`).
- CSRF: Laravel's default `web` group; no exception list found
  (CONFIRMED by search for `validateCsrfTokens` / `except`).

## 6. Rate limiting summary

| Limiter | Scope | Where |
|---|---|---|
| Login counters (3) | all password entries | `VerifyLoginCredentials` |
| `authenticated` | 120/min **per user id**, shared by API and admin | `AppServiceProvider`; `throttle:authenticated` on both groups |
| `api-imports` | 10/hour per user, plus 30/hour per organization only for users holding `api_specifications.import` there | `AppServiceProvider`, ADR-0014 decision 10 |

The authenticated limiter uses Laravel's read-then-increment middleware; the
resulting small overshoot under concurrency is an accepted risk (DOCUMENTED:
ADR-0013 item 20).

## 7. Accounts with special status

| Account | How created | Rule |
|---|---|---|
| Bootstrap administrator | `php artisan napi:bootstrap-admin` (run by `docker/entrypoint.sh`) from `NAPI_BOOTSTRAP_ADMIN_*` | only when no active administrator exists; never resets an existing password (`BootstrapAdministrator`, `BootstrapAdministratorCommandTest`) |
| Demo users (`admin|dev|viewer@napi.dev`) | `UserSeeder` | only in `local` and `testing`; password from `NAPI_SEED_USER_PASSWORD`; refused elsewhere (FIND-038 resolved; `DatabaseSeederTest`) |
| Security Lab personas | `SecurityLabSeeder` | synthetic, inactive, no profile; still administrable accounts (FIND-024, open) |

## 8. What an agent must not assume

- That a valid session authenticates the API, or the reverse.
- That a login token has an `expires_at` (it does not; only the global ceiling applies).
- That `is_active` is checked only at login (it is checked on every bearer
  request and every web request).
- That MFA, password reset or account lockout notification exist (they do not).
