<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Input Project & Laporan of UP Kendari (user, 2026-12-24): the permissions for
 * the Pegawai UP Kendari role, and the team and equipment the user listed.
 * Photos, quantities and the lines cut off in the picture stay empty.
 */
return new class extends Migration
{
    private const TEAM = ['Ikbal Patappoi', 'Agung Saputra', 'Triono', 'Lathifah Zahrani Madjid', 'Rahma Yulia Umar'];

    /** @var list<array{nama: string, tipe: string, wuawua?: bool, judul?: string, items?: array<string, string>}> */
    private const EQUIPMENT = [
        [
            'nama' => 'Diesel Diagnostik', 'tipe' => 'Haliza', 'judul' => 'Diesel Diagnostik',
            'items' => [
                'Fungsi' => "1. Pengukuran Tekanan Pembakaran (Internal Combustion)\n2. Pengukuran Vibrasi Metal to Metal Contact Cylinder Assy\n3. Pengukuran Vibrasi Overall",
                'Sensor' => "1. Vibrasi (Accelerometer)\n2. Combustion Pressure (Piezoresistive Pressure Transducer)",
                'Vibrasi Sensor' => "1. Respon Frequency 0,5 Hz – 15 kHz\n2. Bias voltage 12,5 Volt, 4 mA\n3. Sensitivity 100 mV/g RMS\n4. Magnetic Base",
                'Pressure Transducer' => "1. Dynamic Type\n2. Range 0 – 250 bar\n3. Fluid Temp Range 10 – 1400°C",
            ],
        ],
        [
            'nama' => 'Oneprod Falcon', 'tipe' => 'Acoem', 'judul' => 'Vibration Rotating Analysis',
            'items' => [
                'Fungsi' => "1. Pengukuran Vibrasi Overall & Spektrum\n2. Pengukuran Temperatur Pyrometer Laser-Sighting",
                'Sensor' => "1. Vibrasi (Accelerometer)\n2. Pyrometer",
                'Vibration Sensor' => "1. Accuracy +/-1%\n2. Frequency range 0-40 kHz on 4 channel, 80 kHz on 1 channel",
                'Pyrometer' => "1. Range 0 – 200 °C\n2. Accuracy +/-3°C for ambient temperature ranging 18 – 28°C\n3. Resolution 0,5 °C\n4. Time Response 1s\n5. Fixed Emissivity",
            ],
        ],
        [
            'nama' => 'Thermal Imager', 'tipe' => 'Testo 875', 'judul' => 'Thermal Imager',
            'items' => [
                'Fungsi' => 'Identifikasi Distribusi temperature',
                'IR Resolution' => '160x120 Pixels Resolution 32 x 240 Pixels',
                'Range Temperature' => "-30 °C to +100 °C\n0 °C to +350 °C\nHigh temperature measuring +350 °C to 550 °C",
                'Accuracy' => '+/- 2 °C',
                'Thermal Sensitivity' => '< 50 mK at +30 °C',
            ],
        ],
        [
            'nama' => 'Mini Lab 53', 'tipe' => 'Spectroscientific', 'wuawua' => true, 'judul' => 'Tribology Pelumas',
            'items' => [
                'Fungsi' => '1. Pengukuran kualitas minyak pelumas engine',
                'Output' => "1. Kinematic Viscosity 40 °C and 100 V\n2. Water content, ppm\n3. Oxydation, Abs/mm\n4. Total Base Number, mgKOH/g\n5. Glycol, %\n6. Nitritation, Abs/mm\n7. Sulfation, Abs/mm\n8. Soot, %wt",
                'Methodology' => "1. ASTM D7596\n2. ASTM D7889\n3. ASTM WK40831",
                'Software' => 'AMS OilView LIMS Module',
            ],
        ],
        [
            'nama' => 'Ultrasound Camera', 'tipe' => 'Sonavu', 'judul' => 'Partial Discharge',
            'items' => [
                'Fungsi' => '1. Pemeriksaan Partial Discharge',
                'Sensor' => '1. Microphone 112 Channel Digital MEMS',
                'Frequency Range' => '2 kHz to 48 kHz',
                'Sensor Sensitivity' => '-41 dBFS',
                'Signal to Noise Ratio' => '66 dB (A)',
                'Detection Distance' => '0,3 m to 50 m',
                'Camera Frame Speed' => '25 FPS',
            ],
        ],
        ['nama' => 'Dissolved Gas Analysis', 'tipe' => 'Keliman Transport X2 General Electric'],
    ];

    public function up(): void
    {
        $ids = collect([
            PermissionName::UpKendariProjectView,
            PermissionName::UpKendariProjectWrite,
            PermissionName::UpKendariLaporanView,
            PermissionName::UpKendariLaporanWrite,
        ])->map(fn (PermissionName $permission): int => Permission::query()->firstOrCreate(
            ['name' => $permission->value],
            ['group' => $permission->group(), 'display_name' => $permission->label()],
        )->getKey())->all();

        Role::query()->where('name', RoleName::PegawaiUp->value)->first()?->permissions()->syncWithoutDetaching($ids);

        $owner = DB::table('units')->where('code', 'UP-KENDARI')->value('id');
        if ($owner === null || DB::table('up_kendari_project_records')->exists()) {
            return;
        }

        $up = (string) DB::table('units')->where('id', $owner)->value('name');
        $wuawua = DB::table('service_units')->where('name', 'like', '%Wua%')->value('name') ?? 'UL PLTD Wua Wua';

        foreach (self::TEAM as $index => $name) {
            $this->insert('tim-maturity-level', $owner, $index + 1, ['nama' => $name]);
        }

        foreach (self::EQUIPMENT as $index => $tool) {
            $this->insert('data-teknis', $owner, $index + 1, [
                'nama' => $tool['nama'],
                'area' => ($tool['wuawua'] ?? false) ? $wuawua : $up,
                'tipe' => $tool['tipe'],
                'keterangan' => 'Baik',
            ], isset($tool['items']) ? [
                'judul' => $tool['judul'],
                'items' => array_map(fn (string $label, string $isi): array => ['label' => $label, 'isi' => $isi], array_keys($tool['items']), $tool['items']),
            ] : null);
        }
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', [
            PermissionName::UpKendariProjectView->value,
            PermissionName::UpKendariProjectWrite->value,
            PermissionName::UpKendariLaporanView->value,
            PermissionName::UpKendariLaporanWrite->value,
        ])->delete();
    }

    /**
     * @param  array<string, string>  $data
     * @param  array{judul: string, items: list<array{label: string, isi: string}>}|null  $specs
     */
    private function insert(string $input, int $unitId, int $order, array $data, ?array $specs = null): void
    {
        DB::table('up_kendari_project_records')->insert([
            'input' => $input,
            'unit_id' => $unitId,
            'sort_order' => $order,
            'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'specs' => $specs === null ? null : json_encode($specs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'files' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
