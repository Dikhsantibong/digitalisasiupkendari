<?php

namespace App\Http\Middleware;

use App\Services\Reports\PdfViewRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Excel of a menu is its PDF laid out on sheets (user, 2026-12-21): a PDF
 * route asked with `?layout=1` answers the page it would print — the HTML, its
 * styles and the paper orientation — as JSON instead of the PDF. The action
 * itself runs unchanged ({@see PdfViewRecorder}), so its access checks, filters
 * and data are exactly those of the PDF. Read by components/export-actions.tsx.
 */
class ExportPdfLayout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || ! $request->boolean('layout')) {
            return $next($request);
        }

        $response = null;
        $page = PdfViewRecorder::record(function () use ($next, $request, &$response): void {
            $response = $next($request);
        });

        // Refused, redirected or failed: the answer of the action itself.
        if ($page === null || ! $response instanceof Response || $response->getStatusCode() !== 200) {
            return $response;
        }

        $html = View::make($page['view'], $page['data'])->render();
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $styles);
        $body = preg_match('#<body[^>]*>(.*)</body>#is', $html, $match) ? $match[1] : $html;

        return response()->json([
            'html' => trim((string) preg_replace('#<(script|style)[^>]*>.*?</\1>#is', '', $body)),
            'styles' => (string) preg_replace('#@page[^{]*\{[^}]*\}#i', '', implode("\n", $styles[1])),
            'orientation' => $page['orientation'],
            'filename' => preg_match('#filename="?([^";]+)"?#', (string) $response->headers->get('Content-Disposition'), $name)
                ? preg_replace('#\.pdf$#i', '', $name[1])
                : 'Dokumen',
        ])->header('Cache-Control', 'no-store');
    }
}
