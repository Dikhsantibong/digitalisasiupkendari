<?php

namespace App\Services\Broadcast\Gateways;

/**
 * What a gateway answered for one message.
 *
 * - sent: accepted (Fonnte queues it on the number).
 * - blocked: the NUMBER cannot send (disconnected, banned/logged out, token
 *   invalid, quota used up) — try the backup number, warn the admin.
 * - permanent: this MESSAGE will never go (target / input invalid) — no retry.
 * - otherwise a temporary failure (network, server) — try again later.
 */
final readonly class GatewayResult
{
    public function __construct(
        public bool $sent,
        public bool $blocked = false,
        public bool $permanent = false,
        public ?string $messageId = null,
        public ?string $error = null,
    ) {}

    public static function sent(?string $messageId = null): self
    {
        return new self(true, messageId: $messageId);
    }

    public static function blocked(string $error): self
    {
        return new self(false, blocked: true, error: $error);
    }

    public static function permanent(string $error): self
    {
        return new self(false, permanent: true, error: $error);
    }

    public static function temporary(string $error): self
    {
        return new self(false, error: $error);
    }
}
