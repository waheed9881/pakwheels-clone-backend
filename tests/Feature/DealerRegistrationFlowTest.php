<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\OtpVerification;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DealerRegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);
    }

    public function test_dealer_verify_then_select_plan_activates_account(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Dealer Owner',
            'email' => 'dealer-reg@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'registration_type' => 'dealer',
            'business_name' => 'Premium Motors Test',
        ])->assertCreated();

        $plain = '998877';
        $email = 'dealer-reg@example.com';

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
            ->assertJsonPath('requires_plan_selection', true)
            ->assertJsonStructure(['token']);

        $user = User::query()->where('email', 'dealer-reg@example.com')->firstOrFail();
        $this->assertSame('pending_plan', $user->status);

        $plan = SubscriptionPlan::query()->where('slug', 'starter')->first();
        $this->assertNotNull($plan);

        Sanctum::actingAs($user);

        $done = $this->postJson('/api/v1/auth/registration/dealer/select-plan', [
            'plan_id' => $plan->id,
        ]);

        $done->assertOk();
        $user->refresh();
        $this->assertSame('active', $user->status);
        $this->assertTrue(Dealer::query()->where('owner_user_id', $user->id)->exists());
        $this->assertTrue(Subscription::query()->where('subscriber_type', 'dealer')->exists());
    }

    public function test_dealer_login_before_plan_shows_subscription_required(): void
    {
        $user = User::factory()->create([
            'email' => 'half@example.com',
            'password' => 'password',
            'status' => 'pending_plan',
            'registration_type' => 'dealer',
            'email_verified_at' => now(),
        ]);
        $user->syncRoles(['dealer']);

        $res = $this->postJson('/api/v1/auth/login', [
            'email' => 'half@example.com',
            'password' => 'password',
        ]);

        $res->assertOk()
            ->assertJsonPath('requires_plan_selection', true)
            ->assertJsonStructure(['token', 'user']);
    }
}
