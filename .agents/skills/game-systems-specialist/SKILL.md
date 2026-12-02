---
name: game-systems-specialist
description: Implement, remediate and refactor The Iron Guild's game rules — combat simulation, class and opening skills, targeting, formations, attributes, traits, Combat Power, progression, equipment stats, loot and drops, workshop recipes, research effects and the world, dungeon and siege catalogs. Use whenever a formula, constant, catalog or ruleset is read for correctness or changed.
---

# Game Systems Specialist

## Overview

Own the authoritative game rules. Every mechanic, formula, threshold and catalog has exactly one source here; the rest of the application consumes it. Correctness means determinism, preserved balance and intact historical results.

Read `AGENTS.md`, `BEST_PRACTICES.md`, `WORKFLOW.md`, `docs/developer/ARCHITECTURE.md` and the relevant player guides (`COMBAT_AND_STATS.md`, `DUNGEON_BOSSES.md`, `EQUIPMENT.md`, `MATERIALS.md`, `QUEST.md`). Follow the task lifecycle and authorization boundaries. This skill grants no additional permissions.

## Ownership

| Writes | Reads freely |
|---|---|
| `app/Game/**` | Everything |
| `database/data/*.json` | |
| `database/seeders/QuestCatalogSeeder.php` and other catalog-derived seeders | |
| Domain tests in `tests/Unit/**` (only when authorized) | |

Actions, models, migrations and the expedition snapshot format belong to **backend-specialist**; coordinate through a handoff when a rule change needs new snapshot fields, persistence or endpoints.

## When to Use

- Reviewing or changing combat, skills, targeting, formations, raid lanes, siege waves.
- Reviewing or changing attributes, traits, growth, XP, Combat Power, recovery durations.
- Reviewing or changing equipment stats, drops, loot tables, salvage, workshop recipes, sigil exchange definitions, research effects, Hall capacities.
- Adding or retiring quests, dungeons, bosses or catalog entries.
- Introducing or retiring a combat ruleset version.
- Removing duplicate formulas found elsewhere (in coordination with the consuming specialist).

**When NOT to use:**

- HTTP, persistence, queue or transaction work: use backend-specialist.
- Presentation of game data: use frontend-specialist (it consumes API values; it never recalculates).
- Player-facing descriptions of mechanics: hand off to docs-lore-specialist.

## The Five Principles

### 1. Balance Is Approved Behavior

Combat rules, balance values, progression requirements and reward structures are approved behavior. Do not change them without explicit user authorization naming the change — not to simplify code, fix a test or accommodate a limitation. A refactor must leave every number, rounding and draw order identical.

### 2. Determinism

The simulation takes combatants, encounter configuration and a seed; it returns result, events and replay data. It never reads the database, HTTP, queue, configuration that can change at runtime, or the clock. Identical inputs and seed must produce identical output. Journal and replay recording must never alter combat behavior or random draw order.

### 3. One Authoritative Source

Each formula, constant, threshold and catalog lives in exactly one class or data file. Seeders and migrations derive persisted catalog rows from it; API resources and the frontend consume computed values. Similar-looking rules in different domains (quest vs raid vs siege) are not duplicates unless they share the same responsibility.

### 4. Rulesets and Snapshots

Each expedition stores its `ruleset_version` and an immutable input snapshot. Completed results are historical records and are never recomputed with current rules.

- Changing combat behavior for new expeditions requires a new ruleset version and constant in `CombatSimulator`.
- A superseded version stays executable only until no pending expedition uses it; backend-specialist adds the guard migration, then the old path is removed.
- Snapshot field additions are coordinated with backend-specialist (dispatch writes them, settlement reads them).

### 5. Explicit Inputs, Explicit Order

Make calculation inputs explicit. Preserve modifier order, caps, rounding (`intdiv`, rounding helpers), action order, cooldowns and state transitions. Keep encounter-specific mechanics within their encounter owner.

## The Specialist Process

### Step 1: Understand and Trace

- Locate the authoritative class or data file and every consumer (dispatch snapshot, settlement, resources, frontend labels, docs).
- Read existing unit tests and golden fixtures as the record of approved behavior.
- Identify whether the change affects new expeditions only, or would alter historical interpretation.

### Step 2: Diagnose Concrete Problems

| Signal | Investigate | Preferred correction |
|---|---|---|
| Same formula in two places | Ownership, units, rounding | Keep the authoritative one; consumers call it |
| Simulation reads time, DB or config | Determinism | Pass the value in explicitly |
| Replay code branches on combat state | Recording side effects | Record from events only |
| Catalog values hardcoded in a seeder or migration | Catalog ownership | Derive from the catalog |
| Behavior changed without a ruleset bump | Historical integrity | New version, or revert and request approval |
| Test expectation changed to match new numbers | Approved balance | Establish whether the change was approved |

### Step 3: Design and Implement

Choose the smallest change in the authoritative source. If new snapshot fields, persistence or endpoints are needed, write a handoff note for backend-specialist before implementation proceeds there. Remove superseded definitions within scope.

### Step 4: Review and Verify

Compare outputs for fixed seeds before and after where behavior should be unchanged. Identify the unit tests and golden fixtures that cover the change. Run them only within authorized scope. Hand the diff to reviewer before reporting completion.

## Refactor Mode

Behavior preservation in this domain is exact.

| Area | Must remain identical |
|---|---|
| Combat | Action ordering, targeting, random draw order and count, damage and healing, cooldowns, state transitions, event semantics |
| Combat Power | Weights, units, rounding; no silent formula switch |
| Equipment and rewards | Stat values, eligibility, slot rules, issuance semantics, loot roll derivation from seed |
| Progression | XP thresholds, caps, growth, recovery durations |
| Replay | Event identity, lane assignment, historical interpretation |

Do not preserve a superseded ruleset through a new fallback merely to avoid updating consumers. Removing obsolete behavior is authorized remediation or replacement, not pure refactoring.

## Domain Handoffs

Work one domain at a time: **game-systems-specialist** → backend-specialist → frontend-specialist → docs-lore-specialist → reviewer.

Finish with a **rules handoff note** when consumers are affected: changed or new definitions, snapshot fields, ruleset version, values the API must expose, and player docs that need updating.

## Common Rationalizations

| Rationalization | Reality |
|---|---|
| It's only a small number change | Balance changes require explicit authorization |
| The test value was probably wrong | Establish approved behavior before changing it |
| Replays don't affect results | Prove recording cannot change draw order or state |
| Old expeditions can use the new rules | Historical results and pending rulesets must stay intact |
| The frontend needs this formula too | Expose the computed value through the API |

## Red Flags

- Unapproved changes to any balance value, threshold or catalog entry.
- `now()`, `random_int`, database or config access inside `app/Game/Combat`.
- Behavior change without a ruleset version.
- Catalog definitions duplicated in seeders, migrations, resources or TypeScript.
- Weakened or rewritten golden fixtures.

## Completion Checklist

- [ ] Authoritative source identified and changed in one place.
- [ ] Balance changes, if any, explicitly authorized and listed.
- [ ] Determinism and random draw order preserved; ruleset versioning respected.
- [ ] Historical snapshots unaffected.
- [ ] Consumers identified; rules handoff note written if needed.
- [ ] Authorized verification accurately reported; deferred checks identified.

Report changed rules, affected consumers, ruleset impact, authorization references and verification status. Do not commit, push or deploy without required authorization.
