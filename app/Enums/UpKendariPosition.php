<?php

namespace App\Enums;

/**
 * Jabatan of the unit UP Kendari (user, 2026-12-23), in the order of its
 * structure: Project, then Tim CBM PDM. Stored as employees.position. They are
 * no signers of the Laporan Pembangkit, so they stay out of
 * {@see EmployeePosition}; the reports of UP Kendari itself follow later.
 */
enum UpKendariPosition: string
{
    case ProjectKoordinator = 'Project Koordinator';
    case AdminProject = 'Admin Project';
    case KoordinatorCbmPdm = 'Koordinator Tim CBM PDM';
    case OfficerCbmPdm = 'Officer CBM PDM';

    public function team(): string
    {
        return match ($this) {
            self::ProjectKoordinator, self::AdminProject => 'Project',
            self::KoordinatorCbmPdm, self::OfficerCbmPdm => 'Tim CBM PDM',
        };
    }

    /**
     * The role of who holds the jabatan (user, 2026-12-28).
     */
    public function role(): RoleName
    {
        return match ($this) {
            self::ProjectKoordinator => RoleName::ProjectKoordinatorUp,
            self::AdminProject => RoleName::AdminProjectUp,
            self::KoordinatorCbmPdm => RoleName::KoordinatorCbmPdmUp,
            self::OfficerCbmPdm => RoleName::OfficerCbmPdmUp,
        };
    }

    /**
     * The divisi (work_modules.code) of the jabatan; the Project team has none.
     */
    public function division(): ?string
    {
        return match ($this) {
            self::ProjectKoordinator, self::AdminProject => null,
            self::KoordinatorCbmPdm, self::OfficerCbmPdm => 'pdm',
        };
    }
}
