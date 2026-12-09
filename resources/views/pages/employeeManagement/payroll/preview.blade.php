@extends('layouts.master')
@section('title','Payroll Preview')
@section('mainbreadcrumb','Employee Management')
@section('subbreadcrumb','Payroll Preview')
@section('content')
<div class="panel"><div class="panel-hdr"><h2>Payroll Preview - {{ $validated['month'] }}</h2></div><div class="panel-container show"><div class="panel-content">
@if($preview->isEmpty())<div class="alert alert-warning">No active employees matched the selected filters.</div>@else
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Employee</th><th>Department</th><th>Working/Present</th><th>Paid/Unpaid Leave</th><th>Gross</th><th>Deductions</th><th>Net Payable</th></tr></thead><tbody>@foreach($preview as $row)<tr><td>{{ $row['employee']->employee_code }}<br><strong>{{ $row['employee']->first_name }} {{ $row['employee']->last_name }}</strong></td><td>{{ $row['employee']->department->name ?? '-' }}</td><td>{{ $row['working_days'] }} / {{ rtrim(rtrim(number_format($row['present_days'],2,'.',''), '0'), '.') }}</td><td>{{ $row['paid_leave_days'] }} / {{ $row['unpaid_leave_days'] }}</td><td>₹{{ number_format($row['gross_salary'],2) }}</td><td>₹{{ number_format($row['deductions'],2) }}</td><td><strong>₹{{ number_format($row['net_salary'],2) }}</strong></td></tr>@endforeach</tbody></table></div>
<form method="POST" action="{{ route('payroll.generate.store') }}" class="mt-3 d-flex justify-content-between">@csrf<input type="hidden" name="month" value="{{ $validated['month'] }}"><input type="hidden" name="department_id" value="{{ $validated['department_id'] ?? '' }}"><input type="hidden" name="employee_id" value="{{ $validated['employee_id'] ?? '' }}"><a href="{{ route('payroll.generate') }}" class="btn btn-secondary">Back</a><button class="btn btn-success" onclick="return confirm('Generate payroll for the selected employees?')"><i class="fas fa-check me-1"></i> Generate Payroll</button></form>
@endif
</div></div></div>
@endsection
