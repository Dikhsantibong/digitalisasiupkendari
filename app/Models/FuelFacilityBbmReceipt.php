<?php

namespace App\Models;

use App\Enums\FuelReceiptTransportMode;
use App\Models\Concerns\BelongsToUnit;
use Database\Factories\FuelFacilityBbmReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-unit Fuel Facility BBM receipt form (Via Mobil Transportir & Via Kapal Pengangkut BBM).
 *
 * @property int $id
 * @property int $unit_id
 * @property FuelReceiptTransportMode $transport_mode
 * @property Carbon $tanggal
 * @property string|null $no_dokumen
 * @property string|null $revisi
 * @property string|null $tanggal_dokumen
 * @property string|null $halaman
 * @property string|null $no_delivery_order
 * @property string|null $kode_gudang
 * @property string|null $transportir
 * @property string|null $volume_angkut
 * @property string|null $tanki_storage
 * @property string|null $keterlambatan
 * @property string|null $temperatur
 * @property string|null $density
 * @property string|null $lokasi_ttd
 * @property Carbon|null $tanggal_ttd
 * @property string|null $nama_transportir
 * @property string|null $nama_petugas_penerima
 * @property string|null $catatan
 * @property array<string, mixed>|null $details
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read User|null $inputBy
 */
#[Fillable([
    'unit_id',
    'transport_mode',
    'tanggal',
    'no_dokumen',
    'revisi',
    'tanggal_dokumen',
    'halaman',
    'no_delivery_order',
    'kode_gudang',
    'transportir',
    'volume_angkut',
    'tanki_storage',
    'keterlambatan',
    'temperatur',
    'density',
    'lokasi_ttd',
    'tanggal_ttd',
    'nama_transportir',
    'nama_petugas_penerima',
    'catatan',
    'details',
    'input_by',
])]
class FuelFacilityBbmReceipt extends Model
{
    /** @use HasFactory<FuelFacilityBbmReceiptFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transport_mode' => FuelReceiptTransportMode::class,
            'tanggal' => 'date',
            'tanggal_ttd' => 'date',
            'details' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }

    /**
     * Return a canonical, fully populated `details` structure with 3 compartments
     * for either the Mobil or Kapal form.
     *
     * @return array<string, mixed>
     */
    public function normalizedDetails(): array
    {
        return self::normalizeDetailsFor(
            $this->transport_mode ?? FuelReceiptTransportMode::Mobil,
            is_array($this->details) ? $this->details : [],
        );
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function normalizeDetailsFor(FuelReceiptTransportMode $mode, array $raw): array
    {
        $rawSlots = is_array($raw['kompartemen'] ?? null) ? array_values($raw['kompartemen']) : [];

        if ($mode === FuelReceiptTransportMode::Kapal) {
            $kompartemen = [];
            for ($i = 0; $i < 3; $i++) {
                $slot = is_array($rawSlots[$i] ?? null) ? $rawSlots[$i] : [];
                $kompartemen[] = [
                    'portside_mm' => self::str($slot['portside_mm'] ?? null),
                    'portside_status' => self::str($slot['portside_status'] ?? null),
                    'starboard_mm' => self::str($slot['starboard_mm'] ?? null),
                    'starboard_status' => self::str($slot['starboard_status'] ?? null),
                    'bunker_sebelum' => self::str($slot['bunker_sebelum'] ?? null),
                    'bunker_sesudah' => self::str($slot['bunker_sesudah'] ?? null),
                    'mutu_bbm' => self::str($slot['mutu_bbm'] ?? null),
                    'flowmeter_sebelum' => self::str($slot['flowmeter_sebelum'] ?? null),
                    'flowmeter_sesudah' => self::str($slot['flowmeter_sesudah'] ?? null),
                    'kondisi_tangki' => self::str($slot['kondisi_tangki'] ?? null),
                ];
            }

            return [
                'tanggal_datang' => self::str($raw['tanggal_datang'] ?? null),
                'tanggal_keluar' => self::str($raw['tanggal_keluar'] ?? null),
                'no_bl' => self::str($raw['no_bl'] ?? null),
                'kompartemen' => $kompartemen,
            ];
        }

        $kompartemen = [];
        for ($i = 0; $i < 3; $i++) {
            $slot = is_array($rawSlots[$i] ?? null) ? $rawSlots[$i] : [];
            $kompartemen[] = [
                'kondisi_segel' => self::str($slot['kondisi_segel'] ?? null),
                'sounding_depot' => self::str($slot['sounding_depot'] ?? null),
                'sounding_pltd' => self::str($slot['sounding_pltd'] ?? null),
                'mutu_bbm' => self::str($slot['mutu_bbm'] ?? null),
                'flowmeter_sebelum' => self::str($slot['flowmeter_sebelum'] ?? null),
                'flowmeter_sesudah' => self::str($slot['flowmeter_sesudah'] ?? null),
                'kondisi_tangki' => self::str($slot['kondisi_tangki'] ?? null),
            ];
        }

        return [
            'jam_keluar_depot' => self::str($raw['jam_keluar_depot'] ?? null),
            'jam_masuk_pltd' => self::str($raw['jam_masuk_pltd'] ?? null),
            'no_pol_transportir' => self::str($raw['no_pol_transportir'] ?? null),
            'no_segel' => self::str($raw['no_segel'] ?? null),
            'kompartemen' => $kompartemen,
        ];
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
