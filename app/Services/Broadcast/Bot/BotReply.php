<?php

namespace App\Services\Broadcast\Bot;

/**
 * What the bot answers: a text, and the report that follows it as a PDF.
 */
final readonly class BotReply
{
    public function __construct(public string $text, public ?BotReport $report = null) {}
}
