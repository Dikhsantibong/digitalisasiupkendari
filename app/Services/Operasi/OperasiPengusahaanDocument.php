<?php

namespace App\Services\Operasi;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\SignatureMarkResolver;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;

/**
 * The Laporan Operasi document: its data (unit,
 * period, signers and the {@see OperasiPengusahaanReport} sections), the text
 * body, styles, letterhead and the spreadsheet grid — the same layout as the
 * Laporan K3 (shared cover & section partials).
 */
class OperasiPengusahaanDocument
{
    public function __construct(
        private readonly OperasiPengusahaanReport $report,
        private readonly OperasiPengusahaanBook $book,
        private readonly ReportSignatories $signatories,
        private readonly SignatureMarkResolver $signatureMarks,
    ) {}

    /**
     * `chapters` are the pages of the text / PDF document (the menus' own
     * pages, {@see OperasiPengusahaanBook}); `pengusahaan` the generic table
     * sections of the spreadsheet mode.
     *
     * @return array{document: array{number: string, title: string}, report: array<string, mixed>, pengusahaan: list<array<string, mixed>>, chapters: list<array<string, mixed>>}
     */
    public function build(Unit $unit, int $month, int $year, User $user): array
    {
        $unit->loadMissing('serviceUnit');

        return [
            'document' => [
                'number' => OperasiPengusahaanReport::documentNumber($unit, $month, $year),
                'title' => 'LAPORAN OPERASI',
            ],
            'report' => [
                'unit' => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'service_unit' => $unit->serviceUnit?->name ?? 'UNIT PELAKSANA PENGENDALIAN PEMBANGKITAN KENDARI',
                ],
                'period' => [
                    'month' => $month,
                    'year' => $year,
                    'label' => Indonesian::monthName($month).' '.$year,
                    'month_name' => Indonesian::monthName($month),
                    'formatted_date' => Carbon::create($year, $month, 1)->endOfMonth()->day.' '.Indonesian::monthName($month).' '.$year,
                ],
                'signatories' => $this->signatoriesPayload($unit, $month, $year, $user),
            ],
            'pengusahaan' => $this->report->sections($unit, $month, $year),
            'chapters' => $this->book->chapters($unit, $month, $year, $user),
        ];
    }

    /**
     * The saved document as shown and printed: without the Lembar Pengesahan
     * page ({@see self::withoutPengesahan()}), any remaining #ttd-pengusahaan
     * block refreshed with the current workflow signature marks.
     */
    public function refreshSignatureBlock(string $html, Unit $unit, int $month, int $year, User $user): string
    {
        $html = self::withoutPengesahan($html);

        if (! str_contains($html, 'ttd-pengusahaan')) {
            return $html;
        }

        $block = View::make('operasi.laporan.partials.pengusahaan-signatures', [
            'signatories' => $this->signatoriesPayload($unit, $month, $year, $user),
        ])->render();

        return preg_replace('/<table\b[^>]*\bid="ttd-pengusahaan"[^>]*>.*?<\/table>/s', $block, $html, 1) ?? $html;
    }

    /**
     * User (2026-12-22): the Laporan Operasi (non project) has no Lembar
     * Pengesahan. Documents saved earlier still hold that page (with its
     * page break): it is left out when shown / printed; the saved HTML is
     * not rewritten.
     */
    public static function withoutPengesahan(string $html): string
    {
        return preg_replace('/<div\b[^>]*\bid="bab-pengesahan"[^>]*>.*?(?=<div\b[^>]*\bid="bab-daftar-isi")/s', '', $html, 1) ?? $html;
    }

    /**
     * Build signatories (Staf Operasi, Team Leader Operasi, Manager UL) along with
     * resolved signature marks (QR/image/text) once each workflow step is signed.
     *
     * @return array<string, array<string, mixed>>
     */
    private function signatoriesPayload(Unit $unit, int $month, int $year, User $user): array
    {
        $workflow = ReportWorkflow::query()
            ->where('module', ReportModule::OperasiPengusahaan)
            ->where('unit_id', $unit->id)
            ->where('month', $month)
            ->where('year', $year)
            ->with(['submitter.employee', 'steps.employee'])
            ->first();

        $active = $workflow !== null && $workflow->status !== ReportStatus::Ditolak;
        $steps = $workflow?->steps?->keyBy('sequence') ?? collect();

        $stepSigner = function (EmployeePosition $position, int $sequence) use ($unit, $active, $steps): array {
            $step = $steps->get($sequence);
            $approver = $this->signatories->approver($unit, $position);
            $mark = ($active && $step instanceof ReportWorkflowStep && $step->signed_at !== null)
                ? $this->signatureMarks->forStep($step, $step->employee, $step->signed_at->toIso8601String())
                : [];

            return [
                'name' => $step?->employee?->name ?? (string) ($approver['employee']?->name ?? ''),
                'position' => EmployeePosition::reportText($step?->position) ?? $approver['position']->reportLabel(),
                ...$mark,
            ];
        };

        $stafMark = ($active && $workflow->submitted_at !== null)
            ? $this->signatureMarks->forSubmission($workflow, $workflow->submitter?->employee, $workflow->submitted_at->toIso8601String())
            : [];

        return [
            'staf' => [
                'name' => $this->preparedBy($unit, $month, $year, $user, $workflow),
                'position' => 'Staf Operasi',
                ...$stafMark,
            ],
            'tl' => $stepSigner(EmployeePosition::TeamLeaderOperasi, 2),
            'manager' => $stepSigner(EmployeePosition::ManagerUl, 3),
        ];
    }

    /**
     * "Dibuat Oleh" (Staf Operasi): the employee who submitted the report,
     * else the Staf Operasi of the unit preparing it now; empty (a dotted
     * line) otherwise — never the jabatan text.
     */
    private function preparedBy(Unit $unit, int $month, int $year, User $user, ?ReportWorkflow $workflow = null): string
    {
        $submitter = $workflow?->submitted_by !== null
            ? $workflow->submitter
            : ReportWorkflow::query()
                ->where('module', ReportModule::OperasiPengusahaan)
                ->where('unit_id', $unit->id)->where('month', $month)->where('year', $year)
                ->whereNotNull('submitted_by')
                ->with('submitter.employee')
                ->first()?->submitter;

        if ($submitter?->employee !== null) {
            return $submitter->employee->name;
        }

        $own = $user->employee;

        return $own !== null && $own->is_active && $own->unit_id === $unit->id && $own->position === 'Staf Operasi' ? $own->name : '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function bodyHtml(array $data): string
    {
        return View::make('operasi.laporan.pengusahaan-body', ['data' => $data])->render();
    }

    /**
     * @param  array<string, mixed>  $data  the build() data, whose chapter styles are included
     */
    public function styles(array $data = []): string
    {
        $css = [];
        foreach ($data['chapters'] ?? [] as $chapter) {
            foreach ($chapter['parts'] as $part) {
                $css[] = $part['css'];
            }
        }

        return View::make('operasi.laporan.pengusahaan-styles', ['chapterCss' => implode(PHP_EOL, $css)])->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function letterhead(array $data): string
    {
        return View::make('operasi.laporan.partials.letterhead', [
            'report' => $data['report'],
            'title' => $data['document']['title'],
        ])->render();
    }

    /**
     * The spreadsheet mode: every section one under another, header & body
     * cells placed around row/col spans (same as the K3 pengusahaan grid).
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, cols: int, col_widths: list<int>, merges: list<array{0: int, 1: int, 2: int, 3: int}>, rows: list<list<array<string, mixed>>>}
     */
    public function grid(array $data): array
    {
        $report = $data['report'];
        $sections = $data['pengusahaan'];
        $rows = [];
        $merges = [];
        $width = 6;
        foreach ($sections as $section) {
            foreach ([...$section['head'], ...$section['rows']] as $line) {
                $width = max($width, (int) array_sum(array_map(fn (array $cell): int => (int) ($cell['c'] ?? 1), $line)));
            }
        }

        $full = function (array $cell) use (&$rows, &$merges, $width): void {
            $rows[] = [$cell];
            $merges[] = [count($rows) - 1, 0, count($rows) - 1, $width - 1];
        };

        $full($this->c((string) $report['unit']['service_unit'], true, 'c'));
        $full($this->c('LAPORAN OPERASI — '.$report['unit']['name'].' · '.$report['period']['label'], true, 'c'));
        $rows[] = [$this->c('')];

        foreach ($sections as $section) {
            $full($this->c("{$section['no']}. {$section['title']}", true));

            $taken = [];
            $lines = [...array_map(fn (array $l): array => [$l, true], $section['head']), ...array_map(fn (array $l): array => [$l, false], $section['rows'])];
            foreach ($lines as $offset => [$line, $isHead]) {
                $r = count($rows);
                $row = [];
                $col = 0;
                foreach ($line as $cell) {
                    while (isset($taken[$offset][$col])) {
                        $row[$col] = $this->c('');
                        $col++;
                    }
                    $span = (int) ($cell['c'] ?? 1);
                    $down = (int) ($cell['r'] ?? 1);
                    $row[$col] = $this->c((string) ($cell['t'] ?? ''), $isHead || ! empty($cell['b']), $isHead ? 'c' : (string) ($cell['a'] ?? 'l'));
                    for ($x = 1; $x < $span; $x++) {
                        $row[$col + $x] = $this->c('');
                    }
                    for ($y = 1; $y < $down; $y++) {
                        for ($x = 0; $x < $span; $x++) {
                            $taken[$offset + $y][$col + $x] = true;
                        }
                    }
                    if ($span > 1 || $down > 1) {
                        $merges[] = [$r, $col, $r + $down - 1, $col + $span - 1];
                    }
                    $col += $span;
                }
                while (isset($taken[$offset][$col])) {
                    $row[$col] = $this->c('');
                    $col++;
                }
                ksort($row);
                $rows[] = array_values($row);
            }

            if ($section['rows'] === []) {
                $full($this->c('Belum diisi pada periode ini.'));
            }
            if ($section['note'] !== null) {
                $full($this->c('Catatan: '.$section['note']));
            }
            $rows[] = [$this->c('')];
        }

        return [
            'name' => 'Laporan Operasi',
            'cols' => $width,
            'col_widths' => [40, 200, ...array_fill(0, max(0, $width - 2), 80)],
            'merges' => $merges,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{t: string, b?: bool, a?: string}
     */
    private function c(string $text, bool $bold = false, string $align = 'l'): array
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
