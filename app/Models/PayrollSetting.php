<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollSetting extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'overtime_enabled' => 'boolean',
        'pf_enabled' => 'boolean',
        'esic_enabled' => 'boolean',
        'professional_tax_enabled' => 'boolean',
        'tds_enabled' => 'boolean',
    ];
}
