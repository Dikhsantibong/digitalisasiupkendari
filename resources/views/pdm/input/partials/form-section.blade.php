@php
    /**
     * One section table of a generic PdM form: title & note, a two-level
     * header when columns carry a `group`, an optional unit row, the rows and
     * the TOTAL row of the section's `totals` columns.
     *
     * @var \App\Support\PdmForms\PdmForm $form
     * @var array<string, mixed> $section
     * @var array<string, mixed> $document
     */
    $columns = $section['columns'];
    $hasGroups = collect($columns)->contains(fn (array $c): bool => isset($c['group']));
    $hasUnits = collect($columns)->contains(fn (array $c): bool => isset($c['unit']));
    $rows = $document['rows'][$section['key']] ?? [];
    // Rows of the previous sections, when the form numbers 1..n across sections.
    $numberOffset = 0;
    if ($form->continuousNumbering()) {
        foreach ($form->sections() as $previous) {
            if ($previous['key'] === $section['key']) {
                break;
            }
            $numberOffset += count($document['rows'][$previous['key']] ?? []);
        }
    }
    $totals = $document['totals'][$section['key']] ?? [];
    $align = fn (array $c): string => match ($c['align'] ?? (in_array($c['type'] ?? 'text', ['number', 'date', 'time'], true) ? 'c' : 'l')) {
        'c' => 'c', 'r' => 'r', default => '',
    };
    $cellClass = function (array $c, ?string $v) use ($align): string {
        $base = $align($c);
        if (($c['type'] ?? '') === 'check') {
            if ($v === '1') {
                return trim($base.' '.match ($c['key'] ?? '') {
                    'tidak' => 'cell-check-no',
                    'na' => 'cell-check-na',
                    default => 'cell-check-ok',
                });
            }

            return trim($base.' cell-check-off');
        }
        if (($c['key'] ?? '') === 'status' && in_array($v, ['OK', 'NOK', 'N/A'], true)) {
            return trim($base.' '.match ($v) {
                'OK' => 'cell-status-ok',
                'NOK' => 'cell-status-no',
                default => 'cell-status-na',
            });
        }

        return $base;
    };
    $format = function (array $c, ?string $v): string {
        if (($c['type'] ?? '') === 'check') {
            return $v === '1' ? '✓' : '☐';
        }
        if ($v !== null && ($c['type'] ?? '') === 'date') {
            try {
                return \Illuminate\Support\Carbon::parse($v)->format('d/m/Y');
            } catch (\Throwable) {
                return $v;
            }
        }

        return (string) $v;
    };
    // Header cells: [label, colspan, rowspan] for the group row.
    $groupCells = [];
    foreach ($columns as $c) {
        $last = array_key_last($groupCells);
        if (isset($c['group']) && $last !== null && ($groupCells[$last]['group'] ?? null) === $c['group']) {
            $groupCells[$last]['span']++;
        } else {
            $groupCells[] = ['group' => $c['group'] ?? null, 'label' => $c['group'] ?? $c['label'], 'span' => 1, 'column' => $c];
        }
    }
    $headRows = 1 + ($hasGroups ? 1 : 0) + ($hasUnits ? 1 : 0);
    // Compute normalized percentage widths so DomPDF always fits every column inside the page.
    $defaultWeight = $form->orientation() === 'portrait' ? 110.0 : 135.0;
    $weights = [22.0];
    foreach ($columns as $c) {
        if (isset($c['width'])) {
            $weights[] = max(16.0, (float) $c['width']);
        } else {
            $type = $c['type'] ?? 'text';
            $weights[] = match ($type) {
                'check' => 34.0,
                'date', 'time' => 62.0,
                'number' => 52.0,
                'image' => 90.0,
                default => isset($c['group'])
                    ? max(38.0, min(68.0, strlen((string) ($c['label'] ?? '')) * 5.2))
                    : $defaultWeight,
            };
        }
    }
    $totalWeight = array_sum($weights) ?: 1.0;
    $colWidths = [];
    $accWidth = 0.0;
    $lastIdx = count($weights) - 1;
    foreach ($weights as $idx => $w) {
        $pct = $idx === $lastIdx ? round(100 - $accWidth, 2) : round(($w / $totalWeight) * 100, 2);
        $colWidths[] = $pct;
        $accWidth += $pct;
    }
    $isCompactGrid = count($columns) >= 15;
    $colIndexByKey = [];
    foreach ($columns as $i => $c) {
        $colIndexByKey[$c['key']] = $i + 1;
    }
@endphp
<div class="form-title">{{ $section['title'] }}</div>
@if(! empty($section['note']))
    <div class="form-note">{{ $section['note'] }}</div>
@endif
<table class="grid grid-fixed{{ $isCompactGrid ? ' grid-compact' : '' }} th-{{ $form->headerColor() }}">
    <thead>
        <tr class="group-head">
            <th rowspan="{{ $headRows }}" style="width: {{ $colWidths[0] }}%;">No</th>
            @foreach($groupCells as $cell)
                @if($cell['group'] !== null)
                    <th colspan="{{ $cell['span'] }}">{{ $cell['label'] }}</th>
                @else
                    <th rowspan="{{ $headRows - ($hasUnits && isset($cell['column']['unit']) ? 1 : 0) }}" style="width: {{ $colWidths[$colIndexByKey[$cell['column']['key']]] }}%;">{{ $cell['label'] }}</th>
                @endif
            @endforeach
        </tr>
        @if($hasGroups)
            <tr>
                @foreach($columns as $c)
                    @if(isset($c['group']))
                        <th style="width: {{ $colWidths[$colIndexByKey[$c['key']]] }}%;">{{ $c['label'] }}</th>
                    @endif
                @endforeach
            </tr>
        @endif
        @if($hasUnits)
            <tr>
                @foreach($columns as $c)
                    @if(isset($c['unit']))
                        <th style="font-weight: normal;">{{ $c['unit'] }}</th>
                    @elseif(isset($c['group']))
                        <th></th>
                    @endif
                @endforeach
            </tr>
        @endif
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td class="c">{{ $numberOffset + $loop->iteration }}</td>
                @foreach($columns as $c)
                    @if(($c['type'] ?? '') === 'image')
                        @php
                            $cellPhoto = $document['row_images'][$section['key']][$loop->parent->index][$c['key']]['url'] ?? null;
                            $rawCell = (string) ($row[$c['key']] ?? '');
                        @endphp
                        <td class="c">
                            @if($cellPhoto)
                                <img src="{{ $cellPhoto }}" alt="{{ $c['label'] }}" class="cell-photo">
                            @elseif($rawCell !== '' && ! str_starts_with($rawCell, 'blob:') && ! str_starts_with($rawCell, 'pdm/'))
                                {{ $rawCell }}
                            @endif
                        </td>
                    @else
                        <td class="{{ $cellClass($c, $row[$c['key']] ?? null) }}">{{ $format($c, $row[$c['key']] ?? null) }}</td>
                    @endif
                @endforeach
            </tr>
        @empty
            <tr>
                <td class="c">{{ $numberOffset + 1 }}</td>
                @foreach($columns as $c)
                    <td></td>
                @endforeach
            </tr>
        @endforelse
        @if(! empty($section['totals']))
            <tr class="total">
                <td colspan="2" class="c">TOTAL</td>
                @foreach(array_slice($columns, 1) as $c)
                    <td class="c">{{ $totals[$c['key']] ?? '' }}</td>
                @endforeach
            </tr>
        @endif
    </tbody>
</table>
