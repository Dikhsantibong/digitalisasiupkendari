{{-- Gratifikasi, KKN, konflik kepentingan, pungutan liar, kriminal, psikotropika & alkohol. A month without rows prints NIHIL. --}}
@include('project-leader.laporan.integritas', [
    'sheet' => 'gratifikasi',
    'counts' => ['Laporan Konflik Kepentingan' => null, 'Konflik Kepentingan Diproses' => 'diproses', 'Konflik Kepentingan Selesai' => 'selesai'],
])
