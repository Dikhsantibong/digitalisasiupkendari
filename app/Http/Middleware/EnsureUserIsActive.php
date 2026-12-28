<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out accounts that have been deactivated from access management, so a
 * revoked user cannot keep working from an existing session. The same goes for
 * an account whose units are all still closed (user, 2026-12-28): the Super
 * Admin opens a unit in the menu Unit Pembangkit.
 */
class EnsureUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $refusal = match (true) {
            $user === null => null,
            ! $user->is_active => 'Akun Anda dinonaktifkan. Hubungi Super Admin untuk mengaktifkan kembali.',
            $user->isLockedOut() => 'Akses unit Anda belum dibuka. Hubungi Super Admin.',
            default => null,
        };

        if ($refusal !== null) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->refusedResponse($request, $refusal);
        }

        return $next($request);
    }

    private function refusedResponse(Request $request, string $message): Response|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
