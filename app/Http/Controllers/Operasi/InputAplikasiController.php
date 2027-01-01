<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\PermissionName;
use App\Http\Controllers\BaseInputAplikasiController;
use App\Models\User;

/**
 * Input Operasi "Laporan Input Data Aplikasi Pembangkit".
 */
class InputAplikasiController extends BaseInputAplikasiController
{
    protected function module(): string
    {
        return 'operasi';
    }

    protected function title(): string
    {
        return 'Laporan Input Data Aplikasi Pembangkit';
    }

    protected function page(): string
    {
        return 'operasi/input/input-aplikasi/index';
    }

    protected function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperasiInputView) || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    protected function canWrite(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperasiInputWrite);
    }
}
