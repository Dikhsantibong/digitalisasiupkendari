<?php

namespace App\Http\Controllers\K3;

use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Services\K3\K3PengusahaanReport;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * The PDF of one Akses 2 — K3 input / formulir: the same sheet the Laporan K3 &
 * KAM prints for it ({@see K3PengusahaanReport}), on its own.
 */
class PengusahaanPdfController extends Controller
{
    use AuthorizesFieldInput, EmbedsReportLogo, RendersReportPdf, ResolvesPengusahaanUl;

    public function __construct(private readonly K3PengusahaanReport $report) {}

    public function show(Request $request, string $page): Response
    {
        $user = $request->user();
        // The Koordinator K3 fills (and prints) the inputs, not the formulir.
        $inputPermission = in_array($page, K3PengusahaanReport::FORMULIR, true) ? null : PermissionName::K3PengusahaanInput;
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanView, $inputPermission), 403);

        [$induk, , $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);
        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);
        // Emergency Facility shows one periode at a time (M1 … M4, Bulanan).
        $periode = strtoupper(trim((string) $request->query('periode', ''))) ?: null;

        $section = UlReportScope::run($induk, fn (): array => $this->report->sheet($page, $induk, $month, $year, $periode));

        $sheet = View::make('k3.laporan.partials.pengusahaan-section', [
            'section' => $section,
            'unit' => ['name' => $ulLabel],
            'period' => ['label' => Indonesian::monthName($month).' '.$year],
            'emptyText' => 'Belum diisi pada periode ini.',
        ])->render();

        return $this->streamReportPdf(
            $request,
            'k3.pengusahaan.pdf',
            ['title' => $section['title'], 'content' => $this->embedAssets($sheet)],
            Str::slug("{$section['title']} {$ulLabel} {$month} {$year}", '_').'.pdf',
            $section['orientation'],
        );
    }
}
