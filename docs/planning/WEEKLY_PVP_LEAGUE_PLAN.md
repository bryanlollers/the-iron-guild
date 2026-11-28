# Weekly PvP League

**Status: Planning only. Implementation requires approval.**

The league is a weekly asynchronous competition for endgame Guildmasters. Players scout opposing defenses, build three offensive parties, choose formations and lane assignments, and decide how many attempts to spend on each opponent.

## Requirements from the initial concept

### Registration and weekly schedule

Guildmasters manually enter each weekly league and pay a gold fee scaled by league rank. Eligible adventurers are level 60. The defense consists of twelve distinct adventurers in three four-member parties, with one party and one independently chosen formation per lane.

| Phase | Duration | Activity |
| --- | --- | --- |
| Application | 2 days | Register, pay the entry fee, and set or edit the defense. |
| Actual League | 3 days | Scout the locked defenses, prepare offensive parties, and attack. |
| Finish | 2 days | Attacks close. Finalize standings, distribute rewards, apply rank changes, and prepare for the next league. |

Matchmaking begins after applications close. A bracket has ten eligible Guildmasters, including the player, and all nine opponents remain fixed for the league. Cancel an incomplete bracket and refund entry fees. Matchmaking criteria beyond rank and how to handle rank populations and leftover applicants are open.

The original concept also describes ten rounds. How those rounds relate to nine opponents and the ability to choose whom to attack remains undecided.

### Attacks and scouting

The registered defense represents its owner while offline and is locked during competition. Opponents may inspect its classes, party composition, lanes, and formations. Other combat details stay private unless their disclosure is explicitly approved.

An offensive setup is separate from the defense and can change between attempts. Assign three parties of four distinct level-60 adventurers to the three lanes, with ordered slots and a formation per party. A defending adventurer can also attack. An adventurer can occupy only one slot per offensive setup.

Each attempt pairs the offensive and defensive parties by lane. The initial design calls for three independent four-versus-four battles. Each Guildmaster can attack each opponent up to three times, for at most 27 attempts per league. Only the highest-scoring attempt against each opponent contributes to the final score. Players may leave attempts unused.

### League formation system

Shield Wall, Spearhead, and Assault are available in the league with their existing bonuses and mechanics. A distinct set of league-exclusive formations is planned for both League Defense and Offense. Each lane selects its formation independently, and a setup can mix existing and league-exclusive formations across lanes. League-exclusive formations are limited to league play. Quests, raids, Siege, and other non-league activities keep their existing formations and rules.

Players may change defensive formations until applications close. The defense stays locked through competition, and opponents can scout its formation in each lane. Offensive formations can change before each attempt.

Formations should support diverse party compositions, meaningful tactical advantages and trade-offs, counters informed by scouting, and distinct defensive and offensive strategies. Existing formations should remain viable in league play. League formations must preserve PvE balance and avoid a single best choice across all matchups.

The number and names of league-exclusive formations, slot-specific bonuses, possible party-wide bonuses, penalties, class skill and passive interactions, effectiveness against different compositions, and any league unlock requirements remain open.

### Scoring, standings, and rank movement

Star scoring remains open. Evaluate opposing parties defeated, offensive parties lost, and the result across all three lanes. Decisions are needed on maximum stars, per-lane values, loss penalties, draws and stalemates, perfect victories, individual survival, and whether successful defense should affect standings.

Rank Guildmasters first by the sum of their best scores against each opponent, then by total unused attempts. Further tie-breakers are undecided. The unused-attempt rule rewards efficient first clears, but a high roll on an early attempt could also preserve attempts and decide a close bracket. Review that interaction alongside the replay and RNG policies.

| Placement | Rank change |
| --- | --- |
| 1st–3rd | Promote if a higher rank exists. |
| 4th–7th | Stay at the current rank. |
| 8th–10th | Relegate if a lower rank exists. |

Rank names, rank count, entry fee amounts and scaling, and reward contents remain open.

## Proposed snapshots and project dependencies

### Defense and attack records

Consider freezing an immutable defense snapshot when applications close. Capture attributes and effective combat stats, equipment, active and passive skills, composition, slot order, lanes, and formations. Decide which research and other modifiers are included, and when the defense becomes ineligible if its owner changes the live roster before the cutoff.

The [expedition lifecycle](../developer/ARCHITECTURE.md#expedition-lifecycle-and-recovery) provides a precedent for immutable inputs, seeded combat, safe retries, and atomic settlement. If adopted for the league, capture an offensive snapshot and record the defense revision and combat rules at attack acceptance. Decide which attack state survives a disconnect or delayed resolution, and whether a failed attempt can be resumed without charging a second attempt. Finalization should tolerate retries without double refunds, payouts, or rank changes. Define how simultaneous cutoff actions and in-flight attacks are resolved before designing storage or scheduling.

### Party and progression systems

Reuse the concepts of ordered parties and formation per party. Existing regular parties, raid groups, and Siege Groups provide examples of lineup ownership and per-party formation. In PvE, specialized formations depend on Formation Drills. That gate remains unchanged. Whether the league uses its own formation unlocks remains open.

Level 60 is currently reached at Guild Hall 30. Hall 30 is a progression dependency, and the league concept does not specify a separate Hall eligibility check. Equal adventurer levels can still leave large differences in equipment, traits, and research. Evaluate whether league rank alone can produce competitive brackets, especially with small populations or uneven endgame progression.

### Combat compatibility

The [turn-based combat engine](../../app/Game/Combat/CombatSimulator.php) provides a baseline for action order, skill use, and deterministic replay. Its current PvE behavior is asymmetric. Initiative Skills activate only on the ally side, enemy targeting is a separate path, exact opening ties favor allies, and the 20-turn cap yields defeat without a draw outcome. Reusing those defaults would give the attacker and defender different capabilities or outcomes.

Before implementation, define independent Initiative Skill ownership for both sides in each lane, targeting and Taunt rules for both sides, a neutral or deliberately approved tie rule, and symmetric action opportunities. Approve a league turn limit and rules for a lane draw, simultaneous defeat, timeout, and stalemate. Check whether healing, barriers, and stacked defensive compositions could make timeouts routine. The existing raid lane implementation provides a conceptual reference, while three independent four-versus-four battles require their own rules.

### Scouting, randomness, and replay

Define the public scouting fields separately from the full combat snapshot. Equipment, detailed stats, skills, research, and internal seeds should stay outside opponent-visible data unless expressly approved. Combat journals, downloads, and replays can reveal hidden stats or skill information through their payloads or visible events. Decide who may view them, when they become available, and what fields they may expose before offering them for league fights.

Decide whether each attempt rolls fresh RNG, shares a fixed seed per matchup, or uses another repeatable policy. The choice affects counter-building, whether players can fish for favorable outcomes, and how much the unused-attempt tie-breaker favors lucky early attacks. Preserve enough private provenance to reproduce disputed results and avoid rerolling after a disconnect or retry.

## Decisions before implementation

- Approve the star formula, a final standings tie-breaker, and all draw and timeout outcomes.
- Set rank count and names, entry fees, rewards, matchmaking criteria, and the treatment of sparse ranks, incomplete brackets, and inactive competitors.
- Define the weekly reset day and timezone, how the ten proposed rounds work, when attacks lock, and what happens to unsettled attempts at cutoff.
- Approve defense and offense snapshot contents, PvP skill and targeting symmetry, league-exclusive formation design and unlocks, and whether league registration or attacks affect PvE adventurer availability.
- Define attack acceptance and durable retry rules, refunds and payout idempotence, scouting and replay disclosure, and competitive integrity controls for win trading, collusion, and alternate accounts.
- Review the impact of gear, research, class composition, and RNG before approving tuning or implementation.
