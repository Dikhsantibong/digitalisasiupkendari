<?php

namespace App\Support;

use App\Services\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Central catalog and renderer for KIT-SIPP HTTP error pages (both Inertia and
 * standalone Blade fallbacks).
 */
class ErrorPage
{
    /** @var list<int> */
    public const HANDLED_STATUSES = [401, 403, 404, 405, 429, 500, 503];

    /** @var list<string> */
    private const DEFAULT_MESSAGES = [
        'This action is unauthorized.',
        'Forbidden',
        'Unauthorized',
        'Too Many Attempts.',
        'Service Unavailable',
        'Method Not Allowed',
        'Not Found',
        'Page Expired',
        'Server Error',
    ];

    /**
     * @return array{
     *     status: int,
     *     badge: string,
     *     title: string,
     *     description: string,
     *     hint: string,
     *     tone: 'danger'|'warning'|'info'
     * }
     */
    public static function definition(int $status): array
    {
        return match ($status) {
            401 => [
                'status' => 401,
                'badge' => 'Belum Masuk',
                'title' => 'Autentikasi Diperlukan',
                'description' => 'Anda perlu masuk terlebih dahulu untuk mengakses halaman ini.',
                'hint' => 'Masuk menggunakan akun KIT-SIPP Anda untuk melanjutkan.',
                'tone' => 'warning',
            ],
            403 => [
                'status' => 403,
                'badge' => 'Akses Ditolak',
                'title' => 'Anda Tidak Memiliki Akses',
                'description' => 'Akun atau peran Anda saat ini tidak memiliki izin untuk membuka halaman atau melakukan tindakan ini.',
                'hint' => 'Periksa kembali hak akses atau hubungi Super Admin untuk penyesuaian Role & Akses bila diperlukan.',
                'tone' => 'danger',
            ],
            404 => [
                'status' => 404,
                'badge' => 'Tidak Ditemukan',
                'title' => 'Halaman Tidak Ditemukan',
                'description' => 'Halaman atau data yang Anda cari tidak tersedia, sudah dipindahkan, atau alamat URL tidak sesuai.',
                'hint' => 'Periksa kembali alamat URL atau kembali melalui menu navigasi aplikasi.',
                'tone' => 'info',
            ],
            405 => [
                'status' => 405,
                'badge' => 'Metode Tidak Diizinkan',
                'title' => 'Permintaan Tidak Didukung',
                'description' => 'Metode akses untuk alamat ini tidak diizinkan oleh sistem.',
                'hint' => 'Buka halaman melalui menu navigasi aplikasi agar permintaan diproses dengan benar.',
                'tone' => 'warning',
            ],
            419 => [
                'status' => 419,
                'badge' => 'Sesi Kedaluwarsa',
                'title' => 'Halaman Telah Kedaluwarsa',
                'description' => 'Token keamanan halaman sudah tidak berlaku karena terlalu lama tidak aktif.',
                'hint' => 'Muat ulang halaman atau masuk kembali untuk melanjutkan pekerjaan Anda.',
                'tone' => 'warning',
            ],
            429 => [
                'status' => 429,
                'badge' => 'Batas Permintaan',
                'title' => 'Terlalu Banyak Permintaan',
                'description' => 'Anda mengirim terlalu banyak permintaan dalam waktu singkat.',
                'hint' => 'Tunggu beberapa saat sebelum mencoba kembali.',
                'tone' => 'warning',
            ],
            500 => [
                'status' => 500,
                'badge' => 'Kesalahan Server',
                'title' => 'Terjadi Kesalahan pada Server',
                'description' => 'Sistem mengalami kendala internal saat memproses permintaan Anda.',
                'hint' => 'Coba muat ulang beberapa saat lagi atau laporkan kode status beserta alamat halaman ke Super Admin.',
                'tone' => 'danger',
            ],
            503 => [
                'status' => 503,
                'badge' => 'Layanan Tidak Tersedia',
                'title' => 'Layanan Sedang Tidak Tersedia',
                'description' => 'Sistem sedang dalam pemeliharaan atau mengalami beban tinggi sementara.',
                'hint' => 'Silakan coba beberapa saat lagi hingga layanan kembali normal.',
                'tone' => 'warning',
            ],
            default => [
                'status' => $status,
                'badge' => 'Terjadi Kesalahan',
                'title' => "Terjadi Kesalahan ({$status})",
                'description' => 'Permintaan Anda tidak dapat diproses saat ini.',
                'hint' => 'Silakan muat ulang halaman atau kembali ke beranda aplikasi.',
                'tone' => 'danger',
            ],
        };
    }

    /**
     * Extract a safe custom message only for status codes meant to explain
     * business rules to the user (403, 429, 503), filtering out Laravel's
     * generic English defaults.
     */
    public static function customDetail(int $status, ?Throwable $exception): ?string
    {
        if (! in_array($status, [403, 429, 503], true)) {
            return null;
        }

        if (! ($exception instanceof HttpExceptionInterface || $exception instanceof AuthorizationException)) {
            return null;
        }

        $message = trim($exception->getMessage());

        if ($message === '' || in_array($message, self::DEFAULT_MESSAGES, true)) {
            return null;
        }

        return $message;
    }

    public static function shouldRenderInertia(Request $request, Response $response): bool
    {
        if ($request->is('api/*')) {
            return false;
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return false;
        }

        if ($response->headers->has('X-Inertia')) {
            return false;
        }

        $status = $response->getStatusCode();

        $allowed = config('app.debug')
            ? [401, 403, 404, 405, 429, 503]
            : self::HANDLED_STATUSES;

        return in_array($status, $allowed, true);
    }

    public static function render(Request $request, Response $response, Throwable $exception): Response
    {
        $status = $response->getStatusCode();
        $definition = self::definition($status);

        $hasSession = $request->hasSession();
        $user = $hasSession ? $request->user() : null;
        $impersonating = $hasSession ? app(Impersonation::class)->isActive($request) : false;

        if ($user !== null) {
            if ($user->usesPortal()) {
                $homeUrl = route('portal.index');
                $homeLabel = 'Ke Portal Pemantauan';
            } else {
                $homeUrl = route('dashboard');
                $homeLabel = 'Ke Dashboard';
            }
        } elseif (in_array($status, [401, 419], true)) {
            $homeUrl = route('login');
            $homeLabel = 'Masuk ke Aplikasi';
        } else {
            $homeUrl = route('home');
            $homeLabel = 'Ke Beranda';
        }

        $rendered = Inertia::render('error', [
            ...$definition,
            'detail' => self::customDetail($status, $exception),
            'path' => $request->getPathInfo(),
            'signed_in' => $user !== null,
            'home_url' => $homeUrl,
            'home_label' => $homeLabel,
            'login_url' => route('login'),
            'impersonating' => $impersonating,
        ])->toResponse($request)->setStatusCode($status);

        if ($response->headers->has('Retry-After')) {
            $rendered->headers->set('Retry-After', (string) $response->headers->get('Retry-After'));
        }

        return $rendered;
    }
}
