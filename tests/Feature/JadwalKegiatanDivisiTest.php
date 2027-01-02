<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Http\Controllers\K3\KegiatanRutinController;
use App\Http\Controllers\Pdm\JadwalHarianController as PdmJadwalHarianController;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\HarDailyMeeting;
use App\Models\HarJadwalHarian;
use App\Models\HarVibration;
use App\Models\K3DokumenIk;
use App\Models\K3KegiatanRutin;
use App\Models\LogistikJadwalRow;
use App\Models\Machine;
use App\Models\OperasiJadwalKegiatan;
use App\Models\OperasiPermitToWork;
use App\Models\OperatorOpname;
use App\Models\PdmJadwalHarian;
use App\Models\PdmPermitToWork;
use App\Models\Unit;
use App\Services\Har\HarReportBuilder;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Support\LogistikJadwal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Every divisi plans its Jadwal Kegiatan as I. Harian, II. Mingguan,
 * III. Bulanan and IV. Non Rutin (user, 2026-11-25).
 */
class JadwalKegiatanDivisiTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const GROUPS = ['harian', 'mingguan', 'bulanan', 'non_rutin'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    /**
     * @return array<string, array{0: RoleName, 1: string, 2: string, 3: class-string}>
     */
    public static function divisi(): array
    {
        return [
            'operasi' => [RoleName::KoordinatorOperasi, 'operasi.jadwal.kegiatan', 'operasi/jadwal/kegiatan/index', OperasiJadwalKegiatan::class],
            'pemeliharaan' => [RoleName::KoordinatorPemeliharaan, 'har.jadwal.harian', 'har/jadwal/harian/index', HarJadwalHarian::class],
            'k3' => [RoleName::KoordinatorK3, 'k3.jadwal.kegiatan-rutin', 'k3/jadwal/kegiatan-rutin/index', K3KegiatanRutin::class],
        ];
    }

    /**
     * @param  class-string  $model
     */
    #[DataProvider('divisi')]
    public function test_the_sheet_has_the_four_groups_saves_and_prints(RoleName $role, string $route, string $component, string $model): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole($role, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)->get(route("{$route}.index", $period))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use ($component): void {
                $page->component($component);
                $groups = array_values(array_unique(array_column($page->toArray()['props']['rows'], 'grup')));
                $this->assertSame(self::GROUPS, $groups);
            });

        $this->actingAs($user)->post(route("{$route}.store"), $period + ['rows' => [
            ['grup' => 'harian', 'kegiatan' => 'Absensi', 'target' => 21, 'jadwal' => [3, 4, 4, 40]],
            ['grup' => 'non_rutin', 'kegiatan' => 'Penanganan gangguan', 'target' => 0, 'jadwal' => [12]],
            // A page opened before the groups sends none: harian.
            ['kegiatan' => 'Tanpa grup', 'target' => 21, 'jadwal' => []],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['harian', 'non_rutin', 'harian'], $model::query()->where('unit_id', $unit->id)->orderBy('sort_order')->pluck('grup')->all());
        $this->assertSame([3, 4], $model::query()->where('kegiatan', 'Absensi')->sole()->jadwal);

        $this->actingAs($user)->get(route("{$route}.index", $period))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 3)->where('rows.1.grup', 'non_rutin')->where('rows.1.realisasi_count', 1));

        $this->actingAs($user)->post(route("{$route}.store"), $period + ['rows' => [['grup' => 'tahunan', 'kegiatan' => 'X', 'target' => 1]]])
            ->assertSessionHasErrors('rows.0.grup');

        $this->actingAs($user)->get(route("{$route}.pdf", $period))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_operasi_jadwal_kegiatan_is_closed_to_other_divisi_and_units(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $other = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))->get(route('operasi.jadwal.kegiatan.index', $period))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $other))->get(route('operasi.jadwal.kegiatan.index', $period))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))->post(route('operasi.jadwal.kegiatan.store'), $period + ['rows' => []])->assertForbidden();
    }

    public function test_pemeliharaan_rows_saved_before_the_groups_stay_harian_and_reach_the_laporan(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        HarJadwalHarian::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'kegiatan' => 'Absensi lama', 'target' => 20, 'rencana_count' => 20, 'realisasi_count' => 2, 'jadwal' => [3, 4], 'sort_order' => 0]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit))
            ->get(route('har.jadwal.harian.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 1)->where('rows.0.grup', 'harian')->where('rows.0.kegiatan', 'Absensi lama'));

        $sections = app(HarReportBuilder::class)->buildJadwalSections($unit, 8, 2026);
        $this->assertSame('Harian', $sections['harian']['groups'][0]['label']);
        $this->assertSame('Absensi lama', $sections['harian']['groups'][0]['rows'][0]['kegiatan']);
    }

    public function test_each_activity_is_ticked_from_its_own_input_only(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $other = Unit::factory()->create(['is_active' => true]);
        foreach ([$unit->id => '2026-08-04', $other->id => '2026-08-20'] as $id => $date) {
            HarDailyMeeting::query()->create(['unit_id' => $id, 'token' => 'uji-'.$id, 'year' => 2026, 'month' => 8, 'tanggal' => $date, 'acara' => 'Safety Briefing', 'waktu' => '08:00', 'tempat' => 'Kantor', 'peserta' => [], 'eviden' => []]);
        }
        K3DokumenIk::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'judul' => 'IK uji', 'tanggal' => '2026-08-06', 'sections' => []]);
        OperatorOpname::query()->create(['unit_id' => $unit->id, 'tanggal' => '2026-08-07', 'jenis' => 'kwh', 'data' => []]);
        PdmPermitToWork::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'uraian' => 'PTW', 'tanggal' => '2026-08-11']);
        LogistikJadwalRow::query()->create(['unit_id' => $unit->id, 'jadwal' => 'meeting', 'year' => 2026, 'month' => 8, 'nama' => 'PIC', 'days' => ['12' => 'D', '13' => 'R'], 'sort_order' => 0]);

        $days = fn (string $module, string ...$kegiatan): array => app(JadwalRealisasiSync::class)
            ->kegiatanDaysForRows($module, $unit->id, 2026, 8, array_map(fn (string $k): array => ['kegiatan' => $k], $kegiatan));

        $this->assertSame([[4], [6], []], $days('k3', 'Daily Meeting / Safety Briefing', 'Pembuatan IK / review IK K3L KIT', 'Input data rutin aplikasi online pembangkit'));
        $this->assertSame([[7], []], $days('operasi', 'Pencatatan kWh, BBM & pelumas harian', 'Laporan harian operasi'));
        $this->assertSame([[4], []], $days('har', 'Daily Meeting / Safety Breefing', 'Pembersihan panel GCP & body mesin'));
        $this->assertSame([[11], []], $days('pdm', 'Permit to work (PTW)', 'Daily Meeting / Safety Breefing'));
        // A rencana alone is not realisasi, and the PTW PdM saved itself is not Logistik's.
        $this->assertSame([[12], []], $days('logistik', 'Daily Meeting / Safety Briefing', 'Permit to work (PTW)'));

        // The PTW of Operasi counts for every bagian, in place of what PdM saved itself before (user, 2027-01-02).
        foreach ([[$unit->id, '2026-08-14'], [$other->id, '2026-08-15']] as [$id, $date]) {
            OperasiPermitToWork::query()->create(['unit_id' => $id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'uraian' => 'PTW', 'tanggal' => $date]);
        }
        foreach (['operasi', 'har', 'pdm', 'logistik'] as $module) {
            $this->assertSame([[14]], $days($module, 'Permit to work (PTW)'), $module);
        }
    }

    public function test_realisasi_equals_the_ticks_shown_on_the_page_and_the_pdf_weekend_included(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        // Friday 7 and Saturday 8 August 2026.
        foreach (['2026-08-07', '2026-08-08'] as $date) {
            $employee = Employee::factory()->create(['unit_id' => $unit->id]);
            EmployeePresence::query()->create(['unit_id' => $unit->id, 'employee_id' => $employee->id, 'work_date' => $date, 'check_in_at' => $date.' 00:00:00', 'check_in_latitude' => 0, 'check_in_longitude' => 0, 'check_in_distance_m' => 0, 'late_minutes' => 0]);
        }
        K3KegiatanRutin::query()->create($period + ['grup' => 'harian', 'no_urut' => 1, 'kegiatan' => 'Absensi', 'target' => 21, 'jadwal' => [3], 'sort_order' => 0]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))->get(route('k3.jadwal.kegiatan-rutin.index', $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows.0.jadwal_manual', [3])->where('rows.0.jadwal_input', [7, 8])
                ->where('rows.0.jadwal', [3, 7, 8])->where('rows.0.realisasi_count', 3)->has('today'));

        [$view, $data] = app(KegiatanRutinController::class)->pdfView($unit, 8, 2026);
        $html = view($view, $data)->render();
        $this->assertSame(3, substr_count($html, '✓'));
        $this->assertStringNotContainsString('<td style="font-weight: bold;">1</td>', $html);
    }

    public function test_pemeliharaan_laporan_and_pdm_sheet_read_the_same_inputs(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $machine = Machine::factory()->create(['unit_id' => $unit->id]);
        HarVibration::query()->create(['unit_id' => $unit->id, 'machine_id' => $machine->id, 'test_date' => '2026-08-05', 'measurements' => []]);
        HarJadwalHarian::query()->create($period + ['no_urut' => 1, 'kegiatan' => 'Pengecekan vibrasi', 'target' => 21, 'rencana_count' => 21, 'realisasi_count' => 1, 'jadwal' => [3], 'sort_order' => 0]);
        PdmJadwalHarian::query()->create($period + ['kategori' => 'I. Harian', 'is_category_header' => true, 'no_urut' => 'I', 'kegiatan' => 'Pengukuran Vibrasi', 'target' => 0, 'rencana_count' => 0, 'jadwal' => [], 'sort_order' => 0]);
        PdmJadwalHarian::query()->create($period + ['kategori' => 'I. Harian', 'is_category_header' => false, 'no_urut' => '1', 'kegiatan' => 'Pengukuran Vibrasi', 'target' => 21, 'rencana_count' => 21, 'jadwal' => [4], 'sort_order' => 1]);

        $row = app(HarReportBuilder::class)->buildJadwalSections($unit, 8, 2026)['harian']['groups'][0]['rows'][0];
        $this->assertSame([3, 5], $row['jadwal']);
        $this->assertSame(2, $row['realisasi_count']);

        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $this->actingAs($pdm)->get(route('pdm.jadwal.harian.index', $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows.0.jadwal', [])
                ->where('rows.1.jadwal_manual', [4])->where('rows.1.jadwal_input', [5])->where('rows.1.jadwal', [4, 5])->where('rows.1.realisasi_count', 2));

        [$view, $data] = app(PdmJadwalHarianController::class)->pdfView($unit, 8, 2026);
        $this->assertSame(2, substr_count(view($view, $data)->render(), '✓'));
        // Reading never writes the synced days into the saved sheet.
        $this->assertSame([4], PdmJadwalHarian::query()->where('is_category_header', false)->sole()->jadwal);
    }

    public function test_days_from_the_input_stay_adjustable_by_hand_in_every_divisi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        foreach (['2026-08-06', '2026-08-07', '2026-08-08'] as $date) {
            $employee = Employee::factory()->create(['unit_id' => $unit->id]);
            EmployeePresence::query()->create(['unit_id' => $unit->id, 'employee_id' => $employee->id, 'work_date' => $date, 'check_in_at' => $date.' 00:00:00', 'check_in_latitude' => 0, 'check_in_longitude' => 0, 'check_in_distance_m' => 0, 'late_minutes' => 0]);
        }
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin));
        $row = ['kegiatan' => 'Absensi', 'target' => 21, 'jadwal' => [3], 'jadwal_off' => [7]];

        foreach (['k3.jadwal.kegiatan-rutin', 'operasi.jadwal.kegiatan', 'har.jadwal.harian', 'pdm.jadwal.harian'] as $name) {
            $this->post(route($name.'.store'), $period + ['rows' => [$row + ['kategori' => 'I. Harian', 'no_urut' => '1']]])->assertSessionHasNoErrors();
            $this->get(route($name.'.index', $period))->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows.0.jadwal', [3, 6, 8])->where('rows.0.jadwal_input', [6, 8])
                ->where('rows.0.jadwal_off', [7])->where('rows.0.realisasi_count', 3));
        }

        foreach ([KegiatanRutinController::class, PdmJadwalHarianController::class] as $controller) {
            [$view, $data] = app($controller)->pdfView($unit, 8, 2026);
            $this->assertSame(3, substr_count(view($view, $data)->render(), '✓'));
        }
        $this->assertSame([3, 6, 8], app(HarReportBuilder::class)->buildJadwalSections($unit, 8, 2026)['harian']['groups'][0]['rows'][0]['jadwal']);

        // A page opened before the update sends no jadwal_off: the choice is kept.
        $saved = K3KegiatanRutin::query()->sole();
        $this->post(route('k3.jadwal.kegiatan-rutin.store'), $period + ['rows' => [['id' => $saved->id, 'kegiatan' => 'Absensi', 'target' => 21, 'jadwal' => [3]]]]);
        $this->assertSame([7], $saved->refresh()->jadwal_off);

        $this->post(route('logistik.jadwal.sheet.store', 'kegiatan'), $period + ['rows' => [['nama' => 'Absensi', 'section' => null, 'days' => ['3' => 'D'], 'jadwal_off' => [7]]]])->assertSessionHasNoErrors();
        $this->get(route('logistik.jadwal.sheet.index', ['jadwal' => 'kegiatan', ...$period]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.0.days', ['3' => 'D', '6' => 'D', '8' => 'D'])->where('rows.0.jadwal_off', [7])->where('rows.0.summary.realisasi', 3));
    }

    public function test_logistik_kegiatan_shows_its_inputs_as_realisasi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $base = ['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'sort_order' => 0];
        LogistikJadwalRow::query()->create($base + ['jadwal' => 'kegiatan', 'section' => 'mesin', 'nama' => 'Laporan Data Aplikasi Online', 'days' => ['3' => 'R', '4' => 'R']]);
        LogistikJadwalRow::query()->create($base + ['jadwal' => 'input-aplikasi', 'nama' => 'ELIPS', 'days' => ['4' => 'D']]);

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('logistik.jadwal.sheet.index', ['jadwal' => 'kegiatan', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows.0.days', ['3' => 'R', '4' => 'D'])->where('rows.0.days_manual', ['3' => 'R', '4' => 'R'])
                ->where('rows.0.synced_days', [4])->where('rows.0.summary.realisasi', 1));
    }

    public function test_pdm_and_logistik_use_harian_mingguan_bulanan_and_non_rutin(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($pdm)->get(route('pdm.jadwal.harian.index', $period))
            ->assertInertia(function (AssertableInertia $page): void {
                $headings = array_column(array_filter($page->toArray()['props']['rows'], fn (array $r): bool => $r['is_category_header']), 'kategori');
                $this->assertSame(['I. Harian', 'II. Mingguan', 'III. Bulanan', 'IV. Non Rutin'], $headings);
            });

        // A month saved before the Non Rutin group gets its empty heading.
        PdmJadwalHarian::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 9, 'kategori' => 'I. MESIN', 'is_category_header' => true, 'no_urut' => 'I', 'kegiatan' => 'MESIN', 'target' => 20, 'rencana_count' => 20, 'jadwal' => [], 'sort_order' => 0]);
        $this->actingAs($pdm)->get(route('pdm.jadwal.harian.index', ['month' => 9] + $period))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 2)->where('rows.0.kategori', 'I. MESIN')->where('rows.1.kategori', 'IV. Non Rutin')->where('rows.1.id', null));

        $this->assertSame(['Harian', 'Mingguan', 'Bulanan', 'Non Rutin'], array_column(LogistikJadwal::sections('kegiatan'), 'title'));
    }
}
