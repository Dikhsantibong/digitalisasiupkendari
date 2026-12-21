<?php

namespace App\Services\Broadcast\Blocks;

use App\Services\Broadcast\BroadcastContext;

/**
 * One piece of data a template can place with [[blok:key]] — e.g. the
 * machines' status, gangguan, beban puncak. A new kind of data = a new class
 * listed in MessageComposer::BLOCKS; the templates that don't use it are
 * unaffected. render() returns WhatsApp-formatted text (*bold*, _italic_).
 */
interface BroadcastBlock
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    public function render(BroadcastContext $context): string;
}
