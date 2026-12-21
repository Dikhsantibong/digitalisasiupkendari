{{-- PDF (A4 landscape) Monitoring Kepatuhan & Pengawasan — siapa yang belum patuh lalu rincian temuannya. Data: Monitoring\MonitoringController::kepatuhanPdf(); Excel = halaman ini (ExportPdfLayout). --}}
@php
    $violators = $oversight['violators']['rows'] ?? [];
    $logsheet = $oversight['logsheet_issues']['items'] ?? [];
    $mutasi = $oversight['mutasi_issues']['items'] ?? [];
    $missed = $oversight['missed_schedules']['items'] ?? [];
    $coordinators = $oversight['unscheduled_coordinators']['items'] ?? [];
    $date = fn (?string $d): string => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '';
    $people = function (array $responsible): string {
        return collect($responsible)
            ->map(fn (array $shift): string => $shift['shift_label'].': '.collect($shift['regus'] ?? [])
                ->map(fn (array $r): string => trim(($r['regu'] ? 'Regu '.$r['regu'] : '').($r['leader_name'] ? ' ('.$r['leader_name'].')' : '')))
                ->filter()->implode(', '))
            ->implode('; ');
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kepatuhan & Pengawasan - {{ $period_label }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm 10mm 14mm 10mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: middle; }
        .head img { max-height: 34px; max-width: 130px; }
        .title { text-align: center; font-weight: bold; font-size: 13px; }
        .sub { text-align: center; font-size: 9px; padding-bottom: 6px; }
        .grid td, .grid th { border: 1px solid #000; padding: 2px 4px; vertical-align: top; }
        .grid th { font-weight: bold; text-align: center; background: #fde68a; }
        .section { font-weight: bold; font-size: 10px; padding: 8px 0 3px 0; }
        .c { text-align: center; }
        .muted { color: #444; }
        .empty { text-align: center; font-style: italic; color: #444; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td style="width: 25%;">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
            <td>
                <div class="title">MONITORING KEPATUHAN &amp; PENGAWASAN</div>
                <div class="sub">{{ $unit_label }} — {{ $oversight['window_label'] ?? $period_label }}</div>
            </td>
            <td style="width: 25%; text-align: right;">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
        </tr>
    </table>

    <table class="grid">
        <tr>
            <th>Belum Patuh (regu/orang)</th>
            <th>Logsheet Bermasalah</th>
            <th>Lembar Mutasi Tertunda</th>
            <th>Tugas Jadwal Terlewat</th>
            <th>Jadwal Belum Dibuat</th>
            <th>Dicetak</th>
        </tr>
        <tr>
            <td class="c">{{ count($violators) }}</td>
            <td class="c">{{ $oversight['logsheet_issues']['summary']['total'] ?? 0 }}</td>
            <td class="c">{{ $oversight['mutasi_issues']['summary']['total'] ?? 0 }}</td>
            <td class="c">{{ $oversight['missed_schedules']['summary']['total'] ?? 0 }}</td>
            <td class="c">{{ $oversight['unscheduled_coordinators']['summary']['total_missing_schedules'] ?? 0 }}</td>
            <td class="c">{{ $printed_at }}</td>
        </tr>
    </table>

    <div class="section">1. Siapa yang Belum Patuh</div>
    <table class="grid">
        <thead>
            <tr>
                <th style="width: 3%;">No</th>
                <th style="width: 11%;">Unit</th>
                <th style="width: 15%;">Regu / Nama</th>
                <th style="width: 17%;">Anggota</th>
                <th style="width: 5%;">Logsheet</th>
                <th style="width: 5%;">Mutasi</th>
                <th style="width: 5%;">Tugas</th>
                <th style="width: 5%;">Jadwal</th>
                <th style="width: 5%;">Total</th>
                <th style="width: 9%;">Shift</th>
                <th>Contoh Temuan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($violators as $i => $row)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $row['unit_name'] }}</td>
                    <td>{{ $row['regu'] ? 'Regu '.$row['regu'].' — ' : '' }}{{ $row['name'] ?? 'Belum ada nama' }}<br><span class="muted">{{ $row['role'] }}</span></td>
                    <td>{{ implode(', ', $row['members'] ?? []) }}</td>
                    <td class="c">{{ $row['counts']['logsheet'] ?: '' }}</td>
                    <td class="c">{{ $row['counts']['mutasi'] ?: '' }}</td>
                    <td class="c">{{ $row['counts']['jadwal'] ?: '' }}</td>
                    <td class="c">{{ $row['counts']['penjadwalan'] ?: '' }}</td>
                    <td class="c"><b>{{ $row['total'] }}</b></td>
                    <td>{{ collect($row['shifts'] ?? [])->map(fn (array $s): string => $s['label'].' '.$s['count'].'x')->implode(', ') }}</td>
                    <td>{!! collect($row['details'] ?? [])->map(fn (array $d): string => e($d['text']))->implode('<br>') !!}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty">Semua sudah patuh pada rentang ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($oversight['logsheet_issues'] !== null)
        <div class="section">2. Logsheet &amp; Status Mesin</div>
        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 3%;">No</th>
                    <th style="width: 7%;">Tanggal</th>
                    <th style="width: 11%;">Unit</th>
                    <th style="width: 9%;">Mesin</th>
                    <th style="width: 18%;">Masalah</th>
                    <th style="width: 7%;">Jam Terisi</th>
                    <th style="width: 15%;">Jam Kosong</th>
                    <th>Penanggung Jawab</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logsheet as $i => $item)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td class="c">{{ $date($item['date']) }}</td>
                        <td>{{ $item['unit_name'] }}</td>
                        <td>{{ $item['machine_name'] }}</td>
                        <td>{{ $item['issue_label'] }}@if(! empty($item['stop_note']))<br><span class="muted">{{ $item['stop_note'] }}</span>@endif</td>
                        <td class="c">{{ $item['filled_slots'] }}/{{ $item['expected_slots'] }}</td>
                        <td>{{ $item['missing_slots_count'] ? $item['missing_slots_count'].' jam: '.implode(', ', $item['missing_slots_sample'] ?? []) : '' }}</td>
                        <td>{{ $people($item['responsible'] ?? []) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">Tidak ada temuan logsheet.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if ($oversight['mutasi_issues'] !== null)
        <div class="section">3. Lembar Mutasi Tertunda</div>
        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 3%;">No</th>
                    <th style="width: 8%;">Tanggal</th>
                    <th style="width: 8%;">Shift</th>
                    <th style="width: 15%;">Unit</th>
                    <th style="width: 18%;">Regu / Leader</th>
                    <th style="width: 14%;">Status</th>
                    <th>Penanggung Jawab</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($mutasi as $i => $item)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td class="c">{{ $date($item['date']) }}</td>
                        <td class="c">{{ $item['shift_label'] }}</td>
                        <td>{{ $item['unit_name'] }}</td>
                        <td>{{ $item['regu'] ? 'Regu '.$item['regu'] : '-' }}{{ $item['leader_name'] ? ' ('.$item['leader_name'].')' : '' }}</td>
                        <td>{{ $item['status_label'] }}</td>
                        <td>{{ isset($item['responsible']) ? $people([$item['responsible']]) : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">Tidak ada lembar mutasi tertunda.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="section">4. Tugas Terjadwal yang Belum Diinput</div>
    <table class="grid">
        <thead>
            <tr>
                <th style="width: 3%;">No</th>
                <th style="width: 8%;">Tanggal</th>
                <th style="width: 15%;">Unit</th>
                <th style="width: 11%;">Modul</th>
                <th>Tugas</th>
                <th style="width: 22%;">Petugas</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($missed as $i => $item)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td class="c">{{ $date($item['date']) }}</td>
                    <td>{{ $item['unit_name'] }}</td>
                    <td>{{ $item['module_label'] }}</td>
                    <td>{{ $item['title'] }}</td>
                    <td>{{ $item['assignee_label'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">Tidak ada tugas terjadwal yang terlewat.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section">5. Koordinator Belum Membuat Jadwal</div>
    <table class="grid">
        <thead>
            <tr>
                <th style="width: 3%;">No</th>
                <th style="width: 15%;">Unit</th>
                <th style="width: 11%;">Modul</th>
                <th style="width: 18%;">Koordinator</th>
                <th style="width: 8%;">Belum Dibuat</th>
                <th>Jadwal yang Belum Dibuat</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($coordinators as $i => $item)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $item['unit_name'] }}</td>
                    <td>{{ $item['module_label'] }}</td>
                    <td>{{ $item['coordinator_name'] ?? 'Belum ada akun' }}<br><span class="muted">{{ $item['coordinator_role'] }}</span></td>
                    <td class="c">{{ $item['missing_count'] }}/{{ $item['total_schedules'] }}</td>
                    <td>{{ collect($item['missing_schedules'] ?? [])->pluck('label')->implode(', ') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">Semua koordinator sudah membuat jadwal.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
