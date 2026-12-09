@extends('layouts.master')

@section('title', 'Payroll')
@section('mainbreadcrumb', 'Employee Management')
@section('subbreadcrumb', 'Payroll')

@section('content')
<div class="panel">
    <div class="panel-hdr">
        <h2 class="mb-0"><i class="fas fa-money-check-alt me-2"></i> Payroll Dashboard</h2>
        <div>
            <a href="{{ route('payroll.generate') }}" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Generate Payroll</a>
            <a href="{{ route('payroll.salary-structures') }}" class="btn btn-outline-primary btn-sm">Salary Structures</a>
            <a href="{{ route('payroll.payments') }}" class="btn btn-outline-success btn-sm">Payments</a>
        </div>
    </div>
    <div class="panel-container show"><div class="panel-content">
        <form method="GET" class="row g-2 mb-4">
            <div class="col-md-3"><label class="form-label">Payroll Month</label><input type="month" name="month" value="{{ $month }}" class="form-control"></div>
            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary">Apply Filter</button></div>
        </form>

        <div class="row g-3 mb-4">
            @foreach([['Total Employees','employees','primary','fas fa-users'],['Monthly Payroll','monthly','success','fas fa-wallet'],['Gross Salary','gross','info','fas fa-coins'],['Net Salary','net','warning','fas fa-hand-holding-usd'],['Deductions','deductions','danger','fas fa-minus-circle'],['Paid Salaries','paid','success','fas fa-check-circle'],['Pending Salaries','pending','warning','fas fa-clock']] as $card)
            <div class="col-md-4 col-xl-3"><div class="card h-100 shadow-sm"><div class="card-body d-flex justify-content-between align-items-center"><div><div class="text-muted small">{{ $card[0] }}</div><h4 class="mb-0 mt-1">@if(in_array($card[1], ['employees','paid','pending'])){{ $summary[$card[1]] }}@else ₹{{ number_format($summary[$card[1]], 2) }}@endif</h4></div><div class="text-{{ $card[2] }} fs-3"><i class="{{ $card[3] }}"></i></div></div></div></div>
            @endforeach
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-8"><div class="card h-100"><div class="card-header"><strong>Monthly Payroll Overview - {{ $year }}</strong></div><div class="card-body"><canvas id="payrollMonthlyChart" height="150"></canvas></div></div></div>
            <div class="col-lg-4"><div class="card h-100"><div class="card-header"><strong>Paid vs Pending</strong></div><div class="card-body"><canvas id="payrollStatusChart" height="150"></canvas></div></div></div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-5"><div class="card h-100"><div class="card-header"><strong>Department-wise Salary Distribution</strong></div><div class="card-body">
                @forelse($departmentRows as $row)
                <div class="mb-3"><div class="d-flex justify-content-between"><span>{{ $row->department }}</span><strong>₹{{ number_format($row->total, 2) }}</strong></div><div class="progress"><div class="progress-bar" style="width: {{ $departmentRows->max('total') ? max(5, ($row->total/$departmentRows->max('total'))*100) : 0 }}%"></div></div></div>
                @empty <p class="text-muted mb-0">No payroll data for this month.</p> @endforelse
            </div></div></div>
            <div class="col-lg-7"><div class="card h-100"><div class="card-header d-flex justify-content-between"><strong>Recent Transactions</strong><span class="badge badge-info">Next processing: {{ $processingDate->format('d M Y') }}</span></div><div class="card-body p-0"><div class="table-responsive"><table class="table table-striped mb-0"><thead><tr><th>Employee</th><th>Month</th><th>Net Salary</th><th>Status</th></tr></thead><tbody>
                @forelse($recent as $payroll)<tr><td>{{ $payroll->employee->first_name ?? '' }} {{ $payroll->employee->last_name ?? '' }}</td><td>{{ $payroll->month }}</td><td>₹{{ number_format($payroll->net_salary, 2) }}</td><td><span class="badge badge-{{ $payroll->status === 'paid' ? 'success' : ($payroll->status === 'draft' ? 'warning' : 'primary') }}">{{ ucfirst($payroll->status) }}</span></td></tr>@empty<tr><td colspan="4" class="text-center text-muted py-4">No payroll transactions found.</td></tr>@endforelse
            </tbody></table></div></div></div></div>
        </div>
    </div></div>
</div>
<script>
(function(){function draw(id,labels,values,color){const c=document.getElementById(id);if(!c)return;const ctx=c.getContext('2d'),w=c.clientWidth,h=c.height,p=25,max=Math.max(...values,1),bw=Math.min(45,(w-p*2)/Math.max(labels.length,1)*.6);ctx.clearRect(0,0,w,h);ctx.font='11px sans-serif';ctx.textAlign='center';values.forEach((v,i)=>{const slot=(w-p*2)/labels.length,x=p+i*slot+(slot-bw)/2,bh=(v/max)*(h-45);ctx.fillStyle=color;ctx.fillRect(x,h-30-bh,bw,bh);ctx.fillStyle='#64748b';ctx.fillText(labels[i],x+bw/2,h-10);});}draw('payrollMonthlyChart',@json($monthlyRows->pluck('month')->map(fn($m)=>substr($m,5,2))),@json($monthlyRows->pluck('net')->map(fn($v)=>floatval($v))),'#4f46e5');draw('payrollStatusChart',['Paid','Pending'],[{{ (int)($statusRows['paid'] ?? 0) }},{{ (int)$summary['pending'] }}],'#10b981');})();
</script>
@endsection