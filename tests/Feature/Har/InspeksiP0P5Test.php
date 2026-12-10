<?php

namespace Tests\Feature\Har;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Http\Controllers\Har\InspeksiP0P5Controller;
use App\Models\Employee;
use App\Models\HarInspeksiP0P5;
use App\Models\HarJadwalP0P5;
use App\Models\Machine;
use App\Models\Unit;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Har\P0P5Formulir;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Support\HarP0P5Items;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Pemeriksaan P0 - P5 / Job Card Pemeliharaan (user 2026-12-02).
 */
class InspeksiP0P5Test extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true, 'code' => 'PLTD-POASIA-CONT', 'name' => 'PLTD Poasia Containerized']);
        $this->machine = Machine::factory()->forUnit($this->unit)->create(['name' => 'CUMMINS #6', 'is_active' => true]);
        HarJadwalP0P5::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $this->machine->id,
            'year' => 2026,
            'month' => 7,
            'rencana' => ['8' => 'P1', '22' => 'P2'],
            'realisasi' => ['8' => 'P3'],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function period(array $extra = []): array
    {
        return ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'month' => 7, 'year' => 2026, ...$extra];
    }

    public function test_the_columns_are_the_planned_dates_and_the_items_follow_the_unit(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);

        $this->actingAs($user)
            ->get(route('har.input.p0-p5.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/input/p0-p5/index')
                ->has('items', 12)
                ->where('items.0', 'Oil Engine Level (Batas Permukaan Oli Mesin)')
                ->has('days', 2)
                ->where('days.0.day', 8)
                ->where('days.0.code', 'P1')
                ->where('days.1.day', 22)
                ->where('days.1.done', false)
                ->where('can_write', true),
            );

        $poasia = new Unit(['code' => 'PLTD-POASIA']);
        $this->assertCount(14, HarP0P5Items::forUnit($poasia));
        $this->assertSame('Memeriksa kondisi kubikel', HarP0P5Items::forUnit($poasia)[11]);
    }

    public function test_saving_a_date_marks_the_jadwal_realisasi_and_clearing_it_removes_the_mark(): void
    {
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);
        $items = HarP0P5Items::forUnit($this->unit);

        $this->actingAs($harmes)
            ->post(route('har.input.p0-p5.store'), $this->period(['days' => [
                ['day' => 22, 'results' => [$items[0] => 'N', $items[1] => 'T', 'Item asing' => 'N', $items[2] => 'X'], 'mulai' => '08:30', 'selesai' => '11:30'],
                ['day' => 8, 'results' => [$items[0] => 'N']],
                ['day' => 9, 'results' => [$items[0] => 'N']], // not planned
            ]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $saved = HarInspeksiP0P5::query()->whereDate('inspection_date', '2026-07-22')->sole();
        $this->assertSame([$items[0] => 'N', $items[1] => 'T'], $saved->results);
        $this->assertSame('P2', $saved->code);
        $this->assertSame('08:30', $saved->mulai);
        $this->assertSame(2, HarInspeksiP0P5::query()->count());

        $plan = HarJadwalP0P5::query()->sole();
        // Day 22 follows the rencana; the realisasi typed by hand on day 8 is kept.
        $this->assertSame('P2', $plan->realisasi['22']);
        $this->assertSame('P3', $plan->realisasi['8']);

        $this->actingAs($harmes)
            ->post(route('har.input.p0-p5.store'), $this->period(['days' => [['day' => 22, 'results' => []]]]))
            ->assertSessionHasNoErrors();

        $this->assertFalse(HarInspeksiP0P5::query()->whereDate('inspection_date', '2026-07-22')->exists());
        $this->assertArrayNotHasKey('22', HarJadwalP0P5::query()->sole()->realisasi);
    }

    public function test_a_planned_date_is_a_task_for_pemeliharaan_until_it_is_filled(): void
    {
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $harmes->id, 'position' => 'Harmes', 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $operator->id, 'position' => 'Operator', 'is_active' => true]);

        $at = Carbon::parse('2026-07-22 09:00', 'Asia/Makassar');
        Carbon::setTestNow($at);

        $tasks = collect(app(ScheduleTaskTracker::class)->forUser($harmes, $at))->where('table_key', 'har:p0-p5')->values();
        $this->assertCount(1, $tasks);
        $this->assertFalse($tasks[0]['completed']);
        $this->assertStringContainsString('/har/input/p0-p5', (string) $tasks[0]['url']);
        $this->assertStringContainsString('day=22', (string) $tasks[0]['url']);
        $this->assertCount(0, collect(app(ScheduleTaskTracker::class)->forUser($operator, $at))->where('table_key', 'har:p0-p5'));

        $this->actingAs($harmes)
            ->post(route('har.input.p0-p5.store'), $this->period(['days' => [['day' => 22, 'results' => [HarP0P5Items::CONTAINERIZED[0] => 'N']]]]))
            ->assertSessionHasNoErrors();

        // Day 22 is a P2: its Formulir Pemeliharaan are due too (user, 2026-12-11), so the task stays open until they are saved.
        $open = collect(app(ScheduleTaskTracker::class)->forUser($harmes, $at))->where('table_key', 'har:p0-p5')->values();
        $this->assertFalse($open[0]['completed']);
        $this->assertSame(P0P5Formulir::RULES['P2'], array_column($open[0]['forms'], 'slug'));
        $this->assertSame([false], array_values(array_unique(array_column($open[0]['forms'], 'done'))));
        $this->assertStringContainsString('/har/formulir-pemeliharaan/prelube-test?', (string) $open[0]['forms'][0]['url']);
        $this->assertStringContainsString('test_date=2026-07-22', (string) $open[0]['forms'][0]['url']);

        foreach (P0P5Formulir::RULES['P2'] as $slug) {
            $this->saveFormulir($slug, '2026-07-22');
        }

        $done = collect(app(ScheduleTaskTracker::class)->forUser($harmes, $at))->where('table_key', 'har:p0-p5')->values();
        $this->assertTrue($done[0]['completed']);
        $this->assertSame([true], array_values(array_unique(array_column($done[0]['forms'], 'done'))));
    }

    public function test_p3_to_p5_ask_for_their_own_formulir_and_p0_for_none(): void
    {
        $this->assertSame(['prelube-test', 'hydrotest', 'timing-injection-pump', 'axial-conrod', 'motor-current', 'battery-voltage'], P0P5Formulir::slugsFor('P1'));
        $this->assertSame(['prelube-test', 'hydrotest', 'timing-injection-pump', 'axial-conrod', 'clearance-valve', 'injector-pressure', 'crankshaft-deflection', 'counter-weight'], P0P5Formulir::slugsFor('p4'));
        $this->assertSame(P0P5Formulir::slugsFor('P4'), P0P5Formulir::slugsFor('P5'));
        $this->assertSame([], P0P5Formulir::slugsFor('P0'));

        $this->saveFormulir('clearance-valve', '2026-07-08');
        $forms = collect(P0P5Formulir::forTask('P3', $this->unit->id, $this->machine->id, '2026-07-08'))->keyBy('slug');
        $this->assertTrue($forms['clearance-valve']['done']);
        $this->assertFalse($forms['injector-pressure']['done']);
        $this->assertSame([], P0P5Formulir::forTask('P0', $this->unit->id, $this->machine->id, '2026-07-08'));
    }

    private function saveFormulir(string $slug, string $date): void
    {
        $required = [
            'axial-conrod' => ['measurements'], 'clearance-valve' => ['measurements'], 'injector-pressure' => ['measurements'],
            'crankshaft-deflection' => ['measurements'], 'counter-weight' => ['measurements'], 'motor-current' => ['items'],
            'battery-voltage' => ['cells_24v', 'cells_110v', 'charging_conditions'],
        ][$slug] ?? ['checklist_items'];
        $model = P0P5Formulir::FORMULIR[$slug][1];
        $model::query()->forceCreate([
            'unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => $date,
            ...array_fill_keys($required, []),
        ]);
    }

    public function test_the_job_card_pdf_has_the_pelaksana_signers_and_verifiable_qr(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $koordinator->id, 'name' => 'Amirullah', 'position' => EmployeePosition::KoordinatorPemeliharaan->value]);
        Employee::factory()->forUnit($this->unit)->create(['name' => 'Herwin Syhputra', 'position' => EmployeePosition::ProjectLeader->value]);
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $harmes->id, 'name' => 'Erick Agus', 'position' => 'Harmes']);

        $this->actingAs($koordinator)
            ->post(route('har.input.p0-p5.store'), $this->period(['days' => [['day' => 22, 'results' => [HarP0P5Items::CONTAINERIZED[0] => 'N'], 'mulai' => '08:30', 'selesai' => '11:30']]]))
            ->assertSessionHasNoErrors();

        [$view, $data] = app(InspeksiP0P5Controller::class)->pdfView($this->unit, $this->machine, 7, 2026);
        $this->assertSame('har.input.p0-p5-pdf', $view);
        $this->assertSame(['AMIRULLAH', 'ERICK AGUS'], $data['pelaksana']);
        $this->assertSame(['Pelaksana,', 'Mengetahui,', 'Disetujui,'], array_column($data['signers'], 'caption'));
        $this->assertSame('Amirullah', $data['signers'][0]['name']);
        $this->assertSame('Herwin Syhputra', $data['signers'][1]['name']);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $data['signers'][0]['qr']);

        $html = view($view, $data)->render();
        $this->assertStringContainsString('JOB CARD PEMELIHARAAN', $html);
        $this->assertStringContainsString('JULI 2026', $html);
        $this->assertStringContainsString('08:30', $html);

        $this->actingAs($koordinator)
            ->get(route('har.input.p0-p5.pdf', $this->period()))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // The QR opens the public verification page.
        $this->get((string) $data['signers'][0]['verify_url'])->assertOk()->assertSee('Amirullah');

        // And the Job Card is part of the Laporan Pemeliharaan.
        $sources = new \ReflectionMethod(HarDocumentBuilder::class, 'sources');
        $keys = array_column($sources->invoke(app(HarDocumentBuilder::class), $this->unit, 7, 2026), 'key');
        $this->assertContains('job-card-p0-p5-'.$this->machine->id, $keys);
    }

    public function test_roles_outside_pemeliharaan_cannot_open_or_save(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->actingAs($operator)->get(route('har.input.p0-p5.index', $this->period()))->assertForbidden();
        $this->actingAs($operator)->post(route('har.input.p0-p5.store'), $this->period())->assertForbidden();
    }
}
