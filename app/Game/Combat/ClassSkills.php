<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;

final class ClassSkills
{
    private const LEVELS = [[3, 18, 36], [8, 25, 44], [12, 28, 48], [22, 38, 54], [32, 46, 60], [42, 52, 60]];

    private const array FIXED_MP_COSTS = [
        'guard' => [5, 8, 12], 'heavy' => [8, 12, 16], 'break' => [12, 16, 21], 'earthshaker' => [19, 23, 28],
        'aimed' => [5, 8, 12], 'pinning' => [9, 13, 17], 'split' => [13, 17, 22], 'finishing' => [19, 23, 27],
        'bolt' => [10, 22, 36], 'frostbind' => [18, 30, 45], 'shatter' => [33, 48, 65], 'cinderstorm' => [74, 85, 96],
        'mend' => [10, 22, 35], 'radiant' => [16, 27, 43], 'sanctuary' => [32, 46, 62], 'renewal' => [76, 92, 106],
    ];

    // In unlock order. Zero cost and cooldown denotes a passive.
    private const SKILLS = [
        'warrior' => [
            ['guard', 'Guard', 15, 4, [25, 32, 40], 'Reduce your next two hits by %d%% for up to two turns.'],
            ['constitution', 'Iron Constitution', 0, 0, [4, 7, 10], 'Gain %d%% Max HP.'],
            ['heavy', 'Heavy Strike', 16, 3, [150, 175, 200], 'Deal %d%% physical damage to the lead enemy.'],
            ['break', 'Shield Break', 20, 4, [100, 115, 130], 'Deal %d%% physical damage and lower Physical Defense by %d%% for two target turns.', [10, 15, 20]],
            ['battle_hardened', 'Battle Hardened', 0, 0, [4, 8, 12], 'Reduce incoming physical damage by %d%%.'],
            ['earthshaker', 'Earthshaker', 25, 5, [90, 105, 120], 'Deal %d%% physical damage per target against three or more enemies, hitting up to three, with a %d%% stun chance per hit. Damage rises to %d%% per target against two enemies and %d%% against one. Bosses resist stuns.', [20, 25, 30], [105, 120, 135], [125, 145, 165]],
        ],
        'ranger' => [
            ['aimed', 'Aimed Shot', 14, 3, [120, 135, 150], 'Deal %d%% physical damage with 10 extra percentage points of Hit Chance.'],
            ['keen_eye', 'Keen Eye', 0, 0, [2, 3, 5], 'Gain %d percentage points of Crit Chance.'],
            ['pinning', 'Pinning Shot', 18, 4, [95, 105, 115], 'Deal %d%% physical damage and delay the enemy next turn by %d%% of its initiative interval.', [10, 15, 20]],
            ['split', 'Split Arrow', 22, 4, [80, 90, 100], 'Deal %d%% physical damage to each of two enemies, or %d%% against one enemy.', [140, 160, 180]],
            ['deadly_precision', 'Deadly Precision', 0, 0, [5, 10, 15], 'Add %d percentage points to critical damage.'],
            ['finishing', 'Finishing Shot', 25, 5, [150, 175, 200], 'Deal %d%% physical damage, increased by 25%% when the target is below 30%% HP.'],
        ],
        'mage' => [
            ['bolt', 'Arcane Bolt', 14, 3, [125, 140, 155], 'Deal %d%% magic damage to one enemy.'],
            ['arcane_efficiency', 'Arcane Efficiency', 0, 0, [4, 7, 10], 'Reduce active skill MP costs by %d%%.'],
            ['frostbind', 'Frostbind', 18, 4, [85, 95, 105], 'Deal %d%% magic damage and delay the enemy next turn by %d%% of its initiative interval.', [15, 20, 25]],
            ['shatter', 'Shatter Ward', 20, 4, [90, 100, 110], 'Deal %d%% magic damage and lower Magic Defense by %d%% for two target turns.', [10, 15, 20]],
            ['spell_mastery', 'Spell Mastery', 0, 0, [3, 5, 7], 'Increase outgoing magic damage by %d%%.'],
            ['cinderstorm', 'Cinderstorm', 28, 5, [75, 90, 105], 'Deal %d%% magic damage to up to three enemies, or %d%% against one enemy.', [175, 200, 225]],
        ],
        'cleric' => [
            ['mend', 'Mend', 14, 3, [110, 125, 140], 'Heal the most wounded ally for %d%% of Attack when they reach 65%% HP or below. Can reach either raid party during shared fights.'],
            ['devotion', 'Devotion', 0, 0, [4, 7, 10], 'Increase HP restored by %d%%.'],
            ['radiant', 'Radiant Strike', 14, 3, [115, 130, 145], 'Deal %d%% magic damage when healing can wait and MP is available.'],
            ['sanctuary', 'Sanctuary', 20, 4, [65, 80, 100], 'Protect a wounded ally with a barrier worth %d%% of Attack for two turns. Can reach either raid party during shared fights.'],
            ['divine_renewal', 'Divine Renewal', 0, 0, [2, 3, 4], 'Recover %d%% Max MP once per action that restores HP to an ally.'],
            ['renewal', 'Light of Renewal', 30, 5, [55, 65, 75], 'Heal up to three allies below 75%% HP for %d%% of Attack each. Requires two qualifying allies and can reach either raid party during shared fights.'],
        ],
    ];

    // Historical values are used for computing missing CP on older snapshots.
    private const LEGACY = [
        'warrior' => [
            2 => ['heavy', [130, 145, 160]], 3 => ['break', [85, 95, 105], [10, 15, 20]],
            4 => ['last_stand', [8, 12, 16]], 5 => ['stand_together', [15, 22, 30]],
        ],
        'ranger' => [
            0 => ['aimed', [115, 130, 145]], 1 => ['keen_eye', [1, 2, 3]],
            2 => ['pinning', [90, 100, 110], [10, 15, 20]], 3 => ['split', [70, 80, 90]],
            4 => ['fleet_hunter', [1, 2, 3]], 5 => ['finishing', [145, 170, 195]],
        ],
        'mage' => [
            1 => ['reservoir', [6, 10, 14]], 2 => ['frostbind', [80, 90, 100], [12, 18, 24]],
            3 => ['shatter', [85, 95, 105], [10, 15, 20]], 4 => ['spellweaver', [2, 4, 6]],
            5 => ['cinderstorm', [55, 65, 75]],
        ],
        'cleric' => [
            0 => ['mend', [100, 115, 130]], 3 => ['sanctuary', [55, 70, 85]],
            4 => ['mercy', [5, 8, 11]], 5 => ['renewal', [45, 55, 65]],
        ],
    ];

    public static function forLevel(AdventurerClass $class, int $level, int $maxMp, bool $legacy = false, bool $fixedCosts = false): array
    {
        $skills = [];
        $efficiencyRank = ! $legacy && $class === AdventurerClass::Mage ? self::rank($level, self::LEVELS[1]) : 0;
        $efficiency = $efficiencyRank > 0 ? self::SKILLS['mage'][1][4][$efficiencyRank - 1] : 0;
        foreach (self::SKILLS[$class->value] as $slot => $row) {
            [$code, $name, $cost, $cooldown, $power, $description] = $row;
            $old = $legacy ? (self::LEGACY[$class->value][$slot] ?? null) : null;
            if ($old !== null) {
                [$code, $power] = $old;
            }
            $levels = self::LEVELS[$slot];
            $rank = self::rank($level, $levels);
            $index = max(0, $rank - 1);
            $effect = $power[$index];
            $secondary = ($old === null ? $row[6] ?? [] : $old[2] ?? [])[$index] ?? 0;
            $twoTarget = $old === null ? ($row[7][$index] ?? null) : null;
            $singleTarget = $old === null ? ($row[8][$index] ?? null) : null;
            if ($fixedCosts && ! $legacy) {
                $normalCost = $cost === 0 ? 0 : self::FIXED_MP_COSTS[$code][$index];
                $mpCost = intdiv($normalCost * (100 - $efficiency) + 99, 100);
            } else {
                $normalCost = intdiv($maxMp * $cost + 99, 100);
                $mpCost = intdiv($maxMp * $cost * (100 - $efficiency) + 9999, 10000);
            }
            $skills[$code] = [
                'code' => $code, 'name' => $name, 'active' => $cost > 0, 'rank' => $rank,
                'description' => $legacy ? '' : sprintf($description, $effect, $secondary, $twoTarget, $singleTarget),
                'mp_cost' => $mpCost, 'cooldown' => $cooldown,
                ...($mpCost < $normalCost ? ['mp_saved' => $normalCost - $mpCost] : []),
                ...($twoTarget !== null ? ['two_target_effect' => $twoTarget, 'single_target_effect' => $singleTarget] : []),
                'rank_levels' => $levels, 'effect' => $effect, 'secondary' => $secondary,
            ];
        }

        return $skills;
    }

    public static function addPassives(AdventurerClass $class, int $level, array $stats, bool $legacy = false): array
    {
        $changes = match ($class) {
            AdventurerClass::Warrior => [1 => 'max_hp'],
            AdventurerClass::Ranger => [1 => 'crit', 4 => $legacy ? 'evasion' : 'crit_damage'],
            AdventurerClass::Mage => $legacy ? [1 => 'max_mp', 4 => 'cast_speed'] : [],
            AdventurerClass::Cleric => isset($stats['healing']) ? [1 => 'healing'] : [],
        };
        foreach ($changes as $slot => $stat) {
            $rank = self::rank($level, self::LEVELS[$slot]);
            if ($rank === 0) {
                continue;
            }
            $values = $legacy ? (self::LEGACY[$class->value][$slot][1] ?? self::SKILLS[$class->value][$slot][4]) : self::SKILLS[$class->value][$slot][4];
            $effect = $values[$rank - 1];
            $stats[$stat] = match ($stat) {
                'crit', 'crit_damage' => $stats[$stat] + $effect,
                'evasion' => min(2500, $stats[$stat] + 100 * $effect),
                'cast_speed' => min(12500, $stats[$stat] + 100 * $effect),
                default => intdiv($stats[$stat] * (100 + $effect), 100),
            };
        }

        return $stats;
    }

    private static function rank(int $level, array $levels): int
    {
        return count(array_filter($levels, static fn (int $unlock): bool => $level >= $unlock));
    }
}
