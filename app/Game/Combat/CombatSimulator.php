<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;
use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;
use InvalidArgumentException;

final class CombatSimulator
{
    public const REPLAY_VERSION = 12;

    public const MARKED_STRIKE_VERSION = 13;

    public const SIEGE_VERSION = 14;

    private const ROUND_LIMIT = 20;

    public static function modelName(int $version): string
    {
        // Saved journals still report the model that produced their events.
        return in_array($version, [8, 9, 10, 11, self::REPLAY_VERSION, self::MARKED_STRIKE_VERSION, self::SIEGE_VERSION], true)
            ? 'turn-based' : 'timeline';
    }

    /**
     * @param  list<Combatant>  $allies  In party slot order.
     * @param  list<Combatant>  $enemies  In quest formation order.
     */
    public function simulate(array $allies, array $enemies, string $seed, ?CombatReplay $replay = null, bool $prioritizedTargeting = true): CombatResult
    {
        if (strlen($seed) !== 32 || $allies === [] || count($allies) > PartyKind::Quest->capacity() || $enemies === []) {
            throw new InvalidArgumentException('Combat needs a 32-byte seed, one to four allies, and an enemy formation.');
        }

        if (array_any($allies, fn (Combatant $ally): bool => $ally->class === null)
            || array_any($enemies, fn (Combatant $enemy): bool => $enemy->class !== null)) {
            throw new InvalidArgumentException('Each ally requires a class and each enemy uses the quest formation rules.');
        }

        $allies = $this->formation($allies, true);
        $enemies = $this->formation($enemies, false);

        return $this->simulateTurnBased($allies, $enemies, $seed, new OpeningSkills, replay: $replay, prioritizedTargeting: $prioritizedTargeting);
    }

    public function simulateSiege(array $allies, array $waves, string $seed, ?CombatReplay $replay = null, bool $prioritizedTargeting = true): CombatResult
    {
        if (count($allies) !== SiegeCatalog::SIZE || array_map('count', $waves) !== [18, 6, 1, 3, 4, 6, 2, 4] || strlen($seed) !== 32) {
            throw new InvalidArgumentException('A Siege needs six parties of four, eight configured areas, and a 32-byte seed.');
        }

        $fighters = $this->formation($allies, true);
        $events = $clearedWaves = [];
        foreach ($waves as $index => $enemies) {
            $wave = $index + 1;
            foreach ($fighters as $fighter) {
                $fighter->resetForWave();
            }
            $events[] = ['kind' => 'wave', 'wave' => $wave, 'text' => SiegeCatalog::WAVE_NAMES[$index].' begins.'];
            $battle = new SiegeBattle($wave, $fighters, $this->formation($enemies, false));
            $result = $this->simulateSiegeArea($battle, hash_hmac('sha256', "siege:$wave", $seed, true), $replay, $prioritizedTargeting);
            array_push($events, ...$result->events);
            if ($result->outcome === CombatResult::DEFEAT) {
                return new CombatResult(CombatResult::DEFEAT, $events, $clearedWaves);
            }

            $clearedWaves[] = $wave;
            foreach ($this->living($fighters) as $fighter) {
                $maxHp = $fighter->combatant->maxHp;
                $maxMp = $fighter->combatant->profile['max_mp'] ?? 0;
                $fighter->hp = min($maxHp, $fighter->hp + intdiv($maxHp * SiegeCatalog::WAVE_RECOVERY_PERCENT, 100));
                $fighter->mp = min($maxMp, $fighter->mp + intdiv($maxMp * SiegeCatalog::WAVE_RECOVERY_PERCENT, 100));
            }
            $recovery = ['kind' => 'stage', 'wave' => $wave, 'text' => 'Area cleared. Survivors recover '.SiegeCatalog::WAVE_RECOVERY_PERCENT.'% of their maximum HP and MP.'];
            $events[] = $recovery;
            $replay?->recordEffects($result->events[array_key_last($result->events)]['round'] ?? 0, [$recovery]);
        }

        return new CombatResult(CombatResult::VICTORY, $events, $clearedWaves);
    }

    private function simulateSiegeArea(SiegeBattle $battle, string $seed, ?CombatReplay $replay, bool $prioritizedTargeting): CombatResult
    {
        $fighters = [...$battle->allies, ...$battle->enemies];
        usort($fighters, static fn (Fighter $a, Fighter $b): int => ($b->combatant->speed <=> $a->combatant->speed)
            ?: ($b->ally <=> $a->ally) ?: ($a->slot <=> $b->slot));
        $events = [];
        $attackIndexes = array_fill(0, 6, 0);
        $lanes = $battle->replayLanes();
        $replay?->startWave($battle->wave, $fighters, true, $battle->wave === 8 ? SiegeBattle::SOVEREIGN_ENRAGE : null, $lanes);

        for ($turn = 1; $turn <= self::ROUND_LIMIT; $turn++) {
            $adventurerTargeting = $prioritizedTargeting ? new AdventurerTargeting : null;
            if (($deadline = $battle->deadline($turn)) !== null) {
                $effects = [['kind' => 'stage', 'round' => $turn, 'wave' => $battle->wave, 'text' => $deadline]];
                foreach ($this->living($battle->allies) as $fighter) {
                    $fighter->hp = 0;
                    $effects[] = $this->event('defeat', null, $turn, $battle->enemies[0], $fighter, 0) + ['wave' => $battle->wave];
                }
                $replay?->startTurn($turn, []);
                $replay?->recordEffects($turn, $effects);

                return new CombatResult(CombatResult::DEFEAT, [...$events, ...$effects]);
            }

            $effects = $battle->startTurn($turn, $this->event(...));
            $updatedLanes = $battle->replayLanes();
            if ($lanes !== $updatedLanes) {
                $replay?->moveLanes($turn, $updatedLanes);
                $lanes = $updatedLanes;
            }
            array_push($events, ...$this->siegeEvents($battle, $effects));
            $queue = array_values(array_filter($fighters, $battle->canAct(...)));
            if ($queue === []) {
                $replay?->recordEffects($turn, $effects);

                return new CombatResult(CombatResult::DEFEAT, $events);
            }
            usort($queue, static fn (Fighter $a, Fighter $b): int => $a->nextTick <=> $b->nextTick);
            foreach ($queue as $fighter) {
                $fighter->delayed = false;
                $fighter->pendingDelay = 0;
            }
            $replay?->startTurn($turn, $queue);
            $replay?->recordEffects($turn, $effects);

            foreach ($queue as $actor) {
                if (! $battle->canAct($actor)) {
                    continue;
                }
                $actor->nextTick += $actor->initiativeInterval;
                $actor->actions++;
                $lane = $battle->lane($actor);
                $opening = $battle->opening($actor);
                $laneSeed = hash_hmac('sha256', "lane:$lane", $seed, true);
                if ($actor->stunned) {
                    $actor->stunned = false;
                    $action = [$this->event('stun_skip', null, $turn, $actor, $actor, $actor->hp)];
                } elseif ($actor->ally && ($activation = $opening->activate($actor, $turn, $battle->wave)) !== null) {
                    $action = [$activation];
                } else {
                    $battle->updateDefense();
                    $action = $battle->specialAction($actor, $turn, $laneSeed, $attackIndexes[$lane], $this->strikeV2(...), $this->event(...))
                        ?? $this->standardAction($actor, $battle->livingInLane($lane, $actor->ally),
                            $battle->livingInLane($lane, ! $actor->ally), null, $opening,
                            $laneSeed, $attackIndexes[$lane], $turn, $battle->wave, replay: $replay !== null,
                            adventurerTargeting: $adventurerTargeting, lane: $lane);
                }
                $after = $battle->afterAction($turn, $action);
                if ($action !== [] || ! $prioritizedTargeting || ! $actor->ally) {
                    $replay?->action($actor, $turn, $action);
                }
                if ($after !== []) {
                    $replay?->recordEffects($turn, $after);
                }
                array_push($events, ...$this->siegeEvents($battle, [...$action, ...$after], $lane));
                if ($battle->cleared() || $this->living($battle->allies) === []) {
                    return new CombatResult($battle->cleared() ? CombatResult::VICTORY : CombatResult::DEFEAT, $events);
                }
            }

            $effects = $battle->finishTurn($turn, $this->event(...));
            $replay?->recordEffects($turn, $effects);
            array_push($events, ...$this->siegeEvents($battle, $effects));
            if ($this->living($battle->allies) === []) {
                return new CombatResult(CombatResult::DEFEAT, $events);
            }
        }

        $events[] = ['kind' => 'stage', 'wave' => $battle->wave, 'round' => self::ROUND_LIMIT, 'text' => 'The Siege force could not clear the area before the combat limit.'];

        return new CombatResult(CombatResult::DEFEAT, $events);
    }

    private function siegeEvents(SiegeBattle $battle, array $events, ?int $lane = null): array
    {
        return array_map(static fn (array $event): array => $event + [
            'wave' => $battle->wave, ...($lane === null ? [] : ['lane' => $lane]),
        ], $events);
    }

    public function simulateLanes(array $allies, array $waves, string $seed, array $layout, bool $swapped = false, ?CombatReplay $replay = null, ?int $markedStrikeDamage = null, bool $prioritizedTargeting = true): CombatResult
    {
        if (count($allies) !== PartyKind::Raid->capacity() || array_map('count', $waves) !== [4, 4, 1] || strlen($seed) !== 32) {
            throw new InvalidArgumentException('A lane raid requires two parties of four and three configured waves.');
        }

        $fighters = $this->formation($allies, true);
        $parties = array_chunk($fighters, PartyKind::SLOTS_PER_PARTY);
        $objective = $layout['objective'];
        $namespace = $layout['seed_namespace'];
        $events = [];
        $objectiveMet = true;
        foreach ($waves as $index => $wave) {
            $number = $index + 1;
            $priority = $swapped ? [...$parties[1], ...$parties[0]] : $fighters;
            $opening = new OpeningSkills;
            $title = $layout['waves'][$index] ?? $wave[0]->name;
            $events[] = ['kind' => 'wave', 'text' => "Wave $number: $title."];
            foreach ($fighters as $fighter) {
                $fighter->nextTick = 0;
                $fighter->effects = [];
            }
            if ($index < 2) {
                $seeds = array_map(static fn (int $lane): string => hash_hmac('sha256', "$namespace:$number:$lane", $seed, true), [0, 1]);
                $result = $this->simulateTurnBased($fighters, $this->formation($wave, false), $seed,
                    opening: $opening, wave: $number, laneSeeds: $seeds, replay: $replay, prioritizedTargeting: $prioritizedTargeting);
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
            $result = $this->simulateTurnBased($fighters, $this->formation([$boss], false), hash_hmac('sha256', "$namespace:boss", $seed, true),
                splitBoss: true, opening: $opening, wave: $number, targetingOrder: $priority, replay: $replay, markedStrikeDamage: $markedStrikeDamage,
                prioritizedTargeting: $prioritizedTargeting);
            array_push($events, ...$result->events);

            return new CombatResult($result->outcome, $events);
        }

        throw new InvalidArgumentException('Missing raid boss wave.');
    }

    private function simulateTurnBased(array $allies, array $enemies, string $seed, OpeningSkills $opening, bool $splitBoss = false, int $wave = 1, ?array $laneSeeds = null, ?array $targetingOrder = null, ?CombatReplay $replay = null, ?int $markedStrikeDamage = null, bool $prioritizedTargeting = true): CombatResult
    {
        $fighters = array_merge($allies, $enemies);
        usort($fighters, static fn (Fighter $a, Fighter $b): int => ($b->combatant->speed <=> $a->combatant->speed)
            ?: ($b->ally <=> $a->ally)
            ?: ($a->slot <=> $b->slot));

        $attackIndexes = [0, 0];
        $laneOf = static fn (Fighter $fighter): int => intdiv($fighter->slot - 1, $fighter->ally ? PartyKind::SLOTS_PER_PARTY : 2);
        $parties = $laneSeeds === null ? [$allies] : array_chunk($allies, PartyKind::SLOTS_PER_PARTY);
        $crews = $laneSeeds === null ? [$enemies] : array_chunk($enemies, 2);
        $laneOpenings = $laneSeeds !== null
            ? [new OpeningSkills(0), new OpeningSkills(1)]
            : [];
        $events = [];
        $boss = count($enemies) === 1 ? $enemies[0] : null;
        if ($splitBoss && $boss !== null) {
            $boss->boss = true;
        }
        $enrageRound = $boss?->combatant->profile['enrage_round'] ?? null;
        $replay?->startWave($wave, $fighters, $laneSeeds !== null, $enrageRound);
        $lastRound = 0;
        $roundQueue = [];
        $adventurerTargeting = null;
        $marked = null;
        while (true) {
            $activeLanes = $laneSeeds === null ? [true] : [
                $this->living($parties[0]) !== [] && $this->living($crews[0]) !== [],
                $this->living($parties[1]) !== [] && $this->living($crews[1]) !== [],
            ];
            if (! in_array(true, $activeLanes, true)) {
                return new CombatResult($this->living($enemies) === [] ? CombatResult::VICTORY : CombatResult::DEFEAT, $events);
            }
            if ($roundQueue === []) {
                if ($markedStrikeDamage !== null && $boss !== null && $lastRound > 0) {
                    if ($marked !== null) {
                        $impact = $marked->isAlive()
                            ? $this->strikeV2($boss, $marked, $lastRound, hash_hmac('sha256', 'marked-strike', $seed, true), $lastRound * 10 + $marked->slot,
                                ['code' => 'marked_strike', 'effect' => $markedStrikeDamage], $opening)
                            : [$this->event('mark_expired', null, $lastRound, $boss, $marked, 0)];
                        array_push($impact, ...$opening->refresh($lastRound, $wave));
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
                $adventurerTargeting = $prioritizedTargeting ? new AdventurerTargeting : null;
                $replay?->startTurn($round, $roundQueue);
            } else {
                $round = $lastRound;
            }
            $actor = array_shift($roundQueue);
            if (! $actor->isAlive() || ($laneSeeds !== null && ! $activeLanes[$laneOf($actor)])) {
                continue;
            }
            if ($round !== $lastRound && $enrageRound !== null && $round >= $enrageRound) {
                $pressureStart = count($events);
                if ($lastRound < $enrageRound) {
                    $events[] = $this->event('enrage', null, $round, $boss, $boss, $boss->hp);
                }
                $pressure = CombatRules::enragePulsePercent($boss->combatant->profile, $round - $enrageRound);
                $initialHealing = $boss->combatant->profile['enrage_initial_healing'] ?? 75;
                $healingReceived = max(0, $initialHealing - 25 * ($round - $enrageRound));
                foreach ($this->living($allies) as $target) {
                    $target->healingReceivedPercent = $healingReceived;
                    $before = $target->hp;
                    $target->damage(intdiv($target->combatant->maxHp * $pressure + 99, 100), $opening->amount(AdventurerClass::Cleric));
                    $events[] = [
                        ...$this->event('enrage_pulse', null, $round, $boss, $target, $before),
                        'targeting_strategy' => 'FIXED', 'targeting_reason' => 'raid_wide',
                    ];
                    if (! $target->isAlive()) {
                        $events[] = $this->event('defeat', null, $round, $boss, $target, 0);
                    }
                }
                array_push($events, ...$opening->refresh($round, $wave));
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
            $actor->nextTick += $actor->initiativeInterval;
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
            if ($actor->ally && ($activation = $actionOpening->activate($actor, $round, $wave)) !== null) {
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
            $supportAllies = $splitBoss && $actor->ally && in_array($class, [AdventurerClass::Warrior, AdventurerClass::Cleric], true)
                ? $this->living($targetingOrder ?? $allies) : null;
            $attackEvents = $this->standardAction($actor, $friends, $opponents, $supportAllies, $actionOpening,
                $actionSeed, $attackIndex, $round, $wave, $splitBoss, $targetingOrder, $replay !== null, $adventurerTargeting, $lane);
            $affectedLane = $lane;
            if (! $actor->ally && $laneSeeds !== null && isset($attackEvents[0]['targeting_strategy'])) {
                $affectedLane = intdiv($attackEvents[0]['target_slot'] - 1, PartyKind::SLOTS_PER_PARTY);
            }
            array_push($events, ...$attackEvents);

            array_push($events, ...$actionOpening->refresh($round, $wave));
            if ($attackEvents !== [] || ! $prioritizedTargeting || ! $actor->ally) {
                $replay?->action($actor, $round, array_slice($events, $actionStart));
            } else {
                $replay?->recordEffects($round, array_slice($events, $actionStart));
            }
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

    private function standardAction(Fighter $actor, array $friends, array $opponents, ?array $supportAllies, OpeningSkills $actionOpening,
        string $actionSeed, int &$attackIndex, int $round, int $wave, bool $splitBoss = false, ?array $targetingOrder = null, bool $replay = false,
        ?AdventurerTargeting $adventurerTargeting = null, int $lane = 0): array
    {
        $events = [];
        $class = $actor->combatant->class;
        $prioritized = $adventurerTargeting !== null && $actor->ally;
        if ($prioritized) {
            $opponents = $adventurerTargeting->order($opponents, $lane);
        }
        $choice = SkillStrategy::choose($actor, $friends, $opponents, $supportAllies, $actionOpening, $prioritized);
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
            $journalTarget = $splitBoss && $skill['code'] === 'stand_together' ? $targets[1] : $targets[0];
            $events[] = [
                ...$this->event('skill', $skill['name'], $round, $actor, $journalTarget, $journalTarget->hp),
                'mp_spent' => $skill['mp_cost'],
                ...(! $replay ? [] : ['skill_code' => $skill['code']]),
                ...array_intersect_key($skill, ['scaling' => true, 'mp_saved' => true]),
                ...($skill['code'] === 'sanctuary' && ($actor->combatant->profile['skill_rework'] ?? false)
                    ? ['barrier_amount' => max(1, intdiv($actor->combatant->profile['healing'] * $skill['effect'], 100))] : []),
                ...($splitBoss && in_array($skill['code'], ['sanctuary', 'stand_together'], true) ? ['support_target' => true] : []),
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
            if (! $actor->ally) {
                $targeting = EnemyTargeting::resolve($actor, $targetingOrder ?? $opponents, $opponents,
                    $actionSeed, $attackIndex, $round, $actionOpening, $splitBoss);
                $target = $targeting['target'];
                unset($targeting['target']);
            } else {
                $target = $prioritized ? (AdventurerTargeting::eligible($actor, $opponents)[0] ?? null) : $this->attackTarget($class, $opponents);
            }
            if ($target !== null) {
                array_push($events, ...$this->strikeV2($actor, $target, $round, $actionSeed, $attackIndex++, opening: $actionOpening, targeting: $targeting));
            }
        }
        if ($prioritized) {
            $adventurerTargeting->record($lane, $events);
        }

        return $events;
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
            $requested = max(1, intdiv($target->initiativeInterval * $skill['secondary'], 100));
            $applied = min($requested, $reworked ? $target->delayCapacity() : ($target->delayed ? 0 : $requested));
            $target->nextTick += $applied;
            $target->delayed = $target->delayed || $applied > 0;
            $target->pendingDelay += $applied;
            if ($reworked) {
                $events[] = [
                    ...$this->event('action_delay', null, $round, $actor, $target, $target->hp),
                    'delay_ticks' => $applied,
                    'delay_capped' => $applied < $requested,
                    'delay_next_round' => true,
                ];
            }
        }

        return $events;
    }

    private function healV2(Fighter $actor, Fighter $target, int $amount, int $round): array
    {
        $before = $target->hp;
        $maxHp = $target->combatant->maxHp;
        $target->hp += CombatRules::restoredHp($actor, $target, $amount);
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
        $attack = CombatRules::attack($actor, $target, $seed, $index, $skill, $opening);
        ['damage' => $damage, 'move' => $move, 'critical' => $critical, 'blockedDamage' => $blockedDamage] = $attack;
        $incomingPercent = ($skill['damage_type'] ?? $actor->combatant->profile['damage_type'] ?? 'physical') === 'magic'
            ? $target->incomingMagicPercent : $target->incomingPhysicalPercent;
        if ($damage > 0 && $incomingPercent !== 100) {
            $damage = max(1, intdiv($damage * $incomingPercent, 100));
        }
        $target->damage($damage, $target->ally ? ($opening?->amount(AdventurerClass::Cleric) ?? 0) : 0);
        $kind = ($attack['immune'] ?? false) ? 'immune' : ($damage === 0 ? 'miss' : ($critical ? 'critical' : 'attack'));
        $events = [];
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
