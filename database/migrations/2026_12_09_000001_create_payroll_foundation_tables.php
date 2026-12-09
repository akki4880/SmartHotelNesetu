<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('hra', 12, 2)->default(0);
            $table->decimal('dearness_allowance', 12, 2)->default(0);
            $table->decimal('travel_allowance', 12, 2)->default(0);
            $table->decimal('medical_allowance', 12, 2)->default(0);
            $table->decimal('special_allowance', 12, 2)->default(0);
            $table->decimal('other_allowances', 12, 2)->default(0);
            $table->decimal('pf', 12, 2)->default(0);
            $table->decimal('esic', 12, 2)->default(0);
            $table->decimal('professional_tax', 12, 2)->default(0);
            $table->decimal('tds', 12, 2)->default(0);
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('gross_salary', 12, 2)->default(0);
            $table->decimal('total_deductions', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2)->default(0);
            $table->date('effective_date');
            $table->boolean('is_current')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['hotel_id', 'employee_id', 'effective_date']);
        });

        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('standard_working_days')->default(26);
            $table->unsignedTinyInteger('processing_day')->default(1);
            $table->string('salary_calculation_method', 30)->default('calendar_days');
            $table->boolean('overtime_enabled')->default(false);
            $table->decimal('overtime_rate', 8, 4)->default(1.5000);
            $table->boolean('pf_enabled')->default(false);
            $table->decimal('pf_rate', 8, 4)->default(12.0000);
            $table->decimal('pf_wage_ceiling', 12, 2)->nullable();
            $table->boolean('esic_enabled')->default(false);
            $table->decimal('esic_employee_rate', 8, 4)->default(0.7500);
            $table->decimal('esic_employer_rate', 8, 4)->default(3.2500);
            $table->decimal('esic_wage_ceiling', 12, 2)->nullable();
            $table->boolean('professional_tax_enabled')->default(false);
            $table->decimal('professional_tax_amount', 12, 2)->default(0);
            $table->boolean('tds_enabled')->default(false);
            $table->decimal('tds_rate', 8, 4)->default(0);
            $table->timestamps();
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->foreignId('hotel_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year')->nullable()->after('month');
            $table->decimal('gross_salary', 12, 2)->default(0)->after('deductions');
            $table->decimal('attendance_payable', 12, 2)->default(0)->after('gross_salary');
            $table->decimal('leave_deduction', 12, 2)->default(0)->after('attendance_payable');
            $table->decimal('overtime_pay', 12, 2)->default(0)->after('leave_deduction');
            $table->decimal('advance_deduction', 12, 2)->default(0)->after('overtime_pay');
            $table->unsignedInteger('working_days')->default(0)->after('advance_deduction');
            $table->unsignedInteger('present_days')->default(0)->after('working_days');
            $table->unsignedInteger('absent_days')->default(0)->after('present_days');
            $table->unsignedInteger('paid_leave_days')->default(0)->after('absent_days');
            $table->unsignedInteger('unpaid_leave_days')->default(0)->after('paid_leave_days');
            $table->decimal('overtime_hours', 8, 2)->default(0)->after('unpaid_leave_days');
            $table->json('earnings_snapshot')->nullable()->after('overtime_hours');
            $table->json('deductions_snapshot')->nullable()->after('earnings_snapshot');
            $table->json('attendance_snapshot')->nullable()->after('deductions_snapshot');
            $table->string('status', 20)->default('draft')->after('attendance_snapshot');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['hotel_id', 'month', 'status']);
            $table->unique(['hotel_id', 'employee_id', 'month'], 'payroll_unique_employee_month');
        });

        Schema::create('payroll_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('payment_date');
            $table->string('payment_method', 30);
            $table->string('transaction_reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payroll_id'], 'payroll_payment_unique');
        });

        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('month', 7);
            $table->date('advance_date');
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_advances');
        Schema::dropIfExists('payroll_payments');
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropUnique('payroll_unique_employee_month');
            $table->dropIndex(['hotel_id', 'month', 'status']);
            $table->dropConstrainedForeignId('hotel_id');
            $table->dropColumn([
                'year', 'gross_salary', 'attendance_payable', 'leave_deduction', 'overtime_pay',
                'advance_deduction', 'working_days', 'present_days', 'absent_days', 'paid_leave_days',
                'unpaid_leave_days', 'overtime_hours', 'earnings_snapshot', 'deductions_snapshot',
                'attendance_snapshot', 'status', 'approved_by', 'approved_at', 'finalized_by',
                'finalized_at', 'paid_by'
            ]);
        });
        Schema::dropIfExists('payroll_settings');
        Schema::dropIfExists('salary_structures');
    }
};
