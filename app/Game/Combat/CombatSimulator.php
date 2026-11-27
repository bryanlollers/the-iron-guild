<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;
use InvalidArgumentException;

final class CombatSimulator
{
    public const VERSION = 1;

    public const RAID_SUPPORT_VERSION = 5;

    public const SHARED_ENCOUNTER_SUPPORT_VERSION = 6;

    public const SPLIT_ENCOUNTERS_VERSION = 7;

    public const ROUND_BASED_VERSION = 8;

    public const TURN_BASED_RAID_VERSION = 9;

    public const TURN_BASED_SPEED_VERSION = 10;

    public const INITIATIVE_ACTION_VERSION = 11;

    public const REPLAY_VERSION = 12;

    public const MARKED_STRIKE_VERSION = 13;

    private const ROUND_LIMIT = 20;

    public static function modelName(int $version): string
    {
        return in_array($version, [self::ROUND_BASED_VERSION, self::TURN_BASED_RAID_VERSION, self::TURN_BASED_SPEED_VERSION, self::INITIATIVE_ACTION_VERSION, self::REPLAY_VERSION, self::MARKED_STRIKE_VERSION], true)
            ? 'turn-based' : 'timeline';
    }

    /**
     * @param  list<Combatant>  $allies  In party slot order.
     * @param  list<Combatant>  $enemies  In quest formation order.
     */
    public function simulate(array $allies, array $enemies, string $seed, int $version = self::VERSION, ?CombatReplay $replay = null): CombatResult
    {
        if (strlen($seed) !== 32 || $allies === [] || count($allies) > 4 || $enemies === []) {
            throw new InvalidArgumentException('Combat needs a 32-byte seed, one to four allies, and an enemy formation.');
        }

        if (array_any($allies, fn (Combatant $ally): bool => $ally->class === null)
            || array_any($enemies, fn (Combatant $enemy): bool => $enemy->class !== null)) {
            throw new InvalidArgumentException('Each ally requires a class and each enemy uses the quest formation rules.');
        }

        $allies = $this->formation($allies, true);
        $enemies = $this->formation($enemies, false);
        if (in_array($version, [self::ROUND_BASED_VERSION, self::TURN_BASED_SPEED_VERSION, self::INITIATIVE_ACTION_VERSION, self::REPLAY_VERSION, self::MARKED_STRIKE_VERSION], true)) {
            return $this->simulateV2($allies, $enemies, $seed, opening: new OpeningSkills($allies, spendsAction: $version >= self::INITIATIVE_ACTION_VERSION),
                targetingOrder: $allies, roundBased: true, diminishingSpeed: $version >= self::TURN_BASED_SPEED_VERSION, replay: $replay);
        }
        if (in_array($version, [CombatRulesV2::VERSION, OpeningSkills::RULESET_VERSION, EnemyTargeting::RULESET_VERSION], true)) {
            $opening = $version >= OpeningSkills::RULESET_VERSION ? new OpeningSkills($allies) : null;

            return $this->simulateV2($allies, $enemies, $seed, opening: $opening,
                targetingOrder: $version === EnemyTargeting::RULESET_VERSION ? $allies : null);
        }
        $fighters = array_merge($allies, $enemies);
        $events = [];
        $attackIndex = 0;

        for ($round = 1; $round <= self::ROUND_LIMIT; $round++) {
            $turns = $this->living($fighters);
            usort($turns, static fn (Fighter $a, Fighter $b): int => ($b->combatant->speed <=> $a->combatant->speed)
                ?: ($b->ally <=> $a->ally)
                ?: ($a->slot <=> $b->slot));

            foreach ($turns as $actor) {
                if (! $actor->isAlive()) {
                    continue;
                }

                $friends = $this->living($actor->ally ? $allies : $enemies);
                $opponents = $this->living($actor->ally ? $enemies : $allies);
                $class = $actor->combatant->class;

                if ($class === AdventurerClass::Cleric && ($patient = $this->patient($friends)) !== null) {
                    $before = $patient->hp;
                    $patient->hp = min($patient->combatant->maxHp, $before + $actor->combatant->power);
                    $events[] = $this->event('heal', null, $round, $actor, $patient, $before);

                    continue;
                }

                $target = $this->attackTarget($class, $opponents);
                $armor = $target->combatant->armor;
                $move = match ($class) {
                    AdventurerClass::Ranger => 'shot',
                    AdventurerClass::Mage => 'spell',
                    default => 'strike',
                };
                $effectiveArmor = $class === AdventurerClass::Mage ? intdiv($armor, 2) : $armor;
                $damage = max(1, $actor->combatant->power - $effectiveArmor + $this->jitter($seed, $attackIndex++));
                $before = $target->hp;
                $target->hp = max(0, $before - $damage);
                $events[] = $this->event('attack', $move, $round, $actor, $target, $before);

                if (! $target->isAlive()) {
                    $events[] = $this->event('defeat', null, $round, $actor, $target, 0);

                    if (count($opponents) === 1) {
                        return new CombatResult($actor->ally ? CombatResult::VICTORY : CombatResult::DEFEAT, $events);
                    }
                }
            }
        }

        return new CombatResult(CombatResult::DEFEAT, $events);
    }

    public function simulateRaid(array $allies, array $waves, string $seed): CombatResult
    {
        if (strlen($seed) !== 32 || count($allies) !== 10 || count($waves) !== 3
            || array_any($waves, static fn (array $wave): bool => $wave === [])) {
            throw new InvalidArgumentException('A raid requires ten allies and three enemy waves.');
        }

        $allies = $this->formation($allies, true);
        $events = [];
        foreach ($waves as $index => $wave) {
            $number = $index + 1;
            $names = array_count_values(array_column($wave, 'name'));
            $opponents = array_map(
                static fn (string $name, int $count): string => $count === 1 ? $name : "$count \u{00D7} $name",
                array_keys($names), array_values($names),
            );
            $events[] = ['kind' => 'wave', 'text' => "Wave $number: ".implode(', ', $opponents).'.'];
            foreach ($allies as $ally) {
                $ally->nextTick = 0;
                $ally->effects = [];
            }
            $waveSeed = hash_hmac('sha256', 'raid-wave:'.$number, $seed, true);
            $result = $this->simulateV2($allies, $this->formation($wave, false), $waveSeed);
            array_push($events, ...$result->events);
            if ($result->outcome === CombatResult::DEFEAT) {
                return new CombatResult(CombatResult::DEFEAT, $events);
            }
        }

        return new CombatResult(CombatResult::VICTORY, $events);
    }

    public function simulateLanes(array $allies, array $waves, string $seed, array $layout, bool $openingSkills = false, bool $swapped = false, bool $configurableTargeting = false, bool $raidSupport = false, bool $supportAcrossLanes = false, bool $splitEncounters = false, bool $turnBased = false, bool $diminishingSpeed = false, bool $initiativeActions = false, ?CombatReplay $replay = null, ?int $markedStrikeDamage = null): CombatResult
    {
        if (count($allies) !== 8 || array_map('count', $waves) !== [4, 4, 1] || strlen($seed) !== 32) {
            throw new InvalidArgumentException('A lane raid requires two parties of four and three configured waves.');
        }

        $fighters = $this->formation($allies, true);
        $parties = array_chunk($fighters, 4);
        $objective = $layout['objective'];
        $namespace = $layout['seed_namespace'];
        $events = [];
        $objectiveMet = true;
        foreach ($waves as $index => $wave) {
            $number = $index + 1;
            $priority = $swapped ? [...$parties[1], ...$parties[0]] : $fighters;
            $opening = $openingSkills ? new OpeningSkills($priority, spendsAction: $initiativeActions) : null;
            $targetingOrder = $configurableTargeting ? $priority : null;
            $title = $layout['waves'][$index] ?? $wave[0]->name;
            $events[] = ['kind' => 'wave', 'text' => "Wave $number: $title."];
            foreach ($fighters as $fighter) {
                $fighter->nextTick = 0;
                $fighter->effects = [];
            }
            if ($index < 2) {
                if ($opening !== null) {
                    $seeds = array_map(static fn (int $lane): string => hash_hmac('sha256', "$namespace:$number:$lane", $seed, true), [0, 1]);
                    $result = $this->simulateV2($fighters, $this->formation($wave, false), $seed,
                        opening: $opening, wave: $number, laneSeeds: $seeds, targetingOrder: $targetingOrder, raidSupport: $supportAcrossLanes, splitEncounters: $splitEncounters, roundBased: $turnBased, diminishingSpeed: $diminishingSpeed, replay: $replay);
                    array_push($events, ...$result->events);
                    if ($index === 1 && $replay !== null) {
                        $objectiveDefeats = array_column(array_filter($result->events, static fn (array $event): bool => $event['kind'] === 'defeat'
                            && ! $event['target_ally'] && intdiv($event['target_slot'] - 1, 2) === $objective['lane']), 'round');
                        $clearedOn = count($objectiveDefeats) === 2 ? max($objectiveDefeats) : null;
                        $replay->objective($objective['lane'] + 1, $objective['deadline'], $clearedOn, $clearedOn !== null && $clearedOn <= $objective['deadline']);
                    }
                    if ($result->outcome === CombatResult::DEFEAT) {
                        return new CombatResult(CombatResult::DEFEAT, $events);
                    }
                    if ($index === 1) {
                        $lastDefeat = max(array_column(array_filter($result->events, static fn (array $event): bool => $event['kind'] === 'defeat' && ! $event['target_ally']
                            && intdiv($event['target_slot'] - 1, 2) === $objective['lane']), 'round'));
                        $objectiveMet = $lastDefeat <= $objective['deadline'];
                        $events[] = ['kind' => 'stage', 'text' => $objectiveMet ? $objective['success'] : $objective['failure']];
                    }

                    continue;
                }
                $bothCleared = true;
                foreach (array_chunk($wave, 2) as $lane => $enemies) {
                    $label = $layout['lanes'][$lane];
                    $events[] = ['kind' => 'stage', 'text' => "$label lane."];
                    $result = $this->simulateV2($parties[$lane], $this->formation($enemies, false), hash_hmac('sha256', "$namespace:$number:$lane", $seed, true), roundBased: $turnBased, diminishingSpeed: $diminishingSpeed);
                    array_push($events, ...$result->events);
                    if ($result->outcome === CombatResult::DEFEAT) {
                        $events[] = ['kind' => 'stage', 'text' => "The $label lane could not advance."];
                        $bothCleared = false;

                        continue;
                    }
                    if ($index === 1 && $lane === $objective['lane']) {
                        $objectiveMet = max(array_column($result->events, 'round')) <= $objective['deadline'];
                        $events[] = ['kind' => 'stage', 'text' => $objectiveMet ? $objective['success'] : $objective['failure']];
                    }
                }
                if (! $bothCleared) {
                    return new CombatResult(CombatResult::DEFEAT, $events);
                }

                continue;
            }

            $boss = $wave[0];
            if (! $objectiveMet) {
                $profile = $boss->profile;
                $amount = $objective['amount'];
                switch ($objective['penalty']) {
                    case 'enrage':
                        $profile['enrage_round'] = max(1, $profile['enrage_round'] - $amount);
                        break;
                    case 'attack':
                        $profile['attack'] = intdiv($profile['attack'] * (100 + $amount), 100);
                        break;
                    case 'ward':
                        $profile['defense'] = intdiv($profile['defense'] * (100 + $amount), 100);
                        $profile['magic_defense'] = intdiv($profile['magic_defense'] * (100 + $amount), 100);
                        break;
                }
                $boss = new Combatant($boss->name, $boss->maxHp, $profile['attack'], $profile['defense'], $boss->speed, $boss->class, $profile);
            }
            $result = $this->simulateV2($fighters, $this->formation([$boss], false), hash_hmac('sha256', "$namespace:boss", $seed, true),
                splitBoss: true, opening: $opening, wave: $number, targetingOrder: $targetingOrder, raidSupport: $raidSupport, roundBased: $turnBased, diminishingSpeed: $diminishingSpeed, replay: $replay, markedStrikeDamage: $markedStrikeDamage);
            array_push($events, ...$result->events);

            return new CombatResult($result->outcome, $events);
        }

        throw new InvalidArgumentException('Missing raid boss wave.');
    }

    private function simulateV2(array $allies, array $enemies, string $seed, bool $splitBoss = false, ?OpeningSkills $opening = null, int $wave = 1, ?array $laneSeeds = null, ?array $targetingOrder = null, bool $raidSupport = false, bool $splitEncounters = false, bool $roundBased = false, bool $diminishingSpeed = false, ?CombatReplay $replay = null, ?int $markedStrikeDamage = null): CombatResult
    {
        $fighters = array_merge($allies, $enemies);
        usort($fighters, static fn (Fighter $a, Fighter $b): int => ($b->combatant->speed <=> $a->combatant->speed)
            ?: ($b->ally <=> $a->ally)
            ?: ($a->slot <=> $b->slot));

        $intervals = [];
        foreach ($fighters as $fighter) {
            if ($roundBased) {
                $fighter->initiativeInterval = CombatRulesV2::initiativeInterval($fighter->combatant->speed, $diminishingSpeed);
                $intervals[spl_object_id($fighter)] = $fighter->initiativeInterval;

                continue;
            }
            $delay = CombatRulesV2::ticksBetweenActions($fighter->combatant);
            $minimumDelay = isset($fighter->combatant->profile['action_delay']) ? 80 : 65;
            if ($delay < $minimumDelay || $delay > 100) {
                throw new InvalidArgumentException('Invalid action delay in combat profile.');
            }
            $intervals[spl_object_id($fighter)] = $delay;
        }

        $attackIndexes = [0, 0];
        $laneOf = static fn (Fighter $fighter): int => intdiv($fighter->slot - 1, $fighter->ally ? 4 : 2);
        $parties = $laneSeeds === null ? [$allies] : array_chunk($allies, 4);
        $crews = $laneSeeds === null ? [$enemies] : array_chunk($enemies, 2);
        $laneOpenings = $splitEncounters && $opening !== null
            ? [new OpeningSkills($parties[0], 0, $opening->spendsAction), new OpeningSkills($parties[1], 1, $opening->spendsAction)]
            : [];
        $events = $laneOpenings === [] ? ($opening?->refresh(1, $wave) ?? [])
            : [...$laneOpenings[0]->refresh(1, $wave), ...$laneOpenings[1]->refresh(1, $wave)];
        $boss = count($enemies) === 1 ? $enemies[0] : null;
        if ($splitBoss && $boss !== null) {
            $boss->boss = true;
        }
        $enrageRound = $boss?->combatant->profile['enrage_round'] ?? null;
        $replay?->startWave($wave, $fighters, $laneSeeds !== null, $enrageRound);
        $lastRound = 0;
        $roundQueue = [];
        $marked = null;
        while (true) {
            $activeLanes = $laneSeeds === null ? [true] : [
                $this->living($parties[0]) !== [] && $this->living($crews[0]) !== [],
                $this->living($parties[1]) !== [] && $this->living($crews[1]) !== [],
            ];
            if (! in_array(true, $activeLanes, true)) {
                return new CombatResult($this->living($enemies) === [] ? CombatResult::VICTORY : CombatResult::DEFEAT, $events);
            }
            $actor = null;
            if ($roundBased) {
                if ($roundQueue === []) {
                    if ($markedStrikeDamage !== null && $boss !== null && $lastRound > 0) {
                        if ($marked !== null) {
                            $impact = $marked->isAlive()
                                ? $this->strikeV2($boss, $marked, $lastRound, hash_hmac('sha256', 'marked-strike', $seed, true), $lastRound * 10 + $marked->slot,
                                    ['code' => 'marked_strike', 'effect' => $markedStrikeDamage], $opening)
                                : [$this->event('mark_expired', null, $lastRound, $boss, $marked, 0)];
                            if ($opening !== null) {
                                array_push($impact, ...$opening->refresh($lastRound, $wave));
                            }
                            array_push($events, ...$impact);
                            $replay?->recordEffects($lastRound, $impact);
                            $marked = null;

                            if ($this->living($allies) === []) {
                                return new CombatResult(CombatResult::DEFEAT, $events);
                            }
                        }
                        if ($lastRound % 3 === 2 && $lastRound < self::ROUND_LIMIT
                            && ($enrageRound === null || $lastRound + 1 < $enrageRound)) {
                            $targets = $this->living($allies);
                            $roll = unpack('N', hash_hmac('sha256', "mark:$lastRound:".$targets[0]->slot, $seed, true))[1];
                            $marked = $targets[$roll % count($targets)];
                            $mark = [
                                ...$this->event('marked', null, $lastRound, $boss, $marked, $marked->hp),
                                'impact_turn' => $lastRound + 1,
                                'strike_multiplier' => $markedStrikeDamage,
                            ];
                            $events[] = $mark;
                            $replay?->recordEffects($lastRound, [$mark]);
                        }
                    }
                    if ($lastRound >= self::ROUND_LIMIT) {
                        return new CombatResult(CombatResult::DEFEAT, $events);
                    }
                    $roundQueue = array_values(array_filter($this->living($fighters),
                        static fn (Fighter $fighter): bool => $laneSeeds === null || $activeLanes[$laneOf($fighter)]));
                    usort($roundQueue, static fn (Fighter $a, Fighter $b): int => $a->nextTick <=> $b->nextTick);
                    foreach ($roundQueue as $fighter) {
                        $fighter->delayed = false;
                        $fighter->pendingDelay = 0;
                    }
                    $round = $lastRound + 1;
                    $replay?->startTurn($round, $roundQueue);
                } else {
                    $round = $lastRound;
                }
                $actor = array_shift($roundQueue);
                if (! $actor->isAlive() || ($laneSeeds !== null && ! $activeLanes[$laneOf($actor)])) {
                    continue;
                }
            } else {
                foreach ($fighters as $fighter) {
                    $canAct = $laneSeeds === null || $activeLanes[$laneOf($fighter)]
                        || ($raidSupport && $fighter->ally && (
                            $fighter->combatant->class === AdventurerClass::Cleric
                            || isset($fighter->combatant->profile['skills']['stand_together'])
                        ));
                    if ($fighter->isAlive() && $canAct
                        && ($actor === null || $fighter->nextTick < $actor->nextTick)) {
                        $actor = $fighter;
                    }
                }
                if ($actor === null || $actor->nextTick >= 100 * self::ROUND_LIMIT) {
                    return new CombatResult(CombatResult::DEFEAT, $events);
                }
                $round = 1 + intdiv($actor->nextTick, 100);
            }
            if ($round !== $lastRound && $enrageRound !== null && $round >= $enrageRound) {
                $pressureStart = count($events);
                if ($lastRound < $enrageRound) {
                    $events[] = $this->event('enrage', null, $round, $boss, $boss, $boss->hp);
                }
                $pressure = CombatRulesV2::enragePulsePercent($boss->combatant->profile, $round - $enrageRound);
                $initialHealing = $boss->combatant->profile['enrage_initial_healing'] ?? 75;
                $healingReceived = max(0, $initialHealing - 25 * ($round - $enrageRound));
                foreach ($this->living($allies) as $target) {
                    $target->healingReceivedPercent = $healingReceived;
                    $before = $target->hp;
                    $target->damage(intdiv($target->combatant->maxHp * $pressure + 99, 100), $opening?->amount(AdventurerClass::Cleric) ?? 0);
                    $events[] = [
                        ...$this->event('enrage_pulse', null, $round, $boss, $target, $before),
                        ...($targetingOrder !== null ? ['targeting_strategy' => 'FIXED', 'targeting_reason' => 'raid_wide'] : []),
                    ];
                    if (! $target->isAlive()) {
                        $events[] = $this->event('defeat', null, $round, $boss, $target, 0);
                    }
                }
                if ($opening !== null) {
                    array_push($events, ...$opening->refresh($round, $wave));
                }
                $replay?->recordEffects($round, array_slice($events, $pressureStart));
                if ($this->living($allies) === []) {
                    return new CombatResult(CombatResult::DEFEAT, $events);
                }
            }
            $lastRound = $round;
            if (! $actor->isAlive()) {
                continue;
            }
            $actionStart = count($events);
            $actor->nextTick += $intervals[spl_object_id($actor)];
            if (! $roundBased) {
                $actor->delayed = false;
                $actor->pendingDelay = 0;
            }
            $actor->actions++;
            if ($actor->stunned) {
                $actor->stunned = false;
                $events[] = $this->event('stun_skip', null, $round, $actor, $actor, $actor->hp);
                $replay?->action($actor, $round, array_slice($events, $actionStart));

                continue;
            }
            $class = $actor->combatant->class;
            $lane = $laneSeeds === null ? 0 : $laneOf($actor);
            $actionOpening = $laneOpenings[$lane] ?? $opening;
            if ($actor->ally && ($activation = $actionOpening?->activate($actor, $round, $wave)) !== null) {
                $events[] = $activation;
                $replay?->action($actor, $round, array_slice($events, $actionStart));

                continue;
            }
            $actionSeed = $laneSeeds[$lane] ?? $seed;
            $attackIndex = &$attackIndexes[$lane];
            $opponents = $this->living($actor->ally ? $crews[$lane] : $parties[$lane]);
            $friends = $this->living($actor->ally ? $parties[$lane] : $crews[$lane]);
            if ($splitBoss && $actor->ally) {
                $friends = array_values(array_filter($friends, static fn (Fighter $friend): bool => ($friend->slot <= 4) === ($actor->slot <= 4)));
            }
            $supportAllies = $raidSupport && $actor->ally && in_array($class, [AdventurerClass::Warrior, AdventurerClass::Cleric], true)
                ? $this->living($targetingOrder ?? $allies) : null;
            $choice = SkillStrategy::choose($actor, $friends, $opponents, $supportAllies, $actionOpening);
            $affectedLane = $lane;
            $cleric = ! $actor->ally && ($actor->combatant->profile['cleric_stun'] ?? false)
                ? array_find($opponents, static fn (Fighter $target): bool => $target->combatant->class === AdventurerClass::Cleric)
                : null;

            if ($cleric !== null) {
                $chance = $cleric->stunChance(30);
                $roll = unpack('N', hash_hmac('sha256', 'cleric-stun:'.$attackIndex++, $actionSeed, true))[1] % 10000;
                $applied = $roll < $chance;
                $cleric->stunned = $cleric->stunned || $applied;
                $events[] = [
                    ...$this->event('cleric_stun', null, $round, $actor, $cleric, $cleric->hp),
                    'wave' => $wave,
                    'stun_chance' => $chance,
                    'stun_applied' => $applied,
                ];
            } elseif ($choice !== null) {
                [$skill, $targets] = $choice;
                $journalTarget = $raidSupport && $skill['code'] === 'stand_together' ? $targets[1] : $targets[0];
                $events[] = [
                    ...$this->event('skill', $skill['name'], $round, $actor, $journalTarget, $journalTarget->hp),
                    'mp_spent' => $skill['mp_cost'],
                    ...($replay === null ? [] : ['skill_code' => $skill['code']]),
                    ...array_intersect_key($skill, ['scaling' => true, 'mp_saved' => true]),
                    ...($skill['code'] === 'sanctuary' && ($actor->combatant->profile['skill_rework'] ?? false)
                        ? ['barrier_amount' => max(1, intdiv($actor->combatant->profile['healing'] * $skill['effect'], 100))] : []),
                    ...($raidSupport && in_array($skill['code'], ['sanctuary', 'stand_together'], true) ? ['support_target' => true] : []),
                ];
                $restoredHp = false;
                foreach ($targets as $target) {
                    $before = $target->hp;
                    array_push($events, ...$this->performSkill($skill, $actor, $target, $round, $actionSeed, $attackIndex, $actionOpening));
                    $restoredHp = $restoredHp || $target->hp > $before;
                }
                $renewal = $actor->combatant->profile['skills']['divine_renewal'] ?? null;
                if ($restoredHp && $renewal !== null) {
                    $maxMp = $actor->combatant->profile['max_mp'];
                    $restoredMp = min($maxMp - $actor->mp, intdiv($maxMp * $renewal['effect'] + 99, 100));
                    $actor->mp += $restoredMp;
                    if ($restoredMp > 0) {
                        $events[] = [
                            ...$this->event('mp_restore', $renewal['name'], $round, $actor, $actor, $actor->hp),
                            'mp_restored' => $restoredMp,
                        ];
                    }
                }
            } elseif ($class === AdventurerClass::Cleric && ! isset($actor->combatant->profile['skills']['mend'])
                && $actor->actions >= $actor->nextHeal && ($patient = $this->patient($supportAllies ?? $friends)) !== null) {
                $actor->nextHeal = $actor->actions + 3;
                $events[] = $this->healV2($actor, $patient, $actor->combatant->profile['healing'], $round);
            } elseif ($opponents !== []) {
                $targeting = [];
                if (! $actor->ally && $targetingOrder !== null) {
                    $targeting = EnemyTargeting::resolve($actor, $splitEncounters ? $opponents : $targetingOrder, $opponents,
                        $actionSeed, $attackIndex, $round, $actionOpening, $splitBoss);
                    $target = $targeting['target'];
                    unset($targeting['target']);
                    if ($laneSeeds !== null) {
                        $affectedLane = $laneOf($target);
                    }
                } else {
                    $target = $actor->ally ? $this->attackTarget($class, $opponents)
                        : EnemyTargeting::choose($actor, $opponents, $actionSeed, $attackIndex, $round, $actionOpening, $splitBoss);
                }
                array_push($events, ...$this->strikeV2($actor, $target, $round, $actionSeed, $attackIndex++, opening: $actionOpening, targeting: $targeting));
            }

            if ($actionOpening !== null) {
                array_push($events, ...$actionOpening->refresh($round, $wave));
            }
            $replay?->action($actor, $round, array_slice($events, $actionStart));
            if ($this->living($actor->ally ? $crews[$affectedLane] : $parties[$affectedLane]) === []) {
                if ($laneSeeds === null) {
                    return new CombatResult($actor->ally ? CombatResult::VICTORY : CombatResult::DEFEAT, $events);
                }
                if ($activeLanes[$affectedLane]) {
                    $replay?->laneEnded($round, $affectedLane + 1, $actor->ally);
                    $events[] = ['kind' => 'stage', 'round' => $round, 'wave' => $wave, 'lane' => $affectedLane,
                        'text' => 'Lane '.($affectedLane + 1).($actor->ally ? ' clears.' : ' could not advance.')];
                }
            }
        }
    }

    private function performSkill(array $skill, Fighter $actor, Fighter $target, int $round, string $seed, int &$attackIndex, ?OpeningSkills $opening): array
    {
        $power = $skill['effect'];
        switch ($skill['code']) {
            case 'guard':
            case 'stand_together':
                $target->applyEffect('guard', $power, $actor, 2, $skill['code'] === 'guard' ? 2 : 1);

                return [];
            case 'sanctuary':
                $target->applyEffect('barrier', max(1, intdiv($actor->combatant->profile['healing'] * $power, 100)), $actor, 2);

                return [];
            case 'mend':
            case 'renewal':
                return [$this->healV2($actor, $target, max(1, intdiv($actor->combatant->profile['healing'] * $power, 100)), $round)];
        }

        $events = $this->strikeV2($actor, $target, $round, $seed, $attackIndex++, $skill, $opening);
        if (! $target->isAlive() || in_array($events[0]['kind'], ['miss', 'immune'], true)) {
            return $events;
        }
        if (in_array($skill['code'], ['break', 'shatter'], true)) {
            $target->applyEffect($skill['code'] === 'break' ? 'physical_defense' : 'magic_defense', $skill['secondary'], $target, 2);
        }
        $reworked = $actor->combatant->profile['skill_rework'] ?? false;
        if ($skill['code'] === 'earthshaker') {
            $chance = $target->stunChance($skill['secondary']);
            $roll = unpack('N', hash_hmac('sha256', 'earthshaker:'.($attackIndex - 1), $seed, true))[1] % 10000;
            $applied = $roll < $chance;
            if ($applied) {
                $target->stunned = true;
                if ($target->boss) {
                    $target->successfulStuns++;
                }
            }
            $events[] = [
                ...$this->event('stun', null, $round, $actor, $target, $target->hp),
                'stun_chance' => $chance,
                'stun_applied' => $applied,
                ...($target->boss ? ['boss_stuns' => $target->successfulStuns] : []),
            ];
        }
        if (in_array($skill['code'], ['pinning', 'frostbind'], true)) {
            $requested = max(1, intdiv($target->timingInterval() * $skill['secondary'], 100));
            $applied = min($requested, $reworked ? $target->delayCapacity() : ($target->delayed ? 0 : $requested));
            $target->nextTick += $applied;
            $target->delayed = $target->delayed || $applied > 0;
            $target->pendingDelay += $applied;
            if ($reworked) {
                $events[] = [
                    ...$this->event('action_delay', null, $round, $actor, $target, $target->hp),
                    'delay_ticks' => $applied,
                    'delay_capped' => $applied < $requested,
                    ...($target->initiativeInterval === null ? [] : ['delay_next_round' => true]),
                ];
            }
        }

        return $events;
    }

    private function healV2(Fighter $actor, Fighter $target, int $amount, int $round): array
    {
        $before = $target->hp;
        $maxHp = $target->combatant->maxHp;
        $target->hp += CombatRulesV2::restoredHp($actor, $target, $amount);
        $mercy = $actor->combatant->profile['skills']['mercy'] ?? null;
        if ($mercy && ! isset($actor->triggered['mercy']) && $before * 4 < $maxHp) {
            $maxMp = $actor->combatant->profile['max_mp'];
            $actor->mp = min($maxMp, $actor->mp + intdiv($maxMp * $mercy['effect'] + 99, 100));
            $actor->triggered['mercy'] = true;
        }

        return [
            ...$this->event('heal', null, $round, $actor, $target, $before),
            ...(($actor->combatant->profile['skill_rework'] ?? false) && isset($actor->combatant->profile['skills']['devotion'])
                ? ['healing_passive' => $actor->combatant->profile['skills']['devotion']['effect']] : []),
        ];
    }

    private function strikeV2(Fighter $actor, Fighter $target, int $round, string $seed, int $index, ?array $skill = null, ?OpeningSkills $opening = null, array $targeting = []): array
    {
        $before = $target->hp;
        $attack = CombatRulesV2::attack($actor, $target, $seed, $index, $skill, $opening);
        ['damage' => $damage, 'move' => $move, 'critical' => $critical, 'depleted' => $depleted, 'blockedDamage' => $blockedDamage] = $attack;
        $target->damage($damage, $target->ally ? ($opening?->amount(AdventurerClass::Cleric) ?? 0) : 0);
        $kind = ($attack['immune'] ?? false) ? 'immune' : ($damage === 0 ? 'miss' : ($critical ? 'critical' : 'attack'));
        $events = [];
        if ($depleted && ! $actor->spent) {
            $events[] = $this->event('exhausted', null, $round, $actor, $actor, $actor->hp);
            $actor->spent = true;
        }
        $events[] = [
            ...$this->event($kind, $move, $round, $actor, $target, $before),
            ...$targeting,
            ...array_intersect_key($attack, ['damage_passive' => true, 'passive_crit_damage' => true]),
            ...($blockedDamage > 0 ? ['blocked_damage' => $blockedDamage] : []),
        ];
        if (! $target->isAlive()) {
            $events[] = $this->event('defeat', null, $round, $actor, $target, 0);
        } else {
            $lastStand = $target->combatant->profile['skills']['last_stand'] ?? null;
            $cap = $target->combatant->maxHp;
            if ($lastStand && ! isset($target->triggered['last_stand']) && $before * 100 >= $cap * 30 && $target->hp * 100 < $cap * 30) {
                $target->triggered['last_stand'] = true;
                $target->applyEffect('barrier', max(1, intdiv($cap * $lastStand['effect'], 100)), $target, self::ROUND_LIMIT);
                $events[] = $this->event('skill', $lastStand['name'], $round, $target, $target, $target->hp);
            }
        }

        return $events;
    }

    /** @param list<Combatant> $combatants @return list<Fighter> */
    private function formation(array $combatants, bool $ally): array
    {
        $nameCounts = array_count_values(array_map(fn (Combatant $combatant): string => $combatant->name, $combatants));
        $formation = [];

        foreach ($combatants as $combatant) {
            $slot = count($formation) + 1;
            $label = $nameCounts[$combatant->name] > 1 ? $combatant->name.' (slot '.$slot.')' : $combatant->name;
            $formation[] = new Fighter($combatant, $slot, $ally, $label);
        }

        return $formation;
    }

    /** @param list<Fighter> $formation @return list<Fighter> */
    private function living(array $formation): array
    {
        return array_values(array_filter($formation, fn (Fighter $fighter): bool => $fighter->isAlive()));
    }

    /** @param list<Fighter> $allies */
    private function patient(array $allies): ?Fighter
    {
        $patient = null;

        // The formation is in slot order. Equal HP fractions keep the earlier slot.
        foreach ($allies as $ally) {
            if ($ally->hp > intdiv($ally->combatant->maxHp, 2)) {
                continue;
            }

            if ($patient === null || $ally->hp * $patient->combatant->maxHp < $patient->hp * $ally->combatant->maxHp) {
                $patient = $ally;
            }
        }

        return $patient;
    }

    /** @param non-empty-list<Fighter> $opponents */
    private function attackTarget(?AdventurerClass $class, array $opponents): Fighter
    {
        $target = $opponents[0];

        if ($class === AdventurerClass::Ranger) {
            foreach ($opponents as $opponent) {
                if ($opponent->hp < $target->hp) {
                    $target = $opponent;
                }
            }
        }

        return $target;
    }

    private function jitter(string $seed, int $attackIndex): int
    {
        $digest = hash('sha256', $seed.pack('N', $attackIndex), true);

        return (ord($digest[0]) % 3) - 1;
    }

    private function event(string $kind, ?string $move, int $round, Fighter $actor, Fighter $target, int $before): array
    {
        return [
            'kind' => $kind,
            'move' => $move,
            'round' => $round,
            'actor' => $actor->label,
            'target' => $target->label,
            'actor_ally' => $actor->ally,
            'target_ally' => $target->ally,
            'actor_slot' => $actor->slot,
            'target_slot' => $target->slot,
            'hp_before' => $before,
            'hp_after' => $target->hp,
            ...($kind === 'defeat' && $target->ally ? ['fallen_ally_slot' => $target->slot] : []),
        ];
    }
}
