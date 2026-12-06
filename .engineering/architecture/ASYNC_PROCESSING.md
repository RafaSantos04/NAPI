# NAPI — Asynchronous Processing

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels).
> Introducing queue workers or new infrastructure requires human approval
> (Constitution ENG-006).

## 1. Status: no asynchronous application work exists

| Item | Finding | Evidence | Label |
|---|---|---|---|
| Jobs | none (`app/Jobs` does not exist; no `ShouldQueue`) | code search | CONFIRMED |
| Queued listeners / mail / notifications | none; the only listener, `RecordAuditLog`, is synchronous | `app/Listeners`, code search | CONFIRMED |
| Broadcasting | none | code search, `phpunit.xml` (`BROADCAST_CONNECTION=null`) | CONFIRMED |
| After-commit dispatch | not used, by design: audit must commit or roll back with the operation | `RecordAuditLog` docblock, ADR-0005 | CONFIRMED |
| Queue connection | config default `database`; production `QUEUE_CONNECTION=sync`; tests `sync` | `config/queue.php`, `compose.yaml`, `phpunit.xml` | CONFIRMED |
| Queue tables | `jobs`, `job_batches`, `failed_jobs` exist (framework migration) but have no producer | `0001_01_01_000002_create_jobs_table.php` | CONFIRMED |
| Worker process | none in `docker/supervisord.conf` | supervisord config | CONFIRMED |

## 2. Scheduler

| Task | Schedule | Runner | Evidence |
|---|---|---|---|
| `sanctum:prune-expired --hours=24` | daily | `php artisan schedule:work` as `www-data`, supervised in the app container | `routes/console.php`, `docker/supervisord.conf` |

- No overlap protection (`withoutOverlapping`) or `onOneServer` is set. With a
  single container this is not an issue; running more than one replica would
  run the task once per replica (CONFIRMED config; impact UNKNOWN because the
  number of replicas is not fixed anywhere).
- No monitoring of scheduler health exists in the repository (CONFIRMED).

## 3. Expensive operation handled synchronously

The OpenAPI import is the only expensive operation. It is **synchronous by
decision**, with ceilings sized for a measured time budget (DOCUMENTED:
ADR-0013 item 30, ADR-0014 decision 16):

- organization-wide `Cache::lock` (no wait, 30 s TTL) → 409 when busy;
- parsing outside the database transaction, persistence inside it;
- idempotency by `content_sha256`;
- ceilings on bytes, operations, depth and `$ref` expansions.

## 4. Rules already decided for the first asynchronous work

These are DOCUMENTED decisions, not yet exercised by code or tests:

1. A job carries `organization_id` explicitly, resolves the Organization in
   the worker and establishes a **new** `OrganizationContext`; HTTP context is
   never inherited (ADR-0011 item 17). `OrganizationContext` is registered
   with `scoped()`, which resets between jobs.
2. A queued operation gets a status record (`pending`, `processing`,
   `failed`, `completed`), explicit `timeout` and `tries`, and retry only if
   idempotent (ADR-0013 item 30).
3. The queue enters only when a measurement exceeds the synchronous budget
   (ADR-0013 item 30; ADR-0014 decisions 4 and 16).
4. Audit context outside HTTP: `AuditContext::system()` or a context built
   from the job's actor (`AuditContext` docblock).
5. Redis (`ThrottleRequestsWithRedis`) is deferred to P14 if volume demands
   (ADR-0013 item 20).

## 5. Gaps

- No test exercises tenant context inside a job, because no job exists
  (ENG-FIND-012).
- No decision on queue driver, worker isolation or failure monitoring for
  P10 Automation (DOCUMENTED as required ADR for P10 in
  `docs/product/roadmap.md`, "Decisões arquiteturais obrigatórias").
