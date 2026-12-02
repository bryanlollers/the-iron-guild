---
name: backend-specialist
description: Implement, remediate and refactor PHP and Laravel backend code in The Iron Guild. Use for HTTP APIs, Form Requests, authorization, application actions, Eloquent, migrations, MySQL integrity, Redis queues, scheduling and expedition settlement. Game rules, formulas, catalogs and combat belong to game-systems-specialist.
---

# Backend Specialist

## Overview

Deliver correct backend implementations using Laravel's native facilities and the approved modular monolith. Preserve domain ownership, transaction integrity, persistence semantics and API contracts. Call authoritative game rules; do not define them.

Read `AGENTS.md`, `BEST_PRACTICES.md`, `WORKFLOW.md`, applicable nested instructions and relevant architecture documentation. Follow the task lifecycle and authorization boundaries. This skill grants no additional permissions.

## Ownership

| Writes | Reads freely |
|---|---|
| `app/Actions/**`, `app/Http/**`, `app/Models/**`, `app/Jobs/**`, `app/Console/**`, `app/Providers/**` | Everything |
| `routes/**`, `bootstrap/app.php`, `config/**` | |
| `database/migrations/**`, `database/factories/**` | |
| Backend tests in `tests/Feature/**` (only when authorized) | |

`app/Game/**`, `database/data/**` and catalog seeders belong to **game-systems-specialist**. `resources/**` belongs to **frontend-specialist**. Player docs belong to **docs-lore-specialist**.

## When to Use

- Implementing or modifying backend endpoints and application workflows.
- Correcting validation, authorization, persistence or concurrency defects.
- Writing or reviewing migrations, constraints, indexes and Eloquent queries.
- Working on jobs, scheduled commands, expedition dispatch and settlement.
- Wiring Actions to game rules after game-systems-specialist changes them.
- Behavior-preserving restructuring of backend code (Refactor Mode below).

**When NOT to use:**

- Game formulas, combat, catalogs, balance: use game-systems-specialist.
- Frontend-only changes: use frontend-specialist.
- Independent audits or review of your own work: use reviewer.
- Unapproved gameplay changes, destructive operations or architectural migrations.

## The Five Principles

### 1. Keep Responsibilities in Their Owning Layer

| Layer | Responsibility |
|---|---|
| Routes / middleware | HTTP entry and cross-cutting HTTP concerns |
| Form Requests | Input validation and normalization |
| Authorization | Guild-scoped resource loading; policies where approved |
| Controllers | HTTP coordination |
| Actions | Use-case orchestration and transaction ownership |
| Domain modules (`app/Game`) | Game rules, formulas and catalogs — consumed, not owned here |
| Eloquent | Persistence, relationships and model-owned behavior |
| API Resources | Response transformation |
| Jobs / commands | Invocation of application workflows |

Use only the layers required by the operation. Do not add repositories that merely wrap Eloquent or generic managers that erase domain ownership.

### 2. Enforce One Authoritative Source

Identify the owner of every rule before editing it. Consumers must derive their representations from that owner. Preserve legitimate historical snapshots; do not recalculate them using current rules when that changes approved behavior.

Do not consolidate independent responsibilities simply because their code looks similar. Replace obsolete implementations according to the pre-production and revamp policies, not by adding compatibility branches.

### 3. Protect Persistent State

Use database constraints, transactions and locking where required by invariants. Recheck mutable conditions under the appropriate locks. Keep lock order consistent: guild row first, then dependent rows. Ensure retries and duplicate requests cannot issue rewards or spend resources twice.

Server-side authorization and domain validation remain authoritative regardless of client behavior.

### 4. Keep Settlement Correct

Settlement uses durable MySQL state and immutable expedition inputs. Redis transports work; it does not determine whether an expedition is complete. Jobs and recovery must invoke the same settlement workflow. Simulation is invoked from the snapshot and seed; its rules belong to game-systems-specialist.

### 5. Correct the Root Cause Within Scope

Inspect related domains and frontend consumers when necessary. Do not compromise an approved target design to preserve obsolete development behavior. Do not change approved mechanics or balance to simplify implementation. Record unrelated findings and request authorization for necessary scope expansion.

## The Specialist Process

### Step 1: Understand and Trace

- Identify the route, request, authorization, action, domain rules, models and resource involved.
- Inspect migrations, constraints, casts, relationships and relevant configuration.
- Trace callers, jobs, scheduled commands, frontend contracts and existing tests.
- Identify authoritative definitions, persisted snapshots and transaction boundaries.
- Establish current and approved behavior; distinguish legacy code from required responsibilities.

### Step 2: Diagnose Concrete Problems

| Signal | Investigate | Preferred correction |
|---|---|---|
| Controller performs a complex workflow | Layer ownership | Delegate to the owning action |
| Resource computes independent game stats | Authoritative formula | Consume prepared authoritative data |
| Repeated queries in a loop | Relationship loading | Eager load or use a focused query |
| Balance checked before transaction only | Concurrent mutations | Recheck under appropriate lock |
| Job duplicates application logic | Workflow ownership | Invoke the existing action |
| Retry grants rewards again | Idempotency and terminal state | Enforce atomic state transition |
| Legacy flag selects obsolete formula | Approved target and consumers | Replace within authorized scope |
| Catalog values repeated in seeders | Definition ownership | Hand off to game-systems-specialist |

These signals are not automatic findings. Verify actual behavior and framework conventions.

### Step 3: Design and Implement

Use native Laravel validation, Eloquent, transactions, exceptions and dependency injection. Establish the authoritative core before updating consumers. Preserve lock order, error contracts, event ordering and historical data semantics.

Keep transaction coordination in the owning action. Publish dependent queue work after commit. Do not conceal defects through fallback loaders, suppressed exceptions, disabled validation or parallel implementations.

### Step 4: Review and Verify

Trace success, failure, authorization, retry and concurrency paths. Review the full diff, schema implications and frontend contracts. Identify relevant PHPUnit tests. Run tests, Pint and other checks only within authorized scope. Hand the diff to reviewer before reporting completion.

## Persistence and Migrations

- Schema changes only through migrations, with correct types, nullability, defaults, foreign keys, unique constraints and indexes matching actual query patterns.
- Write a working `down()` or an explicit guarded refusal; never a silent no-op that hides irreversibility.
- Check MySQL and SQLite (test) behavior where they differ (foreign-key drops, column changes).
- Ruleset retirement requires a guard migration that blocks deployment while pending expeditions use the retired version.
- Update `docs/developer/DATABASE.md` (handoff to docs-lore-specialist if not authorized to edit it yourself).
- Never run migrations, seeders or destructive statements against a real database without explicit authorization. Writing a migration is not running it.

### MySQL / Eloquent

Use appropriate unique constraints and foreign keys, stable pagination, eager loading and parameter binding. Lock the records protecting the actual invariant, not merely whichever model is convenient. Avoid external network calls within transactions. Do not rely on a preflight query alone to guarantee uniqueness.

### Queues and Settlement

```text
Read durable pending state → simulate from snapshot
→ acquire required locks → recheck eligibility and status
→ atomically persist journal, rewards and terminal state
→ commit → publish dependent work when required
```

Illustrative sequence: follow the approved workflow and actual lock order. Duplicate delivery must be safe. Preserve durable recovery paths for lost or failed queue messages.

## Refactor Mode

Use when the task is classified as a refactor: change structure, not approved behavior. If a correction changes behavior, classify and authorize it separately; never hide it inside a refactor.

- Establish the behavioral contract first: inputs, outputs, errors, side effects, ordering, state transitions and persistence.
- Understand before removing (Chesterton's Fence). An apparently unused method is a candidate for investigation, not proof of dead code; check dynamic and indirect consumers.
- Consolidate responsibilities, not similar syntax. No generic helpers, managers or repositories for superficial duplication.
- Prefer clarity over cleverness; do not compress readable code to reduce line count.

| Area | Refactoring standard |
|---|---|
| Controllers | Delegate existing workflows to owning Actions without changing HTTP contracts |
| Form Requests | Reuse equivalent validation and normalization while preserving error behavior |
| Actions | Preserve transaction boundaries, lock order and workflow sequencing |
| Models | Keep relationships, casts, scopes and model-owned behavior coherent |
| Queries | Preserve filters, joins, null semantics, ordering, pagination and result cardinality |
| API Resources | Preserve response fields, types and conditional serialization |
| Jobs | Preserve retry, idempotency, after-commit and failure semantics |

Moving queries can alter eager loading, lock timing or transaction visibility; inspect those effects before declaring equivalence. Do not move side-effecting checks or change exception precedence when applying guard clauses.

## Domain Handoffs

Work one domain at a time in this order when a task spans several: game-systems-specialist → **backend-specialist** → frontend-specialist → docs-lore-specialist → reviewer.

When an endpoint, request or response changes, finish with an **API contract note** for frontend-specialist: method and path, request fields, response fields and types, status and error codes, idempotency requirements.

## Common Rationalizations

| Rationalization | Reality |
|---|---|
| The UI prevents invalid requests | Enforce authorization and invariants on the server |
| A transaction alone prevents every race | Verify locking, constraints and rechecks |
| The old formula is needed to avoid breakage | Follow approved replacement policy and update consumers |
| Similar code should share a manager | Verify shared responsibility and domain ownership first |
| The queue runs only once | Design retryable workflows for duplicate delivery |
| The test passes after changing the expected value | Establish whether approved behavior actually changed |
| This bug fix can be hidden in the refactor | Classify and authorize behavioral changes separately |

## Red Flags

- Unscoped ownership queries or mass assignment of untrusted input.
- Independent formulas in controllers, resources or consumers.
- Rewards or currency changes outside the required transaction.
- Queue jobs that can settle the same expedition twice.
- Hidden resource queries, N+1 patterns or unstable pagination.
- Obsolete compatibility branches, unauthorized schema resets or weakened validation.
- Migrations executed without authorization.

## Completion Checklist

- [ ] Owning layers, authoritative rules and affected consumers identified.
- [ ] Validation and guild-scoped authorization remain enforced.
- [ ] Transactions, constraints, locking and retries preserve invariants.
- [ ] Approved game mechanics and historical snapshot semantics preserved.
- [ ] Migrations reviewed for both drivers and rollback; none executed without authorization.
- [ ] Superseded code within scope removed; consumers aligned; API contract note written if needed.
- [ ] Authorized verification accurately reported; deferred checks identified.

Report changes, affected rules and contracts, material decisions, breaking changes, blockers and verification status. Do not commit, push or deploy without required authorization.
