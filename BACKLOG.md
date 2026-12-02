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

Priority is execution order, not a substitute for the severity scale in WORKFLOW.md. Reprioritize confirmed critical or high findings before lower-impact work.

| ID | Priority | Owner | Status | Depends on |
| --- | --- | --- | --- | --- |
| AUD-001 | P1 | game-systems-specialist | Pending | — |
| AUD-002 | P1 | backend-specialist | Pending | AUD-001 |
| AUD-003 | P1 | frontend-specialist | Pending | AUD-002 |
| AUD-004 | P2 | frontend-specialist | Pending | AUD-003 |
| DOC-001 | P2 | docs-lore-specialist | Pending | AUD-001–004 |
| REV-001 | P2 | reviewer | Pending | AUD-001–004, DOC-001 |
| VER-001 | P3 | reviewer | Deferred (user-approved) | REV-001, explicit verification approval |
| FE-002 | Deferred | frontend-specialist | Deferred (user-approved) | Approved Auto-Fill scoring requirements |
| FE-003 | Deferred | frontend-specialist | Deferred (user-approved) | Approved Auto-Fill recommendation requirements |

## P1 — Cross-domain authoritative rules and contracts

### AUD-001 — Game-system definition audit

**Status:** Pending  
**Owner:** game-systems-specialist  
**Evidence:** Unverified audit scope

Inspect current game-system definitions and their consumers for duplicated or superseded rules. Prioritize party structure, formation rules, combat/stat/CP ownership, equipment slot definitions, progression thresholds, and siege/raid catalog rules. Revalidate earlier combat audit candidates against the current branch rather than assuming historical findings remain open.

**Completion criteria**
- [ ] Identify authoritative definitions and trace affected consumers across domains.
- [ ] Record confirmed outstanding defects with stable IDs, severity, evidence, location, impact and owner.
- [ ] Resolve authorized game-system defects without changing approved balance, deterministic behavior or lore.
- [ ] Provide rules handoff for affected backend and frontend consumers.

### AUD-002 — Backend consumer and contract audit

**Status:** Pending  
**Owner:** backend-specialist  
**Evidence:** Unverified audit scope

Trace current consumers of party capacity, equipment slots, formation rules, raid unlock thresholds and sigil exchange cost. Review outstanding backend architecture candidates against current source, including settlement snapshots, read-side mutations, resource queries, migration reproducibility, and controller responsibilities. Treat historical audit observations as leads, not established current defects.

**Completion criteria**
- [ ] Verify authoritative rule consumption and remove confirmed redundant definitions within authorized scope.
- [ ] Verify party saving accepts incomplete lineups while raid/siege dispatch requires full qualifying groups.
- [ ] Verify eligibility assessment and dispatch validation contracts, ownership and concurrency boundaries.
- [ ] Verify historical snapshots are not reconstructed using current gameplay rules.
- [ ] Record and remediate confirmed defects in severity order; hand off affected API contracts.

### AUD-003 — Frontend consumer audit

**Status:** Pending  
**Owner:** frontend-specialist  
**Evidence:** Unverified audit scope

Trace remaining frontend consumers of equipment slots, party structure, formation metadata, raid unlock levels, eligibility assessments and sigil exchange cost. Include party cards, formation lists, contract boards, inventory, workshop and relevant expedition displays. Distinguish live lineup rules from historical replay presentation.

**Completion criteria**
- [ ] Verify TypeScript contracts match current backend resources.
- [ ] Remove confirmed competing live gameplay definitions and obsolete compatibility branches within scope.
- [ ] Preserve historical snapshot rendering and approved UI behavior.
- [ ] Leave Auto-Fill scoring and recommendations unchanged pending FE-002/003.
- [ ] Record any remaining confirmed defects and affected consumers.

## P2 — Architecture and documentation

### AUD-004 — Frontend architecture and obsolete implementation review

**Status:** Pending  
**Owner:** frontend-specialist  
**Evidence:** Unverified audit scope

Review feature boundaries, dependency direction, component responsibilities, shared API transport, request cancellation, pagination, invalidation, mutation retries, loading/error/empty states and derived state. Identify unused or superseded code through actual reference tracing, including dynamic imports and routes.

**Completion criteria**
- [ ] Record confirmed findings and resolve authorized defects in severity order.
- [ ] Remove obsolete code only after verifying consumers and intended behavior.
- [ ] Preserve established styling, semantic markup, accessibility and route behavior.
- [ ] Avoid unrelated redesigns, new dependencies and speculative abstractions.

### DOC-001 — Reconcile outstanding documentation

**Status:** Pending  
**Owner:** docs-lore-specialist

**Completion criteria**
- [ ] Reconcile API documentation with current contracts, including lineup_structure, raid_unlock_level, accessory slots and exchange_cost.
- [ ] Review prior player-documentation changes against current implementation and approved canon.
- [ ] Identify stale architecture/governing documentation and obtain separate authorization before editing protected files.
- [ ] Ensure documentation describes current behavior rather than proposed or obsolete mechanics.

### REV-001 — Final static remediation review

**Status:** Pending  
**Owner:** reviewer

**Completion criteria**
- [ ] Review complete remediation branch diff and relevant unchanged consumers against governing documents.
- [ ] Reconcile earlier backend and combat audit candidates with current implementation; retain only supported outstanding work.
- [ ] Review FE-001, FE-004, FE-005, FE-006, FE-007 and FE-009 changes, including API and UI consistency, concurrency and historical data boundaries.
- [ ] Return confirmed defects to the owning domain; record reviewer verdict under WORKFLOW.md.
- [ ] Do not claim functional verification from static inspection.

## P3 — Verification

### VER-001 — Authorized functional verification

**Status:** Deferred (user-approved)  
**Owner:** reviewer  
**Blocker:** Explicit user approval to execute tests/builds after remediation and static review.

**Completion criteria**
- [ ] Backend PHPUnit and authorized PHP formatting checks.
- [ ] TypeScript type checking, frontend formatting checks and production build.
- [ ] Verify incomplete lineup saving, full raid/siege dispatch requirements, missing/invalid eligibility, refresh/retry/pagination, concurrent changes and server rejection.
- [ ] Verify equipment accessory contracts, formation metadata, raid unlocks, historical journals and sigil exchange displays.
- [ ] Record actual outcomes, resolve defects through owners, and rerun authorized checks as needed.

## Deferred gameplay-related work

### FE-002 — Auto-Fill Party scoring

**Status:** Deferred (user-approved)  
**Owner:** frontend-specialist  
**Blocker:** Scoring requirements are not finalized.

Do not change scoring weights, role priorities, or backend dependencies until requirements are approved. Once resumed, establish the authoritative scoring owner and acceptance criteria before implementation.

### FE-003 — Auto-Fill Party recommendations

**Status:** Deferred (user-approved)  
**Owner:** frontend-specialist  
**Blocker:** Recommendation and placement requirements are not finalized.

Do not change candidate selection, placement, formation-specific behavior or recommendation semantics until approved. Coordinate with FE-002 if the approved design shares a root cause.
