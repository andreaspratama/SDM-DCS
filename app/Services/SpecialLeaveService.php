<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeSpecialLeave;
use App\Models\LeavePeriod;
use App\Models\SpecialLeaveTransaction;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class SpecialLeaveService
{
    public function __construct(
        protected EmployeeScheduleService $scheduleService
    ) {
    }

    /**
     * Mengambil periode tahun ajaran aktif.
     */
    public function activePeriod(): ?LeavePeriod
    {
        return LeavePeriod::where('is_active', true)->first();
    }

    /**
     * Memastikan pegawai aktif memiliki jatah Cuti Khusus.
     */
    public function ensureEntitlement(
        Employee $employee,
        ?LeavePeriod $period = null
    ): ?EmployeeSpecialLeave {
        if (!$employee->is_active) {
            return null;
        }

        $period = $period ?? $this->activePeriod();

        if (!$period) {
            return null;
        }

        return EmployeeSpecialLeave::firstOrCreate(
            [
                'employee_id' => $employee->id,
                'leave_period_id' => $period->id,
            ],
            [
                'allowance_days' => 3,
            ]
        );
    }

    /**
     * Menghitung saldo Cuti Khusus.
     * Saldo = jatah - debit + kredit.
     */
    public function balance(
        EmployeeSpecialLeave $entitlement
    ): int {
        $debit = $entitlement->transactions()
            ->where('type', SpecialLeaveTransaction::TYPE_DEBIT)
            ->sum('days');

        $credit = $entitlement->transactions()
            ->where('type', SpecialLeaveTransaction::TYPE_CREDIT)
            ->sum('days');

        return (int) $entitlement->allowance_days
            - (int) $debit
            + (int) $credit;
    }

    /**
     * Menghitung hari kerja berdasarkan jadwal pegawai.
     */
    public function countWorkingDays(
        Employee $employee,
        string $startDate,
        string $endDate
    ): int {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            return 0;
        }

        $days = 0;

        $date = $start->copy();

        while ($date->lte($end)) {
            $schedule = $this->scheduleService->getSchedule(
                $employee,
                $date->copy()
            );

            if ($schedule) {
                $days++;
            }

            $date->addDay();
        }

        return $days;
    }

    /**
     * Validasi pengajuan Cuti Khusus.
     */
    public function validateRequest(
        Employee $employee,
        string $startDate,
        string $endDate
    ): array {
        if (!$employee->is_active) {
            throw ValidationException::withMessages([
                'type' => 'Pegawai tidak aktif tidak dapat mengajukan Cuti Khusus.',
            ]);
        }

        $period = $this->activePeriod();

        if (!$period) {
            throw ValidationException::withMessages([
                'type' => 'Belum ada periode tahun ajaran yang aktif.',
            ]);
        }

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if (
            $start->lt($period->start_date->copy()->startOfDay()) ||
            $end->gt($period->end_date->copy()->startOfDay()) ||
            $end->lt($start)
        ) {
            throw ValidationException::withMessages([
                'date_start' => 'Tanggal pengajuan harus berada dalam periode tahun ajaran aktif.',
            ]);
        }

        $entitlement = $this->ensureEntitlement(
            $employee,
            $period
        );

        if (!$entitlement) {
            throw ValidationException::withMessages([
                'type' => 'Data hak Cuti Khusus pegawai tidak ditemukan.',
            ]);
        }

        $workingDays = $this->countWorkingDays(
            $employee,
            $startDate,
            $endDate
        );

        if ($workingDays < 1) {
            throw ValidationException::withMessages([
                'date_start' => 'Rentang tanggal yang dipilih tidak memiliki hari kerja berdasarkan jadwal pegawai.',
            ]);
        }

        return [
            'period' => $period,
            'entitlement' => $entitlement,
            'working_days' => $workingDays,
            'balance' => $this->balance($entitlement),
        ];
    }
}
