<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use App\Support\UpKendariProject;
use Database\Factories\UpKendariProjectRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One record of an Input Project of UP Kendari ({@see UpKendariProject}).
 *
 * @property int $id
 * @property string $input
 * @property int $unit_id
 * @property int $sort_order
 * @property Carbon|null $dated_at the date that places it in a semester
 * @property array<string, string> $data field => value
 * @property array{judul: string, items: list<array{label: string, isi: string}>}|null $specs
 * @property list<array{path: string, name: string}>|null $files on the local disk
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $inputBy
 */
#[Fillable(['input', 'unit_id', 'sort_order', 'dated_at', 'data', 'specs', 'files', 'input_by'])]
class UpKendariProjectRecord extends Model
{
    /** @use HasFactory<UpKendariProjectRecordFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'sort_order' => 'integer',
            'dated_at' => 'date',
            'data' => 'array',
            'specs' => 'array',
            'files' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
