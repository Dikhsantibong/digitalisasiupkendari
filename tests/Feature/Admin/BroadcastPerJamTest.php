<?php

namespace Tests\Feature\Admin;

use App\Enums\BroadcastStatus;
use App\Enums\MachineStatus;
use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\LogsheetParameter;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorOpname;
use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\MessageComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Data Engine per jam (user, 2026-12-25): a schedule per jam sends the
 * last whole hour of the Logsheet, one message per unit, in the format the user
 * gave.
 */
class BroadcastPerJamTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $kolaka;

    private Unit $wuaWua;

    private Machine $first;

    private Machine $second;

    protected function setUp(): void
    {
        parent::setUp();

        config(['wa_broadcast.delay_seconds' => 0, 'wa_broadcast.driver' => 'log']);
        $this->at('2026-12-25 14:30');

        $this->kolaka = Unit::factory()->create(['name' => 'PLTD Kolaka', 'is_active' => true]);
        $this->wuaWua = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $this->second = Machine::factory()->create(['unit_id' => $this->kolaka->id, 'name' => 'DAIHATSU #10', 'is_active' => true, 'capacity_kw' => 1000, 'daya_mampu_netto_kw' => 850]);
        $this->first = Machine::factory()->create([
            'unit_id' => $this->kolaka->id, 'name' => 'DAIHATSU #2', 'is_active' => true,
            'capacity_kw' => 0.52, 'daya_mampu_netto_kw' => 0.4, 'daya_mampu_pasok_kw' => 0.35,
        ]);
        Machine::factory()->create(['unit_id' => $this->wuaWua->id, 'name' => 'MAK #1', 'is_active' => true]);
        // Without an active mesin: never a message.
        Unit::factory()->create(['name' => 'Gudang', 'is_active' => true]);
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Makassar'));
    }

    /**
     * @param  array<string, float>  $values  parameter code => value
     */
    private function reading(Machine $machine, string $date, string $slot, array $values): void
    {
        $sheet = OperatorLogsheet::query()->where('engine_id', $machine->id)->whereDate('log_date', $date)->first()
            ?? OperatorLogsheet::factory()->create(['unit_id' => $machine->unit_id, 'engine_id' => $machine->id, 'log_date' => $date]);

        foreach ($values as $code => $value) {
            $parameter = LogsheetParameter::query()->where('code', $code)->first() ?? LogsheetParameter::factory()->create(['code' => $code]);
            $sheet->readings()->create(['time_slot' => $slot, 'parameter_id' => $parameter->id, 'value' => $value]);
        }
    }

    /**
     * @param  array<string, string>|null  $slots
     */
    private function mark(Machine $machine, string $date, MachineStatus $status, ?array $slots = null, ?string $note = null): void
    {
        OperatorLogsheet::query()->where('engine_id', $machine->id)->whereDate('log_date', $date)->first()?->delete();
        OperatorLogsheet::factory()->create([
            'unit_id' => $machine->unit_id, 'engine_id' => $machine->id, 'log_date' => $date,
            'machine_status' => $status, 'slot_statuses' => $slots, 'machine_status_note' => $note,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function hourly(array $attributes = []): BroadcastSchedule
    {
        $schedule = BroadcastSchedule::factory()->create([
            'broadcast_template_id' => BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->value('id'),
            'frequency' => 'per_jam', 'send_time' => '00:30', 'until_hour' => 23, 'data_day' => 'hari_ini', 'per_unit' => true,
            ...$attributes,
        ]);
        $schedule->targets()->sync([BroadcastTarget::factory()->create(['name' => 'C tech'])->id]);

        return $schedule;
    }

    private function compose(Unit $unit, string $date, string $slot): string
    {
        return app(MessageComposer::class)->compose(
            BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->sole(),
            new BroadcastContext(Carbon::parse($date), $unit, $slot),
        );
    }

    public function test_the_message_follows_the_format_of_the_user(): void
    {
        $this->mark($this->first, '2026-12-25', MachineStatus::Ops, ['01:00' => 'OPS']);
        $this->reading($this->first, '2026-12-25', '14:00', ['LOAD' => 300, 'KVAR' => 120.5, 'COS_PHI' => 0.95]);
        $this->reading($this->first, '2026-12-25', '13:00', ['LOAD' => 999]);
        $this->mark($this->second, '2026-12-24', MachineStatus::Rsh, ['01:00' => 'RSH'], 'Cadangan panas');
        $this->second->update(['daya_mampu_slo_kw' => 900]);

        $this->assertSame(<<<'TEXT'
            Assalamu Alaikum Wr.Wb
            *Laporan Data Engine PLN Nusantara Power*
            Unit Pembangkitan Kendari, 25 Desember 2026
            Pukul : 14.00 Wita


            *PLTD Kolaka*
            HOP: - hari
            - *DAIHATSU #2*:
              Daya Terpasang: 0.520 MW
              DMN: 0.400 MW
              DMN/SLO: -
              DMP: 0.350 MW
              Beban: 300 kW
              kVAR: 120.5
              Cos φ: 0.95
              Status: *OPS*
              Keterangan: -

            - *DAIHATSU #10*:
              Daya Terpasang: 1000 kW
              DMN: 850 kW
              DMN/SLO: 900 kW
              DMP: 850 kW
              Beban: - kW
              kVAR: -
              Cos φ: -
              Status: *RSH*
              Keterangan: Cadangan panas

            *Total Beban: 300,00 kW*
            *Cadangan Daya: 900,00 kW*


            Barakallahu Fikhum dan Terima Kasih
            TEXT, $this->compose($this->kolaka, '2026-12-25', '14:00'));
    }

    /** User (2026-12-29): the message is not so plain; a title they changed on the page stays theirs. */
    public function test_the_title_of_the_template_becomes_bold_unless_it_was_changed(): void
    {
        $template = BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->sole();
        $own = BroadcastTemplate::factory()->create(['body' => "Laporan Data Engine PLN Nusantara Power UL Kendari\n[[blok:data_engine]]"]);
        $migration = require database_path('migrations/2026_12_29_141546_bold_title_of_data_engine_broadcast_templates.php');

        $migration->down();
        $this->assertStringContainsString("Wr.Wb\nLaporan Data Engine PLN Nusantara Power\nUnit", $template->fresh()->body);
        $migration->up();
        $migration->up();
        $this->assertStringContainsString("Wr.Wb\n*Laporan Data Engine PLN Nusantara Power*\nUnit", $template->fresh()->body);
        $this->assertSame($own->body, $own->fresh()->body);
    }

    public function test_midnight_is_the_end_of_the_day_it_closes(): void
    {
        $this->mark($this->first, '2026-12-24', MachineStatus::Ops, ['01:00' => 'OPS']);
        $this->reading($this->first, '2026-12-24', '24:00', ['LOAD' => 310]);
        // A form that starts at 00:00 holds the same moment on the next day.
        $this->mark($this->second, '2026-12-24', MachineStatus::Ops, ['00:00' => 'OPS']);
        $this->reading($this->second, '2026-12-25', '00:00', ['LOAD' => 700]);

        $this->at('2026-12-25 00:30');
        $this->assertSame(['2026-12-24', '24:00'], [BroadcastContext::lastHour(Carbon::now('Asia/Makassar'))[0]->toDateString(), BroadcastContext::lastHour(Carbon::now('Asia/Makassar'))[1]]);

        $text = $this->compose($this->kolaka, '2026-12-24', '24:00');
        $this->assertStringContainsString("24 Desember 2026\nPukul : 24.00 Wita", $text);
        $this->assertStringContainsString('Beban: 310 kW', $text);
        $this->assertStringContainsString('Total Beban: 1.010,00 kW', $text);
    }

    public function test_an_hour_not_filled_in_is_said_and_unknown_figures_stay_open(): void
    {
        $this->mark($this->first, '2026-12-25', MachineStatus::Ops, ['01:00' => 'OPS']);
        $this->second->update(['daya_mampu_netto_kw' => null]);
        $this->mark($this->second, '2026-12-25', MachineStatus::Rsh);
        // Readings that are not the generator's own.
        $this->reading($this->first, '2026-12-25', '14:00', ['CBM_KVAR' => 5, 'KVARH_KWH' => 7]);

        $text = $this->compose($this->kolaka, '2026-12-25', '14:00');
        $this->assertStringContainsString('Keterangan: Logsheet pukul 14.00 belum diisi', $text);
        $this->assertStringNotContainsString('kVAR: 5', $text);
        $this->assertStringContainsString("DMN: -\n  DMN/SLO: -\n  DMP: -", $text);
        $this->assertStringContainsString("*Total Beban: 0,00 kW*\n*Cadangan Daya: - kW*", $text);
    }

    public function test_hop_is_the_stock_over_the_average_use_of_the_week(): void
    {
        $opname = fn (string $date, array $data) => OperatorOpname::factory()->create(['unit_id' => $this->kolaka->id, 'tanggal' => $date, 'jenis' => OpnameJenis::Bbm, 'data' => $data]);
        $opname('2026-12-10', ['fisik' => ['t1' => ['liter' => 99999]], 'administrasi' => ['m1' => ['awal' => 0, 'akhir' => 99999]]]);
        $opname('2026-12-23', ['fisik' => ['t1' => ['liter' => 50000]], 'administrasi' => ['m1' => ['awal' => 100, 'akhir' => 2100]]]);
        $opname('2026-12-24', ['fisik' => ['t1' => ['liter' => 20000]], 'administrasi' => ['t2' => ['liter' => 1000], 'm1' => ['awal' => 2100, 'akhir' => 6100]]]);

        $this->assertStringContainsString("*PLTD Kolaka*\nHOP: 7 hari", $this->compose($this->kolaka, '2026-12-25', '14:00'));
        $this->assertStringContainsString("*PLTD Wua-Wua*\nHOP: - hari", $this->compose($this->wuaWua, '2026-12-25', '14:00'));
    }

    public function test_a_schedule_per_jam_sends_one_message_per_unit_every_hour(): void
    {
        $schedule = $this->hourly();

        // Before its minute nothing goes out.
        $this->at('2026-12-25 14:29');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame(0, BroadcastLog::query()->count());

        $this->at('2026-12-25 14:30');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->at('2026-12-25 14:45');
        $this->artisan('broadcast:kirim')->assertSuccessful();

        $logs = BroadcastLog::query()->orderBy('id')->get();
        $this->assertSame([['PLTD Kolaka', '14:00', 'C tech'], ['PLTD Wua-Wua', '14:00', 'C tech']], $logs->map(fn (BroadcastLog $log): array => [$log->unit_name, $log->data_slot, $log->target_name])->all());
        $this->assertStringNotContainsString('PLTD Wua-Wua', $logs[0]->message);
        $this->assertSame('2026-12-25 14', $schedule->fresh()->last_run_hour);

        $this->at('2026-12-25 15:30');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame(2, BroadcastLog::query()->where('data_slot', '15:00')->count());

        // Hours missed while the server was off are not sent afterwards.
        $this->at('2026-12-25 19:40');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame(['14:00', '15:00', '19:00'], BroadcastLog::query()->distinct()->orderBy('data_slot')->pluck('data_slot')->all());

        $this->at('2026-12-26 00:30');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame('2026-12-25', BroadcastLog::query()->where('data_slot', '24:00')->firstOrFail()->data_date->toDateString());
    }

    public function test_the_window_and_the_chosen_units_are_kept(): void
    {
        $schedule = $this->hourly(['send_time' => '22:10', 'until_hour' => 2, 'unit_ids' => [$this->wuaWua->id]]);
        $due = function (string $time) use ($schedule): bool {
            return $schedule->isDue(Carbon::parse($time, 'Asia/Makassar'));
        };

        $this->assertSame([false, true, true, false, false], [$due('2026-12-25 21:30'), $due('2026-12-25 22:10'), $due('2026-12-26 02:59'), $due('2026-12-26 03:10'), $due('2026-12-25 23:05')]);

        $this->at('2026-12-25 22:10');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame(['PLTD Wua-Wua'], BroadcastLog::query()->pluck('unit_name')->all());

        // Without chosen units a destination with its own unit only gets that unit.
        BroadcastLog::query()->delete();
        $schedule->update(['unit_ids' => null]);
        $schedule->targets->first()->update(['unit_id' => $this->kolaka->id]);
        $this->at('2026-12-25 23:10');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame(['PLTD Kolaka'], BroadcastLog::query()->pluck('unit_name')->all());
    }

    /** User (2026-12-26): only PLTD Poasia, the unit of the destination, was sent instead of the units ticked on the schedule. */
    public function test_the_units_chosen_on_the_schedule_go_before_the_unit_of_the_destination(): void
    {
        $this->seedAccessControl();
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $poasia->id, 'is_active' => true]);
        $schedule = $this->hourly(['unit_ids' => [$poasia->id, $this->wuaWua->id, $this->kolaka->id]]);
        $schedule->targets->first()->update(['unit_id' => $poasia->id]);
        $sent = fn (): array => BroadcastLog::query()->where('status', BroadcastStatus::Sent)->orderBy('id')->pluck('unit_name')->all();

        // On its hour, every ticked unit once.
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame(['PLTD Kolaka', 'PLTD Poasia', 'PLTD Wua-Wua'], $sent());

        // Kirim sekarang the same; a unit not ticked stays out, also when it is the destination's.
        BroadcastLog::query()->delete();
        $schedule->update(['unit_ids' => [$this->wuaWua->id, $this->kolaka->id]]);
        $this->actingAs($admin)->post(route('admin.broadcast.schedules.run', $schedule))->assertRedirect();
        $this->assertSame(['PLTD Kolaka', 'PLTD Wua-Wua'], $sent());

        // One message instead of one per unit: the unit of the destination, whatever was ticked before.
        BroadcastLog::query()->delete();
        $schedule->update(['per_unit' => false]);
        $this->at('2026-12-25 15:30');
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $log = BroadcastLog::query()->sole();
        $this->assertNull($log->unit_name);
        $this->assertStringContainsString('PLTD Poasia', $log->message);
        $this->assertStringNotContainsString('PLTD Kolaka', $log->message);
    }

    public function test_the_admin_sets_a_schedule_per_jam(): void
    {
        $this->seedAccessControl();
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $target = BroadcastTarget::factory()->create();
        $payload = [
            'name' => 'Data engine', 'broadcast_template_id' => BroadcastTemplate::query()->value('id'), 'frequency' => 'per_jam', 'send_time' => '06:20',
            'until_hour' => 22, 'days' => [], 'data_day' => 'kemarin', 'per_unit' => true, 'unit_ids' => [$this->kolaka->id], 'target_ids' => [$target->id], 'is_active' => true,
        ];

        $this->actingAs($admin)->post(route('admin.broadcast.schedules.store'), [...$payload, 'frequency' => 'per_menit', 'until_hour' => 24, 'unit_ids' => [0]])
            ->assertSessionHasErrors(['frequency', 'until_hour', 'unit_ids.0']);
        $this->actingAs($admin)->post(route('admin.broadcast.schedules.store'), $payload)->assertSessionHasNoErrors();
        $schedule = BroadcastSchedule::query()->sole();
        $this->assertSame(['per_jam', '06:20', 22, 'hari_ini', true, [$this->kolaka->id]], [$schedule->frequency, $schedule->send_time, $schedule->until_hour, $schedule->data_day, $schedule->per_unit, $schedule->unit_ids]);

        $this->actingAs($admin)->get(route('admin.broadcast.index'))->assertInertia(fn ($page) => $page
            ->where('schedules.0.frequency', 'per_jam')
            ->where('schedules.0.unit_ids', [$this->kolaka->id])
            ->where('data_unit_ids', [$this->kolaka->id, $this->wuaWua->id])
            ->where('templates.0.name', 'Laporan Data Engine per Jam'));

        $this->actingAs($admin)->postJson(route('admin.broadcast.preview'), ['body' => '{tanggal_teks} {jam}', 'last_hour' => true])
            ->assertOk()->assertJsonPath('message', '25 Desember 2026 14.00');
        $this->actingAs($admin)->post(route('admin.broadcast.targets.store'), ['name' => 'C tech', 'type' => 'group', 'destination' => 'https://chat.whatsapp.com/abc', 'is_active' => true])
            ->assertSessionHasErrors(['destination' => 'Tautan undangan bukan ID grup. Masukkan nomor broadcast ke grup itu, lalu pilih grupnya dari tombol "Ambil daftar grup".']);
    }
}
