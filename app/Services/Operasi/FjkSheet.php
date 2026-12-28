<?php

namespace App\Services\Operasi;

use App\Enums\JamMesinJenis;
use App\Models\Machine;
use App\Models\OperasiRekap;
use App\Models\Unit;
use App\Support\Indonesian;

/**
 * FJK — Realisasi Jam Kerja Bulanan Mesin Pembangkit (user, 2026-12-22), one
 * sheet per UL and year. Per mesin and bulan:
 *  - JK (jam kerja) = the month's Jam Operasi ({@see JamMesinSheet}); a typed
 *    correction is stored apart, the Jam Operasi is never changed;
 *  - JSMO (jam setelah MO terakhir) = JSMO 1 Januari + JK, from 0 again in the
 *    month after an MO of the year;
 *  - JSI (jam setelah inspection / overhaul) = JSI 1 Januari + JK, from 0 again
 *    after a TO, SO or MO of the year;
 *  - JSB (jam sejak beroperasi) = JSB 1 Januari + JK;
 *  - JK rata-rata = JK of the year so far / the months so far.
 * The machine identity (no sektor, no sentral, unit), the 1 Januari openings
 * (default: the previous year's 31 Desember figures) and the last TO / SO / MO
 * (bulan-tahun + JSMO) are typed. Stored as one OperasiRekap per induk unit
 * and year (`jenis` {@see self::JENIS}, month 0), `overrides[machine id]`.
 */
class FjkSheet
{
    public const JENIS = 'fjk';

    /** The yearly record's month. */
    public const YEAR_MONTH = 0;

    public const TEXT_FIELDS = ['no_sektor', 'no_sentral', 'no_unit'];

    public const OPENINGS = ['jsmo_awal', 'jsi_awal', 'jsb_awal'];

    /** The realisasi rows: TO (top overhaul), SO (semi overhaul), MO (major overhaul). */
    public const EVENTS = ['to', 'so', 'mo'];

    public function __construct(private readonly JamMesinSheet $jam) {}

    /**
     * @return list<array{id: int, name: string, merk: string|null, type: string|null}>
     */
    public function machines(Unit $unit): array
    {
        $merk = Machine::query()->whereIn('id', array_column($this->jam->machines($unit), 'id'))->pluck('merk', 'id');

        return array_map(fn (array $machine): array => [
            'id' => $machine['id'],
            'name' => $machine['name'],
            'merk' => Machine::resolveMerk($merk->get($machine['id']), $machine['name']),
            'type' => $machine['type'],
        ], $this->jam->machines($unit));
    }

    public function record(Unit $unit, int $year): ?OperasiRekap
    {
        return OperasiRekap::query()
            ->where('unit_id', $unit->id)
            ->where('jenis', self::JENIS)
            ->where('month', self::YEAR_MONTH)
            ->where('year', $year)
            ->first();
    }

    /**
     * Jam Operasi per machine and month of the year up to `$upToMonth`.
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>> machine id => month => hours
     */
    public function sourceJk(Unit $unit, int $year, int $upToMonth, array $machines): array
    {
        $jk = [];
        for ($month = 1; $month <= $upToMonth; $month++) {
            $totals = $this->jam->summarize($this->jam->readings($unit, JamMesinJenis::Operasi, $month, $year, $machines), $machines)['totals_by_machine'];
            foreach ($machines as $machine) {
                $jk[$machine['id']][$month] = round((float) ($totals[$machine['id']] ?? 0), 2);
            }
        }

        return $jk;
    }

    /**
     * The sheet of the year as of `$month`: per machine its typed fields, the
     * openings (and whether they are carried), JK (source / corrected), the
     * JSMO per month and the footer figures.
     *
     * @return list<array<string, mixed>>
     */
    public function build(Unit $unit, int $year, int $month, bool $withCarry = true): array
    {
        $machines = $this->machines($unit);
        $stored = $this->record($unit, $year)?->overrides ?? [];
        $source = $this->sourceJk($unit, $year, $month, $machines);
        $carried = $withCarry && $this->record($unit, $year - 1) !== null
            ? collect($this->build($unit, $year - 1, 12, withCarry: false))->keyBy('machine.id')
            : collect();

        return array_map(function (array $machine) use ($stored, $source, $carried, $month, $year): array {
            $saved = is_array($stored[$machine['id']] ?? null) ? $stored[$machine['id']] : [];
            $previous = $carried->get($machine['id']);

            $openings = [];
            foreach (self::OPENINGS as $field) {
                $carry = $previous === null ? null : (float) $previous['closing'][substr($field, 0, -5)];
                $openings[$field] = array_key_exists($field, $saved) && $saved[$field] !== null ? (float) $saved[$field] : $carry;
            }

            $jkSource = $source[$machine['id']] ?? [];
            $corrections = is_array($saved['jk'] ?? null) ? $saved['jk'] : [];
            $jk = [];
            for ($m = 1; $m <= $month; $m++) {
                $jk[$m] = array_key_exists((string) $m, $corrections) || array_key_exists($m, $corrections)
                    ? (float) ($corrections[$m] ?? $corrections[(string) $m])
                    : (float) ($jkSource[$m] ?? 0);
            }

            $events = [];
            foreach (self::EVENTS as $event) {
                $events[$event] = [
                    'bulan' => (string) ($saved["{$event}_bulan"] ?? ''),
                    'jsmo' => isset($saved["{$event}_jsmo"]) ? (float) $saved["{$event}_jsmo"] : null,
                ];
            }

            return [
                'machine' => $machine,
                ...array_combine(self::TEXT_FIELDS, array_map(fn (string $field): string => (string) ($saved[$field] ?? ''), self::TEXT_FIELDS)),
                'openings' => $openings,
                'carried' => array_map(fn (string $field): bool => ! array_key_exists($field, $saved) && $openings[$field] !== null, array_combine(self::OPENINGS, self::OPENINGS)),
                'jk_source' => array_map('floatval', array_intersect_key($jkSource, $jk)),
                'jk' => $jk,
                'events' => $events,
                ...self::compute($openings, $jk, $events, $month, $year),
            ];
        }, $machines);
    }

    /**
     * JSMO per month and the footer (JSI, JSB, JK rata-rata) — the page
     * repeats this in TypeScript for the live preview.
     *
     * @param  array<string, float|null>  $openings
     * @param  array<int, float>  $jk
     * @param  array<string, array{bulan: string, jsmo: float|null}>  $events
     * @return array{jsmo: array<int, float>, closing: array{jsmo: float, jsi: float, jsb: float}, jk_total: float, jk_rata: float}
     */
    public static function compute(array $openings, array $jk, array $events, int $month, ?int $year = null): array
    {
        $eventMonth = fn (string $event): ?int => preg_match('/^(\d{4})-(\d{2})$/', $events[$event]['bulan'] ?? '', $m) === 1 && ($year === null || (int) $m[1] === $year) ? (int) $m[2] : null;
        $moMonth = $eventMonth('mo');
        $inspection = max(0, ...array_map(fn (string $event): int => $eventMonth($event) ?? 0, self::EVENTS));

        $jsmo = [];
        $runJsmo = (float) ($openings['jsmo_awal'] ?? 0);
        $runJsi = (float) ($openings['jsi_awal'] ?? 0);
        $runJsb = (float) ($openings['jsb_awal'] ?? 0);
        for ($m = 1; $m <= $month; $m++) {
            if ($moMonth !== null && $m === $moMonth + 1) {
                $runJsmo = 0.0;
            }
            if ($inspection > 0 && $m === $inspection + 1) {
                $runJsi = 0.0;
            }
            $hours = (float) ($jk[$m] ?? 0);
            $runJsmo += $hours;
            $runJsi += $hours;
            $runJsb += $hours;
            $jsmo[$m] = round($runJsmo, 2);
        }

        // An event in the reported month itself: the counter is 0 from the next month.
        $total = round(array_sum(array_map('floatval', $jk)), 2);

        return [
            'jsmo' => $jsmo,
            'closing' => [
                'jsmo' => $moMonth === $month ? 0.0 : round($runJsmo, 2),
                'jsi' => $inspection === $month ? 0.0 : round($runJsi, 2),
                'jsb' => round($runJsb, 2),
            ],
            'jk_total' => $total,
            'jk_rata' => $month > 0 ? round($total / $month, 2) : 0.0,
        ];
    }

    /**
     * What to store from the posted machines: texts, openings and events as
     * typed; JK only where it differs from the Jam Operasi (a cleared month
     * is 0). The corrections of months after `$month` (not on the page) are
     * kept from `$stored`. Unknown machines are dropped.
     *
     * @param  array<array-key, mixed>  $posted
     * @param  list<array{id: int}>  $machines
     * @param  array<int, array<int, float>>  $source
     * @param  array<array-key, mixed>  $stored
     * @return array<int, array<string, mixed>>
     */
    public function sanitize(array $posted, array $machines, array $source, int $month, array $stored = []): array
    {
        $number = fn (mixed $value): ?float => is_numeric($value) ? round(min(max((float) $value, 0), 9_999_999), 2) : null;
        $clean = [];

        foreach ($machines as $machine) {
            $row = $posted[$machine['id']] ?? $posted[(string) $machine['id']] ?? null;
            if (! is_array($row)) {
                continue;
            }

            $entry = [];
            foreach (self::TEXT_FIELDS as $field) {
                $text = mb_substr(trim((string) ($row[$field] ?? '')), 0, 30);
                if ($text !== '') {
                    $entry[$field] = $text;
                }
            }
            foreach (self::OPENINGS as $field) {
                if (($value = $number($row[$field] ?? null)) !== null) {
                    $entry[$field] = $value;
                }
            }
            foreach (self::EVENTS as $event) {
                $bulan = (string) ($row["{$event}_bulan"] ?? '');
                if (preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $bulan) === 1) {
                    $entry["{$event}_bulan"] = $bulan;
                }
                if (($value = $number($row["{$event}_jsmo"] ?? null)) !== null) {
                    $entry["{$event}_jsmo"] = $value;
                }
            }

            $jk = array_filter(
                array_map('floatval', (array) ($stored[$machine['id']]['jk'] ?? $stored[(string) $machine['id']]['jk'] ?? [])),
                fn (int $m): bool => $m > $month && $m <= 12,
                ARRAY_FILTER_USE_KEY,
            );
            foreach ((array) ($row['jk'] ?? []) as $m => $value) {
                $m = (int) $m;
                if ($m < 1 || $m > $month) {
                    continue;
                }
                $hours = min($number($value) ?? 0.0, 744.0);
                if (abs($hours - (float) ($source[$machine['id']][$m] ?? 0)) > 0.004) {
                    $jk[$m] = $hours;
                }
            }
            if ($jk !== []) {
                ksort($jk);
                $entry['jk'] = $jk;
            }

            if ($entry !== []) {
                $clean[$machine['id']] = $entry;
            }
        }

        return $clean;
    }

    /**
     * "Apr-25" for "2025-04" (the BL/TH column), "" for none.
     */
    public static function monthYear(string $bulan): string
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $bulan, $m) !== 1) {
            return '';
        }

        return mb_substr(Indonesian::monthName((int) $m[2]), 0, 3).'-'.substr($m[1], 2);
    }
}
