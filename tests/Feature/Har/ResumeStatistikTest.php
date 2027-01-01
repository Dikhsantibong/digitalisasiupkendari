<?php

namespace Tests\Feature\Har;

use App\Http\Controllers\Har\LembarController;
use App\Models\HarJadwalHarian;
use App\Models\HarJadwalP0P5;
use App\Models\HarJadwalPembuatanIk;
use App\Models\HarJadwalPiketOnCall;
use App\Models\HarLembarRow;
use App\Models\HarLogbookMutasi;
use App\Models\HarTabelRow;
use App\Models\InputAplikasi;
use App\Models\Machine;
use App\Models\ReportPeriod;
use App\Models\Unit;
use App\Models\WorkOrder;
use App\Models\WoStatus;
use App\Services\Har\HarDocumentBuilder;
use App\Support\HarLembar\HarLembars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * The Resume Statistik of the Laporan Project Pemeliharaan (user, 2026-12-31):
 * the same shape as the Laporan K3 & Operasi, counted from real data only.
 */
class ResumeStatistikTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_month_without_input_has_no_figures(): void
    {
        $unit = Unit::factory()->create();
        Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);

        $data = app(HarDocumentBuilder::class)->build($unit, 8, 2026);
        $resume = $data['report']['resume_statistik'];

        // The jadwal pages show default rows (with a target) before the first save: they are no input.
        foreach ($this->rows($data) as $row) {
            $this->assertNull($row['target'], $row['deskripsi']);
            $this->assertSame([0, '-', 'Belum ada input'], [$row['realisasi'], $row['analisa'], $row['keterangan']], $row['deskripsi']);
        }
        $this->assertSame('-', $resume['average']);
        $this->assertSame(0, $resume['filled']);
        $this->assertStringContainsString('kinerja belum bisa dihitung', $resume['kesimpulan']);
    }

    public function test_every_line_is_counted_from_the_data_of_the_month(): void
    {
        $unit = Unit::factory()->create();
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mesin Resume #1', 'is_active' => true]);
        $period = ['unit_id' => $unit->id, 'year' => 2026, 'month' => 8];

        HarJadwalHarian::query()->create([...$period, 'grup' => 'harian', 'no_urut' => 1, 'kegiatan' => 'Kegiatan resume', 'target' => 20, 'rencana_count' => 20, 'jadwal' => [3, 4, 5, 6, 7], 'sort_order' => 0]);
        HarJadwalHarian::query()->create([...$period, 'grup' => 'mingguan', 'no_urut' => 2, 'kegiatan' => 'Input data aplikasi online', 'target' => 4, 'rencana_count' => 4, 'jadwal' => [], 'sort_order' => 1]);
        InputAplikasi::factory()->pemeliharaan()->create([...$period, 'nama' => 'MAXIMO', 'days' => [3, 10], 'target' => 4]);
        HarJadwalP0P5::query()->create([...$period, 'machine_id' => $machine->id, 'rencana' => ['3' => 'P1', '10' => 'P2'], 'realisasi' => ['3' => 'P1']]);
        HarJadwalPiketOnCall::query()->create([...$period, 'nama' => 'Petugas Piket Uji', 'kategori' => 'HARMES', 'target' => 10, 'piket' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]]);
        HarJadwalPembuatanIk::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'no_urut' => 1, 'instruksi_kerja' => 'IK resume', 'rencana_bulan' => [7, 8], 'realisasi_bulan' => [7], 'sort_order' => 0]);
        HarLembarRow::query()->create([...$period, 'month' => 0, 'lembar' => 'pemeriksaan-blackstart', 'subject' => '', 'sort_order' => 0, 'fields' => ['uraian' => 'Battery'], 'cells' => [
            'rencana' => ['m7w1' => '1', 'm8w1' => '1', 'm8w2' => '1'], 'realisasi' => ['m7w1' => '1', 'm8w1' => '1'],
        ]]);
        HarTabelRow::query()->create([...$period, 'tabel' => 'laporan-gangguan', 'sort_order' => 0, 'data' => ['status' => 'Close']]);
        HarTabelRow::query()->create([...$period, 'tabel' => 'laporan-gangguan', 'sort_order' => 1, 'data' => ['status' => 'Open']]);
        foreach (['2026-08-04', '2026-08-05', '2026-07-31'] as $tanggal) {
            HarLogbookMutasi::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => (int) substr($tanggal, 5, 2), 'tanggal' => $tanggal, 'absensi' => [], 'apd' => [], 'rutin' => [['uraian' => 'Cek oli', 'keterangan' => 'OK']], 'non_rutin' => [], 'kondisi_k3' => []]);
        }
        $reportPeriod = ReportPeriod::factory()->forUnit($unit)->create(['month' => 8, 'year' => 2026]);
        WorkOrder::factory()->forUnit($unit)->count(3)->create(['report_period_id' => $reportPeriod->id, 'wo_status_id' => WoStatus::factory()->create(['is_closed' => true])->id]);
        WorkOrder::factory()->forUnit($unit)->create(['report_period_id' => $reportPeriod->id, 'wo_status_id' => WoStatus::factory()->create(['is_closed' => false])->id]);

        $data = app(HarDocumentBuilder::class)->build($unit, 8, 2026);
        $rows = $this->rows($data)->keyBy('deskripsi');

        foreach ([
            'Jadwal Kegiatan Harian' => [20, 5, '25%'],
            // The days of the Laporan Input Data Aplikasi.
            'Jadwal Kegiatan Mingguan' => [4, 2, '50%'],
            'Pemeliharaan Rutin P0 - P5' => [2, 1, '50%'],
            'Jadwal Piket On Call' => [10, 10, '100%'],
            // This month only, although both sheets cover the year.
            'Jadwal Pembuatan IK Pemeliharaan' => [1, 0, '0%'],
            'Pemeriksaan Instalasi Blackstart' => [2, 1, '50%'],
            'Ratio Work Order (Closed / Total)' => [4, 3, '75%'],
            'Gangguan Selesai Ditangani' => [2, 1, '50%'],
            'Logbook Mutasi Harian' => [null, 2, '-'],
            'Input Data Aplikasi Online Pemeliharaan' => [4, 2, '50%'],
            // Not saved this month.
            'Jadwal Patrol Cek Pemeliharaan' => [null, 0, '-'],
            'Daily Meeting Pemeliharaan' => [null, 0, '-'],
        ] as $deskripsi => $expected) {
            $this->assertSame($expected, [$rows[$deskripsi]['target'], $rows[$deskripsi]['realisasi'], $rows[$deskripsi]['analisa']], $deskripsi);
        }

        // (25 + 50 + 50 + 100 + 0 + 50 + 75 + 50 + 50) / 9
        $this->assertSame('50%', $data['report']['resume_statistik']['average']);
        $this->assertStringContainsString('Perlu perhatian: ', $data['report']['resume_statistik']['kesimpulan']);
    }

    public function test_the_resume_prints_landscape_with_charts_before_the_pengesahan(): void
    {
        $unit = Unit::factory()->create();
        HarJadwalHarian::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'grup' => 'harian', 'no_urut' => 1, 'kegiatan' => 'Kegiatan resume', 'target' => 2, 'rencana_count' => 2, 'jadwal' => [3, 4], 'sort_order' => 0]);

        $builder = app(HarDocumentBuilder::class);
        $html = $builder->bodyHtml($builder->build($unit, 8, 2026));

        $positions = array_map(fn (string $id): int|false => strpos($html, 'id="'.$id.'"'), ['sec-1', 'sec-3', 'sec-2', 'sec-4', 'sec-5']);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        $this->assertLessThan(strpos($html, 'href="#sec-2"'), strpos($html, 'href="#sec-3"'), 'The Daftar Isi follows the print order.');

        $resume = substr($html, $positions[1], $positions[2] - $positions[1]);
        $this->assertStringContainsString('<div class="har-section har-landscape" id="sec-3">', $html);
        // Gauge, capaian, kegiatan and per tanggal; no Work Order and no P0 - P5 this month.
        $this->assertSame(4, substr_count($resume, 'src="data:image/png;base64,'));
        $this->assertSame(2, substr_count($resume, 'belum ada data pada periode ini'));
        $this->assertSame(1, substr_count($html, 'id="ttd-laporan"'));
        $this->assertStringContainsString('id="ttd-laporan"', $resume);
    }

    /** User, 2026-12-31: "harusnya kan ada background hijau di checklistnya biar lebih dominan". */
    public function test_ticks_in_the_report_are_green_as_on_the_input_page(): void
    {
        $unit = Unit::factory()->create();
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
        // 1 August 2026 is a Saturday.
        HarJadwalHarian::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'grup' => 'harian', 'no_urut' => 1, 'kegiatan' => 'Kegiatan hijau', 'target' => 2, 'rencana_count' => 2, 'jadwal' => [1, 3, 4], 'sort_order' => 0]);
        HarJadwalPembuatanIk::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'no_urut' => 1, 'instruksi_kerja' => 'IK hijau', 'rencana_bulan' => [7, 8], 'realisasi_bulan' => [7], 'sort_order' => 0]);

        $builder = app(HarDocumentBuilder::class);
        $html = $builder->bodyHtml($builder->build($unit, 8, 2026));
        $section = fn (string $from, string $to): string => substr($html, strpos($html, 'id="'.$from.'"'), strpos($html, 'id="'.$to.'"') - strpos($html, 'id="'.$from.'"'));

        $kegiatan = $section('sec-5', 'sec-6');
        $this->assertSame(2, substr_count($kegiatan, '<td class="cell-check">✓</td>'));
        $this->assertSame(1, substr_count($kegiatan, '<td class="cell-check-red">✓</td>'));
        $this->assertSame(3, substr_count($kegiatan, '✓'));

        $ik = $section('sec-10', 'part-');
        $this->assertSame(1, substr_count($ik, '<td class="cell-check">✓</td>'));
        $this->assertSame(1, substr_count($ik, '<td class="cell-plan"></td>'));

        HarLembarRow::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'lembar' => 'patrol-check-pemeliharaan', 'subject' => (string) $machine->id,
            'section' => 'fuel', 'sort_order' => 0, 'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d1' => 'N', 'd3' => 'T']],
        ]);
        [$view, $viewData] = app(LembarController::class)->pdfView(HarLembars::find('patrol-check-pemeliharaan'), $unit, 8, 2026, $machine);
        $patrol = view($view, $viewData)->render();
        $this->assertSame(1, substr_count($patrol, '<td class="cell ok">✓</td>'));
        $this->assertSame(1, substr_count($patrol, '<td class="cell not-ok">✓</td>'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(array $data): Collection
    {
        return collect($data['report']['resume_statistik']['groups'])->flatMap(fn (array $group): array => $group['rows']);
    }
}
