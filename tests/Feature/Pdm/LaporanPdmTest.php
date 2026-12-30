<?php

namespace Tests\Feature\Pdm;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Http\Controllers\Pdm\JadwalHarianController;
use App\Models\Employee;
use App\Models\HarCombustionPressure;
use App\Models\HarLubeQuality;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\PdmDocumentRecord;
use App\Models\PdmJadwalHarian;
use App\Models\PdmJadwalPiketOnCall;
use App\Models\PdmPermitToWork;
use App\Models\PdmSampleMonitoring;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Pdm\PdmDocumentBuilder;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\SignatureQrService;
use DOMElement;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\FrameDecorator\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LaporanPdmTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    public function test_the_laporan_page_shows_the_filters(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.laporan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/laporan/index')
                ->where('filters', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026])
                ->has('options.units', 1)
                // No "Isi Laporan" panel, like the other Laporan pages (user, 2026-12-28).
                ->missing('contents'),
            );
    }

    public function test_the_document_embeds_every_jadwal_and_input_table_without_red_lines(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'ZHEJIANG #1']);
        // The Laporan Pelumas recaps the Formulir PdM of the month (user, 2026-12-11).
        HarLubeQuality::query()->create(['unit_id' => $unit->id, 'machine_id' => $machine->id, 'test_date' => '2026-08-10', 'sample_point' => 'Sump Tank', 'parameters' => [['tanggal' => '10-Aug-26', 'tbn' => '23,80']]]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.laporan.document.edit', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/laporan/document')
                ->where('has_saved', false)
                ->where('format', 'html')
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', function (string $content): bool {
                        foreach (['jadwal-harian', 'jadwal-patrol-check', 'jadwal-5s5r', 'jadwal-meeting', 'jadwal-piket-on-call', 'jadwal-pembuatan-ik', 'kesiapan-apd', 'sample-monitoring', 'permit-to-work', 'checklist-5s5r', 'air-pendingin', 'pelumas', 'vibrasi', 'kontrol-material', 'realisasi-prediktif'] as $key) {
                            if (! str_contains($content, 'id="part-'.$key.'"')) {
                                return false;
                            }
                        }

                        return str_contains($content, 'LEMBAR PENGESAHAN')
                            && str_contains($content, 'ZHEJIANG #1')
                            && ! str_contains($content, 'k3-no-data')
                            && ! str_contains($content, 'data:image/png;base64');
                    })
                    ->where('content_styles', fn (string $styles): bool => str_contains($styles, '.pdm-v-pdm-input-sample-monitoring-pdf')
                        && ! str_contains($styles, '@page { size: A4 landscape'))
                    ->has('grid.rows')
                ),
            );
    }

    public function test_saved_sample_monitoring_data_reaches_the_document(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        PdmSampleMonitoring::factory()->create(['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'lokasi' => 'Gudang Sampel Poasia']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.laporan.document.edit', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('document', fn ($page) => $page->where('content', fn (string $content): bool => str_contains($content, 'Gudang Sampel Poasia'))));
    }

    public function test_the_edited_document_is_saved_and_can_be_regenerated(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post(route('pdm.laporan.document.store'), $period + ['format' => 'html', 'content_html' => '<div class="pdm-section"><p>Catatan edit manual</p></div>'])
            ->assertRedirect();

        $record = PdmDocumentRecord::query()->where('unit_id', $unit->id)->firstOrFail();
        $this->assertStringContainsString('Catatan edit manual', (string) $record->content_html);

        $this->actingAs($user)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertInertia(fn ($page) => $page->where('has_saved', true)->loadDeferredProps('document', fn ($page) => $page->where('content', '<div class="pdm-section"><p>Catatan edit manual</p></div>')));

        $this->actingAs($user)->post(route('pdm.laporan.document.regenerate'), $period)->assertRedirect();

        $this->assertStringContainsString('id="part-sample-monitoring"', (string) $record->fresh()->content_html);
    }

    public function test_the_pdf_merges_portrait_front_pages_with_landscape_tables(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.laporan.document.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'download' => 1]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $this->assertGreaterThan(10, $pages);
        $this->assertSame('P', $reader->getTemplateSize($reader->importPage(1))['orientation']);

        $orientations = collect(range(1, $pages))->map(fn (int $page): string => $reader->getTemplateSize($reader->importPage($page))['orientation'])->unique();
        $this->assertContains('L', $orientations->all());
    }

    public function test_a_role_without_pdm_write_cannot_save_the_document(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('pdm.laporan.document.store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'format' => 'html', 'content_html' => '<p>x</p>'])
            ->assertForbidden();
    }

    /** The "Isi Laporan" panel is gone (user, 2026-12-28); the forms keep their order in the document itself. */
    public function test_the_laporan_page_has_no_contents_panel_and_a_filled_form_still_reaches_the_document(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $this->actingAs($user)->post(route('pdm.input.forms.store', ['form' => 'checklist-patrol-check']), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => ['turbin' => [['item' => 'Bearing Turbo Charger', 'status' => 'OK']]],
            'uploads' => ['eviden' => [UploadedFile::fake()->image('patrol.jpg')]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('pdm.laporan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('pdm/laporan/index')->missing('contents'));

        $parts = collect(app(PdmDocumentBuilder::class)->build($unit, 8, 2026)['parts']);
        $keys = $parts->pluck('key')->all();
        $saved = $parts->pluck('saved', 'key');
        $this->assertTrue($saved['checklist-patrol-check']);
        $this->assertFalse($saved['patrol-check-pdm']);
        // Same order as the Input PdM menu: both patrol check forms follow Realisasi Prediktif.
        $this->assertSame(['realisasi-prediktif', 'patrol-check-pdm', 'checklist-patrol-check'], array_slice($keys, (int) array_search('realisasi-prediktif', $keys, true), 3));
    }

    public function test_the_patrol_check_forms_reach_the_document(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $this->actingAs($user)->post(route('pdm.input.forms.store', ['form' => 'patrol-check-pdm']), $period + [
            'rows' => ['checklist' => [['area' => 'Generator', 'item' => 'Getaran bearing uji', 'tidak' => '1', 'temuan' => 'Getaran DE tinggi']]],
            'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('patrol.jpg')]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('pdm.input.forms.store', ['form' => 'checklist-patrol-check']), $period + [
            'rows' => ['pendingin' => [['item' => 'Oil Cooler uji', 'status' => 'NOK', 'tindakan' => 'Ganti gasket cooler']]],
            'uploads' => ['eviden' => [UploadedFile::fake()->image('patrol.jpg')]],
        ])->assertSessionHasNoErrors();

        $props = [];
        $this->actingAs($user)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertInertia(function ($page) use (&$props): void {
                $page->loadDeferredProps('document', function ($page) use (&$props): void {
                    $props = $page->toArray()['props'];
                });
            });
        $content = $props['content'];

        $positions = array_map(fn (string $key): int|false => strpos($content, 'id="part-'.$key.'"'), ['realisasi-prediktif', 'patrol-check-pdm', 'checklist-patrol-check']);
        $this->assertNotContains(false, $positions);
        $this->assertSame(array_values(collect($positions)->sort()->all()), $positions, 'Patrol check forms follow Realisasi Prediktif');

        $this->assertStringContainsString('PATROL CHECK PREDICTIVE MAINTENANCE (PdM)', $content);
        $this->assertStringContainsString('Getaran DE tinggi', $content);
        $this->assertStringContainsString('Rekap Hasil Patrol', $content);
        $this->assertStringContainsString('Ganti gasket cooler', $content);
        $this->assertStringContainsString('RINGKASAN HASIL PATROLI', $content);
        // Daftar Isi lists both forms; the checklist section prints its own kop.
        $this->assertStringContainsString('- Patrol Check Predictive Maintenance (PdM)', $content);
        $this->assertStringContainsString('- Laporan Checklist Patrol Check PdM', $content);
        $this->assertStringContainsString('DOKUMEN/LAPORAN CHECKLIST PATROL CHECK PdM', $content);
        $this->assertStringContainsString('Ganti gasket cooler', (string) json_encode($props['grid']['rows']));
    }

    public function test_every_report_section_carries_the_pln_logo_left_and_the_mkp_logo_right(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Machine::factory()->forUnit($unit)->create();

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.laporan.document.edit', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]));

        $content = '';
        $response->assertInertia(function ($page) use (&$content): void {
            $page->loadDeferredProps('document', function ($page) use (&$content): void {
                $content = $page->toArray()['props']['content'];
            });
        });

        $sections = preg_split('/(?=<div class="pdm-section)/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $sections = array_values(array_filter($sections, fn (string $section): bool => str_starts_with($section, '<div class="pdm-section')));
        $this->assertGreaterThan(15, count($sections));

        foreach ($sections as $section) {
            preg_match('/id="([^"]+)"/', $section, $id);
            $pln = strpos($section, '/logo/sidebar-logo.png');
            $mkp = strpos($section, '/logo/mkp.jpg');

            $this->assertNotFalse($pln, "PLN logo missing in {$id[1]}");
            $this->assertNotFalse($mkp, "MKP logo missing in {$id[1]}");
            $this->assertLessThan($mkp, $pln, "PLN logo must be left of MKP in {$id[1]}");
        }
    }

    public function test_a_role_without_pdm_laporan_is_forbidden(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->get(route('pdm.laporan.index', ['unit_id' => $unit->id]))
            ->assertForbidden();
    }

    public function test_checked_cells_render_with_dominant_styles_in_laporan_pdm(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        // August 2026: day 1 is Saturday (red), day 3 is Monday (regular).
        PdmJadwalHarian::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'I. Harian',
            'is_category_header' => false,
            'no_urut' => '1',
            'kegiatan' => 'Pengukuran Vibrasi',
            'target' => 21,
            'rencana_count' => 21,
            'jadwal' => [1, 3],
            'sort_order' => 1,
        ]);

        PdmPermitToWork::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'uraian' => 'PTW Terbuka',
            'tanggal' => '2026-08-03',
            'status' => 'open',
        ]);
        PdmPermitToWork::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 2,
            'uraian' => 'PTW Selesai',
            'tanggal' => '2026-08-04',
            'status' => 'close',
        ]);

        $this->actingAs($user)->post(route('pdm.input.forms.store', ['form' => 'patrol-check-pdm']), $period + [
            'rows' => [
                'checklist' => [
                    ['area' => 'Mesin', 'item' => 'Cek sesuai', 'ya' => '1'],
                    ['area' => 'Generator', 'item' => 'Cek temuan', 'tidak' => '1'],
                ],
            ],
            'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('patrol.jpg')]],
        ])->assertSessionHasNoErrors();

        $data = app(PdmDocumentBuilder::class)->build($unit, 8, 2026);
        $html = app(PdmDocumentBuilder::class)->bodyHtml($data);
        $styles = app(PdmDocumentBuilder::class)->contentStyles($data);

        $this->assertStringContainsString('class="cell-check"', $html);
        $this->assertStringContainsString('class="cell-check-red"', $html);
        $this->assertStringContainsString('class="c cell-check-ok"', $html);
        $this->assertStringContainsString('class="c cell-check-no"', $html);
        $this->assertStringContainsString('class="c cell-check-warn"', $html);
        $this->assertStringContainsString('.cell-check', $styles);
        $this->assertStringContainsString('#bbf7d0', $styles);
        $this->assertStringContainsString('#86efac', $styles);
    }

    public function test_formulir_pdm_section_is_omitted_when_no_formulir_is_saved_in_the_month(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #1']);
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $otherMachine = Machine::factory()->forUnit($otherUnit)->create(['name' => 'MAK #9']);

        // Record in another month must be excluded.
        HarCombustionPressure::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => '2026-07-15',
            'measurements' => [],
            'visual_inspection' => 'Bulan sebelumnya tidak boleh tampil',
        ]);

        // Record in another unit must be excluded.
        HarVibration::query()->create([
            'unit_id' => $otherUnit->id,
            'machine_id' => $otherMachine->id,
            'test_date' => '2026-08-12',
            'measurements' => [],
            'conclusion_text' => 'Unit lain tidak boleh tampil',
        ]);

        $data = app(PdmDocumentBuilder::class)->build($unit, 8, 2026);
        $html = app(PdmDocumentBuilder::class)->bodyHtml($data);

        $this->assertStringNotContainsString('FORMULIR PdM PEMBANGKIT', $html);
        $this->assertStringNotContainsString('id="part-formulir-', $html);
        $this->assertStringNotContainsString('Bulan sebelumnya tidak boleh tampil', $html);
        $this->assertStringNotContainsString('Unit lain tidak boleh tampil', $html);
    }

    public function test_saved_formulir_pdm_sheets_appear_in_laporan_pdm_and_export_clean_pdf(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #2']);
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $otherMachine = Machine::factory()->forUnit($otherUnit)->create(['name' => 'MAK #8']);

        $sigPath = UploadedFile::fake()->image('ttd-manager.png', 100, 50)->store('signatures', 'public');
        $manager = Employee::factory()->forUnit($unit)->create([
            'name' => 'Manager Uji',
            'position' => 'Manager UL',
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $photoPath = UploadedFile::fake()->image('lube-sample.jpg', 120, 120)->store('har-lube-quality', 'public');

        $combustion = HarCombustionPressure::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => '2026-08-05',
            'cylinders_count' => 8,
            'measurements' => [
                ['cylinder' => 1, 'combustion_pressure' => '112', 'exhaust_temp' => '390', 'rack_position' => '18'],
            ],
            'visual_inspection' => 'Pembakaran silinder 1 stabil',
            'manager_ul_id' => $manager->id,
        ]);

        $vibration = HarVibration::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => '2026-08-10',
            'measurements' => [
                ['pos' => 1, 'point' => 'A1', 'v_max' => '2,10', 'v_min' => '1,90', 'v_avg' => '2,00', 'h_max' => '2,40', 'h_min' => '2,20', 'h_avg' => '2,30', 'notes' => 'Normal'],
            ],
            'conclusion_text' => 'Vibrasi MAK #2 dalam batas normal',
            'manager_ul_id' => $manager->id,
        ]);

        $lube = HarLubeQuality::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => '2026-08-14',
            'sample_point' => 'Sump Tank',
            'parameters' => [
                ['tanggal' => '14-Aug-26', 'tbn' => '24,10', 'water_content' => '850,00', 'keterangan' => 'Baik'],
            ],
            'analisa_text' => 'Hasil uji oli MAK #2 baik',
            'cba_text' => 'CBA Layak Operasi',
            'photo_path' => $photoPath,
            'manager_ul_id' => $manager->id,
        ]);

        // Records from another month / unit must be excluded.
        HarCombustionPressure::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => '2026-09-01',
            'measurements' => [],
            'visual_inspection' => 'Pembakaran bulan lain',
        ]);
        HarLubeQuality::query()->create([
            'unit_id' => $otherUnit->id,
            'machine_id' => $otherMachine->id,
            'test_date' => '2026-08-14',
            'parameters' => [],
            'analisa_text' => 'Pelumas unit lain',
        ]);

        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', function (string $content) use ($combustion, $vibration, $lube, $photoPath, $sigPath): bool {
                        return str_contains($content, 'VI.')
                            && str_contains($content, 'FORMULIR PdM PEMBANGKIT')
                            && str_contains($content, 'href="#part-formulir-combustion-pressure-'.$combustion->id.'"')
                            && str_contains($content, 'href="#part-formulir-vibration-'.$vibration->id.'"')
                            && str_contains($content, 'href="#part-formulir-lube-quality-'.$lube->id.'"')
                            && str_contains($content, 'id="part-formulir-combustion-pressure-'.$combustion->id.'"')
                            && str_contains($content, 'id="part-formulir-vibration-'.$vibration->id.'"')
                            && str_contains($content, 'id="part-formulir-lube-quality-'.$lube->id.'"')
                            && str_contains($content, 'Pembakaran silinder 1 stabil')
                            && str_contains($content, 'Vibrasi MAK #2 dalam batas normal')
                            && str_contains($content, '/images/har/vibration-diagram.png')
                            && str_contains($content, 'Hasil uji oli MAK #2 baik')
                            && str_contains($content, 'CBA Layak Operasi')
                            && str_contains($content, '/storage/'.$photoPath)
                            && ! str_contains($content, '/storage/'.$sigPath)
                            && str_contains($content, '/verifikasi-ttd/qr/fmcmb'.$combustion->id.'/')
                            && str_contains($content, '/verifikasi-ttd/qr/fmvib'.$vibration->id.'/')
                            && str_contains($content, '/verifikasi-ttd/qr/fmlub'.$lube->id.'/')
                            && str_contains($content, 'wf-sig-slot wf-sig-role-tl')
                            && str_contains($content, 'wf-sig-slot wf-sig-role-manager')
                            && ! str_contains($content, 'Pembakaran bulan lain')
                            && ! str_contains($content, 'Pelumas unit lain')
                            && ! str_contains($content, 'data:image/png;base64');
                    })
                    ->where('content_styles', fn (string $styles): bool => str_contains($styles, '.pdm-v-har-formulir-combustion-pressure-pdf')
                        && str_contains($styles, '.pdm-v-har-formulir-vibration-pdf')
                        && str_contains($styles, '.pdm-v-har-formulir-lube-quality-pdf')
                        && substr_count($styles, '@page {') === 1),
                ),
            );

        $pdfResponse = $this->actingAs($user)
            ->get(route('pdm.laporan.document.pdf', $period + ['download' => 1]));

        $pdfResponse->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $pdfResponse->getContent()));
        $this->assertGreaterThan(13, $pages);
    }

    public function test_checklist_5s5r_row_eviden_photo_renders_in_laporan_pdm_and_grid(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), $period + [
                'header' => ['nama_pembangkit' => $unit->name, 'tanggal' => '2026-12-22', 'waktu' => '10:29', 'pic_pdm' => 'Abdul'],
                'rows' => [
                    'ringkas' => [
                        ['item' => 'Area bebas barang tidak diperlukan', 'standar' => '1'],
                        ['item' => 'Alat rusak dipisahkan', 'standar' => '1', 'eviden' => 'blob:https://kit-sipp.id/fake-dead-link'],
                    ],
                ],
                'row_uploads' => [
                    'ringkas' => [
                        0 => ['eviden' => UploadedFile::fake()->image('eviden-5s5r.png', 180, 140)],
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', fn (string $content): bool => str_contains($content, 'class="cell-photo"')
                        && str_contains($content, '/media/public/pdm/checklist-5s5r/')
                        && ! str_contains($content, 'blob:')
                        && ! str_contains($content, 'data:image/png;base64'))
                    ->where('grid.rows', fn ($rows): bool => str_contains((string) json_encode($rows), 'Foto terlampir'))
                ),
            );

        $pdfResponse = $this->actingAs($user)
            ->get(route('pdm.laporan.document.pdf', $period + ['download' => 1]));

        $pdfResponse->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_laporan_pdm_uses_dompdf_safe_tables_for_vibrasi_pelumas_piket_and_ik(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];
        $points = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'D1', 'D2', 'E1', 'E2', 'F1', 'F2', 'G1', 'G2', 'G3'];

        for ($i = 1; $i <= 6; $i++) {
            $machine = Machine::factory()->forUnit($unit)->create(['name' => "MAK WUA #{$i}"]);
            $measurements = array_map(fn (string $point, int $idx): array => [
                'pos' => $idx + 1,
                'point' => $point,
                'v_max' => '2,40',
                'v_min' => '1,90',
                'v_avg' => '2,15',
                'h_max' => '3,00',
                'h_min' => '2,20',
                'h_avg' => '2,60',
                'notes' => '',
            ], $points, array_keys($points));

            HarVibration::query()->create([
                'unit_id' => $unit->id,
                'machine_id' => $machine->id,
                'test_date' => sprintf('2026-12-%02d', $i),
                'measurements' => $measurements,
                'conclusion_text' => "Kondisi MAK WUA #{$i} normal",
            ]);
        }

        $lubeMachine = Machine::query()->where('unit_id', $unit->id)->firstOrFail();
        HarLubeQuality::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $lubeMachine->id,
            'test_date' => '2026-12-08',
            'parameters' => [
                ['tanggal' => '2026-12-07', 'tbn' => '23,10', 'water_content' => '910,00'],
                ['tanggal' => '2026-12-08', 'tbn' => '22,80', 'water_content' => '920,00'],
            ],
            'rekomendasi_text' => 'Lanjutkan operasi',
        ]);

        PdmJadwalPiketOnCall::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'kategori' => 'TIM PDM',
            'no_urut' => 1,
            'nama' => 'MUHAMMAD MIFTAHUL JANNAH NASRUDIN PANJANG SEKALI',
            'no_hp' => '081234567890',
            'rencana' => [1, 5, 10],
            'realisasi' => [1, 5],
            'target' => 3,
        ]);

        $this->actingAs($user)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', function (string $content): bool {
                        $extractPart = function (string $id) use ($content): string {
                            $start = strpos($content, 'id="part-'.$id.'"');
                            if ($start === false) {
                                return '';
                            }
                            $next = strpos($content, '<div class="pdm-section', $start + 1);

                            return $next === false ? substr($content, $start) : substr($content, $start, $next - $start);
                        };

                        foreach (['vibrasi', 'pelumas', 'jadwal-piket-on-call', 'jadwal-5s5r', 'jadwal-meeting', 'realisasi-prediktif'] as $key) {
                            $part = $extractPart($key);
                            if ($part === '') {
                                return false;
                            }
                            preg_match_all('/<tbody[^>]*>(.*?)<\/tbody>/s', $part, $tbodies);
                            foreach ($tbodies[1] as $tbody) {
                                if (str_contains($tbody, 'rowspan=')) {
                                    return false;
                                }
                            }
                        }

                        $ikPart = $extractPart('jadwal-pembuatan-ik');

                        return str_contains($ikPart, 'colspan="15"')
                            && ! str_contains($content, 'data:image/png;base64');
                    })
                    ->where('grid.rows', fn ($rows): bool => str_contains((string) json_encode($rows), 'MAK WUA #6'))
                ),
            );

        $pdfResponse = $this->actingAs($user)
            ->get(route('pdm.laporan.document.pdf', $period + ['download' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $pdfResponse->getContent()));
        $this->assertGreaterThan(15, $pages);
        $orientations = collect(range(1, $pages))
            ->map(fn (int $p): string => $reader->getTemplateSize($reader->importPage($p))['orientation'])
            ->unique()
            ->all();
        $this->assertContains('P', $orientations);
        $this->assertContains('L', $orientations);
    }

    public function test_jadwal_harian_pdf_gives_nama_peralatan_wide_column_in_dompdf(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        [$view, $data] = app(JadwalHarianController::class)->pdfView($unit, 12, 2026);
        $html = view($view, $data)->render();

        $this->assertStringNotContainsString('<colgroup>', $html);
        $this->assertMatchesRegularExpression('/<th[^>]*style="[^"]*width:\s*23\.5%/i', $html);

        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->setPaper('a4', 'landscape');
        $columns = null;
        $dompdf->setCallbacks([
            [
                'event' => 'end_frame',
                'f' => function (Frame $frame) use (&$columns): void {
                    $node = $frame->get_node();
                    if ($columns === null && $frame instanceof Table && $node instanceof DOMElement && str_contains($node->getAttribute('class'), 'data-table')) {
                        $columns = $frame->get_cellmap()->get_columns();
                    }
                },
            ],
        ]);
        $dompdf->loadHtml($html);
        $dompdf->render();

        $this->assertIsArray($columns, 'Expected table.data-table in DomPDF render callback');
        $this->assertArrayHasKey(1, $columns);
        $namaColWidth = (float) ($columns[1]['used-width'] ?? $columns[1]['max-width'] ?? 0);
        $this->assertGreaterThanOrEqual(140.0, $namaColWidth, "Expected Nama Peralatan column >= 140pt, got {$namaColWidth}pt");
    }

    public function test_laporan_pdm_workflow_approval_refreshes_embedded_formulir_and_jadwal_qr_slots(): void
    {
        $ul = ServiceUnit::factory()->create();
        $unit = Unit::factory()->forServiceUnit($ul)->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #3']);

        $sigPath = UploadedFile::fake()->image('ttd-master.png', 100, 50)->store('signatures', 'public');

        $koordinator = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        Employee::factory()->forUnit($unit)->create([
            'user_id' => $koordinator->id,
            'name' => 'Koordinator PdM Uji',
            'position' => EmployeePosition::KoordinatorPdm->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $pl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        Employee::factory()->forUnit($unit)->create([
            'user_id' => $pl->id,
            'name' => 'Project Leader Uji',
            'position' => EmployeePosition::ProjectLeader->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);
        Employee::factory()->forUnit($unit)->create([
            'user_id' => $tl->id,
            'name' => 'TL Har Uji',
            'position' => EmployeePosition::TeamLeaderPemeliharaan->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $manager = $this->userWithRole(RoleName::ManagerUl, $ul);
        Employee::factory()->create([
            'unit_id' => null,
            'service_unit_id' => $ul->id,
            'user_id' => $manager->id,
            'name' => 'Manager UL Uji',
            'position' => EmployeePosition::ManagerUl->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $vibration = HarVibration::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => '2026-08-10',
            'measurements' => [
                ['pos' => 1, 'point' => 'A1', 'v_max' => '2,10', 'v_min' => '1,90', 'v_avg' => '2,00', 'h_max' => '2,40', 'h_min' => '2,20', 'h_avg' => '2,30', 'notes' => 'Normal'],
            ],
            'conclusion_text' => 'Vibrasi aman',
            'created_by' => $koordinator->id,
        ]);

        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $builder = app(PdmDocumentBuilder::class);
        $initialHtml = $builder->bodyHtml($builder->build($unit, 8, 2026));

        $this->actingAs($koordinator)->post(route('pdm.laporan.document.store'), [
            ...$period,
            'format' => 'html',
            'content_html' => $initialHtml,
        ])->assertRedirect();

        $record = PdmDocumentRecord::query()->where('unit_id', $unit->id)->where('month', 8)->where('year', 2026)->firstOrFail();
        $savedHtml = (string) $record->content_html;
        $this->assertStringNotContainsString('/storage/'.$sigPath, $savedHtml);
        $this->assertStringNotContainsString('data:image/png;base64', $savedHtml);
        $this->assertStringContainsString('/verifikasi-ttd/qr/fmvib'.$vibration->id.'/', $savedHtml);

        // Public verification page for creator auto-signature returns SAH & TERVERIFIKASI.
        $qrService = app(SignatureQrService::class);
        $verifyUrl = $qrService->verifyUrlForRef($qrService->formulirCreatorRef('vib', $vibration->id), $vibration->id);
        $this->get($verifyUrl)->assertOk()->assertSee('SAH & TERVERIFIKASI')->assertSee('Koordinator PdM Uji');

        // Draft: workflow slots contain no <img>.
        preg_match_all('/<div[^>]*class="[^"]*\bwf-sig-slot\b[^"]*wf-sig-role-(?:tl|manager)[^"]*"[^>]*>(.*?)<\/div>/s', $savedHtml, $draftSlots);
        $this->assertNotEmpty($draftSlots[1]);
        foreach ($draftSlots[1] as $slotInner) {
            $this->assertStringNotContainsString('<img', $slotInner);
        }

        // Advance workflow: submit -> verify -> approve -> ratify.
        $workflows = app(ReportWorkflowService::class);
        $wf = $workflows->submit($koordinator, ReportModule::Pdm, $unit, 8, 2026);
        $wf = $workflows->verify($pl, $wf);
        $wf = $workflows->approve($tl, $wf);
        $wf = $workflows->ratify($manager, $wf);

        $assertRoleHasQr = function (string $content, string $role, bool $expected): void {
            preg_match_all('/<div[^>]*class="[^"]*\bwf-sig-slot\b[^"]*wf-sig-role-'.$role.'\b[^"]*"[^>]*>(.*?)<\/div>/s', $content, $m);
            $this->assertNotEmpty($m[1], "Expected wf-sig-role-{$role} slot in content");
            foreach ($m[1] as $inner) {
                if ($expected) {
                    $this->assertStringContainsString('/verifikasi-ttd/qr/', $inner);
                } else {
                    $this->assertStringNotContainsString('<img', $inner);
                }
            }
        };

        $this->actingAs($koordinator)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', function (string $content) use ($assertRoleHasQr, $sigPath, $vibration): bool {
                        $this->assertStringNotContainsString('/storage/'.$sigPath, $content);
                        $this->assertStringContainsString('/verifikasi-ttd/qr/fmvib'.$vibration->id.'/', $content);
                        preg_match_all('/<div[^>]*class="[^"]*\bwf-sig-(?:slot|creator)\b[^"]*"[^>]*>(.*?)<\/div>/s', $content, $wfDivs);
                        $this->assertNotEmpty($wfDivs[1]);
                        foreach ($wfDivs[1] as $wfInner) {
                            $this->assertStringNotContainsString('data:image/png;base64', $wfInner);
                        }
                        foreach (['koordinator', 'project-leader', 'tl', 'manager'] as $role) {
                            $assertRoleHasQr($content, $role, true);
                        }

                        return true;
                    }),
                ),
            );

        $this->actingAs($koordinator)
            ->get(route('pdm.laporan.document.pdf', $period + ['download' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Rejecting clears all workflow QR slots while keeping the creator auto-signature intact.
        $wf->update(['status' => ReportStatus::Verifikasi]);
        $wf->steps()->where('sequence', 2)->update(['signed_by' => null, 'signed_at' => null]);
        $wf->steps()->where('sequence', 3)->update(['signed_by' => null, 'signed_at' => null]);
        $workflows->reject($tl, $wf->fresh('steps'), 'Perbaiki data vibrasi');

        $this->actingAs($koordinator)
            ->get(route('pdm.laporan.document.edit', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', function (string $content) use ($assertRoleHasQr, $vibration): bool {
                        $this->assertStringContainsString('/verifikasi-ttd/qr/fmvib'.$vibration->id.'/', $content);
                        foreach (['koordinator', 'project-leader', 'tl', 'manager'] as $role) {
                            $assertRoleHasQr($content, $role, false);
                        }

                        return true;
                    }),
                ),
            );
    }
}
