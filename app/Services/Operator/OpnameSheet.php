<?php

namespace App\Services\Operator;

use App\Enums\KwhMeterKategori;
use App\Enums\OpnameJenis;
use App\Enums\TankJenis;
use App\Models\FuelTank;
use App\Models\KwhMeter;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperatorOpname;
use App\Models\Unit;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The daily Opname BBM, Opname Pelumas and Opname kWh of a unit (modul
 * Operator): which rows each sheet has (from the unit's own master — tank,
 * pelumas and kWh names differ per unit), the values with the stand awal
 * carried from the previous opname, and the computed figures. Only typed
 * values are stored; subtotals and the kWh summary are always computed here.
 *
 * A section has column groups and rows; a row fills the fields of its group:
 *  - Opname BBM: Opname Fisik (storage & setlink tanks: cm, liter) and Opname
 *    Administrasi (service tanks: cm, liter; flowmeter BBM per mesin: stand
 *    awal, stand akhir, pemakaian);
 *  - Opname Pelumas: per jenis pelumas stand awal, stand akhir, sub total;
 *  - Opname kWh: kWh produksi, kWh PS and susut trafo, each stand awal, stand
 *    akhir, sub total (kWh Meter master; produksi & PS fall back to the mesin).
 *
 * @phpstan-type Field array{key: string, label: string, computed?: bool}
 * @phpstan-type Section array{key: string, title: string, name_label: string, totals: list<string>, groups: list<array{key: string, label: string, fields: list<Field>}>, items: list<array{key: string, name: string, group: string, note: string|null}>}
 */
class OpnameSheet
{
    /** @var list<Field> */
    private const LEVEL = [['key' => 'cm', 'label' => 'cm'], ['key' => 'liter', 'label' => 'Liter']];

    /**
     * @return list<Field>
     */
    private static function stand(string $subtotal = 'Sub Total'): array
    {
        return [
            ['key' => 'awal', 'label' => 'Stand Awal'],
            ['key' => 'akhir', 'label' => 'Stand Akhir'],
            ['key' => 'subtotal', 'label' => $subtotal, 'computed' => true],
        ];
    }

    /**
     * @return list<Section>
     */
    public function sections(Unit $unit, OpnameJenis $jenis): array
    {
        return match ($jenis) {
            OpnameJenis::Bbm => $this->bbmSections($unit),
            OpnameJenis::Pelumas => [[
                'key' => 'pelumas',
                'title' => 'Opname Pelumas',
                'name_label' => 'Nama Pelumas',
                // Drum, liter and kg do not add up.
                'totals' => [],
                'groups' => [['key' => 'stand', 'label' => '', 'fields' => self::stand()]],
                'items' => LubricantType::query()->where('unit_id', $unit->id)->where('is_active', true)
                    ->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn (LubricantType $type): array => ['key' => "l{$type->id}", 'name' => $type->name, 'group' => 'stand', 'note' => $type->unit_of_measure?->label()])
                    ->values()->all(),
            ]],
            OpnameJenis::Kwh => array_values(array_filter(array_map(fn (KwhMeterKategori $kategori): array => [
                'key' => $kategori->value,
                'title' => $kategori->label(),
                'name_label' => $kategori === KwhMeterKategori::SusutTrafo ? 'Nama' : 'Nama kWh',
                'totals' => ['subtotal'],
                'groups' => [['key' => 'stand', 'label' => '', 'fields' => self::stand()]],
                'items' => $this->kwhItems($unit, $kategori),
                // kWh Netto meters only where the unit has them: the other units' sheet is unchanged.
            ], KwhMeterKategori::cases()), fn (array $section): bool => $section['key'] !== KwhMeterKategori::Netto->value || $section['items'] !== [])),
        };
    }

    /**
     * The values of one sheet: what was saved, and for an empty stand awal the
     * stand akhir of the same row in the unit's previous opname.
     *
     * @param  list<Section>  $sections
     * @return array<string, array<string, array<string, float>>>
     */
    public function values(Unit $unit, string $tanggal, OpnameJenis $jenis, array $sections): array
    {
        $saved = $this->record($unit, $tanggal, $jenis)?->data ?? [];
        $previous = OperatorOpname::query()
            ->where('unit_id', $unit->id)->where('jenis', $jenis)->whereDate('tanggal', '<', $tanggal)
            ->orderByDesc('tanggal')->first()?->data ?? [];

        return $this->carry($sections, $saved, $previous);
    }

    /**
     * The saved values, an empty stand awal filled with the previous stand akhir.
     *
     * @param  list<Section>  $sections
     * @param  array<string, array<string, array<string, float>>>  $saved
     * @param  array<string, array<string, array<string, float>>>  $previous
     * @return array<string, array<string, array<string, float>>>
     */
    private function carry(array $sections, array $saved, array $previous): array
    {
        $values = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                $row = (array) ($saved[$section['key']][$item['key']] ?? []);
                $carried = $previous[$section['key']][$item['key']]['akhir'] ?? null;
                if (! isset($row['awal']) && is_numeric($carried) && $this->hasField($section, $item['group'], 'awal')) {
                    $row['awal'] = (float) $carried;
                }
                if ($row !== []) {
                    $values[$section['key']][$item['key']] = array_map(fn ($value): float => (float) $value, $row);
                }
            }
        }

        return $values;
    }

    /**
     * Only the typed fields of the sheet's rows, as numbers; empty rows dropped.
     *
     * @param  list<Section>  $sections
     * @param  array<mixed>  $input
     * @return array<string, array<string, array<string, float>>>
     */
    public function clean(array $sections, array $input): array
    {
        $data = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                foreach ($this->fieldsOf($section, $item['group']) as $field) {
                    $value = $input[$section['key']][$item['key']][$field['key']] ?? null;
                    if (empty($field['computed']) && is_numeric($value)) {
                        $data[$section['key']][$item['key']][$field['key']] = (float) $value;
                    }
                }
            }
        }

        return $data;
    }

    /**
     * kWh netto = kWh produksi − kWh PSST, kWh PSST = kWh PS + susut trafo,
     * SFC bruto = kWh produksi ÷ pemakaian BBM, SFC netto = kWh netto ÷
     * pemakaian BBM (the flowmeter pemakaian of the same day's Opname BBM).
     *
     * @param  array<string, array<string, array<string, float>>>  $values
     * @return array{produksi: float, ps: float, susut_trafo: float, psst: float, netto: float, bbm: float|null, sfc_bruto: float|null, sfc_netto: float|null}
     */
    public function kwhSummary(Unit $unit, string $tanggal, array $values): array
    {
        return $this->summarise($values, $this->bbmPemakaian($unit, $tanggal));
    }

    /**
     * @param  array<string, array<string, array<string, float>>>  $values
     * @return array{produksi: float, ps: float, susut_trafo: float, psst: float, netto: float, bbm: float|null, sfc_bruto: float|null, sfc_netto: float|null}
     */
    private function summarise(array $values, ?float $bbm): array
    {
        $produksi = $this->subtotalOf($values['produksi'] ?? []);
        $ps = $this->subtotalOf($values['ps'] ?? []);
        $susut = $this->subtotalOf($values['susut_trafo'] ?? []);
        $psst = $ps + $susut;
        $netto = $produksi - $psst;

        return [
            'produksi' => $produksi,
            'ps' => $ps,
            'susut_trafo' => $susut,
            'psst' => $psst,
            'netto' => $netto,
            'bbm' => $bbm,
            'sfc_bruto' => $bbm !== null && $bbm > 0 ? $produksi / $bbm : null,
            'sfc_netto' => $bbm !== null && $bbm > 0 ? $netto / $bbm : null,
        ];
    }

    /**
     * The day's BBM pemakaian: the flowmeter rows of its Opname BBM; null
     * when that opname has none.
     */
    public function bbmPemakaian(Unit $unit, string $tanggal): ?float
    {
        return $this->flowmeterOf($this->record($unit, $tanggal, OpnameJenis::Bbm));
    }

    /**
     * HOP (Hari Operasi Pembangkit) on a date: the BBM in every tank at the
     * last Opname BBM ÷ the average pemakaian per day (flowmeter), both of the
     * week up to that date. Null without an opname that week, or without any
     * pemakaian.
     */
    public function hariOperasi(Unit $unit, string $tanggal): ?float
    {
        [$tanks, $usage] = $this->fuelWeek($unit, $tanggal);

        return $tanks === null || $usage === null ? null : round($tanks->sum('liter') / $usage, 1);
    }

    /**
     * {@see hariOperasi()} per jenis BBM of the unit's tanks (user, 2026-12-29).
     * The flowmeter is per mesin, not per jenis: as in Stand Flow Meter it counts
     * for the jenis that is not MFO, and with two of those nobody knows whose it
     * is. A jenis whose pemakaian is not measured has no HOP; with several jenis
     * the last line is the HOP of all of them together.
     *
     * @return list<array{name: string, hop: float|null}>
     */
    public function hariOperasiPerJenis(Unit $unit, string $tanggal): array
    {
        [$tanks, $usage] = $this->fuelWeek($unit, $tanggal);
        $jenisOf = collect($this->bbmSections($unit))
            ->flatMap(fn (array $section): array => $section['items'])
            ->reject(fn (array $item): bool => $item['group'] === 'flowmeter')
            ->mapWithKeys(fn (array $item): array => [$item['key'] => $item['note'] ?? 'BBM']);
        $days = fn (?Collection $own): ?float => $own === null || $own->isEmpty() || $usage === null ? null : round($own->sum('liter') / $usage, 1);
        $jenis = $jenisOf->unique()->values();

        if ($jenis->count() < 2) {
            return [['name' => $jenis->first() ?? 'BBM', 'hop' => $days($tanks)]];
        }

        $measured = $jenis->reject(fn (string $name): bool => str_contains(strtoupper($name), 'MFO'))->values();
        $lines = $jenis->map(fn (string $name): array => [
            'name' => $name,
            'hop' => $measured->all() === [$name] ? $days($tanks?->filter(fn (array $tank): bool => $jenisOf->get($tank['key']) === $name)) : null,
        ]);

        return [...$lines->all(), ['name' => 'Semua BBM', 'hop' => $days($tanks)]];
    }

    /**
     * The week up to a date: the liters of every tank at the last Opname BBM that
     * has any, and the average pemakaian per day.
     *
     * @return array{0: Collection<int, array{key: string, liter: float}>|null, 1: float|null}
     */
    private function fuelWeek(Unit $unit, string $tanggal): array
    {
        $week = OperatorOpname::query()
            ->where('unit_id', $unit->id)->where('jenis', OpnameJenis::Bbm)
            ->whereDate('tanggal', '<=', $tanggal)
            ->whereDate('tanggal', '>', Carbon::parse($tanggal)->subWeek()->toDateString())
            ->orderByDesc('tanggal')->get();

        $tanks = $week
            ->map(fn (OperatorOpname $record): Collection => collect($record->data)
                ->flatMap(fn (array $rows): array => array_map(fn (string $key, array $row): array => ['key' => $key, 'liter' => $row['liter'] ?? null], array_keys($rows), $rows))
                ->filter(fn (array $tank): bool => is_numeric($tank['liter']))
                ->map(fn (array $tank): array => [...$tank, 'liter' => (float) $tank['liter']])
                ->values())
            ->first(fn (Collection $tanks): bool => $tanks->isNotEmpty());

        return [$tanks, $week->map(fn (OperatorOpname $record): ?float => $this->flowmeterOf($record))->filter(fn (?float $liter): bool => $liter !== null && $liter > 0)->avg()];
    }

    /**
     * What is left of each active jenis pelumas (user, 2026-12-29): the last stand
     * akhir of the week up to a date, in the satuan of the jenis. Null without one,
     * and for a stand that in this and the two months before only rose: that is a
     * counter, not a stock (see {@see pelumasUsage()}).
     *
     * @return list<array{name: string, unit: string|null, stock: float|null}>
     */
    public function sisaPelumas(Unit $unit, string $tanggal): array
    {
        $week = Carbon::parse($tanggal)->subWeek()->toDateString();
        $records = OperatorOpname::query()
            ->where('unit_id', $unit->id)->where('jenis', OpnameJenis::Pelumas)
            ->whereDate('tanggal', '<=', $tanggal)
            ->whereDate('tanggal', '>=', Carbon::parse($tanggal)->startOfMonth()->subMonthsNoOverflow(2)->toDateString())
            ->orderBy('tanggal')->get();

        return LubricantType::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->map(function (LubricantType $type) use ($records, $week): array {
                [$before, $stock, $rose, $fell] = [null, null, false, false];
                foreach ($records as $record) {
                    $row = $record->data['pelumas']["l{$type->id}"] ?? [];
                    if (! is_numeric($row['akhir'] ?? null)) {
                        continue;
                    }
                    $akhir = (float) $row['akhir'];
                    $awal = is_numeric($row['awal'] ?? null) ? (float) $row['awal'] : ($before ?? $akhir);
                    $rose = $rose || $akhir > $awal;
                    $fell = $fell || $akhir < $awal;
                    $before = $akhir;
                    $stock = $record->tanggal->toDateString() > $week ? $akhir : null;
                }

                return ['name' => $type->name, 'unit' => $type->unit_of_measure?->value, 'stock' => $rose && ! $fell ? null : $stock];
            })
            ->values()->all();
    }

    private function flowmeterOf(?OperatorOpname $bbm): ?float
    {
        $flowmeter = $bbm?->data['administrasi'] ?? [];
        $rows = array_filter($flowmeter, fn (array $row): bool => isset($row['awal'], $row['akhir']));

        return $rows === [] ? null : $this->subtotalOf($rows);
    }

    public function record(Unit $unit, string $tanggal, OpnameJenis $jenis): ?OperatorOpname
    {
        return OperatorOpname::query()
            ->where('unit_id', $unit->id)->where('jenis', $jenis)->whereDate('tanggal', $tanggal)
            ->first();
    }

    /**
     * The month's sheets for the desktop list (user, 2026-12-23), newest day
     * first: how many rows each day has filled and its main figures, computed
     * as the day's own sheet computes them. Days after today only when filled.
     *
     * @param  string  $bulan  Y-m
     * @return array{columns: list<array{key: string, label: string, unit: string|null, digits: int, total: bool}>, rows: list<array{tanggal: string, label: string, status: string, filled: int, items: int, figures: array<string, float|null>, catatan: string|null, by: string|null, at: string|null}>}
     */
    public function month(Unit $unit, OpnameJenis $jenis, string $bulan): array
    {
        $sections = $this->sections($unit, $jenis);
        $start = Carbon::parse($bulan.'-01');
        $end = $start->copy()->endOfMonth();
        $recordsOf = fn (OpnameJenis $type): Collection => OperatorOpname::query()->with('inputUser:id,name')
            ->where('unit_id', $unit->id)->where('jenis', $type)
            ->whereDate('tanggal', '>=', $start->toDateString())->whereDate('tanggal', '<=', $end->toDateString())
            ->get()->keyBy(fn (OperatorOpname $record): string => $record->tanggal->toDateString());
        $records = $recordsOf($jenis);
        $fuel = $jenis === OpnameJenis::Kwh ? $recordsOf(OpnameJenis::Bbm) : collect();
        $previous = OperatorOpname::query()
            ->where('unit_id', $unit->id)->where('jenis', $jenis)->whereDate('tanggal', '<', $start->toDateString())
            ->orderByDesc('tanggal')->first()?->data ?? [];
        $columns = $this->listColumns($sections, $jenis);
        $items = array_sum(array_map(fn (array $section): int => count($section['items']), $sections));

        $rows = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $tanggal = $day->toDateString();
            /** @var OperatorOpname|null $record */
            $record = $records->get($tanggal);
            if ($record === null && $tanggal > self::today()) {
                continue;
            }

            $values = $record === null ? [] : $this->carry($sections, $record->data ?? [], $previous);
            $previous = $record->data ?? $previous;
            $filled = collect($sections)->sum(fn (array $section): int => collect($section['items'])
                ->filter(fn (array $item): bool => array_intersect_key($values[$section['key']][$item['key']] ?? [], ['akhir' => 1, 'liter' => 1, 'cm' => 1]) !== [])
                ->count());
            $figures = $record === null ? [] : $this->listFigures($sections, $jenis, $values, $this->flowmeterOf($fuel->get($tanggal)));

            $rows[] = [
                'tanggal' => $tanggal,
                'label' => Indonesian::dayName($day).', '.$day->format('d/m/Y'),
                'status' => match (true) {
                    $record === null => 'kosong',
                    $filled < $items => 'sebagian',
                    default => 'lengkap',
                },
                'filled' => $filled,
                'items' => $items,
                'figures' => collect($columns)->mapWithKeys(fn (array $column): array => [$column['key'] => $figures[$column['key']] ?? null])->all(),
                'catatan' => $record?->catatan,
                'by' => $record?->inputUser?->name,
                'at' => $record?->updated_at?->timezone('Asia/Makassar')->format('d/m/Y H:i'),
            ];
        }

        return ['columns' => $columns, 'rows' => array_reverse($rows)];
    }

    /**
     * The month's pemakaian per jenis pelumas and day from Opname Pelumas, for
     * the Laporan Operasi (user, 2026-12-28): the day's sub total. A stand that
     * went down at least once in this or the two months before is the stock, so
     * its falls are the pemakaian and its rises are a penerimaan (left out); a
     * stand that only rises is a counter, whose rise is the pemakaian.
     *
     * @return array<int, array<int, float>> lubricant id → day → amount, in the satuan of the jenis pelumas
     */
    public function pelumasUsage(Unit $unit, int $month, int $year): array
    {
        $usage = [];
        foreach ($this->pelumasStands($unit, $month, $year) as $id => $stand) {
            foreach ($stand['days'] as $day => $subtotal) {
                $amount = $stand['is_stock'] ? -$subtotal : $subtotal;
                if ($amount > 0) {
                    $usage[$id][$day] = $amount;
                }
            }
        }

        return $usage;
    }

    /**
     * The saldo awal (stand awal of the month's first opname) and penerimaan
     * (the rises) of each jenis pelumas whose stand is the stock — a counter
     * says nothing about the stock and is left out.
     *
     * @return array<int, array{awal: float, penerimaan: array<int, float>}> by lubricant id, in the satuan of the jenis pelumas
     */
    public function pelumasStock(Unit $unit, int $month, int $year): array
    {
        $stock = [];
        foreach ($this->pelumasStands($unit, $month, $year) as $id => $stand) {
            if ($stand['is_stock'] && $stand['awal'] !== null) {
                $stock[$id] = ['awal' => $stand['awal'], 'penerimaan' => array_filter($stand['days'], fn (float $subtotal): bool => $subtotal > 0)];
            }
        }

        return $stock;
    }

    /**
     * Per jenis pelumas the sub total of each opname day of the month, the
     * month's first stand awal and whether the stand is the stock (it went down
     * at least once in this or the two months before).
     *
     * @return array<int, array{is_stock: bool, awal: float|null, days: array<int, float>}> by lubricant id
     */
    private function pelumasStands(Unit $unit, int $month, int $year): array
    {
        $sections = $this->sections($unit, OpnameJenis::Pelumas);
        $start = Carbon::create($year, $month, 1);
        $bulan = $start->format('Y-m');
        $records = OperatorOpname::query()
            ->where('unit_id', $unit->id)->where('jenis', OpnameJenis::Pelumas)
            ->whereDate('tanggal', '>=', $start->copy()->subMonthsNoOverflow(2)->toDateString())
            ->whereDate('tanggal', '<=', $start->copy()->endOfMonth()->toDateString())
            ->orderBy('tanggal')->get();

        $subtotals = [];
        $awal = [];
        // In a report per UL the units each have their own opname; a stand is only carried within its unit.
        foreach ($records->groupBy('unit_id') as $sheets) {
            $previous = [];
            foreach ($sheets as $sheet) {
                $tanggal = $sheet->tanggal->toDateString();
                $values = $this->carry($sections, $sheet->data ?? [], $previous);
                foreach ($this->listFigures($sections, OpnameJenis::Pelumas, $values, null) as $key => $subtotal) {
                    $subtotals[$key][$tanggal] = round((float) $subtotal, 2);
                    if (str_starts_with($tanggal, $bulan)) {
                        $awal[$key] ??= round((float) $values['pelumas'][$key]['awal'], 2);
                    }
                }
                $previous = $sheet->data ?? [];
            }
        }

        $stands = [];
        foreach ($subtotals as $key => $days) {
            $inMonth = [];
            foreach ($days as $tanggal => $subtotal) {
                if (str_starts_with($tanggal, $bulan)) {
                    $inMonth[(int) substr($tanggal, 8)] = $subtotal;
                }
            }
            $stands[(int) substr($key, 1)] = ['is_stock' => min($days) < 0, 'awal' => $awal[$key] ?? null, 'days' => $inMonth];
        }

        return $stands;
    }

    /**
     * @param  list<Section>  $sections
     * @return list<array{key: string, label: string, unit: string|null, digits: int, total: bool}>
     */
    private function listColumns(array $sections, OpnameJenis $jenis): array
    {
        $column = fn (string $key, string $label, ?string $unit = null, int $digits = 2, bool $total = true): array => compact('key', 'label', 'unit', 'digits', 'total');
        $items = collect($sections)->flatMap(fn (array $section): array => $section['items']);

        return match ($jenis) {
            OpnameJenis::Bbm => $items->pluck('group')->unique()->values()->map(fn (string $group): array => $group === 'flowmeter'
                ? $column($group, 'Pemakaian BBM', 'L')
                : $column($group, TankJenis::from($group)->label(), 'L', total: false))->all(),
            OpnameJenis::Pelumas => $items->map(fn (array $item): array => $column($item['key'], $item['name'], $item['note']))->values()->all(),
            OpnameJenis::Kwh => [
                $column('produksi', 'kWh Produksi'),
                $column('ps', 'kWh PS'),
                $column('susut_trafo', 'Susut Trafo'),
                $column('netto', 'kWh Netto'),
                $column('bbm', 'Pemakaian BBM', 'L'),
                $column('sfc_bruto', 'SFC Bruto', 'kWh/L', 3, false),
                $column('sfc_netto', 'SFC Netto', 'kWh/L', 3, false),
            ],
        };
    }

    /**
     * The figures of {@see listColumns()} of one filled day; null = not filled.
     *
     * @param  list<Section>  $sections
     * @param  array<string, array<string, array<string, float>>>  $values
     * @return array<string, float|null>
     */
    private function listFigures(array $sections, OpnameJenis $jenis, array $values, ?float $bbm): array
    {
        if ($jenis === OpnameJenis::Kwh) {
            return $this->summarise($values, $bbm);
        }

        $figures = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                $row = $values[$section['key']][$item['key']] ?? [];
                $key = $jenis === OpnameJenis::Pelumas ? $item['key'] : $item['group'];
                $figure = $item['group'] === 'stand' || $item['group'] === 'flowmeter'
                    ? (isset($row['awal'], $row['akhir']) ? $row['akhir'] - $row['awal'] : null)
                    : ($row['liter'] ?? null);
                if ($figure !== null) {
                    $figures[$key] = ($figures[$key] ?? 0.0) + $figure;
                }
            }
        }

        return $figures;
    }

    /**
     * Sum of stand akhir − stand awal of the rows with both.
     *
     * @param  array<string, array<string, float>>  $rows
     */
    private function subtotalOf(array $rows): float
    {
        return (float) collect($rows)
            ->filter(fn (array $row): bool => isset($row['awal'], $row['akhir']))
            ->sum(fn (array $row): float => (float) $row['akhir'] - (float) $row['awal']);
    }

    /**
     * @return list<Section>
     */
    private function bbmSections(Unit $unit): array
    {
        /** @var Collection<int, FuelTank> $tanks */
        $tanks = FuelTank::query()->with('bbmType:id,code')->where('unit_id', $unit->id)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get();
        $tank = fn (FuelTank $tank, string $group): array => [
            'key' => "t{$tank->id}",
            'name' => $tank->name,
            'group' => $group,
            'note' => $tank->bbmType?->code ?? $tank->fuel_type?->label(),
        ];
        // A tank without a jenis counts as storage.
        $jenisOf = fn (FuelTank $tank): TankJenis => $tank->jenis ?? TankJenis::Storage;

        return [
            [
                'key' => 'fisik',
                'title' => 'Opname Fisik',
                'name_label' => 'Nama Tangki',
                'totals' => ['liter'],
                'groups' => [
                    ['key' => TankJenis::Storage->value, 'label' => TankJenis::Storage->label(), 'fields' => self::LEVEL],
                    ['key' => TankJenis::Setlink->value, 'label' => TankJenis::Setlink->label(), 'fields' => self::LEVEL],
                ],
                'items' => $tanks->filter(fn (FuelTank $t): bool => in_array($jenisOf($t), [TankJenis::Storage, TankJenis::Setlink], true))
                    ->sortBy(fn (FuelTank $t): int => $jenisOf($t) === TankJenis::Storage ? 0 : 1)
                    ->map(fn (FuelTank $t): array => $tank($t, $jenisOf($t)->value))
                    ->values()->all(),
            ],
            [
                'key' => 'administrasi',
                'title' => 'Opname Administrasi',
                'name_label' => 'Nama',
                'totals' => ['liter', 'subtotal'],
                'groups' => [
                    ['key' => TankJenis::Service->value, 'label' => TankJenis::Service->label(), 'fields' => self::LEVEL],
                    ['key' => 'flowmeter', 'label' => 'Flowmeter BBM', 'fields' => self::stand('Pemakaian')],
                ],
                'items' => [
                    ...$tanks->filter(fn (FuelTank $t): bool => $jenisOf($t) === TankJenis::Service)
                        ->map(fn (FuelTank $t): array => $tank($t, TankJenis::Service->value))->values()->all(),
                    ...$this->machines($unit)->map(fn (Machine $m): array => ['key' => "m{$m->id}", 'name' => "Flowmeter {$m->name}", 'group' => 'flowmeter', 'note' => null])->all(),
                ],
            ],
        ];
    }

    /**
     * The unit's kWh meters of one kategori; kWh produksi & PS use the mesin
     * while the unit has none in the master.
     *
     * @return list<array{key: string, name: string, group: string, note: string|null}>
     */
    private function kwhItems(Unit $unit, KwhMeterKategori $kategori): array
    {
        $meters = KwhMeter::query()->with('machine:id,name')->where('unit_id', $unit->id)->where('kategori', $kategori)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get();

        if ($meters->isEmpty() && ! in_array($kategori, [KwhMeterKategori::SusutTrafo, KwhMeterKategori::Netto], true)) {
            return $this->machines($unit)->map(fn (Machine $m): array => ['key' => "m{$m->id}", 'name' => $m->name, 'group' => 'stand', 'note' => null])->all();
        }

        return $meters->map(fn (KwhMeter $meter): array => ['key' => "k{$meter->id}", 'name' => $meter->name, 'group' => 'stand', 'note' => $meter->machine?->name])
            ->values()->all();
    }

    /**
     * @return Collection<int, Machine>
     */
    private function machines(Unit $unit): Collection
    {
        return Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])->values();
    }

    /**
     * @param  Section  $section
     * @return list<Field>
     */
    private function fieldsOf(array $section, string $group): array
    {
        return collect($section['groups'])->firstWhere('key', $group)['fields'] ?? [];
    }

    /**
     * @param  Section  $section
     */
    private function hasField(array $section, string $group, string $field): bool
    {
        return collect($this->fieldsOf($section, $group))->contains('key', $field);
    }

    /** Today in WITA, the operators' day. */
    public static function today(): string
    {
        return Carbon::now('Asia/Makassar')->toDateString();
    }
}
