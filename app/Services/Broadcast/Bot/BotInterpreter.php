<?php

namespace App\Services\Broadcast\Bot;

use Illuminate\Support\Carbon;

/**
 * An AI service that reads what a free sentence asks. It only gets the sentence,
 * the names of the units and the time, and only names one of the requests the
 * application knows; {@see BotQuestions} decides when it is asked and checks
 * every word of its answer.
 *
 * @phpstan-type Reading array{intent?: mixed, units?: mixed, hour?: mixed, yesterday?: mixed, division?: mixed, project?: mixed, month?: mixed, year?: mixed}
 */
interface BotInterpreter
{
    /** The intent of a sentence that asks for something else. */
    public const NOTHING = 'tidak_ada';

    /** What it gives when no divisi was named. */
    public const NO_DIVISION = 'tidak_disebut';

    /** False without an API key: the bot then only knows its commands. */
    public function configured(): bool;

    /**
     * @param  list<string>  $units  names of the units
     * @return Reading
     *
     * @throws BotInterpreterException
     */
    public function interpret(string $question, array $units, Carbon $now): array;
}
