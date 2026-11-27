# Endgame Raid — The Siege of the Iron Crown

**Status** — The Contract Board shows an encounter preview. Siege dispatch, combat, and rewards are proposed. Benchmark the 24-adventurer design against current eight-adventurer Dungeon Raids before finalizing the numbers.

## Entry and formation

- Unlocks at **Guild Hall Level 30**. All **24 adventurers** must be **Level 60**.
- The raid consists of **six groups of four**. Set a formation independently for each group when building the raid lineup. Standard is the default. The planned Siege options after **Formation Drills Rank I** are Spearhead, Shield Wall, and Assault. Each group keeps its selected formation for the full expedition.
- Formation bonuses apply within each group using the four-member party rules. Slot 1 remains first in the targeting order for enemies assigned to that group.
- Use level-60 crafted gear and endgame Dungeon Raid drops as the starting preparation path. Test full Epic-or-better loadouts and compare them with a mix of Epic and Legendary gear. Prioritize armor for frontliners and weapons for damage dealers.
- Start with **1,565 recommended raid average CP** and **1,540 recommended average CP for each group**. Show warnings for groups below the target or with empty equipment slots. Hall level, character level, and lineup size are the entry requirements.
- Establish entry CP and survivability targets using the current combat rules, equipment catalog, and formations. Use matched seeds across loadouts before publishing a recommended threshold.
- Start simulations with one Warrior, one Cleric, and two damage dealers per group. Mix Rangers and Mages, then test alternate compositions and formations.

### Final Siege formation bonuses

These values are frozen for encounter design and the next simulation pass. Apply each bonus to the member in its slot. Standard is the zero-bonus baseline.

| Formation | Slot 1 | Slot 2 | Slot 3 | Slot 4 | Intended advantage | Tradeoff |
| --- | --- | --- | --- | --- | --- | --- |
| Standard | None | None | None | None | Default formation | No stat bonuses |
| Spearhead | +10% Damage Reduction | +5% Attack | +5% Attack | +5% Attack | Strong lead survival and consistent damage | Less protection for slot 2 |
| Shield Wall | +10% Damage Reduction | +5% Damage Reduction | +5% Attack | +5% Attack | Survival when both front slots are pressured | Lower offensive output |
| Assault | +5% Attack | +5% Attack | +5% Attack | +10% Attack | Faster kills and stronger damage checks | No defensive formation bonuses |

## Encounters

| Wave | Encounter | Challenge |
| --- | --- | --- |
| 1 | The Gate Watch | Six isolated fights test local front lines. Each group faces a guard and two attackers. |
| 2 | The Siege Engines | Each living engine fires a volley at the end of Round 3 and every two rounds after that, dealing 12% of each living lane member’s maximum HP before mitigation. Destroying the engine on or before the final action of that round cancels the volley. |
| 3 | The Iron Gatekeeper | The Gatekeeper is immune to magic damage and its on-hit effects throughout the fight and acts at normal Action Speed. Heavy strikes rotate between living groups in slot order. The first strike attempt marks the group’s lead even if it misses. A repeat strike that lands instantly kills the marked adventurer. A miss leaves the mark active. Whenever the marked adventurer falls, the mark transfers to the next living member in that group’s slot order. |
| 4 | The Three Bastions | Groups 1–2, 3–4, and 5–6 fight in three lanes. Lane 1 takes 20% less physical damage, Lane 2 takes 20% less magic damage, and Lane 3 takes 30% less damage from attacks. At the start of each round from Round 4, each Bastion gains a shield worth 10% of its own Max HP per other living Bastion. Reinforcing parties go to the living Bastion with the lowest current HP, breaking ties by lane number. |
| 5 | The Crown Forgebinder | Each living attendant grants the boss +10% Defense and +10% Magic Defense, up to +30% each. The boss begins attacking after the first attendant falls and its cleared pair enters the boss fight. Resolve the pair’s Taunt before the boss’s first attack. The boss targets the active Warrior if Taunt is up and otherwise attacks a random living adventurer anywhere in the raid. |
| 6 | The Hollow Guard | Each group faces a Hollow Guard that alternates a physical strike against its first living member and a magical strike against its second living member. If only one member remains, both strikes target them. A durable lead and a second frontliner with Magic Defense help the group withstand both attacks. |
| 7 | The Crown’s Twin Regents | Three groups start on each boss. When the first Regent falls in round R, the raid must defeat the surviving Regent by the end of round R + 2. Missing the deadline wipes the raid. Groups can cross over after their target falls, and the deadline keeps running during the transfer. |
| 8 | The Iron Sovereign | The Sovereign shields itself and summons guards at 70% and 35% HP. Damage beyond either threshold carries through. While shielded, it spends its normal turn stunning one random living adventurer anywhere in the raid for one action, dealing no damage. Parties that clear their guard lane wait until all lanes clear. From Round 9 onward, enrage pulses hit every living adventurer, including those fighting guards or waiting. Healing drops to 25% on the first pulse and to zero on the next round. |

### Encounter design priorities

Design encounters around combat pressures. Keep formation choice open. Frequent attacks on slots 1 and 2 can reward Shield Wall and two durable adventurers. Spearhead can handle the same pressure with a strong lead and sufficient healing. Assault can succeed by shortening the dangerous phase.

1. Use the existing sustained slot 1 pressure as the Spearhead reference.
2. Expand pressure on both front slots, including repeated attacks on slot 2, to test Shield Wall.
3. Refine timed objectives, dangerous adds, and damage checks where faster kills can improve survival.

## Expedition rules

- Dispatch all six groups together. The server snapshots each group's selected formation and slot order along with its members' gear, stats, and skills. Resolve targeting, lane assignments, and reinforcement deterministically.
- Use a **12-hour base expedition time** as the first pacing target. Carry HP and MP across waves. After Waves 3 and 5, restore **15% of max HP and 20% of max MP** to survivors, capped at each maximum. Fallen adventurers sit out the remaining waves and enter standard post-expedition recovery with applicable dispatch-time research.
- A cleared group enters the receiving fight together at the latest next scheduled action tick among its living members. Waiting members do not bank extra actions. The receiving fight continues during the transfer. The group keeps its selected formation. Use the encounter’s lane priority when it specifies one. Otherwise, join the eligible lane with the most living enemies, breaking ties by lane number.
- The combat journal records each group’s progress, boss phases, and the cause of an enrage or wipe.

## Rewards

- All Iron Crown equipment is raid-exclusive **Legendary at Item Level 65**, with **Required Level 60**. A full clear guarantees one random weapon from the four class weapons. Character progression remains capped at Level 60.
- Target **10–15% more weapon damage or primary defensive value** compared with equivalent 10-man Legendary gear, with stronger secondary bonuses. For example, the 96-damage Sepulchral Legendary weapon maps to about **106–110 weapon damage**, and the 58-Defense Sepulchral plate maps to about **64–67 Defense**. Tune each item individually and keep flat bonuses as whole numbers.
- Use separate **item level (65)** and **required character level (60)** checks. The current Legendary rule expects an item level of 60. Any implementation must explicitly allow these Iron Crown items while keeping ordinary Legendary gear at Item Level 60.
- Start with **one Iron Crown Sigil per full clear** and **four sigils for a chosen piece**. Roll equally across the four weapons on every full clear. Sigils can buy any listed piece.
- Each cleared wave awards gold or raid materials once per expedition. Award earned loot at settlement, including after a later defeat. Waves 1 through 7 each have a chance to drop one Legendary from their wave pool. Reserve weapons and sigils for a full clear.

Wave 2 and Wave 3 roll equally between their two class accessories when an accessory drops. Final drop chances are pending simulation.

| Wave | Equipment pool |
| --- | --- |
| 1 | Heart of the Iron Crown |
| 2 | Gatekeeper’s Signet or Forgebinder’s Focus |
| 3 | Last Watch Brooch or Twin Regents’ Reliquary |
| 4 | Sovereign’s Bulwark |
| 5 | Forgebinder’s Vestments |
| 6 | Mantle of the Silent Bastion |
| 7 | Mail of the Unbroken Oath |
| 8 | One of the four class weapons, guaranteed |

### Iron Crown Legendary equipment

| Slot | Equipment | Type | Eligible class |
| --- | --- | --- | --- |
| Weapon | Crowncleaver | Sword | Warrior |
| Weapon | Oath of the Last Watch | Bow | Ranger |
| Weapon | Scepter of the Hollow Throne | Staff | Mage |
| Weapon | Mercy of the Fallen Crown | Mace | Cleric |
| Armor | Sovereign’s Bulwark | Heavy Plate | Warrior |
| Armor | Mantle of the Silent Bastion | Leather | Ranger |
| Armor | Forgebinder’s Vestments | Cloth | Mage |
| Armor | Mail of the Unbroken Oath | Mail | Cleric |
| Accessory | Heart of the Iron Crown | Pendant | All classes |
| Accessory | Gatekeeper’s Signet | Signet | Warrior |
| Accessory | Forgebinder’s Focus | Focus | Mage |
| Accessory | Last Watch Brooch | Brooch | Ranger |
| Accessory | Twin Regents’ Reliquary | Reliquary | Cleric |

### Class accessory percentage bonuses

These are draft values for testing. Each class accessory grants its primary attribute and signature modifier.

| Accessory | Primary attribute | Signature modifier |
| --- | --- | --- |
| Gatekeeper’s Signet | +8% STR | +18% Armor Penetration |
| Forgebinder’s Focus | +8% INT | +6% Damage Boost |
| Last Watch Brooch | +8% DEX | +6% Crit Chance |
| Twin Regents’ Reliquary | +8% INT | +11% Healing Bonus |

Heart of the Iron Crown grants +5% VIT, +8% HP, and +4% Damage Reduction. The INT% lines on caster accessories and armor are proposed item-level 65 raid exceptions to the existing weapon-only INT% rules. Test them alongside existing INT% weapons before finalizing the bonuses.

### Class weapon percentage bonuses

| Weapon | Primary attribute | Action speed | Signature modifier |
| --- | --- | --- | --- |
| Crowncleaver | +7% STR | +5% Action Speed | +16% Armor Penetration |
| Oath of the Last Watch | +7% DEX | +5% Action Speed | +6% Crit Chance |
| Scepter of the Hollow Throne | +7% INT | +5% Action Speed | +5% Damage Boost |
| Mercy of the Fallen Crown | +7% INT | +5% Action Speed | +10% Healing Bonus |

These are draft values for testing. INT% on the two weapons is a proposed item-level 65 raid exception. Together with the caster armor and accessory, it brings the full set to +18% INT before rounding.

### Class armor percentage bonuses

Each armor has four percentage lines. These are draft values for testing.

| Armor | Class | Defense | Magic Defense | Primary attribute | Signature modifier |
| --- | --- | --- | --- | --- | --- |
| Sovereign’s Bulwark | Warrior | +8% | +4% | +4% STR | +5% Damage Reduction |
| Forgebinder’s Vestments | Mage | +4% | +8% | +3% INT | +5% Damage Boost |
| Mantle of the Silent Bastion | Ranger | +6% | +5% | +4% DEX | +5% Crit Chance |
| Mail of the Unbroken Oath | Cleric | +6% | +7% | +3% INT | +8% Healing Bonus |

The caster armor INT% lines are proposed item-level 65 raid exceptions. Test the plate with the shared pendant for front-line durability, the leather with the brooch for damage and crit stacking, and caster armor with the class accessory and an eligible INT% weapon for total damage or healing.

## Balancing and open decisions

- Run at least 100 fixed seeds per lineup. Target **80% or better** full clears for a well-equipped balanced roster using formations matched to its assignments. Check that a raid with one undergeared group shows a recognizable lane failure and that extra healers cannot reliably carry a low-damage lineup through the final enrage.
- Compare formation assignments on the same seeds. Track clears, successful formation choices by party composition, slot-specific survival, per-wave deaths, MP remaining after each break, and boss phase timing. Use these results to revise the CP recommendations and choose final timing, recovery, and reward values.
