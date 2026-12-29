<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdm\Formulir\AxialConrodController;
use App\Http\Controllers\Pdm\Formulir\BatteryVoltageController;
use App\Http\Controllers\Pdm\Formulir\ClearanceValveController;
use App\Http\Controllers\Pdm\Formulir\CombustionPressureController;
use App\Http\Controllers\Pdm\Formulir\CounterWeightController;
use App\Http\Controllers\Pdm\Formulir\CrankshaftDeflectionController;
use App\Http\Controllers\Pdm\Formulir\HydrotestController;
use App\Http\Controllers\Pdm\Formulir\InjectorPressureController;
use App\Http\Controllers\Pdm\Formulir\LubeQualityController;
use App\Http\Controllers\Pdm\Formulir\MotorCurrentController;
use App\Http\Controllers\Pdm\Formulir\PdmFormulirController;
use App\Http\Controllers\Pdm\Formulir\PrelubeTestController;
use App\Http\Controllers\Pdm\Formulir\TimingInjectionPumpController;
use App\Http\Controllers\Pdm\Formulir\VibrationController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Formulir PdM hub (/pdm/formulir): the technical formulir per mesin &
 * tanggal uji moved from Akses 2 — Pengusahaan HAR to the PdM module (user,
 * 2026-12-03, fase 1). Each formulir route is registered from CONTROLLERS.
 */
class FormulirHubController extends Controller
{
    /** @var array<string, class-string<PdmFormulirController>> URL slug => controller, in menu order */
    public const CONTROLLERS = [
        'prelube-test' => PrelubeTestController::class,
        'hydrotest' => HydrotestController::class,
        'timing-injection-pump' => TimingInjectionPumpController::class,
        'crankshaft-deflection' => CrankshaftDeflectionController::class,
        'counter-weight' => CounterWeightController::class,
        'axial-conrod' => AxialConrodController::class,
        'clearance-valve' => ClearanceValveController::class,
        'combustion-pressure' => CombustionPressureController::class,
        'injector-pressure' => InjectorPressureController::class,
        'motor-current' => MotorCurrentController::class,
        'vibration' => VibrationController::class,
        'lube-quality' => LubeQualityController::class,
        'battery-voltage' => BatteryVoltageController::class,
    ];

    /**
     * Formulir Pemeliharaan (user, 2026-12-11): the formulir done on a P1–P5
     * pemeliharaan live under /har/formulir-pemeliharaan; the PdM menu keeps
     * Kualitas Pelumas, Vibrasi & Tekanan Pembakaran under /pdm/formulir.
     *
     * @var list<string>
     */
    public const HAR_SLUGS = [
        'prelube-test',
        'hydrotest',
        'timing-injection-pump',
        'crankshaft-deflection',
        'counter-weight',
        'axial-conrod',
        'clearance-valve',
        'injector-pressure',
        'motor-current',
        'battery-voltage',
    ];

    /** Route-name prefix of a formulir: har.formulir-pemeliharaan or pdm.formulir. */
    public static function routePrefix(string $slug): string
    {
        return in_array($slug, self::HAR_SLUGS, true) ? 'har.formulir-pemeliharaan' : 'pdm.formulir';
    }

    /** @return array<string, class-string<PdmFormulirController>> */
    public static function harControllers(): array
    {
        return array_intersect_key(self::CONTROLLERS, array_flip(self::HAR_SLUGS));
    }

    /** @return array<string, class-string<PdmFormulirController>> */
    public static function pdmControllers(): array
    {
        return array_diff_key(self::CONTROLLERS, array_flip(self::HAR_SLUGS));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(self::canOpen($user), 403);

        return Inertia::render('pdm/formulir/index', ['scope' => 'pdm']);
    }

    public function harIndex(Request $request): Response
    {
        $user = $request->user();
        abort_unless(self::canOpen($user), 403);

        return Inertia::render('pdm/formulir/index', ['scope' => 'har']);
    }

    /** The old /pdm/formulir/{slug}[/pdf] link of a Formulir Pemeliharaan, query kept. */
    public function moved(Request $request, string $slug, string $action = 'index'): RedirectResponse
    {
        return redirect()->route(self::routePrefix($slug).".{$slug}.{$action}", $request->query());
    }

    /** PdM, or Pemeliharaan (user, 2026-12-08): Akses 1, Akses 2 or the Harmes / Harlist per-formulir permission. */
    public static function canOpen(User $user): bool
    {
        if (collect([
            PermissionName::PdmInputView,
            PermissionName::PdmInputWrite,
            PermissionName::HarInputView,
            PermissionName::HarPengusahaanView,
            PermissionName::HarLapanganAirPendingin,
        ])->contains(fn (PermissionName $permission): bool => $user->hasPermissionTo($permission))) {
            return true;
        }

        return collect(array_keys(self::CONTROLLERS))
            ->contains(fn (string $slug): bool => $user->hasPermissionTo('har.lapangan.'.str_replace('-', '_', $slug)));
    }
}
