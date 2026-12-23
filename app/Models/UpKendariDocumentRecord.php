<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Database\Factories\UpKendariDocumentRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved, edited Laporan CBM, PDM & Maturity Level of UP Kendari, one per
 * semester. Mirrors {@see PdmDocumentRecord}.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $semester
 * @property int $year
 * @property string|null $document_number
 * @property string $format
 * @property string|null $content_html
 * @property array<string, mixed>|null $content_grid
 * @property int $content_version
 * @property array<string, mixed>|null $snapshot
 * @property int|null $created_by
 */
#[Fillable([
    'unit_id', 'semester', 'year', 'document_number',
    'content_html', 'content_grid', 'format', 'content_version', 'snapshot', 'created_by',
])]
class UpKendariDocumentRecord extends Model
{
    /** @use HasFactory<UpKendariDocumentRecordFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'year' => 'integer',
            'content_version' => 'integer',
            'content_grid' => 'array',
            'snapshot' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
