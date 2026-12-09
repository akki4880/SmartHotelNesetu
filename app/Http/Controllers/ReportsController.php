<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Payroll;
use App\Models\UserRole;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class ReportsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:reports,view', only: ['index','employees','attendance','leaves','payroll','export','exportPdf'])];
    }

    private function hotelId(): int
    {
        return (int) auth()->user()->hotel_id;
    }

    public function index(Request $request)
    {
        $hotelId = $this->hotelId();
        $today = now()->toDateString();
        $start = $request->from_date ?: now()->startOfMonth()->toDateString();
        $end = $request->to_date ?: now()->toDateString();
        $summary = [
            'total' => Employee::where('hotel_id',$hotelId)->count(),
            'active' => Employee::where('hotel_id',$hotelId)->where('status',1)->count(),
            'inactive' => Employee::where('hotel_id',$hotelId)->where('status',0)->count(),
            'present' => Attendance::where('hotel_id',$hotelId)->where('attendance_date',$today)->whereIn('status',['present','late'])->count(),
            'absent' => Attendance::where('hotel_id',$hotelId)->where('attendance_date',$today)->where('status','absent')->count(),
            'leave' => Leave::where('hotel_id',$hotelId)->where('status','approved')->whereDate('from_date','<=',$today)->whereDate('to_date','>=',$today)->count(),
            'payroll' => Payroll::where('hotel_id',$hotelId)->whereBetween('month',[$start,$end])->sum('net_salary'),
            'pending' => Payroll::where('hotel_id',$hotelId)->whereIn('status',['draft','approved','finalized'])->count(),
        ];
        $departments = Department::where('hotel_id',$hotelId)->withCount('employees')->get();
        $attendanceRows = Attendance::where('hotel_id',$hotelId)->whereBetween('attendance_date',[$start,$end])
            ->selectRaw('attendance_date, SUM(status IN ("present","late")) present_count, SUM(status="absent") absent_count')
            ->groupBy('attendance_date')->orderBy('attendance_date')->get();
        $leaveRows = Leave::where('hotel_id',$hotelId)->whereBetween('from_date',[$start,$end])->selectRaw('status, COUNT(*) total')->groupBy('status')->pluck('total','status');
        $payrollRows = Payroll::where('hotel_id',$hotelId)->whereBetween('month',[$start,$end])->selectRaw('month, SUM(net_salary) total')->groupBy('month')->orderBy('month')->get();
        return view('pages.employeeManagement.reports.index', compact('summary','departments','attendanceRows','leaveRows','payrollRows','start','end'));
    }

    public function employees(Request $request)
    {
        $hotelId = $this->hotelId();
        $query = Employee::with(['department','userRole'])->where('hotel_id',$hotelId);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('first_name','like',"%$s%")->orWhere('last_name','like',"%$s%")->orWhere('employee_code','like',"%$s%"));
        }
        if ($request->filled('department_id')) $query->where('department_id',$request->department_id);
        if ($request->filled('designation_id')) $query->where('user_role_id',$request->designation_id);
        if ($request->filled('status')) $query->where('status',$request->status);
        if ($request->filled('from_date')) $query->whereDate('joining_date','>=',$request->from_date);
        if ($request->filled('to_date')) $query->whereDate('joining_date','<=',$request->to_date);
        $employees = $query->latest()->paginate(perPage())->withQueryString();
        $departments = Department::where('hotel_id',$hotelId)->get();
        $roles = UserRole::where('hotel_id',$hotelId)->get();
        $summary = [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('status',1)->count(),
            'inactive' => (clone $query)->where('status',0)->count(),
        ];
        return view('pages.employeeManagement.reports.employee',compact('employees','departments','roles','summary'));
    }

    public function attendance(Request $request)
    {
        $hotelId = $this->hotelId();
        $query = Attendance::with(['employee.department'])->where('hotel_id',$hotelId);
        if ($request->filled('from_date')) $query->whereDate('attendance_date','>=',$request->from_date);
        if ($request->filled('to_date')) $query->whereDate('attendance_date','<=',$request->to_date);
        if ($request->filled('month')) $query->whereRaw("DATE_FORMAT(attendance_date,'%Y-%m')=?",[$request->month]);
        if ($request->filled('employee_id')) $query->where('employee_id',$request->employee_id);
        if ($request->filled('department_id')) $query->whereHas('employee',fn($q) => $q->where('department_id',$request->department_id));
        if ($request->filled('status')) $query->where('status',$request->status);
        $attendances = $query->latest('attendance_date')->paginate(perPage())->withQueryString();
        $employees = Employee::where('hotel_id',$hotelId)->get();
        $departments = Department::where('hotel_id',$hotelId)->get();
        $summary = [
            'present' => (clone $query)->whereIn('status',['present','late'])->count(),
            'absent' => (clone $query)->where('status','absent')->count(),
            'overtime' => (clone $query)->sum('overtime_hours'),
        ];
        return view('pages.employeeManagement.reports.attendance',compact('attendances','employees','departments','summary'));
    }

    public function leaves(Request $request)
    {
        $hotelId = $this->hotelId();
        $query = Leave::with(['employee.department'])->where('hotel_id',$hotelId);
        if ($request->filled('from_date')) $query->whereDate('from_date','>=',$request->from_date);
        if ($request->filled('to_date')) $query->whereDate('to_date','<=',$request->to_date);
        if ($request->filled('employee_id')) $query->where('employee_id',$request->employee_id);
        if ($request->filled('department_id')) $query->whereHas('employee',fn($q) => $q->where('department_id',$request->department_id));
        if ($request->filled('status')) $query->where('status',$request->status);
        $leaves = $query->latest()->paginate(perPage())->withQueryString();
        $employees = Employee::where('hotel_id',$hotelId)->get();
        $departments = Department::where('hotel_id',$hotelId)->get();
        $summary = [
            'approved' => (clone $query)->where('status','approved')->count(),
            'pending' => (clone $query)->where('status','pending')->count(),
            'rejected' => (clone $query)->where('status','rejected')->count(),
            'days' => (clone $query)->sum('total_days'),
        ];
        return view('pages.employeeManagement.reports.leave',compact('leaves','employees','departments','summary'));
    }

    public function payroll(Request $request)
    {
        $hotelId = $this->hotelId();
        $query = Payroll::with(['employee.department'])->where('hotel_id',$hotelId);
        if ($request->filled('month')) $query->where('month',$request->month);
        if ($request->filled('year')) $query->where('year',$request->year);
        if ($request->filled('employee_id')) $query->where('employee_id',$request->employee_id);
        if ($request->filled('department_id')) $query->whereHas('employee',fn($q) => $q->where('department_id',$request->department_id));
        if ($request->filled('status')) $query->where('status',$request->status);
        $payrolls = $query->latest('month')->paginate(perPage())->withQueryString();
        $employees = Employee::where('hotel_id',$hotelId)->get();
        $departments = Department::where('hotel_id',$hotelId)->get();
        $summary = [
            'gross' => (clone $query)->sum('gross_salary'),
            'deductions' => (clone $query)->sum('deductions'),
            'net' => (clone $query)->sum('net_salary'),
            'paid' => (clone $query)->where('status','paid')->sum('net_salary'),
            'pending' => (clone $query)->whereIn('status',['draft','approved','finalized'])->sum('net_salary'),
        ];
        return view('pages.employeeManagement.reports.payroll',compact('payrolls','employees','departments','summary'));
    }

    public function export(Request $request, string $type)
    {
        $hotelId = $this->hotelId();
        $filename = $type.'-report-'.now()->format('Ymd-His').'.csv';
        $headers = ['Content-Type'=>'text/csv','Content-Disposition'=>"attachment; filename=\"$filename\""];
        $callback = function() use ($type,$hotelId) {
            $out = fopen('php://output','w');
            if ($type==='employees') {
                fputcsv($out,['Employee ID','Employee Name','Department','Designation','Joining Date','Status','Phone']);
                foreach(Employee::with(['department','userRole'])->where('hotel_id',$hotelId)->get() as $e) fputcsv($out,[$e->employee_code,$e->first_name.' '.$e->last_name,$e->department->name ?? '',$e->userRole->name ?? '',$e->joining_date,$e->status?'Active':'Inactive',$e->phone]);
            } elseif ($type==='attendance') {
                fputcsv($out,['Employee','Department','Date','Check In','Check Out','Status','Late Minutes','Overtime']);
                foreach(Attendance::with(['employee.department'])->where('hotel_id',$hotelId)->get() as $a) fputcsv($out,[$a->employee->first_name.' '.$a->employee->last_name,$a->employee->department->name ?? '',$a->attendance_date->format('Y-m-d'),$a->check_in?->format('H:i'),$a->check_out?->format('H:i'),$a->status,$a->late_minutes,$a->overtime_hours]);
            } elseif ($type==='leaves') {
                fputcsv($out,['Employee','Department','Leave Type','From','To','Days','Status']);
                foreach(Leave::with(['employee.department'])->where('hotel_id',$hotelId)->get() as $l) fputcsv($out,[$l->employee->first_name.' '.$l->employee->last_name,$l->employee->department->name ?? '',$l->leave_type,$l->from_date,$l->to_date,$l->total_days,$l->status]);
            } else {
                fputcsv($out,['Employee','Department','Month','Gross','Deductions','Net','Status']);
                foreach(Payroll::with(['employee.department'])->where('hotel_id',$hotelId)->get() as $p) fputcsv($out,[$p->employee->first_name.' '.$p->employee->last_name,$p->employee->department->name ?? '',$p->month,$p->gross_salary,$p->deductions,$p->net_salary,$p->status]);
            }
            fclose($out);
        };
        return response()->streamDownload($callback,$filename,$headers);
    }

    public function exportPdf(string $type)
    {
        $hotelId = $this->hotelId();
        if ($type==='employees') {
            $rows=Employee::with(['department','userRole'])->where('hotel_id',$hotelId)->get()->map(fn($e)=>[$e->employee_code,$e->first_name.' '.$e->last_name,$e->department->name ?? '-',$e->userRole->name ?? '-',$e->joining_date,$e->status?'Active':'Inactive'])->toArray();
            $columns=['Employee ID','Employee Name','Department','Designation','Joining Date','Status'];
        } elseif ($type==='attendance') {
            $rows=Attendance::with(['employee.department'])->where('hotel_id',$hotelId)->get()->map(fn($a)=>[$a->attendance_date->format('Y-m-d'),$a->employee->first_name.' '.$a->employee->last_name,$a->employee->department->name ?? '-',ucfirst($a->status),$a->late_minutes,$a->overtime_hours])->toArray();
            $columns=['Date','Employee','Department','Status','Late Minutes','Overtime'];
        } elseif ($type==='leaves') {
            $rows=Leave::with(['employee.department'])->where('hotel_id',$hotelId)->get()->map(fn($l)=>[$l->employee->first_name.' '.$l->employee->last_name,$l->employee->department->name ?? '-',$l->leave_type,$l->from_date,$l->to_date,$l->total_days,$l->status])->toArray();
            $columns=['Employee','Department','Type','From','To','Days','Status'];
        } else {
            $rows=Payroll::with(['employee.department'])->where('hotel_id',$hotelId)->get()->map(fn($p)=>[$p->employee->first_name.' '.$p->employee->last_name,$p->employee->department->name ?? '-',$p->month,$p->gross_salary,$p->deductions,$p->net_salary,$p->status])->toArray();
            $columns=['Employee','Department','Month','Gross','Deductions','Net','Status'];
        }
        $pdf=Pdf::loadView('pages.employeeManagement.reports.report-pdf',compact('type','columns','rows'))->setPaper('a4','landscape');
        return $pdf->download($type.'-report-'.now()->format('Ymd-His').'.pdf');
    }
}
