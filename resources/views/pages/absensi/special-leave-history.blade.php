@extends('layouts.admin')

@section('title', 'Riwayat Cuti Khusus')

@section('content')
<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <h1 style="font-size:28px;font-weight:800;color:#172033;">
                Riwayat Cuti Khusus
            </h1>
            <p style="color:#64748b;">
                Riwayat pengajuan dan penggunaan Cuti Khusus pegawai.
            </p>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            {{-- INFORMASI PEGAWAI --}}
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:22px;margin-bottom:20px;">
                <div style="font-size:13px;color:#64748b;font-weight:700;">
                    PEGAWAI
                </div>

                <h2 style="font-size:22px;font-weight:800;margin:5px 0;">
                    {{ $employee->nama }}
                </h2>

                <div style="color:#64748b;">
                    UID: {{ $employee->uid ?: '-' }}
                </div>

                <form method="GET"
                      action="{{ route('specialLeaveAdmin.history', $employee->id) }}"
                      style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px;">

                    <select name="period_id"
                            style="height:42px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:8px;min-width:220px;">
                        @foreach($periods as $item)
                            <option value="{{ $item->id }}"
                                {{ (int)$period->id === (int)$item->id ? 'selected' : '' }}>
                                {{ $item->name }}
                            </option>
                        @endforeach
                    </select>

                    <button type="submit"
                            style="height:42px;padding:0 16px;border:0;border-radius:8px;background:#2563eb;color:white;font-weight:700;">
                        Tampilkan
                    </button>

                    <a href="{{ route('specialLeaveAdmin.statistics', ['period_id' => $period->id]) }}"
                       style="height:42px;display:inline-flex;align-items:center;padding:0 16px;border:1px solid #cbd5e1;border-radius:8px;color:#334155;text-decoration:none;font-weight:700;">
                        Kembali ke Statistik
                    </a>
                </form>

                <br>

                @if (!$entitlement)
                    <div class="alert alert-warning">
                        <i class="fas fa-info-circle mr-1"></i>
                        Pegawai ini belum memiliki data hak Cuti Khusus
                        pada periode {{ $period->name ?? 'yang dipilih' }}.
                        Saldo Cuti Khusus ditampilkan sebesar 0 hari.
                    </div>
                @endif
            </div>

            {{-- RINGKASAN SALDO --}}
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px;">

                <div style="background:#fff;padding:18px;border:1px solid #e2e8f0;border-radius:12px;">
                    <div style="font-size:13px;color:#64748b;">Jatah Cuti</div>
                    <strong style="font-size:27px;color:#1d4ed8;">
                        {{ $allowance }} hari
                    </strong>
                </div>

                <div style="background:#fff;padding:18px;border:1px solid #e2e8f0;border-radius:12px;">
                    <div style="font-size:13px;color:#64748b;">Terpakai</div>
                    <strong style="font-size:27px;color:#c2410c;">
                        {{ $used }} hari
                    </strong>
                </div>

                <div style="background:#fff;padding:18px;border:1px solid #e2e8f0;border-radius:12px;">
                    <div style="font-size:13px;color:#64748b;">Penyesuaian Kredit</div>
                    <strong style="font-size:27px;color:#15803d;">
                        {{ $credit }} hari
                    </strong>
                </div>

                <div style="background:#fff;padding:18px;border:1px solid #e2e8f0;border-radius:12px;">
                    <div style="font-size:13px;color:#64748b;">Sisa Saldo</div>
                    <strong style="font-size:27px;color:#15803d;">
                        {{ $remaining }} hari
                    </strong>
                </div>

            </div>

            {{-- TABEL RIWAYAT --}}
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">

                <div style="padding:20px;border-bottom:1px solid #e2e8f0;">
                    <h3 style="margin:0;font-size:19px;font-weight:800;">
                        Daftar Riwayat Pengajuan
                    </h3>
                    <p style="margin:5px 0 0;color:#64748b;font-size:14px;">
                        Periode {{ $period->name }}
                    </p>
                </div>

                <div style="overflow-x:auto;">
                    <table style="width:100%;min-width:850px;border-collapse:collapse;">
                        <thead>
                            <tr style="background:#f8fafc;">
                                <th style="padding:14px;text-align:center;">No.</th>
                                <th style="padding:14px;text-align:left;">Tanggal Cuti</th>
                                <th style="padding:14px;text-align:center;">Hari Dipotong</th>
                                <th style="padding:14px;text-align:center;">Tanggal Pengajuan</th>
                                <th style="padding:14px;text-align:center;">Status</th>
                                <th style="padding:14px;text-align:left;">Catatan Persetujuan</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($history as $item)
                                @php
                                    $status = strtolower((string) $item->status);

                                    if (in_array($status, ['approved', 'disetujui'])) {
                                        $statusLabel = 'Disetujui';
                                        $statusColor = '#15803d';
                                        $statusBg = '#dcfce7';
                                    } elseif (in_array($status, ['rejected', 'ditolak'])) {
                                        $statusLabel = 'Ditolak';
                                        $statusColor = '#b91c1c';
                                        $statusBg = '#fee2e2';
                                    } else {
                                        $statusLabel = 'Menunggu';
                                        $statusColor = '#a16207';
                                        $statusBg = '#fef3c7';
                                    }
                                @endphp

                                <tr style="border-top:1px solid #edf1f6;">
                                    <td style="padding:15px;text-align:center;">
                                        {{ $loop->iteration }}
                                    </td>

                                    <td style="padding:15px;">
                                        <strong>
                                            {{ \Carbon\Carbon::parse($item->date_start)->format('d-m-Y') }}
                                        </strong>
                                        <br>
                                        <span style="color:#64748b;font-size:13px;">
                                            s/d
                                            {{ \Carbon\Carbon::parse($item->date_end)->format('d-m-Y') }}
                                        </span>
                                    </td>

                                    <td style="padding:15px;text-align:center;">
                                        @if($item->days_deducted !== null)
                                            <strong style="color:#c2410c;">
                                                {{ (int)$item->days_deducted }} hari
                                            </strong>
                                        @else
                                            <span style="color:#94a3b8;">-</span>
                                        @endif
                                    </td>

                                    <td style="padding:15px;text-align:center;">
                                        {{ $item->created_at
                                            ? \Carbon\Carbon::parse($item->created_at)->format('d-m-Y H:i')
                                            : '-' }}
                                    </td>

                                    <td style="padding:15px;text-align:center;">
                                        <span style="
                                            display:inline-block;
                                            padding:6px 10px;
                                            border-radius:20px;
                                            color:{{ $statusColor }};
                                            background:{{ $statusBg }};
                                            font-size:12px;
                                            font-weight:800;
                                        ">
                                            {{ $statusLabel }}
                                        </span>
                                    </td>

                                    <td style="padding:15px;color:#64748b;">
                                        {{ $item->approval_note ?: '-' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6"
                                        style="padding:40px;text-align:center;color:#64748b;">
                                        Belum ada riwayat pengajuan Cuti Khusus pada periode ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div style="padding:15px 20px;background:#f8fafc;color:#64748b;font-size:13px;">
                    Total pengajuan: {{ $history->count() }}
                </div>

            </div>
        </div>
    </div>
</main>
@endsection
