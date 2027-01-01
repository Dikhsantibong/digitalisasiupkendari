<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Http\Controllers\Operasi\LaporanDocumentController;
use App\Models\Machine;
use App\Models\OperasiProgram5s5rItem;
use App\Models\Unit;
use App\Services\Reports\SectionPdfRenderer;
use App\Support\PrintLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * User (2027-01-02): the PDF of the Laporan Project Operasi took minutes and then
 * stopped. What its render is divided into.
 */
class LaporanOperasiPartsTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        Storage::fake('public');
    }

    public function test_the_long_tables_of_a_month_print_as_several_sheets(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $engine = Machine::factory()->forUnit($unit)->create();
        OperasiProgram5s5rItem::query()->insert(array_map(fn (int $number): array => [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'day' => 1 + intdiv($number - 1, 3), 'shift' => ['Pagi', 'Sore', 'Malam'][($number - 1) % 3],
            'tanggal' => sprintf('2026-08-%02d', 1 + intdiv($number - 1, 3)), 'minggu' => 1, 'program' => 'resik',
            'detail' => 'Resik area', 'pic' => sprintf('Petugas uji %03d', $number), 'kondisi_awal' => 'Kurang Baik',
            'progres' => '76-100', 'kondisi_akhir' => 'Baik', 'jumlah' => 1,
        ], range(1, 93)));

        $printed = [];
        $recorder = new class($printed) extends SectionPdfRenderer
        {
            /** @param  list<string>  $printed */
            public function __construct(private array &$printed) {}

            public function renderMany(string $styles, array $parts): array
            {
                array_push($this->printed, ...array_column($parts, 'html'));

                return parent::renderMany($styles, $parts);
            }
        };
        $this->app->instance(SectionPdfRenderer::class, $recorder);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.laporan.document.pdf', [
                'report' => 'laporan-operasi-bulanan', 'unit_id' => $unit->id, 'engine_id' => $engine->id, 'month' => 8, 'year' => 2026,
            ]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // A renamed view or point would silently print as one table again.
        $limits = (new \ReflectionClassConstant(LaporanDocumentController::class, 'ROWS_PER_SHEET'))->getValue();
        $report = implode('', $printed);
        $this->assertSame([], array_values(array_filter(array_keys($limits), fn (string $mark): bool => ! str_contains($report, $mark))));

        // The findings of point 12; the daily sheets of the Lampiran name the same petugas.
        $recap = array_values(array_filter($printed, fn (string $html): bool => str_contains($html, 'Petugas uji') && str_contains($html, 'Kondisi Akhir</th>') && ! str_contains($html, 'op-v-operasi-input')));
        $this->assertGreaterThan(1, count($recap));
        $this->assertStringContainsString('id="sec-4-14"', $recap[0]);
        $this->assertStringNotContainsString('id="sec-4-14"', $recap[1]);
        preg_match_all('/Petugas uji (\d+)/', implode('', $recap), $rows);
        $this->assertEqualsCanonicalizing(range(1, 93), array_map(intval(...), $rows[1]));
    }

    public function test_the_logo_of_the_attached_sheets_is_one_file(): void
    {
        $file = PrintLogo::whiteFile('logo/sidebar-logo.png');

        $this->assertNotNull($file);
        $this->assertFileExists($file);
        $this->assertStringStartsWith(str_replace('\\', '/', storage_path('app')), str_replace('\\', '/', $file));
        $this->assertSame(IMAGETYPE_PNG, getimagesize($file)[2]);
        $this->assertNull(PrintLogo::whiteFile('logo/tidak-ada.png'));
    }
}
