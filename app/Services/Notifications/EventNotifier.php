<?php

namespace App\Services\Notifications;

use App\Enums\AttendanceRequestStatus;
use App\Enums\NotificationCategory;
use App\Enums\OvertimeOrderStatus;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Models\AccidentReport;
use App\Models\AttendanceRequest;
use App\Models\K3KondisiK3;
use App\Models\KondisiAbnormal;
use App\Models\OperatorMutasi;
use App\Models\OvertimeOrder;
use App\Models\OvertimeOrderEmployee;
use App\Models\OvertimeOrderStep;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ReminderNotification;
use App\Services\Operator\AttendanceRequestService;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * Notifications for things that just happened, sent after the response so a
 * save is never slowed down:
 * - kejadian: kondisi abnormal / gangguan, unsafe action & condition, kecelakaan;
 * - pekerjaan: Work Order & Service Request baru or with a new status;
 * - laporan: each step of the Laporan Pembangkit workflow;
 * - absensi: each step of a Pengajuan Absensi (izin / sakit / cuti / tukar shift)
 *   and of a form lembur (SPKL).
 *
 * Recipients are resolved from permissions and unit scope (never role names),
 * the person who did it is never notified, and each link is only given to a
 * recipient who may open that page.
 */
class EventNotifier
{
    public function __construct(
        private ReminderSender $sender,
        private AttendanceRequestService $attendanceRequests,
        private ScheduleCatalog $catalog,
        private ScheduleTaskTracker $tracker,
    ) {}

    /**
     * Kondisi abnormal / gangguan rows that just became abnormal or gangguan.
     *
     * @param  iterable<KondisiAbnormal>  $rows
     */
    public function kondisiAbnormal(Unit $unit, iterable $rows, User $actor): void
    {
        $url = route('operasi.input.kondisi-abnormal.index', ['unit_id' => $unit->id], false);
        $canOpen = [PermissionName::OperasiInputView, PermissionName::OperasiLapanganKondisiAbnormal, PermissionName::OperasiLaporanView];

        foreach ($rows as $row) {
            foreach (['abnormal' => $row->is_abnormal, 'gangguan' => $row->is_gangguan] as $kind => $flag) {
                if (! $flag) {
                    continue;
                }

                $audience = [PermissionName::OperasiInputView, PermissionName::OperasiPengusahaanView, PermissionName::OperasiLaporanView];
                if ($kind === 'gangguan') {
                    // A gangguan mesin concerns Pemeliharaan too.
                    $audience = [...$audience, PermissionName::HarInputView, PermissionName::HarPengusahaanView];
                }

                $durasi = (float) ($kind === 'abnormal' ? $row->durasi_abnormal : $row->durasi_gangguan);
                $this->toAudience($unit->id, $audience, $actor, NotificationCategory::Kejadian, 'operasi',
                    ($kind === 'gangguan' ? 'Gangguan mesin' : 'Kondisi abnormal').' · '.$unit->name,
                    Str::limit(trim(($row->uraian_kondisi ?: 'Tanpa uraian').($row->tanggal ? ' — '.$row->tanggal->locale('id')->isoFormat('D MMM YYYY') : '').($durasi > 0 ? " ({$durasi} jam)" : '')), 220),
                    $url, $canOpen, "kejadian:{$kind}:{$row->id}");
            }
        }
    }

    /**
     * Identity of a Kondisi K3 (Unsafe Action / Condition) row; rows are
     * re-created on each sheet save.
     */
    public static function kondisiKey(K3KondisiK3 $row): string
    {
        return md5(strtolower(implode('|', [
            trim((string) $row->kategori),
            trim((string) $row->temuan),
            trim((string) $row->lokasi),
        ])));
    }

    /**
     * Announce new or newly closed Unsafe Action / Unsafe Condition findings
     * saved on the K3 Kondisi K3 sheet.
     *
     * @param  iterable<K3KondisiK3>  $rows
     * @param  array<string, array{keterangan: string, input_by: int|null}>  $previousStates
     */
    public function k3KondisiChanges(Unit $unit, int $month, int $year, iterable $rows, array $previousStates, User $actor): void
    {
        $url = route('k3.input.kondisi-k3.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year], false);
        $isClosed = fn (?string $status): bool => in_array(strtolower(trim((string) $status)), ['close', 'closed', 'selesai'], true);

        foreach ($rows as $row) {
            if (trim((string) $row->temuan) === '') {
                continue;
            }

            $key = self::kondisiKey($row);

            if (! array_key_exists($key, $previousStates)) {
                $this->toAudience(
                    $unit->id,
                    [PermissionName::K3InputView, PermissionName::K3LaporanView, PermissionName::K3PengusahaanView],
                    $actor,
                    NotificationCategory::Kejadian,
                    'k3',
                    "{$row->kategori} baru · {$unit->name}",
                    Str::limit($row->temuan.($row->lokasi ? " — {$row->lokasi}" : ''), 220),
                    $url,
                    [PermissionName::K3InputView, PermissionName::K3LaporanView],
                    "kejadian:unsafe:{$row->id}",
                );

                continue;
            }

            $prev = $previousStates[$key];
            if (! $isClosed($prev['keterangan']) && $isClosed($row->keterangan)) {
                $reporterId = $prev['input_by'];
                $reporter = $reporterId === null ? null : User::query()->find($reporterId);

                if ($reporter !== null && ! $reporter->is($actor)) {
                    $canOpen = $reporter->hasPermissionTo(PermissionName::K3InputView) || $reporter->hasPermissionTo(PermissionName::K3LaporanView);
                    $this->later([$reporter], fn (User $user): ReminderNotification => new ReminderNotification(
                        NotificationCategory::Kejadian,
                        'k3',
                        'Temuan Anda sudah ditutup',
                        Str::limit($row->temuan, 200)." — ditutup oleh {$actor->name}.",
                        $canOpen ? $url : null,
                        "kejadian:unsafe-close:{$row->id}",
                    ));
                }
            }
        }
    }

    /**
     * A new Pengajuan Absensi: a tukar shift goes to the pengganti first; any
     * other request (or a tukar shift whose pengganti has no account) to the
     * matching approvers of the unit (TL Operasi for operators; TL Pemeliharaan
     * for HAR field staff).
     */
    public function attendanceRequestSubmitted(AttendanceRequest $request, User $actor): void
    {
        $request->loadMissing(['employee', 'substitute.user', 'unit']);

        if ($request->status === AttendanceRequestStatus::MenungguPengganti && $request->substitute?->user !== null) {
            $this->later([$request->substitute->user], fn (User $user): ReminderNotification => new ReminderNotification(
                NotificationCategory::Absensi, 'operator',
                'Permintaan tukar shift dari '.$request->employee->name,
                Str::limit($this->attendanceSummary($request).' — mohon konfirmasi bersedia menggantikan.', 220),
                route('operator.pengajuan.index', [], false),
                "absensi:pengajuan:{$request->id}:pengganti",
            ));

            return;
        }

        $this->toApprovers($request, $actor, 'Pengajuan '.strtolower($request->type->label()).' · '.$request->employee->name, "absensi:pengajuan:{$request->id}:persetujuan");
    }

    /**
     * The pengganti answered a tukar shift: when accepted the approvers decide
     * next; either way the employee who asked is told.
     */
    public function attendanceSubstituteResponded(AttendanceRequest $request, bool $accepted, User $actor): void
    {
        $request->loadMissing(['employee.user', 'substitute', 'unit']);

        if ($accepted) {
            $this->toApprovers($request, $actor, 'Tukar shift disetujui pengganti · '.$request->employee->name, "absensi:pengajuan:{$request->id}:persetujuan");
        }

        $this->toRequester($request, $actor,
            $accepted ? "{$request->substitute?->name} bersedia menggantikan shift Anda" : "{$request->substitute?->name} tidak bersedia menggantikan shift Anda",
            $accepted ? 'Menunggu persetujuan atasan. '.$this->attendanceSummary($request) : $this->attendanceSummary($request).($request->substitute_note ? " — {$request->substitute_note}" : ''),
            "absensi:pengajuan:{$request->id}:jawaban-pengganti");
    }

    /**
     * The approver decided (or cancelled an approval): tell the employee and
     * the pengganti.
     */
    public function attendanceRequestDecided(AttendanceRequest $request, User $actor): void
    {
        $request->loadMissing(['employee.user', 'substitute.user', 'unit']);
        $title = "Pengajuan {$request->type->label()} {$request->status->label()}";
        $body = Str::limit($this->attendanceSummary($request).($request->decision_note ? " — {$request->decision_note}" : ''), 220);
        $key = "absensi:pengajuan:{$request->id}:{$request->status->value}";

        $this->toRequester($request, $actor, $title, $body, $key);

        $substitute = $request->substitute?->user;
        if ($substitute !== null && ! $substitute->is($actor)) {
            $this->later([$substitute], fn (User $user): ReminderNotification => new ReminderNotification(
                NotificationCategory::Absensi, 'operator', "Tukar shift {$request->employee->name} {$request->status->label()}", $body,
                route('operator.pengajuan.index', [], false), $key.':pengganti',
            ));
        }
    }

    private function toApprovers(AttendanceRequest $request, User $actor, string $title, string $key): void
    {
        $request->loadMissing(['employee.user', 'requester', 'unit']);

        // Never the employee who asked: nobody approves their own request.
        $recipients = User::query()
            ->where('is_active', true)
            ->whereKeyNot($actor->id)
            ->when($request->employee?->user_id !== null, fn ($q) => $q->whereKeyNot($request->employee->user_id))
            ->with('employee')
            ->get()
            ->filter(fn (User $user): bool => ! $user->isSuperAdmin() && $this->attendanceRequests->canApprove($user, $request))
            ->values();

        $this->later($recipients, fn (User $user): ReminderNotification => new ReminderNotification(
            NotificationCategory::Absensi, 'operator', $title,
            Str::limit($this->attendanceSummary($request), 220),
            route('operator.pengajuan.index', ['unit_id' => $request->unit_id], false),
            $key,
        ));
    }

    private function toRequester(AttendanceRequest $request, User $actor, string $title, string $body, string $key): void
    {
        $requester = $request->employee?->user;
        if ($requester === null || $requester->is($actor)) {
            return;
        }

        $this->later([$requester], fn (User $user): ReminderNotification => new ReminderNotification(
            NotificationCategory::Absensi, 'operator', $title, Str::limit($body, 220),
            route('operator.pengajuan.index', [], false), $key,
        ));
    }

    /**
     * A form lembur (SPKL) moved on: tells whoever has to act now. That is the
     * next signer, or the maker and the assigned employees when the hasil
     * pekerjaan is due, the form is finished or it was rejected.
     */
    public function overtimeOrder(OvertimeOrder $order, User $actor): void
    {
        $order->loadMissing(['steps.employee.user', 'employees.employee.user', 'employee.user', 'unit']);
        $names = $order->employees->pluck('name')->implode(', ');
        $summary = "SPKL {$order->number} · {$names} · ".$order->starts_at->locale('id')->isoFormat('D MMM YYYY HH.mm').'–'.$order->ends_at->format('H.i');
        $page = route('operator.pengajuan.index', ['unit_id' => $order->unit_id], false);

        if ($order->status->awaitsSigner()) {
            $step = $order->currentStep();
            $signer = $step?->employee?->user;
            if ($signer === null || $signer->is($actor)) {
                return;
            }
            $title = match ($step->stage) {
                OvertimeOrderStep::MENUGASKAN => 'Form lembur menunggu persetujuan Anda',
                OvertimeOrderStep::MEMERIKSA => 'Hasil lembur menunggu pemeriksaan Anda',
                default => 'Form lembur menunggu Anda ketahui',
            };
            $this->later([$signer], fn (User $user): ReminderNotification => new ReminderNotification(
                NotificationCategory::Absensi, 'operator', $title, Str::limit($summary, 220),
                route('approvals.index', [], false), "absensi:lembur:{$order->id}:{$step->stage}",
            ));

            return;
        }

        $title = match ($order->status) {
            OvertimeOrderStatus::MenungguHasil => 'Isi hasil pekerjaan lembur',
            OvertimeOrderStatus::Selesai => 'Form lembur selesai ditandatangani',
            OvertimeOrderStatus::Ditolak => 'Form lembur ditolak',
            default => null,
        };
        if ($title === null) {
            return;
        }

        $people = collect([$order->employee?->user])
            ->concat($order->employees->map(fn (OvertimeOrderEmployee $e): ?User => $e->employee?->user))
            ->filter(fn (?User $user): bool => $user !== null && ! $user->is($actor))
            ->unique('id')
            ->values();
        $body = Str::limit($summary.($order->status === OvertimeOrderStatus::Ditolak ? " — {$order->rejection_reason}" : ''), 220);

        $this->later($people, fn (User $user): ReminderNotification => new ReminderNotification(
            NotificationCategory::Absensi, 'operator', $title, $body, $page, "absensi:lembur:{$order->id}:{$order->status->value}",
        ));
    }

    /**
     * A Lembar Mutasi Operator was handed over: notify the operators of the
     * unit in another regu (every operator, not only the Leader Shift — user,
     * 2026-12-21) and the Project Leaders so they can accept with one click.
     */
    public function mutasiHandedOver(OperatorMutasi $mutasi, User $actor): void
    {
        $mutasi->loadMissing('unit:id,name');
        $unitName = $mutasi->unit?->name ?? 'Unit';
        $tanggal = $mutasi->tanggal->locale('id')->isoFormat('D MMM YYYY');
        $shift = ucfirst($mutasi->shift);
        $from = 'Regu '.($mutasi->regu_penyerah ?: '-').($mutasi->penyerah_nama ? " ({$mutasi->penyerah_nama})" : '')
            .(($note = $mutasi->mewakiliNote('penyerah')) ? ", {$note}" : '');
        $url = route('operator.mutasi.index', [
            'unit_id' => $mutasi->unit_id,
            'tanggal' => $mutasi->tanggal->toDateString(),
            'shift' => $mutasi->shift,
            'form' => 1,
        ], false);
        $stamp = Carbon::now()->format('YmdHisv');

        $recipients = User::query()
            ->where('is_active', true)
            ->whereKeyNot($actor->id)
            ->with('employee')
            ->get()
            ->filter(function (User $user) use ($mutasi): bool {
                if ($user->isSuperAdmin() || $user->isReadOnly() || ! $user->canAccessUnit($mutasi->unit_id)) {
                    return false;
                }
                if (! $user->hasPermissionTo(PermissionName::OperatorMutasiWrite)) {
                    return false;
                }
                if ($user->hasPermissionTo(PermissionName::OperatorAbsensiWrite)) {
                    return true;
                }

                $employee = $user->employee;

                return $employee !== null
                    && $employee->unit_id === $mutasi->unit_id
                    && ($mutasi->regu_penyerah === null || $employee->regu !== $mutasi->regu_penyerah);
            })
            ->values();

        $this->later($recipients, fn (User $user): ReminderNotification => new ReminderNotification(
            NotificationCategory::Absensi,
            'operator',
            "Serah terima mutasi menunggu penerimaan · {$unitName}",
            Str::limit("Lembar Mutasi {$tanggal} Shift {$shift} diserahkan oleh {$from} — klik untuk menerima tugas.", 220),
            $url,
            "absensi:mutasi:{$mutasi->id}:diserahkan:{$stamp}",
        ));
    }

    /**
     * A Lembar Mutasi Operator was accepted by the receiving regu: notify the
     * handing-over operator / shift leader.
     */
    public function mutasiAccepted(OperatorMutasi $mutasi, User $actor): void
    {
        $mutasi->loadMissing('unit:id,name');
        $unitName = $mutasi->unit?->name ?? 'Unit';
        $tanggal = $mutasi->tanggal->locale('id')->isoFormat('D MMM YYYY');
        $shift = ucfirst($mutasi->shift);
        $by = 'Regu '.($mutasi->regu_penerima ?: '-').($mutasi->penerima_nama ? " ({$mutasi->penerima_nama})" : '')
            .(($note = $mutasi->mewakiliNote('penerima')) ? ", {$note}" : '');
        $url = route('operator.mutasi.index', [
            'unit_id' => $mutasi->unit_id,
            'tanggal' => $mutasi->tanggal->toDateString(),
            'shift' => $mutasi->shift,
            'form' => 1,
        ], false);
        $stamp = Carbon::now()->format('YmdHisv');

        $recipients = User::query()
            ->where('is_active', true)
            ->whereKeyNot($actor->id)
            ->where(function ($q) use ($mutasi): void {
                if ($mutasi->input_by !== null) {
                    $q->whereKey($mutasi->input_by);
                }
                if ($mutasi->regu_penyerah !== null) {
                    $q->orWhereHas('employee', fn ($e) => $e
                        ->where('unit_id', $mutasi->unit_id)
                        ->where('regu', $mutasi->regu_penyerah)
                        ->where('is_shift_leader', true)
                        ->where('is_active', true));
                }
            })
            ->get()
            ->filter(fn (User $user): bool => ! $user->isSuperAdmin() && $user->canAccessUnit($mutasi->unit_id))
            ->values();

        $this->later($recipients, fn (User $user): ReminderNotification => new ReminderNotification(
            NotificationCategory::Absensi,
            'operator',
            "Lembar mutasi telah diterima · {$unitName}",
            Str::limit("Lembar Mutasi {$tanggal} Shift {$shift} telah diterima oleh {$by}.", 220),
            $url,
            "absensi:mutasi:{$mutasi->id}:diterima:{$stamp}",
        ));
    }

    /** "Sakit 12–14 Agu 2026: demam" / "Tukar shift 12 Agu 2026 (P) dengan Budi". */
    private function attendanceSummary(AttendanceRequest $request): string
    {
        $date = fn (CarbonInterface $d): string => $d->locale('id')->isoFormat('D MMM YYYY');
        $range = $request->start_date->isSameDay($request->end_date)
            ? $date($request->start_date)
            : $request->start_date->locale('id')->isoFormat('D MMM').' – '.$date($request->end_date);

        if ($request->type->needsSubstitute()) {
            return "Tukar shift {$range} dengan {$request->substitute?->name}"
                .($request->swap_date !== null ? ', dibalas '.$date($request->swap_date) : '')
                .": {$request->reason}";
        }

        return "{$request->type->label()} {$range}: {$request->reason}";
    }

    /**
     * Identity of a kecelakaan row; the rows are re-created on every save, so
     * this tells a newly reported accident from one saved before.
     */
    public static function accidentKey(AccidentReport $row): string
    {
        return md5(implode('|', [$row->unit_id, $row->category->value, $row->incident_date?->toDateString(), $row->lokasi, $row->fungsi]));
    }

    /**
     * Newly reported kecelakaan kerja rows (not "nihil") with victims or
     * material loss.
     *
     * @param  iterable<AccidentReport>  $rows
     * @param  list<string>  $previousKeys  {@see accidentKey} of the rows before this save
     */
    public function accidents(Unit $unit, iterable $rows, array $previousKeys, User $actor): void
    {
        foreach ($rows as $row) {
            $victims = $row->luka_ringan + $row->luka_berat + $row->meninggal;

            if (in_array(self::accidentKey($row), $previousKeys, true) || $row->is_nihil || ($victims === 0 && (float) $row->kerugian_material <= 0)) {
                continue;
            }

            $detail = collect([
                $row->meninggal > 0 ? "{$row->meninggal} meninggal" : null,
                $row->luka_berat > 0 ? "{$row->luka_berat} luka berat" : null,
                $row->luka_ringan > 0 ? "{$row->luka_ringan} luka ringan" : null,
            ])->filter()->implode(', ');

            $this->toAudience($unit->id, [PermissionName::K3InputView, PermissionName::K3PengusahaanView, PermissionName::K3LaporanView], $actor,
                NotificationCategory::Kejadian, 'k3',
                'Kecelakaan '.$row->category->label().' · '.$unit->name,
                Str::limit(trim(($row->incident_date?->locale('id')->isoFormat('D MMM YYYY') ?? '').' '.($row->lokasi ? "di {$row->lokasi}" : '').($detail ? " — {$detail}" : '')), 220),
                route('k3.input.accident.index', ['unit_id' => $unit->id, 'month' => $row->month, 'year' => $row->year], false),
                [PermissionName::K3InputView],
                'kejadian:kecelakaan:'.self::accidentKey($row));
        }
    }

    /**
     * Work orders / service requests saved in one go: one summary per save.
     *
     * @param  list<string>  $created  numbers of new WO / SR
     * @param  list<string>  $changed  "number → status" of WO / SR whose status changed
     */
    public function workItems(string $kind, Unit $unit, int $month, int $year, array $created, array $changed, User $actor): void
    {
        if ($created === [] && $changed === []) {
            return;
        }

        $label = $kind === 'wo' ? 'Work Order' : 'Service Request';
        $parts = array_filter([
            $created === [] ? null : count($created)." {$label} baru: ".Str::limit(implode(', ', $created), 90),
            $changed === [] ? null : count($changed).' berubah status: '.Str::limit(implode(', ', $changed), 90),
        ]);

        $this->toAudience($unit->id, [PermissionName::HarInputView, PermissionName::HarPengusahaanView], $actor,
            NotificationCategory::Pekerjaan, 'har',
            "{$label} diperbarui · {$unit->name}",
            implode(' · ', $parts).". Oleh {$actor->name}.",
            route($kind === 'wo' ? 'har.input.work-order.index' : 'har.input.service-request.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year], false),
            [PermissionName::HarInputView, PermissionName::HarPengusahaanView, $kind === 'wo' ? PermissionName::HarLapanganWorkOrder : PermissionName::HarLapanganServiceRequest],
            "pekerjaan:{$kind}:{$unit->id}:".Str::uuid());
    }

    /**
     * A step of the Laporan Pembangkit workflow was taken: the signer whose
     * turn it is now, and the submitter, hear about it.
     */
    public function reportWorkflow(ReportWorkflow $workflow, string $action, User $actor, ?string $reason = null): void
    {
        $workflow->loadMissing(['steps.employee.user', 'submitter', 'unit']);
        $module = $workflow->module;
        $what = $module->label().' '.($workflow->unit?->name ?? '').' · '.Indonesian::monthName($workflow->month).' '.$workflow->year;
        $url = $module === ReportModule::Operasi
            ? route('operasi.laporan.index', ['unit_id' => $workflow->unit_id, 'month' => $workflow->month, 'year' => $workflow->year], false)
            : $module->documentUrl($workflow->unit_id, $workflow->month, $workflow->year);
        $stamp = Carbon::now()->format('YmdHisv');
        $signer = fn (int $sequence): ?User => $workflow->steps->first(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence === $sequence)?->employee?->user;

        // Laporan Project (user, 2026-12-16): Project Leader menyetujui, then TL and Manager UL mengetahui.
        $project = ! $module->isPengusahaan()
            && $workflow->steps->contains(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence === 0);
        [$next, $nextTitle] = match ($action) {
            // The first acting signer: the Project Leader (earlier chain: Koordinator), or the Team Leader of a Laporan Pengusahaan.
            'ajukan', 'ajukan_kembali' => match (true) {
                $module->isPengusahaan() => [$signer(2), 'Laporan menunggu persetujuan Anda'],
                $module->isProjectLeader() => [$signer(3), 'Laporan menunggu Anda ketahui'],
                $project => [$signer(1), 'Laporan menunggu persetujuan Anda'],
                default => [$signer(1), 'Laporan menunggu verifikasi Anda'],
            },
            'verifikasi' => [$signer(2), $project ? 'Laporan menunggu Anda ketahui' : 'Laporan menunggu persetujuan Anda'],
            'setujui' => [$signer(3), $project ? 'Laporan menunggu Anda ketahui' : 'Laporan menunggu pengesahan Anda'],
            default => [null, null],
        };

        if ($next !== null && ! $next->is($actor)) {
            $this->later([$next], fn (User $user): ReminderNotification => new ReminderNotification(
                NotificationCategory::Laporan, $module->base()->value, $nextTitle, "{$what} — dari {$actor->name}.", $url, "laporan:{$workflow->id}:{$action}:next:{$stamp}",
            ));
        }

        $submitterTitle = match ($action) {
            'verifikasi' => $project ? 'Laporan Anda sudah disetujui Project Leader' : 'Laporan Anda sudah diverifikasi',
            'setujui' => $project ? 'Laporan Anda sudah diketahui Team Leader' : 'Laporan Anda sudah disetujui',
            'sahkan' => $project ? 'Laporan Anda sudah diketahui Manager UL (FINAL)' : 'Laporan Anda sudah disahkan (FINAL)',
            'tolak' => 'Laporan Anda ditolak',
            default => null,
        };

        $submitter = $workflow->submitter;
        if ($submitterTitle !== null && $submitter !== null && ! $submitter->is($actor)) {
            $body = "{$what} — oleh {$actor->name}".($reason ? ": {$reason}" : '.');
            $this->later([$submitter], fn (User $user): ReminderNotification => new ReminderNotification(
                NotificationCategory::Laporan, $module->base()->value, $submitterTitle, Str::limit($body, 240), $url, "laporan:{$workflow->id}:{$action}:submitter:{$stamp}",
            ));
        }
    }

    /**
     * Snapshot today's assigned "{user_id}:{title}" keys for a jadwal table before saving,
     * so re-saving without changing today's duty will not send duplicate notifications.
     *
     * @return list<string>
     */
    public function todayScheduleRecipientKeys(string $tableKey, int $unitId, ?int $month = null, ?int $year = null): array
    {
        $table = $this->catalog->findByKey($tableKey);
        if ($table === null) {
            return [];
        }

        $today = Carbon::now(PresenceRecorder::TIMEZONE)->startOfDay();
        if ($month !== null && $year !== null) {
            ['year' => $expectedYear, 'month' => $expectedMonth] = ScheduleTaskTracker::periodFor($table, $today);
            if ($expectedYear !== $year || $expectedMonth !== $month) {
                return [];
            }
        }

        return collect($this->tracker->dutiesForTableOnDate($table, $today, $unitId))
            ->map(fn (array $pair): string => $pair[0]->id.':'.$pair[1]['title'])
            ->values()
            ->all();
    }

    /**
     * Notify newly assigned (or newly changed) users immediately when a jadwal
     * covering today is saved.
     *
     * @param  list<string>  $previousKeys  from {@see todayScheduleRecipientKeys()}
     */
    public function scheduleUpdated(Unit $unit, string $tableKey, int $month, int $year, User $actor, array $previousKeys = []): void
    {
        $table = $this->catalog->findByKey($tableKey);
        if ($table === null) {
            return;
        }

        $today = Carbon::now(PresenceRecorder::TIMEZONE)->startOfDay();
        ['year' => $expectedYear, 'month' => $expectedMonth] = ScheduleTaskTracker::periodFor($table, $today);
        if ($expectedYear !== $year || $expectedMonth !== $month) {
            return;
        }

        $stamp = Carbon::now()->format('YmdHisv');
        $dateString = $today->toDateString();

        foreach ($this->tracker->dutiesForTableOnDate($table, $today, $unit->id) as [$recipient, $task]) {
            if ($recipient->is($actor) || $task['completed']) {
                continue;
            }

            if (in_array($recipient->id.':'.$task['title'], $previousKeys, true)) {
                continue;
            }

            $title = $task['assignment_type'] === 'regu'
                ? "Jadwal baru Regu {$task['regu']} hari ini: {$task['label']}"
                : "Jadwal baru hari ini: {$task['label']}";
            $leaderInfo = $task['leader_name'] ? " Leader Shift: {$task['leader_name']}." : '';
            $body = Str::limit("{$task['module_label']} · {$unit->name} — {$task['title']}.{$leaderInfo} Diatur oleh {$actor->name}.", 220);
            $key = "jadwal-baru:{$tableKey}:{$unit->id}:{$dateString}:".substr(md5($task['title']), 0, 8).":{$stamp}";

            $this->later([$recipient], fn (User $user): ReminderNotification => new ReminderNotification(
                NotificationCategory::Jadwal,
                $task['module'],
                $title,
                $body,
                $task['url'],
                $key,
            ));
        }
    }

    /**
     * Users at the unit holding any of the permissions (except the actor and
     * the Super Admin), each with the link only when they may open it.
     *
     * @param  list<PermissionName>  $audience
     * @param  list<PermissionName>  $canOpen
     * @param  array{0: string, 1: list<PermissionName>}|null  $fallback  another page (url, may-open permissions) for recipients who cannot open $url
     */
    private function toAudience(int $unitId, array $audience, User $actor, NotificationCategory $category, string $module, string $title, string $body, string $url, array $canOpen, string $key, ?array $fallback = null): void
    {
        $recipients = $this->audience($unitId, $audience, $actor);
        $may = fn (User $user, array $permissions): bool => collect($permissions)->contains(fn (PermissionName $p): bool => $user->hasPermissionTo($p));

        $this->later($recipients, fn (User $user): ReminderNotification => new ReminderNotification(
            $category, $module, $title, $body,
            $may($user, $canOpen) ? $url : ($fallback !== null && $may($user, $fallback[1]) ? $fallback[0] : null),
            $key,
        ));
    }

    /**
     * @param  list<PermissionName>  $permissions
     * @return Collection<int, User>
     */
    public function audience(int $unitId, array $permissions, ?User $except = null): Collection
    {
        return User::query()->where('is_active', true)->whereKeyNot($except?->id ?? 0)->get()
            ->filter(fn (User $user): bool => ! $user->isSuperAdmin()
                && $user->canAccessUnit($unitId)
                && collect($permissions)->contains(fn (PermissionName $p): bool => $user->hasPermissionTo($p)))
            ->values();
    }

    /**
     * Send after the response (or at the end of the command / job).
     *
     * @param  iterable<User>  $users
     * @param  callable(User): ReminderNotification  $make
     */
    private function later(iterable $users, callable $make): void
    {
        $users = collect($users);

        if ($users->isEmpty()) {
            return;
        }

        defer(function () use ($users, $make): void {
            foreach ($users as $user) {
                $this->sender->send($user, $make($user));
            }
        });
    }
}
