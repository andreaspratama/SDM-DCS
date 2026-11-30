<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeAnnualLeave;
use App\Models\LeavePeriod;
use App\Services\SpecialLeaveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class AnnualLeaveAdminController extends Controller
{
    
    public function index(Request $request)
    {
        $this->ensureAdmin();

        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePeriod = LeavePeriod::where('is_active', true)->first();

        // Gunakan TA yang dipilih admin.
        // Jika belum memilih, tampilkan TA aktif.
        $selectedPeriodId = $request->query('period_id');

        $period = $selectedPeriodId
            ? $periods->firstWhere('id', (int) $selectedPeriodId)
            : $activePeriod;

        // Jika ID tidak valid, kembali ke TA aktif.
        if (!$period) {
            $period = $activePeriod;
        }

        $selectedPeriodId = $period?->id;

        $employees = Employee::where('is_active', true)
            ->orderBy('nama')
            ->get();

        $eligibilities = $period
            ? EmployeeAnnualLeave::where(
                'leave_period_id',
                $period->id
            )->get()->keyBy('employee_id')
            : collect();

        return view(
            'pages.absensi.annual-leave-admin',
            compact(
                'period',
                'periods',
                'selectedPeriodId',
                'activePeriod',
                'employees',
                'eligibilities'
            )
        );
    }    
    
    public function update(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'period_id' => [
                'required',
                'integer',
                'exists:leave_periods,id',
            ],

            // Pegawai yang berhak mendapat cuti tahunan.
            'employee_ids' => [
                'nullable',
                'array',
            ],
            'employee_ids.*' => [
                'integer',
                'distinct',
                'exists:employees,id',
            ],

            // Pegawai yang tetap bekerja saat libur semester.
            'school_holiday_employee_ids' => [
                'nullable',
                'array',
            ],
            'school_holiday_employee_ids.*' => [
                'integer',
                'distinct',
                'exists:employees,id',
            ],
        ]);

        $period = LeavePeriod::findOrFail($validated['period_id']);

        $employeeIds = collect($validated['employee_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $schoolHolidayEmployeeIds = collect(
            $validated['school_holiday_employee_ids'] ?? []
        )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        DB::transaction(function () use (
            $period,
            $employeeIds,
            $schoolHolidayEmployeeIds
        ) {

            // =============================================
            // 1. RESET HAK CUTI TAHUNAN
            // Hanya periode yang sedang diedit.
            // =============================================

            EmployeeAnnualLeave::where(
                'leave_period_id',
                $period->id
            )->update([
                'is_eligible' => false,
            ]);

            // =============================================
            // 2. RESET STATUS BEKERJA SAAT LIBUR SEMESTER
            // =============================================

            EmployeeAnnualLeave::where(
                'leave_period_id',
                $period->id
            )->update([
                'works_during_school_holidays' => false,
            ]);

            // =============================================
            // 3. AKTIFKAN HAK CUTI PEGAWAI TERPILIH
            // =============================================

            foreach ($employeeIds as $employeeId) {

                $employee = Employee::where('is_active', true)
                    ->find($employeeId);

                if (!$employee) {
                    continue;
                }

                EmployeeAnnualLeave::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'leave_period_id' => $period->id,
                    ],
                    [
                        'allowance_days' => 17,
                        'is_eligible' => true,
                    ]
                );
            }

            // =============================================
            // 4. AKTIFKAN PENGATURAN PEGAWAI BEKERJA
            // SAAT LIBUR SEMESTER
            // =============================================

            foreach ($schoolHolidayEmployeeIds as $employeeId) {

                $employee = Employee::where('is_active', true)
                    ->find($employeeId);

                if (!$employee) {
                    continue;
                }

                EmployeeAnnualLeave::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'leave_period_id' => $period->id,
                    ],
                    [
                        'allowance_days' => 17,
                        'works_during_school_holidays' => true,
                    ]
                );
            }
        });

        return redirect()
            ->route('annualLeaveAdmin.index', [
                'period_id' => $period->id,
            ])
            ->with(
                'success',
                'Pengaturan hak cuti dan jadwal kerja libur semester untuk ' .
                $period->name .
                ' berhasil disimpan.'
            );
    }

    public function periods()
    {
        $this->ensureAdmin();

        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        return view(
            'pages.absensi.annual-leave-periods',
            compact('periods')
        );
    }

    public function storePeriod(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                'unique:leave_periods,name',
            ],
            'start_date' => [
                'required',
                'date',
            ],
            'end_date' => [
                'required',
                'date',
                'after_or_equal:start_date',
            ],
        ], [
            'name.required' => 'Nama tahun ajaran wajib diisi.',
            'name.unique' => 'Nama tahun ajaran tersebut sudah terdaftar.',
            'name.max' => 'Nama tahun ajaran maksimal 50 karakter.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
        ]);

        // Cegah periode tahun ajaran yang tanggalnya tumpang tindih.
        $overlap = LeavePeriod::query()
            ->whereDate('start_date', '<=', $validated['end_date'])
            ->whereDate('end_date', '>=', $validated['start_date'])
            ->exists();

        if ($overlap) {
            return back()
                ->withInput()
                ->withErrors([
                    'start_date' => 'Rentang tanggal bertumpang tindih dengan periode tahun ajaran yang sudah ada.',
                ]);
        }

        // Periode baru selalu dibuat nonaktif.
        LeavePeriod::create([
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'is_active' => false,
        ]);

        return redirect()
            ->route('annualLeaveAdmin.periods')
            ->with(
                'success',
                'Tahun ajaran berhasil dibuat. Periode belum aktif; aktifkan saat sudah siap digunakan.'
            );
    }
    
    public function activatePeriod(
        LeavePeriod $period,
        SpecialLeaveService $specialLeaveService
    ) {
        $this->ensureAdmin();

        DB::transaction(function () use (
            $period,
            $specialLeaveService
        ) {
            // Kunci periode yang akan diaktifkan.
            $target = LeavePeriod::query()
                ->whereKey($period->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Pastikan hanya satu periode yang aktif.
            LeavePeriod::query()
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $target->update([
                'is_active' => true,
            ]);

            // Berikan jatah Cuti Khusus kepada seluruh pegawai aktif.
            Employee::query()
                ->where('is_active', true)
                ->chunkById(200, function ($employees) use (
                    $target,
                    $specialLeaveService
                ) {
                    foreach ($employees as $employee) {
                        $specialLeaveService->ensureEntitlement(
                            $employee,
                            $target
                        );
                    }
                });
        });

        return redirect()
            ->route('annualLeaveAdmin.periods')
            ->with(
                'success',
                'Periode ' . $period->name .
                ' berhasil diaktifkan. Jatah Cuti Khusus pegawai aktif juga telah disiapkan.'
            );
    }

    public function history(Request $request, Employee $employee)
    {
        $this->ensureAdmin();

        // Ambil seluruh periode, baik aktif maupun tidak aktif.
        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePeriod = LeavePeriod::where('is_active', true)->first();

        // Tentukan periode berdasarkan pilihan pengguna.
        $requestedPeriodId = $request->query('period_id');

        $period = $requestedPeriodId
            ? $periods->firstWhere('id', (int) $requestedPeriodId)
            : $activePeriod;

        if (!$period) {
            $period = $activePeriod;
        }

        abort_unless($period, 404, 'Periode cuti tidak ditemukan.');

        // Cari hak cuti pegawai pada periode terpilih.
        // Jika belum ada, halaman tetap dapat dibuka.
        $entitlement = EmployeeAnnualLeave::where('employee_id', $employee->id)
            ->where('leave_period_id', $period->id)
            ->first();

        // Ambil riwayat pengajuan Cuti Tahunan pada periode tersebut.
        $history = DB::table('attendance_permissions as ap')
            ->leftJoin(
                'annual_leave_transactions as t',
                function ($join) {
                    $join->on('t.attendance_permission_id', '=', 'ap.id')
                        ->where('t.type', '=', 'debit');
                }
            )
            ->where('ap.employee_id', $employee->id)
            ->where('ap.type', 'Cuti Tahunan')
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

        // Jika belum ada data hak cuti, gunakan nilai awal 0.
        $allowance = $entitlement
            ? (int) $entitlement->allowance_days
            : 0;

        $used = 0;
        $credit = 0;

        // Hitung transaksi hanya jika data hak cuti tersedia.
        if ($entitlement) {
            $used = (int) DB::table('annual_leave_transactions')
                ->where('employee_annual_leave_id', $entitlement->id)
                ->where('type', 'debit')
                ->sum('days');

            $credit = (int) DB::table('annual_leave_transactions')
                ->where('employee_annual_leave_id', $entitlement->id)
                ->where('type', 'credit')
                ->sum('days');
        }

        $remaining = $allowance - $used + $credit;

        return view(
            'pages.absensi.annual-leave-history',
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

    private function ensureAdmin(): void
    {
        $user = auth()->user();

        abort_unless(
            $user && $user->isAdmin(),
            403,
            'Hanya Admin yang dapat mengatur Cuti Tahunan.'
        );
    }

    
    public function statistics(Request $request)
    {
        $this->ensureAdmin();

        // Ambil semua periode, termasuk tahun ajaran lama.
        $periods = LeavePeriod::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePeriod = LeavePeriod::where('is_active', true)->first();

        // Periode dari dropdown, atau periode aktif jika belum dipilih.
        $requestedPeriodId = $request->query('period_id');

        $period = $requestedPeriodId
            ? $periods->firstWhere('id', (int) $requestedPeriodId)
            : $activePeriod;

        // Jika periode yang diminta tidak valid, gunakan periode aktif.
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
            $employees = DB::table('employee_annual_leaves as ea')
                ->join('employees as e', 'e.id', '=', 'ea.employee_id')

                // Ambil nama unit pegawai
                ->leftJoin('units as u', 'u.id', '=', 'e.unit_id')

                ->leftJoin(
                    'annual_leave_transactions as t',
                    't.employee_annual_leave_id',
                    '=',
                    'ea.id'
                )
                ->where('ea.leave_period_id', $period->id)
                ->where('ea.is_eligible', true)
                ->select(
                    'ea.id as eligibility_id',
                    'e.id as employee_id',
                    'e.nama',
                    'e.uid',
                    'e.unit_id',
                    'u.nama as nama_unit',
                    'ea.allowance_days'
                )
                ->selectRaw("
                    COALESCE(SUM(
                        CASE
                            WHEN t.type = 'debit' THEN t.days
                            WHEN t.type = 'credit' THEN -t.days
                            ELSE 0
                        END
                    ), 0) AS total_used
                ")
                ->groupBy(
                    'ea.id',
                    'e.id',
                    'e.nama',
                    'e.uid',
                    'e.unit_id',
                    'u.nama',
                    'ea.allowance_days'
                )
                ->orderBy('e.nama')
                ->get()
                ->map(function ($employee) {
                    $employee->allowance_days = (int) $employee->allowance_days;
                    $employee->total_used = (int) $employee->total_used;

                    $employee->remaining = $employee->allowance_days
                        - $employee->total_used;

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
            'pages.absensi.annual-leave-statistics',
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

    public function isSchoolHoliday(
        Employee $employee,
        $tanggal
    ): bool {

        $date = Carbon::parse($tanggal)->toDateString();

        $unitId = $this->employeeUnitService->getUnitId(
            $employee,
            $date
        );

        $calendar = $this->workCalendar->getCalendar(
            $date,
            $unitId
        );

        return $calendar !== null
            && $calendar->type === 'libur_gk'
            && !(bool) $calendar->is_workday;
    }
}