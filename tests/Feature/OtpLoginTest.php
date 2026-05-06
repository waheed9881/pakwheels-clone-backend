<?php

namespace Tests\Feature;

use App\Models\OtpVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_login_with_valid_otp(): void
    {
        $user = User::factory()->create([
            'phone' => '+8801711222333',
            'status' => 'active',
        ]);
        $user->assignRole('buyer');

        OtpVerification::query()->create([
            'channel' => 'sms',
            'destination' => '+8801711222333',
            'purpose' => 'login',
            'code_hash' => Hash::make('445566'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '+8801711222333',
            'otp' => '445566',
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'user']);

        $this->assertNotNull(OtpVerification::query()->whereNotNull('consumed_at')->first());
    }
}
