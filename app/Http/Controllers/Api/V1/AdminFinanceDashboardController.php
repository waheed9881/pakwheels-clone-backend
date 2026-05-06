<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\FinanceRecord;
use App\Models\JournalLine;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminFinanceDashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $from = (string) $request->query('from_date', now()->startOfYear()->toDateString());
        $to = (string) $request->query('to_date', now()->toDateString());

        $records = FinanceRecord::query()->whereDate('recorded_on', '>=', $from)->whereDate('recorded_on', '<=', $to);
        FinanceHrTenant::scopeFinanceRecords($records, $request->user());

        $expenses = Expense::query()->whereDate('incurred_on', '>=', $from)->whereDate('incurred_on', '<=', $to);
        FinanceHrTenant::scopeExpenses($expenses, $request->user());

        $journal = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.chart_of_account_id')
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->where('chart_of_accounts.type', 'revenue');

        FinanceHrTenant::scopeJournalEntries($journal, $request->user());

        $totalRevenue = (float) $journal->sum(DB::raw('journal_lines.credit - journal_lines.debit'));
        $totalExpenses = (float) $expenses->sum('amount');
        $mrr = $this->calcMrr($request->user());
        $arr = $mrr * 12;

        $typed = (clone $records)
            ->select('record_type', DB::raw('SUM(amount) as total_amount'))
            ->groupBy('record_type')
            ->pluck('total_amount', 'record_type');

        $budget = (float) ($typed['budget'] ?? 0);
        $commission = (float) ($typed['commission'] ?? 0);
        $adRevenue = (float) ($typed['ad_revenue'] ?? 0);
        $refund = (float) ($typed['refund'] ?? 0);
        $tax = (float) ($typed['tax'] ?? 0);
        $accountsPayable = (float) ($typed['accounts_payable'] ?? 0);
        $accountsReceivable = (float) ($typed['accounts_receivable'] ?? 0);

        $pnl = [
            'revenue' => round($totalRevenue + $adRevenue + (float) ($typed['subscription_billing'] ?? 0), 2),
            'expenses' => round($totalExpenses + $commission + $refund + $tax, 2),
        ];
        $pnl['net_profit'] = round($pnl['revenue'] - $pnl['expenses'], 2);

        return response()->json([
            'data' => [
                'from_date' => $from,
                'to_date' => $to,
                'revenue_dashboard' => [
                    'total_revenue' => round($totalRevenue, 2),
                    'ad_revenue' => round($adRevenue, 2),
                    'commission' => round($commission, 2),
                    'refunds' => round($refund, 2),
                ],
                'subscription_metrics' => [
                    'mrr' => round($mrr, 2),
                    'arr' => round($arr, 2),
                ],
                'operations' => [
                    'subscription_billing' => round((float) ($typed['subscription_billing'] ?? 0), 2),
                    'invoices' => round((float) ($typed['invoice'] ?? 0), 2),
                    'accounts_payable' => round($accountsPayable, 2),
                    'accounts_receivable' => round($accountsReceivable, 2),
                    'bank_reconciliation' => round((float) ($typed['bank_reconciliation'] ?? 0), 2),
                    'tax_management' => round($tax, 2),
                    'budget_management' => round($budget, 2),
                ],
                'reports' => [
                    'pnl' => $pnl,
                    'cash_flow' => [
                        'cash_in' => round($pnl['revenue'] + $accountsReceivable, 2),
                        'cash_out' => round($pnl['expenses'] + $accountsPayable, 2),
                        'net_cash_flow' => round(($pnl['revenue'] + $accountsReceivable) - ($pnl['expenses'] + $accountsPayable), 2),
                    ],
                ],
                'feature_coverage' => [
                    'revenue_dashboard',
                    'mrr_arr_tracking',
                    'subscription_billing',
                    'invoice_management',
                    'commission_tracking',
                    'ad_revenue_tracking',
                    'expense_management',
                    'refund_management',
                    'bank_reconciliation',
                    'tax_management',
                    'budget_management',
                    'accounts_payable',
                    'accounts_receivable',
                    'financial_reports',
                    'pnl_reports',
                    'cash_flow_reports',
                    'chart_of_accounts',
                    'journal_entries',
                    'general_ledger',
                ],
            ],
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $from = (string) $request->query('from_date', now()->startOfYear()->toDateString());
        $to = (string) $request->query('to_date', now()->toDateString());

        $records = FinanceRecord::query()
            ->whereDate('recorded_on', '>=', $from)
            ->whereDate('recorded_on', '<=', $to);
        FinanceHrTenant::scopeFinanceRecords($records, $request->user());

        $byType = (clone $records)
            ->select('record_type', DB::raw('COUNT(*) as rows'), DB::raw('SUM(amount) as total_amount'))
            ->groupBy('record_type')
            ->orderBy('record_type')
            ->get();

        $monthly = (clone $records)
            ->select(
                DB::raw("DATE_FORMAT(recorded_on, '%Y-%m') as ym"),
                DB::raw('SUM(CASE WHEN record_type IN ("subscription_billing", "invoice", "ad_revenue", "accounts_receivable") THEN amount ELSE 0 END) as inflow'),
                DB::raw('SUM(CASE WHEN record_type IN ("refund", "commission", "tax", "accounts_payable", "budget") THEN amount ELSE 0 END) as outflow')
            )
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->map(function ($row): array {
                $in = (float) $row->inflow;
                $out = (float) $row->outflow;

                return [
                    'month' => (string) $row->ym,
                    'inflow' => round($in, 2),
                    'outflow' => round($out, 2),
                    'net' => round($in - $out, 2),
                ];
            });

        return response()->json([
            'data' => [
                'from_date' => $from,
                'to_date' => $to,
                'by_type' => $byType,
                'monthly_trend' => $monthly,
            ],
        ]);
    }

    public function reportsCsv(Request $request): StreamedResponse
    {
        $from = (string) $request->query('from_date', now()->startOfYear()->toDateString());
        $to = (string) $request->query('to_date', now()->toDateString());

        $records = FinanceRecord::query()
            ->whereDate('recorded_on', '>=', $from)
            ->whereDate('recorded_on', '<=', $to);
        FinanceHrTenant::scopeFinanceRecords($records, $request->user());

        $rows = (clone $records)
            ->select('record_type', DB::raw('COUNT(*) as rows'), DB::raw('SUM(amount) as total_amount'))
            ->groupBy('record_type')
            ->orderBy('record_type')
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['record_type', 'rows', 'total_amount']);
            foreach ($rows as $row) {
                fputcsv($out, [(string) $row->record_type, (string) $row->rows, (string) $row->total_amount]);
            }
            fclose($out);
        }, 'financial-reports.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function generalLedger(Request $request): JsonResponse
    {
        $from = (string) $request->query('from_date', now()->startOfYear()->toDateString());
        $to = (string) $request->query('to_date', now()->toDateString());

        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.chart_of_account_id')
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->select(
                'chart_of_accounts.id as chart_of_account_id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.type',
                DB::raw('SUM(journal_lines.debit) as total_debit'),
                DB::raw('SUM(journal_lines.credit) as total_credit'),
                DB::raw('SUM(journal_lines.debit - journal_lines.credit) as balance')
            )
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.type')
            ->orderBy('chart_of_accounts.code');

        FinanceHrTenant::scopeJournalEntries($lines, $request->user());

        return response()->json([
            'data' => [
                'from_date' => $from,
                'to_date' => $to,
                'rows' => $lines->get(),
            ],
        ]);
    }

    public function generalLedgerCsv(Request $request): StreamedResponse
    {
        $from = (string) $request->query('from_date', now()->startOfYear()->toDateString());
        $to = (string) $request->query('to_date', now()->toDateString());

        $query = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.chart_of_account_id')
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->select(
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.type',
                DB::raw('SUM(journal_lines.debit) as total_debit'),
                DB::raw('SUM(journal_lines.credit) as total_credit'),
                DB::raw('SUM(journal_lines.debit - journal_lines.credit) as balance')
            )
            ->groupBy('chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.type')
            ->orderBy('chart_of_accounts.code');

        FinanceHrTenant::scopeJournalEntries($query, $request->user());
        $rows = $query->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['code', 'name', 'type', 'total_debit', 'total_credit', 'balance']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    (string) $row->code,
                    (string) $row->name,
                    (string) $row->type,
                    (string) $row->total_debit,
                    (string) $row->total_credit,
                    (string) $row->balance,
                ]);
            }
            fclose($out);
        }, 'general-ledger.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function reconciliationAutoMatch(Request $request): JsonResponse
    {
        $daysTolerance = (int) $request->query('days_tolerance', 7);
        $from = (string) $request->query('from_date', now()->subMonths(3)->toDateString());
        $to = (string) $request->query('to_date', now()->toDateString());

        $bankRowsQuery = FinanceRecord::query()
            ->where('record_type', 'bank_reconciliation')
            ->whereDate('recorded_on', '>=', $from)
            ->whereDate('recorded_on', '<=', $to)
            ->orderBy('recorded_on');
        FinanceHrTenant::scopeFinanceRecords($bankRowsQuery, $request->user());
        $bankRows = $bankRowsQuery->get();

        $openItemsQuery = FinanceRecord::query()
            ->whereIn('record_type', ['accounts_receivable', 'accounts_payable'])
            ->whereDate('recorded_on', '>=', $from)
            ->whereDate('recorded_on', '<=', $to)
            ->orderBy('recorded_on');
        FinanceHrTenant::scopeFinanceRecords($openItemsQuery, $request->user());
        $openItems = $openItemsQuery->get();

        $matches = [];
        foreach ($bankRows as $bank) {
            $candidates = $openItems->filter(function (FinanceRecord $item) use ($bank, $daysTolerance): bool {
                $amountClose = abs((float) $item->amount - (float) $bank->amount) <= 0.01;
                $dateGap = abs($item->recorded_on->diffInDays($bank->recorded_on));

                return $amountClose && $dateGap <= $daysTolerance;
            })->values()->take(3);

            if ($candidates->isEmpty()) {
                continue;
            }

            $matches[] = [
                'bank_record' => [
                    'id' => $bank->id,
                    'title' => $bank->title,
                    'amount' => $bank->amount,
                    'recorded_on' => $bank->recorded_on?->toDateString(),
                ],
                'candidates' => $candidates->map(fn (FinanceRecord $item): array => [
                    'id' => $item->id,
                    'record_type' => $item->record_type,
                    'title' => $item->title,
                    'amount' => $item->amount,
                    'recorded_on' => $item->recorded_on?->toDateString(),
                    'status' => $item->status,
                ]),
            ];
        }

        return response()->json([
            'data' => [
                'from_date' => $from,
                'to_date' => $to,
                'days_tolerance' => $daysTolerance,
                'match_count' => count($matches),
                'matches' => $matches,
            ],
        ]);
    }

    public function reconciliationApplyMatch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bank_record_id' => ['required', 'integer'],
            'matched_record_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $bank = FinanceHrTenant::resolveFinanceRecord($user, (int) $data['bank_record_id']);
        $matched = FinanceHrTenant::resolveFinanceRecord($user, (int) $data['matched_record_id']);

        if ($bank->record_type !== 'bank_reconciliation') {
            return response()->json(['message' => 'Selected bank record is invalid.'], 422);
        }
        if (! in_array($matched->record_type, ['accounts_receivable', 'accounts_payable'], true)) {
            return response()->json(['message' => 'Matched record must be an AP/AR item.'], 422);
        }
        if (abs((float) $bank->amount - (float) $matched->amount) > 0.01) {
            return response()->json(['message' => 'Amounts do not match for reconciliation.'], 422);
        }

        $userId = $request->user()?->id;
        $appliedAt = now();

        DB::transaction(function () use ($bank, $matched, $userId, $appliedAt): void {
            $bankMeta = is_array($bank->meta) ? $bank->meta : [];
            $matchedMeta = is_array($matched->meta) ? $matched->meta : [];

            $bankMeta['reconciled_with_id'] = $matched->id;
            $bankMeta['reconciled_at'] = $appliedAt->toIso8601String();
            $matchedMeta['reconciled_with_id'] = $bank->id;
            $matchedMeta['reconciled_at'] = $appliedAt->toIso8601String();

            $bank->update([
                'status' => 'reconciled',
                'meta' => $bankMeta,
            ]);
            $matched->update([
                'status' => 'reconciled',
                'meta' => $matchedMeta,
            ]);

            DB::table('finance_reconciliation_logs')->insert([
                'dealer_id' => $bank->dealer_id,
                'bank_record_id' => $bank->id,
                'matched_record_id' => $matched->id,
                'applied_by_user_id' => $userId,
                'status' => 'reconciled',
                'applied_at' => $appliedAt,
                'meta' => json_encode([
                    'bank_amount' => (string) $bank->amount,
                    'matched_amount' => (string) $matched->amount,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $appliedAt,
                'updated_at' => $appliedAt,
            ]);
        });

        return response()->json([
            'message' => 'Reconciliation match applied.',
            'data' => [
                'bank_record_id' => $bank->id,
                'matched_record_id' => $matched->id,
                'status' => 'reconciled',
            ],
        ]);
    }

    public function reconciliationHistory(Request $request): JsonResponse
    {
        $query = $this->reconciliationHistoryBaseQuery($request->user());

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 20)),
        ]);
    }

    public function reconciliationUndoMatch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reconciliation_log_id' => ['required', 'integer'],
        ]);

        $log = $this->reconciliationHistoryBaseQuery($request->user())
            ->where('l.id', (int) $data['reconciliation_log_id'])
            ->first();

        if ($log === null) {
            return response()->json(['message' => 'Reconciliation log not found.'], 404);
        }

        if ((string) $log->status !== 'reconciled') {
            return response()->json(['message' => 'Only reconciled entries can be undone.'], 422);
        }

        $bank = FinanceRecord::query()->find($log->bank_record_id);
        $matched = FinanceRecord::query()->find($log->matched_record_id);
        if ($bank === null || $matched === null) {
            return response()->json(['message' => 'One or more reconciliation records no longer exist.'], 422);
        }

        $userId = $request->user()?->id;
        $appliedAt = now();

        DB::transaction(function () use ($bank, $matched, $log, $userId, $appliedAt): void {
            $bankMeta = is_array($bank->meta) ? $bank->meta : [];
            $matchedMeta = is_array($matched->meta) ? $matched->meta : [];

            unset($bankMeta['reconciled_with_id'], $bankMeta['reconciled_at']);
            unset($matchedMeta['reconciled_with_id'], $matchedMeta['reconciled_at']);

            $bank->update([
                'status' => 'open',
                'meta' => $bankMeta,
            ]);
            $matched->update([
                'status' => 'open',
                'meta' => $matchedMeta,
            ]);

            DB::table('finance_reconciliation_logs')
                ->where('id', $log->id)
                ->update([
                    'status' => 'reversed',
                    'updated_at' => $appliedAt,
                ]);

            DB::table('finance_reconciliation_logs')->insert([
                'dealer_id' => $log->dealer_id,
                'bank_record_id' => $log->bank_record_id,
                'matched_record_id' => $log->matched_record_id,
                'applied_by_user_id' => $userId,
                'status' => 'undo_reconciled',
                'applied_at' => $appliedAt,
                'meta' => json_encode(['reversed_log_id' => $log->id], JSON_THROW_ON_ERROR),
                'created_at' => $appliedAt,
                'updated_at' => $appliedAt,
            ]);
        });

        return response()->json([
            'message' => 'Reconciliation undone successfully.',
            'data' => [
                'reconciliation_log_id' => (int) $log->id,
                'status' => 'reversed',
            ],
        ]);
    }

    private function reconciliationHistoryBaseQuery($user)
    {
        $query = DB::table('finance_reconciliation_logs as l')
            ->leftJoin('users as u', 'u.id', '=', 'l.applied_by_user_id')
            ->leftJoin('finance_records as b', 'b.id', '=', 'l.bank_record_id')
            ->leftJoin('finance_records as m', 'm.id', '=', 'l.matched_record_id')
            ->select([
                'l.id',
                'l.dealer_id',
                'l.bank_record_id',
                'l.matched_record_id',
                'l.status',
                'l.applied_at',
                'u.name as applied_by_name',
                'b.title as bank_record_title',
                'b.amount as bank_record_amount',
                'm.title as matched_record_title',
                'm.amount as matched_record_amount',
                'm.record_type as matched_record_type',
            ])
            ->latest('l.applied_at');

        $dealerId = FinanceHrTenant::dealerIdForWrites($user);
        if ($dealerId !== null) {
            $query->where('l.dealer_id', $dealerId);
        } elseif (! $user?->hasRole(['super_admin', 'admin'])) {
            $query->whereNull('l.dealer_id');
        }

        return $query;
    }

    private function calcMrr($user): float
    {
        $currentMonthStart = now()->startOfMonth()->toDateString();
        $currentMonthEnd = now()->endOfMonth()->toDateString();

        $base = FinanceRecord::query()
            ->where('record_type', 'subscription_billing')
            ->whereDate('recorded_on', '>=', $currentMonthStart)
            ->whereDate('recorded_on', '<=', $currentMonthEnd);
        FinanceHrTenant::scopeFinanceRecords($base, $user);

        return (float) (clone $base)->sum('amount');
    }
}
