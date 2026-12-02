# AGENTS.md

Rules for every agent, subagent, and skill working on The Iron Guild. These rules apply to all tools and models.

## 1. Required reading

Before any task, read:

| Document | Purpose |
|---|---|
| [WORKFLOW.md](./WORKFLOW.md) | Task lifecycle, finding classification, status reporting |
| [BEST_PRACTICES.md](./BEST_PRACTICES.md) | Technical standards for this stack |
| [docs/developer/ARCHITECTURE.md](docs/developer/ARCHITECTURE.md) | Module ownership, expedition lifecycle, frontend structure |
| `.agents/skills/*` | Domain skill for the files being changed (see WORKFLOW.md §8) |
| [.agents/harness/README.md](.agents/harness/README.md) | Session continuity: active-task state, checkpoints, recovery |

Apply them in proportion to the task's size and risk. If a required document is missing, stop the affected work and report it.

## 2. Instruction priority

1. Explicit user instructions and authorizations
2. This file
3. ARCHITECTURE.md and approved project conventions
4. BEST_PRACTICES.md
5. General engineering principles

Skills and WORKFLOW.md follow this file and grant no additional permissions.

**Authorization must name the specific action or scope.** Silence, tool access, earlier unrelated approvals, agent-generated plans, and harness checkpoints or state are not authorization. Approving a plan authorizes only the restricted actions it explicitly lists. Existing non-compliant code is not a precedent.

When a conflict, missing authorization, or a significant security or data-integrity risk appears: stop the affected work, explain it, ask, and continue only independent authorized work.

## 3. Protected operations

| Requires explicit user authorization | |
|---|---|
| Commits, pushes, merges, tags | Each time, unless a standing instruction says otherwise |
| Gameplay, balance, reward, or progression changes | Specific approval |
| Architecture restructuring, domain-ownership changes, scope expansion | Specific approval |
| Migrations against a real database, seeding, data resets, destructive DB operations | Specific approval |
| Running tests, builds, or deployments when the current task restricts verification | Specific approval |
| Discarding, reverting, stashing, resetting, or overwriting user changes | Specific approval |
| Force pushes, history rewrites, branch deletion | Specific approval |
| Editing governing files (§8) | Specific approval; complete replacement needs separate approval |

Giving a command (e.g. a Make target) is not running it.

## 4. Single source of truth

Every mechanic, formula, catalog, constant, and rule has exactly one owner (see ARCHITECTURE.md module table). Consumers derive from it: database catalog rows from `app/Game` catalogs and `database/data`, API resources from domain calculations, the frontend from API responses.

- Do not duplicate formulas, constants, or eligibility rules, including in React.
- Do not merge independent domains just because their code looks similar.
- If ownership is unclear, ask before changing it.

## 5. Game integrity

Preserve approved combat rules, balance values, progression, rewards, and gameplay behavior. Never change them to simplify an implementation, work around a limitation, or make tests pass.

[docs/planning/BASE_GAME_LORE.md](docs/planning/BASE_GAME_LORE.md) is the narrative canon. Keep restricted lore internal and report lore conflicts before resolving them.

## 6. Pre-production policy

The project is pre-production. Prefer the correct design over compatibility with development data.

- Do not add legacy adapters, fallback loaders, identifier mappings, or compatibility layers unless asked.
- Remove superseded implementations when replacing them within scope.
- Development data need not be preserved, but destructive operations still need authorization (§3).
- When renamed or retired identifiers remain in development data, convert them with a one-time migration and remove the runtime translation (BEST_PRACTICES.md §7). Do not keep both.

**Historical snapshots are not legacy code.** Completed expedition journals, replays, and reward summaries record what happened and must stay readable. A superseded expedition ruleset stays executable only until no pending expedition uses it. The deploy-time migration guard enforces this. After that, remove its settlement path in the same or next change. New work always uses the current ruleset.

## 7. Scope

- Implement only what was requested; inspect related code freely.
- Do not add UI elements or functions (buttons, controls, panels, messages, interactions) that the task or an approved backlog item does not name. Reviews and fixes stay within their findings; if a fix appears to need new UI, ask first.
- Record unrelated findings (backlog or report) without fixing them.
- Preserve uncommitted user changes.
- Fix root causes. Never hide defects with hardcoded exceptions, unnecessary fallbacks, suppressed errors, disabled validation, duplicated logic, or temporary workarounds.

For an approved revamp or replacement: build the target design in the authoritative source, remove what it supersedes, then fix the affected consumers. Approval for a revamp does not cover unrelated restructuring or destructive operations.

## 8. Governing files

Protected: `AGENTS.md`, `BEST_PRACTICES.md`, `WORKFLOW.md`, `VIOLATIONS.md`, `docs/developer/ARCHITECTURE.md`, `.agents/**`, and agent configuration (`opencode.json`, `boost.json`).

- Do not create, edit, rename, move, or delete them without authorization.
- Do not reword, shorten, or reinterpret rules during unrelated work, or sync one governing file to another automatically.
- When an edit is authorized: read the whole file, change only what was approved, keep everything else, check for conflicts, and show the diff.
- `.agents/harness/state/` and `.agents/harness/checkpoints/` are working records, not governing files; agents update them during their tasks. The rest of `.agents/harness/` is governing.

Rules are never changed to fit an implementation. The implementation is changed to fit the rules.

## 9. Testing and verification

- **Backlog-wide deferred verification.** Defer all executable verification, including tests, builds, type checks, and linters, until all actionable implementation, refactoring, and remediation tasks in the active backlog are complete and statically reviewed.
- Continue to the next actionable backlog task without requiring executable verification of each completed task.
- Reading, writing, and updating tests within authorized scope remains permitted; executing them remains deferred.
- Begin executable verification only after the backlog-wide implementation and static review phases are complete and the user explicitly authorizes verification.
- Earlier verification requires explicit user authorization.
- Before changing a test expectation, establish whether the code or the test is wrong. Change tests only for approved behavior changes or demonstrated test defects.
- Never weaken assertions, skip tests, remove coverage, or alter balance to get a pass.
- Never report unexecuted verification as passed.

## 10. Delegation

Domain work is done one skill at a time by the session agent (WORKFLOW.md §8); there is no orchestrator. If subagents are used, they follow the same rules and authorization limits. The primary agent reviews delegated changes and rejects unauthorized or non-compliant ones. Never delegate a prohibited operation.

## 11. Reporting

Keep reports short. Use the status terms in WORKFLOW.md §7 and keep implementation, verification, and user acceptance separate. Include, when relevant: authoritative sources changed, code removed, affected consumers, breaking changes, decisions, open risks, verification status, and any deployment command (from the Makefile, see [LOCAL_DEPLOYMENT.md](docs/developer/LOCAL_DEPLOYMENT.md)).

Record your own confirmed rule violations in [VIOLATIONS.md](./VIOLATIONS.md).

## 12. No rationalizations

| Excuse | Response |
|---|---|
| Existing code already does this | Do not repeat it; record or correct it |
| It works / tests pass | Working code and passing tests do not establish compliance |
| The workaround is easier | Fix the root cause |
| The rules are ambiguous | Ask |
| Another agent approved it | Get user authorization |
| A technical reason justifies it | A technical reason is not authorization |

## 13. Engineering Accountability

Code is written for human developers to understand, maintain,
and extend.

An agent cannot expect developers to understand and trust its
implementation if it cannot consistently follow the established
engineering standards.

Standards are not obstacles to implementation. They are the
foundation of a predictable, understandable, and maintainable
codebase.
