@php
    $signers = $data['signers'] ?? [];
    $manajerPos = (string) ($signers['manajer_title'] ?? 'Manajer');
    $tlPos = (string) ($signers['tl_title'] ?? 'TL. Operasi');
    $manajerMark = $signers['manajer_mark'] ?? [
        'mode' => ! empty($signers['manajer_signature']) ? 'image' : null,
        'image' => $signers['manajer_signature'] ?? null,
        'position' => $manajerPos,
    ];
    $tlMark = $signers['tl_mark'] ?? [
        'mode' => ! empty($signers['tl_signature']) ? 'image' : null,
        'image' => $signers['tl_signature'] ?? null,
        'position' => $tlPos,
    ];
@endphp
<table class="ba-sign" style="width: 100%; margin-top: 24px; border-collapse: collapse;">
    <tr><td></td><td>{{ $data['print_place_date'] ?? '' }}</td></tr>
    <tr>
        <td style="width: 50%; text-align: center; vertical-align: top; padding-top: 6px;">
            <div>Menyetujui,</div>
            <div style="font-weight: bold; margin-top: 2px;">{{ $manajerPos }}</div>
            @include('reports.partials.signature-mark', ['signer' => $manajerMark, 'height' => 58, 'qrSize' => 48])
            <div style="font-weight: bold; text-decoration: underline;">{{ $signers['manajer'] ?? '(………………………)' }}</div>
        </td>
        <td style="width: 50%; text-align: center; vertical-align: top; padding-top: 6px;">
            <div>Membuat,</div>
            <div style="font-weight: bold; margin-top: 2px;">{{ $tlPos }}</div>
            @include('reports.partials.signature-mark', ['signer' => $tlMark, 'height' => 58, 'qrSize' => 48])
            <div style="font-weight: bold; text-decoration: underline;">{{ $signers['tl_operasi'] ?? '(………………………)' }}</div>
        </td>
    </tr>
</table>
