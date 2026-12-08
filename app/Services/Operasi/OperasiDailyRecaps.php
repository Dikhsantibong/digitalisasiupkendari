<?php

namespace App\Services\Operasi;

use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiProgram5s5rEvidence;
use App\Models\OperasiProgram5s5rItem;
use App\Models\Unit;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Support\Indonesian;
use App\Support\OperasiProgram5s5r;
use App\Support\SafeRegex;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;

/**
 * Monthly recaps of the daily Operasi inputs that are too large to print in
 * full inside the Laporan Project Operasi body (Program 5S 5R per shift per
 * day, Patrol Check Mesin per machine). The body prints these compact,
 * photo-free recaps; the full daily sheets with eviden photos are appended as
 * Lampiran only when the PDF is downloaded (see LaporanDocumentController).
 */
class OperasiDailyRecaps
{
    /** Conditions reported as a finding in the 5S5R recap. */
    private const FINDING_CONDITIONS = ['Kurang Baik', 'Rusak'];

    public function __construct(private readonly JadwalRealisasiSync $realisasiSync) {}

    /**
     * @return array<string, mixed>
     */
    public function program5s5r(Unit $unit, int $month, int $year): array
    {
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $monthName = Indonesian::monthName($month);

        $items = OperasiProgram5s5rItem::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('day')->orderBy('id')
            ->get();

        $photoCounts = OperasiProgram5s5rEvidence::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->selectRaw('shift, COUNT(*) as total')
            ->groupBy('shift')
            ->pluck('total', 'shift')
            ->map(fn ($v): int => (int) $v)
            ->all();

        $filled = $items->filter(fn (OperasiProgram5s5rItem $item): bool => OperasiProgram5s5r::isFilled($item->toArray()));

        $programs = [];
        foreach (OperasiProgram5s5r::PROGRAMS as $key => $definition) {
            $rows = $filled->where('program', $key);
            $perDay = [];
            foreach ($rows as $row) {
                $perDay[$row->day] = ($perDay[$row->day] ?? 0) + 1;
            }
            $realisasiHari = count($perDay);

            $programs[] = [
                'key' => $key,
                'label' => $definition['label'],
                'istilah' => $definition['istilah'],
                'per_day' => $perDay,
                'target' => $daysInMonth,
                'realisasi' => $realisasiHari,
                'pelaksanaan' => $rows->count(),
                'kinerja' => $daysInMonth > 0 ? min(100, (int) round($realisasiHari / $daysInMonth * 100)) : 0,
            ];
        }

        $shifts = [];
        foreach (OperasiProgram5s5r::SHIFTS as $shift) {
            $rows = $filled->where('shift', $shift);
            $kondisi = array_fill_keys(OperasiProgram5s5r::KONDISI, 0);
            foreach ($rows as $row) {
                if (isset($kondisi[(string) $row->kondisi_akhir])) {
                    $kondisi[(string) $row->kondisi_akhir]++;
                }
            }

            $shifts[] = [
                'shift' => $shift,
                'hari' => $rows->pluck('day')->unique()->count(),
                'program' => $rows->count(),
                'kondisi' => $kondisi,
                'foto' => $photoCounts[$shift] ?? 0,
            ];
        }

        $temuan = $filled
            ->filter(fn (OperasiProgram5s5rItem $item): bool => in_array((string) $item->kondisi_awal, self::FINDING_CONDITIONS, true)
                || in_array((string) $item->kondisi_akhir, self::FINDING_CONDITIONS, true))
            ->sortBy(fn (OperasiProgram5s5rItem $item): string => sprintf('%02d-%d', $item->day, array_search($item->shift, OperasiProgram5s5r::SHIFTS, true)))
            ->values()
            ->map(fn (OperasiProgram5s5rItem $item): array => [
                'tanggal' => sprintf('%02d %s %d', $item->day, $monthName, $year),
                'shift' => $item->shift,
                'program' => OperasiProgram5s5r::PROGRAMS[$item->program]['label'] ?? ucfirst((string) $item->program),
                'pic' => (string) ($item->pic ?? ''),
                'kondisi_awal' => (string) ($item->kondisi_awal ?? ''),
                'tindakan' => implode(', ', array_values(array_filter(
                    OperasiProgram5s5r::TINDAKAN,
                    fn (string $label, string $column): bool => (bool) $item->{$column},
                    ARRAY_FILTER_USE_BOTH,
                ))),
                'progres' => $item->progres ? $item->progres.'%' : '',
                'kondisi_akhir' => (string) ($item->kondisi_akhir ?? ''),
                'keterangan' => (string) ($item->keterangan ?? ''),
            ])
            ->all();

        $days = array_map(function (int $day) use ($year, $month): array {
            $date = Carbon::create($year, $month, $day);

            return ['day' => $day, 'is_weekend' => $date->isWeekend()];
        }, range(1, $daysInMonth));

        $totalTarget = $daysInMonth * count($programs);
        $totalRealisasi = array_sum(array_column($programs, 'realisasi'));

        return [
            'has_input' => $filled->isNotEmpty() || array_sum($photoCounts) > 0,
            'days' => $days,
            'programs' => $programs,
            'shifts' => $shifts,
            'temuan' => $temuan,
            'jadwal' => $this->jadwal5s5r($unit, $month, $year),
            'totals' => [
                'target' => $totalTarget,
                'realisasi' => $totalRealisasi,
                'pelaksanaan' => array_sum(array_column($programs, 'pelaksanaan')),
                'kinerja' => $totalTarget > 0 ? min(100, (int) round($totalRealisasi / $totalTarget * 100)) : 0,
                'foto' => array_sum($photoCounts),
            ],
        ];
    }

    /**
     * The Jadwal Program 5S 5R rows (rencana vs realisasi per pelaksana), with
     * realisasi merged from the daily input like the jadwal page does.
     *
     * @return list<array{pelaksana: string, target: int, rencana_count: int, realisasi_count: int, performance: int}>
     */
    private function jadwal5s5r(Unit $unit, int $month, int $year): array
    {
        $rawRows = Operasi5s5rJadwal::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        if ($rawRows->isEmpty()) {
            return [];
        }

        $syncedByRow = $this->realisasiSync->operasi5s5rDaysForRows(
            $unit->id,
            $year,
            $month,
            $rawRows->map(fn (Operasi5s5rJadwal $r): array => [
                'employee_id' => $r->employee_id,
                'shift' => $r->shift,
                'rencana' => $r->rencana ?? [],
            ])->all(),
        );

        return $rawRows->values()->map(function (Operasi5s5rJadwal $r, int $idx) use ($syncedByRow): array {
            $rencana = array_map('intval', (array) ($r->rencana ?? []));
            $realisasi = JadwalRealisasiSync::mergeDays((array) ($r->realisasi ?? []), $syncedByRow[$idx] ?? []);

            return [
                'pelaksana' => $r->displayPelaksana(),
                'target' => (int) $r->target,
                'rencana_count' => count($rencana),
                'realisasi_count' => count($realisasi),
                'performance' => $r->target > 0 ? (int) round(count($realisasi) / $r->target * 100) : 0,
            ];
        })->all();
    }

    /**
     * @return array{machines: list<array<string, mixed>>, temuan: list<array<string, string>>, totals: array<string, int>}
     */
    public function patrolCheck(Unit $unit, int $month, int $year): array
    {
        $records = OperasiPatrolCheckMesin::query()
            ->with('entries')
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('nama_mesin')->orderBy('id')
            ->get()
            ->filter(fn (OperasiPatrolCheckMesin $r): bool => trim((string) $r->nama_mesin) !== '')
            ->unique(fn (OperasiPatrolCheckMesin $r): string => (string) $r->nama_mesin)
            ->values();

        $monthName = Indonesian::monthName($month);
        $machines = [];
        $temuan = [];

        foreach ($records as $record) {
            $name = (string) $record->nama_mesin;
            $isChecklist = $record->format === OperasiPatrolCheckMesin::FORMAT_CHECKLIST || $record->entries->isNotEmpty();
            $normal = 0;
            $tidakNormal = 0;
            $flm = 0;
            $cm = 0;
            $days = [];
            $notes = [];

            if ($isChecklist) {
                foreach ($record->entries as $entry) {
                    /** @var OperasiPatrolCheckEntry $entry */
                    $days[$entry->tanggal->toDateString()] = true;
                    if (trim((string) $entry->catatan) !== '') {
                        $notes[] = trim((string) $entry->catatan);
                    }

                    foreach ((array) ($entry->items ?? []) as $item) {
                        $status = strtoupper(trim((string) ($item['status'] ?? '')));
                        if ($status === 'N') {
                            $normal++;
                        } elseif ($status === 'TN') {
                            $tidakNormal++;
                            $tindak = strtolower(trim((string) ($item['tindak_lanjut'] ?? '')));
                            $flm += $tindak === 'flm' ? 1 : 0;
                            $cm += $tindak === 'cm' ? 1 : 0;
                            $temuan[] = [
                                'tanggal' => $entry->tanggal->day.' '.$monthName.' '.$year,
                                'shift' => trim($entry->shift.($entry->jam ? ' · '.$entry->jam : '')),
                                'petugas' => (string) ($entry->operator_name ?? ''),
                                'mesin' => $name,
                                'komponen' => trim(((string) ($item['system'] ?? '')).' — '.((string) ($item['peralatan'] ?? '')), ' —'),
                                'catatan' => (string) ($item['catatan'] ?? ''),
                                'tindak_lanjut' => $tindak === '' ? '' : strtoupper($tindak),
                            ];
                        }
                    }
                }
                $pemeriksaan = $record->entries->count();
            } else {
                foreach ((array) ($record->items ?? []) as $item) {
                    $findings = is_array($item['findings'] ?? null) ? $item['findings'] : [];
                    foreach ((array) ($item['checks'] ?? []) as $day => $mark) {
                        $mark = OperasiPatrolCheckMesin::checkMark($mark);
                        if ($mark === null) {
                            continue;
                        }
                        $days[(int) $day] = true;
                        if ($mark === 'N') {
                            $normal++;

                            continue;
                        }

                        $tidakNormal++;
                        $finding = is_array($findings[(string) $day] ?? null) ? $findings[(string) $day] : [];
                        $tindak = strtolower(trim((string) ($finding['tindak_lanjut'] ?? '')));
                        $flm += $tindak === 'flm' ? 1 : 0;
                        $cm += $tindak === 'cm' ? 1 : 0;
                        $temuan[] = [
                            'tanggal' => ((int) $day).' '.$monthName.' '.$year,
                            'shift' => trim(((string) ($finding['shift'] ?? '')).(! empty($finding['jam']) ? ' · '.$finding['jam'] : '')),
                            'petugas' => '',
                            'mesin' => $name,
                            'komponen' => trim(((string) ($item['system'] ?? '')).' — '.((string) ($item['peralatan'] ?? '')), ' —'),
                            'catatan' => (string) ($finding['catatan'] ?? ''),
                            'tindak_lanjut' => $tindak === '' ? '' : strtoupper($tindak),
                        ];
                    }
                }
                if (trim((string) $record->catatan) !== '') {
                    $notes[] = trim((string) $record->catatan);
                }
                $pemeriksaan = count($days);
            }

            $checked = $normal + $tidakNormal;
            $machines[] = [
                'nama' => $name,
                'format' => $isChecklist ? 'Checklist per Shift' : 'Bulanan (N/T)',
                'hari' => count($days),
                'pemeriksaan' => $pemeriksaan,
                'normal' => $normal,
                'tidak_normal' => $tidakNormal,
                'persen_normal' => $checked > 0 ? round($normal / $checked * 100, 1) : null,
                'flm' => $flm,
                'cm' => $cm,
                'catatan' => implode('; ', array_slice(array_values(array_unique($notes)), 0, 3)),
            ];
        }

        $normalTotal = array_sum(array_column($machines, 'normal'));
        $tnTotal = array_sum(array_column($machines, 'tidak_normal'));

        return [
            'machines' => $machines,
            'temuan' => $temuan,
            'totals' => [
                'pemeriksaan' => array_sum(array_column($machines, 'pemeriksaan')),
                'normal' => $normalTotal,
                'tidak_normal' => $tnTotal,
                'flm' => array_sum(array_column($machines, 'flm')),
                'cm' => array_sum(array_column($machines, 'cm')),
                'persen_normal' => ($normalTotal + $tnTotal) > 0 ? round($normalTotal / ($normalTotal + $tnTotal) * 100, 1) : null,
            ],
        ];
    }

    /**
     * Names of the machines with a Patrol Check Mesin sheet saved this month.
     *
     * @return list<string>
     */
    public function patrolMachineNames(Unit $unit, int $month, int $year): array
    {
        return OperasiPatrolCheckMesin::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('nama_mesin')->orderBy('id')
            ->pluck('nama_mesin')
            ->map(fn (?string $name): string => trim((string) $name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique()->values()->all();
    }

    public function renderPatrolCheckSection(Unit $unit, int $month, int $year): string
    {
        return View::make('operasi.laporan.partials.patrol-check-section', [
            'kop' => ['unitName' => $unit->name],
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'patrol' => $this->patrolCheck($unit, $month, $year),
        ])->render();
    }

    public function renderProgram5s5rSection(Unit $unit, int $month, int $year): string
    {
        return View::make('operasi.laporan.partials.program-5s5r-section', [
            'kop' => ['unitName' => $unit->name],
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'recap' => $this->program5s5r($unit, $month, $year),
        ])->render();
    }

    /**
     * Replace one `.op-section` (by id) of a saved document with a freshly
     * rendered one — up to the page break before the next section. The HTML is
     * returned untouched when the section is not found.
     */
    public static function replaceSection(string $html, string $sectionId, string $replacement): string
    {
        $id = preg_quote($sectionId, '#');
        $pattern = '#<div\b(?=[^>]*\bclass="[^"]*\bop-section\b[^"]*")(?=[^>]*\bid="'.$id.'")[^>]*>.*?(?=<div\b[^>]*\bclass="[^"]*\bpage-break\b[^"]*"[^>]*>(?:\s|&nbsp;)*</div>\s*(?:<!--.*?-->\s*|\{\{--.*?--\}\}\s*)?<div\b[^>]*\bclass="[^"]*\bop-section\b)#si';

        if (preg_match($pattern, $html) === 1) {
            return SafeRegex::replaceCallback($pattern, static fn (): string => $replacement."\n\n", $html, 1);
        }

        return $html;
    }
}
