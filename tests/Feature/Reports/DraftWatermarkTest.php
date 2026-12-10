<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\ReportWorkflow;
use App\Models\Unit;
use App\Services\Reports\DraftWatermarkPdf;
use App\Services\Reports\ReportWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Project & Laporan per divisi carry a DRAFT watermark on every page
 * until the Manager UL has ratified them (FINAL) — user, 2026-12-11.
 */
class DraftWatermarkTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_the_stamp_keeps_every_page_and_its_orientation(): void
    {
        $source = new Fpdi;
        $source->SetFont('Helvetica', '', 12);
        $source->AddPage('P');
        $source->Cell(0, 10, 'Halaman portrait');
        $source->AddPage('L');
        $source->Cell(0, 10, 'Halaman landscape');

        $stamped = DraftWatermarkPdf::stamp((string) $source->Output('S'));

        $reader = new Fpdi;
        $this->assertSame(2, $reader->setSourceFile(StreamReader::createByString($stamped)));
        $this->assertSame('P', $reader->getTemplateSize($reader->importPage(1))['orientation']);
        $this->assertSame('L', $reader->getTemplateSize($reader->importPage(2))['orientation']);
        $this->assertSame(2, $this->watermarkCount($stamped));
        $this->assertStringContainsString('/ExtGState', $stamped);
    }

    public function test_the_project_report_pdf_is_draft_until_the_manager_ul_ratifies_it(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $draft = $this->actingAs($user)->get(route('pdm.laporan.document.pdf', $period))->assertOk();
        $pages = $this->pageCount((string) $draft->getContent());
        $this->assertSame($pages, $this->watermarkCount((string) $draft->getContent()), 'every page carries DRAFT');

        // Still in pengesahan (approved by the TL, not yet ratified): still a draft.
        $workflow = ReportWorkflow::factory()->create([...$period, 'module' => ReportModule::Pdm, 'status' => ReportStatus::Disetujui]);
        $this->assertGreaterThan(0, $this->watermarkCount((string) $this->actingAs($user)->get(route('pdm.laporan.document.pdf', $period))->getContent()));

        $workflow->update(['status' => ReportStatus::Final, 'finalized_at' => now()]);
        $final = $this->actingAs($user)->get(route('pdm.laporan.document.pdf', $period))->assertOk();
        $this->assertSame(0, $this->watermarkCount((string) $final->getContent()));
        $this->assertSame($pages, $this->pageCount((string) $final->getContent()));
    }

    public function test_the_divisi_report_pdf_is_draft_until_final(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::StafOperasi, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $draft = (string) $this->actingAs($user)->get(route('operasi.laporan.pengusahaan.pdf', $period))->assertOk()->getContent();
        $this->assertSame($this->pageCount($draft), $this->watermarkCount($draft));

        ReportWorkflow::factory()->create([...$period, 'module' => ReportModule::OperasiPengusahaan, 'status' => ReportStatus::Final, 'finalized_at' => now()]);
        $final = (string) $this->actingAs($user)->get(route('operasi.laporan.pengusahaan.pdf', $period))->assertOk()->getContent();
        $this->assertSame(0, $this->watermarkCount($final));
    }

    public function test_is_final_only_for_the_final_status(): void
    {
        $unit = Unit::factory()->create();
        $service = app(ReportWorkflowService::class);
        $this->assertFalse($service->isFinal(ReportModule::Har, $unit->id, 8, 2026));

        $workflow = ReportWorkflow::factory()->create(['module' => ReportModule::Har, 'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'status' => ReportStatus::Disahkan]);
        $this->assertFalse($service->isFinal(ReportModule::Har, $unit->id, 8, 2026));

        $workflow->update(['status' => ReportStatus::Final]);
        $this->assertTrue($service->isFinal(ReportModule::Har, $unit->id, 8, 2026));
        $this->assertFalse($service->isFinal(ReportModule::HarPengusahaan, $unit->id, 8, 2026));
    }

    private function pageCount(string $pdf): int
    {
        return (new Fpdi)->setSourceFile(StreamReader::createByString($pdf));
    }

    /** Number of "(DRAFT) Tj" text operators across the (compressed) page streams, read by their /Length. */
    private function watermarkCount(string $pdf): int
    {
        preg_match_all('/\/Length (\d+)[^>]*>>\s*stream\r?\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);

        $count = 0;
        foreach ($matches[0] as $index => [$header, $offset]) {
            $stream = substr($pdf, $offset + strlen($header), (int) $matches[1][$index][0]);
            $content = @gzuncompress($stream);
            $count += substr_count($content === false ? $stream : $content, '('.DraftWatermarkPdf::TEXT.') Tj');
        }

        return $count;
    }
}
