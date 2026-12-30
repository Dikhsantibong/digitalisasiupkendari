<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Reward &amp; Peringkat Kinerja Pegawai - {{ $period_label }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5px; color: #111827; margin: 0; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 6px; margin-bottom: 8px; }
        .header h1 { margin: 0; font-size: 14px; letter-spacing: 0.4px; }
        .header p { margin: 2px 0 0; font-size: 9px; color: #475569; }
        table { border-collapse: collapse; width: 100%; }
        .cards { width: 100%; margin-bottom: 8px; border-spacing: 4px 0; }
        .cards td { width: 25%; border: 0.7px solid #cbd5e1; background: #f8fafc; padding: 5px 7px; vertical-align: top; }
        .card-label { font-size: 7px; text-transform: uppercase; color: #64748b; font-weight: bold; }
        .card-name { font-size: 9px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        .card-sub { font-size: 7.5px; color: #475569; margin-top: 1px; }
        .grid th, .grid td { border: 0.6px solid #475569; padding: 3px 4px; vertical-align: top; }
        .grid th { background: #163a5f; color: #ffffff; font-size: 7.5px; font-weight: bold; text-align: center; }
        .grid td { font-size: 7.8px; }
        .c { text-align: center; }
        .r { text-align: right; }
        .muted { color: #64748b; font-size: 7px; }
        .top1 { background: #fef3c7; }
        .top2 { background: #f1f5f9; }
        .top3 { background: #ffedd5; }
        .score { font-weight: bold; font-size: 8.5px; color: #0f172a; }
        .note { margin-top: 8px; border: 0.6px solid #cbd5e1; background: #f8fafc; padding: 5px 8px; font-size: 7.2px; color: #334155; line-height: 1.45; }
    </style>
</head>
<body>
    @php
        $fmt = fn (?float $val): string => $val === null ? '-' : number_format($val, 1, ',', '.');
    @endphp

    <div class="header">
        <h1>LAPORAN REWARD &amp; PERINGKAT KINERJA PEGAWAI</h1>
        <p>Unit: <strong>{{ $scope_label }}</strong> &bull; Bagian: <strong>{{ $bagian_label }}</strong> &bull; Periode: <strong>{{ $period_label }}</strong> &bull; Total: <strong>{{ $summary['total_employees'] }}</strong> pegawai (Rata-rata skor: <strong>{{ $fmt($summary['avg_score']) }}</strong>) &bull; Dicetak: {{ $printed_at }}</p>
    </div>

    <table class="cards">
        <tr>
            <td>
                <div class="card-label">Peringkat #1 Terbaik</div>
                @if ($highlights['best_overall'])
                    <div class="card-name">{{ $highlights['best_overall']['name'] }}</div>
                    <div class="card-sub">{{ $highlights['best_overall']['unit_name'] }} &bull; Skor {{ $fmt($highlights['best_overall']['total_score']) }}</div>
                @else
                    <div class="card-sub">-</div>
                @endif
            </td>
            <td>
                <div class="card-label">Paling Sering Menginput</div>
                @if ($highlights['most_inputs'])
                    <div class="card-name">{{ $highlights['most_inputs']['name'] }}</div>
                    <div class="card-sub">{{ number_format($highlights['most_inputs']['effective_inputs'], 0, ',', '.') }} input &bull; {{ $highlights['most_inputs']['hari_aktif_input'] }} hari aktif</div>
                @else
                    <div class="card-sub">-</div>
                @endif
            </td>
            <td>
                <div class="card-label">Absen Paling Tepat Waktu</div>
                @if ($highlights['most_punctual'])
                    <div class="card-name">{{ $highlights['most_punctual']['name'] }}</div>
                    <div class="card-sub">{{ $highlights['most_punctual']['tepat_waktu'] }}/{{ $highlights['most_punctual']['jadwal_kerja'] }} tepat waktu &bull; {{ $highlights['most_punctual']['terlambat'] }} telat</div>
                @else
                    <div class="card-sub">-</div>
                @endif
            </td>
            <td>
                <div class="card-label">Paling Rajin Logsheet</div>
                @if ($highlights['best_logsheet'])
                    <div class="card-name">{{ $highlights['best_logsheet']['name'] }}</div>
                    <div class="card-sub">{{ $highlights['best_logsheet']['own_logsheet'] }} logsheet &bull; {{ $highlights['best_logsheet']['jam_diisi'] }}/{{ $highlights['best_logsheet']['jam_wajib'] }} jam</div>
                @else
                    <div class="card-sub">-</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 18%;">NAMA PEGAWAI</th>
                <th style="width: 13%;">UNIT</th>
                <th style="width: 10%;">BAGIAN</th>
                <th style="width: 12%;">ABSENSI &amp; TEPAT WAKTU<br>({{ $weights['absensi'] }}%)</th>
                <th style="width: 12%;">FREKUENSI INPUT<br>({{ $weights['input'] }}%)</th>
                <th style="width: 11%;">LOGSHEET<br>({{ $weights['logsheet'] }}%)</th>
                <th style="width: 12%;">MINIM TIDAK INPUT<br>({{ $weights['kepatuhan'] }}%)</th>
                <th style="width: 8%;">TOTAL SKOR</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php
                    $rowClass = match ($row['rank']) {
                        1 => 'top1',
                        2 => 'top2',
                        3 => 'top3',
                        default => '',
                    };
                @endphp
                <tr class="{{ $rowClass }}">
                    <td class="c"><strong>{{ $row['rank'] }}</strong></td>
                    <td>
                        <strong>{{ $row['name'] }}</strong>
                        @if (!empty($row['position']) || !empty($row['regu']))
                            <div class="muted">{{ trim(($row['position'] ?? '').($row['regu'] ? ' · Regu '.$row['regu'] : ''), ' ·') }}</div>
                        @endif
                    </td>
                    <td>{{ $row['unit_name'] }}</td>
                    <td>{{ $row['bagian_label'] }}</td>
                    <td class="r">
                        @if ($row['absensi_score'] !== null)
                            <strong>{{ $fmt($row['absensi_score']) }}</strong>
                            <div class="muted">{{ $row['tepat_waktu'] }}/{{ $row['jadwal_kerja'] }} tepat · {{ $row['terlambat'] }} telat</div>
                        @else
                            <span class="muted">N/A</span>
                        @endif
                    </td>
                    <td class="r">
                        <strong>{{ $fmt($row['input_score']) }}</strong>
                        <div class="muted">{{ number_format($row['effective_inputs'], 0, ',', '.') }} input · {{ $row['hari_aktif_input'] }} hari</div>
                    </td>
                    <td class="r">
                        @if ($row['logsheet_score'] !== null)
                            <strong>{{ $fmt($row['logsheet_score']) }}</strong>
                            <div class="muted">{{ $row['own_logsheet'] }} lgs · {{ $row['jam_diisi'] }}/{{ $row['jam_wajib'] }} jam</div>
                        @else
                            <span class="muted">{{ $row['is_operator'] ? 'N/A' : 'Non-Op' }}</span>
                        @endif
                    </td>
                    <td class="r">
                        @if ($row['kepatuhan_score'] !== null)
                            <strong>{{ $fmt($row['kepatuhan_score']) }}</strong>
                            <div class="muted">{{ $row['total_tidak_input'] }} terlewat / {{ $row['total_wajib'] }}</div>
                        @else
                            <span class="muted">N/A</span>
                        @endif
                    </td>
                    <td class="r score">{{ $fmt($row['total_score']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="c" style="padding: 16px;">Belum ada data pegawai untuk filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="note">
        <strong>Metodologi Penilaian Adil:</strong>
        Total Skor (0&ndash;100) dihitung dari rata-rata tertimbang seluruh pilar yang berlaku bagi masing-masing pegawai.
        (1) <strong>Absensi &amp; Tepat Waktu ({{ $weights['absensi'] }}%)</strong>: 50% rasio hadir terjadwal + 50% rasio tidak terlambat.
        (2) <strong>Frekuensi Input ({{ $weights['input'] }}%)</strong>: 60% volume input &amp; aktivitas + 40% konsistensi hari aktif input, dinormalisasi terhadap rekan tertinggi pada bagian yang sama.
        (3) <strong>Logsheet ({{ $weights['logsheet'] }}%, khusus Operator)</strong>: 50% rasio jam logsheet wajib terisi + 50% jumlah logsheet yang diisi vs operator tertinggi.
        (4) <strong>Minim Tidak Input ({{ $weights['kepatuhan'] }}%)</strong>: rasio kewajiban yang terpenuhi dari jadwal tugas, logsheet, status mesin, lembar mutasi, dan penjadwalan bulanan.
        Bila sebuah pilar tidak berlaku (misal non-operator tanpa kewajiban logsheet, atau pegawai belum memiliki jadwal di bulan ini), bobotnya didistribusikan secara proporsional ke pilar yang berlaku agar semua divisi tetap dapat mencapai skor maksimal 100.
    </div>
</body>
</html>
