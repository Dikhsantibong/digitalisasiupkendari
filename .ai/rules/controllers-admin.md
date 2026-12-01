---
paths:
  - 'app/Services/Master/**, app/Http/Controllers/Admin/MasterImportController.php'
---

# Controllers Admin

## Import master tidak boleh menghapus pegawai/tangki/pelumas
employees, fuel_tanks, lubricant_types dirujuk FK CASCADE oleh riwayat (employee_presences, work_schedule_entries, attendance_requests, physical_stock_takes, lubricant_receipts, machine_lubricant_type). Menghapus master = menghapus riwayat absensi/jadwal/opname. Mode `replace` di UnitMasterImportService memperbarui/menambah lalu menonaktifkan (is_active=false) baris yang tidak ada di Excel; jangan kembali ke delete(). Halaman admin memakai bingkai `flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6`.
