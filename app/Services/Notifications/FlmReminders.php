<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Http\Controllers\Har\FlmOperasiController;
use App\Models\OperasiFlmMonitoring;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Daily reminder of FLM findings still open after a few days (user,
 * 2026-11-24): one per unit per day to the Pemeliharaan accounts that may
 * close them (har.input.write / har.pengusahaan.write) and can access the
 * unit, deduplicated by ReminderSender. The days and the hour come from
 * {@see ReminderSettings}.
 */
class FlmReminders
{
    public function __construct(private readonly ReminderSender $sender, private readonly ReminderSettings $settings) {}

    public function run(Carbon $now): int
    {
        $local = $now->copy()->timezone('Asia/Makassar');
        if (! $this->settings->through(ReminderSettings::FLM, 'bell')
            || $local->format('H:i') < $this->settings->time(ReminderSettings::FLM, 'from_time')) {
            return 0;
        }

        $afterDays = $this->settings->number(ReminderSettings::FLM, 'after_days');

        $overdue = OperasiFlmMonitoring::query()->where('status', 'open')->get()
            ->filter(fn (OperasiFlmMonitoring $r): bool => ($r->openDays($local) ?? 0) >= $afterDays)
            ->groupBy('unit_id');
        if ($overdue->isEmpty()) {
            return 0;
        }

        $users = User::query()->where('is_active', true)->get()
            ->filter(fn (User $user): bool => ! $user->isSuperAdmin() && FlmOperasiController::closes($user));
        $unitNames = Unit::query()->whereIn('id', $overdue->keys())->pluck('name', 'id');
        $sent = 0;

        foreach ($overdue as $unitId => $rows) {
            $oldest = $rows->max(fn (OperasiFlmMonitoring $r): int => (int) $r->openDays($local));
            $list = $rows->take(3)->map(fn (OperasiFlmMonitoring $r): string => trim(($r->mesin ?? '').' — '.($r->masalah ?? ''), ' —'))->implode('; ');
            $reminder = $this->settings->compose(
                ReminderSettings::FLM, 'terbuka',
                ['unit' => $unitNames[$unitId] ?? 'Unit', 'jumlah' => $rows->count(), 'hari' => $oldest, 'daftar' => $list.($rows->count() > 3 ? ' …' : '')],
                NotificationCategory::Pekerjaan,
                'pemeliharaan',
                route('har.flm-operasi.index', ['unit_id' => $unitId], false),
                "flm-open:{$unitId}:{$local->toDateString()}",
                (int) $unitId,
            );

            $sent += $this->sender->sendToAll($users->filter(fn (User $user): bool => $user->canAccessUnit($unitId)), $reminder, fn (User $user): bool => FlmOperasiController::closes($user) && $user->canAccessUnit($unitId));
        }

        return $sent;
    }
}
