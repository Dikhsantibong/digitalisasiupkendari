<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * A PDF opened in a tab is made on the spot, and until its first byte arrives
 * the browser shows an empty white tab (user, 2026-12-23: "jangan tampilkan
 * halaman kosong tanpa sebab"). The first request for it therefore answers at
 * once with a page of shimmering sheets, which asks for the same address again
 * with {@see self::READY}; the browser keeps that page on screen until the PDF
 * is there.
 *
 * Only for a tab: the preview iframe, `fetch`, downloads (they stay on the page
 * that started them) and browsers without Sec-Fetch headers go straight on.
 * It runs before the session starts, so the extra request costs nothing, and
 * takes its parameter off again, so nothing after it sees another address.
 */
class ShowPdfWaitingPage
{
    public const READY = '_muat';

    /** Tells the waiting page that its PDF was sent: when the browser saves the file instead of showing it, the page is still there. */
    public const SENT_COOKIE = 'pdf_terkirim';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query->has(self::READY)) {
            $token = $request->query->getAlnum(self::READY);
            $this->forgetParameter($request);
            $response = $next($request);

            if (str_starts_with((string) $response->headers->get('Content-Type'), 'application/pdf')) {
                $response->headers->setCookie(Cookie::create(self::SENT_COOKIE, $token, time() + 60, secure: $request->isSecure(), httpOnly: false, sameSite: Cookie::SAMESITE_LAX));
            }

            return $response;
        }

        if (! $this->opensPdfInTab($request)) {
            return $next($request);
        }

        $token = Str::random(12);
        $query = ltrim($request->server->get('QUERY_STRING', '').'&'.self::READY.'='.$token, '&');

        return response()
            ->view('reports.pdf-loading', [
                'url' => $request->getBaseUrl().$request->getPathInfo().'?'.$query,
                'sentCookie' => self::SENT_COOKIE.'='.$token,
            ])
            ->header('Cache-Control', 'no-store')
            ->header('Vary', 'Sec-Fetch-Dest');
    }

    private function opensPdfInTab(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->headers->get('Sec-Fetch-Dest') === 'document'
            && ! $request->boolean('download')
            && preg_match('~/(?:[\w-]+-)?pdf$~', $request->getPathInfo()) === 1;
    }

    private function forgetParameter(Request $request): void
    {
        $request->query->remove(self::READY);
        $request->server->set('QUERY_STRING', implode('&', array_filter(
            explode('&', (string) $request->server->get('QUERY_STRING')),
            fn (string $pair): bool => ! str_starts_with($pair, self::READY.'='),
        )));
    }
}
