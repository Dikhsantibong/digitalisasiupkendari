<?php

namespace Tests\Feature\UpKendari;

use App\Enums\ContractStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Enums\UnitType;
use App\Enums\UpKendariPosition;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\SlaDocument;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Reports\SlaDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Menu Koordinator Project of UP Kendari (user, 2026-12-29): Absensi, Rincian
 * Tenaga Kerja from Master Pegawai, SLA and the Laporan Koordinator Project
 * (its cover only), over UP Kendari and every open pembangkit.
 */
class KoordinatorTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $up;

    private Unit $wuawua;

    private Unit $closed;

    private User $koordinator;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 01:00:00');
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $this->wuawua = Unit::factory()->forServiceUnit($ul)->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'type' => UnitType::Pltd, 'is_active' => true]);
        $this->closed = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTM Rahasia', 'type' => UnitType::Pltm, 'is_active' => false]);
        $this->up = Unit::factory()->create(['code' => 'UP-KENDARI', 'name' => 'UP Kendari', 'type' => UnitType::Up, 'service_unit_id' => null, 'is_active' => true]);
        $this->koordinator = $this->userWithRole(RoleName::ProjectKoordinatorUp, $this->up);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function employee(Unit $unit, string $name, string $position, array $attributes = []): Employee
    {
        return Employee::factory()->forUnit($unit)->create(['name' => $name, 'position' => $position, 'is_active' => true, 'regu' => null, 'is_shift_leader' => false, ...$attributes]);
    }

    private function schedule(Employee $employee, string $date, string $code, bool $attended = false): void
    {
        $codeId = AttendanceCode::query()->firstOrCreate(['code' => $code], ['label' => $code, 'hitung_hadir' => in_array($code, ['P', 'S', 'M'], true), 'is_active' => true, 'sort_order' => 1])->id;
        $schedule = WorkSchedule::query()->firstOrCreate(['unit_id' => $employee->unit_id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::Shift]);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => $date, 'attendance_code_id' => $codeId]);

        if ($attended) {
            EmployeePresence::factory()->create(['unit_id' => $employee->unit_id, 'employee_id' => $employee->id, 'work_date' => $date]);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return [
            'absensi' => ['up-kendari.koordinator.absensi.index'],
            'absensi pdf' => ['up-kendari.koordinator.absensi.pdf'],
            'tenaga kerja' => ['up-kendari.koordinator.tenaga-kerja.index'],
            'tenaga kerja pdf' => ['up-kendari.koordinator.tenaga-kerja.pdf'],
            'sla' => ['sla.combined.index'],
            'laporan' => ['up-kendari.koordinator.laporan.index'],
            'laporan pdf' => ['up-kendari.koordinator.laporan.pdf'],
        ];
    }

    #[DataProvider('pages')]
    public function test_the_menu_is_of_the_project_koordinator_and_the_super_admin_only(string $route): void
    {
        $this->actingAs($this->koordinator)->get(route($route))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get(route($route))->assertOk();

        foreach ([RoleName::AdminProjectUp, RoleName::KoordinatorCbmPdmUp, RoleName::PegawaiUp] as $role) {
            $this->actingAs($this->userWithRole($role, $this->up))->get(route($route))->assertForbidden();
        }
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->wuawua))->get(route($route))->assertForbidden();
    }

    public function test_the_migration_gives_the_permission_to_the_project_koordinator_only(): void
    {
        Permission::query()->where('name', PermissionName::UpKendariKoordinatorView->value)->delete();
        $before = Role::query()->where('name', RoleName::ProjectKoordinatorUp->value)->sole()->permissions()->count();

        $migration = require database_path('migrations/2026_12_29_090000_add_up_kendari_koordinator_permission.php');
        $migration->up();
        $migration->up();

        $holders = Role::query()->whereRelation('permissions', 'name', PermissionName::UpKendariKoordinatorView->value)->pluck('name')->all();
        $this->assertSame([RoleName::ProjectKoordinatorUp->value], array_values(array_diff($holders, [RoleName::SuperAdmin->value])));
        $this->assertSame($before + 1, Role::query()->where('name', RoleName::ProjectKoordinatorUp->value)->sole()->permissions()->count());
    }

    public function test_each_team_of_up_kendari_opens_only_its_own_menu(): void
    {
        $cbmPdm = ['up-kendari.dashboard', 'up-kendari.jadwal.index', 'up-kendari.project.index', 'up-kendari.formulir.index', 'up-kendari.laporan.index'];

        foreach ([RoleName::KoordinatorCbmPdmUp, RoleName::OfficerCbmPdmUp] as $role) {
            $this->actingAs($this->userWithRole($role, $this->up));
            foreach ($cbmPdm as $route) {
                $this->get(route($route))->assertOk();
            }
        }
        foreach ([RoleName::ProjectKoordinatorUp, RoleName::AdminProjectUp, RoleName::PegawaiUp] as $role) {
            $this->actingAs($this->userWithRole($role, $this->up));
            foreach ($cbmPdm as $route) {
                $this->get(route($route))->assertForbidden();
            }
            // Their own dashboard and absensi stay.
            $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('scope.up_kendari', false));
            $this->get(route('operator.presensi.index'))->assertOk();
        }
    }

    public function test_the_migration_limits_the_roles_that_exist(): void
    {
        $role = fn (RoleName $name): Role => Role::query()->where('name', $name->value)->sole();
        $menus = Permission::query()->where('name', 'like', 'up_kendari.%')->where('name', '!=', PermissionName::UpKendariKoordinatorView->value)->pluck('id');
        $extra = Permission::query()->where('name', PermissionName::MonitoringView->value)->pluck('id');
        foreach ([RoleName::PegawaiUp, RoleName::AdminProjectUp, RoleName::ProjectKoordinatorUp, RoleName::ManagerUp] as $name) {
            $role($name)->permissions()->syncWithoutDetaching($menus->merge($extra));
        }
        $team = $role(RoleName::OfficerCbmPdmUp)->permissions()->count();

        (require database_path('migrations/2026_12_29_100000_limit_up_kendari_menus_to_their_own_team.php'))->up();

        foreach ([RoleName::PegawaiUp, RoleName::AdminProjectUp, RoleName::ManagerUp] as $name) {
            $this->assertSame(0, $role($name)->permissions()->whereKey($menus)->count());
            // Whatever else Role & Akses gave stays.
            $this->assertSame(1, $role($name)->permissions()->whereKey($extra)->count());
        }
        $this->assertEqualsCanonicalizing(
            array_column(RoleName::ProjectKoordinatorUp->defaultPermissions(), 'value'),
            $role(RoleName::ProjectKoordinatorUp)->permissions()->pluck('name')->all(),
        );
        $this->assertSame($team, $role(RoleName::OfficerCbmPdmUp)->permissions()->count());
        $this->assertSame(RoleName::ProjectKoordinatorUp->description(), $role(RoleName::ProjectKoordinatorUp)->description);
    }

    public function test_absensi_recaps_the_month_per_unit(): void
    {
        $operator = $this->employee($this->wuawua, 'Operator Satu', 'Operator', ['regu' => 'A']);
        $this->schedule($operator, '2026-12-01', 'P', attended: true);
        $this->schedule($operator, '2026-12-02', 'P');
        $this->schedule($operator, '2026-12-03', 'SKT');
        $this->employee($this->up, 'Officer Satu', UpKendariPosition::OfficerCbmPdm->value);
        $this->employee($this->closed, 'Pegawai Rahasia', 'Operator', ['regu' => 'A']);

        $this->actingAs($this->koordinator)->get(route('up-kendari.koordinator.absensi.index'))->assertOk()
            ->assertDontSee('Rahasia')
            ->assertInertia(fn ($page) => $page
                ->component('up-kendari/koordinator/absensi/index')
                ->where('filters', ['unit_id' => 'all', 'month' => 12, 'year' => 2026])
                ->where('options.units', [['id' => $this->up->id, 'name' => 'UP Kendari'], ['id' => $this->wuawua->id, 'name' => 'PLTD Wua-Wua']])
                ->where('groups.0.employees.0.name', 'Officer Satu')
                ->where('groups.1.unit.name', 'PLTD Wua-Wua')
                ->where('groups.1.employees.0.name', 'Operator Satu')
                ->where('groups.1.employees.0.percent', 50)
                ->where('groups.1.totals', ['pegawai' => 1, 'jadwal_kerja' => 2, 'hadir' => 1, 'terlambat' => 0, 'tidak_hadir' => 1, 'sakit' => 1, 'izin' => 0, 'cuti' => 0, 'alpha' => 0, 'percent' => 50])
                ->where('totals.pegawai', 2)
                ->where('totals.percent', 50)
                ->has('days', 31)
                ->has('codes')
                ->has('sheets', 2)
                ->where('sheets.1.unit.name', 'PLTD Wua-Wua')
                ->where('sheets.1.sections.0.employees.0.cells.1', 'P')
                ->where('sheets.1.sections.0.employees.0.presence.1.in', fn ($in): bool => is_string($in) && $in !== ''));

        $this->get(route('up-kendari.koordinator.absensi.index', ['unit_id' => $this->up->id, 'month' => 11, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('groups', 1)->where('filters', ['unit_id' => $this->up->id, 'month' => 11, 'year' => 2026])->where('totals.percent', null));
        $this->get(route('up-kendari.koordinator.absensi.index', ['unit_id' => $this->closed->id]))->assertForbidden();
    }

    public function test_absensi_prints_the_recap_and_the_days_of_one_unit(): void
    {
        $operator = $this->employee($this->wuawua, 'Operator Satu', 'Operator', ['regu' => 'A']);
        $this->schedule($operator, '2026-12-01', 'P', attended: true);
        $this->actingAs($this->koordinator);

        $layout = $this->getJson(route('up-kendari.koordinator.absensi.pdf', ['layout' => 1]))->assertOk()->json();
        $this->assertStringContainsString('REKAP ABSENSI TENAGA KERJA', $layout['html']);
        $this->assertStringContainsString('PERIODE : DESEMBER 2026', $layout['html']);
        $this->assertStringContainsString('JUMLAH SELURUH UNIT (1 orang)', $layout['html']);
        $this->assertSame('rekap-absensi-tenaga-kerja-semua-unit-2026-12', $layout['filename']);

        $pdf = $this->get(route('up-kendari.koordinator.absensi.harian', ['unit_id' => $this->wuawua->id]))->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->get(route('up-kendari.koordinator.absensi.harian'))->assertNotFound();
    }

    public function test_rincian_tenaga_kerja_comes_from_master_pegawai(): void
    {
        $officer = $this->employee($this->up, 'Officer Satu', UpKendariPosition::OfficerCbmPdm->value);
        $leader = $this->employee($this->up, 'Zulkifli', UpKendariPosition::ProjectKoordinator->value);
        $operator = $this->employee($this->wuawua, 'Operator Satu', 'Operator', ['regu' => 'A', 'contract_status' => ContractStatus::Pkwt, 'phone' => '081200000001']);
        $operator->certificates()->create(['name' => 'Operator Muda', 'valid_until' => '2026-01-31']);
        $this->employee($this->wuawua, 'Pegawai Nonaktif', 'Operator', ['regu' => 'B', 'is_active' => false]);
        $this->employee($this->closed, 'Pegawai Rahasia', 'Operator', ['regu' => 'A']);

        $this->actingAs($this->koordinator)->get(route('up-kendari.koordinator.tenaga-kerja.index'))->assertOk()
            ->assertDontSee('Rahasia')
            ->assertInertia(fn ($page) => $page
                ->component('up-kendari/koordinator/tenaga-kerja/index')
                ->has('groups', 2)
                ->where('groups.0.employees', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$leader->id, $officer->id])
                // The Tim CBM PDM is listed once, at UP Kendari.
                ->where('groups.1.employees', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$operator->id])
                ->where('groups.1.employees.0.contract_status', ContractStatus::Pkwt->label())
                ->where('groups.1.employees.0.phone', '081200000001')
                ->where('groups.1.employees.0.certificates', [['name' => 'Operator Muda', 'valid_until' => '2026-01-31', 'expired' => true]]));

        $layout = $this->getJson(route('up-kendari.koordinator.tenaga-kerja.pdf', ['layout' => 1, 'unit_id' => $this->wuawua->id]))->assertOk()->json();
        $this->assertSame(['landscape', 'rincian-tenaga-kerja-pltd-wua-wua'], [$layout['orientation'], $layout['filename']]);
        $this->assertStringContainsString('PLTD WUA-WUA (1 ORANG)', $layout['html']);
        $this->assertStringContainsString('Operator Muda (Kadaluarsa)', $layout['html']);
        $this->assertStringNotContainsString('Officer Satu', $layout['html']);
    }

    public function test_the_sla_of_every_open_pembangkit_is_read_only(): void
    {
        $this->actingAs($this->koordinator)->get(route('sla.combined.index', ['unit_id' => $this->wuawua->id, 'month' => 11, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('options.units', [['id' => $this->wuawua->id, 'name' => 'PLTD Wua-Wua']])
                ->where('document.can_write', false));
        $this->get(route('sla.combined.data', ['unit_id' => $this->wuawua->id]))->assertOk()->assertJsonPath('unit', 'PLTD Wua-Wua');
        $this->get(route('sla.combined.index', ['unit_id' => $this->closed->id]))->assertForbidden();
        $this->get(route('sla.combined.index', ['unit_id' => $this->up->id]))->assertForbidden();
        $this->get(route('sla.show', ['divisi' => 'operasi', 'unit_id' => $this->wuawua->id]))->assertForbidden();

        $target = ['scope' => 'gabungan', 'unit_id' => $this->wuawua->id, 'month' => 11, 'year' => 2026];
        $this->post(route('sla.document.store'), [...$target, 'format' => 'html', 'content_html' => '<p>Ubah</p>'])->assertForbidden();
        $this->post(route('sla.document.regenerate'), $target)->assertForbidden();
        $this->assertSame(0, SlaDocument::query()->count());

        // The Project Leader still edits the SLA of their own unit, and nobody else's.
        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $this->wuawua))
            ->get(route('sla.combined.index', ['unit_id' => $this->wuawua->id]))
            ->assertInertia(fn ($page) => $page->where('document.can_write', true)->has('options.units', 1));
        $this->post(route('sla.document.store'), [...$target, 'format' => 'html', 'content_html' => '<p>Ubah</p>'])->assertRedirect();
        $this->assertSame(SlaDocumentBuilder::BODY_VERSION, SlaDocument::query()->sole()->content_version);
    }

    public function test_the_laporan_is_only_its_cover_for_now(): void
    {
        $this->actingAs($this->koordinator)->get(route('up-kendari.koordinator.laporan.index', ['month' => 11, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('up-kendari/koordinator/laporan/index')
                ->where('filters', ['month' => 11, 'year' => 2026])
                ->where('content', fn (string $html): bool => str_contains($html, 'LAPORAN<br>KOORDINATOR PROJECT<br>UP KENDARI')
                    && str_contains($html, 'NOVEMBER 2026')
                    && substr_count($html, 'class="pdm-section"') === 1));

        $pdf = $this->get(route('up-kendari.koordinator.laporan.pdf', ['month' => 11, 'year' => 2026, 'download' => 1]))->assertOk();
        $this->assertSame('attachment; filename="laporan-koordinator-project-up-kendari-2026-11.pdf"', $pdf->headers->get('Content-Disposition'));
        $this->assertSame(1, preg_match_all('#/Type\s*/Page\b(?!s)#', (string) $pdf->getContent()));
    }
}
