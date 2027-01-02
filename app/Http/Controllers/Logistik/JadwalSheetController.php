<?php

namespace App\Http\Controllers\Logistik;

use App\Casts\DayList;
use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\HandlesLogistikInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\Employee;
use App\Models\LogistikJadwalRow;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Logistik\LogistikShiftAttendance;
use App\Services\Notifications\EventNotifier;
use App\Services\Operasi\ShiftScheduleLookup;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\LogistikJadwal;
use App\Support\RequiredEvidence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every Logistik & Gudang grid sheet ({@see LogistikJadwal}) — the jadwal
 * (Kegiatan, Shift Operator, Piket Patrol Check, 5S5R, Meeting, Inventarisasi,
 * yearly Pembuatan IK) and the grid-shaped inputs (Patrol Checklist, Inspeksi
 * 5S5R, Input Data Aplikasi, Maturity Level). Rows are saved per unit & month
 * (month 0 for the yearly IK sheet); before anything is saved a sheet starts
 * from its default rows. PDF A4 (landscape; maturity portrait) from
 * resources/views/logistik/jadwal/{layout}-pdf, Excel from the page.
 */
class JadwalSheetController extends Controller
{
    use HandlesLogistikInput;
    use RendersReportPdf;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
        private readonly ShiftScheduleLookup $shiftLookup,
        private readonly JadwalRealisasiSync $realisasiSync,
        private readonly LogistikShiftAttendance $shiftAttendance,
    ) {}

    public function index(Request $request, string $jadwal): Response
    {
        $this->ensureSheet($jadwal);
        [$units, $unit, $month, $year] = $this->logistikReadTarget($request);

        // Each sheet has its own page: resources/js/pages/logistik/{jadwal|input}/{sheet}/index.tsx.
        $menu = LogistikJadwal::sheet($jadwal)['menu'];
        $columns = LogistikJadwal::columns($jadwal, $month, $year);

        return Inertia::render("logistik/{$menu}/{$jadwal}/index", [
            'sheet' => ['key' => $jadwal, ...LogistikJadwal::sheet($jadwal), 'yearly' => LogistikJadwal::yearly($jadwal), 'evidence' => LogistikJadwal::hasEvidence($jadwal) ? LogistikJadwal::EVIDENCE_PER_ROW : 0, 'default_target' => LogistikJadwal::defaultTarget($jadwal, count($columns))],
            'sections' => LogistikJadwal::sections($jadwal),
            'codes' => LogistikJadwal::codes($jadwal),
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'day' => $this->activeDay($request, $month, $year)],
            'options' => [
                ...$this->logistikFilterOptions($units),
                'employees' => Employee::query()
                    ->where('unit_id', $unit->id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'position'])
                    ->all(),
            ],
            'columns' => $columns,
            'rows' => $this->rows($jadwal, $unit, $month, $year),
            'has_saved' => $jadwal === 'shift'
                ? $this->shiftAttendance->hasData($unit, $month, $year)
                : $this->saved($jadwal, $unit, $month, $year)->isNotEmpty(),
            'can_write' => $jadwal === 'shift' ? false : $request->user()->hasPermissionTo(PermissionName::LogistikInputWrite),
        ]);
    }

    public function store(Request $request, string $jadwal): RedirectResponse
    {
        $this->ensureSheet($jadwal);
        [$unit, $month, $year] = $this->logistikWriteTarget($request);
        abort_if($jadwal === 'shift', 403, 'Jadwal Shift Logistik ditarik otomatis dari data absensi & jadwal kerja dan tidak diinput manual.');

        if ($request->filled('rows_json')) {
            $decoded = json_decode((string) $request->input('rows_json'), true);
            if (is_array($decoded)) {
                $request->merge(['rows' => $decoded]);
            }
        }

        $validated = $request->validate([
            'rows' => ['present', 'array', 'max:200'],
            'rows.*.section' => ['nullable', Rule::in(array_column(LogistikJadwal::sections($jadwal), 'key'))],
            'rows.*.nama' => ['nullable', 'string', 'max:255'],
            'rows.*.pic' => ['nullable', 'string', 'max:150'],
            'rows.*.employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('unit_id', $unit->id)],
            'rows.*.days' => ['nullable', 'array'],
            'rows.*.days.*' => ['nullable', Rule::in(array_keys(LogistikJadwal::codes($jadwal)))],
            'rows.*.jadwal_off' => ['nullable', 'array'],
            'rows.*.day_notes' => ['nullable', 'array'],
            'rows.*.day_notes.*' => ['nullable', 'string', 'max:500'],
            'rows.*.target' => ['nullable', 'integer', 'min:0', 'max:999'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
            'rows.*.evidence' => ['nullable', 'array', 'max:'.LogistikJadwal::EVIDENCE_PER_ROW],
            'rows.*.evidence.*' => ['string', 'max:255'],
            'rows.*.evidence_files' => ['nullable', 'array', 'max:'.LogistikJadwal::EVIDENCE_PER_ROW],
            'rows.*.evidence_files.*' => ['image', 'max:5120'],
            'evidence_files' => ['nullable', 'array'],
            'evidence_files.*' => ['nullable', 'array', 'max:'.LogistikJadwal::EVIDENCE_PER_ROW],
            'evidence_files.*.*' => ['image', 'max:5120'],
        ]);

        $validColumns = array_map(fn (array $c): string => (string) $c['col'], LogistikJadwal::columns($jadwal, $month, $year));
        $maturity = LogistikJadwal::layout($jadwal) === 'maturity';
        $withEvidence = LogistikJadwal::hasEvidence($jadwal);
        $shouldNotify = LogistikJadwal::sheet($jadwal)['menu'] === 'jadwal'
            && in_array(LogistikJadwal::layout($jadwal), ['pelaksana', 'shift'], true);
        $before = $shouldNotify
            ? $this->notifier->todayScheduleRecipientKeys("logistik:{$jadwal}", $unit->id, $month, $year)
            : [];

        if ($withEvidence) {
            $this->requirePhotos($request, $jadwal, $validated['rows'], $validColumns, $this->saved($jadwal, $unit, $month, $year));
        }

        $removedPaths = [];
        DB::transaction(function () use ($validated, $request, $jadwal, $unit, $month, $year, $validColumns, $maturity, $withEvidence, &$removedPaths): void {
            $oldPaths = $withEvidence
                ? $this->periodQuery($jadwal, $unit, $month, $year)
                    ->pluck('evidence')
                    ->flatten()
                    ->filter(fn (mixed $p): bool => is_string($p) && $p !== '')
                    ->values()
                    ->all()
                : [];

            $this->periodQuery($jadwal, $unit, $month, $year)->delete();

            $newPaths = [];
            $order = 0;
            foreach ($validated['rows'] as $index => $row) {
                $days = collect($row['days'] ?? [])
                    ->filter(fn (?string $code, int|string $col): bool => $code !== null && $code !== '' && in_array((string) $col, $validColumns, true))
                    ->mapWithKeys(fn (string $code, int|string $col): array => [(string) $col => $code]);
                // A maturity item has a single level.
                $days = ($maturity ? $days->take(-1) : $days)->all();
                // Patrol: the reason of a Tidak Normal (T) day, kept only while that day is T.
                $dayNotes = collect($row['day_notes'] ?? [])
                    ->map(fn (?string $note): string => trim((string) $note))
                    ->filter(fn (string $note, int|string $col): bool => $note !== '' && ($days[(string) $col] ?? null) === 'T')
                    ->mapWithKeys(fn (string $note, int|string $col): array => [(string) $col => $note])
                    ->all();

                $uploads = array_values(array_filter([
                    ...(array) $request->file("evidence_files.{$index}", []),
                    ...(array) $request->file("rows.{$index}.evidence_files", []),
                ], fn ($file): bool => $file instanceof UploadedFile));

                $evidence = $withEvidence ? $this->evidence($jadwal, $unit, (array) ($row['evidence'] ?? []), $uploads) : [];
                $newPaths = [...$newPaths, ...$evidence];
                $nama = trim((string) ($row['nama'] ?? ''));
                $pic = trim((string) ($row['pic'] ?? ''));
                $keterangan = trim((string) ($row['keterangan'] ?? ''));
                $employeeId = isset($row['employee_id']) && $row['employee_id'] !== '' ? (int) $row['employee_id'] : null;

                if ($nama === '' && $pic === '' && $keterangan === '' && $days === [] && $evidence === []) {
                    continue;
                }

                LogistikJadwalRow::query()->create([
                    'unit_id' => $unit->id,
                    'jadwal' => $jadwal,
                    'year' => $year,
                    'month' => $this->storedMonth($jadwal, $month),
                    'section' => $row['section'] ?? null,
                    'nama' => $nama ?: null,
                    'pic' => $pic ?: null,
                    'employee_id' => $employeeId,
                    'days' => $days,
                    'jadwal_off' => DayList::normalize($row['jadwal_off'] ?? []) ?: null,
                    'day_notes' => $dayNotes ?: null,
                    'target' => $row['target'] ?? null,
                    'keterangan' => $keterangan ?: null,
                    'evidence' => $evidence ?: null,
                    'sort_order' => $order++,
                    'input_by' => $request->user()->id,
                ]);
            }

            $removedPaths = array_values(array_diff($oldPaths, $newPaths));
        });

        if ($removedPaths !== []) {
            Storage::disk('public')->delete($removedPaths);
        }

        if ($shouldNotify) {
            $this->notifier->scheduleUpdated($unit, "logistik:{$jadwal}", $month, $year, $request->user(), $before);
        }

        $title = LogistikJadwal::sheet($jadwal)['title'];
        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$title} {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$title} berhasil disimpan."]);

        return back();
    }

    /** The sheets with an Isi Otomatis button (5S5R, Piket Patrol Check, Piket On Call). */
    public const AUTO_FILL_SHEETS = ['5s5r', 'piket-patrol-check', 'piket'];

    /** ISO weekdays the Isi Otomatis marks: Senin & Jumat only (user, 2026-12-03). */
    public const AUTO_FILL_WEEKDAYS = [1, 5];

    /**
     * Auto-fill `R` (rencana) on the Senin & Jumat that are Shift Pagi days in
     * the unit's saved Jadwal Shift / Non-Shift WorkSchedule, for the Logistik
     * 5S5R, Piket Patrol Check and Piket On Call sheets, keeping existing `D`
     * (realisasi) and uploaded evidence intact.
     */
    public function autoFill(Request $request, string $jadwal): RedirectResponse
    {
        abort_unless(in_array($jadwal, self::AUTO_FILL_SHEETS, true), 404);
        [$unit, $month, $year] = $this->logistikWriteTarget($request);

        $validated = $request->validate([
            'rows' => ['nullable', 'array', 'max:200'],
            'rows.*.section' => ['nullable', 'string', 'max:50'],
            'rows.*.nama' => ['nullable', 'string', 'max:255'],
            'rows.*.pic' => ['nullable', 'string', 'max:150'],
            'rows.*.employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('unit_id', $unit->id)],
            'rows.*.days' => ['nullable', 'array'],
            'rows.*.target' => ['nullable', 'integer', 'min:0', 'max:999'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
            'rows.*.evidence' => ['nullable', 'array', 'max:'.LogistikJadwal::EVIDENCE_PER_ROW],
        ]);

        $shiftData = $this->shiftLookup->morningShiftDays($unit->id, $year, $month);
        if (! $shiftData['has_schedule'] || ! $shiftData['has_morning_entries']) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => "Jadwal Shift Pagi unit {$unit->name} untuk periode {$month}/{$year} belum diisi.",
            ]);

            return back();
        }

        $postedRows = collect($validated['rows'] ?? [])
            ->filter(fn (array $r): bool => trim((string) ($r['nama'] ?? '')) !== '')
            ->values()
            ->all();

        if ($postedRows !== []) {
            $sourceRows = $postedRows;
        } else {
            $saved = $this->saved($jadwal, $unit, $month, $year);
            $officer = $this->officerEmployee($unit);
            $columns = LogistikJadwal::columns($jadwal, $month, $year);

            $sourceRows = $saved->isEmpty()
                ? array_map(fn (array $row): array => [
                    ...$row,
                    'employee_id' => $officer?->id,
                ], LogistikJadwal::defaultRows($jadwal, $columns, (string) ($officer?->name ?? '')))
                : $saved->map(fn (LogistikJadwalRow $r): array => [
                    'section' => $r->section,
                    'nama' => (string) ($r->nama ?? ''),
                    'pic' => (string) ($r->pic ?? ''),
                    'employee_id' => $r->employee_id,
                    'days' => (array) ($r->days ?? []),
                    'target' => $r->target,
                    'keterangan' => (string) ($r->keterangan ?? ''),
                    'evidence' => array_values((array) ($r->evidence ?? [])),
                ])->all();
        }

        $mondayFriday = fn (array $days): array => array_values(array_filter(
            $days,
            fn (int $day): bool => in_array(Carbon::create($year, $month, $day)->dayOfWeekIso, self::AUTO_FILL_WEEKDAYS, true),
        ));
        $defaultMorningDays = $mondayFriday($shiftData['non_shift_days'] !== []
            ? $shiftData['non_shift_days']
            : $shiftData['days']);

        $before = $this->notifier->todayScheduleRecipientKeys("logistik:{$jadwal}", $unit->id, $month, $year);

        DB::transaction(function () use ($sourceRows, $shiftData, $defaultMorningDays, $mondayFriday, $jadwal, $unit, $month, $year, $request): void {
            $this->periodQuery($jadwal, $unit, $month, $year)->delete();

            foreach ($sourceRows as $order => $row) {
                $empId = ! empty($row['employee_id']) ? (int) $row['employee_id'] : null;
                $targetDays = ($empId !== null && isset($shiftData['employees_in_schedule'][$empId]))
                    ? $mondayFriday($shiftData['by_employee'][$empId] ?? [])
                    : $defaultMorningDays;

                // Keep every 'D' (realisasi), clear stale 'R', and set 'R' on planned Shift Pagi days.
                $days = [];
                foreach ((array) ($row['days'] ?? []) as $col => $code) {
                    if (strtoupper(trim((string) $code)) === 'D') {
                        $days[(string) $col] = 'D';
                    }
                }
                foreach ($targetDays as $day) {
                    $colKey = (string) $day;
                    if (! isset($days[$colKey])) {
                        $days[$colKey] = 'R';
                    }
                }
                ksort($days, SORT_NUMERIC);

                $nama = trim((string) ($row['nama'] ?? ''));
                $pic = trim((string) ($row['pic'] ?? ''));
                $keterangan = trim((string) ($row['keterangan'] ?? ''));

                LogistikJadwalRow::query()->create([
                    'unit_id' => $unit->id,
                    'jadwal' => $jadwal,
                    'year' => $year,
                    'month' => $this->storedMonth($jadwal, $month),
                    'section' => $row['section'] ?? null,
                    'nama' => $nama ?: null,
                    'pic' => $pic ?: null,
                    'employee_id' => $empId,
                    'days' => $days,
                    'target' => null,
                    'keterangan' => $keterangan ?: null,
                    'evidence' => ! empty($row['evidence']) ? array_values((array) $row['evidence']) : null,
                    'sort_order' => $order,
                    'input_by' => $request->user()->id,
                ]);
            }
        });

        $this->notifier->scheduleUpdated($unit, "logistik:{$jadwal}", $month, $year, $request->user(), $before);
        $title = LogistikJadwal::sheet($jadwal)['title'];
        $this->activityLogger->log(ActivityEvent::Updated, "Isi otomatis {$title} (Senin & Jumat) {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Rencana {$title} berhasil diisi otomatis setiap Senin & Jumat sesuai Jadwal Shift Pagi."]);

        return back();
    }

    public function pdf(Request $request, string $jadwal): HttpResponse
    {
        $this->ensureSheet($jadwal);
        [, $unit, $month, $year] = $this->logistikReadTarget($request);
        [$view, $data] = $this->pdfView($jadwal, $unit, $month, $year);

        $period = LogistikJadwal::yearly($jadwal) ? (string) $year : sprintf('%02d_%d', $month, $year);
        $filename = sprintf('%s_%s_%s.pdf', preg_replace('/[^A-Za-z0-9]+/', '_', LogistikJadwal::sheet($jadwal)['title']), str_replace(' ', '_', $unit->name), $period);

        return $this->streamReportPdf($request, $view, $data, $filename, LogistikJadwal::orientation($jadwal));
    }

    /**
     * The PDF view and its data — reusable by the Laporan Logistik.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(string $jadwal, Unit $unit, int $month, int $year): array
    {
        $sheet = LogistikJadwal::sheet($jadwal);

        return ["logistik.jadwal.{$sheet['layout']}-pdf", [
            'sheet' => $sheet,
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'periodLabel' => LogistikJadwal::yearly($jadwal) ? 'Tahun '.$year : Indonesian::monthName($month).' '.$year,
            'columns' => LogistikJadwal::columns($jadwal, $month, $year),
            'rows' => $this->rows($jadwal, $unit, $month, $year, embedEvidence: true),
            'sections' => LogistikJadwal::sections($jadwal),
            'codes' => LogistikJadwal::codes($jadwal),
            'orientation' => LogistikJadwal::orientation($jadwal),
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * The date an Inspeksi 5S5R opens on: the one of the link (?day=), else
     * today in the current month, else the 1st.
     */
    private function activeDay(Request $request, int $month, int $year): int
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $requested = $request->integer('day');

        if ($requested >= 1 && $requested <= $daysInMonth) {
            return $requested;
        }

        $now = Carbon::now(PresenceRecorder::TIMEZONE);

        return $now->month === $month && $now->year === $year ? $now->day : 1;
    }

    private function ensureSheet(string $jadwal): void
    {
        abort_unless(LogistikJadwal::exists($jadwal), 404);
    }

    /**
     * Saved rows, or the sheet's default rows, with their computed summary
     * and eviden photo URLs (data URIs for the PDF). The IK sheet always lists
     * at least {@see LogistikJadwal::IK_ROWS} rows.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $jadwal, Unit $unit, int $month, int $year, bool $embedEvidence = false): array
    {
        if ($jadwal === 'shift') {
            return $this->shiftAttendance->rows($unit, $month, $year);
        }

        $columns = LogistikJadwal::columns($jadwal, $month, $year);
        $saved = $this->saved($jadwal, $unit, $month, $year);
        $officer = $this->officerEmployee($unit);
        $rows = $saved->isEmpty()
            ? array_map(fn (array $row, int $index): array => [
                ...$row,
                'employee_id' => $jadwal === 'shift' && $index === 0 ? $officer?->id : null,
            ], LogistikJadwal::defaultRows($jadwal, $columns, (string) ($officer?->name ?? '')), array_keys(LogistikJadwal::defaultRows($jadwal, $columns, (string) ($officer?->name ?? ''))))
            : $saved->map(fn (LogistikJadwalRow $r): array => [
                'section' => $r->section,
                'nama' => (string) ($r->nama ?? ''),
                'pic' => (string) ($r->pic ?? ''),
                'employee_id' => $r->employee_id,
                'days' => (array) ($r->days ?? []),
                'jadwal_off' => $r->jadwal_off ?? [],
                'day_notes' => (array) ($r->day_notes ?? []),
                'target' => $r->target,
                'keterangan' => (string) ($r->keterangan ?? ''),
                'evidence' => array_values((array) ($r->evidence ?? [])),
            ])->all();

        if (LogistikJadwal::yearly($jadwal)) {
            for ($n = count($rows); $n < LogistikJadwal::IK_ROWS; $n++) {
                $rows[] = ['section' => null, 'nama' => '', 'pic' => '', 'employee_id' => null, 'days' => [], 'target' => null, 'keterangan' => '', 'evidence' => []];
            }
        }

        $syncedDays = in_array($jadwal, ['5s5r', 'piket-patrol-check'], true)
            ? $this->realisasiSync->logistikSyncedDays($jadwal, $unit->id, $year, $month)
            : [];
        // Jadwal Kegiatan: each activity from its own input (user, 2026-12-23).
        $syncedByRow = $jadwal === 'kegiatan'
            ? $this->realisasiSync->kegiatanDaysForRows('logistik', $unit->id, $year, $month, array_map(fn (array $row): array => ['kegiatan' => $row['nama']], $rows))
            : [];

        return array_map(function (array $row, int $index) use ($jadwal, $columns, $syncedDays, $syncedByRow, $embedEvidence): array {
            [$syncedDays, $off] = JadwalRealisasiSync::withoutOffDays($syncedByRow[$index] ?? $syncedDays, $row['jadwal_off'] ?? []);
            $manual = (array) ($row['days'] ?? []);
            $mergedDays = $syncedDays !== []
                ? JadwalRealisasiSync::mergeDayMap($manual, $syncedDays, 'D')
                : $manual;

            if ($syncedDays !== []) {
                foreach ($syncedDays as $day) {
                    $mergedDays[(string) $day] = 'D';
                }
            }

            return [
                ...$row,
                'day_notes' => (object) ($row['day_notes'] ?? []),
                'days_manual' => (object) $manual,
                'synced_days' => $syncedDays,
                'jadwal_off' => $off,
                'days' => (object) $mergedDays,
                'evidence_urls' => array_values(array_filter(array_map(fn (string $path): ?string => $this->evidenceUrl($path, $embedEvidence), $row['evidence']))),
                'summary' => LogistikJadwal::summary($jadwal, $mergedDays, $row['target'], count($columns)),
            ];
        }, $rows, array_keys($rows));
    }

    /**
     * The kept photo paths (only this sheet's own folder) plus the new uploads.
     *
     * @param  list<string>  $kept
     * @param  list<UploadedFile>  $uploads
     * @return list<string>
     */
    private function evidence(string $jadwal, Unit $unit, array $kept, array $uploads): array
    {
        $folder = "logistik/{$jadwal}/{$unit->id}";
        $paths = array_values(array_filter($kept, fn (string $path): bool => str_starts_with($path, $folder.'/') && Storage::disk('public')->exists($path)));

        foreach ($uploads as $file) {
            $paths[] = $file->store($folder, 'public');
        }

        return array_slice($paths, 0, LogistikJadwal::EVIDENCE_PER_ROW);
    }

    /**
     * Foto eviden per row (user, 2026-12-28): the Patrol Checklist for an item with a
     * Tidak Normal (T) day, the Inspeksi 5S5R for every item that was dilaksanakan.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<string>  $validColumns
     * @param  Collection<int, LogistikJadwalRow>  $saved
     */
    private function requirePhotos(Request $request, string $jadwal, array $rows, array $validColumns, Collection $saved): void
    {
        $layout = LogistikJadwal::layout($jadwal);
        $code = $layout === 'patrol' ? 'T' : 'D';
        $marked = fn (?array $days): array => array_map(strval(...), array_keys(array_filter($days ?? [], fn (?string $day): bool => $day === $code)));
        $key = fn (?string $section, ?string $nama): string => $section.'::'.trim((string) $nama);
        $previous = $saved->keyBy(fn (LogistikJadwalRow $row): string => $key($row->section, $row->nama));

        $check = new RequiredEvidence(EvidenceInput::from("logistik-{$layout}"));
        foreach ($rows as $index => $row) {
            $days = array_intersect($marked($row['days'] ?? null), $validColumns);
            if ($days === []) {
                continue;
            }
            $old = $previous->get($key($row['section'] ?? null, $row['nama'] ?? null));
            $nama = trim((string) ($row['nama'] ?? ''));
            $check->photo(
                "evidence_files.{$index}",
                $nama !== '' ? $nama : 'baris '.($index + 1),
                array_filter((array) ($row['evidence'] ?? [])) !== []
                    || array_filter([...(array) $request->file("evidence_files.{$index}", []), ...(array) $request->file("rows.{$index}.evidence_files", [])]) !== [],
                $old !== null && empty($old->evidence) && RequiredEvidence::nothingNew($days, $marked($old->days)),
            );
        }
        $check->validate();
    }

    private function evidenceUrl(string $path, bool $embed): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        return $embed
            ? 'data:'.($disk->mimeType($path) ?: 'image/jpeg').';base64,'.base64_encode((string) $disk->get($path))
            : PublicMediaController::url($path);
    }

    /**
     * @return Collection<int, LogistikJadwalRow>
     */
    private function saved(string $jadwal, Unit $unit, int $month, int $year): Collection
    {
        return $this->periodQuery($jadwal, $unit, $month, $year)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @return Builder<LogistikJadwalRow>
     */
    private function periodQuery(string $jadwal, Unit $unit, int $month, int $year): Builder
    {
        return LogistikJadwalRow::query()->where('unit_id', $unit->id)->where('jadwal', $jadwal)
            ->where('year', $year)->where('month', $this->storedMonth($jadwal, $month));
    }

    /** The yearly IK sheet is stored with month 0. */
    private function storedMonth(string $jadwal, int $month): int
    {
        return LogistikJadwal::yearly($jadwal) ? 0 : $month;
    }

    /**
     * The unit's logistics officer, the default name & employee_id on the shift sheet.
     */
    private function officerEmployee(Unit $unit): ?Employee
    {
        return Employee::query()->where('unit_id', $unit->id)->where('is_active', true)
            ->where('position', 'like', '%logistik%')->orderBy('name')->first(['id', 'name']);
    }
}
