<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_always_returns_generic_ok_message(): void
    {
        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'nobody-has-this@example.com',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'If an account exists for that email, we have sent password reset instructions.');
    }

    public function test_reset_password_with_valid_token_succeeds(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-me@example.com',
        ]);

        $plainToken = 'plain-reset-token-unit-test';

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($plainToken), 'created_at' => now()],
        );

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'reset-me@example.com',
            'token' => $plainToken,
            'password' => 'New-password-456',
            'password_confirmation' => 'New-password-456',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Your password has been reset. You can sign in now.');

        $user->refresh();
        $this->assertTrue(Hash::check('New-password-456', $user->password));
    }
}
