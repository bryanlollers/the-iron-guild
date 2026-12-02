<?php

namespace App\Game\Inventory;

use App\Game\Guild\GuildHall;
use App\Game\QuestDifficulty;
use App\Game\Roster\Progression;
use App\Game\WorldCatalog;

final class WorkshopCatalog
{
    public const BATCH_SIZES = [1, 2, 4, 8, 16, 32, 64];

    /** Raw materials consumed for each processed material produced. */
    public const PROCESS_INPUT_PER_OUTPUT = 2;

    private const RECIPES = [
        'common' => [1, 2, 2, 0, 15, 15],
        'uncommon' => [1, 3, 3, 0, 30, 25],
        'rare' => [10, 3, 4, 1, 60, 45],
        'epic' => [20, 4, 6, 2, 120, 75],
        'legendary' => [60, 6, 10, 4, 240, 125],
    ];

    // From, through, forge metal, wood, leather, fiber, and accessory material.
    private const BANDS = [
        [1, 2, 'iron', ['ashwood-timber', 'Ashwood Timber'], ['frontier-1-stock', 'Rough Hide'], ['flax-fiber', 'Flax Fiber'], ['frontier-1-relic', 'River Amber']],
        [3, 4, 'ember-iron', ['cinderwood', 'Cinderwood'], ['cinder-hide', 'Cinder Hide'], ['hemp-fiber', 'Hemp Fiber'], ['frontier-3-stock', 'Gravewax']],
        [5, 6, 'deepsteel', ['frostreed-timber', 'Frostreed Timber'], ['frostfen-hide', 'Frostfen Hide'], ['frontier-5-stock', 'Frostreed Fiber'], ['frontier-5-relic', 'Rimeglass']],
        [7, 8, 'stormsilver', ['stormwood', 'Stormwood'], ['stormhide', 'Stormhide'], ['frontier-7-stock', 'Moonweave Thread'], ['frontier-7-relic', 'Stormglass']],
        [9, 10, 'crownfall', ['highland-yew', 'Highland Yew'], ['highland-hide', 'Highland Hide'], ['crownfall-cloth', 'Crownfall Cloth'], ['frontier-9-relic', 'Crown Core']],
        [11, 20, 'fenward', ['fenwood', 'Fenwood'], ['marsh-hide', 'Marsh Hide'], ['reed-linen', 'Reed Linen'], ['frontier-11-relic', 'Fenward Amber']],
        [21, 30, 'silvervein', ['glassmere-yew', 'Glassmere Yew'], ['mirrorhide', 'Mirrorhide'], ['frontier-21-stock', 'Glass Silk'], ['frontier-21-relic', 'Mirror Pearl']],
        [31, 40, 'embersteel', ['cinder-oak', 'Cinder Oak'], ['kiln-hide', 'Kiln Hide'], ['emberweave', 'Emberweave'], ['frontier-31-relic', 'Kiln Heart']],
        [41, 50, 'starforged', ['rime-pine', 'Rime Pine'], ['glacier-hide', 'Glacier Hide'], ['rimespun-fiber', 'Rimespun Fiber'], ['frontier-41-relic', 'Glacier Opal']],
        [51, 60, 'crown', ['starfall-yew', 'Starfall Yew'], ['astral-hide', 'Astral Hide'], ['frontier-51-stock', 'Starweave'], ['frontier-51-relic', 'Astral Prism']],
    ];

    private const METALS = [
        'iron' => ['bog-iron', 'Bog Iron', 'Iron', 5],
        'ember-iron' => ['ember-iron-ore', 'Ember-Iron Ore', 'Ember-Iron', 6],
        'deepsteel' => ['deepsteel-ore', 'Deepsteel Ore', 'Deepsteel', 8],
        'stormsilver' => ['stormsilver-ore', 'Stormsilver Ore', 'Stormsilver', 8],
        'crownfall' => ['crownfall-ore', 'Crownfall Ore', 'Crownfall', 9],
        'fenward' => ['fenward-ore', 'Fenward Iron Ore', 'Fenward Iron', 10],
        'silvervein' => ['silvervein-ore', 'Silvervein Ore', 'Silvervein', 11],
        'embersteel' => ['embersteel-ore', 'Embersteel Ore', 'Embersteel', 14],
        'starforged' => ['starforged-ore', 'Starforged Ore', 'Starforged', 17],
        'crown' => ['crown-ore', 'Crown Ore', 'Crown', 20],
    ];

    private const ACCESSORY_MATERIALS = [
        'frontier-1-relic' => ['River Amber', 'Polished River Amber', 'Polish', 1],
        'frontier-3-stock' => ['Gravewax', 'Refined Gravewax', 'Refine', 3],
        'frontier-3-relic' => ['Ember Shard', 'Cut Ember Shard', 'Cut', 3],
        'frontier-5-relic' => ['Rimeglass', 'Cut Rimeglass', 'Cut', 5],
        'frontier-7-relic' => ['Stormglass', 'Faceted Stormglass', 'Facet', 7],
        'frontier-9-relic' => ['Crown Core', 'Tempered Crown Core', 'Temper', 9],
        'frontier-9-stock' => ['Starfall Fragment', 'Polished Starfall Fragment', 'Polish', 9],
        'frontier-11-relic' => ['Fenward Amber', 'Polished Fenward Amber', 'Polish', 11],
        'frontier-21-relic' => ['Mirror Pearl', 'Polished Mirror Pearl', 'Polish', 21],
        'frontier-31-relic' => ['Kiln Heart', 'Tempered Kiln Heart', 'Temper', 31],
        'frontier-41-relic' => ['Glacier Opal', 'Cut Glacier Opal', 'Cut', 41],
        'frontier-51-relic' => ['Astral Prism', 'Faceted Astral Prism', 'Facet', 51],
    ];

    private static function refinedAccessoryMaterial(string $raw): string
    {
        return "forge-$raw-refined";
    }

    public static function processing(): array
    {
        $recipes = [];
        foreach (self::BANDS as [$first, $last, $metal, $wood, $leather, $fiber]) {
            [$ore, $name, $ingotName, $minutes] = self::METALS[$metal];
            $recipe = [
                'material' => $ore, 'name' => $name,
                'output' => "forge-$metal-ingot", 'output_name' => $ingotName.' Ingot', 'method' => 'Smelt',
                'minimum_level' => $first, 'item_level' => $last, 'minutes' => $minutes,
            ];
            $recipes[$ore] = $recipe;
            $alternative = match ($metal) {
                'embersteel' => ['frontier-31-stock', 'Ember Steel'],
                'starforged' => ['frontier-41-stock', 'Frost Silver'],
                default => null,
            };
            if ($alternative !== null) {
                [$code, $label] = $alternative;
                $recipes[$code] = [...$recipe, 'material' => $code, 'name' => $label];
            }
            foreach ([
                [$wood, 'plank', str_replace(' Timber', '', $wood[1]).' Plank', 'Cut'],
                [$leather, 'leather', str_replace(' Hide', '', $leather[1]).' Leather', 'Tan'],
                [$fiber, 'cloth', 'Woven '.$fiber[1], 'Weave'],
            ] as [[$code, $label], $suffix, $outputName, $method]) {
                $recipes[$code] = [
                    'material' => $code, 'name' => $label, 'output' => "forge-$code-$suffix",
                    'output_name' => $outputName, 'method' => $method,
                    'minimum_level' => $first, 'item_level' => $last, 'minutes' => max(3, $minutes - 2),
                ];
            }
        }

        foreach (self::ACCESSORY_MATERIALS as $code => [$name, $outputName, $method, $minimum]) {
            $recipes[$code] = [
                'material' => $code, 'name' => $name,
                'output' => self::refinedAccessoryMaterial($code), 'output_name' => $outputName, 'method' => $method,
                'minimum_level' => $minimum, 'item_level' => self::band($minimum)[1], 'minutes' => 3,
            ];
        }

        return $recipes;
    }

    public static function newlyUnlockedRarities(int $hall): array
    {
        return array_keys(array_filter(self::RECIPES, static fn (array $recipe): bool => GuildHall::requiredLevelForQuest($recipe[0]) === $hall));
    }

    public static function materials(): array
    {
        $materials = array_column(WorldCatalog::read('materials'), null, 'code');
        foreach (self::BANDS as [$first, $last, $metal, $wood, $leather, $fiber, $charm]) {
            [$ore, $oreName, $metalName] = self::METALS[$metal];
            $rarity = $first >= 31 ? 'rare' : ($first >= 3 ? 'uncommon' : 'common');
            foreach ([$wood, $leather, $fiber, $charm, [$ore, $oreName], ["forge-$metal-ingot", $metalName.' Ingot']] as [$code, $name]) {
                $materials[$code] ??= self::material($code, $name, $first, $last, $rarity);
            }
        }
        foreach (self::processing() as $recipe) {
            $raw = $materials[$recipe['material']] ?? null;
            if ($raw !== null) {
                $code = $recipe['output'];
                $materials[$code] ??= self::material($code, $recipe['output_name'], $raw['source_level_min'], $raw['source_level_max'], $raw['rarity']);
                $materials[$recipe['material']]['item_level'] = $recipe['item_level'];
                $materials[$code]['item_level'] = $recipe['item_level'];
            }
        }
        foreach (WorldCatalog::read('dungeon_bosses') as $boss) {
            $catalyst = self::catalyst($boss);
            $materials[$catalyst['code']] = [...$catalyst, 'item_level' => $catalyst['source_level_min']];
        }

        $maxLevel = GuildHall::questCap(GuildHall::MAX_LEVEL);
        $materials[SiegeEquipment::SIGIL_CODE] = self::material(SiegeEquipment::SIGIL_CODE, SiegeEquipment::SIGIL_NAME, $maxLevel, $maxLevel, 'legendary')
            + ['item_level' => $maxLevel];

        return array_map(static fn (array $material): array => $material + ['item_level' => null], $materials);
    }

    public static function questMaterials(int $level, string $difficulty): array
    {
        [, , $metal, [$wood], [$leather], [$fiber], [$charm]] = self::band($level);
        $ore = self::METALS[$metal][0];

        return match ($difficulty) {
            QuestDifficulty::Easy->value => [$wood, $charm],
            QuestDifficulty::Normal->value => [$ore, $leather, $fiber],
            QuestDifficulty::Hard->value => [$ore, $wood],
        };
    }

    public static function catalyst(array $boss): array
    {
        $level = GuildHall::questCap($boss['hall']);

        return self::material('catalyst-'.$boss['code'], $boss['gear_prefix'].' Catalyst', $level, $level, 'rare');
    }

    private static function baseForgeGold(int $level, string $rarity): int
    {
        $baseGold = self::RECIPES[$rarity][5];
        $surchargePerLevel = match ($rarity) {
            'rare' => 10,
            'epic' => 20,
            'legendary' => 30,
            default => 0,
        };

        return $baseGold + $level * 3 + max(0, $level - 20) * $surchargePerLevel;
    }

    /** @return array{code: string, name: string} */
    public static function salvageMaterial(int $level, EquipmentType $type, string $itemCode): array
    {
        $materialLevel = max(1, min($level, Progression::MAX_LEVEL));
        [$code, $name] = self::equipmentMaterial(self::band($materialLevel), $type);
        $variant = self::charmVariant($materialLevel);
        if ($type === EquipmentType::Charm && $variant !== null && str_starts_with($itemCode, 'forge-')
            && str_ends_with($itemCode, '-'.$variant[0].'-charm')) {
            $code = $variant[2];
            $name = self::ACCESSORY_MATERIALS[$code][0];
        }

        return ['code' => $code, 'name' => $name];
    }

    public static function recipes(int $level): array
    {
        $hall = GuildHall::requiredLevelForQuest($level);
        $band = self::band($level);
        $catalyst = null;
        foreach (WorldCatalog::read('dungeon_bosses') as $boss) {
            if ($boss['hall'] <= $hall) {
                $catalyst = self::catalyst($boss)['code'];
            }
        }

        $recipes = [];
        $charmVariant = self::charmVariant($level);
        foreach (self::RECIPES as $rarity => [$minimum, $ingots, $quantity, $catalysts, $minutes]) {
            if ($level < $minimum || ($catalysts > 0 && $catalyst === null)) {
                continue;
            }
            $recipeGold = self::baseForgeGold($level, $rarity);
            foreach (EquipmentType::cases() as $type) {
                [, , $material] = self::equipmentMaterial($band, $type);
                $amount = in_array($type, EquipmentType::accessories(), true) ? $quantity : $ingots;
                $inputs = [$material => $amount];
                if ($catalysts > 0) {
                    $inputs[$catalyst] = $catalysts;
                }
                $item = EquipmentDrops::craftedDefinition($type, $level, $rarity);
                $recipes[$item['code']] = [
                    'item' => $item, 'inputs' => $inputs,
                    'gold' => $recipeGold, 'minutes' => $minutes,
                ];
                if ($type === EquipmentType::Charm && $charmVariant !== null) {
                    [$variant, $name, $ingredient] = $charmVariant;
                    $item['code'] = "forge-$level-$rarity-$variant-charm";
                    $mark = EquipmentNames::mark($level);
                    $quality = match ($rarity) {
                        'common' => '',
                        'uncommon' => 'Tempered ',
                        default => ucfirst($rarity).' ',
                    };
                    $item['name'] = "Guild-Forged $mark $quality$name";
                    unset($inputs[$material]);
                    $recipes[$item['code']] = [
                        'item' => $item, 'inputs' => [self::refinedAccessoryMaterial($ingredient) => $quantity] + $inputs,
                        'gold' => $recipeGold, 'minutes' => $minutes,
                    ];
                }
            }
        }

        return $recipes;
    }

    /** @return array{string, string, string} Raw code, raw name, and refined code. */
    private static function equipmentMaterial(array $band, EquipmentType $type): array
    {
        [, , $metal, [$wood, $woodName], [$leather, $leatherName], [$fiber, $fiberName], [$charm, $charmName]] = $band;
        [$ore, $oreName] = self::METALS[$metal];

        return match ($type) {
            EquipmentType::Sword, EquipmentType::Warhammer, EquipmentType::Mace, EquipmentType::Scepter,
            EquipmentType::Heavy, EquipmentType::Mail => [$ore, $oreName, "forge-$metal-ingot"],
            EquipmentType::Bow, EquipmentType::Crossbow, EquipmentType::Staff, EquipmentType::Wand => [$wood, $woodName, "forge-$wood-plank"],
            EquipmentType::Leather => [$leather, $leatherName, "forge-$leather-leather"],
            EquipmentType::Cloth => [$fiber, $fiberName, "forge-$fiber-cloth"],
            EquipmentType::Charm, EquipmentType::Signet, EquipmentType::Brooch,
            EquipmentType::Focus, EquipmentType::Reliquary => [$charm, $charmName, self::refinedAccessoryMaterial($charm)],
        };
    }

    private static function charmVariant(int $level): ?array
    {
        return match (true) {
            $level >= 3 && $level <= 4 => [
                'ember',
                'Ember Charm',
                'frontier-3-relic',
            ],
            $level >= 9 && $level <= 10 => [
                'starfall',
                'Starfall Charm',
                'frontier-9-stock',
            ],
            default => null,
        };
    }

    private static function band(int $level): array
    {
        foreach (self::BANDS as $band) {
            if ($level >= $band[0] && $level <= $band[1]) {
                return $band;
            }
        }

        throw new \LogicException('No crafting materials for this item level.');
    }

    private static function material(string $code, string $name, int $first, int $last, string $rarity): array
    {
        return ['code' => $code, 'name' => $name, 'rarity' => $rarity, 'source_level_min' => $first, 'source_level_max' => $last];
    }
}
