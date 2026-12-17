@php
    /**
     * A signature block of a Laporan Pembangkit (Lembar Pengesahan or the
     * in-report block), built by ReportWorkflowService::signatureBlocks().
     * One flat table with a fixed id — no nested tables — so the block can be
     * found and refreshed inside a saved, edited document cleanly.
     *
     * For `#ttd-pengesahan` with 3 signers ([0 => Koordinator, 1 => Team Leader,
     * 2 => Manager UL]), renders the official 2-row pyramid layout:
     *   Row 1: Left = DISETUJUI OLEH (Team Leader) · Right = DIBUAT OLEH (Koordinator)
     *   Row 2: Center = MENGETAHUI (Manager UL)
     *
     * Laporan Project (user, 2026-12-16), `#ttd-pengesahan` with 4 signers
     * ([0 => Koordinator, 1 => Project Leader, 2 => Team Leader, 3 => Manager UL]):
     *   Row 1: Left = DISETUJUI OLEH (Project Leader) · Right = DISUSUN OLEH (Koordinator)
     *   Row 2: Left = MENGETAHUI (Manager UL) · Right = MENGETAHUI (Team Leader)
     *
     * 2-signer `#ttd-pengesahan` (Laporan Pengusahaan, [0 => Team Leader, 1 => Manager UL]):
     *   Row 1: Left = MENGESAHKAN (Manager UL) · Right = MENYETUJUI (Team Leader)
     *
     * @var string $id  ttd-pengesahan | ttd-laporan
     * @var list<array{caption: string, position: string, name: ?string, mode?: ?string, qr?: ?string, image?: ?string, verify_url?: ?string, signed_at?: ?string}> $signers
     */
    $isPyramidPengesahan = $id === 'ttd-pengesahan' && count($signers) === 3;
    $isProjectPengesahan = $id === 'ttd-pengesahan' && count($signers) === 4;
    $rowSigners = ($id === 'ttd-pengesahan' && count($signers) === 2) ? [$signers[1], $signers[0]] : $signers;
    $width = count($rowSigners) > 0 ? round(100 / count($rowSigners), 2) : 100;
@endphp
<table id="{{ $id }}" class="rpt-ttd" style="width:100%; border-collapse:collapse; margin-top:18px; font-family:'DejaVu Sans', Arial, sans-serif; font-size:10.5pt; color:#000; page-break-inside:avoid;">
    @if ($isProjectPengesahan)
        @foreach ([[$signers[1], $signers[0]], [$signers[3], $signers[2]]] as $rowIndex => $pair)
            <tr>
                @foreach ($pair as $signer)
                    <td style="width:50%; text-align:center; vertical-align:top; padding:{{ $rowIndex === 0 ? '0' : '22px' }} 10px 0; border:none;">
                        <div style="font-weight:bold; text-transform:uppercase;">{{ $signer['caption'] }}</div>
                        <div style="font-weight:bold; margin-top:2px;">{{ $signer['position'] }}</div>
                        @include('reports.partials.signature-mark', ['signer' => $signer])
                        <div style="font-weight:bold; text-decoration:underline;">{{ $signer['name'] ? strtoupper($signer['name']) : '(...................................)' }}</div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    @elseif ($isPyramidPengesahan)
        @php
            $topRow = [
                ['caption' => 'DISETUJUI OLEH', 'signer' => $signers[1]],
                ['caption' => 'DIBUAT OLEH', 'signer' => $signers[0]],
            ];
            $bottomSigner = $signers[2];
        @endphp
        <tr>
            @foreach ($topRow as $cell)
                <td style="width:50%; text-align:center; vertical-align:top; padding:0 10px; border:none;">
                    <div style="font-weight:bold; text-transform:uppercase;">{{ $cell['caption'] }}</div>
                    <div style="font-weight:bold; margin-top:2px;">{{ $cell['signer']['position'] }}</div>
                    @include('reports.partials.signature-mark', ['signer' => $cell['signer']])
                    <div style="font-weight:bold; text-decoration:underline;">{{ $cell['signer']['name'] ? strtoupper($cell['signer']['name']) : '(...................................)' }}</div>
                </td>
            @endforeach
        </tr>
        <tr>
            <td colspan="2" style="width:100%; text-align:center; vertical-align:top; padding:22px 10px 0; border:none;">
                <div style="font-weight:bold; text-transform:uppercase;">MENGETAHUI</div>
                <div style="font-weight:bold; margin-top:2px;">{{ $bottomSigner['position'] }}</div>
                @include('reports.partials.signature-mark', ['signer' => $bottomSigner])
                <div style="font-weight:bold; text-decoration:underline;">{{ $bottomSigner['name'] ? strtoupper($bottomSigner['name']) : '(...................................)' }}</div>
            </td>
        </tr>
    @else
        <tr>
            @foreach ($rowSigners as $signer)
                <td style="width:{{ $width }}%; text-align:center; vertical-align:top; padding:0 6px; border:none;">
                    <div style="font-weight:bold; text-transform:uppercase;">{{ $signer['caption'] }}</div>
                    <div style="font-weight:bold; margin-top:2px;">{{ $signer['position'] }}</div>
                    @include('reports.partials.signature-mark', ['signer' => $signer])
                    <div style="font-weight:bold; text-decoration:underline;">{{ $signer['name'] ? strtoupper($signer['name']) : '(...................................)' }}</div>
                </td>
            @endforeach
        </tr>
    @endif
</table>
