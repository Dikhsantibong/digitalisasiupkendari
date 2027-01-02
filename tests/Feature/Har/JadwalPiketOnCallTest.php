<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\HarJadwalPiketOnCall;
use App\Models\Unit;
use App\Models\User;
use App\Services\Har\HarReportBuilder;
use App\Services\Notifications\ScheduleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalPiketOnCallTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_super_admin_can_view_jadwal_piket_on_call_page(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'ULPLTD Containerized Poasia', 'is_active' => true]);

        $response = $this->actingAs($superAdmin)->get(route('har.jadwal.piket-on-call.index', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('har/jadwal/piket-on-call/index')
            ->has('unit')
            ->has('days')
            ->has('rows')
            ->where('filters.unit_id', $unit->id)
            ->where('filters.month', 8)
            ->where('filters.year', 2026)
        );
    }

    public function test_unit_user_can_only_access_their_unit(): void
    {
        $unit1 = Unit::factory()->create(['name' => 'Unit 1', 'is_active' => true]);
        $unit2 = Unit::factory()->create(['name' => 'Unit 2', 'is_active' => true]);

        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit1);

        // Accessing unit1 succeeds
        $response = $this->actingAs($user)->get(route('har.jadwal.piket-on-call.index', [
            'unit_id' => $unit1->id,
            'month' => 8,
            'year' => 2026,
        ]));
        $response->assertOk();

        // Accessing unit2 is forbidden
        $responseForbidden = $this->actingAs($user)->get(route('har.jadwal.piket-on-call.index', [
            'unit_id' => $unit2->id,
            'month' => 8,
            'year' => 2026,
        ]));
        $responseForbidden->assertForbidden();
    }

    public function test_can_save_and_retrieve_jadwal_piket_on_call(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['is_active' => true]);

        $payload = [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'rows' => [
                [
                    'nama' => 'AMIRULLAH',
                    'no_hp' => '085242411248',
                    'kategori' => 'HARMES',
                    'target' => 15,
                    'piket' => [1, 2, 8, 9, 15, 16],
                ],
                [
                    'nama' => 'RIDWAN BAHUDI',
                    'no_hp' => '082297111167',
                    'kategori' => 'HARLIS',
                    'target' => 15,
                    'piket' => [1, 8, 15, 22],
                ],
            ],
        ];

        $response = $this->actingAs($superAdmin)->post(route('har.jadwal.piket-on-call.store'), $payload);

        $response->assertRedirect();
        $response->assertSessionHas('toast.type', 'success');

        $this->assertDatabaseHas('har_jadwal_piket_on_calls', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'nama' => 'AMIRULLAH',
            'no_hp' => '085242411248',
            'kategori' => 'HARMES',
            'target' => 15,
        ]);

        $this->assertDatabaseHas('har_jadwal_piket_on_calls', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'nama' => 'RIDWAN BAHUDI',
            'no_hp' => '082297111167',
            'kategori' => 'HARLIS',
            'target' => 15,
        ]);

        $amirullah = HarJadwalPiketOnCall::where('nama', 'AMIRULLAH')->first();
        $this->assertNotNull($amirullah);
        $this->assertEquals([1, 2, 8, 9, 15, 16], $amirullah->piket);
    }

    public function test_can_download_pdf_jadwal_piket_on_call(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'ULPLTD Poasia', 'is_active' => true]);

        HarJadwalPiketOnCall::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'nama' => 'AMIRULLAH',
            'no_hp' => '085242411248',
            'kategori' => 'HARMES',
            'target' => 15,
            'piket' => [1, 2, 8],
            'sort_order' => 0,
            'input_by' => $superAdmin->id,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('har.jadwal.piket-on-call.pdf', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type') ?? '');
    }

    /** User, 2027-01-02: "harusnya usernya hanya user bagian pemeliharaan saja, tidak boleh ada user bagian lain". */
    public function test_a_new_month_starts_with_the_pemeliharaan_personnel_only(): void
    {
        [$unit, $admin] = $this->unitWithEveryBagian();

        $this->actingAs($admin)->get(route('har.jadwal.piket-on-call.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page
                // HARMES first, then HARLIS, by jabatan; no Staf (PLN) or Team Leader in the default rows.
                ->where('rows', fn ($rows): bool => collect($rows)->map(fn (array $r): array => [$r['kategori'], $r['nama']])->all() === [
                    ['HARMES', 'Agus Mesin'], ['HARMES', 'Citra Koordinator'], ['HARMES', 'Yanto Elec'], ['HARLIS', 'Beni Listrik'],
                ])
                ->where('options.pic_candidates', fn ($c): bool => collect($c)->pluck('name')->all() === ['Citra Koordinator', 'Sari Staf', 'Agus Mesin', 'Beni Listrik', 'Yanto Elec']));

        $report = app(HarReportBuilder::class)->buildJadwalSections($unit, 12, 2026)['piket_on_call'];
        $this->assertFalse($report['saved']);
        $this->assertSame(['Agus Mesin', 'Citra Koordinator', 'Yanto Elec', 'Beni Listrik'], $this->reportNames($report));
    }

    public function test_saved_people_of_another_bagian_leave_the_sheet_the_report_and_the_reminders(): void
    {
        [$unit, $admin, $people] = $this->unitWithEveryBagian();
        $save = fn (string $nama, ?int $employeeId, int $order): HarJadwalPiketOnCall => HarJadwalPiketOnCall::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'employee_id' => $employeeId, 'nama' => $nama,
            'kategori' => 'HARLIS', 'target' => 15, 'piket' => [5], 'sort_order' => $order, 'input_by' => $admin->id,
        ]);
        $save('USMAN OPERASI', $people['Usman Operasi']->id, 0);
        $harmes = $save('AGUS MESIN', $people['Agus Mesin']->id, 1);
        $save('IRMA  K3', null, 2);
        // Nobody of the unit has this name: a Harlist without Data Pegawai, kept.
        $typed = $save('TEKNISI BARU', null, 3);
        // Still Pemeliharaan after leaving: a past month keeps its people.
        $people['Beni Listrik']->update(['is_active' => false]);
        $left = $save('BENI LISTRIK', $people['Beni Listrik']->id, 4);

        $shown = ['AGUS MESIN', 'TEKNISI BARU', 'BENI LISTRIK'];
        $this->actingAs($admin)->get(route('har.jadwal.piket-on-call.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows', fn ($rows): bool => collect($rows)->pluck('nama')->all() === $shown));
        $report = app(HarReportBuilder::class)->buildJadwalSections($unit, 12, 2026)['piket_on_call'];
        $this->assertTrue($report['saved']);
        $this->assertSame($shown, $this->reportNames($report));

        $query = HarJadwalPiketOnCall::query();
        (collect(app(ScheduleCatalog::class)->tables())->firstWhere('key', 'har:piket-on-call')['where'])($query);
        $this->assertNotContains('USMAN OPERASI', $query->pluck('nama')->all());
        $this->assertSame(5, HarJadwalPiketOnCall::query()->count(), 'reading deletes nothing');

        // The next save keeps what is on the sheet.
        $rows = HarJadwalPiketOnCall::query()->whereKey([$harmes->id, $typed->id, $left->id])->get()
            ->map(fn (HarJadwalPiketOnCall $r): array => $r->only(['id', 'employee_id', 'nama', 'kategori', 'target', 'piket']))->all();
        $this->store($admin, $unit, $rows)->assertSessionHasNoErrors();
        $this->assertSame($shown, HarJadwalPiketOnCall::query()->orderBy('sort_order')->pluck('nama')->all());
    }

    public function test_a_person_of_another_bagian_cannot_be_saved(): void
    {
        [$unit, $admin, $people] = $this->unitWithEveryBagian();
        $row = fn (string $nama, ?Employee $employee = null): array => ['employee_id' => $employee?->id, 'nama' => $nama, 'kategori' => 'HARMES', 'target' => 15, 'piket' => [1]];
        $agus = $row('AGUS MESIN', $people['Agus Mesin']);

        foreach ([
            'picked' => $row('LINA LOGISTIK', $people['Lina Logistik']),
            'typed' => $row('dodi pdm'),
            'typed over the name of a Harmes' => $row('USMAN OPERASI', $people['Agus Mesin']),
        ] as $case => $outsider) {
            $this->store($admin, $unit, [$agus, $outsider])
                ->assertSessionHasErrors(['rows' => "Jadwal ini hanya untuk personil Pemeliharaan. Hapus dulu dari daftar: {$outsider['nama']}."]);
            $this->assertSame(0, HarJadwalPiketOnCall::query()->count(), $case);
        }

        // A Staf or Team Leader of Pemeliharaan, a corrected spelling and somebody without Data Pegawai are fine.
        $this->store($admin, $unit, [$agus, $row('SARI STAF', $people['Sari Staf']), $row('TONO TL', $people['Tono TL']), $row('YANTO ELEK', $people['Yanto Elec']), $row('TEKNISI BARU')])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, HarJadwalPiketOnCall::query()->count());
    }

    /**
     * @return array{Unit, User, array<string, Employee>}
     */
    private function unitWithEveryBagian(): array
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $people = [];

        foreach ([
            'Agus Mesin' => ['Harmes', null], 'Yanto Elec' => ['ASME & Elec', null], 'Beni Listrik' => ['Harlist', null],
            'Citra Koordinator' => ['Koordinator Pemeliharaan', 'pemeliharaan'], 'Sari Staf' => ['Staf Pemeliharaan', 'pemeliharaan'], 'Tono TL' => ['Team Leader Pemeliharaan', 'pemeliharaan'],
            'Usman Operasi' => ['Koordinator Operasi', 'operasi'], 'Oki Operator' => ['Operator', 'operasi'], 'Irma K3' => ['Office K3', 'k3'],
            'Lina Logistik' => ['Office Logistik', 'logistik'], 'Dodi PdM' => ['PIC PDM', 'pdm'], 'Herwin PL' => ['Project Leader', null],
        ] as $name => [$position, $division]) {
            $people[$name] = Employee::factory()->forUnit($unit)->create(['name' => $name, 'position' => $position, 'division' => $division]);
        }

        return [$unit, $this->userWithRole(RoleName::SuperAdmin), $people];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function store(User $user, Unit $unit, array $rows): TestResponse
    {
        return $this->actingAs($user)->post(route('har.jadwal.piket-on-call.store'), ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026, 'rows' => $rows]);
    }

    /**
     * @param  array{groups: list<array{personnel: list<array{nama: string}>}>}  $section
     * @return list<string>
     */
    private function reportNames(array $section): array
    {
        return collect($section['groups'])->flatMap(fn (array $group): array => array_column($group['personnel'], 'nama'))->all();
    }
}
