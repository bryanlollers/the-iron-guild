<?php

namespace Tests\Feature;

use App\Actions\Guild\GuildNotifications;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RecordsQuestOutcomes;
use Tests\TestCase;

class GuildNotificationTest extends TestCase
{
    use RecordsQuestOutcomes, RefreshDatabase;

    public function test_ready_notice_requires_every_requirement_and_is_delivered_once(): void
    {
        $this->seed();
        $this->freezeSecond();
        $url = '/api/v1/guild/notifications';
        $this->getJson($url)->assertUnauthorized();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $this->actingAs($user);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');

        $this->recordQuestOutcomes($guild, 'roadside-watch', 1);
        $this->recordQuestOutcomes($guild, 'the-broken-reliquary', 1);
        foreach (['Ari', 'Bryn', 'Cora'] as $name) {
            $guild->adventurers()->create(['name' => $name, 'class_code' => 'warrior']);
        }
        $guild->forceFill(['gold' => 79])->save();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');
        $guild->forceFill(['gold' => 80])->save();
        $item = $this->getJson($url)->assertOk()->assertJsonPath('data.unread.hall', 1)
            ->assertJsonPath('data.items.0.title', 'Guild Hall Upgrade Ready')->json('data.items.0');
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.items');
        $this->putJson("$url/read", ['id' => $item['id']])->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.read', true)->assertJsonMissingPath('data.unread.hall');
        $this->assertDatabaseCount('guild_notifications', 1);
    }

    public function test_unread_notifications_are_scoped_and_mark_all_excludes_future_deliveries(): void
    {
        $this->freezeSecond();
        $url = '/api/v1/guild/notifications';
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        GuildNotifications::send($guild, 'recovery:1', 'roster', 'Recovery Complete', 'Ready for duty.', '/roster', now('UTC')->toImmutable()->addMinute());
        GuildNotifications::send($guild, 'job:1', 'crafting', 'Materials Processed', 'Added to stash.', '/crafting?tab=process');
        GuildNotifications::send($guild, 'achievement:1', 'achievements', 'Achievement Unlocked', 'First Contract', '/achievements');
        $this->actingAs($user);
        $inbox = $this->getJson($url)->assertOk()->assertJsonPath('data.unread.workshop', 1)->assertJsonFragment(['destination' => '/workshop?tab=process'])
            ->assertJsonCount(2, 'data.items')->json('data');

        $other = User::factory()->create();
        $other->guild()->create(['name' => 'Other']);
        $this->actingAs($other);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');
        $this->putJson("$url/read", ['id' => collect($inbox['items'])->firstWhere('section', 'workshop')['id']])->assertNoContent();
        $this->assertNull(DB::table('guild_notifications')->where('event_key', 'job:1')->value('read_at'));

        $this->actingAs($user);
        $this->travel(1)->minute();
        $this->putJson("$url/read", [
            'through_id' => $inbox['through_id'], 'through_at' => $inbox['through_at'], 'sections' => ['workshop'],
        ])->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonPath('data.unread.roster', 1)
            ->assertJsonPath('data.unread.achievements', 1)->assertJsonMissingPath('data.unread.workshop');
    }
}
