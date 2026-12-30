<?php

namespace Tests\Feature\FuelFacility;

use App\Enums\FuelReceiptTransportMode;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Models\Employee;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\FuelTank;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PenerimaanBbmTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $otherUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
        $this->otherUnit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Wua-Wua']);
    }

    public function test_authorized_roles_can_open_page_and_unauthorized_or_cross_unit_are_refused(): void
    {
        FuelTank::factory()->forUnit($this->unit)->create(['name' => 'LFO 2', 'is_active' => true]);

        foreach ([RoleName::KoordinatorFuelFacility, RoleName::ProjectLeaderOperasi, RoleName::AkunUnit, RoleName::SuperAdmin] as $role) {
            $user = $role->scope()->value === 'global'
                ? $this->userWithRole($role)
                : $this->userWithRole($role, $this->unit);

            $this->actingAs($user)
                ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                    'unit_id' => $role === RoleName::SuperAdmin ? $this->unit->id : $this->otherUnit->id,
                    'month' => 12,
                    'year' => 2026,
                ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('fuel-facility/input/penerimaan-bbm/index')
                    ->where('filters.unit_id', $this->unit->id)
                    ->where('options.tanks.0', 'LFO 2')
                    ->where('can_write', true));
        }

        foreach ([RoleName::Operator, RoleName::KoordinatorOperasi, RoleName::KoordinatorLogistik] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('fuel-facility.input.penerimaan-bbm.index'))->assertForbidden();
            $this->actingAs($user)->post(route('fuel-facility.input.penerimaan-bbm.store'), [
                'unit_id' => $this->unit->id,
                'transport_mode' => 'mobil',
                'tanggal' => '2026-12-07',
            ])->assertForbidden();
        }

        // Cross-unit mutation and PDF access must be blocked.
        $otherReceipt = FuelFacilityBbmReceipt::factory()->forUnit($this->otherUnit)->create([
            'tanggal' => '2026-12-07',
        ]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        $this->actingAs($koordinator)->post(route('fuel-facility.input.penerimaan-bbm.store'), [
            'unit_id' => $this->otherUnit->id,
            'transport_mode' => 'mobil',
            'tanggal' => '2026-12-07',
        ])->assertForbidden();

        $this->actingAs($koordinator)->put(route('fuel-facility.input.penerimaan-bbm.update', $otherReceipt), [
            'unit_id' => $this->otherUnit->id,
            'transport_mode' => 'mobil',
            'tanggal' => '2026-12-07',
        ])->assertForbidden();

        $this->actingAs($koordinator)->delete(route('fuel-facility.input.penerimaan-bbm.destroy', $otherReceipt))
            ->assertForbidden();

        $this->actingAs($koordinator)->get(route('fuel-facility.input.penerimaan-bbm.pdf', $otherReceipt))
            ->assertForbidden();

        // View-only account without write permission is blocked from mutations.
        $viewerRole = Role::query()->create([
            'name' => 'ff_viewer',
            'display_name' => 'Fuel Facility Viewer',
            'scope' => RoleScope::Unit,
        ]);
        $viewPerm = Permission::query()->where('name', PermissionName::FuelFacilityInputView->value)->sole();
        $viewerRole->permissions()->attach($viewPerm->id);
        $viewer = $this->userWithRole(RoleName::Operator, $this->unit);
        $viewer->roleAssignments()->delete();
        $viewer->assignRole($viewerRole, $this->unit);
        $viewer = $viewer->fresh();
        $this->actingAs($viewer)->get(route('fuel-facility.input.penerimaan-bbm.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can_write', false));
        $this->actingAs($viewer)->post(route('fuel-facility.input.penerimaan-bbm.store'), [
            'unit_id' => $this->unit->id,
            'transport_mode' => 'mobil',
            'tanggal' => '2026-12-07',
        ])->assertForbidden();
    }

    public function test_mobil_transportir_receipt_crud_pdf_and_public_qr_verification(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $koordinator->id,
            'name' => 'Rizki Fuel Facility',
            'position' => 'Koordinator Fuel Facility',
            'is_active' => true,
        ]);

        $response = $this->actingAs($koordinator)->post(route('fuel-facility.input.penerimaan-bbm.store'), [
            'unit_id' => $this->unit->id,
            'transport_mode' => 'mobil',
            'tanggal' => '2026-12-07',
            'no_dokumen' => 'FMKD-309-4.1.3.c.d.a.001',
            'revisi' => '-',
            'tanggal_dokumen' => '-',
            'halaman' => '1',
            'no_delivery_order' => '8147 416 220',
            'volume_angkut' => '10.000 KL',
            'kode_gudang' => '8014',
            'tanki_storage' => 'LFO 2',
            'transportir' => 'PT. ANS JAYA ENERGI',
            'keterlambatan' => '-',
            'temperatur' => '29',
            'density' => '0.845',
            'lokasi_ttd' => 'KENDARI',
            'tanggal_ttd' => '2026-12-07',
            'nama_transportir' => 'SUTARYANTO',
            'nama_petugas_penerima' => 'RISKI',
            'details' => [
                'jam_keluar_depot' => '08.58',
                'jam_masuk_pltd' => '09.17',
                'no_pol_transportir' => 'DT. 9872 LE',
                'no_segel' => '90977, 978, 979, 980, 90981',
                'kompartemen' => [
                    [
                        'kondisi_segel' => 'normal',
                        'sounding_depot' => '133,8',
                        'sounding_pltd' => '134',
                        'mutu_bbm' => 'normal',
                        'flowmeter_sebelum' => '100',
                        'flowmeter_sesudah' => '5100',
                        'kondisi_tangki' => 'kosong',
                    ],
                    [
                        'kondisi_segel' => 'normal',
                        'sounding_depot' => '133,2',
                        'sounding_pltd' => '133,1',
                        'mutu_bbm' => 'normal',
                        'flowmeter_sebelum' => '',
                        'flowmeter_sesudah' => '',
                        'kondisi_tangki' => 'kosong',
                    ],
                    [],
                ],
            ],
        ]);

        $receipt = FuelFacilityBbmReceipt::query()->sole();
        $response->assertRedirect(route('fuel-facility.input.penerimaan-bbm.index', [
            'unit_id' => $this->unit->id,
            'month' => 12,
            'year' => 2026,
            'edit' => $receipt->id,
        ]));

        $this->assertSame(FuelReceiptTransportMode::Mobil, $receipt->transport_mode);
        $this->assertSame('DT. 9872 LE', $receipt->details['no_pol_transportir']);
        $this->assertSame('133,8', $receipt->details['kompartemen'][0]['sounding_depot']);
        $this->assertSame('kosong', $receipt->details['kompartemen'][1]['kondisi_tangki']);
        $this->assertDatabaseHas('activity_logs', [
            'unit_id' => $this->unit->id,
            'subject_type' => FuelFacilityBbmReceipt::class,
            'subject_id' => $receipt->id,
        ]);

        // Index returns petugas_qr & petugas_verify_url for bottom-right TTD Barcode.
        $verifyUrl = null;
        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$verifyUrl): void {
                $props = $page->toArray()['props'];
                $row = $props['receipts'][0];
                $verifyUrl = $row['petugas_verify_url'];
                $this->assertStringStartsWith('data:image/png;base64,', $row['petugas_qr']);
                $this->assertNotEmpty($verifyUrl);
            });

        // Public TTD Barcode verification works without auth; tampered token is rejected.
        $this->app['auth']->forgetGuards();
        $this->get($verifyUrl)
            ->assertOk()
            ->assertSee('SAH &amp; TERVERIFIKASI', false)
            ->assertSee('RISKI')
            ->assertSee('PLTD Poasia');

        $tamperedUrl = preg_replace('/\/[a-f0-9]+$/', '/0000000000000000', (string) $verifyUrl);
        $this->get($tamperedUrl)
            ->assertOk()
            ->assertSee('TIDAK VALID');

        // PDF renders cleanly for A4 portrait.
        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.pdf', $receipt))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Update & Delete.
        $this->actingAs($koordinator)->put(route('fuel-facility.input.penerimaan-bbm.update', $receipt), [
            'unit_id' => $this->unit->id,
            'transport_mode' => 'mobil',
            'tanggal' => '2026-12-07',
            'volume_angkut' => '12.000 KL',
            'nama_petugas_penerima' => 'RISKI UPDATED',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('12.000 KL', $receipt->fresh()->volume_angkut);
        $this->assertSame('RISKI UPDATED', $receipt->fresh()->nama_petugas_penerima);

        $this->actingAs($koordinator)->delete(route('fuel-facility.input.penerimaan-bbm.destroy', $receipt))
            ->assertRedirect();
        $this->assertDatabaseCount('fuel_facility_bbm_receipts', 0);
    }

    public function test_kapal_pengangkut_receipt_and_mode_filtering(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->mobil()->create([
            'tanggal' => '2026-12-05',
        ]);

        $this->actingAs($koordinator)->post(route('fuel-facility.input.penerimaan-bbm.store'), [
            'unit_id' => $this->unit->id,
            'transport_mode' => 'kapal',
            'tanggal' => '2026-12-07',
            'no_delivery_order' => 'DO-KAPAL-01',
            'volume_angkut' => '500 KL',
            'kode_gudang' => '8014',
            'temperatur' => '30',
            'density' => '0.842',
            'nama_transportir' => 'CAPT. BUDI',
            'nama_petugas_penerima' => 'ANDIEDY',
            'details' => [
                'tanggal_datang' => '07/12/2026 07.00',
                'tanggal_keluar' => '07/12/2026 16.00',
                'no_bl' => 'BL-9988/2026',
                'kompartemen' => [
                    [
                        'portside_mm' => '1250',
                        'portside_status' => 'sesuai',
                        'starboard_mm' => '1245',
                        'starboard_status' => 'sesuai',
                        'bunker_sebelum' => '100',
                        'bunker_sesudah' => '45',
                        'mutu_bbm' => 'normal',
                        'flowmeter_sebelum' => '10000',
                        'flowmeter_sesudah' => '510000',
                        'kondisi_tangki' => 'kosong',
                    ],
                    [],
                    [],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $kapalReceipt = FuelFacilityBbmReceipt::query()
            ->where('transport_mode', FuelReceiptTransportMode::Kapal)
            ->sole();

        $this->assertSame('FMKD-309-4.1.3.c.d.a.002', $kapalReceipt->no_dokumen);
        $this->assertSame('BL-9988/2026', $kapalReceipt->details['no_bl']);
        $this->assertSame('sesuai', $kapalReceipt->details['kompartemen'][0]['portside_status']);

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'mode' => 'kapal',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total', 2)
                ->where('summary.mobil', 1)
                ->where('summary.kapal', 1)
                ->has('receipts', 1)
                ->where('receipts.0.id', $kapalReceipt->id));

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.pdf', $kapalReceipt))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_validation_rejects_invalid_mode_and_checklist_values(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        $this->actingAs($koordinator)->post(route('fuel-facility.input.penerimaan-bbm.store'), [
            'unit_id' => $this->unit->id,
            'transport_mode' => 'pesawat',
            'tanggal' => '',
            'details' => [
                'kompartemen' => [
                    ['kondisi_segel' => 'invalid-status'],
                ],
            ],
        ])->assertSessionHasErrors([
            'transport_mode',
            'tanggal',
            'details.kompartemen.0.kondisi_segel',
        ]);
    }

    public function test_rekap_bbm_auto_populates_chronologically_from_mobil_and_kapal_and_renders_landscape_pdf(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        $mobil = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->mobil()->create([
            'tanggal' => '2026-12-07',
            'transportir' => 'PT. ANS JAYA ENERGI',
            'no_delivery_order' => '8147 416 220',
            'volume_angkut' => '10.000 KL',
            'nama_petugas_penerima' => 'RISKI',
            'details' => [
                'jam_keluar_depot' => '08.58',
                'jam_masuk_pltd' => '09.17',
                'no_pol_transportir' => 'DT. 9872 LE',
                'kompartemen' => [],
            ],
        ]);

        $kapal = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->kapal()->create([
            'tanggal' => '2026-12-03',
            'transportir' => 'MT. SAMUDRA',
            'no_delivery_order' => 'DO-KPL-99',
            'volume_angkut' => '500.000 LITER',
            'nama_petugas_penerima' => 'ANDIEDY',
            'details' => [
                'tanggal_datang' => '03/12 07.00',
                'tanggal_keluar' => '03/12 15.00',
                'no_bl' => 'BL-007',
                'kompartemen' => [],
            ],
        ]);

        // Unrelated unit record must not appear in this unit's Rekap.
        FuelFacilityBbmReceipt::factory()->forUnit($this->otherUnit)->mobil()->create([
            'tanggal' => '2026-12-04',
        ]);

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'tab' => 'rekap',
            ]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($kapal, $mobil): void {
                $page->where('filters.tab', 'rekap')
                    ->where('rekap.document_number', 'FMKD-309-4.1.3.c.d.a.003')
                    ->has('rekap.rows', 2);

                $rows = $page->toArray()['props']['rekap']['rows'];

                // Chronological order: day 3 (Kapal) first, day 7 (Mobil) second.
                $this->assertSame($kapal->id, $rows[0]['id']);
                $this->assertSame('PLTD Poasia', $rows[0]['unit']);
                $this->assertSame('MT. SAMUDRA', $rows[0]['transportir_laut']);
                $this->assertSame('', $rows[0]['transportir']);
                $this->assertSame('', $rows[0]['no_polisi']);
                $this->assertSame('DO-KPL-99 / BL-007', $rows[0]['no_do_bl']);
                $this->assertSame('03/12 07.00', $rows[0]['jam']);
                $this->assertSame('ANDIEDY', $rows[0]['penerima_nama']);
                $this->assertStringStartsWith('data:image/png;base64,', $rows[0]['penerima_qr']);
                $this->assertSame('500.000 LITER', $rows[0]['volume_liter']);

                $this->assertSame($mobil->id, $rows[1]['id']);
                $this->assertSame('', $rows[1]['transportir_laut']);
                $this->assertSame('PT. ANS JAYA ENERGI', $rows[1]['transportir']);
                $this->assertSame('DT. 9872 LE', $rows[1]['no_polisi']);
                $this->assertSame('8147 416 220', $rows[1]['no_do_bl']);
                $this->assertSame('09.17', $rows[1]['jam']);
                $this->assertSame('RISKI', $rows[1]['penerima_nama']);
                $this->assertStringStartsWith('data:image/png;base64,', $rows[1]['penerima_qr']);
                $this->assertSame('10.000 KL', $rows[1]['volume_liter']);
            });

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.rekap-pdf', [
                'unit_id' => $this->otherUnit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        foreach ([RoleName::Operator, RoleName::KoordinatorOperasi] as $role) {
            $unauthorized = $this->userWithRole($role, $this->unit);
            $this->actingAs($unauthorized)
                ->get(route('fuel-facility.input.penerimaan-bbm.rekap-pdf'))
                ->assertForbidden();
        }
    }

    public function test_time_sort_and_date_range_filter_sync_with_rekap_and_pdf_export(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        $d2 = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->mobil()->create([
            'tanggal' => '2026-12-02',
            'no_delivery_order' => 'DO-02',
        ]);
        $d10 = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->kapal()->create([
            'tanggal' => '2026-12-10',
            'no_delivery_order' => 'DO-10',
        ]);
        $d20 = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->mobil()->create([
            'tanggal' => '2026-12-20',
            'no_delivery_order' => 'DO-20',
        ]);

        // Default sort is asc (oldest → newest) across both Daftar Formulir and Rekap.
        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', 'asc')
                ->where('receipts.0.id', $d2->id)
                ->where('receipts.1.id', $d10->id)
                ->where('receipts.2.id', $d20->id)
                ->where('rekap.rows.0.id', $d2->id)
                ->where('rekap.rows.1.id', $d10->id)
                ->where('rekap.rows.2.id', $d20->id));

        // Explicit sort=desc orders newest → oldest across both tabs.
        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'sort' => 'desc',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', 'desc')
                ->where('receipts.0.id', $d20->id)
                ->where('receipts.1.id', $d10->id)
                ->where('receipts.2.id', $d2->id)
                ->where('rekap.rows.0.id', $d20->id)
                ->where('rekap.rows.1.id', $d10->id)
                ->where('rekap.rows.2.id', $d2->id));

        // Date-range filter (even reversed) narrows receipts, rekap.rows, and summary.
        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'date_from' => '2026-12-15',
                'date_to' => '2026-12-05',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '2026-12-05')
                ->where('filters.date_to', '2026-12-15')
                ->where('summary.total', 1)
                ->where('summary.kapal', 1)
                ->where('summary.mobil', 0)
                ->has('receipts', 1)
                ->where('receipts.0.id', $d10->id)
                ->has('rekap.rows', 1)
                ->where('rekap.rows.0.id', $d10->id));

        // Verify rekapPdf() passes the exact filtered & sorted rows (and filter note) to the Blade PDF view.
        $captured = [];
        $fakePdf = Mockery::mock(DomPdf::class);
        $fakePdf->shouldReceive('setPaper')->twice()->andReturnSelf();
        $fakePdf->shouldReceive('output')->twice()->andReturn('%PDF-FAKE');

        Pdf::shouldReceive('loadView')
            ->twice()
            ->andReturnUsing(function (string $view, array $data) use (&$captured, $fakePdf) {
                $captured[] = ['view' => $view, 'data' => $data];

                return $fakePdf;
            });

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.rekap-pdf', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'date_from' => '2026-12-05',
                'date_to' => '2026-12-25',
                'sort' => 'desc',
            ]))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename="rekap-penerimaan-bbm-2026-12-05_sd_2026-12-25.pdf"');

        $this->assertSame('fuel-facility.rekap-penerimaan-bbm-pdf', $captured[0]['view']);
        $this->assertSame([$d20->id, $d10->id], array_column($captured[0]['data']['rows'], 'id'));
        $this->assertStringContainsString('Terbaru → Terlama', (string) $captured[0]['data']['filter_note']);

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.rekap-pdf', [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-25',
                'mode' => 'mobil',
                'sort' => 'asc',
            ]))
            ->assertOk();

        $this->assertSame([$d2->id, $d20->id], array_column($captured[1]['data']['rows'], 'id'));
        $this->assertStringContainsString('Via Mobil', (string) $captured[1]['data']['filter_note']);
        $this->assertStringContainsString('Terlama → Terbaru', (string) $captured[1]['data']['filter_note']);
    }
}
