<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Operasi\PengusahaanBaFisikPelumasController;
use App\Http\Controllers\Operasi\PengusahaanBeritaAcaraController;
use App\Http\Controllers\Operasi\PengusahaanTugBbmController;
use App\Http\Controllers\Operasi\PengusahaanTugPelumasController;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\OperasiPengusahaanDocument;
use App\Services\Reports\PdfViewRecorder;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * User 2026-12-28: every Berita Acara of Operasi and the TUG 9 carry the ribbon
 * at the top left and the logo with UPDK KENDARI and the UL at the top right.
 */
class KopPitaTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $tl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $this->unit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $this->tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        Machine::factory()->forUnit($this->unit)->create(['name' => 'MAK #1', 'is_active' => true]);
        LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Salyx 420']);
        $this->actingAs($this->tl);
    }

    private function ribbon(): string
    {
        return 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/laporan/pita-kop.png')));
    }

    /**
     * @return array<string, array{0: class-string, 1: list<string>, 2: string}>
     */
    public static function documents(): array
    {
        return [
            'BA kWh feeder' => [PengusahaanBeritaAcaraController::class, ['feeder'], '15'],
            'BA HSD' => [PengusahaanBeritaAcaraController::class, ['hsd'], '15'],
            'BA pelumas' => [PengusahaanBeritaAcaraController::class, ['pelumas'], '15'],
            'BA transaksi energi' => [PengusahaanBeritaAcaraController::class, ['transaksi-energi'], '15'],
            'BA fisik pelumas' => [PengusahaanBaFisikPelumasController::class, [], '14'],
            'TUG 9 BBM' => [PengusahaanTugBbmController::class, [], '12'],
            'TUG 9 pelumas' => [PengusahaanTugPelumasController::class, [], '12'],
        ];
    }

    /**
     * @param  class-string  $controller
     * @param  list<string>  $args
     */
    #[DataProvider('documents')]
    public function test_the_document_prints_the_ribbon_kop(string $controller, array $args, string $margin): void
    {
        $request = Request::create('/', 'GET', ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026, 'all' => 1]);
        $request->setUserResolver(fn (): User => $this->tl);

        $page = PdfViewRecorder::record(fn () => app($controller)->pdf($request, ...$args));
        $html = view($page['view'], $page['data'])->render();

        $this->assertSame(1, substr_count($html, 'src="'.$this->ribbon().'"'));
        // From the paper's edge: as far left as the page margin is wide.
        $this->assertStringContainsString("margin-left: -{$margin}mm", $html);
        $this->assertStringContainsString('UPDK KENDARI<br>ULPLTD WUA WUA', $html);
        $this->assertSame(1, substr_count($html, 'alt="PLN Nusantara Power"'));
        $this->assertStringNotContainsString('alt="Logo"', $html);
    }

    public function test_the_report_keeps_the_path_of_the_ribbon_and_embeds_it_when_printed(): void
    {
        $document = app(OperasiPengusahaanDocument::class);
        [$body, $styles] = UlReportScope::run($this->unit, function () use ($document): array {
            $data = $document->build($this->unit, 8, 2026, $this->tl);

            return [$document->bodyHtml($data), $document->styles($data)];
        });

        // The saved document stays small: the path, not the picture.
        $this->assertStringContainsString('src="/images/laporan/pita-kop.png"', $body);
        $this->assertStringNotContainsString($this->ribbon(), $body);
        $this->assertStringContainsString('.kop-pita-gambar { margin-left: -12mm !important; }', $styles);

        $embedder = new class
        {
            use EmbedsReportLogo;

            public function embed(string $html): string
            {
                return $this->embedAssets($html);
            }
        };
        $printed = $embedder->embed($body);
        $this->assertStringNotContainsString('src="/images/laporan/pita-kop.png"', $printed);
        $this->assertSame(substr_count($body, 'pita-kop.png'), substr_count($printed, $this->ribbon()));
        // An address the text editor made absolute is embedded too.
        $this->assertStringContainsString($this->ribbon(), $embedder->embed('<img src="https://contoh.test/images/laporan/pita-kop.png">'));
    }

    public function test_the_other_menus_keep_their_own_kop(): void
    {
        $html = view('operasi.partials.kop-pengusahaan', ['unit' => $this->unit])->render();

        $this->assertStringNotContainsString('kop-pita', $html);
    }
}
