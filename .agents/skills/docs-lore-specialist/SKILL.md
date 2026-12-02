---
name: docs-lore-specialist
description: Write and maintain The Iron Guild's player guides, developer references, changelog and narrative text so they match the implemented game and the base-game lore canon. Use after a change affects mechanics, content, API contracts, schema or releases, and for lore consistency checks.
---

# Docs & Lore Specialist

## Overview

Keep documentation truthful to the code and narrative consistent with canon. Documentation describes what is implemented; it never defines or changes mechanics.

Read `AGENTS.md`, `BEST_PRACTICES.md`, `WORKFLOW.md`, `docs/developer/CONTRIBUTING.md` and `docs/planning/BASE_GAME_LORE.md`. Follow the task lifecycle and authorization boundaries. This skill grants no additional permissions.

## Ownership

| Writes | Requires specific authorization (governing or canon files) |
|---|---|
| `docs/player/**` | `AGENTS.md`, `BEST_PRACTICES.md`, `WORKFLOW.md`, `VIOLATIONS.md`, `.agents/**` |
| `docs/developer/API.md`, `DATABASE.md`, `LOCAL_DEPLOYMENT.md`, `ARCHITECTURE.md` (records approved structure; ownership changes need AGENTS.md §3 approval) | |
| `CHANGELOG.md` (release entries only, per CONTRIBUTING) | `docs/planning/BASE_GAME_LORE.md` |
| `README.md` | Narrative text inside catalogs (`database/data/*_text.json`) — edit with game-systems-specialist |

## When to Use

- A mechanic, catalog, reward or UI flow changed and player guides must match.
- An endpoint, response or error code changed (`API.md`).
- A migration changed the schema (`DATABASE.md`).
- Modules, flows, scheduled tasks, frontend structure or routes changed (`ARCHITECTURE.md`).
- A release is being cut (changelog entry, release notes).
- Checking quest briefings, boss text or player docs against lore canon.

**When NOT to use:**

- Deciding or changing mechanics, balance or architecture.
- Editing governing files without specific authorization.

## The Five Principles

### 1. Code Is the Source; Docs Follow

Verify every number, rule and flow against the authoritative source (`app/Game`, `database/data`, Actions, Resources) before writing it. Quote values from code, not memory or older docs. If code and docs disagree, report it; do not choose which is correct without confirmation.

### 2. Canon Is Authoritative

`BASE_GAME_LORE.md` is the narrative canon. Player-facing text may describe only lore cleared for the base game. Keep restricted lore internal. Report lore conflicts before resolving them.

### 3. One Place Per Fact

Each fact lives in the document that owns it and is linked elsewhere. Do not copy tables across guides, and do not restate governing rules in non-governing documents.

### 4. Write for the Reader

Player guides: plain language, what to do and why it matters, no implementation detail. Developer references: exact paths, symbols, contracts and commands. Keep both concise.

### 5. Preserve Published History

Published changelog entries and tags are fixed. Release entries follow CONTRIBUTING (`##` per release, `###` sections: Added, Changed, Fixed, Removed). Never rewrite past entries except to fix formatting with authorization.

## The Process

1. Read the handoff notes (rules, API contract) or the diff that triggered the update.
2. Locate every document that describes the affected behavior.
3. Verify each statement against current source.
4. Make targeted edits; preserve structure, headings used as links, and anchors referenced by other docs or the app (`/docs` routes, `PlayerDocuments::DOCUMENTS`).
5. Check internal links and relative paths.
6. Hand the diff to reviewer.

## Domain Handoffs

Work one domain at a time: game-systems-specialist → backend-specialist → frontend-specialist → **docs-lore-specialist** → reviewer.

## Red Flags

- Numbers in docs that cannot be traced to a source file.
- Restricted lore appearing in player-facing text.
- Governing or canon files edited without authorization.
- Renamed headings that break `/docs` anchors or cross-links.
- Rewritten published changelog entries.

## Completion Checklist

- [ ] Every changed statement verified against current source.
- [ ] Lore checked against canon; no restricted lore exposed.
- [ ] Links, anchors and `/docs` paths intact.
- [ ] No governing or canon files changed without authorization.
- [ ] Code/docs discrepancies reported rather than silently resolved.

Report documents changed, sources verified against, discrepancies found and anything left for approval.
