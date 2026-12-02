<?php

namespace Tests\Feature;

use App\Actions\Notifications\GameNotification;
use App\Actions\Notifications\NotificationSection;
use App\Actions\Roster\RecruitmentBoard;
use App\Game\Guild\GuildHall;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use App\Models\Guild;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RecordsQuestOutcomes;
use Tests\TestCase;

class GuildManagementTest extends TestCase
{
    use RecordsQuestOutcomes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RecruitmentBoard::class, new RecruitmentBoard(100));
    }

    public function test_hall_construction_matches_the_approved_costs_and_duration_curve(): void
    {
        $durations = [];
        $costs = [];
        foreach (range(2, GuildHall::MAX_LEVEL) as $target) {
            $upgrade = new GuildHall($target - 1)->nextUpgrade([]);
            $durations[$target] = $upgrade['duration_seconds'];
            $costs[] = $upgrade['cost_gold'];
            $this->assertGreaterThan($durations[$target - 1] ?? 0, $durations[$target]);
        }
        $this->assertSame([
            80, 165, 585, 1600, 1705, 2785, 3085, 3620, 4925, 6575,
            8655, 11235, 14425, 18335, 23095, 28845, 35755, 44015, 53820, 65400,
            79015, 94935, 113470, 134940, 159705, 188165, 220715, 257835, 300000,
        ], $costs);
        $this->assertSame([
            300, 1200, 2700, 4800, 7800, 10800, 14700, 19500, 24600, 30300,
            36600, 43500, 51300, 59400, 68100, 77700, 87600, 98100, 109500, 121200,
            133500, 146700, 160200, 174600, 189300, 204900, 220800, 237600, 254700,
        ], array_values($durations));
        $this->assertSame(30 * 86400, array_sum($durations));

        $guild = $this->signIn();
        $guild->forceFill(['hall_level' => 29, 'research_ranks' => ['raid_appraisal' => 2]])->save();
        $this->getJson('/api/v1/guild')->assertOk()
            ->assertJsonPath('data.hall.next_upgrade.cost_gold', 300000)
            ->assertJsonPath('data.hall.next_upgrade.duration_seconds', 254700);
    }

    public function test_replacing_construction_research_preserves_progress_and_active_timers(): void
    {
        $this->freezeSecond();
        $guild = $this->signIn();
        $researchDue = now()->addHours(10);
        $constructionDue = now()->addHours(2);
        $guild->forceFill([
            'hall_level' => 15,
            'research_ranks' => ['hall_time' => 1, 'recovery' => 2],
            'research_project' => 'hall_time',
            'research_due_at' => $researchDue,
            'hall_upgrade_due_at' => $constructionDue,
        ])->save();
        $guild->recordActivity('research_started', 'Research began on Supply Routes (Rank 2).');
        GameNotification::send($guild, 'research:hall_time:1', NotificationSection::Hall, 'Research Complete',
            'Supply Routes reached Rank 1.', '/guild/hall?tab=research');

        $migration = require database_path('migrations/2026_11_28_092142_replace_supply_routes_with_raid_appraisal.php');
        $migration->up();

        $guild->refresh();
        $this->assertSame(1, $guild->research_ranks['raid_appraisal']);
        $this->assertSame(2, $guild->research_ranks['recovery']);
        $this->assertArrayNotHasKey('hall_time', $guild->research_ranks);
        $this->assertSame('raid_appraisal', $guild->research_project);
        $this->assertTrue($guild->research_due_at->equalTo($researchDue));
        $this->assertTrue($guild->hall_upgrade_due_at->equalTo($constructionDue));
        $this->assertDatabaseHas('guild_activities', ['guild_id' => $guild->id, 'description' => 'Research began on Raid Appraisal (Rank 2).']);
        $this->assertDatabaseHas('guild_notifications', [
            'guild_id' => $guild->id, 'event_key' => 'research:raid_appraisal:1', 'message' => 'Raid Appraisal reached Rank 1.',
        ]);
    }

    public function test_special_recruits_have_reserved_slots_and_keep_their_bonuses_after_hiring(): void
    {
        $this->freezeSecond();
        $guild = $this->signIn(500);
        $offers = $this->getJson('/api/v1/recruitment-offers')->assertOk()->assertJsonCount(12, 'data')->json('data');
        $special = array_values(array_filter($offers, static fn (array $offer): bool => $offer['special_recruit']));
        $this->assertCount(2, $special);
        foreach ($special as $offer) {
            $this->assertContains(count($offer['traits']), [1, 2]);
            $class = AdventurerClass::from($offer['class_code']);
            $primary = CharacterAttributes::primary($class);
            $this->assertSame($primary, $offer['traits'][0]['stat']);
            $this->assertContains($offer['traits'][0]['rarity'], ['uncommon', 'rare', 'epic', 'legendary']);
            $base = CharacterAttributes::profile($class, $offer['level'], [])['attributes'];
            $bonuses = array_column($offer['traits'], 'bonus', 'stat');
            $this->assertCount(count($offer['traits']), $bonuses);
            foreach ($base as $stat => $value) {
                $this->assertSame($value + ($stat === $primary ? 3 : 1) + ($bonuses[$stat] ?? 0), $offer['combat_profile']['attributes'][$stat]);
            }
            $this->assertSame(50, $guild->recruitmentOffers()->findOrFail($offer['id'])->cost_gold);
        }

        $chosen = $special[0];
        $this->putJson("/api/v1/recruitment-offers/{$chosen['id']}/lock")->assertNoContent();
        $this->travel(1)->hour();
        $this->getJson('/api/v1/recruitment-offers')->assertJsonCount(12, 'data')
            ->assertJsonPath('data.10.id', $chosen['id'])->assertJsonPath('data.10.locked', true);
        $hire = $this->postJson('/api/v1/adventurers', ['offer_id' => $chosen['id'], 'name' => $chosen['name']])
            ->assertCreated()->assertJsonPath('data.combat_profile.attributes', $chosen['combat_profile']['attributes']);
        $this->assertTrue($guild->adventurers()->findOrFail($hire->json('data.id'))->special_recruit);
        $this->assertSame(500 - $chosen['cost_gold'], $guild->refresh()->gold);
        $replacement = $this->getJson('/api/v1/recruitment-offers')->assertJsonCount(11, 'data')->json('data');
        $this->assertCount(1, array_filter($replacement, static fn (array $offer): bool => $offer['special_recruit']));
        $this->assertNotContains(true, array_column($replacement, 'locked'));
    }

    public function test_empty_special_slots_stay_empty_until_refresh(): void
    {
        $this->freezeSecond();
        $this->signIn();
        $this->app->instance(RecruitmentBoard::class, new RecruitmentBoard(0));
        $this->getJson('/api/v1/recruitment-offers')->assertOk()->assertJsonCount(10, 'data');
        $this->app->instance(RecruitmentBoard::class, new RecruitmentBoard(100));
        $this->getJson('/api/v1/recruitment-offers')->assertOk()->assertJsonCount(10, 'data');
        $this->travel(1)->hour();
        $this->getJson('/api/v1/recruitment-offers')->assertOk()->assertJsonCount(12, 'data');
    }

    public function test_research_enforces_rank_gates_and_completes_once(): void
    {
        $this->freezeSecond();
        $guild = $this->signIn(50000);
        $url = '/api/v1/guild/hall/research';
        $start = fn (string $code, int $rank) => $this->postJson($url, compact('code', 'rank'));
        $start('recovery', 1)->assertConflict()->assertJsonPath('code', 'research_locked');
        $guild->forceFill(['hall_level' => 5])->save();
        $start('recovery', 2)->assertConflict()->assertJsonPath('code', 'research_rank_unavailable');
        $start('recovery', 1)->assertOk()->assertJsonPath('data.active.rank', 1)->assertJsonPath('data.active.duration_seconds', 21600)->assertJsonPath('data.gold', 47800);
        $start('recovery', 1)->assertOk()->assertJsonPath('data.gold', 47800);
        $start('xp', 1)->assertConflict()->assertJsonPath('code', 'research_busy');
        $this->assertSame(0, $guild->refresh()->researchEffect('recovery'));

        $this->travel(6)->hours();
        $this->getJson($url)->assertOk()->assertJsonPath('data.active', null)->assertJsonPath('data.projects.0.rank', 1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.projects.0.effect', 5)
            ->assertJsonPath('data.projects.0.next.gold', 11500);
        $this->assertSame(5, $guild->refresh()->researchEffect('recovery'));
        $this->assertDatabaseCount('guild_activities', 2);
        $start('recovery', 2)->assertConflict()->assertJsonPath('code', 'research_locked');
        $guild->forceFill(['hall_level' => 14])->save();
        $start('recovery', 2)->assertConflict()->assertJsonPath('code', 'research_locked');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.next_upgrade.research_unlock', 'All Rank II projects');
        $guild->forceFill(['hall_level' => 15])->save();
        $start('recovery', 2)->assertOk()->assertJsonPath('data.active.rank', 2)->assertJsonPath('data.active.duration_seconds', 43200)->assertJsonPath('data.gold', 36300);
        $this->assertTrue($guild->fresh()->research_due_at->equalTo(now()->addHours(12)));
        $this->travel(12)->hours();
        $this->getJson($url)->assertOk()->assertJsonPath('data.projects.0.effect', 10)
            ->assertJsonPath('data.projects.0.next.gold', 32000)
            ->assertJsonPath('data.projects.0.next.seconds', 86400);
        $guild->refresh()->forceFill(['hall_level' => 30])->save();
        $start('recovery', 3)->assertOk()
            ->assertJsonPath('data.active.rank', 3)
            ->assertJsonPath('data.active.duration_seconds', 86400)
            ->assertJsonPath('data.gold', 4300);
    }

    public function test_every_first_research_rank_unlocks_at_hall_five(): void
    {
        $this->freezeSecond();
        $guild = $this->signIn(50000);
        $url = '/api/v1/guild/hall/research';
        $formation = ['code' => 'speed', 'rank' => 1];
        $guild->forceFill(['hall_level' => 4])->save();
        $this->postJson($url, $formation)->assertConflict()->assertJsonPath('code', 'research_locked');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.next_upgrade.research_unlock', 'All Rank I projects');

        $guild->forceFill(['hall_level' => 5])->save();
        $projects = $this->getJson($url)->assertOk()->assertJsonCount(20, 'data.projects')->json('data.projects');
        $appraisal = collect($projects)->firstWhere('code', 'raid_appraisal');
        $this->assertSame('Raid Appraisal', $appraisal['name']);
        $this->assertSame(5, $appraisal['next']['effect']);
        $this->assertSame([5], array_values(array_unique(array_column(array_column($projects, 'next'), 'hall_level'))));
        $this->assertSame([2200], array_values(array_unique(array_column(array_column($projects, 'next'), 'gold'))));
        $this->assertSame([21600], array_values(array_unique(array_column(array_column($projects, 'next'), 'seconds'))));
        $this->postJson($url, $formation)->assertOk()->assertJsonPath('data.active.rank', 1)->assertJsonPath('data.gold', 47800);
        $this->assertTrue($guild->fresh()->research_due_at->equalTo(now()->addHours(6)));
        $this->travelTo($guild->fresh()->research_due_at);
        $completed = $this->getJson($url)->assertOk()->json('data.projects');
        $this->assertSame(15, collect($completed)->firstWhere('code', 'speed')['next']['hall_level']);
        $this->postJson($url, [...$formation, 'rank' => 2])->assertConflict()->assertJsonPath('code', 'research_locked');

        $guild->refresh()->forceFill([
            'hall_level' => 15,
            'research_ranks' => array_fill_keys(array_column($projects, 'code'), 1),
        ])->save();
        $rankTwo = $this->getJson($url)->assertOk()->json('data.projects');
        $this->assertSame([15], array_values(array_unique(array_column(array_column($rankTwo, 'next'), 'hall_level'))));

        $guild->forceFill(['hall_level' => 29, 'research_ranks' => array_fill_keys(array_column($projects, 'code'), 2)])->save();
        $this->postJson($url, [...$formation, 'rank' => 3])->assertConflict()->assertJsonPath('code', 'research_locked');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.next_upgrade.research_unlock', 'All Rank III projects');
        $rankThree = $this->getJson($url)->assertOk()->json('data.projects');
        $this->assertSame([30], array_values(array_unique(array_column(array_column($rankThree, 'next'), 'hall_level'))));
    }

    public function test_legacy_data_migration_preserves_research_progress_and_refunds_retired_work_once(): void
    {
        $guild = $this->signIn(100);
        $guild->forceFill([
            'hall_level' => 30,
            'research_ranks' => ['str' => 1, 'int' => 3, 'recruit_gold' => 3, 'capacity' => 3],
            'research_project' => 'hall_gold', 'research_due_at' => now()->addHour(),
        ])->save();

        $migration = require database_path('migrations/2026_12_02_000000_remove_legacy_compatibility_data.php');
        $migration->up();
        $migration->up();
        $guild->refresh();
        $this->assertSame(['attributes' => 3, 'recruit_gold' => 3], $guild->research_ranks);
        $this->assertNull($guild->research_project);
        $this->assertSame(1, $guild->activities()->where('kind', 'research_cancelled')->count());
        $this->assertSame(['str' => 3, 'vit' => 3, 'dex' => 3, 'int' => 3, 'agi' => 3], array_slice($guild->combatResearch(), 0, 5, true));
        $this->assertSame($guild->hall()->capacity(), $guild->rosterCapacity());
        $url = '/api/v1/guild/hall/research';
        $projects = $this->getJson($url)->assertOk()->assertJsonPath('data.gold', 7100)->assertJsonPath('data.active', null)->json('data.projects');
        $this->assertSame(3, collect($projects)->firstWhere('code', 'attributes')['rank']);
        $this->assertNull(collect($projects)->firstWhere('code', 'capacity'));
        $this->getJson($url)->assertJsonPath('data.gold', 7100);
        $this->postJson($url, ['code' => 'hall_gold', 'rank' => 1])->assertUnprocessable();

        $this->app->instance(RecruitmentBoard::class, new RecruitmentBoard(85));
        $offers = $this->getJson('/api/v1/recruitment-offers')->assertOk()->json('data');
        $this->assertCount(2, array_filter($offers, static fn (array $offer): bool => $offer['special_recruit']));
    }

    public function test_recruitment_board_persists_and_each_candidate_can_be_hired_once(): void
    {
        $guild = $this->signIn(165);
        $offers = $this->getJson('/api/v1/recruitment-offers')
            ->assertOk()->assertJsonCount(12, 'data')->json('data');
        $guild->recruitmentOffers()->where('special_recruit', false)->update(['trait_codes' => null]);
        $guild->recruitmentOffers()->findOrFail($offers[0]['id'])->update(['trait_codes' => ['windrunner', 'stout']]);
        $offers = $this->getJson('/api/v1/recruitment-offers')->assertJsonPath('data.0.traits.0.bonus', 12)->assertJsonPath('data.0.cost_gold', 70)
            ->assertJsonPath('data.1.cost_gold', 25)->json('data');
        $this->assertSame($offers, $this->getJson('/api/v1/recruitment-offers')->json('data'));
        $this->getJson('/api/v1/adventurers')->assertJsonCount(0, 'data');

        $hire = $this->postJson('/api/v1/adventurers', [
            'offer_id' => $offers[0]['id'], 'class_code' => 'bard', 'name' => 'Override',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Override')
            ->assertJsonPath('data.class_code', $offers[0]['class_code'])
            ->assertJsonPath('data.level', 1)
            ->assertJsonPath('data.traits', $offers[0]['traits'])
            ->assertJsonPath('data.stats', $offers[0]['stats'])->json('data');

        $this->postJson('/api/v1/adventurers', ['offer_id' => $offers[0]['id'], 'name' => 'Override'])->assertNotFound();
        $this->postJson('/api/v1/adventurers', ['offer_id' => $offers[1]['id']])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/adventurers', ['offer_id' => $offers[1]['id'], 'name' => 'Guard#42'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/adventurers', ['offer_id' => $offers[1]['id'], 'name' => ' override '])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $replacement = $this->getJson('/api/v1/recruitment-offers')->assertJsonCount(12, 'data')->json('data');
        $this->assertSame(array_slice($offers, 1, 9), array_slice($replacement, 0, 9));
        $this->assertSame(array_slice($offers, 10), array_slice($replacement, 10));
        $this->assertNotContains($offers[0]['id'], array_column($replacement, 'id'));

        foreach (array_slice($offers, 1, 3) as $offer) {
            $this->postJson('/api/v1/adventurers', ['offer_id' => $offer['id'], 'name' => $offer['name']])->assertCreated();
        }
        $this->getJson('/api/v1/guild')->assertJsonPath('data.gold', 20)->assertJsonPath('data.roster_count', 4);
        $this->getJson('/api/v1/guild/activity')->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonPath('data.3.kind', 'adventurer_recruited')
            ->assertJsonPath('data.3.description', $hire['name'].' joined the guild as a '.ucfirst($hire['class_code']).'.');
        $this->postJson('/api/v1/adventurers', ['offer_id' => $replacement[9]['id'], 'name' => $replacement[9]['name']])
            ->assertConflict()->assertJsonPath('code', 'insufficient_gold');
        $this->postJson('/api/v1/adventurers', ['offer_id' => ['invalid']])->assertUnprocessable();

        $adventurer = $guild->adventurers()->findOrFail($hire['id']);
        $adventurer->forceFill(['xp' => 40])->save();
        $this->getJson('/api/v1/adventurers/'.$adventurer->id)
            ->assertJsonPath('data.level', 2)->assertJsonPath('data.stats.max_hp', $hire['stats']['max_hp'] + 4);
        $adventurer->forceFill(['xp' => 1800])->save();
        $this->getJson('/api/v1/adventurers/'.$adventurer->id)
            ->assertJsonPath('data.level', 3)->assertJsonPath('data.level_cap', 3)->assertJsonPath('data.next_level_xp', null);
        $this->assertSame(1800, $adventurer->refresh()->xp);
        $guild->forceFill(['hall_level' => 4])->save();
        $this->getJson('/api/v1/adventurers/'.$adventurer->id)
            ->assertJsonPath('data.level', 10)->assertJsonPath('data.next_level_xp', 2200);
        $adventurer->forceFill(['xp' => 70800])->save();
        $guild->forceFill(['hall_level' => 30])->save();
        $this->getJson('/api/v1/adventurers/'.$adventurer->id)
            ->assertJsonPath('data.level', 60)->assertJsonPath('data.next_level_xp', null);

        $first = $this->getJson('/api/v1/adventurers?per_page=2')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/adventurers?per_page=2&cursor='.$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.next_cursor', null);
        $this->getJson('/api/v1/adventurers?cursor=invalid')->assertUnprocessable()->assertJsonValidationErrors('cursor');

        $otherGuild = $this->signIn();
        $this->getJson('/api/v1/guild/activity')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/adventurers', ['offer_id' => $replacement[3]['id'], 'name' => $replacement[3]['name']])->assertNotFound();
        $this->assertSame(120, $otherGuild->refresh()->gold);
    }

    public function test_a_trait_surcharge_can_make_a_candidate_unaffordable(): void
    {
        $guild = $this->signIn(25);
        $offer = $this->getJson('/api/v1/recruitment-offers')->json('data.0.id');
        $guild->recruitmentOffers()->findOrFail($offer)->update(['trait_codes' => ['stout']]);

        $this->getJson('/api/v1/recruitment-offers')->assertJsonPath('data.0.cost_gold', 30);
        $this->postJson('/api/v1/adventurers', ['offer_id' => $offer, 'name' => 'New Recruit', 'cost_gold' => 25])
            ->assertConflict()->assertJsonPath('code', 'insufficient_gold');
        $this->assertSame(25, $guild->refresh()->gold);
        $this->assertDatabaseCount('adventurers', 0);
        $this->assertModelExists($guild->recruitmentOffers()->findOrFail($offer));
    }

    public function test_hall_upgrades_are_sequential_and_retries_do_not_charge_twice(): void
    {
        $this->seed();
        $this->freezeSecond();
        $guild = $this->signIn(350);

        $this->getJson('/api/v1/guild/hall')->assertJsonPath('data.next_upgrade.requirements.0.current', 0)
            ->assertJsonPath('data.next_upgrade.roster_capacity', 10)
            ->assertJsonPath('data.next_upgrade.quest_unlocks', ['from' => 4, 'to' => 6])
            ->assertJsonPath('data.next_upgrade.recruitment', ['level' => 2, 'base_cost_gold' => 40])
            ->assertJsonPath('data.next_upgrade.requirements.0.required', 1)
            ->assertJsonPath('data.next_upgrade.requirements.1.current', 0);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])
            ->assertConflict()->assertJsonPath('code', 'hall_requirements_unmet');
        $this->assertSame(350, $guild->refresh()->gold);
        $this->recordQuestOutcomes($guild, 'frontier-1-easy', 2);
        $this->recordQuestOutcomes($guild, 'frontier-1-easy', 1, 'defeat');
        $this->recordQuestOutcomes($guild, 'frontier-1-easy', 1, status: 'pending');

        $offer = $this->getJson('/api/v1/recruitment-offers')->json('data.0.id');
        for ($index = 0; $index < 6; $index++) {
            $guild->adventurers()->create(['name' => 'Guard', 'class_code' => 'warrior']);
        }
        $this->postJson('/api/v1/adventurers', ['offer_id' => $offer, 'name' => 'New Recruit'])
            ->assertConflict()->assertJsonPath('code', 'roster_full');
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 3])->assertUnprocessable();
        $this->getJson('/api/v1/guild/hall')->assertJsonPath('data.next_upgrade.requirements.1.current', 0);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])
            ->assertConflict()->assertJsonPath('code', 'hall_requirements_unmet');
        $this->recordQuestOutcomes($guild, 'frontier-1-easy', 1);
        $this->getJson('/api/v1/guild/hall')
            ->assertJsonPath('data.next_upgrade.requirements.0.encounters.0.title', 'The Broken Reliquary')
            ->assertJsonPath('data.next_upgrade.requirements.0.met', false);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])
            ->assertConflict()->assertJsonPath('code', 'hall_requirements_unmet');
        $this->recordQuestOutcomes($guild, 'frontier-3-hard', 1, 'defeat');
        $this->recordQuestOutcomes($guild, 'frontier-3-hard', 1, status: 'pending');
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])->assertConflict();
        $this->recordQuestOutcomes($guild, 'frontier-3-hard', 1);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])->assertConflict();
        $this->recordQuestOutcomes($guild, 'frontier-1-normal', 1);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])
            ->assertOk()->assertJsonPath('data.roster_capacity', 6)
            ->assertJsonPath('data.upgrade_in_progress.due_at', now('UTC')->addMinutes(5)->toISOString());
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])->assertOk();
        $this->assertSame(270, $guild->refresh()->gold);
        $this->travel(299)->seconds();
        $this->getJson('/api/v1/guild/hall')->assertJsonPath('data.level', 1);
        $this->travel(1)->seconds();
        $this->artisan('hall:complete-upgrades')->assertSuccessful();
        $this->artisan('hall:complete-upgrades')->assertSuccessful();
        $this->getJson('/api/v1/guild/hall')->assertJsonPath('data.level', 2)
            ->assertJsonPath('data.roster_capacity', 10)->assertJsonPath('data.upgrade_in_progress', null);
        $this->getJson('/api/v1/guild/activity')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'hall_upgrade_completed')
            ->assertJsonPath('data.0.occurred_at', now('UTC')->toISOString())
            ->assertJsonPath('data.1.kind', 'hall_upgrade_started');

        $this->postJson('/api/v1/adventurers', ['offer_id' => $offer, 'name' => 'New Recruit'])->assertNotFound();
        $offer = $this->getJson('/api/v1/recruitment-offers')->json('data.0.id');
        $guild->recruitmentOffers()->findOrFail($offer)->update(['trait_codes' => ['hardy']]);
        $this->getJson('/api/v1/recruitment-offers')->assertJsonPath('data.0.cost_gold', 50);
        $this->postJson('/api/v1/adventurers', ['offer_id' => $offer, 'name' => 'New Recruit'])->assertCreated()
            ->assertJsonPath('data.level', 2)->assertJsonPath('data.xp', 40);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.hall.next_upgrade.requirements.0.required', 6)
            ->assertJsonPath('data.hall.next_upgrade.requirements.2.current', 0);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 3])
            ->assertConflict()->assertJsonPath('code', 'hall_requirements_unmet');
        $this->recordQuestOutcomes($guild, 'frontier-6-hard', 1);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 3])->assertConflict();
        $this->recordQuestOutcomes($guild, 'frontier-4-normal', 1);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 3])
            ->assertOk()->assertJsonPath('data.upgrade_in_progress.target_level', 3);
        $this->travel(50)->minutes();
        $this->getJson('/api/v1/guild/hall')->assertJsonPath('data.roster_capacity', 14)
            ->assertJsonPath('data.next_upgrade.target_level', 4)
            ->assertJsonPath('data.next_upgrade.requirements.0.encounters.0.title', 'The Last Watchfire')
            ->assertJsonPath('data.next_upgrade.requirements.0.encounters.0.suggested_level', 10)
            ->assertJsonCount(2, 'data.next_upgrade.requirements');
        $this->getJson('/api/v1/recruitment-offers')->assertJsonPath('data.0.level', 3);
        $this->assertSame(55, $guild->refresh()->gold);

        $guild->forceFill(['hall_level' => 30])->save();
        $this->getJson('/api/v1/guild/hall')->assertJsonPath('data.level', 30)
            ->assertJsonPath('data.roster_capacity', 68)->assertJsonPath('data.next_upgrade', null);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 31])
            ->assertConflict()->assertJsonPath('code', 'hall_at_max_level');
    }

    public function test_hall_six_requires_the_first_normal_raid_even_with_both_quest_wins(): void
    {
        $this->seed();
        $guild = $this->signIn(10000);
        $guild->forceFill(['hall_level' => 5])->save();
        foreach (['normal', 'hard'] as $difficulty) {
            $quest = Quest::query()->whereNull('raid_hall_level')->where('suggested_level', 13)
                ->where('difficulty', $difficulty)->sole();
            $this->recordQuestOutcomes($guild, $quest->code, 1);
        }

        $this->recordQuestOutcomes($guild, 'raid-bellkeeper-hard', 1);
        $this->getJson('/api/v1/guild/hall')
            ->assertJsonPath('data.next_upgrade.requirements.2.encounters.0.code', 'raid-bellkeeper')
            ->assertJsonPath('data.next_upgrade.requirements.2.met', false);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 6])
            ->assertConflict()->assertJsonPath('code', 'hall_requirements_unmet');

        $this->recordQuestOutcomes($guild, 'raid-bellkeeper', 1);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 6])
            ->assertOk()->assertJsonPath('data.upgrade_in_progress.target_level', 6);
    }

    public function test_late_hall_requires_a_distinct_hard_win_only_if_the_band_has_multiple_levels(): void
    {
        $this->seed();
        $guild = $this->signIn(200000);
        $guild->forceFill(['hall_level' => 10])->save();
        $this->assertSame(22, GuildHall::questCap(10));
        $this->getJson('/api/v1/guild/hall')->assertJsonCount(2, 'data.next_upgrade.requirements');

        $guild->forceFill(['hall_level' => 29])->save();
        $requirements = $this->getJson('/api/v1/guild/hall')->assertJsonCount(4, 'data.next_upgrade.requirements')
            ->json('data.next_upgrade.requirements');
        $this->assertSame(58, $requirements[0]['encounters'][0]['suggested_level']);
        $this->assertSame(57, $requirements[2]['encounters'][0]['suggested_level']);
        $this->assertSame(27, Quest::findOrFail($requirements[3]['encounters'][0]['code'])->raid_hall_level);

        $this->recordQuestOutcomes($guild, $requirements[0]['encounters'][0]['code'], 2);
        foreach ([1, 3] as $index) {
            $this->recordQuestOutcomes($guild, $requirements[$index]['encounters'][0]['code'], 1);
        }
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 30])
            ->assertConflict()->assertJsonPath('code', 'hall_requirements_unmet');
        $this->recordQuestOutcomes($guild, $requirements[2]['encounters'][0]['code'], 1);
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 30])
            ->assertConflict()->assertJsonPath('code', 'insufficient_gold');
        $guild->forceFill(['gold' => 300000])->save();
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 30])
            ->assertOk()->assertJsonPath('data.upgrade_in_progress.target_level', 30);
        $this->assertSame(0, $guild->refresh()->gold);
    }

    public function test_saved_parties_preserve_slot_order_and_are_scoped_to_the_owner(): void
    {
        $guild = $this->signIn();
        $ids = [];
        foreach (['warrior', 'ranger', 'mage', 'cleric', 'cleric'] as $class) {
            $ids[] = (string) $guild->adventurers()->create(['name' => 'Guard', 'class_code' => $class])->id;
        }

        $other = $this->signIn();
        $outsider = (string) $other->adventurers()->create(['name' => 'Outsider', 'class_code' => 'warrior'])->id;
        $foreignParty = $this->postJson('/api/v1/parties', ['name' => 'Foreign', 'member_ids' => [$outsider]])
            ->assertCreated()->json('data.id');

        $this->actingAs($guild->user);
        $this->getJson('/api/v1/adventurers/'.$outsider)->assertNotFound();
        $this->getJson('/api/v1/parties/'.$foreignParty)->assertNotFound();
        $this->putJson('/api/v1/parties/'.$foreignParty, ['name' => 'Foreign', 'member_ids' => [$ids[0]]])->assertNotFound();
        $this->deleteJson('/api/v1/parties/'.$foreignParty)->assertNotFound();

        foreach ([[], $ids, [$ids[0], $ids[0]], [$outsider]] as $invalid) {
            $this->postJson('/api/v1/parties', ['name' => 'Invalid', 'member_ids' => $invalid])->assertUnprocessable();
        }

        $lineup = array_slice($ids, 0, 4);
        $totalPower = $guild->adventurers()->whereKey($lineup)->with('equipment.definition')->get()->sum->combatPower();
        $party = $this->postJson('/api/v1/parties', ['name' => 'First Watch', 'member_ids' => $lineup])
            ->assertCreated()->assertJsonCount(4, 'data.members')->assertJsonPath('data.total_combat_power', $totalPower)
            ->assertJsonPath('data.formation_type', 'standard')->json('data.id');
        $this->putJson('/api/v1/parties/'.$party, ['name' => 'Second Watch', 'member_ids' => $lineup, 'formation_type' => 'unknown'])
            ->assertUnprocessable()->assertJsonValidationErrors('formation_type');
        $this->putJson('/api/v1/parties/'.$party, ['name' => 'Second Watch', 'member_ids' => array_reverse($lineup)])
            ->assertOk()->assertJsonPath('data.members.0.adventurer_id', $lineup[3])
            ->assertJsonPath('data.members.3.adventurer_id', $lineup[0]);
        $this->getJson('/api/v1/parties')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Second Watch')
            ->assertJsonPath('data.0.total_combat_power', $totalPower);
        $this->deleteJson('/api/v1/parties/'.$party)->assertNoContent();
        $this->assertDatabaseCount('party_members', 1);
    }

    public function test_siege_groups_save_six_ordered_parties_at_maximum_hall_level(): void
    {
        $guild = $this->signIn();
        $adventurers = [];
        for ($index = 1; $index <= 24; $index++) {
            $adventurers[] = (string) $guild->adventurers()->create(['name' => "Guard $index", 'class_code' => 'warrior'])->id;
        }
        $parties = array_map(
            static fn (array $ids): array => ['formation_type' => 'standard', 'member_ids' => $ids],
            array_chunk($adventurers, 4),
        );
        $payload = ['name' => 'Crown Company', 'kind' => 'siege', 'siege_parties' => $parties];
        $this->postJson('/api/v1/parties', $payload)->assertConflict()->assertJsonPath('code', 'siege_locked');

        $guild->forceFill(['hall_level' => GuildHall::MAX_LEVEL])->save();
        $parties[5]['formation_type'] = 'shield_wall';
        $payload['siege_parties'] = $parties;
        $this->postJson('/api/v1/parties', $payload)->assertConflict()->assertJsonPath('code', 'formation_locked');
        $guild->forceFill(['research_ranks' => ['speed' => 1]])->save();

        $created = $this->postJson('/api/v1/parties', $payload)->assertCreated()
            ->assertJsonPath('data.kind', 'siege')
            ->assertJsonPath('data.siege_formations', array_column($parties, 'formation_type'))
            ->assertJsonCount(24, 'data.members');
        $this->assertSame(range(1, 24), array_column($created->json('data.members'), 'slot'));
        $id = $created->json('data.id');
        $this->getJson('/api/v1/parties?kind=siege')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/parties?kind=raid')->assertOk()->assertJsonCount(0, 'data');

        unset($payload['kind']);
        $payload['siege_parties'][5]['member_ids'] = [$adventurers[0]];
        $this->putJson("/api/v1/parties/$id", $payload)->assertUnprocessable();
        $payload['siege_parties'][5]['member_ids'] = [$adventurers[23]];
        $payload['siege_parties'][0]['member_ids'] = [];
        $updated = $this->putJson("/api/v1/parties/$id", $payload)->assertOk();
        $this->assertSame([...range(5, 20), 21], array_column($updated->json('data.members'), 'slot'));
        $this->getJson("/api/v1/parties/$id")->assertJsonPath('data.members.16.adventurer_id', $adventurers[23]);

        $this->deleteJson("/api/v1/parties/$id")->assertNoContent();
        $this->assertDatabaseCount('adventurers', 24);
    }

    public function test_recruiting_completes_a_due_hall_upgrade_before_checking_roster_capacity(): void
    {
        $this->freezeSecond();
        $guild = $this->signIn(500);
        $offer = $this->getJson('/api/v1/recruitment-offers')->assertOk()->json('data.0.id');
        $guild->recruitmentOffers()->whereKey($offer)->update(['lock_slot' => 1]);
        for ($index = 0; $index < 6; $index++) {
            $guild->adventurers()->create(['name' => 'Guard '.$index, 'class_code' => 'warrior']);
        }
        $guild->forceFill(['hall_upgrade_due_at' => now()->subMinute()])->save();

        $this->postJson('/api/v1/adventurers', ['offer_id' => $offer, 'name' => 'New Recruit'])->assertCreated();

        $guild->refresh();
        $this->assertSame(2, $guild->hall_level);
        $this->assertNull($guild->hall_upgrade_due_at);
        $this->assertSame(7, $guild->adventurers()->count());
    }

    private function signIn(int $gold = 120): Guild
    {
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Iron Watch']);
        $guild->forceFill(['gold' => $gold])->save();
        $this->actingAs($user);

        return $guild;
    }
}
