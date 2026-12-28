<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\HarLembarMeta;
use App\Models\HarProgram5s5rEvidence;
use App\Models\K3PatrolEvidence;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\LogistikJadwalRow;
use App\Models\Machine;
use App\Models\OperasiProgram5s5rEvidence;
use App\Models\PatrolLocation;
use App\Models\PdmFormDocument;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PatrolAnd5s5rMediaTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_public_media_controller_serves_allowed_prefixes_and_blocks_traversal_and_other_prefixes(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('k3/patrol/1/sample.jpg', 'jpeg-binary');
        Storage::disk('public')->put('banners/secret.jpg', 'banner-binary');

        // Guest redirected to login
        $this->get(route('media.public', ['path' => 'k3/patrol/1/sample.jpg']))
            ->assertRedirect(route('login'));

        $user = $this->userWithRole(RoleName::SuperAdmin);

        // Allowed prefix returns 200
        $this->actingAs($user)
            ->get(route('media.public', ['path' => 'k3/patrol/1/sample.jpg']))
            ->assertOk();

        // Disallowed prefix returns 403
        $this->actingAs($user)
            ->get(route('media.public', ['path' => 'banners/secret.jpg']))
            ->assertForbidden();

        // Path traversal returns 403
        $this->actingAs($user)
            ->get('/media/public/k3/patrol/../banners/secret.jpg')
            ->assertForbidden();
    }

    public function test_har_patrol_check_pemeliharaan_uploads_serves_and_cleans_up_evidence(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $rows = [
            [
                'section' => 'lubricating',
                'fields' => ['peralatan' => 'Lube Oil Line Pipe'],
                'cells' => ['1' => 'N', '2' => 'T'],
            ],
        ];

        $this->actingAs($user)
            ->post(route('har.input.lembar.store', ['lembar' => 'patrol-check-pemeliharaan']), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'machine_id' => $machine->id,
                'rows_json' => json_encode($rows, JSON_THROW_ON_ERROR),
                'catatan' => 'Cek rembesan',
                'evidence_files' => [UploadedFile::fake()->image('har-patrol.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $meta = HarLembarMeta::query()->where('unit_id', $unit->id)->sole();
        $this->assertCount(1, $meta->evidence ?? []);
        $storedPath = $meta->evidence[0];
        Storage::disk('public')->assertExists($storedPath);

        $this->actingAs($user)
            ->get(route('har.input.lembar.index', [
                'lembar' => 'patrol-check-pemeliharaan',
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'machine_id' => $machine->id,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('supports_evidence', true)
                ->where('has_saved', true)
                ->where('evidence.0.url', fn (string $url): bool => str_starts_with($url, '/media/public/har-lembar/')),
            );

        // Adding a second photo while keeping the first preserves both files.
        $this->actingAs($user)
            ->post(route('har.input.lembar.store', ['lembar' => 'patrol-check-pemeliharaan']), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'machine_id' => $machine->id,
                'rows_json' => json_encode($rows, JSON_THROW_ON_ERROR),
                'catatan' => 'Cek rembesan',
                'keep_evidence' => [$storedPath],
                'evidence_files' => [UploadedFile::fake()->image('har-patrol-2.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $meta = $meta->fresh();
        $this->assertCount(2, $meta->evidence ?? []);
        $secondPath = $meta->evidence[1];
        Storage::disk('public')->assertExists($storedPath);
        Storage::disk('public')->assertExists($secondPath);

        // Removing all kept evidence deletes the disk files.
        $this->actingAs($user)
            ->post(route('har.input.lembar.store', ['lembar' => 'patrol-check-pemeliharaan']), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'machine_id' => $machine->id,
                'rows' => $rows,
                'keep_evidence' => [],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($storedPath);
        Storage::disk('public')->assertMissing($secondPath);
        $this->assertEmpty($meta->fresh()->evidence);
    }

    public function test_har_patrol_check_pemeliharaan_can_save_evidence_photos_even_when_all_cells_are_empty(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $emptyRows = [
            [
                'section' => 'lubricating',
                'fields' => ['peralatan' => 'Lube Oil Line Pipe'],
                'cells' => ['main' => []],
            ],
        ];

        $this->actingAs($user)
            ->post(route('har.input.lembar.store', ['lembar' => 'patrol-check-pemeliharaan']), [
                'unit_id' => $unit->id,
                'month' => 9,
                'year' => 2026,
                'machine_id' => $machine->id,
                'rows_json' => json_encode($emptyRows, JSON_THROW_ON_ERROR),
                'keep_evidence' => [],
                'evidence_files' => [UploadedFile::fake()->image('photo-only.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $meta = HarLembarMeta::query()->where('unit_id', $unit->id)->where('month', 9)->sole();
        $this->assertCount(1, $meta->evidence ?? []);
        Storage::disk('public')->assertExists($meta->evidence[0]);

        $this->actingAs($user)
            ->get(route('har.input.lembar.index', [
                'lembar' => 'patrol-check-pemeliharaan',
                'unit_id' => $unit->id,
                'month' => 9,
                'year' => 2026,
                'machine_id' => $machine->id,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->where('evidence.0.path', $meta->evidence[0]),
            );
    }

    public function test_logistik_patrol_check_and_inspeksi_5s5r_support_rows_json_and_evidence_uploads(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);

        $configs = [
            'patrol-check' => ['section' => null, 'code' => 'T'],
            'inspeksi-5s5r' => ['section' => 'ringkas', 'code' => 'D'],
        ];

        foreach ($configs as $sheet => $cfg) {
            $rows = [
                [
                    'section' => $cfg['section'],
                    'nama' => "Area {$sheet}",
                    'pic' => 'Koordinator Logistik',
                    'days' => ['1' => $cfg['code']],
                    'target' => 2,
                    'evidence' => [],
                ],
            ];

            $this->actingAs($user)
                ->post(route('logistik.input.sheet.store', ['jadwal' => $sheet]), [
                    'unit_id' => $unit->id,
                    'month' => 8,
                    'year' => 2026,
                    'rows_json' => json_encode($rows, JSON_THROW_ON_ERROR),
                    'evidence_files' => [0 => [UploadedFile::fake()->image("{$sheet}.jpg")]],
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $savedRow = LogistikJadwalRow::query()
                ->where('unit_id', $unit->id)
                ->where('jadwal', $sheet)
                ->sole();
            $this->assertCount(1, $savedRow->evidence ?? []);
            $path = $savedRow->evidence[0];
            Storage::disk('public')->assertExists($path);

            $this->actingAs($user)
                ->get(route('logistik.input.sheet.index', [
                    'jadwal' => $sheet,
                    'unit_id' => $unit->id,
                    'month' => 8,
                    'year' => 2026,
                ]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('sheet.evidence', 3)
                    ->where('rows.0.evidence_urls.0', fn (string $url): bool => str_starts_with($url, '/media/public/logistik/')),
                );

            // The last photo of a marked row cannot be taken off (user, 2026-12-28)…
            $rows[0]['evidence'] = [];
            $save = fn (array $rows) => $this->actingAs($user)->post(route('logistik.input.sheet.store', ['jadwal' => $sheet]), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => $rows,
            ]);
            $save($rows)->assertSessionHasErrors('evidence_files.0');
            Storage::disk('public')->assertExists($path);

            // …clearing the row cleans up its stored file.
            $rows[0]['days'] = [];
            $save($rows)->assertRedirect()->assertSessionHasNoErrors();
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_pdm_checklist_5s5r_and_patrol_check_pdm_support_eviden_foto_upload_and_cleanup(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        // 1. checklist-5s5r
        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'eviden_foto' => []],
                'rows' => ['ringkas' => [['item' => 'Area bersih', 'rencana' => '1', 'realisasi' => '1']]],
                'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('pdm-5s5r.jpg')]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $doc5s = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', 'checklist-5s5r')->sole();
        $path5s = $doc5s->header['eviden_foto'][0] ?? null;
        $this->assertIsString($path5s);
        Storage::disk('public')->assertExists($path5s);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('document.images.eviden_foto.0.url', fn (string $url): bool => str_starts_with($url, '/media/public/pdm/')),
            );

        // The photo is required (user, 2026-12-28): it is replaced, never only removed.
        $save5s = fn (array $uploads) => $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'eviden_foto' => []],
                'rows' => ['ringkas' => [['item' => 'Area bersih', 'rencana' => '1', 'realisasi' => '1']]],
                'uploads' => $uploads,
            ]);
        $save5s([])->assertSessionHasErrors('uploads.eviden_foto');
        Storage::disk('public')->assertExists($path5s);
        $save5s(['eviden_foto' => [UploadedFile::fake()->image('baru.jpg')]])->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path5s);

        // 2. patrol-check-pdm (per machine)
        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'patrol-check-pdm']), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'machine_id' => $machine->id,
                'header' => ['unit' => $unit->name, 'eviden_foto' => []],
                'rows' => ['checklist' => [['area' => 'Mesin Diesel', 'item' => 'Tidak bocor', 'standar' => 'Aman', 'ya' => '1']]],
                'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('pdm-patrol.jpg')]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $docPatrol = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', 'patrol-check-pdm')->sole();
        $pathPatrol = $docPatrol->header['eviden_foto'][0] ?? null;
        $this->assertIsString($pathPatrol);
        Storage::disk('public')->assertExists($pathPatrol);
    }

    public function test_k3_patrol_and_patrol_security_validate_inputs_recompute_totals_and_handle_photos(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['name' => 'ULPLTD Poasia', 'is_active' => true]);
        $location = PatrolLocation::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        // K3 Patrol rejects non-numeric scan strings
        $this->actingAs($user)
            ->post(route('k3.input.patrol.store'), [
                'unit_id' => $unit->id,
                'month' => 2,
                'year' => 2026,
                'rows' => [['location_id' => $location->id, 'days' => ['1' => 'abc']]],
            ])
            ->assertSessionHasErrors('rows.0.days.1');

        // K3 Patrol accepts rows_json + evidence_files and ignores out-of-range days (day 31 in Feb)
        $this->actingAs($user)
            ->post(route('k3.input.patrol.store'), [
                'unit_id' => $unit->id,
                'month' => 2,
                'year' => 2026,
                'rows_json' => json_encode([
                    ['location_id' => $location->id, 'days' => ['1' => 4, '31' => 9]],
                ], JSON_THROW_ON_ERROR),
                'evidence_files' => [UploadedFile::fake()->image('k3-patrol.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, SecurityPatrol::query()->where('patrol_location_id', $location->id)->count());
        $ev = K3PatrolEvidence::query()->where('unit_id', $unit->id)->sole();
        Storage::disk('public')->assertExists($ev->path);

        // Saving Input K3 Patrol also fills the Patrol Security sheet of that same month (PengusahaanProjectSync)
        $syncedRecord = K3PengusahaanPatrolSecurity::query()->with('items')->where('unit_id', $unit->id)->sole();
        $this->assertSame([2026, 2], [$syncedRecord->year, $syncedRecord->month]);
        $this->assertSame([$location->code => 4], $syncedRecord->items->pluck('total', 'lokasi_kode')->all());

        // K3 Pengusahaan Patrol Security recomputes totals & percentages server-side and saves evidence
        $tlK3 = $this->userWithRole(RoleName::TeamLeaderK3, $unit);
        $this->actingAs($tlK3)
            ->post(route('k3.pengusahaan.patrol-security.store'), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'judul' => 'PATROL CHECK SECURITY',
                'catatan' => 'Aman terkendali',
                'items_json' => json_encode([
                    ['lokasi_kode' => 'POA1', 'scans' => ['1' => 3, '2' => 1], 'total' => 999, 'persentase' => 99],
                    ['lokasi_kode' => 'POA2', 'scans' => ['1' => 4], 'total' => 999, 'persentase' => 1],
                ], JSON_THROW_ON_ERROR),
                'evidence_files' => [UploadedFile::fake()->image('security-patrol.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $secRecord = K3PengusahaanPatrolSecurity::query()
            ->with('items')
            ->where('unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 8)
            ->sole();
        $this->assertSame(4, $secRecord->items[0]->total);
        $this->assertSame(4, $secRecord->items[1]->total);
        $this->assertEquals(50.0, (float) $secRecord->items[0]->persentase);
        $this->assertCount(1, $secRecord->evidence ?? []);
        Storage::disk('public')->assertExists($secRecord->evidence[0]);
        $this->assertSame(2, K3PengusahaanPatrolSecurity::query()->where('unit_id', $unit->id)->count(), 'One sheet per month: February (synced) and August.');
    }

    public function test_k3_rekap_5s5r_marks_photo_only_operasi_and_har_slots_as_saved(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $k3User = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        OperasiProgram5s5rEvidence::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'day' => 1,
            'shift' => 'Pagi',
            'tanggal' => '2026-08-01',
            'minggu' => 1,
            'path' => 'operasi-5s5r/test.jpg',
            'sort_order' => 0,
            'input_by' => $k3User->id,
        ]);

        HarProgram5s5rEvidence::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'day' => 2,
            'shift' => 'Sore',
            'tanggal' => '2026-08-02',
            'minggu' => 1,
            'path' => 'har-5s5r/test.jpg',
            'sort_order' => 0,
            'input_by' => $k3User->id,
        ]);

        $this->actingAs($k3User)
            ->get(route('k3.input.rekap-5s5r.index', [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(function ($page): void {
                $programs = collect($page->toArray()['props']['programs'])->keyBy('key');
                $this->assertTrue($programs['operasi']['saved']);
                $this->assertTrue($programs['har']['saved']);
                $this->assertSame(1, $programs['operasi']['eviden']);
                $this->assertSame(1, $programs['har']['eviden']);
            });
    }
}
