<?php

namespace Tests\Concerns;

use App\Models\ReminderSetting;
use App\Services\Notifications\ReminderSettings;

/**
 * Puts an automatic reminder on other values than the built-in ones, as a later
 * request sees it after the Super Admin saved Pengaturan Notifikasi.
 */
trait ChangesReminderSettings
{
    /**
     * @param  array<string, int|string>  $values
     * @param  array{texts?: array<string, array<string, string>>, channels?: array<string, bool>, audience?: array<string, list<int|string>>}  $more
     */
    protected function setReminder(string $reminder, array $values = [], bool $active = true, array $more = []): void
    {
        ReminderSetting::query()->updateOrCreate(['reminder' => $reminder], ['is_active' => $active, 'values' => $values ?: null, ...$more]);
        $this->app->forgetInstance(ReminderSettings::class);
    }
}
