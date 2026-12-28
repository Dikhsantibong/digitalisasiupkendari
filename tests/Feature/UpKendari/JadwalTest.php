<?php

namespace Tests\Feature\UpKendari;

use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Http\Controllers\UpKendari\JadwalController;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\UpKendariJadwalRow;
use App\Models\UpKendariJadwalSheet;
use App\Models\User;
use App\Services\Dashboard\SuperAdminOversight;
use App\Services\Notifications\ScheduleReminders;
use App\Services\UpKendari\JadwalSheet;
use App\Support\UpKendariJadwal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Menu Jadwal of UP Kendari (user, 2026-12-24): CBM Quarterly 2026, Tim CBM PDM
 * dan MATLEV 2027 and Pengujian Air Pendingin 2027, with the pembangkit of the
 * Master Unit as rows.
 */
class JadwalTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $up;

    /** @var array<string, Unit> */
    private array $sites = [];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-24 01:00:00');
        $this->seedAccessControl();

        $wuawua = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $kolaka = ServiceUnit::factory()->create(['name' => 'UL PLTD Kolaka']);
        foreach ([
            'PLTD-WUAWUA' => ['PLTD Wua-Wua', $wuawua],
            'PLTD-LANGARA' => ['PLTD Langara', $wuawua],
            'PLTM-MIKUASI' => ['PLTM Mikuasi', $kolaka],
            'PLTD-KOLAKA' => ['PLTD Kolaka', $kolaka],
        ] as $code => [$name, $serviceUnit]) {
            $this->sites[$code] = Unit::factory()->forServiceUnit($serviceUnit)->create(['code' => $code, 'name' => $name, 'type' => UnitType::Pltd, 'is_active' => true]);
        }
        $this->up = Unit::factory()->create(['code' => 'UP-KENDARI', 'name' => 'UP Kendari', 'type' => UnitType::Up, 'service_unit_id' => null, 'is_active' => true]);
        $this->user = $this->userWithRole(RoleName::OfficerCbmPdmUp, $this->up);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sheets(): array
    {
        return [
            'cbm quarterly' => ['cbm-quarterly', 'JADWAL CONDITION BASED MAINTENANCE QUARTERLY TAHUN 2026'],
            'tim cbm pdm' => ['tim-cbm-pdm', 'JADWAL TIM CBM PDM DAN MATLEV UNIT PEMBANGKITAN KENDARI TAHUN 2027'],
            'air pendingin' => ['air-pendingin', 'JADWAL CBM PENGUJIAN KUALITAS AIR PENDINGIN ENGINE UNIT PEMBANGKITAN KENDARI TAHUN 2027'],
        ];
    }

    #[DataProvider('sheets')]
    public function test_the_page_and_pdf_show_the_plan_the_user_gave(string $jadwal, string $heading): void
    {
        $this->runPlanMigration();

        $this->actingAs($this->user)->get(route('up-kendari.jadwal.index'))
            ->assertOk()->assertInertia(fn ($page) => $page->component('up-kendari/jadwal/index'));

        // Without a year it opens on the year that has a plan (2027 is made in 2026).
        $this->actingAs($this->user)->get(route('up-kendari.jadwal.sheet.index', $jadwal))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component("up-kendari/jadwal/{$jadwal}/index")
                ->where('can_write', true)
                ->where('jadwal.heading', fn ($lines): bool => collect($lines)->contains($heading))
                ->where('sheet.rows', fn ($rows): bool => collect($rows)->firstWhere('name', 'PLTD Kolaka')['rencana'] === ['cbm-quarterly' => ['4-5', '9-2', '12-2'], 'tim-cbm-pdm' => ['3-4', '9-4'], 'air-pendingin' => ['1-2', '2-2', '3-2', '4-2', '5-2', '6-2', '7-2', '8-2', '9-2']][$jadwal]));

        $this->actingAs($this->user)->get(route('up-kendari.jadwal.sheet.pdf', $jadwal))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_rows_follow_the_master_unit_per_unit_layanan(): void
    {
        $names = fn (): array => collect($this->sheet('cbm-quarterly', 2026)['rows'])->map(fn (array $row): string => "{$row['no']}. {$row['name']} ({$row['group']})")->all();

        $this->assertSame([
            '1. PLTD Kolaka (UL PLTD Kolaka)',
            '2. PLTM Mikuasi (UL PLTD Kolaka)',
            '3. PLTD Langara (UL PLTD Wua Wua)',
            '4. PLTD Wua-Wua (UL PLTD Wua Wua)',
        ], $names(), 'UP Kendari itself is not a pembangkit');

        // A new unit appears by itself; a closed one disappears, with or without a plan (user, 2026-12-28).
        Unit::factory()->forServiceUnit($this->sites['PLTD-KOLAKA']->serviceUnit)->create(['name' => 'PLTG Kolaka', 'is_active' => true]);
        $this->sites['PLTM-MIKUASI']->update(['is_active' => false]);
        $this->sites['PLTD-LANGARA']->update(['is_active' => false]);
        UpKendariJadwalRow::factory()->create(['year' => 2026, 'unit_id' => $this->up->id, 'site_unit_id' => $this->sites['PLTD-LANGARA']->id]);

        $this->assertSame([
            '1. PLTD Kolaka (UL PLTD Kolaka)',
            '2. PLTG Kolaka (UL PLTD Kolaka)',
            '3. PLTD Wua-Wua (UL PLTD Wua Wua)',
        ], $names());

        // Its plan is kept and is back when the unit is opened.
        $this->sites['PLTD-LANGARA']->update(['is_active' => true]);
        $langara = collect($this->sheet('cbm-quarterly', 2026)['rows'])->firstWhere('name', 'PLTD Langara');
        $this->assertNotSame([], $langara['rencana']);
    }

    public function test_saving_keeps_rencana_and_realisasi_per_unit_and_year_and_is_logged(): void
    {
        $this->runPlanMigration();

        $this->save('cbm-quarterly', 2026, [
            ['unit_id' => $this->sites['PLTD-WUAWUA']->id, 'rencana' => ['10-3', '1-4'], 'realisasi' => ['1-4']],
        ], [
            'five_week_months' => [12, 4],
            'red_weeks' => ['12-4', '1-5'],
            'activities' => [['week' => '3-2', 'label' => ' WORKSHOP ']],
            'document' => ['nomor' => 'FMK-01', 'tanggal_terbit' => null, 'revisi' => '00', 'halaman' => '1 dari 1'],
            'items' => ['Haliza 10', '', null],
        ])->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');

        $sheet = $this->sheet('cbm-quarterly', 2026);
        $row = collect($sheet['rows'])->firstWhere('name', 'PLTD Wua-Wua');
        $this->assertSame([['1-4', '10-3'], ['1-4']], [$row['rencana'], $row['realisasi']], 'in calendar order');
        $this->assertSame([4, 12], $sheet['settings']['five_week_months']);
        $this->assertSame(['12-4'], $sheet['settings']['red_weeks'], 'M5 Januari does not exist');
        $this->assertSame([['week' => '3-2', 'label' => 'WORKSHOP']], $sheet['settings']['activities']);
        $this->assertSame(['nomor' => 'FMK-01', 'tanggal_terbit' => '', 'revisi' => '00', 'halaman' => '1 dari 1'], $sheet['settings']['document']);
        $this->assertSame(['Haliza 10'], $sheet['settings']['items']);

        // Another unit of the same year, another year and the other sheet are untouched.
        $this->assertSame(['4-5', '9-2', '12-2'], UpKendariJadwalRow::query()->where(['jadwal' => 'cbm-quarterly', 'site_unit_id' => $this->sites['PLTD-KOLAKA']->id])->sole()->rencana);
        $this->assertSame([], collect($this->sheet('cbm-quarterly', 2027)['rows'])->flatMap(fn (array $r): array => $r['rencana'])->all());
        $this->assertSame(['3-2', '9-1'], UpKendariJadwalRow::query()->where(['jadwal' => 'tim-cbm-pdm', 'site_unit_id' => $this->sites['PLTD-WUAWUA']->id])->sole()->rencana);

        $log = ActivityLog::query()->latest('id')->first();
        $this->assertStringContainsString('Condition Based Maintenance Quarterly UP Kendari Tahun 2026', $log->description);
        $this->assertSame($this->up->id, $log->unit_id);
    }

    public function test_the_tim_sheet_ignores_settings_it_does_not_have(): void
    {
        $this->save('tim-cbm-pdm', 2027, [], ['activities' => [['week' => '3-2', 'label' => 'X']], 'red_weeks' => ['1-1'], 'document' => ['nomor' => 'A'], 'items' => ['B']])->assertSessionHasNoErrors();

        $settings = $this->sheet('tim-cbm-pdm', 2027)['settings'];
        $this->assertSame([[], [], '', []], [$settings['activities'], $settings['red_weeks'], $settings['document']['nomor'], $settings['items']]);
    }

    public function test_the_lama_perjalanan_belongs_to_the_air_pendingin_sheet_only(): void
    {
        $this->runPlanMigration();
        $site = $this->sites['PLTD-LANGARA']->id;
        $travel = fn (string $jadwal): string => collect($this->sheet($jadwal, 2027)['rows'])->firstWhere('unit_id', $site)['lama_perjalanan'];
        $this->assertSame('3', $travel('air-pendingin'));

        foreach (['air-pendingin', 'tim-cbm-pdm'] as $jadwal) {
            $this->save($jadwal, 2027, [['unit_id' => $site, 'lama_perjalanan' => ' 2 1/2 ', 'rencana' => ['1-3'], 'realisasi' => []]])->assertSessionHasNoErrors();
        }
        $this->assertSame(['2 1/2', ''], [$travel('air-pendingin'), $travel('tim-cbm-pdm')]);

        $this->save('air-pendingin', 2027, [['unit_id' => $site, 'lama_perjalanan' => '0', 'rencana' => [], 'realisasi' => []]])->assertSessionHasNoErrors();
        $this->assertSame('0', $travel('air-pendingin'), 'nol is a value (PLTD Wua-Wua)');
        $this->save('air-pendingin', 2027, [['unit_id' => $site, 'lama_perjalanan' => str_repeat('9', 21), 'rencana' => [], 'realisasi' => []]])->assertSessionHasErrors('rows.0.lama_perjalanan');
    }

    public function test_a_plan_that_would_become_invisible_or_is_invalid_is_refused(): void
    {
        $site = $this->sites['PLTD-KOLAKA']->id;
        $row = fn (array $rencana): array => [['unit_id' => $site, 'rencana' => $rencana, 'realisasi' => []]];

        $this->save('cbm-quarterly', 2026, $row(['3-2']), ['activities' => [['week' => '3-2', 'label' => 'WORKSHOP']]])->assertSessionHasErrors('settings.activities');
        $this->save('cbm-quarterly', 2026, $row(['4-5']), ['five_week_months' => []])->assertSessionHasErrors('settings.five_week_months');
        $this->save('cbm-quarterly', 2026, $row(['13-1']))->assertSessionHasErrors('rows.0.rencana.0');
        $this->save('cbm-quarterly', 2026, $row(['1-6']))->assertSessionHasErrors('rows.0.rencana.0');
        $this->save('cbm-quarterly', 1900, $row([]))->assertSessionHasErrors('year');
        $this->save('cbm-quarterly', 2026, [['unit_id' => $this->up->id, 'rencana' => [], 'realisasi' => []]])->assertSessionHasErrors('rows.0.unit_id');
        $this->save('cbm-quarterly', 2026, [...$row([]), ...$row([])])->assertSessionHasErrors('rows.0.unit_id');

        $this->assertSame(0, UpKendariJadwalRow::query()->count());
        $this->assertSame(0, UpKendariJadwalSheet::query()->count());
    }

    public function test_only_up_kendari_and_the_super_admin_open_the_menu(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPdm, $this->sites['PLTD-WUAWUA']);
        foreach (['up-kendari.jadwal.index' => [], 'up-kendari.jadwal.sheet.index' => ['cbm-quarterly'], 'up-kendari.jadwal.sheet.pdf' => ['cbm-quarterly']] as $route => $parameters) {
            $this->actingAs($koordinator)->get(route($route, $parameters))->assertForbidden();
        }
        $this->save('cbm-quarterly', 2026, [], user: $koordinator)->assertForbidden();

        // View without write (set in Role & Akses).
        $role = Role::query()->where('name', RoleName::OfficerCbmPdmUp->value)->sole();
        $role->permissions()->detach(Permission::query()->where('name', PermissionName::UpKendariJadwalWrite->value)->value('id'));
        $reader = User::query()->findOrFail($this->user->id);
        $this->actingAs($reader)->get(route('up-kendari.jadwal.sheet.index', 'cbm-quarterly'))->assertOk()->assertInertia(fn ($page) => $page->where('can_write', false));
        $this->save('cbm-quarterly', 2026, [], user: $reader)->assertForbidden();

        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($admin)->get(route('up-kendari.jadwal.sheet.index', 'tim-cbm-pdm'))->assertOk();
        $this->save('tim-cbm-pdm', 2027, [], user: $admin)->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/up-kendari/jadwal/tidak-ada')->assertNotFound();
    }

    public function test_the_migration_grants_the_menu_and_never_overwrites_a_filled_plan(): void
    {
        $role = Role::query()->where('name', RoleName::PegawaiUp->value)->sole();
        $ids = Permission::query()->whereIn('name', ['up_kendari.jadwal.view', 'up_kendari.jadwal.write'])->pluck('id');
        $role->permissions()->detach($ids);
        $before = $role->permissions()->count();

        $this->runPlanMigration();
        $this->assertSame($before + 2, $role->permissions()->count());
        $this->assertSame(4, UpKendariJadwalRow::query()->where('jadwal', 'cbm-quarterly')->count());

        UpKendariJadwalRow::query()->where('jadwal', 'cbm-quarterly')->update(['rencana' => json_encode(['1-1'])]);
        $this->runPlanMigration();
        $this->assertSame([['1-1']], UpKendariJadwalRow::query()->where('jadwal', 'cbm-quarterly')->get()->pluck('rencana')->unique()->values()->all());
    }

    public function test_the_pdf_draws_the_colours_the_kegiatan_and_the_letterhead_of_each_sheet(): void
    {
        $this->runPlanMigration();
        $controller = app(JadwalController::class);

        $html = View::make(...$controller->pdfView('cbm-quarterly', 2026))->render();
        $this->assertSame(12 + 1, substr_count($html, 'background-color:#92D050'), '4 units × 3 weeks + keterangan');
        $this->assertSame(6, substr_count($html, 'background-color:#FF0000'));
        $this->assertSame(1, substr_count($html, 'alt="WORKSHOP ENJINIRING SEMESTER 1"'));
        $this->assertStringContainsString('Nomor Dokumen', $html);
        $this->assertStringContainsString('4. Sonavu (Ultrasound camera/partial discharge)', $html);
        $this->assertStringNotContainsString('Mitra Karya Prima', $html);

        $html = View::make(...$controller->pdfView('tim-cbm-pdm', 2027))->render();
        $this->assertSame(8 + 1, substr_count($html, 'background-color:#305496'));
        $this->assertStringContainsString('Mitra Karya Prima', $html);
        $this->assertStringNotContainsString('Nomor Dokumen', $html);
    }

    public function test_the_weeks_of_a_new_year_follow_the_calendar(): void
    {
        $this->assertSame([4, 7, 10, 12], UpKendariJadwal::defaultFiveWeekMonths(2026), 'as in the sheet of the user');
        $this->assertCount(52, UpKendariJadwal::weekKeys(UpKendariJadwal::defaultFiveWeekMonths(2026)));
        $this->assertSame([4, 7, 9, 12], UpKendariJadwal::defaultFiveWeekMonths(2032), 'a year of 53 weeks: the first starts in 2031');
        $this->assertSame('M2 Maret', UpKendariJadwal::weekLabel('3-2'));
    }

    public function test_the_visits_of_a_week_are_reminded_to_up_kendari_only(): void
    {
        $this->runPlanMigration();

        // M5 April 2026: PLTD Kolaka.
        $plan = app(ScheduleReminders::class)->plan(Carbon::parse('2026-04-29'));
        $this->assertSame([$this->up->id], array_keys($plan['units']['up_kendari']));
        $this->assertSame(['PLTD Kolaka'], array_column($plan['units']['up_kendari'][$this->up->id], 'title'));
        $this->assertArrayNotHasKey('up_kendari', app(ScheduleReminders::class)->plan(Carbon::parse('2026-04-28'))['units']);

        Carbon::setTestNow('2026-04-29 00:00:00'); // 08:00 WITA
        $this->assertTrue($this->user->wantsNotification(NotificationCategory::Jadwal));
        $other = $this->userWithRole(RoleName::KoordinatorPdm, $this->sites['PLTD-KOLAKA']);
        app(ScheduleReminders::class)->run(Carbon::now());

        $notification = $this->user->notifications()->sole();
        $this->assertSame('up_kendari', $notification->data['module']);
        $this->assertStringContainsString('PLTD Kolaka', $notification->data['body']);
        $this->actingAs($this->user)->get($notification->data['url'])->assertOk();
        $this->assertSame(0, $other->notifications()->count());

        // The compliance of the pembangkit does not count it.
        $this->assertNotContains('up_kendari', SuperAdminOversight::allowedModulesFor($this->userWithRole(RoleName::SuperAdmin)));
    }

    /**
     * @param  list<array{unit_id: int, rencana: list<string>, realisasi: list<string>}>  $rows
     * @param  array<string, mixed>  $settings
     */
    private function save(string $jadwal, int $year, array $rows, array $settings = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->user)->from(route('up-kendari.jadwal.index'))->post(route('up-kendari.jadwal.sheet.store', $jadwal), [
            'year' => $year,
            'settings' => ['five_week_months' => [4, 7, 10, 12], ...$settings],
            'rows' => $rows !== [] ? $rows : [['unit_id' => $this->sites['PLTD-LANGARA']->id, 'rencana' => [], 'realisasi' => []]],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sheet(string $jadwal, int $year): array
    {
        return app(JadwalSheet::class)->build($jadwal, $year);
    }

    private function runPlanMigration(): void
    {
        (require database_path('migrations/2026_12_24_051000_add_up_kendari_jadwal_permissions_and_plans.php'))->up();
    }
}
