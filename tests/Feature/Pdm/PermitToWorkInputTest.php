<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Http\Controllers\Pdm\PermitToWorkController;
use App\Http\Controllers\PublicMediaController;
use App\Models\OperasiPermitToWork;
use App\Models\PdmPermitToWork;
use App\Models\Unit;
use App\Services\Pdm\PdmDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * PdM reads the Permit to Work of Operasi (user, 2027-01-02): "tarik saja data operasi".
 */
class PermitToWorkInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    private function photo(string $name = 'ptw.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 320, 240);
    }

    /** @param  array<string, mixed>  $attributes */
    private function operasiPermit(Unit $unit, int $no, array $attributes = []): OperasiPermitToWork
    {
        return OperasiPermitToWork::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => $no,
            'uraian' => "PTW Operasi {$no}", 'tanggal' => sprintf('2026-08-%02d', $no), 'status' => 'open', ...$attributes,
        ]);
    }

    public function test_the_page_shows_thirty_numbered_rows(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.permit-to-work.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/permit-to-work/index')
                ->has('rows', PermitToWorkController::MIN_ROWS)
                ->where('rows.29', ['id' => null, 'no_urut' => 30, 'uraian' => '', 'tanggal' => '', 'status' => 'open', 'eviden' => null, 'eviden_url' => null])
                ->where('own_rows', false),
            );
    }

    public function test_blank_rows_are_skipped_and_permits_renumbered(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $this->operasiPermit($unit, 1, ['status' => 'close']);
        $this->operasiPermit($unit, 2, ['uraian' => '', 'tanggal' => null]);
        $this->operasiPermit($unit, 3);
        // Another unit and another month stay out.
        $this->operasiPermit(Unit::factory()->create(['is_active' => true]), 4);
        $this->operasiPermit($unit, 5, ['month' => 7, 'tanggal' => '2026-07-05']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.permit-to-work.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('rows', PermitToWorkController::MIN_ROWS)->where('own_rows', false)
                ->where('rows', fn ($rows): bool => collect($rows)->where('uraian', '!=', '')
                    ->map(fn ($row): array => [$row['no_urut'], $row['uraian'], $row['tanggal'], $row['status']])->values()->all()
                    === [[1, 'PTW Operasi 1', '2026-08-01', 'close'], [2, 'PTW Operasi 3', '2026-08-03', 'open']]));

        $this->assertSame([1, 1], array_values(array_intersect_key(app(PermitToWorkController::class)->pdfView($unit, 8, 2026)[1], ['totalOpen' => 1, 'totalClose' => 1])));
    }

    public function test_the_pdf_is_portrait_like_the_form(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        PdmPermitToWork::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1]);

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.permit-to-work.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $this->assertSame('P', $reader->getTemplateSize($reader->importPage(1))['orientation']);
    }

    public function test_what_operasi_changes_or_deletes_follows_at_once(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $operasi = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $save = fn (array ...$rows) => $this->actingAs($operasi)->post(route('operasi.input.permit-to-work.store'), $period + ['rows' => $rows])->assertSessionHasNoErrors();
        $shown = function () use ($pdm, $period): array {
            $rows = $this->actingAs($pdm)->get(route('pdm.input.permit-to-work.index', $period))->assertOk()->inertiaProps('rows');

            return collect($rows)->where('uraian', '!=', '')->map(fn (array $row): array => [$row['uraian'], $row['status']])->values()->all();
        };

        $save(
            ['no_urut' => 1, 'uraian' => 'Dihapus', 'tanggal' => '2026-08-04', 'status' => 'open', 'eviden_file' => $this->photo()],
            ['no_urut' => 2, 'uraian' => 'Disimpan', 'tanggal' => '2026-08-05', 'status' => 'open', 'eviden_file' => $this->photo()],
        );
        $this->assertSame([['Dihapus', 'open'], ['Disimpan', 'open']], $shown());

        $kept = OperasiPermitToWork::query()->where('no_urut', 2)->sole();
        $save(
            ['no_urut' => 1, 'uraian' => '', 'tanggal' => null, 'status' => 'open', 'eviden' => null],
            ['no_urut' => 2, 'uraian' => 'Disimpan', 'tanggal' => '2026-08-05', 'status' => 'close', 'eviden' => $kept->eviden],
        );
        $this->assertSame([['Disimpan', 'close']], $shown());
    }

    public function test_the_eviden_photo_opens_on_the_page_and_is_printed(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $permit = $this->operasiPermit($unit, 1, ['eviden' => $this->photo()->store("operasi-ptw/{$unit->id}", 'public')]);
        $url = PublicMediaController::url((string) $permit->eviden);

        $this->actingAs($user)->get(route('pdm.input.permit-to-work.index', $period))->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.id', $permit->id)->where('rows.0.eviden', $permit->eviden)->where('rows.0.eviden_url', $url));
        $this->get($url)->assertOk()->assertHeader('content-type', 'image/jpeg');

        [$view, $data] = app(PermitToWorkController::class)->pdfView($unit, 8, 2026);
        $this->assertSame(1, $data['totalEviden']);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('EVIDEN FOTO', $html);
        $this->assertStringContainsString('<img src="data:image/', $html);
        $this->assertStringContainsString('1 foto', $html);

        // The Laporan PdM holds the photo as a link; only its PDF embeds it.
        $part = collect(app(PdmDocumentBuilder::class)->build($unit, 8, 2026)['parts'])->firstWhere('key', 'permit-to-work');
        $this->assertTrue($part['saved']);
        $this->assertStringContainsString('src="'.$url.'"', $part['body']);
    }

    public function test_a_month_without_ptw_of_operasi_keeps_showing_what_pdm_saved_before(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $own = PdmPermitToWork::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'uraian' => 'Isian PdM lama']);
        $page = fn () => $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.permit-to-work.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))->assertOk();

        $page()->assertInertia(fn ($page) => $page->where('rows.0.uraian', 'Isian PdM lama')->where('own_rows', true));

        $this->operasiPermit($unit, 3);
        $page()->assertInertia(fn ($page) => $page->where('rows.0.uraian', 'PTW Operasi 3')->where('rows.1.uraian', '')->where('own_rows', false));
        // Left out, not deleted.
        $this->assertModelExists($own);
    }

    public function test_pdm_does_not_save_permits_of_its_own(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->post(route('pdm.input.permit-to-work.index'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'rows' => [['uraian' => 'x', 'status' => 'open', 'eviden_file' => $this->photo()]],
            ])
            ->assertStatus(405);
        $this->assertDatabaseEmpty('pdm_permit_to_works');
    }
}
