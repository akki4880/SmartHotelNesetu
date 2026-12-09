<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\PayrollSetting;
use App\Models\SalaryAdvance;
use App\Models\SalaryStructure;
use Carbon\Carbon;

class PayrollCalculationService
{
    public function calculate(Employee $employee, string $month): array
    {
        $hotelId = $employee->hotel_id;
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $settings = PayrollSetting::firstOrCreate(['hotel_id' => $hotelId], [
            'standard_working_days' => 26,
            'processing_day' => 1,
            'salary_calculation_method' => 'calendar_days',
        ]);

        $structure = SalaryStructure::where('hotel_id', $hotelId)
            ->where('employee_id', $employee->id)
            ->where('effective_date', '<=', $end->toDateString())
            ->orderByDesc('effective_date')
            ->first();

        $gross = $structure
            ? (float) $structure->gross_salary
            : (float) $employee->salary_amount;

        $earnings = $structure ? [
            'basic_salary' => (float) $structure->basic_salary,
            'hra' => (float) $structure->hra,
            'dearness_allowance' => (float) $structure->dearness_allowance,
            'travel_allowance' => (float) $structure->travel_allowance,
            'medical_allowance' => (float) $structure->medical_allowance,
            'special_allowance' => (float) $structure->special_allowance,
            'other_allowances' => (float) $structure->other_allowances,
        ] : ['basic_salary' => $gross];

        $attendances = Attendance::where('hotel_id', $hotelId)
            ->where('employee_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->get();

        $presentDays = 0.0;
        $absentDays = 0;
        $overtimeHours = 0.0;
        foreach ($attendances as $attendance) {
            if ($attendance->status === 'half_day') {
                $presentDays += 0.5;
            } elseif (in_array($attendance->status, ['present', 'late'], true)) {
                $presentDays += 1;
            } elseif ($attendance->status === 'absent') {
                $absentDays++;
            }
            $overtimeHours += (float) $attendance->overtime_hours;
        }

        $approvedLeaves = Leave::where('hotel_id', $hotelId)
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('from_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('to_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhere(function ($q) use ($start, $end) {
                        $q->where('from_date', '<=', $start->toDateString())
                            ->where('to_date', '>=', $end->toDateString());
                    });
            })
            ->get();

        $paidLeaveDays = 0;
        $unpaidLeaveDays = 0;
        foreach ($approvedLeaves as $leave) {
            $from = Carbon::parse($leave->from_date)->max($start);
            $to = Carbon::parse($leave->to_date)->min($end);
            $days = $from->diffInDays($to) + 1;
            if ($leave->leave_type === 'paid') {
                $paidLeaveDays += $days;
            } else {
                $unpaidLeaveDays += $days;
            }
        }

        $workingDays = $settings->salary_calculation_method === 'standard_working_days'
            ? (int) $settings->standard_working_days
            : (int) $start->daysInMonth;
        $workingDays = max(1, $workingDays);

        $dailySalary = $gross / $workingDays;
        $payableDays = min($workingDays, $presentDays + $paidLeaveDays);
        $attendancePayable = round($dailySalary * $payableDays, 2);
        $leaveDeduction = round($dailySalary * $unpaidLeaveDays, 2);

        $overtimePay = 0.0;
        if ($settings->overtime_enabled && $overtimeHours > 0) {
            $hourlyRate = $dailySalary / 8;
            $overtimePay = round($hourlyRate * $overtimeHours * (float) $settings->overtime_rate, 2);
        }

        $advanceDeduction = (float) SalaryAdvance::where('hotel_id', $hotelId)
            ->where('employee_id', $employee->id)
            ->where('month', $month)
            ->whereIn('status', ['approved', 'pending'])
            ->sum('amount');

        $deductions = $structure ? [
            'pf' => (float) $structure->pf,
            'esic' => (float) $structure->esic,
            'professional_tax' => (float) $structure->professional_tax,
            'tds' => (float) $structure->tds,
            'other_deductions' => (float) $structure->other_deductions,
        ] : [];

        if ($settings->pf_enabled && $structure) {
            $pfBase = $settings->pf_wage_ceiling ? min($gross, (float) $settings->pf_wage_ceiling) : $gross;
            $deductions['pf'] = round($pfBase * (float) $settings->pf_rate / 100, 2);
        }
        if ($settings->esic_enabled) {
            $esicBase = $settings->esic_wage_ceiling ? min($gross, (float) $settings->esic_wage_ceiling) : $gross;
            $deductions['esic'] = round($esicBase * (float) $settings->esic_employee_rate / 100, 2);
        }
        if ($settings->professional_tax_enabled) {
            $deductions['professional_tax'] = (float) $settings->professional_tax_amount;
        }

        $totalConfiguredDeductions = array_sum(array_map('floatval', $deductions));
        $totalDeductions = round($totalConfiguredDeductions + $leaveDeduction + $advanceDeduction, 2);
        $netSalary = round(max(0, $attendancePayable + $overtimePay - $totalDeductions), 2);

        return [
            'working_days' => $workingDays,
            'present_days' => $presentDays,
            'absent_days' => $absentDays,
            'paid_leave_days' => $paidLeaveDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'overtime_hours' => $overtimeHours,
            'gross_salary' => round($gross, 2),
            'attendance_payable' => $attendancePayable,
            'leave_deduction' => $leaveDeduction,
            'overtime_pay' => $overtimePay,
            'advance_deduction' => round($advanceDeduction, 2),
            'earnings_snapshot' => $earnings,
            'deductions_snapshot' => $deductions,
            'deductions' => $totalDeductions,
            'net_salary' => $netSalary,
            'basic_salary' => round($gross, 2),
            'attendance_snapshot' => [
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'record_count' => $attendances->count(),
                'calculated_at' => now()->toIso8601String(),
            ],
        ];
    }
}
