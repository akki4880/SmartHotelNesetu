<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payroll extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'paid_on' => 'date',
        'approved_at' => 'datetime',
        'finalized_at' => 'datetime',
        'basic_salary' => 'decimal:2',
        'deductions' => 'decimal:2',
        'bonus' => 'decimal:2',
        'gross_salary' => 'decimal:2',
        'attendance_payable' => 'decimal:2',
        'leave_deduction' => 'decimal:2',
        'overtime_pay' => 'decimal:2',
        'advance_deduction' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'earnings_snapshot' => 'array',
        'deductions_snapshot' => 'array',
        'attendance_snapshot' => 'array',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function hotel()
    {
        return $this->belongsTo(Hotel::class);
    }

    public function payment()
    {
        return $this->hasOne(PayrollPayment::class);
    }
}
