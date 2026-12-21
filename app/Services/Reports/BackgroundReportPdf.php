<?php

namespace App\Services\Reports;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Models\ReportAttachment;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\SerializableClosure\SerializableClosure;
use Symfony\Component\Process\Process as SymfonyProcess;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Report PDFs that take longer than the web server waits (nginx answered
 * "504 Gateway Time-out" for units with a lot of data, user 2026-12-09) are
 * rendered AFTER the response has been sent and kept on the local disk under
 * report-pdfs/{identity}/{key}.pdf.
 *
 * - The key is a hash of everything printed (HTML, CSS, attachments): an
 *   unchanged report is served at once to every reviewer; any change renders a
 *   new file and the old one is deleted.
 * - The render runs in its own `php artisan reports:render-pdf` process (no web
 *   server / PHP-FPM time limit: production renders were cut off and the page
 *   kept waiting, user 2026-12-09); when that process cannot start, it runs in
 *   the web process after the response (Laravel `defer()`).
 * - The render beats a heartbeat with its progress; a render whose heartbeat
 *   stops is dead: it is restarted once, then reported as failed.
 * - While rendering, the request gets a small waiting page that polls the status
 *   (with progress) and goes on to the PDF when it is ready (works in the preview
 *   iframe, a new tab and for downloads alike). Both are signed links to
 *   ReportPdfFileController: the report's own URL builds the whole report on
 *   every request, which slowed the render down and the finished PDF with it.
 * - One render per key at a time (a lock), however many people open it.
 * - config('reports.pdf_background') = false renders inline on every request and
 *   keeps nothing (tests).
 */
class BackgroundReportPdf
{
    private const DIRECTORY = 'report-pdfs';

    /** Upper bound of one render; its lock expires after this long. */
    private const RENDER_SECONDS = 1800;

    /** No heartbeat for this long = the render process is gone. */
    private const STALE_SECONDS = 180;

    /** Seconds the web process waits for the render process to claim the job. */
    private const CLAIM_WAIT_SECONDS = 12;

    private const FAILED_SECONDS = 600;

    /** How long the links of a waiting page work. */
    private const LINK_HOURS = 6;

    /**
     * @param  list<string>  $keyParts  everything that changes the printed PDF
     * @param  Closure(): string  $render  the slow part: returns the final PDF bytes
     * @param  (Closure(): void)|null  $cleanup  runs once the render is over (or at once when none starts)
     * @param  bool  $draftWatermark  stamp "DRAFT" on every page — the report is not FINAL yet (DraftWatermarkPdf)
     */
    public function respond(Request $request, string $identity, array $keyParts, Closure $render, string $filename, ?Closure $cleanup = null, bool $draftWatermark = false): Response
    {
        if ($draftWatermark) {
            $keyParts[] = 'draft-watermark-v1';
            $unstamped = $render;
            $render = static fn (): string => DraftWatermarkPdf::stamp($unstamped());
        }

        $key = self::key($keyParts);
        $path = self::path($identity, $key);
        $started = false;

        try {
            if ($request->boolean('pdf_status')) {
                return response((string) json_encode($this->status($path, $key)), 200, [
                    'Content-Type' => 'application/json',
                    'Cache-Control' => 'no-store',
                ]);
            }

            $disk = Storage::disk('local');
            if ($disk->exists($path)) {
                // Unchanged since the last visit: the browser still has it.
                $response = $this->pdfResponse('', $filename, $request->boolean('download'))->setEtag($key)->setPrivate();
                $response->headers->addCacheControlDirective('no-cache');

                return $response->isNotModified($request) ? $response : $response->setContent((string) $disk->get($path));
            }

            if (! config('reports.pdf_background', true)) {
                // Inline mode renders every time and keeps nothing, exactly like before.
                return $this->pdfResponse($render(), $filename, $request->boolean('download'));
            }

            if ($request->boolean('pdf_retry')) {
                $this->cache()->forget(self::failedKey($key));
                $this->cache()->forget(self::attemptsKey($key));
            }

            $this->status($path, $key); // clears a dead render, so it can start again
            if (! $this->cache()->has(self::failedKey($key))) {
                $started = $this->start($identity, $path, $key, $render, $cleanup);
            }

            return response()
                ->view('reports.pdf-waiting', [
                    'filename' => $filename,
                    ...$this->links($request, $identity, $key, $filename),
                    'reloadUrl' => $request->fullUrlWithQuery(['pdf_status' => null, 'pdf_retry' => null]),
                    'retryUrl' => $request->fullUrlWithQuery(['pdf_status' => null, 'pdf_retry' => 1]),
                    'failed' => $this->cache()->get(self::failedKey($key)),
                ])
                ->header('Cache-Control', 'no-store');
        } finally {
            if (! $started && $cleanup !== null) {
                $cleanup();
            }
        }
    }

    /**
     * Where the waiting page asks for the status and finds the finished PDF.
     *
     * @return array{statusUrl: string, readyUrl: string}
     */
    private function links(Request $request, string $identity, string $key, string $filename): array
    {
        $user = $request->user();

        if ($user === null) {
            return [
                'statusUrl' => $request->fullUrlWithQuery(['pdf_status' => 1, 'pdf_retry' => null]),
                'readyUrl' => $request->fullUrlWithQuery(['pdf_status' => null, 'pdf_retry' => null]),
            ];
        }

        $link = fn (string $route, array $parameters = []): string => URL::temporarySignedRoute(
            $route, now()->addHours(self::LINK_HOURS), ['folder' => self::folder($identity), 'key' => $key, 'user' => $user->id, ...$parameters], absolute: false,
        );

        return [
            'statusUrl' => $link('report-pdf.status'),
            'readyUrl' => $link('report-pdf.show', [
                'filename' => $filename,
                // The report it belongs to, for the audit barcode (StampDocumentAuditQr).
                'from' => Str::after($request->fullUrlWithQuery(['pdf_status' => null, 'pdf_retry' => null]), $request->getSchemeAndHttpHost()),
                ...($request->boolean('download') ? ['download' => 1] : []),
            ]),
        ];
    }

    /**
     * @return array{state: string, done?: int, total?: int}
     */
    public function statusOf(string $folder, string $key): array
    {
        return $this->status(self::path($folder, $key), $key);
    }

    /**
     * Runs a job written by spawn() — called by `php artisan reports:render-pdf`.
     */
    public function runJobFile(string $file): bool
    {
        $payload = is_file($file) ? @unserialize((string) file_get_contents($file)) : false;
        @unlink($file);

        if (! is_array($payload)) {
            return false;
        }

        $this->execute(
            $payload['identity'],
            $payload['path'],
            $payload['key'],
            $payload['render']->getClosure(),
            $payload['cleanup']?->getClosure(),
        );

        return true;
    }

    /**
     * Identifies the attachments merged after the report, for the key.
     */
    public static function attachmentsSignature(ReportModule $module, int $unitId, int $month, int $year): string
    {
        return ReportAttachment::query()
            ->forReport($module, $unitId, $month, $year)
            ->orderBy('id')
            ->get(['id', 'path', 'updated_at'])
            ->map(fn (ReportAttachment $attachment): string => $attachment->id.':'.$attachment->path.':'.$attachment->updated_at?->getTimestamp())
            ->implode('|');
    }

    /**
     * @param  list<string>  $keyParts
     */
    public static function key(array $keyParts): string
    {
        return sha1(implode("\0", array_map(fn (string $part): string => sha1(EmployeePosition::reportText($part)), $keyParts)));
    }

    public static function path(string $identity, string $key): string
    {
        return self::DIRECTORY.'/'.self::folder($identity).'/'.$key.'.pdf';
    }

    private static function folder(string $identity): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $identity), '-');
    }

    /**
     * @param  Closure(): string  $render
     * @param  (Closure(): void)|null  $cleanup
     */
    private function start(string $identity, string $path, string $key, Closure $render, ?Closure $cleanup): bool
    {
        // Atomic: only the first caller renders.
        if (! $this->cache()->add(self::renderingKey($key), ['beat' => now()->getTimestamp(), 'done' => 0, 'total' => 0], self::RENDER_SECONDS)) {
            return false;
        }

        defer(function () use ($identity, $path, $key, $render, $cleanup): void {
            @ignore_user_abort(true);
            @set_time_limit(0);

            if ($this->spawn($identity, $path, $key, $render, $cleanup)) {
                return;
            }

            $this->execute($identity, $path, $key, $render, $cleanup);
        });

        return true;
    }

    /**
     * Under `php artisan serve` on Windows a started process loses the system's
     * variables: without SYSTEMROOT it cannot reach MySQL, and without TEMP it
     * writes to the Windows folder, where it may not. Both are handed on here.
     *
     * @return array<string, string>
     */
    private static function processEnvironment(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }

        $folder = storage_path('app'.DIRECTORY_SEPARATOR.'pdf-tmp'.DIRECTORY_SEPARATOR.'temp');
        File::ensureDirectoryExists($folder);

        return [...getenv(), 'TEMP' => $folder, 'TMP' => $folder];
    }

    /**
     * Hands the render to its own CLI process; true once that process has claimed it.
     *
     * @param  Closure(): string  $render
     * @param  (Closure(): void)|null  $cleanup
     */
    private function spawn(string $identity, string $path, string $key, Closure $render, ?Closure $cleanup): bool
    {
        if (! config('reports.pdf_detached', true)) {
            return false;
        }

        $file = storage_path('app'.DIRECTORY_SEPARATOR.'pdf-tmp'.DIRECTORY_SEPARATOR.'jobs'.DIRECTORY_SEPARATOR.$key.'.job');

        try {
            File::ensureDirectoryExists(dirname($file));
            file_put_contents($file, serialize([
                'identity' => $identity,
                'path' => $path,
                'key' => $key,
                'render' => new SerializableClosure($render),
                'cleanup' => $cleanup !== null ? new SerializableClosure($cleanup) : null,
            ]));

            $command = implode(' ', array_map('escapeshellarg', [SectionPdfRenderer::phpBinary(), base_path('artisan'), 'reports:render-pdf', $file]));
            $detached = PHP_OS_FAMILY === 'Windows'
                ? 'start "" /B '.$command.' > NUL 2>&1'
                : 'nohup '.$command.' > /dev/null 2>&1 &';

            (SymfonyProcess::fromShellCommandline($detached, base_path(), self::processEnvironment()))->setTimeout(15)->run();
        } catch (Throwable $exception) {
            @unlink($file);
            Log::warning('Report PDF render process could not start; rendering in the web process.', ['identity' => $identity, 'error' => $exception->getMessage()]);

            return false;
        }

        $deadline = microtime(true) + self::CLAIM_WAIT_SECONDS;
        while (microtime(true) < $deadline) {
            if ($this->cache()->has(self::claimedKey($key))) {
                return true;
            }

            usleep(100_000);
        }

        // Nobody claimed it: take it back (a late process then finds no job file).
        @unlink($file);
        Log::warning('Report PDF render process did not start in time; rendering in the web process.', ['identity' => $identity]);

        return $this->cache()->has(self::claimedKey($key));
    }

    /**
     * @param  Closure(): string  $render
     * @param  (Closure(): void)|null  $cleanup
     */
    private function execute(string $identity, string $path, string $key, Closure $render, ?Closure $cleanup): void
    {
        if (! $this->cache()->add(self::claimedKey($key), now()->getTimestamp(), self::RENDER_SECONDS)) {
            return;
        }

        @ignore_user_abort(true);
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $this->beat($key, 0, 0);
        SectionPdfRenderer::$progress = fn (int $done, int $total) => $this->beat($key, $done, $total);

        try {
            $this->store($identity, $path, $render());
            $this->cache()->forget(self::attemptsKey($key));
        } catch (Throwable $exception) {
            Log::error('Background report PDF failed.', ['identity' => $identity, 'error' => $exception->getMessage()]);
            $this->cache()->put(self::failedKey($key), 'PDF gagal dibuat: '.mb_substr($exception->getMessage(), 0, 200), self::FAILED_SECONDS);
        } finally {
            SectionPdfRenderer::$progress = null;
            $this->cache()->forget(self::renderingKey($key));
            $this->cache()->forget(self::claimedKey($key));

            if ($cleanup !== null) {
                try {
                    $cleanup();
                } catch (Throwable) {
                    // Temp files only.
                }
            }
        }
    }

    private function beat(string $key, int $done, int $total): void
    {
        $this->cache()->put(self::renderingKey($key), ['beat' => now()->getTimestamp(), 'done' => $done, 'total' => $total], self::RENDER_SECONDS);
    }

    private function store(string $identity, string $path, string $pdf): void
    {
        if (! str_starts_with($pdf, '%PDF')) {
            throw new \RuntimeException('Hasil render bukan PDF.');
        }

        $disk = Storage::disk('local');
        $disk->put($path, $pdf);

        // Older versions of the same report are never served again.
        foreach ($disk->files(dirname($path)) as $file) {
            if ($file !== $path) {
                $disk->delete($file);
            }
        }
    }

    /**
     * @return array{state: string, done?: int, total?: int}
     */
    private function status(string $path, string $key): array
    {
        if (Storage::disk('local')->exists($path)) {
            return ['state' => 'ready'];
        }

        if ($this->cache()->has(self::failedKey($key))) {
            return ['state' => 'failed'];
        }

        $rendering = $this->cache()->get(self::renderingKey($key));
        if (! is_array($rendering)) {
            return ['state' => 'idle'];
        }

        if (now()->getTimestamp() - (int) ($rendering['beat'] ?? 0) <= self::STALE_SECONDS) {
            return ['state' => 'rendering', 'done' => (int) ($rendering['done'] ?? 0), 'total' => (int) ($rendering['total'] ?? 0)];
        }

        // The render process stopped beating (killed by a server limit): restart once, then give up.
        $this->cache()->forget(self::renderingKey($key));
        $this->cache()->forget(self::claimedKey($key));
        $attempts = (int) $this->cache()->get(self::attemptsKey($key), 0) + 1;
        $this->cache()->put(self::attemptsKey($key), $attempts, 3600);
        Log::warning('Report PDF render stopped without finishing.', ['key' => $key, 'attempts' => $attempts]);

        if ($attempts >= 2) {
            $this->cache()->put(self::failedKey($key), 'Pembuatan PDF terhenti di server sebelum selesai (kemungkinan batas waktu/memori PHP). Silakan coba lagi atau hubungi admin.', self::FAILED_SECONDS);

            return ['state' => 'failed'];
        }

        return ['state' => 'idle'];
    }

    private function pdfResponse(string $pdf, string $filename, bool $download): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /** Shared between the web workers and the render processes (the file store, like the other report caches). */
    private function cache(): Repository
    {
        return Cache::store('file');
    }

    private static function renderingKey(string $key): string
    {
        return 'report-pdf-rendering:'.$key;
    }

    private static function claimedKey(string $key): string
    {
        return 'report-pdf-claimed:'.$key;
    }

    private static function attemptsKey(string $key): string
    {
        return 'report-pdf-attempts:'.$key;
    }

    private static function failedKey(string $key): string
    {
        return 'report-pdf-failed:'.$key;
    }
}
