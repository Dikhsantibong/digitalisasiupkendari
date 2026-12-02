<?php

namespace Tests\Feature\Jadwal;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\HarDailyMeeting;
use App\Models\HarJadwalPatrolCheck;
use App\Models\HarPatrolCheckReading;
use App\Models\HarProgram5s5rItem;
use App\Models\K3ActivityType;
use App\Models\K3HydrantInspection;
use App\Models\LogistikJadwalRow;
use App\Models\Machine;
use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiMaterialPeralatan;
use App\Models\OperasiProgram5s5rItem;
use App\Models\OperatorMutasi;
use App\Models\PdmFormDocument;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalRealisasiAutoSyncTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_operasi_5s5r_jadwal_and_pdf_reflect_live_input_and_preserve_manual_ticks(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $operatorUser = $this->userWithRole(RoleName::Operator, $unit);

        $operatorEmp = Employee::factory()->forUnit($unit)->create([
            'user_id' => $operatorUser->id,
            'name' => 'Operator 5S5R A',
            'position' => 'Operator',
            'regu' => 'A',
            'is_active' => true,
        ]);

        Operasi5s5rJadwal::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'no_urut' => 1,
            'employee_id' => $operatorEmp->id,
            'shift' => 'A',
            'pelaksana' => $operatorEmp->name,
            'rencana' => [2, 5],
            'realisasi' => [5],
            'target' => 2,
            'sort_order' => 0,
            'input_by' => $superAdmin->id,
        ]);

        OperasiProgram5s5rItem::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'day' => 2,
            'shift' => 'Pagi',
            'tanggal' => '2026-12-02',
            'minggu' => 1,
            'program' => 'Ringkas',
            'detail' => 'Pembersihan area panel',
            'pic' => 'Operator Regu A',
            'membersihkan' => true,
            'progres' => '76-100%',
            'kondisi_akhir' => 'Bersih',
            'input_by' => $operatorUser->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.program-5s-5r.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operasi/jadwal/program-5s-5r/index')
                ->where('rows.0.realisasi_manual', [5])
                ->where('rows.0.realisasi_input', [2])
                ->where('rows.0.realisasi', [2, 5])
            );

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.program-5s-5r.pdf', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk();
    }

    public function test_operasi_flm_meeting_shift_and_inventaris_sync_realisasi_from_inputs(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $operatorUser = $this->userWithRole(RoleName::Operator, $unit);

        OperasiFlmMonitoring::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'no_urut' => 1,
            'mesin' => 'DG #1',
            'tanggal' => '2026-12-03',
            'masalah' => 'Kebocoran minor oli',
            'status' => 'open',
            'input_by' => $operatorUser->id,
        ]);

        OperatorMutasi::query()->create([
            'unit_id' => $unit->id,
            'tanggal' => '2026-12-04',
            'shift' => 'pagi',
            'mesin' => [],
            'tangki' => [],
            'peralatan' => [],
            'kejadian' => [],
            'input_by' => $operatorUser->id,
        ]);

        OperasiMaterialPeralatan::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'kategori' => 'PERALATAN',
            'nama_item' => 'Kunci Pas 19',
            'checked_at' => '2026-12-06 09:00:00',
            'input_by' => $operatorUser->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.flm.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operasi/jadwal/flm/index')
                ->where('rows.0.realisasi_input', [3])
                ->where('rows.0.days.3', '1')
            );

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.meeting-shift.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operasi/jadwal/meeting-shift/index')
                ->where('rows.0.realisasi_input', [4])
                ->where('rows.0.days.4', '1')
                ->where('rows.1.realisasi_input', [4])
                ->where('rows.1.days.4', '1')
                ->where('rows.2.realisasi_input', [])
            );

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.inventarisasi-tools.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operasi/jadwal/inventarisasi-tools/index')
                ->where('rows.0.realisasi_input', [6])
                ->where('rows.0.realisasi', [6])
            );
    }

    public function test_kegiatan_jadwals_across_operasi_har_and_k3_sync_5s5r_realisasi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        OperasiProgram5s5rItem::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'day' => 2,
            'shift' => 'Pagi',
            'tanggal' => '2026-12-02',
            'minggu' => 1,
            'program' => 'Ringkas',
            'input_by' => $superAdmin->id,
        ]);

        HarProgram5s5rItem::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'day' => 7,
            'shift' => 'Pagi',
            'tanggal' => '2026-12-07',
            'minggu' => 1,
            'program' => 'Resik',
            'input_by' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.kegiatan.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows', function ($rows): bool {
                    $row = collect($rows)->first(fn ($r): bool => str_contains(strtolower((string) ($r['kegiatan'] ?? '')), '5s'));

                    return $row !== null
                        && in_array(2, (array) ($row['jadwal_input'] ?? []), true)
                        && in_array(2, (array) ($row['jadwal'] ?? []), true);
                })
            );

        $this->actingAs($superAdmin)
            ->get(route('har.jadwal.harian.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows', function ($rows): bool {
                    $row = collect($rows)->first(fn ($r): bool => str_contains(strtolower((string) ($r['kegiatan'] ?? '')), '5s'));

                    return $row !== null
                        && in_array(7, (array) ($row['jadwal_input'] ?? []), true)
                        && in_array(7, (array) ($row['jadwal'] ?? []), true);
                })
            );

        $this->actingAs($superAdmin)
            ->get(route('k3.jadwal.kegiatan-rutin.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows', function ($rows): bool {
                    $row = collect($rows)->first(fn ($r): bool => str_contains(strtolower((string) ($r['kegiatan'] ?? '')), '5s'));

                    return $row !== null
                        && in_array(2, (array) ($row['jadwal_input'] ?? []), true)
                        && in_array(7, (array) ($row['jadwal_input'] ?? []), true);
                })
            );
    }

    public function test_har_patrol_check_and_meeting_pemeliharaan_jadwals_sync_realisasi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $harUser = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $harEmp = Employee::factory()->forUnit($unit)->create([
            'user_id' => $harUser->id,
            'name' => 'Teknisi HAR Patrol',
            'position' => 'Operator',
            'is_active' => true,
        ]);

        $machine = Machine::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        HarPatrolCheckReading::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'year' => 2026,
            'month' => 12,
            'day' => 8,
            'values' => ['temp' => '72'],
            'input_by' => $harUser->id,
        ]);

        HarJadwalPatrolCheck::query()->create([
            'unit_id' => $unit->id,
            'employee_id' => $harEmp->id,
            'year' => 2026,
            'month' => 12,
            'rencana' => ['8' => '1'],
            'realisasi' => [],
            'input_by' => $superAdmin->id,
        ]);

        HarDailyMeeting::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'tanggal' => '2026-12-09',
            'acara' => 'Briefing Pemeliharaan Harian',
            'peserta' => [],
            'eviden' => [],
            'input_by' => $harUser->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('har.jadwal.patrol-check.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('har/jadwal/patrol-check/index')
                ->where('rows.0.realisasi_input', [8])
                ->where('rows.0.realisasi.8', 1)
            );

        $this->actingAs($superAdmin)
            ->get(route('har.jadwal.meeting-pemeliharaan.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('har/jadwal/meeting-pemeliharaan/index')
                ->where('rows.0.realisasi_input', [9])
                ->where('rows.0.realisasi.9', 1)
            );
    }

    public function test_k3_patrol_check_pekerjaan_rutin_and_time_frame_sync_from_inspections(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $apar = FireExtinguisher::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
        FireExtinguisherCheck::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'fire_extinguisher_id' => $apar->id,
            'tgl_periksa' => '2026-12-10',
            'kondisi_tabung' => 'Baik',
            'input_by' => $superAdmin->id,
        ]);

        K3HydrantInspection::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'no_urut' => 1,
            'lokasi' => 'Area Sentral',
            'tanggal' => '2026-12-11',
            'input_by' => $superAdmin->id,
        ]);

        K3ActivityType::query()->create([
            'unit_id' => $unit->id,
            'code' => 'APAR',
            'name' => 'Inspeksi APAR Bulanan',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('k3.jadwal.patrol-check.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('k3/jadwal/patrol-check/index')
                ->where('rows.6.realisasi_input', [11])
                ->where('rows.8.realisasi_input', [10])
            );

        $this->actingAs($superAdmin)
            ->get(route('k3.jadwal.pekerjaan-rutin.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('k3/jadwal/pekerjaan-rutin/index')
                ->where('rows.4.realisasi_input', [11])
                ->where('rows.7.realisasi_input', [10])
            );

        $this->actingAs($superAdmin)
            ->get(route('k3.input.time-frame.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('k3/input/time-frame/index')
                ->where('rows.0.realisasi_input', [10])
                ->where('rows.0.realisasi', [10])
            );
    }

    public function test_pdm_and_logistik_5s5r_jadwals_sync_realisasi_from_field_inputs(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        PdmFormDocument::query()->create([
            'unit_id' => $unit->id,
            'form' => 'checklist-5s5r',
            'year' => 2026,
            'month' => 12,
            'subject' => '',
            'header' => ['tanggal' => '2026-12-12'],
            'input_by' => $superAdmin->id,
        ]);

        LogistikJadwalRow::query()->create([
            'unit_id' => $unit->id,
            'jadwal' => 'inspeksi-5s5r',
            'year' => 2026,
            'month' => 12,
            'nama' => 'Area Gudang Utama',
            'days' => ['13' => 'D'],
            'sort_order' => 0,
            'input_by' => $superAdmin->id,
        ]);

        LogistikJadwalRow::query()->create([
            'unit_id' => $unit->id,
            'jadwal' => '5s5r',
            'year' => 2026,
            'month' => 12,
            'nama' => 'Penerapan 5S5R Gudang',
            'days' => ['13' => 'R'],
            'target' => 2,
            'sort_order' => 0,
            'input_by' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('pdm.jadwal.program-5s-5r.index', [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pdm/jadwal/program-5s-5r/index')
                ->where('rows.0.realisasi_input', [12])
                ->where('rows.0.realisasi', [12])
            );

        $this->actingAs($superAdmin)
            ->get(route('logistik.jadwal.sheet.index', [
                'jadwal' => '5s5r',
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('logistik/jadwal/5s5r/index')
                ->where('rows.0.synced_days', [13])
                ->where('rows.0.days.13', 'D')
                ->where('rows.0.days_manual.13', 'R')
            );
    }
}
