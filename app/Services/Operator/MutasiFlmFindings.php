<?php

namespace App\Services\Operator;

use App\Models\OperasiFlmMonitoring;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Monitoring FLM findings synchronized to a Lembar Mutasi Operator shift window
 * (pagi 08–16, sore 16–22, malam 22–08 the next day, WITA).
 */
class MutasiFlmFindings
{
    /**
     * @return list<array{
     *     id: int,
     *     jam: string,
     *     mesin: string,
     *     masalah: string,
     *     tindakan: list<string>,
     *     kondisi_akhir: string,
     *     catatan: string,
     *     status: string,
     *     kategori: string,
     *     from_patrol: bool,
     *     reporter_name: string,
     *     reporter_shift: string,
     * }>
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

        $records = OperasiFlmMonitoring::query()
            ->where('unit_id', $unitId)
            ->where(function ($q) use ($dayStr, $toStr, $from, $to): void {
                $q->where(fn ($sub) => $sub->whereDate('tanggal', '>=', $dayStr)->whereDate('tanggal', '<=', $toStr))
                    ->orWhere(fn ($sub) => $sub->whereNull('tanggal')->whereBetween('reported_at', [$from->copy()->utc(), $to->copy()->utc()]));
            })
            ->orderBy('no_urut')
            ->orderBy('id')
            ->get();

        $results = [];

        foreach ($records as $row) {
            $sortAt = $this->matchedTimestamp($row, $tanggal, $shift, $from, $to);
            if ($sortAt === null) {
                continue;
            }

            $repWita = $row->reported_at?->copy()->timezone(MutasiShiftWindow::TIMEZONE);
            $jamFormatted = MutasiShiftWindow::formatTime($row->jam)
                ?? (($repWita !== null && ($row->tanggal === null || $repWita->toDateString() === $row->tanggal->toDateString()))
                    ? $repWita->format('H:i')
                    : '');

            $tindakan = collect((array) ($row->kondisi_awal ?? []))
                ->map(fn (mixed $key): string => OperasiFlmMonitoring::KONDISI_AWAL[(string) $key] ?? (string) $key)
                ->filter(fn (string $label): bool => $label !== '')
                ->values()
                ->all();

            $results[] = [
                'at' => $sortAt,
                'no_urut' => (int) $row->no_urut,
                'id' => (int) $row->id,
                'jam' => $jamFormatted,
                'mesin' => (string) ($row->mesin ?? ''),
                'masalah' => (string) ($row->masalah ?? ''),
                'tindakan' => $tindakan,
                'kondisi_akhir' => (string) ($row->kondisi_akhir ?? ''),
                'catatan' => (string) ($row->catatan ?? ''),
                'status' => (string) $row->status,
                'kategori' => (string) ($row->kategori ?? OperasiFlmMonitoring::KATEGORI_RUTIN),
                'from_patrol' => $row->source_key !== null,
                'reporter_name' => (string) ($row->reporter_name ?? ''),
                'reporter_shift' => (string) ($row->reporter_shift ?? ''),
            ];
        }

        usort($results, fn (array $a, array $b): int => ($a['at'] <=> $b['at'])
            ?: ($a['no_urut'] <=> $b['no_urut'])
            ?: ($a['id'] <=> $b['id']));

        return array_map(function (array $item): array {
            unset($item['at'], $item['no_urut']);

            return $item;
        }, $results);
    }

    private function matchedTimestamp(
        OperasiFlmMonitoring $row,
        string $tanggal,
        string $shift,
        CarbonInterface $from,
        CarbonInterface $to,
    ): ?CarbonInterface {
        $rowDate = $row->tanggal?->toDateString();

        if ($rowDate !== null) {
            $at = MutasiShiftWindow::at($rowDate, $row->jam);
            if ($at !== null) {
                return ($at->greaterThanOrEqualTo($from) && $at->lessThan($to)) ? $at : null;
            }
        }

        $repWita = $row->reported_at?->copy()->timezone(MutasiShiftWindow::TIMEZONE);
        $rowShift = MutasiShiftWindow::normalizeShiftName($row->reporter_shift);

        if ($rowShift !== null) {
            if ($rowDate !== null) {
                if ($rowShift === 'malam') {
                    $mutasiDate = ($repWita !== null && $repWita->toDateString() === $rowDate && $repWita->hour < 8)
                        ? $row->tanggal->copy()->subDay()->toDateString()
                        : $rowDate;

                    if ($shift !== 'malam' || $mutasiDate !== $tanggal) {
                        return null;
                    }
                } elseif ($rowDate !== $tanggal || $rowShift !== $shift) {
                    return null;
                }

                return ($repWita !== null && $repWita->greaterThanOrEqualTo($from) && $repWita->lessThan($to))
                    ? $repWita
                    : $from->copy();
            }

            if ($repWita !== null && $repWita->greaterThanOrEqualTo($from) && $repWita->lessThan($to)) {
                return $repWita;
            }

            return null;
        }

        if ($repWita !== null) {
            if ($rowDate === null || $repWita->toDateString() === $rowDate) {
                return ($repWita->greaterThanOrEqualTo($from) && $repWita->lessThan($to)) ? $repWita : null;
            }

            return ($rowDate === $tanggal && $shift === 'pagi') ? $from->copy() : null;
        }

        return ($rowDate === $tanggal && $shift === 'pagi') ? $from->copy() : null;
    }
}
