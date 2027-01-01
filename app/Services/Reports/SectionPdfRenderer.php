<?php

namespace App\Services\Reports;

use App\Enums\EmployeePosition;
use App\Support\PdfCanvas;
use App\Support\PdfText;
use App\Support\PrintLogo;
use App\Support\SafeRegex;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Dompdf\Canvas;
use Dompdf\Frame;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/**
 * Renders the sections of a report PDF with dompdf — the slow part (user
 * 2026-12-09: a big Laporan Operasi took minutes) — as fast as the server allows:
 *
 * - every section is one small dompdf document, kept on disk under the hash of
 *   exactly what it prints (CSS + HTML), so a report whose data changed in one
 *   point re-renders that point only;
 * - a section carries only the CSS that can match it (SectionStyles) and its
 *   letterhead logo without transparency (PrintLogo): both cost time in every section;
 * - the sections still to render lie in one queue, taken by several `php artisan
 *   reports:render-pdf-parts` processes (fullest first) and by this process
 *   (emptiest first) at the same time (config reports.pdf_workers); anything a
 *   worker did not deliver is rendered here, so the result never depends on them;
 * - a section is kept the moment it is finished, so a render the server cuts
 *   off goes on where it stopped;
 * - the fonts are cut down to the characters of a report once, not in every
 *   section (PdfFonts, through PdfCanvas).
 */
class SectionPdfRenderer
{
    /** Bump when the rendering itself changes, so every kept part is rendered again. */
    private const VERSION = 4;

    /** Kept parts not used for this many days are deleted (checked now and then). */
    private const KEEP_DAYS = 21;

    /** What a section costs whatever it holds, counted in elements (how many processes, and which section first). */
    private const FIXED_WEIGHT = 300;

    /**
     * The work that is worth one more process (± 2 s, against ± 0.8 s to start it).
     * On a shared server the number of CPUs says nothing: 8 processes for a small
     * report spent as long starting up as rendering (user, 2026-12-31).
     */
    private const WORKER_WEIGHT = 10_000;

    /**
     * 'auto' at most: shared hosting counts the memory of all processes together
     * (± 100 MB each) and its share of the CPU is a few cores.
     */
    private const MAX_PROCESSES = 4;

    /** A Patrol Check checklist takes this part of the time its elements suggest (PatrolChecklistRows). */
    private const CHECKLIST_SHARE = 6;

    /** A render longer than this is logged with its slowest sections. */
    private const SLOW_SECONDS = 15;

    /**
     * Told how many sections are done while a report renders (BackgroundReportPdf's heartbeat).
     *
     * @var (Closure(int, int): void)|null
     */
    public static ?Closure $progress = null;

    /**
     * No more processes than this, whatever the config says: a render the server
     * cut off goes on with fewer (BackgroundReportPdf). Null = no limit.
     */
    public static ?int $processLimit = null;

    /** @var array{0: int, 1: int} sections done and in all, as last told to */
    private static array $lastProgress = [0, 0];

    private static float $lastBeat = 0.0;

    /** @var array<int, float> index of a part => seconds its render took */
    private array $seconds = [];

    private int $processes = 1;

    /**
     * @param  list<array{html: string, orientation: string, track: list<string>}>  $parts
     * @return list<array{pdf: string, pages: int, anchors: array<string, int>}>
     */
    public function renderMany(string $styles, array $parts): array
    {
        // Before the keys: a part kept with the former jabatan text is not reused.
        $parts = array_map(function (array $part) use ($styles): array {
            $html = PrintLogo::withoutTransparency(PdfText::normalize(EmployeePosition::reportText($part['html'])));

            return [...$part, 'html' => $html, 'styles' => SectionStyles::for($styles, $html)];
        }, $parts);
        $results = [];
        $missing = [];

        foreach ($parts as $index => $part) {
            $key = $this->key($part);
            $cached = $this->cached($key);

            if ($cached !== null) {
                $results[$index] = $cached;
            } else {
                $missing[$index] = $key;
            }
        }

        $total = count($parts);
        self::reportProgress(count($results), $total);

        if ($missing !== []) {
            $started = microtime(true);
            $this->seconds = [];
            $results += $this->renderWithWorkers($parts, $missing, count($results));

            foreach (array_diff_key($missing, $results) as $index => $key) {
                self::reportProgress(count($results), $total);
                $results[$index] = $this->renderHere($parts[$index], $key, $index);
            }

            self::reportProgress(count($results), $total);

            $this->logWhenSlow(microtime(true) - $started, $parts, count($missing));
            $this->pruneNowAndThen();
        }

        ksort($results);

        return array_values($results);
    }

    public static function document(string $styles, string $html, string $orientation): string
    {
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .$styles
            .' @page{size:A4 '.$orientation.';}'
            .'</style></head><body>'.$html.'</body></html>';
    }

    /**
     * Renders one dompdf document, recording the page each of `$trackIds` starts on.
     *
     * @param  list<string>  $trackIds
     * @return array{pdf: string, pages: int, anchors: array<string, int>}
     */
    public static function renderDocument(string $document, string $orientation, array $trackIds): array
    {
        if (! PatrolChecklistRows::in($document)) {
            return self::renderHtml($document, $orientation, $trackIds, checklist: false);
        }

        try {
            return self::renderHtml($document, $orientation, $trackIds, checklist: true);
        } catch (Throwable $exception) {
            Log::warning('The Patrol Check rows could not be drawn; dompdf lays them out.', ['error' => $exception->getMessage()]);

            return self::renderHtml($document, $orientation, $trackIds, checklist: false);
        }
    }

    /**
     * @param  list<string>  $trackIds
     * @param  bool  $checklist  draw the marks of the Patrol Check checklist instead of laying them out
     * @return array{pdf: string, pages: int, anchors: array<string, int>}
     */
    private static function renderHtml(string $document, string $orientation, array $trackIds, bool $checklist): array
    {
        // Never the whole DejaVu font (~350 KB) in every section: PdfCanvas embeds the kept copy of
        // PdfFonts, or only the glyphs used.
        $pdf = Pdf::setPaper('a4', $orientation)->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->setCanvas(new PdfCanvas('a4', $orientation, $dompdf));
        // A canvas of its own for measuring text, so a font only measured is not embedded.
        $dompdf->getFontMetrics()->setCanvas(new PdfCanvas('a4', $orientation, $dompdf));

        $callbacks = [];
        if ($checklist) {
            [$document, $rows] = PatrolChecklistRows::compact($document, $dompdf->getFontMetrics());
            $callbacks = $rows->callbacks();
        }

        $anchors = [];
        if ($trackIds !== []) {
            $wanted = array_flip($trackIds);
            $callbacks[] = [
                'event' => 'begin_frame',
                'f' => function (Frame $frame, Canvas $canvas) use (&$anchors, $wanted): void {
                    $node = $frame->get_node();
                    if (! $node instanceof \DOMElement) {
                        return;
                    }

                    $id = $node->getAttribute('id');
                    if ($id !== '' && isset($wanted[$id]) && ! isset($anchors[$id])) {
                        $anchors[$id] = $canvas->get_page_number();
                    }
                },
            ];
        }

        $dompdf->setCallbacks($callbacks);
        $output = $pdf->loadHTML($document)->output();

        return ['pdf' => $output, 'pages' => $dompdf->getCanvas()->get_page_count(), 'anchors' => $anchors];
    }

    /** How many processes may render at the same time, this one included (1 = only this one). */
    public static function workers(): int
    {
        $configured = config('reports.pdf_workers', 'auto');

        // The render runs after the response (BackgroundReportPdf), so it may use several cores.
        $workers = is_numeric($configured) ? (int) $configured : min(self::MAX_PROCESSES, self::cpuCount());

        return max(1, min($workers, self::$processLimit ?? PHP_INT_MAX));
    }

    /**
     * How many processes this much work gets: a number set in the config as it is,
     * 'auto' no more than the work is worth.
     *
     * @param  array<int, int>  $weights
     */
    private static function processesFor(array $weights): int
    {
        $worth = is_numeric(config('reports.pdf_workers', 'auto')) ? PHP_INT_MAX : (int) ceil(array_sum($weights) / self::WORKER_WEIGHT);

        return max(1, min(self::workers(), count($weights), $worth));
    }

    /**
     * Whether this process may render the section: the first to ask gets it.
     *
     * @param  array{claim?: string}  $job
     */
    public static function claim(array $job): bool
    {
        if (! isset($job['claim'])) {
            return true;
        }

        $file = @fopen($job['claim'], 'x');
        if ($file === false) {
            return false;
        }

        fclose($file);

        return true;
    }

    /**
     * Renders the given parts together with the worker command, all of them from
     * one queue; keeps and returns what was rendered.
     *
     * @param  list<array{html: string, styles: string, orientation: string, track: list<string>}>  $parts
     * @param  array<int, string>  $missing  index of a part => its key
     * @return array<int, array{pdf: string, pages: int, anchors: array<string, int>}>
     */
    private function renderWithWorkers(array $parts, array $missing, int $alreadyDone): array
    {
        // The time goes into the number of elements: the length of the HTML is mostly the inline logos and photos.
        $weights = [];
        foreach (array_keys($missing) as $index) {
            $elements = substr_count($parts[$index]['html'], '<');
            $weights[$index] = self::FIXED_WEIGHT + (PatrolChecklistRows::in($parts[$index]['html']) ? intdiv($elements, self::CHECKLIST_SHARE) : $elements);
        }

        $this->processes = self::processesFor($weights);
        if ($this->processes < 2) {
            return [];
        }

        $directory = storage_path('app'.DIRECTORY_SEPARATOR.'pdf-tmp'.DIRECTORY_SEPARATOR.'parts-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($directory);
        $rendered = [];

        try {
            arsort($weights);
            $waiting = [];
            foreach (array_keys($weights) as $index) {
                $file = $directory.DIRECTORY_SEPARATOR.$index;
                file_put_contents($file.'.html', self::document($parts[$index]['styles'], $parts[$index]['html'], $parts[$index]['orientation']));

                $waiting[$index] = [
                    'index' => $index,
                    'claim' => $file.'.claim',
                    'document' => $file.'.html',
                    'orientation' => $parts[$index]['orientation'],
                    'track' => $parts[$index]['track'],
                    'pdf' => $file.'.pdf',
                    'meta' => $file.'.json',
                ];
            }

            $manifest = $directory.DIRECTORY_SEPARATOR.'queue.json';
            file_put_contents($manifest, (string) json_encode(array_values($waiting)));

            $running = Process::pool(function (Pool $pool) use ($manifest): void {
                for ($worker = 1; $worker < $this->processes; $worker++) {
                    $pool->as('worker-'.$worker)->path(base_path())->timeout(1800)->command([self::phpBinary(), 'artisan', 'reports:render-pdf-parts', $manifest]);
                }
            })->start();

            // Takes in what the workers have finished so far, with a heartbeat.
            $collect = function () use (&$waiting, &$rendered, $missing): void {
                foreach ($waiting as $index => $job) {
                    $result = self::finishedJob($job);
                    if ($result !== null) {
                        $this->seconds[$index] = $result['seconds'];
                        unset($result['seconds']);
                        $rendered[$index] = $result;
                        $this->remember($missing[$index], $result);
                        unset($waiting[$index]);
                    }
                }
            };
            $lastReported = -1;
            $lastBeat = 0.0;
            $beat = function () use (&$rendered, &$lastReported, &$lastBeat, $alreadyDone, $parts): void {
                $done = $alreadyDone + count($rendered);
                $now = microtime(true);
                if ($done !== $lastReported || $now - $lastBeat >= 2.0) {
                    self::reportProgress($done, count($parts));
                    $lastReported = $done;
                    $lastBeat = $now;
                }
            };

            // This process renders as well, from the other end of the queue, instead of only waiting.
            foreach (array_reverse($waiting, true) as $index => $job) {
                $collect();
                $beat();
                if (isset($waiting[$index]) && self::claim($job)) {
                    $rendered[$index] = $this->renderHere($parts[$index], $missing[$index], $index);
                    unset($waiting[$index]);
                }
            }

            // Then waits for what the workers are still busy with.
            while ($waiting !== [] && $running->running()->isNotEmpty()) {
                $collect();
                $beat();
                usleep(100_000);
            }

            $collect();

            foreach ($running as $name => $worker) {
                if ($worker->running()) {
                    // Everything is here: a worker that only just started has nothing left to do.
                    $worker->stop(0);

                    continue;
                }

                $result = $worker->wait();
                if ($result->failed()) {
                    Log::warning('Report PDF worker failed; its sections render in the request process.', [
                        'worker' => $name, 'exit' => $result->exitCode(), 'error' => mb_substr($result->errorOutput(), 0, 500),
                    ]);
                }
            }

            return $rendered;
        } catch (Throwable $exception) {
            Log::warning('Report PDF workers could not run; rendering in the request process.', ['error' => $exception->getMessage()]);

            return $rendered;
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * Renders and keeps one section in this process.
     *
     * @param  array{html: string, styles: string, orientation: string, track: list<string>}  $part
     * @return array{pdf: string, pages: int, anchors: array<string, int>}
     */
    private function renderHere(array $part, string $key, int $index): array
    {
        $started = microtime(true);
        $result = self::renderDocument(self::document($part['styles'], $part['html'], $part['orientation']), $part['orientation'], $part['track']);
        $this->seconds[$index] = microtime(true) - $started;
        $this->remember($key, $result);

        return $result;
    }

    /**
     * Tells in the log where the time of a slow render went (the server is slower than any test here).
     *
     * @param  list<array{html: string}>  $parts
     */
    private function logWhenSlow(float $seconds, array $parts, int $rendered): void
    {
        if ($seconds < self::SLOW_SECONDS) {
            return;
        }

        arsort($this->seconds);
        $slowest = [];
        foreach (array_slice($this->seconds, 0, 5, true) as $index => $took) {
            $id = preg_match('/\sid="([^"]+)"/', substr($parts[$index]['html'], 0, 2000), $match) === 1 ? $match[1] : 'bagian-'.($index + 1);
            $slowest[] = $id.' '.round($took, 1).'s';
        }

        Log::info('Report PDF render took long.', [
            'seconds' => round($seconds, 1), 'sections' => $rendered, 'processes' => $this->processes,
            'render_seconds' => round(array_sum($this->seconds), 1), 'slowest' => implode(', ', $slowest),
        ]);
    }

    /**
     * What a worker wrote for one section; null while it is not finished (the meta file comes last).
     *
     * @param  array{pdf: string, meta: string}  $job
     * @return array{pdf: string, pages: int, anchors: array<string, int>, seconds: float}|null
     */
    private static function finishedJob(array $job): ?array
    {
        $meta = is_file($job['meta']) ? json_decode((string) @file_get_contents($job['meta']), true) : null;
        $pdf = is_array($meta) && is_file($job['pdf']) ? (string) file_get_contents($job['pdf']) : '';

        return str_starts_with($pdf, '%PDF') ? ['pdf' => $pdf, 'pages' => (int) $meta['pages'], 'anchors' => (array) $meta['anchors'], 'seconds' => (float) ($meta['seconds'] ?? 0)] : null;
    }

    /**
     * @param  array{html: string, styles: string, orientation: string, track: list<string>}  $part
     */
    private function key(array $part): string
    {
        // Photos moved to per-render temp folders (…/pdf-tmp/<random>/<sha1>.jpg) keep their name.
        $html = SafeRegex::replace('#pdf-tmp[\\\\/][0-9a-f]{16}[\\\\/]#', 'pdf-tmp/', $part['html']);
        $track = $part['track'];
        sort($track);

        return sha1(self::VERSION.'|'.$part['orientation'].'|'.sha1($part['styles']).'|'.sha1($html).'|'.implode(',', $track));
    }

    private function directory(): ?string
    {
        $directory = config('reports.pdf_part_cache');

        return is_string($directory) && $directory !== '' ? $directory : null;
    }

    /**
     * @return array{pdf: string, pages: int, anchors: array<string, int>}|null
     */
    private function cached(string $key): ?array
    {
        $directory = $this->directory();
        if ($directory === null) {
            return null;
        }

        $pdfPath = $directory.DIRECTORY_SEPARATOR.substr($key, 0, 2).DIRECTORY_SEPARATOR.$key.'.pdf';
        $metaPath = substr($pdfPath, 0, -4).'.json';
        if (! is_file($pdfPath) || ! is_file($metaPath)) {
            return null;
        }

        $meta = json_decode((string) file_get_contents($metaPath), true);
        $pdf = (string) file_get_contents($pdfPath);
        if (! is_array($meta) || ! str_starts_with($pdf, '%PDF')) {
            return null;
        }

        @touch($pdfPath);

        return ['pdf' => $pdf, 'pages' => (int) $meta['pages'], 'anchors' => (array) $meta['anchors']];
    }

    /**
     * @param  array{pdf: string, pages: int, anchors: array<string, int>}  $result
     */
    private function remember(string $key, array $result): void
    {
        $directory = $this->directory();
        if ($directory === null || ! str_starts_with($result['pdf'], '%PDF') || $result['pages'] < 1) {
            return;
        }

        try {
            $folder = $directory.DIRECTORY_SEPARATOR.substr($key, 0, 2);
            File::ensureDirectoryExists($folder);
            file_put_contents($folder.DIRECTORY_SEPARATOR.$key.'.json', (string) json_encode(['pages' => $result['pages'], 'anchors' => $result['anchors']]));
            file_put_contents($folder.DIRECTORY_SEPARATOR.$key.'.pdf', $result['pdf']);
        } catch (Throwable $exception) {
            Log::warning('Report PDF part could not be kept.', ['error' => $exception->getMessage()]);
        }
    }

    private function pruneNowAndThen(): void
    {
        $directory = $this->directory();
        if ($directory === null || ! is_dir($directory) || random_int(1, 50) !== 1) {
            return;
        }

        $limit = now()->subDays(self::KEEP_DAYS)->getTimestamp();
        foreach (File::allFiles($directory) as $file) {
            if ($file->getExtension() === 'pdf' && $file->getMTime() < $limit) {
                @unlink($file->getPathname());
                @unlink(substr($file->getPathname(), 0, -4).'.json');
            }
        }
    }

    public static function phpBinary(): string
    {
        $configured = config('reports.pdf_php_binary');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        // Under PHP-FPM, PHP_BINARY is the FPM daemon: look for the CLI instead.
        if (PHP_SAPI === 'cli' && PHP_BINARY !== '') {
            return PHP_BINARY;
        }

        return (new PhpExecutableFinder)->find(false) ?: 'php';
    }

    /** Shows that the render is still at work where no section gets finished (putting the PDF together). */
    public static function keepAlive(): void
    {
        if (self::$progress !== null && microtime(true) - self::$lastBeat >= 2.0) {
            self::reportProgress(...self::$lastProgress);
        }
    }

    private static function reportProgress(int $done, int $total): void
    {
        if (self::$progress !== null) {
            self::$lastProgress = [max(0, $done), $total];
            self::$lastBeat = microtime(true);
            (self::$progress)(...self::$lastProgress);
        }
    }

    private static function cpuCount(): int
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return (int) (getenv('NUMBER_OF_PROCESSORS') ?: 1);
        }

        $cpuinfo = @file_get_contents('/proc/cpuinfo');
        if (is_string($cpuinfo) && ($count = substr_count($cpuinfo, "\nprocessor") + (str_starts_with($cpuinfo, 'processor') ? 1 : 0)) > 0) {
            return $count;
        }

        $nproc = @shell_exec('nproc 2>/dev/null');

        return max(1, (int) $nproc);
    }
}
