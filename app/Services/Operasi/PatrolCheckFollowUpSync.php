<?php

namespace App\Services\Operasi;

use App\Http\Controllers\Operasi\FlmController;
use App\Models\Employee;
use App\Models\KondisiAbnormal;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\Unit;
use App\Models\User;
use App\Services\Notifications\EventNotifier;
use App\Services\Operator\MutasiShiftWindow;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Synchronizes Patrol Check Mesin Tidak Normal (`TN` / `T`) follow-up choices:
 * - `flm` → Monitoring FLM (`operasi_flm_monitorings` with `kategori = 'non_rutin'`,
 *   visible to HAR `FLM dari Operator`) + marks the date on Jadwal FLM (`section = 'non_rutin'`).
 * - `cm` → Laporan Kondisi Abnormal & Gangguan (`kondisi_abnormals` as `abnormal`
 *   with `tl_pendek_sr = true`, editable on Laporan Abnormal and visible to HAR
 *   `Abnormal & Gangguan`).
 *
 * Uses deterministic `source_key` links so edits, switches (`flm` ↔ `cm`,
 * `TN` → `N`), and entry deletions reconcile cleanly without duplicates or orphans.
 */
class PatrolCheckFollowUpSync
{
    public function __construct(
        private readonly EventNotifier $notifier,
        private readonly ShiftScheduleLookup $shiftLookup,
    ) {}

    /**
     * @return array{flm: int, cm: int}
     */
    public function syncChecklistEntry(
        OperasiPatrolCheckEntry $entry,
        OperasiPatrolCheckMesin $parent,
        Unit $unit,
        User $actor,
        ?Employee $employee = null,
    ): array {
        $tanggal = $entry->tanggal->toDateString();
        $year = (int) $entry->tanggal->year;
        $month = (int) $entry->tanggal->month;
        $day = (int) $entry->tanggal->day;
        $regu = $this->resolveReguFromText($entry->shift)
            ?? $this->cleanRegu($employee?->regu)
            ?? $this->shiftLookup->reguForDateAndShift($unit->id, $tanggal, $entry->shift);
        $reporterShift = $this->formatReporterShift($entry->shift, $regu, $entry->jam);
        $jamFormatted = MutasiShiftWindow::formatTime($entry->jam);
        $shiftKey = ($jamFormatted !== null ? MutasiShiftWindow::shiftForTime($jamFormatted) : null)
            ?? MutasiShiftWindow::normalizeShiftName($entry->shift);
        $paramLabels = array_column(OperasiPatrolCheckMesin::CHECKLIST_PARAMS, 'label', 'key');

        $desiredFlm = [];
        $desiredCm = [];

        foreach ((array) $entry->items as $item) {
            if (($item['status'] ?? '') !== 'TN') {
                continue;
            }

            $followUp = strtolower(trim((string) ($item['tindak_lanjut'] ?? '')));
            if (! in_array($followUp, ['flm', 'cm'], true)) {
                continue;
            }

            $no = (int) ($item['no'] ?? 0);
            $sourceKey = "patrol_entry:{$entry->id}:item:{$no}";
            $peralatan = trim((string) ($item['peralatan'] ?? 'Komponen'));
            $system = trim((string) ($item['system'] ?? ''));
            $masalah = trim((string) ($item['catatan'] ?? ''));
            $eviden = ($item['eviden'] ?? null) ?: null;
            $shiftJam = trim($entry->shift.' '.$entry->jam);

            $checkedLabels = [];
            foreach ((array) ($item['checked'] ?? []) as $k => $v) {
                if ($v && isset($paramLabels[$k])) {
                    $checkedLabels[] = $paramLabels[$k];
                }
            }
            $paramText = trim($system.($checkedLabels !== [] ? ' · '.implode(', ', $checkedLabels) : ''));

            if ($followUp === 'flm') {
                $desiredFlm[$sourceKey] = [
                    'source_key' => $sourceKey,
                    'year' => $year,
                    'month' => $month,
                    'day' => $day,
                    'tanggal' => $tanggal,
                    'jam' => $jamFormatted,
                    'mesin' => "{$parent->nama_mesin} — {$peralatan}",
                    'masalah' => $masalah,
                    'catatan' => "Tindak lanjut FLM Non Rutin dari Patrol Check ({$shiftJam})",
                    'eviden' => $eviden,
                    'regu' => $regu,
                    'reporter_name' => $entry->operator_name ?: $actor->name,
                    'reporter_shift' => $reporterShift,
                ];
            } else {
                $desiredCm[$sourceKey] = [
                    'source_key' => $sourceKey,
                    'year' => $year,
                    'month' => $month,
                    'tanggal' => $tanggal,
                    'shift' => $shiftKey,
                    'jam' => $jamFormatted,
                    'uraian_kondisi' => "{$parent->nama_mesin} · {$peralatan}".($masalah !== '' ? " — {$masalah}" : ''),
                    'parameter_terkait' => $paramText !== '' ? $paramText : null,
                    'tl_pendek_keterangan' => "Tindak lanjut CM dari Patrol Check ({$shiftJam})",
                    'eviden' => $eviden,
                ];
            }
        }

        return $this->reconcile($unit, "patrol_entry:{$entry->id}:", $desiredFlm, $desiredCm, $actor);
    }

    /**
     * @return array{flm: int, cm: int}
     */
    public function syncMonthlyRecord(
        OperasiPatrolCheckMesin $record,
        Unit $unit,
        User $actor,
        ?Employee $employee = null,
    ): array {
        $desiredFlm = [];
        $desiredCm = [];
        $year = (int) $record->year;
        $month = (int) $record->month;
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $operatorName = $employee?->name ?? $actor->name;

        foreach ((array) $record->items as $item) {
            $checks = is_array($item['checks'] ?? null) ? $item['checks'] : [];
            $findings = is_array($item['findings'] ?? null) ? $item['findings'] : [];
            $no = (int) ($item['no'] ?? 0);
            $peralatan = trim((string) ($item['peralatan'] ?? 'Peralatan'));
            $system = trim((string) ($item['system'] ?? ''));

            foreach ($checks as $dayKey => $status) {
                if ($status !== 'T') {
                    continue;
                }

                $day = (int) $dayKey;
                if ($day < 1 || $day > $daysInMonth) {
                    continue;
                }

                $finding = is_array($findings[(string) $dayKey] ?? null) ? $findings[(string) $dayKey] : [];
                $followUp = strtolower(trim((string) ($finding['tindak_lanjut'] ?? '')));
                if (! in_array($followUp, ['flm', 'cm'], true)) {
                    continue;
                }

                $tanggal = Carbon::createFromDate($year, $month, $day)->toDateString();
                $findingJam = MutasiShiftWindow::formatTime($finding['jam'] ?? null);
                $findingShiftKey = MutasiShiftWindow::normalizeShiftName($finding['shift'] ?? null)
                    ?? MutasiShiftWindow::shiftForTime($findingJam);
                $shiftColumn = match ($findingShiftKey) {
                    'sore' => $record->shift_sore,
                    'malam' => $record->shift_malam,
                    default => $record->shift_pagi,
                };
                $periodLabel = ucfirst($findingShiftKey ?? 'pagi');
                $reguCell = (string) ($shiftColumn[(string) $dayKey] ?? '');
                $regu = $this->cleanRegu($reguCell)
                    ?? $this->cleanRegu($employee?->regu)
                    ?? $this->shiftLookup->reguForDateAndShift($unit->id, $tanggal, $periodLabel);
                $reporterShift = $regu !== null ? "{$periodLabel} · Regu {$regu}" : $periodLabel;

                $sourceKey = "patrol_monthly:{$record->id}:item:{$no}:day:{$day}";
                $masalah = trim((string) ($finding['catatan'] ?? ''));
                $eviden = ($finding['eviden'] ?? null) ?: null;

                if ($followUp === 'flm') {
                    $desiredFlm[$sourceKey] = [
                        'source_key' => $sourceKey,
                        'year' => $year,
                        'month' => $month,
                        'day' => $day,
                        'tanggal' => $tanggal,
                        'jam' => $findingJam,
                        'mesin' => "{$record->nama_mesin} — {$peralatan}",
                        'masalah' => $masalah !== '' ? $masalah : "Temuan tidak normal {$peralatan}",
                        'catatan' => "Tindak lanjut FLM Non Rutin dari Patrol Check ({$reporterShift})",
                        'eviden' => $eviden,
                        'regu' => $regu,
                        'reporter_name' => $operatorName,
                        'reporter_shift' => $reporterShift,
                    ];
                } else {
                    $desiredCm[$sourceKey] = [
                        'source_key' => $sourceKey,
                        'year' => $year,
                        'month' => $month,
                        'tanggal' => $tanggal,
                        'shift' => $findingShiftKey ?? 'pagi',
                        'jam' => $findingJam,
                        'uraian_kondisi' => "{$record->nama_mesin} · {$peralatan}".($masalah !== '' ? " — {$masalah}" : ''),
                        'parameter_terkait' => $system !== '' ? $system : null,
                        'tl_pendek_keterangan' => "Tindak lanjut CM dari Patrol Check (Tgl {$day}, {$reporterShift})",
                        'eviden' => $eviden,
                    ];
                }
            }
        }

        return $this->reconcile($unit, "patrol_monthly:{$record->id}:", $desiredFlm, $desiredCm, $actor);
    }

    public function deleteForChecklistEntry(OperasiPatrolCheckEntry $entry, Unit $unit): void
    {
        $this->reconcile($unit, "patrol_entry:{$entry->id}:", [], [], null);
    }

    /**
     * @param  array<string, array<string, mixed>>  $desiredFlm
     * @param  array<string, array<string, mixed>>  $desiredCm
     * @return array{flm: int, cm: int}
     */
    private function reconcile(Unit $unit, string $prefix, array $desiredFlm, array $desiredCm, ?User $actor): array
    {
        $disk = Storage::disk('public');
        $filesToDelete = [];
        $createdAbnormals = [];
        $now = Carbon::now();

        DB::transaction(function () use ($unit, $prefix, $desiredFlm, $desiredCm, $actor, $disk, &$filesToDelete, &$createdAbnormals, $now): void {
            // 1. Reconcile Monitoring FLM Non Rutin
            $existingFlm = OperasiFlmMonitoring::query()
                ->where('unit_id', $unit->id)
                ->where('source_key', 'like', $prefix.'%')
                ->get()
                ->keyBy('source_key');

            $affectedFlmPeriods = [];
            $removedFlmSlots = [];
            $desiredFlmSlots = [];

            foreach ($desiredFlm as $data) {
                $slotKey = "{$data['year']}-{$data['month']}-{$data['day']}-".($data['regu'] ?? '');
                $desiredFlmSlots[$slotKey] = [
                    'year' => (int) $data['year'],
                    'month' => (int) $data['month'],
                    'day' => (int) $data['day'],
                    'regu' => $data['regu'],
                ];
            }

            foreach ($existingFlm as $sourceKey => $row) {
                if (! isset($desiredFlm[$sourceKey])) {
                    if ($row->foto_awal && str_starts_with($row->foto_awal, "operasi-flm/{$unit->id}/")) {
                        $filesToDelete[] = $row->foto_awal;
                    }
                    if ($row->foto_akhir && str_starts_with($row->foto_akhir, "operasi-flm/{$unit->id}/")) {
                        $filesToDelete[] = $row->foto_akhir;
                    }
                    if ($row->tanggal !== null) {
                        $removedRegu = $this->resolveReguFromText($row->reporter_shift);
                        $removedFlmSlots["{$row->year}-{$row->month}-{$row->tanggal->day}-".($removedRegu ?? '')] = [
                            'year' => (int) $row->year,
                            'month' => (int) $row->month,
                            'day' => (int) $row->tanggal->day,
                            'regu' => $removedRegu,
                            'date' => $row->tanggal->toDateString(),
                        ];
                    }
                    $affectedFlmPeriods["{$row->year}-{$row->month}"] = [(int) $row->year, (int) $row->month];
                    $row->delete();
                }
            }

            foreach ($desiredFlm as $sourceKey => $data) {
                /** @var OperasiFlmMonitoring|null $old */
                $old = $existingFlm->get($sourceKey);
                $copiedPhoto = $this->copyPhotoIfNeeded(
                    $disk,
                    $data['eviden'],
                    "operasi-flm/{$unit->id}",
                    $sourceKey,
                    $old?->foto_awal,
                    $filesToDelete,
                );

                if ($old !== null) {
                    $periodChanged = (int) $old->year !== (int) $data['year'] || (int) $old->month !== (int) $data['month'];
                    if ($periodChanged) {
                        $affectedFlmPeriods["{$old->year}-{$old->month}"] = [(int) $old->year, (int) $old->month];
                        if ($old->tanggal !== null) {
                            $oldRegu = $this->resolveReguFromText($old->reporter_shift);
                            $removedFlmSlots["{$old->year}-{$old->month}-{$old->tanggal->day}-".($oldRegu ?? '')] = [
                                'year' => (int) $old->year,
                                'month' => (int) $old->month,
                                'day' => (int) $old->tanggal->day,
                                'regu' => $oldRegu,
                                'date' => $old->tanggal->toDateString(),
                            ];
                        }
                    }

                    $old->fill([
                        'year' => $data['year'],
                        'month' => $data['month'],
                        'no_urut' => $periodChanged
                            ? ((int) OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->where('year', $data['year'])->where('month', $data['month'])->max('no_urut') + 1)
                            : $old->no_urut,
                        'mesin' => $data['mesin'],
                        'tanggal' => $data['tanggal'],
                        'jam' => $data['jam'],
                        'masalah' => $data['masalah'],
                        'kategori' => OperasiFlmMonitoring::KATEGORI_NON_RUTIN,
                        'reporter_shift' => $data['reporter_shift'],
                        'foto_awal' => $copiedPhoto,
                    ])->save();
                } elseif ($actor !== null) {
                    $nextNo = (int) OperasiFlmMonitoring::query()
                        ->where('unit_id', $unit->id)
                        ->where('year', $data['year'])
                        ->where('month', $data['month'])
                        ->max('no_urut') + 1;

                    $reportedAt = MutasiShiftWindow::at($data['tanggal'], $data['jam'])?->copy()->utc() ?? $now;

                    OperasiFlmMonitoring::query()->create([
                        'uid' => (string) Str::uuid(),
                        'unit_id' => $unit->id,
                        'year' => $data['year'],
                        'month' => $data['month'],
                        'no_urut' => $nextNo,
                        'mesin' => $data['mesin'],
                        'tanggal' => $data['tanggal'],
                        'jam' => $data['jam'],
                        'masalah' => $data['masalah'],
                        'kondisi_awal' => [],
                        'kondisi_akhir' => null,
                        'foto_awal' => $copiedPhoto,
                        'foto_akhir' => null,
                        'catatan' => $data['catatan'],
                        'status' => 'open',
                        'kategori' => OperasiFlmMonitoring::KATEGORI_NON_RUTIN,
                        'source_key' => $sourceKey,
                        'reported_by' => $actor->id,
                        'reporter_name' => $data['reporter_name'],
                        'reporter_shift' => $data['reporter_shift'],
                        'reported_at' => $reportedAt,
                        'input_by' => $actor->id,
                    ]);
                }
            }

            foreach ($affectedFlmPeriods as [$y, $m]) {
                $this->renumberFlm($unit->id, $y, $m);
            }

            // 2. Reconcile Jadwal FLM Non Rutin dates
            $this->syncFlmJadwalNonRutin($unit->id, $desiredFlmSlots, $removedFlmSlots, $actor);

            // 3. Reconcile Kondisi Abnormal & Gangguan (CM)
            $existingCm = KondisiAbnormal::query()
                ->where('unit_id', $unit->id)
                ->where('source_key', 'like', $prefix.'%')
                ->get()
                ->keyBy('source_key');

            $affectedCmPeriods = [];

            foreach ($existingCm as $sourceKey => $row) {
                if (! isset($desiredCm[$sourceKey])) {
                    if ($row->eviden && str_starts_with($row->eviden, "operasi-abnormal/{$unit->id}/")) {
                        $filesToDelete[] = $row->eviden;
                    }
                    $affectedCmPeriods["{$row->year}-{$row->month}"] = [(int) $row->year, (int) $row->month];
                    $row->delete();
                }
            }

            foreach ($desiredCm as $sourceKey => $data) {
                /** @var KondisiAbnormal|null $old */
                $old = $existingCm->get($sourceKey);
                $copiedPhoto = $this->copyPhotoIfNeeded(
                    $disk,
                    $data['eviden'],
                    "operasi-abnormal/{$unit->id}",
                    $sourceKey,
                    $old?->eviden,
                    $filesToDelete,
                );

                if ($old !== null) {
                    $periodChanged = (int) $old->year !== (int) $data['year'] || (int) $old->month !== (int) $data['month'];
                    if ($periodChanged) {
                        $affectedCmPeriods["{$old->year}-{$old->month}"] = [(int) $old->year, (int) $old->month];
                    }

                    $old->fill([
                        'year' => $data['year'],
                        'month' => $data['month'],
                        'no_urut' => $periodChanged
                            ? ((int) KondisiAbnormal::query()->where('unit_id', $unit->id)->where('year', $data['year'])->where('month', $data['month'])->max('no_urut') + 1)
                            : $old->no_urut,
                        'tanggal' => $data['tanggal'],
                        'shift' => $data['shift'],
                        'jam_kejadian' => $data['jam'],
                        'uraian_kondisi' => $data['uraian_kondisi'],
                        'parameter_terkait' => $old->parameter_terkait ?: $data['parameter_terkait'],
                        'eviden' => $copiedPhoto,
                    ])->save();
                } elseif ($actor !== null) {
                    $nextNo = (int) KondisiAbnormal::query()
                        ->where('unit_id', $unit->id)
                        ->where('year', $data['year'])
                        ->where('month', $data['month'])
                        ->max('no_urut') + 1;

                    $createdAbnormals[] = KondisiAbnormal::query()->create([
                        'unit_id' => $unit->id,
                        'year' => $data['year'],
                        'month' => $data['month'],
                        'no_urut' => $nextNo,
                        'tanggal' => $data['tanggal'],
                        'shift' => $data['shift'],
                        'jam_kejadian' => $data['jam'],
                        'uraian_kondisi' => $data['uraian_kondisi'],
                        'is_abnormal' => 1,
                        'durasi_abnormal' => 0,
                        'is_gangguan' => 0,
                        'durasi_gangguan' => 0,
                        'parameter_terkait' => $data['parameter_terkait'],
                        'tl_pendek_sr' => true,
                        'tl_pendek_flm' => false,
                        'tl_pendek_lainnya' => false,
                        'tl_pendek_keterangan' => $data['tl_pendek_keterangan'],
                        'eviden' => $copiedPhoto,
                        'source_key' => $sourceKey,
                        'input_by' => $actor->id,
                    ]);
                }
            }

            foreach ($affectedCmPeriods as [$y, $m]) {
                $this->renumberAbnormals($unit->id, $y, $m);
            }
        });

        $filesToDelete = array_values(array_unique(array_filter($filesToDelete)));
        if ($filesToDelete !== []) {
            $disk->delete($filesToDelete);
        }

        if ($createdAbnormals !== [] && $actor !== null) {
            $this->notifier->kondisiAbnormal($unit, $createdAbnormals, $actor);
        }

        return ['flm' => count($desiredFlm), 'cm' => count($desiredCm)];
    }

    /**
     * @param  array<string, array{year: int, month: int, day: int, regu: string|null}>  $desiredSlots
     * @param  array<string, array{year: int, month: int, day: int, regu: string|null, date: string}>  $removedSlots
     */
    private function syncFlmJadwalNonRutin(int $unitId, array $desiredSlots, array $removedSlots, ?User $actor): void
    {
        foreach ($desiredSlots as $slot) {
            ['year' => $year, 'month' => $month, 'day' => $day, 'regu' => $regu] = $slot;
            $rows = OperasiFlmJadwal::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            if ($rows->isEmpty()) {
                $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
                foreach (FlmController::defaultRows($daysInMonth) as $index => $default) {
                    OperasiFlmJadwal::query()->create([
                        'unit_id' => $unitId,
                        'year' => $year,
                        'month' => $month,
                        'section' => $default['section'],
                        'shift' => $default['shift'],
                        'label' => $default['label'],
                        'row_type' => $default['row_type'],
                        'days' => $default['days'],
                        'target' => $default['target'],
                        'sort_order' => $index,
                        'input_by' => $actor?->id,
                    ]);
                }
                $rows = OperasiFlmJadwal::query()
                    ->where('unit_id', $unitId)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            }

            $nonRutinMarks = $rows->filter(fn (OperasiFlmJadwal $r): bool => $r->section === 'non_rutin' && $r->row_type === 'mark');
            $targetMark = ($regu !== null
                ? $nonRutinMarks->first(fn (OperasiFlmJadwal $r): bool => strtoupper(trim((string) $r->shift)) === $regu)
                : null) ?? $nonRutinMarks->first();

            if ($targetMark !== null) {
                $days = (array) ($targetMark->days ?? []);
                if (($days[(string) $day] ?? '') !== '1') {
                    $days[(string) $day] = '1';
                    $targetMark->update(['days' => $days]);
                }
            }

            if ($regu !== null) {
                $nonRutinShift = $rows->first(fn (OperasiFlmJadwal $r): bool => $r->section === 'non_rutin' && $r->row_type === 'shift');
                if ($nonRutinShift !== null) {
                    $shiftDays = (array) ($nonRutinShift->days ?? []);
                    if (trim((string) ($shiftDays[(string) $day] ?? '')) === '') {
                        $shiftDays[(string) $day] = $regu;
                        $nonRutinShift->update(['days' => $shiftDays]);
                    }
                }
            }
        }

        foreach ($removedSlots as $slotKey => $slot) {
            if (isset($desiredSlots[$slotKey])) {
                continue;
            }

            ['year' => $year, 'month' => $month, 'day' => $day, 'regu' => $regu, 'date' => $date] = $slot;
            $stillExists = OperasiFlmMonitoring::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month)
                ->whereDate('tanggal', $date)
                ->where('kategori', OperasiFlmMonitoring::KATEGORI_NON_RUTIN)
                ->whereNotNull('source_key')
                ->when($regu !== null, fn ($q) => $q->where('reporter_shift', 'like', "%Regu {$regu}%"))
                ->exists();

            if ($stillExists) {
                continue;
            }

            $rows = OperasiFlmJadwal::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month)
                ->where('section', 'non_rutin')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $markRows = $rows->where('row_type', 'mark');
            $targetMark = ($regu !== null
                ? $markRows->first(fn (OperasiFlmJadwal $r): bool => strtoupper(trim((string) $r->shift)) === $regu)
                : null) ?? $markRows->first();

            if ($targetMark !== null) {
                $days = (array) ($targetMark->days ?? []);
                if (array_key_exists((string) $day, $days)) {
                    unset($days[(string) $day]);
                    $targetMark->update(['days' => $days]);
                }
            }
        }
    }

    /**
     * @param  list<string>  $filesToDelete
     */
    private function copyPhotoIfNeeded(
        Filesystem $disk,
        ?string $sourcePath,
        string $targetFolder,
        string $sourceKey,
        ?string $existingPhoto,
        array &$filesToDelete,
    ): ?string {
        $canOverwriteExisting = $existingPhoto === null || str_starts_with($existingPhoto, "{$targetFolder}/patrol-");

        if (! $canOverwriteExisting) {
            return $existingPhoto;
        }

        if ($sourcePath === null || ! $disk->exists($sourcePath)) {
            if ($existingPhoto !== null && str_starts_with($existingPhoto, "{$targetFolder}/patrol-")) {
                $filesToDelete[] = $existingPhoto;

                return null;
            }

            return $existingPhoto;
        }

        $ext = pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'jpg';
        $destPath = "{$targetFolder}/patrol-".sha1($sourceKey.'|'.$sourcePath).".{$ext}";

        if ($existingPhoto !== $destPath) {
            $disk->put($destPath, (string) $disk->get($sourcePath));
            if ($existingPhoto !== null && str_starts_with($existingPhoto, "{$targetFolder}/patrol-")) {
                $filesToDelete[] = $existingPhoto;
            }
        } elseif (! $disk->exists($destPath)) {
            $disk->put($destPath, (string) $disk->get($sourcePath));
        }

        return $destPath;
    }

    private function renumberFlm(int $unitId, int $year, int $month): void
    {
        OperasiFlmMonitoring::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('no_urut')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(function (OperasiFlmMonitoring $r, int $index): void {
                if ((int) $r->no_urut !== $index + 1) {
                    $r->update(['no_urut' => $index + 1]);
                }
            });
    }

    private function renumberAbnormals(int $unitId, int $year, int $month): void
    {
        KondisiAbnormal::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(function (KondisiAbnormal $r, int $index): void {
                if ((int) $r->no_urut !== $index + 1) {
                    $r->update(['no_urut' => $index + 1]);
                }
            });
    }

    private function resolveReguFromText(?string $raw): ?string
    {
        $text = strtoupper(trim((string) $raw));
        if ($text === '') {
            return null;
        }

        if (preg_match('/^[A-D]$/', $text) === 1) {
            return $text;
        }

        if (preg_match('/\b(?:SHIFT|REGU)\s*([A-D])\b/', $text, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private function cleanRegu(?string $raw): ?string
    {
        $regu = strtoupper(trim((string) $raw));

        return preg_match('/^[A-D]$/', $regu) === 1 ? $regu : null;
    }

    private function formatReporterShift(?string $shiftText, ?string $regu, string $jam): string
    {
        $period = ShiftScheduleLookup::detectShiftPeriod($shiftText);
        if ($period === null) {
            $hour = (int) explode(':', str_replace('.', ':', $jam))[0];
            $period = ($hour >= 8 && $hour < 16) ? 'Pagi' : ($hour >= 16 && $hour < 22 ? 'Sore' : 'Malam');
        }

        return $regu !== null ? "{$period} · Regu {$regu}" : $period;
    }
}
