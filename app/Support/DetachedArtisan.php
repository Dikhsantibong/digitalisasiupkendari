<?php

namespace App\Support;

use App\Services\Reports\SectionPdfRenderer;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Starts an Artisan command in its own process that goes on after the request:
 * PHP-FPM cuts long work in the web process off (production, 2026-12-09).
 */
class DetachedArtisan
{
    public static function start(string ...$arguments): void
    {
        $command = implode(' ', array_map('escapeshellarg', [SectionPdfRenderer::phpBinary(), base_path('artisan'), ...$arguments]));
        $detached = PHP_OS_FAMILY === 'Windows'
            ? 'start "" /B '.$command.' > NUL 2>&1'
            : 'nohup '.$command.' > /dev/null 2>&1 &';

        Process::fromShellCommandline($detached, base_path(), self::environment())->setTimeout(15)->run();
    }

    /**
     * Under `php artisan serve` on Windows a started process loses the system's
     * variables: without SYSTEMROOT it cannot reach MySQL, and without TEMP it
     * writes to the Windows folder, where it may not. Both are handed on here.
     *
     * @return array<string, string>
     */
    private static function environment(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }

        $folder = storage_path('app'.DIRECTORY_SEPARATOR.'pdf-tmp'.DIRECTORY_SEPARATOR.'temp');
        File::ensureDirectoryExists($folder);

        return [...getenv(), 'TEMP' => $folder, 'TMP' => $folder];
    }
}
