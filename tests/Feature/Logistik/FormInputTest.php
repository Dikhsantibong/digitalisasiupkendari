<?php

namespace Tests\Feature\Logistik;

use App\Enums\RoleName;
use App\Http\Controllers\Logistik\FormController;
use App\Http\Controllers\PublicMediaController;
use App\Models\LogistikFormRow;
use App\Models\OperasiPermitToWork;
use App\Models\Unit;
use App\Services\Logistik\LogistikDocumentBuilder;
use App\Services\Logistik\LogistikFormRows;
use App\Support\LogistikForms\InventarisLainnyaForm;
use App\Support\LogistikForms\KondisiStokForm;
use App\Support\LogistikForms\LogistikForms;
use App\Support\LogistikForms\PendukungForm;
use App\Support\LogistikForms\PermitToWorkForm;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FormInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    /**
     * @return array{eviden: UploadedFile}
     */
    private function photo(string $name = 'ptw.jpg'): array
    {
        return ['eviden' => UploadedFile::fake()->image($name, 320, 240)];
    }

    /**
     * Permit To Work is no longer saved by Logistik (user, 2027-01-02), but it is
     * the form with a photo, a date and an exclusive tick: its rows still test
     * {@see LogistikFormRows::save()}, and are read as the rows saved before.
     */
    private function permitRowsUrl(): string
    {
        Route::middleware('web')->post('/uji/permit-to-work', function (Request $request, LogistikFormRows $rows) {
            $rows->save($request, new PermitToWorkForm, Unit::query()->findOrFail($request->integer('unit_id')), $request->integer('month'), $request->integer('year'));

            return back();
        });

        return '/uji/permit-to-work';
    }

    public function test_every_form_opens_with_its_default_rows_and_prints_a_pdf(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        foreach (LogistikForms::all() as $form) {
            $this->actingAs($user)
                ->get(route('logistik.input.form.index', ['form' => $form->key(), ...$period]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    // Each form has its own page folder (ensure_pages_exist checks the file).
                    ->component("logistik/input/{$form->key()}/index")
                    ->where('form.key', $form->key())
                    ->where('has_saved', false)
                    ->where('rows', fn ($rows): bool => count($rows) === collect($form->sections())->sum(fn (array $s): int => count($s['rows']) + $s['blank_rows'])),
                );

            $response = $this->actingAs($user)->get(route('logistik.input.form.pdf', ['form' => $form->key(), ...$period]));
            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $reader = new Fpdi;
            $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
            $this->assertSame($form->orientation() === 'portrait' ? 'P' : 'L', $reader->getTemplateSize($reader->importPage(1))['orientation'], $form->key());
        }
    }

    public function test_the_pendukung_form_starts_from_the_document_list(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->get(route('logistik.input.form.index', ['form' => 'pendukung', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->has('rows', count(PendukungForm::URAIAN))
                ->where('rows.0.data.uraian', '1.LAPORAN LOGISTIK & GUDANG')
                ->where('rows.11.data.keterangan', 'ROP'),
            );
    }

    public function test_kondisi_stok_computes_stok_akhir_and_rop(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post(route('logistik.input.form.store', ['form' => 'kondisi-stok']), $period + ['rows' => [
                ['section' => 'material', 'data' => ['nama' => 'Baterai AA', 'satuan' => 'Bh', 'stok_awal' => 10, 'material_masuk' => 5, 'material_keluar' => 3, 'pemakaian_rata' => 1.5, 'safety_stock' => 2, 'ilt' => 3, 'stok_akhir' => 999]],
                ['section' => 'peralatan', 'data' => ['safety_stock' => KondisiStokForm::SAFETY_STOCK, 'ilt' => KondisiStokForm::ILT]],
            ]])
            ->assertRedirect();

        $saved = LogistikFormRow::query()->where('unit_id', $unit->id)->get();
        $this->assertCount(1, $saved);
        $this->assertArrayNotHasKey('stok_akhir', $saved[0]->data);

        $this->actingAs($user)
            ->get(route('logistik.input.form.index', ['form' => 'kondisi-stok', ...$period]))
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->where('rows', fn ($rows): bool => collect($rows)->contains(fn ($row): bool => ($row['data']['nama'] ?? null) === 'Baterai AA'
                    && $row['data']['stok_akhir'] === 12 && $row['data']['rop'] === 6.5)),
            );
    }

    public function test_peralatan_counts_realisasi_and_the_recap(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post(route('logistik.input.form.store', ['form' => 'peralatan']), $period + ['rows' => [
                ['section' => 'peralatan', 'data' => ['uraian' => 'Kunci Pas', 'p1_baik' => 1, 'p2_rusak' => 1, 'p3_hilang' => 1]],
            ]])
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('logistik.input.form.index', ['form' => 'peralatan', ...$period]))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.data.realisasi', 3)
                ->where('rows.0.data.kinerja', '75%')
                ->has('rows', 10 + 11 + 8)
                ->where('summary.rows.0', [1, 'REKAPITULASI PERALATAN', 'BAIK', 1]),
            );
    }

    public function test_unsafe_form_is_removed_from_logistik(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->get(route('logistik.input.form.index', ['form' => 'unsafe', ...$period]))
            ->assertNotFound();

        $this->actingAs($user)
            ->post(route('logistik.input.form.store', ['form' => 'unsafe']), $period + ['rows' => []])
            ->assertNotFound();
    }

    public function test_every_form_table_fits_the_printed_page(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        foreach (LogistikForms::all() as $form) {
            [$view, $data] = app(FormController::class)->pdfView($form, $unit, 8, 2026);
            $dompdf = Pdf::loadHTML(view($view, $data)->render())->setPaper('a4', $form->orientation())->getDomPDF();
            $rightEdge = 0.0;
            $dompdf->setCallbacks([[
                'event' => 'end_frame',
                'f' => function ($frame) use (&$rightEdge): void {
                    if (in_array($frame->get_node()->nodeName, ['td', 'th'], true)) {
                        $box = $frame->get_border_box();
                        $rightEdge = max($rightEdge, $box['x'] + $box['w']);
                    }
                },
            ]]);
            $dompdf->render();

            // Page width minus the 10 mm right margin, in pt.
            $limit = ($form->orientation() === 'landscape' ? 841.89 : 595.28) - 10 / 25.4 * 72;
            $this->assertLessThanOrEqual($limit + 0.5, $rightEdge, "{$form->key()} table overflows the page");
        }
    }

    public function test_inventaris_lainnya_ticks_one_result_per_day_and_counts_the_realisasi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 7, 'year' => 2026];

        $this->actingAs($user)
            ->get(route('logistik.input.form.index', ['form' => 'inventaris-lainnya', ...$period]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('logistik/input/inventaris-lainnya/index')
                ->has('rows', count(InventarisLainnyaForm::URAIAN) + InventarisLainnyaForm::BLANK_ROWS)
                ->where('rows.0.data.uraian', 'MEJA KERJA')
                ->where('rows.0.data.target', InventarisLainnyaForm::TARGET),
            );

        $allDaysNormal = collect(range(1, 31))->mapWithKeys(fn (int $day): array => ["d{$day}_n" => 1])->all();
        $this->actingAs($user)
            ->post(route('logistik.input.form.store', ['form' => 'inventaris-lainnya']), $period + ['rows' => [
                ['section' => 'inventaris', 'data' => ['uraian' => 'MEJA KERJA', 'target' => 30, ...$allDaysNormal]],
                ['section' => 'inventaris', 'data' => ['uraian' => 'KURSI KERJA', 'target' => 4, 'd1_n' => 1, 'd1_t' => 1, 'd2_t' => 1]],
                ['section' => 'inventaris', 'data' => ['uraian' => '', 'target' => 4]],
            ]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $saved = LogistikFormRow::query()->where('form', 'inventaris-lainnya')->orderBy('id')->get();
        $this->assertCount(2, $saved);
        // Both N and T ticked on day 1: only N (first) is kept.
        $this->assertSame(1, $saved[1]->data['d1_n']);
        $this->assertNull($saved[1]->data['d1_t']);

        $this->actingAs($user)
            ->get(route('logistik.input.form.index', ['form' => 'inventaris-lainnya', ...$period]))
            ->assertInertia(fn ($page) => $page
                // 31 of 30 like the sheet: 103%.
                ->where('rows.0.data.realisasi', 31)
                ->where('rows.0.data.kinerja', '103%')
                ->where('rows.1.data.realisasi', 2)
                ->where('rows.1.data.kinerja', '50%')
                // Total inventaris, pemeriksaan N, pemeriksaan T.
                ->where('summary.rows.0', [2, 32, 1]),
            );
    }

    /** The desktop table and the phone show the N and T column of a date as one cell. */
    public function test_inventaris_lainnya_gives_every_date_an_n_and_a_t_column(): void
    {
        $columns = collect((new InventarisLainnyaForm)->toArray()['columns'])->where('type', 'check')->values();

        $expected = collect(range(1, 31))
            ->flatMap(fn (int $day): array => [["d{$day}_n", 'N', "d{$day}"], ["d{$day}_t", 'T', "d{$day}"]])
            ->all();

        $this->assertSame($expected, $columns->map(fn (array $column): array => [$column['key'], $column['label'], $column['exclusive']])->all());
    }

    public function test_permit_to_work_starts_with_thirty_blank_rows_in_portrait(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->get(route('logistik.input.form.index', ['form' => 'permit-to-work', 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('logistik/input/permit-to-work/index')
                ->where('form.kop', 'LAPORAN PERMIT TO WORK PEMBANGKIT')
                ->where('form.orientation', 'portrait')
                ->has('rows', PermitToWorkForm::ROWS)
                ->where('summary.rows.0', [0, 0, 0, 0]),
            );
    }

    public function test_permit_to_work_keeps_one_status_per_permit_and_totals_open_and_close(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post($this->permitRowsUrl(), $period + ['rows' => [
                ['section' => 'ptw', 'data' => ['uraian' => 'Penggantian filter oli', 'tanggal' => '2026-08-03', 'open' => 1], 'files' => $this->photo()],
                ['section' => 'ptw', 'data' => ['uraian' => 'Perbaikan pompa', 'tanggal' => '2026-08-05', 'close' => 1], 'files' => $this->photo()],
                ['section' => 'ptw', 'data' => ['uraian' => 'Pengelasan pipa', 'tanggal' => '2026-08-07', 'open' => 1, 'close' => 1], 'files' => $this->photo()],
                ['section' => 'ptw', 'data' => ['uraian' => 'Pembersihan panel'], 'files' => $this->photo()],
                ['section' => 'ptw', 'data' => ['uraian' => '', 'tanggal' => null]],
            ]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $saved = LogistikFormRow::query()->where('unit_id', $unit->id)->orderBy('id')->get();
        $this->assertCount(4, $saved);
        // Both ticked: only the first status (Open) is kept.
        $this->assertSame(1, $saved[2]->data['open']);
        $this->assertNull($saved[2]->data['close']);

        $this->actingAs($user)
            ->get(route('logistik.input.form.index', ['form' => 'permit-to-work', ...$period]))
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->where('own_rows', true)
                ->where('rows.0.data.tanggal', '2026-08-03')
                // Total PTW, Open, Close, belum ada status.
                ->where('summary.rows.0', [4, 2, 1, 1]),
            );

        [$view, $data] = app(FormController::class)->pdfView(new PermitToWorkForm, $unit, 8, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('LAPORAN PTW PEMBANGKIT', $html);
        $this->assertStringContainsString('03/08/2026', $html);
        $this->assertStringContainsString('✓', $html);
        $this->assertStringContainsString('EVIDEN FOTO', $html);
        $this->assertSame(4, preg_match_all('#<img src="data:image/jpeg;base64,[^"]+" alt="EVIDEN FOTO">#', $html));
        $this->assertStringContainsString('4 foto', $html);
        $this->assertSame(['open' => 2, 'close' => 1], (new PermitToWorkForm)->totals('ptw', $saved->pluck('data')->all()));

        $pdf = $this->actingAs($user)->get(route('logistik.input.form.pdf', ['form' => 'permit-to-work', ...$period]));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $reader->setSourceFile(StreamReader::createByString((string) $pdf->getContent()));
        $this->assertSame('P', $reader->getTemplateSize($reader->importPage(1))['orientation']);
    }

    public function test_the_eviden_of_a_permit_to_work_opens_and_follows_its_row(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $save = fn (array ...$rows) => $this->actingAs($user)
            ->post($this->permitRowsUrl(), $period + ['rows' => array_map(fn (array $row): array => ['section' => 'ptw'] + $row, $rows)]);

        $save(
            ['data' => ['uraian' => 'Dihapus', 'tanggal' => '2026-08-03', 'open' => 1], 'files' => $this->photo()],
            ['data' => ['uraian' => 'Disimpan', 'tanggal' => '2026-08-05', 'close' => 1], 'files' => $this->photo()],
        )->assertSessionHasNoErrors();
        [$removed, $kept] = LogistikFormRow::query()->orderBy('sort_order')->get()->all();
        $url = PublicMediaController::url($kept->data['eviden']);

        $this->actingAs($user)->get(route('logistik.input.form.index', ['form' => 'permit-to-work', ...$period]))
            ->assertInertia(fn ($page) => $page->where('rows.1.id', $kept->id)->where('rows.1.image_urls.eviden', $url)->where('rows.2.id', null));
        $this->get($url)->assertOk()->assertHeader('content-type', 'image/jpeg');

        // The Laporan Logistik holds the photo as a link; only its PDF embeds it.
        $part = collect(app(LogistikDocumentBuilder::class)->build($unit, 8, 2026)['parts'])->firstWhere('key', 'form-permit-to-work');
        $this->assertStringContainsString('src="'.$url.'"', $part['body']);

        // As the page sends it: the first row was cleared, the second keeps its photo.
        $save(
            ['id' => $removed->id, 'data' => ['uraian' => null, 'tanggal' => null, 'open' => null, 'close' => null, 'eviden' => null]],
            ['id' => $kept->id, 'data' => $kept->data],
        )->assertSessionHasNoErrors();
        $row = LogistikFormRow::query()->sole();
        $this->assertSame($kept->data, $row->data);
        Storage::disk('public')->assertMissing($removed->data['eviden']);
        Storage::disk('public')->assertExists($kept->data['eviden']);

        // A new photo takes the place of the old one; a file that is no photo is refused.
        $save(['id' => $row->id, 'data' => $row->data, 'files' => ['eviden' => UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf')]])
            ->assertSessionHasErrors(['rows.0.files.eviden' => 'Eviden PTW harus berupa foto.']);
        $save(['id' => $row->id, 'data' => $row->data, 'files' => $this->photo('baru.jpg')])->assertSessionHasNoErrors();
        $replaced = LogistikFormRow::query()->sole()->data['eviden'];
        $this->assertNotSame($kept->data['eviden'], $replaced);
        Storage::disk('public')->assertMissing($kept->data['eviden']);
        Storage::disk('public')->assertExists($replaced);
    }

    public function test_permit_to_work_shows_the_permits_of_operasi_and_saves_none(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $own = LogistikFormRow::query()->create($period + ['form' => 'permit-to-work', 'section' => 'ptw', 'data' => ['uraian' => 'Isian Logistik lama', 'tanggal' => '2026-08-20', 'open' => 1], 'sort_order' => 0]);
        $photo = $this->photo()['eviden']->store("operasi-ptw/{$unit->id}", 'public');
        foreach ([[1, 'Ganti filter', '2026-08-03', 'close', $photo], [2, '', null, 'open', null], [5, 'Las pipa', '2026-08-07', 'open', null]] as [$no, $uraian, $tanggal, $status, $eviden]) {
            OperasiPermitToWork::query()->create($period + ['no_urut' => $no, 'uraian' => $uraian, 'tanggal' => $tanggal, 'status' => $status, 'eviden' => $eviden]);
        }

        $this->actingAs($user)->get(route('logistik.input.form.index', ['form' => 'permit-to-work', ...$period]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('rows', PermitToWorkForm::ROWS)->where('can_write', false)->where('own_rows', false)
                ->where('rows.0.data', ['uraian' => 'Ganti filter', 'tanggal' => '2026-08-03', 'open' => null, 'close' => 1, 'eviden' => $photo])
                ->where('rows.0.image_urls.eviden', PublicMediaController::url($photo))
                ->where('rows.1.data.uraian', 'Las pipa')->where('rows.1.data.open', 1)
                ->where('rows.2.data', [])
                ->where('summary.rows.0', [2, 1, 1, 0]));

        // The same permits in its PDF and in the Laporan Logistik.
        [$view, $data] = app(FormController::class)->pdfView(new PermitToWorkForm, $unit, 8, 2026);
        $part = collect(app(LogistikDocumentBuilder::class)->build($unit, 8, 2026)['parts'])->firstWhere('key', 'form-permit-to-work');
        $this->assertTrue($part['saved']);
        foreach ([view($view, $data)->render(), $part['body']] as $html) {
            $this->assertStringContainsString('Las pipa', $html);
            $this->assertStringContainsString('1 foto', $html);
            $this->assertStringNotContainsString('Isian Logistik lama', $html);
        }

        $this->actingAs($user)->post(route('logistik.input.form.store', ['form' => 'permit-to-work']), $period + ['rows' => []])->assertNotFound();
        // Left out, not deleted.
        $this->assertModelExists($own);
    }

    public function test_permit_to_work_rejects_a_bad_date_or_tick(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->post($this->permitRowsUrl(), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'rows' => [['section' => 'ptw', 'data' => ['uraian' => 'Uji', 'tanggal' => '31-08-2026', 'open' => 'ya']]],
            ])
            ->assertSessionHasErrors(['rows.0.data.tanggal', 'rows.0.data.open']);
    }

    public function test_an_unknown_form_key_is_rejected(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->post(route('logistik.input.form.store', ['form' => 'tidak-ada']), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => []])
            ->assertNotFound();
    }

    public function test_a_role_without_logistik_input_cannot_save(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('logistik.input.form.store', ['form' => 'pendukung']), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => []])
            ->assertForbidden();
    }
}
