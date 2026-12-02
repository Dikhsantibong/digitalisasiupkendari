<?php

namespace Tests\Feature\Logistik;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Logistik\JadwalSheetController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LogistikJadwalRow;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Support\LogistikJadwal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalSheetTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    private function routeFor(string $sheet, string $action, array $query = []): string
    {
        $menu = LogistikJadwal::sheet($sheet)['menu'];

        return route("logistik.{$menu}.sheet.{$action}", ['jadwal' => $sheet, ...$query]);
    }

    public function test_every_sheet_opens_with_its_default_rows_and_prints_a_pdf(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        foreach (array_keys(LogistikJadwal::SHEETS) as $sheet) {
            $this->actingAs($user)
                ->get($this->routeFor($sheet, 'index', $period))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    // Each sheet has its own page folder under its menu (jadwal / input).
                    ->component('logistik/'.LogistikJadwal::sheet($sheet)['menu']."/{$sheet}/index")
                    ->where('sheet.key', $sheet)
                    ->where('has_saved', false)
                    ->where('rows', fn ($rows): bool => count($rows) > 0),
                );

            $response = $this->actingAs($user)->get($this->routeFor($sheet, 'pdf', $period));
            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $reader = new Fpdi;
            $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
            $this->assertSame(LogistikJadwal::orientation($sheet) === 'portrait' ? 'P' : 'L', $reader->getTemplateSize($reader->importPage(1))['orientation'], $sheet);
        }
    }

    public function test_a_sheet_is_only_served_under_its_own_menu(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);

        $this->actingAs($user)->get('/logistik/jadwal/patrol-check')->assertNotFound();
        $this->actingAs($user)->get('/logistik/input/lembar/kegiatan')->assertNotFound();
        $this->actingAs($user)->get('/logistik/jadwal/tidak-ada')->assertNotFound();
    }

    public function test_kegiatan_rows_are_saved_with_their_progress(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post($this->routeFor('kegiatan', 'store'), $period + ['rows' => [
                ['section' => 'mesin', 'nama' => 'Absensi', 'days' => ['3' => 'R', '4' => 'D', '40' => 'D'], 'target' => 4],
                ['section' => 'non-rutin', 'nama' => '', 'days' => []],
            ]])
            ->assertRedirect();

        $rows = LogistikJadwalRow::query()->where('unit_id', $unit->id)->where('jadwal', 'kegiatan')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(['3' => 'R', '4' => 'D'], $rows[0]->days);

        $this->actingAs($user)
            ->get($this->routeFor('kegiatan', 'index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->where('rows.0.summary', ['rencana' => 2, 'realisasi' => 1, 'target' => 4, 'kinerja' => '25%']),
            );
    }

    public function test_the_pemeliharaan_schedule_plans_every_monday_for_the_officer(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->get($this->routeFor('pemeliharaan', 'index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('logistik/jadwal/pemeliharaan/index')
                ->where('sheet.kop', 'JADWAL PEMELIHARAAN LOGISTIK DAN GUDANG')
                ->where('sheet.layout', 'pelaksana')
                ->where('has_saved', false)
                ->has('rows', 1)
                ->where('rows.0.nama', 'OFFICER LOGISTIK & GUDANG')
                // August 2026: Mondays are the 3rd, 10th, 17th, 24th and 31st.
                ->where('rows.0.days', ['3' => 'R', '10' => 'R', '17' => 'R', '24' => 'R', '31' => 'R']),
            );
    }

    public function test_the_pemeliharaan_realisasi_gives_the_kinerja_and_reaches_the_laporan(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $mondays = ['3' => 'D', '10' => 'D', '17' => 'D', '24' => 'D', '31' => 'D'];

        $this->actingAs($user)
            ->post($this->routeFor('pemeliharaan', 'store'), $period + ['rows' => [
                ['nama' => 'OFFICER LOGISTIK & GUDANG', 'days' => $mondays, 'target' => 5],
            ]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get($this->routeFor('pemeliharaan', 'index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('has_saved', true)
                ->where('rows.0.summary.rencana', 5)
                ->where('rows.0.summary.realisasi', 5)
                ->where('rows.0.summary.kinerja', '100%'),
            );

        $pdf = $this->actingAs($user)->get($this->routeFor('pemeliharaan', 'pdf', $period));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($user)
            ->get(route('logistik.laporan.document.edit', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->loadDeferredProps('document', fn ($page) => $page->where('content', fn (string $content): bool => str_contains($content, 'id="part-pemeliharaan"')
                && str_contains($content, 'JADWAL PEMELIHARAAN LOGISTIK DAN GUDANG'))));
    }

    public function test_the_piket_patrol_check_plans_monday_and_friday_moving_holidays_to_the_next_workday(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        Holiday::factory()->create(['year' => 2026, 'date' => '2026-08-17', 'day_name' => 'Monday', 'description' => 'Hari Kemerdekaan RI']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->get($this->routeFor('piket-patrol-check', 'index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('logistik/jadwal/piket-patrol-check/index')
                ->where('sheet.kop', 'JADWAL PIKET PATROL CHECK LOGISTIK & GUDANG')
                ->where('rows.0.nama', 'OFFICER LOGISTIK & GUDANG')
                // Senin 17 Agustus (libur) moves to Selasa 18.
                ->where('rows.0.days', collect([3, 7, 10, 14, 18, 21, 24, 28, 31])->mapWithKeys(fn (int $day): array => [(string) $day => 'R'])->all()),
            );
    }

    public function test_the_piket_patrol_check_kinerja_can_exceed_the_target(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $days = collect([3, 7, 10, 14, 18, 21, 24, 28, 31])->mapWithKeys(fn (int $day): array => [(string) $day => 'D'])->all();

        $this->actingAs($user)
            ->post($this->routeFor('piket-patrol-check', 'store'), $period + ['rows' => [['nama' => 'OFFICER LOGISTIK & GUDANG', 'days' => $days, 'target' => 5]]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get($this->routeFor('piket-patrol-check', 'index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.summary.rencana', 9)
                ->where('rows.0.summary.target', 5)
                ->where('rows.0.summary.realisasi', 9)
                ->where('rows.0.summary.kinerja', '180%'),
            );

        // The existing On Call piket sheet keeps its own weekend / holiday plan.
        $this->assertSame('pelaksana', LogistikJadwal::sheet('piket')['layout']);
        $this->assertStringContainsString('(On Call)', LogistikJadwal::sheet('piket')['title']);
    }

    public function test_an_unknown_code_is_rejected(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorLogistik, $unit))
            ->post($this->routeFor('shift', 'store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => [['nama' => 'Hidayatmin', 'days' => ['1' => 'R']]]])
            ->assertSessionHasErrors('rows.0.days.1');
    }

    public function test_the_shift_sheet_counts_the_rekap_absensi(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post($this->routeFor('shift', 'store'), $period + ['rows' => [['pic' => 'OFFICER LOGISTIK', 'nama' => 'Hidayatmin', 'days' => ['3' => 'P', '4' => 'P', '5' => 'P', '6' => 'S', '1' => 'OF']]]])
            ->assertRedirect();

        $this->actingAs($user)
            ->get($this->routeFor('shift', 'index', $period))
            ->assertInertia(fn ($page) => $page->where('rows.0.summary', ['P' => 3, 'S' => 1, 'I' => 0, 'C' => 0, 'M' => 0, 'kehadiran' => '75%']));
    }

    public function test_the_ik_sheet_is_yearly(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);

        $this->actingAs($user)
            ->post($this->routeFor('ik', 'store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => [['nama' => 'IK Penerimaan Material', 'pic' => 'Officer', 'days' => ['2' => 'D', '9' => 'R']]]])
            ->assertRedirect();

        $this->assertSame(0, LogistikJadwalRow::query()->where('jadwal', 'ik')->value('month'));

        $this->actingAs($user)
            ->get($this->routeFor('ik', 'index', ['unit_id' => $unit->id, 'month' => 3, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->has('columns', 12)
                ->has('rows', LogistikJadwal::IK_ROWS)
                ->where('rows.0.nama', 'IK Penerimaan Material'),
            );
    }

    public function test_a_maturity_item_keeps_a_single_level(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)
            ->post($this->routeFor('maturity', 'store'), $period + ['rows' => [['section' => 'd1', 'nama' => 'Terdapat data base cataloque material', 'days' => ['0' => 'L', '3' => 'L']]]])
            ->assertRedirect();

        $this->actingAs($user)
            ->get($this->routeFor('maturity', 'index', $period))
            ->assertInertia(fn ($page) => $page->where('rows.0.summary.level', 3));
    }

    public function test_checklist_eviden_photos_are_stored_and_capped(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);

        $this->actingAs($user)
            ->post($this->routeFor('inspeksi-5s5r', 'store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
                'rows' => [[
                    'section' => 'ringkas',
                    'nama' => 'Alat rusak dipisahkan',
                    'days' => ['1' => 'D'],
                    'evidence' => ['logistik/lain/1/bukan-miliknya.jpg'],
                    'evidence_files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
                ]],
            ])
            ->assertRedirect();

        $row = LogistikJadwalRow::query()->where('jadwal', 'inspeksi-5s5r')->firstOrFail();
        $this->assertCount(2, $row->evidence);
        foreach ($row->evidence as $path) {
            $this->assertStringStartsWith("logistik/inspeksi-5s5r/{$unit->id}/", $path);
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_a_role_without_logistik_input_cannot_save(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post($this->routeFor('meeting', 'store'), ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => []])
            ->assertForbidden();
    }

    public function test_auto_fill_5s5r_uses_morning_shift_schedule_and_preserves_done_marks(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($user)
            ->post(route('logistik.jadwal.sheet.auto-fill', ['jadwal' => '5s5r']), $period)
            ->assertRedirect();
        $this->assertSame('warning', session('inertia.flash_data')['toast']['type'] ?? null);

        $pagi = AttendanceCode::query()->firstOrCreate(
            ['code' => 'P'],
            ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true, 'sort_order' => 1, 'is_active' => true],
        );
        $malam = AttendanceCode::query()->firstOrCreate(
            ['code' => 'M'],
            ['label' => 'Malam', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '22:00', 'jam_selesai' => '08:00', 'hitung_hadir' => true, 'sort_order' => 3, 'is_active' => true],
        );
        $off = AttendanceCode::query()->firstOrCreate(
            ['code' => 'OFF'],
            ['label' => 'Libur', 'type' => AttendanceCodeType::Absence, 'jam_mulai' => null, 'jam_selesai' => null, 'hitung_hadir' => false, 'sort_order' => 4, 'is_active' => true],
        );

        $empLogistik = Employee::factory()->forUnit($unit)->create(['name' => 'Petugas Gudang', 'is_active' => true]);
        $schedule = WorkSchedule::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'group_type' => ScheduleGroupType::NonShift,
        ]);

        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $empLogistik->id, 'work_date' => '2026-12-01', 'attendance_code_id' => $pagi->id]);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $empLogistik->id, 'work_date' => '2026-12-02', 'attendance_code_id' => $malam->id]);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $empLogistik->id, 'work_date' => '2026-12-04', 'attendance_code_id' => $pagi->id]);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $empLogistik->id, 'work_date' => '2026-12-05', 'attendance_code_id' => $off->id]);

        $this->actingAs($user)
            ->post(route('logistik.jadwal.sheet.auto-fill', ['jadwal' => '5s5r']), $period + [
                'rows' => [
                    [
                        'section' => 'harian',
                        'nama' => 'Pelaksanaan Program 5S 5R Area Gudang',
                        'pic' => 'Petugas Gudang',
                        'employee_id' => $empLogistik->id,
                        'days' => ['1' => 'D', '2' => 'R', '5' => 'R'],
                    ],
                ],
            ])
            ->assertRedirect();
        $this->assertSame('success', session('inertia.flash_data')['toast']['type'] ?? null);

        $row = LogistikJadwalRow::query()
            ->where('unit_id', $unit->id)
            ->where('jadwal', '5s5r')
            ->where('year', 2026)
            ->where('month', 12)
            ->firstOrFail();

        $this->assertSame(['1' => 'D', '4' => 'R'], $row->days);
    }

    public function test_auto_fill_piket_sheets_marks_only_monday_and_friday_morning_shifts(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $pagi = AttendanceCode::query()->firstOrCreate(
            ['code' => 'P'],
            ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true, 'sort_order' => 1, 'is_active' => true],
        );
        $employee = Employee::factory()->forUnit($unit)->create(['name' => 'Officer Logistik', 'position' => 'Officer Logistik', 'is_active' => true]);
        $schedule = WorkSchedule::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::NonShift]);
        // Senin 7, Selasa 8, Rabu 9, Jumat 11, Senin 14 Desember 2026 — all Pagi.
        foreach (['07', '08', '09', '11', '14'] as $day) {
            WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => "2026-12-{$day}", 'attendance_code_id' => $pagi->id]);
        }

        foreach (['piket-patrol-check', 'piket', '5s5r'] as $sheet) {
            $this->actingAs($user)
                ->post(route('logistik.jadwal.sheet.auto-fill', ['jadwal' => $sheet]), $period + [
                    'rows' => [['nama' => 'OFFICER LOGISTIK & GUDANG', 'employee_id' => $employee->id, 'days' => ['8' => 'R', '9' => 'D']]],
                ])
                ->assertRedirect();
            $this->assertSame('success', session('inertia.flash_data')['toast']['type'] ?? null);

            $row = LogistikJadwalRow::query()->where('unit_id', $unit->id)->where('jadwal', $sheet)->firstOrFail();
            $this->assertSame(['7' => 'R', '9' => 'D', '11' => 'R', '14' => 'R'], $row->days, $sheet);
        }

        // Without a posted row the saved / default row is used, still Senin & Jumat only.
        LogistikJadwalRow::query()->where('jadwal', 'piket')->delete();
        $this->actingAs($user)->post(route('logistik.jadwal.sheet.auto-fill', ['jadwal' => 'piket']), $period)->assertRedirect();
        $this->assertSame(['7' => 'R', '11' => 'R', '14' => 'R'], LogistikJadwalRow::query()->where('jadwal', 'piket')->firstOrFail()->days);
    }

    public function test_a_patrol_tidak_normal_keeps_its_keterangan_and_prints_it(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($user)
            ->post($this->routeFor('patrol-check', 'store'), $period + [
                'rows' => [[
                    'nama' => 'APAR & Proteksi Kebakaran',
                    'days' => ['3' => 'T', '4' => 'N'],
                    // The note of a day that is not T is dropped.
                    'day_notes' => ['3' => ' Tekanan APAR di bawah batas ', '4' => 'tidak dipakai'],
                ]],
            ])
            ->assertRedirect();

        $row = LogistikJadwalRow::query()->where('jadwal', 'patrol-check')->firstOrFail();
        $this->assertSame(['3' => 'Tekanan APAR di bawah batas'], $row->day_notes);

        $this->actingAs($user)
            ->get($this->routeFor('patrol-check', 'index', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.day_notes.3', 'Tekanan APAR di bawah batas'));

        $controller = app(JadwalSheetController::class);
        [$view, $data] = $controller->pdfView('patrol-check', $unit, 12, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('KETERANGAN TIDAK NORMAL', $html);
        $this->assertStringContainsString('Tekanan APAR di bawah batas', $html);
    }

    public function test_auto_fill_is_not_offered_on_the_other_sheets(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorLogistik, $unit);

        $this->actingAs($user)
            ->post('/logistik/jadwal/meeting/auto-fill', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026])
            ->assertNotFound();
    }
}
