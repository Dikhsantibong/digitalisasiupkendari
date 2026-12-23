<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Log Kegiatan input of Pemeliharaan (Akses 1) is merged into the Laporan
 * Kegiatan Pemeliharaan (Pengusahaan), so its records move there (user,
 * 2026-12-23): one entry of the Mesin report per activity, in the month it was
 * reported in, appended after the month's existing entries.
 *
 * An entry is filed as the page saves it: unit_id = the head unit of the
 * pembangkit's TL group, source_unit_id = the pembangkit itself. An activity
 * already on the page with the same content is not added twice. The old
 * maintenance_activities tables stay as an archive that no page reads.
 */
return new class extends Migration
{
    /** Limits of the Laporan Kegiatan page, so a moved entry can be saved again there. */
    private const MAX_LINE = 500;

    private const MAX_LINES = 50;

    public function up(): void
    {
        // The Log Kegiatan's hasil may be longer than the 100 characters this column held.
        Schema::table('har_laporan_kegiatans', function (Blueprint $table): void {
            $table->string('hasil_pekerjaan', 255)->nullable()->change();
        });

        $units = DB::table('units')->get(['id', 'service_unit_id', 'tl_structure', 'is_active'])->keyBy('id');

        DB::transaction(function () use ($units): void {
            $already = DB::table('har_laporan_kegiatans')->where('category', 'mesin')->get()
                ->mapWithKeys(fn (object $entry): array => [$this->fingerprint((array) $entry) => true]);
            $sortOrders = [];

            DB::table('maintenance_activities')
                ->leftJoin('report_periods', 'report_periods.id', '=', 'maintenance_activities.report_period_id')
                ->leftJoin('machines', 'machines.id', '=', 'maintenance_activities.engine_id')
                ->leftJoin('maintenance_types', 'maintenance_types.id', '=', 'maintenance_activities.maintenance_type_id')
                ->leftJoin('work_orders', 'work_orders.id', '=', 'maintenance_activities.wo_id')
                ->orderBy('maintenance_activities.activity_date')->orderBy('maintenance_activities.id')
                ->select([
                    'maintenance_activities.*', 'report_periods.month as period_month', 'report_periods.year as period_year',
                    'machines.name as machine_name', 'maintenance_types.code as type_code', 'work_orders.wonum',
                ])
                ->get()
                ->each(function (object $activity) use ($units, $already, &$sortOrders): void {
                    $entry = $this->entry($activity, $this->headUnitId($units, (int) $activity->unit_id));
                    if ($already->has($this->fingerprint($entry))) {
                        return;
                    }

                    $report = [$entry['unit_id'], $entry['year'], $entry['month']];
                    $key = implode('-', $report);
                    $sortOrders[$key] ??= DB::table('har_laporan_kegiatans')
                        ->where('unit_id', $report[0])->where('category', 'mesin')->where('year', $report[1])->where('month', $report[2])
                        ->max('sort_order') ?? -1;

                    DB::table('har_laporan_kegiatans')->insert([...$entry, 'sort_order' => ++$sortOrders[$key]]);
                });
        });
    }

    /** The Log Kegiatan records are still in maintenance_activities; moved entries may have been edited since, so they stay. */
    public function down(): void {}

    /**
     * @return array<string, mixed>
     */
    private function entry(object $activity, int $headUnitId): array
    {
        $materials = DB::table('maintenance_activity_materials')->where('activity_id', $activity->id)->orderBy('id')->get();
        $lines = DB::table('maintenance_activity_tasks')->where('activity_id', $activity->id)->orderBy('sort_order')->orderBy('id')
            ->pluck('task_description')
            ->when(filled($activity->keterangan), fn ($tasks) => $tasks->push('Keterangan: '.trim((string) $activity->keterangan)))
            ->map(fn (string $line): string => trim($line))->filter()
            ->flatMap(fn (string $line): array => mb_str_split($line, self::MAX_LINE))
            ->values()->all();

        $type = trim((string) $activity->type_code);
        $date = substr((string) $activity->activity_date, 0, 10);

        return [
            'unit_id' => $headUnitId,
            'source_unit_id' => (int) $activity->unit_id,
            'category' => 'mesin',
            'year' => (int) ($activity->period_year ?? substr($date, 0, 4)),
            'month' => (int) ($activity->period_month ?? substr($date, 5, 2)),
            'activity_date' => $date,
            'groups' => json_encode(array_map(fn (array $uraian): array => [
                'mesin' => trim((string) $activity->machine_name) ?: 'UMUM',
                'judul' => '',
                'jenis_har' => strtoupper($type) === 'PM' ? 'PREVENTIV' : $type,
                'uraian' => $uraian,
            ], array_chunk($lines, self::MAX_LINES) ?: [[]]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'hasil_pekerjaan' => $this->text($activity->work_result),
            'material_nama' => $this->text($materials->pluck('material_name')->implode("\n")),
            'material_no_part' => $materials->whereNotNull('part_number')->isEmpty() ? null : $materials->pluck('part_number')->implode("\n"),
            'jumlah' => $materials->whereNotNull('quantity')->isEmpty() ? null : $materials->map(fn (object $material): string => $this->amount($material))->implode("\n"),
            'no_lh05' => $this->text($activity->no_lh05),
            'no_sr_ba' => $this->text($activity->no_sr),
            'no_tug9' => $this->text($activity->no_tug9),
            'no_wo_spki' => $this->text($activity->wonum),
            'input_by' => $activity->input_by,
            'created_at' => $activity->created_at,
            'updated_at' => $activity->updated_at,
        ];
    }

    /** "2.00" pcs → "2 pcs", "0.20" kg → "0,2 kg". */
    private function amount(object $material): string
    {
        if ($material->quantity === null) {
            return '';
        }

        $number = number_format((float) $material->quantity, 2, ',', '');

        return trim(rtrim(rtrim($number, '0'), ',').' '.$material->unit_of_measure);
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * The unit the Laporan Kegiatan page files a pembangkit under: itself when
     * its own TL Ophar leads it (or it has no active UL), else the first active
     * unit of the UL that is not led by a TL Ophar.
     *
     * @param  Collection<int, object>  $units
     */
    private function headUnitId($units, int $unitId): int
    {
        $unit = $units->get($unitId);
        if ($unit === null || $unit->service_unit_id === null || $unit->tl_structure === 'ophar' || ! $unit->is_active) {
            return $unitId;
        }

        return (int) ($units
            ->filter(fn (object $other): bool => $other->service_unit_id === $unit->service_unit_id && $other->is_active && $other->tl_structure !== 'ophar')
            ->sortBy('id')->first()->id ?? $unitId);
    }

    /**
     * What makes two entries the same: pembangkit, month, tanggal and content.
     *
     * @param  array<string, mixed>  $entry
     */
    private function fingerprint(array $entry): string
    {
        // MySQL returns the keys of a JSON object in its own order.
        $groups = array_map(fn (array $group): array => [
            mb_strtoupper(trim((string) ($group['mesin'] ?? ''))), trim((string) ($group['judul'] ?? '')),
            trim((string) ($group['jenis_har'] ?? '')), $group['uraian'] ?? [],
        ], json_decode((string) $entry['groups'], true) ?: []);

        return json_encode([
            (int) ($entry['source_unit_id'] ?? $entry['unit_id']), (int) $entry['year'], (int) $entry['month'], substr((string) $entry['activity_date'], 0, 10), $groups,
            ...array_map(fn (string $field): string => (string) $entry[$field], [
                'hasil_pekerjaan', 'material_nama', 'material_no_part', 'jumlah', 'no_lh05', 'no_sr_ba', 'no_tug9', 'no_wo_spki',
            ]),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
};
