{{-- Pengaduan of pelanggan and how each was answered. A month without rows prints NIHIL. --}}
@include('project-leader.laporan.integritas', [
    'sheet' => 'respon-layanan',
    'counts' => ['Laporan Pengaduan' => null, 'Pengaduan Diproses' => 'diproses', 'Pengaduan Selesai' => 'selesai'],
])
