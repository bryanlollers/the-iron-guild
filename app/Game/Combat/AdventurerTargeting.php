<?php

namespace App\Game\Combat;

final class AdventurerTargeting
{
    /** @var array<int, array<int, true>> */
    private array $targetedSlots = [];

    /** @param list<Fighter> $opponents @return list<Fighter> */
    public function order(array $opponents, int $lane): array
    {
        $targeted = $this->targetedSlots[$lane] ?? [];
        usort($opponents, static fn (Fighter $a, Fighter $b): int => [$a->boss, $a->hp, ! isset($targeted[$a->slot]), $a->slot]
            <=> [$b->boss, $b->hp, ! isset($targeted[$b->slot]), $b->slot]);

        return $opponents;
    }

    /** @param list<Fighter> $opponents @return list<Fighter> */
    public static function eligible(Fighter $actor, array $opponents, ?array $skill = null): array
    {
        return array_values(array_filter($opponents, static fn (Fighter $target): bool => $target->isAlive() && ! CombatRules::attackImmune($actor, $target, $skill)));
    }

    public function record(int $lane, array $events): void
    {
        foreach ($events as $event) {
            if (in_array($event['kind'], ['attack', 'critical', 'miss', 'immune'], true) && ($event['actor_ally'] ?? false) && ! ($event['target_ally'] ?? true)) {
                $this->targetedSlots[$lane][$event['target_slot']] = true;
            }
        }
    }
}
