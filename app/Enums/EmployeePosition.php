<?php

namespace App\Enums;

/**
 * The canonical jabatan (employees.position) that sign the Laporan Pembangkit.
 * Other positions (Operator, Staf …) stay free text; these must match exactly
 * so a report signer is resolved by unit + jabatan, never by name or LIKE.
 */
enum EmployeePosition: string
{
    case ManagerUl = 'Manager UL';
    case TeamLeaderPemeliharaan = 'Team Leader Pemeliharaan';
    case TeamLeaderOperasi = 'Team Leader Operasi';
    case TeamLeaderK3 = 'Team Leader K3 & Keamanan';
    // TL Operasi + TL Pemeliharaan in one person ({@see UnitTlStructure::Ophar}).
    case TeamLeaderOphar = 'Team Leader Ophar';
    case KoordinatorPemeliharaan = 'Koordinator Pemeliharaan';
    case KoordinatorOperasi = 'Koordinator Operasi';
    case KoordinatorK3 = 'Koordinator K3';
    case KoordinatorPdm = 'Koordinator PDM';
    case KoordinatorLogistik = 'Koordinator Logistik';
    // Bagian Fuel Facility (user, 2026-12-02): absen Non Shift like the other koordinators.
    case KoordinatorFuelFacility = 'Koordinator Fuel Facility';
    case ProjectLeader = 'Project Leader';
    case OfficePemeliharaan = 'Office Pemeliharaan';
    case OfficeOperasi = 'Office Operasi';
    case OfficeK3 = 'Office K3';
    case OfficePdm = 'Office PDM';
    case OfficeLogistik = 'Office Logistik';
    case PicPdm = 'PIC PDM';
    // Administrasi & Keuangan of a UL: makes the Laporan Realisasi Cash Card (user, 2026-11-20).
    case JofAdministrasiUmum = 'JOF Administrasi Umum';

    /** How a report names the TL Ophar (user, 2026-12-20); the stored jabatan stays "Team Leader Ophar". */
    public const REPORT_TL_OPHAR = 'TL Operasi B';

    /**
     * The jabatan as printed on reports — text only: lookups, stored steps and
     * the role keep {@see self::$value}.
     */
    public function reportLabel(): string
    {
        return $this === self::TeamLeaderOphar ? self::REPORT_TL_OPHAR : $this->value;
    }

    /**
     * A jabatan text (or a whole report body, also one saved earlier) as
     * printed on reports: "Team Leader Ophar" reads "TL Operasi B".
     *
     * @return ($text is null ? null : string)
     */
    public static function reportText(?string $text): ?string
    {
        return $text === null ? null : str_ireplace(self::TeamLeaderOphar->value, self::REPORT_TL_OPHAR, $text);
    }

    /**
     * The jabatan under a signature of the Laporan Project and of its jadwal
     * sheets (user, 2026-12-28): the Koordinator of a divisi signs as Officer,
     * "Koordinator K3" reads "Officer K3". Text only: the jabatan in Data
     * Pegawai, the role, the approval steps and every lookup stay Koordinator.
     *
     * @return ($text is null ? null : string)
     */
    public static function signerText(?string $text): ?string
    {
        return $text === null ? null : (string) preg_replace('/\bKoordinator(?= (?:Operasi|Pemeliharaan|K3|PDM|Logistik)\b)/i', 'Officer', (string) self::reportText($text));
    }

    /**
     * {@see reportText()} on every text of a nested value (a spreadsheet grid, form data).
     */
    public static function reportTexts(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => self::reportText($value),
            is_array($value) => array_map(self::reportTexts(...), $value),
            default => $value,
        };
    }

    /**
     * The divisi (work_modules.code) the jabatan belongs to; null for the
     * unit-wide jabatan (Manager UL, Project Leader).
     */
    public function division(): ?string
    {
        return match ($this) {
            self::ManagerUl, self::ProjectLeader, self::JofAdministrasiUmum => null,
            // The TL Ophar is counted with Pemeliharaan (staff lists), and also holds Operasi.
            self::TeamLeaderPemeliharaan, self::TeamLeaderOphar, self::KoordinatorPemeliharaan, self::OfficePemeliharaan => 'pemeliharaan',
            self::TeamLeaderOperasi, self::KoordinatorOperasi, self::OfficeOperasi => 'operasi',
            self::TeamLeaderK3, self::KoordinatorK3, self::OfficeK3 => 'k3',
            self::KoordinatorPdm, self::OfficePdm, self::PicPdm => 'pdm',
            self::KoordinatorLogistik, self::OfficeLogistik => 'logistik',
            self::KoordinatorFuelFacility => 'fuel_facility',
        };
    }

    /**
     * The Team Leader jabatan of a unit (Operasi, Pemeliharaan, Ophar, K3).
     */
    public function isTeamLeader(): bool
    {
        return in_array($this, [self::TeamLeaderOperasi, self::TeamLeaderPemeliharaan, self::TeamLeaderOphar, self::TeamLeaderK3], true);
    }

    /**
     * Manager UL heads a service unit (UL); every other jabatan here belongs
     * to one generating unit.
     */
    public function isServiceUnitLevel(): bool
    {
        return in_array($this, [self::ManagerUl, self::JofAdministrasiUmum], true);
    }

    /**
     * The key that keeps at most one active holder of this jabatan per unit
     * (per service unit for Manager UL), enforced by a unique index.
     */
    public function singletonKey(?int $unitId, ?int $serviceUnitId): ?string
    {
        if ($this->isServiceUnitLevel()) {
            return $serviceUnitId !== null ? "su:{$serviceUnitId}:{$this->value}" : null;
        }

        return $unitId !== null ? "unit:{$unitId}:{$this->value}" : null;
    }

    /**
     * The Koordinator jabatan of a divisi (work_modules.code) — the pemeriksa
     * (verifikator) of that divisi's Laporan Pembangkit.
     */
    public static function koordinatorFor(string $division): self
    {
        return match ($division) {
            'pemeliharaan' => self::KoordinatorPemeliharaan,
            'operasi' => self::KoordinatorOperasi,
            'k3' => self::KoordinatorK3,
            'pdm' => self::KoordinatorPdm,
            'logistik' => self::KoordinatorLogistik,
        };
    }

    /**
     * The Office jabatan of a divisi (work_modules.code).
     */
    public static function officeFor(string $division): self
    {
        return match ($division) {
            'pemeliharaan' => self::OfficePemeliharaan,
            'operasi' => self::OfficeOperasi,
            'k3' => self::OfficeK3,
            'pdm' => self::OfficePdm,
            'logistik' => self::OfficeLogistik,
        };
    }

    /**
     * Who takes the place of the Koordinator of a divisi in a unit without one
     * (user, 2026-12-28; e.g. the "Office Logistik" of PLTD Langara), first
     * match first. Empty for every other jabatan.
     *
     * @return list<self>
     */
    public function standIns(): array
    {
        return match ($this) {
            self::KoordinatorPemeliharaan => [self::OfficePemeliharaan],
            self::KoordinatorOperasi => [self::OfficeOperasi],
            self::KoordinatorK3 => [self::OfficeK3],
            self::KoordinatorPdm => [self::OfficePdm, self::PicPdm],
            self::KoordinatorLogistik => [self::OfficeLogistik],
            default => [],
        };
    }
}
