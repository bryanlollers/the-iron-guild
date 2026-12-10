<?php

namespace Tests\Feature;

use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\SiegeCatalog;
use App\Models\Guild;
use App\Models\ItemDefinition;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class QuestCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseeding_rejects_mechanical_changes_for_existing_item_codes(): void
    {
        $this->seed();
        $item = ItemDefinition::findOrFail('gear-1-1-uncommon-heavy');
        $item->forceFill(['minimum_level' => 2])->save();

        try {
            $this->seed();
            $this->fail('Expected a conflicting item definition to stop seeding.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString($item->code, $exception->getMessage());
        }

        $this->assertSame(2, $item->refresh()->minimumLevel());
    }

    public function test_current_weapon_sources_have_matching_class_coverage(): void
    {
        $this->seed();
        $counts = [];
        foreach (Quest::query()->get() as $quest) {
            $source = match (true) {
                $quest->raid_hall_level === null => 'quest',
                $quest->normalRaidCode() !== null => 'hard raid',
                default => 'normal raid',
            };
            $encounter = [];
            foreach ($quest->loot_table['equipment'] as $item) {
                if ($item['slot'] !== 'weapon') {
                    continue;
                }
                $class = $item['allowed_classes'][0];
                $group = $item['rarity'].'/'.$item['item_level'].'/'.$item['minimum_level'];
                $this->assertArrayNotHasKey('int_variant', $item);
                $this->assertArrayNotHasKey('attribute_variant', $item);
                foreach ([$item, $item['weapon_alternative']] as $drop) {
                    $encounter[$group][$class][] = $drop['code'];
                    $counts[$source][$class][$drop['code']] = true;
                }
            }
            foreach ($encounter as $classes) {
                $this->assertCount(4, $classes);
                $this->assertCount(1, array_unique(array_map('count', $classes)));
            }
        }

        for ($level = 1; $level <= 60; $level++) {
            $typesByRarity = [];
            foreach (WorkshopCatalog::recipes($level) as $recipe) {
                $item = $recipe['item'];
                if ($item['slot'] === 'weapon') {
                    $type = EquipmentType::from($item['equipment_type']);
                    $this->assertArrayNotHasKey($type->value, $typesByRarity[$item['rarity']] ?? []);
                    $typesByRarity[$item['rarity']][$type->value] = true;
                    $counts['workshop'][$type->classes()[0]->value][$item['code']] = true;
                }
            }
            foreach ($typesByRarity as $types) {
                $this->assertCount(8, $types);
            }
        }

        $this->assertCount(4, $counts);
        foreach ($counts as $classes) {
            $this->assertCount(4, $classes);
            $this->assertCount(1, array_unique(array_map('count', $classes)));
        }
    }

    public function test_all_two_hundred_encounters_are_available_without_cp_recommendations(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->guild()->forceCreate(['name' => 'Wardens', 'hall_level' => 30]);
        $this->actingAs($user);
        $actual = [];

        foreach (['/api/v1/quests', '/api/v1/dungeon-raids', '/api/v1/dungeon-raids?mode=hard'] as $path) {
            foreach ($this->getJson($path)->assertOk()->json('data') as $entry) {
                $this->assertArrayNotHasKey($entry['code'], $actual);
                $this->assertArrayNotHasKey('recommended_cp', $entry);
                $actual[$entry['code']] = true;
            }
        }

        $this->assertCount(200, $actual);
    }

    public function test_the_seeded_catalog_is_complete_and_can_be_seeded_again(): void
    {
        $this->seed();
        $itemCount = ItemDefinition::count();
        $this->seed();

        $this->assertSame(180, Quest::whereNull('raid_hall_level')->count());
        $this->assertSame(60, (int) Quest::whereNull('raid_hall_level')->min('duration_seconds'));
        $this->assertSame(10800, (int) Quest::whereNull('raid_hall_level')->max('duration_seconds'));
        $this->assertSame(10800, Quest::findOrFail('frontier-60-hard')->duration_seconds);
        $this->assertSame(2700, Quest::findOrFail('frontier-30-normal')->duration_seconds);
        $this->assertSame(20, Quest::whereNotNull('raid_hall_level')->where('code', '<>', SiegeCatalog::CODE)->count());
        $this->assertSame([18, 6, 1, 3, 4, 6, 2, 4], array_map('count', Quest::findOrFail(SiegeCatalog::CODE)->enemy_formation));
        $this->assertGreaterThan(375, $itemCount);
        $this->assertDatabaseCount('item_definitions', $itemCount);
        $names = ItemDefinition::query()->pluck('name')->map(static fn (string $name): string => mb_strtolower($name))->all();
        $this->assertCount($itemCount, array_unique($names));
        $this->assertSame('Guard Plate', ItemDefinition::findOrFail('gear-1-1-uncommon-heavy')->name);
        $this->assertSame('Patrol Plate', ItemDefinition::findOrFail('gear-2-2-uncommon-heavy')->name);
        $this->assertDatabaseCount('material_definitions', count(WorkshopCatalog::materials()));
        $this->assertDatabaseCount('users', 0);
        $this->getJson('/api/v1/quests')->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $response = $this->getJson('/api/v1/quests')->assertOk()->assertJsonCount(180, 'data');
        $response->assertJsonPath('data.0.code', 'frontier-1-easy')
            ->assertJsonPath('data.0.duration_seconds', 60)
            ->assertJsonPath('data.0.required_hall_level', 1)
            ->assertJsonPath('data.9.required_hall_level', 2)
            ->assertJsonPath('data.18.required_hall_level', 3)
            ->assertJsonPath('data.30.required_hall_level', 4)
            ->assertJsonPath('data.179.required_hall_level', 30)
            ->assertJsonPath('data.179.suggested_level', 60)
            ->assertJsonPath('data.179.loot.rarity_weights.epic', 17)
            ->assertJsonMissingPath('data.179.loot.rarity_weights.legendary')
            ->assertJsonPath('data.0.loot.materials.0.name', 'Rough Hide')
            ->assertJsonMissingPath('data.0.enemy_formation');

        $questItems = [];
        $slotLevels = [];
        foreach ($response->json('data') as $quest) {
            $materialCodes = array_column($quest['loot']['materials'], 'code');
            $this->assertNotContains('frontier-11-stock', $materialCodes);
            $this->assertSame([], array_filter($materialCodes, static fn (string $code): bool => str_starts_with($code, 'quest-stock-')));
            foreach (WorkshopCatalog::questMaterials($quest['suggested_level'], $quest['difficulty']) as $code) {
                $this->assertContains($code, $materialCodes);
            }
            $weights = $quest['loot']['rarity_weights'];
            $this->assertArrayNotHasKey('legendary', $weights);
            $this->assertSame(100, array_sum($weights));
            $this->assertGreaterThan(0, $quest['loot']['materials'][0]['min']);
            $this->assertEqualsCanonicalizing(array_keys($weights), array_values(array_unique(array_column($quest['loot']['equipment'], 'rarity'))));
            $slot = ['easy' => 'accessory', 'normal' => 'body', 'hard' => 'weapon'][$quest['difficulty']];
            $this->assertSame([$slot], array_values(array_unique(array_column($quest['loot']['equipment'], 'slot'))));
            $drops = $quest['loot']['equipment'];
            foreach (array_merge($drops, array_column($drops, 'weapon_alternative')) as $item) {
                $questItems[$item['code']] = true;
                $slotLevels[$slot][$item['item_level']] = true;
                $this->assertLessThanOrEqual($quest['suggested_level'], $item['item_level']);
                $this->assertNotSame('legendary', $item['rarity']);
            }
        }
        foreach (['weapon', 'body', 'accessory'] as $slot) {
            $this->assertEqualsCanonicalizing(range(1, 60), array_keys($slotLevels[$slot]));
        }
        $raidItems = [];
        $raidDefinitions = ItemDefinition::whereNotNull('raid_code')->get()->keyBy('code');
        foreach (Quest::whereNotNull('raid_hall_level')->where('code', '<>', SiegeCatalog::CODE)->get() as $raid) {
            $baseReward = $raid->victoryGold((new Guild)->forceFill(['hall_level' => 30]));
            $this->assertSame(intdiv($raid->victory_gold * 5, 100), $baseReward['adventurer_pay'], $raid->code);
            $drops = $raid->loot_table['equipment'];
            $this->assertEqualsCanonicalizing(['weapon', 'body', 'accessory'], array_values(array_unique(array_column($drops, 'slot'))));
            foreach (array_merge($drops, array_column($drops, 'weapon_alternative')) as $item) {
                $code = $item['code'];
                $this->assertArrayNotHasKey($code, $questItems);
                $this->assertArrayNotHasKey($code, $raidItems);
                $raidItems[$code] = true;
                $definition = $raidDefinitions[$code];
                $this->assertSame($raid->code, $definition->raid_code);
                $this->assertEquals($definition->combatBonuses(), $item['combat_bonuses']);
                $level = min(60, $raid->suggested_level + ($item['rarity'] === 'rare' ? 1 : 2)) + 5;
                if ($raid->code === 'raid-hollow-sovereign-hard' && $item['rarity'] === 'legendary') {
                    $level = 70;
                }
                $this->assertSame($level, $item['item_level']);
                $this->assertSame($raid->suggested_level, $item['minimum_level']);
                $this->assertSame($item['rarity'], $definition->effectiveRarity());
                $type = $definition->equipment_type;
                $rarity = $definition->effectiveRarity();
                if ($rarity !== 'legendary' || ! in_array($level, [EquipmentStats::STANDARD_RAID_MAX_ITEM_LEVEL, EquipmentStats::MAX_RAID_ITEM_LEVEL], true)) {
                    $standard = EquipmentStats::calculate($level, $rarity, $definition->slot, $type, itemCode: "gear-$level-$level-$rarity-{$type->value}");
                    $this->assertEquals($standard, $item['combat_bonuses']);
                }
            }
        }
        $this->assertCount($raidDefinitions->count(), $raidItems);
        $this->assertEqualsCanonicalizing(
            array_column([...SiegeEquipment::definitions(), ...SiegeEquipment::exchangeDefinitions()], 'code'),
            ItemDefinition::whereNull('raid_code')->where('rarity', 'legendary')->pluck('code')->all(),
        );
        foreach (range(20, 60) as $level) {
            $epicAccessories = Quest::findOrFail("frontier-$level-easy")->loot_table;
            $this->assertSame(['common' => 73, 'uncommon' => 22, 'rare' => 3, 'epic' => 2], $epicAccessories['rarity_weights']);
            $epicDrops = array_filter($epicAccessories['equipment'], static fn (array $item): bool => $item['rarity'] === 'epic');
            $this->assertEqualsCanonicalizing(
                array_map(static fn (EquipmentType $type): string => "gear-$level-$level-epic-{$type->value}", EquipmentType::accessories()),
                array_column($epicDrops, 'code'),
            );
        }
        $this->assertArrayNotHasKey('epic', Quest::findOrFail('frontier-19-easy')->loot_table['rarity_weights']);
        $belfrySword = $raidDefinitions['raid-3-rare-sword'];
        $questSword = ItemDefinition::findOrFail('gear-16-16-rare-sword');
        $this->assertSame(16, $belfrySword->itemLevel());
        $this->assertSame(10, $belfrySword->minimum_level);
        $this->assertSame($questSword->combatBonuses(), $belfrySword->combatBonuses());
        $this->assertSame('Fenward — Break the Guard at Hollow Dike', Quest::findOrFail('frontier-19-hard')->title);
        $this->assertSame('Fenward — Break the Levee Garrison', Quest::findOrFail('frontier-12-hard')->title);
        $this->assertSame('Fenward — Clear the Amber Crossing', Quest::findOrFail('frontier-13-normal')->title);

        $frontier = Quest::where('code', 'like', 'frontier-%')->get();
        $this->assertCount(180, $frontier->pluck('title')->unique());
        $this->assertCount(180, $frontier->pluck('briefing')->unique());
        $this->assertStringContainsString('final fortified post on the Crownroad', $frontier->firstWhere('code', 'frontier-60-hard')->briefing);

        $this->get('/bestiary')->assertNotFound();
        $this->getJson('/api/v1/bestiary')->assertNotFound();
        $quest = Quest::findOrFail('frontier-4-hard');
        $this->assertSame('hard', $quest->difficulty);
        $this->assertSame(['Cinder Guard', 'Cinder Prowler', 'Cinder Guard', 'Cinder Prowler'], array_column($quest->enemy_formation, 'name'));
    }
}
