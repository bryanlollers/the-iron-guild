# Endgame Raid — The Siege of the Iron Crown

**Status** — First-pass playable Siege. Benchmark the 24-adventurer design against current eight-adventurer Dungeon Raids before finalizing the numbers.

[Base Game Lore](BASE_GAME_LORE.md) governs the Siege’s narrative role, final adversary, and ending. This internal reference covers encounter design and balance targets.

The shared rules below use the current turn-based engine as their baseline. The Siege adds six-party transfers and Sovereign guard phases. First-pass balance values remain subject to testing.

## Entry and formation

- Unlocks at **Guild Hall Level 30**. All **24 adventurers** must be **Level 60**.
- Players set up one **Siege Group** with six ordered parties of four, assigning each adventurer to a slot within a party. The encounter uses party order to determine lane assignments. Set a formation independently for each party. Standard is available immediately. Formation Drills unlocks Shield Wall, Spearhead, and Assault at Ranks I, II, and III respectively. Each party keeps its selected formation for the full expedition.
- Formation bonuses apply within each group using the four-member party rules. Party and slot order identify adventurers for explicit targeting rules.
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

## Shared combat rules

- **Turn order.** Each encounter starts at Turn 1 with fresh readiness. Build the order from the readiness of eligible living combatants at the start of the turn. Speed drives readiness, and delay changes the next turn’s order. Break readiness ties by initial Speed order, then allies before enemies, then saved slot order. Each combatant gets one action opportunity. A defeated combatant is skipped, and a stunned combatant spends its opportunity clearing the stun. Combatants joining mid-encounter enter the order on the next turn.
- **Support and Initiative Skills.** Heals, barriers, buffs, and Initiative Skills can affect eligible allies across parties only while those parties share both a lane and an enemy encounter. In each fight, the first eligible member of each class to act activates that class’s Initiative Skill. It costs no MP and consumes that action. A living owner prevents duplicate activation. If the owner falls, the next eligible member of that class activates on their own action. A newly shared fight uses one shared set of owners. Reinforcements entering a fight already in progress use that fight’s current owners.
- **Targeting.** Normal enemy attacks choose a random living adventurer in the enemy’s fight. An eligible active Taunt redirects single-target attacks within that fight. Fixed-slot, rotating-group, and raid-wide mechanics follow their encounter rules and bypass Taunt. When a fixed slot is vacant, target the first living adventurer in the assigned group unless the mechanic specifies another fallback.
- **Shared Boss targeting.** An ordinary attack chooses a random living adventurer across all parties currently fighting the Boss and can be redirected by an eligible active Taunt. When the encounter specifies a targeting rule or mechanic, use that rule for the action. Enrage is raid-wide and affects every living adventurer, including those fighting in another lane or waiting.
- **Lane progress and transfer.** Resolve a lane clear as soon as its last enemy falls. A cleared party stops acting there and can reinforce another lane only when the wave explicitly permits it. The wave defines which lane receives the party. The receiving parties and the arriving party then share one fight.
- **Reinforcement timing.** In a wave that allows reinforcements, a party that clears its lane on Turn N joins the designated receiving party at the start of Turn N+1, before the turn order is built. The two parties fight together and can share eligible support from that turn onward. For example, if Party A clears on Turn 3 and is assigned to reinforce Party B, their shared fight begins on Turn 4. The arriving party keeps its formation, HP, MP, and combat readiness. Readiness affects action order within the shared turn.
- **Lane failure.** A lane with surviving enemies and no living adventurers remains uncleared. If the wave permits eligible reinforcements, they can take over at their party’s arrival. An uncleared required lane with no party able to fight there ends the attempt. An explicit encounter deadline still applies during any transfer.
- **Timing.** Apply start-of-turn pressure before the first action. Apply end-of-turn pressure after the last eligible action, then evaluate any end-of-turn deadline. An enemy-based effect expires if its source has fallen before it resolves. In the Iron Sovereign encounter, use a single Boss turn count through guard phases and waiting periods.

## Encounters

| Wave | Encounter | Challenge |
| --- | --- | --- |
| 1 | The Gate Watch | Three shared lanes, with Parties A+B, C+D, and E+F. Each lane faces two Gate Guards and four Watch Attackers. Sustained ordinary attacks test weapon quality and survivability across all three pairs. Cleared lanes wait for the others. |
| 2 | The Siege Engines | Each living engine fires a volley at the end of Turn 3 and every two turns after that, dealing 12% of each living lane member’s maximum HP before mitigation. Destroying the engine before the end-of-turn check cancels its volley. |
| 3 | The Iron Gatekeeper | The Gatekeeper is immune to magic damage and its on-hit effects and has one action opportunity per turn in readiness order. Heavy strikes rotate through groups with living members in group order, bypassing Taunt. The first attempt marks the group’s lead even if it misses. A repeat strike that lands instantly kills the marked adventurer. A miss leaves the mark active. Whenever the marked adventurer falls, the mark transfers to the next living member in that group’s slot order. |
| 4 | The Three Bastions | Groups 1–2, 3–4, and 5–6 fight in three lanes, each against a Bastion with **3,500 HP**. Lane 1 takes 20% less physical damage, Lane 2 takes 20% less magic damage, and Lane 3 takes 30% less damage from attacks. At the start of each turn from Turn 4, each Bastion gains a shield worth 10% of its own Max HP per other living Bastion. Reinforcing groups join the living Bastion with the lowest current HP, breaking ties by lane number. |
| 5 | The Crown Forgebinder | Each living attendant grants the Boss +10% Defense and +10% Magic Defense, up to +30% each. When the first attendant falls, the cleared pair moves into the shared Boss fight at the start of the next turn. The Boss enters the turn order once adventurers have arrived. Its normal attacks target adventurers in that fight. Taunt redirects attacks once an eligible Warrior has acted and activated it. |
| 6 | The Hollow Guard | Each group faces a Hollow Guard. On odd turns it uses a physical strike against the first living member in slot order. On even turns it uses a magical strike against the second living member. These strikes bypass Taunt. If only one member remains, either strike targets them. |
| 7 | The Crown’s Twin Regents | Three groups start on each Boss. When the first Regent falls on Turn T, defeat the survivor by the end of Turn T + 2. Missing the deadline wipes the raid. Each cleared party crosses over at the start of the next turn, and the deadline keeps running. |
| 8 | The Iron Sovereign | The final Boss shields itself and summons guards at 70% and 35% HP. See the phase rules below for threshold order, waiting parties, and enrage. |

### The Gate Watch first pass

- **Lane format.** Pair A+B, C+D, and E+F. Each pair shares eligible support and Initiative Skills from Turn 1. All three lanes must clear.
- **Pressure.** Gate Guards have **1,400 HP and 245 Attack**. Watch Attackers have **850 HP and 280 Attack**. Both use ordinary random, Tauntable physical attacks. Defeating enemies reduces incoming pressure.
- **Composition and gear check.** Benchmark six level-60 parties with one Warrior, Ranger, Mage, and Cleric each. Use Epic item-level 65 gear, with **Spearhead for A, C, and E** and **Assault for B, D, and F**. This formation order is a benchmark, and players choose their own formations.
- **Isolated result.** Across 500 matched seeds, both Epic 65 and Rare 65 cleared all three lanes in every run. Epic 65 averaged **6.91 turns** to clear the last lane and **0.01 fallen**. Rare 65 averaged **7.10 turns** and **1.07 fallen**. Casualties separate the gear tiers in this first pass.

### The Iron Gatekeeper candidate

- **Lane format.** All six parties share one fight.
- **Pressure.** Use **10,000 HP** as the first-pass candidate. The benchmark uses **245 Attack and 155 Defense**. The Gatekeeper ignores magic damage and its on-hit effects. It attempts one rotating heavy strike each time it acts, marking the party’s lead on the first attempt and killing the marked adventurer on a repeat hit.
- **Composition check.** The raid needs enough sustained physical damage to defeat the Gatekeeper before the strike rotation starts taking adventurers out of the expedition. The balanced Epic 65 roster cleared **500 of 500** runs, averaged **6.85 turns**, and suffered **zero new casualties**. This benchmark carried HP and MP from Waves 1–2 and used **30% recovery** after each wave.
- **Magic-heavy comparison.** Replacing each Ranger with a second Mage preserved all **500 of 500** clears through Waves 1 and 2. The same Epic 65 roster cleared Wave 3 in **5 of 500** matched runs, averaging **18.6 turns and 4.8 fallen on clears**.

### The Crown Forgebinder gear check

- **Lane format.** Attendant lanes feed into a shared Boss fight. The first pair to clear joins the Boss fight at the start of the next turn.
- **Pressure.** The first pair faces the Forgebinder while the remaining attendants still boost the Boss’s Defense and Magic Defense. Slower attendant clears extend the time that pair must hold the Boss.
- **First-pass tuning.** The Forgebinder has **10,000 HP and 900 Attack**. Each attendant has **3,000 HP and 440 Attack**. The benchmark starts A+B, C+D, and E+F in separate attendant lanes. Each cleared pair joins the Boss fight on the next turn.
- **Gear check.** This is the second Siege gear check and the first wave intended to put the balanced Epic 65 baseline under meaningful casualty pressure. The roster should remain capable of clearing, with some adventurers falling across successful runs. Track casualties and the HP and MP that survivors carry forward after the 30% recovery. Exact clear and casualty targets remain open for tuning.
- **Mixed-gear benchmark.** Each adventurer used a Legendary 65 weapon and armor with an Epic 65 accessory. This roster cleared **500 of 500** matched runs without Wave 5 casualties and finished recovery with **84.2% MP**. The all-Epic roster also cleared every run, with a casualty in **20.6%** of clears.

### Iron Sovereign phase rules

- **Guard HP.** Use **1,150 HP per guard**, with one guard per paired lane in each phase.
- Apply the hit in full, then register any newly crossed thresholds. Resolve guard phases once each in descending threshold order, including when one hit crosses both. The next pending guard phase starts before the Boss can become targetable again. A lethal hit can carry through thresholds. Any triggered guard phases must still clear before awarding victory.
- While a guard phase is active, groups fight their assigned guards. Groups that clear their lane wait for the others. The shielded Sovereign uses its action opportunity to stun one random living adventurer anywhere in the raid for one action, with no damage. A defeated Sovereign takes no further actions.
- The draft starts enrage at the beginning of Boss Turn 9, before anyone acts. While the Sovereign lives, pulses hit every living adventurer, including those fighting guards or waiting. Healing received falls to 25% on the first pulse and zero on the next turn. Guard phases and waits do not reset the Boss turn count.
- **Raid wipe.** If the Sovereign encounter is still unresolved at the start of Boss Turn 12, the entire raid wipes before the enrage pulse or any actions. A clear must defeat the Sovereign and finish every triggered guard phase by the end of Turn 11.

### Encounter design priorities

Design encounters around combat pressures. Keep formation choice open. Frequent attacks on slots 1 and 2 can reward Shield Wall and two durable adventurers. Spearhead can handle the same pressure with a strong lead and sufficient healing. Assault can succeed by shortening the dangerous phase.

1. Use the existing sustained slot 1 pressure as the Spearhead reference.
2. Expand pressure on both front slots, including repeated attacks on slot 2, to test Shield Wall.
3. Refine timed objectives, dangerous adds, and damage checks where faster kills can improve survival.

## Expedition rules

- The Contract Board loads the Siege contract from `GET /api/v1/siege`. Use the same `POST /api/v1/expeditions` dispatch flow as quests and dungeon raids. Select one saved 24-adventurer Siege Group with six ordered parties of four and dispatch it once for the entire Siege. The server snapshots each party’s selected formation and slot order along with its members’ gear, stats, and skills. Resolve targeting, lane assignments, and reinforcement deterministically.
- Use a **12-hour base expedition time** as the first pacing target. Carry HP and MP across waves. After each cleared wave, restore **30% of max HP and 30% of max MP** to every surviving adventurer across all six parties, capped at each maximum. Fallen adventurers sit out the remaining waves and enter standard post-expedition recovery with applicable dispatch-time research.
- The combat journal records turn order, Initiative Skill activations, lane clears and transfers, boss thresholds and guard phases, deadline outcomes, enrage, and the cause of a wipe.

## Rewards

The 17 approved Iron Crown equipment definitions are **Legendary, Item Level 75**, and require an adventurer at **Level 60**. Their exact stats are defined in [the Siege equipment catalog](../../database/data/siege_equipment.json). These definitions enter the item catalog only. They have no loot tables, Workshop recipes, or Gear Sources entries.

The playable first pass awards the **Crown Fallen, Iron Earned** achievement and **The Iron Guild** title on victory. Equipment drops, Sigils, redemption, and wave payouts remain planned. The following acquisition methods are part of the Siege design proposal.

- At settlement, roll once independently for each cleared wave, whether the Siege ends in victory or defeat. A successful roll awards one Legendary from that wave’s pool. Uncleared waves grant no roll.
- On a Siege victory, use the **25% Legendary drop chance** from Hard Dungeon Raids for each cleared wave, including the final Boss. On a Siege defeat, each cleared wave rolls at a reduced chance. The defeat rate is open.
- Each cleared wave also awards gold or raid materials once per expedition. Award these at settlement even after a later defeat.
- The final Boss weapon pool has eight variants, two per class. If its Legendary roll succeeds, each class has an equal chance. The split between its two weapon variants is open.
- Start with **one Iron Crown Sigil per full clear** and **four sigils for a chosen piece**. Sigils can buy any listed piece, including either weapon variant.

Wave 2 and Wave 3 roll equally between their two class accessories when an accessory drops.

| Wave | Equipment pool |
| --- | --- |
| 1 | Heart of the Iron Crown |
| 2 | Gatekeeper’s Signet or Forgebinder’s Focus |
| 3 | Last Watch Brooch or Twin Regents’ Reliquary |
| 4 | Sovereign’s Bulwark |
| 5 | Forgebinder’s Vestments |
| 6 | Mantle of the Silent Bastion |
| 7 | Mail of the Unbroken Oath |
| Final Boss | One of the eight class weapon variants on a successful Legendary roll |

### Iron Crown Legendary equipment

| Slot | Equipment | Type | Eligible class |
| --- | --- | --- | --- |
| Weapon | Crowncleaver | Sword | Warrior |
| Weapon | Crownbreaker | Warhammer | Warrior |
| Weapon | Oath of the Last Watch | Bow | Ranger |
| Weapon | Ironwatch | Crossbow | Ranger |
| Weapon | Scepter of the Hollow Throne | Staff | Mage |
| Weapon | Cinderpoint | Wand | Mage |
| Weapon | Mercy of the Fallen Crown | Mace | Cleric |
| Weapon | Iron Benediction | Scepter | Cleric |
| Armor | Sovereign’s Bulwark | Heavy Plate | Warrior |
| Armor | Mantle of the Silent Bastion | Leather | Ranger |
| Armor | Forgebinder’s Vestments | Cloth | Mage |
| Armor | Mail of the Unbroken Oath | Mail | Cleric |
| Accessory | Heart of the Iron Crown | Pendant | All classes |
| Accessory | Gatekeeper’s Signet | Signet | Warrior |
| Accessory | Forgebinder’s Focus | Focus | Mage |
| Accessory | Last Watch Brooch | Brooch | Ranger |
| Accessory | Twin Regents’ Reliquary | Reliquary | Cleric |

## Balancing and open decisions

- Run at least 100 fixed seeds per lineup. Target **80% or better** full clears for a well-equipped balanced roster using formations matched to its assignments. Check that a raid with one undergeared group shows a recognizable lane failure and that extra healers cannot reliably carry a low-damage lineup through the final enrage.
- Compare formation assignments on the same seeds. Track clears, successful formation choices by party composition, slot-specific survival, per-wave deaths, MP remaining after each wave’s recovery, and boss phase timing. Use these results to revise the CP recommendations and choose final timing and reward values.
