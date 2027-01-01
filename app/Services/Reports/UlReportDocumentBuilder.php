<?php

namespace App\Services\Reports;

use App\Enums\EmployeePosition;
use App\Models\ServiceUnit;
use App\Models\UlReportDocument;
use App\Models\UlReportStep;
use App\Models\User;
use App\Support\Indonesian;
use App\Support\SafeRegex;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;

/**
 * The editable document of a Laporan UL: its data ({@see UlReport} plus the
 * signers), the text body (Sampul, Daftar Isi, Lembar Pengesahan — not in
 * the Pengusahaan Pembangkit —, one
 * landscape page group per bagian, Status & Kelengkapan), the styles, the
 * spreadsheet letterhead & grid, and the signature block refreshed inside a
 * saved document.
 */
class UlReportDocumentBuilder
{
    /** Bump when the body layout changes: a document saved on an older layout re-renders. */
    public const BODY_VERSION = 1;

    /** First line of the kop (user, 2027-01-02: no "Jasa Pendukung Teknis" in the Laporan UL). */
    public const KOP = 'PLN NUSANTARA POWER UP KENDARI';

    /** The former line, as in the kop and as in the Lembar Pengesahan (followed by the UL). */
    private const FORMER_KOP = ['JASA PENDUKUNG TEKNIS UP KENDARI 11 & 6 SITE - KIT', 'JASA PENDUKUNG TEKNIS 6 SITE - '];

    public function __construct(
        private readonly UlReport $report,
        private readonly UlReportWorkflow $workflow,
    ) {}

    /**
     * @return array{report: array<string, mixed>, document_number: string, tempat_tanggal: string, signatures: string, validation: string}
     */
    public function build(string $kind, ServiceUnit $ul, int $month, int $year, ?UlReportDocument $document, ?User $user = null): array
    {
        return [
            'report' => $this->report->build($kind, $ul, $month, $year),
            'document_number' => self::documentNumber($kind, $ul, $month, $year),
            'tempat_tanggal' => 'Kendari, '.Indonesian::longDate(Carbon::create($year, $month, 1)->addMonth()),
            'signatures' => $this->signatures($ul, $kind, $document, $user),
            'validation' => in_array($kind, UlReportWorkflow::TL_MAKES, true)
                ? 'Laporan ini telah dibuat oleh Team Leader Operasi dan disahkan oleh Manager UL'
                : 'Laporan ini telah diperiksa dan disetujui oleh Team Leader bidang terkait serta disahkan oleh Manager UL',
        ];
    }

    public static function documentNumber(string $kind, ServiceUnit $ul, int $month, int $year): string
    {
        $code = strtoupper((string) ($ul->code ?: str($ul->name)->slug()));

        return sprintf('LAP-UL-%s/%s/%02d/%d', strtoupper($kind === 'pengusahaan' ? 'PGS' : ($kind === 'logistik' ? 'LOG' : 'K3L')), $code, $month, $year);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function bodyHtml(array $data): string
    {
        return View::make('reports.ul-document.body', ['data' => $data])->render();
    }

    public function contentStyles(): string
    {
        return View::make('reports.ul-document.styles')->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function letterhead(array $data): string
    {
        return View::make('reports.ul-document.letterhead', ['data' => $data])->render();
    }

    /**
     * The current signature block (Dibuat Oleh + approvers with their marks).
     */
    public function signatures(ServiceUnit $ul, string $kind, ?UlReportDocument $document, ?User $user = null): string
    {
        $maker = $document?->submitter?->name ?? ($user !== null && UlReport::allows($user) && ! $user->isSuperAdmin() ? $user->name : '');
        $format = fn (?CarbonInterface $at): ?string => $at?->timezone(config('app.timezone'))->format('d/m/Y H:i');

        $approvers = $document !== null && $document->steps->isNotEmpty()
            ? $document->steps->map(fn (UlReportStep $step): array => [
                'caption' => $step->caption,
                'position' => EmployeePosition::reportText($step->position),
                'name' => (string) ($step->employee?->name ?? ''),
                'signed_at' => $format($step->signed_at),
            ])->values()->all()
            : array_map(fn (array $step): array => [
                'caption' => $step['caption'],
                'position' => $step['position']->reportLabel(),
                'name' => (string) ($step['employee']?->name ?? ''),
                'signed_at' => null,
            ], $this->workflow->chain($ul, $kind));

        // Laporan Pengusahaan Pembangkit: the TL Operasi is the maker ("Dibuat Oleh"), the Admin UL is not printed.
        if (in_array($kind, UlReportWorkflow::TL_MAKES, true)) {
            return View::make('reports.ul-document.signatures', ['signers' => array_map(
                fn (array $signer): array => [...$signer, 'caption' => $signer['caption'] === 'Membuat' ? 'Dibuat Oleh' : $signer['caption']],
                $approvers,
            )])->render();
        }

        return View::make('reports.ul-document.signatures', ['signers' => [
            ['caption' => 'Dibuat Oleh', 'position' => 'Admin UL', 'name' => $maker, 'signed_at' => $format($document?->submitted_at)],
            ...$approvers,
        ]])->render();
    }

    /**
     * The line at the foot of every page, with the pembangkit of the report (user, 2027-01-02).
     */
    public static function footer(ServiceUnit $ul): string
    {
        return 'PT PLN NUSANTARA POWER UP KENDARI - LAPORAN UNIT PEMBANGKIT '.mb_strtoupper(self::plantName($ul->name));
    }

    /** "UL PLTD Poasia" → "PLTD Poasia". */
    private static function plantName(string $ulName): string
    {
        return (string) preg_replace('/^UL\s+/i', '', $ulName);
    }

    /**
     * The texts of the Sampul: judul, UL, its unit pembangkit and the periode.
     *
     * @param  array<string, mixed>  $report  {@see UlReport::build()}
     * @return array{title: string, ul: string, units: string, period: string}
     */
    public static function cover(array $report): array
    {
        return [
            'title' => mb_strtoupper((string) $report['title']),
            'ul' => self::plantName((string) $report['ul']['name']),
            'units' => collect($report['units'])->pluck('name')->join(', '),
            'period' => (string) $report['period']['label'],
        ];
    }

    /**
     * A saved document as shown and printed (the saved HTML is not rewritten):
     * one saved with the former Sampul or kop gets the current one, the Indikator
     * Utama has no Perubahan & Penilaian (user, 2027-01-02), and the Laporan
     * Pengusahaan Pembangkit has no Lembar Pengesahan (user, 2026-12-22), so
     * that page and its Daftar Isi row are left out; the other kinds get their
     * signature block brought up to date.
     *
     * @param  array<string, mixed>  $data  {@see self::build()}
     */
    public function savedBody(string $kind, string $html, array $data): string
    {
        $html = self::withCurrentKop($this->withCurrentCover($html, self::cover($data['report'])));
        $html = $this->withoutTrendColumns($html);

        if ($kind === 'pengusahaan') {
            $html = preg_replace('/<div\b[^>]*\bid="sec-3"[^>]*>.*?(?=<div\b[^>]*\bclass="ul-section\b)/s', '', $html, 1) ?? $html;

            return preg_replace('/<tr>\s*<td class="n">[IVX]+\.<\/td>\s*<td[^>]*>\s*LEMBAR PENGESAHAN\s*<\/td>.*?<\/tr>\s*/s', '', $html, 1) ?? $html;
        }

        return $this->withCurrentSignatures($html, $data['signatures']);
    }

    /**
     * The saved spreadsheet as shown and printed, with the current kop line.
     *
     * @param  array<string, mixed>  $grid
     * @return array<string, mixed>
     */
    public function savedGrid(array $grid): array
    {
        array_walk_recursive($grid, function (mixed &$value): void {
            if (is_string($value)) {
                $value = self::withCurrentKop($value);
            }
        });

        return $grid;
    }

    /**
     * The former kop line of a saved document (HTML or a spreadsheet cell)
     * replaced by the current one; a kop changed by hand stays as it is.
     */
    private static function withCurrentKop(string $text): string
    {
        [$kop, $pengesahan] = self::FORMER_KOP;

        return str_replace([e($kop), $kop, $pengesahan], [self::KOP, self::KOP, self::KOP.' - '], $text);
    }

    /**
     * The last two columns (Perubahan & Penilaian) of the Indikator Utama
     * tables of a saved document left out.
     */
    private function withoutTrendColumns(string $html): string
    {
        $at = 0;
        while (($mark = strpos($html, 'Penilaian</th>', $at)) !== false) {
            $from = strrpos($html, '<table', $mark - strlen($html));
            $to = strpos($html, '</table>', $mark);
            if ($from === false || $to === false) {
                break;
            }

            $table = substr($html, $from, $to - $from);
            if (preg_match('/Perubahan<\/th>\s*<th\b[^>]*>Penilaian<\/th>\s*<\/tr>/', $table) === 1) {
                $table = SafeRegex::replace('/(?:<t([hd])\b[^>]*>(?:(?!<\/?t[hdr]\b).)*<\/t\1>\s*){2}(?=<\/tr>)/s', '', $table);
                $html = substr_replace($html, $table, $from, $to - $from);
            }
            $at = $from + strlen($table);
        }

        return $html;
    }

    /**
     * The former Sampul (`k3-cover`) of a saved document replaced by the
     * current one (user, 2026-12-28), with the texts as they were saved.
     *
     * @param  array{title: string, ul: string, units: string, period: string}  $cover
     */
    private function withCurrentCover(string $html, array $cover): string
    {
        $old = strpos($html, 'class="k3-cover"');
        $from = $old === false ? false : strrpos(substr($html, 0, $old), '<div');
        $next = $old === false ? false : strpos($html, 'class="ul-section', $old);
        $to = $next === false ? false : strrpos(substr($html, 0, $next), '<div');
        if ($from === false || $to === false) {
            return $html;
        }

        // The section around the cover, when the editor kept it.
        $section = strrpos(substr($html, 0, $from), '<div');
        if ($section !== false && str_contains(substr($html, $section, $from - $section), 'ul-section')) {
            $from = $section;
        }

        $former = substr($html, $from, $to - $from);
        $text = fn (string $value): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)));
        if (preg_match('/<h1\b[^>]*k3-cover-main-title[^>]*>(.*?)<\/h1>/s', $former, $title) === 1 && $text($title[1]) !== '') {
            $cover['title'] = $text($title[1]);
        }
        preg_match_all('/<td\b[^>]*k3-spec-val[^>]*>(.*?)<\/td>/s', $former, $values);
        $savedValues = $values[1] ?? [];
        foreach (['ul' => '/^UL\s+/i', 'units' => '/^-$/', 'period' => '/^BULAN\s+/i'] as $key => $prefix) {
            $saved = (string) preg_replace($prefix, '', $text(array_shift($savedValues) ?? ''));
            // Printed in capitals before: only a text that was changed by hand differs from the current one.
            if ($saved !== '' && mb_strtoupper($cover[$key]) !== mb_strtoupper($saved)) {
                $cover[$key] = $saved;
            }
        }

        return substr($html, 0, $from).View::make('reports.ul-document.cover', ['cover' => $cover])->render().substr($html, $to);
    }

    /**
     * A saved document with its signature block brought up to date.
     */
    public function withCurrentSignatures(string $html, string $signatures): string
    {
        if (! str_contains($html, 'ul-ttd')) {
            return $html;
        }

        return preg_replace('/<table\b[^>]*\bid="ul-ttd"[^>]*>.*?<\/table>/s', $signatures, $html, 1) ?? $html;
    }

    /**
     * The spreadsheet mode: every table one under another (the charts stay in
     * the text / PDF mode).
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, cols: int, col_widths: list<int>, merges: list<array{0: int, 1: int, 2: int, 3: int}>, rows: list<list<array<string, mixed>>>}
     */
    public function grid(array $data): array
    {
        $report = $data['report'];
        $tables = [];
        foreach ($report['parts'] as $part) {
            if ($part['kpis'] !== []) {
                $tables[] = [
                    'title' => "{$part['title']} — Indikator Utama (Akumulasi UL)",
                    'columns' => ['Indikator', 'Bulan Ini (Akumulasi UL)', 'Rata-rata per Unit', 'Bulan Lalu'],
                    'rows' => array_map(fn (array $kpi): array => [$kpi['label'], $kpi['value'], $kpi['average'] ?? '—', $kpi['previous']], $part['kpis']),
                ];
            }
            if ($part['unit_table'] !== null) {
                $tables[] = $part['unit_table'];
            }
            foreach ($part['sections'] as $section) {
                $tables[] = [...$section, 'title' => "{$part['title']} — {$section['title']}"];
            }
        }
        $tables[] = $report['reports'];
        $tables[] = $report['completeness'];

        $width = max(6, ...array_map(fn (array $t): int => count($t['columns']), $tables));
        $rows = [];
        $merges = [];
        $full = function (string $text, bool $bold = false) use (&$rows, &$merges, $width): void {
            $rows[] = [$this->cell($text, $bold, $bold ? 'c' : 'l')];
            $merges[] = [count($rows) - 1, 0, count($rows) - 1, $width - 1];
        };

        $full(mb_strtoupper($report['ul']['name']), true);
        $full(mb_strtoupper($report['title']).' — '.mb_strtoupper($report['period']['label']), true);
        $rows[] = [$this->cell('')];

        foreach ($tables as $table) {
            $full($table['title'], true);
            $rows[] = array_map(fn (string $column): array => $this->cell($column, true, 'c'), $table['columns']);
            foreach ([...$table['rows'], ...(isset($table['footer']) ? [$table['footer']] : [])] as $row) {
                $rows[] = array_map(fn ($value): array => $this->cell((string) $value), $row);
            }
            $rows[] = [$this->cell('')];
        }

        return [
            'name' => mb_substr($report['title'], 0, 31),
            'cols' => $width,
            'col_widths' => [220, ...array_fill(0, $width - 1, 110)],
            'merges' => $merges,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{t: string, b?: bool, a?: string}
     */
    private function cell(string $text, bool $bold = false, string $align = 'l'): array
    {
        $cell = ['t' => $text];
        if ($bold) {
            $cell['b'] = true;
        }
        if ($align !== 'l') {
            $cell['a'] = $align;
        }

        return $cell;
    }
}
