# NAPI — Engineering Entrypoint

This file is an entrypoint, not a source of rules. `CLAUDE.md` and `AGENTS.md`
carry the same text, except the adapter note at the end, and route every
agent to one versioned Engineering System. If this file and a document it
links ever disagree, the linked document wins and the divergence is reported.

## Engineering System

`docs/` explains the product and its decisions. `.engineering/` governs how
engineering work is performed in this repository.

Start with:

1. [.engineering/constitution/ENGINEERING_CONSTITUTION.md](.engineering/constitution/ENGINEERING_CONSTITUTION.md): non-negotiable rules.
2. [.engineering/management/GOVERNANCE.md](.engineering/management/GOVERNANCE.md): authority order, Engineering Owner, Engineering Gate, change rules, assurance.

Then load only what the task needs (progressive context):

3. the current task's documentation: Trello card, phase document in `docs/product/phases/`;
4. related ADRs in `docs/architecture/decisions/` (only *Accepted* ADRs and decisions marked as confirmed are decisions);
5. related architecture maps in [.engineering/architecture/](.engineering/architecture/ARCHITECTURE.md);
6. related domain documentation in `docs/`;
7. the quality and security documents the scope needs: [QUALITY_GATES.md](.engineering/management/QUALITY_GATES.md), [SECURITY_BASELINE.md](.engineering/management/SECURITY_BASELINE.md), `docs/security/`.

Management rules: [.engineering/management/](.engineering/management/GOVERNANCE.md): risk ([RISK_MATRIX.md](.engineering/management/RISK_MATRIX.md)), escalation ([ESCALATION_MATRIX.md](.engineering/management/ESCALATION_MATRIX.md)), [WORKFLOW.md](.engineering/management/WORKFLOW.md), execution classes, routing and concurrency ([EXECUTION_MATRIX.md](.engineering/management/EXECUTION_MATRIX.md)), [ENGINEERING_FINDINGS.md](.engineering/management/ENGINEERING_FINDINGS.md).
Orchestration tools (Alethe) are execution infrastructure below the Engineering Manager, not an authority source: NAPI governance overrides tool behavior. Alethe is used only on an explicit Engineering Manager decision, never proactively or passively.
Agent roles are defined in `.engineering/agents/`, mapped to the workflow stages in [WORKFLOW.md §7](.engineering/management/WORKFLOW.md#7-roles-and-instances). Load only the role required for the current workflow stage.

## Authority

Human decision > Constitution > Accepted ADRs > security policies > product
and domain docs > architecture maps > management rules > agent roles > task
instructions > implementation preference. Full table:
[GOVERNANCE.md §2](.engineering/management/GOVERNANCE.md#2-authority-hierarchy).

Code and tests are evidence of implemented behavior, not authority over a
documented decision: a divergence is a finding, never a new rule. UNKNOWN
never becomes a rule.

## Project baseline

Laravel 13 · PHP 8.4 · PostgreSQL (tests too) · Pest · Larastan · Pint ·
Sanctum bearer tokens for `/api/v1` · Blade admin with `web` session.
Details: [ARCHITECTURE.md §2](.engineering/architecture/ARCHITECTURE.md#2-stack-and-runtime).

## Guardrails

A summary only; the linked sources are authoritative
([GOVERNANCE.md §12](.engineering/management/GOVERNANCE.md#12-boundaries-that-must-be-preserved)).

- Business rules live in Actions; controllers stay thin; writes are
  transactional where the domain requires it (ADR-0007).
- Audit is synchronous and atomic with the operation (ADR-0005).
- Authorization is layered and `User::hasPermission()` is the single
  functional source; no shortcuts (ADR-0008,
  [AUTHORIZATION.md](.engineering/architecture/AUTHORIZATION.md)).
- The organization is explicit in the URL; a global admin has no implicit
  tenant access (ADR-0011, [TENANCY.md](.engineering/architecture/TENANCY.md)).
- Tenant integrity is also enforced by PostgreSQL; archive instead of delete
  where defined (ADR-0012, [DATABASE.md](.engineering/architecture/DATABASE.md)).
- Security Lab code stays confined and off by default (ADR-0010).
- No new abstraction without a concrete problem: answer the Engineering Gate
  ([GOVERNANCE.md §5](.engineering/management/GOVERNANCE.md#5-engineering-gate-and-abstraction)).
- Merged or shared migrations are immutable
  ([GOVERNANCE.md §6.1](.engineering/management/GOVERNANCE.md#61-migrations)).

## How work is done

- Classify the risk before implementing ([RISK_MATRIX.md](.engineering/management/RISK_MATRIX.md))
  and follow [WORKFLOW.md](.engineering/management/WORKFLOW.md). The
  implementer is never the only approver (ENG-009).
- Gates before declaring a code task complete: `composer test`,
  `composer lint`, `composer analyse`. Your own run is evidence, not
  enforcement ([QUALITY_GATES.md](.engineering/management/QUALITY_GATES.md)).
- When an implementation changes architecture, security behavior, public
  contracts, domain rules or engineering workflow, update the authoritative
  documentation in the same delivery (Constitution ENG-011;
  [GOVERNANCE.md §9](.engineering/management/GOVERNANCE.md#9-documentation-in-the-same-delivery)).
- Only the Engineering Manager commits: after the required verdicts, on a
  task branch, never on `main`, with no secret staged. No agent pushes,
  merges or changes branch protection or rulesets
  ([GOVERNANCE.md §10](.engineering/management/GOVERNANCE.md#10-working-agreements)).
- Never print, copy or commit a secret value (ENG-001).

## Conflicts and escalation

- Resolve a conflict with the authority order. If it does not settle it,
  stop that part of the work and escalate.
- Business ambiguity, architecture, security boundary, tenancy or
  authentication changes, destructive operations, breaking API changes, new
  infrastructure, changing a quality gate and risk acceptance need the
  Engineering Owner. Escalate with problem, evidence, options, recommendation,
  risk level and the required decision, never with only "what should I do?"
  ([ESCALATION_MATRIX.md](.engineering/management/ESCALATION_MATRIX.md)).
- Silence is not approval (ENG-012).

## Adapter note

Generic entrypoint for engineering agents (OpenAI Codex and compatible
tools). `CLAUDE.md` holds the same text; change both together.

The `<laravel-boost-guidelines>` block below is generated by
`php artisan boost:install` (dev tooling). It is generic framework guidance
with the lowest authority: where it conflicts with the Engineering System,
the Engineering System wins
([GOVERNANCE.md §2.2](.engineering/management/GOVERNANCE.md#22-generated-tool-guidance)).
Do not edit it by hand.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- After the feature tests pass, ask the user to run the complete suite with `php artisan test --compact`.

</laravel-boost-guidelines>
