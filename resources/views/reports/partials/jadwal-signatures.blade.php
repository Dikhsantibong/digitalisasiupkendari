@php
    /**
     * Tanda tangan halaman jadwal (user, 2026-12-16): Project Leader "Disetujui
     * Oleh" di kiri, Koordinator divisi "Disusun Oleh" di kanan — nama pemegang
     * jabatan di unit (Data Pegawai), garis titik bila belum ada. Jabatan
     * Koordinator dicetak "Officer" (user, 2026-12-28, EmployeePosition::signerText).
     *
     * @var \App\Models\Unit|null $unit
     * @var string $division  pemeliharaan | operasi | k3 | pdm | logistik
     */
    $jadwalSignatories = app(\App\Services\Reports\ReportSignatories::class);
    $jadwalUnit = ($unit ?? null) instanceof \App\Models\Unit ? $unit : null;
    $jadwalWfModule = match ($division ?? '') {
        'pemeliharaan' => \App\Enums\ReportModule::Har,
        'pdm' => \App\Enums\ReportModule::Pdm,
        default => null,
    };
    $jadwalWfMarks = $jadwalWfModule !== null && $jadwalUnit !== null && isset($month, $year)
        ? app(\App\Services\Reports\FormulirSignatureService::class)->workflowMarks($jadwalWfModule, $jadwalUnit, (int) $month, (int) $year)
        : [];
    $jadwalSigners = [];
    foreach ([
        ['caption' => 'Disetujui Oleh', 'position' => \App\Enums\EmployeePosition::ProjectLeader, 'wf_role' => 'project-leader'],
        ['caption' => 'Disusun Oleh', 'position' => \App\Enums\EmployeePosition::koordinatorFor($division), 'wf_role' => 'koordinator'],
    ] as $jadwalSigner) {
        $jadwalHolder = $jadwalUnit ? $jadwalSignatories->holder($jadwalUnit, $jadwalSigner['position']) : null;
        $jadwalSigners[] = [
            'caption' => $jadwalSigner['caption'],
            'wf_role' => $jadwalSigner['wf_role'],
            'position' => \App\Enums\EmployeePosition::signerText($jadwalUnit ? $jadwalSignatories->positionLabel($jadwalUnit, $jadwalSigner['position']) : $jadwalSigner['position']->value),
            'name' => $jadwalHolder?->name,
        ];
    }
@endphp
<table class="jadwal-ttd" style="width:100%; margin-top:18px; border-collapse:collapse; page-break-inside:avoid; font-size:9pt;">
    <tr>
        @foreach ($jadwalSigners as $jadwalSigner)
            <td style="width:50%; text-align:center; vertical-align:top; border:none; padding:0 10px;">
                <div style="font-weight:bold; text-transform:uppercase;">{{ $jadwalSigner['caption'] }}</div>
                <div style="font-weight:bold; margin-top:2px;">{{ $jadwalSigner['position'] }}</div>
                @if($jadwalWfModule !== null)
                    @include('reports.partials.workflow-signature-slot', ['role' => $jadwalSigner['wf_role'], 'mark' => $jadwalWfMarks[$jadwalSigner['wf_role']] ?? [], 'height' => 56, 'qrSize' => 48])
                @else
                    <div style="height:56px;">&nbsp;</div>
                @endif
                <div style="font-weight:bold; text-decoration:underline;">{{ $jadwalSigner['name'] ? strtoupper($jadwalSigner['name']) : '(...................................)' }}</div>
            </td>
        @endforeach
    </tr>
</table>
