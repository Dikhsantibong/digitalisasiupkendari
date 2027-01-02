<?php

namespace Tests\Feature\Operasi;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Operasi\PatrolCheckMesinController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPatrolCheckTemplate;
use App\Models\OperasiReportDocument;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Operasi\OperasiReportTables;
use App\Services\Reports\OrientationPdfMerger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PatrolCheckMesinTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    public function test_super_admin_can_view_patrol_check_mesin_page(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Containerized Poasia', 'is_active' => true]);

        $response = $this->actingAs($superAdmin)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'nama_mesin' => 'Cummins #8',
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('operasi/input/patrol-check-mesin/index')
            ->has('unit')
            ->has('items', 29)
            ->where('daysInMonth', 31)
            ->where('filters.unit_id', $unit->id)
            ->where('filters.year', 2026)
            ->where('filters.month', 8)
            ->where('filters.nama_mesin', 'Cummins #8')
            ->where('items.0.peralatan', 'Lube Oil Line Pipe')
        );
    }

    public function test_unit_user_can_only_access_their_unit(): void
    {
        $unit1 = Unit::factory()->create(['name' => 'Unit 1', 'is_active' => true]);
        $unit2 = Unit::factory()->create(['name' => 'Unit 2', 'is_active' => true]);

        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit1);

        // Accessing unit1 succeeds
        $response = $this->actingAs($user)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit1->id,
            'year' => 2026,
            'month' => 8,
        ]));
        $response->assertOk();

        // Accessing unit2 is forbidden
        $responseForbidden = $this->actingAs($user)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit2->id,
            'year' => 2026,
            'month' => 8,
        ]));
        $responseForbidden->assertForbidden();
    }

    public function test_can_save_and_retrieve_patrol_check_mesin(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['is_active' => true]);

        $payload = [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'nama_mesin' => 'Cummins #8',
            'items' => [
                [
                    'no' => 1,
                    'system' => 'LUBRICATING SYSTEM',
                    'peralatan' => 'Lube Oil Line Pipe',
                    'checks' => ['1' => 'N', '2' => 'N', '3' => 'T'],
                    'findings' => [
                        '3' => ['catatan' => 'Rembesan oli pada lube line.', 'tindak_lanjut' => 'flm'],
                    ],
                ],
                [
                    'no' => 2,
                    'system' => 'LUBRICATING SYSTEM',
                    'peralatan' => 'Oil Line STC',
                    'checks' => ['1' => 'N', '2' => 'N'],
                ],
            ],
            'shift_pagi' => ['1' => 'D', '2' => 'D', '3' => 'C'],
            'shift_sore' => ['1' => 'C', '2' => 'C', '3' => 'A'],
            'shift_malam' => ['1' => 'B', '2' => 'A', '3' => 'D'],
            'catatan' => 'Hari ke-3 ditemukan rembesan oli pada lube line.',
        ];

        // The Tidak Normal day needs its foto eviden (user, 2026-12-28).
        $this->actingAs($superAdmin)->post(route('operasi.input.patrol-check-mesin.store'), $payload)
            ->assertSessionHasErrors(['items.0.findings.3.eviden' => 'Foto eviden wajib diunggah: Lube Oil Line Pipe tanggal 3.']);
        $this->assertDatabaseCount('operasi_patrol_check_mesins', 0);

        $response = $this->actingAs($superAdmin)->post(route('operasi.input.patrol-check-mesin.store'), $payload + [
            'finding_files' => [0 => [3 => UploadedFile::fake()->image('eviden.jpg')]],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertSame('success', session('inertia.flash_data')['toast']['type'] ?? null);

        $this->assertDatabaseHas('operasi_patrol_check_mesins', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'nama_mesin' => 'Cummins #8',
            'catatan' => 'Hari ke-3 ditemukan rembesan oli pada lube line.',
        ]);

        $record = OperasiPatrolCheckMesin::where('unit_id', $unit->id)->first();
        $this->assertNotNull($record);
        $this->assertEquals('D', $record->shift_pagi['1'] ?? null);
        $this->assertEquals('N', $record->items[0]['checks']['1'] ?? null);
        $this->assertEquals('T', $record->items[0]['checks']['3'] ?? null);
        Storage::disk('public')->assertExists($record->items[0]['findings']['3']['eviden']);

        // The saved photo is kept by its path and cannot be taken off; without it the day must be Normal.
        $payload['items'][0]['findings']['3']['eviden'] = $record->items[0]['findings']['3']['eviden'];
        $this->actingAs($superAdmin)->post(route('operasi.input.patrol-check-mesin.store'), $payload)->assertSessionHasNoErrors();
        $payload['items'][0]['findings']['3']['eviden'] = null;
        $this->actingAs($superAdmin)->post(route('operasi.input.patrol-check-mesin.store'), $payload)->assertSessionHasErrors('items.0.findings.3.eviden');
        Storage::disk('public')->assertExists($record->items[0]['findings']['3']['eviden']);

        // A month saved without a photo before the rule stays savable.
        $items = $record->items;
        unset($items[0]['findings']['3']['eviden']);
        $record->update(['items' => $items]);
        $this->actingAs($superAdmin)->post(route('operasi.input.patrol-check-mesin.store'), $payload)->assertSessionHasNoErrors();
    }

    public function test_can_download_pdf_patrol_check_mesin(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);

        OperasiPatrolCheckMesin::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'nama_mesin' => 'Cummins #8',
            'items' => [
                [
                    'no' => 1,
                    'system' => 'LUBRICATING SYSTEM',
                    'peralatan' => 'Lube Oil Line Pipe',
                    'checks' => ['1' => 'N'],
                ],
            ],
            'shift_pagi' => ['1' => 'D'],
            'shift_sore' => ['1' => 'C'],
            'shift_malam' => ['1' => 'B'],
            'catatan' => 'Kondisi normal',
            'input_by' => $superAdmin->id,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('operasi.input.patrol-check-mesin.pdf', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'nama_mesin' => 'Cummins #8',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type') ?? '');
    }

    /**
     * User (2027-01-02): the ticks of the monthly sheet have the green background
     * of the other check sheets, Tidak Normal a red one. The NOTE of a full month
     * used to be alone on a second page.
     */
    public function test_report_colours_the_monthly_ticks_and_keeps_a_full_month_on_one_page(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        $checks = array_fill_keys(array_map(strval(...), range(1, 31)), 'N');

        OperasiPatrolCheckMesin::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'nama_mesin' => 'Cummins #8',
            'items' => array_map(
                fn (array $item): array => [...$item, 'checks' => $item['no'] === 3 ? array_replace($checks, [9 => 'T', 10 => '']) : $checks],
                OperasiPatrolCheckMesin::DEFAULT_ITEMS,
            ),
        ]);

        $lampiran = app(OperasiReportTables::class)->lampiran($unit, 12, 2026);

        $this->assertSame(count(OperasiPatrolCheckMesin::DEFAULT_ITEMS) * 31 - 2, substr_count($lampiran['html'], '<td class="marked">✓</td>'));
        $this->assertSame(1, substr_count($lampiran['html'], '<td class="marked-trouble">✓</td>'));
        $this->assertMatchesRegularExpression('/\.marked\s*\{\s*background-color: #bbf7d0;/', $lampiran['css']);
        $this->assertMatchesRegularExpression('/\.marked-trouble\s*\{\s*background-color: #fca5a5;/', $lampiran['css']);

        // The second machine of a month: the sheet without the heading of the Lampiran.
        $sheet = substr($lampiran['html'], (int) strpos($lampiran['html'], '<div class="op-v-'));
        $pdf = app(OrientationPdfMerger::class)->renderSections(
            view('operasi.laporan.styles')->render().$lampiran['css'],
            '<div class="op-section op-landscape">'.$sheet,
            'op-section',
            'op-landscape',
            'Footer',
        );
        $this->assertSame(1, preg_match_all('#/Type\s*/Page(?![s\w])#', $pdf));
    }

    public function test_pltd_poasia_uses_checklist_format_with_two_shift_entries_tn_note_rule_and_no_signatures(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-POASIA', 'name' => 'PLTD Poasia', 'is_active' => true]);
        $poasiaTemplate = OperasiPatrolCheckTemplate::query()->where('code', 'poasia-checklist')->firstOrFail();
        $machine = Machine::factory()->forUnit($unit)->create([
            'name' => 'MIRRLEES #1',
            'is_active' => true,
            'patrol_check_template_id' => $poasiaTemplate->id,
        ]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $employee = Employee::factory()->forUnit($unit)->create([
            'user_id' => $operator->id,
            'name' => 'Muh. Zainuddin',
            'position' => 'Operator',
            'regu' => 'A',
            'is_active' => true,
        ]);
        $pagiCode = AttendanceCode::query()->firstOrCreate(
            ['code' => 'P'],
            ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true, 'sort_order' => 1, 'is_active' => true],
        );
        $schedule = WorkSchedule::query()->create([
            'unit_id' => $unit->id,
            'group_type' => ScheduleGroupType::Shift,
            'year' => 2026,
            'month' => 11,
        ]);
        WorkScheduleEntry::query()->create([
            'work_schedule_id' => $schedule->id,
            'employee_id' => $employee->id,
            'work_date' => '2026-11-23',
            'attendance_code_id' => $pagiCode->id,
            'regu' => 'A',
        ]);

        // Even if an older monthly record exists for that machine, an assigned checklist template takes precedence.
        OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'year' => 2026,
            'month' => 11,
            'format' => OperasiPatrolCheckMesin::FORMAT_MONTHLY,
            'items' => [['no' => 1, 'system' => 'OLD', 'peralatan' => 'Old Monthly Row', 'checks' => []]],
        ]);

        // 1. Opening Patrol Check on PLTD Poasia resolves checklist template (25 rows) and user's shift & operator name.
        $pageItems = [];
        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 11,
            'machine_id' => $machine->id,
            'tanggal' => '2026-11-23',
        ]))
            ->assertOk()
            ->assertInertia(function ($page) use (&$pageItems): void {
                $page->where('patrol_format', 'checklist')
                    ->where('patrol_meta.form_number', 'POA-OPR-CHK-01')
                    ->where('active_entry.shift', 'Shift A (Pagi)')
                    ->where('active_entry.operator_name', 'Muh. Zainuddin')
                    ->has('items', 25)
                    ->where('items.0.system', 'MESIN')
                    ->where('items.0.peralatan', 'Block Cam')
                    ->where('items.0.applicable.getar', true)
                    ->where('items.0.applicable.tek_level', false)
                    ->where('items.24.system', 'ALAT BANTU')
                    ->where('items.24.peralatan', 'COC Mirrlees 01/02/04/05');
                $pageItems = $page->toArray()['props']['items'];
            });

        // 2. Marking a row TN without a note must fail validation ("Kolom TN wajib diberi catatan/tindakan awal").
        $invalidItems = $pageItems;
        $invalidItems[0]['status'] = 'TN';
        $invalidItems[0]['tindak_lanjut'] = 'flm';
        $invalidItems[0]['catatan'] = '';

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'tanggal' => '2026-11-23',
            'shift' => 'Pagi',
            'jam' => '08:30',
            'operator_name' => 'Andi Operator',
            'items' => $invalidItems,
            'catatan' => '',
        ])->assertSessionHasErrors('items.0.catatan');

        // 3. Submit 1st valid check in Shift Pagi (including TN note, eviden photo & masked inapplicable check).
        Storage::fake('public');
        $savedReportDoc = OperasiReportDocument::query()->create([
            'unit_id' => $unit->id,
            'report_code' => 'bulanan',
            'engine_id' => $machine->id,
            'month' => 11,
            'year' => 2026,
            'format' => 'html',
            'content_version' => 10,
            'content_html' => '<div class="op-section op-landscape" id="sec-4-12"><p>OLD PATROL CHECK</p></div><div class="page-break"></div><div class="op-section op-landscape" id="sec-4-13"><p>SEC 13</p></div>',
        ]);

        $validItems1 = $pageItems;
        $validItems1[0]['checked'] = ['getar' => true, 'bunyi' => true, 'suhu' => true, 'tek_level' => true, 'bocor_visual' => true];
        $validItems1[0]['status'] = 'TN';
        $validItems1[0]['tindak_lanjut'] = 'flm';
        $validItems1[0]['catatan'] = 'Getaran slightly tinggi, monitoring lanjut';
        $validItems1[0]['eviden_file'] = UploadedFile::fake()->image('eviden-block-cam.jpg', 320, 240);
        // A Normal (N) row even if sent with a stray note gets cleared server-side.
        $validItems1[1]['status'] = 'N';
        $validItems1[1]['catatan'] = 'Harus dikosongkan karena Normal';
        foreach (array_slice($validItems1, 2) as $k => $row) {
            $validItems1[$k + 2]['status'] = 'N';
        }

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'tanggal' => '2026-11-23',
            'shift' => 'Pagi',
            'jam' => '08:30',
            'operator_name' => 'Andi Operator',
            'items' => $validItems1,
            'catatan' => 'Segera lapor ke HAR jika berlanjut',
        ])->assertRedirect();

        // 4. Submit 2nd valid check in same Shift Pagi (min 2x per shift).
        $validItems2 = $pageItems;
        foreach ($validItems2 as $k => $row) {
            $validItems2[$k]['status'] = 'N';
        }
        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'tanggal' => '2026-11-23',
            'shift' => 'Pagi',
            'jam' => '13:30',
            'operator_name' => 'Andi Operator',
            'items' => $validItems2,
            'catatan' => 'Kembali normal setelah penyetelan',
        ])->assertRedirect();

        $parent = OperasiPatrolCheckMesin::query()->where('unit_id', $unit->id)->where('nama_mesin', $machine->name)->sole();
        $this->assertSame('checklist', $parent->format);
        $entries = OperasiPatrolCheckEntry::query()->where('patrol_check_mesin_id', $parent->id)->orderBy('jam')->get();
        $this->assertCount(2, $entries);
        // Shift & operator are resolved automatically from the logged-in user's shift schedule & employee profile.
        $this->assertSame('Shift A (Pagi)', $entries[0]->shift);
        $this->assertSame('Muh. Zainuddin', $entries[0]->operator_name);
        // Server enforces applicability mask: Block Cam tek_level stays false.
        $this->assertFalse($entries[0]->items[0]['checked']['tek_level']);
        $this->assertTrue($entries[0]->items[0]['checked']['getar']);
        $this->assertSame('TN', $entries[0]->items[0]['status']);
        $this->assertNotEmpty($entries[0]->items[0]['eviden']);
        Storage::disk('public')->assertExists($entries[0]->items[0]['eviden']);
        // Normal row has no follow-up note or eviden.
        $this->assertSame('', $entries[0]->items[1]['catatan']);
        $this->assertNull($entries[0]->items[1]['eviden']);

        // Saved Laporan Project document (#sec-4-12) is automatically updated with the new Patrol Check recap
        // (findings, no photos — the full form with eviden is a Lampiran of the downloaded PDF).
        $savedReportDoc->refresh();
        $this->assertStringNotContainsString('OLD PATROL CHECK', (string) $savedReportDoc->content_html);
        $this->assertStringContainsString('Getaran slightly tinggi, monitoring lanjut', (string) $savedReportDoc->content_html);
        $this->assertStringNotContainsString('data:image/', (string) $savedReportDoc->content_html);
        $this->assertStringContainsString('SEC 13', (string) $savedReportDoc->content_html);

        // 5. PDF output succeeds and has logos, form code, embedded eviden, no signature section.
        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.pdf', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 11,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
        ]))->assertOk()->assertHeader('content-type', 'application/pdf');

        [, $pdfData] = app(PatrolCheckMesinController::class)
            ->pdfView($unit, 2026, 11, $machine->id, $machine->name);
        $rendered = view('operasi.input.patrol-check-mesin-pdf', $pdfData)->render();
        $this->assertStringContainsString('POA-OPR-CHK-01', $rendered);
        $this->assertStringContainsString('Block Cam', $rendered);
        $this->assertStringContainsString('chk-eviden-img', $rendered);
        $this->assertStringNotContainsString('Mengetahui,', $rendered);
        $this->assertStringNotContainsString('Koordinator Operasi', $rendered);

        // 6. Deleting all entries removes the parent record and eviden files too.
        $evidenPath = $entries[0]->items[0]['eviden'];
        foreach ($entries as $entry) {
            $this->actingAs($operator)
                ->delete(route('operasi.input.patrol-check-mesin.entry.destroy', $entry))
                ->assertRedirect();
        }
        Storage::disk('public')->assertMissing($evidenPath);
        $this->assertDatabaseCount('operasi_patrol_check_entries', 0);
        $this->assertDatabaseMissing('operasi_patrol_check_mesins', ['id' => $parent->id]);
    }

    public function test_checklist_and_monthly_tn_require_follow_up_and_sync_to_flm_non_rutin_and_cm_abnormal(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['code' => 'PLTD-POASIA', 'name' => 'PLTD Poasia', 'is_active' => true]);
        $poasiaTemplate = OperasiPatrolCheckTemplate::query()->where('code', 'poasia-checklist')->firstOrFail();
        $machine = Machine::factory()->forUnit($unit)->create([
            'name' => 'MIRRLEES #1',
            'is_active' => true,
            'patrol_check_template_id' => $poasiaTemplate->id,
        ]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->forUnit($unit)->create([
            'user_id' => $operator->id,
            'name' => 'Muh. Zainuddin',
            'position' => 'Operator',
            'regu' => 'A',
            'is_active' => true,
        ]);

        $pageItems = [];
        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 11, 'machine_id' => $machine->id, 'tanggal' => '2026-11-12',
        ]))->assertInertia(function ($page) use (&$pageItems): void {
            $pageItems = $page->toArray()['props']['items'];
        });

        // 1. TN without tindak_lanjut must fail validation.
        $missingTl = $pageItems;
        $missingTl[0]['status'] = 'TN';
        $missingTl[0]['catatan'] = 'Bocor oli';
        $missingTl[0]['tindak_lanjut'] = '';
        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'tanggal' => '2026-11-12',
            'shift' => 'Pagi',
            'jam' => '09:00',
            'operator_name' => 'Muh. Zainuddin',
            'items' => $missingTl,
        ])->assertSessionHasErrors('items.0.tindak_lanjut');

        // 2. Save with item 0 -> FLM, item 1 -> CM, with photos.
        $items = $pageItems;
        $items[0]['status'] = 'TN';
        $items[0]['tindak_lanjut'] = 'flm';
        $items[0]['catatan'] = 'Baut penutup longgar';
        $items[0]['eviden_file'] = UploadedFile::fake()->image('flm.jpg');

        $items[1]['status'] = 'TN';
        $items[1]['tindak_lanjut'] = 'cm';
        $items[1]['catatan'] = 'Generator bergetar tinggi';
        $items[1]['eviden_file'] = UploadedFile::fake()->image('cm.jpg');

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'tanggal' => '2026-11-12',
            'shift' => 'Shift A (Pagi)',
            'jam' => '09:00',
            'operator_name' => 'Muh. Zainuddin',
            'items' => $items,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $flmRow = OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->sole();
        $this->assertSame(OperasiFlmMonitoring::KATEGORI_NON_RUTIN, $flmRow->kategori);
        $this->assertSame('MIRRLEES #1 — Block Cam', $flmRow->mesin);
        $this->assertSame('Baut penutup longgar', $flmRow->masalah);
        $this->assertNotNull($flmRow->foto_awal);
        Storage::disk('public')->assertExists($flmRow->foto_awal);

        // HAR FLM dari Operator also sees Non Rutin label.
        $harTl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);
        $this->actingAs($harTl)->get(route('har.flm-operasi.index', ['unit_id' => $unit->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.kategori', 'non_rutin'));

        // Jadwal FLM Non Rutin for Shift A on day 12 is marked '1'.
        $nonRutinMarkA = OperasiFlmJadwal::query()
            ->where('unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 11)
            ->where('section', 'non_rutin')
            ->where('row_type', 'mark')
            ->where('shift', 'A')
            ->firstOrFail();
        $this->assertSame('1', $nonRutinMarkA->days['12'] ?? null);

        // Kondisi Abnormal has CM record.
        $cmRow = KondisiAbnormal::query()->where('unit_id', $unit->id)->sole();
        $this->assertSame(1, (int) $cmRow->is_abnormal);
        $this->assertTrue($cmRow->tl_pendek_sr);
        $this->assertStringContainsString('MIRRLEES #1 · Generator — Generator bergetar tinggi', (string) $cmRow->uraian_kondisi);
        $this->assertNotNull($cmRow->eviden);
        Storage::disk('public')->assertExists($cmRow->eviden);

        // 3. Re-save: switch item 0 FLM -> CM, and switch item 1 CM -> N.
        $entry = OperasiPatrolCheckEntry::query()->sole();
        $updated = $entry->items;
        $updated[0]['tindak_lanjut'] = 'cm';
        $updated[1]['status'] = 'N';
        $updated[1]['tindak_lanjut'] = '';
        $updated[1]['catatan'] = '';
        $updated[1]['eviden'] = null;

        $oldFlmPhoto = $flmRow->foto_awal;
        $oldCmPhoto = $cmRow->eviden;

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'entry_id' => $entry->id,
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'tanggal' => '2026-11-12',
            'shift' => 'Shift A (Pagi)',
            'jam' => '09:00',
            'operator_name' => 'Muh. Zainuddin',
            'items' => $updated,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, OperasiFlmMonitoring::query()->where('unit_id', $unit->id)->count());
        Storage::disk('public')->assertMissing($oldFlmPhoto);
        Storage::disk('public')->assertMissing($oldCmPhoto);
        $this->assertArrayNotHasKey('12', $nonRutinMarkA->fresh()->days ?? []);

        $newCm = KondisiAbnormal::query()->where('unit_id', $unit->id)->sole();
        $this->assertStringContainsString('MIRRLEES #1 · Block Cam — Baut penutup longgar', (string) $newCm->uraian_kondisi);

        // 4. Deleting entry removes linked CM record and its copied photo.
        $newCmPhoto = $newCm->eviden;
        $this->actingAs($operator)->delete(route('operasi.input.patrol-check-mesin.entry.destroy', $entry))->assertRedirect();
        $this->assertSame(0, KondisiAbnormal::query()->where('unit_id', $unit->id)->count());
        Storage::disk('public')->assertMissing($newCmPhoto);

        // 5. Monthly format also validates T without tindak_lanjut.
        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 11,
            'nama_mesin' => 'Cummins #8',
            'items' => [
                [
                    'no' => 1,
                    'system' => 'LUBRICATING SYSTEM',
                    'peralatan' => 'Lube Oil Line Pipe',
                    'checks' => ['4' => 'T'],
                    'findings' => ['4' => ['catatan' => 'Bocor kecil', 'tindak_lanjut' => '']],
                ],
            ],
        ])->assertSessionHasErrors('items.0.findings.4.tindak_lanjut');
    }

    public function test_monthly_payload_json_finding_photo_and_checklist_preserves_existing_photo_on_resave(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['code' => 'PLTD-POASIA', 'name' => 'PLTD Poasia', 'is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'Cummins #9', 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        // 1. Monthly store with payload_json + finding_files.
        $monthlyPayload = [
            'items' => [
                [
                    'no' => 1,
                    'system' => 'LUBRICATING SYSTEM',
                    'peralatan' => 'Oil Cooler',
                    'checks' => ['4' => 'T'],
                    'findings' => ['4' => ['catatan' => 'Rembesan halus', 'tindak_lanjut' => 'flm']],
                ],
            ],
            'shift_pagi' => ['4' => 'A'],
            'shift_sore' => [],
            'shift_malam' => [],
            'catatan' => 'Catatan bulanan',
        ];

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 9,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'payload_json' => json_encode($monthlyPayload, JSON_THROW_ON_ERROR),
            'finding_files' => [0 => ['4' => UploadedFile::fake()->image('finding.jpg')]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $monthlyRecord = OperasiPatrolCheckMesin::query()
            ->where('unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 9)
            ->sole();
        $savedPath = $monthlyRecord->items[0]['findings']['4']['eviden'] ?? null;
        $this->assertIsString($savedPath);
        Storage::disk('public')->assertExists($savedPath);

        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 9,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
        ]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('items.0.findings.4.eviden_url', fn (string $url): bool => str_starts_with($url, '/media/public/operasi-patrol-check/')),
        );

        // 2. Checklist format preserves existing photo when re-saving without re-uploading.
        $poasiaTemplate = OperasiPatrolCheckTemplate::query()->where('code', 'poasia-checklist')->firstOrFail();
        $chkMachine = Machine::factory()->forUnit($unit)->create([
            'name' => 'MIRRLEES #2',
            'is_active' => true,
            'patrol_check_template_id' => $poasiaTemplate->id,
        ]);

        $templateItems = [];
        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 11,
            'machine_id' => $chkMachine->id,
            'tanggal' => '2026-11-15',
        ]))->assertInertia(function ($page) use (&$templateItems): void {
            $templateItems = $page->toArray()['props']['items'];
        });

        $firstSaveItems = $templateItems;
        $firstSaveItems[0]['status'] = 'TN';
        $firstSaveItems[0]['tindak_lanjut'] = 'flm';
        $firstSaveItems[0]['catatan'] = 'Foto awal';
        $firstSaveItems[0]['eviden_file'] = UploadedFile::fake()->image('chk.jpg');

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'unit_id' => $unit->id,
            'machine_id' => $chkMachine->id,
            'nama_mesin' => $chkMachine->name,
            'tanggal' => '2026-11-15',
            'shift' => 'Shift A',
            'jam' => '08:15',
            'operator_name' => 'Op Checklist',
            'items' => $firstSaveItems,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $entry = OperasiPatrolCheckEntry::query()->sole();
        $chkPhoto = $entry->items[0]['eviden'] ?? null;
        $this->assertIsString($chkPhoto);
        Storage::disk('public')->assertExists($chkPhoto);

        // Re-save without sending eviden_file (keep existing path via eviden string).
        $resaveItems = $entry->items;
        $resaveItems[0]['catatan'] = 'Catatan diperbarui tanpa hapus foto';

        $this->actingAs($operator)->post(route('operasi.input.patrol-check-mesin.store'), [
            'patrol_format' => 'checklist',
            'entry_id' => $entry->id,
            'unit_id' => $unit->id,
            'machine_id' => $chkMachine->id,
            'nama_mesin' => $chkMachine->name,
            'tanggal' => '2026-11-15',
            'shift' => 'Shift A',
            'jam' => '08:20:30',
            'operator_name' => 'Op Checklist',
            'items' => $resaveItems,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $entry->refresh();
        $this->assertSame($chkPhoto, $entry->items[0]['eviden'] ?? null);
        $this->assertSame('Catatan diperbarui tanpa hapus foto', $entry->items[0]['catatan'] ?? null);
        Storage::disk('public')->assertExists($chkPhoto);
    }
}
