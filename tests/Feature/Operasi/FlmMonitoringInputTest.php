<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Http\Controllers\Operasi\FlmMonitoringController;
use App\Models\OperasiFlmMonitoring;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FlmMonitoringInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    public function test_an_empty_month_starts_with_one_blank_row(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.input.flm-monitoring.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operasi/input/flm-monitoring/index')
                ->has('rows', 1)
                ->where('rows.0.no_urut', 1)
                ->where('options.kondisi_awal', OperasiFlmMonitoring::KONDISI_AWAL)
                ->where('has_saved', false)
                ->where('can_write', true),
            );
    }

    /** User (2026-12-22): a to-do link's ?tanggal opens the input on that day (only a valid date of the shown month). */
    public function test_a_todo_link_date_is_passed_to_the_page_only_inside_the_month(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $open = fn (array $query) => $this->actingAs($user)
            ->get(route('operasi.input.flm-monitoring.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026, ...$query]))
            ->assertOk();

        $open(['tanggal' => '2026-12-21'])->assertInertia(fn ($page) => $page->where('focus_date', '2026-12-21')->has('rows', 1));
        $open([])->assertInertia(fn ($page) => $page->where('focus_date', null));
        $open(['tanggal' => '2026-11-30'])->assertInertia(fn ($page) => $page->where('focus_date', null));
        $open(['tanggal' => '2026-12-32'])->assertInertia(fn ($page) => $page->where('focus_date', null));
        $open(['tanggal' => '21-12-2026'])->assertInertia(fn ($page) => $page->where('focus_date', null));
        $open(['tanggal' => ['x']])->assertInertia(fn ($page) => $page->where('focus_date', null));

        // Opening with a date saves nothing.
        $this->assertSame(0, OperasiFlmMonitoring::query()->count());
    }

    public function test_findings_are_saved_renumbered_and_blank_rows_skipped(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $photo = fn (): UploadedFile => UploadedFile::fake()->image('eviden.jpg');

        $this->actingAs($user)
            ->post(route('operasi.input.flm-monitoring.store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'rows' => [
                    ['mesin' => 'Fuel Transfer Pump', 'tanggal' => '2026-08-20', 'masalah' => 'Terdapat kebocoran BBM', 'kondisi_awal' => ['bersihkan', 'kencangkan', 'perbaikan_koneksi'], 'kondisi_akhir' => 'Ditadah', 'catatan' => 'Ditindaklanjuti oleh tim HAR', 'status' => 'close', 'foto_awal_file' => $photo(), 'foto_akhir_file' => $photo()],
                    ['mesin' => '', 'tanggal' => null, 'masalah' => '', 'kondisi_awal' => [], 'status' => 'open'],
                    ['mesin' => 'Muffler Cummins #6', 'tanggal' => '2026-08-28', 'masalah' => 'Sisi kanan miring', 'kondisi_awal' => ['perbaikan_koneksi'], 'kondisi_akhir' => 'Backlog', 'status' => 'open', 'foto_awal_file' => $photo()],
                ],
            ])
            ->assertRedirect()->assertSessionHasNoErrors();

        $rows = OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->orderBy('no_urut')->get();
        $this->assertSame([1, 2], $rows->pluck('no_urut')->all());
        $this->assertSame(['bersihkan', 'kencangkan', 'perbaikan_koneksi'], $rows[0]->kondisi_awal);
        $this->assertSame('2026-08-28', $rows[1]->tanggal->toDateString());

        $this->actingAs($user)
            ->get(route('operasi.input.flm-monitoring.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->where('has_saved', true)->where('rows.0.mesin', 'Fuel Transfer Pump')->has('rows', 2));

        // A row deleted and saved stays gone: the page adds no blank rows back.
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [['mesin' => 'Muffler Cummins #6', 'tanggal' => '2026-08-28', 'masalah' => 'Sisi kanan miring', 'kondisi_awal' => [], 'status' => 'open', 'foto_awal' => $rows[1]->foto_awal]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($user)
            ->get(route('operasi.input.flm-monitoring.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.mesin', 'Muffler Cummins #6'));

        // Deleting every row empties the month.
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => []])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->count());
    }

    public function test_the_kondisi_awal_and_akhir_photos_are_stored_kept_replaced_and_removed(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $finding = ['mesin' => 'Fuel Transfer Pump', 'tanggal' => '2026-08-20', 'masalah' => 'Bocor BBM', 'status' => 'open'];

        // The operator (field input) uploads both photos.
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => [
            $finding + ['foto_awal_file' => UploadedFile::fake()->image('awal.jpg'), 'foto_akhir_file' => UploadedFile::fake()->image('akhir.jpg')],
        ]])->assertSessionHasNoErrors();

        $row = OperasiFlmMonitoring::query()->firstOrFail();
        $this->assertStringStartsWith("operasi-flm/{$unit->id}/", $row->foto_awal);
        $this->assertStringStartsWith("operasi-flm/{$unit->id}/", $row->foto_akhir);
        Storage::disk('public')->assertExists([$row->foto_awal, $row->foto_akhir]);
        [$awal, $akhir] = [$row->foto_awal, $row->foto_akhir];

        $this->actingAs($user)->get(route('operasi.input.flm-monitoring.index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.foto_awal', $awal)
                ->where('rows.0.foto_awal_url', fn (?string $url): bool => $url !== null && str_contains($url, $awal))
                ->has('rows', 1));

        // Saved again: the kept awal stays, the akhir is replaced (its old file deleted).
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => [
            $finding + ['foto_awal' => $awal, 'foto_akhir' => $akhir, 'foto_akhir_file' => UploadedFile::fake()->image('akhir-baru.jpg')],
        ]])->assertSessionHasNoErrors();

        $row = OperasiFlmMonitoring::query()->firstOrFail();
        $this->assertSame($awal, $row->foto_awal);
        $this->assertNotSame($akhir, $row->foto_akhir);
        Storage::disk('public')->assertExists([$awal, $row->foto_akhir]);
        Storage::disk('public')->assertMissing($akhir);

        // A path outside the unit's FLM folder is never taken over, and the foto awal is required.
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => [
            $finding + ['foto_awal' => 'logistik/lain/1/bukan-miliknya.jpg', 'foto_akhir' => $row->foto_akhir],
        ]])->assertSessionHasErrors('rows.0.foto_awal');
        Storage::disk('public')->assertExists([$awal, $row->foto_akhir]);

        // Taking the foto akhir off an open finding deletes its file.
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => [
            $finding + ['foto_awal' => $awal],
        ]])->assertSessionHasNoErrors();
        $this->assertNull(OperasiFlmMonitoring::query()->firstOrFail()->foto_akhir);
        Storage::disk('public')->assertMissing($row->foto_akhir);
    }

    /** User (2026-12-28): the eviden is required; a finding saved before the rule stays savable. */
    public function test_the_foto_awal_is_required_and_the_foto_akhir_once_closed(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $store = fn (array $rows) => $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => $rows]);
        $finding = ['mesin' => 'Pompa BBM', 'tanggal' => '2026-08-20', 'masalah' => 'Bocor', 'status' => 'open'];
        $photo = fn (): UploadedFile => UploadedFile::fake()->image('eviden.jpg');

        // Nothing is stored, not even the photo of the other finding.
        $store([$finding + ['foto_awal_file' => $photo()], ['mesin' => 'Genset'] + $finding])
            ->assertSessionHasErrors(['rows.1.foto_awal' => 'Foto eviden wajib diunggah: kondisi awal temuan #2 (Genset).'])
            ->assertSessionDoesntHaveErrors('rows.0.foto_awal');
        $this->assertSame(0, OperasiFlmMonitoring::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $store([$finding + ['foto_awal_file' => $photo()]])->assertSessionHasNoErrors();
        $saved = OperasiFlmMonitoring::query()->sole();
        $row = ['uid' => $saved->uid, 'foto_awal' => $saved->foto_awal] + $finding;

        // Closing asks for the foto akhir.
        $store([['status' => 'close'] + $row])->assertSessionHasErrors('rows.0.foto_akhir');
        $this->assertSame('open', OperasiFlmMonitoring::query()->sole()->status);
        $store([['status' => 'close', 'foto_akhir_file' => $photo()] + $row])->assertSessionHasNoErrors();
        $this->assertSame('close', OperasiFlmMonitoring::query()->sole()->status);

        // Saved without a photo before the rule: still savable, but a new finding beside it is not.
        $old = OperasiFlmMonitoring::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 9, 'no_urut' => 1, 'uid' => 'temuan-lama', 'mesin' => 'Lama', 'status' => 'open', 'foto_awal' => null, 'foto_akhir' => null]);
        $september = ['unit_id' => $unit->id, 'month' => 9, 'year' => 2026];
        $oldRow = ['uid' => $old->uid, 'mesin' => 'Lama', 'tanggal' => '2026-09-01', 'masalah' => 'Diperbarui', 'status' => 'open'];
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $september + ['rows' => [$oldRow, ['tanggal' => '2026-09-02'] + $finding]])
            ->assertSessionHasErrors('rows.1.foto_awal')->assertSessionDoesntHaveErrors('rows.0.foto_awal');
        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $september + ['rows' => [$oldRow]])->assertSessionHasNoErrors();
        $this->assertSame('Diperbarui', OperasiFlmMonitoring::query()->where('month', 9)->sole()->masalah);
    }

    public function test_a_finding_with_only_a_photo_is_kept_and_a_non_image_is_rejected(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => [
            ['status' => 'open', 'foto_awal_file' => UploadedFile::fake()->image('awal.jpg')],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1, OperasiFlmMonitoring::query()->count());

        $this->actingAs($user)->post(route('operasi.input.flm-monitoring.store'), $period + ['rows' => [
            ['mesin' => 'Pompa', 'status' => 'open', 'foto_akhir_file' => UploadedFile::fake()->create('catatan.pdf', 10, 'application/pdf')],
        ]])->assertSessionHasErrors('rows.0.foto_akhir_file');
    }

    public function test_the_photos_are_printed_in_the_pdf(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $path = UploadedFile::fake()->image('awal.png')->store("operasi-flm/{$unit->id}", 'public');
        OperasiFlmMonitoring::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'mesin' => 'Pompa', 'foto_awal' => $path]);

        [$view, $data] = app(FlmMonitoringController::class)->pdfView($unit, 8, 2026);
        $html = view($view, $data)->render();

        $this->assertSame(['foto_awal' => 'Kondisi Awal', 'foto_akhir' => 'Kondisi Akhir'], $data['photos']);
        $this->assertStringContainsString('Eviden', $html);
        $this->assertStringContainsString('data:image/png;base64,', $data['rows'][0]['foto_awal_url']);
        $this->assertNull($data['rows'][0]['foto_akhir_url']);
    }

    public function test_an_unknown_kondisi_awal_is_rejected(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->post(route('operasi.input.flm-monitoring.store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => [['mesin' => 'Pompa', 'kondisi_awal' => ['dicat'], 'status' => 'open']]])
            ->assertSessionHasErrors('rows.0.kondisi_awal.0');
    }

    public function test_the_pdf_is_landscape(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        OperasiFlmMonitoring::factory()->create(['unit_id' => $unit->id]);

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.input.flm-monitoring.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $this->assertSame('L', $reader->getTemplateSize($reader->importPage(1))['orientation']);
    }

    public function test_a_role_without_operasi_input_cannot_save(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->post(route('operasi.input.flm-monitoring.store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => []])
            ->assertForbidden();
    }

    public function test_non_rutin_kategori_and_source_key_survive_resave(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $finding = OperasiFlmMonitoring::query()->create([
            'uid' => '11111111-1111-1111-1111-111111111111',
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'mesin' => 'MIRRLEES #1 — Block Cam',
            'tanggal' => '2026-08-15',
            'masalah' => 'Rembesan oli',
            'kondisi_awal' => [],
            'status' => 'open',
            'kategori' => OperasiFlmMonitoring::KATEGORI_NON_RUTIN,
            'source_key' => 'patrol_entry:99:item:1',
        ]);

        $this->actingAs($user)
            ->post(route('operasi.input.flm-monitoring.store'), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'rows' => [[
                    'uid' => $finding->uid,
                    'mesin' => $finding->mesin,
                    'tanggal' => '2026-08-15',
                    'masalah' => $finding->masalah,
                    'kondisi_awal' => ['kencangkan'],
                    'status' => 'open',
                    'kategori' => OperasiFlmMonitoring::KATEGORI_NON_RUTIN,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $fresh = OperasiFlmMonitoring::query()->sole();
        $this->assertSame(OperasiFlmMonitoring::KATEGORI_NON_RUTIN, $fresh->kategori);
        $this->assertSame('patrol_entry:99:item:1', $fresh->source_key);
    }
}
