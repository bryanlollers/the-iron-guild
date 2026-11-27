<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_requests_have_the_same_response_and_email_uses_the_configured_host(): void
    {
        $this->withoutVite();
        config(['app.url' => 'https://guild.example']);
        Notification::fake();
        $user = User::factory()->create(['email' => 'warden@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.com'])->assertNoContent();
        Notification::assertNothingSent();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'WARDEN@example.com'])->assertNoContent();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertNoContent();

        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $url = $notification->toMail($user)->actionUrl;
        $this->assertSame('guild.example', parse_url($url, PHP_URL_HOST));
        $this->get('/forgot-password')->assertOk();
        $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_valid_reset_changes_password_and_consumes_the_token(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $oldHash = $user->password;
        $payload = $this->resetPayload($user);

        $this->postJson('/api/v1/auth/reset-password', $payload)->assertNoContent();
        $this->assertGuest();
        $user->refresh();
        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertNotSame($oldHash, $user->password);
        $this->assertNotSame('old-remember-token', $user->getRememberToken());
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_reset_rejects_invalid_or_expired_tokens_and_invalid_passwords(): void
    {
        $user = User::factory()->create();
        $payload = $this->resetPayload($user);

        $this->postJson('/api/v1/auth/reset-password', [...$payload, 'token' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->postJson('/api/v1/auth/reset-password', [...$payload, 'password_confirmation' => 'different'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/reset-password', [...$payload, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertSame($user->password, $user->fresh()->password);
    }

    private function resetPayload(User $user): array
    {
        return [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'new-test-password-123',
            'password_confirmation' => 'new-test-password-123',
        ];
    }
}
