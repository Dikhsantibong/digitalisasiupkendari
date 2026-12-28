<?php

namespace App\Services\Broadcast;

use App\Enums\BroadcastStatus;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Broadcast WhatsApp otomatis (user, 2026-12-21), run by {@see BroadcastRunner}
 * (`broadcast:kirim` every minute, or after a web response) — no queue worker needed:
 *
 * 1. queueDue(): each active schedule due now (its time passed today, on its
 *    weekdays, not yet run today) composes one message per active destination
 *    into broadcast_logs. dedupe_key "jadwal|schedule|target|date" makes a
 *    second run of the same day a no-op. A schedule per unit composes one
 *    message per unit and destination, a schedule per jam one per hour (both
 *    are added to the key). At its image hours the infografis of each unit
 *    follows as a message of its own, behind all the texts: a picture that
 *    fails never holds up or replaces a text.
 * 2. process(): sends the waiting messages, one by one with a pause between
 *    them. Each is tried on the main number, then the backup number when the
 *    main one is blocked. A temporary failure is retried later (5, 15 min);
 *    when nothing can send it, it goes to the manual fallback.
 */
class BroadcastDispatcher
{
    /** A message waiting longer than this is not sent by itself any more. */
    private const STALE_HOURS = 3;

    public function __construct(
        private readonly MessageComposer $composer,
        private readonly BroadcastGateways $gateways,
        private readonly BroadcastFallback $fallback,
        private readonly EngineCard $cards,
        private readonly EngineCardImage $images,
    ) {}

    /**
     * @return Collection<int, BroadcastLog> the messages queued
     */
    public function queueDue(Carbon $now): Collection
    {
        $queued = collect();

        BroadcastSchedule::query()->where('is_active', true)->with(['template', 'targets.unit'])->get()
            ->filter(fn (BroadcastSchedule $schedule): bool => $schedule->isDue($now))
            ->each(function (BroadcastSchedule $schedule) use ($now, $queued): void {
                $queued->push(...$this->queueSchedule($schedule, $now));
                $schedule->update([
                    'last_run_on' => $now->toDateString(),
                    ...($schedule->isHourly() ? ['last_run_hour' => $now->format('Y-m-d H')] : []),
                ]);
            });

        return $queued;
    }

    /**
     * Messages of one schedule for its destinations. $manual (Kirim sekarang)
     * gets its own key, so it does not block the day's automatic run.
     *
     * @return list<BroadcastLog>
     */
    public function queueSchedule(BroadcastSchedule $schedule, Carbon $now, ?User $by = null, bool $manual = false): array
    {
        if (! $schedule->template?->is_active) {
            return [];
        }

        [$date, $slot] = $schedule->isHourly() ? BroadcastContext::lastHour($now) : [$schedule->dataDate($now), null];
        $withImage = $schedule->sendsImage($slot, $manual);
        $logs = [];
        $pictures = [];

        foreach ($schedule->targets->where('is_active', true) as $target) {
            /** @var BroadcastTarget $target */
            foreach ($this->unitsOf($schedule, $target) as $unit) {
                $key = implode('|', array_filter([
                    $manual ? 'manual' : 'jadwal',
                    $schedule->id,
                    $target->id,
                    $date->toDateString(),
                    $slot,
                    $schedule->per_unit ? 'unit-'.$unit?->id : null,
                    $manual ? $now->format('YmdHis') : null,
                ]));

                $about = [
                    'broadcast_schedule_id' => $schedule->id,
                    'broadcast_template_id' => $schedule->broadcast_template_id,
                    'broadcast_target_id' => $target->id,
                    'target_name' => $target->name,
                    'unit_name' => $schedule->per_unit ? $unit?->name : null,
                    'destination' => $target->destination,
                    'data_date' => $date->toDateString(),
                    'data_slot' => $slot,
                    'status' => BroadcastStatus::Pending,
                    'triggered_by' => $by?->id,
                ];
                $logs[] = BroadcastLog::query()->firstOrCreate(['dedupe_key' => $key], [
                    ...$about,
                    'message' => $this->composer->compose($schedule->template, new BroadcastContext($date, $unit, $slot)),
                ]);

                if ($withImage && $unit !== null) {
                    $pictures[] = ["{$key}|gambar", $about, $unit];
                }
            }
        }

        $cards = [];
        foreach ($pictures as [$key, $about, $unit]) {
            $card = $cards[$unit->id] ??= rescue(fn (): array => $this->cards->of($unit, $date, (string) $slot));
            if ($card !== null) {
                $logs[] = BroadcastLog::query()->firstOrCreate(['dedupe_key' => $key], [...$about, 'message' => EngineCard::caption($card), 'card' => $card]);
            }
        }

        return array_values(array_filter($logs, fn (BroadcastLog $log): bool => $log->wasRecentlyCreated));
    }

    /**
     * The units a destination gets a message for: its own unit (null = one
     * message with every unit). On a schedule per unit the units chosen there
     * decide, also for a destination with its own unit (user, 2026-12-26);
     * without a choice a destination for every unit gets one each of all units
     * with an active mesin.
     *
     * @return list<Unit|null>
     */
    private function unitsOf(BroadcastSchedule $schedule, BroadcastTarget $target): array
    {
        $chosen = $schedule->unit_ids ?? [];

        if (! $schedule->per_unit || ($chosen === [] && $target->unit_id !== null)) {
            // A group of a unit whose access is closed gets nothing.
            return $target->unit === null || $target->unit->is_active ? [$target->unit] : [];
        }

        return BroadcastContext::unitsWithData()
            ->when($chosen !== [], fn (Builder $query) => $query->whereIn('id', $chosen))
            ->get()->all();
    }

    /**
     * Sends the messages waiting now, also those that come in meanwhile; no new
     * message is started once $seconds have passed.
     *
     * @return array{sent: int, retry: int, manual: int}
     */
    public function process(Carbon $now, int $limit = 50, ?int $seconds = null): array
    {
        $counts = ['sent' => 0, 'retry' => 0, 'manual' => 0];
        $handedOver = $this->handOverStale($now);
        $counts['manual'] = $handedOver->count();
        $numberBlocked = false;
        $delay = max(0, (int) config('wa_broadcast.delay_seconds', 8));
        $started = hrtime(true);
        $done = [];

        while (count($done) < $limit && ($log = $this->nextWaiting($now, $done)) !== null) {
            if ($done !== [] && $delay > 0) {
                sleep($delay);
            }
            if ($seconds !== null && $done !== [] && (hrtime(true) - $started) / 1e9 >= $seconds) {
                break;
            }
            $done[] = $log->id;

            // Another run may have taken it meanwhile.
            $claimed = DB::table('broadcast_logs')->where('id', $log->id)->where('status', $log->status->value)->where('attempts', $log->attempts)
                ->update(['attempts' => $log->attempts + 1, 'updated_at' => now()]);
            if ($claimed === 0) {
                continue;
            }
            $log->attempts++;

            $outcome = $this->deliver($log, $now);
            $counts[$outcome['status']]++;
            if ($outcome['status'] === 'manual') {
                $handedOver->push($log);
                $numberBlocked = $numberBlocked || $outcome['blocked'];
            }
        }

        $this->fallback->notify($handedOver, $numberBlocked);

        return $counts;
    }

    /**
     * @param  list<int>  $done  already tried in this run
     */
    private function nextWaiting(Carbon $now, array $done): ?BroadcastLog
    {
        return BroadcastLog::query()
            ->whereIn('status', [BroadcastStatus::Pending->value, BroadcastStatus::Retry->value])
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $this->stored($now)))
            ->whereNotIn('id', $done)
            ->orderBy('id')
            ->first();
    }

    /**
     * Messages nobody sent for hours (nothing was running) hold old figures:
     * they are not sent by themselves any more, the admin decides in Riwayat.
     *
     * @return Collection<int, BroadcastLog>
     */
    private function handOverStale(Carbon $now): Collection
    {
        return BroadcastLog::query()
            ->whereIn('status', [BroadcastStatus::Pending->value, BroadcastStatus::Retry->value])
            ->where('updated_at', '<', $this->stored($now->copy()->subHours(self::STALE_HOURS)))
            ->get()
            ->each(fn (BroadcastLog $log) => $this->fallback->handOver($log, 'Tidak terkirim dalam '.self::STALE_HOURS.' jam karena pengiriman otomatis tidak berjalan. Datanya sudah lama; kirim ulang bila masih diperlukan.'))
            ->toBase();
    }

    /**
     * Tries the gateways in order for one message.
     *
     * @return array{status: 'sent'|'retry'|'manual', blocked: bool}
     */
    public function deliver(BroadcastLog $log, Carbon $now): array
    {
        try {
            $image = $log->card === null ? null : $this->images->png($log->card);
        } catch (Throwable $e) {
            report($e);
            $this->fallback->handOver($log, 'Gambar gagal dibuat di server. Pesan teks jam yang sama tetap dikirim.');

            return ['status' => 'manual', 'blocked' => false];
        }

        $errors = [];
        $allBlocked = true;

        foreach ($this->gateways->chain() as $gateway) {
            $result = $gateway->send($log->destination, $log->message, $image);

            if ($result->sent) {
                $log->update([
                    'status' => BroadcastStatus::Sent,
                    'driver' => $this->gateways->driver(),
                    'sent_via' => $gateway->name(),
                    'provider_message_id' => $result->messageId,
                    'error' => $errors === [] ? null : implode(' | ', $errors),
                    'sent_at' => $this->stored($now),
                    'next_attempt_at' => null,
                ]);

                return ['status' => 'sent', 'blocked' => false];
            }

            $errors[] = "[{$gateway->name()}] {$result->error}";

            if ($result->permanent) {
                $this->fallback->handOver($log, implode(' | ', $errors));

                return ['status' => 'manual', 'blocked' => false];
            }

            // Only a blocked number moves on to the next one; a temporary error is retried later.
            if (! $result->blocked) {
                $allBlocked = false;
                break;
            }
        }

        $error = implode(' | ', $errors);

        if ($allBlocked || $log->attempts >= max(1, (int) config('wa_broadcast.max_attempts', 3))) {
            $this->fallback->handOver($log, $error);

            return ['status' => 'manual', 'blocked' => $allBlocked];
        }

        $waits = (array) config('wa_broadcast.retry_minutes', [5, 15]);
        $minutes = (int) ($waits[$log->attempts - 1] ?? end($waits) ?: 15);
        $log->update([
            'status' => BroadcastStatus::Retry,
            'driver' => $this->gateways->driver(),
            'error' => $error,
            'next_attempt_at' => $this->stored($now->copy()->addMinutes($minutes)),
        ]);

        return ['status' => 'retry', 'blocked' => false];
    }

    /** Timestamps are stored in the app timezone (UTC); $now is WITA. */
    private function stored(Carbon $moment): Carbon
    {
        return $moment->copy()->setTimezone(config('app.timezone'));
    }
}
