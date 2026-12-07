<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\ReportAttachment;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ReportAttachmentTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ul;

    private Unit $induk;

    private Unit $containerized;

    private Unit $otherUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji']);
        $this->induk = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD Uji', 'is_active' => true]);
        $this->containerized = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD Uji Containerized', 'is_active' => true]);
        $this->otherUnit = Unit::factory()->create(['name' => 'PLTD Luar', 'is_active' => true]);
    }

    public function test_upload_view_download_reorder_delete_and_merge_into_laporan_project_operasi_pdf(): void
    {
        Storage::fake('local');

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->induk);
        $query = ['module' => ReportModule::Operasi->value, 'unit_id' => $this->induk->id, 'month' => 11, 'year' => 2026];

        $baselinePdf = $this->actingAs($koordinator)
            ->get(route('operasi.laporan.document.pdf', ['report' => 'laporan-operasi-bulanan', ...$query]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->getContent();
        $baselinePages = $this->countPdfPages((string) $baselinePdf);
        $this->assertGreaterThan(0, $baselinePages);

        // Upload 1 PDF (1 halaman) and 1 gambar PNG
        $samplePdfBytes = (string) Pdf::loadHTML('<h1>Lampiran PDF Uji</h1><p>Halaman pendukung</p>')
            ->setPaper('a4', 'portrait')
            ->output();
        $pdfUpload = UploadedFile::fake()->createWithContent('dokumen-pendukung.pdf', $samplePdfBytes);
        $pngUpload = UploadedFile::fake()->image('foto-dokumentasi.png', 400, 300);

        $uploadResp = $this->actingAs($koordinator)
            ->postJson(route('report-attachments.store'), [
                ...$query,
                'files' => [$pdfUpload, $pngUpload],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('can_write', true)
            ->assertJsonPath('editable', true);

        $firstId = (int) $uploadResp->json('attachments.0.id');
        $secondId = (int) $uploadResp->json('attachments.1.id');

        $firstModel = ReportAttachment::query()->findOrFail($firstId);
        $secondModel = ReportAttachment::query()->findOrFail($secondId);
        Storage::disk('local')->assertExists($firstModel->path);
        Storage::disk('local')->assertExists($secondModel->path);

        // List endpoint & inline/download file endpoint
        $this->actingAs($koordinator)
            ->getJson(route('report-attachments.index', $query))
            ->assertOk()
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.is_pdf', true)
            ->assertJsonPath('attachments.1.is_image', true);

        $this->actingAs($koordinator)
            ->get(route('report-attachments.file', ['reportAttachment' => $firstId]))
            ->assertOk();
        $this->actingAs($koordinator)
            ->get(route('report-attachments.file', ['reportAttachment' => $firstId, 'download' => 1]))
            ->assertOk();

        // Main Operasi Laporan Project PDF now includes +2 merged pages (1 PDF + 1 image)
        $mergedPdf = $this->actingAs($koordinator)
            ->get(route('operasi.laporan.document.pdf', ['report' => 'laporan-operasi-bulanan', ...$query]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->getContent();
        $this->assertSame($baselinePages + 2, $this->countPdfPages((string) $mergedPdf));

        // Reorder attachments
        $this->actingAs($koordinator)
            ->postJson(route('report-attachments.reorder'), [
                ...$query,
                'ids' => [$secondId, $firstId],
            ])
            ->assertOk()
            ->assertJsonPath('attachments.0.id', $secondId)
            ->assertJsonPath('attachments.1.id', $firstId);

        // Delete both attachments and verify storage + page count returns to baseline
        $this->actingAs($koordinator)
            ->deleteJson(route('report-attachments.destroy', ['reportAttachment' => $firstId]))
            ->assertOk()
            ->assertJsonCount(1, 'attachments');
        Storage::disk('local')->assertMissing($firstModel->path);

        $this->actingAs($koordinator)
            ->deleteJson(route('report-attachments.destroy', ['reportAttachment' => $secondId]))
            ->assertOk()
            ->assertJsonCount(0, 'attachments');
        Storage::disk('local')->assertMissing($secondModel->path);

        $afterDeletePdf = $this->actingAs($koordinator)
            ->get(route('operasi.laporan.document.pdf', ['report' => 'laporan-operasi-bulanan', ...$query]))
            ->assertOk()
            ->getContent();
        $this->assertSame($baselinePages, $this->countPdfPages((string) $afterDeletePdf));
    }

    public function test_pengusahaan_divisi_report_resolves_ul_induk_and_merges_into_pdf(): void
    {
        Storage::fake('local');

        $tlOperasi = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->induk);
        $ulQuery = ['module' => ReportModule::OperasiPengusahaan->value, 'service_unit_id' => $this->ul->id, 'month' => 11, 'year' => 2026];

        $baselinePdf = $this->actingAs($tlOperasi)
            ->get(route('operasi.laporan.pengusahaan.pdf', ['service_unit_id' => $this->ul->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->getContent();
        $baselinePages = $this->countPdfPages((string) $baselinePdf);

        $samplePdfBytes = (string) Pdf::loadHTML('<h1>Lampiran Divisi Operasi</h1>')->setPaper('a4', 'portrait')->output();
        $pdfUpload = UploadedFile::fake()->createWithContent('lampiran-divisi.pdf', $samplePdfBytes);

        // Uploaded via service_unit_id (from module Laporan page)
        $this->actingAs($tlOperasi)
            ->postJson(route('report-attachments.store'), [
                ...$ulQuery,
                'title' => 'BA Evaluasi Operasi UL',
                'files' => [$pdfUpload],
            ])
            ->assertCreated()
            ->assertJsonPath('unit_id', $this->induk->id)
            ->assertJsonPath('attachments.0.title', 'BA Evaluasi Operasi UL');

        // Also visible when queried by any unit_id in the same UL (e.g. from /laporan hub)
        $this->actingAs($tlOperasi)
            ->getJson(route('report-attachments.index', [
                'module' => ReportModule::OperasiPengusahaan->value,
                'unit_id' => $this->containerized->id,
                'month' => 11,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertJsonPath('unit_id', $this->induk->id)
            ->assertJsonCount(1, 'attachments');

        $mergedPdf = $this->actingAs($tlOperasi)
            ->get(route('operasi.laporan.pengusahaan.pdf', ['service_unit_id' => $this->ul->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->getContent();
        $this->assertSame($baselinePages + 1, $this->countPdfPages((string) $mergedPdf));
    }

    public function test_other_project_and_pengusahaan_modules_merge_attachments_into_pdf(): void
    {
        Storage::fake('local');

        // 1. Logistik Laporan Project
        $logistikUser = $this->userWithRole(RoleName::KoordinatorLogistik, $this->induk);
        $logistikBase = $this->actingAs($logistikUser)
            ->get(route('logistik.laporan.document.pdf', ['unit_id' => $this->induk->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->getContent();
        $logistikBasePages = $this->countPdfPages((string) $logistikBase);

        $samplePdf = (string) Pdf::loadHTML('<p>Lampiran Logistik</p>')->setPaper('a4', 'portrait')->output();
        $this->actingAs($logistikUser)
            ->postJson(route('report-attachments.store'), [
                'module' => ReportModule::Logistik->value,
                'unit_id' => $this->induk->id,
                'month' => 11,
                'year' => 2026,
                'files' => [UploadedFile::fake()->createWithContent('rekap-gudang.pdf', $samplePdf)],
            ])
            ->assertCreated();

        $logistikMerged = $this->actingAs($logistikUser)
            ->get(route('logistik.laporan.document.pdf', ['unit_id' => $this->induk->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->getContent();
        $this->assertSame($logistikBasePages + 1, $this->countPdfPages((string) $logistikMerged));

        // 2. K3 Pengusahaan (Laporan K3 & KAM)
        $tlK3 = $this->userWithRole(RoleName::TeamLeaderK3, $this->induk);
        $k3Base = $this->actingAs($tlK3)
            ->get(route('k3.laporan.pengusahaan.pdf', ['service_unit_id' => $this->ul->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->getContent();
        $k3BasePages = $this->countPdfPages((string) $k3Base);

        $this->actingAs($tlK3)
            ->postJson(route('report-attachments.store'), [
                'module' => ReportModule::K3Pengusahaan->value,
                'service_unit_id' => $this->ul->id,
                'month' => 11,
                'year' => 2026,
                'files' => [UploadedFile::fake()->image('inspeksi-k3.jpg', 300, 300)],
            ])
            ->assertCreated();

        $k3Merged = $this->actingAs($tlK3)
            ->get(route('k3.laporan.pengusahaan.pdf', ['service_unit_id' => $this->ul->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->getContent();
        $this->assertSame($k3BasePages + 1, $this->countPdfPages((string) $k3Merged));
    }

    public function test_authorization_readonly_and_workflow_lock_are_enforced(): void
    {
        Storage::fake('local');

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->induk);
        $otherUnitUser = $this->userWithRole(RoleName::KoordinatorOperasi, $this->otherUnit);
        $logistikUser = $this->userWithRole(RoleName::KoordinatorLogistik, $this->induk);
        $managerUp = $this->userWithRole(RoleName::ManagerUp);

        $query = ['module' => ReportModule::Operasi->value, 'unit_id' => $this->induk->id, 'month' => 11, 'year' => 2026];
        $pdfFile = UploadedFile::fake()->createWithContent(
            'uji.pdf',
            (string) Pdf::loadHTML('<p>Uji</p>')->setPaper('a4', 'portrait')->output(),
        );

        $created = $this->actingAs($koordinator)
            ->postJson(route('report-attachments.store'), [...$query, 'files' => [$pdfFile]])
            ->assertCreated();
        $attachmentId = (int) $created->json('attachments.0.id');

        // Wrong unit & wrong module permission -> 403
        $this->actingAs($otherUnitUser)->getJson(route('report-attachments.index', $query))->assertForbidden();
        $this->actingAs($otherUnitUser)->postJson(route('report-attachments.store'), [...$query, 'files' => [$pdfFile]])->assertForbidden();
        $this->actingAs($otherUnitUser)->get(route('report-attachments.file', ['reportAttachment' => $attachmentId]))->assertForbidden();

        $this->actingAs($logistikUser)->getJson(route('report-attachments.index', $query))->assertForbidden();
        $this->actingAs($logistikUser)->postJson(route('report-attachments.store'), [...$query, 'files' => [$pdfFile]])->assertForbidden();

        // Read-only account (ManagerUp): can list & view file, forbidden on write actions
        $this->actingAs($managerUp)
            ->getJson(route('report-attachments.index', $query))
            ->assertOk()
            ->assertJsonPath('can_write', false)
            ->assertJsonCount(1, 'attachments');
        $this->actingAs($managerUp)->get(route('report-attachments.file', ['reportAttachment' => $attachmentId]))->assertOk();
        $this->actingAs($managerUp)->postJson(route('report-attachments.store'), [...$query, 'files' => [$pdfFile]])->assertForbidden();
        $this->actingAs($managerUp)->postJson(route('report-attachments.reorder'), [...$query, 'ids' => [$attachmentId]])->assertForbidden();
        $this->actingAs($managerUp)->deleteJson(route('report-attachments.destroy', ['reportAttachment' => $attachmentId]))->assertForbidden();

        // Workflow locked (Verifikasi / Final): mutations forbidden
        ReportWorkflow::query()->create([
            'module' => ReportModule::Operasi,
            'unit_id' => $this->induk->id,
            'month' => 11,
            'year' => 2026,
            'status' => ReportStatus::Verifikasi,
        ]);

        $this->actingAs($koordinator)
            ->getJson(route('report-attachments.index', $query))
            ->assertOk()
            ->assertJsonPath('editable', false)
            ->assertJsonPath('can_write', false);

        $this->actingAs($koordinator)->postJson(route('report-attachments.store'), [...$query, 'files' => [$pdfFile]])->assertForbidden();
        $this->actingAs($koordinator)->postJson(route('report-attachments.reorder'), [...$query, 'ids' => [$attachmentId]])->assertForbidden();
        $this->actingAs($koordinator)->deleteJson(route('report-attachments.destroy', ['reportAttachment' => $attachmentId]))->assertForbidden();
    }

    private function countPdfPages(string $pdfBytes): int
    {
        try {
            $fpdi = new Fpdi;

            return $fpdi->setSourceFile(StreamReader::createByString($pdfBytes));
        } catch (\Throwable) {
            $tmp = tempnam(sys_get_temp_dir(), 'cnt_pdf_').'.pdf';
            file_put_contents($tmp, $pdfBytes);
            try {
                $out = [];
                $code = 1;
                @exec('python -c "import pypdfium2 as p, sys; print(len(p.PdfDocument(sys.argv[1])))" '.escapeshellarg($tmp).' 2>&1', $out, $code);
                if ($code === 0 && isset($out[0]) && is_numeric(trim($out[0]))) {
                    return (int) trim($out[0]);
                }
            } finally {
                @unlink($tmp);
            }

            preg_match_all('/\/Type\s*\/Page\b/', $pdfBytes, $matches);

            return count($matches[0]);
        }
    }
}
