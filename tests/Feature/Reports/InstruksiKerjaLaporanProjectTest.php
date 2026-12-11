<?php

namespace Tests\Feature\Reports;

use App\Enums\RoleName;
use App\Models\HarInstruksiKerja;
use App\Models\K3DokumenIk;
use App\Models\LogistikInstruksiKerja;
use App\Models\OperasiInstruksiKerja;
use App\Models\PdmInstruksiKerja;
use App\Models\Unit;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Logistik\LogistikDocumentBuilder;
use App\Services\Operasi\OperasiReportTables;
use App\Services\Pdm\PdmDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Instruksi Kerja (user, 2026-12-11): a saved IK has its history (who saved it,
 * when; "IK Saya") and the IK made in a month goes into that month's Laporan
 * Project of its bagian (Pemeliharaan, Operasi, Logistik, PdM; K3 already).
 */
class InstruksiKerjaLaporanProjectTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-11-20 10:00'));
        $this->unit = Unit::factory()->create();
    }

    public function test_the_list_shows_who_saved_each_ik_and_the_current_user(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $doc = HarInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'input_by' => $koordinator->id]);
        HarInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'input_by' => null]);

        $this->actingAs($koordinator)->get(route('har.input.instruksi-kerja.index', ['unit_id' => $this->unit->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('current_user_id', $koordinator->id)
                ->where('docs.0.id', $doc->id)
                ->where('docs.0.input_by', $koordinator->id)
                ->where('docs.0.input_by_name', $koordinator->name)
                ->where('docs.1.input_by_name', null)
                ->has('docs.0.created_at'));

        $k3 = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        K3DokumenIk::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 11, 'input_by' => $k3->id]);
        $this->actingAs($k3)->get(route('k3.input.dokumen-ik.index', ['unit_id' => $this->unit->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('current_user_id', $k3->id)
                ->where('docs.0.input_by_name', $k3->name));
    }

    public function test_the_month_ik_goes_into_the_laporan_project_of_each_bagian(): void
    {
        $key = fn (array $data): array => array_column($data['parts'], 'key');

        // Nothing made this month: no IK part.
        $this->assertNotContains('instruksi-kerja', $key(app(HarDocumentBuilder::class)->build($this->unit, 11, 2026)));

        // Tanggal in the month counts; an IK without Tanggal counts in the month it was first saved.
        HarInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-11-03', 'judul' => 'IK HAR NOVEMBER']);
        HarInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-10-03', 'judul' => 'IK HAR OKTOBER']);
        LogistikInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => null, 'judul' => 'IK LOGISTIK']);
        PdmInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-11-05', 'judul' => 'IK PDM']);
        OperasiInstruksiKerja::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-11-07', 'judul' => 'IK OPERASI']);

        $har = app(HarDocumentBuilder::class)->build($this->unit, 11, 2026);
        $harIk = collect($har['parts'])->firstWhere('key', 'instruksi-kerja');
        $this->assertSame('Instruksi Kerja (IK) Pemeliharaan', $harIk['title']);
        $this->assertStringContainsString('IK HAR NOVEMBER', $harIk['body']);
        $this->assertStringNotContainsString('IK HAR OKTOBER', $harIk['body']);
        $this->assertNotContains('instruksi-kerja', $key(app(HarDocumentBuilder::class)->build($this->unit, 12, 2026)));

        $this->assertStringContainsString('IK LOGISTIK', collect(app(LogistikDocumentBuilder::class)->build($this->unit, 11, 2026)['parts'])->firstWhere('key', 'instruksi-kerja')['body']);
        $this->assertStringContainsString('IK PDM', collect(app(PdmDocumentBuilder::class)->build($this->unit, 11, 2026)['parts'])->firstWhere('key', 'instruksi-kerja')['body']);
        // The Laporan Pemeliharaan keeps its one PdM IK part (every IK, as before).
        $this->assertCount(1, array_filter($key(app(PdmDocumentBuilder::class)->embeddableParts($this->unit, 11, 2026)), fn (string $k): bool => $k === 'instruksi-kerja'));

        $lampiran = app(OperasiReportTables::class)->lampiran($this->unit, 11, 2026);
        $this->assertStringContainsString('id="sec-lampiran-ik"', $lampiran['html']);
        $this->assertStringContainsString('IK OPERASI', $lampiran['html']);
        $this->assertStringNotContainsString('id="sec-lampiran-ik"', app(OperasiReportTables::class)->lampiran($this->unit, 12, 2026)['html']);
    }
}
