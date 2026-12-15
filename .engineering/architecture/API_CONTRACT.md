# NAPI — HTTP API Contract

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels).
> Endpoint inventory: `docs/api/v1.md` (the header count of 67 routes is current since P4-T04, but older routes still lack sections: ENG-FIND-010 stays open).
> A breaking change to the public API contract requires human approval
> (Constitution ENG-006).

## 1. Shape of the API

| Aspect | Observed contract | Label |
|---|---|---|
| Base path | `/api/v1` (Laravel `api` prefix + `Route::prefix('v1')`) | CONFIRMED |
| Versioning | URI versioning; only `v1` exists; no deprecation policy written | CONFIRMED / UNKNOWN (policy) |
| Size | 67 API routes (64 explicit + `apiResource('tokens')` index/store/destroy) | CONFIRMED (`routes/api.php`) |
| Media type | JSON in and out; exception: the OpenAPI import takes the raw document as `application/json`, `application/yaml`, `application/x-yaml` or `text/yaml` (else 415) | CONFIRMED |
| Errors in JSON | `shouldRenderJsonWhen(api/* or expectsJson)` | CONFIRMED (`bootstrap/app.php`) |
| Authentication | `Authorization: Bearer <token>`; only `POST /auth/login` is public | CONFIRMED, see [AUTHENTICATION.md](AUTHENTICATION.md) |
| Tenant context | path parameter `{organization}`; never a header or body field | CONFIRMED, see [TENANCY.md](TENANCY.md) |
| Route style | explicit route per verb (one `permission:` each); only `tokens` uses `apiResource` | CONFIRMED, DOCUMENTED |
| Nesting | tenant tree nested to `{environment}`; specifications, versions and endpoints shallow under the organization (ADR-0014 decision 8); assessments are created under `{environment}` and otherwise shallow (ADR-0015 item 20, P4-T04) | CONFIRMED |
| Delete semantics | IAM resources and tokens: `DELETE`; tenant tree and inventory: no `DELETE`, `POST …/archive` and `…/restore` | CONFIRMED (`RouteCoverageTest`) |
| Async endpoints | none | CONFIRMED |
| OpenAPI description of NAPI's own API | none; `docs/api/v1.md` is hand-written | CONFIRMED (DOCUMENTED gap in `docs/product/current-state.md`) |

## 2. Requests

- Every input goes through a **FormRequest** (`authorize()` + `rules()`),
  except: endpoints whose only input is the route (archive/restore, show,
  logout, me), and the OpenAPI import, which deliberately avoids decoding the
  body outside the parser (CONFIRMED: `ApiSpecificationVersionController::store`).
- Only `validated()` data reaches DTOs (`Dto::from(FormRequest)`), so unknown
  fields are ignored rather than rejected (CONFIRMED;
  `ProjectTreeSecurityTest › ignores tenant, parent, creator and lifecycle fields sent to PATCH`).
- Lists and strings carry explicit `max:` limits (ADR-0013 item 27); the
  body is limited to 64 KB (2 MB for the import), and invalid UTF-8 or NUL
  is a 400 before validation (ADR-0013 items 22–26).
- IDs in paths are ULIDs, except token ids (`whereNumber('token')`).

## 3. Responses

| Operation | Shape | Status | Label |
|---|---|---|---|
| `show`, `update` | `{"data": {...}}` (`JsonResource`) | 200 | CONFIRMED |
| `store` | `{"data": {...}}` via `Resource::make()->response()->setStatusCode(201)` | 201 | CONFIRMED (FIND-020 partial fix) |
| `index` (11 controllers) | `{"data": [...], "meta": {"total", "per_page", "current_page"}}` built by hand | 200 | CONFIRMED |
| `GET /tokens` | Laravel default paginated collection: `{"data", "links", "meta"}` with the framework's full `meta` | 200 | CONFIRMED, **INCONSISTENT** (ENG-FIND-006) |
| archive / restore | `{"message": "... archived.", "data": {...}}` | 200 | CONFIRMED |
| `destroy` | `{"message": "..."}` | 200 | CONFIRMED |
| `POST /auth/login` | `{"user": {...}, "token": "..."}` (no `data` envelope) | 200 | CONFIRMED, INCONSISTENT (ENG-FIND-007) |
| `POST /tokens` | `{"token": ..., "message": ...}` plus effective `expires_at` | 201 | CONFIRMED, documented exception |
| OpenAPI import | `{"data": version}`; 201 when created, 200 when the same content already exists | 201 / 200 | CONFIRMED |

Page sizes: 15 for every listing except the endpoint inventory (100,
`ApiEndpointController::PER_PAGE`); users, profiles and menus call
`paginate()` with the default (15). Page size is not client-selectable
(CONFIRMED).

Serialization (CONFIRMED in Resources; format is the framework default and
no test asserts it):

- IDs: ULID strings; token ids: integers;
- enums: their backing value (`$this->classification->value`);
- derived state: `"status": "active" | "archived"` from `archived_at`;
- dates: Carbon instances serialized by Laravel as ISO-8601 UTC
  (`2026-12-06T10:00:00.000000Z`), app timezone `UTC`;
- secrets never serialized: `password` hidden, `raw_document` hidden on the
  version model, token plain text only once at creation.

## 4. Status codes

CONFIRMED in middleware, `bootstrap/app.php` and domain exceptions;
DOCUMENTED in `docs/api/v1.md` and ADR-0008/0009.

| Code | Meaning in NAPI |
|---|---|
| 400 | invalid UTF-8 or NUL in query/form/JSON; malformed path |
| 401 | no/invalid/expired token, or owner inactive/deleted |
| 403 | token lacks the ability for the HTTP method; contextual Policy denial on writes; privileged account at API login or `POST /tokens` |
| 404 | missing functional permission (`permission:`), IAM `index`/`show` denial, unknown or out-of-scope resource |
| 409 | domain invariant or lifecycle: last admin, last owner, archived ancestor/target, import in progress |
| 413 | body over 64 KB (2 MB on import) |
| 415 | import with an unsupported `Content-Type` |
| 422 | validation; invalid OpenAPI document |
| 429 | login counters or per-user / import quotas, with `Retry-After` |
| 500 | anything else (`Server Error` without debug) |

## 5. Error bodies

| Source | Body | Label |
|---|---|---|
| Validation | Laravel default `{"message": ..., "errors": {"field": ["..."]}}` | CONFIRMED |
| OpenAPI parser | `{"message": "The OpenAPI document is invalid.", "errors": [{"pointer": "/...", "message": "..."}]}` | CONFIRMED, DOCUMENTED (ADR-0014 decision 15) |
| Permission denial | `{"message": "Not found."}` | CONFIRMED (`CheckPermission`) |
| Missing or out-of-scope route model | framework message `No query results for model [App\Models\X] <id>` | CONFIRMED (framework source and a runtime probe in this audit); **not asserted by any test** (ENG-FIND-017) |
| Domain refusal | `{"message": "..."}` with 409 / 429 (+ `Retry-After`) | CONFIRMED (exception `render()` methods) |
| Ability | `{"message": "Invalid ability provided."}` 403 | DOCUMENTED (`docs/api/v1.md`) |

The 404 body therefore differs between "no permission" and "no such
resource". Both statuses are 404, but the body distinguishes them
(ENG-FIND-017).

## 6. Contract stability rules already in force

- `store` returns `{"data"}` + 201 for every resource (ADR-0012 item 18).
- Archive/restore are explicit `POST` sub-resources, never a PATCH field
  (ADR-0012 item 17).
- New aggregates below an Application use shallow routes (ADR-0014, ADR-0015).
- Every authenticated route keeps `throttle:authenticated` and the 64 KB body
  limit unless an ADR names an exception (ADR-0013 item 24; `RouteCoverageTest`).
- Contract changes so far were recorded as "Mudança de contrato" in ADRs and
  phase reports (e.g. ADR-0013 items 7, 11). No versioning or deprecation
  policy beyond that exists (ADR CANDIDATE, ENG-FIND-018).
