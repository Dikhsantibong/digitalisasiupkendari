<?php

namespace App\Services\Operator;

use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\OperatorUnitLogsheet;
use App\Models\Unit;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Reports\MergedReportPdf;
use App\Services\Reports\OrientationPdfMerger;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Builds merged single-day and period datasets, PDFs (via chunked DomPDF +
 * FPDI page merging), and Excel JSON payloads for Operator Logsheets across
 * single, selected, or all active machines in a unit.
 */
class LogsheetExportBuilder
{
    public const MAX_PERIOD_DAYS = 31;

    private const PDF_BATCH_SIZE = 6;

    public function __construct(
        private readonly LogsheetDailyReview $dailyReview,
    ) {}

    /**
     * Resolve and validate export parameters from the HTTP request.
     *
     * @return array{
     *     date_from: Carbon,
     *     date_to: Carbon,
     *     machines: Collection<int, Machine>,
     *     engine_scope: string,
     *     sheet_scope: string,
     *     lembar: string|null,
     *     only_filled: bool,
     *     include_summary: bool,
     *     is_legacy_single: bool,
     * }
     *
     * @throws ValidationException
     */
    public function resolveOptions(Request $request, Unit $unit): array
    {
        [$dateFrom, $dateTo] = $this->resolveDateRange($request);
        [$machines, $engineScope] = $this->resolveMachines($request, $unit);

        $lembar = trim($request->string('lembar')->toString()) ?: null;
        $isMultiDay = ! $dateFrom->isSameDay($dateTo);
        $requestedSheetScope = strtolower(trim($request->string('sheet_scope')->toString()));
        $sheetScope = in_array($requestedSheetScope, ['single', 'all'], true)
            ? $requestedSheetScope
            : ($engineScope !== 'single' || $isMultiDay ? 'all' : 'single');

        $onlyFilled = $request->boolean('only_filled');
        $isMultiCandidate = $machines->count() > 1 || $isMultiDay || $sheetScope === 'all';
        $includeSummary = $request->has('include_summary')
            ? $request->boolean('include_summary')
            : $isMultiCandidate;

        $isLegacySingle = $machines->count() === 1
            && ! $isMultiDay
            && $sheetScope === 'single'
            && ! $includeSummary;

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'machines' => $machines,
            'engine_scope' => $engineScope,
            'sheet_scope' => $sheetScope,
            'lembar' => $lembar,
            'only_filled' => $onlyFilled,
            'include_summary' => $includeSummary,
            'is_legacy_single' => $isLegacySingle,
        ];
    }

    /**
     * Build the full dataset (entries + Rekapitulasi summary + metadata) with zero N+1 queries.
     *
     * @param  array{
     *     date_from: Carbon,
     *     date_to: Carbon,
     *     machines: Collection<int, Machine>,
     *     engine_scope: string,
     *     sheet_scope: string,
     *     lembar: string|null,
     *     only_filled: bool,
     *     include_summary: bool,
     *     is_legacy_single: bool,
     * }  $options
     * @return array{
     *     meta: array<string, mixed>,
     *     summary: list<array<string, mixed>>,
     *     entries: list<array<string, mixed>>,
     * }
     */
    public function buildDataset(Unit $unit, array $options): array
    {
        /** @var Collection<int, Machine> $machines */
        $machines = $options['machines'];
        $dateFrom = $options['date_from'];
        $dateTo = $options['date_to'];
        $sheetScope = $options['sheet_scope'];
        $lembar = $options['lembar'];
        $onlyFilled = $options['only_filled'];

        // "Semua mesin" also prints the one sheet the unit fills for all of them (user, 2027-01-01).
        $machineCount = $machines->count();
        $unitTemplate = $options['engine_scope'] === 'all' && $sheetScope === 'all' ? LogsheetTemplate::forUnit($unit->id) : null;
        if ($unitTemplate !== null) {
            $machines = $machines->toBase()->push($unitTemplate->unitSubject());
        }
        $unitSubject = $machines->first(fn (Machine $machine): bool => ! $machine->exists);

        $defaultTemplate = LogsheetTemplate::default();
        $templateIds = $machines->pluck('logsheet_template_id')->filter()->unique()->values()->all();
        $templatesById = $templateIds === []
            ? collect()
            : LogsheetTemplate::query()->whereIn('id', $templateIds)->get()->keyBy('id');

        $allActiveParameters = LogsheetParameter::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $logsheets = OperatorLogsheet::query()
            ->with(['readings', 'inputBy:id,name'])
            ->where('unit_id', $unit->id)
            ->whereIn('engine_id', $machines->pluck('id')->all())
            ->whereDate('log_date', '>=', $dateFrom->toDateString())
            ->whereDate('log_date', '<=', $dateTo->toDateString())
            ->get();
        if ($unitSubject !== null) {
            $logsheets = $logsheets->toBase()->concat(OperatorUnitLogsheet::query()
                ->with(['readings', 'inputBy:id,name'])
                ->where('unit_id', $unit->id)
                ->where('template_id', $unitSubject->logsheet_template_id)
                ->whereDate('log_date', '>=', $dateFrom->toDateString())
                ->whereDate('log_date', '<=', $dateTo->toDateString())
                ->get());
        }

        /** @var array<string, OperatorLogsheet> $logsheetsByKey */
        $logsheetsByKey = [];
        foreach ($logsheets as $sheet) {
            if ($sheet->log_date === null) {
                continue;
            }
            // 0 = the stand-in of the unit's own sheet.
            $logsheetsByKey[(int) $sheet->engine_id.'|'.$sheet->log_date->toDateString()] = $sheet;
        }

        // A day without a logsheet while the machine was left standby / out prints that status (user, 2026-12-23).
        $resting = app(LogsheetMachineHours::class)->carriedDays($machines->pluck('id')->all(), $dateFrom->toDateString(), $dateTo->toDateString())['resting'];

        // Pre-resolve template + sheet parameter collections per machine to avoid repeated filtering.
        $machineConfigs = [];
        foreach ($machines as $machine) {
            $template = $machine->logsheet_template_id !== null
                ? ($templatesById->get($machine->logsheet_template_id) ?? $defaultTemplate)
                : $defaultTemplate;

            $templateAllParams = $this->parametersForTemplate($allActiveParameters, $template);
            $sheetsToRender = $template === null
                ? [['key' => LogsheetTemplate::SINGLE_SHEET, 'name' => 'Utama', 'interval' => null, 'slots' => LogsheetTemplate::DEFAULT_SLOTS, 'summary' => false]]
                : ($sheetScope === 'all' ? $template->sheetList() : [$template->sheet($lembar)]);

            $sheetConfigs = [];
            foreach ($sheetsToRender as $sheetDef) {
                $sheetConfigs[] = [
                    'def' => $sheetDef,
                    'params' => $template === null
                        ? $templateAllParams
                        : $this->parametersForSheet($templateAllParams, $template, $sheetDef['key']),
                ];
            }

            $machineConfigs[$machine->id] = [
                'machine' => $machine,
                'template' => $template,
                'all_params' => $templateAllParams,
                'sheets' => $sheetConfigs,
            ];
        }

        // Daily review marks (Koordinator Operasi → TL Operasi, user 2026-12-11) printed on each sheet.
        $reviewsByDate = OperatorLogsheetReview::query()->where('unit_id', $unit->id)
            ->whereDate('log_date', '>=', $dateFrom->toDateString())->whereDate('log_date', '<=', $dateTo->toDateString())
            ->get()->keyBy(fn (OperatorLogsheetReview $r): string => $r->log_date->toDateString());

        $entries = [];
        $summaryRows = [];
        $totalFilledSlots = 0;

        $cursor = $dateFrom->copy()->startOfDay();
        $end = $dateTo->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $dateStr = $cursor->toDateString();
            $hariTanggal = Indonesian::dayName($cursor).', '.Indonesian::longDate($cursor);
            $shortDate = $cursor->format('d/m/Y');
            $dayReview = $reviewsByDate->get($dateStr);
            $daySigners = $this->dailyReview->signers($unit, $dateStr, $dayReview, reviewLoaded: true);

            foreach ($machines as $machine) {
                $cfg = $machineConfigs[$machine->id];
                $template = $cfg['template'];
                $logsheet = $logsheetsByKey[$machine->id.'|'.$dateStr] ?? null;
                $machineStatus = $resting[$machine->id][$dateStr] ?? $logsheet?->currentMachineStatus() ?? MachineStatus::Ops;
                $machineStatusNote = $logsheet?->machine_status_note;
                $operatorName = $logsheet?->operator_name ?: $logsheet?->inputBy?->name;
                $shift = $logsheet?->shift;
                $statusText = $logsheet?->status === LogsheetStatus::Submitted ? 'Terkirim' : 'Draft';
                $isMultiSheetTemplate = $template !== null && count($template->sheetList()) > 1;

                $stored = $logsheet?->readings->groupBy(fn ($r): string => substr((string) $r->time_slot, 0, 5)) ?? collect();

                $machineSheetsTotal = count($cfg['sheets']);
                $machineSheetsFilled = 0;
                $machineSlotsTotal = 0;
                $machineSlotsFilled = 0;
                $machineHasAnyOutput = false;

                foreach ($cfg['sheets'] as $sheetCfg) {
                    /** @var array{key: string, name: string, interval: string|null, slots: list<string>, summary: bool} $sheetDef */
                    $sheetDef = $sheetCfg['def'];
                    /** @var Collection<int, LogsheetParameter> $parameters */
                    $parameters = $sheetCfg['params'];
                    $slots = $sheetDef['slots'];
                    $machineSlotsTotal += count($slots);

                    [$rows, $filledSlots] = $this->buildSheetRows($slots, $stored, $parameters);
                    if ($filledSlots > 0) {
                        $machineSheetsFilled++;
                        $machineSlotsFilled += $filledSlots;
                        $totalFilledSlots += $filledSlots;
                    }

                    if ($onlyFilled && $filledSlots === 0 && ($machineStatus === MachineStatus::Ops || isset($resting[$machine->id][$dateStr]))) {
                        continue;
                    }

                    $machineHasAnyOutput = true;
                    $stats = $this->dayStats($parameters, $logsheet, count($slots));
                    $unitSheet = $machine->exists ? null : $template?->unitSheetHeading($unit);

                    $entries[] = [
                        'unit' => $unit,
                        'engine' => $machine,
                        'logDate' => $dateStr,
                        'reviewMarks' => $this->reviewMarks($dayReview, $dateStr),
                        'signers' => $daySigners,
                        'shortDate' => $shortDate,
                        'hariTanggal' => $hariTanggal,
                        'shift' => $shift,
                        'operatorName' => $operatorName,
                        'status' => $statusText,
                        'unitSheet' => $unitSheet,
                        'machineStatus' => $unitSheet === null ? $machineStatus->value : null,
                        'machineStatusLabel' => $unitSheet === null ? $machineStatus->label() : null,
                        'machineStatusNote' => $machineStatusNote,
                        'parameters' => $parameters,
                        'headerRows' => LogsheetLayout::headerRows($parameters),
                        'referenceRows' => LogsheetLayout::referenceRows($parameters),
                        'templateName' => $template?->name,
                        'sheetInfo' => $isMultiSheetTemplate ? $sheetDef : null,
                        'summaryRows' => LogsheetLayout::footerRows($sheetDef, $parameters, $rows),
                        'groupedHead' => $template !== null && ! $template->hasFlatHead(),
                        'rows' => $rows,
                        'stats' => $unitSheet === null ? $stats : array_slice($stats, 0, 3),
                        'filledSlots' => $filledSlots,
                        'totalSlots' => count($slots),
                    ];
                }

                if ($onlyFilled && ! $machineHasAnyOutput) {
                    continue;
                }

                [$peakLoad, $kwhLast] = $this->machineHeadlineMetrics($cfg['all_params'], $logsheet);

                $summaryRows[] = [
                    'date' => $dateStr,
                    'date_label' => $shortDate,
                    'hari_tanggal' => $hariTanggal,
                    'engine_id' => $machine->id,
                    'engine' => $machine->name,
                    'shift' => $shift ?: '-',
                    'machine_status_code' => $machine->exists ? $machineStatus->value : '',
                    'machine_status_label' => $machine->exists ? $machineStatus->label() : 'Satu lembar untuk semua mesin',
                    'machine_status_note' => $machineStatusNote,
                    'operator_name' => $operatorName ?: '-',
                    'sheets_filled' => $machineSheetsFilled,
                    'sheets_total' => $machineSheetsTotal,
                    'slots_filled' => $machineSlotsFilled,
                    'slots_total' => $machineSlotsTotal,
                    'peak_load' => $peakLoad,
                    'kwh_last' => $kwhLast,
                ];
            }

            $cursor->addDay();
        }

        $totalDays = (int) $dateFrom->copy()->startOfDay()->diffInDays($dateTo->copy()->startOfDay()) + 1;
        $periodLabel = $dateFrom->isSameDay($dateTo)
            ? Indonesian::longDate($dateFrom)
            : Indonesian::longDate($dateFrom).' - '.Indonesian::longDate($dateTo);

        $machineLabel = match (true) {
            $options['engine_scope'] === 'all' && $machineCount > 1 => 'Semua Mesin ('.$machineCount.')',
            $machineCount === 1 => $machines->first()->name,
            default => $machineCount.' Mesin Terpilih',
        };

        $filenameBase = $this->buildFilenameBase($unit, $options['machines'], $options, $entries[0]['sheetInfo']['name'] ?? null);

        return [
            'meta' => [
                'unit' => $unit->name,
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'period_label' => $periodLabel,
                'machine_label' => $machineLabel,
                'total_days' => $totalDays,
                'total_machines' => $machineCount,
                'total_entries' => count($entries),
                'total_filled_slots' => $totalFilledSlots,
                'only_filled' => $onlyFilled,
                'include_summary' => $options['include_summary'],
                'empty' => $entries === [],
                'filename_base' => $filenameBase,
            ],
            'summary' => $summaryRows,
            'entries' => $entries,
        ];
    }

    /**
     * Render single or merged multi-page landscape A4 PDF binary.
     *
     * @param  array{
     *     meta: array<string, mixed>,
     *     summary: list<array<string, mixed>>,
     *     entries: list<array<string, mixed>>,
     * }  $dataset
     * @param  array{
     *     date_from: Carbon,
     *     date_to: Carbon,
     *     machines: Collection<int, Machine>,
     *     engine_scope: string,
     *     sheet_scope: string,
     *     lembar: string|null,
     *     only_filled: bool,
     *     include_summary: bool,
     *     is_legacy_single: bool,
     * }  $options
     */
    public function renderPdf(Unit $unit, array $dataset, array $options): string
    {
        $logos = JadwalPdf::logos();
        $entries = $dataset['entries'];

        // Preserve identical single-sheet rendering for legacy single exports.
        if ($options['is_legacy_single'] && count($entries) === 1) {
            return Pdf::loadView('operator.logsheet-pdf', [
                ...$entries[0],
                ...$logos,
            ])->setPaper('a4', 'landscape')->output();
        }

        if ($entries === []) {
            return Pdf::loadView('operator.logsheet-summary-pdf', [
                'unit' => $unit,
                'meta' => $dataset['meta'],
                'summary' => $dataset['summary'],
                ...$logos,
            ])->setPaper('a4', 'landscape')->output();
        }

        // Raises the limits, never lowers them.
        OrientationPdfMerger::ensureResources(512, 300);

        $segments = [];

        if ($options['include_summary'] && count($entries) > 1) {
            $segments[] = Pdf::loadView('operator.logsheet-summary-pdf', [
                'unit' => $unit,
                'meta' => $dataset['meta'],
                'summary' => $dataset['summary'],
                ...$logos,
            ])->setPaper('a4', 'landscape')->output();
        }

        foreach (array_chunk($entries, self::PDF_BATCH_SIZE) as $chunk) {
            $segments[] = Pdf::loadView('operator.logsheet-batch-pdf', [
                'entries' => $chunk,
                ...$logos,
            ])->setPaper('a4', 'landscape')->output();
        }

        if (count($segments) === 1 && ! ($options['include_summary'] && count($entries) > 1)) {
            return $segments[0];
        }

        $footerLabel = $this->latin1Safe(
            'KIT-SIPP - Logsheet Operator '.$unit->name.' ('.$dataset['meta']['period_label'].')'
        );

        return $this->mergePdfSegments($segments, $footerLabel);
    }

    /**
     * Serialize the dataset for client-side multi-sheet ExcelJS export.
     *
     * @param  array{
     *     meta: array<string, mixed>,
     *     summary: list<array<string, mixed>>,
     *     entries: list<array<string, mixed>>,
     * }  $dataset
     * @return array{
     *     meta: array<string, mixed>,
     *     summary: list<array<string, mixed>>,
     *     entries: list<array<string, mixed>>,
     * }
     */
    public function toExcelJson(array $dataset): array
    {
        $serializedEntries = array_map(function (array $entry): array {
            /** @var Collection<int, LogsheetParameter> $parameters */
            $parameters = $entry['parameters'];
            $sheetInfo = $entry['sheetInfo'];

            return [
                'unit' => $entry['unit']->name,
                'engine' => $entry['engine']->name,
                'unitSheet' => $entry['unitSheet'],
                'logDate' => $entry['logDate'],
                'shortDate' => $entry['shortDate'],
                'hariTanggal' => $entry['hariTanggal'],
                'shift' => $entry['shift'],
                'operatorName' => $entry['operatorName'],
                'status' => $entry['status'],
                'machineStatus' => $entry['machineStatus'],
                'machineStatusLabel' => $entry['machineStatusLabel'],
                'machineStatusNote' => $entry['machineStatusNote'],
                'parameters' => $parameters->map(fn (LogsheetParameter $p): array => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sub_channel' => $p->sub_channel,
                    'label' => $p->label(),
                    'unit_of_measure' => $p->unit_of_measure,
                    'group_label' => $p->group_label,
                    'normal_value' => $p->normal_value,
                    'alarm_value' => $p->alarm_value,
                    'trip_value' => $p->trip_value,
                ])->values()->all(),
                'rows' => array_map(fn (array $row): array => [
                    'time_slot' => $row['time_slot'],
                    'values' => $row['values'],
                ], $entry['rows']),
                'stats' => $entry['stats'],
                'grouped' => (bool) $entry['groupedHead'],
                'templateName' => $entry['templateName'],
                'sheet' => $sheetInfo === null ? null : [
                    'key' => $sheetInfo['key'] ?? null,
                    'name' => $sheetInfo['name'] ?? '',
                    'interval' => $sheetInfo['interval'] ?? null,
                ],
                'summaries' => array_map(fn (array $s): array => [
                    'label' => $s['label'],
                    'values' => array_map(fn (?string $v): string => $v ?? '', $s['values']),
                ], $entry['summaryRows']),
            ];
        }, $dataset['entries']);

        return [
            'meta' => $dataset['meta'],
            'summary' => $dataset['summary'],
            'entries' => $serializedEntries,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     *
     * @throws ValidationException
     */
    private function resolveDateRange(Request $request): array
    {
        if ($request->filled('month') && $request->filled('year')) {
            $month = (int) $request->integer('month');
            $year = (int) $request->integer('year');
            if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
                throw ValidationException::withMessages([
                    'month' => 'Bulan atau tahun periode export tidak valid.',
                ]);
            }

            $start = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Makassar')->startOfMonth();

            return [$start, $start->copy()->endOfMonth()];
        }

        if ($request->filled('date_from') || $request->filled('date_to')) {
            $rawFrom = $request->date('date_from') ?? $request->date('date_to');
            $rawTo = $request->date('date_to') ?? $request->date('date_from');

            if ($rawFrom === null || $rawTo === null) {
                throw ValidationException::withMessages([
                    'date_from' => 'Tanggal awal dan tanggal akhir periode harus valid.',
                ]);
            }

            $dateFrom = Carbon::parse($rawFrom->toDateString(), 'Asia/Makassar')->startOfDay();
            $dateTo = Carbon::parse($rawTo->toDateString(), 'Asia/Makassar')->startOfDay();

            if ($dateTo->lt($dateFrom)) {
                throw ValidationException::withMessages([
                    'date_to' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
                ]);
            }

            if ($dateFrom->diffInDays($dateTo) >= self::MAX_PERIOD_DAYS) {
                throw ValidationException::withMessages([
                    'date_to' => 'Rentang periode export maksimal '.self::MAX_PERIOD_DAYS.' hari.',
                ]);
            }

            return [$dateFrom, $dateTo];
        }

        $single = Carbon::parse(
            ($request->date('log_date') ?? Carbon::now('Asia/Makassar'))->toDateString(),
            'Asia/Makassar',
        )->startOfDay();

        return [$single, $single->copy()];
    }

    /**
     * @return array{0: Collection<int, Machine>, 1: string}
     *
     * @throws ValidationException
     */
    private function resolveMachines(Request $request, Unit $unit): array
    {
        if ($request->boolean('gabungan')) {
            $template = LogsheetTemplate::forUnit($unit->id);
            abort_if($template === null, 404);

            return [collect([$template->unitSubject()]), 'single'];
        }

        $rawEngineId = $request->input('engine_id');
        $rawScope = strtolower(trim($request->string('engine_scope')->toString()));

        if ($rawScope === '' && is_string($rawEngineId) && strtolower(trim($rawEngineId)) === 'all') {
            $rawScope = 'all';
        } elseif ($rawScope === '' && $request->filled('engine_ids')) {
            $rawScope = 'selected';
        } elseif (! in_array($rawScope, ['single', 'all', 'selected'], true)) {
            $rawScope = 'single';
        }

        $activeUnitMachines = Machine::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($rawScope === 'all') {
            if ($activeUnitMachines->isEmpty()) {
                throw ValidationException::withMessages([
                    'engine_id' => 'Belum ada mesin aktif pada unit ini.',
                ]);
            }

            return [$activeUnitMachines, 'all'];
        }

        if ($rawScope === 'selected') {
            $rawIds = $request->input('engine_ids', []);
            if (is_string($rawIds)) {
                $rawIds = explode(',', $rawIds);
            }
            $ids = array_values(array_unique(array_filter(
                array_map('intval', is_array($rawIds) ? $rawIds : []),
                fn (int $id): bool => $id > 0,
            )));

            $selected = $activeUnitMachines->whereIn('id', $ids)->values();
            if ($selected->isEmpty()) {
                throw ValidationException::withMessages([
                    'engine_ids' => 'Pilih minimal satu mesin aktif pada unit ini.',
                ]);
            }

            return [$selected, $selected->count() === 1 ? 'single' : 'selected'];
        }

        if ($request->filled('engine_id') && is_numeric($rawEngineId)) {
            $engine = Machine::query()
                ->where('unit_id', $unit->id)
                ->findOrFail((int) $rawEngineId);

            return [collect([$engine]), 'single'];
        }

        $first = $activeUnitMachines->first();
        if ($first === null) {
            throw ValidationException::withMessages([
                'engine_id' => 'Belum ada mesin aktif pada unit ini.',
            ]);
        }

        return [collect([$first]), 'single'];
    }

    /**
     * @param  Collection<int, LogsheetParameter>  $allActive
     * @return Collection<int, LogsheetParameter>
     */
    /**
     * The "direview" line of a sheet: who reviewed the day, or null before the review existed.
     *
     * @return array{koordinator: string|null, tl: string|null}|null
     */
    private function reviewMarks(?OperatorLogsheetReview $review, string $date): ?array
    {
        if ($review === null && $date < LogsheetDailyReview::START_DATE) {
            return null;
        }

        $mark = fn (?string $name, ?CarbonInterface $at): ?string => $at === null ? null
            : trim((string) $name).' ('.$at->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i').')';

        return [
            'koordinator' => $mark($review?->koordinator_name, $review?->koordinator_reviewed_at),
            'tl' => $mark($review?->tl_name, $review?->tl_reviewed_at),
        ];
    }

    private function parametersForTemplate(Collection $allActive, ?LogsheetTemplate $template): Collection
    {
        return $allActive->filter(function (LogsheetParameter $p) use ($template): bool {
            if ($template === null) {
                return $p->template_id === null;
            }

            return $p->template_id === $template->id
                || ($template->is_default && $p->template_id === null);
        })->values();
    }

    /**
     * @param  Collection<int, LogsheetParameter>  $templateParameters
     * @return Collection<int, LogsheetParameter>
     */
    private function parametersForSheet(Collection $templateParameters, LogsheetTemplate $template, string $sheetKey): Collection
    {
        $first = $template->sheetList()[0]['key'];

        return $templateParameters->filter(function (LogsheetParameter $p) use ($sheetKey, $first): bool {
            if ($p->sheet_key === $sheetKey) {
                return true;
            }

            return $sheetKey === $first && $p->sheet_key === null;
        })->values();
    }

    /**
     * @param  list<string>  $slots
     * @param  Collection<string, Collection<int, mixed>>  $stored
     * @param  Collection<int, LogsheetParameter>  $parameters
     * @return array{0: list<array{time_slot: string, values: array<string, string|null>, filled: bool}>, 1: int}
     */
    private function buildSheetRows(array $slots, Collection $stored, Collection $parameters): array
    {
        $filledSlots = 0;

        $rows = collect($slots)->map(function (string $slot) use ($stored, $parameters, &$filledSlots): array {
            $byParam = ($stored->get($slot) ?? collect())->keyBy('parameter_id');
            $values = [];
            $filled = false;
            foreach ($parameters as $parameter) {
                $reading = $byParam->get($parameter->id);
                $value = $this->trimNumber($reading?->value) ?? $reading?->value_text;
                $values['p_'.$parameter->id] = $value;
                $filled = $filled || ($value !== null);
            }
            if ($filled) {
                $filledSlots++;
            }

            return ['time_slot' => $slot, 'values' => $values, 'filled' => $filled];
        })->all();

        return [$rows, $filledSlots];
    }

    /**
     * @param  Collection<int, LogsheetParameter>  $parameters
     * @return list<array{label: string, value: string, unit?: string, hint?: string}>
     */
    private function dayStats(Collection $parameters, ?OperatorLogsheet $logsheet, int $totalSlots): array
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
     * @param  Collection<int, LogsheetParameter>  $allParams
     * @return array{0: string|null, 1: string|null}
     */
    private function machineHeadlineMetrics(Collection $allParams, ?OperatorLogsheet $logsheet): array
    {
        if ($logsheet === null) {
            return [null, null];
        }

        $loadIds = $allParams->filter(fn (LogsheetParameter $p): bool => in_array($p->code, ['LOAD', 'L01_BEBAN'], true))->pluck('id')->all();
        $kwhIds = $allParams->filter(fn (LogsheetParameter $p): bool => in_array($p->code, ['KWH_METER', 'L01_KWH_INCOMING_EXPORT'], true))->pluck('id')->all();

        $loadValues = $loadIds === []
            ? collect()
            : $logsheet->readings->whereIn('parameter_id', $loadIds)
                ->pluck('value')->filter(fn ($v): bool => $v !== null)->map(fn ($v): float => (float) $v);

        $kwhLast = $kwhIds === []
            ? null
            : $logsheet->readings->whereIn('parameter_id', $kwhIds)
                ->sortByDesc(fn ($r): string => substr((string) $r->time_slot, 0, 5))->first()?->value;

        return [
            $this->trimNumber($loadValues->max()),
            $this->trimNumber($kwhLast),
        ];
    }

    private function trimNumber(int|float|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $s = (string) $value;

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /**
     * @param  Collection<int, Machine>  $machines
     * @param  array<string, mixed>  $options
     */
    private function buildFilenameBase(Unit $unit, Collection $machines, array $options, ?string $sheetName): string
    {
        $unitSlug = str_replace([' ', '/', '\\'], '_', $unit->name);
        $machineSlug = match (true) {
            $options['engine_scope'] === 'all' && $machines->count() > 1 => 'Semua_Mesin',
            $machines->count() === 1 => str_replace([' ', '#', '/', '\\'], ['_', '', '_', '_'], $machines->first()->name),
            default => $machines->count().'_Mesin',
        };

        $dateFrom = $options['date_from'];
        $dateTo = $options['date_to'];
        $dateSlug = $dateFrom->isSameDay($dateTo)
            ? $dateFrom->format('Ymd')
            : $dateFrom->format('Ymd').'-'.$dateTo->format('Ymd');

        $suffix = ($options['is_legacy_single'] && $sheetName !== null && $sheetName !== '')
            ? '_'.str_replace([' ', '/', '\\'], '_', $sheetName)
            : '';

        return sprintf('Logsheet_%s_%s_%s%s', $unitSlug, $machineSlug, $dateSlug, $suffix);
    }

    /**
     * Merge PDF chunks into one file and stamp corporate footer + page numbers.
     *
     * @param  list<string>  $segments
     */
    private function mergePdfSegments(array $segments, string $footerLabel): string
    {
        $pdf = new MergedReportPdf($footerLabel);
        $pdf->SetAutoPageBreak(false);
        $pdf->AliasNbPages();

        foreach ($segments as $content) {
            if ($content === '') {
                continue;
            }
            $count = $pdf->setSourceFile(StreamReader::createByString($content));
            for ($i = 1; $i <= $count; $i++) {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }
        }

        return (string) $pdf->Output('S');
    }

    private function latin1Safe(string $text): string
    {
        $normalized = str_replace(['—', '–', '·'], ['-', '-', '-'], $text);

        return (string) preg_replace('/[^\x20-\xFF]/', ' ', $normalized);
    }
}
