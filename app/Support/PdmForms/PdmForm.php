<?php

namespace App\Support\PdmForms;

use App\Models\Machine;
use App\Models\PdmFormDocument;
use App\Models\Unit;
use App\Services\Operator\PresenceRecorder;
use App\Services\Pdm\PdmFormulirRecap;
use Illuminate\Support\Carbon;

/**
 * Definition of a generic PdM input form: its letterhead, header/footer
 * fields, sections (columns + default rows) and optional summary. Signatures
 * are left out until the verification flow is built.
 * One definition drives the input page, the store validation, the PDF
 * (resources/views/pdm/input/{key}-pdf.blade.php), the Excel export and the
 * Laporan PdM — add a form by adding a subclass to {@see PdmForms::ALL}.
 *
 * Column: key, label, type (text|number|date|time|select|readonly|check|image), options,
 * group (label spanning adjacent columns), unit (sub-header), width, align,
 * exclusive (check columns of one group allow one tick per row, e.g. Ya/Tidak/N/A).
 * Field: key, label, type (text|date|time|number|textarea|images), position
 * (header|footer), group (heading printed above the field block).
 *
 * @phpstan-type Column array{key: string, label: string, type?: string, options?: list<string>, group?: string, unit?: string, width?: int, align?: string, exclusive?: string}
 * @phpstan-type Field array{key: string, label: string, type?: string, position?: string, group?: string}
 * @phpstan-type Section array{key: string, title: string, note?: string, columns: list<Column>, rows?: list<array<string, string|null>>, blank_rows?: int, fixed?: bool, totals?: list<string>}
 */
abstract class PdmForm
{
    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /**
     * @return list<string>
     */
    abstract public function kopLines(string $unitName): array;

    /**
     * @return list<Section>
     */
    abstract public function sections(): array;

    /** Letterhead background: plain|cyan|navy. */
    public function theme(): string
    {
        return 'plain';
    }

    /** Table header colour: orange|navy|cyan. */
    public function headerColor(): string
    {
        return 'orange';
    }

    public function orientation(): string
    {
        return 'landscape';
    }

    /** Number rows 1..n across all sections instead of restarting per section. */
    public function continuousNumbering(): bool
    {
        return false;
    }

    /** One document per machine (vibrasi, pelumas) instead of per unit. */
    public function perMachine(): bool
    {
        return false;
    }

    /** One document per day (checklist-5s5r, patrol-check-pdm, checklist-patrol-check) using subject = 'YYYY-MM-DD'. */
    public function perDay(): bool
    {
        return false;
    }

    /** Header field key holding the inspection date for per-day forms. */
    public function dateField(): string
    {
        return 'tanggal';
    }

    public static function dateSubject(int $year, int $month, int $day): string
    {
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * Infer the day of month for a saved per-day document (supports legacy subject='').
     */
    public function dayOf(PdmFormDocument $doc): int
    {
        if (preg_match('/^\d{4}-\d{2}-(\d{2})$/', (string) $doc->subject, $matches) && (int) $matches[1] >= 1) {
            return (int) $matches[1];
        }

        $headerDate = trim((string) ($doc->header[$this->dateField()] ?? ''));
        if ($headerDate !== '') {
            try {
                $parsed = Carbon::parse($headerDate);
                if ((int) $parsed->year === (int) $doc->year && (int) $parsed->month === (int) $doc->month) {
                    return (int) $parsed->day;
                }
            } catch (\Throwable) {
                // Fall back to updated_at below.
            }
        }

        if ($doc->updated_at !== null) {
            $local = $doc->updated_at->copy()->timezone(PresenceRecorder::TIMEZONE);
            if ((int) $local->year === (int) $doc->year && (int) $local->month === (int) $doc->month) {
                return (int) $local->day;
            }
        }

        return 1;
    }

    /**
     * Summary metadata displayed in the monthly per-day recap table and mobile cards.
     *
     * @param  array<string, mixed>  $header
     * @param  array<string, list<array<string, string|null>>>  $rows
     * @return array{actor: string, metric_label: string, detail_summary: string, total_items: int, standar_met: int, kinerja_pct: int|null}
     */
    public function dayRecapMeta(array $header, array $rows): array
    {
        return [
            'actor' => '',
            'metric_label' => 'Tersimpan',
            'detail_summary' => '',
            'total_items' => 0,
            'standar_met' => 0,
            'kinerja_pct' => null,
        ];
    }

    /**
     * The Formulir PdM slug this laporan recaps (user, 2026-12-11), or null when
     * the form is typed in. A recap is read-only: {@see PdmFormulirRecap}.
     */
    public function recapOf(): ?string
    {
        return null;
    }

    /**
     * @return list<Field>
     */
    public function fields(): array
    {
        return [];
    }

    /**
     * Default header values before anything is saved.
     *
     * @return array<string, string>
     */
    public function defaults(Unit $unit, int $month, int $year, ?Machine $machine): array
    {
        return [];
    }

    /**
     * An optional summary table computed from the rows, e.g. the 5S5R
     * akumulatif.
     *
     * @param  array<string, list<array<string, string|null>>>  $rows
     * @return array{title: string, columns: list<string>, rows: list<list<string>>}|null
     */
    public function summary(array $rows): ?array
    {
        return null;
    }

    /**
     * Maps a row saved under an older column layout onto the current one
     * before it is shown; the default keeps it as it is.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function upgradeRow(array $data): array
    {
        return $data;
    }

    /**
     * @return Section
     */
    public function section(string $key): array
    {
        foreach ($this->sections() as $section) {
            if ($section['key'] === $key) {
                return $section;
            }
        }

        throw new \InvalidArgumentException("Unknown section [{$key}] in PdM form [{$this->key()}].");
    }

    /**
     * Everything the page and the Excel export need.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key(),
            'title' => $this->title(),
            'description' => $this->description(),
            'orientation' => $this->orientation(),
            'per_machine' => $this->perMachine(),
            'per_day' => $this->perDay(),
            'date_field' => $this->dateField(),
            'continuous_numbering' => $this->continuousNumbering(),
            'header_color' => $this->headerColor(),
            'fields' => $this->fields(),
            'sections' => $this->sections(),
        ];
    }

    /**
     * @return Column
     */
    protected static function col(string $key, string $label, string $type = 'text', array $extra = []): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, ...$extra];
    }

    /**
     * @return Field
     */
    protected static function field(string $key, string $label, string $type = 'text', string $position = 'header', ?string $group = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'type' => $type, 'position' => $position, 'group' => $group], fn ($v): bool => $v !== null);
    }
}
