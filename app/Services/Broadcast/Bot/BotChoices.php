<?php

namespace App\Services\Broadcast\Bot;

use Illuminate\Support\Facades\Cache;

/**
 * Remembers the last numbered menu / disambiguation choices sent to a sender
 * (10-minute TTL, zero migrations) so users can simply reply "1", "2", ...
 * without typing full commands. Bare numbers with no active menu return null
 * so ordinary human chats are never answered or stored.
 */
class BotChoices
{
    private const TTL_SECONDS = 600;

    /**
     * @param  array<int, string>  $choices  1-indexed number => command text
     */
    public function remember(string $sender, array $choices): void
    {
        if ($choices === []) {
            $this->clear($sender);

            return;
        }

        Cache::put($this->key($sender), $choices, self::TTL_SECONDS);
    }

    public function resolve(string $sender, string $text): ?string
    {
        if (preg_match('/^\s*(\d{1,2})\s*$/', $text, $match) !== 1) {
            return null;
        }

        $choices = Cache::get($this->key($sender));
        if (! is_array($choices)) {
            return null;
        }

        $selected = $choices[(int) $match[1]] ?? null;

        return is_string($selected) && $selected !== '' ? $selected : null;
    }

    public function clear(string $sender): void
    {
        Cache::forget($this->key($sender));
    }

    private function key(string $sender): string
    {
        return "bot:choices:{$sender}";
    }
}
