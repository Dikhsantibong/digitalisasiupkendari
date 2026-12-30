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
 * - the sections still to render are spread over several `php artisan
 *   reports:render-pdf-parts` processes running at the same time
 *   (config reports.pdf_workers), fullest first; anything a worker did not
 *   deliver is rendered here, so the result never depends on the workers;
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

    /** What a section costs whatever it holds, counted in elements (sharing the work between the workers). */
    private const FIXED_WEIGHT = 300;

    /**
     * Told how many sections are done while a report renders (BackgroundReportPdf's heartbeat).
     *
     * @var (Closure(int, int): void)|null
     */
    public static ?Closure $progress = null;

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
            $results += $this->renderInWorkers($parts, $missing, count($results));

            foreach (array_diff_key($missing, $results) as $index => $key) {
                self::reportProgress(count($results), $total);
                $results[$index] = self::renderDocument(self::document($parts[$index]['styles'], $parts[$index]['html'], $parts[$index]['orientation']), $parts[$index]['orientation'], $parts[$index]['track']);
                $this->remember($key, $results[$index]);
            }

            self::reportProgress(count($results), $total);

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
        // Never the whole DejaVu font (~350 KB) in every section: PdfCanvas embeds the kept copy of
        // PdfFonts, or only the glyphs used.
        $pdf = Pdf::loadHTML($document)->setPaper('a4', $orientation)->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->setCanvas(new PdfCanvas('a4', $orientation, $dompdf));
        // A canvas of its own for measuring text, so a font only measured is not embedded.
        $dompdf->getFontMetrics()->setCanvas(new PdfCanvas('a4', $orientation, $dompdf));

        $anchors = [];
        if ($trackIds !== []) {
            $wanted = array_flip($trackIds);
            $dompdf->setCallbacks([[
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
            ]]);
        }

        $output = $pdf->output();

        return ['pdf' => $output, 'pages' => $dompdf->getCanvas()->get_page_count(), 'anchors' => $anchors];
    }

    /** How many processes render at the same time (1 = only this one). */
    public static function workers(): int
    {
        $configured = config('reports.pdf_workers', 'auto');

        if (is_numeric($configured)) {
            return max(1, (int) $configured);
        }

        // The render runs after the response (BackgroundReportPdf), so it may use every core, up to 8.
        return max(1, min(8, self::cpuCount()));
    }

    /**
     * Runs the worker command over the given parts; keeps and returns what the workers rendered.
     *
     * @param  list<array{html: string, styles: string, orientation: string, track: list<string>}>  $parts
     * @param  array<int, string>  $missing  index of a part => its key
     * @return array<int, array{pdf: string, pages: int, anchors: array<string, int>}>
     */
    private function renderInWorkers(array $parts, array $missing, int $alreadyDone): array
    {
        $workers = min(self::workers(), count($missing));
        if ($workers < 2) {
            return [];
        }

        $directory = storage_path('app'.DIRECTORY_SEPARATOR.'pdf-tmp'.DIRECTORY_SEPARATOR.'parts-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($directory);
        $rendered = [];

        try {
            // Fullest sections first, each to the least loaded worker. The time goes into the number of
            // elements: the length of the HTML is mostly the inline logos and photos.
            $weights = [];
            foreach (array_keys($missing) as $index) {
                $weights[$index] = self::FIXED_WEIGHT + substr_count($parts[$index]['html'], '<');
            }
            arsort($weights);
            $loads = array_fill(0, $workers, 0);
            $jobs = array_fill(0, $workers, []);

            foreach ($weights as $index => $weight) {
                $worker = array_keys($loads, min($loads), true)[0];
                $loads[$worker] += $weight;

                $documentPath = $directory.DIRECTORY_SEPARATOR.$index.'.html';
                file_put_contents($documentPath, self::document($parts[$index]['styles'], $parts[$index]['html'], $parts[$index]['orientation']));

                $jobs[$worker][] = [
                    'index' => $index,
                    'document' => $documentPath,
                    'orientation' => $parts[$index]['orientation'],
                    'track' => $parts[$index]['track'],
                    'pdf' => $directory.DIRECTORY_SEPARATOR.$index.'.pdf',
                    'meta' => $directory.DIRECTORY_SEPARATOR.$index.'.json',
                ];
            }

            $command = [self::phpBinary(), 'artisan', 'reports:render-pdf-parts'];
            $running = Process::pool(function (Pool $pool) use ($jobs, $directory, $command): void {
                foreach ($jobs as $worker => $workerJobs) {
                    $manifest = $directory.DIRECTORY_SEPARATOR.'worker-'.$worker.'.json';
                    file_put_contents($manifest, (string) json_encode($workerJobs));
                    $pool->as('worker-'.$worker)->path(base_path())->timeout(1800)->command([...$command, $manifest]);
                }
            })->start();

            // Takes in what the workers have finished so far, with a heartbeat.
            $waiting = array_column(array_merge(...$jobs), null, 'index');
            $collect = function () use (&$waiting, &$rendered, $missing): void {
                foreach ($waiting as $index => $job) {
                    $result = self::finishedJob($job);
                    if ($result !== null) {
                        $rendered[$index] = $result;
                        $this->remember($missing[$index], $result);
                        unset($waiting[$index]);
                    }
                }
            };
            $lastReported = -1;
            $lastBeat = 0.0;
            while ($running->running()->isNotEmpty()) {
                $collect();
                $done = $alreadyDone + count($rendered);
                $now = microtime(true);
                if ($done !== $lastReported || $now - $lastBeat >= 2.0) {
                    self::reportProgress($done, count($parts));
                    $lastReported = $done;
                    $lastBeat = $now;
                }
                usleep(100_000);
            }

            $results = $running->wait();

            foreach ($results as $name => $result) {
                if ($result->failed()) {
                    Log::warning('Report PDF worker failed; its sections render in the request process.', [
                        'worker' => $name, 'exit' => $result->exitCode(), 'error' => mb_substr($result->errorOutput(), 0, 500),
                    ]);
                }
            }

            $collect();

            return $rendered;
        } catch (Throwable $exception) {
            Log::warning('Report PDF workers could not run; rendering in the request process.', ['error' => $exception->getMessage()]);

            return $rendered;
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * What a worker wrote for one section; null while it is not finished (the meta file comes last).
     *
     * @param  array{pdf: string, meta: string}  $job
     * @return array{pdf: string, pages: int, anchors: array<string, int>}|null
     */
    private static function finishedJob(array $job): ?array
    {
        $meta = is_file($job['meta']) ? json_decode((string) @file_get_contents($job['meta']), true) : null;
        $pdf = is_array($meta) && is_file($job['pdf']) ? (string) file_get_contents($job['pdf']) : '';

        return str_starts_with($pdf, '%PDF') ? ['pdf' => $pdf, 'pages' => (int) $meta['pages'], 'anchors' => (array) $meta['anchors']] : null;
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

    private static function reportProgress(int $done, int $total): void
    {
        if (self::$progress !== null) {
            (self::$progress)(max(0, $done), $total);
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
