{{--
    The Logistik input "Laporan Input Data Aplikasi Pembangkit": the sheet every
    bagian prints (user, 2027-01-02), with the signatures of the Logistik sheets.
--}}
@include('reports.input-aplikasi-pdf', [
    'title' => $sheet['title'],
    'kop' => $sheet['kop'],
    'division' => 'logistik',
    'monthName' => \App\Support\Indonesian::monthName($month),
    'daysInMonth' => count($columns),
    'rows' => array_map(fn (array $row): array => [
        'nama' => $row['nama'],
        'days' => array_keys(array_filter((array) $row['days'], fn (string $code): bool => $code === 'D')),
        ...$row['summary'],
    ], $rows),
])
