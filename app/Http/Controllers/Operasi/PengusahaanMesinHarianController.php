<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\MesinHarianJenis;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiMesinHarian;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\MesinHarianSheet;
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
 * Operasi — Beban Tertinggi and Jumlah Kali Gangguan per mesin
 * per tanggal. Each route passes its sheet as the `jenis` default.
 */
class PengusahaanMesinHarianController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MesinHarianSheet $sheet,
    ) {}

    public function index(Request $request, MesinHarianJenis $jenis): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['machines' => $machines, 'record' => $record, 'readings' => $readings, 'daya_mampu' => $dayaMampu] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $machines = $this->sheet->machines($induk);

                return [
                    'machines' => $machines,
                    'record' => $this->sheet->record($induk, $jenis, $month, $year),
                    'readings' => (object) $this->sheet->readingsOf($jenis, $induk, $month, $year, $machines),
                    'daya_mampu' => $jenis === MesinHarianJenis::BebanTinggi ? (object) $this->sheet->dayaMampu($induk, $month, $year, $machines) : null,
                ];
            },
        );

        $starStop = null;

        return Inertia::render("pengusahaan/operasi/{$jenis->value}/index", [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'machines' => $machines,
            'days_in_month' => $daysInMonth,
            'readings' => $readings,
            'from_logsheet' => $jenis === MesinHarianJenis::BebanTinggi,
            'from_start_stop' => $jenis === MesinHarianJenis::KaliGangguan,
            'from_tara_kalor' => $jenis === MesinHarianJenis::TaraKalor,
            'daya_mampu' => $dayaMampu,
            'star_stop' => $starStop === null ? null : (object) $starStop['counts'],
            'star_stop_notes' => $starStop['notes'] ?? [],
            'catatan' => $record?->catatan ?? '',
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request, MesinHarianJenis $jenis): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'readings' => ['nullable', 'array'],
            'readings.*' => ['array'],
            'readings.*.*' => ['nullable', 'numeric', 'min:0', 'max:'.$jenis->maxValue(), ...($jenis === MesinHarianJenis::KaliGangguan ? ['integer'] : [])],
            'daya_mampu' => ['nullable', 'array'],
            'daya_mampu.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'catatan' => ['nullable', 'string', 'max:4000'],
        ], [
            'readings.*.*.integer' => 'Jumlah gangguan harus bilangan bulat.',
            'readings.*.*.min' => 'Nilai tidak boleh negatif.',
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['machines' => $machines, 'auto' => $auto, 'existing' => $existing, 'effective' => $effective] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $machines = $this->sheet->machines($induk);

                return [
                    'machines' => $machines,
                    'auto' => $this->sheet->autoReadingsWithDays($induk, $jenis, $month, $year, $machines),
                    'existing' => $this->sheet->record($induk, $jenis, $month, $year),
                    'effective' => $this->sheet->readingsOf($jenis, $induk, $month, $year, $machines),
                ];
            },
        );

        $ids = array_column($machines, 'id');
        $automatic = in_array($jenis, [MesinHarianJenis::BebanTinggi, MesinHarianJenis::KaliGangguan, MesinHarianJenis::TaraKalor], true);
        $hasPostedReadings = $request->exists('readings');

        if ($automatic && ! $hasPostedReadings) {
            $readings = $effective;
        } else {
            $readings = $this->sheet->sanitize($jenis, $validated['readings'] ?? [], $machines, $daysInMonth);
        }

        $params = [];
        if ($jenis === MesinHarianJenis::BebanTinggi) {
            $params['daya_mampu'] = collect($validated['daya_mampu'] ?? [])
                ->filter(fn ($value, $id): bool => in_array((int) $id, $ids, true) && $value !== null && $value !== '')
                ->map(fn ($value): float => (float) $value)
                ->all();
        }

        if ($automatic) {
            $overrides = $hasPostedReadings
                ? $this->sheet->overridesFrom($readings, $auto, $machines, $daysInMonth)
                : (is_array($existing?->params['overrides'] ?? null) ? $existing->params['overrides'] : []);
            if ($overrides !== []) {
                $params['overrides'] = $overrides;
            }
        }

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $jenis, $month, $year, $readings, $params, $validated, $user): OperasiMesinHarian {
            $record = OperasiMesinHarian::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'jenis' => $jenis, 'month' => $month, 'year' => $year],
                [
                    'readings' => $readings,
                    'params' => $params === [] ? null : $params,
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            if ($otherIds !== []) {
                OperasiMesinHarian::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', $jenis)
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

    public function pdf(Request $request, MesinHarianJenis $jenis): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['machines' => $machines, 'record' => $record, 'readings' => $readings, 'daya_mampu' => $dayaMampu] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $machines = $this->sheet->machines($induk);

                return [
                    'machines' => $machines,
                    'record' => $this->sheet->record($induk, $jenis, $month, $year),
                    'readings' => $this->sheet->readingsOf($jenis, $induk, $month, $year, $machines),
                    'daya_mampu' => $jenis === MesinHarianJenis::BebanTinggi ? $this->sheet->dayaMampu($induk, $month, $year, $machines) : [],
                ];
            },
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.mesin-harian.pdf', [
            'unit' => $pdfUnit,
            'jenis' => $jenis,
            'period_label' => Indonesian::monthName($month).' '.$year,
            'machines' => $machines,
            'days_in_month' => $daysInMonth,
            'readings' => $readings,
            'summary' => $this->sheet->summarize($jenis, $readings, $machines, $daysInMonth),
            'daya_mampu' => $dayaMampu,
            'catatan' => $record?->catatan,
        ])->setPaper('a4', 'portrait');

        $file = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $jenis->label()), '_');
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
