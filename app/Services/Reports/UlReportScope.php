<?php

namespace App\Services\Reports;

use App\Enums\PermissionName;
use App\Enums\UnitTlStructure;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Laporan per bidang (Laporan Operasi, Laporan Pemeliharaan, Laporan K3 —
 * the "pengusahaan" documents) are filed per UL, not per unit (user,
 * 2026-12-04). One report combines every active unit of the UL into one
 * table, with no per-unit grouping, under the UL's name.
 *
 * The document is stored, approved and signed on the UL's induk unit (its
 * first active unit, as in {@see UlReportWorkflow::indukUnit()}). While it is
 * built inside {@see self::run()}, every Eloquent query on input data that
 * filters `unit_id = induk` reads every unit of the UL instead
 * (`unit_id in (induk, …)`), and the induk unit is named after the UL. The
 * menus' own pages, and every request outside run(), are untouched.
 */
class UlReportScope
{
    /**
     * Models never widened: signers, accounts, saved documents and workflows
     * stay on the induk unit.
     */
    private const UNSCOPED = [
        'ActivityLog', 'AttendanceRequest', 'DocumentTemplate', 'Employee', 'EmployeePresence',
        'HarDocumentRecord', 'K3DocumentRecord', 'LogistikDocumentRecord', 'OperasiReportDocument',
        'PdmDocumentRecord', 'ReportPeriod', 'ReportSignerDelegation', 'ReportWorkflow',
        'RoleAssignment', 'SlaDocument',
    ];

    /**
     * Master lists listed unit by unit (induk first, then the next units) so a
     * table continues with the next unit's machines instead of mixing them by name.
     */
    private const UNIT_ORDERED = ['AuxiliarySource', 'Feeder', 'FuelTank', 'KwhMeter', 'Machine'];

    private static ?int $indukId = null;

    /** @var list<int> */
    private static array $otherIds = [];

    private static ?string $label = null;

    /** Sheets keyed by mesin, so another unit's cells in them can be told apart. Persediaan is per jenis BBM: never here. */
    private const MACHINE_SHEETS = ['OperasiJamMesin', 'OperasiMesinHarian', 'OperasiPemakaianBbm', 'OperasiPemakaianPelumas', 'OperasiRekap'];

    /** @var array<int, list<int>> unit id => the units whose sheets may hold its mesin, inside {@see self::withUlSheets()} */
    private static array $sheetUnitIds = [];

    /** Dispatcher the Unit rename listener was added to (a new app gets a new one). */
    private static ?int $listenerDispatcher = null;

    /** Request attribute: the request works per lingkup TL ({@see self::separateTeamLeaders()}). */
    private const PER_TL = 'ul_report_scope_per_tl';

    /** Who fills the Operasi / Pemeliharaan sheets works per lingkup TL, never on the combined UL. */
    private const FILLS_SHEETS = [
        PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiPengusahaanInput, PermissionName::OperasiPengusahaanInputAll,
        PermissionName::HarPengusahaanWrite,
    ];

    /** @var list<class-string<Model>>|null Models with a `unit_id` column. */
    private static ?array $scopedModels = null;

    /**
     * The ULs the user may open, each with its induk unit and active units.
     *
     * @return Collection<int, ServiceUnit>
     */
    public static function visibleUls(User $user): Collection
    {
        return ServiceUnit::query()
            ->whereHas('units', fn (Builder $q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (ServiceUnit $ul): bool => self::units($ul)->contains(fn (Unit $unit): bool => $user->canAccessUnit($unit)))
            ->values();
    }

    /**
     * Active units of the UL, induk first.
     *
     * @return Collection<int, Unit>
     */
    public static function units(ServiceUnit $ul): Collection
    {
        return $ul->units()->where('is_active', true)->orderBy('id')->get();
    }

    /** The UL's induk unit: its first active unit. */
    public static function indukUnit(ServiceUnit $ul): ?Unit
    {
        return self::units($ul)->first();
    }

    /**
     * Resolve any unit to its UL's induk unit (falling back to the unit itself
     * when it has no service_unit_id or no active UL siblings).
     */
    public static function induk(Unit $unit): Unit
    {
        if ($unit->service_unit_id === null) {
            return $unit;
        }

        $ul = $unit->serviceUnit()->first();

        return $ul !== null ? (self::indukUnit($ul) ?? $unit) : $unit;
    }

    /**
     * The UL's active units split by who leads them (user, 2026-12-20): a unit
     * with its own TL Ophar (PLTD Langara) stands alone; the other units — the
     * UL's own unit and its containerized units, led by the same TL — go
     * together. Induk's group first.
     *
     * @return Collection<int, Collection<int, Unit>>
     */
    public static function teamLeaderGroups(ServiceUnit $ul): Collection
    {
        return self::groupByTeamLeader(self::units($ul));
    }

    /**
     * @param  Collection<int, Unit>  $units  active units of one UL, induk first
     * @return Collection<int, Collection<int, Unit>>
     */
    private static function groupByTeamLeader(Collection $units): Collection
    {
        return $units
            ->groupBy(fn (Unit $unit): string => $unit->getAttribute('tl_structure') === UnitTlStructure::Ophar ? "ophar-{$unit->id}" : 'induk')
            ->values();
    }

    /**
     * The unit that holds the sheets kept once for several units: the head of
     * the lingkup TL (Operasi, Pemeliharaan) and the UL's induk unit (K3). One
     * query for all units; a unit outside any UL is left out.
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{tl: int, ul: int}>
     */
    public static function sheetHeads(array $unitIds): array
    {
        return Unit::query()
            ->whereIn('service_unit_id', Unit::query()->whereIn('id', $unitIds)->whereNotNull('service_unit_id')->select('service_unit_id'))
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'service_unit_id', 'tl_structure'])
            ->toBase()
            ->groupBy('service_unit_id')
            ->flatMap(fn (Collection $units): Collection => self::groupByTeamLeader($units)
                ->flatMap(fn (Collection $group): Collection => $group->map(fn (Unit $unit): array => ['id' => $unit->id, 'tl' => $group->first()->id, 'ul' => $units->first()->id])))
            ->whereIn('id', $unitIds)
            ->mapWithKeys(fn (array $row): array => [$row['id'] => ['tl' => $row['tl'], 'ul' => $row['ul']]])
            ->all();
    }

    /**
     * Whether the user's Akses 2 input pages (Operasi, Pemeliharaan) work per
     * lingkup TL. Only an account that merely reads and reaches the whole UL
     * (Manager UL, UP) sees the UL combined: a combined save would write every
     * unit's sheet onto the induk unit and drop the other TL's own sheet.
     */
    public static function worksPerTeamLeader(User $user, ServiceUnit $ul): bool
    {
        foreach ([...self::FILLS_SHEETS, ...PermissionName::operasiLapangan(), ...PermissionName::harLapangan()] as $permission) {
            if ($user->hasPermissionTo($permission)) {
                return true;
            }
        }

        return self::units($ul)->contains(fn (Unit $unit): bool => ! $user->canAccessUnit($unit));
    }

    /**
     * Make {@see self::run()} and {@see self::unitIdsFor()} stay inside the
     * unit's lingkup TL for the rest of this request. Off by default, so the
     * Laporan per bidang keep combining the whole UL.
     */
    public static function separateTeamLeaders(bool $separate): void
    {
        request()->attributes->set(self::PER_TL, $separate);
    }

    /**
     * The units led together with the unit.
     *
     * @return list<int>
     */
    public static function teamLeaderUnitIds(Unit $unit): array
    {
        $ul = $unit->serviceUnit()->first();
        $group = $ul === null ? null : self::teamLeaderGroups($ul)->first(fn (Collection $units): bool => $units->contains('id', $unit->id));

        return $group?->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all() ?? [$unit->id];
    }

    /**
     * Active unit IDs belonging to the same UL as the given unit ID (or [$unitId]
     * when the unit is outside any UL).
     *
     * @return list<int>
     */
    public static function unitIdsFor(int $unitId): array
    {
        $unit = Unit::query()->find($unitId);
        if ($unit === null || $unit->service_unit_id === null) {
            return [$unitId];
        }

        if (request()->attributes->get(self::PER_TL) === true) {
            return self::teamLeaderUnitIds($unit);
        }

        $ids = Unit::query()
            ->where('service_unit_id', $unit->service_unit_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return $ids !== [] ? $ids : [$unit->id];
    }

    /**
     * {@see self::unitIdsFor()} as the user's input pages see it.
     *
     * @return list<int>
     */
    public static function unitIdsForUser(User $user, int $unitId): array
    {
        $unit = Unit::query()->find($unitId);
        $ul = $unit?->serviceUnit()->first();

        return $ul !== null && self::worksPerTeamLeader($user, $ul) ? self::teamLeaderUnitIds($unit) : self::unitIdsFor($unitId);
    }

    /** "UL PLTD Poasia" → "PLTD Poasia": the name the report prints. */
    public static function label(ServiceUnit $ul): string
    {
        return trim((string) preg_replace('/^UL\s+/i', '', $ul->name));
    }

    public static function active(): bool
    {
        return self::$indukId !== null;
    }

    /**
     * Run $build with the induk unit standing for the whole UL.
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function run(Unit $induk, Closure $build): mixed
    {
        $ul = $induk->serviceUnit()->first();
        $ulIds = $ul === null ? collect() : self::units($ul)->pluck('id');
        $ids = $ul !== null && request()->attributes->get(self::PER_TL) === true ? collect(self::teamLeaderUnitIds($induk)) : $ulIds;
        $others = $ids->reject(fn (int $id): bool => $id === $induk->id)->values();

        if ($ul === null || self::active()) {
            return $build();
        }

        self::register();
        $originalName = $induk->getAttribute('name');
        self::$indukId = $induk->id;
        self::$otherIds = $others->all();
        // A lingkup TL that is only part of the UL keeps its own unit's name.
        self::$label = $ids->count() === $ulIds->count() ? self::label($ul) : (string) $originalName;
        $induk->setRawAttributes(['name' => self::$label] + $induk->getAttributes(), true);

        try {
            return $build();
        } finally {
            self::$indukId = null;
            self::$otherIds = [];
            self::$label = null;
            $induk->setRawAttributes(['name' => $originalName] + $induk->getAttributes(), true);
        }
    }

    /**
     * {@see self::run()} for the units led together with the unit only (its lingkup TL).
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function runForTeamLeader(Unit $head, Closure $build): mixed
    {
        $separate = request()->attributes->get(self::PER_TL) === true;
        self::separateTeamLeaders(true);

        try {
            return self::run($head, $build);
        } finally {
            self::separateTeamLeaders($separate);
        }
    }

    /**
     * Run $build reading the units of the UL one by one (Laporan UL). The TL
     * fills an Operasi sheet once for all mesin of the UL, on the induk unit,
     * so inside $build {@see self::first()} finds a unit's mesin in the
     * induk's sheet too ({@see self::MACHINE_SHEETS}).
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function withUlSheets(Unit $unit, Closure $build): mixed
    {
        return self::withSheetsOf(collect([$unit]), $build);
    }

    /**
     * {@see self::withUlSheets()} for the units of several ULs (the dashboard).
     *
     * @template T
     *
     * @param  Collection<int, Unit>  $units
     * @param  Closure(): T  $build
     * @return T
     */
    public static function withSheetsOf(Collection $units, Closure $build): mixed
    {
        $before = self::$sheetUnitIds;
        self::$sheetUnitIds = ServiceUnit::query()
            ->whereIn('id', $units->pluck('service_unit_id')->filter()->unique())
            ->get()
            ->toBase()
            ->flatMap(function (ServiceUnit $ul): Collection {
                $groups = self::teamLeaderGroups($ul);

                return $groups->flatMap(fn (Collection $units): Collection => $units->map(fn (Unit $member): array => [$units->first()->id, $groups->first()->first()->id, $member->id]));
            })
            ->mapWithKeys(fn (array $ids): array => [$ids[2] => array_values(array_unique($ids))])
            ->all();

        try {
            return $build();
        } finally {
            self::$sheetUnitIds = $before;
        }
    }

    /**
     * The units whose sheets hold the unit the query asks for, which it then
     * reads together; none outside {@see self::withUlSheets()}.
     *
     * @param  Builder<Model>  $query
     * @return list<int>
     */
    private static function sheetUnits(Builder $query): array
    {
        if (self::$sheetUnitIds === [] || ! in_array(class_basename($query->getModel()), self::MACHINE_SHEETS, true)) {
            return [];
        }

        foreach ($query->getQuery()->wheres as $index => $where) {
            if (($where['type'] ?? null) !== 'Basic' || ($where['operator'] ?? null) !== '=' || ($where['column'] ?? null) !== 'unit_id') {
                continue;
            }

            $unitIds = self::$sheetUnitIds[(int) $where['value']] ?? [];
            if (count($unitIds) > 1) {
                $query->getQuery()->wheres[$index] = self::whereUnitIn($where, array_values(array_diff($unitIds, [(int) $where['value']])));
            }

            return $unitIds;
        }

        return [];
    }

    /** Numbers never added up across units (keys, periods, days, rates per unit). */
    private const NOT_SUMMED = [
        'id', 'unit_id', 'month', 'year', 'tanggal', 'input_by', 'created_by', 'approved_by', 'report_period_id',
        'halaman', 'revisi', 'hari_kerja', 'jam_jalan_perhari', 'jam_kerja_standart',
        // Laporan Hari Kerja dan Jam Kerja Karyawan: the days and hours of one person.
        'hari_tetap', 'hari_tetap_shift', 'hari_tidak_tetap', 'hari_tidak_tetap_shift',
        'jam_tetap', 'jam_tetap_shift', 'jam_tidak_tetap', 'jam_tidak_tetap_shift',
    ];

    /**
     * `$query->first()` of a record kept once per unit and month (a sheet,
     * a form with its items). Inside {@see self::run()} the records of every
     * unit of the UL are combined into one, induk first: loaded relations
     * (items, rows) are joined, keyed arrays (readings per machine / jenis)
     * merged, lists appended, amounts added and texts kept from the first
     * unit that has them. Outside run() this is exactly `first()`, but for
     * {@see self::withUlSheets()}.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    public static function first(Builder $query): ?Model
    {
        $unitIds = self::active() ? [self::$indukId, ...self::$otherIds] : self::sheetUnits($query);
        if (count($unitIds) < 2) {
            return $query->first();
        }

        $order = array_flip($unitIds);
        $records = $query->get()->sortBy(fn (Model $record): int => $order[(int) $record->getAttribute('unit_id')] ?? 999)->values();

        if ($records->count() <= 1) {
            return $records->first();
        }

        /** @var TModel $merged */
        $merged = $records->first()->replicate();
        $merged->setAttribute($merged->getKeyName(), $records->first()->getKey());
        $merged->exists = true;
        $casts = $merged->getCasts();

        foreach (array_keys($records->first()->getAttributes()) as $key) {
            if (in_array($key, self::NOT_SUMMED, true) || str_ends_with($key, '_id') || str_ends_with($key, '_at')) {
                continue;
            }

            $values = $records->map(fn (Model $record): mixed => $record->getAttribute($key));
            $cast = is_string($casts[$key] ?? null) ? $casts[$key] : '';

            if ($values->every(fn (mixed $value): bool => is_array($value) || $value === null)) {
                $arrays = $values->filter(fn (mixed $value): bool => is_array($value))->values();
                if ($arrays->isEmpty()) {
                    continue;
                }
                $combined = $arrays->every(fn (array $value): bool => array_is_list($value))
                    ? $arrays->flatten(1)->all()
                    : $arrays->reduce(fn (?array $carry, array $value): array => $carry === null ? $value : self::mergeKeyed($carry, $value));
                $merged->setAttribute($key, $combined);
            } elseif (in_array($cast, ['int', 'integer', 'float', 'double', 'real'], true) || str_starts_with($cast, 'decimal')) {
                $merged->setAttribute($key, $values->sum(fn (mixed $value): float => (float) $value));
            } elseif (is_string($values->first()) || $values->first() === null) {
                $merged->setAttribute($key, $values->first(fn (mixed $value): bool => is_string($value) && trim($value) !== '') ?? $values->first());
            }
        }

        foreach ($records->first()->getRelations() as $relation => $value) {
            $merged->setRelation($relation, $value instanceof Collection
                ? new ($value::class)($records->flatMap(fn (Model $record): mixed => $record->relationLoaded($relation) ? $record->getRelation($relation) : [])->all())
                : $value);
        }

        $merged->syncOriginal();

        return $merged;
    }

    /**
     * Keyed arrays of the next unit added after the induk's, keeping the
     * induk's order and its values when both units use a key.
     *
     * @param  array<array-key, mixed>  $first
     * @param  array<array-key, mixed>  $next
     * @return array<array-key, mixed>
     */
    private static function mergeKeyed(array $first, array $next): array
    {
        foreach ($next as $key => $value) {
            if (! array_key_exists($key, $first)) {
                $first[$key] = $value;
            } elseif (is_array($first[$key]) && is_array($value) && ! array_is_list($value)) {
                $first[$key] = self::mergeKeyed($first[$key], $value);
            }
        }

        return $first;
    }

    /**
     * Widen `unit_id = induk` to `unit_id in (induk, …)`. The induk keeps its
     * binding; the other ids are integers inlined as expressions, so the
     * query's bindings stay in order.
     */
    public static function widen(Builder $builder): void
    {
        if (self::$indukId === null || self::$otherIds === []) {
            return;
        }

        $query = $builder->getQuery();
        foreach ($query->wheres as $index => $where) {
            if (($where['type'] ?? null) !== 'Basic' || ($where['operator'] ?? null) !== '='
                || ! is_string($where['column'] ?? null) || Str::afterLast($where['column'], '.') !== 'unit_id'
                || $where['value'] instanceof Expression || (int) $where['value'] !== self::$indukId) {
                continue;
            }

            $query->wheres[$index] = self::whereUnitIn($where, self::$otherIds);

            if (in_array(class_basename($builder->getModel()), self::UNIT_ORDERED, true) && $query->aggregate === null) {
                $cases = collect([self::$indukId, ...self::$otherIds])
                    ->map(fn (int $id, int $position): string => "WHEN {$id} THEN {$position}")->implode(' ');
                $column = $query->getGrammar()->wrap($where['column']);
                $query->orders ??= [];
                array_unshift($query->orders, ['type' => 'Raw', 'sql' => "CASE {$column} {$cases} ELSE 999 END"]);
            }
        }
    }

    /**
     * `unit_id = X` as `unit_id in (X, …)`: X keeps its binding, the other ids are inlined.
     *
     * @param  array<string, mixed>  $where
     * @param  list<int>  $otherIds
     * @return array<string, mixed>
     */
    private static function whereUnitIn(array $where, array $otherIds): array
    {
        return [
            'type' => 'In',
            'column' => $where['column'],
            'values' => [$where['value'], ...array_map(fn (int $id): Expression => new Expression($id), $otherIds)],
            'boolean' => $where['boolean'],
        ];
    }

    private static function register(): void
    {
        $dispatcher = Unit::getEventDispatcher();
        if ($dispatcher !== null && self::$listenerDispatcher !== spl_object_id($dispatcher)) {
            self::$listenerDispatcher = spl_object_id($dispatcher);
            Unit::retrieved(function (Unit $unit): void {
                if (self::$indukId !== null && $unit->id === self::$indukId && self::$label !== null) {
                    $unit->setRawAttributes(['name' => self::$label] + $unit->getAttributes(), true);
                }
            });
        }

        // Global scopes are dropped when models are re-booted, so check each model every run.
        foreach (self::scopedModels() as $class) {
            if (! $class::hasGlobalScope('ul-report-scope')) {
                $class::addGlobalScope('ul-report-scope', fn (Builder $builder) => self::widen($builder));
            }
        }
    }

    /** @return list<class-string<Model>> */
    private static function scopedModels(): array
    {
        if (self::$scopedModels !== null) {
            return self::$scopedModels;
        }

        $models = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $name = basename($file, '.php');
            $class = 'App\\Models\\'.$name;
            if (in_array($name, self::UNSCOPED, true) || ! class_exists($class) || ! is_subclass_of($class, Model::class)
                || (new \ReflectionClass($class))->isAbstract() || $class === Unit::class) {
                continue;
            }

            if (Schema::hasColumn((new $class)->getTable(), 'unit_id')) {
                $models[] = $class;
            }
        }

        return self::$scopedModels = $models;
    }
}
