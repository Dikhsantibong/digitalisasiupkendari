<?php

namespace App\Services\Reports;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Models\Employee;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Models\Unit;
use App\Models\User;
use App\Support\SafeRegex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;

/**
 * The verification & pengesahan workflow of the Laporan Pembangkit.
 *
 * Laporan Project (user, 2026-12-16, {@see ReportModule::pengesahanSigners()}):
 *
 *   DRAFT ─ajukan (Koordinator: "Disusun Oleh", step 0 signed at once)→
 *   DIAJUKAN ─verify (Project Leader, "Disetujui Oleh")→ VERIFIKASI
 *   ─approve (Team Leader, "Mengetahui")→ DISETUJUI ─ratify (Manager UL,
 *   "Mengetahui", always last)→ DISAHKAN → FINAL
 *
 * Workflows diajukan before keep their frozen steps (1 Koordinator memeriksa,
 * 2 TL menyetujui, 3 Manager UL mengesahkan + Project Leader / Office in the
 * report) and finish that way. The flow below is the original one:
 *
 *   DRAFT ─ajukan→ DIAJUKAN ─verifikasi (Koordinator divisi, memeriksa)→
 *   VERIFIKASI ─setujui (Team Leader sesuai modul, menyetujui)→ DISETUJUI
 *   ─sahkan (Manager UL, mengesahkan — always last)→ DISAHKAN → FINAL
 *
 * Each step is open only in its own status and only to the account linked to
 * the employee frozen for that step when the report was diajukan (Koordinator
 * of the report's divisi, Team Leader sesuai modul and Manager UL of its
 * unit), so no step can be skipped. The signer whose turn it is may instead
 * reject (DITOLAK): the report is editable again and must be diajukan kembali,
 * which re-freezes the signers. A Laporan Pengusahaan has no step for the
 * Koordinator who submits it (user, 2026-12-30): it goes straight to the Team Leader
 * (VERIFIKASI = waiting for the Team Leader), then the Manager UL. The in-report signers (Project Leader + Office;
 * PdM: Koordinator Pemeliharaan + PIC PDM) are frozen too but do not act —
 * their signatures print once the report is FINAL. Every transition is
 * authorised here, never by role name, and written to the audit trail.
 */
class ReportWorkflowService
{
    /** The mark of a signer who has not signed (yet). */
    private const UNSIGNED = ['mode' => null, 'qr' => null, 'image' => null, 'verify_url' => null, 'signed_at' => null];

    public function __construct(
        private readonly ReportSignatories $signatories,
        private readonly SignatureMarkResolver $signatureMarks,
    ) {}

    public function find(ReportModule $module, int $unitId, int $month, int $year): ?ReportWorkflow
    {
        return ReportWorkflow::query()
            ->where('module', $module)->where('unit_id', $unitId)
            ->where('month', $month)->where('year', $year)
            ->with(['steps.employee', 'steps.signer', 'logs', 'submitter', 'verifier', 'rejecter'])
            ->first();
    }

    public function status(?ReportWorkflow $workflow): ReportStatus
    {
        return $workflow?->status ?? ReportStatus::Draft;
    }

    /**
     * Ratified by the Manager UL (FINAL): until then every page of the PDF
     * carries the DRAFT watermark (user, 2026-12-11).
     */
    public function isFinal(ReportModule $module, int $unitId, int $month, int $year): bool
    {
        return ReportWorkflow::query()
            ->where('module', $module)->where('unit_id', $unitId)
            ->where('month', $month)->where('year', $year)
            ->first(['id', 'status'])?->status === ReportStatus::Final;
    }

    /**
     * Only a draft or rejected report may be edited, saved or regenerated.
     */
    public function isEditable(ReportModule $module, int $unitId, int $month, int $year): bool
    {
        return $this->status($this->find($module, $unitId, $month, $year))->isEditable();
    }

    /**
     * Whether the account may open the report document: whoever views it, or
     * submits it.
     */
    public function canOpen(User $user, ReportModule $module): bool
    {
        return $user->hasPermissionTo($module->viewPermission()) || $user->hasPermissionTo($module->submitPermission());
    }

    /**
     * Whether the account may complete and save the report document while it is
     * editable: only a saved report can be submitted, so whoever submits it may too.
     */
    public function canEdit(User $user, ReportModule $module): bool
    {
        return ! $user->isReadOnly()
            && ($user->hasPermissionTo($module->writePermission()) || $user->hasPermissionTo($module->submitPermission()));
    }

    public function canSubmit(User $user, ReportModule $module, Unit $unit, ?ReportWorkflow $workflow): bool
    {
        return $this->status($workflow)->canBeSubmitted()
            && ! $user->isReadOnly()
            && $user->hasPermissionTo($module->submitPermission())
            && $user->canAccessUnit($unit);
    }

    /**
     * The approval step the user may act on now: the next unsigned step
     * (1 Koordinator, 2 Team Leader modul, 3 Manager UL), only while the report
     * is in that step's status, and only for the account linked to the
     * employee frozen for it. A Koordinator does not verify a report they
     * submitted themselves.
     */
    public function actionableStep(User $user, ?ReportWorkflow $workflow): ?ReportWorkflowStep
    {
        $step = $workflow?->currentStep();
        if ($step === null || $step->employee_id === null || ! in_array($step->sequence, [1, 2, 3], true)) {
            return null;
        }

        if ($workflow->status !== ReportStatus::awaitingStep($step->sequence)) {
            return null;
        }

        // Nobody acts on the first acting step of a report they submitted themselves.
        if ($workflow->submitted_by === $user->id && $step->is($workflow->steps->first(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence >= 1))) {
            return null;
        }

        $employee = $this->employeeOf($user);

        return $employee !== null && $employee->is_active && $employee->id === $step->employee_id ? $step : null;
    }

    /**
     * Verifikasi (1), Setujui (2) or Sahkan (3) — whether it is the user's turn.
     */
    public function canAct(User $user, ?ReportWorkflow $workflow, int $sequence): bool
    {
        return $this->actionableStep($user, $workflow)?->sequence === $sequence;
    }

    /**
     * Only the signer whose step is open may reject, at that step.
     */
    public function canReject(User $user, ?ReportWorkflow $workflow): bool
    {
        return $this->actionableStep($user, $workflow) !== null;
    }

    /**
     * Ajukan: freeze the signers of the unit and send the saved report to
     * verification.
     */
    public function submit(User $user, ReportModule $module, Unit $unit, int $month, int $year, ?string $note = null): ReportWorkflow
    {
        $workflow = $this->find($module, $unit->id, $month, $year);
        abort_unless($this->canSubmit($user, $module, $unit, $workflow), 403);

        if (app(ReportPeriodLock::class)->locks($user, $month, $year)) {
            throw ValidationException::withMessages(['workflow' => ReportPeriodLock::message($month, $year)]);
        }

        if (! $module->hasSavedDocument($unit->id, $month, $year)) {
            throw ValidationException::withMessages(['workflow' => 'Simpan dokumen laporan terlebih dahulu sebelum diajukan.']);
        }

        $signers = $this->resolveSigners($module, $unit);
        $missing = collect($signers)->filter(fn (array $signer): bool => $signer['employee'] === null)
            ->map(fn (array $signer): string => $signer['position']->value)->unique()->values();
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'workflow' => "Pegawai aktif dengan jabatan {$missing->join(', ', ' & ')} di {$unit->name} belum terdaftar di Master Pegawai.",
            ]);
        }

        return DB::transaction(function () use ($user, $module, $unit, $month, $year, $note, $workflow, $signers): ReportWorkflow {
            $workflow ??= new ReportWorkflow(['module' => $module, 'unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'status' => ReportStatus::Draft]);
            $from = $workflow->exists ? $workflow->status : ReportStatus::Draft;
            $resubmitted = $from === ReportStatus::Ditolak;

            // The report waits for the first acting signer of its chain (Project Leader; a Laporan Pengusahaan: the Team Leader).
            $firstSequence = min(array_column(array_filter($signers, fn (array $s): bool => $s['stage'] === ReportWorkflowStep::STAGE_PENGESAHAN && $s['sequence'] >= 1), 'sequence'));

            $workflow->fill([
                'status' => ReportStatus::awaitingStep($firstSequence),
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'verified_by' => null,
                'verified_at' => null,
                'verification_note' => null,
                'finalized_at' => null,
            ])->save();

            $workflow->steps()->delete();
            foreach ($signers as $signer) {
                // Step 0 (the Koordinator, "Disusun Oleh") is signed by the submission itself.
                $composed = $signer['stage'] === ReportWorkflowStep::STAGE_PENGESAHAN && $signer['sequence'] === 0;
                $workflow->steps()->create([
                    'stage' => $signer['stage'],
                    'sequence' => $signer['sequence'],
                    'caption' => $signer['caption'],
                    'position' => $signer['position']->value,
                    'employee_id' => $signer['employee']->id,
                    'signed_by' => $composed ? $user->id : null,
                    'signed_at' => $composed ? now() : null,
                ]);
            }

            $this->log($workflow, $user, $resubmitted ? 'ajukan_kembali' : 'ajukan', $from, $note);

            return $workflow->fresh();
        });
    }

    /**
     * Koordinator divisi memeriksa: DIAJUKAN → VERIFIKASI.
     */
    public function verify(User $user, ReportWorkflow $workflow, ?string $note = null): ReportWorkflow
    {
        return $this->advance($user, $workflow, 1, $note);
    }

    /**
     * Team Leader modul menyetujui: VERIFIKASI → DISETUJUI.
     */
    public function approve(User $user, ReportWorkflow $workflow, ?string $note = null): ReportWorkflow
    {
        return $this->advance($user, $workflow, 2, $note);
    }

    /**
     * Manager UL mengesahkan (last): DISETUJUI → DISAHKAN → FINAL.
     */
    public function ratify(User $user, ReportWorkflow $workflow, ?string $note = null): ReportWorkflow
    {
        return $this->advance($user, $workflow, 3, $note);
    }

    public function reject(User $user, ReportWorkflow $workflow, string $reason): ReportWorkflow
    {
        $step = $this->actionableStep($user, $workflow);
        abort_if($step === null, 403);

        return DB::transaction(function () use ($user, $workflow, $reason, $step): ReportWorkflow {
            $from = $workflow->status;
            $workflow->fill([
                'status' => ReportStatus::Ditolak,
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ])->save();
            $workflow->steps()->update(['signed_by' => null, 'signed_at' => null, 'note' => null]);

            $this->log($workflow, $user, 'tolak', $from, $reason, $step->position);

            return $workflow->fresh();
        });
    }

    /**
     * The workflow as shown by the document page: status, verification and
     * rejection details, every signer with Sudah / Belum, the audit trail and
     * which actions the current user may take (computed here, so the page
     * shows only the buttons the backend will accept).
     *
     * @return array<string, mixed>
     */
    public function present(User $user, ReportModule $module, Unit $unit, int $month, int $year): array
    {
        $workflow = $this->find($module, $unit->id, $month, $year);
        $status = $this->status($workflow);
        $userName = fn (?User $u): ?string => $u?->name;
        $steps = $this->signerRows($module, $unit, $workflow);

        return [
            'module' => $module->value,
            'status' => $status->value,
            'status_label' => $this->statusLabelOf($module, $workflow),
            'status_tone' => $status->tone(),
            'action_labels' => $this->actionLabelsOf($module, $workflow),
            'editable' => $status->isEditable(),
            'submitted' => $workflow?->submitted_at ? ['by' => $userName($workflow->submitter), 'at' => $workflow->submitted_at->toIso8601String()] : null,
            'submitter' => $this->submitterOf($module, $unit, $workflow),
            'verification' => $workflow?->verified_at ? [
                'by' => $userName($workflow->verifier),
                'at' => $workflow->verified_at->toIso8601String(),
                'note' => $workflow->verification_note,
            ] : null,
            'rejection' => $workflow?->rejected_at ? [
                'by' => $userName($workflow->rejecter),
                'at' => $workflow->rejected_at->toIso8601String(),
                'reason' => $workflow->rejection_reason,
                'active' => $status === ReportStatus::Ditolak,
            ] : null,
            'steps' => $steps,
            'review_only' => $this->reviewsOnly($user, $module, $workflow, $steps),
            'logs' => $workflow?->logs->map(fn ($log): array => [
                'id' => $log->id,
                'user' => $log->user_name,
                'jabatan' => EmployeePosition::reportText($log->jabatan),
                'action' => $log->action,
                'from' => $log->from_status ? $module->statusLabel(ReportStatus::from($log->from_status)) : null,
                'to' => $module->statusLabel(ReportStatus::from($log->to_status)),
                'note' => $log->note,
                'at' => $log->created_at?->toIso8601String(),
            ])->reverse()->values()->all() ?? [],
            'can' => [
                'submit' => $this->canSubmit($user, $module, $unit, $workflow),
                'verify' => $this->canAct($user, $workflow, 1),
                'approve' => $this->canAct($user, $workflow, 2),
                'ratify' => $this->canAct($user, $workflow, 3),
                'reject' => $this->canReject($user, $workflow),
            ],
        ];
    }

    /**
     * Who submits a Laporan Pengusahaan, which has no step for it: the holder
     * of the Koordinator jabatan, or whoever did submit it. Null for a report
     * that has a step 0.
     *
     * @return array{position: string, name: string|null}|null
     */
    private function submitterOf(ReportModule $module, Unit $unit, ?ReportWorkflow $workflow): ?array
    {
        if (! $module->isPengusahaan()) {
            return null;
        }

        $koordinator = $module->koordinatorPosition();
        if ($workflow?->submitted_at !== null && ! $workflow->status->isEditable()) {
            // Before 2026-12-30 the Staf or the Team Leader submitted it.
            return ['position' => EmployeePosition::reportText($workflow->submitterJabatan()) ?? 'Pembuat Laporan', 'name' => $workflow->submitter?->name];
        }

        return ['position' => $koordinator->reportLabel(), 'name' => $this->signatories->holder($unit, $koordinator)?->name];
    }

    /**
     * The Lembar Pengesahan and the in-report signature blocks as HTML tables
     * with a fixed id, so they can be refreshed inside a saved document.
     *
     * @return array{pengesahan: string, laporan: string}
     */
    public function signatureBlocks(ReportModule $module, Unit $unit, int $month, int $year): array
    {
        $workflow = $this->find($module, $unit->id, $month, $year);
        $rows = collect($this->signerRows($module, $unit, $workflow));
        $status = $this->status($workflow);
        $final = $status === ReportStatus::Final;
        $rejected = $status === ReportStatus::Ditolak;
        $steps = $workflow?->steps?->keyBy(fn (ReportWorkflowStep $s): string => "{$s->stage}:{$s->sequence}") ?? collect();
        // The in-report signers do not act: once FINAL they are dated with the pengesahan.
        $finalizedAt = $workflow?->finalized_at?->toIso8601String();
        $cells = fn (string $stage): array => $rows->where('stage', $stage)->map(function (array $row) use ($stage, $final, $rejected, $steps, $finalizedAt): array {
            $step = $steps->get("{$stage}:{$row['sequence']}");
            $approved = $step instanceof ReportWorkflowStep
                && ! $rejected
                && ($stage === ReportWorkflowStep::STAGE_PENGESAHAN ? $row['signed'] : $final);
            $signedAt = $approved ? ($row['signed_at'] ?? $finalizedAt) : null;
            $mark = $approved
                ? $this->signatureMarks->forStep($step, $step->employee, $signedAt)
                : self::UNSIGNED;

            return [
                'caption' => $row['caption'],
                // Printed only: the Koordinator signs as Officer (user, 2026-12-28).
                'position' => EmployeePosition::signerText($row['position']),
                'name' => $row['name'],
                ...$mark,
            ];
        })->values()->all();

        $pengesahan = $cells(ReportWorkflowStep::STAGE_PENGESAHAN);
        $laporan = $cells(ReportWorkflowStep::STAGE_TANDA_TANGAN);
        // Laporan Project (user, 2026-12-16): the in-report block is the Project Leader
        // (left) and the Koordinator (right) of the chain — no separate Office signer.
        // Like every in-report signer, their marks print once the report is FINAL.
        if ($laporan === [] && ! $module->isPengusahaan()) {
            $bySequence = array_combine($rows->where('stage', ReportWorkflowStep::STAGE_PENGESAHAN)->pluck('sequence')->values()->all(), $pengesahan);
            if (isset($bySequence[0], $bySequence[1])) {
                $laporan = array_map(
                    fn (array $cell): array => $final ? $cell : [...$cell, ...self::UNSIGNED],
                    [$bySequence[1], $bySequence[0]],
                );
            } elseif ($module->isProjectLeader() && isset($bySequence[0])) {
                // The Project Leader alone signs the lembar of the own reports.
                $laporan = [$final ? $bySequence[0] : [...$bySequence[0], ...self::UNSIGNED]];
            }
        }

        return [
            // Laporan Project: PL · Koordinator over Manager UL · TL; earlier chains: Memeriksa · Menyetujui · Mengesahkan.
            'pengesahan' => View::make('reports.partials.signature-block', ['id' => 'ttd-pengesahan', 'signers' => $pengesahan])->render(),
            'laporan' => View::make('reports.partials.signature-block', ['id' => 'ttd-laporan', 'signers' => $laporan])->render(),
        ];
    }

    /**
     * Replace the signature blocks inside a (saved) document body with the
     * current ones, so an edited document always shows the right signers and
     * prints signatures only once the report is FINAL.
     */
    public function refreshSignatureBlocks(string $html, ReportModule $module, Unit $unit, int $month, int $year): string
    {
        $hasBlocks = str_contains($html, 'ttd-pengesahan') || str_contains($html, 'ttd-laporan');
        $hasSlots = str_contains($html, 'wf-sig-slot');

        if (! $hasBlocks && ! $hasSlots) {
            return $html;
        }

        if ($hasBlocks) {
            $blocks = $this->signatureBlocks($module, $unit, $month, $year);

            foreach (['ttd-pengesahan' => $blocks['pengesahan'], 'ttd-laporan' => $blocks['laporan']] as $id => $block) {
                $html = SafeRegex::replaceCallback(
                    '/<table\b[^>]*\bid=["\']'.$id.'["\'][^>]*>.*?<\/table>/is',
                    fn (): string => $block,
                    $html,
                );
            }
        }

        if ($hasSlots) {
            $marks = app(FormulirSignatureService::class)->workflowMarks($module, $unit, $month, $year, inlineQr: false);
            $html = SafeRegex::replaceCallback(
                '/<div\b[^>]*class=["\']([^"\']*\bwf-sig-slot\b[^"\']*)["\'][^>]*>.*?<\/div>/is',
                static function (array $match) use ($marks): string {
                    $class = $match[1];
                    if (preg_match('/\bwf-sig-role-(manager|tl|project-leader|koordinator)\b/', $class, $roleMatch) !== 1) {
                        return $match[0];
                    }
                    $role = $roleMatch[1];
                    $height = preg_match('/\bwf-sig-h-(\d+)\b/', $class, $hMatch) === 1 ? (int) $hMatch[1] : 48;
                    $qrSize = preg_match('/\bwf-sig-q-(\d+)\b/', $class, $qMatch) === 1 ? (int) $qMatch[1] : 42;

                    return View::make('reports.partials.workflow-signature-slot', [
                        'role' => $role,
                        'mark' => $marks[$role] ?? FormulirSignatureService::unsigned(),
                        'height' => $height,
                        'qrSize' => $qrSize,
                    ])->render();
                },
                $html,
            );
        }

        return $html;
    }

    /**
     * Whether the user is one of the frozen signers of the report — a signer
     * may open the document to read what they sign.
     */
    public function isSigner(User $user, ReportModule $module, int $unitId, int $month, int $year): bool
    {
        $employee = $this->employeeOf($user);
        if ($employee === null) {
            return false;
        }

        return ReportWorkflowStep::query()
            ->where('employee_id', $employee->id)
            ->whereHas('workflow', fn ($q) => $q->where('module', $module)->where('unit_id', $unitId)->where('month', $month)->where('year', $year))
            ->exists();
    }

    /**
     * @return list<array{stage: string, sequence: int, caption: string, position: EmployeePosition, employee: Employee|null}>
     */
    private function resolveSigners(ReportModule $module, Unit $unit): array
    {
        $signers = [];
        foreach ([ReportWorkflowStep::STAGE_PENGESAHAN => $module->pengesahanSigners(), ReportWorkflowStep::STAGE_TANDA_TANGAN => $module->reportSigners()] as $stage => $list) {
            foreach ($list as $index => $signer) {
                $signers[] = [
                    'stage' => $stage,
                    'sequence' => $signer['sequence'] ?? $index + 1,
                    'caption' => $signer['caption'],
                    // The jabatan that takes it in this unit: TL Ophar, or the UL's TL Operasi (K3: TL K3) for a containerized unit.
                    ...$this->signatories->approver($unit, $signer['position']),
                ];
            }
        }

        return $signers;
    }

    /**
     * Every signer in workflow order: the frozen step once the report has been
     * diajukan, otherwise the current holder of the jabatan in the unit.
     *
     * @return list<array{stage: string, sequence: int, caption: string, position: string, name: string|null, employee_id: int|null, signed: bool, signed_at: string|null, signed_by: string|null, image: string|null, current: bool}>
     */
    private function signerRows(ReportModule $module, Unit $unit, ?ReportWorkflow $workflow): array
    {
        if ($workflow !== null && $workflow->steps->isNotEmpty()) {
            $current = $workflow->currentStep();

            return $workflow->steps->map(fn (ReportWorkflowStep $step): array => [
                'stage' => $step->stage,
                'sequence' => $step->sequence,
                'caption' => $step->caption,
                'position' => EmployeePosition::reportText($step->position),
                'name' => $step->employee?->name,
                'employee_id' => $step->employee_id,
                'signed' => $step->signed_at !== null,
                'signed_at' => $step->signed_at?->toIso8601String(),
                'signed_by' => $step->signer?->name,
                'image' => $this->signatories->signatureImage($step->employee),
                'current' => $current?->is($step) === true && in_array($step->sequence, [1, 2, 3], true) && $workflow->status === ReportStatus::awaitingStep($step->sequence),
            ])->values()->all();
        }

        return array_map(fn (array $signer): array => [
            'stage' => $signer['stage'],
            'sequence' => $signer['sequence'],
            'caption' => $signer['caption'],
            'position' => $signer['position']->reportLabel(),
            'name' => $signer['employee']?->name,
            'employee_id' => $signer['employee']?->id,
            'signed' => false,
            'signed_at' => null,
            'signed_by' => null,
            'image' => null,
            'current' => false,
        ], $this->resolveSigners($module, $unit));
    }

    /**
     * The status text of a report: a Laporan Project diajukan under the
     * earlier chain (step 1 = Koordinator memeriksa) keeps the earlier wording.
     */
    private function statusLabelOf(ReportModule $module, ?ReportWorkflow $workflow): string
    {
        $status = $this->status($workflow);

        return $this->isEarlierChain($module, $workflow) ? $status->label() : $module->statusLabel($status);
    }

    /**
     * @return array<string, array{button: string, title: string, description: string}>
     */
    private function actionLabelsOf(ReportModule $module, ?ReportWorkflow $workflow): array
    {
        return $this->isEarlierChain($module, $workflow) ? [
            'verify' => ['button' => 'Verifikasi', 'title' => 'Verifikasi Laporan', 'description' => 'Sebagai Koordinator, Anda menyatakan isi laporan telah diperiksa. Laporan diteruskan ke Team Leader untuk disetujui.'],
            'approve' => ['button' => 'Setujui', 'title' => 'Setujui Laporan', 'description' => 'Sebagai Team Leader, Anda menyetujui laporan yang telah diperiksa Koordinator. Laporan diteruskan ke Manager UL untuk disahkan.'],
            'ratify' => ['button' => 'Sahkan', 'title' => 'Sahkan Laporan', 'description' => 'Sebagai Manager UL, Anda memberikan pengesahan terakhir. Laporan menjadi FINAL dan tidak dapat diubah lagi.'],
        ] : $module->actionLabels();
    }

    /**
     * A Laporan Project whose frozen chain has no step 0 (diajukan before 2026-12-16).
     */
    private function isEarlierChain(ReportModule $module, ?ReportWorkflow $workflow): bool
    {
        return ! $module->isPengusahaan()
            && $workflow !== null
            && $workflow->steps->isNotEmpty()
            && ! $workflow->steps->contains(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence === 0);
    }

    /**
     * Laporan Project (user, 2026-12-22): the Project Leader ("Disetujui
     * Oleh"), the Team Leader and the Manager UL ("Mengetahui") only review
     * the report — they open it on the PDF preview, without Teks / Excel
     * editing. The Koordinator who composes it ("Disusun Oleh") keeps editing.
     * Only the editor's view: the endpoints keep their own permission checks.
     *
     * @param  list<array{stage: string, sequence: int, employee_id: int|null}>  $steps
     */
    private function reviewsOnly(User $user, ReportModule $module, ?ReportWorkflow $workflow, array $steps): bool
    {
        // A report diajukan under the earlier chain: its step 1 is the Koordinator, who still edits it.
        $employee = $this->employeeOf($user);
        if ($module->isPengusahaan() || $this->isEarlierChain($module, $workflow) || $employee === null) {
            return false;
        }

        $sequences = collect($steps)
            ->filter(fn (array $step): bool => $step['stage'] === ReportWorkflowStep::STAGE_PENGESAHAN && $step['employee_id'] === $employee->id)
            ->pluck('sequence');

        return $sequences->isNotEmpty() && ! $sequences->contains(0);
    }

    private function employeeOf(User $user): ?Employee
    {
        return $user->relationLoaded('employee') ? $user->employee : $user->load('employee')->employee;
    }

    /**
     * Sign the user's open approval step and move the report on; the Manager
     * UL's pengesahan makes it DISAHKAN and then FINAL.
     */
    private function advance(User $user, ReportWorkflow $workflow, int $sequence, ?string $note): ReportWorkflow
    {
        $step = $this->actionableStep($user, $workflow);
        abort_unless($step?->sequence === $sequence, 403);

        return DB::transaction(function () use ($user, $workflow, $step, $sequence, $note): ReportWorkflow {
            $from = $workflow->status;
            $step->fill(['signed_by' => $user->id, 'signed_at' => now(), 'note' => $note])->save();

            if ($sequence === 1) {
                $workflow->fill(['status' => ReportStatus::Verifikasi, 'verified_by' => $user->id, 'verified_at' => now(), 'verification_note' => $note])->save();
                $this->log($workflow, $user, 'verifikasi', $from, $note, $step->position);
            } elseif ($sequence === 2) {
                $workflow->fill(['status' => ReportStatus::Disetujui])->save();
                $this->log($workflow, $user, 'setujui', $from, $note, $step->position);
            } else {
                $workflow->fill(['status' => ReportStatus::Disahkan])->save();
                $this->log($workflow, $user, 'sahkan', $from, $note, $step->position);

                $workflow->fill(['status' => ReportStatus::Final, 'finalized_at' => now()])->save();
                $this->log($workflow, $user, 'final', ReportStatus::Disahkan, null, $step->position);
            }

            return $workflow->fresh();
        });
    }

    private function log(ReportWorkflow $workflow, User $user, string $action, ?ReportStatus $from, ?string $note, ?string $jabatan = null): void
    {
        $workflow->logs()->create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'jabatan' => $jabatan ?? $this->employeeOf($user)?->position ?? $user->position,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $workflow->status->value,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
