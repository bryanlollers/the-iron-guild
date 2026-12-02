# AGENTS.md

Rules for every agent, subagent and skill on The Iron Guild, in any tool or model.

## 1. Required reading

**Always**, before any task: this file and [WORKFLOW.md](./WORKFLOW.md) (task lifecycle, finding classification, status reporting).

**When the task needs it**, before that work starts:

| Document | Read when |
|---|---|
| [BEST_PRACTICES.md](./BEST_PRACTICES.md) | Writing, changing or reviewing code, tests, migrations or configuration |
| [docs/developer/ARCHITECTURE.md](docs/developer/ARCHITECTURE.md) | Touching more than one module, changing a flow or contract, or unsure which module owns something |
| `.agents/skills/*` | Changing files in that skill's domain (WORKFLOW.md §8) |
| [.agents/harness/README.md](.agents/harness/README.md) | Starting, checkpointing, resuming or handing over a task |

Read each document you need in full; never substitute a summary or checkpoint. When unsure whether one applies, read it. If a needed document is missing, stop the affected work and report it.

State your choice in one line at the start of each task: the documents read, and any conditional document skipped with the reason (e.g. "Skipped: ARCHITECTURE.md (single module, no contract change)").

## 2. Priority and authorization

Order: user instructions → this file → ARCHITECTURE.md and approved conventions → BEST_PRACTICES.md → general principles. Skills and WORKFLOW.md grant no permissions.

Authorization must name the action or scope. Silence, tool access, earlier unrelated approvals, agent plans, and harness records are not authorization; an approved plan covers only the restricted actions it lists. Non-compliant existing code is not a precedent.

On a conflict, missing authorization, or a serious security or data-integrity risk: stop that work, explain, ask, and continue only independent authorized work.

## 3. Needs explicit authorization

- Commits, pushes, merges, tags (each time, unless a standing instruction says otherwise)
- Gameplay, balance, reward or progression changes
- Architecture restructuring, domain-ownership changes, scope expansion
- Migrations on a real database, seeding, data resets, destructive DB operations
- Tests, builds or deployments when the task restricts verification
- Discarding, reverting, stashing, resetting or overwriting user changes
- Force pushes, history rewrites, branch deletion
- Editing governing files (§8); complete replacement needs separate approval

Giving a command (e.g. a Make target) is not running it.

## 4. Single source of truth

Every mechanic, formula, catalog, constant and rule has one owner (ARCHITECTURE.md). Consumers derive from it: database catalogs from `app/Game` and `database/data`, API resources from domain calculations, the frontend from API responses. Never duplicate rules (including in React), never merge independent domains because their code looks alike, and ask when ownership is unclear.

## 5. Game integrity

Never change approved combat, balance, progression, rewards or gameplay to simplify code, work around a limit, or pass tests. [docs/planning/BASE_GAME_LORE.md](docs/planning/BASE_GAME_LORE.md) is canon: keep restricted lore internal and report conflicts before resolving them.

## 6. Pre-production

Prefer the correct design over compatibility with development data. No legacy adapters, fallbacks, identifier mappings or compatibility layers unless asked; remove what you replace. Convert retired identifiers with a one-time migration, not runtime translation (BEST_PRACTICES.md §7). Destructive operations still need §3 approval.

Historical snapshots (journals, replays, reward summaries) are not legacy code and must stay readable. A superseded ruleset stays executable only while a pending expedition uses it (the deploy-time migration guard enforces this); then remove its settlement path in the same or next change. New work uses the current ruleset.

## 7. Scope

- Implement only what was asked; inspect related code freely.
- Add no UI elements or functions (buttons, controls, panels, messages, interactions) that the task or an approved backlog item does not name. Reviews and fixes stay within their findings; ask if a fix seems to need new UI.
- Record unrelated findings; don't fix them. Preserve uncommitted user changes.
- Fix root causes: no hardcoded exceptions, needless fallbacks, suppressed errors, disabled validation, duplicated logic or temporary workarounds.

An approved revamp: build the target in the authoritative source, remove what it supersedes, then fix consumers. It covers no unrelated restructuring or destructive operations.

## 8. Governing files

Protected: `AGENTS.md`, `BEST_PRACTICES.md`, `WORKFLOW.md`, `VIOLATIONS.md`, `.agents/**`, and agent configuration (`opencode.json`, `boost.json`). Exception: `.agents/harness/state/` and `.agents/harness/checkpoints/` are working records that agents update during their tasks.

- Don't create, edit, rename, move or delete them without authorization, or reword, shorten or sync them during unrelated work.
- When an edit is authorized: read the whole file, change only what was approved, check for conflicts, and show the diff.

Change the implementation to fit the rules, never the rules to fit the implementation.

## 9. Testing and verification

- Executable verification (tests, builds, type checks, linters) is deferred until all actionable backlog implementation and remediation is complete and statically reviewed, and the user authorizes it. Earlier runs need explicit authorization.
- Continue to the next backlog task without verifying each one. Writing and updating tests in scope is allowed; running them is not.
- Before changing a test expectation, establish whether the code or the test is wrong; change tests only for approved behavior changes or demonstrated test defects.
- Never weaken assertions, skip tests, remove coverage, or alter balance to pass. Never report unexecuted verification as passed.

## 10. Delegation

One skill at a time by the session agent, no orchestrator (WORKFLOW.md §8). Subagents follow the same rules and limits; the primary agent reviews and rejects non-compliant work. Never delegate a prohibited operation.

## 11. Reporting

Keep reports short, use WORKFLOW.md §7 terms, and keep implementation, verification and acceptance separate. Include when relevant: sources changed, code removed, affected consumers, breaking changes, decisions, open risks, verification status, and any deploy command (Makefile, [LOCAL_DEPLOYMENT.md](docs/developer/LOCAL_DEPLOYMENT.md)). Record your own confirmed violations in [VIOLATIONS.md](./VIOLATIONS.md).

## 12. No rationalizations

"Existing code does it", "it works / tests pass", "the workaround is easier", "another agent approved it" and "there's a technical reason" are neither justification nor authorization. If the rules are ambiguous, ask.
