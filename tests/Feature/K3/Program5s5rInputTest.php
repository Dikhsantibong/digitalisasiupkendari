<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Http\Controllers\K3\Program5s5rController;
use App\Http\Controllers\PublicMediaController;
use App\Models\K3Program5s5rEvidence;
use App\Models\K3Program5s5rItem;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\K3\K3EvidencePhotos;
use App\Support\K3Program5s5r;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class Program5s5rInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $serviceUnit;

    private Unit $unit;

    /** @var array{unit_id: int, month: int, year: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->serviceUnit = ServiceUnit::factory()->create();
        $this->unit = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['is_active' => true, 'name' => 'PLTD Poasia']);
        $this->period = ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function row(int $day, string $shift, string $program, array $values = []): array
    {
        return [...K3Program5s5r::blankRow($day, $shift, $program), ...$values];
    }

    public function test_k3_page_lists_every_day_with_five_programs_and_empty_results(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->get(route('k3.input.program-5s5r.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/program-5s5r/index')
                ->where('has_saved', false)
                ->where('can_write', true)
                ->has('days', 31)
                ->has('days.0.shifts', 1)
                ->where('options.shifts', ['Pagi'])
                ->has('days.0.shifts.0.rows', 5)
                ->where('days.0.shifts.0.shift', 'Pagi')
                ->where('days.0.shifts.0.rows.0.program', 'ringkas')
                ->where('days.0.shifts.0.rows.0.pic', 'Koordinator K3 & Keamanan')
                ->where('days.0.shifts.0.rows.4.detail', K3Program5s5r::PROGRAMS['rajin']['detail'])
                ->where('days.0.shifts.0.rows.0.kondisi_awal', null)
                ->where('days.0.shifts.0.rows.0.membersihkan', false)
                ->where('days.0.shifts.0.rows.0.progres', null),
            );
    }

    public function test_k3_can_save_rows_upload_evidence_render_pdf_and_clear_data(): void
    {
        Storage::fake('public');

        $k3 = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        $photo = UploadedFile::fake()->image('eviden-k3.jpg', 320, 240);

        $this->actingAs($k3)
            ->post(route('k3.input.program-5s5r.store'), $this->period + [
                'rows' => [
                    $this->row(5, 'Pagi', 'ringkas', [
                        'kondisi_awal' => 'Kurang Baik',
                        'membersihkan' => true,
                        'merapikan' => true,
                        'progres' => '76-100',
                        'kondisi_akhir' => 'Baik',
                        'keterangan' => 'Kotak APD dan rambu K3 dirapikan',
                    ]),
                    $this->row(5, 'Pagi', 'rapi'),
                ],
                'synced_slots' => ['5_Pagi'],
                'evidence' => ['5_Pagi' => [$photo]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, K3Program5s5rItem::query()->where('unit_id', $this->unit->id)->count());
        $savedEvidence = K3Program5s5rEvidence::query()->where('unit_id', $this->unit->id)->sole();
        $this->assertStringStartsWith('k3-5s5r/', $savedEvidence->path);
        Storage::disk('public')->assertExists($savedEvidence->path);

        // Uploaded evidence is served through PublicMediaController and included in Lampiran K3.
        $this->actingAs($k3)
            ->get(PublicMediaController::url($savedEvidence->path))
            ->assertOk();

        $lampiranPhotos = app(K3EvidencePhotos::class)->forPeriod($this->unit->id, 8, 2026);
        $this->assertCount(1, $lampiranPhotos);
        $this->assertSame('Eviden Program 5S 5R K3', $lampiranPhotos[0]['category']);
        $this->assertSame('/k3/input/program-5s5r', $lampiranPhotos[0]['source_url']);

        // Jadwal Kegiatan Rutin auto-realisasi catches K3 5S 5R.
        $daysByRow = app(JadwalRealisasiSync::class)->k3DaysForRows($this->unit->id, 2026, 8, [
            ['uraian' => 'Pelaksanaan Program 5S 5R'],
        ]);
        $this->assertSame([5], $daysByRow[0]);

        // PDF renders cleanly and includes saved notes.
        [$view, $data] = app(Program5s5rController::class)->pdfView($this->unit, 8, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('JADWAL PROGRAM 5S 5R K3 &amp; KEAMANAN', $html);
        $this->assertStringContainsString('Kotak APD dan rambu K3 dirapikan', $html);
        $this->actingAs($k3)
            ->get(route('k3.input.program-5s5r.pdf', $this->period))
            ->assertOk();

        // Clearing the row & evidence removes both DB row and file from storage.
        $this->actingAs($k3)
            ->post(route('k3.input.program-5s5r.store'), $this->period + [
                'rows' => [$this->row(5, 'Pagi', 'ringkas')],
                'synced_slots' => ['5_Pagi'],
                'keep_evidence' => ['5_Pagi' => []],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, K3Program5s5rItem::query()->where('unit_id', $this->unit->id)->count());
        $this->assertSame(0, K3Program5s5rEvidence::query()->where('unit_id', $this->unit->id)->count());
        Storage::disk('public')->assertMissing($savedEvidence->path);
    }

    public function test_k3_5s5r_authorization_respects_role_and_unit_scope(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $this->unit))
            ->get(route('k3.input.program-5s5r.index', $this->period))
            ->assertForbidden();

        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $otherK3 = $this->userWithRole(RoleName::KoordinatorK3, $otherUnit);
        $this->actingAs($otherK3)
            ->get(route('k3.input.program-5s5r.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters.unit_id', $otherUnit->id));

        $this->actingAs($otherK3)
            ->post(route('k3.input.program-5s5r.store'), $this->period + [
                'rows' => [$this->row(1, 'Pagi', 'ringkas', ['progres' => '76-100'])],
            ])
            ->assertForbidden();

        $managerUl = $this->userWithRole(RoleName::ManagerUl, $this->serviceUnit);
        $this->actingAs($managerUl)
            ->get(route('k3.input.program-5s5r.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_write', false));

        $this->actingAs($managerUl)
            ->post(route('k3.input.program-5s5r.store'), $this->period + [
                'rows' => [$this->row(1, 'Pagi', 'ringkas', ['progres' => '76-100'])],
            ])
            ->assertForbidden();
    }
}
