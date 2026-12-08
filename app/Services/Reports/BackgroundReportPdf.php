<?php

namespace App\Services\Reports;

use App\Enums\ReportModule;
use App\Models\ReportAttachment;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Report PDFs that take longer than the web server waits (nginx answered
 * "504 Gateway Time-out" for units with a lot of data, user 2026-12-09) are
 * rendered AFTER the response has been sent (Laravel `defer()`, no queue worker
 * needed) and kept on the local disk under report-pdfs/{identity}/{key}.pdf.
 *
 * - The key is a hash of everything printed (HTML, CSS, attachments): an
 *   unchanged report is served at once to every reviewer; any change renders a
 *   new file and the old one is deleted.
 * - While rendering, the request gets a small waiting page that polls
 *   `?pdf_status=1` and reloads into the PDF when it is ready (works in the
 *   preview iframe, a new tab and for downloads alike).
 * - One render per key at a time (a lock), however many people open it.
 * - config('reports.pdf_background') = false renders inline on every request and
 *   keeps nothing (tests).
 */
class BackgroundReportPdf
{
    private const DIRECTORY = 'report-pdfs';

    /** A render still running after this long is considered dead and may restart. */
    private const RENDER_SECONDS = 900;

    private const FAILED_SECONDS = 600;

    /**
     * @param  list<string>  $keyParts  everything that changes the printed PDF
     * @param  Closure(): string  $render  the slow part: returns the final PDF bytes
     */
    public function respond(Request $request, string $identity, array $keyParts, Closure $render, string $filename): Response
    {
        $key = self::key($keyParts);
        $path = self::path($identity, $key);

        if ($request->boolean('pdf_status')) {
            return response((string) json_encode(['state' => $this->state($path, $key)]), 200, [
                'Content-Type' => 'application/json',
                'Cache-Control' => 'no-store',
            ]);
        }

        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return $this->pdfResponse((string) $disk->get($path), $filename, $request->boolean('download'));
        }

        if (! config('reports.pdf_background', true)) {
            // Inline mode renders every time and keeps nothing, exactly like before.
            return $this->pdfResponse($render(), $filename, $request->boolean('download'));
        }

        if ($request->boolean('pdf_retry')) {
            $this->cache()->forget(self::failedKey($key));
        }

        if (! $this->cache()->has(self::failedKey($key))) {
            $this->start($identity, $path, $key, $render);
        }

        return response()
            ->view('reports.pdf-waiting', [
                'filename' => $filename,
                'statusUrl' => $request->fullUrlWithQuery(['pdf_status' => 1, 'pdf_retry' => null]),
                'readyUrl' => $request->fullUrlWithQuery(['pdf_status' => null, 'pdf_retry' => null]),
                'retryUrl' => $request->fullUrlWithQuery(['pdf_status' => null, 'pdf_retry' => 1]),
                'failed' => $this->cache()->get(self::failedKey($key)),
            ])
            ->header('Cache-Control', 'no-store');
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
        return sha1(implode("\0", array_map(fn (string $part): string => sha1($part), $keyParts)));
    }

    public static function path(string $identity, string $key): string
    {
        $folder = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $identity), '-');

        return self::DIRECTORY.'/'.$folder.'/'.$key.'.pdf';
    }

    /**
     * @param  Closure(): string  $render
     */
    private function start(string $identity, string $path, string $key, Closure $render): void
    {
        // Atomic: only the first caller renders; a crashed render frees the key after RENDER_SECONDS.
        if (! $this->cache()->add(self::renderingKey($key), now()->getTimestamp(), self::RENDER_SECONDS)) {
            return;
        }

        defer(function () use ($identity, $path, $key, $render): void {
            @ignore_user_abort(true);
            @set_time_limit(0);

            try {
                $this->store($identity, $path, $render());
            } catch (Throwable $exception) {
                Log::error('Background report PDF failed.', ['identity' => $identity, 'error' => $exception->getMessage()]);
                $this->cache()->put(self::failedKey($key), 'PDF gagal dibuat: '.mb_substr($exception->getMessage(), 0, 200), self::FAILED_SECONDS);
            } finally {
                $this->cache()->forget(self::renderingKey($key));
            }
        });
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

    private function state(string $path, string $key): string
    {
        return match (true) {
            Storage::disk('local')->exists($path) => 'ready',
            $this->cache()->has(self::failedKey($key)) => 'failed',
            $this->cache()->has(self::renderingKey($key)) => 'rendering',
            default => 'idle',
        };
    }

    private function pdfResponse(string $pdf, string $filename, bool $download): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /** Shared between the web workers of the server (the file store, like the other report caches). */
    private function cache(): Repository
    {
        return Cache::store('file');
    }

    private static function renderingKey(string $key): string
    {
        return 'report-pdf-rendering:'.$key;
    }

    private static function failedKey(string $key): string
    {
        return 'report-pdf-failed:'.$key;
    }
}
