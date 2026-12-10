<?php

namespace Tests\Feature;

use App\Game\Guild\GuildHall;
use App\Game\WorldCatalog;
use App\Models\Expedition;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RecordsQuestOutcomes;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RecordsQuestOutcomes, RefreshDatabase;

    public function test_workshop_achievements_evaluate_history_once_and_skip_it_after_awards(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $jobs = array_map(static fn (string $kind): array => ['material_code' => "forge-1-$kind"], ['ingot', 'plank', 'leather', 'cloth']);
        $jobs[] = ['item' => ['rarity' => 'legendary']];
        foreach ($jobs as $output) {
            $job = $guild->workshopJobs()->make([
                'kind' => isset($output['item']) ? 'forge' : 'process',
                'request_key' => (string) Str::uuid(),
                'request_hash' => hash('sha256', json_encode($output, JSON_THROW_ON_ERROR)),
                'output' => $output,
                'due_at' => now('UTC'),
            ]);
            $job->completed_at = now('UTC');
            $job->save();
        }

        $historyReads = 0;
        DB::listen(static function (QueryExecuted $query) use (&$historyReads): void {
            if (str_starts_with($query->sql, 'select ') && str_contains($query->sql, 'crafting_jobs')) {
                $historyReads++;
            }
        });
        $this->actingAs($user);
        foreach ([1, 0] as $expectedReads) {
            $historyReads = 0;
            $board = collect($this->getJson('/api/v1/guild/achievements')->assertOk()->json('data.achievements'))->keyBy('code');
            $this->assertSame(now('UTC')->toISOString(), $board['refined']['earned_at']);
            $this->assertSame(now('UTC')->toISOString(), $board['masterwork']['earned_at']);
            $this->assertSame($expectedReads, $historyReads);
        }
    }

    public function test_ten_strong_awards_are_renamed_to_eight_strong(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        DB::table('guild_achievements')->insert(['guild_id' => $guild->id, 'code' => 'ten-strong', 'earned_at' => now('UTC')]);
        DB::table('guild_notifications')->insert([
            'guild_id' => $guild->id, 'event_key' => 'achievement:ten-strong', 'section' => 'achievements',
            'title' => 'Achievement Unlocked', 'message' => 'Ten Strong', 'destination' => '/guild/hall?tab=achievements',
            'available_at' => now('UTC'),
        ]);

        $migration = require database_path('migrations/2026_12_02_000001_rename_ten_strong_achievement.php');
        $migration->up();

        $this->assertDatabaseMissing('guild_achievements', ['code' => 'ten-strong']);
        $this->assertDatabaseHas('guild_notifications', ['event_key' => 'achievement:eight-strong', 'message' => 'Eight Strong']);
        $achievement = collect($this->getJson('/api/v1/guild/achievements')->assertOk()->json('data.achievements'))
            ->firstWhere('code', 'eight-strong');
        $this->assertSame('Eight Strong', $achievement['name']);
        $this->assertNotNull($achievement['earned_at']);
    }

    public function test_existing_raid_victories_credit_their_mode_once_and_unlock_titles(): void
    {
        $this->seed();
        $this->freezeSecond();
        $url = '/api/v1/guild/achievements';
        $this->getJson($url)->assertUnauthorized();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);

        $this->recordQuestOutcomes($guild, 'raid-bellkeeper', 2);
        $this->recordQuestOutcomes($guild, 'raid-bellkeeper-hard', 1, 'defeat');
        $this->recordQuestOutcomes($guild, 'raid-slag-foreman-hard', 1, status: Expedition::PENDING);
        $board = collect($this->getJson($url)->assertOk()->json('data.achievements'))->keyBy('code');
        $this->assertCount(20, $board->whereNotNull('dungeon'));
        $this->assertSame(now('UTC')->toISOString(), $board['raid-bellkeeper']['earned_at']);
        $this->assertSame(1, $board['normal-dungeons']['progress']);
        $this->assertNull($board['raid-bellkeeper-hard']['earned_at']);
        $this->assertNull($board['raid-slag-foreman-hard']['earned_at']);
        $this->putJson("$url/title", ['code' => 'hard-dungeons'])->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->travel(1)->hour();
        $this->recordQuestOutcomes($guild, 'raid-bellkeeper', 1);
        $this->assertSame($board['raid-bellkeeper']['earned_at'], collect($this->getJson($url)->json('data.achievements'))->keyBy('code')['raid-bellkeeper']['earned_at']);
        $this->assertSame(1, DB::table('guild_achievements')->where('guild_id', $guild->id)->where('code', 'raid-bellkeeper')->count());

        foreach (WorldCatalog::read('dungeon_bosses') as $boss) {
            if (in_array($boss['hall'], GuildHall::raidUnlockLevels(), true)) {
                $this->recordQuestOutcomes($guild, 'raid-'.$boss['code'], 1);
                $this->recordQuestOutcomes($guild, 'raid-'.$boss['code'].'-hard', 1);
            }
        }
        $board = collect($this->getJson($url)->assertOk()->json('data.achievements'))->keyBy('code');
        $this->assertSame(10, $board['normal-dungeons']['progress']);
        $this->assertSame(10, $board['hard-dungeons']['progress']);
        $this->putJson("$url/title", ['code' => 'hard-dungeons'])->assertOk()->assertJsonPath('data.selected_title', 'hard-dungeons');
        $this->getJson('/api/v1/guild')->assertJsonPath('data.achievement_title', 'Conqueror of the Deep');
        $this->putJson("$url/title", ['code' => null])->assertOk()->assertJsonPath('data.selected_title', null);
        $this->getJson('/api/v1/guild')->assertJsonPath('data.achievement_title', null);
    }
}
