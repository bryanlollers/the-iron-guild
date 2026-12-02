<?php

namespace App\Game;

use App\Game\Inventory\EquipmentNames;
use App\Game\Inventory\EquipmentSlot;
use App\Game\Inventory\EquipmentType;
use App\Game\Roster\Progression;

final class FrontierCatalog
{
    private const REGIONS = [
        [1, 2, 'Lantern March', 'Highway Scout', 'Bridge Warden', 'Rough Hide', 'River Amber'],
        [3, 4, 'Cinder March', 'Cinder Prowler', 'Cinder Guard', 'Gravewax', 'Ember Shard'],
        [5, 6, 'Frostfen Reach', 'Frostfen Tracker', 'Rime Guard', 'Frostreed Fiber', 'Rimeglass'],
        [7, 8, 'Stormglass Moor', 'Veil Strider', 'Storm Sentinel', 'Moonweave Thread', 'Stormglass'],
        [9, 10, 'Crownfall Heights', 'Shard Prowler', 'Vault Guard', 'Starfall Fragment', 'Crown Core'],
        [11, 20, 'Fenward', 'Reed Stalker', 'Mirebound Guard', 'Bog Iron', 'Fenward Amber'],
        [21, 30, 'Glassmere', 'Glass Jackal', 'Mirror Knight', 'Glass Silk', 'Mirror Pearl'],
        [31, 40, 'Ember March', 'Ash Hound', 'Kiln Warden', 'Ember Steel', 'Kiln Heart'],
        [41, 50, 'Frostgate', 'Rime Prowler', 'Glacier Guard', 'Frost Silver', 'Glacier Opal'],
        [51, 60, 'Starfall Reach', 'Void Skirmisher', 'Astral Watcher', 'Starweave', 'Astral Prism'],
    ];

    private const GEAR = [
        'sword' => 'Sword', 'bow' => 'Bow', 'crossbow' => 'Crossbow',
        'staff' => 'Staff', 'mace' => 'Mace', 'heavy' => 'Plate',
        'leather' => 'Leathers', 'cloth' => 'Robes', 'mail' => 'Mail',
        'charm' => 'Seal',
    ];

    /**
     * @param  array<string, array{title: string, briefing: string}>  $questText
     */
    public static function build(array $questText): array
    {
        $quests = $enemies = $items = $materials = [];

        foreach (self::REGIONS as [$start, $end, $place, $scout, $guard, $material, $relic]) {
            $end = min($end, Progression::MAX_LEVEL);

            if ($start !== 11) {
                $materials[] = self::material(
                    "frontier-$start-stock",
                    $material,
                    'uncommon',
                    $start,
                    $end
                );
            }

            $materials[] = self::material(
                "frontier-$start-relic",
                $relic,
                $start < 41 ? 'rare' : 'epic',
                $start,
                $end
            );

            for ($level = $start; $level <= $end; $level++) {
                $tier = $level === Progression::MAX_LEVEL
                    ? $level
                    : $start + 5 * intdiv($level - $start, 5);

                foreach (QuestDifficulty::values() as $rank => $difficulty) {
                    if ($level === $tier) {
                        array_push(
                            $items,
                            ...self::gear($place, $tier, $rank)
                        );
                    }

                    $encounter = "frontier-$level-$difficulty";

                    $enemies[] = self::enemy(
                        "$encounter-scout",
                        $scout,
                        $place,
                        $level,
                        $rank,
                        false
                    );

                    $enemies[] = self::enemy(
                        "$encounter-guard",
                        $guard,
                        $place,
                        $level,
                        $rank,
                        true
                    );

                    $quests[] = self::quest(
                        $encounter,
                        $questText[$encounter],
                        $level,
                        $tier,
                        $start,
                        $difficulty,
                        $rank
                    );
                }
            }
        }

        return compact('quests', 'enemies', 'items', 'materials');
    }

    private static function material(string $code, string $name, string $rarity, int $first, int $last): array
    {
        return ['code' => $code, 'name' => $name, 'rarity' => $rarity, 'source_level_min' => $first, 'source_level_max' => $last];
    }

    private static function gear(string $place, int $tier, int $rank): array
    {
        if ($tier === Progression::MAX_LEVEL && $rank === 2) {
            return [];
        }

        $rarity = match ($rank) {
            0 => 'common',
            1 => $tier < 31 ? 'uncommon' : 'rare',
            2 => $tier < 31 ? 'rare' : 'epic',
        };
        $grade = ['Trail', 'Vanguard', 'Relic'][$rank];
        $mark = EquipmentNames::mark($tier);
        $gear = [];
        foreach (self::GEAR as $type => $name) {
            $slot = EquipmentType::from($type)->slot()->value;
            $gear[] = [
                'code' => "frontier-$tier-$rank-$type",
                'name' => "$place $grade $name of the $mark",
                'slot' => $slot,
                'equipment_type' => $type,
                'minimum_level' => $tier,
                'rarity' => $rarity,
                'max_hp' => $slot === EquipmentSlot::Body->value ? 8 + intdiv($tier, 2) + 4 * $rank : ($slot === EquipmentSlot::Accessory->value ? 4 + intdiv($tier, 3) + 2 * $rank : 0),
                'power' => $slot === EquipmentSlot::Weapon->value ? 4 + intdiv($tier, 2) + 3 * $rank : ($slot === EquipmentSlot::Accessory->value ? 2 + intdiv($tier, 8) + $rank : 0),
                'armor' => $slot === EquipmentSlot::Body->value ? 2 + intdiv($tier, 4) + $rank + match ($type) {
                    'heavy' => 3, 'mail' => 2, 'leather' => 1, default => 0
                } : 0,
            ];
        }

        return $gear;
    }

    private static function enemy(string $code, string $name, string $region, int $level, int $rank, bool $guard): array
    {
        return [
            'code' => $code, 'name' => $name, 'region' => $region, 'level' => $level,
            'role' => $guard ? 'guard' : 'skirmisher',
            'max_hp' => ($guard ? 35 : 18) + ($guard ? 5 : 4) * $level + $rank * (5 + $level),
            'power' => 7 + 2 * $level + $rank * (2 + intdiv($level, 5)) + ($guard ? 2 : 0),
            'armor' => intdiv($level * 3, 4) + $rank + ($guard ? 4 : 0),
            'speed' => $guard ? 4 : 7,
        ];
    }

    /** @param array{title: string, briefing: string} $text */
    private static function quest(string $code, array $text, int $level, int $tier, int $start, string $difficulty, int $rank): array
    {
        $formation = match ($difficulty) {
            QuestDifficulty::Easy->value => ["$code-scout", "$code-scout"],
            QuestDifficulty::Normal->value => ["$code-guard", "$code-scout", "$code-scout"],
            QuestDifficulty::Hard->value => ["$code-guard", "$code-scout", "$code-guard", "$code-scout"],
        };
        $distance = $level - 11;
        $baseDuration = max(60, 1200 + 180 * $distance);
        $rewardMultiplier = [10, 17, 26][$rank];
        $stock = $start === 11 ? ($difficulty === QuestDifficulty::Easy->value ? 'fenwood' : 'fenward-ore') : "frontier-$start-stock";
        $materials = [['code' => $stock, 'min' => 2 + $rank, 'max' => 4 + 2 * $rank]];
        if ($rank > 0) {
            $materials[] = ['code' => "frontier-$start-relic", 'min' => 1, 'max' => $rank];
        }

        return [
            'code' => $code, 'title' => $text['title'], 'briefing' => $text['briefing'],
            'difficulty' => $difficulty, 'suggested_level' => $level,
            'duration_seconds' => intdiv($baseDuration * [10, 16, 24][$rank], 10),
            'victory_gold' => intdiv($baseDuration * (1300 + 22 * $distance) * $rewardMultiplier, 36000),
            'victory_xp_per_member' => intdiv($baseDuration * (1300 + 10 * $distance) * $rewardMultiplier, 36000),
            'enemies' => $formation, 'material_drops' => $materials,
            // Curated Seals are not quest drops; easy-quest charms come from the generated equipment pool.
            'equipment_drops' => $tier === Progression::MAX_LEVEL && $rank === 2 ? [] : array_map(static fn (string $type): array => [
                'code' => "frontier-$tier-$rank-$type", 'weight' => 10,
            ], array_keys(array_filter(self::GEAR, static fn (string $type): bool => EquipmentType::from($type)->slot() !== EquipmentSlot::Accessory, ARRAY_FILTER_USE_KEY))),
        ];
    }
}
