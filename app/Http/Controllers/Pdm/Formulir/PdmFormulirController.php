<?php

namespace App\Http\Controllers\Pdm\Formulir;

use App\Enums\ActivityEvent;
use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdm\FormulirHubController;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\ReportSignatories;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * A Formulir PdM (Prelube Test, Hydrotest, Clearance Valve …): one record per
 * unit + machine + test date. Moved from Akses 2 — Pengusahaan HAR to the PdM
 * module (user, 2026-12-03, fase 1): opened with pdm.input.view, saved with
 * pdm.input.write; the data (tables, models, PDF builders) is unchanged.
 *
 * The page edits the measured data and the Data Mesin block (taken from
 * Master Mesin for a new formulir, then kept as the formulir's own copy —
 * never written back to the master). The kop (document number, revision,
 * effective date) is static per formulir, the signatories are the unit's
 * Manager UL, Team Leader Pemeliharaan and Staf Pemeliharaan, and the PDF is
 * always rendered from the data by the formulir's PDF builder — no page
 * settings or free-HTML edits.
 */
abstract class PdmFormulirController extends Controller
{
    public function __construct(protected readonly ActivityLogger $activityLogger) {}

    /** URL / page slug: route {FormulirHubController::routePrefix}.{slug}.*, page pdm/formulir/{slug}/index. */
    abstract protected function slug(): string;

    /** Formulir title, e.g. "Formulir Checklist Prelube Test". */
    abstract protected function title(): string;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** The PDF builder: buildData(Unit, ?Machine, array): array and renderHtml(array): string. */
    abstract protected function builder(): object;

    /**
     * Validation rules of the editable data (besides unit, machine & test date).
     *
     * @return array<string, mixed>
     */
    abstract protected function rules(): array;

    /**
     * Input of a formulir not saved yet, including the static kop fields.
     *
     * @return array<string, mixed>
     */
    abstract protected function defaults(Unit $unit, ?Machine $machine, string $testDate): array;

    /** PDF file name prefix. */
    abstract protected function filePrefix(): string;

    /**
     * Adjusts the validated data before it is saved (computed columns, uploads …).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareForSave(array $data, Request $request, ?Model $existing): array
    {
        return $data;
    }

    /**
     * The editable values sent to the page, taken from the builder's view data.
     *
     * @param  array<string, mixed>  $viewData
     * @return array<string, mixed>
     */
    protected function formValues(array $viewData): array
    {
        return Arr::only($viewData, array_keys($this->rules()));
    }

    /**
     * Extra page props (e.g. a photo URL).
     *
     * @return array<string, mixed>
     */
    protected function extraProps(?Model $record): array
    {
        return [];
    }

    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$units, $unit] = $this->resolveUnit($request);
        $machines = $this->machines($unit);
        $machine = $machines->firstWhere('id', $request->integer('machine_id')) ?? $machines->first();
        $testDate = $this->testDate($request);
        $record = $this->findRecord($unit, $machine, $testDate);

        $input = $record ? $record->toArray() : $this->defaults($unit, $machine, $testDate);
        $input = $this->applyMachineIdentity($unit, $machine, $input);
        $viewData = $this->builder()->buildData($unit, $machine, $this->withSignatories($input, $unit, $user));

        $parsedDate = Carbon::parse($testDate);
        $sig = app(FormulirSignatureService::class)->forTechnicalFormulir(
            $this->slug(),
            $record,
            $unit,
            (int) $parsedDate->month,
            (int) $parsedDate->year,
            module: null,
            inlineQr: false,
        );
        $viewData['signature_marks'] = $sig['marks'];
        if ($sig['tl_name'] !== null) {
            $viewData['tl_har_name'] = $sig['tl_name'];
        }
        if ($sig['manager_name'] !== null) {
            $viewData['manager_ul_name'] = $sig['manager_name'];
        }
        if ($record !== null && $sig['creator_name'] !== null) {
            $viewData['staff_har_name'] = $sig['creator_name'];
        }

        return Inertia::render("pdm/formulir/{$this->slug()}/index", [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->values(),
            'machines' => $machines->map(fn (Machine $m): array => ['id' => $m->id, 'name' => $m->name])->values(),
            'filters' => [
                'unit_id' => $unit->id,
                'machine_id' => $machine?->id,
                'test_date' => $testDate,
            ],
            'form' => $this->formValues($viewData),
            'document' => [
                'title' => $this->title(),
                'number' => $viewData['document_number'] ?? '',
                'revision' => $viewData['revision'] ?? '',
                'effective_date' => $viewData['effective_date'] ?? '',
            ],
            'signatories' => [
                ['title' => $viewData['manager_ul_title'] ?? 'Manager UL', 'name' => $viewData['manager_ul_name'] ?? ''],
                ['title' => $viewData['tl_har_title'] ?? 'Team Leader Pemeliharaan', 'name' => $viewData['tl_har_name'] ?? ''],
                ['title' => $viewData['staff_har_title'] ?? 'Staf Pemeliharaan', 'name' => $viewData['staff_har_name'] ?? ''],
            ],
            'has_saved' => $record !== null,
            'history' => $this->history($unit, $machine),
            'pdf_url' => route(FormulirHubController::routePrefix($this->slug()).".{$this->slug()}.pdf", [
                'unit_id' => $unit->id,
                'machine_id' => $machine?->id,
                'test_date' => $testDate,
            ]),
            'can_write' => $this->canWrite($user),
            ...$this->extraProps($record),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'machine_id' => ['required', 'integer', 'exists:machines,id'],
            'test_date' => ['required', 'date'],
            ...$this->rules(),
        ]);

        $unit = Unit::query()->findOrFail($validated['unit_id']);
        abort_unless($user->canAccessUnit($unit), 403);
        $machine = Machine::query()->where('unit_id', $unit->id)->findOrFail($validated['machine_id']);
        $testDate = Carbon::parse($validated['test_date'])->format('Y-m-d');

        $modelClass = $this->model();
        $existing = $this->findRecord($unit, $machine, $testDate);
        // The submitted values (Data Mesin included) are the formulir's own copy: never synced back to, nor overwritten by, Master Mesin.
        $data = $this->prepareForSave(Arr::except($validated, ['unit_id', 'machine_id', 'test_date']), $request, $existing);

        // Static kop on the first save; signatories re-resolved from the unit's jabatan holders.
        $kop = $existing ? [] : Arr::only(
            $this->builder()->buildData($unit, $machine, $this->defaults($unit, $machine, $testDate)),
            ['document_number', 'revision', 'effective_date'],
        );
        $signatories = $this->signatoryAttributes($unit, $user);

        $record = $existing ?? new $modelClass(['unit_id' => $unit->id, 'machine_id' => $machine->id, 'test_date' => $testDate]);
        $record->fill([
            ...$kop,
            ...$data,
            ...$signatories,
            'format' => 'form',
            'content_html' => null,
            'created_by' => $existing?->getAttribute('created_by') ?? $user->id,
        ])->save();

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan {$this->title()} {$unit->name} {$machine->name} tanggal {$testDate}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$this->title()} berhasil disimpan."]);

        return to_route(FormulirHubController::routePrefix($this->slug()).".{$this->slug()}.index", [
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'test_date' => $testDate,
        ]);
    }

    public function pdf(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user) || $user->hasPermissionTo(PermissionName::PdmLaporanView), 403);

        $unit = Unit::query()->with('serviceUnit')->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);
        $machine = Machine::query()->where('unit_id', $unit->id)->find($request->integer('machine_id'));
        $testDate = $this->testDate($request);
        $record = $this->findRecord($unit, $machine, $testDate);

        $input = $record ? $record->toArray() : $this->defaults($unit, $machine, $testDate);
        $input = $this->applyMachineIdentity($unit, $machine, $input);
        $viewData = $this->builder()->buildData($unit, $machine, $this->withSignatories($input, $unit, $user));

        $parsedDate = Carbon::parse($testDate);
        $sig = app(FormulirSignatureService::class)->forTechnicalFormulir(
            $this->slug(),
            $record,
            $unit,
            (int) $parsedDate->month,
            (int) $parsedDate->year,
            module: null,
            inlineQr: true,
        );
        $viewData['signature_marks'] = $sig['marks'];
        if ($sig['tl_name'] !== null) {
            $viewData['tl_har_name'] = $sig['tl_name'];
        }
        if ($sig['manager_name'] !== null) {
            $viewData['manager_ul_name'] = $sig['manager_name'];
        }
        if ($record !== null && $sig['creator_name'] !== null) {
            $viewData['staff_har_name'] = $sig['creator_name'];
        }

        $pdf = Pdf::loadHTML($this->builder()->renderHtml($viewData))
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', true);

        $filename = sprintf(
            '%s_%s_%s_%s.pdf',
            $this->filePrefix(),
            str_replace(' ', '_', $unit->name),
            str_replace([' ', '#'], ['_', ''], $machine?->name ?? 'Mesin'),
            Carbon::parse($testDate)->format('Ymd'),
        );

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"{$filename}\"",
        ]);
    }

    public function destroy(Request $request, int $record): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $modelClass = $this->model();
        $model = $modelClass::query()->findOrFail($record);
        abort_unless($user->canAccessUnit($model->getAttribute('unit_id')), 403);
        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$this->title()} berhasil dihapus."]);

        return back();
    }

    /**
     * Rules of the engine identity block (Merk, Type, No. Seri, No. Mesin, Daya, RPM).
     *
     * @return array<string, mixed>
     */
    protected function machineRules(): array
    {
        return collect(['brand', 'model_type', 'serial_number', 'machine_number', 'installed_power', 'capable_power', 'rpm'])
            ->mapWithKeys(fn (string $key): array => [$key => ['nullable', 'string', 'max:100']])
            ->all();
    }

    /**
     * Rules of a per-cylinder table stored in the JSON column $key.
     *
     * @return array<string, mixed>
     */
    protected function cylinderRules(string $key): array
    {
        return [
            'cylinders_count' => ['required', 'integer', 'between:1,32'],
            $key => ['required', 'array', 'min:1'],
            "{$key}.*" => ['array'],
        ];
    }

    /**
     * Engine identity defaults taken from the machine master.
     *
     * @param  array<string, string>  $fallback
     * @return array<string, mixed>
     */
    protected function machineDefaults(?Machine $machine, array $fallback = []): array
    {
        $installed = $machine?->capacity_kw !== null && (float) $machine->capacity_kw > 0
            ? number_format((float) $machine->capacity_kw, 2, '.', '')
            : ($fallback['installed_power'] ?? '');
        // The DMN of Master Mesin; without one the former estimate of 90% of the daya terpasang.
        $capable = match (true) {
            $machine?->daya_mampu_netto_kw !== null => number_format((float) $machine->daya_mampu_netto_kw, 2, '.', ''),
            ($fallback['capable_power'] ?? '') !== '' => $fallback['capable_power'],
            (float) $machine?->capacity_kw > 0 => number_format(round((float) $machine->capacity_kw * 0.9, 2), 2, '.', ''),
            default => '',
        };

        return [
            'brand' => $machine ? ($machine->merk ?: $machine->name) : ($fallback['brand'] ?? 'MAK'),
            'model_type' => $machine?->type ?: ($fallback['model_type'] ?? '8M 453 AK'),
            'serial_number' => $machine?->serial_number ?: ($fallback['serial_number'] ?? ''),
            'machine_number' => $machine ? $this->resolveMachineNumber($machine) : ($fallback['machine_number'] ?? '1'),
            'installed_power' => $installed,
            'capable_power' => $capable,
            'rpm' => $machine?->engine_rpm ? (string) $machine->engine_rpm : ($fallback['rpm'] ?? '600'),
        ];
    }

    /**
     * Fills the blank engine identity fields of a loaded formulir from Master
     * Mesin. A value saved in the formulir always wins: the identity is the
     * formulir's own editable copy (user, 2026-12-08), so editing it changes
     * only this formulir and never the Master Mesin record; clearing a field
     * falls back to the current master value again.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyMachineIdentity(Unit $unit, ?Machine $machine, array $data): array
    {
        if ($machine === null) {
            return $data;
        }

        $rules = $this->rules();
        if (! array_key_exists('brand', $rules)) {
            return $data;
        }

        $master = $this->machineDefaults($machine);
        foreach (['brand', 'model_type', 'serial_number', 'machine_number', 'installed_power', 'capable_power', 'rpm'] as $key) {
            if (self::isBlank($data[$key] ?? null) && ($master[$key] ?? '') !== '') {
                $data[$key] = $master[$key];
            }
        }

        return $data;
    }

    protected static function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    protected function resolveMachineNumber(Machine $machine): string
    {
        if (preg_match('/#\s*([A-Za-z0-9]+)\b/', $machine->name, $matches) === 1) {
            return $matches[1];
        }

        $stripped = trim((string) preg_replace(
            '/^(MIRRLEES|CUMMINS|MAK|DEUTZ|CAT|CATERPILLAR|WARTSILA|WÄRTSILÄ|DAIHATSU|YANMAR|MESIN|UNIT)\s*#?\s*/iu',
            '',
            $machine->name,
        ));

        return $stripped !== '' ? $stripped : $machine->name;
    }

    /**
     * PdM opens and fills the formulir; so does Pemeliharaan (user, 2026-12-08):
     * Akses 1 (har.input.*), Akses 2 (har.pengusahaan.*) and the Harmes /
     * Harlist field staff by the formulir's own har.lapangan.{formulir}.
     */
    protected function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputView)
            || $user->hasPermissionTo(PermissionName::HarInputView)
            || $user->hasPermissionTo(PermissionName::HarPengusahaanView)
            || $this->canWrite($user);
    }

    protected function canWrite(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputWrite)
            || $user->hasPermissionTo(PermissionName::HarInputWrite)
            || $user->hasPermissionTo(PermissionName::HarPengusahaanWrite)
            || $user->hasPermissionTo($this->harLapanganPermission());
    }

    /** The legacy per-formulir permission of the Pemeliharaan field staff, e.g. har.lapangan.prelube_test. */
    public function harLapanganPermission(): string
    {
        return 'har.lapangan.'.str_replace('-', '_', $this->slug());
    }

    /**
     * @return array{0: Collection<int, Unit>, 1: Unit}
     */
    private function resolveUnit(Request $request): array
    {
        $user = $request->user();
        $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = Unit::query()->with('serviceUnit')->findOrFail((int) ($request->integer('unit_id') ?: $units->first()->id));
        abort_unless($user->canAccessUnit($unit), 403);

        return [$units, $unit];
    }

    /**
     * @return Collection<int, Machine>
     */
    private function machines(Unit $unit): Collection
    {
        return Machine::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    private function testDate(Request $request): string
    {
        $raw = (string) $request->input('test_date', '');

        try {
            return $raw !== '' ? Carbon::parse($raw)->format('Y-m-d') : Carbon::today()->format('Y-m-d');
        } catch (\Throwable) {
            return Carbon::today()->format('Y-m-d');
        }
    }

    private function findRecord(Unit $unit, ?Machine $machine, string $testDate): ?Model
    {
        if ($machine === null) {
            return null;
        }

        $modelClass = $this->model();

        return $modelClass::query()
            ->where('unit_id', $unit->id)
            ->where('machine_id', $machine->id)
            ->whereDate('test_date', $testDate)
            ->latest('id')
            ->first();
    }

    /**
     * @return array<int, array{id: int, test_date: string, updated_at: string|null}>
     */
    private function history(Unit $unit, ?Machine $machine): array
    {
        if ($machine === null) {
            return [];
        }

        $modelClass = $this->model();

        return $modelClass::query()
            ->where('unit_id', $unit->id)
            ->where('machine_id', $machine->id)
            ->orderByDesc('test_date')
            ->take(12)
            ->get(['id', 'test_date', 'updated_at'])
            ->map(fn (Model $r): array => [
                'id' => (int) $r->getKey(),
                'test_date' => Carbon::parse($r->getAttribute('test_date'))->format('Y-m-d'),
                'updated_at' => $r->getAttribute('updated_at')?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Fills the signatory ids of an input that has none, so the PDF shows the unit's jabatan holders.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function withSignatories(array $input, Unit $unit, User $user): array
    {
        if (! empty($input['manager_ul_id']) || ! empty($input['tl_har_id']) || ! empty($input['staff_har_id']) || ! empty($input['tl_har_name'])) {
            return $input;
        }

        return [...$input, ...$this->signatoryAttributes($unit, $user)];
    }

    /**
     * Manager UL, Team Leader Pemeliharaan and Staf Pemeliharaan of the unit (names & titles follow the employee).
     *
     * @return array<string, int|null>
     */
    private function signatoryAttributes(Unit $unit, User $user): array
    {
        $holder = fn (string $position): ?Employee => $unit->employees()
            ->where('is_active', true)
            ->where('position', $position)
            ->orderBy('id')
            ->first();

        $ownEmployee = $user->employee;
        $staff = $ownEmployee !== null && $ownEmployee->is_active && $ownEmployee->unit_id === $unit->id
            ? $ownEmployee
            : $holder('Staf Pemeliharaan');

        $signatories = [
            'manager_ul_id' => $unit->manager()?->id,
            // The TL Pemeliharaan, or the TL Ophar / Project Leader by the unit's TL structure.
            'tl_har_id' => app(ReportSignatories::class)->holder($unit, EmployeePosition::TeamLeaderPemeliharaan)?->id,
            'staff_har_id' => $staff?->id,
        ];

        // Names & titles are left to the builder (it reads the employee), except stale free-text ones.
        return [
            ...$signatories,
            'manager_ul_name' => null,
            'manager_ul_title' => null,
            'tl_har_name' => null,
            'tl_har_title' => null,
            'staff_har_name' => null,
            'staff_har_title' => null,
        ];
    }
}
