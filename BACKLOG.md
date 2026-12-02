# Active Backlog

This is the working register of outstanding tasks for The Iron Guild. It is not a changelog, an audit history, or a source of engineering policy.

## How to use this backlog

- Follow [AGENTS.md](AGENTS.md), [BEST_PRACTICES.md](BEST_PRACTICES.md), [WORKFLOW.md](WORKFLOW.md), [architecture](docs/developer/ARCHITECTURE.md), and the applicable domain skill before working.
- Select the highest-priority actionable task whose dependencies are satisfied. Follow the domain handoff order in WORKFLOW.md.
- Claim a task by changing its status to In progress and recording the active owner/session. Do not work concurrently on overlapping files or responsibilities.
- Inspect current source before implementing. Audit candidates are not confirmed defects; record evidence and severity using WORKFLOW.md before remediation.
- Preserve stable IDs. Update scope, dependencies, status, and blockers as evidence changes. Split distinct findings into separate entries when needed.
- Remove completed or invalidated entries once their acceptance criteria and applicable review requirements are satisfied. If verification is deferred, retain only the outstanding verification task, with its scope and dependencies.
- Keep deferred tasks until explicitly resumed or cancelled. Do not use this file as authorization for protected changes, commits, pushes, tests, builds, migrations, or deployment.
- Do not accommodate obsolete development data. Preserve historical combat and reward snapshots according to AGENTS.md.

## Active register

REVIEW-001 to REVIEW-015 and VERIFY-001 are complete (Test-verified 2026-12-02: PHPUnit 158 passed, Pint, typecheck, format check and build passed) and removed per the rules above.

REVIEW-016 is complete (Test-verified 2026-12-02: typecheck, format check and build passed; accepted by user 2026-12-03 after manual check of the dispatch dialog) and removed per the rules above.

### Observations (not tasks)

- AdventurerController::offers/refreshOffers decide environment rules (`local`) in the controller; DocumentationController's `isLocal()` repeats the conditional route registration.
- Lazy `completeDue` is applied on some read endpoints (guild, roster, gear sources) but not others.
- GuildNewsController sets `Cache-Control` that `ApiHeaders` may already add (Inferred); PlayerDocuments::guildNews returns empty HTML when the file is missing (behavior preserved).
- Controllers load the guild both as `->guild` and `->guild()->firstOrFail()`.
