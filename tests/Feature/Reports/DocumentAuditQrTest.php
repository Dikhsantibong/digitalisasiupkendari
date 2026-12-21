<?php

namespace Tests\Feature\Reports;

use App\Enums\ActivityEvent;
use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\ReportModule;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\DocumentAuditSnapshot;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorMutasi;
use App\Models\ReportAttachment;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\AuditQrPdf;
use App\Services\Reports\DocumentAuditCollector;
use App\Services\Reports\DocumentAuditQrService;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Corner audit QR barcode stamped onto every exported/generated PDF report
 * (Laporan Project, Laporan Pengusahaan, Laporan UL, Logsheet Operator, Mutasi, etc.)
 * and publicly verifiable with contributor, timestamp, and activity metadata.
 */
class DocumentAuditQrTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_audit_qr_stamper_preserves_orientations_and_adds_qr_image_and_link_per_page(): void
    {
        $source = new Fpdi;
        $source->SetFont('Helvetica', '', 12);
        $source->AddPage('P');
        $source->Cell(0, 10, 'Halaman Portrait');
        $source->AddPage('L');
        $source->Cell(0, 10, 'Halaman Landscape');

        $raw = (string) $source->Output('S');
        $qrService = app(DocumentAuditQrService::class);
        $verifyUrl = 'https://kit-sipp.test/verifikasi-dokumen/DOC-TEST123456/0123456789abcdef';

        $result = AuditQrPdf::stamp($raw, $verifyUrl, 'DOC-TEST123456', $qrService);

        $reader = new Fpdi;
        $this->assertSame(2, $reader->setSourceFile(StreamReader::createByString($result['pdf'])));
        $this->assertSame(2, $result['pages']);
        $this->assertSame('P', $reader->getTemplateSize($reader->importPage(1))['orientation']);
        $this->assertSame('L', $reader->getTemplateSize($reader->importPage(2))['orientation']);
        $this->assertStringContainsString('/Subtype /Image', $result['pdf']);
        $this->assertStringContainsString($verifyUrl, $result['pdf']);
    }

    private function makeUser(RoleName $role, ServiceUnit|Unit|null $scope, string $name, string $email): User
    {
        $user = $this->userWithRole($role, $scope);
        $user->forceFill(['name' => $name, 'email' => $email])->save();

        return $user->fresh();
    }

    public function test_laporan_project_pdf_is_stamped_and_verified_publicly_with_contributor_and_activity_metadata(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $contributor = $this->makeUser(RoleName::KoordinatorPdm, $unit, 'Budi PdM', 'budi.pdm@upkendari.co.id');

        ActivityLog::query()->create([
            'user_id' => $contributor->id,
            'event' => ActivityEvent::Updated,
            'description' => 'Menyimpan Realisasi Prediktif PdM PLTD Poasia 8/2026',
            'subject_type' => Unit::class,
            'subject_id' => $unit->id,
            'unit_id' => $unit->id,
        ]);

        $response = $this->actingAs($contributor)
            ->get(route('pdm.laporan.document.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $code = (string) $response->headers->get('X-Document-Audit-Code');
        $this->assertMatchesRegularExpression('/^DOC-[A-Z0-9]+$/', $code);
        $this->assertStringContainsString('/Subtype /Image', (string) $response->getContent());

        $snapshot = DocumentAuditSnapshot::query()->where('code', $code)->sole();
        $this->assertSame('Laporan Project', $snapshot->category);
        $this->assertSame($unit->id, $snapshot->unit_id);

        $verifyUrl = app(DocumentAuditQrService::class)->verifyUrl($snapshot);
        $this->assertStringContainsString($verifyUrl, (string) $response->getContent());

        // Public verification works without authentication.
        auth()->logout();
        $this->get($verifyUrl)
            ->assertOk()
            ->assertSee('TERVERIFIKASI', false)
            ->assertSee($code)
            ->assertSee('Laporan Project')
            ->assertSee('PLTD Poasia')
            ->assertSee('Budi PdM')
            ->assertSee('budi.pdm@upkendari.co.id')
            ->assertSee('WITA')
            ->assertSee('Menyimpan Realisasi Prediktif PdM PLTD Poasia 8/2026');

        // Tampered token shows invalid banner without exposing snapshot details.
        $this->get(route('document.audit.verify', ['code' => $code, 'token' => '0000000000000000']))
            ->assertOk()
            ->assertSee('DOKUMEN TIDAK VALID', false)
            ->assertDontSee('Menyimpan Realisasi Prediktif PdM PLTD Poasia 8/2026');
    }

    public function test_a_background_pdf_opened_by_its_quick_link_carries_the_barcode_of_its_report(): void
    {
        config(['reports.pdf_background' => true, 'cache.stores.file' => ['driver' => 'array']]);
        Storage::fake('local');
        $this->withoutDefer();
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $user = $this->makeUser(RoleName::KoordinatorPdm, $unit, 'Budi PdM', 'budi.pdm@upkendari.co.id');

        $page = (string) $this->actingAs($user)
            ->get(route('pdm.laporan.document.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()->assertHeaderMissing('X-Document-Audit-Code')->getContent();
        $this->assertSame(1, preg_match('/var readyUrl = (".+");/', $page, $match));
        $link = (string) json_decode($match[1]);

        $response = $this->actingAs($user)->get($link)->assertOk()->assertHeader('content-type', 'application/pdf');
        $snapshot = DocumentAuditSnapshot::query()->where('code', (string) $response->headers->get('X-Document-Audit-Code'))->sole();
        $this->assertSame('Laporan Project', $snapshot->category);
        $this->assertSame($unit->id, $snapshot->unit_id);
        $this->assertStringContainsString(app(DocumentAuditQrService::class)->verifyUrl($snapshot), (string) $response->getContent());
    }

    public function test_laporan_pengusahaan_and_laporan_ul_pdfs_carry_audit_qr_and_metadata(): void
    {
        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        $unit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $staf = $this->makeUser(RoleName::StafOperasi, $unit, 'Staf Operasi Uji', 'staf.ops@upkendari.co.id');
        $adminUl = $this->makeUser(RoleName::AdminUl, $ul, 'Admin UL Uji', 'admin.ul@upkendari.co.id');

        ActivityLog::query()->create([
            'user_id' => $staf->id,
            'event' => ActivityEvent::Updated,
            'description' => 'Menyimpan Stand Flow Meter BBM PLTD Poasia 8/2026',
            'unit_id' => $unit->id,
            'service_unit_id' => $ul->id,
        ]);

        // Laporan Pengusahaan Operasi
        $pengusahaanRes = $this->actingAs($staf)
            ->get(route('operasi.laporan.pengusahaan.pdf', ['service_unit_id' => $ul->id, 'month' => 8, 'year' => 2026]))
            ->assertOk();
        $pengusahaanSnap = DocumentAuditSnapshot::query()
            ->where('code', (string) $pengusahaanRes->headers->get('X-Document-Audit-Code'))
            ->sole();
        $this->assertSame('Laporan Pengusahaan', $pengusahaanSnap->category);

        auth()->logout();
        $this->get(app(DocumentAuditQrService::class)->verifyUrl($pengusahaanSnap))
            ->assertOk()
            ->assertSee('Laporan Pengusahaan')
            ->assertSee('Staf Operasi Uji')
            ->assertSee('staf.ops@upkendari.co.id')
            ->assertSee('Menyimpan Stand Flow Meter BBM PLTD Poasia 8/2026');

        // Laporan UL
        $ulRes = $this->actingAs($adminUl)
            ->get(route('laporan-ul.pdf', ['kind' => 'pengusahaan', 'ul_id' => $ul->id, 'month' => 8, 'year' => 2026]))
            ->assertOk();
        $ulSnap = DocumentAuditSnapshot::query()
            ->where('code', (string) $ulRes->headers->get('X-Document-Audit-Code'))
            ->sole();
        $this->assertSame('Laporan UL', $ulSnap->category);

        auth()->logout();
        $this->get(app(DocumentAuditQrService::class)->verifyUrl($ulSnap))
            ->assertOk()
            ->assertSee('Laporan UL')
            ->assertSee('UL PLTD Poasia')
            ->assertSee('PLTD Poasia')
            ->assertSee('Admin UL Uji')
            ->assertSee('admin.ul@upkendari.co.id');
    }

    public function test_logsheet_operator_and_mutasi_pdfs_carry_audit_qr_and_deduplicate_identical_snapshots(): void
    {
        $this->seed(LogsheetParameterSeeder::class);

        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #1', 'is_active' => true]);
        $operator = $this->makeUser(RoleName::Operator, $unit, 'Noviandi Op', 'noviandi.op@upkendari.co.id');
        $param = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('is_active', true)->orderBy('id')->firstOrFail();

        $sheet = OperatorLogsheet::query()->create([
            'unit_id' => $unit->id,
            'engine_id' => $machine->id,
            'log_date' => '2026-08-10',
            'shift' => 'A',
            'status' => LogsheetStatus::Draft,
            'machine_status' => MachineStatus::Ops,
            'input_by' => $operator->id,
        ]);
        OperatorLogsheetReading::query()->create([
            'logsheet_id' => $sheet->id,
            'time_slot' => '01:00',
            'parameter_id' => $param->id,
            'value' => 320.5,
        ]);
        ActivityLog::query()->create([
            'user_id' => $operator->id,
            'event' => ActivityEvent::Updated,
            'description' => 'Menyimpan logsheet MAK #1 2026-08-10 jam 01:00',
            'subject_type' => OperatorLogsheet::class,
            'subject_id' => $sheet->id,
            'unit_id' => $unit->id,
        ]);

        $query = ['unit_id' => $unit->id, 'engine_id' => $machine->id, 'log_date' => '2026-08-10'];
        $first = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $query))->assertOk();
        $code1 = (string) $first->headers->get('X-Document-Audit-Code');
        $this->assertMatchesRegularExpression('/^DOC-[A-Z0-9]+$/', $code1);

        $snapshot = DocumentAuditSnapshot::query()->where('code', $code1)->sole();
        $this->assertSame('Logsheet Operator', $snapshot->category);

        // Collector deduplicates byte-identical exports for the same user & context.
        $collector = app(DocumentAuditCollector::class);
        $fakeRequest = Request::create('/operator/logsheet/pdf', 'GET', $query);
        $fakeRequest->setUserResolver(fn (): User => $operator);
        $fakeResponse = new Response('%PDF-1.4-static', 200, ['Content-Type' => 'application/pdf']);
        $snapA = $collector->record($fakeRequest, $fakeResponse, '%PDF-1.4-static', 1);
        $snapB = $collector->record($fakeRequest, $fakeResponse, '%PDF-1.4-static', 1);
        $this->assertSame($snapA->code, $snapB->code);

        auth()->logout();
        $this->get(app(DocumentAuditQrService::class)->verifyUrl($snapshot))
            ->assertOk()
            ->assertSee('Logsheet Operator')
            ->assertSee('MAK #1')
            ->assertSee('Noviandi Op')
            ->assertSee('noviandi.op@upkendari.co.id')
            ->assertSee('Menyimpan logsheet MAK #1 2026-08-10 jam 01:00');

        // Lembar Mutasi PDF also gets stamped.
        $mutasi = OperatorMutasi::factory()->create([
            'unit_id' => $unit->id,
            'tanggal' => '2026-08-10',
            'shift' => 'pagi',
            'penyerah_nama' => 'Noviandi Op',
            'input_by' => $operator->id,
        ]);
        $mutasiRes = $this->actingAs($operator)->get(route('operator.mutasi.pdf', $mutasi))->assertOk();
        $mutasiSnap = DocumentAuditSnapshot::query()
            ->where('code', (string) $mutasiRes->headers->get('X-Document-Audit-Code'))
            ->sole();
        $this->assertSame('Lembar Mutasi Operator', $mutasiSnap->category);
    }

    public function test_raw_report_attachment_download_is_not_modified(): void
    {
        Storage::fake('local');

        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $rawPdf = "%PDF-1.4\n%RawUploadedBytes";
        Storage::disk('local')->put('report-attachments/sample.pdf', $rawPdf);

        $attachment = ReportAttachment::query()->create([
            'module' => ReportModule::Operasi->value,
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'title' => 'Lampiran Asli',
            'original_name' => 'lampiran.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($rawPdf),
            'path' => 'report-attachments/sample.pdf',
            'sort_order' => 1,
            'uploaded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('report-attachments.file', $attachment))
            ->assertOk();

        $this->assertNull($response->headers->get('X-Document-Audit-Code'));
        $this->assertSame($rawPdf, $response->streamedContent());
    }
}
