<?php

namespace Tests\Feature;

use App\Actions\Expeditions\SettleExpedition;
use App\Game\Combat\CombatRules;
use App\Game\Combat\CombatSimulator;
use App\Game\DungeonCatalog;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\Progression;
use App\Game\SiegeCatalog;
use App\Models\Expedition;
use App\Models\ItemDefinition;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DungeonRaidTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_unlocked_dungeons_are_on_the_raid_board(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $guild->forceFill(['hall_level' => 2])->save();

        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/parties', ['kind' => 'raid', 'name' => 'Wardens', 'member_ids' => ['1']])
            ->assertConflict()->assertJsonPath('code', 'raids_locked');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.next_upgrade.raid_unlock.title', 'The Sunken Belfry');

        $guild->forceFill(['hall_level' => 3])->save();
        $user->unsetRelation('guild');
        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'raid-bellkeeper')
            ->assertJsonPath('data.0.enrage_round', 7)
            ->assertJsonPath('data.0.waves.2.0', 'The Hollow Bellkeeper');
        $this->getJson('/api/v1/quests')->assertJsonMissing(['code' => 'raid-bellkeeper']);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.next_upgrade.raid_unlock', null);

        Quest::findOrFail('raid-bellkeeper')->replicate()->forceFill(['code' => 'raid-retired', 'raid_hall_level' => 4])->save();
        $guild->forceFill(['hall_level' => 4])->save();
        $user->unsetRelation('guild');
        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonCount(1, 'data');

        $guild->forceFill(['hall_level' => 6])->save();
        $user->unsetRelation('guild');
        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'raid-slag-foreman')
            ->assertJsonPath('data.0.suggested_level', 15);

        $guild->forceFill(['hall_level' => 30])->save();
        $user->unsetRelation('guild');
        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.raid_size', 8)
            ->assertJsonPath('data.0.suggested_level', 60);
    }

    public function test_saving_a_raid_group_completes_a_due_hall_upgrade_first(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $guild->forceFill(['hall_level' => 2, 'hall_upgrade_due_at' => now()->subMinute()])->save();
        $first = $guild->adventurers()->create(['name' => 'Ari', 'class_code' => 'ranger']);
        $second = $guild->adventurers()->create(['name' => 'Iona', 'class_code' => 'mage']);

        $this->postJson('/api/v1/parties', [
            'kind' => 'raid', 'name' => 'Belfry Wardens', 'second_formation_type' => 'standard', 'first_party_size' => 1,
            'member_ids' => [(string) $first->id, (string) $second->id],
        ])->assertCreated();

        $guild->refresh();
        $this->assertSame(3, $guild->hall_level);
        $this->assertNull($guild->hall_upgrade_due_at);
    }

    public function test_every_third_hall_level_unlocks_one_raid_matching_its_highest_hard_quest(): void
    {
        $this->seed();
        $hardQuests = Quest::whereNull('raid_hall_level')->where('difficulty', 'hard')->get()
            ->groupBy(static fn (Quest $quest): int => $quest->requiredHallLevel());
        $raids = Quest::whereNotNull('raid_hall_level')->where('code', '<>', SiegeCatalog::CODE)
            ->where('code', 'not like', '%-hard')->orderBy('raid_hall_level')->get();

        $this->assertSame(range(3, 30, 3), $raids->pluck('raid_hall_level')->all());
        $this->assertSame([7200, 7200, 9000, 9000, 10800, 10800, 12600, 12600, 14400, 14400], $raids->pluck('duration_seconds')->all());
        $this->assertSame([21600], Quest::whereNotNull('raid_hall_level')->where('code', 'like', '%-hard')->distinct()->pluck('duration_seconds')->all());
        foreach ($raids as $raid) {
            $this->assertSame($hardQuests[$raid->raid_hall_level]->max('suggested_level'), $raid->suggested_level);
            $reference = $hardQuests[$raid->raid_hall_level]->where('suggested_level', $raid->suggested_level)->sortByDesc('victory_gold')->first();
            $durationRatio = $raid->duration_seconds / $reference->duration_seconds;
            $this->assertSame(10 * (int) round($reference->victory_gold * $durationRatio * .095), $raid->victory_gold, $raid->code);
            $this->assertSame(max(180 + 22 * $raid->suggested_level, (int) round($reference->victory_xp_per_member * $durationRatio / 5)), $raid->victory_xp_per_member, $raid->code);
        }
        $this->assertSame(21800, $raids->last()->victory_gold);
        $this->assertSame(3454, $raids->last()->victory_xp_per_member);
        $hardRaids = Quest::whereNotNull('raid_hall_level')->where('code', 'like', '%-hard')->orderBy('raid_hall_level')->get();
        $this->assertSame([37860, 38430, 39000, 39580, 40150, 40730, 41300, 41870, 42450, 43020], $hardRaids->pluck('victory_gold')->all());
        $this->assertSame([0], $hardRaids->pluck('victory_xp_per_member')->unique()->values()->all());
    }

    public function test_only_the_six_approved_hard_bosses_receive_the_new_pulse_curve(): void
    {
        $this->seed();
        $raids = Quest::query()->whereNotNull('raid_hall_level')->where('code', '<>', SiegeCatalog::CODE)->get();
        $affected = [];
        $pressureTotals = [];

        $this->assertCount(20, $raids);
        foreach ($raids as $raid) {
            $layout = DungeonCatalog::laneLayout($raid->code);
            $this->assertSame([[true, false], [false, false]], $layout['pressure']);
            $this->assertSame(1, $layout['objective']['lane'], $raid->code);
            $waves = array_map(
                fn (array $wave): array => CombatRules::enemyFormation($wave, $raid->suggested_level, 'normal', $raid->code),
                $raid->enemy_formation,
            );
            $laneWaves = DungeonCatalog::laneWaves($waves, $layout, str_ends_with($raid->code, '-hard'));
            foreach ([0 => 2, 1 => 0] as $wave => $pressureSlot) {
                foreach ($laneWaves[$wave] as $slot => $enemy) {
                    $profile = $enemy['combat'];
                    $pressure = ($profile['cleric_stun'] ?? false) ? 'cleric_stun' : ($profile['attack_protection'] ?? null);
                    $this->assertSame($slot === $pressureSlot ? $layout['additional_pressures'][$wave] : null, $pressure, $raid->code);
                    if ($pressure !== null) {
                        $pressureTotals[$pressure] = ($pressureTotals[$pressure] ?? 0) + 1;
                    }
                }
            }
            $this->assertSame(
                array_fill(0, 2, $layout['objective']['enemy']),
                array_column(array_slice($laneWaves[1], 2), 'name'),
                $raid->code,
            );
            foreach ([0 => [1], 1 => []] as $waveIndex => $expectedSlots) {
                $this->assertSame($expectedSlots, array_keys(array_filter(
                    $laneWaves[$waveIndex],
                    static fn (array $enemy): bool => ($enemy['combat']['fixed_rule'] ?? null) === 'random_lane',
                )), $raid->code);
            }
            foreach ($raid->enemy_formation as $waveIndex => $wave) {
                $baseline = CombatRules::enemyFormation($wave, $raid->suggested_level, 'normal');
                $snapshot = CombatRules::enemyFormation($wave, $raid->suggested_level, 'normal', $raid->code);
                $pulse = $snapshot[0]['combat']['enrage_pulse'] ?? null;
                if ($pulse !== null) {
                    $this->assertSame(2, $waveIndex);
                    $this->assertSame(6, $snapshot[0]['combat']['enrage_round']);
                    $this->assertSame(25, $snapshot[0]['combat']['enrage_initial_healing']);
                    $this->assertSame([6, 12, 24, 38, 65, 85, 110, 130, 150], array_map(
                        fn (int $offset): int => CombatRules::enragePulsePercent($snapshot[0]['combat'], $offset),
                        range(0, 8),
                    ));
                    $affected[] = $raid->code;
                    unset($snapshot[0]['combat']['enrage_pulse']);
                }

                $this->assertSame($baseline, $snapshot, $raid->code);
            }
        }

        $this->assertEquals([
            'cleric_stun' => 10, 'damage_resistance' => 10, 'magic_immunity' => 10, 'physical_immunity' => 10,
        ], $pressureTotals);
        $this->assertEqualsCanonicalizing([
            'raid-veil-duelist-hard', 'raid-copper-justice-hard', 'raid-graft-prince-hard',
            'raid-spindle-queen-hard', 'raid-basalt-judge-hard', 'raid-hollow-sovereign-hard',
        ], $affected);
        $this->assertSame(102, CombatRules::enragePulsePercent(['enrage_round' => 6], 8));
    }

    public function test_raid_validates_the_formation_and_awards_a_rare_item_after_all_three_waves(): void
    {
        $this->seed();
        $this->freezeTime();
        Bus::fake();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $guild->forceFill(['hall_level' => 3])->save();
        $this->actingAs($user);

        $members = [];
        $classes = [
            [AdventurerClass::Warrior, 'sword', 'heavy', 2],
            [AdventurerClass::Ranger, 'crossbow', 'leather', 3],
            [AdventurerClass::Mage, 'staff', 'cloth', 3],
            [AdventurerClass::Cleric, 'mace', 'mail', 2],
        ];
        foreach ($classes as [$class, $weapon, $armor, $count]) {
            for ($i = 1; $i <= $count; $i++) {
                $member = $guild->adventurers()->create(['name' => $class->value.' '.$i, 'class_code' => $class]);
                $member->forceFill(['xp' => Progression::xpForLevel(10)])->save();
                $members[] = (string) $member->id;
                foreach ([$weapon, $armor, 'charm'] as $type) {
                    $item = ItemDefinition::findOrFail("gear-10-10-rare-$type");
                    $guild->inventoryItems()->forceCreate(['item_code' => $item->code, 'slot' => $item->slot, 'equipped_adventurer_id' => $member->id]);
                }
            }
        }

        $legacyGroup = $guild->parties()->make(['name' => 'Belfry Raid']);
        $legacyGroup->kind = 'raid';
        $legacyGroup->save();
        foreach ($members as $index => $member) {
            $legacyGroup->members()->attach($member, ['guild_id' => $guild->id, 'slot' => $index + 1]);
        }
        $party = (string) $legacyGroup->id;
        $dispatch = fn (string $code, bool $swap = false, ?string $group = null): TestResponse => $this->postJson('/api/v1/expeditions', [
            'party_id' => $group ?? $party, 'quest_code' => $code, 'swap_lanes' => $swap,
        ], ['Idempotency-Key' => (string) Str::uuid()]);

        $this->getJson('/api/v1/parties')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/parties?kind=raid')->assertJsonPath('data.0.kind', 'raid');
        $this->getJson('/api/v1/dungeon-raids')->assertOk()
            ->assertJsonPath("data.0.party_issues.$party", 'Choose a split raid group with four members in each party.');
        $dispatch('frontier-1-easy')->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $dispatch('raid-bellkeeper')->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $dispatch('raid-slag-foreman')->assertConflict()->assertJsonPath('code', 'raid_locked');
        $dispatch('raid-bellkeeper-hard')->assertConflict()->assertJsonPath('code', 'raid_locked');
        Quest::findOrFail('raid-bellkeeper')->replicate()->forceFill(['code' => 'raid-retired', 'raid_hall_level' => 4])->save();
        $dispatch('raid-retired')->assertConflict()->assertJsonPath('code', 'raid_unavailable');

        $members = array_map(static fn (int $index): string => $members[$index], [0, 2, 5, 8, 1, 3, 6, 9]);
        $this->putJson("/api/v1/parties/$party", [
            'name' => 'Belfry Raid', 'member_ids' => $members, 'second_formation_type' => 'standard', 'first_party_size' => 4,
        ])->assertOk()->assertJsonCount(8, 'data.members')->assertJsonPath('data.members.4.slot', 5);
        $power = $this->getJson("/api/v1/adventurers/{$members[0]}")->assertOk()->json('data.combat_power');
        $totalPower = $guild->adventurers()->whereKey($members)->with('equipment.definition')->get()->sum->combatPower();
        $this->getJson('/api/v1/parties?kind=raid')->assertOk()
            ->assertJsonPath('data.0.members.0.combat_power', $power)
            ->assertJsonPath('data.0.total_combat_power', $totalPower);
        $this->getJson('/api/v1/dungeon-raids')->assertOk()->assertJsonPath('data.0.party_issues', [(int) $party => null]);
        $legacyGroup->members()->updateExistingPivot($members[7], ['slot' => 9]);
        $this->getJson('/api/v1/dungeon-raids')->assertOk()
            ->assertJsonPath("data.0.party_issues.$party", 'Choose a split raid group with four members in each party.');
        $dispatch('raid-bellkeeper')->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $legacyGroup->members()->updateExistingPivot($members[7], ['slot' => 8]);
        $last = $guild->adventurers()->findOrFail(end($members));
        $last->forceFill(['xp' => Progression::xpForLevel(9)])->save();
        $this->getJson('/api/v1/dungeon-raids')->assertOk()
            ->assertJsonPath("data.0.party_issues.$party", 'Dungeon raids require exactly 8 adventurers at level 10 or higher.');
        $dispatch('raid-bellkeeper')->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $last->forceFill(['xp' => Progression::xpForLevel(10)])->save();

        $guild->forceFill(['hall_level' => 30])->save();
        $this->getJson('/api/v1/dungeon-raids?mode=hard')->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.raid_size', 8)
            ->assertJsonPath('data.0.enrage_round', 11)
            ->assertJsonPath('data.0.enrage_initial_healing', 25)
            ->assertJsonPath('data.9.enrage_round', 12)
            ->assertJsonPath('data.9.enrage_initial_healing', 50)
            ->assertJsonPath('data.9.normal_cleared', false);
        $dispatch('raid-bellkeeper-hard')->assertConflict()->assertJsonPath('code', 'raid_normal_clear_required');
        $guild->forceFill(['hall_level' => 3])->save();

        $id = $dispatch('raid-bellkeeper', true)->assertCreated()->assertJsonPath('data.swapped_lanes', true)->assertJsonPath('data.is_raid', true)->json('data.id');
        $overlap = $this->postJson('/api/v1/parties', ['name' => 'Quest Scouts', 'member_ids' => [$members[0]]])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/expeditions', ['party_id' => $overlap, 'quest_code' => 'frontier-1-easy'], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertConflict()->assertJsonPath('code', 'members_on_expedition');
        $this->getJson("/api/v1/adventurers/{$last->id}")->assertJsonPath('data.busy', true);
        $expedition = Expedition::findOrFail($id);
        $this->assertSame(CombatSimulator::MARKED_STRIKE_VERSION, $expedition->ruleset_version);
        $this->assertSame('standard', $expedition->input_snapshot['formation_type']);
        $this->assertSame('lanes-v1', $expedition->input_snapshot['raid_layout']);
        $this->assertSame($members[4], $expedition->input_snapshot['members'][0]['id']);
        $this->assertSame($members[0], $expedition->input_snapshot['members'][4]['id']);
        $this->assertRaidAttackBonus('raid-bellkeeper', $expedition->input_snapshot, 2);
        $snapshot = $expedition->input_snapshot;
        $snapshot['lane_plan']['lanes'] = ['West Passage', 'East Passage'];
        $expedition->forceFill(['seed' => hash('sha256', 'battle'), 'input_snapshot' => $snapshot])->save();
        $this->travel(Quest::findOrFail('raid-bellkeeper')->duration_seconds)->seconds();
        $settlement = app(SettleExpedition::class);
        $settlement->handle((int) $id);
        $settlement->handle((int) $id);

        $this->getJson("/api/v1/expeditions/$id")->assertOk()
            ->assertJsonPath('data.lanes', ['West Passage', 'East Passage']);

        $result = $this->getJson("/api/v1/expeditions/$id/journal")->assertOk()
            ->assertJsonPath('data.outcome', 'victory')
            ->assertJsonPath('data.rewards.gold', 5860)
            ->assertJsonPath('data.rewards.loot.equipment.rarity', 'rare')
            ->assertJsonPath('data.rewards.loot.equipment.item_level', 16)
            ->assertJsonPath('data.rewards.loot.equipment.raid_code', 'raid-bellkeeper')
            ->assertJsonCount(8, 'data.rewards.xp_awards');
        $this->assertSame(array_fill(0, 8, 0), array_column($result->json('data.rewards.xp_awards'), 'xp_gained'));
        $this->assertNotEmpty($result->json('data.rewards.materials'));
        $this->assertSame(1, collect($result->json('data.rewards.materials'))->firstWhere('code', 'catalyst-bellkeeper')['quantity']);
        $journal = $result->json('data.events');
        $waves = array_values(array_filter($journal, static fn (array $event): bool => $event['kind'] === 'wave'));
        $this->assertCount(3, $waves);
        $this->assertStringContainsString('The Hollow Bellkeeper', $waves[2]['text']);
        $this->assertContains('opening_skill', array_column($journal, 'kind'));
        $enrage = array_values(array_filter($journal, static fn (array $event): bool => $event['kind'] === 'enrage'));
        $this->assertCount(1, $enrage);
        $this->assertSame(7, $enrage[0]['round']);
        $this->assertSame('The Hollow Bellkeeper', $enrage[0]['actor']);
        $this->assertContains('enrage_pulse', array_column($journal, 'kind'));
        $this->getJson('/api/v1/guild')->assertOk()->assertJsonPath('data.active_expedition_id', null);
        $this->assertDatabaseCount('inventory_items', 31);
        $this->getJson('/api/v1/guild/activity')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'raid_completed')
            ->assertJsonPath('data.0.description', 'Raid group Belfry Raid returned from The Sunken Belfry. Victory.')
            ->assertJsonPath('data.1.kind', 'raid_started');
        $recovering = $guild->adventurers()->whereNotNull('recovering_until')->get();
        $fallen = array_column(array_filter($journal, static fn (array $event): bool => $event['kind'] === 'defeat'), 'target');
        $this->assertEqualsCanonicalizing(
            array_values(array_intersect($guild->adventurers()->pluck('name')->all(), $fallen)),
            $recovering->pluck('name')->all(),
        );
        $guild->adventurers()->findOrFail($members[0])->forceFill(['recovering_until' => now()->addHour()])->save();
        $dispatch('raid-bellkeeper')->assertConflict()->assertJsonPath('code', 'members_recovering');

        $guild->forceFill(['hall_level' => 30])->save();
        $this->travel(1)->hour();
        $this->getJson('/api/v1/dungeon-raids?mode=hard')->assertOk()
            ->assertJsonPath('data.9.code', 'raid-bellkeeper-hard')
            ->assertJsonPath('data.9.normal_cleared', true);
        $dispatch('raid-bellkeeper-hard')->assertUnprocessable()->assertJsonValidationErrors('party_id');
        foreach ($guild->adventurers()->with('equipment')->get() as $member) {
            $member->forceFill(['xp' => Progression::xpForLevel(60)])->save();
            foreach ($member->equipment as $item) {
                $type = $item->definition->equipment_type->value;
                $item->forceFill(['item_code' => "raid-30-epic-$type"])->save();
            }
        }
        $guild->forceFill(['research_ranks' => ['raid_appraisal' => 3]])->save();
        $hard = $dispatch('raid-bellkeeper-hard')->assertCreated()->json('data.id');
        $hardExpedition = Expedition::findOrFail($hard);
        $this->assertSame(15, $hardExpedition->input_snapshot['raid_appraisal_chance']);
        $hardExpedition->forceFill(['seed' => hash('sha256', 'belfry-paired:2')])->save();
        $this->travel(Quest::findOrFail('raid-bellkeeper-hard')->duration_seconds)->seconds();
        $settlement->handle((int) $hard);
        $hardJournal = $this->getJson("/api/v1/expeditions/$hard/journal")->assertOk()
            ->assertJsonPath('data.outcome', 'victory')
            ->assertJsonPath('data.rewards.loot.equipment.item_level', 65)
            ->assertJsonPath('data.rewards.loot.equipment.raid_code', 'raid-bellkeeper-hard')
            ->assertJsonCount(3, 'data.battle_waves')
            ->assertJsonCount(2, 'data.battle_waves.0.lanes')
            ->assertJsonCount(6, 'data.battle_waves.0.lanes.0.combatants')
            ->assertJsonPath('data.battle_waves.0.lanes.0.combatants.4.id', 'enemy:1:1')
            ->assertJsonPath('data.battle_waves.0.lanes.1.combatants.0.id', 'ally:5')
            ->assertJsonPath('data.battle_waves.0.lanes.1.result.cleared', true)
            ->assertJsonPath('data.battle_waves.1.objective.deadline', 8)
            ->assertJsonCount(1, 'data.battle_waves.2.lanes')
            ->assertJsonPath('data.battle_waves.2.lanes.0.name', 'Shared Battle')
            ->assertJsonCount(9, 'data.battle_waves.2.lanes.0.combatants')->json('data.events');
        $bellRingerAttacks = array_filter($hardJournal, static fn (array $event): bool => str_starts_with($event['actor'] ?? '', 'Drowned Bell-Ringer')
            && isset($event['targeting_reason']));
        $this->assertNotEmpty($bellRingerAttacks);
        $this->assertNotContains('fixed', array_column($bellRingerAttacks, 'targeting_reason'));
        $this->assertDatabaseHas('guild_achievements', ['guild_id' => $guild->id, 'code' => 'raid-bellkeeper']);
        $this->assertDatabaseHas('guild_achievements', ['guild_id' => $guild->id, 'code' => 'raid-bellkeeper-hard']);
        $this->assertDatabaseHas('guild_notifications', ['guild_id' => $guild->id, 'event_key' => "expedition:$hard", 'section' => 'raids']);
        $this->assertDatabaseHas('guild_notifications', ['guild_id' => $guild->id, 'event_key' => 'achievement:raid-bellkeeper-hard', 'section' => 'achievements']);
        $this->assertArrayNotHasKey('enrage_pulse', Expedition::findOrFail($hard)->input_snapshot['waves'][2][0]['combat']);

        $expedition->refresh()->replicate()->forceFill([
            'quest_code' => 'raid-hollow-sovereign',
            'dispatch_key' => (string) Str::uuid(),
        ])->save();
        $this->travel(1)->hour();
        foreach ($guild->adventurers()->whereKey($members)->with('equipment.definition')->get() as $member) {
            foreach ($member->equipment as $item) {
                $type = $item->definition->equipment_type->value;
                if ($type === 'charm') {
                    $item->forceFill(['equipped_adventurer_id' => null])->save();

                    continue;
                }
                $item->forceFill(['item_code' => "raid-30-rare-$type"])->save();
            }
        }
        $guild->forceFill(['research_ranks' => ['speed' => 1]])->save();
        $this->getJson('/api/v1/guild')->assertOk()
            ->assertJsonPath('data.hall.formations.0.slot_bonuses', [null, null, null, null])
            ->assertJsonPath('data.hall.formations.1', [
                'type' => 'shield_wall', 'required_rank' => 1, 'unlocked' => true, 'slot_bonuses' => [
                    ['stat' => 'damage_reduction', 'percent' => 10], ['stat' => 'damage_reduction', 'percent' => 5],
                    ['stat' => 'attack', 'percent' => 5], ['stat' => 'attack', 'percent' => 5],
                ],
            ])
            ->assertJsonPath('data.hall.formations.3.unlocked', false);
        $formations = [
            'name' => 'Belfry Raid', 'member_ids' => $members, 'formation_type' => 'shield_wall',
            'second_formation_type' => 'assault', 'first_party_size' => 4,
        ];
        $this->putJson("/api/v1/parties/$party", $formations)->assertConflict()->assertJsonPath('code', 'formation_locked');
        $guild->forceFill(['research_ranks' => ['speed' => 3]])->save();
        $this->putJson("/api/v1/parties/$party", $formations)->assertOk();
        $this->getJson('/api/v1/dungeon-raids')->assertOk()
            ->assertJsonPath('data.*.combat_model', array_fill(0, 10, 'turn-based'))
            ->assertJsonPath('data.*.lane_plan.objective.deadline', array_fill(0, 10, 6))
            ->assertJsonPath('data.*.enrage_round', [...array_fill(0, 9, 9), 7]);
        $this->getJson('/api/v1/dungeon-raids?mode=hard')->assertOk()
            ->assertJsonPath('data.*.combat_model', array_fill(0, 10, 'turn-based'))
            ->assertJsonPath('data.*.lane_plan.objective.deadline', [...array_fill(0, 9, 7), 8])
            ->assertJsonPath('data.*.enrage_round', [...array_fill(0, 6, 11), ...array_fill(0, 4, 12)]);
        $late = $dispatch('raid-hollow-sovereign-hard', true)->assertCreated()
            ->assertJsonPath('data.lanes', ['Lane 1', 'Lane 2'])
            ->assertJsonPath('data.formation_type', 'assault')
            ->assertJsonPath('data.second_formation_type', 'shield_wall')
            ->assertJsonCount(8, 'data.members')->json('data.id');
        $laterRaid = Expedition::findOrFail($late);
        $snapshot = $laterRaid->input_snapshot;
        $this->assertSame(CombatSimulator::MARKED_STRIKE_VERSION, $laterRaid->ruleset_version);
        $this->assertSame(150, $snapshot['lane_plan']['marked_strike_damage']);
        $this->assertRaidAttackBonus('raid-hollow-sovereign-hard', $snapshot, 7);
        $this->assertSame(7, $snapshot['lane_plan']['objective']['deadline']);
        $this->assertSame(11, $snapshot['waves'][2][0]['combat']['enrage_round']);
        $this->assertSame('lanes-v1', $snapshot['raid_layout']);
        $leadProfile = $guild->adventurers()->findOrFail($members[0])->combatProfile();
        $this->assertSame(min(30, $leadProfile['derived']['damage_reduction'] + 10), $snapshot['members'][4]['combat']['damage_reduction']);
        $this->assertSame([
            'percentages' => [6, 12, 24, 38, 65, 85, 110, 130],
            'escalation' => 20,
        ], $snapshot['waves'][2][0]['combat']['enrage_pulse']);
        $this->getJson("/api/v1/expeditions/$late")->assertOk()->assertJsonPath('data.combat_model', 'turn-based');
        $this->travel(6)->hours();
        $settlement->handle((int) $late);
        $this->getJson("/api/v1/expeditions/$late/journal")->assertOk()
            ->assertJsonPath('data.combat_model', 'turn-based')->assertJsonPath('data.replay_available', true);
        $this->getJson("/api/v1/expeditions/$late/replay")->assertOk()
            ->assertJsonPath('ruleset_version', CombatSimulator::MARKED_STRIKE_VERSION)
            ->assertJsonPath('raid.objective.deadline', 7)
            ->assertJsonPath('raid.swapped_lanes', true)
            ->assertJsonPath('encounter.difficulty', 'hard')
            ->assertJsonPath('events.0.fight', 'split_lanes')
            ->assertJsonCount(12, 'events.0.lanes');
    }

    private function assertRaidAttackBonus(string $code, array $snapshot, int $bonus): void
    {
        $quest = Quest::findOrFail($code);
        $waves = array_map(
            fn (array $wave): array => CombatRules::enemyFormation($wave, $quest->suggested_level, 'normal', $code, turnBased: true),
            $quest->enemy_formation,
        );
        $baseline = DungeonCatalog::laneWaves($waves, $snapshot['lane_plan'], str_ends_with($code, '-hard'), turnBased: true);

        foreach ($baseline as $wave => $enemies) {
            foreach ($enemies as $slot => $enemy) {
                $this->assertSame($enemy['combat']['attack'] + $bonus, $snapshot['waves'][$wave][$slot]['combat']['attack']);
            }
        }
    }
}
