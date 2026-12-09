@extends('layouts.master')

@section('title', 'Employee Reports')
@section('mainbreadcrumb', 'Employee Management')
@section('subbreadcrumb', 'Reports')

@section('content')
<div class="panel">
    <div class="panel-hdr">
        <h2><i class="fas fa-chart-bar me-2"></i> Employee Reports Dashboard</h2>
        <div>
            <a href="{{ route('reports.employees') }}" class="btn btn-sm btn-outline-primary">Employee Reports</a>
            <a href="{{ route('reports.attendance') }}" class="btn btn-sm btn-outline-primary">Attendance</a>
            <a href="{{ route('reports.leaves') }}" class="btn btn-sm btn-outline-primary">Leaves</a>
            <a href="{{ route('reports.payroll') }}" class="btn btn-sm btn-outline-primary">Payroll</a>
        </div>
    </div>
    <div class="panel-container show">
        <div class="panel-content">
            <form class="row g-2 mb-4">
                <div class="col-md-3">
                    <label>From Date</label>
                    <input type="date" name="from_date" value="{{ $start }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label>To Date</label>
                    <input type="date" name="to_date" value="{{ $end }}" class="form-control">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button class="btn btn-primary">Apply</button>
                </div>
            </form>
            <div class="row g-3 mb-4">
                @foreach([['Total Employees','total','primary','fas fa-users'],['Active Employees','active','success','fas fa-user-check'],['Inactive Employees','inactive','secondary','fas fa-user-slash'],['Today Present','present','success','fas fa-calendar-check'],['Today Absent','absent','danger','fas fa-user-times'],['Employees on Leave','leave','warning','fas fa-calendar-minus'],['Monthly Payroll','payroll','info','fas fa-wallet'],['Pending Payments','pending','danger','fas fa-clock']] as $card)
                <div class="col-md-3">
                    <div class="card h-100">
                        <div class="card-body d-flex justify-content-between">
                            <div>
                                <small class="text-muted">{{ $card[0] }}</small>
                                <h4 class="mb-0 mt-1">@if($card[1]=='payroll')₹{{ number_format($summary[$card[1]],2) }}@else{{ $summary[$card[1]] }}@endif</h4>
                            </div>
                            <i class="{{ $card[3] }} text-{{ $card[2] }} fs-3"></i>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <strong>Employee Distribution by Department</strong>
                        </div>
                        <div class="card-body">
                            <canvas id="departmentDistribution" height="180"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <strong>Monthly Payroll Trends</strong>
                        </div>
                        <div class="card-body">
                            <canvas id="payrollTrends" height="180"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <strong>Monthly Attendance Overview</strong>
                        </div>
                        <div class="card-body">
                            <canvas id="attendanceOverview" height="180"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <strong>Leave Statistics</strong>
                        </div>
                        <div class="card-body">
                            @forelse($leaveRows as $status=>$count)
                            <div class="d-flex justify-content-between border-bottom py-2">
                                <span>{{ ucfirst($status) }}</span>
                                <strong>{{ $count }}</strong>
                            </div>
                            @empty
                            <p class="text-muted mb-0">No leave records.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    (function() {
        function draw(id, labels, values, color) {
            const c = document.getElementById(id);
            if (!c) return;
            const x = c.getContext('2d'),
                w = c.clientWidth,
                h = c.height,
                p = 25,
                max = Math.max(...values, 1),
                bw = Math.min(55, (w - p * 2) / Math.max(labels.length, 1) * .6);
            x.clearRect(0, 0, w, h);
            x.font = '11px sans-serif';
            x.textAlign = 'center';
            values.forEach((v, i) => {
                const slot = (w - p * 2) / labels.length,
                    xx = p + i * slot + (slot - bw) / 2,
                    bh = (v / max) * (h - 45);
                x.fillStyle = color;
                x.fillRect(xx, h - 30 - bh, bw, bh);
                x.fillStyle = '#64748b';
                x.fillText(labels[i], xx + bw / 2, h - 10);
            });
        }
        draw('departmentDistribution', @json($departments->pluck('name')), @json($departments->pluck('employees_count')), '#6366f1');
        draw('payrollTrends', @json($payrollRows->pluck('month')->map(fn($m) => substr($m, 5, 2))), @json($payrollRows->pluck('total')->map(fn($v) => floatval($v))), '#10b981');
        draw('attendanceOverview', @json($attendanceRows->pluck('attendance_date')->map(fn($d) => substr((string)$d, -2))), @json($attendanceRows->pluck('present_count')->map(fn($v) => floatval($v))), '#f59e0b');
    })();
</script>
@endsection