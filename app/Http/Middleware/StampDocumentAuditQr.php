<?php

namespace App\Http\Middleware;

use App\Services\Reports\AuditQrPdf;
use App\Services\Reports\DocumentAuditCollector;
use App\Services\Reports\DocumentAuditQrService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Stamps a small verifiable activity-log audit QR barcode onto the bottom-right
 * corner of Logsheet Operator PDFs (`operator.logsheet.pdf`) only, and records
 * its contributor & source-activity snapshot. Laporan Project, Laporan
 * Pengusahaan, Laporan UL, SLA, Formulir, Mutasi, and other reports carry no
 * corner audit barcode (user, 2026-12-31).
 */
class StampDocumentAuditQr
{
    public function __construct(
        private readonly DocumentAuditCollector $collector,
        private readonly DocumentAuditQrService $qrService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        if (! $request->routeIs('operator.logsheet.pdf', 'report-pdf.show')) {
            return $response;
        }

        $targetRequest = $this->reportRequest($request);
        if (! $targetRequest->routeIs('operator.logsheet.pdf')) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (! str_contains($contentType, 'application/pdf')) {
            return $response;
        }

        $raw = $response->getContent();
        if (! is_string($raw) || ! str_starts_with($raw, '%PDF-')) {
            return $response;
        }

        try {
            $pageCount = AuditQrPdf::pageCount($raw);
            $snapshot = $this->collector->record($targetRequest, $response, $raw, $pageCount);
            $verifyUrl = $this->qrService->verifyUrl($snapshot);
            $stamped = AuditQrPdf::stamp($raw, $verifyUrl, $snapshot->code, $this->qrService);

            if ($stamped['pages'] > 0 && $stamped['pages'] !== $snapshot->page_count) {
                $snapshot->update(['page_count' => $stamped['pages']]);
            }

            $response->setContent($stamped['pdf']);
            if ($response->headers->has('Content-Length')) {
                $response->headers->set('Content-Length', (string) strlen($stamped['pdf']));
            }
            $response->headers->set('X-Document-Audit-Code', $snapshot->code);
        } catch (Throwable $exception) {
            Log::warning('Failed to record or stamp document audit QR.', [
                'route' => $request->route()?->getName(),
                'error' => $exception->getMessage(),
            ]);
        }

        return $response;
    }

    /**
     * A finished background PDF is opened by its own signed link (`report-pdf.show`):
     * the audit must name the report it was made for, not that link.
     */
    private function reportRequest(Request $request): Request
    {
        $from = (string) $request->query('from');
        if ($from === '' || ! $request->routeIs('report-pdf.show')) {
            return $request;
        }

        $report = Request::create($from);
        try {
            $route = Route::getRoutes()->match($report);
        } catch (HttpExceptionInterface) {
            // No page of the app: nothing to audit, and the PDF itself is fine.
            return $request;
        }

        $report->setRouteResolver(fn (): RoutingRoute => $route);
        $report->setUserResolver($request->getUserResolver());

        return $report;
    }
}
