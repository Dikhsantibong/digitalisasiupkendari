<?php

namespace App\Console\Commands;

use App\Services\Reports\BackgroundReportPdf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Renders one report PDF job outside the web server (no PHP-FPM / nginx time
 * limit). Started by BackgroundReportPdf, never by hand.
 */
#[Signature('reports:render-pdf {job : Job file written by BackgroundReportPdf}')]
#[Description('Buat PDF laporan di proses terpisah (dipanggil otomatis oleh aplikasi)')]
class RenderReportPdf extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BackgroundReportPdf $pdfs): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        return $pdfs->runJobFile((string) $this->argument('job')) ? self::SUCCESS : self::FAILURE;
    }
}
