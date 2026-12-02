<?php

namespace App\Game\Combat;

use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;

final class CombatPower
{
    public const REFERENCE_VERSION = 4;

    private const ITEM_LEVEL_POINTS = ['common' => 60, 'uncommon' => 66, 'rare' => 72, 'epic' => 78, 'legendary' => 84];

    private const STAT_WEIGHTS = [
        'attack' => 2, 'accuracy_bonus' => 5, 'crit' => 10, 'crit_damage' => 3,
        'damage_boost' => 15, 'armor_penetration' => 10, 'defense' => 2, 'magic_defense' => 2,
        'evasion' => 10, 'block_chance' => 10, 'damage_reduction' => 15, 'max_hp' => 0.50,
        'max_mp' => 0.25, 'speed' => 2, 'healing' => 2, 'healing_done' => 15,
    ];

    private const STAT_UNITS = ['accuracy_bonus' => 10, 'evasion' => 100, 'block_chance' => 100];

    private const ACTIONS = 8;

    private const WEIGHTS = [
        'warrior' => ['offense' => 35, 'survival' => 50, 'tempo' => 15],
        'ranger' => ['offense' => 65, 'survival' => 20, 'tempo' => 15],
        'mage' => ['offense' => 65, 'survival' => 20, 'tempo' => 15],
        'cleric' => ['offense' => 20, 'survival' => 25, 'healing' => 45, 'tempo' => 10],
    ];

    private const PRIORITIES = [
        'warrior' => ['stand_together', 'guard', 'break', 'earthshaker', 'heavy'],
        'ranger' => ['finishing', 'split', 'pinning', 'aimed'],
        'mage' => ['cinderstorm', 'shatter', 'frostbind', 'bolt'],
        'cleric' => ['renewal', 'mend', 'sanctuary', 'radiant'],
    ];

    public static function score(AdventurerClass $class, int $level, array $profile): int
    {
        return self::scoreAgainstReference($class, $level, $profile, legacyProgression: false, updatedSkills: true);
    }

    public static function equipmentContribution(int $itemLevel, string $rarity): int
    {
        return $itemLevel * self::ITEM_LEVEL_POINTS[$rarity];
    }

    /** @return array{general_combat_power: int, combat_stat_bonus: float, combat_power: int} */
    public static function breakdown(int $level, int $attributePoints, int $equipmentPoints, array $stats): array
    {
        $general = $level * 100 + $attributePoints * 20 + $equipmentPoints;
        $bonusHundredths = 0;
        foreach (self::STAT_WEIGHTS as $stat => $weight) {
            $value = match ($stat) {
                'healing_done' => isset($stats['healing']) ? ($stats[$stat] ?? 0) : 0,
                default => $stats[$stat] ?? 0,
            };
            $bonusHundredths += $value * (int) ($weight * 100 / (self::STAT_UNITS[$stat] ?? 1));
        }

        return [
            'general_combat_power' => $general,
            'combat_stat_bonus' => $bonusHundredths / 100,
            'combat_power' => (int) round(($general * 100 + $bonusHundredths) / 100),
        ];
    }

    private static function scoreAgainstReference(AdventurerClass $class, int $level, array $profile, bool $legacyProgression, bool $legacySkills = false, bool $updatedSkills = false): int
    {
        static $references = [];
        // Preserve the earlier reference gear scale and apply the new estimates to the adventurer.
        $attackHealing = $profile['healing_from_attack'] ?? false;
        $reference = $references[$legacySkills][$legacyProgression][$attackHealing][$class->value][$level]
            ??= self::reference($class, $level, $legacyProgression, $legacySkills, $attackHealing);
        $measures = self::measures($class, $profile, $level, $updatedSkills);
        $weighted = 0;
        foreach (self::WEIGHTS[$class->value] as $stat => $weight) {
            $weighted += $weight * $measures[$stat] / $reference[$stat];
        }

        return (int) round((100 + 20 * ($level - 1)) * $weighted / 100);
    }

    /** Reproduce the pre-backfill display value for the historical expedition migration. */
    public static function fromExpeditionSnapshot(array $member): ?int
    {
        if (isset($member['combat_power'])) {
            return (int) $member['combat_power'];
        }
        if (isset($member['general_combat_power'], $member['combat_stat_bonus'])) {
            return (int) round($member['general_combat_power'] + $member['combat_stat_bonus']);
        }
        if (isset($member['base_combat_power'], $member['combat_power_multiplier'])) {
            return (int) round($member['base_combat_power'] * $member['combat_power_multiplier']);
        }

        $class = AdventurerClass::tryFrom($member['class_code'] ?? '');
        $combat = $member['combat'] ?? [];
        if ($class === null || ! isset(
            $combat['level'], $combat['dex'], $combat['attack'], $combat['max_hp'], $combat['max_mp'],
            $combat['crit'], $combat['crit_damage'], $combat['evasion'], $combat['defense'],
            $combat['magic_defense'], $combat['skills'],
        ) || (! isset($combat['action_speed']) && ! isset($combat['attack_speed'], $combat['cast_speed']))) {
            return null;
        }

        return self::scoreAgainstReference($class, $combat['level'], [
            'derived' => $combat,
            'healing_from_attack' => $combat['healing_from_attack'] ?? false,
            'attributes' => ['dex' => $combat['dex']],
            'damage_type' => CharacterAttributes::primary($class) === 'int' ? 'magic' : 'physical',
            'skills' => $combat['skills'],
        ], legacyProgression: ($member['combat_power_reference_version'] ?? 1) === 1,
            legacySkills: ! ($combat['skill_rework'] ?? false),
            updatedSkills: ($member['combat_power_reference_version'] ?? 1) >= self::REFERENCE_VERSION);
    }

    private static function reference(AdventurerClass $class, int $level, bool $legacyProgression, bool $legacySkills, bool $attackHealing): array
    {
        [$weapon, $armor] = match ($class) {
            AdventurerClass::Warrior => [EquipmentType::Sword, EquipmentType::Heavy],
            AdventurerClass::Ranger => [EquipmentType::Bow, EquipmentType::Leather],
            AdventurerClass::Mage => [EquipmentType::Staff, EquipmentType::Cloth],
            AdventurerClass::Cleric => [EquipmentType::Mace, EquipmentType::Mail],
        };
        $equipment = [
            EquipmentStats::calculate($level, 'uncommon', $weapon->slot()->value, $weapon),
            EquipmentStats::calculate($level, 'uncommon', $armor->slot()->value, $armor),
            EquipmentStats::calculate($level, 'uncommon', EquipmentType::Charm->slot()->value, EquipmentType::Charm),
        ];

        $profile = CharacterAttributes::profile($class, $level, [], $equipment, legacyProgression: $legacyProgression, legacySkills: $legacySkills, balancedGrowth: false, legacyHealing: ! $attackHealing);
        if ($class === AdventurerClass::Warrior && ! $legacySkills) {
            // Keep reference gear on the original rework multipliers.
            $referenceEffects = ['heavy' => [135, 150, 165], 'break' => [90, 100, 110], 'battle_hardened' => [3, 5, 7]];
            foreach ($profile['skills'] as &$skill) {
                $skill['effect'] = $referenceEffects[$skill['code']][max(0, $skill['rank'] - 1)] ?? $skill['effect'];
                if ($skill['code'] === 'earthshaker') {
                    $skill['mp_cost'] = intdiv($profile['derived']['max_mp'] * 28 + 99, 100);
                }
            }
            unset($skill);
        }

        return self::measures($class, $profile, $level, updatedSkills: $attackHealing);
    }

    /**
     * HP adjusted for the share of incoming damage the adventurer avoids or mitigates, before skills.
     * Used to compare how long adventurers hold the line; it does not change Combat Power.
     */
    public static function durability(array $stats, int $level): int
    {
        [$physicalDamage, $magicDamage] = self::damageTaken($stats, $level);

        return (int) round($stats['max_hp'] / ((.7 * $physicalDamage + .3 * $magicDamage) * (1 - ($stats['damage_reduction'] ?? 0) / 100)));
    }

    /** @return array{float, float} the physical and magic damage fractions taken per hit */
    private static function damageTaken(array $stats, int $level): array
    {
        $defenseScale = 24 + $level;
        $physicalDamage = (1 - $stats['evasion'] / 10000) / (1 + $stats['defense'] / $defenseScale);
        $physicalDamage *= 1 - ($stats['block_chance'] ?? 0) / 10000 * CombatRules::BLOCK_REDUCTION / 100;
        $magicDamage = 1 / (1 + $stats['magic_defense'] / $defenseScale);

        return [$physicalDamage, $magicDamage];
    }

    private static function measures(AdventurerClass $class, array $profile, int $level, bool $updatedSkills = false): array
    {
        $stats = $profile['derived'];
        $magic = $profile['damage_type'] === 'magic';
        $hit = $magic ? 1 : max(.70, min(.98, .90 + .003 * $profile['attributes']['dex'] - CombatRules::evasion(5 + $level) / 10000));
        $attack = $stats['attack'] * $hit * (1 + $stats['crit'] * $stats['crit_damage'] / 10000) * (1 + ($stats['damage_boost'] ?? 0) / 100);
        if (! $magic) {
            $attack *= 1.3 / (1.3 - .003 * ($stats['armor_penetration'] ?? 0));
        }
        [$physicalDamage, $magicDamage] = self::damageTaken($stats, $level);
        $survival = $stats['max_hp'] / ((.7 * $physicalDamage + .3 * $magicDamage) * (1 - ($stats['damage_reduction'] ?? 0) / 100));
        $healing = $stats['healing'] ?? 0;

        $skills = array_column(array_filter($profile['skills'], static fn (array $skill): bool => $skill['rank'] > 0), null, 'code');
        if ($updatedSkills && $magic) {
            $attack *= 1 + ($skills['spell_mastery']['effect'] ?? 0) / 100;
        }
        $renewalRefund = $updatedSkills ? intdiv($stats['max_mp'] * ($skills['divine_renewal']['effect'] ?? 0) + 99, 100) : 0;
        $warriorReduction = ($skills['battle_hardened']['effect'] ?? 0) / 100;
        $survival *= (.7 * $physicalDamage + .3 * $magicDamage) / (.7 * $physicalDamage * (1 - $warriorReduction) + .3 * $magicDamage);
        $conditionalBarrier = ($skills['last_stand']['effect'] ?? 0) * .005;
        $mana = $stats['max_mp'] * (1 + ($skills['mercy']['effect'] ?? 0) * .005);
        $actions = self::ACTIONS;
        $attackHealing = $profile['healing_from_attack'] ?? false;
        $bonusDamage = $barrier = $sanctuary = 0.0;
        // Estimate useful casts over eight actions per encounter, with one mixed wave/boss target model.
        foreach (self::PRIORITIES[$class->value] as $code) {
            if (! isset($skills[$code])) {
                continue;
            }
            $skill = $skills[$code];
            $opportunity = match ($code) {
                'guard', 'sanctuary', 'break', 'shatter', 'split', 'cinderstorm', 'finishing', 'earthshaker' => .5,
                'stand_together', 'renewal' => .25,
                default => 1,
            };
            if ($updatedSkills && in_array($code, ['split', 'cinderstorm', 'finishing', 'earthshaker'], true)) {
                $opportunity = 1;
            }
            $cost = $skill['mp_cost'];
            $refund = in_array($code, ['mend', 'renewal'], true) ? $renewalRefund : 0;
            $casts = min($actions, max(0, $mana - $refund) / ($cost - $refund), (1 + intdiv(self::ACTIONS - 1, $skill['cooldown'])) * $opportunity);
            $mana -= $casts * ($cost - $refund);
            $actions -= $casts;
            $effect = $skill['effect'] / 100;
            $secondary = $skill['secondary'] / 100;
            switch ($code) {
                case 'guard':
                case 'stand_together':
                    $barrier += $casts * $effect * .24 * $stats['max_hp'];
                    break;
                case 'mend':
                    $healing += $casts * $effect * $stats['healing'];
                    break;
                case 'renewal':
                    $healing += $casts * $effect * $stats['healing'] * 2.5;
                    break;
                case 'sanctuary':
                    $sanctuary += $casts * $effect * $stats['healing'] * .75;
                    break;
                default:
                    $targets = match ($code) {
                        'split' => 1.5,
                        'cinderstorm', 'earthshaker' => 2,
                        default => 1,
                    };
                    $control = match ($code) {
                        'break', 'shatter' => $secondary * .6,
                        'pinning', 'frostbind' => $secondary * .5,
                        default => 0,
                    };
                    $effectivePower = $effect * $targets;
                    if ($updatedSkills) {
                        $effectivePower = match ($code) {
                            'split', 'cinderstorm' => ($effectivePower + $secondary) / 2,
                            'finishing' => $effect * 1.125,
                            // Preserve 1.5 expected targets across the one-, two-, and three-target cases.
                            'earthshaker' => (5 * ($skill['single_target_effect'] ?? $skill['effect'])
                                + 4 * ($skill['two_target_effect'] ?? $skill['effect']) + 3 * $skill['effect']) / 800,
                            default => $effectivePower,
                        };
                        if ($code === 'earthshaker') {
                            $control = $secondary * .5;
                        }
                    }
                    $accuracy = $code === 'aimed' ? min(.98, $hit + .10) / $hit : 1;
                    $bonusDamage += $casts * max(0, $effectivePower * $accuracy + $control - 1);
                    break;
            }
        }

        return [
            'offense' => $attack * (1 + $bonusDamage / self::ACTIONS),
            'survival' => $survival * (1 + $conditionalBarrier + $barrier / $stats['max_hp']),
            'healing' => $attackHealing
                ? $healing * (1 + ($stats['healing_done'] ?? 0) / 100) * (1 + ($skills['devotion']['effect'] ?? 0) / 100) + $sanctuary
                : ($healing + $sanctuary) * (1 + ($stats['healing_done'] ?? 0) / 100),
            'tempo' => $stats['action_speed'] ?? $stats[$magic ? 'cast_speed' : 'attack_speed'] ?? 10000,
        ];
    }
}
