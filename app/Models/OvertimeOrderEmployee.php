<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One "Karyawan Yang Ditugaskan" of an SPKL; name and NIP as they were when
 * the form was made.
 *
 * @property int $id
 * @property int $overtime_order_id
 * @property int|null $employee_id
 * @property string $name
 * @property string|null $nip
 * @property int $sort_order
 * @property-read OvertimeOrder $order
 * @property-read Employee|null $employee
 */
#[Fillable(['overtime_order_id', 'employee_id', 'name', 'nip', 'sort_order'])]
class OvertimeOrderEmployee extends Model
{
    /**
     * @return BelongsTo<OvertimeOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OvertimeOrder::class, 'overtime_order_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
