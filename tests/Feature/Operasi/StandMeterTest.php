<?php

namespace Tests\Feature\Operasi;

use App\Enums\FuelType;
use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Models\BbmType;
use App\Models\DailyEngineReport;
use App\Models\FuelTank;
use App\Models\Machine;
use App\Models\OperatorOpname;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Monitoring\InputCompleteness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class StandMeterTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    public function test_loading_stand_meter_page_displays_active_machines_and_defaults(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $machine = Machine::factory()->forUnit($unit)->create([
            'name' => 'MAK #2',
            'is_active' => true,
        ]);

        DailyEngineReport::factory()->forEngineOnDate($machine, '2026-07-31')->create([
            'flowmeter_hsd_stand_akhir' => 15000.75,
        ]);

        $response = $this->actingAs($user)
            ->get(route('operasi.pengusahaan.stand-meter.index', [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'fuel' => 'HSD',
            ]));

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/stand-meter/index')
                ->where('fuel_name', 'HSD')
                ->has('machine_parameters', 1)
                ->where('machine_parameters.0.stand_awal_bln_lalu', 15000.75)
                ->has('readings', 31)
            );
    }

    public function test_saving_stand_meter_persists_to_database(): void
    {
        $unit = Unit::factory()->create();
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #4', 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $unit->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $machineParameters = [
            [
                'id' => $machine->id,
                'name' => 'MAK #4',
                'stand_awal_bln_lalu' => 5000,
                'faktor_koreksi' => 0.9995,
                'faktor_kali' => 1,
            ],
        ];

        $readings = [
            [
                'tgl' => 1,
                'machines' => [
                    $machine->id => [
                        'machine_id' => $machine->id,
                        'awal' => 5000,
                        'akhir' => 5250,
                        'pemakaian' => 249.88,
                    ],
                ],
                'adm' => 249.88,
                'real' => 250,
                'selisih' => 0.12,
            ],
        ];

        $totals = [
            'machines' => [
                $machine->id => ['awal' => 5000, 'akhir' => 5250, 'pemakaian' => 249.88],
            ],
            'adm' => 249.88,
            'real' => 250,
            'selisih' => 0.12,
        ];

        $response = $this->actingAs($user)
            ->post(route('operasi.pengusahaan.stand-meter.store'), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'fuel_name' => 'HSD',
                'machine_parameters' => $machineParameters,
                'readings' => $readings,
                'totals' => $totals,
                'catatan' => 'Uji coba stand meter',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('operasi_stand_meters', [
            'unit_id' => $unit->id,
            'fuel_name' => 'HSD',
            'month' => 8,
            'year' => 2026,
            'catatan' => 'Uji coba stand meter',
        ]);
    }

    public function test_pdf_export_for_stand_meter(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $response = $this->actingAs($user)
            ->get(route('operasi.pengusahaan.stand-meter.pdf', [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'fuel' => 'HSD',
            ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_the_jenis_bbm_follow_the_master_of_each_unit(): void
    {
        // The jenis BBM of a unit are its tanks' Jenis BBM (master), not fixed in code.
        $poasia = Unit::factory()->create();
        $hsd = BbmType::factory()->forUnit($poasia)->create(['code' => 'HSD', 'name' => 'High Speed Diesel', 'sort_order' => 0]);
        $mfo = BbmType::factory()->forUnit($poasia)->create(['code' => 'MFO', 'name' => 'Marine Fuel Oil 180', 'sort_order' => 1]);
        FuelTank::factory()->create(['unit_id' => $poasia->id, 'bbm_type_id' => $mfo->id, 'fuel_type' => TankFuelType::Mfo, 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $poasia->id, 'bbm_type_id' => $hsd->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);

        $wuaWua = Unit::factory()->create();
        BbmType::factory()->forUnit($wuaWua)->create(['code' => 'HSD', 'name' => 'High Speed Diesel', 'sort_order' => 0]);
        FuelTank::factory()->create(['unit_id' => $wuaWua->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $wuaWua->id, 'fuel_type' => TankFuelType::Mfo, 'is_active' => false]);

        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $poasia);

        $this->actingAs($user)->get(route('operasi.pengusahaan.stand-meter.index', ['unit_id' => $poasia->id, 'month' => 8, 'year' => 2026, 'fuel' => 'MFO']))
            ->assertInertia(fn ($page) => $page
                ->where('available_fuels', [['code' => 'HSD', 'name' => 'High Speed Diesel'], ['code' => 'MFO', 'name' => 'Marine Fuel Oil 180']])
                ->where('fuel_name', 'MFO'));

        $wuaWuaUser = $this->userWithRole(RoleName::TeamLeaderOperasi, $wuaWua);
        $this->actingAs($wuaWuaUser)->get(route('operasi.pengusahaan.stand-meter.index', ['unit_id' => $wuaWua->id, 'fuel' => 'MFO']))
            ->assertInertia(fn ($page) => $page->where('available_fuels', [['code' => 'HSD', 'name' => 'High Speed Diesel']])->where('fuel_name', 'HSD'));

        // A BBM the unit does not use cannot be saved.
        $this->actingAs($wuaWuaUser)->post(route('operasi.pengusahaan.stand-meter.store'), ['unit_id' => $wuaWua->id, 'month' => 8, 'year' => 2026, 'fuel_name' => 'MFO'])
            ->assertSessionHasErrors('fuel_name');
        $this->assertDatabaseCount('operasi_stand_meters', 0);
    }

    public function test_a_unit_without_jenis_bbm_in_master_cannot_be_filled(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($user)->get(route('operasi.pengusahaan.stand-meter.index', ['unit_id' => $unit->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('available_fuels', [])->where('can_manage', false));
    }

    public function test_readers_cannot_save(): void
    {
        $unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create();
        FuelTank::factory()->create(['unit_id' => $unit->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        $managerUl = $this->userWithRole(RoleName::ManagerUl, $unit->serviceUnit);

        $this->actingAs($managerUl)->get(route('operasi.pengusahaan.stand-meter.index', ['unit_id' => $unit->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_manage', false));
        $this->actingAs($managerUl)->post(route('operasi.pengusahaan.stand-meter.store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'fuel_name' => 'HSD'])
            ->assertForbidden();
    }

    public function test_stand_meter_syncs_daily_readings_from_opname_bbm_across_ul_for_b50_without_duplicating_mfo(): void
    {
        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        $poasia = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $cont = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);

        $b50 = BbmType::factory()->forUnit($poasia)->create(['code' => 'B50', 'name' => 'Biosolar B50', 'sort_order' => 0]);
        $mfo = BbmType::factory()->forUnit($poasia)->create(['code' => 'MFO', 'name' => 'Marine Fuel Oil', 'sort_order' => 1]);
        FuelTank::factory()->create(['unit_id' => $poasia->id, 'bbm_type_id' => $b50->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $poasia->id, 'bbm_type_id' => $mfo->id, 'fuel_type' => TankFuelType::Mfo, 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $cont->id, 'bbm_type_id' => $b50->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);

        $m1 = Machine::factory()->forUnit($poasia)->create(['name' => 'MIRRLEES #1', 'fuel_type' => FuelType::HsdOnly, 'is_active' => true]);
        $m2 = Machine::factory()->forUnit($cont)->create(['name' => 'CUMMINS #1', 'fuel_type' => FuelType::HsdOnly, 'is_active' => true]);

        OperatorOpname::query()->create([
            'unit_id' => $poasia->id,
            'tanggal' => '2026-11-30',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$m1->id}" => ['awal' => 900, 'akhir' => 1000]]],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $cont->id,
            'tanggal' => '2026-11-30',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$m2->id}" => ['awal' => 450, 'akhir' => 500]]],
        ]);

        OperatorOpname::query()->create([
            'unit_id' => $poasia->id,
            'tanggal' => '2026-12-01',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$m1->id}" => ['awal' => 1000, 'akhir' => 1250]]],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $cont->id,
            'tanggal' => '2026-12-01',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$m2->id}" => ['awal' => 500, 'akhir' => 600]]],
        ]);
        OperatorOpname::query()->create([
            'unit_id' => $poasia->id,
            'tanggal' => '2026-12-02',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$m1->id}" => ['awal' => 1250, 'akhir' => 1400]]],
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $poasia);

        $this->actingAs($tl)
            ->get(route('operasi.pengusahaan.stand-meter.index', [
                'unit_id' => $poasia->id,
                'month' => 12,
                'year' => 2026,
                'fuel' => 'B50',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('fuel_name', 'B50')
                ->where('has_saved', false)
                ->where('synced_from_source', true)
                ->has('machine_parameters', 2)
                ->where("readings.0.machines.{$m1->id}.awal", 1000)
                ->where("readings.0.machines.{$m1->id}.akhir", 1250)
                ->where("readings.0.machines.{$m1->id}.pemakaian", 250)
                ->where("readings.0.machines.{$m2->id}.awal", 500)
                ->where("readings.0.machines.{$m2->id}.akhir", 600)
                ->where("readings.0.machines.{$m2->id}.pemakaian", 100)
                ->where('readings.0.adm', 350)
                ->where("readings.1.machines.{$m1->id}.awal", 1250)
                ->where("readings.1.machines.{$m1->id}.akhir", 1400)
                ->where("readings.1.machines.{$m1->id}.pemakaian", 150)
                ->where('totals.adm', 500)
            );

        // PDF also renders with the synced readings before saving.
        $this->actingAs($tl)
            ->get(route('operasi.pengusahaan.stand-meter.pdf', [
                'unit_id' => $poasia->id,
                'month' => 12,
                'year' => 2026,
                'fuel' => 'B50',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // MFO must NOT double-count the B50 Opname BBM flowmeter readings.
        $this->actingAs($tl)
            ->get(route('operasi.pengusahaan.stand-meter.index', [
                'unit_id' => $poasia->id,
                'month' => 12,
                'year' => 2026,
                'fuel' => 'MFO',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('fuel_name', 'MFO')
                ->where('synced_from_source', false)
                ->where('totals.adm', 0)
            );
    }

    public function test_editing_stand_meter_in_pengusahaan_preserves_override_and_never_mutates_opname_bbm(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $b50 = BbmType::factory()->forUnit($unit)->create(['code' => 'B50', 'name' => 'Biosolar B50']);
        FuelTank::factory()->create(['unit_id' => $unit->id, 'bbm_type_id' => $b50->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MIRRLEES #1', 'is_active' => true]);

        $day1Opname = OperatorOpname::query()->create([
            'unit_id' => $unit->id,
            'tanggal' => '2026-12-01',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$machine->id}" => ['awal' => 1000, 'akhir' => 1200]]],
        ]);
        $day2Opname = OperatorOpname::query()->create([
            'unit_id' => $unit->id,
            'tanggal' => '2026-12-02',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$machine->id}" => ['awal' => 1200, 'akhir' => 1350]]],
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        // Save modified day 1 in Pengusahaan (1220 instead of 1200) while leaving day 2 empty (0).
        $this->actingAs($tl)
            ->post(route('operasi.pengusahaan.stand-meter.store'), [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'fuel_name' => 'B50',
                'machine_parameters' => [
                    ['id' => $machine->id, 'name' => $machine->name, 'stand_awal_bln_lalu' => 1000, 'faktor_koreksi' => 1, 'faktor_kali' => 1],
                ],
                'readings' => [
                    [
                        'tgl' => 1,
                        'machines' => [$machine->id => ['machine_id' => $machine->id, 'awal' => 1000, 'akhir' => 1220, 'pemakaian' => 220]],
                        'adm' => 220,
                        'real' => 220,
                        'selisih' => 0,
                    ],
                ],
                'totals' => [
                    'machines' => [$machine->id => ['awal' => 1000, 'akhir' => 1220, 'pemakaian' => 220]],
                    'adm' => 220,
                    'real' => 220,
                    'selisih' => 0,
                ],
            ])
            ->assertRedirect();

        // Source OperatorOpname rows are completely untouched.
        $day1Opname->refresh();
        $day2Opname->refresh();
        $this->assertSame(1200, $day1Opname->data['administrasi']["m{$machine->id}"]['akhir']);
        $this->assertSame(1350, $day2Opname->data['administrasi']["m{$machine->id}"]['akhir']);

        // Reloading keeps day 1's Pengusahaan override AND auto-pulls day 2 from Opname BBM.
        $this->actingAs($tl)
            ->get(route('operasi.pengusahaan.stand-meter.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'fuel' => 'B50',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->where('synced_from_source', true)
                ->where("readings.0.machines.{$machine->id}.akhir", 1220)
                ->where("readings.0.machines.{$machine->id}.pemakaian", 220)
                ->where("readings.1.machines.{$machine->id}.awal", 1220)
                ->where("readings.1.machines.{$machine->id}.akhir", 1350)
                ->where("readings.1.machines.{$machine->id}.pemakaian", 130)
                ->where('totals.adm', 350)
            );
    }

    public function test_stand_meter_falls_back_to_daily_engine_report_and_monitoring_counts_opname_bbm(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Kendari', 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $unit->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #1', 'is_active' => true]);

        DailyEngineReport::factory()->forEngineOnDate($machine, '2026-07-31')->create([
            'flowmeter_hsd_stand_akhir' => 5000,
        ]);
        DailyEngineReport::factory()->forEngineOnDate($machine, '2026-08-01')->create([
            'flowmeter_hsd_stand_akhir' => 5300,
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);

        $this->actingAs($tl)
            ->get(route('operasi.pengusahaan.stand-meter.index', [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'fuel' => 'HSD',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('synced_from_source', true)
                ->where("readings.0.machines.{$machine->id}.awal", 5000)
                ->where("readings.0.machines.{$machine->id}.akhir", 5300)
                ->where("readings.0.machines.{$machine->id}.pemakaian", 300)
            );

        OperatorOpname::query()->create([
            'unit_id' => $unit->id,
            'tanggal' => '2026-08-02',
            'jenis' => OpnameJenis::Bbm,
            'data' => ['administrasi' => ["m{$machine->id}" => ['awal' => 5300, 'akhir' => 5600]]],
        ]);

        $completeness = app(InputCompleteness::class)->build(
            collect([$unit]),
            8,
            2026,
            Carbon::parse('2026-08-31', 'Asia/Makassar'),
            ['operasi_pengusahaan'],
        );

        $this->assertSame(100, $completeness['units'][0]['cells']['operasi_pengusahaan:operasi_stand_meters']['percent']);
    }
}
