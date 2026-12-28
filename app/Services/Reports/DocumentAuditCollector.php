<?php

namespace App\Services\Reports;

use App\Enums\ActivityEvent;
use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Models\ActivityLog;
use App\Models\DocumentAuditSnapshot;
use App\Models\HarDocumentRecord;
use App\Models\K3DocumentRecord;
use App\Models\LogistikDocumentRecord;
use App\Models\OperasiReportDocument;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\OperatorMutasi;
use App\Models\PdmDocumentRecord;
use App\Models\ProjectLeaderDocumentRecord;
use App\Models\ReportAttachment;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Captures document provenance, contributor accounts, workflow/review signers,
 * and source activity logs whenever a PDF report or form is exported so the
 * corner audit QR points to a rich, verifiable metadata page.
 */
class DocumentAuditCollector
{
    private const TZ = 'Asia/Makassar';

    /** @var list<string> */
    private const IGNORED_EVENTS = [
        ActivityEvent::LoggedIn->value,
        ActivityEvent::LoggedOut->value,
        ActivityEvent::RoleAssigned->value,
        ActivityEvent::RoleRevoked->value,
        ActivityEvent::PermissionsUpdated->value,
    ];

    public function record(Request $request, Response $response, string $rawPdfBytes, int $pageCount): DocumentAuditSnapshot
    {
        $route = $request->route();
        $routeName = $route?->getName();
        $routeParams = $route?->parameters() ?? [];
        $user = $request->user();

        $context = $this->classify($routeName, $routeParams);
        [$unit, $serviceUnit, $unitIds] = $this->resolveScope($request, $routeParams, $user, $context['report_module']);
        [$periodMonth, $periodYear, $periodDate, $periodLabel] = $this->resolvePeriod($request, $routeParams);

        $title = $this->resolveTitle($context['title'], $unit, $serviceUnit, $periodLabel, $routeParams);
        $filename = $this->extractFilename($response);

        $details = match (true) {
            $routeName === 'operator.logsheet.pdf' => $this->collectLogsheet($request, $unit, $periodDate, $routeParams),
            $routeName === 'operator.mutasi.pdf' => $this->collectMutasi($routeParams),
            $routeName === 'laporan-ul.pdf' => $this->collectUlReport($serviceUnit, $unitIds, $context['ul_kind'], $periodMonth, $periodYear),
            $context['report_module'] !== null => $this->collectWorkflowReport($context['report_module'], $unit, $serviceUnit, $unitIds, $periodMonth, $periodYear),
            default => $this->collectGeneric($routeParams, $unit, $serviceUnit, $unitIds, $context['module'], $periodMonth, $periodYear, $periodDate),
        };

        $documentHash = hash('sha256', $rawPdfBytes);
        $latestActivityId = (int) ($details['latest_activity_id'] ?? 0);
        $scopeKey = sprintf(
            '%s:%s:%s:%s:%s',
            $unit?->id ?? 0,
            $serviceUnit?->id ?? 0,
            $periodYear ?? 0,
            $periodMonth ?? 0,
            $periodDate ?? '-',
        );

        $fingerprint = hash('sha256', implode('|', [
            (string) $routeName,
            $scopeKey,
            $documentHash,
            (string) $latestActivityId,
            (string) ($user?->id ?? 0),
        ]));

        $existing = DocumentAuditSnapshot::query()
            ->where('fingerprint', $fingerprint)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $exporterRole = $user !== null
            ? $user->roles()->orderBy('name')->pluck('name')->map(fn (string $r): string => str_replace('_', ' ', ucfirst($r)))->implode(', ')
            : null;

        $metadata = [
            'filename' => $filename,
            'workflow' => $details['workflow'],
            'contributors' => $details['contributors'],
            'sources' => $details['sources'],
            'activities' => $details['activities'],
        ];

        return DocumentAuditSnapshot::query()->create([
            'code' => $this->uniqueCode(),
            'fingerprint' => $fingerprint,
            'category' => $context['category'],
            'document_title' => Str::limit($title, 250, '…'),
            'route_name' => $routeName,
            'source_url' => Str::limit($request->fullUrl(), 490, ''),
            'module' => $context['module'],
            'unit_id' => $unit?->id,
            'service_unit_id' => $serviceUnit?->id,
            'period_month' => $periodMonth,
            'period_year' => $periodYear,
            'period_date' => $periodDate,
            'period_label' => $periodLabel !== '' ? Str::limit($periodLabel, 115, '…') : null,
            'document_hash' => $documentHash,
            'page_count' => max(1, $pageCount),
            'exported_by' => $user?->id,
            'exported_by_name' => $user?->name,
            'exported_by_email' => $user?->email,
            'exported_by_role' => $exporterRole ?: $user?->position,
            'metadata' => $metadata,
            'generated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $routeParams
     * @return array{category: string, module: string|null, title: string, report_module: ReportModule|null, ul_kind: string|null}
     */
    private function classify(?string $routeName, array $routeParams): array
    {
        $name = (string) $routeName;

        $projectMap = [
            'operasi.laporan.document.pdf' => [ReportModule::Operasi, 'operasi'],
            'har.laporan.document.pdf' => [ReportModule::Har, 'pemeliharaan'],
            'k3.laporan.document.pdf' => [ReportModule::K3, 'k3'],
            'logistik.laporan.document.pdf' => [ReportModule::Logistik, 'logistik'],
            'pdm.laporan.document.pdf' => [ReportModule::Pdm, 'pdm'],
        ];
        if ($name === 'project-leader.laporan.pdf' && is_string($routeParams['laporan'] ?? null)) {
            $rm = ReportModule::tryFrom($routeParams['laporan']) ?? ReportModule::KoordinatorProject;

            return ['category' => 'Laporan Project', 'module' => 'project_leader', 'title' => $rm->label(), 'report_module' => $rm, 'ul_kind' => null];
        }
        if (isset($projectMap[$name])) {
            [$rm, $mod] = $projectMap[$name];

            return ['category' => 'Laporan Project', 'module' => $mod, 'title' => $rm->label(), 'report_module' => $rm, 'ul_kind' => null];
        }

        $pengusahaanMap = [
            'operasi.laporan.pengusahaan.pdf' => [ReportModule::OperasiPengusahaan, 'operasi'],
            'har.laporan.pengusahaan.pdf' => [ReportModule::HarPengusahaan, 'pemeliharaan'],
            'k3.laporan.pengusahaan.pdf' => [ReportModule::K3Pengusahaan, 'k3'],
        ];
        if (isset($pengusahaanMap[$name])) {
            [$rm, $mod] = $pengusahaanMap[$name];

            return ['category' => 'Laporan Pengusahaan', 'module' => $mod, 'title' => $rm->label().' (Pengusahaan)', 'report_module' => $rm, 'ul_kind' => null];
        }

        if ($name === 'laporan-ul.pdf') {
            $kind = is_string($routeParams['kind'] ?? null) ? $routeParams['kind'] : 'pengusahaan';
            $title = UlReport::KINDS[$kind][0] ?? 'Laporan UL';

            return ['category' => 'Laporan UL', 'module' => 'ul', 'title' => $title, 'report_module' => null, 'ul_kind' => $kind];
        }

        if ($name === 'operator.logsheet.pdf') {
            return ['category' => 'Logsheet Operator', 'module' => 'operator', 'title' => 'Logsheet Operator', 'report_module' => null, 'ul_kind' => null];
        }

        if ($name === 'operator.mutasi.pdf') {
            return ['category' => 'Lembar Mutasi Operator', 'module' => 'operator', 'title' => 'Lembar Mutasi Operator', 'report_module' => null, 'ul_kind' => null];
        }

        if (str_starts_with($name, 'sla.')) {
            return ['category' => 'Laporan SLA', 'module' => is_string($routeParams['divisi'] ?? null) ? $routeParams['divisi'] : 'sla', 'title' => $name === 'sla.combined.pdf' ? 'Laporan SLA Gabungan' : 'Laporan SLA Divisi', 'report_module' => null, 'ul_kind' => null];
        }

        if ($name === 'laporan.resume.pdf') {
            return ['category' => 'Resume Bulanan', 'module' => is_string($routeParams['module'] ?? null) ? $routeParams['module'] : null, 'title' => 'Resume Bulanan', 'report_module' => null, 'ul_kind' => null];
        }

        if ($name === 'operator.resume.pdf') {
            return ['category' => 'Resume Statistik Pegawai', 'module' => 'operator', 'title' => 'Resume Statistik Pegawai', 'report_module' => null, 'ul_kind' => null];
        }

        $module = match (true) {
            str_starts_with($name, 'operator.') => 'operator',
            str_starts_with($name, 'operasi.') => 'operasi',
            str_starts_with($name, 'har.') => 'pemeliharaan',
            str_starts_with($name, 'k3.') => 'k3',
            str_starts_with($name, 'logistik.') => 'logistik',
            str_starts_with($name, 'pdm.') => 'pdm',
            str_starts_with($name, 'fuel-facility.') => 'fuel_facility',
            str_starts_with($name, 'up-kendari.') => 'up_kendari',
            str_starts_with($name, 'project-leader.') => 'project_leader',
            str_starts_with($name, 'admin.') => 'admin',
            default => null,
        };

        $category = match (true) {
            str_contains($name, '.jadwal.') => 'Jadwal Kegiatan',
            str_contains($name, '.formulir') => 'Formulir Kerja',
            str_contains($name, '.pengusahaan.') => 'Input Pengusahaan',
            str_contains($name, 'berita-acara') => 'Berita Acara',
            str_starts_with($name, 'fuel-facility.') => 'Fuel Facility',
            str_starts_with($name, 'operator.') => 'Dokumen Operator',
            str_starts_with($name, 'admin.') => 'Ekspor Administrasi',
            default => 'Laporan & Dokumen',
        };

        $labelFromRoute = trim((string) str_replace(['.', '-', 'pdf'], [' ', ' ', ''], $name));

        return [
            'category' => $category,
            'module' => $module,
            'title' => $labelFromRoute !== '' ? Str::title($labelFromRoute) : 'Dokumen PDF KIT-SIPP',
            'report_module' => null,
            'ul_kind' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $routeParams
     * @return array{0: Unit|null, 1: ServiceUnit|null, 2: list<int>}
     */
    private function resolveScope(Request $request, array $routeParams, ?User $user, ?ReportModule $reportModule): array
    {
        $unit = null;
        $serviceUnit = null;

        foreach ($routeParams as $param) {
            if ($param instanceof Unit) {
                $unit = $param->loadMissing('serviceUnit');
            } elseif ($param instanceof ServiceUnit) {
                $serviceUnit = $param;
            } elseif ($param instanceof Model) {
                if (isset($param->unit_id) && $param->unit_id !== null && $unit === null) {
                    $unit = Unit::query()->with('serviceUnit')->find($param->unit_id);
                }
                if (isset($param->service_unit_id) && $param->service_unit_id !== null && $serviceUnit === null) {
                    $serviceUnit = ServiceUnit::query()->find($param->service_unit_id);
                }
            }
        }

        if ($unit === null && $request->filled('unit_id')) {
            $unit = Unit::query()->with('serviceUnit')->find($request->integer('unit_id'));
        }

        if ($serviceUnit === null) {
            $suId = $request->integer('service_unit_id') ?: $request->integer('ul_id');
            if ($suId > 0) {
                $serviceUnit = ServiceUnit::query()->find($suId);
            } elseif ($unit?->serviceUnit !== null) {
                $serviceUnit = $unit->serviceUnit;
            }
        }

        if ($unit === null && $serviceUnit === null && $user !== null) {
            $accessible = $user->accessibleUnitIds();
            if (count($accessible) === 1) {
                $unit = Unit::query()->with('serviceUnit')->find($accessible[0]);
                $serviceUnit = $unit?->serviceUnit;
            }
        }

        if ($unit === null && $serviceUnit !== null) {
            $unit = Unit::query()
                ->where('service_unit_id', $serviceUnit->id)
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->first();
        }

        $isUlWide = $serviceUnit !== null && ($request->routeIs('laporan-ul.pdf') || ($reportModule?->isPengusahaan() ?? false));
        $unitIds = $isUlWide
            ? Unit::query()->where('service_unit_id', $serviceUnit->id)->where('is_active', true)->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : ($unit !== null ? [$unit->id] : []);

        return [$unit, $serviceUnit, $unitIds];
    }

    /**
     * @param  array<string, mixed>  $routeParams
     * @return array{0: int|null, 1: int|null, 2: string|null, 3: string}
     */
    private function resolvePeriod(Request $request, array $routeParams): array
    {
        $month = $request->filled('month') ? (int) $request->integer('month') : null;
        $year = $request->filled('year') ? (int) $request->integer('year') : null;
        $dateFrom = $this->parseDateString($request->input('date_from') ?: $request->input('log_date') ?: $request->input('tanggal'));
        $dateTo = $this->parseDateString($request->input('date_to'));

        if ($dateFrom === null) {
            foreach ($routeParams as $param) {
                if ($param instanceof Model) {
                    $candidate = $param->getAttribute('tanggal') ?? $param->getAttribute('log_date') ?? $param->getAttribute('date');
                    if ($candidate instanceof CarbonInterface) {
                        $dateFrom = $candidate->toDateString();
                        break;
                    }
                    if (is_string($candidate) && $candidate !== '') {
                        $dateFrom = $this->parseDateString($candidate);
                        break;
                    }
                }
            }
        }

        if ($dateFrom !== null && ($month === null || $year === null)) {
            $parsed = Carbon::parse($dateFrom);
            $month ??= (int) $parsed->month;
            $year ??= (int) $parsed->year;
        }

        if ($dateFrom !== null && $dateTo !== null && $dateFrom !== $dateTo) {
            $label = Indonesian::longDate(Carbon::parse($dateFrom)).' s/d '.Indonesian::longDate(Carbon::parse($dateTo));

            return [$month, $year, $dateFrom, $label];
        }

        if ($dateFrom !== null && ($request->routeIs('operator.logsheet.pdf') || $request->routeIs('operator.mutasi.pdf'))) {
            return [$month, $year, $dateFrom, Indonesian::longDate(Carbon::parse($dateFrom))];
        }

        if ($month !== null && $month >= 1 && $month <= 12 && $year !== null) {
            return [$month, $year, null, Indonesian::monthName($month).' '.$year];
        }

        if ($year !== null) {
            return [null, $year, null, "Tahun {$year}"];
        }

        return [null, null, $dateFrom, $dateFrom !== null ? Indonesian::longDate(Carbon::parse($dateFrom)) : ''];
    }

    /**
     * @param  array<string, mixed>  $routeParams
     */
    private function resolveTitle(string $baseTitle, ?Unit $unit, ?ServiceUnit $serviceUnit, string $periodLabel, array $routeParams): string
    {
        if (isset($routeParams['mutasi']) && $routeParams['mutasi'] instanceof OperatorMutasi) {
            $shift = ucfirst((string) $routeParams['mutasi']->shift);
            $baseTitle = "Lembar Mutasi Operator (Shift {$shift})";
        }

        $parts = array_filter([
            $baseTitle,
            $serviceUnit !== null && str_contains(strtolower($baseTitle), 'ul') ? $serviceUnit->name : $unit?->name,
            $periodLabel,
        ]);

        return implode(' — ', $parts);
    }

    /**
     * @param  array<string, mixed>  $routeParams
     * @return array{workflow: list<array<string, mixed>>, contributors: list<array<string, mixed>>, sources: list<array<string, mixed>>, activities: list<array<string, mixed>>, latest_activity_id: int}
     */
    private function collectLogsheet(Request $request, ?Unit $unit, ?string $periodDate, array $routeParams): array
    {
        $dateFrom = $this->parseDateString($request->input('date_from') ?: $request->input('log_date')) ?? $periodDate ?? Carbon::now(self::TZ)->toDateString();
        $dateTo = $this->parseDateString($request->input('date_to')) ?? $dateFrom;

        $engineIds = collect(explode(',', (string) $request->input('engine_ids', '')))
            ->map(fn (string $v): int => (int) trim($v))
            ->filter(fn (int $v): bool => $v > 0)
            ->values();
        if ($engineIds->isEmpty() && $request->filled('engine_id')) {
            $engineIds->push((int) $request->integer('engine_id'));
        }

        $sheets = $unit === null
            ? collect()
            : OperatorLogsheet::query()
                ->with(['engine:id,name', 'inputBy:id,name,email,employee_id,position'])
                ->withCount('readings')
                ->where('unit_id', $unit->id)
                ->when($engineIds->isNotEmpty(), fn ($q) => $q->whereIn('engine_id', $engineIds->all()))
                ->whereDate('log_date', '>=', $dateFrom)
                ->whereDate('log_date', '<=', $dateTo)
                ->orderBy('log_date')
                ->orderBy('engine_id')
                ->get();

        $reviews = $unit === null
            ? collect()
            : OperatorLogsheetReview::query()
                ->where('unit_id', $unit->id)
                ->whereDate('log_date', '>=', $dateFrom)
                ->whereDate('log_date', '<=', $dateTo)
                ->orderBy('log_date')
                ->get();

        $reviewerUsers = User::query()
            ->whereIn('id', $reviews->flatMap(fn (OperatorLogsheetReview $r): array => array_filter([$r->koordinator_user_id, $r->tl_user_id]))->unique()->all())
            ->get(['id', 'name', 'email', 'employee_id', 'position'])
            ->keyBy('id');

        $sheetIds = $sheets->pluck('id')->all();
        $reviewIds = $reviews->pluck('id')->all();

        $logs = ($sheetIds === [] && $reviewIds === [])
            ? collect()
            : ActivityLog::query()
                ->with('user:id,name,email,employee_id,position')
                ->whereNotIn('event', self::IGNORED_EVENTS)
                ->where(function ($q) use ($sheetIds, $reviewIds): void {
                    if ($sheetIds !== []) {
                        $q->orWhere(fn ($sub) => $sub->where('subject_type', OperatorLogsheet::class)->whereIn('subject_id', $sheetIds));
                    }
                    if ($reviewIds !== []) {
                        $q->orWhere(fn ($sub) => $sub->where('subject_type', OperatorLogsheetReview::class)->whereIn('subject_id', $reviewIds));
                    }
                })
                ->orderByDesc('id')
                ->limit(40)
                ->get();

        $contributors = [];
        foreach ($sheets as $sheet) {
            if ($sheet->inputBy !== null) {
                $this->pushContributor($contributors, $sheet->inputBy, 'Penginput Logsheet', $sheet->updated_at);
            }
        }
        foreach ($reviews as $review) {
            if ($review->koordinator_user_id !== null && ($u = $reviewerUsers->get($review->koordinator_user_id)) !== null) {
                $this->pushContributor($contributors, $u, 'Review Harian (Koordinator Operasi)', $review->koordinator_reviewed_at);
            }
            if ($review->tl_user_id !== null && ($u = $reviewerUsers->get($review->tl_user_id)) !== null) {
                $this->pushContributor($contributors, $u, 'Review Harian (TL Operasi)', $review->tl_reviewed_at);
            }
        }
        $this->mergeLogContributors($contributors, $logs);

        $sources = $sheets->take(30)->map(function (OperatorLogsheet $s): array {
            $status = $s->currentMachineStatus();
            $meta = array_filter([
                $s->log_date?->format('d/m/Y'),
                $s->shift ? "Shift {$s->shift}" : null,
                "Status {$status->value}",
                "{$s->readings_count} pembacaan",
            ]);

            return [
                'label' => $s->engine?->name ?? 'Mesin',
                'detail' => implode(' · ', $meta),
                'actor' => $s->operator_name ?: ($s->inputBy?->name ? "{$s->inputBy->name} ({$s->inputBy->email})" : '—'),
                'at' => $this->formatWita($s->updated_at),
            ];
        })->values()->all();

        $workflow = $reviews->map(function (OperatorLogsheetReview $r) use ($reviewerUsers): array {
            $koord = $reviewerUsers->get($r->koordinator_user_id);
            $tl = $reviewerUsers->get($r->tl_user_id);

            return [
                'label' => 'Review Harian ('.($r->log_date?->format('d/m/Y') ?? '').')',
                'status' => $r->tl_reviewed_at !== null
                    ? 'Direview Koordinator & TL Operasi'
                    : ($r->koordinator_reviewed_at !== null ? 'Direview Koordinator Operasi' : 'Menunggu Review'),
                'steps' => [
                    [
                        'caption' => 'Koordinator Operasi',
                        'name' => $r->koordinator_name ?? $koord?->name ?? '—',
                        'account' => $koord?->email,
                        'at' => $this->formatWita($r->koordinator_reviewed_at),
                        'done' => $r->koordinator_reviewed_at !== null,
                    ],
                    [
                        'caption' => 'Team Leader Operasi',
                        'name' => $r->tl_name ?? $tl?->name ?? '—',
                        'account' => $tl?->email,
                        'at' => $this->formatWita($r->tl_reviewed_at),
                        'done' => $r->tl_reviewed_at !== null,
                    ],
                ],
            ];
        })->values()->all();

        return $this->packResult($workflow, $contributors, $sources, $logs);
    }

    /**
     * @param  array<string, mixed>  $routeParams
     * @return array{workflow: list<array<string, mixed>>, contributors: list<array<string, mixed>>, sources: list<array<string, mixed>>, activities: list<array<string, mixed>>, latest_activity_id: int}
     */
    private function collectMutasi(array $routeParams): array
    {
        $mutasi = $routeParams['mutasi'] ?? null;
        if (! $mutasi instanceof OperatorMutasi) {
            return $this->packResult([], [], [], collect());
        }

        $logs = ActivityLog::query()
            ->with('user:id,name,email,employee_id,position')
            ->whereNotIn('event', self::IGNORED_EVENTS)
            ->where('subject_type', OperatorMutasi::class)
            ->where('subject_id', $mutasi->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $contributors = [];
        if ($mutasi->input_by !== null && ($inputUser = User::query()->find($mutasi->input_by, ['id', 'name', 'email', 'employee_id', 'position'])) !== null) {
            $this->pushContributor($contributors, $inputUser, 'Leader Shift (Penyimpan)', $mutasi->updated_at);
        }
        $this->mergeLogContributors($contributors, $logs);

        $statusText = match (true) {
            $mutasi->diterima_at !== null => 'Diterima & Terkunci',
            $mutasi->diserahkan_at !== null => 'Diserahkan — Menunggu Penerima',
            default => 'Draft',
        };

        $workflow = [[
            'label' => 'Serah Terima Shift '.ucfirst($mutasi->shift),
            'status' => $statusText,
            'steps' => [
                [
                    'caption' => 'Regu Penyerah ('.($mutasi->regu_penyerah ?: '-').')',
                    'name' => $mutasi->penyerah_nama ?: '—',
                    'account' => null,
                    'at' => $this->formatWita($mutasi->diserahkan_at),
                    'done' => $mutasi->diserahkan_at !== null,
                ],
                [
                    'caption' => 'Regu Penerima ('.($mutasi->regu_penerima ?: '-').')',
                    'name' => $mutasi->penerima_nama ?: '—',
                    'account' => null,
                    'at' => $this->formatWita($mutasi->diterima_at),
                    'done' => $mutasi->diterima_at !== null,
                ],
            ],
        ]];

        $sources = [[
            'label' => 'Lembar Mutasi Operator',
            'detail' => ($mutasi->tanggal?->format('d/m/Y') ?? '').' · Shift '.ucfirst($mutasi->shift).' · '.count($mutasi->mesin ?? []).' mesin',
            'actor' => $mutasi->penyerah_nama ?: '—',
            'at' => $this->formatWita($mutasi->updated_at),
        ]];

        return $this->packResult($workflow, $contributors, $sources, $logs);
    }

    /**
     * @param  list<int>  $unitIds
     * @return array{workflow: list<array<string, mixed>>, contributors: list<array<string, mixed>>, sources: list<array<string, mixed>>, activities: list<array<string, mixed>>, latest_activity_id: int}
     */
    private function collectWorkflowReport(ReportModule $module, ?Unit $unit, ?ServiceUnit $serviceUnit, array $unitIds, ?int $month, ?int $year): array
    {
        $contributors = [];
        $workflow = [];
        $sources = [];

        if ($unit !== null && $month !== null && $year !== null) {
            $wf = ReportWorkflow::query()
                ->with(['submitter:id,name,email,employee_id,position', 'steps.signer:id,name,email,employee_id,position', 'steps.employee:id,name'])
                ->where('module', $module->value)
                ->where('unit_id', $unit->id)
                ->where('month', $month)
                ->where('year', $year)
                ->first();

            if ($wf !== null) {
                if ($wf->submitter !== null) {
                    $this->pushContributor($contributors, $wf->submitter, 'Pengaju Laporan', $wf->submitted_at);
                }

                $steps = [];
                foreach ($wf->steps as $step) {
                    if ($step->signer !== null) {
                        $this->pushContributor($contributors, $step->signer, $step->position, $step->signed_at);
                    }
                    $steps[] = [
                        'caption' => trim($step->caption.' — '.EmployeePosition::reportText($step->position)),
                        'name' => $step->signer?->name ?? $step->employee?->name ?? '—',
                        'account' => $step->signer?->email,
                        'at' => $this->formatWita($step->signed_at),
                        'done' => $step->signed_at !== null,
                    ];
                }

                $workflow[] = [
                    'label' => $module->label(),
                    'status' => $module->statusLabel($wf->status),
                    'steps' => $steps,
                ];
            } else {
                $workflow[] = [
                    'label' => $module->label(),
                    'status' => 'Draft (Belum diajukan)',
                    'steps' => [],
                ];
            }

            $doc = $this->findSavedDocument($module, $unit->id, $month, $year);
            if ($doc !== null) {
                $editor = isset($doc->updated_by) && $doc->updated_by !== null
                    ? User::query()->find($doc->updated_by, ['id', 'name', 'email', 'employee_id', 'position'])
                    : null;
                if ($editor !== null) {
                    $this->pushContributor($contributors, $editor, 'Penyusun / Editor Dokumen', $doc->updated_at);
                }
                $sources[] = [
                    'label' => 'Dokumen Laporan Tersimpan',
                    'detail' => implode(' · ', array_filter([
                        isset($doc->document_number) && $doc->document_number ? "No: {$doc->document_number}" : null,
                        isset($doc->format) ? 'Format: '.strtoupper((string) $doc->format) : null,
                    ])),
                    'actor' => $editor ? "{$editor->name} ({$editor->email})" : 'Otomatis dari sistem',
                    'at' => $this->formatWita($doc->updated_at),
                ];
            }

            $attCount = ReportAttachment::query()->forReport($module, $unit->id, $month, $year)->count();
            if ($attCount > 0) {
                $sources[] = [
                    'label' => 'Lampiran Pendukung',
                    'detail' => "{$attCount} berkas tergabung dalam PDF",
                    'actor' => null,
                    'at' => null,
                ];
            }
        }

        if ($module->isPengusahaan() && $serviceUnit !== null) {
            $childUnits = Unit::query()->where('service_unit_id', $serviceUnit->id)->where('is_active', true)->orderBy('name')->pluck('name');
            if ($childUnits->isNotEmpty()) {
                $sources[] = [
                    'label' => 'Cakupan Unit Pembangkit ('.$childUnits->count().' unit)',
                    'detail' => $childUnits->implode(', '),
                    'actor' => null,
                    'at' => null,
                ];
            }
        }

        $logs = $this->queryPeriodActivityLogs($unitIds, $serviceUnit?->id, $module->division(), $month, $year, null);
        $this->mergeLogContributors($contributors, $logs);

        return $this->packResult($workflow, $contributors, $sources, $logs);
    }

    /**
     * @param  list<int>  $unitIds
     * @return array{workflow: list<array<string, mixed>>, contributors: list<array<string, mixed>>, sources: list<array<string, mixed>>, activities: list<array<string, mixed>>, latest_activity_id: int}
     */
    private function collectUlReport(?ServiceUnit $ul, array $unitIds, ?string $kind, ?int $month, ?int $year): array
    {
        $contributors = [];
        $workflow = [];
        $sources = [];

        if ($ul !== null && $kind !== null && $month !== null && $year !== null) {
            $doc = app(UlReportWorkflow::class)->find($ul, $kind, $month, $year);
            if ($doc !== null) {
                if ($doc->submitter !== null) {
                    $this->pushContributor($contributors, $doc->submitter, 'Pengaju Laporan UL', $doc->submitted_at);
                }
                if ($doc->updated_by !== null && ($editor = User::query()->find($doc->updated_by, ['id', 'name', 'email', 'employee_id', 'position'])) !== null) {
                    $this->pushContributor($contributors, $editor, 'Editor Dokumen UL', $doc->updated_at);
                }

                $steps = [];
                foreach ($doc->steps as $step) {
                    if ($step->signer !== null) {
                        $this->pushContributor($contributors, $step->signer, $step->position, $step->signed_at);
                    }
                    $steps[] = [
                        'caption' => trim($step->caption.' — '.EmployeePosition::reportText($step->position)),
                        'name' => $step->signer?->name ?? $step->employee?->name ?? '—',
                        'account' => $step->signer?->email,
                        'at' => $this->formatWita($step->signed_at),
                        'done' => $step->signed_at !== null,
                    ];
                }

                $workflow[] = [
                    'label' => UlReport::KINDS[$kind][0] ?? 'Laporan UL',
                    'status' => $doc->status->label(),
                    'steps' => $steps,
                ];

                $sources[] = [
                    'label' => 'Dokumen Laporan UL',
                    'detail' => implode(' · ', array_filter([
                        $doc->document_number ? "No: {$doc->document_number}" : null,
                        'Format: '.strtoupper((string) $doc->format),
                    ])),
                    'actor' => $doc->submitter ? "{$doc->submitter->name} ({$doc->submitter->email})" : null,
                    'at' => $this->formatWita($doc->updated_at),
                ];
            }

            $childUnits = Unit::query()->where('service_unit_id', $ul->id)->where('is_active', true)->orderBy('name')->pluck('name');
            if ($childUnits->isNotEmpty()) {
                $sources[] = [
                    'label' => 'Sumber Data Unit di Bawah '.$ul->name.' ('.$childUnits->count().' unit)',
                    'detail' => $childUnits->implode(', '),
                    'actor' => null,
                    'at' => null,
                ];
            }
        }

        $divisionHint = match ($kind) {
            'logistik' => 'logistik',
            'k3l' => 'k3',
            default => null,
        };

        $logs = $this->queryPeriodActivityLogs($unitIds, $ul?->id, $divisionHint, $month, $year, null);
        $this->mergeLogContributors($contributors, $logs);

        return $this->packResult($workflow, $contributors, $sources, $logs);
    }

    /**
     * @param  array<string, mixed>  $routeParams
     * @param  list<int>  $unitIds
     * @return array{workflow: list<array<string, mixed>>, contributors: list<array<string, mixed>>, sources: list<array<string, mixed>>, activities: list<array<string, mixed>>, latest_activity_id: int}
     */
    private function collectGeneric(
        array $routeParams,
        ?Unit $unit,
        ?ServiceUnit $serviceUnit,
        array $unitIds,
        ?string $module,
        ?int $month,
        ?int $year,
        ?string $periodDate,
    ): array {
        $contributors = [];
        $sources = [];

        $boundModels = array_filter($routeParams, fn ($v): bool => $v instanceof Model && ! ($v instanceof Unit) && ! ($v instanceof ServiceUnit));
        $subjectLogs = collect();

        if ($boundModels !== []) {
            $subjectPairs = array_map(fn (Model $m): array => [$m->getMorphClass(), $m->getKey()], $boundModels);
            foreach ($boundModels as $model) {
                foreach (['input_by', 'updated_by', 'created_by', 'user_id'] as $col) {
                    $uid = $model->getAttribute($col);
                    if (is_numeric($uid) && ($u = User::query()->find((int) $uid, ['id', 'name', 'email', 'employee_id', 'position'])) !== null) {
                        $this->pushContributor($contributors, $u, 'Penginput / Penyusun Data', $model->getAttribute('updated_at'));
                    }
                }
                $sources[] = [
                    'label' => class_basename($model).' #'.$model->getKey(),
                    'detail' => $unit?->name ?? 'Rekam data sumber',
                    'actor' => null,
                    'at' => $this->formatWita($model->getAttribute('updated_at')),
                ];
            }

            $subjectLogs = ActivityLog::query()
                ->with('user:id,name,email,employee_id,position')
                ->whereNotIn('event', self::IGNORED_EVENTS)
                ->where(function ($q) use ($subjectPairs): void {
                    foreach ($subjectPairs as [$type, $id]) {
                        $q->orWhere(fn ($sub) => $sub->where('subject_type', $type)->where('subject_id', $id));
                    }
                })
                ->orderByDesc('id')
                ->limit(30)
                ->get();
        }

        $logs = $subjectLogs->isNotEmpty()
            ? $subjectLogs
            : $this->queryPeriodActivityLogs($unitIds, $serviceUnit?->id, $module, $month, $year, $periodDate);

        $this->mergeLogContributors($contributors, $logs);

        return $this->packResult([], $contributors, $sources, $logs);
    }

    /**
     * @param  list<int>  $unitIds
     * @return Collection<int, ActivityLog>
     */
    private function queryPeriodActivityLogs(
        array $unitIds,
        ?int $serviceUnitId,
        ?string $division,
        ?int $month,
        ?int $year,
        ?string $periodDate,
    ): Collection {
        if ($unitIds === [] && $serviceUnitId === null) {
            return collect();
        }

        $baseQuery = fn () => ActivityLog::query()
            ->with('user:id,name,email,employee_id,position')
            ->whereNotIn('event', self::IGNORED_EVENTS)
            ->where(fn ($q) => $q->whereNull('subject_type')->orWhere('subject_type', '!=', User::class))
            ->where(function ($q) use ($unitIds, $serviceUnitId): void {
                if ($unitIds !== []) {
                    $q->whereIn('unit_id', $unitIds);
                }
                if ($serviceUnitId !== null) {
                    $q->orWhere('service_unit_id', $serviceUnitId);
                }
            });

        $applyWindow = function ($q) use ($month, $year, $periodDate): void {
            if ($periodDate !== null) {
                $day = Carbon::parse($periodDate, self::TZ);
                $q->where('created_at', '>=', $day->copy()->startOfDay()->utc())
                    ->where('created_at', '<=', $day->copy()->addDays(3)->endOfDay()->utc());

                return;
            }

            if ($month !== null && $year !== null && $month >= 1 && $month <= 12) {
                $start = Carbon::createFromDate($year, $month, 1, self::TZ)->startOfMonth();
                $end = $start->copy()->endOfMonth()->addDays(20);
                $paddedMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
                $monthName = Indonesian::monthName($month);

                $q->where(function ($sub) use ($start, $end, $month, $paddedMonth, $year, $monthName): void {
                    $sub->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
                        ->orWhere('description', 'like', "%{$month}/{$year}%")
                        ->orWhere('description', 'like', "%{$paddedMonth}/{$year}%")
                        ->orWhere('description', 'like', "%{$monthName} {$year}%");
                });
            }
        };

        $applyDivision = function ($q) use ($division): void {
            $keywords = match ($division) {
                'operasi' => ['Operasi', 'BBM', 'Pelumas', 'Feeder', 'Start Stop', 'Jam Pembangkit', 'SFC', 'Flow Meter', 'kWh', 'Berita Acara', 'Laporan Project Operasi'],
                'pemeliharaan' => ['Pemeliharaan', 'HAR', 'Work Order', 'Service Request', 'P0', 'P5', 'Prelube', 'Hydrotest', 'Logbook Mutasi', 'Instruksi Kerja'],
                'k3' => ['K3', 'APAR', 'Hydrant', 'Fire Alarm', 'Emergency', 'Patrol Security', 'Kecelakaan', 'P3K', 'Apel Keamanan', 'APD'],
                'logistik' => ['Logistik', 'Gudang', 'Material', 'Rekomendasi', 'Penerimaan'],
                'pdm' => ['PdM', 'PDM', 'Vibrasi', 'Air Pendingin', 'Prediktif', 'Sample Monitoring', 'On Call'],
                'operator' => ['Logsheet', 'Mutasi', 'Absen', 'Opname', 'Start Stop', 'Jadwal Shift'],
                'project-leader' => ['Project Leader', 'Koordinator Project', 'Integritas'],
                default => [],
            };

            if ($keywords === []) {
                return;
            }

            $q->where(function ($sub) use ($keywords): void {
                foreach ($keywords as $word) {
                    $sub->orWhere('description', 'like', "%{$word}%");
                }
            });
        };

        $filtered = $baseQuery()->tap($applyWindow)->tap($applyDivision)->orderByDesc('id')->limit(40)->get();
        if ($filtered->isNotEmpty()) {
            return $filtered;
        }

        return $baseQuery()->tap($applyWindow)->orderByDesc('id')->limit(40)->get();
    }

    private function findSavedDocument(ReportModule $module, int $unitId, int $month, int $year): ?Model
    {
        return match ($module) {
            ReportModule::Operasi => OperasiReportDocument::query()->where('report_code', 'laporan-operasi-bulanan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::Har => HarDocumentRecord::query()->where('type', 'bulanan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::K3 => K3DocumentRecord::query()->where('type', 'bulanan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::Logistik => LogistikDocumentRecord::query()->where('type', 'bulanan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::Pdm => PdmDocumentRecord::query()->where('type', 'bulanan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::OperasiPengusahaan => OperasiReportDocument::query()->where('report_code', 'pengusahaan')->whereNull('engine_id')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::HarPengusahaan => HarDocumentRecord::query()->where('type', 'pengusahaan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::K3Pengusahaan => K3DocumentRecord::query()->where('type', 'pengusahaan')->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
            ReportModule::KoordinatorProject, ReportModule::Integritas => ProjectLeaderDocumentRecord::query()->where('type', $module->value)->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->first(),
        };
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $contributors
     */
    private function pushContributor(array &$contributors, User $user, string $roleLabel, mixed $at): void
    {
        $key = (string) $user->id;
        $ts = $at instanceof CarbonInterface ? $at->getTimestamp() : (is_string($at) ? strtotime($at) ?: null : null);

        if (! isset($contributors[$key])) {
            $contributors[$key] = [
                'name' => $user->name,
                'email' => $user->email,
                'nip' => $user->employee_id,
                'position' => $user->position,
                'roles' => [$roleLabel],
                'count' => 1,
                'first_ts' => $ts,
                'last_ts' => $ts,
            ];

            return;
        }

        $contributors[$key]['count']++;
        if (! in_array($roleLabel, $contributors[$key]['roles'], true)) {
            $contributors[$key]['roles'][] = $roleLabel;
        }
        if ($ts !== null) {
            if ($contributors[$key]['first_ts'] === null || $ts < $contributors[$key]['first_ts']) {
                $contributors[$key]['first_ts'] = $ts;
            }
            if ($contributors[$key]['last_ts'] === null || $ts > $contributors[$key]['last_ts']) {
                $contributors[$key]['last_ts'] = $ts;
            }
        }
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $contributors
     * @param  Collection<int, ActivityLog>  $logs
     */
    private function mergeLogContributors(array &$contributors, Collection $logs): void
    {
        foreach ($logs as $log) {
            if ($log->user === null) {
                continue;
            }

            $this->pushContributor(
                $contributors,
                $log->user,
                $log->user->position ?: 'Penginput Data',
                $log->created_at,
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $workflow
     * @param  array<int|string, array<string, mixed>>  $contributors
     * @param  list<array<string, mixed>>  $sources
     * @param  Collection<int, ActivityLog>  $logs
     * @return array{workflow: list<array<string, mixed>>, contributors: list<array<string, mixed>>, sources: list<array<string, mixed>>, activities: list<array<string, mixed>>, latest_activity_id: int}
     */
    private function packResult(array $workflow, array $contributors, array $sources, Collection $logs): array
    {
        $formattedContributors = array_values(array_map(function (array $item): array {
            $firstAt = $item['first_ts'] !== null ? Carbon::createFromTimestamp((int) $item['first_ts'])->timezone(self::TZ)->format('d M Y, H:i').' WITA' : null;
            $lastAt = $item['last_ts'] !== null ? Carbon::createFromTimestamp((int) $item['last_ts'])->timezone(self::TZ)->format('d M Y, H:i').' WITA' : null;

            return [
                'name' => $item['name'],
                'email' => $item['email'],
                'nip' => $item['nip'],
                'position' => EmployeePosition::reportText($item['position']),
                'roles' => EmployeePosition::reportText(implode(' · ', $item['roles'])),
                'count' => $item['count'],
                'first_at' => $firstAt,
                'last_at' => $lastAt,
            ];
        }, $contributors));

        usort($formattedContributors, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $activities = $logs->map(fn (ActivityLog $log): array => [
            'event' => $log->event->label(),
            'tone' => $log->event->tone(),
            'description' => $log->description,
            'user_name' => $log->user?->name ?? 'Sistem',
            'user_email' => $log->user?->email,
            'at' => $this->formatWita($log->created_at),
        ])->values()->all();

        $latestId = (int) ($logs->max('id') ?? 0);

        return [
            'workflow' => $workflow,
            'contributors' => $formattedContributors,
            'sources' => $sources,
            'activities' => $activities,
            'latest_activity_id' => $latestId,
        ];
    }

    private function extractFilename(Response $response): ?string
    {
        $disposition = (string) $response->headers->get('Content-Disposition', '');
        if (preg_match('/filename="?([^";]+)"?/i', $disposition, $matches) === 1) {
            return trim($matches[1]);
        }

        return null;
    }

    private function parseDateString(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatWita(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return Carbon::instance($value)->timezone(self::TZ)->format('d M Y, H:i').' WITA';
        }

        if (is_string($value) && $value !== '') {
            try {
                return Carbon::parse($value)->timezone(self::TZ)->format('d M Y, H:i').' WITA';
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function uniqueCode(): string
    {
        do {
            $code = 'DOC-'.strtoupper(Str::random(10));
        } while (DocumentAuditSnapshot::query()->where('code', $code)->exists());

        return $code;
    }
}
