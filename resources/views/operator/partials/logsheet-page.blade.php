<table class="head">
    <tr>
        <td style="width: 20%;">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
        <td>
            <div class="title">{{ $unitSheet['title'] ?? 'LOGSHEET OPERATOR '.strtoupper($unit->name) }}</div>
            @if(!empty($sheetInfo))
                <div class="sub" style="font-weight: bold;">{{ strtoupper($sheetInfo['name']) }}@if(!empty($sheetInfo['interval'])) — {{ strtoupper($sheetInfo['interval']) }}@endif</div>
            @endif
            @if(!empty($unitSheet))
                <div class="sub">{{ $hariTanggal }}@if(!empty($unitSheet['document'])) · {{ $unitSheet['document'] }}@endif</div>
            @else
            <div class="sub">{{ strtoupper($engine->name) }} — {{ $hariTanggal }}@if(!empty($groupedHead) && !empty($templateName)) · Form {{ $templateName }}@endif</div>
            @endif
        </td>
        <td style="width: 20%; text-align: right;">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
    </tr>
</table>
<table class="info" style="margin: 4px 0;">
    <tr>
        <td style="width: 26%;"><b>Mesin:</b> {{ empty($unitSheet) ? $engine->name : 'Semua mesin' }}</td>
        <td style="width: 18%;"><b>Regu / Shift:</b> {{ $shift ?? '-' }}</td>
        <td style="width: 30%;">@if(empty($unitSheet))<b>Status Mesin:</b> {{ $machineStatus ?? 'OPS' }}{{ !empty($machineStatusLabel) ? ' - '.$machineStatusLabel : '' }}{{ !empty($machineStatusNote) ? ' ('.$machineStatusNote.')' : '' }}@endif</td>
        <td style="text-align: right;">@if(!empty($operatorName))<b>Operator:</b> {{ $operatorName }} · @endif<b>Status:</b> {{ $status }}</td>
    </tr>
</table>

<table class="grid">
    <thead>
        @if(!empty($groupedHead) && count($headerRows ?? []) > 1)
            {{-- Multi-level head of the machine's logsheet template (group → name → sub). --}}
            @foreach($headerRows as $level => $cells)
                <tr>
                    @if($level === 0)<th rowspan="{{ count($headerRows) + 1 }}" style="width: 30px;">JAM</th>@endif
                    @foreach($cells as $cell)
                        <th colspan="{{ $cell['colspan'] }}" rowspan="{{ $cell['rowspan'] }}">{{ $cell['label'] }}</th>
                    @endforeach
                </tr>
            @endforeach
        @else
        <tr>
            <th rowspan="2" style="width: 30px;">JAM</th>
            @foreach($parameters as $parameter)
                <th>{{ $parameter->label() }}</th>
            @endforeach
        </tr>
        @endif
        <tr>
            @foreach($parameters as $parameter)
                <th class="uom">{{ $parameter->unit_of_measure ?: '-' }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach($referenceRows ?? [] as $reference)
            <tr class="ref">
                <td class="jam">{{ $reference['label'] }}</td>
                @foreach(\App\Services\Operator\LogsheetLayout::referenceCells($parameters, $reference['field']) as $cell)
                    <td @if($cell['colspan'] > 1) colspan="{{ $cell['colspan'] }}" @endif>{{ $cell['value'] }}</td>
                @endforeach
            </tr>
        @endforeach
        @foreach($rows as $row)
            <tr class="{{ in_array($row['time_slot'], ['18:00', '19:00', '20:00', '21:00'], true) ? 'peak' : '' }}">
                <td class="jam">{{ $row['time_slot'] }}</td>
                @foreach($parameters as $parameter)
                    <td>{{ $row['values']['p_'.$parameter->id] ?? '' }}</td>
                @endforeach
            </tr>
        @endforeach
        @foreach($summaryRows ?? [] as $summary)
            <tr class="ref">
                <td class="jam">{{ $summary['label'] }}</td>
                @foreach($parameters as $parameter)
                    <td><b>{{ $summary['values']['p_'.$parameter->id] ?? '' }}</b></td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>

<table class="stats" style="margin-top: 5px; width: auto;">
    <tr>
        @foreach($stats as $stat)
            <td><b>{{ $stat['label'] }}:</b> {{ $stat['value'] }} {{ $stat['unit'] ?? '' }}</td>
        @endforeach
    </tr>
</table>

@if(!empty($signers))
    {{-- Signature block (Left → Center → Right): Manager UL (always visible) · TL Operasi · Koordinator Operasi. --}}
    <table class="sig-block">
        <tr>
            @foreach($signers as $signer)
                <td>
                    <div class="sig-caption">{{ $signer['caption'] }}</div>
                    <div class="sig-position">{{ $signer['position'] }}</div>
                    @include('reports.partials.signature-mark', ['signer' => $signer, 'height' => 48, 'qrSize' => 44])
                    <div class="sig-name">{{ !empty($signer['name']) ? strtoupper($signer['name']) : '(...................................)' }}</div>
                </td>
            @endforeach
        </tr>
    </table>
@endif
