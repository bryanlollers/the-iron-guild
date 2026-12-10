<?php

namespace Tests\Feature;

use App\Actions\Notifications\GameNotification;
use App\Actions\Notifications\NotificationSection;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RecordsQuestOutcomes;
use Tests\TestCase;

class GuildNotificationTest extends TestCase
{
    use RecordsQuestOutcomes, RefreshDatabase;

    public function test_inbox_acknowledgement_excludes_notifications_delivered_during_the_read(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        GameNotification::send($guild, 'job:1', NotificationSection::Workshop, 'First Job', 'Completed.', '/workshop');
        $sent = false;
        DB::listen(static function (QueryExecuted $query) use ($guild, &$sent): void {
            if (! $sent && str_contains($query->sql, 'COUNT(*) AS unread')) {
                $sent = true;
                GameNotification::send($guild, 'job:2', NotificationSection::Workshop, 'Second Job', 'Completed.', '/workshop');
            }
        });

        $url = '/api/v1/guild/notifications';
        $inbox = $this->actingAs($user)->getJson($url)->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.unread.workshop', 1)->json('data');
        $this->putJson("$url/read", [
            'through_id' => $inbox['through_id'], 'through_at' => $inbox['through_at'], 'sections' => ['workshop'],
        ])->assertNoContent();

        $this->getJson($url)->assertOk()->assertJsonPath('data.unread.workshop', 1)
            ->assertJsonPath('data.items.0.title', 'Second Job')->assertJsonPath('data.items.0.read', false);
    }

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

        $this->recordQuestOutcomes($guild, 'frontier-1-normal', 1);
        $this->recordQuestOutcomes($guild, 'frontier-3-hard', 1);
        foreach (['Ari', 'Bryn', 'Cora'] as $name) {
            $guild->adventurers()->create(['name' => $name, 'class_code' => 'warrior']);
        }
        $guild->forceFill(['gold' => 79])->save();
        $this->artisan('hall:notify-ready')->assertSuccessful();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');
        $guild->forceFill(['gold' => 80])->save();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');
        $this->artisan('hall:notify-ready')->assertSuccessful();
        $item = $this->getJson($url)->assertOk()->assertJsonPath('data.unread.hall', 1)
            ->assertJsonPath('data.items.0.title', 'Guild Hall Upgrade Ready')->json('data.items.0');
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.items');
        $this->putJson("$url/read", ['id' => $item['id']])->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.read', true)->assertJsonMissingPath('data.unread.hall');
        $this->assertDatabaseCount('guild_notifications', 1);
    }

    public function test_inbox_does_not_refresh_an_overdue_recruitment_board(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        $guild->forceFill(['recruitment_refresh_at' => now('UTC')->subMinute()])->save();
        GameNotification::send($guild, 'existing', NotificationSection::Hall, 'Existing notice', 'Ready.', '/guild/hall');

        $this->actingAs($user)->getJson('/api/v1/guild/notifications')->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertTrue($guild->refresh()->recruitment_refresh_at->isPast());
        $this->artisan('recruitment:refresh-due')->assertSuccessful();
        $this->getJson('/api/v1/guild/notifications')->assertOk()->assertJsonPath('data.unread.recruitment', 1);
        $this->assertTrue($guild->refresh()->recruitment_refresh_at->isFuture());
    }

    public function test_legacy_data_migration_moves_crafting_notifications_to_the_workshop(): void
    {
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        // Retired section values can no longer be sent, so seed them as the legacy rows the migration converts.
        DB::table('guild_notifications')->insert([
            ['guild_id' => $guild->id, 'event_key' => 'job:1', 'section' => 'crafting', 'title' => 'Materials Processed',
                'message' => 'Added to stash.', 'destination' => '/crafting?tab=process', 'available_at' => now('UTC')->toDateTimeString()],
            ['guild_id' => $guild->id, 'event_key' => 'job:2', 'section' => 'crafting', 'title' => 'Item Forged',
                'message' => 'Added to stash.', 'destination' => '/crafting', 'available_at' => now('UTC')->toDateTimeString()],
        ]);

        $migration = require database_path('migrations/2026_12_02_000000_remove_legacy_compatibility_data.php');
        $migration->up();

        $this->assertSame(
            ['job:1' => ['workshop', '/workshop?tab=process'], 'job:2' => ['workshop', '/workshop']],
            DB::table('guild_notifications')->orderBy('event_key')->get()
                ->mapWithKeys(fn ($row): array => [$row->event_key => [$row->section, $row->destination]])->all(),
        );
    }

    public function test_unread_notifications_are_scoped_and_mark_all_excludes_future_deliveries(): void
    {
        $this->freezeSecond();
        $url = '/api/v1/guild/notifications';
        $user = User::factory()->create();
        $guild = $user->guild()->create(['name' => 'Wardens']);
        GameNotification::send($guild, 'recovery:1', NotificationSection::Roster, 'Recovery Complete', 'Ready for duty.', '/roster', now('UTC')->toImmutable()->addMinute());
        GameNotification::send($guild, 'job:1', NotificationSection::Workshop, 'Materials Processed', 'Added to stash.', '/workshop?tab=process');
        GameNotification::send($guild, 'achievement:1', NotificationSection::Achievements, 'Achievement Unlocked', 'First Contract', '/achievements');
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
