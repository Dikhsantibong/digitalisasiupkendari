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

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(self::canOpen($user), 403);

        return Inertia::render('pdm/formulir/index');
    }

    /** PdM, or Pemeliharaan (user, 2026-12-08): Akses 1, Akses 2 or the Harmes / Harlist per-formulir permission. */
    public static function canOpen(User $user): bool
    {
        if (collect([
            PermissionName::PdmInputView,
            PermissionName::PdmInputWrite,
            PermissionName::HarInputView,
            PermissionName::HarPengusahaanView,
        ])->contains(fn (PermissionName $permission): bool => $user->hasPermissionTo($permission))) {
            return true;
        }

        return collect(array_keys(self::CONTROLLERS))
            ->contains(fn (string $slug): bool => $user->hasPermissionTo('har.lapangan.'.str_replace('-', '_', $slug)));
    }
}
