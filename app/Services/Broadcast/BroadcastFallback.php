<?php

namespace App\Services\Broadcast;

use App\Enums\BroadcastStatus;
use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\BroadcastLog;
use App\Models\User;
use App\Notifications\ReminderNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Cadangan terakhir (user, 2026-12-21): when no number could send a message
 * (blocked, disconnected, quota, or out of retries) it is marked "Perlu
 * dikirim manual" with its full text kept, and every account holding
 * broadcast.kelola (and the Super Admin) gets one notification per run —
 * on the bell and pushed to the phone — linking to Riwayat, where the
 * message is one tap to copy and paste into the group.
 */
class BroadcastFallback
{
    public function handOver(BroadcastLog $log, string $reason): void
    {
        $log->update([
            'status' => BroadcastStatus::Manual,
            'error' => $reason,
            'next_attempt_at' => null,
        ]);
    }

    /**
     * @param  Collection<int, BroadcastLog>  $logs  the messages handed over in this run
     */
    public function notify(Collection $logs, bool $numberBlocked): void
    {
        if ($logs->isEmpty()) {
            return;
        }

        $targets = $logs->pluck('target_name')->unique()->take(5)->implode(', ');
        $more = $logs->pluck('target_name')->unique()->count() > 5 ? ' dan lainnya' : '';
        $why = $numberBlocked
            ? 'Nomor WhatsApp broadcast sedang terputus / diblokir / kuota habis.'
            : 'Pengiriman otomatis gagal setelah beberapa kali dicoba.';

        $take = $logs->contains(fn (BroadcastLog $log): bool => $log->card !== null) ? 'Salin pesan atau unduh gambar' : 'Salin pesan';

        $notification = new ReminderNotification(
            NotificationCategory::Laporan,
            'broadcast',
            "Broadcast WhatsApp perlu dikirim manual ({$logs->count()} pesan)",
            "{$why} {$take} untuk {$targets}{$more} dari Riwayat Broadcast lalu tempel di grup.",
            route('admin.broadcast.index', ['tab' => 'riwayat'], absolute: false),
            'broadcast-manual-'.now()->format('YmdHi'),
        );

        foreach ($this->recipients() as $user) {
            $user->notify($notification);
        }
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles
                ->where('name', RoleName::SuperAdmin->value)
                ->orWhereHas('permissions', fn (Builder $permissions) => $permissions->where('name', PermissionName::BroadcastManage->value)))
            ->get();
    }
}
