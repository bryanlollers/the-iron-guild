<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;

final class CombatRulesV2
{
    public const VERSION = 2;

    public const BLOCK_REDUCTION = 30;

    public const MAX_ACTION_SPEED = 13_500;

    private const LATE_HARD_RAID_CODES = [
        'raid-veil-duelist-hard',
        'raid-copper-justice-hard',
        'raid-graft-prince-hard',
        'raid-spindle-queen-hard',
        'raid-basalt-judge-hard',
        'raid-hollow-sovereign-hard',
    ];

    private const LATE_HARD_RAID_PULSE = [
        'percentages' => [6, 12, 24, 38, 65, 85, 110, 130],
        'escalation' => 20,
    ];

    public static function enemy(array $enemy, int $questLevel, string $difficulty, bool $turnBased = false): array
    {
        $level = $enemy['level'] ?? $questLevel;
        $agility = max(1, $enemy['speed'] + intdiv($level - 1, 2));
        [$healthScale, $attackScale] = match (true) {
            $difficulty === 'hard' && $questLevel <= 4 => [198, 131],
            $difficulty === 'hard' && $questLevel <= 6 => [186, 124],
            $difficulty === 'hard' && $questLevel === 7 => [180, 120],
            $difficulty === 'hard' && $questLevel <= 10 => [162, 107],
            $difficulty === 'hard' => [139, 86],
            $difficulty === 'normal' => [110, 65],
            default => [105, 60],
        };

        return [
            'level' => $level,
            ...array_intersect_key($enemy, array_flip(['enrage_round', 'enrage_initial_healing', 'damage_type', 'targeting', 'tauntable', 'fixed_slot', 'fixed_rule', 'boss', 'stun_immune', 'delay_immune', 'cleric_stun', 'attack_protection'])),
            'max_hp' => (int) round($enemy['max_hp'] * $healthScale / 100),
            'attack' => max(1, (int) round($enemy['power'] * $attackScale / 100)),
            'defense' => $enemy['armor'],
            'magic_defense' => intdiv($enemy['armor'], 2),
            'speed' => $agility,
            ...($turnBased ? [] : ['attack_speed' => self::actionRate($agility)]),
            'evasion' => self::evasion($agility),
            'dex' => 5 + intdiv($level - 1, 2),
            'crit' => 0,
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function enemyFormation(array $enemies, int $questLevel, string $difficulty, ?string $questCode = null, bool $turnBased = false): array
    {
        $formation = [];
        foreach ($enemies as $enemy) {
            $combat = self::enemy($enemy, $questLevel, $difficulty, $turnBased);
            $attackPercent = $difficulty === 'hard' ? match ($questCode) {
                'slatebreak-nest' => $formation === [] ? 125 : 100,
                'the-broken-reliquary' => 110,
                'ashen-keep' => 120,
                default => 100,
            } : 100;
            $combat['attack'] = intdiv($combat['attack'] * $attackPercent + 50, 100);
            if (isset($combat['enrage_round']) && in_array($questCode, self::LATE_HARD_RAID_CODES, true)) {
                $combat['enrage_pulse'] = self::LATE_HARD_RAID_PULSE;
            }
            $formation[] = [...$enemy, 'combat' => $combat];
        }

        return $formation;
    }

    /** @return list<array<string, mixed>> */
    public static function questFormation(array $enemies, int $questLevel, string $difficulty, string $questCode): array
    {
        $formation = self::enemyFormation($enemies, $questLevel, $difficulty, $questCode, turnBased: true);
        [$reinforcements, $healthPercent, $attackPercent] = match ($difficulty) {
            'normal' => match (true) {
                $questLevel <= 3 => [2, 120, 140],
                $questLevel <= 6 => [2, 130, 155],
                $questLevel <= 10 => [2, 100, 100],
                $questLevel <= 40 => [0, 110, 110],
                default => [1, 100, 100],
            },
            'hard' => match (true) {
                $questLevel < 10 => [0, 100, 100],
                $questLevel === 10 => [0, 100, 90],
                default => [0, 95, 90],
            },
            default => [0, 100, 100],
        };
        $attackBonus = self::flatQuestAttackBonus($questLevel);

        $originalCount = count($formation);
        for ($index = 0; $index < $reinforcements && $originalCount > 0; $index++) {
            $formation[] = $formation[$index % $originalCount];
        }

        foreach ($formation as &$enemy) {
            $enemy['combat']['max_hp'] = max(1, intdiv($enemy['combat']['max_hp'] * $healthPercent + 50, 100));
            $enemy['combat']['attack'] = max(1, intdiv($enemy['combat']['attack'] * $attackPercent + 50, 100)) + $attackBonus;
        }

        return $formation;
    }

    public static function flatQuestAttackBonus(int $level): int
    {
        return match (true) {
            $level <= 5 => 1,
            $level <= 10 => 2,
            $level <= 25 => 3,
            $level <= 45 => 5,
            default => 7,
        };
    }

    public static function enragePulsePercent(array $profile, int $roundsSinceEnrage): int
    {
        $pulse = $profile['enrage_pulse'] ?? null;
        if ($pulse === null) {
            return 6 + 12 * $roundsSinceEnrage;
        }

        $percentages = $pulse['percentages'];
        $lastRound = count($percentages) - 1;

        return $percentages[$roundsSinceEnrage]
            ?? $percentages[$lastRound] + $pulse['escalation'] * ($roundsSinceEnrage - $lastRound);
    }

    public static function ally(array $profile, int $level, bool $withSkills = false): array
    {
        return [
            ...$profile['derived'],
            ...array_intersect_key($profile, ['damage_type' => true, 'healing_from_attack' => true]),
            'level' => $level,
            'dex' => $profile['attributes']['dex'],
            ...($withSkills ? ['skill_rework' => true, 'skills' => array_column(array_filter($profile['skills'], static fn (array $skill): bool => $skill['rank'] > 0), null, 'code')] : []),
        ];
    }

    public static function restoredHp(Fighter $actor, Fighter $target, int $amount): int
    {
        $profile = $actor->combatant->profile;
        $devotion = ($profile['healing_from_attack'] ?? false) ? ($profile['skills']['devotion']['effect'] ?? 0) : 0;
        $restored = intdiv($amount * (100 + ($profile['healing_done'] ?? 0)) * (100 + $devotion) * $target->healingReceivedPercent, 1000000);

        return min($target->combatant->maxHp - $target->hp, $restored);
    }

    public static function actionRate(int $agility): int
    {
        return (int) round(1_000_000 / (100 - min(20, intdiv($agility, 5))));
    }

    public static function initiativeInterval(int $speed, bool $diminishingReturns): int
    {
        $reduction = intdiv(min(100, $speed), 5);
        if ($diminishingReturns) {
            $reduction += intdiv(max(0, $speed - 100), 10);
        }

        return 100 - min(30, $reduction);
    }

    public static function ticksBetweenActions(Combatant $combatant): int
    {
        $profile = $combatant->profile;
        if (isset($profile['action_delay'])) {
            return $profile['action_delay'];
        }

        $stat = in_array($combatant->class, [AdventurerClass::Mage, AdventurerClass::Cleric], true) ? 'cast_speed' : 'attack_speed';
        $rate = $profile['action_speed'] ?? $profile[$stat] ?? 0;

        return $rate > 0 ? (int) round(1_000_000 / $rate) : 0;
    }

    public static function evasion(int $agility): int
    {
        return min(2500, 200 + 15 * $agility);
    }

    public static function blockChance(int $strength): int
    {
        return min(2000, 200 + 10 * $strength);
    }

    public static function attack(Fighter $actor, Fighter $target, string $seed, int $index, ?array $skill = null, ?OpeningSkills $opening = null): array
    {
        $source = $actor->combatant;
        $attacker = $source->profile;
        $defender = $target->combatant->profile;
        $class = $source->class;
        $magic = ($skill['damage_type'] ?? $attacker['damage_type']
            ?? (in_array($class, [AdventurerClass::Mage, AdventurerClass::Cleric], true) ? 'magic' : 'physical')) === 'magic';
        $raw = $source->power;
        $aim = 0;
        $depleted = false;
        $markedStrike = ($skill['code'] ?? null) === 'marked_strike';
        $move = match ($class) {
            AdventurerClass::Ranger => 'shot',
            AdventurerClass::Mage, AdventurerClass::Cleric => 'spell',
            default => 'strike',
        };
        if (! $actor->ally && $magic) {
            $move = 'spell';
        }

        if ($skill !== null) {
            $raw = max(1, intdiv($raw * $skill['effect'] * ($skill['damage_factor'] ?? 100), 10000));
            $aim = $skill['code'] === 'aimed' ? 1000 : 0;
        } elseif (isset($attacker['stamina']) && (
            ($class === AdventurerClass::Warrior && ! isset($attacker['skills']['heavy']))
            || ($class === AdventurerClass::Ranger && ! isset($attacker['skills']['aimed']))
        )) {
            // Resume the saved stamina rules for expeditions already in flight.
            $cost = 8 + intdiv($attacker['level'], 4);
            if ($actor->legacyStamina >= $cost) {
                $actor->legacyStamina -= $cost;
                $raw = $class === AdventurerClass::Warrior ? intdiv($raw * 115, 100) : $raw;
                $aim = $class === AdventurerClass::Ranger ? 800 : 0;
                if (! array_key_exists('skills', $attacker)) {
                    $move = $class === AdventurerClass::Warrior ? 'heavy_strike' : 'aimed_shot';
                }
            } else {
                $depleted = true;
            }
        }

        $roll = hash('sha256', $seed."\0combat:v2\0".pack('N', $index), true);
        $accuracy = max(7000, min(9800, 9000 + 30 * $attacker['dex'] - $defender['evasion'] + $aim));
        $hit = $markedStrike || $magic || unpack('N', $roll)[1] % 10000 < $accuracy;
        $protection = $target->ally ? null : ($defender['attack_protection'] ?? null);
        if ($hit && $protection === ($magic ? 'magic_immunity' : 'physical_immunity')) {
            return ['damage' => 0, 'critical' => false, 'move' => $move, 'depleted' => $depleted, 'blockedDamage' => 0, 'immune' => true];
        }
        $crit = $attacker['crit'] ?? 0;
        if ($actor->ally && ! $magic && $opening !== null) {
            $crit = min(100, $crit + $opening->amount(AdventurerClass::Ranger));
        }
        $critical = $hit && ! $markedStrike && unpack('n', substr($roll, 4))[1] % 10000 < 100 * $crit;
        $defense = $magic ? $defender['magic_defense'] : $target->combatant->armor;
        $debuff = $target->effect($magic ? 'magic_defense' : 'physical_defense');
        $retainedDefense = 100 - ($debuff['amount'] ?? 0);
        if (isset($defender['defense_scale'])) {
            $scale = $defender['defense_scale'] * (24 + $defender['level']);
            $defense = intdiv((int) $defense * $retainedDefense, 100);
        } else {
            $scale = 10 * (24 + $defender['level']);
            $defense = is_int($defense)
                ? 10 * intdiv($defense * $retainedDefense, 100)
                : intdiv((int) round($defense * 10) * $retainedDefense, 100);
        }
        if (! $magic && isset($attacker['armor_penetration'])) {
            $defense = intdiv($defense * (100 - min(100, $attacker['armor_penetration'])), 100);
        }
        $variance = $markedStrike ? 100 : 95 + ord($roll[6]) % 11;
        $critMultiplier = 100 + ($critical ? ($attacker['crit_damage'] ?? 50) : 0);
        $damage = $hit ? max(1, intdiv($raw * $scale * $variance * $critMultiplier, ($scale + $defense) * 10000)) : 0;
        $passive = 0;
        if ($hit) {
            $damage = max(1, intdiv($damage * (100 + ($attacker['damage_boost'] ?? 0)) * (100 - ($defender['damage_reduction'] ?? 0)), 10000));
            $passive = $magic ? ($attacker['skills']['spell_mastery']['effect'] ?? 0)
                : -($defender['skills']['battle_hardened']['effect'] ?? 0);
            if ($passive !== 0) {
                $damage = max(1, intdiv($damage * (100 + $passive), 100));
            }
            if ($magic && $actor->ally && $opening !== null) {
                $damage = intdiv($damage * (100 + $opening->amount(AdventurerClass::Mage)), 100);
            }
        }

        $blockedDamage = 0;
        if ($hit && ! $magic && ($defender['block_chance'] ?? 0) > unpack('N', $roll, 7)[1] % 10000) {
            $afterBlock = max(1, intdiv($damage * (100 - self::BLOCK_REDUCTION), 100));
            $blockedDamage = $damage - $afterBlock;
            $damage = $afterBlock;
        }
        if ($hit && $protection === 'damage_resistance') {
            $damage = max(1, intdiv($damage * 70, 100));
        }

        if ($markedStrike) {
            $move = 'marked_strike';
        }

        return [
            ...compact('damage', 'critical', 'move', 'depleted', 'blockedDamage'),
            ...($passive !== 0 ? ['damage_passive' => $passive] : []),
            ...($critical && isset($attacker['skills']['deadly_precision'])
                ? ['passive_crit_damage' => $attacker['skills']['deadly_precision']['effect']] : []),
        ];
    }
}
