<?php

namespace App\Services\Har;

use App\Enums\PermissionName;
use App\Models\HarAxialConrod;
use App\Models\HarBatteryVoltage;
use App\Models\HarClearanceValve;
use App\Models\HarCounterWeight;
use App\Models\HarCrankshaftDeflection;
use App\Models\HarHydrotest;
use App\Models\HarInjectorPressure;
use App\Models\HarMotorCurrent;
use App\Models\HarPrelubeTest;
use App\Models\HarTimingInjectionPump;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The Formulir Pemeliharaan due with a P1–P5 of the Jadwal P0 - P5 (user,
 * 2026-12-11): shown with the P0 - P5 task in Tugas Hari Ini, each done once
 * the formulir of that mesin & date is saved. P0 needs none.
 */
class P0P5Formulir
{
    private const P1_P2 = ['prelube-test', 'hydrotest', 'timing-injection-pump', 'axial-conrod', 'motor-current', 'battery-voltage'];

    private const P3_P5 = ['prelube-test', 'hydrotest', 'timing-injection-pump', 'axial-conrod', 'clearance-valve', 'injector-pressure', 'crankshaft-deflection', 'counter-weight'];

    /** @var array<string, list<string>> */
    public const RULES = [
        'P1' => self::P1_P2,
        'P2' => self::P1_P2,
        'P3' => self::P3_P5,
        'P4' => self::P3_P5,
        'P5' => self::P3_P5,
    ];

    /** @var array<string, array{0: string, 1: class-string<Model>}> slug => [label, model] */
    public const FORMULIR = [
        'prelube-test' => ['Prelube Test', HarPrelubeTest::class],
        'hydrotest' => ['Hydrotest', HarHydrotest::class],
        'timing-injection-pump' => ['Timing Pump', HarTimingInjectionPump::class],
        'axial-conrod' => ['Axial Conrod', HarAxialConrod::class],
        'motor-current' => ['Arus Motor', HarMotorCurrent::class],
        'battery-voltage' => ['Baterai', HarBatteryVoltage::class],
        'clearance-valve' => ['Clearance Valve', HarClearanceValve::class],
        'injector-pressure' => ['Injektor', HarInjectorPressure::class],
        'crankshaft-deflection' => ['Crankshaft', HarCrankshaftDeflection::class],
        'counter-weight' => ['Counter Weight', HarCounterWeight::class],
    ];

    /**
     * The formulir slugs due for the code of the day (e.g. "P2"), in order.
     *
     * @return list<string>
     */
    public static function slugsFor(?string $code): array
    {
        return self::RULES[strtoupper(trim((string) $code))] ?? [];
    }

    /**
     * The due formulir of a mesin & date with their saved state and link.
     *
     * @return list<array{slug: string, label: string, done: bool, url: string|null}>
     */
    public static function forTask(?string $code, int $unitId, ?int $machineId, string $date, ?User $user = null): array
    {
        if ($machineId === null) {
            return [];
        }

        return array_map(function (string $slug) use ($unitId, $machineId, $date, $user): array {
            [$label, $model] = self::FORMULIR[$slug];

            return [
                'slug' => $slug,
                'label' => $label,
                'done' => $model::query()->where('unit_id', $unitId)->where('machine_id', $machineId)->whereDate('test_date', $date)->exists(),
                'url' => $user === null || self::canOpen($user, $slug)
                    ? route("har.formulir-pemeliharaan.{$slug}.index", ['unit_id' => $unitId, 'machine_id' => $machineId, 'test_date' => $date], false)
                    : null,
            ];
        }, self::slugsFor($code));
    }

    private static function canOpen(User $user, string $slug): bool
    {
        return collect([PermissionName::PdmInputView, PermissionName::HarInputView, PermissionName::HarPengusahaanView])
            ->contains(fn (PermissionName $permission): bool => $user->hasPermissionTo($permission))
            || $user->hasPermissionTo('har.lapangan.'.str_replace('-', '_', $slug));
    }
}
