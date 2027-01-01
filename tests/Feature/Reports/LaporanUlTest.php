<?php

namespace Tests\Feature\Reports;

use App\Enums\RoleName;
use App\Models\ServiceUnit;
use App\Models\UlReportDocument;
use App\Models\Unit;
use App\Services\Reports\UlReport;
use App\Services\Reports\UlReportDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan UL (Admin UL & Super Admin): Laporan Pengusahaan Pembangkit,
 * Laporan Logistik and Laporan K3L built from every unit under the UL, the
 * PDF (landscape) and the data of the PPT bulanan (PRD.md §8.13).
 */
class LaporanUlTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $poasia;

    private ServiceUnit $kolaka;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        Carbon::setTestNow('2026-11-18 08:00:00');

        $this->poasia = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        $this->kolaka = ServiceUnit::factory()->create(['name' => 'UL PLTD Kolaka']);
        Unit::factory()->forServiceUnit($this->poasia)->create(['name' => 'PLTD Poasia 11 KIT', 'is_active' => true]);
        Unit::factory()->forServiceUnit($this->poasia)->create(['name' => 'PLTD Poasia Containerized 6 KIT', 'is_active' => true]);
        Unit::factory()->forServiceUnit($this->kolaka)->create(['name' => 'PLTD Kolaka', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_admin_ul_opens_the_hub_of_its_ul_with_the_three_reports(): void
    {
        $this->actingAs($this->userWithRole(RoleName::AdminUl, $this->poasia))
            ->get(route('laporan-ul.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('laporan/ul/index')
                ->where('ul.name', 'UL PLTD Poasia')
                ->where('units', fn ($units): bool => collect($units)->pluck('name')->all() === ['PLTD Poasia 11 KIT', 'PLTD Poasia Containerized 6 KIT'])
                // The last full month by default.
                ->where('filters.month', 10)
                ->where('filters.year', 2026)
                ->has('options.uls', 1)
                ->where('reports', fn ($reports): bool => collect($reports)->pluck('kind')->all() === ['pengusahaan', 'logistik', 'k3l']));
    }

    public function test_each_report_accumulates_the_units_of_the_ul(): void
    {
        $parts = ['pengusahaan' => ['operasi', 'pemeliharaan', 'k3'], 'logistik' => ['logistik'], 'k3l' => ['k3']];

        foreach ($parts as $kind => $keys) {
            $report = app(UlReport::class)->build($kind, $this->poasia, 10, 2026);
            $this->assertSame('UL PLTD Poasia', $report['ul']['name']);
            $this->assertCount(2, $report['units']);
            $this->assertSame($keys, array_column($report['parts'], 'key'));
            foreach ($report['parts'] as $part) {
                $this->assertNotEmpty($part['kpis']);
                // Each indicator with its average per unit (user, 2026-11-18).
                $this->assertTrue(collect($part['kpis'])->every(fn (array $kpi): bool => isset($kpi['average'])));
                $this->assertCount(2, $part['unit_table']['rows']);
                $this->assertSame('TOTAL / AKUMULASI UL', $part['unit_table']['footer'][0]);
                $this->assertTrue(collect($part['charts'])->every(fn (array $chart): bool => str_starts_with($chart['image'], 'data:image/png;base64,')));
            }
            $this->assertCount(2, $report['reports']['rows']);
            $this->assertCount(2, $report['completeness']['rows']);
        }
    }

    public function test_each_report_opens_as_an_editable_document(): void
    {
        $admin = $this->userWithRole(RoleName::AdminUl, $this->poasia);

        foreach (array_keys(UlReport::KINDS) as $kind) {
            $this->actingAs($admin)
                ->get(route('laporan-ul.show', ['kind' => $kind, 'month' => 10, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('laporan/ul/document')
                    ->where('title', UlReport::KINDS[$kind][0])
                    ->where('can_write', true)
                    ->where('workflow.status', 'draft')
                    ->where('workflow.can.submit', true)
                    ->where('workflow.action_urls.submit', fn (string $url): bool => str_contains($url, "/laporan-ul/{$kind}/ajukan"))
                    ->missing('content')
                    ->loadDeferredProps('document', fn ($page) => $page
                        // The Laporan Pengusahaan Pembangkit has no Lembar Pengesahan (user, 2026-12-22).
                        ->where('content', fn (string $html): bool => str_contains($html, mb_strtoupper(UlReport::KINDS[$kind][0]))
                            && ($kind === 'pengusahaan'
                                ? ! str_contains($html, 'LEMBAR PENGESAHAN') && ! str_contains($html, 'id="ul-ttd"') && ! str_contains($html, 'id="sec-3"')
                                : str_contains($html, 'LEMBAR PENGESAHAN') && str_contains($html, 'id="ul-ttd"'))
                            // The Sampul of the Laporan Operasi, Pemeliharaan & K3 (user, 2026-12-28), with the UL and its units.
                            && str_contains($html, 'images/laporan/sampul.svg') && ! str_contains($html, 'k3-cover')
                            && str_contains($html, 'UNIT LAYANAN PUSAT LISTRIK TENAGA DIESEL POASIA')
                            && str_contains($html, '<div class="pc-subtitle">PLTD Poasia 11 KIT, PLTD Poasia Containerized 6 KIT</div>')
                            && str_contains($html, 'PERIODE OKTOBER 2026')
                            // No MKP logo in the Laporan UL (user, 2026-11-18), nor another second logo.
                            && ! str_contains($html, 'mkp.jpg') && ! str_contains($html, 'pc-logo-right')
                            // The kop names PLN Nusantara Power, the Indikator Utama ends at Bulan Lalu (user, 2027-01-02).
                            && str_contains($html, '<td class="kop-center-cell">PLN NUSANTARA POWER UP KENDARI</td>')
                            && ! str_contains($html, 'JASA PENDUKUNG TEKNIS')
                            && str_contains($html, '<th>Bulan Lalu</th></tr>')
                            && ! str_contains($html, 'Perubahan</th>') && ! str_contains($html, 'Penilaian</th>'))
                        ->where('letterhead', fn (string $html): bool => ! str_contains($html, 'mkp.jpg')
                            && str_contains($html, 'PLN NUSANTARA POWER UP KENDARI') && ! str_contains($html, 'JASA PENDUKUNG TEKNIS'))
                        ->where('document_number', fn (string $number): bool => str_starts_with($number, 'LAP-UL-'))
                        ->has('grid.rows')));
        }
    }

    public function test_the_pdf_mixes_portrait_front_pages_with_landscape_parts_and_the_ppt_data_holds_the_three_reports(): void
    {
        $admin = $this->userWithRole(RoleName::AdminUl, $this->poasia);

        $response = $this->actingAs($admin)->get(route('laporan-ul.pdf', ['kind' => 'logistik', 'month' => 10, 'year' => 2026]));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        // The document: Sampul, Daftar Isi & Lembar Pengesahan portrait, then the bagian landscape.
        $orientations = array_map(fn (int $page): string => $reader->getTemplateSize($reader->importPage($page))['orientation'], range(1, $pages));
        $this->assertSame(['P', 'P', 'P'], array_slice($orientations, 0, 3));
        $this->assertContains('L', array_slice($orientations, 3));

        $this->actingAs($admin)->getJson(route('laporan-ul.ppt-data', ['month' => 10, 'year' => 2026]))
            ->assertOk()
            ->assertJsonCount(3, 'reports')
            ->assertJsonPath('reports.0.title', 'Laporan Pengusahaan Pembangkit')
            ->assertJsonPath('reports.1.title', 'Laporan Logistik')
            ->assertJsonPath('reports.2.title', 'Laporan K3 Lingkungan');
    }

    public function test_the_pengusahaan_report_has_no_lembar_pengesahan_even_when_saved_before(): void
    {
        $admin = $this->userWithRole(RoleName::AdminUl, $this->poasia);
        $period = ['month' => 10, 'year' => 2026];

        // Fresh document: the bagian start at III. right after the Daftar Isi.
        $this->actingAs($admin)
            ->get(route('laporan-ul.show', ['kind' => 'pengusahaan', ...$period]))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('document', fn ($page) => $page
                ->where('content', fn (string $html): bool => str_contains($html, '<td class="n">III.</td><td style="font-weight: bold;">'.mb_strtoupper(UlReport::KINDS['pengusahaan'][1]['operasi']))
                    && str_contains($html, 'III. '.mb_strtoupper(UlReport::KINDS['pengusahaan'][1]['operasi'])))));

        // A document saved with the old page: shown without it, the saved HTML untouched.
        $saved = '<div class="ul-section" id="sec-2"><table class="toc-table"><tr><td class="n">II.</td><td>DAFTAR ISI</td></tr>'
            .'<tr><td class="n">III.</td><td style="font-weight: bold;">LEMBAR PENGESAHAN</td><td class="pg"><a href="#sec-3">…</a></td></tr>'
            .'<tr><td class="n">IV.</td><td>BAGIAN</td></tr></table></div>'
            .'<div class="ul-section" id="sec-3"><p>Lembar lama</p><table id="ul-ttd"><tr><td>ttd</td></tr></table></div>'
            .'<div class="ul-section ul-landscape" id="part-operasi"><p>Isi bagian</p></div>';
        foreach (['pengusahaan', 'logistik'] as $kind) {
            $this->actingAs($admin)->post(route('laporan-ul.store', ['kind' => $kind, ...$period]), ['format' => 'html', 'content_html' => $saved])->assertRedirect();
        }

        $this->actingAs($admin)
            ->get(route('laporan-ul.show', ['kind' => 'pengusahaan', ...$period]))
            ->assertInertia(fn ($page) => $page->where('has_saved', true)->loadDeferredProps('document', fn ($page) => $page
                ->where('content', fn (string $html): bool => ! str_contains($html, 'LEMBAR PENGESAHAN') && ! str_contains($html, 'Lembar lama')
                    && str_contains($html, 'DAFTAR ISI') && str_contains($html, 'BAGIAN') && str_contains($html, 'Isi bagian'))));
        $this->assertStringContainsString('Lembar lama', (string) UlReportDocument::query()->where('kind', 'pengusahaan')->sole()->content_html);

        // The other Laporan UL keep their Lembar Pengesahan.
        $this->actingAs($admin)
            ->get(route('laporan-ul.show', ['kind' => 'logistik', ...$period]))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('document', fn ($page) => $page
                ->where('content', fn (string $html): bool => str_contains($html, 'LEMBAR PENGESAHAN') && str_contains($html, 'Lembar lama'))));
    }

    public function test_a_document_saved_with_the_former_cover_is_shown_with_the_current_one(): void
    {
        $admin = $this->userWithRole(RoleName::AdminUl, $this->poasia);
        $period = ['kind' => 'logistik', 'month' => 10, 'year' => 2026];
        // As the editor saved it; the title and the units were changed by hand.
        $saved = '<div id="sec-1" class="ul-section"><div class="k3-cover"><svg class="k3-cover-bg"><path d="M 0 0" /></svg><div class="k3-cover-content">'
            .'<div class="k3-cover-title-wrap"><h1 class="k3-cover-main-title">LAPORAN LOGISTIK &amp; GUDANG</h1></div>'
            .'<table class="k3-spec-table"><tbody><tr><td class="k3-spec-label">UNIT LAYANAN</td><td class="k3-spec-val">UL PLTD POASIA</td></tr>'
            .'<tr><td class="k3-spec-label">UNIT PEMBANGKIT</td><td class="k3-spec-val">PLTD POASIA</td></tr>'
            .'<tr><td class="k3-spec-label">PERIODE PELAPORAN</td><td class="k3-spec-val">BULAN OKTOBER 2026</td></tr></tbody></table></div></div></div>'
            .'<div id="sec-2" class="ul-section"><p>Daftar isi yang diubah</p></div>';
        $this->actingAs($admin)->post(route('laporan-ul.store', $period), ['format' => 'html', 'content_html' => $saved])->assertRedirect();

        $this->actingAs($admin)->get(route('laporan-ul.show', $period))
            ->assertInertia(fn ($page) => $page->where('has_saved', true)->loadDeferredProps('document', fn ($page) => $page
                ->where('content', fn (string $html): bool => ! str_contains($html, 'k3-cover') && substr_count($html, 'id="sec-1"') === 1
                    && str_contains($html, '<h1 class="pc-title">LAPORAN LOGISTIK &amp; GUDANG</h1>')
                    && str_contains($html, '<div class="pc-subtitle">PLTD POASIA</div>')
                    && str_contains($html, 'TENAGA DIESEL POASIA</div>') && str_contains($html, 'PERIODE OKTOBER 2026')
                    && str_ends_with(trim($html), '<div id="sec-2" class="ul-section"><p>Daftar isi yang diubah</p></div>'))));

        // Shown only: the saved document is not rewritten.
        $this->assertSame($saved, UlReportDocument::query()->sole()->content_html);
    }

    public function test_a_document_saved_with_the_former_kop_and_indikator_is_shown_with_the_current_ones(): void
    {
        $admin = $this->userWithRole(RoleName::AdminUl, $this->poasia);
        $period = ['kind' => 'logistik', 'month' => 10, 'year' => 2026];
        $saved = '<div class="ul-section" id="sec-3"><table class="k3-official-kop"><tbody><tr><td class="kop-center-cell">JASA PENDUKUNG TEKNIS UP KENDARI 11 &amp; 6 SITE - KIT</td></tr></tbody></table>'
            .'<div>JASA PENDUKUNG TEKNIS 6 SITE - UL PLTD Poasia</div></div>'
            .'<div class="ul-section ul-landscape" id="part-logistik"><table class="ul-table"><tbody>'
            .'<tr><th>Indikator</th><th>Bulan Ini (Akumulasi UL)</th><th>Rata-rata per Unit</th><th>Bulan Lalu</th><th>Perubahan</th><th>Penilaian</th></tr>'
            .'<tr><td>Penerimaan BBM</td><td class="r"><strong>10 kL</strong></td><td class="r">5 kL</td><td class="r">68 kL</td><td class="c">▼ 85,3%</td><td class="c">Memburuk</td></tr>'
            .'</tbody></table><table class="ul-table"><tbody><tr><th>Unit</th><th>Perubahan</th></tr><tr><td>PLTD Poasia</td><td>Tabel lain</td></tr></tbody></table></div>';
        $this->actingAs($admin)->post(route('laporan-ul.store', $period), [
            'format' => 'html',
            'content_html' => $saved,
            'content_grid' => ['name' => 'Sampul', 'cols' => 1, 'rows' => [], 'sheets' => [['name' => 'Daftar Isi', 'rows' => [[['t' => 'JASA PENDUKUNG TEKNIS UP KENDARI 11 & 6 SITE - KIT', 'b' => true]]]]]],
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('laporan-ul.show', $period))
            ->assertInertia(fn ($page) => $page->where('has_saved', true)->loadDeferredProps('document', fn ($page) => $page
                ->where('content', fn (string $html): bool => str_contains($html, '<td class="kop-center-cell">PLN NUSANTARA POWER UP KENDARI</td>')
                    && str_contains($html, '<div>PLN NUSANTARA POWER UP KENDARI - UL PLTD Poasia</div>')
                    && str_contains($html, '<th>Bulan Lalu</th></tr><tr><td>Penerimaan BBM</td><td class="r"><strong>10 kL</strong></td><td class="r">5 kL</td><td class="r">68 kL</td></tr></tbody>')
                    // Only the Indikator Utama loses its columns.
                    && str_contains($html, '<tr><th>Unit</th><th>Perubahan</th></tr><tr><td>PLTD Poasia</td><td>Tabel lain</td></tr>'))
                ->where('grid.sheets.0.rows.0.0', ['t' => 'PLN NUSANTARA POWER UP KENDARI', 'b' => true])));

        // Shown only: the saved document is not rewritten.
        $this->assertSame($saved, UlReportDocument::query()->sole()->content_html);
    }

    public function test_the_footer_names_the_pembangkit_of_the_report(): void
    {
        $this->assertSame('PT PLN NUSANTARA POWER UP KENDARI - LAPORAN UNIT PEMBANGKIT PLTD POASIA', UlReportDocumentBuilder::footer($this->poasia));

        $pdf = (string) $this->actingAs($this->userWithRole(RoleName::AdminUl, $this->kolaka))
            ->get(route('laporan-ul.pdf', ['kind' => 'logistik', 'month' => 10, 'year' => 2026]))->assertOk()->getContent();
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $text = implode("\n", array_map(fn (string $stream): string => (string) (@gzuncompress($stream) ?: $stream), $streams[1]));
        $this->assertStringContainsString('LAPORAN UNIT PEMBANGKIT PLTD KOLAKA', $text);
        $this->assertStringNotContainsString('LAPORAN UNIT LAYANAN)', $text);
    }

    public function test_the_pengusahaan_pdf_goes_from_the_daftar_isi_straight_to_the_landscape_parts(): void
    {
        $admin = $this->userWithRole(RoleName::AdminUl, $this->poasia);

        $response = $this->actingAs($admin)->get(route('laporan-ul.pdf', ['kind' => 'pengusahaan', 'month' => 10, 'year' => 2026]));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $orientations = array_map(fn (int $page): string => $reader->getTemplateSize($reader->importPage($page))['orientation'], range(1, $pages));
        // Sampul & Daftar Isi portrait, then the bagian landscape (no portrait Lembar Pengesahan).
        $this->assertSame(['P', 'P', 'L'], array_slice($orientations, 0, 3));
    }

    public function test_only_the_admin_ul_of_that_ul_and_the_super_admin_get_in(): void
    {
        // Another UL stays closed to the Admin UL of Poasia.
        $this->actingAs($this->userWithRole(RoleName::AdminUl, $this->poasia))
            ->get(route('laporan-ul.index', ['ul_id' => $this->kolaka->id]))
            ->assertForbidden();

        // Other roles — the Manager UL included (user, 2026-11-18) — have no Laporan UL.
        foreach ([RoleName::ManagerUl, RoleName::KoordinatorOperasi, RoleName::TeamLeaderPemeliharaan] as $role) {
            $user = $this->userWithRole($role, $role === RoleName::ManagerUl ? $this->poasia : Unit::query()->first());
            $this->actingAs($user)->get(route('laporan-ul.index'))->assertForbidden();
            $this->actingAs($user)->get(route('laporan-ul.ppt-data'))->assertForbidden();
        }

        // The Super Admin picks any UL.
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('laporan-ul.index', ['ul_id' => $this->kolaka->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('ul.name', 'UL PLTD Kolaka')->has('options.uls', 2));

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get('/laporan-ul/tidak-ada')->assertNotFound();
    }
}
