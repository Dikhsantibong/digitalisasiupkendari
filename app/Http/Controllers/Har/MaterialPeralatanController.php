<?php

namespace App\Http\Controllers\Har;

use App\Enums\PermissionName;
use App\Http\Controllers\BaseMaterialPeralatanController;
use App\Models\Employee;
use App\Models\HarJadwalInventaris;
use App\Models\HarMaterialPeralatan;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Support\Carbon;

/**
 * Input Pemeliharaan "Laporan Material dan Peralatan": the Koordinator
 * Pemeliharaan (har.input.write) prepares the list & stock; Harmes / Harlist
 * (har.lapangan.material_peralatan) check each item.
 */
class MaterialPeralatanController extends BaseMaterialPeralatanController
{
    protected function modelClass(): string
    {
        return HarMaterialPeralatan::class;
    }

    protected function page(): string
    {
        return 'har/input/material-peralatan/index';
    }

    protected function moduleName(): string
    {
        return 'pemeliharaan';
    }

    protected function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarInputView, PermissionName::HarLapanganMaterialPeralatan)
            || $user->hasPermissionTo(PermissionName::HarLaporanView);
    }

    protected function canManage(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::HarInputWrite);
    }

    protected function canCheckField(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarInputWrite, PermissionName::HarLapanganMaterialPeralatan);
    }

    /**
     * The check is today's realisasi of the petugas' Jadwal Inventarisasi
     * Tools & Material (user, 2026-12-10), recorded in realisasi_cek (WITA
     * date) — also on a day that was not planned.
     */
    protected function afterCheck(Unit $unit, User $user): void
    {
        $employee = Employee::query()->where('user_id', $user->id)->where('unit_id', $unit->id)->where('is_active', true)->first(['id']);

        if ($employee === null) {
            return;
        }

        $today = Carbon::now(PresenceRecorder::TIMEZONE);
        $record = HarJadwalInventaris::query()->firstOrNew([
            'unit_id' => $unit->id,
            'employee_id' => $employee->id,
            'year' => $today->year,
            'month' => $today->month,
        ]);
        // Day keys are numeric: assign (array spread would renumber them).
        $checkedDays = (array) ($record->realisasi_cek ?? []);
        $checkedDays[(string) $today->day] = '1';
        $record->realisasi_cek = $checkedDays;
        $record->save();
    }
}
