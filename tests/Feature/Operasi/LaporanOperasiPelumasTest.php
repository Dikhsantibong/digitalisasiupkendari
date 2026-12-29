<?php

namespace Tests\Feature\Operasi;

use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Http\Controllers\Operasi\PengusahaanDailyReportController;
use App\Http\Controllers\Operasi\PengusahaanPemakaianPelumasController;
use App\Http\Controllers\Operasi\PengusahaanRincianPelumasController;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiPemakaianPelumas;
use App\Models\OperatorOpname;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\OperasiPengusahaanBook;
use App\Services\Operasi\PelumasOpname;
use App\Services\Reports\PdfViewRecorder;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Laporan Operasi of a UL (user, 2026-12-28): pelumas nobody typed in the
 * Operasi inputs comes from the operators' Opname Pelumas, the same oil of two
 * units is one column, and wide sheets go on in a next table. The menus' own
 * PDFs stay as they were.
 */
class LaporanOperasiPelumasTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $induk;

    private Unit $lain;

    private User $tl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'PLTD Poasia']);
        $this->induk = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $this->lain = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        $this->tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->induk);
    }

    private function mesin(Unit $unit, string $name): Machine
    {
        return Machine::factory()->forUnit($unit)->create(['name' => $name, 'is_active' => true]);
    }

    private function pelumas(Unit $unit, string $name, string $satuan = 'liter'): LubricantType
    {
        return LubricantType::factory()->forUnit($unit)->create(['name' => $name, 'unit_of_measure' => $satuan, 'sort_order' => LubricantType::query()->count()]);
    }

    private function opname(Unit $unit, string $tanggal, LubricantType $pelumas, float $awal, float $akhir): void
    {
        OperatorOpname::query()->create([
            'unit_id' => $unit->id, 'jenis' => OpnameJenis::Pelumas, 'tanggal' => $tanggal,
            'data' => ['pelumas' => ["l{$pelumas->id}" => ['awal' => $awal, 'akhir' => $akhir]]],
        ]);
    }

    /**
     * What a menu's PDF prints for the TL, on its own or as a page of the report.
     *
     * @param  list<mixed>  $args
     * @return array<string, mixed>
     */
    private function printed(string $controller, array $args = [], bool $inReport = false, array $query = []): array
    {
        $request = Request::create('/', 'GET', ['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026, ...$query]);
        $request->setUserResolver(fn (): User => $this->tl);
        if ($inReport) {
            $request->attributes->set('embedded_in_report', true);
        }
        $this->actingAs($this->tl);

        return PdfViewRecorder::record(fn () => app($controller)->pdf($request, ...$args))['data'];
    }

    /**
     * @return array<string, list<string>> per chapter key the text of its parts
     */
    private function report(?User $user = null): array
    {
        $user ??= $this->tl;
        $this->actingAs($user);
        $chapters = UlReportScope::run($this->induk, fn (): array => app(OperasiPengusahaanBook::class)->chapters($this->induk, 8, 2026, $user));

        return collect($chapters)->mapWithKeys(fn (array $chapter): array => [$chapter['key'] => array_map(
            fn (array $part): string => (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $part['body'])))),
            $chapter['parts'],
        )])->all();
    }

    public function test_the_opname_fills_only_the_pages_of_the_report(): void
    {
        $this->mesin($this->induk, 'MIRRLEES #1');
        $this->mesin($this->induk, 'MIRRLEES #2');
        $aurelia = $this->pelumas($this->induk, 'Total Aurelia');
        $this->opname($this->induk, '2026-08-01', $aurelia, 5000, 4300);
        $this->opname($this->induk, '2026-08-02', $aurelia, 4300, 4763);

        $menu = $this->printed(PengusahaanPemakaianPelumasController::class);
        // A browser cannot ask for it: only the report sets the attribute.
        $asked = $this->printed(PengusahaanPemakaianPelumasController::class, query: ['embedded_in_report' => 1]);
        $report = $this->printed(PengusahaanPemakaianPelumasController::class, inReport: true);

        $this->assertStringNotContainsString('SEMUA MESIN', json_encode([$menu['chunks'], $asked['chunks']]));
        $this->assertStringContainsString('SEMUA MESIN', json_encode($report['chunks']));
        $this->assertSame(0, OperasiPemakaianPelumas::query()->count());

        $pages = $this->report();
        foreach (['pelumas', 'rekap-pelumas', 'rincian-pelumas'] as $key) {
            $this->assertMatchesRegularExpression('/700/', $pages[$key][0], $key);
            $this->assertStringContainsString(PelumasOpname::NOTE, $pages[$key][0], $key);
        }
        // Saldo awal and the delivery of the 2nd, also from the opname.
        $this->assertStringContainsString('5.000', $pages['rincian-pelumas'][0]);
        $this->assertStringContainsString('463', $pages['rincian-pelumas'][0]);
        $this->assertStringContainsString('SEMUA MESIN (OPNAME)', mb_strtoupper($pages['ikhtisar'][0]));

        $perincian = $this->printed(PengusahaanRincianPelumasController::class, ['perincian-pelumas']);
        $this->assertStringNotContainsString('5000', json_encode($perincian['data'] ?? $perincian['auto'] ?? $perincian));
    }

    public function test_the_same_oil_of_two_units_is_one_column_in_the_report(): void
    {
        $mirrlees = $this->mesin($this->induk, 'MIRRLEES #1');
        $cummins = $this->mesin($this->lain, 'CUMMINS #1');
        $satu = $this->pelumas($this->induk, 'Meditran SX');
        $dua = $this->pelumas($this->lain, 'meditran  SX');
        // Same name, other satuan: not the same column.
        $drum = $this->pelumas($this->lain, 'Meditran SX', 'drum');
        $satu->machines()->attach($mirrlees->id);
        $dua->machines()->attach($cummins->id);
        $drum->machines()->attach($cummins->id);
        OperasiPemakaianPelumas::query()->create(['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026, 'readings_ganti' => [], 'raw_readings' => [
            "{$satu->id}_{$mirrlees->id}" => [1 => 45], "{$dua->id}_{$cummins->id}" => [1 => 30], "{$drum->id}_{$cummins->id}" => [2 => 2],
        ]]);

        $menu = $this->printed(PengusahaanPemakaianPelumasController::class);
        $report = $this->printed(PengusahaanPemakaianPelumasController::class, inReport: true);

        $this->assertCount(3, $menu['chunks'][0]);
        $this->assertSame([$satu->id, $drum->id], array_column($report['chunks'][0], 'id'));
        $this->assertSame(['MIRRLEES #1', 'CUMMINS #1'], array_column($report['chunks'][0][0]['machines'], 'name'));

        $this->assertCount(3, $this->printed(PengusahaanDailyReportController::class)['lubricants']);
        $ikhtisar = $this->printed(PengusahaanDailyReportController::class, inReport: true);
        $this->assertSame([$satu->id, $drum->id], $ikhtisar['lubricants']->pluck('id')->all());
        $this->assertSame([45.0, 30.0], [
            (float) $ikhtisar['ikhtisar']['mesins'][$mirrlees->id]['pemakaian_pelumas'][$satu->id],
            (float) $ikhtisar['ikhtisar']['mesins'][$cummins->id]['pemakaian_pelumas'][$satu->id],
        ]);
        $this->assertStringContainsString('75', $this->report()['rekap-pelumas'][0]);
    }

    public function test_a_sheet_of_many_mesin_goes_on_in_a_next_table(): void
    {
        foreach (range(1, 8) as $number) {
            $this->mesin($this->induk, "MIRRLEES #{$number}");
        }

        $pages = $this->report();
        $this->assertStringNotContainsString('NO. UNIT 1 S.D.', mb_strtoupper($pages['jam-operasi'][0].$pages['beban-tinggi'][0]));

        foreach (range(1, 7) as $number) {
            $this->mesin($this->lain, "CUMMINS #{$number}");
        }

        $pages = $this->report();
        foreach (['jam-operasi', 'beban-tinggi', 'kali-gangguan', 'fjk-mesin', 'sfc'] as $key) {
            $this->assertStringContainsString('NO. UNIT 1 S.D. 8 DARI 15', mb_strtoupper($pages[$key][0]), $key);
            $this->assertStringContainsString('NO. UNIT 9 S.D. 15 DARI 15', mb_strtoupper($pages[$key][0]), $key);
        }
        // The total of all mesin stands once, in the last table.
        $this->assertSame(1, preg_match_all('/\bTOTAL\b/', $pages['jam-operasi'][0]));
    }

    public function test_the_report_holds_the_whole_ul_also_for_a_tl_ophar(): void
    {
        $this->mesin($this->induk, 'MIRRLEES #1');
        $this->mesin($this->lain, 'CUMMINS #1');
        $ophar = $this->userWithRole(RoleName::TeamLeaderOphar, $this->lain);

        $pages = $this->report($ophar);

        foreach (['jam-operasi', 'beban-tinggi', 'neraca-daya'] as $key) {
            $this->assertStringContainsString('MIRRLEES #1', $pages[$key][0], $key);
            $this->assertStringContainsString('CUMMINS #1', $pages[$key][0], $key);
        }
    }

    public function test_the_tug_9_pelumas_lists_the_oil_of_the_mesin_its_own_unit(): void
    {
        $this->mesin($this->induk, 'MIRRLEES #1');
        $this->mesin($this->lain, 'CUMMINS #1');
        $this->pelumas($this->induk, 'Total Aurelia');
        $this->pelumas($this->lain, 'Meditran SX Plus');

        // Multi-machine TUG 9 splits one part per machine (BBM parts first, then Pelumas parts).
        $pelumasParts = array_values(array_filter(
            $this->report()['tug-9'],
            fn (string $part): bool => str_contains(mb_strtoupper($part), 'PELUMAS'),
        ));
        $this->assertCount(2, $pelumasParts);

        $byMachine = collect($pelumasParts)->mapWithKeys(function (string $part): array {
            if (str_contains($part, 'MIRRLEES #1')) {
                return ['MIRRLEES #1' => $part];
            }
            if (str_contains($part, 'CUMMINS #1')) {
                return ['CUMMINS #1' => $part];
            }

            return [];
        });

        $this->assertStringContainsStringIgnoringCase('Total Aurelia', (string) $byMachine->get('MIRRLEES #1'));
        $this->assertStringNotContainsStringIgnoringCase('Meditran SX Plus', (string) $byMachine->get('MIRRLEES #1'));
        $this->assertStringContainsStringIgnoringCase('Meditran SX Plus', (string) $byMachine->get('CUMMINS #1'));
    }
}
