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
     */
    protected function setReminder(string $reminder, array $values = [], bool $active = true): void
    {
        ReminderSetting::query()->updateOrCreate(['reminder' => $reminder], ['is_active' => $active, 'values' => $values ?: null]);
        $this->app->forgetInstance(ReminderSettings::class);
    }
}
