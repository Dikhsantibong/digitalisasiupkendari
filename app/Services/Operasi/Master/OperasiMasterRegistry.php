<?php

namespace App\Services\Operasi\Master;

use App\Enums\AttendanceCodeType;
use App\Enums\CalibrationFactorType;
use App\Enums\KwhMeterKategori;
use App\Enums\LubricantUnit;
use App\Enums\StatusCodeCategory;
use App\Enums\TankFuelType;
use App\Enums\TankJenis;
use App\Models\AttendanceCode;
use App\Models\AuxiliarySource;
use App\Models\BbmType;
use App\Models\CalibrationFactor;
use App\Models\Feeder;
use App\Models\FuelTank;
use App\Models\KwhMeter;
use App\Models\LubricantType;
use App\Models\ShiftPattern;
use App\Models\UnitStatusCode;
use App\Services\Master\MasterFields;
use App\Services\Master\MasterRegistry;

/**
 * The catalogue of operasi master data managed through one generic CRUD screen.
 * Each resource is a field schema, not a bespoke controller: adding a master
 * means adding an entry here. Field types drive both the validation rules and
 * the form the frontend renders.
 */
class OperasiMasterRegistry implements MasterRegistry
{
    use MasterFields;

    /**
     * @return array<string, array<string, mixed>>
     */
    public function resources(): array
    {
        return [
            'feeders' => [
                'label' => 'Feeder',
                'model' => Feeder::class,
                'unit_scoped' => true,
                'order' => ['sort_order', 'name'],
                'fields' => [
                    self::text('name', 'Nama', required: true),
                    self::text('feeder_type', 'Jenis'),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'auxiliary-sources' => [
                'label' => 'Pasokan Cadangan',
                'model' => AuxiliarySource::class,
                'unit_scoped' => true,
                'order' => ['sort_order', 'name'],
                'fields' => [
                    self::text('name', 'Nama', required: true),
                    self::text('description', 'Keterangan'),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'fuel-tanks' => [
                'label' => 'Tangki BBM',
                'model' => FuelTank::class,
                'unit_scoped' => true,
                'order' => ['sort_order', 'name'],
                'fields' => [
                    self::text('code', 'Kode'),
                    self::text('name', 'Nama', required: true),
                    // Groups the tank in the Opname BBM (empty = storage).
                    self::enumSelect('jenis', 'Jenis Tangki', TankJenis::cases()),
                    self::relation('bbm_type_id', 'Jenis BBM', 'bbm_types', 'name', unitScoped: true, required: true),
                    self::enumSelect('fuel_type', 'Kelompok BBM (Penerimaan)', TankFuelType::cases(), required: true),
                    self::number('capacity_liter', 'Kapasitas (L)'),
                    self::bool('is_daily_tank', 'Tangki Harian'),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'lubricant-types' => [
                'label' => 'Jenis Pelumas',
                'model' => LubricantType::class,
                'unit_scoped' => true,
                'order' => ['sort_order', 'name'],
                'fields' => [
                    self::text('code', 'Kode'),
                    self::text('name', 'Nama', required: true),
                    self::enumSelect('unit_of_measure', 'Satuan', LubricantUnit::cases(), required: true),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'kwh-meters' => [
                'label' => 'kWh Meter',
                'model' => KwhMeter::class,
                'unit_scoped' => true,
                'order' => ['kategori', 'sort_order', 'name'],
                'fields' => [
                    self::text('name', 'Nama kWh', required: true),
                    self::enumSelect('kategori', 'Kategori (Opname kWh)', KwhMeterKategori::cases(), required: true),
                    self::relation('machine_id', 'Mesin', 'machines'),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'calibration-factors' => [
                'label' => 'Faktor Kalibrasi',
                'model' => CalibrationFactor::class,
                'unit_scoped' => true,
                'order' => ['effective_date'],
                'fields' => [
                    self::relation('engine_id', 'Mesin', 'machines'),
                    self::enumSelect('factor_type', 'Jenis Faktor', CalibrationFactorType::cases(), required: true),
                    self::number('value', 'Nilai', required: true, step: '0.0000001'),
                    self::date('effective_date', 'Berlaku Sejak', required: true),
                    self::text('notes', 'Catatan'),
                ],
            ],
            'bbm-types' => [
                'label' => 'Jenis BBM',
                'model' => BbmType::class,
                'unit_scoped' => true,
                'order' => ['sort_order', 'code'],
                'fields' => [
                    self::text('code', 'Kode', required: true, unique: true),
                    self::text('name', 'Nama', required: true),
                    self::text('material_code', 'Kode Material (TUG)'),
                    self::text('category', 'Kategori'),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'status-codes' => [
                'label' => 'Kode Status (Global)',
                'model' => UnitStatusCode::class,
                'unit_scoped' => false,
                'order' => ['code'],
                'fields' => [
                    self::text('code', 'Kode', required: true),
                    self::text('label', 'Keterangan', required: true),
                    self::enumSelect('category', 'Kategori', StatusCodeCategory::cases(), required: true),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'attendance-codes' => [
                'label' => 'Kode Absensi/Shift (Global)',
                'model' => AttendanceCode::class,
                'unit_scoped' => false,
                'order' => ['sort_order', 'code'],
                'fields' => [
                    self::text('code', 'Kode', required: true),
                    self::text('label', 'Keterangan', required: true),
                    self::enumSelect('type', 'Tipe', AttendanceCodeType::cases(), required: true),
                    self::text('jam_mulai', 'Jam Mulai'),
                    self::text('jam_selesai', 'Jam Selesai'),
                    self::bool('hitung_hadir', 'Hitung Hadir'),
                    self::number('sort_order', 'Urutan'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
            'shift-patterns' => [
                'label' => 'Pola Shift per Regu',
                'model' => ShiftPattern::class,
                'unit_scoped' => true,
                'order' => ['regu'],
                'fields' => [
                    self::text('regu', 'Regu', required: true),
                    self::text('sequence', 'Urutan Kode (pisah koma)', required: true),
                    self::number('cycle_days', 'Panjang Siklus'),
                    self::bool('is_active', 'Aktif'),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        return $this->resources()[$slug] ?? null;
    }

    /**
     * A lightweight description of every resource for the tab bar.
     *
     * @return list<array{slug: string, label: string, unit_scoped: bool}>
     */
    public function summaries(): array
    {
        return collect($this->resources())
            ->map(fn (array $resource, string $slug): array => [
                'slug' => $slug,
                'label' => $resource['label'],
                'unit_scoped' => $resource['unit_scoped'],
            ])
            ->values()
            ->all();
    }
}
