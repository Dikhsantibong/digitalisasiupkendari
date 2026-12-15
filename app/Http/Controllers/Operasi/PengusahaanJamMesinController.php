<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\JamMesinJenis;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiJamMesin;
use App\Models\OperasiRekap;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\JamMesinSheet;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — Jam Operasi, Jam Pemeliharaan (PO) and Jam Gangguan:
 * hours per mesin per tanggal. Each route passes its sheet as the `jenis`
 * default; the page can take the hours recorded in Star-Stop as a starting
 * point. Jam Siap Operasi is derived from the three ({@see PengusahaanJamSiapOpsController}).
 */
class PengusahaanJamMesinController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly JamMesinSheet $sheet,
    ) {}

    public function index(Request $request, JamMesinJenis $jenis): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);

        ['machines' => $machines, 'record' => $record, 'readings' => $readings, 'star_stop' => $starStop] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $machines = $this->sheet->machines($induk);

                return [
                    'machines' => $machines,
                    'record' => $this->sheet->record($induk, $jenis, $month, $year),
                    'readings' => (object) $this->sheet->readings($induk, $jenis, $month, $year, $machines),
                    'star_stop' => (object) $this->sheet->fromStarStop($induk, $jenis, $month, $year, $machines),
                ];
            },
        );

        return Inertia::render("pengusahaan/operasi/jam-{$jenis->value}/index", [
            'jenis' => $jenis->value,
            'title' => $jenis->label(),
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'machines' => $machines,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
            'readings' => $readings,
            'star_stop' => $starStop,
            'catatan' => $record?->catatan ?? '',
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request, JamMesinJenis $jenis): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'readings' => ['nullable', 'array'],
            'readings.*' => ['array'],
            'readings.*.*' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'readings.*.*.max' => 'Jam per hari paling banyak 24.',
            'readings.*.*.min' => 'Jam tidak boleh negatif.',
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['machines' => $machines, 'from_logsheet' => $fromLogsheet, 'overrides' => $overrides] = UlReportScope::run(
            $induk,
            function () use ($induk, $month, $year): array {
                $machines = $this->sheet->machines($induk);

                return [
                    'machines' => $machines,
                    'from_logsheet' => $this->sheet->rawLogsheet($induk, $month, $year, $machines),
                    'overrides' => $this->sheet->manualOverrides($induk, $month, $year),
                ];
            },
        );

        $readings = $this->sheet->sanitize($validated['readings'] ?? [], $machines, $daysInMonth);
        $summary = $this->sheet->summarize($readings, $machines);

        foreach ($fromLogsheet['days'] as $machineId => $days) {
            foreach (array_keys($days) as $day) {
                $posted = round((float) ($readings[$machineId][$day] ?? 0.0), 2);
                $auto = round((float) ($fromLogsheet['hours'][$jenis->value][$machineId][$day] ?? 0.0), 2);
                $key = "{$jenis->value}.{$machineId}.{$day}";
                if (abs($posted - $auto) > 0.001) {
                    $overrides[$key] = true;
                } else {
                    unset($overrides[$key]);
                }
            }
        }

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $jenis, $month, $year, $readings, $summary, $validated, $overrides, $user): OperasiJamMesin {
            $record = OperasiJamMesin::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'jenis' => $jenis, 'month' => $month, 'year' => $year],
                [
                    'readings' => $readings,
                    'totals_by_machine' => $summary['totals_by_machine'],
                    'grand_total' => $summary['grand_total'],
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            if ($otherIds !== []) {
                OperasiJamMesin::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', $jenis)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            if ($overrides !== []) {
                OperasiRekap::query()->updateOrCreate(
                    ['unit_id' => $induk->id, 'jenis' => JamMesinSheet::OVERRIDE_JENIS, 'month' => $month, 'year' => $year],
                    ['overrides' => $overrides, 'input_by' => $user->id],
                );
            } else {
                OperasiRekap::query()
                    ->where('unit_id', $induk->id)
                    ->where('jenis', JamMesinSheet::OVERRIDE_JENIS)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            if ($otherIds !== []) {
                OperasiRekap::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', JamMesinSheet::OVERRIDE_JENIS)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "{$jenis->label()} {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', "{$jenis->label()} berhasil disimpan.");
    }

    public function pdf(Request $request, JamMesinJenis $jenis): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);

        ['machines' => $machines, 'readings' => $readings, 'summary' => $summary, 'catatan' => $catatan] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $machines = $this->sheet->machines($induk);
                $readings = $this->sheet->readings($induk, $jenis, $month, $year, $machines);

                return [
                    'machines' => $machines,
                    'readings' => $readings,
                    'summary' => $this->sheet->summarize($readings, $machines),
                    'catatan' => $this->sheet->record($induk, $jenis, $month, $year)?->catatan,
                ];
            },
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.jam-mesin.pdf', [
            'unit' => $pdfUnit,
            'title' => $jenis->title(),
            'period_label' => Indonesian::monthName($month).' '.$year,
            'machines' => $machines,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
            'readings' => $readings,
            'totals_by_machine' => $summary['totals_by_machine'],
            'grand_total' => $summary['grand_total'],
            'blank_zero' => true,
            'catatan' => $catatan,
        ])->setPaper('a4', 'portrait');

        $file = str_replace(' ', '_', $jenis->label());
        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("{$file}_{$pdfUnit->name}_{$month}_{$year}.pdf");
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite);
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
