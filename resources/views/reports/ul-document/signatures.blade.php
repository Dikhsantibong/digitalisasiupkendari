@php
    /**
     * Signature block of a Laporan UL (id ul-ttd, refreshed inside a saved
     * document):
     *   - 3 signers (Logistik & K3L): Row 1 Left = Disetujui Oleh (TL) · Right = Dibuat Oleh (Admin UL); Row 2 Center = Mengetahui (Manager UL).
     *   - 2 signers (Pengusahaan Pembangkit): Row 1 Left = blank · Right = Dibuat Oleh (TL Operasi); Row 2 Center = Mengetahui (Manager UL).
     *
     * @var list<array{caption: string, position: string, name: string, signed_at: string|null}> $signers
     */
    $count = count($signers);
@endphp
<table id="ul-ttd" class="ul-ttd">
    @if ($count === 3)
        @php
            $topRow = [
                ['caption' => 'Disetujui Oleh,', 'signer' => $signers[1]],
                ['caption' => 'Dibuat Oleh,', 'signer' => $signers[0]],
            ];
            $bottomSigner = $signers[2];
        @endphp
        <tr>
            @foreach ($topRow as $cell)
                <td style="width: 50%;">
                    <div class="ul-ttd-caption">{{ $cell['caption'] }}</div>
                    <div class="ul-ttd-position">{{ $cell['signer']['position'] }}</div>
                    <div class="ul-ttd-mark">
                        @if ($cell['signer']['signed_at'])
                            <span>Ditandatangani secara elektronik<br>{{ $cell['signer']['signed_at'] }}</span>
                        @else
                            &nbsp;
                        @endif
                    </div>
                    <div class="ul-ttd-name">{{ $cell['signer']['name'] !== '' ? $cell['signer']['name'] : '....................................' }}</div>
                </td>
            @endforeach
        </tr>
        <tr>
            <td colspan="2" style="width: 100%; padding-top: 20px;">
                <div class="ul-ttd-caption">Mengetahui,</div>
                <div class="ul-ttd-position">{{ $bottomSigner['position'] }}</div>
                <div class="ul-ttd-mark">
                    @if ($bottomSigner['signed_at'])
                        <span>Ditandatangani secara elektronik<br>{{ $bottomSigner['signed_at'] }}</span>
                    @else
                        &nbsp;
                    @endif
                </div>
                <div class="ul-ttd-name">{{ $bottomSigner['name'] !== '' ? $bottomSigner['name'] : '....................................' }}</div>
            </td>
        </tr>
    @elseif ($count === 2)
        <tr>
            <td style="width: 50%;">&nbsp;</td>
            <td style="width: 50%;">
                <div class="ul-ttd-caption">Dibuat Oleh,</div>
                <div class="ul-ttd-position">{{ $signers[0]['position'] }}</div>
                <div class="ul-ttd-mark">
                    @if ($signers[0]['signed_at'])
                        <span>Ditandatangani secara elektronik<br>{{ $signers[0]['signed_at'] }}</span>
                    @else
                        &nbsp;
                    @endif
                </div>
                <div class="ul-ttd-name">{{ $signers[0]['name'] !== '' ? $signers[0]['name'] : '....................................' }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="2" style="width: 100%; padding-top: 20px;">
                <div class="ul-ttd-caption">Mengetahui,</div>
                <div class="ul-ttd-position">{{ $signers[1]['position'] }}</div>
                <div class="ul-ttd-mark">
                    @if ($signers[1]['signed_at'])
                        <span>Ditandatangani secara elektronik<br>{{ $signers[1]['signed_at'] }}</span>
                    @else
                        &nbsp;
                    @endif
                </div>
                <div class="ul-ttd-name">{{ $signers[1]['name'] !== '' ? $signers[1]['name'] : '....................................' }}</div>
            </td>
        </tr>
    @else
        <tr>
            @foreach ($signers as $signer)
                <td style="width: {{ round(100 / max(1, $count), 2) }}%;">
                    <div class="ul-ttd-caption">{{ $signer['caption'] }},</div>
                    <div class="ul-ttd-position">{{ $signer['position'] }}</div>
                    <div class="ul-ttd-mark">
                        @if ($signer['signed_at'])
                            <span>Ditandatangani secara elektronik<br>{{ $signer['signed_at'] }}</span>
                        @else
                            &nbsp;
                        @endif
                    </div>
                    <div class="ul-ttd-name">{{ $signer['name'] !== '' ? $signer['name'] : '....................................' }}</div>
                </td>
            @endforeach
        </tr>
    @endif
</table>
