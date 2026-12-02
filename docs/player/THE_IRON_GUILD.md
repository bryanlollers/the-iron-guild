# The Iron Guild Player’s Manual v0.3.9

The Iron Guild is a single-player game about running an adventurers’ guild in Veyrland. Recruit adventurers, equip them, and send them on timed quests, dungeon raids, and Siege expeditions. You choose the lineup and prepare it before departure. Combat runs automatically, and the journal shows how your decisions played out.

## Contents

- [General overview](#general-overview)
- [Adventurers](#adventurers)
  - [Roster](#roster)
  - [Recruitment](#recruitment)
- [Lineups](#lineups)
  - [Quest Parties](#quest-parties)
  - [Raid Groups](#raid-groups)
  - [Siege Groups](#siege-groups)
- [Contract Board](#contract-board)
  - [Quests](#quests)
  - [Dungeon Raids](#dungeon-raids)
  - [Siege](#siege)
  - [Expedition Logs](#expedition-logs)
- [Inventory](#inventory)
  - [Stash](#stash)
  - [Gear Sources](#gear-sources)
- [Workshop](#workshop)
  - [Craft Equipment](#craft-equipment)
  - [Process Materials](#process-materials)
  - [Exchange Sigils](#exchange-sigils)
- [Guild Hall](#guild-hall)
  - [Guild Hall tab](#guild-hall-tab)
  - [Research](#research)
  - [Achievements](#achievements)

## General overview

1. **Check Adventurers.** A new guild starts with four adventurers, one from each class. Open **Roster** to see their levels, skills, equipment, and recovery status. Use **Recruitment** to add to the roster when you have room and gold.
2. **Save a lineup.** Open **Lineups → Quest Parties**, assign up to four adventurers to slots, and save the party. A Warrior and Cleric can help the party survive while a Ranger and Mage deal damage.
3. **Dispatch an expedition.** Start with an Easy quest from the **Contract Board**. Compare its suggested level, duration, and rewards, then choose an available party. Expeditions continue while the browser is closed.
4. **Review the result.** In **Expedition Logs**, open the completed expedition to see its rewards and **Combat Journal**. Check who fell or needed healing, and use the replay to see where a fight turned.
5. **Use the rewards.** Find new gear in **Inventory → Stash**, then compare and equip it from an adventurer’s **Roster** details. Use materials in the **Workshop**, and spend gold on recruitment, crafting, research, or the next Guild Hall upgrade.
6. **Open the next tier.** The **Guild Hall** lists the victories required for the next upgrade. Complete those contracts and start construction. Higher tiers open more quests and recruits, followed by dungeon raids and the Siege.

**Guild Overview** tracks ongoing work. **Guild Activity** lists recent milestones and expedition results. The [World of Veyrland](WORLD.md) describes the setting, and the [changelog](../../CHANGELOG.md) records published releases.

## Adventurers

### Roster

The roster groups adventurers by class and sorts each group by **Combat Power (CP)**. Open an adventurer to inspect skills, equipment, stats, and experience (XP), or compare a gear swap. Use CP as a quick comparison and check the skills, protection, and healing needed for the specific fight.

| Class | Role | Weapons | Armor | Accessory |
| --- | --- | --- | --- | --- |
| Warrior | Protects allies and weakens enemy defenses | Sword or warhammer | Heavy armor | Signet |
| Ranger | Deals accurate physical damage and can delay enemies | Bow or crossbow | Leather armor | Brooch |
| Mage | Deals magic damage and can hit multiple enemies | Staff or wand | Cloth armor | Focus |
| Cleric | Heals allies, provides barriers, and deals magic damage | Mace or scepter | Mail armor | Reliquary |

Each adventurer has one weapon, one armor slot, and one accessory slot. Gear must meet their class and level requirements. Adventurers gain XP from expeditions up to the current Guild Hall’s quest level cap, which reaches 60 at Hall 30. Those away on an expedition keep their dispatch equipment until they return. Fallen adventurers show a recovery countdown and become available for another expedition when it ends.

To remove an adventurer, open their details, choose **Dismiss Adventurer**, and type `DISMISS` to confirm. This returns their worn equipment to the stash and removes them from saved lineups. The guild must keep at least one adventurer, and you need to wait for any active expedition involving that adventurer to finish. See [Combat and stats](COMBAT_AND_STATS.md) for class skills and stat calculations.

### Recruitment

Compare candidates by class, level, traits, and gold cost. The board starts with 10 regular offers and refreshes hourly. **Recruitment Outreach** adds one, two, or three regular candidates at ranks I, II, and III. You can lock one candidate to keep the offer across refreshes. Hiring requires enough gold and an open roster slot. Guild Hall upgrades raise roster capacity and determine the level and base fee of new candidates.

#### Recruitment traits

A regular recruit has a 65% chance of no traits, a 30% chance of one trait, and a 5% chance of two. A special recruit has a 95% chance of one trait and a 5% chance of two. The first special trait always affects the class’s primary attribute (Strength for Warriors, Dexterity for Rangers, and Intelligence for Mages and Clerics). A second special trait uses the regular rarity and attribute rolls. Two traits always affect different attributes.

| Trait rarity | Regular trait roll | First special trait | Attribute bonus |
| --- | ---: | ---: | ---: |
| Common | 60% | 0% | +2 |
| Uncommon | 25% | 70% | +4 |
| Rare | 12% | 23% | +6 |
| Epic | 2.5% | 6% | +9 |
| Legendary | 0.5% | 1% | +12 |

On a regular trait roll, each eligible preferred attribute has twice the weight of each other eligible attribute. Warriors favor Strength and Vitality, Rangers favor Dexterity and Agility, Mages favor Intelligence and Agility, and Clerics favor Intelligence and Vitality.

The board has two special recruit slots. Each open slot rolls independently when the board is first populated and at each hourly refresh. The base chance is 10% per open slot. **Recruiting Network** raises it to 15%, 20%, or 25% at ranks I, II, or III. With both slots open, the chance of at least one special is 19% at base and 43.75% at rank III. A locked special recruit leaves one slot open for the next refresh.

Special recruits cost twice the regular fee. In addition to their traits, they gain +1 to every attribute and an extra +2 to their class’s primary attribute.

## Lineups

### Quest Parties

Save up to four adventurers in a named party. Assign each adventurer a slot and choose a formation for the party. A legal lineup needs at least one available adventurer to dispatch. A saved lineup can reuse adventurers from another lineup, but each adventurer can take part in only one active expedition.

**Auto-Fill Party** proposes adventurers for empty slots while keeping your selections in place. It considers formation priorities even when there are too few candidates to fill the party. Enable sharing to consider available members of other saved quest parties. When you save, members keep their relative order and move into consecutive slots starting at slot 1.

| Formation | Unlock | Effect |
| --- | --- | --- |
| Standard | Available immediately | Uses the adventurers’ normal stats |
| Shield Wall | Formation Drills I | Slot 1 gains 10% damage reduction, slot 2 gains 5% damage reduction, and slots 3–4 gain 5% Attack |
| Spearhead | Formation Drills II | Slot 1 gains 10% damage reduction, and slots 2–4 gain 5% Attack |
| Assault | Formation Drills III | Slots 1–3 gain 5% Attack, and slot 4 gains 10% Attack |

Formation bonuses require at least two party members. A lineup on an active expedition stays locked until the expedition settles.

### Raid Groups

Unlocks at Guild Hall 3. Build a named group from two four-member parties. You can use saved Quest Parties to fill the lineup and assign a formation to each party. Use eight distinct adventurers and meet the chosen dungeon’s minimum level before dispatch. The first and second parties normally take the left and right lanes, respectively. The dungeon dispatch dialog can swap their lanes for that expedition.

### Siege Groups

Unlocks at Guild Hall 30. Save six ordered parties with four adventurers and a formation in each. To dispatch, fill all 24 slots with distinct level-60 adventurers who are free and recovered. Party order matters for the Siege’s split encounters. Review the encounter card before assigning lanes and formations.

## Contract Board

### Quests

Filter the board by suggested level or difficulty. Your Guild Hall determines which levels are available, and each quest card gives the timer, enemies, and possible rewards. Ordinary quest levels are guidance for choosing a lineup. Choose **Dispatch** and select a saved Quest Party.

| Difficulty | Equipment reward category |
| --- | --- |
| Easy | Accessories |
| Normal | Armor |
| Hard | Weapons |

The guild can run multiple quests, dungeon raids, and Siege expeditions concurrently, subject to adventurer availability and encounter requirements. Each specific contract can have one active expedition, and an adventurer who is away or recovering cannot join another. Check [Quest catalog](QUEST.md) for the encounter and reward tables.

### Dungeon Raids

Normal dungeons unlock at Hall 3 and every third Hall level after that. Select a dungeon and review its requirements and possible loot. Normal requires eight adventurers at or above its suggested level. Hard mode requires Hall 30, eight level-60 adventurers, and a Normal victory in that dungeon.

A dungeon expedition has three Areas. The two parties fight in separate lanes during the first two Areas, and both lanes must clear for the group to advance. The parties face the boss together in the third Area. Use the lane preview and **Swap Lane Assignments** control in the dispatch dialog to match each party to the enemies it will face. See [Dungeon bosses](DUNGEON_BOSSES.md) for encounter details.

### Siege

At Guild Hall 30, select **The Siege of the Iron Crown** and dispatch a complete Siege Group. The expedition has eight waves and a base duration of 12 hours. **Siege Logistics** shortens it. The contract card shows where the six parties fight separately or together. Fallen adventurers sit out the remaining waves. Survivors recover 30% of their maximum HP and MP after each cleared wave.

In the final encounter, the boss calls its guards at 70% and 35% HP. Enrage starts on turn 9. Defeat the boss and finish its guard phases by the end of turn 11. If the fight reaches the start of turn 12 unresolved, the Siege ends in defeat. A full clear earns the **Crown Fallen, Iron Earned** achievement and unlocks **The Iron Guild** title.

When the expedition ends, each cleared wave independently rolls for one Legendary item from its own pool. The chance per wave is 25% after victory and 10% after defeat. A missed equipment roll awards one **Iron Crown Sigil**. A full clear awards one additional Sigil. On a successful final-wave roll, the game chooses a class at equal odds, then chooses one of that class’s two weapon variants at equal odds. Siege gear is item level 75 and requires adventurer level 60. Spend accumulated Sigils in the Workshop’s **Exchange Sigils** tab.

### Expedition Logs

Open an active expedition for its remaining time or a completed one for its outcome and rewards. The **Combat Journal** records actions and results. Use **Watch Replay** when available to step through an encounter, inspect combatants, and review turn order. The journal can also offer Replay JSON for download.

#### Combat and settlement

Living combatants take turns. Speed and delay help determine who acts first, and adventurers pick skills based on the fight and their remaining mana (MP). Enemy targeting can change with Taunt or encounter-specific rules. The expedition uses the equipment and lineup captured at dispatch.

In newly dispatched expeditions, default adventurer attacks choose from living enemies in the same lane that the action can target. They prioritize non-boss enemies, then lowest current HP within each group. If HP is tied, they favor enemies already attacked by an ally in the lane that round, then follow enemy formation order. Multi-target attacks use the same priority. Pinning Shot, Finishing Shot, and ally support use their own targeting. See [Combat and stats](COMBAT_AND_STATS.md#how-adventurers-choose-targets) for details.

- **Victory** awards the listed gold and XP and any equipment or materials earned. The Siege has its own completion rewards.
- **Defeat** in quests and dungeon raids gives half the XP recorded at dispatch, rounded down.
- **Recovery** applies to fallen adventurers even after victory. It scales with the adventurer’s level, from 5 minutes at level 1 to 60 minutes at level 60. **Field Medicine** shortens it by 5%, 10%, or 15% at ranks I, II, or III.

## Inventory

### Stash

Filter equipment by slot, rarity, class, or location. The results can include stashed and equipped items. Select an equipped adventurer’s name to open their details. **Crafting Materials** lists your raw and processed supplies.

Use **Auto Equip All** to preview proposed equipment changes and apply them together. **Unequip All** asks you to confirm returning available equipment to the stash. Gear assigned to adventurers who are currently away stays locked for the expedition.

Choose **Salvage** on stashed equipment to receive raw crafting material. The confirmation shows the exact material and quantity. Common and Uncommon items give one unit, Rare and Epic items give two, and Legendary items give three. For Epic or Legendary equipment, type `SALVAGE` before confirming. Confirming permanently removes the item.

### Gear Sources

Use this tab to look up equipment by item level (1–75), slot, class, and rarity. Results point to the quests, dungeon raids, Siege, Sigil exchanges, or Workshop recipes associated with the gear. Check the source’s requirements before planning an expedition or craft. For a specific recipe, the Workshop shows the materials you need and links to available sources.

## Workshop

### Craft Equipment

Choose a recipe by item level, slot, or rarity. Select **Ready to Craft** and **All Unlocked Levels** to find usable recipes across all open levels. The recipe panel shows the gear preview, requirements, material quantities, gold cost, and duration. Select a missing ingredient to check its sources or the processing recipes that make it.

The Workshop starts with one active job and two waiting slots. **Workshop Scheduling** adds up to three waiting slots. Crafting and processing share the queue. Finish one kind of work before starting the other. Waiting jobs can be moved up or canceled for a refund. Active jobs run to completion.

### Process Materials

Select an owned raw material to see the refined output and required inputs. The list sorts from highest to lowest item level. Choose a batch of 1, 2, 4, 8, 16, 32, or 64 outputs. Each unit of refined material consumes two units of raw material. The preview shows the total input and time for the batch. Completed refined materials become available for crafting.

See [Equipment and Workshop](EQUIPMENT.md) and [Materials](MATERIALS.md) for recipe and material references.

### Exchange Sigils

At Guild Hall 30, open **Workshop → Exchange Sigils** to browse the 17 equipment choices. Trade five **Iron Crown Sigils** for a piece. Each piece follows the name **The Iron Guild’s Battle-Tested [Equipment Type]** and has the same stats as the corresponding Siege drop. Check the class and level requirements before choosing a piece.

## Guild Hall

### Guild Hall tab

The Hall starts at level 1 and reaches level 30. Each upgrade shows its gold cost, timer, requirements, and unlocks. Higher levels expand the roster and raise recruitment and quest levels. You can continue using the current Hall while the upgrade runs.

- **Every upgrade** needs a win on the highest unlocked Hard quest and any Normal quest within the quest levels added by the current Hall. To reach Hall 2, win the level-3 Hard quest and any Normal quest from levels 1–3.
- **Hall 3** also requires at least six adventurers on your roster.
- **Hall 10 onward** also requires a second distinct Hard quest from that band when it contains at least two quest levels.
- **Hall 6, 9, 12, and every third level through 30** also require the previous tier’s Normal dungeon raid. To reach Hall 6, clear **The Sunken Belfry**, which opens at Hall 3.

Existing qualifying victories count. Follow the requirement links to the eligible contracts. Start the upgrade when requirements and gold are ready, and allow the timer to finish before starting the next one. Base construction from Hall 1 to 30 takes 30 real-time days and costs 1,877,485 gold. The first upgrade takes five minutes and costs 80 gold. The last takes two days, 22 hours, and 45 minutes and costs 300,000 gold.

### Research

Unlocks at Hall 5. Start a project from the research list and spend gold to develop one rank at a time. You can research while the Hall is under construction. New ranks must be completed in order.

| Rank | Hall required | Gold per project | Time per project |
| --- | ---: | ---: | ---: |
| I | 5 | 2,200 | 6 hours |
| II | 15 | 11,500 | 12 hours |
| III | 30 | 32,000 | 24 hours |

The 20 projects take 35 days of active research in total. The Hall gates can add waiting time. Rank III becomes available at Hall 30 and takes 20 days across all projects once their Rank II research is complete.

Choose research that helps your current plans. **Formation Drills** opens lineup options, **Field Medicine** reduces recovery, and **Workshop Scheduling** expands the waiting queue. The research list shows the remaining projects and their effects, including recruitment, expedition rewards, and combat stats.

### Achievements

Review milestones in Hall, Roster, Workshop, Research, Quests, Raids, and Siege. Each card shows its requirement and progress or completion. Some achievements award titles. Use the title selector on this tab to equip a title you’ve earned.
