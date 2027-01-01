<?php

namespace App\Http\Controllers\Har;

use App\Enums\PermissionName;
use App\Http\Controllers\BaseInputAplikasiController;
use App\Models\User;

/**
 * Input Pemeliharaan "Laporan Input Data Aplikasi Online Pemeliharaan".
 */
class InputAplikasiController extends BaseInputAplikasiController
{
    protected function module(): string
    {
        return 'har';
    }

    protected function title(): string
    {
        return 'Laporan Input Data Aplikasi Online Pemeliharaan';
    }

    protected function page(): string
    {
        return 'har/input/input-aplikasi/index';
    }

    protected function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::HarInputView) || $user->hasPermissionTo(PermissionName::HarLaporanView);
    }

    protected function canWrite(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::HarInputWrite);
    }
}
