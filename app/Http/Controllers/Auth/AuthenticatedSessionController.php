<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController as FortifyAuthenticatedSessionController;

/**
 * Fortify's login controller, with "Keluar" ending only the current device.
 *
 * Fortify's logout cycles the account's single remember token, which signs every
 * other device that was kept signed in with "Ingat saya" out as well (e.g. logging
 * out of the shared control-room PC also logs the operator's phone out). Here
 * logout only clears this browser's session and remember cookie; changing or
 * resetting the password still ends every remembered device ({@see User}).
 * Bound in place of Fortify's controller in FortifyServiceProvider.
 */
class AuthenticatedSessionController extends FortifyAuthenticatedSessionController
{
    /**
     * Destroy an authenticated session on this device only.
     */
    public function destroy(Request $request): LogoutResponse
    {
        if ($this->guard instanceof SessionGuard) {
            $this->guard->logoutCurrentDevice();
        } else {
            $this->guard->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return app(LogoutResponse::class);
    }
}
