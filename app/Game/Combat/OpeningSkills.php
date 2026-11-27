<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;

final class OpeningSkills
{
    public const RULESET_VERSION = 3;

    private const DEFINITIONS = [
        'warrior' => ['taunt', 'Taunt', null, 'Redirects eligible single-target enemy attacks to the active Warrior.'],
        'cleric' => ['sacred_ward', 'Sacred Ward', 5, 'All allies take 5% less damage, applied multiplicatively with other reductions.'],
        'mage' => ['arcane_resonance', 'Arcane Resonance', 5, 'All allies deal 5% more magic damage.'],
        'ranger' => ['eagle_eye', 'Eagle Eye', 5, 'All allies gain 5 percentage points of physical critical-hit chance.'],
    ];

    /** @var array<string, Fighter> */
    private array $owners = [];

    /** @var array<string, Fighter> */
    private array $fallenOwners = [];

    /** @param list<Fighter> $priority */
    public function __construct(
        private readonly array $priority,
        private readonly ?int $lane = null,
        public readonly bool $spendsAction = false,
    ) {}

    /** @return array{code: string, name: string, amount: ?int, description: string} */
    public static function definition(AdventurerClass $class): array
    {
        [$code, $name, $amount, $description] = self::DEFINITIONS[$class->value];

        return compact('code', 'name', 'amount', 'description');
    }

    public function owner(AdventurerClass $class): ?Fighter
    {
        return $this->owners[$class->value] ?? null;
    }

    public function amount(AdventurerClass $class): int
    {
        return $this->owner($class) === null ? 0 : (self::definition($class)['amount'] ?? 0);
    }

    public function refresh(int $round, int $wave): array
    {
        if ($this->spendsAction) {
            $events = [];
            foreach ($this->owners as $code => $owner) {
                if (! $owner->isAlive()) {
                    $this->fallenOwners[$code] = $owner;
                    unset($this->owners[$code]);
                    $name = self::definition($owner->combatant->class)['name'];
                    $events[] = $this->event($owner, $round, $wave, 'expiration', "$name fades after $owner->label falls.");
                }
            }

            return $events;
        }

        $previous = $this->owners;
        $this->owners = [];
        foreach ($this->priority as $fighter) {
            if ($fighter->isAlive() && ($class = $fighter->combatant->class) !== null) {
                $this->owners[$class->value] ??= $fighter;
            }
        }

        $events = [];
        foreach (array_keys($this->owners + $previous) as $code) {
            $before = $previous[$code] ?? null;
            $after = $this->owners[$code] ?? null;
            if ($before === $after) {
                continue;
            }
            $owner = $after ?? $before;
            $definition = self::definition($owner->combatant->class);
            $reason = $after === null ? 'expiration' : ($before === null ? 'activation' : 'replacement');
            $name = $definition['name'];
            $text = $after === null
                ? "$name fades. No living ".ucfirst($code).' can sustain it.'
                : "$owner->label activates $name".($before === null ? '.' : " after $before->label falls.").' '.$definition['description'];
            $events[] = $this->event($owner, $round, $wave, $reason, $text);
        }

        return $events;
    }

    public function activate(Fighter $actor, int $round, int $wave): ?array
    {
        $class = $actor->combatant->class;
        if (! $this->spendsAction || $class === null || $this->owner($class) !== null) {
            return null;
        }

        $previous = $this->fallenOwners[$class->value] ?? null;
        $this->owners[$class->value] = $actor;
        unset($this->fallenOwners[$class->value]);
        $definition = self::definition($class);
        $text = "$actor->label uses {$definition['name']}".($previous === null ? '.' : " after $previous->label falls.").' '.$definition['description'];

        return $this->event($actor, $round, $wave, $previous === null ? 'activation' : 'replacement', $text);
    }

    private function event(Fighter $owner, int $round, int $wave, string $reason, string $text): array
    {
        $definition = self::definition($owner->combatant->class);

        return [
            'kind' => 'opening_skill',
            'round' => $round,
            'wave' => $wave,
            'actor' => $owner->label,
            'actor_slot' => $owner->slot,
            'actor_ally' => true,
            'skill_code' => $definition['code'],
            'affected_side' => 'allies',
            'magnitude' => $definition['amount'],
            'reason' => $reason,
            'mp_spent' => 0,
            ...($this->lane === null ? [] : ['lane' => $this->lane]),
            'text' => $this->lane === null ? $text : 'Lane '.($this->lane + 1).': '.$text,
        ];
    }
}
