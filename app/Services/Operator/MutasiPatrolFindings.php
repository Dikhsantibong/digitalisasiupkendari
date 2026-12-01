<?php

namespace App\Services\Operator;

use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use Illuminate\Support\Carbon;

/**
 * The abnormal Patrol Check Mesin findings of a Lembar Mutasi shift (pagi
 * 08–16, sore 16–22, malam 22–08 the next day, WITA), combining Checklist
 * entries (`TN`) and Monthly Patrol Check findings (`T`) so the regu hands
 * every abnormality and its follow-up (`FLM` / `CM`) over automatically.
 */
class MutasiPatrolFindings
{
    /**
     * @return list<array{jam: string, mesin: string, peralatan: string, system: string, catatan: string, operator: string, tindak_lanjut: string, source: 'checklist'|'monthly'}>
     */
    public function findings(int $unitId, string $tanggal, string $shift): array
    {
        $bounds = MutasiShiftWindow::bounds($tanggal, $shift);
        if ($bounds === null) {
            return [];
        }

        [$from, $to] = $bounds;
        $day = Carbon::parse($tanggal, MutasiShiftWindow::TIMEZONE)->startOfDay();
        $dayStr = $day->toDateString();
        $toStr = $to->toDateString();

        $findings = [];

        // 1. Checklist format (`OperasiPatrolCheckEntry` with `TN`).
        $entries = OperasiPatrolCheckEntry::query()
            ->with('patrolCheckMesin:id,unit_id,nama_mesin')
            ->whereHas('patrolCheckMesin', fn ($q) => $q->where('unit_id', $unitId))
            ->whereDate('tanggal', '>=', $dayStr)
            ->whereDate('tanggal', '<=', $toStr)
            ->get();

        foreach ($entries as $entry) {
            $entryDate = $entry->tanggal->toDateString();
            $at = MutasiShiftWindow::at($entryDate, $entry->jam);
            $jamFormatted = '';

            if ($at !== null) {
                if ($at->lessThan($from) || $at->greaterThanOrEqualTo($to)) {
                    continue;
                }
                $jamFormatted = $at->format('H:i');
            } else {
                if ($entryDate !== $tanggal || MutasiShiftWindow::normalizeShiftName($entry->shift) !== $shift) {
                    continue;
                }
                $at = $from->copy();
            }

            foreach ((array) $entry->items as $item) {
                if (($item['status'] ?? '') !== 'TN') {
                    continue;
                }

                $findings[] = [
                    'at' => $at,
                    'jam' => $jamFormatted,
                    'mesin' => (string) ($entry->patrolCheckMesin?->nama_mesin ?? ''),
                    'peralatan' => (string) ($item['peralatan'] ?? ''),
                    'system' => (string) ($item['system'] ?? ''),
                    'catatan' => (string) ($item['catatan'] ?? ''),
                    'operator' => (string) $entry->operator_name,
                    'tindak_lanjut' => strtolower(trim((string) ($item['tindak_lanjut'] ?? ''))),
                    'source' => 'checklist',
                ];
            }
        }

        // 2. Monthly format (`OperasiPatrolCheckMesin` with `checks[day] === 'T'`).
        $candidateDates = [$dayStr];
        if ($shift === 'malam' && $toStr !== $dayStr) {
            $candidateDates[] = $toStr;
        }

        $ymPairs = collect($candidateDates)
            ->map(function (string $d): array {
                $c = Carbon::parse($d, MutasiShiftWindow::TIMEZONE);

                return [(int) $c->year, (int) $c->month];
            })
            ->unique(fn (array $pair): string => "{$pair[0]}-{$pair[1]}")
            ->values();

        $monthlyRecords = OperasiPatrolCheckMesin::query()
            ->with('inputUser:id,name')
            ->where('unit_id', $unitId)
            ->where(function ($q) use ($ymPairs): void {
                foreach ($ymPairs as [$y, $m]) {
                    $q->orWhere(fn ($sub) => $sub->where('year', $y)->where('month', $m));
                }
            })
            ->get();

        foreach ($monthlyRecords as $record) {
            $operator = (string) ($record->inputUser?->name ?? 'Operator');

            foreach ((array) $record->items as $item) {
                if (! is_array($item['checks'] ?? null)) {
                    continue;
                }

                $checks = $item['checks'];
                $itemFindings = is_array($item['findings'] ?? null) ? $item['findings'] : [];

                foreach ($candidateDates as $candDate) {
                    $candCarbon = Carbon::parse($candDate, MutasiShiftWindow::TIMEZONE);
                    if ((int) $record->year !== (int) $candCarbon->year || (int) $record->month !== (int) $candCarbon->month) {
                        continue;
                    }

                    $dayKey = (string) $candCarbon->day;
                    if (($checks[$dayKey] ?? '') !== 'T') {
                        continue;
                    }

                    $finding = is_array($itemFindings[$dayKey] ?? null) ? $itemFindings[$dayKey] : [];
                    $findingAt = MutasiShiftWindow::at($candDate, $finding['jam'] ?? null);

                    if ($findingAt !== null) {
                        if ($findingAt->lessThan($from) || $findingAt->greaterThanOrEqualTo($to)) {
                            continue;
                        }
                        $sortAt = $findingAt;
                    } elseif (($fShift = MutasiShiftWindow::normalizeShiftName($finding['shift'] ?? null)) !== null) {
                        if ($candDate !== $tanggal || $fShift !== $shift) {
                            continue;
                        }
                        $sortAt = $from->copy();
                    } else {
                        if ($candDate !== $tanggal) {
                            continue;
                        }
                        $filledShifts = [];
                        foreach (['pagi' => $record->shift_pagi, 'sore' => $record->shift_sore, 'malam' => $record->shift_malam] as $sKey => $map) {
                            if (trim((string) ($map[$dayKey] ?? '')) !== '') {
                                $filledShifts[] = $sKey;
                            }
                        }
                        $inferredShift = count($filledShifts) === 1 ? $filledShifts[0] : 'pagi';
                        if ($shift !== $inferredShift) {
                            continue;
                        }
                        $sortAt = $from->copy();
                    }

                    $findings[] = [
                        'at' => $sortAt,
                        'jam' => MutasiShiftWindow::formatTime($finding['jam'] ?? null) ?? '',
                        'mesin' => (string) $record->nama_mesin,
                        'peralatan' => (string) ($item['peralatan'] ?? ''),
                        'system' => (string) ($item['system'] ?? ''),
                        'catatan' => (string) ($finding['catatan'] ?? ''),
                        'operator' => $operator,
                        'tindak_lanjut' => strtolower(trim((string) ($finding['tindak_lanjut'] ?? ''))),
                        'source' => 'monthly',
                    ];
                }
            }
        }

        usort($findings, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return array_map(function (array $f): array {
            unset($f['at']);

            return $f;
        }, $findings);
    }
}
