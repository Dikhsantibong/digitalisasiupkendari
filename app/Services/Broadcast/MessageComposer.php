<?php

namespace App\Services\Broadcast;

use App\Models\BroadcastTemplate;
use App\Services\Broadcast\Blocks\BroadcastBlock;
use App\Services\Broadcast\Blocks\CuacaBlock;
use App\Services\Broadcast\Blocks\DataEngineBlock;
use App\Services\Broadcast\Blocks\StatusMesinBlock;
use App\Support\Indonesian;
use Throwable;

/**
 * Turns a template into the message text for a date and unit:
 * - {tanggal} 20/12/2026, {tanggal_teks} 20 Desember 2026, {tanggal_panjang}
 *   Minggu, 20 Desember 2026, {hari}, {bulan}, {tahun}, {unit}, {jam} (hour of
 *   the data, 14.00), {jam_kirim};
 * - [[blok:key]] → the block's text ({@see BroadcastBlock}). An unknown key is
 *   left visible as "[blok key tidak dikenal]"; a block that fails writes
 *   "(data … gagal dimuat)" instead of stopping the whole message.
 */
class MessageComposer
{
    /** @var list<class-string<BroadcastBlock>> */
    public const BLOCKS = [
        StatusMesinBlock::class,
        DataEngineBlock::class,
        CuacaBlock::class,
    ];

    /**
     * @return array<string, BroadcastBlock>
     */
    public function blocks(): array
    {
        return collect(self::BLOCKS)
            ->map(fn (string $class): BroadcastBlock => app($class))
            ->keyBy(fn (BroadcastBlock $block): string => $block->key())
            ->all();
    }

    /**
     * The placeholders a template can use, for the admin page.
     *
     * @return array<string, string>
     */
    public function placeholders(): array
    {
        return [
            '{tanggal}' => 'Tanggal data, mis. 20/12/2026',
            '{tanggal_teks}' => 'mis. 20 Desember 2026',
            '{tanggal_panjang}' => 'mis. Minggu, 20 Desember 2026',
            '{hari}' => 'Nama hari tanggal data',
            '{bulan}' => 'Nama bulan tanggal data',
            '{tahun}' => 'Tahun tanggal data',
            '{unit}' => 'Nama unit tujuan (atau "Semua Unit")',
            '{jam}' => 'Jam data (WITA), mis. 14.00',
            '{jam_kirim}' => 'Jam pesan disusun (WITA)',
        ];
    }

    public function compose(BroadcastTemplate|string $template, BroadcastContext $context): string
    {
        $body = $template instanceof BroadcastTemplate ? $template->body : $template;
        $date = $context->date;
        $hari = Indonesian::dayName($date);
        $bulan = Indonesian::monthName($date->month);

        $text = strtr($body, [
            '{tanggal}' => $date->format('d/m/Y'),
            '{tanggal_teks}' => "{$date->day} {$bulan} {$date->year}",
            '{tanggal_panjang}' => "{$hari}, {$date->day} {$bulan} {$date->year}",
            '{hari}' => $hari,
            '{bulan}' => $bulan,
            '{tahun}' => (string) $date->year,
            '{unit}' => $context->unit?->name ?? 'Semua Unit',
            '{jam}' => str_replace(':', '.', $context->hour()),
            '{jam_kirim}' => now(config('wa_broadcast.timezone'))->format('H:i'),
        ]);

        $blocks = $this->blocks();

        $text = (string) preg_replace_callback('/\[\[\s*blok\s*:\s*([a-z0-9_]+)\s*\]\]/i', function (array $match) use ($blocks, $context): string {
            $block = $blocks[strtolower($match[1])] ?? null;

            if ($block === null) {
                return "[blok {$match[1]} tidak dikenal]";
            }

            try {
                return trim($block->render($context));
            } catch (Throwable $e) {
                report($e);

                return "(data {$block->label()} gagal dimuat)";
            }
        }, $text);

        return trim((string) preg_replace("/\n{4,}/", "\n\n\n", $text));
    }
}
