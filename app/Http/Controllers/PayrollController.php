<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPayment;
use App\Models\PayrollSetting;
use App\Models\SalaryStructure;
use App\Services\PayrollCalculationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class PayrollController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll,view', only: ['index', 'salaryStructures', 'history', 'show', 'payslip', 'payslipPdf', 'payments', 'settings']),
            new Middleware('permission:payroll,create', only: ['generate', 'preview', 'storeGenerated', 'storeStructure']),
            new Middleware('permission:payroll,edit', only: ['approve', 'finalize', 'markPaid', 'settingsStore']),
        ];
    }

    public function index(Request $request)
    {
        $hotelId = auth()->user()->hotel_id;
        $month = $request->input('month', now()->format('Y-m'));
        $year = substr($month, 0, 4);
        $base = Payroll::where('hotel_id', $hotelId);

        $summary = [
            'employees' => Employee::where('hotel_id', $hotelId)->count(),
            'monthly' => (clone $base)->where('month', $month)->sum('net_salary'),
            'gross' => (clone $base)->where('month', $month)->sum('gross_salary'),
            'net' => (clone $base)->where('month', $month)->sum('net_salary'),
            'deductions' => (clone $base)->where('month', $month)->sum('deductions'),
            'paid' => (clone $base)->where('month', $month)->where('status', 'paid')->count(),
            'pending' => (clone $base)->where('month', $month)->whereIn('status', ['draft', 'approved', 'finalized'])->count(),
        ];

        $recent = (clone $base)->with(['employee.department'])->latest()->limit(8)->get();
        $departments = Department::where('hotel_id', $hotelId)->get();
        $monthlyRows = Payroll::where('hotel_id', $hotelId)->where('month', 'like', $year.'-%')
            ->selectRaw('month, SUM(gross_salary) gross, SUM(deductions) deductions, SUM(net_salary) net')
            ->groupBy('month')->orderBy('month')->get();
        $departmentRows = Payroll::where('payrolls.hotel_id', $hotelId)
            ->where('payrolls.month', $month)
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->selectRaw("COALESCE(departments.name, 'Unassigned') department, SUM(payrolls.net_salary) total")
            ->groupBy('departments.name')
            ->get();
        $statusRows = (clone $base)->where('month', $month)->selectRaw('status, COUNT(*) total')->groupBy('status')->pluck('total', 'status');
        $setting = PayrollSetting::firstOrCreate(['hotel_id' => $hotelId]);
        $processingDate = now()->startOfMonth()->addDays(max(0, $setting->processing_day - 1));
        if ($processingDate->lt(now())) $processingDate->addMonth();

        return view('pages.employeeManagement.payroll.index', compact('summary', 'recent', 'departments', 'monthlyRows', 'departmentRows', 'statusRows', 'month', 'year', 'processingDate'))->with('settings', $setting);
    }

    public function salaryStructures(Request $request)
    {
        $hotelId = auth()->user()->hotel_id;
        $query = SalaryStructure::with(['employee.department', 'employee.userRole'])->where('hotel_id', $hotelId);
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('employee', fn($q) => $q->where('first_name', 'like', "%$search%")->orWhere('last_name', 'like', "%$search%")->orWhere('employee_code', 'like', "%$search%"));
        }
        if ($request->filled('department_id')) {
            $query->whereHas('employee', fn($q) => $q->where('department_id', $request->department_id));
        }
        $structures = $query->latest('effective_date')->paginate(perPage())->withQueryString();
        $employees = Employee::with(['department', 'userRole'])->where('hotel_id', $hotelId)->where('status', 1)->get();
        $departments = Department::where('hotel_id', $hotelId)->get();
        return view('pages.employeeManagement.payroll.salary-structures', compact('structures', 'employees', 'departments'));
    }

    public function storeStructure(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id', 'effective_date' => 'required|date',
            'basic_salary' => 'required|numeric|min:0', 'hra' => 'nullable|numeric|min:0',
            'dearness_allowance' => 'nullable|numeric|min:0', 'travel_allowance' => 'nullable|numeric|min:0',
            'medical_allowance' => 'nullable|numeric|min:0', 'special_allowance' => 'nullable|numeric|min:0',
            'other_allowances' => 'nullable|numeric|min:0', 'pf' => 'nullable|numeric|min:0',
            'esic' => 'nullable|numeric|min:0', 'professional_tax' => 'nullable|numeric|min:0',
            'tds' => 'nullable|numeric|min:0', 'other_deductions' => 'nullable|numeric|min:0',
        ]);

        $hotelId = auth()->user()->hotel_id;
        $employee = Employee::where('hotel_id', $hotelId)->findOrFail($validated['employee_id']);
        $earningFields = ['basic_salary','hra','dearness_allowance','travel_allowance','medical_allowance','special_allowance','other_allowances'];
        $deductionFields = ['pf','esic','professional_tax','tds','other_deductions'];
        $earnings = collect($earningFields)->sum(fn($field) => (float) ($validated[$field] ?? 0));
        $deductions = collect($deductionFields)->sum(fn($field) => (float) ($validated[$field] ?? 0));

        DB::transaction(function () use ($hotelId, $employee, $validated, $earnings, $deductions) {
            SalaryStructure::where('hotel_id', $hotelId)->where('employee_id', $employee->id)->update(['is_current' => false]);
            SalaryStructure::create(array_merge($validated, [
                'hotel_id' => $hotelId,
                'gross_salary' => round($earnings, 2),
                'total_deductions' => round($deductions, 2),
                'net_salary' => round($earnings - $deductions, 2),
                'created_by' => auth()->id(), 'is_current' => true,
            ]));
        });

        auditLog('payroll', 'create', $employee->id, null, null, null, 'Salary structure assigned', 'salary_structure', $employee->id);
        return back()->with('success', 'Salary structure saved successfully');
    }

    public function generate(Request $request)
    {
        $hotelId = auth()->user()->hotel_id;
        $employees = Employee::with(['department', 'userRole'])->where('hotel_id', $hotelId)->where('status', 1)->get();
        $departments = Department::where('hotel_id', $hotelId)->get();
        return view('pages.employeeManagement.payroll.generate', compact('employees', 'departments'));
    }

    public function preview(Request $request, PayrollCalculationService $calculator)
    {
        $validated = $request->validate(['month' => 'required|date_format:Y-m', 'department_id' => 'nullable|exists:departments,id', 'employee_id' => 'nullable|exists:employees,id']);
        $hotelId = auth()->user()->hotel_id;
        $query = Employee::with(['department', 'userRole'])->where('hotel_id', $hotelId)->where('status', 1);
        if (!empty($validated['department_id'])) $query->where('department_id', $validated['department_id']);
        if (!empty($validated['employee_id'])) $query->where('id', $validated['employee_id']);
        $preview = $query->get()->map(fn($employee) => array_merge(['employee' => $employee], $calculator->calculate($employee, $validated['month'])));
        return view('pages.employeeManagement.payroll.preview', compact('preview', 'validated'));
    }

    public function storeGenerated(Request $request, PayrollCalculationService $calculator)
    {
        $validated = $request->validate(['month' => 'required|date_format:Y-m', 'department_id' => 'nullable|exists:departments,id', 'employee_id' => 'nullable|exists:employees,id']);
        $hotelId = auth()->user()->hotel_id;
        $query = Employee::where('hotel_id', $hotelId)->where('status', 1);
        if (!empty($validated['department_id'])) $query->where('department_id', $validated['department_id']);
        if (!empty($validated['employee_id'])) $query->where('id', $validated['employee_id']);
        $created = 0;

        DB::transaction(function () use ($query, $validated, $calculator, $hotelId, &$created) {
            foreach ($query->get() as $employee) {
                if (Payroll::where('hotel_id', $hotelId)->where('employee_id', $employee->id)->where('month', $validated['month'])->exists()) continue;
                $data = $calculator->calculate($employee, $validated['month']);
                Payroll::create([
                    'hotel_id' => $hotelId, 'employee_id' => $employee->id, 'month' => $validated['month'], 'year' => (int) substr($validated['month'], 0, 4),
                    'basic_salary' => $data['basic_salary'], 'deductions' => $data['deductions'], 'bonus' => $data['overtime_pay'],
                    'gross_salary' => $data['gross_salary'], 'attendance_payable' => $data['attendance_payable'], 'leave_deduction' => $data['leave_deduction'],
                    'overtime_pay' => $data['overtime_pay'], 'advance_deduction' => $data['advance_deduction'], 'net_salary' => $data['net_salary'],
                    'working_days' => $data['working_days'], 'present_days' => $data['present_days'], 'absent_days' => $data['absent_days'],
                    'paid_leave_days' => $data['paid_leave_days'], 'unpaid_leave_days' => $data['unpaid_leave_days'], 'overtime_hours' => $data['overtime_hours'],
                    'earnings_snapshot' => $data['earnings_snapshot'], 'deductions_snapshot' => $data['deductions_snapshot'],
                    'attendance_snapshot' => $data['attendance_snapshot'], 'status' => 'draft',
                ]);
                $created++;
            }
        });

        return redirect()->route('payroll.history', ['month' => $validated['month']])->with('success', $created.' payroll record(s) generated successfully');
    }

    public function history(Request $request)
    {
        $hotelId = auth()->user()->hotel_id;
        $query = Payroll::with(['employee.department', 'payment'])->where('hotel_id', $hotelId);
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('employee', fn($q) => $q->where('first_name', 'like', "%$search%")->orWhere('last_name', 'like', "%$search%")->orWhere('employee_code', 'like', "%$search%"));
        }
        if ($request->filled('month')) $query->where('month', $request->month);
        if ($request->filled('department_id')) $query->whereHas('employee', fn($q) => $q->where('department_id', $request->department_id));
        if ($request->filled('status')) $query->where('status', $request->status);
        $payrolls = $query->latest('month')->latest('id')->paginate(perPage())->withQueryString();
        $departments = Department::where('hotel_id', $hotelId)->get();
        return view('pages.employeeManagement.payroll.history', compact('payrolls', 'departments'));
    }

    public function show(Payroll $payroll)
    {
        abort_unless($payroll->hotel_id === auth()->user()->hotel_id, 404);
        $payroll->load(['employee.department', 'employee.userRole', 'payment']);
        return view('pages.employeeManagement.payroll.show', compact('payroll'));
    }

    public function approve(Payroll $payroll)
    {
        abort_unless($payroll->hotel_id === auth()->user()->hotel_id, 404);
        abort_if($payroll->status === 'paid', 422, 'Paid payroll cannot be modified');
        $payroll->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        auditLog('payroll', 'approve', $payroll->id, 'status', 'draft', 'approved', 'Payroll approved', 'payroll', $payroll->employee_id);
        return back()->with('success', 'Payroll approved');
    }

    public function finalize(Payroll $payroll)
    {
        abort_unless($payroll->hotel_id === auth()->user()->hotel_id, 404);
        abort_unless($payroll->status === 'approved', 422, 'Payroll must be approved before finalization');
        $payroll->update(['status' => 'finalized', 'finalized_by' => auth()->id(), 'finalized_at' => now()]);
        auditLog('payroll', 'finalize', $payroll->id, 'status', 'approved', 'finalized', 'Payroll finalized with snapshots', 'payroll', $payroll->employee_id);
        return back()->with('success', 'Payroll finalized');
    }

    public function payslip(Payroll $payroll)
    {
        abort_unless($payroll->hotel_id === auth()->user()->hotel_id, 404);
        $payroll->load(['employee.department', 'employee.userRole', 'payment']);
        return view('pages.employeeManagement.payroll.payslip', compact('payroll'));
    }

    public function payslipPdf(Payroll $payroll)
    {
        abort_unless($payroll->hotel_id === auth()->user()->hotel_id, 404);
        $payroll->load(['employee.department', 'employee.userRole', 'payment']);
        $pdf = Pdf::loadView('pages.employeeManagement.payroll.payslip-pdf', compact('payroll'))
            ->setPaper('a4', 'portrait');
        return $pdf->download('payslip-'.$payroll->employee->employee_code.'-'.$payroll->month.'.pdf');
    }

    public function payments(Request $request)
    {
        $hotelId = auth()->user()->hotel_id;
        $pending = Payroll::with(['employee.department'])->where('hotel_id', $hotelId)->whereIn('status', ['approved', 'finalized'])->doesntHave('payment')->latest()->get();
        $payments = PayrollPayment::with(['employee.department', 'payroll'])->where('hotel_id', $hotelId)->latest()->paginate(perPage())->withQueryString();
        return view('pages.employeeManagement.payroll.payments', compact('pending', 'payments'));
    }

    public function markPaid(Request $request, Payroll $payroll)
    {
        abort_unless($payroll->hotel_id === auth()->user()->hotel_id, 404);
        $validated = $request->validate([
            'payment_date' => 'required|date', 'payment_method' => 'required|in:Bank Transfer,UPI,Cash,Other',
            'transaction_reference' => 'required_if:payment_method,Bank Transfer,UPI|nullable|string|max:255', 'notes' => 'nullable|string|max:1000',
        ]);
        if ($payroll->payment) return back()->withErrors(['payment' => 'This payroll has already been paid']);

        DB::transaction(function () use ($payroll, $validated) {
            PayrollPayment::create([
                'hotel_id' => $payroll->hotel_id, 'payroll_id' => $payroll->id, 'employee_id' => $payroll->employee_id,
                'amount' => $payroll->net_salary, 'payment_date' => $validated['payment_date'], 'payment_method' => $validated['payment_method'],
                'transaction_reference' => $validated['transaction_reference'] ?? null, 'notes' => $validated['notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            $payroll->update(['status' => 'paid', 'paid_on' => $validated['payment_date'], 'paid_by' => auth()->id()]);
        });
        auditLog('payroll', 'payment', $payroll->id, 'status', 'finalized', 'paid', 'Salary marked as paid', 'salary_payment', $payroll->employee_id);
        return back()->with('success', 'Salary payment recorded');
    }

    public function bulkMarkPaid(Request $request)
    {
        $validated = $request->validate([
            'payroll_ids' => 'required|array|min:1',
            'payroll_ids.*' => 'integer',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:Bank Transfer,UPI,Cash,Other',
            'transaction_reference' => 'required_if:payment_method,Bank Transfer,UPI|nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ]);

        $hotelId = auth()->user()->hotel_id;
        DB::transaction(function () use ($validated, $hotelId) {
            $payrolls = Payroll::where('hotel_id', $hotelId)->whereIn('id', $validated['payroll_ids'])->doesntHave('payment')->get();
            foreach ($payrolls as $payroll) {
                PayrollPayment::create([
                    'hotel_id' => $hotelId,
                    'payroll_id' => $payroll->id,
                    'employee_id' => $payroll->employee_id,
                    'amount' => $payroll->net_salary,
                    'payment_date' => $validated['payment_date'],
                    'payment_method' => $validated['payment_method'],
                    'transaction_reference' => $validated['transaction_reference'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => auth()->id(),
                ]);
                $payroll->update(['status' => 'paid', 'paid_on' => $validated['payment_date'], 'paid_by' => auth()->id()]);
            }
        });

        auditLog('payroll', 'bulk_payment', null, 'status', null, 'paid', 'Bulk salary payments recorded', 'salary_payment', null);
        return back()->with('success', 'Bulk salary payments recorded');
    }

    public function settings()
    {
        $setting = PayrollSetting::firstOrCreate(['hotel_id' => auth()->user()->hotel_id]);
        return view('pages.employeeManagement.payroll.settings', compact('setting'));
    }

    public function settingsStore(Request $request)
    {
        $validated = $request->validate([
            'standard_working_days' => 'required|integer|between:1,31', 'processing_day' => 'required|integer|between:1,28',
            'salary_calculation_method' => 'required|in:calendar_days,standard_working_days',
            'overtime_enabled' => 'nullable|boolean', 'overtime_rate' => 'required|numeric|min:0',
            'pf_enabled' => 'nullable|boolean', 'pf_rate' => 'required|numeric|min:0|max:100', 'pf_wage_ceiling' => 'nullable|numeric|min:0',
            'esic_enabled' => 'nullable|boolean', 'esic_employee_rate' => 'required|numeric|min:0|max:100',
            'esic_employer_rate' => 'required|numeric|min:0|max:100', 'esic_wage_ceiling' => 'nullable|numeric|min:0',
            'professional_tax_enabled' => 'nullable|boolean', 'professional_tax_amount' => 'required|numeric|min:0',
            'tds_enabled' => 'nullable|boolean', 'tds_rate' => 'required|numeric|min:0|max:100',
        ]);
        foreach (['overtime_enabled','pf_enabled','esic_enabled','professional_tax_enabled','tds_enabled'] as $field) $validated[$field] = $request->boolean($field);
        PayrollSetting::updateOrCreate(['hotel_id' => auth()->user()->hotel_id], $validated);
        return back()->with('success', 'Payroll settings updated');
    }
}
