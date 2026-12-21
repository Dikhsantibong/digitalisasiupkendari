<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\BackgroundReportPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The status and the finished file of a background report PDF, by its key: the
 * waiting page asks here instead of at the report's own URL, which builds the
 * whole report again on every request. The links are signed for the account that
 * was allowed to open the report (BackgroundReportPdf::links).
 */
class ReportPdfFileController extends Controller
{
    public function status(Request $request, BackgroundReportPdf $pdfs, string $folder, string $key): JsonResponse
    {
        $this->authorizeLink($request);

        return response()->json($pdfs->statusOf($folder, $key))->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $folder, string $key, string $filename): Response
    {
        $this->authorizeLink($request);

        $disk = Storage::disk('local');
        $path = BackgroundReportPdf::path($folder, $key);
        abort_unless($disk->exists($path), 404);

        // The key is a hash of the content: the browser may keep the file. Sent as a string,
        // not as a file response: StampDocumentAuditQr puts the audit barcode on it.
        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($request->boolean('download') ? 'attachment' : 'inline', $filename, 'laporan.pdf'),
            'Cache-Control' => 'private, max-age=86400, immutable',
        ]);
    }

    private function authorizeLink(Request $request): void
    {
        abort_unless($request->hasValidSignature(absolute: false) && $request->integer('user') === (int) $request->user()->id, 403);
    }
}
