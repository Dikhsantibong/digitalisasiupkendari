<?php

namespace App\Console\Commands;

use App\Models\Unit;
use App\Services\K3\PengusahaanProjectSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:sync-pengusahaan-k3 {--unit= : Unit id saja} {--year= : Tahun saja} {--month= : Bulan saja} {--dry-run : Tampilkan bulan yang akan disinkronkan tanpa menulis}')]
#[Description('Selaraskan lembar Pengusahaan K3 yang bisa ditarik dengan data Input Project K3 (Laporan Project K3)')]
class SyncPengusahaanK3 extends Command
{
    /**
     * Input Project K3 tables, with their unit / year / month columns, that hold
     * a month's data for the pullable Pengusahaan sheets.
     *
     * @var list<string>
     */
    private const SOURCE_TABLES = [
        'fire_extinguisher_checks', 'k3_hydrant_inspections', 'k3_fire_alarm_inspections', 'k3_rambu_inspections',
        'k3_cctv_lists', 'k3_emergency_facility_checks', 'emergency_facility_checks', 'accident_reports',
        'k3_metode_pengujian_peralatans', 'inspections',
    ];

    public function handle(PengusahaanProjectSync $sync): int
    {
        $months = $this->monthsWithProjectData();

        if ($months === []) {
            $this->info('Tidak ada data Input Project K3 untuk disinkronkan.');

            return self::SUCCESS;
        }

        $units = Unit::query()->whereIn('id', array_unique(array_column($months, 0)))->get()->keyBy('id');
        $written = 0;

        foreach ($months as [$unitId, $year, $month]) {
            $unit = $units->get($unitId);

            if ($unit === null) {
                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("{$unit->name} {$month}/{$year}");

                continue;
            }

            foreach (array_unique(array_merge(...array_values(PengusahaanProjectSync::PAGES_BY_INPUT))) as $page) {
                $written += $sync->sync($page, $unit, $year, $month);
            }
        }

        $this->info($this->option('dry-run')
            ? count($months).' bulan akan disinkronkan.'
            : count($months)." bulan diperiksa, {$written} lembar Pengusahaan K3 diselaraskan dengan Input Project K3.");

        return self::SUCCESS;
    }

    /**
     * Distinct unit / year / month with Input Project K3 data (patrols by patrol date).
     *
     * @return list<array{0: int, 1: int, 2: int}>
     */
    private function monthsWithProjectData(): array
    {
        $queries = array_map(
            fn (string $table) => DB::table($table)->select('unit_id', 'year', 'month'),
            self::SOURCE_TABLES,
        );
        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->union($query);
        }

        // Patrols are dated, not filed per month.
        $patrolMonths = DB::table('security_patrols')->select('unit_id', 'patrol_date')->distinct()->get()
            ->map(fn (object $row): array => [(int) $row->unit_id, (int) substr((string) $row->patrol_date, 0, 4), (int) substr((string) $row->patrol_date, 5, 2)]);

        return DB::query()->fromSub($union, 'm')
            ->when($this->option('unit'), fn ($q, $unit) => $q->where('unit_id', (int) $unit))
            ->when($this->option('year'), fn ($q, $year) => $q->where('year', (int) $year))
            ->when($this->option('month'), fn ($q, $month) => $q->where('month', (int) $month))
            ->orderBy('unit_id')->orderBy('year')->orderBy('month')
            ->get()
            ->map(fn (object $row): array => [(int) $row->unit_id, (int) $row->year, (int) $row->month])
            ->concat($patrolMonths->filter(fn (array $m): bool => (! $this->option('unit') || $m[0] === (int) $this->option('unit'))
                && (! $this->option('year') || $m[1] === (int) $this->option('year'))
                && (! $this->option('month') || $m[2] === (int) $this->option('month'))))
            ->unique(fn (array $m): string => implode('-', $m))
            ->sort()
            ->values()
            ->all();
    }
}
