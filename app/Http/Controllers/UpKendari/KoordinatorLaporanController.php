<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\OrientationPdfMerger;
use App\Support\Indonesian;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Laporan Koordinator Project of UP Kendari per month (user, 2026-12-29: "buat
 * dulu hanya berisi cover"). What it reports comes later, as more
 * `.pdm-section` blocks in the same body. Not the report of the same name that
 * a Project Leader makes for one pembangkit (ProjectLeader\LaporanController).
 */
class KoordinatorLaporanController extends Controller
{
    use EmbedsReportLogo;
    use RendersReportPdf;

    private const FOOTER = 'PLN NUSANTARA POWER UP KENDARI - LAPORAN KOORDINATOR PROJECT';

    public function index(Request $request): InertiaResponse
    {
        [$month, $year] = $this->target($request);
        $current = Carbon::now(PresenceRecorder::TIMEZONE)->year;

        return Inertia::render('up-kendari/koordinator/laporan/index', [
            'filters' => ['month' => $month, 'year' => $year],
            'options' => ['years' => collect(range($current - 3, $current + 1))->push($year)->unique()->sort()->values()->all()],
            'content' => $this->body($month, $year),
            'content_styles' => $this->styles(),
        ]);
    }

    public function pdf(Request $request, OrientationPdfMerger $merger): Response
    {
        [$month, $year] = $this->target($request);

        return $this->pdfBytesResponse(
            $merger->renderSections($this->styles(), $this->embedAssets($this->body($month, $year)), 'pdm-section', 'pdm-landscape', self::FOOTER, unnumberedPages: 1),
            sprintf('laporan-koordinator-project-up-kendari-%04d-%02d.pdf', $year, $month),
            $request->boolean('download'),
        );
    }

    private function body(int $month, int $year): string
    {
        return View::make('up-kendari.koordinator.laporan-body', ['period' => Indonesian::monthName($month).' '.$year])->render();
    }

    private function styles(): string
    {
        return View::make('pdm.laporan.styles')->render();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function target(Request $request): array
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariKoordinatorView), 403);

        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $month = $request->integer('month');
        $year = $request->integer('year');

        return [
            $month >= 1 && $month <= 12 ? $month : $now->month,
            $year >= 2000 && $year <= 2100 ? $year : $now->year,
        ];
    }
}
