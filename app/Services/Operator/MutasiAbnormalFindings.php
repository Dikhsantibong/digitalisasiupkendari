<?php

namespace App\Services\Operator;

use App\Models\KondisiAbnormal;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Laporan Kondisi Abnormal & Gangguan Pembangkit entries synchronized to a
 * Lembar Mutasi Operator shift window (pagi 08–16, sore 16–22, malam 22–08
 * the next day, WITA).
 */
class MutasiAbnormalFindings
{
    /**
     * @return list<array{
     *     id: int,
     *     jenis: 'abnormal'|'gangguan',
     *     jam: string,
     *     mesin: string,
     *     peralatan: string,
     *     uraian_kondisi: string,
     *     parameter_terkait: string,
     *     durasi: float,
     *     tindak_pendek: list<string>,
     *     tl_pendek_keterangan: string,
     *     from_patrol: bool,
     *     pelapor: string,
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
        $fromDateStr = $day->copy()->subDay()->toDateString();
        $toDateStr = $to->toDateString();

        $records = KondisiAbnormal::query()
            ->with(['machine:id,name', 'inputUser:id,name'])
            ->where('unit_id', $unitId)
            ->whereDate('tanggal', '>=', $fromDateStr)
            ->whereDate('tanggal', '<=', $toDateStr)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $results = [];

        foreach ($records as $record) {
            $sortAt = $this->matchedTimestamp($record, $tanggal, $shift, $from, $to);
            if ($sortAt === null) {
                continue;
            }

            $startHm = MutasiShiftWindow::formatTime($record->jam_mulai);
            $endHm = MutasiShiftWindow::formatTime($record->jam_selesai);
            $eventHm = MutasiShiftWindow::formatTime($record->jam_kejadian);

            $jamDisplay = match (true) {
                $startHm !== null && $endHm !== null => "{$startHm}–{$endHm}",
                $startHm !== null => $startHm,
                $eventHm !== null => $eventHm,
                default => '',
            };

            $tindakPendek = [];
            foreach (['tl_pendek_sr' => 'SR', 'tl_pendek_flm' => 'FLM', 'tl_pendek_lainnya' => 'Lainnya'] as $col => $label) {
                if ($record->{$col}) {
                    $tindakPendek[] = $label;
                }
            }

            $jenis = (int) $record->is_gangguan === 1 && (int) $record->is_abnormal !== 1 ? 'gangguan' : 'abnormal';

            $results[] = [
                'at' => $sortAt,
                'id' => (int) $record->id,
                'jenis' => $jenis,
                'jam' => $jamDisplay,
                'mesin' => (string) ($record->machine?->name ?? ''),
                'peralatan' => (string) ($record->peralatan ?? ''),
                'uraian_kondisi' => (string) ($record->uraian_kondisi ?? ''),
                'parameter_terkait' => (string) ($record->parameter_terkait ?? ''),
                'durasi' => (float) $record->durasi_abnormal + (float) $record->durasi_gangguan,
                'tindak_pendek' => $tindakPendek,
                'tl_pendek_keterangan' => (string) ($record->tl_pendek_keterangan ?? ''),
                'from_patrol' => $record->source_key !== null,
                'pelapor' => (string) ($record->inputUser?->name ?? ''),
            ];
        }

        usort($results, fn (array $a, array $b): int => ($a['at'] <=> $b['at']) ?: ($a['id'] <=> $b['id']));

        return array_map(function (array $item): array {
            unset($item['at']);

            return $item;
        }, $results);
    }

    private function matchedTimestamp(
        KondisiAbnormal $record,
        string $tanggal,
        string $shift,
        CarbonInterface $from,
        CarbonInterface $to,
    ): ?CarbonInterface {
        $recDate = $record->tanggal?->toDateString();
        if ($recDate === null) {
            return null;
        }

        // 1. Gangguan interval / jam_mulai (+ optional jam_selesai).
        $start = MutasiShiftWindow::at($recDate, $record->jam_mulai);
        if ($start !== null) {
            $end = MutasiShiftWindow::at($recDate, $record->jam_selesai);
            if ($end !== null) {
                if ($end->lessThanOrEqualTo($start)) {
                    $end = $end->addDay();
                }

                return ($start->lessThan($to) && $end->greaterThan($from)) ? $start : null;
            }

            return ($start->greaterThanOrEqualTo($from) && $start->lessThan($to)) ? $start : null;
        }

        // 2. Explicit jam_kejadian.
        $at = MutasiShiftWindow::at($recDate, $record->jam_kejadian);
        if ($at !== null) {
            return ($at->greaterThanOrEqualTo($from) && $at->lessThan($to)) ? $at : null;
        }

        // 3. Explicit shift.
        $recShift = MutasiShiftWindow::normalizeShiftName($record->shift);
        if ($recShift !== null) {
            return ($recDate === $tanggal && $recShift === $shift) ? $from->copy() : null;
        }

        // 4. Legacy fallback: created_at in WITA when created on same logical work date, else Pagi.
        $created = $record->created_at?->copy()->timezone(MutasiShiftWindow::TIMEZONE);
        if (
            $created !== null
            && ($created->toDateString() === $recDate || ($created->hour < 8 && $created->copy()->subDay()->toDateString() === $recDate))
        ) {
            return ($created->greaterThanOrEqualTo($from) && $created->lessThan($to)) ? $created : null;
        }

        return ($recDate === $tanggal && $shift === 'pagi') ? $from->copy() : null;
    }
}
