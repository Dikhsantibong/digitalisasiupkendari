<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Database\Factories\OperatorMutasiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lembar Mutasi Operator: the shift handover sheet of a unit for one date +
 * shift. Filled and signed by the handing-over regu, then accepted (signed) by
 * the receiving regu, which locks it.
 *
 * @property int $id
 * @property int $unit_id
 * @property Carbon $tanggal
 * @property string $shift pagi|sore|malam
 * @property list<array{machine_id: int|null, nama: string, level_bbm: string|null, tambah_bbm: string|null, tambah_pelumas?: string|null, pelumas: string|null, status: string|null}> $mesin
 * @property list<array{nama: string, level_cm: string|null}> $tangki
 * @property list<array{nama: string, ada: bool, jumlah: int|null}> $peralatan
 * @property list<array{jam: string|null, uraian: string}> $kejadian
 * @property string|null $gangguan_mesin
 * @property string|null $catatan
 * @property string|null $catatan_meeting_shift
 * @property string|null $regu_penyerah
 * @property string|null $penyerah_nama
 * @property string|null $penyerah_mewakili the Leader Shift the penyerah stood in for, e.g. "Leader Shift Regu D (Budi)"; null = the Leader Shift itself
 * @property string|null $paraf_penyerah
 * @property Carbon|null $diserahkan_at
 * @property string|null $regu_penerima
 * @property string|null $penerima_nama
 * @property string|null $penerima_mewakili the Leader Shift the penerima stood in for; null = the Leader Shift itself
 * @property string|null $paraf_penerima
 * @property Carbon|null $diterima_at
 */
#[Fillable([
    'unit_id', 'tanggal', 'shift', 'mesin', 'tangki', 'peralatan', 'kejadian', 'gangguan_mesin', 'catatan', 'catatan_meeting_shift',
    'regu_penyerah', 'penyerah_nama', 'penyerah_mewakili', 'paraf_penyerah', 'diserahkan_at',
    'regu_penerima', 'penerima_nama', 'penerima_mewakili', 'paraf_penerima', 'diterima_at', 'input_by',
])]
class OperatorMutasi extends Model
{
    use BelongsToUnit;

    /** @use HasFactory<OperatorMutasiFactory> */
    use HasFactory;

    /**
     * Shifts of the sheet with their hours (WITA), in order.
     *
     * @var array<string, string>
     */
    public const SHIFTS = [
        'pagi' => '08:00 s/d 16:00 WITA',
        'sore' => '16:00 s/d 22:00 WITA',
        'malam' => '22:00 s/d 08:00 WITA',
    ];

    /** @var list<string> */
    public const PELUMAS = ['normal', 'rendah', 'tinggi'];

    /**
     * Status mesin = the Logsheet Operator's codes (user, 2026-12-11): OPS /
     * RSH / FO / MO / PO / MB (App\Enums\MachineStatus).
     *
     * @var list<string>
     */
    public const STATUS_MESIN = ['OPS', 'RSH', 'FO', 'MO', 'PO', 'MB'];

    /**
     * The former Lembar Mutasi statuses (before 2026-12-11) and the logsheet code each stands for.
     *
     * @var array<string, string>
     */
    public const LEGACY_STATUS_MESIN = ['operasi' => 'OPS', 'standby' => 'RSH', 'gangguan' => 'FO'];

    /** A saved or posted status mesin as a logsheet code (old sheets keep operasi / standby / gangguan). */
    public static function normalizeStatusMesin(?string $status): ?string
    {
        if ($status === null || $status === '') {
            return null;
        }

        return in_array($status, self::STATUS_MESIN, true) ? $status : (self::LEGACY_STATUS_MESIN[$status] ?? null);
    }

    public function isReceived(): bool
    {
        return $this->diterima_at !== null;
    }

    /**
     * Whom the actor stands in for when handing over / receiving for `$regu`
     * (user, 2026-12-21): null when the actor is that regu's Leader Shift,
     * else "Leader Shift Regu D (Budi)" — the name only when the unit has one.
     */
    public static function standInFor(?Employee $actor, int $unitId, ?string $regu): ?string
    {
        $regu = trim((string) $regu);

        if ($actor !== null && $actor->is_shift_leader && $actor->unit_id === $unitId && $regu !== '' && $actor->regu === $regu) {
            return null;
        }

        $leaderName = $regu === '' ? null : Employee::query()
            ->where('unit_id', $unitId)
            ->where('regu', $regu)
            ->where('is_shift_leader', true)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('name');

        return trim('Leader Shift'.($regu !== '' ? " Regu {$regu}" : '').($leaderName ? " ({$leaderName})" : ''));
    }

    /** "mewakili Leader Shift Regu D (Budi)" for the penyerah / penerima, or null when the Leader Shift did it. */
    public function mewakiliNote(string $role): ?string
    {
        $standIn = $role === 'penerima' ? $this->penerima_mewakili : $this->penyerah_mewakili;

        return $standIn ? "mewakili {$standIn}" : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'mesin' => 'array',
            'tangki' => 'array',
            'peralatan' => 'array',
            'kejadian' => 'array',
            'diserahkan_at' => 'datetime',
            'diterima_at' => 'datetime',
        ];
    }
}
