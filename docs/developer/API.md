# REST API v1

Paths below are relative to /api/v1 except GET /sanctum/csrf-cookie. Use JSON and same-origin session cookies. Fetch a CSRF cookie before state-changing requests and echo its decoded value in X-XSRF-TOKEN. Return Cache-Control no-store and X-Server-Time in UTC ISO 8601 on API responses. IDs are decimal strings. Catalog codes are lowercase kebab-case. Other fields use snake_case.

## Response conventions

Resource responses wrap the object in data. Collection responses wrap the array in data. Owned collections use cursor pagination with per_page (default 20, range 1–100) and cursor, returning meta.next_cursor (string or null). Completed expeditions sort by completion time descending, using start time if completion time is absent. Other expedition lists sort by start time descending. Both use ID descending to break ties. Quest and recruitment catalogs return complete arrays.

Errors contain message and code, plus errors mapping field names to arrays of messages for validation failures. Normalize Laravel exceptions to this contract. Use 401 unauthenticated, 404 missing or other-guild resources, 419 invalid CSRF, 422 invalid inputs or credentials and 429 rate-limited requests. Use 409 for state conflicts with stable codes insufficient_gold, roster_full, expedition_active (destination already in progress), members_on_expedition, quest_locked, party_locked, adventurer_busy, item_equipped, hall_requirements_unmet, hall_at_max_level, journal_pending and idempotency_conflict. Include Retry-After on 429. Never expose password hashes, expedition seeds or stack traces.

## Endpoints

| Method and path | Request and success response |
| --- | --- |
| POST /auth/register | display_name, email, password, password_confirmation, guild_name. Both names allow letters, digits, and spaces only. Creates both records and signs in. 201 Session. |
| POST /auth/login | email, password. 200 Session. |
| POST /auth/forgot-password | email. 204 for both known and unknown addresses. Sends a reset link for a matching account, subject to rate limits. |
| POST /auth/reset-password | email, token, password, password_confirmation. 204 after changing the password. Invalid, expired, or used links return 422. |
| POST /auth/logout | 204, ends session. |
| GET /auth/me | 200 Session. |
| GET /guild | 200 Guild. |
| GET /recruitment-offers | 200 array of current recruitment offers. Each includes id, name, class_code, level, cost_gold, locked, stats (same shape as Adventurer.stats) and traits. The cost_gold field includes all trait surcharges. The response includes meta.refresh_at in UTC ISO 8601 and meta.can_refresh, which is true only in Laravel’s local environment. |
| POST /recruitment-offers/refresh | 204 in the local environment. Replaces unlocked candidates, keeps the locked candidate, and restarts the one-hour timer. Returns 404 in other environments. |
| PUT /recruitment-offers/{id}/lock | 204. A second lock returns 409 recruitment_lock_limit. |
| DELETE /recruitment-offers/{id}/lock | 204. Missing, expired, or other-guild candidates return 404. |
| GET /adventurers | 200 paginated Adventurer. |
| GET /adventurers/{id} | 200 Adventurer. |
| POST /adventurers | offer_id as a decimal string and the adventurer name. 201 Adventurer. A consumed, replaced, or other-guild offer returns 404. |
| DELETE /adventurers/{id} | confirmation must be DISMISS. 204 on success. Returns equipped items to the guild stash, removes the adventurer from parties, deletes parties left empty, and retires the name for the guild. A pending expedition blocks dismissal with adventurer_busy. |
| GET /parties | 200 paginated Party. Use `kind=quest` (default), `kind=raid`, or `kind=siege`. |
| GET /parties/{id} | 200 Party. |
| POST /parties | name, member_ids in slot order, optional kind and formation_type. For raid groups, first_party_size separates the two parties and second_formation_type sets the second formation. Siege Groups use `kind=siege`, name, and siege_parties. 201 Party. |
| PUT /parties/{id} | name, member_ids in slot order, and optional formation fields. Siege Groups use name and siege_parties. The saved kind is retained. 200 Party. |
| DELETE /parties/{id} | 204. |
| GET /quests | 200 array of Quest. Easy, Normal, and Hard accept one to four adventurers. Suggested levels are advisory. |
| GET /dungeon-raids | Dungeon definitions. Optional `mode`: `normal` (default) or `hard`; any other value returns 422 `validation_failed`. Each includes `party_issues`: all assessed raid groups, as {party_id: reason or null}; null means lineup requirements are satisfied, a missing ID means unassessed. |
| GET /inventory/gear-sources | Equipment acquisition sources. An `exchange` source includes `exchange_cost`, the integer number of Iron Crown Sigils required per item. |
| GET /inventory/equipment/auto-equip | Preview an auto-equip plan. |
| POST /inventory/equipment/auto-equip | Apply auto-equip to eligible adventurers. |
| DELETE /inventory/equipment | Unequip gear from eligible adventurers. |
| GET /adventurers/{id}/equipment/{slot}/preview | Preview an equipment swap and its CP change. |
| GET /adventurers/{id}/equipment/{slot}/options | Paginated compatible equipment choices. |
| GET /inventory/materials | 200 array of owned material stacks. |
| GET /inventory/items | Optional location filter stash or equipped. 200 paginated Item. |
| PUT /adventurers/{id}/equipment/{slot} | item_id. Equips a stashed item and returns replaced item to stash. 200 Adventurer. Repeating an already applied assignment returns current state if the adventurer is idle. |
| DELETE /adventurers/{id}/equipment/{slot} | Unequips the slot. 204, including an empty slot on an idle adventurer. |
| GET /guild/hall | 200 Hall. |
| POST /guild/hall/upgrades | target_level. Must equal current level + 1 to start a timed upgrade and spend gold. Repeating a request for the current build target or the current completed level above 1 returns the Hall without charging again. Other invalid targets return 422, or hall_at_max_level when asking to advance a maxed Hall. 200 Hall. |
| GET /workshop | Optional `level` (integer, at least 1; levels above the forge cap use the cap) and `ready`. Returns recipes, processing options, batch sizes, `process_input_per_output` (integer raw materials consumed per processed unit), and active, waiting, and recent jobs. |
| GET /workshop/material-sources | Material sources. |
| GET /workshop/jobs/active | Requires a signed-in guild member. Completes due Workshop jobs and returns 200 with the guild's first pending job as `data` (WorkshopJob), or `data: null` when the queue is empty. Jobs are ordered by due time and ID. |
| POST /workshop/jobs | Start or enqueue a Workshop job. |
| POST /workshop/jobs/{job}/move-up | Move a waiting job up within its queue. |
| DELETE /workshop/jobs/{job} | Cancel a waiting job and refund its reserved inputs. |
| GET /workshop/sigil-exchange | 200 with `data.balance`, `data.cost`, and `data.items` for the Guild Hall 30 exchange. |
| POST /workshop/sigil-exchange | Requires an `item_code` in the request body and a UUID `Idempotency-Key` header. Returns `data.balance` and `data.item` with 201 on creation or 200 on replay. |
| GET /guild/hall/research | Research catalog and current progress. |
| POST /guild/hall/research | Start a research project. |
| GET /guild/achievements | Achievements and title unlocks. |
| PUT /guild/achievements/title | Select a guild title. |
| GET /guild/notifications | Read the guild's persisted notifications and unread counts. |
| PUT /guild/notifications/read | Mark notifications as read. |
| GET /guild/activity | Paginated guild activity. |
| GET /siege | 200 Siege contract for the Contract Board, with ordered `siege_wave_names` (strings), `siege_recovery_percent` (integer percentage of maximum HP and MP restored to survivors after a cleared wave), and `party_issues` for all assessed Siege Groups as {party_id: reason or null}. Null means lineup requirements are satisfied. A missing ID means unassessed. |
| POST /expeditions | party_id, quest_code, optional swap_lanes for dungeon raids, and Idempotency-Key header. 201 Expedition on creation, 200 current Expedition on replay. For the Siege, use a saved Siege Group and the Siege contract code. |
| GET /expeditions | Optional status pending or completed. 200 paginated Expedition for current rulesets only. |
| GET /expeditions/{id} | 200 Expedition for a current ruleset, or 404 for a retired ruleset. |
| GET /expeditions/{id}/journal | 200 Journal once complete, 409 journal_pending while pending, or 404 for a retired ruleset. |
| GET /expeditions/{id}/replay | Downloads a completed expedition's Replay JSON. Returns 404 for retired rulesets, pending expeditions and journals without a replay. |
| GET /docs/{document} | Local environment only. Returns titles, document, and rendered html as a top-level object. Unknown documents return 404. |

Trim names, require 1–60 characters, and allow repeated adventurer and party names. Normalize email casing, validate address syntax and require uniqueness. Register with 12–72 UTF-8 password bytes, excluding null bytes, and matching confirmation. The offer determines the class, level, and cost. Regular parties contain up to four distinct owned adventurers. Raid groups can be saved with incomplete lineups. A raid dispatch requires two parties of four without shared members. Reject unknown catalog or slot values and mismatched equipment slots or incompatible equipment types with 422. Equipment slot codes are `weapon`, `body`, and `accessory`. An item already equipped to another adventurer returns 409.

Creating or editing a Siege Group requires Guild Hall 30. `siege_parties` contains six ordered objects with `formation_type` and `member_ids`. Each party accepts zero to four member IDs in slot order, with at least one member across the group. IDs must belong to the guild and be unique across all six parties. Siege dispatch at Hall 30 requires all six parties to have four level-60 adventurers who are available for expedition duty.

Dispatch requires a client-generated UUID key scoped to the guild, retained with the expedition. The request fingerprint includes party_id, quest_code, and the lane swap when applicable. The same key and input returns the original expedition for a current ruleset, even if it completed or the party was deleted. A key bound to a retired expedition or reused with changed input returns 409. Send a fresh key only for a new expedition intent.

Siege settlement includes `rewards.cleared_waves` and `rewards.siege_loot`. Each loot entry includes `wave`, `item_id`, `item_code`, and `name`. The journal includes `equipment` details on loot entries when the item definition is available. Iron Crown Sigils are listed in `rewards.materials` when awarded.

## Replay JSON

The journal includes `replay_available`. Replay files are recorded at settlement for expeditions dispatched under ruleset 12 or later. Each file includes `schema_version`, `ruleset_version`, the encounter and outcome, combatants, and an ordered `events` array.

- Combatant IDs are local to the file. `ally:1` is ally slot 1 in every wave. `enemy:2:1` is enemy slot 1 in wave 2. Wave, turn, and lane numbers are one-based.
- Apply events in `seq` order. Use `wave_started.states` to initialize a wave and `turn_started.order` for that turn's queue. Each `action` has an `action_id` shared by its effects. Enrage pulses occur outside actions.
- Use `state_changed.after` to patch combatant state. Damage and healing events report actual HP changed and can drive animations. Apply state patches once to avoid counting those HP changes twice.
- Raid wave events identify separate lanes and the shared fight. Raid objective events record the deadline, the turn the objective cleared if applicable, and whether it passed. The boss wave's `enrage_turn` includes any objective penalty.
- In ruleset 13 raids, `marked` announces the target and its `impact_turn` and `strike_multiplier`. A Marked Strike hit is a `damage` event with cause `marked_strike`. If the target falls before impact, `mark_expired` is emitted instead. These events have a null `action_id` because they occur after the turn's queued actions.

## Resource shapes

| Resource | Fields |
| --- | --- |
| Session | user {id, display_name, email}, guild (Guild) |
| Guild | id, name, achievement_title, gold, roster_count, active_expeditions (id, quest_code, quest_title, party_name, is_raid, started_at, due_at), lineup_structure (LineupStructure), hall (Hall). active_expedition_id and active_expedition_quest_code come from the first pending expedition for a current ruleset, ordered by due time and ID. Both fields are null when there are no matching expeditions. |
| LineupStructure | slots_per_party (integer), party_counts (object with integer quest, raid, and siege counts) |
| Hall | level, max_level, roster_capacity, formation_drills_rank, formations [{type, required_rank, unlocked, slot_bonuses: four entries for slots 1–4, each {stat: damage_reduction or attack, percent} or null}], upgrade_in_progress nullable {target_level, due_at}, next_upgrade nullable {target_level, cost_gold, duration_seconds, roster_capacity, recruitment {level, base_cost_gold}, quest_unlocks {from, to}, requirements [{code, current, required, met, encounters?}]} . Each encounter requirement is satisfied by one settled victory among its encounters, represented as {code, title, suggested_level}. |
| Adventurer | id, name, class_code, special_recruit, xp, level, level_cap, next_level_xp, traits, combat_profile, combat_power and its breakdown, durability (HP adjusted for mitigation, before skills), party_role_scores (numeric healing and damage scores before Auto-Fill composition preferences), legacy stats, busy, recovering_until, equipment |
| Trait | code, name, rarity, stat, bonus. Current traits add to STR, VIT, INT, DEX, or AGI. |
| Party | id, name, formation_type, second_formation_type, total_combat_power, locked, and members ordered by slot with identity, level, CP, and availability. Siege Groups also include siege_formations in party order and use member slots 1–24 in blocks of four. |
| Quest | code, title, briefing, duration_seconds, suggested_level, required_hall_level, victory_gold, victory_xp_per_member, difficulty, loot (version, material ranges, rarity_weights, eligible equipment), reward_item_code, reward_item_name |
| Item | id, item_code, name, slot, equipment_type, item_level, minimum_level, rarity, allowed_classes, legacy bonuses {max_hp, power, armor}, combat_bonuses {weapon_damage, defense, magic_defense, attributes}, equipped_adventurer_id nullable |
| WorkshopJob | id, kind, name, quantity (integer), starts_at nullable, due_at, completed_at nullable, cancelled_at nullable, status (active, queued, completed, or cancelled). Timestamps use UTC ISO 8601. |
| Expedition | id, party_id nullable, party_name from snapshot, quest_code, quest_title from snapshot, status, outcome nullable, started_at, due_at, completed_at nullable, rewards nullable. The ordered members include slot, name, class_code, level, and combat_power. Class, level, and Combat Power may be null for historical records. Lane raids include lanes when the snapshot recorded lane labels. |
| Journal | expedition_id, schema_version, combat_model, replay_available, outcome, events, rewards, combatants, and battle_waves when a replay exists |
| Rewards | gold, xp_awards [{adventurer_id, xp_gained, level_before, level_after}], loot nullable {item_id, item_code, name}, materials [{code, name, rarity, quantity}] when present |
| Journal event | sequence (one-based), kind (briefing, attack, heal, defeat, outcome or rewards), text, round nullable, actor and target nullable labels, hp_before and hp_after nullable |

`Hall.raid_unlock_level` is the integer Hall level at which raid groups become available. Each dungeon's `required_hall_level` gives its own dispatch threshold.

Email verification and account deletion are outside the implemented account lifecycle.
