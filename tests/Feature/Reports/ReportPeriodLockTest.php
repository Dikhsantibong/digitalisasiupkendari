<?php

namespace Tests\Feature\Reports;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\LogistikDocumentRecord;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ReportPeriodLock;
use App\Services\Reports\ReportWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The report of a month opens 10 days before its submission date, the last one
 * of the month; only the Super Admin sees it earlier (user, 2027-01-02).
 */
class ReportPeriodLockTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create(['name' => 'UL Poasia']))->create(['name' => 'PLTD Poasia']);
        $this->at('2027-01-02 09:00');
    }

    public function test_a_month_opens_ten_days_before_its_last_date(): void
    {
        foreach ([
            ['2026-12-20 23:59', ['month' => 11, 'year' => 2026]],
            ['2026-12-21 00:00', ['month' => 12, 'year' => 2026]],
            ['2027-01-20 23:59', ['month' => 12, 'year' => 2026]],
            ['2027-01-21 00:00', ['month' => 1, 'year' => 2027]],
            // February has 28 days: 18 February.
            ['2027-02-17 12:00', ['month' => 1, 'year' => 2027]],
            ['2027-02-18 00:00', ['month' => 2, 'year' => 2027]],
        ] as [$moment, $latest]) {
            $this->at($moment);
            $this->assertSame($latest, ReportPeriodLock::latest(), $moment);
        }
    }

    /**
     * @return array<string, array{0: string, 1: RoleName, 2: string}>
     */
    public static function reportPages(): array
    {
        return [
            'operasi' => ['operasi.laporan.index', RoleName::KoordinatorOperasi, 'operasi/laporan/index'],
            'pemeliharaan' => ['har.laporan.index', RoleName::KoordinatorPemeliharaan, 'har/laporan/index'],
            'k3' => ['k3.laporan.index', RoleName::KoordinatorK3, 'k3/laporan/index'],
            'logistik' => ['logistik.laporan.index', RoleName::KoordinatorLogistik, 'logistik/laporan/index'],
            'pdm' => ['pdm.laporan.index', RoleName::KoordinatorPdm, 'pdm/laporan/index'],
            'semua laporan' => ['laporan.hub', RoleName::ProjectLeaderOperasi, 'laporan/index'],
            'laporan ul' => ['laporan-ul.index', RoleName::AdminUl, 'laporan/ul/index'],
        ];
    }

    #[DataProvider('reportPages')]
    public function test_a_report_page_opens_with_the_newest_open_month_and_refuses_a_locked_one(string $route, RoleName $role, string $component): void
    {
        $user = $this->userWithRole($role, $role === RoleName::AdminUl ? $this->unit->serviceUnit : $this->unit);

        $this->actingAs($user)->get(route($route))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component)
                ->where('filters.month', 12)->where('filters.year', 2026)
                ->where('reportPeriodLock.month', 12)->where('reportPeriodLock.year', 2026)
                ->where('reportPeriodLock.notice', 'Laporan Januari 2027 dibuka mulai 21 Januari 2027, 10 hari sebelum tanggal pengajuan'));

        $this->actingAs($user)->get(route($route, ['month' => 1, 'year' => 2027]))
            ->assertRedirect(route($route, ['month' => 12, 'year' => 2026]));
        $this->actingAs($user)->get(route($route, ['month' => 11, 'year' => 2026]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.month', 11)->where('filters.year', 2026));

        $this->at('2027-01-21 08:00');
        $this->actingAs($user)->get(route($route, ['month' => 1, 'year' => 2027]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.month', 1)->where('filters.year', 2027));
    }

    public function test_the_super_admin_opens_every_month(): void
    {
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('logistik.laporan.index', ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2027]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.month', 1)->where('filters.year', 2027)->where('reportPeriodLock', null));
    }

    public function test_a_locked_report_is_not_opened_printed_saved_nor_submitted(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorLogistik, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2027];

        $this->actingAs($koordinator)->get(route('logistik.laporan.document.edit', $period))
            ->assertRedirect(route('logistik.laporan.document.edit', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]));
        $this->get(route('logistik.laporan.document.pdf', $period))->assertForbidden();
        $this->post(route('logistik.laporan.document.store'), [...$period, 'format' => 'html', 'content_html' => '<p>Isi</p>'])->assertForbidden();
        $this->post(route('logistik.laporan.document.regenerate'), $period)->assertForbidden();
        $this->assertSame(0, LogistikDocumentRecord::query()->count());

        $this->post(route('report-workflow.submit', 'logistik'), $period)
            ->assertSessionHasErrors(['workflow' => 'Laporan Januari 2027 baru dibuka mulai 21 Januari 2027, 10 hari sebelum tanggal pengajuan.']);
        $this->assertSame(0, ReportWorkflow::query()->count());

        // The report of December is the one to submit: it only still has to be saved.
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Simpan dokumen laporan terlebih dahulu');
        app(ReportWorkflowService::class)->submit($koordinator, ReportModule::Logistik, $this->unit, 12, 2026);
    }

    public function test_a_report_submitted_too_early_stays_open_to_its_signer_until_rejected(): void
    {
        $leader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
        $employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => EmployeePosition::ProjectLeader->value, 'user_id' => $leader->id, 'is_active' => true]);
        $period = ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2027];
        $workflow = ReportWorkflow::query()->create([...$period, 'module' => ReportModule::Logistik, 'status' => ReportStatus::Diajukan, 'submitted_by' => User::factory()->create()->id, 'submitted_at' => now()]);
        $workflow->steps()->create(['stage' => 'pengesahan', 'sequence' => 1, 'caption' => 'Disetujui Oleh', 'position' => EmployeePosition::ProjectLeader->value, 'employee_id' => $employee->id]);

        $this->actingAs($leader->fresh())->get(route('logistik.laporan.document.edit', $period))->assertOk();
        // Another account of the unit does not see it.
        $this->assertTrue(app(ReportPeriodLock::class)->locks($this->userWithRole(RoleName::KoordinatorLogistik, $this->unit), 1, 2027));

        $workflow->update(['status' => ReportStatus::Ditolak]);
        $this->assertTrue(app(ReportPeriodLock::class)->locks($leader->fresh(), 1, 2027));
    }

    public function test_input_resume_and_monitoring_of_the_running_month_stay_open(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorLogistik, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2027];

        $this->actingAs($koordinator)->get(route('laporan.resume.show', ['module' => 'logistik', ...$period]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.month', 1)->where('filters.year', 2027)->missing('reportPeriodLock'));
        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit))->get(route('monitoring.laporan', $period))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.month', 1)->where('filters.year', 2027));
    }

    private function at(string $moment): void
    {
        $this->travelTo(Carbon::parse($moment, PresenceRecorder::TIMEZONE));
    }
}
