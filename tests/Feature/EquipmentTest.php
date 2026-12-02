<?php

namespace Tests\Feature;

use App\Actions\Expeditions\SettleExpedition;
use App\Game\Roster\Progression;
use App\Models\Expedition;
use App\Models\Guild;
use App\Models\ItemDefinition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EquipmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_combat_power_uses_effective_stats_and_rarity_weighted_equipment(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $guild->forceFill(['hall_level' => 30])->save();
        $adventurer = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $adventurer->forceFill(['xp' => Progression::xpForLevel(60)])->save();
        $url = "/api/v1/adventurers/{$adventurer->id}";
        $unarmed = $this->getJson($url)->assertOk()->assertJsonPath('data.general_combat_power', 12460)->assertJsonPath('data.combat_power', 13648)
            ->assertJsonMissingPath('data.combat_profile.derived.action_speed');
        $this->assertGreaterThan($unarmed->json('data.combat_profile.derived.max_hp'), $unarmed->json('data.durability'));

        foreach (['weapon' => 'warhammer', 'body' => 'heavy', 'accessory' => 'signet'] as $slot => $type) {
            $item = $this->item($guild, "raid-30-hard-legendary-$type", $slot);
            $this->putJson("$url/equipment/$slot", ['item_id' => $item])->assertOk();
        }
        $equipped = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.general_combat_power', 30100)
            ->assertJsonPath('data.combat_stat_bonus', 2251.75)
            ->assertJsonPath('data.combat_power', 32352);
        $this->assertGreaterThan($unarmed->json('data.durability'), $equipped->json('data.durability'));
        $this->postJson('/api/v1/parties', ['name' => 'Wardens', 'member_ids' => [(string) $adventurer->id]])
            ->assertCreated()->assertJsonPath('data.total_combat_power', 32352);
    }

    public function test_auto_equip_prioritizes_unequipped_power_and_passes_replaced_gear_to_the_next_adventurer(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $guild->forceFill(['hall_level' => 30])->save();
        $junior = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $senior = $guild->adventurers()->create(['name' => 'Briar', 'class_code' => 'warrior']);
        $senior->forceFill(['xp' => Progression::xpForLevel(10)])->save();
        $away = $guild->adventurers()->create(['name' => 'Lark', 'class_code' => 'mage']);
        $party = $this->postJson('/api/v1/parties', ['name' => 'Wardens', 'member_ids' => [(string) $away->id]])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/expeditions', ['party_id' => $party, 'quest_code' => 'frontier-1-easy'], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated();

        $sword = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $this->putJson("/api/v1/adventurers/{$senior->id}/equipment/weapon", ['item_id' => $sword])->assertOk();
        $stronger = $this->item($guild, 'gear-10-10-uncommon-warhammer', 'weapon');
        $staff = $this->item($guild, 'frontier-1-0-staff', 'weapon');
        $armor = $this->item($guild, 'gear-1-1-uncommon-heavy', 'body');
        $accessory = $this->item($guild, 'frontier-1-0-charm', 'accessory');
        $this->putJson("/api/v1/adventurers/{$junior->id}/equipment/accessory", ['item_id' => $accessory])->assertOk();
        $spare = $this->item($guild, 'frontier-1-0-charm', 'accessory');
        $url = '/api/v1/inventory/equipment/auto-equip';
        $plan = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.equipped', 4)
            ->assertJsonCount(2, 'data.adventurers')
            ->assertJsonPath('data.adventurers.0.id', (string) $senior->id)
            ->assertJsonPath('data.adventurers.0.unequipped_cp', $senior->combatPower(equipment: collect()))
            ->assertJsonPath('data.adventurers.0.items.0.replaced.0', 'Lantern March Trail Sword of the Dawn')
            ->assertJsonPath('data.adventurers.1.id', (string) $junior->id)
            ->json('data');
        $this->assertDatabaseHas('inventory_items', ['id' => $stronger, 'equipped_adventurer_id' => null]);
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => $senior->id]);

        $this->postJson($url)->assertOk()->assertExactJson(['data' => $plan]);
        foreach ([$stronger, $armor, $spare] as $item) {
            $this->assertDatabaseHas('inventory_items', ['id' => $item, 'equipped_adventurer_id' => $senior->id]);
        }
        foreach ([$sword, $accessory] as $item) {
            $this->assertDatabaseHas('inventory_items', ['id' => $item, 'equipped_adventurer_id' => $junior->id]);
        }
        $this->assertDatabaseHas('inventory_items', ['id' => $staff, 'equipped_adventurer_id' => null]);
        $this->postJson($url)->assertOk()->assertJsonPath('data.equipped', 0);
    }

    public function test_int_core_weapon_equip_updates_character_and_party_power(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $guild->forceFill(['hall_level' => 30])->save();
        $members = [];
        foreach (['mage' => 'staff', 'cleric' => 'mace'] as $class => $type) {
            $member = $guild->adventurers()->create(['name' => ucfirst($class), 'class_code' => $class]);
            $member->forceFill(['xp' => Progression::xpForLevel(50)])->save();
            $members[] = (string) $member->id;
            $code = "gear-50-50-epic-$type";
            $weapon = $this->item($guild, $code, 'weapon');
            $url = "/api/v1/adventurers/{$member->id}/equipment/weapon";
            $unarmed = $member->combatPower();
            $baseline = $member->combatProfile();
            $preview = $this->getJson("$url/preview?item_id=$weapon&details=1")->assertOk()->json('data');
            $stats = ItemDefinition::findOrFail($code)->combatBonuses();
            $bonus = $stats['percentages']['int'];
            $flatInt = $baseline['attributes']['int'] + $stats['attributes']['int'];
            $response = $this->putJson($url, ['item_id' => $weapon])->assertOk()
                ->assertJsonPath('data.combat_profile.attributes.int', intdiv($flatInt * (100 + $bonus), 100))
                ->assertJsonPath('data.equipment.0.combat_bonuses.percentages.int', $bonus)
                ->assertJsonPath('data.combat_power', $preview['combat_power']);
            $this->assertGreaterThan($unarmed, $response->json('data.combat_power'));
            $this->assertGreaterThan($baseline['derived']['max_mp'], $response->json('data.combat_profile.derived.max_mp'));
            $this->deleteJson($url)->assertSuccessful();
            $this->assertSame($unarmed, $member->fresh()->combatPower());
            $this->assertDatabaseHas('inventory_items', ['id' => $weapon, 'item_code' => $code, 'equipped_adventurer_id' => null]);
            $this->putJson($url, ['item_id' => $weapon])->assertOk();
        }
        $total = $guild->adventurers()->with('equipment.definition')->get()->sum->combatPower();
        $this->postJson('/api/v1/parties', ['name' => 'Casters', 'member_ids' => $members])
            ->assertCreated()->assertJsonPath('data.total_combat_power', $total);
        $this->getJson('/api/v1/inventory/gear-sources?level=50&slot=weapon&class_code=mage&rarity=epic')
            ->assertOk()->assertJsonFragment(['code' => 'gear-50-50-epic-staff'])
            ->assertJsonMissing(['code' => 'gear-50-50-epic-staff-int']);
    }

    public function test_equipment_options_group_copies_by_item_code(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $member = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $url = "/api/v1/adventurers/{$member->id}/equipment/weapon/options";
        $first = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $duplicate = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $locked = $this->item($guild, 'gear-3-3-uncommon-sword', 'weapon');
        $this->item($guild, 'gear-3-3-uncommon-sword', 'weapon');

        $items = collect($this->getJson($url)->assertOk()->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.1.id', $locked)->json('data.items'))->keyBy('id');
        $this->assertSame(2, $items[$first]['quantity']);
        $this->assertSame(2, $items[$locked]['quantity']);
        $this->assertSame(3, $items[$locked]['minimum_level']);
        $this->assertNull($items[$locked]['combat_power_preview']);
        $this->putJson("/api/v1/adventurers/{$member->id}/equipment/weapon", ['item_id' => $first])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonFragment(['id' => $duplicate, 'quantity' => 1]);
    }

    public function test_equipment_options_rank_all_groups_before_returning_the_first_page(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $guild->forceFill(['hall_level' => 30])->save();
        $member = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $member->forceFill(['xp' => 70800])->save();
        $definitions = ItemDefinition::query()->where('equipment_type', 'sword')->orderBy('item_level')->orderBy('code')->limit(7)->get();
        foreach ($definitions as $definition) {
            $this->item($guild, $definition->code, 'weapon');
        }
        $url = "/api/v1/adventurers/{$member->id}/equipment/weapon/options";
        $first = $this->getJson($url)->assertOk()->assertJsonCount(4, 'data.items')
            ->assertJsonPath('data.next_page', 2)->json('data.items');
        $second = $this->getJson("$url?page=2")->assertOk()->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.next_page', null)->json('data.items');
        $powers = array_column(array_column([...$first, ...$second], 'combat_power_preview'), 'delta');
        $sorted = $powers;
        rsort($sorted);
        $this->assertSame($sorted, $powers);
        $this->assertCount(7, array_unique(array_column([...$first, ...$second], 'id')));
    }

    public function test_class_accessories_appear_in_matching_sources_and_reject_other_classes(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $warrior = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $mage = $guild->adventurers()->create(['name' => 'Ari', 'class_code' => 'mage']);
        $focus = $this->item($guild, 'gear-1-1-common-focus', 'accessory');
        $this->putJson("/api/v1/adventurers/{$warrior->id}/equipment/accessory", ['item_id' => $focus])->assertUnprocessable();
        $this->putJson("/api/v1/adventurers/{$mage->id}/equipment/accessory", ['item_id' => $focus])
            ->assertOk()->assertJsonPath('data.equipment.0.allowed_classes', ['mage']);

        $sources = $this->getJson('/api/v1/inventory/gear-sources?level=1&slot=accessory&class_code=mage&rarity=common')
            ->assertOk()->json('data');
        $this->assertContains('gear-1-1-common-focus', array_column(array_merge(...array_column($sources['sources'], 'items')), 'code'));
        $this->assertContains('forge-1-common-focus', array_column($sources['recipes'], 'code'));
        $this->assertNotContains('forge-1-common-signet', array_column($sources['recipes'], 'code'));
    }

    public function test_gear_sources_include_matching_quest_raid_and_crafting_items(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $url = '/api/v1/inventory/gear-sources';
        $this->getJson("$url?level=76")->assertUnprocessable()->assertJsonValidationErrors('level');
        $data = $this->getJson("$url?level=60&slot=accessory&class_code=cleric&rarity=rare")
            ->assertOk()->assertJsonPath('data.hall_level', 1)->assertJsonPath('data.workshop_hall_level', 30)->json('data');
        $this->assertContains('quest', array_column($data['sources'], 'kind'));
        $this->assertContains('raid', array_column($data['sources'], 'kind'));
        $this->assertNotEmpty($data['recipes']);
        foreach ([...array_merge(...array_column($data['sources'], 'items')), ...$data['recipes']] as $item) {
            $this->assertSame(60, $item['item_level']);
            $this->assertSame('accessory', $item['slot']);
            $this->assertSame('rare', $item['rarity']);
            $this->assertContains('cleric', $item['allowed_classes']);
        }
        $this->getJson("$url?level=65&slot=weapon&class_code=mage&rarity=legendary")
            ->assertOk()->assertJsonFragment(['code' => 'raid-bellkeeper-hard', 'needs_normal_clear' => true])
            ->assertJsonMissing(['code' => 'raid-hollow-sovereign-hard'])
            ->assertJsonCount(0, 'data.recipes');
        $this->getJson("$url?level=70&slot=weapon&class_code=mage&rarity=legendary")
            ->assertOk()->assertJsonCount(1, 'data.sources')
            ->assertJsonPath('data.sources.0.code', 'raid-hollow-sovereign-hard')
            ->assertJsonCount(0, 'data.recipes');
        $staff = $this->item($guild, 'raid-30-hard-legendary-staff', 'weapon');
        $this->getJson('/api/v1/inventory/items?rarity=legendary')->assertOk()
            ->assertJsonPath('data.0.id', $staff)
            ->assertJsonPath('data.0.rarity', 'legendary')
            ->assertJsonPath('data.0.item_level', 70)
            ->assertJsonPath('data.0.minimum_level', 60);
    }

    public function test_siege_and_exchange_legendaries_keep_their_stats_and_rarity_in_inventory(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $pieces = ItemDefinition::query()->where('item_level', 75)->get()->keyBy('code');

        $this->assertCount(34, $pieces);
        $this->assertSame(['weapon' => 16, 'body' => 8, 'accessory' => 10], $pieces->countBy('slot')->all());
        foreach ($pieces as $piece) {
            $this->assertSame('legendary', $piece->effectiveRarity());
            $this->assertSame(60, (int) $piece->minimum_level);
            $this->assertNull($piece->raid_code);
            if (str_starts_with($piece->code, 'sigil-')) {
                $original = $pieces->get(substr($piece->code, strlen('sigil-')));
                $this->assertSame($original->combatBonuses(), $piece->combatBonuses());
                $this->assertSame($original->equipment_type, $piece->equipment_type);
            }
        }
        $this->getJson('/api/v1/inventory/gear-sources?level=76')->assertUnprocessable()->assertJsonValidationErrors('level');
        $this->getJson('/api/v1/inventory/gear-sources?level=75')->assertOk()->assertJsonFragment(['kind' => 'siege'])->assertJsonFragment(['kind' => 'exchange']);
        $this->getJson('/api/v1/inventory/gear-sources?level=70')->assertOk()->assertDontSee('siege-');

        $wand = $this->item($guild, 'siege-cinderpoint', 'weapon');
        $this->getJson('/api/v1/inventory/items?rarity=legendary')->assertOk()
            ->assertJsonPath('data.0.id', $wand)
            ->assertJsonPath('data.0.item_level', 75)
            ->assertJsonPath('data.0.combat_bonuses.weapon_damage', 101)
            ->assertJsonPath('data.0.combat_bonuses.speed', 12);
        $exchangeWand = $this->item($guild, 'sigil-siege-cinderpoint', 'weapon');
        $this->getJson('/api/v1/inventory/items?rarity=legendary')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonFragment(['id' => $exchangeWand]);
    }

    public function test_inventory_combines_filters_before_pagination(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $this->item($guild, 'gear-1-1-common-leather', 'body');
        $first = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $second = $this->item($guild, 'frontier-1-0-sword', 'weapon');

        $url = '/api/v1/inventory/items?slot=weapon&class_code=warrior&rarity=common&location=stash&per_page=1';
        $cursor = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first)->json('meta.next_cursor');
        $this->assertNotEmpty($cursor);
        $this->getJson($url.'&cursor='.rawurlencode($cursor))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
        $this->getJson('/api/v1/inventory/items?slot=weapon&class_code=mage')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_inventory_sorts_by_item_level_then_rarity_across_cursor_pages(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $low = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $rare = $this->item($guild, 'raid-30-rare-sword', 'weapon');
        $legendary = $this->item($guild, 'raid-30-hard-legendary-sword', 'weapon');
        $epic = $this->item($guild, 'raid-30-epic-sword', 'weapon');

        $url = '/api/v1/inventory/items?per_page=2';
        $cursor = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.0.id', $legendary)->assertJsonPath('data.1.id', $epic)
            ->json('meta.next_cursor');
        $this->getJson($url.'&cursor='.rawurlencode($cursor))->assertOk()
            ->assertJsonPath('data.0.id', $rare)->assertJsonPath('data.1.id', $low);
    }

    public function test_equipment_enforces_class_and_slot_and_replaces_into_the_stash(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $warrior = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $ranger = $guild->adventurers()->create(['name' => 'Ari', 'class_code' => 'ranger']);
        $sword = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $locked = $this->item($guild, 'gear-3-3-uncommon-sword', 'weapon');
        $armor = $this->item($guild, 'gear-1-1-common-leather', 'body');
        $charm = $this->item($guild, 'frontier-1-0-charm', 'accessory');

        $this->putJson("/api/v1/adventurers/{$ranger->id}/equipment/weapon", ['item_id' => $sword])->assertUnprocessable();
        $this->putJson("/api/v1/adventurers/{$warrior->id}/equipment/body", ['item_id' => $armor])->assertUnprocessable();
        $this->putJson("/api/v1/adventurers/{$ranger->id}/equipment/accessory", ['item_id' => $armor])->assertUnprocessable();
        $this->putJson("/api/v1/adventurers/{$ranger->id}/equipment/body", ['item_id' => $armor])
            ->assertOk()->assertJsonPath('data.stats.armor', 3)
            ->assertJsonPath('data.equipment.0.combat_bonuses.defense', 3)
            ->assertJsonMissingPath('data.equipment.0.combat_bonuses.armor');

        $weapon = "/api/v1/adventurers/{$warrior->id}/equipment/weapon";
        $currentPower = $this->getJson("/api/v1/adventurers/{$warrior->id}")->assertOk()->json('data.combat_power');
        $preview = $this->getJson("$weapon/preview?item_id=$sword")->assertOk()->json('data');
        $comparison = $this->getJson("$weapon/preview?item_id=$sword&details=1")->assertOk()
            ->assertJsonPath('data.combat_power', $preview['combat_power'])
            ->assertJsonPath('data.delta', $preview['delta'])->json('data.stat_changes');
        $this->assertGreaterThan($comparison['attack']['before'], $comparison['attack']['after']);
        $this->assertGreaterThan(0, $preview['delta']);
        $this->assertSame($currentPower + $preview['delta'], $preview['combat_power']);
        $this->getJson("/api/v1/inventory/items?location=stash&adventurer_id={$warrior->id}")
            ->assertOk()->assertJsonPath('data.0.id', $sword)
            ->assertJsonPath('data.0.combat_power_preview', $preview)
            ->assertJsonPath('data.1.combat_power_preview', null);
        $this->getJson("/api/v1/inventory/items?location=stash&adventurer_id={$ranger->id}")
            ->assertOk()->assertJsonPath('data.0.combat_power_preview', null);
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => null]);
        $this->putJson($weapon, ['item_id' => $sword])->assertOk()->assertJsonPath('data.stats.power', 13)
            ->assertJsonPath('data.combat_profile.derived.attack', $comparison['attack']['after'])
            ->assertJsonPath('data.combat_power', $preview['combat_power'])
            ->assertJsonPath('data.equipment.0.item_level', 1)
            ->assertJsonPath('data.equipment.0.combat_bonuses.weapon_damage', 7);
        $this->putJson($weapon, ['item_id' => $sword])->assertOk()->assertJsonCount(1, 'data.equipment');
        $this->putJson($weapon, ['item_id' => $locked])->assertUnprocessable();
        $replacement = $this->item($guild, 'frontier-1-1-sword', 'weapon');
        $replacePower = $this->getJson("$weapon/preview?item_id=$replacement")->assertOk()->json('data.combat_power');
        $this->putJson($weapon, ['item_id' => $replacement])->assertOk()->assertJsonPath('data.stats.power', 16)
            ->assertJsonPath('data.combat_power', $replacePower);
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => null]);
        $this->putJson("/api/v1/adventurers/{$warrior->id}/equipment/accessory", ['item_id' => $charm])
            ->assertOk()->assertJsonPath('data.stats.max_hp', 40);
        $this->putJson("/api/v1/adventurers/{$ranger->id}/equipment/accessory", ['item_id' => $charm])
            ->assertConflict()->assertJsonPath('code', 'item_equipped');

        $this->deleteJson($weapon)->assertNoContent();
        $this->deleteJson($weapon)->assertNoContent();
        $this->getJson("/api/v1/adventurers/{$warrior->id}")->assertJsonPath('data.stats.power', 11);
        $this->getJson('/api/v1/inventory/items?location=stash&per_page=1')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.allowed_classes', ['warrior'])->assertJsonPath('data.0.equipped_adventurer_name', null);
        $this->getJson('/api/v1/inventory/items?location=equipped')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.equipped_adventurer_name', 'Ari')
            ->assertJsonPath('data.1.equipped_adventurer_name', 'Rowan');

        $seal = $this->item($guild, 'frontier-11-0-charm', 'accessory');
        $warrior->forceFill(['xp' => 2200])->save();
        $this->putJson("/api/v1/adventurers/{$warrior->id}/equipment/accessory", ['item_id' => $seal])->assertUnprocessable();
        $guild->forceFill(['hall_level' => 4])->save();
        $this->putJson("/api/v1/adventurers/{$warrior->id}/equipment/accessory", ['item_id' => $seal])
            ->assertOk()->assertJsonCount(1, 'data.equipment')->assertJsonPath('data.equipment.0.slot', 'accessory');
        $this->assertDatabaseHas('inventory_items', ['id' => $charm, 'equipped_adventurer_id' => null]);
    }

    public function test_legacy_data_migration_moves_accessories_into_the_single_charm_slot(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $warrior = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        // SQLite cannot disable foreign keys inside the test transaction; check them when it ends instead.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table('item_definitions')->where('code', 'frontier-1-0-charm')->update(['slot' => 'charm']);
        $equip = fn (string $code, string $slot, ?int $wearer): string => (string) DB::table('inventory_items')->insertGetId([
            'guild_id' => $guild->id, 'item_code' => $code, 'slot' => $slot, 'equipped_adventurer_id' => $wearer,
        ]);
        $charm = $equip('frontier-1-0-charm', 'charm', $warrior->id);
        $wornSeal = $equip('frontier-11-0-charm', 'accessory', $warrior->id);
        $storedSeal = $equip('frontier-11-0-charm', 'accessory', null);

        $migration = require database_path('migrations/2026_12_02_000000_remove_legacy_compatibility_data.php');
        $migration->up();

        $this->assertSame('charm', ItemDefinition::findOrFail('frontier-11-0-charm')->slot);
        $this->assertDatabaseMissing('inventory_items', ['slot' => 'accessory']);
        $this->assertDatabaseHas('inventory_items', ['id' => $charm, 'slot' => 'charm', 'equipped_adventurer_id' => $warrior->id]);
        $this->assertDatabaseHas('inventory_items', ['id' => $wornSeal, 'slot' => 'charm', 'equipped_adventurer_id' => null]);
        $this->assertDatabaseHas('inventory_items', ['id' => $storedSeal, 'slot' => 'charm', 'equipped_adventurer_id' => null]);
        $correction = require database_path('migrations/2026_12_02_000002_restore_accessory_equipment_slot.php');
        $correction->up();

        $this->assertSame('accessory', ItemDefinition::findOrFail('frontier-11-0-charm')->slot);
        $this->assertDatabaseMissing('inventory_items', ['slot' => 'charm']);
        $this->assertDatabaseHas('inventory_items', ['id' => $charm, 'slot' => 'accessory', 'equipped_adventurer_id' => $warrior->id]);
        $this->assertDatabaseHas('inventory_items', ['id' => $wornSeal, 'slot' => 'accessory', 'equipped_adventurer_id' => null]);
        $this->assertDatabaseHas('inventory_items', ['id' => $storedSeal, 'slot' => 'accessory', 'equipped_adventurer_id' => null]);
    }

    public function test_expedition_snapshots_equipment_and_rejects_changes_while_away(): void
    {
        $this->seed();
        $this->freezeSecond();
        Bus::fake();
        $guild = $this->signIn();
        $warrior = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $id = (string) $warrior->id;
        $sword = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $replacement = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $charm = $this->item($guild, 'frontier-1-0-charm', 'accessory');
        $url = "/api/v1/adventurers/$id/equipment/weapon";
        $this->putJson($url, ['item_id' => $sword])->assertOk();
        $party = $this->postJson('/api/v1/parties', ['name' => 'Wardens', 'member_ids' => [$id]])->assertCreated()->json('data.id');
        $expedition = $this->postJson('/api/v1/expeditions', ['party_id' => $party, 'quest_code' => 'frontier-1-easy'], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.id');

        $record = Expedition::findOrFail($expedition);
        $input = $record->input_snapshot;
        $snapshot = $input['members'][0];
        $this->getJson("/api/v1/expeditions/$expedition")->assertOk()
            ->assertJsonPath('data.members.0.slot', 1)
            ->assertJsonPath('data.members.0.name', 'Rowan')
            ->assertJsonPath('data.members.0.class_code', 'warrior')
            ->assertJsonPath('data.members.0.level', 1)
            ->assertJsonPath('data.members.0.combat_power', $warrior->fresh()->combatPower());
        unset($input['members'][0]['combat_power']);
        $record->forceFill(['input_snapshot' => $input])->save();
        $migration = require database_path('migrations/2026_12_02_000003_store_historical_expedition_combat_power.php');
        $migration->up();
        $this->getJson("/api/v1/expeditions/$expedition")->assertOk()
            ->assertJsonPath('data.members.0.combat_power', $snapshot['combat_power']);
        $this->assertSame(13, $snapshot['power']);
        $this->assertSame($sword, $snapshot['equipment'][0]['id']);
        $this->putJson($url, ['item_id' => $replacement])->assertConflict()->assertJsonPath('code', 'adventurer_busy');
        $charmUrl = "/api/v1/adventurers/$id/equipment/accessory";
        $this->putJson($charmUrl, ['item_id' => $charm])->assertConflict()->assertJsonPath('code', 'adventurer_busy');
        $this->deleteJson($url)->assertConflict()->assertJsonPath('code', 'adventurer_busy');
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => $id]);
        $this->assertDatabaseHas('inventory_items', ['id' => $replacement, 'equipped_adventurer_id' => null]);
        $this->assertDatabaseHas('inventory_items', ['id' => $charm, 'equipped_adventurer_id' => null]);

        $available = $guild->adventurers()->create(['name' => 'Briar', 'class_code' => 'warrior']);
        $this->putJson("/api/v1/adventurers/{$available->id}/equipment/accessory", ['item_id' => $charm])->assertOk();
        $this->deleteJson('/api/v1/inventory/equipment')->assertOk()
            ->assertExactJson(['data' => ['unequipped' => 1, 'locked' => 1]]);
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => $id]);
        $this->assertDatabaseHas('inventory_items', ['id' => $charm, 'equipped_adventurer_id' => null]);
        $this->deleteJson('/api/v1/inventory/equipment')->assertOk()
            ->assertExactJson(['data' => ['unequipped' => 0, 'locked' => 1]]);

        $this->travel(1)->minute();
        app(SettleExpedition::class)->handle((int) $expedition);
        $this->putJson($charmUrl, ['item_id' => $charm])->assertOk();
        $this->putJson($url, ['item_id' => $replacement])->assertOk();

        $otherGuild = $this->signIn();
        $outsider = $otherGuild->adventurers()->create(['name' => 'Else', 'class_code' => 'warrior']);
        $this->getJson('/api/v1/inventory/items')->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/inventory/equipment')->assertOk()
            ->assertExactJson(['data' => ['unequipped' => 0, 'locked' => 0]]);
        $this->assertDatabaseHas('inventory_items', ['id' => $replacement, 'equipped_adventurer_id' => $id]);
        $this->putJson("/api/v1/adventurers/{$outsider->id}/equipment/weapon", ['item_id' => $sword])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
    }

    public function test_stashed_equipment_salvage_previews_and_credits_materials_once(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $gold = $guild->gold;
        $bow = $this->item($guild, 'siege-oath-of-the-last-watch', 'weapon');
        $sell = "/api/v1/inventory/items/$bow/sell";
        $salvage = "/api/v1/inventory/items/$bow/salvage";
        $salvageReward = ['data' => ['materials' => [
            ['code' => 'starfall-yew', 'name' => 'Starfall Yew', 'quantity' => 3],
        ]]];

        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'starfall-yew', 'quantity' => 2]);
        $this->getJson($sell)->assertNotFound();
        $this->postJson($sell)->assertNotFound();
        $this->getJson($salvage)->assertOk()->assertExactJson($salvageReward);
        $this->assertSame($gold, $guild->fresh()->gold);
        $this->assertDatabaseHas('guild_materials', ['guild_id' => $guild->id, 'material_code' => 'starfall-yew', 'quantity' => 2]);
        $this->assertDatabaseHas('inventory_items', ['id' => $bow]);

        $this->postJson($salvage)->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->postJson($salvage, ['confirmation' => 'SALVAGE'])->assertOk()->assertExactJson($salvageReward);
        $this->postJson($salvage)->assertNotFound();
        $this->assertSame($gold, $guild->fresh()->gold);
        $this->assertDatabaseHas('guild_materials', ['guild_id' => $guild->id, 'material_code' => 'starfall-yew', 'quantity' => 5]);
        $this->assertDatabaseCount('guild_materials', 1);
        $this->assertDatabaseMissing('inventory_items', ['id' => $bow]);
    }

    public function test_accessory_salvage_uses_the_slot_when_equipment_type_is_absent(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $code = 'frontier-1-0-charm';
        DB::table('item_definitions')->where('code', $code)->update(['equipment_type' => null]);
        $id = $this->item($guild, $code, 'accessory');

        $this->getJson("/api/v1/inventory/items/$id/salvage")->assertOk()
            ->assertJsonPath('data.materials.0.code', 'frontier-1-relic');
    }

    public function test_equipped_and_foreign_equipment_cannot_be_salvaged(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $member = $guild->adventurers()->create(['name' => 'Rowan', 'class_code' => 'warrior']);
        $item = $this->item($guild, 'frontier-1-0-sword', 'weapon');
        $this->putJson("/api/v1/adventurers/{$member->id}/equipment/weapon", ['item_id' => $item])->assertOk();
        $baseUrl = "/api/v1/inventory/items/$item";

        $this->getJson("$baseUrl/salvage")->assertConflict()->assertJsonPath('code', 'item_equipped');
        $this->postJson("$baseUrl/salvage")->assertConflict()->assertJsonPath('code', 'item_equipped');
        $this->deleteJson("/api/v1/adventurers/{$member->id}/equipment/weapon")->assertSuccessful();

        $this->signIn();
        $this->getJson("$baseUrl/salvage")->assertNotFound();
        $this->postJson("$baseUrl/salvage")->assertNotFound();
        $this->assertDatabaseHas('inventory_items', ['id' => $item, 'guild_id' => $guild->id]);
    }

    public function test_epic_salvage_requires_typed_confirmation_but_common_salvage_does_not(): void
    {
        $this->seed();
        $guild = $this->signIn();
        $epic = $this->item($guild, 'gear-50-50-epic-staff', 'weapon');
        $common = $this->item($guild, 'frontier-1-0-sword', 'weapon');

        $this->postJson("/api/v1/inventory/items/$epic/salvage", ['confirmation' => 'salvage'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->postJson("/api/v1/inventory/items/$epic/salvage", ['confirmation' => 'SALVAGE'])->assertOk();
        $this->postJson("/api/v1/inventory/items/$common/salvage")->assertOk();
    }

    private function item(Guild $guild, string $code, string $slot): string
    {
        return (string) DB::table('inventory_items')->insertGetId(['guild_id' => $guild->id, 'item_code' => $code, 'slot' => $slot]);
    }

    private function signIn(): Guild
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user->guild()->create(['name' => 'Iron Watch']);
    }
}
