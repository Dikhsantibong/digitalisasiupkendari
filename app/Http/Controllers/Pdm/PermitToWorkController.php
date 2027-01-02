<?php

namespace App\Http\Controllers\Pdm;

use App\Http\Controllers\Concerns\HandlesPdmInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\OperasiPermitToWork;
use App\Models\PdmPermitToWork;
use App\Models\Unit;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\PdfPhoto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PdM "Laporan Permit to Work (PTW) Pembangkit": the permits Operasi entered for
 * the unit & month (user, 2027-01-02), read-only, with the Open/Close totals.
 * The page is the one of Permit to Work Operasi and shows at least 30 numbered
 * rows, like the paper form.
 */
class PermitToWorkController extends Controller
{
    use HandlesPdmInput;
    use RendersReportPdf;

    public const MIN_ROWS = 30;

    public function index(Request $request): Response
    {
        [$units, $unit, $month, $year] = $this->pdmReadTarget($request);

        return Inertia::render('pdm/input/permit-to-work/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => $this->pdmFilterOptions($units),
            'rows' => $this->rows($unit, $month, $year),
            'own_rows' => $this->permits($unit, $month, $year)->contains(fn (OperasiPermitToWork|PdmPermitToWork $permit): bool => $permit instanceof PdmPermitToWork),
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        [, $unit, $month, $year] = $this->pdmReadTarget($request);

        return response($this->renderPdf($unit, $month, $year), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.sprintf('Laporan_PTW_PdM_%s_%02d_%d.pdf', str_replace(' ', '_', $unit->name), $month, $year).'"',
        ]);
    }

    /**
     * The PDF bytes (portrait).
     */
    private function renderPdf(Unit $unit, int $month, int $year): string
    {
        [$view, $data] = $this->pdfView($unit, $month, $year);

        return $this->renderReportPdf($view, $data, 'portrait');
    }

    /**
     * The PDF view and its data — shared by the PDF and the editable Laporan PdM
     * document, which keeps the photos as links (`embedImages: false`) until it is printed.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year, bool $embedImages = true): array
    {
        $rows = $this->rows($unit, $month, $year, $embedImages);

        return ['pdm.input.permit-to-work-pdf', [
            'unit' => $unit,
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'rows' => $rows,
            'totalOpen' => collect($rows)->where('id', '!==', null)->where('status', 'open')->count(),
            'totalClose' => collect($rows)->where('id', '!==', null)->where('status', 'close')->count(),
            'totalEviden' => collect($rows)->whereNotNull('eviden_url')->count(),
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * The permits of Operasi, or what PdM saved itself before 2027-01-02 in a
     * month Operasi has none.
     *
     * @return Collection<int, OperasiPermitToWork>|Collection<int, PdmPermitToWork>
     */
    public function permits(Unit $unit, int $month, int $year): Collection
    {
        $permits = OperasiPermitToWork::filled($unit->id, $year, $month);

        return $permits->isNotEmpty()
            ? $permits
            : PdmPermitToWork::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->orderBy('no_urut')->get();
    }

    /**
     * The permits followed by blank numbered rows up to {@see self::MIN_ROWS}.
     *
     * @return list<array{id: int|null, no_urut: int, uraian: string, tanggal: string, status: string, eviden: string|null, eviden_url: string|null}>
     */
    private function rows(Unit $unit, int $month, int $year, bool $embedImages = false): array
    {
        $rows = $this->permits($unit, $month, $year)
            ->values()
            ->map(fn (OperasiPermitToWork|PdmPermitToWork $p, int $i): array => [
                'id' => $p->id,
                'no_urut' => $i + 1,
                'uraian' => (string) ($p->uraian ?? ''),
                'tanggal' => $p->tanggal?->format('Y-m-d') ?? '',
                'status' => strtolower((string) $p->status) === 'close' ? 'close' : 'open',
                'eviden' => $p->eviden,
                'eviden_url' => $this->evidenUrl($p->eviden, $embedImages),
            ])->all();

        for ($n = count($rows) + 1; $n <= self::MIN_ROWS; $n++) {
            $rows[] = ['id' => null, 'no_urut' => $n, 'uraian' => '', 'tanggal' => '', 'status' => 'open', 'eviden' => null, 'eviden_url' => null];
        }

        return $rows;
    }

    /**
     * Public media URL for the page, or a resized data URI for dompdf.
     */
    private function evidenUrl(?string $path, bool $embed): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return $embed ? PdfPhoto::dataUri($path, maxSide: 280) : PublicMediaController::url($path);
    }
}
