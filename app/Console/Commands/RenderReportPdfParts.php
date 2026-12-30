<?php

namespace App\Console\Commands;

use App\Services\Reports\SectionPdfRenderer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Worker of SectionPdfRenderer: renders the report sections listed in a manifest
 * (one dompdf document each). Every worker has the same list and takes the next
 * section nobody has claimed. Started by the app itself, never by hand.
 */
#[Signature('reports:render-pdf-parts {manifest : JSON file written by SectionPdfRenderer}')]
#[Description('Render bagian-bagian PDF laporan secara paralel (dipanggil otomatis oleh aplikasi)')]
class RenderReportPdfParts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $manifest = (string) $this->argument('manifest');
        $jobs = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;

        if (! is_array($jobs)) {
            $this->error('Manifest tidak ditemukan atau tidak valid.');

            return self::FAILURE;
        }

        foreach ($jobs as $job) {
            if (! SectionPdfRenderer::claim($job)) {
                continue;
            }

            $started = microtime(true);
            $result = SectionPdfRenderer::renderDocument(
                (string) file_get_contents($job['document']),
                $job['orientation'] === 'landscape' ? 'landscape' : 'portrait',
                array_values(array_map('strval', (array) $job['track'])),
            );

            file_put_contents($job['pdf'], $result['pdf']);
            file_put_contents($job['meta'], (string) json_encode(['pages' => $result['pages'], 'anchors' => $result['anchors'], 'seconds' => round(microtime(true) - $started, 2)]));
        }

        return self::SUCCESS;
    }
}
