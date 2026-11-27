<?php

namespace Tests\Feature;

use App\Models\Guild;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_and_signs_in_one_guild_owner(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertCreated()
            ->assertHeader('X-Server-Time')
            ->assertJsonPath('data.user.email', 'warden@example.com')
            ->assertJsonPath('data.guild.gold', 120)
            ->assertJsonPath('data.guild.roster_count', 4)
            ->assertJsonPath('data.guild.hall.level', 1)
            ->assertJsonMissingPath('data.user.password');

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, Guild::sole()->user_id);
        $this->assertTrue(Hash::check('test-password-123', $user->password));
        $this->getJson('/api/v1/guild')->assertOk()->assertJsonPath('data.name', 'Iron Watch');
        $roster = $this->getJson('/api/v1/adventurers')->assertOk()->assertJsonCount(4, 'data')->json('data');
        $this->assertSame([
            'Osric Ironvale' => 'warrior',
            'Maelin Dawnward' => 'cleric',
            'Tavin Ashgrove' => 'ranger',
            'Verena Runeveil' => 'mage',
        ], array_column($roster, 'class_code', 'name'));
        foreach ($roster as $adventurer) {
            $this->assertSame(1, $adventurer['level']);
            $this->assertSame(0, $adventurer['xp']);
            $this->assertSame([], $adventurer['traits']);
            $this->assertFalse($adventurer['special_recruit']);
        }

        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('guilds', 1);
        $this->assertDatabaseCount('adventurers', 4);
    }

    public function test_invalid_registration_creates_neither_record(): void
    {
        $this->postJson('/api/v1/auth/register', array_replace($this->registration(), [
            'guild_name' => ' ',
            'password' => str_repeat('é', 37),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['guild_name', 'password']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('guilds', 0);
    }

    public function test_registration_names_accept_letters_numbers_and_spaces(): void
    {
        $this->postJson('/api/v1/auth/register', array_replace($this->registration(), [
            'display_name' => 'Warden@',
            'guild_name' => 'Iron Watch!',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['display_name', 'guild_name']);

        $this->postJson('/api/v1/auth/register', array_replace($this->registration(), [
            'display_name' => 'Éowyn 2',
            'guild_name' => '銀の騎士 7',
        ]))->assertCreated()
            ->assertJsonPath('data.user.display_name', 'Éowyn 2')
            ->assertJsonPath('data.guild.name', '銀の騎士 7');
    }

    public function test_login_and_logout_control_access_to_the_session(): void
    {
        $user = User::factory()->create(['email' => 'warden@example.com', 'password' => 'test-password-123']);
        $user->guild()->create(['name' => 'Iron Watch']);

        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/login', ['email' => 'WARDEN@example.com', 'password' => 'test-password-123'])
            ->assertOk()->assertJsonPath('data.guild.name', 'Iron Watch');
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->getJson('/api/v1/guild')->assertUnauthorized();
    }

    private function registration(): array
    {
        return [
            'display_name' => ' Warden ',
            'email' => ' WARDEN@example.com ',
            'guild_name' => ' Iron Watch ',
            'password' => 'test-password-123',
            'password_confirmation' => 'test-password-123',
        ];
    }
}
