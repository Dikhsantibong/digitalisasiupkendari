<?php

namespace App\Models;

use App\Enums\ReportModule;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Supporting document (PDF or image) attached to a monthly report
 * (Laporan Project or Laporan Divisi / Pengusahaan) and automatically merged
 * onto the end of the generated report PDF.
 *
 * @property int $id
 * @property string $module
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property string $title
 * @property string $original_name
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int $sort_order
 * @property int|null $uploaded_by
 * @property-read Unit $unit
 * @property-read User|null $uploader
 */
#[Fillable([
    'module',
    'unit_id',
    'year',
    'month',
    'title',
    'original_name',
    'path',
    'mime_type',
    'size_bytes',
    'sort_order',
    'uploaded_by',
])]
class ReportAttachment extends Model
{
    use BelongsToUnit;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'size_bytes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /**
     * Scope to the ordered attachments of one report module, unit, and period.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForReport(Builder $query, ReportModule $module, int $unitId, int $month, int $year): void
    {
        $query
            ->where('module', $module->value)
            ->where('unit_id', $unitId)
            ->where('month', $month)
            ->where('year', $year)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
