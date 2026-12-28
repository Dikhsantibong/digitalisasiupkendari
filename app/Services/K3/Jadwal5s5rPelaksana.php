<?php

namespace App\Services\K3;

use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Har\JadwalProgram5s5rController;
use App\Http\Controllers\Logistik\JadwalSheetController;
use App\Http\Controllers\Operasi\Program5s5rController;
use App\Http\Controllers\Pdm\Program5s5rController as PdmProgram5s5rController;
use App\Models\Employee;
use App\Models\HarJadwal5s5r;
use App\Models\K3KegiatanRutin;
use App\Models\K3Program5s5rEvidence;
use App\Models\K3Program5s5rItem;
use App\Models\PdmJadwal5s5r;
use App\Models\Unit;
use App\Services\Har\HarFieldStaff;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\ScheduleCatalog;
use App\Services\Operator\AttendanceRoster;
use App\Services\Pdm\PdmPersonnel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who carries out the 5S5R of a unit and month, for the Laporan K3 (user,
 * 2026-12-28): the Shift people (the regu on the Operasi schedule) and the Non
 * Shift people (Pemeliharaan, K3 & Keamanan, PdM, Logistik & Gudang), each with
 * the target, rencana and realisasi of their own division's 5S5R schedule. The
 * realisasi is the one the schedule page shows: ticked by hand or filled by the
 * division's own 5S5R input. Read live, nothing is stored.
 *
 * A non-shift schedule row without a chosen person ("OFFICER PdM & Matlev") is
 * the task of everyone in that division, as in the schedule reminders.
 *
 * @phpstan-type Row array{pelaksana: string, bagian: string, target: int, rencana_count: int, realisasi_count: int}
 * @phpstan-type Entry array{employee_id: int|null, nama: string, target: int, rencana: list<int>, realisasi: list<int>}
 */
class Jadwal5s5rPelaksana
{
    public function __construct(
        private readonly JadwalRealisasiSync $realisasiSync,
        private readonly HarFieldStaff $harStaff,
        private readonly AttendanceRoster $roster,
    ) {}

    /**
     * @param  list<array{kegiatan: string, target: int}>  $k3Activities  the Jadwal Kegiatan K3L rows of the same month
     * @return list<array{label: string, rows: list<Row>}>
     */
    public function groups(Unit $unit, int $month, int $year, array $k3Activities): array
    {
        [$shift, $operasiNonShift] = $this->operasi($unit, $month, $year);
        $nonShiftStaff = $this->roster->employees($unit, ScheduleGroupType::NonShift);

        $nonShift = [
            ...$operasiNonShift,
            ...$this->people('Pemeliharaan', 'Petugas Pemeliharaan', $this->harStaff->forUnit($unit), $this->harEntries($unit, $month, $year)),
            ...$this->k3($this->staffOf($nonShiftStaff, 'k3'), $unit, $month, $year, $k3Activities),
            ...$this->people('PdM', PdmProgram5s5rController::DEFAULT_PELAKSANA[0], PdmPersonnel::forUnit($unit), $this->pdmEntries($unit, $month, $year)),
            ...$this->people('Logistik & Gudang', 'OFFICER LOGISTIK & GUDANG', $this->staffOf($nonShiftStaff, 'logistik'), $this->logistikEntries($unit, $month, $year)),
        ];

        $shiftNames = array_column($shift, 'pelaksana');

        return [
            ['label' => 'Shift', 'rows' => $shift],
            ['label' => 'Non Shift', 'rows' => array_values(array_filter($nonShift, fn (array $row): bool => ! in_array($row['pelaksana'], $shiftNames, true)))],
        ];
    }

    /**
     * The Operasi schedule rows: those of a regu are Shift, rows added without
     * a regu are Non Shift.
     *
     * @return array{0: list<Row>, 1: list<Row>}
     */
    private function operasi(Unit $unit, int $month, int $year): array
    {
        [, $data] = app(Program5s5rController::class)->pdfView($unit, $month, $year);

        $shift = [];
        $nonShift = [];
        foreach ($data['rows'] as $row) {
            $regu = ScheduleCatalog::extractReguCodes((string) ($row['shift'] ?? ''));
            $line = $this->row(
                trim((string) $row['pelaksana']),
                $regu === [] ? 'Operasi' : 'Shift '.implode('/', $regu),
                (int) $row['target'],
                (int) $row['rencana_count'],
                (int) $row['realisasi_count'],
            );

            if ($regu === []) {
                $nonShift[] = $line;
            } else {
                $shift[] = $line;
            }
        }

        return [$shift, $nonShift];
    }

    /**
     * @return list<Entry>
     */
    private function harEntries(Unit $unit, int $month, int $year): array
    {
        $input = $this->realisasiSync->har5s5rDays($unit->id, $year, $month);
        $saved = HarJadwal5s5r::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')->get();

        if ($saved->isEmpty()) {
            return [$this->entry(null, JadwalProgram5s5rController::DEFAULT_URAIAN, $this->weeks($month, $year), [], $input)];
        }

        // The uraian names the activity, not a person: only the PIC tells who.
        return $saved->map(fn (HarJadwal5s5r $row): array => $this->entry(
            $row->employee_id,
            JadwalProgram5s5rController::DEFAULT_URAIAN,
            (int) ($row->target ?: 1),
            $this->markedDays((array) ($row->rencana ?? [])),
            JadwalRealisasiSync::mergeDays($this->markedDays((array) ($row->realisasi ?? [])), $input),
        ))->values()->all();
    }

    /**
     * @return list<Entry>
     */
    private function pdmEntries(Unit $unit, int $month, int $year): array
    {
        $input = $this->realisasiSync->pdm5s5rDays($unit->id, $year, $month);
        $saved = PdmJadwal5s5r::collapseLegacyRows(
            PdmJadwal5s5r::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                ->orderBy('sort_order')->orderBy('id')->get(),
        );

        if ($saved->isEmpty()) {
            return [$this->entry(null, PdmProgram5s5rController::DEFAULT_PELAKSANA[0], $this->weeks($month, $year), [], $input)];
        }

        return $saved->map(fn (PdmJadwal5s5r $row): array => $this->entry(
            $row->employee_id,
            (string) $row->uraian,
            (int) $row->target,
            JadwalRealisasiSync::mergeDays((array) ($row->rencana ?? []), []),
            JadwalRealisasiSync::mergeDays((array) ($row->realisasi ?? []), $input),
        ))->values()->all();
    }

    /**
     * @return list<Entry>
     */
    private function logistikEntries(Unit $unit, int $month, int $year): array
    {
        [, $data] = app(JadwalSheetController::class)->pdfView('5s5r', $unit, $month, $year);

        return collect($data['rows'])
            ->filter(fn (array $row): bool => trim((string) $row['nama']) !== '')
            ->map(function (array $row): array {
                $days = (array) $row['days'];

                return $this->entry(
                    $row['employee_id'] !== null ? (int) $row['employee_id'] : null,
                    (string) $row['nama'],
                    (int) $row['summary']['target'],
                    JadwalRealisasiSync::mergeDays(array_keys(array_filter($days, fn ($code): bool => in_array($code, ['R', 'D'], true))), []),
                    JadwalRealisasiSync::mergeDays(array_keys(array_filter($days, fn ($code): bool => $code === 'D')), []),
                );
            })
            ->values()->all();
    }

    /**
     * K3 plans its 5S 5R as an activity of the Jadwal Kegiatan K3L: a target per
     * month without dates, so the target is its rencana. Only K3's own input
     * counts here; that schedule page also ticks days other divisions filled in.
     *
     * @param  Collection<int, Employee>  $staff
     * @param  list<array{kegiatan: string, target: int}>  $activities
     * @return list<Row>
     */
    private function k3(Collection $staff, Unit $unit, int $month, int $year, array $activities): array
    {
        $is5s5r = fn (string $kegiatan): bool => preg_match('/\b5\s?[SR]\b|\b5S5R\b/i', $kegiatan) === 1;
        $activity = collect($activities)->first(fn (array $row): bool => $is5s5r((string) $row['kegiatan']));
        $period = ['unit_id' => $unit->id, 'year' => $year, 'month' => $month];

        $ticked = K3KegiatanRutin::query()->where($period)->get(['kegiatan', 'jadwal'])
            ->filter(fn (K3KegiatanRutin $row): bool => $is5s5r((string) $row->kegiatan))
            ->flatMap(fn (K3KegiatanRutin $row): array => (array) ($row->jadwal ?? []))
            ->all();
        $input = K3Program5s5rItem::query()->where($period)->distinct()->pluck('day')
            ->concat(K3Program5s5rEvidence::query()->where($period)->distinct()->pluck('day'))
            ->map(fn ($day): int => (int) $day)->values()->all();

        $target = (int) ($activity['target'] ?? 0);
        $realisasi = count(JadwalRealisasiSync::mergeDays($ticked, $input));
        $names = $staff->isEmpty() ? ($realisasi > 0 ? ['Petugas K3 & Keamanan'] : []) : $staff->pluck('name')->all();

        return array_values(array_map(
            fn (string $name): array => $this->row($name, 'K3 & Keamanan', $target, $target, $realisasi),
            $names,
        ));
    }

    /**
     * The schedule entries of one non-shift division, one row per person. More
     * than one entry for the same person counts each day once.
     *
     * @param  Collection<int, Employee>  $staff
     * @param  list<Entry>  $entries
     * @return list<Row>
     */
    private function people(string $bagian, string $officer, Collection $staff, array $entries): array
    {
        $chosen = Employee::query()->whereKey(array_filter(array_column($entries, 'employee_id')))->pluck('name', 'id');

        /** @var array<string, array{target: int, rencana: list<int>, realisasi: list<int>}> $lines */
        $lines = [];
        foreach ($entries as $entry) {
            $person = $entry['employee_id'] !== null ? $chosen->get($entry['employee_id']) : null;
            $names = match (true) {
                $person !== null => [$person],
                ! $this->isWholeDivision($entry['nama']) => [$entry['nama']],
                $staff->isNotEmpty() => $staff->pluck('name')->all(),
                // Nobody in this division and nothing scheduled or done: no row.
                $entry['rencana'] === [] && $entry['realisasi'] === [] => [],
                default => [$officer],
            };

            foreach ($names as $name) {
                $line = $lines[$name] ?? ['target' => 0, 'rencana' => [], 'realisasi' => []];
                $lines[$name] = [
                    'target' => max($line['target'], $entry['target']),
                    'rencana' => JadwalRealisasiSync::mergeDays($line['rencana'], $entry['rencana']),
                    'realisasi' => JadwalRealisasiSync::mergeDays($line['realisasi'], $entry['realisasi']),
                ];
            }
        }

        return array_map(
            fn (string|int $name, array $line): array => $this->row((string) $name, $bagian, $line['target'], count($line['rencana']), count($line['realisasi'])),
            array_keys($lines),
            $lines,
        );
    }

    /** "OFFICER LOGISTIK & GUDANG" or the HAR activity text: no person is named. */
    private function isWholeDivision(string $nama): bool
    {
        return $nama === JadwalProgram5s5rController::DEFAULT_URAIAN || preg_match('/^\s*officer?\b/i', $nama) === 1;
    }

    /**
     * @param  Collection<int, Employee>  $nonShift
     * @return Collection<int, Employee>
     */
    private function staffOf(Collection $nonShift, string $division): Collection
    {
        return $nonShift->filter(fn (Employee $employee): bool => $employee->division === $division
            || ($employee->division === null && str_contains(strtolower((string) $employee->position), $division)))->values();
    }

    /**
     * Day map {"4": 1} (Pemeliharaan) to a list of days.
     *
     * @param  array<int|string, mixed>  $map
     * @return list<int>
     */
    private function markedDays(array $map): array
    {
        return JadwalRealisasiSync::mergeDays(array_keys(array_filter($map, fn ($value): bool => (int) $value > 0)), []);
    }

    /** Once a week: the target the Pemeliharaan and PdM schedules propose. */
    private function weeks(int $month, int $year): int
    {
        return (int) ceil(Carbon::create($year, $month, 1)->daysInMonth / 7);
    }

    /**
     * @param  list<int>  $rencana
     * @param  list<int>  $realisasi
     * @return Entry
     */
    private function entry(?int $employeeId, string $nama, int $target, array $rencana, array $realisasi): array
    {
        return ['employee_id' => $employeeId, 'nama' => trim($nama), 'target' => $target, 'rencana' => $rencana, 'realisasi' => $realisasi];
    }

    /**
     * @return Row
     */
    private function row(string $pelaksana, string $bagian, int $target, int $rencana, int $realisasi): array
    {
        return ['pelaksana' => $pelaksana, 'bagian' => $bagian, 'target' => $target, 'rencana_count' => $rencana, 'realisasi_count' => $realisasi];
    }
}
