<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminFinanceExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Expense::query()->with(['recordedBy:id,name', 'dealerBranch:id,name'])->latest('incurred_on')->latest('id');

        FinanceHrTenant::scopeExpenses($query, $request->user());

        if ($request->filled('dealer_branch_id')) {
            $query->where('dealer_branch_id', (int) $request->query('dealer_branch_id'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('incurred_on', '>=', $request->query('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('incurred_on', '<=', $request->query('to_date'));
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 25)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vendor' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'category' => ['nullable', 'string', 'max:64'],
            'incurred_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'dealer_branch_id' => ['nullable', 'integer', 'exists:dealer_branches,id'],
        ]);

        $dealerId = FinanceHrTenant::dealerIdForWrites($request->user());

        FinanceHrTenant::assertDealerBranchForRow(
            isset($data['dealer_branch_id']) ? (int) $data['dealer_branch_id'] : null,
            $dealerId !== null ? (int) $dealerId : null
        );

        $expense = Expense::query()->create([
            ...$data,
            'recorded_by_user_id' => $request->user()?->id,
            'dealer_id' => $dealerId,
        ]);

        return response()->json([
            'message' => 'Expense recorded.',
            'data' => $expense->fresh('recordedBy:id,name'),
        ], 201);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        $data = $request->validate([
            'vendor' => ['nullable', 'string', 'max:255'],
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'category' => ['nullable', 'string', 'max:64'],
            'incurred_on' => ['sometimes', 'required', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'dealer_branch_id' => ['nullable', 'integer', 'exists:dealer_branches,id'],
        ]);

        $nextBranchId = array_key_exists('dealer_branch_id', $data)
            ? $data['dealer_branch_id']
            : $expense->dealer_branch_id;

        FinanceHrTenant::assertDealerBranchForRow(
            $nextBranchId !== null ? (int) $nextBranchId : null,
            $expense->dealer_id !== null ? (int) $expense->dealer_id : null
        );

        $expense->update($data);

        return response()->json([
            'message' => 'Expense updated.',
            'data' => $expense->fresh('recordedBy:id,name'),
        ]);
    }

    public function destroy(Expense $expense): JsonResponse
    {
        $expense->delete();

        return response()->json(['message' => 'Expense deleted.']);
    }
}
