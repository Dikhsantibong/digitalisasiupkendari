<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\HarJadwalP0P5;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Akses 2 — Pengusahaan: Laporan Kegiatan Pemeliharaan Mesin and Listrik &
 * Kontrol Pembangkit (FMKD-314-10.3.3-A3).
 */
class LaporanKegiatanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    public function test_the_team_leader_and_staf_open_both_reports(): void
    {
        $unit = Unit::factory()->create();
        Machine::factory()->forUnit($unit)->create(['name' => 'MAK#1']);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id]);
        HarLaporanKegiatan::factory()->listrik()->create(['unit_id' => $unit->id]);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'month' => 9]);

        foreach ([
            RoleName::TeamLeaderPemeliharaan,
            RoleName::StafPemeliharaan,
            RoleName::KoordinatorPemeliharaan,
            RoleName::Harmes,
            RoleName::Harlist,
        ] as $role) {
            $user = $this->userWithRole($role, $unit);
            $this->actingAs($user)
                ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('pengusahaan/har/laporan-kegiatan/index')
                    ->has('reports.mesin', 1)
                    ->has('reports.listrik', 1)
                    ->where('reports.mesin.0.groups.0.judul', 'PREVENTIV MAINTENANCE P2')
                    ->where('machines', ['MAK#1'])
                    ->where('document.number', 'FMKD-314-10.3.3-A3')
                    ->where('can_write', true));

            $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
                'unit_id' => $unit->id,
                'month' => 8,
                'year' => 2026,
                'category' => 'mesin',
                'entries' => [[
                    'activity_date' => '2026-08-04',
                    'groups' => [[
                        'mesin' => 'MAK#1',
                        'judul' => 'PREVENTIV MAINTENANCE P2',
                        'jenis_har' => 'P2',
                        'uraian' => ['Pemeriksaan rutin'],
                    ]],
                    'new_photos' => [UploadedFile::fake()->image('eviden.jpg')],
                ]],
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
    }

    public function test_harmes_harlist_and_koordinator_see_only_their_own_pembangkit_while_the_tl_sees_the_ul(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $poasia = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $containerized = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        Machine::factory()->forUnit($poasia)->create(['name' => 'MIRRLEES #1']);
        Machine::factory()->forUnit($containerized)->create(['name' => 'CUMMINS #1']);
        HarLaporanKegiatan::factory()->create(['unit_id' => $poasia->id, 'source_unit_id' => $poasia->id, 'groups' => [['mesin' => 'MIRRLEES #1', 'judul' => 'POASIA', 'jenis_har' => 'P1', 'uraian' => []]]]);
        HarLaporanKegiatan::factory()->create(['unit_id' => $poasia->id, 'source_unit_id' => $containerized->id, 'groups' => [['mesin' => 'CUMMINS #1', 'judul' => 'CONTAINERIZED', 'jenis_har' => 'P1', 'uraian' => []]]]);
        // An entry whose pembangkit is unknown is seen by the TL only.
        HarLaporanKegiatan::factory()->create(['unit_id' => $poasia->id, 'source_unit_id' => null, 'groups' => [['mesin' => 'UMUM', 'judul' => 'TANPA UNIT', 'jenis_har' => 'K', 'uraian' => []]]]);
        $target = ['unit_id' => $poasia->id, 'month' => 8, 'year' => 2026];

        // The TL: the whole UL, every machine.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $poasia))
            ->get(route('har.pengusahaan.laporan-kegiatan.index', $target))->assertOk()
            ->assertInertia(fn ($page) => $page->has('reports.mesin', 3)->where('machines', ['MIRRLEES #1', 'CUMMINS #1'])->where('scope_units', null));

        foreach ([RoleName::KoordinatorPemeliharaan, RoleName::Harmes, RoleName::Harlist] as $role) {
            $this->actingAs($this->userWithRole($role, $containerized))
                ->get(route('har.pengusahaan.laporan-kegiatan.index', $target))->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->has('reports.mesin', 1)
                    ->where('reports.mesin.0.groups.0.judul', 'CONTAINERIZED')
                    ->where('machines', ['CUMMINS #1'])
                    ->where('scope_units', ['PLTD Poasia Containerized']));
        }

        $harmes = $this->userWithRole(RoleName::Harmes, $containerized);
        $entry = fn (string $mesin, string $judul, ?int $id = null): array => ['id' => $id, 'activity_date' => '2026-08-05', 'groups' => [['mesin' => $mesin, 'judul' => $judul, 'jenis_har' => 'P1', 'uraian' => ['Cek']]], 'new_photos' => [UploadedFile::fake()->image('eviden.jpg')]];

        // Another pembangkit's machine cannot be picked.
        $this->actingAs($harmes)->post(route('har.pengusahaan.laporan-kegiatan.store'), $target + ['category' => 'mesin', 'entries' => [$entry('MIRRLEES #1', 'SALAH UNIT')]])
            ->assertSessionHasErrors('entries.0.groups.0.mesin');

        // Saving replaces only their own pembangkit's entries.
        $this->actingAs($harmes)->post(route('har.pengusahaan.laporan-kegiatan.store'), $target + ['category' => 'mesin', 'entries' => [$entry('CUMMINS #1', 'CONTAINERIZED BARU'), $entry('UMUM', 'UMUM CONTAINERIZED')]])
            ->assertSessionHasNoErrors();

        $saved = HarLaporanKegiatan::query()->where('month', 8)->get();
        $this->assertSame(
            ['CONTAINERIZED BARU' => $containerized->id, 'POASIA' => $poasia->id, 'TANPA UNIT' => null, 'UMUM CONTAINERIZED' => $containerized->id],
            $saved->mapWithKeys(fn (HarLaporanKegiatan $e): array => [$e->groups[0]['judul'] => $e->source_unit_id])->sortKeys()->all(),
        );

        // The TL's save keeps each entry's pembangkit (by id) and finds it from the machine for a new one.
        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $poasia);
        $this->actingAs($tl)->post(route('har.pengusahaan.laporan-kegiatan.store'), $target + ['category' => 'mesin', 'entries' => [
            ...$saved->map(fn (HarLaporanKegiatan $e): array => $entry($e->groups[0]['mesin'], $e->groups[0]['judul'], $e->id))->all(),
            $entry('MIRRLEES #1', 'POASIA BARU'),
        ]])->assertSessionHasNoErrors();

        $this->assertSame(
            ['CONTAINERIZED BARU' => $containerized->id, 'POASIA' => $poasia->id, 'POASIA BARU' => $poasia->id, 'TANPA UNIT' => null, 'UMUM CONTAINERIZED' => $containerized->id],
            HarLaporanKegiatan::query()->where('month', 8)->get()->mapWithKeys(fn (HarLaporanKegiatan $e): array => [$e->groups[0]['judul'] => $e->source_unit_id])->sortKeys()->all(),
        );
    }

    public function test_akses_1_and_other_divisions_are_forbidden(): void
    {
        $unit = Unit::factory()->create();

        foreach ([RoleName::ProjectLeaderOperasi, RoleName::StafOperasi, RoleName::Operator] as $role) {
            $user = $this->userWithRole($role, $unit);
            $this->actingAs($user)->get(route('har.pengusahaan.laporan-kegiatan.index'))->assertForbidden();
            $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), [])->assertForbidden();
        }
    }

    public function test_saving_replaces_the_report_of_the_month_and_keeps_the_other_report(): void
    {
        $unit = Unit::factory()->create();
        $staf = $this->userWithRole(RoleName::StafPemeliharaan, $unit);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'category' => 'listrik']);
        HarLaporanKegiatan::factory()->count(2)->create(['unit_id' => $unit->id, 'category' => 'mesin']);

        $this->actingAs($staf)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'category' => 'mesin',
            'entries' => [
                [
                    'activity_date' => '2026-08-04',
                    'groups' => [[
                        'mesin' => 'MAK#3',
                        'judul' => 'PREVENTIV MAINTENANCE P2',
                        'jenis_har' => 'PREVENTIV',
                        'uraian' => ['Pengecekan tekanan kompresi semua cyl.head', '', '  Hydrotes dan prelube  '],
                    ]],
                    'hasil_pekerjaan' => 'Baik',
                    'material_nama' => 'Kaos tangan, majun, rinso',
                    'jumlah' => '1 psg, 0,2 kg, 3 bh',
                    'no_wo_spki' => "WO13410\nWO13411",
                    'new_photos' => [UploadedFile::fake()->image('eviden.jpg')],
                ],
                [
                    'activity_date' => '2026-07-23',
                    'groups' => [
                        ['mesin' => 'MAK#3', 'judul' => '', 'jenis_har' => 'P2', 'uraian' => ['Pembersihan casing generator']],
                        ['mesin' => 'MAK#5', 'judul' => '', 'jenis_har' => 'K', 'uraian' => ['Benahi gangguan Kvar hunting']],
                    ],
                    'new_photos' => [UploadedFile::fake()->image('eviden.jpg')],
                ],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $mesin = HarLaporanKegiatan::query()->where('unit_id', $unit->id)->where('category', 'mesin')->orderBy('sort_order')->get();
        $this->assertCount(2, $mesin);
        $this->assertSame(['Pengecekan tekanan kompresi semua cyl.head', 'Hydrotes dan prelube'], $mesin[0]->groups[0]['uraian']);
        $this->assertSame("WO13410\nWO13411", $mesin[0]->no_wo_spki);
        $this->assertSame('2026-07-23', $mesin[1]->activity_date->format('Y-m-d'));
        $this->assertCount(2, $mesin[1]->groups);
        $this->assertNull($mesin[1]->hasil_pekerjaan);
        $this->assertSame(1, HarLaporanKegiatan::query()->where('category', 'listrik')->count());
    }

    /** User, 2026-12-23: Jenis HAR P0 - P5 of an entry = realisasi in the Jadwal P0 - P5. */
    /** Results moved from the Log Kegiatan are sentences, their materials a line each; opening and saving one keeps both. */
    public function test_a_long_result_and_a_line_per_material_survive_a_save(): void
    {
        $unit = Unit::factory()->create();
        $staf = $this->userWithRole(RoleName::StafPemeliharaan, $unit);
        $result = str_pad('Pemeliharaan rutin P2: penggantian filter oli, filter BBM dan pengecekan pendingin selesai', 255, '.');
        $entry = HarLaporanKegiatan::factory()->create([
            'unit_id' => $unit->id,
            'hasil_pekerjaan' => $result,
            'material_nama' => "Filter oli\nFilter BBM",
            'jumlah' => "2 bh\n1 bh",
        ]);
        $period = ['unit_id' => $unit->id, 'month' => $entry->month, 'year' => $entry->year];

        $shown = $this->actingAs($staf)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', $period))
            ->assertOk()
            ->viewData('page')['props']['reports']['mesin'];

        $this->post(route('har.pengusahaan.laporan-kegiatan.store'), [...$period, 'category' => 'mesin', 'entries' => $shown])
            ->assertSessionHasNoErrors();

        $saved = HarLaporanKegiatan::query()->where('unit_id', $unit->id)->sole();
        $this->assertSame($result, $saved->hasil_pekerjaan);
        $this->assertSame("Filter oli\nFilter BBM", $saved->material_nama);
        $this->assertSame("2 bh\n1 bh", $saved->jumlah);
    }

    public function test_a_picked_p1_to_p5_becomes_the_realisasi_of_the_jadwal_p0_p5(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $mak = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #1', 'is_active' => true]);
        $other = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #2', 'is_active' => true]);
        $jadwal = HarJadwalP0P5::query()->create([
            'unit_id' => $unit->id, 'machine_id' => $mak->id, 'year' => 2026, 'month' => 8,
            'rencana' => ['4' => 'P1'], 'realisasi' => ['9' => 'P2'], 'durasi' => ['9' => '3'], 'keterangan' => 'Catatan',
        ]);
        // The TL's own edits on Rencana & Realisasi Pemeliharaan.
        $sheet = fn (string $plan) => MaintenanceSchedule::query()->where('engine_id', $mak->id)->where('scope', 'har')->where('plan_type', $plan)->sole();
        $sheet('rencana')->update(['schedule_data' => ['22' => 'P3']]);
        $sheet('realisasi')->update(['schedule_data' => ['8' => 'P0']]);

        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);
        $entry = fn (string $date, string $mesin, string $jenis): array => ['activity_date' => $date, 'groups' => [['mesin' => $mesin, 'judul' => '', 'jenis_har' => $jenis, 'uraian' => ['Cek']]], 'new_photos' => [UploadedFile::fake()->image('eviden.jpg')]];
        $save = fn (array $entries, string $category = 'mesin') => $this->actingAs($tl)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'category' => $category, 'entries' => $entries,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $realisasi = fn (Machine $machine, int $month = 8): array => HarJadwalP0P5::query()->where('machine_id', $machine->id)->where('month', $month)->first()?->realisasi ?? [];

        // Recorded per machine and tanggal, also a tanggal in the previous month; other jenis and UMUM are not.
        $save([
            $entry('2026-08-04', 'MAK #1', 'P1'),
            $entry('2026-08-09', 'MAK #1', 'P3'),
            $entry('2026-07-31', 'MAK #2', 'P5'),
            $entry('2026-08-05', 'MAK #1', 'PREVENTIV'),
            $entry('2026-08-06', 'UMUM', 'P1'),
        ]);
        $this->assertEquals(['4' => 'P1', '9' => 'P2'], $realisasi($mak), 'A code already typed on the jadwal is kept.');
        $this->assertEquals(['31' => 'P5'], $realisasi($other, 7));
        $this->assertSame(['4' => 'P1'], $jadwal->fresh()->rencana);
        $this->assertSame(['9' => '3'], $jadwal->fresh()->durasi);
        $this->assertSame('Catatan', $jadwal->fresh()->keterangan);
        // The TL's sheets get the new cell only; their other edits stay.
        $this->assertEquals(['4' => 'P1', '8' => 'P0', '9' => 'P3'], $sheet('realisasi')->schedule_data);
        $this->assertSame(['22' => 'P3'], $sheet('rencana')->schedule_data);

        // The jadwal page shows it as REAL.
        $this->actingAs($tl)->get(route('har.jadwal.p0-p5.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->where('rows.0.realisasi.4', 'P1'));

        // Cleared by hand on the jadwal: saving the report with the entry unchanged does not fill it again.
        $jadwal->fresh()->update(['realisasi' => ['9' => 'P2']]);
        $save([$entry('2026-08-04', 'MAK #1', 'P1')]);
        $this->assertEquals(['9' => 'P2'], $realisasi($mak));

        // Picking another code or machine moves the realisasi; removing the entry removes it.
        $save([$entry('2026-08-04', 'MAK #1', 'P2'), $entry('2026-08-12', 'MAK #1', 'P1')]);
        $this->assertEquals(['4' => 'P2', '9' => 'P2', '12' => 'P1'], $realisasi($mak));
        $save([$entry('2026-08-12', 'MAK #2', 'P1')]);
        $this->assertEquals(['9' => 'P2'], $realisasi($mak));
        $this->assertEquals(['12' => 'P1'], $realisasi($other));

        // The Listrik report has the same machine & tanggal: removing one keeps the realisasi.
        $save([$entry('2026-08-12', 'MAK #2', 'P1')], 'listrik');
        $save([]);
        $this->assertEquals(['12' => 'P1'], $realisasi($other));
        $save([], 'listrik');
        $this->assertEquals([], $realisasi($other));
    }

    public function test_an_entry_needs_a_machine_group_and_a_known_category(): void
    {
        $unit = Unit::factory()->create();
        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);

        $this->actingAs($tl)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'category' => 'lainnya',
            'entries' => [['activity_date' => '2026-08-04', 'groups' => []]],
        ])->assertSessionHasErrors(['category', 'entries.0.groups']);

        $foreign = Unit::factory()->create();
        $this->actingAs($tl)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $foreign->id, 'month' => 8, 'year' => 2026, 'category' => 'mesin', 'entries' => [],
        ])->assertForbidden();
    }

    /**
     * Laporan Kegiatan Pemeliharaan belongs to Pemeliharaan only (user,
     * 2026-12-11): Koordinator PdM is refused and no longer holds the permission.
     */
    public function test_koordinator_pdm_no_longer_opens_laporan_kegiatan_pemeliharaan(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($pdm)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertForbidden();
        $this->actingAs($pdm)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'category' => 'mesin', 'entries' => [],
        ])->assertForbidden();

        $this->actingAs($pdm)
            ->get(route('pdm.input.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/index')
                ->where('auth.permissions', fn ($permissions): bool => ! collect($permissions)->contains('har.lapangan.laporan_kegiatan')));

        $this->actingAs($superAdmin)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_write', true));
    }

    /** Eviden foto per kegiatan (user, 2026-12-11): kept across saves, removed ones deleted. */
    public function test_each_kegiatan_keeps_its_eviden_photos(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026, 'category' => 'mesin'];
        $entry = fn (array $extra = []): array => [
            'activity_date' => '2026-12-09',
            'groups' => [['mesin' => 'MIRRLEES #1', 'judul' => 'CORRECTIVE MAINTENANCE', 'jenis_har' => '-', 'uraian' => ['Angkat liner B3 #1']]],
            'hasil_pekerjaan' => 'Baik',
            ...$extra,
        ];

        // Every kegiatan needs a foto eviden (user, 2026-12-28); nothing is stored without it.
        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [
            $entry(['new_photos' => [UploadedFile::fake()->image('a.jpg')]]),
            $entry(),
        ]])->assertSessionHasErrors(['entries.1.photos' => 'Foto eviden wajib diunggah: kegiatan no. 2 (CORRECTIVE MAINTENANCE).']);
        $this->assertSame(0, HarLaporanKegiatan::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [
            $entry(['new_photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]),
            $entry(['new_photos' => [UploadedFile::fake()->image('c.jpg')]]),
        ]])->assertSessionHasNoErrors();

        $photos = HarLaporanKegiatan::query()->orderBy('sort_order')->get()->map->photos->all();
        $this->assertCount(2, $photos[0]);
        $this->assertCount(1, $photos[1]);
        Storage::disk('public')->assertExists($photos[0]);

        $this->actingAs($user)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('reports.mesin.0.photos.0.path', $photos[0][0])
                ->where('reports.mesin.0.photos.0.url', Storage::disk('public')->url($photos[0][0]))
                ->has('reports.mesin.1.photos', 1));

        // Saving again keeps one photo, drops the other, and ignores a path that is not of this report.
        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [
            $entry(['photos' => [$photos[0][0], 'har-laporan-kegiatan/other.jpg']]),
        ]])->assertSessionHasNoErrors();

        $this->assertSame([$photos[0][0]], HarLaporanKegiatan::query()->sole()->photos);
        Storage::disk('public')->assertExists($photos[0][0]);
        Storage::disk('public')->assertMissing($photos[0][1]);

        // Saved without a photo before the rule: savable by its id, a copy of it is not.
        $old = HarLaporanKegiatan::query()->sole();
        $old->update(['photos' => null]);
        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [$entry(['id' => $old->id]), $entry()]])
            ->assertSessionHasErrors('entries.1.photos')->assertSessionDoesntHaveErrors('entries.0.photos');
        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [$entry(['id' => $old->id])]])
            ->assertSessionHasNoErrors();
    }

    public function test_an_eviden_photo_must_be_an_image(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);

        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $unit->id, 'month' => 12, 'year' => 2026, 'category' => 'mesin',
            'entries' => [[
                'groups' => [['mesin' => 'MAK#1', 'uraian' => ['x']]],
                'new_photos' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')],
            ]],
        ])->assertSessionHasErrors('entries.0.new_photos.0');

        $this->assertSame(0, HarLaporanKegiatan::query()->count());
    }
}
