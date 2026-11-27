# The Iron Guild

Game and implementation reference.

The Iron Guild is a single-player, text-rich Adventurer's Guild management RPG. The player recruits and equips adventurers, builds lineups, dispatches timed expeditions, and reinvests the rewards in a growing guild. Combat runs on the server. Players make their decisions before dispatch and read the story of the fight afterward.

## Contents

- [Status and gameplay loop](#status-and-gameplay-loop)
- [Guild Hall and research](#guild-hall-and-research)
- [Recruitment and roster](#recruitment-and-roster)
- [Attributes, combat stats, and skills](#attributes-combat-stats-and-skills)
- [Parties, formations, and readiness](#parties-formations-and-readiness)
- [Quests, raids, and expeditions](#quests-raids-and-expeditions)
- [Combat and settlement](#combat-and-settlement)
- [Loot, equipment, and crafting](#loot-equipment-and-crafting)
- [Player interface and feedback](#player-interface-and-feedback)
- [Architecture, data, and API](#architecture-data-and-api)
- [Planned endgame](#planned-endgame)
- [Project reference](#project-reference)

## Status and gameplay loop

| Status | Scope |
| --- | --- |
| Playable | Account and guild, recruitment, roster, equipment, parties, raids, expeditions, journals, workshop, Guild Hall upgrades, research, achievements, activity, and notifications |
| Planned | The 24-adventurer endgame siege and its exclusive rewards |

1. Sign in and establish a guild. Every account owns one guild.
2. Hire adventurers, build a party, and choose equipment and formation.
3. Pick an unlocked quest or dungeon suited to the lineup. Review the encounter mechanics and select adventurers who suit the fight.
4. Dispatch the lineup. While it travels, use idle adventurers for other expeditions, manage the workshop, or start an upgrade or research project.
5. Read the journal when combat resolves. Collect the benefit of automatically settled rewards and give fallen members time to recover.
6. Improve equipment and clear the frontier Hard quests to advance the Guild Hall. Unlock higher-level recruits, quests, raids, and research.

## Guild Hall and research

The Guild Hall is the central progression facility. It starts at level 1 and caps at 30. Upgrades cost gold, take real time, and have tier-specific prerequisites. The Hall screen shows the next upgrade's requirements, progress counts, and unlocks. Once a prerequisite is met, a check marks it complete. Requirements may include roster size and a victory over a specific frontier Hard quest.

| Hall level | Highest quest and adventurer level | Base roster capacity | Raid unlock |
| ---: | ---: | ---: | --- |
| 1 | 3 | 6 | |
| 2 | 6 | 10 | |
| 3 | 10 | 14 | First Normal dungeon |
| 6 | 15 | 20 | Second Normal dungeon |
| 12 | 26 | 32 | Fourth Normal dungeon |
| 18 | 37 | 44 | Sixth Normal dungeon |
| 24 | 48 | 56 | Eighth Normal dungeon |
| 27 | 54 | 62 | Ninth Normal dungeon |
| 30 | 60 | 68 | Final Normal dungeon and access to earned Hard variants |

From Hall 3 onward, the level cap is `10 + floor(50 × (HallLevel − 3) / 27)`. Base roster capacity is `6 + 4 × min(2, HallLevel − 1) + 2 × max(0, HallLevel − 3)`. Reserve Contracts can add three more slots. Available quest dispatches equal the Hall level. The Hall also gates recipe item level and recruit level. Construction time scales quadratically to seven days at Hall 30, rounded to five-minute intervals. Each upgrade requires a settled win in the highest unlocked Hard quest along with the listed roster and victory milestones. Gold is paid at the start, and the current Hall remains usable while construction runs. See [GuildHall.php](../app/Game/Guild/GuildHall.php) for exact costs and requirements.

**Research** opens at Hall 5, with another project entering the catalog at each subsequent Hall tier. A guild spends gold and researches one rank at a time. Projects reach rank III. The unlock levels for ranks II and III are generally the project's starting Hall level plus three and six, capped at 30. Effects include attributes and combat bonuses, economic gains, roster and recruitment benefits, and reduced recovery. Field Medicine reduces the default recovery duration by 5, 10, or 15 minutes. Formation Drills rank I, available at Hall 29, opens the three specialized formations.

## Recruitment and roster

- The board has ten regular offers before research bonuses. Up to two special offers can appear in the same list, with a 10% chance per special slot. The board rotates every hour, and one offer can be locked across rotations. Hiring consumes the offer and clears its lock. A refresh control is available in development.
- Offers show class, level, attributes, traits, and fee. The player names the adventurer at hire, with a randomized suggestion in the confirmation dialog. Guild name history prevents reuse of dismissed names. Recruit levels rise with the Hall and fees reflect Hall level, traits, and special status.
- Regular recruits have a 65% chance of zero traits, a 30% chance of one, and a 5% chance of two. Traits raise STR, VIT, INT, DEX, or AGI. Common through Legendary tiers grant +2, +4, +6, +9, and +12 respectively. The two traits on one recruit target distinct attributes. Trait badges use the shared theme and their tooltips show the bonus.
- Special recruits gain +1 to every attribute and another +2 to their class's primary attribute. Their guaranteed primary trait rolls Uncommon, Rare, Epic, or Legendary at 70%, 23%, 6%, and 1%. An optional second trait follows the regular secondary roll. They cost more and keep their distinctive cards on the roster.
- The roster groups adventurers by class and orders each group by current CP, highest first. Cards show level, CP, XP, traits, attributes, and availability. Character details add derived combat stats, skills, and equipment. Dismissal requires typed confirmation, returns equipped items to the stash, and removes the character from saved parties and raid groups. An adventurer on an active expedition cannot be dismissed.

Adventurers use cumulative XP. Level `L` starts at `20 × (L − 1) × L` XP, so level 60 starts at 70,800 XP. Adventurers at the Hall cap can keep fighting and resume gaining XP after the cap rises. Rewards cannot bank XP beyond the current cap.

## Attributes, combat stats, and skills

**Character attributes** are STR, VIT, INT, DEX, and AGI. **Combat stats** are derived values such as Attack, HP, MP, Defense, Magic Defense, Speed, Evasion, and Block. Equipment, traits, passives, and research contribute to the derived profile.

| Class | Level 1 STR / VIT / INT / DEX / AGI | Growth numerators in the same order | Primary Attack scaling | Role |
| --- | --- | --- | --- | --- |
| Warrior | 12 / 12 / 3 / 7 / 6 | 7 / 6 / 3 / 4 / 4 | STR × 0.65 | Physical frontline, protection, Defense reduction |
| Ranger | 6 / 7 / 4 / 13 / 10 | 3 / 4 / 3 / 7 / 7 | DEX × 0.60 | Physical damage, accuracy, crit, enemy delays |
| Mage | 3 / 6 / 15 / 6 / 10 | 3 / 4 / 9 / 3 / 5 | INT × 0.55 | Magic damage, area damage, Magic Defense reduction |
| Cleric | 6 / 10 / 13 / 5 / 6 | 3 / 6 / 9 / 3 / 3 | INT × 0.45 | Healing, barriers, magic damage |

- Base growth is `Base + floor(GrowthNumerator × (Level − 1) / 5)`. Add flat sources first. Effective attributes then use `floor(TotalFlat × (100 + SumOfAttributePercentages) / 100)`.
- Attack adds floored primary scaling to Weapon Damage. The unarmed contribution is `4 + floor(Level / 3)`. Adventurers have 100 base HP and 50 base MP before attributes and direct class growth. See [Combat and Stats](COMBAT_AND_STATS.md) for the full formulas.
- Physical Defense receives `floor(VIT / 6) + floor(DEX / 12)` and equipment adds its own Defense. Magic Defense receives `max(1, floor(INT / 4))` and flat Magic Defense. Cleric heals and Sanctuary scale with final Attack. Devotion and Healing Bonus increase HP restored.
- Base Crit Chance is 5% and base critical bonus damage is +50%. Base Evasion is `min(25%, 2% + 0.15 percentage points × AGI)`. Base Block is `min(20%, 2% + 0.10 percentage points × STR)`. A successful block reduces eligible physical damage by 30%. Speed determines initiative.
- Passives and applicable derived-stat modifiers build on these baselines. Stamina has no role in current combat.

Each class has four active skills and two passives. For skills in unlock order, rank I/II/III levels are 3/18/36, 8/25/44, 12/28/48, 22/38/54, 32/46/60, and 42/52/60. The character page previews locked skills. Active skills have automatic usage conditions, cooldowns, and fixed MP costs by skill rank. Arcane Efficiency discounts Mage costs before rounding up. Divine Renewal still restores a share of the Cleric’s Max MP when an action restores HP.

| Class | Active skills | Passives |
| --- | --- | --- |
| Warrior | Guard, Heavy Strike, Shield Break, Earthshaker | Iron Constitution, Battle Hardened |
| Ranger | Aimed Shot, Pinning Shot, Split Arrow, Finishing Shot | Keen Eye, Deadly Precision |
| Mage | Arcane Bolt, Frostbind, Shatter Ward, Cinderstorm | Arcane Efficiency, Spell Mastery |
| Cleric | Mend, Radiant Strike, Sanctuary, Light of Renewal | Devotion, Divine Renewal |

## Parties, formations, and readiness

Create a regular party with up to four ordered slots, or a Raid Group with two parties of four. The editor shows all slots at once. Slot order determines formation bonuses. Enemies normally pick a random living target and can be redirected by Taunt. Some encounter mechanics use fixed or specialized targeting.

| Formation | Slot 1 | Slot 2 | Slot 3 | Slot 4 |
| --- | --- | --- | --- | --- |
| Standard | — | — | — | — |
| Shield Wall | +10 pp Damage Reduction | +5 pp Damage Reduction | +5% Attack | +5% Attack |
| Spearhead | +10 pp Damage Reduction | +5% Attack | +5% Attack | +5% Attack |
| Assault | +5% Attack | +5% Attack | +5% Attack | +10% Attack |

Specialized bonuses require Formation Drills rank I and a lineup of at least two. Each raid party uses its own formation. Shield Wall supports dual-front pressure, Spearhead protects a single lead, and Assault trades protection for a faster clear. Class mix, skills, and encounter behavior determine whether those tradeoffs pay off.

**Combat Power** combines level, permanent attributes, item level and rarity, and weighted combat stats, including Speed and Cleric healing. Party and Raid Group total CP is the sum of member CP, calculated before formation combat bonuses. A matching CP does not ensure suitable mitigation, healing, targeting, or damage for a given encounter.

## Quests, raids, and expeditions

| Content | Count | Dispatch | Equipment focus |
| --- | ---: | --- | --- |
| Easy quest | 60 | Regular party, up to four | Accessories |
| Normal quest | 60 | Regular party, up to four | Armor |
| Hard quest | 60 | One to four, suggested level advisory | Weapons |
| Normal dungeon raid | 10 | Exactly eight, each at or above the encounter level | Dungeon-exclusive gear |
| Hard dungeon raid | 10 | Exactly eight level-60 adventurers; Guild Hall 30 and a Normal clear of that dungeon | Epic and Legendary dungeon gear |

The Contract Board lists unlocked quests from highest level to lowest, with filters, duration, difficulty, and rewards. Levels run from 1 to 60 across all three difficulties. Quest titles with numbered regional variants use Roman numerals. Quest loot previews show possible drops. The Hall opens a new Normal dungeon every three levels. Its suggested level follows the Hall's highest Hard quest at that unlock. The first two Areas run in separate lanes. Both must clear before the two parties fight the shared boss. The [dungeon boss catalog](DUNGEON_BOSSES.md) describes the opponents and lane objectives.

Quest enemies gain a flat Attack bonus after the existing difficulty adjustments. The bonus is +1 at levels 1–5, +2 at 6–10, +3 at 11–25, +5 at 26–45, and +7 at 46–60. The bonus applies to each enemy, including reinforcements.

The dispatch dialog lists lineups and evaluates availability. Different encounters can run together with disjoint lineups. A given quest or raid code can have one active expedition in the guild. Every member must be available. An adventurer who is already dispatched or still recovering blocks that lineup from dispatching. Characters on expeditions cannot change equipment. The details page shows the quest title, lineup, class, level, CP, status, and journal.

Victory grants gold, XP, a variable quantity of eligible materials, and equipment drawn from the encounter's loot rules. Defeat gives half the listed XP and zero victory gold or loot. A fallen adventurer enters recovery when the expedition settles, even if the lineup wins. Default recovery lasts one hour, with research reductions. The roster displays the remaining recovery time.

## Combat and settlement

1. **Dispatch snapshots the fight.** The server stores lineup order, identities, levels, skills and calculated stats, CP, formation, encounter waves, reward data, ruleset version, seed, and due time. Later roster or equipment changes do not rewrite the expedition's input.
2. **Combat runs deterministically.** A seeded server simulation gives each living combatant one action per turn. Speed and delay effects determine the order. Physical attacks account for accuracy, evasion, Defense, and eligible blocks. Magic uses Magic Defense. Crit, penetration, damage bonuses, damage reduction, Guard, and barriers apply within their mechanic-specific steps. Skills choose actions and targets automatically. Raid bosses use defined pressure patterns, healing suppression, and enrage where configured.
3. **Settlement is guarded.** A delayed worker job resolves due work. A scheduled recovery pass catches missed work. Database locking and a pending-status recheck prevent duplicate awards. Rewards, recovery, journal, expedition state, and associated activity are committed together.
4. **The journal makes the result readable.** It narrates encounters, strikes, skills, defensive reactions, fallen adventurers, and the final result. Journals with recorded replay data support lane grouping, Replay JSON, and a separate Watch Replay window. Timers in the browser reflect server state. Closing the browser does not stop progress.

Three early Hard quests have targeted Attack adjustments. Slatebreak Nest increases the lead enemy's effective Attack by 25%, The Broken Reliquary increases its formation's by 10%, and Ashen Keep increases its formation's by 20%. The six later Hard raids, from The Veiled Theatre through The Iron Sepulchre, have max-HP-based boss enrage pulses of 6%, 12%, 24%, 38%, 65%, 85%, 110%, and 130% over the first eight enrage pulses. Each subsequent pulse adds 20 percentage points. The configured pulse is applied through the pulse mechanic, where applicable defensive effects can still matter. The first four Hard raids and Normal raids use their own raid tuning.

## Loot, equipment, and crafting

### Equipment and loot

| Class | Weapon | Armor | Class accessory |
| --- | --- | --- | --- |
| Warrior | Sword or warhammer | Heavy armor | Signet |
| Ranger | Bow or crossbow | Leather armor | Brooch |
| Mage | Staff or wand | Cloth armor | Focus |
| Cleric | Mace or scepter | Mail armor | Reliquary |

Each character can wear one weapon, one armor piece, and one accessory. Shared accessories can fill the same accessory slot as class gear. Items have an item level, required level, rarity, eligible classes, and deterministically generated stats. Weapon Damage rises with item level and rarity. Flat equipment stats use whole numbers. Item level and rarity determine the modifier budget, and class-specific accessory pools favor the class's role. Existing equipment codes resolve to their original definitions.

Core percentage lines appear from item level 40. The pools depend on equipment type and can include Attack, HP, defenses, or attributes. Some items roll flat Speed in the same slot. Advanced lines from 50 include Crit Chance, Crit Damage, Damage Reduction, Damage Boost, Armor Penetration, and Healing Bonus where eligible. Legendary gear requires adventurer level 60. Legendary raid gear can reach item level 65, or 70 for Hard Iron Sepulchre.

**INT% specialization** uses distinct `-int` item codes for eligible Rare-or-better staffs and maces at item level 40 or higher. Loot selects the original weapon type and rarity first. Then 20% of eligible core selections become INT% variants. The modifier replaces the original core line, keeps the advanced line, and respects the original core budget. The nominal rolls are 1–2% at levels 40–49, 2–3% at 50–59, 3–4% at 60 below Legendary, and 3–5% on level-60 Legendary weapons. A capped result can be lower than the nominal roll. INT% takes effect through Intelligence-derived Attack, Healing, MP, and Magic Defense.

Quest equipment cannot exceed the quest's item level. Dungeon gear is exclusive to the relevant dungeon and receives a flat-stat premium over comparable quest gear. Normal raids below level 20 award Rare gear. At levels 20–59 they roll 65% Rare and 35% Epic. Level-60 Normal raids roll 45% Rare, 45% Epic, and 10% Legendary. Hard raids roll 75% Epic and 25% Legendary.

### Workshop

Players use **Process Materials** to refine ores into ingots, wood into planks, hides into leather, fibers into cloth, and raw curios into accessory components. Metal supplies swords, maces, plate, and mail. Wood supplies bows and staves. Leather supplies leather armor, and cloth supplies robes. Recipes draw on the materials dropped in quests and raids, with raid catalysts for applicable higher-rarity outputs.

**Craft Equipment** shows filterable, fixed recipe outputs, their equipment stats, material requirements, treasury cost, and the player's stock. Item levels and rarities follow Guild Hall and loot progression. INT% craftables have separate fixed-output recipes, so original recipes still produce their original gear. The source dialog shows where materials can be obtained. Both processing and equipment crafting take time. Results settle into the guild's stash.

The Workshop has one active slot and two waiting slots. Workshop Scheduling research adds up to three waiting slots. Start a craft to queue more equipment crafting, or start a processing job to queue more processing. The batch stays the same type until it drains. Inputs are reserved when a job is accepted. Waiting jobs can move up or be cancelled for a refund. The active job continues to its scheduled end. The minute scheduler and Workshop reads settle due jobs. The queue uses scheduled completion times to catch up after downtime.

## Player interface and feedback

| Screen | Main interactions |
| --- | --- |
| Sign in and create guild | Account authentication and guild setup |
| Guild Overview | Treasury, navigation, and **Ongoing** activities for expeditions and other active timers. Recruit rotation has its own timer on Recruitment. |
| Guild Hall | Upgrade requirements, unlocks, construction, and research |
| Recruitment and Roster | Class filters, recruit lock and hiring, compact character cards, XP, recovery, and adventurer detail |
| Character Details | Attributes, combat stats, class skills, equipment, CP comparison, and dismissal |
| Parties | Regular parties and Raid Groups, slot editing, formation selection, and total CP |
| Contract Board and Dungeon Raids | Unlocked content, level, duration, reward previews, and dispatch |
| Expeditions | Active entries first, live timers, dispatch snapshots, results, and narrative journals |
| Inventory and Workshop | Filterable equipment, wearer links, raw and processed materials, sources, timed jobs, and output previews |
| Achievements | One board with grouped milestones, separate achievements for each dungeon's Normal and Hard clears, and selectable unlocked titles |
| Guild Activity | Table of hires, dismissals, expedition and raid starts and completions, and Hall upgrade events |

The parchment and iron UI uses medieval typography, compact panels, themed modal dialogs, keyboard-visible controls, and shared equipment stat formatting. Equipment names use rarity colors. Equipment comparisons show stat and CP changes and start with the highest-CP-gain candidates. Timed completions, a ready Hall upgrade, and new achievements surface through red-dot indicators and compact one-time toasts. There is no dedicated notifications page.

## Architecture, data, and API

The project is a modular monolith. React, TypeScript, Vite, and Tailwind serve the SPA. PHP 8.5 and Laravel 13 run game rules, the same-origin session API, scheduled recovery, and the queue. MySQL stores durable state. Redis handles delayed jobs and queue delivery. Docker Compose runs the app, MySQL, Redis, worker, scheduler, and migration service.

| Layer | Responsibility |
| --- | --- |
| `resources/js` | Route screens, typed API clients, shared UI, notifications, and countdowns |
| `routes/web.php` and HTTP controllers | Serve the SPA, validate and authorize requests, invoke application actions, and serialize responses |
| `app/Actions` | Guild-scoped writes, transactional workflows, dispatch, settlement, hiring, equipment, research, and workshop management |
| `app/Game` | Domain formulas, equipment generation, growth, formation and combat rules, and content catalogs |
| Models, migrations, and catalog data | Durable records, schema evolution, and source catalogs |
| Jobs and scheduler | Resolve due work and run recovery when a delivery is missed |

**State ownership.** A user owns one guild. The guild owns its Hall, adventurers, recruitment offers, parties, expeditions, item and material stock, workshop jobs, research ranks, achievements, activity, and notifications. Party memberships associate adventurers with ordered slots. An item can be in the stash or equipped by one adventurer. Expeditions retain a versioned snapshot and journal so past results remain readable when live data changes. Timed work stores server-side due timestamps.

**API.** The JSON API uses `/api/v1` on the web middleware stack. Registration and login are rate limited. Authenticated requests use the Laravel session, and state-changing requests use CSRF protection. The server validates guild ownership, eligibility, and inventory independently of UI controls.

| API group | Typical contracts |
| --- | --- |
| `/auth` | Register, sign in, retrieve the current player, and sign out |
| `/guild`, `/guild/hall` | Guild summary, activity, notifications, achievements and title, Hall upgrades, and research |
| `/recruitment-offers`, `/adventurers` | List offers, lock or unlock, hire, read roster and details, dismiss, preview or change equipment |
| `/parties` | Read, create, update, and delete parties and Raid Groups |
| `/quests`, `/dungeon-raids`, `/expeditions` | Read encounter catalogs, dispatch, list active or settled work, read details and journals |
| `/inventory`, `/workshop` | List equipment and materials, preview sources and recipes, start jobs, move up or cancel waiting jobs |

**Verification.** The Laravel suite covers progression, equipment compatibility, recruitment, eligibility, formations, combat, and timed activities. Prefer the relevant PHPUnit feature or unit tests when changing a rule. Run `php artisan test --compact` for the backend and `npm run build` for the frontend. For local Docker setup and commands, see the repository README.

## Planned endgame

The Contract Board includes a Siege preview. The proposed encounter uses six parties of four at Guild Hall 30. See the [Siege design](ENDGAME.md) for waves, rewards, and open balance decisions.

## Project reference

Use this guide for the integrated view. The specialized references cover current rules and catalogs. The endgame and development plan pages describe proposed work.

- World, opponents, and encounter listings. [World](WORLD.md), [Quest catalog](QUEST.md), [Dungeon bosses](DUNGEON_BOSSES.md)
- Attribute and gear rules. [Combat and Stats](COMBAT_AND_STATS.md), [Equipment and Workshop](EQUIPMENT.md), [Materials](MATERIALS.md)
- Release work and open decisions. [Development plan](DEVELOPMENT_PLAN.md)
- Engineering details. [Architecture](ARCHITECTURE.md), [Database](DATABASE.md), [API](API.md), [Current route definitions](../routes/web.php), [Local setup](../README.md)
- Future content. [24-adventurer endgame design](ENDGAME.md)
