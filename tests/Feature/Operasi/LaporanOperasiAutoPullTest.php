<?php

namespace Tests\Feature\Operasi;

use App\Enums\KwhMeterKategori;
use App\Enums\MesinHarianJenis;
use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Models\DailyEngineReport;
use App\Models\FuelTank;
use App\Models\KwhMeter;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiMesinHarian;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperatorOpname;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\KwhSheet;
use App\Services\Operasi\MesinHarianSheet;
use App\Services\Operasi\OperasiPengusahaanBook;
use App\Services\Operasi\TugBbmDocument;
use App\Services\Operasi\TugPelumasDocument;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LaporanOperasiAutoPullTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $induk;

    private Unit $lain;

    private User $tl;

    private Machine $mirrlees1;

    private Machine $mirrlees2;

    private Machine $cummins6;

    private KwhMeter $prodMeter1;

    private KwhMeter $psMeter1;

    private LubricantType $lubeShared;

    private LubricantType $lubeSingle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'PLTD Poasia']);
        $this->induk = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $this->lain = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        $this->tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->induk);

        FuelTank::factory()->forUnit($this->induk)->create(['name' => 'Tangki HSD', 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);

        // Deliberately leave merk = null to verify Machine::resolveMerk() fallback everywhere.
        $this->mirrlees1 = Machine::factory()->forUnit($this->induk)->create([
            'name' => 'MIRRLEES #1',
            'merk' => null,
            'type' => 'ESL 16 MK 2',
            'serial_number' => 'SN-M1',
            'capacity_kw' => 2500,
            'kwh_faktor_kali_produksi' => 1,
            'kwh_faktor_kali_ps' => 1,
            'is_active' => true,
        ]);
        $this->mirrlees2 = Machine::factory()->forUnit($this->induk)->create([
            'name' => 'MIRRLEES #2',
            'merk' => null,
            'type' => 'ESL 16 MK 2',
            'serial_number' => 'SN-M2',
            'capacity_kw' => 2500,
            'kwh_faktor_kali_produksi' => 1,
            'kwh_faktor_kali_ps' => 1,
            'is_active' => true,
        ]);
        $this->cummins6 = Machine::factory()->forUnit($this->lain)->create([
            'name' => 'CUMMINS #6',
            'merk' => 'CUMMINS #6',
            'type' => 'KTA 50-G8',
            'serial_number' => 'SN-C6',
            'capacity_kw' => 1000,
            'kwh_faktor_kali_produksi' => 1,
            'kwh_faktor_kali_ps' => 1,
            'is_active' => true,
        ]);

        $this->prodMeter1 = KwhMeter::query()->create([
            'unit_id' => $this->induk->id,
            'name' => 'kWh Bruto MIRRLEES #1',
            'kategori' => KwhMeterKategori::Produksi,
            'machine_id' => $this->mirrlees1->id,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $this->psMeter1 = KwhMeter::query()->create([
            'unit_id' => $this->induk->id,
            'name' => 'kWh PS MIRRLEES #1',
            'kategori' => KwhMeterKategori::Ps,
            'machine_id' => $this->mirrlees1->id,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $this->lubeShared = LubricantType::factory()->forUnit($this->induk)->create([
            'name' => 'Total Aurelia',
            'unit_of_measure' => 'liter',
            'is_active' => true,
        ]);
        $this->lubeSingle = LubricantType::factory()->forUnit($this->lain)->create([
            'name' => 'Meditran SX',
            'unit_of_measure' => 'liter',
            'is_active' => true,
        ]);

        // Seed Operator Opname only (no DailyEngineReport, no OperasiPemakaianBbm, no OperasiPemakaianPelumas).
        OperatorOpname::query()->create([
            'unit_id' => $this->induk->id,
            'jenis' => OpnameJenis::Kwh,
            'tanggal' => '2026-07-31',
            'data' => [
                'produksi' => ["k{$this->prodMeter1->id}" => ['awal' => 9000, 'akhir' => 10000]],
                'ps' => ["k{$this->psMeter1->id}" => ['awal' => 450, 'akhir' => 500]],
            ],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $this->induk->id,
            'jenis' => OpnameJenis::Kwh,
            'tanggal' => '2026-08-01',
            'data' => [
                'produksi' => ["k{$this->prodMeter1->id}" => ['awal' => 10000, 'akhir' => 14000]],
                'ps' => ["k{$this->psMeter1->id}" => ['awal' => 500, 'akhir' => 600]],
            ],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $this->induk->id,
            'jenis' => OpnameJenis::Bbm,
            'tanggal' => '2026-07-31',
            'data' => [
                'administrasi' => ["m{$this->mirrlees1->id}" => ['awal' => 100, 'akhir' => 500]],
            ],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $this->induk->id,
            'jenis' => OpnameJenis::Bbm,
            'tanggal' => '2026-08-01',
            'data' => [
                'administrasi' => ["m{$this->mirrlees1->id}" => ['awal' => 500, 'akhir' => 1500]],
            ],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $this->induk->id,
            'jenis' => OpnameJenis::Pelumas,
            'tanggal' => '2026-08-01',
            'data' => [
                'pelumas' => ["l{$this->lubeShared->id}" => ['awal' => 500, 'akhir' => 420]],
            ],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $this->lain->id,
            'jenis' => OpnameJenis::Pelumas,
            'tanggal' => '2026-08-01',
            'data' => [
                'pelumas' => ["l{$this->lubeSingle->id}" => ['awal' => 300, 'akhir' => 270]],
            ],
        ]);
    }

    public function test_machine_resolve_merk_handles_blank_and_numbered_values(): void
    {
        $this->assertSame('MIRRLEES', Machine::resolveMerk(null, 'MIRRLEES #1'));
        $this->assertSame('CUMMINS', Machine::resolveMerk('CUMMINS #6', 'CUMMINS #6'));
        $this->assertSame('MAN', Machine::resolveMerk('', 'MAN 2'));
        $this->assertSame('CATERPILLAR', Machine::resolveMerk('  ', 'CATERPILLAR No. 3'));
    }

    public function test_opname_kwh_syncs_read_only_to_pengusahaan_and_preserves_source(): void
    {
        $this->withoutVite();
        $this->actingAs($this->tl);

        $response = $this->get(route('operasi.pengusahaan.stand-kwh.index', [
            'unit_id' => $this->induk->id,
            'month' => 8,
            'year' => 2026,
        ]));
        $response->assertOk()->assertInertia(fn ($page) => $page
            ->where('synced_from_opname', true)
            ->where('sheets.0.machine.merk', 'MIRRLEES')
            ->where('sheets.0.stand_awal_produksi', 10000)
            ->where('sheets.0.rows.0.produksi_akhir', 14000)
            ->where('sheets.0.rows.0.produksi', 4000)
            ->where('sheets.0.rows.0.ps', 100)
            ->where('sheets.0.rows.0.nett', 3900)
        );

        // Posting unchanged Opname values must not create redundant DailyEngineReport rows.
        $this->post(route('operasi.pengusahaan.stand-kwh.store'), [
            'unit_id' => $this->induk->id,
            'month' => 8,
            'year' => 2026,
            'stands' => [
                $this->mirrlees1->id => [
                    1 => ['produksi' => 14000, 'ps' => 600],
                ],
            ],
        ])->assertRedirect();
        $this->assertSame(0, DailyEngineReport::query()->count());

        // Editing only produksi saves only produksi, leaves ps null (still live-synced), and keeps OperatorOpname intact.
        $this->post(route('operasi.pengusahaan.stand-kwh.store'), [
            'unit_id' => $this->induk->id,
            'month' => 8,
            'year' => 2026,
            'stands' => [
                $this->mirrlees1->id => [
                    1 => ['produksi' => 15000, 'ps' => 600],
                ],
            ],
        ])->assertRedirect();

        $saved = DailyEngineReport::query()->where('engine_id', $this->mirrlees1->id)->firstOrFail();
        $this->assertEquals(15000.0, (float) $saved->kwh_produksi_stand_akhir);
        $this->assertNull($saved->kwh_pakai_sendiri_stand_akhir);

        $opname = OperatorOpname::query()
            ->where('unit_id', $this->induk->id)
            ->where('jenis', OpnameJenis::Kwh)
            ->whereDate('tanggal', '2026-08-01')
            ->firstOrFail();
        $this->assertEquals(14000.0, (float) $opname->data['produksi']["k{$this->prodMeter1->id}"]['akhir']);

        // Updating Opname PS still flows live into Stand kWh Harian because PS wasn't overridden.
        $opname->update([
            'data' => [
                'produksi' => ["k{$this->prodMeter1->id}" => ['awal' => 10000, 'akhir' => 14000]],
                'ps' => ["k{$this->psMeter1->id}" => ['awal' => 500, 'akhir' => 650]],
            ],
        ]);
        $harian = UlReportScope::run($this->induk, fn (): array => app(KwhSheet::class)->harian($this->induk, 8, 2026));
        $m1 = collect($harian)->firstWhere('machine.id', $this->mirrlees1->id);
        $this->assertEquals(5000.0, $m1['rows'][0]['produksi']);
        $this->assertEquals(150.0, $m1['rows'][0]['ps']);
    }

    public function test_tara_kalor_auto_calculates_and_supports_override(): void
    {
        $this->actingAs($this->tl);
        $expected = round((1000 * 10289 * 0.949) / 4000, 2);

        $readings = UlReportScope::run($this->induk, function (): array {
            $sheet = app(MesinHarianSheet::class);

            return $sheet->taraKalor($this->induk, 8, 2026, $sheet->machines($this->induk));
        });
        $this->assertEquals($expected, $readings[$this->mirrlees1->id][1]);

        // Override day 1 manually via store() and verify override wins without mutating opname.
        $this->post(route('operasi.pengusahaan.tara-kalor.store'), [
            'unit_id' => $this->induk->id,
            'month' => 8,
            'year' => 2026,
            'readings' => [
                $this->mirrlees1->id => [1 => 2500.5],
            ],
        ])->assertRedirect();

        $record = OperasiMesinHarian::query()->where('jenis', MesinHarianJenis::TaraKalor)->firstOrFail();
        $this->assertEquals(2500.5, $record->params['overrides']["{$this->mirrlees1->id}.1"]);

        $afterOverride = UlReportScope::run($this->induk, function (): array {
            $sheet = app(MesinHarianSheet::class);

            return $sheet->taraKalor($this->induk, 8, 2026, $sheet->machines($this->induk));
        });
        $this->assertEquals(2500.5, $afterOverride[$this->mirrlees1->id][1]);
    }

    public function test_tug_9_bbm_and_pelumas_auto_pull_with_manual_precedence(): void
    {
        $bbmDoc = UlReportScope::run($this->induk, fn (): array => app(TugBbmDocument::class)->build($this->induk, $this->mirrlees1, 8, 2026));
        $this->assertTrue($bbmDoc['has_sheet']);
        $this->assertTrue($bbmDoc['from_opname']);
        $this->assertEquals(1000.0, $bbmDoc['grand_total']);

        // Manual Pemakaian BBM takes precedence over Opname BBM.
        OperasiPemakaianBbm::query()->create([
            'unit_id' => $this->induk->id,
            'month' => 8,
            'year' => 2026,
            'raw_readings' => ["HSD_{$this->mirrlees1->id}" => [1 => 777]],
            'totals_by_fuel' => ['HSD' => 777],
            'totals_by_machine' => ["HSD_{$this->mirrlees1->id}" => 777],
            'grand_total_liter' => 777,
        ]);
        $bbmManual = UlReportScope::run($this->induk, fn (): array => app(TugBbmDocument::class)->build($this->induk, $this->mirrlees1, 8, 2026));
        $this->assertEquals(777.0, $bbmManual['grand_total']);

        // TUG 9 Pelumas: multi-machine unit goes into sharedDocuments(), single-machine unit maps directly to the machine.
        $sharedDocs = UlReportScope::run($this->induk, fn (): array => app(TugPelumasDocument::class)->sharedDocuments($this->induk, 8, 2026));
        $this->assertCount(1, $sharedDocs);
        $this->assertSame('SEMUA MESIN (OPNAME PELUMAS)', $sharedDocs[0]['machine']['name']);
        $this->assertEquals(80.0, $sharedDocs[0]['grand_total']);

        $cumminsDoc = UlReportScope::run($this->induk, fn (): array => app(TugPelumasDocument::class)->build($this->induk, $this->cummins6, 8, 2026));
        $this->assertTrue($cumminsDoc['from_opname']);
        $this->assertEquals(30.0, $cumminsDoc['grand_total']);
    }

    public function test_laporan_operasi_chapters_render_pulled_data_and_machine_names(): void
    {
        $this->actingAs($this->tl);
        $chapters = UlReportScope::run(
            $this->induk,
            fn (): array => app(OperasiPengusahaanBook::class)->chapters($this->induk, 8, 2026, $this->tl),
        );
        $text = collect($chapters)->mapWithKeys(fn (array $chapter): array => [
            $chapter['key'] => implode(' ', array_map(
                fn (array $part): string => (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $part['body'])))),
                $chapter['parts'],
            )),
        ])->all();

        $this->assertStringContainsString('kWh Bruto MIRRLEES #1', $text['stand-kwh']);
        $this->assertStringContainsString('kWh PS MIRRLEES #1', $text['stand-kwh']);
        $this->assertStringContainsString('MIRRLEES', $text['stand-kwh']);
        $this->assertStringContainsString('4.000', $text['stand-kwh']);

        $this->assertStringNotContainsString('M A K', $text['jam-operasi']);
        $this->assertStringContainsString('MIRRLEES', $text['jam-operasi']);
        $this->assertStringContainsString('CUMMINS', $text['jam-operasi']);

        $this->assertStringContainsString('MIRRLEES #1', $text['neraca-daya']);
        $this->assertStringContainsString('MIRRLEES #1', $text['data-kinerja']);

        $this->assertStringContainsString('1.000,00', $text['tug-9']);
        $this->assertStringContainsString('SEMUA MESIN (OPNAME PELUMAS)', $text['tug-9']);
        $this->assertStringContainsString('80,00', $text['tug-9']);
        $this->assertStringContainsString('30,00', $text['tug-9']);

        $this->assertStringContainsString('2.441', $text['tara-kalor']);
    }
}
