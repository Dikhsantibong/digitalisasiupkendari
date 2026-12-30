<?php

namespace App\Http\Controllers;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Http\Controllers\Har\InspeksiP0P5Controller;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\HarDailyMeeting;
use App\Models\HarInspeksiP0P5;
use App\Models\HarInstruksiKerja;
use App\Models\OperatorLogsheetReview;
use App\Models\OperatorMutasi;
use App\Models\PdmInstruksiKerja;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Models\Unit;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\SignatureQrService;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Public QR signature verification endpoint. No login required so scanning a
 * printed or exported PDF signature immediately confirms document authenticity.
 */
class SignatureVerificationController extends Controller
{
    public function qr(string $ref, string $token, SignatureQrService $qr): Response
    {
        $valid = match (true) {
            preg_match('/^fm([a-z]{3})([0-9]+)$/', $ref, $m) === 1 => FormulirSignatureService::byCode($m[1]) !== null
                && $qr->verifyToken($ref, (int) $m[2], $token),
            preg_match('/^dm([0-9]+)$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            preg_match('/^ik([hp])([0-9]+)$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[2], $token),
            preg_match('/^jc[kpt]([0-9]+)$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            str_starts_with($ref, 'w') => $qr->verifyToken($ref, (int) substr($ref, 1), $token),
            preg_match('/^[0-9]+$/', $ref) === 1 => ($step = ReportWorkflowStep::query()->find((int) $ref)) !== null
                && $qr->verifyToken($ref, $step->report_workflow_id, $token),
            preg_match('/^m[st]([0-9]+)$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            preg_match('/^ff([0-9]+)$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            preg_match('/^ls[kt]([0-9]+)$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            preg_match('/^lsm([0-9]+)d[0-9]{8}$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            preg_match('/^ba[mt][a-z]+u([0-9]+)p[0-9]{6}$/', $ref, $m) === 1 => $qr->verifyToken($ref, (int) $m[1], $token),
            default => false,
        };

        abort_unless($valid, 404);

        $bytes = $qr->pngBytes(route('signature.verify', ['ref' => $ref, 'token' => $token]));

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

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

        // Technical Formulir PdM / Pemeliharaan creator auto-signature: fm{code}{record id}.
        if (preg_match('/^fm([a-z]{3})([0-9]+)$/', $ref, $m) === 1) {
            return $this->verifyTechnicalFormulir($m[1], (int) $m[2], $ref, $token, $qr);
        }

        // Daily Meeting Pemeliharaan creator/Officer HAR signature: dm{meeting id}.
        if (preg_match('/^dm([0-9]+)$/', $ref, $m) === 1) {
            return $this->verifyDailyMeeting((int) $m[1], $ref, $token, $qr);
        }

        // Instruksi Kerja (IK) Pemeliharaan / PdM creator signature: ik{h|p}{doc id}.
        if (preg_match('/^ik([hp])([0-9]+)$/', $ref, $m) === 1) {
            return $this->verifyInstruksiKerja($m[1], (int) $m[2], $ref, $token, $qr);
        }

        // Daily Logsheet Operator review: lsk{review id} (Koordinator), lst{review id} (TL Operasi), lsm{unit id}d{Ymd} (Manager UL).
        if (str_starts_with($ref, 'lsk')) {
            return $this->verifyLogsheetReview((int) substr($ref, 3), 'koordinator', $ref, $token, $qr);
        }

        if (str_starts_with($ref, 'lst')) {
            return $this->verifyLogsheetReview((int) substr($ref, 3), 'tl', $ref, $token, $qr);
        }

        if (preg_match('/^lsm([0-9]+)d([0-9]{8})$/', $ref, $m) === 1) {
            return $this->verifyLogsheetManager((int) $m[1], $m[2], $ref, $token, $qr);
        }

        if (preg_match('/^ba([mt])([a-z]+)u([0-9]+)p([0-9]{4})([0-9]{2})$/', $ref, $m) === 1) {
            return $this->verifyBeritaAcara($m[1], $m[2], (int) $m[3], (int) $m[4], (int) $m[5], $ref, $token, $qr);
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
                'position' => $mutasi->penyerah_mewakili ? "Operator Regu {$reguPenyerah}, {$mutasi->mewakiliNote('penyerah')}" : "Leader Shift (Regu {$reguPenyerah})",
                'name' => $mutasi->penyerah_nama ?: '—',
                'signed' => $mutasi->diserahkan_at !== null,
                'signed_at' => $mutasi->diserahkan_at?->timezone(config('app.timezone'))->format('d M Y, H:i'),
            ],
            [
                'caption' => 'Menerima',
                'position' => $mutasi->penerima_mewakili ? "Operator Regu {$reguPenerima}, {$mutasi->mewakiliNote('penerima')}" : "Leader Shift (Regu {$reguPenerima})",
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
            'signerPosition' => 'Operator / Leader Shift (Regu '.($isPenerima ? $reguPenerima : $reguPenyerah).')'
                .(($note = $mutasi->mewakiliNote($isPenerima ? 'penerima' : 'penyerah')) ? ", {$note}" : ''),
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
                'position' => EmployeePosition::signerText($holder?->position ?? $position->value),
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
            'signerPosition' => EmployeePosition::signerText($holder?->position ?? $position->value),
            'signerRole' => rtrim($caption, ','),
            'signedAt' => $signedAtText !== null ? $signedAtText.' WITA' : null,
            'note' => null,
            'chain' => $chain,
        ]);
    }

    private function verifyTechnicalFormulir(string $code, int $recordId, string $ref, string $token, SignatureQrService $qr): View
    {
        $spec = FormulirSignatureService::byCode($code);
        if ($spec === null || ! $qr->verifyToken($ref, $recordId, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $record = $spec['model']::query()->with(['unit.serviceUnit', 'machine', 'creator.employee', 'staffHar'])->find($recordId);
        if ($record === null || $record->unit === null) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $unit = $record->unit;
        $testDate = Carbon::parse($record->getAttribute('test_date'));
        $creatorUser = $record->getRelation('creator');
        $creatorEmployee = $creatorUser?->employee;
        $staffHar = $record->getRelation('staffHar');
        $creatorName = $creatorEmployee?->name ?? $staffHar?->name ?? $creatorUser?->name ?? '—';
        $creatorPosition = $creatorEmployee?->position ?? $staffHar?->position ?? $creatorUser?->position ?? 'Pembuat Formulir';
        $signedAt = ($record->getAttribute('updated_at') ?? $record->getAttribute('created_at'))
            ?->copy()->timezone(PresenceRecorder::TIMEZONE);

        $workflows = app(FormulirSignatureService::class)->workflowsForUnitPeriod($spec, $unit, (int) $testDate->month, (int) $testDate->year);
        $tlStep = null;
        $managerStep = null;
        foreach ($workflows as $workflow) {
            if ($workflow->status === ReportStatus::Ditolak) {
                continue;
            }
            $steps = $workflow->steps->where('stage', ReportWorkflowStep::STAGE_PENGESAHAN);
            $tlStep ??= $steps->firstWhere('sequence', 2);
            $managerStep ??= $steps->firstWhere('sequence', 3);
        }

        $signatories = app(ReportSignatories::class);
        $tlName = $tlStep?->employee?->name ?? $tlStep?->signer?->name ?? $signatories->holder($unit, EmployeePosition::TeamLeaderPemeliharaan)?->name ?? '—';
        $managerName = $managerStep?->employee?->name ?? $managerStep?->signer?->name ?? $signatories->holder($unit, EmployeePosition::ManagerUl)?->name ?? '—';

        $workflowStatus = match (true) {
            $managerStep?->signed_at !== null => 'Disahkan Manager UL (FINAL)',
            $tlStep?->signed_at !== null => 'Diperiksa TL — Menunggu Manager UL',
            default => 'Tersimpan — Menunggu Approval Laporan',
        };

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => true,
            'statusBadge' => 'SAH & TERVERIFIKASI',
            'reason' => 'Formulir ditandatangani otomatis oleh pembuat saat disimpan di sistem KIT-SIPP.',
            'documentTitle' => $spec['title'].($record->machine ? ' — '.$record->machine->name : ''),
            'unitName' => $unit->name,
            'period' => Indonesian::longDate($testDate),
            'workflowStatus' => $workflowStatus,
            'signerName' => $creatorName,
            'signerPosition' => EmployeePosition::signerText($creatorPosition),
            'signerRole' => 'Dibuat Oleh',
            'signedAt' => $signedAt?->format('d M Y, H:i \W\I\T\A'),
            'note' => null,
            'chain' => [
                [
                    'caption' => 'Dibuat',
                    'position' => EmployeePosition::signerText($creatorPosition),
                    'name' => $creatorName,
                    'signed' => true,
                    'signed_at' => $signedAt?->format('d M Y, H:i'),
                ],
                [
                    'caption' => 'Diperiksa',
                    'position' => EmployeePosition::signerText($tlStep?->position ?? $signatories->positionLabel($unit, EmployeePosition::TeamLeaderPemeliharaan)),
                    'name' => $tlName,
                    'signed' => $tlStep?->signed_at !== null,
                    'signed_at' => $tlStep?->signed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i'),
                ],
                [
                    'caption' => 'Mengetahui',
                    'position' => EmployeePosition::signerText($managerStep?->position ?? $signatories->positionLabel($unit, EmployeePosition::ManagerUl)),
                    'name' => $managerName,
                    'signed' => $managerStep?->signed_at !== null,
                    'signed_at' => $managerStep?->signed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i'),
                ],
            ],
        ]);
    }

    private function verifyDailyMeeting(int $meetingId, string $ref, string $token, SignatureQrService $qr): View
    {
        $meeting = HarDailyMeeting::query()->with(['unit.serviceUnit'])->find($meetingId);
        if ($meeting === null || $meeting->unit === null || ! $qr->verifyToken($ref, $meeting->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $unit = $meeting->unit;
        $tanggal = Carbon::parse($meeting->tanggal->toDateString());
        $signatories = app(ReportSignatories::class);
        $koordinator = $signatories->holder($unit, EmployeePosition::KoordinatorPemeliharaan);
        $projectLeader = $signatories->holder($unit, EmployeePosition::ProjectLeader);
        $workflow = ReportWorkflow::query()
            ->where('module', ReportModule::Har)
            ->where('unit_id', $unit->id)
            ->where('month', (int) $tanggal->month)
            ->where('year', (int) $tanggal->year)
            ->with(['steps.employee', 'steps.signer'])
            ->first();
        $plStep = $workflow !== null && $workflow->status !== ReportStatus::Ditolak
            ? $workflow->steps->first(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence === 1)
            : null;
        $signedAt = ($meeting->updated_at ?? $meeting->created_at)?->copy()->timezone(PresenceRecorder::TIMEZONE);

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => true,
            'statusBadge' => 'SAH & TERVERIFIKASI',
            'reason' => 'Formulir Daily Meeting Pemeliharaan tercatat sah di sistem KIT-SIPP.',
            'documentTitle' => 'Daily Meeting Pemeliharaan — '.$meeting->acara,
            'unitName' => $unit->name,
            'period' => Indonesian::longDate($tanggal),
            'workflowStatus' => $plStep?->signed_at !== null ? 'Disetujui Project Leader' : 'Tercatat — Menunggu Approval Laporan',
            'signerName' => $koordinator?->name ?? '—',
            'signerPosition' => 'Officer HAR',
            'signerRole' => 'Dibuat Oleh',
            'signedAt' => $signedAt?->format('d M Y, H:i \W\I\T\A'),
            'note' => null,
            'chain' => [
                [
                    'caption' => 'Dibuat',
                    'position' => 'Officer HAR',
                    'name' => $koordinator?->name ?? '—',
                    'signed' => true,
                    'signed_at' => $signedAt?->format('d M Y, H:i'),
                ],
                [
                    'caption' => 'Disetujui',
                    'position' => 'Project Leader',
                    'name' => $plStep?->employee?->name ?? $projectLeader?->name ?? '—',
                    'signed' => $plStep?->signed_at !== null,
                    'signed_at' => $plStep?->signed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i'),
                ],
            ],
        ]);
    }

    private function verifyInstruksiKerja(string $divisionCode, int $docId, string $ref, string $token, SignatureQrService $qr): View
    {
        $modelClass = $divisionCode === 'p' ? PdmInstruksiKerja::class : HarInstruksiKerja::class;
        $module = $divisionCode === 'p' ? ReportModule::Pdm : ReportModule::Har;
        $doc = $modelClass::query()->with(['unit.serviceUnit'])->find($docId);
        if ($doc === null || $doc->unit === null || ! $qr->verifyToken($ref, $doc->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $unit = $doc->unit;
        $tanggal = $doc->tanggal ? Carbon::parse($doc->tanggal) : Carbon::parse($doc->updated_at ?? $doc->created_at ?? now());
        $workflow = ReportWorkflow::query()
            ->where('module', $module)
            ->where('unit_id', $unit->id)
            ->where('month', (int) $tanggal->month)
            ->where('year', (int) $tanggal->year)
            ->with(['steps.employee', 'steps.signer'])
            ->first();
        $tlStep = $workflow !== null && $workflow->status !== ReportStatus::Ditolak
            ? $workflow->steps->first(fn (ReportWorkflowStep $s): bool => $s->isPengesahan() && $s->sequence === 2)
            : null;
        $signedAt = ($doc->updated_at ?? $doc->created_at)?->copy()->timezone(PresenceRecorder::TIMEZONE);
        $creatorName = trim((string) ($doc->dibuat_nama ?? '')) ?: '—';
        $creatorPosition = trim((string) ($doc->dibuat_jabatan ?? '')) ?: 'Pembuat IK';
        $approverName = $tlStep?->employee?->name ?? (trim((string) ($doc->disetujui_nama ?? '')) ?: '—');
        $approverPosition = trim((string) ($doc->disetujui_jabatan ?? '')) ?: 'Team Leader Pemeliharaan';

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => true,
            'statusBadge' => 'SAH & TERVERIFIKASI',
            'reason' => 'Instruksi Kerja (IK) tercatat sah dan ditandatangani pembuat di sistem KIT-SIPP.',
            'documentTitle' => 'Instruksi Kerja (IK) — '.str_replace("\n", ' ', (string) $doc->judul),
            'unitName' => $unit->name,
            'period' => Indonesian::longDate($tanggal),
            'workflowStatus' => $tlStep?->signed_at !== null ? 'Disetujui Team Leader' : 'Tercatat — Menunggu Approval Laporan',
            'signerName' => $creatorName,
            'signerPosition' => EmployeePosition::signerText($creatorPosition),
            'signerRole' => 'Dibuat',
            'signedAt' => $signedAt?->format('d M Y, H:i \W\I\T\A'),
            'note' => null,
            'chain' => [
                [
                    'caption' => 'Dibuat',
                    'position' => EmployeePosition::signerText($creatorPosition),
                    'name' => $creatorName,
                    'signed' => true,
                    'signed_at' => $signedAt?->format('d M Y, H:i'),
                ],
                [
                    'caption' => 'Disetujui',
                    'position' => EmployeePosition::signerText($approverPosition),
                    'name' => $approverName,
                    'signed' => $tlStep?->signed_at !== null,
                    'signed_at' => $tlStep?->signed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i'),
                ],
            ],
        ]);
    }

    private function verifyLogsheetReview(int $reviewId, string $role, string $ref, string $token, SignatureQrService $qr): View
    {
        $review = OperatorLogsheetReview::query()->with('unit.serviceUnit')->find($reviewId);

        if ($review === null || $review->unit === null || ! $qr->verifyToken($ref, $review->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $unit = $review->unit;
        $tanggal = Carbon::parse($review->log_date->toDateString());
        $signatories = app(ReportSignatories::class);
        $isTl = $role === 'tl';
        $position = $isTl ? EmployeePosition::TeamLeaderOperasi : EmployeePosition::KoordinatorOperasi;
        ['position' => $position, 'employee' => $holder] = $signatories->approver($unit, $position);
        $signedAt = $isTl ? $review->tl_reviewed_at : $review->koordinator_reviewed_at;
        $valid = $signedAt !== null;

        $signerName = $isTl
            ? ($review->tl_name ?: $holder?->name ?: '—')
            : ($review->koordinator_name ?: $holder?->name ?: '—');

        $workflowStatus = match (true) {
            $review->tl_reviewed_at !== null => 'Direview Koordinator & Disetujui TL Operasi',
            $review->koordinator_reviewed_at !== null => 'Direview Koordinator Operasi — Menunggu TL Operasi',
            default => 'Menunggu Review',
        };

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => $valid,
            'statusBadge' => $valid ? 'SAH & TERVERIFIKASI' : 'BELUM DISAHKAN',
            'reason' => $valid
                ? 'Review & persetujuan elektronik Logsheet Operator tercatat sah di sistem KIT-SIPP.'
                : 'Tahap review Logsheet Operator ini belum diselesaikan.',
            'documentTitle' => 'Logsheet Operator',
            'unitName' => $unit->name,
            'period' => Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal),
            'workflowStatus' => $workflowStatus,
            'signerName' => $signerName,
            'signerPosition' => $position->reportLabel(),
            'signerRole' => $isTl ? 'Menyetujui' : 'Diperiksa Oleh',
            'signedAt' => $signedAt?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i \W\I\T\A'),
            'note' => null,
            'chain' => $this->logsheetChain($unit, $review, $tanggal),
        ]);
    }

    private function verifyLogsheetManager(int $unitId, string $compactDate, string $ref, string $token, SignatureQrService $qr): View
    {
        $dateStr = substr($compactDate, 0, 4).'-'.substr($compactDate, 4, 2).'-'.substr($compactDate, 6, 2);
        $tanggal = Carbon::createFromFormat('Y-m-d', $dateStr);

        if ($tanggal === false || $tanggal->format('Ymd') !== $compactDate) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $unit = Unit::query()->with('serviceUnit')->find($unitId);

        if ($unit === null || ! $qr->verifyToken($ref, $unit->id, $token)) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $signatories = app(ReportSignatories::class);
        $managerHolder = $signatories->holder($unit, EmployeePosition::ManagerUl);
        $review = OperatorLogsheetReview::query()
            ->where('unit_id', $unit->id)
            ->whereDate('log_date', $dateStr)
            ->first();
        $valid = $managerHolder !== null;

        $workflowStatus = match (true) {
            $review?->tl_reviewed_at !== null => 'Direview Koordinator & Disetujui TL Operasi',
            $review?->koordinator_reviewed_at !== null => 'Direview Koordinator Operasi — Menunggu TL Operasi',
            default => 'Menunggu Review Harian',
        };

        $signedAt = ($review?->tl_reviewed_at ?? $review?->koordinator_reviewed_at)
            ?->copy()
            ->timezone(PresenceRecorder::TIMEZONE)
            ->format('d M Y, H:i \W\I\T\A');

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => $valid,
            'statusBadge' => $valid ? 'SAH & TERVERIFIKASI' : 'BELUM DISAHKAN',
            'reason' => $valid
                ? 'Pengesahan Manager UL pada Logsheet Operator tercatat sah di sistem KIT-SIPP.'
                : 'Pejabat Manager UL belum ditetapkan pada Master Pegawai unit layanan ini.',
            'documentTitle' => 'Logsheet Operator',
            'unitName' => $unit->name,
            'period' => Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal),
            'workflowStatus' => $workflowStatus,
            'signerName' => $managerHolder?->name ?? '—',
            'signerPosition' => $signatories->positionLabel($unit, EmployeePosition::ManagerUl),
            'signerRole' => 'Mengetahui',
            'signedAt' => $signedAt,
            'note' => null,
            'chain' => $this->logsheetChain($unit, $review, $tanggal),
        ]);
    }

    /**
     * @return list<array{caption: string, position: string, name: string, signed: bool, signed_at: string|null}>
     */
    private function logsheetChain(Unit $unit, ?OperatorLogsheetReview $review, Carbon $tanggal): array
    {
        $signatories = app(ReportSignatories::class);
        $koorHolder = $signatories->holder($unit, EmployeePosition::KoordinatorOperasi);
        ['position' => $tlPosition, 'employee' => $tlHolder] = $signatories->approver($unit, EmployeePosition::TeamLeaderOperasi);
        $managerHolder = $signatories->holder($unit, EmployeePosition::ManagerUl);
        $managerAt = ($review?->tl_reviewed_at ?? $review?->koordinator_reviewed_at)
            ?->copy()
            ->timezone(PresenceRecorder::TIMEZONE)
            ->format('d M Y, H:i')
            ?? $tanggal->format('d M Y');

        return [
            [
                'caption' => 'Diperiksa Oleh',
                'position' => $signatories->positionLabel($unit, EmployeePosition::KoordinatorOperasi),
                'name' => ($review?->koordinator_reviewed_at !== null ? $review->koordinator_name : null) ?: ($koorHolder?->name ?? '—'),
                'signed' => $review?->koordinator_reviewed_at !== null,
                'signed_at' => $review?->koordinator_reviewed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i'),
            ],
            [
                'caption' => 'Menyetujui',
                'position' => $tlPosition->reportLabel(),
                'name' => ($review?->tl_reviewed_at !== null ? $review->tl_name : null) ?: ($tlHolder?->name ?? '—'),
                'signed' => $review?->tl_reviewed_at !== null,
                'signed_at' => $review?->tl_reviewed_at?->copy()->timezone(PresenceRecorder::TIMEZONE)->format('d M Y, H:i'),
            ],
            [
                'caption' => 'Mengetahui',
                'position' => $signatories->positionLabel($unit, EmployeePosition::ManagerUl),
                'name' => $managerHolder?->name ?? '—',
                'signed' => $managerHolder !== null,
                'signed_at' => $managerAt,
            ],
        ];
    }

    private function verifyBeritaAcara(
        string $roleCode,
        string $docKey,
        int $unitId,
        int $year,
        int $month,
        string $ref,
        string $token,
        SignatureQrService $qr,
    ): View {
        $unit = Unit::query()->with('serviceUnit')->find($unitId);
        if ($unit === null || ! $qr->verifyToken($ref, $unit->id, $token) || $month < 1 || $month > 12) {
            return view('reports.signature-verify', $this->invalidPayload());
        }

        $docTitle = match ($docKey) {
            'hsd' => 'Berita Acara BBM HSD',
            'mfo' => 'Berita Acara BBM MFO',
            'pelumas' => 'Berita Acara Opname Pelumas',
            'feeder' => 'Berita Acara kWh Feeder',
            'transaksienergi' => 'Berita Acara Transaksi Energi',
            'fisik' => 'BA Pemeriksaan Fisik Pelumas',
            'tugbbm' => 'TUG 9 BBM',
            'tugpelumas' => 'TUG 9 Pelumas',
            default => 'Berita Acara Operasi',
        };

        $signatories = app(ReportSignatories::class);
        $managerHolder = $signatories->holder($unit, EmployeePosition::ManagerUl);
        $tlHolder = $signatories->holder($unit, EmployeePosition::TeamLeaderOperasi);

        $managerPosition = $signatories->positionLabel($unit, EmployeePosition::ManagerUl);
        $tlPosition = $signatories->positionLabel($unit, EmployeePosition::TeamLeaderOperasi);
        $managerName = $managerHolder?->name ?? '—';
        $tlName = $tlHolder?->name ?? '—';

        $isManager = $roleCode === 'm';
        $periodLabel = Indonesian::monthName($month).' '.$year;

        return view('reports.signature-verify', [
            'found' => true,
            'valid' => true,
            'statusBadge' => 'SAH & TERVERIFIKASI',
            'reason' => 'Pejabat penanda tangan dokumen terdaftar resmi pada sistem KIT-SIPP.',
            'documentTitle' => $docTitle,
            'unitName' => $unit->name,
            'period' => $periodLabel,
            'workflowStatus' => 'Terdaftar Resmi',
            'signerName' => $isManager ? $managerName : $tlName,
            'signerPosition' => $isManager ? $managerPosition : $tlPosition,
            'signerRole' => $isManager ? 'Menyetujui / Diperiksa' : 'Membuat',
            'signedAt' => $periodLabel,
            'note' => null,
            'chain' => [
                [
                    'caption' => 'Menyetujui',
                    'position' => $managerPosition,
                    'name' => $managerName,
                    'signed' => $managerHolder !== null,
                    'signed_at' => $periodLabel,
                ],
                [
                    'caption' => 'Membuat',
                    'position' => $tlPosition,
                    'name' => $tlName,
                    'signed' => $tlHolder !== null,
                    'signed_at' => $periodLabel,
                ],
            ],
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
            // The same jabatan text as printed under the signature.
            signerPosition: EmployeePosition::signerText($step->position),
            signerRole: $step->caption,
            signedAt: $signedAt,
            note: $step->note,
        ));
    }

    private function verifySubmission(int $workflowId, string $ref, string $token, SignatureQrService $qr): View
    {
        $workflow = ReportWorkflow::query()
            ->with(['unit', 'submitter.employee', 'logs', 'steps.employee', 'steps.signer'])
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
            // The Koordinator since 2026-12-30, the Staf before: the same jabatan text as printed under the signature.
            signerPosition: EmployeePosition::signerText($workflow->submitterJabatan()) ?? 'Pembuat Laporan',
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
                'position' => EmployeePosition::signerText($s->position),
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
