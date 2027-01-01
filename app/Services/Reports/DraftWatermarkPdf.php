<?php

namespace App\Services\Reports;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Stamps a large, light, diagonal "DRAFT" across every page of a report PDF
 * (user, 2026-12-11): Laporan Project & Laporan per divisi show it until the
 * Manager UL has ratified the report (workflow FINAL), see DraftWatermark.
 *
 * FPDF has no transparency or rotation of its own: an ExtGState (/ca, /CA)
 * keeps the text see-through and a `cm` matrix turns it.
 */
class DraftWatermarkPdf extends Fpdi
{
    public const TEXT = 'DRAFT';

    private const OPACITY = 0.16;

    /** @var array<int, array{parms: string, n?: int}> */
    private array $extGStates = [];

    /**
     * Every page of the PDF with the watermark on top.
     */
    public static function stamp(string $pdfContent): string
    {
        $pdf = new self;
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        $count = $pdf->setSourceFile(StreamReader::createByString($pdfContent));
        for ($page = 1; $page <= $count; $page++) {
            $template = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($template);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template);
            $pdf->drawWatermark((float) $size['width'], (float) $size['height']);
            SectionPdfRenderer::keepAlive();
        }

        return (string) $pdf->Output('S');
    }

    private function drawWatermark(float $width, float $height): void
    {
        $angle = rad2deg(atan2($height, $width));
        $diagonal = sqrt($width ** 2 + $height ** 2);

        // Font size (pt) so the word spans ~70% of the page diagonal.
        $this->SetFont('Helvetica', 'B', 100);
        $fontSize = 100 * ($diagonal * 0.7) / max(1.0, $this->GetStringWidth(self::TEXT));
        $this->SetFont('Helvetica', 'B', $fontSize);
        $textWidth = $this->GetStringWidth(self::TEXT);

        $this->_out('q');
        $this->setAlpha(self::OPACITY);
        $this->_out('0.784 0.118 0.118 rg');

        // Rotate around the page centre (PDF space: origin bottom-left, points).
        $k = $this->k;
        $cx = $width / 2 * $k;
        $cy = $height / 2 * $k;
        $cos = cos(deg2rad($angle));
        $sin = sin(deg2rad($angle));
        $this->_out(sprintf('%.5F %.5F %.5F %.5F %.2F %.2F cm', $cos, $sin, -$sin, $cos, $cx, $cy));

        // Text drawn centred on the (rotated) origin; baseline lowered by ~1/3 of the cap height.
        $this->_out(sprintf('BT /F%d %.2F Tf %.2F %.2F Td (%s) Tj ET',
            $this->CurrentFont['i'], $fontSize, -$textWidth / 2 * $k, -$fontSize * 0.35, self::TEXT));
        $this->_out('Q');
    }

    private function setAlpha(float $alpha): void
    {
        $key = sprintf('/ca %.3F /CA %.3F /BM /Normal', $alpha, $alpha);
        $index = null;
        foreach ($this->extGStates as $i => $state) {
            if ($state['parms'] === $key) {
                $index = $i;
            }
        }
        if ($index === null) {
            $index = count($this->extGStates) + 1;
            $this->extGStates[$index] = ['parms' => $key];
        }

        $this->_out(sprintf('/GS%d gs', $index));
    }

    protected function _putresources()
    {
        foreach ($this->extGStates as $i => $state) {
            $this->_newobj();
            $this->extGStates[$i]['n'] = $this->n;
            $this->_put('<</Type /ExtGState '.$state['parms'].'>>');
            $this->_put('endobj');
        }

        parent::_putresources();
    }

    protected function _putresourcedict()
    {
        parent::_putresourcedict();

        if ($this->extGStates !== []) {
            $this->_put('/ExtGState <<');
            foreach ($this->extGStates as $i => $state) {
                $this->_put('/GS'.$i.' '.$state['n'].' 0 R');
            }
            $this->_put('>>');
        }
    }

    protected function _enddoc()
    {
        if ($this->extGStates !== [] && version_compare($this->PDFVersion, '1.4', '<')) {
            $this->PDFVersion = '1.4';
        }

        parent::_enddoc();
    }
}
