<?php

use App\Enums\SignatureMode;

return [
    /*
    |--------------------------------------------------------------------------
    | Model Tampilan Tanda Tangan Dokumen
    |--------------------------------------------------------------------------
    | Menentukan bentuk tampilan tanda tangan setelah disetujui/disahkan pada
    | laporan dokumen. Ubah nilainya atau ganti binding SignatureMarkResolver
    | di AppServiceProvider bila suatu saat memakai penyedia tanda tangan lain.
    |
    | Opsi bawaan: 'qr' (barcode QR + logo PLN), 'image' (gambar ttd pegawai),
    | 'text' (teks stempel elektronik saja).
    */
    'signature_mode' => env('REPORT_SIGNATURE_MODE', SignatureMode::Qr->value),

    /*
    |--------------------------------------------------------------------------
    | PDF Laporan Dibuat di Latar Belakang
    |--------------------------------------------------------------------------
    | Laporan unit dengan data banyak butuh lebih lama dari batas tunggu web
    | server (504 Gateway Time-out). Bila aktif, PDF dibuat setelah respons
    | terkirim dan disimpan di storage/app/private/report-pdfs; halaman
    | pratinjau menunggu lalu memuatnya otomatis. Dimatikan saat pengujian.
    */
    'pdf_background' => (bool) env('REPORT_PDF_BACKGROUND', true),
];
