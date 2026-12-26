<?php

namespace App\Services\Broadcast;

use App\Enums\BroadcastStatus;
use App\Models\BroadcastLog;
use App\Services\Reports\SectionPdfRenderer;
use App\Support\DetachedArtisan;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Who starts the sending (user, 2026-12-26: in production nothing was ever
 * sent, not even with Kirim sekarang, because everything waited for the cron):
 *
 * - `broadcast:kirim` by the scheduler every minute, the normal way. Each run
 *   leaves a heartbeat, so the page can say whether the cron really runs.
 * - Kirim sekarang / Kirim ulang and an open Riwayat with waiting messages:
 *   right after the response, without the scheduler, in a process of its own
 *   (PHP-FPM cuts long work off); in the web process when that cannot start.
 * - When the heartbeat has stopped, the bell feed that every open page asks for
 *   once a minute also runs what is due (config wa_broadcast.web_fallback). It
 *   needs somebody online, so the cron stays the real solution.
 *
 * One run at a time (a lock), and no run starts a new message after
 * SECONDS_PER_RUN, so a run cut off never blocks the next one for long.
 */
class BroadcastRunner
{
    private const HEARTBEAT = 'broadcast:penjadwal';

    /** At most one start by polling pages per minute. */
    private const TURN = 'broadcast:giliran-web';

    private const TURN_SECONDS = 55;

    private const LOCK = 'broadcast:pengiriman';

    /** Set until the started process has begun. */
    private const STARTING = 'broadcast:proses';

    private const START_WAIT_SECONDS = 12;

    private const MINUTES_PER_PROCESS = 15;

    private const SECONDS_PER_RUN = 50;

    /** The last message of a run may still take this long (two numbers, slow answers). */
    private const LOCK_SECONDS = 180;

    /** No scheduler run for this long = the cron is not running. */
    private const STALE_MINUTES = 5;

    public function __construct(private readonly BroadcastDispatcher $dispatcher) {}

    /**
     * Composes what is due and sends what is waiting; null when another run is
     * still busy after $wait seconds.
     *
     * @return array{queued: int, sent: int, retry: int, manual: int}|null
     */
    public function run(bool $schedules = true, int $wait = 0): ?array
    {
        try {
            return Cache::lock(self::LOCK, self::LOCK_SECONDS)->block($wait, function () use ($schedules): array {
                $now = Carbon::now(config('wa_broadcast.timezone'));

                return [
                    'queued' => $schedules ? $this->dispatcher->queueDue($now)->count() : 0,
                    ...$this->dispatcher->process($now, seconds: self::SECONDS_PER_RUN),
                ];
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /** The process started by startProcess(): goes on until nothing is waiting. */
    public function runStarted(bool $schedules): void
    {
        Cache::forget(self::STARTING);
        $until = now()->addMinutes(self::MINUTES_PER_PROCESS);

        while ($this->run($schedules, wait: self::SECONDS_PER_RUN) !== null && $this->hasWaiting() && now()->lt($until)) {
            sleep(max(1, (int) config('wa_broadcast.delay_seconds', 8)));
        }
    }

    /** The scheduler was here. */
    public function beat(): void
    {
        Cache::put(self::HEARTBEAT, now()->getTimestamp(), now()->addWeek());
    }

    /** Sends the waiting messages once the response is out. */
    public function sendAfterResponse(): void
    {
        Cache::put(self::TURN, true, self::TURN_SECONDS);
        $this->afterResponse(schedules: false);
    }

    /** Goes on with messages that are waiting, e.g. while Riwayat is open. */
    public function continueWaiting(): void
    {
        if ($this->hasWaiting() && Cache::add(self::TURN, true, self::TURN_SECONDS)) {
            $this->afterResponse(schedules: false);
        }
    }

    /** Stands in for the scheduler while its cron does not run, at most once a minute. */
    public function coverForScheduler(): void
    {
        if (! config('wa_broadcast.web_fallback') || $this->schedulerRuns() || ! Cache::add(self::TURN, true, self::TURN_SECONDS)) {
            return;
        }

        $this->afterResponse(schedules: true);
    }

    /**
     * What the admin page shows about the automatic sending.
     *
     * @return array{running: bool, last_run_at: string|null, web_fallback: bool, cron: string}
     */
    public function schedulerStatus(): array
    {
        $last = $this->lastBeat();

        return [
            'running' => $this->schedulerRuns(),
            'last_run_at' => $last?->timezone(config('wa_broadcast.timezone'))->format('d/m/Y H:i'),
            'web_fallback' => (bool) config('wa_broadcast.web_fallback'),
            // The full path of PHP: plain "php" can be another version on shared hosting (production, 2026-12-26).
            // A release folder of a zero-downtime deploy goes away; "current" stays.
            'cron' => '* * * * * '.SectionPdfRenderer::phpBinary().' '.preg_replace('#/releases/[^/]+$#', '/current', base_path()).'/artisan schedule:run >> /dev/null 2>&1',
        ];
    }

    private function hasWaiting(): bool
    {
        return BroadcastLog::query()->where('status', BroadcastStatus::Pending)->exists();
    }

    private function schedulerRuns(): bool
    {
        return $this->lastBeat()?->gt(now()->subMinutes(self::STALE_MINUTES)) ?? false;
    }

    private function lastBeat(): ?Carbon
    {
        $beat = Cache::get(self::HEARTBEAT);

        return is_numeric($beat) ? Carbon::createFromTimestamp((int) $beat) : null;
    }

    private function afterResponse(bool $schedules): void
    {
        defer(function () use ($schedules): void {
            @ignore_user_abort(true);
            @set_time_limit(0);

            if (! $this->startProcess($schedules)) {
                rescue(fn () => $this->run($schedules));
            }
        }, 'broadcast-kirim');
    }

    /** True once a process of its own has taken the sending over. */
    private function startProcess(bool $schedules): bool
    {
        if (! config('wa_broadcast.detached')) {
            return false;
        }

        Cache::put(self::STARTING, true, 60);

        try {
            DetachedArtisan::start('broadcast:kirim', '--dari-web', ...($schedules ? [] : ['--tanpa-jadwal']));
        } catch (Throwable $exception) {
            Cache::forget(self::STARTING);
            Log::warning('Broadcast process could not start; sending in the web process.', ['error' => $exception->getMessage()]);

            return false;
        }

        $deadline = microtime(true) + self::START_WAIT_SECONDS;
        while (microtime(true) < $deadline) {
            if (! Cache::has(self::STARTING)) {
                return true;
            }

            usleep(200_000);
        }

        Log::warning('Broadcast process did not start in time; sending in the web process.');

        return Cache::pull(self::STARTING) === null;
    }
}
