<?php

namespace App\Services\Operasi;

use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\Chart3d;
use App\Services\Reports\ModuleResume;
use App\Services\Reports\PdfViewRecorder;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\Indonesian;
use Closure;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The chapters of the Laporan Operasi. Since 2026-12-22 (user) only the
 * Executive Summary and the unit's data sheets of {@see LaporanPembangkitPages}
 * (Data Pembangkit … Rekap Pemakaian Pelumas); the menus' own pages that
 * were chapters before are left out for now (git history). Each chapter is the PDF page
 * of its Pengusahaan menu itself — the controller's pdf action is run with a
 * {@see PdfViewRecorder} so the report prints exactly what the menu prints —
 * embedded as a scoped fragment in its own orientation; the PDF merges the
 * portrait and landscape pages.
 *
 * Chapters per jenis BBM (Rincian BBM, BBM, BA fisik BBM) follow the unit's
 * jenis BBM in the master ({@see UnitFuelTypes}); nothing is fixed to HSD/MFO.
 * A chapter without a menu yet prints a placeholder page.
 */
class OperasiPengusahaanBook
{
    /**
     * The Executive Summary of the report being built (its two pages share it).
     *
     * @var array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array<string, mixed>>}|null
     */
    private ?array $executive = null;

    public function __construct(
        private readonly ScopedHtmlFragment $fragments,
        private readonly LaporanPembangkitPages $pages,
        private readonly ModuleResume $resume,
        private readonly Chart3d $charts,
    ) {}

    /**
     * @return list<array{no: int, key: string, title: string, parts: list<array{id: string, orientation: string, scope: string, body: string, css: string}>}>
     */
    public function chapters(Unit $unit, int $month, int $year, User $user): array
    {
        $this->executive = null;
        $periodLabel = strtoupper(Indonesian::monthName($month)).' '.$year;
        // A data page of LaporanPembangkitPages in its view under operasi.laporan.pembangkit (landscape).
        $page = fn (string $view, Closure $data): Closure => fn (): array => [
            'html' => View::make("operasi.laporan.pembangkit.{$view}", [...$data(), 'unit' => $unit, 'period_label' => $periodLabel])->render(),
            'orientation' => 'landscape',
        ];

        $specs = [
            // User 2026-12-22: the report opens with an Executive Summary in charts (landscape).
            ['executive-summary', 'EXECUTIVE SUMMARY', [
                fn (): array => $this->executivePage($unit, $month, $year, 1),
                fn (): array => $this->executivePage($unit, $month, $year, 2),
            ]],
            // User 2026-12-22: then only the sheets the unit gave, in its order (the other chapters are left out for now).
            ['data-pembangkit', 'DATA - DATA PEMBANGKIT TENAGA LISTRIK', [$page('data-pembangkit', fn (): array => $this->pages->dataPembangkit($unit, $month, $year))]],
            ['nerc-gads', 'DATA - DATA OPERASI (NERC - GADS)', [$page('nerc-gads', fn (): array => $this->pages->nercGads($unit, $month, $year))]],
            ['heat-rate', 'HEAT RATE, EFISIENSI THERMAL DAN SFC', [$page('heat-rate', fn (): array => $this->pages->heatRate($unit, $month, $year))]],
            ['pemeliharaan', 'DATA PEMELIHARAAN PEMBANGKIT', [$page('pemeliharaan', fn (): array => $this->pages->pemeliharaan($unit, $month, $year))]],
            ['gangguan', 'DATA GANGGUAN PEMBANGKIT', [$page('gangguan', fn (): array => $this->pages->gangguan($unit, $month, $year))]],
            ['penerimaan-bbm', 'REKAP PENERIMAAN BAHAN BAKAR MINYAK', [$page('penerimaan-bbm', fn (): array => $this->pages->penerimaanBbm($unit, $month, $year))]],
            ['pemakaian-bbm', 'REKAP PEMAKAIAN BAHAN BAKAR MINYAK', [$page('pemakaian-harian', fn (): array => [
                ...$this->pages->pemakaianBbm($unit, $month, $year),
                'title' => 'REKAP PEMAKAIAN BAHAN BAKAR MINYAK',
                'source' => 'Pemakaian Bahan Bakar',
                'unit_label' => 'Liter',
            ])]],
            ['pemakaian-pelumas', 'REKAP PEMAKAIAN PELUMAS', [$page('pemakaian-harian', fn (): array => [
                ...$this->pages->pemakaianPelumas($unit, $month, $year),
                'title' => 'REKAP PEMAKAIAN PELUMAS',
                'source' => 'Pemakaian Pelumas (tambah + ganti)',
            ])]],
        ];

        $chapters = [];
        foreach ($specs as $index => [$key, $title, $sources]) {
            $parts = [];
            foreach ($sources as $part => $source) {
                $page = $this->page($source);
                if ($page !== null) {
                    $parts[] = $this->part("{$key}-{$part}", $page);
                }
            }

            if ($parts === []) {
                $parts[] = $this->part("{$key}-0", [
                    'html' => View::make('operasi.laporan.pengusahaan-placeholder', ['unit' => $unit, 'title' => $title, 'period_label' => Indonesian::monthName($month).' '.$year])->render(),
                    'orientation' => 'portrait',
                ]);
            }

            $chapters[] = ['no' => $index + 1, 'key' => $key, 'title' => $title, 'parts' => $parts];
        }

        return $chapters;
    }

    /**
     * The HTML and orientation a source prints: a menu's pdf action (recorded)
     * or a page built here. Null when it prints nothing or the user may not
     * see it.
     *
     * @param  Closure(): mixed  $source
     * @return array{html: string, orientation: string}|null
     */
    private function page(Closure $source): ?array
    {
        try {
            $direct = null;
            $recorded = PdfViewRecorder::record(function () use ($source, &$direct): void {
                $result = $source();
                if (is_array($result)) {
                    $direct = $result;
                }
            });
        } catch (HttpExceptionInterface) {
            return null;
        }

        if ($direct !== null) {
            return $direct;
        }

        return $recorded === null ? null : [
            'html' => View::make($recorded['view'], $recorded['data'])->render(),
            'orientation' => $recorded['orientation'],
        ];
    }

    /**
     * @param  array{html: string, orientation: string}  $page
     * @return array{id: string, orientation: string, scope: string, body: string, css: string}
     */
    private function part(string $id, array $page): array
    {
        $scope = 'op-p-'.$id;
        $fragment = $this->fragments->extract($page['html'], $scope);

        return ['id' => "bab-{$id}", 'orientation' => $page['orientation'], 'scope' => $scope, 'body' => $fragment['body'], 'css' => $fragment['css']];
    }

    /**
     * Executive Summary (user, 2026-12-22): the month at a glance in charts on
     * landscape pages — the KPI tiles and bar / circle charts of production,
     * jam mesin, kWh per mesin, energy composition and the BBM balance, each
     * with its key figures written out, then the "Ringkasan Arah Data" lines.
     * Every figure comes from {@see ModuleResume::operasiSummary()} (the
     * Operasi dashboard), the charts from {@see Chart3d}. Two pages: the
     * KPIs with production and jam mesin, then the machines, energy, BBM and
     * the notes.
     *
     * @return array{html: string, orientation: string}
     */
    private function executivePage(Unit $unit, int $month, int $year, int $page): array
    {
        $this->executive ??= $this->executiveSummary($unit, $month, $year);

        return [
            'html' => View::make('operasi.laporan.executive-summary', [
                ...$this->executive,
                'unit' => $unit,
                'period_label' => strtoupper(Indonesian::monthName($month)).' '.$year,
                'page' => $page,
            ])->render(),
            'orientation' => 'landscape',
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array{title: string, kind: string, image: string, facts: list<string>}>, insights: list<array<string, mixed>>}
     */
    private function executiveSummary(Unit $unit, int $month, int $year): array
    {
        $summary = $this->resume->operasiSummary($unit, $month, $year);
        $d = $summary['data'];
        $fmt = fn (float $value, string $format = 'decimal'): string => $this->resume->formatValue($value, $format);

        $daily = $d['daily'];
        [$nett, $ps, $beban] = array_map(fn (array $serie): array => array_map('floatval', $serie['values']), $daily['series']);
        $nettTotal = array_sum($nett);
        $psTotal = array_sum($ps);
        $produksi = $nettTotal + $psTotal;
        $bestDay = $nettTotal > 0 ? array_keys($nett, max($nett))[0] : null;

        $jam = array_values(array_filter($d['jam_mesin'], fn (array $row): bool => (float) $row['value'] > 0));
        $jamTotal = array_sum(array_column($jam, 'value'));
        $operasi = (float) (collect($d['jam_mesin'])->firstWhere('label', 'Operasi')['value'] ?? 0);

        $machines = array_values(array_filter($summary['machines'], fn (array $m): bool => $m['name'] !== ''));
        $topMachine = collect($machines)->sortByDesc('kwh')->first(fn (array $m): bool => $m['kwh'] > 0);

        $fuels = array_values(array_filter($d['fuels'], fn (array $f): bool => $f['awal'] + $f['penerimaan'] + $f['pemakaian'] + $f['sisa'] > 0));
        $kl = fn (float $liter): float => round($liter / 1000, 2);

        $charts = [
            [
                'title' => 'Produksi Energi Harian',
                'kind' => 'Grafik batang',
                'image' => $this->charts->columns('', $daily['labels'], [
                    'kWh Netto (MWh)' => $nett,
                    'Pemakaian Sendiri (MWh)' => $ps,
                    'Beban Tertinggi (MW)' => $beban,
                ], lineLast: true),
                'facts' => $nettTotal > 0 ? [
                    'kWh netto '.$fmt($nettTotal).' MWh dari produksi '.$fmt($produksi).' MWh.',
                    'Tertinggi tanggal '.$daily['labels'][$bestDay].' ('.$fmt($nett[$bestDay]).' MWh); beban puncak '.$fmt(max($beban)).' MW.',
                ] : ['Belum ada stand kWh pada periode ini.'],
            ],
            [
                'title' => 'Komposisi Jam Mesin',
                'kind' => 'Grafik lingkaran',
                'image' => $this->charts->pie('', array_column($jam, 'label'), array_column($jam, 'value')),
                'facts' => $jamTotal > 0 ? [
                    'Total '.$fmt($jamTotal).' jam mesin; operasi '.$fmt($operasi).' jam ('.$fmt($operasi / $jamTotal * 100).'%).',
                    'Rincian: '.implode(' · ', array_map(fn (array $row): string => $row['label'].' '.$fmt((float) $row['value']).' jam', $jam)).'.',
                ] : ['Belum ada jam mesin pada periode ini.'],
            ],
            [
                'title' => 'Produksi kWh per Mesin',
                'kind' => 'Grafik batang',
                'image' => $this->charts->columns('', array_column($machines, 'name'), [
                    'Produksi (MWh)' => array_map(fn (array $m): float => round($m['kwh'] / 1000, 2), $machines),
                    'Jam Operasi (jam)' => array_map(fn (array $m): float => (float) $m['jam_operasi'], $machines),
                    // Chart3d draws the line on a right axis only when it has points.
                ], lineLast: $machines !== []),
                'facts' => $topMachine !== null ? [
                    count(array_filter($machines, fn (array $m): bool => $m['operating'])).' dari '.count($machines).' mesin beroperasi.',
                    'Produksi terbesar '.$topMachine['name'].': '.$fmt($topMachine['kwh'] / 1000).' MWh dalam '.$fmt($topMachine['jam_operasi']).' jam operasi.',
                ] : ['Belum ada produksi mesin pada periode ini.'],
            ],
            [
                'title' => 'Komposisi Energi Dibangkitkan',
                'kind' => 'Grafik lingkaran',
                'image' => $this->charts->donut('', ['kWh Netto', 'Pemakaian Sendiri'], [round($nettTotal, 2), round($psTotal, 2)]),
                'facts' => $produksi > 0 ? [
                    'kWh netto '.$fmt($nettTotal / $produksi * 100).'% dan pemakaian sendiri '.$fmt($psTotal / $produksi * 100).'% dari energi dibangkitkan.',
                ] : ['Belum ada energi dibangkitkan pada periode ini.'],
            ],
            [
                'title' => 'Neraca BBM per Jenis (kL)',
                'kind' => 'Grafik batang',
                'image' => $this->charts->columns('', array_column($fuels, 'code'), [
                    'Persediaan Awal' => array_map(fn (array $f): float => $kl($f['awal']), $fuels),
                    'Penerimaan' => array_map(fn (array $f): float => $kl($f['penerimaan']), $fuels),
                    'Pemakaian' => array_map(fn (array $f): float => $kl($f['pemakaian']), $fuels),
                    'Sisa' => array_map(fn (array $f): float => $kl($f['sisa']), $fuels),
                ]),
                'facts' => $fuels !== [] ? array_map(
                    fn (array $f): string => "{$f['code']}: awal {$fmt($kl($f['awal']))} kL, penerimaan {$fmt($kl($f['penerimaan']))} kL, pemakaian {$fmt($kl($f['pemakaian']))} kL, sisa {$fmt($kl($f['sisa']))} kL.",
                    $fuels,
                ) : ['Belum ada data persediaan BBM pada periode ini.'],
            ],
        ];

        return ['kpis' => $summary['kpis'], 'charts' => $charts, 'insights' => $summary['insights']];
    }
}
