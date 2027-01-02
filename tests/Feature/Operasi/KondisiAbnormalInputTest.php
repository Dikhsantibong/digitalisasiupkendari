<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Http\Controllers\Operasi\KondisiAbnormalController;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\OperasiReportSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Kondisi Abnormal & Gangguan: one report per kejadian with its
 * tanggal (several a day), the month's rekap, edit / delete rights, the PDF
 * and the Laporan Operasi.
 */
class KondisiAbnormalInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    /** @var array{unit_id: int, month: int, year: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        Storage::fake('public');
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->period = ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
    }

    public function test_the_page_starts_empty_without_blank_rows(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->get(route('operasi.input.kondisi-abnormal.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operasi/input/kondisi-abnormal/index')
                ->has('entries', 0)
                ->has('rekap_harian', 0)
                ->where('can_write', true)
                ->where('options.jenis', ['abnormal' => 'Abnormal', 'gangguan' => 'Gangguan'])
                ->where('options.tindak_pendek', ['tl_pendek_sr' => 'SR', 'tl_pendek_flm' => 'FLM', 'tl_pendek_lainnya' => 'Lainnya']));
    }

    public function test_the_operator_reports_several_kejadian_on_one_day_and_the_page_shows_the_rekap(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->report($operator, [
            'tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'durasi' => 1.5, 'uraian_kondisi' => 'Mesin #2 trip',
            'parameter_terkait' => 'Tekanan LO 1,8 bar', 'tl_pendek_sr' => true, 'tl_pendek_flm' => true,
            'tl_pendek_keterangan' => 'SR-1029', 'tl_panjang' => 'Ganti pompa LO', 'dampak_sistem' => 'Pemadaman 1 feeder', 'dampak_pembangkit' => 'Derating 500 kW',
        ]);
        $this->report($operator, ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'durasi' => 0.5, 'uraian_kondisi' => 'Mesin #2 trip lagi']);
        $this->report($operator, ['tanggal' => '2026-08-05', 'jenis' => 'abnormal', 'durasi' => 2, 'uraian_kondisi' => 'Exhaust tinggi', 'tl_pendek_lainnya' => true]);

        $records = KondisiAbnormal::query()->orderBy('id')->get();
        $this->assertCount(3, $records);
        $this->assertSame([1, 2, 3], $records->pluck('no_urut')->all());
        $this->assertSame([1, 1, 0], $records->pluck('is_gangguan')->map(fn ($v): int => (int) $v)->all());
        $this->assertEquals(1.5, (float) $records[0]->durasi_gangguan);
        $this->assertEquals(0, (float) $records[0]->durasi_abnormal);
        $this->assertTrue($records[0]->tl_pendek_sr);
        $this->assertSame('Derating 500 kW', $records[0]->dampak_pembangkit);
        $this->assertSame($operator->id, $records[0]->input_by);

        $this->actingAs($operator)->get(route('operasi.input.kondisi-abnormal.index', $this->period))
            ->assertInertia(fn ($page) => $page
                // In date order, numbered for the rekap.
                ->has('entries', 3)
                ->where('entries.0.tanggal', '2026-08-05')
                ->where('entries.0.jenis', 'abnormal')
                ->where('entries.1.uraian_kondisi', 'Mesin #2 trip')
                ->where('entries.1.no', 2)
                ->where('entries.1.can_edit', true)
                ->where('entries.1.input_by', $operator->name)
                ->where('summary.total_abnormal_count', 1)
                ->where('summary.total_gangguan_count', 2)
                ->where('summary.total_gangguan_durasi', 2)
                ->where('summary.tindak_pendek', ['tl_pendek_sr' => 1, 'tl_pendek_flm' => 1, 'tl_pendek_lainnya' => 1])
                ->where('rekap_harian', [
                    ['tanggal' => '2026-08-05', 'abnormal' => 1, 'durasi_abnormal' => 2, 'gangguan' => 0, 'durasi_gangguan' => 0],
                    ['tanggal' => '2026-08-12', 'abnormal' => 0, 'durasi_abnormal' => 0, 'gangguan' => 2, 'durasi_gangguan' => 2],
                ]));
    }

    public function test_a_report_is_edited_moved_to_another_month_and_deleted(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->report($operator, ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'durasi' => 1, 'uraian_kondisi' => 'Trip']);
        $record = KondisiAbnormal::query()->sole();

        $this->actingAs($operator)->put(route('operasi.input.kondisi-abnormal.update', $record), [
            'unit_id' => $this->unit->id, 'tanggal' => '2026-09-01', 'jenis' => 'abnormal', 'durasi' => 3, 'uraian_kondisi' => 'Ternyata abnormal',
        ])->assertRedirect(route('operasi.input.kondisi-abnormal.index', ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026]));

        $record->refresh();
        $this->assertSame([9, 2026, 1, 1, 0], [$record->month, $record->year, (int) $record->is_abnormal, $record->no_urut, (int) $record->is_gangguan]);
        $this->assertEquals(3, (float) $record->durasi_abnormal);

        $this->actingAs($operator)->delete(route('operasi.input.kondisi-abnormal.destroy', $record))->assertRedirect();
        $this->assertSame(0, KondisiAbnormal::query()->count());
    }

    public function test_an_operator_edits_only_their_own_reports_the_koordinator_every_report(): void
    {
        $author = $this->userWithRole(RoleName::Operator, $this->unit);
        $colleague = $this->userWithRole(RoleName::Operator, $this->unit);
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $this->report($author, ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip']);
        $record = KondisiAbnormal::query()->sole();
        $payload = ['unit_id' => $this->unit->id, 'tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Diubah'];

        $this->actingAs($colleague)->put(route('operasi.input.kondisi-abnormal.update', $record), $payload)->assertForbidden();
        $this->actingAs($colleague)->delete(route('operasi.input.kondisi-abnormal.destroy', $record))->assertForbidden();
        $this->actingAs($colleague)->get(route('operasi.input.kondisi-abnormal.index', $this->period))->assertInertia(fn ($page) => $page->where('entries.0.can_edit', false));

        $this->actingAs($koordinator)->put(route('operasi.input.kondisi-abnormal.update', $record), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Diubah', $record->fresh()->uraian_kondisi);

        // Another unit's operator, and a view-only role, cannot add to this unit.
        $this->actingAs($this->userWithRole(RoleName::Operator, Unit::factory()->create()))
            ->post(route('operasi.input.kondisi-abnormal.store'), $payload)->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit))
            ->post(route('operasi.input.kondisi-abnormal.store'), $payload)->assertForbidden();
    }

    public function test_the_report_fields_are_validated(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $post = fn (array $data) => $this->actingAs($operator)->post(route('operasi.input.kondisi-abnormal.store'), ['unit_id' => $this->unit->id, ...$data]);

        $post(['jenis' => 'gangguan', 'uraian_kondisi' => 'Trip'])->assertSessionHasErrors('tanggal');
        $post(['tanggal' => '2026-08-12', 'uraian_kondisi' => 'Trip', 'jenis' => 'rusak'])->assertSessionHasErrors('jenis');
        $post(['tanggal' => '2026-08-12', 'jenis' => 'gangguan'])->assertSessionHasErrors('uraian_kondisi');
        $post(['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip', 'durasi' => -1])->assertSessionHasErrors('durasi');
        $post(['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip', 'dampak_sistem' => str_repeat('x', 2001)])->assertSessionHasErrors('dampak_sistem');

        $this->assertSame(0, KondisiAbnormal::query()->count());
    }

    public function test_the_rekap_pdf_and_the_laporan_operasi_list_the_reports(): void
    {
        KondisiAbnormal::query()->create($this->period + [
            'no_urut' => 1, 'uraian_kondisi' => 'Getaran tinggi', 'tanggal' => '2026-08-03', 'is_gangguan' => 1, 'durasi_gangguan' => 4,
            'parameter_terkait' => 'Vibrasi 12 mm/s', 'tl_pendek_flm' => true, 'tl_pendek_lainnya' => true, 'tl_pendek_keterangan' => 'Baut pondasi dikencangkan',
            'tl_panjang' => 'Alignment ulang', 'dampak_sistem' => 'Beban dialihkan', 'dampak_pembangkit' => 'Mesin #2 stop 4 jam',
        ]);

        [$view, $data] = app(KondisiAbnormalController::class)->pdfView($this->unit, 8, 2026);
        $html = view($view, $data)->render();

        $this->assertCount(1, $data['rows'], 'Only the reports, no blank rows.');
        $this->assertSame('03/08/2026', $data['rows'][0]['tanggal']);
        $this->assertSame(['tl_pendek_sr' => 0, 'tl_pendek_flm' => 1, 'tl_pendek_lainnya' => 1], $data['totalTindakPendek']);
        $this->assertStringContainsString('size: A4 landscape', $html);
        foreach (['Vibrasi 12 mm/s', 'Baut pondasi dikencangkan', 'Alignment ulang', 'Beban dialihkan', 'Mesin #2 stop 4 jam'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // User (2027-01-02): a ticked follow-up is green like the other check sheets, an empty one is not.
        $this->assertStringContainsString('.tl-check { background-color: #bbf7d0;', $html);
        $this->assertSame(1, substr_count($html, '<td class="text-center font-bold tl-check">✓</td>'));
        $this->assertSame(1, substr_count($html, '<td class="tl-check"><span class="font-bold">&#10003;</span> Baut pondasi dikencangkan</td>'));
        $this->assertSame(2, substr_count($html, 'tl-check">'), 'The SR that is not ticked stays white.');

        [, $empty] = app(KondisiAbnormalController::class)->pdfView($this->unit, 9, 2026);
        $this->assertStringContainsString('Belum ada laporan kondisi abnormal', view($view, $empty)->render());

        $sections = app(OperasiReportSections::class)->build($this->unit, 8, 2026);
        $this->assertSame(['FLM', 'Lainnya'], $sections['kondisi_abnormal']['rows'][0]['tindak_lanjut_pendek']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $this->unit))
            ->get(route('operasi.input.kondisi-abnormal.pdf', $this->period))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_desktop_sheet_adds_edits_and_deletes_rows_in_one_save(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $colleague = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->report($operator, ['tanggal' => '2026-08-03', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip lama']);
        $this->report($operator, ['tanggal' => '2026-08-04', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Dihapus']);
        $this->report($colleague, ['tanggal' => '2026-08-05', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Milik rekan']);
        [$kept, $removed, $others] = KondisiAbnormal::query()->orderBy('id')->get()->all();

        $this->sync($operator, [
            'rows' => [
                ['id' => $kept->id, 'tanggal' => '2026-08-03', 'jenis' => 'abnormal', 'durasi' => 2, 'uraian_kondisi' => 'Trip diperbaiki', 'tl_pendek_flm' => true, 'dampak_pembangkit' => 'Derating'],
                ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'durasi' => 1.5, 'uraian_kondisi' => 'Mesin #2 trip', 'tl_pendek_sr' => true, 'eviden_file' => UploadedFile::fake()->image('trip.jpg')],
                ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'durasi' => '', 'uraian_kondisi' => 'Mesin #2 trip lagi', 'eviden_file' => UploadedFile::fake()->image('trip-lagi.jpg')],
                // A blank new row is skipped.
                ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'durasi' => '', 'uraian_kondisi' => ''],
            ],
            'deleted_ids' => [$removed->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $kept->refresh();
        $this->assertSame(['Trip diperbaiki', 1, 0, 'Derating'], [$kept->uraian_kondisi, (int) $kept->is_abnormal, (int) $kept->is_gangguan, $kept->dampak_pembangkit]);
        $this->assertTrue($kept->tl_pendek_flm);
        $this->assertModelMissing($removed);
        $this->assertSame('Milik rekan', $others->fresh()->uraian_kondisi);
        $new = KondisiAbnormal::query()->where('tanggal', 'like', '2026-08-12%')->orderBy('id')->get();
        $this->assertCount(2, $new);
        $this->assertSame([$operator->id, $operator->id], $new->pluck('input_by')->all());
        $this->assertEquals(1.5, (float) $new[0]->durasi_gangguan);
        $this->assertSame(4, KondisiAbnormal::query()->count());
    }

    public function test_a_gangguan_records_its_hours_mesin_and_peralatan(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $mesin = Machine::factory()->create(['unit_id' => $this->unit->id, 'name' => 'CUMMINS #1']);
        $otherUnitMesin = Machine::factory()->create();

        // The durasi is the hours between jam mulai and selesai (past midnight too); a typed durasi is ignored.
        $this->report($operator, ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip', 'durasi' => 9,
            'jam_mulai' => '22:30', 'jam_selesai' => '01:15', 'machine_id' => $mesin->id, 'peralatan' => 'Cylinder head']);
        $record = KondisiAbnormal::query()->sole();
        $this->assertSame(['22:30', '01:15', $mesin->id, 'Cylinder head'], [$record->jam_mulai, $record->jam_selesai, $record->machine_id, $record->peralatan]);
        $this->assertEquals(2.75, (float) $record->durasi_gangguan);

        // An abnormal report keeps none of it.
        $this->sync($operator, ['rows' => [['id' => $record->id, 'tanggal' => '2026-08-12', 'jenis' => 'abnormal', 'durasi' => 1, 'uraian_kondisi' => 'Trip',
            'jam_mulai' => '08:00', 'jam_selesai' => '09:00', 'machine_id' => $mesin->id, 'peralatan' => 'Cylinder head']]])->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertSame([null, null, null, null], [$record->jam_mulai, $record->jam_selesai, $record->machine_id, $record->peralatan]);
        $this->assertEquals(1, (float) $record->durasi_abnormal);

        $row = ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip'];
        $this->sync($operator, ['rows' => [['machine_id' => $otherUnitMesin->id] + $row]])->assertSessionHasErrors('rows.0.machine_id');
        $this->sync($operator, ['rows' => [['jam_mulai' => '25:00'] + $row]])->assertSessionHasErrors('rows.0.jam_mulai');

        $this->sync($operator, ['rows' => [['jam_mulai' => '08:00', 'jam_selesai' => '10:30', 'machine_id' => $mesin->id, 'peralatan' => 'Turbocharger', 'eviden_file' => UploadedFile::fake()->image('turbo.jpg')] + $row]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->get(route('operasi.input.kondisi-abnormal.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('options.machines', [['id' => $mesin->id, 'name' => 'CUMMINS #1']])
                ->where('entries.1.mesin', 'CUMMINS #1')
                ->where('entries.1.durasi', 2.5)
                ->where('entries.1.jam_mulai', '08:00'));

        [$view, $data] = app(KondisiAbnormalController::class)->pdfView($this->unit, 8, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('CUMMINS #1 · Turbocharger', $html);
        $this->assertStringContainsString('08:00–10:30', $html);
    }

    public function test_a_gangguan_keeps_its_kronologi_and_an_abnormal_drops_it(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $kronologi = "10:05 alarm tekanan LO rendah\n10:07 mesin #2 trip";

        $this->report($operator, ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Mesin #2 trip',
            'parameter_terkait' => 'Tekanan LO 1,8 bar', 'kronologi' => $kronologi]);
        $record = KondisiAbnormal::query()->sole();
        $this->assertSame($kronologi, $record->kronologi);

        $this->actingAs($operator)->get(route('operasi.input.kondisi-abnormal.index', $this->period))
            ->assertInertia(fn ($page) => $page->where('entries.0.kronologi', $kronologi));

        [$view, $data] = app(KondisiAbnormalController::class)->pdfView($this->unit, 8, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('KRONOLOGI (GANGGUAN)', $html);
        $this->assertStringContainsString('10:07 mesin #2 trip', $html);

        // An abnormal report keeps no kronologi.
        $this->sync($operator, ['rows' => [['id' => $record->id, 'tanggal' => '2026-08-12', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Mesin #2 trip', 'kronologi' => 'Tetap terkirim']]])
            ->assertSessionHasNoErrors();
        $this->assertNull($record->fresh()->kronologi);

        $this->actingAs($operator)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $this->unit->id, 'tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip', 'kronologi' => str_repeat('x', 5001),
        ])->assertSessionHasErrors('kronologi');
    }

    public function test_an_eviden_photo_is_uploaded_kept_replaced_and_removed(): void
    {
        $disk = Storage::disk('public');
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $folder = "operasi-abnormal/{$this->unit->id}";
        $abnormal = ['unit_id' => $this->unit->id, 'tanggal' => '2026-08-12', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Exhaust tinggi'];

        // An abnormal report from the phone, with its photo.
        $this->report($operator, ['eviden_file' => UploadedFile::fake()->image('awal.jpg')] + $abnormal);
        $record = KondisiAbnormal::query()->sole();
        $first = (string) $record->eviden;
        $this->assertStringStartsWith($folder.'/', $first);
        $disk->assertExists($first);

        $this->actingAs($operator)->get(route('operasi.input.kondisi-abnormal.index', $this->period))
            ->assertInertia(fn ($page) => $page->where('entries.0.eviden', $first)->where('entries.0.eviden_url', $disk->url($first)));

        // An edit that sends no eviden field keeps the photo; the PDF embeds it.
        $this->actingAs($operator)->put(route('operasi.input.kondisi-abnormal.update', $record), ['uraian_kondisi' => 'Exhaust tinggi sekali'] + $abnormal)
            ->assertSessionHasNoErrors();
        $this->assertSame($first, $record->fresh()->eviden);
        [$view, $data] = app(KondisiAbnormalController::class)->pdfView($this->unit, 8, 2026);
        $this->assertStringStartsWith('data:image/', (string) $data['rows'][0]['eviden_url']);
        $this->assertStringContainsString('EVIDEN', view($view, $data)->render());

        // The dialog spoofs the PUT to upload a new photo; the old file is deleted.
        $this->actingAs($operator)->post(route('operasi.input.kondisi-abnormal.update', $record), [
            '_method' => 'put', 'eviden' => $first, 'eviden_file' => UploadedFile::fake()->image('baru.jpg'),
        ] + $abnormal)->assertSessionHasNoErrors();
        $second = (string) $record->fresh()->eviden;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);
        $disk->assertExists($second);

        // The sheet keeps the saved path; another path or an empty one is refused (user, 2026-12-28: eviden wajib).
        $row = ['id' => $record->id, 'tanggal' => '2026-08-12', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Exhaust tinggi'];
        $this->sync($operator, ['rows' => [['eviden' => $second] + $row]])->assertSessionHasNoErrors();
        $this->assertSame($second, $record->fresh()->eviden);
        $this->sync($operator, ['rows' => [['eviden' => "{$folder}/milik-lain.jpg"] + $row]])->assertSessionHasErrors('rows.0.eviden');
        $this->sync($operator, ['rows' => [['eviden' => null] + $row]])->assertSessionHasErrors('rows.0.eviden');
        $this->actingAs($operator)->put(route('operasi.input.kondisi-abnormal.update', $record), ['eviden' => null] + $abnormal)->assertSessionHasErrors('eviden');
        $this->assertSame($second, $record->fresh()->eviden);
        $disk->assertExists($second);

        // A new gangguan row of the sheet uploads its photo; a non-image is refused.
        $gangguan = ['tanggal' => '2026-08-13', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Mesin #1 trip'];
        $this->sync($operator, ['rows' => [['eviden_file' => UploadedFile::fake()->create('laporan.pdf', 20, 'application/pdf')] + $gangguan]])
            ->assertSessionHasErrors('rows.0.eviden_file');
        $this->sync($operator, ['rows' => [['eviden_file' => UploadedFile::fake()->image('trip.jpg')] + $gangguan]])->assertSessionHasNoErrors();
        $new = KondisiAbnormal::query()->where('uraian_kondisi', 'Mesin #1 trip')->sole();
        $disk->assertExists((string) $new->eviden);

        // Deleting the report deletes its photo.
        $this->actingAs($operator)->delete(route('operasi.input.kondisi-abnormal.destroy', $new))->assertRedirect();
        $disk->assertMissing((string) $new->eviden);
    }

    /** User (2026-12-28): the eviden is required; a report saved before the rule stays savable. */
    public function test_a_new_report_needs_its_eviden(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $row = ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip'];

        $this->actingAs($operator)->post(route('operasi.input.kondisi-abnormal.store'), ['unit_id' => $this->unit->id, ...$row])
            ->assertSessionHasErrors(['eviden' => 'Foto eviden wajib diunggah.']);
        $this->sync($operator, ['rows' => [$row]])->assertSessionHasErrors(['rows.0.eviden' => 'Foto eviden wajib diunggah: 12/08/2026 Trip.']);
        $this->assertSame(0, KondisiAbnormal::query()->count());

        $old = KondisiAbnormal::query()->create($this->period + ['no_urut' => 1, 'uraian_kondisi' => 'Lama', 'tanggal' => '2026-08-03', 'is_gangguan' => 1, 'input_by' => $operator->id]);
        $this->sync($operator, ['rows' => [['id' => $old->id, 'uraian_kondisi' => 'Diperbarui', 'eviden' => null] + $row]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->put(route('operasi.input.kondisi-abnormal.update', $old), ['unit_id' => $this->unit->id, 'uraian_kondisi' => 'Diperbarui lagi'] + $row)->assertSessionHasNoErrors();
        $this->assertSame('Diperbarui lagi', $old->fresh()->uraian_kondisi);
    }

    public function test_the_desktop_sheet_is_validated_and_guarded(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $colleague = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->report($colleague, ['tanggal' => '2026-08-05', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Milik rekan']);
        $others = KondisiAbnormal::query()->sole();
        $row = ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Trip'];

        $this->sync($operator, ['rows' => [['tanggal' => '2026-09-01'] + $row]])->assertSessionHasErrors('rows.0.tanggal');
        $this->sync($operator, ['rows' => [['jenis' => 'rusak'] + $row]])->assertSessionHasErrors('rows.0.jenis');
        $this->sync($operator, ['rows' => [['durasi' => 800] + $row]])->assertSessionHasErrors('rows.0.durasi');
        $this->sync($operator, ['rows' => [['id' => $others->id, 'uraian_kondisi' => ''] + $row]])->assertSessionHasErrors('rows.0.uraian_kondisi');
        // An operator cannot change or delete a colleague's report.
        $this->sync($operator, ['rows' => [['id' => $others->id, 'uraian_kondisi' => 'Diambil alih'] + $row]])->assertForbidden();
        $this->sync($operator, ['rows' => [], 'deleted_ids' => [$others->id]])->assertForbidden();
        $this->sync($this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit), ['rows' => [$row]])->assertForbidden();
        $this->assertSame(1, KondisiAbnormal::query()->count());

        // The Koordinator edits every report.
        $this->sync($this->userWithRole(RoleName::KoordinatorOperasi, $this->unit), ['rows' => [['id' => $others->id, 'uraian_kondisi' => 'Dikoreksi'] + $row]])->assertSessionHasNoErrors();
        $this->assertSame('Dikoreksi', $others->fresh()->uraian_kondisi);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sync(User $user, array $data): TestResponse
    {
        return $this->actingAs($user)->post(route('operasi.input.kondisi-abnormal.sync'), $this->period + $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function report(User $user, array $data): void
    {
        $this->actingAs($user)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $this->unit->id, 'eviden_file' => UploadedFile::fake()->image('eviden.jpg'), ...$data,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
}
