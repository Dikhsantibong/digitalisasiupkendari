<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\EmergencyEquipment;
use App\Models\EmergencyFacilityCheck;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\K3EmergencyFacilityCheck;
use App\Models\K3FireAlarmInspection;
use App\Models\K3HydrantInspection;
use App\Models\Unit;
use App\Services\K3\K3InputTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Pemeriksaan Emergency Facility pulls its counts from the month's K3 inputs
 * (user, 2026-12-05).
 */
class EmergencyFacilityAutoTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    /** @var array{unit_id: int, year: int, month: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create();
        $this->period = ['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8];
    }

    public function test_an_unsaved_month_is_filled_from_the_inputs(): void
    {
        $this->seedInputs();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->get(route('k3.input.emergency-facility.index', $this->period))
            ->assertOk()
            ->assertInertia(function ($page): void {
                $page->where('has_saved', false);
                $rows = collect($page->toArray()['props']['rows'])->keyBy(fn (array $r): string => $r['grup'].'|'.$r['nama_peralatan']);

                // 3 CO2 tubes, one with a bad nozzle this month.
                $this->assertSame([3, 2, 1], $this->counts($rows['Alat Pemadam Api PLTD|APAR Jenis CO2']));
                // Powder includes the Dry Chemical tubes; the expired one is not ready.
                $this->assertSame([2, 1, 1], $this->counts($rows['Alat Pemadam Api PLTD|APAR Jenis Powder']));
                $this->assertSame([1, 0, 1], $this->counts($rows['Alat Pemadam Api PLTD|Hydrant Pilar']));
                $this->assertSame([1, 1, 0], $this->counts($rows['Alat Pemadam Api PLTD|Box Hydrant In door']));
                $this->assertSame([2, 1, 1], $this->counts($rows['Fire Detector & Alarm System PLTD|FACP']));
                // No input: left at zero.
                $this->assertSame([0, 0, 0], $this->counts($rows['Alat Pemadam Api PLTD|APAR Jenis Foam']));

                $auto = $page->toArray()['props']['auto'];
                $this->assertContains('Master APAR & Inspeksi APAR', array_column(array_filter($auto), 'sumber'));
            });

        // The export (and the Laporan K3) shows the same pulled counts.
        $table = app(K3InputTables::class)->tables('emergency-facility', $this->unit, 8, 2026)[0];
        $co2 = collect($table['rows'])->first(fn (array $r): bool => ($r['cells'][1] ?? '') === 'APAR Jenis CO2');
        $this->assertSame(['3', '2', '1'], [$co2['cells'][3], $co2['cells'][4], $co2['cells'][5]]);
    }

    public function test_kesiapan_fasilitas_darurat_fills_the_master_rows(): void
    {
        $pump = EmergencyEquipment::factory()->forUnit($this->unit)->create(['group_name' => 'Fire Pump', 'name' => 'Fire Pump Diesel', 'sort_order' => 1]);
        EmergencyEquipment::factory()->forUnit($this->unit)->create(['group_name' => 'Fire Pump', 'name' => 'Jockey Pump', 'sort_order' => 2]);
        EmergencyFacilityCheck::query()->create($this->period + ['week' => 1, 'emergency_equipment_id' => $pump->id, 'jml_total' => 2, 'jml_ready' => 2, 'jml_not_ready' => 0]);
        EmergencyFacilityCheck::query()->create($this->period + ['week' => 3, 'emergency_equipment_id' => $pump->id, 'jml_total' => 2, 'jml_ready' => 1, 'jml_not_ready' => 1]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->get(route('k3.input.emergency-facility.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.nama_peralatan', 'Fire Pump Diesel')
                ->where('rows.0.jml_total', 2)
                ->where('rows.0.jml_ready', 1)
                ->where('rows.0.jml_not_ready', 1)
                ->where('auto.0.sumber', 'Kesiapan Fasilitas Darurat (Minggu 3)')
                ->where('rows.1.jml_total', 0)
                ->where('auto.1', null));
    }

    public function test_a_saved_month_keeps_its_values_and_offers_the_pulled_counts(): void
    {
        $this->seedInputs();
        K3EmergencyFacilityCheck::query()->create($this->period + [
            'grup' => 'Alat Pemadam Api PLTD', 'nama_peralatan' => 'APAR Jenis CO2', 'no_urut' => 1,
            'jml_total' => 9, 'jml_ready' => 9, 'jml_not_ready' => 0, 'sort_order' => 0,
        ]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->get(route('k3.input.emergency-facility.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->has('rows', 1)
                ->where('rows.0.jml_total', 9)
                ->where('auto.0.jml_total', 3)
                ->where('auto.0.jml_not_ready', 1));
    }

    private function seedInputs(): void
    {
        $tube = fn (string $jenis): FireExtinguisher => FireExtinguisher::factory()->forUnit($this->unit)->create(['jenis' => $jenis, 'is_active' => true]);
        $check = fn (FireExtinguisher $ext, array $attrs): FireExtinguisherCheck => FireExtinguisherCheck::query()->create($this->period + ['fire_extinguisher_id' => $ext->id] + $attrs);

        $badCo2 = $tube('CO2');
        $tube('CO2');
        $check($tube('CO2'), ['kondisi_tabung' => 'Baik', 'kondisi_nozzle' => 'Baik']);
        $check($badCo2, ['kondisi_tabung' => 'Baik', 'kondisi_nozzle' => 'Tidak Baik']);
        $tube('Powder');
        $check($tube('Dry Chemical'), ['kondisi_tabung' => 'Baik', 'exp_date' => '2026-07-31']);
        FireExtinguisher::factory()->forUnit($this->unit)->create(['jenis' => 'CO2', 'is_active' => false]);

        K3HydrantInspection::query()->create($this->period + ['lokasi' => 'Area Tangki', 'jenis' => 'Pillar Hydrant', 'hose' => 'Bocor', 'nozzle' => 'Baik', 'box' => 'Baik', 'tekanan' => 'Baik']);
        K3HydrantInspection::query()->create($this->period + ['lokasi' => 'Power House', 'jenis' => 'Indoor', 'hose' => 'Baik', 'nozzle' => 'Baik', 'box' => 'Baik', 'tekanan' => 'Baik']);

        K3FireAlarmInspection::query()->create($this->period + ['lokasi' => 'CCR', 'kondisi' => 'Baik', 'panel_indikator' => 'Normal']);
        K3FireAlarmInspection::query()->create($this->period + ['lokasi' => 'Gudang', 'kondisi' => 'Tidak Baik', 'panel_indikator' => 'Normal']);
    }

    /**
     * @param  array{jml_total: int, jml_ready: int, jml_not_ready: int}  $row
     * @return array{int, int, int}
     */
    private function counts(array $row): array
    {
        return [(int) $row['jml_total'], (int) $row['jml_ready'], (int) $row['jml_not_ready']];
    }
}
