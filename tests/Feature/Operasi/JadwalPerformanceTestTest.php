<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Http\Controllers\Operasi\JadwalPerformanceTestController;
use App\Models\Machine;
use App\Models\OperasiPerformanceTestMesin;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalPerformanceTestTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_super_admin_can_view_jadwal_performance_test_page(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Containerized Poasia', 'is_active' => true]);
        // A unit without a saved schedule lists its active machines from Master Data Mesin.
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mirrlees #2', 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mirrlees #1', 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mirrlees #3', 'is_active' => false]);
        Machine::factory()->create(['name' => 'Cummins #6', 'is_active' => true]);

        $response = $this->actingAs($superAdmin)->get(route('operasi.jadwal.performance-test.index', [
            'unit_id' => $unit->id,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('operasi/jadwal/performance-test/index')
            ->has('unit')
            ->has('rows', 2)
            ->where('filters.unit_id', $unit->id)
            ->where('filters.year', 2026)
            ->where('rows.0.nama_mesin', 'MIRRLEES #1')
            ->where('rows.1.nama_mesin', 'MIRRLEES #2')
            ->where('rows.0.id', null)
            ->has('machines', 2)
        );

        [$view, $data] = app(JadwalPerformanceTestController::class)->pdfView($unit, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('MIRRLEES #1', $html);
        $this->assertStringNotContainsString('CUMM #6', $html);
    }

    public function test_unit_user_can_only_access_their_unit(): void
    {
        $unit1 = Unit::factory()->create(['name' => 'Unit 1', 'is_active' => true]);
        $unit2 = Unit::factory()->create(['name' => 'Unit 2', 'is_active' => true]);

        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit1);

        // Accessing unit1 succeeds
        $response = $this->actingAs($user)->get(route('operasi.jadwal.performance-test.index', [
            'unit_id' => $unit1->id,
            'year' => 2026,
        ]));
        $response->assertOk();

        // Accessing unit2 is forbidden
        $responseForbidden = $this->actingAs($user)->get(route('operasi.jadwal.performance-test.index', [
            'unit_id' => $unit2->id,
            'year' => 2026,
        ]));
        $responseForbidden->assertForbidden();
    }

    public function test_can_save_and_retrieve_jadwal_performance_test(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['is_active' => true]);

        $payload = [
            'unit_id' => $unit->id,
            'year' => 2026,
            'rows' => [
                [
                    'no_urut' => 1,
                    'nama_mesin' => 'MESIN#01 / CUMM #6',
                    'section' => 'A. PEMBUATAN DATA TEKNIKS',
                    // Month keys; a legacy "month-week" key is saved as its month.
                    'beban_50' => ['1-1', '4'],
                    'beban_75' => ['2'],
                    'beban_100' => ['3', '4'],
                    'realisasi' => ['1'],
                    'keterangan' => 'Performance test lancar',
                ],
                [
                    'no_urut' => 2,
                    'nama_mesin' => 'MESIN#02 / CUMM #7',
                    'section' => 'A. PEMBUATAN DATA TEKNIKS',
                    'beban_50' => ['2-1'],
                    'beban_75' => ['2-1'],
                    'beban_100' => ['2-1'],
                    'keterangan' => '',
                ],
            ],
        ];

        $response = $this->actingAs($superAdmin)->post(route('operasi.jadwal.performance-test.store'), $payload);

        $response->assertRedirect();
        $response->assertSessionHas('toast.type', 'success');

        $this->assertDatabaseHas('operasi_performance_test_mesins', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'no_urut' => 1,
            'nama_mesin' => 'MESIN#01 / CUMM #6',
            'section' => 'A. PEMBUATAN DATA TEKNIKS',
            'keterangan' => 'Performance test lancar',
        ]);

        $this->assertDatabaseHas('operasi_performance_test_mesins', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'no_urut' => 2,
            'nama_mesin' => 'MESIN#02 / CUMM #7',
        ]);

        $record = OperasiPerformanceTestMesin::where('unit_id', $unit->id)->first();
        // The loads run one after another, so month 4 stays at 50% next to its 100%.
        $this->assertSame(['1', '4'], $record->beban_50);
        $this->assertSame(['2'], $record->beban_75);
        $this->assertSame(['3', '4'], $record->beban_100);
        $this->assertSame(['1'], $record->realisasi);

        $this->actingAs($superAdmin)
            ->get(route('operasi.jadwal.performance-test.index', ['unit_id' => $unit->id, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.beban_50', ['1', '4'])
                ->where('rows.0.beban_100', ['3', '4'])
                ->where('rows.1.beban_50', ['2'])
                ->where('rows.1.beban_75', ['2'])
                ->where('rows.1.beban_100', ['2']));

        // The PDF totals count every load: Jan 1, Feb 1 + 3, Mar 1, Apr 2.
        [, $data] = app(JadwalPerformanceTestController::class)->pdfView($unit, 2026);
        $this->assertSame([1, 4, 1, 2], array_slice(array_values($data['columnTotals']), 0, 4));
        $this->assertSame(8, $data['grandTotal']);
    }

    public function test_can_download_pdf_jadwal_performance_test(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'ULPLTD Poasia', 'is_active' => true]);

        OperasiPerformanceTestMesin::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'no_urut' => 1,
            'nama_mesin' => 'MESIN#01 / CUMM #6',
            'section' => 'A. PEMBUATAN DATA TEKNIKS',
            'beban_50' => ['1-1'],
            'beban_75' => ['1-1'],
            'beban_100' => ['1-1'],
            'sort_order' => 0,
            'input_by' => $superAdmin->id,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('operasi.jadwal.performance-test.pdf', [
            'unit_id' => $unit->id,
            'year' => 2026,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type') ?? '');
    }
}
