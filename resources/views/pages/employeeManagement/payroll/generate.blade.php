@extends('layouts.master')
@section('title','Generate Payroll')
@section('mainbreadcrumb','Employee Management')
@section('subbreadcrumb','Generate Payroll')
@section('content')
<div class="panel"><div class="panel-hdr"><h2><i class="fas fa-calculator me-2"></i> Generate Payroll</h2></div><div class="panel-container show"><div class="panel-content">
<div class="row justify-content-center"><div class="col-lg-8"><div class="card"><div class="card-body">
<form method="POST" action="{{ route('payroll.preview') }}" id="payrollPreviewForm">@csrf
<div class="row g-3"><div class="col-md-6"><label class="form-label">Payroll Month *</label><input type="month" name="month" value="{{ now()->format('Y-m') }}" class="form-control" required></div><div class="col-md-6"><label class="form-label">Department (Optional)</label><select name="department_id" class="form-control"><option value="">All Departments</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select></div><div class="col-md-12"><label class="form-label">Employee (Optional)</label><select name="employee_id" class="form-control"><option value="">All Employees</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->employee_code }} - {{ $employee->first_name }} {{ $employee->last_name }}</option>@endforeach</select></div></div>
<div class="alert alert-info mt-4 mb-0"><i class="fas fa-info-circle me-1"></i> Attendance, approved paid/unpaid leaves, overtime and configured salary settings will be calculated automatically. Paid leaves are payable; unpaid leave days are deducted.</div>
<div class="d-flex justify-content-end gap-2 mt-4"><a href="{{ route('payroll.index') }}" class="btn btn-secondary">Cancel</a><button class="btn btn-primary"><i class="fas fa-eye me-1"></i> Preview Payroll</button></div>
</form></div></div></div></div>
</div></div></div>
@endsection
