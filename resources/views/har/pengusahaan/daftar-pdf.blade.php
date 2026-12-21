{{-- Work Order / Service Request of a month as a list. Params: $title, $unitLabel, $columns (label => width), $rows (list of cells), $centered (column indexes). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
@include('har.pengusahaan.styles')
        .sheet tr { page-break-inside: avoid; }
    </style>
</head>
<body>
<div data-sheet="{{ $name }}">
    <table class="kop">
        <tr>
            <td style="width: 18%;">@if ($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power" style="height: 30px;">@endif</td>
            <td class="center bold" style="font-size: 11px;">PT. PLN NUSANTARA POWER<br>UNIT PEMBANGKITAN KENDARI</td>
            <td style="width: 18%; text-align: right;">@if ($logoK3)<img src="{{ $logoK3 }}" alt="K3" style="height: 30px;">@endif</td>
        </tr>
        <tr>
            <td colspan="3" class="center bold" style="font-size: 11px; padding: 6px;">{{ $title }}</td>
        </tr>
        <tr>
            <td colspan="3" class="bold" style="font-size: 9px;">{{ $unitLabel }}</td>
        </tr>
    </table>
    <table class="sheet">
        <thead>
            <tr>
                <th style="width: 3%;">NO</th>
                @foreach ($columns as $label => $width)
                    <th @if ($width) style="width: {{ $width }};" @endif>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    @foreach ($row as $index => $cell)
                        <td class="{{ in_array($index, $centered, true) ? 'center' : '' }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 1 }}" class="center" style="padding: 10px;">Belum ada data pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</body>
</html>
