<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Http\Controllers\Har\LogbookMutasiController;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\HarLaporanKegiatan;
use App\Models\HarLembarRow;
use App\Models\HarLogbookMutasi;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\WorkOrder;
use App\Services\Har\HarLogbookAutoFill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LogbookMutasiTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Unit $unit, string $tanggal = '2026-08-31'): array
    {
        return [
            'unit_id' => $unit->id,
            'tanggal' => $tanggal,
            'absensi' => [
                ['nama' => 'Amirullah', 'jabatan' => 'Koord HAR', 'keterangan' => 'Hadir', 'paraf' => null],
                ['nama' => '', 'jabatan' => 'Mekanik', 'keterangan' => null, 'paraf' => null],
            ],
            'apd' => [['item' => 'HELM', 'keterangan' => 'Lengkap']],
            'rutin' => [['uraian' => 'PATROL CEK', 'keterangan' => 'Normal']],
            'non_rutin' => [['uraian' => 'Ganti filter oli mesin #2', 'keterangan' => 'Selesai']],
            'kondisi_k3' => [['uraian' => 'Ceceran oli di area mesin', 'keterangan' => 'Dibersihkan']],
        ];
    }

    public function test_the_page_prefills_staff_apd_and_routine_job_for_a_new_logbook(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Mekanik Satu', 'division' => 'pemeliharaan', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Operator Satu', 'division' => 'operasi', 'is_active' => true]);
        HarLogbookMutasi::query()->create([...$this->payload($unit, '2026-07-10'), 'year' => 2026, 'month' => 7]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit))
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/formulir/logbook-mutasi/index')
                ->has('logbooks', 0)
                ->where('logbook', null)
                ->has('template.absensi', 1)
                ->where('template.absensi.0.nama', 'Mekanik Satu')
                ->where('template.apd.0.item', 'HELM')
                ->where('template.rutin.0.uraian', 'PATROL CEK'),
            );
    }

    public function test_a_logbook_is_saved_once_per_date_and_blank_rows_are_dropped(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), $this->payload($unit))
            ->assertRedirect(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'tanggal' => '2026-08-31']))
            ->assertSessionHasNoErrors();

        $logbook = HarLogbookMutasi::query()->sole();
        $this->assertSame(8, $logbook->month);
        $this->assertCount(1, $logbook->absensi);
        $this->assertSame('Ganti filter oli mesin #2', $logbook->non_rutin[0]['uraian']);

        $payload = $this->payload($unit);
        $payload['non_rutin'] = [];
        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), $payload)->assertSessionHasNoErrors();

        $this->assertSame(1, HarLogbookMutasi::query()->count());
        $this->assertSame([], $logbook->fresh()->non_rutin);

        $this->actingAs($user)
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'tanggal' => '2026-08-31']))
            ->assertInertia(fn ($page) => $page->has('logbooks', 1)->where('logbook.tanggal', '2026-08-31'));
    }

    public function test_the_pdf_prints_every_section(): void
    {
        $unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Containerized Poasia 6 Site']);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), $this->payload($unit))->assertSessionHasNoErrors();
        $logbook = HarLogbookMutasi::query()->sole();

        [$view, $data] = app(LogbookMutasiController::class)->pdfView($unit, collect([$logbook]));
        $html = view($view, $data)->render();
        foreach (['LOGBOOK MUTASI HARIAN TIM PEMELIHARAAN', 'SENIN, 31 AGUSTUS 2026', 'A. ABSENSI', 'Amirullah', 'B. KESIAPAN APD', 'C. JOB HARIAN RUTIN', 'PATROL CEK', 'D. JOB HARIAN NON RUTIN', 'Ganti filter oli mesin #2'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // Unsafe Action & Condition is recorded only in K3 (user, 2026-11-25).
        $this->assertStringNotContainsString('KONDISI K3', $html);
        $this->assertStringNotContainsString('Ceceran oli di area mesin', $html);

        $this->actingAs($user)->get(route('har.formulir.logbook-mutasi.pdf', $logbook))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_kondisi_k3_section_is_gone_and_old_data_is_kept(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $old = HarLogbookMutasi::query()->create([...$this->payload($unit), 'year' => 2026, 'month' => 8]);

        $this->actingAs($user)
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'tanggal' => '2026-08-31']))
            ->assertInertia(fn ($page) => $page->missing('logbook.kondisi_k3')->missing('template.kondisi_k3'));

        // A save without the section keeps the stored rows; a new logbook stores none.
        $payload = $this->payload($unit);
        unset($payload['kondisi_k3']);
        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('Ceceran oli di area mesin', $old->fresh()->kondisi_k3[0]['uraian']);

        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), $this->payload($unit, '2026-09-01'))->assertSessionHasNoErrors();
        $this->assertSame([], HarLogbookMutasi::query()->whereDate('tanggal', '2026-09-01')->sole()->kondisi_k3);
    }

    public function test_validation_and_unit_protection(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $other = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), ['unit_id' => $unit->id, 'tanggal' => '31-08-2026'])
            ->assertSessionHasErrors(['tanggal', 'absensi', 'apd', 'rutin']);
        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), $this->payload($other))->assertForbidden();

        $foreign = HarLogbookMutasi::query()->create([...$this->payload($other), 'year' => 2026, 'month' => 8]);
        $this->actingAs($user)->delete(route('har.formulir.logbook-mutasi.destroy', $foreign))->assertForbidden();
        $this->actingAs($user)->get(route('har.formulir.logbook-mutasi.pdf', $foreign))->assertForbidden();

        $own = HarLogbookMutasi::query()->create([...$this->payload($unit), 'year' => 2026, 'month' => 8]);
        $this->actingAs($user)->delete(route('har.formulir.logbook-mutasi.destroy', $own))->assertRedirect();
        $this->assertModelMissing($own);
    }

    public function test_manager_ul_can_view_but_not_save(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->forServiceUnit($serviceUnit)->create(['is_active' => true]);
        $manager = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);

        $this->actingAs($manager)
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_write', false));
        $this->actingAs($manager)->post(route('har.formulir.logbook-mutasi.store'), $this->payload($unit))->assertForbidden();
    }

    /**
     * A Patrol Check Pemeliharaan row of the unit for August 2026.
     *
     * @param  array<string, string>  $cells
     * @param  array<string, array<string, string>>|null  $findings
     */
    private function patrolRow(Unit $unit, Machine $machine, string $peralatan, array $cells, ?array $findings = null): HarLembarRow
    {
        return HarLembarRow::query()->create([
            'unit_id' => $unit->id, 'lembar' => 'patrol-check-pemeliharaan', 'year' => 2026, 'month' => 8,
            'subject' => (string) $machine->id, 'section' => 'fuel', 'sort_order' => 0,
            'fields' => ['peralatan' => $peralatan], 'cells' => ['main' => $cells], 'findings' => $findings,
        ]);
    }

    /**
     * Logbook terisi & tersimpan otomatis (user, 2026-12-16): the day's
     * Pemeliharaan inputs become the job rutin / non rutin of that date.
     */
    public function test_the_days_maintenance_inputs_fill_and_save_the_logbook(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MIRRLEES #1']);
        $staff = Employee::factory()->forUnit($unit)->create(['name' => 'Mekanik Satu', 'division' => 'pemeliharaan', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Mekanik Dua', 'division' => 'pemeliharaan', 'is_active' => true]);
        EmployeePresence::factory()->create(['unit_id' => $unit->id, 'employee_id' => $staff->id, 'work_date' => '2026-08-04', 'check_in_at' => Carbon::parse('2026-08-04 07:45', config('app.timezone'))]);
        $this->patrolRow($unit, $machine, 'PT Pump', ['d4' => 'T', 'd5' => 'N'], ['d4' => ['catatan' => 'Rembes', 'tindak_lanjut' => 'cm', 'eviden' => null]]);
        $this->patrolRow($unit, $machine, 'Fuel Line Pipe', ['d4' => 'N']);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-04']);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-05']);
        $order = WorkOrder::factory()->create(['unit_id' => $unit->id, 'wonum' => 'WO12345', 'description' => 'Ganti filter oli', 'engine_id' => $machine->id, 'report_date' => '2026-08-04 10:00']);

        $logbook = app(HarLogbookAutoFill::class)->sync($unit, Carbon::parse('2026-08-04'));

        $this->assertNotNull($logbook);
        $logbook = HarLogbookMutasi::query()->sole();
        $this->assertSame('2026-08-04', $logbook->tanggal->format('Y-m-d'));
        $this->assertSame(8, $logbook->month);
        $this->assertSame([
            'uraian' => 'Patrol Check Pemeliharaan MIRRLEES #1: 2 item diperiksa',
            'keterangan' => 'Tidak normal: PT Pump (CM): Rembes',
            'sumber' => "patrol-check:{$machine->id}",
        ], $logbook->rutin[0]);
        $this->assertCount(1, $logbook->rutin);
        $this->assertCount(2, $logbook->non_rutin);
        $this->assertSame('Laporan Kegiatan Mesin: PREVENTIV MAINTENANCE P2 MAK#3', $logbook->non_rutin[0]['uraian']);
        $this->assertSame('Baik', $logbook->non_rutin[0]['keterangan']);
        $this->assertSame('Work Order WO12345: Ganti filter oli (MIRRLEES #1)', $logbook->non_rutin[1]['uraian']);
        $this->assertSame("work-order:{$order->id}", $logbook->non_rutin[1]['sumber']);
        // Staff and APD of a new logbook; the one who did the absen masuk reads Hadir.
        $this->assertSame(['Mekanik Dua', 'Mekanik Satu'], array_column($logbook->absensi, 'nama'));
        $this->assertNull($logbook->absensi[0]['keterangan']);
        $this->assertSame('Hadir (masuk 07:45)', $logbook->absensi[1]['keterangan']);
        $this->assertSame('HELM', $logbook->apd[0]['item']);
    }

    public function test_a_resync_refreshes_pulled_rows_and_keeps_typed_rows(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #1']);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $row = $this->patrolRow($unit, $machine, 'PT Pump', ['d4' => 'N']);
        $kegiatan = HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-04']);
        $autoFill = app(HarLogbookAutoFill::class);
        $autoFill->sync($unit, Carbon::parse('2026-08-04'));

        // The team saves the logbook with its own rows next to the pulled ones (the "PATROL CEK" placeholder too).
        $logbook = HarLogbookMutasi::query()->sole();
        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-08-04',
            'absensi' => [['nama' => 'Amirullah', 'jabatan' => null, 'keterangan' => 'Hadir', 'paraf' => null]],
            'apd' => $logbook->apd,
            'rutin' => [...$logbook->rutin, ['uraian' => 'PATROL CEK', 'keterangan' => null], ['uraian' => 'Bersihkan workshop', 'keterangan' => 'Selesai']],
            'non_rutin' => $logbook->non_rutin,
        ])->assertSessionHasNoErrors();
        $this->assertSame("patrol-check:{$machine->id}", HarLogbookMutasi::query()->sole()->rutin[0]['sumber']);
        $this->assertArrayNotHasKey('sumber', HarLogbookMutasi::query()->sole()->rutin[2]);

        // Source changed / deleted: the pulled rows follow, the typed row stays.
        $row->update(['cells' => ['main' => ['d4' => 'T']]]);
        $kegiatan->delete();
        $autoFill->sync($unit, Carbon::parse('2026-08-04'));

        $logbook = HarLogbookMutasi::query()->sole();
        $this->assertSame(['Patrol Check Pemeliharaan MAK #1: 1 item diperiksa', 'Bersihkan workshop'], array_column($logbook->rutin, 'uraian'));
        $this->assertSame('Tidak normal: PT Pump', $logbook->rutin[0]['keterangan']);
        $this->assertSame([], $logbook->non_rutin);
        $this->assertSame('Amirullah', $logbook->absensi[0]['nama']);
    }

    public function test_no_logbook_is_created_on_a_day_without_activity(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->assertNull(app(HarLogbookAutoFill::class)->sync($unit, Carbon::parse('2026-08-04')));
        $this->assertSame(0, HarLogbookMutasi::query()->count());
    }

    public function test_opening_the_page_pulls_todays_inputs(): void
    {
        $this->travelTo(Carbon::parse('2026-08-04 15:00', config('app.timezone')));
        $unit = Unit::factory()->create(['is_active' => true]);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-04']);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-02']);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $this->actingAs($user)
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('logbooks', 1)->where('logbooks.0.tanggal', '2026-08-04')->where('logbooks.0.pekerjaan', 1));

        // An earlier date is pulled when it is opened; a future one never.
        $this->actingAs($user)
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'tanggal' => '2026-08-02']))
            ->assertInertia(fn ($page) => $page->has('logbooks', 2)->where('logbook.tanggal', '2026-08-02')->where('logbook.non_rutin.0.sumber', fn ($sumber) => str_starts_with($sumber, 'laporan-kegiatan:')));
        $this->actingAs($user)
            ->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'tanggal' => '2026-08-20']))
            ->assertInertia(fn ($page) => $page->has('logbooks', 2)->where('logbook', null));
    }

    public function test_the_scheduled_command_saves_today_and_yesterday(): void
    {
        $this->travelTo(Carbon::parse('2026-08-05 08:00', config('app.timezone')));
        $unit = Unit::factory()->create(['is_active' => true]);
        $inactive = Unit::factory()->create(['is_active' => false]);
        foreach (['2026-08-03', '2026-08-04', '2026-08-05'] as $day) {
            HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => $day]);
        }
        HarLaporanKegiatan::factory()->create(['unit_id' => $inactive->id, 'activity_date' => '2026-08-05']);

        $this->artisan('har:sync-logbook-mutasi')->assertSuccessful();
        $this->assertSame(['2026-08-04', '2026-08-05'], HarLogbookMutasi::query()->orderBy('tanggal')->get()->map(fn ($l) => $l->tanggal->format('Y-m-d'))->all());

        $this->artisan('har:sync-logbook-mutasi', ['--date' => '2026-08-05', '--days' => 3, '--unit' => $unit->id])->assertSuccessful();
        $this->assertSame(3, HarLogbookMutasi::query()->where('unit_id', $unit->id)->count());
        $this->assertSame(0, HarLogbookMutasi::query()->where('unit_id', $inactive->id)->count());
    }
}
