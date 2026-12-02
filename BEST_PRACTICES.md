# Engineering Best Practices

Technical standards for The Iron Guild. Rules and authorization: [AGENTS.md](./AGENTS.md). Process: [WORKFLOW.md](./WORKFLOW.md). Module ownership: [ARCHITECTURE.md](docs/developer/ARCHITECTURE.md).

## 1. Principles

KISS, DRY without premature abstraction, YAGNI, separation of concerns, and SOLID where it helps. Descriptive names, focused functions, guard clauses, named constants instead of magic numbers, and comments that explain *why*. Line count is not a quality measure.

## 2. Stack

PHP 8.3+ / Laravel 13 · MySQL 8.4 via Eloquent (SQLite in-memory for tests) · Laravel session guard, same-origin, Sanctum CSRF · Redis (predis) queue and Laravel Scheduler · React 19, TypeScript 5.9, React Router 7, Tailwind CSS 4, Vite 8 · PHPUnit 12, Pint, Prettier, `tsc`, Docker Compose, Makefile. Versions are in `composer.json` and `package.json`.

Use existing dependencies and framework features first. Add a package only for a demonstrated need, and explain why. Keep lockfiles intact; no unrelated upgrades.

## 3. Backend layers

Route → Form Request → Controller → Action → `app/Game` domain + Eloquent → API Resource. Jobs and console commands call the same Action.

| Layer | Owns | Must not |
|---|---|---|
| Routes (`routes/web.php`, `/api/v1`) | Endpoints, middleware, throttles | Contain logic |
| Form Requests (`app/Http/Requests`) | Input validation and normalization | Enforce domain invariants on their own |
| Controllers (`app/Http/Controllers`) | Call Actions, return Resources | Run queries, game rules or transactions |
| Actions (`app/Actions/<Module>`) | Use-case workflow, transaction boundary | Depend on Request or Response objects |
| Domain (`app/Game/<Module>`) | Formulas, rules, catalogs, combat | Touch HTTP, queues, or the clock (combat) |
| Models (`app/Models`) | Relationships, casts, scopes, model-owned behavior | Orchestrate workflows; hide writes in accessors |
| Resources (`app/Http/Resources`) | Response shape | Run hidden queries or recompute rules |
| Jobs / Commands (`app/Jobs`, `app/Console`, `routes/console.php`) | Invoke Actions | Duplicate Action logic |

No repositories that just wrap Eloquent, and no generic "manager" classes. Non-trivial reads (filtering, pagination, cross-module joins) go in a read Action named for the use case (e.g. `ListInventory`, `FindGearSources`); it never mutates state.

**Single write paths.** Every caller uses the owner; no other Action or command writes these directly (one-time conversion migrations excepted, §7):

- Material balances (`guild_materials`): `Actions/Inventory/MaterialStash` (`add`, `remove`, `quantity`, `quantities`, `listing`)
- Game notifications (`guild_notifications`): `Actions/Notifications/GameNotification`
- Achievements: `Actions/Guild/TrackAchievements`
- Hall, workshop and research timers: `completeDue()` in `UpgradeHall`, `ManageWorkshop`, `ManageResearch`

## 4. PHP

PSR-12 and the Pint config. Native types wherever meaningful; enums for closed sets (domain enums in `app/Game`, e.g. `EquipmentSlot`, `PartyKind`, `FormationType`, `AdventurerClass`; routes, requests and migrations use `Enum::values()` or `Rule::enum()`, not repeated literals); constants for fixed definitions; constructor injection; PHPDoc array shapes where native types can't express a contract. Avoid behavior-switching boolean flags, hidden side effects in reads, needless casts and inheritance, and deprecated APIs.

## 5. Authorization and security

- Every authenticated route is in the `auth:web` group.
- Load resources through the user's guild (`$guild->parties()->findOrFail($id)`) so foreign IDs return 404. Add a Policy only when authorization depends on more than guild ownership. *[Decision pending: confirm this replaces the generic "Policies/Gates" layer.]*
- Enforce gameplay eligibility on the server; frontend guards and disabled buttons are not security.
- No mass assignment of untrusted input (`forceFill` only with server-built values); bound parameters for raw SQL.
- Keep session regeneration on login, invalidation on logout, and rate limits on auth and password endpoints.
- Never expose secrets, stack traces or internals. API errors use the shared `{message, code[, errors]}` contract in `bootstrap/app.php`.
- `/docs` and its API stay local-only.

## 6. Game domain

- Each formula, threshold and catalog lives in one `app/Game` class or `database/data/*.json` file; seeders and migrations derive from it. Preserve approved calculation order, rounding, caps and modifiers.
- **Combat** (`app/Game/Combat`) is deterministic: combatants, encounter config and seed in; result, events and replay out. No DB, HTTP, queue or clock access. Journal and replay recording never affect the outcome.
- **Stats and Combat Power** come from `CharacterAttributes`, `EquipmentStats`, traits, research and `CombatPower`. Recruitment, inventory, dispatch and API presentation consume them and never recompute.
- **Snapshots:** dispatch freezes inputs into `expeditions.input_snapshot`; settlement uses only the snapshot and seed. Never recompute historical results with current rules.

## 7. Persistence

**Schema.** Migrations only, with correct types, nullability, foreign keys, unique constraints, and indexes for real queries. Protect consistency of guild ownership, gold and material balances, equipment slot uniqueness, party membership, adventurer availability and expedition settlement.

**Development-data conversion.** When a rename or retirement leaves old values in development data (slot names, achievement codes, notification links, research identifiers), convert them once in a migration, then delete every runtime translation; no aliases or fallback mappings in application code. Such a migration:

- uses the query builder (not models), so it stays valid as models change;
- runs in a transaction and chunks large tables;
- states in a docblock what it converts and whether `down()` can undo it;
- refunds or records any player-visible loss in guild activity;
- needs explicit authorization before it runs against a real database (AGENTS.md §3).

**Queries.** Eager-load to avoid N+1, select needed columns, paginate with stable ordering (cursor pagination where used), and use MySQL-specific features only when they clearly help.

**Transactions and locking.**

- The coordinating Action owns the transaction, with retries (e.g. `DB::transaction(..., 3)`).
- Lock the **guild row first**, then child rows (expedition, adventurers, items).
- Recheck mutable conditions after locking; change balances only under the guild lock.
- Keep transactions short, with no network calls; publish queue work **after commit**.
- Idempotent requests use a client key plus request hash (`dispatch_key`/`request_hash`, `request_key`); the same key with a different payload returns `409 idempotency_conflict`.

## 8. Queues and scheduling

- MySQL is the durable record; Redis only carries jobs. A lost job must never lose an expedition.
- Jobs pass IDs, recheck state, are safe to run twice, and call the same Action as recovery.
- Worker timeout (30 s) < queue retry visibility (`REDIS_QUEUE_RETRY_AFTER=90`).
- Scheduled sweeps run every minute, process bounded batches in stable order, isolate per-row failures, and use `withoutOverlapping()` where a run could exceed the interval.
- Timed completions (Hall, Workshop, Research) are finished by their Action's `completeDue()`. Sweeps and any lazy on-request completion both call it; never reimplement it.

## 9. API

Resource-oriented paths under `/api/v1` with correct verbs and status codes (`409` for game-state conflicts via `GuildConflict`, `422` for validation). Timestamps in UTC ISO-8601; `X-Server-Time` lets the client correct its clock. Keep each feature's TypeScript API types aligned with the Resources, and document contract changes in `docs/developer/API.md`.

## 10. Frontend structure

`resources/js/`: `main.tsx` (entry only) · `app/` (router, shell, route guards, lazy chunks) · `features/<domain>/` (screens, components, hooks, `<domain>Api.ts`, types) · `shared/` (api client, hooks, layouts, UI, utils).

- Features may import `shared`; `shared` never imports features; nothing imports `app` except `main.tsx`. Cross-feature imports are explicit and acyclic.
- Extend an existing feature for related work. Stay flat until subfolders clearly help. No barrel files.
- All HTTP goes through `shared/api/api.ts` (`request`, `ApiError`, idempotency keys, `AbortSignal`); endpoints live in the owning feature's `*Api.ts`.

## 11. React

- Functional components and hooks; focused components; hooks for reusable behavior; stable keys.
- **State:** local interaction state in the component; server data through `useGuildRead` and `useGuildPagination`; derive values during render; store IDs, not entity objects.
- **Effects** only for syncing with external systems (requests, timers, subscriptions, browser APIs), with full dependencies, cleanup, and abort or ignore of stale responses. User actions go in event handlers.
- Handle loading, empty, error, success and locked states. Prevent duplicate submits. Refresh affected data after mutations.
- **Time:** countdowns come from server timestamps plus `serverClock`; show "processing" until the server confirms. Client timers never decide completion.
- Memoize only for measurable benefit. No state-management libraries.

## 12. TypeScript

Strict types for API contracts and domain shapes; inference for trivial locals. No `any` (use `unknown` and narrow); discriminated unions for state variants. No non-null or `as` assertions or suppressions to silence errors. Never copy backend formulas to satisfy a type or a display.

## 13. Routing, build, and UI

- Keep Laravel's SPA routes (`routes/web.php`) and React Router routes (`app/AppRoutes.tsx`) in sync, including the redirects listed in [ARCHITECTURE.md](docs/developer/ARCHITECTURE.md#routes). Retired paths are removed outright, with stored links rewritten by migration, not kept as redirects. Keep lazy chunks (Replay, Docs) lazy.
- Use the Vite/Laravel integration only: no hardcoded asset names, no editing `public/build`.
- Reuse the design tokens and component styles in `resources/css/app.css`. Statically discoverable Tailwind classes, explicit variant maps, minimal `!important`.
- Accessibility: semantic elements, buttons for actions and links for navigation, labels and fieldsets, keyboard and focus support, dialog focus management, state never shown by color alone.
- No overlapping or clipped text, horizontal overflow, or unrequested redesigns.

## 14. Docker and configuration

Compose services `app`, `worker`, `scheduler` and `migrate` (one image), plus `mysql` and `redis`. Keep health checks, readiness dependencies, the named MySQL volume, loopback-only ports and the non-root runtime user. Read environment values through `config/*`; no secrets in source or images. Deploy through the Makefile ([LOCAL_DEPLOYMENT.md](docs/developer/LOCAL_DEPLOYMENT.md)).

## 15. Refactoring

Preserve inputs, outputs, errors, side effects, ordering, transaction and lock boundaries, and random draw order. Moving a query can change eager loading, lock timing or visibility; check them. Keep structural changes separate from behavior changes. Replace obsolete code through the AGENTS.md §7 revamp rules, not compatibility shims.

## 16. Testing

- `tests/Unit`: combat rules and simulator (golden fixtures), skills, targeting, stats and CP, equipment, traits, journal rendering.
- `tests/Feature`: HTTP contracts, auth, ownership, validation, persistence, idempotency, settlement and recovery, workshop, raids, siege.

Test observable behavior with deterministic seeds and a controlled clock (no sleeps). Mock only external boundaries. Cover success, failure and edge cases, including just before, exactly at, and just after `due_at`.

## 17. Verification commands

Run only when the task authorizes them.

| Check | Command |
|---|---|
| Backend tests | `docker compose exec app vendor/bin/phpunit` |
| PHP format | `docker compose exec app vendor/bin/pint --format agent` |
| Type check | `npm run typecheck` |
| Frontend format | `npm run format:check` |
| Production build (includes typecheck) | `npm run build` |

## 18. Pre-completion checklist

- [ ] Every governing document AGENTS.md §1 requires for this change was read.
- [ ] Responsibilities are in their owning layer and module; authoritative sources are reused.
- [ ] No duplicate formulas, parallel implementations or speculative abstractions.
- [ ] Transactions, lock order, rechecks and idempotency preserve the invariants.
- [ ] Auth, ownership scoping and validation are enforced on the server.
- [ ] Resources, TypeScript types, consumers and SPA routes are aligned.
- [ ] React state and effects follow §11; UI and accessibility are preserved.
- [ ] Superseded code within scope is removed.
- [ ] Verification is performed or reported as deferred.
