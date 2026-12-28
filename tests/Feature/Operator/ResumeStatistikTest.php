<?php

namespace Tests\Feature\Operator;

use App\Enums\AttendanceRequestType;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\AttendanceCode;
use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\HarMaterialPeralatan;
use App\Models\HarPatrolCheckReading;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Operator\OperatorResume;
use App\Services\Operator\ResumeCompliance;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Resume Statistik: kehadiran against the Jadwal Shift, tukar shift and the
 * work saved per operator, with the day-by-day realisasi shift — every
 * operator for the supervisors, only their own for an operator.
 */
class ResumeStatistikTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $userA;

    private Employee $operatorA;

    private User $userB;

    private Employee $operatorB;

    /** @var array{unit_id: int, month: int, year: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(AttendanceCodeSeeder::class);
        $this->travelTo('2026-08-20 09:00:00');

        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Uji']);
        $this->period = ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
        [$this->userA, $this->operatorA] = $this->operator('Andi', 'A');
        [$this->userB, $this->operatorB] = $this->operator('Budi', 'B');
    }

    public function test_an_operator_sees_their_own_kehadiran_and_work(): void
    {
        // Jadwal: three working shifts (one attended on time, one late, one missed), an OFF and a cuti.
        $this->schedule($this->operatorA, ['2026-08-03' => 'P', '2026-08-04' => 'S', '2026-08-05' => 'M', '2026-08-06' => 'OFF', '2026-08-07' => 'C']);
        $this->presence($this->operatorA, '2026-08-03', '07:55', '16:05');
        $this->presence($this->operatorA, '2026-08-04', '16:20', null, late: 20);

        // Work saved under the operator's account.
        Storage::fake('public');
        $this->travelTo('2026-08-03 10:15:00');
        $this->actingAs($this->userA)->post(route('operasi.input.flm-monitoring.store'), $this->period + ['rows' => [
            ['mesin' => 'Pompa BBM', 'tanggal' => '2026-08-03', 'masalah' => 'Bocor', 'status' => 'open', 'foto_awal_file' => UploadedFile::fake()->image('awal.jpg')],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->userA)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $this->unit->id, 'tanggal' => '2026-08-03', 'jenis' => 'abnormal', 'durasi' => 1, 'uraian_kondisi' => 'Exhaust tinggi',
            'eviden_file' => UploadedFile::fake()->image('exhaust.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->travelTo('2026-08-20 09:00:00');

        // An approved tukar shift: A worked for B on the 10th.
        AttendanceRequest::factory()->approved()->create([
            'unit_id' => $this->unit->id, 'employee_id' => $this->operatorB->id, 'substitute_employee_id' => $this->operatorA->id,
            'type' => AttendanceRequestType::TukarShift, 'start_date' => '2026-08-10', 'end_date' => '2026-08-10',
            'applied' => [
                ['employee_id' => $this->operatorB->id, 'date' => '2026-08-10', 'from' => 'P', 'to' => 'OFF'],
                ['employee_id' => $this->operatorA->id, 'date' => '2026-08-10', 'from' => 'OFF', 'to' => 'P'],
            ],
        ]);

        $this->actingAs($this->userA)
            // An operator cannot open a colleague's resume.
            ->get(route('operator.resume.index', $this->period + ['employee_id' => $this->operatorB->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operator/resume/index')
                ->where('sees_all', false)
                ->has('employees', 1)
                ->where('employees.0.name', 'Andi')
                ->where('selected.id', $this->operatorA->id)
                ->where('employees.0.kehadiran.jadwal_kerja', 3)
                ->where('employees.0.kehadiran.hadir', 2)
                ->where('employees.0.kehadiran.terlambat', 1)
                ->where('employees.0.kehadiran.tidak_hadir', 1)
                ->where('employees.0.kehadiran.shift', ['P' => 1, 'S' => 1, 'M' => 1, 'OFF' => 1])
                ->where('employees.0.kehadiran.absen.C', 1)
                ->where('employees.0.kehadiran.percent', fn ($percent): bool => abs((float) $percent - 2 / 3) < 0.001)
                ->where('employees.0.tukar_shift', ['menggantikan' => 1, 'digantikan' => 0])
                ->where('employees.0.pekerjaan.flm', 1)
                ->where('employees.0.pekerjaan.kondisi_abnormal', 1)
                ->where('employees.0.pekerjaan.unsafe', 0)
                ->where('employees.0.pekerjaan.aktivitas', 2)
                ->where('employees.0.bagian', 'operasi')
                // Day by day: the 3rd attended with the saves of that day, the 4th late, the 5th missed.
                ->has('days', 31)
                ->where('days.2.code', 'P')
                ->where('days.2.status', 'hadir')
                ->where('days.2.check_in', '07:55')
                ->where('days.2.check_out', '16:05')
                ->where('days.2.aktivitas.0.time', '18:15')
                ->where('days.2.aktivitas', fn ($activities): bool => count($activities) === 2 && str_contains($activities[0]['description'], 'Monitoring FLM'))
                ->where('days.3.status', 'terlambat')
                ->where('days.3.late_minutes', 20)
                ->where('days.4.status', 'tidak_hadir')
                ->where('days.5.code', 'OFF')
                ->where('days.5.status', null)
                ->where('days.6.code', 'C'),
            );
    }

    public function test_the_supervisors_see_every_operator_and_pick_one(): void
    {
        $this->schedule($this->operatorB, ['2026-08-03' => 'P']);
        $this->presence($this->operatorB, '2026-08-03', '08:00', '16:00');
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);

        $this->actingAs($koordinator)->get(route('operator.resume.index', $this->period + ['employee_id' => $this->operatorB->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sees_all', true)
                ->where('can_monitoring', true)
                ->where('capabilities.resume', true)
                ->has('employees', 2)
                ->where('selected.id', $this->operatorB->id)
                ->where('selected.kehadiran.hadir', 1)
                ->where('days.2.status', 'hadir'));

        // TL Operasi (read-only) also sees every operator; without a choice the first one is shown.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit))->get(route('operator.resume.index', $this->period))
            ->assertInertia(fn ($page) => $page->has('employees', 2)->where('selected.id', fn ($id): bool => in_array($id, [$this->operatorA->id, $this->operatorB->id], true)));
    }

    /** Every employee's kegiatan follow their bagian, not the operator work (user, 2026-12-10). */
    public function test_a_pemeliharaan_account_sees_its_own_pemeliharaan_kegiatan(): void
    {
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);
        $employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $harmes->id, 'is_active' => true, 'name' => 'Harun', 'position' => 'Harmes']);
        $machine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        foreach ([3, 4] as $day) {
            HarPatrolCheckReading::query()->create(['unit_id' => $this->unit->id, 'machine_id' => $machine->id, 'year' => 2026, 'month' => 8, 'day' => $day, 'values' => ['temp' => '70'], 'input_by' => $harmes->id]);
        }
        // Two checks on one day count once.
        foreach (['Kunci Momen', 'Feeler Gauge'] as $item) {
            HarMaterialPeralatan::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'kategori' => 'PERALATAN', 'nama_item' => $item, 'satuan' => 'Unit', 'kelengkapan' => 'lengkap', 'checked_by' => $harmes->id, 'checked_at' => Carbon::parse('2026-08-05 10:00', 'Asia/Makassar')->utc()]);
        }

        $this->actingAs($harmes)
            ->get(route('operator.resume.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('selected.id', $employee->id)
                ->where('employees.0.bagian', 'pemeliharaan')
                ->where('employees.0.bagian_label', 'Pemeliharaan')
                ->where('employees.0.pekerjaan.patrol_check', 2)
                ->where('employees.0.pekerjaan.cek_material', 1)
                ->where('employees.0.pekerjaan', fn ($pekerjaan): bool => ! isset($pekerjaan['logsheet']) && ! isset($pekerjaan['mutasi']))
                ->where('options.pekerjaan_bagian.pemeliharaan.patrol_check', 'Patrol Check Pemeliharaan')
                ->where('options.pekerjaan_bagian.k3.apar', 'Inspeksi APAR/APAB'));

        // A Koordinator K3 gets the K3 kegiatan.
        $koordK3 = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $koordK3->id, 'is_active' => true, 'name' => 'Koord K3', 'position' => 'Koordinator K3']);
        $this->actingAs($koordK3)
            ->get(route('operator.resume.index', $this->period))
            ->assertInertia(fn ($page) => $page->where('employees.0.bagian', 'k3')->has('employees.0.pekerjaan.inspeksi'));
    }

    /**
     * Kepatuhan input (user, 2026-12-16): the jadwal tasks done, missed and
     * still open today; the logsheet hours of the shifts worked that were left
     * empty (a machine not operating owes none) and the machines whose status
     * was never recorded in the shift.
     */
    public function test_the_kepatuhan_shows_what_was_and_was_not_input(): void
    {
        // FLM jadwal for Regu A: the 3rd (input), the 5th (missed) and today, the 20th (not counted yet).
        OperasiFlmJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'section' => 'rutin', 'shift' => '',
            'label' => '08:00 sd 15:00', 'row_type' => 'shift', 'days' => ['3' => 'A', '5' => 'A', '20' => 'A'], 'target' => 0, 'sort_order' => 1,
        ]);
        OperasiFlmMonitoring::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'tanggal' => '2026-08-03', 'mesin' => 'Pompa', 'masalah' => 'Bocor',
            'status' => 'open', 'input_by' => $this->userA->id,
        ]);

        // Shift P on the 3rd (08:00–16:00 = 8 reading hours per machine).
        $this->schedule($this->operatorA, ['2026-08-03' => 'P']);
        // Machines without a template use the default one (its single lembar).
        $parameter = LogsheetParameter::factory()->create(['template_id' => null, 'sheet_key' => null]);
        $sheetName = LogsheetTemplate::query()->where('is_default', true)->value('name');
        $filled = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN 1']);
        $empty = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN 2']);
        $standby = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN 3']);
        $sheet = OperatorLogsheet::factory()->forUnit($this->unit)->create([
            'engine_id' => $filled->id, 'log_date' => '2026-08-03', 'slot_statuses' => ['08:00' => 'OPS', '09:00' => 'OPS'], 'machine_status' => MachineStatus::Ops,
        ]);
        foreach (['08:00', '09:00'] as $slot) {
            $sheet->readings()->create(['parameter_id' => $parameter->id, 'time_slot' => $slot, 'value' => 100]);
        }
        OperatorLogsheet::factory()->forUnit($this->unit)->create([
            'engine_id' => $standby->id, 'log_date' => '2026-08-03', 'slot_statuses' => ['08:00' => 'RSH'], 'machine_status' => MachineStatus::Rsh,
        ]);

        $this->actingAs($this->userA)
            ->get(route('operator.resume.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->missing('kepatuhan')
                ->loadDeferredProps('kepatuhan', fn ($reload) => $reload
                    ->where("kepatuhan_ringkas.{$this->operatorA->id}.jadwal", ['total' => 3, 'diinput' => 1, 'tidak' => 1, 'berjalan' => 1])
                    ->where('kepatuhan.jadwal.per_jenis.0.label', 'FLM')
                    ->where('kepatuhan.jadwal.diinput_list', [['date' => '2026-08-03', 'module' => 'Operasi', 'label' => 'FLM', 'title' => 'FLM — 08:00 sd 15:00 (A)']])
                    ->where('kepatuhan.jadwal.tidak_list', [['date' => '2026-08-05', 'module' => 'Operasi', 'label' => 'FLM', 'title' => 'FLM — 08:00 sd 15:00 (A)']])
                    ->where('kepatuhan.logsheet.shifts', 1)
                    // MESIN 1: 2 of 8 hours, MESIN 2: none of 8, MESIN 3 standby (RSH): none owed.
                    ->where('kepatuhan.logsheet.jam_wajib', 16)
                    ->where('kepatuhan.logsheet.jam_diisi', 2)
                    ->where('kepatuhan.logsheet.jam_kosong', 14)
                    ->where('kepatuhan.logsheet.tidak_list.0', ['date' => '2026-08-03', 'shift' => 'P', 'machine' => 'MESIN 1', 'sheet' => $sheetName, 'slots' => ['10:00', '11:00', '12:00', '13:00', '14:00', '15:00']])
                    ->where('kepatuhan.logsheet.tidak_list.1.machine', 'MESIN 2')
                    ->where('kepatuhan.logsheet.status_wajib', 3)
                    ->where('kepatuhan.logsheet.status_kosong', 1)
                    ->where('kepatuhan.logsheet.status_list', [['date' => '2026-08-03', 'shift' => 'P', 'machine' => 'MESIN 2']])));

        // The resume as a PDF: an operator always gets their own.
        $response = $this->actingAs($this->userA)->get(route('operator.resume.pdf', $this->period + ['employee_id' => $this->operatorB->id]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="Resume_Andi_2026_08.pdf"', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());

        // A supervisor downloads any employee's; the PDF view gets the kepatuhan.
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $this->actingAs($koordinator)->get(route('operator.resume.pdf', $this->period + ['employee_id' => $this->operatorB->id]))
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="Resume_Budi_2026_08.pdf"');
        $html = view('operator.resume-pdf', [
            'unit' => $this->unit, 'periodLabel' => 'Agustus 2026', 'printedAt' => '20/08/2026 09:00', 'logoLeft' => null, 'logoRight' => null,
            'employee' => app(OperatorResume::class)->employees($this->unit, 8, 2026, $this->operatorA)[0],
            'pekerjaan' => OperatorResume::PEKERJAAN, 'absen' => OperatorResume::ABSENCE_CODES,
            'days' => app(OperatorResume::class)->days($this->unit, $this->operatorA, 8, 2026),
            'kepatuhan' => app(ResumeCompliance::class)->forEmployees($this->unit, [$this->operatorA->id], 8, 2026)[$this->operatorA->id],
        ])->render();
        $this->assertStringContainsString('Rincian jadwal yang sudah diinput (1)', $html);
        $this->assertStringContainsString('Rincian jadwal yang tidak diinput (1)', $html);
        $this->assertStringContainsString('Rincian aktivitas &amp; data yang diinput', $html);
        $this->assertStringContainsString('Jam logsheet yang tidak diisi (14 jam)', $html);
        $this->assertStringContainsString("MESIN 2 — {$sheetName} 8 jam (08:00–15:00)", $html);
        $this->assertStringContainsString('Status mesin tidak tercatat (1 mesin &times; shift)', $html);
        // Black and white only.
        $this->assertDoesNotMatchRegularExpression('/#(?!000\b|000000|e6e6e6|444\b)[0-9a-f]{3,6}\b/i', $html);

        // Without the operator module the PDF is refused too.
        $tlK3 = $this->userWithRole(RoleName::TeamLeaderK3, $this->unit);
        $this->actingAs($tlK3)->get(route('operator.resume.pdf', $this->period))->assertForbidden();
    }

    public function test_the_kepatuhan_names_the_lembar_mutasi_and_monthly_jadwal_not_done(): void
    {
        // Pagi on the 10th: no lembar at all. Sore on the 11th: its own handed over & received,
        // but the pagi lembar it had to receive is still waiting. Malam (00:00 on the 13th =
        // the "malam" of the 12th): only a draft. Pagi on the 25th: not ended yet, not counted.
        $this->schedule($this->operatorA, ['2026-08-10' => 'P', '2026-08-11' => 'S', '2026-08-13' => 'M', '2026-08-25' => 'P']);
        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-08-11', 'shift' => 'pagi', 'diserahkan_at' => now()]);
        OperatorMutasi::factory()->received()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-08-11', 'shift' => 'sore']);
        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-08-12', 'shift' => 'malam']);

        // The unit's Koordinator Operasi has not made the Jadwal Shift of the running month.
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $koordEmployee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $koordinator->id, 'is_active' => true, 'name' => 'Koord Ops', 'position' => 'Koordinator Operasi']);

        $kepatuhan = app(ResumeCompliance::class)->forEmployees($this->unit, [$this->operatorA->id, $koordEmployee->id], 8, 2026);

        $this->assertSame(['wajib' => 3, 'kosong' => 3], collect($kepatuhan[$this->operatorA->id]['mutasi'])->only(['wajib', 'kosong'])->all());
        $this->assertSame([
            ['date' => '2026-08-10', 'shift' => 'pagi', 'status' => 'belum_dibuat', 'status_label' => 'Belum dibuat & diserahkan', 'role' => 'regu penyerah'],
            ['date' => '2026-08-11', 'shift' => 'pagi', 'status' => 'belum_diterima', 'status_label' => 'Belum diterima', 'role' => 'regu penerima'],
            ['date' => '2026-08-12', 'shift' => 'malam', 'status' => 'belum_diserahkan', 'status_label' => 'Draft, belum diserahkan', 'role' => 'regu penyerah'],
        ], $kepatuhan[$this->operatorA->id]['mutasi']['list']);
        $this->assertSame([], $kepatuhan[$this->operatorA->id]['penjadwalan']);

        // The Jadwal Shift exists (made above), the FLM jadwal of the month does not.
        $this->assertContains(['module' => 'Operasi', 'label' => 'FLM'], $kepatuhan[$koordEmployee->id]['penjadwalan']);
        $this->assertNotContains(['module' => 'Operasi', 'label' => 'Jadwal Shift Operator'], $kepatuhan[$koordEmployee->id]['penjadwalan']);
        // Another month (not running) is never checked for missing monthly jadwal.
        $this->assertSame([], app(ResumeCompliance::class)->forEmployees($this->unit, [$koordEmployee->id], 7, 2026)[$koordEmployee->id]['penjadwalan']);

        // The page sends the counts per employee and the lists of the selected one.
        $this->actingAs($koordinator)
            ->get(route('operator.resume.index', $this->period + ['employee_id' => $this->operatorA->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('kepatuhan', fn ($reload) => $reload
                    ->where("kepatuhan_ringkas.{$this->operatorA->id}.mutasi", ['wajib' => 3, 'kosong' => 3])
                    ->where("kepatuhan_ringkas.{$koordEmployee->id}.penjadwalan", count($kepatuhan[$koordEmployee->id]['penjadwalan']))
                    ->where('kepatuhan.mutasi.list.0.status', 'belum_dibuat')));

        // The PDF lists them too.
        $html = view('operator.resume-pdf', [
            'unit' => $this->unit, 'periodLabel' => 'Agustus 2026', 'printedAt' => '20/08/2026 09:00', 'logoLeft' => null, 'logoRight' => null,
            'employee' => app(OperatorResume::class)->employees($this->unit, 8, 2026, $this->operatorA)[0],
            'pekerjaan' => OperatorResume::PEKERJAAN, 'absen' => OperatorResume::ABSENCE_CODES,
            'days' => [],
            'kepatuhan' => $kepatuhan[$this->operatorA->id],
        ])->render();
        $this->assertStringContainsString('Lembar mutasi belum lengkap (3 dari 3 shift)', $html);
        $this->assertStringContainsString('Draft, belum diserahkan (sebagai regu penyerah)', $html);
        $this->assertStringContainsString('6. Realisasi harian', $html);
    }

    public function test_access_is_limited_to_the_operator_module_and_the_unit(): void
    {
        $tlK3 = $this->userWithRole(RoleName::TeamLeaderK3, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $tlK3->id, 'is_active' => true, 'name' => 'TL K3', 'position' => 'Team Leader K3 & Keamanan']);

        $this->actingAs($tlK3)
            ->get(route('operator.resume.index', $this->period))
            ->assertForbidden();

        // Non-shift Koordinator K3 opens only their own personal resume.
        $koordK3 = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        $empK3 = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $koordK3->id, 'is_active' => true, 'name' => 'Koord K3', 'position' => 'Koordinator K3']);
        $this->actingAs($koordK3)
            ->get(route('operator.resume.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sees_all', false)->has('employees', 1)->where('selected.id', $empK3->id));

        // An operator account not linked to an employee has no resume.
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->get(route('operator.resume.index', $this->period))
            ->assertForbidden();

        // Another unit's supervisor asking for this unit gets their own unit: this unit's operators stay hidden.
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $otherUnit))
            ->get(route('operator.resume.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('unit.id', $otherUnit->id)->has('employees', 0)->where('days', []));
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    private function operator(string $name, string $regu): array
    {
        $user = $this->userWithRole(RoleName::Operator, $this->unit);
        $employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => $name, 'regu' => $regu, 'position' => 'Operator', 'user_id' => $user->id]);

        return [$user, $employee];
    }

    /**
     * @param  array<string, string>  $codes  Y-m-d => code
     */
    private function schedule(Employee $employee, array $codes): void
    {
        $schedule = WorkSchedule::query()->firstOrCreate(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'group_type' => 'shift']);

        foreach ($codes as $date => $code) {
            $schedule->entries()->create([
                'employee_id' => $employee->id, 'work_date' => $date, 'regu' => $employee->regu,
                'attendance_code_id' => AttendanceCode::query()->where('code', $code)->value('id'),
            ]);
        }
    }

    private function presence(Employee $employee, string $date, string $in, ?string $out, int $late = 0): void
    {
        $at = fn (string $time): Carbon => Carbon::parse("{$date} {$time}", 'Asia/Makassar')->utc();

        EmployeePresence::factory()->create([
            'unit_id' => $this->unit->id, 'employee_id' => $employee->id, 'user_id' => $employee->user_id, 'work_date' => $date,
            'check_in_at' => $at($in), 'check_out_at' => $out !== null ? $at($out) : null, 'late_minutes' => $late,
        ]);
    }
}
