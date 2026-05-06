<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Dealer;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinanceModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_finance_officer_can_list_chart_of_accounts(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('finance_officer');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/finance/chart-of-accounts')->assertOk();
    }

    public function test_buyer_cannot_access_finance_api(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('buyer');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/finance/chart-of-accounts')->assertForbidden();
    }

    public function test_dealer_can_list_chart_of_accounts(): void
    {
        $dealerUser = User::factory()->create(['status' => 'active']);
        $dealerUser->assignRole('dealer');

        $dealerProfile = Dealer::query()->create([
            'owner_user_id' => $dealerUser->id,
            'slug' => 'finance-test-dealer',
            'business_name' => 'Finance Test Dealer',
        ]);

        ChartOfAccount::query()->create([
            'dealer_id' => $dealerProfile->id,
            'code' => 'D100',
            'name' => 'Dealer petty cash',
            'type' => 'asset',
        ]);

        Sanctum::actingAs($dealerUser);

        $this->getJson('/api/v1/admin/finance/chart-of-accounts')
            ->assertOk()
            ->assertJsonPath('data.data.0.code', 'D100');
    }

    public function test_journal_entry_must_balance(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('account_manager');

        $a = ChartOfAccount::query()->create(['code' => 'Z1', 'name' => 'A', 'type' => 'asset', 'dealer_id' => null]);
        $b = ChartOfAccount::query()->create(['code' => 'Z2', 'name' => 'B', 'type' => 'asset', 'dealer_id' => null]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/admin/finance/journal-entries', [
            'entry_date' => '2026-05-01',
            'lines' => [
                ['chart_of_account_id' => $a->id, 'debit' => 100, 'credit' => 0],
                ['chart_of_account_id' => $b->id, 'debit' => 0, 'credit' => 50],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);
    }
}
