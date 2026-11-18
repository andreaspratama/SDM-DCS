
@extends('layouts.admin')

@section('title')
    Detail Absensi
@endsection

@section('content')

<main class="app-main">

    <div class="app-content-header">
        <div class="container-fluid">
            <h1 class="mb-3">
                Detail Absensi - {{ $employee->nama }} ({{ $employee->unit->nama ?? '-' }})
            </h1>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
            <form method="GET" class="mb-3">
                <div style="display:flex; gap:10px; align-items:center;">
                    
                    <input type="date" name="start" value="{{ request('start') }}" class="form-control">
                    <input type="date" name="end" value="{{ request('end') }}" class="form-control">

                    <button class="btn btn-primary">Filter</button>

                    <a href="{{ route('absensi.detailRange', $employee->id) }}" 
                    class="btn btn-secondary">
                    Reset
                    </a>
                </div>
            </form>
            <div style="
                margin-bottom:15px;
                padding:15px;
                background:#f8f9fa;
                border-radius:10px;
                border:1px solid #ddd;
            ">
                <b>📊 Statistik Periode</b>

                <div style="display:flex; flex-wrap:wrap; gap:15px; margin-top:10px; font-size:14px;">
                    <div>📅 Hari Kerja: <b>{{ $summary['total_hari_kerja'] }}</b></div>

                    <div>📄 Izin: <b>{{ $summary['izin'] }}</b></div>

                    <div>✔ Hadir: <b>{{ $summary['hadir'] }}</b></div>

                    <div style="color:red;">
                        ⏰ Terlambat:
                        <b>{{ $summary['telat'] }}x</b>

                        @if($summary['total_menit_telat'] > 0)
                            <span>
                                ({{ $summary['total_menit_telat'] }} menit)
                            </span>
                        @endif
                    </div>

                    <div style="color:orange;">
                        🏃 Pulang Cepat:
                        <b>{{ $summary['pulang_cepat'] }}x</b>

                        @if($summary['total_menit_pulang_cepat'] > 0)
                            <span>
                                ({{ $summary['total_menit_pulang_cepat'] }} menit)
                            </span>
                        @endif
                    </div>

                    <div style="color:#856404;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Tidak Masuk:
                        <b>{{ $summary['tidak_masuk'] }}x</b>
                    </div>

                    <div style="color:#dc3545;">
                        <i class="fa-solid fa-circle-question me-1"></i>
                        Tanpa Keterangan:
                        <b>{{ $summary['tanpa_keterangan'] }}x</b>
                    </div>

                    <div style="color:#087990;">
                        <i class="fa-solid fa-calendar-check me-1"></i>
                        Hari Kerja Khusus:
                        <b>{{ $summary['hari_kerja_khusus'] ?? 0 }}x</b>
                    </div>

                    <div style="color:#0284c7;">
                        <i class="fa-solid fa-people-group me-1"></i>

                        Kegiatan Resmi:
                        <b>{{ $summary['kegiatan_resmi'] ?? 0 }}x</b>
                    </div>

                    <div style="color:#6f42c1;">
                        <i class="fa-solid fa-business-time me-1"></i>

                        Lembur:
                        <b>
                            {{ $summary['hari_lembur'] ?? 0 }}x
                        </b>
                    </div>

                    <div style="color:#6f42c1;">
                        <i class="fa-solid fa-clock me-1"></i>

                        Jam Lembur:
                        <b>
                            {{ $summary['total_jam_lembur_jam'] ?? 0 }} jam
                        </b>
                    </div>

                    <div style="color:#dc3545;">
                        🚨 Keluar Tanpa Izin: <b>{{ $summary['keluar_tanpa_izin'] }}x</b>
                    </div>

                    <div style="color:#0d6efd;">
                        🕒 Total Jam Kerja: <b>{{ $summary['total_jam_keluar_jam'] }} jam</b>
                    </div>

                </div>
            </div>
            <div class="card">
                <div class="card-body">

                    @foreach($data as $row)

                    @php

    // =====================================================
    // DATA DASAR
    // =====================================================
    $att = $row['absen'] ?? null;

    $jamMasuk =
        optional($att)->check_in;

    $jamPulang =
        optional($att)->check_out;


    // =====================================================
    // STATUS DARI CONTROLLER
    //
    // Jangan hitung ulang status di Blade.
    // Controller sudah menentukan:
    //
    // HADIR
    // IZIN
    // HARI_KERJA_KHUSUS
    // KEGIATAN_RESMI
    // LEMBUR
    // ALPHA
    // =====================================================
    $status =
        $row['status']
        ?? 'ALPHA';


    // =====================================================
    // FLAG
    // =====================================================
    $isLembur =
        (bool) (
            $row['is_lembur']
            ?? false
        );

    $isKegiatanResmi =
        (bool) (
            $row['is_kegiatan_resmi']
            ?? false
        );

    $isHariKerjaKhusus =
        (bool) (
            $row['is_hari_kerja_khusus']
            ?? false
        );


    // =====================================================
    // JADWAL
    //
    // PENTING:
    // Lembur dan Kegiatan Resmi bisa jadwal = NULL.
    //
    // Karena itu JANGAN lagi pakai:
    //
    // $row['jadwal']['jam_masuk']
    //
    // secara langsung.
    // =====================================================
    $jamMasukStandar =
        $row['jadwal']['jam_masuk']
        ?? null;

    $jamPulangStandar =
        $row['jadwal']['jam_pulang']
        ?? null;


    // =====================================================
    // APAKAH HARI REGULER?
    //
    // Hanya hari reguler yang boleh dihitung:
    //
    // - terlambat
    // - pulang cepat
    // - keluar tanpa izin
    // =====================================================
    $isHariReguler =
        !in_array(
            $status,
            [
                'HARI_KERJA_KHUSUS',
                'KEGIATAN_RESMI',
                'LEMBUR'
            ],
            true
        );


    // =====================================================
    // CARI IZIN TERLAMBAT
    // =====================================================
    $izinTerlambat = $row['izin']->first(
        function ($permission) {

            return
                $permission->type === 'Izin Terlambat'
                &&
                $permission->time_start;
        }
    );


    // =====================================================
    // CARI IZIN PULANG AWAL
    // =====================================================
    $izinPulangAwal = $row['izin']->first(
        function ($permission) {

            return
                $permission->type === 'Izin Pulang Awal'
                &&
                $permission->time_start;
        }
    );


    // =====================================================
    // TELAT
    // =====================================================
    $telat =
        $isHariReguler
        && $jamMasuk
        && $jamMasukStandar
        && $jamMasuk > $jamMasukStandar;


    $telatDenganIzin = false;


    if (
        $telat
        &&
        $izinTerlambat
    ) {

        $jamMasukAktual =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $jamMasuk
            );

        $batasIzin =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $izinTerlambat->time_start
            )
            ->addMinutes(5);


        if (
            $jamMasukAktual->lte(
                $batasIzin
            )
        ) {

            $telatDenganIzin = true;
            $telat = false;
        }
    }


    // =====================================================
    // PULANG CEPAT
    // =====================================================
    $pulangCepat =
        $isHariReguler
        && $jamPulang
        && $jamPulangStandar
        && $jamPulang < $jamPulangStandar;


    $pulangAwalDenganIzin = false;


    if (
        $pulangCepat
        &&
        $izinPulangAwal
    ) {

        $jamPulangAktual =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $jamPulang
            );


        $batasIzin =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $izinPulangAwal->time_start
            )
            ->subMinutes(5);


        if (
            $jamPulangAktual->gte(
                $batasIzin
            )
        ) {

            $pulangAwalDenganIzin = true;
            $pulangCepat = false;
        }
    }


    // =====================================================
    // WARNA CARD
    // =====================================================
    $color = match($status) {

        'LEMBUR' => [
            'border' => '#6f42c1',
            'bg' => '#f3edff',
            'text' => '#6f42c1'
        ],

        'KEGIATAN_RESMI' => [
            'border' => '#0284c7',
            'bg' => '#e0f2fe',
            'text' => '#0369a1'
        ],

        'HADIR' => [
            'border' => '#28a745',
            'bg' => '#eafaf1',
            'text' => 'green'
        ],

        'IZIN' => [
            'border' => '#0d6efd',
            'bg' => '#e7f1ff',
            'text' => 'blue'
        ],

        'HARI_KERJA_KHUSUS' => [
            'border' => '#0dcaf0',
            'bg' => '#e8f8fc',
            'text' => '#087990'
        ],

        'ALPHA',
        'TANPA_KETERANGAN' => [
            'border' => '#ffc107',
            'bg' => '#fff8e1',
            'text' => '#856404'
        ],

        default => [
            'border' => '#dc3545',
            'bg' => '#fdecea',
            'text' => 'red'
        ]
    };


    // =====================================================
    // TIMELINE
    // =====================================================
    $timeline = [];

    // =====================================================
    // TERLAMBAT DENGAN IZIN
    // =====================================================
    if ($telatDenganIzin) {

        $timeline[] = [

            'text' =>
                '✅ Terlambat Dengan Izin'
                . ' (Datang: '
                . $jamMasuk
                . ')',

            'color' =>
                '#0d6efd',
        ];
    }


    // =====================================================
    // PULANG AWAL DENGAN IZIN
    // =====================================================
    if ($pulangAwalDenganIzin) {

        $timeline[] = [

            'text' =>
                '✅ Pulang Awal Dengan Izin'
                . ' (Pulang: '
                . $jamPulang
                . ')',

            'color' =>
                '#0d6efd',
        ];
    }

    // =====================================================
    // TERLAMBAT
    // =====================================================
    if ($telat) {

        $standarMasukFix =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $jamMasukStandar
            );

        $masukFix =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $jamMasuk
            );

        $selisihDetik =
            $standarMasukFix->diffInSeconds(
                $masukFix
            );

        $menitTelat = (int) ceil(
            $selisihDetik / 60
        );

        $timeline[] = [
            'text' =>
                '⏰ Terlambat: '
                . $menitTelat
                . ' menit',

            'color' =>
                '#dc2626',
        ];
    }


    // =====================================================
    // IZIN
    // =====================================================
    if (
        isset($row['izin'])
        && $row['izin']
        && $row['izin']->count()
    ) {

        foreach ($row['izin'] as $izinItem) {

            if (
                $izinItem->time_start
                && $izinItem->time_end
            ) {

                $timeline[] = [

                    'text' =>
                        '📄 '
                        . $izinItem->time_start
                        . ' - '
                        . $izinItem->time_end
                        . ' → '
                        . $izinItem->type,

                    'color' =>
                        '#0d6efd',
                ];
            }
        }
    }

        // =====================================================
        // KELUAR SEMENTARA: OUT -> IN
        // Berlaku untuk semua unit.
        // Izin yang membebaskan kejadian hanya
        // Izin Keluar Sementara yang disetujui.
        // =====================================================
        if (
            $isHariReguler
            && $att
            && $att->activities
            && $jamMasukStandar
            && $jamPulangStandar
        ) {
            $activitiesKeluar =
                $att->activities
                    ->sortBy('time')
                    ->values();

            $standarMasukKeluar =
                \Carbon\Carbon::parse(
                    $row['tanggal'] . ' ' . $jamMasukStandar
                );

            $standarPulangKeluar =
                \Carbon\Carbon::parse(
                    $row['tanggal'] . ' ' . $jamPulangStandar
                );

            for (
                $i = 0;
                $i < $activitiesKeluar->count() - 1;
                $i++
            ) {
                $currentKeluar = $activitiesKeluar[$i];
                $nextKeluar = $activitiesKeluar[$i + 1];

                // Hanya pasangan OUT -> IN.
                if (
                    $currentKeluar->type !== 'out'
                    || $nextKeluar->type !== 'in'
                ) {
                    continue;
                }

                $jamKeluarEvent =
                    \Carbon\Carbon::parse(
                        $row['tanggal'] . ' ' . $currentKeluar->time
                    );

                $jamKembaliEvent =
                    \Carbon\Carbon::parse(
                        $row['tanggal'] . ' ' . $nextKeluar->time
                    );

                // Abaikan scan sebelum jam masuk atau saat/setelah jam pulang.
                if (
                    $jamKeluarEvent->lt($standarMasukKeluar)
                    || $jamKeluarEvent->gte($standarPulangKeluar)
                    || !$jamKembaliEvent->gt($jamKeluarEvent)
                ) {
                    continue;
                }

                $adaIzinKeluarEvent = false;

                if (
                    isset($row['izin'])
                    && $row['izin']
                ) {
                    foreach ($row['izin'] as $izinKeluarEvent) {
                        if (
                            $izinKeluarEvent->type !== 'Izin Keluar Sementara'
                            || !$izinKeluarEvent->time_start
                            || !$izinKeluarEvent->time_end
                        ) {
                            continue;
                        }

                        $izinMulaiEvent =
                            \Carbon\Carbon::parse(
                                $row['tanggal'] . ' '
                                . $izinKeluarEvent->time_start
                            );

                        $izinSelesaiEvent =
                            \Carbon\Carbon::parse(
                                $row['tanggal'] . ' '
                                . $izinKeluarEvent->time_end
                            );

                        if (
                            $izinMulaiEvent->lte($jamKeluarEvent)
                            && $izinSelesaiEvent->gte($jamKembaliEvent)
                        ) {
                            $adaIzinKeluarEvent = true;
                            break;
                        }
                    }
                }

                $durasiKeluarEvent =
                    (int) $jamKeluarEvent->diffInMinutes(
                        $jamKembaliEvent
                    );

                $waktuKeluarEvent =
                    $jamKeluarEvent->format('H:i');

                $waktuKembaliEvent =
                    $jamKembaliEvent->format('H:i');

                if ($adaIzinKeluarEvent) {
                    $timeline[] = [
                        'text' =>
                            'Keluar sementara dengan izin: '
                            . $waktuKeluarEvent
                            . ' - '
                            . $waktuKembaliEvent
                            . ' ('
                            . $durasiKeluarEvent
                            . ' menit)',

                        'color' => '#16a34a',
                    ];
                } else {
                    $timeline[] = [
                        'text' =>
                            'Keluar tanpa izin: '
                            . $waktuKeluarEvent
                            . ' - '
                            . $waktuKembaliEvent
                            . ' ('
                            . $durasiKeluarEvent
                            . ' menit)',

                        'color' => '#dc2626',
                    ];
                }
            }

            // TAMBAHAN KODE BARU UNTUK SCAN IN OUT IN OUT
            // =====================================================
            // OUT -> OUT
            // KELUAR TANPA SCAN MASUK KEMBALI
            //
            // Contoh:
            // 07:30 IN
            // 10:14 OUT
            // 15:39 OUT
            // =====================================================

            $unitCodeScan =
                strtoupper(trim((string) ($employee->unit->code ?? '')));

            $unitNamaScan =
                strtolower((string) ($employee->unit->nama ?? ''));

            $isSmaScan =
                in_array($unitCodeScan, ['SMA', 'SHS'], true);

            $isTkTamaScan =
                str_contains($unitNamaScan, 'tama')
                ||
                str_contains(strtolower($unitCodeScan), 'tama')
                ||
                $unitCodeScan === 'TM';

            if (!$isSmaScan && !$isTkTamaScan) {

                for (
                    $i = 0;
                    $i < $activitiesKeluar->count();
                    $i++
                ) {

                    $current = $activitiesKeluar[$i];

                    if ($current->type !== 'out') {
                        continue;
                    }

                    // Hanya mulai dari OUT pertama.
                    if (
                        $i > 0
                        &&
                        $activitiesKeluar[$i - 1]->type === 'out'
                    ) {
                        continue;
                    }

                    $indexAkhir = $i;

                    // Cari OUT terakhir dalam rangkaian.
                    for (
                        $j = $i + 1;
                        $j < $activitiesKeluar->count();
                        $j++
                    ) {

                        if ($activitiesKeluar[$j]->type !== 'out') {
                            break;
                        }

                        $indexAkhir = $j;
                    }

                    // Harus ada OUT berikutnya.
                    if ($indexAkhir === $i) {
                        continue;
                    }

                    $scanTerakhir =
                        $activitiesKeluar[$indexAkhir];

                    $jamKeluar =
                        \Carbon\Carbon::parse(
                            $row['tanggal'] . ' ' . $current->time
                        );

                    $jamScanTerakhir =
                        \Carbon\Carbon::parse(
                            $row['tanggal'] . ' ' . $scanTerakhir->time
                        );

                    // Scan keluar pertama harus sebelum jadwal pulang.
                    // Scan OUT terakhir harus saat/setelah jadwal pulang.
                    if (
                        $jamKeluar->lt($standarMasukKeluar)
                        ||
                        $jamKeluar->gte($standarPulangKeluar)
                        ||
                        $jamScanTerakhir->lt($standarPulangKeluar)
                    ) {
                        continue;
                    }

                    $durasi =
                        (int) $jamKeluar->diffInMinutes(
                            $jamScanTerakhir
                        );

                    $timeline[] = [
                        'text' =>
                            '🚨 Keluar tanpa scan masuk kembali: '
                            . $durasi
                            . ' menit ('
                            . $jamKeluar->format('H:i')
                            . ' - '
                            . $jamScanTerakhir->format('H:i')
                            . ')',

                        'color' => '#dc2626',
                    ];
                }
            }
        }


    // =====================================================
    // KHUSUS SMA / SHS
    // KELUAR TANPA ABSEN KEMBALI
    //
    // Contoh:
    // 06:51 IN
    // 16:11 OUT
    // 16:16 OUT
    //
    // Hasil:
    // 16:11 - 16:16 = 5 menit
    // =====================================================
    // =====================================================
    // DETEKSI UNIT SMA / SHS
    // Harus didefinisikan sebelum digunakan.
    // =====================================================

    $isSmaShs =
        $employee->unit
        &&
        in_array(
            strtoupper(
                trim(
                    (string) ($employee->unit->code ?? '')
                )
            ),
            [
                'SHS',
                'SMA',
            ],
            true
        );

    if (
        $isSmaShs
        &&
        $isHariReguler
        &&
        $att
        &&
        $att->activities
        &&
        $jamMasukStandar
        &&
        $jamPulangStandar
    ) {

        $activitiesSma =
            $att->activities
                ->sortBy('time')
                ->values();

        // Standar pulang untuk tanggal yang sedang ditampilkan.
        $standarPulangSma =
            \Carbon\Carbon::parse(
                $row['tanggal']
                . ' '
                . $jamPulangStandar
            );

        for (
            $i = 0;
            $i < $activitiesSma->count() - 1;
            $i++
        ) {

            $current =
                $activitiesSma[$i];

            $next =
                $activitiesSma[$i + 1];

            // Hanya pasangan OUT -> OUT.
            if (
                $current->type !== 'out'
                ||
                $next->type !== 'out'
            ) {
                continue;
            }

            $jamKeluarSma =
                \Carbon\Carbon::parse(
                    $row['tanggal']
                    . ' '
                    . $current->time
                );

            $jamBerikutnyaSma =
                \Carbon\Carbon::parse(
                    $row['tanggal']
                    . ' '
                    . $next->time
                );

            // Abaikan jika scan berikutnya masih sebelum
            // jam pulang standar.
            if (
                $jamBerikutnyaSma->lt(
                    $standarPulangSma
                )
            ) {
                continue;
            }

            // Durasi dari scan OUT pertama ke OUT berikutnya.
            $durasiKeluarSma =
                (int) $jamKeluarSma->diffInMinutes(
                    $jamBerikutnyaSma
                );

            $timeline[] = [

                'text' =>
                    '🚨 Keluar tanpa absen kembali: '
                    . $durasiKeluarSma
                    . ' menit ('
                    . substr((string) $current->time, 0, 5)
                    . ' - '
                    . substr((string) $next->time, 0, 5)
                    . ')',

                'color' => '#dc2626',
            ];
        }
    }

// =====================================================
// KHUSUS TK TAMA
// DETAIL SCAN TAMBAHAN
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


if (
    $isTkTama
    &&
    $att
    &&
    $att->activities
) {

    $activitiesTkTama =
        $att->activities
            ->sortBy('time')
            ->values();


    for (
        $i = 0;
        $i < $activitiesTkTama->count() - 1;
        $i++
    ) {

        $current =
            $activitiesTkTama[$i];

        $next =
            $activitiesTkTama[$i + 1];


        // =================================================
        // IN → IN
        //
        // Contoh:
        // 06:49 IN
        // 11:00 IN
        // 16:02 OUT
        //
        // Hasil:
        // Scan Masuk Tambahan: 11:00
        // =================================================
        if (
            $current->type === 'in'
            &&
            $next->type === 'in'
        ) {

            $timeline[] = [

                'text' =>
                    '🔵 Scan Masuk Tambahan: '
                    . $next->time,

                'color' =>
                    '#0d6efd',
            ];

            continue;
        }


        // =================================================
        // OUT → OUT
        //
        // Contoh:
        // 06:48 IN
        // 10:50 OUT
        // 15:06 OUT
        //
        // Hasil:
        // Keluar Tanpa Scan Masuk Kembali:
        // 256 menit (10:50 - 15:06)
        // =================================================
        if (
            $current->type === 'out'
            &&
            $next->type === 'out'
        ) {

            $jamKeluarTk =
                \Carbon\Carbon::parse(
                    $row['tanggal']
                    . ' '
                    . $current->time
                );


            $jamCheckoutTk =
                \Carbon\Carbon::parse(
                    $row['tanggal']
                    . ' '
                    . $next->time
                );


            $durasiTk = 0;


            if (
                $jamKeluarTk->lt(
                    $jamCheckoutTk
                )
            ) {

                $durasiTk =
                    (int) $jamKeluarTk
                        ->diffInMinutes(
                            $jamCheckoutTk
                        );
            }


            $timeline[] = [

                'text' =>
                    '🚨 Keluar Tanpa Scan Masuk Kembali: '
                    . $durasiTk
                    . ' menit ('
                    . $current->time
                    . ' - '
                    . $next->time
                    . ')',

                'color' =>
                    '#dc2626',
            ];

            continue;
        }
    }
}

@endphp

                    <div style="
                        margin-bottom:20px;
                        padding:16px;
                        border-radius:12px;
                        border:1px solid {{ $color['border'] }};
                        background: {{ $color['bg'] }};
                    ">

                        {{-- HEADER --}}
                        <div style="display:flex; justify-content:space-between;">
                            <h5 style="margin:0;">
                                {{ \Carbon\Carbon::parse($row['tanggal'])->format('d M Y') }}
                            </h5>

                            <span style="font-weight:600; color:{{ $color['text'] }};">

                                @if($status === 'KEGIATAN_RESMI')

                                    <i class="fa-solid fa-people-group me-1"></i>
                                    Kegiatan Resmi

                                @elseif($status === 'LEMBUR')

                                    <i class="fa-solid fa-business-time me-1"></i>
                                    Lembur

                                @elseif($status === 'HADIR')

                                    <i class="fa-solid fa-circle-check me-1"></i>
                                    Hadir

                                @elseif($status === 'IZIN')

                                    <i class="fa-solid fa-file-circle-check me-1"></i>
                                    Izin

                                @elseif($status === 'HARI_KERJA_KHUSUS')

                                    <i class="fa-solid fa-calendar-check me-1"></i>
                                    Hari Kerja Khusus

                                @elseif(
                                    $status === 'ALPHA'
                                    || $status === 'TANPA_KETERANGAN'
                                )

                                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                                    Tanpa Keterangan

                                @endif

                            </span>
                        </div>

                        <hr>

                        {{-- JAM --}}
                        <div style="font-size:14px;">

                            {{-- =====================================================
                                KEGIATAN RESMI
                            ====================================================== --}}
                            @if($status === 'KEGIATAN_RESMI')

                                <div style="
                                    margin-top:14px;
                                    padding:14px;
                                    border-radius:10px;
                                    background:#e0f2fe;
                                    color:#0369a1;
                                    border:1px solid #7dd3fc;
                                ">

                                    {{-- NAMA KEGIATAN --}}
                                    <div style="
                                        font-size:15px;
                                        font-weight:700;
                                        margin-bottom:5px;
                                    ">

                                        <i class="fa-solid fa-people-group me-1"></i>

                                        {{
                                            $row['official_activity_name']
                                            ?? 'Kegiatan Resmi'
                                        }}

                                    </div>


                                    {{-- NAMA KALDIK --}}
                                    @if(!empty($row['calendar_name']))

                                        <div style="
                                            font-size:13px;
                                            opacity:.8;
                                            margin-bottom:12px;
                                        ">

                                            <i class="fa-solid fa-calendar-day me-1"></i>

                                            {{ $row['calendar_name'] }}

                                            @if(!empty($row['academic_year']))
                                                · TA {{ $row['academic_year'] }}
                                            @endif

                                        </div>

                                    @endif


                                    {{-- JAM MASUK --}}
                                    <div style="margin-bottom:5px;">

                                        <i class="fa-solid fa-right-to-bracket me-1"></i>

                                        Masuk:

                                        <b>
                                            {{ $jamMasuk ?? '-' }}
                                        </b>

                                    </div>


                                    {{-- JAM PULANG --}}
                                    <div style="margin-bottom:5px;">

                                        <i class="fa-solid fa-right-from-bracket me-1"></i>

                                        Pulang:

                                        <b>
                                            {{ $jamPulang ?? '-' }}
                                        </b>

                                    </div>


                                    {{-- KETERANGAN --}}
                                    <div style="
                                        margin-top:12px;
                                        padding:10px 12px;
                                        border-radius:8px;
                                        background:#bae6fd;
                                        color:#075985;
                                        font-size:13px;
                                    ">

                                        <i class="fa-solid fa-circle-info me-1"></i>

                                        Kehadiran pada kegiatan resmi.
                                        Tidak dihitung sebagai lembur,
                                        terlambat, atau pulang cepat.

                                    </div>

                                </div>


                            {{-- =====================================================
                                LEMBUR
                            ====================================================== --}}
                            @elseif($status === 'LEMBUR')

                                @php
                                    $menitLembur =
                                        (int) (
                                            $row['menit_lembur']
                                            ?? 0
                                        );

                                    $jamLembur =
                                        intdiv(
                                            $menitLembur,
                                            60
                                        );

                                    $sisaMenitLembur =
                                        $menitLembur % 60;
                                @endphp


                                <div style="
                                    margin-top:14px;
                                    padding:14px;
                                    border-radius:10px;
                                    background:#f3edff;
                                    color:#5a32a3;
                                    border:1px solid #d8c7ff;
                                ">

                                    <div style="
                                        font-size:15px;
                                        font-weight:700;
                                        margin-bottom:10px;
                                    ">

                                        <i class="fa-solid fa-business-time me-1"></i>
                                        Lembur di Hari Libur

                                    </div>


                                    <div style="margin-bottom:5px;">

                                        <i class="fa-solid fa-right-to-bracket me-1"></i>

                                        Masuk:
                                        <b>{{ $jamMasuk ?? '-' }}</b>

                                    </div>


                                    <div style="margin-bottom:5px;">

                                        <i class="fa-solid fa-right-from-bracket me-1"></i>

                                        Pulang:
                                        <b>{{ $jamPulang ?? '-' }}</b>

                                    </div>


                                    @if($jamMasuk && $jamPulang)

                                        <div style="
                                            margin-top:10px;
                                            padding-top:8px;
                                            border-top:1px dashed #bfa8ef;
                                            font-weight:700;
                                        ">

                                            <i class="fa-solid fa-clock me-1"></i>

                                            Durasi Lembur:

                                            @if($jamLembur > 0)
                                                {{ $jamLembur }} jam
                                            @endif

                                            @if($sisaMenitLembur > 0)
                                                {{ $sisaMenitLembur }} menit
                                            @endif

                                            @if(
                                                $jamLembur === 0
                                                && $sisaMenitLembur === 0
                                            )
                                                0 menit
                                            @endif

                                        </div>

                                    @else

                                        <div style="
                                            margin-top:10px;
                                            padding:8px 10px;
                                            border-radius:8px;
                                            background:#fff3cd;
                                            color:#856404;
                                        ">

                                            <i class="fa-solid fa-triangle-exclamation me-1"></i>

                                            Durasi lembur belum dapat dihitung karena
                                            scan masuk atau pulang tidak lengkap.

                                        </div>

                                    @endif

                                </div>


                            {{-- =====================================================
                                HARI KERJA KHUSUS
                            ====================================================== --}}
                            @elseif($status === 'HARI_KERJA_KHUSUS')

                                <div style="
                                    margin-top:14px;
                                    padding:14px;
                                    border-radius:10px;
                                    background:#cff4fc;
                                    color:#055160;
                                ">

                                    <div style="
                                        font-size:15px;
                                        font-weight:700;
                                        margin-bottom:5px;
                                    ">

                                        <i class="fa-solid fa-calendar-day me-1"></i>

                                        {{
                                            $row['calendar_name']
                                            ?? 'Hari Kerja Khusus'
                                        }}

                                    </div>


                                    @if(!empty($row['calendar_description']))

                                        <div style="font-size:13px;">
                                            {{ $row['calendar_description'] }}
                                        </div>

                                    @endif


                                    @if(!empty($row['academic_year']))

                                        <div style="
                                            margin-top:5px;
                                            font-size:12px;
                                            opacity:.75;
                                        ">

                                            Sesuai Kaldik TA
                                            {{ $row['academic_year'] }}

                                        </div>

                                    @endif

                                </div>


                            {{-- =====================================================
                                HARI NORMAL / IZIN / ALPHA
                            ====================================================== --}}
                            @else

                                <div style="margin-top:12px;">

                                    <div>

                                        <i class="fa-solid fa-right-to-bracket me-1"></i>

                                        Masuk:
                                        <b>{{ $jamMasuk ?? '-' }}</b>

                                        @if($jamMasuk)

                                            @if($telatDenganIzin)

                                                <span style="color:#0d6efd; font-weight:600;">
                                                    (Dengan Izin)
                                                </span>

                                            @elseif($telat)

                                                <span style="color:red;">
                                                    (Terlambat)
                                                </span>

                                            @else

                                                <span style="color:green;">
                                                    (On Time)
                                                </span>

                                            @endif

                                        @endif

                                    </div>


                                    <div>

                                        <i class="fa-solid fa-right-from-bracket me-1"></i>

                                        Pulang:
                                        <b>{{ $jamPulang ?? '-' }}</b>

                                        @if($jamPulang)

                                            @if($pulangAwalDenganIzin)

                                                <span style="color:#0d6efd; font-weight:600;">
                                                    (Dengan Izin)
                                                </span>

                                            @elseif($pulangCepat)

                                                <span style="color:red;">
                                                    (Pulang Cepat)
                                                </span>

                                            @else

                                                <span style="color:green;">
                                                    (Sesuai)
                                                </span>

                                            @endif

                                        @endif

                                    </div>

                                </div>

                            @endif

                        </div>

                        {{-- 🔥 TIMELINE --}}
                        @if(count($timeline))
                            <div style="margin-top:10px; font-size:13px;">
                                <b>📊 Detail Aktivitas:</b>

                                @foreach($timeline as $t)

                                    <div style="
                                        margin-top:6px;
                                        color:{{ $t['color'] }};
                                        font-weight:700;
                                    ">
                                        {{ $t['text'] }}
                                    </div>

                                @endforeach
                            </div>
                        @endif

                        {{-- IZIN --}}
                        @if($row['izin'] && $row['izin']->count())

                            @foreach($row['izin'] as $izin)
                                <div style="
                                    margin-top:10px;
                                    padding:10px;
                                    background:#fff;
                                    border-radius:8px;
                                    border:1px dashed #ccc;
                                    font-size:13px;
                                ">
                                    📌 <b>{{ $izin->type }}</b><br>
                                    <span style="color:#555;">
                                        {{ $izin->description }}
                                    </span>

                                    {{-- =============================================
                                        JAM IZIN
                                    ============================================= --}}

                                    @if(
                                        in_array(
                                            $izin->type,
                                            [
                                                'Izin Keluar Sementara',
                                                'Keperluan Pribadi'
                                            ],
                                            true
                                        )
                                    )

                                        @if($izin->time_start && $izin->time_end)

                                            <div style="
                                                font-size:12px;
                                                color:#666;
                                                margin-top:5px;
                                            ">

                                                🕒
                                                {{ $izin->time_start }}
                                                -
                                                {{ $izin->time_end }}

                                            </div>

                                        @endif


                                    @elseif($izin->type === 'Izin Terlambat')

                                        @if($izin->time_start)

                                            <div style="
                                                font-size:12px;
                                                color:#dc3545;
                                                margin-top:5px;
                                            ">

                                                ⏰ Izin datang:
                                                <b>{{ $izin->time_start }}</b>

                                            </div>

                                        @endif


                                    @elseif($izin->type === 'Izin Pulang Awal')

                                        @if($izin->time_start)

                                            <div style="
                                                font-size:12px;
                                                color:#fd7e14;
                                                margin-top:5px;
                                            ">

                                                🏃 Izin pulang:
                                                <b>{{ $izin->time_start }}</b>

                                            </div>

                                        @endif

                                    @endif
                                    {{-- 🔥 LAMPIRAN TARUH DI SINI --}}
                                    @if($izin->attachment)
                                        <div style="margin-top:6px;">
                                            📎 
                                            <a href="{{ asset('storage/'.$izin->attachment) }}" target="_blank">
                                                Lihat Lampiran
                                            </a>
                                        </div>
                                    @endif

                                </div>
                            @endforeach

                        @endif

                        {{-- WARNING --}}
                        @if($status == 'TANPA_KETERANGAN')
                            <div style="
                                margin-top:10px;
                                padding:10px;
                                background:#fff3cd;
                                color:#856404;
                                border-radius:8px;
                                font-size:13px;
                            ">
                                ⚠️ Tidak ada absensi dan tidak ada izin
                            </div>
                        @endif

                    </div>

                    @endforeach

                </div>
            </div>

        </div>
    </div>

</main>

@endsection