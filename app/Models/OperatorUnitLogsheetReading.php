<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reading of an {@see OperatorUnitLogsheet}: the value of one parameter at
 * one time slot.
 *
 * @property int $id
 * @property int $logsheet_id
 * @property string $time_slot
 * @property int $parameter_id
 * @property string|null $value
 * @property string|null $value_text
 * @property string|null $note
 */
#[Fillable(['logsheet_id', 'time_slot', 'parameter_id', 'value', 'value_text', 'note'])]
class OperatorUnitLogsheetReading extends Model
{
    /**
     * @return BelongsTo<OperatorUnitLogsheet, $this>
     */
    public function logsheet(): BelongsTo
    {
        return $this->belongsTo(OperatorUnitLogsheet::class, 'logsheet_id');
    }

    /**
     * @return BelongsTo<LogsheetParameter, $this>
     */
    public function parameter(): BelongsTo
    {
        return $this->belongsTo(LogsheetParameter::class, 'parameter_id');
    }
}
