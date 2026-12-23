<?php

namespace App\Services\Operator;

use App\Models\OperatorStartStop;
use App\Models\User;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The month sheet of Start Stop Engine (operator_start_stops), shared by the
 * Operator page (one unit) and the Akses 2 Input Operasi page (every unit of
 * a UL): the same rows, the same validation and the same save.
 */
class StartStopSheet
{
    public const TIMES = ['start_time', 'cbg_on', 'cbg_off', 'stop_time'];

    /**
     * The saved runs of the units in the month, by tanggal and start.
     *
     * @param  list<int>  $unitIds
     * @return list<array<string, mixed>>
     */
    public function rows(array $unitIds, int $month, int $year): array
    {
        return OperatorStartStop::query()
            ->with('inputUser:id,name')
            ->whereIn('unit_id', $unitIds)
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->orderBy('tanggal')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->map(fn (OperatorStartStop $row): array => [
                'id' => $row->id,
                'tanggal' => $row->tanggal->format('Y-m-d'),
                'engine_id' => $row->engine_id,
                'start_time' => (string) ($row->start_time ?? ''),
                'cbg_on' => (string) ($row->cbg_on ?? ''),
                'cbg_off' => (string) ($row->cbg_off ?? ''),
                'stop_time' => (string) ($row->stop_time ?? ''),
                'penyebab_stop' => $row->penyebab_stop,
                'keterangan' => (string) ($row->keterangan ?? ''),
                'input_by' => $row->inputUser?->name,
            ])->all();
    }

    /**
     * The month's runs as the PDF prints them (view operasi.start-stop-mesin.pdf,
     * and with ?layout=1 its Excel), for both pages.
     *
     * @param  list<int>  $unitIds
     * @param  array<int, string>  $machineNames  machine id => printed name
     * @return array{period_label: string, rows: list<array<string, mixed>>, penyebab: array<string, string>, total_jam: float, gangguan: int}
     */
    public function printData(array $unitIds, array $machineNames, int $month, int $year): array
    {
        $rows = collect($this->rows($unitIds, $month, $year))->map(fn (array $row): array => [
            ...$row,
            'tanggal_label' => Indonesian::longDate(Carbon::parse($row['tanggal'])),
            'mesin' => $machineNames[$row['engine_id']] ?? '',
            'jam_operasi' => self::runHours($row['start_time'], $row['stop_time']),
        ]);

        return [
            'period_label' => Indonesian::monthName($month).' '.$year,
            'rows' => $rows->all(),
            'penyebab' => OperatorStartStop::PENYEBAB,
            'total_jam' => round($rows->sum(fn (array $row): float => $row['jam_operasi'] ?? 0), 2),
            'gangguan' => $rows->where('penyebab_stop', 'gangguan')->count(),
        ];
    }

    /**
     * Hours from start to stop ("HH:MM"), as the page counts them: a stop at
     * or before the start is the next day; either time missing → null.
     */
    public static function runHours(string $start, string $stop): ?float
    {
        if (preg_match('/^\d{2}:\d{2}/', $start) !== 1 || preg_match('/^\d{2}:\d{2}/', $stop) !== 1) {
            return null;
        }

        $minutes = ((int) substr($stop, 0, 2) * 60 + (int) substr($stop, 3, 2)) - ((int) substr($start, 0, 2) * 60 + (int) substr($start, 3, 2));
        if ($minutes <= 0) {
            $minutes += 24 * 60;
        }

        return round($minutes / 60, 2);
    }

    /**
     * The month's sheet saved at once: rows with an id are updated, rows
     * without one are new runs (a row with no mesin and no time is skipped),
     * `deleted_ids` are removed. A new run belongs to its machine's unit.
     *
     * @param  array<int, int>  $machineUnits  machine id => unit id, the machines that may be used
     * @param  list<int>  $unitIds  the units whose runs of the month this sheet holds
     * @param  array<mixed>  $rows
     * @param  array<mixed>  $deletedIds
     * @return array{created: int, updated: int, deleted: int}
     *
     * @throws ValidationException
     */
    public function sync(User $user, array $machineUnits, array $unitIds, int $month, int $year, array $rows, array $deletedIds): array
    {
        $first = Carbon::create($year, $month, 1)->toDateString();
        $last = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $times = self::TIMES;

        ksort($rows);
        $rows = array_filter($rows, fn ($row): bool => is_array($row) && (! empty($row['id']) || ! empty($row['engine_id'])
            || collect($times)->contains(fn (string $key): bool => trim((string) ($row[$key] ?? '')) !== '')));

        $validated = Validator::make(['rows' => $rows], [
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.tanggal' => ['required', 'date_format:Y-m-d', "after_or_equal:{$first}", "before_or_equal:{$last}"],
            'rows.*.engine_id' => ['required', 'integer', Rule::in(array_keys($machineUnits))],
            ...collect($times)->mapWithKeys(fn (string $key): array => ["rows.*.{$key}" => ['nullable', 'date_format:H:i']])->all(),
            'rows.*.penyebab_stop' => ['required', Rule::in(array_keys(OperatorStartStop::PENYEBAB))],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'rows.*.tanggal.after_or_equal' => 'Tanggal harus di bulan yang ditampilkan.',
            'rows.*.tanggal.before_or_equal' => 'Tanggal harus di bulan yang ditampilkan.',
            'rows.*.engine_id.required' => 'Pilih mesinnya.',
            'rows.*.*.date_format' => 'Format jam HH:MM.',
        ])->validate();

        $existing = OperatorStartStop::query()->whereIn('unit_id', $unitIds)
            ->whereYear('tanggal', $year)->whereMonth('tanggal', $month)->get()->keyBy('id');

        foreach (array_keys($rows) as $index) {
            $id = (int) ($rows[$index]['id'] ?? 0);
            if ($id !== 0 && ! $existing->has($id)) {
                throw ValidationException::withMessages(["rows.{$index}.id" => 'Data ini tidak ada di unit & bulan tersebut. Muat ulang halaman.']);
            }
        }

        $counts = ['created' => 0, 'updated' => 0, 'deleted' => 0];
        DB::transaction(function () use ($rows, $validated, $existing, $machineUnits, $user, $times, $deletedIds, &$counts): void {
            $kept = [];
            foreach (array_keys($rows) as $index) {
                $row = $validated['rows'][$index];
                $values = [
                    'tanggal' => $row['tanggal'],
                    'engine_id' => (int) $row['engine_id'],
                    ...collect($times)->mapWithKeys(fn (string $key): array => [$key => ($row[$key] ?? null) ?: null])->all(),
                    'penyebab_stop' => $row['penyebab_stop'],
                    'keterangan' => trim((string) ($row['keterangan'] ?? '')) ?: null,
                ];
                $id = (int) ($rows[$index]['id'] ?? 0);

                if ($id !== 0) {
                    $record = $existing->get($id);
                    $record->fill($values);
                    if ($record->isDirty()) {
                        $record->save();
                        $counts['updated']++;
                    }
                    $kept[] = $id;

                    continue;
                }

                OperatorStartStop::query()->create([...$values, 'unit_id' => $machineUnits[(int) $row['engine_id']], 'input_by' => $user->id]);
                $counts['created']++;
            }

            foreach (collect($deletedIds)->map(fn ($id): int => (int) $id)->unique() as $id) {
                if ($existing->has($id) && ! in_array($id, $kept, true)) {
                    $existing->get($id)->delete();
                    $counts['deleted']++;
                }
            }
        });

        return $counts;
    }
}
