<?php

namespace Tests\Feature\Pdm;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Http\Controllers\Pdm\FormInputController;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\PdmFormDocument;
use App\Models\PdmFormItem;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Support\PdmForms\Checklist5s5rForm;
use App\Support\PdmForms\ChecklistPatrolCheckPdmForm;
use App\Support\PdmForms\PatrolCheckPdmForm;
use App\Support\PdmForms\PdmForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PdmFormInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    public function test_every_form_page_opens_without_signatures(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Machine::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        foreach (PdmForms::all() as $form) {
            $this->actingAs($user)
                ->get(route('pdm.input.forms.index', ['form' => $form->key(), 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    // Each form has its own page folder (ensure_pages_exist checks the file).
                    ->component("pdm/input/{$form->key()}/index")
                    ->where('form.key', $form->key())
                    ->missing('form.signatures')
                    ->where('kop_lines', $form->kopLines($unit->name))
                    // Pelumas & Vibrasi are read-only recaps of the Formulir PdM (user, 2026-12-11).
                    ->where($form->recapOf() === null ? 'can_write' : 'can_write_formulir', true),
                );
        }
    }

    public function test_an_unknown_form_is_not_found(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.forms.index', ['form' => 'tidak-ada', 'unit_id' => $unit->id]))
            ->assertNotFound();
    }

    public function test_the_5s5r_checklist_saves_rows_and_computes_the_akumulatif(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $save = fn (array $uploads = []) => $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'tanggal' => '2026-08-14', 'waktu' => '08:00', 'pic_pdm' => 'Laode', 'mengetahui_nama' => 'Diabaikan'],
                'rows' => [
                    'ringkas' => [
                        ['item' => 'Alat rusak dipisahkan', 'standar' => '1', 'temuan' => 'Ada alat rusak', 'tindak_lanjut' => 'Dipisahkan'],
                        ['item' => 'Material bekas dibuang', 'standar' => '0'],
                        ['item' => '', 'standar' => null],
                    ],
                ],
                'uploads' => $uploads,
            ]);

        // The Eviden (Foto) is required (user, 2026-12-28); a form saved without one before the rule stays savable.
        $save()->assertSessionHasErrors(['uploads.eviden_foto' => 'Foto eviden wajib diunggah.']);
        $this->assertSame(0, PdmFormDocument::query()->count());
        $save(['eviden_foto' => [UploadedFile::fake()->image('5s5r.jpg')]])->assertRedirect()->assertSessionHasNoErrors();
        $saved = PdmFormDocument::query()->sole();
        $saved->update(['header' => array_diff_key($saved->header, ['eviden_foto' => true])]);
        $save()->assertRedirect()->assertSessionHasNoErrors();

        $document = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', 'checklist-5s5r')->firstOrFail();
        $this->assertArrayNotHasKey('mengetahui_nama', $document->header);
        $this->assertSame('2026-08-14', $document->header['tanggal']);
        $this->assertSame('Laode', $document->header['pic_pdm']);
        $this->assertSame(2, PdmFormItem::query()->where('pdm_form_document_id', $document->id)->count());

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.saved', true)
                ->where('document.rows.ringkas.0.standar', '1')
                ->where('document.summary.columns', ['Akumulatif', 'Item', 'Sesuai Standar', 'A. Kinerja'])
                ->where('document.summary.rows.0.1', '2')
                ->where('document.summary.rows.0.2', '1')
                ->where('document.summary.rows.0.3', '50%'),
            );
    }

    /**
     * User (2026-12-11): the Checklist 5S5R PdM follows the PdM format — identitas
     * (tanggal pelaksanaan, waktu, PIC PDM) and a Standar tick per item — and its
     * tanggal is the realisasi day of the Jadwal 5S5R PdM.
     */
    public function test_the_5s5r_checklist_uses_the_pdm_format_and_fills_the_jadwal_realisasi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Wua-Wua']);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        Employee::factory()->forUnit($unit)->create(['name' => 'Laode Muh. Jamain', 'position' => 'PIC PDM', 'division' => 'pdm', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kop_lines.1', 'LAPORAN PROJECT SENTRAL PLTD WUA-WUA')
                ->where('kop_lines.2', 'LAPORAN INSPEKSI CHECKLIST 5S5R PREDICTIVE MAINTENANCE (PDM)')
                ->where('form.fields.1.key', 'tanggal')
                ->where('form.fields.3.key', 'pic_pdm')
                ->where('form.sections.0.columns.1.key', 'standar')
                ->where('form.sections.0.columns.1.type', 'check')
                ->where('form.sections.1.rows.0.item', 'Thermal Camera pada tempatnya')
                ->where('document.header.pic_pdm', 'Laode Muh. Jamain'));

        $this->actingAs($user)->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
            'unit_id' => $unit->id, 'month' => 11, 'year' => 2026,
            'header' => ['nama_pembangkit' => $unit->name, 'tanggal' => '2026-11-11', 'waktu' => '08:00', 'pic_pdm' => 'Laode Muh. Jamain'],
            'rows' => ['ringkas' => [['item' => 'Alat rusak dipisahkan', 'standar' => '1']]],
            'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('5s5r.jpg')]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => 11, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->where('rows.0.realisasi_input', [11])->where('rows.0.realisasi', [11]));
    }

    public function test_a_5s5r_checklist_saved_with_rencana_realisasi_reads_as_standar(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $document = PdmFormDocument::query()->create(['unit_id' => $unit->id, 'form' => 'checklist-5s5r', 'year' => 2026, 'month' => 9, 'subject' => '', 'header' => ['bulan' => 'September 2026'], 'input_by' => $user->id]);
        foreach ([['Alat rusak dipisahkan', '1'], ['Material bekas dibuang', null]] as $i => [$item, $realisasi]) {
            PdmFormItem::query()->create(['pdm_form_document_id' => $document->id, 'unit_id' => $unit->id, 'section' => 'ringkas', 'data' => ['item' => $item, 'rencana' => '1', 'realisasi' => $realisasi], 'sort_order' => $i]);
        }

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 9, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.rows.ringkas.0.standar', '1')
                ->where('document.rows.ringkas.1.standar', null)
                ->where('document.summary.rows.0.3', '50%'));
    }

    public function test_the_5s5r_checklist_stores_and_renders_per_row_eviden_photos_and_strips_blob_urls(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('form.sections.0.columns.4.key', 'eviden')
                ->where('form.sections.0.columns.4.type', 'image'));

        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
                'unit_id' => $unit->id, 'month' => 12, 'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'tanggal' => '2026-12-22', 'waktu' => '10:29', 'pic_pdm' => 'Abdul'],
                'rows' => [
                    'ringkas' => [
                        ['item' => 'Area bebas barang tidak diperlukan', 'standar' => '1'],
                        ['item' => 'Alat rusak dipisahkan', 'standar' => '1', 'eviden' => 'blob:https://kit-sipp.id/dea8482f-1fa9-4ac8-9f19'],
                    ],
                ],
                'row_uploads' => [
                    'ringkas' => [
                        0 => ['eviden' => UploadedFile::fake()->image('ringkas-eviden.jpg', 200, 150)],
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $document = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', 'checklist-5s5r')->firstOrFail();
        $items = PdmFormItem::query()->where('pdm_form_document_id', $document->id)->orderBy('sort_order')->get();
        $storedPath = $items[0]->data['eviden'] ?? null;

        $this->assertIsString($storedPath);
        $this->assertStringStartsWith("pdm/checklist-5s5r/{$unit->id}/", $storedPath);
        Storage::disk('public')->assertExists($storedPath);
        $this->assertNull($items[1]->data['eviden']);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.row_images.ringkas.0.eviden.path', $storedPath)
                ->where('document.row_images.ringkas.0.eviden.url', fn (string $url): bool => str_contains($url, '/media/public/pdm/checklist-5s5r/'))
                ->where('document.rows.ringkas.1.eviden', null));

        [$view, $data] = app(FormInputController::class)->pdfView(new Checklist5s5rForm, $unit, 12, 2026, null);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('class="cell-photo"', $html);
        $this->assertStringContainsString('data:image/', $html);
        $this->assertStringNotContainsString('blob:', $html);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'checklist-5s5r', 'unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Removing the only photo without a replacement is rejected by RequiredEvidence and preserves the stored file.
        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
                'unit_id' => $unit->id, 'month' => 12, 'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'tanggal' => '2026-12-22', 'waktu' => '10:29', 'pic_pdm' => 'Abdul'],
                'rows' => [
                    'ringkas' => [
                        ['item' => 'Area bebas barang tidak diperlukan', 'standar' => '1', 'eviden' => null],
                    ],
                ],
            ])
            ->assertSessionHasErrors(['uploads.eviden_foto' => 'Foto eviden wajib diunggah.']);
        Storage::disk('public')->assertExists($storedPath);

        // Replacing the row photo with a new upload succeeds and deletes the old file from disk.
        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-5s5r']), [
                'unit_id' => $unit->id, 'month' => 12, 'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'tanggal' => '2026-12-22', 'waktu' => '10:29', 'pic_pdm' => 'Abdul'],
                'rows' => [
                    'ringkas' => [
                        ['item' => 'Area bebas barang tidak diperlukan', 'standar' => '1', 'eviden' => null],
                    ],
                ],
                'row_uploads' => [
                    'ringkas' => [
                        0 => ['eviden' => UploadedFile::fake()->image('ringkas-baru.jpg', 200, 150)],
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($storedPath);
    }

    /**
     * The Laporan Vibrasi / Pelumas is a recap of the Formulir PdM (user,
     * 2026-12-11): nothing is typed in there any more.
     */
    public function test_vibrasi_and_pelumas_cannot_be_typed_in_any_more(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        foreach (['vibrasi', 'pelumas'] as $form) {
            $this->actingAs($user)
                ->post(route('pdm.input.forms.store', ['form' => $form]), [
                    'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'machine_id' => $machine->id,
                    'header' => ['rpm' => '1000'],
                    'rows' => ['titik' => [['titik' => 'X9', 'v_max' => '2.1']]],
                ])
                ->assertNotFound();
        }

        $this->assertSame(0, PdmFormDocument::query()->whereIn('form', ['vibrasi', 'pelumas'])->count());
    }

    public function test_the_pdf_follows_the_form_orientation(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Machine::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        foreach (['kontrol-material' => 'L', 'vibrasi' => 'P'] as $form => $orientation) {
            $response = $this->actingAs($user)
                ->get(route('pdm.input.forms.pdf', ['form' => $form, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]));

            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $reader = new Fpdi;
            $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
            $this->assertSame($orientation, $reader->getTemplateSize($reader->importPage(1))['orientation'], $form);
        }
    }

    public function test_patrol_check_pdm_starts_from_the_default_checklist_and_identitas(): void
    {
        $unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
        // Tim Patrol & Pelaksana start from the names of the Office K3 / Office PDM (Data Pegawai), not the jabatan.
        Employee::factory()->forUnit($unit)->create(['name' => 'Sudoyo Age', 'position' => EmployeePosition::OfficeK3->value, 'is_active' => true, 'singleton_key' => EmployeePosition::OfficeK3->singletonKey($unit->id, $unit->service_unit_id)]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.forms.index', ['form' => 'patrol-check-pdm', 'unit_id' => $unit->id, 'month' => 7, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/patrol-check-pdm/index')
                ->where('kop_lines.3', 'PATROL CHECK PREDICTIVE MAINTENANCE (PdM)')
                ->where('document.saved', false)
                ->where('document.header.unit', 'PLTD Poasia')
                ->where('document.header.tanggal', '2026-07-01')
                ->where('document.header.tim_patrol', 'Sudoyo Age')
                // No Office PDM in Data Pegawai: left empty, never the jabatan.
                ->where('document.header.pelaksana', '')
                ->has('document.rows.checklist', count(PatrolCheckPdmForm::ITEMS))
                ->where('document.rows.checklist.0.area', 'Mesin Diesel')
                ->where('document.rows.checklist.27.item', 'Temuan dibuatkan WO')
                ->where('document.summary.rows.0.4', (string) count(PatrolCheckPdmForm::ITEMS)),
            );
    }

    public function test_patrol_check_pdm_keeps_one_tick_per_row_and_summarises_the_result(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'patrol-check-pdm']), [
                'unit_id' => $unit->id, 'month' => 7, 'year' => 2026,
                'header' => ['unit' => $unit->name, 'tanggal' => '2026-07-10', 'waktu' => '10.00 WITA'],
                'rows' => [
                    'checklist' => [
                        ['area' => 'Mesin Diesel', 'item' => 'Tidak ada abnormal noise', 'ya' => '1'],
                        ['area' => 'Generator', 'item' => 'Getaran bearing normal', 'tidak' => '1', 'temuan' => 'Getaran tinggi DE'],
                        ['area' => 'K3', 'item' => 'APD digunakan', 'ya' => '1', 'tidak' => '1', 'na' => '1'],
                        ['area' => 'Dokumentasi', 'item' => 'Lengkap', 'na' => '1'],
                    ],
                ],
                'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('patrol.jpg')]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $document = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', 'patrol-check-pdm')->firstOrFail();
        $items = PdmFormItem::query()->where('pdm_form_document_id', $document->id)->orderBy('sort_order')->get();
        $this->assertCount(4, $items);
        // Several ticks in one row keep only the first one (Ya).
        $this->assertSame('1', $items[2]->data['ya']);
        $this->assertNull($items[2]->data['tidak']);
        $this->assertNull($items[2]->data['na']);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'patrol-check-pdm', 'unit_id' => $unit->id, 'month' => 7, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.saved', true)
                ->where('document.rows.checklist.1.temuan', 'Getaran tinggi DE')
                // Total, Ya, Tidak, N/A, Belum diisi, % sesuai (Ya / (Ya + Tidak)).
                ->where('document.summary.rows.0', ['4', '2', '1', '1', '0', '67%']),
            );

        $pdf = $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'patrol-check-pdm', 'unit_id' => $unit->id, 'month' => 7, 'year' => 2026]));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $reader->setSourceFile(StreamReader::createByString((string) $pdf->getContent()));
        $this->assertSame('P', $reader->getTemplateSize($reader->importPage(1))['orientation']);
    }

    public function test_patrol_check_pdm_rejects_an_invalid_tick_value(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->post(route('pdm.input.forms.store', ['form' => 'patrol-check-pdm']), [
                'unit_id' => $unit->id, 'month' => 7, 'year' => 2026,
                'rows' => ['checklist' => [['area' => 'Mesin', 'ya' => 'ya']]],
            ])
            ->assertSessionHasErrors('rows.checklist.0.ya');
    }

    public function test_patrol_check_pdm_pdf_prints_the_identitas_and_ticks(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $this->actingAs($user)->post(route('pdm.input.forms.store', ['form' => 'patrol-check-pdm']), [
            'unit_id' => $unit->id, 'month' => 7, 'year' => 2026,
            'header' => ['tanggal' => '2026-07-10', 'pelaksana' => 'Andi PdM'],
            'rows' => ['checklist' => [['area' => 'Battery', 'item' => 'Tegangan normal', 'ya' => '1']]],
            'uploads' => ['eviden_foto' => [UploadedFile::fake()->image('patrol.jpg')]],
        ])->assertSessionHasNoErrors();

        [$view, $data] = app(FormInputController::class)->pdfView(new PatrolCheckPdmForm, $unit, 7, 2026, null);
        $html = view($view, $data)->render();

        $this->assertStringContainsString('Jumat, 10 Juli 2026', $html);
        $this->assertStringContainsString('Andi PdM', $html);
        $this->assertStringContainsString('✓', $html);
        $this->assertStringContainsString('☐', $html);
        $this->assertStringContainsString('Rekap Hasil Patrol', $html);
    }

    public function test_checklist_patrol_check_starts_from_the_areas_numbered_across_sections(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPdm, $unit))
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-patrol-check', 'unit_id' => $unit->id, 'month' => 7, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('form.continuous_numbering', true)
                ->where('kop_lines.2', 'DOKUMEN/LAPORAN CHECKLIST PATROL CHECK PdM')
                ->where('document.header.nama_pembangkit', $unit->name)
                ->has('document.rows.turbin', 4)
                ->where('document.rows.turbin.0.item', 'Bearing Turbo Charger')
                ->where('document.rows.turbin.2.item', 'Shaft Turbo Charger: bunyi abnormal')
                ->where('form.sections.0.title', 'A. TURBO CHARGER')
                ->has('document.rows.monitoring', 4)
                ->where('document.rows.pelumasan.0.item', 'Tangki: level oli')
                ->where('document.summary.rows.0', ['17', '0', '0', '0', '17', '0%']),
            );
    }

    public function test_checklist_patrol_check_saves_statuses_and_summarises_the_patrol(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'checklist-patrol-check']), [
                'unit_id' => $unit->id, 'month' => 7, 'year' => 2026,
                'header' => ['nama_pembangkit' => $unit->name, 'tanggal_patroli' => '2026-07-10', 'supervisor' => 'Project Leader'],
                'rows' => [
                    'turbin' => [
                        ['item' => 'Bearing Turbo Charger', 'status' => 'OK'],
                        ['item' => 'Suhu bearing normal', 'status' => 'NOK', 'keterangan' => 'Suhu 92°C', 'tindakan' => 'Cek pelumasan bearing'],
                    ],
                    'generator' => [
                        ['item' => 'Bearing Generator: temperatur', 'status' => 'N/A'],
                        ['item' => 'Kebersihan Ventilasi Generator'],
                    ],
                ],
                'uploads' => ['eviden' => [UploadedFile::fake()->image('patrol.jpg')]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'checklist-patrol-check', 'unit_id' => $unit->id, 'month' => 7, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.saved', true)
                ->where('document.rows.turbin.1.tindakan', 'Cek pelumasan bearing')
                // Total, OK, NOK, N/A, belum diisi, realisasi.
                ->where('document.summary.rows.0', ['4', '1', '1', '1', '1', '75%']),
            );

        [$view, $data] = app(FormInputController::class)->pdfView(new ChecklistPatrolCheckPdmForm, $unit, 7, 2026, null);
        $html = view($view, $data)->render();

        $this->assertStringContainsString('RINGKASAN HASIL PATROLI', $html);
        $this->assertStringContainsString('Suhu 92°C', $html);
        // Generator rows continue the numbering after the 2 turbin rows.
        $this->assertMatchesRegularExpression('/<td class="c">3<\/td>\s*<td class="">Bearing Generator: temperatur<\/td>/', $html);

        $pdf = $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'checklist-patrol-check', 'unit_id' => $unit->id, 'month' => 7, 'year' => 2026]));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_deleting_rows_on_air_pendingin_and_other_dynamic_forms_persists(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        // Unsaved Air Pendingin starts with 5 blank rows; saving 1 filled row keeps exact 1 row (no blank padding).
        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('document.rows.pengukuran', 5));

        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'air-pendingin']), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'header' => [],
                'rows' => [
                    'pengukuran' => [
                        ['tanggal' => '2026-08-05', 'process' => 'Air Baku', 'ph' => '7.2'],
                    ],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.saved', true)
                ->has('document.rows.pengukuran', 1)
                ->where('document.rows.pengukuran.0.ph', '7.2'));

        // Deleting every remaining row and saving keeps 0 rows and still renders PDF cleanly.
        $this->actingAs($user)
            ->post(route('pdm.input.forms.store', ['form' => 'air-pendingin']), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'header' => [],
                'rows' => ['pengukuran' => []],
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('document.saved', true)
                ->has('document.rows.pengukuran', 0));

        $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Pelumas is now a recap of the Formulir PdM (user, 2026-12-11): no rows of its own.
        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'pelumas', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'machine_id' => $machine->id]))
            ->assertInertia(fn ($page) => $page->missing('document')->has('recap.groups', 0));
    }

    public function test_a_role_without_pdm_input_cannot_save(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('pdm.input.forms.store', ['form' => 'kontrol-material']), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026])
            ->assertForbidden();
    }

    public function test_pemeliharaan_roles_can_access_pdm_measurement_forms_and_recaps_only(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Machine::factory()->forUnit($unit)->create();
        $roles = [
            RoleName::KoordinatorPemeliharaan,
            RoleName::TeamLeaderPemeliharaan,
            RoleName::TeamLeaderOphar,
            RoleName::StafPemeliharaan,
            RoleName::Harmes,
            RoleName::Harlist,
        ];

        foreach ($roles as $role) {
            $user = $this->userWithRole($role, $unit);

            $this->actingAs($user)
                ->get(route('pdm.input.forms.index', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('pdm/input/air-pendingin/index')
                    ->where('can_write', true));

            $this->actingAs($user)
                ->post(route('pdm.input.forms.store', ['form' => 'air-pendingin']), [
                    'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                    'header' => [],
                    'rows' => [
                        'pengukuran' => [
                            ['tanggal' => '2026-08-05', 'process' => 'Air Baku', 'ph' => '7.1'],
                        ],
                    ],
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->actingAs($user)
                ->get(route('pdm.input.forms.pdf', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');

            foreach (['pelumas', 'vibrasi'] as $recap) {
                $this->actingAs($user)
                    ->get(route('pdm.input.forms.index', ['form' => $recap, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                    ->assertOk()
                    ->assertInertia(fn ($page) => $page
                        ->component("pdm/input/{$recap}/index")
                        ->where('can_write_formulir', true));

                $this->actingAs($user)
                    ->get(route('pdm.input.forms.pdf', ['form' => $recap, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                    ->assertOk()
                    ->assertHeader('content-type', 'application/pdf');
            }

            // Non-measurement PdM forms & hub stay restricted.
            $this->actingAs($user)->get(route('pdm.input.index'))->assertForbidden();
            foreach (['checklist-5s5r', 'kontrol-material', 'patrol-check-pdm', 'checklist-patrol-check'] as $restricted) {
                $this->actingAs($user)
                    ->get(route('pdm.input.forms.index', ['form' => $restricted, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                    ->assertForbidden();
            }
        }
    }

    public function test_read_only_pemeliharaan_roles_can_view_pdm_measurements_without_saving(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['is_active' => true, 'service_unit_id' => $serviceUnit->id]);
        Machine::factory()->forUnit($unit)->create();

        foreach ([RoleName::AsmanPemeliharaan, RoleName::ManagerUl] as $role) {
            $scope = $role === RoleName::ManagerUl ? $serviceUnit : $unit;
            $user = $this->userWithRole($role, $scope);

            $this->actingAs($user)
                ->get(route('pdm.input.forms.index', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('can_write', false));

            $this->actingAs($user)
                ->post(route('pdm.input.forms.store', ['form' => 'air-pendingin']), [
                    'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                    'header' => [],
                    'rows' => ['pengukuran' => []],
                ])
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('pdm.input.forms.pdf', ['form' => 'air-pendingin', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');

            foreach (['pelumas', 'vibrasi'] as $recap) {
                $this->actingAs($user)
                    ->get(route('pdm.input.forms.index', ['form' => $recap, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                    ->assertOk()
                    ->assertInertia(fn ($page) => $page->where('can_write_formulir', false));

                $this->actingAs($user)
                    ->get(route('pdm.input.forms.pdf', ['form' => $recap, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                    ->assertOk()
                    ->assertHeader('content-type', 'application/pdf');
            }
        }
    }

    public function test_other_roles_cannot_open_pdm_measurement_forms(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Machine::factory()->forUnit($unit)->create();

        foreach ([RoleName::Operator, RoleName::KoordinatorK3] as $role) {
            $user = $this->userWithRole($role, $unit);

            foreach (['air-pendingin', 'pelumas', 'vibrasi'] as $form) {
                $this->actingAs($user)
                    ->get(route('pdm.input.forms.index', ['form' => $form, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                    ->assertForbidden();
            }
        }
    }
}
