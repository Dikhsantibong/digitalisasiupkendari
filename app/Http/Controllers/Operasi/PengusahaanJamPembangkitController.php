<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\JamMesinJenis;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiJamMesin;
use App\Models\OperasiRekap;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\JamMesinSheet;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — Jam Pembangkit: Jam Operasi, Jam Pemeliharaan (PO),
 * Jam MO, Jam Gangguan and Jam Standby of every mesin in one sheet (a column
 * each) with their TOTAL, which must be 24 jam on every filled day. Saved into
 * one {@see OperasiJamMesin} record per jenis — the records the separate
 * sheets, the Laporan Pengusahaan, the Ikhtisar and Kinerja read; Jam Siap
 * Operasi stays 24 jam minus OPS, PO, MO and GGN.
 */
class PengusahaanJamPembangkitController extends Controller
{
    use AuthorizesFieldInput;
    use RendersReportPdf;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly JamMesinSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);

        ['machines' => $machines, 'readings' => $readings, 'star_stop' => $starStop, 'from_logsheet' => $fromLogsheet, 'catatan' => $catatan, 'saved_at' => $savedAt] = UlReportScope::run(
            $induk,
            function () use ($induk, $month, $year): array {
                $machines = $this->sheet->machines($induk);
                $readings = [];
                $starStop = [];
                $savedAt = null;
                $catatan = '';

                foreach (JamMesinJenis::cases() as $jenis) {
                    $readings[$jenis->value] = (object) $this->sheet->readings($induk, $jenis, $month, $year, $machines);
                    $starStop[$jenis->value] = (object) $this->sheet->fromStarStop($induk, $jenis, $month, $year, $machines);
                    $record = $this->sheet->record($induk, $jenis, $month, $year);
                    $catatan = $catatan !== '' ? $catatan : (string) ($record?->catatan ?? '');
                    if ($record !== null && ($savedAt === null || $record->updated_at?->gt($savedAt))) {
                        $savedAt = $record->updated_at;
                    }
                }

                return [
                    'machines' => $machines,
                    'readings' => $readings,
                    'star_stop' => $starStop,
                    'from_logsheet' => (object) array_map(fn (array $days): object => (object) $days, $this->sheet->logsheetDays($induk, $month, $year, $machines)),
                    'catatan' => $catatan,
                    'saved_at' => $savedAt?->toIso8601String(),
                ];
            },
        );

        return Inertia::render('pengusahaan/operasi/jam-pembangkit/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'machines' => $machines,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
            'jenis' => collect(JamMesinJenis::cases())->map(fn (JamMesinJenis $jenis): array => ['value' => $jenis->value, 'label' => $jenis->label()])->all(),
            'readings' => $readings,
            'star_stop' => $starStop,
            'from_logsheet' => $fromLogsheet,
            'catatan' => $catatan,
            'saved_at' => $savedAt,
            'can_write' => $this->canWrite($user),
        ]);
    }

    /**
     * Every jam sheet in one PDF: the page each jenis prints on its own
     * (Jam Operasi … Standby), then Jam Siap Operasi.
     */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $unit = $this->displayUnitForPdf($induk, $ulLabel);

        $sheets = UlReportScope::run($induk, function () use ($induk, $month, $year): array {
            $machines = $this->sheet->machines($induk);
            $sheets = [];

            foreach (JamMesinJenis::cases() as $jenis) {
                $readings = $this->sheet->readings($induk, $jenis, $month, $year, $machines);
                $sheets[$jenis->label()] = [
                    'title' => $jenis->title(),
                    'machines' => $machines,
                    'readings' => $readings,
                    ...$this->sheet->summarize($readings, $machines),
                    'blank_zero' => true,
                    'catatan' => $this->sheet->record($induk, $jenis, $month, $year)?->catatan,
                ];
            }

            $sheets['Jam Siap Operasi'] = [
                'title' => 'JAM SIAP OPERASI',
                'machines' => $machines,
                ...$this->sheet->siapOperasi($induk, $month, $year, $machines),
                'blank_zero' => false,
                'catatan' => null,
            ];

            return $sheets;
        });

        $styles = '';
        $pages = [];

        foreach ($sheets as $name => $sheet) {
            $html = View::make('operasi.jam-mesin.pdf', [
                'unit' => $unit,
                'period_label' => Indonesian::monthName($month).' '.$year,
                'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
                ...$sheet,
            ])->render();
            // The pages share one stylesheet; @page is set by the combined view.
            preg_match('#<style>(.*?)</style>#s', $html, $style);
            preg_match('#<body>(.*)</body>#s', $html, $body);
            $styles = (string) preg_replace('#@page\s*\{[^}]*\}#', '', $style[1] ?? '');
            $pages[] = ['name' => $name, 'body' => $body[1] ?? ''];
        }

        return $this->streamReportPdf(
            $request,
            'operasi.jam-pembangkit.pdf',
            ['pages' => $pages, 'styles' => $styles],
            sprintf('Jam_Pembangkit_%s_%02d_%d.pdf', str_replace(' ', '_', $unit->name), $month, $year),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'readings' => ['nullable', 'array'],
            'readings.*' => ['array'],
            'readings.*.*' => ['array'],
            'readings.*.*.*' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'readings.*.*.*.max' => 'Jam per hari paling banyak 24.',
            'readings.*.*.*.min' => 'Jam tidak boleh negatif.',
            'readings.*.*.*.numeric' => 'Isian harus berupa angka.',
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

        $sheets = [];
        foreach (JamMesinJenis::cases() as $jenis) {
            $sheets[$jenis->value] = $this->sheet->sanitize($validated['readings'][$jenis->value] ?? [], $machines, $daysInMonth);
        }

        // A filled day of one mesin is Operasi + PO + MO + Gangguan + Standby = exactly 24 jam.
        $errors = [];
        foreach ($machines as $machine) {
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $hours = array_map(fn (array $sheet): ?float => $sheet[$machine['id']][$day] ?? null, $sheets);
                if (array_filter($hours, fn (?float $value): bool => $value !== null) === []) {
                    continue;
                }

                $total = round(array_sum(array_map('floatval', $hours)), 2);
                if (abs($total - JamMesinSheet::HOURS_PER_DAY) > 0.001) {
                    $errors["readings.operasi.{$machine['id']}.{$day}"] = "{$machine['name']} tanggal {$day}: total OPS + PO + MO + GGN + Standby {$total} jam, harus 24 jam.";
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Track cells where Pengusahaan differs from Logsheet Operator without mutating Operator logsheets.
        foreach ($fromLogsheet['days'] as $machineId => $days) {
            foreach (array_keys($days) as $day) {
                $differs = false;
                foreach (JamMesinJenis::cases() as $jenis) {
                    unset($overrides["{$jenis->value}.{$machineId}.{$day}"]);
                    $posted = round((float) ($sheets[$jenis->value][$machineId][$day] ?? 0.0), 2);
                    $auto = round((float) ($fromLogsheet['hours'][$jenis->value][$machineId][$day] ?? 0.0), 2);
                    if (abs($posted - $auto) > 0.001) {
                        $differs = true;
                    }
                }

                if ($differs) {
                    $overrides["{$machineId}.{$day}"] = true;
                } else {
                    unset($overrides["{$machineId}.{$day}"]);
                }
            }
        }

        $otherIds = $this->otherUlUnitIds($induk);

        DB::transaction(function () use ($sheets, $machines, $induk, $otherIds, $month, $year, $validated, $overrides, $user): void {
            foreach (JamMesinJenis::cases() as $jenis) {
                $summary = $this->sheet->summarize($sheets[$jenis->value], $machines);

                OperasiJamMesin::query()->updateOrCreate(
                    ['unit_id' => $induk->id, 'jenis' => $jenis, 'month' => $month, 'year' => $year],
                    [
                        'readings' => $sheets[$jenis->value],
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
        });

        $this->activityLogger->log(ActivityEvent::Updated, "Jam Pembangkit {$month}/{$year} disimpan untuk {$ulLabel}", $induk, unit: $induk->id);

        return back()->with('success', 'Jam pembangkit berhasil disimpan.');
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
