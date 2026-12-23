<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Services\UpKendari\UpKendariDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dashboard of UP Kendari on a page of its own: the phone's Beranda is the
 * card menu, so its accounts open the figures from a tile. The desktop shows
 * the same section on the Dashboard.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, UpKendariDashboard $dashboard): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::UpKendariJadwalView) || $user->hasPermissionTo(PermissionName::UpKendariFormulirView), 403);

        return Inertia::render('up-kendari/dashboard/index', [
            'up_kendari' => Inertia::defer(fn (): array => $dashboard->build($user, Carbon::now())),
        ]);
    }
}
