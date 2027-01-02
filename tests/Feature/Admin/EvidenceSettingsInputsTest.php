<?php

namespace Tests\Feature\Admin;

use App\Enums\EvidenceInput;
use App\Enums\RoleName;
use App\Models\HarDailyMeeting;
use App\Models\Machine;
use App\Models\PatrolLocation;
use App\Models\Unit;
use App\Models\User;
use App\Support\HarProgram5s5r;
use App\Support\K3Program5s5r;
use App\Support\OperasiProgram5s5r;
use App\Support\UpKendariFormulir;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ChangesEvidenceSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Every foto eviden follows its own setting of Pengaturan Eviden (user,
 * 2027-01-02): refused without a photo while wajib, saved once tidak wajib. A
 * new case of EvidenceInput needs its form here.
 */
class EvidenceSettingsInputsTest extends TestCase
{
    use ChangesEvidenceSettings, InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->withoutDefer();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'is_active' => true]);
        $this->machine = Machine::factory()->forUnit($this->unit)->create(['is_active' => true]);
    }

    /** @return array<string, array{EvidenceInput}> */
    public static function inputs(): array
    {
        return array_combine(array_column(EvidenceInput::cases(), 'value'), array_map(fn (EvidenceInput $input): array => [$input], EvidenceInput::cases()));
    }

    #[DataProvider('inputs')]
    public function test_an_input_without_its_photo_follows_the_setting(EvidenceInput $input): void
    {
        [$user, $route, $data, $error] = $this->form($input);
        $save = fn () => $this->actingAs($user)->post($route, $data);

        $save()->assertSessionHasErrors($error);

        // The setting of every other photo does not touch this one.
        foreach (EvidenceInput::cases() as $other) {
            if ($other !== $input) {
                $this->setEvidenceRequired($other, false);
            }
        }
        $save()->assertSessionHasErrors($error);

        $this->setEvidenceRequired($input, false);
        $save()->assertSessionHasNoErrors()->assertRedirect();
    }

    /** What was saved without a photo while it was tidak wajib stays savable; a new entry needs one again. */
    public function test_switching_a_photo_back_to_wajib_only_asks_it_of_new_entries(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $permit = fn (int $no): array => ['no_urut' => $no, 'uraian' => "Pekerjaan {$no}", 'tanggal' => '2026-08-05', 'status' => 'open'];
        $save = fn (array $rows) => $this->actingAs($user)->post(route('operasi.input.permit-to-work.store'), $this->period() + ['rows' => $rows]);

        $this->setEvidenceRequired(EvidenceInput::OperasiPtw, false);
        $save([$permit(1)])->assertSessionHasNoErrors();

        $this->setEvidenceRequired(EvidenceInput::OperasiPtw, true);
        $save([['status' => 'close'] + $permit(1)])->assertSessionHasNoErrors();
        $save([$permit(1), $permit(2)])->assertSessionHasErrors('rows.1.eviden')->assertSessionDoesntHaveErrors('rows.0.eviden');
    }

    /**
     * A new entry of the input, complete but for its photo.
     *
     * @return array{User, string, array<string, mixed>, string} user, url, data, the field that is missing
     */
    private function form(EvidenceInput $input): array
    {
        $finding = ['mesin' => 'Pompa BBM', 'tanggal' => '2026-08-20', 'masalah' => 'Bocor'];
        $temuan = ['kategori' => 'Unsafe Action', 'temuan' => 'Helm tidak dipakai'];
        $cctv = ['no_cctv' => 'CCTV 01', 'titik_lokasi' => 'Gerbang', 'status' => 'on'];
        $abnormal = ['tanggal' => '2026-08-12', 'jenis' => 'gangguan', 'uraian_kondisi' => 'Mesin trip'];
        $kegiatan = ['category' => 'mesin', 'entries' => [[
            'activity_date' => '2026-08-09', 'hasil_pekerjaan' => 'Baik',
            'groups' => [['mesin' => $this->machine->name, 'judul' => 'PENGUKURAN', 'jenis_har' => '-', 'uraian' => ['Ukur']]],
        ]]];

        return match ($input) {
            EvidenceInput::OperasiPatrolCheck => $this->entry(RoleName::KoordinatorOperasi, 'operasi.input.patrol-check-mesin.store', [
                'patrol_format' => 'checklist', 'machine_id' => $this->machine->id, 'nama_mesin' => $this->machine->name,
                'tanggal' => '2026-08-05', 'shift' => 'Shift A', 'jam' => '09:30', 'operator_name' => 'Andi',
                'items' => [['no' => 1, 'system' => 'MESIN', 'peralatan' => 'Generator', 'applicable' => ['getar' => true], 'checked' => ['getar' => true], 'status' => 'TN', 'catatan' => 'Suhu naik', 'tindak_lanjut' => 'flm']],
            ], 'items.0.eviden'),
            EvidenceInput::OperasiFlmAwal => $this->entry(RoleName::KoordinatorOperasi, 'operasi.input.flm-monitoring.store', ['rows' => [$finding + ['status' => 'open']]], 'rows.0.foto_awal'),
            EvidenceInput::OperasiFlmAkhir => $this->entry(RoleName::KoordinatorOperasi, 'operasi.input.flm-monitoring.store', ['rows' => [$finding + ['status' => 'close']]], 'rows.0.foto_akhir'),
            EvidenceInput::OperasiAbnormal => $this->entry(RoleName::KoordinatorOperasi, 'operasi.input.kondisi-abnormal.store', $abnormal, 'eviden'),
            EvidenceInput::OperasiPtw => $this->entry(RoleName::KoordinatorOperasi, 'operasi.input.permit-to-work.store', ['rows' => [['no_urut' => 1, 'uraian' => 'Ganti filter', 'tanggal' => '2026-08-05', 'status' => 'open']]], 'rows.0.eviden'),
            EvidenceInput::OperasiProgram5s5r => $this->entry(RoleName::KoordinatorOperasi, 'operasi.input.program-5s5r.store', ['rows' => [['keterangan' => 'Rapi'] + OperasiProgram5s5r::blankRow(1, 'Pagi', 'ringkas')]], 'evidence.1_Pagi'),

            EvidenceInput::HarPatrolTemuan => $this->entry(RoleName::KoordinatorPemeliharaan, 'har.input.lembar.store', $this->patrolPemeliharaan('T'), 'finding_files.0.d4', ['lembar' => 'patrol-check-pemeliharaan']),
            EvidenceInput::HarPatrolBulanan => $this->entry(RoleName::KoordinatorPemeliharaan, 'har.input.lembar.store', $this->patrolPemeliharaan('N'), 'evidence_files', ['lembar' => 'patrol-check-pemeliharaan']),
            EvidenceInput::HarAbnormal => $this->entry(RoleName::KoordinatorPemeliharaan, 'har.input.abnormal-gangguan.store', $abnormal, 'eviden'),
            EvidenceInput::HarProgram5s5r => $this->entry(RoleName::KoordinatorPemeliharaan, 'har.input.program-5s5r.store', ['rows' => [['keterangan' => 'Rapi'] + HarProgram5s5r::blankRow(1, 'Pagi', 'ringkas')]], 'evidence.1_Pagi'),
            EvidenceInput::HarLaporanKegiatan => $this->entry(RoleName::TeamLeaderPemeliharaan, 'har.pengusahaan.laporan-kegiatan.store', $kegiatan, 'entries.0.photos'),
            EvidenceInput::HarDailyMeeting => $this->entry(RoleName::KoordinatorPemeliharaan, 'har.formulir.daily-meeting.absensi', ['dibuka' => false], 'eviden', [
                HarDailyMeeting::factory()->create(['unit_id' => $this->unit->id, 'absensi_dibuka' => true, 'eviden' => [], 'peserta' => [
                    ['uid' => 'a1', 'nama' => 'Peserta', 'asal_perusahaan' => 'Uji', 'jabatan' => 'Uji', 'ttd' => null, 'via' => 'manual', 'waktu' => '2026-08-20 08:00'],
                ]]),
            ]),

            EvidenceInput::K3Patroli => $this->entry(RoleName::KoordinatorK3, 'k3.input.patrol.store', ['rows' => [['location_id' => PatrolLocation::factory()->forUnit($this->unit)->create()->id, 'days' => ['1' => '3']]]], 'evidence_files'),
            EvidenceInput::K3PatrolSecurity => $this->entry(RoleName::KoordinatorK3, 'k3.pengusahaan.patrol-security.store', ['judul' => 'PATROL CHECK SECURITY', 'items' => [
                ['lokasi_kode' => 'POS1', 'lokasi_nama' => 'POS1', 'scans' => ['1' => 1], 'total' => 1, 'persentase' => 10.0, 'sort_order' => 0],
            ]], 'evidence_files'),
            EvidenceInput::K3TemuanSebelum => $this->entry(RoleName::KoordinatorK3, 'k3.input.kondisi-k3.store', ['rows' => [$temuan + ['keterangan' => 'Open']]], 'rows.0.eviden_sebelum'),
            EvidenceInput::K3TemuanSesudah => $this->entry(RoleName::KoordinatorK3, 'k3.input.kondisi-k3.store', ['rows' => [$temuan + ['keterangan' => 'Closed', 'eviden_sebelum' => null]]], 'rows.0.eviden_sesudah'),
            EvidenceInput::K3CctvTerpasang => $this->entry(RoleName::KoordinatorK3, 'k3.input.cctv.store', ['rows' => [$cctv]], 'rows.0.foto_terpasang'),
            EvidenceInput::K3CctvTampilan => $this->entry(RoleName::KoordinatorK3, 'k3.input.cctv.store', ['rows' => [$cctv]], 'rows.0.foto_tampilan'),
            EvidenceInput::K3FireAlarm => $this->entry(RoleName::KoordinatorK3, 'k3.input.fire-alarm.store', ['rows' => [['lokasi' => 'Ruang panel', 'kondisi' => 'Baik']]], 'rows.0.foto_eviden'),
            EvidenceInput::K3Hydrant => $this->entry(RoleName::KoordinatorK3, 'k3.input.hydrant.store', ['rows' => [['lokasi' => 'Tangki BBM', 'hose' => 'Baik']]], 'rows.0.foto'),
            EvidenceInput::K3Program5s5r => $this->entry(RoleName::KoordinatorK3, 'k3.input.program-5s5r.store', ['rows' => [['keterangan' => 'Rapi'] + K3Program5s5r::blankRow(1, 'Pagi', 'ringkas')]], 'evidence.1_Pagi'),

            EvidenceInput::LogistikPatrol => $this->entry(RoleName::KoordinatorLogistik, 'logistik.input.sheet.store', ['rows' => [['nama' => 'APAR', 'days' => ['3' => 'T']]]], 'evidence_files.0', ['jadwal' => 'patrol-check']),
            EvidenceInput::LogistikChecklist => $this->entry(RoleName::KoordinatorLogistik, 'logistik.input.sheet.store', ['rows' => [['section' => 'ringkas', 'nama' => 'Area gudang', 'days' => ['3' => 'D']]]], 'evidence_files.0', ['jadwal' => 'inspeksi-5s5r']),

            EvidenceInput::PdmPatrolCheck => $this->entry(RoleName::KoordinatorPdm, 'pdm.input.forms.store', ['rows' => ['checklist' => [['area' => 'Generator', 'item' => 'Getaran', 'tidak' => '1', 'temuan' => 'Tinggi']]]], 'uploads.eviden_foto', ['form' => 'patrol-check-pdm']),
            EvidenceInput::PdmChecklistPatrol => $this->entry(RoleName::KoordinatorPdm, 'pdm.input.forms.store', ['rows' => ['turbin' => [['item' => 'Bearing', 'status' => 'OK']]]], 'uploads.eviden', ['form' => 'checklist-patrol-check']),
            EvidenceInput::PdmChecklist5s5r => $this->entry(RoleName::KoordinatorPdm, 'pdm.input.forms.store', ['rows' => ['ringkas' => [['item' => 'Area bersih', 'standar' => '1']]]], 'uploads.eviden_foto', ['form' => 'checklist-5s5r']),
            EvidenceInput::PdmKualitasPelumas => $this->lubeQuality(),
            EvidenceInput::PdmLaporanKegiatan => $this->entry(RoleName::KoordinatorPdm, 'pdm.input.laporan-kegiatan.store', $kegiatan, 'entries.0.photos'),

            EvidenceInput::UpKendariDokumentasiUkur => $this->formulirUpKendari(),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int|string, mixed>  $parameters
     * @return array{User, string, array<string, mixed>, string}
     */
    private function entry(RoleName $role, string $route, array $data, string $error, array $parameters = []): array
    {
        return [$this->userWithRole($role, $this->unit), route($route, $parameters), $data + $this->period(), $error];
    }

    /** @return array{unit_id: int, month: int, year: int} */
    private function period(): array
    {
        return ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
    }

    /** @return array<string, mixed> */
    private function patrolPemeliharaan(string $status): array
    {
        return ['machine_id' => $this->machine->id, 'rows' => [['section' => 'fuel', 'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d4' => $status]]]]];
    }

    /** @return array{User, string, array<string, mixed>, string} the formulir as its page fills it in */
    private function lubeQuality(): array
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-08-10'];
        $form = $this->actingAs($user)->get(route('pdm.formulir.lube-quality.index', $query))->assertOk()->inertiaProps('form');

        return [$user, route('pdm.formulir.lube-quality.store'), [...$query, ...$form], 'photo'];
    }

    /** @return array{User, string, array<string, mixed>, string} */
    private function formulirUpKendari(): array
    {
        $up = Unit::factory()->create(['code' => 'UP-KENDARI', 'type' => 'up', 'service_unit_id' => null, 'is_active' => true]);
        $formulir = array_key_first(UpKendariFormulir::FORMS);
        $column = UpKendariFormulir::FORMS[$formulir]['columns'][0]['key'];

        return [
            $this->userWithRole(RoleName::OfficerCbmPdmUp, $up),
            route('up-kendari.formulir.sheet.store', $formulir),
            ['site_unit_id' => $this->unit->id, 'measured_at' => '2026-08-10', 'values' => [UpKendariFormulir::measuredRows($formulir)[0] => [$column => '77,5']], 'analisa' => 'Baik'],
            'new_photos',
        ];
    }
}
