<?php

namespace App\Services\Reports;

use App\Models\FuelFacilityBbmReceipt;
use App\Models\OperatorLogsheetReview;
use App\Models\OperatorMutasi;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Generates compact, verifiable QR signature badges embedding public/logo/icon.png
 * at the center (using Error Correction Level H for reliable scanning).
 */
class SignatureQrService
{
    /** @var array<string, string> */
    private array $uriCache = [];

    private ?\GdImage $cachedLogo = null;

    public function stepRef(ReportWorkflowStep $step): string
    {
        return (string) $step->id;
    }

    public function submissionRef(ReportWorkflow $workflow): string
    {
        return 'w'.$workflow->id;
    }

    public function mutasiRef(OperatorMutasi $mutasi, string $role): string
    {
        return ($role === 'penerima' ? 'mt' : 'ms').$mutasi->id;
    }

    public function fuelFacilityReceiptRef(FuelFacilityBbmReceipt $receipt): string
    {
        return 'ff'.$receipt->id;
    }

    public function logsheetReviewRef(OperatorLogsheetReview $review, string $role): string
    {
        return ($role === 'tl' ? 'lst' : 'lsk').$review->id;
    }

    public function logsheetManagerRef(int $unitId, string $logDate): string
    {
        $compactDate = preg_replace('/[^0-9]/', '', $logDate) ?? '';

        return 'lsm'.$unitId.'d'.$compactDate;
    }

    public function beritaAcaraRef(string $role, string $docKey, int $unitId, int $year, int $month): string
    {
        $roleCode = $role === 'manager' ? 'm' : 't';
        $cleanKey = strtolower((string) preg_replace('/[^a-z]/i', '', $docKey)) ?: 'ba';

        return 'ba'.$roleCode.$cleanKey.'u'.$unitId.'p'.sprintf('%04d%02d', $year, $month);
    }

    public function formulirCreatorRef(string $code, int $recordId): string
    {
        return "fm{$code}{$recordId}";
    }

    public function dailyMeetingRef(int $meetingId): string
    {
        return "dm{$meetingId}";
    }

    public function instruksiKerjaRef(string $divisionCode, int $docId): string
    {
        return "ik{$divisionCode}{$docId}";
    }

    public function tokenForRef(string $ref, int $workflowId): string
    {
        return substr(hash_hmac('sha256', "ttd:{$ref}:{$workflowId}", (string) config('app.key')), 0, 16);
    }

    public function verifyToken(string $ref, int $workflowId, string $token): bool
    {
        return hash_equals($this->tokenForRef($ref, $workflowId), strtolower($token));
    }

    public function verifyUrlForRef(string $ref, int $recordId): string
    {
        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $recordId),
        ]);
    }

    public function qrImageUrlForRef(string $ref, int $recordId): string
    {
        return route('signature.qr', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $recordId),
        ], false);
    }

    public function verifyUrlForStep(ReportWorkflowStep $step): string
    {
        $ref = $this->stepRef($step);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $step->report_workflow_id),
        ]);
    }

    public function qrImageUrlForStep(ReportWorkflowStep $step): string
    {
        $ref = $this->stepRef($step);

        return route('signature.qr', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $step->report_workflow_id),
        ], false);
    }

    public function verifyUrlForSubmission(ReportWorkflow $workflow): string
    {
        $ref = $this->submissionRef($workflow);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $workflow->id),
        ]);
    }

    public function verifyUrlForMutasi(OperatorMutasi $mutasi, string $role): string
    {
        $ref = $this->mutasiRef($mutasi, $role);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $mutasi->id),
        ]);
    }

    public function verifyUrlForFuelFacilityReceipt(FuelFacilityBbmReceipt $receipt): string
    {
        $ref = $this->fuelFacilityReceiptRef($receipt);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $receipt->id),
        ]);
    }

    public function verifyUrlForLogsheetReview(OperatorLogsheetReview $review, string $role): string
    {
        $ref = $this->logsheetReviewRef($review, $role);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $review->id),
        ]);
    }

    public function verifyUrlForLogsheetManager(int $unitId, string $logDate): string
    {
        $ref = $this->logsheetManagerRef($unitId, $logDate);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $unitId),
        ]);
    }

    public function verifyUrlForBeritaAcara(string $role, string $docKey, int $unitId, int $year, int $month): string
    {
        $ref = $this->beritaAcaraRef($role, $docKey, $unitId, $year, $month);

        return route('signature.verify', [
            'ref' => $ref,
            'token' => $this->tokenForRef($ref, $unitId),
        ]);
    }

    /**
     * @return array{mode: ?string, qr: ?string, image: ?string, verify_url: ?string, position: string, signed_at: ?string}
     */
    public function beritaAcaraMark(
        string $role,
        string $docKey,
        int $unitId,
        int $year,
        int $month,
        string $position,
        ?string $name,
        ?string $fallbackImage = null,
    ): array {
        if (trim((string) $name) === '') {
            return [
                'mode' => null,
                'qr' => null,
                'image' => null,
                'verify_url' => null,
                'position' => $position,
                'signed_at' => null,
            ];
        }

        $url = $this->verifyUrlForBeritaAcara($role, $docKey, $unitId, $year, $month);

        return [
            'mode' => 'qr',
            'qr' => $this->pngDataUri($url),
            'image' => $fallbackImage,
            'verify_url' => $url,
            'position' => $position,
            'signed_at' => null,
        ];
    }

    /**
     * Render a crisp monochrome QR PNG binary with a white center badge carrying public/logo/icon.png.
     */
    public function pngBytes(string $payload): string
    {
        $qr = Encoder::encode($payload, ErrorCorrectionLevel::H(), 'UTF-8');
        $matrix = $qr->getMatrix();
        $modules = $matrix->getWidth();
        $quiet = 2;
        $scale = 6;
        $matrixPx = $modules * $scale;
        $size = ($modules + $quiet * 2) * $scale;

        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, false);

        $white = imagecolorallocate($canvas, 255, 255, 255);
        $black = imagecolorallocate($canvas, 15, 23, 42);
        $border = imagecolorallocate($canvas, 226, 232, 240);

        imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $white);

        $offset = $quiet * $scale;
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = $offset + $x * $scale;
                    $py = $offset + $y * $scale;
                    imagefilledrectangle($canvas, $px, $py, $px + $scale - 1, $py + $scale - 1, $black);
                }
            }
        }

        $this->drawCenterLogo($canvas, $size, $matrixPx, $white, $border);

        ob_start();
        imagepng($canvas, null, 6);
        $bytes = ob_get_clean();
        imagedestroy($canvas);

        return (string) $bytes;
    }

    /**
     * Render a crisp monochrome QR PNG data URI with a white center badge carrying public/logo/icon.png.
     */
    public function pngDataUri(string $payload): string
    {
        if (isset($this->uriCache[$payload])) {
            return $this->uriCache[$payload];
        }

        return $this->uriCache[$payload] = 'data:image/png;base64,'.base64_encode($this->pngBytes($payload));
    }

    private function drawCenterLogo(\GdImage $canvas, int $canvasSize, int $matrixPx, int $white, int $border): void
    {
        $logo = $this->centerLogo();
        if ($logo === null) {
            return;
        }

        // Keep center badge ~21% of matrix width (well under EC-H's 30% tolerance).
        $boxSize = max(24, (int) round($matrixPx * 0.21));
        $boxX = (int) floor(($canvasSize - $boxSize) / 2);
        $boxY = $boxX;

        imagefilledrectangle($canvas, $boxX - 2, $boxY - 2, $boxX + $boxSize + 1, $boxY + $boxSize + 1, $white);
        imagerectangle($canvas, $boxX, $boxY, $boxX + $boxSize - 1, $boxY + $boxSize - 1, $border);

        $innerMax = (int) floor($boxSize * 0.78);
        $srcW = imagesx($logo);
        $srcH = imagesy($logo);
        if ($srcW <= 0 || $srcH <= 0) {
            return;
        }

        $ratio = min($innerMax / $srcW, $innerMax / $srcH);
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));
        $dstX = (int) floor(($canvasSize - $dstW) / 2);
        $dstY = (int) floor(($canvasSize - $dstH) / 2);

        imagecopyresampled($canvas, $logo, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);
    }

    private function centerLogo(): ?\GdImage
    {
        if ($this->cachedLogo !== null) {
            return $this->cachedLogo;
        }

        $path = public_path('logo/icon.png');
        if (! is_file($path)) {
            return null;
        }

        $raw = @imagecreatefrompng($path);
        if ($raw === false) {
            return null;
        }

        // Downsample the 2480x3397 asset once per instance so subsequent QR stamps are instantaneous.
        $srcW = imagesx($raw);
        $srcH = imagesy($raw);
        $maxDim = 128;
        if (max($srcW, $srcH) <= $maxDim) {
            return $this->cachedLogo = $raw;
        }

        $ratio = min($maxDim / $srcW, $maxDim / $srcH);
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));

        $scaled = imagecreatetruecolor($dstW, $dstH);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        $transparent = imagecolorallocatealpha($scaled, 255, 255, 255, 127);
        imagefilledrectangle($scaled, 0, 0, $dstW - 1, $dstH - 1, $transparent);
        imagecopyresampled($scaled, $raw, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($raw);

        return $this->cachedLogo = $scaled;
    }

    public function __destruct()
    {
        if ($this->cachedLogo !== null) {
            imagedestroy($this->cachedLogo);
            $this->cachedLogo = null;
        }
    }
}
