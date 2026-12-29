<?php

namespace App\Services\Broadcast\Bot;

use Illuminate\Support\Str;

/**
 * Reads a chat as a command, without AI. The number is also used by a person,
 * so everything that is not clearly a command gives null and is never answered:
 * "laporan k3 wuawua november" is one, "laporan k3 sudah saya kirim ya pak" is
 * not. A chat that starts with "bot" (or "/") is always meant for the bot.
 */
class BotCommandParser
{
    private const MAX_LENGTH = 120;

    private const MAX_QUESTION_LENGTH = 300;

    /** How a chat is addressed to the bot. */
    private const ADDRESSED = '#^(?:bot\b|[/!])[\s,:]*#i';

    private const INTENTS = [
        'menu' => BotCommand::MENU, 'bantuan' => BotCommand::MENU, 'help' => BotCommand::MENU, 'perintah' => BotCommand::MENU,
        'data' => BotCommand::DATA, 'engine' => BotCommand::DATA, 'beban' => BotCommand::DATA, 'daya' => BotCommand::DATA,
        'status' => BotCommand::STATUS, 'kondisi' => BotCommand::STATUS, 'gangguan' => BotCommand::STATUS, 'fo' => BotCommand::STATUS,
        'cuaca' => BotCommand::WEATHER,
        'logsheet' => BotCommand::LOGSHEET,
        'absensi' => BotCommand::ATTENDANCE, 'absen' => BotCommand::ATTENDANCE, 'kehadiran' => BotCommand::ATTENDANCE,
        'laporan' => BotCommand::REPORT, 'lap' => BotCommand::REPORT, 'report' => BotCommand::REPORT,
        'project' => BotCommand::REPORT, 'proyek' => BotCommand::REPORT, 'pengusahaan' => BotCommand::REPORT,
    ];

    /** Words around a command that change nothing. */
    private const FILLERS = [
        'tolong', 'minta', 'mohon', 'kirim', 'kirimkan', 'kasih', 'cek', 'lihat', 'coba', 'dong', 'ya', 'yah', 'pak', 'bu', 'bang', 'min', 'admin',
        'saya', 'ke', 'untuk', 'unit', 'pembangkit', 'mesin', 'di', 'dari', 'yang', 'mana', 'siapa', 'belum', 'isi', 'diisi', 'mengisi', 'dan',
        'bulan', 'tahun', 'ini', 'hari', 'sekarang', 'terbaru', 'terakhir', 'pdf', 'ul', 'wita',
    ];

    private const DIVISIONS = [
        'operasi' => 'operasi', 'ops' => 'operasi',
        'har' => 'har', 'pemeliharaan' => 'har', 'harmes' => 'har', 'harlist' => 'har',
        'k3' => 'k3', 'k3l' => 'k3', 'keamanan' => 'k3', 'kam' => 'k3',
        'logistik' => 'logistik', 'gudang' => 'logistik',
        'pdm' => 'pdm', 'cbm' => 'pdm',
    ];

    private const MONTHS = [
        'januari' => 1, 'jan' => 1, 'februari' => 2, 'pebruari' => 2, 'feb' => 2, 'maret' => 3, 'mar' => 3, 'april' => 4, 'apr' => 4, 'mei' => 5,
        'juni' => 6, 'jun' => 6, 'juli' => 7, 'jul' => 7, 'agustus' => 8, 'agu' => 8, 'agt' => 8, 'ags' => 8, 'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'okt' => 10, 'november' => 11, 'nopember' => 11, 'nov' => 11, 'desember' => 12, 'des' => 12,
    ];

    public function __construct(private readonly BotUnits $units) {}

    public function parse(string $text): ?BotCommand
    {
        $text = Str::lower(trim($text));

        // The bot's own answers have several lines: in a chat with oneself they come back here.
        if ($text === '' || mb_strlen($text) > self::MAX_LENGTH || str_contains($text, "\n")) {
            return null;
        }

        $text = (string) preg_replace(self::ADDRESSED, '', $text, 1, $addressed);
        // Normalize "non-project" / "non project" / "non proyek" before tokenization so it maps cleanly to pengusahaan.
        $text = (string) preg_replace('/\bnon[\s-]*pro(?:ject|yek)\b/i', 'pengusahaan', $text);

        if (preg_match('/^(?:daftar|list)\s+unit\b/', $text) === 1) {
            return new BotCommand(BotCommand::UNITS, collect());
        }

        [$text, $hour] = $this->takeHour($text);
        [$text, $month, $year] = $this->takeNumericMonth($text);

        $all = preg_split('/[^a-z0-9]+/', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_diff($all, self::FILLERS));
        [$intent, $words, $project, $pengusahaan] = $this->takeIntent($words);

        if ($intent === null) {
            return $addressed > 0 ? new BotCommand(BotCommand::MENU, collect(), understood: $all === []) : null;
        }

        if ($intent === BotCommand::MENU) {
            return $words === [] || $addressed > 0 ? new BotCommand(BotCommand::MENU, collect()) : null;
        }

        $division = null;
        $lastMonth = false;
        $yesterday = false;
        $names = [];
        foreach ($words as $word) {
            if ($intent === BotCommand::REPORT && isset(self::DIVISIONS[$word])) {
                $division ??= self::DIVISIONS[$word];
            } elseif ($intent === BotCommand::REPORT && in_array($word, ['project', 'proyek'], true)) {
                $project = true;
            } elseif ($intent === BotCommand::REPORT && in_array($word, ['pengusahaan', 'bidang', 'divisi'], true)) {
                $pengusahaan = true;
            } elseif ($intent === BotCommand::REPORT && isset(self::MONTHS[$word])) {
                $month ??= self::MONTHS[$word];
            } elseif ($intent === BotCommand::REPORT && preg_match('/^20\d{2}$/', $word) === 1) {
                $year ??= (int) $word;
            } elseif ($intent === BotCommand::REPORT && in_array($word, ['lalu', 'kemarin'], true)) {
                $lastMonth = true;
            } elseif (in_array($intent, [BotCommand::DATA, BotCommand::STATUS], true) && $word === 'kemarin') {
                $yesterday = true;
            } elseif ($intent === BotCommand::LOGSHEET && in_array($word, ['kosong', 'lengkap'], true)) {
                continue;
            } elseif ($intent === BotCommand::ATTENDANCE && in_array($word, ['hadir', 'rekap', 'pegawai', 'karyawan'], true)) {
                continue;
            } else {
                $names[] = $word;
            }
        }

        $units = $this->units->find($names);
        $unknown = $names !== [] && $units->isEmpty() ? $names : [];

        // A name typed wrong gets help; a sentence that only starts like a command is a chat with a person.
        if ($unknown !== [] && $addressed === 0 && (count($unknown) > 2 || count($all) > 5 || in_array('berapa', $unknown, true) || str_ends_with($text, '?'))) {
            return null;
        }

        return new BotCommand(
            $intent,
            $units,
            $unknown,
            $hour,
            $yesterday,
            $division,
            $project,
            $month,
            $year,
            $lastMonth,
            pengusahaan: $pengusahaan,
        );
    }

    /**
     * What a chat that starts with "bot" (or "/") asks, as it was typed; null for
     * every other chat. Several lines are never a question: the bot's own answers have them.
     */
    public static function question(string $text): ?string
    {
        $text = trim($text);
        if (mb_strlen($text) > self::MAX_QUESTION_LENGTH || str_contains($text, "\n")) {
            return null;
        }

        $question = (string) preg_replace(self::ADDRESSED, '', $text, 1, $addressed);

        return $addressed > 0 && $question !== '' ? $question : null;
    }

    /**
     * The command word; of several at the start the last one says what is meant:
     * "laporan data engine", "data cuaca".
     *
     * @param  list<string>  $words
     * @return array{0: string|null, 1: list<string>, 2: bool, 3: bool}
     */
    private function takeIntent(array $words): array
    {
        $intent = null;
        $project = false;
        $pengusahaan = false;

        while ($words !== [] && isset(self::INTENTS[$words[0]])) {
            $token = array_shift($words);
            $intent = self::INTENTS[$token];
            if (in_array($token, ['project', 'proyek'], true)) {
                $project = true;
            } elseif ($token === 'pengusahaan') {
                $pengusahaan = true;
            }
        }

        return [$intent, $words, $project, $pengusahaan];
    }

    /**
     * "jam 14", "pukul 14.00".
     *
     * @return array{0: string, 1: int|null}
     */
    private function takeHour(string $text): array
    {
        if (preg_match('/\b(?:jam|pukul)\s*(\d{1,2})(?:[.:]\d{2})?(?!\d)/', $text, $match) !== 1 || (int) $match[1] > 24) {
            return [$text, null];
        }

        return [str_replace($match[0], ' ', $text), (int) $match[1]];
    }

    /**
     * "11/2026", "11-2026".
     *
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function takeNumericMonth(string $text): array
    {
        if (preg_match('#(?<!\d)(0?[1-9]|1[0-2])\s*[/-]\s*(20\d{2})(?!\d)#', $text, $match) !== 1) {
            return [$text, null, null];
        }

        return [str_replace($match[0], ' ', $text), (int) $match[1], (int) $match[2]];
    }
}
