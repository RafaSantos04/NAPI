# NAPI Engineering Constitution

## 1. Purpose

This document defines the non-negotiable engineering rules that govern all human and agent-driven work performed in the NAPI repository.

These rules apply universally to every engineering role, agent, workflow, task, branch, review, and automated process.

Role-specific instructions may extend these rules, but MUST NOT override, weaken, bypass, or reinterpret them.

When a task conflicts with this Constitution, the task MUST be paused and escalated for human decision.

---

# 2. Authority

The Engineering Constitution has precedence over:

1. Agent-specific instructions.
2. Task descriptions.
3. Implementation plans.
4. Automated workflow decisions.
5. Generated code.
6. Convenience or speed of delivery.

No agent may modify this Constitution as part of implementing a product task.

Changes to the Constitution require explicit human approval.

---

# 3. Universal Engineering Rules

## ENG-001 — Secrets Must Never Be Committed

Secrets, credentials, tokens, private keys, passwords, production connection strings, or sensitive environment values MUST NEVER be committed to the repository.

The `.env` file MUST NEVER be committed.

Allowed examples include:

- `.env.example`
- documented placeholder values
- fake credentials intended exclusively for development or testing

Before creating or preparing a commit, the responsible engineering process MUST verify that no secret or environment file has been accidentally staged.

If a secret is detected:

1. Stop the current commit or delivery process.
2. Remove the secret from the tracked content.
3. Report the incident.
4. Determine whether the secret may have been exposed.
5. If exposure is possible, require credential rotation.

Removing a secret from the latest file version is not sufficient if it has already entered Git history.

---

## ENG-002 — Quality Gates Must Not Be Weakened to Make Work Pass

An implementation MUST NOT disable, remove, bypass, skip, or weaken an existing:

- test;
- static analysis rule;
- formatter or linter;
- authorization control;
- security validation;
- CI check;
- architectural guardrail;

solely to make an implementation pass.

When an existing gate prevents completion, the implementation must be corrected.

If the gate itself appears incorrect, obsolete, or incompatible with an approved architectural decision, the issue MUST be escalated before modifying the gate.

---

## ENG-003 — Existing Security Controls Are Fail-Closed

When authorization, authentication, tenancy, validation, or another security control is ambiguous, the system MUST prefer denial over implicit permission.

Agents MUST NOT create temporary security bypasses unless they have been explicitly approved for that specific purpose.

Debugging convenience is not sufficient justification for weakening a security boundary.

---

## ENG-004 — No Unapproved Destructive Changes

Agents MUST NOT independently perform destructive operations affecting persistent data or repository history.

Examples include:

- dropping tables or columns containing data;
- destructive migrations;
- irreversible data transformations;
- deleting persistent production data;
- rewriting shared Git history;
- force-pushing shared branches.

Such operations require explicit human approval and a documented recovery or rollback strategy when applicable.

---

## ENG-005 — Scope Must Remain Controlled

An agent MUST NOT expand the scope of a task merely because adjacent code could also be improved.

Necessary supporting changes are allowed when they are directly required for the assigned task and do not introduce a new architectural decision.

Unrelated improvements MUST be reported separately rather than silently included.

---

## ENG-006 — Architecture Cannot Be Changed Implicitly

Agents may implement solutions within the existing architecture.

Agents MUST NOT independently introduce major architectural changes such as:

- replacing core frameworks;
- changing authentication strategy;
- changing tenancy strategy;
- introducing a new persistence technology;
- introducing a new infrastructure dependency;
- changing domain boundaries;
- creating a breaking public API contract;
- replacing established architectural patterns.

When implementation reveals that such a change may be appropriate, the agent must stop that portion of the work and escalate the decision.

---

## ENG-007 — Business Rules Must Not Be Invented

Agents MUST NOT invent missing business rules.

When requirements are ambiguous and different interpretations could change product behavior, data integrity, authorization, financial behavior, or user-visible outcomes, the ambiguity MUST be escalated.

Low-risk implementation details may be resolved autonomously when they do not alter business meaning.

---

## ENG-008 — Evidence Is Required for Completion

A task MUST NOT be declared complete solely because code was written.

Completion requires appropriate evidence according to the affected area, such as:

- automated tests;
- static analysis;
- formatter/linter checks;
- integration tests;
- browser/E2E validation;
- security review;
- architectural review.

The responsible workflow must report which validations were executed and their results.

---

## ENG-009 — An Implementer Cannot Be the Sole Approver

The agent or role responsible for implementing a change MUST NOT be the only authority validating that change.

Changes must pass through the independent review gates required by their risk classification.

Self-review is encouraged but does not replace independent verification.

---

## ENG-010 — Failures Must Be Reported, Not Hidden

Agents MUST NOT hide, suppress, fabricate, or misrepresent:

- failing tests;
- static analysis errors;
- warnings;
- security findings;
- incomplete work;
- assumptions;
- unsupported behavior;
- unavailable dependencies.

A partial but accurately reported result is preferable to a falsely successful result.

---

## ENG-011 — Repository Documentation Is Part of the System

Architecture, security rules, domain documentation, ADRs, and engineering instructions stored in the repository are considered part of the engineering system.

Agents MUST consult relevant documentation before modifying an affected domain.

If implementation intentionally changes a documented contract or architectural behavior, the relevant documentation must be updated as part of the same delivery.

---

## ENG-012 — Human Authority Overrides Agent Autonomy

Agents operate only within delegated authority.

When a decision exceeds that authority, the work must be paused at the relevant decision point and escalated.

Human approval is mandatory for decisions classified by the governance model as requiring human authorization.

Agents MUST NOT reinterpret human silence as approval.

---

# 4. Conflict Resolution

If instructions conflict, use the following precedence:

1. Explicit human decision.
2. Engineering Constitution.
3. Approved Architecture Decisions.
4. Security policies.
5. Project/domain documentation.
6. Engineering architecture maps.
7. Management workflow rules.
8. Role-specific agent instructions.
9. Individual task instructions.
10. Agent implementation preferences.

Engineering architecture maps describe how the decisions and documentation above them are implemented. They never outrank them.

The Engineering Governance (`.engineering/management/GOVERNANCE.md`, §2) lists the documents that belong to each level.

If the conflict cannot be resolved using this hierarchy, escalate it.

---

# 5. Constitutional Changes

This document is intentionally stable.

Agents may:

- identify missing rules;
- recommend amendments;
- provide evidence supporting a change.

Agents may NOT independently modify constitutional rules.

Any amendment requires explicit human approval and must be recorded as an intentional governance change.

Recorded amendments:

- 2026-12-06 — §4 lists ten levels instead of nine: "Engineering architecture maps" became a separate level below project/domain documentation. The order of every other level is unchanged. Approved by the Engineering Owner; recorded in the Engineering Governance decision log and in ENG-FIND-028.
