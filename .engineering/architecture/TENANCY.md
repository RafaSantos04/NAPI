# NAPI — Tenancy and the Organization Boundary

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels).
> Governing decisions: **ADR-0011** (Organization as tenant, explicit context,
> no Global Scope), **ADR-0012** (structural tenant integrity in PostgreSQL),
> ADR-0014 (shallow routes), ADR-0015 (assessments, *Proposed*).
> Changing the tenancy strategy requires human approval (Constitution ENG-006).
> Ambiguity in a tenant decision is resolved by denial (Constitution ENG-003).

## 1. Model

| Element | Implementation | Label |
|---|---|---|
| Tenant | `Organization` (`organizations`: ULID, `name`, unique `slug`, timestamps). No status, no deletion, no soft delete | CONFIRMED, DOCUMENTED ADR-0011 item 2 |
| Identity | `User` is **global**; login, tokens and sessions carry no organization | CONFIRMED, ADR-0011 item 1 |
| Link | `OrganizationMembership`: ULID, `organization_id`, `user_id`, `role` (`owner|manager|member`), `status` (`active|disabled`); unique (organization, user); `organization_id` and `user_id` immutable by trigger | CONFIRMED |
| Removal | `RemoveOrganizationMember` sets `disabled`; rows and audit stay; reactivation is an update | CONFIRMED, ADR-0011 item 12 |
| Last owner | At least one owner with active membership and active, non-deleted user; enforced under `FOR UPDATE` on the Organization row, also when a user is deactivated or deleted globally | CONFIRMED (`EnsureActiveOrganizationOwnerRemains`, `OrganizationOwnerInvariantTest`) |
| Invitations | Do not exist; only existing users are added | DOCUMENTED ADR-0011 item 4 |
| Back office | `/admin` is global and has **no** organization context | DOCUMENTED ADR-0011 item 7; CONFIRMED (no tenant route in `routes/web.php`) |

## 2. How the active organization is determined

**Only from the URL.** CONFIRMED in `routes/api.php` and
`ResolveOrganizationContext`:

1. Tenant routes live under `/api/v1/organizations/{organization}` with
   `->middleware('organization.context')->scopeBindings()`.
2. `SubstituteBindings` resolves `{organization}` (404 if unknown).
3. `ResolveOrganizationContext` puts the bound `Organization` into the scoped
   singleton `OrganizationContext` and **clears it in `finally`**. It throws
   `LogicException` if binding did not run or if a different organization is
   already set.
4. `CheckPermission` passes `OrganizationContext::get()` to
   `User::hasPermission()`. With a context, the decision comes only from the
   user's membership **in that organization**.

There is no "current organization" stored in the user, the token, the session
or a header (DOCUMENTED ADR-0011 items 5–6 and alternatives). Switching
organization means calling another URL.

Non-tenant listing: `GET /organizations` returns only organizations where the
caller has an **active** membership (`OrganizationController::index`,
`whereHas` on memberships).

## 3. How resources are bound to an organization

Every tenant-aware table carries `organization_id NOT NULL` even when the
parent implies it (CONFIRMED in migrations; DOCUMENTED ADR-0012 item 1):

| Table | Parent reference | Immutable columns (trigger) |
|---|---|---|
| `organization_memberships` | `organization_id` FK | `organization_id`, `user_id` |
| `projects` | `organization_id` FK; `(organization_id, created_by_membership_id)` → memberships | tenant, creator |
| `applications` | `(organization_id, project_id)` → `projects(organization_id, id)` | `organization_id`, `project_id` |
| `environments` | `(organization_id, application_id)` → `applications`; `(organization_id, responsible_membership_id)` → memberships | `organization_id`, `application_id` (responsible is mutable by design) |
| `api_specifications` | `(organization_id, application_id)` → `applications` | `organization_id`, `application_id` |
| `api_specification_versions` | composite FKs to specification and importer membership | append-only (no UPDATE/DELETE) |
| `api_endpoints` | composite FK to version | append-only |
| `assessments` | composite FKs: `(org, application, environment)`, `(org, application, specification)`, `(specification, version)`, memberships | links immutable; no DELETE |
| `audit_logs` | `organization_id` nullable, `SET NULL` | append-only |

Mechanics (CONFIRMED):

- each parent declares `UNIQUE(organization_id, id)` as composite-FK target;
- composite FK columns are `NOT NULL` (with `MATCH SIMPLE`, a null disables
  the check — ADR-0012 item 3); assessment membership columns are nullable
  until the transition that fills them, governed by CHECKs;
- `napi_prevent_tenant_reassignment(cols...)` (`BEFORE UPDATE`) freezes the
  listed columns;
- tenant and parent are **not** in `#[Fillable]` for Project, Application,
  Environment, ApiSpecification, Assessment; Actions set them from the route
  models (`$organization->projects()->make(...)`, `associate()`).
  Exception: `OrganizationMembership` has `organization_id` and `user_id`
  fillable (ENG-FIND-009).

## 4. How queries are isolated

There is **no Global Scope and no Row Level Security** (DOCUMENTED ADR-0011
item 11, ADR-0012 item 7; CONFIRMED: no `addGlobalScope`, no RLS statements).
Isolation is explicit and layered:

| Mechanism | Where | Label |
|---|---|---|
| Lists start from the tenant relation | `$organization->projects()`, `$project->applications()`, `$apiSpecification->versions()`, `$version->endpoints()` | CONFIRMED in every tenant `index` |
| Scoped route binding | `scopeBindings()` on the tenant group; `Organization::projects()` and `Organization::apiSpecifications()` resolve the first child; every nested parameter is scoped to its parent | CONFIRMED; `RouteCoverageTest › scopes every nested tenant binding to its parent` |
| Functional permission with context | `permission:` → membership in the URL's organization | CONFIRMED |
| Policy chain re-check | Policies compare `organization_id`/`project_id`/`application_id` of every bound model | CONFIRMED |
| Validation rules scoped by tenant/parent | `Rule::unique(...)->where('organization_id'|'project_id'|'application_id', ...)`, `Rule::exists('organization_memberships')->where('organization_id', ...)->where('status', 'active')` | CONFIRMED (`app/Http/Requests/*`) |
| Actions lock within the tenant | `whereBelongsTo($organization)` in `ProjectTreeLock` and Archive/Restore Actions | CONFIRMED |
| Database | composite FKs + immutability triggers | CONFIRMED (`*IntegrityTest` use direct SQL) |

**Consequence for agents:** any new query on tenant data must start from an
organization-scoped relation or an explicit `whereBelongsTo($organization)`.
A bare `Model::query()`/`find()` on a tenant table is a defect unless it is
immediately constrained to the organization (ENG-003: deny when unsure).

## 5. Organization A user → Organization B resource

What stops each variant (CONFIRMED by code; test evidence in brackets):

| # | Attempt | Stopped by | Result |
|---|---|---|---|
| 1 | URL with organization B, user has no membership in B | `CheckPermission` → `hasPermission(…, B)` false | 404 [`TenantIsolationTest`, `ProjectTreeSecurityTest › returns 404 on every tree route to users without an active membership`] |
| 2 | URL with organization A, child id belonging to B | scoped binding through A's relation | 404 [`TenantIsolationTest › denies an authenticated user who substitutes another organization id`] |
| 3 | Member of both A and B mixes ids in one URL | scoped bindings (each child under its URL parent) + Policy chain | 404 [`ProjectTreeSecurityTest › returns 404 when a member of two organizations mixes their resources in one URL`] |
| 4 | Shallow route `/organizations/A/api-specifications/{spec of B}` or `/organizations/A/assessments/{assessment of B}`, or a version/inventory under another spec | `Organization::apiSpecifications()` and `Organization::assessments()` bindings; version scoped to spec | 404 [`ProjectTreeSecurityTest › … read under another organization or specification`, `ApiEndpointTest › finds a version only under its own specification`] |
| 5 | Body carries `organization_id`, `project_id`, creator or lifecycle fields | not fillable; Actions take tenant and parent from the route | ignored [`ProjectTreeSecurityTest › ignores tenant, parent, creator and lifecycle fields sent to PATCH`] |
| 6 | Responsible membership id from another tenant | `Rule::exists(...)->where('organization_id', …)` + composite FK | 422 / DB error [`EnvironmentTest`, `EnvironmentIntegrityTest`] |
| 7 | Membership disabled while a token is valid | `OrganizationMembership::grants()` requires `active` | 404 on next request [`TenantIsolationTest › switches organization by route and invalidates a disabled context`] |
| 8 | Global administrator without membership | organization branch of `hasPermission()` ignores profiles | 404 [`TenantIsolationTest › does not let the global administrator bypass organization membership`] |
| 9 | Strongest role elsewhere applied here | permission evaluated with the URL's organization only | denied [`ProjectTreeSecurityTest › applies the role of the organization in the URL, not the strongest one`] |
| 10 | Drain B's import quota from outside | `api-imports` org limit counted only for users with `api_specifications.import` in that organization | own quota only, 404 [ADR-0014 decision 10] |
| 11 | Write across tenants bypassing Eloquent (tinker, SQL) | composite FK (`23503`) and triggers | refused [`*IntegrityTest`, `AssessmentIntegrityTest`] |

## 6. Audit and tenancy

- Tenant events call `AuditContext::forOrganization($organization->id)`,
  so `audit_logs.organization_id` is filled; global and Security Lab events
  keep it null (DOCUMENTED ADR-0011 item 15; CONFIRMED e.g. `CreateProject`).
- `audit_logs` rejects UPDATE/DELETE in the model and in PostgreSQL.
- There is no tenant-facing audit read API yet (P8 planned).

## 7. Background work and tenancy

There are no jobs. ADR-0011 item 17 already decides the rule for the first
one: carry `organization_id` explicitly, resolve the Organization in the
worker, establish a new `OrganizationContext`, never inherit HTTP context.
`OrganizationContext` is registered with `scoped()` so it resets per request
or job. This rule is DOCUMENTED but **untested** until a job exists
(ENG-FIND-012).

## 8. Known limits

- Read isolation depends on application code only (no RLS); RLS is listed
  as a P12 defense-in-depth candidate (DOCUMENTED ADR-0012 alternatives).
- Tenant routes are nested up to `/projects/{project}/applications/{application}/environments/{environment}`;
  new aggregates under an Application use shallow routes (ADR-0014 decision 8,
  ADR-0015 item 20).
- No organization-level customization of roles (DOCUMENTED, intentional).
- The admin back office cannot operate on organizations (DOCUMENTED).

## 9. Checklist for any new tenant-aware feature

Derived from ADR-0011/0012/0014/0015 and the current guardrails; it restates
existing decisions and adds none.

1. Table: `organization_id NOT NULL`, composite FK to the parent's
   `(organization_id, id)`, `UNIQUE(organization_id, id)` if it will be a
   parent, `napi_prevent_tenant_reassignment(...)` trigger, `restrict` FKs.
2. Model: tenant and parent out of `#[Fillable]`.
3. Route: under `organizations/{organization}`, inheriting
   `organization.context` and `scopeBindings()`; `permission:` with a key from
   `OrganizationPermission`.
4. Permission: new keys added to the enum **and** to the explicit matrix in
   `OrganizationRoleTest` (human decision on who gets them).
5. Policy: receives the route models, re-checks the chain.
6. Action: locks top-down via `ProjectTreeLock` when under the project tree,
   queries with `whereBelongsTo($organization)`, audits with
   `forOrganization()`.
7. Tests: foreign-tenant 404, mixed-tenant URL 404, disabled membership,
   global admin without membership, direct-SQL integrity.
