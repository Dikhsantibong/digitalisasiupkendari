<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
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
            RoleName::KoordinatorPdm,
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
                ]],
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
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
                ],
                [
                    'activity_date' => '2026-07-23',
                    'groups' => [
                        ['mesin' => 'MAK#3', 'judul' => '', 'jenis_har' => 'P2', 'uraian' => ['Pembersihan casing generator']],
                        ['mesin' => 'MAK#5', 'judul' => '', 'jenis_har' => 'K', 'uraian' => ['Benahi gangguan Kvar hunting']],
                    ],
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

    public function test_pdm_and_pemeliharaan_share_the_same_laporan_kegiatan_data(): void
    {
        $unit = Unit::factory()->create();
        $foreign = Unit::factory()->create();
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $tlHar = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);

        $this->actingAs($pdm)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'category' => 'mesin',
            'entries' => [[
                'activity_date' => '2026-08-12',
                'groups' => [[
                    'mesin' => 'MAK#2',
                    'judul' => 'PEMELIHARAAN P3',
                    'jenis_har' => 'P3',
                    'uraian' => ['Pengambilan sampel pelumas & vibrasi oleh tim PdM'],
                ]],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($tlHar)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('reports.mesin', 1)
                ->where('reports.mesin.0.groups.0.mesin', 'MAK#2')
                ->where('reports.mesin.0.groups.0.uraian.0', 'Pengambilan sampel pelumas & vibrasi oleh tim PdM'));

        $this->actingAs($pdm)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $foreign->id, 'month' => 8, 'year' => 2026, 'category' => 'mesin', 'entries' => [],
        ])->assertForbidden();
    }

    public function test_super_admin_and_koordinator_pdm_reach_laporan_kegiatan_from_pdm_input_hub(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($superAdmin)
            ->get(route('pdm.input.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/index')
                ->where('auth.isSuperAdmin', true));

        $this->actingAs($superAdmin)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/har/laporan-kegiatan/index')
                ->where('can_write', true));

        $this->actingAs($pdm)
            ->get(route('pdm.input.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/index')
                ->where('auth.permissions', fn ($permissions): bool => collect($permissions)->contains('har.lapangan.laporan_kegiatan')));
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

        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [
            $entry(['new_photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]),
            $entry(),
        ]])->assertSessionHasNoErrors();

        $photos = HarLaporanKegiatan::query()->orderBy('sort_order')->get()->map->photos->all();
        $this->assertCount(2, $photos[0]);
        $this->assertNull($photos[1]);
        Storage::disk('public')->assertExists($photos[0]);

        $this->actingAs($user)
            ->get(route('har.pengusahaan.laporan-kegiatan.index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('reports.mesin.0.photos.0.path', $photos[0][0])
                ->where('reports.mesin.0.photos.0.url', Storage::disk('public')->url($photos[0][0]))
                ->where('reports.mesin.1.photos', []));

        // Saving again keeps one photo, drops the other, and ignores a path that is not of this report.
        $this->actingAs($user)->post(route('har.pengusahaan.laporan-kegiatan.store'), $period + ['entries' => [
            $entry(['photos' => [$photos[0][0], 'har-laporan-kegiatan/other.jpg']]),
        ]])->assertSessionHasNoErrors();

        $this->assertSame([$photos[0][0]], HarLaporanKegiatan::query()->sole()->photos);
        Storage::disk('public')->assertExists($photos[0][0]);
        Storage::disk('public')->assertMissing($photos[0][1]);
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
