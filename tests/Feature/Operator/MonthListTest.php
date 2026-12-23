<?php

namespace Tests\Feature\Operator;

use App\Enums\KwhMeterKategori;
use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Enums\TankJenis;
use App\Models\FuelTank;
use App\Models\KwhMeter;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Models\OperatorOpname;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The desktop month list of Logsheet, Opname BBM / Pelumas / kWh and Lembar
 * Mutasi (user, 2026-12-23): the menu opens on a table of the month for every
 * account; a link naming a sheet opens that sheet without the list.
 */
class MonthListTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-12-14 10:00', 'Asia/Makassar'));

        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true, 'name' => 'PLTD Poasia']);
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function roles(): array
    {
        return [
            'super admin' => [RoleName::SuperAdmin],
            'tl operasi' => [RoleName::TeamLeaderOperasi],
            'tl ophar' => [RoleName::TeamLeaderOphar],
            'project leader' => [RoleName::ProjectLeaderOperasi],
            'koordinator operasi' => [RoleName::KoordinatorOperasi],
            'manager ul' => [RoleName::ManagerUl],
            'operator' => [RoleName::Operator],
        ];
    }

    private function account(RoleName $role): User
    {
        return match ($role) {
            RoleName::SuperAdmin => $this->userWithRole($role),
            RoleName::ManagerUl => $this->userWithRole($role, $this->unit->serviceUnit),
            default => $this->userWithRole($role, $this->unit),
        };
    }

    #[DataProvider('roles')]
    public function test_every_account_opens_the_menus_on_the_month_and_a_named_day_on_its_sheet(RoleName $role): void
    {
        $user = $this->account($role);
        $menus = [
            'operator.logsheet.index' => ['log_date' => '2026-12-03'],
            'operator.opname-bbm.index' => ['tanggal' => '2026-12-03'],
            'operator.opname-pelumas.index' => ['tanggal' => '2026-12-03'],
            'operator.opname-kwh.index' => ['tanggal' => '2026-12-03'],
            'operator.mutasi.index' => ['tanggal' => '2026-12-03', 'shift' => 'sore'],
        ];

        foreach ($menus as $route => $sheet) {
            $this->actingAs($user)->get(route($route))->assertOk()
                ->assertInertia(fn ($page) => $page->where('month_list.bulan', '2026-12'));
            $this->actingAs($user)->get(route($route, ['unit_id' => $this->unit->id, 'bulan' => '2026-11']))->assertOk()
                ->assertInertia(fn ($page) => $page->where('month_list.bulan', '2026-11'));
            // A broken month falls back to the running one.
            $this->actingAs($user)->get(route($route, ['bulan' => '2026-13']))->assertOk()
                ->assertInertia(fn ($page) => $page->where('month_list.bulan', '2026-12'));
            $this->actingAs($user)->get(route($route, ['unit_id' => $this->unit->id, ...$sheet]))->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('month_list', null)
                    ->where($route === 'operator.logsheet.index' ? 'filters.log_date' : 'filters.tanggal', '2026-12-03'));
        }
    }

    public function test_the_list_shows_only_the_account_own_unit(): void
    {
        $other = Unit::factory()->create(['is_active' => true]);
        OperatorOpname::factory()->create(['unit_id' => $other->id, 'jenis' => OpnameJenis::Bbm, 'tanggal' => '2026-12-05', 'data' => [], 'catatan' => 'Unit lain']);

        $this->actingAs($this->account(RoleName::TeamLeaderOperasi))
            ->get(route('operator.opname-bbm.index', ['unit_id' => $other->id]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('unit.id', $this->unit->id)
                ->where('month_list.rows', fn ($rows): bool => collect($rows)->every(fn ($row): bool => $row['catatan'] === null)));
    }

    public function test_the_bbm_list_sums_each_tank_group_and_the_flowmeter_with_the_carried_stand(): void
    {
        $tank = fn (string $name, TankJenis $jenis): FuelTank => FuelTank::factory()->forUnit($this->unit)->create(['name' => $name, 'jenis' => $jenis, 'is_active' => true]);
        [$a, $b, $service] = [$tank('A', TankJenis::Storage), $tank('B', TankJenis::Storage), $tank('Harian', TankJenis::Service)];
        $engine = Machine::factory()->forUnit($this->unit)->create(['is_active' => true]);
        $user = $this->account(RoleName::Operator);
        $opname = fn (string $date, array $data): OperatorOpname => OperatorOpname::factory()->create(['unit_id' => $this->unit->id, 'jenis' => OpnameJenis::Bbm, 'tanggal' => $date, 'data' => $data, 'catatan' => null, 'input_by' => $user->id]);

        // The last opname of November gives the first stand awal of December.
        $opname('2026-11-30', ['administrasi' => ["m{$engine->id}" => ['awal' => 50, 'akhir' => 100]]]);
        $opname('2026-12-01', [
            'fisik' => ["t{$a->id}" => ['cm' => 10, 'liter' => 1000], "t{$b->id}" => ['liter' => 500]],
            'administrasi' => ["t{$service->id}" => ['liter' => 70], "m{$engine->id}" => ['akhir' => 140]],
        ]);
        $opname('2026-12-03', ['administrasi' => ["m{$engine->id}" => ['akhir' => 200]]]);

        $this->actingAs($user)->get(route('operator.opname-bbm.index'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('month_list.columns', fn ($columns): bool => collect($columns)->pluck('total', 'key')->all() === ['storage' => false, 'service' => false, 'flowmeter' => true])
                // 1–14 December, newest first; no day after today.
                ->has('month_list.rows', 14)
                ->where('month_list.rows.0.tanggal', '2026-12-14')
                ->where('month_list.rows.0.status', 'kosong')
                ->where('month_list.rows.11.status', 'sebagian')
                ->where('month_list.rows.11.filled', 1)
                ->where('month_list.rows.11.items', 4)
                ->where('month_list.rows.11.figures.storage', null)
                ->where('month_list.rows.11.figures.flowmeter', fn ($v): bool => (float) $v === 60.0)
                ->where('month_list.rows.13.tanggal', '2026-12-01')
                ->where('month_list.rows.13.status', 'lengkap')
                ->where('month_list.rows.13.figures.storage', fn ($v): bool => (float) $v === 1500.0)
                ->where('month_list.rows.13.figures.service', fn ($v): bool => (float) $v === 70.0)
                ->where('month_list.rows.13.figures.flowmeter', fn ($v): bool => (float) $v === 40.0)
                ->where('month_list.rows.13.by', $user->name));

        // The day's own sheet still computes the same stand awal.
        $this->actingAs($user)->get(route('operator.opname-bbm.index', ['tanggal' => '2026-12-03']))
            ->assertInertia(fn ($page) => $page->where("values.administrasi.m{$engine->id}.awal", fn ($v): bool => (float) $v === 140.0));
    }

    public function test_the_pelumas_and_kwh_lists_give_the_figures_of_the_day_sheet(): void
    {
        $oil = LubricantType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Meditran', 'is_active' => true]);
        $meter = fn (KwhMeterKategori $kategori): KwhMeter => KwhMeter::factory()->forUnit($this->unit)->create(['kategori' => $kategori, 'is_active' => true]);
        [$produksi, $ps] = [$meter(KwhMeterKategori::Produksi), $meter(KwhMeterKategori::Ps)];
        $engine = Machine::factory()->forUnit($this->unit)->create(['is_active' => true]);
        $opname = fn (OpnameJenis $jenis, array $data): OperatorOpname => OperatorOpname::factory()->create(['unit_id' => $this->unit->id, 'jenis' => $jenis, 'tanggal' => '2026-12-05', 'data' => $data]);
        $opname(OpnameJenis::Pelumas, ['pelumas' => ["l{$oil->id}" => ['awal' => 100, 'akhir' => 112.5]]]);
        $opname(OpnameJenis::Bbm, ['administrasi' => ["m{$engine->id}" => ['awal' => 0, 'akhir' => 250]]]);
        $opname(OpnameJenis::Kwh, ['produksi' => ["k{$produksi->id}" => ['awal' => 0, 'akhir' => 1000]], 'ps' => ["k{$ps->id}" => ['awal' => 0, 'akhir' => 100]]]);
        $user = $this->account(RoleName::KoordinatorOperasi);

        $this->actingAs($user)->get(route('operator.opname-pelumas.index'))
            ->assertInertia(fn ($page) => $page
                ->where('month_list.columns.0.label', 'Meditran')
                ->where("month_list.rows.9.figures.l{$oil->id}", 12.5)
                ->where('month_list.rows.9.status', 'lengkap')
                ->where('can_write', false));

        $summary = null;
        $this->actingAs($user)->get(route('operator.opname-kwh.index', ['tanggal' => '2026-12-05']))
            ->assertInertia(function ($page) use (&$summary) {
                $summary = $page->toArray()['props']['summary'];

                return $page;
            });
        $this->assertEquals(4.0, $summary['sfc_bruto']);
        $this->actingAs($user)->get(route('operator.opname-kwh.index'))
            ->assertInertia(fn ($page) => $page->where('month_list.rows.9.figures', function ($figures) use ($summary): bool {
                foreach ($figures as $key => $value) {
                    $this->assertEquals($summary[$key], $value, $key);
                }

                return count($figures) === 7;
            }));
    }

    public function test_the_mutasi_list_has_every_shift_up_to_now_with_its_handover(): void
    {
        OperatorMutasi::query()->create([
            'unit_id' => $this->unit->id, 'tanggal' => '2026-12-13', 'shift' => 'sore',
            'mesin' => [], 'tangki' => [], 'peralatan' => [], 'kejadian' => [],
            'gangguan_mesin' => 'Bocor pelumas', 'regu_penyerah' => 'A', 'penyerah_nama' => 'Budi',
            'diserahkan_at' => Carbon::parse('2026-12-13 21:55', 'Asia/Makassar')->utc(),
        ]);

        $this->actingAs($this->account(RoleName::ProjectLeaderOperasi))->get(route('operator.mutasi.index'))->assertOk()
            ->assertInertia(fn ($page) => $page
                // 13 full days + this morning's shift.
                ->has('month_list.rows', 40)
                ->where('month_list.rows.0.tanggal', '2026-12-14')
                ->where('month_list.rows.0.shift', 'pagi')
                ->where('month_list.rows.0.status', 'baru')
                ->where('month_list.rows.1.shift', 'malam')
                ->where('month_list.rows.2.shift', 'sore')
                ->where('month_list.rows.2.status', 'diserahkan')
                ->where('month_list.rows.2.penyerah', ['regu' => 'A', 'nama' => 'Budi', 'at' => '13/12 21:55'])
                ->where('month_list.rows.2.penerima.at', null)
                ->where('month_list.rows.2.gangguan', 'Bocor pelumas'));
    }

    public function test_the_logsheet_list_adds_the_days_without_a_sheet(): void
    {
        $engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        $sheet = fn (string $date, MachineStatus $status): OperatorLogsheet => OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $engine->id, 'log_date' => $date, 'status' => LogsheetStatus::Draft, 'machine_status' => $status]);
        $sheet('2026-12-10', MachineStatus::Ops);
        $sheet('2026-12-12', MachineStatus::Rsh);

        foreach ([RoleName::Operator, RoleName::TeamLeaderOperasi] as $role) {
            $this->actingAs($this->account($role))->get(route('operator.logsheet.index'))->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->has('month_list.table.rows', 2)
                    ->has('month_list.table.empty_days', 12)
                    ->where('month_list.table.empty_days', function ($days): bool {
                        $states = collect($days)->pluck('approval_state', 'log_date');

                        // Left standby since the 12th: not a forgotten day (user, 2026-12-23).
                        return $states['2026-12-14'] === 'today' && $states['2026-12-13'] === 'resting' && $states['2026-12-11'] === 'empty' && $states['2026-12-01'] === 'empty';
                    }));
        }

        // The phone's table of a reviewer keeps only the logged days.
        $this->actingAs($this->account(RoleName::TeamLeaderOperasi))->get(route('operator.logsheet.index', ['log_date' => '2026-12-12']))
            ->assertInertia(fn ($page) => $page->has('review_table.rows', 2)->has('review_table.empty_days', 0));
        // An operator still gets no approval table on the sheet.
        $this->actingAs($this->account(RoleName::Operator))->get(route('operator.logsheet.index'))
            ->assertInertia(fn ($page) => $page->where('review_table', null)->where('review_mode', false));
    }
}
