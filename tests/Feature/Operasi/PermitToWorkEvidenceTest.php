<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Http\Controllers\Operasi\PermitToWorkController;
use App\Http\Controllers\PublicMediaController;
use App\Models\OperasiPermitToWork;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Input Operasi "Permit to Work": uploading, keeping, replacing, and deleting
 * eviden photos alongside PTW rows, plus PDF embedding.
 */
class PermitToWorkEvidenceTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_eviden_photo_upload_appears_in_index_and_pdf(): void
    {
        Storage::fake('public');
        $this->seedAccessControl();

        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $photo = UploadedFile::fake()->image('ptw-eviden.jpg', 320, 240);

        $this->actingAs($user)
            ->post(route('operasi.input.permit-to-work.store'), [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'rows' => [
                    [
                        'no_urut' => 1,
                        'uraian' => 'Overhaul pompa BBM #1',
                        'tanggal' => '2026-12-10',
                        'status' => 'open',
                        'eviden' => null,
                        'eviden_file' => $photo,
                    ],
                ],
            ])
            ->assertRedirect();

        $record = OperasiPermitToWork::query()
            ->where('unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 12)
            ->where('no_urut', 1)
            ->firstOrFail();

        $this->assertNotNull($record->eviden);
        $this->assertStringStartsWith("operasi-ptw/{$unit->id}/", $record->eviden);
        Storage::disk('public')->assertExists($record->eviden);

        $this->actingAs($user)
            ->get(route('operasi.input.permit-to-work.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('operasi/input/permit-to-work/index')
                ->where('rows.0.eviden', $record->eviden)
                ->where('rows.0.eviden_url', fn ($url) => is_string($url) && $url !== '')
                ->where('summary.total_open', 1),
            );

        // The photo itself opens (2026-12-31: `operasi-ptw/` was missing from the allowed folders, so every photo was a 403).
        $this->actingAs($user)
            ->get(PublicMediaController::url($record->eviden))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');

        [, $pdfData] = app(PermitToWorkController::class)->pdfView($unit, 12, 2026);
        $this->assertSame(1, $pdfData['totalEviden']);
        $this->assertStringStartsWith('data:image/', (string) $pdfData['rows'][0]['eviden_url']);

        $this->actingAs($user)
            ->get(route('operasi.input.permit-to-work.pdf', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_eviden_is_preserved_when_resaved_without_new_file_and_cleaned_up_on_replace_or_remove(): void
    {
        Storage::fake('public');
        $this->seedAccessControl();

        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $period + [
            'rows' => [
                [
                    'no_urut' => 1,
                    'uraian' => 'Perbaikan panel kontrol',
                    'tanggal' => '2026-12-10',
                    'status' => 'open',
                    'eviden_file' => UploadedFile::fake()->image('awal.png', 200, 200),
                ],
            ],
        ])->assertRedirect();

        $firstPath = OperasiPermitToWork::query()->firstOrFail()->eviden;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        // Resaving with stored eviden path keeps the photo.
        $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $period + [
            'rows' => [
                [
                    'no_urut' => 1,
                    'uraian' => 'Perbaikan panel kontrol (update)',
                    'tanggal' => '2026-12-10',
                    'status' => 'close',
                    'eviden' => $firstPath,
                ],
            ],
        ])->assertRedirect();

        $this->assertSame($firstPath, OperasiPermitToWork::query()->firstOrFail()->eviden);
        Storage::disk('public')->assertExists($firstPath);

        // Resaving without eviden key preserves the existing photo for backward compatibility.
        $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $period + [
            'rows' => [
                [
                    'no_urut' => 1,
                    'uraian' => 'Perbaikan panel kontrol (compat)',
                    'tanggal' => '2026-12-10',
                    'status' => 'close',
                ],
            ],
        ])->assertRedirect();

        $this->assertSame($firstPath, OperasiPermitToWork::query()->firstOrFail()->eviden);
        Storage::disk('public')->assertExists($firstPath);

        // Replacing photo removes old file from disk.
        $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $period + [
            'rows' => [
                [
                    'no_urut' => 1,
                    'uraian' => 'Perbaikan panel kontrol (ganti foto)',
                    'tanggal' => '2026-12-10',
                    'status' => 'close',
                    'eviden' => $firstPath,
                    'eviden_file' => UploadedFile::fake()->image('baru.jpg', 200, 200),
                ],
            ],
        ])->assertRedirect();

        $secondPath = OperasiPermitToWork::query()->firstOrFail()->eviden;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // Clearing eviden (or clearing row) removes file from disk.
        $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $period + [
            'rows' => [
                [
                    'no_urut' => 1,
                    'uraian' => '',
                    'tanggal' => '',
                    'status' => 'open',
                    'eviden' => null,
                ],
            ],
        ])->assertRedirect();

        $this->assertSame(0, OperasiPermitToWork::query()->where('unit_id', $unit->id)->count());
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_non_image_eviden_upload_is_rejected(): void
    {
        Storage::fake('public');
        $this->seedAccessControl();

        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)
            ->post(route('operasi.input.permit-to-work.store'), [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'rows' => [
                    [
                        'no_urut' => 1,
                        'uraian' => 'Test upload PDF bukan gambar',
                        'tanggal' => '2026-12-10',
                        'status' => 'open',
                        'eviden_file' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
                    ],
                ],
            ])
            ->assertSessionHasErrors(['rows.0.eviden_file']);
    }
}
