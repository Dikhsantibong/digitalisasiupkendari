# PRD — Digitalisasi Unit Pembangkitan Kendari

**Management Pelaporan Pembangkit · PLN UP Kendari**

| | |
|---|---|
| Versi | 1.0 |
| Tanggal | 4 November 2026 |
| Status | Berlaku — satu-satunya dokumen alur & kebutuhan aplikasi |
| Menggantikan | `concept.md`, `modul-operasi.md`, `modul-operasi-addendum-absensi.md`, `modul-operasi-addendum-logsheet-operator.md`, `modul-har.md`, `modul-k3.md`, `modul-logistik-gudang.md`, `modul-pdm-maturity-level.md`, `prompt-implementasi-{operasi,har,k3,absensi,logsheet-operator}.md` |
| Dokumen pendamping | `design.md` (design system UI), `.ai/rules/**` (aturan teknis per folder), `CLAUDE.md` (konvensi pengembangan) |

> **Aturan pemeliharaan dokumen.** Setiap perubahan alur, role, permission, menu,
> atau modul **wajib** direfleksikan di PRD ini pada bagian yang relevan (dan di
> §16 Riwayat Keputusan bila berupa keputusan user). Jangan membuat lagi file
> `modul-*.md` / `prompt-implementasi-*.md` terpisah.

---

## Daftar Isi

1. [Ringkasan Produk](#1-ringkasan-produk)
2. [Prinsip Produk & Arsitektur](#2-prinsip-produk--arsitektur)
3. [Ruang Lingkup](#3-ruang-lingkup)
4. [Struktur Organisasi & Unit](#4-struktur-organisasi--unit)
5. [Pengguna, Role & Hak Akses](#5-pengguna-role--hak-akses)
6. [Navigasi Aplikasi](#6-navigasi-aplikasi)
7. [Kebutuhan Fungsional — Umum & Administrasi](#7-kebutuhan-fungsional--umum--administrasi)
8. [Kebutuhan Fungsional — Modul Kerja](#8-kebutuhan-fungsional--modul-kerja)
9. [Laporan & Alur Pengesahan](#9-laporan--alur-pengesahan)
10. [Aturan Bisnis & Kalkulasi](#10-aturan-bisnis--kalkulasi)
11. [Dokumen, Cetak & Ekspor](#11-dokumen-cetak--ekspor)
12. [Kebutuhan Non-Fungsional](#12-kebutuhan-non-fungsional)
13. [Model Data Inti](#13-model-data-inti)
14. [Integrasi & Fase Lanjut](#14-integrasi--fase-lanjut)
15. [Isu Terbuka](#15-isu-terbuka)
16. [Riwayat Keputusan](#16-riwayat-keputusan)
17. [Standar Teknis](#17-standar-teknis)

---

## 1. Ringkasan Produk

### 1.1 Latar belakang

Pelaporan kinerja unit pembangkit di wilayah Sulawesi Tenggara di bawah **PLN UP
Kendari** selama ini dikerjakan dengan puluhan workbook Excel per unit per bulan
(laporan operasi, pemeliharaan/HAR, K3 & keamanan, logistik & gudang, PdM),
logsheet kertas operator, dan berita acara yang diketik ulang. Akibatnya:

- angka dihitung manual berulang kali (kWh, SFC, jam operasi, persediaan BBM),
  rawan selisih antar-sheet;
- format laporan tiap unit tidak seragam dan sulit dikonsolidasi oleh UL/UP;
- tidak ada jejak siapa mengisi apa dan kapan, serta tidak ada alur pengesahan
  yang tercatat;
- pemantauan kelengkapan input dan status laporan lintas unit dilakukan manual.

### 1.2 Tujuan

1. Mendigitalkan seluruh input lapangan dan kantor unit pembangkit ke satu
   aplikasi web multi-unit, dengan tampilan **"terasa seperti Excel"** di desktop
   dan form ringkas di HP untuk petugas lapangan.
2. **Menghitung otomatis** semua angka turunan (rekap, SFC, jam, persediaan,
   kinerja termal) dari satu sumber rumus, bukan diketik ulang.
3. Menghasilkan **laporan bulanan resmi per divisi** (PDF & Excel) sekali klik,
   lengkap dengan kop, No. Dokumen ISO, dan lembar pengesahan.
4. Menyediakan **alur verifikasi & pengesahan digital** (Koordinator → Team
   Leader → Manager UL) dengan tanda tangan dan jejak audit.
5. Memberi kantor induk UP Kendari dan Manager UL **pemantauan real-time**:
   kelengkapan input, status laporan, dan data seluruh unit.

### 1.3 Pengguna utama

| Kelompok | Contoh | Kebutuhan utama |
|---|---|---|
| Petugas lapangan | Operator, Leader Shift, Harmes, Harlist | Absen, isi logsheet/mutasi/patrol dari HP dengan cepat |
| Kantor unit — Akses 1 (Laporan Project) | Koordinator & Office Operasi/Pemeliharaan/K3, Project Leader | Jadwal, input, formulir, susun Laporan Pembangkit |
| Kantor unit — Akses 2 (Pengusahaan) | Team Leader & Staf Operasi/Pemeliharaan/K3 | Input & Laporan Pengusahaan, menyetujui Laporan Pembangkit |
| Logistik & PdM | Koordinator/Office Logistik, Koordinator/PIC PdM | Jadwal, input & laporan divisi |
| Pimpinan UL | Manager UL | Pantau unit di UL-nya, mengesahkan laporan, kelola master mesin/pegawai |
| Kantor induk | Manager UP, TL/Asman Operasi/Pemeliharaan/K3 UP | Pantau seluruh unit (hanya melihat) |
| Pengelola sistem | Super Admin | Akses, master data, pemantauan aktivitas |

### 1.4 Indikator keberhasilan

- 100% input bulanan unit tercatat di aplikasi (terukur di Monitoring →
  Kelengkapan Input).
- Laporan Pembangkit tiap divisi terbit (status **Final**) paling lambat awal
  bulan berikutnya; laporan "macet" (≥ 3 hari di satu tahap) terpantau.
- Tidak ada angka rekap yang diketik manual bila sumbernya tersedia di aplikasi.
- Persentase kehadiran operator dihitung dari presensi berbasis lokasi, bukan
  dari isian jadwal.

---

## 2. Prinsip Produk & Arsitektur

Prinsip pembangunan: **Modular → Scalable → Auditable → Terkontrol.**

1. **Satu sheet Excel = satu menu.** Struktur workbook sumber menjadi blueprint
   navigasi; pengguna mengenali halamannya.
2. **Multi-unit.** Semua data transaksi & master turunan ber-`unit_id`; user
   hanya melihat unit dalam cakupannya.
3. **Master dipakai ulang, tidak dibuat ulang.** Unit (`units`), Unit Layanan
   (`service_units`), Mesin (`machines`), dan Pegawai (`employees`) adalah master
   bersama semua modul.
4. **Permission-driven, bukan role-driven.** Kode tidak pernah memeriksa nama
   role; otorisasi selalu lewat permission/policy. Role baru cukup dibuat lewat
   data (menu Role & Akses), tanpa ubah kode.
5. **Scope terpusat.** Perhitungan unit yang boleh diakses user hanya di
   `App\Services\AccessControl`, diterapkan lewat scope `visibleTo($user)`.
6. **Katalog deklaratif.** Permission di `App\Enums\PermissionName`, default
   role di `App\Enums\RoleName::defaultPermissions()`; modul baru = tambah case
   + mapping + jalankan `RolePermissionSeeder` (tanpa migrasi).
7. **Angka dihitung, bukan diketik.** Rumus hanya di service kalkulasi
   (mis. `OperasiCalculator`, `*Sheet`), dipakai bersama oleh halaman, PDF,
   Excel, dan laporan. Yang disimpan hanya input dan **koreksi** pengguna.
8. **Registry, bukan controller per laporan.** Laporan, master data, form
   generik, dan sheet jadwal didaftarkan lewat definisi (registry) dan dirender
   oleh satu controller generik.
9. **Satu view PDF per tabel.** Setiap halaman jadwal/input menyediakan
   `pdfView()`; laporan bulanan menyisipkan view itu sehingga isi laporan selalu
   sama persis dengan halaman input.
10. **Semua mutasi tercatat** di `activity_logs` (siapa, apa, objek, kapan, IP).
11. **Setiap modul bertes.** Feature test menutup happy path, failure path, dan
    pembatasan akses.
12. **Nomor dokumen tetap.** No. Dokumen ISO dan nomor surat BA tidak
    auto-increment; nilainya tetap per jenis dokumen dan dapat diedit.

---

## 3. Ruang Lingkup

### 3.1 Dalam lingkup (sudah berjalan)

| Area | Isi |
|---|---|
| Fondasi | Master UL & unit, mesin, pegawai; role, permission, penugasan; log aktivitas; impersonasi; notifikasi |
| Operator | Presensi berbasis lokasi, Jadwal Shift, Pengajuan (izin/sakit/cuti/tukar shift), Logsheet Mesin, Start Stop Engine, Lembar Mutasi, Resume Statistik |
| Operasi | Akses 1 (Project): Jadwal, Input Laporan Project (termasuk IK), Laporan Project Operasi · Akses 2: Input Laporan Operasi (BBM, Pelumas, kWh, Rekap, Jam), Berita Acara, TUG 9, Laporan Operasi |
| Pemeliharaan (HAR) | Akses 1 (Project): Jadwal, Input Laporan Project (termasuk IK), Formulir Laporan Project, Laporan Project Pemeliharaan · Akses 2: WO/SR, Rencana & Realisasi, Laporan Kegiatan, 13 formulir teknis, Laporan Pemeliharaan |
| K3 & Keamanan | Akses 1 (Project): Jadwal, Input Laporan Project (termasuk Dokumen IK), Formulir Laporan Project, Monitoring, Laporan Project K3 · Akses 2: 19 input + 3 formulir divisi, Laporan K3 & KAM |
| Logistik & Gudang | Jadwal (9), Input (11, termasuk IK), Laporan Logistik & Gudang |
| PdM & Maturity Level | Jadwal (4), Input (12, termasuk IK), Laporan PdM & Maturity Level |
| Fuel Facility (baru 2026-12-02) | Menu **Input Project** per unit & periode; **Input Penerimaan BBM** (Via Mobil Transportir, Via Kapal Pengangkut BBM, dan **Rekap Penerimaan BBM otomatis** lengkap dengan TTD Barcode Petugas Penerima, PDF A4, Excel) sudah berjalan; halaman input lainnya menyusul (§8.15) |
| Pemantauan | Dashboard, Monitoring (Ringkasan, Kelengkapan Input, Verifikasi Laporan), Portal Pemantauan UP Kendari |
| Laporan | Editor dokumen (Teks/Excel/Pratinjau PDF), alur pengesahan, delegasi penanda tangan, Resume Bulanan per modul (§8.11), editor IK visual dengan Pratinjau PDF (§9.2) |
| SLA | Menu SLA per divisi (Operasi, Pemeliharaan, Logistik, PdM, K3L, Project Leader) + Laporan SLA Gabungan; per divisi sementara hanya Super Admin (§8.12) |
| Laporan UL | Laporan Pengusahaan Pembangkit, Laporan Logistik, Laporan K3L dari seluruh unit di bawah UL + PPT rutin bulanan; Admin UL & Super Admin (§8.13) |

### 3.2 Dalam lingkup — belum selesai

- **Log Sheet PdM** — kartu "Segera Hadir".
- Ekspor rekap bulanan (PDF) untuk **Opname BBM / Pelumas / kWh**; input harian,
  PDF/Excel harian dan tabel bulanan di layar sudah berjalan (§8.1).

### 3.3 Di luar lingkup saat ini (fase lanjut)

- Integrasi langsung ke **WPC PLN** (Work Planning & Control) untuk WO/SR.
- Penarikan otomatis logsheet operator ke data harian Operasi (`LogsheetAggregator`).
- Modul **Project** dan **Laporan Unit/Project** generik (permission sudah ada,
  UI belum).
- Laporan resmi PLN sheet bernomor 1–14 (EXSUM … REALPROD) dari workbook Operasi.
- Master data Logistik dan asesmen Maturity Level PdM.

---

## 4. Struktur Organisasi & Unit

```text
PLN UP Kendari (kantor induk)
 ├── Unit UP Kendari (kode UP-KENDARI, tipe UP — tanpa mesin; 2026-12-21)
 ├── UL PLTD Poasia
 │    ├── PLTD Poasia
 │    └── PLTD Poasia Containerized
 ├── UL PLTD Bau-Bau
 │    ├── PLTD Bau-Bau        ├── PLTM Rongi
 │    ├── PLTD Wangi-Wangi    ├── PLTM Winning
 │    ├── PLTD Raha           ├── PLTU Baruta
 │    ├── PLTD Ereke          └── PLTMG Bau-Bau
 ├── UL PLTD Kolaka
 │    ├── PLTD Kolaka         ├── PLTM Mikuasi
 │    ├── PLTG Kolaka         └── PLTD Lanipa-Nipa
 │    └── PLTM Sabilambo
 └── (belum dipetakan ke UL — dikelola langsung UP Kendari)
      PLTU Moramo, PLTMG Kendari, PLTD Wua-Wua, PLTD Langara,
      PLTM Langara, PLTD Pasarwajo, PLTD Ladumpi
```

| Istilah bisnis | Entitas | Tabel |
|---|---|---|
| Unit Layanan (UL) | `ServiceUnit` | `service_units` |
| Unit Pembangkit | `Unit` | `units` (`service_unit_id` nullable) |
| Mesin | `Machine` | `machines` |
| Pegawai | `Employee` | `employees` |

- **Tipe unit:** PLTU, PLTD, PLTG, PLTM, PLTMG, dan **UP** (Unit Pelaksana /
  kantor induk, tanpa mesin pembangkit).
- **Unit UP Kendari** (`UP-KENDARI`, tipe UP, 2026-12-21): unit kantor induk
  **tanpa mesin**, tanpa UL. Nantinya mengelola data & laporan dari berbagai
  unit, punya jadwal & inputan sendiri untuk dijadikan satu laporan dengan
  format tersendiri (**berjalan sejak 2026-12-24**, §8.16). Pegawainya **non-shift** (dipindahkan oleh
  admin dari unit lain) dengan role **Pegawai UP Kendari** atau role sesuai jabatannya (tabel di bawah): Absensi, Pengajuan Absensi (cuti,
  sakit, izin, dll.), Resume Saya, serta **hanya menu timnya sendiri** (2026-12-29, tabel di bawah).
- **Struktur unit UP Kendari** (2026-12-23; enum `UpKendariPosition`, disimpan di
  jabatan Master Pegawai). Sejak 2026-12-28 tiap jabatan punya role sendiri (`UpKendariPosition::role()`),
  sehingga filter Role di menu Pengguna dan filter Jabatan di Data Pegawai memisahkannya. Sejak 2026-12-29
  menu UP Kendari terbagi per tim dan tiap role hanya membuka menunya sendiri (§8.16).
  | Tim | Jabatan = nama role | Role | Menu | Pemegang |
  |---|---|---|---|---|
  | Project | Project Koordinator | `project_koordinator_up` | Koordinator Project | Drajat Fadillah |
  | Project | Admin Project | `admin_project_up` | Administrasi (menyusul) | Annisa Putri Amalia (Nisa) |
  | Tim CBM PDM | Koordinator Tim CBM PDM | `koordinator_cbm_pdm_up` | Tim CBM PDM | Ikbal Patappoi |
  | Tim CBM PDM | Officer CBM PDM | `officer_cbm_pdm_up` | Tim CBM PDM | Triono, Rahma Yulia Umar, Agung Saputra, Lathifah Zahrani Madjid |
- **Kontrak unit:** 11 KIT atau 6 KIT (diatur di Master Unit).
- **Hak Akses Unit** (Master Unit): saklar per unit, mis. apakah operator/Project
  Leader unit itu mengisi input Pengusahaan Operasi (default aktif; unit
  containerized default nonaktif).
- **Titik absensi** per unit: lintang, bujur, radius (default 300 m).
- **Struktur Team Leader** per unit (`units.tl_structure`, Master Unit):
  | Struktur | Unit | Team Leader |
  |---|---|---|
  | Terpisah | **PLTD Poasia, PLTD Wua-Wua, PLTD Bau-Bau, PLTD Kolaka** | TL Operasi, TL Pemeliharaan, TL K3 & Keamanan |
  | TL Ophar | seluruh unit lainnya | **TL Ophar** (TL Operasi + TL Pemeliharaan digabung, memegang Operasi **dan** Pemeliharaan termasuk Logistik & PdM) + TL K3 & Keamanan |
  | Containerized | unit yang namanya memuat "Containerized" (PLTD Poasia Containerized) | **Tidak ada TL** — dipimpin Project Leader. Tahap TL pada approval laporan diambil TL Operasi unit induk UL-nya, untuk Laporan K3 oleh TL K3-nya (§9.3, 2026-12-25) |
- Satu unit memiliki jabatan tunggal (singleton) per unit: Manager UL (per UL),
  TL Operasi/Pemeliharaan/Ophar/K3 (sesuai struktur), Koordinator ×5, Project Leader,
  Office ×5, PIC PdM. Jabatan aktif yang sama tidak boleh dipegang dua pegawai.

---

## 5. Pengguna, Role & Hak Akses

### 5.1 Konsep dua akses

Divisi **Operasi, Pemeliharaan, dan K3** memiliki dua akses terpisah:

| | Akses 1 — Laporan Project | Akses 2 — Pengusahaan |
|---|---|---|
| Pemegang | Koordinator & Office divisi, Project Leader | Team Leader & Staf divisi; sejak 2026-12-29 **Koordinator Operasi, Pemeliharaan & K3 ikut mengisi input-nya** (tanpa Berita Acara, Formulir Laporan K3, dan Laporan non project) |
| Isi | Jadwal, Input, Formulir, Master, **Laporan {Divisi} Pembangkit** | Menu Pengusahaan (input & formulir/BA), **Laporan Pengusahaan** |
| Permission | `{m}.input.*`, `{m}.laporan.view`, `{m}.master.*` | `{m}.pengusahaan.view`, `{m}.pengusahaan.write` |

Team Leader tetap memegang `{m}.laporan.view` **hanya untuk menyetujui** Laporan
Pembangkit; TL tidak diberi permission input Akses 1. Kedua laporan dibuka dari
satu pintu: menu **Laporan** modul.

**Logistik & Gudang** dan **PdM & Maturity Level** hanya punya satu akses
(`logistik.*`, `pdm.*`), dipegang role `koordinator_logistik` dan `koordinator_pdm`.

### 5.2 Daftar role sistem

| Role (kode) | Scope | Ringkasan akses default |
|---|---|---|
| Super Admin (`super_admin`) | Global | Semua permission (bypass gate, termasuk permission baru) |
| Manager UL (`manager_ul`) | Unit Layanan | Lihat unit/mesin/pegawai di UL-nya, kelola mesin & pegawai, ubah unit, lihat user & log aktivitas, lihat semua laporan modul & Pengusahaan, lihat Operator, Portal & Monitoring, **mengesahkan** laporan |
| TL Operasi (`tl_operasi`) | Unit | Akses 2 Operasi (tulis), menyetujui Laporan Operasi, lihat logsheet/mutasi/jadwal shift operator, **menyetujui pengajuan absensi operator** (izin/sakit/cuti/tukar shift), **Monitoring bidang Operasi & Kehadiran** (`monitoring.view`); **tanpa fitur absen (`operator.presensi`) & tidak masuk daftar Jadwal Shift** · **Lingkup (sejak 2026-12-20)**: hanya unit penugasannya sendiri. Bila di UL yang sama ada unit **containerized** (tidak punya TL), TL di unit induk UL (struktur TL *Terpisah*) **merangkap** menjadi TL unit itu: melihat, mengisi, dan memutuskan (pengajuan absensi, serah terima Lembar Mutasi) bersama Project Leader-nya (mis. TL PLTD Poasia → PLTD Poasia + PLTD Poasia Containerized). Unit yang punya **TL Ophar** sendiri tidak termasuk (mis. TL PLTD Wua-Wua tidak mengakses PLTD Langara) |
| TL Pemeliharaan (`tl_pemeliharaan`) | Unit | Akses 2 Pemeliharaan (tulis), menyetujui Laporan Pemeliharaan (juga Logistik & PdM), lihat Executive Summary, **menyetujui pengajuan absensi staf HAR** (Harmes/Harlist/ASME), **Monitoring bidang Pemeliharaan & Kehadiran** (`monitoring.view`); **tanpa fitur absen & tidak masuk daftar Jadwal Shift** · **Lingkup (sejak 2026-12-20)**: hanya unit penugasannya sendiri. Bila di UL yang sama ada unit **containerized** (tidak punya TL), TL di unit induk UL (struktur TL *Terpisah*) **merangkap** menjadi TL unit itu: melihat, mengisi, dan memutuskan (pengajuan absensi, serah terima Lembar Mutasi) bersama Project Leader-nya (mis. TL PLTD Poasia → PLTD Poasia + PLTD Poasia Containerized). Unit yang punya **TL Ophar** sendiri tidak termasuk (mis. TL PLTD Wua-Wua tidak mengakses PLTD Langara) |
| TL Ophar (`tl_ophar`) | Unit | **TL Operasi + TL Pemeliharaan digabung** (unit berstruktur TL Ophar): seluruh izin kedua role itu — Akses 2 Operasi **dan** Pemeliharaan (tulis), menyetujui Laporan Operasi, Pemeliharaan, Logistik & PdM, menyetujui pengajuan absensi operator & HAR, lihat logsheet/mutasi/jadwal shift, Executive Summary, **Monitoring bidang Operasi & Pemeliharaan + Kehadiran**; **tanpa fitur absen & tidak masuk daftar Jadwal Shift** · **Hanya 1 unit** yang dipimpinnya, termasuk di halaman input Pengusahaan (mis. TL Ophar PLTD Langara tidak melihat data PLTD Wua-Wua) |
| TL K3 & Keamanan (`tl_k3`) | Unit | Akses 2 K3 (tulis), menyetujui Laporan K3, Monitoring K3, **Monitoring bidang K3 & Kehadiran** (`monitoring.view`); **tanpa fitur absen & tidak masuk daftar Jadwal Shift** |
| Staf Operasi / Pemeliharaan / K3 (`staf_*`) | Unit | Akses 2 divisi (tulis), mengisi & menyimpan Laporan divisi (**yang mengajukan Koordinator bidang**, 2026-12-30), **absen masuk/pulang Non Shift (`operator.presensi`) & Pengajuan Absensi** |
| Koordinator Operasi (`koordinator_operasi`) | Unit | Akses 1 Operasi penuh + master Operasi; **mengisi seluruh Input Laporan Operasi (Akses 2)** (`operasi.pengusahaan.input_all`, 2026-12-29; **tampil hanya di desktop/laptop**, disembunyikan di HP sejak 2026-12-30); **mengajukan Laporan Operasi non project** (`operasi.pengusahaan.submit`, 2026-12-30); awasi logsheet/mutasi; **koreksi logsheet yang terkunci (Buka Akses Koreksi, 2026-12-05)**; **kelola Jadwal Shift & absensi**; **Monitoring bidang Operasi & Kehadiran** (`monitoring.view`); **absen masuk/pulang Non Shift (`operator.presensi`)** |
| Koordinator Pemeliharaan (`koordinator_pemeliharaan`) | Unit | Akses 1 Pemeliharaan penuh + master HAR + Executive Summary; **mengisi Input Laporan Pemeliharaan (Akses 2)** (Rencana & Realisasi, Laporan Kegiatan, Input Logistik; WO & SR satu data dengan Input Laporan Project; **tampil hanya di desktop/laptop**, disembunyikan di HP sejak 2026-12-30); **mengajukan Laporan Pemeliharaan non project** (`har.pengusahaan.submit`, 2026-12-30); **Monitoring bidang Pemeliharaan & Kehadiran** (`monitoring.view`); **absen masuk/pulang Non Shift (`operator.presensi`) & Pengajuan Absensi** |
| Koordinator K3 (`koordinator_k3`) | Unit | Akses 1 K3 penuh + master K3 + Monitoring K3; **mengisi seluruh Input Laporan K3 (Akses 2)** (`k3.pengusahaan.input`, 2026-12-29; **tampil hanya di desktop/laptop**, disembunyikan di HP sejak 2026-12-30); **mengajukan Laporan K3 & Keamanan non project** (`k3.pengusahaan.submit`, 2026-12-30); **Monitoring bidang K3 & Kehadiran** (`monitoring.view`); **absen masuk/pulang Non Shift (`operator.presensi`) & Pengajuan Absensi** |
| Koordinator Logistik & Gudang (`koordinator_logistik`) | Unit | Modul Logistik penuh (akun Koordinator/Office Logistik); Koordinator Logistik **memverifikasi** Laporan Logistik, disetujui **TL Pemeliharaan**; **Monitoring bidang Logistik & Kehadiran** (`monitoring.view`); **absen masuk/pulang Non Shift (`operator.presensi`) & Pengajuan Absensi** |
| Koordinator Fuel Facility (`koordinator_fuel_facility`, baru 2026-12-02) | Unit | Bagian **Fuel Facility** penuh: Input Project (`fuel_facility.input.view|write`) + izin dasar koordinator + **Monitoring Fuel Facility & Kehadiran** (`monitoring.view`) + **absen Non Shift (`operator.presensi`)**; layout HP modul sendiri (§8.15) |
| Koordinator PdM & Maturity Level (`koordinator_pdm`) | Unit | Modul PdM penuh (akun Koordinator/PIC PdM); Koordinator PDM **memverifikasi** Laporan PdM, disetujui **TL Pemeliharaan**; **Monitoring bidang PdM & Kehadiran** (`monitoring.view`); **absen masuk/pulang Non Shift (`operator.presensi`) & Pengajuan Absensi** |
| **Project Leader** (`project_leader_operasi`; tampil "Project Leader", bukan "Project Leader Operasi" sejak 2026-11-19) | Unit | **Akses 1 penuh di kelima modul unitnya** — Operasi, Pemeliharaan, K3 & Keamanan, Logistik & Gudang, PdM & Maturity Level: jadwal, input, formulir, master (lihat & kelola), Laporan Project, Monitoring lengkap unit (`monitoring.view`), logsheet operator (`RoleName::projectLeaderModulePermissions`; menu Akses 2 TL tetap milik Team Leader) + semua hak operator + kelola Jadwal Shift & absensi + presensi + input Operasi lapangan + input Pengusahaan Operasi + kelola daftar Material & Peralatan + lihat **semua** Laporan Project (tanda tangan "Mengetahui") lewat **satu menu Laporan** (`laporan.hub`) + **Laporan SLA Gabungan** (`sla.gabungan`) + membuat Daily Meeting Pemeliharaan + **Input Project Leader, Laporan Koordinator Project & Laporan Integritas Layanan Publik** (`project_leader.view|write`, 2026-12-24, §8.17) |
| Operator (`operator`) | Unit | Menu Operator (absen, logsheet, start stop, mutasi, pengajuan, resume) + Input Operasi lapangan; **tanpa** Master Data dan **tanpa** input Pengusahaan |
| Akun Unit (`akun_unit`) | Unit | Satu akun per unit (`unit.{unit}@upkendari.co.id`, mis. `unit.poasia@…`) untuk **semua divisi**: lihat & isi input, jadwal, formulir, Pengusahaan, Operator logsheet, dan laporan — hanya data unit itu; tanpa kelola master, pengguna, atau pengesahan laporan |
| Admin UL (`admin_ul`) | Unit Layanan | Seperti Akun Unit untuk **seluruh unit di bawah UL-nya** (lihat & isi semua divisi) + **Laporan UL** (`laporan_ul.view`: Pengusahaan Pembangkit, Logistik, K3L, PPT bulanan). Membaca Administrasi & Keuangan UL (`keuangan.view`). Satu akun per UL: `admin.{UL}@upkendari.co.id` (mis. `admin.poasia@…`), dibuat `AdminUlAccountSeeder` lewat migrasi; kata sandi awal sama dengan akun contoh, wajib diganti |
| **JOF Administrasi Umum** (`jof_administrasi_umum`) | Unit Layanan | **Administrasi & Keuangan** UL (2026-11-20): mengisi **Laporan Realisasi Cash Card**, mencetak bukti kas kecil & lampiran, mengelola **Master Supplier** (`keuangan.view|write|supplier.manage`). Satu akun per UL `jof.{UL}@upkendari.co.id` (mis. `jof.poasia@…`) + pegawai berjabatan "JOF Administrasi Umum" (jabatan tingkat UL), dibuat migrasi `grant_keuangan_access_and_jof_accounts` (`JofAccountSeeder`); kata sandi awal `password` |
| Harmes / Harlist (`harmes`, `harlist`) | Unit | Absen + Pengajuan Absensi (disetujui TL Pemeliharaan) + halaman Input/Formulir Pemeliharaan lapangan (per halaman) |
| Site Leader (`site_leader`) | Unit | Role warisan Fase 1 (laporan unit/project generik) |
| **Pegawai UP Kendari** (`pegawai_up`, 2026-12-21) | Unit (UP Kendari) | Pegawai **non-shift** unit UP Kendari: `operator.presensi` (+ notifikasi) → menu **Absensi**, **Pengajuan Absensi** (cuti, sakit, izin, dll.) dan **Resume Saya**; absen mengikuti **Jadwal Non-Shift** unit UP Kendari dan titik absensi unitnya. Sejak 2026-12-29 **tidak lagi** memegang menu CBM/PDM: menu itu hanya untuk role Tim CBM PDM. Di sidebar desktop grupnya berlabel "Absensi"; di HP shell `up-kendari` |
| **Project Koordinator**, **Admin Project**, **Koordinator Tim CBM PDM**, **Officer CBM PDM** (`project_koordinator_up`, `admin_project_up`, `koordinator_cbm_pdm_up`, `officer_cbm_pdm_up`, 2026-12-28) | Unit (UP Kendari) | Tim Project & CBM PDM UP Kendari (§4). Semua memegang `operator.presensi` (absen sendiri) dan memakai shell HP `up-kendari`. Selain itu, sejak 2026-12-29: **Project Koordinator** hanya `up_kendari.koordinator.view` (menu Koordinator Project); **Koordinator Tim CBM PDM** dan **Officer CBM PDM** memegang `up_kendari.{jadwal,formulir,project,laporan}.view|write` (menu Tim CBM PDM) dan dashboard UP Kendari; **Admin Project** belum punya menu lain sampai Administrasi dibuat (§8.16) |
| Manager UP (`manager_up`) | Global | Portal; lihat & unduh seluruh input dan laporan semua modul di semua unit — **hanya melihat** |
| TL Operasi / Pemeliharaan / K3 UP (`tl_*_up`) | Global | Portal; lihat input, monitoring & laporan final bidangnya — hanya melihat |
| Asman Operasi / Pemeliharaan / K3 (`asman_*`) | Global | Sama dengan TL UP bidangnya — hanya melihat |

Catatan:
- Bidang Pemeliharaan di kantor induk mencakup Logistik & PdM.
- Semua role (kecuali Super Admin) memegang permission notifikasi
  (`notifikasi.jadwal|absensi|kejadian|pekerjaan|laporan`).
- Matriks default di atas hanya titik awal. **Super Admin dapat mengubah setiap
  role per menu** di Administrasi → Role & Akses tanpa deploy ulang.
- Satu user boleh memegang lebih dari satu penugasan (`role_assignments`,
  ke UL atau ke unit sesuai scope role).
- TL Operasi & TL Pemeliharaan hanya ada di unit berstruktur **Terpisah**; unit
  **TL Ophar** memakai `tl_ophar`; unit **containerized** tidak punya role TL
  (langkah TL dikerjakan Project Leader) — §4.

### 5.3 Katalog permission (173)

| Grup | Permission |
|---|---|
| Master Data | `service_unit.*`, `unit.*`, `machine.*`, `employee.*` (`view_any`, `view`, `create`, `update`, `delete`) |
| Manajemen Akses | `user.*`, `role.*` (+ `role.assign`) |
| Monitoring | `activity_log.view_any`, `activity_log.export`, `monitoring.view` |
| Laporan Unit, Project, Laporan Project | `report_unit.*`, `project.*`, `report_project.*` (termasuk submit/approve/export), `laporan_ul.view` (Laporan UL — Admin UL & Super Admin, §8.13), `laporan.hub` (satu menu Laporan — Project Leader), `sla.gabungan` (Laporan SLA Gabungan — Project Leader) |
| Administrasi & Keuangan | `keuangan.view` (lihat cash card, bukti & lampiran — JOF, Manager UL, Admin UL), `keuangan.write` (isi cash card — JOF), `keuangan.supplier.manage` (Master Supplier — JOF) |
| Operator | `operator.logsheet.view|write`, `operator.absensi.view|write`, `operator.presensi`, `operator.mutasi.view|write` |
| Operasi — Akses 1 | `operasi.input.view|write`, `operasi.laporan.view`, `operasi.master.view_any|manage`, `operasi.material_peralatan.kelola` |
| Operasi — Akses 2 | `operasi.pengusahaan.view|write|input|input_all` |
| Operasi — Input Lapangan | `operasi.lapangan.{daily_report, star_stop, feeder, auxiliary, fuel_receipt, kondisi_abnormal, resource_pembangkit, material_peralatan, permit_to_work, flm_monitoring, patrol_check_mesin, checklist_commissioning, program_5s5r}` |
| Pemeliharaan — Akses 1 | `har.input.view|write`, `har.laporan.view`, `har.executive.view`, `har.master.view_any|manage` |
| Pemeliharaan — Akses 2 | `har.pengusahaan.view|write` |
| Pemeliharaan — Input Lapangan | `har.lapangan.{work_order, service_request, activity, schedule, attachment, rekap_gangguan, abnormal_gangguan, program_5s5r, patrol_check_pemeliharaan, patrol_check_parameter, prelube_test, hydrotest, timing_injection_pump, crankshaft_deflection, counter_weight, axial_conrod, clearance_valve, combustion_pressure, injector_pressure, motor_current, vibration, lube_quality, battery_voltage, laporan_gangguan, daily_meeting, logbook_mutasi}` |
| K3 — Akses 1 | `k3.input.view|write`, `k3.laporan.view`, `k3.monitoring.view`, `k3.master.view_any|manage` |
| K3 — Akses 2 | `k3.pengusahaan.view|write|input` |
| Logistik | `logistik.input.view|write`, `logistik.laporan.view`, `logistik.master.view_any|manage` |
| PdM | `pdm.input.view|write`, `pdm.laporan.view`, `pdm.master.view_any|manage` |
| Fuel Facility | `fuel_facility.input.view|write` (Input Project — Koordinator Fuel Facility, Project Leader, Akun Unit) |
| UP Kendari | `up_kendari.jadwal.view|write`, `up_kendari.formulir.view|write`, `up_kendari.project.view|write`, `up_kendari.laporan.view|write` (role Tim CBM PDM); `up_kendari.koordinator.view` (Project Koordinator; memuat data pribadi pegawai) (§8.16) |
| Project Leader | `project_leader.view|write` (Input Project Leader + dua laporan milik Project Leader, §8.17) |
| Notifikasi | `notifikasi.jadwal|absensi|kejadian|pekerjaan|laporan` |
| Portal | `portal.view`, `portal.readonly` |
| Sistem | `setting.manage` |

### 5.4 Model otorisasi

Setiap aksi harus lolos **dua lapis**:

1. **Kapabilitas** — user memegang permission aksi tersebut.
2. **Scope** — objek berada di unit yang boleh diakses user
   (`global` = semua unit; `service_unit` = semua unit di bawah UL yang
   ditugaskan, termasuk unit baru; `unit` = unit yang ditugaskan).

Aturan tambahan:
- **Read-only kantor induk.** User dengan `portal.readonly` ditolak untuk semua
  request non-GET, kecuali logout, notifikasi, profil, kata sandi, dan 2FA.
  Halaman menyembunyikan tombol ubah bila `can_write && !isReadOnly()` tidak
  terpenuhi.
- **Saklar per unit.** Hak "operator mengisi Pengusahaan Operasi" ditegakkan dua
  lapis: menu hilang bila tidak ada unit user yang mengizinkan, dan request untuk
  unit yang nonaktif ditolak.
- **Halaman lapangan.** Operator dan Harmes/Harlist tidak memegang
  `{m}.input.*`; mereka dibuka per halaman lewat `{m}.lapangan.{key}`. Pemegang
  izin modul (Koordinator/TL) tetap lolos lewat izin modul.
- **Invariant struktural** (role sistem tidak bisa dihapus, user tidak bisa
  menghapus akunnya sendiri) ditegakkan eksplisit di controller karena Super
  Admin mem-bypass policy.

---

## 6. Navigasi Aplikasi

### 6.1 Sidebar desktop

| Grup | Menu (tampil sesuai permission) |
|---|---|
| Umum | Dashboard, Persetujuan (pemberi persetujuan) |
| Monitoring | Ringkasan Monitoring, Kehadiran & Tukar Shift, **Monitoring User** (dulu Resume Statistik), Monitoring Patrol Check, Monitoring FLM, Monitoring Abnormal, Kelengkapan Input, Verifikasi Laporan (sesuai bidang role Super Admin, Project Leader, Koordinator & TL), Log Aktivitas |
| Master Data | Unit Layanan, Unit Pembangkit, Master Mesin, Master Pegawai, Master Operasi, **Template Form Mesin** (logsheet per jenis mesin), **Template Patrol Check** (format & daftar cek Patrol Check per jenis mesin), Master Pemeliharaan, ~~Master K3 & Keamanan~~ (dihapus 2026-12-05, daftar dikelola di tabel Input K3), **Import Master Excel** (Super Admin) |
| Operator | Absensi, Logsheet Operator, Start Stop Engine, Opname BBM, Opname Pelumas, Opname kWh, Lembar Mutasi, Jadwal Shift, Pengajuan Absensi, Resume Statistik |
| Input lapangan | Halaman Operasi/Pemeliharaan yang dibuka untuk petugas lapangan (hanya bila user tidak memegang izin modul penuh) |
| Operasi | Jadwal, Input Laporan Project, Input Laporan Operasi, Berita Acara, Laporan, SLA* |
| Pemeliharaan | Jadwal, Input Laporan Project, Formulir Laporan Project, Input Laporan Pemeliharaan, Formulir Pemeliharaan, Laporan, SLA* (Daily Meeting untuk Project Leader) |
| K3 & Keamanan | Jadwal, Input Laporan Project, Formulir Laporan Project, Input Laporan K3, Formulir Laporan K3, Laporan, SLA* |
| Logistik & Gudang | Jadwal, Input, Laporan, SLA* |
| PdM & Maturity Level | Jadwal, Input, Laporan, SLA* |
| Fuel Facility | Input Project (pemegang `fuel_facility.input.view`) |
| UP Kendari (§8.16) | **Koordinator Project**: Absensi Tenaga Kerja, Rincian Tenaga Kerja, SLA, Laporan Koordinator Project. **Tim CBM PDM**: Jadwal, Input Project, Formulir, Laporan. Super Admin menemukan keduanya sebagai submenu grup UP Kendari; akun UP Kendari langsung melihat grup timnya. **Administrasi** menyusul |
| Project Leader | **Input Project Leader** (`project_leader.view`, §8.17). Dua laporannya dibuka dari menu **Laporan**; Super Admin (tanpa menu itu) mendapat tautan keduanya di grup ini |
| Laporan | Project Leader (`laporan.hub`): **Laporan** (satu halaman `/laporan` berisi seluruh laporan per modul) dan **SLA** (Laporan SLA Gabungan `/sla/gabungan`); menu Laporan per modul disembunyikan untuk akun ini. Super Admin: **SLA Gabungan** (seluruh modul, satu/semua unit, 1 file PDF/Excel) |
| Administrasi & Keuangan | Laporan Cash Card, Master Supplier (`keuangan.view`) — sebelum Laporan UL |
| Laporan UL | Laporan UL (`laporan_ul.view`) — grup sendiri di bawah, tepat sebelum Administrasi |
| Administrasi | Pengguna, Role & Akses, Penanda Tangan Laporan, Lokasi Absensi, **Pengaturan Notifikasi** (`setting.manage`), **Pengaturan Eviden** (`setting.manage`), **Banner Pemberitahuan** (Super Admin), **Mode Maintenance** (Super Admin) |

- Menu **Akses 2** per modul dibangun dari `resources/js/lib/pengusahaan-menus.ts`
  (hub `{m}.pengusahaan.index`); seksinya hanya **Input** dan **Formulir** dan
  **diberi nama laporan yang diisinya** (keputusan user 2026-12-30) — "Input Laporan
  Operasi", "Input Laporan Pemeliharaan", "Input/Formulir Laporan K3" (Operasi
  menampilkan Formulir sebagai "Berita Acara"). Menu Akses 1 bernama "Input Laporan
  Project" / "Formulir Laporan Project" bila akun memegang kedua akses. Judul halaman,
  breadcrumb, tombol kembali, dan bagian menu di HP memakai nama yang sama; halaman
  daftarnya menyebut "Data yang diisi di sini menjadi isi Laporan …". Kata
  "Pengusahaan" tidak pernah tampil ke pengguna.
- **Tanda pengisian tiap menu Akses 2** (user 2026-12-30): "Harus diisi" (ada data yang
  hanya bisa diketik di halaman itu), "Otomatis, bisa dikoreksi" (lengkap tanpa diketik),
  atau "Hanya dilihat" (tanpa isian). Di kartu menu ada baris Diisi / Otomatis / Bisa
  ditarik / Lengkapi bila ada, dan saringan dengan jumlah menu per tanda. Tanda yang sama
  ada di samping judul halaman (laptop), di bawah ikon menu dan di bilah atas (HP).
- \*SLA: sementara hanya tampil untuk Super Admin (§8.12).
- **Grup dropdown**: Super Admin, dan **role lain yang menunya panjang** (lebih dari 18 baris
  — judul grup + menu + submenu — sehingga perlu digulir di layar laptop), melihat setiap grup
  (kecuali Umum) sebagai **dropdown**; grup yang memuat halaman aktif terbuka otomatis. Role
  dengan menu pendek tetap tampil rata (keputusan user 2026-11-19).
- Kantor induk & Manager UL diarahkan ke **Portal Pemantauan** (`/pantau`).

### 6.2 Tampilan HP

- Setiap kelompok role memiliki "shell" HP sendiri (`layouts/mobile/modules.ts`):
  **project-leader** (2026-11-19: Absensi & menu operator, Jadwal/Input/Formulir kelima modul,
  grup **Laporan & SLA** — Laporan semua modul & SLA Gabungan, grup **Input Project Leader** (§8.17); nama grup lengkap, mis.
  "Jadwal Operasi"), operator (Operator, Harmes, Harlist), operasi-project / har-project /
  k3-project / logistik / pdm (memuat **Absensi, Pengajuan Absensi, Resume Saya** untuk pegawai
  non shift Koordinator/Office/PIC PdM), staf-operasi / staf-har / staf-k3 (menu divisi +
  **Absensi, Pengajuan Absensi, Resume Saya**), serta ophar-pengusahaan (TL Ophar: menu Operasi
  **dan** Pemeliharaan dalam satu beranda), operasi-pengusahaan, har-pengusahaan, dan
  k3-pengusahaan (seluruh shell TL **tanpa** fitur absen). Shell **up-kendari** (Pegawai UP
  Kendari dan 4 role tim Project & CBM PDM) memuat Absensi, lalu sesuai role grup Koordinator Project atau Tim CBM PDM (Jadwal, Input Project, Formulir, Laporan); filter tahun/unitnya
  **tetap tampil** di HP karena data satu tahun/semua unit diisi oleh satu tim.
- **Manager UL** memakai Portal Pemantauan (bar atas + tab bawah). Beranda HP-nya (2026-11-19)
  ringkas: 6 angka dalam grid 3 kolom, lalu tab **Sahkan / Status / Riwayat / Resume** (satu
  bagian sekali tampil), status laporan per unit sebagai kartu (bukan tabel lebar). Tampilan
  desktop tidak berubah.
- Beranda HP: header biru ringkas → pencarian → chip grup → kartu menu per grup, ubin menu
  Akses 2 dengan tanda *Harus diisi / Otomatis / Hanya dilihat* di bawah namanya (§6.1)
  (tanpa Akses Cepat — dihapus 2026-11-05), ditambah banner absensi (`AttendanceAlertBanner`)
  serta kartu real-time **"Tugas Jadwal Hari Ini"** (`TodayScheduleCard`) bagi user yang memiliki
  penugasan jadwal aktif pada hari tersebut — hanya menampilkan kartu penuh untuk tugas yang
  **belum diinput** (*Belum Dikerjakan*) dan tugas siaga (*Siaga / On Call*), sedangkan tugas yang
  **sudah diinput** diringkas menjadi panel status kecil berwarna hijau (*Tugas jadwal hari ini
  sudah diinputkan* / strip ringkas *Sudah diinput*).
- Halaman input, jadwal, dan formulir di HP **langsung bisa diisi** (semua modul):
  tanpa deskripsi halaman, kartu ringkasan, maupun filter Unit/Bulan/Tahun — unit
  dari akun, periode = sekarang, shift logsheet otomatis dari regu. Pilihan yang
  memang bagian input (mesin, minggu, periode minggu, hari, lokasi) tetap tampil.
  Berlaku untuk pengguna di dalam shell HP; Manager UL dan Super Admin (tanpa
  shell) tetap bisa memilih unit/periode. Halaman Laporan, Berita Acara, dan TUG 9
  tetap memiliki filter periode. Diatur terpusat di `useSimplifiedMobileInput`
  (`OperasiSelect`, `MetaField`, `PageHeader`, `SummaryCard`, ubin ringkasan).
- Tabel panjang tampil sebagai kartu (15 baris per batch, buka satu baris saat
  diedit); matriks tanggal memakai pita tanggal / timeline.
- Halaman jadwal di HP terbuka dalam **mode lihat**; mengubah lewat tombol
  "Ubah Jadwal".
- **Login di HP** (keputusan user 2026-11-22): hanya logo dan form login (email, kata sandi, ingat saya,
  lupa kata sandi, Masuk, Install Aplikasi); panel identitas KIT-SIPP, catatan akses, dan footer hanya
  tampil di desktop.
- **Profil & Pengaturan di HP** (keputusan user 2026-11-27): menu hamburger akun pada shell HP menampilkan **Profil & Pengaturan** (`/settings/profile`) yang tetap berada di dalam shell HP (`SHELL_PAGES`). Halaman profil menampilkan **Informasi Akun & Kepegawaian (Read-Only / Tidak Dapat Diedit)** seperti Nama Lengkap, NIP/NID, Jabatan, Role Akun, Unit Pembangkit/Layanan, Divisi, dan Regu Shift, serta menyediakan fitur mandiri bagi pengguna untuk **mengubah alamat email**, **mengubah kata sandi (password)**, dan **menggambar tanda tangan digital di kanvas (`SignaturePad`)** (atau mengunggah gambar tanda tangan).

---

## 7. Kebutuhan Fungsional — Umum & Administrasi

### 7.1 Autentikasi & akun

- Login email + kata sandi; tamu diarahkan ke halaman login (tidak ada landing
  page publik).
- Lupa/reset kata sandi, verifikasi email, **2FA (TOTP + recovery code)**, dan
  **passkey (WebAuthn)** — Laravel Fortify.
- **E-mail login pendek** (keputusan user 2026-11-19, `App\Support\AccountEmail`):
  `{jabatan}.{unit}@upkendari.co.id` — jabatan disingkat (`pl` Project Leader, `sl` Site Leader,
  `tl.ops` / `tl.har` / `tl.ophar` / `tl.k3`, `koord.ops|har|k3|log|pdm`, `ofc.ops|har|k3|log|pdm`,
  `pic.pdm`, `staf.ops|har|k3`, `op1`… operator, `harmes1`/`harlist1`, `unit`), unit = kode tanpa
  awalan PLTD & tanda hubung (`poasia`, `poasiacont`, `baubau`; tipe lain tetap berawalan, mis.
  `pltgkolaka`, `pltmrongi`); UL: `admin.{UL}` dan `mgr.{UL}` (mis. `admin.poasia`, `mgr.baubau`).
  Contoh: `koord.log.poasiacont@upkendari.co.id` (dulu
  `koordinator-logistik.pltd-poasia-cont@…`). Akun perorangan tetap memakai nama lengkap
  (`nama-orang.{unit}`) agar tidak ada yang sama. Akun lama diganti lewat migrasi
  `shorten_account_emails` (kata sandi tidak berubah); **e-mail lama tetap bisa dipakai login**
  dan diarahkan ke akun yang sama. Akun kantor induk (`manager-up@…` dst.) & e-mail pribadi
  tidak berubah.
- Akun nonaktif ditolak; login terakhir (waktu & IP) dicatat. Akun yang seluruh unitnya masih
  **tertutup** juga ditolak: "Akses unit Anda belum dibuka. Hubungi Super Admin." (§7.7).
- **Pemberitahuan sesi berakhir & pengalihan ke login (desktop & HP)** (keputusan user 2026-11-27):
  saat sesi login pengguna berakhir (mis. melewati batas waktu sesi, keluar di tab/perangkat lain,
  atau token halaman 419 kedaluwarsa), aplikasi (`SessionMonitor` di `app.tsx` + endpoint
  `GET /session/check` + exception handler 419/`AuthenticationException` di `bootstrap/app.php`)
  menampilkan **pemberitahuan "Sesi Anda Telah Berakhir"** (modal responsif dengan hitung mundur
  5 detik & tombol **Masuk Kembali Sekarang** di semua layout desktop, portal, dan HP) lalu
  mengarahkan pengguna ke `/login` dengan banner peringatan di halaman login. Pengunjung tamu baru,
  pengguna yang sengaja menekan **Log out**, dan gangguan jaringan sementara (`ConnectionStatus`)
  tidak memicu pemberitahuan palsu.
- Profil (`/settings/profile`, desktop & shell HP):
  - **Informasi Akun & Kepegawaian (Read-Only / Tidak Dapat Diedit)**: menampilkan Nama Lengkap, NIP / NID, Jabatan, Role Akun, Unit Pembangkit, Unit Layanan, Divisi, dan Regu Shift sesuai akun pengguna (`accountInfo`).
  - **Data Pegawai** (2026-12-28): pegawai mengisi sendiri status kontrak, No. HP, No. KTP, No. NPWP, email pribadi, alamat, BPJS, DPLK, jenjang pendidikan, dan sertifikat (`POST /settings/profile/employee`, `ProfileController::updateEmployee`). Boleh disimpan bertahap.
  - **Panel wajib *Lengkapi profil*** (2026-12-28, `ProfileReminders`, prop `profileAlert`): tampil di atas setiap halaman desktop dan di shell HP selama masih ada dari 12 data (11 data di atas tanpa sertifikat, ditambah Tanda Tangan Digital) yang kosong. Tidak bisa ditutup. Tidak muncul untuk Team Leader, Manager UL, dan akun yang tidak tertaut ke Master Pegawai (Super Admin, Admin UL, Akun Unit, Site Leader).
  - **Ubah Email & Kata Sandi**: pengguna dapat memperbarui alamat email (`PATCH /settings/profile`) dan kata sandi (`PUT /settings/password`) secara mandiri langsung pada halaman profil.
  - **Tanda Tangan Digital (`POST /settings/profile/signature`)**: pengguna dapat menggambar tanda tangan langsung pada kanvas interaktif (`SignaturePad`), mengunggah file gambar tanda tangan (PNG/JPG), atau menghapus tanda tangan yang tersimpan pada profil kepegawaiannya (`employees.signature_path`).
  - Keamanan lanjutan (`/settings/security`): 2FA, passkey, preferensi notifikasi, dan perangkat push.

### 7.2 Dashboard

- Satu bagian grafik per modul (Operasi, Pemeliharaan, K3, Logistik, PdM), tampil
  sesuai permission; Super Admin melihat semua.
- Kartu **"Tugas Jadwal Hari Ini"** (`TodayScheduleCard` dari prop `scheduleTasks` oleh `ScheduleTaskTracker`)
  di bagian atas Dashboard untuk user yang memiliki penugasan jadwal aktif hari ini (personal
  `employee_id` maupun regu `A–D`): hanya menampilkan kartu penuh untuk tugas yang **belum
  diinput** (*Belum Dikerjakan*) dan tugas siaga (*Siaga / On Call*), sedangkan tugas yang
  **sudah diinput** tidak lagi memenuhi tampilan utama melainkan diringkas dalam panel status
  kecil berwarna hijau (*Tugas jadwal hari ini sudah diinputkan* beserta rincian yang bisa
  dibuka, atau strip ringkas *Sudah diinput*). Di halaman aplikasi lain, pengingat berkala
  (`ScheduleTaskBanner`) terus tampil (dapat ditunda 30 menit lalu muncul kembali secara berkala)
  selama tugas wajib input hari ini belum diselesaikan.
- Ringkasan nyata: jumlah unit, user, status unit, aktivitas, dan **kelengkapan
  input** per modul/menu, dibatasi unit yang terlihat user.
- **Semua angka nyata** (tanpa data contoh), dibaca dari input unit yang terlihat
  user (`app/Services/Dashboard/*Dashboard.php`). Setiap bagian modul dimuat
  sebagai deferred prop (skeleton dulu, satu request per modul). Sheet/input yang
  belum diisi = 0 atau "Belum ada data"; KPI tanpa sumber tampil "—"; persentase
  perubahan hanya muncul bila periode pembandingnya ada angkanya.
- **Filter Per Bulan | Per Tahun** (2027-01-02, desktop, kanan atas; `DashboardPeriod`,
  `components/dashboard/period-filter.tsx`): bulan berjalan adalah bawaannya; bisa dipilih bulan atau tahun
  mana pun sampai 3 tahun ke belakang, yang belum tiba tidak ditawarkan. Alamatnya `?month=&year=` atau
  `?periode=tahun&year=`, jadi bisa disimpan atau dibagikan.
  - **Per Bulan**: angka bulan itu, dibanding bulan sebelumnya; grafik tren 6 bulan sampai bulan itu.
  - **Per Tahun**: jumlah Januari sampai Desember (tahun berjalan: sampai bulan ini), dibanding bulan yang sama
    tahun sebelumnya; semua grafik digambar per bulan, juga Kurva S dan kepatuhan K3. Beban tertinggi = yang
    tertinggi; EAF/EFOR/CF dan tara kalor = rata-rata bulan yang ada datanya.
  - Periode lampau tidak memuat isian bertanggal sesudahnya; Riwayat Aktivitas User ikut periodenya.
  - **Selalu kondisi saat ini** (ditulis "saat ini" di layar): Backlog WO, status sertifikat, dan APAR. Kelengkapan
    Input Laporan Operasi pada mode tahun = bulan terakhir periode itu. Persetujuan, Lanjutkan Input, dan tugas
    jadwal hari ini tidak mengikuti filter.
  - Persediaan BBM setahun: awal = saldo awal bulan pertama yang terisi, sisa = bulan terakhir. Bila saldo awal
    sebuah bulan diketik berbeda dari sisa bulan sebelumnya, selisihnya disebutkan di bawah tabel.
  - Angka Operasi dan Logistik untuk bulan yang sudah lewat disimpan (`FinishedMonths`, cache 90 hari) agar setahun
    tidak dihitung ulang setiap dibuka. Bulan itu dihitung lagi begitu isian bertanggal di atau sebelum bulan itu,
    Data Master, atau rumusnya berubah.
- **Sumbernya sama dengan halaman input dan laporan** (2026-12-29): yang belum diketik ditarik dari
  Opname Operator, Stand Flow Meter, dan Fuel Facility; lembar yang diisi sekali untuk beberapa unit
  dihitung bagi semua unitnya. Unit kantor (tipe UP) tidak masuk angka pembangkit.
- Sumber per modul:
  - **Operasi** — Stand kWh Harian (kWh netto, PS), Beban Tertinggi, Tara Kalor,
    Pemakaian Bahan Bakar (SFC netto = liter ÷ kWh netto), Jam Pembangkit
    (Operasi/Standby/PO/MO/Gangguan), Persediaan Bahan Bakar (awal, penerimaan,
    pemakaian, pengiriman, sisa), Pemakaian Pelumas tambah/ganti, Kinerja Unit Mesin
    (daya mampu), Data Kinerja Pembangkit Termal (EAF/EFOR/CF; target gauge EAF ≥ 90,
    EFOR ≤ 5, CF ≥ 60 — konstanta `OperasiDashboard::TARGETS`). BBM, pelumas, dan tara kalor yang
    belum diketik dihitung dari opname (`FuelFigures`, `PelumasOpname`). Dua pengaman khusus dashboard:
    pemakaian satu hari satu mesin yang melebihi kemampuannya sebulan penuh **tidak dihitung dan disebutkan**
    di bawah Persediaan Bahan Bakar (stand salah ketik; data opname tidak diubah), dan daya mesin di Data
    Master di bawah 50 dibaca sebagai MW, bukan kW. Laporan tetap memakai angka apa adanya.
  - **Pemeliharaan** — Work Order & Service Request per bulan periode laporan; biaya
    = jasa + material WO ("—" selama belum ada WO berbiaya; belum ada halaman yang mengisinya);
    backlog = WO berstatus belum closed (terlama di atas).
  - **K3** — hari sejak kecelakaan terakhir berkorban (— bila belum pernah),
    Inspeksi, Unsafe berstatus belum Closed (`Open` / `On Progress` di `k3_kondisi_k3s`), status sertifikat & APAR (rumus Monitoring
    K3; UL tanpa sertifikat di Input K3 memakai Daftar Sertifikasi K3 & Keamanan), Patroli Security per
    lokasi, Kurva S & kepatuhan mingguan dari **Time Frame Kinerja K3 & Keamanan** (satu per UL; rencana
    lama per unit hanya dipakai bila lembar itu kosong).
  - **Logistik** — Kondisi Stok Tools & Material bulan terakhir tiap unit (stok akhir,
    ROP; kritis = stok akhir ≤ ROP pada baris yang ada pergerakan), penerimaan
    BBM/pelumas dari Persediaan **termasuk Fuel Facility dan Opname Pelumas**, pemakaian BBM termasuk
    opname, level tangki = isi tangki pada Opname BBM terakhir (≤ 31 hari) ÷ kapasitasnya; tanpa opname
    = saldo akhir Persediaan BBM ÷ kapasitas tangki aktif.
  - **PdM** — Realisasi Prediktif (hari rencana vs realisasi), uji Vibrasi (nilai
    tertinggi V/H max; ≤ 4,5 Normal, ≤ 7,1 Waspada, > 7,1 Alarm) dan Kualitas Pelumas
    (status uji terakhir).
- **Dashboard UP Kendari** (2026-12-24, `UpKendariDashboard`): akun Tim CBM PDM mendapat dashboard
  tersendiri berdasarkan inputannya — capaian jadwal (rencana vs realisasi) dan hasil formulir
  pengukuran (kualitas oli, kualitas air, tekanan pembakaran, vibrasi, kebisingan) per tahun & unit (§8.16).

### 7.3 Notifikasi

- Kanal: **in-app** (lonceng + halaman Notifikasi) dan **Web Push** (perangkat
  yang didaftarkan). PWA (`manifest.webmanifest`, `sw.js`) agar dapat dipasang
  di HP.
- Kategori: Jadwal, Absensi, Kejadian, Pekerjaan, Laporan — masing-masing
  permission `notifikasi.*` dan dapat dimatikan per user.
- **Pengaturan Notifikasi** (2026-12-29, Administrasi → `/admin/pengaturan-notifikasi`, izin `setting.manage`; di HP
  Super Admin: Semua Menu → *Atur Notifikasi*), tiga tab: **Pengingat otomatis**, **Kejadian & persetujuan**, dan
  **Buatan sendiri**. Setiap notifikasi bawaan diatur sendiri-sendiri untuk semua akun:
  - **Saklar**: mematikan satu notifikasi menghilangkan **panel dan notifikasinya**.
  - **Waktu** pengingat otomatis (tabel di bawah). Angka waktu di bagian ini adalah **nilai bawaan**.
  - **Saluran**: panel di aplikasi, lonceng, notifikasi HP (HP hanya bersama lonceng).
  - **Narasi**: judul dan isi setiap teksnya, dengan data yang terisi sendiri (`{nama}`, `{unit}`, `{jam}`, …; daftarnya
    berbeda per notifikasi), contoh hasil, *Kirim contoh ke saya*, dan *Pakai teks bawaan*. Bagian dalam `[kurung siku]`
    hilang bila datanya kosong; kode yang tidak dikenal ditolak.
  - **Penerima**: hanya role / hanya unit / kecuali akun **mempersempit** penerima bawaan, tidak pernah menambah.
    Menambah orang lain memakai **tembusan** (role di unit yang sama, atau akun tertentu) ke lonceng dan HP. Pesan pribadi
    diberi awalan "Tembusan untuk <nama>", tanpa tautan.

  | Pengingat | Yang bisa diatur (bawaan) |
  |---|---|
  | Pengingat sekali sehari (ringkasan jadwal, jadwal bulanan belum dibuat, pengajuan laporan) | mulai pukul (06:30), tidak dikirim lagi sejak pukul (18:00) |
  | Absen masuk | mulai sebelum shift (30 menit), notifikasi terlambat setelah shift mulai (15 menit) |
  | Absen pulang | notifikasi setelah shift selesai (15 menit) |
  | Shift besok | mulai pukul (19:00) |
  | Logsheet per jam | ditandai terlambat setelah (30 menit), peringatan sebelum jam terkunci (30 menit) |
  | Serah terima Lembar Mutasi | mulai sebelum shift selesai (60 menit), berhenti sesudahnya (2 jam) |
  | Ringkasan jadwal hari ini; Jadwal bulanan belum dibuat; Kelengkapan profil | saklar saja |
  | Tugas terjadwal pegawai & regu | mulai sebelum shift (30 menit), diulang setiap (120 menit), non-shift sampai pukul (22:00); daftar tugas di Beranda tetap tampil bila dimatikan |
  | FLM belum ditutup | setelah terbuka (3 hari), mulai pukul (07:00); halaman FLM dari Operator menghitung dengan hari yang sama |
  | Pengajuan laporan akhir bulan | mulai sebelum tanggal terakhir (0 hari), berlanjut di bulan berikutnya (5 hari) |

  - Aturan kerjanya tidak ikut berubah: jam buka/tutup absen dan penguncian logsheet tetap, dan batas isian menjaga
    pengingat tetap di dalamnya. Hak menerima tetap di Role & Akses (`notifikasi.*`), dan pilihan tiap akun di halaman
    Notifikasi (kategori, jam sendiri) tetap berlaku.
  - Hanya nilai yang berbeda dari bawaan yang disimpan (tabel `reminder_settings`); perubahan langsung berlaku dan tercatat
    di Log Aktivitas. Halaman memberi tahu bila penjadwal server (cron) tidak berjalan.
  - Kejadian (abnormal, gangguan, unsafe, kecelakaan, WO, SR, pengajuan absensi, lembur, serah terima, persetujuan laporan,
    jadwal baru) dikirim saat terjadi, jadi punya saklar, saluran, narasi, dan penerima tetapi tidak punya waktu.
  - **Buatan sendiri** (tabel `custom_notifications`): Super Admin menulis judul, isi, dan tautan (halaman aplikasi, atau situs
    lain dengan https), lalu memilih:
    - penerima: semua akun, atau gabungan role dan unit ditambah akun tertentu; kecuali akun; hanya yang masuk kerja hari itu
      menurut Jadwal Shift. Jumlah dan nama penerima tampil sebelum disimpan;
    - tempat tampil: lonceng, HP, dan/atau **panel di setiap halaman** (biru / kuning / merah, 1 jam sampai 1 minggu, boleh
      ditutup atau tidak; yang ditutup tampil lagi pada pengiriman berikutnya, dan hanya tertutup untuk akun itu);
    - waktu (WITA): hanya saat ditekan *Kirim*, sekali, setiap hari, setiap minggu (pilih hari), atau setiap bulan (pilih
      tanggal, termasuk tanggal terakhir), dengan satu jam atau lebih dan masa berlaku.
    Aksi: kirim sekarang, ubah, salin jadi baru, matikan, hapus. Yang terjadwal dikirim cron paling lambat 5 menit setelah
    jamnya; bila cron sempat mati, yang lewat lebih dari 6 jam tidak dikirim lagi. Jenisnya *Pengumuman*: tidak bergantung
    `notifikasi.*` dan tidak bisa dimatikan tiap akun. Berbeda dari *Banner Pemberitahuan* (gambar modal, §7.5).
- **Pengingat terjadwal** (`notifications:send-reminders`, tiap 5 menit, butuh
  cron `schedule:run`):
  - Absensi — dari Jadwal Shift + presensi (zona WITA), hanya akun
    `operator.presensi`.
  - Jadwal terpadu (**Fase 1 & Fase 2**, 2026-11-28, `ScheduleCatalog` + `ScheduleTaskTracker` +
    `ScheduleReminders`):
    - **Ringkasan pagi modul**: 1x per hari per modul & unit mulai `digest_time` (default 06:30
      s/d 18:00 WITA) ke pemegang `{m}.input.write` yang mengakses unit.
    - **Penugasan personal & regu ke akun pelaksana langsung**:
      - **Fase 1**: penargetan perorangan (`employee_id`: 5S5R Operasi, Patrol Check & Piket On Call HAR,
        On Call K3L dengan perbaikan cut-off tanggal 16–15 `YYYY-MM-DD`, Patrol Check PdM), **seluruh anggota
        regu `A–D`** (`regu_cell` pada **Jadwal FLM** & **Meeting Shift** serta fallback
        `regu_column` pada **5S5R Operasi** & **Inventarisasi Tools**).
      - **Fase 2**: penyeragaman kolom opsional `employee_id` (`employees.id`, `nullOnDelete`) & komponen
        picker `EmployeePicPicker` (`variant="icon"` / `variant="badge"`) pada `logistik_jadwal_rows`,
        `pdm_jadwal_5s5rs`, `pdm_jadwal_meetings`, `k3_patrol_check_jadwals`, `k3_pekerjaan_rutins`,
        `k3_activity_plans` (Time Frame), dan `har_jadwal_meeting_pemeliharaans`, serta pendaftaran
        penugasan & pelacakan realisasi/kegiatan minggu pada `har:inventarisasi-tools` (`w_week`),
        `har:blackstart` (`mw_week`), `k3:time-frame`, `logistik:shift` (`P`), dan sheet `pelaksana` Logistik.
    - **Tautan aksi langsung (*actionable deep-link*)**: notifikasi untuk Operator, Harmes/Harlist,
      PdM, K3, & Logistik langsung membuka form input lapangan atau sheet terkait (mis. `/operasi/input/program-5s5r`,
      `/operasi/input/monitoring-flm`, `/har/input/lembar/patrol-check-pemeliharaan`, `/pdm/input/forms/checklist-5s5r`,
      `/logistik/input/lembar/inspeksi-5s5r`, `/logistik/input/lembar/patrol-check`), bukan halaman matriks jadwal yang diblokir `*.input.view`.
    - **Pengingat berkala terus-menerus & *shift-aware***: tugas wajib input (`requires_input`)
      mulai mengingatkan **30 menit sebelum shift aktif user** (atau `digest_time` untuk non-shift)
      dan **mengulang setiap 2 jam secara berkala** (bawaan, lihat Pengaturan Notifikasi) selama
      penginputan/realisasi hari itu belum diisi, serta berhenti otomatis begitu penginputan selesai;
      tugas siaga (*On Call / Piket On Call / Shift Logistik*) mengingatkan 1x per hari (`requires_input => false`).
  - Jadwal UP Kendari (modul `up_kendari`): ringkasan jadwal minggu berjalan ke Tim CBM PDM UP Kendari (§8.16).
  - **Peringatan akhir bulan: ajukan laporan** (2026-12-29, `ReportSubmissionReminders`, prop `reportSubmissionAlert`):
    pada **tanggal terakhir setiap bulan** (WITA) panel di atas setiap halaman (desktop & HP) menyebut laporan bulan itu yang
    belum diajukan, dengan tautan ke dokumennya; ditambah satu notifikasi per laporan per hari mulai `digest_time` s/d 18:00
    (kategori Laporan). **Koordinator** bidang diingatkan untuk Laporan Project-nya (Operasi, Pemeliharaan, K3, Logistik,
    PdM) dan, sejak 2026-12-30, juga untuk Laporan Operasi / Pemeliharaan / K3 & Keamanan non project (sekali per UL, pada
    unit induknya; sebelumnya **Staf**). Bila belum juga
    diajukan, peringatan berlanjut sampai **tanggal 5** bulan berikutnya untuk bulan yang baru lewat (bawaan, lihat Pengaturan Notifikasi). Statusnya
    *belum dibuat*, *sudah disimpan, belum diajukan*, atau *ditolak, perlu diajukan kembali*. Laporan hilang dari panel begitu
    diajukan; panel yang ditutup muncul lagi keesokan harinya. Project Leader, Team Leader, dan Manager UL tidak ikut karena
    menyetujui laporan. Laporan milik Project Leader dan Laporan UL belum termasuk.
  - Dedup per user lewat `reminder_logs`.
- **Notifikasi kejadian** setelah simpan: Kondisi Abnormal baru/berubah, Unsafe
  Action & Condition (temuan baru di **Kondisi K3** → tim K3; ditutup → pelapor awal), WO/SR baru atau
  status berubah, kecelakaan K3, setiap langkah alur laporan (ke penanda tangan
  berikutnya + pengaju), serta **perubahan jadwal hari ini (`EventNotifier::scheduleUpdated`)**
  yang langsung mengirim notifikasi in-app & Web Push ke pegawai/regu yang baru dijadwalkan pada
  8 controller Fase 1 + 7 controller Fase 2 (`Logistik\JadwalSheetController`, `Pdm\Program5s5rController`,
  `Pdm\JadwalMeetingController`, `K3\PatrolCheckController`, `K3\PekerjaanRutinController`,
  `K3\TimeFrameController`, `Har\JadwalMeetingPemeliharaanController`). Penerima = user aktif
  yang berhak & dapat mengakses unit, bukan pelaku dan bukan Super Admin. Tautan hanya diberikan bila
  penerima boleh membuka halamannya.

### 7.4 Master Data

| Menu | Isi | Akses default |
|---|---|---|
| Unit Layanan | Kode, nama, deskripsi, aktif | Super Admin (Manager UL lihat) |
| Unit Pembangkit | Kode, nama, tipe, UL, kapasitas, lokasi, status, kontrak (11/6 KIT), **Struktur Team Leader** (Terpisah / TL Ophar / Containerized), titik absensi, **Hak Akses Unit**, **Buka/Tutup Akses** (§7.7) | Super Admin; Manager UL ubah (kecuali buka/tutup akses) |
| Master Mesin | Mesin per unit, jenis BBM (`fuel_type`), jenis pelumas (pivot), data penggerak & generator, daya dalam **kW** (terpasang, gross, DMN, DMN/SLO, DMP) | Super Admin, Manager UL |
| Master Pegawai | NIP, nama, jabatan (`EmployeePosition`), unit, akun user, **regu A–D**, Leader Shift, tanda tangan, **status kontrak**, data pribadi (alamat, No. KTP, No. NPWP, email pribadi, No. HP, keterangan), **BPJS** (KPJ, Kode TK, Kesehatan), **rekening DPLK**, **jenjang pendidikan** (SMA–S3) & **sertifikat** (nama, berlaku sampai, berkas) | Super Admin, Manager UL |
| Master Operasi | Feeder, Pasokan Cadangan, Tangki BBM (+ **Jenis Tangki**: Storage / Setlink / Transfer / Service), Jenis Pelumas, **kWh Meter** (kategori kWh Produksi / kWh PS / Susut Trafo, opsional mesin), Faktor Kalibrasi, Jenis BBM, Kode Status (global), Kode Absensi/Shift (global), Pola Shift per Regu | `operasi.master.*` |
| Master Pemeliharaan | Jenis Pemeliharaan, Siklus, Status WO, Work Group, Kategori SR (global) | `har.master.*` |
| ~~Master K3 & Keamanan~~ (menu dihapus 2026-12-05; APAR, Fasilitas Darurat, Item Checklist, Lokasi Patroli dikelola di tabel Input K3) | Jenis Kegiatan K3, Kategori APD, Kategori Alat Sertifikasi, Lokasi Patroli, Pos Keamanan, Fasilitas Darurat, Item APD, APAR/APAB, Kotak P3K, Item Checklist Inspeksi (seluruhnya per unit) | `k3.master.*` |
| Import Master Excel | Unduh template `.xlsx` per unit (Pegawai, Tangki BBM, Jenis Pelumas, kWh Meter), unggah balik & pratinjau validasi, konfirmasi Tambah/Perbarui vs Ganti sesuai Excel (data lama yang tidak ada di Excel dinonaktifkan, tidak dihapus) khusus sheet terisi | **Super Admin saja** |

Aturan:
- **Tambah unit**: Struktur TL otomatis **Containerized** bila nama unit memuat
  "Containerized", selain itu **TL Ophar** (dapat diubah). Opsi **Buat akun pengguna
  unit otomatis** (default dicentang) membuat akun + data pegawai jabatannya:
  Akun Unit, Project Leader, Team Leader sesuai struktur (Terpisah: TL Operasi,
  TL Pemeliharaan, TL K3; TL Ophar: TL Ophar, TL K3; Containerized: tanpa TL),
  Koordinator ×5, Office ×4, PIC PdM — e-mail pendek `{jabatan}.{unit}@upkendari.co.id` (§7.1)
  (`UnitAccountProvisioner`). E-mail yang sudah dipakai tidak diubah. Semua akun baru
  memakai kata sandi awal **`password`** (keputusan user 2026-11-19, sama dengan akun
  contoh lain), ditampilkan bersama daftar akunnya di halaman unit setelah disimpan;
  pengguna wajib menggantinya.
- Satu Leader Shift aktif per unit + regu; leader wajib punya regu.
- **Data pribadi pegawai** (2026-12-23), semuanya opsional dan awalnya kosong: status kontrak
  (PKWTT, PKWT, Alih Daya, Harian Lepas, Magang), alamat, No. KTP (16 angka), No. NPWP (15/16 angka),
  email pribadi (bukan email login), No. HP, jenjang pendidikan (SMA/SMK, D1–D4, S1–S3; berkas ijazah dihapus 2026-12-28),
  sertifikat (maks. 20: nama + **berlaku sampai** + berkas opsional), keterangan, serta sejak 2026-12-24 **KPJ & Kode TK BPJS
  Ketenagakerjaan, No. BPJS Kesehatan, No. Rekening DPLK**. Berkas PDF/foto maks. 5 MB atau batas server.
  Daftar pegawai hanya menampilkan status kontrak & jenjang; data pribadi dan berkasnya **hanya untuk pemegang
  `employee.update`** (Super Admin, Manager UL) di formulir dan Excel; **Project Leader** melihat & mengisinya lewat lembar
  **Data Tenaga Kerja** untuk tenaga kerja unitnya saja (§8.17), tersimpan di data yang sama. PDF & Import Master Excel tidak memuatnya.
- **Diisi pegawai sendiri** (2026-12-28): setiap akun yang tertaut ke Master Pegawai mengisi datanya lewat kartu **Data
  Pegawai** di halaman Profil (§7.1), tersimpan di data yang sama. NPWP, KPJ, Kode TK, BPJS Kesehatan, dan DPLK dapat
  ditandai *Tidak punya* (`employees.not_owned_data`). Keterangan, jabatan, unit, dan regu tetap diisi pengelola.
- **Lingkup pengisian** (2026-12-28): Manager UL hanya dapat menempatkan pegawai di unit dan UL-nya sendiri, dan menautkannya
  ke akun yang bertugas di UL itu. Akun tingkat UP dan Super Admin hanya ditautkan oleh Super Admin. Diperiksa di server;
  tautan yang sudah ada tidak berubah.
- Jumlah anggota regu tidak dibatasi.
- Master turunan memakai satu engine generik (skema field → validasi & form
  otomatis).
- **Import Master Data Excel per Unit** (`/admin/import-master`, khusus **Super Admin**):
  menyediakan unduhan template `.xlsx` resmi (kosong atau pre-filled data existing)
  untuk dibagikan ke admin pembangkit, terdiri atas sheet `PETUNJUK` (berisi peringatan
  keras agar tidak mengubah nama sheet, baris 1–4 header, atau urutan kolom), `_REF`
  (daftar dropdown & metadata unit tersembunyi), dan 4 sheet data (`PEGAWAI`,
  `TANGKI_BBM`, `PELUMAS`, `KWH_METER`). Saat diunggah kembali, sistem memvalidasi
  seluruh baris untuk unit tujuan yang dipilih, menandai bila unit tujuan sudah
  memiliki data pada sheet yang terisi, dan meminta konfirmasi antara mode **Tambah
  & Perbarui** (`merge`) atau **Ganti Sesuai Excel** (`replace`) — hanya pada
  sheet yang berisi data (sheet kosong tidak mengubah data lama, tautan akun
  `user_id` & tanda tangan pegawai yang cocok NIP/jabatan tetap dipertahankan).
  Sejak 2026-12-01 mode `replace` **tidak pernah menghapus**: baris yang cocok
  diperbarui, baris baru ditambahkan, dan baris unit yang tidak ada di Excel
  **dinonaktifkan** — karena pegawai/tangki/pelumas memiliki riwayat (absensi,
  Jadwal Shift, pengajuan, opname, penerimaan pelumas) yang terhapus berantai
  (FK `CASCADE`) bila master-nya dihapus.

### 7.5 Administrasi

- **Pengguna** — CRUD user, aktif/nonaktif, penugasan role ke UL/unit, pengaturan
  **Regu Shift (A–D)** & **Leader Shift** (tersinkronisasi dua arah dengan Master
  Pegawai `employees`), serta beralih akun (impersonasi) oleh Super Admin.
- **Role & Akses** — buat/ubah role non-sistem, matriks permission per menu
  dikelompokkan per grup (§5.3).
- **Penanda Tangan Laporan** — delegasi jabatan penanda tangan suatu unit ke
  pemegang jabatan yang sama di unit lain (satu tingkat, tanpa rantai), mis.
  mis. TL Pemeliharaan unit A juga menandatangani unit B. Delegasi dibaca **setelah**
  struktur TL unit (unit containerized: langkah TL laporan = TL Operasi, untuk Laporan K3
  TL K3, dari unit induk UL-nya sejak 2026-12-23/25; tanpa unit induk = Project Leader, sehingga delegasi
  TL lama untuk PLTD Poasia Containerized tidak dipakai lagi).
  Delegasi dapat memberi role unit-scope penanda tangan di unit itu dan
  mencabutnya kembali saat delegasi dihapus.
- **Lokasi Absensi** — titik koordinat & radius per unit (`setting.manage`). Titik ini juga dipakai untuk cuaca di Broadcast WhatsApp.
- **Pengaturan Notifikasi** — saklar, waktu, saluran, narasi & penerima setiap notifikasi, serta notifikasi buatan sendiri (`setting.manage`), lihat §7.3.
- **Pengaturan Eviden** (2027-01-02, `/admin/pengaturan-eviden`) — foto eviden setiap isian: wajib (bawaan) atau tidak wajib, berlaku untuk semua unit (`setting.manage`), lihat §10.6.
- **Log Aktivitas** — daftar & ekspor aktivitas (dibatasi scope); mencatat
  `impersonated_by` bila aksi dilakukan saat impersonasi.
- **Banner Pemberitahuan** (`/admin/banner-pemberitahuan`, khusus **Super Admin**,
  diblokir saat impersonasi) — popup pemberitahuan pasca-login berbentuk **teks**,
  **gambar**, atau **gambar & teks** yang otomatis menyesuaikan tampilan
  **desktop maupun handphone** (termasuk pratinjau Desktop & HP sebelum terbit),
  dapat ditargetkan ke **Semua Role** atau **role tertentu**, dilengkapi jadwal
  tayang opsional (WITA), tombol aktif/nonaktif, dan penutupan per sesi login.
- **Mode Maintenance** (`/admin/maintenance`, khusus **Super Admin**, diblokir saat
  impersonasi) — mengaktifkan/menonaktifkan halaman pemeliharaan `503` dengan
  judul, pesan, dan estimasi selesai kustom bagi seluruh pengguna selain Super Admin.
- **Broadcast WhatsApp** (`/admin/broadcast-whatsapp`, izin `broadcast.kelola`) — pesan
  otomatis ke grup WhatsApp lewat Fonnte (nomor cadangan, lalu kirim manual). Jadwal
  **sekali sehari** atau **setiap jam** (dari jam, sampai jam, menit ke-); per jam selalu
  membawa data jam bulat terakhir (14.30 → 14.00; 00.30 → 24.00 hari sebelumnya) dan jam
  yang terlewat saat server mati tidak disusulkan. **Satu pesan per unit** (semua unit
  bermesin aktif atau unit pilihan) atau satu pesan berisi semua unit. Unit yang
  **ditandai di jadwal** selalu dikirim semuanya, apa pun *Data unit* tujuannya; *Data unit*
  tujuan hanya dipakai bila jadwal tidak menandai unit.
  Template bawaan **Laporan Data Engine per Jam**:
  - Daya Terpasang, DMN, DMN/SLO, DMP dari Master Mesin (DMP kosong = DMN); beban, kVAR, cos φ,
    status, keterangan dari Logsheet pada jam itu; yang tidak ada ditulis "-".
  - Total Beban = jumlah beban mesin (kW).
  - Cadangan Daya = DMP mesin OPS dan RSH − Total Beban; "-" bila salah satunya belum
    punya DMN/DMP. Master Mesin berisi kW dan ditulis kW; angka di bawah 50 dibaca dan ditulis sebagai MW.
  - HOP = stok BBM semua tangki pada Opname BBM terakhir ÷ rata-rata pemakaian flowmeter
    per hari, dari opname 7 hari terakhir.
  - **Cuaca** (blok `[[blok:cuaca]]`, 2026-12-27) di bawah data mesin: kondisi, suhu dan suhu terasa,
    kelembapan, angin, dan curah hujan (hanya saat hujan) di **titik koordinat unit** pada menu Lokasi
    Absensi. Isinya cuaca **saat pesan disusun**, dengan jam datanya sendiri, bukan cuaca pada jam data mesin.
    - Sumbernya OpenWeather (data diperbarui ± 10 menit; paket gratis boleh dipakai perusahaan asalkan
      sumbernya disebut, maka baris "Data cuaca © OpenWeather" wajib ada). Kunci hanya di `.env`:
      `OPENWEATHER_API_KEY`. Selama kosong, blok tidak menulis apa pun dan pesan sama seperti tanpa cuaca.
    - Hasil disimpan 10 menit per titik. Bila OpenWeather tidak menjawab, tertulis "- (data belum
      tersedia)" dan pesan tetap terkirim; unit tanpa koordinat tertulis "- (titik koordinat unit belum diatur)".
    - Halaman Broadcast menampilkan status Data cuaca (belum diatur, aktif, bermasalah beserta sebabnya) dan
      unit yang belum punya titik koordinat.
  - **Infografis** (2026-12-28): pada jam data **06, 11, 14, 18, dan 19** (dapat diubah di jadwal), pesan teks
    diikuti satu gambar per unit: data tiap mesin, HOP, sisa pelumas, mesin PO/MO/FO, dan cuaca. Teks tetap dikirim setiap jam.
    - Hanya untuk jadwal per jam, satu pesan per unit, dengan template berisi `[[blok:data_engine]]`.
      **Kirim sekarang** selalu menyertakan gambar bila jadwalnya memakai gambar, pada jam berapa pun.
    - Gambar **digambar sendiri oleh server** (PHP GD), bukan oleh AI, dari data yang sama dengan teks; yang tidak
      ada ditulis "-". Berkas gambar tidak disimpan: yang disimpan datanya, dan gambar dibuat saat dikirim atau dibuka.
    - Semua teks dikirim lebih dulu, lalu gambarnya sebagai pesan tersendiri. Gambar yang gagal dibuat atau ditolak
      tidak menahan teks; ia masuk *Perlu dikirim manual* dan dapat diunduh dari Riwayat.
    - Nomor pengirim (juga nomor cadangan) perlu paket Fonnte **Super, Advanced, atau Ultra**. Setiap gambar
      dihitung satu pesan.
    - Dialog Jadwal menampilkan contoh gambar memakai data jam terakhir.
    - Tata letak sesuai formulir contoh pengguna, bergaya korporat (2026-12-29): kop biru tua dengan tiga kotak (logo
      PLN Nusantara Power, judul dan unit, tanggal dan pukul) dan garis biru-kuning-merah; pita **Data Engine** di atas
      tabel satu kolom per mesin + Total (Daya Terpasang, Beban, kVAR, Cos φ, Keterangan = status mesin, berwarna);
      **HOP BBM** di samping **Safety Stock Pelumas**; **Mesin PO, MO, FO** dengan keterangannya; **Data Cuaca** (suhu,
      kelembapan, kecepatan dan arah angin). Cadangan daya, DMN, DMN/SLO, dan DMP ada di pesan teks, tidak di gambar.
      - Lebih dari 4 mesin: tabel dibagi beberapa bagian di bawahnya, Total di bagian terakhir.
      - **HOP per jenis BBM**: stok tangki jenis itu ÷ rata-rata pemakaian flowmeter. Flowmeter dicatat per mesin, bukan
        per jenis, maka dihitung untuk jenis yang bukan MFO (aturan Stand Flow Meter); bila jenis selain MFO lebih dari
        satu, atau untuk MFO, tertulis "-". Unit dengan beberapa jenis punya baris *Semua BBM* = HOP pada teks.
      - **Safety Stock Pelumas** = sisa menurut Opname Pelumas (stand akhir terakhir dalam 7 hari), dalam satuan master
        (drum tidak diubah ke liter; "Stok (Liter)" hanya bila semuanya liter). Stand yang hanya pernah naik adalah
        penghitung, bukan stok, sehingga tidak ditampilkan. Jenis yang belum diisi dihitung dalam satu baris.
    - Gaya pesan (2026-12-29): judul, nama unit, nama mesin, status, dan total ditulis tebal; teks di bawah gambar
      tersusun per baris. Isi dan urutan teks tiap jam tidak berubah.

  Pengiriman (2026-12-26):
  - Pesan terjadwal dikirim oleh cron `schedule:run` setiap menit. Halaman menampilkan kapan
    penjadwal terakhir berjalan, dan peringatan berisi baris cron bila sudah berhenti > 5 menit.
  - **Kirim sekarang** dan **Kirim ulang** langsung mengirim tanpa menunggu cron; Riwayat
    terbuka dan memperbarui statusnya sendiri.
  - Selama cron mati, pesan yang jatuh tempo dikirim saat ada pengguna yang membuka aplikasi
    (paling sering sekali per menit). Ini cadangan; cron tetap diperlukan agar tepat waktu.
  - Pesan yang tertahan lebih dari 3 jam tidak dikirim otomatis, tetapi menjadi *Perlu dikirim manual*.

- **Bot WhatsApp** (2026-12-28; perintah tanpa AI, dengan AI sebagai pilihan): akun terdaftar meminta data dan laporan lewat **chat
  pribadi** ke nomor utama broadcast. Bot hanya membaca; tidak dapat mengubah data atau menyetujui laporan.
  - Perintah: `menu`, `data <unit>` (juga `jam 14`, `kemarin`), `status mesin [unit]`, `logsheet` (mesin yang
    belum lengkap; sebelum pukul 09.00 yang diperiksa hari kemarin), `cuaca <unit>` (bila cuaca aktif), dan
    `laporan <bidang> <unit> <bulan>` yang dibalas **berkas PDF**. `laporan k3` = laporan bidang per UL bila akun
    boleh membukanya, selain itu Laporan Project; `laporan project k3` selalu Laporan Project.
  - Nama unit yang dipakai beberapa unit (Kolaka, Langara, Bau-Bau) ditanyakan balik; salah ketik diberi saran.
  - **Hak akses sama dengan aplikasi**: izin dan unit akun pemilik nomor. PDF dibuat lewat halaman laporannya sendiri
    atas nama akun itu, sehingga watermark DRAFT, lampiran, dan barcode audit sama.
  - Pengenal akun = **Nomor Telepon di menu Pengguna**, satu nomor satu akun aktif. No. HP di Data Pegawai tidak
    dipakai, karena Manager UL dapat mengubahnya dan menautkan pegawai ke akun lain di UL-nya. Nomor tak terdaftar atau
    dipakai beberapa akun ditolak (diberi tahu sekali sehari) dan tidak pernah menerima data.
  - Chat yang bukan perintah, chat grup, dan selain teks tidak dijawab dan **tidak disimpan**. Yang disimpan hanya
    perintahnya (tabel `bot_messages`, 90 hari).
  - Batas 20 perintah per 10 menit per nomor; laporan dibuat satu per satu. PDF melebihi batas paket Fonnte
    (`WA_BOT_MAX_FILE_MB`) atau gagal terkirim diganti tautan ke aplikasi. Mode pemeliharaan: hanya Super Admin yang dijawab.
  - Halaman Broadcast, tab **Bot**: alamat webhook untuk Fonnte, langkah pemasangan, jumlah akun bernomor, dan 50
    perintah terakhir beserta statusnya. Mati selama `WA_BOT_ENABLED` belum diisi `true`.
  - **Tahap 2, kalimat biasa dengan AI (pilihan):** aktif hanya bila `WA_BOT_AI_KEY` diisi. Tanpa kunci, semua di atas
    berjalan sama. Chat berawalan "bot", "/", atau "!" yang bukan perintah, misalnya "bot, berapa beban poasia jam 14?",
    dibaca Claude (Anthropic) dan diubah menjadi salah satu perintah di atas; perintah biasa tidak pernah lewat AI.
    - AI hanya memilih perintah. Angka, hak akses, dan PDF tetap dari aplikasi. Yang dikirim ke luar hanya isi
      pertanyaan, daftar nama unit, dan waktu; tidak ada data mesin, nama, atau nomor pengirim.
    - Kunci salah, saldo habis, batas harian tercapai, atau layanan mati: bot menjawab seperti tanpa AI, dan sebabnya
      tertulis di tab Bot bersama model dan jumlah pertanyaan hari ini. Pertanyaan yang dibaca AI ditandai *Dibaca AI*.

### 7.6 Impersonasi (beralih akun)

- Hanya Super Admin aktif; tidak ke Super Admin lain, user nonaktif, diri
  sendiri, atau bertingkat. Konfirmasi kata sandi (kecuali baru dikonfirmasi).
- Maksimal 60 menit lalu kembali otomatis; berhenti total bila admin kehilangan
  role/dinonaktifkan.
- Selama impersonasi diblokir: ubah/hapus profil, kata sandi, 2FA, passkey,
  push device, dan switcher.
- UI: banner impersonasi + Account Switcher (Ctrl+Shift+K).

### 7.7 Akses unit (buka / tutup)

Keputusan user 2026-12-28: aplikasi baru disosialisasikan ke **PLTD Poasia, PLTD Poasia Containerized,
PLTD Wua-Wua, dan PLTD Langara**; hanya unit itu yang terbuka. Unit lain dibuka satu per satu oleh Super Admin.

- Tombol **Buka Akses / Tutup Akses** ada di menu **Unit Pembangkit** (daftar & detail; kolom dan filter
  *Akses*), **khusus Super Admin** dan tercatat di Log Aktivitas. Nilainya `units.is_active`. Manager UL
  yang mengubah data unit tidak mengubah aksesnya.
- Unit tertutup **tidak tampil di mana pun, juga bagi Super Admin dan UP Kendari**: dashboard, pilihan
  filter/dropdown, daftar (mesin, pegawai, pengguna, log, feedback, lokasi absensi, import), monitoring,
  persetujuan, laporan (termasuk gabungan UL dan UP Kendari), broadcast & bot WhatsApp, serta pengingat.
  Pengecualian: menu Unit Pembangkit dan Unit Layanan milik Super Admin, tempat membukanya.
- **Unit Layanan** yang semua unitnya tertutup ikut tersembunyi; UL tanpa unit tetap tampil.
- **Akun** yang hanya bertugas di unit/UL tertutup tidak bisa masuk (sesi yang masih terbuka ikut
  berakhir), tidak ada di Pindah Akun, tidak menerima notifikasi, dan ditolak bot dengan alasannya. Akun
  yang juga bertugas di unit terbuka tetap bekerja di unit itu saja.
- **Tidak ada data yang dihapus atau diubah**: begitu dibuka, akun dan seluruh datanya kembali seperti semula.
- **UP Kendari** (kantor induk) tetap terbuka.
- Satu pintu: `AccessControl::closedUnitIds()` (dipakai `visibleTo()`, `canAccessUnit()`, dst.). Keadaan awal
  diisi migrasi `2026_12_28_230000_open_only_the_socialized_units`.

---

## 8. Kebutuhan Fungsional — Modul Kerja

**Jadwal di semua bidang** (2026-12-31): klik satu sel mengganti statusnya; tekan lalu geser memberi status yang sama
ke semua sel yang dilewati (tetikus; di layar sentuh tetap ketuk supaya tabel bisa digulir). Satu-satunya tanda di layar
adalah **✓**, di baris RENCANA maupun REALISASI; sel tanpa data **kosong**, tanpa angka 1 dan tanpa tanda bulat. Di jadwal
satu baris (Kegiatan Logistik, Pembuatan IK) tanggal yang baru direncanakan kosong berwarna (biru / kuning) dan menjadi ✓
setelah terlaksana. Kode shift, P0–P5, dan menit tetap seperti semula.

**Patrol Check di desktop** (2027-01-02): sel N / T Laporan Patrol Check Pemeliharaan dan Patrol Check Mesin Operasi
(lembar bulanan), sel parameter / N / TN Patrol Check Mesin per shift, dan sel Ya / Tidak / N/A Patrol Check PdM bisa
diisi beberapa sekaligus: tekan lalu geser, ke bawah atau ke samping. Satu geseran hanya mengisi tanda yang sama; geser
dari sel yang sudah tercentang mengosongkannya. Geser **N** atau **Ya** melewati sel yang sudah **T / TN / Tidak**
(temuan dan fotonya tidak hilang); menggantinya tetap dengan klik. Patrol Checklist Logistik sudah begini sejak
2026-12-31. Checklist Patrol Check PdM tetap memakai pilihan OK / NOK / N/A. Layout HP tidak berubah.

Pola umum setiap halaman jadwal/input:
- Filter **Unit / Bulan / Tahun** (desktop), hanya unit yang boleh diakses.
- Tabel ala-Excel; simpan, dan tombol **PDF** & **Excel**.
- Bila belum ada data, halaman menampilkan **isian bawaan** (default/master) dan
  isian itulah yang tercetak di laporan.
- Setiap halaman menyediakan `pdfView()` untuk laporan bulanan.

### 8.1 Operator (modul `operator`)

Layer input lapangan operator — modul tersendiri (bukan sub-Operasi).

| Menu | Fungsi | Siapa |
|---|---|---|
| **Absensi** (presensi) | Absen masuk/pulang dengan lokasi GPS di dalam radius unit (Shift & Non Shift); jadwal kerja mengikuti jendela **absen masuk 1 jam sebelum `jam_mulai` s/d setengah durasi kerja** (khusus **shift Malam** dibuka **pukul 21:00 WITA** malam sebelumnya, sejak 2026-12-01) dan **absen pulang setengah durasi kerja s/d 1 jam setelah `jam_selesai`** (`PresenceRecorder::shiftWindows`; hari `OFF`/belum dijadwalkan tetap bebas waktu dengan catatan wajib) | Operator, Project Leader, seluruh Koordinator/Office/PIC PdM, Staf Operasi/HAR/K3, Harmes, Harlist/ASME (seluruh **Team Leader** tidak memiliki fitur absen). **Izin lokasi (2026-12-04)**: halaman meminta izin lokasi otomatis saat dibuka dan setiap kali browser masih bisa menampilkan permintaan; bila izin situs sudah diblokir, tampil **tombol lokasi bawaan browser** (`<geolocation>`, Chrome 144+) yang saat diketuk memunculkan kembali dialog izin browser — bukan panduan; bila dialog hanya ditutup atau GPS HP mati, izin diminta ulang otomatis pada ketukan berikutnya / saat kembali ke halaman; lokasi terbaca otomatis tanpa muat ulang. Perangkat yang izinnya sudah diberikan tidak melihat perubahan apa pun (`hooks/use-geolocation.ts`, `GeoPermissionHelp`) |
| **Logsheet Mesin** | Satu lembar per mesin per hari; tabel slot waktu × parameter; tombol **Isi Data** → pilih jam → isi parameter → simpan (upsert per slot); **Kirim** mengunci lembar; **Status Mesin** (sejak 2026-12-02): pilihan **OPS** (Operasi), **RSH** (Reserve Shutdown), **FO** (Forced Outage), **MO** (Maintenance Outage), **PO** (Planned Outage), **MB** (Mothballed) per mesin per tanggal — **satu status berlaku untuk semua lembar** mesin itu pada tanggal tsb. (tiap lembar diberi label status); logsheet **hanya dapat diisi saat OPS** (selain OPS form terkunci & simpan ditolak, data yang sudah terisi tetap), keterangan opsional untuk status non-OPS; logsheet lama tanpa status = OPS; **sejak 2026-12-09 alur 2 langkah**: (1) **Status Mesin Hari Ini** — saat operator membuka logsheet hari ini, semua mesin unit tampil dalam satu daftar yang **selalu mulai kosong setiap kali halaman dibuka** (**Belum diisi**, status tersimpan sebelumnya hanya jadi petunjuk "terakhir OPS"), dengan progres (mis. 0/4 terisi), satu ketukan menyimpan status tiap mesin; berpindah mesin/lembar di dalam halaman tidak menanyakan ulang, keluar dari halaman atau muat ulang memulai dari kosong lagi; (2) begitu semua terisi halaman **langsung membuka logsheet mesin OPS** dan pilihan Mesin hanya berisi mesin OPS (mesin non-OPS menyembunyikan input); ringkasan "Status semua mesin: n OPS dari m · Ubah status" membuka daftar lagi kapan saja; tanggal lampau & peran lihat-saja tidak ditanya; **sejak 2026-12-23 status terakhir tetap berlaku** (daftar tidak lagi mulai kosong; di desktop hanya muncul sendiri bila ada mesin yang belum pernah diberi status) dan **sejak 2026-12-25 di HP** logsheet selalu dibuka dari daftar ini dengan status terakhir sudah terpilih: tanpa perubahan cukup **Lanjut isi logsheet**; setiap perubahan status (hari ini) & setiap jam yang disimpan tercatat beserta waktunya (`operator_logsheets.slot_statuses`) sebagai sumber **Jam Pembangkit** & **Jumlah Kali Gangguan** | Operator & PL tulis; TL/Koordinator/Manager UL lihat |
| **Start Stop Engine** | Catat start/stop mesin beserta penyebab; stop karena gangguan = Jumlah Kali Gangguan | Operator & PL |
| **Opname BBM** | Per unit + tanggal: **Opname Fisik** (tangki Storage & Setlink: cm, liter) dan **Opname Administrasi** (tangki Service: cm, liter; Flowmeter BBM per mesin: stand awal, stand akhir, pemakaian) | Operator & PL tulis; TL/Koordinator/Manager UL lihat |
| **Opname Pelumas** | Per unit + tanggal, tiap jenis pelumas unit: stand awal, stand akhir, sub total | idem |
| **Opname kWh** | Per unit + tanggal: kWh Produksi, kWh PS, Susut Trafo (nama kWh, stand awal, stand akhir, sub total) + ringkasan kWh PSST, kWh netto, SFC bruto & netto (§10.2) | idem |
| **Lembar Mutasi** | Lembar serah terima shift: mesin (**level tangki bahan bakar dalam cm** dan **tambah pelumas dalam liter** — angka, tanpa centang ✓ sejak 2026-11-24; level pelumas, status operasi/standby/gangguan); bagian **Gangguan Feeder / Start-Stop Mesin** menampilkan start/stop mesin pada jam shift itu **otomatis dari menu Start Stop Engine** (pagi 08–16, sore 16–22, malam 22–08 WITA; `MutasiStartStop`), ikut tercetak di PDF & Excel, di samping kejadian lain yang diketik; bagian **Gangguan Mesin** menyinkronkan otomatis sesuai jendela jam/shift (`MutasiShiftWindow`): **temuan tidak normal (`TN` checklist & `T` bulanan) Patrol Check Mesin** lengkap dengan tindak lanjut `[FLM]`/`[CM]` (`MutasiPatrolFindings`), **temuan Monitoring FLM** (`MutasiFlmFindings`), dan **laporan Kondisi Abnormal & Gangguan** (`MutasiAbnormalFindings`, termasuk gangguan lintas shift) agar ikut diserahterimakan, juga tampil di desktop, HP, PDF & Excel; **Catatan Meeting Shift** (sejak 2027-01-02): kotak isian bebas (opsional, maks. 3.000 huruf) tepat di atas tanda tangan Regu Penyerah / Regu Penerima, di desktop, HP, PDF & Excel, terpisah dari kolom *Catatan* di kanan atas; lembar shift baru selalu mulai kosong; **Serah Terima Tugas disederhanakan memakai tanda tangan barcode QR terverifikasi** (2026-11-28): tanda tangan penyerah (`ms{id}`) & penerima (`mt{id}`) digenerate **otomatis sebagai QR barcode berlogo PLN (`SignatureQrService`)** yang tertaut ke halaman verifikasi publik `/verifikasi-ttd/{ref}/{token}` (tampil inline di web, PDF, pratinjau mobile, & Excel tanpa bergantung URL storage lokal), penyerah klik **Serahkan** (mengirim notifikasi in-app/push + masuk kotak **Persetujuan** regu penerima) dan regu penerima cukup klik **Terima Tugas** sekali untuk mengunci lembar; di **layout HP** hanya tampil tombol penuh **Export PDF (Pratinjau)** yang membuka halaman pratinjau render PDF (`/operator/mutasi/{mutasi}/preview`); **Status mesin dari Logsheet Operator** (sejak 2026-12-02): setiap mesin menampilkan label status yang ditandai di logsheet tanggal itu (**OPS / RSH / FO / MO / PO / MB**, logsheet tanpa tanda = OPS) di halaman (desktop, HP & tampilan kertas) dan PDF; lembar mutasi **baru** mengisi status operasi/standby/gangguan otomatis darinya (OPS→operasi, RSH/MB→standby, FO→gangguan; MO/PO mengikuti lembar sebelumnya), lembar tersimpan tidak diubah (`MutasiMachineStatus`, prop `logsheet_status`) | Leader Shift / PL / TL tulis; operator biasa lihat |
| **Jadwal Shift** | Satu lembar per unit + bulan: Kerja Shift (regu A–D) & Non Shift (Project Leader, seluruh Koordinator/Office/PIC PdM, Staf dengan `operator.presensi`, Harmes/Harlist/ASME); kuas kode + klik/geser sel; **Isi Otomatis**; seluruh **Team Leader** tidak masuk daftar Jadwal Shift; **khusus role `Super Admin`** memiliki akses penuh untuk mengubah status kehadiran pegawai langsung pada sel Jadwal Shift (`Tidak Hadir` ↔ `Hadir` / `Hadir, terlambat`, di desktop maupun HP) yang otomatis menyinkronkan rekap kehadiran, `% Hadir`, PDF, Excel, dan tercatat di Log Aktivitas. Jam masuk shift **Malam** yang diketik sore/malam (mis. 23:40) tersimpan pada **malam sebelum** tanggal kerja, sama seperti absen pegawai sendiri dan Monitoring User (2026-12-24). Di HP satu tanggal ditampilkan sekaligus: pindah hari dengan tombol ‹ › atau ketuk tanggal untuk membuka kalender; tidak memakai panel deretan tanggal (keputusan user 2026-12-24) | Koordinator Operasi, PL (tulis jadwal); Operator, TL Operasi/Ophar, Manager UL (lihat); **Super Admin** (tulis jadwal & koreksi status kehadiran) |
| **Pengajuan Absensi** | Izin (maks. **1 kali per bulan** per pegawai; yang ditolak/dibatalkan tidak menghabiskan kuota), sakit, cuti, **tukar shift** (2026-11-24: cukup pilih tanggal & rekan yang ditukar — tanpa batasan jadwal, tanpa tanggal balasan, alasan opsional; pengajuan masuk ke akun rekan untuk dikonfirmasi lalu disetujui TL; setelah disetujui **shift keduanya pada tanggal itu ditukar**, mis. Pagi ⇄ Sore), lampiran; pengajuan operator & non-shift non-HAR disetujui **TL Operasi** (`operator.pengajuan.approve_operasi`, juga PL & Koordinator Operasi), pengajuan role/staf Pemeliharaan/HAR (Harmes, Harlist, ASME, Staf/Koordinator HAR) disetujui **TL Pemeliharaan** (`operator.pengajuan.approve_har`; unit TL Ophar oleh **TL Ophar**, containerized oleh **Project Leader**) | Semua pemegang `operator.presensi` yang terdaftar pada roster (Operator, PL, Koordinator/Office/PIC PdM, Staf, Harmes/Harlist/ASME) |
| **Form Lembur (SPKL)** | Pilihan *Lembur (SPKL)* di halaman Pengajuan Absensi (2026-12-28), format SPKL milik MKP. Isi: hari kerja / hari libur (disarankan dari Jadwal Shift), karyawan yang ditugaskan (maks. 15, pembuat ikut terpilih dan boleh dilepas), uraian, sasaran, alasan, mulai & jam selesai (maks. 24 jam; lewat tengah malam otomatis selesai besok), dan hasil pekerjaan (boleh menyusul). **Tanda tangan berurutan**: Koordinator bidang pembuat (tanpa Koordinator, atau bila Koordinator sendiri yang lembur: Project Leader, lalu Team Leader) → hasil pekerjaan diisi pembuat / yang ditugaskan → Team Leader bidang itu → Manager UL. Koordinator yang membuat form untuk timnya langsung dianggap menugaskan. Penolakan wajib beralasan dan form bisa diajukan ulang; pembuat dapat membatalkan sebelum selesai. Nomor otomatis per unit per bulan, mis. `07/XI/UWW/2026` (`SpklNumber`); nomor yang ditolak / dibatalkan tidak dipakai ulang. Satu orang tidak bisa berada di dua SPKL pada jam yang sama. PDF memuat gambar tanda tangan dari Data Pegawai; yang belum punya tercetak "Disetujui secara digital". Jadwal Shift dan kehadiran tidak berubah | Pembuat: sama dengan Pengajuan Absensi. Penanda tangan: hanya pegawai di langkah itu; Super Admin memantau |
| **Resume Statistik** / **Monitoring User** | Kehadiran, tukar shift, jam kerja, dan pekerjaan per pegawai (pegawai hanya melihat dirinya; pengawas unit melihat semua anggota roster). Di desktop pengawas melihatnya sebagai tabel bernama **Monitoring User**; jam datang & jam pulang dikoreksi khusus **Super Admin** (§8.10) | Semua pemegang `operator.presensi`, PL, pengawas (`operator.absensi.view`) |

Detail Logsheet:
- **Form logsheet per jenis mesin** (keputusan user 2026-11-21): setiap mesin memakai satu
  **Template Form Mesin** (`logsheet_templates`, `machines.logsheet_template_id`); mesin tanpa template
  memakai template **bawaan**. Template menentukan:
  - **parameter** (`logsheet_parameters.template_id`) dengan judul kolom bertingkat **Grup → Nama → Sub**
    (mis. Temperature Stud Main Bearing → Bank A → 1–9; kolom berurutan berjudul sama digabung), satuan,
    baris acuan **Normal / Min-Alarm / Max-Trip**, dan **jenis input**: Angka (`value`), Teks (mis. "MAX -2")
    atau Pilihan (mis. L/N/H) — keduanya di `operator_logsheet_readings.value_text`;
  - **jam pembacaan** (slot waktu, mis. setiap jam 01:00–24:00);
  - **lembar** (keputusan user 2026-11-22, `logsheet_templates.sheets`, `logsheet_parameters.sheet_key`): satu
    form bisa terdiri dari beberapa lembar, masing-masing dengan nama, label interval ("Setiap Jam",
    "Setiap 2 Jam"), jam pembacaan sendiri, dan opsional baris **MIN / MAX / RATA2** (dihitung otomatis dari
    isian angka). Operator memilih lembar lewat tab (desktop); di **HP**, unit yang punya beberapa lembar lebih
    dulu menampilkan **pilihan interval** (mis. Setiap Jam / Setiap 2 Jam, dengan jumlah jam
    terisi), lalu daftar jam lembar itu (tombol **Ganti** untuk kembali); unit satu lembar langsung menampilkan
    daftar jam. Simpan, PDF & Excel per lembar, dan
    menyimpan satu lembar tidak menghapus lembar lain pada jam yang sama. Template satu lembar tampil seperti
    biasa (tanpa tab);
  - **item awal Patrol Check Mesin** (opsional; kosong = daftar bawaan; lembar tersimpan tidak berubah).
- Template bawaan **Cummins (Containerized)** = set lama (Load, Coolant Temp 1/2, Lube Oil Temp/Press,
  Winding Temp L1–L3, TEG Battery, Ampere R/S/T, Cos Phi, Hour Meter, Freq, TEG, KVAR, kWh Meter, Flow
  Meter IN/OUT, Daily Tank Level, Bearing Generator Temp; slot 01:00–24:00 + 17:30, 18:30, 19:30, 20:30,
  21:30) — tampilan, PDF & Excel-nya tidak berubah.
- Template **Mirrlees (PLTD Poasia)** — "Laporan Isian Data Operator Lokal & CCR", tujuh lembar (revisi 2026-12-01);
  dipakai mesin PLTD Poasia (MIRRLEES #1, #2, #4, #5):
  1. **Logsheet Lokal 01 — Setiap Jam** (01:00–24:00, baris **MIN / MAX / RATA2**): **Beban** (kW 1500/1300/2860 —
     satu-satunya lembar dengan inputan Beban), Jam Operasi, BBM (HSD/MFO) yg digunakan (pilihan), Speed (RPM),
     Actuator Governor (%), Exhaust Temperature Bank A (A1–A8) & Bank B (B1–B8) + T/C (Turbine Speed, Temperature),
     Jacket Water In/Out, L/O Before & After Filter, Lub Oil T/C Press, Jacket Water Press, Charge Air Press, Inter
     Cooler Udara (Press In, Temp In/Out) & Raw Water (Press Out, Temp In/Out), **Flow Meter (IN, OUT)**, dan
     **Stand kWh Incoming (Export, Import)**. Catatan acuan Exhaust ("Pada beban 1900 - 2300 kw …") digabung satu sel
     di atas A1–B8 seperti form (halaman, PDF & Excel); acuan teks panjang lain (mis. "Pembacaan langsung" Back
     Wash) juga digabung, angka pendek tetap per kolom.
  2. **Logsheet Lokal 02 — Setiap Jam** (01:00–24:00, baris **MIN / MAX / RATA2**): Temperature Stud Main Bearing
     Bank A & B (1–9), Temp. Ruangan, Temp Crankshaft Flywheel, Oil In To Engine, Oil Out Engine, Level Oli
     Mesin/Carter (Run, Stop — teks), Filter Auto Back Wash (IN, OUT), Level Expansion Tank (L/N/H); tanpa
     inputan Beban dan tanpa Trafo / Level Oil / Temp Oil; Normal/Alarm/Trip dari form.
  3. **Logsheet Lokal 03 — Setiap 2 Jam** (01:00, 03:00 … 23:00): Temperature Cam Shaft Door & Temperature Crank
     Shaft Door Bank A (A1–A8) & Bank B (B1–B8) (62/57/75 °C), Press C O C (5/3/7 bar), Press T Service Udara
     (26/20/30 bar); tanpa Beban, Autonic B1, Press Cooling Tip, maupun Kondisi Asap Silencer & Extraction;
     baris **MIN / MAX / RATA2**.
  4. **Logsheet Lokal 04 (Cylinder Head) — Setiap 2 Jam** (01:00, 03:00 … 23:00, tanpa inputan parameter Beban):
     Temperature Cylinder Head Bank A (A1–A8) & Bank B (B1–B8).
  5. **Logsheet Lokal 05 (Alat Bantu) — Setiap 2 Jam** (02:00, 04:00 … 24:00, baris **MIN / MAX / RATA2**):
     L/O PHE Mesin 01/02/04/05 (Lube Oil IN/OUT, Raw Water OUT), J/W PHE Mesin 01/02/04/05 (Jacket Water IN/OUT,
     Raw Water OUT), Tangki BBM HSD Service Tank 1–2, T. Udara Storage, Radiator (CWP Press IN/OUT, Jml. Fan Ops),
     Battery Charge Output 110 Volt & 24 Volt (Amp, Volt), dan Auxiliary (PS) (Amp, Volt) beserta Normal / Min-Alarm /
     Max-Trip dari form.
  6. **Logsheet CCR 1 — Setiap Jam** (01:00–24:00): Power (MVA, MW, kVAR), Cos Q, Tegangan & Current 6.3 kV dan
     20 kV (U/V/W & R/S/T), Temperature (Winding U/V/W, Bearing NDS/DS, J/W, L/O), Excitasi AVR (Arus, Teg.), Freq (Hz),
     RPM, serta **kWh PS**, **kWh 20 kV**, dan **kWh 6.3 kV** (masing-masing sub **kWh** & **kVAR**).
  7. **Logsheet CCR 2 (Penyulang Outgoing) — Setiap Jam** (01:00–24:00): Coupling Andonohu, Feeder Express 5,
     Feeder Teluk, Feeder Express 1 (masing-masing kW, kVAR, Current R/S/T), Aux Trafo, dan Teg. Busbar (kV).
- Template **MaK (PLTD Wua-Wua)** (`mak-pltd-wua-wua`, 2026-12-09) — form SMT-FM-KIT-01.05 "Logsheet Mesin MaK",
  sama untuk semua mesin PLTD Wua-Wua (MAK #1–#5), tiga lembar **setiap jam 00:00–23:00**:
  1. **Logsheet 1 (Mesin)**: Load Delivery (kW, kode `LOAD`), Fuel Rack Cyl.1–8, Exhaust Gas Temperature Cyl.1–8,
     Governor (Load Limit, Speed Indicator Setting), Cooling Water (CW & JW Temperature: Press/In/Out), Lub Oil
     (Press Back Wash In/Out/ΔP, Temp. Panel Press/In/Out), RPM (600), Lub Oil Temp. Engine (Press/In/Out), Voltage
     Source (Amp. 110, Teg 24), Charge Air (Air Temp. Bef. Cooler, Engine Inlet Temp.), Viscosense (cSt).
  2. **Logsheet 2 (Panel)**: KWH Meter (kode `KWH_METER`), KWH KIT, KWH Auxiliary, KWH PS, Stand Flowmeter &
     Pemakaian HSD/MFO, SFC, R. Hours of Engine, Voltage & Current L1–L3, KVAR, Exciter (Amp., Volt), Generator
     (Bearing/Inlet Air/Outlet Air/Winding Temp.), Cos φ, Fuel (Press, Temp In).
  3. **Logsheet 3 (Mesin)**: Beban, Temperature Cylinder Head / Crankcase Door / Camshaft Door Cyl. 1–8, Arus
     (Pompa JW, Pompa CW, Elmot Radiator No. 1–3).
  Data logsheet Wua-Wua sebelumnya (template Cummins) tetap tersimpan dan tetap dibaca rekap Beban/kWh.
- Template **Cummins (PLTD Poasia Containerized)** (`cummins-pltd-poasia-containerized`, 2026-12-24): salinan
  template bawaan khusus mesin unit ini, dengan sub kolom **IN** dan **OUT** di Coolant Temp (1 | 2 | IN | OUT).
  Satu lembar, tampilan halaman, PDF & Excel-nya sama dengan template bawaan (`LogsheetTemplate::hasFlatHead()`).
  Bacaan logsheet lama unit ini ikut dipindah ke template barunya. Template bawaan tetap dipakai unit lain yang
  belum punya template sendiri dan tidak berubah.
- **Logsheet satu lembar untuk semua mesin** (user 2027-01-01, PLTD Langara): form **Beban Mesin dan Penyulang**
  (FMKD-306-14.2.1-Ff Rev. 01, template `beban-mesin-penyulang-pltd-langara`) diisi **sekali per jam untuk seluruh
  mesin** (01:00–24:00), bukan per mesin. Kolomnya: beban MAN #1–2, Caterpillar, Cummins #1–2, Mitsubishi #1–2,
  TOTAL (kW), Feeder Langara dan Feeder Munse (Load, R, S, T), TEG., FREQ., KET.
  - Di halaman Logsheet Operator (desktop & HP, operator & peninjau) unit ini mendapat pilihan **Per Mesin |
    Beban Mesin dan Penyulang**, lengkap dengan jumlah jam terisi. Unit lain tidak berubah.
  - Tidak memakai status mesin: tanpa Langkah 1 dan tetap bisa diisi saat mesin tidak beroperasi. Kunci jam 90 menit,
    koreksi, mode koreksi, dan hak akses sama dengan logsheet per mesin.
  - **TOTAL** terisi sendiri dari beban mesin saat diketik dan masih dapat diubah.
  - PDF & Excel memakai kop form aslinya; ekspor "Semua Mesin" PLTD Langara ikut memuat lembar ini di akhir.
  - Ditandai `logsheet_templates.unit_id`; isiannya di `operator_unit_logsheets` & `operator_unit_logsheet_readings`,
    terpisah dari logsheet per mesin. Karena itu Beban Tertinggi, Jam Mesin, kWh, kepatuhan, pengingat, dan monitoring
    tetap dihitung dari logsheet per mesin saja.
- **Halaman Review Logsheet** (user 2027-01-01; Super Admin, TL, Koordinator Operasi, peninjau; desktop), urut dari atas:
  Review harian unit → tabel **Kondisi Mesin** → mesin yang dibuka → lembar & parameternya.
  - Tabel Kondisi Mesin dikelompokkan **Beroperasi / Tidak beroperasi (4 RSH) / Belum ada status** (mode UL: per unit),
    satu baris per mesin: status dengan kepanjangannya, jam terisi, beban puncak, shift, pengisi & jamnya, keterangan.
  - Tanpa memilih mesin, yang terbuka adalah mesin **beroperasi** pertama, bukan mesin pertama menurut abjad.
  - **Semua lembar tampil sekaligus** dengan semua parameternya (prop `review_sheets`); tab di atasnya untuk melihat satu
    lembar saja. Parameter tetap tampil saat mesin berhenti: jam kosongnya diringkas menjadi satu baris
    ("01:00 – 24:00 RSH"). Mode koreksi tetap mengisi per lembar.
  - **Tanda tangan logsheet hanya ada di PDF**, tidak di halaman (operator maupun peninjau, desktop & HP).
- Kode parameter **LOAD** (beban) — serta **L01_BEBAN** Lokal 01 PLTD Poasia — dibaca Beban Tertinggi Operasi dari semua template; **KWH_METER** (dan **L01_KWH_INCOMING_EXPORT** pada Lokal 01 PLTD Poasia) untuk
  ringkasan kWh Meter Akhir.
- **Template Form Mesin** (menu Master Data, `/operator/template-logsheet`): Super Admin (`setting.manage`)
  membuat (kosong atau salin template lain), mengubah parameter (per lembar), lembar & jam (tambah/hapus lembar,
  nama, interval, baris MIN/MAX/RATA2), item patrol check, memilih mesin yang
  memakainya, dan menghapus template yang belum dipakai; pemegang `operasi.master.view_any` hanya melihat.
  Parameter yang sudah berisi data tidak dihapus, hanya dinonaktifkan.
- Shift A–D; di HP shift terisi otomatis dari regu pada Jadwal Shift (atau regu
  pegawai).
- Status draft → submitted; lembar terkirim tidak bisa diubah operator.
- **Jam yang sudah lewat terkunci** (keputusan user 2026-11-24, diperpanjang 2026-12-02): setiap jam pembacaan bisa diisi sampai
  **1 jam 30 menit (90 menit) setelah jamnya** (WITA; `LogsheetController::LOCK_AFTER_MINUTES`), mis. jam 05:00 terkunci pukul
  06:30; tanggal yang sudah lewat terkunci seluruhnya. Sel terkunci tampil hanya-baca (ikon gembok) di desktop,
  kartu jam di HP bertanda "Terkunci", dan server menolak penyimpanan jam terkunci. **TL Operasi, TL Ophar,
  Project Leader** (izin `operator.logsheet.correct`, migrasi `grant_operator_logsheet_correct_permission`) dan
  Super Admin dapat **membuka kunci untuk koreksi** — TL kini dapat mengubah logsheet (sebelumnya hanya melihat).
  **Sejak 2026-12-05 Koordinator Operasi juga dapat** (migrasi `grant_operator_logsheet_correct_to_koordinator_operasi`),
  dan pembukaan kunci memakai tombol eksplisit: jam yang lewat tetap tampil terkunci bagi semua akun; Super Admin /
  TL / Koordinator Operasi / Project Leader melihat bar "N jam sudah terkunci" dengan tombol **Buka Akses Koreksi**
  (desktop & HP) → "Mode koreksi aktif", lalu **Kunci Kembali** untuk menutup. Server tetap menolak jam terkunci
  bagi operator biasa, kecuali selama mode koreksi semua unit dibuka.
- **Mode koreksi semua unit** (keputusan user 2026-12-24, khusus Super Admin): tombol **Buka Mode Koreksi Semua Unit**
  membuka jam terkunci bagi **operator di semua unit** sekaligus, tidak hanya bagi akun yang membukanya. Setiap operator
  tetap hanya mengisi unitnya sendiri dan melihat bar kuning "Mode koreksi terbuka untuk semua unit" (sejak kapan, oleh
  siapa). Operator hanya mengoreksi jam yang sudah terkunci (termasuk status mesin per jam); jam berjalan diisi seperti
  biasa. Mode ini tetap terbuka sampai Super Admin menekan **Tutup Mode Koreksi**; pembukaan dan penutupannya tercatat
  di Log Aktivitas. TL, Koordinator Operasi, dan Project Leader tetap membuka koreksi hanya di halamannya sendiri; akun
  peninjau tetap tidak bisa menulis. Operator yang halamannya sudah terbuka perlu memuat ulang halaman.
  Tanggal bawaan halaman logsheet mengikuti tanggal **WITA** (sebelumnya UTC, sehingga pukul 00:00–08:00 WITA
  terbuka tanggal kemarin).
- Ekspor PDF & Excel untuk Logsheet, Lembar Mutasi, Jadwal Shift, Start Stop Engine dan
  Opname (BBM, Pelumas, kWh).
- **Tampilan desktop: tabel sebulan → Detail** (2026-12-23, semua akun): Logsheet Operator,
  Opname BBM/Pelumas/kWh dan Lembar Mutasi dibuka sebagai tabel satu bulan (satu baris per hari;
  Mutasi per shift) dengan Unit · Bulan · Tahun dan saringan status. Klik baris / **Detail**
  membuka lembarnya; di atas lembar ada "Daftar {bulan}" serta Hari/Shift sebelumnya–berikutnya.
  Pengisi mendapat tombol "Isi hari ini" / "Isi shift sekarang"; tombol **Approve** logsheet ada di
  tabelnya. Tautan yang menyebut tanggal (pengingat, notifikasi, Persetujuan) langsung ke lembar.
  Tampilan HP tidak berubah.

Detail Opname (BBM, Pelumas, kWh):
- Nama baris diambil dari **master per unit** (setiap unit berbeda): Tangki BBM
  (dikelompokkan menurut jenis tangki; tanpa jenis = Storage; tangki Transfer
  tidak di-opname), Jenis Pelumas, dan kWh Meter (kWh Produksi & PS memakai nama
  mesin selama unit belum mengisi master kWh Meter; Susut Trafo wajib dari master).
  Tangki **PLTD Langara** (data user 2027-01-01): 11 tangki bulanan (Storage,
  T-1 … T-11); tangki tiap mesin sengaja tidak dimasukkan (keputusan user).
- Stand awal otomatis = stand akhir baris yang sama pada opname sebelumnya;
  sub total = stand akhir − stand awal (dihitung, tidak disimpan).
- **Opname Pelumas mengisi bab pelumas & TUG 9 Pelumas** (Ikhtisar Sentral, BA Fisik, Rekap Pelumas, Pelumas, Rincian Pelumas, dan TUG 9 Pelumas di Laporan Operasi — diperbarui 2026-12-28). Stand dibaca sebagai stok: turun = pemakaian, naik = penerimaan (tidak dihitung). Stand yang hanya pernah naik dibaca sebagai counter: naik = pemakaian. Opname dicatat per jenis, bukan per mesin, sehingga angkanya masuk kolom **Semua mesin** (dan pada TUG 9 Pelumas laporan membentuk lembar `SEMUA MESIN (OPNAME PELUMAS)` per unit), atau ke mesinnya bila jenis itu hanya dipakai satu mesin. Saldo awal dan penerimaan memakai opname hanya bila Persediaan Pelumas kosong. Jenis + tanggal yang sudah diisi di Pemakaian Pelumas (Input Laporan Operasi) tetap memakai isian itu dan tidak pernah mengubah data opname operator.
- **Opname kWh mengisi Stand kWh Harian & seluruh turunan kWh** (2026-12-28): `KwhOpname` menarik bacaan `operator_opnames` (`jenis = kwh`) secara *read-only* ke **Stand kWh Harian** di Akses Pengusahaan Operasi serta seluruh turunannya (**Stand kWh Meter TP**, **kWh Rekap**, **Energi Dibangkit**, **Energi Pemakaian Sendiri**, **SFC**, **SFC Netto**, **Ikhtisar Sentral**, **Data Kinerja Termal**, **NERC-GADS**). Isian manual di Pengusahaan selalu menang dan tidak pernah menulis balik ke `operator_opnames`; sel yang tidak diubah dari opname tidak membuat baris duplikat sehingga tetap *live-sync*.
- **TUG 9 BBM & turunan BBM** (2026-12-28): `PemakaianBbmSheet::effectiveReadings()` memakai isian tersimpan `operasi_pemakaian_bbm` lebih dulu, lalu mengisi tanggal yang kosong secara *read-only* dari **Stand Flow Meter BBM** (termasuk **Opname BBM** operator) untuk **TUG 9 BBM**, **SFC/SFC Netto**, **Ikhtisar Sentral**, **Data Kinerja Termal**, **Perincian/Rekap BBM**, **Persediaan BBM**, dan halaman laporan pembangkit.
- Satu lembar per unit + tanggal + jenis (`operator_opnames.data` JSON); lembar
  dikosongkan seluruhnya = dihapus.

### 8.2 Operasi — Akses 1 (Laporan Project)

**Jadwal (12):** **Jadwal Kegiatan Operasi** (harian, mingguan, bulanan & non rutin —
baru 2026-11-25, `operasi/jadwal/kegiatan`, `operasi_jadwal_kegiatans`) · Jadwal FLM ·
Program 5S 5R · **Patrol Check** (baru 2026-12-02, `operasi/jadwal/patrol-check`, `operasi_patrol_check_jadwals`: 1 shift 1 kali per regu A–D, Isi Otomatis dari Jadwal Shift, realisasi otomatis dari input Patrol Check Mesin, pengingat ke operator regu yang bertugas) · Meeting Shift · Inventarisasi Tools & Material Operasi · Pembuatan IK ·
Pembuatan Data Teknis Pembangkit · Pemeriksaan Instalasi Blackstart · Commissioning
Test Mesin · Commissioning Test Peralatan Non Mesin · Pelaksanaan Performance Test Mesin.

**Input (10):** Kondisi Abnormal & Gangguan · Instruksi Kerja (IK) · Material &
Peralatan · Permit to Work (PTW) · Monitoring FLM · Patrol Check Mesin · Checklist
Commissioning Test Mesin · **Performance Test Mesin** (satu data dengan Jadwal
Pelaksanaan Performance Test Mesin) · Program 5S 5R Pengoperasian KIT · **Input Data
Aplikasi Pembangkit** (baru 2027-01-02).

- **Laporan Input Data Aplikasi** (2027-01-02, layout dari user): lembar yang sama untuk Operasi, Pemeliharaan,
  PdM, dan Logistik. Satu baris per aplikasi, satu kolom per tanggal; tanggal yang datanya sudah diisi ditandai,
  lalu Target, Realisasi, dan A. Kinerja terhitung sendiri (Target kosong = jumlah hari dalam bulan).
  - Lembar baru berisi NAVITAS, MAXIMO, OMAMO, dan DATA KOMPAK (Logistik: ELIPS) ditambah baris kosong sampai 6;
    nama bisa diubah dan baris bisa ditambah. Hanya baris bernama yang disimpan, dan baris yang sudah ditandai
    wajib bernama. Tanpa foto eviden.
  - Desktop dan HP memakai tampilan lembar Logistik (`LogistikJadwalSheetPage`), dengan Simpan, PDF, dan Excel.
    PDF: kop Jasa Pendukung Teknis 6 KIT, kepala tabel oranye, angka 1 di tiap tanggal yang diisi.
  - Data `input_aplikasis` (kolom `module`: operasi, har, pdm), controller `InputAplikasiController` per modul dari
    `BaseInputAplikasiController`. Logistik tetap di `logistik_jadwal_rows` (`input-aplikasi`).
  - Masuk ke Laporan Project tiap bagian, ke Resume Statistik (Operasi dan Pemeliharaan; laporan PdM dan Logistik
    tidak punya resume), ke Monitoring, dan menjadi realisasi kegiatan yang namanya memuat "aplikasi" di Jadwal
    Kegiatan bagian itu.
  - Izin: lihat dengan izin input atau laporan modulnya, simpan dengan izin input modulnya.
- **Commissioning Test & Performance Test per bulan** (2026-12-05): kedua jadwal tetap tahunan
  tetapi **satu kolom per bulan** (12 kolom, bukan 48 minggu) — Commissioning: 1 rencana per
  mesin per bulan dengan satu beban (memilih beban lain pada bulan yang sama menggantikan beban
  sebelumnya; data ganda lama dibaca 100% > 75% > 50%). **Performance Test** (2026-12-28): beban
  50, 75, dan 100% boleh berada di bulan yang sama dan terisi sekaligus dengan satu klik; pilihan
  *Satu beban* untuk mengisi satu kotak saja. Resume dan pengingat tetap menghitung satu mesin satu
  kali per bulan. **Realisasi di Resume dibaca dari baris REAL** (2026-12-31): mencentang beban pada bulan
  yang sudah berjalan ikut mencentang REAL, dan REAL tetap bisa dihapus bila uji batal. Beban di bulan
  yang belum berjalan dianggap rencana. Bulan yang bebannya terisi tetapi REAL-nya kosong disebut di
  atas tabel, dengan tombol *Isi realisasi*. Kunci tersimpan berupa nomor bulan `"1".."12"`; data minggu lama (`"8-3"`) otomatis
  dibaca sebagai bulannya (trait `HasMonthlyLoadPlan`) dan tersimpan sebagai bulan saat disimpan
  ulang. PDF, Excel, HP (strip 12 bulan), Laporan Operasi, Resume Statistik dan pengingat
  (`ScheduleCatalog` match `month`, pengingat tanggal 1) mengikuti.
- **Monitoring Patrol Check Operasi** (2026-12-05): input Patrol Check Mesin format **Bulanan**
  (tanda N/T, termasuk ejaan lama "normal"/"TN") kini terhitung di Monitoring Patrol Check
  (total pengecekan, normal, temuan) dan tabel baru **Hasil Input Patrol Check Mesin** per
  mesin (hari diisi, pengecekan, normal, tidak normal, terakhir, tautan input). Realisasi
  Jadwal Patrol Check regu ikut terisi bila hari itu ada tanda N/T tanpa catatan shift
  (`PatrolCheckJadwalSync`).
- **Performance Test Mesin** — daftar mesin diambil dari **Master Data Mesin**
  (mesin aktif unit terpilih) selama unit/tahun itu belum punya jadwal tersimpan;
  mengganti filter unit/tahun memuat ulang mesinnya (tidak lagi nama contoh
  statis "MESIN#01 / CUMM #6"). Jadwal yang sudah disimpan tetap memakai baris
  tersimpannya.
- **Jadwal Pelaksanaan Commissioning Test Mesin Pembangkit** (`operasi/jadwal/commissioning-test`, `operasi_commissioning_tests`) —
  dirombak menjadi **matriks tahunan per minggu** (sejak 2026-12-05 menjadi **12 kolom bulan**, lihat di atas; dahulu 12 bulan × 4 minggu = 48 minggu,
  kolom `NO`, `MESIN PEMBANGKIT`, `BULAN` → `UJI BEBAN` 50% / 75% / 100%, `JUMLAH`,
  baris `TOTAL` sorotan biru, serta tabel rekap bawah kiri `NO | NAMA MESIN PEMBANGKIT | UJI BBN | DATA`).
  Struktur tabel `operasi_commissioning_tests` diperbarui (`unit_id`, `machine_id`,
  `year`, `no_urut`, `nama_mesin`, `section`, `beban_50`, `beban_75`, `beban_100`,
  `realisasi`, `keterangan`, `sort_order`, `input_by`); data mesin ditarik
  **otomatis dari Master Data Mesin** aktif unit (`machine_id` → `machines`, lengkap
  dengan tombol **Muat Master Mesin** & pilihan mesin di dialog tambah, tetap
  mendukung baris custom). Terintegrasi penuh dengan PDF landscape, Excel berlogo
  PLN/MKP, Monitoring Kelengkapan Tahunan (`InputCatalog`), Pengingat Jadwal
  (`ScheduleCatalog`), serta Laporan Project Operasi (`#sec-4-11` &
  `OperasiReportSections`). Input terpisah **Checklist Commissioning Test Mesin**
  (`operasi/input/checklist-commissioning-mesin`, `operasi_checklist_commissioning_mesins`)
  tetap utuh.
- **Jadwal First Line Maintenance (FLM) Operator** (`operasi/jadwal/flm`, `operasi_flm_jadwals`) —
  matriks harian `FLM RUTIN` dan `FLM NON RUTIN` (`mark`, `minutes`, `shift`);
  khusus baris jadwal shift (`row_type = shift`) memakai mekanisme **kuas kode Shift
  `A–D` / `Hapus`** lengkap dengan klik/geser (*drag-paint*) sel tanggal & pintasan
  keyboard `A/B/C/D`/`Backspace` (selaras dengan Jadwal Shift Operator), chip pilih
  cepat `Shift A–D` pada tampilan mobile (`MobileDayValuesForm`), serta tombol
  **Isi Otomatis** (`operasi.jadwal.flm.auto-fill`) yang mengisi jadwal shift **FLM
  Rutin** dari data **Shift Pagi (`P`)** pada Jadwal Shift unit yang sudah tersimpan
  (tanpa menimpa baris `REALISASI`, `Waktu tentatif`, maupun `FLM Non Rutin`).
  Kolom isian menit *Waktu tentatif* dilebarkan, dan semua isian (menit, huruf shift, tanda) ikut tersimpan (2026-12-28).
- **Jadwal Pelaksanaan 5S5R** (`operasi/jadwal/program-5s-5r`, `operasi_5s5r_jadwals`) —
  pelaksana bawaan ditarik otomatis dari **operator aktif tiap shift (Regu A–D)**
  pada unit terpilih (`employee_id`, `shift`, Leader Shift lebih dulu), dan
  **dapat di-custom** per baris (pilih operator shift / pegawai unit lainnya
  maupun ketik pelaksana custom bebas, plus tombol **Muat Operator Shift**,
  **Isi Otomatis (Shift Pagi)** sesuai Jadwal Shift **1 kali 1 hari di Shift Pagi**
  via `ShiftScheduleLookup::morningShiftDays` — hanya mengisi baris
  `RENCANA` pada hari kerja Shift Pagi `hitung_hadir = true` tanpa mengubah `REALISASI`,
  dan **Tambah Custom** di desktop & HP), **tanpa kolom `Shift` terpisah** di tabel,
  PDF, maupun Excel karena sudah diwakili oleh kolom **Pelaksana**. Pemberitahuan
  dan pengingat dikirim ke operator shift yang bertugas, dan segera dianggap
  selesai (`completed`) bagi seluruh anggota regu tersebut apabila minimal satu
  operator pada shift/regu yang sama telah menginput Program 5S 5R pada hari itu.
  Terintegrasi ke PDF, Excel, pengingat jadwal personal (`ScheduleCatalog`), dan Laporan Operasi/K3.

Detail penting:
- **Kondisi Abnormal & Gangguan** — indikasi, tanggal, abnormal/gangguan + durasi
  (gangguan: jam mulai–selesai, mesin, peralatan), parameter terkait,
  **kronologi** (khusus gangguan; kosong untuk abnormal), tindak lanjut jangka
  pendek (SR/FLM/lainnya + keterangan) & panjang, dampak sistem & pembangkit,
  dan **satu foto eviden** (abnormal maupun gangguan; foto lama terhapus saat
  diganti/dihapus); desktop = tabel isian, HP = form inline. Di PDF dan Laporan
  Project, tindak lanjut SR/FLM/Lainnya yang dicentang berlatar hijau. Data ini juga
  dibaca langsung oleh tabel Abnormal & Gangguan Pemeliharaan (§8.4).
- **Material & Peralatan** — daftar item & stok dikelola Koordinator atau Project
  Leader; operator hanya mengisi **cek kelengkapan** (Lengkap / Tidak Lengkap /
  Tidak Ada) + uraian kondisi (wajib bila tidak lengkap).
- **Monitoring FLM** — mesin/peralatan, tanggal, masalah, kondisi awal &
  akhir, catatan, status Open/Close, foto awal & akhir.
- **Patrol Check Mesin** — format dapat diatur per mesin/unit lewat menu Master Data **Template Patrol Check** (`operasi_patrol_check_templates`, `machines.patrol_check_template_id`, controller `Operasi\PatrolCheckTemplateController`):
  - **Template bawaan (`Cummins (Containerized)`)** memakai format matriks bulanan tanggal 1–31 (N/T per item) + Pelaksana Shift Pagi/Sore/Malam + Catatan (PLTD Poasia Containerized & unit standar; bila ditandai `T`, wajib dipilih tindak lanjut **FLM** atau **CM** beserta isian uraian alasan & eviden foto).
  - Di PDF dan Laporan Project Operasi, centang lembar bulanan berlatar **hijau** untuk N dan **merah** untuk T (2027-01-02). Kepala kelompok dan kepala tabel temuan selalu ikut barisnya ke halaman berikut, dan NOTE lembar Cummins sebulan penuh tetap di halaman yang sama.
  - **Template `MaK (PLTD Wua-Wua)`** (`mak-pltd-wua-wua`, 2026-12-09): format matriks bulanan N/T untuk mesin PLTD Wua-Wua, 17 komponen / 51 item cek: Carter/Block Mesin, Block Cam, Generator, Injection Pump, Governor, Cylinder Head, Turbocharger, Exh. Manifold, Air Intake, Pipa Oli, Pipa Bahan Bakar, Pipa Air Pendingin, Pipa Udara, Kompresor, COC, Filter Autobackwash, Tabung Udara (masing-masing Getaran, Bunyi ketukan, Suhu, Kebocoran …). Bulan yang sudah tersimpan tetap memakai item lamanya.
  - **Template `PLTD Poasia (Mesin & Alat Bantu)`** (`POA-OPR-CHK-01`, `Rev. 00`) memakai format pemeriksaan per shift (`checklist`): Tanggal, **Shift & Operator diambil otomatis dari data shift / jadwal & profil pegawai user yang login** (`WorkScheduleEntry` + `employees.regu`, mis. `Shift A (Pagi)` & nama pegawai), Jam, Unit/Mesin, 25 item komponen (`MESIN` 16 item, `ALAT BANTU` 9 item), 5 parameter cek (`Getar`, `Bunyi`, `Suhu`, `Tek/Level`, `Bocor/Visual`; tanda `—` untuk parameter yang tidak relevan), status kondisi `N` / `TN` (ketika dipilih **`N` tidak ada input lanjutan**; ketika dipilih **`TN` wajib memilih tindak lanjut `FLM` atau `CM`**, uraian alasan/tindakan awal, dan unggah eviden foto). Baik format checklist maupun bulanan otomatis meneruskan temuan via `PatrolCheckFollowUpSync`: pilihan **`FLM`** masuk ke **Monitoring FLM** (berlabel `Non Rutin`, terbaca HAR `FLM dari Operator`) sekaligus menandai sel **FLM Non Rutin** pada Jadwal FLM; pilihan **`CM`** masuk ke **Laporan Kondisi Abnormal & Gangguan** (jenis awal `Abnormal` + tindak pendek `SR`, dapat diubah ke `Gangguan`, terbaca HAR `Abnormal & Gangguan`). Setiap penyimpanan/perubahan/penghapusan menyinkronkan rekap poin 11 **Pembuatan Patrol Check** (`#sec-4-12`) serta rekonsiliasi data FLM/CM dan foto eviden secara bersih. Header web/Excel/PDF memakai logo PLN & MKP tanpa form tanda tangan pada halaman input (pengesahan digabung pada alur persetujuan Laporan Project Operasi).
- **IK** — editor IK visual berbasis template: diketik langsung di kertas A4 + tab Pratinjau PDF (§9.2), PDF format MKP.
- Input **Unsafe Action & Condition** dialihkan ke **K3 (Kondisi K3)** (`k3_kondisi_k3s`)
  dan dilaporkan di Laporan K3; sejak 2026-12-08 **tidak lagi menjadi poin Laporan
  Project Operasi** (`#sec-4-13` dihapus).
- **Program 5S 5R Pengoperasian KIT** (`operasi/input/program-5s5r`) —
  jadwal rutin **1 kali 1 hari di Shift Pagi** (`plannedSlots = daysInMonth`,
  form default membuka `Shift Pagi` sementara `Sore`/`Malam` tetap tersedia opsional
  & untuk arsip data lama; tabel `operasi_program_5s5r_items` &
  `operasi_program_5s5r_evidences`) dengan
  5 program (`Ringkas/Seiri`, `Rapi/Seiton`, `Resik/Seiso`, `Rawat/Seiketsu`,
  `Rajin/Shitsuke`), kondisi awal/akhir, tindakan, progres, keterangan (kolom
  **Jumlah** dihapus 2026-11-25; nilai lama tetap tersimpan),
  dan maks. 3 foto eviden per slot hari-shift. Shift & nama petugas otomatis
  diambil dari jadwal shift user (`WorkScheduleEntry` + `Employee`). Otomatis
  masuk ke **Laporan Project Operasi (`#sec-4-14` Laporan 5S5R)** dan **Rekap
  5S5R K3 (`K3DivisionFeed`)**.
- Halaman yang diisi operator dibuka per halaman lewat `operasi.lapangan.*`.

**Laporan Operasi Pembangkit** — lihat §9.

### 8.3 Operasi — Akses 2 (Pengusahaan)

Input dikelompokkan pada hub:

| Grup | Menu |
|---|---|
| Bahan Bakar | Stand Flow Meter BBM · Pemakaian Bahan Bakar · **Rekap Penerimaan BBM** (dari Fuel Facility, dapat dikoreksi; + pemasok, jenis BBM, nilai kalor, harga, ongkos angkut, biaya surveyor, keterangan) · Persediaan Bahan Bakar · Perincian Bahan Bakar · Rekap Bahan Bakar |
| Pelumas | Pemakaian Pelumas · Pelumas Tambah & Ganti · Persediaan Pelumas · Perincian Minyak Pelumas · Rekap Pelumas |
| (Mesin) | **Start Stop Mesin** · **Jam Pembangkit** (OPS · PO · MO · GGN · Standby, total 24 jam) · **FJK Mesin** (Realisasi Jam Kerja Bulanan: JK dari Jam Operasi, JSMO/JSI/JSB otomatis dengan reset TO/SO/MO) · Beban Tertinggi · Jumlah Kali Gangguan |
| kWh | Stand kWh Harian · Stand kWh Meter untuk TP · kWh Rekap · Energi Dibangkit · Energi Pemakaian Sendiri · kWh/kCal (tara kalor) |
| Rekap | Ikhtisar Sentral · SFC · SFC Netto · Kinerja Unit Mesin · Data Kinerja Pembangkit Termal · Daftar Inventarisasi Mesin |

**Berita Acara (formulir):** Berita Acara (pemakaian BBM & pelumas bulanan) · BA
Pemeriksaan Fisik Pelumas · TUG 9 Pelumas · TUG 9 BBM.

Aturan menu:
- **Jam Pembangkit**: satu tabel, baris = tanggal, tiap mesin kolom OPS | PO |
  MO | GGN | STANDBY | TOTAL; simpan menulis lima record jam sekaligus. Hari yang
  diisi wajib berjumlah **tepat 24 jam** per mesin (hari kosong dilewati); tombol
  "Isi Standby (sisa 24 jam)" mengisi Standby yang kosong dengan sisa jamnya.
  **Sejak 2026-12-09** tanggal yang punya status mesin di Logsheet Operator terisi
  **otomatis** (sel hijau) dan, sejak 2026-12-15, bisa dikoreksi di sini tanpa mengubah
  logsheet; koreksi tetap wajib berjumlah 24 jam dan tidak lagi mengikuti logsheet,
  sedangkan hari yang disimpan tanpa koreksi tetap mengikutinya. Status berlaku dari waktu dicatat sampai
  status berikutnya, 00:00 melanjutkan status terakhir hari sebelumnya, status
  terakhir berlaku sampai 24:00 → OPS→OPS, PO→PO, MO→MO, FO→GGN, RSH/MB→Standby,
  dibulatkan 0,01 jam (sisa terbesar) sehingga selalu **tepat 24,00**; tanggal
  tanpa status logsheet tetap diketik manual (`LogsheetMachineHours`).
- **Beban Tertinggi** tidak diinput lagi: diambil dari LOAD tertinggi logsheet
  operator; hanya daya mampu & catatan yang disimpan.
- **Jumlah Kali Gangguan** dibaca dari Start Stop Engine (read-only) dan, sejak
  2026-12-09, dari status mesin Logsheet Operator: tiap perubahan **ke FO** = 1
  gangguan (FO lanjutan dari hari sebelumnya tidak dihitung ulang); tanggal yang
  ada di keduanya memakai angka terbesar (tidak dijumlah).
- **kWh/kCal (Tara Kalor)** (diperbarui 2026-12-28) dihitung otomatis per mesin per hari dari pemakaian BBM efektif (termasuk Opname BBM) × nilai kalor tertimbang (`Rekap Penerimaan BBM`, fallback `10.289 × 0,949`) ÷ kWh produksi harian (termasuk Opname kWh); koreksi manual disimpan di `params.overrides` tanpa mengubah data sumber.
- Nama merk/mesin pada laporan Operasi diselesaikan melalui `Machine::resolveMerk()` (menghapus akhiran `#n`, *fallback* ke nama mesin bila kolom `merk` kosong; tidak lagi hardcode `M A K`); kolom `LOKASI KWH METER` pada Stand kWh Meter TP memakai nama master `kwh_meters` aktif (fallback nama mesin).
- Halaman rekap (kWh Rekap, Energi, SFC, Ikhtisar, Kinerja, Kinerja Termal,
  Inventaris Mesin) dihitung otomatis; pengguna hanya menyimpan **koreksi**
  (sel ditandai dan bisa di-reset).
- Kolom jenis BBM selalu dari master Jenis BBM unit (via tangki), **tidak pernah
  hardcode HSD/MFO**.
- Star-Stop, Feeder, Pasokan Cadangan, Penerimaan BBM, dan Resource Pembangkit
  **dikeluarkan dari menu** (2026-10-07); route & data tetap ada karena dibaca
  sheet lain dan laporan.
- Simpan memerlukan `operasi.pengusahaan.write` (TL & Staf), atau
  `operasi.pengusahaan.input` (Project Leader) bila unitnya mengizinkan, atau
  `operasi.pengusahaan.input_all` (Koordinator Operasi, sejak 2026-12-29: semua
  input termasuk FJK Mesin, tidak bergantung pada setelan unit untuk operator).
  Berita Acara & Laporan Pengusahaan hanya TL & Staf.

**Salin & tempel Excel** (desktop, semua halaman input dan formulir bertabel di setiap modul; diperbarui 2026-12-29):
- **Ctrl+V langsung mengisi tabel.** Tanpa memilih sel, blok masuk ke tabel halaman itu; dengan sel terpilih, blok mulai
  di sel itu. Kolom TGL/No, judul kolom, dan JUMLAH boleh ikut disalin: baris disejajarkan menurut labelnya. Bila halaman
  punya beberapa tabel, klik dulu sel tujuannya.
- Bila kolom TGL ikut disalin, TGL menentukan barisnya dan sel yang diklik menentukan kolomnya: blok TGL + satu mesin
  yang ditempel di MAK #3 masuk ke MAK #3.
- Tabel hasil hitungan (Energi Dibangkit, Energi Pemakaian Sendiri, kWh Rekap, Transfer Pricing, SFC) tidak bisa
  ditempel. Ctrl+V di sana memunculkan pesan yang menyebut halaman sumbernya, dengan tombol **Buka**.
- Angka dibaca seperti yang tampak di Excel (`8.713` = 8713, `30.207,64` = 30207,64, `-` = kosong). Tanggal, jam,
  dropdown, dan kotak centang ikut terisi. Kolom dengan batas desimal membulatkan.
- Pesan setelah menempel menyebut jumlah sel yang terisi, yang dilewati, dibulatkan, atau tidak muat, dan punya tombol
  **Batalkan**. Data baru tersimpan setelah Simpan.
- Blok yang disalin dari aplikasi masuk ke Excel sebagai angka asli, bukan teks.
- Desimal yang disembunyikan format Excel tidak ikut tersalin; tampilkan dulu di Excel bila diperlukan.

**Berita Acara BBM/Pelumas** — format persis dokumen asli: kop UIP & UPK Kendari +
SMT, No. Dokumen SMT-FM-EPI-01.04, nomor surat tetap per template (default global
+ override per unit, menu Template BA), kalimat baku hari/tanggal terbilang,
angka otomatis (persediaan awal carry-over, penerimaan, pemakaian per mesin,
administrasi A−B−C, fisik per tangki, selisih E−D), catatan selisih manual,
penanda tangan Manajer & TL Operasi dari master pegawai. Diedit dalam editor dua
mode lalu diunduh PDF/Excel.

**Kepala Berita Acara & TUG 9** (2026-12-28, gambar dari user): pita biru-kuning dari tepi kiri kertas
(`public/images/laporan/pita-kop.png`), logo PLN Nusantara Power dengan tulisan UPDK KENDARI dan UL{nama UL} di kanan.
Dipakai BA kWh Feeder, BBM, Pelumas, Transaksi Energi, Pemeriksaan Fisik Pelumas, TUG 9 BBM, dan TUG 9 Pelumas, di
PDF menu maupun di dalam Laporan Operasi. Baris organisasi dan kotak No. Dokumen/Revisi tetap ada di bawahnya.

**Laporan Pengusahaan Operasi** — buku bab-bab sesuai urutan arsip unit (Ikhtisar
Sentral … TUG 9); tiap bab = PDF menu terkait, portrait & landscape digabung,
Daftar Isi bernomor halaman. Susunan 29 bab dan sumber bab tanpa menu: §9.1.

### 8.4 Pemeliharaan (HAR) — Akses 1

**Jadwal (8):** Kegiatan Pemeliharaan (harian, mingguan, bulanan & non rutin; kolom
`har_jadwal_harians.grup`, data lama = harian) · Kegiatan Pemeliharaan P0–P5 · Piket
Pemeliharaan (On Call) · Piket Patrol Check Harian · Meeting Pemeliharaan ·
Pembuatan IK Pemeliharaan · Inventarisasi Tools & Material · Pemeriksaan Instalasi
Blackstart.

Piket Pemeliharaan (On Call) **hanya berisi personil Pemeliharaan** (2027-01-02, `HarPersonnel`): Koordinator, Staf,
Office, Harmes/ASME, dan Harlist. Berlaku untuk baris bawaan, Tambah Personil, simpan, PDF, Laporan Project Pemeliharaan, dan
pengingat; nama bagian lain ditolak saat disimpan, yang sudah tersimpan tidak ditampilkan lagi. Penentunya bagian di Data
Pegawai. Kelompok HARMES/HARLIS baris bawaan mengikuti jabatan. On Call PdM dan Logistik tetap boleh memakai bagian lain.

**Jadwal Piket Patrol Check mengikuti Jadwal P0–P5** (2027-01-02, `PatrolCheckP0P5Plan`, `PetugasDutyPlanner`): tanggal yang punya
rencana P0–P5 pada suatu mesin adalah tanggal patrol check mesin itu, juga di akhir pekan atau hari libur.

- Baris teratas halaman, PDF, Excel, dan Laporan Project Pemeliharaan memuat mesin dan kode P0–P5 per tanggal, dibaca langsung dari
  Jadwal P0–P5. Di HP mesin tertulis di bawah tanggal yang dipilih.
- **Atur Jadwal Otomatis** menyusun rencana hanya pada tanggal tersebut: satu petugas Harmes/Harlist per shift yang masuk menurut
  Jadwal Shift, atau bergiliran bila tidak ada yang terjadwal. *Rotasi Otomatis* memakai tanggal yang sama. Bila Jadwal P0–P5 bulan
  itu kosong, semua hari kerja dipakai seperti sebelumnya. Realisasi tidak berubah.
- **Menyimpan Jadwal P0–P5** ikut menyesuaikan jadwal patrol: tanggal baru mendapat petugas; tanggal yang hilang ikut dihapus selama
  jadwal patrol hanya berisi tanggal P0–P5. Tanggal tambahan yang diketik dan patrol yang sudah terlaksana tidak dihapus.
- Target dan analisa kinerja tetap jumlah hari kerja. Jadwal Inventarisasi Tools & Material tidak ikut aturan ini.

**Input (12):** Work Order · Service Request · Lampiran Foto ·
Instruksi Kerja (IK, editor visual §9.2) · Rekap Laporan Gangguan ·
Laporan Kondisi Abnormal dan Gangguan Pembangkit · Program 5S 5R Pemeliharaan ·
Laporan Patrol Check Pemeliharaan · **Laporan Pemeriksaan P0 - P5 (Job Card
Pemeliharaan)** · Patrol Check Parameter Mesin · **Material &
Peralatan** (sama seperti Operasi: daftar & stok disusun Koordinator Pemeliharaan,
kelengkapan dicek Harmes/Harlist lewat `har.lapangan.material_peralatan`; tabel
`har_material_peralatans`, ikut Laporan Pemeliharaan) · **Input Data Aplikasi Online
Pemeliharaan** (2027-01-02, §8.2).

**Formulir (3):** Laporan Gangguan (LH-05) · Daily Meeting · Logbook Mutasi Harian.
Logbook Mutasi Harian berisi A. Absensi · B. Kesiapan APD · C. Job Harian Rutin ·
D. Job Harian Non Rutin; bagian **E. Kondisi K3** dihapus (2026-11-25) karena Unsafe
Action & Condition hanya dicatat di K3 → Kondisi K3 (data lama tetap tersimpan, tidak ditampilkan).

Detail penting:
- **Work Order** — satu input dengan tab grup: WO PM / PdM / CM / ENJI (jenis
  pemeliharaan) dan WO Waiting Shutdown / Material & Jasa (alasan tunggu). Satu
  tabel `work_orders`; jangan dipecah (menghindari hitung ganda). Kode jenis,
  work group, status, siklus dipilih di dropdown atau ditempel sebagai kode, di-resolve server. Bidang
  dari work group (ELEC → Listrik, INST/I&C → Kontrol & Instrumen, CIV/SIPIL →
  Sipil, lainnya Mekanik). Rincian material/jasa per WO.
  Desktop (WO & SR): lembar seperti Excel tanpa dialog, bisa tempel dari Excel, tersimpan dengan
  tombol Simpan (2026-12-23); HP tetap daftar kartu + layar form.
- **Service Request** — no SR, deskripsi, kategori (CM/FLM/PdM/Cancel), mesin,
  status open/close.
- WO & SR adalah satu sumber data untuk Akses 1 dan Akses 2.
- **Log Kegiatan HARMES digabung ke Laporan Kegiatan Pemeliharaan** (§8.5, 2026-12-23): menu
  inputnya dihapus (desktop & HP), datanya dipindahkan, link lama diarahkan ke sana. Bagian *Log
  Kegiatan HARMES* di Laporan Pemeliharaan, Logbook Mutasi, Monitoring dan SLA membaca Laporan Kegiatan
  Pemeliharaan milik pembangkit itu. Tabel lama `maintenance_activities` hanya arsip.
- **Laporan Kondisi Abnormal dan Gangguan Pembangkit** (`har/input/abnormal-gangguan`) —
  menggunakan **format, tabel desktop (`AbnormalSheet`), form mobile (`EntryDialog`),
  ekspor Excel, dan cetakan PDF yang sama persis** dengan Input Laporan Project Operasi → Kondisi
  Abnormal & Gangguan (`operasi/input/kondisi-abnormal`), serta berbagi satu tabel
  database `kondisi_abnormals` (`App\Models\KondisiAbnormal`). Setiap data abnormal
  atau gangguan yang diinput oleh Operasi otomatis masuk dan tampil di Pemeliharaan
  (dan sebaliknya), lengkap dengan tanggal, jenis (Abnormal/Gangguan), jam mulai &
  jam selesai, mesin, peralatan, durasi, indikasi/uraian kondisi, parameter terkait,
  kronologi gangguan, tindak lanjut jangka pendek (`SR`, `FLM`, `Lainnya`, keterangan),
  tindak lanjut jangka panjang, dampak terhadap sistem & pembangkit, foto eviden,
  serta pelapor.
- **Daily Meeting** — dibuat Koordinator Pemeliharaan atau Project Leader
  (acara, tanggal, waktu, tempat); peserta absen **tanpa login** via QR
  (`/hadir/{token}`): nama, asal, jabatan, tanda tangan kanvas; satu nama sekali;
  form bisa ditutup.
- **Program 5S 5R Pemeliharaan** (`har/input/program-5s5r`) — **non-shift**, jadwal rutin
  **1 kali 1 hari** (`plannedSlots = daysInMonth`). Sejak 2026-12-05 input **tidak punya
  pilihan shift** (HP & desktop; pilihan shift hanya di Operasi/Operator): satu slot per
  hari, disimpan dengan kunci `HarProgram5s5r::DAILY_SHIFT`; baris lama yang tersimpan di
  `Sore`/`Malam` tidak dihapus dan tetap tercetak di PDF/Laporan (berlabel shift-nya), PDF
  "Pelaksanaan Per Hari" tanpa label shift untuk slot harian. Tabel
  `har_program_5s5r_items` & `har_program_5s5r_evidences`, 5 program
  (`Ringkas`..`Rajin`), kondisi awal/akhir, tindakan, progres, keterangan (kolom
  **Jumlah** dihapus 2026-11-25),
  dan maks. 3 foto eviden per hari. Input 5S5R PdM (`checklist-5s5r`), Logistik
  (`inspeksi-5s5r`), dan K3 (`k3/input/program-5s5r`) memang tanpa shift. Otomatis masuk ke **Laporan
  Pemeliharaan (`program-5s5r`)** dan **Rekap 5S5R K3 (`K3DivisionFeed`)**.
- Halaman lapangan Harmes/Harlist dibuka per halaman (`har.lapangan.*`).
- **FLM dari Operator** (menu Pemeliharaan, `/har/flm-operasi`, 2026-11-24): temuan **Monitoring FLM** yang diinput
  operator (Operasi) tampil di Pemeliharaan dengan **nama & shift pelapor** (mis. "Sore · Regu B"), umur hari
  open, foto, dan filter Open/Close/Semua. Pemegang `har.input.write` / `har.pengusahaan.write` (TL Pemeliharaan,
  Koordinator & Office HAR, Staf) dapat **Close** FLM yang masih open (isi kondisi akhir + catatan; tercatat
  siapa & kapan). FLM yang open **≥ 3 hari** diingatkan setiap hari (notifikasi Pekerjaan, mulai 07:00 WITA,
  sekali per unit per hari) ke akun Pemeliharaan unit itu (`FlmReminders`). Pelapor & penutupan tersimpan per
  temuan (`operasi_flm_monitorings.uid`, `reported_by/reporter_name/reporter_shift`, `closed_by/closed_at`)
  sehingga tidak hilang saat halaman Operasi menyimpan ulang.
- **PTW lintas bidang** (2026-11-24): Permit to Work yang diinput operator / Operasi (`operasi/input/permit-to-work`)
  dapat **dilihat Pemeliharaan** (TL, Koordinator, Office, Staf HAR — `har.input.view|har.pengusahaan.view|har.laporan.view`)
  beserta PDF-nya, hanya-baca; menu **PTW Operasi** di grup Pemeliharaan (desktop) dan di menu HP Pemeliharaan.
  Penyimpanan tetap oleh Operasi/operator.
- **PTW satu sumber dari Operasi** (2027-01-02): PTW hanya diisi Operasi/operator. Halaman PTW **PdM** dan
  **Logistik**, PDF dan Excel-nya, serta bagian PTW di Laporan Project PdM, Logistik, dan Pemeliharaan menampilkan
  PTW Operasi unit dan bulan itu (`OperasiPermitToWork::filled()`): baris kosong dilewati, nomor diurutkan ulang,
  foto eviden ikut. Halamannya hanya-baca dan simpan ditolak. Realisasi jadwal *Permit to work (PTW)*, kelengkapan
  input, dan SLA PdM & Logistik ikut menghitung PTW Operasi. Isian PTW yang dulu disimpan PdM / Logistik tidak
  dihapus dan hanya tampil pada bulan yang belum punya PTW Operasi.
- **Template Patrol Check Pemeliharaan** (2026-12-02, Master Data → *Template Patrol Check Pemeliharaan*,
  `har/template-patrol-check`, `Har\PatrolCheckTemplateController`, tabel `har_patrol_check_templates` +
  `machines.har_patrol_check_template_id`): daftar uraian **Laporan Patrol Check Pemeliharaan** per mesin, **terpisah**
  dari Template Patrol Check Mesin Operasi (kedua halaman saling bertaut lewat tab *Operasi / Pemeliharaan*).
  Template bawaan **Containerized / Cummins** (5 sistem, 29 peralatan — format lama, dipakai PLTD Poasia
  Containerized & unit lain); template **PLTD Poasia (Mirrlees)** berisi **18 uraian pemeriksaan harian mesin**
  (kebersihan mesin, warna gas buang, buang air kondensat tangki BBM, kebocoran pelumas/BBM/air pada cylinder head,
  sambungan cyl. head & cyl. block, temperatur turbocharger, baut terminal baterai, saluran udara masuk, kebersihan
  lingkungan, saluran gas buang, tegangan & kondisi battery, level oli & kondisi trafo, cubicle, transfer pump BBM &
  filter ROT) dengan judul kolom **URAIAN PEMERIKSAAN**; migrasi memasangnya ke mesin unit `PLTD-POASIA` saja.
  Kode tetap **N / T** per tanggal. **Bulan yang sudah tersimpan tetap memakai format saat diisi**
  (`PatrolCheckPemeliharaanLembar::forMachine` memilih template yang cocok dengan baris tersimpan), sehingga data
  Oktober–November PLTD Poasia tetap tampil, bisa diedit & dicetak; bulan baru memakai form 18 item (input, PDF, dan
  Laporan Pemeliharaan). Super Admin (`setting.manage`) mengubah item / judul kolom / mesin pemakai, membuat (salin),
  dan menghapus template (bukan bawaan; mesinnya kembali ke bawaan); pemegang Master Pemeliharaan hanya melihat.
- **Laporan Pemeriksaan P0 - P5 / Job Card Pemeliharaan** (2026-12-02, `har/input/p0-p5`,
  `Har\InspeksiP0P5Controller`, tabel `har_inspeksi_p0p5s`): seperti Patrol Check — tiap item diisi **N (normal) /
  T (tidak normal)** — tetapi kolomnya hanya **tanggal yang direncanakan di Jadwal P0 - P5** mesin tersebut (kode P0–P5
  tampil di kepala kolom), ditambah **Mulai / Selesai (WITA)** dan catatan per tanggal. Item **PLTD Poasia
  Containerized** (& unit lain) 12 butir (Oil Engine Level, Coolant Level, Kebocoran, Kerusakan Fisik, Ketegangan Tali
  Kipas, Suara Engine, Kondisi battery, Bahan bakar, Air Filter, Air filter restriction, Cleaning Body Engine, Tegangan
  Battery); **PLTD Poasia** 14 butir (… kebocoran BBM & pelumas / air pendingin / gas buang, temperatur turbocharger,
  kebersihan area mesin, level oli kompresor, kondisi kubikel, level oli & kondisi trafo …) — `App\Support\HarP0P5Items`.
  **Sinkron dengan jadwal**: menyimpan satu tanggal menandai **Realisasi** Jadwal P0 - P5 dengan kode rencananya
  (realisasi yang diketik manual di jadwal tidak ditimpa); mengosongkan tanggal menghapus isian & tanda realisasinya.
  **Tugas otomatis**: tanggal terjadwal masuk sebagai tugas/pengingat ke akun Pemeliharaan unit (Harmes/Harlist &
  Koordinator — `ScheduleCatalog` `har:p0-p5`, mode baru `assign_permissions`) dengan tombol **Isi Laporan P0 - P5**
  yang membuka mesin & tanggalnya, berhenti setelah diisi. Akses: `har.input.*` atau `har.lapangan.patrol_check_pemeliharaan`.
  **PDF / Laporan**: format **Job Card Pemeliharaan** (kop logo PLN Nusantara Power kiri & MKP kanan, "JASA PENDUKUNG
  TEKNIS - 6 SITE UP KENDARI / {UNIT} / LAPORAN PROJECT", A. Tenaga Pelaksana dari data pegawai — no. 1 Koordinator
  Pemeliharaan, lalu Harmes/Harlist unit; B. APD; C. Persyaratan; matriks tanggal 1–31 (kolom merah = Sabtu/Minggu/libur,
  √ normal, X tidak normal), baris Mulai/Selesai; tanda tangan **Pelaksana = Koordinator Pemeliharaan, Mengetahui =
  Project Leader, Disetujui = TL Pemeliharaan** memakai **QR tanda tangan terverifikasi** yang sama dengan laporan lain
  (`SignatureQrService`, ref `jc{k|p|t}{id}` di `/verifikasi-ttd`). Job Card tiap mesin yang diperiksa ikut masuk
  **Laporan Pemeliharaan**. Mobile: daftar tanggal terjadwal (badge kode & status) → layar form per tanggal (pilihan
  ✓ Normal / ✗ Tidak Normal per item, *Semua Normal*, jam, catatan) sesuai pola entry-flow modul lain.
- **Patrol Check Parameter Mesin dihapus dari Input Laporan Project Pemeliharaan** (2026-11-24): menu input (desktop & HP) dan
  bagian Laporan Pemeliharaan tidak lagi memuatnya karena pembacaan parameter mesin sudah ada di **Logsheet
  Operator**. Data lama tetap tersimpan.

### 8.5 Pemeliharaan — Akses 2 (Pengusahaan)

- **Input:** Work Order · Service Request · **Rencana & Realisasi** · **Laporan
  Kegiatan Pemeliharaan** · **Input Logistik**.
- **Formulir teknis (13)** — sejak 2026-12-03 **dipindahkan ke modul PdM** (§8.9,
  menu **PdM → Formulir**); link lama `/har/pengusahaan/{formulir}` diarahkan ke
  `/pdm/formulir/{formulir}`. Sejak 2026-12-08 **dapat diakses lagi dari Pemeliharaan**:
  sidebar Pemeliharaan → **Formulir PdM** (Koordinator, TL, Staf), grup HP **Formulir
  Pemeliharaan** (Koordinator, TL/TL Ophar, Staf, Harmes/Harlist) — halaman & data yang
  sama dengan PdM.

Detail:
- **Rencana & Realisasi** (FMKD-314-10.3.1-A1) — enam tab: HAR realisasi/rencana
  (kode P0–P5 per hari + durasi), Air rencana/realisasi, Pelumas
  rencana/realisasi (tanda v); jam operasi, keterangan, catatan status (mis.
  mesin keluar) menggantikan grid hari. Keenam tab disimpan sekali.
- **Laporan Kegiatan Pemeliharaan** (FMKD-314-10.3.3-A3) — kategori Mesin dan
  Listrik & Kontrol; grup per mesin/judul/jenis HAR/uraian; No. SR atau BA;
  No. WO atau SPKI. Sejak 2026-12-23 satu-satunya tempat mengisi kegiatan pemeliharaan (Log
  Kegiatan HARMES Akses 1 digabung ke sini).
  **Realisasi Jadwal P0–P5 otomatis (sejak 2026-12-23)**: Jenis HAR **P0–P5** pada satu mesin & tanggal
  tercatat sebagai **realisasi** Jadwal P0–P5 saat laporan disimpan (Mesin maupun Listrik & Kontrol).
  Kode atau tanggal diubah / kegiatan dihapus → realisasinya ikut; realisasi yang sudah diisi kode lain di jadwal tetap,
  begitu juga tanggal yang punya Laporan Pemeriksaan P0–P5. Rencana, durasi, warna dan keterangan jadwal tidak diubah.
  **Hasil Pekerjaan di HP (sejak 2026-12-24)**: Baik / Belum Selesai / Menunggu Material / **Lainnya** (teks bebas, maks. 255 huruf);
  di kartu daftar, hasil lebih dari 20 huruf ditulis sebagai baris *Hasil: …*, bukan label.
  **Tampilan HP (sejak 2026-12-09)**: kartu menu berada di bagian **Input Laporan
  Pemeliharaan** (juga untuk Koordinator PdM, sama seperti sidebar desktop
  *Pemeliharaan › Input Laporan Pemeliharaan*). Halaman dibuat sesederhana mungkin: periode ringkas, tab **Mesin |
  Listrik & Kontrol** langsung (tanpa langkah pilih kategori), daftar kartu (mesin,
  uraian pertama, tanggal, jenis HAR, hasil), tombol **Tambah Kegiatan** di bawah. Form:
  tanggal (otomatis hari ini pada bulan berjalan), **Mesin** memakai dropdown React
  (`components/ui/select`), **Jenis HAR** & **Hasil Pekerjaan** berupa tombol pilihan,
  uraian satu per baris, judul opsional; **Material terpakai** dan **Nomor dokumen**
  dilipat (terbuka otomatis bila sudah terisi). Tampilan desktop tidak berubah.
- **Input Logistik** (`har.pengusahaan.input-logistik.*`, halaman
  `pengusahaan/har/input-logistik`) — diisi **TL Pemeliharaan / TL Ophar & Staf
  Pemeliharaan** (`har.pengusahaan.view|write`), **bukan** Project Leader maupun
  Koordinator & bawahannya. Tabel sama dengan Laporan Kondisi Stok Tools dan
  Material Logistik (A. Peralatan, B. Material; stok awal, masuk, keluar, stok akhir
  otomatis, satuan, harga, pemakaian rata-rata, safety stock, ILT, ROP otomatis, RoQ)
  **ditambah kolom Dasar Stok** (pilihan Cashcard · SPPL · Internal · Kontrak) dan
  **Nomor Surat / Kontrak**. Disimpan per unit & bulan (form `input-logistik`,
  terpisah dari Kondisi Stok milik Koordinator Logistik); Excel & PDF.
- **Formulir teknis** — per unit + mesin + tanggal uji; kop statis; penanda
  tangan dihitung ulang tiap simpan dari Manager UL, TL Pemeliharaan, Staf
  Pemeliharaan unit; bisa diisi juga oleh Harmes/Harlist.
- Halaman Pengusahaan tidak memuat input tanda tangan/paraf.

### 8.6 K3 & Keamanan — Akses 1

**Jadwal (3):** Kegiatan Harian, Mingguan, Bulanan & Non Rutin K3L KIT · Patrol Check
Harian K3L & Lingkungan · Pembuatan IK K3. *(On Call K3L, Jadwal Instruksi Kerja K3L dan
Time Frame dihapus 2026-12-05; Kegiatan Rutin sempat dihapus lalu dikembalikan atas permintaan
user pada hari yang sama — halaman, PDF, pengingat `ScheduleCatalog` dan Monitoring Kelengkapan
`InputCatalog`. **Jadwal Pekerjaan Rutin K3L & Lingkungan 11 KIT dihapus** 2026-12-05 karena
sudah tercakup Jadwal Kegiatan Harian/Mingguan/Bulanan/Non Rutin: menu, halaman, PDF, pengingat
dan Monitoring Kelengkapan hilang, URL lama dialihkan ke hub Jadwal K3; data `k3_pekerjaan_rutins`
tetap, dan bagian "Jadwal Pekerjaan Rutin" di Laporan K3 masih membaca data tersimpan/daftar
default `K3PekerjaanRutin::DEFAULT_URAIAN`.)*

**Input (18):** Laporan Kecelakaan · Inspeksi Checklist · Inspeksi APAR/APAB ·
Inspeksi Hydrant · Daftar CCTV · Inspeksi Fire Alarm · Inspeksi Rambu-Rambu K3 & B3 ·
Pemeriksaan Emergency Facility · Kesiapan APD · Logbook Pemantauan Air Limbah ·
Dokumen IK K3 (editor visual §9.2) · Fasilitas Darurat · Patroli Keamanan · Sertifikasi Peralatan ·
Lampiran K3 · Kondisi K3 (Unsafe Action & Unsafe Condition) · **Program 5S 5R K3 & Keamanan** · Rekap 5S5R Seluruh
Divisi. *(Patrol Check Sistem Fire Fighting dan Daftar Inventaris APD dihapus 2026-12-05.)*

**Formulir (5):** Atribut, Peralatan, Administrasi & Sarana Prasarana · Kontrol K3
Mingguan · Metode Pengujian Peralatan · Pemeliharaan TPS LB3 · Pemeliharaan Oil
Trap. Sejak 2026-12-28 kelimanya memakai lembar yang sama dengan Formulir K3 & Keamanan non project:

- **Tanpa panel** Metadata Formulir, Penandatangan, dan Page Settings, di desktop maupun HP. **Penanda tangan statis**:
  nama selalu dibaca dari Data Pegawai (delegasi mengikuti *Penanda Tangan Laporan*); jabatan yang belum terisi tercetak
  tanpa nama. No. Dokumen, Revisi, dan Tgl. Efektif diketik langsung di kop (desktop); margin dan spasi baris ada di
  *Pratinjau PDF*.
- **Mengisi cepat:** *Salin dari {periode sebelumnya}* menyalin daftar, spesifikasi, jumlah, lokasi, dan PIC tanpa kondisi,
  status, tanggal, dan tindak lanjut (Metode Pengujian menyalin semuanya karena mengikuti sertifikat); *Isi Tanggal Semua*
  dan *Setel Semua Baik* hanya mengisi yang masih kosong.
- **Mengetik seperti Excel:** Enter dan panah berpindah sel, blok sel bisa disalin dan ditempel dari Excel termasuk pilihan
  dan tanggal, Ctrl+S menyimpan. Isian yang belum disimpan tersimpan sebagai draft di perangkat.
- **HP:** pilihan berupa tombol satu sentuhan, dan *Berikutnya* membuka baris selanjutnya.

**Monitoring K3** *(halaman `k3/monitoring` dihapus dari menu 2026-12-05; URL lama
dialihkan ke hub K3; layanan `K3MonitoringService` tetap ada)*: badge status sertifikat & APAR — Aktif (hijau), Mendekati
expired ≤ 60 hari (kuning), Expired (merah) + sisa hari; ringkasan bulan
(kecelakaan NIHIL/korban, kegiatan terealisasi, total scan patroli, % kesiapan
darurat, jumlah expired/mendekati). Label di sistem, bukan push.

Detail penting:
- **Laporan Kecelakaan** — PAK/PAHK per periode dengan tombol cepat **Tandai
  NIHIL**.
- **Inspeksi Checklist** — pola generik `inspections` + `inspection_results`
  dengan item dari master per kode form (bukan satu tabel per form).
- **Patroli Keamanan** — matriks lokasi (POA1…) × tanggal, jumlah scan + total
  kumulatif.
- **Kondisi K3** (`k3/input/kondisi-k3`, `k3_kondisi_k3s`) menjadi satu-satunya
  halaman input **Unsafe Action & Unsafe Condition** lintas aplikasi (dengan
  fallback baca-saja untuk arsip temuan divisi lama bila masih ada).
- **Program 5S 5R K3 & Keamanan** (`k3/input/program-5s5r`, `K3Program5s5r`,
  `k3_program_5s5r_items` & `k3_program_5s5r_evidences`) — sejak 2026-12-07 divisi
  K3 & Keamanan juga mengisi **5S 5R harian non-shift** (1×/hari, `Ringkas`..`Rajin`,
  kondisi awal/akhir, tindakan, progres, keterangan, maks. 3 foto eviden/hari di
  `k3-5s5r/`, cetak PDF A4 landscape & Excel, desktop & HP). Hasil inputan
  otomatis masuk ke **Rekap 5S5R Seluruh Divisi**, **Laporan K3 (`#sec-5-17`)**,
  **Lampiran Dokumentasi K3 (`K3EvidencePhotos`)**, realisasi **Jadwal Kegiatan Rutin
  (`JadwalRealisasiSync`)**, dan **Monitoring Kelengkapan (`InputCatalog`)**.
- **Pelaksana 5S5R di Laporan Project K3** (`#sec-5-17`, 2026-12-28): tabelnya terbagi **A. Shift** (regu operator dari
  Jadwal 5S5R Operasi) dan **B. Non Shift** (Pemeliharaan, K3 & Keamanan, PdM, Logistik & Gudang). Target, rencana, dan
  realisasi tiap orang dibaca langsung dari jadwal 5S5R divisinya (`Jadwal5s5rPelaksana`). Realisasi Program 5S 5R di laporan
  dan rekap menghitung **hari** yang diisi: dua shift di hari yang sama tetap satu. Dokumen yang sudah tersimpan memakai tabel
  baru setelah **Muat Ulang dari Data**.
- **Rekap 5S5R Seluruh Divisi** (`k3/input/rekap-5s5r`) membaca langsung (tidak
  menyalin) data 5S5R dari 5 divisi: **Operasi** (rencana 1×/hari di Shift Pagi =
  `daysInMonth`), **Pemeliharaan** (`daysInMonth`), **K3 & Keamanan** (`daysInMonth`),
  **PdM**, dan **Logistik & Gudang**. Tab **Ringkasan · Operasi · Pemeliharaan · K3 &
  Keamanan · PdM · Logistik & Gudang** menampilkan **lembar 5S5R divisi itu persis
  seperti halaman/PDF-nya** (kop, Program Kerja 5S 5R, tindakan, progres, eviden),
  baca-saja (`K3DivisionFeed::program5s5rSheet`, `?divisi=`), dilengkapi reset CSS
  `table { display: table; }` di `ScopedHtmlFragment` & `.k3-rekap-sheet` agar tabel
  tetap rapi di desktop tanpa bentrok dengan kelas `.grid` Tailwind.
- **Layout HP Input K3** (2026-12-03): disamakan dengan input HP Operasi — tanpa
  tombol PDF/Export di daftar HP (cetak dari desktop), bar bawah **Tambah /
  Simpan (Tersimpan)** yang seragam; daftar kosong menampilkan *"Belum ada data.
  Tekan Tambah untuk mengisi."* (Kecelakaan & Kondisi K3 tidak lagi menampilkan
  kartu kosong); Inspeksi menampilkan label form (mis. *Isi Kotak P3K*) dengan
  Ketua/Tim Inspeksi di bagian lipat opsional; subjudul APAR tanpa "-";
  Kesiapan APD tanpa tombol Cetak; kartu Air Limbah memakai kartu entri standar
  (ketuk untuk ubah, Hapus di layar form). Desktop tidak berubah.
- **Jadwal K3 di HP** (2026-12-03): tombol PDF tidak tampil di bar bawah HP
  (On Call, Kegiatan Rutin, Pekerjaan Rutin, Patrol Check, Instruksi Kerja,
  Pembuatan IK); `KegiatanJadwalPage` memakai opsi `phonePdf: false` untuk K3 saja.
- **Foto diunggah, bukan link** (2026-12-03): Daftar CCTV (Foto Terpasang &
  Foto Tampilan) dan **eviden foto Inspeksi Fire Alarm** (kolom baru
  `k3_fire_alarm_inspections.foto_eviden`) diunggah lewat `K3PhotoField`
  (`k3.input.cctv.upload`, `k3.input.fire-alarm.upload`, izin `k3.input.write`,
  gambar maks 10MB, disimpan di `k3/cctv` & `k3/fire-alarm`) — desktop & HP.
- **Input desktop seperti Excel + aksi Hapus** (2026-12-04): setiap tabel input K3 di
  desktop punya kolom **Aksi/Hapus** (baris master — Kesiapan Fasilitas Darurat, APAR,
  Inspeksi, Patroli — dikosongkan lalu dihapus saat Simpan; baris bebas dibuang). Kolom
  Aksi Kesiapan Darurat & Patroli selalu terlihat. Tombol **Tambah** di Jadwal K3
  (Instruksi Kerja, Patrol Check, Pekerjaan Rutin, Pembuatan IK, On Call) menambah baris
  kosong yang langsung diketik di tabel; On Call: nama/kode/jabatan/nilai diketik di sel dan
  kode shift dipilih dari dropdown sel. Baris kosong tak tersentuh diabaikan saat Simpan;
  baris berisi tanpa nama ditolak dengan pesan. **HP tetap memakai dialog/form** seperti
  sebelumnya. Program 5S5R (HAR & Operasi) juga mendapat Hapus per program & per shift.
- **Revisi K3 2026-12-05**:
  - **Menu dihapus** (menu & halaman hilang, URL lama dialihkan ke hub, **data tidak dihapus**):
    On Call, Jadwal Instruksi Kerja K3L (Pembuatan IK & Dokumen IK tetap), Time Frame di
    Jadwal K3 (Time Frame Pengusahaan tetap), Jadwal Kegiatan Rutin, Patrol Check Fire
    Fighting, Daftar Inventaris APD, Monitoring K3. Bagian Laporan K3 terkait ikut dihapus
    (poin 1 Time Frame, 3 Kegiatan Rutin, 22 Instruksi Kerja, 24 MATLEV/Inventaris APD,
    27 Program Kerja) dan penomoran berurutan ulang; pengingat jadwal (`ScheduleCatalog`),
    Monitoring Kelengkapan (`InputCatalog`) tidak lagi memuatnya. Poin Daily Meeting
    sebelumnya terisi dari Kegiatan Rutin, kini garis merah bila tidak ada sumber lain.
  - **Inspeksi APAR**: kolom **Merek** (2026-12-24; ketik bebas, maks. 100 huruf, disimpan ke
    daftar APAR sehingga ikut di PDF, Excel, Laporan K3 & Pengusahaan K3), **Jenis APAR** (dropdown Powder, Dry Chemical, CO2, Foam, Gas
    Cair, AF 11, AF 31 + nilai yang ada; disimpan ke daftar APAR) dan **Berat (kg)** (2026-12-25;
    angka desimal 0–9999, disimpan ke daftar APAR seperti Merek).
  - **Menu Master K3 & Keamanan dihapus; daftar dikelola di tabel input** (revisi lanjutan):
    Inspeksi APAR (RFID/Lokasi/Merek/Jenis/Berat), Kesiapan Fasilitas Darurat (Kelompok/Fasilitas),
    Inspeksi Checklist (Item Pemeriksaan per form; form Tempat Kerja & Isi Kotak P3K selalu
    tersedia) dan Patroli Keamanan (Kode/Lokasi) memakai **tabel bergaya Excel**
    (`K3InputSheet`: setiap sel bisa diketik/dipilih, paste blok dari Excel, **Tambah** baris,
    ikon **hapus tanpa konfirmasi**) — beberapa baris bisa dihapus/ditambah/diubah lalu sekali
    **Simpan**. Baris baru membuat item daftar, perubahan nama tersimpan ke daftar, baris yang
    dihapus dinonaktifkan (`is_active = false`) dan hanya data periode berjalan yang dihapus —
    **riwayat bulan/periode lain dan laporannya tetap**. Laporan Kecelakaan juga memakai tabel
    yang sama. Di HP, Hapus pada layar baris tidak lagi meminta konfirmasi untuk seluruh input K3
    (`MobileRowEditor confirmRemove={false}`; modul lain tetap). URL `/k3/master/*` dialihkan ke
    hub Input K3; kategori alat sertifikasi, item APD, kotak P3K, pos keamanan dan jenis kegiatan
    tetap tersimpan sebagai daftar acuan (tanpa menu). Lampiran K3 tetap meminta konfirmasi karena
    berkas langsung dihapus permanen.
  - **Pemeriksaan Emergency Facility otomatis** (`K3EmergencyFacilityAuto`): bulan yang belum
    disimpan terisi Jumlah/Siap/Tidak Siap dari input bulan itu — APAR per jenis (master aktif +
    Inspeksi APAR; tidak siap bila ada kondisi buruk atau expired), Hydrant pilar/indoor/outdoor
    (Inspeksi Hydrant), FACP (Inspeksi Fire Alarm), item lain dari Kesiapan Fasilitas Darurat
    (bulanan, atau minggu terakhir). Bulan tersimpan tetap memakai nilainya, dengan tombol
    **Tarik Data Otomatis** untuk menimpa dari input. Ekspor & Laporan K3 memakai angka yang sama.
  - **Lampiran K3**: galeri **Foto Eviden Otomatis** bulan itu (CCTV terpasang/tampilan, eviden
    Fire Alarm, foto Hydrant, eviden sebelum/sesudah Kondisi K3, eviden Patroli) tampil di halaman
    Lampiran dan ikut ke Lampiran Laporan K3 (`K3EvidencePhotos`).
  - **Kondisi K3**: kategori bertambah **Near Miss, Safety Suggestion, Accident, Positive
    Action**; kolom Periode menjadi **Tanggal** (date picker dibatasi bulan filter). Teks periode
    lama (mis. "MINGGU KE - 1") tetap tampil dan tersimpan bila tanggal belum dipilih.
  - Ditunda atas permintaan user: Jadwal Inspeksi Checklist & Jadwal APAR (poin 5 & 6).

### 8.7 K3 & Keamanan — Akses 2 (Pengusahaan)

- **Input (19):** Time Frame Pengusahaan · Daftar Sertifikasi Peralatan · Hari &
  Jam Kerja Karyawan · Laporan Bulanan Jam Kerja Karyawan · Pemeriksaan Emergency
  Facility · Kecelakaan Instalasi · Kecelakaan Masyarakat Umum · Daftar Alat
  Tanggap Darurat · Kondisi APAR dan APAB · Alat Pemadam Api Tradisional (APAT) ·
  Pemeriksaan Hydrant · Inventaris APD · Pemeriksaan Peralatan P3K · Pemeriksaan
  Fire Alarm · Laporan Apel Satuan Keamanan · Inspeksi Rambu K3 · Patrol Check
  Security · Laporan Kondisi CCTV · Laporan Mutasi Buku Tamu.
- **Formulir (3):** Metode Pengujian Peralatan · Evaluasi Hasil Pengujian
  Peralatan · Inspeksi Tempat Kerja dan Fasilitas.
- Diisi TL & Staf K3 (`k3.pengusahaan.write`); **Koordinator K3** mengisi ke-19
  input-nya (`k3.pengusahaan.input`, sejak 2026-12-29), bukan Formulir & Laporan.
  Lembarnya tetap satu per UL, dipakai bersama oleh semua pengisinya.
- Hari & Jam Kerja Karyawan mengikuti form resmi FMZ-08.4.4.10.
- Time Frame (halaman, PDF, dan laporan): sel **rencana biru muda**, **realisasi hijau muda**, centang hitam; tidak ada sel gelap (2026-12-28).
- Isian yang tampil otomatis di halaman input (mis. "Baik", "Normal") baru menjadi hasil pemeriksaan setelah
  **Simpan** ditekan. Sebelum itu laporan mencetak sumber lain menurut urutan di §9.1.

### 8.8 Logistik & Gudang

**Jadwal (9):** Kegiatan Logistik & Gudang (R rencana / D realisasi; I Harian —
termasuk **5S 5R** 1×/hari — II Mingguan, III Bulanan, IV Non Rutin) · Shift
Operator Logistik & Gudang (P/OF/S/I/C/M + rekap & % kehadiran) · Piket Patrol
Check (On Call) · **Pelaksanaan 5S5R** (1 kali 1 hari di Shift Pagi; tombol
**Isi Otomatis (Shift Pagi)** mengisi `R` sesuai Jadwal Shift tanpa mengubah `D`) ·
Meeting · Inventarisasi Tools dan Material Bagian Lainnya · Pembuatan IK
(tahunan, kolom Jan–Des) · Pemeliharaan Logistik dan Gudang (bawaan: rencana tiap
Senin) · Piket Patrol Check Logistik & Gudang (bawaan Senin & Jumat; libur
digeser ke hari kerja berikutnya).

**Input (11):** Instruksi Kerja (IK) Logistik & Gudang (editor visual §9.2; template Penerimaan
Material, Stok Opname; Dibuat Koordinator Logistik, Disetujui TL Pemeliharaan) ·
Rekomendasi Logistik & Gudang · Kegiatan Patrol Check · Inspeksi
Checklist 5S5R (per tanggal, 3 foto eviden/item) · Input Data Aplikasi
Pembangkit (kop dan kepala tabel oranye sama dengan bagian lain sejak 2027-01-02, §8.2) · Maturity Level Logistik & Gudang (level 0–5) · Inventaris Lainnya
(N/T per tanggal, target, realisasi, kinerja) · Peralatan, Material dan Tools
(4 pelaksanaan × baik/rusak/hilang) · Kondisi Stok Tools dan Material (stok akhir
& ROP dihitung) · Laporan Pendukung · Permit To Work Pembangkit (diambil dari PTW Operasi, §8.4).

- Jadwal & input matriks = sheet terdaftar di `LogistikJadwal::SHEETS`; input tabel
  bebas = form di `LogistikForms::ALL`. Tambah halaman lewat definisi, bukan
  controller baru.
- Kolom terhitung (rumus, jumlah terisi, persen) dihitung ulang saat baca, tidak
  disimpan.
- Input & jadwal tanpa tanda tangan (menyusul bersama fitur verifikasi).
- **Isi Otomatis Senin & Jumat** (2026-12-03): tombol **Isi Otomatis (Senin & Jumat)** di Jadwal
  **Pelaksanaan 5S5R**, **Piket Patrol Check** dan **Piket Patrol Check (On Call)**
  (`logistik/jadwal/{5s5r|piket-patrol-check|piket}/auto-fill`, `JadwalSheetController::AUTO_FILL_SHEETS`)
  mengisi `R` hanya pada **Senin & Jumat** yang masuk Shift Pagi di Jadwal Shift / Non Shift; `D`
  (realisasi) & eviden tetap. Modul lain (Operasi, HAR, PdM) tidak berubah.
- **Jadwal Shift Operator** (2026-12-03): input sel seperti **Jadwal FLM** — panel **Kode Shift**
  (P / OF / S / I / C / M / Hapus, shortcut keyboard) lalu klik / geser sel tanggal (tanpa dropdown);
  tombol **Isi Otomatis (Pagi)** mengisi semua hari kerja dengan `P`, hari libur (Sabtu/Minggu/libur
  nasional) `OF` — lalu Simpan.
- **Pemberitahuan jadwal** (2026-12-03): baris jadwal Logistik tanpa pegawai terpilih (mis. "OFFICER
  LOGISTIK & GUDANG") kini tetap menjadi tugas & pengingat bagi akun Logistik unit
  (`logistik.input.write`, mode katalog `assign_permissions`); baris dengan pegawai tetap ke pegawai itu.
  Mengisi Patrol Checklist / Inspeksi 5S5R menyelesaikan tugas dan menandai Realisasi jadwalnya (sinkron).
- **Patrol Checklist — Keterangan Tidak Normal** (2026-12-03): setiap tanggal bertanda **T** wajib
  diberi keterangan (kolom *KETERANGAN TIDAK NORMAL* di desktop, kotak isian merah di HP; Simpan ditolak
  bila kosong), disimpan di `logistik_jadwal_rows.day_notes` (tanggal → keterangan; hanya untuk hari T)
  dan tampil sebagai tabel *Keterangan Tidak Normal* di PDF / Laporan Logistik.
- **Layout HP** (2026-12-03): **Patrol Checklist** & **Inventaris Lainnya** memakai alur Patrol Check
  operator (daftar tanggal terisi → layar form per tanggal, pemilih tanggal satu baris, *Semua Normal*, satu baris
  per item dengan pilihan N / T; detail item Inventaris dilipat di bawah namanya); **Inspeksi 5S5R**
  meniru Program 5S 5R operator (daftar tanggal terisi → layar per tanggal, kartu ringkas + *Isi
  Standar*, satu kartu per Ringkas/Rapi/Resik/Rawat/Rajin dengan centang per item & foto eviden).
- **Inventaris Lainnya di desktop** (2026-12-31): sama seperti Patrol Checklist, satu sel per tanggal
  (kosong → **N** hijau → **T** merah) lewat klik atau geser, tanpa kotak centang. Hanya tanggal yang ada
  di bulan itu, dan tabel muat tanpa geser samping di layar 1366 px. Data, PDF, dan Excel tidak berubah
  (tetap kolom N / T dengan ✓ seperti lembar aslinya).
- **Inspeksi 5S5R per tanggal** (2026-12-31): filter **Tanggal** di sebelah Tahun (HP: strip tanggal)
  memilih hari yang dinilai; rekap di bawahnya berkolom tanggal sebulan. Rencana bawaan 15 per item
  (`LogistikJadwal::CHECKLIST_RENCANA`), foto eviden per item untuk sebulan. Isian lama nomor 1–15
  terbaca sebagai tanggal 1–15.
- **Permit To Work** (2026-12-31): tampilan sama dengan PTW Operasi (`PermitToWorkPage`). Sejak 2027-01-02
  isinya diambil dari PTW Operasi dan hanya dilihat (§8.4). Baris lama tanpa status dibaca OPEN.

### 8.9 PdM & Maturity Level

**Jadwal (4):** Kegiatan PdM & MATLEV (I Harian — termasuk **5S 5R** 1×/hari —
II Mingguan, III Bulanan, IV Non Rutin; bulan yang tersimpan sebelumnya mendapat
judul IV. Non Rutin kosong) · Piket Patrol Check PdM KIT · **Program 5S 5R**
(tombol **Isi Otomatis (Shift Pagi)** mengisi rencana 1 kali 1 hari di Shift Pagi
sesuai Jadwal Shift tanpa mengubah realisasi) · Meeting PdM KIT.

**Input (13 + 1 menyusul):** Instruksi Kerja (IK) PdM (editor visual §9.2; template Pengukuran
Vibrasi, Sampel Pelumas; Dibuat Koordinator PDM, Disetujui TL Pemeliharaan) ·
Kesiapan APD Bagian PdM · Monitoring Pemeriksaan &
Pengiriman Sample PdM (A pengiriman, B hasil, C rekap otomatis, D temuan) · Permit
to Work (diambil dari PTW Operasi sejak 2027-01-02, hanya dilihat, §8.4) · Inspeksi Checklist 5S5R PdM · Pengukuran
Kualitas Air Pendingin · Pengukuran Kualitas Pelumas (per mesin) · Pengukuran
Vibrasi Mesin & Generator (per mesin) · Kontrol Material, Peralatan & Tools PdM ·
Realisasi Pemeliharaan Prediktif Bulanan (target/realisasi/kinerja; Sabtu/Minggu/
libur merah) · Patrol Check PdM (28 item, Ya/Tidak/N/A, % sesuai) · Checklist
Patrol Check PdM (area A–E, OK/NOK/N/A, temuan, eviden foto, ringkasan) · **Input Data
Aplikasi PdM Pembangkit** (2027-01-02, §8.2) · *Log Sheet PdM (segera hadir)*.

- Form sederhana = definisi `PdmForm` di `PdmForms::ALL` (kop, field, section,
  kolom, baris default, total, ringkasan, orientasi, per-mesin) + satu controller
  generik.
- Tipe kolom `check` + `exclusive` = satu centang per baris per grup (ditegakkan
  juga di server).
- Halaman **Laporan PdM** sama dengan halaman laporan divisi lain: panel *Isi Laporan PdM* dihapus (2026-12-28). Isi dan urutan
  dokumennya tidak berubah.
- Input PdM tanpa tanda tangan; Lembar Pengesahan Laporan PdM tetap ada (nama dari
  pegawai, tanpa TTD).
- **Jadwal Piket Patrol Check PdM KIT — personil pemeliharaan** (2026-12-03): bulan
  baru otomatis diisi pegawai aktif unit dari Data Pegawai (jabatan Harmes → I. HARMES,
  Harlist → II. HARLIS; Team Leader dikecualikan; kosong → baris kosong seperti
  sebelumnya). Nama dipilih lewat picker personil pemeliharaan, dan setiap personil
  bebas **dirolling** antara HARMES ⇄ HARLIS (tombol pindah di desktop, pilihan
  Kelompok di HP, atau ubah kategori di form edit); nomor urut disusun ulang otomatis.
- **Formulir PdM — pindahan dari Pemeliharaan (fase 1, 2026-12-03)**: 13 formulir teknis
  per mesin & tanggal uji (Checklist Prelube Test · Checklist Hydrotest · Timing Injection
  Pump · Defleksi Crankshaft · Baut Counter Weight · Axial Conrod & Baut Conrod · Clearance
  Valve · Tekanan Pembakaran · Tekanan Pengabutan Injektor · Arus Kerja Elektro Motor ·
  Tekanan Vibrasi · Kualitas Pelumas · Tegangan Baterai) kini berada di menu **PdM →
  Formulir** (`/pdm/formulir`, rute `pdm.formulir.{formulir}.*`, controller
  `Pdm\Formulir\*`, halaman `pdm/formulir/{formulir}`), desktop & HP (grup "Formulir PdM").
  Akses: lihat `pdm.input.view`, simpan/hapus `pdm.input.write`, cetak PDF juga
  `pdm.laporan.view`. Data lama, kop, penanda tangan, dan PDF tidak berubah (tabel/model
  `har_*` dipertahankan pada fase 1; Laporan Pemeliharaan masih membaca datanya).
- **Formulir PdM juga dari Pemeliharaan & Data Mesin per formulir (2026-12-08)**:
  (1) seluruh 13 formulir dapat dibuka & disimpan oleh Pemeliharaan — Akses 1
  (`har.input.view/write`, Koordinator), Akses 2 (`har.pengusahaan.view/write`, TL/TL
  Ophar/Staf) dan Harmes/Harlist (`har.lapangan.{formulir}`); Asman/TL UP/Manager UL
  (hanya *view*) membuka tanpa tombol Simpan. Tanpa migrasi role — memakai izin HAR yang
  sudah ada. Menu: sidebar Pemeliharaan **Formulir PdM**, HP grup **Formulir
  Pemeliharaan**; (2) **Data Mesin** (Merk, Type, No. Seri, No. Mesin, Daya Terpasang,
  Daya Mampu, RPM; Kualitas Pelumas: Unit Sentral, Nama/No. Mesin, No. Seri) terisi
  otomatis dari **Master Mesin** untuk formulir baru, lalu **dapat diubah & tersimpan
  di formulir itu saja** — tidak pernah mengubah Master Mesin dan tidak lagi ditimpa
  nilai master saat dibuka/disimpan/dicetak; field yang dikosongkan kembali memakai nilai
  master. Di HP field Data Mesin kini ikut tampil & bisa diedit (sebelumnya disembunyikan
  setelah mesin dipilih). **Sejak 2026-12-23** blok ini tidak tampil lagi di 10 Formulir
  Pemeliharaan (HP & desktop), hanya di 3 Formulir PdM; nilainya tetap dari Master Mesin dan
  tetap tersimpan serta tercetak. Form Input PdM generik (Pelumas, Vibrasi, Air Pendingin, dll.)
  sudah menyimpan isian header (nama unit/pegawai dari master) per dokumen.
- **Layout HP Patrol Check PdM** (2026-12-03): seperti Patrol Check operator — item
  dikelompokkan per Area/Objek, cukup pilih **✓ Normal / ✗ Tidak Normal** (= Ya /
  Tidak), tombol **Semua Normal**, dan kotak **Temuan / keterangan** baru muncul saat
  Tidak Normal. Data, simpan, PDF/Excel, dan tampilan desktop tidak berubah.

### 8.10 Monitoring & Portal Pemantauan

- **Ringkasan Monitoring** — gambaran status unit & modul dalam cakupan.
- **Monitoring Logsheet** (`/monitoring/logsheet`, `LogsheetMonitoring`, sejak
  2026-12-02) — grafik **3D** seperti Dashboard (Garis 3D / Batang 3D / Donut):
  perbandingan **per jam** logsheet terpilih vs logsheet sebelumnya (mesin ·
  lembar · parameter · tanggal & pembanding dapat dipilih, garis batas alarm/trip
  bila ada), **tren harian bulan ini vs bulan lalu** (rata-rata, puncak, jam terisi),
  **perbandingan antar mesin** (beban rata-rata, beban puncak, hari terisi),
  distribusi shift pengisian, KPI dengan selisih % terhadap bulan lalu, dan rekap per
  mesin. Dapat dilihat **Koordinator & TL Operasi, TL Ophar, Project Leader,
  Koordinator & TL Pemeliharaan** dan Super Admin (kapabilitas `logsheet` =
  `operator.logsheet.view` atau bidang Pemeliharaan); tautan ke Logsheet Operator
  hanya tampil bagi pemegang `operator.logsheet.view` (`can_open_logsheet`). Daftar
  parameter memuat parameter lembar aktif **ditambah parameter yang benar-benar
  punya bacaan** pada mesin itu di dua periode (riwayat dengan template lama tetap
  terbaca); parameter bawaan = beban yang ada datanya. Angka berkoma desimal
  (`1,5`) dibaca sebagai angka; jam bacaan dari kolom TIME (`08:00:00`) dicocokkan ke
  slot lembar (`08:00`); grafik harian memakai jumlah hari bulan terpanjang.
  Status mesin dari logsheet ikut ditampilkan: badge pada logsheet utama & pembanding,
  donut 3D **Status Mesin** (hari per status bulan ini) dan kolom status di rekap per mesin.
- **Monitoring User** (`/operator/resume`, sejak 2026-12-24; dulu Resume Statistik) —
  satu tabel per unit di desktop untuk semua yang melihat seluruh pegawai: **jadwal,
  jam datang, jam pulang, dan jam kerja** pada tanggal yang dipilih, lalu hadir, total
  jam kerja, aktivitas, dan yang belum diinput pada bulan itu. Bisa disaring per bagian,
  nama, dan absen (lengkap, belum absen pulang, belum absen datang, terlambat). Klik
  baris = detail pegawai; tab **Realisasi Harian** berupa tabel jam kerja per tanggal.
  - **Hanya Super Admin** yang bisa **Ubah jam** (desktop & HP), termasuk mengisi pegawai
    yang tidak absen dan mengosongkan jam pulang. Setiap perubahan tercatat di Log
    Aktivitas (jam lama → jam baru).
  - Jam kerja = jam pulang − jam datang. Hari tanpa salah satunya, atau jam pulang yang
    tidak sesudah jam datang ("Periksa jamnya"), tidak ikut dijumlah.
  - Datanya absen yang sama (`employee_presences`), tanpa tabel baru, jadi Jadwal Shift,
    Kehadiran, dan laporan ikut berubah. Menit terlambat dihitung ulang bila jam datang
    berubah. Shift Malam: jam datang siang/malam = malam sebelum tanggal kerja. Jam yang
    belum terjadi atau jam pulang > 20 jam setelah datang ditolak.
  - Tampilan HP operator dan peran selain Super Admin **tidak berubah** (nama & kartunya
    tetap Resume Statistik).
- **Kelengkapan Input** — membaca langsung tabel setiap halaman input lewat
  `InputCatalog` (jenis: bulanan, tahunan, tanggal, harian, harian per mesin,
  periode, jumlah) dengan tautan ke halamannya. Halaman input baru **wajib**
  didaftarkan di katalog. Lembar yang terisi otomatis dari Opname Operator, Ikhtisar Sentral, atau
  Fuel Facility **dihitung terisi** (`sources`), dan lembar yang disimpan sekali per lingkup TL atau per
  UL dihitung bagi setiap unitnya (2026-12-29). Unit kantor UP tidak punya kewajiban mengisi.
- **Verifikasi Laporan** — status, umur, dan giliran setiap laporan dari
  `report_workflows`; **macet** = menunggu ≥ 3 hari di satu tahap.
- **Portal Pemantauan** (`/pantau`) — beranda Manager UP, TL/Asman UP, dan
  Manager UL: ringkasan, laporan, dan data input semua unit dalam cakupan,
  difilter per bidang. Untuk role UP bersifat **hanya melihat**.
- **Beranda Manager UL** (akun portal yang bukan hanya-melihat dan memegang
  `report_unit.approve`, flag `auth.reviewer`) — tampilan sederhana yang fokus
  ke tugasnya: daftar **Perlu Pengesahan Anda** (urut terlama; tiap laporan
  dengan rantai penanda tangan ✓/●/○, Review dokumen, PDF, **Sahkan** dan
  **Tolak** dengan alasan — memakai rute workflow yang sama), status laporan
  semua unit per periode, riwayat tanda tangan, dan tautan Resume Bulanan. Menu:
  Pengesahan, Arsip Laporan, Resume Bulanan, Status Laporan, Ringkasan
  Pemantauan; Data Input & Status Input di "Pemantauan Lainnya"; Kelola Data
  tetap. Ringkasan lama tetap di `/pantau/ringkasan` (`portal.overview`). Akun UP
  hanya-melihat tidak berubah.

- **Persetujuan untuk akun yang menginput sekaligus menyetujui** (Team Leader,
  Koordinator, Project Leader; `App\Services\Reports\ApprovalInbox`): menu
  **Persetujuan** (`/persetujuan`, jumlah antrean di sidebar) dan, di Dashboard,
  panel **Perlu Persetujuan Anda** + **Lanjutkan Input** (menu input modulnya
  yang belum lengkap bulan ini, terendah dulu). Isinya: laporan di giliran akun
  (Koordinator → Verifikasi, TL → Setujui, Manager UL → Sahkan; Review/PDF/Tolak),
  **pengajuan absensi** (izin/sakit/cuti/tukar shift) sesuai divisinya —
  pengajuan operator untuk **TL Operasi** / PL / Koordinator Operasi
  (`operator.pengajuan.approve_operasi`) dan pengajuan HAR (Harmes, Harlist,
  ASME / Asmec / Aslist) untuk **TL Pemeliharaan** (`operator.pengajuan.approve_har`;
  unit Ophar oleh TL Ophar, containerized oleh Project Leader; Setujui/Tolak ke rute
  `operator.pengajuan.*`), riwayat tanda tangan, dan **Laporan Project yang
  diketahui** Project Leader ("Mengetahui", tanpa aksi — tercetak saat FINAL).
  Semua menu input & pengusahaan mereka tetap seperti sebelumnya; akun yang tidak
  menyetujui apa pun (mis. Operator, Super Admin) tidak berubah.
  Di **HP** (shell modul) beranda menampilkan kartu **Persetujuan · N menunggu**
  yang membuka halaman Persetujuan di dalam shell. Status laporan yang panjang
  turun ke baris berikutnya, tidak melebarkan halaman (2026-12-25).
  Tiap laporan dan SPKL menampilkan **tahap persetujuannya**: *Tahap 2 dari 4*,
  siapa yang sudah menandatangani dan kapan, siapa yang sekarang ditunggu
  (jabatan dan nama, berlatar biru), dan siapa berikutnya. Di HP diringkas
  menjadi bilah tahap dengan tombol *Lihat semua tahap*. Tampilan yang sama ada
  di antrean Dashboard, di panel Jenjang Approval dokumen, dan di **Persetujuan
  Super Admin** (tetap lihat saja), yang juga menulis siapa yang memutuskan
  pengajuan absensi serta menyusun logsheet per unit dengan pemeriksa Koordinator
  Operasi lalu Team Leader (2027-01-01).

### 8.11 Resume Bulanan per Modul

- Kartu **Resume Bulanan (Grafik & Akumulasi)** di halaman Laporan tiap modul
  (Operasi, Pemeliharaan, K3, Logistik, PdM) → `/laporan/resume/{modul}`
  (`laporan.resume.show` / `.pdf`), dibuka siapa pun yang boleh melihat laporan
  modul itu, untuk unit yang dapat diaksesnya.
- Isi (`App\Services\Reports\ModuleResume`, angka sama dengan Dashboard):
  identitas & ringkasan eksekutif unit (`meta`), KPI + nilai bulan lalu + rata-rata/puncak
  + **arah** dibanding bulan lalu (▲/▼ %, membaik/memburuk), **Ringkasan
  Arah Data** (kalimat otomatis: tren KPI, rata-rata 6 bulan, capaian target,
  temuan penting), **grafik 3D lengkap** (`App\Services\Reports\Chart3d`, jumlah genap
  tiap modul agar grid 2 kolom selalu simetris: batang berkelompok/bertumpuk,
  kombinasi batang+garis, garis dengan batas alarm, pie & donat 3D dengan kartu
  legenda & placeholder saat nilai 0, gauge dengan kartu evaluasi target, batang
  horizontal, level tangki, kurva S, heatmap, jam & kapasitas per mesin Operasi,
  serta grafik **akumulasi** kumulatif), lalu tabel rincian lengkap (termasuk
  rincian per mesin Operasi, kolom kumulatif, dan baris footer Total/Rata-rata),
  Status Laporan, dan Kelengkapan Input.
- **PDF** (dompdf, A4 **landscape**, grafik PNG 3D dua per baris) dan **Excel**
  (`resources/js/lib/resume-excel.ts`, landscape lebar penuh 10 kolom `A–J` ≈
  1.730 px: sheet `"Resume"` memuat kop penuh, blok identitas unit, 5 kartu visual
  KPI + tabel perbandingan KPI, tabel Ringkasan Arah Data ber-badge status,
  seluruh grafik 3D berbingkai 2 kolom, serta seluruh tabel rincian ber-footer
  total; sheet `"Data Tabel"` memuat tabel rincian tanpa merge untuk olah data).

### 8.12 SLA (Service Level Agreement) per Divisi

- Menu **SLA** di sidebar tiap divisi (setelah Laporan) → `/sla/{divisi}`
  (`SlaController`); divisi `operasi` (1.1.a, 18 kriteria), `pemeliharaan` (1.1.b, 12),
  `logistik` (1.1.c, 12), `pdm` (1.1.d, 11), `k3` (1.2.a K3L, 14) dan `project-leader`
  (1.2.b, 8 — dibuka lewat pilihan Divisi di halaman SLA).
- Format mengikuti lembar SLA kontrak *Pekerjaan Pemborongan Jasa Pendukung Teknis 6 Site
  Pembangkit PLN NP UP Kendari 2026-2028* (KDD056.PJ/612/UPKD/2026): kop logo PLN NP &
  MKP, unit, periode; kolom No, Kriteria, Target Kinerja, Eviden, Jenis SLA, Bobot,
  Perhitungan Konsekuensi/Denda, Perhitungan Kinerja (Nilai & % Target, Nilai & %
  Pencapaian), Status Consequence (Denda / Tidak Denda), baris TOTAL.
- **Dokumen yang bisa diedit** (keputusan user 2026-11-19): halaman SLA per divisi dan
  Laporan SLA Gabungan memakai **editor dokumen** seperti laporan lain — tab **Teks (PDF)**
  (editor visual), **Excel**, **Pratinjau PDF**; tombol Simpan, Unduh PDF, Muat Ulang dari Data
  (`SlaDocumentBuilder`, tabel `sla_documents`: scope divisi/`gabungan`, unit atau semua unit,
  bulan, tahun). Nilai hitung otomatis bisa diubah langsung; setelah **disimpan**, PDF mencetak
  dokumen yang diedit (sampul gabungan per unit tetap otomatis). Tanpa dokumen tersimpan PDF
  sama seperti sebelumnya. Kartu ringkasan, panel gabungan, tombol **Excel SLA (data)** (Excel
  berformat dari hasil hitung) dan tabel **Rincian perhitungan & sumber data** (lipat) tetap ada.
- Kriteria & sumber data di `App\Services\Reports\SlaCatalog` (mudah direvisi); hitung di
  `SlaReport`:
  - Bobot dari jenis: jenis 1 = bobot 2, jenis 2 = bobot 1; denda =
    bobot/10 × 9% × tagihan bulan berjalan.
  - Sumber per kriteria: kunci input `InputCatalog` (kelengkapan % bulan itu),
    `report:<modul>` (100% bila laporan bulan itu sudah diajukan), `group:<grup>`
    (rata-rata kelengkapan grup input), atau mode hitung (jumlah dokumen, mis. IK 2 dokumen).
  - % Pencapaian = rata-rata % sumber (mode hitung: jumlah/target, maks. 100%).
    **< 100% = Denda**.
  - Kriteria tanpa data aplikasi = "Belum terukur" (tidak dinilai). Bulan yang belum
    berjalan tidak dinilai.
- Tagihan bulan berjalan (opsional, isian di halaman) → Nilai Denda Rp per kriteria & total.
  Unduh **PDF** (`reports/sla-pdf.blade.php`, A4 landscape) dan **Excel**
  (`resources/js/lib/sla-excel.ts`, landscape).
- Akses: halaman SLA per divisi **sementara hanya Super Admin** (keputusan user 2026-11-17;
  saklar `SlaReport::SUPER_ADMIN_ONLY`). **Laporan SLA Gabungan** untuk **Project Leader**
  (`sla.gabungan`, 2026-11-18) **dan Super Admin** (2026-11-19: menu **Laporan → SLA Gabungan**,
  plus tombol **Semua Unit** di panel gabungan halaman SLA per divisi; unduhan "Semua unit"
  Super Admin mencakup seluruh unit aktif — batas waktu & memori diperpanjang hanya untuk
  unduhan lebih dari 3 unit; 22 unit ±1 menit, PDF ±35 MB). **Project Koordinator UP Kendari** (2026-12-29)
  membuka halaman yang sama untuk semua pembangkit yang aksesnya terbuka, **hanya baca**: lihat, unduh PDF dan
  Excel, tanpa simpan atau muat ulang (`SlaReport::readsCombined()`, `combinedUnits()`).
  Menu SLA → `/sla/gabungan` dengan pilihan unit, bulan, tahun,
  tagihan, dan rekap. Unduhan dalam **1 file PDF** (sampul + 6 divisi + rekap per unit) atau
  **Excel** (sheet Sampul & SLA per unit), untuk satu unit atau **Semua unit** yang diakses. Bila dibuka: izin lihat laporan modul divisi
  (= `ModuleResume::allows`) + cakupan unit; SLA Project Leader butuh izin lihat laporan kelima modul.
- **Laporan SLA Gabungan** (akun yang boleh membuka keenam divisi, mis. Super Admin):
  panel di halaman SLA → **1 file**:
  - **PDF** (`sla.combined.pdf`): sampul A4 portrait, lalu SLA 1.1.a–1.2.b berurutan dan
    **Rekapitulasi** per divisi (landscape), digabung FPDI.
  - **Excel**: sheet "Sampul" + sheet "SLA" (semua divisi + rekapitulasi), dari
    `sla.combined.data`.
  - Sampul mengikuti desain user (logo PLN NP & MKP, "LAPORAN SERVICE LEVEL AGREEMENT
    (SLA)", kotak Nama Pembangkit / Periode Pelaporan / Tahun) dan digambar oleh
    `App\Services\Reports\SlaCover` di atas `public/images/sla/cover-bg.png`.

### 8.13 Laporan UL (Admin UL)

- Menu **Laporan UL** (grup sidebar sendiri di bawah, sebelum Administrasi) → `/laporan-ul` (`LaporanUlController`). Akses: izin
  `laporan_ul.view` — **Admin UL** (UL-nya sendiri) & **Super Admin** (semua UL).
  Manager UL dan TL tidak membuka menu ini; mereka hanya membuka **laporan yang mereka
  setujui/sahkan** (dari kotak Persetujuan). Periode bawaan: bulan lalu.
- **Akun Admin UL**: satu per UL (`admin.baubau`, `admin.kolaka`, `admin.poasia`,
  `admin.wuawua` @upkendari.co.id — e-mail pendek §7.1), dibuat migrasi
  `create_admin_ul_accounts` (`AdminUlAccountSeeder`, idempoten — jalankan ulang bila ada UL baru).
- Isi (`App\Services\Reports\UlReport`, disusun otomatis dari **seluruh unit aktif di bawah UL**,
  mis. UL PLTD Poasia = PLTD Poasia 11 KIT + Containerized 6 KIT):
  1. **Laporan Pengusahaan Pembangkit**: Laporan Kinerja (Operasi), Laporan Pemeliharaan (HAR),
     Laporan K3L.
  2. **Laporan Logistik** — termasuk **Input Logistik TL** (Input Laporan Pemeliharaan, Akses 2, §8.5)
     seluruh unit secara otomatis (`UlInputLogistik`): tabel **Rekap Stok Tools & Material per
     Unit** (jumlah item, nilai stok = stok akhir × harga satuan, item ≤ ROP, jumlah item per
     Dasar Stok Cashcard/SPPL/Internal/Kontrak, baris TOTAL UL) dan **Rincian** (unit, kelompok,
     nama, dasar stok, nomor surat/kontrak, stok awal/masuk/keluar/akhir, satuan, harga, ROP,
     RoQ), plus catatan arah data (item perlu dipesan ulang, unit yang belum mengisi). Tampil di
     dokumen, PDF & Excel; hanya baris yang disimpan yang dihitung. Dokumen UL yang sudah
     disimpan tidak berubah sendiri (isi yang sudah disahkan tetap) — pakai muat ulang dari data.
  3. **Laporan K3 Lingkungan**.
  4. **Laporan Administrasi Keuangan** (aktif 2026-11-20): kartu membuka **dokumen Laporan
     Administrasi Keuangan** UL periode yang dipilih (Buka Dokumen = halaman edit & cetak, PDF) —
     §8.14; butuh `keuangan.view`.
  5. **PPT Rutin Bulanan**.
- Per bagian:
  - KPI **akumulasi UL** dengan arah vs bulan lalu dan Ringkasan Arah Data, plus kolom
    **Rata-rata per Unit** (rerata nilai tiap unit; dokumen, Excel & PPT);
  - tabel **perbandingan per unit** + baris TOTAL;
  - grafik 3D perbandingan antar unit + grafik modul (`ModuleResume::aggregate`, data input
    Laporan Project & input divisi TL);
  - **data Operasi sama dengan Laporan Operasi non project** (keputusan user 2026-12-28): BBM,
    pelumas, dan kWh yang tidak diketik diambil dari **Opname Operator** (isian yang diketik tetap
    didahulukan; pelumas opname masuk kolom Tambah). Sheet Akses Operasi yang disimpan sekali untuk
    satu UL di unit induk ikut terbaca untuk mesin seluruh unit; Persediaan BBM yang disimpan satu
    untuk beberapa unit dihitung bersama. Tabel **Rincian Kinerja & Jam Operasi per Mesin** memuat
    mesin seluruh unit. Dashboard dan Resume Bulanan tidak berubah. Dokumen yang sudah disimpan
    memakai angka baru setelah *Muat Ulang dari Data*;
  - **sampul sama dengan laporan non project** (2026-12-28, §9.1): judul, unit di bawah UL,
    periode, dan nama UL; dokumen lama ikut memakainya tanpa ditulis ulang;
  - **tanpa logo MKP** (keputusan user 2026-11-18): sampul, kop halaman, kop Excel dan PPT
    hanya memakai logo PLN Nusantara Power;
  - **kop dan footer** (keputusan user 2027-01-02): baris pertama kop **PLN NUSANTARA POWER UP KENDARI**
    (bukan lagi Jasa Pendukung Teknis), logo kop selebar 190 px dengan rasio aslinya, dan footer
    "PT PLN NUSANTARA POWER UP KENDARI - LAPORAN UNIT PEMBANGKIT {nama}", mis. PLTD POASIA.
    Dokumen yang sudah disimpan ikut memakainya saat dibuka dan dicetak, tanpa ditulis ulang;
  - tabel **Indikator Utama** hanya Indikator, Bulan Ini, Rata-rata per Unit, dan Bulan Lalu
    (2027-01-02: kolom Perubahan dan Penilaian dihapus; arah datanya tetap di Ringkasan Arah Data);
  - lampiran tabel rincian;
  - status laporan unit (Project & divisi TL);
  - kelengkapan input per unit.
- **Tampilan dokumen** (keputusan user 2026-11-18) — tiap laporan dibuka seperti Laporan
  Project (`pages/laporan/ul/document.tsx`, `DocumentEditor`):
  - panel Status Laporan + rantai persetujuan;
  - mode **Teks (PDF) / Excel / Pratinjau PDF**, **Simpan**, **Muat Ulang dari Data**,
    No. Dokumen `LAP-UL-{PGS|LOG|K3L}/{kode UL}/{bulan}/{tahun}`;
  - isi (`UlReportDocumentBuilder`, `reports/ul-document/*`): I Sampul · II Daftar Isi ·
    III Lembar Pengesahan (portrait), lalu satu bagian per laporan (landscape: indikator
    akumulasi, arah data, perbandingan per unit, grafik 3D, tabel rincian), lalu Status
    Laporan Unit & Kelengkapan Input;
  - disimpan di `ul_report_documents` (per UL + jenis + bulan); PDF = isi yang diedit
    (portrait/landscape digabung), Excel dari mode spreadsheet.
- **Persetujuan berjenjang** (`UlReportWorkflow`, terpisah dari alur laporan unit):
  - Admin UL menyusun & **Ajukan**, lalu pejabat dari **unit induk UL** (unit aktif pertama):
    - **Laporan Pengusahaan Pembangkit**: **Dibuat oleh TL Operasi** (tahap "Membuat") →
      **Disahkan Manager UL**. TL Pemeliharaan & TL K3 tidak ikut, dan Admin UL tidak tercetak
      di lembar pengesahan (keputusan user 2026-11-18).
    - Logistik: Dibuat Admin UL → Menyetujui TL Pemeliharaan → Mengesahkan Manager UL.
    - K3L: Dibuat Admin UL → Menyetujui TL K3 & Keamanan → Mengesahkan Manager UL.
  - Status setelah tahap TL: Disetujui → Manager UL Sahkan → **Final**.
  - Penyetuju dibekukan saat Ajukan. Pengalihan ke TL unit lain lewat menu Penanda Tangan
    Laporan pada unit induk.
  - Tolak (pemegang tahap terbuka, wajib alasan) → **Ditolak**: Admin UL memperbaiki lalu
    Ajukan Kembali. Dokumen terkunci selama proses.
  - Antrean muncul di kotak **Persetujuan** TL/Manager UL (`ApprovalInbox::queue` +
    `UlReportWorkflow::queue`).
  - Lembar Pengesahan mencetak Dibuat Oleh (Admin UL) + tiap penyetuju dengan tanda
    elektronik setelah menandatangani.
  - Riwayat di `ul_report_logs`.
- **PPT** 16:9 (`lib/ul-ppt.ts`, pptxgenjs, data `laporan-ul.ppt-data`): sampul, agenda, divider
  per laporan, slide KPI + arah data, tabel per unit, grafik (2/slide), status &
  kelengkapan, penutup.
  - Latar **bertema teknologi pembangkit listrik**: menara transmisi, pembangkit, jalur
    sirkuit, gelombang listrik.
  - `public/images/ul/ppt-bg-dark.png` untuk sampul/pembatas/penutup;
    `ppt-bg-light.png` (tipis) untuk slide isi.

### 8.14 Administrasi & Keuangan (per UL)

Keputusan user 2026-11-20. Modul per **Unit Layanan**, diisi role **JOF Administrasi Umum**
(`jof_administrasi_umum`); Manager UL & Admin UL hanya melihat; Super Admin semua. Menu sidebar
**Administrasi & Keuangan**: Laporan Cash Card (`/keuangan/cash-card`) dan Master Supplier
(`/keuangan/supplier`).

- **Master Supplier** (tabel `suppliers`, per UL): nama toko/supplier, email, **NPWP**, **foto KTP**,
  aktif. Supplier yang sudah dipakai di cash card hanya dinonaktifkan (tidak dihapus) agar lampiran
  lama tetap tercetak.
- **Laporan Realisasi Cash Card** (`cash_card_reports` per UL + bulan, `cash_card_entries`):
  - **Saldo awal** (otomatis dari saldo akhir bulan sebelumnya bila belum disimpan);
  - baris: No, Tanggal, Period, No. Entry, Uraian, **Supplier** (pilih dari Master Supplier; uraian
    tercetak "… / NAMA SUPPLIER"), Nilai Penerimaan, Nilai Pengeluaran, **Saldo berjalan**
    (otomatis), kolom bukti opsional (Kode Perkiraan, Kode SAP, Cost Centre), **Lampiran foto**
    (nota/barang, maks. 8 foto per baris);
  - baris TOTAL, Saldo Awal / Penerimaan / Pengeluaran / Saldo Akhir; baris kosong tidak disimpan;
    foto yang dihapus dari baris ikut dihapus dari penyimpanan.
- **PDF Laporan** (`keuangan/cash-card-pdf`, A4 portrait, format lembar kertas): logo PLN NP, "UP KENDARI /
  ULPLTD …", judul & periode "01 S/D {akhir bulan}", tabel, total (hijau), ringkasan saldo, tanda
  tangan **Disetujui Manager UL** & **Dibuat Oleh JOF Administrasi Umum** (nama dari Master Pegawai).
- **Bukti & Lampiran otomatis per baris** (`keuangan/bukti-pdf`, tombol *Bukti* per baris atau *Semua
  Bukti & Lampiran*): halaman **Bukti Penerimaan Kas Kecil** — nomor bukti (= No. Entry), terima dari
  (supplier), **terbilang** otomatis, jumlah, uraian, kode perkiraan, tanggal, kode SAP, cost centre,
  tanda tangan Mengetahui Manager UL · Diperiksa Oleh JOF Administrasi Umum · Yang Menerima
  (TERLAMPIR); lalu halaman **Lampiran** — foto nota/barang baris itu + **foto KTP, EMAIL & NPWP
  supplier** diambil otomatis dari Master Supplier.
- **Dokumen Laporan Administrasi Keuangan** (`/keuangan/dokumen`, 2026-11-20): dibuka dari kartu
  Laporan UL atau tombol *Dokumen Laporan (Edit & Cetak)* di halaman Cash Card — halaman edit & cetak
  seperti laporan lain (Teks seperti Word / Excel / Pratinjau PDF, Simpan, Muat Ulang dari Data, Unduh
  PDF). Isi: **halaman pertama tabel Laporan Realisasi Cash Card**, lalu **per transaksi Bukti
  Penerimaan Kas Kecil + Lampiran** (foto nota/barang, KTP, email & NPWP supplier). Tersimpan per UL +
  bulan (`keuangan_documents`); JOF Administrasi Umum mengedit, Manager UL & Admin UL hanya melihat &
  mencetak. Nomor dokumen `KEU/{UL}/{bulan}/{tahun}`.
- Kode: `Keuangan\CashCardController`, `Keuangan\SupplierController`, `Keuangan\DocumentController`,
  `Services\Keuangan\CashCardDocument`, `Services\Keuangan\KeuanganDocumentBuilder`, route `keuangan.*`
  (`routes/keuangan.php`).

---

### 8.15 Fuel Facility

Bagian (core) baru sejak **2026-12-02**, sejajar Operasi, Pemeliharaan, K3L, PdM dan
Logistik, dengan role sendiri **Koordinator Fuel Facility** (`koordinator_fuel_facility`,
lingkup unit).

- **Menu**: **Input Project Fuel Facility** (`/fuel-facility/input`) — hub dengan filter Unit · Bulan · Tahun
  (`FuelFacility\HubController`, halaman `fuel-facility/input/index`, komponen
  bersama `components/fuel-facility/hub-page.tsx`). Menu **Jadwal Fuel Facility** dihapus pada **2026-12-08**. Tombol sudah disiapkan (layout tabel
  menyusul untuk kartu berlabel **"Sementara Disusun"** dengan tombol nonaktif):
  - **Input Project (2):** ~~Logsheet Fuel Facility~~ (dihapus 2026-12-09) · **Input Penerimaan BBM (aktif 2026-12-07)** · **Analisa Air Pendingin (aktif 2026-12-09)** ·
    ~~Penentuan Kualitas Air~~ (kartu dihapus 2026-12-28).
  Setelah halaman tabel sebuah kartu dibangun, cukup isi `href` kartu itu pada daftar
  `INPUT` di halaman hub — tombol otomatis aktif (label **Tersedia**).
- **Input Penerimaan BBM (`/fuel-facility/input/penerimaan-bbm`, aktif 2026-12-07)**:
  - Mendukung dua moda formulir IMS PT PLN Nusantara Power: **Via Mobil Transportir** (`FMKD-309-4.1.3.c.d.a.001`, 16 baris: Tanggal & Keterlambatan, Jam Keluar Depot, Jam Masuk PLTD, No. Pol. Transportir, No. DO, Volume Angkut, Kode Gudang, Tanki Storage [autocomplete tangki aktif unit], Transportir, No. Segel, Kondisi Segel 3 kompartemen, Sounding Tangki Depot/PLTD 3 kompartemen [mm], Pemeriksaan Mutu/Warna/Bau BBM 3 kompartemen, Pengukuran Berat Jenis [Temperatur & Density], Pembacaan Flowmeter Sebelum–Sesudah 3 kompartemen, dan Kondisi Tangki Mobil 3 kompartemen) dan **Via Kapal Pengangkut BBM** (`FMKD-309-4.1.3.c.d.a.002`, 14 baris: Tanggal & Keterlambatan, Tanggal Datang, Tanggal Keluar, No. BL, No. DO, Isi Muatan, Kode Gudang, Sounding Tangki Cargo Portside & Starboard 3 kompartemen [mm + Sesuai/T. Sesuai], Sounding Tangki Bunker 3 kompartemen, Pemeriksaan Mutu/Warna/Bau BBM, Pengukuran Berat Jenis [Temperatur & Density], Pembacaan Flowmeter Sebelum–Sesudah 3 kompartemen, dan Kondisi Tangki 3 kompartemen).
  - Tersedia filter Unit · Bulan · Tahun · Moda, tab **Daftar Formulir** dan tab **Rekap Penerimaan BBM** (`FMKD-309-4.1.3.c.d.a.003`) yang terisi otomatis dari seluruh inputan Via Mobil & Via Kapal periode terpilih (kolom `NO`, `UNIT`, `TRANSPORTIR LAUT`, `TRANSPORTIR`, `NO. POLISI`, `NO DO/BL`, `JAM`, `PENERIMA [NAMA | TTD]`, dan `KETERANGAN VOLUME (LITER)` beserta QR TTD Barcode), tampilan formulir desktop 1:1 sesuai lembar cetak, tampilan HP ringkas berbasis tab kompartemen + kartu rekap + `StickyActionBar`, ekspor **PDF A4** (portrait per formulir `fuel-facility.penerimaan-bbm-pdf`, landscape untuk rekap `fuel-facility.input.penerimaan-bbm.rekap-pdf`), dan ekspor **Excel (`.xlsx`)**.
  - **TTD Barcode Petugas Penerima** di sudut kanan bawah (`SignatureQrService::verifyUrlForFuelFacilityReceipt`, referensi `ff{id}` pada route publik `/verifikasi-ttd/{ref}/{token}`) tampil pada formulir web/HP, PDF, dan file Excel.
  - Disimpan di tabel `fuel_facility_bbm_receipts` (`FuelFacilityBbmReceipt`, ber-`unit_id`), dijaga permission `fuel_facility.input.view|write` + scope unit, dan dicatat di `activity_logs`.
  - Data awal: Penerimaan BBM PLTD Wua-Wua 1–26 Desember 2026 (53 DO, 655.000 liter) diisi lewat migrasi `2026_12_29_144402` (§16).
- **Absen Non Shift**: role Koordinator Fuel Facility memegang `operator.presensi`
  (termasuk `RoleName::nonShiftPresensiRoles`) dan menu absen HP Non Shift; jabatan
  baru **Koordinator Fuel Facility** (`EmployeePosition::KoordinatorFuelFacility`,
  divisi `fuel_facility`, satu pemegang aktif per unit) masuk daftar **Non Shift**
  Jadwal Shift (`AttendanceRoster::NON_SHIFT_POSITIONS`) — jam kantor, absen masuk
  07:00–12:00 & pulang 12:00–17:00 seperti koordinator lain, walau pegawai belum ditautkan
  ke akun.
- **Hak akses**: `fuel_facility.input.view` (membuka menu) dan
  `fuel_facility.input.write` (mengisi), grup permission **Fuel Facility**. Dimiliki
  Koordinator Fuel Facility, **Project Leader** dan **Akun Unit** (seluruh modul unitnya);
  Super Admin lewat bypass. Role lain (operator, koordinator divisi lain) ditolak.
- **Navigasi**: grup **Fuel Facility** (Input Project) di sidebar desktop;
  modul HP sendiri untuk `koordinator_fuel_facility` (kartu Input Project + absen
  Non Shift).
- **Migrasi**: `2026_12_01_184902_create_fuel_facility_role_and_permissions` membuat
  permission & role beserta izin default, serta menambahkan izin Fuel Facility ke Project
  Leader & Akun Unit **tanpa** menyinkronkan ulang izin role lain (aman dijalankan ulang).
- **Sudah berjalan**: Input Penerimaan BBM Via Mobil Transportir, Via Kapal Pengangkut BBM & Rekap Penerimaan BBM otomatis + TTD Barcode Petugas Penerima (§8.15). **Belum ada**: laporan, SLA, Laporan UL, dan pembuatan akun Koordinator Fuel Facility otomatis per unit (`UnitAccountProvisioner`) — menyusul.

### 8.16 UP Kendari (Project & Tim CBM PDM)

Menu kerja unit **UP Kendari**, berjalan sejak **2026-12-24**. Sejak **2026-12-29** terbagi menurut struktur
unit (§4): **Koordinator Project**, **Administrasi** (menyusul), dan **Tim CBM PDM** (Jadwal, Input Project,
Formulir, Laporan, dan dashboard yang sudah ada; hanya role Tim CBM PDM). Super Admin membuka semuanya. Seluruh rute di
`routes/up-kendari.php` (`/up-kendari/...`), izin `up_kendari.*` (§5.3), tanpa tanda tangan dan
tanpa alur pengesahan. Layout desktop & HP sama dengan halaman modul lain (hub kartu, filter,
Excel/PDF, kop; HP: daftar kartu → halaman isi → simpan kembali ke daftar).

- **Jadwal** (`UpKendariJadwal::SHEETS`, satu mesin untuk semua lembar tahunan unit × minggu, Rencana
  & Realisasi per minggu): **CBM Quarterly**, **Tim CBM PDM & Matlev**, **CBM Pengujian Kualitas Air
  Pendingin Engine**. Barisnya selalu unit pembangkit yang **aksesnya terbuka** (§7.7) dari Master Unit
  per UL; rencana unit yang tertutup tetap tersimpan dan tampil lagi saat dibuka. Data awal
  2026/2027 dari Excel user diisi oleh migrasi.
- **Formulir** (`UpKendariFormulir::FORMS`): **Kualitas Oli, Kualitas Air, Tekanan Pembakaran, Vibrasi
  Rotation, Kebisingan** — per unit, engine, dan tanggal, dengan foto. GAP dan STATUS **diketik**
  (user belum memberi rumusnya); contoh yang terisi di gambar tidak dimasukkan sebagai data.
- **Input Project** (`UpKendariProject::INPUTS`) melengkapi laporan: **Tim Maturity Level** (nama di
  sampul), **Data Teknis & Peralatan** (spesifikasi + foto alat; satu data untuk bab 1.3 dan 2.1.1),
  **Daftar IK**, **Sertifikat Kompetensi**, **Sertifikat Peralatan**, **Dokumentasi & Lampiran** (per
  tahun). Berkas foto/PDF (maks. 6 per data, 10 MB atau batas server) disimpan privat dan hanya dibuka
  lewat `/up-kendari/berkas/...` oleh pemegang izin UP Kendari.
- **Laporan CBM, PDM & Maturity Level UPDK Kendari** per **semester**: Sampul (sama dengan Laporan
  Project, memuat nama tim) · **Daftar Isi yang sudah memuat Daftar Lampiran** · **Resume Statistik**
  (grafik, landscape) · 1 IK dan Sertifikat · 2 Laporan CBM & PDM (peralatan, jadwal visit, hasil
  pengukuran, dashboard statistik) · 3 Lampiran. PDF dokumen IK/sertifikat/lampiran digabung di
  akhir. Dokumen bisa diedit (Teks/Excel), disimpan per semester (`up_kendari_document_records`), dan
  dimuat ulang dari data. Bagian yang formatnya belum diberikan user (Jadwal Inventarisasi Peralatan,
  Jadwal Pembuatan IK, Jadwal Pengukuran Oli, Flashover) tetap tercetak dengan keterangan belum ada data.
- **Dashboard** tersendiri (§7.2) dan pengingat jadwal mingguan (§7.3).

**Menu Koordinator Project** (keputusan user 2026-12-29; izin `up_kendari.koordinator.view`, Project Koordinator
& Super Admin). Semuanya hanya baca, mencakup unit UP Kendari dan seluruh pembangkit yang aksesnya terbuka
(§7.7), untuk semua unit sekaligus atau satu unit (`KoordinatorWorkforce`):

- **Absensi Tenaga Kerja** (`/up-kendari/koordinator/absensi`): rekap bulanan per pegawai dengan jumlah per unit
  (jadwal kerja, hadir, terlambat, tidak hadir, sakit, izin, cuti, alpha, % hadir), hitungannya sama dengan
  Jadwal Shift & Monitoring Kehadiran. PDF, Excel, dan **Absensi harian** (PDF per tanggal) tiap unit. Team
  Leader tidak tampil karena tidak ada di jadwal absensi.
- **Rincian Tenaga Kerja** (`/up-kendari/koordinator/tenaga-kerja`): pegawai aktif dari **Master Pegawai** per unit
  dengan status kontrak, pendidikan, no. HP, sertifikat (kadaluarsa ditandai), dan data pribadi di **Detail**.
  PDF & Excel memakai tabel Data Tenaga Kerja §8.17. Tim CBM PDM tercatat sekali, di UP Kendari. Perubahan data
  tetap di Master Pegawai.
- **SLA**: Laporan SLA Gabungan tiap pembangkit, hanya baca (§8.12). UP Kendari sendiri tidak punya SLA.
- **Laporan Koordinator Project** (`/up-kendari/koordinator/laporan`) per bulan: **baru Sampul** (pratinjau & PDF);
  data laporannya ditentukan kemudian. Berbeda dari laporan bernama sama milik Project Leader per unit (§8.17).

### 8.17 Project Leader (Laporan Koordinator Project & Integritas)

Dua laporan bulanan milik **Project Leader** per unit (keputusan user 2026-12-24), rute di
`routes/project-leader.php` (`/project-leader/...`), izin `project_leader.*` (Project Leader & Super Admin).
Prinsipnya **input sesedikit mungkin**: yang sudah ada di aplikasi ditarik otomatis, data milik pegawai
disimpan di Master Pegawai, sisanya lima lembar isian bulanan.

**Isi Laporan Koordinator Project** (sampul sama dengan Laporan Project):

| Bagian | Sumber |
|---|---|
| Lembar Pengesahan, Daftar Isi | otomatis (nomor halaman nyata) |
| Data Tenaga Kerja | Master Pegawai |
| Formasi Tenaga Kerja | otomatis dari jabatan, regu & Leader Shift |
| Jadwal Shift (absensi) | Jadwal Shift & absensi yang sudah berjalan |
| Jadwal Meeting Konsolidasi Program & Laporan JPT | input: klik tanggal rencana/realisasi |
| Jadwal Perencanaan Administrasi Program / Kegiatan KIT | input per bagian (Operasi, Pemeliharaan, Logistik & Gudang, K3L), sudah terisi baris bawaan |
| Jadwal Penyampaian Laporan | otomatis: rencana tanggal 1, realisasi = tanggal laporan diajukan |
| Pemenuhan Hak Normatif | input; jumlah peserta BPJS & DPLK dihitung dari Master Pegawai |
| Data BPJS, Data DPLK | Master Pegawai |
| Struktur Organisasi | otomatis dari jabatan & regu: Project Leader, lalu tiap bagian dengan koordinator dan anggotanya |

**Isi Laporan Integritas Layanan Publik:** Sampul · Lembar Pengesahan · Laporan Gratifikasi, KKN, Konflik
Kepentingan, dst. · Laporan Respon Layanan Publik. Bulan tanpa kejadian tercetak **NIHIL** tanpa perlu diisi.

- **Data Tenaga Kerja** (`/project-leader/input/tenaga-kerja`): satu tabel data pribadi, BPJS & DPLK semua
  tenaga kerja unit; menyimpan ke `employees`, jadi tidak ada isian ganda. Blok Excel yang ditempel
  **dicocokkan dengan nama** (urutan boleh berbeda; nama yang tidak dikenal dilaporkan). Nama, jabatan, dan
  sertifikat tetap diubah di Master Pegawai. Hanya kolom yang berubah yang dikirim; log aktivitas mencatat nama
  kolomnya, bukan isinya; tidak ada draft di perangkat.
- **Tenaga kerja** = pegawai aktif unit selain Manager UL, JOF, Team Leader dan stafnya. Laporan **PLTD
  Wua-Wua** juga memuat Tim CBM PDM UP Kendari (seperti di Excel user).
- **Lembar bulanan** (`ProjectLeaderSheets::SHEETS`, tabel `project_leader_sheets`: unit × lembar × bulan):
  bulan baru **melanjutkan baris bulan terakhir yang terisi** (tanggal, status, realisasi dikosongkan);
  gratifikasi & respon layanan mulai kosong. Desktop: tabel gaya Excel (tempel, sisip baris); HP: kartu → form.
- **Pengesahan** (§9.3): Project Leader mengajukan (**Dibuat Oleh**, langsung tertanda tangan) → **Manager UL
  mengetahui** → FINAL. Dokumen bisa diedit (Teks/Excel) dan dimuat ulang dari data
  (`project_leader_document_records`).
- **Siapa yang melihat:** Project Leader unitnya, Super Admin, dan Manager UL UL-nya (hanya baca + mengetahui),
  juga di Monitoring → Verifikasi Laporan dan Portal Manager UL. Akun kantor induk, TL, dan Koordinator **tidak**,
  karena laporan memuat data pribadi pegawai (KTP, BPJS, rekening).
- Format **Jadwal Meeting JPT, Hak Normatif, dan Struktur Organisasi** belum diberikan user (susunan usulan),
  dan bagian I–III Jadwal Administrasi terpotong di gambar (diturunkan dari kriteria SLA); semuanya bisa diubah.

## 9. Laporan & Alur Pengesahan

### 9.1 Jenis laporan

| Laporan | Modul | Penyusun | Isi utama |
|---|---|---|---|
| Laporan Operasi Pembangkit | Operasi (Akses 1) | Koordinator/Office Operasi | I Sampul · II Daftar Isi · III Lembar Pengesahan · IV Resume Statistik (10 kegiatan + Jadwal Kegiatan Operasi, grafik batang & lingkaran 3D; *Input Data Aplikasi Pembangkit* dihitung dari lembarnya sejak 2027-01-02) · V Laporan Operasi (semua jadwal/input, landscape, termasuk **Jadwal Shift Operator** Kerja Shift & Non Shift lengkap dengan warna kode shift/rekap/kehadiran nyata dari Operator serta live-refresh dokumen tersimpan, dan **Jadwal Kegiatan Operasi** Harian/Mingguan/Bulanan/Non Rutin tepat sesudahnya; poin **11 Pembuatan Patrol Check** = **rekap bulanan** Patrol Check Mesin per mesin (hari diperiksa, item N/TN, % normal, lanjut FLM/CM) + daftar temuan TN & tindak lanjut — garis merah bila belum ada; poin **12 Laporan 5S5R** = **rekap bulanan** Program 5S 5R (matriks program × tanggal, ringkasan per shift, temuan Kurang Baik/Rusak, rencana vs realisasi jadwal); **Unsafe Action & Condition tidak lagi dimuat** (dilaporkan K3)) · VI Lampiran (daftar dokumen; **form Patrol Check per mesin dan lembar harian 5S5R berfoto ikut dicetak sebagai lampiran hanya di PDF (pratinjau/unduh/cetak)**, tidak dimuat di halaman editor; sejak 2026-12-09 setiap entri Patrol Check & setiap hari 5S5R menjadi bagian PDF tersendiri sehingga hanya lembar baru yang dirender, dan foto masuk PDF sebagai salinan 800 px) |
| Laporan Pemeliharaan Pembangkit | HAR (Akses 1) | Koordinator/Office Pemeliharaan | Sampul · **Resume Statistik** (2 lembar landscape, lihat di bawah) · Lembar Pengesahan · Daftar Isi · seluruh jadwal, formulir, dan input pemeliharaan |
| Laporan K3 Lingkungan Pembangkit | K3 (Akses 1) | Koordinator/Office K3 | Semua input & formulir (formulir portrait, tabel lain landscape), Dokumen IK, matriks Pembuatan IK tahunan |
| Laporan Logistik & Gudang | Logistik | Office Logistik | I Sampul · II Lembar Pengesahan · III Daftar Isi · IV Jadwal · V Input |
| Laporan PdM & Maturity Level | PdM | PIC PdM | I Sampul · II Daftar Isi · III Lembar Pengesahan · IV Jadwal · V Input |
| Laporan Operasi / Laporan Pemeliharaan / Laporan K3 & KAM (laporan per bidang) | Akses 2 | Staf divisi | Buku menu divisi (Akses 2) sesuai urutan arsip unit — **per UL** sejak 2026-12-04: data seluruh unit aktif UL digabung dalam satu tabel tanpa sekat per unit, atas nama UL (lihat di bawah). **Laporan Operasi sejak 2026-12-28:** Sampul · Daftar Isi (tanpa Lembar Pengesahan) · 29 bab sesuai Daftar Isi arsip UL (lihat di bawah). **Laporan K3 & KAM sejak 2026-12-27:** Sampul · Daftar Isi (status Terisi/Belum diisi + halaman) · 22 lembar input & formulir K3 sesuai urutan menu (lihat di bawah) |
| Laporan CBM, PDM & Maturity Level UPDK Kendari | UP Kendari | Tim CBM PDM | Per **semester**, tanpa alur pengesahan: Sampul · Daftar Isi (termasuk lampiran) · Resume Statistik · IK & Sertifikat · CBM & PDM · Lampiran (§8.16) |
| Laporan Koordinator Project UP Kendari | UP Kendari | Project Koordinator | Per bulan: Sampul; data laporan menyusul (§8.16) |
| Laporan Koordinator Project | Project Leader | Project Leader | Sampul · Lembar Pengesahan · Daftar Isi · Data & Formasi Tenaga Kerja · Jadwal Shift · Jadwal Meeting JPT · Jadwal Administrasi Program · Jadwal Penyampaian Laporan · Hak Normatif · BPJS · DPLK · Struktur Organisasi (§8.17) |
| Laporan Integritas Layanan Publik | Project Leader | Project Leader | Sampul · Lembar Pengesahan · Gratifikasi & Konflik Kepentingan · Respon Layanan Publik; tanpa kejadian = NIHIL (§8.17) |
| Resume Bulanan per modul | Semua modul | Otomatis | KPI & arah data, grafik 3D, tabel (§8.11) |
| SLA per divisi & Laporan SLA Gabungan | Semua divisi | Otomatis (Super Admin) | Lembar SLA kontrak, pencapaian dari inputan, Denda/Tidak Denda; gabungan: sampul + 6 divisi + rekap (§8.12) |
| Laporan UL: Pengusahaan Pembangkit, Logistik, K3L (+ PPT bulanan) | UL | Admin UL (dokumen editable) | I Sampul · II Daftar Isi · III Lembar Pengesahan · bagian per laporan (akumulasi seluruh unit, perbandingan per unit, grafik 3D) · Status Laporan & Kelengkapan Input (§8.13) |

**Laporan per bidang = per UL** (keputusan user 2026-12-04): Laporan Operasi, Laporan
Pemeliharaan dan Laporan K3 & KAM (kartu kedua di menu Laporan masing-masing bidang) tidak lagi
per unit, melainkan per **UL**. Isinya gabungan seluruh unit aktif dalam UL tersebut **tanpa
pengelompokan per unit**: mis. Kinerja Pembangkitan UL PLTD Poasia memuat mesin PLTD Poasia lalu
langsung dilanjutkan mesin PLTD Poasia Containerized (unit induk dulu, lalu unit berikutnya), dengan
kop/nama sentral atas nama UL ("UL PLTD Poasia" → "PLTD Poasia"). Record yang disimpan sekali per
unit per bulan (pemakaian BBM/pelumas, jam mesin, formulir K3 beserta itemnya, dll.) digabung:
pembacaan per mesin/jenis disatukan, item disambung, jumlah dijumlahkan. Dokumen, workflow
(ajukan → setujui → sahkan) dan penanda tangan disimpan pada **unit induk UL** (unit aktif pertama,
sama seperti Laporan UL); dokumen lama per unit tidak dipakai lagi (versi body dinaikkan: Operasi
v5, Pemeliharaan v9, K3 v3) sehingga isi dibangun ulang per UL. Tautan lama `unit_id` membuka UL unit
tersebut; pengguna salah satu unit UL dapat membuka laporan UL-nya. Halaman menu Laporan Operasi,
Laporan Pemeliharaan dan Laporan K3 kini memfilter **Unit Layanan (UL)** + Bulan + Tahun; **Laporan
Project** (Akses 1) dan Resume Bulanan tetap per unit — unitnya dipilih di dalam kartu Laporan
Project ("Unit Pembangkit", tampil bila UL berisi lebih dari satu unit). Halaman input/menu bidang
tetap per unit seperti semula.

**Isi Laporan Operasi** (Daftar Isi dari user, 2026-12-28), nomor halaman 1 = Ikhtisar Sentral: Ikhtisar Sentral ·
Berita Acara kWh Feeder · Berita Acara Pemeriksaan Fisik BBM dan Pelumas · Rekap BBM dari Januari sampai Sekarang ·
Rekap Pelumas · Pelumas · Rincian BBM per jenis · Rincian Pelumas · Neraca Daya & Inventarisasi · Beban Tinggi · Beban
Harian Tertinggi · Indikator · Data Kinerja · Jam Operasi · Jam HAR (PO dan MO) · Jam Gangguan · Kali Gangguan · FJK
Mesin · kWh KIT · kWh PS · Stand kWh Meter · BBM per jenis · Rekap BBM · Tara Kalor · SFC · Gangguan Feeder · TUG 9 BBM &
Pelumas.
- Jenis BBM mengikuti Master Jenis BBM dan tangki unit (HSD, MFO, dst.). Tiap bab = PDF menunya di Input Laporan Operasi atau Berita Acara.
- Bab tanpa menu: **Neraca Daya** = Master Mesin dan beban puncak Logsheet (cadangan daya = jumlah DMP − beban puncak
  bersama; mesin yang dayanya belum diisi disebut namanya dan tidak masuk jumlah); **Beban Harian Tertinggi** = jumlah
  beban semua mesin pada jam yang sama di Logsheet Operator; **Indikator** = lembar NERC-GADS; **Gangguan Feeder** = kejadian
  di Lembar Mutasi Operator yang menyebut feeder/penyulang, atau nama feeder beserta kata gangguan.
- Laporan memuat seluruh unit UL siapa pun pembukanya (termasuk TL Ophar). Jenis pelumas bernama dan bersatuan sama dari
  beberapa unit menjadi satu kolom. Tabel dengan banyak mesin (lebih dari 10–15 kolom) dilanjutkan pada tabel berikutnya ("No. Unit 1 s.d. …").
- Executive Summary dan lembar susunan 2026-12-22 (Data Pembangkit, Heat Rate, Data Pemeliharaan, Data Gangguan, Rekap
  Pemakaian harian) tidak dicetak lagi; lembarnya masih ada di kode. Dokumen tersimpan berubah setelah **Muat Ulang dari Data**.

**Isi Laporan K3 & KAM** (permintaan user 2026-12-27): setiap lembar mengikuti halaman input Akses 2-nya —
judul, urutan kolom, urutan baris, dan kop (logo PLN, baris organisasi, judul + periode, logo K3 di atas kotak
No. Dokumen/Revisi/Tanggal). Nomor, revisi, tanggal, dan halaman dokumen diambil dari yang disimpan di
halaman input; halaman yang tidak punya kotak dokumen (Time Frame, Kecelakaan, Patrol, Sertifikasi) tidak
diberi nomor. **Semua garis tabel hitam**; huruf hitam, kepala tabel abu-abu, tanpa baris belang. Tiap form
satu lembar, tegak atau mendatar sesuai lebar tabelnya; form yang belum diisi tetap punya lembar dengan
keterangan "Belum diisi pada periode ini." Data beberapa unit dalam satu UL diberi nomor urut lanjut, hari dan
jam kerja per orang tidak dijumlahkan, dan lokasi kotak P3K tidak digandakan. PDF per menu memakai lembar yang sama.

**Lembar yang belum disimpan pada bulan laporan** (permintaan user 2026-12-28) diisi menurut urutan ini. Laporan
hanya membaca; tidak ada yang ditulis ke data input.
1. **Data bulan yang sama dari menu lain:** Input Laporan Project K3 (12 lembar yang punya tombol "Tarik dari Input Project"),
   Time Frame Laporan Project K3, dan Sertifikat Peralatan. **Hari & Jam Kerja** dihitung dari Master Pegawai, Jadwal Shift, dan absensi;
   **Laporan Bulanan Jam Kerja** dari lembar Hari & Jam Kerja ditambah kumulatif bulan sebelumnya. Lembur tidak
   tercatat di aplikasi, jadi kolomnya "-" dan jumlahnya 0.
2. **Bulan terakhir yang tersimpan**, dengan periode aslinya di kop, keterangan di atas tabel, dan status "Data
   {bulan}" di Daftar Isi. Tidak berlaku untuk dua lembar kecelakaan.
3. **Daftarnya saja** (data master, atau daftar bawaan halaman) dengan kolom hasil kosong, status "Belum diperiksa".
   APAR, APD, dan alat tanggap darurat hanya dari data master unit itu.
4. Tidak ada sumber sama sekali: "Belum diisi pada periode ini."

Lembar yang sudah disimpan selalu dicetak apa adanya, termasuk bila barisnya kosong.

Prinsip isi laporan:
- Setiap tabel laporan = view PDF halaman aslinya, disisipkan dengan CSS
  terisolasi; isi laporan selalu sama dengan halaman input.
- Poin tanpa data dan tanpa sumber = tanda **garis merah** (bukan baris "belum
  ada data").
- Portrait & landscape digabung dalam satu PDF; Daftar Isi berisi nomor halaman
  nyata; sampul tanpa nomor.
- **Sampul Laporan Operasi, Pemeliharaan, dan K3 & KAM** (2026-12-28): satu desain korporat selembar A4 penuh dengan warna
  PLN (biru tua, biru, kuning, merah) dan motif petir, tanpa foto. Isinya tetap: logo PLN dan K3, judul, bidang,
  periode, nama perusahaan dan unit. Sama di PDF, tampilan baca, editor, dan Excel. Dokumen yang tersimpan dengan
  sampul lama ikut tampil dengan sampul baru; isinya tidak ditulis ulang.

### 9.2 Editor dokumen

Satu pintu: tombol **Buka Dokumen (Lihat, Edit & Cetak)** di menu Laporan modul.
Editor (`components/document/document-editor.tsx`) memiliki tiga mode:

1. **Teks** (ala-Word, TinyMCE) → PDF.
2. **Excel** (spreadsheet, x-data-spreadsheet) → Excel (.xlsx) & PDF. Sejak 2026-11-25
   mode Excel berupa **buku multi-sheet: 1 lembar = 1 sheet** — **Sampul** di sheet sendiri,
   lalu Daftar Isi, Pengesahan, dan setiap jadwal/input pada sheet masing-masing (tab di
   bawah editor). Nama sheet = nama inputan dari Daftar Isi (atau judul kop), disingkat
   ≤ 31 karakter (mis. "Jadwal Performance Test Mesin", "Patrol Check Mirrlees #1").
   Dibangun dari isi dokumen yang sama dengan PDF (`lib/report-book.ts`); grid tersimpan
   `content_grid.sheets[]`, PDF mencetak tiap sheet di halaman baru
   (`DocumentGridBuilder::gridToHtml`). Grid lama satu sheet tetap didukung.
3. **Pratinjau PDF** — iframe hasil cetak persis (di HP: tombol buka/unduh).

Tombol **Unduh Excel** (semua mode) mengunduh **satu file .xlsx berisi banyak sheet** yang
sama dan **tampilannya sama dengan PDF** (`lib/report-layout-workbook.ts`: tiap lembar diukur
dari tata letak PDF, lalu ditulis sebagai sel dengan ukuran, warna, garis, huruf, logo, dan
grafiknya; sampul sebagai satu gambar utuh). Lembar tersusun dari Sampul sampai akhir laporan,
**warna tab tiap lembar berbeda**, dan nomor di Daftar Isi = nomor lembar (bisa diklik). Grid yang
sudah diedit & disimpan di mode Excel ditulis apa adanya (`lib/report-workbook.ts`); tombol
**Unduh PDF** tetap. Berlaku untuk semua modul (Operasi, Pemeliharaan, K3, Logistik, PdM,
Laporan UL, SLA, Pengusahaan, Keuangan) karena memakai editor yang sama.

Tombol **Simpan** dan **Muat Ulang dari Data**. Isi disimpan per unit + jenis +
periode (`*_document_records` / `operasi_report_documents`). No. Dokumen ISO
editable di dalam dokumen.

**Optimasi Kinerja & Gulir Dokumen Laporan Besar** — sejak 2026-12-08 (berlaku untuk seluruh modul via `<DocumentEditor />`):
- **Tampilan Baca Tervirtualisasi & Shadow DOM** (`lib/document-sections.ts` + `components/document/document-read-view.tsx`): HTML laporan dipecah per bagian halaman (`Sampul`, `Daftar Isi`, `Lembar Pengesahan`, hingga masing-masing bab input/jadwal); CSS dikompilasi sekali melalui `CSSStyleSheet` bersama (`adoptedStyleSheets`), gambar dimuat secara malas (`loading="lazy"`), dan hanya bagian di dekat area pandang (`IntersectionObserver`) yang dirender penuh sementara bagian di luar layar ditahan dalam placeholder bertinggi tetap agar gulir tetap ringan tanpa kehilangan data maupun urutan halaman.
- **Bilah Navigasi Bagian & Mode Baca**: tersedia dropdown **Loncat ke Bagian** (plus klik langsung tautan `#` pada Daftar Isi) dan saklar tampilan **Semua Bagian** / **Per Bagian** (satu bab penuh per layar dengan tombol *Sebelumnya* / *Berikutnya*).
- **Lazy Excel Grid & Edit Teks Terbatas**: konversi HTML ke grid multi-sheet Excel (`reportBook()`) hanya dijalankan saat pengguna membuka tab **Excel**, bukan saat halaman pertama dibuka; dan saat **Edit Teks** pada dokumen besar (`≥ 80 KB`), TinyMCE otomatis memakai tinggi area edit terbatas (*bounded viewport*) agar toolbar tetap terlihat dan halaman tidak membeku.

**Pratinjau/Unduh PDF Laporan Besar — Dibuat di Latar Belakang** — sejak 2026-12-09 (seluruh Laporan Project Operasi, Pemeliharaan, K3, Logistik, PdM; Laporan Divisi/Pengusahaan Operasi, Pemeliharaan, K3; dan Laporan UL):
- Unit dengan data banyak membutuhkan render dompdf ±30–60 detik atau lebih, melebihi batas tunggu web server (sebelumnya muncul **504 Gateway Time-out**). Kini PDF **dibuat setelah respons terkirim** (`App\Services\Reports\BackgroundReportPdf`, Laravel `defer()`, tanpa antrean/worker), sehingga halaman pratinjau tidak pernah tertahan.
- **Semua PDF lain** (dibuat langsung, bukan di latar belakang) juga tidak pernah menampilkan tab kosong (2026-12-23): tab baru menampilkan lembar berkilau sampai PDF siap, dan Unduh PDF menampilkan kartu tunggu di halaman yang sama.
- Selama dibuat, pratinjau (iframe), tab baru, maupun **Unduh PDF** menampilkan halaman tunggu (`reports/pdf-waiting.blade.php`) dengan penghitung waktu yang memeriksa status tiap ±2 detik lalu **otomatis menampilkan/mengunduh PDF** begitu siap. Bila gagal, tampil pesan dan tombol **Coba lagi**.
- PDF jadi **disimpan permanen** di `storage/app/private/report-pdfs/{laporan}/{kunci}.pdf`. Kunci = hash seluruh isi yang dicetak (HTML, CSS, versi template, lampiran), sehingga peninjau berikutnya dalam alur pengesahan berjenjang mendapat PDF **seketika**. Setiap perubahan data/dokumen/tanda tangan/lampiran otomatis membuat file baru, dan file lama dihapus.
- **Satu render per laporan dalam satu waktu** (kunci atomik di cache), meskipun banyak pengguna membukanya bersamaan.
- **Render di proses PHP CLI terpisah** (sejak 2026-12-09): render tidak lagi berjalan di dalam proses PHP-FPM (yang dipotong batas waktu/memori server sehingga status macet "sedang dibuat" selamanya), tetapi diserahkan ke proses lepas `php artisan reports:render-pdf {job}` (`REPORT_PDF_DETACHED`, bawaan aktif; bila proses gagal dimulai dalam 12 detik → kembali ke `defer()`). Render mengirim *heartbeat* tiap bagian selesai; bila tidak ada kabar 3 menit (20 detik bila prosesnya terbukti sudah berakhir, 10 menit bila prosesnya masih ada), render dianggap mati. Halaman tunggu otomatis melanjutkan dari bagian yang sudah jadi dengan lebih sedikit proses (2, lalu 1) selama setiap kali ada kemajuan (sejak 2027-01-02, maks. 12 kali); bila berhenti dua kali di tempat yang sama, tampil pesan gagal + **Coba lagi**.
- Halaman tunggu kini menampilkan **progres** ("Bagian x dari y selesai" / "Menggabungkan halaman…") dan memeriksa status tiap 0,7 detik lewat tautan bertanda tangan (`report-pdf.status`, `report-pdf.show`), sehingga laporan tidak dibangun ulang hanya untuk menanyakan status atau mengambil PDF yang sudah jadi.
- Laporan Operasi: hasil render yang jumlah halamannya lebih sedikit dari jumlah bagian dianggap gagal dan tidak disimpan.
- Saklar `config('reports.pdf_background')` (`REPORT_PDF_BACKGROUND`, bawaan aktif; dimatikan saat pengujian → render langsung tanpa penyimpanan, seperti perilaku lama).
- **Render per bagian, cache per isi, paralel** (sejak 2026-12-09, `App\Services\Reports\SectionPdfRenderer`): setiap poin Daftar Isi (`.op-section`, `.har-section`, `.k3-section`, `.lg-section`, `.pdm-section`, `.op-p-section`, `.ul-section`) dirender sebagai dokumen dompdf sendiri dan disimpan di `storage/app/private/report-pdf-parts` menurut hash isinya (CSS + HTML). Perubahan data satu poin hanya merender ulang poin itu; bagian yang belum ada dirender **bersamaan** oleh beberapa proses `php artisan reports:render-pdf-parts` (`REPORT_PDF_WORKERS`, `auto` = menurut banyaknya kerja, maks. jumlah CPU dan 4 (8 sebelum 2027-01-02); proses utama ikut merender). Bila worker gagal (mis. PHP CLI tidak ditemukan → isi `REPORT_PDF_PHP_BINARY`), bagian dirender di proses utama dan hasilnya tetap sama. Bagian yang tidak dipakai 21 hari dihapus otomatis.
- **Font subsetting** aktif (huruf laporan dipakai bersama, lihat di bawah) dan logo PLN untuk PDF diperkecil ke 600 px (transparansi tetap, `storage/app/pdf-assets`). Logo ukuran penuh beralpha diproses dompdf piksel per piksel.
- Hasil ukur Laporan Operasi Bulanan PLTD Poasia Nov 2026 (35 halaman, lokal): render pertama **37 → 17,6 detik** (4 worker; 13,6 detik dengan 8), render setelah perubahan sebagian **±2–5 detik**, ukuran PDF **5,1 → 2,3 MB**. Nomor halaman Daftar Isi tetap dihitung dari halaman nyata.
- **Percepatan lanjutan** (sejak 2026-12-21): tiap bagian hanya membawa aturan CSS yang dipakainya (`SectionStyles`), logo kop dicetak sebagai gambar tanpa transparansi (`PrintLogo`), gambar yang sama disimpan sekali dalam berkas gabungan, dan PDF yang tidak berubah tidak dikirim ulang ke browser yang sama (ETag/304). Hasil ukur lokal PLTD Poasia: render pertama Des 14,2 → 7,8 detik dan Nov 16,7 → 7,6 detik; penggabungan ulang 557 → 256 ms dan 702 → 386 ms; ukuran 2,01 → 0,79 MB dan 2,95 → 1,15 MB.
- **Huruf laporan dipakai bersama** (sejak 2026-12-30, `App\Support\PdfFonts`, `PdfWriter`, `PdfCanvas`): dompdf dulu membongkar ±5.800 bentuk huruf tiap gaya DejaVu (biasa, tebal, miring) di **setiap** bagian hanya untuk mengambil beberapa puluh huruf; pada Laporan Project Operasi 186 bagian ini menghabiskan lebih dari separuh waktu satu lembar biasa. Kini huruf diperkecil **sekali** ke daftar huruf & simbol laporan (Latin, satuan, panah, ✓ ☐ ⚠ dst.), disimpan di `storage/app/pdf-assets/fonts` (`reports.pdf_font_cache`, aman dihapus) dan disematkan apa adanya. Dokumen yang memakai karakter di luar daftar, atau server yang foldernya tidak bisa ditulis, otomatis memakai cara lama, sehingga **tidak ada karakter yang hilang**.
- **Bagian disimpan begitu selesai** (sejak 2026-12-30), tidak lagi menunggu semua proses rampung: render yang terputus di server melanjutkan dari bagian yang sudah jadi. Pembagian kerja antar proses memakai jumlah elemen halaman, bukan panjang berkas (yang sebagian besar isinya logo dan foto).
- **Jumlah proses mengikuti kerja** (sejak 2026-12-31): menyalakan satu proses memakan ±0,8 detik CPU, dan jumlah CPU yang terbaca di hosting bersama bukan jatah akun. Proses tambahan hanya dinyalakan bila kerjanya sepadan (±2 detik), proses utama ikut merender, dan semua mengambil bagian dari satu antrean. Tiruan server CPU kecil, 31 bagian Laporan Project Pemeliharaan dari nol: **11,5 → 8,4 detik**. Render di atas 15 detik mencatat jumlah proses dan lima bagian terlama di `storage/logs/laravel.log` (*Report PDF render took long*).
- **Resume Statistik Laporan Project Pemeliharaan** (sejak 2026-12-31, `App\Services\Har\HarResumeStatistik`): tepat setelah Sampul, bentuknya sama dengan Laporan Project Operasi dan K3. Lembar 1 berisi kalimat kesimpulan, lingkaran rata-rata kinerja, batang capaian setiap data, donat realisasi Jadwal Kegiatan, dan Work Order 6 bulan. Lembar 2 berisi tabel (Jadwal · Work Order, Service Request & Gangguan · Input & Formulir), kegiatan per tanggal, P0–P5 per mesin, dan tanda tangan. Semua angka dihitung dari data unit pada bulan itu: yang belum diinput tertulis *Belum ada input* tanpa persen dan tidak menurunkan rata-rata, baris bawaan jadwal yang belum disimpan tidak dihitung, dan rata-rata dibatasi 100% per baris. *Input Data Aplikasi Online* dihitung dari lembar Input Data Aplikasi Online Pemeliharaan (sejak 2027-01-02; sebelumnya dari Jadwal Kegiatan).
- **Centang di Laporan Project Pemeliharaan berlatar hijau** (sejak 2026-12-31): Jadwal Kegiatan, Jadwal Pembuatan IK, dan Patrol Check (N hijau, T merah muda) memakai warna yang sama dengan halaman inputnya; di hari libur hijaunya lebih tua agar tetap terlihat di kolom merah. Rencana IK yang belum terlaksana = sel kuning kosong, tidak lagi huruf R.
- **Jadwal Piket Patrol Check di Laporan Project Pemeliharaan sama dengan halaman jadwalnya** (sejak 2027-01-02, `Har\JadwalPatrolCheckController::rows`): hanya Harmes/Harlist unit (keputusan 2026-12-10), realisasi termasuk yang terbaca dari input Patrol Check Pemeliharaan. Sebelumnya laporan mencari petugas dari kata jabatan, sehingga operator shift, TL, dan staf kantor ikut tercetak bersama rencana lama mereka, sedangkan *ASME & Elec* tidak. Baris Patrol Cek di Resume Statistik ikut memakai angka ini. Lebar kolom dihitung dalam persen sehingga kolom Target dan Analisa Kinerja tidak lagi terpotong, maksimal 13 petugas per lembar; PDF yang diunduh dari halaman jadwal (juga Inventarisasi Tools & Material) memakai susunan yang sama.
- **Tabel sebulan dicetak per lembar di Laporan Project Pemeliharaan** (sejak 2026-12-31, `App\Services\Reports\LongTableSheets`, `Har\DocumentController::ROWS_PER_SHEET`): mesin rendernya sama dengan laporan non project, tetapi non project mencetak tiap lembar sebagai bagian sendiri, sedangkan di laporan project Kondisi Abnormal & Gangguan serta Material & Peralatan sebulan penuh menjadi **satu** bagian. Waktu dompdf naik jauh lebih cepat daripada jumlah barisnya (Kondisi Abnormal: 20 baris 0,6 detik, 200 baris 8,4 detik, 350 baris 20,8 detik). Kini PDF-nya dipotong per ±40 baris (Kondisi Abnormal), ±100 baris (Material & Peralatan), dan ±60 baris (rekap Laporan Gangguan). Kepala tabel berulang, nomor berlanjut, kop hanya di lembar pertama, TOTAL dan catatan hanya di lembar terakhir, Daftar Isi tetap satu baris. Bulan dengan baris sedikit, dokumen di editor, Excel, dan dokumen tersimpan tidak berubah; dokumen tersimpan ikut lebih cepat.
- Hasil ukur lokal (8 proses, tiruan 186 bagian dari data PLTD Poasia, 195 halaman): render pertama **40,8 → 21,9 detik**, dibuka ulang setelah sebagian kecil berubah **±4 detik**, ukuran 3,6 → 2,9 MB. 72 halaman laporan Poasia Nov & Des 2026 dibandingkan dengan cara lama: gambar tiap piksel dan teksnya sama persis.
- **Laporan Project Operasi sebulan penuh ±3× lebih cepat** (sejak 2027-01-02). Lembar Patrol Check (sampai ratusan per bulan, 25 baris × 12 kolom) memakan empat per lima waktu render. Kini dompdf hanya menata satu sel per baris, lalu isi kolom No s.d. TN digambar langsung di tempat yang sama (`App\Services\Reports\PatrolChecklistRows`); kop, catatan, foto, dan pindah halaman tetap ditata dompdf, dan baris yang teksnya tidak muat satu baris tetap memakai cara lama. Lembar satu mesin dirender per 10 lembar (Hal. 1–10, 11–20, …), sehingga satu entri baru hanya merender ulang satu dokumen. Tabel sebulan (rekap Patrol Check dan 5S5R, Monitoring FLM, Kondisi Abnormal, Material & Peralatan, Permit to Work) dicetak per lembar seperti di Laporan Project Pemeliharaan (`Operasi\LaporanDocumentController::ROWS_PER_SHEET`). Logo kop lampiran diambil dari satu berkas, bukan disalin ke tiap lembar.
- Hasil ukur tiruan sebulan penuh (372 Patrol Check, 93 shift 5S5R berfoto, ±565 halaman, dari nol): **61 → 21 detik** dengan 8 proses, 28 detik dengan 4 proses, 58 detik di CPU 2 inti; memori proses utama 584 → 344 MB, memori semua proses bersama-sama 531 MB dengan 4 proses. Isi laporan sama; 37 halaman Patrol Check yang dibandingkan gambarnya sama dengan cara lama.
- **Penyebab render berhenti tercatat** (sejak 2027-01-02): bila PHP kehabisan memori atau waktu, log memuat *Report PDF render process ended before the report was done* beserta sebab aslinya, dan halaman tunggu menyebutkannya. Bila proses dibunuh server tanpa pesan, log memuat *Report PDF render stopped without finishing* dengan bagian terakhir yang selesai. Batas memori dan waktu kini hanya dinaikkan, tidak pernah diturunkan di tengah render (sebelumnya penggabungan lampiran menurunkan 1024 MB menjadi 512 MB).

**Lampiran / Dokumen Pendukung (Merge PDF Otomatis)** — sejak 2026-12-08:
- Tersedia tombol **Lampiran** pada kartu tiap laporan di menu Laporan per modul
  (Operasi, Pemeliharaan, K3, Logistik, PdM), hub **Laporan** Project Leader (`/laporan`),
  dan bilah aksi **Editor Dokumen** (`<DocumentEditor />`) untuk seluruh **8 laporan**
  (5 Laporan Project + 3 Laporan Divisi/Pengusahaan).
- Pengguna yang berhak mengubah laporan dapat mengunggah multi-file **PDF** atau
  **gambar** (`JPG`, `JPEG`, `PNG`, `WEBP`, maks. 20 MB/file) dengan cara
  **drag and drop** ke area unggah maupun klik pilih file, mengelola antrean file
  sebelum dikirim, mengatur urutan (`sort_order`), mengunduh file asli, atau
  menghapus lampiran selama status workflow masih dapat diedit (Draft/Ditolak).
- Saat mencetak/mengunduh PDF laporan utama (dan pada tab **Pratinjau PDF**),
  `ReportAttachmentMerger` otomatis menggabungkan seluruh lampiran aktif di bagian
  akhir dokumen sesuai urutan (gambar dikonversi ke halaman A4 portrait; PDF
  digabung via `pypdfium2` dengan fallback FPDI).

**Editor IK (semua modul: K3 Dokumen IK, IK Pemeliharaan, Operasi, Logistik, PdM)** —
keputusan user 2026-11-18:
- Tanpa form terpisah: pengguna **mengetik langsung di selembar kertas A4 portrait** yang
  sama dengan hasil cetak (`components/instruksi-kerja/visual-editor.tsx`).
- Tombol tiap bagian: gaya poin, bernomor/subjudul, lanjutan nomor, naik/turun, hapus.
- Pintasan: Enter poin baru, Backspace di awal poin = gabung, tempel banyak baris = banyak
  poin, Tab/Shift+Tab sub-poin, Ctrl+B tebal, Ctrl+S simpan.
- Tab **Edit Dokumen / Pratinjau PDF**: PDF asli dari server di viewer browser — dokumen
  tersimpan, atau isi yang sedang diedit lewat `…/pratinjau` (tidak menyimpan).

### 9.3 Alur pengesahan (workflow)

**Laporan Pembangkit (Akses 1)**

```text
Draft ──Ajukan──▶ Diajukan ──Verifikasi (Koordinator)──▶ Verifikasi
      ──Setujui (Team Leader)──▶ Disetujui ──Sahkan (Manager UL)──▶ Final
                    └────────────── Tolak (setiap tahap) ──▶ Ditolak — Perlu Perbaikan
```

- Lembar Pengesahan: Memeriksa (Koordinator divisi) · Menyetujui (Team Leader:
  TL Operasi untuk Operasi, TL K3 untuk K3, TL Pemeliharaan untuk HAR, Logistik,
  PdM) · Mengesahkan (Manager UL).
- **Tata letak Lembar Pengesahan** (diseragamkan 2026-12-08 pada seluruh format laporan —
  Laporan Project 5 modul, Laporan Operasi Divisi, dan Laporan UL): pola piramida 2 baris:
  - Baris 1 kiri: **Disetujui Oleh** (Team Leader bidang / TL Ophar / Project Leader)
  - Baris 1 kanan: **Dibuat Oleh** (Koordinator divisi / Staf Operasi / Admin UL)
  - Baris 2 tengah bawah (`colspan="2"`): **Mengetahui** (Manager UL)
  Urutan langkah approval di sistem tetap: Verifikasi (Koordinator) → Setujui (TL) → Sahkan (Manager UL).
- **Koordinator tercetak sebagai Officer** (2026-12-28): di bawah tanda tangan Laporan Project dan lembar jadwalnya, jabatan
  *Koordinator K3* tertulis **Officer K3**, begitu juga Operasi, Pemeliharaan, PdM, dan Logistik
  (`EmployeePosition::signerText()`). Hanya teks tanda tangan: role, jabatan di Data Pegawai, tahap persetujuan, dan akses tetap
  Koordinator. Dokumen yang sudah tersimpan ikut berubah saat dibuka.
- **Struktur TL unit** (§4) menentukan pemegang langkah TL, dipetakan terpusat di
  `ReportSignatories::holder()` / `effectivePosition()`:
  - unit **TL Ophar**: langkah TL Operasi & TL Pemeliharaan → **TL Ophar** (jabatan
    tercetak "Team Leader Ophar"); TL K3 tetap.
  - unit **containerized**: nama TL pada formulir → **Project Leader** unit. Tahap TL pada
    **approval laporan** (`approver()`) → **TL Operasi** unit induk UL-nya (2026-12-23), dan
    khusus **Laporan Project K3 & Laporan Pengusahaan K3 → TL K3 & Keamanan** unit induk itu
    (2026-12-25). Penanda tangan dapat membuka laporan tersebut hanya untuk dibaca.
  - Berlaku juga untuk Laporan Pengusahaan, Laporan UL (unit induk UL), formulir HAR,
    IK Logistik/PdM, jadwal PdM, Berita Acara/TUG/BA Fisik Pelumas/Stand Meter Operasi,
    formulir K3, dan pemantauan penanda tangan yang belum terdaftar.
- Blok tanda tangan di dalam laporan: **Mengetahui** Project Leader · **Dibuat**
  Office divisi; untuk PdM: Koordinator Pemeliharaan + PIC PdM.

**Laporan Pengusahaan (Akses 2)**

- Diajukan oleh **Koordinator bidang** (2026-12-30; sebelumnya Staf) → **Menyetujui** Team Leader →
  **Mengesahkan** Manager UL. Tanpa Project Leader maupun Office.
- Staf, Team Leader, dan Akun Unit tetap membuka, mengisi, dan menyimpan laporan, tetapi tidak punya tombol
  **Ajukan**. Izinnya `operasi|har|k3.pengusahaan.submit`, dapat diatur di Role & Akses.
- Satu laporan per UL disimpan di unit induk UL, jadi yang mengajukan adalah Koordinator unit induk itu;
  Koordinator unit lain di UL yang sama dapat membuka laporannya.
- Laporan yang dulu diajukan Staf tetap berjalan; bila ditolak, Koordinator yang mengajukan kembali.
- Status setelah diajukan: "Diajukan — Menunggu Persetujuan Team Leader".

**Laporan milik Project Leader** (§8.17: Koordinator Project & Integritas Layanan Publik)

```text
Draft ──Ajukan (Project Leader, "Dibuat Oleh")──▶ Disetujui ──Ketahui (Manager UL)──▶ Final
                    └────────────── Tolak (Manager UL) ──▶ Ditolak — Perlu Perbaikan
```

**Laporan UL** (§8.13, tabel & servis terpisah: `ul_report_*`, `UlReportWorkflow`)

```text
Draft ──Ajukan (Admin UL)──▶ Diajukan ──TL (Pengusahaan: TL Operasi "Membuat";
      Logistik: TL Pemeliharaan; K3L: TL K3 "Menyetujui")──▶ Disetujui ──Sahkan (Manager UL)──▶ Final
                    └────────────── Tolak (tahap terbuka) ──▶ Ditolak — Perlu Perbaikan
```

- TL per bidang = pemegang jabatan di unit induk UL (unit aktif pertama), sadar-delegasi.

**Aturan bersama**

- **Bulan laporan terkunci sampai 10 hari sebelum tanggal pengajuan** (2027-01-02, `ReportPeriodLock`,
  middleware `EnsureReportPeriodIsOpen`), agar tidak salah mengajukan laporan bulan yang belum berakhir:
  - Tanggal pengajuan = tanggal terakhir bulan itu (WITA). Laporan Desember dibuka 21 Desember, laporan
    Januari 21 Januari, laporan Februari 18 Februari (19 Februari di tahun kabisat).
  - Berlaku untuk semua akun **selain Super Admin**, di halaman Laporan tiap modul, dokumen dan PDF-nya
    (Laporan Project, non project, Project Leader), menu Laporan (semua modul), Laporan UL, dan Laporan di Portal.
  - Bulan yang belum dibuka tampil dengan gembok di pilihan Bulan/Tahun dan tidak bisa dipilih; tanggal
    bukanya tertulis di samping filter. Halaman yang dibuka tanpa bulan menampilkan bulan terbaru yang sudah dibuka.
  - Tautan langsung ke bulan terkunci dialihkan ke bulan itu dengan pemberitahuan; PDF, simpan, muat ulang,
    dan ajukan ditolak.
  - Laporan yang terlanjur diajukan terlalu awal tetap bisa dibuka penanda tangannya, supaya bisa ditolak.
  - Tidak dikunci: semua halaman input, Dashboard, Resume Bulanan, SLA, dan Monitoring (tidak diajukan).
- Penanda tangan selalu dicari dari jabatan pegawai unit
  (`ReportSignatories::holder`, sadar-delegasi) — tidak pernah nama hardcode.
- Unit tanpa Koordinator bidang (2026-12-28): Office bidang itu menggantikannya (PdM juga PIC PDM), lalu
  satu-satunya pegawai unit dengan role Koordinator bidang itu yang jabatannya teks bebas. Koordinator selalu
  didahulukan (`EmployeePosition::standIns`).
- Pegawai penanda tangan dibekukan saat **Ajukan**; perubahan delegasi berlaku
  untuk pengajuan berikutnya.
- Menandatangani hanya oleh akun pegawai pada tahap itu; tidak ada yang
  memproses tahap pertama atas laporan yang ia ajukan sendiri.
- Laporan yang sedang dalam alur terkunci dari edit/muat ulang.
- **Gambar tanda tangan hanya tercetak saat status Final.**
- Setiap langkah tercatat (`report_workflow_logs`) dan menotifikasi penanda
  tangan berikutnya serta pengaju.
- Pada tanggal terakhir bulan, pengaju diperingatkan untuk laporan yang belum diajukan (§7.3, 2026-12-29).

---

## 10. Aturan Bisnis & Kalkulasi

### 10.1 Operasi

1. **Carry-over stand awal:** `stand_awal(N) = stand_akhir(N−1)`; tanggal 1 =
   stand akhir hari terakhir bulan lalu (mesin sama). Berlaku untuk kWh produksi,
   kWh pemakaian sendiri, flow meter BBM, air, feeder. Stand awal tidak bisa
   diketik.
2. **kWh produksi** = `(stand_akhir − stand_awal) × faktor kWh`; **kWh netto** =
   produksi − pemakaian sendiri.
3. **Pemakaian BBM** = `(fm_akhir − fm_awal + tambah) × faktor kalibrasi`
   (faktor per unit/mesin, `calibration_factors`).
4. **Cummins flow meter IN/OUT** = `(IN_akhir − IN_awal) − (OUT_akhir − OUT_awal)`
   — rumus terisolasi, menunggu verifikasi tim operasi.
5. **SFC** = liter BBM (semua jenis BBM unit) ÷ kWh produksi (4 desimal); **SFC
   Netto** = liter ÷ kWh netto (3 desimal); 0 bila kWh ≤ 0; total/JMH/unit =
   jumlah liter ÷ jumlah kWh.
6. **Jam:** per mesin per hari OPS + PO + MO + GGN + Standby = **24 jam** (hari
   yang diisi; selain itu ditolak). Jam Siap Operasi = 24 − (OPS + PO + MO + GGN)
   = Standby; tidak disimpan.
7. **Subtotal periode** laporan harian: I = 1–10, II = 11–20, III = 21–akhir.
8. **Persediaan BBM:** periode 1–7, 8–14, 15–22, 23–akhir. Persediaan **pelumas:**
   1–10, 11–20, 21–akhir. Hanya penerimaan, pengiriman (BBM: TUG 8/Kembali Sewa
   SMP, Pinjam THAS; pelumas: TUG 8, TUG 10, Over Flow), dan koreksi saldo awal
   yang disimpan; pemakaian selalu dibaca dari Pemakaian BBM/Pelumas; saldo awal
   dibawa dari saldo akhir bulan lalu.
9. **Administrasi** = awal + terima − pakai − kirim; **selisih** = fisik −
   administrasi. Persediaan awal BA = fisik BA periode lalu.
10. **Pemakaian Pelumas** per sel = tambah + ganti (total dipakai sheet lain).
    Grease = jenis pelumas bersatuan Kg.
11. **Perincian & Rekap BBM** berbagi satu simpanan per jenis BBM sehingga sisa
    selalu sama; BA Pemeriksaan Fisik Pelumas mengambil angka dari Perincian
    Pelumas, liter terhitungnya menjadi default sisa fisik.
12. **Beban Tertinggi** = LOAD (kW) tertinggi per mesin per hari dari logsheet;
    hari tanpa logsheet memakai nilai lama.
13. **Kali Gangguan** = jumlah stop dengan penyebab gangguan (Start Stop Engine).
14. **Tara kalor (kWh/kCal)** = pemakaian BBM × nilai kalor ÷ kWh produksi per mesin per hari
    (otomatis, sel bisa dikoreksi; §8.3); total harian, JMH, dan angka unit =
    rata-rata sel terisi (> 0).
15. **Kinerja Termal** (CF, OF, SF, EAF, POF, FOF, FOR, SOF, EFOR, SdOF, EFF) —
    konstanta 860 / 10289 / 0,949 di `KinerjaTermalSheet`.
16. Validasi: field MFO hanya untuk mesin berjenis BBM yang sesuai; stand akhir ≥
    awal kecuali reset meter eksplisit.

### 10.2 Operator

1. **Presensi:** jarak (haversine) ke titik unit ≤ radius; satu absen masuk per
   tanggal kerja (WITA, `Asia/Makassar`); absen pulang menutup absen masuk
   terbuka ≤ 20 jam (shift malam tetap satu record). Absen masuk mencatat kode
   shift dari Jadwal Shift dan menit terlambat; mulai 20:00 dengan jadwal besok
   = M → tanggal kerja besok. Di luar jadwal (OFF/cuti/belum dijadwalkan) absen
   tetap boleh dengan catatan wajib. Tidak ada jendela jam absen.
2. **Kode absensi:** P (Pagi 08–16), S (Sore 16–24), M (Malam 00–08), OFF, C
   (Cuti), SKT (Sakit), I (Izin), A (Alpha). "S" = Sore, berbeda dari "SKT".
3. **Isi Otomatis Jadwal Shift:** pola OFF, OFF, S, S, P, P, M, M; fase default
   A = 0, B = 6, C = 2, D = 4; melanjutkan siklus dari 2 kode terakhir bulan
   lalu. Non-shift: P di hari kerja, OFF Sabtu/Minggu/libur nasional. Kode absen
   (C/SKT/I/A) dan sel hasil pengajuan yang sudah ada tidak ditimpa.
4. **Kode jadwal = rencana; kehadiran = presensi.** Status per hari: hadir,
   terlambat, tidak hadir (kode kerja, tanggal lewat, tanpa absen), menunggu
   (hari ini), di luar jadwal. **% Hadir = hari kerja hadir ÷ hari kerja wajib.**
   Rekap tidak disimpan, dihitung `AttendanceCalculator`.
5. **Pengajuan:** izin/sakit/cuti menulis I/SKT/C pada setiap hari non-OFF; pengajuan
   **izin** dibatasi maksimal **1 kali per bulan** per pegawai (pengajuan izin yang
   ditolak atau dibatalkan tidak menghabiskan kuota); **tukar shift** (disederhanakan
   2026-11-24): pemohon memilih tanggal dan rekan yang ditukar, lalu Ajukan — **tidak
   dibatasi** (pemohon boleh libur, rekan boleh sedang bertugas, tanpa tanggal balasan,
   alasan opsional); TL yang membatasi saat menyetujui. Pengajuan masuk ke akun rekan
   (konfirmasi; rekan tanpa akun langsung ke TL), lalu disetujui TL. Saat disetujui,
   **kode jadwal keduanya pada tanggal itu ditukar** sesuai jadwal saat itu (hari
   kosong = OFF), mis. A Pagi ⇄ B Sore; pengajuan lama yang punya tanggal balasan
   ditukar juga pada tanggal tersebut.
   Pengajuan operator disetujui **TL Operasi** (serta Project Leader /
   Koordinator Operasi), sedangkan pengajuan staf HAR (Harmes, Harlist,
   ASME / Asmec / Aslist) disetujui **TL Pemeliharaan** (unit TL Ophar oleh
   TL Ophar; unit containerized tanpa TL oleh Project Leader). Pembatalan pengajuan
   yang disetujui mengembalikan sel.
6. **Lembar Mutasi:** shift pagi 08–16, sore 16–22, malam 22–08 WITA (sebelum
   08:00 = shift malam hari sebelumnya). Lembar baru memuat mesin aktif dan
   membawa tangki, peralatan, dan status dari lembar sebelumnya.
7. **Hari libur** (`holidays`) hanya mewarnai kolom, tidak mengubah shift.
8. **Opname kWh** (rumus user 2026-11-05): kWh PSST = kWh PS + susut trafo;
   kWh netto = total kWh produksi − kWh PSST; SFC bruto = total kWh produksi ÷
   total pemakaian BBM; SFC netto = total kWh netto ÷ total pemakaian BBM
   (kWh/liter). Pemakaian BBM = jumlah pemakaian Flowmeter BBM pada Opname BBM
   tanggal yang sama; SFC kosong bila belum ada.

### 10.3 Pemeliharaan

1. **SR Summary:** jumlah & persentase SR per kategori, status open/close.
2. **WO Summary:** WO terbit vs complete (status `is_closed`).
3. **Rekap WO per jenis** dengan kolom NO, WONUM, DESCRIPTION, REPORT DATE, SCHED
   START, SCHED FINISH, STATUS, WORK GROUP.
4. **Biaya:** default = Σ biaya jasa + material WO per bulan, akumulatif setahun;
   override manual bulanan bila diisi (ditandai di UI).
5. **WO tertunda:** alasan shutdown / material / jasa.
6. **Executive Summary** otomatis: jumlah SR, WO per jenis, % complete, total
   biaya, WO open/tertunda.

### 10.4 K3

1. **% Kesiapan emergency** = ready ÷ total; nilai teks (mis. level air,
   "Ready") ditampilkan apa adanya.
2. **Patroli kumulatif** = jumlah scan per lokasi sepanjang bulan.
3. **Status sertifikat/APAR** dari tanggal uji ulang/exp date: Aktif, Mendekati
   (≤ 60 hari, `config('k3.expiry_warning_days')`), Expired + sisa hari.
4. **Kecelakaan:** total luka ringan/berat/meninggal/kerugian; NIHIL bila kosong.

### 10.5 Logistik & PdM

- Kolom terhitung (stok akhir, ROP, kinerja, persen, jumlah terisi) selalu
  dihitung ulang di backend saat baca.
- Realisasi Prediktif: target, realisasi, dan kinerja dihitung dari hari rencana
  vs realisasi.

### 10.6 Foto eviden wajib (2026-12-28)

Diperiksa di server (`App\Support\RequiredEvidence`) sebelum foto apa pun disimpan, jadi berlaku sama di HP dan desktop.

**Bisa diatur per isian** (2027-01-02, Administrasi → *Pengaturan Eviden*, izin `setting.manage`): ke-29 foto pada tabel di bawah
(`App\Enums\EvidenceInput`) bawaannya wajib dan dapat dijadikan tidak wajib satu per satu atau sekaligus per bidang. Perubahan
langsung berlaku untuk semua unit dan tercatat di Log Aktivitas. Isian yang tidak wajib kehilangan bintang dan kotak merahnya,
fotonya tetap bisa diunggah. Bila diwajibkan lagi, data yang tersimpan tanpa foto tetap bisa disimpan ulang dan isian baru wajib berfoto.
Hanya yang tidak wajib yang disimpan (tabel `evidence_settings`); sebelum migrasinya dijalankan semuanya wajib.

| Isian | Foto yang wajib |
|---|---|
| Monitoring FLM | Kondisi awal tiap temuan; kondisi akhir bila statusnya Close |
| Patrol Check Mesin (Operasi) dan Patrol Check Pemeliharaan | Tiap **Tidak Normal** (T / TN); lembar Pemeliharaan juga foto bulanannya |
| Kondisi Abnormal & Gangguan (Operasi, Pemeliharaan), Permit to Work (Operasi; PdM & Logistik mengambilnya dari sini) | Tiap laporan / tiap baris terisi |
| Program 5S 5R (Operasi, Pemeliharaan, K3) | Tiap hari dan shift yang programnya diisi |
| Laporan Kegiatan (Pemeliharaan, PdM) | Tiap kegiatan |
| Daily Meeting | Begitu ada peserta, dan sebelum absensi ditutup |
| K3: Patroli Keamanan, Patrol Check Security | Tiap bulan yang diisi |
| K3: Kondisi K3 | Eviden sebelum; eviden sesudah bila Closed |
| K3: Daftar CCTV | Foto terpasang; foto tampilan bila statusnya ON |
| K3: Inspeksi Fire Alarm, Hydrant | Tiap baris |
| Logistik: Patrol Checklist, Inspeksi 5S5R | Item yang Tidak Normal; item yang dilaksanakan |
| PdM: form input berfoto, Kualitas Pelumas | Tiap dokumen |
| UP Kendari: Formulir CBM | Minimal satu foto Dokumentasi Ukur |

- Isian yang **sudah tersimpan tanpa foto** sebelum aturan ini tetap bisa disimpan ulang, supaya satu baris lama tidak mengunci lembar sebulan. Isian baru wajib berfoto.
- Foto yang sudah tersimpan hanya bisa **diganti**, tidak bisa dikosongkan.
- Tetap opsional karena bukan foto eviden: lampiran Pengajuan dan Masukan, nota Cash Card, KTP Supplier, berkas pegawai, foto Berita Acara, dan banner pengumuman.
- Menutup FLM dari halaman Pemeliharaan (*FLM dari Operasi*) belum punya kolom foto, jadi foto akhirnya tidak diminta di sana.

---

## 11. Dokumen, Cetak & Ekspor

| Aspek | Ketentuan |
|---|---|
| PDF | dompdf, A4; orientasi mengikuti form (mayoritas landscape) |
| Excel | Dibuat di browser (ExcelJS) dari data halaman, tata letak sama dengan PDF; editor dokumen memakai SheetJS untuk .xlsx. **Setiap halaman input/jadwal/formulir punya Excel**: halaman tanpa ekspor khusus mendapat tombol Excel generik di bilah atas desktop yang mengekspor tabel halaman apa adanya (berkop, sel gabungan, nilai isian & centang) |
| Kop | Logo PLN (`public/logo/sidebar-logo.png`) kiri + logo mitra (`public/logo/mkp.jpg`) kanan, di-embed sebagai data URI base64 (bukan path relatif). **Pengecualian: Laporan UL tanpa logo MKP** — sampul, kop, Excel dan PPT hanya logo PLN (§8.13) |
| Identitas | Nama unit/UL dari master; tidak disalin ke tabel modul |
| No. Dokumen ISO | Tetap per jenis form (mis. FMKD-314-…, SMT-FM-AK3-…, SMT-FM-EPI-01.04, FMZ-…), default dari config, editable di dokumen; tidak auto-generate |
| Nomor surat BA | Tetap per template, default global + override per unit |
| Tanggal | Format Indonesia + terbilang (`App\Support\Indonesian`) |
| PowerPoint | PPT rutin bulanan Laporan UL dibuat di browser (pptxgenjs, 16:9) dari data server; grafik 3D sama dengan PDF/Excel (§8.13) |
| Grafik | Grafik 3D PNG dari server (`App\Services\Reports\Chart3d`, GD + FreeType) dipakai sama persis di halaman, PDF, Excel dan PPT |
| Tanda tangan | Dari master pegawai sesuai jabatan; gambar TTD hanya pada laporan Final; input Pengusahaan, Logistik, dan PdM tanpa TTD |
| Barcode QR Audit & Sumber Data | Setiap halaman dokumen PDF (**Laporan Project**, **Laporan Pengusahaan**, **Laporan UL**, **Logsheet Operator**, Lembar Mutasi, Resume, Jadwal, Formulir, Berita Acara, dan ekspor PDF lainnya, **kecuali SLA** sejak 2026-12-21) otomatis diberi barcode QR kecil di ujung kanan bawah kertas (`AuditQrPdf` + `DocumentAuditQrService`, via middleware `StampDocumentAuditQr`; berkas lampiran mentah dikecualikan). Memindai/mengklik barcode membuka halaman verifikasi publik terproteksi HMAC (`/verifikasi-dokumen/{code}/{token}`) yang menampilkan metadata dokumen, pencetak/pengunduh, status pengesahan/review, daftar akun penginput (nama, email akun, jabatan, waktu input), rincian sumber data, dan riwayat `activity_logs` (`document_audit_snapshots`) |

---

## 12. Kebutuhan Non-Fungsional

### 12.1 Keamanan & audit
- Otorisasi dua lapis (permission + scope) di setiap aksi, termasuk endpoint PDF
  & ekspor.
- Middleware read-only untuk role kantor induk; middleware user aktif; saklar per
  unit.
- Rate limit pada aksi sensitif (impersonasi 10/menit, absen meeting QR, uji
  notifikasi).
- Semua mutasi dicatat di `activity_logs`.
- Lampiran & foto di storage (path), bukan blob; lampiran pengajuan di disk
  privat.

### 12.2 Tampilan & pengalaman
- **Dukungan browser (2026-12-07)**: Chrome/Edge/Firefox 100+, Samsung Internet
  modern, Safari macOS & iOS 15.4+ (bukan hanya Chrome terbaru). Dijamin oleh
  `build.target` di `vite.config.ts` dan polyfill `resources/js/lib/polyfills.ts`;
  browser lebih lama tampil layar kosong dan perlu diperbarui.
- Desktop: tabel input/jadwal bergaya **Excel** — garis hitam (border luar 2px),
  header kuning, input tanpa border dengan fokus kuning muda, tanpa ring biru;
  grid react-data-grid bergaya sama. Tabel kop/dokumen tidak ikut gaya ini.
- Desain korporat datar: radius kecil, tanpa gradien/bayangan kartu, satu aksen
  biru PLN; amber/emerald/merah hanya untuk status. Detail di `design.md`.
- HP: form lapangan ringkas (§6.2); tampilan desktop tidak berubah.
- **Foto (2026-12-24)**: setiap foto dibuka layar penuh di atas halaman (HP & desktop), bukan di tab baru; ditutup dengan
  tombol X, tombol kembali HP, Esc, ketuk di samping foto, atau usap ke bawah, tanpa menghilangkan isian yang belum disimpan.
- **Foto eviden wajib (2026-12-28)**: setiap isian yang punya kolom foto eviden tidak bisa disimpan tanpa foto, kecuali yang dijadikan tidak wajib di Pengaturan Eviden; aturan rincinya di §10.6.
  Kolomnya bertanda bintang merah, kotak foto yang masih kurang berwarna merah, dan pesan penolakan menyebut isian mana yang kurang.
- **Kamera atau Galeri (2026-12-24)**: di HP & tablet, setiap isian foto menanyakan **Kamera** atau **Galeri** (*Galeri atau
  PDF* bila isian juga menerima PDF). Kamera berjalan di dalam aplikasi, sehingga fotonya **tidak tersimpan di galeri HP**:
  periksa, putar, ulangi, atau foto lagi (beruntun) sebelum dipakai; ada lampu dan ganti kamera bila HP mendukung. Bila izin
  kamera ditolak tersedia *Pakai kamera bawaan HP* (aplikasi kamera HP bisa menyimpan salinannya sendiri). Desktop tetap jendela berkas.
- **Konfirmasi (2026-12-26)**: pertanyaan (hapus, kirim, buang perubahan, reset) dan isian singkat memakai satu dialog
  aplikasi di semua halaman, bukan kotak bawaan browser. Judul menyebut apa yang ditanyakan, tombolnya kata kerja; tindakan
  yang menghilangkan data berwarna merah dengan fokus awal di *Batal*. Esc dan tombol kembali HP = *Batal*. Hanya peringatan
  saat menutup atau memuat ulang tab yang tetap milik browser, karena tidak bisa diganti.
- **Kepala halaman input & jadwal (2026-12-27)**: di desktop, halaman input dan jadwal K3 sama dengan Operasi: breadcrumb
  *Dashboard › daftar menu › halaman*, tombol *Kembali ke …*, judul dengan lencana unit, periode, dan status simpan, lalu
  tombol di kanan. Keterangan hanya ditulis bila menjelaskan cara mengisi, tidak mengulang judul. Kop lembar berupa satu
  tabel berbingkai tiga kolom: logo PLN, baris judul, logo di kanan (pada Akses 2 K3 di atas kotak nomor dokumen).
- Mode gelap didukung.
- Bahasa antarmuka: Indonesia.

### 12.3 Kinerja
- Dokumen laporan dimuat sebagai deferred prop dengan skeleton; editor teks dan
  spreadsheet dimuat hanya saat dibutuhkan.
- Tabel panjang di HP dirender bertahap (15 baris per batch).
- SSR Inertia dimatikan di lokal (opt-in `INERTIA_SSR_LOCAL=true`) untuk
  menghindari timeout pengembangan.

### 12.4 Waktu & lokasi
- Zona waktu bisnis absensi & mutasi: **WITA (Asia/Makassar)**; jam aplikasi
  UTC, waktu ditampilkan di klien.

### 12.5 Operasional
- Cron `schedule:run` (setiap menit) wajib untuk pengingat dan Broadcast WhatsApp; Web Push memerlukan kunci VAPID.
  Barisnya: `* * * * * /path/php /path/aplikasi/artisan schedule:run >> /dev/null 2>&1`, dengan path PHP 8.4 lengkap
  (di server production `/opt/alt/php84/usr/bin/php`; `php` biasa di sana bukan versi yang benar). Baris siap salin ada di
  halaman Broadcast; bila path PHP-nya keliru, isi `REPORT_PDF_PHP_BINARY` di `.env`.
- Broadcast tanpa cron: `WA_BROADCAST_WEB_FALLBACK` (aktif kecuali lokal) dan `WA_BROADCAST_DETACHED` (proses
  terpisah; `false` bila server melarangnya) di `.env`, keduanya opsional.
- Cuaca di Broadcast: `OPENWEATHER_API_KEY` di `.env` (akun gratis openweathermap.org); server harus boleh
  mengakses `api.openweathermap.org`.
- Bot WhatsApp: `WA_BOT_ENABLED=true` di `.env` setelah `php artisan migrate`, lalu salin alamat webhook dari halaman
  Broadcast (tab Bot) ke Fonnte → Device → Edit, dengan Autoread dan Personal menyala. Alamat itu rahasia dan dibentuk dari
  `APP_KEY`: bila `APP_KEY` diganti, alamatnya berubah dan harus disalin ulang. `WA_BOT_MAX_FILE_MB` = batas berkas
  paket Fonnte (Super 10, Advanced 25, Ultra 100); PDF hanya terkirim pada paket-paket itu. Perintah dijawab proses
  `bot:jawab`; cron menjadi cadangannya.
- AI untuk bot (pilihan): `WA_BOT_AI_KEY` = kunci API Anthropic (console.anthropic.com, berbayar menurut pemakaian);
  kosong = tanpa AI. `WA_BOT_AI_MODEL` (bawaan `claude-opus-5-6`, yang mensyaratkan penyimpanan data 30 hari di
  Anthropic; lebih murah: `claude-sonnet-5-6`, `claude-haiku-5-5`), `WA_BOT_AI_DAILY_LIMIT` (200 pertanyaan per hari),
  `WA_BOT_AI_TIMEOUT` (20 detik). Server harus boleh mengakses `api.anthropic.com`. Kunci hanya di `.env`.
- Deploy: `composer install` (bila `composer.lock` berubah), `php artisan migrate`, `npm run build`, seeder role/permission bila
  katalog berubah (`RolePermissionSeeder`, idempoten).
  Di server production setiap perintah PHP diawali `/opt/alt/php84/usr/bin/php`, termasuk Composer:
  `/opt/alt/php84/usr/bin/php $(command -v composer2 || command -v composer) install --no-dev`. Di lokal tidak perlu.

---

## 13. Model Data Inti

```text
service_units   id, code, name, slug, description, is_active
units           id, service_unit_id?, code, name, slug, type, contract, installed_capacity_mw,
                location, status, is_active, latitude, longitude, attendance_radius_m,
                operator_pengusahaan, tl_structure (terpisah | ophar | containerized)
machines        id, unit_id, name, fuel_type, … (+ machine_lubricant_type)
employees       id, unit_id, user_id?, employee_id (NIP), name, position, division,
                singleton_key, regu?, is_shift_leader, signature_path, is_active
users           … + employee_id (no. pegawai), position, phone, is_active, last_login_at/ip
roles / permissions / permission_role / role_assignments (user, role, service_unit?, unit?)
activity_logs   user_id, event, description, subject, service_unit_id, unit_id, properties, ip, ua
work_modules    registry modul: operasi, pemeliharaan, k3, logistik, pdm, operator
ul_report_documents (+ ul_report_steps, ul_report_logs)   dokumen & persetujuan Laporan UL per UL/jenis/bulan
report_workflows (+ _steps, _logs)   status & tanda tangan laporan
report_attachments                   lampiran PDF/gambar pendukung per modul/unit/periode (auto-merge ke PDF laporan)
document_audit_snapshots             rekam snapshot audit QR setiap PDF laporan/formulir (`code`, `document_hash`, `metadata` penginput & aktivitas)
report_signer_delegations            delegasi penanda tangan antar-unit
suppliers                            Master Supplier per UL (nama, email, npwp, ktp_path)
cash_card_reports (+ cash_card_entries)  Laporan Realisasi Cash Card per UL/bulan (baris, supplier, nilai, foto)
keuangan_documents                       Dokumen Laporan Administrasi Keuangan tersimpan per UL/bulan (html/grid)
sla_documents                        dokumen SLA yang diedit (per divisi/gabungan, unit, bulan)
notifications, push_subscriptions, reminder_logs
reminder_settings                    Pengaturan Notifikasi: saklar, waktu, saluran, narasi & penerima yang berbeda dari bawaan
evidence_settings                    Pengaturan Eviden: isian yang foto evidennya tidak wajib
custom_notifications                 Notifikasi buatan sendiri: teks, penerima, saluran, panel, jadwal, pengiriman terakhir
```

Tabel modul (ringkas, semua ber-`unit_id`):

| Modul | Tabel utama |
|---|---|
| Operator | `operator_logsheets` (+ `_readings`), `logsheet_templates` (form per jenis mesin), `logsheet_parameters`, `operator_start_stops`, `operator_mutasis`, `operator_opnames`, `kwh_meters`, `work_schedules` (+ `_entries`), `attendance_codes`, `shift_patterns`, `holidays`, `employee_presences`, `attendance_requests`, `overtime_orders` (+ `_employees`, `_steps`) |
| Operasi | `report_periods`, `feeders`, `auxiliary_sources`, `fuel_tanks`, `bbm_types`, `lubricant_types`, `calibration_factors`, `unit_status_codes`, `daily_engine_reports`, `engine_status_logs`, `daily_feeder_readings`, `daily_auxiliary_readings`, `fuel_receipts`, `operasi_jam_mesin`, `operasi_mesin_harian`, `operasi_persediaan`, `operasi_rekaps`, `operasi_tugs`, `document_templates`, `document_records`, `operasi_report_documents`, tabel jadwal/input `operasi_*`, `input_aplikasis` (bersama HAR & PdM, kolom `module`) |
| HAR | `maintenance_types`, `maintenance_cycles`, `wo_statuses`, `work_groups`, `sr_categories`, `work_orders`, `service_requests`, `maintenance_costs`, `har_material_peralatans`, `maintenance_activities` (+ tasks, materials), `maintenance_schedules`, `maintenance_attachments`, `har_unsafe_conditions` *(arsip lama sebelum konsolidasi ke K3)*, `har_laporan_kegiatans`, `har_instruksi_kerjas`, `har_document_records`, tabel formulir/jadwal `har_*` |
| K3 | master per §7.4, `k3_activity_plans`, `accident_reports`, `inspections` (+ results), `fire_extinguisher_checks`, `emergency_facility_checks`, `security_patrols`, `equipment_certificates`, `k3_kondisi_k3s` (+ `_meta`), `k3_program_5s5r_items`, `k3_program_5s5r_evidences`, `k3_attachments`, `k3_dokumen_iks`, `k3_document_records`, tabel `k3_*` lainnya |
| Logistik | `logistik_jadwal_rows`, `logistik_form_rows`, `logistik_rekomendasis`, `logistik_instruksi_kerjas`, `logistik_document_records` |
| PdM | `pdm_jadwal_harians`, `pdm_jadwal_patrol_checks`, `pdm_jadwal_meetings`, `pdm_jadwal_meta`, `pdm_kesiapan_apds`, `pdm_sample_monitorings` (+ items), `pdm_permit_to_works`, `pdm_form_documents` (+ items), `pdm_realisasi_prediktifs`, `pdm_instruksi_kerjas`, `pdm_document_records` |
| Fuel Facility | `fuel_facility_bbm_receipts` (formulir penerimaan BBM Via Mobil & Via Kapal beserta detail 3 kompartemen) |
| UP Kendari | `up_kendari_jadwal_sheets`, `up_kendari_jadwal_rows` (unit × tahun: minggu rencana & realisasi), `up_kendari_formulir_records`, `up_kendari_project_records` (semua Input Project, kolom JSON `data`/`specs`/`files`), `up_kendari_document_records` (laporan per semester) |
| Project Leader | `project_leader_sheets` (unit × lembar × bulan, kolom JSON `rows`), `project_leader_document_records` (dua laporan per bulan); data tenaga kerja di `employees` & `employee_certificates.valid_until` |

Aturan data:
- Hasil kalkulasi tidak disimpan sebagai input; yang disimpan hanya koreksi.
- Kolom `date` dibandingkan dengan `whereDate`, bukan string.
- Master global tanpa `unit_id`; transaksi & master turunan memakai trait
  `BelongsToUnit`.

---

## 14. Integrasi & Fase Lanjut

| Item | Kondisi saat ini | Rencana |
|---|---|---|
| WPC PLN (WO/SR) | Akses WO/SR hanya lewat interface `WorkOrderSource`; `ManualWorkOrderSource` aktif, `WpcWorkOrderSource` placeholder; kolom `source` manual/wpc; config WPC kosong | Ganti binding ke WPC setelah detail DB/skema/kredensial diterima — tanpa ubah controller/laporan; jangan hardcode IP |
| Logsheet → data harian Operasi | `LogsheetAggregator` (TODO) + kolom `daily_engine_reports.source` (manual/logsheet) | Tarik beban puncak, stand kWh, jam, flow IN/OUT otomatis — hanya bila diminta |
| Form logsheet jenis mesin lain (PLTM/PLTG, unit lain) | Template Cummins (bawaan) & Mirrlees (PLTD Poasia) | Super Admin menambah template di menu Template Form Mesin sesuai form unit |
| Opname BBM, Pelumas, kWh | Input harian, PDF/Excel harian dan tabel bulanan (layar) berjalan | PDF rekap bulanan dan (bila diminta) tautan ke Persediaan/Stand kWh Pengusahaan |
| Log Sheet PdM | Kartu "Segera Hadir" | Bangun input |
| Modul Project & Laporan Unit/Project | Permission ada | Perencanaan, progres, milestone, ekspor |
| Laporan resmi PLN 1–14 (Operasi) | Belum | Tambah lewat report registry |
| Master Logistik & asesmen Maturity Level PdM | Belum dirancang | Dirancang bersama user |
| Tanda tangan input PdM/Logistik | Belum | Bersama fitur verifikasi |
| Kriteria & sumber data SLA | Draf `SlaCatalog` (sebagian kriteria "Belum terukur") | Direvisi user; akses SLA dibuka ke role lain bila diputuskan |
| Menu Pengusahaan Operasi yang dikeluarkan | Star-Stop, Feeder, Pasokan Cadangan, Penerimaan BBM, Resource Pembangkit | Akan dibangun ulang oleh user |

---

## 15. Isu Terbuka

1. **Unit tanpa UL** — PLTU Moramo, PLTMG Kendari, PLTD Wua-Wua, PLTD Langara,
   PLTM Langara, PLTD Pasarwajo, PLTD Ladumpi belum dipetakan ke UL.
2. **Kapasitas terpasang, lokasi, dan kode unit resmi** belum lengkap (diisi
   lewat Master Unit).
3. **Akses Project Leader** — apakah Project Leader juga dicabut dari input
   Pengusahaan Operasi dan dari melihat Master Data (seperti Operator,
   2026-10-30)? Menunggu keputusan.
4. **Opname** — (a) arah SFC: Opname kWh memakai rumus user kWh ÷ liter,
   sedangkan SFC Pengusahaan memakai liter ÷ kWh; (b) sub total pelumas dihitung
   stand akhir − stand awal; (c) kWh produksi/PS memakai stand mentah tanpa faktor
   kalibrasi. Perlu konfirmasi.
5. **Rumus Cummins flow meter IN/OUT** — menunggu verifikasi tim operasi.
6. **Katalog kode status Star-Stop & kapasitas tangki** — seed placeholder,
   dilengkapi via master.
7. **Daftar lengkap status WO / kategori SR / siklus dari WPC** — seed
   placeholder.
8. **Ambang "mendekati expired" K3** — default ≤ 60 hari, dapat disesuaikan.
9. **Kalender libur** — data 2026 bersifat indikatif.
10. ~~**Test Jadwal Commissioning di Pemeliharaan**~~ — selesai 2026-12-22:
    8 test lama Har dihapus (disetujui user); cakupan pindah ke
    `tests/Feature/Operasi/JadwalCommissioningTest{,Peralatan}Test.php`.
11. ~~**Bab Laporan Pengusahaan Operasi tanpa menu**~~ — selesai 2026-12-28 (§9.1).
12. **Daya mesin** — satuan selesai 2026-12-28: Master Mesin diisi dalam kW dari berkas Data Master Mesin user.
    Masih perlu diisi/diperiksa user: Mikuasi (daya terpasang; DMN/SLO tertulis 441), PLTU Baruta (daya terpasang),
    PLTM Langara (tidak ada di berkas), dan DMP yang lebih besar dari DMN pada beberapa mesin.
13. **SLA** — kriteria tanpa data aplikasi ("Belum terukur"), total bobot hasil
    hitung (Operasi 29, Pemeliharaan 18) berbeda dari lembar contoh (28, 17), dan
    teks kriteria yang disesuaikan; menunggu revisi user.
14. **Laporan UL & SLA di HP** — belum ada menu di tampilan HP.
15. **Test passkey** (`SecurityTest::test_security_page_is_displayed`) gagal sejak
    sebelumnya — menunggu keputusan bersama butir 10.
16. **BA BBM HSD/MFO, BA Opname Pelumas, dan BA kWh Feeder** (ditemukan 2026-12-30) masih
    membaca tabel lama (`FuelReceipt`, `LubricantReceipt`, `PhysicalStockTake`,
    `DailyFeederReading`) yang tidak lagi diisi dari menu mana pun, jadi sebagian besar
    angkanya diketik di Berita Acara walaupun sudah ada di menu Persediaan. Menunggu
    keputusan user: disambungkan ke data yang sekarang dipakai atau tetap diketik.
17. **Hari & Jam Kerja Karyawan (K3)** (ditemukan 2026-12-30) — sebelum pernah disimpan,
    halamannya menampilkan angka contoh (7 / 29 karyawan, lembur 732, dst.) yang harus
    diganti; Laporan Bulanan Jam Kerja di layar juga memakai angka contoh itu.

---

## 16. Riwayat Keputusan

| Tanggal | Keputusan |
|---|---|
| 2026-12-08 | **Optimasi kinerja & kelancaran gulir pada seluruh halaman Dokumen Laporan saat data banyak**: memperbarui `DocumentEditor`, `DocumentReadView`, `RichTextEditor`, serta utilitas baru `resources/js/lib/document-sections.ts` untuk seluruh modul (**Operasi**, **Pemeliharaan**, **K3**, **Logistik**, **PdM** — baik Laporan Project maupun Divisi/Pengusahaan — serta **Laporan UL** & **Keuangan**): (1) mode baca memecah HTML laporan per bagian/lembar memakai **Shadow DOM + shared `CSSStyleSheet` (`adoptedStyleSheets`)** dan **virtualisasi `IntersectionObserver`** dengan placeholder bertinggi terukur serta `loading="lazy"` gambar agar halaman tidak berat/macet saat digulir; (2) menambahkan bilah navigasi lengket (**Loncat ke Bagian**, klik tautan Daftar Isi `#...`, dan mode **Semua Bagian** / **Per Bagian**); (3) konversi grid Excel (`reportBook()`) kini ditunda (*lazy*) hingga tab **Excel** dibuka; (4) mode **Edit Teks** pada dokumen besar (`≥ 80 KB`) otomatis memakai tinggi area edit terbatas agar TinyMCE & toolbar tetap responsif (§9.2) |
| 2026-12-08 | **Penyeragaman tata letak tanda tangan Lembar Pengesahan seluruh laporan (pola piramida 2 baris)**: memperbarui seluruh partial tanda tangan pengesahan (`reports/partials/signature-block.blade.php` `#ttd-pengesahan` untuk 5 Laporan Project: Operasi, Pemeliharaan, K3, Logistik, PdM; `operasi/laporan/partials/pengusahaan-signatures.blade.php` `#ttd-pengusahaan` untuk Laporan Operasi Divisi; serta `reports/ul-document/signatures.blade.php` `#ul-ttd` untuk Laporan UL) menjadi 2 baris: baris 1 kiri **Disetujui Oleh** (Team Leader bidang / TL Ophar / Project Leader), baris 1 kanan **Dibuat Oleh** (Koordinator divisi / Staf Operasi / Admin UL), dan baris 2 tengah bawah (`colspan="2"`) **Mengetahui** (Manager UL); serta merapikan jarak tanggal di `logistik/laporan/document-body.blade.php`. Urutan workflow persetujuan (`Memeriksa/Verifikasi` → `Menyetujui` → `Mengesahkan`), blok `#ttd-laporan`, dan refresh tanda tangan otomatis pada dokumen tersimpan tetap berjalan utuh. Tes diperbarui di `Har/DocumentTest`, `ReportWorkflowTest`, `SignatureVerificationTest`, `LaporanUlWorkflowTest` (§9.3) |
| 2026-12-08 | **Penghapusan menu Jadwal Fuel Facility**: menghapus menu **Jadwal** beserta seluruh isi kartu hub-nya pada bagian **Fuel Facility** (menghapus route `fuel-facility.jadwal.index`, method `FuelFacility\HubController::jadwal()`, halaman `fuel-facility/jadwal/index`, item sidebar & tile HP `ff-jadwal`), sehingga bagian **Fuel Facility** fokus ke **Input Project** (`/fuel-facility/input` & **Input Penerimaan BBM**). Tes di `FuelFacilityModuleTest` (§3.1, §5.2, §5.3, §6.1, §8.15) |
| 2026-12-08 | **Upload Lampiran / Dokumen Pendukung & Merge Otomatis ke PDF Laporan Project dan Laporan Divisi**: ditambahkan fitur **Lampiran** terpusat untuk ke-8 laporan bulanan (**5 Laporan Project**: Operasi, Pemeliharaan, K3, Logistik, PdM; dan **3 Laporan Divisi/Pengusahaan**: Operasi, Pemeliharaan, K3). Migrasi `2026_12_08_010000_create_report_attachments_table` (`ReportAttachment`), controller `Reports\ReportAttachmentController` (`/report-attachments`), layanan `App\Services\Reports\ReportAttachmentMerger` (menggunakan `pypdfium2 arrange` dengan fallback FPDI + render halaman A4 gambar via DomPDF `reports/attachment-image-pdf`), serta hook pada seluruh 8 endpoint PDF laporan. Di frontend, komponen `<ReportAttachmentsButton />` terpasang pada semua kartu laporan di halaman `/operasi/laporan`, `/har/laporan`, `/k3/laporan`, `/logistik/laporan`, `/pdm/laporan`, hub `/laporan` Project Leader, serta bilah aksi `<DocumentEditor />` (otomatis memperbarui Pratinjau PDF saat lampiran berubah). Mendukung unggah multi-file PDF/JPG/PNG/WEBP (maks. 20 MB) secara **drag and drop** (seret & lepas) maupun klik pilih file dengan antrean file sebelum diunggah, pengurutan ulang (`reorder`), pratinjau/unduh file asli, penghapusan, serta penghormatan terhadap hak akses per modul/unit/UL, mode lihat saja (`PortalReadOnly`), dan kunci workflow pengesahan. Tes di `ReportAttachmentTest` (§9.2, §13) |
| 2026-12-07 | **Input Penerimaan BBM Fuel Facility (Via Mobil Transportir, Via Kapal Pengangkut BBM & Rekap Otomatis) + TTD Barcode Petugas Penerima**: menambahkan menu aktif pertama di **Input Project Fuel Facility** (`/fuel-facility/input/penerimaan-bbm`, kartu & menu HP dibuka dari hub) berupa formulir digital 1:1 sesuai standar IMS PT PLN Nusantara Power untuk **Via Mobil Transportir** (`FMKD-309-4.1.3.c.d.a.001`, 16 baris), **Via Kapal Pengangkut BBM** (`FMKD-309-4.1.3.c.d.a.002`, 14 baris) — mencakup checklist 3 kompartemen (segel/sounding depot–PLTD/cargo portside–starboard/bunker/mutu BBM), pengukuran berat jenis (temperatur & density), serta unloading (flowmeter & kondisi tangki) — serta tab **Formulir Rekap Penerimaan BBM** (`FMKD-309-4.1.3.c.d.a.003`) yang terisi otomatis secara kronologis dari seluruh inputan Via Mobil & Via Kapal unit dan periode terkait (`NO`, `UNIT`, `TRANSPORTIR LAUT`, `TRANSPORTIR`, `NO. POLISI`, `NO DO/BL`, `JAM`, `PENERIMA [NAMA \| TTD Barcode]`, `KETERANGAN VOLUME (LITER)`). Sudut kanan bawah tiap formulir dan kolom `TTD` pada Rekap memuat tanda tangan **Petugas Penerima** dengan **TTD Barcode QR berlogo PLN** (`SignatureQrService::verifyUrlForFuelFacilityReceipt`, referensi `ff{id}` terverifikasi publik pada `/verifikasi-ttd/{ref}/{token}`), lengkap dengan pratinjau web/HP responsif, ekspor **PDF A4** (portrait per formulir & landscape untuk Rekap via `rekap/pdf`), dan ekspor **Excel (`.xlsx`)**. Tabel baru `fuel_facility_bbm_receipts` (migrasi `2026_12_07_100000_create_fuel_facility_bbm_receipts_table`), controller `FuelFacility\PenerimaanBbmController`, dijaga `fuel_facility.input.view\|write` + scope unit tanpa mengubah menu modul lain. Tes di `PenerimaanBbmTest` (§3.1, §8.15, §13) |
| 2026-12-02 | **Hak akses TL Operasi & TL Pemeliharaan per UL**: TL Operasi / TL Pemeliharaan yang ditugaskan di unit berstatus UL (struktur TL **Terpisah** yang tercatat di Master Unit: PLTD Poasia, PLTD Wua-Wua, PLTD Bau-Bau, PLTD Kolaka) kini otomatis **melihat seluruh unit di bawah UL yang sama** (mis. TL Operasi PLTD Poasia → PLTD Poasia + PLTD Poasia Containerized) di semua menu & filter unit (`AccessControl::accessibleUnitIds`, konstanta `UL_WIDE_TEAM_LEADERS`). **TL Ophar** tetap hanya 1 unit; TL K3 tidak berubah. Keputusan milik pimpinan unit tetap di unit penugasannya: persetujuan **pengajuan absensi** dan antrean **serah terima Lembar Mutasi** memakai unit penugasan langsung (`AccessControl::assignedUnitIds` / `User::isAssignedToUnit`), sehingga pengajuan unit Containerized tetap diputuskan Project Leader-nya. Catatan: akses tulis mengikuti izin role yang sama (TL dapat membuka halaman unit lain di UL-nya). Tes `TeamLeaderUlScopeTest`; `ReportSignerDelegationTest` disesuaikan (pencabutan delegasi diukur dari penugasan, bukan visibilitas) (§5.2, §5.4) |
| 2026-12-02 | **Status mesin di Lembar Mutasi Shift (Operator)**: Lembar Mutasi menampilkan status mesin yang ditandai di Logsheet Operator pada tanggalnya (badge OPS/RSH/FO/MO/PO/MB di samping nama mesin — desktop, HP, tampilan kertas — dan `(FO)` dsb. di PDF); lembar mutasi baru otomatis mengisi kolom status operasi/standby/gangguan dari status itu (OPS→operasi, RSH/MB→standby, FO→gangguan; MO/PO tetap dari lembar sebelumnya), lembar yang sudah tersimpan tidak diubah. Layanan `App\Services\Operator\MutasiMachineStatus`. Tes di `MutasiTest` (§8.1) |
| 2026-12-02 | **Status mesin di Monitoring Logsheet**: badge status mesin (OPS/RSH/FO/MO/PO/MB + keterangan) pada logsheet utama & pembanding di grafik per jam, panel donut 3D **Status Mesin** (hari per status bulan ini, semua mesin; logsheet tanpa tanda = OPS) di samping Perbandingan Antar Mesin, dan kolom **Status Mesin** di rekap per mesin (status terakhir + jumlah hari per status bila lebih dari satu). Tes di `MonitoringTest` (§8.10) |
| 2026-12-02 | **Status Mesin pada Logsheet Operator**: bar **Status Mesin** di atas logsheet (desktop & HP) dengan pilihan **OPS / RSH / FO / MO / PO / MB** (`App\Enums\MachineStatus`; kolom baru `operator_logsheets.machine_status` & `machine_status_note`, null = OPS sehingga semua logsheet lama tetap terisi seperti biasa; migrasi `2026_12_02_120536_add_machine_status_to_operator_logsheets_table`). Status disimpan per **mesin × tanggal** sehingga untuk form dengan beberapa lembar (PLTD Poasia Lokal 01–04 dll.) **satu status otomatis berlaku untuk semua lembar**, dan setiap tab/kartu lembar diberi **label** status bila bukan OPS. Logsheet **hanya dapat diisi saat OPS**: selain OPS seluruh kontrol isian terkunci dan `store`/`storeSheet` menolak (`machine_status`), data yang sudah terisi tetap tersimpan; kembali ke OPS membuka lagi. Ditandai lewat `operator.logsheet.status` (POST `/operator/logsheet/status-mesin`) oleh pemegang `operator.logsheet.write` atau `operator.logsheet.correct`; status non-OPS meminta konfirmasi + keterangan opsional (dihapus saat kembali OPS). Tes `LogsheetMachineStatusTest` (§8.1) |
| 2026-12-02 | **Banner Pemberitahuan Pasca-Login khusus Super Admin (responsif otomatis di Desktop & Handphone)**: ditambahkan tabel `announcement_banners` (`AnnouncementBanner`), controller `Admin\AnnouncementBannerController` (`/admin/banner-pemberitahuan`, dijaga ketat `$user->isSuperAdmin()` dan diblokir saat impersonasi) + `AnnouncementBannerViewController` (penyajian gambar terotorisasi via disk `local` pada `/banner-pemberitahuan/{banner}/gambar` dan penutupan per sesi login `/banner-pemberitahuan/tutup`), serta menu **Administrasi → Banner Pemberitahuan** (khusus Super Admin). Super Admin dapat menambah/mengubah banner **Teks**, **Gambar**, atau **Gambar & Teks**, memilih warna/tone, menjadwalkan rentang tayang WITA, serta memilih sasaran **Semua Role** atau **multi-pilih role**. Komponen global `AnnouncementBannerModal` & `AnnouncementBannerCard` di `AppLayout` tampil otomatis setelah login di **Desktop Sidebar**, **Mobile Shell**, maupun **Portal Pemantauan**, dengan penyesuaian tata letak otomatis antara layar desktop dan handphone (`max-h-[88dvh]`, tinggi gambar proporsional tanpa terpotong, header/footer lengket *safe-area*, tombol penuh di HP) serta **Pratinjau Desktop / Handphone** di halaman admin. Diverifikasi melalui `AnnouncementBannerTest` (§6.1, §7.5) |
| 2026-12-02 | **Menu Monitoring per bidang untuk Project Leader, seluruh Koordinator bidang, dan seluruh Team Leader (TL) bidang**: memberikan `monitoring.view` kepada `project_leader_operasi`, seluruh `koordinator_*` (Operasi, Pemeliharaan, K3, Logistik, PdM, Fuel Facility), serta `tl_operasi`, `tl_pemeliharaan`, `tl_k3`, dan `tl_ophar` (`RoleName.php` + migrasi `2026_12_02_045000_grant_monitoring_view_to_leaders_and_coordinators`), tanpa memberikannya ke role lapangan (`operator`, `harmes`, `harlist`, `staf_*`). Ditambahkan service `App\Services\Monitoring\OperationalMonitoring`, kapabilitas per bidang di `ModuleAccess::capabilities()`, dan 4 halaman baru di `MonitoringController` (`monitoring.kehadiran`, `monitoring.patrol-check`, `monitoring.flm`, `monitoring.abnormal`) di samping `monitoring.index|input|laporan`: (1) **Kehadiran, Sakit & Tukar Shift** (rekap presensi GPS, sakit, izin, cuti, alpha, `% Hadir`, dan daftar pengajuan sakit/izin/cuti/tukar shift); (2) **Monitoring Patrol Check** (Operasi per regu + temuan tidak normal `TN`/`T`, HAR, K3 + Patroli Security, PdM); (3) **Monitoring FLM** (Open/Close, rutin/non rutin dari Patrol Check, kepatuhan jadwal FLM); dan (4) **Monitoring Abnormal & Gangguan** (durasi, tindak lanjut SR/FLM, + LH-05 untuk HAR/PL/Super Admin), tampil terfilter sesuai bidang & unit masing-masing baik di sidebar desktop maupun shell mobile (`resources/js/layouts/mobile/menus/monitoring.ts`). Diverifikasi melalui `MonitoringTest` (§5.2, §6.1, §8.10) |
| 2026-12-02 | **Mode Maintenance aplikasi khusus Super Admin**: ditambahkan `App\Services\MaintenanceMode` (berkas status atomik `storage/framework/app-maintenance.json`), middleware `EnsureNotInMaintenance`, controller `Admin\MaintenanceModeController` (`/admin/maintenance`, `admin.maintenance.index|update`), serta menu **Administrasi → Mode Maintenance** dan banner status `MaintenanceBanner` yang dijaga ketat hanya untuk role `Super Admin` (`$user->isSuperAdmin()`, diblokir saat impersonasi). Saat Mode Maintenance diaktifkan (dengan kustomisasi judul, pesan, dan estimasi selesai + pratinjau langsung), pengguna non-Super-Admin dialihkan ke halaman pemeliharaan `503` (`resources/js/pages/maintenance.tsx`) dan request API JSON mendapat respons `503`, sedangkan akun `Super Admin`, rute login/logout/2FA/passkey, `impersonation.stop`, `session.check`, dan `signature.verify` tetap berfungsi penuh agar Super Admin tidak pernah terkunci dari sistem. Diverifikasi melalui `MaintenanceModeTest` (§6.1, §7) |
| 2026-12-02 | **Penguatan PWA Push Notification & fallback notifikasi browser lokal**: memperbaiki alur aktivasi **Izinkan notifikasi** agar tidak memunculkan error buntu `"Layanan push browser tidak dapat dihubungi"`: (1) `HandleInertiaRequests` menormalisasi `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` (`push_configured`) dan `NotificationController::test()` melaporkan `push_configured` & `has_subscription`; (2) `resources/js/lib/notifications.ts` memvalidasi format 65-byte ECDSA `VAPID_PUBLIC_KEY`, menghilangkan race condition kesiapan Service Worker (`navigator.serviceWorker.ready` + `updateViaCache: 'none'`), retry otomatis pada `InvalidStateError`/`AbortError`, mengklasifikasikan error VAPID/izin/jaringan secara akurat, serta menyediakan fallback **Notifikasi Browser Lokal (`local`)** via `Notification API` / `registration.showNotification` saat layanan push cloud browser (FCM/WNS) diblokir atau VAPID server belum diset; (3) `public/sw.js` menangani `pushsubscriptionchange`; (4) `PushToggle` & `useNotifications` mendukung mode `local` penuh termasuk **Kirim uji** & notifikasi pengingat otomatis saat aplikasi terbuka, serta melengkapi `<link rel="apple-touch-icon">` & meta `mobile-web-app-capable` di `app.blade.php` (§7) |
| 2026-12-02 | **Koreksi status kehadiran di Jadwal Shift (khusus Super Admin)**: ditambahkan endpoint `POST /operator/absensi/presence` (`operator.absensi.presence`, `AbsensiController::updatePresence`) yang dijaga ketat hanya untuk role `Super Admin` (`$user->isSuperAdmin()`, selainnya ditolak `403`, termasuk role pemegang `operator.absensi.write`). Di halaman Jadwal Shift (`operator/absensi`), khusus `Super Admin` tersedia tombol **Ubah Kehadiran** / klik kanan pada sel tanggal (desktop) dan tombol **Ubah Kehadiran** pada kartu pegawai (HP) untuk mengubah status `Tidak Hadir` → `Hadir` / `Hadir, terlambat` (membuat atau memperbarui `EmployeePresence` lengkap dengan jam masuk/pulang WITA & catatan) maupun mengembalikannya ke `Tidak Hadir` (menghapus `EmployeePresence` tanggal tersebut), sehingga otomatis memperbarui rekap kehadiran, `% Hadir`, PDF, Excel, Resume Statistik, dan tercatat di Log Aktivitas. Diverifikasi dengan `AbsensiTest` (§5.2, §8.1) |
| 2026-12-02 | **Bagian baru Fuel Facility (menu disiapkan, halaman menyusul)**: core baru sejajar Operasi/Pemeliharaan/K3L/PdM/Logistik dengan role **Koordinator Fuel Facility** (`koordinator_fuel_facility`, unit), grup permission **Fuel Facility** (`fuel_facility.input.view|write`), route `fuel-facility.jadwal.index` & `fuel-facility.input.index` (`FuelFacility\HubController`), hub **Jadwal** & **Input Project** (filter unit/periode, keadaan "Sementara Disusun"), grup sidebar **Fuel Facility** dan modul HP sendiri; Project Leader & Akun Unit ikut mendapat menunya. Tombol hub: **Jadwal** Penerimaan BBM, FLM, 5S5R, Meeting Shift, Pembuatan IK, Patrol Check Area BBM; **Input** Logsheet, Penerimaan BBM, Penentuan Kualitas Air (layout tabel menyusul). Koordinator Fuel Facility dapat **absen Non Shift** (`operator.presensi`, jabatan baru `Koordinator Fuel Facility` di daftar Non Shift Jadwal Shift). Migrasi `2026_12_01_184902_create_fuel_facility_role_and_permissions` (tanpa re-sync role lain). Tes `FuelFacilityModuleTest`, `PresensiTest`, `AbsensiTest` (§5.2, §5.3, §6.1, §8.1, §8.15) |
| 2026-12-02 | **Jadwal Patrol Check Operasi (1 shift 1 kali, sinkron Jadwal Shift & input Patrol Check)**: menu baru di Jadwal Operasi (`operasi/jadwal/patrol-check`, `JadwalPatrolCheckController`, tabel `operasi_patrol_check_jadwals` — satu baris per regu A–D per unit & bulan). RENCANA per tanggal berisi kode shift regu (`P`/`S`/`M`); tombol **Isi Otomatis** mengambilnya dari Jadwal Shift operator (`ShiftScheduleLookup::shiftCodesByRegu`, OFF/cuti dilewati, centang realisasi manual dipertahankan); sel RENCANA dapat diklik (P→S→M→kosong). REALISASI tercentang otomatis dari input **Patrol Check Mesin** (`PatrolCheckJadwalSync`: entri checklist bertanggal itu yang menyebut regu, mis. `Shift A (Pagi)`, atau disimpan operator regu tsb., atau hanya periode shift yang sama; format bulanan via `shift_pagi/sore/malam`) ditambah centang manual; kolom Rencana/Realisasi/Kinerja, PDF A4 landscape. Pengingat: katalog jadwal `operasi:patrol-check` (`regu_column = regu`) mengirim tugas harian ke setiap operator regu yang terjadwal dengan tombol langsung **Isi Patrol Check Mesin** (`?tanggal=`), dan berhenti setelah regu menginput (`ScheduleTaskTracker::isOperasiPatrolCompleted`). Hanya Koordinator Operasi (`operasi.input.write`) yang dapat menyimpan / isi otomatis; kartu di hub Jadwal Operasi & menu HP Jadwal Operasi (§8.2) |
| 2026-12-02 | **Isi Otomatis Jadwal Patrol Check Pemeliharaan sesuai Jadwal Shift**: `har/jadwal/patrol-check` ditambah tombol **Isi Otomatis (Jadwal Shift)** (`Har\JadwalPatrolCheckController::autoFill`, route `har.jadwal.patrol-check.auto-fill`): untuk setiap tanggal, tiap kode shift kerja yang dijalani hari itu (`hitung_hadir`) mendapat **satu** petugas di antara pegawai daftar patrol check yang masuk pada shift tsb. di Jadwal Shift/Non Shift unit, dibagi merata (yang paling sedikit bertugas didahulukan); hari OFF/kosong tidak dijadwalkan, realisasi tersimpan tidak diubah. Tombol lama **Rotasi Otomatis** tetap ada. Pengingat personal `har:patrol-check` otomatis mengikuti rencana baru (§8.3) |
| 2026-12-02 | **Perbaikan error Lembar Mutasi Operator**: `MutasiFlmFindings::matchedTimestamp()` (dan `MutasiAbnormalFindings`) mengembalikan tanggal model (`reported_at`/`created_at`) yang bertipe `CarbonImmutable` (aplikasi memakai `Date::use(CarbonImmutable)`) padahal tipe kembaliannya `Illuminate\Support\Carbon` → halaman Lembar Mutasi error untuk FLM/abnormal tanpa jam. Tipe parameter/kembalian kini `CarbonInterface` dan `$end->addDay()` disimpan ulang (aman untuk immutable). Tes regresi `test_flm_and_abnormal_rows_without_jam_are_placed_by_their_report_time` (§8.1) |
| 2026-12-01 | **Review & perbaikan Import Master Excel (`/admin/import-master`)**: (1) mode **Hapus & Ganti** sebelumnya menghapus permanen pegawai, tangki BBM, pelumas & kWh meter unit — padahal tabel riwayat terhubung dengan FK `CASCADE` (`employee_presences`, `work_schedule_entries`, `attendance_requests`, jadwal patrol HAR, `physical_stock_takes`, `lubricant_receipts`, pemetaan pelumas–mesin) sehingga riwayat absensi, Jadwal Shift & opname ikut terhapus; kini mode tersebut menjadi **Ganti Sesuai Excel**: baris yang cocok (NIP/jabatan/nama, kode/nama tangki, nama pelumas, nama+kategori kWh) diperbarui, baris baru ditambahkan, dan baris unit yang tidak ada di Excel **dinonaktifkan** (`deactivated` pada hasil import) — tidak ada lagi penghapusan; peringatan cascade opname dihapus karena tidak relevan lagi; (2) tampilan halaman kini memakai bingkai halaman yang sama dengan halaman admin lain (`p-4 md:p-6`, jarak antar-kartu `gap-4`). Tes `MasterImportTest` diperbarui: riwayat absensi & opname tetap ada setelah mode Ganti (§6) |
| 2026-12-01 | **Absen masuk shift Malam dibuka pukul 21:00 WITA**: shift Malam (00:00–08:00) kini membuka absen masuk pukul **21:00** malam sebelumnya (sebelumnya 23:00 = 1 jam sebelum mulai), tetap ditutup di setengah durasi (04:00); shift lain tetap 1 jam sebelum `jam_mulai` (`PresenceRecorder::NIGHT_CHECK_IN_OPEN_HOUR`, `shiftWindows`); pesan "belum dibuka" & halaman Absensi otomatis mengikuti (§8.1) |
| 2026-12-01 | **Sinkronisasi penuh Patrol Check Tidak Normal (`TN`/`T`), Monitoring FLM, dan Laporan Kondisi Abnormal & Gangguan dengan Lembar Mutasi per jendela shift/jam (WITA)**: melalui migrasi `2026_12_01_210000_add_shift_time_to_flm_and_kondisi_abnormals` (`operasi_flm_monitorings.jam`, `kondisi_abnormals.shift` & `jam_kejadian`) dan helper kanonik `MutasiShiftWindow` (Pagi `[08:00, 16:00)`, Sore `[16:00, 22:00)`, Malam `[22:00, 08:00 hari+1)`), Lembar Mutasi Operator (`MutasiController`, desktop, mobile, PDF & Excel) kini otomatis menyinkronkan tiga sumber pada shift/jam yang sesuai: (1) `MutasiPatrolFindings` mencakup entri Checklist (`TN`) dan format Bulanan (`T` dengan `shift`/`jam` opsional) beserta label tindak lanjut `[FLM]`/`[CM]`; (2) `MutasiFlmFindings` membaca temuan **Monitoring FLM** (`jam` input opsional, `reporter_shift`, maupun `reported_at` WITA); dan (3) `MutasiAbnormalFindings` membaca **Laporan Kondisi Abnormal & Gangguan** (`jam_mulai`–`jam_selesai` gangguan termasuk yang melintasi batas shift, `jam_kejadian` & `shift` pada abnormal, serta hasil sinkronisasi `CM` dari `PatrolCheckFollowUpSync`) (§8.1, §8.2) — **diverifikasi 2026-12-01**: migrasi sudah jalan, 44 tes Mutasi/FLM/Abnormal/Patrol Check lulus, tsc/eslint/pint bersih; uji data nyata: temuan FLM & abnormal tanggal 7 Nov (tanpa jam) masuk hanya ke Lembar Mutasi **Pagi** (bukan Sore/Malam), dan tampil di halaman Lembar Mutasi. Data lama tanpa jam/shift memakai jam lapor (`reported_at`/`created_at`, WITA) bila dilaporkan di hari yang sama, selain itu dianggap shift Pagi. Isian **Jam** (FLM) dan **Shift/Jam kejadian** (Abnormal) bersifat opsional; gangguan memakai `jam_mulai`–`jam_selesai` |
| 2026-12-01 | **Otomatisasi Jadwal FLM (Shift Pagi) & Jadwal 5S5R (1 shift 1 kali sesuai Jadwal Shift) + Tindak Lanjut Patrol Check Tidak Normal (`FLM` / `CM`)**: (1) **Jadwal FLM** (`operasi/jadwal/flm`) ditambah tombol **Isi Otomatis** (`FlmController::autoFill`) yang mengisi baris shift **FLM Rutin** dari regu jadwal **Pagi (`P`)** di Jadwal Shift unit tanpa menimpa baris `REALISASI`, `Waktu tentatif`, maupun `FLM Non Rutin`; (2) **Jadwal 5S5R Operasi** (`operasi/jadwal/program-5s-5r`) ditambah tombol **Isi Otomatis** (`Program5s5rController::autoFill`) yang mengisi baris **RENCANA** pada hari kerja aktif (`P`/`S`/`M`, tanpa `OFF`) sesuai Jadwal Shift unit tanpa mengubah `REALISASI`, dan `ScheduleTaskTracker::isOperasi5s5rCompleted()` menganggap tugas 5S5R satu shift/regu selesai bagi seluruh operatornya begitu satu operator pada shift/regu tersebut mengisi Program 5S 5R hari itu; (3) **Patrol Check Mesin** (checklist `POA-OPR-CHK-01` & bulanan N/T) mewajibkan pilihan tindak lanjut **`FLM`** atau **`CM`** pada setiap temuan `TN`/`T`: pilihan **`FLM`** otomatis disinkronkan ke **Monitoring FLM** (`kategori = 'non_rutin'`, foto tersalin, tampil label **Non Rutin** hingga HAR `FLM dari Operator`) sekaligus menandai **FLM Non Rutin** pada Jadwal FLM, sedangkan **`CM`** otomatis masuk ke **Laporan Kondisi Abnormal & Gangguan** (`Abnormal` + `SR`, foto tersalin, notifikasi kejadian, terbaca HAR), dengan rekonsiliasi penuh (`source_key`) saat ubah pilihan, kembali ke Normal, atau hapus entri (§8.2, §8.4) |
| 2026-12-01 | **Jendela waktu Absen Masuk & Absen Pulang per shift kerja**: untuk shift kerja terjadwal (`hitung_hadir = true`), **absen masuk** dibuka **1 jam sebelum `jam_mulai` sampai setengah durasi kerja** (`jam_mulai + ½ × durasi`), dan **absen pulang** dibuka **dari setengah durasi kerja sampai 1 jam setelah `jam_selesai`** (`PresenceRecorder::shiftWindows`, misalnya Pagi/Non Shift `08:00–16:00`: masuk `07:00–12:00`, pulang `12:00–17:00`). Absen pulang yang kedaluwarsa tidak memblokir absen masuk shift berikutnya; absen di hari `OFF`/belum dijadwalkan tetap diperbolehkan kapan saja dengan catatan wajib. `AttendanceReminders` & halaman Absensi menampilkan batas jam dan statusnya (§8.1) |
| 2026-12-01 | **Penambahan Logsheet Lokal 05 (Alat Bantu) & Logsheet CCR 1 / CCR 2 khusus PLTD Poasia (`mirrlees-pltd-poasia`)**: melalui migrasi `2026_12_01_120000_add_alat_bantu_and_ccr_sheets_to_mirrlees_logsheet`, template PLTD Poasia kini memiliki 7 lembar dengan tambahan (1) **Logsheet Lokal 05 (Alat Bantu)** setiap 2 jam (`02:00`–`24:00`, `MIN/MAX/RATA2`: L/O & J/W PHE Mesin 01/02/04/05, Tangki BBM HSD Service Tank 1–2, T. Udara Storage, Radiator, Battery Charge 110V/24V, Auxiliary PS); (2) **Logsheet CCR 1** setiap jam (`01:00`–`24:00`: Power, Cos Q, Tegangan & Current 6.3 kV / 20 kV, Temperature Winding/Bearing/JW/LO, Excitasi AVR, Freq, RPM, serta **kWh PS**, **kWh 20 kV**, **kWh 6.3 kV** dengan sub **kWh** & **kVAR**); dan (3) **Logsheet CCR 2 (Penyulang Outgoing)** setiap jam (`01:00`–`24:00`: Coupling Andonohu, Feeder Express 5, Feeder Teluk, Feeder Express 1, Aux Trafo, Teg. Busbar), sekaligus perbaikan `LogsheetLayout::headerRows()` & `logsheet-layout.ts` untuk header bertingkat campuran (*mixed-depth*) tanpa memengaruhi unit lain (§8.1) |
| 2026-12-01 | **Revisi form Logsheet PLTD Poasia (`mirrlees-pltd-poasia`) tanpa memengaruhi unit lain**: melalui migrasi `2026_12_01_110000_revise_mirrlees_pltd_poasia_logsheet` khusus pada template `mirrlees-pltd-poasia`, (1) interval **Logsheet Lokal 04 (Cylinder Head)** diubah dari **Setiap 4 Jam** menjadi **Setiap 2 Jam**; (2) **Logsheet Lokal 01** ditambah parameter **Flow Meter (IN, OUT)** serta **Stand kWh Incoming (Export, Import)** (`L01_KWH_INCOMING_EXPORT` ikut dibaca ringkasan kWh Meter Akhir); (3) **Beban** pada Lokal 02 (dan selain Lokal 01) dihapus sehingga inputan Beban hanya ada di **Lokal 01**; (4) **Trafo**, **Level Oil**, dan **Temp Oil** dihapus dari Lokal 02; (5–6) **Autonic (B1)**, **Press Cooling Tip**, **Kondisi Asap Silencer**, dan **Kondisi Asap Extraction** dihapus dari Lokal 03. Template `cummins-containerized` (Containerized & unit lain) tetap utuh (§8.1) |
| 2026-12-01 | **Akses absensi pegawai Non Shift & pengecualian penuh seluruh Team Leader dari absen dan Jadwal Shift**: memberikan `operator.presensi` (beserta akses Pengajuan Absensi, Resume Saya, notifikasi/banner absen, dan menu HP `NON_SHIFT_ATTENDANCE_MENUS`) kepada seluruh role non-shift unit (**Koordinator Operasi/Pemeliharaan/K3/Logistik/PdM** — mencakup Office & PIC PdM — dan **Staf Operasi/Pemeliharaan/K3**, di samping **Project Leader** & **Harmes/Harlist/ASME**), serta memperluas `AttendanceRoster::NON_SHIFT_POSITIONS` sehingga seluruh jabatan Non Shift tampil di kelompok **Non Shift** Jadwal Shift. Sebaliknya, **seluruh Team Leader** (unit & UP: `tl_operasi`, `tl_pemeliharaan`, `tl_k3`, `tl_ophar`, `tl_*_up`) dipastikan **tidak memiliki `operator.presensi`** (migrasi `2026_12_01_100000_update_presensi_permissions_for_non_shift_and_tl`), tidak mendapatkan menu absen di HP/desktop, dan dikecualikan secara tegas dari daftar Kerja Shift maupun Non Shift (`Employee::isTeamLeader()`, perbaikan `User::isHarFieldAccount()`) (§5.2, §6.2, §8.1) |
| 2026-11-30 | **Import Master Data per Unit via Template Excel (khusus Super Admin)**: menambahkan menu **Import Master Excel** (`/admin/import-master`, dibatasi hanya `isSuperAdmin()`) dengan `UnitMasterImportService` & `MasterImportController` untuk mengunduh template `.xlsx` resmi per unit (kosong maupun berisi data existing) yang memuat peringatan larangan ubah format dan dropdown validasi pada 4 sheet (**PEGAWAI** [nama, NIP, jabatan, regu, leader shift, aktif], **TANGKI_BBM**, **PELUMAS**, **KWH_METER**). Saat file diunggah kembali untuk unit tertentu, sistem memvalidasi struktur & isi baris, memberi opsi konfirmasi **Tambah & Perbarui (`merge`)** vs **Hapus & Ganti (`replace`)** khusus untuk sheet yang terisi (sheet kosong dibiarkan utuh), serta menjaga tautan `user_id` dan tanda tangan pegawai (§6.1, §7.4) |
| 2026-11-28 | **Sistem notifikasi & tugas jadwal terpadu Fase 2 (Logistik, PdM, K3 & Keamanan, HAR) + penyeragaman `employee_id` & picker pegawai**: menambahkan kolom opsional `employee_id` (FK ke `employees`, `nullOnDelete`) pada 7 tabel jadwal (`logistik_jadwal_rows`, `pdm_jadwal_5s5rs`, `pdm_jadwal_meetings`, `k3_patrol_check_jadwals`, `k3_pekerjaan_rutins`, `k3_activity_plans`, `har_jadwal_meeting_pemeliharaans`) beserta komponen UI `EmployeePicPicker` (desktop inline/urean badge tanpa menggeser kolom cetak PDF/Excel + dialog/form HP); memperbarui 7 controller terkait agar memuat daftar pegawai unit aktif, menyimpan `employee_id`, dan memicu `EventNotifier::scheduleUpdated` saat ada jadwal hari ini; mendaftarkan sisa jadwal mingguan/shift (`har:inventarisasi-tools` via `w_week`, `har:blackstart` via `mw_week`, `k3:time-frame`, `logistik:shift` kode `P`, serta sheet `pelaksana` Logistik) pada `ScheduleCatalog`, `ScheduleTaskTracker` (pelacakan realisasi/kegiatan otomatis lintas modul), dan `ScheduleReminders` (§7.3, §8.4, §8.6, §8.8, §8.9) |
| 2026-11-28 | **Tanda tangan barcode QR terverifikasi pada Lembar Mutasi Shift Operator (`REGU PENYERAH` & `REGU PENERIMA`)**: mekanisme tanda tangan serah terima shift disamakan dengan pengesahan Laporan Project & laporan masing-masing bidang memakai barcode QR berlogo PLN (`SignatureQrService::verifyUrlForMutasi`, referensi `ms{id}` / `mt{id}` dengan HMAC token pada route publik `/verifikasi-ttd/{ref}/{token}` di `SignatureVerificationController`). QR digenerate otomatis sebagai PNG base64 inline saat **Serahkan** dan **Terima Tugas** sehingga langsung tampil di halaman desktop/mobile, PDF (`mutasi-pdf.blade.php` via `reports.partials.signature-mark`), pratinjau mobile (`operator/mutasi/preview`), dan Excel (`operator-mutasi-excel.ts`), sekaligus menghilangkan risiko *mixed-content* / gambar kosong apabila operator belum mengunggah paraf profil (§8.1, §17) |
| 2026-11-28 | **Tombol `+ Tambah Kegiatan` inline per kategori di tabel Jadwal Kegiatan (HAR, Operasi, K3L, & PdM) selaras Logistik**: pada `KegiatanJadwalPage` (`/har/jadwal/harian`, `/operasi/jadwal/kegiatan`, `/k3/jadwal/kegiatan-rutin`) dan `PdmJadwalHarianIndex` (`/pdm/jadwal/harian`), tombol `+ Tambah Kegiatan` desktop dipindahkan dari toolbar atas ke tiap baris kategori (`I Harian`, `II Mingguan`, `III Bulanan`, `IV Non Rutin`) di dalam tabel — persis seperti `Jadwal Kegiatan Logistik & Gudang` — sehingga klik langsung menyisipkan baris kosong siap ketik di kategori tersebut (§8.2, §8.4, §8.6) |
| 2026-11-27 | **Jadwal Pelaksanaan 5S5R Operasi: penghapusan kolom `Shift` terpisah**: kolom `Shift` pada tabel desktop, ekspor Excel, PDF (`program-5s-5r-pdf`), serta dropdown Shift di layout mobile **Jadwal Pelaksanaan 5S5R Pembangkit** (`operasi/jadwal/program-5s-5r`) dihapus karena sudah diwakili oleh kolom **Pelaksana**, sementara penarikan otomatis operator per shift, pemilih operator/pegawai unit, input pelaksana custom, serta metadata `employee_id`/`shift` di backend tetap aktif (§8.2) |
| 2026-11-27 | **Jadwal FLM Operator: pengisian huruf shift `A–D` dengan mekanisme kuas klik & geser (*drag-paint*) selaras Jadwal Shift**: sel jadwal shift (`row_type = shift`) pada `operasi/jadwal/flm` kini diisi langsung melalui bilah **Kode Shift (`A`, `B`, `C`, `D`, `Hapus`)** dengan klik atau klik-tahan-geser (*pointer drag*), pewarnaan tiap shift, serta pintasan keyboard `A/B/C/D` & `Backspace`/`Delete` (menggantikan input ketik manual), dilengkapi chip pilihan `Shift A–D` di layout mobile (`MobileDayValuesForm`) serta normalisasi huruf kapital di `FlmController::store()` (§8.2) |
| 2026-11-27 | **Jadwal Pelaksanaan Commissioning Test Mesin Pembangkit: layout tahunan uji beban 50/75/100%, struktur DB baru, & tarik mesin dari Master Data Mesin**: tabel `operasi_commissioning_tests` direstrukturisasi dari checklist bulanan menjadi matriks tahunan (`unit_id`, `machine_id` FK ke `machines`, `year`, `no_urut`, `nama_mesin`, `section`, `beban_50`, `beban_75`, `beban_100`, `realisasi`, `keterangan`) via migrasi `2026_11_27_233000_restructure_operasi_commissioning_tests_table.php`. Halaman web (`operasi/jadwal/commissioning-test`), PDF, & Excel mengikuti layout terbaru (`NO | MESIN PEMBANGKIT | BULAN [JANUARY–DECEMBER × 1–4, UJI BEBAN 50%/75%/100%] | JUMLAH`, baris `TOTAL` biru, dan tabel rekap bawah kiri `NO | NAMA MESIN PEMBANGKIT | UJI BBN | DATA`); daftar mesin otomatis ditarik dari **Master Data Mesin** aktif per unit (plus tombol **Muat Master Mesin** & pemilih master di dialog tambah); diperbarui pula di `InputCatalog` (kategori tahunan), `ScheduleCatalog`, `OperasiReportSections`, Laporan Project Operasi (`#sec-4-11`), & `DummyOperatorAndOperasiSeeder`. Input terpisah **Checklist Commissioning Test Mesin** tetap tidak berubah (§8.2) |
| 2026-11-24 | **Konsolidasi input Unsafe Action & Condition hanya ke modul K3 (`Kondisi K3`)**: menu, rute, izin lapangan (`operasi.lapangan.unsafe_condition`, `har.lapangan.unsafe_condition`), form Logistik `unsafe`, dan halaman input Unsafe Action & Condition di Operasi, Pemeliharaan (HAR), serta Logistik & Gudang dihapus sehingga pencatatan hanya ada di `K3 → Kondisi K3` (`k3/input/kondisi-k3`, tabel `k3_kondisi_k3s`). Migrasi data menyalin temuan & foto lama dari `har_unsafe_conditions` serta `logistik_form_rows` (`unsafe`) ke `k3_kondisi_k3s` dan membersihkan permission terkait; `K3Dashboard`, `InputCatalog`, `SlaCatalog` (`k3:k3_kondisi_k3s`), `OperasiReportSections` (`sec-4-13`), dan `EventNotifier` disesuaikan untuk membaca & memberi notifikasi langsung dari `K3KondisiK3` (§5.3, §7.2–7.3, §8.2, §8.4, §8.6, §8.8) |
| 2026-09 (Fase 1–4) | Fondasi akses permission-driven; modul Operasi, HAR, K3 dibangun sejajar memakai ulang RBAC, registry, document engine, dan grid |
| 2026-09-19 | Input PdM tanpa tanda tangan (menyusul fitur verifikasi); dropdown memakai komponen React |
| 2026-09-25 | Menu Laporan Operator dihapus; data absensi tetap dipakai Laporan Operasi |
| 2026-09-30 | Kode Jadwal Shift = rencana; kehadiran & % Hadir dihitung dari presensi |
| 2026-10-01 | Input Harian, Star-Stop, Feeder, Pasokan Cadangan, Penerimaan BBM, Resource Pembangkit, Berita Acara pindah ke Pengusahaan Operasi |
| 2026-10-07 | Seksi Pengusahaan hanya Input & Formulir; kWh & Rekap jadi grup di Input; lima menu Operasi dikeluarkan dari menu (dibangun ulang user); kWh/kCal manual |
| 2026-10-24 | Setiap unit punya operator, koordinator per divisi, project leader & TL; Material & Peralatan dikelola Koordinator/PL, operator hanya mengecek |
| 2026-10-29 | Jam mesin Pengusahaan disatukan jadi **Jam Pembangkit**; HP operator tanpa filter, langsung isi |
| 2026-10-30 | Operator tanpa Master Data dan tanpa input Pengusahaan Operasi; Beban Tertinggi dari logsheet; tiap shift punya Leader Shift yang mengisi/menyerahkan/menerima Lembar Mutasi |
| 2026-11-03 | Menu Operator baru **Opname BBM & kWh** dan **Opname Pelumas** (menu dulu, isi menyusul); semua tabel input/jadwal desktop bergaya Excel (garis hitam, header kuning) |
| 2026-11-04 | Seluruh dokumen alur modul digabung menjadi PRD ini |
| 2026-11-05 | Kondisi Abnormal & Gangguan Operasi: kolom **Kronologi** (khusus gangguan, di antara Parameter Terkait dan TL jangka pendek) dan **Eviden** foto; tabel Abnormal & Gangguan Pemeliharaan mengambil data Operasi + baris tambahan Pemeliharaan |
| 2026-11-08 | Role **Akun Unit** + satu akun per unit (semua divisi, hanya data unitnya) via `UnitAccountSeeder` |
| 2026-11-08 | Dashboard tidak lagi memakai data dummy: semua panel modul dibaca dari input nyata (§7.2), dimuat deferred |
| 2026-11-09 | Role **TL Logistik & Gudang** dan **TL PdM & Maturity Level** dihapus → diganti nama menjadi **Koordinator Logistik** / **Koordinator PdM** (migrasi rename, akun & izin tetap); laporan Logistik & PdM: verifikasi Koordinator → setujui TL Pemeliharaan; Jadwal Harian PdM: Menyetujui TL Pemeliharaan, Dibuat Koordinator PDM |
| 2026-11-09 | Team Leader, Koordinator & Project Leader (input + approve): menu **Persetujuan** dan panel Perlu Persetujuan + Lanjutkan Input di Dashboard (§8.10) |
| 2026-11-23 | **Patrol Check Mesin per jenis mesin / unit (PLTD Poasia `POA-OPR-CHK-01`)**: ditambahkan master **Template Patrol Check** (`Operasi\PatrolCheckTemplateController`, `operasi_patrol_check_templates`, `machines.patrol_check_template_id`) di menu Master Data untuk mengatur format bulanan N/T (`Cummins (Containerized)` tetap utuh) maupun format pemeriksaan per shift `FORM PATROL CHECK MESIN & ALAT BANTU` (`POA-OPR-CHK-01`, 25 item `MESIN`/`ALAT BANTU`, parameter `Getar/Bunyi/Suhu/Tek-Level/Bocor-Visual`, Shift & Operator otomatis dari data jadwal shift/pegawai user, status `N` tanpa input lanjutan vs `TN` yang langsung menampilkan input wajib uraian alasan/tindakan awal & unggah eviden foto, multi-entri per shift di `operasi_patrol_check_entries`, otomatis menyinkronkan poin 12 `#sec-4-12` di Laporan Project Operasi, header berlogo PLN & MKP tanpa form tanda tangan di input karena pengesahan digabung ke Laporan Project, plus tampilan mobile kartu) (§6.1, §8.2) |
| 2026-11-27 | **Jadwal Pelaksanaan 5S5R Operasi: pelaksana otomatis dari operator per shift & dapat di-custom**: ditambahkan kolom opsional `employee_id` (FK ke `employees`) dan `shift` pada `operasi_5s5r_jadwals` (`Operasi5s5rJadwal`). Pelaksana bawaan kini ditarik otomatis dari seluruh operator aktif unit per shift/regu (Shift A–D, Leader Shift lebih dulu) menggantikan daftar hardcode lama (`OFFICER FUELFACILITY` / `OPERATOR SHIFT A–D`), dengan migrasi data yang memperbarui jadwal placeholder lama tanpa kehilangan tanggal rencana/realisasi maupun menimpa jadwal custom. Di halaman Jadwal 5S5R (desktop & HP), setiap baris memiliki kolom **Shift** (`Shift A–D` / `Custom`), input **Pelaksana** yang dapat diketik bebas (*custom*) maupun dipilih dari daftar operator shift / pegawai unit, tombol **Muat Operator Shift**, serta tombol **Tambah Custom**; ikut tercetak di PDF, Excel, pengingat jadwal personal (`ScheduleCatalog`), dan Laporan Operasi/K3 (§7.3, §8.2) |
| 2026-11-27 | **Pemberitahuan sesi berakhir & pengalihan otomatis ke login (layout mobile & desktop)**: ditambahkan endpoint ringan `GET /session/check` (`session.check`), penanganan `AuthenticationException` (request Inertia) & HTTP `419` (`TokenMismatchException`) pada `bootstrap/app.php` yang mengalihkan ke `/login` dengan pesan `session_expired` (tanpa modal error 419 mentah), serta komponen global `SessionMonitor` + `session-guard.ts` di `app.tsx` yang memantau status sesi saat tab/HP kembali aktif (`visibilitychange`/`focus`/`online`), kegagalan 401/419 pada `jsonRequest` maupun kunjungan Inertia, lalu menampilkan modal **"Sesi Anda Telah Berakhir"** (hitung mundur 5 detik + tombol **Masuk Kembali Sekarang**) sebelum mengarahkan ke `/login` yang juga menampilkan banner peringatan sesi berakhir di mobile maupun desktop. Keluar manual (`Log out`), pengunjung tamu baru, dan gangguan internet sementara tidak memicu notifikasi palsu (§7.1) |
| 2026-11-27 | **Penyederhanaan Serah Terima Lembar Mutasi Operator (tanda tangan otomatis dari profil, 1-klik Terima, notifikasi & kotak Persetujuan, serta pratinjau PDF di HP)**: canvas tanda tangan (`SignaturePad`) pada bagian Serah Terima Tugas Lembar Mutasi dihapus — tanda tangan penyerah & penerima kini ditarik **otomatis dari data tanda tangan profil pegawai (`employees.signature_path`)** dan disimpan sebagai snapshot saat klik **Serahkan** / **Terima Tugas**; saat lembar diserahkan, sistem mengirim notifikasi in-app/Web Push (`EventNotifier::mutasiHandedOver` / `mutasiAccepted`) dan memasukkannya ke kotak **Persetujuan** (`ApprovalInbox::mutasiHandovers`, kartu Persetujuan beranda HP, sidebar, Dashboard, dan banner di halaman Lembar Mutasi) bagi Leader Shift regu penerima / Project Leader sehingga cukup 1 klik **Terima Tugas**. Di **layout mobile**, tombol ekspor hanya menampilkan satu tombol penuh **Export PDF (Pratinjau)** (tanpa Export Excel) yang membuka halaman pratinjau render PDF (`/operator/mutasi/{mutasi}/preview`) lengkap dengan tampilan dokumen A4 responsif dan tombol Unduh PDF (§6.2, §7.3, §8.1, §8.10) |
| 2026-11-27 | **Profil & Pengaturan di Layout Mobile (`SHELL_PAGES`), Informasi Akun Read-Only, Ubah Email & Password, serta Kanvas Tanda Tangan Digital (`SignaturePad`)**: menu hamburger akun pada seluruh shell HP kini menampilkan **Profil & Pengaturan** (`/settings/profile`) yang tetap berada di dalam shell HP (`MobileModuleLayout`). Halaman profil menampilkan **Informasi Akun & Kepegawaian (Read-Only / Tidak Dapat Diedit)** meliputi Nama Lengkap, NIP/NID, Jabatan, Role Akun, Unit Pembangkit, Unit Layanan, Divisi, dan Regu Shift; form **Ubah Email Akun**; form **Ubah Kata Sandi (Password)**; serta bagian **Tanda Tangan Digital** dengan kanvas interaktif (`SignaturePad`) untuk menggambar tanda tangan langsung (maupun unggah gambar / hapus tanda tangan) yang tersimpan ke `employees.signature_path` (§6.2, §7.1) |
| 2026-11-27 | **Logsheet PLTD Poasia (Mirrlees): parameter Beban hanya pada lembar per jam**: parameter **Beban** (`L03_BEBAN` dan `CH_BEBAN`) dihapus dari lembar **Logsheet Lokal 03 (Setiap 2 Jam)** dan **Logsheet Lokal 04 Cylinder Head (Setiap 4 Jam)** sehingga inputan Beban hanya berada pada lembar **Setiap Jam** (`Logsheet Lokal 01` & `Logsheet Lokal 02`). **Banner pemberitahuan absen (`AttendanceAlertBanner`) ditampilkan langsung di beranda HP** tepat di bawah kartu header sapaan dengan tombol aksi penuh (**Absen Sekarang** / **Absen Pulang**), tidak lagi hanya berupa titik merah pada ikon Absensi (§7, §8.1) |
| 2026-11-27 | **Master K3 berbasis per unit & penyesuaian penarikan data di Jadwal serta seluruh Inputan K3**: seluruh 10 resource **Master K3 & Keamanan** (`k3_activity_types`, `apd_categories`, `equipment_categories`, `patrol_locations`, `security_posts`, `emergency_equipments`, `apd_items`, `fire_extinguishers`, `p3k_boxes`, `inspection_checklists`) kini sepenuhnya berbasis per unit (`unit_scoped => true`, `unit_id`). Jadwal K3 (Time Frame Kinerja K3 & Lingkungan) dan seluruh inputan K3 Akses 1, Formulir K3, serta Akses 2 (Time Frame, Sertifikasi Peralatan, Daftar Inventaris APD, Kesiapan APD, Pemeriksaan Emergency Facility, Daftar Alat Tanggap Darurat, Kondisi APAR/APAB, Pemeriksaan P3K, Inspeksi Tempat Kerja, Patrol Check Security, Laporan Apel Keamanan, Metode Pengujian Peralatan, Evaluasi Hasil Pengujian Peralatan, serta `K3InputTables` & `K3ReportBuilder`) menarik data dari Master K3 masing-masing unit dengan fallback standar bila master unit kosong (§7.4, §8.6–8.7) |
| 2026-11-27 | **Layout HP daftar → form untuk Pemeliharaan, K3, Logistik & PdM**: pola yang sama dengan menu operator (daftar kartu, Tambah kiri · Simpan kanan, form layar penuh, Simpan kembali ke daftar) kini juga di Pemeliharaan (Work Order, Service Request, Log Kegiatan, Foto, Rekap Gangguan, Abnormal, 5S 5R, Patrol Check, Material, Rencana, LH-05, Daily Meeting, Logbook Mutasi, 13 formulir teknis), input K3 (Kecelakaan, Inspeksi, APAR, Hydrant, CCTV, Fire Alarm, Rambu, Emergency Facility, Kesiapan APD, Inventaris APD, Air Limbah, Fasilitas Darurat, Patroli, Sertifikat, Lampiran, Kondisi K3) & 5 Formulir K3, serta Logistik & PdM (form input, Rekomendasi, Kesiapan APD, PTW, Sample Monitoring, lembar input). Komponen bersama: MobileEntryList/Card, MobileFormScreen, MobileRowFlow, MobileRowEditor `flow`, MobileCompactRows `onSave`. Desktop tidak berubah (§7) |
| 2026-11-27 | **Time Frame K3 pindah ke Jadwal K3**: kartu Time Frame Kinerja K3 & Lingkungan kini di hub Jadwal K3 & Lingkungan (desktop & HP), tidak lagi di Input K3; tombol kembali & breadcrumb ke Jadwal K3. Akses tetap izin K3 Akses 1 (Koordinator K3; role Harlist tidak memiliki izin K3) (§8.3) |
| 2026-11-27 | **Layout HP menu operator konsisten (daftar → form)**: Kondisi Abnormal, Material & Peralatan, PTW, Monitoring FLM, Patrol Check (checklist & bulanan), Checklist Commissioning, Program 5S 5R, Start Stop, Izin & Tukar Shift, Opname BBM / Pelumas / kWh dan Lembar Mutasi kini dibuka sebagai **daftar kartu** (kosong bila belum ada data) dengan tombol **Tambah** (kiri) dan **Simpan** (kanan) di bawah; Tambah / ketuk kartu membuka **form layar penuh** (Kembali · Simpan, hapus di pojok kanan atas), Simpan menyimpan lalu kembali ke daftar. Absensi, Logsheet dan Resume Saya tidak diubah. Notifikasi (toast) di HP pindah ke atas agar tidak menutupi tombol. Desktop tidak berubah (§7, §8.1, §8.2) |
| 2026-11-27 | **Perbaikan aktivasi notifikasi push ("Gagal mengatur notifikasi di perangkat ini")**: (1) server menolak alamat langganan > 500 karakter — Edge/Windows (WNS) memakai alamat lebih panjang — kini batasnya mengikuti kolom tabel (1024); (2) di halaman Notifikasi, daftar notifikasi menimpa data bersama `notifications` sehingga kunci push hilang dan tombol *Izinkan notifikasi* tidak muncul — prop halaman diganti `items`; (3) alur aktivasi diperkuat: service worker ditunggu dengan batas waktu (tidak lagi macet), langganan dengan kunci VAPID lama diganti otomatis, dan setiap kegagalan menampilkan penyebab & langkah perbaikannya (browser menolak service worker, layanan push tidak terhubung, sesi berakhir/419, server gagal menyimpan + kode). Diuji end-to-end di Chrome: izinkan → kirim uji → matikan → pemulihan kunci lama (§7) |
| 2026-11-27 | **Form Isi Data Logsheet Mesin per jam lebih ringkas**: kolom bernomor dalam satu grup (mis. Exhaust Temperature Bank A: A1–A8, Bank B: B1–B8) hanya menampilkan nomor & kotak isian, tanpa teks batas normal di bawah tiap kolom; parameter tunggal tetap menampilkan nilai normal. Tabel logsheet tidak berubah (§8.2) |
| 2026-11-26 | **Master Data PLTD Poasia & PLTD Poasia Containerized** (migrasi data `2026_11_26_144800`): Jenis BBM **B50** (Biosolar B50 / HSD B50) ditambahkan; PLTD Poasia — tangki 1500 KL, 90 KL, 33 KL (HSD B50), 2× 1500 KL (MFO), tangki harian 2× 3,5 KL (HSD B50); pelumas Total Aurelia (Mirrlees); kWh Bruto, kWh Netto & kWh PS per mesin MIRRLEES (#1, #2, #4, #5 sesuai master mesin). Containerized — tangki harian 3× 2 KL (HSD B50); pelumas Meditran SX Plus CH-4 & Trafolube A; kWh Incoming Cummins #6–#8 (= CUMMINS #1–#3). Baris lama yang cocok diganti nama di tempat (riwayat opname tetap), lainnya **dinonaktifkan** (tidak dihapus). Kategori kWh meter baru **kWh Netto** — tampil di Opname kWh hanya untuk unit yang punya meter netto, netto hitungan (produksi − PSST) tetap dipakai untuk SFC (§8.1) |
| 2026-11-26 | **Pemberitahuan koneksi internet** (desktop & HP, semua halaman termasuk login): muncul di atas layar hanya setelah koneksi benar-benar gagal — sinyal offline browser atau kunjungan yang gagal di jaringan dicek dengan 2 permintaan nyata ke `/up` (tanpa cache, jeda 2,5 detik) dan keduanya harus gagal, jadi tidak ada notifikasi palsu. "Tidak ada koneksi internet" bila perangkat offline; "Tidak dapat terhubung ke server" bila jaringan tersambung tetapi server tidak menjawab; dicek ulang tiap 5 detik lalu "Koneksi kembali tersambung" sebentar saat pulih (§7) |
| 2026-11-26 | **Pemberitahuan absen di akun masing-masing**: selain notifikasi pengingat (cron), setiap halaman akun yang boleh absen (operator.presensi) kini menampilkan **banner** bila menurut Jadwal Shift ia belum absen — "segera dimulai" (30 menit sebelum shift), "belum absen masuk" (shift sudah mulai, sampai shift selesai), "belum absen pulang" (4 jam setelah shift) — dengan tombol Absen Sekarang; menu **Absensi** (sidebar & ubin HP) diberi **titik merah** selama absen belum dilakukan. Dihitung langsung dari Jadwal Shift + presensi (`AttendanceReminders::pendingFor`, prop `attendanceAlert`), jadi tetap muncul walau cron tidak berjalan; dicek ulang tiap 5 menit pada halaman yang terbuka (§8.1) |
| 2026-11-26 | **Project Leader — layout HP di seluruh halaman**: shell HP `project-leader` kini membungkus semua halaman akun (dokumen laporan, resume, pengaturan, dsb.), bukan hanya halaman menu; judul dari breadcrumb terakhir, tombol kembali ke breadcrumb sebelumnya — dokumen laporan kembali ke halaman Laporan (Semua Modul) dengan unit & periode yang sama. Desktop tidak berubah (§7) |
| 2026-11-26 | **Jadwal Shift — Isi Otomatis mengikuti jadwal awal + tombol Reset**: cukup isi jadwal awal operator (mis. tgl 1–2 Pagi, Pagi, atau satu siklus), lalu Isi Otomatis melanjutkan pola itu sampai akhir bulan (isian yang belum disimpan ikut disimpan sebagai jadwal awal); tiap operator mengikuti awalnya sendiri, anggota regu yang belum diisi mengikuti rekan seregu sehingga berlaku untuk regu berapa pun orangnya; pola di luar siklus regu (mis. P,S,M,OFF) diulang sebagai siklusnya sendiri; regu tanpa pola di master (mis. regu D) tetap terisi dengan fase siklus default yang paling merata. Tanpa jadwal awal tetap seperti sebelumnya (pola regu, lanjut dari bulan lalu). Tombol **Reset** (desktop & HP, dengan konfirmasi) mengosongkan lembar bulan itu kecuali hasil pengajuan yang disetujui (§8.1) |
| 2026-11-26 | **Excel laporan = tata letak PDF**: tombol Excel di halaman Laporan & **Unduh Excel** di halaman dokumen kini menata dokumen PDF (dengan style-nya, lebar kertas A4 portrait/landscape per lembar) lalu menyalin posisi tiap sel/teks ke sheet — lebar kolom, tinggi baris, sel gabungan, garis, warna latar, ukuran & tebal huruf, perataan, logo & grafik sama seperti PDF; Sampul + 1 lembar 1 sheet, A4 sesuai orientasi, muat 1 halaman lebar. Versi Excel yang disimpan/diedit di mode Excel tetap diunduh apa adanya (§9) |
| 2026-11-25 | **Tombol PDF & Excel di halaman Laporan** (Operasi, Pemeliharaan, K3, PdM, Logistik): di samping setiap "Buka Dokumen …" (Laporan Project & Laporan pengusahaan) — PDF = PDF dokumen yang sudah ada; Excel = isi laporan yang sama dengan PDF (tersimpan, atau tersusun otomatis), Sampul + 1 lembar 1 sheet. Laporan Operasi, K3 & KAM dan Pemeliharaan (pengusahaan) kini juga terbagi per lembar di Excel (§9) |
| 2026-11-25 | **Jadwal Kegiatan masuk Laporan semua divisi**: Laporan Operasi kini memuat Jadwal Kegiatan Operasi (Daftar Isi, halaman sesudah Jadwal Shift Operator, baris Resume Statistik); Pemeliharaan, K3, PdM & Logistik sudah memuatnya (judul K3 → Harian, Mingguan, Bulanan & Non Rutin). PDF Jadwal Kegiatan: target 0 (Non Rutin) tidak lagi diganti jumlah hari kerja (§9) |
| 2026-11-25 | **Jadwal Kegiatan seluruh divisi = Harian, Mingguan, Bulanan & Non Rutin**: Jadwal Kegiatan **Operasi** baru (menu Jadwal Operasi, desktop & HP); Pemeliharaan dikelompokkan (data lama → Harian; ikut Laporan Pemeliharaan per kelompok); K3 + grup Non Rutin; PdM & Logistik "I. MESIN" → "I. Harian", PdM + IV. Non Rutin. Satu halaman & controller bersama (`components/jadwal/kegiatan-jadwal-page.tsx`, `BaseJadwalKegiatanController`) (§8.2–8.7) |
| 2026-11-25 | **Laporan semua modul — Excel multi-sheet**: mode Excel & tombol **Unduh Excel** kini 1 lembar = 1 sheet (Sampul sendiri, lalu tiap jadwal/input dengan nama sheet singkat dari Daftar Isi); simpan & PDF mendukung buku multi-sheet (§9) |
| 2026-11-25 | **Logsheet PLTD Poasia direvisi mengikuti form**: lembar baru **Logsheet Lokal 01 (setiap jam)** — beban, jam operasi, BBM, speed, governor, exhaust A1–B8 + T/C, jacket water, L/O, charge air, inter cooler — dengan catatan acuan exhaust digabung satu sel; **Lokal 02** kini dengan baris MIN/MAX/RATA2; Temperature Cylinder Head menjadi **Logsheet Lokal 04**; Lokal 03 tetap; Lokal 05 Alat Bantu menyusul (§8.1) |
| 2026-11-25 | **Program 5S 5R** (Operasi & Pemeliharaan): kolom **Jumlah** dihapus dari form (desktop & HP), PDF & Excel (§8.2, §8.4) |
| 2026-11-25 | **Performance Test Mesin**: mesin diambil dari Master Data Mesin unit terpilih dan berganti saat filter diubah; baris 100%/REAL tabel diperbaiki; kartu **Performance Test Mesin** ditambahkan di Input Project Operasi (§8.2) |
| 2026-11-25 | **Logbook Mutasi Harian Pemeliharaan**: bagian **E. Kondisi K3 (Unsafe Action & Unsafe Condition)** dihapus dari formulir, PDF & Laporan Pemeliharaan — Unsafe Action & Condition hanya di K3; data lama tetap tersimpan (§8.4) |
| 2026-11-24 | **Patrol Check terhubung ke serah terima**: temuan abnormal (TN) Patrol Check Mesin pada jam shift otomatis muncul di Lembar Mutasi (Gangguan Mesin), PDF & Excel (§8.1) |
| 2026-11-24 | **PTW lintas bidang**: PTW Operasi/operator dapat dilihat Pemeliharaan (hanya-baca, desktop & HP) (§8.4) |
| 2026-11-24 | **Logsheet: TL & Project Leader dapat membuka kunci jam untuk koreksi** (izin baru `operator.logsheet.correct`: TL Operasi, TL Ophar, Project Leader, Super Admin) (§8.1) |
| 2026-11-24 | **Lembar Mutasi: start/stop mesin ditarik otomatis dari Start Stop Engine** per jam shift (pagi/sore/malam), tampil read-only & ikut PDF/Excel (§8.1) |
| 2026-11-24 | **FLM dari Operator untuk Pemeliharaan**: lihat temuan Monitoring FLM operator (nama & shift pelapor), **Close** FLM open, pengingat harian untuk FLM open ≥ 3 hari (§8.4) |
| 2026-11-24 | **Patrol Check Parameter Mesin** dihapus dari Input Pemeliharaan & Laporan Pemeliharaan — sudah tercakup Logsheet Operator (§8.4) |
| 2026-11-24 | **Lembar Mutasi**: kolom Level tangki bahan bakar menjadi **cm** (angka, tanpa centang ✓) dan kolom Tambah bahan bakar diganti **Tambah pelumas (liter)**; tampilan HP, desktop, formulir kertas, PDF & Excel ikut berubah; nilai tambah bahan bakar lembar lama tetap tersimpan (§8.1) |
| 2026-11-24 | **Tukar shift disederhanakan**: pilih tanggal & rekan → Ajukan → konfirmasi rekan → disetujui TL; tanpa batasan jadwal (TL yang membatasi), tanpa tanggal balasan, alasan opsional; saat disetujui shift keduanya ditukar (mis. Pagi ⇄ Sore) (§8.1, §10.2) |
| 2026-11-24 | **Logsheet operator: jam yang sudah lewat terkunci** — setiap jam bisa diisi sampai 60 menit setelah jamnya (WITA), tanggal lampau terkunci; Super Admin tetap bisa mengoreksi (§8.1) |
| 2026-11-23 | **Persetujuan Pengajuan Absensi (izin, sakit, cuti, tukar shift) per divisi & batas izin bulanan**: pengajuan dari **Operator** disetujui **TL Operasi** (`operator.pengajuan.approve_operasi`, di samping Project Leader & Koordinator Operasi), sedangkan pengajuan dari **role/staf HAR** (Harmes, Harlist, ASME & Elec / Asmec / Aslist) disetujui **TL Pemeliharaan** (`operator.pengajuan.approve_har`); pada unit **TL Ophar** keduanya oleh **TL Ophar**, dan pada unit **containerized** (tanpa TL) oleh **Project Leader**. Pengajuan **izin** dibatasi maksimal **1 kali per bulan** per pegawai (izin yang ditolak/dibatalkan tidak memakan kuota) (§5.2, §8.1, §8.10, §10.2) |
| 2026-11-22 | **Logsheet PLTD Poasia multi-lembar**: Lokal 02 (setiap jam), **Lokal 03 (setiap 2 jam, baris MIN/MAX/RATA2)** dan **Temperature Cylinder Head (setiap 4 jam)**; operator memilih lembar lewat tab (desktop) atau **pilihan interval lebih dulu di HP**; lembar diatur di Template Form Mesin. PLTD Poasia Containerized tetap (§8.1). **Login HP** disederhanakan: hanya form login (§6.2) |
| 2026-11-21 | **Logsheet operator per jenis mesin**: menu **Template Form Mesin** (parameter bertingkat Grup → Nama → Sub, Normal/Alarm/Trip, input angka/teks/pilihan, jam pembacaan, item Patrol Check, mesin pemakai). PLTD Poasia memakai form **Mirrlees (Logsheet Lokal02)**, Containerized tetap form Cummins (§8.1) |
| 2026-11-20 | Modul baru **Administrasi & Keuangan** per UL (§8.14): role **JOF Administrasi Umum** (akun `jof.{UL}` per UL), **Master Supplier** (nama, email, NPWP, foto KTP), **Laporan Realisasi Cash Card** (saldo berjalan, supplier dari master, foto lampiran per baris) dengan PDF laporan dan **Bukti Penerimaan Kas Kecil + Lampiran** otomatis per baris (foto + KTP/email/NPWP supplier). Kartu **Laporan Administrasi Keuangan** di Laporan UL diaktifkan dan membuka **dokumen edit & cetak** (halaman 1 tabel Cash Card, berikutnya Bukti + Lampiran per transaksi; Teks/Excel/Pratinjau PDF) |
| 2026-11-19 | **Tampilan HP Project Leader** (shell sendiri: semua modul + Laporan & SLA) dan **Manager UL** (beranda Portal ringkas dengan tab Sahkan/Status/Riwayat/Resume); desktop tidak berubah (§6.2) |
| 2026-11-19 | **E-mail login dipersingkat**: `{jabatan}.{unit}@upkendari.co.id` (mis. `pl.baubau`, `koord.log.poasiacont`, `tl.ophar.raha`, `admin.poasia`); seluruh akun lama diganti lewat migrasi, e-mail lama tetap bisa login (§7.1) |
| 2026-11-19 | **SLA per divisi & Laporan SLA Gabungan** menjadi dokumen yang bisa diedit (editor visual Teks / Excel / Pratinjau PDF, Simpan & Muat Ulang dari Data); PDF mencetak nilai yang diedit setelah disimpan (§8.12) |
| 2026-11-19 | Halaman **Laporan UL** memakai tata letak yang sama dengan halaman Laporan modul (2 kolom kartu: judul + status, deskripsi, tombol; bar filter latar kartu) |
| 2026-11-19 | Laporan Project Operasi poin **12 Pembuatan Patrol Check** kini mengambil data **Patrol Check Mesin** (Input Project) seluruh mesin pada bulan itu. Role **Project Leader** (nama tampil "Project Leader") mendapat **Akses 1 penuh** modul Operasi, Pemeliharaan, K3 & Keamanan, Logistik & Gudang, PdM & Maturity Level sesuai unitnya (migrasi `grant_project_leader_full_module_access`, tanpa mencabut izin lain; menu Akses 2 TL tidak termasuk) |
| 2026-11-19 | Sidebar: role dengan menu panjang (> 18 baris) memakai **grup dropdown** seperti Super Admin; menu pendek tetap rata. Build produksi (`public/build`) dibuat ulang — sebelumnya belum memuat Laporan UL sehingga menu itu tidak tampil saat Vite dev tidak berjalan |
| 2026-11-19 | Hasil **Input Logistik TL** otomatis masuk **Laporan Logistik** di Laporan UL (rekap per unit + rincian dasar stok & nomor surat/kontrak; dokumen UL yang belum disimpan langsung memuatnya, dokumen yang sudah disimpan/disahkan tetap — muat ulang lewat tombol muat ulang dari data). **Super Admin** mendapat menu **SLA Gabungan**: SLA seluruh modul dalam 1 file PDF/Excel, untuk satu unit atau semua unit |
| 2026-11-19 | **Input Logistik** di Input Pemeliharaan (Akses 2) untuk TL Pemeliharaan / TL Ophar & Staf Pemeliharaan (bukan Project Leader / Koordinator): tabel kondisi stok tools & material + kolom **Dasar Stok** (Cashcard, SPPL, Internal, Kontrak) dan **Nomor Surat / Kontrak**. Akun unit baru memakai kata sandi awal `password` |
| 2026-11-19 | **TL Ophar**: di seluruh unit kecuali **PLTD Poasia, PLTD Wua-Wua, PLTD Bau-Bau, PLTD Kolaka**, TL Operasi & TL Pemeliharaan digabung menjadi **TL Ophar** (role `tl_ophar`, izin gabungan keduanya — dapat membuka Operasi **dan** Pemeliharaan, menyetujui laporan Operasi, Pemeliharaan, Logistik & PdM). Unit **containerized tidak punya TL** — dipimpin Project Leader yang mengambil langkah TL. Migrasi data: pegawai & akun TL Operasi unit Ophar menjadi TL Ophar (e-mail login tetap); pegawai & akun TL Pemeliharaan unit Ophar serta seluruh TL unit containerized **dinonaktifkan** (tidak dihapus); langkah persetujuan yang belum ditandatangani dialihkan ke pemegang baru. Master Unit: pilihan **Struktur TL** (otomatis containerized dari nama) dan **pembuatan akun unit otomatis** saat tambah unit |
| 2026-11-18 | Laporan UL: kolom **Rata-rata per Unit** di Indikator Utama; PPT memakai **latar teknologi bertema pembangkit listrik**. **Project Leader**: menu Laporan per modul diganti **satu menu Laporan** berisi seluruh laporan per modul, plus menu **SLA** untuk mencetak Laporan SLA Gabungan (semua divisi, satu/semua unit) dalam 1 PDF atau Excel |
| 2026-11-18 | Validasi **Laporan Pengusahaan Pembangkit (UL)**: **dibuat oleh TL Operasi, disahkan Manager UL** (TL Pemeliharaan & TL K3 tidak ikut; Admin UL hanya menyusun & mengajukan). Logistik & K3L tetap: Admin UL → TL bidang → Manager UL |
| 2026-11-18 | Logo **MKP dihapus dari seluruh Laporan UL** (sampul, kop, Excel, PDF, PPT); laporan lain tetap memakai logo MKP |
| 2026-11-18 | **Laporan UL** ditampilkan sebagai **dokumen** seperti Laporan Project (Teks/Excel/Pratinjau PDF, sampul, daftar isi, lembar pengesahan) dengan **persetujuan berjenjang**: Admin UL ajukan → TL per bidang (unit induk UL) menyetujui → Manager UL mengesahkan; masuk kotak Persetujuan TL/Manager UL (§8.13, §9.3) |
| 2026-11-18 | **Akun Admin UL** dibuat satu per UL (`admin.{slug-UL}@upkendari.co.id`); menu Laporan UL dipindah ke grup sendiri di bawah sidebar, sebelum Administrasi |
| 2026-11-18 | **Laporan UL** untuk Admin UL (& Super Admin): Laporan Pengusahaan Pembangkit (Kinerja, HAR, K3L), Laporan Logistik, Laporan K3L — akumulasi seluruh unit di bawah UL + perbandingan per unit; PDF, Excel, **PPT rutin bulanan**; Laporan Administrasi Keuangan disiapkan (belum aktif) (§8.13) |
| 2026-11-18 | Semua editor IK (K3, Pemeliharaan, Operasi, Logistik, PdM) punya tab **Edit Dokumen / Pratinjau PDF**: PDF asli dari server tampil di viewer browser, termasuk isi yang belum disimpan (tidak tersimpan otomatis) |
| 2026-11-18 | **IK Logistik & Gudang** dan **IK PdM** ditambahkan (menu Input; editor visual A4 yang sama, template awal, PDF format MKP; Dibuat Koordinator, Disetujui TL Pemeliharaan). Sidebar: menu Akses 2 diberi nama divisi — "Input Operasi", "Formulir Pemeliharaan", "Input K3 & Keamanan" — terpisah jelas dari "Input Project" / "Formulir Project" |
| 2026-11-18 | Pembuatan **Instruksi Kerja (IK)** di K3, Pemeliharaan & Operasi memakai **editor visual**: pengguna mengetik langsung di kertas A4 portrait yang sama dengan hasil cetak (Enter poin baru, Tab sub-poin, Ctrl+B tebal, Ctrl+S simpan); form + pratinjau terpisah dihapus |
| 2026-11-17 | Menu & laporan **SLA sementara hanya untuk Super Admin** (§8.12) |
| 2026-11-17 | **Laporan SLA Gabungan** untuk Super Admin: sampul (desain user) + SLA seluruh divisi + rekapitulasi dalam 1 file PDF/Excel (§8.12) |
| 2026-11-17 | Menu **SLA** di tiap divisi (Operasi, Pemeliharaan, Logistik, PdM, K3L, Project Leader) sesuai format lembar SLA kontrak; pencapaian dihitung dari inputan, Denda bila < 100%, PDF & Excel landscape (§8.12). Draf kriteria/sumber data menunggu revisi user |
| 2026-11-17 | Kata **"Pengusahaan" dihapus** dari semua tampilan, laporan, PDF/Excel & data: Akses 2 memakai nama divisi (Laporan Operasi / Laporan Pemeliharaan / Laporan K3 & KAM, Input Operasi, Formulir Pemeliharaan, dst.); Akses 1 memakai kata **Project** (Laporan Project Operasi, menu "Input Project" bila akun memegang kedua akses). Nama teknis (rute, izin `*.pengusahaan.*`, tipe dokumen `pengusahaan`) tetap |
| 2026-11-12 | Resume Bulanan semua modul **berbasis grafik 3D** (batang, batang bertumpuk + garis, garis 3D, lingkaran, donat, gauge, batang horizontal; `Chart3d`); grafik di depan, tabel hanya lampiran (Excel: grafik di sheet utama, tabel di sheet "Data Tabel") |
| 2026-11-09 | **Resume Bulanan** per modul (grafik lengkap, akumulasi, arah data; PDF & Excel landscape) dan **Beranda Manager UL** yang fokus review & pengesahan (§8.10–8.11) |
| 2026-11-09 | Semua penanda tangan Laporan Project & Pengusahaan (termasuk formulir HAR/K3 & jadwal PdM di dalamnya) dicetak dengan **nama pegawai** dari Data Pegawai (nama terkini bila formulir menyimpan ID pegawai); bila pejabat belum ada → garis kosong, tidak pernah teks jabatan atau nama orang unit lain. "Dibuat Oleh" Pengusahaan Operasi = Staf yang mengajukan |
| 2026-11-06 | Ekspor Excel: Kondisi Abnormal & Gangguan Operasi (khusus, termasuk kronologi & foto eviden) dan tombol Excel generik untuk semua halaman input yang belum punya ekspor (Abnormal & Gangguan HAR, Material & Peralatan, PTW Operasi, Pengusahaan K3/Operasi, Opname, dll.) |
| 2026-11-05 | Akses Cepat di beranda HP dihapus; Material & Peralatan ditambahkan di Input Pemeliharaan; Jam Pembangkit + MO & Standby (total 24 jam); menu Operator Opname BBM, Opname Pelumas, Opname kWh terpisah dengan kolom dari user + master Jenis Tangki & kWh Meter; halaman input HP semua modul tanpa deskripsi, filter unit/periode, dan kartu ringkasan |
| 2026-11-12 | Ekspor Excel & tampilan **Resume Bulanan** diperbaiki menjadi lebar penuh 10 kolom (`A–J`), dilengkapi blok identitas unit, 5 kartu visual KPI + tabel perbandingan KPI (bulan ini, bulan lalu, perubahan %, rata-rata, puncak), tabel Ringkasan Arah Data ber-badge, grafik 3D lengkap & simetris berbingkai (termasuk grafik jam & kapasitas per mesin Operasi serta placeholder 3D saat nilai 0), dan seluruh tabel rincian ber-footer total langsung di sheet `"Resume"` maupun `"Data Tabel"` (§8.11) |
| 2026-11-12 | Halaman **Pengguna** (`/admin/users`) dan **Master Pegawai** (`/admin/employees`) menampilkan badge & filter **Regu Shift (A–D)** serta **Leader Shift**; form tambah/edit Pengguna dilengkapi pengaturan langsung **Regu Shift** & **Leader Shift** yang tersinkronisasi dua arah dengan `employees`, serta perbaikan dropdown pemilihan role/unit/akun pengguna dengan pencarian instan dan *collision flip* otomatis (§7.4–7.5) |
| 2026-12-02 | Audit & penyempurnaan seluruh form **5S5R** & **Patrol Check** beserta fungsi **upload foto eviden** di semua modul (Operasi, Pemeliharaan, K3 & Keamanan, Logistik & Gudang, PdM): (1) kolom **PIC / Pelaksana** pada 5S5R kini otomatis mengikuti bidang, jabatan pegawai, atau nama shift/regu operator (`Operator Shift A/Pagi/Sore/Malam`, `Harmes`, `Operasi`, `Pemeliharaan`) dan menormalisasi nilai lama `"K3L, Operasi Dan Pemeliharaan"`; (2) dukungan upload foto eviden ditambahkan pada Patrol Check Pemeliharaan, Patrol Check & 5S5R Logistik, Checklist 5S5R & Patrol Check PdM, Patroli Keamanan K3, dan Patrol Check Security (desktop & mobile); (3) penyajian foto web melalui rute terautentikasi `/media/public/{path}` (`PublicMediaController`) untuk menghindari *bloat* base64 di JSON Inertia (sementara PDF tetap *embed* base64 offline), disertai kompresi foto otomatis di sisi klien (`image-upload.ts`), pengemasan JSON (`rows_json`/`payload_json`/`items_json`) saat ada unggahan file agar aman dari batas `max_input_vars`, pembersihan file yatim di storage, serta toast error validasi (`showValidationErrors`) |
| 2026-12-02 | Pemastian & penyempurnaan akses lihat hasil **Logsheet Operator** untuk **Koordinator Operasi** (*read-only*), **TL Operasi**, dan **TL Ophar** di desktop maupun handphone: (1) migrasi idempoten menjamin permission `operator.logsheet.view` terpasang tanpa menimpa izin lain; (2) kartu menu **Logsheet Mesin** ditambahkan ke shell mobile `koordinator_operasi`, `tl_operasi`, dan `tl_ophar`; (3) halaman `operator/logsheet` pada mobile kini mendukung filter **Unit** (bila >1 unit), **Mesin**, dan **Tanggal**, tombol **Export PDF/Excel**, info penginput & waktu pembaruan terakhir, serta membuka detail parameter setiap jam yang terisi dalam mode *read-only* bagi role pengawas |
| 2026-12-02 | Perpanjangan batas waktu **absen pulang** (serta jendela pengingat & banner absen pulang pada `PresenceRecorder` dan `AttendanceReminders`) menjadi **5 jam** setelah `jam_selesai` shift (Pagi `08:00–16:00` → s.d. `21:00`, Sore `16:00–24:00` → s.d. `05:00`, Malam `00:00–08:00` → s.d. `13:00` WITA) (§8.1) |
| 2026-12-02 | Perpanjangan batas pengisian **Logsheet Operator** menjadi **1 jam 30 menit (90 menit)** setelah jam pembacaan (`LogsheetController::LOCK_AFTER_MINUTES = 90`, mis. jam `05:00` terkunci pukul `06:30` WITA) (§8.1) |
| 2026-12-02 | Penambahan halaman **Monitoring Logsheet** (`monitoring/logsheet`, layanan `LogsheetMonitoring`) untuk **Koordinator Operasi**, **TL Operasi**, **TL Ophar**, Project Leader, Super Admin, serta peran portal Operasi: menampilkan grafik **3D** (`LinesChart` / `BarsChart` / `Donut` dari `@/components/dashboard/charts`) perbandingan logsheet **per jam vs logsheet sebelumnya**, **tren harian bulan ini vs bulan lalu**, **perbandingan antar mesin**, **distribusi shift**, dan rekap tabel per mesin. **Review & perbaikan (2026-12-02)**: (1) akses dibuka juga untuk **Koordinator & TL Pemeliharaan** sesuai permintaan (kapabilitas `logsheet` = `operator.logsheet.view` atau bidang Pemeliharaan; menu sidebar & menu HP Pemeliharaan), tanpa tautan Logsheet Operator yang tidak bisa mereka buka (`can_open_logsheet`); (2) jam bacaan dari kolom TIME MySQL (`08:00:00`) kini dicocokkan ke slot lembar (`08:00`) — sebelumnya seluruh titik grafik per jam bernilai 0; (3) parameter yang punya bacaan pada mesin (mis. `LOAD` sebelum template Mirrlees memakai `L01_BEBAN`) ikut ditawarkan & dipilih bawaan, sehingga riwayat lama tetap terbanding; (4) angka berkoma desimal dibaca benar; (5) grafik harian memuat tanggal 31 bulan lalu walau bulan ini 30 hari. Tes `MonitoringTest` (14 tes) (§8.10) |
| 2026-12-02 | **Perbaikan seluruh jadwal & isi otomatis 5S5R menjadi 1 kali 1 hari di Shift Pagi sesuai Jadwal Shift** (Operasi, Pemeliharaan/HAR, K3, PdM, dan Logistik & Gudang): (1) `ShiftScheduleLookup::morningShiftDays()` hanya mengambil hari kerja **Shift Pagi (`P`, `hitung_hadir = true`)** per pegawai, regu (1 regu Shift Pagi per hari via `dominantRegu`), dan jadwal Non-Shift; (2) **Jadwal 5S5R Operasi** (`operasi/jadwal/program-5s-5r`, tombol **Isi Otomatis (Shift Pagi)**) kini mengisi `RENCANA` & `TARGET` hanya untuk hari Shift Pagi (menghapus rencana lama Shift Sore/Malam saat diperbarui ulang, sambil menjaga `REALISASI` & baris custom); (3) tombol **Isi Otomatis (Shift Pagi)** ditambahkan ke **Jadwal 5S5R PdM** (`pdm/jadwal/program-5s-5r/auto-fill`) dan **Jadwal 5S5R Logistik & Gudang** (`logistik/jadwal/5s5r/auto-fill`) yang mengisi rencana sesuai Jadwal Shift/Non Shift tanpa menghapus realisasi maupun eviden; (4) **Program 5S 5R Input** Operasi & Pemeliharaan/HAR (`OperasiProgram5s5r::plannedSlots`, `HarProgram5s5r::plannedSlots`) diubah dari `daysInMonth × 3` menjadi **`daysInMonth` (1×/hari di Shift Pagi)**, halaman input bawaan membuka `Shift Pagi` (`0/1` per hari, penanda `Jadwal Rutin · 1×/hari` & `Opsional` pada Sore/Malam tanpa menghapus riwayat lama), sehingga **Rekap 5S5R K3 (`K3DivisionFeed`)** dan **Laporan K3** menghitung rencana 1×/hari; (5) butir bawaan `5S 5R` pada **Jadwal Kegiatan** Operasi, HAR, K3, PdM, dan Logistik dipindahkan dari `II. Mingguan` ke `I. Harian` (§8.2, §8.4, §8.6, §8.8, §8.9) |
| 2026-12-02 | **Sinkronisasi otomatis penanda realisasi pada seluruh Jadwal** (Operasi, Pemeliharaan/HAR, K3 & Keamanan, PdM, dan Logistik & Gudang) melalui layanan terpusat `JadwalRealisasiSync`: ketika pelaksanaan lapangan (5S5R, FLM, Meeting Shift/Daily Meeting, Patrol Check HAR/K3, Inventarisasi Material & Peralatan, Inspeksi APAR/Hydrant/Fire Alarm/Air Limbah/K3, Checklist 5S5R PdM, dan Inspeksi 5S5R/Patrol Check Logistik) sudah diinputkan, sel jadwal otomatis menampilkan tanda **`✓` hijau** (serta terhitung pada kolom Realisasi, `% Kinerja`, PDF, dan Laporan Project) sambil tetap menjaga centang manual (`*_manual`) terpisah saat disimpan (§8.2, §8.4, §8.6, §8.8, §8.9) |

| 2026-12-02 | **Template Patrol Check Pemeliharaan** terpisah dari template Operasi (Master Data, `har_patrol_check_templates`, `machines.har_patrol_check_template_id`): PLTD Poasia memakai form **18 uraian pemeriksaan harian mesin** (N/T, kolom *URAIAN PEMERIKSAAN*), PLTD Poasia Containerized & unit lain tetap format bawaan 5 sistem / 29 peralatan; bulan yang sudah tersimpan tetap memakai format lamanya (tampil, edit, PDF, Laporan Pemeliharaan). Perbaikan ikutan: `machines.har_patrol_check_template_id` masuk `Fillable`. Tes `Har\PatrolCheckTemplateTest` (§8.4) |
| 2026-12-02 | **Laporan Pemeriksaan P0 - P5 / Job Card Pemeliharaan** di Input Pemeliharaan (`har/input/p0-p5`, `har_inspeksi_p0p5s`): N/T per item hanya pada tanggal Jadwal P0 - P5, sinkron dua arah dengan **Realisasi** jadwal, tugas & pengingat otomatis ke akun Pemeliharaan unit (mode katalog baru `assign_permissions`), PDF format Job Card (logo PLN NP & MKP, pelaksana dari data pegawai, TTD QR Koordinator Pemeliharaan / Project Leader / TL Pemeliharaan, verifikasi `jc…`), ikut Laporan Pemeliharaan, layout HP entry-flow. Tes `Har\InspeksiP0P5Test` (§8.4) |

| 2026-12-03 | **Logistik & Gudang**: Isi Otomatis **Senin & Jumat** (Shift Pagi) untuk Jadwal 5S5R, Piket Patrol Check & Piket On Call; Jadwal Shift Operator diisi lewat panel kode seperti Jadwal FLM + **Isi Otomatis (Pagi)** (hari libur = OF); tugas/pengingat jadwal tanpa pegawai terpilih ke akun Logistik unit; **keterangan wajib untuk Tidak Normal** di Patrol Checklist (`day_notes`, desktop, HP, PDF); layout HP Patrol Checklist, Inventaris Lainnya & Inspeksi 5S5R disamakan dengan input operator. Tes `Logistik\JadwalSheetTest`, `Notifications\CrossModuleScheduleNotificationsTest` (§8.8) |
| 2026-12-03 | **PdM**: Jadwal Piket Patrol Check PdM KIT memakai personil pemeliharaan dari Data Pegawai (Harmes/Harlist otomatis per kelompok, picker nama) dan personil bebas dirolling HARMES ⇄ HARLIS; layout HP **Patrol Check PdM** seperti Patrol Check operator (Normal/Tidak Normal, Semua Normal, keterangan muncul saat Tidak Normal). Tes `Pdm\JadwalPiketPatrolCheckTest` (§8.9) |
| 2026-12-03 | **Formulir teknis Pemeliharaan → modul PdM (fase 1)**: 13 formulir (Prelube Test … Tegangan Baterai) dipindahkan dari Formulir Pemeliharaan (Akses 2 HAR) ke **PdM → Formulir**: controller `App\Http\Controllers\Pdm\Formulir\*` (`PdmFormulirController`, hub `FormulirHubController`), rute/URL `pdm.formulir.*` (`/pdm/formulir/{formulir}`; URL lama di-redirect), halaman `pdm/formulir/*`, menu sidebar & HP PdM; akses memakai izin `pdm.input.view/write` (+ `pdm.laporan.view` untuk PDF). Data & tabel lama tetap. Tes `Pdm\PdmFormulirTest`, `Har\HarFormulirPengusahaanTest`, `Operator\FieldRoleTest` (§8.5, §8.9) |
| 2026-12-03 | **Penyempurnaan fitur Download & Gabung Logsheet Operator per hari (seluruh mesin) & per periode** bagi **Koordinator Operasi, TL Operasi, TL Ophar, Project Leader (`project_leader_operasi`), Super Admin**, serta seluruh peran dengan izin `operator.logsheet.view`: (1) tombol **Export PDF / Export Excel** di desktop dan HP membuka dialog `LogsheetExportDialog` dengan 4 preset cepat (*Lembar Aktif*, *1 Hari · Semua Mesin*, *Periode 7 Hari*, *1 Bulan Penuh*), pilihan cakupan mesin (*Semua Mesin*, *Mesin Aktif*, *Pilih Mesin*), cakupan lembar form mesin (*Semua Lembar / Gabung* vs *Lembar Aktif*), periode (*1 Hari*, *Rentang Tanggal* maks. 31 hari, atau *Bulanan*), filter hanya lembar terisi / berstatus mesin non-OPS, serta halaman/sheet **Rekapitulasi** otomatis; (2) layanan `LogsheetExportBuilder` merender PDF gabungan (DomPDF bertahap + penggabung FPDI `MergedReportPdf` lengkap footer & nomor halaman) via `/operator/logsheet/pdf`, menyediakan endpoint JSON `/operator/logsheet/export-data` untuk membuat file Excel multi-sheet (`downloadMergedLogsheetWorkbook`) yang tetap menghormati batasan unit, serta migrasi idempoten menjamin izin `operator.logsheet.view` terpasang untuk `project_leader_operasi`. Tes `Operator\LogsheetExportTest` (§8.1) |
| 2026-12-03 | **Penggantian seluruh input foto berbasis URL di modul K3 menjadi upload foto langsung (`K3PhotoField`) & perbaikan akses media**: (1) **Inspeksi Hydrant** (`k3/input/hydrant`, `k3.input.hydrant.upload`) dan **Daftar Inventaris APD** (`k3/input/apd-inventory`, `k3.input.apd-inventory.upload`) kini mengunggah foto langsung (desktop & HP, kompresi otomatis di browser, pratinjau/ganti/hapus) menggantikan input teks URL; (2) daftar awalan terizinkan `PublicMediaController::ALLOWED_PREFIXES` dilengkapi dengan `k3/cctv/`, `k3/fire-alarm/`, `k3/hydrant/`, dan `k3/apd-inventory/` sehingga seluruh foto unggahan K3 (termasuk Daftar CCTV dan Inspeksi Fire Alarm) tampil lancar tanpa galat 403. Tes `K3\K3PhotoUploadTest` (§8.6) |
| 2026-12-03 | **Layout HP Input K3 & Keamanan** disamakan dengan input HP Operasi: tombol PDF disembunyikan di HP, bar Tambah/Simpan(Tersimpan) seragam (Fasilitas Darurat, Inventaris APD, Patroli), daftar kosong Kecelakaan & Kondisi K3 tanpa kartu kosong, label form Inspeksi + detail tim dilipat, subjudul APAR, Kesiapan APD tanpa Cetak, kartu Air Limbah standar. Hanya cabang HP; desktop tetap (§8.6) |
| 2026-12-03 | **K3**: tombol PDF dihapus dari bar HP Jadwal K3; **foto CCTV (terpasang/tampilan) diunggah** (bukan link) dan **eviden foto Inspeksi Fire Alarm** ditambahkan (kolom `foto_eviden`, rute upload per input, komponen `K3PhotoField`, tipe field `custom` di `MobileRowEditor`). Tes `K3\K3PhotoUploadTest` (§8.6) |
| 2026-12-04 | **Tampilan kotak nama item pada form input HP** (tidak lagi terpotong `...` hanya di bilah judul atas): (1) komponen `MobileRowFields` (`case 'display'`) diperjelas dengan bingkai, pembungkusan multi-baris (`whitespace-normal break-words`), dan callback `display(row, index)` serta judul kartu accordion melebar penuh saat dibuka; (2) kotak identitas penuh ditambahkan di bagian atas kartu isian HP untuk **Kesiapan Fasilitas Darurat K3** (`equipment_name`), **Inspeksi Checklist K3** (`item_ref`), **Inspeksi APAR/APAB K3** (`label`), **Laporan Apel Satuan Keamanan** (`Hari / Tanggal`), **Material & Peralatan mode pengecekan lapangan** (`nama_item`), **Form Input PdM** (kolom `readonly` tampil di kotak atas via `PdmFormInputPage`), dan **Formulir Pengujian PdM** (label baris `Silinder` / `Sel` / `Titik` / `Mode · Item`) (§8.6, §8.9) |
| 2026-12-04 | **Input desktop seperti Excel & aksi Hapus**: seluruh tabel input K3 desktop memiliki aksi Hapus (Kesiapan Fasilitas Darurat — kolom fleksibel agar Aksi terlihat; Patroli — Aksi dibekukan di kiri); Program 5S5R HAR & Operasi: Hapus per program & per shift tersimpan; Tambah di Jadwal K3 (Instruksi Kerja, Patrol Check, Pekerjaan Rutin, Pembuatan IK, On Call) menambah baris inline di desktop (helper `lib/inline-rows.ts` `rowsReadyToSave`), On Call memakai dropdown kode shift per sel; dialog hanya di HP. Perbaikan sisa kode AI sebelumnya (dialog desktop Air Limbah, tipe `Slot` 5S5R). Tes `K3\*`, `Jadwal\*`, `Har\Program5s5rInputTest`, `Operasi\*Program5s5r*` (§8.6) |
| 2026-12-04 | **Laporan per bidang per UL**: Laporan Operasi, Laporan Pemeliharaan & Laporan K3 & KAM dibangun per UL — seluruh unit aktif UL digabung tanpa sekat per unit (mesin unit induk lalu unit berikutnya, atas nama UL), record per unit (pembacaan, item formulir) digabung lewat `UlReportScope` (`run()` memperluas `unit_id = induk` ke seluruh unit UL hanya selama dokumen dibangun; `first()` menggabungkan record per unit); dokumen/workflow disimpan di unit induk UL (`ResolvesUlReport`), BODY_VERSION naik. Menu Laporan Operasi/Pemeliharaan/K3 memfilter **UL**; Laporan Project & Resume tetap per unit (pilih unit di kartu Laporan Project). Tes `Reports\LaporanBidangPerUlTest` (§9.1) |
| 2026-12-04 | **Absensi: izin lokasi diminta ulang otomatis**: pesan mati "Izin lokasi ditolak" diganti — hook `useGeolocation` meminta lokasi saat halaman Absensi dibuka, memantau perubahan izin (`navigator.permissions`), membaca ulang saat pengguna kembali ke halaman/tab, dan mencoba ulang otomatis saat GPS timeout; komponen `GeoPermissionHelp` menampilkan tombol **Minta Izin Lokasi** serta langkah mengizinkan lokasi (izin situs diblokir vs Lokasi/GPS HP mati). Catatan: browser tidak mengizinkan situs memunculkan ulang dialog izin yang sudah diblokir — pengguna mengizinkan sekali lewat ikon gembok, lalu lokasi terbaca otomatis. Tes `Operator\PresensiTest` (§8) | **Revisi (permintaan user)**: panduan langkah diganti — izin yang sudah diblokir dimunculkan kembali lewat tombol lokasi bawaan browser `<geolocation>` (Chrome 144+; browser lama mendapat tombol Izinkan Lokasi + satu baris petunjuk), dialog yang hanya ditutup (`dismissed`) / GPS mati diminta ulang otomatis pada ketukan berikutnya di halaman; perangkat yang sudah mengizinkan lokasi tidak terpengaruh |
| 2026-12-04 | **Perbaikan error 500 Jadwal Logistik (Patrol Check / Inspeksi 5S5R)**: variabel `$embedEvidence` tidak ikut ke closure baris di `Logistik\JadwalSheetController::rows()` sehingga halaman jadwal yang memiliki foto bukti gagal dibuka; kini diteruskan. Tes `PatrolAnd5s5rMediaTest` |
| 2026-12-05 | **Revisi K3 — menu dihapus**: On Call, Jadwal Instruksi Kerja K3L, Time Frame (Jadwal K3), Jadwal Kegiatan Rutin, Patrol Check Fire Fighting, Daftar Inventaris APD dan Monitoring K3 dihapus dari menu & halaman (URL lama dialihkan ke hub, data & model tetap); bagian Laporan K3 terkait (poin 1, 3, 22, 24, 27) dihapus dan penomoran berurutan ulang; `ScheduleCatalog`, `ScheduleTaskTracker`, `InputCatalog` tidak lagi memuatnya. Pembuatan IK, Dokumen IK dan Time Frame Pengusahaan tetap. Jadwal Inspeksi Checklist & APAR ditunda (user). Tes `K3\TimeFrameInputTest` (dialihkan), `K3\LaporanDocumentTest`, `K3\ReportBuilderTest`, `Notifications\*` (§8.6) |
| 2026-12-05 | **K3 Inspeksi APAR & Kesiapan Fasilitas Darurat**: kolom **Jenis APAR** (disimpan ke master); **Hapus** mengeluarkan item dari daftar — konfirmasi, master dinonaktifkan (`is_active = false`), data periode berjalan dihapus, riwayat tetap (desktop & HP). Tes `K3\AparCheckInputTest`, `K3\EmergencyInputTest` (§8.6) |
| 2026-12-05 | **K3 Pemeriksaan Emergency Facility otomatis** (`K3EmergencyFacilityAuto`) dari Inspeksi APAR/master APAR per jenis, Inspeksi Hydrant, Inspeksi Fire Alarm dan Kesiapan Fasilitas Darurat; tombol **Tarik Data Otomatis** untuk bulan tersimpan; **Lampiran K3** otomatis berisi foto eviden bulan itu (`K3EvidencePhotos`) di halaman & Laporan K3; **Kondisi K3**: kategori Near Miss/Safety Suggestion/Accident/Positive Action dan kolom Tanggal (date picker; teks periode lama tetap). Tes `K3\EmergencyFacilityAutoTest`, `K3\AttachmentInputTest`, `K3\K3KondisiK3Test` (§8.6) |
| 2026-12-05 | **Operasi**: (1) Monitoring Patrol Check membaca input Patrol Check Mesin format Bulanan (tanda N/T) + tabel **Hasil Input Patrol Check Mesin** per mesin, realisasi Jadwal Patrol Check regu terisi dari tanda N/T tanpa shift; (2) **Commissioning Test** (1 rencana/mesin/bulan) dan **Performance Test** (1×/bulan) menjadi 12 kolom bulan — kunci `"1".."12"`, data minggu lama dibaca sebagai bulannya (`HasMonthlyLoadPlan`), satu beban per bulan (100% > 75% > 50%), PDF/Excel/HP/Laporan Operasi/Resume/pengingat (match `month`) mengikuti. Tes `Monitoring\MonitoringTest`, `Operasi\JadwalCommissioningTestTest`, `Operasi\JadwalPerformanceTestTest`, `Operasi\ResumeStatistikDataTest` (§8.2) |
| 2026-12-05 | **K3 — Master K3 dihapus, input bergaya Excel**: menu & halaman Master K3 & Keamanan dihapus (`/k3/master/*` → hub Input K3, `K3\MasterController` & halaman dihapus, data tetap). Daftar APAR, fasilitas darurat, item checklist inspeksi dan lokasi patroli dikelola langsung di tabel input masing-masing (komponen `K3InputSheet`: edit per sel, paste Excel, Tambah, hapus tanpa konfirmasi, sekali Simpan); baris baru membuat item, edit nama tersimpan, hapus = nonaktif + data periode berjalan dihapus, riwayat tetap. Laporan Kecelakaan memakai tabel yang sama; Hapus di HP tanpa konfirmasi untuk seluruh input K3 (`MobileRowEditor.confirmRemove`). Tes `K3\AparCheckInputTest`, `K3\EmergencyInputTest`, `K3\InspectionInputTest`, `K3\PatrolInputTest`, `K3\K3MasterCrudTest` (§8.6) |
| 2026-12-05 | **K3 — Jadwal Kegiatan Harian, Mingguan, Bulanan & Non Rutin K3L KIT dikembalikan** (permintaan user): halaman, route `k3.jadwal.kegiatan-rutin.*`, PDF, kartu hub Jadwal K3, menu HP, pengingat `ScheduleCatalog` dan Monitoring Kelengkapan. Jadwal Pekerjaan Rutin K3L & Lingkungan 11 KIT tetap ada (tidak pernah dihapus). Tes `JadwalKegiatanDivisiTest`, `K3\TimeFrameInputTest` (§8.6) |
| 2026-12-05 | **K3 — Jadwal Pekerjaan Rutin K3L & Lingkungan 11 KIT dihapus** (permintaan user; sudah tercakup Jadwal Kegiatan Harian/Mingguan/Bulanan/Non Rutin): `PekerjaanRutinController`, halaman & PDF dihapus, `/k3/jadwal/pekerjaan-rutin` → hub Jadwal K3, kartu hub & menu HP, pengingat `ScheduleCatalog`/`ScheduleTaskTracker` dan `InputCatalog` tidak lagi memuatnya; data tetap, daftar default pindah ke `K3PekerjaanRutin::DEFAULT_URAIAN` untuk Laporan K3. Tes `K3\TimeFrameInputTest`, `Jadwal\JadwalRealisasiAutoSyncTest`, `Notifications\CrossModuleScheduleNotificationsTest` (§8.6) |
| 2026-12-05 | **FLM dari Operator (Pemeliharaan) — tampilan desktop disamakan dengan Monitoring FLM Operasi**: kop (logo PLN NP & MKP, judul, status filter), tabel `excel-sheet` header biru (#9dd9f3) bergaris, kolom No, Mesin/Peralatan, Tanggal, Masalah Awal, **Tindakan** per kondisi awal (centang; label `OperasiFlmMonitoring::KONDISI_AWAL` dikirim sebagai `options.kondisi_awal`), Dilaporkan (Nama/Shift), Status, Kondisi Akhir/Ditutup, Eviden (thumbnail foto awal) dan Aksi Close. Tampilan HP, filter dan alur Close tidak berubah. Tes `Har\FlmOperasiTest` |
| 2026-12-05 | **Kondisi Abnormal & Gangguan — paginasi tabel desktop**: bulan dengan banyak laporan tidak lagi tampil sekaligus; 25 baris/halaman (pilihan 10/25/50/100), info "Menampilkan x–y dari N", navigasi halaman di atas & bawah tabel. Simpan tetap mengirim seluruh baris; Tambah Baris membuka halaman terakhir; error validasi membuka halaman baris yang salah. Tes `Operasi\KondisiAbnormalInputTest` |
| 2026-12-05 | **Laporan P0 - P5 (Input Pemeliharaan) — tabel bergaya Excel**: garis hitam, header kuning, kolom tanggal libur merah, sel N/T/jam/catatan tanpa bingkai input (fokus kuning) seperti tabel input lain; fungsi klik N → T → kosong, Semua N, Hapus per tanggal tidak berubah |
| 2026-12-05 | **Logsheet Operator — tombol "Buka Akses Koreksi" untuk jam yang telat/terkunci**: Koordinator Operasi kini memegang `operator.logsheet.correct` (bersama Super Admin, TL Operasi, TL Ophar, Project Leader; migrasi `grant_operator_logsheet_correct_to_koordinator_operasi`, tanpa reset Role & Akses). Jam yang lewat 1 jam 30 menit tetap tampil terkunci bagi semua akun (`locked_slots` = `pastSlots`); akun koreksi melihat bar "N jam sudah terkunci" + tombol **Buka Akses Koreksi** / **Kunci Kembali** (desktop & HP). Operator biasa tetap ditolak server. Tes `Operator\LogsheetTest`, `Operator\LogsheetMachineStatusTest` (§8.1) |
| 2026-12-05 | **Program 5S 5R Pemeliharaan — tanpa pilihan shift (non-shift)**: input HP & desktop tidak lagi menampilkan pilihan Shift Pagi/Sore/Malam maupun label shift (pilihan shift hanya di Operasi/Operator); server hanya mengirim satu slot per hari (`HarProgram5s5r::DAILY_SHIFT`, `days(dailyOnly)`), `?shift=` diabaikan; data lama Sore/Malam tidak dihapus dan tetap tercetak di PDF berlabel shift-nya; PDF kini "Pelaksanaan Per Hari" dan kolom "Tanggal". PdM & Logistik sudah tanpa shift, K3 tanpa input 5S5R. Tes `Har\Program5s5rInputTest` (§8.4) |
| 2026-12-05 | **Rekap 5S5R Seluruh Divisi (K3) — lembar per divisi**: tab Ringkasan / Operasi / Pemeliharaan / PdM / Logistik & Gudang; tab divisi menampilkan lembar 5S5R divisi itu sama seperti halaman 5S5R-nya (dirender dari PDF view masing-masing — Operasi `Program5s5rInputController`, HAR `Program5s5rController`, PdM `checklist-5s5r`, Logistik `inspeksi-5s5r` — via `ScopedHtmlFragment`, baca-saja; tabel tetap utuh di HP). Ringkasan tidak berubah. Tes `K3\K3DivisionFeedTest` (§8.6) |
| 2026-12-05 | **FLM dari Operator — foto eviden 404 diperbaiki**: URL foto FLM (Pemeliharaan & Monitoring FLM Operasi) kini lewat rute terautentikasi `/media/public/…` (`PublicMediaController`, prefiks `operasi-flm/` ditambahkan) alih-alih tautan `/storage` berbasis `APP_URL` yang 404 di server; file yang hilang tidak lagi menampilkan gambar rusak. Tes `Har\FlmOperasiTest` |
| 2026-12-07 | **K3 — Perbaikan layout tabel desktop Rekap 5S5R & penambahan Input Program 5S 5R K3 & Keamanan**: (1) memperbaiki tabel lembar divisi pada `/k3/input/rekap-5s5r?divisi=…` yang berantakan di desktop akibat bentrok `.grid { display: grid; }` Tailwind v4 dengan `<table class="grid">` pada fragmen PDF (menambahkan reset `display: table / table-row / table-cell` di `ScopedHtmlFragment::scopeCss()`, CSS `table.grid` view PDF, dan penyempurnaan skala font/logo `.k3-rekap-sheet` pada `k3/input/rekap-5s5r/index.tsx`); (2) menambahkan fitur input **Program 5S 5R K3 & Keamanan** (`/k3/input/program-5s5r`, non-shift 1×/hari, tabel `k3_program_5s5r_items` & `k3_program_5s5r_evidences`, foto eviden di `k3-5s5r/` via `PublicMediaController`, PDF A4 landscape & Excel, desktop & HP) yang otomatis masuk ke **Rekap 5S5R Seluruh Divisi** (kini 5 divisi: Operasi, Pemeliharaan, K3 & Keamanan, PdM, Logistik & Gudang), **Laporan K3 (`#sec-5-17`)**, **Lampiran K3 (`K3EvidencePhotos`)**, sinkronisasi realisasi **Jadwal Kegiatan Rutin (`JadwalRealisasiSync`)**, dan **Monitoring Kelengkapan (`InputCatalog`)**. Tes `K3\Program5s5rInputTest`, `K3\K3DivisionFeedTest` (§8.6) |
| 2026-12-07 | **Kompatibilitas browser (Safari iOS, Firefox, Edge, Samsung Internet)**: di browser selain Chrome versi terbaru aplikasi hanya tampil layar hitam/putih karena JavaScript berhenti (Vite 8 default menargetkan Safari 16.4+/Chrome 111+, Inertia v3 memakai *class static block* dan `Array.prototype.toSorted`). Kini `vite.config.ts` `build.target` = es2020 / Chrome 100 / Edge 100 / Firefox 100 / Safari & iOS 15 sehingga sintaks diturunkan, dan `resources/js/lib/polyfills.ts` (diimpor pertama di `app.tsx`) menambahkan `at`, `findLast(Index)`, `toSorted`, `toReversed`, `toSpliced`, `with`, `Object.hasOwn` hanya bila browser belum punya. Browser modern tidak terpengaruh. Minimum: iOS/Safari 15.4+, Firefox/Edge/Chrome 100+. Perlu `npm run build` & deploy (§7) |
| 2026-12-08 | **Laporan Project Operasi (`laporan-operasi-bulanan`)**: menghapus poin duplikat **10. Pembuatan Data Teknis** (`#sec-4-10`) dari Daftar Isi & isi laporan (`BODY_VERSION = 12`) karena datanya sudah tercetak penuh pada **Jadwal Pembuatan Data Teknis KIT (`#sec-4-7`)**; nomor judul bagian setelah poin 9 dirapikan berurutan |
| 2026-12-08 | **Laporan Project Operasi — integrasi penuh Jadwal Shift Operator (`#sec-4-1`, `BODY_VERSION = 13`)**: `AbsensiDocumentBuilder` kini membaca seluruh jadwal unit pada bulan berjalan (menyamakan lookup dengan `Operator → AbsensiController::index()`, mempertahankan operator yang punya entri jadwal meski regu/status berubah); `OperasiReportSections::shiftOperator()` menyertakan roster **Kerja Shift** maupun **Non Shift** tanpa menyembunyikan pegawai aktif; partial `operasi/laporan/partials/jadwal-shift-section.blade.php` menampilkan tabel berwarna kode shift (`P/S/M/OFF/C/SKT/I/A`), rekap per kode, tanda kehadiran nyata, dan `% Hadir`; serta `Operasi\LaporanDocumentController` me-live-refresh `#sec-4-1` secara otomatis pada dokumen tersimpan baik saat pratinjau maupun ekspor PDF. Tes `Operasi\LaporanDocumentStructureTest` (§8.2) |
| 2026-12-08 | **Laporan Project Operasi — susunan lebih profesional & halaman ringan (`BODY_VERSION = 14`)**: (1) poin **Laporan Unsafe Action & Unsafe Condition** (`#sec-4-13`) dihapus dari Daftar Isi & isi (data tetap di K3); penomoran poin sesudahnya dirapikan (11 Patrol Check, 12 Laporan 5S5R, 13 Kondisi Abnormal, 14 Input Data Aplikasi, …); (2) **Patrol Check** & **5S5R** yang diinput harian kini dicetak sebagai **rekap bulanan** (`OperasiDailyRecaps`, partial `patrol-check-section` & `program-5s5r-section`) — form harian lengkap per mesin & lembar harian 5S5R beserta foto eviden menjadi **VI. Lampiran yang hanya digabung saat Unduh PDF** (`OperasiReportTables::lampiran()`, nomor halamannya terisi di Daftar Isi; tanda `-` bila bulan itu tidak ada); (3) halaman laporan lebih ringan: lembar harian berfoto tidak lagi dimuat di editor/pratinjau, dokumen tersimpan tidak lagi menyimpan foto base64, simpan Patrol Check/5S5R tidak lagi membangun ulang seluruh laporan, data bagian yang tidak dicetak (unsafe, dll.) tidak lagi diquery; (4) **scroll halaman dokumen (semua modul)** lebih mulus: lembar yang sudah dibangun tidak dibongkar ulang, lembar di luar layar dilewati render-nya (`content-visibility`), lembar berikutnya disiapkan saat browser senggang, gambar didekode async, toolbar tanpa efek blur (`components/document/document-read-view.tsx`); (5) **PDF laporan di-cache**: hasil dompdf (±16–25 detik) disimpan dengan kunci hash HTML+CSS final (`Cache::store('file')`, 2 hari) sehingga Pratinjau/Unduh PDF berikutnya ±1 detik selama isi tidak berubah — perubahan data apa pun otomatis membuat PDF baru; lampiran upload tetap digabung segar. Tes `Operasi\LaporanDocumentStructureTest`, `Operasi\PatrolCheckMesinTest` (§9.1) |
| 2026-12-08 | **Lanjutan perbaikan PDF putih di production — akar masalah ditemukan**: server production menjalankan PCRE **tanpa JIT** sehingga `pcre.backtrack_limit` berlaku; regex logo di `EmbedsReportLogo::embedAssets` (`src=…[^"']*logo/…`) menyisir setiap `src="data:image…"` foto ±3–4 MB → *Backtrack limit exhausted* → `null` → `(string) null` mengosongkan seluruh isi laporan → 1 halaman putih (lokal memakai JIT sehingga tidak terjadi). Perbaikan: (1) regex aset melewati `src="data:…"` (`(?!data:)`); (2) `App\Support\SafeRegex` menggantikan semua `(string) preg_replace*` di jalur PDF (embedAssets, tanda tangan `ReportWorkflowService::refreshSignatureBlocks`, `withCurrentSignatures`, `replaceSection41`, `OperasiDailyRecaps::replaceSection`, `withPdfLampiran`, `OrientationPdfMerger`) — bila regex gagal, HTML dipertahankan & dicatat di log; (3) Laporan Operasi memindahkan foto besar dokumen tersimpan ke file sementara **sebelum** seluruh pemrosesan (pemindahan tanpa regex, nama file dari isi, folder per-render dihapus setelahnya); (4) cache PDF kunci `v3`, tidak meng-cache bila halaman < jumlah bagian dokumen tersimpan. Tes `Reports\LargeReportHtmlTest` (JIT dimatikan), `Reports\OrientationPdfMergerTest`, `Operasi\LaporanDocumentStructureTest` (§9.1) |
| 2026-12-08 | **Perbaikan Pratinjau/Unduh PDF laporan putih di production & halaman dokumen dibuka di Pratinjau PDF**: (1) penyebab: dokumen tersimpan Laporan Project Operasi Desember 2026 menyimpan 3 foto base64 ±3–4 MB sehingga HTML PDF ±16 MB; parser HTML (libxml) server production menolaknya → tidak ada bagian terbaca → dompdf mencetak 1 halaman kosong (dan hasilnya ikut ter-cache). Perbaikan: `OrientationPdfMerger::renderSections` (dipakai Laporan Operasi, Pemeliharaan, K3, Logistik, PdM, Pengusahaan & Laporan UL) kini memindahkan gambar inline besar (≥ ±110 KB) ke file sementara `storage/app/pdf-tmp` yang diperkecil maks. 1600 px (dihapus setelah render) — HTML 16,7 MB → 0,9 MB; `groupSections` memakai `LIBXML_PARSEHUGE`; (2) cache PDF Laporan Operasi memakai kunci baru `v2` (PDF kosong lama tidak dipakai lagi) dan hasil render dengan jumlah halaman < jumlah bagian **tidak di-cache** (dicatat di log); (3) halaman dokumen laporan (semua modul, `components/document/document-editor.tsx`) kini **langsung membuka tab Pratinjau PDF**; tampilan baca/editor Teks & Excel baru dirender saat tabnya dipilih. Tes `Reports\OrientationPdfMergerTest` (+2), `Operasi\LaporanDocumentStructureTest` (+2) (§9.1) |
| 2026-12-08 | **Formulir PdM (13 formulir teknis) — Data Mesin bisa diedit per formulir & akses dari Pemeliharaan**: (1) `PdmFormulirController::applyMachineIdentity` (dan override `LubeQualityController`) kini hanya mengisi field Data Mesin yang **kosong** dari Master Mesin; nilai yang diubah di formulir tersimpan di record formulir (`har_*`) dan tidak lagi ditimpa master saat dibuka/disimpan/PDF, Master Mesin tidak pernah diubah; (2) HP: field Data Mesin selalu tampil & bisa diedit, dengan keterangan "perubahan hanya tersimpan di formulir ini" (desktop & HP); (3) akses Pemeliharaan: `canView/canWrite` menerima `har.input.*`, `har.pengusahaan.*` dan `har.lapangan.{formulir}` (Harmes/Harlist), hub `FormulirHubController::canOpen`; menu sidebar Pemeliharaan **Formulir PdM** & HP grup Formulir Pemeliharaan (`harPdmFormulirMenus`). Tanpa migrasi. Tes `Pdm\PdmFormulirTest` (+5 tes), `Operator\FieldRoleTest`, `Har\HarFormulirPengusahaanTest` (§8.5, §8.9) |
| 2026-12-08 | **Pemeliharaan — akses Input Pemeliharaan (Rencana & Realisasi, Laporan Kegiatan Pemeliharaan, Input Logistik) dibuka untuk Harmes, Harlist & Koordinator Pemeliharaan**: ditambahkan izin per-halaman `har.lapangan.laporan_kegiatan` dan `har.lapangan.input_logistik` (melengkapi `har.lapangan.schedule`) pada `PermissionName` (`PemeliharaanLapangan`, `harPengusahaanInputs()`), `RoleName::KoordinatorPemeliharaan`/`Harmes`/`Harlist`, dan migrasi `2026_12_08_120000_grant_har_pengusahaan_inputs_to_har_field_and_koordinator` tanpa membuka `har.pengusahaan.*` (Laporan Pemeliharaan Pengusahaan, Formulir Pemeliharaan Pengusahaan, serta batasan Project Leader tetap tertutup); `PengusahaanController`, `Har\LaporanKegiatanController`, `Har\InputLogistikController`, `pengusahaan-menus.ts`, serta menu HP `pemeliharaan.ts` & `har-project.ts` diperbarui. Tes `Har\ScheduleInputTest`, `Har\LaporanKegiatanTest`, `Har\InputLogistikTest`, `AksesPengusahaanTest`, `Operator\FieldRoleTest` (§8.4) |
| 2026-12-08 | **Pemeliharaan — akses Laporan Kegiatan Pemeliharaan dibuka juga untuk Koordinator PdM**: `RoleName::KoordinatorPdm` & migrasi `2026_12_08_121000_grant_har_laporan_kegiatan_to_koordinator_pdm` memberikan `har.lapangan.laporan_kegiatan` serta menu HP `pdm.ts` (dan kartu pada hub **Input PdM** `pdm/input/index.tsx` bagi Super Admin & role berizin) agar tim PdM maupun Super Admin dapat menginput dan melihat data bersama di `/har/pengusahaan/laporan-kegiatan` untuk disatukan di Laporan Pemeliharaan, sementara Rencana & Realisasi, Input Logistik, Formulir & Laporan Pemeliharaan Pengusahaan tetap tertutup untuk PdM. Tes `Har\LaporanKegiatanTest`, `Har\ScheduleInputTest`, `Har\InputLogistikTest`, `AksesPengusahaanTest` (§8.4, §8.9) |
| 2026-12-08 | **Pemeliharaan — penyempurnaan layout HP & dropdown Mesin Laporan Kegiatan Pemeliharaan (`pengusahaan/har/laporan-kegiatan/index.tsx`)**: pada tampilan HP (`compact`), header judul/deskripsi berlebih dan banner teks dihilangkan, filter periode dirapikan, dibuka dengan **2 pilihan tombol** (**Pemeliharaan Mesin** vs **Pemeliharaan Listrik & Kontrol**) sebelum daftar kartu kegiatan (`MobileEntryCard`) dan form layar penuh (`MobileFormScreen`), serta pilihan **Mesin** di form HP & tabel desktop diubah menjadi **dropdown `<select>`** berisi mesin aktif unit terkait (`machines` + `UMUM`) (§8.4) |
| 2026-12-08 | **Laporan Pemeliharaan (`har/laporan/pengusahaan`, per UL, `BODY_VERSION = 10`) — integrasi penuh Formulir PdM, Formulir Pemeliharaan, serta seluruh Jadwal & Input PdM**: (1) `HarDocumentBuilder::buildPengusahaan()` menyatukan 13 Formulir Teknis PdM (seluruh entri tersimpan bulan berjalan lintas unit dalam satu UL via `HarReportBuilder::buildFormulirSections()`, atau 1 lembar kosong untuk formulir yang belum diisi), Formulir Pemeliharaan (Daily Meeting, Logbook Mutasi Harian, LH-05), serta seluruh Jadwal PdM (4 jadwal) dan Input PdM (11 form input + `PdmInstruksiKerja` tersimpan via `PdmDocumentBuilder::embeddableParts()`); (2) pemuatan dokumen/meta satu baris PdM (`PdmFormDocuments`, `SampleMonitoringController`, `PdmJadwalMeta`) diperbarui menggunakan `UlReportScope::first()` agar data lintas unit pada UL yang sama tergabung tanpa hilang; (3) Daftar Isi (`pengusahaan-body.blade.php`) diperbarui dinamis per kelompok dan ekspor PDF `Har\LaporanPengusahaanController::pdf()` memakai `OrientationPdfMerger::renderSections()` sehingga halaman Portrait dan Landscape (tabel lebar Jadwal/Input PdM) digabung dalam satu PDF tanpa mengubah Laporan Project Pemeliharaan maupun Laporan PdM. Tes `Har\LaporanPemeliharaanPdmIntegrationTest`, `Har\DocumentTest`, `Reports\LaporanBidangPerUlTest` (§9.1) |
| 2026-12-09 | **Logsheet Operator — Layout Review Hasil Inputan untuk Super Admin, TL Operasi, TL Ophar, Koordinator Operasi & Peninjau (`operator/logsheet/index.tsx`)**: peran reviewer (`SuperAdmin`, `TeamLeaderOperasi`, `TeamLeaderOphar`, `KoordinatorOperasi`, serta role baca-saja) kini otomatis membuka halaman dalam `review_mode` tanpa gerbang Langkah 1 Operator; ditambahkan `LogsheetReviewPanel` yang menampilkan ringkasan KPI harian (Total Mesin, Beroperasi `OPS`, Tidak Beroperasi `RSH/FO/MO/PO/MB`, Belum Diisi), tab filter status, kartu mesin interaktif (progres jam terisi, beban puncak, catatan alasan tidak beroperasi, operator & waktu update), kartu ringkas informatif saat meninjau mesin tidak beroperasi tanpa inputan, serta tombol **Buka Mode Koreksi** untuk koreksi jam/status bila diperlukan, sementara alur 2-langkah Operator tetap terjaga. Tes `Operator\LogsheetTest` (§8.1) |

---
| 2026-12-09 | **Pratinjau PDF laporan unit dengan data banyak tidak lagi 504 Gateway Time-out**: PDF seluruh laporan (Operasi, Pemeliharaan, K3, Logistik, PdM, Pengusahaan Operasi/Pemeliharaan/K3, Laporan UL; mode Teks & Excel) kini dibuat **di latar belakang** setelah respons terkirim (`BackgroundReportPdf` + `defer()`), dengan halaman tunggu yang otomatis memuat PDF begitu siap, penyimpanan permanen per isi laporan (peninjau berikutnya langsung mendapat PDF), kunci agar tidak dirender ganda, serta status gagal + **Coba lagi**. Cache v3 lama Laporan Operasi digantikan. Konfigurasi `reports.pdf_background`. Tes `Reports/BackgroundReportPdfTest` & `Operasi/LaporanDocumentStructureTest` (§9.2) |
| 2026-12-09 | **Laporan Kegiatan Pemeliharaan di HP — muncul di Input Pemeliharaan & tampilan disederhanakan**: kartu menu Koordinator PdM di HP dipindah dari grup *Input PdM & MATLEV* ke **Input Pemeliharaan** (`layouts/mobile/menus/pdm.ts`, grup `har-input`) agar sama dengan sidebar desktop; cabang `compact` `pengusahaan/har/laporan-kegiatan/index.tsx` disederhanakan (tab Mesin/Listrik & Kontrol langsung, kartu ringkas, form dengan dropdown Mesin React `Select`, tombol pilihan Jenis HAR & Hasil, bagian Material & Nomor dokumen dilipat, tanggal default hari ini). Data & penyimpanan tidak berubah; desktop tidak berubah (§8.5) |
| 2026-12-09 | **PDF laporan besar jauh lebih cepat & kecil**: `OrientationPdfMerger::renderSections` kini merender **per bagian** lewat `SectionPdfRenderer` — cache per isi bagian (`storage/app/private/report-pdf-parts`, hanya poin yang berubah dirender ulang), render **paralel** oleh perintah `reports:render-pdf-parts` (`REPORT_PDF_WORKERS`, cadangan otomatis ke render biasa bila worker gagal), *font subsetting* aktif, dan logo PLN PDF diperkecil 600 px. Laporan Operasi PLTD Poasia Nov 2026: 37 → 17,6 dtk pertama kali, ±2–5 dtk setelah perubahan sebagian, 5,1 → 2,3 MB. Tes `Reports/SectionPdfRendererTest` (§9.2) |
| 2026-12-09 | **PDF laporan tidak lagi macet "sedang dibuat" di production**: render PDF dipindah dari proses web (PHP-FPM, terpotong batas waktu/memori untuk unit dengan data banyak) ke proses CLI lepas `reports:render-pdf` dengan *heartbeat*; render mati terdeteksi dalam 3 menit (ulang otomatis 1×, lalu pesan gagal + Coba lagi); halaman tunggu menampilkan progres per bagian. Config `reports.pdf_detached` (`REPORT_PDF_DETACHED`). Tes `Reports/BackgroundReportPdfTest` (§9.2) |
| 2026-12-09 | **Laporan Project Operasi — tabel lengkap, berwarna & lebih cepat (`BODY_VERSION = 15`)**: (1) **Monitoring FLM** & **Kondisi Abnormal dan Gangguan** tidak lagi terpotong di kanan — lebar kolom dihitung dalam persen lebar halaman sehingga kolom **Eviden** ikut tercetak; (2) **Jadwal Meeting Shift, Jadwal Inventarisasi Tools, Jadwal Pembuatan IK & Data Teknis** tidak lagi hanya header: bila jadwal bulan/tahun itu belum disimpan, PDF memakai baris bawaan yang sama dengan halaman input (termasuk realisasi otomatis dari Lembar Mutasi/input); (3) **Jadwal Shift Operator** (Kerja Shift & Non Shift) kini bergaya sama dengan halaman Operator → Jadwal Shift (kolom NIP & Jabatan, header ungu/kuning, nama hari, Sabtu/Minggu kuning, hari libur merah, baris grup hitam, Rekap Jadwal berwarna kode, Kehadiran (Absen) hijau, % Hadir); (4) header tabel yang masih abu-abu (Resume, rekap Patrol Check/5S5R, Input Data Aplikasi, Lampiran, lembar harian 5S5R) diberi warna oranye seperti tabel jadwal; (5) **lebih cepat**: Lampiran Patrol Check (per entri) & 5S5R (per hari) dipecah menjadi bagian PDF tersendiri sehingga cache per bagian hanya merender lembar yang baru, dan foto eviden/Patrol/5S5R masuk PDF sebagai salinan maks. 800 px yang disimpan & dipakai ulang (`App\Support\PdfPhoto`, `reports.pdf_photo_cache`). Dokumen tersimpan versi lama otomatis memakai template baru. Tes `Operasi\LaporanDocumentStructureTest`, `Reports\PdfPhotoTest` (§9.1) |
| 2026-12-09 | **Status mesin wajib di Logsheet Operator → Jam Pembangkit & Kali Gangguan otomatis**: membuka logsheet (desktop & HP) kini 2 langkah: **Status Mesin Hari Ini** untuk semua mesin (`MachineStatusStep`, prop `machine_statuses` & `status_required`, simpan per ketukan via `operator.logsheet.status` dengan `silent`), lalu otomatis ke logsheet mesin OPS (pilihan Mesin hanya OPS). Status dicatat per waktu di kolom baru `operator_logsheets.slot_statuses` (migrasi `2026_12_08_234024_add_slot_statuses_to_operator_logsheets_table`): perubahan status hari ini pada menit itu, dan setiap jam yang disimpan (`store` menerima `machine_status`, `storeSheet` menerima `statuses`; tanpa itu tetap seperti dulu dan tercatat OPS). `App\Services\Operasi\LogsheetMachineHours` menghitung jam per hari (tepat 24,00) & jumlah gangguan (transisi ke FO); `JamMesinSheet::readings()` & `MesinHarianSheet::kaliGangguan()` memakainya sehingga Jam Pembangkit, Jam Siap Operasi, Kinerja, Ikhtisar, Laporan Pengusahaan & Dashboard ikut otomatis; halaman Jam Pembangkit menandai tanggal tsb. read-only. Tes `Operator\LogsheetSlotStatusTest` (§8.1) |
| 2026-12-09 | **Toast (notifikasi kecil) di HP tidak lagi mengganggu**: di layout HP toast kini punya tombol **tutup (×)** berukuran sentuh, bisa digeser ke atas/samping untuk ditutup, dan hilang otomatis setelah 2,5 detik (`components/ui/sonner.tsx`, hanya saat `useIsMobile`; desktop tetap). Pesan status mesin Logsheet dipersingkat (mis. `MIRRLEES #4: RSH (Reserve Shutdown) — input disembunyikan.`) |
| 2026-12-09 | **Fuel Facility — Analisa Air Pendingin, Logsheet Fuel Facility dihapus**: kartu placeholder *Logsheet Fuel Facility* dihapus dari hub Input Project & menu HP; input baru **Analisa Air Pendingin** (`fuel-facility/input/analisa-air-pendingin`, tabel `fuel_facility_cooling_water_analyses` satu lembar per unit+bulan): per tanggal Raw Water & Makeup (pH, TDS ppm, Conductivity µS/cm, CaCO₃ mg/l) + Keterangan, catatan bulan, baris RATA-RATA, PDF A4 sesuai form (hijau/biru/kuning). Desktop = tabel seperti Excel; HP = daftar kartu per tanggal → layar form (Tambah/Simpan/Hapus, pola entry-flow). Tes `FuelFacility\AnalisaAirPendinginTest` (§8.15) |
| 2026-12-09 | **Template Logsheet MaK PLTD Wua-Wua**: migrasi `2026_12_09_053707_create_mak_pltd_wua_wua_logsheet_template` menambah template `mak-pltd-wua-wua` (3 lembar setiap jam 00:00–23:00: Logsheet 1 Mesin 40 parameter, Logsheet 2 Panel 26, Logsheet 3 Mesin 30) dan memasangnya ke mesin PLTD Wua-Wua yang belum bertemplate. Load & KWH Meter memakai kode `LOAD`/`KWH_METER` agar rekap Beban, kWh, Jam Mesin & Monitoring tetap terbaca. Template Cummins & Mirrlees tidak berubah. Tes `Operator\LogsheetMakTemplateTest` (§8.1) |
| 2026-12-09 | **Template Patrol Check Mesin MaK PLTD Wua-Wua**: migrasi `create_mak_pltd_wua_wua_patrol_check_template` menambah template bulanan `mak-pltd-wua-wua` (17 komponen, 51 item cek) untuk mesin PLTD Wua-Wua; bulan tersimpan tetap memakai item lamanya. Tes `Operasi\PatrolCheckMakTemplateTest` |
| 2026-12-10 | **Monitoring FLM (Operasi) — foto di HP**: pemilihan & kompresi foto sudah berfungsi; diperbaiki (1) temuan yang baru berisi foto kini dianggap terisi sehingga tombol **Simpan** aktif dan fotonya tidak terbuang saat form ditutup (sama seperti server yang menyimpan temuan berisi foto saja); (2) penyimpanan yang ditolak server (mis. foto tidak valid) kini memunculkan pesan `Temuan #n: …`, form tetap terbuka. Tes `Operasi\FlmMonitoringInputTest` |
| 2026-12-10 | **Jadwal Pemeliharaan — petugas Harmes / Harlist, Jadwal Inventarisasi Tools & Material per petugas**: (1) **Jadwal Piket Patrol Check Harian** kini hanya berisi Harmes / Harlist unit (`App\Services\Har\HarFieldStaff`: jabatan Harmes/Harlist/ASME… atau akun ber-role harmes/harlist), bukan operator shift; simpan mengabaikan pegawai lain; **Isi Otomatis** memakai Jadwal Shift Harmes/Harlist dan bila kosong **bergiliran pada hari kerja**; pengingat lama milik operator tidak dikirim lagi. (2) **Jadwal Inventarisasi Tools & Material** baru (`har/jadwal/inventaris-tools-material`, tabel `har_jadwal_inventaris`, `Har\JadwalInventarisController`) berbentuk sama dengan Patrol Check (Rencana/Realisasi per tanggal, Isi Otomatis, Rotasi Otomatis, Excel, PDF) — keduanya memakai `Har\BasePetugasJadwalController` & komponen `PetugasJadwalSheet`. (3) Saat Harmes/Harlist menyimpan **cek kelengkapan (Lengkap / Tidak Lengkap / Tidak Ada)** di Input Material & Peralatan, tanggal hari itu (WITA) tercatat sebagai realisasi (`realisasi_cek`, hook `afterCheck`). (4) Petugas yang terjadwal mendapat **panel Tugas Hari Ini & notifikasi** (`ScheduleCatalog` `har:inventarisasi-tools` → tombol *Cek Material & Peralatan*), selesai otomatis setelah cek. Lembar mingguan lama `jadwal/lembar/inventarisasi-tools` tetap tersimpan (tidak lagi di menu). Tes `Har\JadwalInventarisTest`, `Har\JadwalPatrolCheckTest` |
| 2026-12-10 | **Nama "Jadwal Kegiatan Rutin K3L" dihapus**: tampilan HP dan desktop membuka halaman & data yang sama (`/k3/jadwal/kegiatan-rutin`, `k3_kegiatan_rutins`) — kini semua label (judul HP, breadcrumb, menu HP, log aktivitas, panel Tugas Hari Ini, Monitoring Input) memakai **Jadwal Kegiatan Harian, Mingguan, Bulanan & Non Rutin K3L KIT** (pendek: *Jadwal Harian, Mingguan, Bulanan K3L*). URL & data tidak berubah, jadi tidak ada data yang perlu dipindah. |
| 2026-12-10 | **Resume Statistik untuk semua bagian**: kegiatan di Resume Statistik kini mengikuti **bagian** pegawai (`employees.division`; operator shift = Operasi, Harmes/Harlist = Pemeliharaan, lainnya = Umum): Operasi tetap Logsheet/Mutasi/Patrol Check Mesin/…; **Pemeliharaan** = Patrol Check Pemeliharaan, Cek Material & Peralatan (hari), Laporan Kegiatan, Laporan Gangguan, Logbook Mutasi, Daily Meeting, Unsafe, 5S5R, Work Order; **K3** = Inspeksi Checklist/APAR/Hydrant/Fire Alarm/Rambu, Kesiapan APD, Air Limbah, Unsafe, Kecelakaan, 5S5R; **PdM**, **Logistik**, **Fuel Facility** inputnya masing-masing; semua + Total Aktivitas. Kartu pegawai menampilkan label bagian (`OperatorResume::BAGIAN_PEKERJAAN`, prop `options.pekerjaan_bagian`, `row.bagian`). Kehadiran & akses tidak berubah. Tes `Operator\ResumeStatistikTest` |
| 2026-12-10 | **Rencana & Realisasi Pemeliharaan (Pengusahaan) ↔ Jadwal & Laporan P0–P5 sinkron**: `HarJadwalP0P5` menjadi acuan kode P0–P5 & durasi; tiap simpan Jadwal/Inspeksi P0–P5 dicerminkan ke `maintenance_schedules` scope `har` (`App\Services\Har\HarP0P5ScheduleSync::mirror`, event `saved` model), dan simpan di Input Pemeliharaan Pengusahaan menulis balik rencana/realisasi/durasi ke Jadwal P0–P5 (`fromSheets`). Jam operasi, keterangan & catatan status tetap milik halaman masing-masing. Data lama diselaraskan migrasi `2026_12_10_005625_sync_har_p0_p5_with_maintenance_schedules` (P0–P5 menang). Tes `Har\RencanaRealisasiSyncTest` |
| 2026-12-10 | **Jadwal Pengukuran Kualitas Air & Jadwal Monitoring Pelumas** (menu Jadwal Pemeliharaan, terpisah): `har/jadwal/pengukuran-air` & `har/jadwal/monitoring-pelumas` (`Har\ScheduleController::jadwal/storeJadwal`, route `har.jadwal.pengukuran-air.*` / `har.jadwal.monitoring-pelumas.*`) mengedit lembar yang sama dengan tab Air/Pelumas Rencana & Realisasi Pengusahaan (hanya scope-nya). **Tidak** masuk Laporan Project Pemeliharaan — sudah terwakili di Laporan Pemeliharaan Pengusahaan. Tes `Har\RencanaRealisasiSyncTest` |
| 2026-12-10 | **Realisasi Monitoring Pelumas ↔ Formulir PdM Pengukuran Kualitas Pelumas**: setiap tanggal uji `har_lube_qualities` (per mesin) otomatis tercentang `v` pada realisasi pelumas (Pengusahaan, Jadwal Monitoring Pelumas, Laporan Pemeliharaan Pengusahaan) — `App\Services\Har\PelumasRealisasiSync`, digabung saat tampil (tidak menimpa isian manual). Tes `Har\RencanaRealisasiSyncTest` |
| 2026-12-10 | **Laporan Project K3 — poin Jadwal Pekerjaan Rutin K3L & Lingkungan diganti**: poin V.4 kini **Jadwal Kegiatan Harian, Mingguan, Bulanan & Non Rutin K3L KIT** (data & realisasi sama dengan halaman jadwalnya, `KegiatanRutinController::pdfView`, dikelompokkan per grup); poin formulir (Daily Meeting, Pengawasan APD, TPS LB3, dll.) yang tanpa input sendiri kini diisi dari jadwal ini (sumber *Jadwal Kegiatan K3L*) + Patrol Check; Resume Statistik "Jadwal kegiatan K3L" menghitung jadwal ini. `K3\DocumentController::BODY_VERSION` 17 (dokumen tersimpan lama dirender ulang). Tes `K3\LaporanDocumentTest` |
| 2026-12-10 | **Pengingat Tugas Hari Ini — Jadwal Pengukuran Kualitas Air & Monitoring Pelumas**: tanggal rencana per mesin kini muncul di panel *Tugas Hari Ini* & notifikasi (`ScheduleCatalog` `har:pengukuran-air` → akun ber-izin Input Pemeliharaan, tombol *Isi Realisasi Pengukuran Air*; `har:monitoring-pelumas` → akun Input Pemeliharaan / Input PdM, tombol *Isi Formulir Kualitas Pelumas*). Selesai otomatis saat realisasi mesin & tanggal itu dicentang, dan untuk pelumas juga saat Formulir PdM Pengukuran Kualitas Pelumas mesin itu tersimpan pada tanggal tersebut. Simpan jadwal Air/Pelumas (dan Rencana & Realisasi Pengusahaan) memberi notifikasi perubahan jadwal hari ini. Tes `Har\RencanaRealisasiSyncTest`, `Notifications\*` |
| 2026-12-11 | **Template Patrol Check Pemeliharaan PLTD Wua-Wua**: template baru `pltd-wua-wua` (*PLTD Wua-Wua (MaK)*, kolom *TINDAKAN PERAWATAN*, 18 tindakan perawatan harian sesuai form unit: kebersihan mesin … kondisi transfer pump BBM & filter ROT) dipasang ke mesin PLTD Wua-Wua (MAK #1–#5) oleh migrasi `2026_12_10_215017_create_har_pltd_wua_wua_patrol_check_template`. Template PLTD Poasia & bawaan Containerized tidak berubah; bulan yang sudah tersimpan dengan format lama tetap memakai format itu, bulan baru memakai template Wua-Wua. Bisa diubah di menu Template Patrol Check Pemeliharaan. Tes `Har\PatrolCheckTemplateTest` |
| 2026-12-11 | **Laporan Kegiatan Pemeliharaan — eviden foto per kegiatan**: setiap kegiatan (Mesin maupun Listrik & Kontrol) bisa diberi hingga 6 foto eviden (kamera/galeri, dikompres di perangkat). Desktop: kolom *EVIDEN FOTO* (tidak ikut tercetak); HP: bagian *Eviden foto* di form kegiatan; Cetak menambah halaman *Lampiran Eviden Foto*. Kolom baru `har_laporan_kegiatans.photos` (migrasi `2026_12_10_215620_add_photos_to_har_laporan_kegiatans_table`, disk public `har-laporan-kegiatan/`). Simpan tetap mengganti isi laporan bulan itu; foto yang dipertahankan dikirim ulang sebagai path (hanya path milik laporan itu yang diterima), foto yang dihapus ikut dihapus dari disk. Kegiatan hasil *Duplikat* tidak membawa foto. Tes `Har\LaporanKegiatanTest` |
| 2026-12-11 | **Akun & Master Pegawai TL PLTD Wua-Wua**: TL Pemeliharaan (`tl.har.wuawua@upkendari.co.id`, role tl_pemeliharaan), TL Operasi (`tl.ops.wuawua@…`, tl_operasi), TL K3 (`tl.k3.wuawua@…`, tl_k3) dibuat beserta baris Master Pegawai (NIP `PLTD-WUAWUA-TL-HAR/OPS/K3`, divisi pemeliharaan/operasi/k3) oleh migrasi `2026_12_10_220329_seed_pltd_wua_wua_team_leader_accounts` — hanya menambah, akun/pegawai lain tidak diubah. Nama sementara "TL … PLTD Wua-Wua" (ganti di Master Pegawai/Akun); kata sandi awal `password`. Catatan: `WuawuaStaffSeeder` jangan dijalankan ulang (akan menghapus akun di luar 28 pegawai). Tes `Admin\WuawuaTeamLeaderAccountsTest` |
| 2026-12-11 | **Harmes & Harlist — menu Log Kegiatan, Lampiran Foto, Rekap Laporan Gangguan disembunyikan** (HP & desktop): izin `har.lapangan.activity`, `har.lapangan.attachment`, `har.lapangan.rekap_gangguan` dicabut dari role harmes/harlist (migrasi `2026_12_10_220507_revoke_unused_har_inputs_from_harmes_and_harlist`, `RoleName::HAR_FIELD_HIDDEN_INPUTS`); halaman itu juga tertutup (403) untuk mereka. Role lain & data tersimpan tidak berubah; tetap bisa dibuka kembali per role di Role & Akses. Tes `Operator\FieldRoleTest` |
| 2026-12-11 | **Formulir Pemeliharaan vs Formulir PdM — menu & URL dipisah**: 10 formulir pemeliharaan (Prelube Test, Hydrotest, Timing Injection Pump, Crankshaft Deflection, Counter Weight, Axial Conrod, Clearance Valve, Injector Pressure, Arus Motor, Tegangan Baterai) kini di menu **Pemeliharaan → Formulir Pemeliharaan** (`/har/formulir-pemeliharaan/{slug}`, route `har.formulir-pemeliharaan.*`, hub `har.formulir-pemeliharaan.index`); menu **PdM → Formulir PdM** hanya Pelumas, Vibrasi, Pembakaran (`/pdm/formulir/{slug}`). Tautan lama `/pdm/formulir/{slug-pemeliharaan}` (index & pdf) dialihkan otomatis dengan query yang sama; `/har/pengusahaan/{slug}` juga. Izin, data, PDF & tampilan formulir tidak berubah (`FormulirHubController::HAR_SLUGS/routePrefix`). Tes `Pdm\PdmFormulirTest` |
| 2026-12-11 | **Jadwal P0 - P5 — formulir wajib di panel Tugas Hari Ini**: tugas P0 - P5 kini menampilkan chip formulir yang harus diisi untuk mesin & tanggal itu, sesuai kode jadwal: **P1/P2** → Prelube, Hydrotest, Timing Pump, Axial Conrod, Arus Motor, Baterai; **P3/P4/P5** → Prelube, Hydrotest, Timing Pump, Axial Conrod, Clearance Valve, Injektor, Crankshaft, Counter Weight; P0 tanpa formulir. Chip kuning = belum, hijau = sudah tersimpan; klik membuka formulir dengan mesin & tanggal terisi. Tugas baru dianggap selesai bila inspeksi P0 - P5 **dan** semua formulirnya tersimpan (`App\Services\Har\P0P5Formulir`). Tes `Har\InspeksiP0P5Test` |
| 2026-12-11 | **Review Logsheet — tombol Salin ke Excel**: di tampilan review (Super Admin, TL Operasi, Koordinator Operasi) ada tombol *Salin ke Excel* di samping Export Excel; menyalin tabel logsheet yang tampil (header bertingkat/merge, warna header kuning, border, nilai) ke clipboard sebagai HTML + teks tab, lalu cukup Ctrl+V di Excel dengan format sama. Judul mesin/lembar, unit, tanggal & shift ikut di atas tabel. Tidak mengubah data maupun export yang ada (`resources/js/lib/copy-table-excel.ts`) |
| 2026-12-11 | **Checklist Patrol Check PdM — Turbin → Turbo Charger**: bagian A kini *A. TURBO CHARGER* (item *Bearing Turbo Charger*, *Shaft Turbo Charger: bunyi abnormal*); kunci bagian tetap `turbin` agar data lama terbaca. Migrasi `rename_turbin_to_turbo_charger_in_pdm_patrol_check` mengganti nama dua item bawaan itu pada dokumen tersimpan (teks lain yang diketik pengguna tidak disentuh; bisa di-rollback). Tes `Pdm\PdmFormInputTest` |
| 2026-12-11 | **Watermark DRAFT pada Laporan Project & Laporan per divisi**: selama laporan belum disahkan Manager UL (status workflow belum FINAL — draft, diajukan, verifikasi, disetujui, disahkan, ditolak), **setiap halaman** PDF (termasuk lampiran yang digabung) diberi tulisan besar *DRAFT* diagonal, merah transparan; begitu FINAL tulisan hilang otomatis (PDF tersimpan dibedakan per status, jadi tidak tertukar). Berlaku untuk Laporan Project Operasi, Pemeliharaan, K3, Logistik, PdM dan Laporan Operasi/Pemeliharaan/K3 per divisi (pengusahaan). Tampilan baca dokumen (mode Teks) juga menampilkan watermark di setiap lembar. Isi laporan, alur approval, Excel dan penyimpanan tidak berubah (`DraftWatermarkPdf`, `BackgroundReportPdf::respond(draftWatermark:)`, `ReportWorkflowService::isFinal`). Tes `Reports\DraftWatermarkTest` |
| 2026-12-11 | **Akun Manager UL PLTD Wua-Wua**: akun `mgr.wuawua@upkendari.co.id` (password awal `password`) dengan role *manager_ul* pada UL PLTD Wua Wua — akses sama dengan Manager UL UL PLTD Poasia (izin identik, cakupan UL sendiri) — plus baris Master Pegawai *Manager UL* yang dipakai sebagai penanda tangan laporan. Migrasi aditif `seed_ul_pltd_wua_wua_manager_account`: akun/pegawai yang sudah ada dipertahankan (pegawai tanpa akun hanya ditautkan). Tes `Admin\WuawuaManagerUlAccountTest` |
| 2026-12-11 | **Layout HP khusus Super Admin (review input & laporan)**: shell `super-admin` (hanya tampilan HP; desktop tidak berubah) — beranda *Mulai Review* (Kelengkapan Input, Verifikasi Laporan, Review Logsheet, Hub Laporan) lalu grup *Review Input & Laporan* (monitoring kelengkapan input/laporan, ringkasan, logsheet, patrol, FLM, abnormal, kehadiran, Log Aktivitas User), *Laporan Semua Modul* (laporan project, laporan per divisi, Laporan UL) dan seluruh menu input semua bagian. Di halaman input/jadwal/formulir dalam shell ini ada bar **Unit · Bulan · Tahun** (prop `reviewUnits`, hanya untuk Super Admin) untuk berpindah unit & periode yang direview. |
| 2026-12-11 | **Lembar Mutasi — status mesin sinkron dengan Logsheet Operator**: pilihan status mesin kini sama dengan logsheet (OPS / RSH / FO / MO / PO / MB, menggantikan operasi/standby/gangguan). Mesin yang statusnya ada di logsheet otomatis mengikuti status logsheet pada akhir shift (jam terakhir di `slot_statuses` sebelum shift berakhir; shift malam ikut logsheet hari berikutnya s/d 08:00) dan pilihannya terkunci; saat disimpan server juga memakai status logsheet. Lembar lama (operasi/standby/gangguan) dibaca sebagai OPS/RSH/FO; lembar yang sudah diterima tetap seperti saat diserahkan. PDF & Excel: kolom *Mesin Operasi* = OPS, *Mesin Standby / Tidak Operasi* = status lain beserta kodenya. |
| 2026-12-11 | **Panel pengingat Logsheet per jam**: selama operator bertugas menurut Jadwal Shift, setiap jam baca tiap lembar template (setiap jam / 2 jam / 4 jam sesuai template mesinnya) muncul sebagai panel di setiap halaman (desktop & beranda HP) sejak jamnya tiba sampai jam itu terkunci (90 menit), selama belum diisi dan mesin OPS. Panel berisi daftar mesin · lembar · jam · batas, tautan langsung ke lembarnya, merah bila lewat 30 menit. Push notifikasi dikirim sekali per jam lewat `notifications:send-reminders` (kategori Jadwal). |
| 2026-12-11 | **Review harian Logsheet Operator (Koordinator Operasi → TL Operasi)**: setelah satu hari selesai, setiap unit-hari yang punya logsheet otomatis masuk ke menu **Persetujuan** Koordinator Operasi (bagian *Review Logsheet Harian*: Buka Logsheet untuk mereview/mengoreksi, lalu *Tandai Sudah Direview*), kemudian berlanjut ke TL Operasi (TL Ophar juga). Halaman logsheet menampilkan baris *Review harian* (nama & waktu tiap reviewer, beserta tombol bagi reviewer yang gilirannya), dan PDF logsheet mencetak "Direview Koordinator Operasi … · Direview TL Operasi …". Review tidak mengubah nilai dan tidak mengunci lembar. Berlaku mulai logsheet 11 Des 2026 (tabel baru `operator_logsheet_reviews`). |
| 2026-12-11 | **Logsheet CCR 1 PLTD Poasia — Power MW → kW**: sub kolom & satuan Power "MW" diganti "kW" (migrasi; kode `CCR1_POWER_MW` dan nilai yang sudah terisi tidak dikonversi). |
| 2026-12-11 | **Logsheet CCR 2 PLTD Poasia tetap diisi saat RSH**: lembar template kini punya pengaturan *Tetap diisi saat RSH (standby)* (Template Form Mesin → Lembar & Jam; `sheets[].fill_statuses`), diaktifkan untuk CCR 2 lewat migrasi. Saat mesin RSH, operator tetap bisa membuka & mengisi CCR 2 (mesin ikut muncul di pilihan mesin, tombol "Isi Logsheet CCR 2"), status mesin tetap RSH; lembar lain tetap hanya diisi saat OPS. Pengingat per jam mengikuti aturan yang sama. |
| 2026-12-11 | **Panel pengingat serah terima Lembar Mutasi untuk Leader Shift**: mulai 1 jam sebelum shift (Jadwal Shift) selesai sampai lembar mutasi shift itu *Diserahkan* (paling lama 2 jam setelah shift selesai), Leader Shift melihat panel "Siapkan serah terima Lembar Mutasi" (merah setelah jam pulang) dengan tombol ke lembarnya; push sekali per shift lewat `notifications:send-reminders`. |
| 2026-12-11 | **Akun Officer CBM, PDM & MATLEV PLTD Wua-Wua**: 5 akun + Master Pegawai (Agung Saputra, Triono, Ikbal Patappoi, Lathifah Zahrani Madjid, Rahma Yulia Umar; email `{nama}.wuawua@upkendari.co.id`, role Koordinator PdM, jabatan bebas "Officer CBM, PDM & MATLEV" divisi PdM sehingga tidak mengambil alih penandatangan *Office PDM*) lewat migrasi aditif; kata sandi awal "password". |
| 2026-12-11 | **Pengingat Logsheet hanya untuk mesin operasi (diatur Super Admin)**: mesin standby (RSH) atau tidak beroperasi tidak lagi memunculkan pengingat pengisian logsheet, termasuk di awal hari sebelum logsheet hari itu dibuat (pengingat memakai status mesin terakhir, bukan menganggapnya OPS). Pengecualian diatur per lembar oleh Super Admin di **Template Form Mesin → Lembar & Jam → "Tetap diisi & diingatkan saat RSH (standby)"**; saat ini hanya aktif untuk **Logsheet CCR 2 PLTD Poasia** (PLTD Wua-Wua dan PLTD Poasia Containerized tidak ada lembar yang dicentang). |
| 2026-12-11 | **Instruksi Kerja (IK) semua bagian — riwayat & masuk Laporan Project**: IK yang disimpan (Pemeliharaan, Operasi, Logistik, PdM, K3) tampil sebagai **Riwayat IK** dengan siapa yang terakhir menyimpan dan kapan, filter **Semua / IK Saya**, dan pencarian. IK yang dibuat pada bulan laporan (Tanggal IK di bulan itu, atau tanpa Tanggal: pertama disimpan di bulan itu — aturan yang sama dengan realisasi SLA "Dok. IK") otomatis masuk Laporan Project bagiannya: Laporan Pemeliharaan, Laporan Logistik & Laporan PdM sebagai tabel terakhir "Instruksi Kerja (IK) …", Laporan Operasi di VI. Lampiran "Dokumen Instruksi Kerja (IK) Operasi bulan ini" (portrait, satu halaman per IK). Laporan K3 sudah melampirkan Dokumen IK K3 periodenya. Versi isi laporan dinaikkan (Operasi 16, Pemeliharaan 27, Logistik 4, PdM 4) sehingga laporan yang belum diperbarui dibangun ulang dengan IK. |
| 2026-12-11 | **IK di HP lebih mudah dipakai**: halaman IK di HP (semua bagian, termasuk Dokumen IK K3) dibuka sebagai Riwayat IK — kartu berisi judul, mesin/nomor, Tanggal IK, tanggal disimpan & pembuat, badge "IK Saya", filter Semua / IK Saya, cari — dengan tombol bawah **Buat IK Baru** (pilih template). Mengetuk kartu membuka IK di layar penuh (Kembali / Simpan di bawah, Hapus di atas, PDF tersimpan, Duplikat, Edit Dokumen / Pratinjau PDF); setelah Simpan kembali ke Riwayat IK. Tampilan desktop tetap, hanya ditambah baris riwayat dan filter di Daftar IK. |
| 2026-12-11 | **Jadwal PdM hanya berisi personil PdM**: **Jadwal Piket Patrol Check PdM** bulan yang belum disimpan kini satu kelompok **I. PERSONIL PDM** berisi pegawai aktif unit dengan divisi PdM / jabatan mengandung "PDM" / pemilik akun Koordinator PdM unit (urut Koordinator PDM → PIC PDM → Office PDM → lainnya; tanpa Team Leader) — tidak lagi HARMES/HARLIS dari pegawai Pemeliharaan; bulan yang sudah disimpan tetap seperti tersimpan (tombol pindah kelompok hanya muncul bila lembar punya >1 kelompok). Pilihan **PIC Pegawai Jadwal Program 5S 5R PdM** juga hanya personil PdM (PIC lama yang sudah tersimpan tetap tampil). Sumber tunggal `App\Services\Pdm\PdmPersonnel::forUnit`. |
| 2026-12-11 | **Jadwal Pembuatan IK PdM & Jadwal Piket On Call PdM**: dua jadwal baru di Jadwal PdM & Maturity Level (kartu hub, menu HP, PDF), sama seperti bagian Pemeliharaan tetapi data sendiri (tabel `pdm_jadwal_pembuatan_iks`, `pdm_jadwal_piket_on_calls`): Pembuatan IK tahunan (rencana/realisasi per bulan, saran PIC dari personil PdM), Piket On Call bulanan (baris awal = personil PdM, tambah personil hanya dari daftar personil PdM, kategori PDM). Keduanya masuk notifikasi jadwal (`pdm:piket-on-call`, `pdm:pembuatan-ik`), Monitoring Input, dan **Laporan PdM** (bagian Jadwal; versi isi laporan PdM → 5). |
| 2026-12-11 | **Laporan Kegiatan PdM terpisah dari Pemeliharaan**: akses Koordinator PdM ke *Laporan Kegiatan Pemeliharaan* dicabut (migrasi melepas izin `har.lapangan.laporan_kegiatan` dari role Koordinator PdM; Super Admin tetap bisa mengaturnya di Role & Akses) — data yang sudah diisi tetap di Laporan Pemeliharaan. PdM mendapat **Laporan Kegiatan PdM** sendiri (Input PdM, `/pdm/input/laporan-kegiatan`, izin `pdm.input.*`, tabel `pdm_laporan_kegiatans`, foto di `pdm-laporan-kegiatan/`) dengan form yang untuk sementara sama dengan Laporan Kegiatan Pemeliharaan (Mesin / Listrik & Kontrol, eviden foto). |
| 2026-12-11 | **Layout HP seluruh input PdM fokus ke inputan (pola operator)**: di HP halaman input PdM (Kesiapan APD, PTW, Sample Monitoring, Realisasi Prediktif, dan 8 form generik: Air Pendingin, Pelumas, Vibrasi, Kontrol Material, Checklist 5S5R, Patrol Check PdM, Checklist Patrol Check) langsung ke inputan: tanpa kop dokumen, tanpa baris Kembali/Excel/PDF/Simpan atas (kembali lewat panah top bar, Simpan/Tersimpan di bar bawah), tanpa filter unit/periode & paragraf keterangan. Data dokumen pelengkap (Catatan, No. Dokumen/Revisi/Tanggal, Lokasi & PIC, Identitas formulir) dilipat dalam satu panel yang terbuka otomatis bila masih kosong. Realisasi Prediktif kini punya bar bawah Tambah / Simpan. PDF & Excel tetap dari desktop/Laporan; tampilan desktop tidak berubah. |
| 2026-12-11 | **Menu Persetujuan untuk Super Admin (pantau & riwayat)**: Super Admin kini punya menu *Persetujuan* (sidebar Umum dengan jumlah tertunda, kartu di beranda HP, dan menu "Persetujuan" di grup Review shell HP Super Admin) yang membuka halaman `admin/persetujuan/index` lewat route yang sama `approvals.index`. Tab **Menunggu** memuat semua persetujuan tertunda di unit yang terlihat Super Admin: laporan (Project/Pengusahaan semua bagian + Laporan UL) dengan langkah yang sedang terbuka & nama penanda tangannya, pengajuan absensi, review Logsheet harian (Koordinator → TL Operasi), dan Lembar Mutasi yang belum diterima, termasuk lama menunggu. Tab **Riwayat** memuat keputusan per bulan (filter bulan, tahun, jenis, unit): ajukan/verifikasi/setujui/sahkan/tolak laporan dari log workflow, keputusan pengajuan absensi, review logsheet, dan penerimaan mutasi. Sesuai keputusan user, Super Admin **hanya memantau** — tombol setujui/tolak tetap milik penanda tangan (tidak ada tanda tangan yang diwakilkan); setiap baris membuka halaman tempat keputusan dibuat. Inbox role lain, dashboard, dan route aksi tidak berubah (`App\Services\Reports\SuperAdminApprovals`). |
| 2026-12-11 | **Jadwal 5S5R PdM memakai layout PELAKSANA**: tabel Jadwal Program 5S5R PdM (web, Excel, PDF dan Laporan Project PdM) kini berkolom PELAKSANA · RENCANA/REALISASI · tanggal · RENCANA · TARGET · REALISASI · A. KINERJA (kolom No. dihapus), header oranye dengan nama hari & tanggal Minggu/Sabtu/libur berwarna merah, dan sel Minggu/Sabtu/libur diblok merah penuh; tanggal terjadwal/terealisasi ditandai "1". Bulan baru dimulai dengan satu baris **OFFICER PdM & Matlev** dengan target 1x per minggu (jumlah minggu dalam bulan); bulan yang sudah tersimpan tetap memakai baris lamanya. Versi isi dokumen Laporan PdM naik ke 6 agar draf ikut memakai format baru. |
| 2026-12-11 | **Tombol Isi Jadwal Otomatis (1x seminggu) di Jadwal Patrol Check & 5S5R PdM + panel tugas**: kedua jadwal punya tombol *Isi Jadwal Otomatis* yang mengisi RENCANA satu hari per minggu (minggu ISO Senin–Minggu yang punya hari kerja di bulan itu; hari pilihan atau hari kerja terdekat di minggu yang sama, melewati Sabtu/Minggu & hari libur). 5S5R memilih Jumat dan TARGET = jumlah hari terencana (REALISASI tidak diubah). Patrol Check menyebar hari per personel (orang ke-1 Senin, ke-2 Selasa, … ke-6 kembali Senin), route `pdm.jadwal.patrol-check.auto-fill`. Setelah disimpan, personel yang dijadwalkan langsung mendapat notifikasi "Jadwal baru hari ini" dan tugas di panel pemberitahuan seperti jadwal lain. Baris 5S5R tanpa PIC ("OFFICER PdM & Matlev") ditugaskan ke seluruh personel PdM unit (`ScheduleCatalog` opsi `assign_employees`). Test 5S5R lama yang berbasis jadwal shift diganti sesuai perilaku baru. | `WeeklyScheduleDays`, `Program5s5rController`, `JadwalPatrolCheckController`, `ScheduleCatalog`, `ScheduleTaskTracker`, `PdmJadwalAutoFillTest`, `PdmJadwalOpenTest` |
| 2026-12-11 | **Laporan Pengukuran Kualitas Pelumas & Vibrasi PdM = rekap Formulir PdM**: kedua laporan tidak lagi diketik manual, melainkan merekap seluruh *Formulir Pengukuran Kualitas Pelumas* / *Formulir Pengukuran Vibrasi* yang tersimpan di bulan itu (berdasarkan tanggal uji). Tabelnya dikelompokkan per mesin lalu tanggal uji: header bergrup (Viscosity; Vertical/Horizontal mm/s) dan baris satuan, info sampel/RPM, kolom Status/Kesimpulan (Status, Analisa, Rekomendasi / Standar, Max, Kesimpulan), dan tautan *Buka* ke formulirnya. Filter: unit, bulan, tahun, mesin (default Semua Mesin). Ada kartu ringkasan, Excel, PDF (`pdm.input.rekap-pdf`) dan tombol Isi/Buka Formulir. Simpan manual ditolak (404). Laporan Project PdM memuat satu bagian rekap per laporan (BODY_VERSION 7). Monitoring input & SLA kini menghitung tabel formulir `har_lube_qualities` / `har_vibrations`. | `PdmFormulirRecap`, `PdmForm::recapOf`, `FormInputController`, `PdmDocumentBuilder`, `InputCatalog`, `SlaCatalog`, `components/pdm/recap-page.tsx`, `PdmFormulirRecapTest` |
| 2026-12-11 | **Tombol "Tarik dari Input K3" di Input Pengusahaan K3**: 12 lembar Pengusahaan K3 kini bisa diisi dari Input Project K3 unit & bulan yang sama, lalu disesuaikan dan disimpan seperti biasa. Format lembar Pengusahaan tidak berubah; data baru tersimpan saat tombol Simpan ditekan, dan bila lembar sudah berisi, ada konfirmasi sebelum diganti. Sumber: APAR & APAB ← Inspeksi APAR + Master APAR; Hydrant ← Inspeksi Hydrant; Fire Alarm ← Inspeksi Fire Alarm; Inspeksi Rambu ← Inspeksi Rambu K3; Laporan CCTV ← Daftar CCTV; Emergency Facility ← Pemeriksaan Emergency Facility (otomatis dari APAR/Hydrant/Fire Alarm bila belum disimpan); Kecelakaan Instalasi / Masyarakat ← Kecelakaan & PAK/PAHK per kategori (termasuk nihil); Metode Pengujian ← Metode Pengujian Peralatan; Patrol Security ← scan Patrol per checkpoint per hari; Inspeksi Tempat Kerja & Pemeriksaan P3K ← form Inspeksi (tempat-kerja / isi-p3k). Tetap diisi manual: APAT, Apel Keamanan, Buku Tamu, Jam Kerja, Jam Kerja Bulanan, Time Frame, Alat Tanggap Darurat; Inventaris APD, Sertifikat & Evaluasi Pengujian tetap mulai dari master seperti sebelumnya. Data ditarik hanya saat tombol ditekan (prop opsional `project_pull`), sehingga pembukaan halaman tidak bertambah lambat. | `App\Services\K3\PengusahaanProjectPull`, `components/pengusahaan/project-pull-button.tsx`, 12 `K3\Pengusahaan*Controller`, `PengusahaanProjectPullTest` |
| 2026-12-11 | **Pengusahaan K3 sinkron otomatis dengan Laporan Project K3**: 12 lembar Pengusahaan K3 yang bisa ditarik kini mengikuti data Laporan Project K3. Setiap kali halaman Input Project K3 disimpan (APAR, Hydrant, Fire Alarm, Rambu, CCTV, Emergency Facility mingguan/bulanan, Kecelakaan, Metode Pengujian, Patrol, Inspeksi), lembar Pengusahaan unit & bulan itu ditulis ulang dengan baris yang sama dan urutan yang sama dengan Laporan Project K3. Isian khusus Pengusahaan (No. dokumen, revisi, tanggal dokumen, catatan, judul, evidence, lampiran, meta) tetap dipertahankan; bulan tanpa data project tidak diubah. Aturan tarik diselaraskan: hanya master aktif, tabung APAR yang belum diperiksa dibiarkan kosong (tanpa teks tambahan), keterangan apa adanya, Emergency Facility periode M1–M4 diambil dari Kesiapan Fasilitas Darurat minggu itu, dan Inspeksi Tempat Kerja/P3K mengikuti urutan checklist aktif. Data lama diselaraskan sekali dengan `php artisan app:sync-pengusahaan-k3` (opsi `--unit`, `--year`, `--month`, `--dry-run`). | `App\Services\K3\PengusahaanProjectSync`, `PengusahaanProjectPull`, `app/Console/Commands/SyncPengusahaanK3.php`, 11 controller Input K3, `PengusahaanProjectSyncTest` |
| 2026-12-11 | **Hapus tabel K3 yang tidak dipakai**: `k3_apd_inventories`, `k3_instruksi_kerjas`, `k3_pekerjaan_rutins`, `k3_jadwal_on_calls` di-drop (menunya sudah dihapus sebelumnya; hanya seeder dummy yang masih menulis). Model, bagian DummyK3Seeder dan sumber SLA yang menunjuk tabel tersebut ikut dihapus (sumber itu selalu kosong, jadi angka SLA tidak berubah). Semua tabel Pengusahaan K3 masih dipakai. | migrasi `2026_12_11_115512_drop_unused_k3_tables`, `SlaCatalog`, `DummyK3Seeder` |
| 2026-12-11 | **Rapikan tabel Input Pengusahaan K3**: input polos di tabel `excel-sheet` kini punya jarak 0.5rem dari garis sel, sehingga teks tidak menempel ke border (berlaku di semua tabel excel-sheet; input yang sudah punya padding sendiri tidak berubah). Chip ringkasan berwarna-warni di kartu filter Pengusahaan K3 diganti chip netral yang seragam, dan warna merah hanya untuk angka masalah. | `resources/css/app.css`, halaman `pengusahaan/k3/*` |
| 2026-12-11 | **Jadwal 5S5R PdM: satu baris pelaksana**: bulan lama yang tersimpan per-S (Ringkas/Rapi/Resik/Rawat/Rajin, 5 baris) kini ditampilkan sebagai satu baris pelaksana (OFFICER PdM & Matlev) dengan RENCANA/REALISASI, sama seperti unit lain, di halaman, PDF dan Laporan PdM. Rencana dan realisasi digabung, PIC pertama dipakai, target = target terbesar. Realisasi tetap otomatis dari Input Checklist 5S5R. Database tidak diubah sampai jadwal disimpan ulang. | `PdmJadwal5s5r::collapseLegacyRows`, `Pdm\Program5s5rController`, `PdmJadwalPersonnelTest` |
| 2026-12-11 | **Input Checklist 5S5R PdM mengikuti format checklist PdM**: input tidak lagi berupa rekap rencana/realisasi. Kini kop "Laporan Project Sentral {Unit}" / "Laporan Inspeksi Checklist 5S5R Predictive Maintenance (PDM)", A. Identitas (Nama Pembangkit, Tanggal Pelaksanaan, Waktu, PIC PDM), B. Penilaian 5S5R per Ringkas/Rapi/Resik/Rawat/Rajin dengan item baru sesuai format PdM, kolom Standar (centang), Temuan, Tindak Lanjut, Eviden, dan akumulatif Item / Sesuai Standar / A. Kinerja. Tanggal Pelaksanaan otomatis menjadi realisasi Jadwal 5S5R PdM. Masuk Laporan PdM (versi dokumen 8, tekan Muat Ulang untuk laporan yang sudah tersimpan) dan Rekap 5S5R K3. Data lama tetap terbaca (realisasi > 0 = sesuai standar). | `App\Support\PdmForms\Checklist5s5rForm`, `PdmForm::upgradeRow`, `PdmFormDocuments`, `K3DivisionFeed`, `Pdm\DocumentController`, `PdmFormInputTest` |
| 2026-12-16 | **Draft otomatis untuk input Patrol Check, 5S5R dan Logsheet**: isian yang belum disimpan, termasuk foto eviden yang sudah dipilih, otomatis tersimpan sebagai draft di perangkat (browser, per akun, halaman, unit, periode, mesin/entri). Saat halaman dibuka lagi draft dipulihkan dengan pemberitahuan "Draft dipulihkan"; tombol **Buang Draft** kembali ke data tersimpan; setelah **Simpan** draft terhapus. Berlaku di Patrol Check & 5S5R semua bagian (Operasi, Pemeliharaan, K3, PdM, Logistik) serta tabel dan dialog jam Logsheet Operator. Data di server tidak berubah sampai Simpan; status "Draft" lembar logsheet (tersimpan, belum dikirim) tetap seperti sebelumnya. | `resources/js/hooks/use-input-draft.ts`, `components/input-draft-notice.tsx`, halaman input terkait |
| 2026-12-16 | **Logsheet PLTD Wua-Wua: kolom CAP**: kolom CAP (Charge Air Pressure, bar) ditambahkan di grup Charge Air, tepat di samping Engine Inlet, pada Logsheet 1 (Mesin) template MaK PLTD Wua-Wua. Ikut tampil di halaman, PDF dan Excel logsheet. Kolom dan data lain tidak berubah. | migrasi `2026_12_16_010903_add_cap_charge_air_to_mak_pltd_wua_wua_logsheet`, `LogsheetMakTemplateTest` |
| 2026-12-16 | **Patrol Check Pemeliharaan: alur temuan seperti Operasi**: saat item diberi T (tidak normal), muncul panel temuan berisi pilihan Tindak Lanjut FLM (Non Rutin)/CM (Abnormal/Gangguan), alasan/tindakan awal, dan eviden foto per item per tanggal. Di HP panel tampil di bawah item; di desktop tampil sebagai daftar "Temuan Tidak Normal" di bawah tabel. Tindak lanjut wajib dipilih sebelum menyimpan, kecuali T lama yang tersimpan sebelum fitur ini ada. Eviden foto bulanan tidak lagi tampil di halaman daftar HP; tetap ada di akhir form. Temuan ikut tercetak di PDF (tabel TEMUAN TIDAK NORMAL) dan ikut draft. Saat sel diubah kembali ke N, temuan dan fotonya dihapus. | kolom `har_lembar_rows.findings`, `PatrolCheckPemeliharaanLembar::sanitize/hasFindings`, `LembarController`, `lembar-page.tsx`, `har/lembar/pdf.blade.php`, `LembarTest` |
| 2026-12-16 | **Logbook Mutasi Harian Tim Pemeliharaan terisi & tersimpan otomatis**: seluruh input Pemeliharaan pada tanggal itu ditarik ke logbook tanggal tersebut. **Job rutin** berasal dari Patrol Check Pemeliharaan (jumlah item dan temuan T beserta FLM/CM), Patrol Check Parameter, Program 5S5R, Inspeksi P0–P5, Daily Meeting, dan Cek Material. **Job non rutin** berasal dari Laporan Kegiatan, Aktivitas Pemeliharaan, Work Order, Service Request, Laporan Gangguan, dan Abnormal/Gangguan. Logbook baru otomatis berisi absensi staf Pemeliharaan (keterangan "Hadir (masuk HH:MM)" dari absen masuk) dan daftar APD. Baris tarikan bertanda Otomatis, hanya baca, dan diperbarui mengikuti sumbernya; baris yang diketik manual tidak pernah diubah. Tersimpan otomatis setiap jam lewat `har:sync-logbook-mutasi` (hari ini dan kemarin) dan setiap kali halaman dibuka (hari ini dan tanggal yang dibuka). Hari tanpa kegiatan tidak dibuatkan logbook. | `App\Services\Har\HarLogbookAutoFill`, `SyncHarLogbookMutasi`, `routes/console.php`, `LogbookMutasiController`, `LogbookMutasiTest` |
| 2026-12-16 | **Jenjang approval Laporan Project diperbarui (Operasi, Pemeliharaan, K3, PdM, Logistik)**: tidak ada lagi Staf/Office maupun PIC PDM. Laporan **disusun oleh Koordinator** divisi (tercatat dan bertanda tangan saat diajukan), lalu **disetujui oleh Project Leader** (tombol Setujui), kemudian **diketahui oleh Team Leader** sesuai modul dan **Manager UL** (tombol Ketahui; Manager UL tahap akhir → FINAL). Lembar Pengesahan berformat 2×2: kiri atas Project Leader, kanan atas Koordinator, kiri bawah TL, kanan bawah Manager UL. Tanda tangan di dalam laporan: Project Leader (kiri) dan Koordinator (kanan). Panel laporan kini menampilkan kartu **Jenjang Approval** bernomor 1–4 (penanda tangan, peran, status Selesai/Sedang menunggu/Belum). Status, tombol, notifikasi dan kotak Persetujuan memakai istilah baru. Laporan yang sudah diajukan sebelum perubahan tetap selesai dengan jenjang lama. Laporan Pengusahaan tidak berubah. **Semua halaman jadwal** (PDF) kini bertanda tangan Project Leader (kiri, Disetujui Oleh) dan Koordinator divisi (kanan, Disusun Oleh); Jadwal Harian PdM disetujui Project Leader, kolom Mengetahui TL di Patrol Check & 5S5R PdM dihapus. | `ReportModule::pengesahanSigners/actionLabels/statusLabel`, `ReportWorkflowService`, `signature-block.blade.php`, `reports/partials/jadwal-signatures.blade.php`, `PdmJadwalSigners`, `EventNotifier`, `ApprovalInbox`, `report-workflow-panel.tsx`, `approval-inbox.tsx`, `ReportWorkflowTest`, `JadwalSignaturesTest` |
| 2026-12-16 | **Laporan Kegiatan Pemeliharaan per pembangkit**: Harmes, Harlist dan Koordinator Pemeliharaan kini hanya melihat dan memilih data serta mesin pembangkit tempat mereka ditugaskan (mis. PLTD Poasia tidak melihat Poasia Containerized). Halaman menampilkan keterangan "Data & pilihan mesin: …". Akses ke seluruh UL tetap untuk TL (dan pemegang `har.pengusahaan.view`: Staf, Manager). Menyimpan hanya mengganti entri pembangkit sendiri; entri pembangkit lain tidak tersentuh. Setiap entri menyimpan unit asalnya (`source_unit_id`); data lama diisi otomatis dari nama mesin (bila nama sama di beberapa unit, dipakai unit entri itu). Entri tanpa unit hanya terlihat oleh TL. | migrasi `add_source_unit_id_to_har_laporan_kegiatans_table`, `Har\LaporanKegiatanController::ownUnitIds/sourceUnit`, `laporan-kegiatan/index.tsx`, `LaporanKegiatanTest` |
| 2026-12-16 | **Resume Statistik: kepatuhan input per pegawai + PDF**: setiap pegawai kini terlihat apa yang wajib diinput dan tidak diinput. **Jadwal**: semua tugas dari halaman jadwal tiap bagian yang ditugaskan kepadanya (per tanggal, sampai hari ini) dihitung diinput / tidak diinput / hari ini, per jenis jadwal, beserta daftar tanggal & jadwal yang tidak diinput. **Operator**: setiap jam baca logsheet mesin unit di dalam shift yang dijalani (Jadwal Shift) setelah jam terkunci — jam kosong per tanggal, shift, mesin dan lembar (jam mesin tidak beroperasi tidak diwajibkan); dan **status mesin tidak tercatat** (mesin tanpa status sama sekali dalam satu shift). Ringkasan tampil di kartu tiap pegawai, rincian untuk pegawai terpilih (dimuat belakangan agar halaman tetap cepat). Tombol **Unduh PDF** menghasilkan resume A4 hitam-putih: ringkasan, kegiatan, kepatuhan jadwal, logsheet & status mesin, realisasi harian. Operator hanya dapat mengunduh resume miliknya. | `App\Services\Operator\ResumeCompliance`, `ResumeController::pdf` (route `operator.resume.pdf`), `operator/resume-pdf.blade.php`, `operator/resume/index.tsx`, `ResumeStatistikTest` |
| 2026-12-18 | **Master pelumas PLTD Langara**: jenis pelumas PLTD Langara diperbarui sesuai data user: MEDITRAN SX40W/15 CH-4 (drum), MEDITRAN SXPLUS40/15 CI-4 (drum), MEDITRAN SAES40 (drum) dan MEDITRAN TRAFOLUBE A (liter), urut paling atas. "Meditran SX 15W/40 CH-4" dan "TravoLube A" diganti nama di tempat sehingga riwayat Pemakaian Pelumas dan relasi mesinnya tetap; dua jenis lainnya ditambahkan. Jenis pelumas lain unit tidak diubah (tetap aktif, dapat dinonaktifkan di Master Data). | migrasi `seed_langara_lubricant_master`, `LangaraLubricantMigrationTest` |
| 2026-12-17 | **Barcode QR Audit & Metadata Sumber Data di Sudut Kertas Seluruh Laporan PDF**: seluruh ekspor/pratinjau PDF (**Laporan Project**, **Laporan Pengusahaan**, **Laporan UL**, **Logsheet Operator**, Lembar Mutasi, SLA, Resume, Jadwal, Formulir, Berita Acara, dsb.) kini otomatis diberi **barcode QR kecil di ujung kanan bawah setiap halaman kertas** (`AuditQrPdf`, `DocumentAuditQrService`) melalui middleware `StampDocumentAuditQr` (berkas lampiran mentah `report-attachments.file` dikecualikan; watermark `DRAFT`, orientasi campuran, & footer tetap terjaga). Saat dipindai atau diklik, barcode membuka halaman audit publik terproteksi HMAC `/verifikasi-dokumen/{code}/{token}` (`DocumentAuditVerificationController`, `reports/document-audit-verify.blade.php`) yang memuat identitas dokumen, pencetak/pengunduh, status pengesahan/review, daftar akun penginput (nama, email akun, waktu input WITA), rincian sumber data (mis. mesin/pembacaan Logsheet, unit cakupan Laporan UL/Pengusahaan, lampiran), serta riwayat `activity_logs` dari tabel baru `document_audit_snapshots`. | `DocumentAuditSnapshot`, `DocumentAuditQrService`, `DocumentAuditCollector`, `AuditQrPdf`, `StampDocumentAuditQr`, `DocumentAuditVerificationController`, `DocumentAuditQrTest` (§11, §13, §17) |
| 2026-12-20 | **Perbaikan lingkup akses TL: hanya unit masing-masing, merangkap untuk containerized** (menggantikan aturan 2026-12-02): (1) **TL Operasi & TL Pemeliharaan** di unit induk UL hanya mengakses unitnya sendiri; bila UL itu punya unit **containerized** (tanpa TL), keduanya **merangkap** sebagai TL unit tersebut, termasuk menyetujui pengajuan absensi dan melihat serah terima Lembar Mutasi, bersama Project Leader (`AccessControl::CONTAINERIZED_TEAM_LEADERS`). (2) Unit dengan **TL Ophar** sendiri terpisah penuh: TL PLTD Wua-Wua tidak mengakses PLTD Langara dan sebaliknya. (3) **Halaman input Pengusahaan Operasi & Pemeliharaan** kini per lingkup TL: UL Wua-Wua, Bau-Bau, dan Kolaka terbagi menjadi unit induk dan tiap unit ber-TL Ophar; menyimpan data satu unit tidak lagi menghapus atau menimpa data unit lain. UL Poasia tetap satu tabel (PLTD Poasia + Containerized). Admin UL & Super Admin memilih unitnya di filter; Manager UL dan akun UP yang hanya membaca tetap melihat gabungan UL. (4) **Tidak berubah**: Laporan per bidang tetap satu dokumen per UL, halaman Pengusahaan K3 tetap per UL, dan penanda tangan laporan unit containerized tetap Project Leader. Tes `TeamLeaderUlScopeTest`, `Operasi/PengusahaanTlScopeTest` (§4) · Migrasi `move_har_laporan_kegiatans_to_tl_ophar_units`: Log Kegiatan Pemeliharaan milik unit ber-TL Ophar yang tersimpan di unit induk UL dipindahkan ke unit itu agar tetap terlihat oleh TL Ophar & Harmes-nya |
| 2026-12-20 | **Logsheet CBM per mesin PLTD Langara**: templat logsheet MAN #1, MAN #2, CATERPILLAR, CUMMINS #1 & #2, dan MITSUBISHI #1 & #2 mendapat dua lembar baru yang diisi **setiap jam** (01:00–24:00): **Logsheet CBM 1 (Operasi & Panel)** dan **Logsheet CBM 2 (Temperatur)** (MITSUBISHI: CBM 1 Temperatur, CBM 2 Panel & Generator), dengan kolom sesuai formulir CBM unit (MAN #1 18+18 kolom, MAN #2 18+21, CATERPILLAR 18+14, CUMMINS 18+16, MITSUBISHI 30+24) dan baris **MAX / MIN** di bawah tabel (halaman, PDF, Excel). Lembar logsheet lama tidak berubah; beban CBM disimpan terpisah (`CBM_LOAD`), sehingga Beban Tertinggi dan Jam Mesin tetap membaca logsheet utama. Pengaturan lembar baru **Baris MAX / MIN** (`min_max`) di Template Form Mesin. **Templat unit lain tidak berubah.** Migrasi `add_cbm_logsheet_to_pltd_langara_templates`. Tes `Operator/LogsheetCbmLangaraTest` |
| 2026-12-20 | **Jabatan TL Ophar tercetak "TL Operasi B" di seluruh laporan**: semua laporan (PDF, Excel, pratinjau/editor laporan, alur persetujuan di halaman laporan, halaman verifikasi QR) menulis jabatan TL Ophar sebagai **TL Operasi B**, termasuk dokumen yang sudah tersimpan dengan teks lama. **Hanya teks cetak**: nama role (TL Ophar), jabatan di Master Pegawai & akun (`Team Leader Ophar`), hak akses, penanda tangan, dan alur persetujuan tidak berubah; tidak ada data yang ditulis ulang. Teknis: `EmployeePosition::reportLabel()` / `reportText()`, `ReportSignatories::positionLabel()`, `App\Support\ReportPdf` (semua PDF). Tes `Reports/TlOpharStructureTest` |
| 2026-12-20 | **Perbaikan panel peringatan logsheet di HP**: daftar lembar yang belum diisi tidak lagi melebar melewati layar, sehingga halaman tidak bisa digeser ke samping; nama lembar, interval, dan batas waktu turun ke baris berikutnya bila panjang. Tampilan desktop tetap |
| 2026-12-20 | **Isi Otomatis Jadwal Shift menyesuaikan isian** (melengkapi aturan 2026-11-26): (1) **cukup 1 hari**: hari kosong diisi mengikuti isian itu; arah putaran diambil dari isian lain bulan ini, lalu jadwal nyata bulan lalu, lalu pola master (master didahulukan bila diubah sesudah jadwal bulan lalu diisi); (2) **isian yang sudah ada tidak diubah**, termasuk baris yang sudah penuh dan baris Non Shift; koreksi satu tanggal hanya mengubah tanggal itu; mengisi ulang tanggal 1 pada baris penuh menyusun ulang baris itu beserta rekan seregu yang jadwalnya persis sama; (3) **regu tanpa Leader Shift** mengikuti jadwal yang dipakai terbanyak anggotanya; (4) regu yang belum diisi digeser hanya bila bertabrakan shift dengan regu yang sudah diisi; (5) **bulan lain dan unit lain tidak pernah ditulis**, bulan lalu hanya dibaca. Teknis: `App\Services\Operator\ShiftSchedulePlanner`. Tes `Operator/JadwalShiftAutoFillTest` |
| 2026-12-21 | **Panel jenjang approval di halaman dokumen laporan dirapikan (semua modul)**: satu jenjang tampil jelas selebar panel (mendatar di desktop, menurun di HP) berisi tahap, jabatan, nama, status & waktu, catatan, dan "x dari y tahap selesai". Tidak ada lagi area kosong: pratinjau PDF langsung dimuat saat halaman dibuka, area tunggu terisi kerangka lembar + progres, mode Teks/Excel menyusul di latar. Alur, hak, dan tombol persetujuan tidak berubah |
| 2026-12-21 | **Render PDF laporan ±2× lebih cepat dan berkas lebih kecil** (semua laporan; rincian & hasil ukur di 9.2): CSS per bagian, logo tanpa transparansi, gambar kembar disimpan sekali, maks. 8 pekerja, pemeriksaan status/berkas lewat tautan bertanda tangan. Render di server lokal Windows (`php artisan serve`) yang gagal karena variabel sistem tidak diteruskan ke proses latar juga diperbaiki |
| 2026-12-21 | **Resume Statistik Operasi mendatar dengan grafik 3D yang langsung terbaca**: satu lembar A4 landscape berisi kalimat kesimpulan, busur 3D rata-rata capaian, dan batang 3D capaian setiap kegiatan (persen + realisasi/target), lalu tabel dan tanda tangan. Warna = status: hijau Baik (≥ 90%), kuning Cukup (60–89%), merah Perlu perhatian (< 60%), abu-abu Tidak dijadwalkan. Dokumen yang sudah disimpan memakai lembar baru setelah **Muat Ulang dari Data** |
| 2026-12-21 | **Tanda kehadiran Jadwal Shift di Laporan Operasi dibuat dominan**: tanda kini berupa pita warna penuh di bawah kode shift (✔ hijau hadir, ✔ kuning terlambat, ✘ merah tidak hadir, ● ungu di luar jadwal); bila lebih dari 20 orang, Non Shift mulai di lembar sendiri dengan judul kolom berulang. Halaman Jadwal Shift operator tidak berubah |
| 2026-12-21 | **Unduh Excel laporan = tampilan PDF** (semua modul): huruf, ukuran, warna, garis, logo, grafik, dan sampul mengikuti PDF; setiap lembar punya sheet sendiri dari Sampul sampai akhir dengan warna tab berbeda; Daftar Isi bertaut ke sheet. Lampiran yang hanya digabung ke PDF (lembar harian Patrol Check/5S5R, dokumen pendukung) tetap hanya ada di PDF. Ikut dibetulkan: teks kode yang tercetak di catatan Laporan 5S5R Operasi dan judul "REALISASI" yang terpotong di Resume Pemeliharaan |
| 2026-12-21 | **Form Inspeksi K3 tercetak sebagai teks biasa**: Tim Pemeriksa tampil sebagai daftar nama ("Dedi Kurniawan, Mahnan"), bukan kode mentah; kolom Nilai form Isi P3K tampil "2 per kotak" bila semua kotak sama, atau rincian "P3K-1: 2, P3K-2: 1" bila berbeda (PDF, Excel, dan halaman input). Data tersimpan tidak diubah; Pemeriksaan Isi P3K di Pengusahaan K3 tetap terisi otomatis, juga setelah nilai diedit di halaman |
| 2026-12-21 | **Barcode log aktivitas dihapus dari dokumen SLA** (SLA per divisi & Laporan SLA Gabungan): PDF SLA tidak lagi diberi barcode QR audit di sudut kanan bawah dan tidak lagi dicatat di `document_audit_snapshots`. Laporan dan formulir lain tetap memakainya, termasuk PDF laporan yang dibuka lewat tautan cepat render latar |
| 2026-12-21 | **Tombol Excel & PDF seragam di seluruh menu Akses Pengusahaan** (Operasi, Pemeliharaan, Logistik, K3 & Keamanan): tombol tidak lagi berada di header; semua tombol halaman ada di ujung kanan kartu filter dengan urutan tetap: tombol halaman (Tarik Data, Reset, Simpan), lalu **Excel**, lalu **PDF** (`ExportActions`). Excel dibentuk dari halaman yang dicetak rute PDF (`?layout=1`, middleware `ExportPdfLayout`), jadi isinya dan tampilannya sama dengan PDF. Menu yang sebelumnya belum punya PDF kini punya: 22 menu K3 (`k3.pengusahaan.pdf`), Jam Pembangkit, Work Order, Service Request, Rencana & Realisasi, Laporan Kegiatan Pemeliharaan, dan FLM dari Operator (`har.flm-operasi.pdf`). "Pratinjau PDF" dan "Unduh" menjadi satu tombol PDF (terbuka di tab baru); tombol "Cetak" browser diganti PDF. File memuat data tersimpan; perubahan yang belum disimpan diberi peringatan. Teks rusak ("â€”") di halaman K3 diperbaiki. PDF **Input Logistik** tidak lagi terpotong di kanan (kolom ILT, ROP, RoQ kini tercetak) dan pasangan baris RENC/REAL di **Time Frame K3** tidak lagi terpisah halaman. Tampilan HP tidak berubah. Tanpa migrasi. |
| 2026-12-21 | **Ubah Kehadiran Jadwal Shift tanpa modal (Super Admin)**: di mode "Ubah Kehadiran" Super Admin memilih ✓ Hadir atau ✗ Tidak Hadir, lalu cukup klik satu sel atau seret kursor melewati banyak sel; semua sel yang dilewati disimpan sekaligus (route baru `operator.absensi.presence-batch`, `AbsensiController::updatePresenceBatch`). Hadir hanya mengisi sel P/S/M yang tanggalnya sudah lewat/hari ini dan belum ada absen (jam masuk/pulang dari shift terjadwal, catatan "Diubah manual oleh Super Admin"); absen yang sudah ada (termasuk terlambat) tidak ditimpa. Tidak Hadir menghapus absen. Sel lain diberi kursor terlarang. Klik kanan tetap membuka modal untuk isi jam / terlambat / catatan. Isian jadwal yang belum disimpan tetap ada di layar. Tampilan HP tidak berubah. Uji: `tests/Feature/Operator/AbsensiTest.php` (2 uji baru). |
| 2026-12-21 | **Jadwal Pelaksanaan 5S 5R Pemeliharaan** (Akses 1 — Jadwal Pemeliharaan) ditambahkan: tabel baru `har_jadwal_5s5rs` (migrasi `2026_12_21_032411`), halaman `har/jadwal/program-5s-5r` (route `har.jadwal.program-5s-5r.{index,store,pdf}`), Excel, Cetak, dan PDF, kartu di menu Jadwal Pemeliharaan, menu HP Koordinator, serta Monitoring Input. **Terhubung dengan Input Program 5S 5R Pemeliharaan**: tanggal yang punya isian program atau foto eviden otomatis tercentang di baris Realisasi (`JadwalRealisasiSync::har5s5rDays`, juga di PDF); tombol "Buka Input 5S 5R" di jadwal. **Panel pemberitahuan** (`ScheduleCatalog` `har:5s-5r`): simpan jadwal memberi notifikasi "jadwal baru" ke PIC; tanggal rencana menjadi tugas (pengingat berulang) PIC, atau semua Harmes/Harlist unit bila PIC kosong, dengan tombol "Isi Program 5S 5R" ke tanggal itu; tugas otomatis selesai setelah Input 5S 5R hari itu diisi (`ScheduleTaskTracker`). Jadwal ini juga masuk peringatan "Jadwal belum diinput". Uji: `tests/Feature/Har/JadwalProgram5s5rTest.php`. |
| 2026-12-21 | **Template Patrol Check Pemeliharaan PLTD Langara = PLTD Wua-Wua**: migrasi `2026_12_21_033543_create_har_pltd_langara_patrol_check_template` menyalin item template `pltd-wua-wua` (18 tindakan perawatan, label TINDAKAN PERAWATAN) menjadi template sendiri `pltd-langara` ("PLTD Langara"), lalu memasangnya ke 7 mesin PLTD Langara (unit `PLTD-LANGARA`) yang sebelumnya memakai template bawaan Containerized/Cummins (29 item). Template sendiri agar Langara dan Wua-Wua bisa diubah terpisah di menu Template Patrol Check. PLTM Langara, PLTD Wua-Wua, Poasia, dan unit lain tidak berubah. Bulan yang sudah tersimpan (Okt–Nov 2026) tetap tampil dengan format lamanya, tidak ada data yang diubah. Uji: `tests/Feature/Har/PatrolCheckTemplateTest.php`. |
| 2026-12-21 | **Isian lama Patrol Check Pemeliharaan PLTD Langara dipindah ke item baru** (permintaan user): migrasi `2026_12_21_035623_align_pltd_langara_patrol_check_pemeliharaan_rows_to_new_template` mengubah bulan tersimpan format lama 29 item (Okt & Nov 2026, 7 mesin) menjadi 18 item template `pltd-langara`. Tanggal yang terisi tetap sama dan semua item bernilai N (data lama tidak punya T/temuan; bila ada T dipetakan ke item baru seperti konversi Wua-Wua). Baris lama dicadangkan ke `storage/app/private/migration-backups/`. Hanya unit PLTD-LANGARA; bulan yang sudah format baru dilewati. Uji: `tests/Feature/Har/PatrolCheckTemplateTest.php`. |
| 2026-12-21 | **Lembar Mutasi: semua operator bisa menyerahkan dan menerima** (sebelumnya hanya Leader Shift, keputusan 2026-10-30). `MutasiController::writes()` = izin `operator.mutasi.write`; `ApprovalInbox::receivesMutasi()` = izin itu (bukan read-only), sehingga menu Persetujuan terbuka untuk operator penerima; notifikasi "menunggu penerimaan" (`EventNotifier::mutasiHandedOver`) dikirim ke semua operator unit itu dari regu lain (bukan hanya Leader Shift) + Project Leader. Aturan tetap: regu penerima ≠ regu penyerah, lembar terkunci setelah diterima, Koordinator/TL/Manager tetap lihat saja. Pengingat "serahkan mutasi" 1 jam sebelum shift berakhir tetap ke Leader Shift. Uji: `tests/Feature/Operator/MutasiTest.php`, `tests/Feature/Reports/ApprovalInboxTest.php`, `tests/Feature/Reports/SuperAdminApprovalsTest.php`. |
| 2026-12-21 | **Lembar Mutasi: pengingat ke semua operator + keterangan "mewakili Leader Shift"**. Pengingat serahkan mutasi (panel + push, 1 jam sebelum shift berakhir sampai 2 jam sesudahnya, `MutasiHandoverReminders`) kini untuk semua operator yang terjadwal hadir di shift itu, bukan hanya Leader Shift; berhenti untuk semua begitu lembar diserahkan siapa pun. Kolom baru `operator_mutasis.penyerah_mewakili` / `penerima_mewakili` (migrasi `2026_12_21_040548`): saat Serahkan / Terima dilakukan oleh yang bukan Leader Shift regu itu, tersimpan "Leader Shift Regu D (Nama)" (`OperatorMutasi::standInFor`; tanpa nama bila regu belum punya Leader Shift). Keterangan "mewakili Leader Shift …" tampil di halaman Lembar Mutasi (kotak serah terima, form kertas, banner menunggu penerimaan, riwayat), PDF, Excel, halaman verifikasi QR, notifikasi serah/terima, inbox Persetujuan, dan teks pengingat. Operator non-leader diberi pemberitahuan sebelum menekan Serahkan / Terima. Simpan draf tidak mengisi kolom ini. Uji: `tests/Feature/Operator/MutasiTest.php`, `tests/Feature/Notifications/MutasiHandoverRemindersTest.php`. |
| 2026-12-21 | **Kepatuhan & Pengawasan: nama yang tidak patuh + cek Start Stop sebelum menyebut "tidak input"**. Halaman `/monitoring/kepatuhan` kini dibuka dengan tabel polos **"Siapa yang Belum Patuh"** (`components/monitoring/kepatuhan-violators.tsx`): satu baris per regu (nama Leader Shift + anggota) atau per orang (PIC tugas / koordinator), unit, regu & shift, jumlah temuan per kategori (Logsheet, Lembar Mutasi, Tugas Jadwal, Buat Jadwal), total, dan rincian; diurutkan dari temuan terbanyak. Penunjukan nama oleh `App\Services\Dashboard\ComplianceResponsibility`: logsheet → regu yang terjadwal di shift jam kosong (Jadwal Shift P/S/M, malam sebelum 08:00 milik tanggal sebelumnya); mutasi → regu penyerah (belum diterima → regu shift berikutnya); tugas jadwal → PIC/regu, tanpa PIC → "Tim X (tanpa PIC)"; jadwal belum dibuat → koordinator. Tanpa Jadwal Shift → baris "Jadwal Shift belum diisi". Tabel logsheet & mutasi di bawahnya kini memakai kolom **Penanggung Jawab** (shift · Regu X — Leader Shift, anggota). **Logsheet**: sebelum jam kosong disebut "tidak input", `SuperAdminOversight` mengecek **Start Stop Engine** — jam saat mesin tercatat stop (event terakhir ≤ jam itu adalah stop) tidak dihitung kosong; bila semua jam kosong ternyata mesin stop → kategori baru **`stop_tanpa_status` "Mesin Stop (Start Stop) — Status Belum Diperbarui"** dengan keterangan stop/start dan tautan *Cek Start Stop*. **Pengecualian**: jam lembar yang di template-nya punya `fill_statuses` RSH (CCR 2 Mirrlees PLTD Poasia; juga lembar Beban Mesin & Penyulang PLTD Langara) tetap dihitung kosong walau mesin stop. Dashboard Super Admin tidak membangun daftar nama (`violators` null). Tanpa migrasi. Test: `SuperAdminOversightTest::test_kepatuhan_checks_start_stop_and_names_the_regu_on_duty`. |
| 2026-12-21 | **Menu Laporan (Project Leader) lebih padat di desktop**. `/laporan` (`pages/laporan/index.tsx`) tidak lagi menampilkan satu kotak per modul berisi kartu setengah lebar (separuh layar kosong); di desktop seluruh laporan tampil dalam **satu tabel**: Modul (sel menggabung baris laporannya + tautan *Resume Bulanan*) · Laporan · Jenis (Laporan Project / Divisi) · Status · Aksi (Buka Dokumen, PDF, Unduh, Lampiran). Tampilan HP (`useCompactLayout`) tetap kartu seperti sebelumnya. Data, tombol & tautan tidak berubah (frontend saja). Test: `LaporanHubTest`, `LaporanHubExportTest` lulus. |
| 2026-12-21 | **Unit baru UP Kendari + role Pegawai UP Kendari (non-shift)**. Migrasi `2026_12_21_104253_create_up_kendari_unit_and_pegawai_up_role` membuat unit **UP Kendari** (`UP-KENDARI`, tipe baru `UnitType::Up` "UP", tanpa mesin, tanpa UL, `operator_pengusahaan` nonaktif, radius absensi 300 m; dibuat hanya bila database sudah berisi unit) dan role sistem **`pegawai_up` "Pegawai UP Kendari"** (lingkup Unit, termasuk `RoleName::nonShiftPresensiRoles()`, izin default hanya `operator.presensi` + notifikasi). Akun pegawai **tidak dibuat** — admin memindahkan akun/pegawai dari unit lain lalu memberi role ini dengan unit UP Kendari. Menu: Absensi, Pengajuan Absensi (cuti/sakit/izin, dll.), Resume Saya (sidebar desktop: grup "Absensi"; HP: shell `up-kendari` berisi NON_SHIFT_ATTENDANCE_MENUS). Unit ini nantinya mengelola data & laporan dari berbagai unit dengan jadwal, inputan & format laporan sendiri — **menyusul**. Sebelum dipakai: Super Admin mengisi **Lokasi Absensi** unit UP Kendari dan **Jadwal Non-Shift** pegawainya; penyetuju pengajuan absensi untuk unit ini belum ditetapkan (sementara Super Admin). Test: `tests/Feature/Operator/PegawaiUpKendariTest.php`. |
| 2026-12-21 | **Impor logsheet PLTD Wua-Wua 1–8 Desember 2026 dari Excel unit** (`DESEMBER 2026.xlsx`, sheet 01–08 = tanggal 1–8). Hanya **data** — struktur tabel, template `mak-pltd-wua-wua` & parameternya tidak diubah. Migrasi `2026_12_21_105605_import_pltd_wua_wua_logsheet_desember_2026_tanggal_1_8` membaca `database/migrations/data/pltd_wua_wua_logsheet_2026_12_01_08.json` (hasil ekstraksi Excel per kode parameter): mesin MAK #1–#5 unit `PLTD-WUAWUA` saja. Jam yang ada datanya (≥ 5 nilai) → status **OPS** + bacaannya; jam tanpa data → **RSH (standby)**; MAK #1 tanpa data → RSH seluruh 8 hari. Baris "24:00" Excel = 00:00 hari berikutnya (dipakai hanya bila 00:00 kosong). Sel nyasar/hanya arus pompa (< 5 nilai) tidak diimpor. CAP dari kolom Charge Air (cadangan: kolom CAP halaman 1). Teks seperti "5,0"/"6..5"/"1.5/1.3" dibaca sebagai angka pertama; "-" diabaikan. Data operator yang sudah ada **tidak ditimpa** (bacaan & status jam yang sudah ada tetap); logsheet baru berstatus *submitted* dengan nama "Impor Excel Desember 2026". Backup logsheet yang tersentuh ke `storage/app/private/migration-backups`. Production: cukup `php artisan migrate`. Test: `LogsheetImportWuaWuaDesemberTest`. |
| 2026-12-21 | **Impor Start Stop Engine PLTD Wua-Wua 1–8 Desember 2026** dari rekap unit (`star stop msin.xlsx`). Hanya **data** (tabel `operator_start_stops` tidak diubah). Migrasi `2026_12_21_105937_import_pltd_wua_wua_start_stop_desember_2026_tanggal_1_8` berisi 23 baris (MAK #2–#5; MAK #1 tidak jalan 1–8 Des): run yang stop di hari yang sama — atau keesokan hari sebelum jam start-nya — jadi satu baris; run lebih panjang dipecah jadi baris **start** di tanggal start dan baris **stop** di tanggal stop; run yang masih jalan setelah 8 Des hanya baris start-nya. Stop dengan keterangan trip/kerusakan ("Patah baut injection pump cyl 4", "Trip tanpa indikasi") = **gangguan** (masuk Jumlah Kali Gangguan). CBG on/off tidak ada di rekap. Baris yang sudah ada (mesin, tanggal, start & stop sama) tidak ditambah lagi; tidak ada data yang diubah/dihapus; rollback hanya menghapus baris impor. Production: `php artisan migrate`. Test: `StartStopImportWuaWuaDesemberTest`. |
| 2026-12-21 | **Kepatuhan & Pengawasan: ekspor Excel, PDF & salin pesan WhatsApp.** Route baru `GET /monitoring/kepatuhan/pdf` (`monitoring.kepatuhan.pdf`, `MonitoringController::kepatuhanPdf`, akses sama dengan halaman: `kepatuhan` capability) mencetak A4 landscape `resources/views/monitoring/kepatuhan-pdf.blade.php` dengan filter halaman (unit, Unit Layanan, bulan, rentang 7 hari/sebulan): ringkasan, (1) Siapa yang Belum Patuh — regu/Leader Shift, anggota, jumlah per kategori, shift, contoh temuan, (2) Logsheet & status mesin + penanggung jawab, (3) Lembar Mutasi tertunda, (4) Tugas terjadwal belum diinput, (5) Koordinator belum membuat jadwal. Excel = halaman PDF yang sama (`?layout=1`, komponen `ExportActions`). Tombol **Salin WhatsApp** (`resources/js/lib/kepatuhan-whatsapp.ts`) menyalin pesan berformat WhatsApp (*tebal*/_miring_): unit, periode, daftar belum patuh (maks. 30, sisanya "dan N lainnya"), ringkasan temuan, tautan halaman. Desktop: Salin WhatsApp · Excel · PDF di ujung kanan kartu filter; ponsel: Pratinjau PDF · Unduh · Salin WhatsApp di header. Data & tampilan lain tidak berubah. Test: `SuperAdminOversightTest::test_kepatuhan_pdf_and_excel_name_who_did_not_comply`. |
| 2026-12-21 | **Pesan WhatsApp Kepatuhan diubah menjadi pengingat yang sopan.** Judul "PENGINGAT KELENGKAPAN INPUT", salam sesuai jam (Selamat pagi/siang/sore/malam Bapak/Ibu rekan-rekan), kalimat "Dengan hormat … mohon bantuannya untuk dapat dilengkapi". Tidak memakai kata patuh/tidak patuh; tiap regu/orang menyebut apa yang belum diisi: *Logsheet belum diinput*, *Lembar mutasi belum dibuat/diserahkan/diterima*, *Tugas terjadwal belum diinput*, *Jadwal bulanan belum dibuat*, lalu shift (urut Pagi, Sore, Malam, tanpa angka). Ditutup ucapan terima kasih dan tautan detail. Bila semua lengkap: ucapan terima kasih. PDF/Excel tidak berubah. |
| 2026-12-21 | **Broadcast WhatsApp otomatis — arsitektur & kerangka (Fonnte + cadangan).** Menu Administrasi → **Broadcast WhatsApp** (izin baru `broadcast.kelola`; Super Admin otomatis). Tab **Jadwal** (jam WITA, hari, data kemarin/hari ini, tujuan, Kirim sekarang), **Tujuan Grup** (ID grup Fonnte `…@g.us` lewat tombol Ambil daftar grup, atau nomor; unit data per grup), **Template Pesan** (format chat dengan nilai `{tanggal}` `{tanggal_panjang}` `{hari}` `{bulan}` `{tahun}` `{unit}` `{jam_kirim}` dan blok data `[[blok:key]]`, pratinjau data nyata) dan **Riwayat** (100 pesan terakhir: status, salin pesan, kirim ulang, tandai sudah dikirim manual). Pengiriman: perintah `broadcast:kirim` tiap menit (cron `schedule:run` yang sudah ada, tanpa queue worker) — jadwal yang lewat jamnya saat server mati tetap dikirim sekali di hari yang sama; satu pesan per grup per hari (tidak dobel); jeda antarpesan. **Cadangan bila diblokir:** nomor utama → nomor cadangan (FONNTE_BACKUP_TOKEN) bila nomor utama terputus/diblokir/kuota habis → bila tetap gagal, pesan berstatus *Perlu dikirim manual* dan Super Admin/pemegang `broadcast.kelola` mendapat notifikasi (lonceng + push) untuk menyalin & menempel pesan; gangguan sementara dicoba ulang 5 & 15 menit (maks. 3 kali). Token hanya di `.env` (`WA_BROADCAST_DRIVER=fonnte`, `FONNTE_TOKEN`, `FONNTE_BACKUP_TOKEN`, `FONNTE_ACCOUNT_TOKEN` opsional untuk status & kuota); default `log` = tidak mengirim (aman untuk lokal). Tabel baru: `broadcast_templates`, `broadcast_targets`, `broadcast_schedules`, `broadcast_schedule_target`, `broadcast_logs` (tabel lain tidak diubah). Blok data saat ini hanya contoh `[[blok:status_mesin]]`; blok data sebenarnya menyusul sesuai format dari user. Test: `BroadcastWhatsappTest`. |
| 2026-12-21 | **Pesan WhatsApp Kepatuhan dirinci.** Tiap regu/orang kini mencantumkan rincian per kelompok: *Logsheet belum diinput* (tanggal · mesin · jam kosong sebagai rentang per shift, mis. "Sen, 14 Des · MIRRLEES #1 · belum diinput jam 09.00 (pagi)"; satu hari kosong total ditulis "belum diinput sama sekali (24 jam)"; status mesin stop yang belum diperbarui juga disebut jamnya; mesin dengan tanggal & jam yang sama digabung satu baris), *Lembar mutasi belum lengkap* (tanggal · shift Pagi/Sore/Malam · status, sebagai regu penyerah/penerima), *Tugas terjadwal belum diinput* (tanggal · modul · nama tugas) dan *Jadwal bulanan belum dibuat* (modul · nama jadwal). Maks. 15 baris per kelompok lalu "… dan N lainnya". Data dari `ComplianceResponsibility::violators()` kolom baru `findings` (lengkap, tanpa batas 6) dan `forSlots()` kolom `hours`; tampilan tabel & PDF tidak berubah. |
| 2026-12-21 | **Resume Statistik: rincian yang belum diinput per pegawai.** Tab *Yang Tidak Diinput* kini memakai bahasa yang sama dengan pesan WhatsApp Kepatuhan. Isinya: *Logsheet belum diinput*, satu baris per hari · shift · mesin; lembar dengan jam kosong yang sama digabung, jam ditulis sebagai rentang (mis. `CCR 1 & CCR 2 jam 08.00–15.00; Lokal 04 jam 09.00, 11.00`). Lalu *Status mesin belum dicatat*, *Lembar mutasi belum lengkap* (baru, per shift yang dijalani: belum dibuat/draft sebagai regu penyerah, atau belum diterima sebagai regu penerima), *Tugas terjadwal belum diinput*, dan *Jadwal bulanan belum dibuat* (baru, untuk koordinator pada bulan berjalan). Ada tombol **Salin WhatsApp** untuk pesan pengingat pribadi yang sopan, lengkap dengan tautan. Kartu pegawai dan Ringkasan menampilkan jumlah mutasi dan jadwal bulanan. PDF Resume mendapat bagian *Lembar mutasi & jadwal bulanan*. File: `ResumeCompliance` (mutasi(), penjadwalan()), `ResumeController`, `resources/js/lib/resume-kepatuhan.ts`, `pages/operator/resume/index.tsx`, `operator/resume-pdf.blade.php`; tes `ResumeStatistikTest`. |
| 2026-12-21 | **Master feeder PLTD Langara: Munse & Langara.** Migrasi data `2026_12_21_131555_update_pltd_langara_master_feeders_munse_langara` mengganti nama feeder placeholder `Penyulang #1 PLTD Langara` menjadi **Munse** dan `Penyulang #2 PLTD Langara` menjadi **Langara** (outgoing, urutan 1–2). ID dan data bacaannya tetap. Feeder dibuat bila belum ada. Tanpa perubahan struktur tabel; unit lain tidak tersentuh; down() mengembalikan nama lama. Tes `LangaraFeederMasterMigrationTest`. |
| 2026-12-21 | **Logsheet hanya per jam, tanpa jam setengah.** `LogsheetTemplate::DEFAULT_SLOTS` (form bawaan/Cummins Containerized dan mesin tanpa template) kini 01:00–24:00 per jam; 17:30, 18:30, 19:30, 20:30 dan 21:30 dihapus. Pilihan jam di editor template (`LogsheetTemplateController::slotOptions`) kini hanya jam bulat, dan tombol "Setiap jam + beban puncak" dihapus. Penyimpanan jam setengah otomatis ditolak (validasi slot template). Sorotan jam puncak di cetak/Excel kini 18:00–21:00. Migrasi data `2026_12_21_132746_remove_half_hour_slots_from_logsheet_templates` membuang jam setengah dari template yang sudah tersimpan (time_slots dan slot tiap lembar), tanpa menyentuh data bacaan. Hasil cek data lokal: tidak ada bacaan logsheet di jam setengah. Tes `LogsheetTemplateTest`, `LogsheetTest`. |
| 2026-12-21 | **Logsheet: koreksi status mesin per jam & label jam kosong.** Di mode koreksi (TL Operasi, TL Ophar, Koordinator Operasi, Project Leader, Super Admin), setiap jam punya dropdown status mesin (komponen `Select`: OPS/RSH/FO/MO/PO/MB). Ada juga aksi *Jam kosong ditandai [status] · Terapkan* untuk menandai semua jam tanpa isian sekaligus. Jam OPS langsung bisa diisi; jam lain dikunci. Mode koreksi tidak lagi terkunci karena status mesin hari itu bukan OPS. Saat Simpan Koreksi, setiap jam yang diubah dikirim dengan statusnya (`statuses[jam]` di `operator.logsheet.sheet`); bacaan jam yang berhenti tidak dihapus. Jam tanpa isian ketika mesin tidak beroperasi menampilkan keterangan di sepanjang kolomnya (badge status + "Forced Outage · mesin tidak beroperasi"). Di HP, kartu jamnya bertuliskan "FO · mesin tidak beroperasi". Prop baru `slot_status_at` = status yang berlaku di setiap jam (`LogsheetMachineHours::statusAt`: catatan terakhir ≤ jam itu; sebelum catatan pertama memakai status terakhir hari sebelumnya, atau catatan pertama hari itu). Tes `LogsheetSlotStatusTest`. |
| 2026-12-21 | **Logsheet CBM PLTD Langara: hanya jam 18:00–21:00 dan selalu terbuka.** Lembar CBM 1 & CBM 2 pada template MAN #1, MAN #2, CATERPILLAR, Cummins #1 & #2, dan Mitsubishi #1 & #2 kini hanya punya jam 18:00, 19:00, 20:00, 21:00 (interval "Jam 18:00 - 21:00"). Jam yang sudah lewat tidak dikunci, jadi tetap bisa diisi dan diubah operator kapan saja. Opsi lembar baru `always_open` (checkbox "Jam selalu terbuka" di Template Logsheet): `locked_slots` kosong dan simpan (`operator.logsheet.store` / `.sheet`) tidak menolak jam lewat. Aturan status mesin (hanya OPS) tetap berlaku. Logsheet utama (Logsheet 1/2) tetap 24 jam dengan kunci waktu seperti biasa. Data migration `2026_12_21_151308_set_pltd_langara_cbm_sheets_to_peak_hours_always_open` hanya mengubah JSON `sheets` lembar cbm-1/cbm-2 (belum ada bacaan CBM, tidak ada data yang hilang). Tes `LogsheetCbmLangaraTest`. |
| 2026-12-22 | **Kepatuhan: Patrol Check Operasi mengikuti status mesin.** Patrol Check suatu regu pada suatu shift tidak lagi dihitung "belum diisi" di Kepatuhan, Resume Statistik, dan pengingat jika semua mesin aktif unit itu tidak beroperasi sepanjang shift. Status mesin diambil dari Logsheet (RSH/FO/MO/PO/MB, termasuk status yang terbawa dari hari sebelumnya). Jendela shift: P 08–16, S 16–22, M 22–08 hari berikutnya. Jika satu mesin saja OPS di jam mana pun dalam shift, atau statusnya belum pernah tercatat, Patrol Check tetap wajib. Service baru `PatrolCheckMachineState`, dipanggil dari `ScheduleTaskTracker::isOperasiPatrolCompleted`. Jadwal Patrol Check dan realisasinya tidak berubah. Tes `JadwalPatrolCheckTest`. |
| 2026-12-22 | **Pengingat logsheet: peringatan sebelum jam terkunci.** 30 menit sebelum jam logsheet terkunci (jam + 60 menit), jika jam itu belum diisi: panel pengingat menjadi merah dengan judul "Logsheet jam 09:00 segera terkunci pukul 10:30" dan pesan untuk mengisi logsheet atau memperbarui status mesin (RSH/FO/MO/PO/MB) bila mesin tidak beroperasi. Lembarnya ditandai "terkunci 10:30". Satu push tambahan dikirim per jam (kunci `logsheet-closing:{jam}`). Setelah status mesin diubah ke non-OPS, peringatan hilang. Lembar `always_open` tidak diberi peringatan ini. `LogsheetReminders::CLOSING_WITHIN_MINUTES`, field `closing`, `LogsheetAlertBanner`. Tes `LogsheetRemindersTest`. |
| 2026-12-22 | **Logsheet Langkah 1: pilih status dulu, konfirmasi, kirim sekaligus.** Tombol status mesin (OPS/RSH/FO/MO/PO/MB) di "Status Mesin Hari Ini" kini hanya memilih (draf) dan tidak langsung menyimpan atau pindah halaman. Setelah semua mesin dipilih, operator menekan **Simpan Status**. Dialog konfirmasi menampilkan setiap mesin dengan status lama → status baru; tombolnya *Ubah* atau *Konfirmasi & Kirim*. Semua status lalu dikirim dalam satu permintaan ke route baru `operator.logsheet.statuses` (`LogsheetController::statuses`, satu transaksi, cek akses unit per mesin). Setelah tersimpan, logsheet mesin OPS dibuka. Penyimpanan tiap mesin sama persis dengan `status()` (metode bersama `markStatus`: slot_statuses menit ini, regu, activity log). Daftar yang dibuka ulang dan tidak diubah tetap memakai tombol "Lanjut isi logsheet". Berlaku di HP dan desktop (komponen `MachineStatusStep` yang sama). Tes `LogsheetMachineStatusTest`. |
| 2026-12-22 | **Input Operasi (Akses 2): salin & tempel tabel seperti Excel.** Di semua halaman `/operasi/pengusahaan/*` (desktop saja), sel tabel bisa diblok: seret mouse atau Shift+klik untuk blok sel, klik judul kolom untuk satu kolom penuh, klik TGL/label baris untuk satu baris penuh (Esc menghapus pilihan). Ctrl+C menyalin blok sebagai TSV + HTML (sel gabungan ditulis sekali) sehingga langsung rapi di Excel; tabel baca-saja juga bisa disalin. Ctrl+V menempel blok dari Excel ke bawah-kanan mulai sel aktif / pojok kiri-atas blok; satu nilai yang ditempel ke blok mengisi semua sel blok; angka "1.234,5"/"12,5" dan tanggal dd/mm/yyyy dikonversi; dropdown dicocokkan dengan nilai/teks; sel non-isian (TOTAL, hitungan) dilewati. Tempel satu nilai ke satu isian tetap memakai tempel bawaan browser. Data hanya mengisi form — tetap perlu klik Simpan. Grid react-data-grid (Feeder, Pemakaian Sendiri/aux) mendapat blok seret + Ctrl+C yang sama. Tempel satu bulan penuh (31×30 sel) ±0,3 detik. Komponen `SheetClipboard` (+ `lib/sheet-clipboard.ts`) dipasang di `AppLayout` hanya untuk halaman `pengusahaan/operasi/*`; tabel bisa dikecualikan dengan `data-sheet-clipboard="off"`. Tidak ada perubahan backend/penyimpanan. | Selesai |
| 2026-12-22 | **BA Pengiriman/Transaksi Energi Listrik (Berita Acara Operasi).** Jenis BA baru `transaksi-energi` ("BA Transaksi Energi", No. Dokumen default SMT-FM-KIT-01.09, Revisi 02, tanggal revisi 20 Januari 2023) di Pengusahaan Operasi → Berita Acara, dengan kop, gaya tabel dan tanda tangan QR yang sama dengan BA lain. Isi otomatis dari Stand kWh: per mesin Merk/Unit, kWh Out (Export) stand awal (stand akhir bulan lalu), stand akhir, faktor kali dan Meter Transaksi; baris PS = total kWh pemakaian sendiri; Jumlah per jenis meter dan Total kWh (NETT) = kWh Out − kWh In − PS. kVarh Out/In dan kWh In belum ada di sistem sehingga diisi manual di editor (tabel seperti Excel, tambah/hapus mesin); Meter Transaksi dan jumlah dihitung ulang di server saat simpan. Periode pencatatan "01 {BULAN} - 01 {BULAN BERIKUT}" pkl 10:00 WITA, tempat & tanggal cetak tanggal 1 bulan berikut. Penanda tangan: TL Operasi (pembangkit) dan Manager UL (QR), pihak PT PLN (Persero) UID/ULP diisi manual. Tabel status BA di Laporan Operasi ikut menampilkan BA ini. |
| 2026-12-22 | **Laporan Project: penyetuju & pengetahui hanya meninjau PDF.** Di dokumen Laporan Project (Operasi, Pemeliharaan, K3, Logistik, PdM), pemegang tahap persetujuan selain penyusun (Project Leader "Disetujui Oleh", TL & Manager UL "Mengetahui") langsung melihat Pratinjau PDF tanpa tab Edit Teks/Excel (`workflow.review_only`), lalu menyetujui di panel Jenjang Approval. Koordinator (penyusun) tetap bisa Edit Teks; mode edit Sheet Excel dihapus dari editor Laporan Project (`allowGrid={false}`), tombol Unduh Excel tetap ada. Laporan Pengusahaan tidak berubah. |
| 2026-12-22 | **Start Stop Mesin di Input Operasi (Akses 2).** Menu baru Pengusahaan Operasi → Input → "Start Stop Mesin" (`/operasi/pengusahaan/start-stop-mesin`) menampilkan dan mengedit data yang sama dengan Start Stop Engine operator (`operator_start_stops`), untuk semua unit dalam UL / lingkup TL (nama mesin diberi nama unit jika UL berisi beberapa unit). Tampilan & aturan simpan sama persis dengan halaman operator (komponen `StartStopSheet` dan service `App\Services\Operator\StartStopSheet` dipakai bersama): koreksi TL/Staf langsung tampil di halaman operator, baris baru masuk ke unit mesinnya, mesin/baris UL lain ditolak. Tombol Simpan, Excel dan PDF (landscape, total jam operasi & jumlah stop gangguan) di kartu filter. Halaman operator tidak berubah. |
| 2026-12-22 | **Persediaan Bahan Bakar: Penerimaan dari Fuel Facility.** Kolom Penerimaan di Pengusahaan Operasi → Persediaan Bahan Bakar kini otomatis berasal dari Penerimaan BBM Fuel Facility (Via Mobil/Kapal): volume angkut (liter; "16 KL" = 16.000 liter) pada tanggal penerimaan, masuk ke jenis BBM dari tangki storage-nya (tangki di luar master → jenis yang disebut di namanya, selain itu jenis pertama). Sel dari Fuel Facility berwarna biru dan tetap bisa diedit; sel yang dikoreksi berwarna kuning (tooltip menunjukkan angka Fuel Facility) dan tombol "Samakan Penerimaan" mengembalikannya. Yang disimpan di Persediaan hanya koreksi (nilai yang berbeda dari Fuel Facility, termasuk 0 bila dikosongkan), sehingga data Fuel Facility tidak pernah diubah dan perubahan di Fuel Facility langsung ikut. Saldo akhir, carry-over bulan berikut, PDF, Perincian/Rekap BBM dan dashboard Operasi memakai angka yang sama. Persediaan Pelumas tidak berubah. |
| 2026-12-22 | **Stand kWh Harian: semua mesin sekaligus (desktop).** Filter Mesin dihapus dari tampilan desktop Pengusahaan Operasi → Stand kWh Harian; semua mesin unit/UL tampil berdampingan dalam satu tabel seperti PDF-nya (per mesin: Stand kWh PROD awal/akhir, Produksi, Stand kWh PS awal/akhir, Pemakaian Sendiri, kWh Nett, dengan faktor koreksi & faktor kali di judul mesin), kolom TGL tetap terlihat saat digeser, baris "Bln lalu" untuk stand akhir bulan lalu (bisa diisi hanya bila mesin belum punya data sebelumnya), baris TOT per mesin, dan kartu ringkasan Produksi / PS / kWh Nett unit. Simpan, Excel & PDF tidak berubah; tampilan HP tetap memilih satu mesin. |
| 2026-12-22 | **Rekap Penerimaan BBM di Input Operasi (Akses 2).** Menu baru Pengusahaan Operasi → Bahan Bakar → "Rekap Penerimaan BBM" (`/operasi/pengusahaan/rekap-penerimaan-bbm`): baris diambil langsung dari Penerimaan BBM Fuel Facility (Via Mobil/Kapal) seluruh unit UL; sel dapat dikoreksi dan baris dapat ditambah. Yang disimpan hanya koreksi/baris tambahan (`operasi_rekaps` jenis `rekap-penerimaan-bbm`) — data Fuel Facility tidak pernah diubah. Kolom tambahan untuk laporan: Jenis BBM (dari tangki), Pemasok (bawaan PT. PERTAMINA), Nilai Kalor, Harga BBM/L, Ongkos Angkut/L, Biaya Surveyor/L, Keterangan. Copy-paste Excel berlaku di semua kolom. PDF memakai format formulir Fuel Facility. |
| 2026-12-22 | **FJK Mesin (Realisasi Jam Kerja Bulanan Mesin Pembangkit).** Menu baru Pengusahaan Operasi → "FJK Mesin" (`/operasi/pengusahaan/fjk`): per mesin No Sektor/Sentral/Unit, JSMO/JSI/JSB 1 Januari (dibawa dari Desember tahun lalu bila ada), JK per bulan dari Jam Operasi (koreksi disimpan terpisah, sumber tidak berubah), JSMO dihitung ulang dari 0 setelah MO, JSI setelah TO/SO/MO, JSB kumulatif, JK rata-rata, realisasi TO/SO/MO (bulan-tahun + JSMO). PDF A4 landscape format Excel unit dengan tanda tangan Manajer. |
| 2026-12-22 | **Master Mesin: kolom Data Pembangkit.** Tabel `machines` mendapat kolom opsional `tahun_operasi`, `trafo_merk`, `trafo_tegangan`, `trafo_kapasitas_kva`, `sistem`, `tegangan_jaringan`, `daya_mampu_gross_kw`, `daya_mampu_netto_kw`, `status_pembangkit`, `slo_expired_at` (migrasi `2026_12_21_202428_add_data_pembangkit_columns_to_machines_table`; data lama tidak berubah) dan bagian form "Data Pembangkit" di Admin → Mesin. Catatan data lokal: banyak mesin mengisi Kapasitas (kW) dalam MW (mis. 1,70) — perlu diisi dalam kW agar GCF/CF benar. |
| 2026-12-22 | **Laporan Operasi disusun ulang.** Lembar Pengesahan dihapus dari laporan non project bidang Operasi (persetujuan tetap lewat workflow; dokumen tersimpan tidak diubah, halaman itu hanya tidak ditampilkan/dicetak). Isi laporan kini hanya: Executive Summary (2 halaman landscape: kartu KPI, grafik batang & lingkaran dengan keterangan angka, Ringkasan Arah Data — dari dashboard Operasi) lalu lembar format unit (`LaporanPembangkitPages`, view `operasi/laporan/pembangkit/*`, semua A4 landscape): **Data Pembangkit** (master mesin; status bulan = kode kondisi Kinerja Unit Mesin → status master → dari jam MO/PO/OPS), **Data Operasi NERC-GADS** (PH/AH/SH/POH/MOH/FOH/RSH dari Jam Pembangkit, start dari Start Stop Mesin, gangguan dari Jumlah Kali Gangguan, produksi/PS dari Stand kWh Harian, GCF/EAF/EFOR/SOF/SdOF dari Data Kinerja Pembangkit Termal termasuk koreksinya, NCF dihitung; derating/OMC/gagal start/gangguan luar/susut trafo/energi import belum ada inputan = 0; plus keterangan istilah), **Heat Rate, Efisiensi Thermal & SFC** (liter per jenis BBM dari Pemakaian Bahan Bakar × nilai kalor rata-rata tertimbang Rekap Penerimaan BBM, bawaan 10.289 × 0,949 kcal/L; GPHR, NPHR, efisiensi = 860/GPHR, SFC), **Data Pemeliharaan** (hari berurutan jam PO/MO per mesin = satu kejadian, produksi hilang = MW × jam), **Data Gangguan** (baris gangguan Kondisi Abnormal: start/finish, FO, peralatan, kategori dari teks, penanggulangan, OPEN/CLOSE), **Rekap Penerimaan BBM** (per hari, total harga = liter × (harga + ongkos + surveyor)), **Rekap Pemakaian BBM** dan **Rekap Pemakaian Pelumas** (per hari per jenis & mesin). Bab lama (Ikhtisar … TUG 9) dilepas sementara sesuai permintaan user. Laporan tersimpan perlu "Perbarui" untuk memuat isi baru. |
| 2026-12-22 | **Resume Statistik Operasi: Jadwal 5S5R dihitung hanya bila jadwal sudah disimpan.** `Program5s5rController::pdfView()` kini mengirim `has_saved` seperti jadwal lain (FLM, Inventarisasi, Meeting Shift), sehingga baris bawaan per regu (target 4) yang tercetak sebelum jadwal disimpan tidak lagi masuk target/realisasi Resume Statistik Laporan Operasi (sebelumnya unit tanpa jadwal terhitung target 16). Tampilan PDF Jadwal 5S5R tidak berubah. |
| 2026-12-22 | **Perbaikan test Har yang gagal.** (1) 2 file test lama `tests/Feature/Har/JadwalCommissioningTest{,Peralatan}Test.php` (8 test, memanggil route/model Har yang sudah dipindah ke Operasi) dihapus atas persetujuan user; diganti `tests/Feature/Operasi/JadwalCommissioningTestPeralatanTest.php` (peralatan bawaan, akses per unit termasuk simpan ke unit lain ditolak, simpan/ambil/ganti baris, PDF). (2) `LaporanPemeliharaanPdmIntegrationTest` kini mengharapkan satu rekap Vibrasi PdM (`pdm-part-vibrasi`, dari Formulir PdM) sesuai keputusan 2026-12-11, bukan bagian per mesin. (3) `PdmJadwalIkOnCallTest` (Piket On Call PdM) disesuaikan dengan penarikan user PdM unit (2026-12-12): 2 baris, tetap tanpa staf Har. Tidak ada kode aplikasi yang diubah. |
| 2026-12-22 | **Laporan non-project tanpa mode Edit Excel.** Halaman Laporan Pengusahaan Operasi/HAR/K3 (`pages/{operasi,har,k3}/laporan/pengusahaan.tsx`) kini memberi `allowGrid={false}` ke DocumentEditor seperti Laporan Project: tombol mode spreadsheet di samping Pratinjau PDF hilang, Edit Teks + Unduh Excel tetap. Deskripsi halaman tidak lagi menyebut "spreadsheet". |
| 2026-12-22 | **Laporan UL Pengusahaan tanpa Lembar Pengesahan.** `reports/ul-document/body.blade.php` melewati bagian III untuk kind `pengusahaan` (penomoran lanjut dari III); dokumen yang sudah tersimpan ditampilkan lewat `UlReportDocumentBuilder::savedBody()` yang membuang `#sec-3` + barisnya di Daftar Isi saat tampil/PDF (HTML tersimpan tidak diubah; "Muat Ulang dari Data" merapikan nomor). Logistik & K3L tetap punya Lembar Pengesahan. Test: `LaporanUlTest`, `LaporanUlWorkflowTest`. |
| 2026-12-22 | **Dashboard tanpa 4 kotak rekap dan tanpa Pusat Pengawasan & Kepatuhan.** `DashboardController` tidak lagi mengirim `summary` / `superAdminOversight` (scope `oversight` dihapus); `pages/dashboard.tsx` tidak lagi menampilkan kartu Unit Pembangkit/Unit Layanan/Kapasitas/Pengguna maupun seksi Pusat Pengawasan. Data pengawasan tetap lengkap di Monitoring → Kepatuhan. Test `SuperAdminOversightTest` kini menguji builder lewat halaman Kepatuhan / `SuperAdminOversight::build()`. |
| 2026-12-22 | **Grafik datar & mudah dibaca (Monitoring Logsheet, Dashboard, dll).** `components/dashboard/charts.tsx` ditulis ulang tanpa efek 3D (lantai, prisma, pita, bayangan, gradien); BarsChart/LinesChart/SCurve mengukur lebar kontainer dan menggambar SVG 1:1 (teks sumbu 11px tidak lagi melar), grid samar, garis 2px, label sumbu dijarangkan otomatis, donut datar. Komponen baru `HBarsChart` dipakai di "Perbandingan Antar Mesin": satu baris per mesin, diurutkan, nilai tertulis di ujung batang. Toggle "Garis 3D/Batang 3D" → "Garis/Batang". `LogsheetMonitoring` kini mengirim `null` (bukan 0) untuk jam/hari/mesin tanpa pembacaan sehingga garis terputus dan label "—". Grafik PNG laporan PDF/Excel (`Chart3d`) tidak diubah. Test: `MonitoringTest`. |
| 2026-12-22 | **"Ingat saya" di halaman login berfungsi penuh.** Centang "Ingat saya" → aplikasi menyimpan cookie ingat-saya; membuka aplikasi lagi (`/`, `/login`, ikon PWA) langsung masuk ke Dashboard tanpa kata sandi, juga setelah sesi 120 menit habis. Sebelumnya tombol **Keluar** di satu perangkat (mis. PC bersama di ruang kontrol) mengganti token akun sehingga semua perangkat lain yang diingat ikut keluar; kini logout (`App\Http\Controllers\Auth\AuthenticatedSessionController`, menggantikan controller Fortify) hanya mengakhiri perangkat itu (`logoutCurrentDevice`), termasuk keluar dari "Pindah Akun". Ganti/reset kata sandi tetap mencabut "Ingat saya" di semua perangkat (`User::booted`), dan akun yang dinonaktifkan tetap dikeluarkan dari semua perangkat. Test: `AuthenticationTest`. |
| 2026-12-22 | **Header beranda HP lebih rapi.** Panel header di beranda shell HP (`layouts/mobile/mobile-module-layout.tsx`) kini satu warna biru muda solid (#1584c6): logo PLN NP di pelat putih + tombol notifikasi & menu bergaya kaca di atas, lalu "Halo, {nama}" dan satu baris peran · tanggal. Kotak "Cari menu" dipindah tepat di bawah header dan menumpuk setengah di tepi bawahnya; tetap menempel saat digulir (latar kaca muncul saat menempel), chip seksi menempel di bawahnya di atas daftar menu (banner kini di antara pencarian dan chip). Sengaja polos (tanpa avatar, sapaan waktu, kotak statistik, efek cahaya/gradien). Ikon menu, kartu seksi dan bar halaman tidak diubah; desktop tidak terpengaruh. |
| 2026-12-22 | **Footer navigasi HP per peran.** Shell HP kini punya footer melayang (sesuai mock-up user): Beranda · Aktivitas · Semua Menu (tombol bulat biru di tengah) · Persetujuan (angka merah = yang menunggu keputusan; untuk peran tanpa persetujuan diganti Absen, angka 1 bila absen belum dilakukan) · Profil. Super Admin: tab Aktivitas membuka Log Aktivitas User. Footer hanya tampil di Beranda dan halaman tab; halaman input dari menu tetap memakai tombol kembali dan bar Tambah/Simpan-nya sendiri. Desktop tidak berubah. |
| 2026-12-22 | **Beranda HP lebih padat & Semua Menu terpisah.** Beranda: header + pencarian, banner absen/logsheet/mutasi, strip angka (tugas hari ini x/y, tugas terlewat 7 hari, hadir bulan ini & terlambat), kartu Tugas Jadwal Hari Ini, grafik batang aktivitas input 7 hari, daftar Tugas terlewat (jadwal 7 hari terakhir yang belum diinput, tombol Isi), Akses Cepat (logsheet, start stop, lembar mutasi, opname, lalu input utama peran; maks 8) dan Umum. Kartu Persetujuan di Beranda dihapus (sudah di footer). Semua menu (cari + chip seksi) pindah ke tab Semua Menu (`/dashboard?tampil=menu`). Data ringkasan = prop opsional `beranda` (MobileHomeSummary) yang hanya diminta Beranda HP. |
| 2026-12-22 | **Halaman Aktivitas Saya (`/riwayat`).** Daftar input & perubahan yang disimpan akun sendiri (log aktivitas tanpa login/logout), dikelompokkan per hari, pilihan 7/30/90 hari (maks 200 baris). |
| 2026-12-22 | **FJK Mesin hanya untuk TL & Staf Operasi.** Menu FJK Mesin tidak lagi tampil untuk operator (HP & sidebar), dan servernya menolak operator walau memegang izin `operasi.pengusahaan.input`. |
| 2026-12-22 | **Header Beranda HP bergambar & karakter bergerak.** Sesuai mock-up user: panel biru dengan motif user (awan batik, sirkuit, tower/kincir) dan karakter petugas PLN animasi di kanan (WebP 30 frame, melayang pelan; diam bila perangkat meminta kurangi animasi), sapaan "Halo, {nama} 👋", peran · tanggal, dan kotak Cari menu di dalam panel. Tetap ringan: aset dikompres (motif 5 MB → 83 KB, karakter 985 KB → 270 KB), yang tampil pertama gambar diam 14 KB lalu animasi dimuat setelah halaman siap & tersimpan di cache. Fungsi pencarian, notifikasi & menu akun tidak berubah. |
| 2026-12-22 | **PIC jadwal PdM bisa dipilih dari Pemeliharaan.** Pilihan PIC di Piket On Call (Tambah Personil), Program 5S5R (Tambah Kegiatan), saran PIC Pembuatan IK dan personil Patrol Check kini memuat personil PdM lalu Pemeliharaan (Koordinator, staf/asisten, Harmes, Harlist; tanpa Team Leader). Baris bawaan dan "Tarik User PdM" tetap personil PdM saja |
| 2026-12-22 | **Jadwal P0–P5 HAR: "Tanpa Warna" bisa dipilih.** Pilihan Tanpa Warna pada sel rencana/realisasi kini tersimpan (bukan kembali ke warna otomatis P2 kuning / P3 hijau), dan sel tampil polos di halaman, Excel, PDF jadwal dan Laporan HAR |
| 2026-12-22 | **"Isi" tugas terlewat FLM langsung ke tanggalnya.** Tautan dari Beranda membuka Monitoring FLM bulan itu dengan temuan baru bertanggal hari yang terlewat (HP: form langsung terbuka; desktop: baris disorot). Temuan yang belum diubah tidak ikut tersimpan. Hal serupa untuk Program 5S5R (Operasi/HAR/K3) dan Patrol Check Mesin bila tautan membawa tanggal |
| 2026-12-22 | **Beranda HP beranimasi ringan.** Ikon menu Akses Cepat & Umum muncul bergantian dengan efek pop, batang grafik "Aktivitas input Anda" tumbuh halus dari bawah dan garis progres tugas terisi; animasi CSS saja (ringan) dan otomatis mati bila HP diatur mengurangi gerakan |
| 2026-12-22 | **Lembar Mutasi HP lebih mudah dibaca.** Pilihan shift tanpa warna (netral) dan otomatis pada shift yang sedang berjalan (ditandai "Sekarang", ada tautan kembali ke shift sekarang); tanggal, shift dan catatan dalam satu kartu tanpa teks berulang; daftar mesin tanpa kartu bertumpuk, label satu baris, pilihan status mesin/level pelumas/regu satu baris. Pilihan shift netral yang sama juga dipakai di desktop (atas permintaan user); tata letak desktop lainnya tidak berubah |
| 2026-12-22 | **Form HP langsung ke inputan tanpa pilihan tanggal.** Program 5S5R Operasi (shift petugas dari Jadwal Shift), 5S5R Pemeliharaan & K3, Patrol Check Mesin dan lembar cek harian Pemeliharaan tidak lagi menampilkan deretan tanggal/shift di form; Tambah membuka hari ini, kartu membuka harinya, judul menyebut tanggal (dan shift). Kartu program 5S5R dirapikan (nama + istilah satu baris, pilihan kondisi/progres sejajar) |
| 2026-12-22 | **Pemilih tanggal HP lebih ramping.** `DayStrip` di form HP kini satu baris stepper (‹ Sl, 22 ›); ketuk tanggal di tengah untuk membuka strip semua tanggal. Filter Unit (dan Bulan rekap pada lembar tahunan) tidak lagi tampil di halaman input/jadwal HP karena unit akun selalu tetap. Desktop tidak berubah. |
| 2026-12-22 | **Rencana & Realisasi Pemeliharaan HP pakai menu kotak.** Tab gulir horizontal diganti kotak per lembar (ikon, nomor, "x/y mesin terisi"); ketuk kotak untuk membuka lembarnya, tombol "‹ Semua lembar" untuk kembali. Judul & deskripsi halaman disembunyikan di shell HP. Berlaku juga untuk Jadwal Pengukuran Air & Monitoring Pelumas. Desktop tetap memakai tab. |
| 2026-12-22 | **Berita Acara Operasi HP seragam dengan halaman input.** BA BBM HSD/MFO, Pelumas, Feeder, Transaksi Energi, BA Fisik Pelumas, TUG 9 BBM/Pelumas dan Perincian/Rekap: pemilih bulan ringkas (‹ Desember 2026 ›), isian dalam kartu, data dokumen (nomor, tanggal, revisi, pihak) dilipat, dan bar bawah dengan Simpan + **Unduh PDF di kanan bawah**. Judul shell kini sesuai menu yang dibuka (BA Pelumas/Feeder/MFO tidak lagi tertulis "BA BBM HSD"). Desktop tidak berubah. |
| 2026-12-22 | **Menu Jadwal HP lebih hemat tempat.** Di seluruh Jadwal (Operasi, Pemeliharaan, K3, PdM, Logistik) shell HP kini tidak menampilkan judul/badge unit/deskripsi halaman, tombol kembali ganda, kop cetak (logo PLN/MKP & kartu statistik PdM), tombol Excel & Cetak (PDF tetap; "Cetak / PDF" PdM tetap), petunjuk klik-sel desktop, tabel rekap cetak (Blackstart, Commissioning, Performance Test, Pembuatan IK) dan legenda kop (P0–P5, Patrol Check HAR). Pengingat "jadwal belum diinput" koordinator jadi satu baris yang bisa dibuka; tombol "Lihat Jadwal | Ubah Jadwal" jadi satu kontrol segmen. Lembar tahunan (Blackstart HAR) dibuka di minggu berjalan. Desktop tidak berubah. |
| 2026-12-22 | **Super Admin HP: Review Logsheet (dan halaman operator lain) bisa pilih unit.** Sebelumnya di HP, halaman operator (Logsheet, Lembar Mutasi, Opname BBM/kWh/Pelumas, Start Stop, Absensi, Resume, Pengajuan) menyembunyikan filter Unit, dan bar review Super Admin dikecualikan untuk halaman `operator/*`. Akibatnya Super Admin selalu terkunci di unit pertama menurut nama (PLTD Bau-Bau). Kini bar review (`ReviewPeriodBar`) juga tampil di halaman operator Super Admin: hanya Unit untuk halaman berbasis tanggal (Logsheet, Mutasi, Opname — tanggal tetap dari pemilih halaman), Unit · Bulan · Tahun untuk halaman bulanan (Start Stop, Absensi, Resume, Pengajuan). Mesin, lembar, hari dan pegawai direset saat unit berganti; halaman tanpa filter `unit_id` (Template Logsheet) tidak mendapat bar. Operator dan desktop tidak berubah. |
| 2026-12-22 | **Super Admin HP lebih ringkas: Log Aktivitas, filter Monitoring, tombol ekspor.** Log Aktivitas di HP berupa kartu (keterangan, pengguna, badge aksi, waktu/unit/IP) dengan filter cari + Aksi/Unit/Pengguna + rentang tanggal tersusun di atasnya, menggantikan tabel 6 kolom yang harus digeser. Filter seluruh halaman Monitoring (Unit Layanan, Unit, Bulan, Tahun, Mesin, Lembar, Parameter, tanggal, Rentang Audit) di HP tersusun 2 kolom lebar penuh (kotak cari dan pilihan Rentang Audit selebar 2 kolom). Tombol ekspor HP (Pratinjau PDF · Unduh) kini berdampingan dalam satu baris, tombol tambahan (Salin WhatsApp) satu baris di bawahnya. Desktop tidak berubah. |
| 2026-12-22 | **Impor Laporan Kegiatan Pemeliharaan PLTD Wua-Wua Desember 2026 (tanggal 1–4, 7–10).** Rencana kerja harian dari user dimasukkan lewat migration data `2026_12_22_104144_import_pltd_wua_wua_laporan_kegiatan_pemeliharaan_desember_2026` (cukup `php artisan migrate`). Hasilnya 8 entri Laporan Mesin dan 2 entri Laporan Listrik & Kontrol (2 & 9 Des, Tim Listrik). Satu entri per tanggal; per blok ada mesin (MAK #n, Jenis HAR P1/P5, judul = rencana HAR/tim pelaksana) atau UMUM/PdM, tiap pekerjaan satu butir uraian. Hasil, material dan nomor keterangan dikosongkan karena sumbernya rencana kerja. Entri disimpan pada unit induk UL dengan pembangkit PLTD Wua-Wua dan ditambahkan setelah entri bulan itu yang sudah ada. Entri yang sudah ada tidak digandakan dan tidak ada data yang diubah atau dihapus. Rollback hanya menghapus entri impor yang belum dilengkapi di halaman. |
| 2026-12-22 | **Animasi logo PLN setelah login.** Setelah login berhasil (desktop & HP), animasi logo PLN dari user (gelombang, petir, logo; ±3 detik) tampil satu kali di layar penuh berlatar putih, lalu Beranda terbuka dengan efek memudar. Bila login gagal, animasi tidak tampil. Animasi bisa dilewati dengan ketuk/klik atau Esc. Animasi tidak tampil saat Pindah Akun, saat halaman dimuat ulang, atau bila perangkat memakai mode kurangi animasi. Aset `public/images/login-intro.webp` (latar hitam asli dibuat transparan) dan `login-intro-still.webp`. |
| 2026-12-22 | **Approve Logsheet PLTD Langara oleh TL Ophar.** Langkah TL pada review harian Logsheet Operator hanya bisa diambil TL yang ditugaskan di unit itu sendiri. Untuk PLTD Langara (dan unit ber-TL Ophar lain) itu TL Ophar-nya, bukan TL Operasi PLTD Wua-Wua di UL yang sama. Unit containerized tetap di-approve TL Operasi yang memimpinnya. Aturan ini berlaku di kotak Persetujuan, tombol "Tandai Sudah Direview", tabel approval bulanan, dan saat menyimpan. Di unit ber-TL Ophar, label di layar menjadi "TL Ophar" (tanda review, tabel approval, Persetujuan, pantauan Super Admin); blok tanda tangan tetap mengikuti aturan laporan. Data akun nyata sudah dicek: tidak ada akun yang kehilangan hak review. |
| 2026-12-22 | **Koreksi data approve Logsheet unit ber-TL Ophar.** Migration `2026_12_22_115843_reset_tl_logsheet_reviews_by_another_units_tl_on_ophar_units` mengosongkan tanda review TL pada logsheet unit ber-TL Ophar (PLTD Langara) yang dibuat oleh TL Operasi unit lain (mis. PLTD Wua-Wua), supaya TL Ophar unit itu meng-approve ulang. Tanda Koordinator, isian logsheet, unit lain, dan approve TL Ophar yang sudah pindah unit tidak diubah. Data yang dikosongkan dicadangkan di storage/app/private/migration-backups; rollback mengembalikannya bila hari itu belum di-approve ulang. |
| 2026-12-23 | **Logsheet: status mesin terakhir tetap berlaku.** Status mesin yang terakhir diinput dibaca terus sampai diubah, lintas hari: Langkah 1 hanya muncul bila ada mesin yang belum pernah diberi status, dan "Ubah status" tetap tersedia. Mesin standby / keluar (RSH, FO, MO, PO, MB) tanpa input seharian tidak lagi dianggap logsheet kosong di Kepatuhan, Resume Statistik, Monitoring Kelengkapan, Jadwal, Lembar Mutasi, cetak Logsheet, dan tabel approval; Jam Pembangkit mengisinya 24 jam sesuai status itu kecuali sudah diketik manual. Mesin OPS tanpa input tetap ditandai; lembar yang wajib diisi saat RSH (CCR 2) tetap ditagih. |
| 2026-12-23 | **Jadwal Shift: ubah label terlambat.** Mode "Ubah Kehadiran" (Super Admin) kini punya empat pilihan: Hadir, Tepat Waktu, Terlambat (menit bisa diisi, 1–720), dan Tidak Hadir, dengan klik atau seret beberapa sel. Tepat Waktu hanya menghapus label terlambat (jam absen & catatan tetap); Terlambat memberi label pada absen yang ada, atau membuat absen pada jam mulai shift + menit terlambat. Mode tetap aktif setelah menandai dan perubahan kode jadwal yang belum disimpan tidak hilang. |
| 2026-12-23 | **Jadwal Kegiatan semua divisi terisi dari realisasi, simbol ✓ seragam.** Jadwal Kegiatan Harian/Mingguan/Bulanan/Non Rutin K3L, Operasi, Pemeliharaan, PdM, dan Logistik tercentang otomatis dari input masing-masing kegiatan (`JadwalRealisasiSync::kegiatanDaysForRows` + `kegiatanSources`); kegiatan tanpa input di sistem tetap dicentang manual. Halaman, PDF, Excel PdM, dan Laporan Pemeliharaan memakai ✓ (hijau = dari input, abu-abu = manual di halaman); hari libur yang tetap dikerjakan ikut tampil ✓ sehingga jumlah centang = angka realisasi. Tanggal yang belum berjalan tidak bisa ditandai, dan "Tandai Semua Hari Kerja" hanya sampai hari ini. Target bawaan PdM mengikuti kelompoknya. |
| 2026-12-23 | **Jadwal Kegiatan tetap bisa disesuaikan manual.** Centang otomatis dari input kini bisa dibatalkan dengan klik (dan dikembalikan dengan klik lagi) di Jadwal Kegiatan K3L, Operasi, Pemeliharaan, PdM, dan Logistik, desktop & HP; hari libur juga bisa dicentang bila memang dikerjakan. Pilihan manual disimpan di kolom baru `jadwal_off` (migration `2026_12_23_050000`) sehingga tidak ditimpa sinkron otomatis, dan berlaku sama di halaman, PDF, dan laporan. |
| 2026-12-23 | **Approval laporan unit containerized: tahap TL oleh TL Operasi UL.** Unit tanpa TL (PLTD Poasia Containerized) kini memakai TL Operasi unit induk UL-nya (PLTD Poasia) pada tahap Team Leader semua laporan (Operasi, Pemeliharaan, K3, Logistik, PdM, dan Pengusahaan), bukan lagi Project Leader yang sudah menyetujui tahap 2. Aturan di `ReportSignatories::approver()`; nama TL pada logsheet harian containerized mengikuti aturan yang sama. Migration `2026_12_23_051000` memindahkan tahap TL laporan yang sudah diajukan tetapi belum ditandatangani; tanda tangan yang sudah ada tidak berubah. |
| 2026-12-23 | **Pilihan PIC On Call lengkap di PdM, Pemeliharaan, dan Logistik.** Daftar "Tambah Personil" Piket On Call PdM dan Pemeliharaan kini memuat semua personil PdM, Pemeliharaan, dan Logistik unit (termasuk Koordinator) serta Project Leader, juga akun aktif yang belum punya Data Pegawai; di Pemeliharaan sebelumnya nama hanya bisa diketik (tetap bisa). On Call Logistik memakai daftar semua pegawai unit. Pilihan PIC PdM lain (Patrol Check, Program 5S5R, Pembuatan IK) ikut memuat orang yang sama. Baris bawaan dan "Tarik User PdM" tidak berubah. |
| 2026-12-23 | **Laporan Project K3: Resume Statistik horizontal dengan grafik, sebelum Lembar Pengesahan.** Resume yang sudah ada dipindah menjadi bab III (Lembar Pengesahan menjadi IV), dicetak dua lembar A4 landscape: lembar grafik (lingkaran rata-rata kinerja, batang capaian setiap data, donut realisasi jadwal kegiatan, kolom target dan realisasi inspeksi peralatan) dan lembar tabel (jadwal & program, inspeksi & kesiapan peralatan, keselamatan/keamanan/lingkungan/dokumen) dengan grafik garis kegiatan per tanggal, kolom 5S5R per divisi, dan tanda tangan. Semua angka dihitung dari data K3 bulan itu (`K3ResumeStatistik`); angka bawaan lama (19/19, 100%) dihapus, data kosong ditulis "Belum ada input". Laporan yang sudah disimpan memakai lembar baru setelah "Muat Ulang dari Data". |
| 2026-12-23 | **Kegiatan Pemeliharaan P0–P5 otomatis menjadi realisasi Jadwal P0–P5.** Jenis HAR P0–P5 yang dipilih di Laporan Kegiatan Pemeliharaan (Pengusahaan) tercatat sebagai realisasi mesin & tanggal itu saat disimpan (`App\Services\Har\KegiatanP0P5Realisasi`), juga di lembar realisasi *Rencana & Realisasi*. Hanya sel yang berubah yang ditulis: isian manual dengan kode lain dan suntingan TL tidak ditimpa. Pesan simpan menyebut realisasi yang tercatat. Laporan yang tersimpan sebelumnya dicatat oleh migrasi `2026_12_23_061000` (hanya tanggal yang masih kosong) |
| 2026-12-23 | **Menu Log Kegiatan (Input Project Pemeliharaan) dihapus, digabung ke Laporan Kegiatan Pemeliharaan.** Kartu di desktop & HP, halaman dan rute simpannya dihapus; link lama diarahkan. Data dipindahkan migrasi `2026_12_23_060000`: satu kegiatan = satu entri Laporan Mesin pada bulan & pembangkit yang sama, setelah entri yang sudah ada (PM → PREVENTIV, tanpa mesin → UMUM, keterangan → baris uraian; yang isinya sama persis tidak digandakan). Data lama tetap tersimpan sebagai arsip. Kolom Hasil Pekerjaan kini sampai 255 karakter. Laporan Pemeliharaan, Logbook Mutasi, Monitoring Input dan SLA membaca data di tempat barunya, per pembangkit. Project Leader tidak punya akses Akses 2, jadi hanya melihat kegiatan lewat Laporan Pemeliharaan |
| 2026-12-23 | **HP: perpindahan layar halus (pop-up).** Menekan Semua Menu membuka layarnya sebagai pop-up dari tombol bulat di footer dan kembali ke Beranda melipatnya lagi; tab footer lain, membuka menu, dan panah kembali memakai gerakan serupa (±0,35 detik, footer tetap diam). Memakai View Transitions bawaan browser lewat Inertia (tanpa paket baru); browser lama mendapat animasi CSS sederhana, dan HP dengan "kurangi gerakan" berpindah tanpa animasi. Desktop tidak berubah. Sekaligus diperbaiki: menekan Semua Menu saat ringkasan Beranda masih dimuat tidak lagi melempar pengguna kembali ke Beranda. |
| 2026-12-23 | **Logo PLN tampil seketika.** Logo di layar aplikasi (splash & Beranda HP, Portal, Login, halaman error & maintenance) memakai salinan kecil (10 KB, sebelumnya 131 KB) yang tertanam di kode sehingga tergambar bersama halamannya. Motif dan karakter petugas di header Beranda HP disiapkan sejak splash dan langsung tampil saat kembali ke Beranda. Dokumen, PDF, dan Excel tetap memakai `public/logo/sidebar-logo.png` ukuran penuh. |
| 2026-12-23 | **Input Work Order & Service Request seperti Excel (desktop)**: tidak ada lagi jendela Create/Edit; semua kolom diketik langsung di tabel, dengan baris kosong yang selalu siap di bawah data. Jenis, Mesin, Work Group, Status, Siklus, Waiting dan Kategori memakai dropdown aplikasi (bukan `<select>` HTML). Blok dari Excel ditempel mulai dari sel yang diklik dan menambah baris sendiri bila lebih panjang; uraian beberapa baris, judul kolom yang ikut tersalin, tanggal `dd/mm/yyyy` / `3-Des-26`, serta kode atau nama (huruf besar/kecil bebas) dikenali. Nilai yang tidak dikenal, nomor kosong dan nomor dobel ditandai merah dan harus diperbaiki sebelum tersimpan. Material/Jasa diisi di tabel kecil di bawahnya. Data baru tersimpan saat **Simpan**. Tampilan HP dan cara server menyimpan tidak berubah. |
| 2026-12-23 | **Formulir Pemeliharaan langsung ke isian (HP & desktop)**: blok *Data Mesin* (Merk, Type, No. Seri, No. Mesin, Daya, RPM) tidak lagi tampil di ke-10 Formulir Pemeliharaan karena datanya statis; cukup nama mesin di judul dan pilihan Mesin. *Jumlah Silinder* pindah ke judul tabel per silinder. Data mesin tetap diambil dari Master Mesin, ikut tersimpan, dan tetap tercetak di PDF. Tiga Formulir PdM (Tekanan Pembakaran, Vibrasi, Kualitas Pelumas) tidak berubah. |
| 2026-12-23 | **Start Stop Engine & Opname BBM/Pelumas/kWh: Excel, PDF dan salin-tempel (desktop)**. Tombol Simpan · Excel · PDF berdampingan di kartu filter seperti halaman lain (route baru `operator.start-stop.pdf`, `operator.opname-{bbm,pelumas,kwh}.pdf`; Excel mengikuti tata letak PDF). Data dari Excel bisa ditempel langsung ke tabel; di Start Stop, sel yang tidak dikenali ditandai merah dan harus diperbaiki sebelum disimpan (`lib/start-stop-paste.ts`) (§8.1) |
| 2026-12-23 | **Logsheet, Opname BBM/Pelumas/kWh & Lembar Mutasi: tabel sebulan → Detail di desktop, untuk semua akun**. Tidak perlu lagi mengganti tanggal satu per satu untuk memeriksa; lihat §8.1. Data dari prop `month_list` (trait `ListsByMonth`), tanpa tabel baru dan tanpa perubahan hak akses; HP tetap seperti sebelumnya. Bagian "Riwayat Lembar" di Lembar Mutasi desktop digantikan tabel ini |
| 2026-12-23 | **HP: data dan tombol terasa lebih halus**. Kartu pada daftar input muncul berurutan (naik halus lalu melambat, paling lama ±1 detik) di semua modul; layar formulir naik dari bawah; semua tombol, kartu dan tab terasa tertekan saat disentuh lalu memantul halus (`lib/press-feedback.ts`, `list-rise` & `screen-rise` di `app.css`). Mengikuti pengaturan "kurangi animasi" di HP; desktop tidak berubah |
| 2026-12-23 | **Kerangka berkilau (skeleton shimmer) saat memuat; tidak ada lagi halaman kosong** (desktop & HP). PDF yang dibuka di tab baru langsung menampilkan lembar berkilau "Menyiapkan PDF…" dengan hitungan detik sampai dokumennya siap; **Unduh PDF** menampilkan kartu tunggu di halaman yang sama (bisa **Batal**), lalu berkas terunduh dengan nama aslinya. Pindah halaman yang butuh lebih dari ±¼ detik menampilkan kerangka halaman berikutnya (sidebar & header tetap), dan pembukaan pertama / muat ulang aplikasi menampilkan kerangka sampai aplikasi siap. Hak akses, isi PDF dan Excel tidak berubah. Middleware `ShowPdfWaitingPage`, `reports/pdf-loading`, `partials/boot-outline`, `lib/pdf-download.ts`, `components/{pdf-download-overlay,page-loading}.tsx`; test `PdfWaitingPageTest` |
| 2026-12-23 | **Master Pegawai: kontrak, data pribadi, ijazah & sertifikat** (§7.4). Kolom baru dikosongkan dulu. Berkas disimpan di disk privat `pegawai/{id}` dan dibuka lewat route berizin (`admin.employees.diploma` / `.certificate`). Migrasi `2026_12_23_070000_add_personal_data_to_employees_table` (tabel baru `employee_certificates`); enum `ContractStatus`, `EducationLevel`; test `EmployeePersonalDataTest` |
| 2026-12-23 | **Animasi setelah login diganti lingkaran** (menggantikan animasi logo PLN 2026-12-22, asetnya dihapus). Dua lingkaran tipis menggambar dirinya sampai menutup, lalu membuka seperti diafragma dan menampakkan Beranda; ±2 detik, latar putih, desktop & HP. Tetap sekali per login, bisa dilewati (ketuk/klik, Esc, Enter), tidak tampil bila login gagal, muat ulang, Pindah Akun, atau mode kurangi animasi |
| 2026-12-23 | **Struktur unit UP Kendari: Project & Tim CBM PDM** (§4). Enam Officer CBM, PDM & MATLEV PLTD Wua-Wua **dipindahkan** ke unit UP Kendari: data pegawai & akun yang sama (e-mail login dan kata sandi tetap), jabatan baru, role Koordinator PdM Wua-Wua diganti Pegawai UP Kendari; yang belum punya akun/data pegawai dibuatkan (kata sandi awal `password`). Riwayat jadwal, absen & laporan di Wua-Wua tidak diubah; Agung Saputra tetap di Wua-Wua. Jadwal Non-Shift UP Kendari berurutan menurut struktur. Migrasi `2026_12_23_080000_move_project_and_cbm_pdm_team_to_up_kendari`; test `UpKendariStructureTest` |
| 2026-12-24 | **Menu kerja UP Kendari: Jadwal, Formulir, dan Dashboard** (§8.16). Tiga jadwal tahunan unit × minggu (CBM Quarterly, Tim CBM PDM & Matlev, Kualitas Air Pendingin) dengan baris dari Master Unit per UL, lima formulir pengukuran (oli, air, tekanan pembakaran, vibrasi, kebisingan) dengan foto, dan dashboard tersendiri dari data itu. Tanpa tanda tangan; GAP/STATUS diketik; Air Pendingin 2027 bulan Okt–Des dan sebagian Tim CBM 2027 dikosongkan karena gambarnya terpotong. Izin baru `up_kendari.jadwal|formulir.view|write` diberikan lewat migrasi `syncWithoutDetaching` |
| 2026-12-24 | **Input Project & Laporan CBM, PDM & Maturity Level UP Kendari** (§8.16). Enam input (Tim Maturity Level, Data Teknis & Peralatan, Daftar IK, Sertifikat Kompetensi, Sertifikat Peralatan, Dokumentasi & Lampiran) dan satu laporan per semester dengan sampul Laporan Project, Daftar Lampiran disatukan ke Daftar Isi, Resume Statistik bergrafik, serta PDF lampiran digabung otomatis. Satu data peralatan dipakai bab 1.3 dan 2.1.1; berkas disimpan privat. Lampiran 3.9 Kebisingan dan 2.4.6 ditambahkan agar formulirnya ikut tercetak. Izin baru `up_kendari.project|laporan.view|write` |
| 2026-12-24 | **Laporan Koordinator Project & Laporan Integritas Layanan Publik (Project Leader)** (§8.17). Dua laporan bulanan per unit dengan sampul Laporan Project, disahkan Project Leader → Manager UL, dibuka dari menu Laporan (grup Project Leader). Agar inputan tidak bertambah: formasi, absensi, penyampaian laporan, BPJS, DPLK, dan struktur organisasi ditarik otomatis; data pegawai diisi di satu lembar **Data Tenaga Kerja** yang menyimpan langsung ke **Master Pegawai** (kolom baru KPJ, Kode TK, BPJS Kesehatan, Rekening DPLK, dan masa berlaku sertifikat; semuanya kosong sampai diisi user) dan menerima tempelan Excel yang dicocokkan dengan nama; lima lembar bulanan melanjutkan isi bulan sebelumnya. Izin baru `project_leader.view|write` diberikan lewat migrasi `syncWithoutDetaching` |
| 2026-12-24 | **Laporan Kegiatan Pemeliharaan di HP tidak lagi bergeser ke samping** (§8.5). Hasil Pekerjaan berupa kalimat (pindahan dari Log Kegiatan) tampil sebagai label satu baris yang tidak bisa turun baris, sehingga teksnya keluar dari kartu dan seluruh halaman melebar. Kini hasil pendek tetap berupa label, hasil panjang menjadi baris *Hasil: …* di dalam kartu. Batas lebar dipasang di kartu bersama (`MobileEntryCard`, `EntryBadge`, `MobileRecordList`), jadi berlaku di semua halaman HP. Di form HP: hasil di luar pilihan baku diisi lewat **Lainnya** (kotak teks), kolom material & nomor dokumen mengikuti jumlah barisnya (baris tidak lagi menyatu saat diedit), dan tab *Listrik & Kontrol* tidak terpotong. Laporan Kegiatan PdM mendapat perbaikan yang sama (hasil maks. 100 huruf). Tampilan desktop tidak berubah |
| 2026-12-24 | **Penampil foto layar penuh untuk seluruh aplikasi** (HP & desktop). Dulu foto dibuka di tab baru: di aplikasi yang terpasang muncul logo pembuka, foto tampil tanpa tombol tutup, dan tombol kembali HP menutup aplikasi. Kini foto membesar dari gambar kecilnya di atas halaman, dengan tombol **Tutup**, **Unduh**, dan **Perbesar**. Tutup juga lewat tombol kembali HP, Esc, ketuk di samping foto, atau usap ke bawah; isian form yang belum disimpan tetap ada. Cubit / ketuk dua kali / roda mouse untuk memperbesar, geser untuk foto berikutnya. Berlaku di semua modul: 5 dialog foto lama (Kritik & Saran, Kondisi K3, Patroli) memakai penampil yang sama, dan foto 5S5R, Lampiran Foto, Daily Meeting, serta foto yang baru dipilih kini bisa dibuka. Lampiran pengajuan berupa PDF tetap di tab sendiri |
| 2026-12-24 | **Isian foto di HP: Kamera atau Galeri** (§12.2), berlaku untuk seluruh isian foto di semua modul (Operasi, Pemeliharaan, K3, Logistik, PdM, UP Kendari, Operator, Keuangan, Profil, Feedback, Admin) tanpa mengubah halaman maupun data. Permintaan user: foto untuk laporan jangan memenuhi memori HP. Kamera dibuka di dalam aplikasi dan hasilnya langsung menjadi isian, tidak ditulis ke galeri. Foto JPG maks. 1920 px dan di bawah batas unggah; tombol kembali HP menutup kamera tanpa menghilangkan isian. Perlu alamat HTTPS dan izin kamera dari pengguna (sekali per HP; iPhone bisa bertanya lagi). |
| 2026-12-24 | **Resume Statistik menjadi Monitoring User, dengan jam kerja yang bisa dikoreksi Super Admin** (§8.10). Di desktop, daftar kartu diganti tabel berisi jadwal, jam datang, jam pulang, dan jam kerja per tanggal, ditambah kehadiran, total jam kerja, aktivitas, dan yang belum diinput per bulan; klik baris membuka detail pegawai, dan Realisasi Harian menjadi tabel. Super Admin (hanya Super Admin) mengubah jam datang & jam pulang dari tabel, detail, atau HP: rute `PUT operator/resume/jam-kerja` (`operator.resume.hours`), `App\Services\Operator\WorkHours`, menulis ke absen yang sama tanpa tabel baru dan tercatat di Log Aktivitas. Tampilan HP operator dan peran lain tidak berubah. Tes: `Operator/MonitoringUserTest` |
| 2026-12-24 | **Inspeksi APAR/APAB: kolom Merek.** Merek setiap tabung kini diisi di tabel (desktop, di antara Lokasi dan Jenis APAR) dan di form HP. Disimpan ke daftar APAR (`fire_extinguishers.merk`, kolom yang sudah ada, tanpa migrasi), jadi cukup diisi sekali untuk semua bulan dan ikut di PDF, Excel, Laporan K3, dan lembar Kondisi APAR & APAB Pengusahaan K3. Judul kolom di PDF/Excel menjadi "Merek". Tes: `K3/AparCheckInputTest` |
| 2026-12-24 | **Jadwal Shift: tanggal jam masuk shift Malam diperbaiki.** Di dialog "Ubah Status Kehadiran" (Super Admin), jam masuk Malam seperti 23:40 dulu tersimpan pada tanggal kerjanya sendiri, jadi jam masuk dan jam pulangnya terlambat satu hari. Kini tersimpan pada malam sebelumnya. Aturan tanggalnya satu untuk Jadwal Shift dan Monitoring User (`WorkHours::shiftOf`, `checkInAt`, `checkOutAt`). Absen yang terlanjur salah menjadi benar bila dibuka di dialog itu lalu disimpan lagi. Shift Pagi, Sore, libur, dan tandai banyak sel tidak berubah. Tanpa migrasi. Tes: `Operator/AbsensiTest` |
| 2026-12-24 | **Jadwal Shift: dialog Ubah Kehadiran untuk klik kanan & Sore.** Klik kanan pada sel dulu ikut mengecat kode kuas yang aktif (misalnya S berubah menjadi P dan muncul "Simpan (1)"); kini klik kanan hanya membuka dialog, sedangkan mengecat tetap dengan klik kiri atau geser. Untuk shift Sore, jam pulang di dialog kini terisi 00:00 (dulu 24:00, yang ditolak server tanpa keterangan) dan tersimpan pada tanggal berikutnya. Bila penyimpanan ditolak, alasannya tampil di dalam dialog. |
| 2026-12-24 | **Jadwal Shift di HP: panel tanggal dihilangkan.** Deretan kotak tanggal yang digeser ke samping diganti satu baris: tanggal yang sedang dibuka dengan tombol hari sebelumnya/berikutnya dan jumlah terisi. Ketuk tanggalnya untuk memilih dari kalender HP; tanggal di bulan lain langsung membuka bulan itu. Setelah Simpan, halaman tetap di tanggal yang sedang diisi (dulu kembali ke hari ini). Tampilan desktop tidak berubah. |
| 2026-12-24 | **Logsheet: mode koreksi Super Admin berlaku untuk semua unit** (§8.1). Dulu mode koreksi hanya sakelar di layar pembukanya, sehingga operator tetap ditolak server. Kini statusnya disimpan di server (`Services\Operator\LogsheetCorrectionMode`, berkas `storage/framework/logsheet-correction.json`, tanpa migrasi; route `operator.logsheet.correction`, khusus Super Admin). Selama terbuka, operator di semua unit bisa mengisi dan mengubah jam yang terkunci di unitnya sendiri, di HP dan desktop. Mode ini tidak menutup sendiri; Super Admin menutupnya dengan **Tutup Mode Koreksi**. |
| 2026-12-24 | **Tes Jam Pembangkit disesuaikan** (tanpa perubahan fungsi). Tes `LogsheetSlotStatusTest` masih menuntut aturan lama (jam dari logsheet hanya-baca), padahal sejak 2026-12-15 jam itu bisa dikoreksi di Jam Pembangkit asalkan totalnya 24 jam. Tes kini memeriksa penolakan total selain 24 jam, hari tanpa koreksi yang tetap mengikuti logsheet, dan koreksi yang bertahan tanpa mengubah logsheet. Uraian di bagian Pengusahaan ikut diperbarui. |
| 2026-12-24 | **Logsheet PLTD Poasia Containerized: Coolant Temp IN dan OUT.** Kolom Coolant Temp mendapat sub kolom IN dan OUT (di samping 1 dan 2) di halaman, form HP, PDF, dan Excel. Karena template bawaan dipakai bersama 18 unit lain, unit ini diberi template sendiri "Cummins (PLTD Poasia Containerized)" lewat migrasi `2026_12_24_100113_create_pltd_poasia_containerized_logsheet_template`; template bawaan dan unit lain tidak berubah, dan logsheet lama unit ini tetap tampil lengkap. |
| 2026-12-25 | **Laporan K3 unit containerized ditandatangani TL K3.** Sejak 2026-12-23 tahap Team Leader unit tanpa TL (PLTD Poasia Containerized) jatuh ke TL Operasi PLTD Poasia untuk semua laporan, termasuk K3. Kini **Laporan Project K3 dan Laporan Pengusahaan K3** ditandatangani **TL K3 & Keamanan** unit induk UL-nya (PLTD Poasia); laporan divisi lain tetap TL Operasi, dan unit lain tidak berubah karena memang sudah memakai TL K3 masing-masing. Aturan di `ReportSignatories::approver()`. Penanda tangan boleh membuka (hanya baca) laporan yang harus ditandatanganinya beserta lampirannya walaupun unitnya di luar penugasannya; hak akses unit TL K3 sendiri tidak diperluas. Migration `2026_12_24_162510` memindahkan tahap TL laporan K3 yang sudah diajukan tetapi belum ditandatangani; tanda tangan yang sudah ada tidak berubah. Tes: `Reports/TlOpharStructureTest` |
| 2026-12-25 | **Inspeksi APAR/APAB: kolom Berat (kg).** Berat setiap tabung kini diisi di tabel (desktop, setelah Jenis APAR; angka desimal, koma dari Excel diterima) dan di form HP, serta tampil di daftar HP. Disimpan ke daftar APAR (`fire_extinguishers.berat_kg`, kolom yang sudah ada, tanpa migrasi), jadi berat yang sudah tercatat langsung muncul dan cukup diisi sekali untuk semua bulan. Ikut di PDF, Excel, Laporan K3, dan lembar Kondisi APAR & APAB Pengusahaan K3. Kolom tanggal tabel desktop dirapatkan agar tabel tetap muat di layar 1440 px. Tes: `K3/AparCheckInputTest` |
| 2026-12-25 | **Persetujuan di HP: status laporan tidak lagi keluar layar** (§8.10). Badge status laporan berisi kalimat panjang yang dipaksa satu baris, sehingga halaman melebar (486 px di layar 390 px) dan menu bawah ikut terdorong. Di HP teksnya kini turun ke baris berikutnya (`StatusBadge` prop `wrap`), dan pada Riwayat Tanda Tangan status yang belum Final ada di bawah judul. Berlaku juga di beranda Manager UL, Persetujuan Super Admin, halaman dokumen laporan, dan daftar laporan Portal Pemantauan. Desktop tidak berubah. |
| 2026-12-25 | **Logsheet di HP: selalu mulai dari Status Mesin, dengan status terakhir terpilih** (§8.1). Sejak 2026-12-23 langkah status dilewati bila semua mesin sudah punya status, sehingga operator langsung mendarat di daftar lembar dan bingung. Di HP, membuka logsheet hari ini kini selalu menampilkan Langkah 1 dulu; status terakhir setiap mesin (beserta keterangannya) sudah terpilih. Tidak ada perubahan: satu ketukan **Lanjut isi logsheet**, tidak ada yang disimpan. Ada perubahan: **Simpan Status** → konfirmasi hanya untuk mesin yang diubah, dengan keterangan opsional untuk mesin yang berhenti (`machines.*.machine_status_note` di `operator.logsheet.statuses`). Berpindah mesin / lembar / jam atau menyimpan tidak menanyakan ulang; keluar dari halaman atau muat ulang memulai dari Langkah 1 lagi, juga dari tautan pengingat (lembar yang dituju dibuka setelah Lanjut). Di Langkah 2 dua kotak status (ringkasan dan enam tombol) menjadi satu baris dengan tombol **Ubah status**. Setelah disimpan, mesin OPS dibuka lebih dulu daripada mesin standby yang masih punya lembar wajib. Tanggal lampau, akun peninjau, dan tampilan desktop tidak berubah. Sekalian: status yang tidak diubah tidak lagi kehilangan keterangannya saat daftar status disimpan (desktop juga). Tes di `LogsheetMachineStatusTest`. |
| 2026-12-25 | **Broadcast WhatsApp per jam: Laporan Data Engine, satu chat per unit** (§7.5). Jadwal broadcast kini bisa **Setiap jam** (dari jam, sampai jam, menit ke-) selain sekali sehari, dan **Satu pesan per unit** untuk semua atau sebagian unit. Template baru **Laporan Data Engine per Jam** mengikuti format chat dari pengguna; blok baru `[[blok:data_engine]]` (`DataEngineBlock`) mengisi HOP, daya terpasang, DMN, DMP, beban, kVAR, cos φ, status, keterangan, Total Beban, dan Cadangan Daya dari Logsheet dan Master Mesin. Nilai baru `{jam}` dan `{tanggal_teks}`. Master Mesin mendapat **Daya Mampu Pasok / DMP** (`daya_mampu_pasok_kw`, kosong = DMN). Perbaikan broadcast: **Ambil daftar grup** hanya membaca daftar tersimpan di Fonnte, pembaruan dari WhatsApp lewat tombol terpisah paling sering 10 menit sekali (Fonnte memperingatkan risiko nomor diblokir); tautan undangan grup ditolak dengan penjelasan; dialog Jadwal menampilkan jumlah pesan per hari; Riwayat menampilkan unit dan jam data serta tetap memuat pesan lama yang masih perlu dikirim manual (maks. 50); dropdown memakai komponen Select aplikasi. Jadwal harian yang sudah ada tidak berubah. Migrasi `2026_12_25_100000`–`100200` (hanya menambah kolom dan template; tujuan dan jadwal dibuat sendiri di menu). Tes di `BroadcastPerJamTest`, `BroadcastWhatsappTest`, `MachineManagementTest`. |
| 2026-12-26 | **Broadcast WhatsApp tidak lagi bergantung pada cron saja** (§7.5, §12.5). Di production tidak ada pesan yang terkirim, termasuk lewat Kirim sekarang, padahal nomor Fonnte terhubung: semua pengiriman menunggu cron `schedule:run`, dan jadwalnya belum pernah berjalan. Kini Kirim sekarang dan Kirim ulang langsung mengirim setelah halaman menjawab, dalam proses terpisah (atau di proses web bila server melarang proses terpisah). Bila penjadwal berhenti lebih dari 5 menit, halaman menampilkan peringatan beserta baris cron (dengan path PHP server yang lengkap), dan pesan yang jatuh tempo dikirim saat ada pengguna yang membuka aplikasi. Riwayat memperbarui diri selama ada pesan menunggu. Pesan yang tertahan lebih dari 3 jam menjadi *Perlu dikirim manual*, agar pesan lama tidak membanjiri grup. Satu pengiriman pada satu waktu, jadi tidak ada pesan ganda. `BroadcastRunner`, `DetachedArtisan` (dipakai juga oleh PDF laporan), `config/wa_broadcast.php`; tanpa migrasi. Tes di `BroadcastPengirimanTest`, `ReportPdfSpeedTest`. |
| 2026-12-26 | **Dialog konfirmasi aplikasi menggantikan kotak bawaan browser** (§12.2). Semua `confirm`, `prompt`, dan `alert` bawaan Chrome (124 tempat di 72 berkas) kini memakai satu komponen: `lib/confirm-dialog.ts` + `components/confirm-dialog.tsx`, dipasang sekali di `app.tsx`. Kapan bertanya dan akibat jawabannya tidak berubah; pesan tanpa pertanyaan menjadi notifikasi. Di HP tombol kembali berarti *Batal* dan isian tidak hilang. Peringatan saat menutup atau memuat ulang tab tetap milik browser. |
| 2026-12-26 | **Broadcast per unit: semua unit yang ditandai kini terkirim** (§7.5). Jadwal menandai PLTD Langara, Poasia, Poasia Containerized, dan Wua-Wua, tetapi yang terkirim hanya PLTD Poasia, karena *Data unit* pada tujuan (C tech = PLTD Poasia) mengalahkan pilihan unit di jadwal. Kini unit yang ditandai di jadwal yang menentukan, untuk jadwal otomatis maupun Kirim sekarang; *Data unit* tujuan dipakai bila tidak ada unit yang ditandai, jadi satu jadwal untuk banyak grup dengan unit masing-masing tetap seperti sebelumnya. Jumlah pesan di dialog Jadwal dan konfirmasi Kirim sekarang mengikuti aturan yang sama, dan keterangan di samping tujuan menulis *Unit yang ditandai*. Tanpa migrasi. `BroadcastDispatcher::unitsOf`; tes di `BroadcastPerJamTest`. |
| 2026-12-27 | **Kepala halaman Jadwal dan Input K3 disamakan dengan Operasi** (§8.6, §8.7, §12.2). Tiap halaman K3 punya susunan sendiri: tombol kembali hanya ikon, breadcrumb tidak ada atau terputus, keterangan mengulang judul, dan kop berupa kotak dengan logo lepas. Kini 18 halaman Input, 3 Jadwal, dan 22 halaman Akses 2 memakai susunan Patrol Check Mesin: breadcrumb lengkap, tombol *Kembali ke …*, judul dengan unit, periode, dan status simpan dalam satu baris, lalu tombol di kanan. Kop menjadi satu tabel berbingkai tiga kolom; isi, nomor dokumen, dan cara mengubahnya tetap. Tanda *Ada perubahan belum disimpan* di kartu filter diganti lencana *Belum Disimpan* di samping judul (5S5R tetap menampilkannya bersama jumlah hari terisi, seperti di Operasi). Jadwal Kegiatan Operasi dan Pemeliharaan ikut berubah karena memakai komponen yang sama. PDF, Excel, data, dan isian di HP tidak berubah; di HP hanya label kelompok Super Admin yang menjadi *Input/Formulir K3 & Keamanan (Akses 2)*. `InputPageHeader`, `K3Kop`, `SheetKop`. |
| 2026-12-27 | **Laporan K3 & KAM ditata ulang, garis tabel hitam, dan datanya persis dari halaman input** (§9.1). Susunan: Sampul · Daftar Isi dengan nomor halaman dan status Terisi/Belum diisi (pengganti Rekapitulasi) · 22 lembar sesuai urutan menu, masing-masing dengan kop halaman inputnya. Garis semua tabel dan kop hitam, huruf lebih besar, lebar kolom diatur, tidak ada judul ganda atau nomor halaman palsu. Data yang diperbaiki: tanggal `05/11/2026` tercetak terbalik menjadi 11 Mei; tanda ✓ tercetak `?`; No. Dokumen/Revisi/Tanggal yang diisi di halaman input diabaikan; hari dan jam kerja per orang dijumlahkan antarunit; kolom lokasi P3K tampil dua kali; hari merah memakai Sabtu, bukan hari libur nasional; status sertifikat (AKTIF/EXPIRED/BELUM), inspektur, dan foto eviden patrol tidak tercetak; total patrol tidak sama dengan jumlah scan. PDF per menu dan Excel ikut berubah. `BODY_VERSION` 4: isi yang pernah disunting lalu disimpan pada versi lama dibangun ulang dari data. Laporan Operasi, Pemeliharaan, dan Laporan Project K3 tidak berubah. `K3PengusahaanReport`, `UlReportScope::NOT_SUMMED`. |
| 2026-12-27 | **Data cuaca di Broadcast WhatsApp** (§7.5, §12.5). Pesan Laporan Data Engine kini memuat cuaca terkini tiap unit menurut titik koordinat di Lokasi Absensi, lewat blok data baru `[[blok:cuaca]]` (`CuacaBlock`, `UnitWeather`) yang juga dapat dipasang di template lain. Penyedia: OpenWeather, karena berdasarkan koordinat, diperbarui ± 10 menit, dan paket gratisnya boleh untuk perusahaan (Open-Meteo gratis hanya non-komersial; BMKG berupa prakiraan per kelurahan). Migrasi `2026_12_27_100000` menambah blok itu di bawah `[[blok:data_engine]]` pada semua template yang memakainya, tanpa mengubah isi lain. Aktif setelah `OPENWEATHER_API_KEY` diisi; gangguan cuaca tidak pernah menahan pesan. |
| 2026-12-28 | **Infografis Data Engine di Broadcast WhatsApp** (§7.5). Permintaan pengguna: gambar untuk pukul 06, 11, 14, 18, dan 19, teks tetap tiap jam. Jadwal per jam punya *Gambar untuk data jam* (`broadcast_schedules.image_hours`); pada jam itu tiap unit mendapat pesan kedua berupa gambar PNG 1080 px (`EngineCard`, `EngineCardImage`, huruf Instrument Sans di `resources/fonts`), diunggah ke Fonnte sebagai `file` dengan teks singkat di bawahnya. Angka teks dan gambar berasal dari satu tempat (`EngineReport`, dipisahkan dari `DataEngineBlock`; isi teks tidak berubah). Data gambar disimpan di `broadcast_logs.card`; berkasnya tidak disimpan. Migrasi `2026_12_28_100000` menambah kedua kolom dan langsung mengisi kelima jam itu pada jadwal Data Engine per unit yang sudah ada. Tidak memakai AI pembuat gambar karena angkanya sering salah. |
| 2026-12-28 | **Bot WhatsApp tahap 1: bot perintah tanpa AI** (§7.5, §12.5). Akun yang nomornya terdaftar di menu Pengguna dapat mengirim chat pribadi ke nomor broadcast, misalnya `data poasia`, `status mesin`, `logsheet`, atau `laporan k3 wua-wua november`, dan dijawab data atau berkas PDF sesuai izin dan unit akunnya. Fonnte meneruskan chat ke `POST /webhook/whatsapp/{rahasia}` (`WhatsappWebhookController`, tanpa sesi); perintah dicatat sekali per `inboxid` di `bot_messages` dan dijawab proses terpisah `bot:jawab` (`BotRunner`, `BotCommandParser`, `BotAnswers`, `BotReportPdf` di `app/Services/Broadcast/Bot`). Pengirim WhatsApp mendapat `sendPdf()`; pengiriman teks dan gambar broadcast tidak berubah. Tab **Bot** baru di halaman Broadcast. Bawaan mati (`WA_BOT_ENABLED`). Migrasi `2026_12_28_110000`. Tahap 2 (tanya jawab bebas dengan AI) belum dibuat dan memerlukan persetujuan tersendiri. |
| 2026-12-28 | **Data Pegawai dibatasi di server pada UL pengisinya** (§7.4). Sebelumnya daftar unit hanya dibatasi di form dan daftar *Akun Pengguna* memuat semua akun aktif, sehingga Manager UL dapat menyimpan pegawai ke UL lain atau menautkannya ke akun mana pun, termasuk Super Admin (akun tertaut menentukan siapa yang menandatangani laporan). Kini unit, unit layanan, dan akun di luar lingkup ditolak (`EmployeeRequest::validateScope`), dan form hanya menampilkan akun di UL itu (`User::linkableBy`); akun dengan role tingkat UP / Super Admin hanya dapat ditautkan Super Admin. Tautan yang sudah ada tetap dan selalu tampil di form, juga bila akunnya nonaktif. Super Admin tidak berubah. Tanpa migrasi. |
| 2026-12-28 | **Bot WhatsApp tahap 2: siap memakai AI, tetap jalan tanpa AI** (§7.5, §12.5). Tanpa `WA_BOT_AI_KEY` tidak ada yang berubah. Dengan kunci, chat berawalan "bot" yang bukan perintah dibaca Claude lewat paket resmi `anthropic-ai/sdk` dan diubah menjadi perintah yang sudah ada (`BotInterpreter`, `ClaudeBotInterpreter`, `BotQuestions`); AI tidak pernah menerima atau menulis angka. Batas harian dan sebab kegagalan tampil di tab Bot. Belum diuji dengan kunci sungguhan. Perlu `composer install` di server |
| 2026-12-28 | **Rekap Pemakaian Pelumas di Laporan Operasi menarik Opname Pelumas Operator** (§8.1). Sebelumnya hanya membaca Pemakaian Pelumas (Input Operasi), sehingga tercetak "-" bila lembar itu kosong walau Operator sudah mengisi opname. Kini hari dan jenis yang kosong diisi dari opname seluruh unit UL (`OpnameSheet::pelumasUsage`); isian Operasi tetap didahulukan dan tidak ada data yang ditulis. Halaman input, Persediaan, Perincian, TUG, dan dashboard tidak berubah |
| 2026-12-28 | **Sampul laporan non project bergaya korporat** (§9.1). Foto pada sampul Laporan Operasi, Pemeliharaan, dan K3 & KAM diganti desain berwarna PLN (`public/images/laporan/sampul.svg`, `reports/partials/pengusahaan-cover*`). Teks dan data sampul tidak berubah; dokumen tersimpan ikut memakainya tanpa ditulis ulang (`EmbedsReportLogo::withCurrentCover`) |
| 2026-12-28 | **Gambar broadcast bergaya korporat dengan logo PLN Nusantara Power** (§7.5). `EngineCardImage` digambar ulang: kop berlogo, pita biru tua, dan tabel bergaris tipis, sewarna dengan sampul laporan. Data dan keterangannya sama |
| 2026-12-28 | **Laporan Operasi mengikuti Daftar Isi arsip UL (29 bab)** (§9.1). `OperasiPengusahaanBook` mencetak lagi PDF menu Input Operasi dan Berita Acara sesuai urutan dari user; Neraca Daya, Beban Harian Tertinggi, Indikator, dan Gangguan Feeder dibuat dari Master Mesin, Logsheet, dan Lembar Mutasi (`LaporanPembangkitPages`). Di dalam laporan: pelumas kosong diisi dari Opname Operator (`PelumasOpname`), pelumas bernama sama digabung (`PelumasPerJenis`), tabel lebar dilanjutkan (`PrintColumns`), dan isinya selalu seluruh UL. PDF menu masing-masing tidak berubah |
| 2026-12-28 | **Daya mesin (terpasang, DMN, DMN/SLO, DMP) dari berkas Data Master Mesin** (§7.4). Kolom baru `machines.daya_mampu_slo_kw`; migrasi mengisi 93 mesin dari berkas user (MW → kW; angka yang kosong di berkas tidak menimpa master). Dipakai di form dan tabel Master Mesin, broadcast WhatsApp (teks, gambar, bot), Neraca Daya, Beban Tinggi, Kinerja, Inventaris Mesin, Laporan Gangguan HAR, dan formulir PdM (DMN menggantikan perkiraan 90% daya terpasang) |
| 2026-12-28 | **Role tim Project & CBM PDM UP Kendari** (§4, §5). Empat role baru sesuai jabatan. Migrasi memindahkan 7 orang dari PLTD Wua-Wua (termasuk Agung Saputra), mencabut penugasan lamanya, dan membuat akun bagi yang belum punya; e-mail login dan kata sandi tidak berubah. PIC PDM PLTD Wua-Wua tetap di unitnya |
| 2026-12-28 | **Kepala Berita Acara & TUG 9 berhias pita** (§8.3). Partial baru `operasi/partials/kop-pita` memakai gambar dari user; berlaku di PDF menu, Laporan Operasi, dan Excel laporan. Lebar tabel BA kWh Feeder dirapikan agar tidak melewati margin kanan |
| 2026-12-28 | **Laporan K3 & KAM mengisi lembar yang belum disimpan** (§9.1, §8.7). `K3PengusahaanSheetSource` mengambil data bulan yang sama dari Input K3, Time Frame, dan sertifikat, lalu bulan terakhir yang tersimpan, lalu daftarnya tanpa hasil; asal datanya tertulis di lembar, Daftar Isi, dan Excel. `JamKerjaKaryawan` menghitung hari dan jam kerja dari Master Pegawai, Jadwal Shift, dan absensi. Halaman input dan datanya tidak berubah |
| 2026-12-28 | **Normalisasi teks Unicode bergaya di PDF, fallback Buku Tamu, dan penyelarasan header K3 Pengusahaan** (§8.7, §9.1, §12.2). (1) `App\Support\PdfText::normalize()` melipat simbol Unicode *Mathematical Alphanumeric* (`U+1D400`–`U+1D7FF`), *letterlike*, dan *Fullwidth ASCII* menjadi ASCII biasa (tanpa mengubah data sumber DB dan menjaga `✓`, `—`, `–`, `°`, `²`, `³`, `&nbsp;`) agar DomPDF tidak mencetak kotak `▯▯▯` pada Laporan K3 & KAM (CCTV), Laporan Project K3 (tabel & caption foto bukti CCTV/Fire Alarm), serta seluruh PDF lainnya (`ReportPdf`, `SectionPdfRenderer` v4, `K3DocumentBuilder`, `K3ReportBuilder`, `PengusahaanProjectPull`, `K3PengusahaanReport`, dan partial tabel K3). (2) `buku-tamu` ditambahkan ke `K3PengusahaanSheetSource::DOCUMENTS` dan `list()` (format `SMT-FM-AK3-06.04`) agar tidak tampil merah `Belum diisi pada periode ini.` bila belum disimpan. (3) 22 halaman Akses 2 K3 (`pages/pengusahaan/k3/*`) diselaraskan dengan header Input Project K3: `ExportActions inline` (`size="sm"`, ikon PDF `Download`) berada di kanan atas `InputPageHeader.actions`, bar filter satu baris rapi tanpa strip lencana ringkasan atau ikon `Sparkles`, dan tata letak HP tetap utuh. |
| 2026-12-28 | **Foto eviden wajib di semua isian** (§10.6, §12.2). FLM, Patrol Check yang Tidak Normal, Kondisi Abnormal, PTW, 5S5R, Laporan Kegiatan, Daily Meeting, input K3, Logistik, PdM, dan Formulir UP Kendari menolak simpan tanpa foto (`RequiredEvidence`). Isian lama tanpa foto tetap bisa disimpan ulang; foto tersimpan hanya bisa diganti. Kolom foto bertanda wajib di HP dan desktop |
| 2026-12-28 | **Pelaksana 5S5R di Laporan Project K3 terbagi Shift dan Non Shift** (§8.6). `Jadwal5s5rPelaksana` membaca jadwal 5S5R tiap divisi; realisasi Program 5S 5R kini menghitung hari, bukan slot shift. Dokumen tersimpan perlu *Muat Ulang dari Data* |
| 2026-12-28 | **Penanda tangan Koordinator tercetak sebagai Officer** (§9.3) di Laporan Project dan lembar jadwalnya; role, jabatan, dan tahap persetujuan tetap Koordinator |
| 2026-12-28 | **Warna rencana Time Frame K3 & KAM menjadi biru muda** (§8.7) di halaman, PDF, dan laporan, menggantikan sel hitam |
| 2026-12-28 | **Jadwal FLM: Waktu tentatif tersimpan** (§8.2). Isian menit, huruf shift, dan tanda yang diketik di halaman hanya masuk ke data tampilan, tidak ke data yang disimpan; kini keduanya terisi, dan kolom menit dilebarkan. Penyebab yang sama diperbaiki pada pilihan level Maturity Level Logistik. Isian yang hilang sebelum perbaikan perlu diketik ulang |
| 2026-12-28 | **Panel Isi Laporan PdM dan kartu Penentuan Kualitas Air (Fuel Facility) dihapus** (§8.9, §8.15) |
| 2026-12-28 | **Laporan UL: data Operasi dari opname dan sampul baru** (§8.13). SFC, Pemakaian BBM 6 bulan, dan Pemakaian Pelumas sebelumnya hanya membaca isian yang diketik, dan sheet yang disimpan di unit induk tidak terbaca untuk unit lain; kini angkanya sama dengan Laporan Operasi non project (`OperasiDashboard::build(withOpname)`, `UlReportScope::withUlSheets`). Tabel per mesin terisi. Sampul ketiga Laporan UL memakai sampul laporan non project |
| 2026-12-28 | **Hanya unit yang sudah disosialisasikan yang aktif** (§7.7): PLTD Poasia, PLTD Poasia Containerized, PLTD Wua-Wua, PLTD Langara. Unit lain ditutup: akunnya tidak bisa masuk dan datanya tidak tampil di mana pun sampai Super Admin menekan **Buka Akses** di Unit Pembangkit; tidak ada data yang dihapus. Jadwal, Formulir, dashboard, dan Laporan UP Kendari juga hanya memuat unit terbuka (sebelumnya unit nonaktif yang punya rencana tetap tampil) |
| 2026-12-28 | **Formulir Project K3: lembar seperti formulir non project, tanpa panel, dan cepat diisi** (§8.6). Permintaan pengguna. Panel Metadata, Penandatangan, dan Page Settings dihapus di desktop dan HP; nama penanda tangan selalu dari Data Pegawai, sehingga nama yang dulu dipilih atau diketik tidak dipakai lagi (datanya tetap di tabel). Tambahan: salin dari periode sebelumnya, isi tanggal dan kondisi sekaligus, tempel dari Excel, Ctrl+S, dan draft otomatis. Tanpa migrasi |
| 2026-12-28 | **Panel kotak tanggal dihapus di semua halaman** (§8.2, §8.4, §8.6). Panel *Pilih Tanggal Pelaksanaan* di desktop Program 5S 5R Operasi, Pemeliharaan, dan K3 diganti filter **Tanggal** di sebelah Tahun, dengan tombol hari sebelumnya/berikutnya dan tanda *Terisi*; pilihan shift Operasi tetap ada. Di HP, ketuk tanggal pada pemilih satu baris kini membuka daftar pilihan, bukan deretan kotak. Data dan cara menyimpan tidak berubah |
| 2026-12-28 | **Jadwal Performance Test: 50, 75, dan 100% terisi sekaligus** (§8.2). Satu klik pada kotak bulan mengisi ketiga beban mesin itu, klik lagi menghapusnya; pilihan *Sekali klik mengisi* bisa diganti ke *Satu beban*. Di HP ada tombol *50, 75, 100% sekaligus*. Tiga beban tersimpan bersama (dulu hanya beban tertinggi yang terbaca), jadi rencana lama yang berisi beberapa beban di bulan yang sama tampil lengkap lagi. Commissioning Test tidak berubah. Tes `Operasi\JadwalPerformanceTestTest`, `Operasi\ResumeStatistikDataTest` |
| 2026-12-28 | **Koordinator yang jabatannya tertulis "Office …" dikenali sebagai penanda tangan** (§9.3). Laporan Logistik PLTD Langara menampilkan *Belum ada pegawai dengan jabatan ini* dan menolak Ajukan, padahal pemegang bidangnya ada: jabatannya terdaftar sebagai *Office Logistik*, bukan *Koordinator Logistik*. Bila unit tidak punya Koordinator bidang, penggantinya kini dicari berurutan: Office bidang itu (PdM juga PIC PDM), lalu satu-satunya pegawai unit yang memegang role Koordinator bidang itu dengan jabatan teks bebas. Koordinator asli selalu didahulukan. Berlaku untuk lima bidang di semua unit (Laporan Project, jadwal, kotak Persetujuan, pantauan Super Admin). Data pegawai tidak diubah, tanpa migrasi. Tes `Reports\ReportWorkflowTest`, `Reports\JadwalSignaturesTest`, `Dashboard\SuperAdminOversightTest` |
| 2026-12-28 | **Master Pegawai: isian berkas ijazah dihapus** (§7.4). Yang tersisa jenjang pendidikan dan sertifikat. Route berkas ijazah serta kolom *Ijazah* di Excel ikut dihapus. Kolom `diploma_path` dan berkas yang telanjur diunggah tetap tersimpan, hanya tidak ditampilkan. Tes `Admin\EmployeePersonalDataTest` |
| 2026-12-28 | **Panel wajib *Lengkapi profil* dan isi data pegawai sendiri** (§7.1, §7.4). Semua akun yang tertaut ke Master Pegawai, **kecuali Team Leader dan Manager UL**, melihat panel yang menyebut data yang belum diisi, di desktop dan HP. Panel tidak bisa ditutup dan hilang sendiri setelah 12 data terisi. Datanya diisi di kartu **Data Pegawai** pada halaman Profil, boleh bertahap, dan tersimpan di data Master Pegawai yang sama. NPWP, BPJS, dan DPLK punya pilihan *Tidak punya* (kolom baru `employees.not_owned_data`). Perlu `php artisan migrate`. Tes `Settings\ProfileEmployeeDataTest` |
| 2026-12-28 | **Form lembur (SPKL) di Pengajuan Absensi** (§8.1). Pilihan baru *Lembur (SPKL)* di samping izin, sakit, cuti, dan tukar shift, memakai format SPKL milik MKP. Alur tanda tangan mengikuti format: **Koordinator** (menugaskan) → hasil pekerjaan diisi → **Team Leader** (memeriksa hasil) → **Manager UL** (mengetahui), dengan tanda tangan digital dari Data Pegawai. PDF, nomor otomatis, notifikasi tiap langkah, kotak Persetujuan, dashboard, beranda Manager UL, dan pantauan Super Admin ikut memuatnya. Alur izin, sakit, cuti, dan tukar shift tidak berubah. Tabel baru `overtime_orders`, `overtime_order_employees`, `overtime_order_steps`; **wajib `php artisan migrate` sebelum aplikasi dibuka** karena jumlah Persetujuan membacanya. Tes `Operator\FormLemburTest` |
| 2026-12-29 | **Menu Koordinator Project UP Kendari** (§8.16, §8.12). Isinya Absensi Tenaga Kerja, Rincian Tenaga Kerja dari Master Pegawai, SLA (hanya baca), dan Laporan Koordinator Project yang baru berisi sampul. Izin baru `up_kendari.koordinator.view` untuk Project Koordinator (migrasi `2026_12_29_090000_…`) |
| 2026-12-29 | **Menu Tim CBM PDM dan akses per tim di UP Kendari** (§4, §5, §6). Jadwal, Input Project, Formulir, dan Laporan yang sudah ada dikumpulkan dalam menu Tim CBM PDM. Menu itu hanya untuk Koordinator dan Officer Tim CBM PDM; Project Koordinator hanya membuka menu Koordinator Project; Admin Project dan Pegawai UP Kendari hanya absen sendiri. Migrasi `2026_12_29_100000_limit_up_kendari_menus_to_their_own_team` menyesuaikan role yang sudah ada; akun dan data tidak berubah |
| 2026-12-29 | **Dashboard membaca data yang sama dengan laporan** (§7.2, §8.10). Pemakaian dan Persediaan BBM, Pelumas, Tara Kalor, dan BA tampil 0% serta grafiknya kosong walau laporannya terisi, karena dashboard hanya membaca lembar yang diketik manual. Kini Opname Operator, Stand Flow Meter, dan Fuel Facility ikut dibaca, juga di Kelengkapan Input, Portal, dan SLA. Ikut dibetulkan: Kurva S dan kepatuhan K3 (membaca halaman yang sudah dihapus), sertifikat K3 & Keamanan, penerimaan BBM/pelumas, level tangki, unit UP Kendari yang menahan persentase di 80%, stand flow meter salah ketik (tidak dihitung dan disebutkan), dan CF ribuan persen akibat daya mesin tertulis MW. Tara kalor Laporan UL ikut otomatis. Biaya Pemeliharaan belum punya halaman isian. Tanpa migrasi; perlu `npm run build`. Tes `Dashboard\DashboardSourcesTest` |
| 2026-12-29 | **Peringatan akhir bulan untuk mengajukan laporan** (§7.3, §9.3). Pada tanggal terakhir bulan, Koordinator (Laporan Project) dan Staf (laporan non project) melihat panel berisi laporan yang belum diajukan beserta tautannya, di desktop dan HP, ditambah notifikasi sekali sehari. Berlanjut sampai tanggal 5 bulan berikutnya bila belum diajukan, dan hilang begitu diajukan. Tanpa migrasi. |
| 2026-12-29 | **Pengaturan Notifikasi** (§6, §7.3, §7.5). Halaman baru di Administrasi untuk menyalakan, mematikan, dan mengatur waktu sebelas pengingat otomatis beserta jam pengingat harian, yang sebelumnya tertulis di kode. Panel di aplikasi, lonceng, dan notifikasi HP memakai nilai yang sama. Nilai bawaannya sama dengan perilaku lama, jadi tidak ada yang berubah sebelum diatur. Migrasi `2026_12_29_110000_create_reminder_settings_table`. |
| 2026-12-29 | **Notifikasi yang bisa diatur sepenuhnya** (§7.3, §7.5). Pengaturan Notifikasi kini juga mengatur narasi, penerima, tembusan, dan saluran setiap notifikasi, termasuk kejadian & persetujuan yang sebelumnya tidak ada di sana. Tab baru *Buatan sendiri* untuk menulis notifikasi ke siapa pun: kirim langsung atau terjadwal, lewat lonceng, HP, dan panel. Bawaannya sama dengan perilaku lama. Migrasi `2026_12_29_120000_add_flexible_notifications`. |
| 2026-12-29 | **Perbaikan Jadwal Kegiatan Pemeliharaan** yang error di server (`Class "App\Models\HarInspeksiP0p5" not found`): nama kelas ditulis dengan huruf yang berbeda dari nama berkasnya, yang diterima Windows tetapi tidak oleh Linux. Dijaga tes `ClassNameCaseTest`. |
| 2026-12-29 | **Koordinator Operasi, Pemeliharaan & K3 ikut mengisi input Akses 2 (Pengusahaan) divisinya** (user: "berikan saja juga akses input pengusahaan") (§5.1, §5.2, §8.3, §8.7). Izin baru `operasi.pengusahaan.input_all` dan `k3.pengusahaan.input`, diberikan lewat migrasi `2026_12_29_130000`; Koordinator Pemeliharaan sudah memegang input-nya sejak 2026-12-08. Berita Acara, Formulir K3, dan Laporan per bidang (alur Staf → TL → Manager UL) tidak ikut dibuka. Di sidebar dan HP, menu lama koordinator bernama "Input Project", yang baru "Input Operasi" / "Input K3 & Keamanan". |
| 2026-12-29 | **Salin & tempel Excel ↔ aplikasi diperbaiki di semua halaman input** (user: "hasil paste ke aplikasi masih berantakan dan tidak sama persis dengan excel … harusnya saat saya control v … langsung datanya masuk") (§8.3). Penyebab: angka Excel seperti `8.713` dan `30.207,64` ditolak diam-diam oleh kolom yang hanya menerima dua desimal, sehingga hanya bilangan kecil yang masuk; menempel dari label TGL/judul kolom bergeser; tanpa sel terpilih tidak terjadi apa-apa; dan angka dari aplikasi menjadi teks atau 1000× lebih besar di Excel. Sekarang angka dibaca menurut format Excel-nya, blok selalu sejajar (kolom TGL, judul, dan JUMLAH boleh ikut disalin), Ctrl+V langsung mengisi tabel tanpa memilih sel, dropdown, kotak centang, tanggal, dan jam ikut terisi, dan pesan setelah menempel menyebut sel yang dilewati, dibulatkan, atau tidak muat serta punya tombol **Batalkan**. Berlaku di semua halaman input dan formulir (desktop): Operasi, Pemeliharaan, K3 & Keamanan, PdM, Logistik, Fuel Facility, UP Kendari, Project Leader, Operator. Salin ke Excel membawa angka asli. Diuji per halaman di server uji (sqlite) dan hasil salin dibuka di Excel. Batas: desimal yang disembunyikan format Excel tidak ikut tersalin. Tidak ada perubahan backend. | Selesai |
| 2026-12-29 | **Gambar Broadcast WhatsApp memakai tata letak contoh pengguna, bergaya korporat** (§7.5). User: "untuk layout gambarnya buat seperti ini", lalu "buat style corporate, jangan terlalu polos style pesan whatsapp nya". `EngineCardImage` digambar ulang: kop biru tua (logo, judul + unit, tanggal/pukul), tabel Data Engine per mesin + Total, HOP BBM per jenis, Safety Stock Pelumas, Mesin PO/MO/FO, Data Cuaca. "PO/MO/FO" pada contoh dibaca sebagai status mesin (Planned, Maintenance, Forced Outage), bukan jenis mesin, sehingga kolom tabel utama = nama mesin unit. Data baru dari opname yang sudah ada: `OpnameSheet::hariOperasiPerJenis()` dan `sisaPelumas()`, disimpan di `broadcast_logs.card` (`fuels`, `lubricants`, `total_kvar`); kartu lama tetap dapat digambar. Pesan teks: judul, unit, mesin, status, dan total ditebalkan (`DataEngineBlock`, `CuacaBlock`); teks di bawah gambar disusun per baris. Migrasi `2026_12_29_141546` menebalkan baris judul template yang belum diubah pengguna. |
| 2026-12-29 | **Impor Penerimaan BBM PLTD Wua-Wua 1–26 Desember 2026** dari rekap unit (§8.15). Hanya **data**: tabel dan halaman tidak diubah. Migrasi `2026_12_29_144402_import_pltd_wua_wua_penerimaan_bbm_desember_2026`: satu DO menjadi satu formulir Via Mobil Transportir (53 DO, 655.000 liter). Nama transportir → Transportir, nama pengemudi → nama di tanda tangan Transportir, nomor polisi diberi awalan DT, volume ditulis "10.000 L". Produk (BIOSOLAR B50) tidak punya kolom di formulir, disimpan di `catatan`; total waktu tidak disimpan karena sama dengan selisih jam. Petugas penerima, tanki storage, segel, sounding, dan temperatur tidak ada di rekap sehingga dikosongkan. DO yang sudah ada di unit (dengan atau tanpa spasi) tidak ditambah lagi; `down()` hanya menghapus formulir impor yang belum pernah disimpan ulang. Rekap Penerimaan BBM dan kolom Penerimaan di Persediaan Bahan Bakar terisi sendiri dari data ini. |
| 2026-12-29 | **Tempel Excel di halaman kWh** (user: "kenapa paste dari data excel ke sini tidak bisa, nilainya tidak tampil … bagian energi di bangkit") (§8.3). Penyebab: Energi Dibangkit adalah hasil hitungan dari Stand kWh Harian, tidak punya sel isian, dan Ctrl+V di sana berhenti tanpa pesan. Sekarang muncul pesan yang menyebut halaman sumbernya dengan tombol **Buka**, dan *Ubah di Stand kWh Harian* tampil sebagai tombol. Diperbaiki sekaligus di semua tabel isian: blok yang disalin bersama kolom TGL masuk ke mesin yang diklik (sebelumnya ke mesin pertama, atau tanggalnya tertulis sebagai angka stand); blok tanpa TGL mulai di tanggal 1, bukan di baris *Bln lalu*; baris judul "PERIODE II" yang ikut tersalin sebagai baris kosong tidak lagi menggeser tanggal. Diuji di server uji (sqlite): tempel, Simpan, lalu nilai Energi Dibangkit dicocokkan. Tidak ada perubahan backend maupun rumus. | Selesai |
| 2026-12-30 | **Laporan non project diajukan Koordinator bidang** (user: "yang ajukan laporan non project masing-masing bidang yaitu bidang operasi, pemeliharaan dan k3 adalah masing-masing koordinator") (§5, §7.3, §9). Laporan Operasi, Laporan Pemeliharaan, dan Laporan K3 & Keamanan kini diajukan Koordinator Operasi / Pemeliharaan / K3 (termasuk akun Office yang memegang role itu), bukan Staf; lanjutannya tetap Team Leader menyetujui → Manager UL mengesahkan. Izin baru `operasi.pengusahaan.submit`, `har.pengusahaan.submit`, `k3.pengusahaan.submit` (migrasi `2026_12_29_163606_grant_laporan_submit_to_koordinator`, hanya menambah) membuka, menyimpan, mencetak, dan mengajukan laporan itu beserta lampirannya, tanpa membuka menu Berita Acara maupun Formulir. Staf, Team Leader, dan Akun Unit tetap mengisi & menyimpan laporan tanpa tombol Ajukan. Jenjang Approval menyebut Koordinator yang mengajukan beserta namanya; peringatan akhir bulan untuk laporan non project pindah dari Staf ke Koordinator; QR "Dibuat Oleh" menulis jabatan pengaju yang sebenarnya. Laporan yang sudah diajukan Staf tetap berjalan; bila ditolak, Koordinator ikut diberi tahu dan mengajukannya kembali. |
| 2026-12-30 | **Pelumas Tambah & Ganti tanpa filter Jenis Pelumas** (§8.10). Filter dropdown *Jenis pelumas* di Akses Pengusahaan Operasi → Pelumas Tambah & Ganti dihapus agar seluruh jenis pelumas tampil berdampingan dalam satu tabel lebar yang terpisah jelas (`JENIS PELUMAS` → `MERK` → `TYPE` → `NO. SERI` → `UNIT`, warna header bergantian, garis pemisah tebal `.lub-sep`, kolom `SUBTOTAL` per jenis, kolom `TOTAL` harian, dan angka nol diredupkan). Ditambah bar navigasi cepat (*Lompat ke*) untuk menggulir horizontal ke tiap jenis pelumas, penggabungan duplikat nama pelumas lintas sub-unit dalam satu UL via `PelumasPerJenis` (`PemakaianPelumasSheet::tambahGantiForDisplay()`), tampilan HP dikelompokkan per *Jenis Pelumas · Merk*, serta cetak PDF/Excel (`?layout=1`) yang menampilkan seluruh blok jenis pelumas beserta tabel rekap total (parameter opsional `?lubricant=` tetap didukung untuk kompatibilitas). Method lama `tambahGanti()` tidak diubah agar dashboard tetap aman. Tes `Operasi\PemakaianPelumasTest` |
| 2026-12-30 | **Fitur Reward & Ranking Pegawai di Administrasi** (khusus Super Admin, tanpa migrasi baru). Menu *Reward & Ranking* (`/admin/reward`, cetak PDF landscape `/admin/reward/pdf`) menilai dan memeringkat pegawai secara adil & transparan dari data live (`OperatorResume`, `ResumeCompliance`, `ActivityLog`) dengan 4 pilar tertimbang: **Absensi & Ketepatan Waktu (25%)**, **Frekuensi & Konsistensi Input (25%, normalisasi per bagian)**, **Kerajinan Mengisi Logsheet (20%, khusus Operator)**, dan **Kepatuhan / Minim Tidak Menginput (30%)**. Bila suatu pilar tidak berlaku (mis. non-operator tanpa kewajiban logsheet atau pegawai belum terjadwal), bobotnya dialihkan proporsional ke pilar yang berlaku agar semua bagian tetap bisa mencapai skor maksimal 100. Menampilkan kartu pemenang tiap kategori, metodologi penilaian yang dapat dibuka, dialog rincian perhitungan per pegawai, filter Unit/Bulan/Tahun/Bagian/Cari, serta dukungan tampilan HP & PDF. Tes `Admin\RewardRankingTest` |
| 2026-12-30 | **Pengaturan Notifikasi berbasis tabel & urutan hierarki Pengguna per Unit** (`admin/reminder-settings/index.tsx`, `UserController`, `admin/users/index.tsx`). Halaman Pengaturan Notifikasi dirapikan menjadi tabel terstruktur di desktop (kolom Aktif + pill status, Notifikasi, Waktu & Aturan, Saluran Tampil dalam pill, Penerima, Aksi) untuk ketiga tab (*Pengingat otomatis*, *Kejadian & persetujuan*, *Buatan sendiri*) dan tetap berupa kartu rapi di HP. Di halaman Pengguna (`/admin/users`), saat filter **Unit** dipilih, akun diurutkan berdasarkan hierarki role beserta pemisah kelompok: **Manager UL** (ikut ditarik dari `service_unit_id` unit tsb) → **Team Leader** (Operasi → Ophar → Pemeliharaan → K3) → **Project Leader & Seluruh Koordinator** → **Operator per Regu Shift** (Regu A–D, Leader Shift di atas tiap regu) → **Non Shift**; urutan yang sama diterapkan pada ekspor PDF, Excel, dan *Salin Akun*. Tes `Admin\UserManagementTest` |
| 2026-12-30 | **Absensi Koordinator Project UP Kendari memakai tampilan Lembar Jadwal Shift** (`KoordinatorWorkforce::attendanceSheets()`, `up-kendari/koordinator/absensi/index.tsx`). Di desktop, halaman `/up-kendari/koordinator/absensi` menampilkan lembar *Jadwal Kerja* harian (hanya baca) persis seperti Jadwal Shift Operator: header `#5b2c8f`, kolom tanggal berwarna akhir pekan/libur nasional, sel kode shift berwarna (`P`, `S`, `M`, `OFF`, `C`, `SKT`, `I`, `A`), tanda kehadiran presensi (`✓`, `✗`, terlambat, di luar jadwal), bagian `Kerja Shift` & `Non Shift`, rekap jadwal, `Hadir`/`Tdk Hadir`/`% Hadir`, footer `Total per Hari`, legenda kode & jam kerja, serta tombol **Excel** & **PDF Harian** per unit. Rekap global, ekspor PDF/Excel, dan tampilan HP tidak berubah. Tes `UpKendari\KoordinatorTest` |
| 2026-12-30 | **Bot WhatsApp non-AI lebih mudah & interaktif** (`BotChoices`, `BotCommand`, `BotCommandParser`, `BotAnswers`, `BotRunner`, `bot-tab.tsx`). Tanpa memerlukan API/kredit AI (`WA_BOT_AI_KEY`), pengguna kini bisa membalas **angka** (`1`, `2`, `3`, …) dari `menu`, pilihan bidang `laporan`, atau pertanyaan balik `Unit yang mana?` (disimpan di cache 10 menit tanpa migrasi baru; angka polos tanpa menu aktif tetap diabaikan). Ditambahkan perintah baru & alias yang lebih natural: `beban`/`daya`, `kondisi`/`gangguan`/`fo`, `absensi`/`absen`/`kehadiran`, `daftar unit`, serta pemisahan tegas `laporan non project` / `laporan pengusahaan` / `laporan bidang` vs `laporan project` / `project <bidang>` (dan alias bidang `ops`, `harmes`, `harlist`, `cbm`, bulan `kemarin`). Tab **Bot** di Broadcast WhatsApp kini menampilkan panduan perintah lengkap tanpa AI. Tes `Admin\BotWhatsappTest`, `Admin\BotAiTest` |
| 2026-12-30 | **Akses Formulir & Pengukuran PdM/MATLEV untuk Personel Pemeliharaan** (`PermissionName::HarLapanganAirPendingin`, `FormulirHubController`, `FormInputController`, `pdm/formulir/index.tsx`, `app-sidebar.tsx`, menu mobile `pemeliharaan.ts`/`har-project.ts`/`har-pengusahaan.ts`/`modules.ts`). Personel Pemeliharaan (`KoordinatorPemeliharaan`, `TeamLeaderPemeliharaan`, `TeamLeaderOphar`, `StafPemeliharaan`, `Harmes`, `Harlist`) kini dapat mengakses penuh (lihat, isi, simpan, cetak PDF) seluruh **Formulir PdM** (`combustion-pressure`, `vibration`, `lube-quality`), **Pengukuran Kualitas Air Pendingin** (`air-pendingin`), serta melihat & mencetak **Rekap Pengukuran Bulanan** (`pelumas`, `vibrasi`) melalui menu **Formulir PdM** di sidebar/mobile tanpa membuka menu PdM lain yang tidak terkait (Jadwal, Checklist 5S5R, Kontrol Material, Patrol Check PdM, Laporan PdM). Navigasi tombol *Kembali* & breadcrumb di `form-input-page.tsx` dan `recap-page.tsx` otomatis mengarah ke `/pdm/formulir` bagi pengguna tanpa `pdm.input.view`. Peran lihat-saja (`AsmanPemeliharaan`, `ManagerUl`) hanya dapat membaca & mengunduh PDF. Migrasi `2026_12_30_040000_grant_pdm_air_pendingin_to_pemeliharaan_field_roles` perlu dijalankan (`php artisan migrate`) agar `har.lapangan.air_pendingin` dan izin formulir PdM terpasang pada `Harmes`/`Harlist` di produksi tanpa menimpa pengaturan *Role & Akses*. Tes `Pdm\PdmFormulirTest`, `Pdm\PdmFormInputTest` |
| 2026-12-30 | **Pemberitahuan Persiapan/Review Data (H-2) & Pengajuan Laporan Khusus Koordinator** (`NotificationCatalog`, `ReportSubmissionReminders`, `report-submission-banner.tsx`). Tanpa migrasi baru, pengingat laporan akhir bulan (`before_end_days` default menjadi `2`, dapat diubah di *Pengaturan Notifikasi*) kini memiliki dua fase khusus untuk **5 role Koordinator saja** (`KoordinatorOperasi`, `KoordinatorPemeliharaan`, `KoordinatorK3`, `KoordinatorLogistik`, `KoordinatorPdm`): (1) **H-2 & H-1 sebelum tanggal terakhir bulan** (`phase: 'prepare'`, banner biru informatif + notifikasi lonceng/push harian `siapkan`) mengingatkan Koordinator untuk mereview ulang seluruh data inputan bidang dan menyiapkan dokumen laporan; (2) **hari terakhir bulan hingga `grace_days` bulan berikutnya** (`phase: 'submit'`, banner kuning + notifikasi `ajukan`) mengingatkan pengajuan laporan selama belum diajukan. Role lain (Super Admin, Manager UL, Team Leader, TL Ophar, Staf, Project Leader, Operator, Harmes, Harlist, Akun Unit, Admin UL) tetap tidak menerima notifikasi maupun panel ini. Tes `Notifications\ReportSubmissionRemindersTest`, `Notifications\ReminderSettingsTest` |
| 2026-12-30 | **Pemisahan Laporan Pemeliharaan non-project dari bagian Laporan Project** (`HarDocumentBuilder::buildPengusahaan()`, `har/laporan/pengusahaan-body.blade.php`, `LaporanPengusahaanController::BODY_VERSION = 11`). Menghapus penyisipan bagian Laporan Project yang sebelumnya digabungkan pada `v10` (2026-12-08) ke dalam *Laporan Pemeliharaan* (Akses 2 / non-project), yaitu **Formulir Project HAR** (Daily Meeting, Logbook Mutasi Harian, Laporan Gangguan LH-05), seluruh **Jadwal PdM** (4 jadwal), serta seluruh **Input PdM & IK PdM**. *Laporan Pemeliharaan* non-project tetap memuat ringkasan eksekutif, SR, WO, Rencana vs Realisasi, Log Kegiatan HARMES, **13 Formulir Teknis Pemeliharaan & Pengukuran** lintas unit dalam satu UL, dan Lampiran Foto Kegiatan; sementara *Laporan Project Pemeliharaan* dan *Laporan Project PdM* tetap memuat jadwal, formulir, dan input masing-masing. Dokumen tersimpan versi `10` otomatis dibangun ulang saat dibuka atau diekspor PDF. Tes `Har\LaporanPemeliharaanPdmIntegrationTest` |
| 2026-12-30 | **Optimasi render PDF Laporan Project Pemeliharaan** (`HarDocumentBuilder`, `HarReportBuilder`, `Har\DocumentController::BODY_VERSION = 28`, `document-body.blade.php`, `PdfPhoto`, `JadwalPdf`, `DailyMeetingController`, `Program5s5rController`, `LembarController`, `EmbedsReportLogo`, `OrientationPdfMerger`, `SectionPdfRenderer`). Memperbaiki render *Laporan Project Pemeliharaan* yang macet di *Bagian 22 dari 23 selesai* lalu gagal: (1) memecah bagian monolitik sebulan penuh (**Daily Meeting**, **Logbook Mutasi Harian**, **Program 5S5R**, dan **Instruksi Kerja**) menjadi satu `.har-section` per meeting/hari/IK agar diproses paralel dan dicache per bagian oleh `SectionPdfRenderer`, sementara Daftar Isi tetap menampilkan satu entri rapi (`toc => false` pada lembar lanjutan); (2) memakai `PdfPhoto::dataUri()` tercache (maks. 800 px) untuk seluruh foto eviden HAR & gambar `/storage/`/`/media/public/`, meratakan tanda tangan PNG transparan *Daily Meeting* ke latar putih buram (maks. 320 px, `flattenOnWhite: true`) agar dompdf tidak menjalankan pemecahan alfa piksel-per-piksel, serta menyelaraskan `JadwalPdf::logos()` dengan `PrintLogo::png()`; (3) melewati pembangun yang tidak terpakai via flag `includeJadwal`/`includeFormulir` di `HarReportBuilder::monthly()`; (4) menjaga batas memori `1024M` dan waktu CLI tanpa batas di `OrientationPdfMerger::ensureResources()` (sebelumnya diturunkan kembali ke `512M` / `300s`) serta membatasi & memperbarui heartbeat `SectionPdfRenderer` saat fallback inline. Tes `Har\LaporanPemeliharaanPartsTest` |
| 2026-12-30 | **Optimasi render PDF Laporan Project Operasi & Laporan Operasi Non-Project (Pengusahaan)** (`PrintLogo`, `ScopedHtmlFragment`, `JadwalPdf`, `OperasiReportTables::staticStyles()`, `LaporanDocumentController::BODY_VERSION = 17`, `OperasiBookMemo`, `PemakaianBbmSheet`, `KwhSheet`, `MesinHarianSheet`, `RincianBbmSheet`, `OperasiPengusahaanBook`, `OperasiPengusahaanDocument`, `LaporanPengusahaanController::BODY_VERSION = 6`, `TugDocument::buildMany()`, `TugBbmDocument`, `TugPelumasDocument`, `TugController`, `kop-pengusahaan.blade.php`, `kop-pita.blade.php`). Tanpa mengurangi/melewatkan satu pun data, mesin, foto, atau lembar TUG: (1) menyatukan pipeline logo & penghapusan kanal alfa (`PrintLogo::dataUri()`, termasuk `images/laporan/pita-kop.png`, dan `ScopedHtmlFragment::unInlineLogos()` mengenali hash `PrintLogo::png()`) pada seluruh controller PDF Operasi/Jadwal/Material dan kop laporan; (2) **Laporan Project Operasi**: mengekstrak CSS tabel statis lewat `OperasiReportTables::staticStyles()`, melewatkan `build()` lengkap saat ekspor PDF dari HTML tersimpan (tetap menyegarkan tanda tangan, Jadwal Shift, rekap Patrol Check/5S5R, dan seluruh Lampiran PDF), serta menyesuaikan ukuran thumbnail `PdfPhoto::dataUri()` (`280px` pada FLM Monitoring, Kondisi Abnormal, Permit to Work, Patrol Check; `480px` pada 5S5R); (3) **Laporan Operasi Non-Project**: menambahkan memoization per-build (`OperasiBookMemo`), carry-over linear `O(M)` pada `rekapTahunan()`, batching `TugDocument::buildMany()`/`forReportMany()` (menghilangkan N+1 header/sheet/penanda tangan per mesin), memecah lembar **TUG 9 BBM & Pelumas** multi-mesin menjadi satu `.op-p-section` per mesin (satu entri Daftar Isi, CSS dideduplikasi per `scope`), serta flag `includeGridSections` agar ekspor PDF/HTML tidak membangun grid spreadsheet yang tidak terpakai. Dokumen tersimpan versi sebelumnya otomatis dibangun ulang saat dibuka atau diekspor PDF. Tes `Operasi\LaporanDocumentStructureTest`, `Operasi\LaporanPengusahaanTest` |
| 2026-12-30 | **Standardisasi warna header tabel PDF ke Executive Corporate Navy (`#163a5f`)** (`k3/input/partials/table-styles.blade.php`, `k3/laporan/{styles,document-body,pengusahaan-styles,pengusahaan-sheet-styles}.blade.php`, `k3/input/program-5s5r-pdf.blade.php`, `k3/jadwal/{kegiatan-rutin,patrol-check}-pdf.blade.php`, `har/laporan/{styles,document-body}.blade.php`, `har/formulir/{daily-meeting,logbook-mutasi}-pdf.blade.php`, `har/input/program-5s5r-pdf.blade.php`, `har/jadwal/{harian,p0-p5,patrol-check,piket-on-call}-pdf.blade.php`, `pdm/jadwal/{harian,patrol-check,piket-on-call}-pdf.blade.php`, `reports/jadwal-kegiatan-pdf.blade.php`, `operasi/berita-acara/partials/ba-styles.blade.php`, `operasi/laporan/rekap-bbm-tahunan.blade.php`, `operasi/ikhtisar-sentral/pdf.blade.php`, `operasi/fjk/pdf.blade.php`, `operasi/pemakaian-pelumas/tambah-ganti-pdf.blade.php`, `admin/reward/pdf.blade.php`, `operator/{logsheet-summary,resume}-pdf.blade.php`). Mengganti header tabel abu-abu datar (`#e2e8f0`, `#f1f5f9`, `#d9d9d9`, `#eeeeee`, `#f2f2f2`, `#d1d5db`) dan putih polos menjadi **Executive Corporate Navy (`#163a5f`)** dengan teks putih (`#ffffff`) dan border divider `#2c5282` pada tabel ber-border slate, aksen **Merah Tua (`#991b1b`)** untuk header tanggal libur/akhir pekan, serta **Biru Es (`#dbe7f3` / `#e8f0f8` / `#eef4fa`)** dengan teks `#0b2545` untuk baris grup, header Daftar Isi, dan total. Palet khusus bidang tetap dipertahankan (Operasi Oranye `#ea7315`, Logistik Cyan `#5bc8f5`, warna workbook PdM/Project Leader, dan pastel rencana/realisasi K3 Pengusahaan). Dokumen tersimpan (`Tersimpan (Teks)`) otomatis memakai tampilan baru tanpa kehilangan hasil edit karena CSS dirender ulang dari template |
| 2026-12-30 | **Balasan Chat Dua Arah pada Fitur Feedback & Tanggapan** (`2026_12_30_163500_create_user_feedback_messages_table`, `UserFeedbackMessage`, `UserFeedback::messages()`, `FeedbackController`, `Admin\FeedbackController`, `components/feedback-chat.tsx`, `pages/feedback/index.tsx`, `pages/admin/feedback/index.tsx`). Mengubah interaksi satu balasan statis menjadi percakapan bergaya *chat* dua arah antara pengirim (`Operator`, `Harmes`, `Harlist`, seluruh `Koordinator`) dan `Super Admin`, lengkap dengan lampiran foto per balasan (JPG/PNG/WEBP maks. 4 MB di disk privat `local`, dapat dilihat melalui *lightbox*), pengurutan berdasarkan pesan terbaru, jumlah balasan & penanda *Balasan baru*, opsi **Kirim & Close** / **Buka Kembali** bagi Super Admin, pemblokiran balasan pada thread berstatus `Closed`, notifikasi lonceng/push dua arah, serta layar penuh ramah HP (*mobile safe-area*). Migrasi otomatis menyalin seluruh `user_feedbacks.admin_reply` lama ke `user_feedback_messages`; wajib jalankan `php artisan migrate` di produksi. Tes `FeedbackTest` |
| 2026-12-30 | **Filter Urutan Waktu & Rentang Tanggal Fuel Facility (Penerimaan BBM) Sinkron Cetak PDF/Excel** (`PenerimaanBbmController`, `rekap-penerimaan-bbm-pdf.blade.php`, `pages/fuel-facility/input/penerimaan-bbm/index.tsx`, `rekap-penerimaan-bbm-sheet.tsx`, `fuel-facility-rekap-excel.ts`). Menambahkan filter **Urutan Waktu** (`Terlama → Terbaru` sebagai default `asc`, atau `Terbaru → Terlama` `desc`) dan **Rentang Tanggal** (`Dari Tanggal` — `Sampai Tanggal`, otomatis ditukar bila terbalik) pada tab *Daftar Formulir* maupun *Rekap Penerimaan BBM*. Tombol **Unduh PDF** dan **Unduh Excel** selalu tersedia di kedua tab dan mencetak persis data, urutan waktu, moda, dan rentang tanggal yang sedang difilter (PDF menampilkan catatan filter dan header tabel **Executive Corporate Navy `#163a5f`**; logo memakai `PrintLogo::dataUri()`). Tes `FuelFacility\PenerimaanBbmTest` |
| 2026-12-30 | **Render PDF Laporan Project Operasi ±2× lebih cepat, berlaku untuk semua PDF laporan** (`App\Support\PdfFonts`, `PdfWriter`, `PdfCanvas`, `SectionPdfRenderer`, `patrol-check-mesin-pdf.blade.php`, `config/reports.php`): (1) huruf DejaVu diperkecil sekali lalu dipakai bersama, tidak lagi dibongkar di setiap bagian; karakter di luar daftar tetap lewat cara lama; (2) tiap bagian disimpan begitu selesai sehingga render yang terputus melanjutkan; (3) pembagian kerja antar proses menurut jumlah elemen; (4) sel checklist Patrol Check tanpa spasi kosong (±20% lebih ringan, cetakan sama). 186 bagian: 40,8 → 21,9 detik (lokal). Tanpa migrasi; simpanan bagian yang sudah ada tetap dipakai (`VERSION` tetap 4), kecuali lembar Patrol Check yang dirender ulang sekali. Tes: `PdfFontsTest`, `SectionPdfRendererTest`. |
| 2026-12-30 | **Menu Akses Input Pengusahaan Koordinator hanya tampil di desktop/laptop** (`resources/js/layouts/mobile/modules.ts`, `resources/js/layouts/mobile/menus/har-project.ts`, `resources/js/layouts/mobile/types.ts`, `resources/js/components/app-sidebar.tsx`, `.ai/rules/mobile.md`). Untuk `koordinator_operasi`, `koordinator_pemeliharaan`, dan `koordinator_k3`, menu Input Akses 2 / Pengusahaan (termasuk Rencana & Realisasi, Laporan Kegiatan, dan Input Logistik pada Pemeliharaan) kini disembunyikan di tampilan handphone (`< 768px`, baik pada shell HP `operasi-project`/`har-project`/`k3-project` maupun fallback drawer `AppSidebar`) agar daftar menu mobile tetap ringkas. Izin backend, pengajuan Laporan non-project, tampilan desktop/laptop, serta seluruh role lain (`tl_*`, `staf_*`, `harmes`, `harlist`, `operator`, `project_leader_operasi`, `super_admin`) tidak berubah. |
| 2026-12-30 | **Tampilan ceklis tabel lebih dominan & tegas pada Laporan PdM dan laporan lainnya** (`Pdm\DocumentController::BODY_VERSION = 9`, `pdm/jadwal/{harian,pembuatan-ik,patrol-check,program-5s-5r}-pdf.blade.php`, `pdm/input/partials/{styles,form-section}.blade.php`, `pdm/input/{permit-to-work,realisasi-prediktif}-pdf.blade.php`, `reports/jadwal-kegiatan-pdf.blade.php`, `k3/jadwal/{kegiatan-rutin,pembuatan-ik}-pdf.blade.php`, `har/jadwal/pembuatan-ik-pdf.blade.php`, `operasi/jadwal/patrol-check-pdf.blade.php`, `logistik/jadwal/partials/styles.blade.php`, `{operasi,har,k3}/input/program-5s5r-pdf.blade.php`, `operasi/input/{flm-monitoring,checklist-commissioning-mesin}-pdf.blade.php`). Mengganti ceklis tipis/kecil di atas sel polos atau merah polos dengan sel berlatar kontras tinggi dan simbol `✓` tebal lebih besar (`#bbf7d0` / `#14532d` untuk realisasi/`OK`/Close, `#86efac` / `#052e16` untuk centang pada kolom hari libur/merah, `#fef3c7` / `#92400e` untuk rencana/Open, `#fee2e2` / `#991b1b` untuk Tidak/`NOK`/Abnormal, `#bfdbfe` / `#1e3a8a` untuk rencana Realisasi Prediktif, `#e2e8f0` / `#334155` untuk N/A). Simbol tetap `✓` (U+2713) & `☐` (U+2610) agar kompatibel penuh dengan `PdfFonts`; dokumen tersimpan Laporan PdM `v8` otomatis dibangun ulang saat dibuka atau diekspor PDF. Tes `Pdm\LaporanPdmTest` |
| 2026-12-30 | **Menu input diberi nama laporan yang diisinya** (§6.1) (`lib/pengusahaan-menus.ts` `pengusahaanMenuTitle()`, `app-sidebar.tsx`, `pages/pengusahaan/index.tsx`, `layouts/mobile/types.ts`). User: "gunakan nama yang mudah dimengerti bahwa output inputan itu laporan pengusahaan"; dari tiga pilihan dipilih "Input Laporan Operasi". Akses 2: Input Operasi → **Input Laporan Operasi**, Input Pemeliharaan → **Input Laporan Pemeliharaan**, Input/Formulir K3 & Keamanan → **Input/Formulir Laporan K3**; Akses 1: Input/Formulir Project → **Input/Formulir Laporan Project**. Judul halaman, breadcrumb, tombol kembali, bagian menu HP, tombol "Tarik dari Input Project", dan catatan "Sumber" di laporan ikut. Di HP, input Laporan Project dan input laporan bidang kini dua bagian terpisah untuk Operasi dan Pemeliharaan (dulu tercampur dengan satu nama di Super Admin, Harmes, dan Harlist). Alamat halaman, izin, data, dan nama laporan tidak berubah. Tes: `InputMenuNameTest` |
| 2026-12-30 | **Tanda "Harus diisi / Otomatis, bisa dikoreksi / Hanya dilihat" di 62 menu Akses 2** (§6.1) (`lib/menu-fill.ts`, `fill` di `lib/pengusahaan-menus.ts`, `components/pengusahaan/menu-fill.tsx`, `PageHeader`, `InputPageHeader`, `mobile-module-layout.tsx`). User: "di beritahu data mana yang harus di inputkan mana yang hanya di gunakan untuk monitoring saja atau angkanya terisi otomatis tetapi bisa di edit". Tiap menu diperiksa terhadap controller dan sumber datanya: 37 harus diisi, 18 otomatis, 7 hanya dilihat. Keterangan menu yang sudah tidak benar dibetulkan (kWh / kCal bukan lagi "diisi manual"; Jam Pembangkit dan Jumlah Kali Gangguan terisi dari Logsheet / Start Stop, bukan "bisa diambil"). Catatan di Pemakaian Bahan Bakar kini menyebut sel kosong memakai angka Stand Flow Meter BBM. Data, izin, dan perhitungan tidak berubah. Tes: `MenuFillTest` |
| 2026-12-30 | **Formulir PdM tersimpan otomatis masuk ke Laporan PdM (`BODY_VERSION = 10`)** (`PdmDocumentBuilder::formulirSources()`, `pdm/laporan/document-body.blade.php`, `Pdm\DocumentController::BODY_VERSION = 10`, `EmbedsReportLogo`, `ScopedHtmlFragment`). Lembar **Formulir PdM** yang sudah diinput pada unit & bulan laporan (**Tekanan Pembakaran**, **Tekanan Vibrasi**, dan **Kualitas Pelumas** termasuk foto sampel terunggah, diagram sensor vibrasi, standar/analisa/CBA, serta tanda tangan) kini otomatis dilampirkan sebagai bagian **VI. FORMULIR PdM PEMBANGKIT** (portrait) dan tercatat di Daftar Isi hanya bila ada data tersimpan pada periode tersebut (tidak memunculkan lembar kosong). Bagian IV (6 Jadwal) & Bagian V (12 Input termasuk rekap Pelumas/Vibrasi & IK PdM) yang sudah ada tidak diubah. Aset gambar & tanda tangan tetap memakai URL publik/`/storage/` di HTML editor (bebas `data:image/png;base64`) lalu di-inline otomatis saat ekspor PDF; `images/har/vibration-diagram.png` ditambahkan ke `EmbedsReportLogo` & `ScopedHtmlFragment::LOGOS`. Tes `Pdm\LaporanPdmTest` |
| 2026-12-30 | **Kolom Eviden Checklist 5S5R PdM berupa foto langsung (`BODY_VERSION = 11`)** (`PdmForm`, `Checklist5s5rForm`, `PdmFormDocuments`, `FormInputController`, `PdmDocumentBuilder`, `Pdm\DocumentController::BODY_VERSION = 11`, `FragmentGridBuilder`, `pdm/input/partials/{styles,form-section}.blade.php`, `components/pdm/form-input-page.tsx`, `lib/pdm-input-excel.ts`). Mengubah kolom `Eviden` pada `/pdm/input/forms/checklist-5s5r` dari teks biasa (yang sebelumnya menampung tautan `blob:` mati) menjadi unggah & pratinjau foto per baris (`type: 'image'`), lengkap dengan dukungan draft, kompresi gambar (`prepareImageFile`), pembersihan otomatis teks `blob:` lama, penghapusan berkas lama saat foto diganti/dihapus, pemenuhan syarat foto eviden (`RequiredEvidence`), pratinjau thumbnail `.cell-photo` di PDF/Laporan PdM (memakai URL `/media/public/` di HTML editor & di-inline lewat `PdfPhoto` saat ekspor PDF), serta penanda `Foto terlampir` pada grid/Excel. Data Patrol Check PdM (Jadwal Piket, Patrol Check PdM, dan Checklist Patrol Check PdM) tetap sudah ditarik penuh di Laporan PdM sehingga tidak diubah. Tes `Pdm\PdmFormInputTest`, `Pdm\LaporanPdmTest` |
| 2026-12-31 | **Perbaikan tabel terpotong & bergeser pada PDF Laporan PdM & MATLEV (`BODY_VERSION = 12`)** (`Pdm\DocumentController::BODY_VERSION = 12`, `pdm/input/rekap-pdf.blade.php`, `pdm/input/partials/{styles,form-section}.blade.php`, `pdm/input/{kesiapan-apd,sample-monitoring,permit-to-work,realisasi-prediktif}-pdf.blade.php`, `pdm/jadwal/{harian,patrol-check,program-5s-5r,meeting,piket-on-call,pembuatan-ik}-pdf.blade.php`). Memperbaiki kolom yang bergeser/terpotong saat melintasi batas halaman DomPDF (contoh Vibrasi hal. 22–23 PLTD Wua-Wua): (1) `rekap-pdf.blade.php` menghilangkan seluruh `rowspan` di `<tbody>` — rekap multi-baris (Vibrasi, portrait A4) dirender per mesin sebagai blok tabel 8 kolom ber-`<colgroup>` 100% + banner mesin di `<thead>` + baris catatan di bawah (`page-break-inside: avoid`), sedangkan rekap ringkas (Pelumas, 16 kolom landscape A4) memakai `table-layout: fixed` + `<colgroup>` 100% tanpa `rowspan`; (2) seluruh tabel form input & jadwal PdM diberi `table-layout: fixed`, `word-wrap: break-word`/`overflow-wrap: break-word`, dan `<colgroup>` persentase total 100% (termasuk penghapusan `white-space: nowrap` pada nama `piket-on-call-pdf`), mengganti `rowspan="2"` RENCANA/REALISASI menjadi pasangan `.pair-top`/`.pair-bot`, serta memperbaiki `colspan="14"` → `colspan="15"` pada `pembuatan-ik-pdf`. Orientasi PDF (`vibrasi` portrait, `pelumas` landscape) dan ekstraksi Excel (`FragmentGridBuilder`) tetap terjaga. Tes `Pdm\PdmFormulirRecapTest`, `Pdm\LaporanPdmTest` |
| 2026-12-31 | **Perbaikan lebar kolom `Nama Peralatan` PdM PDF & TTD QR terverifikasi pada seluruh Formulir/Jadwal PdM & Pemeliharaan** (`Pdm\DocumentController::BODY_VERSION = 13`, `Har\DocumentController::BODY_VERSION = 29`, `Har\LaporanPengusahaanController::BODY_VERSION = 12`, 12 view PDF PdM, `FormulirSignatureService`, `SignatureQrService`, `SignatureVerificationController::qr()`, `ReportWorkflowService::refreshSignatureBlocks()`, `EmbedsReportLogo`, 13 `Har*PdfBuilder` & `har/formulir/*-pdf.blade.php`, `PdmFormulirController`, `PdmDocumentBuilder`, `HarReportBuilder`, `InspeksiP0P5Controller`, `DailyMeetingController`, `BaseInstruksiKerjaController`, `Har`/`Pdm\InstruksiKerjaController`, `jadwal-signatures.blade.php`, `pdm/jadwal/*-pdf.blade.php`). (1) Menghapus `<colgroup>` yang diabaikan DomPDF pada 12 template PDF PdM dan memasang `style="width: X%;"` langsung pada setiap sel daun `<th>` (`colspan === 1`, total 100%) sehingga kolom `Nama Peralatan` mendapat lebar proporsional (23,5% pada Jadwal Harian PdM). (2) Menghapus seluruh pengambilan gambar tanda tangan master pegawai (`Employee::signature_path`) dan stempel PNG statis (`images/har/signatures/*`) pada 13 formulir teknis PdM/HAR, Job Card P0-P5, Daily Meeting (tanda tangan canvas peserta `.hadir` tetap dipertahankan), Instruksi Kerja HAR/PdM, dan lembar jadwal PdM/HAR: pembuat formulir otomatis bertanda tangan QR saat tersimpan (`fm{code}{id}`, `dm{id}`, `ik{h|p}{id}`, `jck{id}`), sedangkan slot Project Leader, Team Leader, dan Manager UL disinkronkan secara dinamis ke alur approval berjenjang `ReportWorkflow` (termasuk penyegaran otomatis `wf-sig-slot` pada dokumen tersimpan saat approve/reject). Endpoint publik `verifikasi-ttd/qr/{ref}/{token}.png` & `verifikasi-ttd/{ref}/{token}` melayani gambar QR dan halaman verifikasi metadata; `content_html` tetap bebas `data:image/png;base64` dan di-inline saat ekspor PDF via `EmbedsReportLogo`. Tes `Pdm\PdmFormulirRecapTest`, `Pdm\LaporanPdmTest`, `Pdm\PdmFormulirTest`, `Har\LaporanPemeliharaanPdmIntegrationTest` |
| 2026-12-31 | **Barcode QR Audit Aktivitas Sudut Kanan Bawah Hanya pada Logsheet Operator** (`app/Http/Middleware/StampDocumentAuditQr.php`, `tests/Feature/Reports/DocumentAuditQrTest.php`). Membatasi stempel barcode QR audit aktivitas (`DOC-...` / `verifikasi-dokumen/`) di sudut kanan bawah halaman hanya untuk PDF Logsheet Operator (`operator.logsheet.pdf`). Laporan Project, Laporan Pengusahaan, Laporan UL, Formulir, Lembar Mutasi, dan seluruh laporan PDF lain tidak lagi diberi barcode sudut kanan bawah tersebut. Tautan verifikasi publik `DOC-...` lama maupun seluruh QR tanda tangan elektronik (`verifikasi-ttd/{ref}/{token}`) tetap aktif dan tidak berubah. Tes `Reports\DocumentAuditQrTest` |
| 2026-12-31 | **Checklist 5S5R, Patrol Check PdM & Checklist Patrol Check PdM Per Tanggal, Tata Letak Program 5S 5R & Mobile (`BODY_VERSION = 14`)** (`PdmForm::perDay()`, `dateField()`, `dayOf()`, `dayRecapMeta()`, `Checklist5s5rForm`, `PatrolCheckPdmForm`, `ChecklistPatrolCheckPdmForm`, `PdmFormDocuments`, `FormInputController`, `routes/pdm.php`, `PdmDocumentBuilder`, `Pdm\DocumentController::BODY_VERSION = 14`, `K3DivisionFeed`, `JadwalRealisasiSync`, `ScheduleTaskTracker`, `{checklist-5s5r,patrol-check-pdm,checklist-patrol-check}-pdf.blade.php`, `components/pdm/checklist-5s5r-mobile.tsx`, `components/pdm/form-input-page.tsx`, `lib/pdm-input-excel.ts`). Tanpa migrasi baru, penyimpanan `checklist-5s5r`, `patrol-check-pdm`, dan `checklist-patrol-check` ditingkatkan menjadi satu dokumen per tanggal memakai kolom `pdm_form_documents.subject` berformat `'YYYY-MM-DD'` (dokumen lama `subject = ''` tetap terbaca dan otomatis diupgrade saat disimpan ulang). Ketiga halaman di desktop diselaraskan dengan tata letak *Program 5S 5R*: filter `Unit | Bulan | Tahun | Tanggal` (`DaySelect` `< [Jum, 25 Terisi] >`), badge status terisi di kanan, pill tanggal aktif & tombol cepat (**Isi Semua Standar** / **Isi Semua Ya (Normal)** / **Isi Semua OK**), kalkulasi rekap langsung di layar, sinkronisasi kolom tanggal identitas (`tanggal` / `tanggal_patroli`) dengan pemilih tanggal, serta tabel **Rekap Pelaksanaan Bulan Ini** di bagian bawah (`Buka` / `Sedang Dibuka` & `Hapus` dengan pembersihan foto `DELETE /pdm/input/forms/{form}`). Pada tampilan **mobile**, ketiga form memakai alur `MobileEntryList` → `MobileFormScreen` lengkap dengan pemilih tanggal `DaySelect`, tombol hapus tanggal, `PdmChecklist5s5rMobile` (5 kartu S yang dapat dilipat, centang `Standar` sekali ketuk, unggah foto per baris), `PdmPatrolCheckMobile`, dan `MobileCompactRows` (ketiganya langsung menampilkan checklist di HP tanpa blok *Identitas formulir/patrol*, data header otomatis tetap tersimpan) beserta rekap langsung. PDF bulanan tanpa `?day=` mencetak seluruh tanggal tersimpan (dengan jeda halaman per tanggal), `?day=` mencetak satu tanggal; Laporan PdM menampilkan tiap tanggal tersimpan, sementara `Jadwal PdM`, `K3DivisionFeed`, dan `ScheduleTaskTracker` membaca seluruh tanggal. Tes `Pdm\PdmFormInputTest` |
| 2026-12-31 | **Foto eviden PTW Operasi 403 diperbaiki**: folder `operasi-ptw/` belum terdaftar di `PublicMediaController::ALLOWED_PREFIXES`, sehingga setiap foto PTW ditolak (403) di halaman PTW Operasi, di desktop maupun HP. Foto yang sudah diunggah tetap tersimpan dan langsung tampil; PDF tidak terpengaruh (foto ditanam dari berkas). Tes `Operasi\PermitToWorkEvidenceTest` kini membuka fotonya, tidak hanya memeriksa alamatnya |
| 2026-12-31 | **Render PDF laporan lebih cepat di server hosting** (`SectionPdfRenderer`, `RenderReportPdfParts`, `config/reports.php`): keluhan Laporan Project Pemeliharaan lama di *Bagian 39 dari 40*. Salah satu penyebabnya: delapan proses selalu dinyalakan walau jatah CPU hosting kecil, sehingga waktu habis untuk menyalakannya. Kini jumlah proses mengikuti banyaknya kerja, proses utama ikut merender, dan semua mengambil dari satu antrean. Tiruan server CPU kecil, 31 bagian dari nol: 11,5 → 8,4 detik. Render di atas 15 detik mencatat bagian terlamanya di log. Cetakan, simpanan bagian, dan `BODY_VERSION` tidak berubah. Sekalian `StampDocumentAuditQr`: alamat asal yang tidak dikenal tidak lagi membuat berkas PDF 404 (§9) |
| 2026-12-31 | **Geser kursor di semua jadwal & tanda seragam** (`hooks/use-drag-cells.ts`, `lib/jadwal-mark.ts`): di jadwal Logistik, PdM, Operasi, Pemeliharaan, K3, dan UP Kendari, tekan lalu geser mengubah status beberapa sel sekaligus seperti Absensi; sel yang terlewati gerakan cepat ikut terisi, dan tabel tidak bergeser dari kursor saat pemberitahuan draf muncul (`lib/keep-in-place.ts`). Hanya ada satu tanda, **✓**: angka 1 dan tanda bulat tidak dipakai, sel tanpa data kosong, rencana di jadwal satu baris cukup berwarna. PDF & Excel Kegiatan dan IK Logistik serta Pembuatan IK Pemeliharaan, K3, PdM mengikuti. Lembar Inspeksi Tempat Kerja K3 juga memakai ✓ / kosong. Dijaga tes `ScheduleMarkTest` (§8) |
| 2026-12-31 | **Inspeksi Checklist 5S5R Logistik per tanggal** (`LogistikJadwal`, `JadwalSheetController`, `checklist-5s5r-mobile.tsx`, `Logistik\DocumentController::BODY_VERSION = 6`): filter **Tanggal** di desktop dan HP menggantikan 15 nomor pelaksanaan; kolom rekap = tanggal bulan itu, rencana bawaan tetap 15 per item. Isian lama nomor 1–15 terbaca sebagai tanggal 1–15. Tautan tugas membuka tanggalnya. Foto tetap per item per bulan (§8.8) |
| 2026-12-31 | **PTW PdM & Logistik sama dengan PTW Operasi, dengan foto eviden** (`components/operasi/permit-to-work-page.tsx`, `Pdm\PermitToWorkController`, `PermitToWorkForm`, `LogistikFormRows`, migrasi `2026_12_30_184246_add_eviden_to_pdm_permit_to_works_table`, `Pdm\DocumentController::BODY_VERSION = 15`): kolom **Eviden** dengan unggah foto wajib di tiap baris terisi, tercetak di PDF, Excel, dan laporan bidangnya. PTW Logistik lama tanpa status dibaca OPEN (§8.8, §8.9, §10.6) |
| 2026-12-31 | **Performance Test terhitung di Resume Laporan Project Operasi** (§8.2): keluhan Resume 0/1 padahal beban 50, 75, dan 100% sudah dicentang. Resume membaca baris REAL, yang dulu harus dicentang terpisah. Kini mencentang beban pada bulan yang sudah berjalan ikut mengisi REAL (desktop, geser, dan HP), dan bulan yang REAL-nya masih kosong disebut di atas tabel dengan tombol *Isi realisasi*. Rumus Resume, data tersimpan, PDF, dan Excel tidak berubah. Tes `Operasi\ResumeStatistikDataTest` |
| 2026-12-31 | **Inventaris Lainnya Logistik memakai tata letak Patrol Check** (§8.8, `components/logistik/form-input-page.tsx`): kotak centang di 62 kolom N / T diganti satu sel per tanggal berisi N atau T, diisi dengan klik atau geser; N tidak menimpa T saat digeser. Warna dan urutan sel dipakai bersama Patrol Checklist (`PATROL_NEXT`, `patrolTone` di `lib/jadwal-mark.ts`). HP, data tersimpan, PDF, dan Excel tidak berubah. Tes `Logistik\FormInputTest` |
| 2026-12-31 | **Laporan Project Pemeliharaan: tabel panjang dirender per lembar seperti laporan non project** (§9, `LongTableSheets`, `OrientationPdfMerger::renderSections(rowsPerSheet:)`, `Har\DocumentController::ROWS_PER_SHEET`): keluhan masih lama di *Bagian 40 dari 41* (2 menit 11 detik). Koreksi atas catatan sebelumnya di tanggal yang sama: satu bagian berat memang bisa menahan seluruh laporan, yaitu tabel sebulan penuh yang dicetak sebagai satu bagian. Tiruan 250 baris Kondisi Abnormal dan 400 baris Material pada 2 inti CPU, dari nol: 18,8 → 13,5 detik, isi dan urutan baris sama, 64 → 66 halaman karena tiap lembar mulai di halaman baru. Jumlah baris di server belum diketahui; bila masih lama, lihat baris *Report PDF render took long* di log. `BODY_VERSION` dan simpanan bagian tidak berubah. Tes: `LongTableSheetsTest`, `LaporanPemeliharaanPartsTest` |
| 2026-12-31 | **Laporan Project Pemeliharaan: Resume Statistik di halaman awal, centang hijau, tanda tangan meeting rapi** (§9). (1) Resume Statistik dua lembar landscape dengan grafik 3D, tepat setelah Sampul, bentuknya sama dengan Laporan Project Operasi dan K3 (`HarResumeStatistik`). Resume lama mencetak angka bawaan bila data kosong (100–136% untuk bulan tanpa isian); kini semua dari data nyata dan yang kosong tertulis *Belum ada input*. (2) Centang di Jadwal Kegiatan, Jadwal Pembuatan IK, dan Patrol Check berlatar hijau seperti halaman inputnya; huruf R di Jadwal IK diganti sel kuning. (3) Tanda tangan di daftar hadir Daily Meeting tidak lagi naik keluar baris dan menutup garis tabel; nomor genap menandatangani di sisi kanan. `BODY_VERSION` tidak dinaikkan agar suntingan dokumen tersimpan tidak hilang: dokumen yang sudah disimpan memakai bentuk baru setelah *Muat Ulang dari Data*. Laporan Pemeliharaan non project tidak berubah. Tes: `Har\ResumeStatistikTest`, `Har\DailyMeetingTest` |
| 2027-01-01 | **Halaman Persetujuan: terlihat sudah sampai tahap mana dan siapa berikutnya** (§8.10, `components/approval-steps.tsx`, `SuperAdminApprovals`, `ApprovalInbox`, `UlReportWorkflow::queue()`): tiap laporan dan SPKL menampilkan semua tahap dengan jabatan, nama, dan waktu tanda tangan; giliran sekarang berlatar biru, berikutnya ditandai. Satu komponen dipakai halaman Super Admin, antrean penanda tangan, Dashboard, dan panel Jenjang Approval. Di halaman Super Admin absensi dan mutasi menulis siapa yang memutuskan, logsheet menjadi tabel per unit (7 hari pertama, sisanya lewat tombol), dan bagian yang kosong cukup satu kalimat. Alur, izin, dan tombol persetujuan tidak berubah; tidak ada migrasi. Tes: `SuperAdminApprovalsTest`, `FormLemburTest`. |
| 2027-01-01 | **Master Tangki BBM PLTD Langara diisi** (§8.1 Detail Opname, migrasi `2027_01_01_105842_seed_pltd_langara_fuel_tanks`): 11 tangki bulanan (T-1 s.d. T-11, total 285 KL, Storage). Tangki tiap mesin sengaja tidak dimasukkan (keputusan user di hari yang sama). Jenis BBM mengikuti tangki unit yang sudah ada, supaya jenis BBM di lembar dan laporan tidak berubah. Dua tangki contoh bawaan (*Tangki Timbun #1* dan *Tangki Harian #1*) dinonaktifkan, tidak dihapus, sehingga opname lamanya tetap tersimpan. Tes: `LangaraFuelTanksMigrationTest`. |
| 2027-01-01 | **Logsheet Beban Mesin dan Penyulang PLTD Langara: satu lembar untuk semua mesin, diisi per jam** (§8.1 Detail Logsheet). Templatenya sudah ada sejak 2026-12-19 tetapi tidak dipakai mesin mana pun sehingga tidak bisa dibuka operator; kini menjadi milik unit (`logsheet_templates.unit_id`) dan muncul sebagai pilihan kedua di Logsheet Operator, di samping Per Mesin. TOTAL terisi sendiri, PDF & Excel memakai kop FMKD-306-14.2.1-Ff. Isian disimpan di tabel sendiri, jadi logsheet per mesin dan semua hitungannya tidak berubah. Migrasi: `2027_01_01_121906_create_operator_unit_logsheets_tables`, `2027_01_01_121909_let_pltd_langara_fill_beban_mesin_penyulang_for_all_machines`. Tes: `LogsheetUnitLangaraTest`. |
| 2027-01-01 | **Review Logsheet: lebih mudah dibaca, semua parameter langsung tampil, tanda tangan hanya di PDF** (§8.1, `operator/logsheet/index.tsx`, `logsheet-review-panel.tsx`, `logsheet-review-detail.tsx`, `logsheet-review-sheets.tsx`, `LogsheetController::reviewSheets`): blok tanda tangan keluar dari halaman dan tetap tercetak di PDF. Di desktop, tabel Kondisi Mesin dikelompokkan menurut status (jumlah per status tidak lagi tampil dua kali), halaman membuka mesin yang beroperasi lebih dulu, dan semua lembar mesin itu tampil berurutan dengan semua parameternya tanpa tombol "Tampilkan tabel logsheet"; saat mesin berhenti, jam kosongnya menjadi satu baris. Kolomnya dirapatkan sehingga lembar 22 parameter muat di laptop 1366 px tanpa digeser. **Salin ke Excel** menyalin semua lembar yang tampil beserta nama lembarnya, dan angka desimal kini masuk sebagai angka yang benar (dulu 8.713 menjadi 8713 dan 411.5 menjadi teks). Halaman operator, mode koreksi, tampilan HP, dan isi PDF/Excel tidak berubah; tidak ada migrasi. Tes: `LogsheetReviewSheetsTest`, `LogsheetDailyReviewTest`. |
| 2027-01-02 | **Render Laporan Project Operasi: ±3× lebih cepat dan tidak lagi berhenti di tengah** (§9.2, `PatrolChecklistRows`, `SectionPdfRenderer`, `OrientationPdfMerger`, `BackgroundReportPdf`, `Operasi\LaporanDocumentController::ROWS_PER_SHEET`, `PrintLogo::whiteFile`): keluhan render lama lalu *PDF gagal dibuat*. Lembar Patrol Check digambar langsung dan dirender per 10 lembar, tabel sebulan dipotong per lembar, logo lampiran satu berkas, proses otomatis maks. 4. Render yang dihentikan server dilanjutkan dari bagian yang sudah jadi dengan lebih sedikit proses, dan sebabnya tercatat di log. Tampilan dan isi laporan tidak berubah (`BODY_VERSION` dan `SectionPdfRenderer::VERSION` tetap, dokumen yang sudah diedit aman). Tanpa migrasi. Tes: `PatrolChecklistRowsTest`, `LaporanOperasiPartsTest`, `BackgroundReportPdfTest`, `OrientationPdfMergerTest`. |
| 2027-01-02 | **Lembar Mutasi: kotak Catatan Meeting Shift di atas tanda tangan** (§8.1, `MutasiController`, `operator/mutasi/index.tsx`, `mutasi-pdf.blade.php`, `operator-mutasi-excel.ts`; kolom `operator_mutasis.catatan_meeting_shift`, migrasi `2027_01_01_162902_add_catatan_meeting_shift_to_operator_mutasis_table`): permintaan user. Isian opsional, tidak dibawa dari shift sebelumnya, terkunci bersama lembarnya setelah diterima. Di PDF kotak ini mengambil tempat dari baris kosong tabel *Gangguan feeder / start-stop Mesin*, sehingga jumlah halaman tidak bertambah. **Perlu `php artisan migrate`** sebelum lembar bisa disimpan. Tes: `MutasiTest::test_the_meeting_shift_note_is_saved_and_printed_above_the_signatures`. |
| 2027-01-02 | **Laporan UL: kop PLN Nusantara Power UP Kendari, logo lebih besar, footer bernama unit** (§8.13, `UlReportDocumentBuilder`, `reports/ul-document/*`, `lib/ul-ppt.ts`): kop "Jasa Pendukung Teknis" diganti di dokumen, PDF, Excel, dan sampul PPT; logo kiri 190 px proporsional (di PPT tidak lagi gepeng); footer menyebut pembangkitnya; kolom Perubahan dan Penilaian di tabel Indikator Utama dihapus. Dokumen tersimpan ikut saat ditampilkan, `BODY_VERSION` tetap. |
| 2027-01-02 | **Bulan laporan terkunci sampai 10 hari sebelum tanggal pengajuan, kecuali untuk Super Admin** (§9.3, `ReportPeriodLock`, `EnsureReportPeriodIsOpen`, `use-report-period-lock.ts`, `ReportPeriodNotice`): keluhan laporan Januari bisa dibuka dan diajukan padahal yang harus diajukan Desember. Dikunci di filter tanggal, alamat langsung, PDF, simpan, dan pengajuan. Input, Resume Bulanan, SLA, dan Monitoring bulan berjalan tetap terbuka. Tanpa migrasi. |
| 2027-01-02 | **Laporan Input Data Aplikasi di Laporan Project Operasi, Pemeliharaan, PdM, dan Logistik** (§8.2, `BaseInputAplikasiController`, `input_aplikasis`, `reports/input-aplikasi-pdf`): lembar input baru untuk Operasi, Pemeliharaan, dan PdM sesuai layout user; Logistik memakai lembarnya yang sudah ada dengan kop dan warna yang sama. Di Laporan Operasi lembar ini menjadi poin 14; tabel kWh/BBM harian yang dulu di sana dicetak sesudahnya sebagai *Data Harian Pembangkit* hanya bila terisi. Baris *Input Data Aplikasi* di Resume Statistik Operasi dan Pemeliharaan (sempat diminta dihapus, lalu diminta kembali pada hari yang sama) kini dihitung dari lembar ini, bukan dari hari kWh mesin; bulan yang lembarnya belum disimpan tidak menurunkan rata-rata. `BODY_VERSION` tetap, dokumen tersimpan memakainya setelah *Muat Ulang dari Data*. Perlu migrasi. |
| 2027-01-02 | **Warna centang Patrol Check Mesin dan tindak lanjut Kondisi Abnormal; Jadwal Piket Patrol Check di Laporan Project Pemeliharaan dirapikan** (§8.2, §9.2, `patrol-check-mesin-pdf`, `kondisi-abnormal-pdf`, `har/laporan/document-body`, `har/jadwal/patrol-check-pdf`, `HarReportBuilder::buildJadwalSections`): permintaan user. Patrol Check bulanan: N hijau, T merah; halaman yang hanya berisi NOTE hilang. Kondisi Abnormal (Operasi dan Pemeliharaan): SR/FLM/Lainnya yang dicentang hijau. Jadwal Piket Patrol Check: daftar petugas dan angka sama dengan halaman jadwal (tanpa operator shift), tabel muat di kertas, baris tidak terbelah. Periode "DESEMBER 2026 2026" di lembar P0–P5, On Call, dan Patrol Check diperbaiki. `BODY_VERSION` tetap: lampiran Patrol Check Mesin langsung ikut, isi dokumen yang sudah disimpan ikut setelah *Muat Ulang dari Data*. Tanpa migrasi. |
| 2027-01-02 | **Dashboard: filter Per Bulan dan Per Tahun** (§7.2, `DashboardPeriod`, `FinishedMonths`, `DashboardController::period()`, kelima `*Dashboard`, `UpKendariDashboard`, `period-filter.tsx`, `SCurve` berlabel bulan): permintaan user. Semua bagian modul, grafik, pembanding, dan riwayat aktivitas mengikuti periode; bulan berjalan tetap bawaan dan angka laporan tidak berubah. Persen perubahan di kartu angka pindah ke baris pembanding supaya angka besar tidak terpotong. Menyimpan logsheet selalu memperbarui `updated_at`-nya, juga bila hanya angkanya yang berubah. HP tidak berubah. Tanpa migrasi; perlu `npm run build`. Tes `Dashboard\DashboardPeriodTest`, `Dashboard\FinishedMonthsTest` |
| 2027-01-02 | **Jadwal Piket Pemeliharaan (On Call) hanya untuk personil Pemeliharaan** (§8.4, `HarPersonnel`, `Har\JadwalPiketOnCallController::rows()`, `HarReportBuilder`, `ScheduleCatalog`): permintaan user; menggantikan keputusan 2026-12-23 untuk jadwal ini saja. Sebelumnya baris bawaan memuat semua pegawai unit dan Tambah Personil memuat PdM, Logistik, dan Project Leader. Nama bagian lain tidak tampil di halaman, PDF, Excel, laporan, dan pengingat, dan ditolak saat disimpan dengan menyebut namanya. Personil tanpa Data Pegawai tetap bisa diketik. Tanpa migrasi; perlu `npm run build`. Tes `Har\JadwalPiketOnCallTest`, `Pdm\PdmJadwalIkOnCallTest` |
| 2027-01-02 | **PTW PdM, Logistik, dan Pemeliharaan diambil dari PTW Operasi** (§8.4, `OperasiPermitToWork::filled()`, `Pdm\PermitToWorkController::permits()`, `LogistikForm::fromOperasi()`, `LogistikFormRows::entries()`, `InputCatalog::PTW_OPERASI`, `JadwalRealisasiSync`, `permit-to-work-page.tsx`): permintaan user. Halaman PTW PdM dan Logistik kini hanya-baca; halaman, PDF, Excel, dan bagian PTW di Laporan Project PdM, Logistik, dan Pemeliharaan memuat PTW Operasi beserta foto evidennya. Rute simpan PTW PdM dihapus dan simpan PTW Logistik dijawab 404. Realisasi jadwal, kelengkapan input, dan SLA kedua bidang ikut PTW Operasi. Isian lama PdM / Logistik tidak dihapus dan hanya tampil pada bulan tanpa PTW Operasi. Tanpa migrasi. |
| 2027-01-02 | **Patrol Check desktop diisi dengan tekan lalu geser** (§8, `components/har/lembar-page.tsx`, `operasi/input/patrol-check-mesin/index.tsx`, `patrol-check-checklist-view.tsx`, `components/pdm/form-input-page.tsx`, memakai `hooks/use-drag-cells.ts` yang sama dengan jadwal): permintaan user "buat bisa checklist sekaligus, dengan cara di hold cursornya kemudian di geser". Berlaku di Laporan Patrol Check Pemeliharaan, Patrol Check Mesin Operasi (bulanan dan per shift), dan Patrol Check PdM; kolom Standar Checklist 5S5R PdM ikut karena memakai tabel yang sama. N / Ya tidak menimpa T / TN / Tidak saat digeser. Klik, keyboard, data, PDF, Excel, dan layout HP tidak berubah. Tanpa migrasi; perlu `npm run build`. Tes `ScheduleMarkTest` |
| 2027-01-02 | **Pengaturan Eviden: wajib atau tidak wajib per isian** (§6, §10.6, `EvidenceInput`, `EvidenceSettings`, `RequiredEvidence`, `Admin\EvidenceSettingsController`, `use-evidence-required.ts`, migrasi `2027_01_02_230000_create_evidence_settings_table`): permintaan user "bagian eviden di seluruh bagian, bisa di atur di wajibkan dan tidak wajib di akun super admin". Berlaku di server dan di tampilan HP serta desktop untuk 29 foto di Operasi, Pemeliharaan, K3, Logistik, PdM, dan UP Kendari. Perlu `php artisan migrate` dan `npm run build`. Tes: `Admin/EvidenceSettingsTest`, `Admin/EvidenceSettingsInputsTest`, `EvidenceInputTest`, `RequiredEvidenceTest`. |
| 2027-01-02 | **Jadwal P0–P5 PLTD Wua-Wua Desember 2026 diisi dari jadwal user** (migrasi `2027_01_02_151538_replace_pltd_wua_wua_jadwal_p0_p5_desember_2026`): rencana dan realisasi MAK #1–#5 menggantikan data lama; ganti/tambah pelumas tidak dimasukkan sesuai permintaan. Data lama dicadangkan ke `storage/app/private/migration-backups`. Rencana & Realisasi Pemeliharaan ikut terisi. Laporan Kegiatan tidak diubah. Aman dijalankan ulang dan dilewati bila unit atau mesinnya tidak ada. Tes: `Har/JadwalP0P5WuaWuaDesemberTest`. |
| 2027-01-02 | **Jadwal Piket Patrol Check Pemeliharaan mengikuti Jadwal P0–P5** (§8.4, `PatrolCheckP0P5Plan`, `PetugasDutyPlanner`, `BasePetugasJadwalController`, `JadwalPatrolCheckController`, `JadwalP0P5Controller::store`, `patrol-machines.blade.php`, `patrol-check/index.tsx`): permintaan user "misalkan p1 di mesin MAK, maka otomatis ada jadwal patrol check di mesin tersebut". Menggantikan isi otomatis semua hari kerja (2026-12-02) untuk bulan yang Jadwal P0–P5-nya terisi. Jadwal patrol yang sudah ada tidak berubah sampai tombol otomatis ditekan atau Jadwal P0–P5 disimpan dengan tanggal baru. Tanpa migrasi; perlu `npm run build`. Tes: `Har/JadwalPatrolCheckP0P5Test`. |

## 17. Standar Teknis

| Aspek | Keputusan |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| Frontend | Inertia v3 + React 19 + TypeScript |
| Styling | Tailwind CSS v4 + shadcn/ui, token mengikuti `design.md`; kelas global `excel-sheet` untuk tabel input |
| Auth | Laravel Fortify (login, 2FA, passkey, reset & verifikasi email) |
| Otorisasi | Gate + Policy berbasis permission (dibangun sendiri, tanpa paket pihak ketiga) |
| Routing frontend | Laravel Wayfinder (`@/routes`, `@/actions`; generate dengan `--with-form`) |
| Grid | `react-data-grid` + hook paste dari Excel |
| PDF | `barryvdh/laravel-dompdf` + penggabung PDF orientasi campuran |
| Editor dokumen | TinyMCE (self-host) + x-data-spreadsheet; SheetJS & ExcelJS untuk .xlsx |
| QR | bacon/bacon-qr-code (absensi Daily Meeting, tanda tangan QR terverifikasi via `SignatureQrService`, serta barcode QR audit & metadata sumber data pada seluruh PDF via `DocumentAuditQrService` + `AuditQrPdf`) |
| Grafik 3D | GD + FreeType (`Chart3d`), font DejaVu dari dompdf |
| Presentasi | pptxgenjs (PPT bulanan Laporan UL, dibuat di browser) |
| Notifikasi | Database + Web Push (VAPID), PWA |
| Database | SQLite (pengembangan), siap MySQL/PostgreSQL |
| Testing | PHPUnit (feature test diutamakan) |
| Code style | Laravel Pint, ESLint, Prettier |
| Aturan teknis rinci | `.ai/rules/**` (dipetakan di `.ai/rules/index.md`) |
