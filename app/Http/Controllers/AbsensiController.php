<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\UnitFormToken;
use App\Models\AttendanceLog;
use App\Models\AttendanceActivity;
use App\Models\AttendancePermission;
use Carbon\CarbonPeriod;
use Carbon\Carbon;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\DB;
use App\Services\EmployeeScheduleService;
use App\Services\ApprovalResolverService;
use App\Services\AttendanceFileImportService;
use App\Services\WorkCalendarService;
use App\Services\EmployeeUnitService;
use App\Services\AnnualLeaveService;
use App\Services\SpecialLeaveService;

class AbsensiController extends Controller
{
    private function hitungSummary($employee, $start, $end)
    {
        $period = \Carbon\CarbonPeriod::create($start, $end);

        $summary = [
            'hadir' => 0,
            'izin' => 0,
            'telat' => 0,
            'total_menit_telat' => 0,
            'pulang_cepat' => 0,
            'total_menit_pulang_cepat' => 0,
            'tanpa_keterangan' => 0,
            'keluar_tanpa_izin' => 0,
            'total_menit' => 0,
        ];

        foreach ($period as $date) {

            if ($date->isWeekend()) continue;

            $tanggal = $date->toDateString();

            $att = Attendance::where('employee_id', $employee->id)
                ->whereDate('date', $tanggal)
                ->first();

            $izin = AttendancePermission::where('employee_id', $employee->id)
                ->whereDate('date_start', '<=', $tanggal)
                ->whereDate('date_end', '>=', $tanggal)
                ->get();

            $izinCount = $izin->count();

            $jamMasuk = optional($att)->check_in;
            $jamPulang = optional($att)->check_out;

            $jamMasukStandar = optional($employee->workSchedule)->jam_masuk ?? '07:30:00';
            $jamPulangStandar = optional($employee->workSchedule)->jam_pulang ?? '15:30:00';

            if ($att) {

                $summary['hadir']++;

                if ($jamMasuk && $jamMasuk > $jamMasukStandar) {
                    $summary['telat']++;
                }

                if ($jamPulang && $jamPulang < $jamPulangStandar) {
                    $summary['pulang_cepat']++;
                }

                if ($izinCount > 0) {
                    $summary['izin']++;
                } else {
                    if (
                        ($jamMasuk && $jamMasuk > $jamMasukStandar) ||
                        ($jamPulang && $jamPulang < $jamPulangStandar)
                    ) {
                        $summary['keluar_tanpa_izin']++;
                    }
                }

                if ($jamMasuk && $jamPulang) {
                    $jamStart = \Carbon\Carbon::parse($jamMasuk);
                    $jamEnd   = \Carbon\Carbon::parse($jamPulang);

                    if ($jamEnd->gt($jamStart)) {
                        $summary['total_menit'] += $jamStart->diffInMinutes($jamEnd);
                    }
                }

            } else {

                if ($izinCount > 0) {
                    $summary['izin']++;
                } else {
                    $summary['tanpa_keterangan']++;
                }
            }
        }

        return $summary;
    }

    private function getKepalaSekolahUnitId(): ?int
    {
        $user = auth()->user();

        if (
            !$user
            ||
            !$user->employee_id
        ) {
            return null;
        }

        $employeeLogin = Employee::select(
                'id',
                'unit_id',
                'role'
            )
            ->find(
                $user->employee_id
            );

        if (
            !$employeeLogin
            ||
            $employeeLogin->role !== 'Kepala Sekolah'
            ||
            !$employeeLogin->unit_id
        ) {
            return null;
        }

        return (int) $employeeLogin->unit_id;
    }

    private function abortIfKepalaBidang(): void
    {
        $user = auth()->user();

        if (
            !$user
            ||
            !$user->employee_id
        ) {
            return;
        }

        $employeeRole = Employee::where(
                'id',
                $user->employee_id
            )
            ->value('role');

        if ($employeeRole === 'Kepala Bidang') {

            abort(
                403,
                'Kepala Bidang tidak memiliki akses ke Rekap Absensi.'
            );
        }
    }

    public function datatable(
        Request $request,
        EmployeeScheduleService $scheduleService,
        WorkCalendarService $calendarService
    ) {
        $this->abortIfKepalaBidang();

        try {

            // =====================================================
            // RANGE TANGGAL
            // =====================================================
            $startDate =
                $request->start_date
                ?: Attendance::min('date');

            $endDate =
                $request->end_date
                ?: Attendance::max('date');

            if (!$startDate || !$endDate) {
                return DataTables::of([])
                    ->make(true);
            }

            $startDate =
                \Carbon\Carbon::parse(
                    $startDate
                )->startOfDay();

            $endDate =
                \Carbon\Carbon::parse(
                    $endDate
                )->startOfDay();

            // Jangan pernah menghitung tanggal masa depan
            $today =
                \Carbon\Carbon::today();

            if ($endDate->gt($today)) {
                $endDate = $today;
            }

            if ($startDate->gt($endDate)) {
                return DataTables::of([])
                    ->make(true);
            }

            $startDateString =
                $startDate->toDateString();

            $endDateString =
                $endDate->toDateString();


            // =====================================================
            // PERIOD DIBUAT SEKALI
            // =====================================================
            $period =
                \Carbon\CarbonPeriod::create(
                    $startDate,
                    $endDate
                )->toArray();


            // =====================================================
            // EMPLOYEE + SEMUA RELASI YANG DIPERLUKAN
            // =====================================================
            $employeesQuery =
                Employee::with([
                    'workSchedule.days',
                    'employeeWorkSchedules.days',
                    'unitHistories.workSchedule.days',
                ]);


            // =====================================================
            // FILTER UNIT BERDASARKAN PERIODE HISTORI
            // =====================================================
            $applyUnitPeriodFilter =
                function (
                    $query,
                    $unitId
                ) use (
                    $startDateString,
                    $endDateString
                ) {

                    $query->where(function ($q) use (
                        $unitId,
                        $startDateString,
                        $endDateString
                    ) {

                        // Pegawai dengan histori unit
                        $q->whereHas(
                            'unitHistories',
                            function ($history) use (
                                $unitId,
                                $startDateString,
                                $endDateString
                            ) {

                                $history
                                    ->where(
                                        'unit_id',
                                        $unitId
                                    )
                                    ->whereDate(
                                        'tanggal_mulai',
                                        '<=',
                                        $endDateString
                                    )
                                    ->where(function ($period) use (
                                        $startDateString
                                    ) {

                                        $period
                                            ->whereNull(
                                                'tanggal_selesai'
                                            )
                                            ->orWhereDate(
                                                'tanggal_selesai',
                                                '>=',
                                                $startDateString
                                            );
                                    });
                            }
                        )

                        // Pegawai lama tanpa histori
                        ->orWhere(function ($legacy) use (
                            $unitId
                        ) {

                            $legacy
                                ->whereDoesntHave(
                                    'unitHistories'
                                )
                                ->where(
                                    'unit_id',
                                    $unitId
                                );
                        });
                    });
                };


            // =====================================================
            // SECURITY UNIT
            // =====================================================
            $user =
                auth()->user();

            $kepsekUnitId =
                $this->getKepalaSekolahUnitId();

            $isTU =
                $user
                && method_exists(
                    $user,
                    'isTU'
                )
                && $user->isTU();

            $tuUnitId =
                $isTU
                    ? $user->unit_id
                    : null;

            if (
                $isTU
                &&
                !$tuUnitId
            ) {

                abort(
                    403,
                    'Akun TU belum memiliki unit.'
                );
            }


            // =====================================================
            // UNIT TERKUNCI
            // =====================================================
            $lockedUnitId =
                $isTU
                    ? (int) $tuUnitId
                    : (
                        $kepsekUnitId !== null
                            ? (int) $kepsekUnitId
                            : null
                    );


            // =====================================================
            // FILTER UNIT FINAL
            // Hitung SEKALI saja
            // =====================================================
            $filterUnitId =
                $lockedUnitId !== null
                    ? $lockedUnitId
                    : (
                        $request->filled('unit_id')
                            ? (int) $request->unit_id
                            : null
                    );


            // =====================================================
            // APPLY FILTER EMPLOYEE
            // =====================================================
            if ($filterUnitId !== null) {

                $applyUnitPeriodFilter(
                    $employeesQuery,
                    $filterUnitId
                );
            }


            $employees =
                $employeesQuery->get();


            // =====================================================
            // ATTENDANCE
            //
            // Group langsung berdasarkan employee + tanggal
            // =====================================================
            $attendances =
                Attendance::with([
                    'activities'
                ])
                ->whereBetween(
                    'date',
                    [
                        $startDateString,
                        $endDateString
                    ]
                )
                ->get()
                ->groupBy(function ($item) {

                    return
                        $item->employee_id
                        . '_'
                        . \Carbon\Carbon::parse(
                            $item->date
                        )->toDateString();
                });


            // =====================================================
            // IZIN APPROVED
            // =====================================================
            $allIzin =
                AttendancePermission::where(
                    'date_start',
                    '<=',
                    $endDateString
                )
                ->where(
                    'date_end',
                    '>=',
                    $startDateString
                )
                ->where(
                    'status',
                    AttendancePermission::STATUS_APPROVED
                )
                ->get();


            // =====================================================
            // GROUP IZIN BERDASARKAN EMPLOYEE
            //
            // Supaya tidak filter seluruh izin setiap tanggal.
            // =====================================================
            $izinByEmployee =
                $allIzin
                    ->groupBy('employee_id');

            // =====================================================
            // KLASIFIKASI IZIN SEHARI PENUH
            // =====================================================
            $isFullDayPermission = function ($permission) {

                $type = $permission->type;

                // Izin yang memang bersifat sehari penuh
                $fullDayTypes = [
                    'Izin Tidak Masuk',
                    'Sakit',
                    'Cuti Tahunan',
                    'Cuti Khusus',
                    'Pernikahan Pegawai',
                    'Pernikahan Anak Pegawai',
                    'Istri Pegawai Melahirkan / Gugur Kandungan',
                    'Suami/istri/anak/orangtua/mertua Pegawai masuk RS',
                ];

                if (in_array($type, $fullDayTypes, true)) {
                    return true;
                }

                // Izin Lainnya:
                // Tanpa jam = sehari penuh
                // Ada jam = izin parsial
                if ($type === 'Izin Lainnya') {
                    return empty($permission->time_start)
                        && empty($permission->time_end);
                }

                // Pergi Dinas berdasarkan mode
                if ($type === 'Pergi Dinas') {
                    return in_array(
                        $permission->dinas_mode,
                        ['sehari', 'beberapa_hari'],
                        true
                    );
                }

                // Izin Keluar Sementara, Terlambat,
                // dan Pulang Awal bukan izin sehari penuh.
                return false;
            };

            // =====================================================
            // CACHE
            // =====================================================
            $unitCache = [];

            $scheduleCache = [];

            $calendarCache = [];


            $result = [];


            // =====================================================
            // LOOP EMPLOYEE
            // =====================================================
            foreach ($employees as $emp) {

                $summary = [

                    'total_hari_kerja' => 0,

                    'hadir' => 0,

                    'izin' => 0,

                    'telat' => 0,

                    'total_menit_telat' => 0,

                    'pulang_cepat' => 0,

                    'total_menit_pulang_cepat' => 0,

                    'tanpa_keterangan' => 0,

                    'keluar_tanpa_izin' => 0,

                    'total_menit_keluar_tanpa_izin' => 0,

                    'total_menit' => 0,

                    'tidak_masuk' => 0,

                    'hari_kerja_khusus' => 0,
                ];


                // =================================================
                // LOOP TANGGAL
                // =================================================
                foreach ($period as $date) {

                    $tanggal =
                        $date->toDateString();


                    // =================================================
                    // MASA AKTIF PEGAWAI
                    // =================================================
                    if (
                        $emp->tanggal_masuk
                        &&
                        $tanggal <
                        $emp->tanggal_masuk->toDateString()
                    ) {
                        continue;
                    }

                    if (
                        $emp->tanggal_keluar
                        &&
                        $tanggal >
                        $emp->tanggal_keluar->toDateString()
                    ) {
                        continue;
                    }


                    // =================================================
                    // UNIT PEGAWAI PADA TANGGAL
                    // =================================================
                    $unitCacheKey =
                        $emp->id
                        . '_'
                        . $tanggal;

                    if (
                        !array_key_exists(
                            $unitCacheKey,
                            $unitCache
                        )
                    ) {

                        $history =
                            $emp->unitHistories
                                ->filter(
                                    function ($history) use (
                                        $tanggal
                                    ) {

                                        return
                                            $history
                                                ->tanggal_mulai
                                                ->toDateString()
                                            <=
                                            $tanggal

                                            &&

                                            (
                                                is_null(
                                                    $history
                                                        ->tanggal_selesai
                                                )

                                                ||

                                                $history
                                                    ->tanggal_selesai
                                                    ->toDateString()
                                                >=
                                                $tanggal
                                            );
                                    }
                                )
                                ->sortByDesc(
                                    'tanggal_mulai'
                                )
                                ->first();


                        $unitCache[
                            $unitCacheKey
                        ] =
                            $history
                                ? (int) $history->unit_id
                                : (
                                    $emp->unit_id
                                        ? (int) $emp->unit_id
                                        : null
                                );
                    }


                    $unitIdPadaTanggal =
                        $unitCache[
                            $unitCacheKey
                        ];


                    // =================================================
                    // FILTER UNIT PER TANGGAL
                    // =================================================
                    if (
                        $filterUnitId !== null
                        &&
                        (int) $unitIdPadaTanggal
                        !== (int) $filterUnitId
                    ) {
                        continue;
                    }


                    // =================================================
                    // KALDIK
                    // =================================================
                    $calendarCacheKey =
                        ($unitIdPadaTanggal ?: 0)
                        . '_'
                        . $tanggal;


                    if (
                        !array_key_exists(
                            $calendarCacheKey,
                            $calendarCache
                        )
                    ) {

                        $calendarCache[
                            $calendarCacheKey
                        ] =
                            $calendarService->getCalendar(
                                $tanggal,
                                $unitIdPadaTanggal
                            );
                    }


                    $calendar =
                        $calendarCache[
                            $calendarCacheKey
                        ];


                    // =================================================
                    // JADWAL
                    // =================================================
                    $scheduleCacheKey =
                        $emp->id
                        . '_'
                        . $tanggal;


                    if (
                        !array_key_exists(
                            $scheduleCacheKey,
                            $scheduleCache
                        )
                    ) {

                        $scheduleCache[
                            $scheduleCacheKey
                        ] =
                            $scheduleService->getSchedule(
                                $emp,
                                $tanggal
                            );
                    }


                    $jadwal =
                        $scheduleCache[
                            $scheduleCacheKey
                        ];


                    // =================================================
                    // BUKAN HARI KERJA
                    // =================================================
                    if (!$jadwal) {
                        continue;
                    }


                    // =================================================
                    // HARI KERJA KHUSUS
                    // =================================================
                    $isHariKerjaKhusus =
                        $calendar
                        &&
                        (bool) $calendar->is_workday
                        &&
                        $calendar->type
                            === 'hari_kerja_khusus';


                    // =================================================
                    // TOTAL HARI KERJA
                    // =================================================
                    $summary[
                        'total_hari_kerja'
                    ]++;


                    // =================================================
                    // ATTENDANCE
                    // =================================================
                    $key =
                        $emp->id
                        . '_'
                        . $tanggal;

                    $att =
                        $attendances
                            ->get($key)
                            ?->first();


                    // =================================================
                    // IZIN HARI INI
                    //
                    // Hanya ambil izin milik employee ini.
                    // =================================================
                    $izinHari =
                        ($izinByEmployee->get(
                            $emp->id
                        ) ?? collect())
                        ->filter(
                            function ($izin) use (
                                $tanggal
                            ) {

                                return
                                    $tanggal
                                        >=
                                        \Carbon\Carbon::parse(
                                            $izin->date_start
                                        )->toDateString()

                                    &&

                                    $tanggal
                                        <=
                                        \Carbon\Carbon::parse(
                                            $izin->date_end
                                        )->toDateString();
                            }
                        )
                        ->values();


                    // Hanya izin sehari penuh yang dihitung
                    $izinPenuhHari =
                        $izinHari->filter(
                            function ($permission) use (
                                $isFullDayPermission
                            ) {
                                return $isFullDayPermission($permission);
                            }
                        );

                    $izinCount =
                        $izinPenuhHari->count();


                    // =================================================
                    // TIDAK ADA ABSENSI
                    // =================================================
                    if (!$att) {

                        if ($isHariKerjaKhusus) {

                            // Aturan lama tetap dipertahankan:
                            // Hari Kerja Khusus tetap dianggap hadir.
                            $summary['hadir']++;

                            $summary['hari_kerja_khusus']++;

                        } else {

                            // Semua ketidakhadiran dihitung
                            $summary['tidak_masuk']++;

                            if ($izinCount > 0) {

                                // Ada izin sehari penuh
                                $summary['izin']++;

                            } else {

                                // Tidak ada izin sehari penuh
                                $summary['tanpa_keterangan']++;
                            }
                        }

                        continue;
                    }

                    // =================================================
                    // HARI KERJA KHUSUS DENGAN ABSENSI
                    // Tidak dihitung sebagai terlambat/pulang cepat reguler.
                    // =================================================
                    if ($isHariKerjaKhusus) {

                        $summary['hadir']++;

                        $summary['hari_kerja_khusus']++;

                        continue;
                    }


                    // =================================================
                    // ADA ABSENSI REGULER
                    // =================================================
                    $summary['hadir']++;

                    $jamMasuk =
                        $att->check_in;

                    $jamPulang =
                        $att->check_out;


                    $masukFix =
                        $jamMasuk
                            ? \Carbon\Carbon::parse(
                                $tanggal
                                . ' '
                                . $jamMasuk
                            )
                            : null;


                    $pulangFix =
                        $jamPulang
                            ? \Carbon\Carbon::parse(
                                $tanggal
                                . ' '
                                . $jamPulang
                            )
                            : null;


                    // =================================================
                    // JAM STANDAR
                    // =================================================
                    $jamMasukStandar =
                        $jadwal['jam_masuk']
                        ?? null;

                    $jamPulangStandar =
                        $jadwal['jam_pulang']
                        ?? null;


                    if (
                        !$jamMasukStandar
                        ||
                        !$jamPulangStandar
                    ) {
                        continue;
                    }


                    $standarMasuk =
                        \Carbon\Carbon::parse(
                            $tanggal
                            . ' '
                            . $jamMasukStandar
                        );


                    $standarPulang =
                        \Carbon\Carbon::parse(
                            $tanggal
                            . ' '
                            . $jamPulangStandar
                        );


                    // =================================================
                    // IZIN TERLAMBAT
                    // =================================================
                    $izinTerlambat =
                        $izinHari->first(
                            function ($permission) {

                                return
                                    $permission->type
                                        === 'Izin Terlambat'
                                    &&
                                    $permission->time_start;
                            }
                        );


                    // =================================================
                    // TERLAMBAT
                    // =================================================
                    if (
                        $masukFix
                        &&
                        $masukFix->gt(
                            $standarMasuk
                        )
                    ) {

                        $telat = true;

                        $selisihDetik = $standarMasuk->diffInSeconds($masukFix);

                        $menitTelat = (int) ceil($selisihDetik / 60);

                        if ($izinTerlambat) {

                            $jamIzinDatang =
                                \Carbon\Carbon::parse(
                                    $tanggal
                                    . ' '
                                    . $izinTerlambat
                                        ->time_start
                                );


                            $batasIzinDatang =
                                $jamIzinDatang
                                    ->copy()
                                    ->addMinutes(5);


                            if (
                                $masukFix->lte(
                                    $batasIzinDatang
                                )
                            ) {

                                $telat = false;

                                $menitTelat = 0;

                            } else {

                                $selisihDetik = $batasIzinDatang->diffInSeconds($masukFix);

                                $menitTelat = (int) ceil($selisihDetik / 60);
                            }
                        }


                        if (
                            $telat
                            &&
                            $menitTelat > 0
                        ) {

                            $summary['telat']++;

                            $summary[
                                'total_menit_telat'
                            ] +=
                                $menitTelat;
                        }
                    }


                    // =================================================
                    // IZIN PULANG AWAL
                    // =================================================
                    // $izinPulangAwal =
                    //     $izinHari->first(
                    //         function ($permission) {

                    //             return
                    //                 $permission->type
                    //                     === 'Izin Pulang Awal'
                    //                 &&
                    //                 $permission->time_start;
                    //         }
                    //     );


                    // =================================================
                    // PULANG CEPAT
                    // =================================================
                    // if (
                    //     $pulangFix
                    //     &&
                    //     $pulangFix->lt(
                    //         $standarPulang
                    //     )
                    // ) {

                    //     $pulangCepat = true;

                    //     $menitPulangCepat =
                    //         (int) $pulangFix
                    //             ->diffInMinutes(
                    //                 $standarPulang
                    //             );


                    //     if ($izinPulangAwal) {

                    //         $jamIzinPulang =
                    //             \Carbon\Carbon::parse(
                    //                 $tanggal
                    //                 . ' '
                    //                 . $izinPulangAwal
                    //                     ->time_start
                    //             );


                    //         $batasIzinPulang =
                    //             $jamIzinPulang
                    //                 ->copy()
                    //                 ->subMinutes(5);


                    //         if (
                    //             $pulangFix->gte(
                    //                 $batasIzinPulang
                    //             )
                    //         ) {

                    //             $pulangCepat = false;

                    //             $menitPulangCepat = 0;

                    //         } else {

                    //             $menitPulangCepat =
                    //                 (int) $pulangFix
                    //                     ->diffInMinutes(
                    //                         $jamIzinPulang
                    //                     );
                    //         }
                    //     }


                    //     if (
                    //         $pulangCepat
                    //         &&
                    //         $menitPulangCepat > 0
                    //     ) {

                    //         $summary[
                    //             'pulang_cepat'
                    //         ]++;

                    //         $summary[
                    //             'total_menit_pulang_cepat'
                    //         ] +=
                    //             $menitPulangCepat;
                    //     }
                    // }

                    // CODE BARU YANG TERPASANG

                    // =================================================
                    // PULANG CEPAT
                    // Selalu dihitung berdasarkan jam pulang aktual
                    // meskipun pegawai memiliki izin pulang awal.
                    // =================================================
                    if (
                        $pulangFix
                        &&
                        $pulangFix->lt($standarPulang)
                    ) {

                        $menitPulangCepat =
                            (int) $pulangFix->diffInMinutes(
                                $standarPulang
                            );

                        if ($menitPulangCepat > 0) {

                            $summary['pulang_cepat']++;

                            $summary['total_menit_pulang_cepat'] +=
                                $menitPulangCepat;
                        }
                    }

                    // =================================================
                    // IZIN
                    // =================================================
                    // if ($izinCount > 0) {
                    //     $summary['izin']++;
                    // }


                    // =================================================
                    // ACTIVITIES
                    // =================================================
                    $activities =
                        $att->activities
                            ->sortBy('time')
                            ->values();


                    // =================================================
                    // KELUAR TANPA IZIN
                    // =================================================
                    for (
                        $i = 0;
                        $i < $activities->count() - 1;
                        $i++
                    ) {

                        $current =
                            $activities[$i];

                        $next =
                            $activities[$i + 1];


                        if (
                            $current->type !== 'out'
                            ||
                            $next->type !== 'in'
                        ) {
                            continue;
                        }


                        $jamKeluar =
                            \Carbon\Carbon::parse(
                                $tanggal
                                . ' '
                                . $current->time
                            );


                        $jamKembali =
                            \Carbon\Carbon::parse(
                                $tanggal
                                . ' '
                                . $next->time
                            );


                        if (
                            $jamKeluar->lt(
                                $standarMasuk
                            )
                            ||
                            $jamKeluar->gte(
                                $standarPulang
                            )
                        ) {
                            continue;
                        }


                        $adaIzin =
                            $izinHari->contains(
                                function (
                                    $permission
                                ) use (
                                    $tanggal,
                                    $jamKeluar,
                                    $jamKembali
                                ) {

                                    if (
                                        $permission->type !== 'Izin Keluar Sementara'
                                        ||
                                        !$permission->time_start
                                        ||
                                        !$permission->time_end
                                    ) {
                                        return false;
                                    }


                                    $izinMulai =
                                        \Carbon\Carbon::parse(
                                            $tanggal
                                            . ' '
                                            . $permission
                                                ->time_start
                                        );


                                    $izinSelesai =
                                        \Carbon\Carbon::parse(
                                            $tanggal
                                            . ' '
                                            . $permission
                                                ->time_end
                                        );


                                    return
                                        $izinMulai->lte(
                                            $jamKeluar
                                        )
                                        &&
                                        $izinSelesai->gte(
                                            $jamKembali
                                        );
                                }
                            );


                        if (!$adaIzin) {

                            $summary[
                                'keluar_tanpa_izin'
                            ]++;


                            if (
                                $jamKembali->gt(
                                    $jamKeluar
                                )
                            ) {

                                $summary[
                                    'total_menit_keluar_tanpa_izin'
                                ] +=
                                    (int)
                                    $jamKeluar
                                        ->diffInMinutes(
                                            $jamKembali
                                        );
                            }
                        }
                    }


                    // =================================================
                    // TOTAL JAM KERJA AKTUAL
                    // =================================================
                    if (
                        $masukFix
                        &&
                        $pulangFix
                        &&
                        $pulangFix->gt(
                            $masukFix
                        )
                    ) {

                        $totalMenit =
                            (int) $masukFix
                                ->diffInMinutes(
                                    $pulangFix
                                );


                        $totalMenitKeluar = 0;


                        for (
                            $i = 0;
                            $i < $activities->count() - 1;
                            $i++
                        ) {

                            $current =
                                $activities[$i];

                            $next =
                                $activities[$i + 1];


                            if (
                                $current->type !== 'out'
                                ||
                                $next->type !== 'in'
                            ) {
                                continue;
                            }


                            $keluar =
                                \Carbon\Carbon::parse(
                                    $tanggal
                                    . ' '
                                    . $current->time
                                );


                            $kembali =
                                \Carbon\Carbon::parse(
                                    $tanggal
                                    . ' '
                                    . $next->time
                                );


                            if (
                                $kembali->gt(
                                    $keluar
                                )
                            ) {

                                $totalMenitKeluar +=
                                    (int)
                                    $keluar
                                        ->diffInMinutes(
                                            $kembali
                                        );
                            }
                        }


                        $menitKerjaAktual =
                            max(
                                0,
                                $totalMenit
                                - $totalMenitKeluar
                            );


                        $summary[
                            'total_menit'
                        ] +=
                            $menitKerjaAktual;
                    }
                }


                // =====================================================
                // RESULT
                // =====================================================
                $result[] = [

                    'nama' =>
                        $emp->nama,

                    'total_hari_kerja' =>
                        $summary[
                            'total_hari_kerja'
                        ],

                    'izin' =>
                        $summary['izin'],

                    'total_hadir' =>
                        $summary['hadir'],

                    'tidak_masuk' =>
                        $summary[
                            'tidak_masuk'
                        ],

                    'total_telat' =>
                        $summary['telat'],

                    'total_menit_telat' =>
                        $summary[
                            'total_menit_telat'
                        ],

                    'pulang_cepat' =>
                        $summary[
                            'pulang_cepat'
                        ],

                    'total_menit_pulang_cepat' =>
                        $summary[
                            'total_menit_pulang_cepat'
                        ],

                    'tanpa_keterangan' =>
                        $summary[
                            'tanpa_keterangan'
                        ],

                    'keluar_tanpa_izin' =>
                        $summary[
                            'keluar_tanpa_izin'
                        ],

                    'menit_keluar_tanpa_izin' =>
                        $summary[
                            'total_menit_keluar_tanpa_izin'
                        ],

                    'aksi' =>
                        route(
                            'absensi.detailRange',
                            [
                                'employee' =>
                                    $emp->id,

                                'start' =>
                                    $startDateString,

                                'end' =>
                                    $endDateString,
                            ]
                        ),
                ];
            }


            // =====================================================
            // DATATABLE
            // =====================================================
            return DataTables::of(
                    $result
                )
                ->addColumn(
                    'aksi',
                    function ($row) {

                        return
                            '<a href="'
                            . $row['aksi']
                            . '" class="btn btn-info btn-sm">'
                            . 'Detail'
                            . '</a>';
                    }
                )
                ->rawColumns([
                    'aksi'
                ])
                ->make(true);


        } catch (\Throwable $e) {

            return response()->json([

                'error' =>
                    true,

                'message' =>
                    $e->getMessage(),

                'line' =>
                    $e->getLine(),

                'file' =>
                    $e->getFile(),

            ], 500);
        }
    }


    public function index()
    {
        $this->abortIfKepalaBidang();


        // =====================================================
        // USER LOGIN
        // =====================================================
        $user =
            auth()->user();


        // =====================================================
        // KEPALA SEKOLAH
        // =====================================================
        $kepsekUnitId =
            $this->getKepalaSekolahUnitId();


        $isKepsek =
            $kepsekUnitId !== null;


        // =====================================================
        // TU
        // =====================================================
        $isTU =
            $user
            && method_exists($user, 'isTU')
            && $user->isTU();


        $tuUnitId =
            $isTU
                ? $user->unit_id
                : null;


        if (
            $isTU
            &&
            !$tuUnitId
        ) {

            abort(
                403,
                'Akun TU belum memiliki unit.'
            );
        }


        // =====================================================
        // UNIT YANG DIKUNCI
        //
        // TU            = unit dari users.unit_id
        // Kepala Sekolah = unit dari employee
        // Admin/Direktur = tidak dikunci
        // =====================================================
        $lockedUnitId =
            $isTU
                ? $tuUnitId
                : (
                    $isKepsek
                        ? $kepsekUnitId
                        : null
                );


        $isUnitLocked =
            $lockedUnitId !== null;


        // =====================================================
        // DAFTAR UNIT
        // =====================================================
        if ($isUnitLocked) {

            $units =
                Unit::where(
                    'id',
                    $lockedUnitId
                )
                ->get();

        } else {

            $units =
                Unit::orderBy(
                    'nama'
                )
                ->get();
        }


        $lockedUnit =
            $isUnitLocked
                ? $units->first()
                : null;


        return view(
            'pages.absensi.index',
            compact(
                'units',

                'isKepsek',
                'kepsekUnitId',

                'isTU',
                'tuUnitId',

                'isUnitLocked',
                'lockedUnitId',
                'lockedUnit'
            )
        );
    }

    public function detailRange(
        Request $request,
        EmployeeScheduleService $scheduleService,
        $employeeId,
        WorkCalendarService $calendarService
    ) {
        $this->abortIfKepalaBidang();
        // =====================================================
        // EMPLOYEE
        // =====================================================
        $employee = Employee::with([
            'unit',
            'workSchedule.days',
            'employeeWorkSchedules.days'
        ])->findOrFail($employeeId);

        // =====================================================
        // KHUSUS TK TAMA
        // =====================================================
        $isTkTama =
            $employee->unit
            &&
            (
                str_contains(
                    strtolower((string) $employee->unit->nama),
                    'tama'
                )
                ||
                str_contains(
                    strtolower((string) ($employee->unit->code ?? '')),
                    'tama'
                )
                ||
                strtolower((string) ($employee->unit->code ?? '')) === 'tm'
            );

        // =====================================================
        // SECURITY UNIT
        // KEPALA SEKOLAH / TU
        // =====================================================
        $user =
            auth()->user();


        $kepsekUnitId =
            $this->getKepalaSekolahUnitId();


        $isTU =
            $user
            && method_exists($user, 'isTU')
            && $user->isTU();


        $tuUnitId =
            $isTU
                ? $user->unit_id
                : null;


        if (
            $isTU
            &&
            !$tuUnitId
        ) {

            abort(
                403,
                'Akun TU belum memiliki unit.'
            );
        }


        $lockedUnitId =
            $isTU
                ? (int) $tuUnitId
                : (
                    $kepsekUnitId !== null
                        ? (int) $kepsekUnitId
                        : null
                );


        if (
            $lockedUnitId !== null
            &&
            (int) $employee->unit_id
                !== (int) $lockedUnitId
        ) {

            abort(
                403,
                'Anda tidak memiliki akses ke data pegawai unit ini.'
            );
        }


        // =====================================================
        // RANGE TANGGAL
        // =====================================================
        $start = $request->start
            ? Carbon::parse($request->start)->startOfDay()
            : Carbon::now()->startOfMonth();

        $end = $request->end
            ? Carbon::parse($request->end)->endOfDay()
            : Carbon::now()->endOfMonth();


        // =====================================================
        // DATA PER HARI
        // =====================================================
        $period = CarbonPeriod::create(
            $start,
            $end
        );

        $data = [];


        foreach ($period as $date) {

            $tanggal = $date->toDateString();


            // =================================================
            // JANGAN HITUNG MASA DEPAN
            // =================================================
            if ($date->isFuture()) {
                continue;
            }

            // =================================================
            // MASA AKTIF PEGAWAI
            // =================================================

            // Belum mulai bekerja
            if (
                $employee->tanggal_masuk &&
                $tanggal < $employee->tanggal_masuk->toDateString()
            ) {
                continue;
            }

            // Sudah keluar / nonaktif
            // tanggal_keluar = hari terakhir masih bekerja
            if (
                $employee->tanggal_keluar &&
                $tanggal > $employee->tanggal_keluar->toDateString()
            ) {
                continue;
            }

            // =================================================
            // UNIT PEGAWAI PADA TANGGAL INI
            // =================================================
            $unitIdPadaTanggal =
                app(\App\Services\EmployeeUnitService::class)
                    ->getUnitId(
                        $employee,
                        $tanggal
                    );


            // =================================================
            // JADWAL PEGAWAI
            // =================================================
            $jadwal = $scheduleService->getSchedule(
                $employee,
                $tanggal
            );


            // =================================================
            // KALDIK
            // =================================================
            $calendar = $calendarService->getCalendar(
                $tanggal,
                $unitIdPadaTanggal
            );


            // =================================================
            // HARI KERJA KHUSUS
            // =================================================
            $isHariKerjaKhusus =
                $calendar
                && (bool) $calendar->is_workday
                && $calendar->type === 'hari_kerja_khusus';


            // =================================================
            // ABSENSI + ACTIVITIES
            //
            // Harus dicari SEBELUM hari tanpa jadwal di-skip,
            // karena hari libur bisa mempunyai:
            //
            // - lembur
            // - kegiatan resmi
            // =================================================
            $absen = Attendance::with([
                'activities' => function ($q) {
                    $q->orderBy('time');
                }
            ])
            ->where(
                'employee_id',
                $employeeId
            )
            ->whereDate(
                'date',
                $tanggal
            )
            ->first();


            // =================================================
            // STATUS ATTENDANCE DATABASE
            // =================================================
            $attendanceStatus = strtolower(
                (string) optional($absen)->status
            );


            // =================================================
            // KEGIATAN RESMI
            // =================================================
            $isKegiatanResmi =
                $absen
                && $attendanceStatus === 'kegiatan_resmi';


            // =================================================
            // LEMBUR
            // =================================================
            $isLembur =
                $absen
                && $attendanceStatus === 'lembur';


            // =================================================
            // HARI LIBUR BIASA
            //
            // Tidak punya jadwal:
            //
            // + tidak ada lembur
            // + tidak ada kegiatan resmi
            //
            // → tidak perlu ditampilkan.
            // =================================================
            if (
                !$jadwal
                && !$isLembur
                && !$isKegiatanResmi
                && !$isHariKerjaKhusus
            ) {
                continue;
            }


            // =================================================
            // IZIN APPROVED
            // =================================================
            $izin = AttendancePermission::where(
                    'employee_id',
                    $employeeId
                )
                ->whereDate(
                    'date_start',
                    '<=',
                    $tanggal
                )
                ->whereDate(
                    'date_end',
                    '>=',
                    $tanggal
                )
                ->where(
                    'status',
                    AttendancePermission::STATUS_APPROVED
                )
                ->get();


            // =================================================
            // HITUNG MENIT LEMBUR
            //
            // check-in → check-out
            // dikurangi semua pasangan OUT → IN.
            //
            // Kalau scan masuk/pulang tidak lengkap,
            // durasi tetap 0.
            // =================================================
            $menitLembur = 0;


            if (
                $isLembur
                && $absen
                && $absen->check_in
                && $absen->check_out
            ) {

                $mulaiLembur = Carbon::parse(
                    $tanggal
                    . ' '
                    . $absen->check_in
                );

                $selesaiLembur = Carbon::parse(
                    $tanggal
                    . ' '
                    . $absen->check_out
                );


                if (
                    $selesaiLembur->gt(
                        $mulaiLembur
                    )
                ) {

                    $totalMenitLembur =
                        (int) $mulaiLembur
                            ->diffInMinutes(
                                $selesaiLembur
                            );


                    $menitKeluarLembur = 0;


                    $activitiesLembur =
                        $absen->activities
                            ->sortBy('time')
                            ->values();


                    for (
                        $i = 0;
                        $i < $activitiesLembur->count() - 1;
                        $i++
                    ) {

                        $current =
                            $activitiesLembur[$i];

                        $next =
                            $activitiesLembur[$i + 1];


                        // =====================================
                        // HANYA PASANGAN OUT → IN
                        // =====================================
                        if (
                            $current->type !== 'out'
                            || $next->type !== 'in'
                        ) {
                            continue;
                        }


                        $keluar = Carbon::parse(
                            $tanggal
                            . ' '
                            . $current->time
                        );

                        $kembali = Carbon::parse(
                            $tanggal
                            . ' '
                            . $next->time
                        );


                        if ($kembali->gt($keluar)) {

                            $menitKeluarLembur +=
                                (int) $keluar
                                    ->diffInMinutes(
                                        $kembali
                                    );
                        }
                    }


                    $menitLembur = max(
                        0,
                        $totalMenitLembur
                        - $menitKeluarLembur
                    );
                }
            }


            // =================================================
            // STATUS HARI UNTUK VIEW
            // =================================================
            if ($isKegiatanResmi) {

                $status = 'KEGIATAN_RESMI';

            } elseif ($isLembur) {

                $status = 'LEMBUR';

            } elseif ($isHariKerjaKhusus) {

                $status = 'HARI_KERJA_KHUSUS';

            } elseif ($izin->count() > 0) {

                $status = 'IZIN';

            } elseif ($absen) {

                $status = 'HADIR';

            } else {

                $status = 'ALPHA';
            }


            // =================================================
            // MASUKKAN DATA HARIAN
            // =================================================
            $data[] = [

                'tanggal' =>
                    $tanggal,

                'absen' =>
                    $absen,

                'izin' =>
                    $izin,

                'status' =>
                    $status,

                'jadwal' =>
                    $jadwal,


                // =============================================
                // LEMBUR
                // =============================================
                'is_lembur' =>
                    $isLembur,

                'menit_lembur' =>
                    $menitLembur,


                // =============================================
                // KEGIATAN RESMI
                // =============================================
                'is_kegiatan_resmi' =>
                    $isKegiatanResmi,

                'official_activity_name' =>
                    $calendar?->official_activity_name,


                // =============================================
                // KALDIK
                // =============================================
                'is_hari_kerja_khusus' =>
                    $isHariKerjaKhusus,

                'calendar_type' =>
                    $calendar?->type,

                'calendar_name' =>
                    $calendar?->name,

                'calendar_description' =>
                    $calendar?->description,

                'academic_year' =>
                    $calendar?->academic_year,
            ];
        }


        // =====================================================
        // SUMMARY
        // =====================================================
        $summary = [

            'hadir' => 0,

            'izin' => 0,

            'tidak_masuk' => 0,

            'hari_kerja_khusus' => 0,

            'kegiatan_resmi' => 0,

            'hari_lembur' => 0,

            'total_menit_lembur' => 0,

            'telat' => 0,

            'total_menit_telat' => 0,

            'pulang_cepat' => 0,

            'total_menit_pulang_cepat' => 0,

            'tanpa_keterangan' => 0,

            'keluar_tanpa_izin' => 0,

            // Dalam menit
            'total_jam_keluar' => 0,
        ];


        // =====================================================
        // HITUNG SUMMARY
        // =====================================================
        foreach ($data as $row) {

            $tanggal =
                $row['tanggal'];

            $att =
                $row['absen'];

            $izin =
                $row['izin'];

            $jadwal =
                $row['jadwal'];


            // =================================================
            // KEGIATAN RESMI
            //
            // Tidak masuk:
            //
            // - hari kerja reguler
            // - hadir reguler
            // - terlambat
            // - pulang cepat
            // - keluar tanpa izin
            // - jam lembur
            // =================================================
            $isKegiatanResmi =
                (bool) (
                    $row['is_kegiatan_resmi']
                    ?? false
                );


            if ($isKegiatanResmi) {

                $summary['kegiatan_resmi']++;

                continue;
            }


            // =================================================
            // LEMBUR
            //
            // Dipisahkan dari statistik reguler.
            // =================================================
            $isLembur =
                (bool) (
                    $row['is_lembur']
                    ?? false
                );


            if ($isLembur) {

                $summary['hari_lembur']++;

                $summary['total_menit_lembur']
                    += (int) (
                        $row['menit_lembur']
                        ?? 0
                    );

                continue;
            }


            // =================================================
            // HARI KERJA KHUSUS
            // =================================================
            $isHariKerjaKhusus =
                (bool) (
                    $row['is_hari_kerja_khusus']
                    ?? false
                );

            if ($isHariKerjaKhusus) {

                $summary['hari_kerja_khusus']++;

                // Tetap dianggap hadir, dengan atau tanpa fingerprint.
                $summary['hadir']++;

                // Tidak dihitung sebagai terlambat/pulang cepat reguler.
                continue;
            }


            // =================================================
            // IZIN
            // =================================================
            $izinCount =
                $izin->count();


            // =================================================
            // JAM ABSENSI
            // =================================================
            $jamMasuk =
                optional($att)->check_in;

            $jamPulang =
                optional($att)->check_out;


            // =================================================
            // SAFETY
            //
            // Untuk statistik reguler harus ada jadwal.
            // =================================================
            if (!$jadwal) {
                continue;
            }


            $jamMasukStandar =
                $jadwal['jam_masuk']
                ?? null;

            $jamPulangStandar =
                $jadwal['jam_pulang']
                ?? null;


            if (
                !$jamMasukStandar
                || !$jamPulangStandar
            ) {
                continue;
            }


            // =================================================
            // JAM STANDAR
            // =================================================
            $standarMasuk = Carbon::parse(
                $tanggal
                . ' '
                . $jamMasukStandar
            );


            $standarPulang = Carbon::parse(
                $tanggal
                . ' '
                . $jamPulangStandar
            );


            // =================================================
            // ADA ABSENSI
            // =================================================
            if ($att) {

                $summary['hadir']++;


                // =================================================
                // JAM MASUK / PULANG
                // =================================================
                $masukFix = $jamMasuk
                    ? Carbon::parse(
                        $tanggal
                        . ' '
                        . $jamMasuk
                    )
                    : null;


                $pulangFix = $jamPulang
                    ? Carbon::parse(
                        $tanggal
                        . ' '
                        . $jamPulang
                    )
                    : null;


                // =================================================
                // TERLAMBAT
                // =================================================
                $telat =
                    $masukFix
                    && $masukFix->gt(
                        $standarMasuk
                    );


                // =================================================
                // CEK IZIN TERLAMBAT
                // =================================================
                $izinTerlambat = $izin->first(
                    function ($permission) {

                        return
                            $permission->type === 'Izin Terlambat'
                            &&
                            $permission->time_start;
                    }
                );


                if ($telat) {

                    // Normalnya dihitung dari jam standar
                    $selisihDetik =
                        $standarMasuk->diffInSeconds(
                            $masukFix
                        );

                    $menitTelat = (int) ceil(
                        $selisihDetik / 60
                    );

                    // =============================================
                    // ADA IZIN TERLAMBAT
                    // =============================================
                    if ($izinTerlambat) {

                        $batasIzinDatang =
                            Carbon::parse(
                                $tanggal
                                . ' '
                                . $izinTerlambat->time_start
                            );


                        // Toleransi fingerprint 5 menit
                        $batasIzinDenganToleransi =
                            $batasIzinDatang
                                ->copy()
                                ->addMinutes(5);


                        // =========================================
                        // DATANG MASIH DALAM BATAS IZIN
                        // → BUKAN PELANGGARAN
                        // =========================================
                        if (
                            $masukFix->lte(
                                $batasIzinDenganToleransi
                            )
                        ) {

                            $telat = false;
                            $menitTelat = 0;

                        } else {

                            // =====================================
                            // DATANG MELEBIHI BATAS IZIN
                            //
                            // Hanya kelebihannya yang dihitung.
                            // =====================================
                            $selisihDetik =
                                $batasIzinDatang->diffInSeconds(
                                    $masukFix
                                );

                            $menitTelat = (int) ceil(
                                $selisihDetik / 60
                            );
                        }
                    }


                    // =============================================
                    // MASIH TERLAMBAT SETELAH CEK IZIN
                    // =============================================
                    if (
                        $telat
                        &&
                        $menitTelat > 0
                    ) {

                        $summary['telat']++;

                        $summary[
                            'total_menit_telat'
                        ] += $menitTelat;
                    }
                }
                
                // =================================================
                // PULANG CEPAT
                //
                // Dihitung berdasarkan jam pulang aktual
                // dibandingkan jam pulang standar.
                //
                // Izin Pulang Awal tidak menghapus catatan
                // Pulang Cepat.
                // =================================================
                if (
                    $pulangFix
                    && $pulangFix->lt($standarPulang)
                ) {
                    $menitPulangCepat = (int) $pulangFix
                        ->diffInMinutes($standarPulang);

                    if ($menitPulangCepat > 0) {
                        $summary['pulang_cepat']++;

                        $summary['total_menit_pulang_cepat']
                            += $menitPulangCepat;
                    }
                }

                // =================================================
                // IZIN
                // =================================================
                if ($izinCount > 0) {

                    $summary['izin']++;
                }


                // =================================================
                // KELUAR TENGAH JAM KERJA
                //
                // NORMAL:
                // OUT → IN
                //
                // KHUSUS TK TAMA:
                // OUT → OUT
                //
                // Artinya scan OUT pertama dianggap keluar
                // dan scan OUT kedua dianggap checkout akhir.
                //
                // Hanya TK Tama yang memakai rule OUT → OUT.
                // =================================================
                $activities =
                    $att->activities
                        ->sortBy('time')
                        ->values();

                for (
                    $i = 0;
                    $i < $activities->count() - 1;
                    $i++
                ) {

                    $current =
                        $activities[$i];

                    $next =
                        $activities[$i + 1];


                    // =================================================
                    // RULE 1
                    // OUT → IN
                    //
                    // Tetap berlaku untuk SEMUA unit.
                    // =================================================
                    $isOutIn =
                        $current->type === 'out'
                        &&
                        $next->type === 'in';


                    // =================================================
                    // RULE 2
                    // OUT → OUT
                    //
                    // HANYA TK TAMA.
                    // =================================================
                    $isTkTamaOutOut =
                        $isTkTama
                        && $current->type === 'out'
                        && $next->type === 'out';

                    // OUT -> OUT khusus SMA/SHS.
                    // Scan OUT kedua dianggap sebagai checkout akhir
                    // apabila sudah mencapai/melewati jam pulang.
                    $isSmaShsOutOut =
                        !$isTkTama
                        && in_array(
                            strtoupper(
                                trim(
                                    (string) ($employee->unit->code ?? '')
                                )
                            ),
                            ['SMA', 'SHS'],
                            true
                        )
                        && $current->type === 'out'
                        && $next->type === 'out';

                    if (
                        !$isOutIn
                        && !$isTkTamaOutOut
                        && !$isSmaShsOutOut
                    ) {
                        continue;
                    }


                    // =================================================
                    // JAM KELUAR
                    // =================================================
                    $jamKeluar =
                        Carbon::parse(
                            $tanggal
                            . ' '
                            . $current->time
                        );


                    // =================================================
                    // JAM KEMBALI / CHECKOUT BERIKUTNYA
                    // =================================================
                    $jamKembali =
                        Carbon::parse(
                            $tanggal
                            . ' '
                            . $next->time
                        );

                    // SMA/SHS: OUT -> OUT hanya dihitung jika
                    // scan OUT kedua mencapai atau melewati jam pulang.
                    if (
                        $isSmaShsOutOut
                        && $jamKembali->lt($standarPulang)
                    ) {
                        continue;
                    }

                    // =================================================
                    // HANYA KELUAR DI DALAM JAM KERJA
                    // =================================================
                    if (
                        $jamKeluar->lt(
                            $standarMasuk
                        )
                        ||
                        $jamKeluar->gte(
                            $standarPulang
                        )
                    ) {
                        continue;
                    }


                    // =================================================
                    // DURASI
                    // =================================================
                    if (
                        !$jamKembali->gt(
                            $jamKeluar
                        )
                    ) {
                        continue;
                    }


                    $durasiKeluar =
                        (int) $jamKeluar
                            ->diffInMinutes(
                                $jamKembali
                            );



                    // =================================================
                    // CEK IZIN KELUAR SEMENTARA
                    // Hanya izin approved dengan jenis dan rentang waktu
                    // yang sesuai yang membebaskan kejadian keluar.
                    // =================================================
                    $adaIzin = $izin->contains(
                        function ($permission) use (
                            $tanggal,
                            $jamKeluar,
                            $jamKembali
                        ) {
                            // Hanya izin keluar sementara.
                            if (
                                $permission->type !== 'Izin Keluar Sementara'
                            ) {
                                return false;
                            }

                            if (
                                !$permission->time_start
                                || !$permission->time_end
                            ) {
                                return false;
                            }

                            $izinMulai = Carbon::parse(
                                $tanggal . ' ' . $permission->time_start
                            );

                            $izinSelesai = Carbon::parse(
                                $tanggal . ' ' . $permission->time_end
                            );

                            // Izin harus mencakup seluruh rentang keluar.
                            return $izinMulai->lte($jamKeluar)
                                && $izinSelesai->gte($jamKembali);
                        }
                    );


                    // =================================================
                    // KELUAR TANPA IZIN
                    // =================================================
                    if (!$adaIzin) {

                        $summary[
                            'keluar_tanpa_izin'
                        ]++;
                    }
                }


                // =================================================
                // TOTAL JAM KERJA AKTUAL
                //
                // check-in → check-out
                // dikurangi semua OUT → IN.
                // =================================================
                if (
                    $jamMasuk
                    && $jamPulang
                ) {

                    $jamStart =
                        Carbon::parse(
                            $tanggal
                            . ' '
                            . $jamMasuk
                        );


                    $jamEnd =
                        Carbon::parse(
                            $tanggal
                            . ' '
                            . $jamPulang
                        );


                    if (
                        $jamEnd->gt(
                            $jamStart
                        )
                    ) {

                        // =========================================
                        // TOTAL DATANG → PULANG
                        // =========================================
                        $totalMenit =
                            (int) $jamStart
                                ->diffInMinutes(
                                    $jamEnd
                                );


                        // =================================================
                        // TOTAL WAKTU DI LUAR
                        // =================================================
                        $totalMenitKeluar = 0;


                        $activitiesKerja =
                            $att->activities
                                ->sortBy('time')
                                ->values();


                        for (
                            $i = 0;
                            $i < $activitiesKerja->count() - 1;
                            $i++
                        ) {

                            $current =
                                $activitiesKerja[$i];

                            $next =
                                $activitiesKerja[$i + 1];


                            // =================================================
                            // NORMAL:
                            // OUT → IN
                            // =================================================
                            $isOutIn =
                                $current->type === 'out'
                                &&
                                $next->type === 'in';


                            // =================================================
                            // KHUSUS TK TAMA:
                            // OUT → OUT
                            // =================================================
                            $isTkTamaOutOut =
                                $isTkTama
                                &&
                                $current->type === 'out'
                                &&
                                $next->type === 'out';


                            if (
                                !$isOutIn
                                &&
                                !$isTkTamaOutOut
                            ) {
                                continue;
                            }


                            $keluar =
                                Carbon::parse(
                                    $tanggal
                                    . ' '
                                    . $current->time
                                );


                            $kembali =
                                Carbon::parse(
                                    $tanggal
                                    . ' '
                                    . $next->time
                                );


                            if (
                                !$kembali->gt(
                                    $keluar
                                )
                            ) {
                                continue;
                            }


                            // =================================================
                            // HANYA KELUAR DALAM JAM KERJA
                            // =================================================
                            if (
                                $keluar->lt(
                                    $standarMasuk
                                )
                                ||
                                $keluar->gte(
                                    $standarPulang
                                )
                            ) {
                                continue;
                            }


                            // =================================================
                            // TAMBAHKAN WAKTU KELUAR
                            // =================================================
                            $totalMenitKeluar +=
                                (int) $keluar
                                    ->diffInMinutes(
                                        $kembali
                                    );
                        }


                        // =========================================
                        // JAM KERJA AKTUAL
                        // =========================================
                        $menitKerjaAktual =
                            max(
                                0,
                                $totalMenit
                                - $totalMenitKeluar
                            );


                        $summary[
                            'total_jam_keluar'
                        ] += $menitKerjaAktual;
                    }
                }

            } else {

                // =================================================
                // TIDAK ADA ABSENSI
                // =================================================

                if ($isHariKerjaKhusus) {

                    // =============================================
                    // Sesuai rule yang sekarang dipakai:
                    //
                    // Hari Kerja Khusus dianggap hadir
                    // walaupun fingerprint tidak ada.
                    // =============================================
                    $summary['hadir']++;

                } elseif ($izinCount > 0) {

                    $summary['izin']++;

                    $summary[
                        'tidak_masuk'
                    ]++;

                } else {

                    $summary[
                        'tidak_masuk'
                    ]++;

                    $summary[
                        'tanpa_keterangan'
                    ]++;
                }
            }
        }


        // =====================================================
        // TOTAL HARI KERJA REGULER
        //
        // Lembur dan Kegiatan Resmi tidak menambah
        // jumlah Hari Kerja.
        // =====================================================
        $summary['total_hari_kerja'] =
            collect($data)
                ->filter(function ($row) {

                    $isLembur =
                        (bool) (
                            $row['is_lembur']
                            ?? false
                        );


                    $isKegiatanResmi =
                        (bool) (
                            $row[
                                'is_kegiatan_resmi'
                            ]
                            ?? false
                        );


                    return
                        !$isLembur
                        &&
                        !$isKegiatanResmi;
                })
                ->count();


        // =====================================================
        // TOTAL JAM KERJA
        // =====================================================
        $summary['total_jam_keluar_jam'] =
            round(
                $summary['total_jam_keluar']
                / 60,
                1
            );


        // =====================================================
        // TOTAL JAM LEMBUR
        // =====================================================
        $summary['total_jam_lembur_jam'] =
            round(
                $summary['total_menit_lembur']
                / 60,
                1
            );


        // =====================================================
        // VIEW
        // =====================================================
        return view(
            'pages.absensi.detail-range',
            compact(
                'data',
                'employee',
                'start',
                'end',
                'summary'
            )
        );
    }

    public function formUpload()
    {
        // =====================================================
        // USER LOGIN
        // =====================================================
        $user =
            auth()->user();


        $isTU =
            $user
            && method_exists($user, 'isTU')
            && $user->isTU();


        // =====================================================
        // DAFTAR UNIT
        //
        // TU    = hanya unit miliknya
        // Admin = semua unit
        // =====================================================
        if ($isTU) {

            $units =
                Unit::where(
                    'id',
                    $user->unit_id
                )
                ->get();

        } else {

            $units =
                Unit::orderBy('nama')
                    ->get();
        }


        $tuUnitId =
            $isTU
                ? $user->unit_id
                : null;


        return view(
            'pages.absensi.form',
            compact(
                'units',
                'isTU',
                'tuUnitId'
            )
        );
    }

    public function uploadLog(
        Request $request,
        AttendanceFileImportService $importService,
        EmployeeScheduleService $scheduleService
    )
    {
        // =====================================================
        // USER LOGIN
        // =====================================================
        $user =
            auth()->user();


        $isTU =
            $user
            && method_exists($user, 'isTU')
            && $user->isTU();


        // =====================================================
        // KUNCI UNIT UNTUK TU
        //
        // Walaupun hidden input diubah lewat browser,
        // server tetap memakai unit milik user TU.
        // =====================================================
        if ($isTU) {

            if (!$user->unit_id) {

                abort(
                    403,
                    'Akun TU belum memiliki unit.'
                );
            }


            $request->merge([
                'unit_id' => $user->unit_id,
            ]);
        }

        $request->validate([
            'unit_id' => [
                'required',
                'exists:units,id',
            ],

            'file' => [
                'required',
                'file',
                'mimes:csv,txt,xls,xlsx',
                'max:10240',
            ],
        ]);

        try {

            $result = $importService->import(
                $request->file('file'),
                (int) $request->unit_id,
                $scheduleService
            );

            $message = 'Import absensi berhasil. ';

            if (($result['inserted_logs'] ?? 0) > 0) {
                $message .=
                    'Raw scan: ' .
                    number_format($result['inserted_logs']) .
                    '. ';
            }

            if (($result['saved_attendances'] ?? 0) > 0) {
                $message .=
                    'Attendance: ' .
                    number_format($result['saved_attendances']) .
                    '. ';
            }

            if (($result['duplicates'] ?? 0) > 0) {
                $message .=
                    'Duplicate: ' .
                    number_format($result['duplicates']) .
                    '. ';
            }

            if (($result['skipped'] ?? 0) > 0) {

                $message .=
                    'Skipped: ' .
                    number_format($result['skipped']) .
                    '. ';

                // =====================================================
                // ALASAN SKIPPED
                // =====================================================

                $skippedReasons =
                    $result['skipped_reasons'] ?? [];

                $labels = [
                    'empty_uid' =>
                        'UID kosong',

                    'empty_datetime' =>
                        'Tanggal/waktu kosong',

                    'invalid_uid' =>
                        'UID tidak valid',

                    'employee_not_found' =>
                        'Pegawai tidak ditemukan',

                    'invalid_datetime' =>
                        'Tanggal/waktu tidak valid',
                ];

                $reasonTexts = [];

                foreach ($skippedReasons as $reason => $count) {

                    if ((int) $count <= 0) {
                        continue;
                    }

                    $label =
                        $labels[$reason] ?? $reason;

                    $reasonTexts[] =
                        $label . ': ' . number_format($count);
                }

                if (!empty($reasonTexts)) {

                    $message .=
                        'Alasan skipped: ' .
                        implode(', ', $reasonTexts) .
                        '. ';
                }
            }

            if (($result['needs_process'] ?? false) === true) {

                $message .=
                    'File ini berisi raw scan. ' .
                    'Silakan klik Process Absensi.';
            }

            $missingUids =
                $result['missing_uids'] ?? [];

            return redirect()
                ->back()
                ->with([
                    'success' => $message,
                    'import_result' => $result,
                    'missing_uids' => $missingUids,
                ]);

        } catch (\Throwable $e) {

            \Log::error(
                'Import absensi gagal',
                [
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]
            );

            return redirect()
                ->back()
                ->withInput()
                ->with(
                    'error',
                    'Import absensi gagal: ' .
                    $e->getMessage()
                );
        }
    }

//     public function upload(Request $request)
// {
//     $file = $request->file('file');
//     $rows = array_map('str_getcsv', file($file));

//     $header = array_map('strtolower', $rows[0]);

//     if (in_array('datetime', $header)) {
//         $type = 'um';
//     } else {
//         $type = 'sekolah';
//     }

//     unset($rows[0]);

//     foreach ($rows as $row) {

//         // 🟦 UM
//         if ($type == 'um') {

//             $uid = $row[0];
//             $datetime = $row[1];

//             $time = \Carbon\Carbon::createFromFormat('d/m/Y H:i', $datetime);

//             $employee = Employee::where('uid', $uid)->first();
//             if (!$employee) continue;

//             AttendanceLog::firstOrCreate([
//                 'employee_id' => $employee->id,
//                 'uid' => $employee->uid,
//                 'scan_time' => $time
//             ]);
//         }

//         // 🟩 SEKOLAH
//         else {

//             $uid     = $row[0];
//             $unit    = $row[1];
//             $tanggal = $row[2];
//             $in      = $row[3];
//             $out     = $row[4];

//             $date = \Carbon\Carbon::createFromFormat('d-M-y', $tanggal)->format('Y-m-d');
//             $checkIn  = \Carbon\Carbon::parse($date . ' ' . $in);
//             $checkOut = \Carbon\Carbon::parse($date . ' ' . $out);

//             $employee = Employee::where('uid', $uid)
//                 ->whereHas('unit', function ($q) use ($unit) {
//                     $q->where('code', $unit);
//                 })
//                 ->first();

//             if (!$employee) continue;

//             Attendance::updateOrCreate(
//                 [
//                     'employee_id' => $employee->id,
//                     'date' => $date
//                 ],
//                 [
//                     'check_in' => $checkIn->format('H:i:s'),
//                     'check_out' => $checkOut->format('H:i:s'),
//                     'late_minutes' => 0,
//                 ]
//             );
//         }
//     }

//     if ($type == 'um') {
//         $this->processAttendance();
//     }

//     return back()->with('success', 'Upload berhasil');
// }

    private function parseSekolah($row)
    {
        // contoh:
        // 1;Rina;20-Jul-26;06:55;17:43

        $employeeId = $row[0];

        if (!$row[3] || !$row[4]) return;

        $checkIn = \Carbon\Carbon::createFromFormat(
            'd-M-y H:i',
            $row[2] . ' ' . $row[3]
        )->format('Y-m-d H:i:s');

        $checkOut = \Carbon\Carbon::createFromFormat(
            'd-M-y H:i',
            $row[2] . ' ' . $row[4]
        )->format('Y-m-d H:i:s');

        \App\Models\Attendance::updateOrCreate(
            [
                'employee_id' => $employeeId,
                'date' => date('Y-m-d', strtotime($checkIn)),
            ],
            [
                'check_in' => $checkIn,
                'check_out' => $checkOut,
            ]
        );
    }

    public function processLogs(EmployeeScheduleService $scheduleService)
    {
        $logs = AttendanceLog::with('employee')
            ->orderBy('scan_time')
            ->get();

        // GROUP BY employee + tanggal
        $grouped = $logs->groupBy(function ($item) {
            return $item->employee_id . '-' .
                date('Y-m-d', strtotime($item->scan_time));
        });

        foreach ($grouped as $key => $items) {

            $employee = $items->first()->employee;

            if (!$employee) {
                continue;
            }

            $employee_id = $employee->id;

            $date = date(
                'Y-m-d',
                strtotime($items->first()->scan_time)
            );

            $checkIn = $items->first()->scan_time;
            $checkOut = $items->last()->scan_time;

            // =====================================================
            // AMBIL JADWAL SESUAI EMPLOYEE + TANGGAL
            // =====================================================
            $jadwal = $scheduleService->getSchedule(
                $employee,
                $date
            );

            // Tidak ada jadwal pada tanggal tersebut
            if (!$jadwal) {
                continue;
            }

            // =====================================================
            // JAM MASUK STANDAR
            // =====================================================
            $jamMasuk = \Carbon\Carbon::parse(
                $date . ' ' . $jadwal['jam_masuk']
            );

            $jamScan = \Carbon\Carbon::parse($checkIn);

            // =====================================================
            // HITUNG TERLAMBAT
            // =====================================================
            $late = 0;

            if ($jamScan->gt($jamMasuk)) {

                $late = $jamMasuk->diffInMinutes($jamScan);

            }

            // =====================================================
            // SIMPAN ATTENDANCE
            // =====================================================
            Attendance::updateOrCreate(
                [
                    'employee_id' => $employee_id,
                    'date' => $date,
                ],
                [
                    'check_in' => $checkIn,
                    'check_out' => $checkOut,
                    'late_minutes' => $late,
                    'status' => 'hadir',
                ]
            );
        }

        return back()->with(
            'success',
            'Absensi berhasil diproses!'
        );
    }
    
    private function parseTanggal($value)
    {
        if (!$value) {
            return null;
        }

        try {

            return \Carbon\Carbon::parse($value);

        } catch (\Exception $e) {

            return null;

        }
    }

    public function process(
        Request $request,
        EmployeeScheduleService $scheduleService,
        WorkCalendarService $calendarService,
        EmployeeUnitService $employeeUnitService
    )
    {
        // =====================================================
        // USER LOGIN
        // =====================================================
        $user = auth()->user();

        $isTU =
            $user
            && method_exists($user, 'isTU')
            && $user->isTU();


        // =====================================================
        // VALIDASI AKSES PROCESS DATA UNTUK TU
        //
        // TU yang boleh Process Data:
        // UM / SH / GM
        // =====================================================
        $tuUnitId = null;

        if ($isTU) {

            if (!$user->unit_id) {

                abort(
                    403,
                    'Akun TU belum memiliki unit.'
                );
            }

            $tuUnit = Unit::find(
                $user->unit_id
            );

            if (!$tuUnit) {

                abort(
                    403,
                    'Unit TU tidak ditemukan.'
                );
            }

            $bolehProcess =
                in_array(
                    $tuUnit->code,
                    [
                        'UM',
                        'SHS',
                        'PS Gama',
                    ],
                    true
                );

            if (!$bolehProcess) {

                abort(
                    403,
                    'Unit Anda tidak menggunakan Process Data.'
                );
            }

            $tuUnitId =
                (int) $user->unit_id;
        }


        // =====================================================
        // AMBIL RAW LOG
        // =====================================================
        $scope = $request->query('scope');

        if ($scope !== 'um_nov_2026') {
            abort(400, 'Scope Process tidak valid.');
        }

        $employeeIds = Employee::where('unit_id', 1)
            ->select('id');

        $logs = AttendanceLog::whereNotNull('employee_id')
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('scan_time', [
                '2026-11-01 00:00:00',
                '2026-11-30 23:59:59',
            ])
            ->get();


        // =====================================================
        // PARSE WAKTU
        // =====================================================
        $logs = $logs
            ->map(function ($log) {

                $log->parsed_time =
                    $this->parseTanggal(
                        $log->scan_time
                    );

                return $log;

            })
            ->filter(function ($log) {

                return $log->parsed_time;

            });

            // Tanggal yang sudah memiliki scan dari mesin baru UM
            $tanggalDenganLogMesinBaruUm = $logs
                ->filter(fn ($log) => (int) $log->unit_id === 1)
                ->map(fn ($log) => $log->parsed_time->format('Y-m-d'))
                ->unique()
                ->flip();


        // =====================================================
        // GROUP EMPLOYEE + TANGGAL
        // =====================================================
        $grouped = $logs->groupBy(
            function ($item) {

                return
                    $item->employee_id
                    . '-'
                    . $item->parsed_time
                        ->format('Y-m-d');
            }
        );


        foreach ($grouped as $items) {

            $items = $items
                ->sortBy('parsed_time')
                ->values();


            if ($items->isEmpty()) {
                continue;
            }


            $first = $items->first();

            $employeeId =
                $first->employee_id;

            $tanggal =
                $first->parsed_time
                    ->format('Y-m-d');


            // =================================================
            // EMPLOYEE
            // =================================================
            $employee = Employee::with(
                'workSchedule'
            )->find($employeeId);


            if (!$employee) {
                continue;
            }

            // KHUSUS UM: jika tanggal tersebut sudah menggunakan mesin baru,
            // abaikan seluruh raw log mesin lama.
            $unitIdPadaTanggal = $employeeUnitService->getUnitId(
                $employee,
                $tanggal
            );

            if (
                (int) $unitIdPadaTanggal === 1
                && $tanggalDenganLogMesinBaruUm->has($tanggal)
                && $tanggal > '2026-11-09'
            ) {
                $items = $items
                    ->where('unit_id', 1)
                    ->values();

                if ($items->isEmpty()) {
                    continue;
                }
            }


            // =================================================
            // TU HANYA BOLEH MEMPROSES UNITNYA SENDIRI
            //
            // Menggunakan histori unit berdasarkan tanggal,
            // bukan hanya employees.unit_id saat ini.
            // =================================================
            if ($isTU) {

                $unitIdPadaTanggal =
                    $employeeUnitService
                        ->getUnitId(
                            $employee,
                            $tanggal
                        );


                if (
                    (int) $unitIdPadaTanggal
                    !==
                    (int) $tuUnitId
                ) {
                    continue;
                }
            }


            // =================================================
            // JADWAL AKTUAL
            // =================================================
            $jadwal =
                $scheduleService->getSchedule(
                    $employee,
                    $tanggal
                );


            // =================================================
            // CEK KALDIK
            // =================================================
            $calendar =
                $calendarService->getCalendar(
                    $tanggal,
                    $employee->unit_id
                );


            // =================================================
            // KEGIATAN RESMI DI HARI LIBUR
            // =================================================
            $isKegiatanResmi =
                !$jadwal
                &&
                $calendar
                &&
                !$calendar->is_workday
                &&
                (bool) $calendar->has_official_activity;


            // =================================================
            // LEMBUR
            // =================================================
            $isLembur =
                !$jadwal
                &&
                !$isKegiatanResmi;


            // =================================================
            // JAM REFERENSI
            //
            // Dipakai hanya untuk menentukan keterlambatan
            // pada hari kerja normal.
            // =================================================
            if ($jadwal) {

                $jamReferensiMasuk =
                    \Carbon\Carbon::parse(
                        $tanggal
                        . ' '
                        . $jadwal['jam_masuk']
                    );

                $jamReferensiPulang =
                    \Carbon\Carbon::parse(
                        $tanggal
                        . ' '
                        . $jadwal['jam_pulang']
                    );

            } else {

                $baseSchedule =
                    $employee->workSchedule;


                if (
                    $baseSchedule
                    &&
                    $baseSchedule->jam_masuk
                    &&
                    $baseSchedule->jam_pulang
                ) {

                    $jamReferensiMasuk =
                        \Carbon\Carbon::parse(
                            $tanggal
                            . ' '
                            . $baseSchedule->jam_masuk
                        );

                    $jamReferensiPulang =
                        \Carbon\Carbon::parse(
                            $tanggal
                            . ' '
                            . $baseSchedule->jam_pulang
                        );

                } else {

                    $jamReferensiMasuk =
                        \Carbon\Carbon::parse(
                            $tanggal . ' 08:00:00'
                        );

                    $jamReferensiPulang =
                        \Carbon\Carbon::parse(
                            $tanggal . ' 16:00:00'
                        );
                }
            }


            // =================================================
            // SUSUN ACTIVITY
            //
            // DEFAULT:
            // Scan 1 = IN
            // Scan 2 = OUT
            // Scan 3 = IN
            // Scan 4 = OUT
            // dst.
            //
            // EXCEPTION:
            // Jika scan terakhir secara pola menjadi IN,
            // tetapi scan sebelumnya adalah OUT dan waktunya
            // sudah jauh setelah OUT tersebut, maka scan terakhir
            // dianggap sebagai PULANG.
            //
            // Contoh:
            //
            // 06:52 IN
            // 08:59 OUT
            // 09:18 IN
            // 15:46 OUT
            // 16:10 OUT  <-- pulang
            // =================================================

            // KODE BARU YAAA.........
            // =========================================================
            // SUSUN ACTIVITY
            //
            // DEFAULT:
            // Scan 1 = IN
            // Scan 2 = OUT
            // Scan 3 = IN
            // Scan 4 = OUT
            // dst.
            //
            // KHUSUS SHS/SMA:
            //
            // Jika terdapat pola:
            //
            // 06:51 IN
            // 16:11 OUT
            // 16:16 IN (secara pola)
            //
            // maka:
            //
            // 06:51 → Masuk
            // 16:11 → Keluar tanpa absen kembali
            // 16:16 → Pulang
            //
            // Unit lain tetap menggunakan pola normal.
            // =========================================================

            $activities = [];

            $totalScans = $items->count();


            // =========================================================
            // CEK APAKAH EMPLOYEE ADALAH SHS / SMA
            //
            // Menggunakan unit employee pada tanggal tersebut.
            // =========================================================

            $activityUnitId =
                $employeeUnitService->getUnitId(
                    $employee,
                    $tanggal
                );

            $activityUnit =
                Unit::find($activityUnitId);

            $isSmaActivity =
                $activityUnit
                &&
                in_array(
                    strtoupper(trim($activityUnit->code)),
                    [
                        'SHS',
                        'SMA',
                    ],
                    true
                );
            
            // =========================================================
            // KHUSUS SMA / SHS
            // Abaikan scan dengan waktu yang benar-benar sama.
            // Scan mentah di AttendanceLog tidak dihapus.
            // =========================================================

            if ($isSmaActivity) {
                $items = $items
                    ->unique(function ($item) {
                        return $item->parsed_time->format('Y-m-d H:i:s');
                    })
                    ->values();
            }

            // Hitung jumlah scan setelah duplikasi disaring.
            $totalScans = $items->count();

            // dd([
            //     'employee' => $employee->nama,
            //     'employee_unit_id' => $employee->unit_id,
            //     'activity_unit_id' => $activityUnitId,
            //     'activity_unit_code' => $activityUnit?->code,
            //     'is_sma_activity' => $isSmaActivity,
            //     'tanggal' => $tanggal,
            //     'scans' => $items->pluck('parsed_time')->map(
            //         fn ($time) => $time->format('H:i:s')
            //     )->values()->all(),
            // ]);


            // =========================================================
            // SUSUN SATU PER SATU SCAN
            // =========================================================

            foreach ($items as $index => $item) {

                // =====================================================
                // DEFAULT POLA
                // =====================================================

                $type =
                    ($index % 2 === 0)
                        ? 'in'
                        : 'out';

                $note =
                    $type === 'in'
                        ? 'Masuk'
                        : 'Keluar';


                // =====================================================
                // KHUSUS SMA/SHS
                //
                // Mendeteksi:
                //
                // OUT
                // lalu scan berikutnya berada di/setelah jam pulang
                //
                // Contoh:
                //
                // 06:51 IN
                // 16:11 OUT
                // 16:16 IN
                //
                // 16:16 nanti akan diubah menjadi PULANG
                // sehingga 16:11 berarti orang keluar tanpa
                // melakukan scan kembali.
                // =====================================================

                if (
                    $isSmaActivity
                    &&
                    $type === 'out'
                    &&
                    $index < ($totalScans - 1)
                ) {

                    $nextItem =
                        $items[$index + 1];

                    $nextTime =
                        $nextItem->parsed_time;


                    // =================================================
                    // Jika scan berikutnya sudah mencapai jam pulang,
                    // maka OUT sekarang dianggap:
                    //
                    // "Keluar tanpa absen kembali"
                    //
                    // Contoh:
                    //
                    // 16:11 OUT
                    // 16:16 IN → kemudian dianggap PULANG
                    // =================================================

                    if (
                        $nextTime->gte(
                            $jamReferensiPulang
                        )
                    ) {

                        $note =
                            'Keluar tanpa absen kembali';
                    }
                }


                // =====================================================
                // KHUSUS SCAN TERAKHIR
                //
                // Kalau scan terakhir secara pola adalah IN,
                // tetapi:
                //
                // - sebelumnya OUT
                // - waktunya sudah >= jam pulang
                //
                // maka scan terakhir dianggap PULANG.
                //
                // Contoh:
                //
                // 06:51 IN
                // 16:11 OUT
                // 16:16 IN
                //
                // 16:16 → PULANG
                // =====================================================

                if (
                    $index === ($totalScans - 1)
                    &&
                    $type === 'in'
                    &&
                    $index > 0
                    &&
                    $activities[$index - 1]['type'] === 'out'
                    &&
                    $item->parsed_time->gte(
                        $jamReferensiPulang
                    )
                ) {

                    $type = 'out';

                    $note = 'Pulang';
                }


                // =====================================================
                // SCAN TERAKHIR YANG MASIH IN
                //
                // Kalau scan terakhir belum dianggap pulang,
                // beri informasi bahwa scan pulang belum tercatat.
                // =====================================================

                if (
                    $index === ($totalScans - 1)
                    &&
                    $type === 'in'
                ) {

                    $note =
                        $totalScans === 1
                            ? 'Masuk (scan pulang tidak tercatat)'
                            : 'Masuk/Kembali (scan pulang tidak tercatat)';
                }


                // =====================================================
                // SIMPAN ACTIVITY
                // =====================================================

                $activities[] = [

                    'time' =>
                        $item->parsed_time
                            ->format('H:i:s'),

                    'type' =>
                        $type,

                    'note' =>
                        $note,
                ];
            }
            
            // $activities = [];

            // $totalScans = $items->count();

            // foreach ($items as $index => $item) {

            //     // =================================================
            //     // DEFAULT: BERDASARKAN URUTAN
            //     // =================================================
            //     if ($index % 2 === 0) {

            //         $type = 'in';
            //         $note = 'Masuk';

            //     } else {

            //         $type = 'out';
            //         $note = 'Keluar';
            //     }


            //     // =================================================
            //     // EXCEPTION SCAN TERAKHIR
            //     //
            //     // Jika secara pola scan terakhir = IN,
            //     // tetapi sebelumnya = OUT,
            //     // kita cek apakah ini kemungkinan scan pulang.
            //     //
            //     // Contoh:
            //     // 15:46 OUT
            //     // 16:10 IN (secara pola)
            //     //
            //     // → dianggap OUT / Pulang
            //     // =================================================
            //     if (
            //         $index === $totalScans - 1
            //         &&
            //         $type === 'in'
            //         &&
            //         $index > 0
            //     ) {

            //         $previousItem =
            //             $items[$index - 1];

            //         $previousTime =
            //             $previousItem->parsed_time;

            //         $currentTime =
            //             $item->parsed_time;

            //         $selisihMenit =
            //             $previousTime->diffInMinutes(
            //                 $currentTime
            //             );


            //         // =================================================
            //         // Jika scan terakhir cukup jauh dari OUT sebelumnya,
            //         // anggap sebagai scan pulang tambahan.
            //         //
            //         // Batas 15 menit:
            //         // 15:46 → 16:10 = 24 menit
            //         //
            //         // Tidak mengganggu kasus scan rapat:
            //         // 09:02 → 09:13 = 11 menit
            //         // =================================================
            //         if ($selisihMenit >= 15) {

            //             $type = 'out';

            //             $note =
            //                 'Pulang '
            //                 . '(scan masuk kembali tidak tercatat)';
            //         }
            //     }


            //     // =================================================
            //     // SCAN PERTAMA
            //     // =================================================
            //     if ($index === 0) {

            //         $type = 'in';
            //         $note = 'Masuk';
            //     }


            //     // =================================================
            //     // SCAN TERAKHIR = IN
            //     //
            //     // Hanya berlaku kalau memang tetap IN setelah
            //     // pengecekan exception di atas.
            //     // =================================================
            //     if (
            //         $index === $totalScans - 1
            //         &&
            //         $type === 'in'
            //     ) {

            //         $note =
            //             $totalScans === 1
            //                 ? 'Masuk (scan pulang tidak tercatat)'
            //                 : 'Masuk/Kembali (scan pulang tidak tercatat)';
            //     }


            //     // =================================================
            //     // SIMPAN ACTIVITY
            //     // =================================================
            //     $activities[] = [

            //         'time' =>
            //             $item->parsed_time
            //                 ->format('H:i:s'),

            //         'type' =>
            //             $type,

            //         'note' =>
            //             $note,
            //     ];
            // }


            // =================================================
            // CHECK IN
            // =================================================
            $firstActivity =
                $activities[0];


            $checkIn =
                $firstActivity['type'] === 'in'
                    ? $firstActivity['time']
                    : null;


            // =================================================
            // CHECK OUT
            // =================================================
            $lastActivity =
                $activities[
                    count($activities) - 1
                ];


            $checkOut =
                $lastActivity['type'] === 'out'
                    ? $lastActivity['time']
                    : null;


            // =================================================
            // TERLAMBAT
            //
            // LEMBUR DAN KEGIATAN RESMI
            // TIDAK DIHITUNG TERLAMBAT.
            // =================================================
            
            $late = 0;

            if (
                !$isLembur
                &&
                !$isKegiatanResmi
                &&
                $checkIn
            ) {

                $jamScanMasuk =
                    \Carbon\Carbon::parse(
                        $tanggal
                        . ' '
                        . $checkIn
                    );

                if (
                    $jamScanMasuk->gt(
                        $jamReferensiMasuk
                    )
                ) {

                    $selisihDetik =
                        $jamReferensiMasuk->diffInSeconds(
                            $jamScanMasuk
                        );

                    $late = (int) ceil(
                        $selisihDetik / 60
                    );
                }
            }

            // =================================================
            // STATUS
            // =================================================
            if ($isKegiatanResmi) {

                $status =
                    'kegiatan_resmi';

            } elseif ($isLembur) {

                $status =
                    'lembur';

            } else {

                $status =
                    'hadir';
            }


            // =================================================
            // SIMPAN ATTENDANCE
            // =================================================
            $attendance =
                Attendance::updateOrCreate(
                    [
                        'employee_id' =>
                            $employeeId,

                        'date' =>
                            $tanggal,
                    ],
                    [
                        'check_in' =>
                            $checkIn,

                        'check_out' =>
                            $checkOut,

                        'late_minutes' =>
                            $late,

                        'status' =>
                            $status,
                    ]
                );


            // =================================================
            // REBUILD ACTIVITIES
            // =================================================
            $attendance
                ->activities()
                ->delete();


            foreach (
                $activities as $activity
            ) {

                $attendance
                    ->activities()
                    ->create([
                        'time' =>
                            $activity['time'],

                        'type' =>
                            $activity['type'],

                        'note' =>
                            $activity['note'],
                    ]);
            }
        }


        return back()->with(
            'success',
            'Absensi berhasil diproses!'
        );
    }

    public function formIzin()
    {
        $employees = Employee::all();
        return view('pages.absensi.formIzin', compact('employees'));
    }

    public function formIzinStore(
        Request $request,
        ApprovalResolverService $approvalResolver,
        AnnualLeaveService $annualLeaveService,
        SpecialLeaveService $specialLeaveService,
        string $token
    ) {
        // =====================================================
        // VALIDASI TOKEN UNIT
        // =====================================================
        $tokenHash = hash(
            'sha256',
            $token
        );

        $formToken = UnitFormToken::where(
                'token_hash',
                $tokenHash
            )
            ->where(
                'is_active',
                true
            )
            ->first();

        if (!$formToken) {
            abort(404);
        }


        // =====================================================
        // JENIS IZIN
        // =====================================================
        $allowedTypes = [

            // Izin operasional
            'Izin Keluar Sementara',
            'Izin Terlambat',
            'Izin Pulang Awal',
            'Izin Tidak Masuk',
            'Sakit',

            // Dinas
            'Pergi Dinas',

            // Cuti
            'Cuti Tahunan',
            'Cuti Khusus',

            // Izin khusus / kepegawaian
            'Pernikahan Pegawai',
            'Pernikahan Anak Pegawai',
            'Istri Pegawai Melahirkan / Gugur Kandungan',
            'Suami/istri/anak/orangtua/mertua Pegawai masuk RS',
            'Suami/istri/anak/orangtua/mertua Pegawai meninggal dunia',
            'Izin Lainnya'
        ];


        $type = $request->input('type');

        $dinasMode = $request->input('dinas_mode');

        if ($type === 'Pergi Dinas') {
            $request->validate([
                'dinas_mode' => [
                    'required',
                    \Illuminate\Validation\Rule::in([
                        'parsial',
                        'sehari',
                        'beberapa_hari',
                    ]),
                ],
            ]);
        }

        // =====================================================
        // VALIDASI DASAR
        // =====================================================
        $rules = [

            'employee_id' => [
                'required',
                'exists:employees,id',
            ],

            'date_start' => [
                'required',
                'date',
            ],

            'type' => [
                'required',
                \Illuminate\Validation\Rule::in(
                    $allowedTypes
                ),
            ],

            'description' => [
                'nullable',
                'string',
                'max:500',
            ],

            'attachment' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:2048',
            ],
        ];


        // =====================================================
        // IZIN PARSIAL
        //
        // Hanya berlaku satu tanggal.
        // =====================================================
        $isPartialPermission = in_array(
            $type,
            [
                'Izin Keluar Sementara',
                'Izin Terlambat',
                'Izin Pulang Awal',
            ],
            true
        ) || (
            $type === 'Pergi Dinas'
            && $dinasMode === 'parsial'
        );


        if ($isPartialPermission) {

            // Tanggal selesai tidak wajib.
            // Nanti otomatis = tanggal mulai.
            $rules['date_end'] = [
                'nullable',
                'date',
            ];

        } else {

            // Izin sehari penuh / beberapa hari
            $rules['date_end'] = [
                'required',
                'date',
                'after_or_equal:date_start',
            ];
        }


        // =====================================================
        // JAM
        // =====================================================

        // -----------------------------------------------------
        // IZIN KELUAR / KEPERLUAN PRIBADI
        //
        // Wajib:
        // jam keluar + jam kembali
        // -----------------------------------------------------
        if (
            $type === 'Izin Keluar Sementara'
            || (
                $type === 'Pergi Dinas'
                && $dinasMode === 'parsial'
            )
        ) {
            $rules['time_start'] = [
                'required',
                'date_format:H:i',
            ];

            $rules['time_end'] = [
                'required',
                'date_format:H:i',
                'after:time_start',
            ];
        }

        // -----------------------------------------------------
        // IZIN TERLAMBAT
        //
        // time_start kita gunakan sebagai
        // jam perkiraan datang.
        // -----------------------------------------------------
        elseif (
            in_array(
                $type,
                [
                    'Izin Terlambat',
                    'Izin Pulang Awal',
                ],
                true
            )
        ) {

            $rules['time_start'] = [
                'required',
                'date_format:H:i',
            ];

            $rules['time_end'] = [
                'nullable',
                'date_format:H:i',
            ];

        }

        // -----------------------------------------------------
        // IZIN SEHARI PENUH
        //
        // Tidak membutuhkan jam.
        // -----------------------------------------------------
        else {

            $rules['time_start'] = [
                'nullable',
                'date_format:H:i',
            ];

            $rules['time_end'] = [
                'nullable',
                'date_format:H:i',
            ];
        }


        // =====================================================
        // VALIDASI
        // =====================================================
        $validated = $request->validate(
            $rules,
            [
                'employee_id.required' =>
                    'Nama karyawan wajib dipilih.',

                'date_start.required' =>
                    'Tanggal mulai wajib diisi.',

                'date_end.required' =>
                    'Tanggal selesai wajib diisi.',

                'date_end.after_or_equal' =>
                    'Tanggal selesai tidak boleh sebelum tanggal mulai.',

                'type.required' =>
                    'Jenis izin wajib dipilih.',

                'type.in' =>
                    'Jenis izin tidak valid.',

                'time_start.required' =>
                    'Jam wajib diisi untuk jenis izin ini.',

                'time_end.required' =>
                    'Jam kembali wajib diisi.',

                'time_end.after' =>
                    'Jam kembali harus setelah jam keluar.',

                'attachment.mimes' =>
                    'Lampiran hanya boleh JPG, JPEG, PNG, atau PDF.',

                'attachment.max' =>
                    'Ukuran lampiran maksimal 2 MB.',
            ]
        );

        // INI KODE LAMA YANG BACK BULAN
        // =====================================================
        // BATAS TANGGAL IZIN
        //
        // Mulai November 2026:
        // tidak boleh mengajukan izin untuk bulan sebelumnya.
        //
        // Contoh:
        // 10 November 2026 -> minimal 1 November 2026
        // 10 Desember 2026 -> minimal 1 Desember 2026
        //
        // September & Oktober 2026 tetap tidak dibatasi.
        // =====================================================

        $today =
            \Carbon\Carbon::today();

        $permissionRestrictionStart =
            \Carbon\Carbon::create(
                2026,
                11,
                1
            );


        if (
            $today->greaterThanOrEqualTo(
                $permissionRestrictionStart
            )
        ) {

            $minimumDate =
                $today->copy()->startOfMonth();


            $dateStart =
                \Carbon\Carbon::parse(
                    $validated['date_start']
                );


            if (
                $dateStart->lt(
                    $minimumDate
                )
            ) {

                return back()
                    ->withErrors([
                        'date_start' =>
                            'Mulai November 2026, pengajuan izin tidak dapat dilakukan untuk bulan sebelumnya. Silakan pilih tanggal pada bulan berjalan atau bulan setelahnya.',
                    ])
                    ->withInput();
            }


            // Untuk izin beberapa hari,
            // tanggal selesai juga tidak boleh mundur
            // melewati bulan berjalan.
            if (
                !$isPartialPermission
                &&
                !empty($validated['date_end'])
            ) {

                $dateEnd =
                    \Carbon\Carbon::parse(
                        $validated['date_end']
                    );


                if (
                    $dateEnd->lt(
                        $minimumDate
                    )
                ) {

                    return back()
                        ->withErrors([
                            'date_end' =>
                                'Tanggal selesai tidak boleh berada pada bulan sebelum bulan berjalan.',
                        ])
                        ->withInput();
                }
            }
        }

        // =====================================================
        // CEK EMPLOYEE SESUAI UNIT TOKEN
        // =====================================================
        $employee = Employee::where(
                'id',
                $validated['employee_id']
            )
            ->where(
                'unit_id',
                $formToken->unit_id
            )
            ->first();

        if (!$employee) {

            abort(
                403,
                'Karyawan tidak sesuai dengan unit form.'
            );
        }

        // =====================================================
        // VALIDASI CUTI TAHUNAN
        // =====================================================
        if ($type === 'Cuti Tahunan') {

            $leaveData = $annualLeaveService->validateRequest(
                $employee,
                $validated['date_start'],
                $validated['date_end']
            );

            if (
                $leaveData['balance']
                < $leaveData['working_days']
            ) {
                return back()
                    ->withErrors([
                        'date_end' =>
                            'Sisa cuti tahunan hanya '
                            . $leaveData['balance']
                            . ' hari, sedangkan rentang yang dipilih '
                            . 'membutuhkan '
                            . $leaveData['working_days']
                            . ' hari kerja.',
                    ])
                    ->withInput();
            }
        }

        // =====================================================
        // VALIDASI CUTI KHUSUS
        // =====================================================
        if ($type === 'Cuti Khusus') {

            $leaveData = $specialLeaveService->validateRequest(
                $employee,
                $validated['date_start'],
                $validated['date_end']
            );

            if (
                $leaveData['balance']
                < $leaveData['working_days']
            ) {
                return back()
                    ->withErrors([
                        'date_end' =>
                            'Sisa Cuti Khusus hanya '
                            . $leaveData['balance']
                            . ' hari, sedangkan rentang yang dipilih '
                            . 'membutuhkan '
                            . $leaveData['working_days']
                            . ' hari kerja.',
                    ])
                    ->withInput();
            }
        }


        // =====================================================
        // NORMALISASI TANGGAL / JAM
        // =====================================================

        if ($isPartialPermission) {

            // Izin parsial hanya berlaku satu hari
            $dateEnd =
                $validated['date_start'];

        } else {

            $dateEnd =
                $validated['date_end'];
        }


        // -----------------------------------------------------
        // IZIN FULL DAY
        //
        // Pastikan tidak ada jam lama/stale yang tersimpan.
        // -----------------------------------------------------
        if (!$isPartialPermission) {

            $timeStart = null;
            $timeEnd   = null;

        }

        // -----------------------------------------------------
        // IZIN TERLAMBAT
        // -----------------------------------------------------
        elseif (
            in_array(
                $type,
                [
                    'Izin Terlambat',
                    'Izin Pulang Awal',
                ],
                true
            )
        ) {

            $timeStart =
                $validated['time_start'];

            $timeEnd =
                null;

        }

        // -----------------------------------------------------
        // IZIN KELUAR / KEPERLUAN PRIBADI
        // -----------------------------------------------------
        else {

            $timeStart =
                $validated['time_start'];

            $timeEnd =
                $validated['time_end'];
        }


        // =====================================================
        // CARI APPROVER
        // =====================================================
        $approver = $approvalResolver->resolve(
            $employee
        );


        // =====================================================
        // UPLOAD LAMPIRAN
        // =====================================================
        $filePath = null;

        if ($request->hasFile('attachment')) {

            $file = $request->file(
                'attachment'
            );

            if (!$file->isValid()) {

                return back()
                    ->withErrors([
                        'attachment' =>
                            'File gagal diupload. Silakan coba lagi.'
                    ])
                    ->withInput();
            }

            $filePath = $file->store(
                'izin_files',
                'public'
            );
        }


        // =====================================================
        // SIMPAN IZIN
        // =====================================================
        AttendancePermission::create([

            'employee_id' =>
                $employee->id,

            'date_start' =>
                $validated['date_start'],

            'date_end' =>
                $dateEnd,

            'time_start' =>
                $timeStart,

            'time_end' =>
                $timeEnd,

            'type' =>
                $type,
            
            'dinas_mode' =>
                $type === 'Pergi Dinas'
                    ? $dinasMode
                    : null,

            'description' =>
                $validated['description']
                ?? null,

            'attachment' =>
                $filePath,


            // =================================================
            // APPROVAL
            // =================================================
            'status' =>
                AttendancePermission::STATUS_PENDING,

            'approver_user_id' =>
                $approver?->id,

            'approved_by' =>
                null,

            'approved_at' =>
                null,

            'approval_note' =>
                null,
        ]);


        // =====================================================
        // SUCCESS
        // =====================================================

        return redirect()->route('formIzinSuccess');
        // return back()->with(
        //     'success',
        //     '✅ Pengajuan izin berhasil dikirim dan menunggu persetujuan pimpinan.'
        // );
    }

    public function formIzinSuccess()
    {
        return view('pages.absensi.success');
    }

    public function generateAttendance()
    {
        $logs = AttendanceLog::orderBy('scan_time')->get()
            ->groupBy(function ($item) {
                return $item->employee_id . '-' . date('Y-m-d', strtotime($item->scan_time));
            });

        foreach ($logs as $group) {

            $first = $group->first();
            $last  = $group->last();

            $date = date('Y-m-d', strtotime($first->scan_time));

            Attendance::updateOrCreate(
                [
                    'employee_id' => $first->employee_id,
                    'date' => $date
                ],
                [
                    'check_in'  => $first->scan_time,
                    'check_out' => $last->scan_time,
                    'late_minutes' => 0
                ]
            );
        }

        return back()->with('success', 'Generate attendance berhasil!');
    }

    public function export(Request $request)
    {
        $this->abortIfKepalaBidang();

        // =====================================================
        // USER LOGIN
        // =====================================================
        $user = auth()->user();


        // =====================================================
        // SECURITY UNIT
        // =====================================================
        $kepsekUnitId =
            $this->getKepalaSekolahUnitId();


        $isTU =
            $user
            && method_exists($user, 'isTU')
            && $user->isTU();


        $tuUnitId =
            $isTU
                ? $user->unit_id
                : null;


        // =====================================================
        // TU WAJIB PUNYA UNIT
        // =====================================================
        if (
            $isTU
            &&
            !$tuUnitId
        ) {

            abort(
                403,
                'Akun TU belum memiliki unit.'
            );
        }


        // =====================================================
        // UNIT EXPORT
        //
        // Kepala Sekolah = unit dari employee login
        // TU             = unit dari users.unit_id
        // Admin          = unit dari request
        // =====================================================
        $lockedUnitId =
            $isTU
                ? (int) $tuUnitId
                : (
                    $kepsekUnitId !== null
                        ? (int) $kepsekUnitId
                        : null
                );


        if ($lockedUnitId !== null) {

            // =============================================
            // KEPALA SEKOLAH / TU
            // Unit dari request TIDAK dipercaya
            // =============================================

            $unitId =
                $lockedUnitId;

        } else {

            // =============================================
            // ADMIN / ROLE LAIN
            // =============================================

            $unitId =
                $request->filled('unit_id')
                    ? (int) $request->unit_id
                    : null;
        }


        // =====================================================
        // TANGGAL
        // =====================================================
        $startDate =
            $request->start_date;

        $endDate =
            $request->end_date;


        // =====================================================
        // DEFAULT TANGGAL
        // =====================================================
        if (
            !$startDate
            ||
            !$endDate
        ) {

            $startDate =
                \Carbon\Carbon::now()
                    ->startOfMonth()
                    ->toDateString();

            $endDate =
                \Carbon\Carbon::now()
                    ->endOfMonth()
                    ->toDateString();
        }


        // =====================================================
        // NAMA UNIT
        // =====================================================
        if ($unitId) {

            $unit =
                Unit::find($unitId);

            $namaUnit =
                $unit
                    ? $unit->nama
                    : 'Unit';

        } else {

            $namaUnit =
                'Semua_Unit';
        }


        // =====================================================
        // NAMA KEPALA SEKOLAH UNTUK TTD
        // =====================================================
        $namaTtd = null;


        if ($unitId) {

            $kepalaSekolah =
                Employee::where(
                    'unit_id',
                    $unitId
                )
                ->where(
                    'role',
                    'Kepala Sekolah'
                )
                ->orderBy('nama')
                ->first();


            if ($kepalaSekolah) {

                $namaTtd =
                    $kepalaSekolah->nama;
            }
        }


        // =====================================================
        // FALLBACK
        //
        // Kalau yang export adalah Kepala Sekolah
        // dan data employee ditemukan dari akun login,
        // gunakan nama dirinya.
        // =====================================================
        if (
            !$namaTtd
            &&
            $kepsekUnitId !== null
            &&
            $user?->employee_id
        ) {

            $namaTtd =
                Employee::where(
                    'id',
                    $user->employee_id
                )
                ->value('nama');
        }


        // =====================================================
        // FALLBACK TERAKHIR
        // =====================================================
        if (!$namaTtd) {

            $namaTtd =
                '-';
        }


        // =====================================================
        // NAMA FILE
        // =====================================================
        $namaFile =
            'Rekap_Absensi_' .
            $namaUnit . '_' .
            \Carbon\Carbon::parse(
                $startDate
            )->format('d-m-Y') .
            '_sampai_' .
            \Carbon\Carbon::parse(
                $endDate
            )->format('d-m-Y') .
            '.xlsx';


        // =====================================================
        // DOWNLOAD
        // =====================================================
        return \Maatwebsite\Excel\Facades\Excel::download(

            new \App\Exports\AttendanceExport(
                $startDate,
                $endDate,
                $unitId,
                $namaTtd
            ),

            $namaFile
        );
    }
}