<?php

namespace Tests\Feature;

use App\Actions\Expeditions\SettleExpedition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdventurerDismissalTest extends TestCase
{
    use RefreshDatabase;

    public function test_dismissal_keeps_at_least_one_adventurer_in_the_guild(): void
    {
        $owner = User::factory()->create();
        $guild = $owner->guild()->create(['name' => 'Wardens']);
        $departing = $guild->adventurers()->create(['name' => 'Ari', 'class_code' => 'ranger']);
        $remaining = $guild->adventurers()->create(['name' => 'Iona', 'class_code' => 'mage']);
        $this->actingAs($owner);

        $this->deleteJson("/api/v1/adventurers/{$departing->id}", ['confirmation' => 'DISMISS'])->assertNoContent();
        $this->deleteJson("/api/v1/adventurers/{$remaining->id}", ['confirmation' => 'DISMISS'])
            ->assertConflict()->assertJsonPath('code', 'last_adventurer');

        $this->assertSame([$remaining->id], $guild->adventurers()->pluck('id')->all());
    }

    public function test_dismissal_requires_confirmation_and_an_idle_owned_adventurer(): void
    {
        $this->seed();
        $this->freezeSecond();
        Bus::fake();
        $owner = User::factory()->create();
        $guild = $owner->guild()->create(['name' => 'Wardens']);
        $guild->forceFill(['hall_level' => 3])->save();
        $this->actingAs($owner);

        $name = $this->getJson('/api/v1/recruitment-offers')->assertOk()->json('data.0.name');
        $adventurer = $guild->adventurers()->create(['name' => mb_strtoupper($name), 'class_code' => 'warrior']);
        $adventurer->forceFill(['xp' => 1800])->save();
        $first = $guild->adventurers()->create(['name' => 'Ari', 'class_code' => 'ranger']);
        $last = $guild->adventurers()->create(['name' => 'Iona', 'class_code' => 'mage']);
        $sword = DB::table('inventory_items')->insertGetId([
            'guild_id' => $guild->id, 'item_code' => 'frontier-1-0-sword', 'slot' => 'weapon',
            'equipped_adventurer_id' => $adventurer->id,
        ]);
        $main = $this->postJson('/api/v1/parties', [
            'name' => 'Wardens', 'member_ids' => [(string) $first->id, (string) $adventurer->id, (string) $last->id],
        ])->assertCreated()->json('data.id');
        $solo = $this->postJson('/api/v1/parties', [
            'name' => 'Scout', 'member_ids' => [(string) $adventurer->id],
        ])->assertCreated()->json('data.id');
        $raid = $this->postJson('/api/v1/parties', [
            'kind' => 'raid', 'name' => 'Belfry Wardens', 'second_formation_type' => 'standard', 'first_party_size' => 1, 'member_ids' => [(string) $adventurer->id, (string) $last->id],
        ])->assertCreated()->json('data.id');

        $url = '/api/v1/adventurers/'.$adventurer->id;
        $this->deleteJson($url, ['confirmation' => 'dismiss'])->assertUnprocessable();
        $outsider = User::factory()->create();
        $outsider->guild()->create(['name' => 'Outsiders']);
        $this->actingAs($outsider)->deleteJson($url, ['confirmation' => 'DISMISS'])->assertNotFound();
        $this->actingAs($owner);
        $expedition = $this->postJson('/api/v1/expeditions', ['quest_code' => 'frontier-1-easy', 'party_id' => $solo], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.id');
        $this->deleteJson($url, ['confirmation' => 'DISMISS'])->assertConflict()->assertJsonPath('code', 'adventurer_busy');
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => $adventurer->id]);

        $this->travel(1)->minute();
        app(SettleExpedition::class)->handle((int) $expedition);
        $this->deleteJson($url, ['confirmation' => 'DISMISS'])->assertNoContent();
        $this->assertSoftDeleted($adventurer);
        $this->getJson('/api/v1/guild/activity')->assertOk()
            ->assertJsonPath('data.0.kind', 'adventurer_dismissed')
            ->assertJsonPath('data.0.description', $adventurer->name.' was dismissed from the guild.');
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/v1/guild')->assertJsonPath('data.roster_count', 2);
        $this->assertDatabaseHas('inventory_items', ['id' => $sword, 'equipped_adventurer_id' => null]);
        $this->getJson('/api/v1/parties/'.$solo)->assertNotFound();
        $this->getJson('/api/v1/parties/'.$main)->assertOk()->assertJsonCount(2, 'data.members')
            ->assertJsonPath('data.members.0.adventurer_id', (string) $first->id)
            ->assertJsonPath('data.members.1.adventurer_id', (string) $last->id)
            ->assertJsonPath('data.members.1.slot', 2);
        $this->getJson('/api/v1/parties?kind=raid')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $raid)
            ->assertJsonCount(1, 'data.0.members')
            ->assertJsonPath('data.0.members.0.adventurer_id', (string) $last->id)
            ->assertJsonPath('data.0.members.0.slot', 5);
        $this->assertDatabaseMissing('party_members', ['party_id' => $raid, 'adventurer_id' => $adventurer->id]);
        $this->getJson("/api/v1/expeditions/$expedition/journal")->assertOk();
        $offers = $this->getJson('/api/v1/recruitment-offers')->assertOk()->json('data');
        $this->assertCount(10, array_filter($offers, static fn (array $offer): bool => ! $offer['special_recruit']));
        $this->assertNotContains(mb_strtolower($name), array_map(mb_strtolower(...), array_column($offers, 'name')));
    }
}
