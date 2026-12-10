<?php

namespace Tests\Feature;

use App\Actions\Expeditions\SettleExpedition;
use App\Game\Combat\CombatRules;
use App\Game\Combat\CombatSimulator;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use App\Jobs\ResolveExpedition;
use App\Models\Expedition;
use App\Models\ExpeditionJournal;
use App\Models\Guild;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class ExpeditionTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_combat_power_backfill_preserves_saved_scores_and_other_snapshot_fields(): void
    {
        $this->seed();
        Bus::fake();
        [, $party] = $this->createParty(120);
        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $expedition = Expedition::findOrFail($id);
        $snapshot = $expedition->input_snapshot;
        $profile = CharacterAttributes::profile(AdventurerClass::Warrior, 60, [], legacyProgression: true, legacySkills: true);
        $snapshot['members'] = [
            ['name' => 'Saved', 'combat_power' => 500],
            ['name' => 'Combined', 'general_combat_power' => 320, 'combat_stat_bonus' => 2.5],
            ['name' => 'Scaled', 'base_combat_power' => 200, 'combat_power_multiplier' => 1.25],
            ['name' => 'Estimated', 'class_code' => 'warrior',
                'combat' => array_diff_key(CombatRules::ally($profile, 60, withSkills: true), ['skill_rework' => true])],
            ['name' => 'Unknown'],
        ];
        $snapshot['empty_map'] = (object) [];
        $expedition->forceFill(['input_snapshot' => $snapshot])->save();

        $migration = require database_path('migrations/2026_12_02_000003_store_historical_expedition_combat_power.php');
        $migration->up();
        $raw = $expedition->refresh()->getRawOriginal('input_snapshot');
        $migration->up();

        $this->assertSame($raw, $expedition->refresh()->getRawOriginal('input_snapshot'));
        $this->assertInstanceOf(\stdClass::class, json_decode($raw, flags: JSON_THROW_ON_ERROR)->empty_map);
        foreach ([1 => 323, 2 => 250, 3 => 824] as $index => $power) {
            $snapshot['members'][$index]['combat_power'] = $power;
        }
        $snapshot['empty_map'] = [];
        $this->assertSame($snapshot, $expedition->input_snapshot);
        $this->getJson("/api/v1/expeditions/$id")->assertOk()
            ->assertJsonPath('data.members.*.combat_power', [500, 323, 250, 824, null]);
    }

    public function test_current_expeditions_remain_readable_and_retired_expeditions_are_excluded(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        [$guild, $firstParty] = $this->createParty(120);
        $guild->forceFill(['hall_level' => 2])->save();
        [, $secondParty] = $this->createParty(120, $guild);

        $this->getJson('/api/v1/quests')->assertOk()->assertJsonCount(180, 'data')
            ->assertJsonPath('data.*.combat_model', array_fill(0, 180, 'turn-based'));
        $rounds = $this->dispatch($firstParty, (string) Str::uuid())->assertCreated()->json('data.id');
        $legacyKey = (string) Str::uuid();
        $timeline = $this->dispatch($secondParty, $legacyKey, 'frontier-1-normal')->assertCreated()->json('data.id');
        $legacyExpedition = Expedition::findOrFail($timeline);
        $legacyExpedition->forceFill(['ruleset_version' => 4])->save();
        $migration = require database_path('migrations/2026_11_27_052349_require_completed_legacy_expeditions.php');
        try {
            $migration->up();
            $this->fail('The migration must reject unresolved legacy expeditions.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Wait for 1 legacy expedition', $exception->getMessage());
        }

        $this->getJson('/api/v1/guild')->assertOk()->assertJsonCount(1, 'data.active_expeditions');
        $this->getJson("/api/v1/parties/$secondParty")->assertOk()->assertJsonPath('data.locked', false);
        $this->dispatch($secondParty, $legacyKey, 'frontier-1-normal')->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');

        $legacyExpedition->forceFill([
            'status' => Expedition::COMPLETED,
            'outcome' => 'victory', 'completed_at' => now('UTC'),
            'reward_summary' => ['gold' => 0, 'xp_awards' => [], 'loot' => null, 'materials' => []],
        ])->save();
        $legacyExpedition->journal()->create(['schema_version' => 1, 'events' => [], 'replay' => ['schema_version' => 1]]);
        $migration->up();
        $this->getJson("/api/v1/expeditions/$rounds")->assertOk()->assertJsonPath('data.combat_model', 'turn-based');
        $this->getJson('/api/v1/expeditions')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rounds);
        $this->getJson('/api/v1/expeditions?status=completed')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/expeditions/$timeline")->assertNotFound();
        $achievements = collect($this->getJson('/api/v1/guild/achievements')->assertOk()->json('data.achievements'));
        $this->assertSame(0, $achievements->firstWhere('code', 'first-contract')['progress']);
        $this->assertFalse($guild->victoriousQuestCodes()->has('frontier-1-normal'));

        $this->travel(5)->minutes();
        $settlement = app(SettleExpedition::class);
        $settlement->handle((int) $rounds);
        $settlement->handle((int) $timeline);

        $turnExpedition = Expedition::findOrFail($rounds);
        $this->assertSame(CombatSimulator::REPLAY_VERSION, (int) $turnExpedition->ruleset_version);
        $this->assertArrayNotHasKey('action_speed', $turnExpedition->input_snapshot['members'][0]['combat']);
        $this->assertArrayNotHasKey('attack_speed', $turnExpedition->input_snapshot['enemies'][0]['combat']);
        $this->getJson("/api/v1/expeditions/$rounds/journal")->assertOk()
            ->assertJsonPath('data.combat_model', 'turn-based')->assertJsonPath('data.replay_available', true)
            ->assertJsonCount(1, 'data.battle_waves')
            ->assertJsonPath('data.battle_waves.0.lanes.0.name', 'Shared Battle')
            ->assertJsonPath('data.battle_waves.0.lanes.0.combatants.0.id', 'ally:1');
        $this->getJson("/api/v1/expeditions/$timeline/journal")->assertNotFound();
        $this->getJson("/api/v1/expeditions/$timeline/replay")->assertNotFound();
        $this->assertDatabaseHas('expeditions', ['id' => $timeline, 'ruleset_version' => 4, 'status' => Expedition::COMPLETED]);
        $this->assertDatabaseHas('expedition_journals', ['expedition_id' => $timeline]);
        $replay = $this->getJson("/api/v1/expeditions/$rounds/replay")->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"iron-guild-replay-$rounds.json\"")
            ->assertJsonPath('schema_version', 1)
            ->assertJsonPath('encounter.difficulty', 'easy')
            ->assertJsonMissingPath('seed')->json();
        $this->assertSame(range(1, count($replay['events'])), array_column($replay['events'], 'seq'));
        $this->assertSame('wave_started', $replay['events'][0]['type']);
        $this->assertContains('ally:1', array_column($replay['combatants'], 'id'));
        $this->assertContains('ally:1', $replay['events'][1]['order']);
        $taunt = array_find($replay['events'], static fn (array $event): bool => $event['type'] === 'action' && $event['skill'] === 'taunt');
        $this->assertNotNull($taunt);
        $this->assertSame('ally:1', $taunt['actor_id']);
        $damage = array_find($replay['events'], static fn (array $event): bool => $event['type'] === 'damage');
        $this->assertNotNull($damage);
        $this->assertSame($damage['hp_before'] - $damage['hp_after'], $damage['amount']);
        $this->assertSame('action', array_find($replay['events'], static fn (array $event): bool => $event['type'] === 'action'
            && $event['action_id'] === $damage['action_id'])['type']);
        $other = User::factory()->create();
        $other->guild()->create(['name' => 'Other Watch']);
        $this->actingAs($other);
        $this->getJson("/api/v1/expeditions/$rounds/replay")->assertNotFound();
    }

    public function test_recovery_and_settlement_ignore_pending_expeditions_with_retired_rulesets(): void
    {
        $this->seed();
        $this->freezeSecond();
        Bus::fake();
        [, $party] = $this->createParty(120);
        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $expedition = Expedition::findOrFail($id);
        $expedition->forceFill(['ruleset_version' => 11])->save();
        $this->travelTo($expedition->due_at->addMinutes(3));

        $this->artisan('expeditions:recover')->assertSuccessful();
        Bus::assertDispatchedTimes(ResolveExpedition::class, 1);
        app(SettleExpedition::class)->handle((int) $id);

        $this->assertSame(Expedition::PENDING, $expedition->refresh()->status);
        $this->assertDatabaseMissing('expedition_journals', ['expedition_id' => $id]);
        $this->dispatch($party, (string) Str::uuid())->assertCreated();
    }

    public function test_completed_history_pages_use_completion_time_with_a_stable_tie_breaker(): void
    {
        $this->seed();
        [, $party] = $this->createParty(0);
        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $base = Expedition::findOrFail($id);
        $base->forceFill([
            'status' => Expedition::COMPLETED,
            'started_at' => '2026-01-01 00:00:00.000000',
            'completed_at' => '2026-01-01 00:20:00.123456',
        ])->save();
        $tied = $base->replicate()->forceFill(['dispatch_key' => (string) Str::uuid()]);
        $tied->save();
        $laterStart = $base->replicate()->forceFill([
            'dispatch_key' => (string) Str::uuid(),
            'started_at' => '2026-01-01 00:05:00.000000',
            'completed_at' => '2026-01-01 00:20:00.123455',
        ]);
        $laterStart->save();

        $url = '/api/v1/expeditions?status=completed&per_page=1';
        $cursor = null;
        foreach ([$tied, $base, $laterStart] as $expected) {
            $page = $this->getJson($url.($cursor === null ? '' : '&cursor='.$cursor))->assertOk()
                ->assertJsonPath('data.0.id', (string) $expected->id);
            $cursor = $page->json('meta.next_cursor');
        }
        $this->assertNull($cursor);
    }

    public function test_dispatch_snapshots_formation_and_research_perks(): void
    {
        $this->seed();
        $this->freezeSecond();
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(0);
        [, , $second] = $this->createParty(0, $guild);
        $guild->forceFill(['hall_level' => 30, 'research_ranks' => ['attributes' => 3, 'recovery' => 2, 'gold' => 3, 'quest_time' => 3, 'raid_appraisal' => 3]])->save();
        $lineup = [
            'name' => 'Wardens', 'member_ids' => [$member, $second], 'formation_type' => 'shield_wall',
        ];
        $baseSpeed = $guild->adventurers()->findOrFail($member)->combatProfile()['derived']['speed'];
        $this->putJson("/api/v1/parties/$party", $lineup)->assertConflict()->assertJsonPath('code', 'formation_locked');
        $guild->forceFill(['research_project' => 'speed', 'research_due_at' => now()->addMinute()])->save();
        $this->putJson("/api/v1/parties/$party", $lineup)->assertConflict()->assertJsonPath('code', 'formation_locked');
        $this->travel(1)->minute();
        $this->putJson("/api/v1/parties/$party", $lineup)->assertOk()->assertJsonPath('data.formation_type', 'shield_wall');
        $this->putJson("/api/v1/parties/$party", [...$lineup, 'formation_type' => 'spearhead'])
            ->assertConflict()->assertJsonPath('code', 'formation_locked');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.formation_drills_rank', 1);
        $guild->forceFill(['research_project' => null, 'research_due_at' => null,
            'research_ranks' => [...$guild->research_ranks, 'speed' => 2]])->save();
        $this->putJson("/api/v1/parties/$party", [...$lineup, 'formation_type' => 'spearhead'])
            ->assertOk()->assertJsonPath('data.formation_type', 'spearhead');
        $this->putJson("/api/v1/parties/$party", [...$lineup, 'formation_type' => 'assault'])
            ->assertConflict()->assertJsonPath('code', 'formation_locked');
        $guild->forceFill(['research_ranks' => [...$guild->research_ranks, 'speed' => 3]])->save();
        $this->putJson("/api/v1/parties/$party", [...$lineup, 'formation_type' => 'assault'])
            ->assertOk()->assertJsonPath('data.formation_type', 'assault');
        $this->putJson("/api/v1/parties/$party", $lineup)->assertOk();
        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()
            ->assertJsonPath('data.formation_type', 'shield_wall')->json('data.id');
        $expedition = Expedition::findOrFail($id);
        $snapshot = $expedition->input_snapshot;
        $this->assertTrue($snapshot['prioritized_targeting']);
        $this->assertArrayNotHasKey('raid_appraisal_chance', $snapshot);
        $profile = $guild->adventurers()->findOrFail($member)->combatProfile();
        $this->assertSame(15, $profile['attributes']['str']);
        $this->assertSame($profile['derived']['attack'], $snapshot['members'][0]['combat']['attack']);
        $this->assertSame($baseSpeed, $snapshot['members'][0]['combat']['speed']);
        $this->assertSame(10, $snapshot['members'][0]['combat']['damage_reduction']);
        $this->assertSame(5, $snapshot['members'][1]['combat']['damage_reduction']);
        // Level 1 recovers in five minutes; Field Medicine rank II shortens it by 10%, rounding back to five.
        $this->assertSame([5, 5], array_column($snapshot['members'], 'recovery_minutes'));
        $this->assertSame(intdiv(Quest::findOrFail('frontier-1-easy')->victory_gold * 115, 100), $snapshot['gold']);
        $this->assertTrue($expedition->due_at->equalTo(now()->addSeconds(51)));
    }

    public function test_victory_pays_dispatched_adventurers_from_the_researched_reward(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        [$guild, $party, $first] = $this->createParty(70_800);
        [, , $second] = $this->createParty(70_800, $guild);
        Quest::whereKey('frontier-1-easy')->update(['victory_gold' => 101]);
        $guild->forceFill(['hall_level' => 30, 'research_ranks' => ['gold' => 3]])->save();
        $this->putJson("/api/v1/parties/$party", ['name' => 'Wardens', 'member_ids' => [$first, $second], 'formation_type' => 'standard'])->assertOk();
        auth()->user()->unsetRelation('guild');
        $board = $this->getJson('/api/v1/quests')->assertOk()->json('data');
        $quest = collect($board)->firstWhere('code', 'frontier-1-easy');
        $this->assertSame(116, $quest['victory_gold']);
        $this->assertSame(111, $quest['net_victory_gold']);

        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $guild->forceFill(['research_ranks' => []])->save();
        $this->travel(61)->seconds();
        app(SettleExpedition::class)->handle((int) $id);
        app(SettleExpedition::class)->handle((int) $id);

        $this->getJson("/api/v1/expeditions/$id/journal")->assertOk()
            ->assertJsonPath('data.rewards.gross_gold', 116)
            ->assertJsonPath('data.rewards.adventurer_pay', 5)
            ->assertJsonPath('data.rewards.gold', 111)
            ->assertJsonPath('data.rewards.pay_awards.0.adventurer_id', $first)
            ->assertJsonPath('data.rewards.pay_awards.0.gold', 3)
            ->assertJsonPath('data.rewards.pay_awards.1.adventurer_id', $second)
            ->assertJsonPath('data.rewards.pay_awards.1.gold', 2);
        $this->assertSame(231, $guild->refresh()->gold);
    }

    public function test_retired_formations_are_mapped_without_rewriting_dispatched_expeditions(): void
    {
        $this->seed();
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(0);
        [, $raid] = $this->createParty(0, $guild);
        $guild->forceFill(['hall_level' => 30, 'research_ranks' => ['speed' => 1]])->save();

        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $expedition = Expedition::findOrFail($id);
        $snapshot = [...$expedition->input_snapshot, 'formation_type' => 'vanguard'];
        $expedition->forceFill(['input_snapshot' => $snapshot])->save();
        DB::table('parties')->where('id', $party)->update(['formation_type' => 'vanguard']);
        DB::table('parties')->where('id', $raid)->update(['kind' => 'raid', 'formation_type' => 'rear_guard']);

        $migration = require database_path('migrations/2026_11_22_125617_replace_retired_party_formations.php');
        $migration->up();

        $this->getJson("/api/v1/parties/$party")->assertOk()->assertJsonPath('data.formation_type', 'assault');
        $this->getJson("/api/v1/parties/$raid")->assertOk()->assertJsonPath('data.formation_type', 'spearhead');
        $this->getJson("/api/v1/expeditions/$id")->assertOk()->assertJsonPath('data.formation_type', 'vanguard');
        $this->assertSame($snapshot, $expedition->fresh()->input_snapshot);
        $this->postJson('/api/v1/parties', ['name' => 'Retired', 'member_ids' => [$member], 'formation_type' => 'rear_guard'])
            ->assertUnprocessable()->assertJsonValidationErrors('formation_type');
    }

    public function test_dispatch_persists_a_snapshot_and_replays_without_consuming_a_second_slot(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(1800);
        $guild->forceFill(['hall_level' => 3])->save();
        $key = (string) Str::uuid();

        $id = $this->dispatch($party, $key)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonMissingPath('data.seed')->json('data.id');
        $expedition = Expedition::findOrFail($id);
        $this->assertSame(CombatSimulator::REPLAY_VERSION, $expedition->ruleset_version);
        $this->assertSame(4, $expedition->input_snapshot['members'][0]['speed']);
        $this->assertSame(25, $expedition->input_snapshot['members'][0]['combat']['speed']);
        $this->assertSame(5, $expedition->input_snapshot['members'][0]['combat']['crit']);
        $this->assertTrue($expedition->due_at->equalTo(now()->addMinute()));
        Bus::assertDispatchedTimes(ResolveExpedition::class, 1);
        Bus::assertDispatched(ResolveExpedition::class, fn (ResolveExpedition $job) => (string) $job->expeditionId === $id && $job->delay >= $expedition->due_at && $job->delay < $expedition->due_at->addSecond());

        $this->dispatch($party, $key)->assertOk()->assertJsonPath('data.id', $id);
        Bus::assertDispatchedTimes(ResolveExpedition::class, 1);
        $this->dispatch($party, $key, 'frontier-4-hard')->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->dispatch($party, (string) Str::uuid())->assertConflict()->assertJsonPath('code', 'expedition_active');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.active_expedition_id', $id)
            ->assertJsonPath('data.active_expedition_quest_code', 'frontier-1-easy');
        $this->getJson("/api/v1/adventurers/$member")->assertJsonPath('data.busy', true);
        $this->getJson("/api/v1/parties/$party")->assertJsonPath('data.locked', true);
        $this->deleteJson("/api/v1/parties/$party")->assertConflict()->assertJsonPath('code', 'party_locked');
        $this->putJson("/api/v1/parties/$party", ['name' => 'Changed', 'member_ids' => [$member]])->assertConflict()->assertJsonPath('code', 'party_locked');
        $this->getJson("/api/v1/expeditions/$id/journal")->assertConflict()->assertJsonPath('code', 'journal_pending');
        $this->getJson("/api/v1/expeditions/$id/replay")->assertNotFound();
        $this->actingAs(User::factory()->create(['email' => 'other@example.test']));
        $this->app['auth']->user()->guild()->create(['name' => 'Other']);
        $this->getJson("/api/v1/expeditions/$id")->assertNotFound();
        $this->getJson("/api/v1/expeditions/$id/journal")->assertNotFound();
        $this->getJson('/api/v1/expeditions')->assertJsonCount(0, 'data');
        $this->assertSame(120, $guild->refresh()->gold);
    }

    public function test_settlement_uses_the_targeting_rules_saved_at_dispatch(): void
    {
        $this->seed();
        $this->freezeSecond();

        foreach ([true, false] as $prioritizedTargeting) {
            [, $party] = $this->createParty(1800);
            $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
            $expedition = Expedition::findOrFail($id);
            $snapshot = $expedition->input_snapshot;
            $first = $snapshot['enemies'][0];
            $first['name'] = 'Front Enemy';
            $first['combat']['max_hp'] = 200;
            $second = $first;
            $second['name'] = 'Weakened Enemy';
            $second['combat']['max_hp'] = 20;
            $snapshot['enemies'] = [$first, $second];
            $snapshot['members'][0]['combat']['skills'] = [];
            if (! $prioritizedTargeting) {
                unset($snapshot['prioritized_targeting']);
            }
            $expedition->forceFill(['input_snapshot' => $snapshot, 'due_at' => now()->subSecond(), 'seed' => str_repeat('ab', 32)])->save();

            $this->app->make(SettleExpedition::class)->handle((int) $id);

            $attack = collect($expedition->fresh()->journal->events)->first(static fn (array $event): bool => ($event['actor_ally'] ?? false) && ($event['target_ally'] ?? true) === false);
            $this->assertSame($prioritizedTargeting ? 2 : 1, $attack['target_slot']);
        }
    }

    public function test_disjoint_parties_dispatch_in_parallel_and_the_next_due_expedition_changes_after_settlement(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        [$guild, $longParty, $busyMember] = $this->createParty(120);
        $guild->forceFill(['hall_level' => 2])->save();
        [, $shortParty, $shortMember] = $this->createParty(120, $guild);
        [, $spareParty] = $this->createParty(120, $guild);
        $overlap = $this->postJson('/api/v1/parties', [
            'name' => 'Overlapping Party', 'member_ids' => [$busyMember],
        ])->assertCreated()->json('data.id');

        $long = $this->dispatch($longParty, (string) Str::uuid(), 'frontier-1-normal')->assertCreated()->json('data.id');
        $short = $this->dispatch($shortParty, (string) Str::uuid())->assertCreated()->json('data.id');
        $this->dispatch($spareParty, (string) Str::uuid())->assertConflict()->assertJsonPath('code', 'expedition_active');
        $this->dispatch($overlap, (string) Str::uuid(), 'frontier-2-easy')->assertConflict()->assertJsonPath('code', 'members_on_expedition');
        $this->getJson("/api/v1/parties/$overlap")->assertJsonPath('data.members.0.busy', true);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.active_expedition_id', $short)
            ->assertJsonPath('data.active_expeditions.0.id', $short)->assertJsonPath('data.active_expeditions.1.id', $long)
            ->assertJsonStructure(['data' => ['active_expeditions' => ['*' => ['started_at', 'due_at']]]]);

        $this->travel(60)->seconds();
        app(SettleExpedition::class)->handle((int) $short);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.active_expedition_id', $long)
            ->assertJsonCount(1, 'data.active_expeditions');
        $this->getJson("/api/v1/adventurers/$shortMember")->assertJsonPath('data.busy', false);
        $this->getJson("/api/v1/adventurers/$busyMember")->assertJsonPath('data.busy', true);

        $new = $this->dispatch($spareParty, (string) Str::uuid())->assertCreated()->json('data.id');
        $this->travel(120)->seconds();
        app(SettleExpedition::class)->handle((int) $long);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.active_expedition_id', $new)
            ->assertJsonCount(1, 'data.active_expeditions');
        app(SettleExpedition::class)->handle((int) $new);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.active_expedition_id', null)
            ->assertJsonCount(0, 'data.active_expeditions');
    }

    public function test_settlement_at_due_time_applies_snapshot_rewards_once_and_preserves_history(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(70785);
        $guild->forceFill(['hall_level' => 30])->save();
        $key = (string) Str::uuid();
        $id = $this->dispatch($party, $key)->assertCreated()->json('data.id');
        Quest::whereKey('frontier-1-easy')->update(['title' => 'Renamed Quest', 'victory_gold' => 999]);
        $settlement = app(SettleExpedition::class);

        $this->travel(59)->seconds();
        $settlement->handle((int) $id);
        $this->assertDatabaseCount('expedition_journals', 0);
        $this->assertSame(120, $guild->refresh()->gold);

        $this->travel(1)->seconds();
        $settlement->handle((int) $id);
        $settlement->handle((int) $id);

        $this->getJson("/api/v1/expeditions/$id")->assertOk()
            ->assertJsonPath('data.quest_title', 'Cellar Sweep')
            ->assertJsonPath('data.outcome', 'victory')->assertJsonPath('data.rewards.gold', 18)
            ->assertJsonPath('data.rewards.xp_awards.0.xp_gained', 15)
            ->assertJsonPath('data.rewards.materials.0.code', 'frontier-1-stock');
        $settled = Expedition::findOrFail($id);
        $this->assertContains($settled->reward_summary['loot']['item_code'], array_column($settled->input_snapshot['loot_table']['equipment'], 'code'));
        $journal = $this->getJson("/api/v1/expeditions/$id/journal")->assertOk()->json('data');
        $this->assertSame(2, $journal['schema_version']);
        $this->assertContains('opening_skill', array_column($journal['events'], 'kind'));
        $this->assertArrayNotHasKey('replay', $journal);
        $this->assertSame([
            'name' => $settled->input_snapshot['members'][0]['name'],
            'max_hp' => $settled->input_snapshot['members'][0]['combat']['max_hp'],
        ], $journal['combatants']['allies'][0]);
        $this->assertSame($settled->reward_summary['loot']['name'], $journal['rewards']['loot']['equipment']['name']);
        $this->assertArrayHasKey('allowed_classes', $journal['rewards']['loot']['equipment']);
        $this->assertArrayHasKey('combat_bonuses', $journal['rewards']['loot']['equipment']);
        $this->assertStringStartsWith('The innkeeper hears scratching below the ale casks.', $journal['events'][0]['text']);
        $this->assertSame('rewards', array_column($journal['events'], 'kind')[count($journal['events']) - 1]);
        $legacyEvents = array_map(static fn (array $event): array => array_intersect_key($event, array_flip([
            'sequence', 'kind', 'text', 'round', 'actor', 'target', 'hp_before', 'hp_after',
        ])), $journal['events']);
        $settled->journal->forceFill(['schema_version' => 1, 'events' => $legacyEvents])->save();
        $this->getJson("/api/v1/expeditions/$id/journal")->assertOk()
            ->assertJsonPath('data.schema_version', 1)
            ->assertJsonPath('data.events', $legacyEvents)
            ->assertJsonMissingPath('data.replay');
        $this->assertSame(138, $guild->refresh()->gold);
        $this->getJson('/api/v1/guild')->assertOk()->assertJsonPath('data.active_expedition_id', null);
        $this->assertDatabaseCount('inventory_items', 1);
        $quantity = Expedition::findOrFail($id)->reward_summary['materials'][0]['quantity'];
        $range = collect($settled->input_snapshot['loot_table']['materials'])->firstWhere('code', 'frontier-1-stock');
        $this->assertGreaterThanOrEqual($range['min'], $quantity);
        $this->assertLessThanOrEqual($range['max'], $quantity);
        $this->getJson('/api/v1/inventory/materials')->assertJsonFragment(['code' => 'frontier-1-stock', 'quantity' => $quantity]);
        $this->assertDatabaseCount('expedition_journals', 1);
        $activity = $this->getJson('/api/v1/guild/activity?per_page=1')->assertOk()
            ->assertJsonPath('data.0.kind', 'expedition_completed')
            ->assertJsonPath('data.0.description', 'Party Wardens returned from Cellar Sweep. Victory.');
        $this->getJson('/api/v1/guild/activity?per_page=1&cursor='.$activity->json('meta.next_cursor'))->assertOk()
            ->assertJsonPath('data.0.kind', 'expedition_started')
            ->assertJsonPath('meta.next_cursor', null);
        $this->getJson("/api/v1/adventurers/$member")->assertJsonPath('data.busy', false);
        $this->deleteJson("/api/v1/parties/$party")->assertNoContent();

        $this->dispatch($party, $key)->assertOk()->assertJsonPath('data.party_id', null)->assertJsonPath('data.party_name', 'Wardens');
        [, $newParty] = $this->createParty(0, $guild);
        $second = $this->dispatch($newParty, (string) Str::uuid())->assertCreated()->json('data.id');
        $page = $this->getJson('/api/v1/expeditions?per_page=1')->assertOk()->assertJsonPath('data.0.id', $second);
        $this->getJson('/api/v1/expeditions?per_page=1&cursor='.$page->json('meta.next_cursor'))->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/expeditions?status=completed')->assertJsonCount(1, 'data');
    }

    public function test_recovery_enqueues_due_rows_and_defeat_grants_only_partial_xp(): void
    {
        $this->seed();
        $this->freezeSecond();
        config(['cache.default' => 'database']);
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(0);
        $guild->forceFill(['hall_level' => 3])->save();
        $id = $this->dispatch($party, (string) Str::uuid(), 'frontier-10-normal')->assertCreated()->json('data.id');

        Bus::fake();
        $this->artisan('expeditions:recover')->assertSuccessful();
        Bus::assertNothingDispatched();
        $dueAt = Expedition::findOrFail($id)->due_at;
        $this->travelTo($dueAt->addSeconds(119));
        $this->artisan('expeditions:recover')->assertSuccessful();
        Bus::assertNothingDispatched();
        $this->travelTo($dueAt->addSeconds(120));
        $this->artisan('expeditions:recover')->assertSuccessful();
        Bus::assertDispatched(ResolveExpedition::class, fn (ResolveExpedition $job) => (string) $job->expeditionId === $id);
        $this->artisan('expeditions:recover')->assertSuccessful();
        Bus::assertDispatchedTimes(ResolveExpedition::class, 1);
        app(SettleExpedition::class)->handle((int) $id);

        $this->getJson("/api/v1/expeditions/$id")->assertJsonPath('data.outcome', 'defeat')
            ->assertJsonPath('data.rewards.gold', 0)->assertJsonPath('data.rewards.loot', null)
            ->assertJsonPath('data.rewards.xp_awards.0.xp_gained', 254)->assertJsonPath('data.rewards.materials', []);
        $this->assertSame(120, $guild->refresh()->gold);
        $this->assertDatabaseCount('inventory_items', 0);
        // Recovery is set by the level at dispatch: five minutes at level 1.
        $deadline = now()->addMinutes(5)->startOfSecond()->toISOString();
        $this->getJson("/api/v1/adventurers/$member")->assertJsonPath('data.recovering_until', $deadline);
        $otherParty = $this->postJson('/api/v1/parties', ['name' => 'Second Watch', 'member_ids' => [$member]])
            ->assertCreated()->json('data.id');
        $this->dispatch($otherParty, (string) Str::uuid())->assertConflict()->assertJsonPath('code', 'members_recovering');
        $this->travel(3)->minutes();
        app(SettleExpedition::class)->handle((int) $id);
        $this->getJson("/api/v1/parties/$party")->assertJsonPath('data.members.0.recovering_until', $deadline);
        $this->travel(2)->minutes();
        $this->getJson("/api/v1/adventurers/$member")->assertJsonPath('data.recovering_until', null);
        $this->dispatch($otherParty, (string) Str::uuid())->assertCreated();
    }

    public function test_unlocked_hard_quests_accept_a_single_underlevelled_adventurer(): void
    {
        $this->seed();
        Bus::fake();
        [$guild, $party] = $this->createParty(0);
        $this->dispatch($party, (string) Str::uuid(), 'frontier-4-hard')->assertConflict()->assertJsonPath('code', 'quest_locked');
        $guild->forceFill(['hall_level' => 2])->save();
        $this->dispatch($party, (string) Str::uuid(), 'frontier-4-hard')->assertCreated();
    }

    public function test_dispatch_snapshots_the_flat_quest_attack_bonus(): void
    {
        $this->seed();
        Bus::fake();

        // Early hard quests keep full enemy attack and add the level 1-5 flat bonus of one.
        foreach (['frontier-1-hard', 'frontier-2-hard', 'frontier-3-hard', 'frontier-4-hard'] as $code) {
            [$guild, $party, $warrior] = $this->createParty(1800);
            $guild->forceFill(['hall_level' => 2])->save();
            $members = [$warrior];
            foreach (['ranger', 'mage', 'cleric'] as $class) {
                $adventurer = $guild->adventurers()->make(['name' => $class, 'class_code' => $class]);
                $adventurer->forceFill(['xp' => 1800])->save();
                $members[] = (string) $adventurer->id;
            }
            $this->putJson("/api/v1/parties/$party", ['name' => 'Wardens', 'member_ids' => $members])->assertOk();

            $quest = Quest::query()->where('code', $code)->firstOrFail();
            $id = $this->dispatch($party, (string) Str::uuid(), $code)->assertCreated()->json('data.id');
            $snapshot = Expedition::findOrFail($id)->input_snapshot;
            $expected = [];
            foreach ($quest->enemy_formation as $enemy) {
                $combat = CombatRules::enemy($enemy, $quest->suggested_level, $quest->difficulty, turnBased: true);
                $combat['attack'] += 1;
                $expected[] = [...$enemy, 'combat' => $combat];
            }

            $this->assertSame($expected, $snapshot['enemies'], $code);
        }
    }

    public function test_hall_level_unlocks_quest_bands_at_dispatch(): void
    {
        $this->seed();
        Bus::fake();
        [$guild, $party] = $this->createParty(0);
        $this->dispatch($party, (string) Str::uuid(), 'frontier-4-easy')->assertConflict()->assertJsonPath('code', 'quest_locked');
        $guild->forceFill(['hall_level' => 2])->save();
        $key = (string) Str::uuid();
        $this->dispatch($party, $key, 'frontier-7-easy')->assertConflict()->assertJsonPath('code', 'quest_locked');
        $guild->forceFill(['hall_level' => 3])->save();
        $this->dispatch($party, $key, 'frontier-7-easy')->assertCreated();
    }

    public function test_dispatch_survives_failed_queue_publication(): void
    {
        $this->seed();
        Log::spy();
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue is unavailable.'));
        [, $party] = $this->createParty(0);

        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $this->getJson('/api/v1/guild')->assertOk()->assertJsonPath('data.active_expedition_id', $id);
        $this->assertSame('pending', Expedition::findOrFail($id)->status);
        Log::shouldHaveReceived('error')->once();

        Bus::shouldReceive('dispatch')->once()->withArgs(
            fn (ResolveExpedition $job): bool => (string) $job->expeditionId === $id && $job->delay === null,
        );
        $this->travelTo(Expedition::findOrFail($id)->due_at);
        $this->artisan('expeditions:recover')->assertSuccessful();
    }

    public function test_settlement_failure_rolls_back_all_rewards_and_releases_nothing(): void
    {
        $this->seed();
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(1700);
        $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
        $this->travel(60)->seconds();

        ExpeditionJournal::creating(static fn () => throw new RuntimeException('Injected journal failure.'));
        try {
            app(SettleExpedition::class)->handle((int) $id);
            $this->fail('Expected journal write failure.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Injected journal failure.', $failure->getMessage());
        }
        $this->assertSame(120, $guild->refresh()->gold);
        $this->getJson('/api/v1/guild')->assertOk()->assertJsonPath('data.active_expedition_id', $id);
        $this->assertSame(1700, $guild->adventurers()->findOrFail($member)->xp);
        $this->assertSame('pending', Expedition::findOrFail($id)->status);
        $this->assertDatabaseCount('inventory_items', 0);
    }

    public function test_expedition_xp_stops_at_the_hall_cap_and_resumes_when_an_upgrade_finishes(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        [$guild, $party, $member] = $this->createParty(115);
        $resolve = function () use ($party): array {
            $id = $this->dispatch($party, (string) Str::uuid())->assertCreated()->json('data.id');
            $this->travel(60)->seconds();
            app(SettleExpedition::class)->handle((int) $id);

            return Expedition::findOrFail($id)->reward_summary;
        };

        $firstAward = $resolve()['xp_awards'][0];
        $this->assertSame(5, $firstAward['xp_gained']);
        $this->assertSame(3, $firstAward['level_after']);
        $cappedRewards = $resolve();
        $this->assertSame(0, $cappedRewards['xp_awards'][0]['xp_gained']);
        $this->assertSame(18, $cappedRewards['gold']);
        $this->assertNotNull($cappedRewards['loot']);

        $guild->refresh()->forceFill(['hall_upgrade_due_at' => now()->addMinute()])->save();
        $this->assertSame(20, $resolve()['xp_awards'][0]['xp_gained']);
        $this->assertSame(2, $guild->refresh()->hall_level);
        $this->assertSame(140, $guild->adventurers()->findOrFail($member)->xp);
    }

    private function createParty(int $xp, ?Guild $guild = null): array
    {
        if ($guild === null) {
            $user = User::factory()->create();
            $this->actingAs($user);
            $guild = $user->guild()->create(['name' => 'Iron Watch']);
        }
        $member = $guild->adventurers()->make(['name' => 'Rowan', 'class_code' => 'warrior']);
        $member->forceFill(['xp' => $xp, 'trait_codes' => ['windrunner']])->save();
        $id = (string) $member->id;
        $party = $this->postJson('/api/v1/parties', ['name' => 'Wardens', 'member_ids' => [$id]])->assertCreated()->json('data.id');

        return [$guild, $party, $id];
    }

    private function dispatch(string $party, string $key, string $quest = 'frontier-1-easy'): TestResponse
    {
        return $this->postJson('/api/v1/expeditions', ['party_id' => $party, 'quest_code' => $quest], ['Idempotency-Key' => $key]);
    }
}
