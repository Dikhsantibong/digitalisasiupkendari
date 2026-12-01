<?php

namespace App\Services\Master;

use App\Enums\EmployeePosition;
use App\Enums\KwhMeterKategori;
use App\Enums\LubricantUnit;
use App\Enums\TankFuelType;
use App\Enums\TankJenis;
use App\Models\BbmType;
use App\Models\Employee;
use App\Models\FuelTank;
use App\Models\KwhMeter;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\PhysicalStockTake;
use App\Models\Unit;
use App\Services\Operator\AttendanceRoster;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Preview and atomic per-unit import for the four unit master sheets
 * distributed in Excel templates: Pegawai, Tangki BBM, Jenis Pelumas, and
 * kWh Meter. Empty sheets in an uploaded workbook never modify existing data.
 */
class UnitMasterImportService
{
    public const SHEET_KEYS = ['pegawai', 'tangki_bbm', 'pelumas', 'kwh_meter'];

    public const MODE_MERGE = 'merge';

    public const MODE_REPLACE = 'replace';

    /** @var array<string, string> */
    public const LABELS = [
        'pegawai' => 'Master Pegawai',
        'tangki_bbm' => 'Tangki BBM',
        'pelumas' => 'Jenis Pelumas',
        'kwh_meter' => 'kWh Meter',
    ];

    /**
     * Common non-singleton field/staff positions offered as dropdown suggestions.
     *
     * @var list<string>
     */
    private const COMMON_POSITIONS = [
        'Operator',
        'Leader Shift',
        'Harmes',
        'Harlist',
        'ASME & Elec',
        'Staf Operasi',
        'Staf Pemeliharaan',
        'Staf K3',
        'Security',
    ];

    /**
     * Valid reference lists embedded into the Excel template and UI hints.
     *
     * @return array<string, mixed>
     */
    public function referenceOptions(): array
    {
        $unitPositions = collect(EmployeePosition::cases())
            ->reject(fn (EmployeePosition $pos): bool => $pos->isServiceUnitLevel())
            ->map(fn (EmployeePosition $pos): string => $pos->value);

        return [
            'bbm_types' => BbmType::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (BbmType $bbm): array => [
                    'id' => $bbm->id,
                    'code' => $bbm->code,
                    'name' => $bbm->name,
                ])
                ->all(),
            'positions' => $unitPositions
                ->merge(self::COMMON_POSITIONS)
                ->unique()
                ->values()
                ->all(),
            'tank_jenis' => array_map(
                fn (TankJenis $case): array => ['value' => $case->value, 'label' => $case->label()],
                TankJenis::cases(),
            ),
            'tank_fuel_types' => array_map(
                fn (TankFuelType $case): array => ['value' => $case->value, 'label' => $case->label()],
                TankFuelType::cases(),
            ),
            'lubricant_units' => array_map(
                fn (LubricantUnit $case): array => ['value' => $case->value, 'label' => $case->label()],
                LubricantUnit::cases(),
            ),
            'kwh_categories' => array_map(
                fn (KwhMeterKategori $case): array => ['value' => $case->value, 'label' => $case->label()],
                KwhMeterKategori::cases(),
            ),
            'regu' => AttendanceRoster::REGU,
        ];
    }

    /**
     * Current master counts, unit machines, and formatted existing rows for a single unit.
     *
     * @return array<string, mixed>
     */
    public function unitSnapshot(Unit $unit): array
    {
        $unit->loadMissing('serviceUnit:id,name');

        $employees = Employee::query()
            ->where('unit_id', $unit->id)
            ->orderBy('name')
            ->get();

        $fuelTanks = FuelTank::query()
            ->with('bbmType:id,code,name')
            ->where('unit_id', $unit->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $lubricants = LubricantType::query()
            ->where('unit_id', $unit->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $kwhMeters = KwhMeter::query()
            ->with('machine:id,name')
            ->where('unit_id', $unit->id)
            ->orderBy('kategori')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return [
            'unit' => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'service_unit' => $unit->serviceUnit?->name,
            ],
            'counts' => [
                'pegawai' => $employees->count(),
                'tangki_bbm' => $fuelTanks->count(),
                'pelumas' => $lubricants->count(),
                'kwh_meter' => $kwhMeters->count(),
            ],
            'machines' => Machine::query()
                ->where('unit_id', $unit->id)
                ->orderBy('name')
                ->pluck('name')
                ->values()
                ->all(),
            'existing' => [
                'pegawai' => $employees->map(fn (Employee $employee): array => [
                    'nama' => $employee->name,
                    'nip' => $employee->nip ?? '',
                    'jabatan' => $employee->position ?? '',
                    'regu' => $employee->regu ?? '',
                    'leader_shift' => $employee->is_shift_leader ? 'Ya' : 'Tidak',
                    'aktif' => $employee->is_active ? 'Ya' : 'Tidak',
                ])->values()->all(),
                'tangki_bbm' => $fuelTanks->map(fn (FuelTank $tank): array => [
                    'kode' => $tank->code ?? '',
                    'nama' => $tank->name,
                    'jenis_tangki' => $tank->jenis?->label() ?? '',
                    'jenis_bbm' => $tank->bbmType?->code ?? '',
                    'kelompok_bbm' => $tank->fuel_type?->label() ?? '',
                    'kapasitas_liter' => $tank->capacity_liter !== null ? (string) ((float) $tank->capacity_liter) : '',
                    'tangki_harian' => $tank->is_daily_tank ? 'Ya' : 'Tidak',
                    'urutan' => (string) $tank->sort_order,
                    'aktif' => $tank->is_active ? 'Ya' : 'Tidak',
                ])->values()->all(),
                'pelumas' => $lubricants->map(fn (LubricantType $lubricant): array => [
                    'kode' => $lubricant->code ?? '',
                    'nama' => $lubricant->name,
                    'satuan' => $lubricant->unit_of_measure?->label() ?? LubricantUnit::Liter->label(),
                    'urutan' => (string) $lubricant->sort_order,
                    'aktif' => $lubricant->is_active ? 'Ya' : 'Tidak',
                ])->values()->all(),
                'kwh_meter' => $kwhMeters->map(fn (KwhMeter $meter): array => [
                    'nama' => $meter->name,
                    'kategori' => $meter->kategori?->label() ?? '',
                    'nama_mesin' => $meter->machine?->name ?? '',
                    'urutan' => (string) $meter->sort_order,
                    'aktif' => $meter->is_active ? 'Ya' : 'Tidak',
                ])->values()->all(),
            ],
        ];
    }

    /**
     * Validate and normalize parsed workbook sheets against the target unit
     * without writing anything to the database.
     *
     * @param  array<string, list<array<string, mixed>>>  $sheets
     * @return array<string, mixed>
     */
    public function preview(Unit $unit, array $sheets): array
    {
        $analysis = $this->analyze($unit, $sheets);

        return [
            'can_import' => $analysis['can_import'],
            'total_incoming' => $analysis['total_incoming'],
            'has_existing_conflicts' => $analysis['has_existing_conflicts'],
            'sheets' => $analysis['sheets'],
            'errors' => $analysis['errors'],
            'preview' => $analysis['preview'],
        ];
    }

    /**
     * Validate and apply parsed workbook sheets to the target unit inside one
     * database transaction. Empty sheets never modify or delete existing rows.
     *
     * @param  array<string, list<array<string, mixed>>>  $sheets
     * @return array<string, mixed>
     */
    public function execute(Unit $unit, array $sheets, string $mode): array
    {
        if (! in_array($mode, [self::MODE_MERGE, self::MODE_REPLACE], true)) {
            throw ValidationException::withMessages(['mode' => ['Mode import tidak valid.']]);
        }

        $analysis = $this->analyze($unit, $sheets);

        if (! $analysis['can_import']) {
            $firstError = $analysis['errors'][0]['message'] ?? 'Tidak ada data valid untuk diimpor.';
            throw ValidationException::withMessages(['sheets' => [$firstError]]);
        }

        $results = DB::transaction(function () use ($unit, $mode, $analysis): array {
            $normalized = $analysis['normalized'];
            $out = [];

            foreach (self::SHEET_KEYS as $key) {
                $rows = $normalized[$key];
                if ($rows === []) {
                    $out[$key] = ['deleted' => 0, 'created' => 0, 'updated' => 0, 'skipped' => true];

                    continue;
                }

                $out[$key] = match ($key) {
                    'pegawai' => $this->importEmployees($unit, $rows, $mode),
                    'tangki_bbm' => $this->importFuelTanks($unit, $rows, $mode),
                    'pelumas' => $this->importLubricants($unit, $rows, $mode),
                    'kwh_meter' => $this->importKwhMeters($unit, $rows, $mode),
                };
            }

            return $out;
        });

        return [
            'message' => "Master data unit {$unit->name} berhasil diimpor.",
            'mode' => $mode,
            'results' => $results,
            'snapshot' => $this->unitSnapshot($unit),
        ];
    }

    /**
     * Full validation + normalization pass used by both preview() and execute().
     *
     * @param  array<string, list<array<string, mixed>>>  $sheets
     * @return array<string, mixed>
     */
    private function analyze(Unit $unit, array $sheets): array
    {
        $errors = [];

        $rawPegawai = array_values($sheets['pegawai'] ?? []);
        $rawTangki = array_values($sheets['tangki_bbm'] ?? []);
        $rawPelumas = array_values($sheets['pelumas'] ?? []);
        $rawKwh = array_values($sheets['kwh_meter'] ?? []);

        [$pegawaiRows, $pegawaiPreview, $pegawaiErrors] = $this->validateEmployees($unit, $rawPegawai);
        [$tangkiRows, $tangkiPreview, $tangkiErrors] = $this->validateFuelTanks($rawTangki);
        [$pelumasRows, $pelumasPreview, $pelumasErrors] = $this->validateLubricants($rawPelumas);
        [$kwhRows, $kwhPreview, $kwhErrors] = $this->validateKwhMeters($unit, $rawKwh);

        $errors = [...$pegawaiErrors, ...$tangkiErrors, ...$pelumasErrors, ...$kwhErrors];

        $existingCounts = [
            'pegawai' => Employee::query()->where('unit_id', $unit->id)->count(),
            'tangki_bbm' => FuelTank::query()->where('unit_id', $unit->id)->count(),
            'pelumas' => LubricantType::query()->where('unit_id', $unit->id)->count(),
            'kwh_meter' => KwhMeter::query()->where('unit_id', $unit->id)->count(),
        ];

        $incomingCounts = [
            'pegawai' => count($rawPegawai),
            'tangki_bbm' => count($rawTangki),
            'pelumas' => count($rawPelumas),
            'kwh_meter' => count($rawKwh),
        ];

        $sheetErrorCounts = [
            'pegawai' => count($pegawaiErrors),
            'tangki_bbm' => count($tangkiErrors),
            'pelumas' => count($pelumasErrors),
            'kwh_meter' => count($kwhErrors),
        ];

        $tankIds = FuelTank::query()->where('unit_id', $unit->id)->pluck('id');
        $lubricantIds = LubricantType::query()->where('unit_id', $unit->id)->pluck('id');

        $cascadeWarnings = [
            'pegawai' => 0,
            'tangki_bbm' => $tankIds->isEmpty()
                ? 0
                : PhysicalStockTake::query()->whereIn('tank_id', $tankIds)->count(),
            'pelumas' => $lubricantIds->isEmpty()
                ? 0
                : PhysicalStockTake::query()->whereIn('lubricant_type_id', $lubricantIds)->count(),
            'kwh_meter' => 0,
        ];

        $sheetSummaries = [];
        $hasExistingConflicts = false;

        foreach (self::SHEET_KEYS as $key) {
            $incoming = $incomingCounts[$key];
            $existing = $existingCounts[$key];
            $isFilled = $incoming > 0;
            if ($isFilled && $existing > 0) {
                $hasExistingConflicts = true;
            }

            $sheetSummaries[] = [
                'key' => $key,
                'label' => self::LABELS[$key],
                'incoming_count' => $incoming,
                'existing_count' => $existing,
                'has_existing' => $existing > 0,
                'is_filled' => $isFilled,
                'error_count' => $sheetErrorCounts[$key],
                'cascade_warning_count' => $isFilled ? $cascadeWarnings[$key] : 0,
            ];
        }

        $totalIncoming = array_sum($incomingCounts);

        return [
            'can_import' => $errors === [] && $totalIncoming > 0,
            'total_incoming' => $totalIncoming,
            'has_existing_conflicts' => $hasExistingConflicts,
            'sheets' => $sheetSummaries,
            'errors' => $errors,
            'preview' => [
                'pegawai' => $pegawaiPreview,
                'tangki_bbm' => $tangkiPreview,
                'pelumas' => $pelumasPreview,
                'kwh_meter' => $kwhPreview,
            ],
            'normalized' => [
                'pegawai' => $pegawaiRows,
                'tangki_bbm' => $tangkiRows,
                'pelumas' => $pelumasRows,
                'kwh_meter' => $kwhRows,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function validateEmployees(Unit $unit, array $rows): array
    {
        $normalized = [];
        $preview = [];
        $errors = [];

        $seenNips = [];
        $seenSingletonPositions = [];
        $seenShiftLeaders = [];

        $canonicalMap = [];
        foreach (EmployeePosition::cases() as $case) {
            $canonicalMap[mb_strtolower($case->value)] = $case;
        }

        foreach ($rows as $index => $row) {
            $rowNumber = $this->rowNumber($row, $index);
            $name = $this->str($row['nama'] ?? null);
            $nip = $this->nullableStr($row['nip'] ?? null);
            $rawPosition = $this->nullableStr($row['jabatan'] ?? null);
            $rawRegu = $this->nullableStr($row['regu'] ?? null);
            $regu = $rawRegu !== null ? strtoupper($rawRegu) : null;

            [$isLeader, $leaderValid] = $this->parseBoolean($row['leader_shift'] ?? null, false);
            [$isActive, $activeValid] = $this->parseBoolean($row['aktif'] ?? null, true);

            if ($name === '') {
                $errors[] = $this->error('pegawai', $rowNumber, 'Nama Lengkap', 'Nama pegawai wajib diisi.');
            } elseif (mb_strlen($name) > 120) {
                $errors[] = $this->error('pegawai', $rowNumber, 'Nama Lengkap', 'Nama pegawai maksimal 120 karakter.');
            }

            if ($nip !== null) {
                if (mb_strlen($nip) > 64) {
                    $errors[] = $this->error('pegawai', $rowNumber, 'NIP / NID', 'NIP/NID maksimal 64 karakter.');
                } else {
                    $nipKey = mb_strtolower($nip);
                    if (isset($seenNips[$nipKey])) {
                        $errors[] = $this->error('pegawai', $rowNumber, 'NIP / NID', "NIP {$nip} duplikat dengan baris {$seenNips[$nipKey]}.");
                    } else {
                        $seenNips[$nipKey] = $rowNumber;
                    }

                    $otherUnitHolder = Employee::query()
                        ->where('nip', $nip)
                        ->where(function ($query) use ($unit): void {
                            $query->whereNull('unit_id')->orWhere('unit_id', '!=', $unit->id);
                        })
                        ->first();

                    if ($otherUnitHolder !== null) {
                        $errors[] = $this->error('pegawai', $rowNumber, 'NIP / NID', "NIP {$nip} sudah terdaftar pada pegawai {$otherUnitHolder->name} di unit lain.");
                    }
                }
            }

            $position = $rawPosition;
            if ($rawPosition !== null) {
                if (mb_strlen($rawPosition) > 120) {
                    $errors[] = $this->error('pegawai', $rowNumber, 'Jabatan', 'Jabatan maksimal 120 karakter.');
                }

                $canonical = $canonicalMap[mb_strtolower($rawPosition)] ?? null;
                if ($canonical !== null) {
                    $position = $canonical->value;
                    if ($canonical->isServiceUnitLevel()) {
                        $errors[] = $this->error('pegawai', $rowNumber, 'Jabatan', "Jabatan {$canonical->value} adalah jabatan tingkat Unit Layanan (UL), bukan Unit Pembangkit.");
                    } elseif ($isActive) {
                        if (isset($seenSingletonPositions[$canonical->value])) {
                            $errors[] = $this->error('pegawai', $rowNumber, 'Jabatan', "Jabatan {$canonical->value} hanya boleh dipegang satu pegawai aktif per unit (sudah dipakai di baris {$seenSingletonPositions[$canonical->value]}).");
                        } else {
                            $seenSingletonPositions[$canonical->value] = $rowNumber;
                        }
                    }
                }
            }

            if ($regu !== null && ! in_array($regu, AttendanceRoster::REGU, true)) {
                $errors[] = $this->error('pegawai', $rowNumber, 'Regu', "Regu harus A, B, C, atau D (nilai: {$rawRegu}).");
            }

            if (! $leaderValid) {
                $errors[] = $this->error('pegawai', $rowNumber, 'Leader Shift', 'Nilai Leader Shift harus Ya atau Tidak.');
            } elseif ($isLeader) {
                if ($regu === null) {
                    $errors[] = $this->error('pegawai', $rowNumber, 'Leader Shift', 'Leader Shift wajib memiliki Regu (A–D).');
                } elseif ($isActive && in_array($regu, AttendanceRoster::REGU, true)) {
                    if (isset($seenShiftLeaders[$regu])) {
                        $errors[] = $this->error('pegawai', $rowNumber, 'Leader Shift', "Regu {$regu} hanya boleh memiliki 1 Leader Shift aktif (sudah ada di baris {$seenShiftLeaders[$regu]}).");
                    } else {
                        $seenShiftLeaders[$regu] = $rowNumber;
                    }
                }
            }

            if (! $activeValid) {
                $errors[] = $this->error('pegawai', $rowNumber, 'Aktif', 'Status Aktif harus Ya atau Tidak.');
            }

            $normalized[] = [
                'name' => $name,
                'nip' => $nip,
                'position' => $position,
                'regu' => $regu,
                'is_shift_leader' => $regu !== null && $isLeader,
                'is_active' => $isActive,
            ];

            $preview[] = [
                'row_number' => $rowNumber,
                'nama' => $name,
                'nip' => $nip ?? '-',
                'jabatan' => $position ?? '-',
                'regu' => $regu ?? '-',
                'leader_shift' => ($regu !== null && $isLeader) ? 'Ya' : 'Tidak',
                'aktif' => $isActive ? 'Ya' : 'Tidak',
            ];
        }

        return [$normalized, $preview, $errors];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function validateFuelTanks(array $rows): array
    {
        $normalized = [];
        $preview = [];
        $errors = [];

        /** @var Collection<string, BbmType> $bbmByCode */
        $bbmByCode = BbmType::query()->get()->keyBy(fn (BbmType $bbm): string => mb_strtolower($bbm->code));
        /** @var Collection<string, BbmType> $bbmByName */
        $bbmByName = BbmType::query()->get()->keyBy(fn (BbmType $bbm): string => mb_strtolower($bbm->name));

        foreach ($rows as $index => $row) {
            $rowNumber = $this->rowNumber($row, $index);
            $code = $this->nullableStr($row['kode'] ?? null);
            $name = $this->str($row['nama'] ?? null);
            $rawJenis = $this->nullableStr($row['jenis_tangki'] ?? null);
            $rawBbm = $this->str($row['jenis_bbm'] ?? null);
            $rawKelompok = $this->str($row['kelompok_bbm'] ?? null);

            [$capacity, $capacityValid] = $this->parseDecimal($row['kapasitas_liter'] ?? null);
            [$isDaily, $dailyValid] = $this->parseBoolean($row['tangki_harian'] ?? null, false);
            [$sortOrder, $sortValid] = $this->parseInteger($row['urutan'] ?? null, $index + 1);
            [$isActive, $activeValid] = $this->parseBoolean($row['aktif'] ?? null, true);

            if ($name === '') {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Nama Tangki', 'Nama tangki wajib diisi.');
            } elseif (mb_strlen($name) > 255) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Nama Tangki', 'Nama tangki maksimal 255 karakter.');
            }

            if ($code !== null && mb_strlen($code) > 255) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Kode Tangki', 'Kode tangki maksimal 255 karakter.');
            }

            $jenis = null;
            if ($rawJenis !== null) {
                $jenis = $this->matchEnum($rawJenis, TankJenis::cases());
                if ($jenis === null) {
                    $errors[] = $this->error('tangki_bbm', $rowNumber, 'Jenis Tangki', "Jenis tangki '{$rawJenis}' tidak valid (pilih Storage, Setlink, Transfer, atau Service).");
                }
            }

            $bbm = $rawBbm !== ''
                ? ($bbmByCode->get(mb_strtolower($rawBbm)) ?? $bbmByName->get(mb_strtolower($rawBbm)))
                : null;
            if ($rawBbm === '') {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Jenis BBM', 'Jenis BBM wajib diisi (mis. HSD, B30, B40, MFO).');
            } elseif ($bbm === null) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Jenis BBM', "Jenis BBM '{$rawBbm}' tidak ditemukan di master Jenis BBM.");
            }

            $fuelGroup = $rawKelompok !== '' ? $this->matchEnum($rawKelompok, TankFuelType::cases()) : null;
            if ($rawKelompok === '') {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Kelompok BBM', 'Kelompok BBM wajib diisi (HSD atau MFO).');
            } elseif ($fuelGroup === null) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Kelompok BBM', "Kelompok BBM '{$rawKelompok}' harus HSD atau MFO.");
            }

            if (! $capacityValid || ($capacity !== null && $capacity < 0)) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Kapasitas (Liter)', 'Kapasitas harus berupa angka >= 0.');
            }

            if (! $dailyValid) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Tangki Harian', 'Tangki Harian harus Ya atau Tidak.');
            }

            if (! $sortValid || $sortOrder < 0) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Urutan', 'Urutan harus berupa bilangan bulat >= 0.');
            }

            if (! $activeValid) {
                $errors[] = $this->error('tangki_bbm', $rowNumber, 'Aktif', 'Status Aktif harus Ya atau Tidak.');
            }

            $normalized[] = [
                'code' => $code,
                'name' => $name,
                'jenis' => $jenis?->value,
                'bbm_type_id' => $bbm?->id,
                'fuel_type' => $fuelGroup?->value ?? TankFuelType::Hsd->value,
                'capacity_liter' => $capacity,
                'is_daily_tank' => $isDaily,
                'sort_order' => $sortOrder,
                'is_active' => $isActive,
            ];

            $preview[] = [
                'row_number' => $rowNumber,
                'kode' => $code ?? '-',
                'nama' => $name,
                'jenis_tangki' => $jenis instanceof TankJenis ? $jenis->label() : '-',
                'jenis_bbm' => $bbm?->code ?? $rawBbm,
                'kelompok_bbm' => $fuelGroup instanceof TankFuelType ? $fuelGroup->label() : $rawKelompok,
                'kapasitas_liter' => $capacity !== null ? (string) $capacity : '-',
                'tangki_harian' => $isDaily ? 'Ya' : 'Tidak',
                'urutan' => (string) $sortOrder,
                'aktif' => $isActive ? 'Ya' : 'Tidak',
            ];
        }

        return [$normalized, $preview, $errors];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function validateLubricants(array $rows): array
    {
        $normalized = [];
        $preview = [];
        $errors = [];
        $seenNames = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $this->rowNumber($row, $index);
            $code = $this->nullableStr($row['kode'] ?? null);
            $name = $this->str($row['nama'] ?? null);
            $rawSatuan = $this->str($row['satuan'] ?? null);

            [$sortOrder, $sortValid] = $this->parseInteger($row['urutan'] ?? null, $index + 1);
            [$isActive, $activeValid] = $this->parseBoolean($row['aktif'] ?? null, true);

            if ($name === '') {
                $errors[] = $this->error('pelumas', $rowNumber, 'Nama Pelumas', 'Nama pelumas wajib diisi.');
            } elseif (mb_strlen($name) > 255) {
                $errors[] = $this->error('pelumas', $rowNumber, 'Nama Pelumas', 'Nama pelumas maksimal 255 karakter.');
            } else {
                $nameKey = mb_strtolower($name);
                if (isset($seenNames[$nameKey])) {
                    $errors[] = $this->error('pelumas', $rowNumber, 'Nama Pelumas', "Nama pelumas '{$name}' duplikat dengan baris {$seenNames[$nameKey]}.");
                } else {
                    $seenNames[$nameKey] = $rowNumber;
                }
            }

            if ($code !== null && mb_strlen($code) > 255) {
                $errors[] = $this->error('pelumas', $rowNumber, 'Kode Pelumas', 'Kode pelumas maksimal 255 karakter.');
            }

            $satuan = $rawSatuan !== '' ? $this->matchEnum($rawSatuan, LubricantUnit::cases()) : null;
            if ($rawSatuan === '') {
                $errors[] = $this->error('pelumas', $rowNumber, 'Satuan', 'Satuan pelumas wajib diisi (Liter, Drum, atau Kg).');
            } elseif ($satuan === null) {
                $errors[] = $this->error('pelumas', $rowNumber, 'Satuan', "Satuan '{$rawSatuan}' tidak valid (pilih Liter, Drum, atau Kg (Grease)).");
            }

            if (! $sortValid || $sortOrder < 0) {
                $errors[] = $this->error('pelumas', $rowNumber, 'Urutan', 'Urutan harus berupa bilangan bulat >= 0.');
            }

            if (! $activeValid) {
                $errors[] = $this->error('pelumas', $rowNumber, 'Aktif', 'Status Aktif harus Ya atau Tidak.');
            }

            $normalized[] = [
                'code' => $code,
                'name' => $name,
                'unit_of_measure' => $satuan?->value ?? LubricantUnit::Liter->value,
                'sort_order' => $sortOrder,
                'is_active' => $isActive,
            ];

            $preview[] = [
                'row_number' => $rowNumber,
                'kode' => $code ?? '-',
                'nama' => $name,
                'satuan' => $satuan instanceof LubricantUnit ? $satuan->label() : $rawSatuan,
                'urutan' => (string) $sortOrder,
                'aktif' => $isActive ? 'Ya' : 'Tidak',
            ];
        }

        return [$normalized, $preview, $errors];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function validateKwhMeters(Unit $unit, array $rows): array
    {
        $normalized = [];
        $preview = [];
        $errors = [];

        /** @var Collection<string, Machine> $machinesByName */
        $machinesByName = Machine::query()
            ->where('unit_id', $unit->id)
            ->get(['id', 'name'])
            ->keyBy(fn (Machine $machine): string => mb_strtolower($machine->name));

        foreach ($rows as $index => $row) {
            $rowNumber = $this->rowNumber($row, $index);
            $name = $this->str($row['nama'] ?? null);
            $rawKategori = $this->str($row['kategori'] ?? null);
            $rawMachine = $this->nullableStr($row['nama_mesin'] ?? null);

            [$sortOrder, $sortValid] = $this->parseInteger($row['urutan'] ?? null, $index + 1);
            [$isActive, $activeValid] = $this->parseBoolean($row['aktif'] ?? null, true);

            if ($name === '') {
                $errors[] = $this->error('kwh_meter', $rowNumber, 'Nama kWh Meter', 'Nama kWh meter wajib diisi.');
            } elseif (mb_strlen($name) > 255) {
                $errors[] = $this->error('kwh_meter', $rowNumber, 'Nama kWh Meter', 'Nama kWh meter maksimal 255 karakter.');
            }

            $kategori = $rawKategori !== '' ? $this->matchEnum($rawKategori, KwhMeterKategori::cases()) : null;
            if ($rawKategori === '') {
                $errors[] = $this->error('kwh_meter', $rowNumber, 'Kategori', 'Kategori wajib diisi (kWh Produksi, kWh PS, Susut Trafo, atau kWh Netto).');
            } elseif ($kategori === null) {
                $errors[] = $this->error('kwh_meter', $rowNumber, 'Kategori', "Kategori '{$rawKategori}' tidak valid.");
            }

            $machine = null;
            if ($rawMachine !== null) {
                $machine = $machinesByName->get(mb_strtolower($rawMachine));
                if ($machine === null) {
                    $errors[] = $this->error('kwh_meter', $rowNumber, 'Nama Mesin', "Mesin '{$rawMachine}' tidak ditemukan di unit {$unit->name}.");
                }
            }

            if (! $sortValid || $sortOrder < 0) {
                $errors[] = $this->error('kwh_meter', $rowNumber, 'Urutan', 'Urutan harus berupa bilangan bulat >= 0.');
            }

            if (! $activeValid) {
                $errors[] = $this->error('kwh_meter', $rowNumber, 'Aktif', 'Status Aktif harus Ya atau Tidak.');
            }

            $normalized[] = [
                'name' => $name,
                'kategori' => $kategori?->value ?? KwhMeterKategori::Produksi->value,
                'machine_id' => $machine?->id,
                'sort_order' => $sortOrder,
                'is_active' => $isActive,
            ];

            $preview[] = [
                'row_number' => $rowNumber,
                'nama' => $name,
                'kategori' => $kategori instanceof KwhMeterKategori ? $kategori->label() : $rawKategori,
                'nama_mesin' => $machine?->name ?? ($rawMachine ?? '-'),
                'urutan' => (string) $sortOrder,
                'aktif' => $isActive ? 'Ya' : 'Tidak',
            ];
        }

        return [$normalized, $preview, $errors];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{deleted: int, created: int, updated: int, skipped: bool}
     */
    private function importEmployees(Unit $unit, array $rows, string $mode): array
    {
        $existing = Employee::query()->where('unit_id', $unit->id)->get();

        if ($mode === self::MODE_REPLACE) {
            /** @var array<string, array{user_id: int|null, signature_path: string|null}> $byNip */
            $byNip = [];
            /** @var array<string, array{user_id: int|null, signature_path: string|null}> $byPosition */
            $byPosition = [];

            foreach ($existing as $emp) {
                $meta = ['user_id' => $emp->user_id, 'signature_path' => $emp->signature_path];
                if ($emp->nip !== null && $emp->nip !== '') {
                    $byNip[mb_strtolower($emp->nip)] = $meta;
                }
                if ($emp->canonicalPosition() !== null && ($emp->user_id !== null || $emp->signature_path !== null)) {
                    $byPosition[$emp->canonicalPosition()->value] ??= $meta;
                }
            }

            $deleted = Employee::query()->where('unit_id', $unit->id)->delete();
            $usedUserIds = [];
            $created = 0;

            foreach ($rows as $row) {
                $recovered = null;
                if ($row['nip'] !== null) {
                    $recovered = $byNip[mb_strtolower((string) $row['nip'])] ?? null;
                }
                if ($recovered === null && $row['position'] !== null && isset($byPosition[$row['position']])) {
                    $recovered = $byPosition[$row['position']];
                }

                $userId = $recovered['user_id'] ?? null;
                if ($userId !== null && isset($usedUserIds[$userId])) {
                    $userId = null;
                }
                if ($userId !== null) {
                    $usedUserIds[$userId] = true;
                }

                Employee::query()->create([
                    'unit_id' => $unit->id,
                    'service_unit_id' => $unit->service_unit_id,
                    'user_id' => $userId,
                    'signature_path' => $recovered['signature_path'] ?? null,
                    'name' => $row['name'],
                    'nip' => $row['nip'],
                    'position' => $row['position'],
                    'regu' => $row['regu'],
                    'is_shift_leader' => $row['is_shift_leader'],
                    'is_active' => $row['is_active'],
                ]);
                $created++;
            }

            return ['deleted' => $deleted, 'created' => $created, 'updated' => 0, 'skipped' => false];
        }

        $created = 0;
        $updated = 0;
        $matchedIds = [];

        foreach ($rows as $row) {
            $match = $this->findMatchingEmployee($existing, $matchedIds, $row);

            // Prevent unique singleton_key collision if another existing unit employee currently holds this active position.
            if ($row['is_active'] && $row['position'] !== null) {
                $canonical = EmployeePosition::tryFrom((string) $row['position']);
                $targetSingleton = $canonical?->singletonKey($unit->id, $unit->service_unit_id);
                if ($targetSingleton !== null) {
                    Employee::query()
                        ->where('singleton_key', $targetSingleton)
                        ->when($match !== null, fn ($q) => $q->whereKeyNot($match->id))
                        ->get()
                        ->each(function (Employee $holder): void {
                            $holder->update(['is_active' => false]);
                        });
                }
            }

            // Keep at most one active shift leader per (unit, regu).
            if ($row['is_active'] && $row['is_shift_leader'] && $row['regu'] !== null) {
                Employee::query()
                    ->where('unit_id', $unit->id)
                    ->where('regu', $row['regu'])
                    ->where('is_shift_leader', true)
                    ->when($match !== null, fn ($q) => $q->whereKeyNot($match->id))
                    ->update(['is_shift_leader' => false]);
            }

            if ($match !== null) {
                $matchedIds[] = $match->id;
                $match->update([
                    'name' => $row['name'],
                    'nip' => $row['nip'],
                    'position' => $row['position'],
                    'regu' => $row['regu'],
                    'is_shift_leader' => $row['is_shift_leader'],
                    'is_active' => $row['is_active'],
                ]);
                $updated++;
            } else {
                $createdEmployee = Employee::query()->create([
                    'unit_id' => $unit->id,
                    'service_unit_id' => $unit->service_unit_id,
                    'name' => $row['name'],
                    'nip' => $row['nip'],
                    'position' => $row['position'],
                    'regu' => $row['regu'],
                    'is_shift_leader' => $row['is_shift_leader'],
                    'is_active' => $row['is_active'],
                ]);
                $existing->push($createdEmployee);
                $matchedIds[] = $createdEmployee->id;
                $created++;
            }
        }

        return ['deleted' => 0, 'created' => $created, 'updated' => $updated, 'skipped' => false];
    }

    /**
     * @param  Collection<int, Employee>  $existing
     * @param  list<int>  $matchedIds
     * @param  array<string, mixed>  $row
     */
    private function findMatchingEmployee(Collection $existing, array $matchedIds, array $row): ?Employee
    {
        $available = $existing->reject(fn (Employee $emp): bool => in_array($emp->id, $matchedIds, true));

        if ($row['nip'] !== null) {
            $byNip = $available->first(
                fn (Employee $emp): bool => $emp->nip !== null && mb_strtolower($emp->nip) === mb_strtolower((string) $row['nip']),
            );
            if ($byNip !== null) {
                return $byNip;
            }
        }

        if ($row['position'] !== null && EmployeePosition::tryFrom((string) $row['position']) !== null) {
            $byPos = $available->first(
                fn (Employee $emp): bool => $emp->position !== null && mb_strtolower($emp->position) === mb_strtolower((string) $row['position']),
            );
            if ($byPos !== null) {
                return $byPos;
            }
        }

        return $available->first(
            fn (Employee $emp): bool => mb_strtolower($emp->name) === mb_strtolower((string) $row['name']),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{deleted: int, created: int, updated: int, skipped: bool}
     */
    private function importFuelTanks(Unit $unit, array $rows, string $mode): array
    {
        if ($mode === self::MODE_REPLACE) {
            $deleted = FuelTank::query()->where('unit_id', $unit->id)->delete();
            $created = 0;
            foreach ($rows as $row) {
                FuelTank::query()->create(['unit_id' => $unit->id, ...$row]);
                $created++;
            }

            return ['deleted' => $deleted, 'created' => $created, 'updated' => 0, 'skipped' => false];
        }

        $existing = FuelTank::query()->where('unit_id', $unit->id)->get();
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $match = null;
            if ($row['code'] !== null) {
                $match = $existing->first(
                    fn (FuelTank $tank): bool => $tank->code !== null && mb_strtolower($tank->code) === mb_strtolower((string) $row['code']),
                );
            }
            if ($match === null) {
                $match = $existing->first(
                    fn (FuelTank $tank): bool => mb_strtolower($tank->name) === mb_strtolower((string) $row['name']),
                );
            }

            if ($match !== null) {
                $match->update($row);
                $updated++;
            } else {
                $existing->push(FuelTank::query()->create(['unit_id' => $unit->id, ...$row]));
                $created++;
            }
        }

        return ['deleted' => 0, 'created' => $created, 'updated' => $updated, 'skipped' => false];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{deleted: int, created: int, updated: int, skipped: bool}
     */
    private function importLubricants(Unit $unit, array $rows, string $mode): array
    {
        if ($mode === self::MODE_REPLACE) {
            $deleted = LubricantType::query()->where('unit_id', $unit->id)->delete();
            $created = 0;
            foreach ($rows as $row) {
                LubricantType::query()->create(['unit_id' => $unit->id, ...$row]);
                $created++;
            }

            return ['deleted' => $deleted, 'created' => $created, 'updated' => 0, 'skipped' => false];
        }

        $existing = LubricantType::query()->where('unit_id', $unit->id)->get();
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $match = $existing->first(
                fn (LubricantType $lubricant): bool => mb_strtolower($lubricant->name) === mb_strtolower((string) $row['name']),
            );

            if ($match !== null) {
                $match->update($row);
                $updated++;
            } else {
                $existing->push(LubricantType::query()->create(['unit_id' => $unit->id, ...$row]));
                $created++;
            }
        }

        return ['deleted' => 0, 'created' => $created, 'updated' => $updated, 'skipped' => false];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{deleted: int, created: int, updated: int, skipped: bool}
     */
    private function importKwhMeters(Unit $unit, array $rows, string $mode): array
    {
        if ($mode === self::MODE_REPLACE) {
            $deleted = KwhMeter::query()->where('unit_id', $unit->id)->delete();
            $created = 0;
            foreach ($rows as $row) {
                KwhMeter::query()->create(['unit_id' => $unit->id, ...$row]);
                $created++;
            }

            return ['deleted' => $deleted, 'created' => $created, 'updated' => 0, 'skipped' => false];
        }

        $existing = KwhMeter::query()->where('unit_id', $unit->id)->get();
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $match = $existing->first(
                fn (KwhMeter $meter): bool => mb_strtolower($meter->name) === mb_strtolower((string) $row['name'])
                    && $meter->kategori?->value === $row['kategori'],
            );

            if ($match !== null) {
                $match->update($row);
                $updated++;
            } else {
                $existing->push(KwhMeter::query()->create(['unit_id' => $unit->id, ...$row]));
                $created++;
            }
        }

        return ['deleted' => 0, 'created' => $created, 'updated' => $updated, 'skipped' => false];
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  list<T>  $cases
     * @return T|null
     */
    private function matchEnum(string $raw, array $cases): ?\BackedEnum
    {
        $needle = mb_strtolower(trim($raw));
        foreach ($cases as $case) {
            if (mb_strtolower((string) $case->value) === $needle) {
                return $case;
            }
            if (method_exists($case, 'label') && mb_strtolower((string) $case->label()) === $needle) {
                return $case;
            }
        }

        return null;
    }

    /**
     * @return array{0: bool, 1: bool} [parsedValue, isValid]
     */
    private function parseBoolean(mixed $value, bool $default): array
    {
        if ($value === null || $value === '') {
            return [$default, true];
        }
        if (is_bool($value)) {
            return [$value, true];
        }

        $normalized = mb_strtolower(trim((string) $value));
        if ($normalized === '') {
            return [$default, true];
        }
        if (in_array($normalized, ['ya', 'yes', 'y', 'true', '1', 'aktif'], true)) {
            return [true, true];
        }
        if (in_array($normalized, ['tidak', 'no', 'n', 'false', '0', 'nonaktif'], true)) {
            return [false, true];
        }

        return [$default, false];
    }

    /**
     * @return array{0: float|null, 1: bool}
     */
    private function parseDecimal(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [null, true];
        }
        if (is_int($value) || is_float($value)) {
            return [(float) $value, true];
        }

        $str = trim((string) $value);
        if ($str === '') {
            return [null, true];
        }

        // Support plain numbers or single decimal comma (e.g. "3,5" -> "3.5").
        if (str_contains($str, ',') && ! str_contains($str, '.')) {
            $str = str_replace(',', '.', $str);
        }

        if (! is_numeric($str)) {
            return [null, false];
        }

        return [(float) $str, true];
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function parseInteger(mixed $value, int $default): array
    {
        if ($value === null || $value === '') {
            return [$default, true];
        }
        if (is_int($value)) {
            return [$value, true];
        }
        if (is_float($value)) {
            return floor($value) === $value ? [(int) $value, true] : [$default, false];
        }

        $str = trim((string) $value);
        if ($str === '') {
            return [$default, true];
        }
        if (preg_match('/^-?\d+$/', $str) !== 1) {
            return [$default, false];
        }

        return [(int) $str, true];
    }

    private function str(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    private function nullableStr(mixed $value): ?string
    {
        $str = trim((string) ($value ?? ''));

        return $str === '' ? null : $str;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowNumber(array $row, int $index): int
    {
        return isset($row['row_number']) && is_numeric($row['row_number'])
            ? (int) $row['row_number']
            : ($index + 5);
    }

    /**
     * @return array{sheet: string, sheet_label: string, row: int, column: string, message: string}
     */
    private function error(string $sheet, int $row, string $column, string $message): array
    {
        return [
            'sheet' => $sheet,
            'sheet_label' => self::LABELS[$sheet] ?? $sheet,
            'row' => $row,
            'column' => $column,
            'message' => $message,
        ];
    }
}
