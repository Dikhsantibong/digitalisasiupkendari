<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Http\Controllers\Har\InspeksiP0P5Controller;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\HarInspeksiP0P5;
use App\Models\OperatorMutasi;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\SignatureQrService;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * Public QR signature verification endpoint. No login required so scanning a
 * printed or exported PDF signature immediately confirms document authenticity.
 */
class SignatureVerificationController extends Controller
{
    public function show(string $ref, string $token, SignatureQrService $qr): View
    {
        if (str_starts_with($ref, 'ms')) {
            return $this->verifyMutasi((int) substr($ref, 2), 'penyerah', $ref, $token, $qr);
        }

        if (str_starts_with($ref, 'mt')) {
            return $this->verifyMutasi((int) substr($ref, 2), 'penerima', $ref, $token, $qr);
        }

        // Fuel Facility Penerimaan BBM Petugas Penerima: ff{receipt id}.
        if (str_starts_with($ref, 'ff')) {
            return $this->verifyFuelFacilityReceipt((int) substr($ref, 2), $ref, $token, $qr);
        }

        // Job Card Pemeliharaan P0 - P5 (user 2026-12-02): jc{k|p|t}{inspection id}.
        if (str_starts_with($ref, 'jc')) {
            return $this->verifyJobCard(substr($ref, 2, 1), (int) substr($ref, 3), $ref, $token, $qr);
        }

        if (str_starts_with($ref, 'w')) {
            return $this->verifySubmission((int) substr($ref, 1), $ref, $token, $qr);
        }

        return $this->verifyStep((int) $ref, $ref, $token, $qr);
    }

    private function verifyMutasi(int $mutasiId, string $role, string $ref, string $token, SignatureQrService $qr): View
    {
        $mutasi = OperatorMutasi::query()->with('unit')->find($mutasiId);

        if ($mutasi === null || ! $qr->verifyToken($ref, $mutasi->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $isPenerima = $role === 'penerima';
        $signedAt = $isPenerima ? $mutasi->diterima_at : $mutasi->diserahkan_at;
        $valid = $signedAt !== null;

        $tanggal = Carbon::parse($mutasi->tanggal->toDateString());
        $shiftLabel = ucfirst($mutasi->shift);
        $shiftHours = OperatorMutasi::SHIFTS[$mutasi->shift] ?? '';
        $reguPenyerah = $mutasi->regu_penyerah ?: '—';
        $reguPenerima = $mutasi->regu_penerima ?: '—';

        $chain = [
            [
                'caption' => 'Menyerahkan',
                'position' => "Leader Shift (Regu {$reguPenyerah})",
                'name' => $mutasi->penyerah_nama ?: '—',
                'signed' => $mutasi->diserahkan_at !== null,
                'signed_at' => $mutasi->diserahkan_at?->timezone(config('app.timezone'))->format('d M Y, H:i'),
            ],
            [
                'caption' => 'Menerima',
                'position' => "Leader Shift (Regu {$reguPenerima})",
                'name' => $mutasi->penerima_nama ?: '—',
                'signed' => $mutasi->diterima_at !== null,
                'signed_at' => $mutasi->diterima_at?->timezone(config('app.timezone'))->format('d M Y, H:i'),
            ],
        ];

        $workflowStatus = match (true) {
            $mutasi->diterima_at !== null => 'Diterima & Terkunci',
            $mutasi->diserahkan_at !== null => 'Diserahkan — Menunggu Penerima',
            default => 'Draft',
        };

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => $valid,
            'statusBadge' => $valid ? 'SAH & TERVERIFIKASI' : 'BELUM DISAHKAN',
            'reason' => $valid
                ? 'Tanda tangan elektronik serah terima shift tercatat sah di sistem KIT-SIPP.'
                : 'Tahap tanda tangan serah terima shift ini belum diselesaikan.',
            'documentTitle' => 'Lembar Mutasi Operator',
            'unitName' => $mutasi->unit?->name ?? '—',
            'period' => Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal)." · Shift {$shiftLabel}".($shiftHours ? " ({$shiftHours})" : ''),
            'workflowStatus' => $workflowStatus,
            'signerName' => $isPenerima ? ($mutasi->penerima_nama ?: '—') : ($mutasi->penyerah_nama ?: '—'),
            'signerPosition' => 'Operator / Leader Shift (Regu '.($isPenerima ? $reguPenerima : $reguPenyerah).')',
            'signerRole' => $isPenerima ? 'Regu Penerima' : 'Regu Penyerah',
            'signedAt' => $signedAt?->timezone(config('app.timezone'))->format('d M Y, H:i \W\I\T\A'),
            'note' => null,
            'chain' => $chain,
        ]);
    }

    private function verifyFuelFacilityReceipt(int $receiptId, string $ref, string $token, SignatureQrService $qr): View
    {
        $receipt = FuelFacilityBbmReceipt::query()
            ->with(['unit', 'inputBy.employee'])
            ->find($receiptId);

        if ($receipt === null || ! $qr->verifyToken($ref, $receipt->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $tanggal = Carbon::parse($receipt->tanggal->toDateString());
        $signerName = $receipt->nama_petugas_penerima
            ?: ($receipt->inputBy?->employee?->name ?? $receipt->inputBy?->name ?? '—');
        $signerPosition = $receipt->inputBy?->employee?->position ?? 'Petugas Penerima BBM';
        $signedAt = $receipt->updated_at?->timezone(config('app.timezone'));

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => true,
            'statusBadge' => 'SAH & TERVERIFIKASI',
            'reason' => 'Tanda tangan elektronik Petugas Penerima BBM tercatat sah di sistem KIT-SIPP.',
            'documentTitle' => $receipt->transport_mode->formTitle().($receipt->no_delivery_order ? ' · DO '.$receipt->no_delivery_order : ''),
            'unitName' => $receipt->unit?->name ?? '—',
            'period' => Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal),
            'workflowStatus' => 'Tercatat',
            'signerName' => $signerName,
            'signerPosition' => $signerPosition,
            'signerRole' => 'Petugas Penerima',
            'signedAt' => $signedAt?->format('d M Y, H:i \W\I\T\A'),
            'note' => null,
            'chain' => [[
                'caption' => 'Petugas Penerima',
                'position' => $signerPosition,
                'name' => $signerName,
                'signed' => true,
                'signed_at' => $signedAt?->format('d M Y, H:i'),
            ]],
        ]);
    }

    private function verifyJobCard(string $role, int $inspectionId, string $ref, string $token, SignatureQrService $qr): View
    {
        $inspection = HarInspeksiP0P5::query()->with(['unit', 'machine'])->find($inspectionId);
        $roleSpec = InspeksiP0P5Controller::SIGNER_ROLES[$role] ?? null;

        if ($inspection === null || $roleSpec === null || $inspection->unit === null || ! $qr->verifyToken($ref, $inspection->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $signatories = app(ReportSignatories::class);
        $month = $inspection->inspection_date;
        $signedAt = HarInspeksiP0P5::query()->where('machine_id', $inspection->machine_id)
            ->whereYear('inspection_date', $month->year)->whereMonth('inspection_date', $month->month)->max('updated_at');
        $signedAtText = $signedAt !== null ? Carbon::parse($signedAt)->timezone(config('app.timezone'))->format('d M Y, H:i') : null;

        $chain = [];
        foreach (InspeksiP0P5Controller::SIGNER_ROLES as [$caption, $position]) {
            $holder = $signatories->holder($inspection->unit, $position);
            $chain[] = [
                'caption' => rtrim($caption, ','),
                'position' => $holder?->position ?? $position->value,
                'name' => $holder?->name ?? '—',
                'signed' => $holder !== null,
                'signed_at' => $signedAtText,
            ];
        }

        [$caption, $position] = $roleSpec;
        $holder = $signatories->holder($inspection->unit, $position);

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => $holder !== null,
            'statusBadge' => $holder !== null ? 'SAH & TERVERIFIKASI' : 'BELUM DISAHKAN',
            'reason' => 'Job Card Pemeliharaan P0 - P5 tercatat di sistem KIT-SIPP.',
            'documentTitle' => 'Job Card Pemeliharaan P0 - P5 — '.($inspection->machine?->name ?? 'Mesin'),
            'unitName' => $inspection->unit->name,
            'period' => Indonesian::monthName((int) $month->month).' '.$month->year,
            'workflowStatus' => 'Tercatat',
            'signerName' => $holder?->name ?? '—',
            'signerPosition' => $holder?->position ?? $position->value,
            'signerRole' => rtrim($caption, ','),
            'signedAt' => $signedAtText !== null ? $signedAtText.' WITA' : null,
            'note' => null,
            'chain' => $chain,
        ]);
    }

    private function verifyStep(int $stepId, string $ref, string $token, SignatureQrService $qr): View
    {
        $step = ReportWorkflowStep::query()
            ->with(['workflow.unit', 'workflow.steps.employee', 'workflow.steps.signer', 'employee', 'signer'])
            ->find($stepId);

        if ($step === null || $step->workflow === null || ! $qr->verifyToken($ref, $step->report_workflow_id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $workflow = $step->workflow;
        $status = $workflow->status;
        $isPengesahan = $step->stage === ReportWorkflowStep::STAGE_PENGESAHAN;
        $signedAt = $isPengesahan
            ? $step->signed_at
            : ($status === ReportStatus::Final ? ($step->signed_at ?? $workflow->finalized_at) : null);

        $valid = $status !== ReportStatus::Ditolak
            && ($isPengesahan ? $step->signed_at !== null : $status === ReportStatus::Final && $signedAt !== null);

        return view('reports.signature-verify', $this->buildPayload(
            workflow: $workflow,
            valid: $valid,
            signerName: $step->employee?->name ?? $step->signer?->name ?? '—',
            signerPosition: $step->position,
            signerRole: $step->caption,
            signedAt: $signedAt,
            note: $step->note,
        ));
    }

    private function verifySubmission(int $workflowId, string $ref, string $token, SignatureQrService $qr): View
    {
        $workflow = ReportWorkflow::query()
            ->with(['unit', 'submitter.employee', 'steps.employee', 'steps.signer'])
            ->find($workflowId);

        if ($workflow === null || ! $qr->verifyToken($ref, $workflow->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $valid = $workflow->status !== ReportStatus::Ditolak && $workflow->submitted_at !== null;
        $signerName = $workflow->submitter?->employee?->name ?? $workflow->submitter?->name ?? '—';

        return view('reports.signature-verify', $this->buildPayload(
            workflow: $workflow,
            valid: $valid,
            signerName: $signerName,
            signerPosition: 'Staf Operasi',
            signerRole: 'Dibuat Oleh',
            signedAt: $workflow->submitted_at,
            note: null,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(
        ReportWorkflow $workflow,
        bool $valid,
        string $signerName,
        string $signerPosition,
        string $signerRole,
        ?CarbonInterface $signedAt,
        ?string $note,
    ): array {
        $status = $workflow->status;
        $reason = match (true) {
            $valid => 'Tanda tangan elektronik tercatat sah di sistem dan belum pernah dibatalkan.',
            $status === ReportStatus::Ditolak => 'Dokumen telah ditolak pada tahap review ('.$workflow->rejection_reason.'). Semua pengesahan sebelumnya dinyatakan tidak berlaku.',
            default => 'Tahap tanda tangan atau pengesahan dokumen ini belum diselesaikan.',
        };

        $chain = $workflow->steps
            ->where('stage', ReportWorkflowStep::STAGE_PENGESAHAN)
            ->sortBy('sequence')
            ->map(fn (ReportWorkflowStep $s): array => [
                'caption' => $s->caption,
                'position' => $s->position,
                'name' => $s->employee?->name ?? $s->signer?->name ?? '—',
                'signed' => $status !== ReportStatus::Ditolak && $s->signed_at !== null,
                'signed_at' => $s->signed_at?->timezone(config('app.timezone'))->format('d M Y, H:i'),
            ])
            ->values()
            ->all();

        return [
            'found' => true,
            'valid' => $valid,
            'statusBadge' => $valid ? 'SAH & TERVERIFIKASI' : ($status === ReportStatus::Ditolak ? 'TIDAK BERLAKU (DITOLAK)' : 'BELUM DISAHKAN'),
            'reason' => $reason,
            'documentTitle' => $workflow->module->label(),
            'unitName' => $workflow->unit?->name ?? '—',
            'period' => Indonesian::monthName($workflow->month).' '.$workflow->year,
            'workflowStatus' => $status->label(),
            'signerName' => $signerName,
            'signerPosition' => $signerPosition,
            'signerRole' => $signerRole,
            'signedAt' => $signedAt?->timezone(config('app.timezone'))->format('d M Y, H:i \W\I\T\A'),
            'note' => $note,
            'chain' => $chain,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function invalidPayload(): array
    {
        return [
            'found' => false,
            'valid' => false,
            'statusBadge' => 'TIDAK VALID',
            'reason' => 'Kode verifikasi tanda tangan tidak ditemukan atau tidak sesuai dengan catatan sistem.',
            'documentTitle' => null,
            'unitName' => null,
            'period' => null,
            'workflowStatus' => null,
            'signerName' => null,
            'signerPosition' => null,
            'signerRole' => null,
            'signedAt' => null,
            'note' => null,
            'chain' => [],
        ];
    }
}
