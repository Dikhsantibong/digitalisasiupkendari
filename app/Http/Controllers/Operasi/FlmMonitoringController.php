<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\Employee;
use App\Models\OperasiFlmMonitoring;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operator\MutasiShiftWindow;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\PdfPhoto;
use App\Support\RequiredEvidence;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Input Operasi "Monitoring FLM": the first line maintenance findings of a
 * unit & month — mesin/peralatan, tanggal, masalah awal, kondisi awal actions
 * (bersihkan, lumasi, kencangkan, perbaikan koneksi, lainnya), kondisi akhir,
 * catatan FLM and status Open/Close, with an eviden photo of the kondisi
 * awal and of the kondisi akhir. At least {@see self::MIN_ROWS} numbered
 * rows, like the paper form. PDF A4 landscape; Excel from the page.
 */
class FlmMonitoringController extends Controller
{
    use AuthorizesFieldInput;
    use RendersReportPdf;

    public const MIN_ROWS = 10;

    /** The eviden photo columns => label. */
    public const PHOTOS = ['foto_awal' => 'Kondisi Awal', 'foto_akhir' => 'Kondisi Akhir'];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        [$units, $unit, $month, $year] = $this->target($request);

        return Inertia::render('operasi/input/flm-monitoring/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all(),
                'years' => range(Carbon::now()->year - 3, Carbon::now()->year + 1),
                'kondisi_awal' => OperasiFlmMonitoring::KONDISI_AWAL,
            ],
            // Only the saved findings (one blank row on an empty month): a row deleted and saved stays gone.
            'rows' => $this->rows($unit, $month, $year, minRows: 1),
            'has_saved' => $this->saved($unit, $month, $year)->isNotEmpty(),
            'can_write' => $this->allowsFieldInput($request->user(), PermissionName::OperasiInputWrite, PermissionName::OperasiLapanganFlmMonitoring),
            'focus_date' => $this->focusDate($request, $month, $year),
        ]);
    }

    /**
     * The day a to-do link opens (`?tanggal=Y-m-d`, e.g. a missed FLM task on
     * the Beranda; user, 2026-12-22): only a valid date inside the shown month.
     */
    private function focusDate(Request $request, int $month, int $year): ?string
    {
        $tanggal = $request->query('tanggal');

        if (! is_string($tanggal) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) !== 1) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $tanggal);
        } catch (\Throwable) {
            return null;
        }

        return $date->format('Y-m-d') === $tanggal && $date->month === $month && $date->year === $year ? $tanggal : null;
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiInputWrite, PermissionName::OperasiLapanganFlmMonitoring), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['present', 'array', 'max:200'],
            'rows.*.mesin' => ['nullable', 'string', 'max:255'],
            'rows.*.tanggal' => ['nullable', 'date'],
            'rows.*.jam' => ['nullable', 'string', 'regex:/^\d{1,2}[:.]\d{2}$/'],
            'rows.*.masalah' => ['nullable', 'string', 'max:255'],
            'rows.*.kondisi_awal' => ['nullable', 'array'],
            'rows.*.kondisi_awal.*' => [Rule::in(array_keys(OperasiFlmMonitoring::KONDISI_AWAL))],
            'rows.*.kondisi_akhir' => ['nullable', 'string', 'max:255'],
            'rows.*.catatan' => ['nullable', 'string', 'max:255'],
            'rows.*.status' => ['required', Rule::in(['open', 'close'])],
            'rows.*.kategori' => ['nullable', Rule::in([OperasiFlmMonitoring::KATEGORI_RUTIN, OperasiFlmMonitoring::KATEGORI_NON_RUTIN])],
            // The finding's key: its reporter (name & shift) and closure survive the save-all.
            'rows.*.uid' => ['nullable', 'string', 'max:36'],
            // A kept photo is its stored path; a new one is uploaded as {column}_file.
            'rows.*.foto_awal' => ['nullable', 'string', 'max:255'],
            'rows.*.foto_akhir' => ['nullable', 'string', 'max:255'],
            'rows.*.foto_awal_file' => ['nullable', 'image', 'max:5120'],
            'rows.*.foto_akhir_file' => ['nullable', 'image', 'max:5120'],
        ]);

        $unit = Unit::query()->findOrFail($validated['unit_id']);
        abort_unless($user->canAccessUnit($unit), 403);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $folder = "operasi-flm/{$unit->id}";
        $previousPhotos = $this->saved($unit, $month, $year)
            ->flatMap(fn (OperasiFlmMonitoring $r): array => array_filter([$r->foto_awal, $r->foto_akhir]))->all();
        $keptPhotos = [];
        $previous = $this->saved($unit, $month, $year)->filter(fn (OperasiFlmMonitoring $r): bool => $r->uid !== null)->keyBy('uid');
        $employee = Employee::query()->where('user_id', $user->id)->where('is_active', true)->first();
        $now = Carbon::now();
        $this->requirePhotos($request, $validated['rows'], $previous, $folder);

        DB::transaction(function () use ($validated, $request, $unit, $month, $year, $user, $folder, &$keptPhotos, $previous, $employee, $now): void {
            OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->delete();

            $number = 0;
            foreach ($validated['rows'] as $index => $row) {
                $text = fn (string $key): ?string => trim((string) ($row[$key] ?? '')) ?: null;
                $photos = [];
                foreach (array_keys(self::PHOTOS) as $column) {
                    $upload = $request->file("rows.{$index}.{$column}_file");
                    $kept = is_string($row[$column] ?? null) && str_starts_with($row[$column], $folder.'/') ? $row[$column] : null;
                    $photos[$column] = $upload instanceof UploadedFile ? $upload->store($folder, 'public') : $kept;
                }

                if ($text('mesin') === null && $text('masalah') === null && empty($row['tanggal']) && array_filter($photos) === []) {
                    continue;
                }
                $keptPhotos = [...$keptPhotos, ...array_filter($photos)];
                $old = isset($row['uid']) ? $previous->get($row['uid']) : null;
                $closedBefore = $old !== null && $old->status === 'close';
                $jam = array_key_exists('jam', $row) ? MutasiShiftWindow::formatTime($row['jam']) : $old?->jam;

                if ($jam !== null) {
                    $shiftPeriod = ucfirst((string) MutasiShiftWindow::shiftForTime($jam));
                    $reguMatch = null;
                    if (preg_match('/Regu\s+([A-Z])/i', (string) ($old?->reporter_shift ?? ''), $m) === 1) {
                        $reguMatch = strtoupper($m[1]);
                    } elseif (! empty($employee?->regu)) {
                        $reguMatch = strtoupper((string) $employee->regu);
                    }
                    $reporterShift = $reguMatch !== null ? "{$shiftPeriod} · Regu {$reguMatch}" : $shiftPeriod;
                } else {
                    $reporterShift = $old !== null ? $old->reporter_shift : OperasiFlmMonitoring::shiftLabel($employee);
                }

                OperasiFlmMonitoring::query()->create([
                    'uid' => $old?->uid ?? (string) Str::uuid(),
                    // Who reported it (name & shift) stays the first reporter.
                    'reported_by' => $old !== null ? $old->reported_by : $user->id,
                    'reporter_name' => $old !== null ? $old->reporter_name : ($employee?->name ?? $user->name),
                    'reporter_shift' => $reporterShift,
                    'reported_at' => $old?->reported_at ?? $now,
                    // Closed: who and when (kept while it stays closed).
                    'closed_by' => $row['status'] === 'close' ? ($closedBefore ? $old->closed_by : $user->id) : null,
                    'closed_by_name' => $row['status'] === 'close' ? ($closedBefore ? $old->closed_by_name : ($employee?->name ?? $user->name)) : null,
                    'closed_at' => $row['status'] === 'close' ? ($closedBefore ? $old->closed_at : $now) : null,
                    'unit_id' => $unit->id,
                    'year' => $year,
                    'month' => $month,
                    'no_urut' => ++$number,
                    'mesin' => $text('mesin'),
                    'tanggal' => $row['tanggal'] ?? null,
                    'jam' => $jam,
                    'masalah' => $text('masalah'),
                    'kondisi_awal' => array_values(array_unique((array) ($row['kondisi_awal'] ?? []))),
                    'kondisi_akhir' => $text('kondisi_akhir'),
                    'foto_awal' => $photos['foto_awal'],
                    'foto_akhir' => $photos['foto_akhir'],
                    'catatan' => $text('catatan'),
                    'status' => $row['status'],
                    'kategori' => $row['kategori'] ?? $old?->kategori ?? OperasiFlmMonitoring::KATEGORI_RUTIN,
                    'source_key' => $old?->source_key,
                    'input_by' => $user->id,
                ]);
            }
        });

        // Photos removed or replaced in this save are deleted from the disk.
        Storage::disk('public')->delete(array_values(array_diff($previousPhotos, $keptPhotos)));

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Monitoring FLM {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Monitoring FLM berhasil disimpan.']);

        return back();
    }

    /**
     * Every finding needs its foto kondisi awal, a closed one its foto kondisi akhir too (user, 2026-12-28).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  Collection<string, OperasiFlmMonitoring>  $previous  this month's findings by uid
     */
    private function requirePhotos(Request $request, array $rows, Collection $previous, string $folder): void
    {
        $check = new RequiredEvidence(EvidenceInput::OperasiFlmAwal);
        foreach ($rows as $index => $row) {
            $has = [];
            foreach (array_keys(self::PHOTOS) as $column) {
                $has[$column] = $request->file("rows.{$index}.{$column}_file") instanceof UploadedFile
                    || (is_string($row[$column] ?? null) && str_starts_with($row[$column], $folder.'/'));
            }
            $mesin = trim((string) ($row['mesin'] ?? ''));
            $masalah = trim((string) ($row['masalah'] ?? ''));
            if ($mesin === '' && $masalah === '' && empty($row['tanggal']) && ! in_array(true, $has, true)) {
                continue;
            }

            $old = isset($row['uid']) ? $previous->get($row['uid']) : null;
            $name = 'temuan #'.($index + 1).($mesin !== '' ? " ({$mesin})" : '');
            $check->photo("rows.{$index}.foto_awal", "kondisi awal {$name}", $has['foto_awal'], $old !== null && $old->foto_awal === null);
            if ($row['status'] === 'close') {
                $check->photo("rows.{$index}.foto_akhir", "kondisi akhir {$name}", $has['foto_akhir'], $old?->status === 'close' && $old->foto_akhir === null, EvidenceInput::OperasiFlmAkhir);
            }
        }
        $check->validate();
    }

    public function pdf(Request $request): HttpResponse
    {
        [, $unit, $month, $year] = $this->target($request);
        [$view, $data] = $this->pdfView($unit, $month, $year);

        return $this->streamReportPdf($request, $view, $data, sprintf('Monitoring_FLM_%s_%02d_%d.pdf', str_replace(' ', '_', $unit->name), $month, $year), 'landscape');
    }

    /**
     * The PDF view and its data — shared by the PDF and the Laporan Operasi Pembangkit.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year): array
    {
        return ['operasi.input.flm-monitoring-pdf', [
            'unit' => $unit,
            'periodLabel' => strtoupper(Indonesian::monthName($month).' '.$year),
            'rows' => $this->rows($unit, $month, $year, self::MIN_ROWS, embedPhotos: true),
            'kondisiAwal' => OperasiFlmMonitoring::KONDISI_AWAL,
            'photos' => self::PHOTOS,
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * Saved findings followed by blank numbered rows up to $minRows (the PDF
     * keeps {@see self::MIN_ROWS} like the paper form).
     * Photos come as their path and a URL (embedded as data URI for the PDF).
     *
     * @return list<array{no_urut: int, mesin: string, tanggal: string|null, masalah: string, kondisi_awal: list<string>, kondisi_akhir: string, foto_awal: string|null, foto_awal_url: string|null, foto_akhir: string|null, foto_akhir_url: string|null, catatan: string, status: string}>
     */
    private function rows(Unit $unit, int $month, int $year, int $minRows, bool $embedPhotos = false): array
    {
        $rows = $this->saved($unit, $month, $year)->map(fn (OperasiFlmMonitoring $r): array => [
            'no_urut' => $r->no_urut,
            'mesin' => (string) ($r->mesin ?? ''),
            'tanggal' => $r->tanggal?->format('Y-m-d'),
            'jam' => $r->jam,
            'masalah' => (string) ($r->masalah ?? ''),
            'kondisi_awal' => array_values((array) ($r->kondisi_awal ?? [])),
            'kondisi_akhir' => (string) ($r->kondisi_akhir ?? ''),
            'foto_awal' => $r->foto_awal,
            'foto_awal_url' => $this->photoUrl($r->foto_awal, $embedPhotos),
            'foto_akhir' => $r->foto_akhir,
            'foto_akhir_url' => $this->photoUrl($r->foto_akhir, $embedPhotos),
            'catatan' => (string) ($r->catatan ?? ''),
            'status' => $r->status,
            'kategori' => $r->kategori ?? OperasiFlmMonitoring::KATEGORI_RUTIN,
            'from_patrol' => $r->source_key !== null,
            'uid' => $r->uid,
            'reporter_name' => $r->reporter_name,
            'reporter_shift' => $r->reporter_shift,
            'closed_by_name' => $r->closed_by_name,
        ])->all();

        for ($n = count($rows) + 1; $n <= $minRows; $n++) {
            $rows[] = ['no_urut' => $n, 'mesin' => '', 'tanggal' => null, 'jam' => null, 'masalah' => '', 'kondisi_awal' => [], 'kondisi_akhir' => '', 'foto_awal' => null, 'foto_awal_url' => null, 'foto_akhir' => null, 'foto_akhir_url' => null, 'catatan' => '', 'status' => 'open'];
        }

        return $rows;
    }

    private function photoUrl(?string $path, bool $embed): ?string
    {
        $disk = Storage::disk('public');
        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        return $embed
            ? PdfPhoto::dataUri($path, maxSide: 280)
            : PublicMediaController::url($path);
    }

    /**
     * @return Collection<int, OperasiFlmMonitoring>
     */
    private function saved(Unit $unit, int $month, int $year): Collection
    {
        return OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('no_urut')->get();
    }

    /**
     * Gate a read (page or PDF) and resolve the unit & period.
     *
     * @return array{0: Collection<int, Unit>, 1: Unit, 2: int, 3: int}
     */
    private function target(Request $request): array
    {
        $user = $request->user();
        abort_unless(($this->allowsFieldInput($user, PermissionName::OperasiInputView, PermissionName::OperasiLapanganFlmMonitoring) || $user->hasPermissionTo(PermissionName::OperasiLaporanView)), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = Unit::query()->findOrFail((int) ($request->integer('unit_id') ?: $units->first()->id));
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();

        return [$units, $unit, max(1, min(12, (int) ($request->integer('month') ?: $now->month))), (int) ($request->integer('year') ?: $now->year)];
    }
}
