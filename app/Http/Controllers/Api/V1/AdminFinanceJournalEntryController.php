<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminFinanceJournalEntryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = JournalEntry::query()->with(['createdBy:id,name', 'dealerBranch:id,name'])->latest('entry_date')->latest('id');

        FinanceHrTenant::scopeJournalEntries($query, $request->user());

        if ($request->filled('dealer_branch_id')) {
            $query->where('dealer_branch_id', (int) $request->query('dealer_branch_id'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('entry_date', '>=', $request->query('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('entry_date', '<=', $request->query('to_date'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 20)),
        ]);
    }

    public function show(JournalEntry $journalEntry): JsonResponse
    {
        return response()->json([
            'data' => $journalEntry->load([
                'createdBy:id,name,email',
                'lines.chartOfAccount:id,code,name,type',
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:255'],
            'entry_date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:5000'],
            'dealer_branch_id' => ['nullable', 'integer', 'exists:dealer_branches,id'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.chart_of_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
        ]);

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($data['lines'] as $line) {
            $totalDebit += round((float) $line['debit'], 2);
            $totalCredit += round((float) $line['credit'], 2);
        }

        if (abs($totalDebit - $totalCredit) > 0.009) {
            throw ValidationException::withMessages([
                'lines' => ['Total debits ('.$totalDebit.') must equal total credits ('.$totalCredit.').'],
            ]);
        }

        $user = $request->user();
        $accountIds = array_map(fn ($line) => (int) $line['chart_of_account_id'], $data['lines']);
        FinanceHrTenant::assertChartAccountsInTenant($user, $accountIds);

        $dealerId = FinanceHrTenant::dealerIdForWrites($user);

        FinanceHrTenant::assertDealerBranchForRow(
            isset($data['dealer_branch_id']) ? (int) $data['dealer_branch_id'] : null,
            $dealerId !== null ? (int) $dealerId : null
        );

        $entry = DB::transaction(function () use ($request, $data, $dealerId): JournalEntry {
            $entry = JournalEntry::query()->create([
                'reference' => $data['reference'] ?? null,
                'entry_date' => $data['entry_date'],
                'memo' => $data['memo'] ?? null,
                'created_by_user_id' => $request->user()?->id,
                'dealer_id' => $dealerId,
                'dealer_branch_id' => $data['dealer_branch_id'] ?? null,
            ]);

            foreach ($data['lines'] as $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'chart_of_account_id' => $line['chart_of_account_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'description' => $line['description'] ?? null,
                ]);
            }

            return $entry;
        });

        return response()->json([
            'message' => 'Journal entry posted.',
            'data' => $entry->fresh(['lines.chartOfAccount:id,code,name,type', 'createdBy:id,name']),
        ], 201);
    }

    public function destroy(JournalEntry $journalEntry): JsonResponse
    {
        DB::transaction(function () use ($journalEntry): void {
            $journalEntry->lines()->delete();
            $journalEntry->delete();
        });

        return response()->json(['message' => 'Journal entry deleted.']);
    }
}
