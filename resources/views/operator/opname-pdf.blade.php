{{--
    Opname BBM, Pelumas and kWh of one unit and tanggal, as the page shows them:
    a table per section, the kWh summary, the catatan.
    Params: $unit, $judul, $tanggal_label, $sections, $values, $summary (kWh
    only), $catatan, $saved (OperatorOpname|null).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} - {{ $unit->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm 14mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-weight: bold; font-size: 12px; line-height: 1.4; margin: 2px 0 8px; }
        .bagian { font-weight: bold; font-size: 10px; margin: 8px 0 3px; }
        .sheet th, .sheet td { border: 0.5px solid #000; padding: 3px 4px; }
        .sheet th { font-size: 8.5px; text-align: center; background: #eef3f7; }
        .sheet td { text-align: right; }
        .sheet td.l { text-align: left; }
        .sheet td.c { text-align: center; }
        .sheet td.hit { font-weight: bold; background: #e2f0d9; }
        .sheet tr.tot td { font-weight: bold; border-top: 1.1px solid #000; background: #fff2cc; }
        .catatan { margin-top: 8px; }
    </style>
</head>
<body data-sheet="{{ $judul }}">
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    @php
        $number = fn (?float $value, int $decimals = 3): string => $value === null ? '' : (str_contains($text = number_format($value, $decimals, ',', '.'), ',') ? rtrim(rtrim($text, '0'), ',') : $text);
        $figure = function (array $section, array $item, array $field) use ($values): ?float {
            $row = $values[$section['key']][$item['key']] ?? [];

            if (empty($field['computed'])) {
                return $row[$field['key']] ?? null;
            }

            return isset($row['awal'], $row['akhir']) ? $row['akhir'] - $row['awal'] : null;
        };
    @endphp
    <div class="title">{{ strtoupper($judul) }}<br>{{ $tanggal_label }}</div>

    @foreach ($sections as $section)
        @php
            $grouped = collect($section['groups'])->contains(fn (array $group): bool => $group['label'] !== '');
            $columns = collect($section['groups'])->flatMap(fn (array $group): array => array_map(fn (array $field): array => ['group' => $group['key'], 'field' => $field], $group['fields']));
            $width = round(64 / max(1, $columns->count()), 2);
        @endphp
        <div class="bagian">{{ $section['title'] }}</div>
        <table class="sheet">
            <thead>
                <tr>
                    <th @if ($grouped) rowspan="2" @endif style="width: 5%;">NO</th>
                    <th @if ($grouped) rowspan="2" @endif style="width: 31%;">{{ strtoupper($section['name_label']) }}</th>
                    @if ($grouped)
                        @foreach ($section['groups'] as $group)
                            <th colspan="{{ count($group['fields']) }}">{{ strtoupper($group['label']) }}</th>
                        @endforeach
                    @else
                        @foreach ($columns as $column)
                            <th style="width: {{ $width }}%;">{{ strtoupper($column['field']['label']) }}</th>
                        @endforeach
                    @endif
                </tr>
                @if ($grouped)
                    <tr>
                        @foreach ($columns as $column)
                            <th style="width: {{ $width }}%;">{{ strtoupper($column['field']['label']) }}</th>
                        @endforeach
                    </tr>
                @endif
            </thead>
            <tbody>
                @forelse ($section['items'] as $index => $item)
                    <tr>
                        <td class="c">{{ $index + 1 }}</td>
                        <td class="l">{{ $item['name'] }}@if ($item['note']) ({{ $item['note'] }})@endif</td>
                        @foreach ($columns as $column)
                            <td class="{{ ! empty($column['field']['computed']) ? 'hit' : '' }}">{{ $column['group'] === $item['group'] ? $number($figure($section, $item, $column['field'])) : '' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td class="c" colspan="{{ $columns->count() + 2 }}">Belum ada di master unit ini.</td>
                    </tr>
                @endforelse
                @if ($section['totals'] !== [] && $section['items'] !== [])
                    <tr class="tot">
                        <td class="c" colspan="2">TOTAL</td>
                        @foreach ($columns as $column)
                            @php
                                $rows = collect($section['items'])->where('group', $column['group']);
                            @endphp
                            <td>{{ $rows->isNotEmpty() && in_array($column['field']['key'], $section['totals'], true) ? $number((float) $rows->sum(fn (array $item): float => $figure($section, $item, $column['field']) ?? 0)) : '' }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    @if ($summary !== null)
        <div class="bagian">Ringkasan kWh</div>
        <table class="sheet">
            <tbody>
                @foreach ([
                    ['Total kWh Produksi', $number($summary['produksi'])],
                    ['Total kWh PS', $number($summary['ps'])],
                    ['Susut Trafo', $number($summary['susut_trafo'])],
                    ['kWh PSST (PS + Susut Trafo)', $number($summary['psst'])],
                    ['kWh Netto (Produksi − PSST)', $number($summary['netto'])],
                    ['Pemakaian BBM (Opname BBM), liter', $number($summary['bbm'])],
                    ['SFC Bruto (kWh Produksi ÷ BBM), kWh/L', $number($summary['sfc_bruto'])],
                    ['SFC Netto (kWh Netto ÷ BBM), kWh/L', $number($summary['sfc_netto'])],
                ] as [$label, $value])
                    <tr>
                        <td class="l" style="width: 70%;">{{ $label }}</td>
                        <td>{{ $value !== '' ? $value : '–' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($catatan !== '')
        <div class="catatan"><b>Catatan:</b> {!! nl2br(e($catatan)) !!}</div>
    @endif
    <div class="catatan">
        @if ($saved)
            Diisi oleh {{ $saved->inputUser?->name ?? '–' }}, {{ $saved->updated_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
        @else
            Belum disimpan untuk tanggal ini.
        @endif
    </div>
</body>
</html>
