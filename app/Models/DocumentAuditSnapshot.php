<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Verifiable audit snapshot attached via a corner QR barcode on every
 * exported/generated report PDF so scanning reveals who inputted the data,
 * their account, timestamps, workflow state, and source activity logs.
 *
 * @property int $id
 * @property string $code
 * @property string $fingerprint
 * @property string $category
 * @property string $document_title
 * @property string|null $route_name
 * @property string|null $source_url
 * @property string|null $module
 * @property int|null $unit_id
 * @property int|null $service_unit_id
 * @property int|null $period_month
 * @property int|null $period_year
 * @property Carbon|null $period_date
 * @property string|null $period_label
 * @property string $document_hash
 * @property int $page_count
 * @property int|null $exported_by
 * @property string|null $exported_by_name
 * @property string|null $exported_by_email
 * @property string|null $exported_by_role
 * @property array<string, mixed>|null $metadata
 * @property Carbon $generated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit|null $unit
 * @property-read ServiceUnit|null $serviceUnit
 * @property-read User|null $exportedBy
 */
#[Fillable([
    'code',
    'fingerprint',
    'category',
    'document_title',
    'route_name',
    'source_url',
    'module',
    'unit_id',
    'service_unit_id',
    'period_month',
    'period_year',
    'period_date',
    'period_label',
    'document_hash',
    'page_count',
    'exported_by',
    'exported_by_name',
    'exported_by_email',
    'exported_by_role',
    'metadata',
    'generated_at',
])]
class DocumentAuditSnapshot extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'period_date' => 'date',
            'generated_at' => 'datetime',
            'period_month' => 'integer',
            'period_year' => 'integer',
            'page_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<ServiceUnit, $this>
     */
    public function serviceUnit(): BelongsTo
    {
        return $this->belongsTo(ServiceUnit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function exportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exported_by');
    }
}
