<?php

namespace Tests\Feature;

use App\Game\Guild\GuildHall;
use App\Game\WorldCatalog;
use App\Models\Expedition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RecordsQuestOutcomes;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RecordsQuestOutcomes, RefreshDatabase;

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
