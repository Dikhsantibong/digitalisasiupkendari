<?php

namespace Tests\Feature\Operasi;

use App\Enums\BeritaAcaraType;
use App\Enums\EmployeePosition;
use App\Enums\FuelType;
use App\Enums\RoleName;
use App\Enums\StockItemType;
use App\Enums\TankFuelType;
use App\Models\DailyEngineReport;
use App\Models\DailyFeederReading;
use App\Models\DocumentRecord;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Models\Feeder;
use App\Models\FuelReceipt;
use App\Models\FuelTank;
use App\Models\LubricantReceipt;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\PhysicalStockTake;
use App\Models\ReportPeriod;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\BeritaAcaraBuilder;
use App\Services\Operasi\DocumentTemplateService;
use App\Services\Reports\SignatureQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class BeritaAcaraTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_the_fuel_document_computes_administrative_stock_and_variance(): void
    {
        $unit = Unit::factory()->create();
        $tank = FuelTank::factory()->forUnit($unit)->create(['fuel_type' => TankFuelType::Hsd]);
        $engine = Machine::factory()->forUnit($unit)->create(['fuel_type' => FuelType::HsdOnly]);

        $prev = ReportPeriod::factory()->forUnit($unit)->create(['month' => 7, 'year' => 2026]);
        $current = ReportPeriod::factory()->forUnit($unit)->create(['month' => 8, 'year' => 2026]);

        // Opening physical stock (previous period opname) = 1000 L.
        PhysicalStockTake::factory()->create([
            'unit_id' => $unit->id, 'report_period_id' => $prev->id,
            'item_type' => StockItemType::Fuel, 'tank_id' => $tank->id, 'physical_qty_liter' => 1000,
        ]);
        // Closing physical stock (current period opname) = 1500 L.
        PhysicalStockTake::factory()->create([
            'unit_id' => $unit->id, 'report_period_id' => $current->id,
            'item_type' => StockItemType::Fuel, 'tank_id' => $tank->id, 'physical_qty_liter' => 1500,
        ]);

        // Deliveries during the month = 500 L.
        FuelReceipt::factory()->create([
            'unit_id' => $unit->id, 'fuel_type' => TankFuelType::Hsd,
            'report_date' => '2026-08-05', 'volume_liter' => 500,
        ]);

        // Usage = 300 L (flow meter 0 -> 300 on day 1, factor defaults to 1).
        DailyEngineReport::factory()->forEngineOnDate($engine, '2026-07-31')->create([
            'flowmeter_hsd_stand_akhir' => 0,
        ]);
        DailyEngineReport::factory()->forEngineOnDate($engine, '2026-08-01')->create([
            'flowmeter_hsd_stand_akhir' => 300, 'flowmeter_hsd_tambah_liter' => 0,
        ]);

        $data = app(BeritaAcaraBuilder::class)->build($unit, BeritaAcaraType::Hsd, 8, 2026);

        $this->assertSame(1000.0, $data['persediaan_awal']);
        $this->assertSame(500.0, $data['penerimaan_total']);
        $this->assertSame(1500.0, $data['jumlah_stock']);   // A = awal + terima
        $this->assertSame(300.0, $data['pemakaian_total']);  // B
        $this->assertSame(1200.0, $data['administrasi']);    // D = A - B - C
        $this->assertSame(1500.0, $data['fisik_total']);     // E
        $this->assertSame(300.0, $data['selisih']);          // F = E - D
    }

    public function test_the_lubricant_document_lists_each_type_with_carryover(): void
    {
        $unit = Unit::factory()->create();
        $lubricant = LubricantType::factory()->forUnit($unit)->create();

        $prev = ReportPeriod::factory()->forUnit($unit)->create(['month' => 7, 'year' => 2026]);
        $current = ReportPeriod::factory()->forUnit($unit)->create(['month' => 8, 'year' => 2026]);

        PhysicalStockTake::factory()->create([
            'unit_id' => $unit->id, 'report_period_id' => $prev->id,
            'item_type' => StockItemType::Lubricant, 'tank_id' => null,
            'lubricant_type_id' => $lubricant->id, 'physical_qty_liter' => 50,
        ]);
        PhysicalStockTake::factory()->create([
            'unit_id' => $unit->id, 'report_period_id' => $current->id,
            'item_type' => StockItemType::Lubricant, 'tank_id' => null,
            'lubricant_type_id' => $lubricant->id, 'physical_qty_liter' => 60,
        ]);
        LubricantReceipt::factory()->create([
            'unit_id' => $unit->id, 'lubricant_type_id' => $lubricant->id,
            'report_date' => '2026-08-10', 'volume' => 20,
        ]);

        $data = app(BeritaAcaraBuilder::class)->build($unit, BeritaAcaraType::Pelumas, 8, 2026);

        $this->assertCount(1, $data['rows']);
        $row = $data['rows'][0];
        $this->assertSame(50.0, $row['awal']);
        $this->assertSame(20.0, $row['penerimaan']);
        $this->assertSame(70.0, $row['stock']);
        $this->assertSame(70.0, $row['administrasi']);
        $this->assertSame(60.0, $row['fisik_liter']);
        $this->assertSame(-10.0, $row['selisih']);
    }

    public function test_the_template_service_prefers_a_unit_override(): void
    {
        $unit = Unit::factory()->create();
        DocumentTemplate::query()->create([
            'type' => BeritaAcaraType::Hsd->value, 'unit_id' => $unit->id,
            'title' => 'Custom', 'document_number' => '999/KHUSUS',
        ]);

        $template = app(DocumentTemplateService::class)->resolve(BeritaAcaraType::Hsd, $unit);

        $this->assertSame('999/KHUSUS', $template->document_number);
    }

    public function test_a_role_without_permission_cannot_open_berita_acara(): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->get(route('operasi.pengusahaan.berita-acara.index'))
            ->assertForbidden();
    }

    public function test_the_pdf_endpoint_returns_a_pdf(): void
    {
        $unit = Unit::factory()->create();

        $response = $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $unit))
            ->get(route('operasi.pengusahaan.berita-acara.pdf', [
                'type' => BeritaAcaraType::Hsd->value,
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
            ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_saving_a_berita_acara_stores_the_edited_html(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($user)
            ->post(route('operasi.pengusahaan.berita-acara.store'), [
                'unit_id' => $unit->id,
                'type' => BeritaAcaraType::Hsd->value,
                'month' => 8,
                'year' => 2026,
                'format' => 'html',
                'content_html' => '<p>Konten hasil edit</p>',
            ])
            ->assertRedirect();

        $record = DocumentRecord::query()->where('unit_id', $unit->id)->firstOrFail();
        $this->assertSame(BeritaAcaraType::Hsd, $record->type);
        $this->assertSame('021/OPS/BA-HSD', $record->document_number);
        $this->assertStringContainsString('Konten hasil edit', (string) $record->content_html);
        $this->assertSame($user->id, $record->created_by);
        $this->assertIsArray($record->snapshot);
    }

    public function test_saving_twice_updates_the_same_record(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);
        $payload = [
            'unit_id' => $unit->id,
            'type' => BeritaAcaraType::Hsd->value,
            'month' => 8,
            'year' => 2026,
            'format' => 'html',
        ];

        $this->actingAs($user)->post(route('operasi.pengusahaan.berita-acara.store'), [...$payload, 'content_html' => '<p>Versi 1</p>'])->assertRedirect();
        $this->actingAs($user)->post(route('operasi.pengusahaan.berita-acara.store'), [...$payload, 'content_html' => '<p>Versi 2</p>'])->assertRedirect();

        $this->assertDatabaseCount('document_records', 1);
        $record = DocumentRecord::query()->firstOrFail();
        $this->assertStringContainsString('Versi 2', (string) $record->content_html);
    }

    public function test_saving_in_excel_mode_stores_the_grid(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($user)
            ->post(route('operasi.pengusahaan.berita-acara.store'), [
                'unit_id' => $unit->id,
                'type' => BeritaAcaraType::Hsd->value,
                'month' => 8,
                'year' => 2026,
                'format' => 'grid',
                'content_grid' => [
                    'cols' => 2,
                    'merges' => [],
                    'rows' => [[['t' => 'A'], ['t' => 'B']]],
                ],
            ])
            ->assertRedirect();

        $record = DocumentRecord::query()->where('unit_id', $unit->id)->firstOrFail();
        $this->assertSame('grid', $record->format);
        $this->assertIsArray($record->content_grid);
    }

    public function test_excel_mode_requires_a_grid(): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $unit))
            ->post(route('operasi.pengusahaan.berita-acara.store'), [
                'unit_id' => $unit->id,
                'type' => BeritaAcaraType::Hsd->value,
                'month' => 8,
                'year' => 2026,
                'format' => 'grid',
            ])
            ->assertSessionHasErrors('content_grid');
    }

    public function test_pdf_renders_from_the_saved_grid_in_excel_mode(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($user)->post(route('operasi.pengusahaan.berita-acara.store'), [
            'unit_id' => $unit->id,
            'type' => BeritaAcaraType::Hsd->value,
            'month' => 8,
            'year' => 2026,
            'format' => 'grid',
            'content_grid' => [
                'cols' => 2,
                'merges' => [[0, 0, 0, 1]],
                'rows' => [[['t' => 'JUDUL', 'b' => true, 'a' => 'c']], [['t' => 'x'], ['t' => '1', 'a' => 'r']]],
            ],
        ])->assertRedirect();

        $response = $this->actingAs($user)->get(route('operasi.pengusahaan.berita-acara.pdf', [
            'type' => BeritaAcaraType::Hsd->value,
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_reopening_a_saved_document_loads_the_edited_html(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($user)->post(route('operasi.pengusahaan.berita-acara.store'), [
            'unit_id' => $unit->id,
            'type' => BeritaAcaraType::Hsd->value,
            'month' => 8,
            'year' => 2026,
            'format' => 'html',
            'content_html' => '<p>Catatan khusus editan</p>',
        ])->assertRedirect();

        $this->actingAs($user)
            ->get(route('operasi.pengusahaan.berita-acara.show', [
                'type' => BeritaAcaraType::Hsd->value,
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/berita-acara/editor')
                ->where('has_saved', true)
                ->has('content_styles')
                ->where('content', fn ($html) => str_contains((string) $html, 'Catatan khusus editan')),
            );
    }

    public function test_a_berita_acara_cannot_be_saved_for_a_foreign_unit(): void
    {
        $ownUnit = Unit::factory()->create();
        $foreignUnit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $ownUnit))
            ->post(route('operasi.pengusahaan.berita-acara.store'), [
                'unit_id' => $foreignUnit->id,
                'type' => BeritaAcaraType::Hsd->value,
                'month' => 8,
                'year' => 2026,
                'format' => 'html',
                'content_html' => '<p>x</p>',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('document_records', 0);
    }

    public function test_the_feeder_document_computes_export_import_and_totals(): void
    {
        $unit = Unit::factory()->create();
        $feeder1 = Feeder::factory()->forUnit($unit)->create(['name' => 'FEEDER 1', 'sort_order' => 1]);
        $feeder2 = Feeder::factory()->forUnit($unit)->create(['name' => 'FEEDER 2', 'sort_order' => 2]);

        DailyFeederReading::factory()->create([
            'unit_id' => $unit->id,
            'feeder_id' => $feeder1->id,
            'report_date' => '2026-07-31',
            'stand_akhir' => 100,
        ]);
        DailyFeederReading::factory()->create([
            'unit_id' => $unit->id,
            'feeder_id' => $feeder1->id,
            'report_date' => '2026-08-31',
            'stand_akhir' => 250,
        ]);

        $data = app(BeritaAcaraBuilder::class)->build($unit, BeritaAcaraType::Feeder, 8, 2026);

        $this->assertTrue($data['is_feeder']);
        $this->assertCount(2, $data['feeder_rows']);
        $this->assertSame(100.0, $data['feeder_rows'][0]['export']['awal']);
        $this->assertSame(250.0, $data['feeder_rows'][0]['export']['akhir']);
        $this->assertSame(150.0, $data['feeder_rows'][0]['export']['hasil']);
        $this->assertSame(150.0, $data['totals']['jumlah_export']);
        $this->assertSame(0.0, $data['totals']['jumlah_import']);
        $this->assertSame(150.0, $data['totals']['total_unit']);
    }

    public function test_saving_a_feeder_berita_acara_stores_feeder_rows_and_attachments(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $feederRows = [
            [
                'feeder_id' => 1,
                'feeder_name' => 'KONDA',
                'export' => ['awal' => 10, 'akhir' => 20, 'f_kali' => 1, 'hasil' => 10],
                'import' => ['awal' => 0, 'akhir' => 0, 'f_kali' => 1, 'hasil' => 0],
                'keterangan' => 'Normal',
            ],
        ];

        $attachments = [
            [
                'id' => 'att_1',
                'url' => '/storage/berita-acara/attachments/test.jpg',
                'caption' => 'Foto kWh Meter Feeder KONDA',
            ],
        ];

        $this->actingAs($user)
            ->post(route('operasi.pengusahaan.berita-acara.store'), [
                'unit_id' => $unit->id,
                'type' => BeritaAcaraType::Feeder->value,
                'month' => 8,
                'year' => 2026,
                'format' => 'form',
                'form_data' => [
                    'feeder_rows' => $feederRows,
                    'totals' => ['jumlah_export' => 10, 'jumlah_import' => 0, 'total_unit' => 10],
                    'attachments' => $attachments,
                ],
            ])
            ->assertRedirect();

        $record = DocumentRecord::query()->where('unit_id', $unit->id)->firstOrFail();
        $this->assertSame(BeritaAcaraType::Feeder, $record->type);
        $this->assertEquals($feederRows, $record->snapshot['feeder_rows']);
        $this->assertEquals($attachments, $record->snapshot['attachments']);
        $this->assertStringContainsString('KONDA', (string) $record->content_html);
        $this->assertStringContainsString('Foto kWh Meter Feeder KONDA', (string) $record->content_html);
    }

    public function test_uploading_and_deleting_attachment(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $file = UploadedFile::fake()->image('kwh_meter.jpg');

        $response = $this->actingAs($user)
            ->post(route('operasi.pengusahaan.berita-acara.attachment.upload'), [
                'unit_id' => $unit->id,
                'file' => $file,
                'caption' => 'Dokumentasi Feeder',
            ])
            ->assertOk();

        $data = $response->json();
        $this->assertStringContainsString('berita-acara/attachments/', $data['url']);
        $this->assertSame('Dokumentasi Feeder', $data['caption']);
        Storage::disk('public')->assertExists($data['path']);

        // Delete attachment
        $this->actingAs($user)
            ->delete(route('operasi.pengusahaan.berita-acara.attachment.destroy'), [
                'path' => $data['path'],
            ])
            ->assertOk();

        Storage::disk('public')->assertMissing($data['path']);
    }

    public function test_pdf_generation_for_feeder_berita_acara(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $response = $this->actingAs($user)
            ->get(route('operasi.pengusahaan.berita-acara.pdf', [
                'type' => BeritaAcaraType::Feeder->value,
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
            ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_berita_acara_ba_fisik_and_tug_pdfs_render_verifiable_qr_signature_barcodes(): void
    {
        $serviceUnit = ServiceUnit::factory()->create(['name' => 'UL Test QR']);
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id, 'is_active' => true]);
        Machine::factory()->forUnit($unit)->create(['name' => 'CUMMINS #1', 'is_active' => true]);
        Employee::factory()->create([
            'unit_id' => null,
            'service_unit_id' => $serviceUnit->id,
            'name' => 'ANDI MANAGER',
            'position' => EmployeePosition::ManagerUl->value,
            'is_active' => true,
        ]);
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'BUDI TL OPERASI',
            'position' => EmployeePosition::TeamLeaderOperasi->value,
            'is_active' => true,
        ]);

        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);
        $builder = app(BeritaAcaraBuilder::class);
        $qr = app(SignatureQrService::class);

        foreach ([BeritaAcaraType::Hsd, BeritaAcaraType::Pelumas, BeritaAcaraType::Feeder] as $type) {
            $data = $builder->build($unit, $type, 12, 2026);
            $this->assertSame('qr', $data['signers']['manajer_mark']['mode']);
            $this->assertSame('qr', $data['signers']['tl_mark']['mode']);
            $this->assertStringStartsWith('data:image/png;base64,', (string) $data['signers']['manajer_mark']['qr']);
            $this->assertStringStartsWith('data:image/png;base64,', (string) $data['signers']['tl_mark']['qr']);

            $view = match ($type) {
                BeritaAcaraType::Hsd, BeritaAcaraType::Mfo => 'operasi.berita-acara.partials.bbm',
                BeritaAcaraType::Pelumas => 'operasi.berita-acara.partials.pelumas',
                BeritaAcaraType::Feeder => 'operasi.berita-acara.partials.feeder',
            };
            $html = view($view, ['data' => $data])->render();
            $this->assertStringContainsString('/verifikasi-ttd/bam'.$type->value.'u'.$unit->id.'p202612/', $html);
            $this->assertStringContainsString('/verifikasi-ttd/bat'.$type->value.'u'.$unit->id.'p202612/', $html);
            $this->assertStringContainsString('data:image/png;base64,', $html);

            $this->actingAs($user)
                ->get(route('operasi.pengusahaan.berita-acara.pdf', [
                    'type' => $type->value,
                    'unit_id' => $unit->id,
                    'month' => 12,
                    'year' => 2026,
                ]))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }

        // BA Pemeriksaan Fisik Pelumas & TUG 9 BBM PDFs also build cleanly with QR marks.
        $this->actingAs($user)
            ->get(route('operasi.pengusahaan.ba-fisik-pelumas.pdf', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($user)
            ->get(route('operasi.pengusahaan.tug-bbm.pdf', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'all' => 1,
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Public QR verification URLs confirm authenticity without authentication; wrong token fails.
        foreach (['hsd', 'fisik', 'tugbbm'] as $docKey) {
            $managerUrl = $qr->verifyUrlForBeritaAcara('manager', $docKey, $unit->id, 2026, 12);
            $tlUrl = $qr->verifyUrlForBeritaAcara('tl', $docKey, $unit->id, 2026, 12);

            $this->get($managerUrl)->assertOk()->assertSee('SAH & TERVERIFIKASI')->assertSee('ANDI MANAGER');
            $this->get($tlUrl)->assertOk()->assertSee('SAH & TERVERIFIKASI')->assertSee('BUDI TL OPERASI');

            $ref = $qr->beritaAcaraRef('manager', $docKey, $unit->id, 2026, 12);
            $this->get(route('signature.verify', ['ref' => $ref, 'token' => '0000000000000000']))
                ->assertOk()
                ->assertSee('TIDAK VALID');
        }
    }

    // BA Pengiriman/Transaksi Energi Listrik (user, 2026-12-22)

    public function test_the_energy_transaction_document_takes_the_kwh_out_stands_of_the_month_per_mesin(): void
    {
        $serviceUnit = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $unit = Unit::factory()->create(['name' => 'PLTD Langara', 'service_unit_id' => $serviceUnit->id]);
        $man = Machine::factory()->forUnit($unit)->create(['name' => 'MAN #2', 'merk' => 'MAN #2', 'kwh_faktor_kali_produksi' => 200, 'is_active' => true]);
        $cat = Machine::factory()->forUnit($unit)->create(['name' => 'CATERPILLAR', 'merk' => 'CATERPILLAR', 'kwh_faktor_kali_produksi' => 1, 'is_active' => true]);

        // Stand at the start of November (= the October closing stand) and the start of December.
        DailyEngineReport::factory()->forEngineOnDate($man, '2026-10-31')->create(['kwh_produksi_stand_akhir' => 52284.5, 'kwh_pakai_sendiri_stand_akhir' => 100]);
        DailyEngineReport::factory()->forEngineOnDate($man, '2026-11-30')->create(['kwh_produksi_stand_akhir' => 52362.9, 'kwh_pakai_sendiri_stand_akhir' => 140]);
        DailyEngineReport::factory()->forEngineOnDate($cat, '2026-10-31')->create(['kwh_produksi_stand_akhir' => 5296540, 'kwh_pakai_sendiri_stand_akhir' => 0]);
        DailyEngineReport::factory()->forEngineOnDate($cat, '2026-11-30')->create(['kwh_produksi_stand_akhir' => 5296711, 'kwh_pakai_sendiri_stand_akhir' => 0]);

        $data = app(BeritaAcaraBuilder::class)->build($unit, BeritaAcaraType::TransaksiEnergi, 11, 2026);

        $this->assertTrue($data['is_transaksi_energi']);
        $this->assertSame('BERITA ACARA PENGIRIMAN/TRANSAKSI ENERGI LISTRIK', $data['document']['title']);
        $this->assertSame('02', $data['document']['revision']);
        $this->assertSame(['bulan' => 'NOVEMBER 2026', 'pencatatan' => '01 NOVEMBER 2026 - 01 DESEMBER 2026', 'jam' => '10:00'], $data['periode']);
        $this->assertSame('Langara, 1 Desember 2026', $data['print_place_date']);
        $this->assertSame(['PLTD LANGARA', 'UL PLTD WUA WUA'], [$data['pihak']['pembangkit'], $data['pihak']['ul']]);

        $byMerk = collect($data['energi_rows'])->keyBy('merk');
        $this->assertSame(['CATERPILLAR', '1'], [$byMerk['CATERPILLAR']['merk'], $byMerk['CATERPILLAR']['unit']]);
        $this->assertSame(['MAN', '2'], [$byMerk['MAN']['merk'], $byMerk['MAN']['unit']]);
        $this->assertSame(52284.5, $byMerk['MAN']['kwh_out']['awal']);
        $this->assertSame(52362.9, $byMerk['MAN']['kwh_out']['akhir']);
        $this->assertSame(200.0, $byMerk['MAN']['kwh_out']['f_kali']);
        $this->assertSame(15680.0, $byMerk['MAN']['kwh_out']['hasil']);
        $this->assertSame(171.0, $byMerk['CATERPILLAR']['kwh_out']['hasil']);
        // Not recorded in the system: left for the user.
        $this->assertSame(['awal' => null, 'akhir' => null, 'f_kali' => null, 'hasil' => null], $byMerk['MAN']['kvarh_out']);
        $this->assertSame(['awal' => null, 'akhir' => null, 'f_kali' => null, 'hasil' => null], $byMerk['MAN']['kwh_in']);

        $this->assertSame(40.0, $data['energi_ps']);
        $this->assertSame(
            ['kwh_out' => 15851.0, 'kvarh_out' => 0.0, 'kwh_in' => 0.0, 'kvarh_in' => 0.0, 'kwh_ps' => 40.0, 'nett' => 15811.0],
            $data['energi_totals'],
        );
    }

    public function test_saving_an_energy_transaction_recomputes_the_meter_transaksi_and_prints_the_form(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Langara']);
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);
        $reading = fn (?float $awal, ?float $akhir, ?float $kali, ?float $hasil): array => ['awal' => $awal, 'akhir' => $akhir, 'f_kali' => $kali, 'hasil' => $hasil];

        $this->actingAs($user)
            ->post(route('operasi.pengusahaan.berita-acara.store'), [
                'unit_id' => $unit->id,
                'type' => BeritaAcaraType::TransaksiEnergi->value,
                'month' => 11,
                'year' => 2026,
                'format' => 'form',
                'form_data' => [
                    'energi_rows' => [[
                        'merk' => 'MITSUBISHI',
                        'unit' => '1',
                        // A tampered hasil is recomputed: (7537.124 − 6960.38) × 1000.
                        'kwh_out' => $reading(6960.38, 7537.124, 1000, 1),
                        'kvarh_out' => $reading(10, 30, null, null),
                        'kwh_in' => $reading(5, 7, 1, null),
                        'kvarh_in' => $reading(null, null, null, 99),
                    ]],
                    'energi_ps' => 500,
                    'energi_totals' => ['kwh_out' => 1, 'nett' => 1],
                    'pihak' => ['pln_unit' => 'ULP BENU BENUA', 'pln_nama' => 'BONIFACIUS', 'pln_jabatan' => 'MANAGER'],
                    'catatan' => 'KWH Meter MAN #1 dilakukan penggantian baru',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $record = DocumentRecord::query()->where('unit_id', $unit->id)->firstOrFail();
        $this->assertSame(BeritaAcaraType::TransaksiEnergi, $record->type);
        // Stored as JSON: whole numbers come back as int.
        $row = $record->snapshot['energi_rows'][0];
        $this->assertEquals(576744, $row['kwh_out']['hasil']);
        $this->assertEquals(20, $row['kvarh_out']['hasil']);
        $this->assertEquals(2, $row['kwh_in']['hasil']);
        $this->assertNull($row['kvarh_in']['hasil']);
        $this->assertEquals(
            ['kwh_out' => 576744.0, 'kvarh_out' => 20.0, 'kwh_in' => 2.0, 'kvarh_in' => 0.0, 'kwh_ps' => 500.0, 'nett' => 576242.0],
            $record->snapshot['energi_totals'],
        );

        $html = (string) $record->content_html;
        foreach (['BERITA ACARA PENGIRIMAN/TRANSAKSI ENERGI LISTRIK', 'SMT-FM-KIT-01.09', 'PERIODE PENCATATAN 01 NOVEMBER 2026 - 01 DESEMBER 2026', 'PENCATATAN PKL 10:00 WITA', 'MITSUBISHI', 'kVarh In (Import)', '576.744,0', 'Total kWh (NETT)', '576.242,0', 'ULP BENU BENUA', 'BONIFACIUS', 'KWH Meter MAN #1 dilakukan penggantian baru'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $this->actingAs($user)
            ->get(route('operasi.pengusahaan.berita-acara.show', ['type' => 'transaksi-energi', 'unit_id' => $unit->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/berita-acara/editor')
                ->where('type.label', 'BA Transaksi Energi')
                ->where('has_saved', true)
                ->where('form_data.energi_rows.0.merk', 'MITSUBISHI')
                ->where('form_data.pihak.pln_nama', 'BONIFACIUS'));
    }

    public function test_the_energy_transaction_is_listed_and_prints_with_verifiable_signatures(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id]);
        Machine::factory()->forUnit($unit)->create(['name' => 'CUMMINS #1', 'is_active' => true]);
        Employee::factory()->create(['service_unit_id' => $serviceUnit->id, 'name' => 'ANDI MANAGER', 'position' => EmployeePosition::ManagerUl->value, 'is_active' => true]);
        Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'BUDI TL OPERASI', 'position' => EmployeePosition::TeamLeaderOperasi->value, 'is_active' => true]);
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($user)
            ->get(route('operasi.pengusahaan.berita-acara.index', ['unit_id' => $unit->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('types', fn ($types): bool => collect($types)->contains(fn (array $type): bool => $type['value'] === 'transaksi-energi' && $type['label'] === 'BA Transaksi Energi')));

        $data = app(BeritaAcaraBuilder::class)->build($unit, BeritaAcaraType::TransaksiEnergi, 12, 2026);
        $html = view('operasi.berita-acara.partials.transaksi-energi', ['data' => $data])->render();
        $this->assertStringContainsString('/verifikasi-ttd/bamtransaksienergiu'.$unit->id.'p202612/', $html);
        $this->assertStringContainsString('/verifikasi-ttd/battransaksienergiu'.$unit->id.'p202612/', $html);
        $this->assertStringContainsString('CUMMINS', $html);

        $this->actingAs($user)
            ->get(route('operasi.pengusahaan.berita-acara.pdf', ['type' => 'transaksi-energi', 'unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $qr = app(SignatureQrService::class);
        $this->get($qr->verifyUrlForBeritaAcara('manager', 'transaksi-energi', $unit->id, 2026, 12))
            ->assertOk()
            ->assertSee('SAH & TERVERIFIKASI')
            ->assertSee('Berita Acara Transaksi Energi')
            ->assertSee('ANDI MANAGER');
    }

    public function test_only_the_energy_transaction_template_starts_at_revision_02(): void
    {
        $unit = Unit::factory()->create();
        $templates = app(DocumentTemplateService::class);

        $energy = $templates->resolve(BeritaAcaraType::TransaksiEnergi, $unit);
        $this->assertSame(['025/OPS/BA-TRANSAKSI-ENERGI', '02', '2023-01-20'], [$energy->document_number, $energy->revision, $energy->revision_date?->toDateString()]);

        $feeder = $templates->resolve(BeritaAcaraType::Feeder, $unit);
        $this->assertSame(['00', null], [$feeder->revision, $feeder->revision_date]);
    }
}
