# Architecture

How The Iron Guild is built and who owns what. Project rules are in [AGENTS.md](../../AGENTS.md).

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
| Notifications | `Actions/Notifications`, `GameNotificationController` | `GameNotification` delivers notices, reads the inbox and unread counts, and marks notices as read. The inbox reads persisted notices. Each domain owns the work that produces its notices |
| Documentation | `Actions/Documentation`, `DocumentationController`, `GuildNewsController` | `/docs` (`PlayerDocuments::DOCUMENTS`: player guides and changelog only; governing and developer docs are never served), guild news, safe markdown rendering |
| Roster | `Actions/Roster`, `Game/Roster` | Classes, attributes and growth, traits, XP and levels (`Progression`), recovery time, recruitment board (offers, refresh, locks, special recruits), dismissal |
| Parties | `Actions/Parties`, `Game/Roster/PartyKind` | Saved lineups by kind: quest parties, raid groups (2 × 4, second formation), siege groups (6 × 4, per-party formations) |
| Inventory | `Actions/Inventory`, `Game/Inventory` | Item definitions, slots (`EquipmentSlot`: weapon, body, accessory), stats and types, drops and quest loot, equip/unequip/auto-equip, salvage, listing, gear sources; **`MaterialStash` is the only writer of `guild_materials`** |
| Workshop | `Actions/Workshop`, `Game/Inventory/WorkshopCatalog` | Processing and forging queue, material sources, Iron Crown Sigil exchange. The guild overview requests the first pending job through the dedicated Workshop endpoint |
| World & content | `Game/WorldCatalog`, `FrontierCatalog`, `DungeonCatalog`, `SiegeCatalog`, `database/data/*.json`, `QuestCatalogSeeder` | Regions, 180 quests, 10 dungeons (Normal/Hard via `DungeonMode`, which owns the Hard raid code convention; lanes, bosses), Siege of the Iron Crown |
| Expeditions | `Actions/Expeditions`, `Jobs/ResolveExpedition`, `RecoverExpeditions` | Dispatch, settlement, rewards, recovery sweep, journals and replays |
| Combat | `Game/Combat` | Pure deterministic simulation (`CombatSimulator`, `SiegeBattle`), rules, class and opening skills, targeting, formations, Combat Power, journal rendering, replay export |

Each module's `app/Game` classes and data files are authoritative for its rules; other modules call them, never copy them.

## Request path

`routes/web.php` → Form Request → Controller → Action → `app/Game` + Eloquent → API Resource.

- Read Actions: `ListInventory`, `ListDungeonRaids`, `FindGearSources`, `FindMaterialSources`, `FindEquipmentOptions`, `ReadRoster`, `ReadParties`, `ListGuildActivity`, `ReadExpeditionRecord`.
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

These are the current rulesets. History, journals, replays, victory-based progression, party availability and recovery use only expeditions with a current ruleset. Retired expeditions and their journals remain stored. Existing rewards and earned achievements are retained. The migration `require_completed_legacy_expeditions` requires older pending rows to settle before it can run. The [deployment workflows](LOCAL_DEPLOYMENT.md#deploy-with-make) check this requirement before and after stopping application services.

**Development-data conversions** (irreversible), done once by migration rather than translated at runtime:

- `2026_12_02_000000_remove_legacy_compatibility_data`: `accessory` slot → `charm` (reversed by `000002` below); drops `legacy_eligibility`; rewrites `/crafting` notification links; merges or refunds retired research projects.
- `2026_12_02_000001_rename_ten_strong_achievement`: `ten-strong` → `eight-strong`.
- `2026_12_02_000002_restore_accessory_equipment_slot`: restores `accessory` in item definitions, inventory items, quest loot tables, pending expedition snapshots, and unfinished, uncancelled Workshop outputs. Completed expedition and Workshop records keep the identifiers recorded at the time.

**Steps**

1. **Dispatch** (`DispatchExpedition`), in one transaction with the guild row locked: resolve idempotent retries by `dispatch_key`; complete any due Hall upgrade; validate the quest, unlock level, party kind and shape, member availability and recovery, and that no expedition is active for the destination; freeze `input_snapshot` (members' combat profiles, formations, enemies or waves, rewards, research modifiers) and a random 32-byte seed; set `due_at` from server UTC. After commit, `PublishExpedition` enqueues `ResolveExpedition` delayed to `due_at`, rounded up to the next second. A failed enqueue is logged and the pending row waits for recovery.
2. **Simulate** (`SettleExpedition`): return if the expedition is missing, not pending or not due; simulate from snapshot and seed outside any transaction; render the journal and replay.
3. **Settle**, one transaction (3 attempts) locking the guild, then the expedition, and rechecking it is due: complete due Hall upgrades, award XP (capped by Hall level), recovery timers for fallen members, gold minus adventurer pay, loot, materials, and siege loot or sigils. Write the journal and replay, mark the expedition completed, and record activity, notifications and achievements. A completed row turns duplicate jobs into no-ops. The guild API derives the next expedition from pending records for current rulesets, ordered by due time and ID.
4. **Recover**: `expeditions:recover` scans due pending rows every minute in pages of 100 ordered by `due_at, id` and warns when the oldest is more than 5 minutes overdue. Initial dispatch and recovery share an expedition-specific lease in the configured cache. The lease expires two minutes after the scheduled dispatch time or the recovery publication attempt. An enqueue exception releases the lease so the next sweep can retry. Settlement rechecks pending status before awarding rewards.
5. **Retry policy**: job timeout 30 s, 3 tries, backoff 5 s / 30 s, Redis visibility 90 s. When retries run out, the job logs and leaves the row pending for the next sweep.

## Scheduled tasks

The scheduler runs these commands every minute:

- `expeditions:recover` re-enqueues overdue expeditions.
- `hall:complete-upgrades`, `workshop:complete-jobs`, and `research:complete` call the owning modules to finish due work.
- `recruitment:refresh-due` refreshes overdue recruitment boards.
- `hall:notify-ready` checks whether guilds qualify for their next Hall upgrade.

## Frontend

- `main.tsx`: entry.
- `app/`: AppRoot (lazy Replay and Docs chunks), App shell, AppRoutes, LostTrail (404), SiteFooter.
- `features/`: achievements, adventurers, auth, battle-replay, combat, documentation, equipment, expeditions, guild, inventory, notifications, parties, quests, recruitment, research, workshop.
- `shared/`: api (`request`/`ApiError`), components, hooks (`serverClock`, `useGuildRead`, `useGuildPagination`), layouts (`GuildPage`), utils.

The app composes features, and features use domain-independent utilities and components from `shared/`. Features also import domain types, UI, and API clients from other features. The equipment feature owns the common tooltip, labels, and equipment types. Inventory and Workshop own their respective API clients.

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
