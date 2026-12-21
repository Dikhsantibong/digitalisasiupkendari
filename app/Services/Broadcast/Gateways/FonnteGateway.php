<?php

namespace App\Services\Broadcast\Gateways;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fonnte (https://docs.fonnte.com): POST /send with the device token in the
 * Authorization header (no "Bearer"); a group is targeted by its id "…@g.us".
 * connectOnly=true makes Fonnte refuse (status false) while the number is
 * disconnected instead of silently queueing — so a blocked number is noticed
 * and the backup number / manual fallback takes over the same day.
 */
class FonnteGateway implements WhatsappGateway
{
    /** Reasons meaning the number itself cannot send. */
    private const BLOCKED_REASONS = ['token invalid', 'devices must belong', 'disconnect', 'not connect', 'banned', 'logout', 'logged out', 'quota', 'expired', 'unknown user'];

    /** Reasons meaning this message can never be sent. */
    private const PERMANENT_REASONS = ['target invalid', 'input invalid', 'json format invalid', 'url invalid', 'file'];

    public function __construct(
        private readonly string $label,
        private readonly ?string $token,
        private readonly string $baseUrl,
        private readonly int $timeout = 30,
    ) {}

    public function name(): string
    {
        return $this->label;
    }

    public function send(string $destination, string $message): GatewayResult
    {
        if (blank($this->token)) {
            return GatewayResult::blocked("Token Fonnte nomor {$this->label} belum diatur.");
        }

        try {
            $response = $this->client($this->token)->post('/send', [
                'target' => $destination,
                'message' => $message,
                'countryCode' => '62',
                'connectOnly' => 'true',
            ]);
        } catch (ConnectionException $e) {
            return GatewayResult::temporary('Tidak dapat terhubung ke Fonnte: '.$e->getMessage());
        }

        if ($response->serverError() || $response->status() === 429) {
            return GatewayResult::temporary("Fonnte HTTP {$response->status()}.");
        }

        $body = (array) $response->json();
        $status = $body['status'] ?? $body['Status'] ?? false;

        if ($status === true) {
            $id = $body['id'] ?? null;

            return GatewayResult::sent(is_array($id) ? implode(',', $id) : ($id !== null ? (string) $id : null));
        }

        $reason = (string) ($body['reason'] ?? $body['detail'] ?? 'Fonnte menolak pesan (HTTP '.$response->status().').');

        return $this->classify($reason);
    }

    /**
     * WhatsApp groups the number is in: refreshes Fonnte's list first
     * (/fetch-group), then reads it (/get-whatsapp-group).
     *
     * @return list<array{id: string, name: string}>
     */
    public function groups(): array
    {
        if (blank($this->token)) {
            throw new \RuntimeException("Token Fonnte nomor {$this->label} belum diatur.");
        }

        rescue(fn () => $this->client($this->token)->post('/fetch-group'), report: false);
        $body = (array) $this->client($this->token)->post('/get-whatsapp-group')->json();

        if (($body['status'] ?? false) !== true) {
            throw new \RuntimeException((string) ($body['detail'] ?? $body['reason'] ?? 'Gagal mengambil daftar grup.'));
        }

        return collect($body['data'] ?? [])
            ->map(fn (array $group): array => ['id' => (string) ($group['id'] ?? ''), 'name' => (string) ($group['name'] ?? '')])
            ->filter(fn (array $group): bool => $group['id'] !== '')
            ->values()
            ->all();
    }

    /**
     * Status of this number from the account's device list (/get-devices needs the ACCOUNT token).
     *
     * @return array{connected: bool|null, number: string|null, quota: string|null, expired: string|null, package: string|null, error: string|null}
     */
    public function device(?string $accountToken): array
    {
        $empty = ['connected' => null, 'number' => null, 'quota' => null, 'expired' => null, 'package' => null, 'error' => null];

        if (blank($this->token)) {
            return [...$empty, 'error' => 'Token belum diatur.'];
        }

        if (blank($accountToken)) {
            return [...$empty, 'error' => 'FONNTE_ACCOUNT_TOKEN belum diatur, status nomor tidak dapat dibaca.'];
        }

        try {
            $body = (array) $this->client($accountToken)->post('/get-devices')->json();
        } catch (Throwable $e) {
            return [...$empty, 'error' => 'Tidak dapat terhubung ke Fonnte.'];
        }

        if (($body['status'] ?? false) !== true) {
            return [...$empty, 'error' => (string) ($body['reason'] ?? $body['detail'] ?? 'Gagal membaca status nomor.')];
        }

        $device = collect($body['data'] ?? [])->first(fn (array $d): bool => ($d['token'] ?? null) === $this->token);

        if ($device === null) {
            return [...$empty, 'error' => 'Nomor dengan token ini tidak ada di akun Fonnte.'];
        }

        $expired = $device['expired'] ?? null;

        return [
            'connected' => Str::lower((string) ($device['status'] ?? '')) === 'connect',
            'number' => isset($device['device']) ? (string) $device['device'] : null,
            'quota' => isset($device['quota']) ? (string) $device['quota'] : null,
            'expired' => is_numeric($expired) ? now()->setTimestamp((int) $expired)->timezone(config('wa_broadcast.timezone'))->format('d/m/Y') : null,
            'package' => isset($device['package']) ? (string) $device['package'] : null,
            'error' => null,
        ];
    }

    private function classify(string $reason): GatewayResult
    {
        $lower = Str::lower($reason);

        if (Str::contains($lower, self::PERMANENT_REASONS)) {
            return GatewayResult::permanent($reason);
        }

        if (Str::contains($lower, self::BLOCKED_REASONS)) {
            return GatewayResult::blocked($reason);
        }

        return GatewayResult::temporary($reason);
    }

    private function client(string $token): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['Authorization' => $token])
            ->acceptJson()
            ->asForm()
            ->timeout($this->timeout);
    }
}
