<?php

namespace App\Services\Reports;

use App\Enums\AttendanceRequestStatus;
use App\Enums\EmployeePosition;
use App\Enums\OvertimeOrderStatus;
use App\Enums\ReportStatus;
use App\Models\AttendanceRequest;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\OperatorMutasi;
use App\Models\OvertimeOrder;
use App\Models\OvertimeOrderStep;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowLog;
use App\Models\ReportWorkflowStep;
use App\Models\UlReportDocument;
use App\Models\UlReportStep;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\AttendanceRequestService;
use App\Services\Operator\LogsheetDailyReview;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Persetujuan for the Super Admin (user, 2026-12-11): a read-only monitor of
 * every approval of the units they see — what waits and for whom (laporan
 * workflow incl. Laporan UL, pengajuan absensi & form lembur, daily logsheet review, Lembar
 * Mutasi handover) and the history of decisions. The Super Admin has no signer
 * employee, so they never act here: the approve / reject buttons stay with the
 * signers ({@see ApprovalInbox}); every row links to the page where it is decided.
 */
class SuperAdminApprovals
{
    public const TYPES = ['laporan', 'absensi', 'logsheet', 'mutasi'];

    /** Report workflow log actions → label. */
    private const ACTIONS = [
        'ajukan' => 'Diajukan',
        'verifikasi' => 'Diverifikasi',
        'setujui' => 'Disetujui',
        'sahkan' => 'Disahkan',
        'tolak' => 'Ditolak',
    ];

    public function __construct(
        private readonly ReportSignatories $signatories,
        private readonly AttendanceRequestService $attendanceRequests,
    ) {}

    /** How many things wait for a decision in the user's units (the sidebar count). */
    public function pendingCount(User $user): int
    {
        $unitIds = $this->unitIds($user);

        return ReportWorkflow::query()->whereIn('unit_id', $unitIds)->whereIn('status', $this->awaitingReport())->count()
            + UlReportDocument::query()->whereIn('service_unit_id', $user->accessibleServiceUnitIds())->whereIn('status', [ReportStatus::Diajukan->value, ReportStatus::Disetujui->value])->count()
            + AttendanceRequest::query()->whereIn('unit_id', $unitIds)->where('status', AttendanceRequestStatus::MenungguPersetujuan)->count()
            + OvertimeOrder::query()->whereIn('unit_id', $unitIds)->whereIn('status', OvertimeOrderStatus::awaitingSigner())->count()
            + OperatorMutasi::query()->whereIn('unit_id', $unitIds)->whereNotNull('diserahkan_at')->whereNull('diterima_at')->count()
            + count($this->logsheets($user));
    }

    /**
     * Everything waiting for a decision, oldest first per kind.
     *
     * @return array{laporan: list<array<string, mixed>>, absensi: list<array<string, mixed>>, logsheet: list<array<string, mixed>>, mutasi: list<array<string, mixed>>}
     */
    public function pending(User $user): array
    {
        return [
            'laporan' => [...$this->reports($user), ...$this->ulReports($user)],
            'absensi' => [...$this->requests($user), ...$this->overtimes($user)],
            'logsheet' => $this->withReviewers($this->logsheets($user)),
            'mutasi' => $this->mutasi($user),
        ];
    }

    /**
     * The decisions taken in a month (by the date of the decision), latest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(User $user, int $month, int $year, ?string $type = null, ?int $unitId = null): array
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth();
        $unitIds = $unitId !== null ? array_values(array_intersect($this->unitIds($user), [$unitId])) : $this->unitIds($user);
        $wants = fn (string $kind): bool => $type === null || $type === $kind;

        $items = collect();

        if ($wants('laporan')) {
            $items = $items->concat($this->reportHistory($unitIds, $from, $to));
            if ($unitId === null) {
                $items = $items->concat($this->ulHistory($user, $from, $to));
            }
        }
        if ($wants('absensi')) {
            $items = $items->concat($this->requestHistory($unitIds, $from, $to))->concat($this->overtimeHistory($unitIds, $from, $to));
        }
        if ($wants('logsheet')) {
            $items = $items->concat($this->logsheetHistory($unitIds, $from, $to));
        }
        if ($wants('mutasi')) {
            $items = $items->concat($this->mutasiHistory($unitIds, $from, $to));
        }

        return $items->sortByDesc('at')->values()->all();
    }

    /**
     * @return list<int>
     */
    private function unitIds(User $user): array
    {
        return once(fn (): array => Unit::query()->visibleTo($user)->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @return Collection<int, string>
     */
    private function unitNames(): Collection
    {
        return once(fn (): Collection => Unit::query()->pluck('name', 'id'));
    }

    /**
     * @return list<string>
     */
    private function awaitingReport(): array
    {
        return [ReportStatus::Diajukan->value, ReportStatus::Verifikasi->value, ReportStatus::Disetujui->value];
    }

    private function waitingDays(?CarbonInterface $since): int
    {
        return $since === null ? 0 : (int) $since->copy()->startOfDay()->diffInDays(Carbon::now()->startOfDay());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reports(User $user): array
    {
        return ReportWorkflow::query()
            ->whereIn('unit_id', $this->unitIds($user))
            ->whereIn('status', $this->awaitingReport())
            ->with(['steps.employee:id,name', 'submitter:id,name', 'submitter.employee', 'logs'])
            ->orderBy('submitted_at')
            ->get()
            ->map(function (ReportWorkflow $w): array {
                $step = $w->currentStep();
                $since = $step === null ? $w->submitted_at : ($w->steps->first(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence === $step->sequence - 1)?->signed_at ?? $w->submitted_at);

                return [
                    'key' => 'r-'.$w->id,
                    'unit' => $this->unitNames()[$w->unit_id] ?? '-',
                    'title' => $w->module->label(),
                    'period' => Indonesian::monthName($w->month).' '.$w->year,
                    'status' => $w->module->statusLabel($w->status),
                    'waiting_for' => $step === null ? null : trim($step->caption.' · '.($step->employee?->name ?? 'belum ada penanda tangan').' ('.$step->position.')'),
                    'submitted_by' => $w->submitter?->name,
                    'submitted_position' => $w->submitterJabatan(),
                    'submitted_at' => $w->submitted_at?->toIso8601String(),
                    'waiting_days' => $this->waitingDays($since),
                    'steps' => $w->steps->filter(fn (ReportWorkflowStep $s): bool => $s->isPengesahan())->sortBy('sequence')->map(fn (ReportWorkflowStep $s): array => [
                        'sequence' => $s->sequence,
                        'caption' => $s->caption,
                        'position' => $s->position,
                        'name' => $s->employee?->name,
                        'signed_at' => $s->signed_at?->toIso8601String(),
                        'current' => $step !== null && $s->is($step),
                    ])->values()->all(),
                    ...ApprovalInbox::links($w->module, $w->unit_id, $w->month, $w->year),
                ];
            })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ulReports(User $user): array
    {
        return UlReportDocument::query()
            ->whereIn('service_unit_id', $user->accessibleServiceUnitIds())
            ->whereIn('status', [ReportStatus::Diajukan->value, ReportStatus::Disetujui->value])
            ->with(['steps.employee:id,name', 'submitter:id,name', 'serviceUnit:id,name'])
            ->orderBy('submitted_at')
            ->get()
            ->map(function (UlReportDocument $d): array {
                $step = $d->steps->sortBy('sequence')->first(fn (UlReportStep $s): bool => $s->signed_at === null);
                $since = $step === null ? $d->submitted_at : ($d->steps->firstWhere('sequence', $step->sequence - 1)?->signed_at ?? $d->submitted_at);
                $query = ['kind' => $d->kind, 'ul_id' => $d->service_unit_id, 'month' => $d->month, 'year' => $d->year];

                return [
                    'key' => 'ul-'.$d->id,
                    'unit' => $d->serviceUnit?->name ?? '-',
                    'title' => (UlReport::KINDS[$d->kind][0] ?? $d->kind).' (Laporan UL)',
                    'period' => Indonesian::monthName($d->month).' '.$d->year,
                    'status' => UlReportWorkflow::statusLabel($d->status),
                    'waiting_for' => $step === null ? null : trim($step->caption.' · '.($step->employee?->name ?? 'belum ada penanda tangan').' ('.$step->position.')'),
                    'submitted_by' => $d->submitter?->name,
                    'submitted_position' => 'Admin UL',
                    'submitted_at' => $d->submitted_at?->toIso8601String(),
                    'waiting_days' => $this->waitingDays($since),
                    'steps' => $d->steps->sortBy('sequence')->map(fn (UlReportStep $s): array => [
                        'sequence' => $s->sequence,
                        'caption' => $s->caption,
                        'position' => $s->position,
                        'name' => $s->employee?->name,
                        'signed_at' => $s->signed_at?->toIso8601String(),
                        'current' => $step !== null && $s->is($step),
                    ])->values()->all(),
                    'view_url' => route('laporan-ul.pdf', $query, false),
                    'download_url' => route('laporan-ul.pdf', [...$query, 'download' => 1], false),
                    'document_url' => route('laporan-ul.show', $query, false),
                ];
            })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function requests(User $user): array
    {
        return AttendanceRequest::query()
            ->whereIn('unit_id', $this->unitIds($user))
            ->where('status', AttendanceRequestStatus::MenungguPersetujuan)
            ->with(['employee:id,name,regu,position,division,user_id', 'employee.user', 'requester', 'substitute:id,name', 'unit:id,name,tl_structure'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (AttendanceRequest $r): array => [
                'key' => 'a-'.$r->id,
                'unit' => $this->unitNames()[$r->unit_id] ?? '-',
                'title' => $r->type->label().' · '.($r->employee?->name ?? '-'),
                'detail' => trim(($r->employee?->position ?? '').($r->employee?->regu ? ' · Regu '.$r->employee->regu : '').($r->substitute ? ' · Pengganti '.$r->substitute->name : '')),
                'period' => $this->dateRange($r->start_date, $r->end_date),
                'reason' => $r->reason,
                'status' => $r->status->label(),
                'waiting_for' => $this->requestDeciders($r),
                'submitted_at' => $r->created_at?->toIso8601String(),
                'waiting_days' => $this->waitingDays($r->created_at),
                'url' => route('operator.pengajuan.index', ['unit_id' => $r->unit_id], false),
            ])->values()->all();
    }

    /**
     * The jabatan that may decide a pengajuan absensi, in the words of the unit's
     * TL structure (the routing of {@see AttendanceRequestService::canApprove()}).
     */
    private function requestDeciders(AttendanceRequest $request): ?string
    {
        if ($request->unit === null) {
            return null;
        }

        $holder = fn (EmployeePosition $position): string => $this->signatories->effectivePosition($request->unit, $position)->value;

        return $this->attendanceRequests->isHarRequest($request)
            ? $holder(EmployeePosition::TeamLeaderPemeliharaan)
            : EmployeePosition::KoordinatorOperasi->value.' atau '.$holder(EmployeePosition::TeamLeaderOperasi);
    }

    /**
     * Form lembur (SPKL) waiting for one of its signers.
     *
     * @return list<array<string, mixed>>
     */
    private function overtimes(User $user): array
    {
        return OvertimeOrder::query()
            ->whereIn('unit_id', $this->unitIds($user))
            ->whereIn('status', OvertimeOrderStatus::awaitingSigner())
            ->with(['employees', 'steps'])
            ->orderBy('created_at')
            ->get()
            ->map(function (OvertimeOrder $o): array {
                $step = $o->currentStep();

                return [
                    'key' => 'sp-'.$o->id,
                    'unit' => $this->unitNames()[$o->unit_id] ?? '-',
                    'title' => 'Form Lembur · '.$o->employees->pluck('name')->implode(', '),
                    'detail' => trim("SPKL {$o->number} · Menunggu ".($step?->name ?? '-').($step ? " ({$step->position})" : '')),
                    'number' => "SPKL {$o->number}",
                    'period' => $this->dateRange($o->starts_at, $o->ends_at),
                    'reason' => $o->reason,
                    'status' => $o->statusLabel(),
                    'submitted_at' => $o->created_at?->toIso8601String(),
                    'waiting_days' => $this->waitingDays($o->steps->whereNotNull('signed_at')->last()?->signed_at ?? $o->created_at),
                    'steps' => $o->steps->map(fn (OvertimeOrderStep $s): array => [
                        'sequence' => $s->sequence,
                        'caption' => $s->caption(),
                        'position' => $s->position,
                        'name' => $s->name,
                        'signed_at' => $s->signed_at?->toIso8601String(),
                        'current' => $step !== null && $s->is($step),
                    ])->values()->all(),
                    'url' => route('operator.pengajuan.index', ['unit_id' => $o->unit_id], false),
                ];
            })->values()->all();
    }

    /**
     * Unit-days of Logsheet Operator still waiting for the Koordinator Operasi
     * or the TL Operasi review (same window as {@see LogsheetDailyReview::pending()}).
     *
     * @return list<array<string, mixed>>
     */
    private function logsheets(User $user): array
    {
        return once(function () use ($user): array {
            $today = Carbon::now()->timezone(PresenceRecorder::TIMEZONE)->startOfDay();
            $from = max(LogsheetDailyReview::START_DATE, $today->copy()->subDays(LogsheetDailyReview::LOOKBACK_DAYS)->toDateString());
            $to = $today->copy()->subDay()->toDateString();
            if ($from > $to) {
                return [];
            }

            $unitIds = $this->unitIds($user);
            $days = OperatorLogsheet::query()
                ->whereIn('unit_id', $unitIds)
                ->whereDate('log_date', '>=', $from)
                ->whereDate('log_date', '<=', $to)
                ->get(['unit_id', 'engine_id', 'log_date'])
                ->groupBy(fn (OperatorLogsheet $l): string => $l->unit_id.'|'.$l->log_date->toDateString());
            $reviews = OperatorLogsheetReview::query()
                ->whereIn('unit_id', $unitIds)
                ->whereDate('log_date', '>=', $from)
                ->whereDate('log_date', '<=', $to)
                ->get()
                ->keyBy(fn (OperatorLogsheetReview $r): string => $r->unit_id.'|'.$r->log_date->toDateString());

            $dailyReview = app(LogsheetDailyReview::class);

            return $days->map(function (Collection $sheets, string $key) use ($reviews, $dailyReview): ?array {
                [$unitId, $date] = explode('|', $key);
                $review = $reviews->get($key);
                if ($review?->tl_reviewed_at !== null) {
                    return null;
                }
                $koordinatorDone = $review?->koordinator_reviewed_at !== null;

                return [
                    'key' => 'l-'.$key,
                    'unit_id' => (int) $unitId,
                    'unit' => $this->unitNames()[(int) $unitId] ?? '-',
                    'title' => 'Logsheet '.Carbon::parse($date)->locale('id')->isoFormat('dddd, D MMMM Y'),
                    'detail' => $sheets->pluck('engine_id')->unique()->count().' mesin',
                    'log_date' => $date,
                    // "TL Ophar" on a unit led by a TL Ophar such as PLTD Langara (user, 2026-12-22).
                    'status' => $koordinatorDone ? 'Menunggu '.$dailyReview->tlLabel((int) $unitId) : 'Menunggu Koordinator Operasi',
                    'reviewed' => $koordinatorDone ? 'Koordinator: '.$review->koordinator_name : null,
                    'reviewed_by' => $koordinatorDone ? $review->koordinator_name : null,
                    'reviewed_at' => $review?->koordinator_reviewed_at?->toIso8601String(),
                    'waiting_days' => $this->waitingDays(Carbon::parse($date)->addDay()),
                    'url' => route('operator.logsheet.index', ['unit_id' => (int) $unitId, 'log_date' => $date], false),
                ];
            })->filter()->sortBy('log_date')->values()->all();
        });
    }

    /**
     * The two review steps of every waiting logsheet day with the holder of each
     * jabatan. Kept out of {@see logsheets()}, which the sidebar counts on every page.
     *
     * @param  list<array<string, mixed>>  $days
     * @return list<array<string, mixed>>
     */
    private function withReviewers(array $days): array
    {
        $units = Unit::query()->whereKey(array_unique(array_column($days, 'unit_id')))->get()->keyBy('id');
        $reviewers = $units->map(fn (Unit $unit): array => [
            'koordinator' => $this->signatories->holder($unit, EmployeePosition::KoordinatorOperasi)?->name,
            'tl' => $this->signatories->approver($unit, EmployeePosition::TeamLeaderOperasi),
        ]);

        return array_map(function (array $day) use ($reviewers): array {
            ['koordinator' => $koordinator, 'tl' => $tl] = $reviewers[$day['unit_id']];
            $reviewed = $day['reviewed_at'] !== null;

            return [...$day, 'steps' => [
                ['sequence' => 1, 'caption' => 'Review', 'position' => EmployeePosition::KoordinatorOperasi->value, 'name' => $day['reviewed_by'] ?? $koordinator, 'signed_at' => $day['reviewed_at'], 'current' => ! $reviewed],
                ['sequence' => 2, 'caption' => 'Review', 'position' => $tl['position']->value, 'name' => $tl['employee']?->name, 'signed_at' => null, 'current' => $reviewed],
            ]];
        }, $days);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mutasi(User $user): array
    {
        return OperatorMutasi::query()
            ->whereIn('unit_id', $this->unitIds($user))
            ->whereNotNull('diserahkan_at')
            ->whereNull('diterima_at')
            ->orderBy('diserahkan_at')
            ->get()
            ->map(fn (OperatorMutasi $m): array => [
                'key' => 'm-'.$m->id,
                'unit' => $this->unitNames()[$m->unit_id] ?? '-',
                'title' => 'Lembar Mutasi '.$m->tanggal->locale('id')->isoFormat('D MMM Y').' · Shift '.ucfirst($m->shift),
                'detail' => 'Diserahkan '.($m->penyerah_nama ?: '-').($m->regu_penyerah ? ' (Regu '.$m->regu_penyerah.')' : ''),
                'status' => 'Menunggu diterima regu berikutnya',
                'submitted_at' => $m->diserahkan_at?->toIso8601String(),
                'waiting_days' => $this->waitingDays($m->diserahkan_at),
                'url' => route('operator.mutasi.index', ['unit_id' => $m->unit_id, 'tanggal' => $m->tanggal->toDateString(), 'shift' => $m->shift], false),
            ])->values()->all();
    }

    /**
     * @param  list<int>  $unitIds
     * @return Collection<int, array<string, mixed>>
     */
    private function reportHistory(array $unitIds, Carbon $from, Carbon $to): Collection
    {
        return ReportWorkflowLog::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereHas('workflow', fn ($q) => $q->whereIn('unit_id', $unitIds))
            ->with('workflow')
            ->get()
            ->map(fn (ReportWorkflowLog $log): array => [
                'key' => 'rl-'.$log->id,
                'type' => 'laporan',
                'at' => $log->created_at?->toIso8601String(),
                'unit' => $this->unitNames()[$log->workflow->unit_id] ?? '-',
                'title' => $log->workflow->module->label().' · '.Indonesian::monthName($log->workflow->month).' '.$log->workflow->year,
                'action' => self::ACTIONS[$log->action] ?? ucfirst($log->action),
                'tone' => $this->tone($log->action),
                'by' => trim(($log->user_name ?? '-').($log->jabatan ? ' · '.$log->jabatan : '')),
                'note' => $log->note,
                'url' => $log->workflow->module->documentUrl($log->workflow->unit_id, $log->workflow->month, $log->workflow->year),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function ulHistory(User $user, Carbon $from, Carbon $to): Collection
    {
        $between = fn ($q) => $q->whereBetween('created_at', [$from, $to]);

        return UlReportDocument::query()
            ->whereIn('service_unit_id', $user->accessibleServiceUnitIds())
            ->whereHas('logs', $between)
            ->with(['logs' => $between, 'serviceUnit:id,name'])
            ->get()
            ->flatMap(fn (UlReportDocument $d): array => $d->logs->map(fn ($log): array => [
                'key' => 'ul-'.$log->id,
                'type' => 'laporan',
                'at' => $log->created_at?->toIso8601String(),
                'unit' => $d->serviceUnit?->name ?? '-',
                'title' => (UlReport::KINDS[$d->kind][0] ?? $d->kind).' (Laporan UL) · '.Indonesian::monthName($d->month).' '.$d->year,
                'action' => self::ACTIONS[$log->action] ?? ucfirst($log->action),
                'tone' => $this->tone($log->action),
                'by' => trim(($log->user_name ?? '-').($log->jabatan ? ' · '.$log->jabatan : '')),
                'note' => $log->note,
                'url' => route('laporan-ul.show', ['kind' => $d->kind, 'ul_id' => $d->service_unit_id, 'month' => $d->month, 'year' => $d->year], false),
            ])->all());
    }

    /**
     * @param  list<int>  $unitIds
     * @return Collection<int, array<string, mixed>>
     */
    private function requestHistory(array $unitIds, Carbon $from, Carbon $to): Collection
    {
        return AttendanceRequest::query()
            ->whereIn('unit_id', $unitIds)
            ->whereNotNull('decided_at')
            ->whereBetween('decided_at', [$from, $to])
            ->with(['employee:id,name', 'decider:id,name'])
            ->get()
            ->map(fn (AttendanceRequest $r): array => [
                'key' => 'ah-'.$r->id,
                'type' => 'absensi',
                'at' => $r->decided_at?->toIso8601String(),
                'unit' => $this->unitNames()[$r->unit_id] ?? '-',
                'title' => $r->type->label().' · '.($r->employee?->name ?? '-').' · '.$this->dateRange($r->start_date, $r->end_date),
                'action' => $r->status->label(),
                'tone' => match ($r->status) {
                    AttendanceRequestStatus::Disetujui => 'success',
                    AttendanceRequestStatus::Ditolak => 'danger',
                    default => 'neutral',
                },
                'by' => $r->decider?->name ?? '-',
                'note' => $r->decision_note,
                'url' => route('operator.pengajuan.index', ['unit_id' => $r->unit_id], false),
            ]);
    }

    /**
     * @param  list<int>  $unitIds
     * @return Collection<int, array<string, mixed>>
     */
    private function overtimeHistory(array $unitIds, Carbon $from, Carbon $to): Collection
    {
        return OvertimeOrder::query()
            ->whereIn('unit_id', $unitIds)
            ->where(fn ($q) => $q->whereBetween('rejected_at', [$from, $to])->orWhereHas('steps', fn ($steps) => $steps->whereBetween('signed_at', [$from, $to])))
            ->with(['employees', 'steps', 'rejecter:id,name'])
            ->get()
            ->flatMap(function (OvertimeOrder $o) use ($from, $to): array {
                $base = [
                    'type' => 'absensi',
                    'unit' => $this->unitNames()[$o->unit_id] ?? '-',
                    'title' => "Form Lembur {$o->number} · ".$o->employees->pluck('name')->implode(', '),
                    'url' => route('operator.pengajuan.index', ['unit_id' => $o->unit_id, 'month' => $o->month, 'year' => $o->year], false),
                ];
                $rows = $o->steps
                    ->filter(fn (OvertimeOrderStep $s): bool => $s->signed_at?->between($from, $to) === true)
                    ->map(fn (OvertimeOrderStep $s): array => [
                        ...$base, 'key' => 'sph-'.$s->id, 'at' => $s->signed_at->toIso8601String(), 'action' => 'Ditandatangani', 'tone' => 'success', 'by' => "{$s->name} · {$s->position}", 'note' => $s->note,
                    ])->values()->all();
                if ($o->rejected_at?->between($from, $to)) {
                    $rows[] = [...$base, 'key' => 'spr-'.$o->id, 'at' => $o->rejected_at->toIso8601String(), 'action' => 'Ditolak', 'tone' => 'danger', 'by' => $o->rejecter?->name ?? '-', 'note' => $o->rejection_reason];
                }

                return $rows;
            });
    }

    /**
     * @param  list<int>  $unitIds
     * @return Collection<int, array<string, mixed>>
     */
    private function logsheetHistory(array $unitIds, Carbon $from, Carbon $to): Collection
    {
        $dailyReview = app(LogsheetDailyReview::class);

        return OperatorLogsheetReview::query()
            ->whereIn('unit_id', $unitIds)
            ->where(fn ($q) => $q->whereBetween('koordinator_reviewed_at', [$from, $to])->orWhereBetween('tl_reviewed_at', [$from, $to]))
            ->get()
            ->flatMap(function (OperatorLogsheetReview $r) use ($from, $to, $dailyReview): array {
                $base = [
                    'type' => 'logsheet',
                    'unit' => $this->unitNames()[$r->unit_id] ?? '-',
                    'title' => 'Logsheet '.$r->log_date->locale('id')->isoFormat('dddd, D MMMM Y'),
                    'tone' => 'success',
                    'note' => null,
                    'url' => route('operator.logsheet.index', ['unit_id' => $r->unit_id, 'log_date' => $r->log_date->toDateString()], false),
                ];
                $rows = [];
                if ($r->koordinator_reviewed_at?->between($from, $to)) {
                    $rows[] = [...$base, 'key' => 'lk-'.$r->id, 'at' => $r->koordinator_reviewed_at->toIso8601String(), 'action' => 'Direview Koordinator Operasi', 'by' => $r->koordinator_name ?? '-'];
                }
                if ($r->tl_reviewed_at?->between($from, $to)) {
                    $rows[] = [...$base, 'key' => 'lt-'.$r->id, 'at' => $r->tl_reviewed_at->toIso8601String(), 'action' => 'Direview '.$dailyReview->tlLabel($r->unit_id), 'by' => $r->tl_name ?? '-'];
                }

                return $rows;
            });
    }

    /**
     * @param  list<int>  $unitIds
     * @return Collection<int, array<string, mixed>>
     */
    private function mutasiHistory(array $unitIds, Carbon $from, Carbon $to): Collection
    {
        return OperatorMutasi::query()
            ->whereIn('unit_id', $unitIds)
            ->whereBetween('diterima_at', [$from, $to])
            ->get()
            ->map(fn (OperatorMutasi $m): array => [
                'key' => 'mh-'.$m->id,
                'type' => 'mutasi',
                'at' => $m->diterima_at?->toIso8601String(),
                'unit' => $this->unitNames()[$m->unit_id] ?? '-',
                'title' => 'Lembar Mutasi '.$m->tanggal->locale('id')->isoFormat('D MMM Y').' · Shift '.ucfirst($m->shift),
                'action' => 'Diterima',
                'tone' => 'success',
                'by' => trim(($m->penerima_nama ?: '-').($m->regu_penerima ? ' (Regu '.$m->regu_penerima.')' : '')).' dari '.($m->penyerah_nama ?: '-'),
                'note' => null,
                'url' => route('operator.mutasi.index', ['unit_id' => $m->unit_id, 'tanggal' => $m->tanggal->toDateString(), 'shift' => $m->shift], false),
            ]);
    }

    private function tone(string $action): string
    {
        return match ($action) {
            'tolak' => 'danger',
            'ajukan' => 'info',
            'sahkan' => 'success',
            default => 'success',
        };
    }

    private function dateRange(CarbonInterface $start, CarbonInterface $end): string
    {
        return $start->isSameDay($end)
            ? $start->locale('id')->isoFormat('D MMM Y')
            : $start->locale('id')->isoFormat('D MMM').' – '.$end->locale('id')->isoFormat('D MMM Y');
    }
}
