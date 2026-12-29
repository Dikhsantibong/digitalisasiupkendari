<?php

namespace Tests\Feature\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\K3DocumentRecord;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Notifications\ReminderSettings;
use App\Services\Notifications\ReportSubmissionReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Peringatan akhir bulan untuk mengajukan laporan (user, 2026-12-29).
 */
class ReportSubmissionRemindersTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    private function at(string $wita): Carbon
    {
        $now = Carbon::parse($wita, 'Asia/Makassar');
        Carbon::setTestNow($now);

        return $now;
    }

    /** @return array<string, mixed>|null */
    private function pending(User $user, string $wita): ?array
    {
        return app(ReportSubmissionReminders::class)->pendingFor($user->fresh(), $this->at($wita));
    }

    private function workflow(ReportModule $module, Unit $unit, ReportStatus $status): ReportWorkflow
    {
        return ReportWorkflow::query()->updateOrCreate(
            ['module' => $module, 'unit_id' => $unit->id, 'month' => 12, 'year' => 2026],
            ['status' => $status],
        );
    }

    /** @return array<string, array{RoleName, list<array{ReportModule, string}>}> */
    public static function submitters(): array
    {
        return [
            'Koordinator Operasi' => [RoleName::KoordinatorOperasi, [[ReportModule::Operasi, 'Laporan Project Operasi'], [ReportModule::OperasiPengusahaan, 'Laporan Operasi']]],
            'Koordinator Pemeliharaan' => [RoleName::KoordinatorPemeliharaan, [[ReportModule::Har, 'Laporan Project Pemeliharaan'], [ReportModule::HarPengusahaan, 'Laporan Pemeliharaan']]],
            'Koordinator K3' => [RoleName::KoordinatorK3, [[ReportModule::K3, 'Laporan Project K3 & Keamanan'], [ReportModule::K3Pengusahaan, 'Laporan K3 & Keamanan']]],
            'Koordinator Logistik' => [RoleName::KoordinatorLogistik, [[ReportModule::Logistik, 'Laporan Project Logistik & Gudang']]],
            'Koordinator PdM' => [RoleName::KoordinatorPdm, [[ReportModule::Pdm, 'Laporan Project PdM']]],
        ];
    }

    /** @param  list<array{ReportModule, string}>  $expected */
    #[DataProvider('submitters')]
    public function test_whoever_submits_a_report_is_warned_on_the_last_date_until_it_is_submitted(RoleName $role, array $expected): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'service_unit_id' => ServiceUnit::factory()]);
        $user = $this->userWithRole($role, $unit);

        $this->assertNull($this->pending($user, '2026-12-28 23:59'));

        // H-2 & H-1: persiapan dan review ulang data inputan sebelum diajukan.
        foreach (['2026-12-29 09:00', '2026-12-30 09:00'] as $wita) {
            $prepare = $this->pending($user, $wita);
            $this->assertSame('prepare', $prepare['phase']);
            $this->assertFalse($prepare['last_day']);
            $this->assertStringContainsString('Review data inputan & siapkan laporan Desember 2026', $prepare['title']);
            $this->assertStringContainsString('Siapkan & review', $prepare['mobile_title']);
        }

        $this->at('2026-12-31 09:00');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('reportSubmissionAlert.phase', 'submit')
            ->where('reportSubmissionAlert.period_label', 'Desember 2026')
            ->where('reportSubmissionAlert.last_day', true)
            ->where('reportSubmissionAlert.reports', fn ($reports): bool => collect($reports)
                ->map(fn ($report): array => [$report['label'], $report['unit_name'], $report['status'], $report['url']])->all()
                === array_map(fn (array $report): array => [$report[1], 'PLTD Poasia', 'belum', $report[0]->documentUrl($unit->id, 12, 2026)], $expected)));

        foreach ($expected as [$module]) {
            // The link opens the report, with the button to submit it.
            $this->actingAs($user)->get($module->documentUrl($unit->id, 12, 2026))->assertOk()
                ->assertInertia(fn ($page) => $page->where('workflow.can.submit', true));

            foreach ([ReportStatus::Diajukan, ReportStatus::Verifikasi, ReportStatus::Disetujui, ReportStatus::Final] as $status) {
                $this->workflow($module, $unit, $status);
                $this->assertNotContains($module->value, array_column($this->pending($user, '2026-12-31 09:00')['reports'] ?? [], 'module'), $status->value);
            }
        }
        $this->assertNull($this->pending($user, '2026-12-31 09:00'));

        $this->workflow($expected[0][0], $unit, ReportStatus::Ditolak);
        $this->assertSame('ditolak', $this->pending($user, '2026-12-31 09:00')['reports'][0]['status']);
    }

    public function test_a_saved_document_still_has_to_be_submitted(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        K3DocumentRecord::query()->create(['unit_id' => $unit->id, 'type' => 'bulanan', 'month' => 12, 'year' => 2026, 'content_html' => '<p>Isi</p>']);

        $report = $this->pending($user, '2026-12-31 09:00')['reports'][0];

        $this->assertSame('draft', $report['status']);
        $this->assertSame('sudah disimpan, belum diajukan', $report['status_label']);
    }

    public function test_the_warning_stays_the_first_days_of_the_next_month_for_the_month_that_ended(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $pending = $this->pending($user, '2027-01-01 07:00');
        $this->assertSame('Desember 2026', $pending['period_label']);
        $this->assertFalse($pending['last_day']);
        $this->assertStringContainsString('month=12&year=2026', $pending['reports'][0]['url']);

        $this->assertNotNull($this->pending($user, '2027-01-05 23:59'));
        $this->assertNull($this->pending($user, '2027-01-06 00:00'));
        // February ends on the 28th, and a day starts by the clock of the unit (WITA).
        $this->assertNull($this->pending($user, '2027-02-25 23:30'));
        $febPrepare = $this->pending($user, '2027-02-26 00:30');
        $this->assertSame(['Februari 2027', 'prepare', false], [$febPrepare['period_label'], $febPrepare['phase'], $febPrepare['last_day']]);
        $febSubmit = $this->pending($user, '2027-02-28 00:30');
        $this->assertSame(['Februari 2027', 'submit', true], [$febSubmit['period_label'], $febSubmit['phase'], $febSubmit['last_day']]);
    }

    public function test_the_days_and_the_switch_follow_pengaturan_notifikasi(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, Unit::factory()->create());

        $this->setReminder(ReminderSettings::REPORT, ['before_end_days' => 3, 'grace_days' => 0]);
        $this->assertNull($this->pending($user, '2026-12-27 23:59'));
        $early = $this->pending($user, '2026-12-28 00:00');
        $this->assertSame(['Desember 2026', false], [$early['period_label'], $early['last_day']]);
        $this->assertTrue($this->pending($user, '2026-12-31 09:00')['last_day']);
        $this->assertNull($this->pending($user, '2027-01-01 07:00'));

        $this->setReminder(ReminderSettings::REPORT, active: false);
        $this->assertNull($this->pending($user, '2026-12-31 09:00'));
        $this->assertSame(0, app(ReportSubmissionReminders::class)->run($this->at('2026-12-31 09:00')));
    }

    public function test_a_non_project_report_is_asked_once_per_ul_from_whoever_reaches_its_induk_unit(): void
    {
        $ul = ServiceUnit::factory()->create();
        $induk = Unit::factory()->create(['name' => 'PLTD Poasia', 'service_unit_id' => $ul]);
        $other = Unit::factory()->create(['name' => 'PLTD Poasia Containerized', 'service_unit_id' => $ul]);

        $asked = fn (User $user): array => collect($this->pending($user, '2026-12-31 09:00')['reports'])
            ->where('module', ReportModule::OperasiPengusahaan->value)->pluck('unit_id')->all();

        $both = $this->userWithRole(RoleName::KoordinatorOperasi, $induk);
        $both->assignRole(RoleName::KoordinatorOperasi, $other);
        $this->assertSame([$induk->id], $asked($both));

        // This account cannot submit the report of the UL, so it is not asked to.
        $this->assertSame([], $asked($this->userWithRole(RoleName::KoordinatorOperasi, $other)));
    }

    public function test_those_who_approve_or_only_read_and_closed_units_are_not_asked(): void
    {
        $ul = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $ul]);
        $nonKoordinatorRoles = [
            RoleName::SuperAdmin,
            RoleName::ManagerUl,
            RoleName::TeamLeaderOperasi,
            RoleName::TeamLeaderPemeliharaan,
            RoleName::TeamLeaderOphar,
            RoleName::TeamLeaderK3,
            RoleName::StafOperasi,
            RoleName::StafPemeliharaan,
            RoleName::StafK3,
            RoleName::ProjectLeaderOperasi,
            RoleName::Operator,
            RoleName::Harmes,
            RoleName::Harlist,
            RoleName::AkunUnit,
            RoleName::AdminUl,
        ];

        foreach ($nonKoordinatorRoles as $role) {
            $scope = match ($role) {
                RoleName::SuperAdmin => null,
                RoleName::ManagerUl, RoleName::AdminUl => $ul,
                default => $unit,
            };
            $user = $this->userWithRole($role, $scope);
            $this->assertNull($this->pending($user, '2026-12-29 09:00'), "{$role->value} (H-2)");
            $this->assertNull($this->pending($user, '2026-12-31 09:00'), "{$role->value} (last day)");
        }

        $service = app(ReportSubmissionReminders::class);
        $this->assertSame(0, $service->run($this->at('2026-12-29 09:00')));
        $this->assertSame(0, $service->run($this->at('2026-12-31 09:00')));

        $closed = Unit::factory()->create(['is_active' => false]);
        $this->assertNull($this->pending($this->userWithRole(RoleName::KoordinatorK3, $closed), '2026-12-29 09:00'));
        $this->assertNull($this->pending($this->userWithRole(RoleName::KoordinatorK3, $closed), '2026-12-31 09:00'));
    }

    public function test_the_push_is_sent_once_a_day_and_only_to_who_wants_it(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $this->workflow(ReportModule::Har, $unit, ReportStatus::Diajukan);
        $muted = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $muted->forceFill(['notification_settings' => ['disabled' => [NotificationCategory::Laporan->value]]])->save();
        $service = app(ReportSubmissionReminders::class);

        $this->assertSame(0, $service->run($this->at('2026-12-28 09:00')));
        $this->assertSame(0, $service->run($this->at('2026-12-29 05:00')));

        // H-2: prepare & review ulang data inputan reminder, once a day.
        $this->assertSame(2, $service->run($this->at('2026-12-29 09:00')));
        $this->assertSame(0, $service->run($this->at('2026-12-29 09:05')));
        $this->assertSame(0, $muted->notifications()->count());

        $prepareData = $koordinator->notifications()->latest()->firstOrFail()->data;
        $this->assertSame('laporan', $prepareData['category']);
        $this->assertSame('Siapkan & review Laporan Pemeliharaan · PLTD Wua-Wua', $prepareData['title']);
        $this->assertStringContainsString('Review ulang seluruh data inputan', $prepareData['body']);

        // Last day: submit reminder, once a day.
        $this->assertSame(2, $service->run($this->at('2026-12-31 09:00')));
        $this->assertSame(0, $service->run($this->at('2026-12-31 09:05')));
        $this->assertSame(0, $muted->notifications()->count());

        $submitData = $koordinator->notifications()->where('data->title', 'Laporan Pemeliharaan belum diajukan · PLTD Wua-Wua')->sole()->data;
        $this->assertSame('laporan', $submitData['category']);
        $this->assertStringContainsString('Desember 2026 belum dibuat', $submitData['body']);
        $this->assertStringNotContainsStringIgnoringCase('pengusahaan', $submitData['title'].$submitData['body']);

        // The next morning again, but only for the report that is still open.
        $this->workflow(ReportModule::Pdm, $unit, ReportStatus::Diajukan);
        $this->assertSame(1, $service->run($this->at('2027-01-01 09:00')));
        $this->assertSame(2, $pdm->notifications()->count());
    }
}
