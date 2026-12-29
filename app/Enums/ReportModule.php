<?php

namespace App\Enums;

use App\Models\HarDocumentRecord;
use App\Models\K3DocumentRecord;
use App\Models\LogistikDocumentRecord;
use App\Models\OperasiReportDocument;
use App\Models\PdmDocumentRecord;
use App\Models\ProjectLeaderDocumentRecord;

/**
 * The reports that go through the verification & pengesahan workflow:
 *
 * - the Laporan Project (Akses 1) of every divisi (user, 2026-12-16) — disusun
 *   oleh the Koordinator of the divisi (signed when diajukan), disetujui oleh
 *   the Project Leader, diketahui oleh the Team Leader and the Manager UL
 *   (last → FINAL); no Office (staf) signer;
 * - the Laporan Pengusahaan (Akses 2) of Operasi, Pemeliharaan and K3 —
 *   prepared by the divisi's Staf or Koordinator, diajukan by the Koordinator
 *   (user, 2026-12-30), Team Leader menyetujui, Manager UL mengesahkan; no
 *   Project Leader;
 * - the two reports of the Project Leader (user, 2026-12-24) — dibuat oleh the
 *   Project Leader (signed when diajukan), diketahui oleh the Manager UL (FINAL).
 */
enum ReportModule: string
{
    case Operasi = 'operasi';
    case Har = 'har';
    case K3 = 'k3';
    case Logistik = 'logistik';
    case Pdm = 'pdm';
    case OperasiPengusahaan = 'operasi-pengusahaan';
    case HarPengusahaan = 'har-pengusahaan';
    case K3Pengusahaan = 'k3-pengusahaan';
    case KoordinatorProject = 'koordinator-project';
    case Integritas = 'integritas';

    public function label(): string
    {
        return match ($this) {
            self::Operasi => 'Laporan Project Operasi',
            self::Har => 'Laporan Project Pemeliharaan',
            self::K3 => 'Laporan Project K3 & Keamanan',
            self::Logistik => 'Laporan Project Logistik & Gudang',
            self::Pdm => 'Laporan Project PdM',
            self::OperasiPengusahaan => 'Laporan Operasi',
            self::HarPengusahaan => 'Laporan Pemeliharaan',
            self::K3Pengusahaan => 'Laporan K3 & Keamanan',
            self::KoordinatorProject => 'Laporan Koordinator Project',
            self::Integritas => 'Laporan Integritas Layanan Publik',
        };
    }

    /** Whether this is a Laporan Pengusahaan (Akses 2: Koordinator → Team Leader → Manager UL). */
    public function isPengusahaan(): bool
    {
        return in_array($this, [self::OperasiPengusahaan, self::HarPengusahaan, self::K3Pengusahaan], true);
    }

    /** Whether this is a report of the Project Leader (Project Leader → Manager UL). */
    public function isProjectLeader(): bool
    {
        return in_array($this, [self::KoordinatorProject, self::Integritas], true);
    }

    /** The Laporan Pembangkit module of the same divisi. */
    public function base(): self
    {
        return match ($this) {
            self::OperasiPengusahaan => self::Operasi,
            self::HarPengusahaan => self::Har,
            self::K3Pengusahaan => self::K3,
            default => $this,
        };
    }

    /**
     * Akses 2 — the permission that opens the module's
     * Pengusahaan menus (TL & Staf); null for a module without one yet.
     */
    public function pengusahaanPermission(): ?PermissionName
    {
        return match ($this->base()) {
            self::Operasi => PermissionName::OperasiPengusahaanView,
            self::Har => PermissionName::HarPengusahaanView,
            self::K3 => PermissionName::K3PengusahaanView,
            default => null,
        };
    }

    /**
     * The divisi (work_modules.code) the report belongs to; `project-leader`
     * for the unit-wide reports of the Project Leader.
     */
    public function division(): string
    {
        return match ($this->base()) {
            self::Operasi => 'operasi',
            self::Har => 'pemeliharaan',
            self::K3 => 'k3',
            self::Logistik => 'logistik',
            self::KoordinatorProject, self::Integritas => 'project-leader',
            default => 'pdm',
        };
    }

    /**
     * The view permission for this report module.
     */
    public function viewPermission(): PermissionName
    {
        return match ($this) {
            self::Operasi => PermissionName::OperasiLaporanView,
            self::Har => PermissionName::HarLaporanView,
            self::K3 => PermissionName::K3LaporanView,
            self::Logistik => PermissionName::LogistikLaporanView,
            self::Pdm => PermissionName::PdmLaporanView,
            self::OperasiPengusahaan => PermissionName::OperasiPengusahaanView,
            self::HarPengusahaan => PermissionName::HarPengusahaanView,
            self::K3Pengusahaan => PermissionName::K3PengusahaanView,
            self::KoordinatorProject, self::Integritas => PermissionName::ProjectLeaderView,
        };
    }

    /**
     * Who edits the report document; see {@see self::submitPermission()} for who submits it.
     */
    public function writePermission(): PermissionName
    {
        return match ($this) {
            self::Operasi => PermissionName::OperasiLaporanView,
            self::Har => PermissionName::HarInputWrite,
            self::K3 => PermissionName::K3InputWrite,
            self::Logistik => PermissionName::LogistikInputWrite,
            self::Pdm => PermissionName::PdmInputWrite,
            self::OperasiPengusahaan => PermissionName::OperasiPengusahaanWrite,
            self::HarPengusahaan => PermissionName::HarPengusahaanWrite,
            self::K3Pengusahaan => PermissionName::K3PengusahaanWrite,
            self::KoordinatorProject, self::Integritas => PermissionName::ProjectLeaderWrite,
        };
    }

    /**
     * Who submits (ajukan) the report: whoever edits it. A Laporan Pengusahaan
     * is submitted by the Koordinator of its divisi only (user, 2026-12-30);
     * Staf and Team Leader edit it, the Team Leader approves it.
     */
    public function submitPermission(): PermissionName
    {
        return match ($this) {
            self::OperasiPengusahaan => PermissionName::OperasiPengusahaanSubmit,
            self::HarPengusahaan => PermissionName::HarPengusahaanSubmit,
            self::K3Pengusahaan => PermissionName::K3PengusahaanSubmit,
            default => $this->writePermission(),
        };
    }

    /**
     * Whether the report document of the unit & month has been saved
     * (Pembuatan Laporan) — only a saved document can be diajukan.
     */
    public function hasSavedDocument(int $unitId, int $month, int $year): bool
    {
        $query = match ($this) {
            self::Operasi => OperasiReportDocument::query()->where('report_code', 'laporan-operasi-bulanan'),
            self::Har => HarDocumentRecord::query()->where('type', 'bulanan'),
            self::K3 => K3DocumentRecord::query()->where('type', 'bulanan'),
            self::Logistik => LogistikDocumentRecord::query()->where('type', 'bulanan'),
            self::Pdm => PdmDocumentRecord::query()->where('type', 'bulanan'),
            self::OperasiPengusahaan => OperasiReportDocument::query()->where('report_code', 'pengusahaan')->whereNull('engine_id'),
            self::HarPengusahaan => HarDocumentRecord::query()->where('type', 'pengusahaan'),
            self::K3Pengusahaan => K3DocumentRecord::query()->where('type', 'pengusahaan'),
            self::KoordinatorProject, self::Integritas => ProjectLeaderDocumentRecord::query()->where('type', $this->value),
        };

        return $query->where('unit_id', $unitId)->where('month', $month)->where('year', $year)->exists();
    }

    /**
     * The Team Leader jabatan that approves (menyetujui) this module's report.
     * HAR, PDM and Logistik are approved by TL Pemeliharaan; Operasi by TL
     * Operasi; K3 by TL K3 & Keamanan.
     */
    public function teamLeaderPosition(): EmployeePosition
    {
        return match ($this->base()) {
            self::Operasi => EmployeePosition::TeamLeaderOperasi,
            self::K3 => EmployeePosition::TeamLeaderK3,
            default => EmployeePosition::TeamLeaderPemeliharaan,
        };
    }

    /**
     * The approval chain — and the Lembar Pengesahan.
     *
     * Laporan Project (user, 2026-12-16): sequence 0 Koordinator "Disusun
     * Oleh" (signed when diajukan, takes no action), 1 Project Leader
     * "Disetujui Oleh", 2 Team Leader "Mengetahui", 3 Manager UL "Mengetahui"
     * (last → FINAL). Printed with the Project Leader top left, the
     * Koordinator top right, the Manager UL bottom left and the Team Leader
     * bottom right.
     *
     * A Laporan Pengusahaan: 2 Team Leader menyetujui, 3 Manager UL mengesahkan
     * (the Koordinator who submits it has no step of its own).
     * A report of the Project Leader: 0 Project Leader "Dibuat Oleh", 3 Manager
     * UL "Mengetahui" (printed left).
     *
     * @return list<array{caption: string, position: EmployeePosition, sequence: int}>
     */
    public function pengesahanSigners(): array
    {
        if ($this->isPengusahaan()) {
            return [
                ['caption' => 'Menyetujui', 'position' => $this->teamLeaderPosition(), 'sequence' => 2],
                ['caption' => 'Mengesahkan', 'position' => EmployeePosition::ManagerUl, 'sequence' => 3],
            ];
        }

        if ($this->isProjectLeader()) {
            return [
                ['caption' => self::CAPTION_DIBUAT, 'position' => EmployeePosition::ProjectLeader, 'sequence' => 0],
                ['caption' => self::CAPTION_MENGETAHUI, 'position' => EmployeePosition::ManagerUl, 'sequence' => 3],
            ];
        }

        return [
            ['caption' => self::CAPTION_DISUSUN, 'position' => $this->koordinatorPosition(), 'sequence' => 0],
            ['caption' => self::CAPTION_DISETUJUI, 'position' => EmployeePosition::ProjectLeader, 'sequence' => 1],
            ['caption' => self::CAPTION_MENGETAHUI, 'position' => $this->teamLeaderPosition(), 'sequence' => 2],
            ['caption' => self::CAPTION_MENGETAHUI, 'position' => EmployeePosition::ManagerUl, 'sequence' => 3],
        ];
    }

    public const CAPTION_DISUSUN = 'Disusun Oleh';

    public const CAPTION_DIBUAT = 'Dibuat Oleh';

    public const CAPTION_DISETUJUI = 'Disetujui Oleh';

    public const CAPTION_MENGETAHUI = 'Mengetahui';

    /**
     * The Koordinator who composes (menyusun) the Laporan Project and submits
     * the Laporan Pengusahaan of the divisi; the Project Leader composes the
     * own reports.
     */
    public function koordinatorPosition(): EmployeePosition
    {
        return $this->isProjectLeader()
            ? EmployeePosition::ProjectLeader
            : EmployeePosition::koordinatorFor($this->division());
    }

    /**
     * What the user does at an acting step of this report (1, 2, 3) — the
     * dialog / button texts of the workflow panel and the approval inbox.
     *
     * @return array<string, array{button: string, title: string, description: string}>
     */
    public function actionLabels(): array
    {
        if ($this->isPengusahaan()) {
            return [
                'verify' => ['button' => 'Verifikasi', 'title' => 'Verifikasi Laporan', 'description' => 'Sebagai Koordinator, Anda menyatakan isi laporan telah diperiksa.'],
                'approve' => ['button' => 'Setujui', 'title' => 'Setujui Laporan', 'description' => 'Sebagai Team Leader, Anda menyetujui laporan yang diajukan Koordinator. Laporan diteruskan ke Manager UL untuk disahkan.'],
                'ratify' => ['button' => 'Sahkan', 'title' => 'Sahkan Laporan', 'description' => 'Sebagai Manager UL, Anda memberikan pengesahan terakhir. Laporan menjadi FINAL dan tidak dapat diubah lagi.'],
            ];
        }

        if ($this->isProjectLeader()) {
            $ratify = ['button' => 'Ketahui', 'title' => 'Mengetahui Laporan', 'description' => 'Sebagai Manager UL, Anda mengetahui laporan yang dibuat Project Leader. Laporan menjadi FINAL dan tidak dapat diubah lagi.'];

            // Only the Manager UL acts; the page still expects a text for each step.
            return ['verify' => $ratify, 'approve' => $ratify, 'ratify' => $ratify];
        }

        return [
            'verify' => ['button' => 'Setujui', 'title' => 'Setujui Laporan', 'description' => 'Sebagai Project Leader, Anda menyetujui laporan yang disusun Koordinator. Laporan diteruskan ke Team Leader (Mengetahui).'],
            'approve' => ['button' => 'Ketahui', 'title' => 'Mengetahui Laporan', 'description' => 'Sebagai Team Leader, Anda mengetahui laporan yang telah disetujui Project Leader. Laporan diteruskan ke Manager UL (Mengetahui).'],
            'ratify' => ['button' => 'Ketahui', 'title' => 'Mengetahui Laporan', 'description' => 'Sebagai Manager UL, Anda mengetahui laporan ini sebagai tahap terakhir. Laporan menjadi FINAL dan tidak dapat diubah lagi.'],
        ];
    }

    /**
     * Separate in-report signers that do not act (frozen as "tanda_tangan"
     * steps). None any more (user, 2026-12-16): the Office (staf) is gone and
     * the in-report block of a Laporan Project is the Project Leader (left) +
     * the Koordinator (right) of its own chain. Workflows diajukan earlier keep
     * their frozen tanda_tangan steps.
     *
     * @return list<array{caption: string, position: EmployeePosition}>
     */
    public function reportSigners(): array
    {
        return [];
    }

    /**
     * The status shown for this report: a Laporan Pengusahaan goes from
     * diajukan straight to the Team Leader, so its first waiting status reads so.
     */
    public function statusLabel(ReportStatus $status): string
    {
        if ($this->isPengusahaan()) {
            return $status === ReportStatus::Verifikasi
                ? 'Diajukan — Menunggu Persetujuan Team Leader'
                : $status->label();
        }

        if ($this->isProjectLeader() && $status === ReportStatus::Disetujui) {
            return 'Diajukan Project Leader — Menunggu Manager UL (Mengetahui)';
        }

        return match ($status) {
            ReportStatus::Diajukan => 'Diajukan Koordinator — Menunggu Persetujuan Project Leader',
            ReportStatus::Verifikasi => 'Disetujui Project Leader — Menunggu Team Leader (Mengetahui)',
            ReportStatus::Disetujui => 'Diketahui Team Leader — Menunggu Manager UL (Mengetahui)',
            ReportStatus::Disahkan => 'Diketahui Manager UL',
            default => $status->label(),
        };
    }

    /**
     * The document page of the report (relative URL).
     */
    public function documentUrl(int $unitId, int $month, int $year): string
    {
        $query = ['unit_id' => $unitId, 'month' => $month, 'year' => $year];

        return match ($this) {
            self::Operasi => route('operasi.laporan.document.edit', ['report' => 'laporan-operasi-bulanan', ...$query], false),
            self::OperasiPengusahaan => route('operasi.laporan.pengusahaan.edit', $query, false),
            self::HarPengusahaan => route('har.laporan.pengusahaan.edit', $query, false),
            self::K3Pengusahaan => route('k3.laporan.pengusahaan.edit', $query, false),
            self::KoordinatorProject, self::Integritas => route('project-leader.laporan.edit', ['laporan' => $this->value, ...$query], false),
            default => route("{$this->value}.laporan.document.edit", $query, false),
        };
    }

    /**
     * The PDF of the report (relative URL).
     *
     * @param  array<string, int|string>  $extra
     */
    public function pdfUrl(int $unitId, int $month, int $year, array $extra = []): string
    {
        $query = ['unit_id' => $unitId, 'month' => $month, 'year' => $year, ...$extra];

        return match ($this) {
            self::Operasi => route('operasi.laporan.document.pdf', ['report' => 'laporan-operasi-bulanan', ...$query], false),
            self::OperasiPengusahaan => route('operasi.laporan.pengusahaan.pdf', $query, false),
            self::HarPengusahaan => route('har.laporan.pengusahaan.pdf', $query, false),
            self::K3Pengusahaan => route('k3.laporan.pengusahaan.pdf', $query, false),
            self::KoordinatorProject, self::Integritas => route('project-leader.laporan.pdf', ['laporan' => $this->value, ...$query], false),
            default => route("{$this->value}.laporan.document.pdf", $query, false),
        };
    }
}
