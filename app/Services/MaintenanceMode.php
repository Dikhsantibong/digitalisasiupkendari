<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * File-backed application maintenance mode managed exclusively by Super Admin.
 * Unlike Artisan's framework-level `down`, this runs inside web middleware so
 * Super Admin accounts always retain full access (including `/login` and
 * `/admin/maintenance`), and other users receive a clean Indonesian 503 page.
 */
class MaintenanceMode
{
    public const DEFAULT_TITLE = 'Sistem Sedang Dalam Pemeliharaan';

    public const DEFAULT_MESSAGE = 'Mohon maaf, aplikasi KIT-SIPP sedang menjalani pemeliharaan rutin untuk peningkatan layanan. Silakan coba beberapa saat lagi.';

    private function path(): string
    {
        if (app()->runningUnitTests()) {
            return storage_path('framework/testing/app-maintenance.json');
        }

        return storage_path('framework/app-maintenance.json');
    }

    public function isEnabled(): bool
    {
        return is_file($this->path());
    }

    /**
     * @return array{
     *     enabled: bool,
     *     title: string,
     *     message: string,
     *     estimated_end: string|null,
     *     enabled_at: string|null,
     *     enabled_by: array{id: int, name: string}|null
     * }
     */
    public function fullState(): array
    {
        $payload = $this->read();

        if ($payload === null) {
            return [
                'enabled' => false,
                'title' => self::DEFAULT_TITLE,
                'message' => self::DEFAULT_MESSAGE,
                'estimated_end' => null,
                'enabled_at' => null,
                'enabled_by' => null,
            ];
        }

        return [
            'enabled' => true,
            'title' => (string) ($payload['title'] ?? self::DEFAULT_TITLE),
            'message' => (string) ($payload['message'] ?? self::DEFAULT_MESSAGE),
            'estimated_end' => $payload['estimated_end'] ?? null,
            'enabled_at' => $payload['enabled_at'] ?? null,
            'enabled_by' => $payload['enabled_by'] ?? null,
        ];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     title?: string,
     *     message?: string,
     *     estimated_end?: string|null,
     *     enabled_at?: string|null
     * }
     */
    public function publicState(): array
    {
        if (! $this->isEnabled()) {
            return ['enabled' => false];
        }

        $state = $this->fullState();

        return [
            'enabled' => true,
            'title' => $state['title'],
            'message' => $state['message'],
            'estimated_end' => $state['estimated_end'],
            'enabled_at' => $state['enabled_at'],
        ];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     title: string,
     *     message: string,
     *     estimated_end: string|null,
     *     enabled_at: string|null,
     *     enabled_by: array{id: int, name: string}|null
     * }
     */
    public function enable(User $actor, ?string $title = null, ?string $message = null, ?string $estimatedEnd = null): array
    {
        $cleanTitle = trim((string) $title);
        $cleanMessage = trim((string) $message);
        $cleanEstimate = trim((string) $estimatedEnd);

        $payload = [
            'title' => $cleanTitle !== '' ? $cleanTitle : self::DEFAULT_TITLE,
            'message' => $cleanMessage !== '' ? $cleanMessage : self::DEFAULT_MESSAGE,
            'estimated_end' => $cleanEstimate !== '' ? $cleanEstimate : null,
            'enabled_at' => Carbon::now('Asia/Makassar')->toIso8601String(),
            'enabled_by' => [
                'id' => $actor->id,
                'name' => $actor->name,
            ],
        ];

        $path = $this->path();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX);

        return $this->fullState();
    }

    public function disable(): void
    {
        $path = $this->path();

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(): ?array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
