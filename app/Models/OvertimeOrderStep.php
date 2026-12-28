<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One signer of an SPKL, fixed to the holder of the jabatan when the form was
 * made: the Koordinator who orders the work, the Team Leader who checks it and
 * the Manager UL. The signature image itself stays in Data Pegawai.
 *
 * @property int $id
 * @property int $overtime_order_id
 * @property int $sequence
 * @property string $stage
 * @property string $position the jabatan as printed on the form
 * @property int|null $employee_id
 * @property string $name
 * @property string|null $nip
 * @property int|null $signed_by
 * @property Carbon|null $signed_at
 * @property string|null $note
 * @property-read OvertimeOrder $order
 * @property-read Employee|null $employee
 */
#[Fillable(['overtime_order_id', 'sequence', 'stage', 'position', 'employee_id', 'name', 'nip', 'signed_by', 'signed_at', 'note'])]
class OvertimeOrderStep extends Model
{
    public const MENUGASKAN = 'menugaskan';

    public const MEMERIKSA = 'memeriksa';

    public const MENGETAHUI = 'mengetahui';

    /** The headings of the form, in signing order. */
    public const CAPTIONS = [
        self::MENUGASKAN => 'Yang menugaskan Kerja',
        self::MEMERIKSA => 'Yang memeriksa Hasil Kerja',
        self::MENGETAHUI => 'Mengetahui',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'signed_at' => 'datetime',
        ];
    }

    public function caption(): string
    {
        return self::CAPTIONS[$this->stage] ?? $this->stage;
    }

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
