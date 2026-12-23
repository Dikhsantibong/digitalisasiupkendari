<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\UpKendariJadwalRow;
use App\Models\UpKendariJadwalSheet;
use App\Support\UpKendariJadwal;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * CBM Quarterly 2026, read from the user's Excel sheet (2026-12-24).
     */
    private const CBM_2026 = [
        'PLTD-WUAWUA' => ['1-4', '6-3', '10-3'],
        'PLTD-POASIA' => ['2-1', '6-4', '10-4'],
        'PLTD-KOLAKA' => ['4-5', '9-2', '12-2'],
        'PLTG-KOLAKA' => ['4-5', '9-2', '12-2'],
        'PLTM-SABILAMBO' => ['4-5', '9-2', '12-2'],
        'PLTD-LANIPANIPA' => ['5-1', '9-3', '12-3'],
        'PLTM-MIKUASI' => ['5-1', '9-3', '12-3'],
        'PLTD-LANGARA' => ['3-1', '7-2', '11-1'],
        'PLTD-BAUBAU' => ['4-3', '7-5', '11-3'],
        'PLTD-PASARWAJO' => ['4-3', '7-5', '11-3'],
        'PLTM-WINNING' => ['4-3', '7-5', '11-3'],
        'PLTM-RONGI' => ['4-3', '7-5', '11-3'],
        'PLTD-EREKE' => ['4-4', '8-1', '11-4'],
        'PLTD-RAHA' => ['2-3', '6-2', '10-2'],
        'PLTD-WANGIWANGI' => ['2-2', '6-1', '10-1'],
    ];

    /**
     * Tim CBM PDM dan MATLEV 2027. The user's picture ends at row 8 (PLTD
     * Langara): the other pembangkit stay empty until they are filled in.
     */
    private const TIM_2027 = [
        'PLTD-WUAWUA' => ['3-2', '9-1'],
        'PLTD-POASIA' => ['3-2', '9-1'],
        'PLTD-KOLAKA' => ['3-4', '9-4'],
        'PLTG-KOLAKA' => ['3-4', '9-4'],
        'PLTM-SABILAMBO' => ['4-2', '10-3'],
        'PLTD-LANIPANIPA' => ['4-2', '10-3'],
        'PLTM-MIKUASI' => ['4-4', '10-5'],
        'PLTD-LANGARA' => ['5-1', '11-2'],
    ];

    /**
     * Pengujian Kualitas Air Pendingin 2027: lama perjalanan, and the week that
     * is tested every month. The user's picture ends at September: Oktober –
     * Desember stay empty until they are filled in.
     */
    private const AIR_2027 = [
        'PLTD-WUAWUA' => ['0', 2],
        'PLTD-POASIA' => ['1/4', 2],
        'PLTD-KOLAKA' => ['4', 2],
        'PLTG-KOLAKA' => ['4', 2],
        'PLTM-SABILAMBO' => ['4', 2],
        'PLTD-LANIPANIPA' => ['8', 2],
        'PLTM-MIKUASI' => ['8', 2],
        'PLTD-LANGARA' => ['3', 3],
        'PLTD-BAUBAU' => ['6', 3],
        'PLTD-PASARWAJO' => ['8', 3],
        'PLTM-WINNING' => ['8', 3],
        'PLTM-RONGI' => ['8', 3],
        'PLTD-EREKE' => [null, 3],
        'PLTD-RAHA' => ['4', 3],
        'PLTD-WANGIWANGI' => ['8', 3],
    ];

    /**
     * The Jadwal menu of UP Kendari (user, 2026-12-24): its permissions for the
     * Pegawai UP Kendari role (other roles are not re-synced) and the plans the
     * user gave. Plans go only into a database that holds the units, and a
     * plan already filled in is left alone.
     */
    public function up(): void
    {
        $ids = collect([PermissionName::UpKendariJadwalView, PermissionName::UpKendariJadwalWrite])
            ->map(fn (PermissionName $permission): int => Permission::query()->firstOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            )->getKey())
            ->all();

        Role::query()->where('name', RoleName::PegawaiUp->value)->first()?->permissions()->syncWithoutDetaching($ids);

        $this->plan('cbm-quarterly', 2026, self::CBM_2026, [
            'five_week_months' => [4, 7, 10, 12],
            'red_weeks' => ['3-3', '3-4', '5-2', '5-4', '8-3', '12-4'],
            'activities' => [
                ['week' => '2-4', 'label' => 'KALIBRASI ALAT (UMRO ULAB)'],
                ['week' => '3-2', 'label' => 'WORKSHOP ENJINIRING SEMESTER 1'],
                ['week' => '4-2', 'label' => 'TRAINING OIL ANALYSIS'],
                ['week' => '5-3', 'label' => 'TRAINING VIBRATION ANALYSIS'],
                ['week' => '7-4', 'label' => 'TRAINING BASIC PARTIAL DISCHARGE'],
                ['week' => '9-1', 'label' => 'WORKSHOP ENJINIRING SEMESTER 2'],
                ['week' => '10-5', 'label' => 'KALIBRASI ALAT (UMRO ULAB) & DAUN BIRU'],
            ],
        ]);
        $this->plan('tim-cbm-pdm', 2027, self::TIM_2027, ['five_week_months' => [4, 10, 12]]);
        $this->plan(
            'air-pendingin',
            2027,
            array_map(fn (array $row): array => array_map(fn (int $month): string => "{$month}-{$row[1]}", range(1, 9)), self::AIR_2027),
            ['five_week_months' => [4, 7, 10, 12]],
            array_map(fn (array $row): ?string => $row[0], self::AIR_2027),
        );
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', [
            PermissionName::UpKendariJadwalView->value,
            PermissionName::UpKendariJadwalWrite->value,
        ])->delete();
    }

    /**
     * @param  array<string, list<string>>  $rencana  unit code => weeks
     * @param  array<string, mixed>  $settings
     * @param  array<string, string|null>  $travel  unit code => lama perjalanan
     */
    private function plan(string $jadwal, int $year, array $rencana, array $settings, array $travel = []): void
    {
        $owner = Unit::query()->where('code', 'UP-KENDARI')->first();
        if ($owner === null || UpKendariJadwalSheet::query()->where(['jadwal' => $jadwal, 'year' => $year])->exists()) {
            return;
        }

        UpKendariJadwalSheet::query()->create([
            'jadwal' => $jadwal,
            'year' => $year,
            'settings' => [...UpKendariJadwal::defaultSettings($jadwal, $year), ...$settings],
        ]);

        foreach (Unit::query()->whereIn('code', array_keys($rencana))->pluck('id', 'code') as $code => $siteId) {
            UpKendariJadwalRow::query()->create([
                'jadwal' => $jadwal,
                'year' => $year,
                'unit_id' => $owner->id,
                'site_unit_id' => $siteId,
                'lama_perjalanan' => $travel[$code] ?? null,
                'rencana' => $rencana[$code],
                'realisasi' => [],
            ]);
        }
    }
};
