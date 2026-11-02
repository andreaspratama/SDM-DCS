<?php

namespace App\Services;

use App\Models\Employee;
use Carbon\Carbon;

class EmployeeScheduleService
{
    protected WorkCalendarService $workCalendar;
    protected EmployeeUnitService $employeeUnitService;

    public function __construct(
        WorkCalendarService $workCalendar,
        EmployeeUnitService $employeeUnitService
    ) {
        $this->workCalendar = $workCalendar;
        $this->employeeUnitService = $employeeUnitService;
    }


    public function getSchedule(
        Employee $employee,
        $tanggal,
        bool $allowSchoolHoliday = false
    ): ?array {

        // =====================================================
        // NORMALISASI TANGGAL
        // =====================================================
        $date = Carbon::parse($tanggal)->toDateString();

        // =====================================================
        // UNIT PEGAWAI PADA TANGGAL TERSEBUT
        // =====================================================
        $unitId =
            $this->employeeUnitService
                ->getUnitId(
                    $employee,
                    $date
                );

        // =====================================================
        // KALDIK
        // =====================================================

        $calendar = $this->workCalendar->getCalendar(
            $date,
            $unitId
        );

        $calendarStatus = $calendar
            ? (bool) $calendar->is_workday
            : null;

        // =====================================================
        // IZIN KHUSUS UNTUK PERHITUNGAN CUTI
        // =====================================================

        // Hanya libur semester libur_gk yang boleh
        // dilewati oleh pegawai dengan pengaturan khusus.

        $isSchoolHoliday = (
            $calendarStatus === false
            && $calendar
            && $calendar->type === 'libur_gk'
        );

        // Jika kalender menyatakan libur:
        // - Rekap absensi tetap menolak hari tersebut.
        // - Perhitungan cuti boleh melewatinya hanya
        //   jika pengaturan pegawai mengizinkan.

        if (
            $calendarStatus === false
            && !(
                $allowSchoolHoliday
                && $isSchoolHoliday
            )
        ) {
            return null;
        }

        $tanggalCarbon =
            Carbon::parse($date);

        // =====================================================
        // 1. JADWAL KHUSUS PEGAWAI
        //
        // Sudah eager-loaded oleh controller
        // =====================================================
        $specialSchedule =
            $employee
                ->employeeWorkSchedules
                ->filter(function ($schedule) use ($date) {

                    return
                        $schedule->tanggal_mulai
                            ->toDateString()
                        <= $date

                        &&

                        $schedule->tanggal_selesai
                            ->toDateString()
                        >= $date;
                })
                ->sortByDesc('id')
                ->first();

        if ($specialSchedule) {

            $day =
                $specialSchedule
                    ->days
                    ->firstWhere(
                        'hari',
                        $tanggalCarbon->dayOfWeekIso
                    );

            if (
                !$day
                ||
                $day->is_libur
            ) {
                return null;
            }

            return [
                'jam_masuk' =>
                    $day->jam_masuk,

                'jam_pulang' =>
                    $day->jam_pulang,

                'sumber' =>
                    'khusus',

                'schedule_id' =>
                    $specialSchedule->id,

                'is_school_holiday' => 
                    $isSchoolHoliday,
            ];
        }

        // =====================================================
        // 2. JADWAL BERDASARKAN HISTORI UNIT
        //
        // Sudah eager-loaded
        // =====================================================
        $history =
            $employee
                ->unitHistories
                ->filter(function ($history) use ($date) {

                    return
                        $history->tanggal_mulai
                            ->toDateString()
                        <= $date

                        &&

                        (
                            is_null(
                                $history->tanggal_selesai
                            )

                            ||

                            $history->tanggal_selesai
                                ->toDateString()
                            >= $date
                        );
                })
                ->sortByDesc(
                    'tanggal_mulai'
                )
                ->first();

        // =====================================================
        // 3. JADWAL DASAR
        // =====================================================
        $baseSchedule =
            $history?->workSchedule
            ?: $employee->workSchedule;

        if (!$baseSchedule) {
            return null;
        }

        $day =
            $baseSchedule
                ->days
                ->firstWhere(
                    'hari',
                    $tanggalCarbon->dayOfWeekIso
                );

        if (
            !$day
            ||
            $day->is_libur
        ) {
            return null;
        }

        return [
            'jam_masuk' =>
                $day->jam_masuk,

            'jam_pulang' =>
                $day->jam_pulang,

            'sumber' =>
                $history
                    ? 'histori'
                    : 'dasar',

            'schedule_id' =>
                $baseSchedule->id,
        ];
    }

    /**
     * Memeriksa apakah tanggal merupakan libur semester.
     *
     * Hanya kalender dengan:
     * is_workday = false
     * type = libur_gk
     */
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
            && $calendar->is_workday === false;
    }
}