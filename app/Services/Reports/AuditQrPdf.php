<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\Log;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Throwable;

/**
 * Stamps a compact verifiable audit QR barcode at the bottom-right corner of
 * every page of any generated PDF while preserving page sizes, orientations,
 * and existing content/watermarks.
 */
class AuditQrPdf extends Fpdi
{
    private const BOX_WIDTH_MM = 11.5;

    private const BOX_HEIGHT_MM = 13.0;

    private const CORNER_MARGIN_MM = 1.8;

    private const QR_SIZE_MM = 10.0;

    /**
     * @return array{pdf: string, pages: int}
     */
    public static function stamp(string $pdfContent, string $verifyUrl, string $code, DocumentAuditQrService $qrService): array
    {
        $qrFile = tempnam(sys_get_temp_dir(), 'audit_qr_');
        if ($qrFile === false) {
            return ['pdf' => $pdfContent, 'pages' => self::pageCount($pdfContent)];
        }

        $qrPngPath = $qrFile.'.png';
        @unlink($qrFile);

        try {
            $pngBytes = $qrService->qrPngBytes($verifyUrl);
            if ($pngBytes === '' || @file_put_contents($qrPngPath, $pngBytes) === false) {
                return ['pdf' => $pdfContent, 'pages' => self::pageCount($pdfContent)];
            }

            $pdf = new self;
            $pdf->SetAutoPageBreak(false);
            $pdf->SetMargins(0, 0, 0);

            $count = $pdf->setSourceFile(StreamReader::createByString($pdfContent));
            for ($page = 1; $page <= $count; $page++) {
                $template = $pdf->importPage($page);
                $size = $pdf->getTemplateSize($template);
                $width = (float) $size['width'];
                $height = (float) $size['height'];

                $pdf->AddPage($size['orientation'], [$width, $height]);
                $pdf->useTemplate($template);
                $pdf->drawCornerStamp($width, $height, $qrPngPath, $verifyUrl, $code);
            }

            $output = (string) $pdf->Output('S');
            if ($output === '') {
                return ['pdf' => $pdfContent, 'pages' => $count];
            }

            return ['pdf' => $output, 'pages' => $count];
        } catch (Throwable $exception) {
            Log::warning('Audit QR PDF corner stamping skipped.', [
                'code' => $code,
                'error' => $exception->getMessage(),
            ]);

            return ['pdf' => $pdfContent, 'pages' => self::pageCount($pdfContent)];
        } finally {
            @unlink($qrPngPath);
        }
    }

    public static function pageCount(string $pdfContent): int
    {
        try {
            $reader = new self;

            return max(1, $reader->setSourceFile(StreamReader::createByString($pdfContent)));
        } catch (Throwable) {
            return 1;
        }
    }

    private function drawCornerStamp(float $pageWidth, float $pageHeight, string $qrPngPath, string $verifyUrl, string $code): void
    {
        $boxW = self::BOX_WIDTH_MM;
        $boxH = self::BOX_HEIGHT_MM;
        $x = max(0.5, $pageWidth - $boxW - self::CORNER_MARGIN_MM);
        $y = max(0.5, $pageHeight - $boxH - self::CORNER_MARGIN_MM);

        $this->SetFillColor(255, 255, 255);
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.18);
        $this->Rect($x, $y, $boxW, $boxH, 'DF');

        $qrX = $x + ($boxW - self::QR_SIZE_MM) / 2;
        $qrY = $y + 0.55;
        $this->Image($qrPngPath, $qrX, $qrY, self::QR_SIZE_MM, self::QR_SIZE_MM, 'PNG');

        $this->SetFont('Helvetica', 'B', 3.4);
        $this->SetTextColor(71, 85, 105);
        $this->SetXY($x, $qrY + self::QR_SIZE_MM + 0.25);
        $this->Cell($boxW, 1.8, $code, 0, 0, 'C');

        $this->Link($x, $y, $boxW, $boxH, $verifyUrl);
    }
}
