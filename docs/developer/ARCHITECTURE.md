# Architecture

How The Iron Guild is built and who owns what. Standards are in [BEST_PRACTICES.md](../../BEST_PRACTICES.md); rules are in [AGENTS.md](../../AGENTS.md). Keep this document current: an outdated architecture doc is a defect.

## Runtime

One Laravel modular monolith with a same-origin React SPA.

| Service | Role |
|---|---|
| `app` | `php artisan serve` on port 8000 (bound to 127.0.0.1); serves the Blade shell, Vite assets, and `/api/v1` |
| `worker` | `queue:work redis --timeout=30 --tries=3 --backoff=5` |
| `scheduler` | `schedule:work` (minute sweeps) |
| `migrate` | Runs `migrate --force` once, then exits; other app services wait for it |
| `mysql` 8.4 | Durable state (named volume `mysql-data`); also sessions and cache |
| `redis` 7.4 | Queue transport only |

`app`, `worker`, `scheduler`, and `migrate` share the `iron-guild:local` image (multi-stage: Node build of the assets, then PHP 8.5 CLI, running as `www-data`). Sessions live in MySQL, so a Redis outage doesn't sign anyone out. Authentication uses Laravel's web session guard with Sanctum CSRF; all API routes run on the web middleware stack.

## Modules

| Module | Backend | Owns |
|---|---|---|
| Accounts | `Actions/Accounts`, `SessionController` | Registration (creates the user and guild), login and logout, password reset (`ResetAccountPassword`) |
| Guild | `Actions/Guild`, `Game/Guild`, `Models/Guild` | Gold, Hall levels and upgrades (`GuildHall`, `UpgradeHall`, including the upgrade-ready notice), research (`ResearchCatalog`, `ManageResearch`), achievements and titles, activity feed (`ListGuildActivity`) |
| Notifications | `Actions/Notifications`, `GameNotificationController` | Cross-domain notification service used by every module (Hall, Research, Workshop, Recruitment, Achievements, Expeditions); notifications are addressed to a guild but not owned by the Guild module. Sending, sections (`NotificationSection`), unread counts, mark-as-read (`GameNotification`, the only writer of `guild_notifications`); `ShowInbox` finishes due timers before reading the inbox |
| Documentation | `Actions/Documentation`, `DocumentationController`, `GuildNewsController` | Player documents served at `/docs` (`PlayerDocuments::DOCUMENTS`: player guides and the changelog only; governing and developer docs are internal and never served), guild news, and safe markdown rendering for both |
| Roster | `Actions/Roster`, `Game/Roster` | Classes, attributes and growth, traits, XP and levels (`Progression`), recovery time, recruitment board (offers, refresh, locks, special recruits), dismissal |
| Parties | `Actions/Parties`, `Game/Roster/PartyKind` | Saved lineups by kind (`quest`, `raid`, `siege`): quest parties, raid groups (2 × 4 with a second formation), siege groups (6 × 4 with per-party formations) |
| Inventory | `Actions/Inventory`, `Game/Inventory` | Item definitions, equipment slots (`EquipmentSlot`: weapon, body, accessory), stats and types, drops and quest loot, equip, unequip, auto-equip, salvage, inventory listing, gear-source lookup, **material balances (`MaterialStash`, the only writer of `guild_materials`)** |
| Workshop | `Actions/Workshop`, `Game/Inventory/WorkshopCatalog` | Material processing and forging queue, material-source lookup, Iron Crown Sigil exchange |
| World & content | `Game/WorldCatalog`, `FrontierCatalog`, `DungeonCatalog`, `SiegeCatalog`, `database/data/*.json`, `QuestCatalogSeeder` | Regions, 180 quests, 10 dungeons (Normal/Hard via `DungeonMode`, which owns the Hard raid code convention; lane layouts, bosses), Siege of the Iron Crown |
| Expeditions | `Actions/Expeditions`, `Jobs/ResolveExpedition`, `RecoverExpeditions` | Dispatch, settlement, rewards, recovery sweep, journals and replays |
| Combat | `Game/Combat` | Pure deterministic simulation (`CombatSimulator`, `SiegeBattle`), rules, class and opening skills, targeting, formations, Combat Power, journal rendering, replay export |

Each module's `app/Game` classes and data files are the authoritative source for its rules. Other modules call them; they don't copy them.

## Request path

`routes/web.php` → Form Request → Controller → Action → `app/Game` + Eloquent → API Resource.

- Controllers are thin. Mutations go through workflow Actions; non-trivial reads go through read Actions (`ListInventory`, `ListDungeonRaids`, `FindGearSources`, `FindMaterialSources`, `FindEquipmentOptions`, `ReadRoster`, `ReadParties`, `ListGuildActivity`, `ReadExpeditionRecord`, `ShowInbox`). Input validation and normalization live in Form Requests.
- Closed sets come from `app/Game` enums, including route constraints (e.g. `whereIn('slot', EquipmentSlot::values())`). Non-game sets come from their owning module's enum (e.g. `NotificationSection`).

- Every authenticated endpoint is in the `auth:web` group. Ownership is enforced by loading resources through the user's guild (foreign IDs → 404). There are currently no Policies.
- Game-state conflicts throw `GuildConflict` → `409 {message, code}`. Validation → `422 {message, code: validation_failed, errors}`. Other errors map to `{message, code}` (`bootstrap/app.php`).
- `ApiHeaders` adds `Cache-Control: no-store` and `X-Server-Time` to every API response.
- Mutations that may be retried (dispatch, workshop jobs, sigil exchange) take a client idempotency key and store a request hash.

## Expedition lifecycle

Quests, dungeon raids, and the siege all go through one dispatch → settle pipeline. Combat is turn-based: initiative is fixed at the start of each turn, each living combatant acts once, and speed readiness and delays carry over.

**Rulesets** (stored per expedition in `ruleset_version`):

| Version | Constant | Used for |
|---|---|---|
| 12 | `REPLAY_VERSION` | Quests |
| 13 | `MARKED_STRIKE_VERSION` | Dungeon raids (lanes, objectives, marked strike) |
| 14 | `SIEGE_VERSION` | Siege waves |

Settlement accepts only these versions. A ruleset can be retired only after no pending expeditions use it. The migration `require_completed_legacy_expeditions` blocks deployment while older pending rows exist. Completed journals and replays from any version stay readable: `CombatSimulator::modelName()` still labels journals from versions 8–11 as turn-based.

**Development-data conversions.** Retired identifiers are converted once by migration rather than translated at runtime, for example:

- `2026_12_02_000000_remove_legacy_compatibility_data`: the `accessory` slot becomes `charm`, the `legacy_eligibility` column is dropped, `/crafting` notification links are rewritten, and retired research projects are merged or refunded;
- `2026_12_02_000001_rename_ten_strong_achievement`: `ten-strong` becomes `eight-strong`;
- `2026_12_02_000002_restore_accessory_equipment_slot`: restores `accessory` in item definitions, inventory items, quest loot tables, pending expedition snapshots, and unfinished, uncancelled Workshop outputs. Completed expedition and Workshop records retain the slot identifiers recorded at the time.

These data rewrites are not reversible.

**Steps:**

1. **Dispatch** (`DispatchExpedition`): inside a transaction with the guild row locked, it:
   - resolves idempotent retries by `dispatch_key`;
   - completes any due Hall upgrade;
   - validates the quest, unlock level, party kind and shape, member availability and recovery, and that no expedition is already active for this destination;
   - freezes `input_snapshot` (members' combat profiles, formations, enemies or waves, rewards, research modifiers) and a random 32-byte seed;
   - sets `due_at` from server UTC.

   After commit, `PublishExpedition` enqueues `ResolveExpedition` delayed to `due_at`, rounded up to the next whole second. A failed enqueue is logged; the pending row remains for recovery.
2. **Simulate** (`SettleExpedition`): returns immediately if the expedition is missing, not pending, or not yet due. It then simulates from the snapshot and seed outside any transaction, and renders the journal and replay.
3. **Settle**: locks the guild, then the expedition, and rechecks that it is due. It then:
   - completes due Hall upgrades;
   - awards XP (capped by Hall level), recovery timers for fallen members, gold minus adventurer pay, loot, materials, and siege loot or sigils;
   - writes the journal and replay and marks the expedition completed;
   - updates the guild's next-expedition pointer, activity, notifications, and achievements.

   All of this is one transaction (3 attempts). A completed row turns duplicate jobs into no-ops.
4. **Recover**: `expeditions:recover` runs every minute, re-enqueues all due pending rows (cursor pages of 100, ordered by `due_at, id`), and logs a warning when the oldest is more than 5 minutes overdue. Duplicate jobs are harmless.
5. **Retry policy**: job timeout 30 s, 3 tries, backoff 5 s / 30 s, Redis visibility 90 s. When retries run out, the job logs and leaves the row pending for the next sweep.

## Scheduled tasks

| Command | Every | Purpose |
|---|---|---|
| `expeditions:recover` | minute | Re-enqueue overdue expeditions |
| `hall:complete-upgrades` | minute | Finish due Hall construction |
| `workshop:complete-jobs` | minute | Finish due processing and forging jobs |
| `research:complete` | minute | Finish due research |

Each sweep calls its module's Action (`completeDue`), so the logic runs in only one place.

## Frontend

```text
resources/js/
├── main.tsx            entry
├── app/                AppRoot (lazy Replay and Docs chunks), App shell, AppRoutes, LostTrail (404), SiteFooter
├── features/           achievements, adventurers, auth, battle-replay, combat, documentation,
│                       expeditions, guild, inventory, notifications, parties, quests,
│                       recruitment, research, workshop
└── shared/             api (request/ApiError), components, hooks (serverClock,
                        useGuildRead, useGuildPagination), layouts (GuildPage), utils
```

Dependencies flow `app → features → shared` only. Each feature owns its `*Api.ts` endpoints and types.

### Routes

| Route | Screen |
|---|---|
| `/login`, `/register`, `/forgot-password`, `/reset-password/:token` | Guest auth screens |
| `/guild` | Overview: gold, Hall, roster capacity and CP, active timers, activity |
| `/adventurers` (`?tab=recruitment`) | Roster by class and CP; recruitment board |
| `/roster/:id` | Adventurer details: stats, XP, traits, skills, equipment, recovery |
| `/parties`, `/parties/:id` | Saved parties, raid groups, siege groups; slot and formation editing |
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
- Countdowns use `due_at` plus the `X-Server-Time` clock offset. The client polls active expeditions while visible, refetches on focus and when a countdown expires, and shows "processing" until the server confirms completion.
- Server data loads through `useGuildRead` and `useGuildPagination`, which handle cancellation, stale-response protection, and cursor pagination. Background refreshes keep local state.
- Journal text renders as escaped plain text.

## Related references

[API](API.md) · [Database](DATABASE.md) · [Local deployment](LOCAL_DEPLOYMENT.md) · [Contributing](CONTRIBUTING.md) · [Combat & stats](../player/COMBAT_AND_STATS.md) · [Dungeon bosses](../player/DUNGEON_BOSSES.md) · [Endgame](../planning/ENDGAME.md)
