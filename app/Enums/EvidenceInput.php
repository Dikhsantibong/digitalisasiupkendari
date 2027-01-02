<?php

namespace App\Enums;

use App\Services\EvidenceSettings;
use App\Support\RequiredEvidence;

/**
 * Every foto eviden an input asks for. Wajib unless the Super Admin switched it
 * off on Administrasi → Pengaturan Eviden (user, 2027-01-02); read that through
 * {@see EvidenceSettings}. {@see RequiredEvidence} takes one of these, so a new
 * photo cannot be checked without appearing on that page. The same values are
 * the EvidenceInput type of resources/js/hooks/use-evidence-required.ts.
 */
enum EvidenceInput: string
{
    case OperasiPatrolCheck = 'operasi-patrol-check';
    case OperasiFlmAwal = 'operasi-flm-awal';
    case OperasiFlmAkhir = 'operasi-flm-akhir';
    case OperasiAbnormal = 'operasi-abnormal';
    case OperasiPtw = 'operasi-ptw';
    case OperasiProgram5s5r = 'operasi-program-5s5r';

    case HarPatrolTemuan = 'har-patrol-temuan';
    case HarPatrolBulanan = 'har-patrol-bulanan';
    case HarAbnormal = 'har-abnormal';
    case HarProgram5s5r = 'har-program-5s5r';
    case HarLaporanKegiatan = 'har-laporan-kegiatan';
    case HarDailyMeeting = 'har-daily-meeting';

    case K3Patroli = 'k3-patroli';
    case K3PatrolSecurity = 'k3-patrol-security';
    case K3TemuanSebelum = 'k3-temuan-sebelum';
    case K3TemuanSesudah = 'k3-temuan-sesudah';
    case K3CctvTerpasang = 'k3-cctv-terpasang';
    case K3CctvTampilan = 'k3-cctv-tampilan';
    case K3FireAlarm = 'k3-fire-alarm';
    case K3Hydrant = 'k3-hydrant';
    case K3Program5s5r = 'k3-program-5s5r';

    /** logistik-{layout of LogistikJadwal} */
    case LogistikPatrol = 'logistik-patrol';
    case LogistikChecklist = 'logistik-checklist';

    /** pdm-{key of the PdmForm} */
    case PdmPatrolCheck = 'pdm-patrol-check-pdm';
    case PdmChecklistPatrol = 'pdm-checklist-patrol-check';
    case PdmChecklist5s5r = 'pdm-checklist-5s5r';
    case PdmKualitasPelumas = 'pdm-kualitas-pelumas';
    case PdmLaporanKegiatan = 'pdm-laporan-kegiatan';

    case UpKendariDokumentasiUkur = 'up-kendari-dokumentasi-ukur';

    /** The input, and which of its photos when it has two. */
    public function label(): string
    {
        return match ($this) {
            self::OperasiPatrolCheck => 'Patrol Check Mesin',
            self::OperasiFlmAwal => 'Monitoring FLM: foto kondisi awal',
            self::OperasiFlmAkhir => 'Monitoring FLM: foto kondisi akhir',
            self::OperasiAbnormal, self::HarAbnormal => 'Kondisi Abnormal & Gangguan',
            self::OperasiPtw => 'Permit To Work (PTW)',
            self::OperasiProgram5s5r, self::HarProgram5s5r, self::K3Program5s5r => 'Program 5S 5R',
            self::HarPatrolTemuan => 'Patrol Check: foto temuan',
            self::HarPatrolBulanan => 'Patrol Check: foto patrol',
            self::HarLaporanKegiatan => 'Laporan Kegiatan Pemeliharaan',
            self::HarDailyMeeting => 'Daily Meeting',
            self::K3Patroli => 'Patroli Keamanan',
            self::K3PatrolSecurity => 'Patrol Check Security',
            self::K3TemuanSebelum => 'Unsafe Action & Unsafe Condition: eviden sebelum',
            self::K3TemuanSesudah => 'Unsafe Action & Unsafe Condition: eviden sesudah',
            self::K3CctvTerpasang => 'Daftar CCTV: foto terpasang',
            self::K3CctvTampilan => 'Daftar CCTV: foto tampilan',
            self::K3FireAlarm => 'Inspeksi Fire Alarm',
            self::K3Hydrant => 'Inspeksi Hydrant',
            self::LogistikPatrol => 'Patrol Checklist',
            self::LogistikChecklist => 'Inspeksi Checklist 5S5R',
            self::PdmPatrolCheck => 'Patrol Check PdM',
            self::PdmChecklistPatrol => 'Checklist Patrol Check PdM',
            self::PdmChecklist5s5r => 'Inspeksi Checklist 5S5R PdM',
            self::PdmKualitasPelumas => 'Formulir Lube Quality: foto sampel / hasil scan',
            self::PdmLaporanKegiatan => 'Laporan Kegiatan PdM',
            self::UpKendariDokumentasiUkur => 'Formulir CBM PDM: dokumentasi ukur',
        };
    }

    /** When the input asks for the photo. */
    public function condition(): string
    {
        return match ($this) {
            self::OperasiPatrolCheck => 'Setiap peralatan yang Tidak Normal (T / TN)',
            self::OperasiFlmAwal, self::K3TemuanSebelum => 'Setiap temuan',
            self::OperasiFlmAkhir => 'Saat temuan ditutup (Close)',
            self::OperasiAbnormal, self::HarAbnormal => 'Setiap laporan',
            self::OperasiPtw => 'Setiap PTW (juga yang tampil di Pemeliharaan, Logistik, dan PdM)',
            self::OperasiProgram5s5r => 'Setiap tanggal dan shift yang diisi',
            self::HarProgram5s5r, self::K3Program5s5r => 'Setiap tanggal yang diisi',
            self::HarPatrolTemuan => 'Setiap peralatan yang Tidak Normal (T)',
            self::HarPatrolBulanan, self::K3Patroli, self::K3PatrolSecurity => 'Minimal satu foto per bulan',
            self::HarLaporanKegiatan, self::PdmLaporanKegiatan => 'Setiap kegiatan',
            self::HarDailyMeeting => 'Setelah ada peserta, dan saat absensi ditutup',
            self::K3TemuanSesudah => 'Saat temuan Closed',
            self::K3CctvTerpasang => 'Setiap CCTV',
            self::K3CctvTampilan => 'Saat status CCTV ON',
            self::K3FireAlarm, self::K3Hydrant => 'Setiap baris inspeksi',
            self::LogistikPatrol => 'Setiap item yang punya hari Tidak Normal (T)',
            self::LogistikChecklist => 'Setiap item yang dilaksanakan (D)',
            self::PdmPatrolCheck, self::PdmChecklistPatrol, self::PdmChecklist5s5r => 'Setiap lembar harian',
            self::PdmKualitasPelumas, self::UpKendariDokumentasiUkur => 'Setiap formulir',
        };
    }

    /** The bidang it stands under on the page. */
    public function division(): string
    {
        return match (true) {
            str_starts_with($this->value, 'operasi-') => 'Operasi',
            str_starts_with($this->value, 'har-') => 'Pemeliharaan',
            str_starts_with($this->value, 'k3-') => 'K3 & Keamanan',
            str_starts_with($this->value, 'logistik-') => 'Logistik & Gudang',
            str_starts_with($this->value, 'pdm-') => 'PdM',
            default => 'UP Kendari',
        };
    }
}
