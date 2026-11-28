<?php

namespace Tests\Feature;

use App\Game\Inventory\WorkshopCatalog;
use App\Models\ItemDefinition;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class WorkshopTest extends TestCase
{
    use RefreshDatabase;

    public function test_iron_crown_sigil_exchange_grants_the_chosen_piece_and_credits_each_request_once(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $url = '/api/v1/workshop/sigil-exchange';
        $code = 'sigil-siege-crowncleaver';
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $guild->forceFill(['hall_level' => 29])->save();
        $this->getJson($url)->assertConflict()->assertJsonPath('code', 'sigil_exchange_locked');
        $this->postJson($url, ['item_code' => $code], $headers)->assertConflict()->assertJsonPath('code', 'sigil_exchange_locked');
        $guild->forceFill(['hall_level' => 30])->save();
        $this->postJson($url, ['item_code' => $code], $headers)->assertConflict()->assertJsonPath('code', 'insufficient_sigils');

        $stock = ['guild_id' => $guild->id, 'material_code' => 'iron-crown-sigil'];
        DB::table('guild_materials')->insert([
            $stock + ['quantity' => 11],
            ['guild_id' => $guild->id, 'material_code' => 'bog-iron', 'quantity' => 2],
        ]);
        $this->start(['kind' => 'process', 'material' => 'bog-iron', 'quantity' => 1])->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('data.balance', 11)
            ->assertJsonPath('data.cost', 5)->assertJsonCount(17, 'data.items')
            ->assertJsonFragment(['code' => $code, 'name' => "The Iron Guild's Battle-Tested Sword"]);
        $this->postJson($url, ['item_code' => 'siege-crowncleaver'], $headers)->assertUnprocessable();
        $this->postJson($url, ['item_code' => $code])->assertUnprocessable();

        $purchase = $this->postJson($url, ['item_code' => $code], $headers)->assertCreated()
            ->assertJsonPath('data.balance', 6)->assertJsonPath('data.item.code', $code)->json('data.item');
        $this->postJson($url, ['item_code' => $code], $headers)->assertOk()
            ->assertJsonPath('data.balance', 6)->assertJsonPath('data.item.id', $purchase['id']);
        $this->postJson($url, ['item_code' => 'sigil-siege-crownbreaker'], $headers)->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');
        $this->assertDatabaseCount('inventory_items', 1);
        $this->assertDatabaseHas('inventory_items', ['guild_id' => $guild->id, 'item_code' => $code, 'equipped_adventurer_id' => null]);
        $this->assertDatabaseHas('guild_materials', $stock + ['quantity' => 6]);
        $this->getJson('/api/v1/workshop')->assertOk()->assertJsonCount(1, 'data.jobs')->assertJsonPath('data.jobs.0.kind', 'process');
    }

    public function test_material_item_levels_follow_crafting_bands_and_normal_raid_levels(): void
    {
        $this->seed();

        foreach ([
            'bog-iron' => 2,
            'forge-iron-ingot' => 2,
            'ember-shard' => 4,
            'forge-ember-shard-refined' => 4,
            'frontier-31-stock' => 40,
            'forge-embersteel-ingot' => 40,
            'catalyst-husk-herald' => 21,
            'catalyst-hollow-sovereign' => 60,
        ] as $code => $itemLevel) {
            $this->assertDatabaseHas('material_definitions', ['code' => $code, 'item_level' => $itemLevel]);
        }

        $user = User::factory()->create();
        $user->guild()->create(['name' => 'Wardens']);
        $processing = $this->actingAs($user)->getJson('/api/v1/workshop')->assertOk()->json('data.processing');

        $this->assertSame(2, array_column($processing, 'item_level', 'material')['bog-iron']);
    }

    public function test_ready_recipes_cover_all_unlocked_levels_and_require_stock_and_gold(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $guild->forceFill(['gold' => 28])->save();
        $this->actingAs($user);
        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'forge-iron-ingot', 'quantity' => 3]);

        $codes = array_column($this->getJson('/api/v1/workshop?level=3&ready=1')->assertOk()
            ->assertJsonPath('data.ready_only', true)->json('data.recipes'), 'code');
        $this->assertContains('forge-1-common-sword', $codes);
        $this->assertContains('forge-2-common-sword', $codes);
        $this->assertContains('forge-1-uncommon-sword', $codes);
        $this->assertNotContains('forge-2-uncommon-sword', $codes);
        $this->assertNotContains('forge-1-common-bow', $codes);
        $this->assertNotContains('forge-3-common-sword', $codes);

        $this->start(['kind' => 'forge', 'item_level' => 2, 'recipe' => 'forge-2-common-sword'])->assertCreated();
        $this->getJson('/api/v1/workshop?ready=1')->assertOk()->assertJsonCount(0, 'data.recipes');
    }

    public function test_workshop_scheduling_adds_one_waiting_slot_per_completed_rank(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $guild->forceFill(['hall_level' => 4, 'gold' => 50000])->save();
        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'bog-iron', 'quantity' => 30]);
        $url = '/api/v1/guild/hall/research';
        $this->postJson($url, ['code' => 'workshop_queue', 'rank' => 1])
            ->assertConflict()->assertJsonPath('code', 'research_locked');
        $this->getJson('/api/v1/workshop')->assertOk()->assertJsonPath('data.waiting_limit', 2);

        foreach ([1 => [5, 6], 2 => [15, 12], 3 => [30, 24]] as $rank => [$hallLevel, $hours]) {
            $guild->refresh()->forceFill(['hall_level' => $hallLevel])->save();
            $this->postJson($url, ['code' => 'workshop_queue', 'rank' => $rank])
                ->assertOk()->assertJsonPath('data.active.rank', $rank);
            $this->getJson('/api/v1/workshop')->assertOk()->assertJsonPath('data.waiting_limit', 1 + $rank);

            $this->travel($hours)->hours();
            $waitingLimit = 2 + $rank;
            $this->getJson('/api/v1/workshop')->assertOk()->assertJsonPath('data.waiting_limit', $waitingLimit);
            $payload = ['kind' => 'process', 'material' => 'bog-iron', 'quantity' => 1];
            $this->start($payload)->assertCreated()->assertJsonPath('data.status', 'active');
            for ($index = 0; $index < $waitingLimit; $index++) {
                $this->start($payload)->assertCreated()->assertJsonPath('data.status', 'queued');
            }
            $this->start($payload)->assertConflict()->assertJsonPath('code', 'workshop_queue_full');
        }
    }

    public function test_staff_recipe_crafts_the_previewed_int_core_weapon(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $code = 'forge-40-rare-staff';
        $request = ['kind' => 'forge', 'item_level' => 40, 'recipe' => $code];
        $this->start($request)->assertConflict()->assertJsonPath('code', 'recipe_locked');
        $guild->forceFill(['hall_level' => 30, 'gold' => 1000, 'research_ranks' => ['forge_gold' => 1]])->save();
        $recipes = WorkshopCatalog::recipes(40);
        $recipe = $recipes[$code];
        $this->assertArrayNotHasKey("$code-int", $recipes);
        $board = collect($this->getJson('/api/v1/workshop?level=40')->assertOk()->json('data.recipes'));
        $preview = $board->firstWhere('code', $code);
        $this->assertSame(365, $recipe['gold']);
        $this->assertSame(346, $preview['gold']);
        $this->assertSame(1, $preview['combat_bonuses']['percentages']['int']);
        foreach ($recipe['inputs'] as $material => $quantity) {
            DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => $material, 'quantity' => $quantity]);
        }
        $this->start($request)->assertCreated();
        $this->assertSame(654, $guild->fresh()->gold);
        $this->travel($recipe['minutes'])->minutes();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->assertDatabaseHas('inventory_items', ['guild_id' => $guild->id, 'item_code' => $code]);
        $this->assertSame($preview['combat_bonuses'], ItemDefinition::findOrFail($code)->combatBonuses());
    }

    public function test_processing_queue_reserves_stock_reorders_and_catches_up_offline(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'bog-iron', 'quantity' => 8]);
        $payload = ['kind' => 'process', 'material' => 'bog-iron', 'quantity' => 1];

        $active = $this->start($payload)->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
        $first = $this->start($payload)->assertCreated()->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.starts_at', now('UTC')->addMinutes(5)->toISOString())->json('data.id');
        $key = (string) Str::uuid();
        $lastPayload = [...$payload, 'quantity' => 2];
        $last = $this->start($lastPayload, $key)->assertCreated()
            ->assertJsonPath('data.due_at', now('UTC')->addMinutes(20)->toISOString())->json('data.id');
        $this->start($lastPayload, $key)->assertOk()->assertJsonPath('data.id', $last);
        $this->start($payload)->assertConflict()->assertJsonPath('code', 'workshop_queue_full');
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.waiting_limit', 2)
            ->assertJsonMissingPath('data.stock.bog-iron')->assertJsonCount(3, 'data.jobs');

        $this->deleteJson("/api/v1/workshop/jobs/$active")->assertConflict()->assertJsonPath('code', 'workshop_job_locked');
        $this->postJson("/api/v1/workshop/jobs/$last/move-up")->assertOk()
            ->assertJsonPath('data.starts_at', now('UTC')->addMinutes(5)->toISOString())
            ->assertJsonPath('data.due_at', now('UTC')->addMinutes(15)->toISOString());
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.jobs.2.id', $first)
            ->assertJsonPath('data.jobs.2.starts_at', now('UTC')->addMinutes(15)->toISOString());

        $this->deleteJson("/api/v1/workshop/jobs/$last")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->deleteJson("/api/v1/workshop/jobs/$last")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->start($lastPayload, $key)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.stock.bog-iron', 4)
            ->assertJsonPath('data.jobs.1.id', $first)
            ->assertJsonPath('data.jobs.1.due_at', now('UTC')->addMinutes(10)->toISOString())
            ->assertJsonCount(2, 'data.jobs');
        $this->start(['kind' => 'forge', 'item_level' => 1, 'recipe' => 'forge-1-common-sword'])
            ->assertConflict()->assertJsonPath('code', 'workshop_busy');

        $this->travel(30)->minutes();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.stock.forge-iron-ingot', 2)
            ->assertJsonPath('data.jobs.0.id', $first)->assertJsonPath('data.jobs.0.status', 'completed');
        $this->assertDatabaseHas('guild_notifications', ['guild_id' => $guild->id, 'title' => 'Workshop Jobs Complete']);
        $this->assertDatabaseMissing('guild_notifications', ['guild_id' => $guild->id, 'title' => 'Materials Processed']);
        $this->start(['kind' => 'forge', 'item_level' => 1, 'recipe' => 'forge-1-common-sword'])
            ->assertCreated()->assertJsonPath('data.status', 'active');
    }

    public function test_forging_queue_refunds_reserved_gold_and_excludes_other_guilds(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $gold = $guild->gold;
        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'forge-iron-ingot', 'quantity' => 4]);
        $payload = ['kind' => 'forge', 'item_level' => 1, 'recipe' => 'forge-1-common-sword'];
        $this->start($payload)->assertCreated()->assertJsonPath('data.status', 'active');
        $queued = $this->start($payload)->assertCreated()->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.due_at', now('UTC')->addMinutes(30)->toISOString())->json('data.id');
        $this->assertSame($gold - 36, $guild->refresh()->gold);
        $this->start($payload)->assertConflict()->assertJsonPath('code', 'insufficient_materials');
        $this->start(['kind' => 'process', 'material' => 'bog-iron', 'quantity' => 1])
            ->assertConflict()->assertJsonPath('code', 'workshop_busy');

        $other = User::factory()->create();
        $other->guild()->create(['name' => 'Outsiders']);
        $this->actingAs($other);
        $this->deleteJson("/api/v1/workshop/jobs/$queued")->assertNotFound();
        $this->postJson("/api/v1/workshop/jobs/$queued/move-up")->assertNotFound();

        $this->actingAs($user);
        $this->deleteJson("/api/v1/workshop/jobs/$queued")->assertOk();
        $this->assertSame($gold - 18, $guild->refresh()->gold);
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.stock.forge-iron-ingot', 2);
        $queued = $this->start($payload)->assertCreated()->json('data.id');

        $this->travel(15)->minutes();
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.jobs.0.id', $queued)
            ->assertJsonPath('data.jobs.0.status', 'active')
            ->assertJsonPath('data.jobs.0.due_at', now('UTC')->addMinutes(15)->toISOString());
        $this->deleteJson("/api/v1/workshop/jobs/$queued")->assertConflict()->assertJsonPath('code', 'workshop_job_locked');
        $this->travel(20)->minutes();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->assertSame(2, $guild->inventoryItems()->where('item_code', 'forge-1-common-sword')->count());
        $this->assertSame($gold - 36, $guild->refresh()->gold);
    }

    public function test_material_sources_link_processed_ingredients_to_raw_drops_and_show_raid_requirements(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $url = '/api/v1/workshop/material-sources';
        $this->getJson("$url?material=forge-iron-ingot")->assertOk()->assertJsonPath('data.hall_level', 1)
            ->assertJsonFragment(['materials' => ['Bog Iron']]);
        $this->getJson("$url?material=catalyst-hollow-sovereign")->assertOk()
            ->assertJsonFragment(['code' => 'raid-hollow-sovereign-hard', 'hall_level' => 30, 'needs_normal_clear' => true]);
    }

    public function test_processing_and_forging_settle_once_and_share_the_stash(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);

        $this->start(['kind' => 'mine'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->start(['kind' => 'process', 'material' => 'crown-ore', 'quantity' => 1])
            ->assertConflict()->assertJsonPath('code', 'processing_locked');
        $processing = ['kind' => 'process', 'material' => 'bog-iron', 'quantity' => 2];
        $this->start($processing)->assertConflict()->assertJsonPath('code', 'insufficient_materials');
        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'bog-iron', 'quantity' => 4]);

        $key = (string) Str::uuid();
        $job = $this->start($processing, $key)->assertCreated()->assertJsonPath('data.quantity', 2)
            ->assertJsonPath('data.due_at', now('UTC')->addMinutes(10)->toISOString())->json('data.id');
        $this->start($processing, $key)->assertOk()->assertJsonPath('data.id', $job);
        $forge = ['kind' => 'forge', 'item_level' => 1, 'recipe' => 'forge-1-common-sword'];
        $this->start($forge)->assertConflict()->assertJsonPath('code', 'workshop_busy');

        $this->travel(10)->minutes();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->getJson('/api/v1/workshop?level=1')->assertJsonPath('data.stock.forge-iron-ingot', 2)
            ->assertJsonMissingPath('data.stock.bog-iron');

        $gold = $guild->refresh()->gold;
        $key = (string) Str::uuid();
        $this->start($forge, $key)->assertCreated()->assertJsonPath('data.due_at', now('UTC')->addMinutes(15)->toISOString());
        $this->start($forge, $key)->assertOk();
        $this->assertSame($gold - 18, $guild->refresh()->gold);
        $this->assertDatabaseMissing('inventory_items', ['item_code' => 'forge-1-common-sword']);
        $this->travel(15)->minutes();
        $this->getJson('/api/v1/workshop?level=1')->assertJsonMissingPath('data.stock.forge-iron-ingot');
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->assertSame(1, $guild->inventoryItems()->where('item_code', 'forge-1-common-sword')->count());
        $this->assertDatabaseHas('item_definitions', ['code' => 'forge-1-common-sword', 'item_level' => 1]);
    }

    public function test_crafting_unlocks_match_hall_progression_and_raid_catalysts(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $this->start(['kind' => 'forge', 'recipe' => 'forge-60-legendary-sword', 'item_level' => 60])
            ->assertConflict()->assertJsonPath('code', 'recipe_locked');
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.cap', 3)
            ->assertJsonMissing(['rarity' => 'epic']);

        $guild->forceFill(['hall_level' => 9])->save();
        $board = $this->getJson('/api/v1/workshop?level=20')->assertOk()->assertJsonPath('data.cap', 21)->json('data');
        $epic = collect($board['recipes'])->firstWhere('code', 'forge-20-epic-sword');
        $this->assertSame(120, $epic['minutes']);
        $this->assertSame(135, $epic['gold']);
        $this->assertSame([
            'forge-fenward-ingot' => 4, 'catalyst-husk-herald' => 2,
        ], array_column($epic['inputs'], 'quantity', 'code'));
        $raid = Quest::findOrFail('raid-husk-herald');
        $this->assertSame(1, collect($raid->loot_table['materials'])->firstWhere('code', 'catalyst-husk-herald')['min']);

        $guild->forceFill(['hall_level' => 30])->save();
        $this->getJson('/api/v1/workshop?level=59')->assertJsonMissing(['rarity' => 'legendary']);
        $this->getJson('/api/v1/workshop?level=60')->assertJsonFragment(['code' => 'forge-60-legendary-sword'])
            ->assertJsonFragment(['code' => 'catalyst-hollow-sovereign', 'quantity' => 4]);
    }

    public function test_recipes_use_processed_materials_for_their_equipment_type(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $board = $this->getJson('/api/v1/workshop?level=1')->assertOk()->json('data');
        $expected = [
            'sword' => 'forge-iron-ingot', 'mace' => 'forge-iron-ingot', 'heavy' => 'forge-iron-ingot', 'mail' => 'forge-iron-ingot',
            'bow' => 'forge-ashwood-timber-plank', 'crossbow' => 'forge-ashwood-timber-plank', 'staff' => 'forge-ashwood-timber-plank',
            'leather' => 'forge-rough-hide-leather', 'cloth' => 'forge-flax-fiber-cloth', 'charm' => 'forge-river-amber-refined',
            'signet' => 'forge-river-amber-refined', 'brooch' => 'forge-river-amber-refined',
            'focus' => 'forge-river-amber-refined', 'reliquary' => 'forge-river-amber-refined',
        ];
        foreach ($expected as $type => $material) {
            $recipe = collect($board['recipes'])->firstWhere('code', "forge-1-common-$type");
            $this->assertSame([$material], array_column($recipe['inputs'], 'code'));
        }
        foreach (['ashwood-timber' => 'plank', 'rough-hide' => 'leather', 'flax-fiber' => 'cloth', 'river-amber' => 'refined'] as $raw => $suffix) {
            DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => $raw, 'quantity' => 2]);
            $this->start(['kind' => 'process', 'material' => $raw, 'quantity' => 1])->assertCreated();
            $this->travel(3)->minutes();
            $this->getJson('/api/v1/workshop?level=1')->assertJsonPath("data.stock.forge-$raw-$suffix", 1)
                ->assertJsonMissingPath("data.stock.$raw");
        }
        $charm = ['kind' => 'forge', 'item_level' => 1, 'recipe' => 'forge-1-common-charm'];
        DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => 'river-amber', 'quantity' => 2]);
        $this->start($charm)->assertConflict()->assertJsonPath('code', 'insufficient_materials');
        $this->start(['kind' => 'process', 'material' => 'river-amber', 'quantity' => 1])->assertCreated();
        $this->travel(3)->minutes();
        $this->start($charm)->assertCreated();
        $this->travel(15)->minutes();
        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->assertDatabaseHas('inventory_items', ['guild_id' => $guild->id, 'item_code' => 'forge-1-common-charm']);
    }

    public function test_alternate_materials_can_be_processed_or_forged(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $guild->forceFill(['hall_level' => 30])->save();
        $this->actingAs($user);

        foreach ([
            [3, 'ember', 'ember-shard', 'int'],
            [9, 'starfall', 'starfall-fragment', 'agi'],
        ] as [$level, $variant, $material, $stat]) {
            $recipes = collect($this->getJson("/api/v1/workshop?level=$level")->assertOk()->json('data.recipes'));
            $charm = $recipes->firstWhere('code', "forge-$level-common-$variant-charm");
            $standard = $recipes->firstWhere('code', "forge-$level-common-charm");
            $this->assertSame(["forge-$material-refined"], array_column($charm['inputs'], 'code'));
            $this->assertSame(array_sum($standard['combat_bonuses']['attributes']), $charm['combat_bonuses']['attributes'][$stat]);
        }

        foreach (['frontier-31-stock' => 'forge-embersteel-ingot', 'frontier-41-stock' => 'forge-starforged-ingot'] as $raw => $ingot) {
            DB::table('guild_materials')->insert(['guild_id' => $guild->id, 'material_code' => $raw, 'quantity' => 2]);
            $this->start(['kind' => 'process', 'material' => $raw, 'quantity' => 1])->assertCreated();
            $this->travel(20)->minutes();
            $this->getJson('/api/v1/workshop')->assertJsonPath("data.stock.$ingot", 1);
        }
    }

    public function test_retiring_quarry_preserves_ore_and_pending_workshop_jobs(): void
    {
        $this->seed();
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        DB::table('material_definitions')->insert([
            'code' => 'quarry-iron-ore', 'name' => 'Quarried Iron Ore',
            'rarity' => 'common', 'source_level_min' => 1, 'source_level_max' => 60,
        ]);
        DB::table('guild_materials')->insert([
            ['guild_id' => $guild->id, 'material_code' => 'quarry-iron-ore', 'quantity' => 3],
            ['guild_id' => $guild->id, 'material_code' => 'bog-iron', 'quantity' => 4],
        ]);
        $guild->workshopJobs()->create([
            'kind' => 'mine', 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('0', 64),
            'due_at' => now('UTC'), 'output' => ['material_code' => 'quarry-iron-ore', 'name' => 'Quarried Iron Ore', 'quantity' => 2],
        ]);
        $processing = $guild->workshopJobs()->create([
            'kind' => 'process', 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('0', 64),
            'due_at' => now('UTC')->addHour(),
            'output' => ['material_code' => 'forge-iron-ingot', 'name' => 'Iron Ingot', 'quantity' => 1],
            'reserved_cost' => ['materials' => ['quarry-iron-ore' => 1], 'gold' => 0],
        ]);

        $migration = require database_path('migrations/2026_11_27_034613_retire_quarry_materials.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseMissing('material_definitions', ['code' => 'quarry-iron-ore']);
        $this->assertSame(['bog-iron' => 1], $processing->refresh()->reserved_cost['materials']);

        $this->artisan('workshop:complete-jobs')->assertSuccessful();
        $this->getJson('/api/v1/workshop')->assertJsonPath('data.stock.bog-iron', 9)->assertJsonMissingPath('data.stock.quarry-iron-ore');
        $this->start(['kind' => 'process', 'material' => 'quarry-iron-ore', 'quantity' => 1])
            ->assertUnprocessable();
        $this->start(['kind' => 'process', 'material' => 'bog-iron', 'quantity' => 1])
            ->assertCreated()->assertJsonPath('data.name', 'Iron Ingot');
    }

    private function start(array $data, ?string $key = null): TestResponse
    {
        return $this->postJson('/api/v1/workshop/jobs', $data, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }
}
