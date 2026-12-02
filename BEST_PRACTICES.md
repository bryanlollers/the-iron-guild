# Engineering Best Practices

Technical standards for The Iron Guild. Rules and authorization are in [AGENTS.md](./AGENTS.md), process is in [WORKFLOW.md](./WORKFLOW.md), and module ownership is in [ARCHITECTURE.md](docs/developer/ARCHITECTURE.md).

## 1. Principles

KISS, DRY (without premature abstraction), YAGNI, and separation of concerns. Apply SOLID where it helps. Prefer code that is easy to read, debug, and change: descriptive names, focused functions, guard clauses, named constants instead of magic numbers, and comments that explain *why*. Line count is not a quality measure.

## 2. Stack

| Area | Technology (see `composer.json`, `package.json` for versions) |
|---|---|
| Backend | PHP 8.3+, Laravel 13 |
| Persistence | MySQL 8.4 via Eloquent; SQLite in-memory for tests |
| Auth | Laravel session guard, same-origin, Sanctum CSRF |
| Queue | Redis (predis) + Laravel Queue; Laravel Scheduler |
| Frontend | React 19, TypeScript 5.9, React Router 7, Tailwind CSS 4, Vite 8 |
| Tooling | PHPUnit 12, Pint, Prettier, `tsc`, Docker Compose, Makefile |

Use existing dependencies and framework features first. Add packages only for a demonstrated need, and explain why. Keep lockfiles intact and avoid unrelated upgrades.

## 3. Backend layers

```text
Route → Form Request → Controller → Action → app/Game domain + Eloquent → API Resource
                                       ↑
                         Job / Console command (same Action)
```

| Layer | Location | Owns | Must not |
|---|---|---|---|
| Routes | `routes/web.php` (`/api/v1`) | Endpoints, middleware, throttles | Contain logic |
| Form Requests | `app/Http/Requests` | Input validation and normalization | Enforce domain invariants on their own |
| Controllers | `app/Http/Controllers` | HTTP coordination; call Actions; return Resources | Run queries, game rules, or transactions |
| Actions | `app/Actions/<Module>` | Use-case workflow and transaction boundary | Depend on Request or Response objects |
| Domain | `app/Game/<Module>` | Formulas, rules, catalogs, combat | Touch HTTP, queues, or the clock (combat) |
| Models | `app/Models` | Relationships, casts, scopes, model-owned behavior | Orchestrate workflows; hide writes in accessors |
| Resources | `app/Http/Resources` | Response shape | Run hidden queries or recompute game rules |
| Jobs / Commands | `app/Jobs`, `app/Console`, `routes/console.php` | Invoke Actions | Duplicate Action logic |

No repositories that just wrap Eloquent, and no generic "manager" classes.

**Read Actions.** Non-trivial reads (filtering, pagination, joins across modules) live in a read Action named for the use case, such as `ListInventory`, `ListDungeonRaids`, `FindGearSources` or `FindMaterialSources`. Controllers stay thin: they validate, call the Action, and return a Resource. A read Action never mutates state.

**State owners.** When one piece of state has a single write path, every caller uses it:

| State | Owner |
|---|---|
| Material balances (`guild_materials`) | `Actions/Inventory/MaterialStash` (`add`, `remove`, `quantity`, `quantities`, `listing`) |
| Game notifications (`guild_notifications`) | `Actions/Notifications/GameNotification` |
| Achievements | `Actions/Guild/TrackAchievements` |
| Hall, workshop and research timers | `completeDue()` in `UpgradeHall`, `ManageWorkshop`, `ManageResearch` |

Never write these tables directly from another Action or command. One-time data-conversion migrations are the only exception (§7).

## 4. PHP

Follow PSR-12 and the Pint config. Use native types everywhere they're meaningful, enums for closed sets (domain enums live in `app/Game`, e.g. `EquipmentSlot`, `PartyKind`, `FormationType`, `AdventurerClass`; routes, requests and migrations use `Enum::values()` or `Rule::enum()` instead of repeating literals), constants for fixed definitions, constructor injection, and PHPDoc array shapes where native types can't express a contract. Avoid boolean flags that switch between unrelated behaviors, hidden side effects in reads, unnecessary casts and inheritance, and deprecated APIs.

## 5. Authorization and security

- Every authenticated route is in the `auth:web` group.
- **Ownership:** load resources through the authenticated user's guild (`$guild->parties()->findOrFail($id)`), so foreign IDs return 404. Add a Policy only when authorization depends on more than guild ownership. *[Decision pending: confirm this replaces the generic "Policies/Gates" layer.]*
- Enforce gameplay eligibility on the server; frontend guards and disabled buttons are not security.
- No mass assignment of untrusted input (use `forceFill` only with server-built values). Use bound parameters for raw SQL.
- Keep session regeneration on login and invalidation on logout. Keep rate limits on auth and password endpoints.
- Don't expose secrets, stack traces, or internals. API errors use the shared `{message, code[, errors]}` contract in `bootstrap/app.php`.
- `/docs` and its API stay local-only.

## 6. Game domain

- Each formula, threshold, and catalog lives in one `app/Game` class or `database/data/*.json` file. Seeders and migrations derive from it.
- Preserve approved calculation order, rounding, caps, and modifiers.
- **Combat** (`app/Game/Combat`) is deterministic: explicit combatants, encounter config, and seed in; result, events, and replay out. No DB, HTTP, queue, or clock access. Journal and replay recording must not affect the outcome.
- **Stats and Combat Power** come from `CharacterAttributes`, `EquipmentStats`, traits, research, and `CombatPower`. Recruitment, inventory, dispatch, and API presentation consume these and never recompute them.
- **Snapshots:** dispatch freezes inputs into `expeditions.input_snapshot`; settlement uses only the snapshot and seed. Never recompute historical results with current rules.

## 7. Persistence

**Schema.** Make changes only through migrations, with correct types, nullability, foreign keys, unique constraints, and indexes that match real queries. Check data that must stay consistent: guild ownership, gold and material balances, equipment slot uniqueness, party membership, adventurer availability, and expedition settlement.

**Development-data conversion.** When a rename or retirement leaves old values in development data (slot names, achievement codes, notification links, research identifiers), convert them once in a migration, then delete every runtime translation. Never keep aliases or fallback mappings in application code. Such a migration:

- uses the query builder (not models) so it stays valid as models change;
- runs in a transaction and processes large tables in chunks;
- states in a docblock what it converts and whether `down()` can undo it;
- refunds or records any player-visible loss in guild activity;
- needs explicit authorization before it runs against a real database (AGENTS.md §3).

**Queries.** Eager-load to avoid N+1, select only needed columns, paginate with stable ordering (cursor pagination where used), and use MySQL-specific features only when they clearly help.

**Transactions and locking.**

- The coordinating Action owns the transaction (with retries, e.g. `DB::transaction(..., 3)`).
- Lock in a consistent order: **guild row first**, then child rows (expedition, adventurers, items).
- Recheck mutable conditions after locking.
- Change balances only while holding the guild lock.
- Keep transactions short; no network calls inside them.
- Publish queue work **after commit**.
- Idempotent requests use a client key plus a request hash (`dispatch_key`/`request_hash`, `request_key`). The same key with a different payload returns `409 idempotency_conflict`.

## 8. Queues and scheduling

- MySQL is the durable record; Redis only carries jobs. A lost job must never lose an expedition.
- Jobs pass IDs, recheck state, are safe to run twice, and call the same Action as recovery.
- Worker timeout (30 s) < queue retry visibility (`REDIS_QUEUE_RETRY_AFTER=90`).
- Scheduled sweeps run every minute, process bounded batches with stable ordering, isolate per-row failures, and use `withoutOverlapping()` where a run could exceed the interval.
- Timed completions (Hall, Workshop, Research) are finished by the `completeDue()` method in their Action. Sweeps and any lazy on-request completion must both call that method; never reimplement it.

## 9. API

Resource-oriented paths under `/api/v1`, correct verbs and status codes (`409` for game-state conflicts via `GuildConflict`, `422` for validation). Return timestamps in UTC ISO-8601; `X-Server-Time` lets the client correct its clock. Keep the TypeScript API types in each feature aligned with the Resources, and document contract changes in `docs/developer/API.md`.

## 10. Frontend structure

```text
resources/js/
├── main.tsx      entry only
├── app/          router, shell, route guards, lazy chunks
├── features/<domain>/   screens, components, hooks, <domain>Api.ts, types
└── shared/       api client, hooks, layouts, UI, utils (no feature imports)
```

- Features may import `shared`; `shared` never imports features; nothing imports `app` except `main.tsx`. Keep cross-feature imports explicit and acyclic.
- Extend an existing feature for related work. Keep features flat until subfolders clearly help. No barrel files.
- All HTTP goes through `shared/api/api.ts` (`request`, `ApiError`, idempotency keys, `AbortSignal`). Endpoints live in the owning feature's `*Api.ts`.

## 11. React

- Functional components and hooks. Keep components focused; extract hooks for reusable behavior. Use stable keys.
- **State:** local interaction state lives in the component; server data comes through the existing hooks (`useGuildRead`, `useGuildPagination`); compute derived values during render; store IDs rather than entity objects.
- **Effects** are only for syncing with external systems (requests, timers, subscriptions, browser APIs). Declare full dependencies, clean up, and abort or ignore stale responses. User actions go in event handlers.
- Handle loading, empty, error, success, and locked states. Prevent duplicate submits. Refresh affected data after mutations.
- **Time:** countdowns come from server timestamps plus `serverClock`. Show "processing" until the server confirms completion; client timers never decide completion.
- Memoize only for measurable benefit. No state-management libraries.

## 12. TypeScript

Strict types for API contracts and domain shapes; inference for trivial locals. No `any` (use `unknown` and narrow). Use discriminated unions for state variants. No non-null or `as` assertions to silence errors, and no suppressed type errors. Never copy backend formulas to satisfy a type or a display.

## 13. Routing, build, and UI

- Keep Laravel's SPA routes (`routes/web.php`) and React Router routes (`app/AppRoutes.tsx`) in sync, including redirects (`/roster`, `/recruitment`, `/quests`, `/dungeon-raids`). Retired paths are removed outright, with stored links rewritten by migration, not kept as redirects. Keep lazy chunks (Replay, Docs) lazy.
- Use the Vite/Laravel integration only: no hardcoded asset names, no editing `public/build`.
- Reuse existing design tokens and component styles in `resources/css/app.css`. Use statically discoverable Tailwind classes, explicit variant maps, and minimal `!important`.
- Accessibility: semantic elements, buttons for actions and links for navigation, labels and fieldsets, keyboard and focus support, dialog focus management, and state never shown by color alone.
- No overlapping or clipped text, horizontal overflow, or unrequested redesigns.

## 14. Docker and configuration

Compose services: `app`, `worker`, `scheduler`, and `migrate` (one image), plus `mysql` and `redis`. Keep health checks, readiness dependencies, the named MySQL volume, loopback-only ports, and the non-root runtime user. Read environment values through `config/*`; keep secrets out of source and images. Run deployments through the Makefile ([LOCAL_DEPLOYMENT.md](docs/developer/LOCAL_DEPLOYMENT.md)).

## 15. Refactoring

Preserve inputs, outputs, errors, side effects, ordering, transaction and lock boundaries, and random draw order. Moving a query can change eager loading, lock timing, or visibility; check those. Keep structural changes separate from behavior changes. Replace obsolete code through the AGENTS.md §7 revamp rules, not by adding compatibility shims.

## 16. Testing

| Suite | Focus |
|---|---|
| `tests/Unit` | Combat rules and simulator (golden fixtures), skills, targeting, stats and CP, equipment, traits, journal rendering |
| `tests/Feature` | HTTP contracts, auth, ownership, validation, persistence, idempotency, settlement and recovery, workshop, raids, siege |

Test observable behavior with deterministic seeds and a controlled clock (no sleeps). Mock only external boundaries. Cover success, failure, and edge cases, including just before, exactly at, and just after `due_at`.

## 17. Verification commands

Run these only when the task authorizes them.

| Check | Command |
|---|---|
| Backend tests | `docker compose exec app vendor/bin/phpunit` |
| PHP format | `docker compose exec app vendor/bin/pint --format agent` |
| Type check | `npm run typecheck` |
| Frontend format | `npm run format:check` |
| Production build (includes typecheck) | `npm run build` |

## 18. Pre-completion checklist

- [ ] Responsibilities are in their owning layer and module; authoritative sources are reused.
- [ ] No duplicate formulas, parallel implementations, or speculative abstractions.
- [ ] Transactions, lock order, rechecks, and idempotency preserve the invariants.
- [ ] Auth, ownership scoping, and validation are enforced on the server.
- [ ] API Resources, TypeScript types, and consumers are aligned; SPA routes are in sync.
- [ ] React state and effects follow §11; UI and accessibility are preserved.
- [ ] Superseded code within scope is removed.
- [ ] Verification is performed or reported as deferred.
