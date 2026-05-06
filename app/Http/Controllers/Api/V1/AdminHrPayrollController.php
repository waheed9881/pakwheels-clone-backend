<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminHrPayrollController extends Controller
{
    private function buildSimplePdf(string $title, array $lines): string
    {
        $escape = static fn (string $v): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $v);
        $content = "BT /F1 18 Tf 50 790 Td ({$escape($title)}) Tj ET\n";
        $y = 760;
        foreach ($lines as $line) {
            $content .= "BT /F1 12 Tf 50 {$y} Td ({$escape((string) $line)}) Tj ET\n";
            $y -= 20;
        }

        $objects = [];
        $objects[] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
        $objects[] = '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj';
        $objects[] = '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 5 0 R /Resources << /Font << /F1 4 0 R >> >> >> endobj';
        $objects[] = '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj';
        $objects[] = '5 0 obj << /Length '.strlen($content)." >> stream\n{$content}endstream endobj";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj."\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    public function indexRuns(Request $request): JsonResponse
    {
        $query = PayrollRun::query()->latest('pay_date');
        FinanceHrTenant::scopePayrollRuns($query, $request->user());

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 20)),
        ]);
    }

    public function storeRun(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'string', 'max:16'],
            'pay_date' => ['required', 'date'],
            'status' => ['sometimes', Rule::in(['draft', 'finalized', 'paid'])],
        ]);

        $run = PayrollRun::query()->create([
            'period' => $data['period'],
            'pay_date' => $data['pay_date'],
            'status' => $data['status'] ?? 'draft',
            'dealer_id' => FinanceHrTenant::dealerIdForWrites($request->user()),
        ]);

        return response()->json(['message' => 'Payroll run created.', 'data' => $run], 201);
    }

    public function updateRun(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        $data = $request->validate([
            'period' => ['sometimes', 'required', 'string', 'max:16'],
            'pay_date' => ['sometimes', 'required', 'date'],
            'status' => ['sometimes', Rule::in(['draft', 'finalized', 'paid'])],
        ]);

        $payrollRun->update($data);

        return response()->json(['message' => 'Payroll run updated.', 'data' => $payrollRun->fresh()]);
    }

    public function payslips(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        $query = Payslip::query()
            ->where('payroll_run_id', $payrollRun->id)
            ->with(['employee.user:id,name,email']);

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 50)),
        ]);
    }

    public function generatePayslips(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        if ($payrollRun->status !== 'draft') {
            return response()->json([
                'message' => 'Only draft payroll runs can generate payslips.',
            ], 422);
        }

        $defaultDeductions = (float) $request->input('default_deductions', 0);

        $created = 0;

        DB::transaction(function () use ($payrollRun, $defaultDeductions, $request, &$created): void {
            $empQuery = Employee::query();
            FinanceHrTenant::scopeEmployees($empQuery, $request->user());

            if ($payrollRun->dealer_id === null) {
                $empQuery->whereNull('dealer_id');
            } else {
                $empQuery->where('dealer_id', (int) $payrollRun->dealer_id);
            }

            $empQuery->where('is_active', true);

            $empQuery->chunkById(100, function ($employees) use ($payrollRun, $defaultDeductions, &$created): void {
                foreach ($employees as $employee) {
                    $gross = (float) ($employee->base_salary ?? 0);
                    $deductions = max(0, $defaultDeductions);
                    $net = max(0, $gross - $deductions);
                    $pdfPath = sprintf('payslips/run-%d/employee-%d.pdf', $payrollRun->id, $employee->id);
                    Storage::disk('public')->put($pdfPath, $this->buildSimplePdf(
                        "Payslip - {$payrollRun->period}",
                        [
                            "Employee ID: {$employee->id}",
                            "Pay date: {$payrollRun->pay_date}",
                            "Gross: {$gross}",
                            "Deductions: {$deductions}",
                            "Net: {$net}",
                        ]
                    ));

                    Payslip::query()->updateOrCreate(
                        [
                            'payroll_run_id' => $payrollRun->id,
                            'employee_id' => $employee->id,
                        ],
                        [
                            'gross' => $gross,
                            'deductions' => $deductions,
                            'net' => $net,
                            'pdf_path' => $pdfPath,
                        ]
                    );
                    $created++;
                }
            });
        });

        return response()->json([
            'message' => 'Payslips generated.',
            'data' => ['payroll_run_id' => $payrollRun->id, 'rows_touched' => $created],
        ]);
    }

    public function downloadPayslip(Request $request, PayrollRun $payrollRun, Payslip $payslip): Response
    {
        abort_unless($payslip->payroll_run_id === $payrollRun->id, 404);
        FinanceHrTenant::resolvePayrollRun($request->user(), $payrollRun->id);
        FinanceHrTenant::resolveEmployee($request->user(), $payslip->employee_id);

        if (! $payslip->pdf_path || ! Storage::disk('public')->exists($payslip->pdf_path)) {
            $gross = (float) $payslip->gross;
            $deductions = (float) $payslip->deductions;
            $net = (float) $payslip->net;
            $path = sprintf('payslips/run-%d/employee-%d.pdf', $payrollRun->id, $payslip->employee_id);
            Storage::disk('public')->put($path, $this->buildSimplePdf(
                "Payslip - {$payrollRun->period}",
                [
                    "Employee ID: {$payslip->employee_id}",
                    "Pay date: {$payrollRun->pay_date}",
                    "Gross: {$gross}",
                    "Deductions: {$deductions}",
                    "Net: {$net}",
                ]
            ));
            $payslip->update(['pdf_path' => $path]);
        }

        $filename = "payslip-{$payrollRun->period}-employee-{$payslip->employee_id}.pdf";
        $bytes = Storage::disk('public')->get((string) $payslip->pdf_path);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
