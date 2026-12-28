<?php

namespace App\Support;

use App\Enums\EmployeePosition;
use Barryvdh\DomPDF\PDF;

/**
 * Every PDF of the app (bound to `dompdf.wrapper` in AppServiceProvider): the
 * TL Ophar reads "TL Operasi B" on the printed page, whatever the page printed
 * — also documents and jabatan texts saved earlier (user, 2026-12-20).
 */
class ReportPdf extends PDF
{
    public function loadHTML(string $string, ?string $encoding = null): PDF
    {
        return parent::loadHTML(PdfText::normalize(EmployeePosition::reportText($string)), $encoding);
    }
}
