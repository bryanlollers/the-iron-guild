<?php

namespace App\Game\Inventory;

use App\Game\DungeonMode;
use App\Game\QuestDifficulty;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\Progression;

final class EquipmentDrops
{
    private const MIN_EPIC_QUEST_LEVEL = 20;

    private const WEIGHTS = [
        QuestDifficulty::Easy->value => ['common' => 75, 'uncommon' => 22, 'rare' => 3],
        QuestDifficulty::Normal->value => ['common' => 30, 'uncommon' => 50, 'rare' => 18, 'epic' => 2],
        QuestDifficulty::Hard->value => ['uncommon' => 35, 'rare' => 50, 'epic' => 15],
    ];

    public static function weights(int $level, string $difficulty): array
    {
        $weights = self::WEIGHTS[$difficulty];
        if ($difficulty === QuestDifficulty::Easy->value && $level >= self::MIN_EPIC_QUEST_LEVEL) {
            $weights['epic'] = 2;
            $weights['common'] -= $weights['epic'];
        }
        if ($difficulty === QuestDifficulty::Hard->value && $level === Progression::MAX_LEVEL) {
            $weights['rare'] = 48;
            $weights['epic'] = 17;
        }

        foreach (['epic' => [self::MIN_EPIC_QUEST_LEVEL, 'rare'], 'rare' => [4, 'uncommon']] as $rarity => [$minimum, $fallback]) {
            if ($level < $minimum && isset($weights[$rarity])) {
                $weights[$fallback] += $weights[$rarity];
                unset($weights[$rarity]);
            }
        }

        return $weights;
    }

    public static function forQuest(array $quest, array &$items): array
    {
        $level = $quest['suggested_level'];
        $difficulty = $quest['difficulty'];
        [$slot, $types] = match ($difficulty) {
            QuestDifficulty::Easy->value => [EquipmentSlot::Accessory->value, EquipmentType::accessories()],
            QuestDifficulty::Normal->value => [EquipmentSlot::Body->value, self::armor()],
            QuestDifficulty::Hard->value => [EquipmentSlot::Weapon->value, self::weapons()],
        };

        return self::pool($level, $difficulty, self::weights($level, $difficulty), $quest['equipment_drops'], $types, $items, $slot);
    }

    public static function forRaid(int $level, array $weights, array $boss, array &$items): array
    {
        $types = [...self::weapons(), ...self::armor(), ...EquipmentType::accessories()];

        return self::pool($level, QuestDifficulty::Hard->value, $weights, [], $types, $items, raid: $boss);
    }

    public static function craftedDefinition(EquipmentType $type, int $level, string $rarity): array
    {
        $item = self::definition($type, $level, $level, $rarity, null);
        $item['code'] = "forge-$level-$rarity-{$type->value}";
        $item['name'] = $rarity === 'rare'
            ? 'Guildwrought '.str_replace(' Runewrought ', ' ', $item['name'])
            : 'Guild-Forged '.$item['name'];

        return $item;
    }

    private static function pool(int $level, string $difficulty, array $weights, array $catalogDrops, array $types, array &$items, ?string $slot = null, ?array $raid = null): array
    {
        [$low, $high] = match ($difficulty) {
            QuestDifficulty::Easy->value => [-3, 0],
            QuestDifficulty::Normal->value => [-2, 1],
            QuestDifficulty::Hard->value => [-1, 2],
        };
        $maxItemLevel = $raid === null ? $level : min(Progression::MAX_LEVEL, $level + $high);
        $drops = [];
        $alternateWeaponTypes = [
            EquipmentType::Sword->value => EquipmentType::Warhammer,
            EquipmentType::Bow->value => EquipmentType::Crossbow,
            EquipmentType::Staff->value => EquipmentType::Wand,
            EquipmentType::Mace->value => EquipmentType::Scepter,
        ];
        foreach (array_keys($weights) as $rarity) {
            $rarityOffset = match ($rarity) {
                'common' => $low,
                'uncommon' => $low + 1,
                'rare' => $low + 2,
                default => $high,
            };
            $itemLevel = min($maxItemLevel, max(1, $level + $rarityOffset));
            $group = [];
            $curatedWeapons = [];
            foreach ($catalogDrops as $base) {
                $item = $items[$base['code']];
                if ($item['rarity'] === $rarity && $item['item_level'] >= max(1, $level + $low)
                    && $item['item_level'] <= $maxItemLevel && $item['minimum_level'] <= $level
                    && $item['slot'] === $slot) {
                    if ($slot === EquipmentSlot::Weapon->value) {
                        $curatedWeapons[$item['item_level']][$item['minimum_level']][$item['equipment_type']] = $item;
                    } else {
                        $group[$item['code']] = $item;
                    }
                }
            }
            foreach ($curatedWeapons as $curatedLevel => $requirements) {
                foreach ($requirements as $required => $weapons) {
                    foreach (self::weapons() as $primary) {
                        $alternate = $alternateWeaponTypes[$primary->value];
                        $item = $weapons[$primary->value] ?? self::contractWeapon($primary, $curatedLevel, $required, $rarity);
                        $other = $weapons[$alternate->value] ?? self::contractWeapon($alternate, $curatedLevel, $required, $rarity);
                        $items[$item['code']] ??= $item;
                        $items[$other['code']] ??= $other;
                        $group[$item['code']] = [...$item, 'weapon_alternative' => self::dropDetails($other)];
                    }
                }
            }
            $levels = $difficulty === QuestDifficulty::Easy->value && $level === Progression::MAX_LEVEL && $rarity === 'rare'
                ? [$itemLevel, $level]
                : [$itemLevel];
            foreach ($levels as $dropLevel) {
                foreach ($types as $type) {
                    $item = self::definition($type, $dropLevel, min($level, $dropLevel), $rarity, $raid);
                    $items[$item['code']] ??= $item;
                    if (isset($alternateWeaponTypes[$type->value])) {
                        $alternate = self::definition($alternateWeaponTypes[$type->value], $dropLevel, min($level, $dropLevel), $rarity, $raid);
                        $items[$alternate['code']] ??= $alternate;
                        $item['weapon_alternative'] = self::dropDetails($alternate);
                    }
                    $group[$item['code']] = $item;
                }
            }
            foreach ($group as $item) {
                $drop = self::dropDetails($item);
                if (isset($item['weapon_alternative'])) {
                    $drop['weapon_alternative'] = $item['weapon_alternative'];
                }
                $drops[] = $drop;
            }
        }

        return ['rarity_weights' => $weights, 'equipment' => $drops];
    }

    private static function dropDetails(array $item): array
    {
        $type = EquipmentType::tryFrom($item['equipment_type'] ?? '');
        $isRaid = $item['raid_code'] !== null;
        $rarity = EquipmentStats::rarity($item['rarity'], $item['item_level'], $item['minimum_level'], raid: $isRaid);

        return [
            ...array_intersect_key($item, array_flip(['code', 'name', 'rarity', 'slot', 'item_level', 'minimum_level', 'raid_code'])),
            'allowed_classes' => array_map(static fn (AdventurerClass $class): string => $class->value, $type?->classes() ?? []),
            'combat_bonuses' => EquipmentStats::calculate($item['item_level'], $rarity, $item['slot'], $type, raid: $isRaid, itemCode: $item['code']),
        ];
    }

    private static function weapons(): array
    {
        return [EquipmentType::Sword, EquipmentType::Bow, EquipmentType::Staff, EquipmentType::Mace];
    }

    private static function contractWeapon(EquipmentType $type, int $level, int $required, string $rarity): array
    {
        $item = self::definition($type, $level, $required, $rarity, null);
        $item['code'] = 'contract-'.$item['code'];
        $item['name'] = 'Contract '.$item['name'];

        return $item;
    }

    private static function armor(): array
    {
        return [EquipmentType::Heavy, EquipmentType::Leather, EquipmentType::Cloth, EquipmentType::Mail];
    }

    private static function definition(EquipmentType $type, int $level, int $required, string $rarity, ?array $raid): array
    {
        $slot = $type->slot()->value;
        $title = match ($type) {
            EquipmentType::Heavy => 'Plate',
            EquipmentType::Leather => 'Leathers',
            EquipmentType::Cloth => 'Robes',
            EquipmentType::Mail => 'Mail',
            EquipmentType::Charm => 'Seal',
            default => ucfirst($type->value),
        };
        $prefix = match ($rarity) {
            'common' => 'Trail',
            'uncommon' => 'Vanguard',
            'rare' => 'Runewrought',
            'epic' => 'Relic',
            'legendary' => 'Iron Crown',
        };
        if ($raid === null) {
            $pattern = EquipmentNames::pattern($level, includeMark: $rarity !== 'legendary' || EquipmentNames::mark($level) !== 'Crown');
            $fit = match ($level - $required) {
                1 => ' Fitted',
                2 => ' Light-Fit',
                default => '',
            };
            $name = (EquipmentNames::starter($level, $rarity) ?? "$pattern $prefix").$fit;
        } else {
            $name = "{$raid['gear_prefix']} $prefix";
            $level = $raid['code'] === 'hollow-sovereign-hard' && $rarity === 'legendary'
                ? EquipmentStats::MAX_RAID_ITEM_LEVEL
                : $level + EquipmentStats::RAID_ITEM_LEVEL_BONUS;
        }
        $stats = EquipmentStats::calculate($level, $rarity, $slot, $type);

        return [
            'code' => $raid === null ? "gear-$level-$required-$rarity-{$type->value}" :
                'raid-'.$raid['hall'].(DungeonMode::isHardCode($raid['code']) ? DungeonMode::HARD_CODE_SUFFIX : '')."-$rarity-{$type->value}",
            'name' => "$name $title",
            'raid_code' => $raid === null ? null : 'raid-'.$raid['code'],
            'equipment_type' => $type->value,
            'slot' => $slot,
            'item_level' => $level,
            'minimum_level' => $required,
            'rarity' => $rarity,
            // Keep the current expedition rules playable until the combat ruleset switches.
            'max_hp' => $slot === EquipmentSlot::Weapon->value ? 0 : 2 + intdiv($level, 3),
            'power' => intdiv($stats['weapon_damage'], 2),
            'armor' => intdiv($stats['defense'], 2),
        ];
    }
}
