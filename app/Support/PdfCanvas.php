<?php

namespace App\Support;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;

/**
 * dompdf's own canvas, writing through PdfWriter. Set on the document before it
 * is rendered (SectionPdfRenderer).
 */
class PdfCanvas extends CPDF
{
    /**
     * @param  string|array<int, float>  $paper
     */
    public function __construct($paper = 'letter', string $orientation = 'portrait', ?Dompdf $dompdf = null)
    {
        parent::__construct($paper, $orientation, $dompdf);

        $info = $this->_pdf->objects[$this->_pdf->infoObject]['info'];
        $this->_pdf = new PdfWriter(
            [0, 0, $this->_width, $this->_height],
            true,
            $this->_dompdf->getOptions()->getFontCache(),
            $this->_dompdf->getOptions()->getTempDir(),
        );
        $this->_pdf->addInfo($info);
        $this->_pages = [$this->_pdf->getFirstPageId()];
    }
}
