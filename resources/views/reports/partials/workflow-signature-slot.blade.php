@php
    /**
     * Flat (no nested <div>) signature slot for formulirs, Job Cards, Daily
     * Meetings, IK, and jadwal sheets. Renders ONLY a verifiable QR barcode
     * when signed (auto-signed for the creator, workflow-synced for approval
     * roles) — never master-profile Employee::signature_path images.
     *
     * @var string $role  creator | koordinator | project-leader | tl | manager
     * @var array{qr?: ?string, verify_url?: ?string, position?: ?string} $mark
     * @var int $height
     * @var int $qrSize
     */
    $role = $role ?? 'creator';
    $mark = $mark ?? [];
    $height = (int) ($height ?? 48);
    $qrSize = (int) ($qrSize ?? 42);
    $qrPad = max(1, (int) floor(($height - $qrSize) / 2));
    $slotClass = $role === 'creator'
        ? 'wf-sig-creator'
        : "wf-sig-slot wf-sig-role-{$role} wf-sig-h-{$height} wf-sig-q-{$qrSize}";
    $alt = 'QR Verifikasi '.($mark['position'] ?? strtoupper($role));
@endphp
<div class="{{ $slotClass }}" style="height:{{ $height }}px; margin:2px 0; text-align:center; line-height:1;">@if(!empty($mark['qr']))<span style="display:inline-block; padding:{{ $qrPad }}px 0; line-height:1;">@if(!empty($mark['verify_url']))<a href="{{ $mark['verify_url'] }}" target="_blank" rel="noopener" style="display:inline-block; line-height:1; text-decoration:none; border:none;"><img src="{{ $mark['qr'] }}" alt="{{ $alt }}" width="{{ $qrSize }}" height="{{ $qrSize }}" style="width:{{ $qrSize }}px; height:{{ $qrSize }}px; display:block; border:none;"></a>@else<img src="{{ $mark['qr'] }}" alt="{{ $alt }}" width="{{ $qrSize }}" height="{{ $qrSize }}" style="width:{{ $qrSize }}px; height:{{ $qrSize }}px; display:inline-block; border:none;">@endif</span>@else<span style="display:inline-block; height:{{ $height }}px; line-height:{{ $height }}px;">&nbsp;</span>@endif</div>
