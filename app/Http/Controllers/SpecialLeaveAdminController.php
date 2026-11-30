<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeSpecialLeave;
use App\Models\LeavePeriod;
use App\Services\SpecialLeaveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SpecialLeaveAdminController extends Controller
{
    private function ensureAdmin(): void
    {
        $user = auth()->user();

        abort_unless(
            $user && $user->isAdmin(),
            403,
            'Hanya Admin yang dapat mengatur Cuti Khusus.'
        );
    }

    // =====================================================
    // REKAP CUTI KHUSUS
    // =====================================================
    public function index(Request $request)
    {
        $this->ensureAdmin();

        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePeriod = LeavePeriod::where('is_active', true)->first();

        $requestedPeriodId = $request->query('period_id');

        $period = $requestedPeriodId
            ? $periods->firstWhere('id', (int) $requestedPeriodId)
            : $activePeriod;

        if (!$period) {
            $period = $activePeriod;
        }

        $selectedPeriodId = $period?->id;

        $employees = collect();

        $stats = [
            'total_employees' => 0,
            'total_allowance' => 0,
            'total_used' => 0,
            'total_remaining' => 0,
        ];

        if ($period) {
            $employees = DB::table('employee_special_leaves as esl')
                ->join('employees as e', 'e.id', '=', 'esl.employee_id')
                ->leftJoin('units as u', 'u.id', '=', 'e.unit_id')
                ->leftJoin(
                    'special_leave_transactions as t',
                    't.employee_special_leave_id',
                    '=',
                    'esl.id'
                )
                ->where('esl.leave_period_id', $period->id)
                ->select([
                    'esl.id as entitlement_id',
                    'e.id as employee_id',
                    'e.nama',
                    'e.uid',
                    'e.unit_id',
                    'e.is_active',
                    'u.nama as nama_unit',
                    'esl.allowance_days',
                ])
                ->selectRaw("
                    COALESCE(
                        SUM(
                            CASE
                                WHEN t.type = 'debit' THEN t.days
                                ELSE 0
                            END
                        ),
                        0
                    ) AS total_debit
                ")
                ->selectRaw("
                    COALESCE(
                        SUM(
                            CASE
                                WHEN t.type = 'credit' THEN t.days
                                ELSE 0
                            END
                        ),
                        0
                    ) AS total_credit
                ")
                ->groupBy(
                    'esl.id',
                    'e.id',
                    'e.nama',
                    'e.uid',
                    'e.unit_id',
                    'e.is_active',
                    'u.nama',
                    'esl.allowance_days'
                )
                ->orderBy('e.nama')
                ->get()
                ->map(function ($employee) {
                    $employee->allowance_days = (int) $employee->allowance_days;
                    $employee->total_debit = (int) $employee->total_debit;
                    $employee->total_credit = (int) $employee->total_credit;

                    // Pemakaian bersih setelah pengembalian saldo.
                    $employee->total_used =
                        $employee->total_debit - $employee->total_credit;

                    $employee->remaining =
                        $employee->allowance_days - $employee->total_used;

                    $employee->is_active = (bool) $employee->is_active;

                    return $employee;
                });

            $stats = [
                'total_employees' => $employees->count(),
                'total_allowance' => (int) $employees->sum('allowance_days'),
                'total_used' => (int) $employees->sum('total_used'),
                'total_remaining' => (int) $employees->sum('remaining'),
            ];
        }

        return view(
            'pages.absensi.special-leave-admin',
            compact(
                'period',
                'periods',
                'selectedPeriodId',
                'activePeriod',
                'employees',
                'stats'
            )
        );
    }

    // =====================================================
    // STATISTIK CUTI KHUSUS
    // =====================================================
    public function statistics(Request $request)
    {
        $this->ensureAdmin();

        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePeriod = LeavePeriod::where('is_active', true)->first();

        $requestedPeriodId = $request->query('period_id');

        $period = $requestedPeriodId
            ? $periods->firstWhere('id', (int) $requestedPeriodId)
            : $activePeriod;

        if (!$period) {
            $period = $activePeriod;
        }

        $selectedPeriodId = $period?->id;

        $employees = collect();

        $stats = [
            'total_employees' => 0,
            'total_allowance' => 0,
            'total_used' => 0,
            'total_remaining' => 0,
        ];

        if ($period) {
            $employees = DB::table('employee_special_leaves as esl')
                ->join('employees as e', 'e.id', '=', 'esl.employee_id')
                ->leftJoin('units as u', 'u.id', '=', 'e.unit_id')
                ->leftJoin(
                    'special_leave_transactions as t',
                    't.employee_special_leave_id',
                    '=',
                    'esl.id'
                )
                ->where('esl.leave_period_id', $period->id)
                ->select([
                    'esl.id as entitlement_id',
                    'e.id as employee_id',
                    'e.nama',
                    'e.uid',
                    'e.unit_id',
                    'e.is_active',
                    'u.nama as nama_unit',
                    'esl.allowance_days',
                ])
                ->selectRaw("
                    COALESCE(
                        SUM(
                            CASE
                                WHEN t.type = 'debit' THEN t.days
                                ELSE 0
                            END
                        ),
                        0
                    ) AS total_debit
                ")
                ->selectRaw("
                    COALESCE(
                        SUM(
                            CASE
                                WHEN t.type = 'credit' THEN t.days
                                ELSE 0
                            END
                        ),
                        0
                    ) AS total_credit
                ")
                ->groupBy(
                    'esl.id',
                    'e.id',
                    'e.nama',
                    'e.uid',
                    'e.unit_id',
                    'e.is_active',
                    'u.nama',
                    'esl.allowance_days'
                )
                ->orderBy('e.nama')
                ->get()
                ->map(function ($employee) {
                    $employee->allowance_days = (int) $employee->allowance_days;
                    $employee->total_debit = (int) $employee->total_debit;
                    $employee->total_credit = (int) $employee->total_credit;

                    $employee->total_used =
                        $employee->total_debit - $employee->total_credit;

                    $employee->remaining =
                        $employee->allowance_days - $employee->total_used;

                    $employee->is_active = (bool) $employee->is_active;

                    return $employee;
                });

            $stats = [
                'total_employees' => $employees->count(),
                'total_allowance' => (int) $employees->sum('allowance_days'),
                'total_used' => (int) $employees->sum('total_used'),
                'total_remaining' => (int) $employees->sum('remaining'),
            ];
        }

        return view(
            'pages.absensi.special-leave-statistics',
            compact(
                'period',
                'periods',
                'selectedPeriodId',
                'activePeriod',
                'employees',
                'stats'
            )
        );
    }

    // =====================================================
    // RIWAYAT CUTI KHUSUS PEGAWAI
    // =====================================================
    public function history(Request $request, Employee $employee)
    {
        $this->ensureAdmin();

        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePeriod = LeavePeriod::where('is_active', true)->first();

        $requestedPeriodId = $request->query('period_id');

        $period = $requestedPeriodId
            ? $periods->firstWhere('id', (int) $requestedPeriodId)
            : $activePeriod;

        if (!$period) {
            $period = $activePeriod;
        }

        abort_unless($period, 404, 'Periode Cuti Khusus tidak ditemukan.');

        // Cari hak Cuti Khusus pegawai pada periode terpilih.
        $entitlement = EmployeeSpecialLeave::query()
            ->where('employee_id', $employee->id)
            ->where('leave_period_id', $period->id)
            ->first();

        // Tampilkan seluruh pengajuan, termasuk pending dan rejected.
        // days_deducted hanya tersedia jika transaksi debit benar-benar ada.
        $history = DB::table('attendance_permissions as ap')
            ->leftJoin(
                'special_leave_transactions as t',
                function ($join) {
                    $join->on(
                        't.attendance_permission_id',
                        '=',
                        'ap.id'
                    )->where('t.type', '=', 'debit');
                }
            )
            ->where('ap.employee_id', $employee->id)
            ->where('ap.type', 'Cuti Khusus')
            ->whereDate('ap.date_start', '<=', $period->end_date)
            ->whereDate('ap.date_end', '>=', $period->start_date)
            ->select(
                'ap.id',
                'ap.date_start',
                'ap.date_end',
                'ap.status',
                'ap.approval_note',
                'ap.created_at',
                't.days as days_deducted',
                't.description as transaction_description'
            )
            ->orderByDesc('ap.date_start')
            ->orderByDesc('ap.id')
            ->get();

        $allowance = $entitlement
            ? (int) $entitlement->allowance_days
            : 0;

        $used = 0;
        $credit = 0;

        if ($entitlement) {
            $used = (int) DB::table('special_leave_transactions')
                ->where('employee_special_leave_id', $entitlement->id)
                ->where('type', 'debit')
                ->sum('days');

            $credit = (int) DB::table('special_leave_transactions')
                ->where('employee_special_leave_id', $entitlement->id)
                ->where('type', 'credit')
                ->sum('days');
        }

        $remaining = $allowance - $used + $credit;

        return view(
            'pages.absensi.special-leave-history',
            compact(
                'employee',
                'period',
                'periods',
                'history',
                'allowance',
                'used',
                'credit',
                'remaining',
                'entitlement'
            )
        );
    }
}
