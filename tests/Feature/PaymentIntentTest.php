<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentIntentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_authenticated_user_can_create_cash_stub_intent(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('buyer');
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/intents', [
            'amount' => 100,
            'currency' => 'BDT',
            'method' => 'cash',
            'return_url' => 'https://example.test/done',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['payment_public_id', 'redirect_url', 'gateway_reference', 'method']);

        $this->assertDatabaseHas('payments', [
            'payer_user_id' => $user->id,
            'method' => 'cash',
            'status' => 'pending',
        ]);
    }

    public function test_sslcommerz_driver_calls_gateway_when_configured(): void
    {
        Config::set('payments.stub_fallback', false);
        Config::set('payments.sslcommerz.store_id', 'test_store');
        Config::set('payments.sslcommerz.store_password', 'secret');
        Config::set('payments.sslcommerz.sandbox', true);

        Http::fake([
            'sandbox.sslcommerz.com/*' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/session',
                'sessionkey' => 'sess_123',
            ], 200),
        ]);

        $user = User::factory()->create(['status' => 'active', 'phone' => '+8801711111111']);
        $user->assignRole('buyer');
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/intents', [
            'amount' => 500,
            'method' => 'sslcommerz',
            'return_url' => 'https://example.test/done',
        ]);

        $response->assertOk()->assertJsonPath('redirect_url', 'https://sandbox.sslcommerz.com/pay/session');
        Http::assertSent(fn (\Illuminate\Http\Client\Request $request): bool => str_contains($request->url(), 'sandbox.sslcommerz.com'));
    }
}
