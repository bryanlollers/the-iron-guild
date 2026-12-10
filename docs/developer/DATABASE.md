# Database design

MySQL with InnoDB is authoritative for player state. Use Laravel migrations, foreign keys, UTC timestamps with microsecond precision and integer game quantities. Entity IDs are unsigned big integers serialized as strings in JSON. Stable catalog codes are strings. Standard created and updated timestamps are omitted from the table below.

| Table | Key fields and relationships |
| --- | --- |
| users | id, display_name, normalized email unique, password hash |
| guilds | id, user_id unique FK, name, gold unsigned, hall_level constrained to 1–30, nullable indexed hall_upgrade_due_at in UTC, retained nullable active_expedition_id FK from older builds |
| adventurers | id, guild_id FK, name, class_code, xp constrained to 0–70,800. Level derives from XP. Nullable trait_codes JSON stores up to two permanent bonuses used to derive stats. A dismissal sets deleted_at to retire the name and excludes the record from the live roster. |
| recruitment_offers | id, guild_id FK, name, class_code, level, cost_gold (base fee), nullable trait_codes JSON, nullable lock_slot unique per guild. Guilds store recruitment_refresh_at in UTC. The total fee derives from the base fee and trait rarities. Ten per guild once initialized. The guild lock protects creation, consumption and invalidation on Hall upgrade. |
| parties | id, guild_id FK, name, kind, formation_type, second_formation_type, first_party_size, nullable siege_formations JSON for the six formations in Siege party order |
| party_members | guild_id, party_id, adventurer_id, ordered slot. Regular parties use slots 1–4, raid groups can use 1–8, and Siege Groups use 1–24 in six blocks of four. PK (party_id, slot), unique (party_id, adventurer_id). |
| quests | code PK, title, briefing, duration_seconds, suggested_level, difficulty, versioned loot_table JSON, enemy formation JSON, victory gold and XP, reward_item_code FK, outcome copy |
| item_definitions | code PK, name, slot, equipment_type, item_level, minimum_level, rarity, HP/Power/Armor bonuses for combat v1. The equipment preview derives new bonuses from level, rarity, and type. |
| material_definitions | code PK, name, rarity, minimum and maximum source levels |
| guild_materials | guild_id FK, material_code FK, quantity. PK (guild_id, material_code). |
| inventory_items | id, guild_id FK, item_code FK, equipped_adventurer_id nullable, slot, legacy_eligibility. Unique (equipped_adventurer_id, slot). |
| expeditions | id, guild_id FK, party_id nullable FK, quest_code FK, status, outcome nullable, started_at, due_at, completed_at nullable, ruleset_version, seed CHAR(64), storing 32 bytes as hexadecimal, immutable input_snapshot JSON, nullable reward_summary JSON, dispatch_key, request_hash. Unique (guild_id, dispatch_key). |
| expedition_journals | expedition_id PK/FK, schema_version, ordered events JSON, nullable replay JSON |
| crafting_jobs | Guild-owned processing or forging work. Tracks scheduled start, deadline, completion, cancellation, output, reserved inputs, and request idempotency. |
| guild_activities | Guild-scoped activity history for roster, Hall, and expedition changes. |
| guild_notifications | Guild-scoped notices with read and delivery state. |

Hall research and achievement progress live on the guild record. Adventurers retain a recovery deadline after falling in combat.

## Ownership and constraints

- Guilds own many adventurers, parties, inventory items and expeditions. A party has many membership rows. A journal belongs to exactly one completed expedition. Catalogs are shared and seeded idempotently.
- Composite ownership FKs (guild_id, entity_id) cover party memberships, equipped adventurers, expedition parties, and any value left in the retained expedition pointer column. Current dispatch and settlement leave that column alone. The guild API derives the active expedition from pending expedition rows for current rulesets, ordered by due time and ID.
- Item slot matches its catalog definition through a composite FK to (code, slot). A null equipped adventurer means the item sits in the stash. MySQL permits multiple nulls in the equipment uniqueness constraint.
- Block deletion of a dispatched party while active. For a later party deletion, clear its nullable references explicitly within the guild transaction before deleting its memberships and row. History uses names, ordered roster and quest inputs from the snapshot. Keep referenced catalogs available for historical results.
- Expedition status is pending or completed. Outcome is victory or defeat and appears only on completion, along with completed_at, rewards and journal. Require due_at ≥ started_at. Application transactions keep completion and its rewards and journal consistent.

## Reads and transactions

Index (status, due_at, id) for recovery, (guild_id, id) for owned lists, and (guild_id, started_at, id) for expedition history. Add FK support indexes and an adventurer-to-membership index for roster lookups. Eager load membership and equipped items for relevant screens.

All guild writes lock the guild row first, then affected child rows. Registration inserts the account and guild atomically. Recruiting, Hall upgrades, party edits, gear swaps, dispatch and settlement each commit atomically. The guild lock serializes gold spending, capacity checks, equipment edits, dispatch and settlement. Use the same lock order for recovery and retry paths. On an equipment swap clear the existing slot before assigning the replacement. On settlement insert the journal, update XP and gold, create loot, and mark the expedition completed in the same transaction.

Snapshot the ordered adventurer IDs, names, classes and effective stats, equipped item summaries, party name, quest copy and formation, and all reward inputs including item code. Item definition codes represent stable mechanics. The catalog seeder permits name updates and rejects changes to slot, equipment type, item level, minimum level, rarity, and raid code for existing item codes. Publish a new code for changed item mechanics so an in-flight reward still grants the captured item. Keep snapshots and journals with history. Retention and account deletion policy remain open.

Expedition members store their displayed Combat Power in `input_snapshot.members[].combat_power`. The one-time `2026_12_02_000003_store_historical_expedition_combat_power` migration fills missing totals when the previous display calculation can produce a value. It preserves existing totals, combat inputs, journals, and rewards. Members without enough information still return a null score through the API.

