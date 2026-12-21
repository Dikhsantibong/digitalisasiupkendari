<?php

namespace App\Services\Broadcast;

use App\Services\Broadcast\Gateways\FonnteGateway;
use App\Services\Broadcast\Gateways\LogGateway;
use App\Services\Broadcast\Gateways\WhatsappGateway;

/**
 * The gateways a message is tried on, in order, from config/wa_broadcast.php:
 * driver "fonnte" = the main number, then the backup number (when its token is
 * set); driver "log" = the log only. Adding a provider = one more driver here.
 */
class BroadcastGateways
{
    public function driver(): string
    {
        return (string) config('wa_broadcast.driver', 'log');
    }

    /**
     * @return list<WhatsappGateway>
     */
    public function chain(): array
    {
        if ($this->driver() !== 'fonnte') {
            return [new LogGateway];
        }

        $gateways = [$this->fonnte('utama')];

        if (filled(config('wa_broadcast.fonnte.backup_token'))) {
            $gateways[] = $this->fonnte('cadangan');
        }

        return $gateways;
    }

    /** The main ("utama") or backup ("cadangan") Fonnte number. */
    public function fonnte(string $which = 'utama'): FonnteGateway
    {
        return new FonnteGateway(
            $which,
            config($which === 'cadangan' ? 'wa_broadcast.fonnte.backup_token' : 'wa_broadcast.fonnte.token'),
            (string) config('wa_broadcast.fonnte.base_url'),
            (int) config('wa_broadcast.fonnte.timeout', 30),
        );
    }

    /**
     * What the admin page shows: driver and, for Fonnte, each number's state.
     *
     * @return array{driver: string, numbers: list<array<string, mixed>>}
     */
    public function status(bool $checkDevices = false): array
    {
        if ($this->driver() !== 'fonnte') {
            return ['driver' => $this->driver(), 'numbers' => []];
        }

        $numbers = [];
        foreach (['utama' => 'wa_broadcast.fonnte.token', 'cadangan' => 'wa_broadcast.fonnte.backup_token'] as $which => $key) {
            $configured = filled(config($key));
            $numbers[] = [
                'label' => $which,
                'configured' => $configured,
                ...($checkDevices && $configured ? $this->fonnte($which)->device(config('wa_broadcast.fonnte.account_token')) : ['connected' => null, 'error' => null]),
            ];
        }

        return ['driver' => 'fonnte', 'numbers' => $numbers];
    }
}
