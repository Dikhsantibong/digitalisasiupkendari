<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PdmJadwal5s5r;
use App\Models\PdmJadwalMeta;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;
use App\Services\Pdm\PdmJadwalSigners;
use App\Services\Pdm\PdmPersonnel;
use App\Services\Pdm\WeeklyScheduleDays;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\UlReportScope;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class Program5s5rController extends Controller
{
    /**
     * The pelaksana rows of a new month (user, 2026-12-11: the PdM 5S5R table
     * lists who carries it out, like the Operasi one — one row for the PdM officers).
     */
    public const DEFAULT_PELAKSANA = [
        'OFFICER PdM & Matlev',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
        private readonly JadwalRealisasiSync $realisasiSync,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo(PermissionName::PdmInputView) ||
            $user->hasPermissionTo(PermissionName::PdmLaporanView),
            403
        );

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unitId = (int) ($request->integer('unit_id') ?: $units->first()->id);
        $unit = Unit::query()->with('serviceUnit')->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isSunday = $date->isSunday();
            $isSaturday = $date->isSaturday();
            $isHoliday = $holiday !== null;

            // Singkatan 2 huruf standar Indonesia (JM, SB, MG, SN, SL, RB, KM)
            $dow = match ($date->dayOfWeek) {
                Carbon::MONDAY => 'SN',
                Carbon::TUESDAY => 'SL',
                Carbon::WEDNESDAY => 'RB',
                Carbon::THURSDAY => 'KM',
                Carbon::FRIDAY => 'JM',
                Carbon::SATURDAY => 'SB',
                Carbon::SUNDAY => 'MG',
            };

            return [
                'day' => $day,
                'dow' => $dow,
                'is_sunday' => $isSunday,
                'is_weekend' => $isSaturday || $isSunday,
                'is_holiday' => $isHoliday,
                'is_red' => $isSaturday || $isSunday || $isHoliday,
                'holiday' => $holiday?->description,
            ];
        })->all();

        // PIC choices: the unit's PdM personnel and Pemeliharaan staff (user, 2026-12-22),
        // plus a PIC already saved on a row so its name keeps showing.
        $employees = PdmPersonnel::picCandidates($unit);
        $savedPics = PdmJadwal5s5r::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->whereNotNull('employee_id')->pluck('employee_id')->diff($employees->pluck('id'));
        if ($savedPics->isNotEmpty()) {
            $employees = $employees->concat(Employee::query()->whereKey($savedPics)->get(['id', 'name', 'nip', 'position', 'signature_path']));
        }

        $meta = PdmJadwalMeta::query()->firstOrNew([
            'unit_id' => $unit->id,
            'type' => '5s5r',
            'year' => $year,
            'month' => $month,
        ]);

        if (! $meta->exists) {

            $meta->doc_number = $meta->doc_number ?: 'PLN-NP-UPKDR/JADWAL-5S5R-PDM';
            $meta->revision = $meta->revision ?: '00';
            $meta->effective_date = $meta->effective_date ?: Carbon::create($year, $month, 1)->locale('id')->isoFormat('D MMMM Y');
            $meta->page_number = $meta->page_number ?: '1 dari 1';

        }
        // Signers by name (Data Pegawai), never the jabatan text.
        $meta = app(PdmJadwalSigners::class)->apply($meta, $unit, '5s5r');

        $savedRecords = PdmJadwal5s5r::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        // Old months saved one row per S: show them as the single pelaksana row.
        $savedRecords = PdmJadwal5s5r::collapseLegacyRows($savedRecords);

        $syncedDays = $this->realisasiSync->pdm5s5rDays($unit->id, $year, $month);

        if ($savedRecords->isEmpty()) {
            $baseRows = collect(self::DEFAULT_PELAKSANA)->map(fn (string $uraian, int $idx): array => [
                'id' => null,
                'no_urut' => $idx + 1,
                'employee_id' => null,
                'uraian' => $uraian,
                'rencana' => [],
                'realisasi' => [],
                // Once a week: as many as the weeks of the month.
                'target' => (int) ceil($daysInMonth / 7),
                'keterangan' => '',
                'sort_order' => $idx,
            ])->all();
        } else {
            $baseRows = $savedRecords->map(fn (PdmJadwal5s5r $r, int $idx): array => [
                'id' => $r->id,
                'no_urut' => $r->no_urut ?? ($idx + 1),
                'employee_id' => $r->employee_id,
                'uraian' => $r->uraian,
                'rencana' => $r->rencana ?? [],
                'realisasi' => $r->realisasi ?? [],
                'target' => $r->target,
                'keterangan' => $r->keterangan ?? '',
                'sort_order' => $r->sort_order ?? $idx,
            ])->all();
        }

        $rows = array_map(function (array $row) use ($syncedDays): array {
            $manual = array_values(array_map('intval', (array) ($row['realisasi'] ?? [])));

            return [
                ...$row,
                'realisasi_manual' => $manual,
                'realisasi_input' => $syncedDays,
                'realisasi' => JadwalRealisasiSync::mergeDays($manual, $syncedDays),
            ];
        }, $baseRows);

        // Resolve signature preview URLs for UI
        $signatureMengetahui = $this->resolveSignatureUrl($meta->mengetahui_employee_id);
        $signatureDisetujui = $this->resolveSignatureUrl($meta->disetujui_employee_id);
        $signatureDibuat = $this->resolveSignatureUrl($meta->dibuat_employee_id);

        return Inertia::render('pdm/jadwal/program-5s-5r/index', [
            'unit' => [
                'id' => $unit->id,
                'name' => $unit->name,
                'service_unit_id' => $unit->service_unit_id,
                'service_unit_name' => $unit->serviceUnit?->name,
            ],
            'filters' => [
                'unit_id' => $unit->id,
                'month' => $month,
                'year' => $year,
            ],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range($now->year - 3, $now->year + 1),
                'employees' => $employees->map(fn (Employee $e): array => [
                    'id' => $e->id,
                    'name' => $e->name,
                    'nip' => $e->nip,
                    'position' => $e->position,
                    'has_signature' => ! empty($e->signature_path),
                ])->all(),
            ],
            'days' => $days,
            'rows' => $rows,
            'meta' => [
                'id' => $meta->id,
                'doc_number' => $meta->doc_number,
                'revision' => $meta->revision,
                'effective_date' => $meta->effective_date,
                'page_number' => $meta->page_number,
                'mengetahui_employee_id' => $meta->mengetahui_employee_id,
                'mengetahui_nama' => $meta->mengetahui_nama,
                'mengetahui_jabatan' => $meta->mengetahui_jabatan,
                'mengetahui_signature' => $signatureMengetahui,
                'disetujui_employee_id' => $meta->disetujui_employee_id,
                'disetujui_nama' => $meta->disetujui_nama,
                'disetujui_jabatan' => $meta->disetujui_jabatan,
                'disetujui_signature' => $signatureDisetujui,
                'dibuat_employee_id' => $meta->dibuat_employee_id,
                'dibuat_nama' => $meta->dibuat_nama,
                'dibuat_jabatan' => $meta->dibuat_jabatan,
                'dibuat_signature' => $signatureDibuat,
            ],
            'can_write' => $user->hasPermissionTo(PermissionName::PdmInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::PdmInputWrite), 403);

        $unitId = $request->integer('unit_id');
        $unit = Unit::query()->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'meta' => ['nullable', 'array'],
            'meta.doc_number' => ['nullable', 'string', 'max:100'],
            'meta.revision' => ['nullable', 'string', 'max:20'],
            'meta.effective_date' => ['nullable', 'string', 'max:50'],
            'meta.page_number' => ['nullable', 'string', 'max:30'],
            'meta.mengetahui_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'meta.mengetahui_nama' => ['nullable', 'string', 'max:150'],
            'meta.mengetahui_jabatan' => ['nullable', 'string', 'max:150'],
            'meta.disetujui_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'meta.disetujui_nama' => ['nullable', 'string', 'max:150'],
            'meta.disetujui_jabatan' => ['nullable', 'string', 'max:150'],
            'meta.dibuat_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'meta.dibuat_nama' => ['nullable', 'string', 'max:150'],
            'meta.dibuat_jabatan' => ['nullable', 'string', 'max:150'],
            'rows' => ['present', 'array'],
            'rows.*.no_urut' => ['nullable', 'integer'],
            'rows.*.employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('unit_id', $unit->id)],
            'rows.*.uraian' => ['required', 'string', 'max:255'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.target' => ['nullable', 'integer', 'min:0'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
            'rows.*.sort_order' => ['nullable', 'integer'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $before = $this->notifier->todayScheduleRecipientKeys('pdm:5s-5r', $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $user, $unitId, $month, $year): void {
            if (! empty($validated['meta'])) {
                PdmJadwalMeta::query()->updateOrCreate(
                    [
                        'unit_id' => $unitId,
                        'type' => '5s5r',
                        'year' => $year,
                        'month' => $month,
                    ],
                    [
                        'doc_number' => $validated['meta']['doc_number'] ?? null,
                        'revision' => $validated['meta']['revision'] ?? '00',
                        'effective_date' => $validated['meta']['effective_date'] ?? null,
                        'page_number' => $validated['meta']['page_number'] ?? '1 dari 1',
                        'mengetahui_employee_id' => $validated['meta']['mengetahui_employee_id'] ?? null,
                        'mengetahui_nama' => $validated['meta']['mengetahui_nama'] ?? null,
                        'mengetahui_jabatan' => $validated['meta']['mengetahui_jabatan'] ?? null,
                        'disetujui_employee_id' => $validated['meta']['disetujui_employee_id'] ?? null,
                        'disetujui_nama' => $validated['meta']['disetujui_nama'] ?? null,
                        'disetujui_jabatan' => $validated['meta']['disetujui_jabatan'] ?? null,
                        'dibuat_employee_id' => $validated['meta']['dibuat_employee_id'] ?? null,
                        'dibuat_nama' => $validated['meta']['dibuat_nama'] ?? null,
                        'dibuat_jabatan' => $validated['meta']['dibuat_jabatan'] ?? null,
                    ]
                );
            }

            PdmJadwal5s5r::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month)
                ->delete();

            $cleanDays = fn ($arr) => collect($arr ?? [])
                ->map(fn ($d): int => (int) $d)
                ->filter(fn ($d): bool => $d >= 1 && $d <= 31)
                ->unique()
                ->sort()
                ->values()
                ->all();

            foreach ($validated['rows'] as $idx => $r) {
                PdmJadwal5s5r::query()->create([
                    'unit_id' => $unitId,
                    'year' => $year,
                    'month' => $month,
                    'no_urut' => $r['no_urut'] ?? ($idx + 1),
                    'employee_id' => isset($r['employee_id']) && $r['employee_id'] !== '' ? (int) $r['employee_id'] : null,
                    'uraian' => $r['uraian'],
                    'rencana' => $cleanDays($r['rencana'] ?? []),
                    'realisasi' => $cleanDays($r['realisasi'] ?? []),
                    'target' => (int) ($r['target'] ?? 4),
                    'keterangan' => $r['keterangan'] ?? null,
                    'sort_order' => (int) ($r['sort_order'] ?? $idx),
                    'input_by' => $user->id,
                ]);
            }
        });

        $this->notifier->scheduleUpdated($unit, 'pdm:5s-5r', $month, $year, $user, $before);
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Jadwal Pelaksanaan 5S5R PdM {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal Pelaksanaan 5S5R PdM Pembangkit berhasil disimpan.',
        ]);
    }

    /**
     * Auto-fill `rencana` (and `target` = planned days) once a week — Jumat or
     * the closest workday of the week ({@see WeeklyScheduleDays}, user 2026-12-11),
     * keeping existing `realisasi` and `meta` untouched.
     */
    public function autoFill(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::PdmInputWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['nullable', 'array'],
            'rows.*.no_urut' => ['nullable', 'integer'],
            'rows.*.employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('unit_id', $unit->id)],
            'rows.*.uraian' => ['nullable', 'string', 'max:255'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.target' => ['nullable', 'integer', 'min:0'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
            'rows.*.sort_order' => ['nullable', 'integer'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        // Once a week, on Jumat or the closest workday of the week (user, 2026-12-11).
        $weeklyDays = app(WeeklyScheduleDays::class)->days($year, $month, WeeklyScheduleDays::FRIDAY);

        if ($weeklyDays === []) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => "Tidak ada hari kerja pada periode {$month}/{$year}.",
            ]);
        }

        $postedRows = collect($validated['rows'] ?? [])
            ->filter(fn (array $r): bool => trim((string) ($r['uraian'] ?? '')) !== '')
            ->values()
            ->all();

        if ($postedRows !== []) {
            $sourceRows = $postedRows;
        } else {
            $saved = PdmJadwal5s5r::query()
                ->where('unit_id', $unit->id)
                ->where('year', $year)
                ->where('month', $month)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            $saved = PdmJadwal5s5r::collapseLegacyRows($saved);

            $sourceRows = $saved->isEmpty()
                ? collect(self::DEFAULT_PELAKSANA)->map(fn (string $uraian, int $idx): array => [
                    'no_urut' => $idx + 1,
                    'employee_id' => null,
                    'uraian' => $uraian,
                    'rencana' => [],
                    'realisasi' => [],
                    'target' => 0,
                    'keterangan' => null,
                    'sort_order' => $idx,
                ])->all()
                : $saved->map(fn (PdmJadwal5s5r $r, int $idx): array => [
                    'no_urut' => $r->no_urut ?? ($idx + 1),
                    'employee_id' => $r->employee_id,
                    'uraian' => $r->uraian,
                    'rencana' => $r->rencana ?? [],
                    'realisasi' => $r->realisasi ?? [],
                    'target' => $r->target,
                    'keterangan' => $r->keterangan,
                    'sort_order' => $r->sort_order ?? $idx,
                ])->all();
        }

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $cleanDays = fn ($arr): array => collect($arr ?? [])
            ->map(fn ($d): int => (int) $d)
            ->filter(fn (int $d): bool => $d >= 1 && $d <= $daysInMonth)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $before = $this->notifier->todayScheduleRecipientKeys('pdm:5s-5r', $unit->id, $month, $year);

        DB::transaction(function () use ($sourceRows, $weeklyDays, $user, $unit, $month, $year, $cleanDays): void {
            PdmJadwal5s5r::query()
                ->where('unit_id', $unit->id)
                ->where('year', $year)
                ->where('month', $month)
                ->delete();

            foreach ($sourceRows as $idx => $r) {
                $empId = ! empty($r['employee_id']) ? (int) $r['employee_id'] : null;
                $rencana = $cleanDays($weeklyDays);

                PdmJadwal5s5r::query()->create([
                    'unit_id' => $unit->id,
                    'year' => $year,
                    'month' => $month,
                    'no_urut' => $r['no_urut'] ?? ($idx + 1),
                    'employee_id' => $empId,
                    'uraian' => trim((string) $r['uraian']),
                    'rencana' => $rencana,
                    'realisasi' => $cleanDays($r['realisasi'] ?? []),
                    'target' => count($rencana),
                    'keterangan' => $r['keterangan'] ?? null,
                    'sort_order' => (int) ($r['sort_order'] ?? $idx),
                    'input_by' => $user->id,
                ]);
            }
        });

        $this->notifier->scheduleUpdated($unit, 'pdm:5s-5r', $month, $year, $user, $before);
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Isi otomatis Jadwal 5S5R PdM (1x seminggu) {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Rencana jadwal 5S5R PdM berhasil diisi otomatis: 1 kali seminggu (Jumat, atau hari kerja terdekat). Realisasi tidak berubah.',
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo(PermissionName::PdmInputView) ||
            $user->hasPermissionTo(PermissionName::PdmLaporanView),
            403
        );

        $unitId = (int) $request->integer('unit_id');
        $unit = Unit::query()->with('serviceUnit')->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        [$view, $data] = $this->pdfView($unit, $month, $year);
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');

        $filename = sprintf(
            'Jadwal_Pelaksanaan_5S5R_PdM_%s_%02d_%d.pdf',
            str_replace(' ', '_', $unit->name),
            $month,
            $year
        );

        return $pdf->stream($filename);
    }

    /**
     * The PDF view and its data for one unit & period — shared by the PDF and
     * the editable Laporan PdM document.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year): array
    {
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isSunday = $date->isSunday();
            $isSaturday = $date->isSaturday();
            $isHoliday = $holiday !== null;

            $dow = match ($date->dayOfWeek) {
                Carbon::MONDAY => 'SN',
                Carbon::TUESDAY => 'SL',
                Carbon::WEDNESDAY => 'RB',
                Carbon::THURSDAY => 'KM',
                Carbon::FRIDAY => 'JM',
                Carbon::SATURDAY => 'SB',
                Carbon::SUNDAY => 'MG',
            };

            return [
                'day' => $day,
                'dow' => $dow,
                'is_sunday' => $isSunday,
                'is_weekend' => $isSaturday || $isSunday,
                'is_holiday' => $isHoliday,
                'is_red' => $isSaturday || $isSunday || $isHoliday,
                'holiday' => $holiday?->description,
            ];
        })->all();

        $meta = UlReportScope::first(
            PdmJadwalMeta::query()
                ->where('unit_id', $unit->id)
                ->where('type', '5s5r')
                ->where('year', $year)
                ->where('month', $month),
        );
        $meta = app(PdmJadwalSigners::class)->apply($meta, $unit, '5s5r');

        $syncedDays = $this->realisasiSync->pdm5s5rDays($unit->id, $year, $month);
        $rows = PdmJadwal5s5r::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $rows = PdmJadwal5s5r::collapseLegacyRows($rows);

        if ($syncedDays !== []) {
            $rows->each(function (PdmJadwal5s5r $row) use ($syncedDays): void {
                $row->realisasi = JadwalRealisasiSync::mergeDays((array) ($row->realisasi ?? []), $syncedDays);
            });
        }

        // Signatures follow the PdM report approval workflow (never master-profile Employee::signature_path).
        $signatureMengetahui = null;
        $signatureDisetujui = null;
        $signatureDibuat = null;
        $workflowMarks = app(FormulirSignatureService::class)->workflowMarks(ReportModule::Pdm, $unit, (int) $month, (int) $year);

        ['logoLeft' => $logoLeft, 'logoRight' => $logoRight] = JadwalPdf::logos();

        $monthName = Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM');

        return ['pdm.jadwal.program-5s-5r-pdf', [
            'unit' => $unit,
            'year' => $year,
            'month' => $month,
            'month_name' => $monthName,
            'days' => $days,
            'rows' => $rows,
            'meta' => $meta,
            'logoLeft' => $logoLeft,
            'logoRight' => $logoRight,
            'signatureMengetahui' => $signatureMengetahui,
            'signatureDisetujui' => $signatureDisetujui,
            'signatureDibuat' => $signatureDibuat,
            'workflowMarks' => $workflowMarks,
        ]];
    }

    private function resolveSignatureUrl(?int $employeeId): ?string
    {
        if (! $employeeId) {
            return null;
        }

        $employee = Employee::find($employeeId);
        if (! $employee || empty($employee->signature_path)) {
            return null;
        }

        return Storage::disk('public')->url($employee->signature_path);
    }

    private function resolveSignatureBase64(?int $employeeId): ?string
    {
        if (! $employeeId) {
            return null;
        }

        $employee = Employee::find($employeeId);
        if (! $employee || empty($employee->signature_path)) {
            return null;
        }

        if (! Storage::disk('public')->exists($employee->signature_path)) {
            return null;
        }

        $path = Storage::disk('public')->path($employee->signature_path);
        if (! is_file($path)) {
            return null;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            default => 'application/octet-stream',
        };

        return 'data:'.$mime.';base64,'.base64_encode($content);
    }
}
