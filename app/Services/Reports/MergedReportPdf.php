<?php

namespace App\Services\Reports;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObjectReference;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfParser\Type\PdfType;
use Throwable;

/**
 * FPDI writer for merged reports: draws the corporate footer (source label +
 * "Halaman X / Y") on every page. FPDF is latin-1, so the label must avoid
 * non-latin1 characters (use a hyphen, not an em dash).
 *
 * The first `$unnumberedPages` pages (e.g. a cover) get no footer and are not
 * counted, so page 1 is the page right after them. `$numberedTotal` is then
 * required, since FPDF's `{nb}` alias can only print the raw page count.
 *
 * Streams that are the same in several sources (the letterhead logos, once per
 * section) are written once, which keeps the file small and quick to load.
 */
class MergedReportPdf extends Fpdi
{
    /** @var array<string, int> content hash of a copied stream => its object number in this PDF */
    private array $copiedStreams = [];

    public function __construct(
        private readonly string $footerLabel,
        private readonly int $unnumberedPages = 0,
        private readonly ?int $numberedTotal = null,
    ) {
        parent::__construct();
    }

    public function Footer(): void
    {
        if ($this->PageNo() <= $this->unnumberedPages) {
            return;
        }

        $this->SetY(-12);
        $this->SetX($this->lMargin);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 6, $this->footerLabel, 0, 0, 'L');

        $total = $this->numberedTotal !== null ? (string) $this->numberedTotal : '{nb}';

        $this->SetY(-12);
        $this->SetX($this->lMargin);
        $this->Cell(max(20.0, $this->GetPageWidth() - $this->lMargin - 16), 6, 'Halaman '.($this->PageNo() - $this->unnumberedPages).' / '.$total, 0, 0, 'R');
    }

    protected function writePdfType(PdfType $value)
    {
        $hash = null;

        if ($value instanceof PdfIndirectObjectReference && ! isset($this->objectMap[$this->currentReaderId][$value->value])) {
            $hash = $this->streamHash($value->value);

            if ($hash !== null && isset($this->copiedStreams[$hash])) {
                $this->objectMap[$this->currentReaderId][$value->value] = $this->copiedStreams[$hash];
                $hash = null;
            }
        }

        parent::writePdfType($value);

        if ($hash !== null) {
            $this->copiedStreams[$hash] = $this->objectMap[$this->currentReaderId][$value->value];
        }
    }

    /**
     * Identifies a stream of the current source by everything it holds; null for
     * other objects, and for streams pointing at further objects (an image with
     * a mask), whose numbers mean nothing in another source.
     */
    private function streamHash(int $objectNumber): ?string
    {
        try {
            $stream = $this->getPdfReader($this->currentReaderId)->getParser()->getIndirectObject($objectNumber)->value;

            if (! $stream instanceof PdfStream) {
                return null;
            }

            $dictionary = serialize($stream->value);

            return str_contains($dictionary, 'PdfIndirectObjectReference') ? null : sha1($dictionary.$stream->getStream());
        } catch (Throwable) {
            return null;
        }
    }
}
