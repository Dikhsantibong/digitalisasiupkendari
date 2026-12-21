<?php

namespace App\Services\Broadcast;

use App\Models\Unit;
use Illuminate\Support\Carbon;

/**
 * What a message is composed for: the date of the data and the unit of the
 * destination (null = every active unit).
 */
final readonly class BroadcastContext
{
    public function __construct(
        public Carbon $date,
        public ?Unit $unit = null,
    ) {}
}
