<?php

namespace Tests\Feature;

use App\Mail\RegistrationOtpMail;
use App\Models\OtpVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegisterOtpFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_register_returns_requires_otp_without_token(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Buyer',
            'email' => 'newbuyer@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('requires_otp', true)
            ->assertJsonMissingPath('token')
            ->assertJsonPath('email_mask', 'ne••••••@example.com')
            ->assertJsonPath('registration_type', 'buyer');

        $this->assertDatabaseHas('users', [
            'email' => 'newbuyer@example.com',
            'status' => 'pending_otp',
            'registration_type' => 'buyer',
        ]);

        Mail::assertSent(RegistrationOtpMail::class, function (RegistrationOtpMail $mail): bool {
            return $mail->userName === 'New Buyer' && strlen($mail->code) === 6;
        });
    }

    public function test_register_verify_activates_account_and_returns_token(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Otp Buyer',
            'email' => 'otpbuyer@example.com',
            'password' => 'Password-456',
            'password_confirmation' => 'Password-456',
        ])->assertCreated();

        $plain = '554433';
        $email = 'otpbuyer@example.com';

        // Issuer already stored an OTP row; remove it so `latest()` cannot pick the random code row (tie-breaking ambiguity).
        OtpVerification::query()
            ->where('channel', 'email')
            ->where('destination', strtolower($email))
            ->where('purpose', 'register')
            ->delete();

        OtpVerification::query()->create([
            'channel' => 'email',
            'destination' => strtolower($email),
            'purpose' => 'register',
            'code_hash' => Hash::make($plain),
            'expires_at' => now()->addMinutes(10),
        ]);

        $verify = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ]);

        $verify->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user']);

        $user = User::query()->where('email', 'otpbuyer@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull(OtpVerification::query()->whereNotNull('consumed_at')->first());
    }

    public function test_email_password_login_blocked_until_otp_verified(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Pending User',
            'email' => 'pending@example.com',
            'password' => 'Password-789',
            'password_confirmation' => 'Password-789',
        ])->assertCreated();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'pending@example.com',
            'password' => 'Password-789',
        ]);

        $login->assertStatus(422)
            ->assertJsonPath('code', 'email_verification_required')
            ->assertJsonPath('registration_type', 'buyer');
    }
}
