<?php

namespace App\Services\Operasi;

use App\Enums\FuelReceiptTransportMode;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\OperasiRekap;
use App\Models\Unit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Rekap Penerimaan BBM of Input Operasi (user, 2026-12-22): the month's rows
 * are Fuel Facility's Penerimaan BBM (Via Mobil / Via Kapal) of every unit of
 * the UL, read live — the same fields as Fuel Facility's own rekap. Operasi
 * may correct a cell or add rows the receipts do not hold; only those are
 * stored, as one OperasiRekap (`jenis` = {@see self::JENIS}) on the induk
 * unit: `overrides[ff-{receipt id}][field]` = a corrected cell,
 * `overrides[m-{random}]` = an added row. The receipts are never changed.
 */
class RekapPenerimaanBbmSheet
{
    public function __construct(private readonly UnitFuelTypes $fuels) {}

    public const JENIS = 'rekap-penerimaan-bbm';

    /**
     * The editable columns, in the order of the form. The last ones (pemasok
     * … keterangan) feed the Rekap Penerimaan Bahan Bakar Minyak and the Heat
     * Rate pages of the Laporan Operasi (user, 2026-12-22); Fuel Facility does
     * not hold them, so they start as the defaults below.
     */
    public const FIELDS = ['tanggal', 'unit', 'transportir_laut', 'transportir', 'no_polisi', 'no_do_bl', 'jam', 'penerima_nama', 'volume_liter', 'jenis_bbm', 'pemasok', 'nilai_kalor', 'harga_per_liter', 'ongkos_angkut', 'biaya_surveyor', 'keterangan'];

    /** Numeric columns of the report (Rupiah / kcal per liter). */
    public const NUMBER_FIELDS = ['nilai_kalor', 'harga_per_liter', 'ongkos_angkut', 'biaya_surveyor'];

    public const DEFAULT_PEMASOK = 'PT. PERTAMINA';

    public const SOURCE_PREFIX = 'ff-';

    public const MANUAL_PREFIX = 'm-';

    /**
     * The Fuel Facility rows of the month, keyed "ff-{receipt id}".
     *
     * @param  list<int>  $unitIds
     * @return array<string, array<string, mixed>>
     */
    public function sourceRows(array $unitIds, int $month, int $year): array
    {
        $units = Unit::query()->whereIn('id', $unitIds)->get();
        $unitNames = $units->pluck('name', 'id');
        $tankCodes = $units->mapWithKeys(fn (Unit $unit): array => [$unit->id => $this->fuels->tankCodes($unit)]);

        return FuelFacilityBbmReceipt::query()
            ->whereIn('unit_id', $unitIds)
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(function (FuelFacilityBbmReceipt $receipt) use ($unitNames, $tankCodes): array {
                $details = $receipt->normalizedDetails();
                $isKapal = $receipt->transport_mode === FuelReceiptTransportMode::Kapal;
                $transportir = (string) ($receipt->transportir ?: ($receipt->nama_transportir ?? ''));

                return [self::SOURCE_PREFIX.$receipt->id => [
                    'receipt_id' => $receipt->id,
                    'transport_mode' => $receipt->transport_mode->value,
                    'tanggal' => $receipt->tanggal->toDateString(),
                    'unit' => (string) $unitNames->get($receipt->unit_id, ''),
                    'transportir_laut' => $isKapal ? $transportir : '',
                    'transportir' => $isKapal ? '' : $transportir,
                    'no_polisi' => $isKapal ? '' : (string) ($details['no_pol_transportir'] ?? ''),
                    'no_do_bl' => $isKapal
                        ? implode(' / ', array_filter([trim((string) ($receipt->no_delivery_order ?? '')), trim((string) ($details['no_bl'] ?? ''))], fn (string $value): bool => $value !== ''))
                        : (string) ($receipt->no_delivery_order ?? ''),
                    'jam' => $isKapal
                        ? ((string) ($details['tanggal_datang'] ?? '') ?: (string) ($details['tanggal_keluar'] ?? ''))
                        : ((string) ($details['jam_masuk_pltd'] ?? '') ?: (string) ($details['jam_keluar_depot'] ?? '')),
                    'penerima_nama' => (string) ($receipt->nama_petugas_penerima ?? ''),
                    'volume_liter' => (string) ($receipt->volume_angkut ?? ''),
                    'jenis_bbm' => (string) ($tankCodes->get($receipt->unit_id)[strtoupper(trim((string) $receipt->tanki_storage))] ?? ''),
                    'pemasok' => self::DEFAULT_PEMASOK,
                    'nilai_kalor' => '',
                    'harga_per_liter' => '',
                    'ongkos_angkut' => '',
                    'biaya_surveyor' => '',
                    'keterangan' => '',
                ]];
            })
            ->all();
    }

    public function record(Unit $induk, int $month, int $year): ?OperasiRekap
    {
        return OperasiRekap::query()
            ->where('unit_id', $induk->id)
            ->where('jenis', self::JENIS)
            ->where('month', $month)
            ->where('year', $year)
            ->first();
    }

    /**
     * The rows shown and printed: each Fuel Facility row with its corrections
     * (`source` keeps the receipt's values, `edited` the corrected fields),
     * then the added rows, all by tanggal.
     *
     * @param  array<string, array<string, mixed>>  $source
     * @param  array<array-key, mixed>  $overrides
     * @return list<array<string, mixed>>
     */
    public function rows(array $source, array $overrides): array
    {
        $rows = [];

        foreach ($source as $key => $row) {
            $corrections = is_array($overrides[$key] ?? null) ? $overrides[$key] : [];
            $merged = ['key' => $key, 'is_manual' => false, 'receipt_id' => $row['receipt_id'], 'transport_mode' => $row['transport_mode']];

            foreach (self::FIELDS as $field) {
                $merged[$field] = array_key_exists($field, $corrections) ? (string) $corrections[$field] : $row[$field];
            }

            $merged['source'] = array_intersect_key($row, array_flip(self::FIELDS));
            $merged['edited'] = array_values(array_filter(self::FIELDS, fn (string $field): bool => array_key_exists($field, $corrections) && (string) $corrections[$field] !== $row[$field]));
            $rows[] = $merged;
        }

        foreach ($overrides as $key => $fields) {
            if (! str_starts_with((string) $key, self::MANUAL_PREFIX) || ! is_array($fields)) {
                continue;
            }

            $manual = ['key' => (string) $key, 'is_manual' => true, 'receipt_id' => null, 'transport_mode' => null];

            foreach (self::FIELDS as $field) {
                $manual[$field] = (string) ($fields[$field] ?? '');
            }

            $manual['source'] = null;
            $manual['edited'] = [];
            $rows[] = $manual;
        }

        // By tanggal (blank last); rows of one tanggal keep the receipts first, in their order.
        $sortKeys = array_map(fn (array $row, int $index): array => [$row['tanggal'] === '' ? '9999-99-99' : $row['tanggal'], $index], $rows, array_keys($rows));
        array_multisort($sortKeys, $rows);

        return $rows;
    }

    /**
     * What to store from the posted rows: per Fuel Facility row only the
     * fields that differ from the receipt; added rows with any value whole.
     * Rows of receipts no longer in the month are dropped.
     *
     * @param  array<array-key, mixed>  $posted
     * @param  array<string, array<string, mixed>>  $source
     * @return array<string, array<string, string>>
     */
    public function sanitize(array $posted, array $source): array
    {
        $overrides = [];

        foreach ($posted as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = (string) ($row['key'] ?? '');
            $values = [];
            foreach (self::FIELDS as $field) {
                $values[$field] = Str::limit(trim((string) ($row[$field] ?? '')), 120, '');
            }

            if (isset($source[$key])) {
                $diff = array_filter($values, fn (string $value, string $field): bool => $value !== $source[$key][$field], ARRAY_FILTER_USE_BOTH);

                if ($diff !== []) {
                    $overrides[$key] = $diff;
                }

                continue;
            }

            if (str_starts_with($key, self::SOURCE_PREFIX) || implode('', $values) === '') {
                continue;
            }

            $key = str_starts_with($key, self::MANUAL_PREFIX) && strlen($key) <= 40 ? $key : self::MANUAL_PREFIX.Str::lower(Str::random(10));
            $overrides[$key] = $values;
        }

        return $overrides;
    }

    /**
     * Liters of the rows (volume texts read by {@see PersediaanSheet::liters()}).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function totalLiters(array $rows): float
    {
        return round(array_sum(array_map(fn (array $row): float => PersediaanSheet::liters((string) $row['volume_liter']), $rows)), 2);
    }

    /**
     * True when the tanggal is a date of the month (blank allowed).
     */
    public static function inMonth(string $tanggal, int $month, int $year): bool
    {
        if ($tanggal === '') {
            return true;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) !== 1) {
            return false;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $tanggal);
        } catch (\Throwable) {
            return false;
        }

        return $date !== null && $date->format('Y-m-d') === $tanggal && (int) $date->month === $month && (int) $date->year === $year;
    }
}
