<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Template Patrol Check PEMELIHARAAN (user, 2026-12-02): the items of the
 * Laporan Patrol Check Pemeliharaan per machine — separate from the Operasi
 * Patrol Check Mesin templates ({@see OperasiPatrolCheckTemplate}). The default
 * template is the Containerized / Cummins format (5 sistem); PLTD Poasia has
 * its own 18-item form.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $item_label
 * @property list<array{key?: string, system: string, peralatan: string}>|null $items
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'description', 'item_label', 'items', 'is_default'])]
class HarPatrolCheckTemplate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Machine, $this>
     */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class, 'har_patrol_check_template_id');
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->orderBy('id')->first();
    }

    /** The machine's own template, else the default one. */
    public static function forMachine(?Machine $machine): ?self
    {
        $id = $machine?->getAttribute('har_patrol_check_template_id');
        if ($id !== null) {
            $template = static::query()->find($id);
            if ($template !== null) {
                return $template;
            }
        }

        return static::default();
    }

    /** The section key of an item: its own key, else the slug of its sistem. */
    public static function sectionKey(array $item): string
    {
        $key = trim((string) ($item['key'] ?? ''));

        return $key !== '' ? $key : (Str::slug((string) ($item['system'] ?? '')) ?: 'pemeriksaan');
    }

    /**
     * The items grouped into the lembar's sections, in order.
     *
     * @return list<array{key: string, title: string, items: list<array{peralatan: string}>}>
     */
    public function sections(): array
    {
        $sections = [];

        foreach ($this->items ?? [] as $item) {
            $peralatan = trim((string) ($item['peralatan'] ?? ''));
            if ($peralatan === '') {
                continue;
            }

            $key = self::sectionKey($item);
            $sections[$key] ??= ['key' => $key, 'title' => trim((string) ($item['system'] ?? '')), 'items' => []];
            $sections[$key]['items'][] = ['peralatan' => $peralatan];
        }

        return array_values($sections);
    }
}
