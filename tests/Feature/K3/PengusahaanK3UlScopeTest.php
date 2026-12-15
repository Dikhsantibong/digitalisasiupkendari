<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\EmergencyEquipment;
use App\Models\EmergencyFacilityCheck;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\K3HydrantInspection;
use App\Models\K3PengusahaanCertificate;
use App\Models\K3PengusahaanEmergencyFacility;
use App\Models\K3PengusahaanHydrant;
use App\Models\K3PengusahaanJamKerja;
use App\Models\K3PengusahaanJamKerjaBulanan;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Verifies UL-only filtering, combined UL reads & project pulls, sibling
 * consolidation on save, and non-mutating auto-pulled edits across Akses
 * Pengusahaan K3 controllers.
 */
class PengusahaanK3UlScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ul;

    private ServiceUnit $foreignUl;

    private Unit $unitA;

    private Unit $unitB;

    private Unit $foreignUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD K3 Test']);
        $this->foreignUl = ServiceUnit::factory()->create(['name' => 'UL PLTD K3 Lain']);

        $this->unitA = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD K3 A', 'is_active' => true]);
        $this->unitB = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD K3 B', 'is_active' => true]);
        $this->foreignUnit = Unit::factory()->forServiceUnit($this->foreignUl)->create(['name' => 'PLTD K3 Foreign', 'is_active' => true]);
    }

    public function test_k3_pengusahaan_uses_ul_filter_and_combines_project_pull_across_units_without_mutating_sources(): void
    {
        K3HydrantInspection::query()->create([
            'unit_id' => $this->unitA->id, 'year' => 2026, 'month' => 9, 'no_urut' => 1,
            'lokasi' => 'Area Mesin A', 'jenis' => 'Pillar', 'tanggal' => '2026-09-03',
            'hose' => 'Baik', 'nozzle' => 'Baik', 'box' => 'Baik', 'tekanan' => '7 Bar', 'sort_order' => 0,
        ]);
        K3HydrantInspection::query()->create([
            'unit_id' => $this->unitB->id, 'year' => 2026, 'month' => 9, 'no_urut' => 1,
            'lokasi' => 'Area Tangki B', 'jenis' => 'Outdoor', 'tanggal' => '2026-09-04',
            'hose' => 'Baik', 'nozzle' => 'Rusak', 'box' => 'Baik', 'tekanan' => '6 Bar', 'sort_order' => 0,
        ]);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $tlUnitB = $this->userWithRole(RoleName::TeamLeaderK3, $this->unitB);

        // 1. Super Admin sees 1 option per UL, never sub-units; project_pull combines Unit A + Unit B.
        $this->actingAs($superAdmin)->get(route('k3.pengusahaan.hydrant.index', [
            'unit_id' => $this->unitB->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('options.units', 2)
                ->where('filters.unit_id', $this->unitA->id)
                ->where('unit.name', 'UL PLTD K3 Test')
                ->reloadOnly('project_pull', fn ($reload) => $reload
                    ->where('project_pull.count', 2)
                    ->has('project_pull.items', 2)));

        // 2. Foreign UL is forbidden on GET index.
        $this->actingAs($tlUnitB)->get(route('k3.pengusahaan.hydrant.index', [
            'unit_id' => $this->foreignUnit->id,
            'month' => 9,
            'year' => 2026,
        ]))->assertForbidden();

        // 3. Sub-unit TL K3 edits pulled data and saves; Project K3 table stays untouched.
        $this->actingAs($tlUnitB)->post(route('k3.pengusahaan.hydrant.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'items' => [
                [
                    'no_urut' => 1,
                    'lokasi' => 'Area Tangki B (Diedit)',
                    'tanggal_periksa' => '04/09/2026',
                    'hose' => 'Baik',
                    'nozzle' => 'Baik',
                    'box_hydrant' => 'Baik',
                    'kondisi_tekanan_air' => 'Baik',
                    'keterangan' => 'Sudah diperbaiki di Pengusahaan',
                ],
            ],
        ])->assertRedirect();

        $this->assertSame('Rusak', K3HydrantInspection::query()->where('unit_id', $this->unitB->id)->sole()->nozzle);
        $this->assertSame('Area Tangki B (Diedit)', K3PengusahaanHydrant::query()->where('unit_id', $this->unitA->id)->sole()->items()->sole()->lokasi);
    }

    public function test_emergency_facility_pull_sums_same_named_equipment_across_ul_units(): void
    {
        $eqA = EmergencyEquipment::query()->create(['unit_id' => $this->unitA->id, 'name' => 'Tandu Lipat', 'group_name' => 'Evakuasi', 'is_active' => true]);
        $eqB = EmergencyEquipment::query()->create(['unit_id' => $this->unitB->id, 'name' => 'Tandu Lipat', 'group_name' => 'Evakuasi', 'is_active' => true]);

        EmergencyFacilityCheck::query()->create([
            'unit_id' => $this->unitA->id, 'emergency_equipment_id' => $eqA->id,
            'year' => 2026, 'month' => 9, 'week' => 1,
            'jml_total' => 2, 'jml_ready' => 2, 'jml_not_ready' => 0,
        ]);
        EmergencyFacilityCheck::query()->create([
            'unit_id' => $this->unitB->id, 'emergency_equipment_id' => $eqB->id,
            'year' => 2026, 'month' => 9, 'week' => 1,
            'jml_total' => 3, 'jml_ready' => 2, 'jml_not_ready' => 1,
        ]);

        FireExtinguisher::query()->create(['unit_id' => $this->unitA->id, 'location' => 'R. Kontrol A', 'jenis' => 'CO2', 'is_active' => true]);
        $extB = FireExtinguisher::query()->create(['unit_id' => $this->unitB->id, 'location' => 'R. Mesin B', 'jenis' => 'CO2', 'is_active' => true]);
        FireExtinguisherCheck::query()->create([
            'unit_id' => $this->unitB->id, 'fire_extinguisher_id' => $extB->id,
            'year' => 2026, 'month' => 9, 'kondisi_tabung' => 'Rusak',
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderK3, $this->unitA);

        $this->actingAs($tl)->get(route('k3.pengusahaan.emergency-facility.index', [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'periode' => 'BULANAN',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->reloadOnly('project_pull', fn ($reload) => $reload
                    ->where('project_pull.items', function ($items): bool {
                        $tandu = collect($items)->firstWhere('nama_peralatan', 'Tandu Lipat');

                        return $tandu !== null
                            && $tandu['jml_total'] === '5'
                            && $tandu['jml_ready'] === '4'
                            && $tandu['jml_not_ready'] === '1';
                    })));

        // When no EmergencyEquipment masters exist on another UL, default APAR CO2 row sums across UL units.
        $aparUl = ServiceUnit::factory()->create(['name' => 'UL PLTD APAR Only']);
        $aparUnitA = Unit::factory()->forServiceUnit($aparUl)->create(['name' => 'PLTD APAR A', 'is_active' => true]);
        $aparUnitB = Unit::factory()->forServiceUnit($aparUl)->create(['name' => 'PLTD APAR B', 'is_active' => true]);
        FireExtinguisher::query()->create(['unit_id' => $aparUnitA->id, 'location' => 'R. Kontrol A', 'jenis' => 'CO2', 'is_active' => true]);
        $extAprB = FireExtinguisher::query()->create(['unit_id' => $aparUnitB->id, 'location' => 'R. Mesin B', 'jenis' => 'CO2', 'is_active' => true]);
        FireExtinguisherCheck::query()->create([
            'unit_id' => $aparUnitB->id, 'fire_extinguisher_id' => $extAprB->id,
            'year' => 2026, 'month' => 9, 'kondisi_tabung' => 'Rusak',
        ]);
        $aparTl = $this->userWithRole(RoleName::TeamLeaderK3, $aparUnitA);
        $this->actingAs($aparTl)->get(route('k3.pengusahaan.emergency-facility.index', [
            'unit_id' => $aparUnitA->id,
            'month' => 9,
            'year' => 2026,
            'periode' => 'BULANAN',
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->reloadOnly('project_pull', fn ($reload) => $reload
                    ->where('project_pull.items', function ($items): bool {
                        $aparCo2 = collect($items)->firstWhere('nama_peralatan', 'APAR Jenis CO2');

                        return $aparCo2 !== null
                            && $aparCo2['jml_total'] === '2'
                            && $aparCo2['jml_ready'] === '1'
                            && $aparCo2['jml_not_ready'] === '1';
                    })));

        $this->assertSame(0, K3PengusahaanEmergencyFacility::query()->count());
    }

    public function test_patrol_security_certificate_and_jam_kerja_consolidate_ul_and_cleanup_siblings(): void
    {
        Storage::fake('public');

        $photoB = UploadedFile::fake()->image('patrol-b.jpg')->store("k3/patrol/{$this->unitB->id}", 'public');

        $patrolB = K3PengusahaanPatrolSecurity::query()->create([
            'unit_id' => $this->unitB->id,
            'year' => 2026,
            'month' => 9,
            'judul' => 'PATROL B',
            'evidence' => [$photoB],
        ]);
        $patrolB->items()->create([
            'lokasi_kode' => 'POS-B',
            'lokasi_nama' => 'Pos Gerbang B',
            'scans' => ['1' => 3],
            'total' => 3,
            'persentase' => 100.0,
            'sort_order' => 0,
        ]);

        K3PengusahaanCertificate::query()->create(['unit_id' => $this->unitA->id, 'jenis' => 'Crane A']);
        K3PengusahaanCertificate::query()->create(['unit_id' => $this->unitB->id, 'jenis' => 'Tangki B']);

        K3PengusahaanJamKerja::query()->create([
            'unit_id' => $this->unitB->id, 'year' => 2026, 'month' => 9, 'total_jam_kerja_seluruh' => 500,
        ]);
        K3PengusahaanJamKerjaBulanan::query()->create([
            'unit_id' => $this->unitB->id, 'year' => 2026, 'month' => 9, 'jam_kerja_komulatif_bulan_ini' => 12500,
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderK3, $this->unitA);

        // Patrol security loads combined items + sibling evidence photo, then saves on induk preserving sibling photo.
        $this->actingAs($tl)->get(route('k3.pengusahaan.patrol-security.index', [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('record.items.0.lokasi_kode', 'POS-B')
                ->where('record.evidence.0.path', $photoB));

        $this->actingAs($tl)->post(route('k3.pengusahaan.patrol-security.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'keep_evidence' => [$photoB],
            'items' => [
                ['lokasi_kode' => 'POS-B', 'lokasi_nama' => 'Pos Gerbang B', 'scans' => ['1' => 4]],
            ],
        ])->assertRedirect();

        $this->assertSame(1, K3PengusahaanPatrolSecurity::query()->count());
        $savedPatrol = K3PengusahaanPatrolSecurity::query()->sole();
        $this->assertSame($this->unitA->id, $savedPatrol->unit_id);
        $this->assertSame([$photoB], $savedPatrol->evidence);
        Storage::disk('public')->assertExists($photoB);

        // Certificate combines Unit A + Unit B, and saving replaces across all UL units cleanly.
        $this->actingAs($tl)->get(route('k3.pengusahaan.certificate.index', ['unit_id' => $this->unitA->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('rows', 2));

        $this->actingAs($tl)->post(route('k3.pengusahaan.certificate.store'), [
            'unit_id' => $this->unitA->id,
            'rows' => [['jenis' => 'Crane Gabungan']],
        ])->assertRedirect();

        $this->assertSame(1, K3PengusahaanCertificate::query()->count());
        $this->assertSame($this->unitA->id, K3PengusahaanCertificate::query()->sole()->unit_id);

        // Jam Kerja & Jam Kerja Bulanan consolidate onto induk cleanly.
        $this->actingAs($tl)->post(route('k3.pengusahaan.jam-kerja.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'karyawan_tetap' => 5,
            'hari_tetap' => 20,
            'jam_tetap' => 8,
        ])->assertRedirect();
        $this->assertSame(1, K3PengusahaanJamKerja::query()->count());
        $this->assertSame($this->unitA->id, K3PengusahaanJamKerja::query()->sole()->unit_id);

        $this->actingAs($tl)->post(route('k3.pengusahaan.jam-kerja-bulanan.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'jam_kerja_komulatif_bulan_lalu' => 1000,
            'karyawan_tetap' => 5,
            'hari_kerja' => 20,
            'jam_kerja_standart_karyawan' => 800,
        ])->assertRedirect();
        $this->assertSame(1, K3PengusahaanJamKerjaBulanan::query()->count());
        $this->assertSame($this->unitA->id, K3PengusahaanJamKerjaBulanan::query()->sole()->unit_id);
    }
}
