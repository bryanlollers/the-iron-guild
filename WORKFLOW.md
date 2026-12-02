# Workflow

Task lifecycle and shared classifications. Rules: [AGENTS.md](./AGENTS.md). Standards: [BEST_PRACTICES.md](./BEST_PRACTICES.md). These scales are the only ones used in reports, reviews, backlogs and [VIOLATIONS.md](./VIOLATIONS.md).

## 1. Lifecycle

| Task | Stages |
|---|---|
| Analysis / audit | Understand → Analyze → Report (no implementation) |
| Bug fix | Understand → Analyze → Design → Implement → Review → Verify → Report |
| Feature, refactor (behavior unchanged), remediation (phased, in a backlog), revamp (AGENTS.md §7) | Full lifecycle |
| Documentation | Understand → Analyze → Write → Review → Report |

Small tasks may combine stages but not skip their duties. Go back a stage when evidence invalidates a decision. Proceed through routine stages; stop only at authorization boundaries or unresolved material risk. Task type never implies authorization.

## 2. Stages

- **Understand:** outcome, task type, scope, constraints, completion criteria; read the applicable docs and skill; resolve material ambiguity.
- **Analyze:** read the actual source; find the owner (ARCHITECTURE.md); trace callers, consumers, data flow, error paths and concurrency across backend and frontend. Before removing anything, establish what it does, what depends on it, and whether it is approved, defective or obsolete.
- **Design:** the simplest correct option, preferring framework-native → existing mechanism → targeted change → extended abstraction → new abstraction (only for a concrete need with clear ownership). Fix the root cause; name affected contracts and intentional breaking changes; state which data is persistent, server-owned, local, derived or a historical snapshot, and how it refreshes.
- **Plan:** files, order (source before consumers), risks, authorizations, verification. Share the approach before substantial changes; large remediations use a phased backlog with stable IDs.
- **Implement:** dependency order; update consumers with their source; remove superseded code in scope; preserve unrelated behavior, UI, contracts and user changes. For async flows consider duplicates, ordering, stale responses, retries and invalidation. New findings: own defect → fix; wrong assumption or design → back to Analyze/Design; unrelated → record; needed change out of scope → ask; blocker → stop and report.
- **Review:** the full diff against requirements, ownership, contracts, types, state sync, security, data integrity and removed code. Fix introduced defects before claiming completion.
- **Verify:** backlog-wide and deferred (AGENTS.md §9); deferral doesn't block completion or the next task. Once authorized: run the suite, fix confirmed failures, rerun affected checks.
- **Report:** AGENTS.md §11 and the terms below.

## 3. Evidence

Confirmed (sufficient evidence) · Observed (seen in source; impact uncertain) · Inferred (reasoned, not confirmed) · Potential risk (plausible failure path needing investigation) · Unverified (insufficient evidence).

Never present inference as confirmation, or source reading as runtime proof.

## 4. Severity

Critical (credible severe breach, irreversible data loss, systemic integrity failure) · High (material correctness, security, authorization, architectural or business-rule violation) · Medium (bounded issue with demonstrated impact) · Low (minor concrete violation) · Observation (improvement or open concern; not a violation).

Severity reflects impact and exposure, not size or style. State evidence separately.

## 5. Finding format

```text
ID:                   <PREFIX>-NNN (BA-NNN backlog, REVIEW-NNN review)
Severity / Evidence:  §4 / §3
Location:             path:lines — symbol
Rule:                 document and section, or approved behavior
Evidence:             what the source shows
Impact:               concrete consequence
Recommendation:       corrective outcome and owner (Laravel / React / cross-domain)
Status:               §6
```

IDs are stable. Merge findings only on a shared root cause and fix, keeping merged IDs as references.

## 6. Task and finding status

`Pending` · `In progress` · `Blocked` · `Statically remediated` · `Test-verified` · `Deferred (user-approved)` · `Invalidated`

## 7. Reporting status

- Verification: Passed · Failed · Blocked · Not executed · Deferred · N/A
- Completion: Analysis complete · Implementation complete · Review complete · Functionally verified · Awaiting approval · Blocked · Accepted (by user only)

Implemented ≠ verified ≠ accepted. Deferred testing doesn't block implementation completion; known functional blockers do.

## 8. Domain skills

| Skill | Owns |
|---|---|
| `game-systems-specialist` | `app/Game/**`, `database/data/**`, catalog seeders |
| `backend-specialist` | `app/Actions`, `Http`, `Models`, `Jobs`, `Console`, `routes`, `config`, `database/migrations` |
| `frontend-specialist` | `resources/**`, Vite and TypeScript config |
| `docs-lore-specialist` | `docs/player/**`, `ARCHITECTURE.md`, `API.md`, `DATABASE.md`, `LOCAL_DEPLOYMENT.md`, `CHANGELOG.md`, `README.md` |
| `reviewer` | Nothing (read-only): analysis, independent review, authorized test runs (Verification Mode) |

The session agent works one domain at a time with the owning skill; no orchestrator. Specialists use Refactor Mode for refactors. Skills supplement this workflow and grant no permissions.

Cross-domain tasks go in order, each finished first: **game-systems → backend → frontend → docs-lore → reviewer**.

- game-systems writes a **rules handoff note**: changed definitions, snapshot fields, ruleset version, values the API must expose, docs to update.
- backend writes an **API contract note**: method and path, request and response fields with types, status and error codes, idempotency.

Notes go in the task's harness checkpoint (`.agents/harness/README.md`); the next domain starts from the note, not guesses. The reviewer gives a verdict before a task is reported as Implementation complete.
