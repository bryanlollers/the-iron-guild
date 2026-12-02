<?php

namespace Tests\Feature;

use App\Actions\Expeditions\SettleExpedition;
use App\Game\Combat\CombatSimulator;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Roster\Progression;
use App\Game\SiegeCatalog;
use App\Models\Expedition;
use App\Models\Guild;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\TestCase;

class SiegeExpeditionTest extends TestCase
{
    use RefreshDatabase;

    public function test_siege_is_a_separate_contract_with_maximum_hall_and_full_lineup_requirements(): void
    {
        $this->seed();
        $this->getJson('/api/v1/siege')->assertUnauthorized();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'The Wardens']);
        $this->actingAs($user);
        $this->getJson('/api/v1/siege')->assertOk()->assertJsonPath('data.raid_size', 24)
            ->assertJsonPath('data.required_hall_level', 30)->assertJsonPath('data.siege_wipe_turn', 12)
            ->assertJsonPath('data.siege_wave_names', SiegeCatalog::WAVE_NAMES)
            ->assertJsonPath('data.siege_recovery_percent', 30)
            ->assertJsonCount(8, 'data.waves');
        $party = $guild->parties()->create(['name' => 'The Crown Company']);
        $party->forceFill(['kind' => 'siege', 'siege_formations' => array_fill(0, 6, 'standard')])->save();
        $payload = ['party_id' => (string) $party->id, 'quest_code' => SiegeCatalog::CODE];
        $this->postJson('/api/v1/expeditions', $payload, ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'raid_locked');
        $guild->forceFill(['hall_level' => 30])->save();
        $member = $guild->adventurers()->create(['name' => 'Guard', 'class_code' => 'warrior']);
        $party->members()->attach($member, ['guild_id' => $guild->id, 'slot' => 1]);
        $this->postJson('/api/v1/expeditions', $payload, ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $this->getJson('/api/v1/siege')->assertOk()->assertJsonPath(
            "data.party_issues.{$party->id}",
            'The Siege requires six full parties of level 60 adventurers in saved order.',
        );
        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonMissing(['code' => SiegeCatalog::CODE]);
    }

    public function test_siege_settlement_records_clears_replay_and_the_victory_title_once(): void
    {
        $expedition = $this->dispatchSiege();
        $this->prepareEncounter($expedition);

        app(SettleExpedition::class)->handle($expedition->id);
        app(SettleExpedition::class)->handle($expedition->id);

        $this->assertDatabaseCount('expedition_journals', 1);
        $this->assertDatabaseCount('inventory_items', 3);
        $this->assertDatabaseHas('guild_materials', ['guild_id' => $expedition->guild_id, 'material_code' => SiegeEquipment::SIGIL_CODE, 'quantity' => 6]);
        $this->getJson('/api/v1/expeditions/'.$expedition->id.'/journal')->assertOk()
            ->assertJsonPath('data.outcome', 'victory')
            ->assertJsonPath('data.rewards.cleared_waves', range(1, 8))
            ->assertJsonPath('data.rewards.siege_loot.*.wave', [6, 7, 8])
            ->assertJsonPath('data.rewards.siege_loot.*.item_code', [
                'siege-mantle-of-the-silent-bastion', 'siege-mail-of-the-unbroken-oath', 'siege-oath-of-the-last-watch',
            ])
            ->assertJsonPath('data.rewards.siege_loot.2.equipment.rarity', 'legendary')
            ->assertJsonPath('data.rewards.siege_loot.2.equipment.item_level', SiegeEquipment::ITEM_LEVEL)
            ->assertJsonPath('data.rewards.materials.0.code', SiegeEquipment::SIGIL_CODE)
            ->assertJsonPath('data.rewards.materials.0.quantity', 6)
            ->assertJsonPath('data.rewards.gold', 0)
            ->assertJsonPath('data.replay_available', true)
            ->assertJsonCount(8, 'data.battle_waves');
        $this->getJson('/api/v1/expeditions/'.$expedition->id.'/replay')->assertOk()
            ->assertJsonPath('ruleset_version', CombatSimulator::SIEGE_VERSION)
            ->assertJsonFragment(['type' => 'lanes_changed']);
        $this->getJson('/api/v1/guild/achievements')->assertOk()->assertJsonFragment([
            'code' => 'crown-fallen-iron-earned', 'progress' => 1, 'title' => 'The Iron Guild',
        ]);
    }

    public function test_turn_twelve_wipes_the_entire_siege_before_actions_and_preserves_cleared_waves(): void
    {
        $expedition = $this->dispatchSiege();
        $this->prepareEncounter($expedition, stallBoss: true);

        app(SettleExpedition::class)->handle($expedition->id);

        $expedition->refresh();
        $this->assertSame('defeat', $expedition->outcome);
        $this->assertSame(range(1, 7), $expedition->reward_summary['cleared_waves']);
        $this->assertSame([6], array_column($expedition->reward_summary['siege_loot'], 'wave'));
        $this->assertSame(['siege-mantle-of-the-silent-bastion'], array_column($expedition->reward_summary['siege_loot'], 'item_code'));
        $this->assertDatabaseCount('inventory_items', 1);
        $this->assertDatabaseHas('guild_materials', ['guild_id' => $expedition->guild_id, 'material_code' => SiegeEquipment::SIGIL_CODE, 'quantity' => 6]);
        $this->assertSame(24, Guild::findOrFail($expedition->guild_id)->adventurers()->whereNotNull('recovering_until')->count());
        $events = collect($expedition->journal->replay['events']);
        $this->assertTrue($events->contains(static fn (array $event): bool => $event['wave'] === 8
            && ($event['turn'] ?? null) === 12 && ($event['order'] ?? null) === []));
        $this->assertFalse($events->contains(static fn (array $event): bool => $event['wave'] === 8
            && ($event['turn'] ?? 0) >= 12 && $event['type'] === 'action'));
    }

    private function dispatchSiege(): Expedition
    {
        $this->seed();
        Bus::fake();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'The Wardens']);
        $guild->forceFill(['hall_level' => 30, 'research_ranks' => ['raid_appraisal' => 3]])->save();
        $this->actingAs($user);
        $party = $guild->parties()->create(['name' => 'The Crown Company']);
        $party->forceFill(['kind' => 'siege', 'siege_formations' => array_fill(0, 6, 'standard')])->save();
        foreach (range(1, 24) as $slot) {
            $member = $guild->adventurers()->create(['name' => "Guard $slot", 'class_code' => 'warrior']);
            $member->forceFill(['xp' => Progression::xpForLevel(60)])->save();
            $party->members()->attach($member, ['guild_id' => $guild->id, 'slot' => $slot]);
        }
        $payload = ['party_id' => (string) $party->id, 'quest_code' => SiegeCatalog::CODE];
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $id = $this->postJson('/api/v1/expeditions', $payload, $headers)
            ->assertCreated()->assertJsonCount(24, 'data.members')->assertJsonCount(6, 'data.siege_formations')->json('data.id');
        $this->postJson('/api/v1/expeditions', $payload, $headers)->assertOk()->assertJsonPath('data.id', $id);

        $expedition = Expedition::findOrFail($id);
        $this->assertArrayNotHasKey('raid_appraisal_chance', $expedition->input_snapshot);

        return $expedition;
    }

    private function prepareEncounter(Expedition $expedition, bool $stallBoss = false): void
    {
        $snapshot = $expedition->input_snapshot;
        foreach ($snapshot['members'] as &$member) {
            $member['combat']['max_hp'] = 100000;
            $member['combat']['attack'] = 1000;
        }
        unset($member);
        foreach ($snapshot['waves'] as &$wave) {
            foreach ($wave as &$enemy) {
                $enemy['combat']['max_hp'] = 1;
                $enemy['combat']['attack'] = 1;
            }
            unset($enemy);
        }
        unset($wave);
        if ($stallBoss) {
            $snapshot['waves'][7][3]['combat']['max_hp'] = 10000000;
        }

        $expedition->forceFill(['input_snapshot' => $snapshot, 'due_at' => now()->subSecond(), 'seed' => str_repeat('ab', 32)])->save();
    }
}
