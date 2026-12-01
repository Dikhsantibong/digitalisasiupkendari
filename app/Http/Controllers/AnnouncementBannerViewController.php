<?php

namespace App\Http\Controllers;

use App\Models\AnnouncementBanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Authenticated delivery & session-scoped dismissal for post-login announcement banners.
 */
class AnnouncementBannerViewController extends Controller
{
    public function image(Request $request, AnnouncementBanner $banner): StreamedResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $canView = $user->isSuperAdmin()
            || ($banner->is_active && $banner->isCurrentlyScheduled() && $banner->matchesUser($user));

        abort_unless($canView, 403);

        abort_if(
            $banner->image_path === null
                || $banner->image_path === ''
                || ! Storage::disk('local')->exists($banner->image_path),
            404,
        );

        return Storage::disk('local')->response($banner->image_path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function dismiss(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tokens' => ['required', 'array', 'min:1', 'max:50'],
            'tokens.*' => ['required', 'string', 'max:64'],
        ]);

        $existing = array_values(array_filter(
            (array) $request->session()->get(AnnouncementBanner::SESSION_DISMISSED_KEY, []),
            'is_string',
        ));

        $merged = array_values(array_unique([...$existing, ...$validated['tokens']]));

        if (count($merged) > 100) {
            $merged = array_slice($merged, -100);
        }

        $request->session()->put(AnnouncementBanner::SESSION_DISMISSED_KEY, $merged);

        return response()->json(['dismissed' => true]);
    }
}
