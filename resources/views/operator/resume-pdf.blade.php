{{-- PDF (A4 portrait) Resume Statistik satu pegawai satu bulan: kehadiran, kegiatan, kepatuhan input (jadwal, logsheet, status mesin) dan realisasi harian. Hitam-putih, tanpa warna (user, 2026-12-16). Data: Operator\ResumeController::pdf() + ResumeCompliance. --}}
@php
    $k = $employee['kehadiran'];
    $jadwal = $kepatuhan['jadwal'];
    $logsheet = $kepatuhan['logsheet'];
    $mutasi = $kepatuhan['mutasi'] ?? null;
    $penjadwalan = $kepatuhan['penjadwalan'] ?? [];
    $hasLainnya = $mutasi !== null || $penjadwalan !== [];
    // Section numbers after 3 shift with the optional sections.
    $sectionLainnya = $logsheet !== null ? 5 : 4;
    $sectionHarian = $sectionLainnya + ($hasLainnya ? 1 : 0);
    $shiftName = ['pagi' => 'Pagi', 'sore' => 'Sore', 'malam' => 'Malam'];
    $date = fn (string $value): string => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
    $statusLabel = [
        'hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'tidak_hadir' => 'Tidak hadir',
        'menunggu' => 'Menunggu absen', 'di_luar_jadwal' => 'Di luar jadwal',
    ];
    $percent = fn (int $part, int $total): string => $total > 0 ? number_format($part / $total * 100, 1, ',', '.').'%' : '-';
    // Status mesin tidak tercatat, one row per shift with its machines.
    $statusRows = collect($logsheet['status_list'] ?? [])
        ->groupBy(fn (array $row): string => $row['date'].'|'.$row['shift'])
        ->map(fn ($rows): array => ['date' => $rows[0]['date'], 'shift' => $rows[0]['shift'], 'machines' => $rows->pluck('machine')->implode(', ')])
        ->values();
    // Jam logsheet kosong, one row per shift: per mesin the lembar with their hours (first–last when many).
    $hours = fn (array $slots): string => count($slots) <= 4 ? implode(', ', $slots) : $slots[0].'–'.end($slots);
    $logsheetRows = collect($logsheet['tidak_list'] ?? [])
        ->groupBy(fn (array $row): string => $row['date'].'|'.$row['shift'])
        ->map(fn ($rows): array => [
            'date' => $rows[0]['date'],
            'shift' => $rows[0]['shift'],
            'count' => $rows->sum(fn (array $row): int => count($row['slots'])),
            // Machines missing the same lembar & hours share one line.
            'detail' => $rows->groupBy('machine')
                ->map(fn ($sheets): string => $sheets->map(fn (array $row): string => $row['sheet'].' '.count($row['slots']).' jam ('.$hours($row['slots']).')')->implode('; '))
                ->groupBy(fn (string $text): string => $text, true)
                ->map(fn ($machines, string $text): string => $machines->keys()->implode(', ').' — '.$text)
                ->values()->all(),
        ])
        ->values();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Resume {{ $employee['name'] }} - {{ $periodLabel }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 11mm 14mm 11mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: middle; }
        .head img { max-height: 28px; max-width: 110px; }
        .title { text-align: center; font-weight: bold; font-size: 12px; letter-spacing: 0.3px; }
        .sub { text-align: center; font-size: 8.5px; padding-top: 2px; }
        .rule { border-top: 1.5px solid #000; margin: 6px 0 8px 0; }
        .ident td { padding: 1.5px 4px 1.5px 0; vertical-align: top; }
        .ident td.k { width: 70px; }
        h2 { font-size: 9px; margin: 10px 0 4px 0; text-transform: uppercase; }
        .grid th, .grid td { border: 0.6px solid #000; padding: 2px 3px; vertical-align: top; }
        .grid th { background: #163a5f; color: #ffffff; font-weight: bold; text-align: center; }
        .grid td.c { text-align: center; }
        .grid td.r { text-align: right; }
        .grid tr.total td { font-weight: bold; }
        .note { font-size: 7px; margin-top: 3px; }
        .muted { color: #444; }
        .empty { border: 0.6px solid #000; padding: 4px; text-align: center; font-style: italic; }
        .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 6.5px; color: #444; }
        .avoid { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="footer">Dicetak {{ $printedAt }} WITA &middot; KIT-SIPP &middot; Resume {{ $employee['name'] }} &middot; {{ $periodLabel }}</div>

    <table class="head">
        <tr>
            <td style="width: 20%;">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
            <td>
                <div class="title">RESUME KEHADIRAN, KEGIATAN &amp; KEPATUHAN INPUT</div>
                <div class="sub">{{ $unit->name }} &middot; Periode {{ $periodLabel }}</div>
            </td>
            <td style="width: 20%; text-align: right;">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
        </tr>
    </table>
    <div class="rule"></div>

    <table class="ident">
        <tr><td class="k">Nama</td><td>: <strong>{{ $employee['name'] }}</strong></td><td class="k">Unit</td><td>: {{ $unit->name }}</td></tr>
        <tr>
            <td class="k">Jabatan</td><td>: {{ $employee['position'] ?? '-' }}@if($employee['regu']) (Regu {{ $employee['regu'] }}{{ $employee['is_shift_leader'] ? ', Leader Shift' : '' }})@endif</td>
            <td class="k">Bagian</td><td>: {{ $employee['bagian_label'] }}</td>
        </tr>
    </table>

    {{-- 1. Ringkasan --}}
    <h2>1. Ringkasan</h2>
    <table class="grid">
        <thead>
            <tr><th style="width: 46%;">Uraian</th><th>Wajib</th><th>Dilaksanakan</th><th>Tidak dilaksanakan</th><th>Persentase</th></tr>
        </thead>
        <tbody>
            <tr>
                <td>Kehadiran sesuai Jadwal Shift (hari kerja)</td>
                <td class="c">{{ $k['jadwal_kerja'] }}</td>
                <td class="c">{{ $k['hadir'] }}</td>
                <td class="c">{{ $k['tidak_hadir'] }}</td>
                <td class="c">{{ $k['percent'] === null ? '-' : number_format($k['percent'] * 100, 1, ',', '.').'%' }}</td>
            </tr>
            <tr>
                <td>Input kegiatan sesuai jadwal</td>
                <td class="c">{{ $jadwal['total'] - $jadwal['berjalan'] }}</td>
                <td class="c">{{ $jadwal['diinput'] }}</td>
                <td class="c">{{ $jadwal['tidak'] }}</td>
                <td class="c">{{ $percent($jadwal['diinput'], $jadwal['total'] - $jadwal['berjalan']) }}</td>
            </tr>
            @if($logsheet !== null)
                <tr>
                    <td>Jam logsheet selama shift ({{ $logsheet['shifts'] }} shift)</td>
                    <td class="c">{{ $logsheet['jam_wajib'] }}</td>
                    <td class="c">{{ $logsheet['jam_diisi'] }}</td>
                    <td class="c">{{ $logsheet['jam_kosong'] }}</td>
                    <td class="c">{{ $percent($logsheet['jam_diisi'], $logsheet['jam_wajib']) }}</td>
                </tr>
                <tr>
                    <td>Status mesin tercatat per shift (mesin &times; shift)</td>
                    <td class="c">{{ $logsheet['status_wajib'] }}</td>
                    <td class="c">{{ $logsheet['status_wajib'] - $logsheet['status_kosong'] }}</td>
                    <td class="c">{{ $logsheet['status_kosong'] }}</td>
                    <td class="c">{{ $percent($logsheet['status_wajib'] - $logsheet['status_kosong'], $logsheet['status_wajib']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <div class="note muted">
        Terlambat {{ $k['terlambat'] }} kali &middot; absen di luar jadwal {{ $k['di_luar_jadwal'] }} kali
        &middot; Shift P {{ $k['shift']['P'] }}, S {{ $k['shift']['S'] }}, M {{ $k['shift']['M'] }}, OFF {{ $k['shift']['OFF'] }}
        @foreach($absen as $code => $label)
            @if(($k['absen'][$code] ?? 0) > 0) &middot; {{ $label }} {{ $k['absen'][$code] }} @endif
        @endforeach
        &middot; menggantikan {{ $employee['tukar_shift']['menggantikan'] }}, digantikan {{ $employee['tukar_shift']['digantikan'] }}.
        @if($jadwal['berjalan'] > 0) Jadwal hari ini yang belum diinput ({{ $jadwal['berjalan'] }}) belum dihitung. @endif
    </div>

    {{-- 2. Kegiatan --}}
    <h2>2. Kegiatan yang diinput</h2>
    <table class="grid avoid">
        <thead><tr><th style="width: 6%;">No</th><th>Kegiatan</th><th style="width: 18%;">Jumlah</th></tr></thead>
        <tbody>
            @foreach($pekerjaan as $key => $label)
                <tr @class(['total' => $key === 'aktivitas'])>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td>{{ $label }}</td>
                    <td class="c">{{ $employee['pekerjaan'][$key] ?? 0 }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- 3. Kepatuhan jadwal --}}
    <h2>3. Kepatuhan input jadwal</h2>
    @if($jadwal['per_jenis'] === [])
        <div class="empty">Tidak ada jadwal yang mewajibkan input untuk pegawai ini pada periode ini.</div>
    @else
        <table class="grid">
            <thead>
                <tr><th style="width: 6%;">No</th><th style="width: 16%;">Bagian</th><th>Jadwal</th><th style="width: 9%;">Wajib</th><th style="width: 9%;">Diinput</th><th style="width: 11%;">Tidak diinput</th><th style="width: 9%;">Hari ini</th></tr>
            </thead>
            <tbody>
                @foreach($jadwal['per_jenis'] as $row)
                    <tr>
                        <td class="c">{{ $loop->iteration }}</td>
                        <td>{{ $row['module'] }}</td>
                        <td>{{ $row['label'] }}</td>
                        <td class="c">{{ $row['total'] }}</td>
                        <td class="c">{{ $row['diinput'] }}</td>
                        <td class="c">{{ $row['tidak'] }}</td>
                        <td class="c">{{ $row['berjalan'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="3" class="r">Jumlah</td>
                    <td class="c">{{ $jadwal['total'] }}</td>
                    <td class="c">{{ $jadwal['diinput'] }}</td>
                    <td class="c">{{ $jadwal['tidak'] }}</td>
                    <td class="c">{{ $jadwal['berjalan'] }}</td>
                </tr>
            </tbody>
        </table>

        <h2 style="font-size: 8.5px; text-transform: none;">Rincian jadwal yang sudah diinput ({{ count($jadwal['diinput_list'] ?? []) }})</h2>
        @if(($jadwal['diinput_list'] ?? []) === [])
            <div class="empty">Belum ada jadwal wajib yang tercatat sudah diinput pada periode ini.</div>
        @else
            <table class="grid">
                <thead><tr><th style="width: 6%;">No</th><th style="width: 13%;">Tanggal</th><th style="width: 16%;">Bagian</th><th>Jadwal</th></tr></thead>
                <tbody>
                    @foreach($jadwal['diinput_list'] as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td class="c">{{ $date($row['date']) }}</td>
                            <td>{{ $row['module'] }}</td>
                            <td>{{ $row['title'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2 style="font-size: 8.5px; text-transform: none;">Rincian jadwal yang tidak diinput ({{ count($jadwal['tidak_list']) }})</h2>
        @if($jadwal['tidak_list'] === [])
            <div class="empty">Semua jadwal yang telah lewat sudah diinput.</div>
        @else
            <table class="grid">
                <thead><tr><th style="width: 6%;">No</th><th style="width: 13%;">Tanggal</th><th style="width: 16%;">Bagian</th><th>Jadwal</th></tr></thead>
                <tbody>
                    @foreach($jadwal['tidak_list'] as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td class="c">{{ $date($row['date']) }}</td>
                            <td>{{ $row['module'] }}</td>
                            <td>{{ $row['title'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    {{-- 4. Logsheet & status mesin (operator) --}}
    @if($logsheet !== null)
        <h2>4. Logsheet &amp; status mesin selama shift</h2>
        <div class="note" style="margin: 0 0 4px 0;">
            Dihitung dari setiap jam baca logsheet mesin unit di dalam shift yang dijalani menurut Jadwal Shift, setelah jam tersebut terkunci.
            Jam mesin yang tidak beroperasi (status selain OPS) tidak diwajibkan.
        </div>

        <h2 style="font-size: 8.5px; text-transform: none;">Jam logsheet yang tidak diisi ({{ $logsheet['jam_kosong'] }} jam)</h2>
        @if($logsheetRows->isEmpty())
            <div class="empty">Semua jam logsheet selama shift sudah diisi.</div>
        @else
            <table class="grid">
                <thead><tr><th style="width: 6%;">No</th><th style="width: 12%;">Tanggal</th><th style="width: 6%;">Shift</th><th style="width: 8%;">Jam kosong</th><th>Mesin, lembar &amp; jam yang tidak diisi</th></tr></thead>
                <tbody>
                    @foreach($logsheetRows as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td class="c">{{ $date($row['date']) }}</td>
                            <td class="c">{{ $row['shift'] }}</td>
                            <td class="c">{{ $row['count'] }}</td>
                            <td>@foreach($row['detail'] as $line)<div>{{ $line }}</div>@endforeach</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2 style="font-size: 8.5px; text-transform: none;">Status mesin tidak tercatat ({{ $logsheet['status_kosong'] }} mesin &times; shift)</h2>
        @if($statusRows->isEmpty())
            <div class="empty">Status mesin tercatat di setiap shift.</div>
        @else
            <table class="grid">
                <thead><tr><th style="width: 6%;">No</th><th style="width: 13%;">Tanggal</th><th style="width: 7%;">Shift</th><th>Mesin tanpa status</th></tr></thead>
                <tbody>
                    @foreach($statusRows as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td class="c">{{ $date($row['date']) }}</td>
                            <td class="c">{{ $row['shift'] }}</td>
                            <td>{{ $row['machines'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    {{-- Lembar mutasi (operator) & jadwal bulanan belum dibuat (koordinator), user 2026-12-21 --}}
    @if($hasLainnya)
        <h2>{{ $sectionLainnya }}. Lembar mutasi &amp; jadwal bulanan</h2>
        @if($mutasi !== null)
            <h2 style="font-size: 8.5px; text-transform: none;">Lembar mutasi belum lengkap ({{ $mutasi['kosong'] }} dari {{ $mutasi['wajib'] }} shift)</h2>
            @if($mutasi['list'] === [])
                <div class="empty">Lembar mutasi setiap shift sudah dibuat, diserahkan dan diterima.</div>
            @else
                <table class="grid">
                    <thead><tr><th style="width: 6%;">No</th><th style="width: 13%;">Tanggal</th><th style="width: 9%;">Shift</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        @foreach($mutasi['list'] as $row)
                            <tr>
                                <td class="c">{{ $loop->iteration }}</td>
                                <td class="c">{{ $date($row['date']) }}</td>
                                <td class="c">{{ $shiftName[$row['shift']] ?? $row['shift'] }}</td>
                                <td>{{ $row['status_label'] }} (sebagai {{ $row['role'] }})</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endif
        @if($penjadwalan !== [])
            <h2 style="font-size: 8.5px; text-transform: none;">Jadwal bulanan belum dibuat ({{ count($penjadwalan) }})</h2>
            <table class="grid">
                <thead><tr><th style="width: 6%;">No</th><th style="width: 22%;">Bagian</th><th>Jadwal</th></tr></thead>
                <tbody>
                    @foreach($penjadwalan as $row)
                        <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $row['module'] }}</td><td>{{ $row['label'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    {{-- Realisasi harian --}}
    <h2>{{ $sectionHarian }}. Realisasi harian</h2>
    <table class="grid">
        <thead>
            <tr><th style="width: 11%;">Tanggal</th><th style="width: 8%;">Hari</th><th style="width: 7%;">Jadwal</th><th style="width: 15%;">Kehadiran</th><th style="width: 8%;">Masuk</th><th style="width: 8%;">Pulang</th><th style="width: 9%;">Logsheet</th><th style="width: 9%;">Aktivitas</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
            @foreach($days as $day)
                <tr>
                    <td class="c">{{ $date($day['date']) }}</td>
                    <td>{{ $day['name'] }}</td>
                    <td class="c">{{ $day['code'] ?? '-' }}</td>
                    <td>{{ $day['status'] !== null ? $statusLabel[$day['status']] : '-' }}{{ $day['late_minutes'] ? ' ('.$day['late_minutes'].' mnt)' : '' }}</td>
                    <td class="c">{{ $day['check_in'] ?? '-' }}</td>
                    <td class="c">{{ $day['check_out'] ?? '-' }}</td>
                    <td class="c">{{ $day['logsheet'] }}</td>
                    <td class="c">{{ count($day['aktivitas']) }}</td>
                    <td>{{ $day['note'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $activityRows = collect($days)
            ->flatMap(fn (array $day) => collect($day['aktivitas'] ?? [])->map(fn (array $act): array => [
                'date' => $day['date'],
                'time' => $act['time'] ?? '-',
                'description' => $act['description'] ?? '-',
            ]))
            ->values();
    @endphp

    {{-- Aktivitas & data yang diinput --}}
    <h2>{{ $sectionHarian + 1 }}. Rincian aktivitas &amp; data yang diinput ({{ $activityRows->count() }} aktivitas)</h2>
    @if($activityRows->isEmpty())
        <div class="empty">Belum ada aktivitas input tercatat pada periode ini.</div>
    @else
        <table class="grid">
            <thead>
                <tr><th style="width: 6%;">No</th><th style="width: 12%;">Tanggal</th><th style="width: 9%;">Jam</th><th>Uraian Aktivitas / Data yang Diinput</th></tr>
            </thead>
            <tbody>
                @foreach($activityRows as $row)
                    <tr>
                        <td class="c">{{ $loop->iteration }}</td>
                        <td class="c">{{ $date($row['date']) }}</td>
                        <td class="c">{{ $row['time'] }}</td>
                        <td>{{ $row['description'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
