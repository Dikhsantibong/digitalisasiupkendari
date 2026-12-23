<?php

namespace Tests\Feature\ProjectLeader;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Enums\UpKendariPosition;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ProjectLeaderSheet;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProjectLeader\WorkforceRoster;
use App\Support\ProjectLeaderSheets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Input Project Leader (user, 2026-12-24): Data Tenaga Kerja on top of Master
 * Pegawai and the monthly lembar of its two reports.
 */
class InputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $up;

    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Carbon::setTestNow('2026-12-24 01:00:00');
        $this->seedAccessControl();

        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'type' => UnitType::Pltd, 'is_active' => true]);
        $this->up = Unit::factory()->create(['code' => 'UP-KENDARI', 'name' => 'UP Kendari', 'type' => UnitType::Up, 'service_unit_id' => null, 'is_active' => true]);
        $this->leader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function employee(string $name, string $position, array $extra = []): Employee
    {
        return Employee::factory()->create(['name' => $name, 'position' => $position, 'unit_id' => $this->unit->id, 'is_active' => true, 'regu' => null, ...$extra]);
    }

    /**
     * @return array{unit_id: int, month: int, year: int}
     */
    private function target(int $month = 12, int $year = 2026): array
    {
        return ['unit_id' => $this->unit->id, 'month' => $month, 'year' => $year];
    }

    public function test_only_the_project_leader_and_the_super_admin_open_the_input(): void
    {
        $pages = [
            route('project-leader.input.index'),
            route('project-leader.tenaga-kerja.edit'),
            ...array_map(fn (string $sheet): string => route('project-leader.input.sheet.show', $sheet), ProjectLeaderSheets::keys()),
        ];

        foreach ([$this->leader, $this->userWithRole(RoleName::SuperAdmin)] as $user) {
            foreach ($pages as $url) {
                $this->actingAs($user)->get($url)->assertOk();
            }
        }

        foreach ([RoleName::KoordinatorOperasi, RoleName::TeamLeaderOperasi, RoleName::Operator, RoleName::ManagerUl] as $role) {
            $user = $this->userWithRole($role, $role === RoleName::ManagerUl ? $this->unit->serviceUnit : $this->unit);
            foreach ($pages as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
            $this->actingAs($user)->post(route('project-leader.input.sheet.store', 'respon-layanan'), [...$this->target(), 'rows' => []])->assertForbidden();
            $this->actingAs($user)->put(route('project-leader.tenaga-kerja.update'), ['unit_id' => $this->unit->id, 'rows' => [['id' => 1]]])->assertForbidden();
        }

        $this->actingAs($this->leader)->get('/project-leader/input/tidak-ada')->assertNotFound();
    }

    public function test_another_unit_and_the_kantor_induk_are_refused(): void
    {
        $other = Unit::factory()->create(['type' => UnitType::Pltd, 'is_active' => true]);

        foreach ([$other, $this->up] as $unit) {
            $target = [...$this->target(), 'unit_id' => $unit->id];
            $this->actingAs($this->leader)->get(route('project-leader.input.sheet.show', ['sheet' => 'hak-normatif', ...$target]))->assertForbidden();
            $this->actingAs($this->leader)->get(route('project-leader.input.sheet.pdf', ['sheet' => 'hak-normatif', ...$target]))->assertForbidden();
            $this->actingAs($this->leader)->get(route('project-leader.tenaga-kerja.edit', $target))->assertForbidden();
            $this->actingAs($this->leader)->post(route('project-leader.input.sheet.store', 'hak-normatif'), [...$target, 'rows' => []])->assertForbidden();
        }

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get(route('project-leader.input.sheet.show', 'hak-normatif'))
            ->assertInertia(fn ($page) => $page->where('options.units', fn ($units): bool => ! collect($units)->pluck('id')->contains($this->up->id)));
    }

    public function test_the_tenaga_kerja_follows_the_order_of_the_formasi(): void
    {
        $this->employee('Zaki', EmployeePosition::ProjectLeader->value);
        $this->employee('Operator Dua', 'Operator', ['regu' => 'A']);
        $this->employee('Ketua Regu', 'Operator', ['regu' => 'A', 'is_shift_leader' => true]);
        $this->employee('Mekanik B', Employee::POSITION_HARMES);
        $this->employee('Mekanik A', Employee::POSITION_HARMES);
        $this->employee('Koor K3', EmployeePosition::KoordinatorK3->value);
        // Not tenaga kerja of the Project Leader.
        $this->employee('TL', EmployeePosition::TeamLeaderOperasi->value);
        $this->employee('Staf', 'Staf Operasi');
        $this->employee('Keluar', 'Operator', ['is_active' => false]);
        // The Tim CBM PDM of UP Kendari counts at PLTD Wua-Wua only.
        $this->employee('Officer', UpKendariPosition::OfficerCbmPdm->value, ['unit_id' => $this->up->id]);

        $formasi = app(WorkforceRoster::class)->formasi($this->unit);

        $this->assertSame(
            [['Koord. Project', ['Zaki']], ['Officer K3L', ['Koor K3']], ['Leader Shift', ['Ketua Regu']], ['Operator', ['Operator Dua']], ['Teknisi Mekanik', ['Mekanik A', 'Mekanik B']], ['Officer CBM, PDM & MATLEV', ['Officer']]],
            array_map(fn (array $row): array => [$row['uraian'], array_map(fn (Employee $e): string => $e->name, $row['employees'])], $formasi),
        );
        $this->assertSame(range(1, 6), array_column($formasi, 'no'));

        $other = Unit::factory()->create(['type' => UnitType::Pltd, 'is_active' => true]);
        $this->assertCount(0, app(WorkforceRoster::class)->employees($other));
    }

    public function test_data_tenaga_kerja_is_stored_in_master_pegawai_column_by_column(): void
    {
        $budi = $this->employee('Budi', Employee::POSITION_HARMES, ['address' => 'Jl. Lama', 'phone' => '0800-0000-0001']);
        $budi->certificates()->create(['name' => 'Level 1', 'valid_until' => '2026-01-31']);
        $sari = $this->employee('Sari', Employee::POSITION_HARLIST, ['notes' => 'Tetap']);

        $this->actingAs($this->leader)->get(route('project-leader.tenaga-kerja.edit'))
            ->assertInertia(fn ($page) => $page->component('project-leader/input/tenaga-kerja/index')
                ->where('employees.0.name', 'Budi')->where('employees.0.address', 'Jl. Lama')->where('employees.0.unit', null)
                ->where('employees.0.certificates.0', ['name' => 'Level 1', 'valid_until' => '2026-01-31', 'expired' => true])
                ->has('employees', 2)->where('can_write', true));

        $this->actingAs($this->leader)->put(route('project-leader.tenaga-kerja.update'), ['unit_id' => $this->unit->id, 'rows' => [
            ['id' => $budi->id, 'id_card_number' => '0000 0000 0000 0001', 'bpjs_kpj' => 'KPJ-1', 'dplk_account_number' => '000123', 'phone' => null, 'name' => 'Diganti', 'position' => 'Manager UL'],
            ['id' => $sari->id, 'education_level' => 's1'],
        ]])->assertSessionHasNoErrors()->assertRedirect()->assertInertiaFlash('toast.type', 'success');

        $budi->refresh();
        $this->assertSame(['Budi', Employee::POSITION_HARMES, '0000000000000001', 'KPJ-1', '000123', 'Jl. Lama', null], [$budi->name, $budi->position, $budi->id_card_number, $budi->bpjs_kpj, $budi->dplk_account_number, $budi->address, $budi->phone]);
        $this->assertSame(['s1', 'Tetap'], [$sari->refresh()->education_level->value, $sari->notes]);

        $log = ActivityLog::query()->where('description', 'like', 'Mengubah Data Tenaga Kerja%')->sole();
        $this->assertStringContainsString('2 pegawai', $log->description);
        $this->assertStringNotContainsString('0000000000000001', json_encode($log->getAttributes()));
        $this->assertStringNotContainsString('KPJ-1', json_encode($log->getAttributes()));
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function wrongNumbers(): array
    {
        return [
            'KTP' => [['id_card_number' => '123'], 'rows.0.id_card_number'],
            'NPWP' => [['npwp' => '12-34'], 'rows.0.npwp'],
            'email' => [['personal_email' => 'bukan email'], 'rows.0.personal_email'],
            'status' => [['contract_status' => 'tetap'], 'rows.0.contract_status'],
            'BPJS' => [['bpjs_kpj' => '=1+1'], 'rows.0.bpjs_kpj'],
        ];
    }

    /**
     * @param  array<string, string>  $values
     */
    #[DataProvider('wrongNumbers')]
    public function test_wrong_data_tenaga_kerja_is_refused(array $values, string $field): void
    {
        $employee = $this->employee('Budi', Employee::POSITION_HARMES);

        $this->actingAs($this->leader)->put(route('project-leader.tenaga-kerja.update'), ['unit_id' => $this->unit->id, 'rows' => [['id' => $employee->id, ...$values]]])
            ->assertSessionHasErrors($field);
    }

    public function test_someone_outside_the_tenaga_kerja_of_the_unit_cannot_be_changed(): void
    {
        $mine = $this->employee('Budi', Employee::POSITION_HARMES);
        $leader = $this->employee('TL', EmployeePosition::TeamLeaderOperasi->value);
        $other = Employee::factory()->create(['unit_id' => Unit::factory()->create()->id, 'is_active' => true]);

        foreach ([$leader, $other] as $employee) {
            $this->actingAs($this->leader)->put(route('project-leader.tenaga-kerja.update'), ['unit_id' => $this->unit->id, 'rows' => [
                ['id' => $mine->id, 'address' => 'Baru'], ['id' => $employee->id, 'address' => 'Baru'],
            ]])->assertSessionHasErrors('rows');
        }

        $this->assertNull($mine->refresh()->address);
        $this->assertNull($other->refresh()->address);
    }

    public function test_a_month_starts_with_the_default_rows_then_with_those_of_the_last_filled_month(): void
    {
        $this->actingAs($this->leader)->get(route('project-leader.input.sheet.show', ['sheet' => 'jadwal-administrasi', ...$this->target(10)]))
            ->assertInertia(fn ($page) => $page->component('project-leader/input/jadwal-administrasi/index')
                ->where('saved', false)->where('taken_from', null)
                ->where('rows', fn ($rows): bool => collect($rows)->pluck('bagian')->unique()->values()->all() === ['operasi', 'pemeliharaan', 'logistik', 'k3l']));

        $rows = [
            ['uraian' => 'Meeting awal bulan', 'target' => '2', 'keterangan' => 'Ruang rapat', 'rencana' => [3, 1, 3, 31], 'realisasi' => [2], 'lain' => 'x'],
        ];
        $this->actingAs($this->leader)->post(route('project-leader.input.sheet.store', 'jadwal-meeting'), [...$this->target(11), 'rows' => $rows])
            ->assertSessionHasNoErrors()->assertRedirect()->assertInertiaFlash('toast.type', 'success');

        // November has 30 days; the days are unique and in order, an unknown key is dropped.
        $this->assertSame(
            [['uraian' => 'Meeting awal bulan', 'target' => '2', 'keterangan' => 'Ruang rapat', 'rencana' => [1, 3], 'realisasi' => [2]]],
            ProjectLeaderSheet::query()->sole()->rows,
        );
        $this->assertSame($this->leader->id, ProjectLeaderSheet::query()->sole()->input_by);

        $this->actingAs($this->leader)->get(route('project-leader.input.sheet.show', ['sheet' => 'jadwal-meeting', ...$this->target(12)]))
            ->assertInertia(fn ($page) => $page->where('saved', false)->where('taken_from', ['month' => 11, 'year' => 2026])
                ->where('rows', [['uraian' => 'Meeting awal bulan', 'target' => '2', 'keterangan' => null, 'rencana' => [], 'realisasi' => []]])
                ->has('days', 31)->where('days.4.is_red', true));
        // An earlier month does not look ahead.
        $this->actingAs($this->leader)->get(route('project-leader.input.sheet.show', ['sheet' => 'jadwal-meeting', ...$this->target(10)]))
            ->assertInertia(fn ($page) => $page->where('taken_from', null)->has('rows', 4));

        // Saved again: the same record.
        $this->actingAs($this->leader)->post(route('project-leader.input.sheet.store', 'jadwal-meeting'), [...$this->target(11), 'rows' => []])->assertSessionHasNoErrors();
        $this->assertSame([], ProjectLeaderSheet::query()->sole()->rows);
    }

    public function test_an_incident_of_last_month_is_not_carried_over(): void
    {
        $this->actingAs($this->leader)->post(route('project-leader.input.sheet.store', 'gratifikasi'), [...$this->target(11), 'rows' => [['tanggal' => '2026-11-03', 'detail' => 'Parsel', 'status' => 'selesai']]])->assertSessionHasNoErrors();

        $this->actingAs($this->leader)->get(route('project-leader.input.sheet.show', ['sheet' => 'gratifikasi', ...$this->target(12)]))
            ->assertInertia(fn ($page) => $page->where('rows', [])->where('taken_from', null)->where('saved', false));
    }

    public function test_the_peserta_bpjs_and_dplk_are_counted_from_master_pegawai(): void
    {
        $this->employee('Budi', Employee::POSITION_HARMES, ['bpjs_kpj' => 'A', 'dplk_account_number' => 'B']);
        $this->employee('Sari', Employee::POSITION_HARMES, ['bpjs_kpj' => 'C']);

        $this->actingAs($this->leader)->get(route('project-leader.input.sheet.show', ['sheet' => 'hak-normatif', ...$this->target()]))
            ->assertInertia(fn ($page) => $page->where('rows', function ($rows): bool {
                $jumlah = collect($rows)->pluck('jumlah', 'uraian');

                return $jumlah['BPJS Ketenagakerjaan'] === '2' && $jumlah['DPLK'] === '1' && $jumlah['BPJS Kesehatan'] === null && $jumlah['Penyerahan slip upah'] === null;
            }));
    }

    public function test_wrong_rows_are_refused(): void
    {
        foreach ([
            ['hak-normatif', ['uraian' => 'Upah', 'status' => 'lunas'], 'rows.0.status'],
            ['hak-normatif', ['uraian' => null, 'jumlah' => '3'], 'rows.0.uraian'],
            ['hak-normatif', ['uraian' => 'Upah', 'tanggal' => '3 Des'], 'rows.0.tanggal'],
            ['jadwal-administrasi', ['bagian' => 'keuangan', 'uraian' => 'x'], 'rows.0.bagian'],
            ['jadwal-meeting', ['uraian' => 'x', 'rencana' => [32]], 'rows.0.rencana.0'],
            ['jadwal-meeting', ['uraian' => 'x', 'target' => 'banyak'], 'rows.0.target'],
        ] as [$sheet, $row, $field]) {
            $this->actingAs($this->leader)->post(route('project-leader.input.sheet.store', $sheet), [...$this->target(), 'rows' => [$row]])->assertSessionHasErrors($field);
        }

        $this->assertSame(0, ProjectLeaderSheet::query()->count());
    }

    public function test_every_lembar_has_its_own_pdf(): void
    {
        $this->employee('Budi', Employee::POSITION_HARMES, ['address' => 'Jl. Contoh']);

        // ?layout=1 answers with the page the PDF prints (the Excel export reads it).
        $html = fn (string $url): string => (string) $this->actingAs($this->leader)->get($url)->assertOk()->json('html');

        $this->assertStringContainsString('Jl. Contoh', $html(route('project-leader.tenaga-kerja.pdf', [...$this->target(), 'layout' => 1])));
        foreach (ProjectLeaderSheets::SHEETS as $sheet => $definition) {
            $page = $html(route('project-leader.input.sheet.pdf', ['sheet' => $sheet, ...$this->target(), 'layout' => 1]));
            $this->assertStringContainsString(e($definition['heading']), $page);
            $this->assertSame($definition['carry'] === null, str_contains($page, 'NIHIL'));
        }

        $this->actingAs($this->leader)->get(route('project-leader.input.sheet.pdf', ['sheet' => 'hak-normatif', ...$this->target(), 'download' => 1]))
            ->assertOk()->assertDownload('Pemenuhan_Hak_Normatif_PLTD_Wua-Wua_2026_12.pdf');
    }
}
