<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\AccidentReport;
use App\Models\EquipmentCertificate;
use App\Models\Unit;
use App\Services\K3\K3MonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Monitoring K3 page was removed from the K3 input menu (user, 2026-12-05);
 * K3MonitoringService still feeds the K3 dashboard and the Laporan K3.
 */
class MonitoringTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_the_removed_monitoring_page_redirects_to_the_input_hub(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, Unit::factory()->create()))
            ->get('/k3/monitoring')
            ->assertRedirect('/k3/input');

        $this->assertFalse(app('router')->has('k3.monitoring.index'));
    }

    public function test_certificate_expiry_statuses_are_derived_and_summarised(): void
    {
        $unit = Unit::factory()->create();
        EquipmentCertificate::factory()->forUnit($unit)->expired()->create();
        EquipmentCertificate::factory()->forUnit($unit)->dueSoon()->create();
        EquipmentCertificate::factory()->forUnit($unit)->create(); // aktif (retest a year out)

        $data = app(K3MonitoringService::class)->dashboard($unit, 8, 2026);

        $this->assertCount(3, $data['certificates']);
        $this->assertSame(1, $data['summary']['cert_expired']);
        $this->assertSame(1, $data['summary']['cert_mendekati']);
    }

    public function test_the_summary_reports_a_nihil_accident_month(): void
    {
        $unit = Unit::factory()->create();
        AccidentReport::factory()->forUnit($unit)->create(['year' => 2026, 'month' => 8, 'is_nihil' => true]);

        $data = app(K3MonitoringService::class)->dashboard($unit, 8, 2026);

        $this->assertTrue($data['summary']['accident_nihil']);
    }

    public function test_the_status_helper_flags_the_warning_window(): void
    {
        $service = new K3MonitoringService;

        $this->assertSame('expired', $service->statusFor(Carbon::today()->subDay())['status']);
        $this->assertSame('mendekati', $service->statusFor(Carbon::today()->addDays(30))['status']);
        $this->assertSame('aktif', $service->statusFor(Carbon::today()->addDays(200))['status']);
        $this->assertSame('belum', $service->statusFor(null)['status']);
    }
}
