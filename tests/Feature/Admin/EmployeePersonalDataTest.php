<?php

namespace Tests\Feature\Admin;

use App\Enums\ContractStatus;
use App\Enums\EducationLevel;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Master Pegawai: kontrak, data pribadi, jenjang pendidikan & sertifikat (user, 2026-12-23).
 */
class EmployeePersonalDataTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERSONAL = [
        'contract_status' => 'pkwt',
        'address' => 'Jl. Contoh No. 1, Kendari',
        'id_card_number' => '7471 0101 0190 0001',
        'npwp' => '01.234.567.8-901.000',
        'personal_email' => 'pegawai@example.test',
        'phone' => '+62 812-3456-7890',
        'education_level' => 's1',
        'notes' => 'Kontrak sampai Juni.',
        'bpjs_kpj' => 'KPJ-UJI-1',
        'bpjs_member_code' => 'TK-UJI-1',
        'bpjs_health_number' => '0000000000001',
        'dplk_account_number' => '00-UJI-01',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        Storage::fake('local');
        Storage::fake('public');
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function save(Employee $employee, array $extra): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.employees.update', $employee), ['name' => $employee->name, 'is_active' => '1', ...$extra])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.employees.index'));
    }

    public function test_an_employee_is_created_with_every_new_field(): void
    {
        $this->actingAs($this->admin)->post(route('admin.employees.store'), [
            'name' => 'Budi', 'nip' => '77', 'is_active' => '1', ...self::PERSONAL,
            'sync_certificates' => '1',
            'certificates' => [
                ['id' => '', 'name' => 'Ahli K3 Umum', 'file' => UploadedFile::fake()->image('k3.jpg'), 'valid_until' => '2028-01-31'],
                ['id' => '', 'name' => 'Welder 3G', 'valid_until' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $employee = Employee::query()->where('nip', '77')->firstOrFail();
        $this->assertSame(ContractStatus::Pkwt, $employee->contract_status);
        $this->assertSame(EducationLevel::S1, $employee->education_level);
        $this->assertSame('7471010101900001', $employee->id_card_number);
        foreach (['address', 'npwp', 'personal_email', 'phone', 'notes', 'bpjs_kpj', 'bpjs_member_code', 'bpjs_health_number', 'dplk_account_number'] as $field) {
            $this->assertSame(self::PERSONAL[$field], $employee->{$field}, $field);
        }

        [$k3, $welder] = $employee->certificates->all();
        $this->assertSame(['Ahli K3 Umum', 'Welder 3G'], [$k3->name, $welder->name]);
        Storage::disk('local')->assertExists($k3->file_path);
        $this->assertNull($welder->file_path);
        $this->assertSame(['2028-01-31', null], [$k3->valid_until?->toDateString(), $welder->valid_until]);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'scans never land on the public disk');
    }

    public function test_everything_is_optional_and_a_save_without_the_fields_keeps_them(): void
    {
        $empty = Employee::factory()->create();
        $this->save($empty, array_fill_keys(array_keys(self::PERSONAL), ''));
        $this->assertNull($empty->refresh()->contract_status);
        $this->assertNull($empty->id_card_number);

        $filled = Employee::factory()->create(self::PERSONAL);
        EmployeeCertificate::factory()->for($filled)->create();
        $this->save($filled, []);
        $this->assertSame(self::PERSONAL['address'], $filled->refresh()->address);
        $this->assertSame(1, $filled->certificates()->count());
    }

    public function test_certificates_are_renamed_replaced_added_and_taken_off(): void
    {
        $employee = Employee::factory()->create();
        foreach (['a', 'b', 'c'] as $name) {
            Storage::disk('local')->put("pegawai/{$employee->id}/{$name}.pdf", $name);
        }
        [$renamed, $replaced, $removed] = array_map(
            fn (string $name): EmployeeCertificate => EmployeeCertificate::factory()->for($employee)->create(['name' => $name, 'valid_until' => '2027-05-01', 'file_path' => "pegawai/{$employee->id}/{$name}.pdf"]),
            ['a', 'b', 'c'],
        );

        $this->save($employee, ['sync_certificates' => '1', 'certificates' => [
            ['id' => $renamed->id, 'name' => 'Nama baru'],
            ['id' => $replaced->id, 'name' => 'b', 'file' => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf'), 'valid_until' => '2029-05-01'],
            ['id' => '', 'name' => 'Tambahan'],
        ]]);

        $this->assertSame(['Nama baru', 'b', 'Tambahan'], $employee->certificates()->pluck('name')->all());
        $this->assertModelMissing($removed);
        // Not sent = kept as it was.
        $this->assertSame(['2027-05-01', '2029-05-01', null], $employee->certificates()->get()->map(fn (EmployeeCertificate $c): ?string => $c->valid_until?->toDateString())->all());
        Storage::disk('local')->assertExists($renamed->refresh()->file_path);
        Storage::disk('local')->assertExists($replaced->refresh()->file_path);
        Storage::disk('local')->assertMissing(["pegawai/{$employee->id}/b.pdf", "pegawai/{$employee->id}/c.pdf"]);

        $this->save($employee, ['sync_certificates' => '1']);
        $this->assertSame(0, $employee->certificates()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_form_takes_no_ijazah_file_and_leaves_one_uploaded_before(): void
    {
        $employee = Employee::factory()->create();
        $path = "pegawai/{$employee->id}/lama.pdf";
        $employee->update(['diploma_path' => $path]);
        Storage::disk('local')->put($path, 'lama');

        $this->save($employee, ['diploma' => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf'), 'remove_diploma' => '1']);
        $this->assertSame($path, $employee->refresh()->diploma_path);
        $this->assertSame([$path], Storage::disk('local')->allFiles());

        $this->actingAs($this->admin)->get(route('admin.employees.edit', $employee))
            ->assertInertia(fn ($page) => $page->missing('employee.diploma_url')->missing('employee.diploma_path')->has('options.education_levels', 8));
        $this->assertNotContains('Ijazah', array_column($this->actingAs($this->admin)->get(route('admin.employees.export-data'))->json('tables.0.columns'), 'label'));

        // It goes with the employee.
        $this->actingAs($this->admin)->delete(route('admin.employees.destroy', $employee));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInput(): array
    {
        return [
            'KTP too short' => [['id_card_number' => '123'], 'id_card_number'],
            'KTP with letters' => [['id_card_number' => '74710101019000AB'], 'id_card_number'],
            'NPWP too short' => [['npwp' => '12.345'], 'npwp'],
            'e-mail' => [['personal_email' => 'bukan-email'], 'personal_email'],
            'phone' => [['phone' => 'nanti saja'], 'phone'],
            'below SMA' => [['education_level' => 'smp'], 'education_level'],
            'contract' => [['contract_status' => 'lainnya'], 'contract_status'],
            'BPJS with a formula' => [['bpjs_kpj' => '=SUM(1)'], 'bpjs_kpj'],
            'DPLK with letters outside the number' => [['dplk_account_number' => 'BNI: 1'], 'dplk_account_number'],
            'certificate date' => [['sync_certificates' => '1', 'certificates' => [['name' => 'K3', 'valid_until' => '31/01/2026']]], 'certificates.0.valid_until'],
            'certificate without a name' => [['sync_certificates' => '1', 'certificates' => [['name' => '']]], 'certificates.0.name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('wrongInput')]
    public function test_wrong_input_is_refused(array $input, string $field): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.employees.store'), ['name' => 'Budi', 'is_active' => '1', ...$input])
            ->assertSessionHasErrors($field);
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_only_documents_are_accepted_and_no_certificate_of_someone_else(): void
    {
        $other = EmployeeCertificate::factory()->create(['name' => 'Milik orang lain']);

        $this->actingAs($this->admin)->put(route('admin.employees.update', Employee::factory()->create()), [
            'name' => 'Budi', 'is_active' => '1',
            'sync_certificates' => '1',
            'certificates' => [['id' => $other->id, 'name' => 'Diambil', 'file' => UploadedFile::fake()->create('k3.html', 1, 'text/html')]],
        ])->assertSessionHasErrors(['certificates.0.file', 'certificates.0.id']);

        $this->assertSame('Milik orang lain', $other->refresh()->name);
    }

    public function test_personal_data_stays_with_who_may_change_the_employee(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->forServiceUnit($serviceUnit)->create();
        $employee = Employee::factory()->forUnit($unit)->create([...self::PERSONAL, 'id_card_number' => '7471010101900001']);
        $certificate = EmployeeCertificate::factory()->for($employee)->create(['name' => 'Welder', 'file_path' => 'pegawai/9/s.pdf']);
        Storage::disk('local')->put('pegawai/9/s.pdf', 'sertifikat');
        $scan = route('admin.employees.certificate', [$employee, $certificate]);
        $export = route('admin.employees.export-data', ['unit_id' => $unit->id]);

        $this->get($scan)->assertRedirect(route('login'));

        // Reads the list, may not change it: no personal data anywhere.
        $reader = $this->userWithRole(RoleName::AkunUnit, $unit);
        $list = $this->actingAs($reader)->get(route('admin.employees.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('employees.data.0.contract_status_label', 'PKWT (Kontrak)')->missing('employees.data.0.id_card_number'));
        $this->assertStringNotContainsString('7471010101900001', $list->getContent());
        $this->assertStringNotContainsString('7471010101900001', $this->actingAs($reader)->get($export)->assertOk()->getContent());
        $this->actingAs($reader)->get($scan)->assertForbidden();
        $this->assertArrayNotHasKey('id_card_number', $employee->fresh()->toArray());

        // The Manager UL of the unit may; the one of another UL not.
        $manager = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);
        $this->actingAs($manager)->get(route('admin.employees.edit', $employee))->assertOk()
            ->assertInertia(fn ($page) => $page->where('employee.id_card_number', '7471010101900001')->where('employee.certificates.0.name', 'Welder')->has('options.education_levels', 8));
        $this->assertSame('sertifikat', $this->actingAs($manager)->get($scan)->assertOk()->streamedContent());
        $cells = $this->actingAs($manager)->get($export)->assertOk()->json('tables.0');
        $this->assertCount(count($cells['columns']), $cells['rows'][0]['cells']);
        $this->assertContains('7471010101900001', $cells['rows'][0]['cells']);
        $this->actingAs($this->userWithRole(RoleName::ManagerUl, ServiceUnit::factory()->create()))->get($scan)->assertForbidden();

        // A certificate is only reachable through its own employee.
        $this->actingAs($this->admin)->get(route('admin.employees.certificate', [Employee::factory()->create(), $certificate]))->assertNotFound();
    }

    public function test_deleting_the_employee_removes_the_scans_and_the_log_holds_no_values(): void
    {
        $employee = Employee::factory()->create();
        $this->save($employee, [...self::PERSONAL, 'sync_certificates' => '1', 'certificates' => [['name' => 'K3', 'file' => UploadedFile::fake()->create('i.pdf', 10, 'application/pdf')]]]);

        $log = ActivityLog::query()->latest('id')->firstOrFail();
        $this->assertContains('id_card_number', $log->properties['changed']);
        $this->assertStringNotContainsString('7471010101900001', (string) json_encode($log->properties));

        $this->actingAs($this->admin)->delete(route('admin.employees.destroy', $employee));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
