@extends('layouts.master')
@section('title','Attendance Reports')
@section('mainbreadcrumb','Employee Management')
@section('subbreadcrumb','Attendance Reports')
@section('content')
<div class="panel">
    <div class="panel-hdr">
        <h2>Attendance Reports</h2>
        <div>
            <button onclick="window.print()" class="btn btn-sm btn-outline-primary">Print</button>
            <a href="{{ route('reports.export','attendance') }}" class="btn btn-sm btn-success">Export CSV</a>
            <a href="{{ route('reports.export.pdf','attendance') }}" class="btn btn-sm btn-danger">PDF</a>
        </div>
    </div>
    <div class="panel-container show">
        <div class="panel-content">
            <form class="row g-2 mb-3">
                <div class="col-md-2">
                    <input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control">
                </div>
                <div class="col-md-2">
                    <input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control">
                </div>
                <div class="col-md-2">
                    <input type="month" name="month" value="{{ request('month') }}" class="form-control">
                </div>
                <div class="col-md-2">
                    <select name="department_id" class="form-control">
                        <option value="">Department</option>
                        @foreach($departments as $d)
                        <option value="{{ $d->id }}" @selected(request('department_id')==$d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="employee_id" class="form-control">
                        <option value="">Employee</option>
                        @foreach($employees as $e)
                        <option value="{{ $e->id }}" @selected(request('employee_id')==$e->id)>{{ $e->first_name }} {{ $e->last_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-primary">Filter</button>
                </div>
            </form>
            <div class="alert alert-light">
                Present: <strong>{{ $summary['present'] }}</strong> · Absent: <strong>{{ $summary['absent'] }}</strong> ·
                Overtime: <strong>{{ number_format($summary['overtime'],2) }} hrs</strong>
            </div>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Status</th>
                            <th>Late</th>
                            <th>Overtime</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($attendances as $a)
                        <tr>
                            <td>{{ $a->attendance_date->format('d M Y') }}</td>
                            <td>{{ $a->employee->first_name }} {{ $a->employee->last_name }}</td>
                            <td>{{ $a->employee->department->name ?? '-' }}</td>
                            <td>{{ $a->check_in?$a->check_in->format('H:i'):'-' }}</td>
                            <td>{{ $a->check_out?$a->check_out->format('H:i'):'-' }}</td>
                            <td>{{ ucfirst(str_replace('_',' ',$a->status)) }}</td>
                            <td>{{ $a->late_minutes }} min</td>
                            <td>{{ $a->overtime_hours }} hrs</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No attendance records found.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $attendances->links() }}
        </div>
    </div>
</div>
@endsection
