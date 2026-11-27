<?php

namespace Tests\Feature;

use App\Actions\Roster\RecruitmentBoard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RecordsQuestOutcomes;
use Tests\TestCase;

class RecruitmentRefreshTest extends TestCase
{
    use RecordsQuestOutcomes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RecruitmentBoard::class, new RecruitmentBoard(100));
    }

    public function test_existing_board_names_that_match_the_roster_are_replaced_without_resetting_the_offer(): void
    {
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $guild->forceFill(['hall_level' => 30])->save();
        $this->actingAs($user);
        $initial = $this->getJson('/api/v1/recruitment-offers')->assertJsonCount(12, 'data')->json('data');
        $this->putJson("/api/v1/recruitment-offers/{$initial[0]['id']}/lock")->assertNoContent();
        foreach ($initial as $offer) {
            $guild->adventurers()->create(['name' => mb_strtoupper($offer['name']), 'class_code' => 'warrior']);
        }

        $current = $this->getJson('/api/v1/recruitment-offers')->assertJsonCount(12, 'data')->json('data');
        $this->assertSame([], array_intersect(array_column($initial, 'name'), array_column($current, 'name')));
        $this->assertCount(12, array_unique(array_column($current, 'name')));
        $this->assertSame(array_replace($initial[0], ['name' => $current[0]['name'], 'locked' => true]), $current[0]);
    }

    public function test_manual_refresh_is_local_only_and_preserves_the_locked_candidate(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);

        $initial = $this->getJson('/api/v1/recruitment-offers')
            ->assertJsonPath('meta.can_refresh', false)->json('data');
        $ids = array_column($initial, 'id');
        $this->postJson('/api/v1/recruitment-offers/refresh')->assertNotFound();
        $this->assertSame($ids, array_column($this->getJson('/api/v1/recruitment-offers')->json('data'), 'id'));

        $this->app->instance('env', 'local');
        $this->withSession(['_token' => 'test-csrf-token'])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf-token');
        $this->putJson("/api/v1/recruitment-offers/{$ids[0]}/lock")->assertNoContent();
        $this->travel(1)->hours();
        $this->postJson('/api/v1/recruitment-offers/refresh')->assertNoContent();

        $refreshed = $this->getJson('/api/v1/recruitment-offers')
            ->assertJsonPath('meta.can_refresh', true)
            ->assertJsonPath('meta.refresh_at', now('UTC')->addHour()->toISOString())
            ->assertJsonCount(12, 'data')->json('data');
        $this->assertSame(array_replace($initial[0], ['locked' => true]), $refreshed[0]);
        $this->assertSame([$ids[0]], array_values(array_intersect($ids, array_column($refreshed, 'id'))));
        $this->assertSame([$initial[0]['name']], array_values(array_intersect(
            array_column($initial, 'name'), array_column($refreshed, 'name'),
        )));
    }

    public function test_hourly_rotation_preserves_the_locked_candidate_and_hiring_releases_the_lock(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);

        $initial = $this->getJson('/api/v1/recruitment-offers')
            ->assertJsonPath('meta.refresh_at', now('UTC')->addHour()->toISOString())
            ->assertJsonCount(12, 'data')->json('data');
        [$first, $second] = array_column($initial, 'id');
        $this->putJson("/api/v1/recruitment-offers/$first/lock")->assertNoContent();
        $guild->forceFill(['recruitment_refresh_at' => now('UTC')->addHours(4)])->save();
        $this->getJson('/api/v1/recruitment-offers')
            ->assertJsonPath('meta.refresh_at', now('UTC')->addHour()->toISOString())
            ->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.locked', true);
        $this->putJson("/api/v1/recruitment-offers/$first/lock")->assertNoContent();
        $this->putJson("/api/v1/recruitment-offers/$second/lock")
            ->assertConflict()->assertJsonPath('code', 'recruitment_lock_limit');

        $this->travel(3599)->seconds();
        $this->assertSame(array_column($initial, 'id'), array_column($this->getJson('/api/v1/recruitment-offers')->json('data'), 'id'));
        $this->travel(1)->seconds();
        $this->postJson('/api/v1/adventurers', ['offer_id' => $second, 'name' => 'New Recruit'])->assertNotFound();

        $rotated = $this->getJson('/api/v1/recruitment-offers')
            ->assertJsonPath('meta.refresh_at', now('UTC')->addHour()->toISOString())
            ->assertJsonPath('data.0.locked', true)->assertJsonCount(12, 'data')->json('data');
        $this->assertSame(array_replace($initial[0], ['locked' => true]), $rotated[0]);
        $this->assertSame([$first], array_values(array_intersect(array_column($initial, 'id'), array_column($rotated, 'id'))));
        $this->assertSame([$initial[0]['name']], array_values(array_intersect(
            array_column($initial, 'name'), array_column($rotated, 'name'),
        )));

        $this->seed();
        $this->recordQuestOutcomes($guild, 'roadside-watch', 1);
        $this->recordQuestOutcomes($guild, 'the-broken-reliquary', 1);
        for ($index = 0; $index < 3; $index++) {
            $guild->adventurers()->create(['name' => 'Guard', 'class_code' => 'warrior']);
        }
        $guild->gold = 250;
        $guild->save();
        $this->postJson('/api/v1/guild/hall/upgrades', ['target_level' => 2])->assertOk();
        $this->travel(15)->minutes();
        $this->artisan('hall:complete-upgrades')->assertSuccessful();
        $this->getJson('/api/v1/recruitment-offers')->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('data.0.level', 1)->assertJsonPath('data.1.level', 2);

        $this->postJson('/api/v1/adventurers', ['offer_id' => $first, 'name' => $initial[0]['name']])
            ->assertCreated()->assertJsonPath('data.name', $initial[0]['name']);
        $offers = $this->getJson('/api/v1/recruitment-offers')->assertJsonCount(10, 'data')->json('data');
        $this->assertNotContains(true, array_column($offers, 'locked'));
        $this->putJson("/api/v1/recruitment-offers/{$offers[0]['id']}/lock")->assertNoContent();
    }

    public function test_unlock_restores_rotation_and_offline_refresh_uses_the_original_schedule(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $initial = array_column($this->getJson('/api/v1/recruitment-offers')->json('data'), 'id');
        $id = $initial[0];
        $this->putJson("/api/v1/recruitment-offers/$id/lock")->assertNoContent();

        $outsider = User::factory()->create();
        $outsider->guild()->create(['name' => 'Outsiders']);
        $this->actingAs($outsider)->deleteJson("/api/v1/recruitment-offers/$id/lock")->assertNotFound();
        $this->actingAs($user)->deleteJson("/api/v1/recruitment-offers/$id/lock")->assertNoContent();
        $this->travel(9)->hours();
        $this->travel(15)->minutes();
        $offers = $this->getJson('/api/v1/recruitment-offers')
            ->assertJsonPath('meta.refresh_at', now('UTC')->addMinutes(45)->toISOString())->json('data');
        $this->assertSame([], array_intersect($initial, array_column($offers, 'id')));
    }
}
