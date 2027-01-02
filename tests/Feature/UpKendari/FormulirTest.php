<?php

namespace Tests\Feature\UpKendari;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Http\Controllers\UpKendari\FormulirController;
use App\Models\ActivityLog;
use App\Models\Machine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\UpKendariFormulirRecord;
use App\Models\UpKendariJadwalRow;
use App\Models\UpKendariJadwalSheet;
use App\Models\User;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\UpKendari\UpKendariDashboard;
use App\Support\UpKendariFormulir;
use App\Support\UpKendariJadwal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Menu Formulir and the dashboard of UP Kendari (user, 2026-12-24): the five
 * CBM/PDM measurement formulir, and the figures read from them and the Jadwal.
 */
class FormulirTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $up;

    private Unit $site;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        // 23 December 23:00 UTC is already the 24th in Kendari (WITA).
        Carbon::setTestNow('2026-12-23 23:00:00');
        $this->seedAccessControl();

        $this->site = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'type' => UnitType::Pltd, 'is_active' => true]);
        $this->up = Unit::factory()->create(['code' => 'UP-KENDARI', 'name' => 'UP Kendari', 'type' => UnitType::Up, 'service_unit_id' => null, 'is_active' => true]);
        $this->user = $this->userWithRole(RoleName::OfficerCbmPdmUp, $this->up);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, int, int}>
     */
    public static function forms(): array
    {
        return [
            'oli' => ['kualitas-oli', 4, 10],
            'air' => ['kualitas-air', 5, 5],
            'pembakaran' => ['tekanan-pembakaran', 4, 10],
            'vibrasi' => ['vibrasi-rotation', 4, 2],
            'kebisingan' => ['kebisingan', 9, 1],
        ];
    }

    #[DataProvider('forms')]
    public function test_every_formulir_is_filled_reopened_and_printed(string $formulir, int $rows, int $columns): void
    {
        Machine::factory()->create(['unit_id' => $this->site->id, 'name' => 'Mirrlees 1', 'serial_number' => 'SN-77', 'is_active' => true]);
        $this->actingAs($this->user)->get(route('up-kendari.formulir.index'))->assertOk()->assertInertia(fn ($page) => $page->component('up-kendari/formulir/index'));

        $this->actingAs($this->user)->get(route('up-kendari.formulir.sheet.create', $formulir))->assertOk()
            ->assertInertia(fn ($page) => $page->component("up-kendari/formulir/{$formulir}/index")
                ->has('formulir.rows', $rows)
                ->has('formulir.columns', $columns)
                ->where('record.id', null)
                ->where('record.measured_at', '2026-12-24')
                ->where('options.sites', [['id' => $this->site->id, 'name' => 'PLTD Wua-Wua']])
                ->where("options.machines.{$this->site->id}.0", ['name' => 'Mirrlees 1', 'serial_number' => 'SN-77']));

        $column = UpKendariFormulir::FORMS[$formulir]['columns'][0]['key'];
        $row = UpKendariFormulir::measuredRows($formulir)[0];
        $filled = ['values' => [$row => [$column => '77,5', 'tidak_ada' => 'x'], 'asing' => ['x' => 'y']], 'analisa' => 'Kondisi masih baik'];
        // The Dokumentasi Ukur is required (user, 2026-12-28).
        $this->save($formulir, $filled)->assertSessionHasErrors(['new_photos' => 'Foto dokumentasi ukur wajib diunggah.']);
        $this->assertSame(0, UpKendariFormulirRecord::query()->count());
        $this->save($formulir, $filled + ['new_photos' => [UploadedFile::fake()->image('ukur.jpg')]])->assertSessionHasNoErrors()->assertRedirect();

        $record = UpKendariFormulirRecord::query()->sole();
        $this->assertSame([$this->up->id, $this->site->id, '2026-12-21'], [$record->unit_id, $record->site_unit_id, $record->measured_at->toDateString()]);
        $this->assertSame('77,5', $record->values[$row][$column]);
        $this->assertCount($rows, $record->values, 'only the cells of the definition are kept');
        $this->assertCount($columns, $record->values[$row]);
        $this->assertSame(1, ActivityLog::query()->where('description', 'like', 'Menyimpan '.UpKendariFormulir::FORMS[$formulir]['title'].' PLTD Wua-Wua%')->count());

        $this->actingAs($this->user)->get(route('up-kendari.formulir.sheet.edit', [$formulir, $record->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->where("record.values.{$row}.{$column}", '77,5')->where('record.analisa', 'Kondisi masih baik'));
        $this->actingAs($this->user)->get(route('up-kendari.formulir.sheet.index', $formulir))->assertOk()
            ->assertInertia(fn ($page) => $page->has('records', 1)->where('records.0.site', 'PLTD Wua-Wua')->where('record', null));
        $this->actingAs($this->user)->get(route('up-kendari.formulir.sheet.pdf', [$formulir, $record->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_new_formulir_starts_with_the_standards_of_the_user(): void
    {
        $this->assertSame(['conductivity' => '200-500', 'tds' => '150-200', 'ph' => '6,5 - 8', 'caco3' => '0-60', 'temperatur' => '0°C-35°C'], UpKendariFormulir::values('kualitas-air')['standard']);
        $this->assertSame('85 dB(A)', UpKendariFormulir::values('kebisingan')['standard']['db']);
        // A saved formulir shows what was saved, also an emptied standard.
        $this->assertSame('', UpKendariFormulir::values('kebisingan', ['standard' => ['db' => '']])['standard']['db']);
    }

    public function test_photos_are_added_kept_and_removed_with_the_record(): void
    {
        $this->save('kebisingan', ['new_photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertSessionHasNoErrors();
        $record = UpKendariFormulirRecord::query()->sole();
        [$first, $second] = $record->photos;
        Storage::disk('public')->put('lain/rahasia.jpg', 'x');

        $this->save('kebisingan', ['photos' => [$first, 'lain/rahasia.jpg'], 'new_photos' => [UploadedFile::fake()->image('c.jpg')]], $record)->assertSessionHasNoErrors();
        $photos = $record->fresh()->photos;
        $this->assertCount(2, $photos);
        $this->assertSame($first, $photos[0]);
        $this->assertNotContains('lain/rahasia.jpg', $photos, 'a path of another file is not taken over');
        Storage::disk('public')->assertMissing($second);

        $this->save('kebisingan', ['photos' => $photos, 'new_photos' => array_fill(0, 5, UploadedFile::fake()->image('d.jpg'))], $record)->assertSessionHasErrors('new_photos');
        $this->save('kebisingan', ['new_photos' => [UploadedFile::fake()->create('virus.pdf', 10)]], $record)->assertSessionHasErrors('new_photos.0');
        // The last photo cannot be taken off; a formulir saved without one before the rule stays savable.
        $this->save('kebisingan', ['photos' => []], $record)->assertSessionHasErrors('new_photos');
        $this->assertSame($photos, $record->fresh()->photos);
        $record->fresh()->update(['photos' => null]);
        $this->save('kebisingan', ['photos' => []], $record)->assertSessionHasNoErrors();
        $record->fresh()->update(['photos' => $photos]);

        $this->actingAs($this->user)->delete(route('up-kendari.formulir.sheet.destroy', ['kebisingan', $record->id]))->assertRedirect(route('up-kendari.formulir.sheet.index', ['formulir' => 'kebisingan', 'year' => 2026]));
        $this->assertSame(0, UpKendariFormulirRecord::query()->count());
        array_map(fn (string $path) => Storage::disk('public')->assertMissing($path), $photos);
        Storage::disk('public')->assertExists('lain/rahasia.jpg');
    }

    public function test_invalid_input_and_a_record_of_another_formulir_are_refused(): void
    {
        $this->save('kualitas-oli', ['site_unit_id' => $this->up->id])->assertSessionHasErrors('site_unit_id');
        $this->save('kualitas-oli', ['site_unit_id' => null])->assertSessionHasErrors('site_unit_id');
        $this->save('kualitas-oli', ['measured_at' => '21/12/2026'])->assertSessionHasErrors('measured_at');
        $this->save('kualitas-oli', ['values' => ['hasil' => ['tbn' => str_repeat('9', 61)]]])->assertSessionHasErrors('values.hasil.tbn');
        $this->assertSame(0, UpKendariFormulirRecord::query()->count());

        $record = UpKendariFormulirRecord::factory()->create(['unit_id' => $this->up->id, 'site_unit_id' => $this->site->id]);
        foreach (['edit', 'pdf'] as $page) {
            $this->actingAs($this->user)->get(route("up-kendari.formulir.sheet.{$page}", ['kualitas-oli', $record->id]))->assertNotFound();
        }
        $this->save('kualitas-oli', [], $record)->assertNotFound();
        $this->actingAs($this->user)->delete(route('up-kendari.formulir.sheet.destroy', ['kualitas-oli', $record->id]))->assertNotFound();
        $this->actingAs($this->user)->get('/up-kendari/formulir/tidak-ada')->assertNotFound();
        $this->assertModelExists($record);
    }

    public function test_only_up_kendari_opens_the_menu_and_a_reader_cannot_change_it(): void
    {
        $record = UpKendariFormulirRecord::factory()->create(['unit_id' => $this->up->id, 'site_unit_id' => $this->site->id]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPdm, $this->site);
        $this->actingAs($koordinator)->get(route('up-kendari.formulir.index'))->assertForbidden();
        $this->actingAs($koordinator)->get(route('up-kendari.formulir.sheet.edit', ['kebisingan', $record->id]))->assertForbidden();
        $this->actingAs($koordinator)->get(route('up-kendari.dashboard'))->assertForbidden();
        $this->save('kebisingan', [], null, $koordinator)->assertForbidden();

        Role::query()->where('name', RoleName::OfficerCbmPdmUp->value)->sole()->permissions()
            ->detach(Permission::query()->where('name', PermissionName::UpKendariFormulirWrite->value)->value('id'));
        $reader = User::query()->findOrFail($this->user->id);
        $this->actingAs($reader)->get(route('up-kendari.formulir.sheet.edit', ['kebisingan', $record->id]))->assertOk()->assertInertia(fn ($page) => $page->where('can_write', false));
        $this->actingAs($reader)->get(route('up-kendari.formulir.sheet.create', 'kebisingan'))->assertForbidden();
        $this->save('kebisingan', [], $record, $reader)->assertForbidden();
        $this->actingAs($reader)->delete(route('up-kendari.formulir.sheet.destroy', ['kebisingan', $record->id]))->assertForbidden();
    }

    public function test_the_migration_grants_the_formulir_to_pegawai_up_only_once(): void
    {
        $role = Role::query()->where('name', RoleName::PegawaiUp->value)->sole();
        $role->permissions()->detach(Permission::query()->whereIn('name', ['up_kendari.formulir.view', 'up_kendari.formulir.write'])->pluck('id'));
        $before = $role->permissions()->count();
        $migration = require database_path('migrations/2026_12_24_061000_add_up_kendari_formulir_permissions.php');
        $migration->up();
        $migration->up();
        $this->assertSame($before + 2, $role->permissions()->count());
    }

    public function test_the_pdf_follows_the_sheet_of_the_user(): void
    {
        $record = UpKendariFormulirRecord::factory()->create([
            'unit_id' => $this->up->id, 'site_unit_id' => $this->site->id, 'analisa' => "Baris satu\n<b>dua</b>",
            'values' => ['standard' => ['db' => '85 dB(A)'], 'workshop' => ['db' => '77 dB(A)'], 'status' => ['db' => 'Dibawah NAB']],
        ]);
        $html = View::make(...app(FormulirController::class)->pdfView($record->load('site')))->render();

        foreach (['LAPORAN CBM &amp; PDM UP KENDARI', 'PLTD Wua-Wua', 'Senin, 21 Desember 2026', 'NILAI AMBANG BATAS (NAB)', '77 dB(A)', 'Dibawah NAB', 'alt="TITIK AMBIL DATA"', 'Dokumentasi Ukur :', '&lt;b&gt;dua&lt;/b&gt;'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Titik Ambil Data', $html, 'the kebisingan sheet has no such line');
        $this->assertSame(1, substr_count($html, 'rowspan="6">2</td>'));
    }

    public function test_the_dashboard_counts_the_jadwal_and_the_formulir(): void
    {
        UpKendariJadwalSheet::query()->create(['jadwal' => 'cbm-quarterly', 'year' => 2026, 'settings' => UpKendariJadwal::defaultSettings('cbm-quarterly', 2026)]);
        // Three past plans of which one is realised, one plan still to come.
        UpKendariJadwalRow::query()->create(['jadwal' => 'cbm-quarterly', 'year' => 2026, 'unit_id' => $this->up->id, 'site_unit_id' => $this->site->id, 'rencana' => ['1-2', '5-1', '9-3', '12-5'], 'realisasi' => ['1-3']]);
        $make = fn (string $formulir, string $date, array $values): UpKendariFormulirRecord => UpKendariFormulirRecord::factory()->create(['formulir' => $formulir, 'unit_id' => $this->up->id, 'site_unit_id' => $this->site->id, 'measured_at' => $date, 'values' => $values]);
        $make('kebisingan', '2026-11-02', ['workshop' => ['db' => '80 dB(A)']]);
        $latest = $make('kebisingan', '2026-12-21', ['workshop' => ['db' => '77 dB(A)'], 'status' => ['db' => 'Dibawah NAB']]);
        $make('kualitas-air', '2025-12-01', ['make_up' => ['ph' => '6,59']]);

        $data = app(UpKendariDashboard::class)->build($this->user, Carbon::now());
        $cbm = $data['jadwal']['sheets'][0];
        $this->assertSame([2026, 4, 1, 3, 2], [$cbm['year'], $cbm['rencana'], $cbm['realisasi'], $cbm['due'], $cbm['late']]);
        $this->assertSame(['M1 Mei 2026', 'M3 September 2026'], array_column($data['jadwal']['late'], 'week'));
        $this->assertSame(['M5 Desember 2026'], array_column($data['jadwal']['upcoming'], 'week'));

        $forms = collect($data['formulir']['forms'])->pluck('total', 'key');
        $this->assertSame([2, 0], [$forms['kebisingan'], $forms['kualitas-air']], 'this year only');
        $this->assertSame([0, 0, 0, 0, 1, 1], $data['formulir']['monthly']['series'][4]['values']);
        $this->assertSame(['id' => $latest->id, 'date' => '2026-12-21'], $data['formulir']['coverage'][0]['dates'][4]);
        $this->assertSame('Dibawah NAB', $data['formulir']['recent'][0]['status']);
        $this->assertSame([['workshop' => ['db' => 80.0]], ['workshop' => ['db' => 77.0]]], array_column($data['formulir']['measurements'], 'values'), 'twelve months, numbers only');

        // A past month picked on the dashboard (user, 2027-01-02): as it stood at its end.
        $november = app(UpKendariDashboard::class)->build($this->user, DashboardPeriod::month(11, 2026, Carbon::now()));
        $this->assertSame([1, 0], collect($november['formulir']['forms'])->whereIn('key', ['kebisingan', 'kualitas-air'])->sortBy('key')->pluck('total')->all());
        $april = app(UpKendariDashboard::class)->build($this->user, DashboardPeriod::month(4, 2026, Carbon::now()))['jadwal'];
        $this->assertSame([1, 0], [$april['sheets'][0]['due'], $april['sheets'][0]['late']]);
        $this->assertSame(['M1 Mei 2026', 'M3 September 2026', 'M5 Desember 2026'], array_column($april['upcoming'], 'week'));

        $this->actingAs($this->user)->get(route('up-kendari.dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('up-kendari/dashboard/index')->loadDeferredProps(fn ($reload) => $reload->has('up_kendari.jadwal.sheets', 3)));
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('scope.up_kendari', true)->where('scope.pdm', false)->loadDeferredProps('up_kendari', fn ($reload) => $reload->has('up_kendari.formulir.forms', 5)));
        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $this->site))->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('scope.up_kendari', false)->where('up_kendari', null));
    }

    public function test_numbers_are_read_as_written_in_indonesia(): void
    {
        $expected = ['6,59' => 6.59, '76 dB(A)' => 76.0, '1.250' => 1250.0, '1.250,5 ppm' => 1250.5, '0.18' => 0.18, '7.09' => 7.09, '-3' => -3.0, '200-500' => null, '6,5 - 8' => null, 'Baik' => null, '' => null, '31°C' => 31.0];
        foreach ($expected as $text => $number) {
            $this->assertSame($number, UpKendariDashboard::number((string) $text), "'{$text}'");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(string $formulir, array $data, ?UpKendariFormulirRecord $record = null, ?User $user = null): TestResponse
    {
        $payload = ['site_unit_id' => $this->site->id, 'measured_at' => '2026-12-21', 'values' => UpKendariFormulir::values($formulir), ...$data];
        $request = $this->actingAs($user ?? $this->user)->from(route('up-kendari.formulir.index'));

        return $record === null
            ? $request->post(route('up-kendari.formulir.sheet.store', $formulir), $payload)
            : $request->put(route('up-kendari.formulir.sheet.update', [$formulir, $record->id]), $payload);
    }
}
