<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryStructure extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'effective_date' => 'date',
        'is_current' => 'boolean',
        'basic_salary' => 'decimal:2',
        'hra' => 'decimal:2',
        'dearness_allowance' => 'decimal:2',
        'travel_allowance' => 'decimal:2',
        'medical_allowance' => 'decimal:2',
        'special_allowance' => 'decimal:2',
        'other_allowances' => 'decimal:2',
        'pf' => 'decimal:2',
        'esic' => 'decimal:2',
        'professional_tax' => 'decimal:2',
        'tds' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'gross_salary' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_salary' => 'decimal:2',
    ];

    public function employee() { return $this->belongsTo(Employee::class); }
    public function hotel() { return $this->belongsTo(Hotel::class); }
}
