<?php

namespace App\Services\Broadcast\Bot;

use App\Models\Unit;
use Illuminate\Support\Collection;

/**
 * What a chat asks the bot, read by {@see BotCommandParser} or {@see BotQuestions}.
 */
final readonly class BotCommand
{
    public const MENU = 'menu';

    public const DATA = 'data';

    public const STATUS = 'status';

    public const WEATHER = 'cuaca';

    public const LOGSHEET = 'logsheet';

    public const ATTENDANCE = 'absensi';

    public const UNITS = 'unit';

    public const REPORT = 'laporan';

    public const DIVISIONS = ['operasi', 'har', 'k3', 'logistik', 'pdm'];

    /**
     * @param  Collection<int, Unit>  $units  the units the name can mean; empty = none was named
     * @param  list<string>  $unknown  words that name no unit
     * @param  string|null  $division  operasi | har | k3 | logistik | pdm
     * @param  bool  $project  "laporan project …"
     * @param  bool  $understood  false = addressed to the bot, but no command in it: the menu is only a guess
     * @param  bool  $byAi  read from a free sentence by {@see BotQuestions}
     * @param  bool  $pengusahaan  "laporan pengusahaan …" / "laporan non project …"
     */
    public function __construct(
        public string $intent,
        public Collection $units,
        public array $unknown = [],
        public ?int $hour = null,
        public bool $yesterday = false,
        public ?string $division = null,
        public bool $project = false,
        public ?int $month = null,
        public ?int $year = null,
        public bool $lastMonth = false,
        public bool $understood = true,
        public bool $byAi = false,
        public bool $pengusahaan = false,
    ) {}
}
