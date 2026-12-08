# Architecture

How The Iron Guild is built and who owns what. Standards: [BEST_PRACTICES.md](../../BEST_PRACTICES.md). Rules: [AGENTS.md](../../AGENTS.md). Keep this document current: an outdated architecture doc is a defect.

## Runtime

One Laravel modular monolith with a same-origin React SPA.

| Service | Role |
|---|---|
| `app` | `php artisan serve` on 127.0.0.1:8000; Blade shell, Vite assets, `/api/v1` |
| `worker` | `queue:work redis --timeout=30 --tries=3 --backoff=5` |
| `scheduler` | `schedule:work` (minute sweeps) |
| `migrate` | `migrate --force` once, then exits; other app services wait for it |
| `mysql` 8.4 | Durable state, sessions and cache (named volume `mysql-data`) |
| `redis` 7.4 | Queue transport only |

`app`, `worker`, `scheduler` and `migrate` share the `iron-guild:local` image (Node asset build, then PHP 8.5 CLI running as `www-data`). Sessions live in MySQL, so a Redis outage signs no one out. Authentication uses the web session guard with Sanctum CSRF; all API routes run on the web middleware stack.

The Windows desktop app runs the same code under NativePHP, with SQLite, a database queue and an in-app scheduler in place of these services. See [DESKTOP_APP.md](DESKTOP_APP.md).

## Modules

| Module | Backend | Owns |
|---|---|---|
| Accounts | `Actions/Accounts`, `SessionController` | Registration (creates user and guild), login and logout, password reset (`ResetAccountPassword`) |
| Guild | `Actions/Guild`, `Game/Guild`, `Models/Guild` | Gold, Hall levels and upgrades (`GuildHall`, `UpgradeHall`, incl. the upgrade-ready notice), research (`ResearchCatalog`, `ManageResearch`), achievements and titles, activity feed (`ListGuildActivity`) |
| Notifications | `Actions/Notifications`, `GameNotificationController` | Cross-domain service used by every module; notifications are addressed to a guild but not owned by Guild. `GameNotification` is the only writer of `guild_notifications` (sending, `NotificationSection`, unread counts, mark-as-read). `ShowInbox` finishes due timers before reading |
| Documentation | `Actions/Documentation`, `DocumentationController`, `GuildNewsController` | `/docs` (`PlayerDocuments::DOCUMENTS`: player guides and changelog only; governing and developer docs are never served), guild news, safe markdown rendering |
| Roster | `Actions/Roster`, `Game/Roster` | Classes, attributes and growth, traits, XP and levels (`Progression`), recovery time, recruitment board (offers, refresh, locks, special recruits), dismissal |
| Parties | `Actions/Parties`, `Game/Roster/PartyKind` | Saved lineups by kind: quest parties, raid groups (2 × 4, second formation), siege groups (6 × 4, per-party formations) |
| Inventory | `Actions/Inventory`, `Game/Inventory` | Item definitions, slots (`EquipmentSlot`: weapon, body, accessory), stats and types, drops and quest loot, equip/unequip/auto-equip, salvage, listing, gear sources; **`MaterialStash` is the only writer of `guild_materials`** |
| Workshop | `Actions/Workshop`, `Game/Inventory/WorkshopCatalog` | Processing and forging queue, material sources, Iron Crown Sigil exchange |
| World & content | `Game/WorldCatalog`, `FrontierCatalog`, `DungeonCatalog`, `SiegeCatalog`, `database/data/*.json`, `QuestCatalogSeeder` | Regions, 180 quests, 10 dungeons (Normal/Hard via `DungeonMode`, which owns the Hard raid code convention; lanes, bosses), Siege of the Iron Crown |
| Expeditions | `Actions/Expeditions`, `Jobs/ResolveExpedition`, `RecoverExpeditions` | Dispatch, settlement, rewards, recovery sweep, journals and replays |
| Combat | `Game/Combat` | Pure deterministic simulation (`CombatSimulator`, `SiegeBattle`), rules, class and opening skills, targeting, formations, Combat Power, journal rendering, replay export |

Each module's `app/Game` classes and data files are authoritative for its rules; other modules call them, never copy them.

## Request path

`routes/web.php` → Form Request → Controller → Action → `app/Game` + Eloquent → API Resource. Layer responsibilities, enum usage and authorization rules are in [BEST_PRACTICES.md](../../BEST_PRACTICES.md) §3–5. Current state:

- Read Actions: `ListInventory`, `ListDungeonRaids`, `FindGearSources`, `FindMaterialSources`, `FindEquipmentOptions`, `ReadRoster`, `ReadParties`, `ListGuildActivity`, `ReadExpeditionRecord`, `ShowInbox`.
- Route constraints use enums (e.g. `whereIn('slot', EquipmentSlot::values())`); non-game sets use their owning module's enum (e.g. `NotificationSection`).
- There are currently no Policies; ownership is enforced through the user's guild.
- `GuildConflict` → `409 {message, code}`; validation → `422 {message, code: validation_failed, errors}`; other errors → `{message, code}` (`bootstrap/app.php`).
- `ApiHeaders` adds `Cache-Control: no-store` and `X-Server-Time` to every API response.
- Retryable mutations (dispatch, workshop jobs, sigil exchange) take a client idempotency key and store a request hash.

## Expedition lifecycle

Quests, dungeon raids and the siege share one dispatch → settle pipeline. Combat is turn-based: initiative is fixed at the start of each turn, each living combatant acts once, and speed readiness and delays carry over.

**Rulesets** (stored per expedition in `ruleset_version`):

| Version | Constant | Used for |
|---|---|---|
| 12 | `REPLAY_VERSION` | Quests |
| 13 | `MARKED_STRIKE_VERSION` | Dungeon raids (lanes, objectives, marked strike) |
| 14 | `SIEGE_VERSION` | Siege waves |

Settlement accepts only these versions. A ruleset can be retired only when no pending expedition uses it; the migration `require_completed_legacy_expeditions` blocks deployment while older pending rows exist. Completed journals and replays from any version stay readable (`CombatSimulator::modelName()` labels versions 8–11 as turn-based).

**Development-data conversions** (irreversible), done once by migration rather than translated at runtime:

- `2026_12_02_000000_remove_legacy_compatibility_data`: `accessory` slot → `charm` (reversed by `000002` below); drops `legacy_eligibility`; rewrites `/crafting` notification links; merges or refunds retired research projects.
- `2026_12_02_000001_rename_ten_strong_achievement`: `ten-strong` → `eight-strong`.
- `2026_12_02_000002_restore_accessory_equipment_slot`: restores `accessory` in item definitions, inventory items, quest loot tables, pending expedition snapshots, and unfinished, uncancelled Workshop outputs. Completed expedition and Workshop records keep the identifiers recorded at the time.

**Steps**

1. **Dispatch** (`DispatchExpedition`), in one transaction with the guild row locked: resolve idempotent retries by `dispatch_key`; complete any due Hall upgrade; validate the quest, unlock level, party kind and shape, member availability and recovery, and that no expedition is active for the destination; freeze `input_snapshot` (members' combat profiles, formations, enemies or waves, rewards, research modifiers) and a random 32-byte seed; set `due_at` from server UTC. After commit, `PublishExpedition` enqueues `ResolveExpedition` delayed to `due_at`, rounded up to the next second. A failed enqueue is logged and the pending row waits for recovery.
2. **Simulate** (`SettleExpedition`): return if the expedition is missing, not pending or not due; simulate from snapshot and seed outside any transaction; render the journal and replay.
3. **Settle**, one transaction (3 attempts) locking the guild, then the expedition, and rechecking it is due: complete due Hall upgrades; award XP (capped by Hall level), recovery timers for fallen members, gold minus adventurer pay, loot, materials, and siege loot or sigils; write the journal and replay and mark it completed; update the next-expedition pointer, activity, notifications and achievements. A completed row turns duplicate jobs into no-ops.
4. **Recover**: `expeditions:recover` runs every minute, re-enqueues all due pending rows (cursor pages of 100 by `due_at, id`), and warns when the oldest is more than 5 minutes overdue. Duplicate jobs are harmless.
5. **Retry policy**: job timeout 30 s, 3 tries, backoff 5 s / 30 s, Redis visibility 90 s. When retries run out, the job logs and leaves the row pending for the next sweep.

## Scheduled tasks

All run every minute: `expeditions:recover` (re-enqueue overdue expeditions), `hall:complete-upgrades` (finish due Hall construction), `workshop:complete-jobs` (finish due processing and forging), `research:complete` (finish due research). Each sweep calls its module's `completeDue`, so the logic runs in one place.

## Frontend

- `main.tsx`: entry.
- `app/`: AppRoot (lazy Replay and Docs chunks), App shell, AppRoutes, LostTrail (404), SiteFooter.
- `features/`: achievements, adventurers, auth, battle-replay, combat, documentation, expeditions, guild, inventory, notifications, parties, quests, recruitment, research, workshop.
- `shared/`: api (`request`/`ApiError`), components, hooks (`serverClock`, `useGuildRead`, `useGuildPagination`), layouts (`GuildPage`), utils.

Dependencies flow `app → features → shared` only. Each feature owns its `*Api.ts` endpoints and types.

### Routes

| Route | Screen |
|---|---|
| `/login`, `/register`, `/forgot-password`, `/reset-password/:token` | Guest auth screens |
| `/guild` | Overview: gold, Hall, roster capacity and CP, active timers, activity |
| `/adventurers` (`?tab=recruitment`) | Roster by class and CP; recruitment board |
| `/roster/:id` | Adventurer details: stats, XP, traits, skills, equipment, recovery |
| `/parties`, `/parties/:id` | Parties, raid groups, siege groups; slot and formation editing |
| `/contract-board` (tabs: quests, raids, expeditions) | Quests, dungeon raids, siege, active and past expeditions |
| `/expeditions/:id` | Countdown → processing → journal with rewards |
| `/expeditions/:id/replay` | Standalone replay viewer (lazy) |
| `/inventory` | Equipment and materials, salvage, auto-equip, gear sources |
| `/workshop` | Processing and forging queue, sigil exchange |
| `/guild/hall` | Hall upgrades, research |
| `/achievements` | Achievements and titles |
| `/docs`, `/docs/:document` | Local-only player guides and changelog (lazy) |

Redirects: `/` → `/guild` or `/login`; `/roster` → `/adventurers`; `/recruitment` → recruitment tab; `/quests` and `/dungeon-raids` → contract board tabs. Unknown routes show `LostTrail`. Every SPA path must also exist in `routes/web.php`.

### Client behavior

- Guests are redirected to `/login`; signed-in users on guest screens go to `/guild`.
- Countdowns use `due_at` plus the `X-Server-Time` offset. The client polls active expeditions while visible, refetches on focus and when a countdown expires, and shows "processing" until the server confirms completion.
- Server data loads through `useGuildRead` and `useGuildPagination` (cancellation, stale-response protection, cursor pagination). Background refreshes keep local state.
- Journal text renders as escaped plain text.

## Related references

[API](API.md) · [Database](DATABASE.md) · [Local deployment](LOCAL_DEPLOYMENT.md) · [Contributing](CONTRIBUTING.md) · [Combat & stats](../player/COMBAT_AND_STATS.md) · [Dungeon bosses](../player/DUNGEON_BOSSES.md) · [Endgame](../planning/ENDGAME.md)
