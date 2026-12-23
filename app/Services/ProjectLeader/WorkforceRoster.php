<?php

namespace App\Services\ProjectLeader;

use App\Enums\EmployeePosition;
use App\Enums\UpKendariPosition;
use App\Models\Employee;
use App\Models\Unit;
use Illuminate\Support\Collection;

/**
 * The tenaga kerja of a pembangkit in the reports of its Project Leader (user,
 * 2026-12-24), in the order of the Formasi Tenaga Kerja: every active employee
 * of the unit except the Manager UL, JOF, Team Leaders and their Staf. The
 * report of PLTD Wua-Wua also counts the Tim CBM PDM of UP Kendari.
 *
 * @phpstan-type Fungsi array{no: int, uraian: string, employees: list<Employee>}
 */
class WorkforceRoster
{
    /** The unit whose report counts the Tim CBM PDM of UP Kendari. */
    private const UNIT_WITH_CBM_TEAM = 'PLTD-WUAWUA';

    private const UP_KENDARI = 'UP-KENDARI';

    /** Staf of the Team Leaders: no tenaga kerja of the Project Leader. */
    private const TEAM_LEADER_STAFF = ['staf operasi', 'staf pemeliharaan', 'staf k3', 'staf k3 & keamanan'];

    /**
     * @return Collection<int, Employee>
     */
    public function employees(Unit $unit): Collection
    {
        return collect($this->formasi($unit))->flatMap(fn (array $fungsi): array => $fungsi['employees'])->values();
    }

    /**
     * The Formasi Tenaga Kerja: the regu one person per line, every other
     * uraian/fungsi with all of its people under one number.
     *
     * @return list<Fungsi>
     */
    public function formasi(Unit $unit): array
    {
        $rows = $this->roster($unit)
            ->map(fn (Employee $employee): array => [...$this->fungsi($employee), 'employee' => $employee])
            ->sort(fn (array $a, array $b): int => [$a['order'], $a['uraian_sort'], $a['employee']->name] <=> [$b['order'], $b['uraian_sort'], $b['employee']->name]);

        $formasi = [];
        foreach ($rows as $row) {
            $last = array_key_last($formasi);
            if (! $row['alone'] && $last !== null && $formasi[$last]['uraian'] === $row['uraian']) {
                $formasi[$last]['employees'][] = $row['employee'];
            } else {
                $formasi[] = ['no' => count($formasi) + 1, 'uraian' => $row['uraian'], 'employees' => [$row['employee']]];
            }
        }

        return $formasi;
    }

    /**
     * @return Collection<int, Employee>
     */
    private function roster(Unit $unit): Collection
    {
        $team = [UpKendariPosition::KoordinatorCbmPdm->value, UpKendariPosition::OfficerCbmPdm->value];

        return Employee::query()
            ->with(['certificates', 'unit:id,name,code', 'user'])
            ->where('is_active', true)
            ->where(function ($query) use ($unit, $team): void {
                $query->where('unit_id', $unit->id);
                if ($unit->code === self::UNIT_WITH_CBM_TEAM) {
                    $query->orWhere(fn ($q) => $q->whereIn('position', $team)->whereRelation('unit', 'code', self::UP_KENDARI));
                }
            })
            ->orderBy('name')
            ->get()
            ->reject(fn (Employee $e): bool => $e->isTeamLeader()
                || $e->canonicalPosition()?->isServiceUnitLevel() === true
                || in_array(mb_strtolower(trim((string) $e->position)), self::TEAM_LEADER_STAFF, true))
            ->values();
    }

    /**
     * Uraian/fungsi of an employee and its place in the Formasi.
     *
     * @return array{order: int, uraian: string, uraian_sort: string, alone: bool}
     */
    private function fungsi(Employee $employee): array
    {
        $position = trim((string) $employee->position);

        if ($employee->regu !== null) {
            return [
                'order' => 20,
                'uraian' => $employee->is_shift_leader ? 'Leader Shift' : 'Operator',
                'uraian_sort' => $employee->regu.($employee->is_shift_leader ? '0' : '1'),
                'alone' => true,
            ];
        }

        [$order, $uraian] = match (true) {
            $position === EmployeePosition::ProjectLeader->value => [1, 'Koord. Project'],
            in_array($position, [EmployeePosition::KoordinatorK3->value, EmployeePosition::OfficeK3->value], true) => [2, 'Officer K3L'],
            in_array($position, [EmployeePosition::KoordinatorLogistik->value, EmployeePosition::OfficeLogistik->value], true) => [3, 'Officer Logistik & Warehouse'],
            in_array($position, [EmployeePosition::KoordinatorPdm->value, EmployeePosition::OfficePdm->value, EmployeePosition::PicPdm->value], true) => [4, 'Officer Predictive Maintenance & MatLev.'],
            $position === EmployeePosition::KoordinatorOperasi->value => [5, 'Koordinator Operasi'],
            $position === EmployeePosition::OfficeOperasi->value => [6, 'Officer Operasi'],
            $position === EmployeePosition::KoordinatorPemeliharaan->value => [7, 'Koordinator Pemeliharaan'],
            $position === EmployeePosition::OfficePemeliharaan->value => [8, 'Officer Pemeliharaan'],
            $position === EmployeePosition::KoordinatorFuelFacility->value => [9, 'Officer Fuel Facility'],
            $position === Employee::POSITION_HARMES => [30, 'Teknisi Mekanik'],
            $position === Employee::POSITION_HARLIST => [31, 'Teknisi Elektrik'],
            $position === Employee::POSITION_ASME => [32, 'Ass. Mekanik'],
            $this->isCbmPdm($position) => [50, 'Officer CBM, PDM & MATLEV'],
            // A jabatan the format does not name keeps its own name.
            default => [40, $position === '' ? 'Tenaga Kerja' : $position],
        };

        return ['order' => $order, 'uraian' => $uraian, 'uraian_sort' => $uraian, 'alone' => false];
    }

    private function isCbmPdm(string $position): bool
    {
        return in_array($position, [UpKendariPosition::KoordinatorCbmPdm->value, UpKendariPosition::OfficerCbmPdm->value], true)
            || str_starts_with(mb_strtolower($position), 'officer cbm');
    }
}
