<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinanceRecord;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminFinanceRecordController extends Controller
{
    private const TYPES = [
        'subscription_billing',
        'invoice',
        'commission',
        'ad_revenue',
        'refund',
        'bank_reconciliation',
        'tax',
        'budget',
        'accounts_payable',
        'accounts_receivable',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = FinanceRecord::query()->with('dealerBranch:id,name')->latest('recorded_on')->latest('id');
        FinanceHrTenant::scopeFinanceRecords($query, $request->user());

        if ($request->filled('record_type')) {
            $query->where('record_type', (string) $request->query('record_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('from_date')) {
            $query->whereDate('recorded_on', '>=', (string) $request->query('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('recorded_on', '<=', (string) $request->query('to_date'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 25)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedData($request);
        $dealerId = FinanceHrTenant::dealerIdForWrites($request->user());
        FinanceHrTenant::assertDealerBranchForRow(
            isset($data['dealer_branch_id']) ? (int) $data['dealer_branch_id'] : null,
            $dealerId !== null ? (int) $dealerId : null
        );

        $record = FinanceRecord::query()->create([
            ...$data,
            'dealer_id' => $dealerId,
        ]);

        return response()->json([
            'message' => 'Finance record created.',
            'data' => $record->fresh('dealerBranch:id,name'),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $record = FinanceHrTenant::resolveFinanceRecord($request->user(), $id);
        $data = $this->validatedData($request, true);

        $nextBranchId = array_key_exists('dealer_branch_id', $data) ? $data['dealer_branch_id'] : $record->dealer_branch_id;
        FinanceHrTenant::assertDealerBranchForRow(
            $nextBranchId !== null ? (int) $nextBranchId : null,
            $record->dealer_id !== null ? (int) $record->dealer_id : null
        );

        $record->update($data);

        return response()->json([
            'message' => 'Finance record updated.',
            'data' => $record->fresh('dealerBranch:id,name'),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $record = FinanceHrTenant::resolveFinanceRecord($request->user(), $id);
        $record->delete();

        return response()->json(['message' => 'Finance record deleted.']);
    }

    public function invoicePreview(Request $request, int $id): Response
    {
        $record = FinanceHrTenant::resolveFinanceRecord($request->user(), $id);
        if ($record->record_type !== 'invoice') {
            abort(422, 'Invoice preview is only available for invoice records.');
        }

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Invoice #'.$record->id.'</title>'
            .'<style>body{font-family:Arial,sans-serif;padding:24px;color:#111}h1{margin:0 0 10px}table{border-collapse:collapse;width:100%;margin-top:16px}td,th{border:1px solid #ddd;padding:8px;text-align:left}.right{text-align:right}.muted{color:#666}</style>'
            .'</head><body>'
            .'<h1>Invoice</h1>'
            .'<div class="muted">Reference: '.e($record->reference ?? 'N/A').' | Date: '.e($record->recorded_on?->toDateString() ?? '').'</div>'
            .'<h3 style="margin-top:18px">'.e($record->title).'</h3>'
            .'<div>Counterparty: '.e($record->counterparty ?? 'N/A').'</div>'
            .'<table><thead><tr><th>Description</th><th class="right">Amount</th><th class="right">Tax</th><th class="right">Total</th></tr></thead><tbody>'
            .'<tr><td>'.e($record->notes ?: $record->title).'</td><td class="right">'.number_format((float) $record->amount, 2).'</td><td class="right">'.number_format((float) $record->tax_amount, 2).'</td><td class="right">'.number_format((float) $record->amount + (float) $record->tax_amount, 2).'</td></tr>'
            .'</tbody></table>'
            .'<p style="margin-top:24px" class="muted">Status: '.e($record->status ?? 'draft').'</p>'
            .'</body></html>';

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'record_type' => [$required, Rule::in(self::TYPES)],
            'title' => [$required, 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:255'],
            'counterparty' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:32'],
            'amount' => [$required, 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'recorded_on' => [$required, 'date'],
            'due_on' => ['nullable', 'date'],
            'dealer_branch_id' => ['nullable', 'integer', 'exists:dealer_branches,id'],
            'meta' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
