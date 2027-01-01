<?php

namespace Tests\Feature\Operasi;

use App\Enums\FuelType;
use App\Enums\RoleName;
use App\Models\DailyEngineReport;
use App\Models\Machine;
use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiDataTeknis;
use App\Models\OperasiInstruksiKerja;
use App\Models\OperasiPembuatanIk;
use App\Models\OperasiPerformanceTestMesin;
use App\Models\OperasiReportDocument;
use App\Models\Unit;
use App\Services\Operasi\OperasiReportTables;
use App\Services\Operasi\Reports\MonthlyEngineReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ResumeStatistikDataTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    public function test_resume_returns_zero_when_unit_has_no_saved_data(): void
    {
        $unit = Unit::factory()->create();

        $tables = app(OperasiReportTables::class)->build($unit, 11, 2026);
        $rows = collect($tables['resume']['rows'])->keyBy('deskripsi');

        foreach ([
            'Jadwal First Line Maintenance (Rutin)',
            'Jadwal First Line Maintenance (Non Rutin)',
            'Jadwal 5S5R',
            'Jadwal Meeting Shift Operator',
            'Jadwal Inventarisasi Tools & Material Operasi',
            'Jadwal Instruksi Kerja (IK)',
            'Jadwal Pembuatan Data Teknis',
            'Jadwal Pemeriksaan Instalasi Blackstart',
            'Jadwal Pelaksanaan Performance Test Mesin Pembangkit',
            'Input Data Aplikasi Pembangkit',
        ] as $deskripsi) {
            $this->assertSame(0, $rows[$deskripsi]['target'], $deskripsi);
            $this->assertSame(0, $rows[$deskripsi]['realisasi'], $deskripsi);
        }

        $this->assertCount(11, $rows);
        $this->assertSame(['target' => 0.0, 'realisasi' => 0.0, 'analisa' => '-'], $tables['resume']['summary']);
        $this->assertSame('Belum ada kegiatan operasi yang dijadwalkan bulan ini.', $tables['resume']['kesimpulan']);
    }

    public function test_resume_counts_the_5s5r_jadwal_only_once_it_is_saved(): void
    {
        $unit = Unit::factory()->create();
        $row = fn (): array => collect(app(OperasiReportTables::class)->build($unit, 11, 2026)['resume']['rows'])->keyBy('deskripsi')['Jadwal 5S5R'];

        // The default rows (one per regu, target 4) printed before saving do not count.
        $this->assertSame([0, 0], [$row()['target'], $row()['realisasi']]);

        Operasi5s5rJadwal::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 11, 'pelaksana' => 'Regu A', 'shift' => 'A', 'rencana' => [3, 10], 'realisasi' => [3], 'target' => 4, 'sort_order' => 1]);
        Operasi5s5rJadwal::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 11, 'pelaksana' => 'Regu B', 'shift' => 'B', 'rencana' => [4, 11], 'realisasi' => [], 'target' => 0, 'sort_order' => 2]);

        // Saved: target 4 (Regu A) + 2 planned days (Regu B, no target), realisasi 1.
        $this->assertSame([6, 1], [$row()['target'], $row()['realisasi']]);
    }

    public function test_resume_pulls_genuine_engine_days_ik_data_teknis_and_performance_test_realisasi(): void
    {
        $unit = Unit::factory()->create();
        $engine = Machine::factory()->forUnit($unit)->create([
            'fuel_type' => FuelType::HsdOnly,
            'is_active' => true,
        ]);

        // Baseline previous-month stand + only 2 of 31 days in January 2026 have real daily engine inputs.
        DailyEngineReport::factory()->forEngineOnDate($engine, '2025-12-31')->create([
            'kwh_produksi_stand_akhir' => 1000,
            'kwh_pakai_sendiri_stand_akhir' => 100,
        ]);
        DailyEngineReport::factory()->forEngineOnDate($engine, '2026-01-01')->create([
            'kwh_produksi_stand_akhir' => 1120,
            'kwh_pakai_sendiri_stand_akhir' => 105,
        ]);
        DailyEngineReport::factory()->forEngineOnDate($engine, '2026-01-02')->create([
            'kwh_produksi_stand_akhir' => 1250,
            'kwh_pakai_sendiri_stand_akhir' => 110,
        ]);

        // IK: 3 planned in Jan, 2 genuinely uploaded in Jan (1 dated Jan, 1 undated created in Jan) + 1 in Feb (ignored).
        for ($i = 1; $i <= 3; $i++) {
            OperasiPembuatanIk::query()->create([
                'unit_id' => $unit->id,
                'year' => 2026,
                'no_urut' => $i,
                'nama' => "IK #{$i}",
                'months' => ['1' => '1'],
            ]);
        }
        OperasiInstruksiKerja::factory()->create(['unit_id' => $unit->id, 'tanggal' => '2026-01-10']);
        OperasiInstruksiKerja::factory()->create(['unit_id' => $unit->id, 'tanggal' => null, 'created_at' => Carbon::create(2026, 1, 15, 9, 0, 0)]);
        OperasiInstruksiKerja::factory()->create(['unit_id' => $unit->id, 'tanggal' => '2026-02-01']);

        // Data Teknis: 3 planned in Jan, only 1 marked realized in Jan.
        for ($i = 1; $i <= 3; $i++) {
            OperasiDataTeknis::query()->create([
                'unit_id' => $unit->id,
                'year' => 2026,
                'no_urut' => $i,
                'nama' => "Data Teknis #{$i}",
                'months' => ['1' => '1'],
                'realisasi' => $i === 1 ? ['1' => '1'] : [],
            ]);
        }

        // Performance Test: 4 machines scheduled in Jan, only 1 marked realized in Jan.
        for ($i = 1; $i <= 4; $i++) {
            OperasiPerformanceTestMesin::query()->create([
                'unit_id' => $unit->id,
                'year' => 2026,
                'no_urut' => $i,
                'nama_mesin' => "MESIN TEST #{$i}",
                'beban_50' => ['1-2'],
                'beban_75' => [],
                'beban_100' => [],
                'realisasi' => $i === 2 ? ['1-2'] : [],
            ]);
        }

        $monthly = app(MonthlyEngineReport::class)->build($unit, 1, 2026, null);
        $engineDaysFilled = collect($monthly['rows'])->filter(fn (array $row): bool => (bool) ($row['is_complete'] ?? false))->count();

        $this->assertSame(2, $engineDaysFilled);

        $tables = app(OperasiReportTables::class)->build($unit, 1, 2026);
        $rows = collect($tables['resume']['rows'])->keyBy('deskripsi');

        // (67 + 33 + 25) / 3: Input Data Aplikasi counts its own sheet, not the days of the engine report (user, 2027-01-02).
        $this->assertSame([0, 0], [$rows['Input Data Aplikasi Pembangkit']['target'], $rows['Input Data Aplikasi Pembangkit']['realisasi']]);
        $this->assertSame('42%', $tables['resume']['summary']['analisa']);
        $this->assertSame([3, 2, '67%'], [
            $rows['Jadwal Instruksi Kerja (IK)']['target'],
            $rows['Jadwal Instruksi Kerja (IK)']['realisasi'],
            $rows['Jadwal Instruksi Kerja (IK)']['analisa'],
        ]);
        $this->assertSame([3, 1, '33%'], [
            $rows['Jadwal Pembuatan Data Teknis']['target'],
            $rows['Jadwal Pembuatan Data Teknis']['realisasi'],
            $rows['Jadwal Pembuatan Data Teknis']['analisa'],
        ]);
        $this->assertSame([4, 1, '25%'], [
            $rows['Jadwal Pelaksanaan Performance Test Mesin Pembangkit']['target'],
            $rows['Jadwal Pelaksanaan Performance Test Mesin Pembangkit']['realisasi'],
            $rows['Jadwal Pelaksanaan Performance Test Mesin Pembangkit']['analisa'],
        ]);
        $this->assertStringContainsString('MESIN TEST #1', $tables['tables']['performance_test']['body']);
    }

    public function test_a_machine_tested_at_every_load_in_a_month_is_one_performance_test_target(): void
    {
        $unit = Unit::factory()->create();
        OperasiPerformanceTestMesin::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'no_urut' => 1, 'nama_mesin' => 'MESIN A',
            'beban_50' => ['1'], 'beban_75' => ['1'], 'beban_100' => ['1'], 'realisasi' => ['1'],
        ]);
        OperasiPerformanceTestMesin::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'no_urut' => 2, 'nama_mesin' => 'MESIN B',
            'beban_50' => ['1'], 'beban_75' => ['1'], 'beban_100' => ['1'], 'realisasi' => [],
        ]);

        $row = collect(app(OperasiReportTables::class)->build($unit, 1, 2026)['resume']['rows'])
            ->keyBy('deskripsi')['Jadwal Pelaksanaan Performance Test Mesin Pembangkit'];

        $this->assertSame([2, 1, '50%'], [$row['target'], $row['realisasi'], $row['analisa']]);
    }

    /**
     * The page ticks REAL together with the loads of a month that has begun
     * (user, 2026-12-31); the resume counts that row, not the plan.
     */
    public function test_the_saved_real_row_of_a_performance_test_is_counted_in_the_resume(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $december = ['beban_50' => ['12'], 'beban_75' => ['12'], 'beban_100' => ['12']];
        $save = function (array $realisasi) use ($unit, $user, $december): array {
            $this->actingAs($user)->post(route('operasi.jadwal.performance-test.store'), [
                'unit_id' => $unit->id,
                'year' => 2026,
                'rows' => [
                    ['nama_mesin' => 'CUMMINS #7', 'beban_50' => [], 'beban_75' => [], 'beban_100' => [], 'realisasi' => []],
                    ['nama_mesin' => 'CUMMINS #8', ...$december, 'realisasi' => $realisasi],
                ],
            ])->assertRedirect();

            $row = collect(app(OperasiReportTables::class)->build($unit, 12, 2026)['resume']['rows'])
                ->keyBy('deskripsi')['Jadwal Pelaksanaan Performance Test Mesin Pembangkit'];

            return [$row['target'], $row['realisasi'], $row['analisa']];
        };

        $this->assertSame([1, 0, '0%'], $save([]));
        $this->assertSame([1, 1, '100%'], $save(['12']));
    }

    public function test_controllers_persist_data_teknis_and_performance_test_realisasi_without_mirroring(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)->post(route('operasi.jadwal.pembuatan-data-teknis.store'), [
            'unit_id' => $unit->id,
            'year' => 2026,
            'rows' => [
                ['nama' => 'Spec Mesin 1', 'pic' => 'Andi', 'months' => ['11' => '1'], 'realisasi' => []],
                ['nama' => 'Spec Mesin 2', 'pic' => 'Budi', 'months' => ['11' => '1'], 'realisasi' => ['11' => '1']],
            ],
        ])->assertRedirect();

        $this->actingAs($user)->post(route('operasi.jadwal.performance-test.store'), [
            'unit_id' => $unit->id,
            'year' => 2026,
            'rows' => [
                ['nama_mesin' => 'MESIN #01', 'beban_50' => ['11-1'], 'beban_75' => [], 'beban_100' => [], 'realisasi' => ['11-1']],
                ['nama_mesin' => 'MESIN #02', 'beban_50' => ['11-2'], 'beban_75' => [], 'beban_100' => [], 'realisasi' => []],
            ],
        ])->assertRedirect();

        $this->assertCount(2, OperasiDataTeknis::query()->where('unit_id', $unit->id)->get());
        $this->assertSame([], OperasiDataTeknis::query()->where('nama', 'Spec Mesin 1')->firstOrFail()->realisasi);
        $this->assertSame(['11' => '1'], OperasiDataTeknis::query()->where('nama', 'Spec Mesin 2')->firstOrFail()->realisasi);

        // Month keys since 2026-12-05: the legacy "11-1" is saved as month 11.
        $this->assertSame(['11'], OperasiPerformanceTestMesin::query()->where('nama_mesin', 'MESIN #01')->firstOrFail()->realisasi);
        $this->assertSame([], OperasiPerformanceTestMesin::query()->where('nama_mesin', 'MESIN #02')->firstOrFail()->realisasi);
    }

    public function test_stale_cached_document_rebuilds_when_opened_after_body_version_bump(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        OperasiDataTeknis::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'no_urut' => 1,
            'nama' => 'Data Teknis Boiler',
            'months' => ['11' => '1'],
            'realisasi' => [],
        ]);

        OperasiReportDocument::query()->create([
            'unit_id' => $unit->id,
            'report_code' => 'laporan-operasi-bulanan',
            'year' => 2026,
            'month' => 11,
            'document_number' => 'LAP-OPS/TEST/11-2026',
            'format' => 'html',
            'content_version' => 8,
            'content_html' => '<div id="stale-cache">STALE</div>',
            'created_by' => $user->id,
        ]);

        $url = route('operasi.laporan.document.edit', [
            'report' => 'laporan-operasi-bulanan',
            'unit_id' => $unit->id,
            'month' => 11,
            'year' => 2026,
        ]);

        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', false)
                ->loadDeferredProps('document', fn ($reload) => $reload
                    ->where('content', fn (string $html): bool => ! str_contains($html, 'STALE') && str_contains($html, 'RESUME STATISTIK OPERASI'))
                )
            );
    }
}
