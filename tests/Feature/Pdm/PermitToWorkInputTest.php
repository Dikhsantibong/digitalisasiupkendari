<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Http\Controllers\Pdm\PermitToWorkController;
use App\Http\Controllers\PublicMediaController;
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
                ->where('can_write', true),
            );
    }

    public function test_blank_rows_are_skipped_and_permits_renumbered(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->post(route('pdm.input.permit-to-work.store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'rows' => [
                    ['uraian' => 'Pengukuran vibrasi mesin #1', 'tanggal' => '2026-08-04', 'status' => 'close', 'eviden_file' => $this->photo()],
                    ['uraian' => '', 'tanggal' => null, 'status' => 'open'],
                    ['uraian' => 'Sampling oli trafo', 'tanggal' => '2026-08-10', 'status' => 'open', 'eviden_file' => $this->photo()],
                ],
            ])
            ->assertRedirect()->assertSessionHasNoErrors();

        $permits = PdmPermitToWork::query()->where('unit_id', $unit->id)->orderBy('no_urut')->get();
        $this->assertSame([1, 2], $permits->pluck('no_urut')->all());
        $this->assertSame(['close', 'open'], $permits->pluck('status')->all());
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

    public function test_deleting_a_saved_permit_row_removes_it_from_database(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($user)->post(route('pdm.input.permit-to-work.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [
                ['uraian' => 'PTW #1 Dihapus', 'tanggal' => '2026-08-04', 'status' => 'open', 'eviden_file' => $this->photo()],
                ['uraian' => 'PTW #2 Disimpan', 'tanggal' => '2026-08-05', 'status' => 'close', 'eviden_file' => $this->photo()],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        [$removed, $kept] = PdmPermitToWork::query()->orderBy('no_urut')->get()->all();

        $this->actingAs($user)->post(route('pdm.input.permit-to-work.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [
                // As the page sends it: the cleared row stays in place, the next one keeps its photo.
                ['id' => $removed->id, 'uraian' => '', 'tanggal' => null, 'status' => 'open', 'eviden' => null],
                ['id' => $kept->id, 'uraian' => 'PTW #2 Disimpan', 'tanggal' => '2026-08-05', 'status' => 'close', 'eviden' => $kept->eviden],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $permits = PdmPermitToWork::query()->where('unit_id', $unit->id)->orderBy('no_urut')->get();
        $this->assertCount(1, $permits);
        $this->assertSame('PTW #2 Disimpan', $permits[0]->uraian);
        $this->assertSame(1, $permits[0]->no_urut);
        $this->assertSame($kept->eviden, $permits[0]->eviden);
        Storage::disk('public')->assertMissing($removed->eviden);
        Storage::disk('public')->assertExists($kept->eviden);
    }

    public function test_the_eviden_photo_opens_on_the_page_and_is_printed(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)->post(route('pdm.input.permit-to-work.store'), $period + [
            'rows' => [['uraian' => 'Pengukuran vibrasi', 'tanggal' => '2026-08-04', 'status' => 'close', 'eviden_file' => $this->photo()]],
        ])->assertSessionHasNoErrors();

        $permit = PdmPermitToWork::query()->sole();
        $url = PublicMediaController::url((string) $permit->eviden);
        $this->assertStringStartsWith("pdm/permit-to-work/{$unit->id}/", (string) $permit->eviden);

        $this->get(route('pdm.input.permit-to-work.index', $period))->assertOk()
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
        $this->assertStringContainsString('src="'.$url.'"', $part['body']);
    }

    public function test_a_photo_is_replaced_and_a_path_of_another_month_is_refused(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $save = fn (int $month, array $row) => $this->actingAs($user)->post(route('pdm.input.permit-to-work.store'), [
            'unit_id' => $unit->id, 'month' => $month, 'year' => 2026,
            'rows' => [['uraian' => 'Sampling oli', 'tanggal' => "2026-0{$month}-05", 'status' => 'open', ...$row]],
        ]);

        $save(7, ['eviden_file' => $this->photo()])->assertSessionHasNoErrors();
        $july = PdmPermitToWork::query()->where('month', 7)->sole();
        $save(8, ['eviden' => $july->eviden])->assertSessionHasErrors('rows.0.eviden');
        $save(8, ['eviden_file' => UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf')])
            ->assertSessionHasErrors(['rows.0.eviden_file' => 'Eviden PTW harus berupa foto.']);

        $save(7, ['id' => $july->id, 'eviden' => $july->eviden, 'eviden_file' => $this->photo('baru.jpg')])->assertSessionHasNoErrors();
        $replaced = PdmPermitToWork::query()->where('month', 7)->sole();
        $this->assertNotSame($july->eviden, $replaced->eviden);
        Storage::disk('public')->assertMissing($july->eviden);
        Storage::disk('public')->assertExists($replaced->eviden);
    }

    public function test_an_invalid_status_is_rejected(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->post(route('pdm.input.permit-to-work.store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'rows' => [['uraian' => 'x', 'status' => 'pending']],
            ])
            ->assertSessionHasErrors('rows.0.status');
    }
}
