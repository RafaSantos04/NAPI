# NAPI — Database Conventions

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels).
> Table-by-table reference: `docs/database/schema.md` (not repeated here).
> Decisions: ADR-0002 (PostgreSQL, ULID, citext, jsonb, integrity in the DB),
> ADR-0011, ADR-0012, ADR-0014, ADR-0015. A new persistence technology
> requires human approval (Constitution ENG-006); destructive migrations
> require human approval and a rollback strategy (ENG-004).

## 1. Engine

- **PostgreSQL in every environment**, including tests (`phpunit.xml` →
  `pgsql`/`napi_test`; no SQLite in tests) (CONFIRMED). `config/database.php`
  still defaults to `sqlite` when `DB_CONNECTION` is unset; `.env.example` and
  `compose.yaml` set `pgsql` (CONFIRMED; harmless but misleading default).
- Extension `citext`, created by the first migration (CONFIRMED).
- PostgreSQL-specific features are used deliberately: composite FKs,
  CHECK constraints, PL/pgSQL trigger functions, `jsonb`, `FOR SHARE` /
  `FOR UPDATE` row locks. Portability to another engine is **not** a goal
  (DOCUMENTED ADR-0002).
- Production database runs **outside** the application stack; the app joins
  its Docker network (CONFIRMED `compose.yaml`; DOCUMENTED
  `docs/deployment-portainer.md`).

## 2. Naming and keys

| Convention | Rule as observed | Label |
|---|---|---|
| Tables | plural snake_case (`api_specification_versions`) | CONVENTION |
| Primary keys | `ulid('id')->primary()` + `HasUlids` on every domain table (19 migrations) | CONFIRMED |
| Exceptions | `personal_access_tokens` and `jobs`/`failed_jobs` use `id()` bigint (framework tables) | CONFIRMED |
| Foreign keys | `ulid('<thing>_id')` + explicit `foreign()`; no `foreignUlid()` helper used | CONFIRMED |
| Role-named FKs | `created_by_membership_id`, `responsible_membership_id`, `imported_by_membership_id`, `owner_user_id`, `assigned_by` | CONVENTION |
| Booleans | `is_*` / `can_*` | CONVENTION |
| Constraint names | `<table>_<rule>_check`, triggers `<table>_<rule>` | CONVENTION |
| Shared trigger functions | prefixed `napi_`: `napi_prevent_tenant_reassignment(cols…)`, `napi_prevent_row_mutation()`, `napi_prevent_audit_log_mutation()`; table-specific: `napi_guard_assessment_history()` (P4-T03) | CONFIRMED |

## 3. Time

- `timestamps()` on 13 tables; framework default `timestamp(0) without time
  zone`; `config/app.php` timezone `UTC` (CONFIRMED). Values are UTC by
  convention, not by column type.
- Append-only tables have `created_at` only (`audit_logs`,
  `api_specification_versions`) (CONFIRMED).
- Domain lifecycle timestamps: `archived_at`, `started_at`, `finished_at`,
  `authorized_from`, `authorized_until`, `assigned_at`, `expires_at`
  (CONFIRMED).

## 4. Deletion and history

| Mechanism | Where | Label |
|---|---|---|
| Soft delete | `users` only | CONFIRMED |
| Archive (`archived_at`) | `projects`, `applications`, `environments`, `api_specifications` via `Archivable` | CONFIRMED |
| Disable instead of delete | `organization_memberships.status` | CONFIRMED |
| Append-only (trigger refuses UPDATE/DELETE) | `audit_logs` (except the `SET NULL` of actor/organization), `api_specification_versions`, `api_endpoints` | CONFIRMED |
| Never deleted (trigger refuses DELETE) | `assessments` | CONFIRMED |
| History guarded by state (trigger refuses UPDATE out of order, of a final row, or of the start after it) | `assessments` (`assessments_history_guard`, P4-T03; UPDATE only) | CONFIRMED |
| Hard delete allowed | IAM: `profiles`, `menus` (Actions re-check usage under lock), tokens, pivots by cascade | CONFIRMED |

## 5. Referential integrity

- FKs are declared in every migration that references another table
  (CONFIRMED). Policies of `ON DELETE`:
  - `restrict` across the tenant tree and the inventory (8 migrations);
  - `cascade` for IAM pivots (`user_profiles`, `menu_profiles`),
    `menus.parent_id`, user-owned rows;
  - `set null` for actor references in history (`audit_logs.user_id`,
    `audit_logs.organization_id`, `user_profiles.assigned_by`).
- **Composite tenant FKs** (`(organization_id, parent_id)` →
  `parent(organization_id, id)`) on every tenant child; parents declare
  `UNIQUE(organization_id, id)`. See [TENANCY.md](TENANCY.md#3-how-resources-are-bound-to-an-organization).
- PostgreSQL does not index FKs; composite `UNIQUE`s double as indexes
  (`UNIQUE(organization_id, project_id, slug)` etc.) (DOCUMENTED ADR-0012 item 6).

## 6. Uniqueness

Uniqueness is enforced **in the database** and mirrored in FormRequests for a
422 instead of a 500 (CONFIRMED: 17 migrations with `unique()`;
`Rule::unique` in requests):

- global: `users.email` (citext), `organizations.slug`, `profiles.slug`/`name`,
  `menus.key`/`route_name`;
- scoped: `projects(organization_id, slug)`, `applications(organization_id, project_id, slug)`,
  `environments(..., application_id, slug)`, `api_specifications(..., application_id, slug)`,
  `api_specification_versions(api_specification_id, number)` and
  `(api_specification_id, content_sha256)`,
  `organization_memberships(organization_id, user_id)`.

## 7. Enums

Closed sets are PHP backed enums cast in the model **and** a CHECK constraint
with the same values (CONFIRMED: `organization_memberships_role_check`,
`_status_check`, `environments_classification_check`,
`assessments_status_check`, `api_specification_versions_format_check`,
`api_endpoints_method_check`, `security_test_runs_*_check`; DOCUMENTED
`docs/architecture/project-structure.md`). No PostgreSQL `ENUM` types are used.

When an enum gains a case, the CHECK must change in a **new** migration
(CONVENTION observed in `2026_10_27_130808_add_manager_role_to_organization_memberships_table.php`).

## 8. JSON

`jsonb` only where the shape is variable and not queried relationally:
`audit_logs.meta`, `security_test_runs.result_context` (CONFIRMED). Domain
data is columnar.

## 9. Concurrency and consistency

| Pattern | Where | Label |
|---|---|---|
| `DB::transaction` around every write use case | 41 of 42 Actions | CONFIRMED |
| Event + audit row inside the same transaction | all `Auditable` events (sync listener) | CONFIRMED, `AuditIntegrityTest › undoes … when its audit entry cannot be stored` |
| Row lock to serialize an invariant | admin profile `FOR UPDATE` (INV-08); Organization `FOR UPDATE` (last owner); target row `FOR UPDATE` in archive/restore | CONFIRMED |
| Lock order top-down, ancestors `FOR SHARE` | `ProjectTreeLock` (requires an open transaction, throws otherwise); `AssessmentLock` calls it, then locks the specification and the environment `FOR SHARE` and the assessment `FOR UPDATE` (P4-T03) | CONFIRMED |
| Re-check under lock | `DeleteProfile`, `DeleteMenu`, environment responsible, assessment responsible at `start` | CONFIRMED |
| Application lock without DB row | `Cache::lock('api-imports:organization:…', 30)` with no wait → 409 | CONFIRMED |
| Idempotency by content | `content_sha256` unique per specification | CONFIRMED |
| Atomic counters | `RateLimiter::increment()` on the `database` cache store | CONFIRMED |
| Events/jobs after commit | Not used: listeners are synchronous and must run **inside** the transaction (no `afterCommit`, no `ShouldDispatchAfterCommit`) | CONFIRMED |
| Retries / deadlock retry | `DB::transaction` without `attempts` argument; no retry logic | CONFIRMED (absence) |

Concurrency under real parallel load is not testable with `RefreshDatabase`;
the project verifies it manually and records it in phase reports
(DOCUMENTED ADR-0013, Security Impact).

## 10. Migrations

- 29 migrations, each with `up()` and `down()` (CONFIRMED, P4-T03).
- Raw SQL (`DB::unprepared`/`DB::statement`) is used for CHECKs and triggers
  next to the Schema builder (CONFIRMED).
- Since 2026-09-28, no merged migration has been edited; changes are new
  migrations (CONFIRMED by `git log` per file). Before that, the `menus`
  creation migration was edited in place, with a documented
  `migrate:fresh --seed` requirement (DOCUMENTED ADR-0008).
- **Rule (Engineering Owner decision, 2026-12-06):** migrations already
  merged or shared are immutable. A migration that exists only in local work
  in progress may still be adjusted; after integration into a shared branch,
  schema changes go through a new, additive migration. Exceptions need
  explicit Engineering Owner approval; a destructive migration is R4
  ([GOVERNANCE.md §6.1](../management/GOVERNANCE.md#61-migrations),
  [RISK_MATRIX.md](../management/RISK_MATRIX.md); resolves ENG-FIND-003).
- Production applies migrations automatically at container start
  (`docker/entrypoint.sh`: `migrate --force`, then `db:seed --force`)
  (CONFIRMED; ENG-FIND-002). Direction decided on 2026-12-06: move to an
  explicit, controlled release step; infrastructure not changed yet.
- `DB::prohibitDestructiveCommands()` is on in production (blocks
  `migrate:fresh`, `db:wipe`, etc.) (CONFIRMED `AppServiceProvider`).
- Migration verification practice in phase reports: `migrate:fresh`,
  `migrate:rollback --step=N`, `migrate`, `migrate:fresh --seed` on
  `napi_test` (DOCUMENTED in phase docs).

## 11. Seeders and factories

- `DatabaseSeeder` always seeds system profiles (`admin`, `dev`, `viewer`)
  and system menus (idempotent: existing rows are kept); demo users only in
  `local`/`testing`, with the password from `NAPI_SEED_USER_PASSWORD`
  (CONFIRMED; `DatabaseSeederTest`).
- `SecurityLabSeeder` creates synthetic personas only when the lab is enabled
  (DOCUMENTED ADR-0010 item 3).
- Factories exist for every domain model except `AuditLog`,
  `SecurityTestRun`, `UserProfile`, `MenuProfile` (CONFIRMED: `database/factories`).
- Test credentials come from `UserFactory::password()` / `Str::password()`;
  `tests/Unit/TestCredentialsTest.php` rejects credential literals in tests
  (CONFIRMED).

## 12. Application vs database responsibility

The database owns: existence, tenant coherence, uniqueness, closed sets,
immutability, append-only history, coherent assessment states and their
transition order.
The application owns: authorization, rules that depend on other rows
(last owner, last admin, archived ancestor, checklist completeness), quotas
and locks across requests.

Assessment transition order and the scope freeze are in the database since
P4-T03 (trigger on UPDATE). Residual accepted by the Engineering Owner on
2026-12-13 (RK1): a direct INSERT can create a row in any state the CHECKs
accept; the factories rely on it.
