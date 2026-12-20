<?php

namespace App\Services\Har;

use App\Enums\EmployeePosition;
use App\Http\Controllers\Har\LogbookMutasiController;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\HarDailyMeeting;
use App\Models\HarInspeksiP0P5;
use App\Models\HarLaporanGangguan;
use App\Models\HarLaporanKegiatan;
use App\Models\HarLembarRow;
use App\Models\HarLogbookMutasi;
use App\Models\HarMaterialPeralatan;
use App\Models\HarPatrolCheckReading;
use App\Models\HarProgram5s5rItem;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\MaintenanceActivity;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Logbook Mutasi Harian Tim Pemeliharaan, filled and saved automatically
 * (user, 2026-12-16): every Pemeliharaan input of the day is pulled into the
 * logbook of that date — job rutin (patrol check, 5S5R, P0–P5, daily meeting,
 * cek material) and job non rutin (laporan kegiatan, aktivitas pemeliharaan,
 * work order, service request, laporan gangguan, abnormal & gangguan).
 *
 * A pulled row carries `sumber` (a stable key of its source) and is refreshed
 * from that source on every sync; a row typed by hand (no `sumber`) is never
 * touched. A logbook is created only on a day with at least one activity.
 */
class HarLogbookAutoFill
{
    /**
     * The day's pulled rows.
     *
     * @return array{rutin: list<array{uraian: string, keterangan: string|null, sumber: string}>, non_rutin: list<array{uraian: string, keterangan: string|null, sumber: string}>}
     */
    public function entries(Unit $unit, Carbon $date): array
    {
        $machines = Machine::query()->where('unit_id', $unit->id)->pluck('name', 'id');

        return [
            'rutin' => [
                ...$this->patrolCheck($unit, $date, $machines),
                ...$this->patrolCheckParameter($unit, $date, $machines),
                ...$this->program5s5r($unit, $date),
                ...$this->inspeksiP0P5($unit, $date, $machines),
                ...$this->dailyMeeting($unit, $date),
                ...$this->cekMaterial($unit, $date),
            ],
            'non_rutin' => [
                ...$this->laporanKegiatan($unit, $date),
                ...$this->maintenanceActivities($unit, $date, $machines),
                ...$this->workOrders($unit, $date, $machines),
                ...$this->serviceRequests($unit, $date, $machines),
                ...$this->laporanGangguan($unit, $date, $machines),
                ...$this->abnormalGangguan($unit, $date, $machines),
            ],
        ];
    }

    /**
     * Pull the day's activities into its logbook (created when the day has any).
     */
    public function sync(Unit $unit, Carbon $date): ?HarLogbookMutasi
    {
        $date = $date->copy()->startOfDay();
        $entries = $this->entries($unit, $date);
        $logbook = HarLogbookMutasi::query()->where('unit_id', $unit->id)->whereDate('tanggal', $date->format('Y-m-d'))->first();

        if ($logbook === null && $entries['rutin'] === [] && $entries['non_rutin'] === []) {
            return null;
        }

        $logbook ??= new HarLogbookMutasi([
            'unit_id' => $unit->id,
            'tanggal' => $date->format('Y-m-d'),
            'year' => $date->year,
            'month' => $date->month,
            'absensi' => $this->absensi($unit),
            'apd' => array_map(fn (string $item): array => ['item' => $item, 'keterangan' => null], LogbookMutasiController::APD),
            'rutin' => [],
            'non_rutin' => [],
            'kondisi_k3' => [],
        ]);

        $rutin = $this->merge((array) $logbook->rutin, $entries['rutin']);
        // The empty "PATROL CEK" line of a new logbook gives way to the pulled patrol checks.
        if (collect($entries['rutin'])->contains(fn (array $row): bool => str_starts_with($row['sumber'], 'patrol-check'))) {
            $rutin = array_values(array_filter($rutin, fn (array $row): bool => isset($row['sumber'])
                || ! (in_array(strtoupper(trim((string) ($row['uraian'] ?? ''))), LogbookMutasiController::RUTIN, true) && blank($row['keterangan'] ?? null))));
        }

        $logbook->fill([
            'rutin' => $rutin,
            'non_rutin' => $this->merge((array) $logbook->non_rutin, $entries['non_rutin']),
            'absensi' => $this->withPresence($unit, $date, (array) $logbook->absensi),
        ]);

        if ($logbook->isDirty()) {
            $logbook->save();
        }

        return $logbook;
    }

    /**
     * Hand-typed rows stay where they are; pulled rows are replaced by the fresh ones.
     *
     * @param  list<array<string, mixed>>  $saved
     * @param  list<array{uraian: string, keterangan: string|null, sumber: string}>  $pulled
     * @return list<array<string, mixed>>
     */
    private function merge(array $saved, array $pulled): array
    {
        $manual = array_values(array_filter($saved, fn (mixed $row): bool => is_array($row) && blank($row['sumber'] ?? null)));

        return [...$pulled, ...$manual];
    }

    /**
     * @return list<array{nama: string, jabatan: string|null, keterangan: string|null, paraf: string|null}>
     */
    private function absensi(Unit $unit): array
    {
        return Employee::query()->where('unit_id', $unit->id)->where('is_active', true)->where('division', 'pemeliharaan')
            ->orderBy('name')->get(['name', 'position'])
            ->map(fn (Employee $e): array => ['nama' => $e->name, 'jabatan' => EmployeePosition::reportText($e->position), 'keterangan' => null, 'paraf' => null])
            ->values()->all();
    }

    /**
     * An empty keterangan of a staff member who did the absen masuk that day reads "Hadir (masuk HH:MM)".
     *
     * @param  list<array<string, mixed>>  $absensi
     * @return list<array<string, mixed>>
     */
    private function withPresence(Unit $unit, Carbon $date, array $absensi): array
    {
        $checkIns = EmployeePresence::query()->where('unit_id', $unit->id)->whereDate('work_date', $date->format('Y-m-d'))
            ->whereNotNull('check_in_at')->with('employee:id,name')->get()
            ->mapWithKeys(fn (EmployeePresence $presence): array => [Str::lower(trim((string) $presence->employee?->name)) => $presence->check_in_at]);

        return array_map(function (mixed $row) use ($checkIns): mixed {
            if (! is_array($row) || ! blank($row['keterangan'] ?? null)) {
                return $row;
            }

            $checkIn = $checkIns->get(Str::lower(trim((string) ($row['nama'] ?? ''))));

            return $checkIn ? [...$row, 'keterangan' => 'Hadir (masuk '.Carbon::parse($checkIn)->timezone(config('app.timezone'))->format('H:i').')'] : $row;
        }, $absensi);
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function patrolCheck(Unit $unit, Carbon $date, Collection $machines): array
    {
        $column = 'd'.$date->day;

        return HarLembarRow::query()->where('unit_id', $unit->id)->where('lembar', 'patrol-check-pemeliharaan')
            ->where('year', $date->year)->where('month', $date->month)->orderBy('sort_order')->get()
            ->groupBy('subject')
            ->map(function (Collection $rows, string $subject) use ($column, $machines): ?array {
                $checked = $rows->filter(fn (HarLembarRow $row): bool => ($row->cells['main'][$column] ?? null) !== null);
                if ($checked->isEmpty()) {
                    return null;
                }

                $trouble = $checked->filter(fn (HarLembarRow $row): bool => $row->cells['main'][$column] === 'T')
                    ->map(function (HarLembarRow $row) use ($column): string {
                        $finding = $row->findings[$column] ?? [];
                        $followUp = strtoupper((string) ($finding['tindak_lanjut'] ?? ''));

                        return trim((string) ($row->fields['peralatan'] ?? '')).($followUp !== '' ? " ({$followUp})" : '').(! blank($finding['catatan'] ?? null) ? ': '.$finding['catatan'] : '');
                    });

                return $this->row(
                    'Patrol Check Pemeliharaan '.($machines[(int) $subject] ?? 'Mesin').": {$checked->count()} item diperiksa",
                    $trouble->isEmpty() ? 'Normal' : 'Tidak normal: '.$trouble->implode('; '),
                    "patrol-check:{$subject}",
                );
            })->filter()->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function patrolCheckParameter(Unit $unit, Carbon $date, Collection $machines): array
    {
        return HarPatrolCheckReading::query()->where('unit_id', $unit->id)
            ->where('year', $date->year)->where('month', $date->month)->where('day', $date->day)->orderBy('machine_id')->get()
            ->map(fn (HarPatrolCheckReading $reading): array => $this->row(
                'Patrol Check Parameter '.($machines[$reading->machine_id] ?? 'Mesin'),
                'Parameter tercatat',
                "patrol-check-parameter:{$reading->id}",
            ))->values()->all();
    }

    /**
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function program5s5r(Unit $unit, Carbon $date): array
    {
        return HarProgram5s5rItem::query()->where('unit_id', $unit->id)
            ->where('year', $date->year)->where('month', $date->month)->where('day', $date->day)->orderBy('id')->get()
            ->groupBy(fn (HarProgram5s5rItem $item): string => (string) $item->shift)
            ->map(fn (Collection $items, string $shift): array => $this->row(
                'Program 5S5R Pemeliharaan'.($shift !== '' ? " Shift {$shift}" : '').': '.$items->pluck('program')->filter()->map(fn ($p): string => Str::ucfirst((string) $p))->unique()->implode(', '),
                $items->pluck('keterangan')->filter()->first() ?? 'Terlaksana',
                'program-5s5r:'.Str::slug($shift === '' ? 'harian' : $shift),
            ))->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function inspeksiP0P5(Unit $unit, Carbon $date, Collection $machines): array
    {
        return HarInspeksiP0P5::query()->where('unit_id', $unit->id)->whereDate('inspection_date', $date->format('Y-m-d'))->orderBy('id')->get()
            ->map(fn (HarInspeksiP0P5 $inspection): array => $this->row(
                "Inspeksi {$inspection->code} ".($machines[$inspection->machine_id] ?? 'Mesin'),
                $inspection->catatan ?: 'Selesai',
                "p0-p5:{$inspection->id}",
            ))->values()->all();
    }

    /**
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function dailyMeeting(Unit $unit, Carbon $date): array
    {
        return HarDailyMeeting::query()->where('unit_id', $unit->id)->whereDate('tanggal', $date->format('Y-m-d'))->orderBy('id')->get()
            ->map(fn (HarDailyMeeting $meeting): array => $this->row(
                'Daily Meeting'.(blank($meeting->acara) ? '' : ': '.$meeting->acara),
                collect([$meeting->waktu, $meeting->tempat])->filter()->implode(' · ') ?: 'Terlaksana',
                "daily-meeting:{$meeting->id}",
            ))->values()->all();
    }

    /**
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function cekMaterial(Unit $unit, Carbon $date): array
    {
        $count = HarMaterialPeralatan::query()->where('unit_id', $unit->id)->whereDate('checked_at', $date->format('Y-m-d'))->count();

        return $count === 0 ? [] : [$this->row('Cek Material & Peralatan', "{$count} item diperiksa", 'cek-material')];
    }

    /**
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function laporanKegiatan(Unit $unit, Carbon $date): array
    {
        return HarLaporanKegiatan::query()->where('unit_id', $unit->id)->whereDate('activity_date', $date->format('Y-m-d'))->orderBy('sort_order')->orderBy('id')->get()
            ->map(function (HarLaporanKegiatan $kegiatan): array {
                $groups = collect(is_array($kegiatan->groups) ? $kegiatan->groups : [])
                    ->map(fn (mixed $group): string => is_array($group)
                        ? trim(($group['judul'] ?? '').(blank($group['mesin'] ?? null) ? '' : ' '.$group['mesin']))
                        : '')
                    ->filter();

                return $this->row(
                    'Laporan Kegiatan'.($kegiatan->category ? ' '.Str::ucfirst((string) $kegiatan->category) : '').': '.($groups->implode('; ') ?: 'Kegiatan pemeliharaan'),
                    $kegiatan->hasil_pekerjaan,
                    "laporan-kegiatan:{$kegiatan->id}",
                );
            })->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function maintenanceActivities(Unit $unit, Carbon $date, Collection $machines): array
    {
        return MaintenanceActivity::query()->where('unit_id', $unit->id)->whereDate('activity_date', $date->format('Y-m-d'))
            ->with('maintenanceType:id,name')->orderBy('id')->get()
            ->map(fn (MaintenanceActivity $activity): array => $this->row(
                trim(($activity->maintenanceType?->name ?? 'Aktivitas Pemeliharaan').' '.($machines[$activity->engine_id] ?? '')),
                $activity->work_result ?: $activity->keterangan,
                "aktivitas:{$activity->id}",
            ))->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function workOrders(Unit $unit, Carbon $date, Collection $machines): array
    {
        $day = $date->format('Y-m-d');

        return WorkOrder::query()->where('unit_id', $unit->id)
            ->where(fn ($query) => $query->whereDate('report_date', $day)->orWhere(fn ($q) => $q->whereNull('report_date')->whereDate('created_at', $day)))
            ->with('status:id,name')->orderBy('id')->get()
            ->map(fn (WorkOrder $order): array => $this->row(
                trim('Work Order '.($order->wonum ?? '').': '.($order->description ?? '').($machines[$order->engine_id] ?? null ? ' ('.$machines[$order->engine_id].')' : '')),
                $order->status?->name,
                "work-order:{$order->id}",
            ))->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function serviceRequests(Unit $unit, Carbon $date, Collection $machines): array
    {
        return ServiceRequest::query()->where('unit_id', $unit->id)->whereDate('created_at', $date->format('Y-m-d'))->orderBy('id')->get()
            ->map(fn (ServiceRequest $request): array => $this->row(
                trim('Service Request '.($request->sr_number ?? '').': '.($request->description ?? '').($machines[$request->engine_id] ?? null ? ' ('.$machines[$request->engine_id].')' : '')),
                $request->keterangan ?: $request->status?->label(),
                "service-request:{$request->id}",
            ))->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function laporanGangguan(Unit $unit, Carbon $date, Collection $machines): array
    {
        return HarLaporanGangguan::query()->where('unit_id', $unit->id)->whereDate('tanggal_laporan', $date->format('Y-m-d'))->orderBy('id')->get()
            ->map(fn (HarLaporanGangguan $laporan): array => $this->row(
                trim('Laporan Gangguan '.($machines[$laporan->machine_id] ?? '').': '.($laporan->peralatan_rusak ?: ($laporan->hal ?: 'Kerusakan'))),
                $laporan->tindak_lanjut_pendek,
                "laporan-gangguan:{$laporan->id}",
            ))->values()->all();
    }

    /**
     * @param  Collection<int, string>  $machines
     * @return list<array{uraian: string, keterangan: string|null, sumber: string}>
     */
    private function abnormalGangguan(Unit $unit, Carbon $date, Collection $machines): array
    {
        return KondisiAbnormal::query()->where('unit_id', $unit->id)->whereDate('tanggal', $date->format('Y-m-d'))->orderBy('id')->get()
            ->map(fn (KondisiAbnormal $kondisi): array => $this->row(
                trim(($kondisi->is_gangguan ? 'Gangguan' : 'Abnormal').' '.($machines[$kondisi->machine_id] ?? '').
                    (blank($kondisi->peralatan) ? '' : ' '.$kondisi->peralatan).': '.($kondisi->uraian_kondisi ?: 'Kondisi abnormal')),
                $kondisi->tl_pendek_keterangan ?: ($kondisi->tl_panjang ?: null),
                "abnormal:{$kondisi->id}",
            ))->values()->all();
    }

    /**
     * @return array{uraian: string, keterangan: string|null, sumber: string}
     */
    private function row(string $uraian, mixed $keterangan, string $sumber): array
    {
        $keterangan = trim((string) $keterangan);

        return [
            'uraian' => Str::limit(trim(preg_replace('/\s+/', ' ', $uraian) ?? $uraian), 990, '…'),
            'keterangan' => $keterangan === '' ? null : Str::limit($keterangan, 990, '…'),
            'sumber' => $sumber,
        ];
    }
}
