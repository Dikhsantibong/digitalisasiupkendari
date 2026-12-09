<?php

namespace App\Http\Controllers\FuelFacility;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\FuelFacilityCoolingWaterAnalysis;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Input Project Fuel Facility — Form Analisa Air Pendingin (Make Up / Raw
 * Water), user 2026-12-09: per tanggal pH, TDS, Conductivity and CaCO₃ of
 * the raw water and the make-up water, with a keterangan; one sheet per unit
 * per month, typed like the Excel form and printed as it.
 */
class AnalisaAirPendinginController extends Controller
{
    private const NOTE_LIMIT = 255;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputView), 403);

        $units = $this->units($user);
        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        [$month, $year] = $this->period($request);
        $record = $this->record($unit, $month, $year);
        $readings = $this->sanitize($record?->readings ?? [], $this->daysIn($month, $year));

        return Inertia::render('fuel-facility/input/analisa-air-pendingin/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'days_in_month' => $this->daysIn($month, $year),
            'fields' => array_map(fn (float|int $max): float => (float) $max, FuelFacilityCoolingWaterAnalysis::FIELDS),
            'readings' => (object) $readings,
            'averages' => (object) $this->averages($readings),
            'catatan' => (string) ($record?->catatan ?? ''),
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'saved_by' => $record?->inputBy?->name,
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range((int) Carbon::now()->year - 3, (int) Carbon::now()->year + 1),
            ],
            'can_write' => $user->hasPermissionTo(PermissionName::FuelFacilityInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputWrite), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'readings' => ['nullable', 'array'],
            'readings.*' => ['array'],
            'readings.*.keterangan' => ['nullable', 'string', 'max:'.self::NOTE_LIMIT],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        $unit = $this->units($user)->firstWhere('id', (int) $validated['unit_id']);
        abort_if($unit === null, 403);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $this->checkNumbers($request->input('readings', []), $this->daysIn($month, $year));
        $readings = $this->sanitize($request->input('readings', []), $this->daysIn($month, $year));

        FuelFacilityCoolingWaterAnalysis::query()->updateOrCreate(
            ['unit_id' => $unit->id, 'year' => $year, 'month' => $month],
            ['readings' => $readings, 'catatan' => $validated['catatan'] ?? null, 'input_by' => $user->id],
        );

        $this->activityLogger->log(ActivityEvent::Updated, "Analisa Air Pendingin {$month}/{$year} disimpan untuk {$unit->name}", $unit, unit: $unit->id);

        return back()->with('success', 'Analisa air pendingin berhasil disimpan.');
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputView), 403);

        $units = $this->units($user);
        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        [$month, $year] = $this->period($request);
        $days = $this->daysIn($month, $year);
        $record = $this->record($unit, $month, $year);
        $readings = $this->sanitize($record?->readings ?? [], $days);

        $pdf = Pdf::loadView('fuel-facility.analisa-air-pendingin-pdf', [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'periodLabel' => mb_strtoupper(Indonesian::monthName($month)).' '.$year,
            'days' => $days,
            'readings' => $readings,
            'averages' => $this->averages($readings),
            'catatan' => $record?->catatan,
        ])->setPaper('a4', 'portrait');

        $filename = sprintf('analisa-air-pendingin-%04d-%02d.pdf', $year, $month);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Keep the days of the month and, per day, the numeric fields as numbers
     * (rounded to 0.01) and a trimmed keterangan; empty days are dropped.
     *
     * @param  array<array-key, mixed>  $readings
     * @return array<int, array<string, float|string>>
     */
    public function sanitize(array $readings, int $daysInMonth): array
    {
        $clean = [];

        foreach ($readings as $day => $row) {
            $day = (int) $day;
            if ($day < 1 || $day > $daysInMonth || ! is_array($row)) {
                continue;
            }

            $values = [];
            foreach (FuelFacilityCoolingWaterAnalysis::FIELDS as $field => $max) {
                $number = $this->number($row[$field] ?? null);
                if ($number !== null && $number >= 0 && $number <= $max) {
                    $values[$field] = round($number, 2);
                }
            }

            $note = mb_substr(trim((string) ($row['keterangan'] ?? '')), 0, self::NOTE_LIMIT);
            if ($note !== '') {
                $values['keterangan'] = $note;
            }

            if ($values !== []) {
                $clean[$day] = $values;
            }
        }

        ksort($clean);

        return $clean;
    }

    /**
     * The average of every numeric field over the days it was measured.
     *
     * @param  array<int, array<string, float|string>>  $readings
     * @return array<string, float>
     */
    public function averages(array $readings): array
    {
        $averages = [];

        foreach (array_keys(FuelFacilityCoolingWaterAnalysis::FIELDS) as $field) {
            $values = array_values(array_filter(array_column($readings, $field), 'is_numeric'));
            if ($values !== []) {
                $averages[$field] = round(array_sum($values) / count($values), 2);
            }
        }

        return $averages;
    }

    /**
     * Refuse a typed value that is not a number or out of range, naming the
     * cell (readings.{day}.{field}).
     */
    private function checkNumbers(mixed $raw, int $daysInMonth): void
    {
        $errors = [];

        foreach (is_array($raw) ? $raw : [] as $day => $row) {
            if (! is_array($row)) {
                continue;
            }
            if ((int) $day < 1 || (int) $day > $daysInMonth) {
                $errors["readings.{$day}"] = "Tanggal {$day} tidak ada pada bulan ini.";

                continue;
            }

            foreach (FuelFacilityCoolingWaterAnalysis::FIELDS as $field => $max) {
                $value = $row[$field] ?? null;
                if ($value === null || trim((string) $value) === '' || trim((string) $value) === '-') {
                    continue;
                }

                $number = $this->number($value);
                if ($number === null) {
                    $errors["readings.{$day}.{$field}"] = "Tanggal {$day}: isian harus berupa angka.";
                } elseif ($number < 0 || $number > $max) {
                    $errors["readings.{$day}.{$field}"] = "Tanggal {$day}: nilai harus antara 0 dan ".rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.').'.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** A typed number ("8,21" or "8.21"); null when empty, "-" or not a number. */
    private function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = str_replace(',', '.', trim((string) $value));

        return $text !== '' && $text !== '-' && is_numeric($text) ? (float) $text : null;
    }

    /**
     * @return Collection<int, Unit>
     */
    private function units(User $user): Collection
    {
        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        return $units;
    }

    private function record(Unit $unit, int $month, int $year): ?FuelFacilityCoolingWaterAnalysis
    {
        return FuelFacilityCoolingWaterAnalysis::query()
            ->with('inputBy:id,name')
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->first();
    }

    private function daysIn(int $month, int $year): int
    {
        return Carbon::create($year, $month, 1)->daysInMonth;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            max(2020, min(2100, (int) ($request->integer('year') ?: $now->year))),
        ];
    }
}
