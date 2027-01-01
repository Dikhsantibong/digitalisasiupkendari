<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\PermissionName;
use App\Http\Controllers\BaseInputAplikasiController;
use App\Models\User;

/**
 * Input PdM "Laporan Input Data Aplikasi PdM Pembangkit".
 */
class InputAplikasiController extends BaseInputAplikasiController
{
    protected function module(): string
    {
        return 'pdm';
    }

    protected function title(): string
    {
        return 'Laporan Input Data Aplikasi PdM Pembangkit';
    }

    protected function page(): string
    {
        return 'pdm/input/input-aplikasi/index';
    }

    protected function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputView) || $user->hasPermissionTo(PermissionName::PdmLaporanView);
    }

    protected function canWrite(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputWrite);
    }
}
