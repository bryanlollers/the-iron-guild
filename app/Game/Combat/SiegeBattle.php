<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;
use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;

final class SiegeBattle
{
    public const SOVEREIGN_ENRAGE = SiegeCatalog::ENRAGE_TURN;

    public const SOVEREIGN_DEADLINE = SiegeCatalog::WIPE_TURN;

    /** @var array<int, int> */
    private array $partyLanes;

    /** @var array<int, int> */
    private array $enemyLanes;

    /** @var array<int, OpeningSkills> */
    private array $openings = [];

    private array $gatekeeperMarks = [];

    private int $nextGatekeeperParty = 0;

    private ?int $regentDeadline = null;

    private int $queuedGuardPhases = 0;

    private bool $guardPhase = false;

    private array $thresholds = [];

    public function __construct(public readonly int $wave, public readonly array $allies, public readonly array $enemies)
    {
        $this->partyLanes = match ($wave) {
            2, 6 => [0, 1, 2, 3, 4, 5],
            3 => [0, 0, 0, 0, 0, 0],
            7 => [0, 0, 0, 1, 1, 1],
            8 => [3, 3, 3, 3, 3, 3],
            default => [0, 0, 1, 1, 2, 2],
        };
        $this->enemyLanes = match ($wave) {
            1 => [...array_fill(0, 6, 0), ...array_fill(0, 6, 1), ...array_fill(0, 6, 2)],
            default => array_keys($enemies),
        };
        foreach ($this->enemyLanes as $lane) {
            $this->openings[$lane] ??= new OpeningSkills($wave === 3 || ($wave === 8 && $lane === 3) ? null : $lane);
        }
        if ($wave === 4) {
            $enemies[0]->incomingPhysicalPercent = 80;
            $enemies[1]->incomingMagicPercent = 80;
            $enemies[2]->incomingPhysicalPercent = $enemies[2]->incomingMagicPercent = 70;
        }
        if ($wave === 8) {
            foreach (array_slice($enemies, 0, 3) as $guard) {
                $guard->hp = 0;
            }
        }
    }

    public function lane(Fighter $fighter): int
    {
        return $fighter->ally ? $this->partyLanes[$this->party($fighter)] : $this->enemyLanes[$fighter->slot - 1];
    }

    public function opening(Fighter $fighter): OpeningSkills
    {
        return $this->openings[$this->lane($fighter)];
    }

    public function livingInLane(int $lane, bool $ally): array
    {
        return array_values(array_filter($ally ? $this->allies : $this->enemies,
            fn (Fighter $fighter): bool => $fighter->isAlive() && $this->lane($fighter) === $lane));
    }

    public function canAct(Fighter $fighter): bool
    {
        if (! $fighter->isAlive()) {
            return false;
        }
        if ($this->wave === 8) {
            if ($this->isShielded() && $fighter === $this->enemies[3]) {
                return true;
            }
            if ($this->queuedGuardPhases > 0 && ! $this->guardPhase) {
                return false;
            }
        }

        return $this->livingInLane($this->lane($fighter), ! $fighter->ally) !== [];
    }

    public function cleared(): bool
    {
        return $this->queuedGuardPhases === 0 && ! array_any($this->enemies, static fn (Fighter $enemy): bool => $enemy->isAlive());
    }

    public function deadline(int $turn): ?string
    {
        return match (true) {
            $this->wave === 8 && $turn >= self::SOVEREIGN_DEADLINE => 'The Iron Sovereign reaches Turn 12. The entire raid falls.',
            $this->wave === 7 && $this->regentDeadline !== null && $turn > $this->regentDeadline => 'The surviving Regent outlasts the deadline. The entire raid falls.',
            default => null,
        };
    }

    public function startTurn(int $turn, callable $event): array
    {
        $events = [];
        if (in_array($this->wave, [4, 5, 7], true)) {
            $this->reinforce($turn, $events);
        }
        if ($this->wave === 4 && $turn >= 4) {
            $living = array_values(array_filter($this->enemies, static fn (Fighter $enemy): bool => $enemy->isAlive()));
            foreach ($living as $fighter) {
                unset($fighter->effects['barrier']);
                $shield = intdiv($fighter->combatant->maxHp * (count($living) - 1), 10);
                if ($shield > 0) {
                    $fighter->applyEffect('barrier', $shield, $fighter, 20);
                    $events[] = $this->stage($turn, "{$fighter->label} gains a {$shield} HP shield.", $this->lane($fighter));
                }
            }
        }
        if ($this->wave === 8) {
            $this->startSovereignTurn($turn, $event, $events);
        }

        return $events;
    }

    public function finishTurn(int $turn, callable $event): array
    {
        if ($this->wave !== 2 || $turn < 3 || $turn % 2 === 0) {
            return [];
        }
        $events = [];
        foreach ($this->enemies as $engine) {
            $targets = $this->livingInLane($this->lane($engine), true);
            if ($engine->isAlive() && $targets !== []) {
                $events[] = $this->stage($turn, "{$engine->label} fires a siege volley.", $this->lane($engine));
                array_push($events, ...$this->pulse($engine, $targets, 12, $turn, $event, 'siege_volley'));
            }
        }

        return [...$events, ...$this->refreshOpenings($turn)];
    }

    public function afterAction(int $turn, array $actionEvents): array
    {
        $events = [];
        if ($this->wave === 7 && $this->regentDeadline === null
            && count(array_filter($this->enemies, static fn (Fighter $fighter): bool => $fighter->isAlive())) === 1) {
            $this->regentDeadline = $turn + 2;
            $events[] = $this->stage($turn, "A Regent falls. Defeat the survivor by the end of Turn {$this->regentDeadline}.");
        }
        if ($this->wave === 8) {
            $sovereign = $this->enemies[3];
            foreach ([70, 35] as $threshold) {
                if (! isset($this->thresholds[$threshold]) && 100 * $sovereign->hp <= $threshold * $sovereign->combatant->maxHp) {
                    $this->thresholds[$threshold] = true;
                    $this->queuedGuardPhases++;
                    $events[] = $this->stage($turn, "The Iron Sovereign calls its guard at {$threshold}% HP.");
                }
            }
            if ($this->guardPhase && ! array_any(array_slice($this->enemies, 0, 3), static fn (Fighter $guard): bool => $guard->isAlive())) {
                $this->guardPhase = false;
                $events[] = $this->stage($turn, 'The guard phase is cleared.');
            }
        }
        foreach ($actionEvents as $actionEvent) {
            if ($actionEvent['kind'] !== 'defeat' || ($actionEvent['target_ally'] ?? true)) {
                continue;
            }
            $enemy = $this->enemies[$actionEvent['target_slot'] - 1];
            $lane = $this->lane($enemy);
            if ($this->livingInLane($lane, false) === [] && ! ($this->wave === 8 && $enemy === $this->enemies[3])) {
                $events[] = $this->stage($turn, 'Lane '.($lane + 1).' clears.', $lane);
            }
        }

        return [...$events, ...$this->refreshOpenings($turn)];
    }

    public function specialAction(Fighter $actor, int $turn, string $seed, int &$attackIndex, callable $strike, callable $event): ?array
    {
        if ($actor->ally) {
            return null;
        }
        $opening = $this->opening($actor);
        $fixed = ['targeting_strategy' => 'FIXED', 'targeting_reason' => 'fixed'];
        if ($this->wave === 3) {
            $target = $this->gatekeeperTarget();
            if ($target === null) {
                return [];
            }
            $party = $this->party($target);
            $marked = isset($this->gatekeeperMarks[$party]);
            $this->gatekeeperMarks[$party] = true;
            $events = $strike($actor, $target, $turn, $seed, $attackIndex++, opening: $opening, targeting: $fixed);
            if (! $marked) {
                $events[] = [...$event('gatekeeper_mark', null, $turn, $actor, $target, $target->hp),
                    'text' => "{$actor->label} marks {$target->label}. A repeat hit is fatal."];
            } elseif ($events[0]['kind'] !== 'miss' && $target->isAlive()) {
                $before = $target->hp;
                $target->hp = 0;
                $events[] = [...$event('gatekeeper_execution', null, $turn, $actor, $target, $before),
                    'text' => "{$actor->label} lands a fatal repeat strike on {$target->label}."];
                $events[] = $event('defeat', null, $turn, $actor, $target, 0);
            }

            return $events;
        }
        if ($this->wave === 6) {
            $targets = $this->livingInLane($this->lane($actor), true);
            $even = $turn % 2 === 0;
            $target = $targets[$even ? 1 : 0] ?? $targets[0];
            $skill = ['code' => 'hollow_guard', 'effect' => 100, 'damage_type' => $even ? 'magic' : 'physical'];

            return $strike($actor, $target, $turn, $seed, $attackIndex++, $skill, $opening, $fixed);
        }
        if ($this->wave === 8 && $actor === $this->enemies[3] && $this->isShielded()) {
            $targets = array_values(array_filter($this->allies, static fn (Fighter $target): bool => $target->isAlive()));
            if ($targets === []) {
                return [];
            }
            $roll = unpack('N', hash('sha256', $seed.':sovereign-stun:'.$turn, true))[1];
            $target = $targets[$roll % count($targets)];
            $target->stunned = true;

            return [[...$event('cleric_stun', null, $turn, $actor, $target, $target->hp), 'stun_applied' => true]];
        }

        return null;
    }

    public function updateDefense(): void
    {
        if ($this->wave === 5) {
            $boss = $this->enemies[3];
            $boss->defensePercent = 100 + 10 * count($this->livingAttendants());
        }
    }

    public function replayLanes(): array
    {
        $lanes = [];
        foreach ([...$this->allies, ...$this->enemies] as $fighter) {
            $lanes[] = ['slot' => $fighter->slot, 'ally' => $fighter->ally, 'lane' => $this->lane($fighter) + 1];
        }

        return $lanes;
    }

    private function party(Fighter $fighter): int
    {
        return intdiv($fighter->slot - 1, PartyKind::SLOTS_PER_PARTY);
    }

    private function livingAttendants(): array
    {
        return array_filter(array_slice($this->enemies, 0, 3), static fn (Fighter $fighter): bool => $fighter->isAlive());
    }

    private function gatekeeperTarget(): ?Fighter
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $party = $this->nextGatekeeperParty;
            $this->nextGatekeeperParty = ($party + 1) % 6;
            $target = array_find($this->allies, fn (Fighter $fighter): bool => $fighter->isAlive() && $this->party($fighter) === $party);
            if ($target !== null) {
                return $target;
            }
        }

        return null;
    }

    private function reinforce(int $turn, array &$events): void
    {
        $living = array_values(array_filter($this->enemies, static fn (Fighter $enemy): bool => $enemy->isAlive()));
        if ($this->wave === 5) {
            $target = $this->enemies[3]->isAlive() ? 3 : null;
        } else {
            usort($living, static fn (Fighter $a, Fighter $b): int => ($a->hp <=> $b->hp) ?: ($a->slot <=> $b->slot));
            $target = $living === [] ? null : $this->lane($living[0]);
        }
        if ($target === null) {
            return;
        }

        foreach ($this->partyLanes as $party => $lane) {
            if ($lane === $target || $this->livingInLane($lane, false) !== []
                || ! array_any($this->allies, fn (Fighter $fighter): bool => $fighter->isAlive() && $this->party($fighter) === $party)) {
                continue;
            }
            $this->partyLanes[$party] = $target;
            $events[] = $this->stage($turn, 'Party '.chr(65 + $party).' reinforces lane '.($target + 1).'.', $target);
        }
    }

    private function startSovereignTurn(int $turn, callable $event, array &$events): void
    {
        if (! $this->guardPhase && $this->queuedGuardPhases > 0) {
            $this->queuedGuardPhases--;
            $this->guardPhase = true;
            foreach (array_slice($this->enemies, 0, 3) as $lane => $guard) {
                $guard->resetForWave();
                $guard->hp = $guard->combatant->maxHp;
                $this->openings[$lane] = new OpeningSkills($lane);
            }
            $this->partyLanes = [0, 0, 1, 1, 2, 2];
            $events[] = $this->stage($turn, 'The guard lanes engage. Cleared parties wait for the others.');
        } elseif (! $this->guardPhase) {
            $this->partyLanes = [3, 3, 3, 3, 3, 3];
        }
        $boss = $this->enemies[3];
        if ($turn < self::SOVEREIGN_ENRAGE || ! $boss->isAlive()) {
            return;
        }
        if ($turn === self::SOVEREIGN_ENRAGE) {
            $events[] = $event('enrage', null, $turn, $boss, $boss, $boss->hp);
        }
        foreach ($this->allies as $ally) {
            $ally->healingReceivedPercent = $turn === self::SOVEREIGN_ENRAGE ? SiegeCatalog::ENRAGE_INITIAL_HEALING : 0;
        }
        $pressure = CombatRules::enragePulsePercent($boss->combatant->profile, $turn - self::SOVEREIGN_ENRAGE);
        array_push($events, ...$this->pulse($boss, $this->allies, $pressure, $turn, $event, 'enrage_pulse'), ...$this->refreshOpenings($turn));
    }

    private function pulse(Fighter $source, array $targets, int $percent, int $turn, callable $event, string $kind): array
    {
        $events = [];
        foreach ($targets as $target) {
            if (! $target->isAlive()) {
                continue;
            }
            $before = $target->hp;
            $target->damage(intdiv($target->combatant->maxHp * $percent + 99, 100), $this->opening($target)->amount(AdventurerClass::Cleric));
            $impact = $event($kind, null, $turn, $source, $target, $before);
            if ($kind === 'siege_volley') {
                $impact['text'] = "{$source->label}'s volley hits {$target->label}. HP falls from {$before} to {$target->hp}.";
            }
            $events[] = $impact;
            if (! $target->isAlive()) {
                $events[] = $event('defeat', null, $turn, $source, $target, 0);
            }
        }

        return $events;
    }

    private function refreshOpenings(int $turn): array
    {
        $events = [];
        foreach ($this->openings as $opening) {
            array_push($events, ...$opening->refresh($turn, $this->wave));
        }

        return $events;
    }

    private function isShielded(): bool
    {
        return $this->guardPhase || $this->queuedGuardPhases > 0;
    }

    private function stage(int $turn, string $text, ?int $lane = null): array
    {
        return ['kind' => 'stage', 'round' => $turn, 'wave' => $this->wave, 'text' => $text,
            ...($lane === null ? [] : ['lane' => $lane])];
    }
}
