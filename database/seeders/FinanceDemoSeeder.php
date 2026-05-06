<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Database\Seeder;

class FinanceDemoSeeder extends Seeder
{
    public function run(): void
    {
        $cash = ChartOfAccount::query()->updateOrCreate(
            ['code' => '1000', 'dealer_id' => null],
            ['name' => 'Cash & Bank', 'type' => 'asset']
        );

        ChartOfAccount::query()->updateOrCreate(
            ['code' => '1200', 'dealer_id' => null],
            ['name' => 'Accounts Receivable', 'type' => 'asset']
        );

        $rev = ChartOfAccount::query()->updateOrCreate(
            ['code' => '4000', 'dealer_id' => null],
            ['name' => 'Subscription Revenue', 'type' => 'revenue']
        );

        ChartOfAccount::query()->updateOrCreate(
            ['code' => '5000', 'dealer_id' => null],
            ['name' => 'Operating Expenses', 'type' => 'expense']
        );

        $admin = User::query()->role('super_admin')->orderBy('id')->first();

        if ($admin && ! JournalEntry::query()->where('reference', 'SEED-OPENING')->exists()) {
            $entry = JournalEntry::query()->create([
                'dealer_id' => null,
                'reference' => 'SEED-OPENING',
                'entry_date' => now()->toDateString(),
                'memo' => 'Demo balanced opening entry',
                'created_by_user_id' => $admin->id,
            ]);

            JournalLine::query()->create([
                'journal_entry_id' => $entry->id,
                'chart_of_account_id' => $cash->id,
                'debit' => 50000,
                'credit' => 0,
                'description' => 'Opening cash',
            ]);

            JournalLine::query()->create([
                'journal_entry_id' => $entry->id,
                'chart_of_account_id' => $rev->id,
                'debit' => 0,
                'credit' => 50000,
                'description' => 'Opening revenue offset',
            ]);
        }

        Expense::query()->firstOrCreate(
            [
                'vendor' => 'Demo Cloud Hosting',
                'incurred_on' => now()->subDays(5)->toDateString(),
                'amount' => 12500,
                'dealer_id' => null,
            ],
            [
                'category' => 'technology',
                'notes' => 'Seeded demo expense row',
                'recorded_by_user_id' => $admin?->id,
            ]
        );
    }
}
