<?php

namespace Database\Factories;

use App\Enums\FuelReceiptTransportMode;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FuelFacilityBbmReceipt>
 */
class FuelFacilityBbmReceiptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'transport_mode' => FuelReceiptTransportMode::Mobil,
            'tanggal' => now()->toDateString(),
            'no_dokumen' => FuelReceiptTransportMode::Mobil->defaultDocumentNumber(),
            'revisi' => '-',
            'tanggal_dokumen' => '-',
            'halaman' => '',
            'no_delivery_order' => '8147 416 220',
            'kode_gudang' => '8014',
            'transportir' => 'PT. ANS JAYA ENERGI',
            'volume_angkut' => '10.000 KL',
            'tanki_storage' => 'LFO 2',
            'keterlambatan' => '',
            'temperatur' => '29',
            'density' => '0.845',
            'lokasi_ttd' => 'KENDARI',
            'tanggal_ttd' => now()->toDateString(),
            'nama_transportir' => 'SUTARYANTO',
            'nama_petugas_penerima' => 'RISKI',
            'details' => FuelFacilityBbmReceipt::normalizeDetailsFor(FuelReceiptTransportMode::Mobil, [
                'jam_keluar_depot' => '08:58',
                'jam_masuk_pltd' => '09:17',
                'no_pol_transportir' => 'DT. 9872 LE',
                'no_segel' => '90977, 978, 979, 980, 90981',
                'kompartemen' => [
                    [
                        'kondisi_segel' => 'normal',
                        'sounding_depot' => '133,8',
                        'sounding_pltd' => '134',
                        'mutu_bbm' => 'normal',
                        'flowmeter_sebelum' => '',
                        'flowmeter_sesudah' => '',
                        'kondisi_tangki' => 'kosong',
                    ],
                    [
                        'kondisi_segel' => 'normal',
                        'sounding_depot' => '133,2',
                        'sounding_pltd' => '133,1',
                        'mutu_bbm' => 'normal',
                        'flowmeter_sebelum' => '',
                        'flowmeter_sesudah' => '',
                        'kondisi_tangki' => 'kosong',
                    ],
                    [],
                ],
            ]),
        ];
    }

    public function forUnit(Unit $unit): static
    {
        return $this->state(fn (array $attributes): array => ['unit_id' => $unit->getKey()]);
    }

    public function mobil(): static
    {
        return $this->state(fn (array $attributes): array => [
            'transport_mode' => FuelReceiptTransportMode::Mobil,
            'no_dokumen' => FuelReceiptTransportMode::Mobil->defaultDocumentNumber(),
        ]);
    }

    public function kapal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'transport_mode' => FuelReceiptTransportMode::Kapal,
            'no_dokumen' => FuelReceiptTransportMode::Kapal->defaultDocumentNumber(),
            'tanki_storage' => null,
            'details' => FuelFacilityBbmReceipt::normalizeDetailsFor(FuelReceiptTransportMode::Kapal, [
                'tanggal_datang' => now()->toDateString(),
                'tanggal_keluar' => now()->toDateString(),
                'no_bl' => 'BL-001/2026',
                'kompartemen' => [
                    [
                        'portside_mm' => '1200',
                        'portside_status' => 'sesuai',
                        'starboard_mm' => '1205',
                        'starboard_status' => 'sesuai',
                        'bunker_sebelum' => '100',
                        'bunker_sesudah' => '50',
                        'mutu_bbm' => 'normal',
                        'flowmeter_sebelum' => '1000',
                        'flowmeter_sesudah' => '51000',
                        'kondisi_tangki' => 'kosong',
                    ],
                    [],
                    [],
                ],
            ]),
        ]);
    }
}
