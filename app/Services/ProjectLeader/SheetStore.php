<?php

namespace App\Services\ProjectLeader;

use App\Models\ProjectLeaderSheet;
use App\Models\Unit;
use App\Support\ProjectLeaderSheets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The lembar of a month ({@see ProjectLeaderSheets}): the saved rows, or what
 * the month starts with — the rows of the last month that was filled, else the
 * default rows — so the page, its PDF and the report always show the same.
 */
class SheetStore
{
    public function __construct(private readonly WorkforceRoster $roster) {}

    /**
     * @return array{rows: list<array<string, mixed>>, saved: bool, taken_from: array{month: int, year: int}|null}
     */
    public function read(Unit $unit, string $sheet, int $month, int $year): array
    {
        $saved = $this->query($unit, $sheet)->where('month', $month)->where('year', $year)->first();

        if ($saved !== null) {
            return ['rows' => $this->counted($unit, $sheet, $saved->rows), 'saved' => true, 'taken_from' => null];
        }

        $carry = ProjectLeaderSheets::SHEETS[$sheet]['carry'];
        $earlier = $carry === null ? null : $this->query($unit, $sheet)
            ->where(fn ($q) => $q->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<', $month)))
            ->orderByDesc('year')->orderByDesc('month')
            ->first();

        $rows = $earlier === null
            ? ProjectLeaderSheets::defaults($sheet)
            : array_map(fn (array $row): array => [
                ...$row,
                ...array_map(fn (mixed $value): mixed => is_array($value) ? [] : null, array_intersect_key($row, array_flip($carry))),
            ], $earlier->rows);

        return [
            'rows' => $this->counted($unit, $sheet, $rows),
            'saved' => false,
            'taken_from' => $earlier === null ? null : ['month' => $earlier->month, 'year' => $earlier->year],
        ];
    }

    /**
     * Whether each lembar of the month is saved.
     *
     * @return array<string, bool>
     */
    public function saved(Unit $unit, int $month, int $year): array
    {
        $saved = ProjectLeaderSheet::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year)->pluck('sheet')->all();

        return collect(ProjectLeaderSheets::keys())->mapWithKeys(fn (string $key): array => [$key => in_array($key, $saved, true)])->all();
    }

    /**
     * @return Builder<ProjectLeaderSheet>
     */
    private function query(Unit $unit, string $sheet): Builder
    {
        return ProjectLeaderSheet::query()->where('unit_id', $unit->id)->where('sheet', $sheet);
    }

    /**
     * Hak normatif: an empty Jumlah TK of BPJS or DPLK is counted from Master Pegawai.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function counted(Unit $unit, string $sheet, array $rows): array
    {
        if ($sheet !== ProjectLeaderSheets::HAK_NORMATIF) {
            return $rows;
        }

        $employees = null;

        return array_map(function (array $row) use ($unit, &$employees): array {
            if (filled($row['jumlah'] ?? null)) {
                return $row;
            }
            foreach (ProjectLeaderSheets::REGISTERED as $needle => $column) {
                if (Str::contains((string) ($row['uraian'] ?? ''), $needle, ignoreCase: true)) {
                    $employees ??= $this->roster->employees($unit);

                    $count = $employees->filter(fn ($e): bool => filled($e->{$column}))->count();

                    // None recorded yet is not the same as nobody registered.
                    return [...$row, 'jumlah' => $count > 0 ? (string) $count : null];
                }
            }

            return $row;
        }, $rows);
    }
}
