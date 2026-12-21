<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\MaintenanceScope;
use App\Enums\PermissionName;
use App\Enums\SchedulePlanType;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\HarJadwalP0P5;
use App\Models\Holiday;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Har\HarP0P5ScheduleSync;
use App\Services\Har\PelumasRealisasiSync;
use App\Services\Notifications\EventNotifier;
use App\Support\JadwalPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Rencana & Realisasi pemeliharaan rutin, pengukuran air
 * and monitoring pelumas (six sheets, one per scope × plan type). Each sheet
 * is a month × machine day matrix stored in maintenance_schedules: the day
 * values (P0–P5 codes for HAR, a "v" mark for air / pelumas), the realised
 * durations (HAR realisasi), the operating hours, a remark and a condition
 * note that replaces the day grid when the machine is out (e.g. gangguan).
 *
 * The har sheets share their P0 - P5 days with the Jadwal / Laporan P0 - P5
 * of Akses 1 ({@see HarP0P5ScheduleSync}); the air and pelumas sheets are also
 * edited as a Jadwal Pemeliharaan (Akses 1, {@see self::jadwal()}) — the same
 * records, so both pages always agree (user, 2026-12-10).
 */
class ScheduleController extends Controller
{
    use AuthorizesFieldInput, RendersReportPdf, ResolvesPengusahaanUl;

    /** Static kop of the six sheets (FMKD-314-10.3.1-A1). */
    private const DOCUMENT = ['number' => 'FMKD-314-10.3.1-A1', 'revision' => '01', 'date' => '31 JULI 2024'];

    /** The Tugas Hari Ini reminders of the Air / Pelumas jadwal (user, 2026-12-10). */
    private const REMINDERS = ['air' => 'har:pengukuran-air', 'pelumas' => 'har:monitoring-pelumas'];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
    ) {}

    /** Jadwal Pemeliharaan pages of one scope: titles of the Akses 1 sheets. */
    private const JADWAL = [
        'air' => ['title' => 'Jadwal Pengukuran Kualitas Air', 'description' => 'Rencana & realisasi pengukuran kualitas air per mesin — sinkron dengan Rencana & Realisasi Pengukuran Air di Input Pemeliharaan (Pengusahaan).'],
        'pelumas' => ['title' => 'Jadwal Monitoring Pelumas', 'description' => 'Rencana & realisasi monitoring kualitas pelumas per mesin — sinkron dengan Rencana & Realisasi Monitoring Pelumas di Input Pemeliharaan (Pengusahaan); realisasi otomatis tercentang dari tanggal uji Formulir PdM Pengukuran Kualitas Pelumas.'],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        return Inertia::render('pengusahaan/har/rencana-realisasi/index', $this->pageProps($request, $this->canWrite($user), ulMode: true));
    }

    /** Title, heading and colour of each sheet, as on the page (SCOPE_STYLE). */
    private const SHEETS = [
        'har' => ['title' => 'PEMELIHARAAN RUTIN BULAN', 'heading' => 'JENIS HAR', 'colour' => '#92d050', 'name' => 'HAR'],
        'air' => ['title' => 'PENGUKURAN AIR BULAN', 'heading' => 'TANGGAL PENGUKURAN KUALITAS AIR', 'colour' => '#5b9bd5', 'name' => 'Air'],
        'pelumas' => ['title' => 'MONITORING PELUMAS', 'heading' => 'TANGGAL PENGUKURAN KUALITAS PELUMAS', 'colour' => '#ffc000', 'name' => 'Pelumas'],
    ];

    /** The six sheets in page order, one page each; `scope` / `plan` print one. */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $props = $this->pageProps($request, canWrite: false, ulMode: true);
        ['month' => $month, 'year' => $year] = $props['filters'];
        $monthName = JadwalPdf::monthName($month);
        $sheets = [];

        foreach (self::SHEETS as $scope => $sheet) {
            foreach ($scope === 'har' ? ['realisasi', 'rencana'] : ['rencana', 'realisasi'] as $plan) {
                if (in_array($request->query('scope'), [null, $scope], true) && in_array($request->query('plan'), [null, $plan], true)) {
                    $sheets[] = [
                        'scope' => $scope,
                        'plan' => $plan,
                        'name' => ucfirst($plan).' '.$sheet['name'],
                        'title' => strtoupper($plan)." {$sheet['title']} {$monthName} {$year}",
                        'heading' => $sheet['heading'],
                        'colour' => $sheet['colour'],
                        'rows' => $props['scopes'][$scope] ?? [],
                    ];
                }
            }
        }

        abort_if($sheets === [], 404);

        return $this->streamReportPdf($request, 'har.pengusahaan.rencana-realisasi-pdf', [
            'sheets' => $sheets,
            'days' => $props['days'],
            'monthName' => $monthName,
            'year' => $year,
            'unitLabel' => $props['unit_label'],
            'document' => self::DOCUMENT,
            ...JadwalPdf::harLogos(),
        ], sprintf('Rencana_Realisasi_%s_%02d_%d.pdf', str_replace(' ', '_', $props['unit_label']), $month, $year), 'landscape');
    }

    /**
     * Jadwal Pengukuran Kualitas Air / Jadwal Monitoring Pelumas (Jadwal
     * Pemeliharaan, Akses 1): the air or pelumas rencana & realisasi sheets
     * only. Not a source of the Laporan Project Pemeliharaan — the Laporan
     * Pengusahaan already holds them.
     */
    public function jadwal(Request $request, string $scope): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputView) || $user->hasPermissionTo(PermissionName::HarLaporanView), 403);
        abort_unless(isset(self::JADWAL[$scope]), 404);

        return Inertia::render($scope === 'air' ? 'har/jadwal/pengukuran-air/index' : 'har/jadwal/monitoring-pelumas/index', [
            ...$this->pageProps($request, $user->hasPermissionTo(PermissionName::HarInputWrite), ulMode: false),
            'jadwal' => ['scope' => $scope, ...self::JADWAL[$scope]],
        ]);
    }

    /** Saves the sheets of one Jadwal Pemeliharaan scope (air or pelumas). */
    public function storeJadwal(Request $request, string $scope): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputWrite), 403);
        abort_unless(isset(self::JADWAL[$scope]), 404);

        $request->validate(['sheets.*.scope' => ['required', Rule::in([$scope])]]);

        return $this->save($request, self::JADWAL[$scope]['title'], ulMode: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function pageProps(Request $request, bool $canWrite, bool $ulMode = false): array
    {
        $user = $request->user();
        if ($ulMode) {
            [$unit, $ulOptions, $ulLabel, $unitIds] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);
            $unitOptions = $ulOptions->all();
            $unitLabel = strtoupper($ulLabel);
        } else {
            $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']);
            abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

            $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
            $unitIds = [$unit->id];
            $unitOptions = $units->all();
            $unitLabel = 'UL'.strtoupper($unit->name);
        }

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);

        $machines = Machine::query()
            ->whereIn('unit_id', $unitIds)
            ->where('is_active', true)
            ->orderBy('unit_id')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'serial_number']);

        $stored = MaintenanceSchedule::query()
            ->whereIn('unit_id', $unitIds)->where('year', $year)->where('month', $month)
            ->get()
            ->groupBy(fn (MaintenanceSchedule $s): string => $s->scope->value);
        // The P0 - P5 days are pulled initially from Jadwal / Laporan P0 - P5 when Pengusahaan has no saved override yet.
        $p0p5 = HarJadwalP0P5::query()->whereIn('unit_id', $unitIds)->where('year', $year)->where('month', $month)->get()->keyBy('machine_id');
        // Realisasi Monitoring Pelumas also marks the Formulir PdM Pengukuran Kualitas Pelumas test dates.
        $lubeTests = PelumasRealisasiSync::testDays($unitIds, $year, $month);

        $scopes = collect(MaintenanceScope::cases())->mapWithKeys(fn (MaintenanceScope $scope): array => [
            $scope->value => $machines->map(function (Machine $machine) use ($stored, $scope, $p0p5, $lubeTests, $ulMode): array {
                $records = ($stored->get($scope->value) ?? collect())->where('engine_id', $machine->id);
                $jadwal = $scope === MaintenanceScope::Har ? $p0p5->get($machine->id) : null;

                return [
                    'engine_id' => $machine->id,
                    'name' => $machine->name,
                    'type' => $machine->type,
                    'serial_number' => $machine->serial_number,
                    ...collect(SchedulePlanType::cases())->mapWithKeys(fn (SchedulePlanType $plan): array => [
                        $plan->value => $this->sheet(
                            $records->firstWhere('plan_type', $plan),
                            $jadwal,
                            $plan,
                            $scope === MaintenanceScope::Pelumas && $plan === SchedulePlanType::Realisasi ? ($lubeTests[$machine->id] ?? []) : [],
                            $ulMode,
                        ),
                    ])->all(),
                ];
            })->values()->all(),
        ])->all();

        return [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'unit_label' => $unitLabel,
            'days' => $this->days($year, $month),
            'scopes' => $scopes,
            'document' => self::DOCUMENT,
            'options' => [
                'units' => $unitOptions,
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'can_write' => $canWrite,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canWrite($request->user()), 403);

        return $this->save($request, 'rencana & realisasi pemeliharaan', ulMode: true);
    }

    private function save(Request $request, string $label, bool $ulMode = false): RedirectResponse
    {
        $user = $request->user();
        if ($ulMode) {
            [$unit, , $displayLabel, $unitIds] = $this->resolvePengusahaanUl($request, $user, requireParam: true);
        } else {
            $unit = Unit::query()->findOrFail($request->integer('unit_id'));
            abort_unless($user->canAccessUnit($unit), 403);
            $displayLabel = $unit->name;
            $unitIds = [$unit->id];
        }

        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'sheets' => ['present', 'array'],
            'sheets.*.scope' => ['required', new Enum(MaintenanceScope::class)],
            'sheets.*.plan_type' => ['required', new Enum(SchedulePlanType::class)],
            'sheets.*.rows' => ['present', 'array'],
            'sheets.*.rows.*.engine_id' => ['required', 'integer', Rule::exists('machines', 'id')->whereIn('unit_id', $unitIds)],
            'sheets.*.rows.*.days' => ['nullable', 'array'],
            'sheets.*.rows.*.durasi' => ['nullable', 'array'],
            'sheets.*.rows.*.jam_operasi' => ['nullable', 'string', 'max:50'],
            'sheets.*.rows.*.keterangan' => ['nullable', 'string', 'max:2000'],
            'sheets.*.rows.*.status_note' => ['nullable', 'string', 'max:255'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $engineIds = collect($validated['sheets'])
            ->flatMap(fn (array $sheet): array => array_column($sheet['rows'], 'engine_id'))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();
        $machineUnitIds = Machine::query()->whereIn('id', $engineIds)->pluck('unit_id', 'id');

        $affectedUnits = $ulMode
            ? Unit::query()->whereIn('id', $machineUnitIds->values()->unique()->all() ?: [$unit->id])->get()
            : collect([$unit]);

        $reminderKeys = collect($validated['sheets'])->pluck('scope')->unique()
            ->map(fn (string $scope): ?string => self::REMINDERS[$scope] ?? null)->filter()->values();
        $before = $affectedUnits->mapWithKeys(fn (Unit $targetUnit): array => [
            $targetUnit->id => $reminderKeys->mapWithKeys(fn (string $key): array => [
                $key => $this->notifier->todayScheduleRecipientKeys($key, $targetUnit->id, $month, $year),
            ])->all(),
        ]);

        DB::transaction(function () use ($validated, $unit, $machineUnitIds, $month, $year, $user): void {
            foreach ($validated['sheets'] as $sheet) {
                foreach ($sheet['rows'] as $row) {
                    $engineId = (int) $row['engine_id'];
                    $targetUnitId = (int) ($machineUnitIds->get($engineId) ?? $unit->id);

                    MaintenanceSchedule::query()->updateOrCreate(
                        [
                            'unit_id' => $targetUnitId, 'year' => $year, 'month' => $month,
                            'engine_id' => $engineId,
                            'scope' => $sheet['scope'], 'plan_type' => $sheet['plan_type'],
                        ],
                        [
                            'schedule_data' => $this->dayValues($row['days'] ?? []),
                            'durasi_data' => $this->dayValues($row['durasi'] ?? []),
                            'jam_operasi' => $this->text($row['jam_operasi'] ?? null),
                            'keterangan' => $this->text($row['keterangan'] ?? null),
                            'status_note' => $this->text($row['status_note'] ?? null),
                            'input_by' => $user->id,
                        ],
                    );
                }
            }
        });

        foreach ($affectedUnits as $targetUnit) {
            foreach ($reminderKeys as $key) {
                $this->notifier->scheduleUpdated($targetUnit, $key, $month, $year, $user, $before->get($targetUnit->id, [])[$key] ?? []);
            }
        }

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan {$label} {$displayLabel} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rencana & realisasi disimpan.']);

        return back();
    }

    /**
     * @param  list<int>  $testDays  Formulir PdM test days added as realisasi (pelumas)
     * @return array{days: object, durasi: object, jam_operasi: string, keterangan: string, status_note: string}
     */
    private function sheet(?MaintenanceSchedule $record, ?HarJadwalP0P5 $jadwal = null, ?SchedulePlanType $plan = null, array $testDays = [], bool $ulMode = false): array
    {
        $days = $record?->schedule_data ?? [];
        $durasi = $record?->durasi_data ?? [];

        if ($record === null && $jadwal !== null) {
            $days = HarP0P5ScheduleSync::days($plan === SchedulePlanType::Rencana ? $jadwal->rencana : $jadwal->realisasi);
            $durasi = $plan === SchedulePlanType::Realisasi ? HarP0P5ScheduleSync::days($jadwal->durasi) : [];
        }

        if (! $ulMode || $record === null) {
            $days = PelumasRealisasiSync::merge($days, $testDays);
        }

        return [
            'days' => (object) $days,
            'durasi' => (object) $durasi,
            'jam_operasi' => (string) ($record?->jam_operasi ?? ''),
            'keterangan' => (string) ($record?->keterangan ?? ''),
            'status_note' => (string) ($record?->status_note ?? ''),
        ];
    }

    /**
     * Day map without blanks, e.g. ['3' => 'P1'].
     *
     * @param  array<int|string, mixed>  $values
     * @return array<string, string>
     */
    private function dayValues(array $values): array
    {
        return collect($values)
            ->filter(fn ($value): bool => $value !== null && trim((string) $value) !== '')
            ->mapWithKeys(fn ($value, $day): array => [(string) $day => trim((string) $value)])
            ->all();
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Days of the month; weekends and national holidays are red.
     *
     * @return list<array{day: int, dow: string, is_red: bool, holiday: string|null}>
     */
    private function days(int $year, int $month): array
    {
        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->get(['date', 'description']);

        return collect(range(1, (int) Carbon::create($year, $month, 1)->daysInMonth))
            ->map(function (int $day) use ($year, $month, $holidays): array {
                $date = Carbon::create($year, $month, $day);
                $holiday = $holidays->first(fn (Holiday $h): bool => Carbon::parse($h->date)->day === $day);

                return [
                    'day' => $day,
                    'dow' => $date->locale('id')->isoFormat('dd'),
                    'is_red' => $date->isWeekend() || $holiday !== null,
                    'holiday' => $holiday?->description,
                ];
            })
            ->all();
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarPengusahaanView, PermissionName::HarLapanganSchedule);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarPengusahaanWrite, PermissionName::HarLapanganSchedule);
    }
}
