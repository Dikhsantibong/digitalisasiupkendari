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

    /*
    |--------------------------------------------------------------------------
    | Render PDF Per Bagian: Cache & Paralel
    |--------------------------------------------------------------------------
    | Setiap bagian laporan dirender sebagai dokumen dompdf sendiri dan disimpan
    | menurut isinya (pdf_part_cache), sehingga perubahan data satu poin hanya
    | merender ulang poin itu. Bagian yang belum ada dirender bersamaan oleh
    | beberapa proses `php artisan reports:render-pdf-parts` (pdf_workers, proses
    | utama termasuk: 'auto' = menurut banyaknya kerja, maks. jumlah CPU dan 4;
    | angka = tepat sejumlah itu; 1 = tanpa paralel). pdf_php_binary
    | diisi bila PHP CLI server tidak ditemukan otomatis (mis. /usr/bin/php8.4).
    */
    'pdf_workers' => env('REPORT_PDF_WORKERS', 'auto'),

    'pdf_part_cache' => env('REPORT_PDF_PART_CACHE', true) ? storage_path('app/private/report-pdf-parts') : null,

    'pdf_php_binary' => env('REPORT_PDF_PHP_BINARY'),

    /*
    | Foto unggahan (eviden, Patrol Check, 5S5R) dimasukkan ke PDF sebagai salinan
    | kecil (maks. 800 px) yang disimpan di sini dan dipakai ulang (App\Support\PdfPhoto).
    */
    'pdf_photo_cache' => storage_path('app/pdf-assets/photos'),

    /*
    | Huruf DejaVu yang sudah diperkecil ke huruf & simbol laporan, dibuat sekali lalu
    | dipakai semua PDF laporan (App\Support\PdfFonts). Aman dihapus: dibuat ulang sendiri.
    */
    'pdf_font_cache' => storage_path('app/pdf-assets/fonts'),

    // PDF dibuat di proses `php artisan reports:render-pdf` tersendiri (bebas batas waktu PHP-FPM/nginx).
    'pdf_detached' => (bool) env('REPORT_PDF_DETACHED', true),
];
