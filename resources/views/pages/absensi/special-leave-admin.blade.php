
@extends('layouts.admin')

@section('title', 'Rekap Cuti Khusus')

@section('content')
<main class="special-leave-page">
    <div class="container-fluid">

        <div class="app-content-header">
            <div class="leave-eyebrow">MANAJEMEN KEPEGAWAIAN</div>
            <h1 class="leave-page-title">Rekap Cuti Khusus</h1>
            <p class="leave-page-subtitle">
                Rekap hak, pemakaian, dan sisa Cuti Khusus pegawai berdasarkan tahun ajaran.
            </p>
        </div>

        {{-- FILTER PERIODE --}}
        <section class="leave-period-card">
            <div class="leave-period-content">
                <div class="leave-period-label">PERIODE REKAP</div>
                <h2 class="leave-period-title">
                    {{ $period?->name ?? 'Belum ada periode' }}
                </h2>
                <p class="leave-period-description">
                    Data hak Cuti Khusus berdasarkan periode yang dipilih.
                </p>
            </div>

            <form method="GET"
                  action="{{ route('specialLeaveAdmin.index') }}"
                  class="leave-period-form">
                <label for="period_id">Pilih Periode</label>
                <select name="period_id" id="period_id" onchange="this.form.submit()">
                    @foreach ($periods as $item)
                        <option value="{{ $item->id }}"
                            {{ (int) $selectedPeriodId === (int) $item->id ? 'selected' : '' }}>
                            {{ $item->name }}
                            {{ $item->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </form>
        </section>

        @if ($period)

            {{-- KARTU STATISTIK --}}
            <section class="leave-stats-grid">
                <div class="leave-stat-card stat-employees">
                    <div class="leave-stat-label">Total Pegawai</div>
                    <div class="leave-stat-value">
                        {{ number_format($stats['total_employees'], 0, ',', '.') }}
                    </div>
                    <div class="leave-stat-description">
                        Pegawai yang memiliki hak Cuti Khusus pada periode ini.
                    </div>
                </div>

                <div class="leave-stat-card stat-allowance">
                    <div class="leave-stat-label">Total Hak Cuti</div>
                    <div class="leave-stat-value">
                        {{ number_format($stats['total_allowance'], 0, ',', '.') }}
                        <span>hari</span>
                    </div>
                    <div class="leave-stat-description">
                        Akumulasi jatah seluruh pegawai.
                    </div>
                </div>

                <div class="leave-stat-card stat-used">
                    <div class="leave-stat-label">Total Terpakai</div>
                    <div class="leave-stat-value">
                        {{ number_format($stats['total_used'], 0, ',', '.') }}
                        <span>hari</span>
                    </div>
                    <div class="leave-stat-description">
                        Pemakaian bersih setelah memperhitungkan kredit.
                    </div>
                </div>

                <div class="leave-stat-card stat-remaining">
                    <div class="leave-stat-label">Total Sisa</div>
                    <div class="leave-stat-value">
                        {{ number_format($stats['total_remaining'], 0, ',', '.') }}
                        <span>hari</span>
                    </div>
                    <div class="leave-stat-description">
                        Akumulasi sisa hak Cuti Khusus pegawai.
                    </div>
                </div>
            </section>

            {{-- TABEL REKAP --}}
            <section class="leave-table-card">
                <div class="leave-table-header">
                    <div>
                        <h2 class="leave-table-title">Data Hak Cuti Khusus Pegawai</h2>
                        <p class="leave-table-subtitle">
                            Rincian jatah, pemakaian, dan sisa cuti setiap pegawai.
                        </p>
                    </div>

                    <span class="leave-total-badge">
                        {{ number_format($employees->count(), 0, ',', '.') }} Pegawai
                    </span>
                </div>

                <div class="leave-search-area">
                    <div class="leave-search-box">
                        <input type="text"
                               id="specialLeaveSearch"
                               placeholder="Cari nama, UID, atau unit pegawai...">
                        <button type="button"
                                id="clearSpecialLeaveSearch"
                                aria-label="Hapus pencarian">×</button>
                    </div>
                    <div class="leave-search-hint">
                        Pencarian berdasarkan nama, UID, unit, atau status pegawai.
                    </div>
                </div>

                <div class="leave-table-wrapper">
                    <table class="leave-table">
                        <thead>
                            <tr>
                                <th width="55">No.</th>
                                <th>Nama Pegawai</th>
                                <th>Unit</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Jatah</th>
                                <th class="text-center">Terpakai</th>
                                <th class="text-center">Sisa</th>
                                <th class="text-center">Riwayat</th>
                            </tr>
                        </thead>

                        <tbody id="specialLeaveTableBody">
                            @forelse ($employees as $employee)
                                @php
                                    $allowance = (int) $employee->allowance_days;
                                    $used = (int) $employee->total_used;
                                    $remaining = (int) $employee->remaining;

                                    $percentage = $allowance > 0
                                        ? min(100, max(0, ($used / $allowance) * 100))
                                        : 0;

                                    $balanceClass = $remaining <= 0
                                        ? 'balance-empty'
                                        : ($remaining <= 1 ? 'balance-low' : 'balance-good');

                                    $progressClass = $percentage >= 100
                                        ? 'progress-full'
                                        : ($percentage >= 70 ? 'progress-high' : 'progress-normal');
                                @endphp

                                <tr class="special-leave-row">
                                    <td class="leave-row-number">
                                        {{ $loop->iteration }}
                                    </td>

                                    <td>
                                        <div class="leave-employee-name">
                                            {{ $employee->nama }}
                                        </div>
                                        <div class="leave-employee-uid">
                                            UID: {{ $employee->uid ?: '-' }}
                                        </div>
                                    </td>

                                    <td>
                                        <span class="leave-unit-badge">
                                            {{ $employee->nama_unit ?: '-' }}
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        @if ($employee->is_active)
                                            <span class="status-active">Aktif</span>
                                        @else
                                            <span class="status-inactive">Nonaktif</span>
                                        @endif
                                    </td>

                                    <td class="text-center">
                                        <strong class="leave-number">
                                            {{ number_format($allowance, 0, ',', '.') }}
                                        </strong>
                                        <span class="leave-day-label">hari</span>
                                    </td>

                                    <td>
                                        <strong class="leave-number leave-number-used">
                                            {{ number_format($used, 0, ',', '.') }}
                                        </strong>
                                        <div class="leave-progress-track">
                                            <div class="leave-progress-bar {{ $progressClass }}"
                                                 style="width: {{ $percentage }}%">
                                            </div>
                                        </div>
                                        <span class="leave-day-label">
                                            {{ number_format($percentage, 0, ',', '.') }}% terpakai
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        <span class="leave-balance {{ $balanceClass }}">
                                            {{ number_format($remaining, 0, ',', '.') }}
                                        </span>
                                        <div class="leave-balance-label">hari</div>
                                    </td>

                                    <td class="text-center">
                                        <a class="history-button"
                                           href="{{ route('specialLeaveAdmin.history', [
                                               'employee' => $employee->employee_id,
                                               'period_id' => $selectedPeriodId,
                                           ]) }}">
                                            <i class="fas fa-history"></i>
                                            Riwayat
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8">
                                        <div class="leave-empty-state">
                                            <h3>Belum Ada Data Cuti Khusus</h3>
                                            <p>
                                                Belum ada pegawai yang memiliki data hak
                                                Cuti Khusus pada periode ini.
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div id="specialLeaveNoResults" class="leave-empty-state" hidden>
                    <h3>Pegawai Tidak Ditemukan</h3>
                    <p>Coba gunakan nama, UID, atau unit yang berbeda.</p>
                </div>

                <div class="leave-table-footer">
                    <span id="specialLeaveVisibleCount">
                        Menampilkan {{ $employees->count() }} pegawai
                    </span>
                    <span>Periode {{ $period->name }}</span>
                </div>
            </section>

        @else
            <section class="leave-empty-period">
                <h2>Belum Ada Periode Cuti Aktif</h2>
                <p>
                    Aktifkan periode tahun ajaran terlebih dahulu agar
                    rekap Cuti Khusus dapat ditampilkan.
                </p>
            </section>
        @endif

    </div>
</main>
@endsection

@push('addon-style')
<style>
.special-leave-page {
    --leave-border: #e2e8f0;
    color: #172033;
    padding-bottom: 30px;
}
.special-leave-page * { box-sizing: border-box; }

.special-leave-page .app-content-header {
    padding: 24px 0 12px;
}
.leave-eyebrow {
    color: #2563eb;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 1.5px;
    margin-bottom: 8px;
}
.leave-page-title {
    margin: 0;
    font-size: 30px;
    font-weight: 850;
}
.leave-page-subtitle {
    color: #64748b;
    margin-top: 8px;
    font-size: 15px;
}

.leave-period-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 23px 25px;
    margin: 14px 0 24px;
    background: linear-gradient(115deg, #eff6ff, #fff);
    border: 1px solid #dbeafe;
    border-radius: 18px;
}
.leave-period-content { min-width: 0; }
.leave-period-label {
    color: #2563eb;
    font-size: 12px;
    font-weight: 850;
    letter-spacing: 1.2px;
}
.leave-period-title {
    margin: 5px 0;
    font-size: 23px;
    font-weight: 850;
    color: #172554;
}
.leave-period-description {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}
.leave-period-form {
    min-width: 230px;
}
.leave-period-form label {
    display: block;
    margin-bottom: 7px;
    color: #475569;
    font-size: 13px;
    font-weight: 750;
}
.leave-period-form select {
    width: 100%;
    min-height: 44px;
    padding: 8px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 9px;
    background: #fff;
    color: #334155;
}

.leave-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 26px;
}
.leave-stat-card {
    padding: 22px;
    border: 1px solid var(--leave-border);
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(15,23,42,.035);
}
.leave-stat-label {
    color: #475569;
    font-size: 14px;
    font-weight: 750;
    margin-bottom: 12px;
}
.leave-stat-value {
    color: #172033;
    font-size: 32px;
    font-weight: 900;
}
.leave-stat-value span {
    color: #64748b;
    font-size: 14px;
}
.leave-stat-description {
    color: #8491a5;
    font-size: 12px;
    line-height: 1.6;
    margin-top: 9px;
}
.stat-employees { border-top: 4px solid #2563eb; }
.stat-allowance { border-top: 4px solid #7c3aed; }
.stat-used { border-top: 4px solid #ea580c; }
.stat-remaining { border-top: 4px solid #16a34a; }

.leave-table-card {
    overflow: hidden;
    border: 1px solid var(--leave-border);
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 5px 20px rgba(15,23,42,.035);
}
.leave-table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 23px 25px;
    border-bottom: 1px solid #edf1f6;
}
.leave-table-title {
    margin: 0;
    font-size: 21px;
    font-weight: 850;
}
.leave-table-subtitle {
    margin: 6px 0 0;
    color: #64748b;
    font-size: 14px;
}
.leave-total-badge {
    padding: 9px 13px;
    color: #1d4ed8;
    background: #eff6ff;
    border: 1px solid #dbeafe;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 800;
    white-space: nowrap;
}
.leave-search-area {
    padding: 18px 25px;
    background: #fbfcfe;
    border-bottom: 1px solid #edf1f6;
}
.leave-search-box {
    position: relative;
    max-width: 620px;
}
.leave-search-box input {
    width: 100%;
    height: 47px;
    padding: 10px 42px 10px 14px;
    border: 1px solid #dbe3ee;
    border-radius: 10px;
    outline: none;
    font-size: 14px;
}
.leave-search-box input:focus {
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(59,130,246,.1);
}
.leave-search-box button {
    position: absolute;
    right: 9px;
    top: 8px;
    display: none;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 7px;
    color: #64748b;
    background: #f1f5f9;
    font-size: 22px;
    cursor: pointer;
}
.leave-search-hint {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 8px;
}
.leave-table-wrapper {
    width: 100%;
    overflow-x: auto;
}
.leave-table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
    color: #334155;
    font-size: 14px;
}
.leave-table th {
    padding: 15px 13px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    color: #475569;
    font-size: 11px;
    font-weight: 850;
    text-transform: uppercase;
    white-space: nowrap;
}
.leave-table td {
    padding: 16px 13px;
    border-bottom: 1px solid #edf1f6;
    vertical-align: middle;
}
.leave-table tbody tr:last-child td { border-bottom: 0; }
.leave-table tbody tr:hover { background: #f8fbff; }

.leave-row-number { color: #94a3b8; font-weight: 750; }
.leave-employee-name {
    color: #172033;
    font-size: 14px;
    font-weight: 800;
}
.leave-employee-uid {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 12px;
}
.leave-unit-badge {
    display: inline-block;
    padding: 6px 9px;
    border: 1px solid #e2e8f0;
    border-radius: 7px;
    background: #f8fafc;
    color: #475569;
    font-size: 12px;
    font-weight: 750;
}
.status-active, .status-inactive {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 800;
}
.status-active { color: #15803d; background: #dcfce7; }
.status-inactive { color: #64748b; background: #f1f5f9; }

.leave-number {
    display: block;
    font-size: 17px;
    font-weight: 850;
}
.leave-number-used { color: #c2410c; }
.leave-day-label {
    display: block;
    margin-top: 4px;
    color: #94a3b8;
    font-size: 11px;
}
.leave-balance {
    display: inline-flex;
    justify-content: center;
    min-width: 40px;
    padding: 6px 9px;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 900;
}
.balance-good { color: #15803d; background: #dcfce7; }
.balance-low { color: #a16207; background: #fef3c7; }
.balance-empty { color: #b91c1c; background: #fee2e2; }
.leave-balance-label {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 11px;
}
.leave-progress-track {
    height: 7px;
    overflow: hidden;
    margin-top: 7px;
    border-radius: 99px;
    background: #e9eef5;
}
.leave-progress-bar { height: 100%; border-radius: inherit; }
.progress-normal { background: #3b82f6; }
.progress-high { background: #f59e0b; }
.progress-full { background: #ef4444; }
.history-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 10px;
    border: 1px solid #bfdbfe;
    border-radius: 8px;
    background: #eff6ff;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
}
.history-button:hover {
    color: #1d4ed8;
    background: #dbeafe;
}
.leave-table-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 10px;
    padding: 15px 25px;
    background: #fbfcfe;
    border-top: 1px solid #edf1f6;
    color: #64748b;
    font-size: 12px;
}
.leave-empty-state, .leave-empty-period {
    padding: 45px 20px;
    text-align: center;
}
.leave-empty-state h3, .leave-empty-period h2 {
    color: #172033;
    font-size: 19px;
    font-weight: 850;
}
.leave-empty-state p, .leave-empty-period p {
    color: #64748b;
    font-size: 14px;
}
.leave-empty-period {
    margin-top: 20px;
    border: 1px solid var(--leave-border);
    border-radius: 18px;
    background: #fff;
}
[hidden] { display: none !important; }

@media (max-width: 1100px) {
    .leave-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 768px) {
    .special-leave-page .app-content-header { padding-top: 18px; }
    .leave-page-title { font-size: 26px; }
    .leave-period-card {
        align-items: stretch;
        flex-direction: column;
        padding: 19px;
    }
    .leave-period-form { min-width: 0; width: 100%; }
    .leave-stats-grid { grid-template-columns: 1fr; gap: 12px; }
    .leave-table-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 19px;
    }
    .leave-search-area { padding: 17px 19px; }
    .leave-table-footer { padding: 14px 19px; }
}
</style>
@endpush

@push('prepend-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('specialLeaveSearch');
    const clearButton = document.getElementById('clearSpecialLeaveSearch');
    const tableBody = document.getElementById('specialLeaveTableBody');
    const noResults = document.getElementById('specialLeaveNoResults');
    const visibleCount = document.getElementById('specialLeaveVisibleCount');

    if (!searchInput || !tableBody) return;

    const rows = Array.from(
        tableBody.querySelectorAll('tr.special-leave-row')
    );

    function filterEmployees() {
        const query = searchInput.value.trim().toLocaleLowerCase('id-ID');
        let visible = 0;

        rows.forEach(function (row) {
            const matches = row.textContent
                .toLocaleLowerCase('id-ID')
                .includes(query);

            row.style.display = matches ? '' : 'none';

            if (matches) visible++;
        });

        if (clearButton) {
            clearButton.style.display = searchInput.value ? 'block' : 'none';
        }

        if (noResults) {
            noResults.hidden = !(rows.length > 0 && visible === 0);
        }

        if (visibleCount) {
            visibleCount.textContent =
                'Menampilkan ' + visible.toLocaleString('id-ID') +
                ' dari ' + rows.length.toLocaleString('id-ID') +
                ' pegawai';
        }
    }

    searchInput.addEventListener('input', filterEmployees);

    if (clearButton) {
        clearButton.addEventListener('click', function () {
            searchInput.value = '';
            filterEmployees();
            searchInput.focus();
        });
    }

    filterEmployees();
});
</script>
@endpush
