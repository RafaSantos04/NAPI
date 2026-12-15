# NAPI — Risk Matrix

> Version 1, 2026-12-06. Organizational framework: it names levels and
> required gates. The roles that perform each gate are in
> [`.engineering/agents/`](../agents/engineering-manager.md) (Agent Team V1,
> same date). Authority: Level 7
> ([GOVERNANCE.md §2](GOVERNANCE.md#2-authority-hierarchy)), subordinate to
> the [Constitution](../constitution/ENGINEERING_CONSTITUTION.md).
> Assurance functions: [GOVERNANCE.md §7](GOVERNANCE.md#7-independent-assurance).
> Flow: [WORKFLOW.md](WORKFLOW.md). Escalation: [ESCALATION_MATRIX.md](ESCALATION_MATRIX.md).
> Updated on 2026-12-09 for the commit authorization of 2026-12-07 (§4;
> GOV-01). Updated on 2026-12-14: Execution Class is a separate dimension
> (§1; AGENT-INFRA-01). Updated on 2026-12-15: so is Execution Mode (§1;
> AGENT-INFRA-01B).

## 1. How to classify

1. Classify **before implementation**, in the Context / Risk Classification
   step of the workflow, from the task and the files it will touch.
2. **The highest level that applies wins.** A change touching a test file and
   a Policy's semantics is R3, not R1.
3. **When unsure between two levels, take the higher one** and say why.
4. **Reclassify** as soon as the work reveals a higher-risk element
   (e.g. an "R2 endpoint" that needs a migration becomes R3). Lowering a
   classification after work started needs the reason written in the report.
5. The classification and its reason go in the hand-off and in the final
   report.
6. The Execution Class (E0–E3) of [EXECUTION_MATRIX.md](EXECUTION_MATRIX.md)
   is a separate dimension: it measures execution cost and capability, never
   changes the risk level, and never replaces a gate or review of this
   matrix. The Execution Mode (READ, WRITE, REVIEW, TEST, SECURITY_PROBE) of
   the same file is one too, and an Execution Advisory cannot decide the
   risk level.

## 2. Levels

### R0 — Mechanical

- **Definition:** a change with no effect on behavior, contracts or meaning.
- **Examples:** typo; formatting; missing import; syntax correction; safe
  lint fix (`vendor/bin/pint`).
- **Required validation:** for PHP, the three gates of
  [QUALITY_GATES.md](QUALITY_GATES.md) before completion; for documentation,
  `git diff --check` and link check.
- **Human approval:** no.
- **Engineering Assurance:** no.
- **Security Assurance:** no.

### R1 — Low

- **Definition:** a contained change that does not alter business behavior,
  public contracts or security semantics.
- **Examples:** small isolated refactor inside one class; test addition;
  local UI adjustment in the admin views; non-semantic documentation update.
- **Required validation:** the narrowest affected tests while iterating; the
  three gates before completion; Quality Engineering check.
- **Human approval:** normally no (INFORM).
- **Engineering Assurance:** no; may be requested by Quality Engineering or
  the Engineering Owner.
- **Security Assurance:** no.

### R2 — Medium

- **Definition:** implementation of behavior that is already defined, inside
  established architecture and contracts.
- **Examples:** implementing a domain rule already decided in an ADR or phase
  document; a new Action; an endpoint following the established contract
  ([API_CONTRACT.md](../architecture/API_CONTRACT.md)); a normal query; using
  an existing Policy without changing authorization semantics.
- **Required validation:** tests that would fail without the change; the
  three gates; Engineering Gate table when a component is created
  ([GOVERNANCE.md §5](GOVERNANCE.md#5-engineering-gate-and-abstraction));
  documentation updated in the same delivery (ENG-011).
- **Human approval:** human review **before merge**: yes. Architectural
  approval before implementation: no.
- **Engineering Assurance:** yes.
- **Security Assurance:** no, unless Engineering Assurance or the
  classification finds a security boundary involved (then the change is R3).

### R3 — High

- **Definition:** a change to persistent structure, security boundaries,
  public contract behavior or sensitive lifecycles, inside the existing
  architecture.
- **Examples:** a migration; authorization behavior or Policy semantics;
  tenancy-sensitive code (anything reading or writing tenant data across the
  organization boundary); credential handling; security-sensitive input
  (parsers, limits, encodings); API contract behavior, including error
  bodies; a sensitive lifecycle transition (assessment states, archive,
  membership roles); `RouteCoverageTest` allowlists; `OrganizationRole`
  grants; `app/Domain/Security`; dependency changes in `composer.json` or
  `package.json`; `Dockerfile`, `compose.yaml`, `docker/*`.
- **Required validation:** R2 validation, plus: migration up, rollback and
  re-run on `napi_test` with the table's integrity tests; isolation and
  authorization tests with real bearer tokens for every new access path;
  error-body assertions where existence must not leak.
- **Human approval:** Engineering Owner approval at the appropriate gate:
  **before implementation** when the change alters semantics (authorization,
  tenancy, contract, lifecycle, data shape); **before merge** in every case.
- **Engineering Assurance:** yes.
- **Security Assurance:** usually yes; **always** when the change touches
  authentication, authorization, tenancy, credentials, secrets,
  security-sensitive input, error contracts that could reveal existence, or
  the Security Lab.

### R4 — Architectural

- **Definition:** a change to the architecture itself or an irreversible
  operation (Constitution ENG-004, ENG-006).
- **Examples:** authentication strategy; tenancy strategy; framework
  replacement; persistence technology; new infrastructure dependency
  (service, queue backend, cache server, external API); domain boundary;
  breaking API contract; new architectural pattern; destructive migration;
  rewrite of shared Git history.
- **Required validation:** decision record first (new ADR or explicit
  amendment, [GOVERNANCE.md §6.2](GOVERNANCE.md#62-adr-amendments)); then R3
  validation; recovery or rollback strategy for destructive operations.
- **Human approval:** **implementation MUST pause until an explicit
  Engineering Owner decision.** Approval again before merge.
- **Engineering Assurance:** yes, on the proposal (after the Engineering
  Owner's approach decision, before implementation;
  [WORKFLOW.md §1](WORKFLOW.md#1-flow)) and on the implementation.
- **Security Assurance:** yes.

## 3. Summary

| Level | Human approval | Engineering Assurance | Security Assurance | Escalation class |
|---|---|---|---|---|
| R0 Mechanical | no | no | no | AUTO-RESOLVE |
| R1 Low | normally no | no (on request) | no | INFORM |
| R2 Medium | review before merge | yes | if a security boundary appears (→ R3) | INFORM; APPROVAL REQUIRED at merge |
| R3 High | at the appropriate gate; always before merge | yes | usually; always for security boundaries | APPROVAL REQUIRED |
| R4 Architectural | before implementation and before merge | yes | yes | APPROVAL REQUIRED (pause) |

Quality gates (`composer test`, `composer lint`, `composer analyse`) apply to
every level that changes PHP. They are REQUIRED, and ENFORCED for
integration into `main`: CI runs them on every pull request to `main` and
every push to `main`
([ADR-0016](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md)),
and since 2026-12-09 the CI check `Quality gates` is a required status check
of `main` ([QUALITY_GATES.md](QUALITY_GATES.md), ENG-FIND-001), within the
limit in
[ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact).
An implementer's own run is evidence, not independent verification.

## 4. Known limits of this version

- A red `Quality gates` check blocks a merge into `main` (required check
  since 2026-12-09, ENG-FIND-001), but the ruleset requires 0 approvals, so
  the human review "before merge" of R2–R4 still depends on the Engineering
  Owner running the integration
  ([WORKFLOW.md §4](WORKFLOW.md#4-integration)). The check reports the
  result of the PR's own code
  ([ADR-0016, Security Impact](../../docs/architecture/decisions/ADR-0016-ci-quality-gates-github-actions.md#security-impact)).
- Production applies migrations at container start (ENG-FIND-002): an R3
  migration reaches production at the next restart after integration.
- The assurance functions are assigned to the roles
  [engineering-assurance.md](../agents/engineering-assurance.md) and
  [security-assurance.md](../agents/security-assurance.md). Each is performed
  by an instance other than the implementer's, or by a person (ENG-009).
- ENG-009 at R0 and R1: the independent check is Quality Engineering
  ([quality-engineer.md](../agents/quality-engineer.md)), performed by an
  instance other than the implementer's. When no such instance is available,
  the Engineering Owner's integration step (the Owner pushes, opens the
  pull request and merges every change,
  [WORKFLOW.md §4](WORKFLOW.md#4-integration)) is that independent check. It
  is not an approval step and needs no written decision.
