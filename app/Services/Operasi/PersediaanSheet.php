<?php

namespace App\Services\Operasi;

use App\Enums\PersediaanJenis;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\OperasiPemakaianPelumas;
use App\Models\OperasiPersediaan;
use App\Models\Unit;
use App\Services\Reports\UlReportScope;
use Closure;
use Illuminate\Support\Carbon;

/**
 * The monthly Persediaan Bahan Bakar / Pelumas sheet of a unit: one block per
 * jenis BBM ({@see UnitFuelTypes}) or jenis pelumas (master Jenis Pelumas),
 * rows per tanggal with PERSEDIAAN AWAL, PENERIMAAN, PEMAKAIAN, the
 * PENGIRIMAN columns of the jenis and SALDO AKHIR, then the periods and TOTAL.
 * BBM: Periode I (1–7), II (8–14), III (15–22), IV (23–end); pelumas: the
 * three periods of Pemakaian Pelumas (1–10, 11–20, 21–end).
 *
 * PEMAKAIAN always comes from the month's Pemakaian sheet; the opening stock
 * is the previous month's saldo akhir unless it was corrected here. BBM
 * PENERIMAAN comes from Fuel Facility's Penerimaan BBM (user, 2026-12-22);
 * only the cells typed differently here are stored, as corrections, so the
 * Fuel Facility receipts are never changed and stay in sync. Every figure is
 * computed here, never trusted from the browser.
 */
class PersediaanSheet
{
    /** How many earlier months a carried opening stock may follow back. */
    private const MAX_CARRY_DEPTH = 24;

    public function __construct(
        private readonly UnitFuelTypes $fuels,
        private readonly PemakaianPelumasSheet $pelumas,
        private readonly PemakaianBbmSheet $bbm,
    ) {}

    /**
     * The blocks of the sheet: a jenis BBM (key = its code) or a jenis pelumas
     * (key = its id).
     *
     * @return list<array{key: string, name: string, code: string|null, unit_label: string, unit_of_measure: string}>
     */
    public function items(Unit $unit, PersediaanJenis $jenis): array
    {
        if ($jenis === PersediaanJenis::Bbm) {
            return array_map(fn (array $fuel): array => [
                'key' => $fuel['code'],
                'name' => $fuel['name'],
                'code' => $fuel['code'],
                'unit_label' => 'Liter',
                'unit_of_measure' => 'liter',
            ], $this->fuels->forUnit($unit));
        }

        return array_map(fn (array $lubricant): array => [
            'key' => (string) $lubricant['id'],
            'name' => $lubricant['name'],
            'code' => $lubricant['code'],
            'unit_label' => $lubricant['unit_label'],
            'unit_of_measure' => $lubricant['unit_of_measure'],
        ], $this->pelumas->columns($unit));
    }

    /**
     * The PENGIRIMAN / PEMINJAMAN / PENGEMBALIAN columns of the jenis.
     *
     * @return array<string, string> field => label
     */
    public function kirimColumns(PersediaanJenis $jenis): array
    {
        return match ($jenis) {
            PersediaanJenis::Bbm => ['kirim_1' => 'TUG 8 / Kembali Sewa SMP', 'kirim_2' => 'Pinjam THAS'],
            PersediaanJenis::Pelumas => ['kirim_1' => 'TUG 8', 'kirim_2' => 'TUG 10', 'kirim_3' => 'Over Flow'],
        };
    }

    /**
     * The typed-in daily fields of the jenis.
     *
     * @return list<string>
     */
    public function fields(PersediaanJenis $jenis): array
    {
        return ['penerimaan', ...array_keys($this->kirimColumns($jenis))];
    }

    /**
     * @return list<array{key: string, label: string, from: int, to: int}>
     */
    public function periods(PersediaanJenis $jenis, int $daysInMonth): array
    {
        if ($jenis === PersediaanJenis::Pelumas) {
            return $this->pelumas->periods($daysInMonth);
        }

        return [
            ['key' => 'p1', 'label' => 'PERIODE I', 'from' => 1, 'to' => 7],
            ['key' => 'p2', 'label' => 'PERIODE II', 'from' => 8, 'to' => 14],
            ['key' => 'p3', 'label' => 'PERIODE III', 'from' => 15, 'to' => 22],
            ['key' => 'p4', 'label' => 'PERIODE IV', 'from' => 23, 'to' => $daysInMonth],
        ];
    }

    public function record(Unit $unit, PersediaanJenis $jenis, int $month, int $year): ?OperasiPersediaan
    {
        return UlReportScope::first(OperasiPersediaan::query()
            ->where('unit_id', $unit->id)
            ->where('jenis', $jenis)
            ->where('month', $month)
            ->where('year', $year)
        );
    }

    /**
     * Daily PEMAKAIAN per item, summed over the machines of the Pemakaian sheet.
     *
     * @param  list<array{key: string}>  $items
     * @return array<string, array<int, float>>
     */
    public function pemakaian(Unit $unit, PersediaanJenis $jenis, int $month, int $year, array $items): array
    {
        $readings = $jenis === PersediaanJenis::Bbm
            ? $this->bbm->effectiveReadings($unit, $month, $year)['readings']
            : (UlReportScope::first(OperasiPemakaianPelumas::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year))?->raw_readings ?? []);

        return $this->perItem($readings, $items);
    }

    /**
     * The readings of a Pemakaian sheet ("{item}_{mesin}" => day => amount) per item and day.
     *
     * @param  array<array-key, mixed>  $readings
     * @param  list<array{key: string}>  $items
     * @return array<string, array<int, float>>
     */
    public function perItem(array $readings, array $items): array
    {
        $usage = [];

        foreach ($items as $item) {
            $prefix = $item['key'].'_';

            foreach ($readings as $key => $days) {
                if (! str_starts_with((string) $key, $prefix) || ! is_array($days)) {
                    continue;
                }

                foreach ($days as $day => $amount) {
                    $usage[$item['key']][(int) $day] = round(($usage[$item['key']][(int) $day] ?? 0) + (float) $amount, 2);
                }
            }
        }

        return $usage;
    }

    /**
     * Daily BBM PENERIMAAN per jenis BBM from Fuel Facility's Penerimaan BBM
     * (Via Mobil / Via Kapal): `volume_angkut` liters on the receipt's tanggal,
     * under the jenis BBM of its `tanki_storage` tank. A tank not in the master
     * goes to the jenis named in it (e.g. "Tangki HSD"), else to the first jenis.
     * Pelumas has no such source.
     *
     * @param  list<array{key: string, name?: string}>  $items
     * @return array<string, array<int, float>>
     */
    public function fuelFacilityPenerimaan(Unit $unit, PersediaanJenis $jenis, int $month, int $year, array $items): array
    {
        if ($jenis !== PersediaanJenis::Bbm || $items === []) {
            return [];
        }

        $receipts = FuelFacilityBbmReceipt::query()
            ->where('unit_id', $unit->id)
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->get(['id', 'unit_id', 'tanggal', 'volume_angkut', 'tanki_storage']);

        if ($receipts->isEmpty()) {
            return [];
        }

        $keys = array_column($items, 'key');
        $tankCodes = $this->fuels->tankCodes($unit);
        $received = [];

        foreach ($receipts as $receipt) {
            $liters = self::liters($receipt->volume_angkut);

            if ($liters <= 0) {
                continue;
            }

            $key = $this->itemOfTank((string) $receipt->tanki_storage, $tankCodes, $items) ?? $keys[0];
            $day = (int) $receipt->tanggal->day;
            $received[$key][$day] = round(($received[$key][$day] ?? 0) + $liters, 2);
        }

        foreach ($received as &$days) {
            ksort($days);
        }

        return $received;
    }

    /**
     * The entries the sheet runs on: the stored ones, plus the Fuel Facility
     * PENERIMAAN on every day whose penerimaan was not corrected here.
     *
     * @param  array<array-key, mixed>  $stored
     * @param  array<string, array<int, float>>  $source
     * @return array<string, array<int, array<string, float>>>
     */
    public function withPenerimaanSource(array $stored, array $source): array
    {
        $entries = $stored;

        foreach ($source as $key => $days) {
            foreach ($days as $day => $amount) {
                if (! is_array($entries[$key][$day] ?? null) || ! array_key_exists('penerimaan', $entries[$key][$day])) {
                    $entries[$key][$day]['penerimaan'] = $amount;
                }
            }

            ksort($entries[$key]);
        }

        return $entries;
    }

    /**
     * {@see self::withPenerimaanSource()} for the stored record of the month.
     *
     * @param  list<array{key: string, name?: string}>  $items
     * @return array<array-key, mixed>
     */
    public function entries(Unit $unit, PersediaanJenis $jenis, int $month, int $year, array $items, ?OperasiPersediaan $record): array
    {
        return $this->withPenerimaanSource($record?->entries ?? [], $this->fuelFacilityPenerimaan($unit, $jenis, $month, $year, $items));
    }

    /**
     * Liters in a free-text volume: "16.000", "16000 L", "16.000,5", "16 KL"
     * (a kilo liter figure below 1 000 is multiplied by 1 000).
     */
    public static function liters(?string $text): float
    {
        $text = trim((string) $text);
        $number = (string) preg_replace('/[^\d.,]/', '', $text);

        if ($number === '' || preg_match('/\d/', $number) !== 1) {
            return 0.0;
        }

        $lastDot = strrpos($number, '.');
        $lastComma = strrpos($number, ',');

        if ($lastDot !== false && $lastComma !== false) {
            // Both: the last one is the decimal separator.
            $decimal = $lastComma > $lastDot ? ',' : '.';
            $thousands = $decimal === ',' ? '.' : ',';
            $number = str_replace([$thousands, $decimal], ['', '.'], $number);
        } elseif ($lastDot !== false || $lastComma !== false) {
            $separator = $lastDot !== false ? '.' : ',';
            $number = preg_match('/^\d{1,3}('.preg_quote($separator, '/').'\d{3})+$/', $number) === 1
                ? str_replace($separator, '', $number)
                : str_replace($separator, '.', $number);
        }

        $liters = (float) $number;

        if ($liters > 0 && $liters < 1000 && preg_match('/\bk\s*l\b|kilo/i', $text) === 1) {
            $liters *= 1000;
        }

        return round($liters, 2);
    }

    /**
     * @param  array<string, string>  $tankCodes  upper-case tank name => jenis BBM code
     * @param  list<array{key: string, name?: string}>  $items
     */
    private function itemOfTank(string $tank, array $tankCodes, array $items): ?string
    {
        $keys = array_column($items, 'key');
        $code = $tankCodes[strtoupper(trim($tank))] ?? null;

        if ($code !== null) {
            foreach ($keys as $key) {
                if (strcasecmp($key, $code) === 0) {
                    return $key;
                }
            }
        }

        if (count($keys) === 1) {
            return $keys[0];
        }

        foreach ($items as $item) {
            foreach (array_filter([$item['key'], $item['name'] ?? null]) as $label) {
                if (preg_match('/\b'.preg_quote((string) $label, '/').'\b/i', $tank) === 1) {
                    return $item['key'];
                }
            }
        }

        return null;
    }

    /**
     * The opening stock per item carried from the previous month's saldo
     * akhir (null when that month has no sheet).
     *
     * @param  list<array{key: string}>  $items
     * @param  (Closure(Unit, PersediaanJenis, int, int, list<array{key: string}>): array<string, array<int, float>>)|null  $pemakaian  other than {@see self::pemakaian()}
     * @return array<string, float|null>
     */
    public function carriedOpening(Unit $unit, PersediaanJenis $jenis, int $month, int $year, array $items, int $depth = 0, ?Closure $pemakaian = null): array
    {
        $pemakaian ??= $this->pemakaian(...);
        $previous = Carbon::create($year, $month, 1)->subMonth();
        $record = $depth < self::MAX_CARRY_DEPTH ? $this->record($unit, $jenis, $previous->month, $previous->year) : null;

        if ($record === null) {
            return array_fill_keys(array_column($items, 'key'), null);
        }

        $opening = $this->openingOf($record, $this->carriedOpening($unit, $jenis, $previous->month, $previous->year, $items, $depth + 1, $pemakaian), $items);
        $sheet = $this->compute($jenis, $items, $opening, $this->entries($unit, $jenis, $previous->month, $previous->year, $items, $record), $pemakaian($unit, $jenis, $previous->month, $previous->year, $items), $previous->daysInMonth);

        return array_map(fn (array $block): float => $block['total']['akhir'], $sheet);
    }

    /**
     * The effective opening stock: the correction stored on the sheet, else
     * the carried saldo akhir, else 0.
     *
     * @param  array<string, float|null>  $carried
     * @param  list<array{key: string}>  $items
     * @return array<string, float>
     */
    public function openingOf(?OperasiPersediaan $record, array $carried, array $items): array
    {
        $opening = [];

        foreach ($items as $item) {
            $stored = $record?->opening[$item['key']] ?? null;
            $opening[$item['key']] = round((float) ($stored ?? $carried[$item['key']] ?? 0), 2);
        }

        return $opening;
    }

    /**
     * Keep only the typed-in cells of this sheet's items with a positive amount.
     * With a PENERIMAAN source (Fuel Facility), a penerimaan is kept only where
     * it differs from the source — a blank cell on a day the source has liters
     * is kept as a 0 correction.
     *
     * @param  array<array-key, mixed>  $entries
     * @param  list<array{key: string}>  $items
     * @param  array<string, array<int, float>>  $penerimaanSource
     * @return array<string, array<int, array<string, float>>>
     */
    public function sanitize(PersediaanJenis $jenis, array $entries, array $items, int $daysInMonth, array $penerimaanSource = []): array
    {
        $clean = [];

        foreach ($items as $item) {
            $days = $entries[$item['key']] ?? null;
            $source = $penerimaanSource[$item['key']] ?? [];
            $days = is_array($days) ? $days : [];

            foreach (array_keys($source) as $day) {
                $days[$day] ??= [];
            }

            foreach ($days as $day => $fields) {
                $day = (int) $day;

                if ($day < 1 || $day > $daysInMonth || ! is_array($fields)) {
                    continue;
                }

                foreach ($this->fields($jenis) as $field) {
                    $amount = is_numeric($fields[$field] ?? null) ? round((float) $fields[$field], 2) : 0.0;

                    if ($field === 'penerimaan' && $penerimaanSource !== []) {
                        if ($amount !== round((float) ($source[$day] ?? 0), 2)) {
                            $clean[$item['key']][$day][$field] = $amount;
                        }

                        continue;
                    }

                    if ($amount > 0) {
                        $clean[$item['key']][$day][$field] = $amount;
                    }
                }
            }

            if (isset($clean[$item['key']])) {
                ksort($clean[$item['key']]);
            }
        }

        return $clean;
    }

    /**
     * Per item: the opening, a row per tanggal, the four periods and the total.
     * A period's (and the total's) saldo akhir is the stock on its last day.
     *
     * @param  list<array{key: string}>  $items
     * @param  array<string, float>  $opening
     * @param  array<array-key, mixed>  $entries
     * @param  array<string, array<int, float>>  $pemakaian
     * @return array<string, array{opening: float, rows: array<int, array<string, float>>, periods: list<array<string, float|string>>, total: array<string, float>}>
     */
    public function compute(PersediaanJenis $jenis, array $items, array $opening, array $entries, array $pemakaian, int $daysInMonth): array
    {
        $sheet = [];
        $fields = $this->fields($jenis);
        $kirim = array_keys($this->kirimColumns($jenis));

        foreach ($items as $item) {
            $key = $item['key'];
            $stock = $opening[$key] ?? 0.0;
            $rows = [];

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $row = ['awal' => round($stock, 2)];

                foreach ($fields as $field) {
                    $row[$field] = round((float) ($entries[$key][$day][$field] ?? 0), 2);
                }

                $row['pemakaian'] = round((float) ($pemakaian[$key][$day] ?? 0), 2);
                $stock = $stock + $row['penerimaan'] - $row['pemakaian'];

                foreach ($kirim as $field) {
                    $stock -= $row[$field];
                }

                $row['akhir'] = round($stock, 2);
                $rows[$day] = $row;
            }

            $sum = fn (int $from, int $to): array => $this->sum([...$fields, 'pemakaian'], array_filter($rows, fn (int $day): bool => $day >= $from && $day <= $to, ARRAY_FILTER_USE_KEY), $rows[$to]['akhir'] ?? round($opening[$key] ?? 0.0, 2));

            $sheet[$key] = [
                'opening' => round($opening[$key] ?? 0.0, 2),
                'rows' => $rows,
                'periods' => array_map(fn (array $period): array => ['key' => $period['key'], 'label' => $period['label']] + $sum($period['from'], $period['to']), $this->periods($jenis, $daysInMonth)),
                'total' => $sum(1, $daysInMonth),
            ];
        }

        return $sheet;
    }

    /**
     * @param  list<string>  $fields
     * @param  array<int, array<string, float>>  $rows
     * @return array<string, float>
     */
    private function sum(array $fields, array $rows, float $akhir): array
    {
        $total = [];

        foreach ($fields as $field) {
            $total[$field] = round(array_sum(array_column($rows, $field)), 2);
        }

        return $total + ['akhir' => $akhir];
    }
}
