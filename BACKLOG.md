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

### REVIEW-017 — Complete due Hall upgrades before Hall-gated write checks

```text
Severity / Evidence:  Low / Potential risk (window bounded by the every-minute hall:complete-upgrades sweep)
Location:             app/Actions/Parties/ManageParty.php:28-31 — raid/siege group unlock check
                      app/Actions/Roster/RecruitAdventurer.php:24 — rosterCapacity() check
Rule:                 BEST_PRACTICES.md §8 — lazy on-request completion calls the owning completeDue()
Evidence:             Guild::hall() reads hall_level directly. Both actions check it under lockForUpdate without
                      UpgradeHall::completeDue, unlike DispatchExpedition and ExchangeSiegeSigils.
                      Research is not affected: Guild::effectiveResearchRanks() includes a due project.
Impact:               After an upgrade is due but before the sweep or another completing endpoint runs, a player can be
                      refused with raids_locked / siege lock or roster_full that the new Hall level allows.
Recommendation:       Call UpgradeHall::completeDue on the locked guild before the checks in both actions (backend).
Out of scope:         Read-only displays that may lag up to one sweep: RecruitmentBoard::offers fee/recruit level,
                      ListQuests adventurer_pay (Quest::victoryGold). Change only if separately approved.
Owner:                backend
Verification:         Deferred (backlog-wide); feature tests for both actions with a due, unswept upgrade.
Status:               Pending — recorded 2026-12-03; do not start until the user authorizes
```

### Observations (not tasks)

- AdventurerController::offers/refreshOffers decide environment rules (`local`) in the controller; DocumentationController's `isLocal()` repeats the conditional route registration.
- GuildNewsController sets `Cache-Control` that `ApiHeaders` may already add (Inferred); PlayerDocuments::guildNews returns empty HTML when the file is missing (behavior preserved).
- Controllers load the guild both as `->guild` and `->guild()->firstOrFail()`.
