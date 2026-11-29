# Combat and Stats

This reference describes the current implementation. Character stats are the five primary attributes. Combat stats are the values derived from those attributes, equipment, research, and class passives.

## Character attributes

| Attribute | What it does |
| --- | --- |
| STR (Strength) | Raises Warrior Attack and helps every class block physical hits. |
| INT (Intelligence) | Raises Mage and Cleric Attack. Increases MP and Magic Defense, and makes Cleric heals stronger. |
| VIT (Vitality) | Increases maximum HP and adds some Defense. |
| DEX (Dexterity) | Raises Ranger Attack, helps physical attacks land, and adds a little Defense. |
| AGI (Agility) | Helps determine initiative and dodge physical attacks. |

Each cell below is **level 1 base / growth per complete five-level cycle**. Each cycle awards 4, 5, 5, 5, and 5 points on successive level-ups. Each class has a fixed allocation for those points. The shared base attribute total at level L is `40 + floor(24 × (L − 1) / 5)`, reaching 323 at level 60.

| Class | STR | VIT | INT | DEX | AGI | Primary |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| Warrior | 12 / 7 | 12 / 6 | 3 / 3 | 7 / 4 | 6 / 4 | STR, physical |
| Ranger | 6 / 3 | 7 / 4 | 4 / 3 | 13 / 7 | 10 / 7 | DEX, physical |
| Mage | 3 / 3 | 6 / 4 | 15 / 9 | 6 / 3 | 10 / 5 | INT, magic |
| Cleric | 6 / 3 | 10 / 6 | 13 / 9 | 5 / 3 | 6 / 3 | INT, magic |

Each class has a total growth numerator of 24. At level 1, before external bonuses, maximum HP is 124 for Warrior, 114 for Ranger, 112 for Mage, and 120 for Cleric. Maximum MP is 59, 62, 95, and 89 respectively.

### Progression

Cumulative XP to reach level L is `20 × (L − 1) × L`. For example, level 10 starts at 1,800 XP, level 30 at 17,400 XP, and level 60 at 70,800 XP. The highest quest level unlocked by the Guild Hall is the current character level cap. Guild Hall levels 1, 2, and 3 cap characters at levels 3, 6, and 10. From Hall level 4 onward the cap is `10 + floor(50 × (Hall level − 3) / 27)`, reaching 60 at Hall level 30. Capped adventurers can still participate in expeditions and raids.

### Attribute bonuses

- Flat guild research bonuses, equipment, and traits add to the base attributes. Special recruits gain +1 to every attribute and another +2 to their class primary.
- Traits grant only STR, VIT, INT, DEX, or AGI. Their effects on combat stats come through the same formulas as other attribute bonuses.
- Equipment percentage bonuses to STR, INT, VIT, DEX, and AGI apply to the total flat attribute, including trait and research bonuses, before combat stats are derived. The result is rounded down.
- Class passives apply to derived stats before percentage modifiers to Attack, Defense, HP, and Magic Defense. Percentages affecting the same stat add before scaling.

## Combat stats

The formulas below use effective attributes and show base values before applicable passives and percentage modifiers. Whole-number divisions are rounded down except where the formula says to round.

| Stat | What it does | Base formula or effect |
| --- | --- | --- |
| Attack | The starting strength of hits and damaging spells, including weapon damage and your class's main attribute. | Weapon Damage plus `floor(primary × class coefficient)`. The coefficients are Warrior 0.65, Ranger 0.60, Mage 0.55, and Cleric 0.45. Unarmed Weapon Damage is `4 + floor(L / 3)`. |
| Defense | Reduces damage from physical attacks. | Equipment Defense + `floor(VIT / 6) + floor(DEX / 12)`. |
| HP | How much damage you can take before falling in battle. | `100 + 2 × VIT` plus flat equipment HP and 5 HP per level gained for Warriors or 4 for other classes. |
| MP | The resource you spend to use active skills. | `50 + 3 × INT` plus 1 MP per level gained for Warriors and Rangers, or 1 MP per two levels gained for Mages and Clerics. |
| Magic Defense | Reduces damage from magic attacks. | Equipment Magic Defense + `max(1, floor(INT / 4))`. |
| Speed | Helps decide who acts first when combatants are ready at the same time. | AGI plus flat Speed from equipment in Turn-based combat. |
| Physical Accuracy Bonus | Makes physical attacks more likely to land. Magic attacks hit automatically. | +0.30 percentage points per DEX. The accuracy line is omitted for casters. |
| Evasion | Makes incoming physical attacks more likely to miss. | `min(25%, 2% + 0.15 percentage points × AGI)`. |
| Block Chance | Chance to reduce a landed physical hit by 30%. | `min(20%, 2% + 0.10 percentage points × STR)`. At 40 STR the chance is 6%. |
| Crit Chance | How often a landed attack deals a critical hit. | Starts at 5%. Passive and gear increases add percentage points, capped at 100%. |
| Crit Damage | Extra damage dealt by a critical hit. A +50% bonus means a crit deals 1.5 times normal damage. | Starts at +50%. Gear and Deadly Precision add percentage points to the bonus. At base, a critical hit uses a 1.5× damage multiplier. |
| Cleric healing and barriers | Basic healing uses 100% of final Attack. Mend, Light of Renewal, and Sanctuary use their listed percentages of Attack. | Devotion and Healing Bonus multiply HP restored. Sanctuary uses Attack without those modifiers. |
| Damage Reduction | Cuts incoming attack damage by a percentage after Defense or Magic Defense applies. | Reduces incoming attack damage by its percentage, capped at 30%. |
| Damage Boost | Increases damage dealt after skill, defense, and crit calculations. | Increases outgoing attack damage by its percentage. |
| Armor Penetration | Lets physical attacks ignore part of the target's Defense. | Reduces the target's effective physical Defense by its percentage for that hit, capped at 100% penetration. |
| Healing Bonus | Increases the HP restored by healing skills. +10% turns a 100 HP heal into 110 HP before healing suppression and missing HP limits. Sanctuary uses Attack for its barrier strength. | Increases outgoing healing by its percentage. Target healing modifiers still apply. |

Equipment grants flat Speed. Flat Speed affects initiative, while AGI still determines Evasion. Every 5 Speed through 100 shaves one tick off initiative recovery. Above 100 it takes 10 Speed per tick, with a 70-tick minimum. Full Speed breaks ties. Character CP adds 2 points per point of Speed. Older expedition snapshots keep their original timing.

## Initiative Skills

Each class has an Initiative Skill. The first adventurer of that class able to act uses it in turn order, spending their action and 0 MP. Only one copy of each skill is active per fight. If its owner falls, the effect fades until another adventurer of the same class spends an action to activate it. In dungeon raids, each lane has its own effects until the parties join for the shared Boss fight, where the skills activate again in turn order.

## Active skill MP costs

Each entry lists the fixed cost at ranks I, II, and III. Arcane Efficiency reduces Mage costs by 4%, 7%, or 10% according to its own rank. The final cost rounds up.

| Class | Active skills and MP costs |
| --- | --- |
| Warrior | Guard 5/8/12, Heavy Strike 8/12/16, Shield Break 12/16/21, Earthshaker 19/23/28 |
| Ranger | Aimed Shot 5/8/12, Pinning Shot 9/13/17, Split Arrow 13/17/22, Finishing Shot 19/23/27 |
| Mage | Arcane Bolt 10/22/36, Frostbind 18/30/45, Shatter Ward 33/48/65, Cinderstorm 74/85/96 |
| Cleric | Mend 10/22/35, Radiant Strike 16/27/43, Sanctuary 32/46/62, Light of Renewal 76/92/106 |

## How adventurers choose targets

For newly dispatched expeditions, adventurers using default offensive targeting consider living enemies in their encounter lane that the chosen action can target.

1. Non-boss enemies before bosses.
2. Lowest current HP within each group.
3. An enemy already attacked by an ally in the lane during the current round when HP is tied.
4. Formation order if the targets are still tied.

Multi-target attacks using default targeting take their targets in that order. Pinning Shot and Finishing Shot each keep their own target selection. Heals, barriers, and other ally support still follow their usual rules. Enemies continue using their own targeting, including effects such as Taunt.

## How hits resolve

1. Physical hit chance is `90% + DEX accuracy bonus − target Evasion + skill accuracy bonus`, clamped to 70–98%. Magic attacks bypass this physical hit check.
2. Landed attacks can crit. Attack damage uses skill power where applicable, a 95–105% damage roll, any critical multiplier, and mitigation from Defense or Magic Defense. The normal defense curve is `scale / (scale + effective Defense)` with `scale = 24 + defender level`. Defense debuffs and physical Armor Penetration adjust effective Defense first. Older snapshots can carry an alternate defense scale.
3. Damage Boost and Damage Reduction modify the mitigated damage multiplicatively.
4. Landed direct physical attacks, including ranged hits and critical hits, get a separate deterministic Block roll. A successful Block leaves 70% of the damage remaining after Defense and Damage Reduction, rounded down with a minimum of 1 damage. For a 100-damage hit after Defense, 20% Damage Reduction leaves 80, and a block leaves 56. When Block prevents damage, the journal reports how much it prevented.
5. Any active barrier absorbs damage before remaining damage reaches HP. Healing, barriers, and scripted raid enrage pulses do not use the Block roll.

Hit, critical, damage variance, and Block rolls come from the expedition seed and attack index. Expedition combat profiles are snapshotted at dispatch. Snapshots created before Block was introduced keep their original behavior.

In ruleset 13 dungeon raids, the boss marks one living adventurer at the end of Turn 2 and strikes at the end of Turn 3. It repeats every three turns before enrage. The strike uses 100%, 125%, or 150% of the boss’s Attack at Guild Hall progression tiers 3–9, 12–21, and 24–30 respectively, including their Hard versions. Marked Strike always hits and uses fixed base damage. Defense, physical Block, Guard, and barriers still apply. The mark expires if its target falls before impact.

## Equipment and research

Equipment has three slots: weapon, armor, and accessory. Weapon Damage contributes directly to Attack. Armor supplies most physical Defense, and gear can also grant Magic Defense, HP, and flat attributes. Item level, rarity, equipment type, and item source affect the bonuses an item can provide.

| Item level | Additional equipment stat lines |
| --- | --- |
| 40+ | A type-specific line such as Attack %, HP %, Defense %, Magic Defense %, STR %, VIT %, DEX %, or AGI %. Eligible equipment can roll flat Speed in the same slot. |
| 50+ | An additional type-specific line from Damage Reduction, Crit Chance, Crit Damage, Damage Boost, Armor Penetration, or Healing Bonus. |
| 60+ | Legendary equipment becomes eligible at item level 60 and requires adventurer level 60 to equip. Dungeon rewards can exceed item level 60. |

Percent lines vary by equipment type and item code. For exact gear, see [Equipment and Workshop](EQUIPMENT.md). Permanent guild research can add flat attributes or percentage bonuses to HP, Defense, and Magic Defense. Other research affects activities such as recovery, rewards, or crafting duration.

## Combat Power

Combat Power (CP) adds 100 points per character level, 20 points per permanent attribute point, rarity-weighted equipment points, and weighted combat stats. Speed contributes 2 CP per point. The current character sheet and equipment comparisons use this score.

Party and raid group total CP sums the current scores of their members. Equipment comparisons show the projected CP after the swap. Level requirements, composition, formation, and encounter mechanics still affect the outcome.

Older expedition snapshots retain their saved CP or use the matching legacy calculation. See [CombatPower.php](../../app/Game/Combat/CombatPower.php) for the current and legacy calculations.

## Implementation references

- [Character attributes and combat profiles](../../app/Game/Roster/CharacterAttributes.php)
- [XP progression](../../app/Game/Roster/Progression.php) and [Guild Hall caps](../../app/Game/Guild/GuildHall.php)
- [Combat rules](../../app/Game/Combat/CombatRules.php) and [Class skills](../../app/Game/Combat/ClassSkills.php)
- [Equipment stat generation](../../app/Game/Inventory/EquipmentStats.php)
- [Combat Power](../../app/Game/Combat/CombatPower.php)
