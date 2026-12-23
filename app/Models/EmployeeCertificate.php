<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EmployeeCertificateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A certificate (sertifikat) of an employee: its name, and the scan when there is one.
 *
 * @property int $id
 * @property int $employee_id
 * @property string $name
 * @property string|null $file_path local-disk (private) path of the scan
 * @property CarbonImmutable|null $valid_until last day it is valid; null = not known
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 */
#[Fillable(['name', 'file_path', 'valid_until'])]
class EmployeeCertificate extends Model
{
    /** @use HasFactory<EmployeeCertificateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valid_until' => 'immutable_date'];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
