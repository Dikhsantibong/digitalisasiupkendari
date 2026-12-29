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
use App\Services\Reports\ReportSignatories;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Closure;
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
 * recipient who may open that page. The words, the channels, a filter on the
 * recipients and the tembusan come from {@see ReminderSettings}.
 */
class EventNotifier
{
    public function __construct(
        private ReminderSender $sender,
        private ReminderSettings $settings,
        private AttendanceRequestService $attendanceRequests,
        private ScheduleCatalog $catalog,
        private ScheduleTaskTracker $tracker,
        private ReportSignatories $signatories,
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
                $this->toAudience($audience, $actor, $canOpen, $this->settings->compose(
                    $kind === 'gangguan' ? NotificationCatalog::DISTURBANCE : NotificationCatalog::ABNORMAL, 'baru',
                    [
                        'unit' => $unit->name,
                        'uraian' => $row->uraian_kondisi ?: 'Tanpa uraian',
                        'tanggal' => $row->tanggal?->locale('id')->isoFormat('D MMM YYYY'),
                        'durasi' => $durasi > 0 ? $durasi : null,
                        'oleh' => $actor->name,
                    ],
                    NotificationCategory::Kejadian, 'operasi', $url, "kejadian:{$kind}:{$row->id}", $unit->id,
                ));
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
                    [PermissionName::K3InputView, PermissionName::K3LaporanView, PermissionName::K3PengusahaanView],
                    $actor,
                    [PermissionName::K3InputView, PermissionName::K3LaporanView],
                    $this->settings->compose(
                        NotificationCatalog::UNSAFE, 'baru',
                        ['jenis' => $row->kategori, 'unit' => $unit->name, 'temuan' => $row->temuan, 'lokasi' => $row->lokasi, 'oleh' => $actor->name],
                        NotificationCategory::Kejadian, 'k3', $url, "kejadian:unsafe:{$row->id}", $unit->id,
                    ),
                );

                continue;
            }

            $prev = $previousStates[$key];
            if (! $isClosed($prev['keterangan']) && $isClosed($row->keterangan)) {
                $reporterId = $prev['input_by'];
                $reporter = $reporterId === null ? null : User::query()->find($reporterId);

                if ($reporter !== null && ! $reporter->is($actor)) {
                    $canOpen = $reporter->hasPermissionTo(PermissionName::K3InputView) || $reporter->hasPermissionTo(PermissionName::K3LaporanView);
                    $this->later([$reporter], $this->settings->compose(
                        NotificationCatalog::UNSAFE, 'ditutup',
                        ['jenis' => $row->kategori, 'unit' => $unit->name, 'temuan' => Str::limit($row->temuan, 200), 'lokasi' => $row->lokasi, 'oleh' => $actor->name],
                        NotificationCategory::Kejadian, 'k3', $canOpen ? $url : null, "kejadian:unsafe-close:{$row->id}", $unit->id,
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
            $this->later([$request->substitute->user], $this->attendanceNotice($request, 'pengganti', [], "absensi:pengajuan:{$request->id}:pengganti"));

            return;
        }

        $this->toApprovers($request, $actor, 'Pengajuan '.strtolower($request->type->label()), "absensi:pengajuan:{$request->id}:persetujuan");
    }

    /**
     * The pengganti answered a tukar shift: when accepted the approvers decide
     * next; either way the employee who asked is told.
     */
    public function attendanceSubstituteResponded(AttendanceRequest $request, bool $accepted, User $actor): void
    {
        $request->loadMissing(['employee.user', 'substitute', 'unit']);

        if ($accepted) {
            $this->toApprovers($request, $actor, 'Tukar shift disetujui pengganti', "absensi:pengajuan:{$request->id}:persetujuan");
        }

        $this->toRequester($request, $actor, $this->attendanceNotice($request, 'jawaban', [
            'jawaban' => $accepted ? 'bersedia' : 'tidak bersedia',
            'lanjutan' => $accepted ? 'Menunggu persetujuan atasan.' : null,
            'catatan' => $accepted ? null : $request->substitute_note,
        ], "absensi:pengajuan:{$request->id}:jawaban-pengganti"));
    }

    /**
     * The approver decided (or cancelled an approval): tell the employee and
     * the pengganti.
     */
    public function attendanceRequestDecided(AttendanceRequest $request, User $actor): void
    {
        $request->loadMissing(['employee.user', 'substitute.user', 'unit']);
        $decision = ['status' => $request->status->label(), 'catatan' => $request->decision_note];
        $key = "absensi:pengajuan:{$request->id}:{$request->status->value}";

        $this->toRequester($request, $actor, $this->attendanceNotice($request, 'keputusan', $decision, $key));

        $substitute = $request->substitute?->user;
        if ($substitute !== null && ! $substitute->is($actor)) {
            $this->later([$substitute], $this->attendanceNotice($request, 'keputusan_pengganti', $decision, $key.':pengganti'));
        }
    }

    /**
     * @param  array<string, string|null>  $values  what only this message says
     */
    private function attendanceNotice(AttendanceRequest $request, string $message, array $values, string $key, ?int $unitId = null): ReminderNotification
    {
        return $this->settings->compose(
            NotificationCatalog::ATTENDANCE_REQUEST, $message,
            [
                'pegawai' => $request->employee?->name,
                'ringkasan' => $this->attendanceSummary($request),
                'unit' => $request->unit?->name,
                'perihal' => 'Pengajuan '.strtolower($request->type->label()),
                'jenis' => $request->type->label(),
                'status' => $request->status->label(),
                'catatan' => null,
                'pengganti' => $request->substitute?->name,
                'jawaban' => null,
                'lanjutan' => null,
                ...$values,
            ],
            NotificationCategory::Absensi, 'operator',
            route('operator.pengajuan.index', $unitId === null ? [] : ['unit_id' => $unitId], false),
            $key, $request->unit_id,
        );
    }

    private function toApprovers(AttendanceRequest $request, User $actor, string $subject, string $key): void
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

        $this->later($recipients, $this->attendanceNotice($request, 'persetujuan', ['perihal' => $subject], $key, $request->unit_id));
    }

    private function toRequester(AttendanceRequest $request, User $actor, ReminderNotification $notice): void
    {
        $requester = $request->employee?->user;
        if ($requester === null || $requester->is($actor)) {
            return;
        }

        $this->later([$requester], $notice);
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
        $notice = fn (string $message, array $values, string $url, string $state): ReminderNotification => $this->settings->compose(
            NotificationCatalog::OVERTIME, $message,
            ['unit' => $order->unit?->name, 'dokumen' => 'Form lembur', 'tindakan' => null, 'ringkasan' => $summary, 'alasan' => $order->rejection_reason, ...$values],
            NotificationCategory::Absensi, 'operator', $url, "absensi:lembur:{$order->id}:{$state}", $order->unit_id,
        );

        if ($order->status->awaitsSigner()) {
            $step = $order->currentStep();
            $signer = $step?->employee?->user;
            if ($signer === null || $signer->is($actor)) {
                return;
            }
            [$document, $action] = match ($step->stage) {
                OvertimeOrderStep::MENUGASKAN => ['Form lembur', 'persetujuan Anda'],
                OvertimeOrderStep::MEMERIKSA => ['Hasil lembur', 'pemeriksaan Anda'],
                default => ['Form lembur', 'Anda ketahui'],
            };
            $this->later([$signer], $notice('tanda_tangan', ['dokumen' => $document, 'tindakan' => $action], route('approvals.index', [], false), $step->stage));

            return;
        }

        $message = match ($order->status) {
            OvertimeOrderStatus::MenungguHasil => 'isi_hasil',
            OvertimeOrderStatus::Selesai => 'selesai',
            OvertimeOrderStatus::Ditolak => 'ditolak',
            default => null,
        };
        if ($message === null) {
            return;
        }

        $people = collect([$order->employee?->user])
            ->concat($order->employees->map(fn (OvertimeOrderEmployee $e): ?User => $e->employee?->user))
            ->filter(fn (?User $user): bool => $user !== null && ! $user->is($actor))
            ->unique('id')
            ->values();

        $this->later($people, $notice($message, [], route('operator.pengajuan.index', ['unit_id' => $order->unit_id], false), $order->status->value));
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

        $this->later($recipients, $this->settings->compose(
            NotificationCatalog::HANDOVER, 'diserahkan',
            ['unit' => $unitName, 'tanggal' => $tanggal, 'shift' => $shift, 'oleh' => $from],
            NotificationCategory::Absensi, 'operator', $url, "absensi:mutasi:{$mutasi->id}:diserahkan:{$stamp}", $mutasi->unit_id,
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

        $this->later($recipients, $this->settings->compose(
            NotificationCatalog::HANDOVER, 'diterima',
            ['unit' => $unitName, 'tanggal' => $tanggal, 'shift' => $shift, 'oleh' => $by],
            NotificationCategory::Absensi, 'operator', $url, "absensi:mutasi:{$mutasi->id}:diterima:{$stamp}", $mutasi->unit_id,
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

            $this->toAudience([PermissionName::K3InputView, PermissionName::K3PengusahaanView, PermissionName::K3LaporanView], $actor, [PermissionName::K3InputView],
                $this->settings->compose(
                    NotificationCatalog::ACCIDENT, 'baru',
                    [
                        'jenis' => $row->category->label(),
                        'unit' => $unit->name,
                        'tanggal' => $row->incident_date?->locale('id')->isoFormat('D MMM YYYY'),
                        'lokasi' => $row->lokasi,
                        'korban' => $detail,
                        'oleh' => $actor->name,
                    ],
                    NotificationCategory::Kejadian, 'k3',
                    route('k3.input.accident.index', ['unit_id' => $unit->id, 'month' => $row->month, 'year' => $row->year], false),
                    'kejadian:kecelakaan:'.self::accidentKey($row), $unit->id,
                ));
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

        $this->toAudience([PermissionName::HarInputView, PermissionName::HarPengusahaanView], $actor,
            [PermissionName::HarInputView, PermissionName::HarPengusahaanView, $kind === 'wo' ? PermissionName::HarLapanganWorkOrder : PermissionName::HarLapanganServiceRequest],
            $this->settings->compose(
                $kind === 'wo' ? NotificationCatalog::WORK_ORDER : NotificationCatalog::SERVICE_REQUEST, 'berubah',
                ['unit' => $unit->name, 'rincian' => implode(' · ', $parts), 'oleh' => $actor->name],
                NotificationCategory::Pekerjaan, 'har',
                route($kind === 'wo' ? 'har.input.work-order.index' : 'har.input.service-request.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year], false),
                "pekerjaan:{$kind}:{$unit->id}:".Str::uuid(), $unit->id,
            ));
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
        [$next, $wanted] = match ($action) {
            // The first acting signer: the Project Leader (earlier chain: Koordinator), or the Team Leader of a Laporan Pengusahaan.
            'ajukan', 'ajukan_kembali' => match (true) {
                $module->isPengusahaan() => [$signer(2), 'persetujuan Anda'],
                $module->isProjectLeader() => [$signer(3), 'Anda ketahui'],
                $project => [$signer(1), 'persetujuan Anda'],
                default => [$signer(1), 'verifikasi Anda'],
            },
            'verifikasi' => [$signer(2), $project ? 'Anda ketahui' : 'persetujuan Anda'],
            'setujui' => [$signer(3), $project ? 'Anda ketahui' : 'pengesahan Anda'],
            default => [null, null],
        };
        $result = match ($action) {
            'verifikasi' => $project ? 'sudah disetujui Project Leader' : 'sudah diverifikasi',
            'setujui' => $project ? 'sudah diketahui Team Leader' : 'sudah disetujui',
            'sahkan' => $project ? 'sudah diketahui Manager UL (FINAL)' : 'sudah disahkan (FINAL)',
            'tolak' => 'ditolak',
            default => null,
        };
        $notice = fn (string $message, string $to): ReminderNotification => $this->settings->compose(
            NotificationCatalog::REPORT_WORKFLOW, $message,
            ['laporan' => $what, 'unit' => $workflow->unit?->name, 'tindakan' => $wanted, 'hasil' => $result, 'alasan' => $reason, 'oleh' => $actor->name],
            NotificationCategory::Laporan, $module->base()->value, $url, "laporan:{$workflow->id}:{$action}:{$to}:{$stamp}", $workflow->unit_id,
        );

        if ($next !== null && ! $next->is($actor)) {
            $this->later([$next], $notice('giliran', 'next'));
        }

        $submitter = $workflow->submitter;
        if ($result !== null && $submitter !== null && ! $submitter->is($actor)) {
            $this->later([$submitter], $notice($action === 'tolak' ? 'ditolak' : 'hasil', 'submitter'));
        }

        // A report the Staf submitted before 2026-12-30 is submitted again by the Koordinator.
        if ($action === 'tolak' && $module->isPengusahaan() && $workflow->unit !== null && ! ($submitter?->hasPermissionTo($module->submitPermission()) ?? false)) {
            $koordinator = $this->signatories->holder($workflow->unit, $module->koordinatorPosition())?->user;
            if ($koordinator !== null && ! $koordinator->is($actor)) {
                $this->later([$koordinator], $notice('ditolak', 'koordinator'));
            }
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

            $key = "jadwal-baru:{$tableKey}:{$unit->id}:{$dateString}:".substr(md5($task['title']), 0, 8).":{$stamp}";

            $this->later([$recipient], $this->settings->compose(
                NotificationCatalog::NEW_SCHEDULE, 'baru',
                [
                    'regu' => $task['assignment_type'] === 'regu' ? "Regu {$task['regu']}" : null,
                    'tugas' => $task['label'],
                    'bidang' => $task['module_label'],
                    'unit' => $unit->name,
                    'rincian' => $task['title'],
                    'leader_shift' => $task['leader_name'],
                    'oleh' => $actor->name,
                ],
                NotificationCategory::Jadwal, $task['module'], $task['url'], $key, $unit->id,
            ));
        }
    }

    /**
     * Users at the unit holding any of the permissions (except the actor and
     * the Super Admin), each with the link only when they may open it.
     *
     * @param  list<PermissionName>  $audience
     * @param  list<PermissionName>  $canOpen
     */
    private function toAudience(array $audience, User $actor, array $canOpen, ReminderNotification $notice): void
    {
        $this->later(
            $this->audience((int) $notice->unitId, $audience, $actor),
            $notice,
            fn (User $user): bool => collect($canOpen)->contains(fn (PermissionName $p): bool => $user->hasPermissionTo($p)) && $user->canAccessUnit($notice->unitId),
        );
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
     * Send after the response (or at the end of the command / job). Also when
     * nobody is left to tell: somebody may get a copy.
     *
     * @param  iterable<User>  $users
     * @param  (Closure(User): bool)|null  $mayOpen
     */
    private function later(iterable $users, ReminderNotification $notice, ?Closure $mayOpen = null): void
    {
        $users = collect($users);

        defer(fn (): int => $this->sender->sendToAll($users, $notice, $mayOpen));
    }
}
