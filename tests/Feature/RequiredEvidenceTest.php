<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\HarLaporanKegiatan;
use App\Models\K3CctvList;
use App\Models\K3FireAlarmInspection;
use App\Models\K3HydrantInspection;
use App\Models\KondisiAbnormal;
use App\Models\LogistikFormRow;
use App\Models\Machine;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPermitToWork;
use App\Models\PdmLaporanKegiatan;
use App\Models\PdmPermitToWork;
use App\Models\Unit;
use App\Support\RequiredEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Foto eviden wajib on every input that has one (user, 2026-12-28). The inputs
 * with a test of their own keep it there; the others are covered here.
 */
class RequiredEvidenceTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    /** @var array{unit_id: int, month: int, year: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->withoutDefer();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->period = ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('eviden.jpg');
    }

    public function test_the_message_names_the_entries_and_counts_the_rest(): void
    {
        $check = (new RequiredEvidence)->photo('ada', 'punya foto', true)->photo('lama', 'data lama', false, true);
        $check->validate();
        foreach (['A', 'B', 'C', 'D', 'E'] as $index => $entry) {
            $check->photo("rows.{$index}.foto", $entry, false);
        }

        try {
            $check->validate();
            $this->fail('Entries without a photo must be refused.');
        } catch (ValidationException $exception) {
            $this->assertSame(['rows.0.foto', 'rows.1.foto', 'rows.2.foto', 'rows.3.foto', 'rows.4.foto'], array_keys($exception->errors()));
            $this->assertSame('Foto eviden wajib diunggah: A; B; C dan 2 lainnya.', $exception->errors()['rows.0.foto'][0]);
        }
    }

    /**
     * @return array<string, array{string, class-string, array<string, mixed>, list<string>}>
     */
    public static function k3Sheets(): array
    {
        return [
            'cctv' => ['k3.input.cctv.store', K3CctvList::class, ['no_cctv' => 'CCTV 01', 'titik_lokasi' => 'Gerbang', 'status' => 'on'], ['foto_terpasang', 'foto_tampilan']],
            'fire alarm' => ['k3.input.fire-alarm.store', K3FireAlarmInspection::class, ['lokasi' => 'Ruang panel', 'kondisi' => 'Baik'], ['foto_eviden']],
            'hydrant' => ['k3.input.hydrant.store', K3HydrantInspection::class, ['lokasi' => 'Tangki BBM', 'hose' => 'Baik'], ['foto']],
        ];
    }

    /**
     * @param  class-string  $model
     * @param  array<string, mixed>  $row
     * @param  list<string>  $photos
     */
    #[DataProvider('k3Sheets')]
    public function test_the_k3_inspection_sheets_need_their_photos(string $route, string $model, array $row, array $photos): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        $save = fn (array $rows) => $this->actingAs($user)->post(route($route), $this->period + ['rows' => $rows]);
        $keys = array_map(fn (string $photo): string => "rows.0.{$photo}", $photos);

        // An empty row is not an entry.
        $save([['keterangan' => null]])->assertSessionHasNoErrors();
        $save([$row])->assertSessionHasErrors($keys);
        $this->assertSame(0, $model::query()->whereNotNull($photos[0])->count());

        $save([$row + array_fill_keys($photos, 'k3/foto/a.jpg')])->assertSessionHasNoErrors();
        $saved = $model::query()->whereNotNull($photos[0])->sole();
        $save([['id' => $saved->id] + $row])->assertSessionHasErrors($keys);

        // Saved without a photo before the rule: still savable, a new row beside it is not.
        $saved->update(array_fill_keys($photos, null));
        $save([['id' => $saved->id, 'keterangan' => 'Diperbarui'] + $row, $row])
            ->assertSessionHasErrors("rows.1.{$photos[0]}")->assertSessionDoesntHaveErrors($keys);
        $save([['id' => $saved->id, 'keterangan' => 'Diperbarui'] + $row])->assertSessionHasNoErrors();
        $this->assertSame(1, $model::query()->where('keterangan', 'Diperbarui')->count());
    }

    public function test_a_cctv_that_is_off_has_no_foto_tampilan_to_show(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->post(route('k3.input.cctv.store'), $this->period + ['rows' => [
                ['no_cctv' => 'CCTV 01', 'status' => 'rusak', 'foto_terpasang' => 'k3/foto/a.jpg'],
            ]])->assertSessionHasNoErrors();

        $this->assertSame(1, K3CctvList::query()->count());
    }

    public function test_a_permit_to_work_needs_its_foto_eviden(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $save = fn (array $row) => $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $this->period + ['rows' => [
            ['no_urut' => 1, 'uraian' => 'Ganti filter', 'tanggal' => '2026-08-05', 'status' => 'open', ...$row],
            // The empty lines of the form are not entries.
            ['no_urut' => 2, 'uraian' => '', 'tanggal' => null, 'status' => 'open'],
        ]]);

        $save([])->assertSessionHasErrors(['rows.0.eviden' => 'Foto eviden wajib diunggah: PTW no. 1.'])->assertSessionDoesntHaveErrors('rows.1.eviden');
        $save(['eviden_file' => $this->photo()])->assertSessionHasNoErrors();
        $record = OperasiPermitToWork::query()->where('no_urut', 1)->sole();
        $this->assertNotNull($record->eviden);

        $save(['eviden' => null])->assertSessionHasErrors('rows.0.eviden');
        $save(['eviden' => $record->eviden, 'status' => 'close'])->assertSessionHasNoErrors();
        $this->assertSame($record->eviden, OperasiPermitToWork::query()->where('no_urut', 1)->sole()->eviden);
    }

    /** The per-shift checklist: a TN item needs its foto, a Normal one does not. */
    public function test_a_permit_to_work_of_pdm_needs_its_foto_eviden(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $row = ['uraian' => 'Ambil sample oli', 'tanggal' => '2026-08-05', 'status' => 'open'];
        $save = fn (array ...$rows) => $this->actingAs($user)->post(route('pdm.input.permit-to-work.store'), $this->period + ['rows' => $rows]);

        // The empty lines of the form are not entries.
        $save($row, ['uraian' => '', 'tanggal' => null, 'status' => 'open'])
            ->assertSessionHasErrors(['rows.0.eviden' => 'Foto eviden wajib diunggah: PTW no. 1.'])->assertSessionDoesntHaveErrors('rows.1.eviden');
        $save($row + ['eviden_file' => $this->photo()])->assertSessionHasNoErrors();
        $saved = PdmPermitToWork::query()->sole();
        $save(['id' => $saved->id, 'eviden' => null] + $row)->assertSessionHasErrors('rows.0.eviden');
        $this->assertSame($saved->eviden, PdmPermitToWork::query()->sole()->eviden);

        // Saved before the photo column existed: still savable, a new row beside it is not.
        $saved->update(['eviden' => null]);
        $save(['id' => $saved->id, 'eviden' => null, 'status' => 'close'] + $row, $row)
            ->assertSessionHasErrors('rows.1.eviden')->assertSessionDoesntHaveErrors('rows.0.eviden');
        $save(['id' => $saved->id, 'eviden' => null, 'status' => 'close'] + $row)->assertSessionHasNoErrors();
        $this->assertSame('close', PdmPermitToWork::query()->sole()->status);
    }

    public function test_a_permit_to_work_of_logistik_needs_its_foto_eviden(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $this->unit);
        $data = ['uraian' => 'Muat material', 'tanggal' => '2026-08-05', 'open' => 1];
        $save = fn (array ...$rows) => $this->actingAs($user)->post(route('logistik.input.form.store', ['form' => 'permit-to-work']), $this->period + [
            'rows' => array_map(fn (array $row): array => ['section' => 'ptw'] + $row, $rows),
        ]);

        // The empty lines of the form are not entries.
        $save(['data' => $data], ['data' => ['uraian' => null, 'tanggal' => null]])
            ->assertSessionHasErrors(['rows.0.data.eviden' => 'Foto eviden wajib diunggah: PTW no. 1.'])->assertSessionDoesntHaveErrors('rows.1.data.eviden');
        // A path that is no photo of this month's permits does not count.
        $save(['data' => $data + ['eviden' => "logistik/form/permit-to-work/{$this->unit->id}/lain.jpg"]])->assertSessionHasErrors('rows.0.data.eviden');
        $save(['data' => $data, 'files' => ['eviden' => $this->photo()]])->assertSessionHasNoErrors();
        $saved = LogistikFormRow::query()->sole();
        $save(['id' => $saved->id, 'data' => ['eviden' => null] + $saved->data])->assertSessionHasErrors('rows.0.data.eviden');
        $this->assertSame($saved->data, LogistikFormRow::query()->sole()->data);

        // Saved before the photo column existed: still savable, a new row beside it is not.
        $saved->update(['data' => $data]);
        $save(['id' => $saved->id, 'data' => ['open' => null, 'close' => 1] + $data], ['data' => $data])
            ->assertSessionHasErrors('rows.1.data.eviden')->assertSessionDoesntHaveErrors('rows.0.data.eviden');
        $save(['id' => $saved->id, 'data' => ['open' => null, 'close' => 1] + $data])->assertSessionHasNoErrors();
        $this->assertSame(1, LogistikFormRow::query()->sole()->data['close']);
    }

    public function test_a_tn_item_of_the_patrol_checklist_needs_its_foto_eviden(): void
    {
        $machine = Machine::factory()->forUnit($this->unit)->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $item = fn (int $no, string $name, string $status, array $extra = []): array => [
            'no' => $no, 'system' => 'MESIN', 'peralatan' => $name, 'applicable' => ['getar' => true], 'checked' => ['getar' => true], 'status' => $status, ...$extra,
        ];
        $save = fn (array $extra = []) => $this->actingAs($user)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist', 'unit_id' => $this->unit->id, 'machine_id' => $machine->id, 'nama_mesin' => $machine->name,
            'tanggal' => '2026-08-05', 'shift' => 'Shift A', 'jam' => '09:30', 'operator_name' => 'Andi',
            'items' => [
                $item(1, 'Block Cam', 'N'),
                $item(2, 'Generator', 'TN', ['catatan' => 'Suhu naik', 'tindak_lanjut' => 'flm', ...$extra]),
            ],
        ]);

        $save()->assertSessionHasErrors('items.1.eviden')->assertSessionDoesntHaveErrors('items.0.eviden');
        $this->assertSame(0, OperasiPatrolCheckMesin::query()->count());
        $save(['eviden_file' => $this->photo()])->assertSessionHasNoErrors();
        $this->assertSame(1, OperasiPatrolCheckMesin::query()->count());
    }

    public function test_an_abnormal_or_gangguan_of_pemeliharaan_needs_its_foto_eviden(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $report = ['unit_id' => $this->unit->id, 'tanggal' => '2026-08-20', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Mesin trip'];

        $this->actingAs($user)->post(route('har.input.abnormal-gangguan.store'), $report)->assertSessionHasErrors('eviden');
        $this->assertSame(0, KondisiAbnormal::query()->count());
        $this->actingAs($user)->post(route('har.input.abnormal-gangguan.store'), $report + ['eviden_file' => $this->photo()])->assertSessionHasNoErrors();
        $this->assertSame(1, KondisiAbnormal::query()->whereNotNull('eviden')->count());
    }

    public function test_a_kegiatan_of_pdm_needs_its_foto_eviden(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $entry = ['activity_date' => '2026-08-09', 'groups' => [['mesin' => 'MAK#2', 'judul' => 'PENGUKURAN VIBRASI', 'jenis_har' => '-', 'uraian' => ['Ukur']]]];
        $save = fn (array $entries) => $this->actingAs($user)->post(route('pdm.input.laporan-kegiatan.store'), $this->period + ['category' => 'mesin', 'entries' => $entries]);

        $save([$entry])->assertSessionHasErrors(['entries.0.photos' => 'Foto eviden wajib diunggah: kegiatan no. 1 (PENGUKURAN VIBRASI).']);
        $this->assertSame(0, PdmLaporanKegiatan::query()->count());
        $save([$entry + ['new_photos' => [$this->photo()]]])->assertSessionHasNoErrors();

        // Saved without a photo before the rule: savable by its id, a copy of it is not.
        $saved = PdmLaporanKegiatan::query()->sole();
        $saved->update(['photos' => null]);
        $save([['id' => $saved->id] + $entry, $entry])->assertSessionHasErrors('entries.1.photos')->assertSessionDoesntHaveErrors('entries.0.photos');
        $save([['id' => $saved->id] + $entry])->assertSessionHasNoErrors();
        $this->assertSame(0, HarLaporanKegiatan::query()->count());
    }
}
