<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One logsheet filled for a whole unit on one day (user, 2027-01-01: Beban
 * Mesin dan Penyulang PLTD Langara). It is read and written like a logsheet of
 * a mesin, but has no mesin and no status mesin. Kept in tables of its own, so
 * whatever counts the logsheets per mesin never meets it.
 *
 * @property int $template_id
 */
#[Fillable(['unit_id', 'template_id', 'log_date', 'operator_name', 'shift', 'status', 'submitted_at', 'input_by'])]
class OperatorUnitLogsheet extends OperatorLogsheet
{
    protected $table = 'operator_unit_logsheets';

    /**
     * @return HasMany<OperatorUnitLogsheetReading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(OperatorUnitLogsheetReading::class, 'logsheet_id');
    }
}
