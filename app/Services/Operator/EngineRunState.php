<?php

namespace App\Services\Operator;

use App\Models\OperatorStartStop;
use Illuminate\Support\Carbon;

/**
 * Whether a machine was running or stopped at a given time, read from Start Stop
 * Engine (operator_start_stops): the last start / stop event at or before that
 * time (user, 2026-12-21 — Kepatuhan must not call an empty logsheet hour
 * "tidak diinput" when the machine was stopped and only its status was not
 * updated). A stop earlier than its start on the same record is the next day
 * (as {@see MutasiStartStop}). No event in the look-back = unknown (null).
 */
class EngineRunState
{
    public const LOOKBACK_DAYS = 45;

    /** @var array<int, list<array{at: Carbon, type: string, label: string}>> engine id → events, oldest first */
    private array $events = [];

    /**
     * @param  list<int>  $engineIds
     */
    public function load(array $engineIds, string $fromDate, string $toDate): void
    {
        $this->events = [];

        if ($engineIds === []) {
            return;
        }

        $records = OperatorStartStop::query()
            ->whereIn('engine_id', $engineIds)
            ->whereDate('tanggal', '>=', Carbon::parse($fromDate)->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->whereDate('tanggal', '<=', Carbon::parse($toDate)->addDay()->toDateString())
            ->get(['id', 'engine_id', 'tanggal', 'start_time', 'stop_time', 'penyebab_stop']);

        foreach ($records as $record) {
            $date = Carbon::parse($record->tanggal->toDateString(), PresenceRecorder::TIMEZONE);
            $start = $this->at($date, $record->start_time);
            $stop = $this->at($date, $record->stop_time);
            if ($start !== null && $stop !== null && $stop->lessThan($start)) {
                $stop = $stop->addDay();
            }

            if ($start !== null) {
                $this->events[(int) $record->engine_id][] = ['at' => $start, 'type' => 'start', 'label' => 'Start '.$start->format('d/m H:i')];
            }
            if ($stop !== null) {
                $cause = OperatorStartStop::PENYEBAB[$record->penyebab_stop] ?? $record->penyebab_stop;
                $this->events[(int) $record->engine_id][] = ['at' => $stop, 'type' => 'stop', 'label' => 'Stop '.$stop->format('d/m H:i').($cause ? " ({$cause})" : '')];
            }
        }

        foreach ($this->events as &$events) {
            usort($events, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        }
    }

    /**
     * "start" (running), "stop" (stopped) or null (no Start Stop record before it).
     */
    public function stateAt(int $engineId, string $date, string $slot): ?string
    {
        return $this->lastEvent($engineId, $date, $slot)['type'] ?? null;
    }

    /**
     * The last Start Stop event at or before the slot, e.g. "Stop 21/12 14:30 (Normal)".
     *
     * @return array{at: Carbon, type: string, label: string}|null
     */
    public function lastEvent(int $engineId, string $date, string $slot): ?array
    {
        $events = $this->events[$engineId] ?? [];
        if ($events === []) {
            return null;
        }

        [$hour, $minute] = array_map('intval', array_pad(explode(':', $slot), 2, 0));
        $moment = Carbon::parse($date, PresenceRecorder::TIMEZONE)->setTime($hour, $minute);

        $last = null;
        foreach ($events as $event) {
            if ($event['at']->greaterThan($moment)) {
                break;
            }
            $last = $event;
        }

        return $last;
    }

    private function at(Carbon $date, ?string $time): ?Carbon
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        [$hour, $minute] = array_map('intval', array_pad(explode(':', $time), 2, 0));

        return $date->copy()->setTime($hour, $minute);
    }
}
