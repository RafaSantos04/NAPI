# NAPI — Authorization

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels).
> Governing decisions: **ADR-0008** (layered model, single functional source),
> ADR-0009 (adapters translate, never decide), ADR-0011 and ADR-0012
> (contextual permissions), ADR-0013 (privileged accounts).
> [GOVERNANCE.md §12](../management/GOVERNANCE.md#12-boundaries-that-must-be-preserved) restates the rule: one architecture, `User::hasPermission()` →
> permission key → Policy/contextual rule → Action; no shortcuts (`is_admin`,
> e-mail lists, slug checks outside the IAM domain).

## 1. Vocabulary as implemented

| Concept | What it is in code | Scope |
|---|---|---|
| Authentication | Who the caller is; account active | [AUTHENTICATION.md](AUTHENTICATION.md) |
| Token ability | `read` / `write` / `delete` on a Sanctum token; limits, never grants | per token |
| Profile | Global role-like bundle (`profiles`), e.g. `admin`, `dev`, `viewer`, custom | global |
| Menu `key` | Global permission identity (`users`, `profiles`, `menus`, `permissions`, `audit-logs`, `security-lab`) | global |
| Global permission | `{menu.key}.{view|create|update|delete}` granted by `menu_profiles.can_*` | global |
| Organization membership | `organization_memberships` row: role + status | one tenant |
| Organization role | `owner` / `manager` / `member` (`OrganizationRole`) | one tenant |
| Contextual permission | Closed catalog `OrganizationPermission` (30 keys), granted by the role of an **active** membership | one tenant |
| Tenant context | `OrganizationContext`, set from the `{organization}` route binding; identifies, never grants | one request |
| Policy | Instance rules, parent chain re-check, anti-escalation, creator rules | per action |
| Domain invariant | State rules under lock in Actions (last admin, last owner, archived ancestor) | per operation |

## 2. The layers

CONFIRMED in `routes/api.php`, `routes/web.php`, middleware and Policies;
DOCUMENTED in ADR-0008.

| # | Layer | Question | Implementation | Denial |
|---|---|---|---|---|
| 1 | Authentication | Who, and active? | `auth:sanctum` + active-owner callback / `auth` + `EnsureUserIsActive` | 401 / redirect |
| 2 | Token capability | May this token do this kind of operation? | `EnsureTokenAbility` from the HTTP method, on every authenticated API route | 403 |
| 2b | Admin entry (session only) | May this user be in `/admin` at all? | `admin.access` → `AdminNavigation::allows()` | logout + redirect |
| 3 | Functional permission | May this actor do X in area Y (globally or in this tenant)? | `permission:{key}.{action}` → `CheckPermission` → `User::hasPermission($key, OrganizationContext::get())` | **404** |
| 4 | Contextual rule | On this instance, for this actor? | Policy via `FormRequest::authorize()`, `$this->authorize()`, or `$user->can()` | 403 (404 on IAM `index`/`show`) |
| 5 | Domain invariant | Does the state stay valid? | Actions under lock | 409 |

Every layer only restricts; none grants what another denied (ADR-0008).

## 3. `User::hasPermission()` — the single functional entry point

CONFIRMED (`app/Models/User.php`):

```text
hasPermission($permission, ?Organization $organization = null)
├─ organization given:
│    user inactive or soft-deleted        → false
│    membership in that organization      → OrganizationMembership::grants()
│        active status AND key in OrganizationPermission AND role grants it
│    no membership                        → false
│    (global profiles, including admin, are NOT consulted)
└─ no organization:
     key must be "{x}.{view|create|update|delete}" → else false
     user holds profile `admin`           → true (any well-formed key, present or future)
     otherwise                            → key ∈ union of the user's profiles' menu_profiles flags
```

Consumers: `CheckPermission`, every Policy, `AdminNavigation` (through
Policies), `GET /menus/tree`, the `api-imports` limiter.

## 4. Global (IAM) authorization

- **Admin superuser.** `User::isAdministrator()` (= holds profile slug
  `admin`) passes every global functional check. It does **not** bypass
  layers 2, 4 (where the Policy says so) and 5, and it has **no** access
  inside tenants (DOCUMENTED ADR-0008 decision 3, ADR-0011, ADR-0012 item 16;
  CONFIRMED `TenantIsolationTest`).
- **System profiles and menus.** Since the ADR-0008 addendum (Phase 4.4),
  only the administrator manages `is_system` profiles and menus;
  `is_system` in input is `prohibited_if` the actor is not admin (422). The
  `admin` profile's matrix is not applicable and its slug is fixed.
- **Anti-escalation** (CONFIRMED `UserPolicy::assignProfiles`,
  `ProfilePolicy::syncMenus`, `User::holdsPermissionsOf`): a non-admin cannot
  change their own profiles, touch administrator accounts, grant/revoke a
  profile carrying permissions they lack, edit the matrix of a profile they
  hold, or grant a flag they lack. Only an admin grants `admin`.
- **Self-protection:** nobody deletes or deactivates themselves (`UserPolicy`).
- **Navigation is a projection.** `AdminNavigation` and `/menus/tree` hide
  links; they are not authorization. Each route keeps its own `permission:`
  and Policy (DOCUMENTED in `AdminNavigation` docblock and ADR-0008 item 7).
- **Privileged account** = `AdminNavigation::allows($user)`; no flag or list.
  Consequences in [AUTHENTICATION.md](AUTHENTICATION.md#3-api-login-and-tokens).
- The `audit-logs` menu key is seeded but no route consumes it (CONFIRMED:
  `MenuSeeder`, no `audit-logs` route). Purpose: UNKNOWN (P8 Audit is planned).

## 5. Contextual (tenant) authorization

Matrix, CONFIRMED by `OrganizationRole::grants()` and the hand-written
expectation table in `tests/Unit/Domain/Tenancy/Enums/OrganizationRoleTest.php`:

| Permission group | owner | manager | member |
|---|---|---|---|
| `organizations.view`, `members.view` | ✓ | ✓ | ✓ |
| `organizations.update`, `members.manage` | ✓ | — | — |
| `{projects,applications,environments,api_specifications}.{view,create,update}` | ✓ | ✓ | ✓ |
| `api_specifications.import` | ✓ | ✓ | ✓ |
| `*.archive` (any record) | ✓ | ✓ | — |
| `*.archive_own` (tree of a Project the membership created) | ✓ | ✓ | ✓ |
| `assessments.{view,create,update}` (P4-T04) | ✓ | ✓ | ✓ |
| `assessments.cancel` (any assessment) | ✓ | ✓ | — |
| `assessments.cancel_own` (an assessment the membership created) | ✓ | ✓ | ✓ |

Rules (CONFIRMED + DOCUMENTED ADR-0011 item 9, ADR-0012 item 14, ADR-0015 item 19):

- The **role is never tested** in controllers, middleware or Policies; only
  permissions are. The only role comparisons are in the Tenancy domain itself
  (`EnsureActiveOrganizationOwnerRemains`, `CreateOrganization`) and enum casts.
- Routes for archive/restore require `*.archive_own` at the middleware layer;
  the Policy then allows `*.archive` (anything) **or** `*.archive_own` plus
  `project.created_by_membership_id === actor's membership id`.
- `assessments.cancel_own` works like `archive_own`, with ownership by
  creator instead of by project: the route requires `assessments.cancel_own`
  (every role holds it), and `AssessmentPolicy::cancel` allows
  `assessments.cancel` (anything) **or** `assessments.cancel_own` plus
  `assessment.created_by_membership_id === actor's membership id`. Approved
  for P4-T04 by Engineering Owner on 2026-12-15 (T2). The catalog has no
  `assessments.start` or `assessments.complete` until the task that exposes
  them (GOVERNANCE.md §6.5).
- Status codes of the assessment routes (Engineering Owner, 2026-12-15, T3,
  resolving the divergence with the literal ADR-0015 item 19): 404 for a
  foreign tenant, a resource outside the scope or a missing functional
  permission; 403 when the contextual Policy denies a resource the caller
  could reach (`cancel_own` on another member's assessment); 409 for an
  invalid state; 422 for validation.
- On a shallow route (`/assessments/{assessment}`, `/api-specifications/{apiSpecification}`)
  the chain the Policy checks is the route's organization only; the rest of
  the chain is held by the Action's locks (`AssessmentLock`, `ProjectTreeLock`)
  and by the composite foreign keys.
- Policies re-check the whole parent chain (`organization_id`, `project_id`,
  `application_id`) even though scoped bindings already did
  (`ApplicationPolicy::isWithin`, `EnvironmentPolicy::isWithin`,
  `ApiSpecificationPolicy::isApplicationWithin`, `AssessmentPolicy::create`).
- Role grants are written as **exclusion lists** (manager/member get every
  catalog key except listed ones). A new key is therefore granted to everyone
  unless excluded; the completeness test
  `the matrix covers every permission in the catalog` forces an explicit
  decision for each new key (ENG-FIND-004).

## 6. Where each Policy is invoked

| Situation | Mechanism | Denial status | Evidence |
|---|---|---|---|
| IAM `index` / `show` (users, profiles, menus) | `$request->user()->can()` manual in controller | 404 `{"message":"Not found."}` | `UserController`, `ProfileController`, `MenuController` |
| Writes with a FormRequest | `FormRequest::authorize()` | 403 | `app/Http/Requests/*` |
| Tenant `show`, archive/restore, deletes, import | `$this->authorize()` in controller | 403 | `ProjectController::show`, `*StatusController`, `ApiSpecificationVersionController` |
| API login / `POST /tokens` (privileged) | `Gate::forUser()->authorize('issueViaApi')` / `TokenStoreRequest::authorize` | 403 | `AuthController`, `PersonalAccessTokenPolicy` |
| Security Lab actor checks | `Gate::forUser($actor)` inside the use case | recorded outcome | ADR-0010 item 5 |
| Self-service (`/auth/*`, `/tokens`, `/menus/tree`, `GET/POST /organizations`) | No permission key; scope is the caller | — | `RouteCoverageTest` self-service allowlists |

Two styles of IAM read denial (manual `can()` → 404) versus tenant read
denial (`authorize()` → 403 after the 404 of layer 3) coexist; FIND-020's
remaining part is still open (ENG-FIND-007).

## 7. Registration of Policies

Eleven Policies are registered explicitly with `Gate::policy()` in
`AppServiceProvider`. `ApiSpecificationPolicy` is not registered there and
resolves through Laravel's Policy auto-discovery (CONFIRMED; its tests pass).
Two mechanisms coexist (ENG-FIND-008).

## 8. Guardrails that enforce the model

| Guardrail | What it proves | Evidence |
|---|---|---|
| `RouteCoverageTest` | Every API route (but login) has `auth:sanctum`, `token.ability`, `throttle:authenticated`; every non-self-service route has `permission:`; every tenant route has `organization.context`; nested tenant bindings are scoped; no DELETE in the project tree; every admin route has `web`, `auth`, `admin.access` and `permission:` unless allowlisted | `tests/Feature/Security/RouteCoverageTest.php` |
| `AuthorizationMatrixTest`, `PrivilegeEscalationTest`, `TokenAbilityTest`, `PrivilegedTokenBoundaryTest` | Matrix, escalation, ability, privileged-token rules with real bearer tokens | `tests/Feature/Security/*` |
| `TenantIsolationTest`, `ProjectTreeSecurityTest` | Cross-tenant 404s, mixed-tenant URLs, role of the URL's organization, admin without membership | `tests/Feature/Tenancy`, `tests/Feature/Security` |
| `OrganizationRoleTest` | Explicit expectation per role × permission and catalog completeness | `tests/Unit/Domain/Tenancy/Enums` |

Tests authenticate with **real Sanctum tokens** (`asToken()`, `tokenFor()` in
`tests/Pest.php`) because `actingAs()` would attach a `TransientToken` that
bypasses abilities. `actingAs()` appears only in admin/IAM tests that use the
session adapter or do not exercise abilities (CONVENTION; 215 occurrences,
none in tenant-domain tests).

## 9. Searched and not found

During the audit (CONFIRMED by search; Constitution ENG-003 relevance):

- no `is_admin` flag, no e-mail allowlist, no `Gate::before` override;
- no profile-slug check outside the IAM domain (`isAdministrator()` is the
  IAM method; its uses are in IAM Policies, IAM Actions and IAM FormRequests);
- no role check (`OrganizationRole::…`) in controllers, middleware or Policies;
- no API route without `permission:` outside the documented self-service list;
- no controller that writes a model directly, except the API logout and the
  login token creation (ENG-FIND-005).

## 10. Rules an agent must keep

1. A new route declares `permission:{key}.{action}` unless it is truly
   self-service, and then the self-service allowlist in `RouteCoverageTest`
   must be changed consciously (human review: it widens access).
2. A new tenant permission goes into `OrganizationPermission` **and** into the
   explicit matrix of `OrganizationRoleTest`; who gets it is a product
   decision (Constitution ENG-007).
3. Policies receive the route models and re-check the parent chain.
4. Functional denial is 404, contextual 403, invariant 409 (ADR-0008, ADR-0009).
5. Never authorize by role, slug, e-mail or flag outside the IAM/Tenancy
   domain methods.
