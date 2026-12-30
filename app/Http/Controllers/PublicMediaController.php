<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves user-uploaded evidence photos stored on the `public` disk over an
 * authenticated same-origin route so pages never rely on hardcoded `APP_URL`
 * links or bloat Inertia payloads with base64 strings.
 */
class PublicMediaController extends Controller
{
    /** @var list<string> */
    public const ALLOWED_PREFIXES = [
        'operasi-5s5r/',
        'har-5s5r/',
        'k3-5s5r/',
        'operasi-patrol-check/',
        'operasi-flm/',
        'operasi-ptw/',
        'har-lembar/',
        'logistik/',
        'pdm/',
        'k3/cctv/',
        'k3/fire-alarm/',
        'k3/hydrant/',
        'k3/apd-inventory/',
        'k3/kondisi-k3/',
        'k3/patrol/',
        'up-kendari/formulir/',
    ];

    public static function url(string $path): string
    {
        $clean = ltrim(str_replace('\\', '/', $path), '/');

        return route('media.public', ['path' => $clean], absolute: false);
    }

    public function __invoke(Request $request, string $path): StreamedResponse
    {
        $clean = ltrim(str_replace('\\', '/', $path), '/');

        abort_if(
            $clean === ''
                || str_contains($clean, "\0")
                || str_contains($clean, '..')
                || ! $this->hasAllowedPrefix($clean),
            403,
        );

        $disk = Storage::disk('public');
        abort_unless($disk->exists($clean), 404);

        return $disk->response($clean, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function hasAllowedPrefix(string $path): bool
    {
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
