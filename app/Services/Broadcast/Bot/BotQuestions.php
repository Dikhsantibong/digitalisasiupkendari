<?php

namespace App\Services\Broadcast\Bot;

use App\Models\Unit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Bot WhatsApp, stage 2 (user, 2026-12-28): what a chat asks, also as a free
 * sentence. A command is always read without AI. Only a chat that starts with
 * "bot" and holds no command the parser can read goes to the AI, and only when
 * its key is set; the AI turns it into a {@see BotCommand} and never sees data,
 * so figures and rights stay with {@see BotAnswers}.
 *
 * Without a key, above the daily limit and when the AI fails, the chat gets what
 * the bot without AI answers.
 */
class BotQuestions
{
    private const STATUS = 'bot:ai-status';

    private const DAY_SECONDS = 86400;

    public function __construct(
        private readonly BotCommandParser $parser,
        private readonly BotUnits $units,
        private readonly BotInterpreter $interpreter,
    ) {}

    public function configured(): bool
    {
        return $this->interpreter->configured();
    }

    /** Whether a chat is meant for the bot; every other chat belongs to the person behind the number. */
    public function accepts(string $text): bool
    {
        return $this->parser->parse($text) !== null
            || ($this->configured() && BotCommandParser::question($text) !== null);
    }

    public function command(string $text, Carbon $now): ?BotCommand
    {
        $command = $this->parser->parse($text);
        if ($command !== null && $command->understood && $command->unknown === []) {
            return $command;
        }

        $question = $this->configured() ? BotCommandParser::question($text) : null;
        if ($question === null) {
            return $command;
        }

        // A question longer than a command can be has no answer of its own without the AI.
        return $this->ask($question, $now) ?? $command ?? new BotCommand(BotCommand::MENU, collect(), understood: false);
    }

    /**
     * For the admin page.
     *
     * @return array{configured: bool, working: bool|null, checked_at: string|null, error: string|null, model: string, asked_today: int, daily_limit: int}
     */
    public function status(): array
    {
        $timezone = config('wa_broadcast.timezone');
        $last = $this->configured() ? Cache::get(self::STATUS) : null;

        return [
            'configured' => $this->configured(),
            'working' => $last === null ? null : $last['error'] === null,
            'checked_at' => $last === null ? null : Carbon::createFromTimestamp($last['at'], $timezone)->format('d/m/Y H:i'),
            'error' => $last['error'] ?? null,
            'model' => (string) config('wa_broadcast.bot.ai.model'),
            'asked_today' => (int) RateLimiter::attempts($this->today(Carbon::now($timezone))),
            'daily_limit' => $this->dailyLimit(),
        ];
    }

    private function ask(string $question, Carbon $now): ?BotCommand
    {
        $names = array_values($this->units->units()->map(fn (Unit $unit): string => $unit->name)->all());
        if ($names === [] || RateLimiter::tooManyAttempts($this->today($now), $this->dailyLimit())) {
            return null;
        }
        RateLimiter::hit($this->today($now), self::DAY_SECONDS);

        $error = null;
        $command = null;
        try {
            $command = $this->toCommand($this->interpreter->interpret($question, $names, $now));
        } catch (BotInterpreterException $exception) {
            $error = $exception->getMessage();
        }

        Cache::put(self::STATUS, ['at' => now()->getTimestamp(), 'error' => $error], now()->addWeek());

        return $command;
    }

    /**
     * Whatever the AI names has to exist here. A value that cannot be is never
     * left out quietly: the answer would be about something else than was asked.
     *
     * @param  array<string, mixed>  $reading
     */
    private function toCommand(array $reading): BotCommand
    {
        $intent = $reading['intent'] ?? null;
        if ($intent === BotInterpreter::NOTHING) {
            return new BotCommand(BotCommand::MENU, collect(), understood: false, byAi: true);
        }

        $names = $reading['units'] ?? [];
        $division = $reading['division'] ?? BotInterpreter::NO_DIVISION;
        $units = $this->units->units()->filter(fn (Unit $unit): bool => is_array($names) && in_array($unit->name, $names, true))->values();

        if (! in_array($intent, [BotCommand::DATA, BotCommand::STATUS, BotCommand::WEATHER, BotCommand::LOGSHEET, BotCommand::REPORT], true)
            || ! is_array($names) || $units->count() !== count(array_unique($names, SORT_REGULAR))
            || ! in_array($division, [...BotCommand::DIVISIONS, BotInterpreter::NO_DIVISION], true)) {
            throw $this->unusable();
        }

        $ofReport = $intent === BotCommand::REPORT;
        $ofHour = in_array($intent, [BotCommand::DATA, BotCommand::STATUS], true);

        return new BotCommand(
            $intent,
            $units,
            hour: $ofHour ? $this->number($reading['hour'] ?? null, 0, 24) : null,
            yesterday: $ofHour && ($reading['yesterday'] ?? false) === true,
            division: $ofReport && $division !== BotInterpreter::NO_DIVISION ? $division : null,
            project: $ofReport && ($reading['project'] ?? false) === true,
            month: $ofReport ? $this->number($reading['month'] ?? null, 1, 12) : null,
            year: $ofReport ? $this->number($reading['year'] ?? null, 2000, 2099) : null,
            byAi: true,
        );
    }

    private function number(mixed $value, int $from, int $to): ?int
    {
        if ($value !== null && (! is_int($value) || $value < $from || $value > $to)) {
            throw $this->unusable();
        }

        return $value;
    }

    private function unusable(): BotInterpreterException
    {
        return new BotInterpreterException('AI memberi jawaban yang tidak dikenal aplikasi.');
    }

    private function dailyLimit(): int
    {
        return max(0, (int) config('wa_broadcast.bot.ai.daily_limit'));
    }

    private function today(Carbon $now): string
    {
        return 'bot-ai:'.$now->toDateString();
    }
}
