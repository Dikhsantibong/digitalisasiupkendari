<?php

namespace App\Services\Broadcast\Bot;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;

/**
 * The PDF of a report exactly as this account gets it in the application: its
 * own route is run as that user, so the access rules, the DRAFT watermark, the
 * attachments and the audit barcode are those of the page and exist only there.
 */
class BotReportPdf
{
    /**
     * @return string|null the PDF; null = the application does not give it to this account
     */
    public function of(User $user, BotReport $report): ?string
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $before = ['session.driver' => config('session.driver'), 'reports.pdf_background' => config('reports.pdf_background')];
        $outer = app('request');

        // In an Artisan command nothing has asked for the HTTP kernel yet, and without it the router knows no middleware.
        app(Kernel::class);

        // No session is left behind, and the PDF is made here instead of behind a waiting page (a saved one is still used).
        config(['session.driver' => 'array', 'reports.pdf_background' => false]);
        Auth::setUser($user);

        try {
            $request = Request::create($report->pdfUrl);
            $this->use($request);
            $response = Route::dispatch($request);
            $pdf = (string) $response->getContent();

            return $response->getStatusCode() === 200 && str_starts_with($pdf, '%PDF-') ? $pdf : null;
        } finally {
            Auth::forgetUser();
            $this->use($outer);
            config($before);
        }
    }

    private function use(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }
}
