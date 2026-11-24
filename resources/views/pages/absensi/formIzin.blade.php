<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Form Izin</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <style>

        body {
            background:
                linear-gradient(
                    135deg,
                    #4f46e5,
                    #06b6d4
                );
        }

    </style>

</head>


<body class="min-h-screen flex items-center justify-center p-4">


<div class="w-full max-w-xl">


    {{-- =====================================================
         HEADER
    ====================================================== --}}
    <div class="text-center text-white mb-6">

        <h1 class="text-3xl font-bold">
            Form Izin
        </h1>

        @if(isset($unit))

            <p class="mt-1 font-semibold">
                {{ $unit->nama }}
            </p>

        @endif

        <p class="text-sm opacity-80">
            Isi data pengajuan izin dengan lengkap
        </p>

    </div>


    {{-- =====================================================
         CARD
    ====================================================== --}}
    <div class="
        backdrop-blur-xl
        bg-white/95
        rounded-3xl
        shadow-2xl
        p-6
    ">


        {{-- =================================================
             SUCCESS
        ================================================== --}}
        @if(session('success'))

            <div class="
                mb-5
                p-4
                bg-green-100
                border
                border-green-200
                text-green-700
                rounded-xl
                text-sm
            ">

                {{ session('success') }}

            </div>

        @endif


        {{-- =================================================
             ERROR
        ================================================== --}}
        @if($errors->any())

            <div class="
                mb-5
                p-4
                bg-red-100
                border
                border-red-200
                text-red-700
                rounded-xl
                text-sm
            ">

                <div class="font-bold mb-2">
                    ⚠️ Pengajuan belum dapat disimpan
                </div>

                <ul class="list-disc list-inside space-y-1">

                    @foreach($errors->all() as $error)

                        <li>
                            {{ $error }}
                        </li>

                    @endforeach

                </ul>

            </div>

        @endif


        {{-- =================================================
             FORM
        ================================================== --}}
        <form
            action="{{ route('formIzinStore', ['token' => $token]) }}"
            method="POST"
            enctype="multipart/form-data"
            class="space-y-5"
            id="formIzin"
        >

            @csrf


            {{-- =================================================
                 EMPLOYEE
            ================================================== --}}
            <div>

                <label
                    class="
                        text-sm
                        font-semibold
                        text-gray-600
                    "
                >
                    Nama Karyawan
                </label>


                <select
                    name="employee_id"
                    required
                    class="
                        w-full
                        mt-2
                        p-3
                        rounded-xl
                        border
                        border-gray-200
                        focus:ring-2
                        focus:ring-indigo-400
                        outline-none
                    "
                >

                    <option value="">
                        Pilih karyawan
                    </option>


                    @foreach($employees as $emp)

                        <option
                            value="{{ $emp->id }}"
                            @selected(
                                old('employee_id')
                                == $emp->id
                            )
                        >

                            {{ $emp->nama }}

                        </option>

                    @endforeach

                </select>

            </div>


            {{-- =================================================
                 JENIS IZIN
            ================================================== --}}
            <div>

                <label
                    class="
                        text-sm
                        font-semibold
                        text-gray-600
                    "
                >
                    Jenis Izin
                </label>


                <select
                    name="type"
                    id="type"
                    required
                    class="
                        w-full
                        mt-2
                        p-3
                        rounded-xl
                        border
                        border-gray-200
                        focus:ring-2
                        focus:ring-indigo-400
                        outline-none
                    "
                >

                    <option value="">
                        Pilih jenis izin
                    </option>


                    {{-- =====================================
                         IZIN OPERASIONAL
                    ====================================== --}}
                    <optgroup label="Izin Operasional">

                        <option
                            value="Izin Keluar Sementara"
                            @selected(
                                old('type')
                                === 'Izin Keluar Sementara'
                            )
                        >
                            Izin Keluar Sementara
                        </option>


                        <option
                            value="Izin Terlambat"
                            @selected(
                                old('type')
                                === 'Izin Terlambat'
                            )
                        >
                            Izin Terlambat
                        </option>


                        <option
                            value="Izin Pulang Awal"
                            @selected(
                                old('type')
                                === 'Izin Pulang Awal'
                            )
                        >
                            Izin Pulang Awal
                        </option>


                        <option
                            value="Izin Tidak Masuk"
                            @selected(
                                old('type')
                                === 'Izin Tidak Masuk'
                            )
                        >
                            Izin Tidak Masuk
                        </option>


                        <option
                            value="Sakit"
                            @selected(
                                old('type')
                                === 'Sakit'
                            )
                        >
                            Sakit
                        </option>
                    
                    {{-- DINAS --}}

                    </optgroup>

                        <optgroup label="Dinas">

                        <option
                            value="Pergi Dinas"
                            @selected(
                                old('type') === 'Pergi Dinas'
                            )
                        >
                            Pergi Dinas
                        </option>

                    </optgroup>
                    
                    {{-- CUTI --}}

                    </optgroup>

                        <optgroup label="Cuti">

                        <option
                            value="Cuti Tahunan"
                            @selected(
                                old('type') === 'Cuti Tahunan'
                            )
                        >
                            Cuti Tahunan
                        </option>

                    </optgroup>


                    {{-- =====================================
                         IZIN KHUSUS KEPEGAWAIAN
                    ====================================== --}}
                    <optgroup label="Izin Khusus / Kepegawaian">

                        <option
                            value="Pernikahan Pegawai"
                            @selected(
                                old('type')
                                === 'Pernikahan Pegawai'
                            )
                        >
                            Pernikahan Pegawai
                        </option>


                        <option
                            value="Pernikahan Anak Pegawai"
                            @selected(
                                old('type')
                                === 'Pernikahan Anak Pegawai'
                            )
                        >
                            Pernikahan Anak Pegawai
                        </option>


                        <option
                            value="Istri Pegawai Melahirkan / Gugur Kandungan"
                            @selected(
                                old('type')
                                ===
                                'Istri Pegawai Melahirkan / Gugur Kandungan'
                            )
                        >
                            Istri Pegawai Melahirkan /
                            Gugur Kandungan
                        </option>


                        <option
                            value="Suami/istri/anak/orangtua/mertua Pegawai masuk RS"
                            @selected(
                                old('type')
                                ===
                                'Suami/istri/anak/orangtua/mertua Pegawai masuk RS'
                            )
                        >
                            Suami/istri/anak/orangtua/mertua
                            Pegawai masuk RS
                        </option>


                        <option
                            value="Izin Lainnya"
                            @selected(
                                old('type')
                                ===
                                'Izin Lainnya'
                            )
                        >
                            Izin Lainnya
                        </option>

                    </optgroup>

                </select>

                <div id="dinasModeWrapper" class="hidden">
                    <label class="text-sm font-semibold text-gray-600">
                        Durasi Dinas
                    </label>

                    <select
                        name="dinas_mode"
                        id="dinas_mode"
                        class="w-full mt-2 p-3 rounded-xl border border-gray-200"
                    >
                        <option value="">Pilih durasi dinas</option>

                        <option
                            value="parsial"
                            @selected(old('dinas_mode') === 'parsial')
                        >
                            Dinas sementara (jam keluar dan kembali)
                        </option>

                        <option
                            value="sehari"
                            @selected(old('dinas_mode') === 'sehari')
                        >
                            Dinas sehari penuh
                        </option>

                        <option
                            value="beberapa_hari"
                            @selected(old('dinas_mode') === 'beberapa_hari')
                        >
                            Dinas beberapa hari
                        </option>
                    </select>
                </div>

            </div>


            {{-- =================================================
                 INFO JENIS IZIN
            ================================================== --}}
            <div
                id="permissionInfo"
                class="
                    hidden
                    p-3
                    bg-blue-50
                    text-blue-700
                    border
                    border-blue-100
                    rounded-xl
                    text-sm
                "
            >
            </div>


            {{-- =================================================
                 TANGGAL
            ================================================== --}}
            <div
                class="
                    grid
                    grid-cols-1
                    md:grid-cols-2
                    gap-4
                "
            >


                {{-- TANGGAL MULAI --}}
                <div>

                    <label
                        class="
                            text-sm
                            text-gray-600
                        "
                        id="dateStartLabel"
                    >
                        Tanggal Mulai
                    </label>


                    <input
                        type="date"
                        name="date_start"
                        id="date_start"
                        value="{{ old('date_start') }}"
                        {{-- INI ADA TAMBAHAN BARU --}}
                        min="{{ now()->toDateString() }}"
                        required
                        class="
                            w-full
                            mt-2
                            p-3
                            rounded-xl
                            border
                            border-gray-200
                            focus:ring-2
                            focus:ring-indigo-400
                        "
                    >

                </div>


                {{-- TANGGAL SELESAI --}}
                <div id="dateEndWrapper">

                    <label
                        class="
                            text-sm
                            text-gray-600
                        "
                    >
                        Tanggal Selesai
                    </label>


                    <input
                        type="date"
                        name="date_end"
                        id="date_end"
                        value="{{ old('date_end') }}"
                        {{-- INI KODE LAMA --}}
                        {{-- min="{{ now()->gte(\Carbon\Carbon::create(2026, 11, 1))
                            ? now()->startOfMonth()->toDateString()
                            : '' }}" --}}
                        class="
                            w-full
                            mt-2
                            p-3
                            rounded-xl
                            border
                            border-gray-200
                            focus:ring-2
                            focus:ring-indigo-400
                        "
                    >

                </div>

            </div>


            {{-- =================================================
                 JAM
            ================================================== --}}
            <div
                id="timeSection"
                class="
                    hidden
                    grid
                    grid-cols-1
                    md:grid-cols-2
                    gap-4
                "
            >


                {{-- JAM AWAL --}}
                <div id="timeStartWrapper">

                    <label
                        id="timeStartLabel"
                        class="
                            text-sm
                            text-gray-600
                        "
                    >
                        Jam Awal
                    </label>


                    <input
                        type="time"
                        name="time_start"
                        id="time_start"
                        value="{{ old('time_start') }}"
                        class="
                            w-full
                            mt-2
                            p-3
                            rounded-xl
                            border
                            border-gray-200
                            focus:ring-2
                            focus:ring-indigo-400
                        "
                    >

                </div>


                {{-- JAM AKHIR --}}
                <div id="timeEndWrapper">

                    <label
                        id="timeEndLabel"
                        class="
                            text-sm
                            text-gray-600
                        "
                    >
                        Jam Akhir
                    </label>


                    <input
                        type="time"
                        name="time_end"
                        id="time_end"
                        value="{{ old('time_end') }}"
                        class="
                            w-full
                            mt-2
                            p-3
                            rounded-xl
                            border
                            border-gray-200
                            focus:ring-2
                            focus:ring-indigo-400
                        "
                    >

                </div>

            </div>


            {{-- =================================================
                 DESCRIPTION
            ================================================== --}}
            <div>

                <label
                    class="
                        text-sm
                        text-gray-600
                    "
                >
                    Keterangan
                </label>


                <textarea
                    name="description"
                    rows="3"
                    class="
                        w-full
                        mt-2
                        p-3
                        rounded-xl
                        border
                        border-gray-200
                        focus:ring-2
                        focus:ring-indigo-400
                    "
                    placeholder="Tuliskan keterangan izin..."
                >{{ old('description') }}</textarea>

            </div>


            {{-- =================================================
                 ATTACHMENT
            ================================================== --}}
            <div>

                <label
                    class="
                        text-sm
                        text-gray-600
                    "
                >
                    Lampiran
                    <span style="color: red">
                        <b>(This field is required)</b>
                    </span>
                </label>


                <div class="
                    mt-2
                    border-2
                    border-dashed
                    border-gray-300
                    rounded-xl
                    p-4
                    hover:border-indigo-400
                    transition
                ">

                    <input
                        type="file"
                        name="attachment"
                        accept=".jpg,.jpeg,.png,.pdf"
                        class="
                            w-full
                            text-sm
                            text-gray-600
                        "
                        required
                    >

                    <p class="
                        text-xs
                        text-gray-400
                        mt-2
                    ">
                        JPG, PNG atau PDF.
                        Maksimal 2 MB.
                    </p>

                </div>

            </div>


            {{-- =================================================
                 BUTTON
            ================================================== --}}
            <button
                type="submit"
                class="
                    w-full
                    bg-gradient-to-r
                    from-indigo-500
                    to-cyan-500
                    text-white
                    font-semibold
                    py-3
                    rounded-xl
                    shadow-lg
                    hover:scale-[1.01]
                    hover:shadow-xl
                    transition
                    duration-200
                "
            >

                🚀 Kirim Pengajuan Izin

            </button>

        </form>

    </div>


    {{-- =====================================================
         FOOTER
    ====================================================== --}}
    <p class="
        text-center
        text-white
        text-xs
        mt-4
        opacity-70
    ">
        Sistem Absensi Digital
    </p>

</div>


{{-- =========================================================
     JAVASCRIPT
========================================================== --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {

        // KODE BARU AWAL

        // =================================================
        // BATAS BACKDATE
        // Hari ini dan tanggal mendatang diperbolehkan.
        // Tanggal sebelum hari ini dilarang.
        // =================================================

        const dateStart = document.getElementById('date_start');
        const dateEnd = document.getElementById('date_end');

        function formatLocalDate(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');

            return `${year}-${month}-${day}`;
        }

        const todayString = formatLocalDate(new Date());

        dateStart.setAttribute('min', todayString);

        function updateDateLimits() {
            const minimumEndDate =
                dateStart.value && dateStart.value >= todayString
                    ? dateStart.value
                    : todayString;

            dateEnd.setAttribute('min', minimumEndDate);
        }

        updateDateLimits();

        // KODE BARU PENUTUP

        // KODE LAMA AWAL

        // =================================================
        // BATAS TANGGAL IZIN
        // Mulai November 2026, tanggal minimal adalah
        // tanggal 1 pada bulan berjalan.
        // =================================================
        // const today = new Date();
        // const batasMulai = new Date(2026, 10, 1);

        // const dateStart = document.getElementById('date_start');
        // const dateEnd = document.getElementById('date_end');

        // if (today >= batasMulai) {
        //     const minDate = new Date(
        //         today.getFullYear(),
        //         today.getMonth(),
        //         1
        //     );

        //     const year = minDate.getFullYear();
        //     const month = String(minDate.getMonth() + 1).padStart(2, '0');
        //     const minDateString = `${year}-${month}-01`;

        //     dateStart.setAttribute('min', minDateString);
        //     dateEnd.setAttribute('min', minDateString);
        // }

        // KODE LAMA PENUTUP

        // =================================================
        // ELEMEN FORM
        // =================================================
        const type = document.getElementById('type');

        const dateEndWrapper = document.getElementById('dateEndWrapper');
        const dateStartLabel = document.getElementById('dateStartLabel');

        const timeSection = document.getElementById('timeSection');
        const timeStartWrapper = document.getElementById('timeStartWrapper');
        const timeEndWrapper = document.getElementById('timeEndWrapper');

        const timeStart = document.getElementById('time_start');
        const timeEnd = document.getElementById('time_end');

        const timeStartLabel = document.getElementById('timeStartLabel');
        const timeEndLabel = document.getElementById('timeEndLabel');

        const permissionInfo = document.getElementById('permissionInfo');

        const dinasModeWrapper = document.getElementById('dinasModeWrapper');
        const dinasMode = document.getElementById('dinas_mode');

        // =================================================
        // UPDATE FORM BERDASARKAN JENIS DAN DURASI IZIN
        // =================================================
        function updateForm() {
            const value = type.value;
            const modeDinas = value === 'Pergi Dinas' ? dinasMode.value : '';

            const isKeluar = value === 'Izin Keluar Sementara';
            const isTerlambat = value === 'Izin Terlambat';
            const isPulangAwal = value === 'Izin Pulang Awal';
            const isDinas = value === 'Pergi Dinas';

            const isDinasParsial = isDinas && modeDinas === 'parsial';
            const isDinasSehari = isDinas && modeDinas === 'sehari';
            const isDinasBeberapaHari =
                isDinas && modeDinas === 'beberapa_hari';

            // Jenis izin yang berlaku untuk satu tanggal.
            const isPartial =
                isKeluar ||
                isTerlambat ||
                isPulangAwal ||
                isDinasParsial;

            const isSingleDate = isPartial || isDinasSehari;

            // =================================================
            // PILIHAN DURASI DINAS
            // =================================================
            dinasModeWrapper.classList.toggle('hidden', !isDinas);
            dinasMode.required = isDinas;

            if (!isDinas) {
                dinasMode.value = '';
            }

            // =================================================
            // DEFAULT FORM
            // =================================================
            dateStartLabel.textContent = 'Tanggal Mulai';

            dateEndWrapper.classList.remove('hidden');
            dateEnd.required = true;

            timeSection.classList.add('hidden');
            timeStartWrapper.classList.remove('hidden');
            timeEndWrapper.classList.remove('hidden');

            timeStart.required = false;
            timeEnd.required = false;

            timeStart.value = '';
            timeEnd.value = '';

            permissionInfo.classList.add('hidden');
            permissionInfo.textContent = '';

            // =================================================
            // SATU TANGGAL
            // Izin keluar, terlambat, pulang awal,
            // dan dinas parsial/sehari.
            // =================================================
            if (isSingleDate) {
                dateStartLabel.textContent = 'Tanggal';

                dateEndWrapper.classList.add('hidden');
                dateEnd.required = false;
                dateEnd.value = dateStart.value;
            }

            // =================================================
            // IZIN KELUAR SEMENTARA
            // =================================================
            if (isKeluar) {
                timeSection.classList.remove('hidden');

                timeStartLabel.textContent = 'Jam Keluar';
                timeEndLabel.textContent = 'Jam Kembali';

                timeStart.required = true;
                timeEnd.required = true;

                permissionInfo.textContent =
                    'Isi jam keluar dan jam kembali. Izin ini berlaku untuk satu tanggal.';

                permissionInfo.classList.remove('hidden');
            }

            // =================================================
            // PERGI DINAS
            // =================================================
            else if (isDinas) {
                if (isDinasParsial) {
                    // Dinas sementara: satu tanggal dengan jam.
                    timeSection.classList.remove('hidden');

                    timeStartLabel.textContent = 'Jam Keluar';
                    timeEndLabel.textContent = 'Jam Kembali';

                    timeStart.required = true;
                    timeEnd.required = true;

                    permissionInfo.textContent =
                        'Dinas sementara berlaku untuk satu tanggal. Isi jam keluar dan jam kembali.';
                } else if (isDinasSehari) {
                    // Dinas sehari penuh: satu tanggal tanpa jam.
                    permissionInfo.textContent =
                        'Dinas sehari penuh berlaku untuk satu tanggal. Jam keluar dan jam kembali tidak perlu diisi.';
                } else if (isDinasBeberapaHari) {
                    // Dinas beberapa hari: rentang tanggal tanpa jam.
                    dateStartLabel.textContent = 'Tanggal Mulai';

                    dateEndWrapper.classList.remove('hidden');
                    dateEnd.required = true;

                    permissionInfo.textContent =
                        'Dinas beberapa hari menggunakan tanggal mulai dan tanggal selesai. Jam tidak perlu diisi.';
                } else {
                    permissionInfo.textContent =
                        'Pilih durasi dinas terlebih dahulu.';
                }

                permissionInfo.classList.remove('hidden');
            }

            // =================================================
            // IZIN TERLAMBAT
            // =================================================
            else if (isTerlambat) {
                timeSection.classList.remove('hidden');

                timeStartLabel.textContent = 'Jam Perkiraan Datang';

                timeEndWrapper.classList.add('hidden');
                timeEnd.required = false;
                timeEnd.value = '';

                timeStart.required = true;

                permissionInfo.textContent =
                    'Masukkan jam perkiraan datang. Izin terlambat berlaku untuk satu tanggal.';

                permissionInfo.classList.remove('hidden');
            }

            // =================================================
            // IZIN PULANG AWAL
            // =================================================
            else if (isPulangAwal) {
                timeSection.classList.remove('hidden');

                timeStartLabel.textContent = 'Jam Pulang';

                timeEndWrapper.classList.add('hidden');
                timeEnd.required = false;
                timeEnd.value = '';

                timeStart.required = true;

                permissionInfo.textContent =
                    'Masukkan jam izin pulang. Izin pulang awal berlaku untuk satu tanggal.';

                permissionInfo.classList.remove('hidden');
            }

            // =================================================
            // IZIN LAINNYA / FULL DAY
            // =================================================
            else if (value) {
                permissionInfo.textContent =
                    'Jenis izin ini menggunakan tanggal dan tidak memerlukan jam.';

                permissionInfo.classList.remove('hidden');
            }
        }

        // =================================================
        // JENIS IZIN BERUBAH
        // =================================================
        type.addEventListener('change', function () {
            updateForm();
        });

        // =================================================
        // DURASI DINAS BERUBAH
        // =================================================
        dinasMode.addEventListener('change', function () {
            updateForm();
        });

        // =================================================
        // TANGGAL MULAI BERUBAH
        // Sinkronkan tanggal selesai untuk izin satu tanggal.
        // =================================================
        dateStart.addEventListener('change', function () {
            const value = type.value;
            const mode = value === 'Pergi Dinas' ? dinasMode.value : '';

            const isSingleDate =
                value === 'Izin Keluar Sementara' ||
                value === 'Izin Terlambat' ||
                value === 'Izin Pulang Awal' ||
                (value === 'Pergi Dinas' &&
                    (mode === 'parsial' || mode === 'sehari'));

            if (isSingleDate) {
                dateEnd.value = dateStart.value;
            }

            // TAMBAHAN KODE BARU
            updateDateLimits();
        });

        // =================================================
        // TAMPILAN AWAL
        // =================================================
        updateForm();
    });
</script>


</body>
</html>