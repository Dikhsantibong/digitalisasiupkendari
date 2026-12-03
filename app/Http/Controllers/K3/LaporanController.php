<?php

namespace App\Http\Controllers\K3;

use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\ResolvesUlReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Laporan (modul K3): entry point to the editable full report document,
 * which also carries the true-to-print PDF preview.
 */
class LaporanController extends Controller
{
    use ResolvesUlReport;

    public function index(Request $request): Response
    {
        $user = $request->user();
        // One Laporan page for both accesses: the Laporan Pembangkit (Akses 1)
        // and the Laporan Pengusahaan (Akses 2), each card behind its permission.
        abort_unless($user->hasPermissionTo(PermissionName::K3LaporanView) || $user->hasPermissionTo(PermissionName::K3PengusahaanView), 403);

        $props = $this->ulIndexProps($request);
        $now = Carbon::now();

        return Inertia::render('k3/laporan/index', [
            'filters' => $props['filters'],
            'options' => ['uls' => $props['uls'], 'units' => $props['units'], 'years' => range($now->year - 3, $now->year + 1)],
        ]);
    }
}
