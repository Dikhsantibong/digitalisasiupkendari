<?php

namespace App\Services\Reports;

use App\Models\DocumentAuditSnapshot;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Generates compact, high-contrast QR PNG stamps and HMAC-signed verification
 * URLs for corner audit barcodes printed on every report and form PDF.
 */
class DocumentAuditQrService
{
    /** @var array<string, string> */
    private array $pngCache = [];

    public function tokenFor(string $code, string $documentHash): string
    {
        return substr(hash_hmac('sha256', "doc-audit:{$code}:{$documentHash}", (string) config('app.key')), 0, 16);
    }

    public function verifyToken(DocumentAuditSnapshot $snapshot, string $token): bool
    {
        return hash_equals($this->tokenFor($snapshot->code, $snapshot->document_hash), strtolower($token));
    }

    public function verifyUrl(DocumentAuditSnapshot $snapshot): string
    {
        return route('document.audit.verify', [
            'code' => $snapshot->code,
            'token' => $this->tokenFor($snapshot->code, $snapshot->document_hash),
        ]);
    }

    public function qrPngBytes(string $payload): string
    {
        if (isset($this->pngCache[$payload])) {
            return $this->pngCache[$payload];
        }

        $qr = Encoder::encode($payload, ErrorCorrectionLevel::M(), 'UTF-8');
        $matrix = $qr->getMatrix();
        $modules = $matrix->getWidth();
        $quiet = 2;
        $scale = 5;
        $size = ($modules + $quiet * 2) * $scale;

        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, false);

        $white = imagecolorallocate($canvas, 255, 255, 255);
        $black = imagecolorallocate($canvas, 15, 23, 42);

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

        ob_start();
        imagepng($canvas, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);

        return $this->pngCache[$payload] = $bytes;
    }
}
