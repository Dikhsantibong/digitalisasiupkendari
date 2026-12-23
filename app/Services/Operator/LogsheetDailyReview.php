<?php

namespace App\Services\Operator;

use App\Enums\EmployeePosition;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Enums\SignatureMode;
use App\Enums\UnitTlStructure;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\LogsheetMachineHours;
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
 *
 * Only the unit's own leaders review it (user, 2026-12-22): the Koordinator
 * Operasi assigned to the unit, and as TL the TL Ophar of an Ophar unit (PLTD
 * Langara) — never the TL Operasi of another unit of the UL — or the TL
 * Operasi of a Terpisah unit and of the containerized units it leads.
 */
class LogsheetDailyReview
{
    /** The first log date that asks for review (the day the feature went live). */
    public const START_DATE = '2026-12-11';

    /** How far back the inbox looks for days still to review. */
    public const LOOKBACK_DAYS = 31;

    public const STAGE_KOORDINATOR = 'koordinator';

    public const STAGE_TL = 'tl';

    /** @var array<string, bool> */
    private array $reviewsUnit = [];

    /** @var array<int, string> */
    private array $tlLabels = [];

    public function __construct(
        private readonly SignatureQrService $qr,
        private readonly ReportSignatories $signatories,
    ) {}

    /**
     * Whether the user takes their review step on the unit: the Koordinator
     * Operasi of the unit; as TL a TL Operasi / TL Ophar assigned to the unit
     * itself (PLTD Langara: its TL Ophar), or the TL Operasi leading a
     * containerized unit of its UL.
     */
    public function reviewsUnit(User $user, Unit|int $unit): bool
    {
        $stage = self::stageOf($user);
        $unitModel = $unit instanceof Unit ? $unit : Unit::query()->find($unit, ['id', 'tl_structure']);

        if ($stage === null || $unitModel === null) {
            return false;
        }

        return $this->reviewsUnit[$user->id.'|'.$unitModel->id] ??= $this->decideReviewsUnit($user, $unitModel, $stage);
    }

    /** The name of the TL review step on the unit's sheets: "TL Ophar" in an Ophar unit. */
    public function tlLabel(Unit|int $unit): string
    {
        $unitId = (int) ($unit instanceof Unit ? $unit->id : $unit);

        return $this->tlLabels[$unitId] ??= (function () use ($unit): string {
            $unitModel = $unit instanceof Unit ? $unit : Unit::query()->find($unit, ['id', 'tl_structure']);

            return $unitModel !== null && $this->signatories->structureOf($unitModel) === UnitTlStructure::Ophar
                ? 'TL Ophar'
                : 'TL Operasi';
        })();
    }

    private function decideReviewsUnit(User $user, Unit $unit, string $stage): bool
    {
        if (! $user->isAssignedToUnit($unit)) {
            return false;
        }

        if ($stage === self::STAGE_KOORDINATOR) {
            return $user->hasRole(RoleName::KoordinatorOperasi);
        }

        // A containerized unit has no TL of its own: the TL Operasi of its UL leads it (AccessControl).
        if ($this->signatories->structureOf($unit) === UnitTlStructure::Containerized) {
            return true;
        }

        // Otherwise only a TL assigned to the unit itself: the TL Ophar of PLTD Langara, never
        // the TL Operasi of PLTD Wua-Wua next to it in the UL (user, 2026-12-22).
        return $user->roleAssignments()
            ->where('unit_id', $unit->id)
            ->whereHas('role', fn ($query) => $query->whereIn('name', [RoleName::TeamLeaderOperasi->value, RoleName::TeamLeaderOphar->value]))
            ->exists();
    }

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
     * @return list<array{unit_id: int, unit: string, log_date: string, machines: int, stage: string, tl_label: string, koordinator_name: string|null, koordinator_reviewed_at: string|null, url: string, review_url: string}>
     */
    public function pending(User $user, ?Carbon $now = null): array
    {
        $stage = self::stageOf($user);

        if ($stage === null) {
            return [];
        }

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->get(['id', 'name', 'tl_structure'])
            ->filter(fn (Unit $unit): bool => $this->reviewsUnit($user, $unit));
        $tlLabels = $units->mapWithKeys(fn (Unit $unit): array => [$unit->id => $this->tlLabel($unit)]);
        $units = $units->pluck('name', 'id');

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
            ->map(function ($sheets, string $key) use ($reviews, $stage, $units, $tlLabels): ?array {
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
                    'tl_label' => (string) $tlLabels->get((int) $unitId),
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

        if ($stage === null || ! $this->reviewsUnit($user, $unitId)) {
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
                throw ValidationException::withMessages(['log_date' => 'Logsheet hari ini sudah direview '.$this->tlLabel($unitId).'.']);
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
     * @return array{applies: bool, koordinator: array{name: string, at: string}|null, tl: array{name: string, at: string}|null, can_review: bool, stage: string|null, tl_label: string, review_url: string, signers: list<array{key: string, caption: string, position: string, name: ?string, approved: bool, always_visible: bool, mode: ?string, qr: ?string, image: ?string, verify_url: ?string, signed_at: ?string, signed_at_label: ?string}>}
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
            && $this->reviewsUnit($user, $unitModel ?? $unitId)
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
            'tl_label' => $this->tlLabel($unitModel ?? $unitId),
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
        ['position' => $tlPosition, 'employee' => $tlHolder] = $this->signatories->approver($unit, EmployeePosition::TeamLeaderOperasi);
        $koorHolder = $this->signatories->holder($unit, EmployeePosition::KoordinatorOperasi);

        $emptyMark = ['mode' => null, 'qr' => null, 'image' => null, 'verify_url' => null, 'signed_at' => null];

        // 1. Left: Manager UL (always displayed with verified QR when assigned to the UL).
        $managerSignedAt = $review?->tl_reviewed_at?->toIso8601String()
            ?? Carbon::parse($logDate, PresenceRecorder::TIMEZONE)->toIso8601String();
        $managerMark = $managerHolder !== null
            ? $this->buildMark($managerHolder, $managerSignedAt, fn (): string => $this->qr->verifyUrlForLogsheetManager($unit->id, $logDate))
            : $emptyMark;

        // 2. Center: TL Operasi (TL Operasi / TL Ophar; a containerized unit: the UL's TL Operasi).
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
                'position' => $tlPosition->reportLabel(),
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
     * `empty_days` (only with $withEmptyDays) are the month's days up to today
     * without any logsheet: state "resting" when every machine reported was
     * left standby / out, else "empty".
     *
     * @param  Unit|Collection<int, Unit>  $units
     * @param  Collection<int, Machine>  $machines
     * @return array{
     *     summary: array{month: int, year: int, month_label: string, prev_month_date: string, next_month_date: string, total_days: int, pending_koordinator: int, pending_tl: int, approved: int, unapproved_total: int},
     *     rows: list<array<string, mixed>>,
     *     empty_days: list<array<string, mixed>>,
     *     review_url: string,
     *     stage: string|null,
     *     tl_label: string,
     * }
     */
    public function monthlyOverview(Unit|Collection $units, string $referenceDate, Collection $machines, ?User $user = null, ?Carbon $now = null, bool $withEmptyDays = false): array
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
        // Machines left standby / out without an entry that day still have their last status (user, 2026-12-23).
        $resting = $sheets->isEmpty() && ! $withEmptyDays ? [] : app(LogsheetMachineHours::class)->carriedDays($activeMachineIds, $ref->copy()->startOfMonth()->toDateString(), $ref->copy()->endOfMonth()->toDateString())['resting'];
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

            $loggedEngineIds = $relevant->pluck('engine_id')->all();
            foreach ($resting as $machineId => $days) {
                if (isset($days[$date]) && ! in_array($machineId, $loggedEngineIds, true)) {
                    $stoppedCount++;
                    $reportedMachines++;
                    $stoppedBreakdown[$days[$date]->value] = ($stoppedBreakdown[$days[$date]->value] ?? 0) + 1;
                }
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
                    && $this->reviewsUnit($user, $unitList->firstWhere('id', $uid) ?? $uid)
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

        $emptyDays = [];
        for ($day = $ref->copy()->endOfMonth()->startOfDay(); $withEmptyDays && $day->month === $month; $day->subDay()) {
            $date = $day->toDateString();
            if ($date > $today || $grouped->has($date)) {
                continue;
            }

            $breakdown = [];
            foreach ($resting as $days) {
                if (isset($days[$date])) {
                    $breakdown[$days[$date]->value] = ($breakdown[$days[$date]->value] ?? 0) + 1;
                }
            }
            $stopped = array_sum($breakdown);

            $emptyDays[] = [
                'log_date' => $date,
                'date_label' => Indonesian::dayName($day).', '.$day->format('d/m/Y'),
                'total_machines' => $totalMachines,
                'reported_machines' => $stopped,
                'ops_count' => 0,
                'stopped_count' => $stopped,
                'stopped_breakdown' => $breakdown,
                'filled_slots' => 0,
                'approval_state' => $date === $today ? 'today' : ($stopped > 0 && $stopped === $totalMachines ? 'resting' : 'empty'),
                'can_review' => false,
                'approve_unit_ids' => [],
                'koordinator' => ['approved' => false, 'name' => null, 'at' => null],
                'tl' => ['approved' => false, 'name' => null, 'at' => null],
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
            'empty_days' => $emptyDays,
            'review_url' => route('operator.logsheet.review', absolute: false),
            'stage' => $stage,
            // "TL Ophar" when every unit of the table is led by a TL Ophar (PLTD Langara).
            'tl_label' => $unitList->map(fn (Unit $unit): string => $this->tlLabel($unit))->unique()->sort()->implode(' / ') ?: 'TL Operasi',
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
