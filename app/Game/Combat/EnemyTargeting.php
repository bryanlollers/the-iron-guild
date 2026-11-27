<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;

final class EnemyTargeting
{
    public const RULESET_VERSION = 4;

    /**
     * Candidates are ordered by saved party, then local slot.
     *
     * @param  non-empty-list<Fighter>  $targets
     * @param  non-empty-list<Fighter>  $localTargets
     * @return array{target: Fighter, targeting_strategy: string, targeting_reason: string}
     */
    public static function resolve(Fighter $enemy, array $targets, array $localTargets, string $seed, int $index, int $round, ?OpeningSkills $opening, bool $alternatingLanes = false): array
    {
        $targets = array_values(array_filter($targets, static fn (Fighter $target): bool => $target->isAlive()));
        if ($targets === []) {
            throw new \InvalidArgumentException('Enemy targeting requires a living adventurer.');
        }
        $profile = $enemy->combatant->profile;
        $alternatingLanes = ($profile['fixed_rule'] ?? null) === 'alternating_lanes'
            || ($alternatingLanes && ! isset($profile['targeting']));
        $strategy = match (strtoupper($profile['targeting'] ?? 'RANDOM')) {
            'LOWEST_HP', 'LOWEST_HP_PERCENT' => 'LOWEST_HP',
            'HEALER', 'CLERIC' => 'HEALER',
            'FIXED', 'FRONTLINE', 'CASTER' => strtoupper($profile['targeting']),
            default => 'RANDOM',
        };
        if ($alternatingLanes || ($profile['pressure_second_slot'] ?? false) || $strategy === 'FIXED') {
            if (! $alternatingLanes && ($profile['fixed_rule'] ?? null) === 'random_lane') {
                $local = array_values(array_filter($localTargets, static fn (Fighter $target): bool => $target->isAlive()));
                $target = self::random($local === [] ? $targets : $local, $enemy, $seed, $index);
            } else {
                $target = self::fixedTarget($targets, $localTargets, $profile, $round, $alternatingLanes);
            }

            return ['target' => $target, 'targeting_strategy' => 'FIXED', 'targeting_reason' => 'fixed'];
        }
        $warrior = $opening?->owner(AdventurerClass::Warrior);
        if (($profile['tauntable'] ?? true) && in_array($warrior, $targets, true)) {
            return ['target' => $warrior, 'targeting_strategy' => $strategy, 'targeting_reason' => 'taunt'];
        }

        $target = match ($strategy) {
            'FRONTLINE' => array_find($targets, static fn (Fighter $target): bool => ($target->slot - 1) % 4 < 2),
            'LOWEST_HP' => self::lowestHealth($targets),
            'HEALER' => array_find($targets, static fn (Fighter $target): bool => $target->combatant->class === AdventurerClass::Cleric),
            'CASTER' => array_find($targets, static fn (Fighter $target): bool => ($target->combatant->profile['damage_type']
                    ?? (in_array($target->combatant->class, [AdventurerClass::Mage, AdventurerClass::Cleric], true) ? 'magic' : 'physical')) === 'magic'),
            default => null,
        };
        $reason = $target !== null ? 'priority' : ($strategy === 'RANDOM' ? 'random' : 'random_fallback');

        return [
            'target' => $target ?? self::random($targets, $enemy, $seed, $index),
            'targeting_strategy' => $strategy,
            'targeting_reason' => $reason,
        ];
    }

    /**
     * Legacy targeting for sealed expeditions under earlier rulesets.
     *
     * @param  non-empty-list<Fighter>  $targets
     */
    public static function choose(Fighter $enemy, array $targets, string $seed, int $index, int $round, ?OpeningSkills $opening, bool $alternatingLanes): Fighter
    {
        $profile = $enemy->combatant->profile;
        if ($alternatingLanes) {
            $lane = array_values(array_filter($targets, static fn (Fighter $target): bool => ($target->slot <= 4) === ($round % 2 === 1)));
            $targets = $lane === [] ? $targets : $lane;
        }

        if ($profile['pressure_second_slot'] ?? false) {
            return array_find($targets, static fn (Fighter $target): bool => ($target->slot - 1) % 4 === 1) ?? $targets[0];
        }
        $warrior = $opening?->owner(AdventurerClass::Warrior);
        if (! $alternatingLanes && ($profile['tauntable'] ?? true) && in_array($warrior, $targets, true)) {
            return $warrior;
        }

        return match ($profile['targeting'] ?? 'frontline') {
            'random' => self::random($targets, $enemy, $seed, $index),
            'lowest_hp_percent' => self::lowestHealth($targets),
            'cleric' => array_find($targets, static fn (Fighter $target): bool => $target->combatant->class === AdventurerClass::Cleric) ?? $targets[0],
            'caster' => array_find($targets, static fn (Fighter $target): bool => $target->combatant->class === AdventurerClass::Mage)
                ?? array_find($targets, static fn (Fighter $target): bool => $target->combatant->class === AdventurerClass::Cleric) ?? $targets[0],
            default => $targets[0],
        };
    }

    private static function fixedTarget(array $targets, array $localTargets, array $profile, int $round, bool $alternatingLanes): Fighter
    {
        $local = array_values(array_filter($localTargets, static fn (Fighter $target): bool => $target->isAlive()));
        if ($alternatingLanes) {
            return array_find($local, static fn (Fighter $target): bool => ($target->slot <= 4) === ($round % 2 === 1))
                ?? $local[0] ?? $targets[0];
        }
        $slot = $profile['fixed_slot'] ?? (($profile['pressure_second_slot'] ?? false) ? 2 : 1);

        return array_find($local, static fn (Fighter $target): bool => ($target->slot - 1) % 4 + 1 === $slot)
            ?? $local[0] ?? $targets[0];
    }

    /** @param non-empty-list<Fighter> $targets */
    private static function random(array $targets, Fighter $enemy, string $seed, int $index): Fighter
    {
        $roll = unpack('N', hash_hmac('sha256', "enemy-target:$index:$enemy->slot", $seed, true))[1];

        return $targets[$roll % count($targets)];
    }

    /** @param non-empty-list<Fighter> $targets */
    private static function lowestHealth(array $targets): Fighter
    {
        $lowest = $targets[0];
        foreach ($targets as $target) {
            if ($target->hp * $lowest->combatant->maxHp < $lowest->hp * $target->combatant->maxHp) {
                $lowest = $target;
            }
        }

        return $lowest;
    }
}
