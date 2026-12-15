# NAPI — Architecture

> Engineering System baseline, produced by the bootstrap audit of 2026-12-06
> against commit `a71995c` (branch `main`).
> Authority: Level 6, an engineering architecture map
> ([GOVERNANCE.md §2](../management/GOVERNANCE.md#2-authority-hierarchy)),
> subordinate to [ENGINEERING_CONSTITUTION.md](../constitution/ENGINEERING_CONSTITUTION.md).
> ADRs in `docs/architecture/decisions/` remain the record of decisions; this
> file maps them to the code and does not replace them.

## Evidence labels

Every relevant statement carries one label.

| Label | Meaning |
|---|---|
| **CONFIRMED** | Sustained by code and/or tests read during the audit |
| **DOCUMENTED** | Explicitly recorded in an ADR or in `docs/` |
| **CONVENTION** | Recurring pattern observed in several areas, not written as a rule |
| **INCONSISTENT** | More than one approach to the same problem |
| **TECH-DEBT** | Works, with an evident debt or risk |
| **UNKNOWN** | Not enough evidence; never a rule |

Findings referenced as `ENG-FIND-xxx` are in
[ENGINEERING_FINDINGS.md](../management/ENGINEERING_FINDINGS.md). Findings
referenced as `FIND-xxx` are the project's pre-existing register in
`docs/findings/README.md`.

---

## 1. What the system is

NAPI is a Laravel backend for an **API security validation platform** for
development teams and software houses (DOCUMENTED: `docs/product/vision.md`,
`docs/README.md`). Today it is:

- a **versioned REST API** (`/api/v1`) authenticated by Sanctum bearer tokens
  (CONFIRMED: `routes/api.php`);
- a **server-rendered Blade back office** (`/admin`) authenticated by the
  `web` session guard (CONFIRMED: `routes/web.php`);
- a **controlled Security Lab** inside the back office, off by default
  (CONFIRMED: `config/security.php`, `EnsureSecurityLabEnabled`);
- a **public landing page** at `/` (CONFIRMED: `routes/web.php`, `welcome` view).

Product phase at audit time: **P4 Assessments in progress** (T01 to T04: the
`assessments` table, model and enum, the transition Actions, and the create,
list, show, update and cancel routes with `assessments.*` permissions;
`start` and `complete` have no route). DOCUMENTED: `docs/product/phases/p4-assessments.md`;
CONFIRMED: `app/Models/Assessment.php`, `routes/api.php` (five `assessments` routes).
Since P4-T03 (2026-12-13): internal transition Actions and the history
trigger, still with no route or permission (DOMAIN_MODEL.md §3.5).

There is **no** customer frontend, no job/queue usage, no file storage, no
outbound network call, no billing (CONFIRMED by search: no `ShouldQueue`,
`Storage::`, `Http::`, Guzzle or `file_get_contents` in `app/`).

## 2. Stack and runtime

| Item | Value | Evidence | Label |
|---|---|---|---|
| PHP | `^8.4.27`, Composer platform pinned to 8.4.27; image `php:8.4.27-apache-bookworm` | `composer.json`, `Dockerfile` | CONFIRMED |
| Framework | Laravel `^13.17` (docs record 13.42 installed) | `composer.json`, `docs/product/current-state.md` | CONFIRMED / DOCUMENTED |
| App structure | Laravel 11+ style: `bootstrap/app.php`, no HTTP/Console Kernel, single `AppServiceProvider` | `bootstrap/app.php`, `bootstrap/providers.php`, ADR-0001 | CONFIRMED |
| Database | PostgreSQL in every environment, tests included (`napi_test`) | `phpunit.xml`, `compose.yaml`, ADR-0002 | CONFIRMED |
| DB extension | `citext` (users.email) | migration `0000_00_00_000000_enable_citext_extension.php` | CONFIRMED |
| Auth (API) | Laravel Sanctum `^4.0`, personal access tokens | `composer.json`, `config/sanctum.php`, ADR-0003 | CONFIRMED |
| Auth (admin) | `web` session guard, Eloquent provider | `config/auth.php`, ADR-0009 | CONFIRMED |
| YAML | `symfony/yaml ~8.1` (OpenAPI import) | `composer.json`, ADR-0014 | CONFIRMED |
| Cache store | `database` (default and production) | `config/cache.php`, `compose.yaml` | CONFIRMED |
| Session | `database` driver, 120 min, encrypted, secure, httpOnly, `lax` in production | `compose.yaml`, `config/session.php` | CONFIRMED |
| Queue | Config default `database`; **`sync` in production and tests**; no jobs exist | `config/queue.php`, `compose.yaml`, `phpunit.xml` | CONFIRMED |
| Scheduler | One task: `sanctum:prune-expired --hours=24` daily, run by `schedule:work` under supervisord | `routes/console.php`, `docker/supervisord.conf` | CONFIRMED |
| Broadcasting | Not used (`null` in tests; no broadcast events) | `phpunit.xml`, code search | CONFIRMED |
| Storage | No application use of `Storage`; OpenAPI originals are stored in PostgreSQL | code search, ADR-0014 decision 5 | CONFIRMED |
| Frontend (admin) | Blade + plain CSS in `public/css`; Vite 8 + Tailwind 4 declared in `package.json` | `resources/views`, `package.json` | CONFIRMED |
| Tests | Pest `^4.7` on PHPUnit `^12.5` | `composer.json`, `tests/Pest.php` | CONFIRMED |
| Static analysis | Larastan `^3.12`, level 6, `app/` only | `phpstan.neon` | CONFIRMED |
| Formatting | Pint, preset `laravel` | `pint.json` | CONFIRMED |
| Dev tooling | Laravel Boost (`require-dev`), not a runtime dependency | `composer.json`; [GOVERNANCE.md §2.2](../management/GOVERNANCE.md#22-generated-tool-guidance) | CONFIRMED |
| Container | Single image: Apache + `schedule:work` under supervisord; read-only FS | `Dockerfile`, `compose.yaml` | CONFIRMED |
| CI/CD | **CI for the quality gates only**: GitHub Actions workflow `CI`, job and check `Quality gates`, runs `composer lint` → `composer analyse` → `composer test` on `php:8.4.27-cli-bookworm` with an ephemeral `postgres:17`, on pull requests to and pushes to `main`. **No CD**: no image build, release or deploy automation; no active git hook | `.github/workflows/ci.yml`, [ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md) (Accepted) | CONFIRMED (file); ENFORCED for integration into `main` since 2026-12-09: `Quality gates` is a required check (repository ruleset "Quality Gate Rules"), within the limit in ADR-0016 Security Impact (ENG-FIND-001, resolved) |

## 3. Top-level structure

```text
app/
├── Domain/{IAM,Tenancy,Projects,ApiInventory,Assessments,Security}/
│   ├── Actions/        use cases: static execute(), DB::transaction, Auditable event
│   ├── Enums/          closed sets (cast in model, CHECK in PostgreSQL)
│   ├── Exceptions/     domain refusals rendered as 409/422
│   └── *.php           invariants and helpers (EnsureActive*Remains, ProjectTreeLock,
│                       OrganizationContext, AuditContext, OpenApiParser)
├── DTOs/               readonly DTOs built from validated FormRequests (flat namespace)
├── Events/             domain facts; most implement Events\Contracts\Auditable
├── Listeners/          RecordAuditLog (only listener)
├── Exceptions/         LastActiveOrganizationOwnerException (only one outside Domain)
├── Http/
│   ├── Admin/AdminNavigation.php   admin sections and the "privileged account" rule
│   ├── Controllers/Api/V1/         REST adapter
│   ├── Controllers/Web/Admin/      Blade adapter
│   ├── Middleware/                 8 custom middleware
│   ├── Requests/                   FormRequests (flat; Auth/ and Web/Admin/ sub-namespaces)
│   └── Resources/                  JSON contract
├── Models/             Eloquent models (+ Concerns: Archivable, SearchableByName)
├── Policies/           12 Policies
├── Rules/Slug.php
└── Providers/AppServiceProvider.php
```

Patterns that **do not exist** in the codebase (CONFIRMED by search):
Services, Repositories, Jobs, Notifications, Observers (one `booted()` hook on
`User` and `AuditLog`), Query objects, Value Objects beyond `AuditContext` and
`OpenApiDocument`, interfaces beyond `Events\Contracts\Auditable`. Their
absence is deliberate (DOCUMENTED: `docs/architecture/project-structure.md`,
"Regra de engenharia"; [GOVERNANCE.md §5](../management/GOVERNANCE.md#5-engineering-gate-and-abstraction)).

## 4. Bounded areas and boundaries

Detailed in [DOMAIN_MODEL.md](DOMAIN_MODEL.md). Summary:

| Area | Scope | Tenant-aware |
|---|---|---|
| IAM | Global users, profiles, menus (permission keys), tokens, audit | No (global) |
| Tenancy | Organization, Membership, request organization context | Defines the tenant |
| Projects | Project → Application → Environment | Yes |
| ApiInventory | ApiSpecification → ApiSpecificationVersion → ApiEndpoint | Yes |
| Assessments | Assessment (schema, internal transitions and API, P4 in progress) | Yes |
| Security (Lab) | Synthetic IDOR / Mass Assignment demonstrations | No (global, flag-gated) |
| Audit | `audit_logs` written from domain events | Optional `organization_id` |

Hard boundaries (CONFIRMED + DOCUMENTED):

1. **Two adapters, one domain** (ADR-0009). API controllers and admin
   controllers call the same Actions and Policies; the Blade area never calls
   the API over HTTP. Evidence: both controller trees call the same
   `*::execute` Actions (e.g. `CreateUser`, `IssueAccessToken`).
2. **The API never reads the web session.** `statefulApi()` is not enabled;
   `RouteCoverageTest › never reads the web session on API routes` enforces it.
3. **The tenant is explicit in the URL** (`/organizations/{organization}/...`)
   and resolved per request; it never lives in the token, user or session
   (ADR-0011). See [TENANCY.md](TENANCY.md).
4. **Security Lab code is confined** to `app/Domain/Security` use cases, on
   synthetic data, behind a flag that defaults to off (ADR-0010).
5. **The global admin profile does not enter tenants.** `User::hasPermission()`
   with an organization ignores profiles entirely (CONFIRMED:
   `app/Models/User.php`; `TenantIsolationTest › does not let the global
   administrator bypass organization membership`).

## 5. Request → domain → persistence

API order (CONFIRMED in `bootstrap/app.php`, `routes/api.php`,
`RouteCoverageTest`; DOCUMENTED in `docs/architecture/request-lifecycle.md`):

```text
global: ValidatePathEncoding (Laravel) ............................ 400
api group: LimitRequestBodySize:65536 → RejectInvalidUtf8 ......... 413 / 400
auth:sanctum (+ active-owner callback) ............................ 401
SubstituteBindings (scoped under organizations) ................... 404
token.ability (GET→read, POST/PUT/PATCH→write, DELETE→delete) ..... 403
throttle:authenticated (120/min per user) ......................... 429
organization.context (tenant routes only) ......................... —
permission:{key}.{action} → User::hasPermission() ................. 404
FormRequest::authorize() → Policy / $this->authorize() ............ 403 (404 on IAM index/show)
FormRequest::rules() .............................................. 422
Controller → DTO::from($request) → Action::execute(..., AuditContext)
  DB::transaction { locks → invariants → write → event(Auditable) → RecordAuditLog }
  domain exception ................................................ 409 / 422
API Resource ...................................................... 200 / 201
```

The admin area uses the same chain with `web` (session, CSRF), `auth`,
`throttle:authenticated`, `admin.access`, `permission:` and Policies; denials
become an HTML 404, a 403, or a redirect with a flash message (CONFIRMED:
`routes/web.php`, `CheckPermission`).

The middleware order above is Laravel's priority order after
`gatherRouteMiddleware()`; binding runs before `token.ability`, so an unknown
ULID answers 404 before the ability check (DOCUMENTED:
`docs/architecture/request-lifecycle.md`).

## 6. Main patterns

| Pattern | Rule as observed | Evidence | Label |
|---|---|---|---|
| Action per use case | `final`-less class, `public static function execute(...)`, no container injection | all 42 files in `app/Domain/*/Actions` have a static `execute` | CONFIRMED, DOCUMENTED (ADR-0007) |
| Transaction per Action | Every Action wraps its writes in `DB::transaction` | 41 of 42; the exception, `VerifyLoginCredentials`, writes only cache counters | CONFIRMED |
| Audit by event | Writes dispatch an `Auditable` event inside the transaction; `RecordAuditLog` inserts one row synchronously | `app/Listeners/RecordAuditLog.php`, ADR-0005, `AuditIntegrityTest` | CONFIRMED |
| DTO at the boundary | Actions receive DTOs or scalars plus `AuditContext`, never `Request` | `app/DTOs/*` (`from(FormRequest)`); exception: `VerifyLoginCredentials` takes `Request` for the IP | CONFIRMED, one exception |
| FormRequest authorizes + validates | `authorize()` calls the Policy with route models; controllers without a FormRequest call `$this->authorize()` | `app/Http/Requests/*`, `ProjectController::show` | CONFIRMED |
| Thin controllers | No controller persists models directly, except the API logout (`$user->tokens()->delete()`) and the login token creation | search in `app/Http/Controllers` | CONFIRMED, see ENG-FIND-005 |
| Models | ULID primary keys (`HasUlids`), PHP attributes `#[Fillable]`/`#[Hidden]`, `casts()` method | every app model | CONFIRMED, CONVENTION |
| Strict models outside production | `Model::shouldBeStrict(! isProduction())` | `AppServiceProvider::boot` | CONFIRMED |
| Destructive DB commands blocked in production | `DB::prohibitDestructiveCommands(isProduction())` | `AppServiceProvider::boot` | CONFIRMED |
| Integrity in PostgreSQL | composite FKs, CHECKs, triggers for immutability/append-only | migrations; see [DATABASE.md](DATABASE.md) | CONFIRMED |
| Archive, never delete (tenant tree) | `archived_at` + explicit archive/restore Actions; no DELETE route | `Archivable`, `RouteCoverageTest › never deletes records of the project tree` | CONFIRMED |
| Engineering Gate | Before creating a class/table/abstraction: needed? exists? framework solves? (+ Security Lab question) | [GOVERNANCE.md §5](../management/GOVERNANCE.md#5-engineering-gate-and-abstraction), `docs/architecture/project-structure.md`, phase reports | DOCUMENTED |
| Generalize after two cases | Abstraction Review in the phase report; never abstract in the same phase | same sources; e.g. P3 review kept Policies specific | DOCUMENTED |
| Comments | Short inline comments explaining *why* | codebase; [GOVERNANCE.md §2.2](../management/GOVERNANCE.md#22-generated-tool-guidance) | CONVENTION, DOCUMENTED |

**Where a new business rule goes** (CONFIRMED by every domain since P1): in an
Action under `app/Domain/<Area>/Actions`, inside its `DB::transaction`, after
locking the rows it depends on, raising a domain exception (rendered 409) on
violation, and dispatching an `Auditable` event. Authorization rules about the
actor and the instance go to the Policy. Structural guarantees that must hold
outside Eloquent go to PostgreSQL (FK, CHECK, trigger). Validation of input
shape goes to the FormRequest. Controllers only translate.

## 7. Exceptions and HTTP mapping

CONFIRMED in `bootstrap/app.php`:

- JSON rendering for `api/*` or `expectsJson()`;
- domain refusals are `dontReport`ed: `LastActiveAdministratorException`,
  `LastActiveOrganizationOwnerException`, `{Project,Application,Environment}LifecycleException`,
  `ApiSpecificationLifecycleException`, `AssessmentLifecycleException`,
  `ApiImportInProgressException` (409),
  `OpenApiParseException` (422), `TooManyLoginAttemptsException` (429);
- framework mapping: `AuthorizationException` 403, `ModelNotFoundException`
  404, `ValidationException` 422, `PostTooLargeException` 413,
  `BadRequestHttpException` 400.

## 8. Important dependencies between components

- `User::hasPermission()` is the single functional-permission entry point for
  middleware, Policies, admin navigation and the menu tree (ADR-0008, ADR-0011).
- `AdminNavigation::allows()` defines both "may enter /admin" and "is a
  privileged account" (refused at API login and `POST /tokens`)
  (ADR-0013 items 10–12; `PersonalAccessTokenPolicy`).
- `VerifyLoginCredentials` is the only place that checks a password, for API
  login, admin login and admin password confirmation (ADR-0013 item 1).
- `ProjectTreeLock` defines the lock order for every write below a Project.
- `AuditContext` (in `Domain/IAM`) is used by every domain (ENG-FIND-011).
- `OrganizationContext` is a scoped singleton (`AppServiceProvider::register`).

## 9. Known gaps (summary)

See [ENGINEERING_FINDINGS.md](../management/ENGINEERING_FINDINGS.md). The ones
that shape the architecture most: migrations run
automatically at container start (ENG-FIND-002), no async infrastructure yet
(ENG-FIND-012), stale parts of `docs/architecture` (ENG-FIND-010).
