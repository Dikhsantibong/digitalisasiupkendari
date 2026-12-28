<?php

namespace App\Services\Operator;

use App\Enums\EmployeePosition;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeOrderStatus;
use App\Enums\PermissionName;
use App\Enums\UnitTlStructure;
use App\Models\Employee;
use App\Models\OvertimeOrder;
use App\Models\OvertimeOrderEmployee;
use App\Models\OvertimeOrderStep;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\ReportSignatories;
use App\Support\SpklNumber;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Form lembur of the Pengajuan Absensi (user, 2026-12-28): the SPKL of MKP
 * with its own three signers — the Koordinator of the maker's bagian orders
 * the work, the Team Leader of that bagian checks the result, the Manager UL
 * signs last. The only place for its rules, routing, numbering and signing.
 *
 * Signers come from Data Pegawai ({@see ReportSignatories}) and are fixed when
 * the form is made. A signature is the tanda tangan digital already in Data
 * Pegawai; nothing is drawn or uploaded here. The Jadwal Shift is not changed.
 */
class OvertimeOrderService
{
    /** One SPKL covers one stretch of work. */
    public const MAX_HOURS = 24;

    public const MAX_EMPLOYEES = 15;

    public function __construct(
        private readonly ReportSignatories $signatories,
        private readonly AttendanceRequestService $attendance,
    ) {}

    /** Whether the user sees every SPKL of the units they can open; everybody else only the ones they are part of. */
    public static function seesUnit(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasPermissionTo(PermissionName::OperatorAbsensiWrite)
            || $user->hasPermissionTo(PermissionName::OperatorPengajuanApproveOperasi)
            || ($user->hasPermissionTo(PermissionName::OperatorAbsensiView) && ! $user->hasPermissionTo(PermissionName::OperatorPresensi));
    }

    /** Whether the account's employee is a signer of any SPKL (it then has a Persetujuan inbox). */
    public static function signs(User $user): bool
    {
        return $user->employee !== null && OvertimeOrderStep::query()->where('employee_id', $user->employee->id)->exists();
    }

    /**
     * Who may sign for the maker's bagian: `assigners` in order of preference
     * (Koordinator, then the Project Leader and the Team Leader for a unit
     * without one, or when the Koordinator works the overtime), the checking
     * Team Leader and the Manager UL.
     *
     * @return array{division: string, assigners: list<array{position: EmployeePosition, employee: Employee|null}>, checker: array{position: EmployeePosition, employee: Employee|null}, manager: array{position: EmployeePosition, employee: Employee|null}}
     */
    public function chain(Unit $unit, Employee $maker): array
    {
        $division = OperatorResume::bagianOf($maker);
        $division = $division === 'umum' ? 'operasi' : $division;
        $koordinator = $division === 'fuel_facility' ? EmployeePosition::KoordinatorFuelFacility : EmployeePosition::koordinatorFor($division);
        $checker = $this->signatories->approver($unit, match ($division) {
            'operasi', 'fuel_facility' => EmployeePosition::TeamLeaderOperasi,
            'k3' => EmployeePosition::TeamLeaderK3,
            default => EmployeePosition::TeamLeaderPemeliharaan,
        });

        return [
            'division' => $division,
            'assigners' => [
                ['position' => $koordinator, 'employee' => $this->signatories->holder($unit, $koordinator)],
                ['position' => EmployeePosition::ProjectLeader, 'employee' => $this->signatories->holder($unit, EmployeePosition::ProjectLeader)],
                $checker,
            ],
            'checker' => $checker,
            'manager' => ['position' => EmployeePosition::ManagerUl, 'employee' => $this->signatories->holder($unit, EmployeePosition::ManagerUl)],
        ];
    }

    /**
     * The chain as the form shows it before sending.
     *
     * @return array{assigners: list<array<string, mixed>>, checker: array<string, mixed>, manager: array<string, mixed>}
     */
    public function chainPreview(Unit $unit, Employee $maker): array
    {
        $chain = $this->chain($unit, $maker);
        $present = fn (array $signer): array => [
            'id' => $signer['employee']?->id,
            'name' => $signer['employee']?->name,
            'jabatan' => $signer['position']->value,
            'has_account' => $signer['employee']?->user_id !== null,
        ];

        return [
            'assigners' => array_map($present, $chain['assigners']),
            'checker' => $present($chain['checker']),
            'manager' => $present($chain['manager']),
        ];
    }

    /**
     * Makes the SPKL: checks it, gives it the unit's next number of the month
     * and fixes its signers. A Koordinator (or Project Leader) who sends their
     * team to work has ordered it by sending the form.
     *
     * @param  array{day_type: string, employee_ids: list<int>, description: string, target: string, reason: string, starts_at: CarbonInterface, ends_at: CarbonInterface, result: string|null}  $data
     */
    public function create(Unit $unit, Employee $maker, User $user, array $data): OvertimeOrder
    {
        $assigned = $this->assignedFrom($unit, $data['employee_ids']);
        $this->validatePeriod($data['starts_at'], $data['ends_at']);
        $chain = $this->chain($unit, $maker);
        $ids = $assigned->pluck('id')->all();
        $assigner = $this->assigner($chain['assigners'], $maker, $ids);

        $signers = [
            OvertimeOrderStep::MENUGASKAN => $assigner,
            OvertimeOrderStep::MEMERIKSA => $chain['checker'],
            OvertimeOrderStep::MENGETAHUI => $chain['manager'],
        ];
        $missing = collect($signers)->filter(fn (array $signer): bool => $signer['employee'] === null)->map(fn (array $signer): string => $signer['position']->value)->unique();
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['signers' => 'Belum ada '.$missing->implode(', ').' di Data Pegawai unit ini, jadi form lembur belum bisa disetujui. Minta pengelola melengkapinya dulu.']);
        }

        return DB::transaction(function () use ($unit, $maker, $user, $data, $assigned, $ids, $chain, $signers): OvertimeOrder {
            // One at a time per unit: the number follows on, and nobody is ordered twice for the same hours.
            Unit::query()->whereKey($unit->id)->lockForUpdate()->first();
            $this->validateFree($assigned, $data['starts_at'], $data['ends_at']);

            [$year, $month] = [$data['starts_at']->year, $data['starts_at']->month];
            $sequence = 1 + (int) OvertimeOrder::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->max('sequence');

            $order = OvertimeOrder::query()->create([
                'unit_id' => $unit->id,
                'year' => $year,
                'month' => $month,
                'sequence' => $sequence,
                'number' => SpklNumber::make($unit, $sequence, $month, $year),
                'division' => $chain['division'],
                'requested_by' => $user->id,
                'employee_id' => $maker->id,
                'day_type' => OvertimeDayType::from($data['day_type']),
                'description' => $data['description'],
                'target' => $data['target'],
                'reason' => $data['reason'],
                'starts_at' => $data['starts_at']->format('Y-m-d H:i:s'),
                'ends_at' => $data['ends_at']->format('Y-m-d H:i:s'),
                'result' => $data['result'],
                'status' => OvertimeOrderStatus::MenungguPenugasan,
            ]);

            $order->employees()->createMany($assigned->values()->map(fn (Employee $e, int $index): array => [
                'employee_id' => $e->id, 'name' => $e->name, 'nip' => $e->nip, 'sort_order' => $index,
            ])->all());

            $sequence = 0;
            foreach ($signers as $stage => $signer) {
                $ordersWork = $stage === OvertimeOrderStep::MENUGASKAN && $signer['employee']->id === $maker->id && ! in_array($maker->id, $ids, true);
                $order->steps()->create([
                    'sequence' => ++$sequence,
                    'stage' => $stage,
                    'position' => $this->printedPosition($signer['position'], $unit),
                    'employee_id' => $signer['employee']->id,
                    'name' => $signer['employee']->name,
                    'nip' => $signer['employee']->nip,
                    'signed_by' => $ordersWork ? $user->id : null,
                    'signed_at' => $ordersWork ? now() : null,
                ]);
            }

            return $this->advance($order);
        });
    }

    /** The open step of the order when it is the user's own to sign, else null. */
    public function actionableStep(User $user, OvertimeOrder $order): ?OvertimeOrderStep
    {
        $step = $order->status->awaitsSigner() ? $order->currentStep() : null;

        return $step !== null && ! $user->isReadOnly() && $user->employee !== null && $step->employee_id === $user->employee->id ? $step : null;
    }

    /** Signs the user's step; the order goes on to the next signer. */
    public function sign(User $user, OvertimeOrder $order, ?string $note): OvertimeOrder
    {
        return $this->locked($order, function (OvertimeOrder $order) use ($user, $note): void {
            $step = $this->ownStep($user, $order);
            $step->update(['signed_by' => $user->id, 'signed_at' => now(), 'note' => $note]);
        });
    }

    public function reject(User $user, OvertimeOrder $order, string $reason): OvertimeOrder
    {
        return $this->locked($order, function (OvertimeOrder $order) use ($user, $reason): void {
            $this->ownStep($user, $order);
            $order->update(['status' => OvertimeOrderStatus::Ditolak, 'rejected_by' => $user->id, 'rejected_at' => now(), 'rejection_reason' => $reason]);
        });
    }

    /** Writes the Hasil Pekerjaan, by the maker or an assigned employee, until the Team Leader has checked it. */
    public function fillResult(User $user, OvertimeOrder $order, string $result): OvertimeOrder
    {
        abort_unless($this->isPart($user, $order), 403);

        return $this->locked($order, function (OvertimeOrder $order) use ($result): void {
            abort_unless($order->status->acceptsResult(), 422, 'Hasil pekerjaan sudah diperiksa, jadi tidak bisa diubah lagi.');
            $order->update(['result' => $result]);
        });
    }

    public function cancel(User $user, OvertimeOrder $order): OvertimeOrder
    {
        abort_unless($this->isMaker($user, $order), 403);

        return $this->locked($order, function (OvertimeOrder $order): void {
            abort_unless($order->status->isPending(), 422, 'Form lembur ini sudah selesai.');
            $order->update(['status' => OvertimeOrderStatus::Dibatalkan]);
        });
    }

    /** Whether the user may open the form (PDF): part of it, a signer, or a supervisor of the unit. */
    public function canView(User $user, OvertimeOrder $order): bool
    {
        return $this->isPart($user, $order)
            || ($user->employee !== null && $order->steps->contains('employee_id', $user->employee->id))
            || (self::seesUnit($user) && $user->canAccessUnit($order->unit_id));
    }

    /**
     * The SPKL of the unit in a month (by the day the work starts) plus
     * everything still running, as the page shows them.
     *
     * @return list<array<string, mixed>>
     */
    public function forPage(User $user, Unit $unit, CarbonInterface $from, CarbonInterface $to): array
    {
        $own = $user->employee?->id ?? 0;

        return OvertimeOrder::query()
            ->with(['employees', 'steps.employee:id,signature_path,user_id', 'employee:id,name', 'rejecter:id,name', 'unit:id,name'])
            ->where('unit_id', $unit->id)
            ->where(fn (Builder $query) => $query
                ->whereBetween('starts_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                ->orWhereIn('status', OvertimeOrderStatus::pending()))
            ->when(! self::seesUnit($user), fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('employee_id', $own)
                ->orWhereHas('employees', fn (Builder $assigned) => $assigned->where('employee_id', $own))
                ->orWhereHas('steps', fn (Builder $steps) => $steps->where('employee_id', $own))))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (OvertimeOrder $order): array => $this->present($user, $order))
            ->all();
    }

    /**
     * The SPKL waiting for the user's signature, oldest first (the approval inbox).
     *
     * @return list<array<string, mixed>>
     */
    public function queue(User $user): array
    {
        if ($user->employee === null || $user->isReadOnly()) {
            return [];
        }

        return OvertimeOrder::query()
            ->with(['employees', 'steps.employee:id,signature_path,user_id', 'employee:id,name', 'rejecter:id,name', 'unit:id,name'])
            ->whereIn('status', OvertimeOrderStatus::awaitingSigner())
            ->whereHas('steps', fn (Builder $steps) => $steps->where('employee_id', $user->employee->id)->whereNull('signed_at'))
            ->orderBy('created_at')
            ->get()
            ->filter(fn (OvertimeOrder $order): bool => $this->actionableStep($user, $order) !== null)
            ->map(fn (OvertimeOrder $order): array => $this->present($user, $order))
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(User $user, OvertimeOrder $order): array
    {
        $current = $order->status->isPending() ? $order->currentStep() : null;
        $mine = $this->actionableStep($user, $order);
        $maker = $this->isMaker($user, $order);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'unit' => $order->unit?->name ?? '-',
            'day_type' => $order->day_type->value,
            'day_type_label' => $order->day_type->label(),
            'employees' => $order->employees->map(fn (OvertimeOrderEmployee $e): array => ['id' => $e->employee_id, 'name' => $e->name, 'nip' => $e->nip])->all(),
            'description' => $order->description,
            'target' => $order->target,
            'reason' => $order->reason,
            'start_date' => $order->starts_at->format('Y-m-d'),
            'start_time' => $order->starts_at->format('H:i'),
            'end_date' => $order->ends_at->format('Y-m-d'),
            'end_time' => $order->ends_at->format('H:i'),
            'hours' => $order->hours(),
            'result' => $order->result,
            'status' => $order->status->value,
            'status_label' => $order->statusLabel(),
            'status_tone' => $order->status->tone(),
            'made_by' => $order->employee?->name,
            'created_at' => $order->created_at?->toIso8601String(),
            'rejected_by' => $order->rejecter?->name,
            'rejection_reason' => $order->rejection_reason,
            'steps' => $order->steps->map(fn (OvertimeOrderStep $step): array => [
                'caption' => $step->caption(),
                'position' => $step->position,
                'name' => $step->name,
                'signed_at' => $step->signed_at?->toIso8601String(),
                'current' => $current !== null && $step->is($current),
            ])->all(),
            'pdf_url' => route('operator.lembur.pdf', $order, false),
            'sign_label' => match ($mine?->stage) {
                OvertimeOrderStep::MENUGASKAN => 'Setujui',
                OvertimeOrderStep::MEMERIKSA => 'Setujui Hasil',
                OvertimeOrderStep::MENGETAHUI => 'Ketahui',
                default => null,
            },
            // The signature that will be printed; without one only the date is.
            'has_signature' => $mine === null || ! empty($mine->employee?->signature_path),
            'can' => [
                'sign' => $mine !== null,
                'fill_result' => ! $user->isReadOnly() && $order->status->acceptsResult() && $this->isPart($user, $order),
                'cancel' => $maker && $order->status->isPending(),
                'resubmit' => $maker && $order->status === OvertimeOrderStatus::Ditolak,
            ],
        ];
    }

    /** The unit as the form writes it: the UL's own unit reads "ULPLTD WUA-WUA". */
    public function printedUnit(Unit $unit): string
    {
        $name = mb_strtoupper($unit->name);

        return $unit->service_unit_id !== null && $this->signatories->structureOf($unit) === UnitTlStructure::Terpisah ? 'UL'.$name : $name;
    }

    private function printedPosition(EmployeePosition $position, Unit $unit): string
    {
        return match (true) {
            $position === EmployeePosition::ManagerUl => 'Manager '.($unit->serviceUnit?->name ?? 'UL'),
            $position->isTeamLeader() => str_replace('Team Leader', 'TL', $position->reportLabel()),
            $position === EmployeePosition::ProjectLeader => $position->value,
            // As on the form: the Koordinator of a bagian is MKP's.
            default => 'Koordinator MKP',
        };
    }

    /**
     * Who orders the work: the maker themself when they lead the bagian, else
     * the first leader. Whoever works the overtime does not order it, nor does
     * a leader below them (the Koordinator never orders the Project Leader).
     *
     * @param  list<array{position: EmployeePosition, employee: Employee|null}>  $candidates
     * @param  list<int>  $assignedIds
     * @return array{position: EmployeePosition, employee: Employee|null}
     */
    private function assigner(array $candidates, Employee $maker, array $assignedIds): array
    {
        $highest = collect($candidates)->keys()->last(fn (int $index): bool => in_array($candidates[$index]['employee']?->id, $assignedIds, true));
        $free = collect($candidates)->slice($highest === null ? 0 : $highest + 1)->filter(fn (array $c): bool => $c['employee'] !== null);

        return $free->first(fn (array $c): bool => $c['employee']->id === $maker->id)
            ?? $free->first()
            ?? ['position' => $candidates[$highest === null ? 0 : count($candidates) - 1]['position'], 'employee' => null];
    }

    /**
     * The chosen employees in the order they were picked, all on the unit's Jadwal Shift.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Employee>
     */
    private function assignedFrom(Unit $unit, array $ids): Collection
    {
        $roster = $this->attendance->rosterOf($unit)->keyBy('id');
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if (collect($ids)->contains(fn (int $id): bool => ! $roster->has($id))) {
            throw ValidationException::withMessages(['employee_ids' => 'Pilih karyawan yang ada di Jadwal Shift unit ini.']);
        }

        return collect($ids)->map(fn (int $id): Employee => $roster->get($id));
    }

    private function validatePeriod(CarbonInterface $start, CarbonInterface $end): void
    {
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => 'Jam selesai harus setelah jam mulai. Lembur lewat tengah malam selesai di tanggal berikutnya.']);
        }

        if ($start->diffInMinutes($end) > self::MAX_HOURS * 60) {
            throw ValidationException::withMessages(['ends_at' => 'Satu SPKL paling lama '.self::MAX_HOURS.' jam. Buat SPKL lain untuk hari berikutnya.']);
        }
    }

    /**
     * @param  Collection<int, Employee>  $assigned
     */
    private function validateFree(Collection $assigned, CarbonInterface $start, CarbonInterface $end): void
    {
        $clash = OvertimeOrderEmployee::query()
            ->whereIn('employee_id', $assigned->pluck('id'))
            ->whereHas('order', fn (Builder $order) => $order
                ->whereNotIn('status', OvertimeOrderStatus::void())
                ->where('starts_at', '<', $end->format('Y-m-d H:i:s'))
                ->where('ends_at', '>', $start->format('Y-m-d H:i:s')))
            ->with('order:id,number')
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['employee_ids' => "{$clash->name} sudah ada di SPKL {$clash->order->number} pada jam itu."]);
        }
    }

    /**
     * Runs a change on the freshly read, locked order and moves it to the
     * status its signatures and hasil pekerjaan give.
     *
     * @param  callable(OvertimeOrder): void  $change
     */
    private function locked(OvertimeOrder $order, callable $change): OvertimeOrder
    {
        return DB::transaction(function () use ($order, $change): OvertimeOrder {
            $fresh = OvertimeOrder::query()->lockForUpdate()->findOrFail($order->id);
            $change($fresh);

            return $this->advance($fresh);
        });
    }

    private function advance(OvertimeOrder $order): OvertimeOrder
    {
        $order->load(['steps.employee', 'employees']);

        if (! in_array($order->status, OvertimeOrderStatus::void(), true)) {
            $status = match ($order->currentStep()?->stage) {
                OvertimeOrderStep::MENUGASKAN => OvertimeOrderStatus::MenungguPenugasan,
                OvertimeOrderStep::MEMERIKSA => filled($order->result) ? OvertimeOrderStatus::MenungguPemeriksaan : OvertimeOrderStatus::MenungguHasil,
                OvertimeOrderStep::MENGETAHUI => OvertimeOrderStatus::MenungguMengetahui,
                default => OvertimeOrderStatus::Selesai,
            };
            $order->update(['status' => $status, 'completed_at' => $status === OvertimeOrderStatus::Selesai ? ($order->completed_at ?? now()) : null]);
        }

        return $order;
    }

    private function ownStep(User $user, OvertimeOrder $order): OvertimeOrderStep
    {
        $step = $this->actionableStep($user, $order);
        abort_if($step === null, 403, 'Form lembur ini tidak sedang menunggu persetujuan Anda.');

        return $step;
    }

    private function isMaker(User $user, OvertimeOrder $order): bool
    {
        return ! $user->isReadOnly() && ($order->requested_by === $user->id || ($user->employee !== null && $order->employee_id === $user->employee->id));
    }

    /** The maker or one of the assigned employees. */
    private function isPart(User $user, OvertimeOrder $order): bool
    {
        return $order->requested_by === $user->id
            || ($user->employee !== null && ($order->employee_id === $user->employee->id || $order->employees->contains('employee_id', $user->employee->id)));
    }

    /** "2026-08-10" and "22:00" as the local moment written on the form. */
    public static function moment(string $date, string $time): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $date.' '.$time)->startOfMinute();
    }
}
