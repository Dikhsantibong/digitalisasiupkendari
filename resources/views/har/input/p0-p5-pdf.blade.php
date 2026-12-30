<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Job Card Pemeliharaan P0 - P5 - {{ $machine->name }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8px; color: #000; margin: 0; }
        .kop { width: 100%; border-collapse: collapse; border-bottom: 1.5px solid #000; }
        .kop td { vertical-align: middle; padding: 2px 4px; }
        .kop .logo { width: 150px; }
        .kop .logo img { max-height: 46px; max-width: 145px; }
        .kop .logo.right { text-align: right; }
        .kop .title { text-align: center; font-weight: bold; font-size: 11px; line-height: 1.35; }
        .kop .title .sub { font-size: 10px; margin-top: 4px; display: block; }
        h1 { text-align: center; font-size: 12px; text-decoration: underline; margin: 6px 0 4px; }
        .prep { width: 100%; border-collapse: collapse; font-size: 9px; }
        .prep td { padding: 1px 4px; vertical-align: top; }
        .prep .label { width: 270px; }
        .prep .item { padding-right: 14px; white-space: nowrap; }
        .meta { width: 100%; border-collapse: collapse; font-size: 9px; font-weight: bold; margin-top: 4px; }
        .meta td { padding: 1px 4px; }
        .grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .grid th, .grid td { border: 0.6px solid #000; text-align: center; padding: 1px 0; height: 13px; }
        .grid th { font-weight: bold; }
        .grid .no { width: 16px; }
        .grid .uraian { width: 215px; text-align: left; padding-left: 3px; }
        .grid td.uraian { font-size: 7.5px; }
        .grid .red { background: #e00000; }
        .grid .planned { background: #fff7d6; }
        .grid .mark { font-size: 8.5px; font-weight: bold; }
        .grid .bad { color: #c00000; }
        .grid .time td { border-left: none; border-right: none; height: 16px; }
        .grid .time .label { text-align: center; font-weight: bold; }
        .legend { font-size: 7.5px; margin-top: 3px; }
        .signs { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 9px; }
        .signs td { width: 33.33%; text-align: center; vertical-align: top; padding: 0 6px; }
        .signs .caption { font-weight: bold; }
        .signs .name { font-weight: bold; text-decoration: underline; }
        .signs .position { font-weight: bold; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td class="logo">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
            <td class="title">
                JASA PENDUKUNG TEKNIS - 6 SITE UP KENDARI<br>
                {{ strtoupper($unit->name) }}
                <span class="sub">LAPORAN PROJECT</span>
            </td>
            <td class="logo right">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
        </tr>
    </table>

    <h1>JOB CARD PEMELIHARAAN</h1>

    <table class="prep">
        <tr>
            <td class="label">A.&nbsp; Siapkan Tenaga Pelaksana</td>
            <td>
                @forelse($pelaksana as $i => $nama)
                    <span class="item">{{ $i + 1 }}. {{ $nama }}</span>
                @empty
                    <span class="item">1. ....................</span>
                @endforelse
            </td>
        </tr>
        <tr>
            <td class="label">B.&nbsp; Siapkan Alat Proteksi Diri</td>
            <td style="font-style: italic;">
                <span class="item">1. Safety Helmet</span>
                <span class="item">2. Safety Shoes</span>
                <span class="item">3. Ear Plug</span>
                <span class="item">4. Safety Glove</span>
            </td>
        </tr>
        <tr>
            <td class="label">C.&nbsp; Persyaratan Pelaksanaan Pekerjaan</td>
            <td>
                <span class="item">1. Siapkan working permit</span>
                <span class="item">2. Siapkan peralatan kerja</span>
                <span class="item">3. Pakai APD yang telah ditentukan</span>
                <span class="item">4. Pastikan aman untuk bekerja</span>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td>{{ $monthLabel }}</td>
            <td style="text-align: right;">{{ strtoupper($machine->name) }}</td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th class="no" rowspan="2">NO</th>
                <th class="uraian" rowspan="2" style="text-align: center;">JENIS PEMERIKSAAN/BERSIHKAN</th>
                <th colspan="{{ count($days) }}">TANGGAL</th>
            </tr>
            <tr>
                @foreach($days as $d)
                    <th class="{{ $d['is_red'] ? 'red' : '' }}">{{ $d['day'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($items as $i => $item)
                <tr>
                    <td class="no">{{ $i + 1 }}</td>
                    <td class="uraian">{{ $item }}</td>
                    @foreach($days as $d)
                        @php($value = $inspections->get($d['day'])?->results[$item] ?? null)
                        <td class="{{ $d['is_red'] && $value === null ? 'red' : '' }} mark {{ $value === 'T' ? 'bad' : '' }}">
                            {{ $value === 'N' ? '√' : ($value === 'T' ? 'X' : '') }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="time">
                <td colspan="2" class="label">MULAI (WITA)</td>
                @foreach($days as $d)
                    <td>{{ $inspections->get($d['day'])?->mulai }}</td>
                @endforeach
            </tr>
            <tr class="time">
                <td colspan="2" class="label">SELESAI (WITA)</td>
                @foreach($days as $d)
                    <td>{{ $inspections->get($d['day'])?->selesai }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>
    <div class="legend">√ = Normal &nbsp;·&nbsp; X = Tidak Normal &nbsp;·&nbsp; kolom merah = Sabtu / Minggu / hari libur</div>

    @php($catatan = $inspections->filter(fn ($i) => filled($i->catatan)))
    @if($catatan->isNotEmpty())
        <div class="legend" style="margin-top: 4px;">
            <strong>Catatan:</strong>
            @foreach($catatan as $day => $inspection)
                <div>Tgl {{ $day }} ({{ $inspection->code }}): {{ $inspection->catatan }}</div>
            @endforeach
        </div>
    @endif

    <table class="signs">
        <tr>
            @foreach($signers as $signer)
                <td>
                    <div class="caption">{{ $signer['caption'] }}</div>
                    @if(!empty($signer['wf_role']))
                        @include('reports.partials.workflow-signature-slot', ['role' => $signer['wf_role'], 'mark' => $signer, 'height' => 58, 'qrSize' => 50])
                    @else
                        @include('reports.partials.signature-mark', ['signer' => $signer, 'height' => 58, 'qrSize' => 50])
                    @endif
                    <div class="name">{{ $signer['name'] !== '' ? strtoupper($signer['name']) : '( ........................ )' }}</div>
                    <div class="position">{{ $signer['position'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>
</body>
</html>
