<?php

namespace Tests\Feature\UpKendari;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Http\Requests\UpKendari\ProjectRequest;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\UpKendariProjectRecord;
use App\Models\User;
use App\Services\UpKendari\ProjectSheets;
use App\Support\UpKendariProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Menu Input Project of UP Kendari (user, 2026-12-24): what the Laporan CBM, PDM
 * & Maturity Level prints besides the Jadwal and the Formulir.
 */
class ProjectTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $up;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        // 31 December 23:00 UTC is already the new year in Kendari (WITA).
        Carbon::setTestNow('2026-12-31 23:00:00');
        $this->seedAccessControl();

        ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua', 'is_active' => true]);
        Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'type' => UnitType::Pltd, 'is_active' => true]);
        $this->up = Unit::factory()->create(['code' => 'UP-KENDARI', 'name' => 'UP Kendari', 'type' => UnitType::Up, 'service_unit_id' => null, 'is_active' => true]);
        $this->user = $this->userWithRole(RoleName::OfficerCbmPdmUp, $this->up);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function inputs(): array
    {
        return [
            'tim' => ['tim-maturity-level', ['nama' => 'Triono', 'jabatan' => 'Officer']],
            'data teknis' => ['data-teknis', ['nama' => 'Haliza', 'area' => 'UL PLTD Wua Wua', 'keterangan' => 'Baik']],
            'ik' => ['daftar-ik', ['judul' => 'IK Vibrasi', 'tanggal_terbit' => '2026-08-01']],
            'kompetensi' => ['sertifikat-kompetensi', ['nama' => 'Triono', 'judul' => 'Vibration Analyst', 'berlaku_sampai' => '2028-01-01']],
            'peralatan' => ['sertifikat-peralatan', ['nama' => 'Oneprod Falcon', 'judul' => 'Kalibrasi']],
            'lampiran' => ['lampiran', ['jenis' => 'Dokumentasi Kegiatan', 'tanggal' => '2026-12-10', 'lokasi' => 'PLTD Wua-Wua', 'judul' => 'Pengukuran']],
        ];
    }

    /**
     * @param  array<string, string>  $data
     */
    #[DataProvider('inputs')]
    public function test_every_input_is_filled_reopened_printed_and_deleted(string $input, array $data): void
    {
        UpKendariProjectRecord::factory()->create(['input' => 'data-teknis', 'unit_id' => $this->up->id, 'data' => ['nama' => 'Oneprod Falcon']]);

        $this->actingAs($this->user)->get(route('up-kendari.project.index'))->assertOk()->assertInertia(fn ($page) => $page->component('up-kendari/project/index'));
        $this->actingAs($this->user)->get(route('up-kendari.project.input.create', $input))->assertOk()
            ->assertInertia(fn ($page) => $page->component("up-kendari/project/{$input}/index")->where('record.id', null)->where('project.key', $input)->where('can_write', true)->has('limits.file_kb'));

        $year = $input === 'lampiran' ? ['year' => 2026] : [];
        $this->actingAs($this->user)->post(route('up-kendari.project.input.store', $input), ['data' => [...$data, 'asing' => 'x']])
            ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success')
            ->assertRedirect(route('up-kendari.project.input.index', ['input' => $input, ...$year]));

        $record = UpKendariProjectRecord::query()->where('input', $input)->latest('id')->firstOrFail();
        $this->assertSame(UpKendariProject::data($input, $data), $record->data);
        $this->assertSame($this->up->id, $record->unit_id);
        $this->assertSame($input === 'lampiran' ? '2026-12-10' : null, $record->dated_at?->toDateString());

        $this->actingAs($this->user)->get(route('up-kendari.project.input.index', ['input' => $input, ...$year]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('record', null)->where('records', fn ($records): bool => collect($records)->contains('id', $record->id)));
        $this->actingAs($this->user)->get(route('up-kendari.project.input.edit', [$input, $record->id]))->assertOk()->assertInertia(fn ($page) => $page->where('record.data', $record->data));
        $this->actingAs($this->user)->get(route('up-kendari.project.input.pdf', ['input' => $input, ...$year]))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->user)->delete(route('up-kendari.project.input.destroy', [$input, $record->id]))->assertRedirect();
        $this->assertModelMissing($record);
        $this->assertSame(2, ActivityLog::query()->where('user_id', $this->user->id)->where('description', 'like', '%'.UpKendariProject::INPUTS[$input]['title'].'%')->count());
    }

    public function test_the_specifications_of_a_tool_keep_their_lines_and_drop_the_empty_ones(): void
    {
        $this->actingAs($this->user)->post(route('up-kendari.project.input.store', 'data-teknis'), [
            'data' => ['nama' => 'Haliza', 'area' => 'UP Kendari'],
            'specs' => ['judul' => 'Diesel Diagnostik', 'items' => [['label' => 'Sensor', 'isi' => "1. Vibrasi\n2. Combustion"], ['label' => '', 'isi' => ''], ['label' => 'Tipe', 'isi' => 'Dynamic']]],
        ])->assertSessionHasNoErrors();

        $record = UpKendariProjectRecord::query()->sole();
        $this->assertSame(['judul' => 'Diesel Diagnostik', 'items' => [['label' => 'Sensor', 'isi' => "1. Vibrasi\n2. Combustion"], ['label' => 'Tipe', 'isi' => 'Dynamic']]], $record->specs);

        [$view, $data] = app(ProjectSheets::class)->pdfView('data-teknis', collect([$record]));
        $html = View::make($view, $data)->render();
        $this->assertStringContainsString('2. Combustion', $html);
        $this->assertStringContainsString('Haliza', $html);
    }

    public function test_the_files_are_private_and_follow_their_record(): void
    {
        $this->actingAs($this->user)->post(route('up-kendari.project.input.store', 'daftar-ik'), [
            'data' => ['judul' => 'IK Vibrasi'],
            'new_files' => [UploadedFile::fake()->image('foto.jpg'), UploadedFile::fake()->create('IK 01.pdf', 40, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $record = UpKendariProjectRecord::query()->sole();
        [$photo, $pdf] = $record->files;
        $this->assertSame('IK 01.pdf', $pdf['name']);
        Storage::disk('local')->assertExists([$photo['path'], $pdf['path']]);

        $url = null;
        $this->actingAs($this->user)->get(route('up-kendari.project.input.edit', ['daftar-ik', $record->id]))
            ->assertInertia(function ($page) use (&$url) {
                $url = $page->toArray()['props']['record']['files'][1]['url'];

                return $page->where('record.files.0.pdf', false)->where('record.files.1.pdf', true);
            });
        $this->actingAs($this->user)->get($url)->assertOk();
        $this->actingAs($this->userWithRole(RoleName::OfficerCbmPdmUp, $this->up))->get('/up-kendari/berkas/daftar-ik/..%2F..%2F.env')->assertNotFound();
        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, Unit::query()->where('code', 'PLTD-WUAWUA')->first()))->get($url)->assertForbidden();

        // Dropping the photo deletes its file; a path of another record is never adopted.
        $this->actingAs($this->user)->put(route('up-kendari.project.input.update', ['daftar-ik', $record->id]), ['data' => ['judul' => 'IK Vibrasi'], 'files' => [$pdf['path'], 'up-kendari/data-teknis/lain.jpg']])->assertSessionHasNoErrors();
        $this->assertSame([$pdf], $record->refresh()->files);
        Storage::disk('local')->assertMissing($photo['path']);

        $this->actingAs($this->user)->delete(route('up-kendari.project.input.destroy', ['daftar-ik', $record->id]));
        Storage::disk('local')->assertMissing($pdf['path']);
    }

    public function test_wrong_values_are_refused(): void
    {
        $store = fn (string $input, array $payload) => $this->actingAs($this->user)->post(route('up-kendari.project.input.store', $input), $payload);

        $store('data-teknis', ['data' => ['area' => 'Bukan Unit']])->assertSessionHasErrors(['data.nama']);
        $store('lampiran', ['data' => ['judul' => 'X', 'jenis' => 'Lain-lain', 'tanggal' => '10-12-2026']])->assertSessionHasErrors(['data.jenis', 'data.tanggal']);
        $store('data-teknis', ['data' => ['nama' => 'Haliza', 'area' => 'UP Kendari'], 'new_files' => [UploadedFile::fake()->create('alat.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('new_files.0');
        $store('daftar-ik', ['data' => ['judul' => 'IK'], 'new_files' => array_fill(0, ProjectRequest::MAX_FILES + 1, UploadedFile::fake()->image('a.jpg'))])->assertSessionHasErrors('new_files');
        $this->assertDatabaseCount('up_kendari_project_records', 0);
    }

    public function test_the_lampiran_list_shows_one_year_and_the_current_year_is_that_of_kendari(): void
    {
        foreach (['2026-12-10', '2027-01-01'] as $date) {
            UpKendariProjectRecord::factory()->create(['input' => 'lampiran', 'unit_id' => $this->up->id, 'data' => ['judul' => $date, 'tanggal' => $date], 'dated_at' => $date]);
        }

        $this->actingAs($this->user)->get(route('up-kendari.project.input.index', 'lampiran'))
            ->assertInertia(fn ($page) => $page->where('filters.year', 2027)->where('options.years', [2027, 2026])->has('records', 1)->where('records.0.title', '2027-01-01'));
        $this->actingAs($this->user)->get(route('up-kendari.project.input.index', ['input' => 'lampiran', 'year' => 2026]))->assertInertia(fn ($page) => $page->has('records', 1)->where('records.0.title', '2026-12-10'));
        $this->actingAs($this->user)->get(route('up-kendari.project.input.index', 'daftar-ik'))->assertInertia(fn ($page) => $page->where('filters.year', null));
    }

    public function test_only_up_kendari_reads_and_writes_it(): void
    {
        $record = UpKendariProjectRecord::factory()->create(['unit_id' => $this->up->id]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPdm, Unit::query()->where('code', 'PLTD-WUAWUA')->first());

        $this->actingAs($koordinator)->get(route('up-kendari.project.index'))->assertForbidden();
        $this->actingAs($koordinator)->get(route('up-kendari.project.input.edit', ['daftar-ik', $record->id]))->assertForbidden();
        $this->actingAs($koordinator)->post(route('up-kendari.project.input.store', 'daftar-ik'), ['data' => ['judul' => 'X']])->assertForbidden();
        $this->actingAs($koordinator)->delete(route('up-kendari.project.input.destroy', ['daftar-ik', $record->id]))->assertForbidden();

        // A record opened under another input is not found.
        $this->actingAs($this->user)->get(route('up-kendari.project.input.edit', ['lampiran', $record->id]))->assertNotFound();
        $this->actingAs($this->user)->get('/up-kendari/project/tidak-ada')->assertNotFound();
        $this->assertModelExists($record);
    }

    public function test_the_migration_adds_the_permissions_team_and_equipment_once(): void
    {
        $role = Role::query()->where('name', RoleName::PegawaiUp->value)->firstOrFail();
        $names = [PermissionName::UpKendariProjectView->value, PermissionName::UpKendariProjectWrite->value, PermissionName::UpKendariLaporanView->value, PermissionName::UpKendariLaporanWrite->value];
        $role->permissions()->detach(Permission::query()->whereIn('name', $names)->pluck('id'));
        $migration = require database_path('migrations/2026_12_24_071000_add_up_kendari_project_permissions_and_data.php');

        $migration->up();
        $migration->up();

        $this->assertSame(4, $role->permissions()->whereIn('name', $names)->count());
        $this->assertSame(['Ikbal Patappoi', 'Agung Saputra', 'Triono', 'Lathifah Zahrani Madjid', 'Rahma Yulia Umar'], app(ProjectSheets::class)->records('tim-maturity-level')->pluck('data.nama')->all());
        $this->assertSame(6, UpKendariProjectRecord::query()->where('input', 'data-teknis')->count());
        $this->assertSame([], app(ProjectSheets::class)->records('data-teknis')->last()->specs['items'] ?? []);
    }
}
