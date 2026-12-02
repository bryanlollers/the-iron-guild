<?php

namespace App\Game\Inventory;

use App\Game\Roster\Progression;

final class EquipmentStats
{
    public const RAID_ITEM_LEVEL_BONUS = 5;

    public const STANDARD_RAID_MAX_ITEM_LEVEL = Progression::MAX_LEVEL + self::RAID_ITEM_LEVEL_BONUS;

    public const MAX_RAID_ITEM_LEVEL = 70;

    private const RARITIES = [
        'common' => [100, 100, 1],
        'uncommon' => [106, 115, 1],
        'rare' => [112, 135, 2],
        'epic' => [118, 160, 2],
        'legendary' => [125, 190, 3],
    ];

    /** @return list<string> Equipment rarities from lowest to highest. */
    public static function rarities(): array
    {
        return array_keys(self::RARITIES);
    }

    public static function rarity(string $rarity, int $level, int $requiredLevel, bool $raid = false): string
    {
        $eligible = $requiredLevel === Progression::MAX_LEVEL
            && ($level === Progression::MAX_LEVEL
                || ($raid && in_array($level, [self::STANDARD_RAID_MAX_ITEM_LEVEL, self::MAX_RAID_ITEM_LEVEL], true)));

        return $rarity === 'legendary' && ! $eligible ? 'epic' : $rarity;
    }

    public static function turnBasedBonuses(array $bonuses): array
    {
        $percentages = $bonuses['percentages'] ?? [];
        $speed = 2 * (($percentages['action_speed'] ?? 0) + ($percentages['attack_speed'] ?? 0) + ($percentages['cast_speed'] ?? 0));
        if ($speed !== 0) {
            $bonuses['speed'] = $speed;
            unset($bonuses['percentages']['action_speed'], $bonuses['percentages']['attack_speed'], $bonuses['percentages']['cast_speed']);
        }

        return $bonuses;
    }

    public static function turnBasedLootItem(array $item): array
    {
        if (isset($item['combat_bonuses'])) {
            $item['combat_bonuses'] = self::turnBasedBonuses($item['combat_bonuses']);
        }
        if (isset($item['weapon_alternative'])) {
            $item['weapon_alternative'] = self::turnBasedLootItem($item['weapon_alternative']);
        }
        if (isset($item['int_variant'])) {
            $item['int_variant'] = self::turnBasedLootItem($item['int_variant']);
        }

        return $item;
    }

    private static function supportsPrimaryAttributeLine(int $level, string $rarity, string $slot): bool
    {
        return $level >= 40 && $slot === 'weapon' && in_array($rarity, ['rare', 'epic', 'legendary'], true);
    }

    public static function calculate(int $level, string $rarity, string $slot, ?EquipmentType $type, bool $raid = false, bool $crafted = false, ?string $charmFocus = null, ?string $itemCode = null): array
    {
        [$strength, $quality, $lines] = self::RARITIES[$rarity];
        $upgradeEpic = $raid && $rarity === 'legendary'
            && in_array($level, [self::STANDARD_RAID_MAX_ITEM_LEVEL, self::MAX_RAID_ITEM_LEVEL], true);
        if ($upgradeEpic) {
            $lines = self::RARITIES['epic'][2];
        }
        $slotWeight = match ($slot) {
            'weapon' => 75,
            'body' => 100,
            default => 120,
        };
        $budget = max($lines, (int) round((3 + $level / 4) * $quality * $slotWeight / 10000));
        $attributes = match ($type) {
            EquipmentType::Sword, EquipmentType::Warhammer => ['str', 'vit', 'dex'],
            EquipmentType::Heavy => ['vit', 'str', 'dex'],
            EquipmentType::Bow, EquipmentType::Crossbow, EquipmentType::Leather => ['dex', 'agi', 'vit'],
            EquipmentType::Staff, EquipmentType::Wand, EquipmentType::Cloth => ['int', 'agi', 'vit'],
            EquipmentType::Mace, EquipmentType::Scepter, EquipmentType::Mail => ['int', 'vit', 'agi'],
            EquipmentType::Signet => ['str', 'vit', 'dex'],
            EquipmentType::Brooch => ['dex', 'agi', 'vit'],
            EquipmentType::Focus => ['int', 'agi', 'vit'],
            EquipmentType::Reliquary => ['int', 'vit', 'agi'],
            EquipmentType::Charm => match ($charmFocus) {
                'int' => ['int', 'vit', 'agi'],
                'agi' => ['agi', 'vit', 'dex'],
                default => ['vit', 'agi', 'dex'],
            },
            default => ['vit', 'agi', 'dex'],
        };
        $secondary = max(1, intdiv($budget, 3));
        $remainder = $budget % 3;
        $split = match ($lines) {
            1 => [$budget],
            2 => [$budget - $secondary, $secondary],
            3 => [$secondary + (int) ($remainder >= 1), $secondary + (int) ($remainder === 2), $secondary],
        };
        if ($crafted && $lines > 1 && $split[0] > 1) {
            $split[0]--;
            $split[1]++;
        }
        if ($type?->isClassAccessory()) {
            // Class restrictions buy a stronger primary line than the shared accessory budget.
            $split[0] += max(2, intdiv($budget + 3, 4));
        }
        if ($upgradeEpic) {
            $split[] = $secondary;
        }
        $armorWeight = match ($type) {
            EquipmentType::Mail => 85,
            EquipmentType::Leather => 70,
            EquipmentType::Cloth => 45,
            default => 100,
        };
        $defense = $slot === 'body' ? intdiv((20 + 3 * $level) * $armorWeight * $strength, 50000) : 0;
        $hp = match ($slot) {
            // Count the levels where Defense stayed flat, so every armor tier gains a bonus.
            'body' => $level - 1 - ($defense - intdiv(23 * $armorWeight * $strength, 50000)),
            EquipmentSlot::Accessory->value => $level,
            default => 0,
        };

        $stats = [
            'attributes' => array_combine(array_slice($attributes, 0, count($split)), $split),
            'weapon_damage' => $slot === 'weapon' ? (int) round((6 + $level) * $strength / 100) : 0,
            'defense' => $defense,
            'magic_defense' => $slot === 'body' && in_array($type, [EquipmentType::Cloth, EquipmentType::Mail], true)
                ? intdiv((50 + 8 * $level) * $strength, 2500)
                : 0,
            'max_hp' => $hp,
        ];

        if ($upgradeEpic) {
            [$epicStrength, $epicQuality] = self::RARITIES['epic'];
            if ($slot === 'body') {
                $epic = self::calculate($level, 'epic', $slot, $type);
                $stats['max_hp'] = (int) round($epic['max_hp'] * $strength / $epicStrength);
            }
            if ($itemCode !== null) {
                $patternLevel = self::STANDARD_RAID_MAX_ITEM_LEVEL;
                $patternCode = $type === null ? $itemCode : "gear-$patternLevel-$patternLevel-epic-{$type->value}";
                $attribute = $slot === 'weapon' ? self::primaryAttributeLine($type) : null;
                $epicLines = self::percentageLines($level, 'epic', $epicQuality, $type, $patternCode, $attribute);
                $stats['percentages'] = array_map(static fn (int $value): int => (int) round($value * $quality / $epicQuality), $epicLines);
            }
        } elseif ($level >= 40 && $itemCode !== null) {
            if ($raid && $type !== null) {
                // Match the standard drop's modifier roll at this item level.
                $itemCode = "gear-$level-$level-$rarity-{$type->value}";
            }
            $attribute = self::supportsPrimaryAttributeLine($level, $rarity, $slot) ? self::primaryAttributeLine($type) : null;
            $stats['percentages'] = self::percentageLines($level, $rarity, $quality, $type, $itemCode, $attribute);
        }

        if (isset($stats['percentages']['speed'])) {
            $stats['speed'] = 2 * $stats['percentages']['speed'];
            unset($stats['percentages']['speed']);
        }

        return $stats;
    }

    private static function primaryAttributeLine(?EquipmentType $type): ?string
    {
        return match ($type) {
            EquipmentType::Sword => 'str',
            EquipmentType::Bow => 'dex',
            EquipmentType::Staff, EquipmentType::Mace => 'int',
            default => null,
        };
    }

    /** @return array<string, int> Whole percentage points. */
    private static function percentageLines(int $level, string $rarity, int $quality, ?EquipmentType $type, string $itemCode, ?string $attribute): array
    {
        [$core, $advanced] = match ($type) {
            EquipmentType::Sword => [['attack', 'speed', 'str', 'vit'], ['armor_penetration', 'crit', 'damage_boost', 'crit_damage']],
            EquipmentType::Warhammer => [['attack', 'str', 'vit'], ['armor_penetration']],
            EquipmentType::Bow => [['attack', 'speed', 'dex', 'agi'], ['armor_penetration', 'crit', 'crit_damage']],
            EquipmentType::Crossbow => [['attack', 'speed', 'dex', 'agi'], ['crit_damage']],
            EquipmentType::Staff => [['attack', 'speed', 'agi'], ['damage_boost', 'crit', 'crit_damage']],
            EquipmentType::Wand => [['speed'], ['damage_boost', 'crit', 'crit_damage']],
            EquipmentType::Mace => [['attack', 'speed', 'vit'], ['healing_done', 'damage_boost', 'crit', 'healing_done']],
            EquipmentType::Scepter => [['speed', 'vit'], ['healing_done']],
            EquipmentType::Heavy => [['max_hp', 'defense', 'vit'], ['damage_reduction']],
            EquipmentType::Leather => [['max_hp', 'defense', 'agi'], ['damage_reduction', 'crit', 'crit_damage', 'crit']],
            EquipmentType::Cloth => [['max_hp', 'magic_defense', 'agi'], ['damage_reduction', 'damage_boost', 'crit', 'crit_damage']],
            EquipmentType::Mail => [['max_hp', 'magic_defense', 'vit'], ['damage_reduction', 'healing_done']],
            EquipmentType::Signet => [['str', 'vit', 'defense'], ['damage_reduction', 'armor_penetration', 'crit_damage']],
            EquipmentType::Brooch => [['dex', 'agi', 'speed'], ['crit', 'crit_damage', 'armor_penetration']],
            EquipmentType::Focus => [['attack', 'agi', 'speed'], ['crit', 'crit_damage', 'damage_boost']],
            EquipmentType::Reliquary => [['vit', 'magic_defense', 'speed'], ['healing_done', 'damage_reduction', 'healing_done']],
            default => [['max_hp', 'attack', 'magic_defense', 'agi', 'vit'], ['damage_reduction', 'damage_boost', 'crit', 'crit_damage', 'healing_done', 'armor_penetration', 'crit', 'crit_damage']],
        };
        $suffix = $attribute === null ? null : '-'.$attribute;
        $baseCode = $suffix !== null && str_ends_with($itemCode, $suffix)
            ? substr($itemCode, 0, -strlen($suffix))
            : $itemCode;
        $seed = hash('sha256', $baseCode, true);
        $budget = max(1, intdiv(($level - 30) * $quality, 700)) + ($type?->isClassAccessory() ? 1 : 0);
        $stat = $core[ord($seed[0]) % count($core)];
        $lines = [$stat => $stat === 'speed' ? max(1, intdiv($budget, 2)) : $budget];
        if ($attribute !== null) {
            $roll = unpack('N', hash('sha256', $attribute.'-magnitude:'.$baseCode.$suffix, true))[1] % 100;
            $amount = match (true) {
                $level < 50 => $roll < 50 ? 1 : 2,
                $level < 60 => $roll < 50 ? 2 : 3,
                $rarity !== 'legendary' => $roll < 60 ? 3 : 4,
                default => $roll < 50 ? 3 : ($roll < 85 ? 4 : 5),
            };
            $lines = [$attribute => min($budget, $amount)];
        }
        if ($level >= 50) {
            $stat = $advanced[ord($seed[1]) % count($advanced)];
            $lines[$stat] = match ($stat) {
                'crit_damage', 'armor_penetration' => $budget * 2,
                'healing_done' => $budget,
                default => max(1, intdiv($budget, 2)),
            };
        }

        return $lines;
    }
}
