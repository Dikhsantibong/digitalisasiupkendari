<?php

namespace App\Services\Operator;

use App\Enums\EmployeePosition;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Enums\SignatureMode;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\SignatureQrService;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Daily review of the Logsheet Operator (user, 2026-12-11). Once a day has
 * ended, every unit-day with a logsheet asks for review automatically: first
 * the Koordinator Operasi, then the TL Operasi (TL Ophar too). They open the
 * day's logsheet, correct what is needed (operator.logsheet.correct) and mark
 * it reviewed; the sheet, its PDF and the Persetujuan inbox show the marks.
 * Reviewing changes no reading and locks nothing.
 */
class LogsheetDailyReview
{
    /** The first log date that asks for review (the day the feature went live). */
    public const START_DATE = '2026-12-11';

    /** How far back the inbox looks for days still to review. */
    public const LOOKBACK_DAYS = 31;

    public const STAGE_KOORDINATOR = 'koordinator';

    public const STAGE_TL = 'tl';

    public function __construct(
        private readonly SignatureQrService $qr,
        private readonly ReportSignatories $signatories,
    ) {}

    /** The review step the account performs, or null when it reviews none. */
    public static function stageOf(User $user): ?string
    {
        if (! $user->is_active || $user->isSuperAdmin() || $user->isReadOnly()) {
            return null;
        }

        return match (true) {
            $user->hasRole(RoleName::KoordinatorOperasi) => self::STAGE_KOORDINATOR,
            $user->hasRole(RoleName::TeamLeaderOperasi), $user->hasRole(RoleName::TeamLeaderOphar) => self::STAGE_TL,
            default => null,
        };
    }

    /**
     * Unit-days waiting for the user's review, newest first.
     *
     * @return list<array{unit_id: int, unit: string, log_date: string, machines: int, stage: string, koordinator_name: string|null, koordinator_reviewed_at: string|null, url: string, review_url: string}>
     */
    public function pending(User $user, ?Carbon $now = null): array
    {
        $stage = self::stageOf($user);

        if ($stage === null) {
            return [];
        }

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->pluck('name', 'id');

        if ($units->isEmpty()) {
            return [];
        }

        $today = ($now ?? Carbon::now())->copy()->timezone(PresenceRecorder::TIMEZONE)->startOfDay();
        $from = max(self::START_DATE, $today->copy()->subDays(self::LOOKBACK_DAYS)->toDateString());
        $to = $today->copy()->subDay()->toDateString();

        if ($from > $to) {
            return [];
        }

        $days = OperatorLogsheet::query()
            ->whereIn('unit_id', $units->keys())
            ->whereDate('log_date', '>=', $from)
            ->whereDate('log_date', '<=', $to)
            ->get(['unit_id', 'engine_id', 'log_date'])
            ->groupBy(fn (OperatorLogsheet $l): string => $l->unit_id.'|'.$l->log_date->toDateString());

        $reviews = OperatorLogsheetReview::query()
            ->whereIn('unit_id', $units->keys())
            ->whereDate('log_date', '>=', $from)
            ->whereDate('log_date', '<=', $to)
            ->get()
            ->keyBy(fn (OperatorLogsheetReview $r): string => $r->unit_id.'|'.$r->log_date->toDateString());

        return $days
            ->map(function ($sheets, string $key) use ($reviews, $stage, $units): ?array {
                [$unitId, $date] = explode('|', $key);
                $review = $reviews->get($key);
                $waiting = $stage === self::STAGE_KOORDINATOR
                    ? $review?->koordinator_reviewed_at === null
                    : $review?->koordinator_reviewed_at !== null && $review->tl_reviewed_at === null;

                if (! $waiting) {
                    return null;
                }

                return [
                    'unit_id' => (int) $unitId,
                    'unit' => (string) $units->get((int) $unitId),
                    'log_date' => $date,
                    'machines' => $sheets->pluck('engine_id')->unique()->count(),
                    'stage' => $stage,
                    'koordinator_name' => $review?->koordinator_name,
                    'koordinator_reviewed_at' => $review?->koordinator_reviewed_at?->toIso8601String(),
                    'url' => route('operator.logsheet.index', ['unit_id' => (int) $unitId, 'log_date' => $date], false),
                    'review_url' => route('operator.logsheet.review', absolute: false),
                ];
            })
            ->filter()
            ->sortByDesc('log_date')
            ->values()
            ->all();
    }

    /**
     * Mark the unit-day reviewed at the user's step.
     *
     * @throws ValidationException
     */
    public function review(User $user, int $unitId, string $logDate, ?Carbon $now = null): OperatorLogsheetReview
    {
        $stage = self::stageOf($user);
        $now ??= Carbon::now();
        $today = $now->copy()->timezone(PresenceRecorder::TIMEZONE)->toDateString();

        if ($stage === null || ! $user->canAccessUnit($unitId)) {
            throw ValidationException::withMessages(['log_date' => 'Akun Anda tidak mereview logsheet unit ini.']);
        }

        if ($logDate >= $today) {
            throw ValidationException::withMessages(['log_date' => 'Logsheet direview setelah harinya selesai.']);
        }

        if (! OperatorLogsheet::query()->where('unit_id', $unitId)->whereDate('log_date', $logDate)->exists()) {
            throw ValidationException::withMessages(['log_date' => 'Belum ada logsheet pada tanggal ini.']);
        }

        $review = OperatorLogsheetReview::query()->where('unit_id', $unitId)->whereDate('log_date', $logDate)->first()
            ?? new OperatorLogsheetReview(['unit_id' => $unitId, 'log_date' => $logDate]);
        $name = $user->employee?->name ?? $user->name;

        if ($stage === self::STAGE_KOORDINATOR) {
            if ($review->koordinator_reviewed_at !== null) {
                throw ValidationException::withMessages(['log_date' => 'Logsheet hari ini sudah direview Koordinator Operasi.']);
            }

            $review->fill(['koordinator_user_id' => $user->id, 'koordinator_name' => $name, 'koordinator_reviewed_at' => $now]);
        } else {
            if ($review->koordinator_reviewed_at === null) {
                throw ValidationException::withMessages(['log_date' => 'Menunggu review Koordinator Operasi terlebih dahulu.']);
            }

            if ($review->tl_reviewed_at !== null) {
                throw ValidationException::withMessages(['log_date' => 'Logsheet hari ini sudah direview TL Operasi.']);
            }

            $review->fill(['tl_user_id' => $user->id, 'tl_name' => $name, 'tl_reviewed_at' => $now]);
        }

        $review->save();

        return $review;
    }

    /**
     * The review marks of a unit-day for the sheet, and whether the user can
     * mark it now.
     *
     * @return array{applies: bool, koordinator: array{name: string, at: string}|null, tl: array{name: string, at: string}|null, can_review: bool, stage: string|null, review_url: string, signers: list<array{key: string, caption: string, position: string, name: ?string, approved: bool, always_visible: bool, mode: ?string, qr: ?string, image: ?string, verify_url: ?string, signed_at: ?string, signed_at_label: ?string}>}
     */
    public function status(Unit|int $unit, string $logDate, ?User $user = null, ?Carbon $now = null): array
    {
        $unitModel = $unit instanceof Unit ? $unit : Unit::query()->find($unit);
        $unitId = $unit instanceof Unit ? $unit->id : $unit;

        $review = OperatorLogsheetReview::query()->where('unit_id', $unitId)->whereDate('log_date', $logDate)->first();
        $stage = $user !== null ? self::stageOf($user) : null;
        $today = ($now ?? Carbon::now())->copy()->timezone(PresenceRecorder::TIMEZONE)->toDateString();
        $mark = fn (?string $name, ?CarbonInterface $at): ?array => $at === null ? null : [
            'name' => (string) $name,
            'at' => $at->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i'),
        ];

        $canReview = $stage !== null
            && $logDate < $today
            && $logDate >= self::START_DATE
            && $user->canAccessUnit($unitId)
            && match ($stage) {
                self::STAGE_KOORDINATOR => $review?->koordinator_reviewed_at === null,
                default => $review?->koordinator_reviewed_at !== null && $review->tl_reviewed_at === null,
            };

        return [
            // A finished day since the review started (or one reviewed already) shows the marks.
            'applies' => $review !== null || ($logDate >= self::START_DATE && $logDate < $today),
            'koordinator' => $mark($review?->koordinator_name, $review?->koordinator_reviewed_at),
            'tl' => $mark($review?->tl_name, $review?->tl_reviewed_at),
            'can_review' => $canReview,
            'stage' => $stage,
            'review_url' => route('operator.logsheet.review', absolute: false),
            'signers' => $unitModel !== null ? $this->signers($unitModel, $logDate, $review, reviewLoaded: true) : [],
        ];
    }

    /**
     * Build the 3-column signature block in display order (Left → Center → Right):
     * Manager UL (always visible with QR when assigned) · TL Operasi · Koordinator Operasi.
     *
     * @return list<array{key: string, caption: string, position: string, name: ?string, approved: bool, always_visible: bool, mode: ?string, qr: ?string, image: ?string, verify_url: ?string, signed_at: ?string, signed_at_label: ?string}>
     */
    public function signers(Unit $unit, string $logDate, ?OperatorLogsheetReview $review = null, bool $reviewLoaded = false): array
    {
        if (! $reviewLoaded) {
            $review = OperatorLogsheetReview::query()
                ->where('unit_id', $unit->id)
                ->whereDate('log_date', $logDate)
                ->first();
        }

        $managerHolder = $this->signatories->holder($unit, EmployeePosition::ManagerUl);
        $tlHolder = $this->signatories->holder($unit, EmployeePosition::TeamLeaderOperasi);
        $koorHolder = $this->signatories->holder($unit, EmployeePosition::KoordinatorOperasi);

        $emptyMark = ['mode' => null, 'qr' => null, 'image' => null, 'verify_url' => null, 'signed_at' => null];

        // 1. Left: Manager UL (always displayed with verified QR when assigned to the UL).
        $managerSignedAt = $review?->tl_reviewed_at?->toIso8601String()
            ?? Carbon::parse($logDate, PresenceRecorder::TIMEZONE)->toIso8601String();
        $managerMark = $managerHolder !== null
            ? $this->buildMark($managerHolder, $managerSignedAt, fn (): string => $this->qr->verifyUrlForLogsheetManager($unit->id, $logDate))
            : $emptyMark;

        // 2. Center: TL Operasi (effective unit TL position label: TL Operasi / TL Ophar / Project Leader).
        $tlApproved = $review?->tl_reviewed_at !== null;
        $tlMark = $tlApproved
            ? $this->buildMark($tlHolder, $review->tl_reviewed_at->toIso8601String(), fn (): string => $this->qr->verifyUrlForLogsheetReview($review, 'tl'))
            : $emptyMark;

        // 3. Right: Koordinator Operasi.
        $koorApproved = $review?->koordinator_reviewed_at !== null;
        $koorMark = $koorApproved
            ? $this->buildMark($koorHolder, $review->koordinator_reviewed_at->toIso8601String(), fn (): string => $this->qr->verifyUrlForLogsheetReview($review, 'koordinator'))
            : $emptyMark;

        return [
            [
                'key' => 'manager_ul',
                'caption' => 'Mengetahui',
                'position' => $this->signatories->positionLabel($unit, EmployeePosition::ManagerUl),
                'name' => $managerHolder?->name,
                'approved' => $managerHolder !== null,
                'always_visible' => true,
                'signed_at_label' => null,
                ...$managerMark,
            ],
            [
                'key' => 'tl',
                'caption' => 'Menyetujui',
                'position' => $this->signatories->positionLabel($unit, EmployeePosition::TeamLeaderOperasi),
                'name' => $tlApproved ? ($review->tl_name ?: $tlHolder?->name) : $tlHolder?->name,
                'approved' => $tlApproved,
                'always_visible' => false,
                'signed_at_label' => $review?->tl_reviewed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i'),
                ...$tlMark,
            ],
            [
                'key' => 'koordinator',
                'caption' => 'Diperiksa Oleh',
                'position' => $this->signatories->positionLabel($unit, EmployeePosition::KoordinatorOperasi),
                'name' => $koorApproved ? ($review->koordinator_name ?: $koorHolder?->name) : $koorHolder?->name,
                'approved' => $koorApproved,
                'always_visible' => false,
                'signed_at_label' => $review?->koordinator_reviewed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i'),
                ...$koorMark,
            ],
        ];
    }

    /**
     * Monthly logsheet review & approval table for reviewers (Koordinator Operasi,
     * TL Operasi, Super Admin, Project Leader), listing every logged day in the
     * selected month and whether Koordinator / TL Operasi have approved it.
     * Supports either one unit or a collection of units under one UL.
     *
     * @param  Unit|Collection<int, Unit>  $units
     * @param  Collection<int, Machine>  $machines
     * @return array{
     *     summary: array{month: int, year: int, month_label: string, prev_month_date: string, next_month_date: string, total_days: int, pending_koordinator: int, pending_tl: int, approved: int, unapproved_total: int},
     *     rows: list<array<string, mixed>>,
     *     review_url: string,
     *     stage: string|null,
     * }
     */
    public function monthlyOverview(Unit|Collection $units, string $referenceDate, Collection $machines, ?User $user = null, ?Carbon $now = null): array
    {
        $unitList = $units instanceof Collection ? $units : collect([$units]);
        $unitIds = $unitList->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $ref = Carbon::parse($referenceDate, PresenceRecorder::TIMEZONE);
        $month = (int) $ref->month;
        $year = (int) $ref->year;
        $today = ($now ?? Carbon::now())->copy()->timezone(PresenceRecorder::TIMEZONE)->toDateString();
        $stage = $user !== null ? self::stageOf($user) : null;

        $sheets = $unitIds === []
            ? collect()
            : OperatorLogsheet::query()
                ->whereIn('unit_id', $unitIds)
                ->whereYear('log_date', $year)
                ->whereMonth('log_date', $month)
                ->get(['id', 'unit_id', 'engine_id', 'log_date', 'machine_status']);

        $slotCounts = $sheets->isEmpty()
            ? collect()
            : DB::table('operator_logsheet_readings')
                ->whereIn('logsheet_id', $sheets->pluck('id')->all())
                ->selectRaw('logsheet_id, COUNT(DISTINCT SUBSTR(time_slot, 1, 5)) as slots_count')
                ->groupBy('logsheet_id')
                ->pluck('slots_count', 'logsheet_id');

        $reviewsByKey = $unitIds === []
            ? collect()
            : OperatorLogsheetReview::query()
                ->whereIn('unit_id', $unitIds)
                ->whereYear('log_date', $year)
                ->whereMonth('log_date', $month)
                ->get()
                ->keyBy(fn (OperatorLogsheetReview $r): string => $r->unit_id.'|'.$r->log_date->toDateString());

        $activeMachineIds = $machines->pluck('id')->all();
        $totalMachines = count($activeMachineIds);
        $grouped = $sheets->groupBy(fn (OperatorLogsheet $s): string => $s->log_date->toDateString())->sortKeysDesc();

        $pendingKoordinator = 0;
        $pendingTl = 0;
        $approvedCount = 0;
        $rows = [];

        foreach ($grouped as $date => $daySheets) {
            $relevant = $activeMachineIds === []
                ? $daySheets
                : $daySheets->filter(fn (OperatorLogsheet $s): bool => in_array($s->engine_id, $activeMachineIds, true));

            $opsCount = 0;
            $stoppedCount = 0;
            $stoppedBreakdown = [];
            $filledSlots = 0;
            $reportedMachines = $relevant->pluck('engine_id')->unique()->count();

            foreach ($relevant as $sheet) {
                $status = $sheet->currentMachineStatus();
                if ($status === MachineStatus::Ops) {
                    $opsCount++;
                } else {
                    $stoppedCount++;
                    $stoppedBreakdown[$status->value] = ($stoppedBreakdown[$status->value] ?? 0) + 1;
                }
                $filledSlots += (int) ($slotCounts->get($sheet->id) ?? 0);
            }

            $loggedUnitIds = $relevant->pluck('unit_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
            if ($loggedUnitIds === [] && $unitIds !== []) {
                $loggedUnitIds = [$unitIds[0]];
            }

            $koorReviews = [];
            $tlReviews = [];
            $approvableUnitIds = [];

            foreach ($loggedUnitIds as $uid) {
                /** @var OperatorLogsheetReview|null $review */
                $review = $reviewsByKey->get($uid.'|'.$date);
                $hasKoor = $review?->koordinator_reviewed_at !== null;
                $hasTl = $review?->tl_reviewed_at !== null;

                if ($hasKoor) {
                    $koorReviews[] = $review;
                }
                if ($hasTl) {
                    $tlReviews[] = $review;
                }

                $unitCanReview = $stage !== null
                    && $user !== null
                    && $user->canAccessUnit($uid)
                    && $date >= self::START_DATE
                    && $date < $today
                    && match ($stage) {
                        self::STAGE_KOORDINATOR => ! $hasKoor,
                        default => $hasKoor && ! $hasTl,
                    };

                if ($unitCanReview) {
                    $approvableUnitIds[] = $uid;
                }
            }

            $totalLoggedUnits = count($loggedUnitIds);
            $koorApprovedCount = count($koorReviews);
            $tlApprovedCount = count($tlReviews);
            $allKoorApproved = $totalLoggedUnits > 0 && $koorApprovedCount === $totalLoggedUnits;
            $allTlApproved = $totalLoggedUnits > 0 && $tlApprovedCount === $totalLoggedUnits;

            $approvalState = match (true) {
                $allKoorApproved && $allTlApproved => 'approved',
                ! $allTlApproved && ($allKoorApproved || ($koorApprovedCount > 0 && $date >= self::START_DATE && $date < $today)) => 'waiting_tl',
                ! $allKoorApproved && $date >= self::START_DATE && $date < $today => 'waiting_koordinator',
                $date >= $today => 'today',
                default => 'before_review',
            };

            if ($approvalState === 'approved') {
                $approvedCount++;
            } elseif ($approvalState === 'waiting_tl') {
                $pendingTl++;
            } elseif ($approvalState === 'waiting_koordinator') {
                $pendingKoordinator++;
            }

            $koorMark = $this->formatStageOverviewMark($koorReviews, $allKoorApproved, $totalLoggedUnits, 'koordinator');
            $tlMark = $this->formatStageOverviewMark($tlReviews, $allTlApproved, $totalLoggedUnits, 'tl');

            $carbonDate = Carbon::parse($date, PresenceRecorder::TIMEZONE);

            $rows[] = [
                'log_date' => $date,
                'date_label' => Indonesian::dayName($carbonDate).', '.$carbonDate->format('d/m/Y'),
                'total_machines' => $totalMachines,
                'reported_machines' => $reportedMachines,
                'ops_count' => $opsCount,
                'stopped_count' => $stoppedCount,
                'stopped_breakdown' => $stoppedBreakdown,
                'filled_slots' => $filledSlots,
                'approval_state' => $approvalState,
                'can_review' => $approvableUnitIds !== [],
                'approve_unit_ids' => $approvableUnitIds,
                'koordinator' => $koorMark,
                'tl' => $tlMark,
            ];
        }

        return [
            'summary' => [
                'month' => $month,
                'year' => $year,
                'month_label' => Indonesian::monthName($month).' '.$year,
                'prev_month_date' => $ref->copy()->startOfMonth()->subMonth()->endOfMonth()->toDateString(),
                'next_month_date' => $ref->copy()->startOfMonth()->addMonth()->startOfMonth()->toDateString(),
                'total_days' => count($rows),
                'pending_koordinator' => $pendingKoordinator,
                'pending_tl' => $pendingTl,
                'approved' => $approvedCount,
                'unapproved_total' => $pendingKoordinator + $pendingTl,
            ],
            'rows' => $rows,
            'review_url' => route('operator.logsheet.review', absolute: false),
            'stage' => $stage,
        ];
    }

    /**
     * @param  list<OperatorLogsheetReview>  $reviews
     * @return array{approved: bool, name: string|null, at: string|null}
     */
    private function formatStageOverviewMark(array $reviews, bool $allApproved, int $totalUnits, string $role): array
    {
        if ($reviews === []) {
            return ['approved' => false, 'name' => null, 'at' => null];
        }

        $nameField = $role === 'tl' ? 'tl_name' : 'koordinator_name';
        $atField = $role === 'tl' ? 'tl_reviewed_at' : 'koordinator_reviewed_at';

        $names = collect($reviews)->pluck($nameField)->filter()->unique()->values();
        $latestAt = collect($reviews)
            ->pluck($atField)
            ->filter()
            ->sortByDesc(fn (CarbonInterface $dt): int => $dt->getTimestamp())
            ->first();

        $displayName = $totalUnits <= 1 || ($allApproved && $names->count() <= 1)
            ? ($names->first() ? (string) $names->first() : null)
            : count($reviews)."/{$totalUnits} unit".($names->count() === 1 ? ' · '.$names->first() : '');

        return [
            'approved' => $allApproved,
            'name' => $displayName,
            'at' => $latestAt?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d/m H:i'),
        ];
    }

    /**
     * @param  callable(): string  $buildVerifyUrl
     * @return array{mode: string, qr: ?string, image: ?string, verify_url: ?string, signed_at: ?string}
     */
    private function buildMark(?Employee $employee, ?string $signedAt, callable $buildVerifyUrl): array
    {
        $mode = SignatureMode::tryFrom((string) config('reports.signature_mode', SignatureMode::Qr->value))
            ?? SignatureMode::Qr;

        $image = $this->signatories->signatureImage($employee);
        $verifyUrl = $mode === SignatureMode::Text ? null : $buildVerifyUrl();
        $needsQr = $mode === SignatureMode::Qr || ($mode === SignatureMode::Image && $image === null);

        return [
            'mode' => $mode->value,
            'qr' => $needsQr && $verifyUrl !== null ? $this->qr->pngDataUri($verifyUrl) : null,
            'image' => $image,
            'verify_url' => $verifyUrl,
            'signed_at' => $signedAt,
        ];
    }
}
