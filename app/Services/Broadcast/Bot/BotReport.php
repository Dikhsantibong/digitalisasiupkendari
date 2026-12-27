<?php

namespace App\Services\Broadcast\Bot;

/**
 * A report asked for: its own PDF route, so the page's access rules decide.
 */
final readonly class BotReport
{
    /**
     * @param  string  $title  printed name, "Laporan K3 & Keamanan"
     * @param  string  $place  the unit, or the UL of a laporan per bidang
     * @param  string  $period  "November 2026"
     * @param  string  $pdfUrl  address of the PDF in the application
     */
    public function __construct(
        public string $title,
        public string $place,
        public string $period,
        public string $pdfUrl,
    ) {}

    public function filename(): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', "{$this->title} {$this->place} {$this->period}"), '-').'.pdf';
    }
}
