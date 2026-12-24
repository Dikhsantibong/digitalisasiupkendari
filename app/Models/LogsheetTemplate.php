<?php

namespace App\Models;

use App\Enums\MachineStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A logsheet form per jenis mesin (user, 2026-11-21): its parameters, its time
 * slots and, optionally, the Patrol Check Mesin items. Machines point at one
 * through machines.logsheet_template_id; without one they use the default
 * template ({@see LogsheetTemplate::default()}).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property list<string>|null $time_slots
 * @property list<array{key: string, name: string, interval?: string|null, slots: list<string>, summary?: bool}>|null $sheets
 * @property list<array{system: string, peralatan: string}>|null $patrol_items
 * @property bool $is_default
 */
#[Fillable(['code', 'name', 'description', 'time_slots', 'sheets', 'patrol_items', 'is_default'])]
class LogsheetTemplate extends Model
{
    /**
     * The time slots when a template sets none: every hour plus the evening
     * peak half-hours (the Cummins logsheet).
     *
     * @var list<string>
     */
    public const DEFAULT_SLOTS = [
        '01:00', '02:00', '03:00', '04:00', '05:00', '06:00', '07:00', '08:00',
        '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00',
        '17:00', '18:00', '19:00', '20:00', '21:00', '22:00', '23:00', '24:00',
    ];

    /**
     * Templates besides the default one that keep its flat head: PLTD Poasia
     * Containerized is the default form plus Coolant Temp IN / OUT (user, 2026-12-24).
     *
     * @var list<string>
     */
    public const FLAT_HEAD_CODES = ['cummins-pltd-poasia-containerized'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'time_slots' => 'array',
            'sheets' => 'array',
            'patrol_items' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LogsheetParameter, $this>
     */
    public function parameters(): HasMany
    {
        return $this->hasMany(LogsheetParameter::class, 'template_id');
    }

    /**
     * @return HasMany<Machine, $this>
     */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class, 'logsheet_template_id');
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->orderBy('id')->first();
    }

    /**
     * The template a machine reads: its own, else the default one.
     */
    public static function forMachine(?Machine $machine): ?self
    {
        if ($machine?->logsheet_template_id !== null) {
            $template = static::query()->find($machine->logsheet_template_id);
            if ($template !== null) {
                return $template;
            }
        }

        return static::default();
    }

    /**
     * Whether the sheet, PDF and Excel are drawn like the default form (one flat
     * head) instead of the grouped head with Normal / Alarm / Trip rows.
     */
    public function hasFlatHead(): bool
    {
        return $this->is_default || in_array($this->code, self::FLAT_HEAD_CODES, true);
    }

    /**
     * @return list<string>
     */
    public function slots(): array
    {
        return $this->time_slots !== null && $this->time_slots !== [] ? array_values($this->time_slots) : self::DEFAULT_SLOTS;
    }

    /**
     * The sheets (lembar) of the form, each with its own interval and slots
     * (user, 2026-11-22: PLTD Poasia Lokal 02 hourly, Lokal 03 & Cylinder Head
     * every 2 hours). A template without sheets has one sheet: its time slots.
     *
     * `fill_statuses` (user, 2026-12-11): status mesin besides OPS in which the
     * lembar is still filled (PLTD Poasia CCR 2 while RSH); empty = only OPS.
     *
     * `summary` adds MIN / MAX / RATA2 rows and makes the lembar optional (no
     * reminder); `min_max` (user, 2026-12-20: Logsheet CBM PLTD Langara) only
     * adds the MAX / MIN rows, the lembar stays due every slot.
     *
     * `always_open` (user, 2026-12-21: Logsheet CBM PLTD Langara 18:00–21:00)
     * never locks a past hour: the lembar stays fillable and editable.
     *
     * @return list<array{key: string, name: string, interval: string|null, slots: list<string>, summary: bool, min_max: bool, always_open: bool, fill_statuses: list<string>}>
     */
    public function sheetList(): array
    {
        if (empty($this->sheets)) {
            return [['key' => self::SINGLE_SHEET, 'name' => $this->name, 'interval' => null, 'slots' => $this->slots(), 'summary' => false, 'min_max' => false, 'always_open' => false, 'fill_statuses' => []]];
        }

        return array_values(array_map(fn (array $sheet): array => [
            'key' => (string) $sheet['key'],
            'name' => (string) $sheet['name'],
            'interval' => $sheet['interval'] ?? null,
            'slots' => array_values($sheet['slots'] ?? []) ?: self::DEFAULT_SLOTS,
            'summary' => (bool) ($sheet['summary'] ?? false),
            'min_max' => (bool) ($sheet['min_max'] ?? false),
            'always_open' => (bool) ($sheet['always_open'] ?? false),
            'fill_statuses' => self::fillStatuses($sheet['fill_statuses'] ?? []),
        ], $this->sheets));
    }

    /**
     * Whether a lembar is filled while the machine has this status: always on
     * OPS, else only the statuses the lembar lists (fill_statuses).
     *
     * @param  array<string, mixed>  $sheet
     */
    public static function sheetAllows(array $sheet, MachineStatus $status): bool
    {
        return $status->allowsReadings() || in_array($status->value, $sheet['fill_statuses'] ?? [], true);
    }

    /**
     * The valid non-OPS status codes of a fill_statuses list.
     *
     * @return list<string>
     */
    public static function fillStatuses(mixed $codes): array
    {
        return array_values(array_unique(array_filter(
            array_map('strval', is_array($codes) ? $codes : []),
            fn (string $code): bool => ($status = MachineStatus::tryFrom($code)) !== null && ! $status->allowsReadings(),
        )));
    }

    /**
     * One sheet by key, else the first one.
     *
     * @return array{key: string, name: string, interval: string|null, slots: list<string>, summary: bool, min_max: bool, always_open: bool, fill_statuses: list<string>}
     */
    public function sheet(?string $key): array
    {
        $sheets = $this->sheetList();

        return collect($sheets)->firstWhere('key', $key) ?? $sheets[0];
    }

    /** The key of the only sheet of a template without sheets. */
    public const SINGLE_SHEET = 'utama';
}
