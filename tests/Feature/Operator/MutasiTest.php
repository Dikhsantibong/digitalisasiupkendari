<?php

namespace Tests\Feature\Operator;

use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Models\OperatorStartStop;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\MutasiAbnormalFindings;
use App\Services\Operator\MutasiFlmFindings;
use App\Support\JadwalPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Lembar Mutasi Operator: the shift handover sheet (one per unit + date +
 * shift), handed over and signed by one regu, accepted by the next.
 */
class MutasiTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        Storage::fake('public');
    }

    /** An ordinary operator (not the Leader Shift) of a regu on the unit. */
    private function member(Unit $unit, string $regu): User
    {
        $user = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->create(['user_id' => $user->id, 'unit_id' => $unit->id, 'regu' => $regu, 'is_shift_leader' => false, 'is_active' => true]);

        return $user;
    }

    /** The Leader Shift of a regu on the unit. */
    private function leader(Unit $unit, string $regu = 'D', ?string $signaturePath = null): User
    {
        $user = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->create([
            'user_id' => $user->id,
            'unit_id' => $unit->id,
            'regu' => $regu,
            'is_shift_leader' => true,
            'is_active' => true,
            'signature_path' => $signaturePath,
        ]);

        return $user;
    }

    public function test_the_status_mesin_of_the_logsheet_shows_on_the_lembar_mutasi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $fo = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin A']);
        $ops = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin B']);
        Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin C']); // no logsheet

        OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $fo->id, 'log_date' => '2026-09-09', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Fo, 'machine_status_note' => 'Trip']);
        OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $ops->id, 'log_date' => '2026-09-09', 'status' => LogsheetStatus::Draft]);

        $this->actingAs($this->leader($unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('logsheet_status.'.$fo->id.'.code', 'FO')
                ->where('logsheet_status.'.$fo->id.'.note', 'Trip')
                // A logsheet never marked is OPS; a machine without a logsheet has no status.
                ->where('logsheet_status.'.$ops->id.'.code', 'OPS')
                ->missing('logsheet_status.'.($ops->id + 1))
                // The sheet takes the logsheet's codes (user, 2026-12-11).
                ->where('mutasi.mesin.0.status', 'FO')
                ->where('mutasi.mesin.1.status', 'OPS')
                ->where('mutasi.mesin.2.status', null)
                ->where('options.status_mesin', ['OPS', 'RSH', 'FO', 'MO', 'PO', 'MB']));
    }

    public function test_the_status_mesin_follows_the_logsheet_status_at_the_end_of_the_shift(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin A']);
        // OPS from 07:00, FO at 13:10, RSH at 19:00; the next day MO from 03:00.
        OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $machine->id, 'log_date' => '2026-09-09', 'status' => LogsheetStatus::Draft,
            'machine_status' => MachineStatus::Rsh, 'slot_statuses' => ['07:00' => 'OPS', '13:10' => 'FO', '19:00' => 'RSH']]);
        OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $machine->id, 'log_date' => '2026-09-10', 'status' => LogsheetStatus::Draft,
            'machine_status' => MachineStatus::Mo, 'slot_statuses' => ['03:00' => 'MO']]);

        $status = fn (string $shift): ?string => $this->actingAs($this->leader($unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => $shift]))
            ->assertOk()->viewData('page')['props']['mutasi']['mesin'][0]['status'];

        $this->assertSame('FO', $status('pagi'));
        $this->assertSame('RSH', $status('sore'));
        $this->assertSame('MO', $status('malam'));
    }

    public function test_saving_takes_the_logsheet_status_and_maps_the_old_statuses(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $marked = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin A']);
        $free = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin B']);
        OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $marked->id, 'log_date' => '2026-09-09', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Po]);

        $this->actingAs($this->leader($unit))->post(route('operator.mutasi.store'), $this->payload($unit, ['mesin' => [
            // The logsheet wins over what is posted; a machine without a logsheet keeps its choice, old values mapped.
            ['machine_id' => $marked->id, 'nama' => 'MESIN A', 'status' => 'OPS'],
            ['machine_id' => $free->id, 'nama' => 'MESIN B', 'status' => 'standby'],
            ['machine_id' => null, 'nama' => 'MESIN C', 'status' => 'MB'],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame(['PO', 'RSH', 'MB'], array_column(OperatorMutasi::query()->sole()->mesin, 'status'));

        $this->actingAs($this->leader($unit))->post(route('operator.mutasi.store'), $this->payload($unit, ['mesin' => [
            ['machine_id' => null, 'nama' => 'MESIN C', 'status' => 'rusak'],
        ]]))->assertSessionHasErrors('mesin.0.status');
    }

    public function test_an_old_sheet_shows_its_statuses_as_logsheet_codes(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        OperatorMutasi::factory()->create([
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore',
            'mesin' => [
                ['machine_id' => null, 'nama' => 'A', 'pelumas' => null, 'status' => 'operasi'],
                ['machine_id' => null, 'nama' => 'B', 'pelumas' => null, 'status' => 'standby'],
                ['machine_id' => null, 'nama' => 'C', 'pelumas' => null, 'status' => 'gangguan'],
            ],
        ]);

        $this->actingAs($this->leader($unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertInertia(fn ($page) => $page
                ->where('mutasi.mesin.0.status', 'OPS')
                ->where('mutasi.mesin.1.status', 'RSH')
                ->where('mutasi.mesin.2.status', 'FO'));
    }

    /** Every operator fills the sheet, not only the Leader Shift (user, 2026-12-21). */
    public function test_every_operator_fills_the_sheet_not_only_the_leader_shift(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $member = $this->member($unit, 'D');

        $this->actingAs($member)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_write', true)->where('can_create', true)->where('can_receive', false)->where('leader_only', false));
        $this->actingAs($member)->post(route('operator.mutasi.store'), $this->payload($unit))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, OperatorMutasi::query()->count());

        // The Leader Shift still saves it; the Project Leader (manages the schedule) may too.
        $this->actingAs($this->leader($unit))->post(route('operator.mutasi.store'), $this->payload($unit))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertInertia(fn ($page) => $page->where('can_write', true)->where('leader_only', false));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Unit $unit, array $overrides = []): array
    {
        return array_merge([
            'unit_id' => $unit->id,
            'tanggal' => '2026-09-09',
            'shift' => 'sore',
            'mesin' => [
                // Level tangki BBM in cm, tambah pelumas in liters (user, 2026-11-24); tambah_bbm is the legacy column, kept as sent.
                ['machine_id' => null, 'nama' => 'CUMMINS #6', 'level_bbm' => '85.5', 'tambah_pelumas' => '12', 'tambah_bbm' => '1200', 'pelumas' => 'normal', 'status' => 'operasi'],
                ['machine_id' => null, 'nama' => 'CUMMINS #7', 'level_bbm' => '', 'tambah_bbm' => null, 'pelumas' => 'rendah', 'status' => 'standby'],
            ],
            'tangki' => [['nama' => '1', 'level_cm' => '120'], ['nama' => '', 'level_cm' => '']],
            'peralatan' => [['nama' => 'Radio HT', 'ada' => true, 'jumlah' => 1], ['nama' => '', 'ada' => false, 'jumlah' => null]],
            'kejadian' => [['jam' => '16:00', 'uraian' => 'Terima tugas dari shift B'], ['jam' => '17:37', 'uraian' => '  ']],
            'gangguan_mesin' => 'CM 7 kebocoran lube hose',
            'catatan' => '',
            'regu_penyerah' => 'D',
            'penyerah_nama' => 'Operator D',
        ], $overrides);
    }

    /**
     * User (2026-12-22): the phone picks the shift running now on its own and
     * marks it; before 08:00 WITA the night shift still belongs to yesterday.
     */
    public function test_the_page_opens_on_the_running_shift_and_names_it(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->member($unit, 'A');
        $open = fn (array $query = []) => $this->actingAs($user)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, ...$query]))->assertOk();

        $this->travelTo(Carbon::parse('2026-12-22 06:30', 'Asia/Makassar'));
        $open()->assertInertia(fn ($page) => $page
            ->where('filters.tanggal', '2026-12-21')
            ->where('filters.shift', 'malam')
            ->where('current_slot', ['tanggal' => '2026-12-21', 'shift' => 'malam']));

        $this->travelTo(Carbon::parse('2026-12-22 14:20', 'Asia/Makassar'));
        $open()->assertInertia(fn ($page) => $page
            ->where('filters.shift', 'pagi')
            ->where('current_slot', ['tanggal' => '2026-12-22', 'shift' => 'pagi']));

        // Another sheet opened on purpose keeps the running shift for the way back.
        $open(['tanggal' => '2026-12-20', 'shift' => 'sore'])->assertInertia(fn ($page) => $page
            ->where('filters.tanggal', '2026-12-20')
            ->where('filters.shift', 'sore')
            ->where('current_slot', ['tanggal' => '2026-12-22', 'shift' => 'pagi']));

        $this->travelTo(Carbon::parse('2026-12-22 21:59', 'Asia/Makassar'));
        $open()->assertInertia(fn ($page) => $page->where('current_slot', ['tanggal' => '2026-12-22', 'shift' => 'sore']));

        $this->travelTo(Carbon::parse('2026-12-22 22:00', 'Asia/Makassar'));
        $open()->assertInertia(fn ($page) => $page->where('current_slot', ['tanggal' => '2026-12-22', 'shift' => 'malam']));
    }

    public function test_a_new_sheet_starts_from_the_active_machines_and_the_previous_sheet(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Cummins #6']);
        Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => false]);
        OperatorMutasi::factory()->create([
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'pagi',
            'mesin' => [['machine_id' => $machine->id, 'nama' => 'CUMMINS #6', 'level_bbm' => null, 'tambah_bbm' => null, 'pelumas' => 'normal', 'status' => 'standby']],
            'peralatan' => [['nama' => 'Senter', 'ada' => true, 'jumlah' => 3]],
        ]);

        $this->actingAs($this->leader($unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operator/mutasi/index')
                ->where('mutasi.id', null)
                ->where('mutasi.status', 'baru')
                ->has('mutasi.mesin', 1)
                ->where('mutasi.mesin.0.nama', 'CUMMINS #6')
                ->where('mutasi.mesin.0.status', 'RSH')
                ->where('mutasi.peralatan.0', ['nama' => 'Senter', 'ada' => false, 'jumlah' => null])
                ->where('mutasi.carried_from', '09/09/2026 shift pagi')
                ->has('riwayat', 1)
                ->where('can_write', true)
                ->where('can_receive', false));
    }

    public function test_the_start_stop_of_the_shift_comes_from_start_stop_engine(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Cummins #6']);
        $record = fn (string $date, ?string $start, ?string $stop, string $cause = 'normal', ?string $note = null) => OperatorStartStop::query()->create([
            'unit_id' => $unit->id, 'engine_id' => $machine->id, 'tanggal' => $date, 'start_time' => $start, 'stop_time' => $stop, 'penyebab_stop' => $cause, 'keterangan' => $note,
        ]);
        $record('2026-09-09', '17:10', '21:30', 'gangguan', 'Overheat');   // sore
        $record('2026-09-09', '09:00', '12:00');                            // pagi
        $record('2026-09-09', '23:15', '02:40');                            // malam, stops after midnight
        $record('2026-09-08', '23:00', '01:00');                            // yesterday's malam

        $events = fn (string $shift) => $this->actingAs($this->leader($unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => $shift]))
            ->viewData('page')['props']['start_stop'];

        $this->assertSame(['17:10 Start Cummins #6', '21:30 Stop Cummins #6 — Gangguan: Overheat'], array_map(fn (array $e): string => $e['jam'].' '.$e['uraian'], $events('sore')));
        $this->assertSame(['09:00', '12:00'], array_column($events('pagi'), 'jam'));
        $this->assertSame(['23:15', '02:40'], array_column($events('malam'), 'jam'));

        // The saved sheet's PDF prints them.
        $this->actingAs($this->leader($unit))->post(route('operator.mutasi.store'), $this->payload($unit))->assertSessionHasNoErrors();
        $this->actingAs($this->leader($unit))->get(route('operator.mutasi.pdf', OperatorMutasi::query()->sole()))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_abnormal_patrol_check_findings_of_the_shift_are_handed_over(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $patrol = OperasiPatrolCheckMesin::query()->create(['unit_id' => $unit->id, 'nama_mesin' => 'MIRRLEES #1', 'year' => 2026, 'month' => 9]);
        $entry = fn (string $date, string $jam, array $items) => OperasiPatrolCheckEntry::query()->create([
            'patrol_check_mesin_id' => $patrol->id, 'tanggal' => $date, 'shift' => 'Shift B', 'jam' => $jam, 'operator_name' => 'Budi', 'items' => $items,
        ]);
        $tn = ['system' => 'FUEL SYSTEM', 'peralatan' => 'Fuel Line Pipe', 'status' => 'TN', 'catatan' => 'Rembes di sambungan'];
        $entry('2026-09-09', '17:30', [$tn, ['system' => 'FUEL SYSTEM', 'peralatan' => 'Fuel Daily Tank', 'status' => 'N', 'catatan' => '']]);
        $entry('2026-09-09', '09:00', [$tn]);               // pagi
        $entry('2026-09-10', '03:00', [$tn]);               // malam of the 9th

        $findings = fn (string $shift) => $this->actingAs($this->leader($unit))
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => $shift]))
            ->viewData('page')['props']['patrol_findings'];

        $sore = $findings('sore');
        $this->assertCount(1, $sore);
        $this->assertSame(['17:30', 'MIRRLEES #1', 'Fuel Line Pipe', 'Rembes di sambungan', 'Budi'], [$sore[0]['jam'], $sore[0]['mesin'], $sore[0]['peralatan'], $sore[0]['catatan'], $sore[0]['operator']]);
        $this->assertCount(1, $findings('pagi'));
        $this->assertSame(['03:00'], array_column($findings('malam'), 'jam'));
    }

    public function test_the_fuel_level_and_the_oil_top_up_are_numbers(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $mesin = fn (array $row): array => ['mesin' => [['machine_id' => null, 'nama' => 'CUMMINS #6', 'pelumas' => 'normal', 'status' => 'operasi', ...$row]]];

        // The ✓ mark is gone: only numbers (cm / liter).
        $this->actingAs($this->leader($unit))->post(route('operator.mutasi.store'), $this->payload($unit, $mesin(['level_bbm' => '✓'])))
            ->assertSessionHasErrors('mesin.0.level_bbm');
        $this->actingAs($this->leader($unit))->post(route('operator.mutasi.store'), $this->payload($unit, $mesin(['tambah_pelumas' => 'dua liter'])))
            ->assertSessionHasErrors('mesin.0.tambah_pelumas');
        $this->assertSame(0, OperatorMutasi::query()->count());
    }

    public function test_the_operator_saves_a_draft_and_empty_rows_are_dropped(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->leader($unit))
            ->post(route('operator.mutasi.store'), $this->payload($unit))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']));

        $mutasi = OperatorMutasi::query()->sole();
        $this->assertSame('2026-09-09', $mutasi->tanggal->toDateString());
        $this->assertCount(1, $mutasi->tangki);
        $this->assertCount(1, $mutasi->peralatan);
        $this->assertCount(1, $mutasi->kejadian);
        $this->assertNull($mutasi->mesin[1]['level_bbm']);
        $this->assertSame(['85.5', '12', '1200'], [$mutasi->mesin[0]['level_bbm'], $mutasi->mesin[0]['tambah_pelumas'], $mutasi->mesin[0]['tambah_bbm']]);
        $this->assertNull($mutasi->diserahkan_at);

        // Saving again updates the same sheet.
        $this->post(route('operator.mutasi.store'), $this->payload($unit, ['catatan' => 'Update']))->assertSessionHasNoErrors();
        $this->assertSame(1, OperatorMutasi::query()->count());
        $this->assertSame('Update', $mutasi->fresh()->catatan);
    }

    public function test_handing_over_generates_verifiable_qr_signatures_and_notifies_receiving_leaders(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        // Even without a hand-drawn profile signature image, QR barcode signatures are generated automatically.
        $leaderD = $this->leader($unit, 'D');
        $leaderA = $this->leader($unit, 'A');

        // Without regu on user or payload, handing over still requires regu_penyerah.
        $projectLeader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        $this->actingAs($projectLeader)->post(route('operator.mutasi.store'), $this->payload($unit, ['serahkan' => true, 'regu_penyerah' => null]))->assertSessionHasErrors('regu_penyerah');
        $this->assertSame(0, OperatorMutasi::query()->count());

        // Leader D hands over with one click: verifiable QR barcode generated for Regu Penyerah.
        $this->actingAs($leaderD)->post(route('operator.mutasi.store'), $this->payload($unit, ['serahkan' => true]))->assertSessionHasNoErrors();

        $mutasi = OperatorMutasi::query()->sole();
        $this->assertNotNull($mutasi->diserahkan_at);

        $propsAfterHandover = $this->actingAs($leaderD)
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertOk()
            ->viewData('page')['props']['mutasi'];

        $this->assertStringStartsWith('data:image/png;base64,', (string) $propsAfterHandover['paraf_penyerah_url']);
        $this->assertStringContainsString('/verifikasi-ttd/ms'.$mutasi->id.'/', (string) $propsAfterHandover['verify_penyerah_url']);
        $this->assertNull($propsAfterHandover['paraf_penerima_url']);
        $this->assertNull($propsAfterHandover['verify_penerima_url']);

        // Unauthenticated scan validates the penyerah signature; tampered token returns invalid.
        auth()->logout();
        $this->get((string) $propsAfterHandover['verify_penyerah_url'])
            ->assertOk()
            ->assertSee('SAH &amp; TERVERIFIKASI', false)
            ->assertSee('Lembar Mutasi Operator')
            ->assertSee('Operator D')
            ->assertSee('Regu Penyerah')
            ->assertSee($unit->name);

        $tampered = preg_replace('/\/[a-f0-9]+$/', '/0000000000000000', (string) $propsAfterHandover['verify_penyerah_url']);
        $this->get((string) $tampered)->assertOk()->assertSee('TIDAK VALID');

        // Leader A sees the pending handover in Persetujuan (ApprovalInbox) and receives a notification.
        $this->actingAs($leaderA)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('receives_mutasi', true)
                ->has('mutasi_handovers', 1)
                ->where('mutasi_handovers.0.id', $mutasi->id)
                ->where('mutasi_handovers.0.default_regu_penerima', 'A'));
        $this->assertSame(1, $leaderA->fresh()->unreadNotifications()->count());

        // Leader A accepts with one click: verifiable QR barcode generated for Regu Penerima.
        $this->actingAs($leaderA)->post(route('operator.mutasi.terima', $mutasi))->assertSessionHasNoErrors();

        $mutasi->refresh();
        $this->assertTrue($mutasi->isReceived());
        $this->assertSame('A', $mutasi->regu_penerima);
        $this->assertSame(1, $leaderD->fresh()->unreadNotifications()->count());

        $propsAfterAccept = $this->actingAs($leaderA)
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertOk()
            ->viewData('page')['props']['mutasi'];

        $this->assertStringStartsWith('data:image/png;base64,', (string) $propsAfterAccept['paraf_penerima_url']);
        $this->assertStringContainsString('/verifikasi-ttd/mt'.$mutasi->id.'/', (string) $propsAfterAccept['verify_penerima_url']);

        auth()->logout();
        $this->get((string) $propsAfterAccept['verify_penerima_url'])
            ->assertOk()
            ->assertSee('SAH &amp; TERVERIFIKASI', false)
            ->assertSee('Regu Penerima')
            ->assertSee('Diterima &amp; Terkunci', false)
            ->assertSee('Operator D');
    }

    public function test_the_next_regu_accepts_and_the_sheet_locks(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $mutasi = OperatorMutasi::factory()->create(['unit_id' => $unit->id, 'diserahkan_at' => now(), 'regu_penyerah' => 'D']);
        $operator = $this->leader($unit);

        $this->actingAs($operator)->post(route('operator.mutasi.terima', $mutasi), ['regu_penerima' => 'D'])->assertSessionHasErrors('regu_penerima');
        $this->actingAs($operator)->post(route('operator.mutasi.terima', $mutasi), ['regu_penerima' => 'A', 'penerima_nama' => 'Operator A'])->assertSessionHasNoErrors();

        $mutasi->refresh();
        $this->assertTrue($mutasi->isReceived());
        $this->assertSame('A', $mutasi->regu_penerima);

        $this->actingAs($operator)
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertInertia(fn ($page) => $page->where('mutasi.status', 'diterima')->where('can_write', false)->where('can_receive', false));

        $this->actingAs($operator)->post(route('operator.mutasi.store'), $this->payload($unit))->assertSessionHasErrors('shift');
        $this->actingAs($operator)->post(route('operator.mutasi.terima', $mutasi), ['regu_penerima' => 'B'])->assertSessionHasErrors('regu_penerima');
    }

    public function test_a_sheet_not_handed_over_cannot_be_accepted(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $mutasi = OperatorMutasi::factory()->create(['unit_id' => $unit->id]);

        $this->actingAs($this->leader($unit))
            ->post(route('operator.mutasi.terima', $mutasi), ['regu_penerima' => 'A'])
            ->assertSessionHasErrors('regu_penerima');
    }

    public function test_viewers_cannot_write_and_other_roles_and_units_are_forbidden(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->forServiceUnit($serviceUnit)->create(['is_active' => true]);
        $foreign = OperatorMutasi::factory()->create(['diserahkan_at' => now()]);

        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);
        $this->actingAs($tl)->get(route('operator.mutasi.index', ['unit_id' => $unit->id]))->assertOk()->assertInertia(fn ($page) => $page->where('can_write', false));
        $this->actingAs($tl)->post(route('operator.mutasi.store'), $this->payload($unit))->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::ManagerUl, $serviceUnit))->get(route('operator.mutasi.index', ['unit_id' => $unit->id]))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::SiteLeader, $unit))->get(route('operator.mutasi.index'))->assertForbidden();

        $operator = $this->leader($unit);
        $this->actingAs($operator)->post(route('operator.mutasi.terima', $foreign), ['regu_penerima' => 'A'])->assertForbidden();
        $this->actingAs($operator)->get(route('operator.mutasi.pdf', $foreign))->assertForbidden();
        $this->actingAs($operator)->get(route('operator.mutasi.preview', $foreign))->assertForbidden();
    }

    public function test_the_pdf_and_preview_page_follow_the_paper_form(): void
    {
        $unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
        $mutasi = OperatorMutasi::factory()->received()->create(['unit_id' => $unit->id, 'diserahkan_at' => now()]);

        $html = view('operator.mutasi-pdf', [
            'unit' => $unit, 'mutasi' => $mutasi, 'shifts' => OperatorMutasi::SHIFTS, 'hariTanggal' => 'Rabu, 9 September 2026',
            'parafPenyerah' => self::PNG, 'parafPenerima' => null, 'logoLeft' => null, 'logoRight' => null,
        ])->render();

        $this->assertStringContainsString('LEMBAR MUTASI OPERATOR PLTD POASIA', $html);
        $this->assertStringContainsString('Tangki BBM', $html);
        $this->assertStringNotContainsString('Tangki Bulanan', $html);
        $this->assertStringContainsString('CUMMINS #6', $html);
        $this->assertStringContainsString('Radio HT', $html);
        $this->assertStringContainsString('Terima tugas dari shift B', $html);
        $this->assertStringContainsString('CM 7 kebocoran pada sisi lube hose', $html);
        $this->assertStringContainsString('alt="QR Verifikasi Regu Penyerah"', $html);

        $leader = $this->leader($unit);
        $previewHtml = $this->actingAs($leader)
            ->get(route('operator.mutasi.preview', $mutasi))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operator/mutasi/preview')
                ->where('mutasi.id', $mutasi->id)
                ->where('unit.name', 'PLTD Poasia'))
            ->viewData('page')['props']['html'];

        $this->assertStringContainsString('Tangki BBM', (string) $previewHtml);
        $this->assertStringNotContainsString('Tangki Bulanan', (string) $previewHtml);
        $this->assertStringContainsString('alt="QR Verifikasi Regu Penyerah"', (string) $previewHtml);
        $this->assertStringContainsString('alt="QR Verifikasi Regu Penerima"', (string) $previewHtml);

        $this->actingAs($leader)
            ->get(route('operator.mutasi.pdf', $mutasi))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    /** User (2027-01-02): "tambahkan kolom catatan meeting shift … di bagian bawah sebelum form tanda tangan". */
    public function test_the_meeting_shift_note_is_saved_and_printed_above_the_signatures(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $leader = $this->leader($unit);
        $note = "Beban puncak dipantau tiap jam\nAPD <wajib> di ruang mesin";

        $this->actingAs($leader)->post(route('operator.mutasi.store'), $this->payload($unit, ['catatan_meeting_shift' => "  {$note}  "]))->assertSessionHasNoErrors();
        $mutasi = OperatorMutasi::query()->sole();
        $this->assertSame($note, $mutasi->catatan_meeting_shift);
        $this->assertNull($mutasi->catatan);

        $query = ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore'];
        $this->actingAs($leader)->get(route('operator.mutasi.index', $query))
            ->assertInertia(fn ($page) => $page->where('mutasi.catatan_meeting_shift', $note));
        // The next shift has its own meeting: the note is not carried over.
        $this->actingAs($leader)->get(route('operator.mutasi.index', [...$query, 'shift' => 'malam']))
            ->assertInertia(fn ($page) => $page->where('mutasi.status', 'baru')->where('mutasi.catatan_meeting_shift', null));

        $html = (string) $this->actingAs($leader)->get(route('operator.mutasi.preview', $mutasi))->assertOk()->viewData('page')['props']['html'];
        $this->assertStringContainsString("Beban puncak dipantau tiap jam<br />\nAPD &lt;wajib&gt; di ruang mesin", $html);
        $this->assertLessThan(strpos($html, 'REGU PENYERAH'), strpos($html, 'Catatan Meeting Shift'));
        $this->assertGreaterThan(strpos($html, 'Gangguan Mesin'), strpos($html, 'Catatan Meeting Shift'));

        $this->actingAs($leader)->post(route('operator.mutasi.store'), $this->payload($unit, ['catatan_meeting_shift' => str_repeat('a', 3001)]))
            ->assertSessionHasErrors('catatan_meeting_shift');
        $this->assertSame($note, $mutasi->fresh()->catatan_meeting_shift);
    }

    public function test_flm_and_abnormal_rows_without_jam_are_placed_by_their_report_time(): void
    {
        // Dates read from the models are CarbonImmutable (Date::use): the
        // findings must accept them (error "Return value must be of type
        // ?Illuminate\Support\Carbon, Carbon\CarbonImmutable returned").
        $unit = Unit::factory()->create(['is_active' => true]);

        OperasiFlmMonitoring::query()->create([
            'uid' => '33333333-3333-3333-3333-333333333333',
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 9,
            'no_urut' => 1,
            'mesin' => 'MIRRLEES #1',
            'tanggal' => '2026-09-09',
            'jam' => null,
            'masalah' => 'FLM tanpa jam',
            'kondisi_awal' => [],
            'status' => 'open',
            'kategori' => OperasiFlmMonitoring::KATEGORI_RUTIN,
            'reporter_shift' => 'Pagi · Regu A',
            'reported_at' => '2026-09-09 02:30:00', // 10:30 WITA
        ]);

        $findings = app(MutasiFlmFindings::class);
        $this->assertSame(['FLM tanpa jam'], array_column($findings->findings($unit->id, '2026-09-09', 'pagi'), 'masalah'));
        $this->assertSame([], $findings->findings($unit->id, '2026-09-09', 'sore'));

        $abnormal = KondisiAbnormal::query()->create([
            'no_urut' => 1,
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 9,
            'tanggal' => '2026-09-09',
            'is_abnormal' => 1,
            'is_gangguan' => 0,
            'jam_mulai' => null,
            'jam_selesai' => null,
            'jam_kejadian' => null,
            'shift' => null,
            'uraian_kondisi' => 'Abnormal tanpa jam',
        ]);
        $abnormal->forceFill(['created_at' => '2026-09-09 09:00:00'])->saveQuietly(); // 17:00 WITA

        $abnormalFindings = app(MutasiAbnormalFindings::class);
        $this->assertSame(['Abnormal tanpa jam'], array_column($abnormalFindings->findings($unit->id, '2026-09-09', 'sore'), 'uraian_kondisi'));
        $this->assertSame([], $abnormalFindings->findings($unit->id, '2026-09-09', 'pagi'));
    }

    public function test_patrol_check_flm_and_abnormal_sync_strictly_by_shift_and_time_including_midnight_rollover(): void
    {
        Storage::fake('public');
        $photo = fn (): UploadedFile => UploadedFile::fake()->image('eviden.jpg');
        $unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
        $leader = $this->leader($unit, 'A');
        $pl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'MIRRLEES #1']);
        $cummins = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'CUMMINS #6']);

        // 1. Manual Monitoring FLM rows across shifts + legacy reporter_shift-only row.
        $this->actingAs($pl)->post(route('operasi.input.flm-monitoring.store'), [
            'unit_id' => $unit->id,
            'month' => 9,
            'year' => 2026,
            'rows' => [
                ['mesin' => 'MIRRLEES #1', 'tanggal' => '2026-09-09', 'jam' => '10:00', 'masalah' => 'FLM manual pagi', 'kondisi_awal' => ['bersihkan'], 'kondisi_akhir' => 'Bersih', 'status' => 'close', 'foto_awal_file' => $photo(), 'foto_akhir_file' => $photo()],
                ['mesin' => 'MIRRLEES #1', 'tanggal' => '2026-09-09', 'jam' => '18:15', 'masalah' => 'FLM manual sore', 'kondisi_awal' => ['kencangkan'], 'kondisi_akhir' => 'Kencang', 'status' => 'open', 'foto_awal_file' => $photo()],
                ['mesin' => 'MIRRLEES #1', 'tanggal' => '2026-09-09', 'jam' => '23:30', 'masalah' => 'FLM manual malam', 'kondisi_awal' => ['lumasi'], 'kondisi_akhir' => 'Normal', 'status' => 'open', 'foto_awal_file' => $photo()],
            ],
        ])->assertSessionHasNoErrors();

        OperasiFlmMonitoring::query()->create([
            'uid' => '22222222-2222-2222-2222-222222222222',
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 9,
            'no_urut' => 99,
            'mesin' => 'Pompa Booster',
            'tanggal' => '2026-09-09',
            'jam' => null,
            'masalah' => 'FLM legacy sore',
            'kondisi_awal' => ['kencangkan'],
            'status' => 'open',
            'kategori' => OperasiFlmMonitoring::KATEGORI_RUTIN,
            'reporter_shift' => 'Sore · Regu B',
        ]);

        // 2. Checklist Patrol Check TN via controller endpoint (triggers PatrolCheckFollowUpSync):
        //    - Pagi (09:30): item 1 -> FLM, item 2 -> CM
        //    - Sore (17:30): item 1 -> FLM
        //    - Malam rollover (2026-09-10 02:30 belongs to 2026-09-09 shift malam): item 1 -> CM
        $storeChecklist = function (string $date, string $jam, array $tnSpecs) use ($pl, $unit, $machine, $photo): void {
            $items = [
                [
                    'no' => 1,
                    'system' => 'MESIN',
                    'peralatan' => 'Block Cam',
                    'applicable' => ['getar' => true, 'bunyi' => true, 'suhu' => true, 'tek_level' => false, 'bocor_visual' => true],
                    'checked' => ['getar' => true],
                    'status' => $tnSpecs[1]['status'],
                    'catatan' => $tnSpecs[1]['catatan'] ?? '',
                    'tindak_lanjut' => $tnSpecs[1]['tindak_lanjut'] ?? '',
                    'eviden_file' => $tnSpecs[1]['status'] === 'TN' ? $photo() : null,
                ],
                [
                    'no' => 2,
                    'system' => 'MESIN',
                    'peralatan' => 'Generator',
                    'applicable' => ['getar' => true, 'bunyi' => false, 'suhu' => true, 'tek_level' => false, 'bocor_visual' => false],
                    'checked' => ['suhu' => true],
                    'status' => $tnSpecs[2]['status'],
                    'catatan' => $tnSpecs[2]['catatan'] ?? '',
                    'tindak_lanjut' => $tnSpecs[2]['tindak_lanjut'] ?? '',
                    'eviden_file' => $tnSpecs[2]['status'] === 'TN' ? $photo() : null,
                ],
            ];

            $this->actingAs($pl)->post(route('operasi.input.patrol-check-mesin.store'), [
                'patrol_format' => 'checklist',
                'unit_id' => $unit->id,
                'machine_id' => $machine->id,
                'nama_mesin' => $machine->name,
                'tanggal' => $date,
                'shift' => 'Shift A',
                'jam' => $jam,
                'operator_name' => 'Muh. Zainuddin',
                'items' => $items,
            ])->assertSessionHasNoErrors();
        };

        $storeChecklist('2026-09-09', '09:30', [
            1 => ['status' => 'TN', 'catatan' => 'Bocor seal pagi', 'tindak_lanjut' => 'flm'],
            2 => ['status' => 'TN', 'catatan' => 'Suhu winding naik pagi', 'tindak_lanjut' => 'cm'],
        ]);
        $storeChecklist('2026-09-09', '17:30', [
            1 => ['status' => 'TN', 'catatan' => 'Kendor baut sore', 'tindak_lanjut' => 'flm'],
            2 => ['status' => 'N'],
        ]);
        $storeChecklist('2026-09-10', '02:30', [
            1 => ['status' => 'TN', 'catatan' => 'Getaran tinggi dini hari', 'tindak_lanjut' => 'cm'],
            2 => ['status' => 'N'],
        ]);

        // 3. Monthly Patrol Check finding ('T') on Sore (18:00) -> FLM Non Rutin.
        $this->actingAs($pl)->post(route('operasi.input.patrol-check-mesin.store'), [
            'unit_id' => $unit->id,
            'machine_id' => $cummins->id,
            'nama_mesin' => $cummins->name,
            'year' => 2026,
            'month' => 9,
            'items' => [[
                'no' => 1,
                'system' => 'FUEL SYSTEM',
                'peralatan' => 'Fuel Filter Line',
                'checks' => ['9' => 'T'],
                'findings' => [
                    '9' => [
                        'catatan' => 'Filter kotor bulanan sore',
                        'tindak_lanjut' => 'flm',
                        'shift' => 'sore',
                        'jam' => '18:00',
                    ],
                ],
            ]],
            'finding_files' => [['9' => $photo()]],
        ])->assertSessionHasNoErrors();

        // 4. Manual Kondisi Abnormal & Gangguan:
        //    - Gangguan 10:00-11:00 -> Pagi only
        //    - Gangguan 15:30-17:30 -> crosses Pagi & Sore
        //    - Gangguan 23:00-01:00 -> Malam only
        //    - Abnormal jam_kejadian 09:15 -> Pagi only
        //    - Abnormal shift = sore -> Sore only
        $this->actingAs($pl)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'jenis' => 'gangguan',
            'jam_mulai' => '10:00', 'jam_selesai' => '11:00', 'machine_id' => $cummins->id, 'peralatan' => 'Alternator',
            'uraian_kondisi' => 'Gangguan murni pagi', 'eviden_file' => $photo(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($pl)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'jenis' => 'gangguan',
            'jam_mulai' => '15:30', 'jam_selesai' => '17:30', 'machine_id' => $machine->id, 'peralatan' => 'Turbo',
            'uraian_kondisi' => 'Gangguan lintas pagi-sore', 'eviden_file' => $photo(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($pl)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'jenis' => 'gangguan',
            'jam_mulai' => '23:00', 'jam_selesai' => '01:00', 'machine_id' => $machine->id, 'peralatan' => 'Governor',
            'uraian_kondisi' => 'Gangguan malam', 'eviden_file' => $photo(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($pl)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'jenis' => 'abnormal',
            'jam_kejadian' => '09:15', 'uraian_kondisi' => 'Abnormal manual pagi', 'eviden_file' => $photo(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($pl)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'jenis' => 'abnormal',
            'shift' => 'sore', 'uraian_kondisi' => 'Abnormal shift sore', 'eviden_file' => $photo(),
        ])->assertSessionHasNoErrors();

        $propsOf = fn (string $shift): array => $this->actingAs($leader)
            ->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => $shift]))
            ->assertOk()
            ->viewData('page')['props'];

        $pagi = $propsOf('pagi');
        $sore = $propsOf('sore');
        $malam = $propsOf('malam');

        // Pagi checks: 2 TN (flm, cm); 1 manual FLM + 1 FLM synced from Pagi Patrol Check;
        // Abnormal/Gangguan: CM Patrol pagi + Gangguan murni pagi + Gangguan lintas pagi-sore + Abnormal manual pagi.
        $this->assertCount(2, $pagi['patrol_findings']);
        $this->assertSame(['flm', 'cm'], array_column($pagi['patrol_findings'], 'tindak_lanjut'));
        $this->assertSame(['09:30', '09:30'], array_column($pagi['patrol_findings'], 'jam'));

        $pagiFlmIssues = array_column($pagi['flm_findings'], 'masalah');
        $this->assertContains('Bocor seal pagi', $pagiFlmIssues);
        $this->assertContains('FLM manual pagi', $pagiFlmIssues);
        $this->assertNotContains('Kendor baut sore', $pagiFlmIssues);
        $this->assertNotContains('FLM manual malam', $pagiFlmIssues);

        $pagiAb = array_column($pagi['abnormal_findings'], 'uraian_kondisi');
        $this->assertContains('MIRRLEES #1 · Generator — Suhu winding naik pagi', $pagiAb);
        $this->assertContains('Gangguan murni pagi', $pagiAb);
        $this->assertContains('Gangguan lintas pagi-sore', $pagiAb);
        $this->assertContains('Abnormal manual pagi', $pagiAb);
        $this->assertNotContains('Abnormal shift sore', $pagiAb);
        $this->assertNotContains('Gangguan malam', $pagiAb);

        // Sore checks: checklist sore (17:30) + monthly sore (18:00), FLM sore + legacy sore + monthly FLM, crossing gangguan + sore abnormal.
        $this->assertSame(['17:30', '18:00'], array_column($sore['patrol_findings'], 'jam'));
        $soreFlmIssues = array_column($sore['flm_findings'], 'masalah');
        $this->assertContains('Kendor baut sore', $soreFlmIssues);
        $this->assertContains('Filter kotor bulanan sore', $soreFlmIssues);
        $this->assertContains('FLM manual sore', $soreFlmIssues);
        $this->assertContains('FLM legacy sore', $soreFlmIssues);
        $this->assertNotContains('FLM manual pagi', $soreFlmIssues);

        $soreAb = array_column($sore['abnormal_findings'], 'uraian_kondisi');
        $this->assertContains('Gangguan lintas pagi-sore', $soreAb);
        $this->assertContains('Abnormal shift sore', $soreAb);
        $this->assertNotContains('Gangguan murni pagi', $soreAb);

        // Malam checks: 2026-09-10 02:30 rollover patrol CM + 23:30 manual FLM + 23:00-01:00 gangguan malam.
        $this->assertSame(['02:30'], array_column($malam['patrol_findings'], 'jam'));
        $this->assertSame(['cm'], array_column($malam['patrol_findings'], 'tindak_lanjut'));
        $this->assertSame(['FLM manual malam'], array_column($malam['flm_findings'], 'masalah'));
        $malamAb = array_column($malam['abnormal_findings'], 'uraian_kondisi');
        $this->assertContains('MIRRLEES #1 · Block Cam — Getaran tinggi dini hari', $malamAb);
        $this->assertContains('Gangguan malam', $malamAb);
        $this->assertNotContains('Abnormal manual pagi', $malamAb);

        // Save Pagi Lembar Mutasi and verify preview HTML & PDF include all synced feeds.
        $this->actingAs($leader)->post(route('operator.mutasi.store'), $this->payload($unit, [
            'tanggal' => '2026-09-09',
            'shift' => 'pagi',
            'regu_penyerah' => 'A',
        ]))->assertSessionHasNoErrors();

        $mutasiPagi = OperatorMutasi::query()->where('unit_id', $unit->id)->where('shift', 'pagi')->sole();
        $previewHtml = (string) $this->actingAs($leader)
            ->get(route('operator.mutasi.preview', $mutasiPagi))
            ->assertOk()
            ->viewData('page')['props']['html'];

        $this->assertStringContainsString('Bocor seal pagi', $previewHtml);
        $this->assertStringContainsString('[FLM Non Rutin', $previewHtml);
        $this->assertStringContainsString('FLM manual pagi', $previewHtml);
        $this->assertStringContainsString('Gangguan murni pagi', $previewHtml);
        $this->assertStringContainsString('[ABNORMAL]', $previewHtml);
        $this->assertStringContainsString('Abnormal manual pagi', $previewHtml);
        $this->assertStringNotContainsString('Abnormal shift sore', $previewHtml);

        $this->actingAs($leader)
            ->get(route('operator.mutasi.pdf', $mutasiPagi))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_leader_shift_keeps_can_create_when_viewing_or_after_receiving_a_diterima_sheet(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $penyerah = $this->leader($unit, 'A');
        $penerima = $this->leader($unit, 'B');

        // Hand over the sheet as Regu A.
        $this->actingAs($penyerah)->post(route('operator.mutasi.store'), $this->payload($unit, [
            'tanggal' => '2026-09-09',
            'shift' => 'pagi',
            'regu_penyerah' => 'A',
            'serahkan' => true,
        ]))->assertSessionHasNoErrors();

        $sheet = OperatorMutasi::query()->where('unit_id', $unit->id)->sole();

        // Regu B receives it -> redirect lands on the received sheet (?tanggal=2026-09-09&shift=pagi).
        $response = $this->actingAs($penerima)->post(route('operator.mutasi.terima', $sheet), [
            'regu_penerima' => 'B',
            'penerima_nama' => $penerima->name,
        ])->assertRedirect();

        // Following redirect: can_write is false (sheet is locked/diterima), while can_create stays true so "Tambah" stays visible.
        $this->actingAs($penerima)->get((string) $response->headers->get('Location'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can_write', false)
                ->where('can_create', true)
                ->where('mutasi.status', 'diterima'));

        // A non-leader operator also keeps can_create on the received (locked) sheet (user, 2026-12-21).
        $member = $this->member($unit, 'B');

        $this->actingAs($member)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'pagi']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can_write', false)
                ->where('can_create', true)
                ->where('leader_only', false));
    }

    public function test_leader_shift_lookup_prefers_active_leader_employee_row_and_supports_nip_fallback(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::Operator, $unit);
        $user->forceFill(['employee_id' => 'EMP-LEADER-1'])->save();

        // Older inactive non-leader row bound by user_id exists in DB.
        Employee::factory()->create([
            'user_id' => $user->id,
            'nip' => 'EMP-OLD-1',
            'unit_id' => $unit->id,
            'regu' => 'A',
            'is_shift_leader' => false,
            'is_active' => false,
        ]);
        // Newer active leader row matched via NIP (employee_id) beats inactive user_id row.
        Employee::factory()->create([
            'user_id' => null,
            'nip' => 'EMP-LEADER-1',
            'unit_id' => $unit->id,
            'regu' => 'C',
            'is_shift_leader' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-10', 'shift' => 'pagi']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can_create', true)
                ->where('can_write', true)
                ->where('me.regu', 'C')
                ->where('leader_only', false));

        // Account linked solely via employee_id == employees.nip (no user_id row at all).
        $nipLeader = $this->userWithRole(RoleName::Operator, $unit);
        $nipLeader->forceFill(['employee_id' => '77665544'])->save();
        Employee::factory()->create([
            'user_id' => null,
            'nip' => '77665544',
            'unit_id' => $unit->id,
            'regu' => 'D',
            'is_shift_leader' => true,
            'is_active' => true,
        ]);

        $this->actingAs($nipLeader)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-10', 'shift' => 'pagi']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can_create', true)
                ->where('can_write', true)
                ->where('me.regu', 'D')
                ->where('leader_only', false));
    }

    /** An ordinary operator hands over, and an ordinary operator of another regu is notified and receives (user, 2026-12-21). */
    public function test_ordinary_operators_hand_over_and_receive_the_sheet(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $penyerah = $this->member($unit, 'D');
        $sameRegu = $this->member($unit, 'D');
        $penerima = $this->member($unit, 'A');
        $otherUnit = $this->member(Unit::factory()->create(['is_active' => true]), 'A');
        $viewer = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($penyerah)->post(route('operator.mutasi.store'), $this->payload($unit, ['serahkan' => true]))->assertSessionHasNoErrors();
        $mutasi = OperatorMutasi::query()->sole();
        $this->assertNotNull($mutasi->diserahkan_at);
        $this->assertSame('D', $mutasi->regu_penyerah);

        // The receiving regu is notified and sees it in Persetujuan; the own regu, another unit and viewers are not.
        $this->assertSame(1, $penerima->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $sameRegu->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $otherUnit->fresh()->unreadNotifications()->count());
        $this->actingAs($penerima)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('receives_mutasi', true)
                ->has('mutasi_handovers', 1)
                ->where('mutasi_handovers.0.default_regu_penerima', 'A'));
        $this->actingAs($sameRegu)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->has('mutasi_handovers', 0));

        // The handing-over regu cannot receive its own sheet; a viewer cannot write.
        $this->actingAs($penyerah)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertInertia(fn ($page) => $page->where('can_receive', false));
        $this->actingAs($sameRegu)->post(route('operator.mutasi.terima', $mutasi))->assertSessionHasErrors('regu_penerima');
        $this->actingAs($viewer)->post(route('operator.mutasi.terima', $mutasi), ['regu_penerima' => 'A'])->assertForbidden();

        $this->actingAs($penerima)->get(route('operator.mutasi.index', ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore']))
            ->assertInertia(fn ($page) => $page->where('can_receive', true));
        $this->actingAs($penerima)->post(route('operator.mutasi.terima', $mutasi))->assertSessionHasNoErrors();

        $mutasi->refresh();
        $this->assertTrue($mutasi->isReceived());
        $this->assertSame('A', $mutasi->regu_penerima);
        $this->assertSame(1, $penyerah->fresh()->unreadNotifications()->count());

        // Locked once received.
        $this->actingAs($penyerah)->post(route('operator.mutasi.store'), $this->payload($unit))->assertSessionHasErrors('shift');
    }

    /** A non-leader hands over / receives "mewakili Leader Shift" (user, 2026-12-21); the Leader Shift itself has no note. */
    public function test_a_non_leader_is_recorded_as_standing_in_for_the_leader_shift(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $leaderD = $this->leader($unit, 'D');
        $leaderD->employee()->update(['name' => 'Budi']);
        $memberD = $this->member($unit, 'D');
        $memberA = $this->member($unit, 'A'); // Regu A has no Leader Shift
        $leaderB = $this->leader($unit, 'B');
        $query = ['unit_id' => $unit->id, 'tanggal' => '2026-09-09', 'shift' => 'sore'];

        $this->actingAs($memberD)->get(route('operator.mutasi.index', $query))
            ->assertInertia(fn ($page) => $page->where('me.is_shift_leader', false));
        $this->actingAs($leaderD)->get(route('operator.mutasi.index', $query))
            ->assertInertia(fn ($page) => $page->where('me.is_shift_leader', true));

        // A draft save records nothing; the handover by a non-leader does.
        $this->actingAs($memberD)->post(route('operator.mutasi.store'), $this->payload($unit))->assertSessionHasNoErrors();
        $this->assertNull(OperatorMutasi::query()->sole()->penyerah_mewakili);
        $this->actingAs($memberD)->post(route('operator.mutasi.store'), $this->payload($unit, ['serahkan' => true]))->assertSessionHasNoErrors();
        $mutasi = OperatorMutasi::query()->sole();
        $this->assertSame('Leader Shift Regu D (Budi)', $mutasi->penyerah_mewakili);

        // The receiver sees it in the notification and in Persetujuan.
        $this->assertStringContainsString('mewakili Leader Shift Regu D (Budi)', $memberA->fresh()->unreadNotifications()->sole()->data['body']);
        $this->actingAs($memberA)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->where('mutasi_handovers.0.penyerah_mewakili', 'mewakili Leader Shift Regu D (Budi)'));

        // Regu A has no Leader Shift: the note has no name.
        $this->actingAs($memberA)->post(route('operator.mutasi.terima', $mutasi))->assertSessionHasNoErrors();
        $mutasi->refresh();
        $this->assertSame('Leader Shift Regu A', $mutasi->penerima_mewakili);

        $this->actingAs($memberA)->get(route('operator.mutasi.index', $query))
            ->assertInertia(fn ($page) => $page
                ->where('mutasi.penyerah_mewakili', 'mewakili Leader Shift Regu D (Budi)')
                ->where('mutasi.penerima_mewakili', 'mewakili Leader Shift Regu A')
                ->where('riwayat.0.penyerah_mewakili', 'mewakili Leader Shift Regu D (Budi)'));

        // PDF and the QR verification page carry it too.
        $html = view('operator.mutasi-pdf', ['unit' => $unit, 'mutasi' => $mutasi, 'shifts' => OperatorMutasi::SHIFTS, 'hariTanggal' => '-', 'startStop' => [], 'logsheetStatus' => [], 'mesinRows' => [], 'patrolFindings' => [], 'flmFindings' => [], 'abnormalFindings' => [], ...JadwalPdf::logos()])->render();
        $this->assertStringContainsString('mewakili Leader Shift Regu D (Budi)', $html);
        $verify = $this->actingAs($memberA)->get(route('operator.mutasi.index', $query))->viewData('page')['props']['mutasi']['verify_penyerah_url'];
        auth()->logout();
        $this->get((string) $verify)->assertOk()->assertSee('mewakili Leader Shift Regu D (Budi)');

        // The Leader Shift itself: no note.
        $this->actingAs($leaderB)->post(route('operator.mutasi.store'), $this->payload($unit, ['shift' => 'malam', 'regu_penyerah' => 'B', 'serahkan' => true]))->assertSessionHasNoErrors();
        $this->assertNull(OperatorMutasi::query()->where('shift', 'malam')->sole()->penyerah_mewakili);
    }
}
