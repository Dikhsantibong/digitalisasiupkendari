<?php

namespace App\Services\Operasi;

use App\Enums\JamMesinJenis;
use App\Enums\MesinHarianJenis;
use App\Models\Feeder;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPemakaianPelumas;
use App\Models\OperatorMutasi;
use App\Models\Unit;
use App\Services\Operator\StartStopSheet;
use App\Services\Reports\UlReportScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The data pages of the Laporan Operasi (user, 2026-12-22), in the unit's
 * Excel layout, each filled from the inputs of Akses Pengusahaan Operasi —
 * nothing is typed twice:
 *
 * - Data Pembangkit: the master mesin (Admin → Mesin) with the month's
 *   kondisi of Kinerja Unit Mesin;
 * - Data Operasi (NERC-GADS): Jam Pembangkit (operasi / pemeliharaan / MO /
 *   gangguan / standby), Stand kWh Harian, Start Stop Mesin, Jumlah Kali
 *   Gangguan and Data Kinerja Pembangkit Termal (with its corrections);
 * - Heat Rate, Efisiensi Thermal & SFC: Stand kWh Harian, Pemakaian Bahan
 *   Bakar per jenis and the nilai kalor of Rekap Penerimaan BBM;
 * - Data Pemeliharaan: the days with jam pemeliharaan (PO) / MO;
 * - Data Gangguan: the gangguan of Kondisi Abnormal;
 * - Rekap Penerimaan / Pemakaian BBM and Pemakaian Pelumas: per day;
 * - Beban Harian Tertinggi: the Logsheet Operator, Gangguan Feeder: the
 *   Lembar Mutasi (both of the operator's menus).
 *
 * Every method runs inside {@see UlReportScope::run()} (the report does), so
 * the induk unit stands for the whole UL.
 */
class LaporanPembangkitPages
{
    /** Kalor of a liter of BBM when Rekap Penerimaan BBM has none (as Data Kinerja Termal). */
    public const DEFAULT_KCAL_PER_LITER = KinerjaTermalSheet::KCAL_PER_LITER * KinerjaTermalSheet::DENSITY;

    public function __construct(
        private readonly JamMesinSheet $jam,
        private readonly KwhSheet $kwh,
        private readonly KinerjaMesinSheet $kinerja,
        private readonly KinerjaTermalSheet $termal,
        private readonly MesinHarianSheet $mesin,
        private readonly PemakaianBbmSheet $bbm,
        private readonly PemakaianPelumasSheet $pelumas,
        private readonly PelumasOpname $opname,
        private readonly RekapPenerimaanBbmSheet $penerimaan,
        private readonly StartStopSheet $startStop,
    ) {}

    /**
     * NERACA DAYA: daya terpasang, DMN, DMN/SLO and DMP of Master Mesin per
     * mesin (user, 2026-12-28) with its highest load of the month, and what is
     * left of the DMP at the highest load of all mesin together. A figure the
     * master does not have is null and not in the total; `missing` names its
     * mesin, and without every DMP there is no reserve.
     *
     * @return array{groups: list<array{unit: string, rows: list<array<string, mixed>>}>, totals: array<string, float|null>, missing: array<string, list<string>>, peak: array{day: int, kw: float, jam: string}|null, reserve: float|null}
     */
    public function neracaDaya(Unit $unit, int $month, int $year): array
    {
        $machines = $this->machines($unit)->loadMissing('unit:id,name');
        $refs = $machines->map(fn (Machine $machine): array => ['id' => $machine->id])->all();
        $loads = $this->mesin->summarize(
            MesinHarianJenis::BebanTinggi,
            $this->mesin->bebanTertinggi($unit, $month, $year, $refs),
            $refs,
            Carbon::create($year, $month, 1)->daysInMonth,
        )['by_machine'];
        $figure = fn (?string $value): ?float => $value === null ? null : (float) $value;

        $groups = $machines->groupBy('unit_id')->map(fn (Collection $own): array => [
            'unit' => (string) $own->first()->unit?->name,
            'rows' => $own->sortBy('name', SORT_NATURAL)->map(fn (Machine $machine): array => [
                'name' => $machine->name,
                'terpasang' => $figure($machine->capacity_kw),
                'dmn' => $figure($machine->daya_mampu_netto_kw),
                'dmn_slo' => $figure($machine->daya_mampu_slo_kw),
                'dmp' => $figure($machine->daya_mampu_pasok_kw ?? $machine->daya_mampu_netto_kw),
                'beban' => (float) ($loads[$machine->id] ?? 0),
            ])->values()->all(),
        ])->sortBy('unit', SORT_NATURAL)->values()->all();

        $rows = array_merge(...array_column($groups, 'rows'));
        $totals = [];
        $missing = [];
        foreach (['terpasang' => 'Daya Terpasang', 'dmn' => 'DMN', 'dmn_slo' => 'DMN/SLO', 'dmp' => 'DMP'] as $field => $label) {
            $known = array_filter(array_column($rows, $field), fn (?float $value): bool => $value !== null);
            $totals[$field] = $known === [] ? null : round(array_sum($known), 2);
            foreach ($rows as $row) {
                if ($row[$field] === null) {
                    $missing[$label][] = $row['name'];
                }
            }
        }
        $peak = $this->bebanHarian($unit, $month, $year)['peak'];

        return [
            'groups' => $groups,
            'totals' => $totals,
            'missing' => $missing,
            'peak' => $peak,
            'reserve' => $peak === null || $totals['dmp'] === null || isset($missing['DMP']) ? null : round($totals['dmp'] - $peak['kw'], 2),
        ];
    }

    /**
     * DATA - DATA PEMBANGKIT TENAGA LISTRIK: one row per mesin.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function dataPembangkit(Unit $unit, int $month, int $year): array
    {
        $kinerja = $this->kinerjaByMachine($unit, $month, $year);
        $hours = $this->hoursByMachine($unit, $month, $year);

        $rows = $this->machines($unit)->map(function (Machine $machine) use ($kinerja, $hours): array {
            $k = $kinerja[$machine->id] ?? [];

            return [
                'name' => $machine->name,
                'serial_number' => (string) $machine->serial_number,
                'merk' => (string) $machine->merk,
                'type' => (string) $machine->type,
                'tahun_operasi' => $machine->tahun_operasi,
                'jumlah' => 1,
                'trafo_merk' => (string) $machine->trafo_merk,
                'trafo_tegangan' => (string) $machine->trafo_tegangan,
                'trafo_kapasitas_kva' => $machine->trafo_kapasitas_kva === null ? null : (float) $machine->trafo_kapasitas_kva,
                'sistem' => (string) $machine->sistem,
                'tegangan_jaringan' => (string) $machine->tegangan_jaringan,
                'terpasang' => (float) $machine->capacity_kw,
                'gross' => $this->dayaMampuGross($machine, $k),
                'netto' => $this->dayaMampuNetto($machine, $k),
                'status' => $this->status($machine, $k, $hours[$machine->id] ?? []),
                'slo_expired_at' => $machine->slo_expired_at?->format('d-m-Y'),
            ];
        })->values()->all();

        return [
            'rows' => $rows,
            'totals' => [
                'jumlah' => (float) count($rows),
                'trafo_kapasitas_kva' => round(array_sum(array_map(fn (array $row): float => (float) $row['trafo_kapasitas_kva'], $rows)), 2),
                'terpasang' => round(array_sum(array_column($rows, 'terpasang')), 2),
                'gross' => round(array_sum(array_column($rows, 'gross')), 2),
                'netto' => round(array_sum(array_column($rows, 'netto')), 2),
            ],
        ];
    }

    /**
     * DATA - DATA OPERASI (NERC - GADS): hours, starts, gangguan, energy and
     * the kinerja indices per mesin. Derating (EFDH / EPDH / EMDH), OMC
     * outage, gagal start, gangguan luar, susut trafo and energi import have
     * no input yet and print 0.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, float>, ph: float}
     */
    public function nercGads(Unit $unit, int $month, int $year): array
    {
        $ph = (float) Carbon::create($year, $month, 1)->daysInMonth * 24;
        $kinerja = $this->kinerjaByMachine($unit, $month, $year);
        $hours = $this->hoursByMachine($unit, $month, $year);
        $energy = $this->energyByMachine($unit, $month, $year);
        $starts = $this->startsByMachine($unit, $month, $year);
        $kali = $this->kaliGangguanByMachine($unit, $month, $year);
        $termal = collect($this->termal->build($unit, $month, $year)['rows'])
            ->mapWithKeys(fn (array $row): array => [$row['machine']['id'] => $row['values']])->all();

        $rows = $this->machines($unit)->map(function (Machine $machine) use ($ph, $kinerja, $hours, $energy, $starts, $kali, $termal): array {
            $h = $hours[$machine->id] ?? [];
            $sh = $h['operasi'] ?? 0.0;
            $poh = $h['pemeliharaan'] ?? 0.0;
            $moh = $h['mo'] ?? 0.0;
            $foh = $h['gangguan'] ?? 0.0;
            $rsh = ($h['standby'] ?? 0.0) > 0 ? $h['standby'] : max(0.0, round($ph - $sh - $poh - $moh - $foh, 2));
            $k = $kinerja[$machine->id] ?? [];
            $t = $termal[$machine->id] ?? [];
            $gross = $energy[$machine->id]['produksi'] ?? 0.0;
            $nett = $energy[$machine->id]['nett'] ?? 0.0;
            $ps = $energy[$machine->id]['ps'] ?? 0.0;
            $terpasang = (float) $machine->capacity_kw;
            $netto = $this->dayaMampuNetto($machine, $k);
            $pct = fn (float $a, float $b): float => $b > 0 ? round($a / $b * 100, 2) : 0.0;

            return [
                'name' => $machine->name,
                'jenis' => 'PLTD',
                'terpasang' => $terpasang,
                'gross_kw' => $this->dayaMampuGross($machine, $k),
                'netto_kw' => $netto,
                'ph' => $ph,
                'ah' => round($sh + $rsh, 2),
                'sh' => $sh,
                'poh' => $poh,
                'moh' => $moh,
                'foh' => $foh,
                'rsh' => $rsh,
                'outage_omc' => 0.0,
                'efdh' => 0.0,
                'epdh' => 0.0,
                'emdh' => 0.0,
                'derat_omc' => 0.0,
                'start_total' => (float) ($starts[$machine->id] ?? 0),
                'start_gagal' => 0.0,
                'gangguan_dalam' => (float) ($kali[$machine->id] ?? 0),
                'gangguan_luar' => 0.0,
                'produksi_gross' => $gross,
                'produksi_nett' => $nett,
                'ps_sentral' => $ps,
                'susut_trafo' => 0.0,
                'energi_import' => 0.0,
                'ps_st' => $ps,
                'susut_trafo_pct' => 0.0,
                // GCF / EAF / EFOR / SOF / SdOF as Data Kinerja Pembangkit Termal prints them (corrections included).
                'gcf' => (float) ($t['cf'] ?? $pct($gross, $terpasang * $ph)),
                'ncf' => $pct($nett, $netto * $ph),
                'eaf' => (float) ($t['eaf'] ?? 0),
                'efor' => (float) ($t['efor'] ?? 0),
                'sof' => (float) ($t['sof'] ?? 0),
                'sdof' => (float) ($t['sdof'] ?? 0),
            ];
        })->values()->all();

        $sum = fn (string $field): float => round(array_sum(array_column($rows, $field)), 2);
        $totals = [];
        foreach (['terpasang', 'gross_kw', 'netto_kw', 'ph', 'ah', 'sh', 'poh', 'moh', 'foh', 'rsh', 'outage_omc', 'efdh', 'epdh', 'emdh', 'derat_omc', 'start_total', 'start_gagal', 'gangguan_dalam', 'gangguan_luar', 'produksi_gross', 'produksi_nett', 'ps_sentral', 'susut_trafo', 'energi_import', 'ps_st', 'sdof'] as $field) {
            $totals[$field] = $sum($field);
        }
        $pct = fn (float $a, float $b): float => $b > 0 ? round($a / $b * 100, 2) : 0.0;
        $totals['susut_trafo_pct'] = 0.0;
        $totals['gcf'] = $pct($totals['produksi_gross'], $totals['terpasang'] * $ph);
        $totals['ncf'] = $pct($totals['produksi_nett'], $totals['netto_kw'] * $ph);
        // Unit indices weighted by daya terpasang, as the NERC-GADS pooled figures.
        foreach (['eaf', 'efor', 'sof'] as $field) {
            $totals[$field] = $totals['terpasang'] > 0
                ? round(array_sum(array_map(fn (array $row): float => $row[$field] * $row['terpasang'], $rows)) / $totals['terpasang'], 2)
                : 0.0;
        }

        return ['rows' => $rows, 'totals' => $totals, 'ph' => $ph];
    }

    /**
     * HEAT RATE, EFISIENSI THERMAL DAN SFC per mesin: liters per jenis BBM ×
     * nilai kalor (Rekap Penerimaan BBM, else {@see self::DEFAULT_KCAL_PER_LITER}).
     *
     * @return array{fuels: list<array{code: string, name: string, kalor: float, kalor_from_receipts: bool}>, rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function heatRate(Unit $unit, int $month, int $year): array
    {
        $kinerja = $this->kinerjaByMachine($unit, $month, $year);
        $energy = $this->energyByMachine($unit, $month, $year);
        $liters = $this->bbmLitersByMachine($unit, $month, $year);
        $kalor = $this->kalorByFuel($unit, $month, $year);
        $fuels = array_map(fn (array $fuel): array => [
            'code' => $fuel['code'],
            'name' => $fuel['name'],
            'kalor' => $kalor[strtoupper($fuel['code'])] ?? round(self::DEFAULT_KCAL_PER_LITER, 2),
            'kalor_from_receipts' => isset($kalor[strtoupper($fuel['code'])]),
        ], $this->bbm->columns($unit));

        $rows = $this->machines($unit)->map(function (Machine $machine) use ($kinerja, $energy, $liters, $fuels): array {
            $gross = $energy[$machine->id]['produksi'] ?? 0.0;
            $nett = $energy[$machine->id]['nett'] ?? 0.0;
            $byFuel = [];
            $kalori = 0.0;
            foreach ($fuels as $fuel) {
                $liter = $liters[$fuel['code']][$machine->id] ?? 0.0;
                $byFuel[$fuel['code']] = $liter;
                $kalori += $liter * $fuel['kalor'];
            }

            return [
                'name' => $machine->name,
                'gross_kw' => $this->dayaMampuGross($machine, $kinerja[$machine->id] ?? []),
                'produksi' => $gross,
                'netto' => $nett,
                'liters' => $byFuel,
                ...$this->rates($gross, $nett, array_sum($byFuel), $kalori),
            ];
        })->values()->all();

        $gross = round(array_sum(array_column($rows, 'produksi')), 2);
        $nett = round(array_sum(array_column($rows, 'netto')), 2);
        $byFuel = [];
        foreach ($fuels as $fuel) {
            $byFuel[$fuel['code']] = round(array_sum(array_map(fn (array $row): float => $row['liters'][$fuel['code']], $rows)), 2);
        }
        $kalori = array_sum(array_column($rows, 'kalori'));

        return [
            'fuels' => $fuels,
            'rows' => $rows,
            'totals' => [
                'gross_kw' => round(array_sum(array_column($rows, 'gross_kw')), 2),
                'produksi' => $gross,
                'netto' => $nett,
                'liters' => $byFuel,
                ...$this->rates($gross, $nett, array_sum($byFuel), $kalori),
            ],
        ];
    }

    /**
     * DATA PEMELIHARAAN PEMBANGKIT: each run of consecutive days with jam
     * pemeliharaan (status PO) or jam MO (MOH) of a mesin is one outage.
     * The clock time is known when the outage spans days (it starts at the
     * end of the first day and ends in the last one); a single day shows the
     * hours only.
     *
     * @return array{groups: list<array{name: string, events: list<array<string, mixed>>, total: array<string, float>}>, totals: array<string, float>}
     */
    public function pemeliharaan(Unit $unit, int $month, int $year): array
    {
        $kinerja = $this->kinerjaByMachine($unit, $month, $year);
        $machines = $this->jam->machines($unit);
        $readings = [
            'PO' => $this->jam->readings($unit, JamMesinJenis::Pemeliharaan, $month, $year, $machines),
            'MOH' => $this->jam->readings($unit, JamMesinJenis::MaintenanceOutage, $month, $year, $machines),
        ];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        $groups = [];
        foreach ($this->machines($unit) as $machine) {
            $mw = round($this->dayaMampuGross($machine, $kinerja[$machine->id] ?? []) / 1000, 3);
            $events = [];
            foreach ($readings as $status => $byMachine) {
                foreach ($this->runs($byMachine[$machine->id] ?? [], $daysInMonth) as $run) {
                    $events[] = $this->outageEvent($status, $run, $mw, $month, $year);
                }
            }

            if ($events === []) {
                continue;
            }

            usort($events, fn (array $a, array $b): int => [$a['from_day'], $a['status']] <=> [$b['from_day'], $b['status']]);
            $groups[] = [
                'name' => $machine->name,
                'events' => $events,
                'total' => [
                    'po' => round(array_sum(array_column($events, 'po')), 2),
                    'moh' => round(array_sum(array_column($events, 'moh')), 2),
                    'produksi_hilang' => round(array_sum(array_column($events, 'produksi_hilang')), 3),
                ],
            ];
        }

        $total = fn (string $field): float => round(array_sum(array_map(fn (array $group): float => $group['total'][$field], $groups)), 3);

        return ['groups' => $groups, 'totals' => ['po' => $total('po'), 'moh' => $total('moh'), 'produksi_hilang' => $total('produksi_hilang')]];
    }

    /**
     * DATA GANGGUAN PEMBANGKIT: the gangguan of Kondisi Abnormal (Input
     * Operasi) of the month, per mesin. Finish = start + durasi gangguan
     * (else jam selesai, the next day when it is before the start); a
     * gangguan without jam selesai is still OPEN.
     *
     * @return array{groups: list<array{name: string, events: list<array<string, mixed>>, total: array<string, float>}>, totals: array<string, float>}
     */
    public function gangguan(Unit $unit, int $month, int $year): array
    {
        $kinerja = $this->kinerjaByMachine($unit, $month, $year);
        $machines = $this->machines($unit)->keyBy('id');

        $events = KondisiAbnormal::query()
            ->with('machine:id,name,capacity_kw,daya_mampu_gross_kw')
            ->whereIn('unit_id', UlReportScope::unitIdsFor($unit->id))
            ->where('is_gangguan', 1)
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->orderBy('id')
            ->get()
            ->map(function (KondisiAbnormal $row) use ($kinerja, $machines): array {
                $machine = $machines->get($row->machine_id) ?? $row->machine;
                $mw = $machine === null ? 0.0 : round($this->dayaMampuGross($machine, $kinerja[$machine->id] ?? []) / 1000, 3);
                $start = $this->at($row->tanggal, $row->jam_mulai);
                $durasi = (float) $row->durasi_gangguan;
                $finish = null;
                if ($start !== null && $durasi > 0) {
                    $finish = $start->copy()->addMinutes((int) round($durasi * 60));
                } elseif ($start !== null && filled($row->jam_selesai)) {
                    $finish = $this->at($row->tanggal, $row->jam_selesai);
                    if ($finish !== null && $finish->lessThan($start)) {
                        $finish->addDay();
                    }
                    $durasi = $finish === null ? 0.0 : round($start->diffInMinutes($finish) / 60, 2);
                }
                $text = strtolower(implode(' ', [$row->peralatan, $row->uraian_kondisi, $row->parameter_terkait]));

                return [
                    'machine_id' => $machine?->id,
                    'name' => $machine?->name ?? 'MESIN BELUM DIPILIH',
                    'mw' => $mw,
                    'start' => $start ?? $row->tanggal,
                    'start_time' => $start?->format('H:i'),
                    'finish' => $finish,
                    'fo' => round($durasi, 2),
                    'produksi_hilang' => round($mw * $durasi, 3),
                    'penyebab' => (string) ($row->uraian_kondisi ?: $row->parameter_terkait),
                    'peralatan' => (string) $row->peralatan,
                    'kategori' => $this->kategoriPeralatan($text),
                    'penanggulangan' => (string) ($row->tl_pendek_keterangan ?: ($row->tl_panjang ?: $row->kronologi)),
                    'target' => filled($row->jam_selesai) || (float) $row->durasi_gangguan > 0 ? 'CLOSE' : 'OPEN',
                ];
            });

        $groups = $events->groupBy('name')->map(fn ($rows, string $name): array => [
            'name' => $name,
            'events' => $rows->values()->all(),
            'total' => [
                'fo' => round($rows->sum('fo'), 2),
                'produksi_hilang' => round($rows->sum('produksi_hilang'), 3),
                'kali' => (float) $rows->count(),
            ],
        ])->values()->all();

        return [
            'groups' => $groups,
            'totals' => [
                'fo' => round($events->sum('fo'), 2),
                'produksi_hilang' => round($events->sum('produksi_hilang'), 3),
                'kali' => (float) $events->count(),
            ],
        ];
    }

    /**
     * REKAP PENERIMAAN BAHAN BAKAR MINYAK: every day of the month, the rows of
     * Rekap Penerimaan BBM (Fuel Facility + corrections) of that day summed.
     * Total harga = liter × (harga + ongkos angkut + biaya surveyor) per liter.
     *
     * @return array{fuels: list<string>, days: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function penerimaanBbm(Unit $unit, int $month, int $year): array
    {
        $rows = $this->penerimaanRows($unit, $month, $year);
        $fallbackFuel = (string) ($this->bbm->columns($unit)[0]['code'] ?? 'BBM');
        $fuelOf = fn (array $row): string => strtoupper(trim((string) $row['jenis_bbm'])) ?: strtoupper($fallbackFuel);
        $fuels = array_values(array_unique(array_merge([strtoupper($fallbackFuel)], array_map($fuelOf, $rows))));
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $number = fn (mixed $value): float => PersediaanSheet::liters((string) $value);

        $days = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = Carbon::create($year, $month, $day);
            $ofDay = array_values(array_filter($rows, fn (array $row): bool => $row['tanggal'] === $date->toDateString()));
            $volumes = array_fill_keys($fuels, 0.0);
            $kalorSum = 0.0;
            $kalorLiters = 0.0;
            $harga = 0.0;
            foreach ($ofDay as $row) {
                $liter = $number($row['volume_liter']);
                $volumes[$fuelOf($row)] += $liter;
                if ($number($row['nilai_kalor']) > 0) {
                    $kalorSum += $liter * $number($row['nilai_kalor']);
                    $kalorLiters += $liter;
                }
                $harga += $liter * ($number($row['harga_per_liter']) + $number($row['ongkos_angkut']) + $number($row['biaya_surveyor']));
            }
            $first = fn (string $field): string => (string) (collect($ofDay)->pluck($field)->first(fn (mixed $value): bool => trim((string) $value) !== '') ?? '');

            $days[] = [
                'date' => $date,
                'pemasok' => $first('pemasok') ?: RekapPenerimaanBbmSheet::DEFAULT_PEMASOK,
                'nomor_surat' => implode(', ', array_unique(array_filter(array_map(fn (array $row): string => trim((string) $row['no_do_bl']), $ofDay)))),
                'volumes' => array_map(fn (float $v): float => round($v, 2), $volumes),
                'nilai_kalor' => $kalorLiters > 0 ? round($kalorSum / $kalorLiters, 2) : null,
                'dikirim' => implode(' - ', array_unique(array_filter(array_map(fn (array $row): string => match ($row['transport_mode']) {
                    'kapal' => 'SPOB',
                    'mobil' => 'Truck Tangki',
                    default => '',
                }, $ofDay)))),
                'harga_per_liter' => $first('harga_per_liter') === '' ? null : $number($first('harga_per_liter')),
                'ongkos_angkut' => $first('ongkos_angkut') === '' ? null : $number($first('ongkos_angkut')),
                'biaya_surveyor' => $first('biaya_surveyor') === '' ? null : $number($first('biaya_surveyor')),
                'total_harga' => round($harga, 2),
                'keterangan' => implode('; ', array_unique(array_filter(array_map(fn (array $row): string => trim((string) $row['keterangan']), $ofDay)))),
            ];
        }

        return [
            'fuels' => $fuels,
            'days' => $days,
            'totals' => [
                'volumes' => array_map(fn (string $fuel): float => round(array_sum(array_map(fn (array $day): float => $day['volumes'][$fuel], $days)), 2), array_combine($fuels, $fuels)),
                'total_harga' => round(array_sum(array_column($days, 'total_harga')), 2),
            ],
        ];
    }

    /**
     * REKAP PEMAKAIAN BAHAN BAKAR MINYAK: Pemakaian Bahan Bakar per day, per
     * jenis BBM and mesin.
     *
     * @return array<string, mixed> see {@see self::daily()}
     */
    public function pemakaianBbm(Unit $unit, int $month, int $year): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $fuels = $this->bbm->columns($unit);
        $record = UlReportScope::first(OperasiPemakaianBbm::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year));
        $readings = $this->bbm->sanitize($record?->raw_readings ?? [], $fuels, $daysInMonth);

        return $this->daily($fuels, fn (string $code, int $machineId): string => $this->bbm->key($code, $machineId), 'code', $readings, $month, $year, $daysInMonth);
    }

    /**
     * REKAP PEMAKAIAN PELUMAS: Pemakaian Pelumas (tambah + ganti) per day, per
     * jenis pelumas and mesin. A day it does not hold for a jenis comes from the
     * operators' Opname Pelumas (user, 2026-12-28). The opname is per unit, not
     * per mesin: its amount goes to the mesin only when the jenis has one, else
     * to the JUMLAH of the jenis.
     *
     * @return array<string, mixed> see {@see self::daily()}, with `from_opname`
     */
    public function pemakaianPelumas(Unit $unit, int $month, int $year): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $lubricants = $this->pelumas->columns($unit);
        $record = UlReportScope::first(OperasiPemakaianPelumas::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year));
        $filled = $this->opname->fill($unit, $month, $year, $record?->raw_readings ?? [], $lubricants);

        return [
            ...$this->daily($lubricants, fn (int $id, int $machineId): string => $this->pelumas->key($id, $machineId), 'id', $filled['readings'], $month, $year, $daysInMonth, $filled['shared']),
            'from_opname' => $filled['used'],
        ];
    }

    /**
     * BEBAN HARIAN TERTINGGI: per day the highest load the mesin carried
     * together, from the kW readings of the Logsheet Operator (the same
     * readings as Beban Tertinggi, which is the highest per mesin): per hour
     * the loads of all mesin added up, then the highest hour of the day, of
     * 00:00–17:00 (pagi) and of 18:00–24:00 (malam). A day without readings is null.
     *
     * @return array{days: array<int, array{tertinggi: array{kw: float, jam: string, mesin: int}, pagi: array{kw: float, jam: string, mesin: int}|null, malam: array{kw: float, jam: string, mesin: int}|null}|null>, peak: array{day: int, kw: float, jam: string}|null, average: float}
     */
    public function bebanHarian(Unit $unit, int $month, int $year): array
    {
        $hours = $this->mesin->bebanPerJam($unit, $month, $year);
        $days = [];
        $peak = null;

        for ($day = 1; $day <= Carbon::create($year, $month, 1)->daysInMonth; $day++) {
            $slots = collect($hours[$day] ?? [])->map(fn (array $loads, string $jam): array => [
                'kw' => round(array_sum($loads), 2),
                'jam' => $jam,
                'mesin' => count(array_filter($loads, fn (float $kw): bool => $kw > 0)),
            ])->filter(fn (array $slot): bool => $slot['kw'] > 0)->sortKeys();
            $highest = fn (Collection $of): ?array => $of->sortByDesc('kw')->first();

            $days[$day] = $slots->isEmpty() ? null : [
                'tertinggi' => $highest($slots),
                'pagi' => $highest($slots->filter(fn (array $slot): bool => $slot['jam'] < '18:00')),
                'malam' => $highest($slots->filter(fn (array $slot): bool => $slot['jam'] >= '18:00')),
            ];

            if ($days[$day] !== null && $days[$day]['tertinggi']['kw'] > ($peak['kw'] ?? 0)) {
                $peak = ['day' => $day, 'kw' => $days[$day]['tertinggi']['kw'], 'jam' => $days[$day]['tertinggi']['jam']];
            }
        }

        $filled = array_filter($days);

        return [
            'days' => $days,
            'peak' => $peak,
            'average' => $filled === [] ? 0.0 : round(array_sum(array_map(fn (array $day): float => $day['tertinggi']['kw'], $filled)) / count($filled), 2),
        ];
    }

    /**
     * GANGGUAN FEEDER: the kejadian of the operators' Lembar Mutasi ("Gangguan
     * Feeder / Start-Stop Mesin") about a feeder — the text says feeder or
     * penyulang, or names a feeder of the master together with a gangguan word
     * (feeder names can be common words, e.g. "Teluk"). No other menu records
     * the feeder disturbances.
     *
     * @return array{rows: list<array{tanggal: CarbonInterface, shift: string, jam: string|null, feeder: string|null, uraian: string}>}
     */
    public function gangguanFeeder(Unit $unit, int $month, int $year): array
    {
        $feeders = Feeder::query()->where('unit_id', $unit->id)->pluck('name')
            ->filter(fn (?string $name): bool => filled($name))->unique()
            // The longest name first: "Express 5" before "Express".
            ->sortByDesc(fn (string $name): int => mb_strlen($name))->values();
        $named = fn (string $text): ?string => $feeders->first(fn (string $name): bool => preg_match('/(?<![\pL\pN])'.preg_quote($name, '/').'(?![\pL\pN])/iu', $text) === 1);

        $rows = OperatorMutasi::query()
            ->where('unit_id', $unit->id)->whereYear('tanggal', $year)->whereMonth('tanggal', $month)
            ->get(['id', 'tanggal', 'shift', 'kejadian'])
            ->flatMap(fn (OperatorMutasi $mutasi): array => array_map(fn (array $kejadian): array => [
                'tanggal' => $mutasi->tanggal,
                'shift' => ucfirst($mutasi->shift),
                'jam' => filled($kejadian['jam'] ?? null) ? substr((string) $kejadian['jam'], 0, 5) : null,
                'feeder' => $named((string) ($kejadian['uraian'] ?? '')),
                'uraian' => trim((string) ($kejadian['uraian'] ?? '')),
            ], array_filter((array) $mutasi->kejadian, is_array(...))))
            ->filter(fn (array $row): bool => preg_match('/\b(feeder|penyulang)\b/i', $row['uraian']) === 1
                || ($row['feeder'] !== null && preg_match('/\b(gangguan|trip|padam|lepas|black\s?out|ocr|gfr|ufr|recloser?)\b/i', $row['uraian']) === 1))
            ->sortBy(fn (array $row): string => $row['tanggal']->toDateString().' '.($row['jam'] ?? '99:99'))
            ->values()->all();

        return ['rows' => $rows];
    }

    /**
     * Per day the amount of each (block, mesin) cell, the block totals and the
     * day total; then the month totals.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, array<int, float>>  $readings
     * @param  array<array-key, array<int, float>>  $perBlock  amounts known per block only (no mesin), by block and day
     * @return array{blocks: list<array<string, mixed>>, days: list<array<string, mixed>>, totals: array<string, mixed>, key_of: \Closure, id_field: string}
     */
    private function daily(array $blocks, \Closure $keyOf, string $idField, array $readings, int $month, int $year, int $daysInMonth, array $perBlock = []): array
    {
        $days = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $values = [];
            $byBlock = [];
            foreach ($blocks as $block) {
                $byBlock[(string) $block[$idField]] = (float) ($perBlock[$block[$idField]][$day] ?? 0);
                foreach ($block['machines'] as $machine) {
                    $key = $keyOf($block[$idField], $machine['id']);
                    $values[$key] = (float) ($readings[$key][$day] ?? 0);
                    $byBlock[(string) $block[$idField]] += $values[$key];
                }
            }
            $days[] = ['date' => Carbon::create($year, $month, $day), 'values' => $values, 'by_block' => array_map(fn (float $v): float => round($v, 2), $byBlock), 'total' => round(array_sum($byBlock), 2)];
        }

        $sumOf = fn (string $field, string $key): float => round(array_sum(array_map(fn (array $day): float => $day[$field][$key], $days)), 2);
        $values = [];
        foreach ($days[0]['values'] ?? [] as $key => $unused) {
            $values[$key] = $sumOf('values', (string) $key);
        }
        $byBlock = [];
        foreach ($days[0]['by_block'] ?? [] as $key => $unused) {
            $byBlock[$key] = $sumOf('by_block', (string) $key);
        }

        return [
            'blocks' => $blocks,
            'days' => $days,
            'totals' => ['values' => $values, 'by_block' => $byBlock, 'total' => round(array_sum(array_column($days, 'total')), 2)],
            'key_of' => $keyOf,
            'id_field' => $idField,
        ];
    }

    /**
     * GPHR / NPHR (kcal/kWh), efisiensi thermal (%) and SFC (L/kWh).
     *
     * @return array{total_liter: float, kalori: float, gphr: float, nphr: float, efisiensi: float, sfc: float}
     */
    private function rates(float $gross, float $nett, float $liters, float $kalori): array
    {
        $gphr = $gross > 0 ? round($kalori / $gross, 2) : 0.0;

        return [
            'total_liter' => round($liters, 2),
            'kalori' => round($kalori, 2),
            'gphr' => $gphr,
            'nphr' => $nett > 0 ? round($kalori / $nett, 2) : 0.0,
            'efisiensi' => $gphr > 0 ? round(KinerjaTermalSheet::KCAL_PER_KWH / $gphr * 100, 2) : 0.0,
            'sfc' => $gross > 0 ? round($liters / $gross, 4) : 0.0,
        ];
    }

    /**
     * @return Collection<int, Machine>
     */
    private function machines(Unit $unit): Collection
    {
        return Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get()->values();
    }

    /**
     * Kinerja Unit Mesin values (daya mampu, kode kondisi …) per mesin.
     *
     * @return array<int, array<string, mixed>>
     */
    private function kinerjaByMachine(Unit $unit, int $month, int $year): array
    {
        return collect($this->kinerja->build($unit, $month, $year)['rows'])
            ->mapWithKeys(fn (array $row): array => [$row['machine']['id'] => $row['values']])->all();
    }

    /**
     * The month's Jam Pembangkit totals per mesin and jenis.
     *
     * @return array<int, array<string, float>>
     */
    private function hoursByMachine(Unit $unit, int $month, int $year): array
    {
        $machines = $this->jam->machines($unit);
        $hours = [];
        foreach (JamMesinJenis::cases() as $jenis) {
            $totals = $this->jam->summarize($this->jam->readings($unit, $jenis, $month, $year, $machines), $machines)['totals_by_machine'];
            foreach ($totals as $machineId => $total) {
                $hours[(int) $machineId][$jenis->value] = (float) $total;
            }
        }

        return $hours;
    }

    /**
     * Stand kWh Harian totals per mesin (produksi / ps / nett).
     *
     * @return array<int, array{produksi: float, ps: float, nett: float}>
     */
    private function energyByMachine(Unit $unit, int $month, int $year): array
    {
        return collect($this->kwh->harian($unit, $month, $year))
            ->mapWithKeys(fn (array $sheet): array => [$sheet['machine']['id'] => array_map('floatval', $sheet['totals'])])->all();
    }

    /**
     * Start Stop Mesin: the runs with a start per mesin.
     *
     * @return array<int, int>
     */
    private function startsByMachine(Unit $unit, int $month, int $year): array
    {
        $starts = [];
        foreach ($this->startStop->rows(UlReportScope::unitIdsFor($unit->id), $month, $year) as $row) {
            if ($row['engine_id'] !== null && $row['start_time'] !== '') {
                $starts[(int) $row['engine_id']] = ($starts[(int) $row['engine_id']] ?? 0) + 1;
            }
        }

        return $starts;
    }

    /**
     * Jumlah Kali Gangguan per mesin.
     *
     * @return array<int, float>
     */
    private function kaliGangguanByMachine(Unit $unit, int $month, int $year): array
    {
        $machines = $this->mesin->machines($unit);
        $refs = array_map(fn (array $machine): array => ['id' => $machine['id']], $machines);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        return array_map('floatval', $this->mesin->summarize(MesinHarianJenis::KaliGangguan, $this->mesin->kaliGangguan($unit, $month, $year, $refs), $refs, $daysInMonth)['by_machine']);
    }

    /**
     * Pemakaian Bahan Bakar liters per jenis BBM code and mesin.
     *
     * @return array<string, array<int, float>>
     */
    private function bbmLitersByMachine(Unit $unit, int $month, int $year): array
    {
        $columns = $this->bbm->columns($unit);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $record = UlReportScope::first(OperasiPemakaianBbm::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year));
        $readings = $this->bbm->sanitize($record?->raw_readings ?? [], $columns, $daysInMonth);

        $liters = [];
        foreach ($columns as $fuel) {
            foreach ($fuel['machines'] as $machine) {
                $liters[$fuel['code']][$machine['id']] = round(array_sum($readings[$this->bbm->key($fuel['code'], $machine['id'])] ?? []), 2);
            }
        }

        return $liters;
    }

    /**
     * The month's nilai kalor per jenis BBM (upper-case code), weighted by
     * the liters received, from Rekap Penerimaan BBM.
     *
     * @return array<string, float>
     */
    private function kalorByFuel(Unit $unit, int $month, int $year): array
    {
        $sum = [];
        $liters = [];
        foreach ($this->penerimaanRows($unit, $month, $year) as $row) {
            $kalor = PersediaanSheet::liters((string) $row['nilai_kalor']);
            $fuel = strtoupper(trim((string) $row['jenis_bbm']));
            if ($kalor <= 0 || $fuel === '') {
                continue;
            }
            $liter = max(PersediaanSheet::liters((string) $row['volume_liter']), 1.0);
            $sum[$fuel] = ($sum[$fuel] ?? 0) + $kalor * $liter;
            $liters[$fuel] = ($liters[$fuel] ?? 0) + $liter;
        }

        $kalor = [];
        foreach ($sum as $fuel => $total) {
            $kalor[$fuel] = round($total / $liters[$fuel], 2);
        }

        return $kalor;
    }

    /**
     * Rekap Penerimaan BBM rows of the month (Fuel Facility + corrections).
     *
     * @return list<array<string, mixed>>
     */
    private function penerimaanRows(Unit $unit, int $month, int $year): array
    {
        $record = $this->penerimaan->record(UlReportScope::induk($unit), $month, $year);

        return $this->penerimaan->rows($this->penerimaan->sourceRows(UlReportScope::unitIdsFor($unit->id), $month, $year), $record?->overrides ?? []);
    }

    /**
     * @param  array<string, mixed>  $kinerja
     */
    private function dayaMampuGross(Machine $machine, array $kinerja): float
    {
        return $machine->daya_mampu_gross_kw !== null ? (float) $machine->daya_mampu_gross_kw : (float) ($kinerja['daya_mampu'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $kinerja
     */
    private function dayaMampuNetto(Machine $machine, array $kinerja): float
    {
        return $machine->daya_mampu_netto_kw !== null ? (float) $machine->daya_mampu_netto_kw : $this->dayaMampuGross($machine, $kinerja);
    }

    /**
     * The status of the month: Kinerja Unit Mesin's kode kondisi, else the
     * master's status, else from the hours (MOH / PO / NO).
     *
     * @param  array<string, mixed>  $kinerja
     * @param  array<string, float>  $hours
     */
    private function status(Machine $machine, array $kinerja, array $hours): string
    {
        $kode = trim((string) ($kinerja['kode_kondisi'] ?? ''));
        if ($kode !== '') {
            return strtoupper($kode);
        }
        if (filled($machine->status_pembangkit)) {
            return strtoupper((string) $machine->status_pembangkit);
        }

        return match (true) {
            ($hours['mo'] ?? 0) > 0 => 'MOH',
            ($hours['pemeliharaan'] ?? 0) > 0 => 'PO',
            ($hours['operasi'] ?? 0) > 0 || ($hours['standby'] ?? 0) > 0 => 'NO',
            default => '-',
        };
    }

    /**
     * Runs of consecutive days with hours: [from, to, hours by day].
     *
     * @param  array<int, float>  $byDay
     * @return list<array{from: int, to: int, hours: array<int, float>}>
     */
    private function runs(array $byDay, int $daysInMonth): array
    {
        $runs = [];
        $current = null;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $hours = (float) ($byDay[$day] ?? 0);
            if ($hours > 0) {
                $current ??= ['from' => $day, 'to' => $day, 'hours' => []];
                $current['to'] = $day;
                $current['hours'][$day] = $hours;

                continue;
            }
            if ($current !== null) {
                $runs[] = $current;
                $current = null;
            }
        }
        if ($current !== null) {
            $runs[] = $current;
        }

        return $runs;
    }

    /**
     * @param  array{from: int, to: int, hours: array<int, float>}  $run
     * @return array<string, mixed>
     */
    private function outageEvent(string $status, array $run, float $mw, int $month, int $year): array
    {
        $hours = round(array_sum($run['hours']), 2);
        $from = Carbon::create($year, $month, $run['from']);
        $to = Carbon::create($year, $month, $run['to']);
        $lepasJam = null;
        $masukJam = null;
        if ($run['to'] > $run['from']) {
            $lepasJam = $from->copy()->addMinutes((int) round((24 - $run['hours'][$run['from']]) * 60));
            $masukJam = $to->copy()->addMinutes((int) round($run['hours'][$run['to']] * 60));
        }

        return [
            'status' => $status,
            'from_day' => $run['from'],
            'lepas' => $lepasJam ?? $from,
            'lepas_jam' => $lepasJam?->format('H:i'),
            'masuk' => $masukJam ?? $to,
            'masuk_jam' => $masukJam?->format('H:i'),
            'po' => $status === 'PO' ? $hours : 0.0,
            'moh' => $status === 'MOH' ? $hours : 0.0,
            'mw' => $mw,
            'produksi_hilang' => round($mw * $hours, 3),
            'jenis' => $status === 'PO' ? 'Pemeliharaan Periodik (PO)' : 'Maintenance Outage (MO)',
        ];
    }

    private function at(?CarbonInterface $date, ?string $time): ?Carbon
    {
        if ($date === null || ! is_string($time) || preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) !== 1) {
            return null;
        }

        return Carbon::parse($date->toDateString())->setTime((int) $m[1], (int) $m[2]);
    }

    /**
     * MEKANIK / ELEKTRIK / INSTRUMEN from the peralatan and uraian of a gangguan.
     */
    private function kategoriPeralatan(string $text): string
    {
        return match (true) {
            trim($text) === '' => '',
            preg_match('/(sensor|indikator|indicator|instrumen|gauge|transmit|thermocouple|termokopel|switch)/', $text) === 1 => 'INSTRUMEN',
            preg_match('/(listrik|elektr|electr|vdc|volt|kabel|aktuator|actuator|relay|breaker|generator|avr|bater|battery|governor|panel|trip)/', $text) === 1 => 'ELEKTRIK',
            default => 'MEKANIK',
        };
    }
}
