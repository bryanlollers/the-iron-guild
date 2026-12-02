# Workflow

The task lifecycle and shared classifications for The Iron Guild. Governing rules are in [AGENTS.md](./AGENTS.md); technical standards are in [BEST_PRACTICES.md](./BEST_PRACTICES.md). The scales defined here are the only ones used in reports, reviews, backlogs, and [VIOLATIONS.md](./VIOLATIONS.md).

## 1. Lifecycle

| Task type | Stages |
|---|---|
| Analysis / audit | Understand → Analyze → Report (stop before implementation) |
| Bug fix | Understand → Analyze → Design → Implement → Review → Verify → Report |
| Feature / enhancement | Full lifecycle |
| Refactor | Full lifecycle; behavior must not change |
| Remediation | Full lifecycle, in phases, tracked in a backlog |
| Revamp / replacement | Full lifecycle under AGENTS.md §7 |
| Documentation | Understand → Analyze → Write → Review → Report |

Combine stages for small tasks, but don't skip their responsibilities. Go back a stage when new evidence invalidates a decision. Continue through routine stages without asking; stop only at authorization boundaries or unresolved material risk. Task type never implies authorization.

## 2. Stages

**Understand.** Identify the outcome, task type, scope, constraints, and completion criteria. Read the applicable docs and skill. Resolve material ambiguity before acting.

**Analyze.** Read the actual source. Find the owning module and authoritative source (ARCHITECTURE.md). Trace callers, consumers, data flow, error paths, and concurrency boundaries across backend and frontend as needed. Before removing anything, establish what it does, what depends on it, and whether that behavior is approved, defective, or obsolete.

**Design.** Choose the simplest correct solution, in this order of preference: framework-native → existing project mechanism → targeted change → extend an existing abstraction → new abstraction (only for a concrete need with clear ownership). Address the root cause and identify affected contracts and any intentional breaking changes. Be explicit about which data is persistent, server-owned, local, derived, or a historical snapshot, and how it is refreshed.

**Plan.** List files, order (authoritative source before consumers), risks, required authorizations, and verification. Briefly share the approach before substantial changes. Large remediations use a phased backlog with stable finding IDs.

**Implement.** Work in dependency order. Update consumers together with their source. Remove superseded code within scope. Preserve unrelated behavior, UI, public contracts, and user changes. For async flows, consider duplicates, ordering, stale responses, retries, and invalidation.

| New finding during implementation | Action |
|---|---|
| Defect introduced by this work | Fix it |
| Wrong assumption or design | Return to Analyze / Design |
| Unrelated issue | Record it; don't fix it |
| Needed change outside scope | Ask |
| Blocker | Stop the affected work and report |

**Review.** Check the full diff against requirements, ownership, contracts, types, state synchronization, security, data integrity, and removed code. Fix introduced defects before claiming completion.

**Verify.** Treat executable verification as a consolidated backlog-wide phase rather than a per-task requirement. Complete all actionable implementation, refactoring, remediation, documentation reconciliation, and static reviews before beginning executable verification. Deferred verification does not prevent task completion or progression to subsequent backlog tasks. Once authorized, execute the applicable verification suite, remediate confirmed failures, and rerun affected checks.

**Report.** See AGENTS.md §11 and the status terms below.

## 3. Evidence status

| Status | Meaning |
|---|---|
| Confirmed | Sufficient evidence establishes it |
| Observed | Seen directly in source; impact may be uncertain |
| Inferred | Reasoned, not yet confirmed |
| Potential risk | Plausible failure path needing investigation |
| Unverified | Insufficient evidence |

Never present inference as confirmation, or source reading as runtime proof.

## 4. Severity

| Severity | Meaning |
|---|---|
| Critical | Credible severe security breach, irreversible data loss, or systemic integrity failure |
| High | Material correctness, security, authorization, architectural, or business-rule violation |
| Medium | Bounded correctness, duplication, maintainability, or reliability issue with demonstrated impact |
| Low | Minor but concrete standards violation |
| Observation | Improvement opportunity or open concern; not a confirmed violation |

Severity reflects impact and exposure, not file size or style. State evidence status separately.

## 5. Finding format

```text
ID: <PREFIX>-NNN            (e.g. BA-001 backlog, REVIEW-001 review)
Severity / Evidence:        per §4 / §3
Location:                   path:lines — symbol
Rule:                       document and section, or approved behavior
Evidence:                   what the source shows
Impact:                     concrete consequence
Recommendation:             corrective outcome and owner (Laravel / React / cross-domain)
Status:                     see §6
```

Keep IDs stable. Merge findings only when they share a root cause and fix, and keep the merged IDs as references.

## 6. Task and finding status

`Pending` · `In progress` · `Blocked` · `Statically remediated` · `Test-verified` · `Deferred (user-approved)` · `Invalidated`

## 7. Reporting status

| Verification | Completion |
|---|---|
| Passed · Failed · Blocked · Not executed · Deferred · N/A | Analysis complete · Implementation complete · Review complete · Functionally verified · Awaiting approval · Blocked · Accepted (by user only) |

Implementation complete ≠ verified ≠ accepted. Deferred testing does not block implementation completion; known functional blockers do.

## 8. Domain skills

Work is done one domain at a time by the session agent, loading the skill that owns the files being changed. No orchestrator agent is used.

| Skill | Owns | Use for |
|---|---|---|
| `game-systems-specialist` | `app/Game/**`, `database/data/**`, catalog seeders | Combat, stats, Combat Power, loot, catalogs, rulesets, balance-sensitive code |
| `backend-specialist` | `app/Actions`, `Http`, `Models`, `Jobs`, `Console`, `routes`, `config`, `database/migrations` | HTTP, persistence, transactions, queues, settlement, migrations |
| `frontend-specialist` | `resources/**`, Vite and TypeScript config | Screens, hooks, API integration, routing, styling, accessibility |
| `docs-lore-specialist` | `docs/player/**`, `API.md`, `DATABASE.md`, `LOCAL_DEPLOYMENT.md`, `CHANGELOG.md`, `README.md` | Docs that match the code; lore consistency |
| `reviewer` | Nothing (read-only) | Analysis, independent review, and authorized test runs (Verification Mode) |

Each specialist works in Refactor Mode when the task is a refactor. Skills supplement this workflow; they don't replace it or grant permissions.

### Cross-domain order

When a task spans domains, complete them in this order, finishing each before starting the next:

**game-systems → backend → frontend → docs-lore → reviewer**

| Handoff | Written by | Contains |
|---|---|---|
| Rules handoff note | game-systems | Changed definitions, snapshot fields, ruleset version, values the API must expose, docs to update |
| API contract note | backend | Method and path, request and response fields with types, status and error codes, idempotency |

Handoff notes are recorded in the task's harness checkpoint (`.agents/harness/README.md`). The next domain starts from the note, not from guesses. The reviewer must give a verdict before a task is reported as Implementation complete.

**Understand before designing. Design before implementing. Review before verifying. Report only what has been established.**
