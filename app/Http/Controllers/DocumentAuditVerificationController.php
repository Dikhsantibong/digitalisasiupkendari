<?php

namespace App\Http\Controllers;

use App\Models\DocumentAuditSnapshot;
use App\Services\Reports\DocumentAuditQrService;
use Illuminate\Contracts\View\View;

/**
 * Public document audit verification page opened when scanning the corner QR
 * barcode printed on any report, logsheet, mutasi, or form PDF. No login
 * required; guarded by the HMAC token tied to the document snapshot & hash.
 */
class DocumentAuditVerificationController extends Controller
{
    public function show(string $code, string $token, DocumentAuditQrService $qr): View
    {
        $snapshot = DocumentAuditSnapshot::query()
            ->with(['unit:id,name', 'serviceUnit:id,name', 'exportedBy:id,name,email,employee_id,position'])
            ->where('code', $code)
            ->first();

        if ($snapshot === null || ! $qr->verifyToken($snapshot, $token)) {
            return view('reports.document-audit-verify', [
                'found' => false,
                'valid' => false,
                'statusBadge' => 'DOKUMEN TIDAK VALID',
                'reason' => 'Kode audit atau token verifikasi dokumen tidak ditemukan / tidak sah.',
            ]);
        }

        $metadata = $snapshot->metadata ?? [];
        $unitScope = match (true) {
            $snapshot->unit !== null && $snapshot->serviceUnit !== null => "{$snapshot->unit->name} ({$snapshot->serviceUnit->name})",
            $snapshot->unit !== null => $snapshot->unit->name,
            $snapshot->serviceUnit !== null => $snapshot->serviceUnit->name,
            default => 'UP Kendari',
        };

        return view('reports.document-audit-verify', [
            'found' => true,
            'valid' => true,
            'statusBadge' => 'TERVERIFIKASI — SUMBER DATA RESMI',
            'reason' => 'Dokumen ini tercatat resmi di sistem KIT-SIPP PLN Nusantara Power UP Kendari dengan metadata sumber data dan jejak penginput berikut.',
            'snapshot' => $snapshot,
            'unitScope' => $unitScope,
            'generatedAt' => $snapshot->generated_at?->timezone('Asia/Makassar')->format('d M Y, H:i \W\I\T\A'),
            'filename' => $metadata['filename'] ?? null,
            'workflows' => $metadata['workflow'] ?? [],
            'contributors' => $metadata['contributors'] ?? [],
            'sources' => $metadata['sources'] ?? [],
            'activities' => $metadata['activities'] ?? [],
        ]);
    }
}
