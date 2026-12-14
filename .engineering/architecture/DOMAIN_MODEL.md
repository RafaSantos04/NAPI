# NAPI — Domain Model

> Bootstrap audit, 2026-12-06, commit `a71995c`. Labels as defined in
> [ARCHITECTURE.md](ARCHITECTURE.md#evidence-labels). Only domains found in the
> code are listed. Business rules below are the ones already implemented or
> decided in an ADR; nothing here is a new rule.

## 1. Domain map

| Domain | Code | Responsibility | Status |
|---|---|---|---|
| IAM | `app/Domain/IAM`, models `User`, `UserDetails`, `Profile`, `Menu`, `MenuProfile`, `UserProfile`, Sanctum `PersonalAccessToken` | Global identity, profiles, functional permission matrix, login, tokens, administrator invariant | Implemented (Phases 3–4, P2.5) |
| Tenancy | `app/Domain/Tenancy`, models `Organization`, `OrganizationMembership` | Tenant boundary, membership lifecycle, roles and contextual permissions, request organization context, last-owner invariant | Implemented (P1, ADR-0011) |
| Projects | `app/Domain/Projects`, models `Project`, `Application`, `Environment` | Commercial tree under an organization; archive/restore; authorized scope of an environment | Implemented (P2, ADR-0012) |
| ApiInventory | `app/Domain/ApiInventory`, models `ApiSpecification`, `ApiSpecificationVersion`, `ApiEndpoint` | OpenAPI contracts per Application, immutable versions, endpoint inventory | Implemented (P3, ADR-0014) |
| Assessments | `app/Domain/Assessments`, model `Assessment` | Manual assessment of one Environment against one spec version | **Schema and internal transitions** (P4-T02, P4-T03); no route yet; ADR-0015 is *Proposed* |
| Security Lab | `app/Domain/Security`, models `SecurityLabResource`, `SecurityTestRun` | Controlled demonstration of IDOR and Mass Assignment on synthetic data | Implemented (Phases 5.1–5.2, ADR-0010) |
| Audit (cross-cutting) | `app/Events`, `app/Listeners/RecordAuditLog.php`, model `AuditLog`, `Domain/IAM/AuditContext.php` | Append-only trail written from domain events | Implemented (ADR-0005, ADR-0011 items 15–16) |

Concepts in the product documentation that **do not exist in code**: Finding
(customer), Evidence, Retest, Report, Billing, Automation, Integrations
(CONFIRMED by search; DOCUMENTED as planned P5–P11 in `docs/product/roadmap.md`).
The `docs/findings` register is internal engineering, not a customer Finding
domain.

## 2. Entities and relationships

```text
IAM (global)
User ─┬─< UserProfile >── Profile ──< MenuProfile >── Menu (tree: parent_id)
      ├── UserDetails (1:1, CPF hash: FIND-008)
      ├──< PersonalAccessToken (Sanctum)
      └──< AuditLog (actor, SET NULL)

Tenancy
Organization ──< OrganizationMembership >── User      (role: owner|manager|member,
                                                       status: active|disabled)

Projects / ApiInventory / Assessments (every row carries organization_id)
Organization ──< Project ──< Application ──< Environment
                    │             └──< ApiSpecification ──< ApiSpecificationVersion ──< ApiEndpoint
                    └ created_by_membership_id            imported_by_membership_id
Environment.responsible_membership_id → OrganizationMembership
Assessment → (Application, Environment, ApiSpecification, ApiSpecificationVersion,
              created_by / responsible / started_by / finished_by membership)

Security Lab (global, synthetic)
SecurityLabResource (owner_user_id → synthetic User)
SecurityTestRun (operator, actor, target)
```

Source: relation methods in `app/Models/*` and foreign keys in
`database/migrations/*` (CONFIRMED).

## 3. Domains in detail

### 3.1 IAM

- **Entities:** `User` (ULID, `SoftDeletes`, `is_active`), `Profile` (`slug`,
  `is_system`; `admin` is the superuser profile), `Menu` (`key` immutable
  permission identity, `route_name`/`label` navigation only, `is_system`),
  `MenuProfile` (`can_view|create|update|delete`), `UserProfile`
  (`assigned_by`, `assigned_at`).
- **Entry points:** `/api/v1/users|profiles|menus|tokens|auth/*`,
  `/admin/users|profiles|menus|tokens|login|confirm-password`, Artisan
  `napi:bootstrap-admin`.
- **Actions (18):** user CRUD and status, profile CRUD, menu CRUD,
  `AssignProfilesToUser`, `SyncMenuPermissions`, `SyncMenuProfiles`,
  `IssueAccessToken`, `RevokeAccessToken`, `VerifyLoginCredentials`,
  `BootstrapAdministrator`.
- **Policies:** `UserPolicy`, `ProfilePolicy`, `MenuPolicy`, `PersonalAccessTokenPolicy`.
- **Confirmed invariants:**
  - INV-08: at least one active, non-deleted user holds `admin`
    (`EnsureActiveAdministratorRemains`, `FOR UPDATE` on the admin profile,
    409). Tests: `Security/AdminInvariantTest`.
  - The `admin` profile slug is fixed; `UpdateProfile` throws `LogicException`
    if it would change (ADR-0008 addendum).
  - Non-administrators cannot grant what they do not hold, change their own
    profiles, or touch administrator accounts (`UserPolicy::assignProfiles`,
    `User::holdsPermissionsOf`). Tests: `Security/PrivilegeEscalationTest`.
  - Deactivation deletes tokens and web sessions, and the authentication
    callback refuses inactive owners anyway (`DeactivateUser`,
    `AppServiceProvider`). Tests: `Security/DisabledUserAuthenticationTest`.
- **Depends on:** Tenancy (`DeactivateUser`/`DeleteUser` call
  `EnsureActiveOrganizationOwnerRemains::beforeRemovingUser`).

### 3.2 Tenancy

- **Entities:** `Organization` (`name`, `slug`; no status, no deletion),
  `OrganizationMembership` (unique per organization × user; `disabled`
  instead of delete).
- **Entry points:** `/api/v1/organizations[/{organization}[/members...]]`.
  No admin UI for organizations (DOCUMENTED: ADR-0011 item 7).
- **Actions:** `CreateOrganization`, `UpdateOrganization`,
  `AddOrganizationMember`, `UpdateOrganizationMembership`,
  `RemoveOrganizationMember`.
- **Enums:** `OrganizationRole`, `OrganizationPermission` (25 keys),
  `OrganizationMembershipStatus`.
- **Confirmed invariants:**
  - Every organization keeps at least one owner with an active membership
    whose user is active and not deleted; the Organization row is locked
    `FOR UPDATE` and owners are recounted (`EnsureActiveOrganizationOwnerRemains`,
    409). Tests: `Tenancy/OrganizationOwnerInvariantTest`.
  - Membership `organization_id` and `user_id` are immutable (trigger
    `organization_memberships_tenant_immutable`).
  - The creator of an organization becomes its owner in the same transaction
    (`CreateOrganization`).
- **Depends on:** IAM (`User`, `AuditContext`). See [TENANCY.md](TENANCY.md).

### 3.3 Projects

- **Entities:** `Project` (`created_by_membership_id`), `Application`,
  `Environment` (`classification` enum, `authorized_scope` required,
  `authorization_reference`, `responsible_membership_id`).
- **Entry points:** nested API routes under `/organizations/{organization}/projects/...`.
- **Actions (12):** `{Create,Update,Archive,Restore}{Project,Application,Environment}`;
  helper `ProjectTreeLock`.
- **Policies:** `ProjectPolicy`, `ApplicationPolicy`, `EnvironmentPolicy`.
- **Confirmed invariants:**
  - A child and its parent share `organization_id` (composite FK) and can
    never be moved to another tenant or parent (trigger).
  - Nothing is created or changed under an archived ancestor (409); locks are
    taken top-down, ancestors `FOR SHARE`, target `FOR UPDATE` (ADR-0012 item 9).
  - `archive_own` reaches only the tree of a Project created by the actor's
    membership (Policies). Tests: `Projects/*`, `Security/ProjectTreeSecurityTest`.
  - The environment responsible must be an active membership of the same
    organization when assigned (FormRequest rule + Action re-check under lock,
    DOCUMENTED ADR-0012 item 19).
- **Depends on:** Tenancy, IAM.

### 3.4 ApiInventory

- **Entities:** `ApiSpecification` (per Application), `ApiSpecificationVersion`
  (immutable, append-only, original `raw_document` in PostgreSQL, `content_sha256`
  unique per spec), `ApiEndpoint` (projection of a version, append-only).
- **Entry points:** list/create nested under the Application; shallow routes
  `/organizations/{organization}/api-specifications/{apiSpecification}/...`.
- **Actions:** `{Create,Update,Archive,Restore}ApiSpecification`,
  `ImportApiSpecificationVersion`; parser `OpenApiParser` (no network, local
  `$ref` only, size and domain ceilings).
- **Policy:** `ApiSpecificationPolicy` (versions and endpoints are authorized
  through their specification plus scoped binding).
- **Confirmed invariants:** one import at a time per organization
  (`Cache::lock`, 409); same content returns the existing version (200, no
  audit); rejected imports are audited; a version and its endpoints never
  change or disappear (triggers). Tests: `ApiInventory/*`, `Unit/Domain/ApiInventory/OpenApiParserTest`.
- **Depends on:** Projects (`ProjectTreeLock`), IAM.

### 3.5 Assessments (in progress)

- **Implemented:** table `assessments`, model `Assessment` (`status` not
  fillable), enum `AssessmentStatus` (`draft|in_progress|completed|cancelled`,
  `canTransitionTo()`), factory, `AssessmentIntegrityTest` (P4-T02). Since
  P4-T03: the internal Actions `StartAssessment`, `CompleteAssessment`,
  `CancelAssessment` with `AssessmentLock` and `AssessmentLifecycleException`
  (409); events `assessment_started|_completed|_cancelled`; trigger
  `assessments_history_guard` (`napi_guard_assessment_history()`). Tests:
  `AssessmentTransitionTest`, `AssessmentHistoryGuardTest`,
  `AssessmentEntrypointTest`, `Unit/.../AssessmentStatusTest`.
- **Database-enforced today:** Environment and specification belong to the
  same Application; the version belongs to the specification; all memberships
  belong to the tenant (composite FKs); links immutable; no DELETE; CHECKs on
  start/finish/cancellation coherence and window order; since P4-T03, the
  transition order (only the pairs of the lifecycle), a final row never
  changes, and the scope copy, window and start are frozen after the start
  (trigger, UPDATE only; a direct INSERT is bounded by the CHECKs alone,
  accepted residual RK1) (DOCUMENTED: `docs/product/phases/p4-assessments.md`).
- **Not reachable yet** (GOVERNANCE.md §6.5): no route, permission, Policy,
  command, job or listener calls the Actions; `StartAssessment` and
  `CompleteAssessment` are guarded by `AssessmentEntrypointTest` until T06
  and T07 are integrated. Tinker is a privileged operational interface, not
  a public entrypoint (Owner decision of 2026-12-13, RK2).
- **Not yet enforced** (DOCUMENTED as T04+): permissions `assessments.*`,
  Policy, API, scope hash (T06), checklist (T07).
- **Rule for agents:** ADR-0015 is *Proposed*. It is read as
  [GOVERNANCE.md §2.3](../management/GOVERNANCE.md#23-reading-a-proposed-adr):
  its confirmed decisions bind; the rest is PROPOSED (informative) or OPEN
  (escalated when needed, Constitution ENG-007).
- **P4-T03 boundary** (Engineering Owner decision of 2026-12-06,
  [GOVERNANCE.md §13](../management/GOVERNANCE.md#13-decision-log)): T03
  implements the structural transitions and invariants of its approved
  scope without anticipating T06 (scope hash) or T07 (checklist). `start`
  and `complete` do not become externally reachable while their mandatory
  preconditions from T06 and T07 are not integrated; T04 does not expose
  them before that ([GOVERNANCE.md §6.5](../management/GOVERNANCE.md#65-internal-preparation-for-a-future-dependency)).
- **ADR-0015 items P4-T03 depends on** (binding status on 2026-12-06; approvals of 2026-12-13 added, [GOVERNANCE.md §13](../management/GOVERNANCE.md#13-decision-log)):

  | ADR-0015 | Content | Binding status | Task |
  |---|---|---|---|
  | Status, item 5 | States `draft → in_progress → completed`, plus `cancelled`, changed only by Actions | CONFIRMED (Status, "Já decidido com o usuário", 2026-12-02) | T03 |
  | Item 5 | `completed` and `cancelled` are final; no reopening | PROPOSED. Approved for P4-T03 by Engineering Owner on 2026-12-13 (A1) | T03 |
  | Item 5 | `cancel` requires `cancellation_reason` | PROPOSED (the T02 CHECK implements it; code is evidence, not confirmation). Approved for P4-T03 by Engineering Owner on 2026-12-13 (A2); the maximum length is for the T04 FormRequest. Empty reason (U5/S2), Engineering Owner decision of 2026-12-13, option (b): `CancelAssessment` refuses a reason that is empty after `trim()` with 422 and stores a valid reason unchanged; `StartAssessment` refuses with 422 an Environment `authorized_scope` that is empty after `trim()`. The database CHECKs still accept blank text; that policy is [ENG-FIND-038](../management/ENGINEERING_FINDINGS.md#eng-find-038) | T03 |
  | Items 5, 9 | `start` requires active ancestors and a responsible with an active membership; an archived ancestor freezes the assessment (409) | PROPOSED. Approved for P4-T03 by Engineering Owner on 2026-12-13 (A3): the specification counts as an ancestor for every transition (U3); active means the membership status (U2); an inactive responsible is 409 | T03 |
  | Items 5, 12 | `start` only inside the authorized window | CONFIRMED (decision C); both ends included, approved on 2026-12-13 (U1) | T03 |
  | Item 6 | `napi_guard_assessment_history()`: a final row does not change; outside `draft` the scope copy, window and start do not change; the state never returns to `draft` | PROPOSED. Approved for P4-T03 by Engineering Owner on 2026-12-13 (A4), with an allow-list of status pairs that also refuses `draft → completed`; UPDATE only; `title` not frozen (U4) | T03 |
  | Item 7 | One Action per transition, `AssessmentLifecycleException` (409), `status` not in any payload, a `match` on the enum, no state-machine package | PROPOSED, except "only by Actions" (CONFIRMED). Approved for P4-T03 by Engineering Owner on 2026-12-13 (A5); archived ancestors keep their own lifecycle exceptions (409) | T03 |
  | Item 8 | Locks: Project, Application, specification and Environment `FOR SHARE`, the assessment `FOR UPDATE` | PROPOSED. Approved for P4-T03 by Engineering Owner on 2026-12-13 (A6), plus the responsible membership `FOR SHARE` at `start` | T03 |
  | Item 21 | Events `assessment_started`, `_completed`, `_cancelled` and their fields | PROPOSED; audit inside the transaction is ADR-0005 (*Accepted*). Approved for P4-T03 by Engineering Owner on 2026-12-13 (A7); the scope SHA-256 joins `_started` in T06 | T03 |
  | Items 10, 11 | Scope copied at `start` and confirmed by SHA-256 | CONFIRMED (decision B) | T06 |
  | Items 5, 13–17 | `start` creates the checklist; `complete` needs no pending item | Catalog only, no organization items: CONFIRMED (decision F); the rest PROPOSED | T07 |
  | Item 18 | Who starts, completes and cancels | `assessments.*` and start/complete by owner and manager: CONFIRMED (Status, decision A); the cancel split PROPOSED | T04 |
  | — | What the internal `start` of T03 writes before T06 exists, given that the T02 CHECK requires the scope copy in `in_progress` | Answered on 2026-12-13, option A: it copies the Environment's current scope, reference and responsible under the Environment lock, without hash confirmation; T06 adds the hash argument, the 409 on mismatch and the hash in the audit entry | T03 |

  Before T03 implements a PROPOSED row marked T03, the framing carries the
  line of GOVERNANCE.md §2.3 ("Approved for P4-T03 by Engineering Owner on
  <date>"); the OPEN row is answered in the same approach approval. The
  boundary decision above does not confirm these rows. The approvals of
  2026-12-13 bind P4-T03 only; ADR-0015 stays *Proposed*.

### 3.6 Security Lab

- **Entities:** `SecurityLabResource` (synthetic targets), `SecurityTestRun`
  (execution status, observed outcome, verdict).
- **Entry points:** `/admin/security/*` only, behind `security.lab` flag (404 when off).
- **Actions:** `RunIdorTest`, `RunMassAssignmentTest` (each re-checks the flag;
  Mass Assignment runs its write in an inner transaction rolled back).
- **Rules (DOCUMENTED ADR-0010; [GOVERNANCE.md §5.1](../management/GOVERNANCE.md#51-engineering-gate)):** vulnerable code only inside a
  use case; synthetic actors and targets; no real model weakened; only
  `security_test_runs` and `audit_logs` persist.
- **Open:** FIND-024 (personas are administrable accounts), deferred.
- **Must not be reused** for customer assessments (DOCUMENTED:
  `docs/product/current-state.md`, ADR-0015 item 1).

## 4. Dependencies between domains

Derived from `use App\Domain\...` imports and invariant calls (CONFIRMED):

| From | To | Why |
|---|---|---|
| IAM | Tenancy | user deactivation/deletion must keep a valid owner in every organization |
| Tenancy | IAM | `User`, `AuditContext` |
| Projects | Tenancy, IAM | memberships, organization, `AuditContext` |
| ApiInventory | Projects, IAM | `ProjectTreeLock`, `AuditContext` |
| Security Lab | IAM | `AuditContext`, operator identity |
| Assessments | Projects, ApiInventory, Tenancy, IAM | `ProjectTreeLock` and the archived-ancestor exceptions, `ApiSpecificationLifecycleException`, `OrganizationMembershipStatus`, `AuditContext` (P4-T03) |

IAM ↔ Tenancy is a two-way dependency. It is driven by a real invariant, not
by layering error, but it means a change to user lifecycle must be reviewed
against tenancy rules (ENG-FIND-011 covers the `AuditContext` placement).

## 5. State machines in code

| Entity | States | Where enforced | Label |
|---|---|---|---|
| User | active ⇄ inactive; soft-deleted | Actions + auth callback | CONFIRMED |
| Membership | active ⇄ disabled | `UpdateOrganizationMembership`, `RemoveOrganizationMember` | CONFIRMED |
| Project / Application / Environment / ApiSpecification | active ⇄ archived (`archived_at`) | Archive/Restore Actions, `Archivable` | CONFIRMED |
| ApiSpecificationVersion / ApiEndpoint | immutable | triggers | CONFIRMED |
| Assessment | draft → in_progress → completed, draft/in_progress → cancelled | `AssessmentStatus::canTransitionTo()` in the Actions, CHECKs and `napi_guard_assessment_history()` (P4-T03) | CONFIRMED (`AssessmentTransitionTest`, `AssessmentHistoryGuardTest`) |

No state-machine library is used; ADR-0015 item 7 rules one out.
