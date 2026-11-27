<?php

namespace App\Game\Roster;

use App\Game\Combat\ClassSkills;
use App\Game\Combat\CombatRulesV2;
use App\Game\Combat\OpeningSkills;

final class CharacterAttributes
{
    /** Cumulative growth in STR, VIT, INT, DEX, and AGI within each five-level cycle. */
    private const array CYCLE_GROWTH = [
        'warrior' => [[0, 0, 0, 0, 0], [1, 1, 0, 1, 1], [3, 2, 1, 1, 2], [4, 4, 2, 2, 2], [6, 5, 2, 3, 3], [7, 6, 3, 4, 4]],
        'ranger' => [[0, 0, 0, 0, 0], [0, 1, 1, 1, 1], [1, 1, 1, 3, 3], [2, 2, 2, 4, 4], [2, 3, 2, 6, 6], [3, 4, 3, 7, 7]],
        'mage' => [[0, 0, 0, 0, 0], [0, 1, 2, 0, 1], [1, 1, 4, 1, 2], [2, 2, 5, 2, 3], [2, 3, 7, 3, 4], [3, 4, 9, 3, 5]],
        'cleric' => [[0, 0, 0, 0, 0], [0, 1, 2, 0, 1], [1, 2, 4, 1, 1], [2, 3, 5, 2, 2], [2, 5, 7, 2, 3], [3, 6, 9, 3, 3]],
    ];

    public static function primary(AdventurerClass $class): string
    {
        return match ($class) {
            AdventurerClass::Warrior => 'str',
            AdventurerClass::Ranger => 'dex',
            default => 'int',
        };
    }

    public static function profile(AdventurerClass $class, int $level, array $codes, array $equipment = [], array $research = [], bool $specialRecruit = false, bool $legacyProgression = false, bool $legacySkills = false, bool $balancedGrowth = true, bool $legacyHealing = false, bool $turnBased = false): array
    {
        $start = match ($class) {
            AdventurerClass::Warrior => [12, 12, 3, 7, 6],
            AdventurerClass::Ranger => [6, 7, 4, 13, 10],
            AdventurerClass::Mage => [3, 6, 15, 6, 10],
            AdventurerClass::Cleric => [6, 10, 13, 5, 6],
        };
        $cycle = self::CYCLE_GROWTH[$class->value];
        $growth = $cycle[5];
        if ($legacyProgression) {
            $growth = match ($class) {
                AdventurerClass::Warrior => [7, 7, 0, 3, 3],
                AdventurerClass::Ranger => [2, 3, 0, 8, 7],
                AdventurerClass::Mage => [0, 3, 10, 1, 6],
                AdventurerClass::Cleric => [2, 5, 9, 1, 3],
            };
        }
        $levelsGained = $level - 1;
        $useResourceGrowth = $turnBased && ! $legacySkills && ! $legacyProgression;
        $baseHp = ($useResourceGrowth ? 100 : ($legacyProgression ? 12 : 52))
            + $levelsGained * ($useResourceGrowth && $class === AdventurerClass::Warrior ? 5 : 4);
        $baseMp = $useResourceGrowth
            ? 50 + (in_array($class, [AdventurerClass::Warrior, AdventurerClass::Ranger], true) ? $levelsGained : intdiv($levelsGained, 2))
            : 8;
        $gained = $legacyProgression || ! $balancedGrowth
            ? array_map(static fn (int $rate): int => intdiv($rate * $levelsGained, 5), $growth)
            : array_map(static fn (int $rate, int $partial): int => $rate * intdiv($levelsGained, 5) + $partial, $growth, $cycle[$levelsGained % 5]);
        $attributes = array_combine(
            ['str', 'vit', 'int', 'dex', 'agi'],
            array_map(static fn (int $base, int $gain): int => $base + $gain, $start, $gained),
        );
        foreach (array_keys($attributes) as $stat) {
            $attributes[$stat] += $research[$stat] ?? 0;
        }
        if ($specialRecruit) {
            $attributes = array_map(static fn (int $value): int => $value + 1, $attributes);
            $attributes[self::primary($class)] += 2;
        }
        $nonEquipmentAttributePoints = array_sum($attributes);
        $researchPercentages = array_intersect_key($research, array_flip(['max_hp', 'defense', 'magic_defense']));
        $base = self::derive($class, $level, $attributes, 0, 0, 0, $baseHp, $baseMp, $researchPercentages, $legacySkills, $legacyHealing, $turnBased, 0);
        $weapon = $armor = $magicDefense = $equipmentSpeed = 0;
        $health = $baseHp;
        $percentages = $researchPercentages;
        foreach ($equipment as $item) {
            $weapon += $item['weapon_damage'];
            $armor += $item['defense'];
            $magicDefense += $item['magic_defense'];
            $health += $item['max_hp'] ?? 0;
            $equipmentSpeed += $item['speed'] ?? 0;
            foreach ($item['attributes'] as $stat => $amount) {
                $attributes[$stat] += $amount;
            }
            foreach ($item['percentages'] ?? [] as $stat => $amount) {
                $percentages[$stat] = ($percentages[$stat] ?? 0) + $amount;
            }
        }
        $withEquipment = self::derive($class, $level, $attributes, $weapon, $armor, $magicDefense, $health, $baseMp, $percentages, $legacySkills, $legacyHealing, $turnBased, $equipmentSpeed);
        $traits = array_map(static fn (string $code): array => AttributeTraits::describe($code, $class), $codes);
        foreach ($traits as $trait) {
            $attributes[$trait['stat']] += $trait['bonus'];
            $nonEquipmentAttributePoints += $trait['bonus'];
        }
        $derived = self::derive($class, $level, $attributes, $weapon, $armor, $magicDefense, $health, $baseMp, $percentages, $legacySkills, $legacyHealing, $turnBased, $equipmentSpeed);
        foreach ($traits as &$trait) {
            $without = $attributes;
            $without[$trait['stat']] -= $trait['bonus'];
            $trait['effects'] = self::differences($derived, self::derive($class, $level, $without, $weapon, $armor, $magicDefense, $health, $baseMp, $percentages, $legacySkills, $legacyHealing, $turnBased, $equipmentSpeed));
        }
        unset($trait);
        foreach (['str', 'vit', 'int', 'dex', 'agi'] as $stat) {
            $attributes[$stat] = self::scale($attributes[$stat], $percentages[$stat] ?? 0);
        }

        return [
            'attributes' => $attributes, 'traits' => $traits, 'derived' => $derived,
            'non_equipment_attribute_points' => $nonEquipmentAttributePoints,
            'primary' => self::primary($class),
            'damage_type' => self::primary($class) === 'int' ? 'magic' : 'physical',
            'trait_bonuses' => self::differences($derived, $withEquipment),
            'equipment_bonuses' => self::differences($withEquipment, $base),
            'skills' => array_values(ClassSkills::forLevel($class, $level, $derived['max_mp'], $legacySkills, fixedCosts: $useResourceGrowth)),
            'opening_skill' => OpeningSkills::definition($class),
            ...($class === AdventurerClass::Cleric && ! $legacyHealing && ! $legacySkills ? ['healing_from_attack' => true] : []),
        ];
    }

    private static function derive(AdventurerClass $class, int $level, array $attributes, int $weapon, int $armor, int $magicDefense, int $health, int $baseMp, array $percentages, bool $legacySkills, bool $legacyHealing, bool $turnBased, int $equipmentSpeed): array
    {
        $rate = match ($class) {
            AdventurerClass::Warrior => 65,
            AdventurerClass::Ranger => 60,
            AdventurerClass::Mage => 55,
            AdventurerClass::Cleric => 45,
        };
        $caster = self::primary($class) === 'int';
        foreach (['str', 'vit', 'int', 'dex', 'agi'] as $stat) {
            $attributes[$stat] = self::scale($attributes[$stat], $percentages[$stat] ?? 0);
        }

        $derived = ClassSkills::addPassives($class, $level, [
            'attack' => ($weapon ?: 4 + intdiv($level, 3)) + intdiv($attributes[self::primary($class)] * $rate, 100),
            'defense' => $armor + intdiv($attributes['vit'], 6) + intdiv($attributes['dex'], 12),
            'max_hp' => $health + 2 * $attributes['vit'],
            'max_mp' => $baseMp + 3 * $attributes['int'],
            'magic_defense' => $magicDefense + max(1, intdiv($attributes['int'], 4)),
            'speed' => $attributes['agi'] + ($turnBased ? $equipmentSpeed : 0),
            'evasion' => CombatRulesV2::evasion($attributes['agi']),
            'block_chance' => CombatRulesV2::blockChance($attributes['str']),
            ...($legacySkills ? [
                'attack_speed' => CombatRulesV2::actionRate($attributes['agi']),
                'cast_speed' => CombatRulesV2::actionRate($attributes['agi']),
            ] : ($turnBased ? [] : ['action_speed' => CombatRulesV2::actionRate($attributes['agi'])])),
            'accuracy_bonus' => $caster ? null : $attributes['dex'] * 3,
            'crit' => 5,
            'crit_damage' => 50,
            'healing' => $class === AdventurerClass::Cleric && ($legacyHealing || $legacySkills)
                ? 6 + intdiv($attributes['int'] * 65, 100) : null,
        ], $legacySkills);

        foreach (['attack', 'defense', 'max_hp', 'magic_defense'] as $stat) {
            $derived[$stat] = self::scale($derived[$stat], $percentages[$stat] ?? 0);
        }
        if ($class === AdventurerClass::Cleric && ! $legacyHealing && ! $legacySkills) {
            $derived['healing'] = $derived['attack'];
        }
        if ($legacySkills) {
            foreach (['attack_speed', 'cast_speed'] as $stat) {
                $derived[$stat] = self::scale($derived[$stat], $percentages[$stat] ?? 0);
            }
        } elseif (! $turnBased) {
            $derived['action_speed'] = min(CombatRulesV2::MAX_ACTION_SPEED, self::scale($derived['action_speed'],
                ($percentages['action_speed'] ?? 0) + ($percentages['attack_speed'] ?? 0) + ($percentages['cast_speed'] ?? 0)));
        }
        $derived['crit'] = min(100, $derived['crit'] + ($percentages['crit'] ?? 0));
        $derived['crit_damage'] += $percentages['crit_damage'] ?? 0;
        $derived['damage_reduction'] = min(30, $percentages['damage_reduction'] ?? 0);
        foreach (['damage_boost', 'armor_penetration', 'healing_done'] as $stat) {
            $derived[$stat] = $percentages[$stat] ?? 0;
        }

        return $derived;
    }

    private static function scale(int $value, int $percent): int
    {
        return intdiv($value * (100 + $percent), 100);
    }

    private static function differences(array $current, array $base): array
    {
        $bonuses = [];
        foreach ($current as $stat => $value) {
            if ($value !== null && $value !== $base[$stat]) {
                $bonuses[$stat] = $value - $base[$stat];
            }
        }

        return $bonuses;
    }
}
