<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\PdmJadwalPiketOnCall;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Notifications\EventNotifier;
use App\Services\Pdm\PdmPersonnel;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class JadwalPiketOnCallController extends Controller
{
    /** The one category of the PdM on-call sheet. */
    public const KATEGORI = 'PDM';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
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
            $isWeekend = $date->isSaturday() || $date->isSunday();
            $isHoliday = $holiday !== null;

            return [
                'day' => $day,
                'dow' => $date->locale('id')->isoFormat('dd'),
                'is_weekend' => $isWeekend,
                'is_holiday' => $isHoliday,
                'is_red' => $isWeekend || $isHoliday,
                'holiday' => $holiday?->description,
            ];
        })->all();

        $members = PdmPersonnel::unitMembers($unit);
        $memberByEmpId = $members->filter(fn (array $m): bool => $m['employee_id'] !== null)->keyBy('employee_id');

        $savedRecords = PdmJadwalPiketOnCall::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($savedRecords->isEmpty()) {
            // Default rows: pulled from all PdM users / employees of this unit.
            $rows = $members->map(function (array $member): array {
                return [
                    'id' => null,
                    'employee_id' => $member['employee_id'],
                    'user_id' => $member['user_id'],
                    'nama' => $member['name'],
                    'no_hp' => $member['phone'],
                    'kategori' => self::KATEGORI,
                    'target' => 15,
                    'rencana' => [],
                    'realisasi' => [],
                    'piket' => [],
                ];
            })->all();
        } else {
            $rows = $savedRecords->map(function (PdmJadwalPiketOnCall $r) use ($memberByEmpId): array {
                $rencana = PdmJadwalPiketOnCall::normalizeDays($r->piket);
                $realisasi = PdmJadwalPiketOnCall::normalizeDays($r->realisasi);
                $matched = $r->employee_id !== null ? $memberByEmpId->get($r->employee_id) : null;

                return [
                    'id' => $r->id,
                    'employee_id' => $r->employee_id,
                    'user_id' => $matched['user_id'] ?? null,
                    'nama' => $r->nama,
                    'no_hp' => $r->no_hp ?? '',
                    'kategori' => $r->kategori ?: self::KATEGORI,
                    'target' => $r->target ?: 15,
                    'rencana' => $rencana,
                    'realisasi' => $realisasi,
                    'piket' => $rencana,
                ];
            })->all();
        }

        return Inertia::render('pdm/jadwal/piket-on-call/index', [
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
                'personnel' => $members->values()->all(),
                // PIC choices of "Tambah Personil": PdM + Pemeliharaan (user, 2026-12-22) + Logistik + Project Leader (user, 2026-12-23).
                'pic_candidates' => PdmPersonnel::picMembers($unit)->all(),
            ],
            'days' => $days,
            'rows' => $rows,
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
            'rows' => ['array'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.employee_id' => ['nullable', 'integer'],
            'rows.*.nama' => ['required', 'string', 'max:255'],
            'rows.*.no_hp' => ['nullable', 'string', 'max:50'],
            'rows.*.kategori' => ['required', 'string', 'max:50'],
            'rows.*.target' => ['required', 'integer', 'min:0'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.piket' => ['nullable', 'array'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $before = $this->notifier->todayScheduleRecipientKeys('pdm:piket-on-call', $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $user, $unitId, $month, $year): void {
            $existingIds = [];

            foreach ($validated['rows'] ?? [] as $index => $row) {
                $rencana = PdmJadwalPiketOnCall::normalizeDays(
                    array_key_exists('rencana', $row) ? $row['rencana'] : ($row['piket'] ?? []),
                );
                $realisasi = PdmJadwalPiketOnCall::normalizeDays($row['realisasi'] ?? []);

                if (! empty($row['id'])) {
                    $record = PdmJadwalPiketOnCall::query()
                        ->where('id', $row['id'])
                        ->where('unit_id', $unitId)
                        ->first();

                    if ($record) {
                        $record->update([
                            'employee_id' => $row['employee_id'] ?? null,
                            'nama' => $row['nama'],
                            'no_hp' => $row['no_hp'] ?? null,
                            'kategori' => $row['kategori'] ?? self::KATEGORI,
                            'target' => (int) ($row['target'] ?? 15),
                            'piket' => $rencana,
                            'realisasi' => $realisasi,
                            'sort_order' => $index,
                            'input_by' => $user->id,
                        ]);
                        $existingIds[] = $record->id;

                        continue;
                    }
                }

                $newRecord = PdmJadwalPiketOnCall::create([
                    'unit_id' => $unitId,
                    'year' => $year,
                    'month' => $month,
                    'employee_id' => $row['employee_id'] ?? null,
                    'nama' => $row['nama'],
                    'no_hp' => $row['no_hp'] ?? null,
                    'kategori' => $row['kategori'] ?? self::KATEGORI,
                    'target' => (int) ($row['target'] ?? 15),
                    'piket' => $rencana,
                    'realisasi' => $realisasi,
                    'sort_order' => $index,
                    'input_by' => $user->id,
                ]);
                $existingIds[] = $newRecord->id;
            }

            $deleteQuery = PdmJadwalPiketOnCall::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month);

            if (! empty($existingIds)) {
                $deleteQuery->whereNotIn('id', $existingIds);
            }

            $deleteQuery->delete();
        });

        $this->notifier->scheduleUpdated($unit, 'pdm:piket-on-call', $month, $year, $user, $before);
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Jadwal Piket On Call PdM {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal Piket On Call PdM berhasil disimpan.',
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

        $safeUnitName = str_replace(' ', '_', $unit->name);

        return $pdf->download("Jadwal_Piket_OnCall_PdM_{$safeUnitName}_{$month}_{$year}.pdf");
    }

    /**
     * The PDF view & data of the sheet — also embedded in the Laporan PdM
     * (PdmDocumentBuilder::sources).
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
            $isWeekend = $date->isSaturday() || $date->isSunday();
            $isHoliday = $holiday !== null;

            return [
                'day' => $day,
                'is_red' => $isWeekend || $isHoliday,
            ];
        })->all();

        $records = PdmJadwalPiketOnCall::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Group by category (PDM)
        $groups = [];
        $romanNumerals = ['I', 'II', 'III', 'IV', 'V', 'VI'];
        $grouped = $records->groupBy('kategori');
        $runningIndex = 1;
        $catIndex = 0;

        foreach ($grouped as $kategoriName => $items) {
            $catRoman = $romanNumerals[$catIndex] ?? (string) ($catIndex + 1);
            $personnel = [];

            foreach ($items as $item) {
                $rencana = PdmJadwalPiketOnCall::normalizeDays($item->piket);
                $realisasiDays = PdmJadwalPiketOnCall::normalizeDays($item->realisasi);
                $totalRencana = count($rencana);
                $totalRealisasi = count($realisasiDays);
                $target = (int) ($item->target ?: 15);
                $performance = $target > 0 ? round(($totalRealisasi / $target) * 100) : 0;

                $personnel[] = [
                    'no' => $runningIndex++,
                    'nama' => $item->nama,
                    'no_hp' => $item->no_hp ?? '',
                    'target' => $target,
                    'total_rencana' => $totalRencana,
                    'realisasi' => $totalRealisasi,
                    'performance' => $performance,
                    'rencana' => $rencana,
                    'realisasi_days' => $realisasiDays,
                    'piket' => $rencana,
                ];
            }

            $groups[] = [
                'roman' => $catRoman,
                'kategori' => $kategoriName,
                'personnel' => $personnel,
            ];
            $catIndex++;
        }

        $monthNames = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];
        $monthName = $monthNames[$month] ?? '';

        $logoLeftPath = public_path('logo/sidebar-logo.png');
        $logoRightPath = public_path('logo/mkp.jpg');
        $logoLeft = file_exists($logoLeftPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoLeftPath)) : null;
        $logoRight = file_exists($logoRightPath) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoRightPath)) : null;

        return ['pdm.jadwal.piket-on-call-pdf', [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => $monthName,
            'days' => $days,
            'groups' => $groups,
            'logoLeft' => $logoLeft,
            'logoRight' => $logoRight,
        ]];
    }
}
