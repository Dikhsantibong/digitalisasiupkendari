<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\OperasiInventarisJadwal;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jadwal Inventarisasi Tools & Material Operasi. Baris RENC & REAL harian;
 * rencana/realisasi = jumlah tanda, kinerja = realisasi ÷ target.
 */
class InventarisController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
        private readonly JadwalRealisasiSync $realisasiSync,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiInputView) || $user->hasPermissionTo(PermissionName::OperasiLaporanView), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $syncedDays = $this->realisasiSync->operasiInventarisDays($unit->id, $year, $month);
        $baseRows = $this->baseRows($unit->id, $month, $year);

        $rows = array_map(function (array $row) use ($syncedDays): array {
            $manual = array_values(array_map('intval', (array) ($row['realisasi'] ?? [])));

            return [
                ...$row,
                'realisasi_manual' => $manual,
                'realisasi_input' => $syncedDays,
                'realisasi' => JadwalRealisasiSync::mergeDays($manual, $syncedDays),
            ];
        }, $baseRows);

        return Inertia::render('operasi/jadwal/inventarisasi-tools/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => ['units' => $units->all(), 'years' => range($now->year - 3, $now->year + 1)],
            'days_in_month' => $daysInMonth,
            'rows' => $rows,
            'can_write' => $user->hasPermissionTo(PermissionName::OperasiInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiInputWrite), 403);
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['array'],
            'rows.*.uraian' => ['required', 'string', 'max:255'],
            'rows.*.shift' => ['nullable', 'string', 'max:50'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.target' => ['nullable', 'integer', 'min:0'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $clean = fn ($d) => collect($d ?? [])->map(fn ($x) => (int) $x)->filter(fn ($x) => $x >= 1 && $x <= 31)->unique()->values()->all();
        $before = $this->notifier->todayScheduleRecipientKeys('operasi:inventarisasi-tools', $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $unit, $month, $year, $user, $clean): void {
            OperasiInventarisJadwal::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->delete();
            foreach ($validated['rows'] ?? [] as $i => $row) {
                OperasiInventarisJadwal::query()->create([
                    'unit_id' => $unit->id, 'year' => $year, 'month' => $month, 'no_urut' => $i + 1,
                    'uraian' => $row['uraian'], 'shift' => $row['shift'] ?? null, 'rencana' => $clean($row['rencana'] ?? []), 'realisasi' => $clean($row['realisasi'] ?? []),
                    'target' => (int) ($row['target'] ?? 0), 'sort_order' => $i, 'input_by' => $user->id,
                ]);
            }
        });

        $this->notifier->scheduleUpdated($unit, 'operasi:inventarisasi-tools', $month, $year, $user, $before);
        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Jadwal Inventarisasi Tools & Material {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Jadwal Inventarisasi Tools & Material berhasil disimpan.']);
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiInputView) || $user->hasPermissionTo(PermissionName::OperasiLaporanView), 403);

        $unit = Unit::query()->with('serviceUnit')->findOrFail((int) $request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);

        [$view, $data] = $this->pdfView($unit, $month, $year);
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');

        return $pdf->download('Jadwal_Inventarisasi_Tools_'.str_replace(' ', '_', $unit->name)."_{$month}_{$year}.pdf");
    }

    /**
     * The PDF view and its data for one unit & period — shared by the PDF and
     * the Laporan Operasi Pembangkit document.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year): array
    {
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $syncedDays = $this->realisasiSync->operasiInventarisDays($unit->id, $year, $month);

        // Same rows as the page: the default row when nothing is saved yet, so
        // the realisasi synced from the input still prints.
        $rows = array_map(function (array $r) use ($syncedDays): array {
            $rencana = array_map('intval', (array) ($r['rencana'] ?? []));
            $realisasi = JadwalRealisasiSync::mergeDays((array) ($r['realisasi'] ?? []), $syncedDays);
            $re = count($realisasi);
            $target = (int) $r['target'];

            return [
                'pelaksana' => trim(($r['uraian'] ?? '').($r['shift'] ? ' — '.$r['shift'] : '')),
                'rencana' => $rencana,
                'realisasi' => $realisasi,
                'rencana_count' => count($rencana),
                'target' => $target,
                'realisasi_count' => $re,
                'performance' => $target > 0 ? (int) round(($re / $target) * 100) : 0,
            ];
        }, $this->baseRows($unit->id, $month, $year));

        return ['operasi.jadwal.program-5s-5r-pdf', [
            'unit' => $unit, 'month' => $month, 'year' => $year, 'monthName' => JadwalPdf::monthName($month),
            'daysInMonth' => $daysInMonth, 'rows' => $rows,
            'has_saved' => OperasiInventarisJadwal::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->exists(),
            'barTitle' => 'JADWAL INVENTARISASI TOOLS DAN MATERIAL OPERASI', ...JadwalPdf::logos(),
        ]];
    }

    /**
     * The saved rows of the period, or the default row when none are saved.
     *
     * @return list<array{id: int|null, uraian: string, shift: string, rencana: array<int, mixed>, realisasi: array<int, mixed>, target: int}>
     */
    private function baseRows(int $unitId, int $month, int $year): array
    {
        $saved = OperasiInventarisJadwal::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)->orderBy('sort_order')->orderBy('id')->get();

        if ($saved->isEmpty()) {
            return [['id' => null, 'uraian' => 'Inventarisasi Tools & Material Operasi', 'shift' => 'JADWAL', 'rencana' => [], 'realisasi' => [], 'target' => 5]];
        }

        return $saved->map(fn (OperasiInventarisJadwal $r): array => ['id' => $r->id, 'uraian' => (string) $r->uraian, 'shift' => $r->shift ?? '', 'rencana' => $r->rencana ?? [], 'realisasi' => $r->realisasi ?? [], 'target' => (int) $r->target])->all();
    }
}
