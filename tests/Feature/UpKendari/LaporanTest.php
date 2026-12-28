<?php

namespace Tests\Feature\UpKendari;

use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Models\Unit;
use App\Models\UpKendariDocumentRecord;
use App\Models\UpKendariFormulirRecord;
use App\Models\UpKendariJadwalRow;
use App\Models\UpKendariProjectRecord;
use App\Models\User;
use App\Services\Reports\ReportAttachmentMerger;
use App\Services\UpKendari\LaporanBuilder;
use App\Support\UpKendariFormulir;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan CBM, PDM & Maturity Level UPDK Kendari per semester (user, 2026-12-24).
 */
class LaporanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $up;

    private Unit $site;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Carbon::setTestNow('2026-12-24 01:00:00');
        $this->seedAccessControl();

        $this->site = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'type' => UnitType::Pltd, 'is_active' => true]);
        $this->up = Unit::factory()->create(['code' => 'UP-KENDARI', 'name' => 'UP Kendari', 'type' => UnitType::Up, 'service_unit_id' => null, 'is_active' => true]);
        $this->user = $this->userWithRole(RoleName::OfficerCbmPdmUp, $this->up);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_page_opens_on_the_current_semester_and_lists_the_daftar_isi(): void
    {
        $this->measurement('2026-12-05');

        $this->actingAs($this->user)->get(route('up-kendari.laporan.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('up-kendari/laporan/index')
            ->where('filters', ['semester' => 2, 'year' => 2026])
            ->where('has_saved', false)
            ->where('contents', function ($contents): bool {
                $items = collect($contents)->keyBy('no');

                return $items['1.1']['title'] === 'Daftar IK'
                    && $items['2.4.1']['saved'] && ! $items['2.4.2']['saved']
                    && $items['3.3']['saved'] && ! $items['3.4']['saved']
                    && ! $items['2.1.2']['format'] && $items['2.']['key'] === null
                    && $items['3.8']['title'] === 'Hasil Pengukuran Ultrasound';
            }));

        $this->actingAs($this->user)->get(route('up-kendari.laporan.index', ['semester' => 1, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->where('contents', fn ($contents): bool => ! collect($contents)->firstWhere('no', '2.4.1')['saved']));
    }

    public function test_a_semester_holds_only_its_own_measurements_and_counts_the_jadwal_of_its_months(): void
    {
        $this->measurement('2026-06-30', 'Juni');
        $this->measurement('2026-07-01', 'Juli');
        UpKendariJadwalRow::factory()->create(['jadwal' => 'cbm-quarterly', 'year' => 2026, 'unit_id' => $this->site->id, 'rencana' => ['3-1', '8-2', '11-3'], 'realisasi' => ['8-2']]);
        $this->project('tim-maturity-level', ['nama' => 'Ikbal Patappoi']);
        $this->project('sertifikat-kompetensi', ['nama' => 'Triono', 'judul' => 'VA', 'berlaku_sampai' => '2026-12-23']);

        $data = app(LaporanBuilder::class)->build(2, 2026);
        $html = app(LaporanBuilder::class)->bodyHtml($data);

        $this->assertStringContainsString('SEMESTER II TAHUN 2026', $html);
        $this->assertStringContainsString('Ikbal Patappoi', $html);
        $this->assertStringContainsString('Engine Juli', $html);
        $this->assertStringNotContainsString('Engine Juni', $html);

        $rows = collect($data['report']['resume']['groups'])->flatMap(fn (array $group): array => $group['rows'])->keyBy('deskripsi');
        $this->assertSame([2, 1, '50%'], [$rows['Jadwal CBM Quarterly']['target'], $rows['Jadwal CBM Quarterly']['realisasi'], $rows['Jadwal CBM Quarterly']['analisa']]);
        $this->assertNull($rows['Jadwal Tim CBM PDM']['target']);
        $this->assertSame(1, $rows['Kualitas Oli']['realisasi']);
        $this->assertSame('1 sertifikat kedaluwarsa', $rows['Sertifikat Kompetensi']['keterangan']);
        $this->assertSame('50%', $data['report']['resume']['average']);

        // Every line of the Daftar Isi points at a section that is in the document.
        preg_match_all('/href="#([^"]+)"/', $html, $links);
        $this->assertCount(count($data['outline']) + 2, $links[1]);
        foreach (array_unique($links[1]) as $anchor) {
            $this->assertSame(1, substr_count($html, 'id="'.$anchor.'"'), $anchor);
        }
    }

    public function test_the_document_shows_photos_by_url_and_the_pdf_holds_them(): void
    {
        $photo = fn (string $disk, string $path) => tap($path, fn () => Storage::disk($disk)->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')));
        $this->measurement('2026-12-05')->update(['photos' => [$photo('public', 'up-kendari/formulir/a.png')]]);
        $this->project('lampiran', ['jenis' => 'Dokumentasi Kegiatan', 'judul' => 'Kunjungan'], [['path' => $photo('local', 'up-kendari/lampiran/b.png'), 'name' => 'b.png']], '2026-12-06');

        $builder = app(LaporanBuilder::class);
        $html = $builder->bodyHtml($builder->build(2, 2026));
        $this->assertStringContainsString('/media/public/up-kendari/formulir/a.png', $html);
        $this->assertStringContainsString('/up-kendari/berkas/lampiran/b.png', $html);

        $embedded = $builder->embedPhotos($html.'<img src="/up-kendari/berkas/../../.env"><img src="/media/public/employees/x.jpg">');
        $this->assertStringNotContainsString('/up-kendari/berkas/', $embedded);
        $this->assertStringNotContainsString('/media/public/', $embedded);
        $this->assertSame(2, substr_count($embedded, 'src=""'));
    }

    public function test_the_report_is_saved_reloaded_and_printed_with_its_attachments(): void
    {
        config(['reports.pdf_background' => false]);
        $this->measurement('2026-12-05', 'Uji');
        Storage::disk('local')->put('up-kendari/daftar-ik/ik.pdf', Pdf::loadHTML('<p>IK</p>')->output());
        $this->project('daftar-ik', ['judul' => 'IK Vibrasi'], [['path' => 'up-kendari/daftar-ik/ik.pdf', 'name' => 'IK.pdf']]);
        $period = ['semester' => 2, 'year' => 2026];

        $this->actingAs($this->user)->get(route('up-kendari.laporan.document.edit', $period))->assertOk()
            ->assertInertia(fn ($page) => $page->component('up-kendari/laporan/document')->where('can_write', true)->where('has_saved', false)
                ->loadDeferredProps(fn ($deferred) => $deferred->where('document_number', 'LAP-CBM-PDM/UP-KENDARI/SMT-II/2026')->where('content', fn (string $html): bool => str_contains($html, 'Engine Uji'))));

        $this->actingAs($this->user)->post(route('up-kendari.laporan.document.store'), [...$period, 'format' => 'html', 'content_html' => '<div class="pdm-section">Teks yang diubah</div>'])
            ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $record = UpKendariDocumentRecord::query()->sole();
        $this->assertSame([$this->up->id, 2, 2026, $this->user->id], [$record->unit_id, $record->semester, $record->year, $record->created_by]);
        $this->actingAs($this->user)->get(route('up-kendari.laporan.index', $period))->assertInertia(fn ($page) => $page->where('has_saved', true));

        $pdf = $this->actingAs($this->user)->get(route('up-kendari.laporan.document.pdf', $period))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        // The edited page, then the IK file.
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf));

        $this->actingAs($this->user)->post(route('up-kendari.laporan.document.regenerate'), $period)->assertInertiaFlash('toast.type', 'success');
        $this->assertStringContainsString('Engine Uji', $record->refresh()->content_html);
        $this->assertSame(1, UpKendariDocumentRecord::query()->count());
    }

    public function test_only_up_kendari_opens_it(): void
    {
        $leader = $this->userWithRole(RoleName::KoordinatorPdm, $this->site);

        foreach (['index', 'document.edit', 'document.pdf'] as $page) {
            $this->actingAs($leader)->get(route("up-kendari.laporan.{$page}"))->assertForbidden();
        }
        foreach (['store', 'regenerate'] as $action) {
            $this->actingAs($leader)->post(route("up-kendari.laporan.document.{$action}"), ['semester' => 1, 'year' => 2026])->assertForbidden();
        }
        $this->actingAs($this->user)->post(route('up-kendari.laporan.document.store'), ['semester' => 3, 'year' => 2026, 'format' => 'html', 'content_html' => 'x'])->assertSessionHasErrors('semester');
    }

    public function test_appending_nothing_leaves_the_report_as_it_is(): void
    {
        $main = Pdf::loadHTML('<p>Laporan</p>')->output();

        $this->assertSame($main, app(ReportAttachmentMerger::class)->appendPdfs($main, []));
        $this->assertSame($main, app(ReportAttachmentMerger::class)->appendPdfs($main, [['bytes' => '', 'title' => 'IK', 'originalName' => 'hilang.pdf', 'scopeLabel' => '', 'periodLabel' => '']]));
    }

    private function measurement(string $date, string $name = 'A'): UpKendariFormulirRecord
    {
        $values = UpKendariFormulir::values('kualitas-oli');
        foreach (UpKendariFormulir::measuredRows('kualitas-oli') as $row) {
            $values[$row][UpKendariFormulir::FORMS['kualitas-oli']['columns'][0]['key']] = '71,5';
        }

        return UpKendariFormulirRecord::factory()->create(['formulir' => 'kualitas-oli', 'unit_id' => $this->up->id, 'site_unit_id' => $this->site->id, 'measured_at' => $date, 'engine' => "Engine {$name}", 'values' => $values]);
    }

    /**
     * @param  array<string, string>  $data
     * @param  list<array{path: string, name: string}>  $files
     */
    private function project(string $input, array $data, array $files = [], ?string $date = null): UpKendariProjectRecord
    {
        return UpKendariProjectRecord::factory()->create(['input' => $input, 'unit_id' => $this->up->id, 'data' => $data, 'files' => $files, 'dated_at' => $date]);
    }
}
