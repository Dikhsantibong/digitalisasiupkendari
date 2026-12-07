<table id="ttd-pengusahaan" class="sign-table">
    <tr>
        @foreach ([['Disetujui Oleh:', 'tl'], ['Dibuat Oleh:', 'staf']] as [$role, $key])
            @php($signer = $signatories[$key] ?? [])
            <td style="width: 50%;">
                <div class="sign-role">{{ $role }}</div>
                <div class="sign-position">{{ $signer['position'] ?? '' }}</div>
                @include('reports.partials.signature-mark', ['signer' => $signer, 'height' => 64, 'qrSize' => 50])
                <div class="sign-name">{{ ($signer['name'] ?? '') ?: '(...................................)' }}</div>
            </td>
        @endforeach
    </tr>
    <tr>
        @php($manager = $signatories['manager'] ?? [])
        <td colspan="2" style="width: 100%; padding-top: 22px;">
            <div class="sign-role">Mengetahui:</div>
            <div class="sign-position">{{ $manager['position'] ?? '' }}</div>
            @include('reports.partials.signature-mark', ['signer' => $manager, 'height' => 64, 'qrSize' => 50])
            <div class="sign-name">{{ ($manager['name'] ?? '') ?: '(...................................)' }}</div>
        </td>
    </tr>
</table>
