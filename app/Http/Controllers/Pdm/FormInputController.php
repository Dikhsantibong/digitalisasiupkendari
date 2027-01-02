<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\HandlesPdmInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operator\PresenceRecorder;
use App\Services\Pdm\PdmFormDocuments;
use App\Services\Pdm\PdmFormulirRecap;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\PdmForms\PdmForm;
use App\Support\PdmForms\PdmForms;
use App\Support\RequiredEvidence;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One controller for every generic PdM input form ({@see PdmForms}): Checklist
 * 5S5R, Kualitas Air Pendingin, Kualitas Pelumas, Vibrasi, Kontrol Material,
 * Patrol Check PdM and Checklist Patrol Check. Per-machine forms
 * keep one document per machine (`machine_id`). Each form has its own page
 * resources/js/pages/pdm/input/{form}/index.tsx (rendering the shared
 * components/pdm/form-input-page.tsx) and its PDF
 * resources/views/pdm/input/{form}-pdf.blade.php.
 */
class FormInputController extends Controller
{
    use HandlesPdmInput;
    use RendersReportPdf;

    public function __construct(
        private readonly PdmFormDocuments $documents,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request, string $form): Response
    {
        $definition = $this->definition($form);
        [$units, $unit, $month, $year] = $this->pdmFormReadTarget($request, $definition);

        if ($definition->recapOf() !== null) {
            return $this->recapPage($request, $definition, $units, $unit, $month, $year);
        }

        [$machines, $machine] = $this->machine($definition, $unit, $request);

        $perDayProps = [];
        $subject = $this->subject($machine);
        $day = null;
        if ($definition->perDay()) {
            $calendar = $this->documents->daySummaries($definition, $unit, $month, $year);
            $day = $this->resolveDayForIndex($request, $calendar['saved_days'], $month, $year);
            $subject = PdmForm::dateSubject($year, $month, $day);
            $perDayProps = [
                'days' => $calendar['days'],
                'saved_days' => $calendar['saved_days'],
                'has_saved' => $calendar['saved_days'] !== [],
            ];
        }

        return Inertia::render("pdm/input/{$definition->key()}/index", [
            'form' => $definition->toArray(),
            'kop_lines' => $definition->kopLines($unit->name),
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => [
                'unit_id' => $unit->id,
                'month' => $month,
                'year' => $year,
                'machine_id' => $machine?->id,
                ...($definition->perDay() ? ['day' => $day] : []),
            ],
            'options' => $this->pdmFilterOptions($units) + [
                'machines' => $machines->map(fn (Machine $m): array => ['id' => $m->id, 'name' => $m->name])->values()->all(),
            ],
            'document' => $this->documents->load($definition, $unit, $month, $year, $subject, $machine),
            'can_write' => $this->canWriteForm($request->user(), $definition),
            ...$perDayProps,
        ]);
    }

    public function store(Request $request, string $form): RedirectResponse
    {
        $definition = $this->definition($form);
        // A recap is read-only: its numbers are saved in the Formulir PdM.
        abort_if($definition->recapOf() !== null, 404);
        [$unit, $month, $year] = $this->pdmFormWriteTarget($request, $definition);
        [, $machine] = $this->machine($definition, $unit, $request);

        $rules = [
            'header' => ['nullable', 'array'],
            'rows' => ['nullable', 'array'],
            ...($definition->perDay() ? ['day' => ['nullable', 'integer', 'between:1,31']] : []),
        ];
        foreach ($definition->fields() as $field) {
            $rules["header.{$field['key']}"] = ($field['type'] ?? 'text') === 'images'
                ? ['nullable', 'array']
                : ['nullable', 'string', ($field['type'] ?? 'text') === 'textarea' ? 'max:5000' : 'max:255'];
            if (($field['type'] ?? 'text') === 'images') {
                $rules["header.{$field['key']}.*"] = ['string', 'max:255'];
                $rules["uploads.{$field['key']}"] = ['nullable', 'array', 'max:10'];
                $rules["uploads.{$field['key']}.*"] = ['image', 'max:5120'];
            }
        }
        foreach ($definition->sections() as $section) {
            $rules["rows.{$section['key']}"] = ['nullable', 'array', 'max:200'];
            foreach ($section['columns'] as $column) {
                $rules["rows.{$section['key']}.*.{$column['key']}"] = match ($column['type'] ?? 'text') {
                    'number' => ['nullable', 'numeric'],
                    'date' => ['nullable', 'date'],
                    'select' => ['nullable', 'string', 'max:255'],
                    'check' => ['nullable', 'in:0,1'],
                    'image' => ['nullable', 'string', 'max:255'],
                    default => ['nullable', 'string', 'max:1000'],
                };
                if (($column['type'] ?? 'text') === 'image') {
                    $rules["row_uploads.{$section['key']}.*.{$column['key']}"] = ['nullable', 'image', 'max:5120'];
                }
            }
        }
        $validated = $request->validate($rules);
        $validated['rows'] = $this->keepOneTickPerGroup($definition, (array) ($validated['rows'] ?? []));

        $uploads = [];
        foreach ((array) $request->file('uploads', []) as $field => $files) {
            $uploads[$field] = array_values(array_filter((array) $files));
        }

        $rowUploads = [];
        foreach ((array) $request->file('row_uploads', []) as $sectionKey => $sectionFiles) {
            if (! is_array($sectionFiles)) {
                continue;
            }
            foreach ($sectionFiles as $rowIdx => $cols) {
                if (! is_array($cols)) {
                    continue;
                }
                foreach ($cols as $colKey => $file) {
                    if ($file instanceof UploadedFile) {
                        $rowUploads[$sectionKey][(int) $rowIdx][$colKey] = $file;
                    }
                }
            }
        }

        $day = $definition->perDay() ? $this->resolveDayForStore($request, $definition, $month, $year) : null;
        $subject = $definition->perDay()
            ? PdmForm::dateSubject($year, $month, (int) $day)
            : $this->subject($machine);

        // The foto of the form is required (user, 2026-12-28).
        $saved = $this->documents->findDocument($definition, $unit, $month, $year, $subject);
        $prefix = "pdm/{$definition->key()}/{$unit->id}/";
        $imageColsBySection = [];
        foreach ($definition->sections() as $section) {
            $imageColsBySection[$section['key']] = array_column(
                array_filter($section['columns'], fn (array $c): bool => ($c['type'] ?? 'text') === 'image'),
                'key',
            );
        }
        $hasRowImages = $rowUploads !== [];
        if (! $hasRowImages) {
            foreach ((array) ($validated['rows'] ?? []) as $sectionKey => $sectionRows) {
                $cols = $imageColsBySection[$sectionKey] ?? [];
                if ($cols === [] || ! is_array($sectionRows)) {
                    continue;
                }
                foreach ($sectionRows as $row) {
                    foreach ($cols as $colKey) {
                        $val = $row[$colKey] ?? null;
                        if (is_string($val) && str_starts_with($val, $prefix)) {
                            $hasRowImages = true;
                            break 3;
                        }
                    }
                }
            }
        }
        $savedHasRowImages = false;
        if ($saved !== null && array_filter($imageColsBySection) !== []) {
            $savedHasRowImages = $saved->items()->get(['section', 'data'])->contains(function ($item) use ($imageColsBySection, $prefix): bool {
                $data = (array) $item->data;
                foreach ($imageColsBySection[$item->section] ?? [] as $colKey) {
                    $val = $data[$colKey] ?? null;
                    if (is_string($val) && str_starts_with($val, $prefix)) {
                        return true;
                    }
                }

                return false;
            });
        }
        $photoFields = array_filter($definition->fields(), fn (array $field): bool => ($field['type'] ?? 'text') === 'images');
        if ($photoFields !== []) {
            $evidence = new RequiredEvidence(EvidenceInput::from("pdm-{$definition->key()}"));
            foreach ($photoFields as $field) {
                $evidence->photo(
                    "uploads.{$field['key']}",
                    '',
                    array_filter((array) ($validated['header'][$field['key']] ?? [])) !== [] || ($uploads[$field['key']] ?? []) !== [] || $hasRowImages,
                    $saved !== null && empty($saved->header[$field['key']] ?? []) && ! $savedHasRowImages,
                );
            }
            $evidence->validate();
        }

        $this->documents->save(
            $definition, $unit, $month, $year, $subject,
            (array) ($validated['header'] ?? []), (array) ($validated['rows'] ?? []), $uploads, $request->user()->id,
            $rowUploads,
        );

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan {$definition->title()} {$unit->name} {$month}/{$year}"
                .($definition->perDay() ? " ({$subject})" : ($machine ? " ({$machine->name})" : '')),
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$definition->title()} berhasil disimpan."]);

        if ($definition->perDay()) {
            return to_route('pdm.input.forms.index', [
                'form' => $definition->key(),
                'unit_id' => $unit->id,
                'month' => $month,
                'year' => $year,
                'day' => $day,
            ]);
        }

        return back();
    }

    public function destroy(Request $request, string $form): RedirectResponse
    {
        $definition = $this->definition($form);
        abort_unless($definition->perDay(), 404);
        [$unit, $month, $year] = $this->pdmFormWriteTarget($request, $definition);

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $validated = $request->validate([
            'day' => ['required', 'integer', "between:1,{$daysInMonth}"],
        ]);
        $day = (int) $validated['day'];
        $subject = PdmForm::dateSubject($year, $month, $day);

        if ($this->documents->delete($definition, $unit, $month, $year, $subject)) {
            $this->activityLogger->log(
                ActivityEvent::Deleted,
                "Menghapus {$definition->title()} {$unit->name} {$month}/{$year} ({$subject})",
                $unit,
                unit: $unit->id,
            );
            Inertia::flash('toast', ['type' => 'success', 'message' => "Data {$definition->title()} tanggal {$subject} berhasil dihapus."]);
        }

        return to_route('pdm.input.forms.index', [
            'form' => $definition->key(),
            'unit_id' => $unit->id,
            'month' => $month,
            'year' => $year,
            'day' => $day,
        ]);
    }

    public function pdf(Request $request, string $form): HttpResponse
    {
        $definition = $this->definition($form);
        [, $unit, $month, $year] = $this->pdmFormReadTarget($request, $definition);
        [, $machine] = $definition->recapOf() !== null
            ? [null, $this->recapMachine($unit, $request)]
            : $this->machine($definition, $unit, $request);

        $subject = null;
        $daySuffix = '';
        if ($definition->perDay() && $request->filled('day')) {
            $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
            $day = max(1, min($daysInMonth, $request->integer('day')));
            $subject = PdmForm::dateSubject($year, $month, $day);
            $daySuffix = sprintf('_%02d', $day);
        }

        $filename = sprintf('%s_%s%s_%02d_%d.pdf', str_replace(' ', '_', $definition->title()), str_replace(' ', '_', $unit->name), $daySuffix, $month, $year);

        return response($this->renderPdf($definition, $unit, $month, $year, $machine, $subject), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /**
     * The form's PDF bytes for one document (or all saved days of a per-day form).
     */
    private function renderPdf(PdmForm $definition, Unit $unit, int $month, int $year, ?Machine $machine, ?string $subject = null): string
    {
        [$view, $data] = $this->pdfView($definition, $unit, $month, $year, $machine, true, $subject);

        return $this->renderReportPdf($view, $data, $definition->orientation());
    }

    /**
     * The form's PDF view and its data for one document (per machine for
     * per-machine forms; single day or full month for per-day forms) — shared
     * by the PDF and the editable Laporan PdM.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(PdmForm $definition, Unit $unit, int $month, int $year, ?Machine $machine, bool $embedImages = true, ?string $subject = null): array
    {
        if (($source = $definition->recapOf()) !== null) {
            return ['pdm.input.rekap-pdf', [
                'form' => $definition,
                'unit' => $unit,
                'machine' => $machine,
                'periodLabel' => Indonesian::monthName($month).' '.$year,
                'recap' => app(PdmFormulirRecap::class)->build($source, $unit, $month, $year, $machine?->id),
                ...JadwalPdf::logos(),
            ]];
        }

        if ($definition->perDay()) {
            if ($subject !== null) {
                $docs = [$this->documents->load($definition, $unit, $month, $year, $subject, null, embedImages: $embedImages)];
            } else {
                $docs = $this->documents->saved($definition, $unit, $month, $year, embedImages: $embedImages);
                if ($docs === []) {
                    $docs = [$this->documents->load($definition, $unit, $month, $year, PdmForm::dateSubject($year, $month, 1), null, embedImages: $embedImages)];
                }
            }

            return ["pdm.input.{$definition->key()}-pdf", [
                'form' => $definition,
                'unit' => $unit,
                'machine' => null,
                'periodLabel' => Indonesian::monthName($month).' '.$year,
                'document' => $docs[0],
                'documents' => $docs,
                ...JadwalPdf::logos(),
            ]];
        }

        return ["pdm.input.{$definition->key()}-pdf", [
            'form' => $definition,
            'unit' => $unit,
            'machine' => $machine,
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'document' => $this->documents->load($definition, $unit, $month, $year, $this->subject($machine), $machine, embedImages: $embedImages),
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * `check` columns sharing an `exclusive` group (Ya / Tidak / N/A) keep only
     * the first tick of a row; unticked boxes are stored as empty.
     *
     * @param  array<string, mixed>  $rows
     * @return array<string, mixed>
     */
    private function keepOneTickPerGroup(PdmForm $definition, array $rows): array
    {
        foreach ($definition->sections() as $section) {
            $checks = array_values(array_filter($section['columns'], fn (array $c): bool => ($c['type'] ?? 'text') === 'check'));
            if ($checks === [] || ! isset($rows[$section['key']]) || ! is_array($rows[$section['key']])) {
                continue;
            }

            foreach ($rows[$section['key']] as $index => $row) {
                $taken = [];
                foreach ($checks as $column) {
                    $ticked = ($row[$column['key']] ?? null) === '1';
                    $group = $column['exclusive'] ?? null;
                    if ($ticked && $group !== null && isset($taken[$group])) {
                        $ticked = false;
                    }
                    if ($ticked && $group !== null) {
                        $taken[$group] = true;
                    }
                    $rows[$section['key']][$index][$column['key']] = $ticked ? '1' : null;
                }
            }
        }

        return $rows;
    }

    private function definition(string $form): PdmForm
    {
        $definition = PdmForms::find($form);
        abort_if($definition === null, 404);

        return $definition;
    }

    /**
     * The unit's machines and the selected one (per-machine forms only).
     *
     * @return array{0: Collection<int, Machine>, 1: Machine|null}
     */
    private function machine(PdmForm $definition, Unit $unit, Request $request): array
    {
        if (! $definition->perMachine()) {
            return [new Collection, null];
        }

        $machines = Machine::query()->where('unit_id', $unit->id)->orderBy('name')->get(['id', 'name', 'type', 'unit_id']);
        $machine = $machines->firstWhere('id', $request->integer('machine_id')) ?? $machines->first();

        return [$machines, $machine];
    }

    private function subject(?Machine $machine): string
    {
        return $machine ? (string) $machine->id : '';
    }

    /**
     * Resolve the active day for per-day forms on GET index:
     * explicit ?day= > today (if saved) > latest saved day > today (in current month) > 1.
     *
     * @param  list<array<string, mixed>>  $savedDays
     */
    private function resolveDayForIndex(Request $request, array $savedDays, int $month, int $year): int
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        if ($request->filled('day')) {
            return max(1, min($daysInMonth, $request->integer('day')));
        }

        $today = Carbon::today(PresenceRecorder::TIMEZONE);
        $isCurrentMonth = (int) $today->year === $year && (int) $today->month === $month;
        $savedDayNums = array_map('intval', array_column($savedDays, 'day'));

        if ($savedDayNums !== []) {
            if ($isCurrentMonth && in_array((int) $today->day, $savedDayNums, true)) {
                return (int) $today->day;
            }

            return max($savedDayNums);
        }

        return $isCurrentMonth ? (int) $today->day : 1;
    }

    /**
     * Resolve the target day for per-day forms on POST store:
     * explicit `day` > valid `header.{dateField}` in same month/year > today (in current month) > 1.
     */
    private function resolveDayForStore(Request $request, PdmForm $definition, int $month, int $year): int
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        if ($request->filled('day')) {
            return max(1, min($daysInMonth, $request->integer('day')));
        }

        $rawDate = trim((string) data_get($request->input('header'), $definition->dateField(), ''));
        if ($rawDate !== '') {
            try {
                $parsed = Carbon::parse($rawDate);
                if ((int) $parsed->year === $year && (int) $parsed->month === $month) {
                    return (int) $parsed->day;
                }
            } catch (\Throwable) {
                // Fall back to today / 1 below.
            }
        }

        $today = Carbon::today(PresenceRecorder::TIMEZONE);

        return ((int) $today->year === $year && (int) $today->month === $month) ? (int) $today->day : 1;
    }

    /**
     * Laporan Pengukuran Kualitas Pelumas / Vibrasi (user, 2026-12-11): the recap
     * of every Formulir PdM of the month, all machines unless one is picked.
     *
     * @param  Collection<int, Unit>  $units
     */
    private function recapPage(Request $request, PdmForm $definition, Collection $units, Unit $unit, int $month, int $year): Response
    {
        $machine = $this->recapMachine($unit, $request);
        $source = (string) $definition->recapOf();

        return Inertia::render("pdm/input/{$definition->key()}/index", [
            'form' => $definition->toArray(),
            'kop_lines' => $definition->kopLines($unit->name),
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'machine_id' => $machine?->id],
            'options' => $this->pdmFilterOptions($units) + [
                'machines' => Machine::query()->where('unit_id', $unit->id)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Machine $m): array => ['id' => $m->id, 'name' => $m->name])->values()->all(),
            ],
            'recap' => app(PdmFormulirRecap::class)->build($source, $unit, $month, $year, $machine?->id),
            'formulir_url' => route("pdm.formulir.{$source}.index", ['unit_id' => $unit->id], false),
            'can_write_formulir' => $this->canWriteRecapSource($request->user(), $source),
        ]);
    }

    /** The machine a recap is narrowed to (null = semua mesin). */
    private function recapMachine(Unit $unit, Request $request): ?Machine
    {
        $id = $request->integer('machine_id');

        return $id > 0 ? Machine::query()->where('unit_id', $unit->id)->find($id) : null;
    }

    /**
     * Gate a read (page or PDF) for generic PdM forms, also opening the PdM
     * measurement forms (air-pendingin) and monthly recaps (pelumas, vibrasi)
     * to Pemeliharaan roles.
     *
     * @return array{0: Collection<int, Unit>, 1: Unit, 2: int, 3: int}
     */
    private function pdmFormReadTarget(Request $request, PdmForm $definition): array
    {
        $user = $request->user();
        abort_unless($this->canViewForm($user, $definition), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = Unit::query()->with('serviceUnit')->findOrFail((int) ($request->integer('unit_id') ?: $units->first()->id));
        abort_unless($user->canAccessUnit($unit), 403);

        [$month, $year] = $this->pdmPeriod($request);

        return [$units, $unit, $month, $year];
    }

    /**
     * Gate a write for generic PdM forms, also allowing Pemeliharaan roles to
     * save air-pendingin measurements.
     *
     * @return array{0: Unit, 1: int, 2: int}
     */
    private function pdmFormWriteTarget(Request $request, PdmForm $definition): array
    {
        $user = $request->user();
        abort_unless($this->canWriteForm($user, $definition), 403);

        $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        return [$unit, (int) $request->integer('month'), (int) $request->integer('year')];
    }

    private function canViewForm(User $user, PdmForm $definition): bool
    {
        if ($user->hasPermissionTo(PermissionName::PdmInputView) || $user->hasPermissionTo(PermissionName::PdmLaporanView)) {
            return true;
        }

        return match ($definition->key()) {
            'air-pendingin' => $user->hasPermissionTo(PermissionName::HarInputView)
                || $user->hasPermissionTo(PermissionName::HarPengusahaanView)
                || $this->canWriteForm($user, $definition),
            'pelumas' => $user->hasPermissionTo(PermissionName::HarInputView)
                || $user->hasPermissionTo(PermissionName::HarPengusahaanView)
                || $user->hasPermissionTo(PermissionName::HarLapanganLubeQuality)
                || $this->canWriteRecapSource($user, 'lube-quality'),
            'vibrasi' => $user->hasPermissionTo(PermissionName::HarInputView)
                || $user->hasPermissionTo(PermissionName::HarPengusahaanView)
                || $user->hasPermissionTo(PermissionName::HarLapanganVibration)
                || $this->canWriteRecapSource($user, 'vibration'),
            default => false,
        };
    }

    private function canWriteForm(User $user, PdmForm $definition): bool
    {
        if ($user->hasPermissionTo(PermissionName::PdmInputWrite)) {
            return true;
        }

        if ($definition->key() === 'air-pendingin') {
            return $user->hasPermissionTo(PermissionName::HarInputWrite)
                || $user->hasPermissionTo(PermissionName::HarPengusahaanWrite)
                || $user->hasPermissionTo(PermissionName::HarLapanganAirPendingin);
        }

        return false;
    }

    private function canWriteRecapSource(User $user, string $source): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputWrite)
            || $user->hasPermissionTo(PermissionName::HarInputWrite)
            || $user->hasPermissionTo(PermissionName::HarPengusahaanWrite)
            || $user->hasPermissionTo('har.lapangan.'.str_replace('-', '_', $source));
    }
}
