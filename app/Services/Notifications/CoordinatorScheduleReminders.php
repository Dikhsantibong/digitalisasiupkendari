<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\RoleName;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\SuperAdminOversight;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Mengingatkan akun Koordinator (Operasi, Pemeliharaan, K3, Logistik, PdM)
 * mengenai jadwal bulanan yang belum disusun pada periode berjalan:
 * - banner real-time di setiap halaman melalui {@see self::pendingFor()}
 * - notifikasi lonceng & push harian via scheduler {@see self::run()}
 */
class CoordinatorScheduleReminders
{
    public function __construct(
        private readonly SuperAdminOversight $oversight,
        private readonly ReminderSender $sender,
        private readonly ReminderSettings $settings,
    ) {}

    /**
     * Modul yang jadwal bulanannya menjadi tanggung jawab akun Koordinator ini.
     *
     * @return list<string>
     */
    public static function modulesFor(User $user): array
    {
        if (! $user->is_active || $user->isSuperAdmin() || $user->usesPortal() || $user->isReadOnly()) {
            return [];
        }

        $modules = [];

        if ($user->hasRole(RoleName::KoordinatorOperasi)) {
            $modules['operasi'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorPemeliharaan)) {
            $modules['har'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorK3)) {
            $modules['k3'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorLogistik)) {
            $modules['logistik'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorPdm)) {
            $modules['pdm'] = true;
        }

        if ($modules === []) {
            return [];
        }

        return array_values(array_filter(
            array_keys(ScheduleCatalog::MODULES),
            fn (string $key): bool => isset($modules[$key]),
        ));
    }

    /**
     * Ringkasan jadwal bulanan yang belum diinput Koordinator (null bila sudah lengkap atau bukan Koordinator).
     *
     * @return array{
     *     period_key: string,
     *     period_label: string,
     *     total_missing: int,
     *     title: string,
     *     message: string,
     *     mobile_title: string,
     *     groups: list<array{
     *         unit_id: int,
     *         unit_name: string,
     *         module: string,
     *         module_label: string,
     *         missing_count: int,
     *         total_schedules: int,
     *         missing_schedules: list<array{key: string, label: string, url: string|null}>,
     *     }>,
     * }|null
     */
    public function pendingFor(User $user, CarbonInterface $now): ?array
    {
        $modules = $this->settings->active(ReminderSettings::COORDINATOR) ? self::modulesFor($user) : [];
        if ($modules === []) {
            return null;
        }

        $units = Unit::query()
            ->visibleTo($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($units->isEmpty()) {
            return null;
        }

        $localNow = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);
        $missing = $this->oversight->missingMonthlySchedules($units, $localNow, $modules);
        $items = $missing['items'] ?? [];
        if ($items === []) {
            return null;
        }

        $periodLabel = Indonesian::monthName($localNow->month).' '.$localNow->year;
        $totalMissing = (int) ($missing['summary']['total_missing_schedules'] ?? count($items));
        $unitCount = (int) ($missing['summary']['affected_units'] ?? 1);
        $groups = array_map(fn (array $item): array => [
            'unit_id' => (int) $item['unit_id'],
            'unit_name' => (string) $item['unit_name'],
            'module' => (string) $item['module'],
            'module_label' => (string) $item['module_label'],
            'missing_count' => (int) $item['missing_count'],
            'total_schedules' => (int) $item['total_schedules'],
            'missing_schedules' => $item['missing_schedules'],
        ], $items);

        $sampleNames = [];
        foreach ($groups as $group) {
            foreach ($group['missing_schedules'] as $sched) {
                $sampleNames[$sched['label']] = true;
                if (count($sampleNames) >= 3) {
                    break 2;
                }
            }
        }
        $about = [
            'nama' => $user->name,
            'bidang' => implode(', ', array_unique(array_column($groups, 'module_label'))),
            'unit' => implode(', ', array_unique(array_column($groups, 'unit_name'))),
            'periode' => $periodLabel,
            'jumlah' => $totalMissing,
            'daftar' => implode(', ', array_keys($sampleNames)),
            'rangkuman' => $unitCount > 1
                ? "Ada {$totalMissing} jadwal bulanan yang belum disusun di {$unitCount} unit"
                : "Anda masih memiliki {$totalMissing} jadwal bulanan yang belum diinput",
        ];
        $text = $this->settings->text(ReminderSettings::COORDINATOR, 'panel', $about);

        return [
            'period_key' => $localNow->format('Y-m'),
            'period_label' => $periodLabel,
            'total_missing' => $totalMissing,
            'title' => $text['title'],
            'message' => $text['body'],
            'mobile_title' => $this->settings->text(ReminderSettings::COORDINATOR, 'panel_hp', $about)['title'],
            'groups' => $groups,
        ];
    }

    /**
     * Kirim notifikasi lonceng & push harian kepada akun Koordinator yang jadwalnya masih kosong.
     */
    public function run(Carbon $now): int
    {
        $local = $now->copy()->timezone(PresenceRecorder::TIMEZONE);
        if (! $this->settings->through(ReminderSettings::COORDINATOR, 'bell')
            || $local->format('H:i') >= $this->settings->time(ReminderSettings::GENERAL, 'digest_until')) {
            return 0;
        }

        $clock = $local->format('H:i');
        $dateStr = $local->toDateString();
        $sent = 0;

        $users = User::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $user): bool => self::modulesFor($user) !== []
                && $user->wantsNotification(NotificationCategory::Jadwal)
                && $clock >= $user->digestTime());

        foreach ($users as $user) {
            $pending = $this->pendingFor($user, $local);
            if ($pending === null) {
                continue;
            }

            foreach ($pending['groups'] as $group) {
                $labels = array_column($group['missing_schedules'], 'label');
                $firstUrl = $group['missing_schedules'][0]['url'] ?? null;
                $hubUrl = null;
                if (count($labels) > 1 && isset(ScheduleCatalog::MODULES[$group['module']])) {
                    try {
                        $hubUrl = route(ScheduleCatalog::MODULES[$group['module']][3], [
                            'unit_id' => $group['unit_id'],
                            'month' => $local->month,
                            'year' => $local->year,
                        ], false);
                    } catch (\Throwable) {
                        $hubUrl = $firstUrl;
                    }
                }

                $reminder = $this->settings->compose(
                    ReminderSettings::COORDINATOR, 'harian',
                    [
                        'bidang' => $group['module_label'],
                        'unit' => $group['unit_name'],
                        'periode' => $pending['period_label'],
                        'jumlah' => $group['missing_count'],
                        'daftar' => implode(', ', $labels),
                        'rangkuman' => "Anda masih memiliki {$group['missing_count']} jadwal bulanan yang belum diinput",
                    ],
                    NotificationCategory::Jadwal,
                    $group['module'],
                    $hubUrl ?? $firstUrl,
                    "koordinator-jadwal:{$group['module']}:{$group['unit_id']}:{$dateStr}",
                    $group['unit_id'],
                );

                $sent += $this->sender->send($user, $reminder) ? 1 : 0;
            }
        }

        return $sent;
    }
}
