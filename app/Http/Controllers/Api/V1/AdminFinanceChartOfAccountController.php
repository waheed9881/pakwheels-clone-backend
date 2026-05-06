<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Support\FinanceHrTenant;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminFinanceChartOfAccountController extends Controller
{
    private const ACCOUNT_TYPES = ['asset', 'liability', 'equity', 'revenue', 'expense'];

    public function index(Request $request): JsonResponse
    {
        $query = ChartOfAccount::query()->orderBy('code');
        FinanceHrTenant::scopeChartAccounts($query, $request->user());

        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 50)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $did = FinanceHrTenant::dealerIdForWrites($request->user());

        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('chart_of_accounts', 'code')->where(
                    fn ($q) => $did === null ? $q->whereNull('dealer_id') : $q->where('dealer_id', $did)
                ),
            ],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(self::ACCOUNT_TYPES)],
        ]);

        $account = ChartOfAccount::query()->create([
            ...$data,
            'dealer_id' => $did,
        ]);

        return response()->json(['message' => 'Account created.', 'data' => $account], 201);
    }

    public function update(Request $request, ChartOfAccount $chartOfAccount): JsonResponse
    {
        $did = FinanceHrTenant::dealerIdForWrites($request->user());

        $data = $request->validate([
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:64',
                Rule::unique('chart_of_accounts', 'code')
                    ->ignore($chartOfAccount->id)
                    ->where(fn ($q) => $did === null ? $q->whereNull('dealer_id') : $q->where('dealer_id', $did)),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(self::ACCOUNT_TYPES)],
        ]);

        $chartOfAccount->update($data);

        return response()->json(['message' => 'Account updated.', 'data' => $chartOfAccount->fresh()]);
    }

    public function destroy(ChartOfAccount $chartOfAccount): JsonResponse
    {
        try {
            $chartOfAccount->delete();
        } catch (QueryException) {
            return response()->json([
                'message' => 'Cannot delete account that is referenced by journal lines.',
            ], 422);
        }

        return response()->json(['message' => 'Account deleted.']);
    }
}
