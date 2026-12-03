<?php

namespace App\Http\Controllers\Har;

use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\ResolvesUlReport;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\Har\HarReportBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Laporan (modul HAR): the monthly maintenance report. Computed by
 * {@see HarReportBuilder} and previewed for print-to-PDF.
 */
class LaporanController extends Controller
{
    use ResolvesUlReport;

    public function __construct(private readonly HarReportBuilder $builder) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        // One Laporan page for both accesses: the Laporan Pembangkit (Akses 1)
        // and the Laporan Pengusahaan (Akses 2), each card behind its permission.
        abort_unless($user->hasPermissionTo(PermissionName::HarLaporanView) || $user->hasPermissionTo(PermissionName::HarPengusahaanView), 403);

        $props = $this->ulIndexProps($request);
        $now = Carbon::now();

        return Inertia::render('har/laporan/index', [
            'filters' => $props['filters'],
            'options' => ['uls' => $props['uls'], 'units' => $props['units'], 'years' => range($now->year - 3, $now->year + 1)],
        ]);
    }

    public function monthly(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarLaporanView), 403);

        $unit = $this->resolveUnit($request);
        [$month, $year] = [(int) $request->integer('month'), (int) $request->integer('year')];

        return Inertia::render('har/laporan/monthly', [
            'data' => $this->builder->monthly($unit, $month, $year),
        ]);
    }

    private function resolveUnit(Request $request): Unit
    {
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($request->user()->canAccessUnit($unit), 403);

        return $unit;
    }
}
