<?php

namespace App\Services\Operator;

use App\Models\OperatorMutasi;
use Illuminate\Support\Carbon;

/**
 * Canonical shift windows (WITA / Asia/Makassar) shared by Lembar Mutasi
 * Operator and all synchronized Operasi feeds (Start/Stop Engine, Patrol Check
 * Mesin, Monitoring FLM, and Laporan Kondisi Abnormal & Gangguan):
 *
 * - pagi:  [tanggal 08:00, tanggal 16:00)
 * - sore:  [tanggal 16:00, tanggal 22:00)
 * - malam: [tanggal 22:00, tanggal+1 08:00)
 */
class MutasiShiftWindow
{
    public const TIMEZONE = 'Asia/Makassar';

    /** @var array<string, array{0: int, 1: int}> */
    public const WINDOWS = [
        'pagi' => [8, 16],
        'sore' => [16, 22],
        'malam' => [22, 32],
    ];

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public static function bounds(string $tanggal, string $shift): ?array
    {
        if (! array_key_exists($shift, OperatorMutasi::SHIFTS) || ! isset(self::WINDOWS[$shift])) {
            return null;
        }

        [$fromHour, $toHour] = self::WINDOWS[$shift];
        $day = Carbon::parse($tanggal, self::TIMEZONE)->startOfDay();

        return [$day->copy()->addHours($fromHour), $day->copy()->addHours($toHour)];
    }

    public static function shiftForHour(int $hour): string
    {
        return match (true) {
            $hour >= 8 && $hour < 16 => 'pagi',
            $hour >= 16 && $hour < 22 => 'sore',
            default => 'malam',
        };
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    public static function parseTime(?string $raw): ?array
    {
        $text = trim((string) $raw);
        if ($text === '' || preg_match('/^(\d{1,2})[:.](\d{2})$/', $text, $matches) !== 1) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            return null;
        }

        return [$hour, $minute];
    }

    public static function formatTime(?string $raw): ?string
    {
        $parts = self::parseTime($raw);
        if ($parts === null) {
            return null;
        }

        return sprintf('%02d:%02d', $parts[0], $parts[1]);
    }

    public static function shiftForTime(?string $raw): ?string
    {
        $parts = self::parseTime($raw);

        return $parts === null ? null : self::shiftForHour($parts[0]);
    }

    public static function at(string $date, ?string $rawTime): ?Carbon
    {
        $parts = self::parseTime($rawTime);
        if ($parts === null) {
            return null;
        }

        return Carbon::parse($date, self::TIMEZONE)->startOfDay()->setTime($parts[0], $parts[1]);
    }

    /**
     * Recognize canonical shift period ('pagi'|'sore'|'malam') from text like
     * "Pagi", "Sore · Regu B", or "P"/"S"/"M"; returns null for regu-only labels
     * such as "Shift B" or "Regu A".
     */
    public static function normalizeShiftName(?string $raw): ?string
    {
        $text = strtolower(trim((string) $raw));
        if ($text === '') {
            return null;
        }

        return match (true) {
            str_contains($text, 'pagi') || $text === 'p' => 'pagi',
            str_contains($text, 'sore') || $text === 's' => 'sore',
            str_contains($text, 'malam') || $text === 'm' => 'malam',
            default => null,
        };
    }
}
