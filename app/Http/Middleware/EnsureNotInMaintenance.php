<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use App\Services\MaintenanceMode;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks non-Super-Admin access with a clean 503 maintenance screen whenever
 * Super Admin enables {@see MaintenanceMode}. Allowlists authentication,
 * impersonation-return, session heartbeat and public signature verification so
 * Super Admin can never lock themselves out.
 */
class EnsureNotInMaintenance
{
    private const ALLOWED_ROUTES = [
        'login',
        'login.store',
        'logout',
        'impersonation.stop',
        'session.check',
        'signature.verify',
    ];

    private const ALLOWED_PREFIXES = [
        'two-factor.',
        'passkey',
    ];

    public function __construct(
        private readonly MaintenanceMode $maintenance,
        private readonly Impersonation $impersonation,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->maintenance->isEnabled()) {
            return $next($request);
        }

        if ($request->user()?->isSuperAdmin()) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($routeName !== '' && in_array($routeName, self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if ($routeName !== '' && str_starts_with($routeName, $prefix)) {
                return $next($request);
            }
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'maintenance' => true,
                ...$this->maintenance->publicState(),
            ], 503, [
                'Retry-After' => '300',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        return Inertia::render('maintenance', [
            'maintenance' => $this->maintenance->publicState(),
            'signed_in' => $request->user() !== null,
            'impersonating' => $this->impersonation->isActive($request),
        ])->toResponse($request)
            ->setStatusCode(503)
            ->withHeaders([
                'Retry-After' => '300',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
    }
}
