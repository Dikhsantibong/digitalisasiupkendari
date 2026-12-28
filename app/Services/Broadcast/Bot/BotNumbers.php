<?php

namespace App\Services\Broadcast\Bot;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which account a WhatsApp number belongs to: only the phone in the menu
 * Pengguna, because the number is the key to everything the account may see and
 * only an administrator can change it there. The No. HP in Data Pegawai does not
 * count: a Manager UL edits it and may link the pegawai to another account of the UL.
 */
class BotNumbers
{
    /**
     * The number as WhatsApp writes it: 0812…, +62 812… and 812… become 62812….
     */
    public static function normalize(?string $number): ?string
    {
        // "62812…:12@s.whatsapp.net" carries the device after the number.
        $digits = (string) preg_replace('/\D+/', '', (string) preg_replace('/[:@].*$/', '', (string) $number));
        $digits = match (true) {
            str_starts_with($digits, '620') => '62'.substr($digits, 3),
            str_starts_with($digits, '0') => '62'.ltrim($digits, '0'),
            str_starts_with($digits, '8') => '62'.$digits,
            default => $digits,
        };

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }

    /**
     * The active accounts with this number. More than one = nobody can tell who
     * is writing, so none of them may be answered. An account whose units are all
     * closed only counts when it is the only one, so that it is told why.
     *
     * @return Collection<int, User>
     */
    public function accounts(string $number): Collection
    {
        $accounts = $this->withPhone()->filter(fn (User $user): bool => self::normalize($user->phone) === $number)->values();
        $open = $accounts->reject(fn (User $user): bool => $user->isLockedOut())->values();

        return $open->isEmpty() ? $accounts : $open;
    }

    /** How many active accounts can use the bot. */
    public function registered(): int
    {
        return $this->withPhone()->filter(fn (User $user): bool => self::normalize($user->phone) !== null && ! $user->isLockedOut())->count();
    }

    /**
     * @return Collection<int, User>
     */
    private function withPhone(): Collection
    {
        return User::query()->where('is_active', true)->whereNotNull('phone')->get();
    }
}
