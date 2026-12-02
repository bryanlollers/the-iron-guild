<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatPower;
use App\Game\Combat\CombatRules;
use App\Game\Combat\Fighter;
use App\Game\Inventory\EquipmentDrops;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Game\Inventory\QuestLoot;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use PHPUnit\Framework\TestCase;

final class EquipmentStatsTest extends TestCase
{
    public function test_level_65_raid_legendaries_upgrade_epic_lines_and_restore_the_third_attribute(): void
    {
        foreach (EquipmentType::cases() as $type) {
            $slot = match ($type) {
                EquipmentType::Heavy, EquipmentType::Mail, EquipmentType::Leather, EquipmentType::Cloth => 'body',
                default => in_array($type, EquipmentType::accessories(), true) ? 'accessory' : 'weapon',
            };
            $epic = EquipmentStats::calculate(65, 'epic', $slot, $type, raid: true, itemCode: 'raid-30-epic-'.$type->value);
            $legendary = EquipmentStats::calculate(65, 'legendary', $slot, $type, raid: true, itemCode: 'raid-30-legendary-'.$type->value);
            $original = EquipmentStats::calculate(65, 'legendary', $slot, $type);
            $this->assertSame(array_keys($original['attributes']), array_keys($legendary['attributes']), $type->value);
            $this->assertSame(array_slice($original['attributes'], 2, 1), array_slice($legendary['attributes'], 2, 1), $type->value);
            foreach ($epic['attributes'] as $stat => $amount) {
                $this->assertGreaterThanOrEqual($amount, $legendary['attributes'][$stat], $type->value);
            }
            $this->assertSame(array_keys($epic['percentages']), array_keys($legendary['percentages']), $type->value);
            foreach ($epic['percentages'] as $stat => $amount) {
                $this->assertGreaterThanOrEqual($amount, $legendary['percentages'][$stat], $type->value);
            }
            foreach (['max_hp', 'defense', 'magic_defense', 'weapon_damage'] as $stat) {
                $this->assertGreaterThanOrEqual($epic[$stat], $legendary[$stat], $type->value);
            }
            if ($slot === 'weapon') {
                $this->assertSame(89, $legendary['weapon_damage']);
            }
            $legendary70 = EquipmentStats::calculate(70, 'legendary', $slot, $type, raid: true, itemCode: 'raid-30-hard-legendary-'.$type->value);
            foreach (['attributes', 'percentages'] as $section) {
                $this->assertSame(array_keys($legendary[$section]), array_keys($legendary70[$section]), $type->value);
                foreach ($legendary[$section] as $stat => $amount) {
                    $this->assertGreaterThanOrEqual($amount, $legendary70[$section][$stat], $type->value);
                }
            }
            foreach (['max_hp', 'defense', 'magic_defense', 'weapon_damage'] as $stat) {
                $this->assertGreaterThanOrEqual($legendary[$stat], $legendary70[$stat], $type->value);
            }
            if ($slot === 'weapon') {
                $this->assertSame(95, $legendary70['weapon_damage']);
            }
        }
    }

    public function test_weapon_types_share_base_damage_at_matching_item_levels_and_rarities(): void
    {
        $types = [
            EquipmentType::Sword, EquipmentType::Warhammer, EquipmentType::Bow, EquipmentType::Crossbow,
            EquipmentType::Staff, EquipmentType::Wand, EquipmentType::Mace, EquipmentType::Scepter,
        ];
        foreach ([1, 17, 40, 50, 60] as $level) {
            foreach (['common', 'uncommon', 'rare', 'epic', 'legendary'] as $rarity) {
                foreach ([false, true] as $raid) {
                    $expected = EquipmentStats::calculate($level, $rarity, 'weapon', EquipmentType::Sword, raid: $raid)['weapon_damage'];
                    foreach ($types as $type) {
                        $this->assertSame($expected, EquipmentStats::calculate($level, $rarity, 'weapon', $type, raid: $raid)['weapon_damage']);
                    }
                }
            }
        }
    }

    public function test_quest_weapon_alternatives_preserve_class_rarity_and_level(): void
    {
        $items = [];
        $pool = EquipmentDrops::forQuest(['suggested_level' => 60, 'difficulty' => 'hard', 'equipment_drops' => []], $items);
        $alternatives = array_column($pool['equipment'], 'weapon_alternative');
        $this->assertCount(12, $alternatives);
        foreach ($pool['equipment'] as $base) {
            $alternative = $base['weapon_alternative'];
            foreach (['allowed_classes', 'rarity', 'item_level', 'minimum_level'] as $field) {
                $this->assertSame($base[$field], $alternative[$field]);
            }
            $this->assertArrayHasKey($alternative['code'], $items);
        }

        $table = ['version' => 2, 'materials' => [], ...$pool];
        $original = [...$table, 'equipment' => array_map(static fn (array $item): array => array_diff_key($item, ['weapon_alternative' => true]), $pool['equipment'])];
        $loot = new QuestLoot;
        $rolled = [];
        for ($seed = 0; $seed < 4096; $seed++) {
            $before = $loot->roll($original, (string) $seed)['item'];
            $after = $loot->roll($table, (string) $seed)['item'];
            $this->assertSame($before['allowed_classes'], $after['allowed_classes']);
            $this->assertSame($before['rarity'], $after['rarity']);
            $rolled[$after['code']] = true;
        }
        foreach ($alternatives as $alternative) {
            $this->assertArrayHasKey($alternative['code'], $rolled);
        }
    }

    public function test_existing_codes_use_revised_weapon_roles_and_keep_unrelated_stats(): void
    {
        $fixtures = [
            ['gear-39-39-epic-staff', 39, 'epic', EquipmentType::Staff, 'weapon', ['int' => 10, 'agi' => 5], [53, 0, 0, 0], []],
            ['gear-40-40-rare-staff', 40, 'rare', EquipmentType::Staff, 'weapon', ['int' => 9, 'agi' => 4], [52, 0, 0, 0], ['int' => 1]],
            ['gear-50-50-epic-mace', 50, 'epic', EquipmentType::Mace, 'weapon', ['int' => 13, 'vit' => 6], [66, 0, 0, 0], ['int' => 2, 'crit' => 2]],
            ['forge-60-legendary-staff', 60, 'legendary', EquipmentType::Staff, 'weapon', ['int' => 8, 'agi' => 10, 'vit' => 8], [83, 0, 0, 0], ['int' => 4, 'crit_damage' => 16]],
            ['gear-50-50-epic-sword', 50, 'epic', EquipmentType::Sword, 'weapon', ['str' => 13, 'vit' => 6], [66, 0, 0, 0], ['str' => 3, 'armor_penetration' => 8]],
        ];
        foreach ($fixtures as [$code, $level, $rarity, $type, $slot, $attributes, $flat, $percentages]) {
            $expected = ['attributes' => $attributes, ...array_combine(['weapon_damage', 'defense', 'magic_defense', 'max_hp'], $flat)];
            if ($percentages !== []) {
                $expected['percentages'] = $percentages;
            }
            $this->assertSame($expected, EquipmentStats::calculate($level, $rarity, $slot, $type,
                raid: str_starts_with($code, 'raid-'), crafted: str_starts_with($code, 'forge-'), itemCode: $code));
        }
        $scepter = EquipmentStats::calculate(50, 'epic', 'weapon', EquipmentType::Scepter, itemCode: 'gear-50-50-epic-scepter');

        $this->assertSame(4, $scepter['speed']);
        $this->assertSame(['healing_done' => 4], $scepter['percentages']);
    }

    public function test_weapon_core_lines_obey_eligibility_budgets_and_tier_distributions(): void
    {
        foreach ([[39, 'epic', EquipmentType::Staff], [40, 'uncommon', EquipmentType::Mace], [60, 'epic', EquipmentType::Wand], [50, 'epic', EquipmentType::Scepter]] as [$level, $rarity, $type]) {
            $stats = EquipmentStats::calculate($level, $rarity, 'weapon', $type, itemCode: "forge-$level-$rarity-{$type->value}");
            $this->assertArrayNotHasKey('int', $stats['percentages'] ?? []);
        }
        foreach ([[40, 'rare', [1 => 1.0]], [40, 'epic', [1 => .5, 2 => .5]], [49, 'rare', [1 => .5, 2 => .5]], [50, 'rare', [2 => .5, 3 => .5]], [59, 'epic', [2 => .5, 3 => .5]], [60, 'rare', [3 => .6, 4 => .4]], [60, 'epic', [3 => .6, 4 => .4]], [60, 'legendary', [3 => .5, 4 => .35, 5 => .15]]] as [$level, $rarity, $expected]) {
            $counts = array_fill_keys(array_keys($expected), 0);
            foreach (range(1, 3000) as $index) {
                $type = $index % 2 ? EquipmentType::Staff : EquipmentType::Mace;
                $code = "trial-$rarity-$level-{$type->value}-$index";
                $base = EquipmentStats::calculate($level, $rarity, 'weapon', $type, itemCode: $code);
                $variant = EquipmentStats::calculate($level, $rarity, 'weapon', $type, itemCode: "$code-int");
                $lines = $base['percentages'];
                $this->assertArrayHasKey($lines['int'], $counts);
                $counts[$lines['int']]++;
                $this->assertCount($level >= 50 ? 2 : 1, $lines);
                if ($index === 1) {
                    $this->assertSame($base, $variant);
                }
            }
            foreach ($expected as $amount => $ratio) {
                $this->assertEqualsWithDelta($ratio, $counts[$amount] / 3000, .035);
            }
        }
    }

    public function test_int_loot_substitution_preserves_base_item_and_rarity_selection_per_seed(): void
    {
        $loot = new QuestLoot;
        $table = ['version' => 2, 'materials' => [], 'rarity_weights' => ['rare' => 60, 'epic' => 40], 'equipment' => []];
        foreach (['rare', 'epic'] as $rarity) {
            foreach (range(1, 90) as $index) {
                $type = $index % 2 ? EquipmentType::Staff : EquipmentType::Mace;
                $code = "$rarity-{$type->value}-$index";
                $core = ['attack', 'cast_speed', 'attribute'][$index % 3];
                $table['equipment'][] = ['code' => $code, 'rarity' => $rarity, 'core' => $core,
                    'int_variant' => ['code' => "$code-int", 'rarity' => $rarity, 'core' => 'int']];
            }
            $table['equipment'][] = ['code' => "$rarity-sword", 'rarity' => $rarity, 'core' => 'sword'];
        }
        $legacy = $table;
        $legacy['equipment'] = array_map(static fn (array $item): array => array_diff_key($item, ['int_variant' => true]), $table['equipment']);
        $counts = array_fill_keys(['int', 'attack', 'cast_speed', 'attribute'], 0);
        foreach (range(1, 15000) as $index) {
            $seed = hash('sha256', "int-drop:$index", true);
            $before = $loot->roll($legacy, $seed)['item'];
            $after = $loot->roll($table, $seed)['item'];
            $this->assertSame($before['rarity'], $after['rarity']);
            $this->assertSame($before['code'], str_ends_with($after['code'], '-int') ? substr($after['code'], 0, -4) : $after['code']);
            if ($after['core'] !== 'sword') {
                $counts[$after['core']]++;
            }
        }
        $this->assertEqualsWithDelta(.2, $counts['int'] / array_sum($counts), .02);
        foreach (['attack', 'cast_speed', 'attribute'] as $core) {
            $this->assertEqualsWithDelta(.8 / 3, $counts[$core] / array_sum($counts), .045);
        }
    }

    public function test_int_uses_the_flat_attribute_total_and_existing_caster_formulas(): void
    {
        foreach ([40, 50, 60] as $level) {
            foreach ([AdventurerClass::Mage, AdventurerClass::Cleric] as $class) {
                $mage = $class === AdventurerClass::Mage;
                $gear = EquipmentStats::calculate($level, 'epic', 'weapon', $mage ? EquipmentType::Staff : EquipmentType::Mace);
                $gear['attributes']['int'] += 23;
                $traits = ['attribute-int-epic'];
                $base = CharacterAttributes::profile($class, $level, $traits, [$gear, $gear], research: ['int' => 4], specialRecruit: true);
                $gear['percentages'] = ['int' => 3];
                $boosted = CharacterAttributes::profile($class, $level, $traits, [$gear, $gear], research: ['int' => 4], specialRecruit: true);
                $int = intdiv($base['attributes']['int'] * 106, 100);
                $this->assertSame($int, $boosted['attributes']['int']);
                $this->assertSame(2 * $gear['weapon_damage'] + intdiv($int * ($mage ? 55 : 45), 100), $boosted['derived']['attack']);
                $this->assertSame(intdiv($int, 4), $boosted['derived']['magic_defense']);
                $this->assertSame(8 + 3 * $int, $boosted['derived']['max_mp']);
                if (! $mage) {
                    $this->assertSame($boosted['derived']['attack'], $boosted['derived']['healing']);
                }
                $this->assertSame($base['derived']['action_speed'], $boosted['derived']['action_speed']);
                $this->assertSame(array_column($base['skills'], 'cooldown'), array_column($boosted['skills'], 'cooldown'));
                $this->assertSame(intdiv($boosted['derived']['max_mp'] * 14 * ($mage ? ($level === 40 ? 93 : 90) : 100) + 9999, 10000), $boosted['skills'][0]['mp_cost']);
                $this->assertGreaterThan(CombatPower::score($class, $level, $base), CombatPower::score($class, $level, $boosted));
            }
        }
    }

    public function test_high_tier_lines_unlock_by_item_level_and_vary_by_definition(): void
    {
        $bonuses = static fn (int $level, string $code): array => EquipmentStats::calculate($level, 'epic', 'weapon', EquipmentType::Sword, itemCode: $code)['percentages'] ?? [];
        $this->assertSame([], $bonuses(39, 'sword'));
        $this->assertCount(1, $bonuses(40, 'sword'));
        $this->assertCount(1, $bonuses(49, 'sword'));
        $this->assertCount(2, $bonuses(50, 'sword'));
        $this->assertSame($bonuses(50, 'sword'), $bonuses(50, 'sword'));
        $variants = array_map(static fn (int $index): string => array_key_first($bonuses(40, "sword-$index")), range(1, 24));
        $this->assertSame(['str'], array_values(array_unique($variants)));
    }

    public function test_equipment_percentages_scale_attributes_and_stack_additively(): void
    {
        $base = EquipmentStats::calculate(50, 'rare', 'accessory', EquipmentType::Charm);
        $standard = CharacterAttributes::profile(AdventurerClass::Ranger, 50, [], [$base, $base]);
        $item = [...$base, 'percentages' => ['dex' => 10, 'crit' => 3, 'crit_damage' => 7, 'damage_reduction' => 20]];
        $boosted = CharacterAttributes::profile(AdventurerClass::Ranger, 50, [], [$item, $item]);

        $this->assertSame(intdiv($standard['attributes']['dex'] * 120, 100), $boosted['attributes']['dex']);
        $this->assertGreaterThan($standard['derived']['attack'], $boosted['derived']['attack']);
        $this->assertSame($standard['derived']['crit'] + 6, $boosted['derived']['crit']);
        $this->assertSame($standard['derived']['crit_damage'] + 14, $boosted['derived']['crit_damage']);
        $this->assertSame(30, $boosted['derived']['damage_reduction']);
    }

    public function test_integer_defense_rating_preserves_damage_from_a_fractional_snapshot(): void
    {
        $attacker = new Fighter(new Combatant('Raider', 50, 50, 0, 4, null, ['dex' => 10]), 1, false, 'Raider');
        $old = new Fighter(new Combatant('Old defender', 50, 1, 5.5, 4, null, ['level' => 2, 'evasion' => 200]), 1, true, 'Old defender');
        $new = new Fighter(new Combatant('New defender', 50, 1, 55, 4, null, [
            'level' => 2, 'evasion' => 200, 'defense_scale' => 10,
        ]), 1, true, 'New defender');
        for ($index = 0; $index < 32; $index++) {
            $seed = str_repeat('r', 32);
            $this->assertSame(
                CombatRules::attack($attacker, $old, $seed, $index),
                CombatRules::attack($attacker, $new, $seed, $index),
            );
        }
    }

    public function test_watch_plate_improves_defense_over_patrol_plate(): void
    {
        $patrol = EquipmentStats::calculate(2, 'uncommon', 'body', EquipmentType::Heavy);
        $watch = EquipmentStats::calculate(3, 'uncommon', 'body', EquipmentType::Heavy);

        $this->assertSame(5, $patrol['defense']);
        $this->assertSame(6, $watch['defense']);
        $this->assertSame($patrol['attributes'], $watch['attributes']);
    }

    public function test_each_equipment_type_improves_with_item_level_within_a_rarity(): void
    {
        foreach (EquipmentType::cases() as $type) {
            [$slot, $field] = match ($type) {
                EquipmentType::Heavy, EquipmentType::Leather, EquipmentType::Cloth, EquipmentType::Mail => ['body', 'defense'],
                EquipmentType::Charm, EquipmentType::Signet, EquipmentType::Brooch,
                EquipmentType::Focus, EquipmentType::Reliquary => ['accessory', 'max_hp'],
                default => ['weapon', 'weapon_damage'],
            };
            foreach (['common', 'uncommon', 'rare', 'epic'] as $rarity) {
                $previous = EquipmentStats::calculate(1, $rarity, $slot, $type);
                for ($level = 2; $level <= 60; $level++) {
                    $current = EquipmentStats::calculate($level, $rarity, $slot, $type);
                    foreach (array_diff_key($current, ['attributes' => true]) as $bonus) {
                        $this->assertIsInt($bonus);
                    }
                    if ($slot === 'body') {
                        $this->assertGreaterThanOrEqual($previous['defense'], $current['defense']);
                        $this->assertGreaterThanOrEqual($previous['max_hp'], $current['max_hp']);
                        $this->assertGreaterThan($previous['defense'] + $previous['max_hp'], $current['defense'] + $current['max_hp']);
                    } else {
                        $this->assertGreaterThan($previous[$field], $current[$field], "$rarity {$type->value} $level");
                    }
                    foreach ($current['attributes'] as $attribute => $value) {
                        $this->assertIsInt($value);
                        $this->assertGreaterThanOrEqual($previous['attributes'][$attribute], $value);
                    }
                    $previous = $current;
                }
            }
        }
    }

    public function test_class_accessories_beat_shared_primary_and_keep_the_same_health_budget(): void
    {
        foreach (EquipmentType::accessories() as $type) {
            if (! $type->isClassAccessory()) {
                continue;
            }
            $primary = CharacterAttributes::primary($type->classes()[0]);
            foreach ([[1, 'common'], [40, 'rare'], [50, 'epic'], [60, 'legendary']] as [$level, $rarity]) {
                foreach ([[false, false], [false, true], [true, false]] as [$raid, $crafted]) {
                    $special = EquipmentStats::calculate($level, $rarity, 'accessory', $type, raid: $raid, crafted: $crafted);
                    $shared = EquipmentStats::calculate($level, $rarity, 'accessory', EquipmentType::Charm, raid: $raid, crafted: $crafted, charmFocus: $primary);
                    $this->assertGreaterThan($shared['attributes'][$primary] ?? 0, $special['attributes'][$primary]);
                    $this->assertGreaterThan(array_sum($shared['attributes']), array_sum($special['attributes']));
                    $this->assertSame($shared['max_hp'], $special['max_hp']);
                }
            }
        }
    }

    public function test_raid_appraisal_applies_a_second_rarity_roll_without_changing_materials(): void
    {
        $loot = new QuestLoot;
        $table = [
            'version' => 2,
            'materials' => [['code' => 'iron', 'name' => 'Iron', 'rarity' => 'common', 'min' => 1, 'max' => 3]],
            'rarity_weights' => ['rare' => 50, 'epic' => 25, 'legendary' => 25],
            'equipment' => [
                ['code' => 'rare-sword', 'rarity' => 'rare'],
                ['code' => 'epic-sword', 'rarity' => 'epic'],
                ['code' => 'legendary-sword', 'rarity' => 'legendary'],
            ],
        ];

        foreach (['18' => [5, 'rare', 'legendary'], '52' => [10, 'rare', 'legendary'], '68' => [15, 'epic', 'legendary']] as $seed => [$chance, $before, $after]) {
            $seed = (string) $seed;
            $original = $loot->roll($table, $seed);
            $appraised = $loot->roll($table, $seed, $chance);
            $this->assertSame($before, $original['item']['rarity']);
            $this->assertSame($after, $appraised['item']['rarity']);
            $this->assertSame($original['materials'], $appraised['materials']);
            $this->assertSame($original, $loot->roll($table, $seed, $chance - 5));
        }
        $this->assertSame($loot->roll($table, '3'), $loot->roll($table, '3', 15));
        $legacyTable = [...$table, 'version' => 1, 'equipment' => [['code' => 'legacy-sword', 'weight' => 100]]];
        $this->assertSame($loot->roll($legacyTable, '18'), $loot->roll($legacyTable, '18', 15));
    }
}
