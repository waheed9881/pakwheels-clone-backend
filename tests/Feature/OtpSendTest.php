<?php

namespace Tests\Feature;

use App\Mail\RegistrationOtpMail;
use App\Models\OtpVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OtpSendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_otp_send_creates_verification_for_active_user(): void
    {
        $user = User::factory()->create([
            'phone' => '+8801888888888',
            'status' => 'active',
        ]);
        $user->assignRole('buyer');

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'sms',
            'phone' => '+8801888888888',
            'purpose' => 'login',
        ]);

        $response->assertOk()->assertJsonPath('message', 'OTP sent. Enter the code to sign in.');
        $this->assertSame(1, OtpVerification::query()->where('destination', '+8801888888888')->count());
    }

    public function test_otp_send_unknown_phone_returns_422(): void
    {
        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'sms',
            'phone' => '+8801777777777',
            'purpose' => 'login',
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, OtpVerification::query()->count());
    }

    public function test_otp_send_sms_register_purpose_returns_422(): void
    {
        $user = User::factory()->create([
            'phone' => '+8801555555555',
            'status' => 'pending_otp',
        ]);
        $user->assignRole('buyer');

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'sms',
            'phone' => '+8801555555555',
            'purpose' => 'register',
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, OtpVerification::query()->count());
    }

    public function test_otp_send_email_register_for_pending_user_succeeds(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'pending-reg@example.com',
            'status' => 'pending_otp',
        ]);
        $user->assignRole('buyer');

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'email',
            'email' => 'pending-reg@example.com',
            'purpose' => 'register',
        ]);

        $response->assertOk()->assertJsonPath('message', 'OTP sent. Check your email to complete registration.');
        Mail::assertSent(RegistrationOtpMail::class);
    }

    public function test_otp_send_email_register_rejects_active_user(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'active@example.com',
            'status' => 'active',
        ]);
        $user->assignRole('buyer');

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'email',
            'email' => 'active@example.com',
            'purpose' => 'register',
        ]);

        $response->assertStatus(422);
        Mail::assertNothingSent();
    }

    public function test_otp_send_inactive_user_returns_403(): void
    {
        $user = User::factory()->create([
            'phone' => '+8801666666666',
            'status' => 'suspended',
        ]);
        $user->assignRole('buyer');

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'sms',
            'phone' => '+8801666666666',
            'purpose' => 'login',
        ]);

        $response->assertForbidden();
        $this->assertSame(0, OtpVerification::query()->count());
    }

    public function test_otp_send_returns_503_when_webhook_fails_and_does_not_persist_otp(): void
    {
        Config::set('sms.driver', 'webhook');
        Config::set('sms.webhook.url', 'https://fake.example/hook');
        Config::set('sms.webhook.timeout', 5);
        Config::set('sms.webhook.bearer_token', null);

        Http::fake([
            'https://fake.example/hook' => Http::response(['error' => 'down'], 502),
        ]);

        $user = User::factory()->create([
            'phone' => '+8801999999999',
            'status' => 'active',
        ]);
        $user->assignRole('buyer');

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'channel' => 'sms',
            'phone' => '+8801999999999',
            'purpose' => 'login',
        ]);

        $response->assertStatus(503)->assertJsonPath('message', 'Could not send OTP. Try again later.');
        $this->assertSame(0, OtpVerification::query()->count());
    }
}
