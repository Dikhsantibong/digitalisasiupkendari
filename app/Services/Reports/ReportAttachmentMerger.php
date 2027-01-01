<?php

namespace App\Services\Reports;

use App\Enums\ReportModule;
use App\Models\ReportAttachment;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Appends supporting document attachments (PDFs and images) stored for a
 * report module, unit/UL, and period onto the end of the main generated PDF.
 *
 * When a report has no attachments, the main PDF bytes are returned untouched.
 */
class ReportAttachmentMerger
{
    public function append(string $mainPdfBytes, ReportModule $module, int $unitId, int $month, int $year): string
    {
        $attachments = ReportAttachment::query()
            ->forReport($module, $unitId, $month, $year)
            ->get();

        if ($attachments->isEmpty()) {
            return $mainPdfBytes;
        }

        // Raises the limits, never lowers them: the render process has 1024M and no time limit.
        OrientationPdfMerger::ensureResources(512, 300);

        $unit = Unit::query()->with('serviceUnit:id,name')->find($unitId);
        $scopeLabel = $module->isPengusahaan()
            ? ($unit?->serviceUnit?->name ?? $unit?->name ?? '')
            : ($unit?->name ?? '');
        $periodLabel = Carbon::createFromDate($year, $month, 1)->locale('id')->translatedFormat('F Y');

        $documents = [$mainPdfBytes];
        $metadata = [null];

        $disk = Storage::disk('local');
        $index = 0;

        foreach ($attachments as $attachment) {
            if (! $disk->exists($attachment->path)) {
                continue;
            }

            $bytes = (string) $disk->get($attachment->path);
            if ($bytes === '') {
                continue;
            }

            $index++;
            $meta = [
                'index' => $index,
                'title' => $attachment->title,
                'originalName' => $attachment->original_name,
                'scopeLabel' => $scopeLabel,
                'periodLabel' => $periodLabel,
            ];

            if ($attachment->isPdf()) {
                $documents[] = $bytes;
                $metadata[] = $meta;
            } elseif ($attachment->isImage()) {
                $imagePdf = $this->renderImageAttachmentPdf($bytes, $attachment->mime_type, $meta);
                if ($imagePdf !== '') {
                    $documents[] = $imagePdf;
                    $metadata[] = $meta;
                }
            }
        }

        if (count($documents) <= 1) {
            return $mainPdfBytes;
        }

        return $this->mergePdfDocuments($documents, $metadata);
    }

    /**
     * Appends PDF files that are no ReportAttachment (the IK and hasil ukur of
     * the Laporan UP Kendari) onto the end of the main PDF, in the given order.
     *
     * @param  list<array{bytes: string, title: string, originalName: string, scopeLabel: string, periodLabel: string}>  $files
     */
    public function appendPdfs(string $mainPdfBytes, array $files): string
    {
        $documents = [$mainPdfBytes];
        $metadata = [null];

        foreach ($files as $file) {
            if ($file['bytes'] === '') {
                continue;
            }

            $documents[] = $file['bytes'];
            unset($file['bytes']);
            $metadata[] = ['index' => count($metadata), ...$file];
        }

        return count($documents) === 1 ? $mainPdfBytes : $this->mergePdfDocuments($documents, $metadata);
    }

    /**
     * Converts an image attachment into a single A4 portrait PDF page.
     *
     * @param  array{index: int, title: string, originalName: string, scopeLabel: string, periodLabel: string}  $meta
     */
    private function renderImageAttachmentPdf(string $imageBytes, string $mimeType, array $meta): string
    {
        $renderMime = $mimeType;
        $renderBytes = $imageBytes;

        // DomPDF handles PNG/JPEG natively; convert WebP to PNG when GD supports it.
        if ($mimeType === 'image/webp' && function_exists('imagecreatefromwebp') && function_exists('imagepng')) {
            $gd = @imagecreatefromwebp('data://image/webp;base64,'.base64_encode($imageBytes));
            if ($gd !== false) {
                ob_start();
                imagepng($gd);
                $pngBytes = (string) ob_get_clean();
                imagedestroy($gd);

                if ($pngBytes !== '') {
                    $renderMime = 'image/png';
                    $renderBytes = $pngBytes;
                }
            }
        }

        $dataUri = 'data:'.$renderMime.';base64,'.base64_encode($renderBytes);

        return (string) Pdf::loadView('reports.attachment-image-pdf', [
            ...$meta,
            'dataUri' => $dataUri,
        ])->setPaper('a4', 'portrait')->output();
    }

    /**
     * Merges the main PDF followed by all attachment PDFs using pypdfium2
     * when available, falling back to pure-PHP FPDI.
     *
     * @param  list<string>  $documents
     * @param  list<array{index: int, title: string, originalName: string, scopeLabel: string, periodLabel: string}|null>  $metadata
     */
    private function mergePdfDocuments(array $documents, array $metadata): string
    {
        $prefix = $this->pdfiumCommandPrefix();
        if ($prefix !== null) {
            $merged = $this->mergeWithPdfium($prefix, $documents);
            if ($merged !== null) {
                return $merged;
            }
        }

        return $this->mergeWithFpdi($documents, $metadata);
    }

    private function pdfiumCommandPrefix(): ?string
    {
        static $resolved = false;
        static $prefix = null;

        if ($resolved) {
            return $prefix;
        }
        $resolved = true;

        foreach (['pypdfium2', 'python -m pypdfium2', 'python3 -m pypdfium2'] as $candidate) {
            $output = [];
            $code = 1;
            @exec($candidate.' --version 2>&1', $output, $code);
            if ($code === 0) {
                $prefix = $candidate;

                return $prefix;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $documents
     */
    private function mergeWithPdfium(string $prefix, array $documents): ?string
    {
        $tempFiles = [];
        $outputFile = null;
        $tempDir = sys_get_temp_dir();

        try {
            foreach ($documents as $content) {
                if ($content === '') {
                    continue;
                }
                $base = tempnam($tempDir, 'rep_att_');
                if ($base === false) {
                    return null;
                }
                @unlink($base);
                $file = $base.'.pdf';
                file_put_contents($file, $content);
                $tempFiles[] = $file;
            }

            if ($tempFiles === []) {
                return null;
            }

            $outBase = tempnam($tempDir, 'rep_att_out_');
            if ($outBase === false) {
                return null;
            }
            @unlink($outBase);
            $outputFile = $outBase.'.pdf';

            $inputsArg = implode(' ', array_map('escapeshellarg', $tempFiles));
            $cmd = $prefix.' arrange '.$inputsArg.' -o '.escapeshellarg($outputFile).' 2>&1';

            $output = [];
            $returnCode = 1;
            @exec($cmd, $output, $returnCode);

            if ($returnCode === 0 && file_exists($outputFile) && filesize($outputFile) > 0) {
                $merged = (string) file_get_contents($outputFile);
                if (str_starts_with($merged, '%PDF')) {
                    return $merged;
                }
            }

            return null;
        } catch (\Throwable) {
            return null;
        } finally {
            foreach ($tempFiles as $file) {
                @unlink($file);
            }
            if ($outputFile !== null) {
                @unlink($outputFile);
            }
        }
    }

    /**
     * Pure-PHP FPDI fallback; catches exotic/compressed attachment PDF parse
     * errors and emits a clean notice page instead of failing with HTTP 500.
     *
     * @param  list<string>  $documents
     * @param  list<array{index: int, title: string, originalName: string, scopeLabel: string, periodLabel: string}|null>  $metadata
     */
    private function mergeWithFpdi(array $documents, array $metadata): string
    {
        $fpdi = new Fpdi;
        $fpdi->SetAutoPageBreak(false);

        foreach ($documents as $idx => $content) {
            if ($content === '') {
                continue;
            }

            try {
                $this->appendPdfWithFpdi($fpdi, $content);
            } catch (\Throwable $e) {
                if ($idx === 0 || ($metadata[$idx] ?? null) === null) {
                    throw $e;
                }

                $fallback = (string) Pdf::loadView('reports.attachment-fallback-pdf', $metadata[$idx])
                    ->setPaper('a4', 'portrait')
                    ->output();

                $this->appendPdfWithFpdi($fpdi, $fallback);
            }
        }

        return (string) $fpdi->Output('S');
    }

    private function appendPdfWithFpdi(Fpdi $fpdi, string $content): void
    {
        $count = $fpdi->setSourceFile(StreamReader::createByString($content));
        for ($page = 1; $page <= $count; $page++) {
            $tpl = $fpdi->importPage($page);
            $size = $fpdi->getTemplateSize($tpl);
            $fpdi->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $fpdi->useTemplate($tpl);
            SectionPdfRenderer::keepAlive();
        }
    }
}
