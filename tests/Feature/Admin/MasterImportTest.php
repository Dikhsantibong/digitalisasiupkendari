<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityEvent;
use App\Enums\EmployeePosition;
use App\Enums\KwhMeterKategori;
use App\Enums\LubricantUnit;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Enums\TankJenis;
use App\Models\BbmType;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\FuelTank;
use App\Models\KwhMeter;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\PhysicalStockTake;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MasterImportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_only_super_admin_can_access_master_import_endpoints(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->forServiceUnit($serviceUnit)->create();

        $users = [
            $this->userWithRole(RoleName::Operator, $unit),
            $this->userWithRole(RoleName::KoordinatorOperasi, $unit),
            $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit),
            $this->userWithRole(RoleName::ManagerUl, $serviceUnit),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->get(route('admin.master-import.index'))->assertForbidden();
            $this->actingAs($user)->getJson(route('admin.master-import.unit-data', $unit))->assertForbidden();
            $this->actingAs($user)->postJson(route('admin.master-import.preview'), [
                'unit_id' => $unit->id,
                'sheets' => [],
            ])->assertForbidden();
            $this->actingAs($user)->postJson(route('admin.master-import.execute'), [
                'unit_id' => $unit->id,
                'mode' => 'merge',
                'sheets' => [],
            ])->assertForbidden();
        }
    }

    public function test_super_admin_can_view_index_and_fetch_unit_snapshot(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'code' => 'PLTD-POASIA']);
        $otherUnit = Unit::factory()->create(['name' => 'PLTD Bau-Bau', 'code' => 'PLTD-BAUBAU']);

        $bbm = BbmType::factory()->forUnit($unit)->create(['code' => 'HSD', 'name' => 'High Speed Diesel']);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mesin #1']);
        Machine::factory()->create(['unit_id' => $otherUnit->id, 'name' => 'Mesin Unit Lain']);

        Employee::factory()->forUnit($unit)->create(['name' => 'Budi Santoso', 'nip' => '9001']);
        Employee::factory()->forUnit($otherUnit)->create(['name' => 'Pegawai Lain', 'nip' => '9002']);
        FuelTank::factory()->create(['unit_id' => $unit->id, 'bbm_type_id' => $bbm->id, 'name' => 'Tangki 1']);
        LubricantType::factory()->create(['unit_id' => $unit->id, 'name' => 'Salyx 420']);
        KwhMeter::create([
            'unit_id' => $unit->id,
            'name' => 'kWh Prod #1',
            'kategori' => KwhMeterKategori::Produksi,
            'machine_id' => $machine->id,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)
            ->get(route('admin.master-import.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/master-import/index')
                ->has('units', 2)
                ->has('references.bbm_types', 1));

        $this->actingAs($admin)
            ->getJson(route('admin.master-import.unit-data', $unit))
            ->assertOk()
            ->assertJsonPath('unit.id', $unit->id)
            ->assertJsonPath('counts.pegawai', 1)
            ->assertJsonPath('counts.tangki_bbm', 1)
            ->assertJsonPath('counts.pelumas', 1)
            ->assertJsonPath('counts.kwh_meter', 1)
            ->assertJsonPath('machines', ['Mesin #1'])
            ->assertJsonPath('bbm_types.0.code', 'HSD');
    }

    public function test_preview_validates_rows_and_detects_existing_unit_conflicts(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $otherUnit = Unit::factory()->create(['name' => 'PLTD Bau-Bau']);

        BbmType::factory()->forUnit($unit)->create(['code' => 'HSD', 'name' => 'High Speed Diesel']);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mesin #1']);

        Employee::factory()->forUnit($otherUnit)->create(['nip' => 'NIP-OTHER']);
        Employee::factory()->forUnit($unit)->create(['name' => 'Existing Emp']);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        // Invalid payload tests every sheet validator
        $this->actingAs($admin)
            ->postJson(route('admin.master-import.preview'), [
                'unit_id' => $unit->id,
                'sheets' => [
                    'pegawai' => [
                        ['row_number' => 5, 'nama' => 'Dup 1', 'nip' => 'NIP-OTHER', 'jabatan' => EmployeePosition::ManagerUl->value, 'regu' => '', 'leader_shift' => 'Ya', 'aktif' => 'Ya'],
                        ['row_number' => 6, 'nama' => '', 'nip' => 'NIP-DUP', 'jabatan' => EmployeePosition::ProjectLeader->value, 'regu' => 'A', 'leader_shift' => 'Ya', 'aktif' => 'Ya'],
                        ['row_number' => 7, 'nama' => 'Dup 2', 'nip' => 'NIP-DUP', 'jabatan' => EmployeePosition::ProjectLeader->value, 'regu' => 'Z', 'leader_shift' => 'Ya', 'aktif' => 'Ya'],
                    ],
                    'tangki_bbm' => [
                        ['row_number' => 5, 'kode' => 'T1', 'nama' => 'Tangki X', 'jenis_tangki' => 'invalid', 'jenis_bbm' => 'UNKNOWN', 'kelompok_bbm' => 'SOLAR', 'kapasitas_liter' => 'abc', 'tangki_harian' => 'Ya', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                    'pelumas' => [
                        ['row_number' => 5, 'kode' => 'P1', 'nama' => 'Oli A', 'satuan' => 'Botol', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                    'kwh_meter' => [
                        ['row_number' => 5, 'nama' => 'Meter 1', 'kategori' => 'Salah', 'nama_mesin' => 'Mesin Hantu', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('can_import', false)
            ->assertJsonPath('has_existing_conflicts', true);

        // Valid payload with only tangki_bbm filled when unit only has existing employees -> no conflict on tangki_bbm
        $this->actingAs($admin)
            ->postJson(route('admin.master-import.preview'), [
                'unit_id' => $unit->id,
                'sheets' => [
                    'pegawai' => [],
                    'tangki_bbm' => [
                        ['row_number' => 5, 'kode' => 'T-01', 'nama' => 'Tangki HSD 1', 'jenis_tangki' => 'Storage', 'jenis_bbm' => 'HSD', 'kelompok_bbm' => 'HSD', 'kapasitas_liter' => '50000', 'tangki_harian' => 'Tidak', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                    'pelumas' => [],
                    'kwh_meter' => [],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('can_import', true)
            ->assertJsonPath('has_existing_conflicts', false)
            ->assertJsonPath('errors', []);
    }

    public function test_execute_merge_updates_existing_and_preserves_other_units_and_user_links(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $otherUnit = Unit::factory()->create(['name' => 'PLTD Kolaka']);

        $hsd = BbmType::factory()->forUnit($unit)->create(['code' => 'HSD', 'name' => 'High Speed Diesel']);
        $mfo = BbmType::factory()->forUnit($unit)->create(['code' => 'MFO', 'name' => 'Marine Fuel Oil']);
        $otherHsd = BbmType::factory()->forUnit($otherUnit)->create(['code' => 'HSD', 'name' => 'High Speed Diesel']);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mirrlees #1']);

        $plUser = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        $existingPl = Employee::factory()->forUnit($unit)->create([
            'user_id' => $plUser->id,
            'name' => 'Project Leader Placeholder',
            'nip' => null,
            'position' => EmployeePosition::ProjectLeader->value,
            'signature_path' => 'signatures/pl.png',
        ]);
        $otherEmp = Employee::factory()->forUnit($otherUnit)->create(['name' => 'Pegawai Kolaka', 'nip' => 'KOL-1']);

        FuelTank::factory()->create([
            'unit_id' => $unit->id,
            'code' => 'T-01',
            'name' => 'Tangki Lama',
            'bbm_type_id' => $hsd->id,
            'fuel_type' => TankFuelType::Hsd,
        ]);
        $otherTank = FuelTank::factory()->create(['unit_id' => $otherUnit->id, 'bbm_type_id' => $otherHsd->id, 'name' => 'Tangki Kolaka']);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)
            ->postJson(route('admin.master-import.execute'), [
                'unit_id' => $unit->id,
                'mode' => 'merge',
                'sheets' => [
                    'pegawai' => [
                        ['row_number' => 5, 'nama' => 'Ahmad Syarif', 'nip' => '88001', 'jabatan' => 'Project Leader', 'regu' => '', 'leader_shift' => 'Tidak', 'aktif' => 'Ya'],
                        ['row_number' => 6, 'nama' => 'Operator Satu', 'nip' => '88002', 'jabatan' => 'Operator', 'regu' => 'A', 'leader_shift' => 'Ya', 'aktif' => 'Ya'],
                    ],
                    'tangki_bbm' => [
                        ['row_number' => 5, 'kode' => 'T-01', 'nama' => 'Tangki MFO Utama', 'jenis_tangki' => 'Storage', 'jenis_bbm' => 'MFO', 'kelompok_bbm' => 'MFO', 'kapasitas_liter' => '150000', 'tangki_harian' => 'Tidak', 'urutan' => '1', 'aktif' => 'Ya'],
                        ['row_number' => 6, 'kode' => 'T-02', 'nama' => 'Tangki Harian HSD', 'jenis_tangki' => 'Service', 'jenis_bbm' => 'HSD', 'kelompok_bbm' => 'HSD', 'kapasitas_liter' => '3500', 'tangki_harian' => 'Ya', 'urutan' => '2', 'aktif' => 'Ya'],
                    ],
                    'pelumas' => [
                        ['row_number' => 5, 'kode' => 'OIL-1', 'nama' => 'Total Aurelia', 'satuan' => 'Liter', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                    'kwh_meter' => [
                        ['row_number' => 5, 'nama' => 'kWh Bruto #1', 'kategori' => 'kWh Produksi', 'nama_mesin' => 'Mirrlees #1', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'merge')
            ->assertJsonPath('results.pegawai.updated', 1)
            ->assertJsonPath('results.pegawai.created', 1)
            ->assertJsonPath('results.tangki_bbm.updated', 1)
            ->assertJsonPath('results.tangki_bbm.created', 1)
            ->assertJsonPath('results.pelumas.created', 1)
            ->assertJsonPath('results.kwh_meter.created', 1);

        $existingPl->refresh();
        $this->assertSame('Ahmad Syarif', $existingPl->name);
        $this->assertSame('88001', $existingPl->nip);
        $this->assertSame($plUser->id, $existingPl->user_id);
        $this->assertSame('signatures/pl.png', $existingPl->signature_path);

        $this->assertDatabaseHas('employees', [
            'unit_id' => $unit->id,
            'name' => 'Operator Satu',
            'regu' => 'A',
            'is_shift_leader' => 1,
        ]);

        $this->assertDatabaseHas('fuel_tanks', [
            'unit_id' => $unit->id,
            'code' => 'T-01',
            'name' => 'Tangki MFO Utama',
            'bbm_type_id' => $mfo->id,
            'fuel_type' => TankFuelType::Mfo->value,
            'jenis' => TankJenis::Storage->value,
        ]);

        $this->assertDatabaseHas('lubricant_types', [
            'unit_id' => $unit->id,
            'name' => 'Total Aurelia',
            'unit_of_measure' => LubricantUnit::Liter->value,
        ]);

        $this->assertDatabaseHas('kwh_meters', [
            'unit_id' => $unit->id,
            'name' => 'kWh Bruto #1',
            'kategori' => KwhMeterKategori::Produksi->value,
            'machine_id' => $machine->id,
        ]);

        // Other unit remains untouched
        $this->assertDatabaseHas('employees', ['id' => $otherEmp->id, 'name' => 'Pegawai Kolaka']);
        $this->assertDatabaseHas('fuel_tanks', ['id' => $otherTank->id, 'name' => 'Tangki Kolaka']);

        $this->assertDatabaseHas('activity_logs', [
            'event' => ActivityEvent::Updated->value,
            'unit_id' => $unit->id,
        ]);
    }

    public function test_execute_replace_deactivates_missing_rows_of_filled_sheets_and_preserves_links_and_empty_sheets(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $otherUnit = Unit::factory()->create(['name' => 'PLTD Raha']);

        $hsd = BbmType::factory()->forUnit($unit)->create(['code' => 'HSD', 'name' => 'High Speed Diesel']);
        $plUser = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        Employee::factory()->forUnit($unit)->create([
            'user_id' => $plUser->id,
            'name' => 'Old PL',
            'nip' => 'OLD-PL',
            'position' => EmployeePosition::ProjectLeader->value,
            'signature_path' => 'signatures/old-pl.png',
        ]);
        $oldOperator = Employee::factory()->forUnit($unit)->create(['name' => 'Old Operator To Remove', 'nip' => 'OLD-OP']);
        // Absensi history of the operator leaving the master must survive the import.
        $presence = EmployeePresence::factory()->create(['unit_id' => $unit->id, 'employee_id' => $oldOperator->id]);

        // Existing Pelumas must NOT be touched because pelumas sheet is empty in payload
        $keptLubricant = LubricantType::factory()->create(['unit_id' => $unit->id, 'name' => 'Pelumas Tetap Ada']);
        $otherEmp = Employee::factory()->forUnit($otherUnit)->create(['name' => 'Pegawai Raha']);

        $oldTank = FuelTank::factory()->create(['unit_id' => $unit->id, 'bbm_type_id' => $hsd->id, 'name' => 'Tangki Lama']);
        $opname = PhysicalStockTake::factory()->create(['unit_id' => $unit->id, 'tank_id' => $oldTank->id]);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)
            ->postJson(route('admin.master-import.execute'), [
                'unit_id' => $unit->id,
                'mode' => 'replace',
                'sheets' => [
                    'pegawai' => [
                        ['row_number' => 5, 'nama' => 'New PL Name', 'nip' => 'NEW-PL', 'jabatan' => 'Project Leader', 'regu' => '', 'leader_shift' => 'Tidak', 'aktif' => 'Ya'],
                    ],
                    'tangki_bbm' => [
                        ['row_number' => 5, 'kode' => 'NEW-T1', 'nama' => 'Tangki Baru', 'jenis_tangki' => 'Service', 'jenis_bbm' => 'HSD', 'kelompok_bbm' => 'HSD', 'kapasitas_liter' => '2000', 'tangki_harian' => 'Ya', 'urutan' => '1', 'aktif' => 'Ya'],
                    ],
                    'pelumas' => [],
                    'kwh_meter' => [],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'replace')
            // Old PL matched by jabatan (updated), old operator deactivated; nothing deleted.
            ->assertJsonPath('results.pegawai.deleted', 0)
            ->assertJsonPath('results.pegawai.updated', 1)
            ->assertJsonPath('results.pegawai.created', 0)
            ->assertJsonPath('results.pegawai.deactivated', 1)
            ->assertJsonPath('results.tangki_bbm.deleted', 0)
            ->assertJsonPath('results.tangki_bbm.created', 1)
            ->assertJsonPath('results.tangki_bbm.deactivated', 1)
            ->assertJsonPath('results.pelumas.skipped', true)
            ->assertJsonPath('results.kwh_meter.skipped', true);

        $this->assertDatabaseHas('employees', ['id' => $oldOperator->id, 'is_active' => false]);
        $this->assertDatabaseHas('fuel_tanks', ['id' => $oldTank->id, 'is_active' => false]);
        $this->assertDatabaseHas('fuel_tanks', ['unit_id' => $unit->id, 'name' => 'Tangki Baru', 'is_active' => true]);
        // History rows hang on the kept (deactivated) masters.
        $this->assertDatabaseHas('employee_presences', ['id' => $presence->id]);
        $this->assertDatabaseHas('physical_stock_takes', ['id' => $opname->id]);

        $newPl = Employee::query()->where('unit_id', $unit->id)->where('nip', 'NEW-PL')->firstOrFail();
        $this->assertSame($plUser->id, $newPl->user_id);
        $this->assertSame('signatures/old-pl.png', $newPl->signature_path);

        // Empty sheet (pelumas) and other unit untouched
        $this->assertDatabaseHas('lubricant_types', ['id' => $keptLubricant->id, 'name' => 'Pelumas Tetap Ada']);
        $this->assertDatabaseHas('employees', ['id' => $otherEmp->id, 'name' => 'Pegawai Raha']);
    }
}
