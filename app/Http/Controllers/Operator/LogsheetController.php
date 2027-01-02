<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Concerns\ListsByMonth;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorUnitLogsheet;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Services\ActivityLogger;
use App\Services\Operasi\LogsheetAggregator;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operator\LogsheetCorrectionMode;
use App\Services\Operator\LogsheetDailyReview;
use App\Services\Operator\LogsheetExportBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operator logsheet — the field-data-entry layer of the standalone OPERATOR
 * module (no longer part of OPERASI). One sheet per machine per day: the
 * operator fills one time slot at a time through a simple "Create" modal, each
 * save landing on that hour for that machine. TL Operasi & Manager view
 * read-only. Parameters come from the {@see LogsheetParameter} master (never
 * hardcoded); time slots are values, not a fixed 24 rows.
 *
 * Parameters & slots follow the machine's {@see LogsheetTemplate} (jenis mesin,
 * user 2026-11-21): PLTD Poasia (Mirrlees) and Containerized (Cummins) differ.
 *
 * With `gabungan` the request is about the one sheet of the whole unit (user,
 * 2027-01-01: Beban Mesin dan Penyulang PLTD Langara): `$engine` is then the
 * stand-in of {@see LogsheetTemplate::unitSubject()} and has no status mesin.
 *
 * The OPERASI module may later aggregate these readings into its daily engine
 * reports via {@see LogsheetAggregator} — that hook is
 * prepared but intentionally not wired.
 */
class LogsheetController extends Controller
{
    use ListsByMonth;

    /** @var list<string> */
    private const SHIFTS = ['A', 'B', 'C', 'D'];

    /**
     * A reading hour stays open this many minutes after its time (WITA), then
     * locks (user, 2026-12-02): e.g. the 05:00 reading can be filled until 06:30.
     */
    public const LOCK_AFTER_MINUTES = 90;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LogsheetExportBuilder $exportBuilder,
        private readonly LogsheetDailyReview $dailyReview,
        private readonly LogsheetMachineHours $machineHours,
        private readonly LogsheetCorrectionMode $correctionMode,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorLogsheetView), 403);

        $units = Unit::query()
            ->visibleTo($user)
            ->with('serviceUnit:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'service_unit_id', 'tl_structure']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $logDate = ($request->date('log_date') ?? Carbon::now('Asia/Makassar'))->toDateString();
        $reviewMode = $this->reviews($user);
        $listedMonth = $this->listedMonth($request, 'log_date', 'engine_id');
        if ($listedMonth !== null && $request->filled('bulan')) {
            $logDate = min($logDate, Carbon::parse($listedMonth.'-01')->endOfMonth()->toDateString());
            $logDate = max($logDate, $listedMonth.'-01');
        }
        $tlUlMode = $this->isTlUlMode($user);

        if ($tlUlMode) {
            $serviceUnits = $units
                ->pluck('serviceUnit')
                ->filter()
                ->unique('id')
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            $requestedSuId = (int) $request->integer('service_unit_id');
            $activeServiceUnit = $requestedSuId > 0
                ? ($serviceUnits->firstWhere('id', $requestedSuId) ?? $serviceUnits->first())
                : ($units->firstWhere('id', (int) $request->integer('unit_id'))?->serviceUnit ?? $serviceUnits->first());

            $scopeUnits = $activeServiceUnit !== null
                ? $units->where('service_unit_id', $activeServiceUnit->id)->values()
                : $units->values();

            if ($scopeUnits->isEmpty()) {
                $scopeUnits = $units->values();
            }

            $unitNamesById = $scopeUnits->pluck('name', 'id')->all();

            $machines = Machine::query()
                ->whereIn('unit_id', $scopeUnits->pluck('id')->all())
                ->where('is_active', true)
                ->get(['id', 'unit_id', 'name', 'logsheet_template_id'])
                ->sort(function (Machine $a, Machine $b) use ($unitNamesById): int {
                    $unitCmp = strcasecmp((string) ($unitNamesById[$a->unit_id] ?? ''), (string) ($unitNamesById[$b->unit_id] ?? ''));

                    return $unitCmp !== 0 ? $unitCmp : strcasecmp($a->name, $b->name);
                })
                ->values();

            // A link to one unit's day (e.g. from Persetujuan) opens a mesin of that unit.
            $requested = $machines->where('unit_id', (int) $request->integer('unit_id'))->values();
            $candidates = $requested->isNotEmpty() ? $requested : $machines;
            $engine = $machines->firstWhere('id', (int) $request->integer('engine_id'))
                ?? $this->firstRunning($candidates, $logDate)
                ?? $candidates->first();
            $unit = $engine !== null
                ? ($scopeUnits->firstWhere('id', $engine->unit_id) ?? $scopeUnits->first())
                : $scopeUnits->first();

            $ulScope = [
                'enabled' => true,
                'service_unit_id' => $activeServiceUnit?->id,
                'name' => $activeServiceUnit?->name ?? $unit->name,
                'service_units' => $serviceUnits->isNotEmpty()
                    ? $serviceUnits->map(fn ($su): array => ['id' => $su->id, 'name' => $su->name])->values()->all()
                    : [['id' => 0, 'name' => $unit->name]],
            ];
            $overviewUnits = $scopeUnits;
        } else {
            $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
            $machines = Machine::query()
                ->where('unit_id', $unit->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'unit_id', 'name', 'logsheet_template_id']);
            $engine = $machines->firstWhere('id', (int) $request->integer('engine_id'))
                ?? $this->firstRunning($machines, $logDate)
                ?? $machines->first();
            $unitNamesById = [$unit->id => $unit->name];
            $ulScope = null;
            $overviewUnits = $unit;
        }

        $machineId = $engine?->id;
        $unitTemplate = LogsheetTemplate::forUnit($unit->id);
        $unitSheetOpen = $unitTemplate !== null && $request->boolean('gabungan');
        if ($unitSheetOpen) {
            $engine = $unitTemplate->unitSubject();
        }

        $template = LogsheetTemplate::forMachine($engine);
        // The active lembar (sheet) of the form: PLTD Poasia has several, each with its own interval.
        $activeSheet = $template?->sheet($request->string('lembar')->toString() ?: null);
        $lembar = $activeSheet['key'] ?? null;
        $slots = $this->slotsOf($engine, $lembar);
        [$parameters, $logsheet, $rows] = $this->sheet($engine, $logDate, $lembar);

        // A reviewer reads every lembar of the mesin under each other until one is picked (user, 2027-01-01).
        $allSheets = $reviewMode && ! $unitSheetOpen && $template !== null && ! $request->filled('lembar') && count($template->sheetList()) > 1;

        $isSubmitted = $logsheet?->status === LogsheetStatus::Submitted;
        $machineStatus = $this->statusOn($engine?->exists ? $engine->id : null, $logDate, $logsheet);
        $operatorRegu = $this->reguOf($user, $logDate, $unit->id);
        $monthTable = $listedMonth !== null || $reviewMode
            ? $this->dailyReview->monthlyOverview($overviewUnits, $logDate, $machines, $user, withEmptyDays: $listedMonth !== null)
            : null;

        return Inertia::render('operator/logsheet/index', [
            'filters' => ['unit_id' => $unit->id, 'engine_id' => $machineId, 'log_date' => $logDate, 'lembar' => $lembar, ...($unitSheetOpen ? ['gabungan' => 1] : [])],
            // The one sheet for all mesin of the unit, offered next to the logsheets per mesin; null = the unit has none.
            'unit_sheet' => $unitTemplate === null ? null : $this->unitSheet($unitTemplate, $unit, $logDate, $unitSheetOpen),
            // Daily review marks — Koordinator Operasi, then TL Operasi — and whether this account can mark it now (user, 2026-12-11).
            'daily_review' => $this->dailyReview->status($unit, $logDate, $user),
            // A sheet of the whole unit has no kWh meter.
            'stats' => match (true) {
                $engine === null => [],
                $allSheets => $this->dayStats($this->templateParameters($template), $logsheet, $this->templateSlots($template)->count()),
                default => array_slice($this->dayStats($parameters, $logsheet, count($slots)), 0, $unitSheetOpen ? 3 : null),
            },
            'header' => [
                // The saved shift on the sheet, plus the signed-in operator's own regu from Jadwal Shift.
                'shift' => $logsheet?->shift ?? $operatorRegu,
                'operator_shift' => $operatorRegu,
                'status' => ($logsheet?->status ?? LogsheetStatus::Draft)->value,
                'input_by_name' => $logsheet?->operator_name ?: $logsheet?->inputBy?->name,
                'updated_at' => $logsheet?->updated_at?->timezone('Asia/Makassar')->format('d/m/Y H:i'),
            ],
            'parameters' => $parameters->map(fn (LogsheetParameter $p): array => [
                ...$this->parameterRow($p),
                'sum_of' => $unitSheetOpen ? $this->summedBy($p, $parameters) : [],
            ])->all(),
            'template' => $template === null ? null : ['id' => $template->id, 'name' => $template->name, 'is_default' => $template->is_default, 'flat_head' => $template->hasFlatHead()],
            // The template's lembar (only shown when there is more than one) and the active one.
            'sheets' => $template === null ? [] : array_map(fn (array $sheet): array => [
                'key' => $sheet['key'], 'name' => $sheet['name'], 'interval' => $sheet['interval'], 'summary' => $sheet['summary'], 'min_max' => $sheet['min_max'],
                // Status mesin besides OPS in which this lembar is still filled (user, 2026-12-11: CCR 2 while RSH).
                'fill_statuses' => $sheet['fill_statuses'],
                // Hours filled / due today — the phone shows them on the lembar cards.
                'filled' => $this->filledSlots($template, $sheet, $logsheet),
                'total' => count($sheet['slots']),
            ], $template->sheetList()),
            // The phone first asks which lembar (interval) to fill when the form has several.
            'lembar_dipilih' => $request->filled('lembar'),
            'active_sheet' => $activeSheet === null ? null : ['key' => $activeSheet['key'], 'name' => $activeSheet['name'], 'interval' => $activeSheet['interval'], 'summary' => $activeSheet['summary'], 'min_max' => $activeSheet['min_max'], 'always_open' => $activeSheet['always_open'], 'fill_statuses' => $activeSheet['fill_statuses']],
            'rows' => $rows,
            'review_sheets' => $allSheets ? $this->reviewSheets($template, $engine, $logsheet, $logDate) : [],
            'slots' => $slots,
            // Hours already past (+ LOCK_AFTER_MINUTES): shown read-only and refused on save.
            // The hours whose time is over — shown locked to everyone; a corrector
            // opens them with "Buka Akses Koreksi" (user, 2026-12-05).
            // A lembar marked always_open (Logsheet CBM PLTD Langara) never locks.
            'locked_slots' => ($activeSheet['always_open'] ?? false) ? [] : $this->pastSlots($logDate, $slots),
            'lock_after_minutes' => self::LOCK_AFTER_MINUTES,
            'shifts' => self::SHIFTS,
            'options' => [
                'units' => $units->all(),
                'machines' => $machines->map(fn (Machine $m): array => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'unit_id' => $m->unit_id,
                    'unit_name' => $unitNamesById[$m->unit_id] ?? null,
                ])->all(),
            ],
            // Status mesin (user, 2026-12-02): one status per machine per day for every lembar;
            // readings are only filled while OPS. can_write stays the permission, the page locks the rest.
            'machine_status' => [
                // A day not marked yet keeps the last status entered (user, 2026-12-23).
                'code' => $machineStatus['status']->value,
                'label' => $machineStatus['status']->label(),
                'note' => $machineStatus['note'],
                'options' => MachineStatus::options(),
            ],
            // Status mesin per jam (user, 2026-12-09): picked on every save, the source of Jam Pembangkit.
            'slot_statuses' => (object) ($logsheet?->slot_statuses ?? []),
            // The status in effect at each reading hour (user, 2026-12-21): an empty hour of a
            // machine not running shows its status, and the corrector re-marks hours left wrong.
            'slot_status_at' => (object) $this->statusPerSlot($engine, $logsheet, $logDate, $slots),
            // Langkah 1: the status of every machine that day, the last one entered while the day has
            // none (user, 2026-12-23) — null = never marked. Only then does an operator opening today's
            // (or a later) logsheet have to pick first. Reviewers skip Langkah 1.
            'machine_statuses' => $this->machineStatuses($machines, $logDate, $unitNamesById, $reviewMode),
            'review_mode' => $reviewMode,
            'ul_scope' => $ulScope,
            'review_table' => $reviewMode ? $monthTable : null,
            // The desktop first shows the month's list, a row opens its day (user, 2026-12-23); null = this day's sheet.
            'month_list' => $listedMonth === null ? null : ['bulan' => $listedMonth, 'table' => $monthTable],
            'status_required' => ! $reviewMode && $this->writes($user) && $logDate >= Carbon::now('Asia/Makassar')->toDateString(),
            // The operator can always edit the sheet; TL/Manager never write.
            'can_write' => $this->writes($user),
            // TL & Project Leader may open locked hours to correct them.
            'can_correct' => $this->corrects($user),
            // Opened by the Super Admin for every unit (user, 2026-12-24): operators correct locked hours too.
            'correction_mode' => [...$this->correctionMode->state(), 'can_toggle' => $user->isSuperAdmin()],
            'is_submitted' => $isSubmitted,
        ]);
    }

    /**
     * Save one time slot's readings for the machine/day (create or overwrite that
     * hour). Sending all-empty values clears the hour.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->writes($user), 403);

        [$unit, $engine] = $this->resolveTarget($request);

        $lembar = $this->lembarOf($request, $engine);
        $parameters = $this->parametersOf($engine, $lembar);
        $validated = $request->validate([
            'log_date' => ['required', 'date'],
            'shift' => ['nullable', Rule::in(self::SHIFTS)],
            'time_slot' => ['required', Rule::in($this->slotsOf($engine, $lembar))],
            'values' => ['array'],
            'values.*' => ['nullable', 'max:60'],
            'machine_status' => ['nullable', Rule::enum(MachineStatus::class)],
            'machine_status_note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->checkValues($validated['values'] ?? [], $parameters, 'values');
        // The status picked for the hour; a client that sends none saves as before (only while OPS).
        $explicitSlotStatus = $engine->exists && isset($validated['machine_status']) ? MachineStatus::from($validated['machine_status']) : null;
        $slotStatus = $explicitSlotStatus;
        $sheetDef = $this->sheetDefOf($engine, $lembar);
        if ($slotStatus === null) {
            // A lembar filled outside OPS (CCR 2 while RSH) keeps the day's status instead of marking OPS.
            $slotStatus = $this->ensureOperating($engine, $validated['log_date'], $sheetDef);
        }
        if (! ($sheetDef['always_open'] ?? false) && in_array($validated['time_slot'], $this->lockedSlots($validated['log_date'], [$validated['time_slot']], $user), true)) {
            throw ValidationException::withMessages(['time_slot' => "Jam {$validated['time_slot']} sudah lewat, tidak bisa diisi lagi."]);
        }

        $logDate = Carbon::parse($validated['log_date'])->toDateString();
        $logsheet = $this->findOrNewSheet($engine, $logDate);
        $operatorRegu = $this->reguOf($user, $logDate, $unit->id);
        $resolvedSlotStatus = $slotStatus ?? MachineStatus::Ops;
        $preserveDayStatus = ! $resolvedSlotStatus->allowsReadings()
            && ($explicitSlotStatus === null || ($logsheet->exists && $logsheet->currentMachineStatus() === $resolvedSlotStatus))
            ? $resolvedSlotStatus
            : null;

        DB::transaction(function () use ($logsheet, $validated, $unit, $user, $parameters, $resolvedSlotStatus, $sheetDef, $operatorRegu, $preserveDayStatus): void {
            $logsheet->fill(['unit_id' => $unit->id, 'input_by' => $user->id]);
            if (array_key_exists('shift', $validated) && $validated['shift'] !== null) {
                $logsheet->shift = $validated['shift'];
            } elseif ($operatorRegu !== null) {
                $logsheet->shift = $operatorRegu;
            } elseif (array_key_exists('shift', $validated)) {
                $logsheet->shift = null;
            }
            $this->recordStatuses($logsheet, [$validated['time_slot'] => $resolvedSlotStatus], $validated['machine_status_note'] ?? null, $preserveDayStatus);
            // Also when only its readings change: the dashboard keeps the figures of a month until an input of it is saved.
            $logsheet->touch();

            // A stopped machine has no readings that hour (unless this lembar is filled in that status): what was typed before stays untouched.
            if (LogsheetTemplate::sheetAllows($sheetDef, $resolvedSlotStatus)) {
                // Only this lembar's parameters: another lembar may share the same hour.
                $logsheet->readings()->where('time_slot', $validated['time_slot'])->whereIn('parameter_id', $parameters->pluck('id'))->delete();
                $this->createReadings($logsheet, $validated['time_slot'], $validated['values'] ?? [], $parameters);
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan logsheet {$engine->name} {$logDate} jam {$validated['time_slot']}",
            $logsheet,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Data jam {$validated['time_slot']} disimpan".($slotStatus !== null && ! $slotStatus->allowsReadings() ? " (status {$slotStatus->value})." : '.')]);

        return back();
    }

    /**
     * The desktop sheet saved like a spreadsheet: every hour the operator
     * changed (`sheet` = time slot => parameter key => value) in one save.
     * Each sent hour replaces that hour's readings; other hours stay as they are.
     */
    public function storeSheet(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->writes($user), 403);

        [$unit, $engine] = $this->resolveTarget($request);

        $lembar = $this->lembarOf($request, $engine);
        $templateSlots = $this->slotsOf($engine, $lembar);
        $parameters = $this->parametersOf($engine, $lembar);
        $validated = $request->validate([
            'log_date' => ['required', 'date'],
            'shift' => ['nullable', Rule::in(self::SHIFTS)],
            'sheet' => ['required', 'array', 'max:'.count($templateSlots)],
            'sheet.*' => ['array'],
            'sheet.*.*' => ['nullable', 'max:60'],
            'statuses' => ['nullable', 'array'],
            'statuses.*' => ['nullable', Rule::enum(MachineStatus::class)],
        ]);

        $slots = array_map('strval', array_keys($validated['sheet']));
        $unknown = array_diff($slots, $templateSlots);
        abort_if($unknown !== [], 422, 'Jam tidak dikenal.');
        foreach ($validated['sheet'] as $slot => $values) {
            $this->checkValues($values, $parameters, "sheet.{$slot}");
        }
        // The status picked per hour; hours sent without one save as before (only while OPS).
        $statuses = [];
        foreach ($slots as $slot) {
            $code = $engine->exists ? ($validated['statuses'][$slot] ?? null) : null;
            $statuses[$slot] = $code === null ? null : MachineStatus::from($code);
        }
        $sheetDef = $this->sheetDefOf($engine, $lembar);
        $defaultStatus = MachineStatus::Ops;
        if (in_array(null, $statuses, true)) {
            $defaultStatus = $this->ensureOperating($engine, $validated['log_date'], $sheetDef);
        }
        $statuses = array_map(fn (?MachineStatus $status): MachineStatus => $status ?? $defaultStatus, $statuses);
        $locked = ($sheetDef['always_open'] ?? false) ? [] : $this->lockedSlots($validated['log_date'], $slots, $user);
        if ($locked !== []) {
            throw ValidationException::withMessages(['sheet' => 'Jam '.implode(', ', $locked).' sudah lewat, tidak bisa diisi lagi.']);
        }

        $logDate = Carbon::parse($validated['log_date'])->toDateString();
        $logsheet = $this->findOrNewSheet($engine, $logDate);
        $operatorRegu = $this->reguOf($user, $logDate, $unit->id);
        $preserveDayStatus = ! $logsheet->currentMachineStatus()->allowsReadings()
            && $statuses !== []
            && collect($statuses)->every(fn (MachineStatus $status): bool => $status === $logsheet->currentMachineStatus())
            ? $logsheet->currentMachineStatus()
            : null;

        DB::transaction(function () use ($logsheet, $validated, $unit, $user, $parameters, $statuses, $sheetDef, $operatorRegu, $preserveDayStatus): void {
            $logsheet->fill(['unit_id' => $unit->id, 'input_by' => $user->id]);
            if (array_key_exists('shift', $validated) && $validated['shift'] !== null) {
                $logsheet->shift = $validated['shift'];
            } elseif ($operatorRegu !== null) {
                $logsheet->shift = $operatorRegu;
            } elseif (array_key_exists('shift', $validated)) {
                $logsheet->shift = null;
            }
            $this->recordStatuses($logsheet, $statuses, null, $preserveDayStatus);
            $logsheet->touch();

            // Only the hours the machine ran get readings; a stopped hour keeps what was typed before.
            $running = array_map('strval', array_keys(array_filter($statuses, fn (MachineStatus $status): bool => LogsheetTemplate::sheetAllows($sheetDef, $status))));
            $logsheet->readings()->whereIn('time_slot', $running)->whereIn('parameter_id', $parameters->pluck('id'))->delete();
            foreach ($validated['sheet'] as $slot => $values) {
                if (in_array((string) $slot, $running, true)) {
                    $this->createReadings($logsheet, (string) $slot, $values, $parameters);
                }
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan logsheet {$engine->name} {$logDate} jam ".implode(', ', $slots),
            $logsheet,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logsheet tersimpan ('.count($slots).' jam).']);

        return back();
    }

    /**
     * Langkah 1 confirmed at once (user, 2026-12-22): the operator picks the
     * status of every machine first, confirms, and all of them are saved in
     * one request — each exactly as {@see status()} saves one. The phone sends
     * only the machines whose status changed (user, 2026-12-25). A status left
     * as it was keeps its note when none is sent.
     */
    public function statuses(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->writes($user), 403);

        $validated = $request->validate([
            'log_date' => ['required', 'date'],
            'machines' => ['required', 'array', 'min:1', 'max:100'],
            'machines.*.unit_id' => ['required', 'integer'],
            'machines.*.engine_id' => ['required', 'integer', 'distinct'],
            'machines.*.machine_status' => ['required', Rule::enum(MachineStatus::class)],
            'machines.*.machine_status_note' => ['nullable', 'string', 'max:255'],
        ], [
            'machines.required' => 'Pilih status mesin terlebih dahulu.',
        ]);

        $logDate = Carbon::parse($validated['log_date'])->toDateString();
        $targets = [];
        foreach ($validated['machines'] as $row) {
            $unit = Unit::query()->findOrFail((int) $row['unit_id']);
            abort_unless($user->canAccessUnit($unit), 403);
            $engine = Machine::query()->where('unit_id', $unit->id)->findOrFail((int) $row['engine_id']);
            $status = MachineStatus::from($row['machine_status']);
            $current = $this->statusOn($engine->id, $logDate, OperatorLogsheet::query()
                ->where('engine_id', $engine->id)->whereDate('log_date', $logDate)->first());
            $targets[] = [$unit, $engine, $status, $row['machine_status_note'] ?? ($current['status'] === $status ? $current['note'] : null)];
        }

        DB::transaction(function () use ($targets, $user, $logDate): void {
            foreach ($targets as [$unit, $engine, $status, $note]) {
                $this->markStatus($user, $unit, $engine, $logDate, $status, $note);
            }
        });

        $running = collect($targets)->filter(fn (array $target): bool => $target[2]->allowsReadings())->count();
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Status '.count($targets).' mesin tersimpan'.($running > 0 ? " — {$running} mesin OPS siap diisi logsheetnya." : '.'),
        ]);

        return back();
    }

    /**
     * Save one machine's status for the day (also recorded at this minute
     * when the date is today) and log it.
     */
    private function markStatus(User $user, Unit $unit, Machine $engine, string $logDate, MachineStatus $status, ?string $note = null): OperatorLogsheet
    {
        $note = trim((string) $note);
        $logsheet = $this->findOrNewSheet($engine, $logDate);

        // Marked today: the change is also recorded at this minute for Jam Pembangkit.
        $now = Carbon::now('Asia/Makassar');
        if ($now->toDateString() === $logDate) {
            $logsheet->recordSlotStatus($now->format('H:i'), $status);
        }
        $logsheet->fill([
            'unit_id' => $unit->id,
            'engine_id' => $engine->id,
            'machine_status' => $status,
            // The reason belongs to a stop; back to OPS clears it.
            'machine_status_note' => $status->allowsReadings() || $note === '' ? null : $note,
        ]);
        $operatorRegu = $this->reguOf($user, $logDate, $unit->id);
        if (! $logsheet->exists) {
            $logsheet->input_by = $user->id;
            $logsheet->shift = $operatorRegu;
        } elseif ($operatorRegu !== null) {
            $logsheet->input_by = $user->id;
            $logsheet->shift = $operatorRegu;
        }
        $logsheet->save();

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menandai status mesin {$engine->name} {$logDate}: {$status->value} ({$status->label()})",
            $logsheet,
            unit: $unit->id,
        );

        return $logsheet;
    }

    /**
     * Mark the machine's status for the day (OPS / RSH / FO / MO / PO / MB) —
     * one status for every lembar of that machine and date. Readings already
     * typed stay; while the status is not OPS no reading can be saved.
     */
    public function status(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->writes($user), 403);

        [$unit, $engine] = $this->resolveTarget($request);
        abort_unless($engine->exists, 404);
        $validated = $request->validate([
            'log_date' => ['required', 'date'],
            'machine_status' => ['required', Rule::enum(MachineStatus::class)],
            'machine_status_note' => ['nullable', 'string', 'max:255'],
            'silent' => ['nullable', 'boolean'],
        ]);

        $logDate = Carbon::parse($validated['log_date'])->toDateString();
        $status = MachineStatus::from($validated['machine_status']);
        $this->markStatus($user, $unit, $engine, $logDate, $status, $validated['machine_status_note'] ?? null);

        // The Status Mesin list saves one tap at a time and shows the result itself: no toast.
        if ($request->boolean('silent')) {
            return back();
        }

        $fillableNames = [];
        if (! $status->allowsReadings()) {
            $template = LogsheetTemplate::forMachine($engine);
            if ($template !== null) {
                $fillableNames = array_values(array_map(
                    fn (array $s): string => $s['name'],
                    array_filter($template->sheetList(), fn (array $s): bool => LogsheetTemplate::sheetAllows($s, $status)),
                ));
            }
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => match (true) {
                $status->allowsReadings() => "{$engine->name}: OPS — logsheet dibuka.",
                $fillableNames !== [] => "{$engine->name}: {$status->value} ({$status->label()}) — ".implode(', ', $fillableNames).' tetap dapat diisi.',
                default => "{$engine->name}: {$status->value} ({$status->label()}) — input disembunyikan.",
            },
        ]);

        return back();
    }

    /**
     * PDF (A4 landscape) of one machine's logsheet, a merged single-day PDF across
     * all/selected machines, or a multi-day period PDF with an automatic Rekapitulasi page.
     */
    public function pdf(Request $request): HttpResponse
    {
        $unit = $this->resolveExportUnit($request);
        $options = $this->exportBuilder->resolveOptions($request, $unit);
        $dataset = $this->exportBuilder->buildDataset($unit, $options);
        $binary = $this->exportBuilder->renderPdf($unit, $dataset, $options);
        $filename = $dataset['meta']['filename_base'].'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /**
     * JSON dataset for client-side multi-sheet Excel export (1 day all machines or period range).
     */
    public function exportData(Request $request): JsonResponse
    {
        $unit = $this->resolveExportUnit($request);
        $options = $this->exportBuilder->resolveOptions($request, $unit);
        $dataset = $this->exportBuilder->buildDataset($unit, $options);

        return response()->json($this->exportBuilder->toExcelJson($dataset));
    }

    private function resolveExportUnit(Request $request): Unit
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorLogsheetView), 403);

        $unit = $request->filled('unit_id')
            ? Unit::query()->findOrFail($request->integer('unit_id'))
            : Unit::query()->visibleTo($user)->orderBy('name')->firstOrFail();

        abort_unless($user->canAccessUnit($unit), 403);

        return $unit;
    }

    /**
     * The machine's sheet for the day: active parameters, the stored logsheet and
     * one row per time slot with its values keyed p_{parameter id}.
     *
     * @return array{0: Collection<int, LogsheetParameter>, 1: OperatorLogsheet|null, 2: list<array{time_slot: string, values: array<string, string|null>, filled: bool}>}
     */
    private function sheet(?Machine $engine, string $logDate, ?string $lembar = null): array
    {
        $parameters = $this->parametersOf($engine, $lembar);
        $slots = $this->slotsOf($engine, $lembar);

        $logsheet = $engine === null ? null : $this->logsheetsOf($engine)
            ->with(['readings', 'inputBy:id,name'])
            ->whereDate('log_date', $logDate)->first();

        return [$parameters, $logsheet, $this->readingRows($parameters, $slots, $logsheet)];
    }

    /**
     * The hours of a lembar with the value read for each parameter.
     *
     * @param  Collection<int, LogsheetParameter>  $parameters
     * @param  list<string>  $slots
     * @return list<array{time_slot: string, values: array<string, string|null>, filled: bool}>
     */
    private function readingRows(Collection $parameters, array $slots, ?OperatorLogsheet $logsheet): array
    {
        $stored = $logsheet?->readings->groupBy(fn ($r): string => substr((string) $r->time_slot, 0, 5)) ?? collect();

        return collect($slots)->map(function (string $slot) use ($stored, $parameters): array {
            $byParam = ($stored->get($slot) ?? collect())->keyBy('parameter_id');
            $values = [];
            $filled = false;
            foreach ($parameters as $parameter) {
                $reading = $byParam->get($parameter->id);
                $value = $this->trimNumber($reading?->value) ?? $reading?->value_text;
                $values['p_'.$parameter->id] = $value;
                $filled = $filled || ($value !== null);
            }

            return ['time_slot' => $slot, 'values' => $values, 'filled' => $filled];
        })->all();
    }

    /**
     * Every lembar of the mesin with its parameters and readings, for the reviewer.
     *
     * @return list<array<string, mixed>>
     */
    private function reviewSheets(LogsheetTemplate $template, Machine $engine, ?OperatorLogsheet $logsheet, string $logDate): array
    {
        $parameters = $this->templateParameters($template);
        $statusAt = $this->statusPerSlot($engine, $logsheet, $logDate, $this->templateSlots($template)->all());

        $first = $template->sheetList()[0]['key'];

        return array_map(function (array $sheet) use ($first, $parameters, $logsheet, $statusAt): array {
            $own = $parameters->filter(fn (LogsheetParameter $p): bool => ($p->sheet_key ?? $first) === $sheet['key'])->values();

            return [
                'key' => $sheet['key'],
                'name' => $sheet['name'],
                'interval' => $sheet['interval'],
                'summary' => $sheet['summary'],
                'min_max' => $sheet['min_max'],
                'fill_statuses' => $sheet['fill_statuses'],
                'parameters' => $own->map(fn (LogsheetParameter $p): array => $this->parameterRow($p))->all(),
                'rows' => $this->readingRows($own, $sheet['slots'], $logsheet),
                'slot_status_at' => (object) array_intersect_key($statusAt, array_flip($sheet['slots'])),
            ];
        }, $template->sheetList());
    }

    /**
     * The active parameters of every lembar of a template: lembar by lembar, in column order.
     *
     * @return Collection<int, LogsheetParameter>
     */
    private function templateParameters(LogsheetTemplate $template): Collection
    {
        $order = array_flip(array_column($template->sheetList(), 'key'));

        return LogsheetParameter::query()->ofTemplate($template)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->sortBy(fn (LogsheetParameter $p): int => $order[$p->sheet_key ?? ''] ?? 0)
            ->values();
    }

    /**
     * The reading hours of all lembar of a template together.
     *
     * @return Collection<int, string>
     */
    private function templateSlots(LogsheetTemplate $template): Collection
    {
        return collect($template->sheetList())->flatMap(fn (array $sheet): array => $sheet['slots'])->unique()->sort()->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function parameterRow(LogsheetParameter $parameter): array
    {
        return [
            'id' => $parameter->id,
            'name' => $parameter->name,
            'sub_channel' => $parameter->sub_channel,
            'label' => $parameter->label(),
            'unit_of_measure' => $parameter->unit_of_measure,
            'group_label' => $parameter->group_label,
            'input_type' => $parameter->input_type ?: 'number',
            'options' => $parameter->options ?? [],
            'normal_value' => $parameter->normal_value,
            'alarm_value' => $parameter->alarm_value,
            'trip_value' => $parameter->trip_value,
        ];
    }

    /**
     * The active parameters of the machine's logsheet template, in column order.
     *
     * @return Collection<int, LogsheetParameter>
     */
    private function parametersOf(?Machine $engine, ?string $lembar = null): Collection
    {
        $template = LogsheetTemplate::forMachine($engine);

        return LogsheetParameter::query()
            ->when(
                $template === null,
                fn ($q) => $q->ofTemplate(null),
                fn ($q) => $q->ofSheet($template, $template->sheet($lembar)['key']),
            )
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @return list<string>
     */
    private function slotsOf(?Machine $engine, ?string $lembar = null): array
    {
        return LogsheetTemplate::forMachine($engine)?->sheet($lembar)['slots'] ?? LogsheetTemplate::DEFAULT_SLOTS;
    }

    /**
     * The hours of a day whose reading time is over: slot time (WITA, 24:00 =
     * the next midnight) + LOCK_AFTER_MINUTES has passed — none for a corrector
     * (operator.logsheet.correct: Super Admin, TL Operasi, TL Ophar, Project
     * Leader, Koordinator Operasi), who saves after opening them on the page,
     * and none for anyone while the Super Admin holds mode koreksi open.
     *
     * @param  list<string>  $slots
     * @return list<string>
     */
    private function lockedSlots(string $logDate, array $slots, User $user): array
    {
        return $this->corrects($user) || $this->correctionMode->isOpen() ? [] : $this->pastSlots($logDate, $slots);
    }

    /**
     * The hours of a day whose reading time + LOCK_AFTER_MINUTES has passed,
     * whoever looks at them.
     *
     * @param  list<string>  $slots
     * @return list<string>
     */
    private function pastSlots(string $logDate, array $slots): array
    {
        $now = Carbon::now('Asia/Makassar');
        $day = Carbon::parse(Carbon::parse($logDate)->toDateString(), 'Asia/Makassar');

        return array_values(array_filter($slots, function (string $slot) use ($now, $day): bool {
            [$hour, $minute] = array_map('intval', explode(':', $slot));

            return $now->greaterThanOrEqualTo($day->copy()->addHours($hour)->addMinutes($minute + self::LOCK_AFTER_MINUTES));
        }));
    }

    /**
     * Fill the logsheet: the operator (operator.logsheet.write), or a TL /
     * Project Leader correcting it (operator.logsheet.correct).
     */
    private function writes(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperatorLogsheetWrite) || $this->corrects($user);
    }

    /**
     * Review layout (user, 2026-12-09 / 2026-12-14): Super Admin, TL Operasi, TL Ophar,
     * Koordinator Operasi, Project Leader, and view-only roles open the logsheet
     * directly in the table review layout without the operator's Langkah 1 gate.
     */
    private function reviews(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasRole(RoleName::ProjectLeaderOperasi)
            || ! $user->hasPermissionTo(PermissionName::OperatorLogsheetWrite);
    }

    /**
     * Unified UL scope on Logsheet Operator exclusively for TL Operasi and
     * TL Pemeliharaan (not Super Admin, Koordinator, Operator, Project Leader,
     * TL Ophar, or other roles): shows one UL dropdown (no unit dropdown)
     * with machines across all units of the UL ordered seamlessly by unit.
     */
    private function isTlUlMode(User $user): bool
    {
        return ! $user->isSuperAdmin()
            && ($user->hasRole(RoleName::TeamLeaderOperasi) || $user->hasRole(RoleName::TeamLeaderPemeliharaan))
            && ! $user->hasRole(RoleName::TeamLeaderOphar);
    }

    /**
     * Open locked hours (user, 2026-11-24): TL Operasi, TL Ophar, Project Leader,
     * Koordinator Operasi (2026-12-05) — and Super Admin, who holds every permission.
     */
    private function corrects(User $user): bool
    {
        return ! $user->isReadOnly() && $user->hasPermissionTo(PermissionName::OperatorLogsheetCorrect);
    }

    /**
     * How many of a lembar's hours already have a reading.
     *
     * @param  array{key: string, slots: list<string>}  $sheet
     */
    private function filledSlots(LogsheetTemplate $template, array $sheet, ?OperatorLogsheet $logsheet): int
    {
        if ($logsheet === null) {
            return 0;
        }
        $ids = LogsheetParameter::query()->ofSheet($template, $sheet['key'])->pluck('id')->all();

        return $logsheet->readings->toBase()->whereIn('parameter_id', $ids)
            ->map(fn ($r): string => substr((string) $r->time_slot, 0, 5))
            ->unique()->intersect($sheet['slots'])->count();
    }

    /**
     * The lembar (sheet) a request targets — `lembar` — else the template's first one.
     */
    private function lembarOf(Request $request, ?Machine $engine): ?string
    {
        return LogsheetTemplate::forMachine($engine)?->sheet($request->string('lembar')->toString() ?: null)['key'];
    }

    /**
     * Numbers for number parameters (not negative), a listed option for choice ones.
     *
     * @param  array<string, string|null>  $values
     * @param  Collection<int, LogsheetParameter>  $parameters
     */
    private function checkValues(array $values, Collection $parameters, string $prefix): void
    {
        $byId = $parameters->keyBy('id');
        $errors = [];
        foreach ($values as $key => $value) {
            $parameter = $byId->get((int) str_replace('p_', '', (string) $key));
            if ($parameter === null || $value === null || trim((string) $value) === '') {
                continue;
            }
            $raw = trim((string) $value);
            if ($parameter->isNumeric()) {
                $normalized = str_replace(',', '.', $raw);
                if (! is_numeric($normalized)) {
                    $errors["{$prefix}.{$key}"] = 'Isian harus berupa angka.';
                } elseif ((float) $normalized < 0 && ! $this->allowsNegative($parameter)) {
                    $errors["{$prefix}.{$key}"] = 'Isian tidak boleh negatif.';
                }
            } elseif ($parameter->input_type === 'choice' && ! empty($parameter->options) && ! in_array($raw, $parameter->options, true)) {
                $errors["{$prefix}.{$key}"] = 'Pilih salah satu: '.implode(', ', $parameter->options).'.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, string|null>  $values
     * @param  Collection<int, LogsheetParameter>  $parameters
     */
    private function createReadings(OperatorLogsheet $logsheet, string $slot, array $values, Collection $parameters): void
    {
        $byId = $parameters->keyBy('id');
        foreach ($values as $key => $value) {
            $parameter = $byId->get((int) str_replace('p_', '', (string) $key));
            if ($parameter === null || $value === null || trim((string) $value) === '') {
                continue;
            }
            $raw = trim((string) $value);
            $logsheet->readings()->create($parameter->isNumeric()
                ? ['time_slot' => $slot, 'parameter_id' => $parameter->id, 'value' => str_replace(',', '.', $raw)]
                : ['time_slot' => $slot, 'parameter_id' => $parameter->id, 'value_text' => $raw]);
        }
    }

    /**
     * Signed electric power parameters (e.g. CCR 2 feeder kW / kVAR / Aux Trafo)
     * may carry negative values when power flows in reverse or standby.
     */
    private function allowsNegative(LogsheetParameter $parameter): bool
    {
        $unit = strtolower(trim((string) ($parameter->unit_of_measure ?? '')));
        if (in_array($unit, ['kvar', 'mvar'], true)) {
            return true;
        }

        if ($parameter->sheet_key === 'ccr-02') {
            $code = strtoupper((string) $parameter->code);

            return $unit === 'kw'
                || str_contains($code, '_KW')
                || str_contains($code, '_KVAR')
                || str_contains($code, 'AUX_TRAFO');
        }

        return false;
    }

    /**
     * @return array{0: Unit, 1: Machine}
     */
    private function resolveTarget(Request $request): array
    {
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($request->user()->canAccessUnit($unit), 403);

        if ($request->boolean('gabungan')) {
            $template = LogsheetTemplate::forUnit($unit->id);
            abort_if($template === null, 404);

            return [$unit, $template->unitSubject()];
        }

        $engine = Machine::query()->where('unit_id', $unit->id)->findOrFail($request->integer('engine_id'));

        return [$unit, $engine];
    }

    /**
     * Per-day accumulated figures derived from the sheet's readings, shown as
     * small cards above the table (auto-refresh when the date filter changes).
     *
     * @param  Collection<int, LogsheetParameter>  $parameters
     * @return list<array{label: string, value: string, unit?: string, hint?: string}>
     */
    private function dayStats($parameters, ?OperatorLogsheet $logsheet, int $totalSlots): array
    {
        $readings = ($logsheet?->readings ?? collect())->whereIn('parameter_id', $parameters->pluck('id')->all());

        $loadId = $parameters->first(fn (LogsheetParameter $p): bool => in_array($p->code, ['LOAD', 'L01_BEBAN', 'CBM_LOAD'], true))?->id;
        $kwhId = $parameters->first(fn (LogsheetParameter $p): bool => in_array($p->code, ['KWH_METER', 'L01_KWH_INCOMING_EXPORT'], true))?->id;

        $loadValues = $readings->where('parameter_id', $loadId)
            ->pluck('value')->filter(fn ($v): bool => $v !== null)->map(fn ($v): float => (float) $v);

        $kwhLast = $readings->where('parameter_id', $kwhId)
            ->sortByDesc(fn ($r): string => substr((string) $r->time_slot, 0, 5))->first()?->value;

        $filledSlots = $readings->groupBy(fn ($r): string => substr((string) $r->time_slot, 0, 5))->count();

        return [
            ['label' => 'Jam Terisi', 'value' => $filledSlots.' / '.$totalSlots, 'hint' => 'slot waktu'],
            ['label' => 'Beban Puncak', 'value' => $this->trimNumber($loadValues->max()) ?? '—', 'unit' => 'kW'],
            ['label' => 'Rata-rata Beban', 'value' => $loadValues->isNotEmpty() ? (string) $this->trimNumber(round((float) $loadValues->avg(), 1)) : '—', 'unit' => 'kW'],
            ['label' => 'kWh Meter Akhir', 'value' => $this->trimNumber($kwhLast) ?? '—', 'unit' => 'kWh'],
        ];
    }

    /**
     * Render a stored decimal without trailing zeros (0.7000 → "0.7", 10.0000 → "10").
     */
    private function trimNumber(int|float|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $s = (string) $value;

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /**
     * Readings are only saved while the machine is OPS on that day.
     *
     * @throws ValidationException
     */
    /**
     * Refuse a save without a status while the machine is stopped — unless
     * the lembar is filled in that status (fill_statuses). Returns the status
     * the saved hours are recorded with (OPS, or the day's allowed status).
     *
     * @param  array<string, mixed>|null  $sheet
     */
    private function ensureOperating(Machine $engine, string $logDate, ?array $sheet = null): MachineStatus
    {
        // The sheet of the whole unit is filled whatever its mesin do.
        if (! $engine->exists) {
            return MachineStatus::Ops;
        }

        $date = Carbon::parse($logDate)->toDateString();
        $status = $this->statusOn($engine->id, $date, $this->logsheetsOf($engine)->whereDate('log_date', $date)->first())['status'];

        if ($status->allowsReadings()) {
            return MachineStatus::Ops;
        }

        if ($sheet !== null && LogsheetTemplate::sheetAllows($sheet, $status)) {
            return $status;
        }

        throw ValidationException::withMessages([
            'machine_status' => "Mesin berstatus {$status->value} ({$status->label()}). Logsheet hanya dapat diisi saat status OPS.",
        ]);
    }

    /**
     * The status mesin of a day: the one marked on its logsheet, else the last
     * one entered on the days before (user, 2026-12-23). OPS when the machine
     * was never marked, or for an old sheet with readings and no status.
     *
     * @return array{status: MachineStatus, note: string|null}
     */
    private function statusOn(?int $engineId, string $logDate, ?OperatorLogsheet $logsheet): array
    {
        $marked = $logsheet !== null
            && ($logsheet->machine_status !== null || ! empty($logsheet->slot_statuses) || $logsheet->readings()->exists());

        if ($marked || $engineId === null) {
            return ['status' => $logsheet?->currentMachineStatus() ?? MachineStatus::Ops, 'note' => $logsheet?->machine_status_note];
        }

        return $this->machineHours->lastKnown([$engineId], $logDate)[$engineId] ?? ['status' => MachineStatus::Ops, 'note' => null];
    }

    /**
     * The first machine whose status on the date is OPS: the logsheet that
     * opens when no machine was chosen, for operators and reviewers alike.
     *
     * @param  Collection<int, Machine>  $machines
     */
    private function firstRunning(Collection $machines, string $logDate): ?Machine
    {
        $known = $this->machineHours->lastKnown($machines->modelKeys(), Carbon::parse($logDate)->addDay()->toDateString());

        return $machines->first(fn (Machine $machine): bool => ($known[$machine->id]['status'] ?? null) === MachineStatus::Ops);
    }

    /**
     * The status mesin in effect at every reading hour of the day (null when
     * nothing was ever recorded for the machine).
     *
     * @param  list<string>  $slots
     * @return array<string, string|null>
     */
    private function statusPerSlot(?Machine $engine, ?OperatorLogsheet $logsheet, string $logDate, array $slots): array
    {
        if ($engine === null || ! $engine->exists) {
            return [];
        }

        $recorded = (array) ($logsheet?->slot_statuses ?? []);
        if ($recorded === [] && $logsheet?->machine_status !== null) {
            return array_fill_keys($slots, $logsheet->machine_status->value);
        }
        $carried = $this->machineHours->statusBefore($engine->id, $logDate);

        return collect($slots)->mapWithKeys(fn (string $slot): array => [
            $slot => LogsheetMachineHours::statusAt($recorded, $carried, $slot)?->value,
        ])->all();
    }

    /**
     * The lembar definition being saved (default slots when the machine has no template).
     *
     * @return array<string, mixed>
     */
    private function sheetDefOf(Machine $engine, ?string $lembar): array
    {
        return LogsheetTemplate::forMachine($engine)?->sheet($lembar)
            ?? ['key' => LogsheetTemplate::SINGLE_SHEET, 'name' => 'Utama', 'interval' => null, 'slots' => LogsheetTemplate::DEFAULT_SLOTS, 'summary' => false, 'fill_statuses' => []];
    }

    /**
     * Record the status mesin of each saved hour; the day's status becomes the
     * latest one and its note is kept only while the machine is stopped.
     *
     * @param  array<string, MachineStatus>  $statuses
     */
    private function recordStatuses(OperatorLogsheet $logsheet, array $statuses, ?string $note = null, ?MachineStatus $preserveStatus = null): void
    {
        if ($logsheet instanceof OperatorUnitLogsheet) {
            return;
        }

        foreach ($statuses as $slot => $status) {
            $logsheet->recordSlotStatus((string) $slot, $status);
        }

        if ($preserveStatus !== null) {
            $logsheet->machine_status = $preserveStatus;
        }

        $note = trim((string) $note);
        if ($logsheet->currentMachineStatus()->allowsReadings()) {
            $logsheet->machine_status_note = null;
        } elseif ($note !== '') {
            $logsheet->machine_status_note = $note;
        }
    }

    /**
     * The status mesin and daily input summary of every machine of the list on a date;
     * a day without a status keeps the last one entered, `code` is null when there is none.
     * A reviewer still sees a running machine without input as not filled (null).
     *
     * @param  Collection<int, Machine>  $machines
     * @param  array<int, string>  $unitNamesById
     * @return list<array{id: int, unit_id: int, unit_name: string|null, name: string, code: string|null, label: string|null, note: string|null, shift: string|null, input_by_name: string|null, updated_at: string|null, filled_slots: int, total_slots: int, peak_load: string|null, slot_status_counts: object}>
     */
    private function machineStatuses(Collection $machines, string $logDate, array $unitNamesById = [], bool $reviewMode = false): array
    {
        $known = $this->machineHours->lastKnown($machines->modelKeys(), $logDate);
        $sheets = OperatorLogsheet::query()
            ->with('inputBy:id,name')
            ->whereIn('engine_id', $machines->pluck('id'))
            ->whereDate('log_date', $logDate)
            ->get(['id', 'engine_id', 'shift', 'operator_name', 'input_by', 'machine_status', 'machine_status_note', 'slot_statuses', 'updated_at'])
            ->keyBy('engine_id');

        $sheetIds = $sheets->pluck('id')->all();
        $filledBySheet = [];
        $peakBySheet = [];

        if ($sheetIds !== []) {
            $loadParamIds = LogsheetParameter::query()->whereIn('code', ['LOAD', 'L01_BEBAN'])->pluck('id')->all();
            $readings = OperatorLogsheetReading::query()
                ->whereIn('logsheet_id', $sheetIds)
                ->get(['logsheet_id', 'time_slot', 'parameter_id', 'value']);

            $slotsPerSheet = [];
            foreach ($readings as $reading) {
                $sheetId = (int) $reading->logsheet_id;
                $slot = substr((string) $reading->time_slot, 0, 5);
                $slotsPerSheet[$sheetId][$slot] = true;

                if ($reading->value !== null && in_array((int) $reading->parameter_id, $loadParamIds, true)) {
                    $val = (float) $reading->value;
                    if (! isset($peakBySheet[$sheetId]) || $val > $peakBySheet[$sheetId]) {
                        $peakBySheet[$sheetId] = $val;
                    }
                }
            }

            foreach ($slotsPerSheet as $sheetId => $slotSet) {
                $filledBySheet[$sheetId] = count($slotSet);
            }
        }

        return $machines->map(function (Machine $machine) use ($sheets, $filledBySheet, $peakBySheet, $unitNamesById, $known, $reviewMode): array {
            $sheet = $sheets->get($machine->id);
            $filledSlots = $sheet !== null ? ($filledBySheet[$sheet->id] ?? 0) : 0;
            $picked = $sheet !== null && ($sheet->machine_status !== null || ! empty($sheet->slot_statuses) || $filledSlots > 0);
            $carried = $picked ? null : ($known[$machine->id] ?? null);
            if ($reviewMode && $carried !== null && $carried['status']->allowsReadings()) {
                $carried = null;
            }
            $status = $picked ? $sheet->currentMachineStatus() : ($carried['status'] ?? null);

            $template = LogsheetTemplate::forMachine($machine);
            $totalSlots = $template === null
                ? count(LogsheetTemplate::DEFAULT_SLOTS)
                : collect($template->sheetList())->flatMap(fn (array $s): array => $s['slots'])->unique()->count();

            $slotStatusCounts = [];
            foreach ((array) ($sheet?->slot_statuses ?? []) as $code) {
                $slotStatusCounts[(string) $code] = ($slotStatusCounts[(string) $code] ?? 0) + 1;
            }

            return [
                'id' => $machine->id,
                'unit_id' => $machine->unit_id,
                'unit_name' => $unitNamesById[$machine->unit_id] ?? null,
                'name' => $machine->name,
                'code' => $status?->value,
                'label' => $status?->label(),
                'note' => $picked ? $sheet->machine_status_note : ($carried['note'] ?? null),
                'shift' => $sheet?->shift,
                'input_by_name' => $sheet ? ($sheet->operator_name ?: $sheet->inputBy?->name) : null,
                'updated_at' => $sheet?->updated_at?->timezone('Asia/Makassar')->format('H:i'),
                'filled_slots' => $filledSlots,
                'total_slots' => $totalSlots,
                'peak_load' => $sheet !== null && isset($peakBySheet[$sheet->id]) ? $this->trimNumber($peakBySheet[$sheet->id]) : null,
                'slot_status_counts' => (object) $slotStatusCounts,
                // Lembar still filled in this (non-OPS) status, e.g. CCR 2 while RSH (user, 2026-12-11).
                'fill_sheets' => $status === null || $status->allowsReadings() || $template === null ? [] : array_values(array_map(
                    fn (array $s): string => $s['key'],
                    array_filter($template->sheetList(), fn (array $s): bool => LogsheetTemplate::sheetAllows($s, $status)),
                )),
            ];
        })->values()->all();
    }

    private function findOrNewSheet(Machine $engine, string $logDate): OperatorLogsheet
    {
        return $this->logsheetsOf($engine)->whereDate('log_date', $logDate)->first()
            ?? ($engine->exists
                ? new OperatorLogsheet(['engine_id' => $engine->id, 'log_date' => $logDate])
                : new OperatorUnitLogsheet(['unit_id' => $engine->unit_id, 'template_id' => $engine->logsheet_template_id, 'log_date' => $logDate]));
    }

    /**
     * The stored logsheets of a mesin, or of the whole unit for its stand-in.
     *
     * @return Builder<covariant OperatorLogsheet>
     */
    private function logsheetsOf(Machine $engine): Builder
    {
        return $engine->exists
            ? OperatorLogsheet::query()->where('engine_id', $engine->id)
            : OperatorUnitLogsheet::query()->where('unit_id', $engine->unit_id)->where('template_id', $engine->logsheet_template_id);
    }

    /**
     * The one sheet for all mesin of the unit, with its filled hours of the day.
     *
     * @return array{name: string, open: bool, filled: int, total: int, title: string, document: string|null}
     */
    private function unitSheet(LogsheetTemplate $template, Unit $unit, string $logDate, bool $open): array
    {
        $logsheet = $this->logsheetsOf($template->unitSubject())->with('readings')->whereDate('log_date', $logDate)->first();
        $sheets = collect($template->sheetList());

        return [
            'name' => $template->unitSheetName(),
            'open' => $open,
            'filled' => $sheets->sum(fn (array $sheet): int => $this->filledSlots($template, $sheet, $logsheet)),
            'total' => $sheets->sum(fn (array $sheet): int => count($sheet['slots'])),
            ...$template->unitSheetHeading($unit),
        ];
    }

    /**
     * The mesin columns the TOTAL of a unit's sheet adds up: every kW column
     * without a sub channel (a feeder's load has one).
     *
     * @param  Collection<int, LogsheetParameter>  $parameters
     * @return list<int>
     */
    private function summedBy(LogsheetParameter $total, Collection $parameters): array
    {
        if ($total->code !== 'LOAD') {
            return [];
        }

        return $parameters
            ->filter(fn (LogsheetParameter $p): bool => $p->id !== $total->id && $p->isNumeric()
                && $p->sub_channel === null && strcasecmp((string) $p->unit_of_measure, 'kW') === 0)
            ->pluck('id')->values()->all();
    }

    /**
     * The operator's regu (shift A–D) on a date: Master Pegawai / Jadwal Shift
     * roster (`employees.regu`) first, falling back to `work_schedule_entries.regu`
     * when blank; null when it is not one of the shifts.
     */
    private function reguOf(User $user, string $date, ?int $unitId = null): ?string
    {
        $staffNumber = trim((string) ($user->employee_id ?? ''));
        $query = Employee::query()
            ->where('is_active', true)
            ->where(function ($q) use ($user, $staffNumber): void {
                $q->where('user_id', $user->id);
                if ($staffNumber !== '') {
                    $q->orWhere('nip', $staffNumber);
                }
            })
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id]);

        if ($unitId !== null) {
            $query->orderByRaw('CASE WHEN unit_id = ? THEN 0 ELSE 1 END', [$unitId]);
        }

        $employee = $query->first();
        if ($employee === null) {
            return null;
        }

        $regu = trim((string) ($employee->regu ?? ''));
        if ($regu === '') {
            $regu = trim((string) (WorkScheduleEntry::query()
                ->where('employee_id', $employee->id)
                ->when($unitId !== null, fn ($q) => $q->whereHas('schedule', fn ($sq) => $sq->where('unit_id', $unitId)))
                ->whereDate('work_date', $date)
                ->value('regu') ?? ''));
        }

        $regu = strtoupper($regu);

        return in_array($regu, self::SHIFTS, true) ? $regu : null;
    }
}
