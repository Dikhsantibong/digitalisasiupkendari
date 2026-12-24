<?php

namespace App\Services\Operator;

use App\Models\User;
use App\Services\MaintenanceMode;
use Illuminate\Support\Carbon;

/**
 * Mode koreksi of the Logsheet Operator, opened by the Super Admin for every
 * unit at once (user, 2026-12-24): while it is open, operators fill and fix the
 * locked hours of their own unit too, not only the account that opened it.
 *
 * One file, as {@see MaintenanceMode}: it outlives a cache clear and stays open
 * until the Super Admin closes it.
 */
class LogsheetCorrectionMode
{
    public function isOpen(): bool
    {
        return is_file($this->path());
    }

    /**
     * @return array{open: bool, opened_by: string|null, opened_at: string|null} opened_at in WITA, "24/12/2026 15:10"
     */
    public function state(): array
    {
        $payload = $this->isOpen() ? json_decode((string) @file_get_contents($this->path()), true) : null;
        $openedAt = $payload['opened_at'] ?? null;

        return [
            'open' => $this->isOpen(),
            'opened_by' => $payload['opened_by']['name'] ?? null,
            'opened_at' => $openedAt === null ? null : Carbon::parse($openedAt)->timezone(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i'),
        ];
    }

    public function open(User $actor): void
    {
        $directory = dirname($this->path());

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->path(), json_encode([
            'opened_at' => Carbon::now()->toIso8601String(),
            'opened_by' => ['id' => $actor->id, 'name' => $actor->name],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX);
    }

    public function close(): void
    {
        if ($this->isOpen()) {
            @unlink($this->path());
        }
    }

    private function path(): string
    {
        if (app()->runningUnitTests()) {
            return storage_path('framework/testing/logsheet-correction-'.getmypid().'.json');
        }

        return storage_path('framework/logsheet-correction.json');
    }
}
