<?php

namespace App\Services\Reports;

use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Models\HarAxialConrod;
use App\Models\HarBatteryVoltage;
use App\Models\HarClearanceValve;
use App\Models\HarCombustionPressure;
use App\Models\HarCounterWeight;
use App\Models\HarCrankshaftDeflection;
use App\Models\HarHydrotest;
use App\Models\HarInjectorPressure;
use App\Models\HarLubeQuality;
use App\Models\HarMotorCurrent;
use App\Models\HarPrelubeTest;
use App\Models\HarTimingInjectionPump;
use App\Models\HarVibration;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Models\Unit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves verifiable QR signature marks for all PdM & Pemeliharaan formulirs,
 * embedded project forms (Job Card, Daily Meeting, IK), and jadwal sheets.
 *
 * Master-profile employee signature images (`Employee::signature_path`) and
 * hardcoded PNG stamps are NEVER used here:
 * - the formulir creator is auto-signed with a QR badge upon saving;
 * - Project Leader, Team Leader, and Manager UL slots follow the live tiered
 *   report approval workflow ({@see ReportWorkflow}).
 */
class FormulirSignatureService
{
    /**
     * All 13 technical formulirs shared across PdM & Pemeliharaan.
     *
     * @var array<string, array{code: string, model: class-string<Model>, title: string, pdm: bool}>
     */
    public const REGISTRY = [
        'prelube-test' => ['code' => 'prl', 'model' => HarPrelubeTest::class, 'title' => 'Formulir Checklist Prelube Test', 'pdm' => false],
        'hydrotest' => ['code' => 'hyd', 'model' => HarHydrotest::class, 'title' => 'Formulir Checklist Hydrotest', 'pdm' => false],
        'timing-injection-pump' => ['code' => 'tip', 'model' => HarTimingInjectionPump::class, 'title' => 'Formulir Checklist Timing Injection Pump', 'pdm' => false],
        'crankshaft-deflection' => ['code' => 'crk', 'model' => HarCrankshaftDeflection::class, 'title' => 'Formulir Pengukuran Defleksi Crankshaft', 'pdm' => false],
        'counter-weight' => ['code' => 'cwt', 'model' => HarCounterWeight::class, 'title' => 'Formulir Pemeriksaan Kondisi Kekencangan Baut Counter Weight', 'pdm' => false],
        'axial-conrod' => ['code' => 'axc', 'model' => HarAxialConrod::class, 'title' => 'Formulir Pemeriksaan Axial Conrod & Baut Conrod', 'pdm' => false],
        'clearance-valve' => ['code' => 'clv', 'model' => HarClearanceValve::class, 'title' => 'Formulir Pengukuran Clearance Valve', 'pdm' => false],
        'combustion-pressure' => ['code' => 'cmb', 'model' => HarCombustionPressure::class, 'title' => 'Formulir Pengukuran Tekanan Pembakaran', 'pdm' => true],
        'injector-pressure' => ['code' => 'inj', 'model' => HarInjectorPressure::class, 'title' => 'Formulir Pengukuran Tekanan Pengabutan Injektor', 'pdm' => false],
        'motor-current' => ['code' => 'mcr', 'model' => HarMotorCurrent::class, 'title' => 'Data Pengukuran Arus Kerja Elektro Motor', 'pdm' => false],
        'vibration' => ['code' => 'vib', 'model' => HarVibration::class, 'title' => 'Formulir Pengukuran Tekanan Vibrasi', 'pdm' => true],
        'lube-quality' => ['code' => 'lub', 'model' => HarLubeQuality::class, 'title' => 'Formulir Pengukuran Kualitas Pelumas', 'pdm' => true],
        'battery-voltage' => ['code' => 'bat', 'model' => HarBatteryVoltage::class, 'title' => 'Formulir Pengukuran Tegangan Baterai', 'pdm' => false],
    ];

    private static bool $preferUrlQr = false;

    /** @var array<string, ReportWorkflow|null> */
    private array $workflowCache = [];

    /** @var array<int, Unit|null> */
    private array $indukCache = [];

    public function __construct(private readonly SignatureQrService $qr) {}

    /**
     * Run a report-building callback preferring URL QR paths (`/verifikasi-ttd/qr/...png`)
     * instead of inline `data:image/png;base64` URIs, so saved `content_html` stays lightweight
     * while standalone `Pdf::loadView()` downloads default to inline data URIs.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withUrlQr(callable $callback): mixed
    {
        $previous = self::$preferUrlQr;
        self::$preferUrlQr = true;
        try {
            return $callback();
        } finally {
            self::$preferUrlQr = $previous;
        }
    }

    /** @return array{slug: string, code: string, model: class-string<Model>, title: string, pdm: bool}|null */
    public static function byCode(string $code): ?array
    {
        foreach (self::REGISTRY as $slug => $spec) {
            if ($spec['code'] === $code) {
                return ['slug' => $slug, ...$spec];
            }
        }

        return null;
    }

    /** @param class-string<Model> $modelClass */
    public static function slugForModel(string $modelClass): ?string
    {
        foreach (self::REGISTRY as $slug => $spec) {
            if ($spec['model'] === $modelClass) {
                return $slug;
            }
        }

        return null;
    }

    /** @return array{mode: null, qr: null, image: null, verify_url: null, position: string, signed_at: null} */
    public static function unsigned(string $position = ''): array
    {
        return [
            'mode' => null,
            'qr' => null,
            'image' => null,
            'verify_url' => null,
            'position' => $position,
            'signed_at' => null,
        ];
    }

    /**
     * Resolve QR marks & signer names for one of the 13 technical formulirs.
     *
     * @return array{
     *     marks: array{manager: array<string, mixed>, tl: array<string, mixed>, creator: array<string, mixed>},
     *     creator_name: string|null,
     *     creator_title: string|null,
     *     tl_name: string|null,
     *     manager_name: string|null,
     * }
     */
    public function forTechnicalFormulir(
        string $slug,
        ?Model $record,
        Unit $unit,
        int $month,
        int $year,
        ?ReportModule $module = null,
        ?Unit $workflowUnit = null,
        bool $inlineQr = true,
    ): array {
        $spec = self::REGISTRY[$slug] ?? null;
        if ($spec === null) {
            return [
                'marks' => [
                    'manager' => self::unsigned('Manager UL'),
                    'tl' => self::unsigned('Team Leader Pemeliharaan'),
                    'creator' => self::unsigned('Pembuat'),
                ],
                'creator_name' => null,
                'creator_title' => null,
                'tl_name' => null,
                'manager_name' => null,
            ];
        }

        $creatorName = null;
        $creatorTitle = null;
        $creatorMark = self::unsigned('Pembuat');

        if ($record !== null && $record->exists) {
            $creatorUser = $record->relationLoaded('creator') ? $record->getRelation('creator') : $record->creator()->with('employee')->first();
            $creatorEmployee = $creatorUser?->employee;
            $staffHar = $record->relationLoaded('staffHar') ? $record->getRelation('staffHar') : $record->staffHar()->first();

            $creatorName = $creatorEmployee?->name ?? $staffHar?->name ?? $creatorUser?->name;
            $creatorTitle = $creatorEmployee?->position ?? $staffHar?->position ?? $creatorUser?->position;

            $ref = $this->qr->formulirCreatorRef($spec['code'], (int) $record->getKey());
            $signedAt = $record->getAttribute('updated_at') ?? $record->getAttribute('created_at');
            $creatorMark = $this->forCreatorRef(
                $ref,
                (int) $record->getKey(),
                (string) ($creatorTitle ?: 'Pembuat'),
                $signedAt instanceof CarbonInterface ? $signedAt : null,
                $inlineQr,
            );
        }

        $tlStep = null;
        $managerStep = null;
        foreach ($this->candidateWorkflows($spec, $unit, $month, $year, $module, $workflowUnit) as $workflow) {
            if ($workflow === null || $workflow->status === ReportStatus::Ditolak) {
                continue;
            }
            $steps = $workflow->steps->where('stage', ReportWorkflowStep::STAGE_PENGESAHAN);
            $tlCandidate = $steps->firstWhere('sequence', 2);
            $managerCandidate = $steps->firstWhere('sequence', 3);

            if ($tlStep === null && $tlCandidate?->signed_at !== null) {
                $tlStep = $tlCandidate;
            }
            if ($managerStep === null && $managerCandidate?->signed_at !== null) {
                $managerStep = $managerCandidate;
            }
        }

        $tlMark = $tlStep !== null
            ? $this->stepMark($tlStep, $inlineQr)
            : self::unsigned('Team Leader Pemeliharaan');
        $managerMark = $managerStep !== null
            ? $this->stepMark($managerStep, $inlineQr)
            : self::unsigned('Manager UL');

        return [
            'marks' => [
                'manager' => $managerMark,
                'tl' => $tlMark,
                'creator' => $creatorMark,
            ],
            'creator_name' => $creatorName,
            'creator_title' => $creatorTitle,
            'tl_name' => $tlStep?->employee?->name ?? $tlStep?->signer?->name,
            'manager_name' => $managerStep?->employee?->name ?? $managerStep?->signer?->name,
        ];
    }

    /**
     * Resolve workflow QR marks for all 4 approval roles of a report module.
     *
     * @return array<string, array<string, mixed>>
     */
    public function workflowMarks(ReportModule $module, Unit $unit, int $month, int $year, ?bool $inlineQr = null): array
    {
        $inline = $inlineQr ?? ! self::$preferUrlQr;
        $workflow = $this->findWorkflow($module, $unit->id, $month, $year);
        $roleToSequence = [
            'koordinator' => 0,
            'project-leader' => 1,
            'tl' => 2,
            'manager' => 3,
        ];

        $marks = [];
        foreach ($roleToSequence as $role => $sequence) {
            $step = $workflow !== null && $workflow->status !== ReportStatus::Ditolak
                ? $workflow->steps->first(fn (ReportWorkflowStep $s): bool => $s->stage === ReportWorkflowStep::STAGE_PENGESAHAN && $s->sequence === $sequence)
                : null;

            $marks[$role] = $step !== null && $step->signed_at !== null
                ? $this->stepMark($step, $inline)
                : self::unsigned();
        }

        return $marks;
    }

    /**
     * Auto-signed creator QR mark for saved formulirs, Daily Meetings, IK, or Job Cards.
     *
     * @return array<string, mixed>
     */
    public function forCreatorRef(
        string $ref,
        int $recordId,
        string $position,
        ?CarbonInterface $signedAt,
        bool $inlineQr = false,
    ): array {
        $verifyUrl = $this->qr->verifyUrlForRef($ref, $recordId);

        return [
            'mode' => 'qr',
            'qr' => $inlineQr ? $this->qr->pngDataUri($verifyUrl) : $this->qr->qrImageUrlForRef($ref, $recordId),
            'image' => null,
            'verify_url' => $verifyUrl,
            'position' => $position,
            'signed_at' => $signedAt?->toIso8601String(),
        ];
    }

    /**
     * Resolve the active or most recent relevant report workflow for a standalone formulir verification page.
     *
     * @param  array{code: string, model: class-string<Model>, title: string, pdm: bool}  $spec
     * @return list<ReportWorkflow>
     */
    public function workflowsForUnitPeriod(array $spec, Unit $unit, int $month, int $year): array
    {
        return array_values(array_filter($this->candidateWorkflows($spec, $unit, $month, $year, null, null)));
    }

    /**
     * @return array<string, mixed>
     */
    private function stepMark(ReportWorkflowStep $step, bool $inlineQr): array
    {
        $verifyUrl = $this->qr->verifyUrlForStep($step);

        return [
            'mode' => 'qr',
            'qr' => $inlineQr ? $this->qr->pngDataUri($verifyUrl) : $this->qr->qrImageUrlForStep($step),
            'image' => null,
            'verify_url' => $verifyUrl,
            'position' => $step->position,
            'signed_at' => $step->signed_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{code: string, model: class-string<Model>, title: string, pdm: bool}  $spec
     * @return list<ReportWorkflow|null>
     */
    private function candidateWorkflows(
        array $spec,
        Unit $unit,
        int $month,
        int $year,
        ?ReportModule $module,
        ?Unit $workflowUnit,
    ): array {
        if ($module !== null) {
            return [$this->findWorkflow($module, ($workflowUnit ?? $unit)->id, $month, $year)];
        }

        $induk = $this->ulIndukFor($unit);
        $list = [$this->findWorkflow(ReportModule::HarPengusahaan, $induk->id, $month, $year)];

        if ($spec['pdm']) {
            $list[] = $this->findWorkflow(ReportModule::Pdm, $unit->id, $month, $year);
        }

        return $list;
    }

    private function findWorkflow(ReportModule $module, int $unitId, int $month, int $year): ?ReportWorkflow
    {
        $key = "{$module->value}:{$unitId}:{$year}:{$month}";
        if (! array_key_exists($key, $this->workflowCache)) {
            $this->workflowCache[$key] = ReportWorkflow::query()
                ->where('module', $module)
                ->where('unit_id', $unitId)
                ->where('month', $month)
                ->where('year', $year)
                ->with(['steps.employee', 'steps.signer'])
                ->first();
        }

        return $this->workflowCache[$key];
    }

    private function ulIndukFor(Unit $unit): Unit
    {
        if (! array_key_exists($unit->id, $this->indukCache)) {
            $serviceUnit = $unit->relationLoaded('serviceUnit') ? $unit->serviceUnit : $unit->serviceUnit()->first();
            $units = $serviceUnit !== null ? UlReportScope::units($serviceUnit) : collect();
            $this->indukCache[$unit->id] = $units->first() ?? $unit;
        }

        return $this->indukCache[$unit->id];
    }
}
