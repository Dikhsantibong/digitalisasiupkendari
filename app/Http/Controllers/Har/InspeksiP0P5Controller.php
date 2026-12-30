<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SignatureVerificationController;
use App\Models\Employee;
use App\Models\HarInspeksiP0P5;
use App\Models\HarJadwalP0P5;
use App\Models\Holiday;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\SignatureQrService;
use App\Support\HarP0P5Items;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Laporan Pemeriksaan P0 - P5 / Job Card Pemeliharaan (Input Pemeliharaan,
 * user 2026-12-02): like the Patrol Check, every item is N (normal) / T (tidak
 * normal), but only on the dates planned in the Jadwal P0 - P5 for the
 * machine. Saving a date marks the jadwal's realisasi with the planned code
 * (clearing a date removes that mark again), so jadwal and input stay in sync.
 */
class InspeksiP0P5Controller extends Controller
{
    public const CODES = ['N', 'T'];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(self::canView($user), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', $request->integer('unit_id')) ?? $units->first();
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = max(1, min(12, $request->integer('month') ?: $now->month));
        $year = $request->integer('year') ?: $now->year;

        $machines = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $jadwal = HarJadwalP0P5::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->get()->keyBy('machine_id');
        $inspections = HarInspeksiP0P5::query()
            ->where('unit_id', $unit->id)
            ->whereYear('inspection_date', $year)
            ->whereMonth('inspection_date', $month)
            ->get()
            ->groupBy('machine_id');

        $requestedDay = $request->integer('day');
        $machine = $machines->firstWhere('id', $request->integer('machine_id'))
            // A reminder opens the machine planned on that day.
            ?? ($requestedDay > 0 ? $machines->first(fn (Machine $m): bool => self::plannedCode($jadwal->get($m->id), $requestedDay) !== null) : null)
            ?? $machines->first(fn (Machine $m): bool => self::plannedDays($jadwal->get($m->id)) !== [])
            ?? $machines->first();

        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->pluck('date')
            ->map(fn ($date): int => Carbon::parse($date)->day)->all();

        $days = [];
        if ($machine !== null) {
            $plan = $jadwal->get($machine->id);
            /** @var Collection<int, HarInspeksiP0P5> $saved */
            $saved = ($inspections->get($machine->id) ?? collect())->keyBy(fn (HarInspeksiP0P5 $i): int => $i->inspection_date->day);
            $dayNumbers = collect(array_keys(self::plannedDays($plan)))->merge($saved->keys())->unique()->sort()->values();

            foreach ($dayNumbers as $day) {
                $date = Carbon::create($year, $month, $day);
                $inspection = $saved->get($day);
                $days[] = [
                    'day' => $day,
                    'date' => $date->toDateString(),
                    'dow' => $date->locale('id')->isoFormat('ddd'),
                    'is_red' => $date->isWeekend() || in_array($day, $holidays, true),
                    'code' => self::plannedCode($plan, $day) ?? $inspection?->code,
                    'realisasi' => self::cell($plan?->realisasi, $day),
                    'done' => $inspection !== null,
                    'results' => (object) ($inspection?->results ?? []),
                    'mulai' => (string) $inspection?->mulai,
                    'selesai' => (string) $inspection?->selesai,
                    'catatan' => (string) $inspection?->catatan,
                ];
            }
        }

        return Inertia::render('har/input/p0-p5/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'machine_id' => $machine?->id, 'day' => $requestedDay ?: null],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range($now->year - 3, $now->year + 1),
                'machines' => $machines->map(fn (Machine $m): array => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'planned' => count(self::plannedDays($jadwal->get($m->id))),
                    'done' => ($inspections->get($m->id) ?? collect())->count(),
                ])->all(),
            ],
            'items' => HarP0P5Items::forUnit($unit),
            'days' => $days,
            'can_write' => self::canWrite($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(self::canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'machine_id' => ['required', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'days' => ['array'],
            'days.*.day' => ['required', 'integer', 'between:1,31'],
            'days.*.results' => ['nullable', 'array'],
            'days.*.mulai' => ['nullable', 'date_format:H:i'],
            'days.*.selesai' => ['nullable', 'date_format:H:i'],
            'days.*.catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'days.*.mulai.date_format' => 'Jam mulai harus berformat JJ:MM.',
            'days.*.selesai.date_format' => 'Jam selesai harus berformat JJ:MM.',
        ]);

        $unit = Unit::query()->findOrFail($validated['unit_id']);
        abort_unless($user->canAccessUnit($unit), 403);
        $machine = Machine::query()->where('unit_id', $unit->id)->find($validated['machine_id']);
        if ($machine === null) {
            return back()->withErrors(['machine_id' => 'Pilih mesin dari unit ini.']);
        }

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $items = HarP0P5Items::forUnit($unit);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        DB::transaction(function () use ($validated, $unit, $machine, $month, $year, $items, $daysInMonth, $user): void {
            $plan = HarJadwalP0P5::query()->where('unit_id', $unit->id)->where('machine_id', $machine->id)
                ->where('year', $year)->where('month', $month)->lockForUpdate()->first();
            $realisasi = (array) ($plan?->realisasi ?? []);

            foreach ($validated['days'] ?? [] as $entry) {
                $day = (int) $entry['day'];
                if ($day > $daysInMonth) {
                    continue;
                }

                $date = Carbon::create($year, $month, $day)->toDateString();
                $existing = HarInspeksiP0P5::query()->where('machine_id', $machine->id)->whereDate('inspection_date', $date)->first();
                $code = self::plannedCode($plan, $day) ?? $existing?->code;
                if ($code === null) {
                    // Only dates planned in the Jadwal P0 - P5 are checked.
                    continue;
                }

                $results = collect($entry['results'] ?? [])
                    ->filter(fn ($value, $item): bool => in_array($item, $items, true) && in_array($value, self::CODES, true))
                    ->all();
                $catatan = trim((string) ($entry['catatan'] ?? ''));
                $mulai = ($entry['mulai'] ?? null) ?: null;
                $selesai = ($entry['selesai'] ?? null) ?: null;

                if ($results === [] && $catatan === '' && $mulai === null && $selesai === null) {
                    if ($existing !== null) {
                        $existing->delete();
                        // Clearing the check removes the realisasi it put there.
                        if (self::cell($realisasi, $day) === $existing->code) {
                            unset($realisasi[$day], $realisasi[(string) $day]);
                        }
                    }

                    continue;
                }

                HarInspeksiP0P5::query()->updateOrCreate(
                    ['machine_id' => $machine->id, 'inspection_date' => $date],
                    [
                        'unit_id' => $unit->id,
                        'code' => $code,
                        'results' => $results,
                        'mulai' => $mulai,
                        'selesai' => $selesai,
                        'catatan' => $catatan !== '' ? $catatan : null,
                        'inspected_by' => $user->id,
                    ],
                );

                // Realisasi follows the rencana; a realisasi entered by hand on the jadwal is kept.
                if (self::cell($realisasi, $day) === null) {
                    $realisasi[(string) $day] = $code;
                }
            }

            if ($plan !== null && $realisasi !== (array) ($plan->realisasi ?? [])) {
                $plan->update(['realisasi' => $realisasi]);
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan Pemeriksaan P0 - P5 {$machine->name} {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        return back()->with('toast', ['type' => 'success', 'message' => 'Laporan P0 - P5 disimpan; realisasi jadwal diperbarui.']);
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless(self::canView($user) || $user->hasPermissionTo(PermissionName::HarLaporanView), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);
        $machine = Machine::query()->where('unit_id', $unit->id)->findOrFail($request->integer('machine_id'));
        $month = max(1, min(12, $request->integer('month') ?: Carbon::now()->month));
        $year = $request->integer('year') ?: Carbon::now()->year;

        [$view, $data] = $this->pdfView($unit, $machine, $month, $year);

        return Pdf::loadView($view, $data)->setPaper('a4', 'landscape')
            ->download('Job_Card_P0_P5_'.str_replace([' ', '#', '/'], '_', $machine->name)."_{$month}_{$year}.pdf");
    }

    /**
     * The Job Card Pemeliharaan (P0 - P5) of one machine & month — also a
     * source of the Laporan Pemeliharaan ({@see HarDocumentBuilder}).
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, Machine $machine, int $month, int $year, bool $inlineQr = true): array
    {
        $plan = HarJadwalP0P5::query()->where('unit_id', $unit->id)->where('machine_id', $machine->id)
            ->where('year', $year)->where('month', $month)->first();
        $inspections = HarInspeksiP0P5::query()->where('machine_id', $machine->id)
            ->whereYear('inspection_date', $year)->whereMonth('inspection_date', $month)
            ->orderBy('inspection_date')->get()
            ->keyBy(fn (HarInspeksiP0P5 $i): int => $i->inspection_date->day);
        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->pluck('date')
            ->map(fn ($date): int => Carbon::parse($date)->day)->all();

        $days = [];
        foreach (range(1, Carbon::create($year, $month, 1)->daysInMonth) as $day) {
            $date = Carbon::create($year, $month, $day);
            $days[] = [
                'day' => $day,
                'is_red' => $date->isWeekend() || in_array($day, $holidays, true),
                'planned' => self::plannedCode($plan, $day),
            ];
        }

        return ['har.input.p0-p5-pdf', [
            'unit' => $unit,
            'machine' => $machine,
            'monthLabel' => JadwalPdf::monthName($month)." {$year}",
            'items' => HarP0P5Items::forUnit($unit),
            'days' => $days,
            'inspections' => $inspections,
            'pelaksana' => $this->pelaksana($unit),
            'signers' => $this->signers($unit, $inspections, $month, $year, $inlineQr),
            ...JadwalPdf::logos(),
        ]];
    }

    /** The public verification link of a Job Card signer ({@see SignatureVerificationController}). */
    public static function verifyUrl(HarInspeksiP0P5 $inspection, string $role): string
    {
        $ref = "jc{$role}{$inspection->id}";

        return route('signature.verify', ['ref' => $ref, 'token' => app(SignatureQrService::class)->tokenForRef($ref, $inspection->id)]);
    }

    /** Job Card signer roles: ref letter → [caption, jabatan]. */
    public const SIGNER_ROLES = [
        'k' => ['Pelaksana,', EmployeePosition::KoordinatorPemeliharaan],
        'p' => ['Mengetahui,', EmployeePosition::ProjectLeader],
        't' => ['Disetujui,', EmployeePosition::TeamLeaderPemeliharaan],
    ];

    public static function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::HarInputView)
            || $user->hasPermissionTo(PermissionName::HarLapanganPatrolCheckPemeliharaan);
    }

    public static function canWrite(User $user): bool
    {
        return ! $user->isReadOnly() && (
            $user->hasPermissionTo(PermissionName::HarInputWrite)
            || $user->hasPermissionTo(PermissionName::HarLapanganPatrolCheckPemeliharaan)
        );
    }

    /**
     * Tenaga pelaksana: the Koordinator Pemeliharaan first, then the unit's
     * Harmes / Harlist (field accounts of Pemeliharaan).
     *
     * @return list<string>
     */
    private function pelaksana(Unit $unit): array
    {
        $koordinator = app(ReportSignatories::class)->holder($unit, EmployeePosition::KoordinatorPemeliharaan);
        $field = Employee::query()->where('unit_id', $unit->id)->where('is_active', true)->whereNotNull('user_id')
            ->with('user')->orderBy('name')->get()
            ->filter(fn (Employee $e): bool => $e->id !== $koordinator?->id
                && $e->user instanceof User
                && ! $e->user->hasPermissionTo(PermissionName::HarInputWrite)
                && $e->user->hasPermissionTo(PermissionName::HarLapanganPatrolCheckPemeliharaan));

        return collect([$koordinator])->merge($field)->filter()->take(5)
            ->map(fn (Employee $e): string => strtoupper($e->name))->values()->all();
    }

    /**
     * Pelaksana (Koordinator Pemeliharaan), Mengetahui (Project Leader) and
     * Disetujui (TL Pemeliharaan) with the report QR barcode, once the month
     * has a check.
     *
     * @param  Collection<int, HarInspeksiP0P5>  $inspections
     * @return list<array{caption: string, name: string, position: string, mode: string, qr: string|null, verify_url: string|null}>
     */
    private function signers(Unit $unit, Collection $inspections, int $month, int $year, bool $inlineQr = true): array
    {
        $signatories = app(ReportSignatories::class);
        $qr = app(SignatureQrService::class);
        $wfMarks = app(FormulirSignatureService::class)->workflowMarks(ReportModule::Har, $unit, $month, $year, $inlineQr);
        $first = $inspections->first();
        $roleToWf = ['p' => 'project-leader', 't' => 'tl'];

        $signers = [];
        foreach (self::SIGNER_ROLES as $role => [$caption, $position]) {
            $holder = $signatories->holder($unit, $position);
            if ($role === 'k') {
                $url = $first !== null && $holder !== null ? self::verifyUrl($first, $role) : null;
                $signers[] = [
                    'caption' => $caption,
                    'name' => $holder?->name ?? '',
                    'position' => EmployeePosition::signerText($holder?->position ?? $position->value).' '.$unit->name,
                    'mode' => 'qr',
                    'wf_role' => null,
                    'qr' => $url !== null ? ($inlineQr ? $qr->pngDataUri($url) : $qr->qrImageUrlForRef("jc{$role}{$first->id}", (int) $first->id)) : null,
                    'verify_url' => $url,
                ];
            } else {
                $wfRole = $roleToWf[$role];
                $mark = $wfMarks[$wfRole] ?? FormulirSignatureService::unsigned();
                $signers[] = [
                    'caption' => $caption,
                    'name' => $holder?->name ?? '',
                    'position' => EmployeePosition::signerText($holder?->position ?? $position->value).' '.$unit->name,
                    'mode' => $mark['mode'] ?? 'qr',
                    'wf_role' => $wfRole,
                    'qr' => $mark['qr'] ?? null,
                    'verify_url' => $mark['verify_url'] ?? null,
                ];
            }
        }

        return $signers;
    }

    /**
     * The planned days of a jadwal row: day → code.
     *
     * @return array<int, string>
     */
    private static function plannedDays(?HarJadwalP0P5 $plan): array
    {
        $days = [];
        foreach ((array) ($plan?->rencana ?? []) as $day => $code) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '' && is_numeric($day)) {
                $days[(int) $day] = $code;
            }
        }

        return $days;
    }

    private static function plannedCode(?HarJadwalP0P5 $plan, int $day): ?string
    {
        return self::plannedDays($plan)[$day] ?? null;
    }

    private static function cell(mixed $map, int $day): ?string
    {
        $value = is_array($map) ? ($map[$day] ?? $map[(string) $day] ?? null) : null;
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
