{{--
    Surat Perintah Kerja Lembur (SPKL), the form lembur of the Pengajuan Absensi
    (App\Models\OvertimeOrder), laid out like MKP's own form. A signer who has
    not signed yet is printed by name with an empty Tanggal and Tanda tangan.
    Params: $order, $unitName, $logo, $signatures (step id => data URI), $timezone.
--}}
@php
    $row = 'border:1px solid #000; border-collapse:collapse; width:100%; margin-top:-1px;';
    $box = fn (bool $checked): string => '<span style="display:inline-block; width:12px; height:12px; line-height:11px; border:1px solid #000; text-align:center; font-size:10px; font-weight:bold;">'.($checked ? '√' : '&nbsp;').'</span>';
    $holiday = $order->day_type === \App\Enums\OvertimeDayType::HariLibur;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>SPKL {{ $order->number }}</title>
    <style>
        @page { margin: 34px 34px 46px 34px; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10px; color: #000; line-height: 1.35; }
        td { padding: 4px 6px; vertical-align: top; }
        .c { text-align: center; vertical-align: middle; }
        .l { border-left: 1px solid #000; }
        .b { border-bottom: 1px solid #000; }
        .plain td { padding: 2px 0; }
        .signer { page-break-inside: avoid; }
    </style>
</head>
<body>
    <table style="{{ $row }}">
        <tr>
            <td style="width:24%; padding:8px;"><img src="{{ $logo }}" alt="MKP" style="height:46px;"></td>
            <td class="c" style="width:52%; font-size:13px; font-weight:bold;">SURAT PERINTAH KERJA LEMBUR (SPKL)</td>
            <td style="width:24%;"></td>
        </tr>
    </table>

    <table style="{{ $row }}">
        <tr>
            <td style="width:14%;">No.</td>
            <td style="width:32%;">: {{ $order->number }}</td>
            <td style="width:27%;">{!! $box(! $holiday) !!} Lembur Hari Kerja</td>
            <td style="width:27%;">{!! $box($holiday) !!} Lembur Hari Libur</td>
        </tr>
    </table>

    <table style="{{ $row }}">
        <tr>
            <td style="width:14%;">Unit</td>
            <td style="width:32%;">: {{ $unitName }}</td>
            <td style="width:54%;">Dicentang ( √ ) sesuai keterangan pekerjaan</td>
        </tr>
    </table>

    <table style="{{ $row }}">
        <tr>
            <td style="min-height:52px; padding-bottom:10px;">
                Nama Karyawan Yang Ditugaskan :
                @foreach ($order->employees as $employee)
                    <div style="padding:3px 0 0 14%;">{{ $loop->iteration }}. {{ mb_strtoupper($employee->name) }}{{ $employee->nip ? ' ('.$employee->nip.')' : '' }}</div>
                @endforeach
            </td>
        </tr>
    </table>

    <table style="{{ $row }}">
        <tr>
            <td class="c b" style="width:45%;">Uraian Pekerjaan yang Dikerjakan</td>
            <td class="c b l" style="width:28%;">Sasaran :</td>
            <td class="c b l" style="width:27%;">Alasan :</td>
        </tr>
        <tr>
            <td class="c" style="height:92px;">{!! nl2br(e($order->description)) !!}</td>
            <td class="c l">{!! nl2br(e($order->target)) !!}</td>
            <td class="c l">{!! nl2br(e($order->reason)) !!}</td>
        </tr>
    </table>

    <table style="{{ $row }}">
        <tr>
            <td style="width:16%;">Mulai tanggal</td>
            <td style="width:57%;">: {{ $order->starts_at->format('d/m/Y') }}</td>
            <td class="l" style="width:27%;">Jam : {{ $order->starts_at->format('H.i') }}</td>
        </tr>
        <tr>
            <td>Selesai</td>
            <td>: {{ $order->ends_at->format('d/m/Y') }}</td>
            <td class="l">Jam : {{ $order->ends_at->format('H.i') }}</td>
        </tr>
    </table>

    <table style="{{ $row }}">
        <tr>
            <td style="height:44px;">
                Hasil Pekerjaan
                <div style="text-align:center; font-style:italic; padding-top:6px;">{!! nl2br(e((string) $order->result)) !!}</div>
            </td>
        </tr>
    </table>

    @foreach ($order->steps as $step)
        <table class="signer" style="{{ $row }}">
            <tr>
                <td class="b" colspan="3">{{ $step->caption() }} :</td>
            </tr>
            <tr>
                <td style="width:55%; padding:4px 6px;">
                    <table class="plain" style="width:100%; border-collapse:collapse;">
                        <tr><td style="width:24%;">Nama</td><td>: {{ mb_strtoupper($step->name) }}</td></tr>
                        <tr><td>No. Induk</td><td>: {{ $step->nip ?: '-' }}</td></tr>
                        <tr><td>Jabatan</td><td>: {{ $step->position }}</td></tr>
                    </table>
                </td>
                <td class="l" style="width:18%;">
                    Tanggal :
                    <div style="padding-top:8px; text-align:center;">{{ $step->signed_at?->timezone($timezone)->format('d/m/Y') }}</div>
                </td>
                <td class="l" style="width:27%;">
                    Tanda tangan :
                    <div style="height:46px; text-align:center;">
                        @if ($step->signed_at !== null)
                            @if ($signatures[$step->id] ?? null)
                                <img src="{{ $signatures[$step->id] }}" alt="Tanda tangan {{ $step->name }}" style="max-height:46px; max-width:140px;">
                            @else
                                <div style="padding-top:10px; font-size:8.5px;">Disetujui secara digital</div>
                            @endif
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    @endforeach
</body>
</html>
