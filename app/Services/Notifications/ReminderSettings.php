<?php

namespace App\Services\Notifications;

use App\Http\Controllers\Operator\LogsheetController;
use App\Models\ReminderSetting;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The switch and the times of every automatic reminder (user, 2026-12-29:
 * "penjadwalan notifikasi bisa di atur"), set on Administrasi → Pengaturan
 * Notifikasi. {@see self::CATALOG} is the only list of them: the page, the
 * validation, the panels (pendingFor) and the pushes (run) all read it. Only
 * what differs from the built-in value is stored.
 *
 * The rules themselves are not settings: when the absen opens and closes, when
 * a logsheet hour locks. The limits below keep a reminder inside them.
 */
#[Scoped]
class ReminderSettings
{
    /** The hours of the once-a-day reminders; not a reminder itself, so it has no switch. */
    public const GENERAL = 'umum';

    public const CHECK_IN = 'absen_masuk';

    public const CHECK_OUT = 'absen_pulang';

    public const TOMORROW = 'shift_besok';

    public const LOGSHEET = 'logsheet';

    public const MUTASI = 'mutasi';

    public const DIGEST = 'ringkasan_jadwal';

    public const DUTY = 'jadwal_tugas';

    public const COORDINATOR = 'jadwal_koordinator';

    public const FLM = 'flm';

    public const REPORT = 'laporan';

    public const PROFILE = 'profil';

    /**
     * Times are HH:MM (WITA), numbers whole.
     *
     * @var array<string, array{
     *     group: string,
     *     label: string,
     *     description: string,
     *     panel: bool,
     *     push: bool,
     *     fields: array<string, array{label: string, unit: string, default: int|string, min: int|string, max: int|string}>,
     * }>
     */
    private const CATALOG = [
        self::GENERAL => [
            'group' => 'Jam pengingat harian',
            'label' => 'Pengingat sekali sehari',
            'description' => 'Untuk ringkasan jadwal, jadwal bulanan yang belum dibuat, dan pengajuan laporan. Akun yang sudah memilih jam sendiri di halaman Notifikasi tetap memakai jam itu.',
            'panel' => false,
            'push' => false,
            'fields' => [
                'digest_time' => ['label' => 'Dikirim mulai pukul', 'unit' => 'WITA', 'default' => User::DEFAULT_DIGEST_TIME, 'min' => '04:00', 'max' => '12:00'],
                'digest_until' => ['label' => 'Tidak dikirim lagi sejak pukul', 'unit' => 'WITA', 'default' => '18:00', 'min' => '13:00', 'max' => '23:00'],
            ],
        ],
        self::CHECK_IN => [
            'group' => 'Absen & shift',
            'label' => 'Absen masuk',
            'description' => 'Pegawai yang dijadwalkan di Jadwal Shift dan belum absen masuk. Setelah shift mulai, panelnya langsung tampil.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_start_minutes' => ['label' => 'Mulai sebelum shift', 'unit' => 'menit', 'default' => 30, 'min' => 5, 'max' => PresenceRecorder::CHECK_IN_BEFORE_MINUTES],
                'late_after_minutes' => ['label' => 'Notifikasi terlambat, setelah shift mulai', 'unit' => 'menit', 'default' => 15, 'min' => 5, 'max' => 120],
            ],
        ],
        self::CHECK_OUT => [
            'group' => 'Absen & shift',
            'label' => 'Absen pulang',
            'description' => 'Pegawai yang sudah absen masuk tetapi belum absen pulang. Setelah shift selesai, panelnya langsung tampil.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'after_end_minutes' => ['label' => 'Notifikasi, setelah shift selesai', 'unit' => 'menit', 'default' => 15, 'min' => 5, 'max' => 120],
            ],
        ],
        self::TOMORROW => [
            'group' => 'Absen & shift',
            'label' => 'Shift besok',
            'description' => 'Pegawai yang masuk kerja besok menurut Jadwal Shift.',
            'panel' => false,
            'push' => true,
            'fields' => [
                'from_time' => ['label' => 'Dikirim mulai pukul', 'unit' => 'WITA', 'default' => '19:00', 'min' => '15:00', 'max' => '23:00'],
            ],
        ],
        self::LOGSHEET => [
            'group' => 'Operator',
            'label' => 'Logsheet per jam',
            'description' => 'Operator yang sedang bertugas, selama jam itu belum diisi dan mesinnya beroperasi.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'late_after_minutes' => ['label' => 'Ditandai terlambat setelah', 'unit' => 'menit', 'default' => 30, 'min' => 5, 'max' => LogsheetController::LOCK_AFTER_MINUTES - 5],
                'closing_within_minutes' => ['label' => 'Peringatan sebelum jam terkunci', 'unit' => 'menit', 'default' => 30, 'min' => 5, 'max' => LogsheetController::LOCK_AFTER_MINUTES - 5],
            ],
        ],
        self::MUTASI => [
            'group' => 'Operator',
            'label' => 'Serah terima Lembar Mutasi',
            'description' => 'Operator di shift itu, sampai Lembar Mutasi diserahkan.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_end_minutes' => ['label' => 'Mulai sebelum shift selesai', 'unit' => 'menit', 'default' => 60, 'min' => 10, 'max' => 240],
                'hours_after_end' => ['label' => 'Berhenti setelah shift selesai', 'unit' => 'jam', 'default' => 2, 'min' => 1, 'max' => 6],
            ],
        ],
        self::DIGEST => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'Ringkasan jadwal hari ini',
            'description' => 'Satu ringkasan per bidang dan unit, untuk akun yang mengisi bidang itu. Sekali sehari.',
            'panel' => false,
            'push' => true,
            'fields' => [],
        ],
        self::DUTY => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'Tugas terjadwal pegawai & regu',
            'description' => 'FLM, patrol, 5S5R, piket on call, dan lainnya; diulang sampai inputannya tersimpan. Daftar tugas di Beranda tetap tampil.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_shift_minutes' => ['label' => 'Mulai sebelum shift', 'unit' => 'menit', 'default' => 30, 'min' => 0, 'max' => 120],
                'repeat_minutes' => ['label' => 'Diulang setiap', 'unit' => 'menit', 'default' => 120, 'min' => 30, 'max' => 720],
                'until_time' => ['label' => 'Pegawai non-shift, sampai pukul', 'unit' => 'WITA', 'default' => '22:00', 'min' => '13:00', 'max' => '23:30'],
            ],
        ],
        self::COORDINATOR => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'Jadwal bulanan belum dibuat',
            'description' => 'Koordinator yang jadwal bulan berjalannya masih kosong. Notifikasi sekali sehari.',
            'panel' => true,
            'push' => true,
            'fields' => [],
        ],
        self::FLM => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'FLM belum ditutup',
            'description' => 'Akun Pemeliharaan yang dapat menutup FLM. Sekali sehari per unit.',
            'panel' => false,
            'push' => true,
            'fields' => [
                'after_days' => ['label' => 'Setelah terbuka selama', 'unit' => 'hari', 'default' => 3, 'min' => 1, 'max' => 30],
                'from_time' => ['label' => 'Dikirim mulai pukul', 'unit' => 'WITA', 'default' => '07:00', 'min' => '05:00', 'max' => '20:00'],
            ],
        ],
        self::REPORT => [
            'group' => 'Laporan & profil',
            'label' => 'Pengajuan laporan akhir bulan',
            'description' => 'Koordinator (Laporan Project) dan Staf (laporan non project) yang laporannya belum diajukan. Notifikasi sekali sehari.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_end_days' => ['label' => 'Mulai sebelum tanggal terakhir', 'unit' => 'hari', 'default' => 0, 'min' => 0, 'max' => 10],
                'grace_days' => ['label' => 'Berlanjut di bulan berikutnya selama', 'unit' => 'hari', 'default' => 5, 'min' => 0, 'max' => 10],
            ],
        ],
        self::PROFILE => [
            'group' => 'Laporan & profil',
            'label' => 'Kelengkapan profil',
            'description' => 'Pegawai yang data profilnya belum lengkap, kecuali Team Leader dan Manager UL.',
            'panel' => true,
            'push' => false,
            'fields' => [],
        ],
    ];

    /** @var array<string, array{active: bool, values: array<string, int|string>}>|null */
    private ?array $stored = null;

    /** Whether the reminder may appear at all: its panel and its push. */
    public function active(string $reminder): bool
    {
        return $reminder === self::GENERAL || ($this->stored()[$reminder]['active'] ?? true);
    }

    public function number(string $reminder, string $field): int
    {
        return (int) $this->value($reminder, $field);
    }

    /** HH:MM (WITA): compares as text with a clock formatted "H:i". */
    public function time(string $reminder, string $field): string
    {
        return (string) $this->value($reminder, $field);
    }

    /**
     * Everything the page shows, in the groups of the catalog.
     *
     * @return list<array{label: string, reminders: list<array{
     *     key: string, label: string, description: string, panel: bool, push: bool, switchable: bool, active: bool,
     *     fields: list<array{key: string, type: 'time'|'number', label: string, unit: string, value: int|string, default: int|string, min: int|string, max: int|string}>,
     * }>}>
     */
    public function groups(): array
    {
        $groups = [];

        foreach (self::CATALOG as $key => $reminder) {
            $groups[$reminder['group']][] = [
                'key' => $key,
                'label' => $reminder['label'],
                'description' => $reminder['description'],
                'panel' => $reminder['panel'],
                'push' => $reminder['push'],
                'switchable' => $key !== self::GENERAL,
                'active' => $this->active($key),
                'fields' => array_map(fn (string $field, array $definition): array => [
                    'key' => $field,
                    'type' => is_string($definition['default']) ? 'time' : 'number',
                    ...$definition,
                    'value' => $this->value($key, $field),
                ], array_keys($reminder['fields']), $reminder['fields']),
            ];
        }

        return array_map(fn (string $label, array $reminders): array => ['label' => $label, 'reminders' => $reminders], array_keys($groups), $groups);
    }

    /**
     * Rules of the whole form: reminders.{reminder}.active and reminders.{reminder}.values.{field}.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $rules = ['reminders' => ['required', 'array:'.implode(',', array_keys(self::CATALOG))]];

        foreach (self::CATALOG as $key => $reminder) {
            $rules["reminders.{$key}.active"] = [$key === self::GENERAL ? 'sometimes' : 'required', 'boolean'];

            foreach ($reminder['fields'] as $field => $definition) {
                $rules["reminders.{$key}.values.{$field}"] = is_string($definition['default'])
                    ? ['bail', 'required', 'date_format:H:i', "after_or_equal:{$definition['min']}", "before_or_equal:{$definition['max']}"]
                    : ['bail', 'required', 'integer', "between:{$definition['min']},{$definition['max']}"];
            }
        }

        return $rules;
    }

    /**
     * What is wrong with a field, in the words of the page.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $messages = [];

        foreach (self::CATALOG as $key => $reminder) {
            foreach ($reminder['fields'] as $field => $definition) {
                $messages["reminders.{$key}.values.{$field}.*"] = is_string($definition['default'])
                    ? "Isi pukul {$definition['min']} sampai {$definition['max']}."
                    : "Isi {$definition['min']} sampai {$definition['max']} {$definition['unit']}.";
            }
        }

        return $messages;
    }

    /**
     * Stores the validated form; a reminder back at its built-in values loses its row.
     *
     * @param  array<string, array{active?: bool, values?: array<string, int|string>}>  $input
     * @return list<string> what changed, for the log ("Logsheet per jam: dinonaktifkan")
     */
    public function save(array $input, User $by): array
    {
        $changes = [];

        DB::transaction(function () use ($input, $by, &$changes): void {
            foreach (self::CATALOG as $key => $reminder) {
                if (! isset($input[$key])) {
                    continue;
                }

                $active = $key === self::GENERAL || (bool) ($input[$key]['active'] ?? true);
                $values = [];
                $texts = $active === $this->active($key) ? [] : [$active ? 'diaktifkan' : 'dinonaktifkan'];

                foreach ($reminder['fields'] as $field => $definition) {
                    $old = $this->value($key, $field);
                    $new = $input[$key]['values'][$field] ?? $old;
                    $new = is_int($definition['default']) ? (int) $new : (string) $new;

                    if ($new !== $definition['default']) {
                        $values[$field] = $new;
                    }

                    if ($new !== $old) {
                        $texts[] = mb_strtolower($definition['label'])." {$old} → {$new} {$definition['unit']}";
                    }
                }

                if ($texts === []) {
                    continue;
                }

                $changes[] = "{$reminder['label']}: ".implode(', ', $texts);

                if ($active && $values === []) {
                    ReminderSetting::query()->where('reminder', $key)->delete();
                } else {
                    ReminderSetting::query()->updateOrCreate(['reminder' => $key], [
                        'is_active' => $active,
                        'values' => $values === [] ? null : $values,
                        'updated_by' => $by->id,
                    ]);
                }
            }
        });

        $this->stored = null;

        return $changes;
    }

    private function value(string $reminder, string $field): int|string
    {
        $definition = self::CATALOG[$reminder]['fields'][$field];
        $stored = $this->stored()[$reminder]['values'][$field] ?? null;

        // A stored value the limits no longer allow counts as not set.
        $allowed = get_debug_type($stored) === get_debug_type($definition['default'])
            && $stored >= $definition['min'] && $stored <= $definition['max'];

        return $allowed ? $stored : $definition['default'];
    }

    /**
     * Read once per request: the panels ask on every page.
     *
     * @return array<string, array{active: bool, values: array<string, int|string>}>
     */
    private function stored(): array
    {
        try {
            return $this->stored ??= ReminderSetting::query()->get(['reminder', 'is_active', 'values'])
                ->mapWithKeys(fn (ReminderSetting $setting): array => [
                    $setting->reminder => ['active' => $setting->is_active, 'values' => $setting->values ?? []],
                ])->all();
        } catch (QueryException) {
            // New code before its migration: every page asks this, so the built-in values keep the app open.
            return $this->stored = [];
        }
    }
}
