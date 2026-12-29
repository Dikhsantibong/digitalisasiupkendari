<?php

namespace App\Enums;

/**
 * The system roles seeded with the application.
 *
 * Operasi, Pemeliharaan and K3 are run through two accesses
 * ({@see PermissionGroup}): Akses 1 — Laporan Project (Project Leader &
 * Koordinator: jadwal, input, formulir and the Laporan Pembangkit) and
 * Akses 2 — Pengusahaan (Team Leader & Staf: the Pengusahaan menus and the
 * Laporan Pengusahaan). The defaults below are only a starting point; a Super
 * Admin adjusts every role per menu in Role & Akses.
 *
 * Additional roles may be created at runtime by a Super Admin; only the roles
 * listed here are guaranteed to exist and are protected from deletion.
 */
enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case ManagerUl = 'manager_ul';
    case TeamLeaderOperasi = 'tl_operasi';
    case TeamLeaderPemeliharaan = 'tl_pemeliharaan';
    case TeamLeaderK3 = 'tl_k3';
    // TL Operasi + TL Pemeliharaan in one account, in the units with UnitTlStructure::Ophar (user, 2026-11-18).
    case TeamLeaderOphar = 'tl_ophar';
    // Logistik & PdM are run by their Koordinator (user, 2026-11-09: the TL Logistik / TL PdM roles were dropped);
    // their reports are approved by the TL Pemeliharaan.
    case KoordinatorLogistik = 'koordinator_logistik';
    case KoordinatorPdm = 'koordinator_pdm';
    // Fuel Facility: its own bagian (Jadwal & Input Project), user 2026-12-02.
    case KoordinatorFuelFacility = 'koordinator_fuel_facility';
    case SiteLeader = 'site_leader';
    case ProjectLeaderOperasi = 'project_leader_operasi';
    case KoordinatorOperasi = 'koordinator_operasi';
    case KoordinatorPemeliharaan = 'koordinator_pemeliharaan';
    case KoordinatorK3 = 'koordinator_k3';
    case StafOperasi = 'staf_operasi';
    case StafPemeliharaan = 'staf_pemeliharaan';
    case StafK3 = 'staf_k3';
    case Operator = 'operator';
    case Harmes = 'harmes';
    case Harlist = 'harlist';

    // One account per unit for every divisi, seeing only its own unit.
    case AkunUnit = 'akun_unit';

    // An Akun Unit raised by the Super Admin to see every unit of its UL.
    case AdminUl = 'admin_ul';

    // Administrasi & Keuangan of a UL: Laporan Realisasi Cash Card & Master Supplier (user, 2026-11-20).
    case JofAdministrasiUmum = 'jof_administrasi_umum';

    // Kantor induk UP Kendari — membawahi seluruh unit, hanya melihat (Portal Pemantauan).
    case ManagerUp = 'manager_up';
    case TeamLeaderOperasiUp = 'tl_operasi_up';
    case TeamLeaderPemeliharaanUp = 'tl_pemeliharaan_up';
    case TeamLeaderK3Up = 'tl_k3_up';
    case AsmanOperasi = 'asman_operasi';
    case AsmanPemeliharaan = 'asman_pemeliharaan';
    case AsmanK3 = 'asman_k3';

    // Pegawai non-shift unit UP Kendari (user, 2026-12-21): sementara hanya Absensi, Pengajuan Absensi & Resume Saya.
    case PegawaiUp = 'pegawai_up';

    // Struktur UP Kendari, Project & Tim CBM PDM (user, 2026-12-28): one role per jabatan (UpKendariPosition); each team opens only its own menu (2026-12-29).
    case ProjectKoordinatorUp = 'project_koordinator_up';
    case AdminProjectUp = 'admin_project_up';
    case KoordinatorCbmPdmUp = 'koordinator_cbm_pdm_up';
    case OfficerCbmPdmUp = 'officer_cbm_pdm_up';

    /**
     * Pemeliharaan inputs Harmes & Harlist do not fill, so their menus stay
     * hidden for them (user, 2026-12-11 & 2026-12-15): Log Kegiatan, Lampiran
     * Foto, Rekap Laporan Gangguan, and Rencana & Realisasi (handled by
     * Koordinator Pemeliharaan).
     *
     * @var list<PermissionName>
     */
    public const HAR_FIELD_HIDDEN_INPUTS = [
        PermissionName::HarLapanganActivity,
        PermissionName::HarLapanganAttachment,
        PermissionName::HarLapanganRekapGangguan,
        PermissionName::HarLapanganSchedule,
    ];

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::ManagerUl => 'Manager UL',
            self::TeamLeaderOperasi => 'TL Operasi',
            self::TeamLeaderPemeliharaan => 'TL Pemeliharaan',
            self::TeamLeaderK3 => 'TL K3 & Keamanan',
            self::TeamLeaderOphar => 'TL Ophar',
            self::KoordinatorLogistik => 'Koordinator Logistik & Gudang',
            self::KoordinatorPdm => 'Koordinator PdM & Maturity Level',
            self::KoordinatorFuelFacility => 'Koordinator Fuel Facility',
            self::SiteLeader => 'Site Leader',
            // Shown as "Project Leader" (user, 2026-11-19); the code stays project_leader_operasi.
            self::ProjectLeaderOperasi => 'Project Leader',
            self::KoordinatorOperasi => 'Koordinator Operasi',
            self::KoordinatorPemeliharaan => 'Koordinator Pemeliharaan',
            self::KoordinatorK3 => 'Koordinator K3 & Keamanan',
            self::StafOperasi => 'Staf Operasi',
            self::StafPemeliharaan => 'Staf Pemeliharaan',
            self::StafK3 => 'Staf K3 & Keamanan',
            self::Operator => 'Operator',
            self::Harmes => 'Harmes (Pemeliharaan Mesin)',
            self::Harlist => 'Harlist (Pemeliharaan Listrik)',
            self::AkunUnit => 'Akun Unit',
            self::AdminUl => 'Admin UL',
            self::JofAdministrasiUmum => 'JOF Administrasi Umum',
            self::ManagerUp => 'Manager UP Kendari',
            self::TeamLeaderOperasiUp => 'TL Operasi UP Kendari',
            self::TeamLeaderPemeliharaanUp => 'TL Pemeliharaan UP Kendari',
            self::TeamLeaderK3Up => 'TL K3 & Lingkungan UP Kendari',
            self::AsmanOperasi => 'Asman Operasi',
            self::AsmanPemeliharaan => 'Asman Pemeliharaan',
            self::AsmanK3 => 'Asman K3 & Lingkungan',
            self::PegawaiUp => 'Pegawai UP Kendari',
            self::ProjectKoordinatorUp => 'Project Koordinator',
            self::AdminProjectUp => 'Admin Project',
            self::KoordinatorCbmPdmUp => 'Koordinator Tim CBM PDM',
            self::OfficerCbmPdmUp => 'Officer CBM PDM',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Kontrol penuh atas sistem: manajemen akses, pemantauan aktivitas, dan seluruh unit.',
            self::ManagerUl => 'Memimpin satu unit layanan dan memantau seluruh unit pembangkit di bawahnya.',
            self::TeamLeaderOperasi => 'Akses 2 — Operasi (menu & laporan divisi), serta menyetujui Laporan Project Operasi dan pengajuan absensi operator pada unit yang ditugaskan.',
            self::TeamLeaderPemeliharaan => 'Akses 2 — Pemeliharaan (menu & laporan divisi), serta menyetujui Laporan Project Pemeliharaan dan pengajuan absensi pemeliharaan (HAR) pada unit yang ditugaskan.',
            self::TeamLeaderK3 => 'Akses 2 — K3 & keamanan (menu & laporan divisi), serta menyetujui Laporan K3 Pembangkit pada unit yang ditugaskan.',
            self::TeamLeaderOphar => 'TL Operasi & Pemeliharaan digabung: Akses 2 — Operasi dan Pemeliharaan (menu & laporan divisi), serta menyetujui Laporan Project Operasi, Pemeliharaan, Logistik & PdM serta pengajuan absensi pada unit yang ditugaskan.',
            self::KoordinatorLogistik => 'Mengelola kegiatan logistik & gudang pada unit pembangkit yang ditugaskan dan memverifikasi Laporan Logistik (disetujui TL Pemeliharaan).',
            self::KoordinatorPdm => 'Mengelola kegiatan predictive maintenance (PdM) & maturity level pada unit pembangkit yang ditugaskan dan memverifikasi Laporan PdM (disetujui TL Pemeliharaan).',
            self::KoordinatorFuelFacility => 'Mengelola bagian Fuel Facility (input project) pada unit pembangkit yang ditugaskan.',
            self::SiteLeader => 'Memimpin lokasi unit pembangkit dan menyetujui laporan tingkat unit.',
            self::ProjectLeaderOperasi => 'Project Leader: Akses 1 penuh pada unit yang ditugaskan — jadwal, input, formulir, master & Laporan Project modul Operasi, Pemeliharaan, K3 & Keamanan, Logistik & Gudang, PdM & Maturity Level — serta menjadwalkan shift regu & mengelola absensi.',
            self::KoordinatorOperasi => 'Akses 1 — Laporan Project operasi (Koordinator & Office): jadwal, input, berita acara, master dan Laporan Project Operasi, serta mengawasi logsheet & jadwal shift operator.',
            self::KoordinatorPemeliharaan => 'Akses 1 — Laporan Project pemeliharaan (Koordinator & Office): jadwal, input, formulir, master dan Laporan Project Pemeliharaan.',
            self::KoordinatorK3 => 'Akses 1 — Laporan Project K3 & keamanan (Koordinator & Office): jadwal, input, formulir, monitoring, master dan Laporan K3 Pembangkit.',
            self::StafOperasi => 'Akses 2 — Operasi: menu & Laporan Operasi pada unit yang ditugaskan.',
            self::StafPemeliharaan => 'Akses 2 — Pemeliharaan: menu & Laporan Pemeliharaan pada unit yang ditugaskan.',
            self::StafK3 => 'Akses 2 — K3 & keamanan: menu & Laporan K3 pada unit yang ditugaskan.',
            self::Operator => 'Operator shift (termasuk Leader Shift) divisi Operasi di bawah Koordinator Operasi: mencatat logsheet harian dan absen pada unit pembangkit yang ditugaskan.',
            self::Harmes => 'Teknisi pemeliharaan mesin divisi Pemeliharaan di bawah Koordinator Pemeliharaan pada unit pembangkit yang ditugaskan.',
            self::JofAdministrasiUmum => 'Administrasi & Keuangan Unit Layanan: mengisi Laporan Realisasi Cash Card, mencetak bukti kas kecil & lampiran, dan mengelola Master Supplier UL-nya.',
            self::AdminUl => 'Akun unit yang diberi peran admin Unit Layanan: semua divisi seperti Akun Unit, untuk seluruh unit pembangkit di bawah UL unit bawaannya.',
            self::AkunUnit => 'Akun unit pembangkit untuk semua divisi (Operasi, Operator, Pemeliharaan, K3, Logistik, PdM): melihat dan mengisi input, jadwal, formulir, input divisi dan laporan — hanya data unit yang ditugaskan.',
            self::Harlist => 'Teknisi pemeliharaan listrik divisi Pemeliharaan di bawah Koordinator Pemeliharaan pada unit pembangkit yang ditugaskan.',
            self::ManagerUp => 'Kantor induk UP Kendari: melihat & mengunduh seluruh input dan laporan (Operasi, Pemeliharaan, K3, Logistik, PdM — Laporan Project & Laporan Divisi) di semua unit. Hanya melihat.',
            self::TeamLeaderOperasiUp => 'Kantor induk UP Kendari: melihat input, monitoring & laporan final bidang Operasi di semua unit. Hanya melihat.',
            self::TeamLeaderPemeliharaanUp => 'Kantor induk UP Kendari: melihat input, monitoring & laporan final bidang Pemeliharaan (termasuk Logistik & PdM) di semua unit. Hanya melihat.',
            self::TeamLeaderK3Up => 'Kantor induk UP Kendari: melihat input, monitoring & laporan final bidang K3 & Lingkungan di semua unit. Hanya melihat.',
            self::AsmanOperasi => 'Asisten Manager Operasi UP Kendari: memantau input, monitoring & laporan final bidang Operasi di semua unit. Hanya melihat.',
            self::AsmanPemeliharaan => 'Asisten Manager Pemeliharaan UP Kendari: memantau input, monitoring & laporan final bidang Pemeliharaan (termasuk Logistik & PdM) di semua unit. Hanya melihat.',
            self::AsmanK3 => 'Asisten Manager K3 & Lingkungan UP Kendari: memantau input, monitoring & laporan final bidang K3 & Lingkungan di semua unit. Hanya melihat.',
            self::PegawaiUp => 'Pegawai non-shift unit UP Kendari: absen masuk/pulang, pengajuan absensi (cuti, sakit, izin, dll.) dan Resume Saya.',
            self::ProjectKoordinatorUp => 'Project UP Kendari: menu Koordinator Project — absensi & rincian tenaga kerja, SLA dan Laporan Koordinator Project seluruh pembangkit, serta absensi non-shift.',
            self::AdminProjectUp => 'Project UP Kendari: administrasi project — absensi non-shift (menu Administrasi menyusul).',
            self::KoordinatorCbmPdmUp => 'Tim CBM PDM UP Kendari: mengoordinasi tim — Jadwal, Input Project, Formulir, Laporan dan dashboard UP Kendari, serta absensi non-shift.',
            self::OfficerCbmPdmUp => 'Tim CBM PDM UP Kendari: petugas pengukuran CBM/PDM — Jadwal, Input Project, Formulir, Laporan dan dashboard UP Kendari, serta absensi non-shift.',
        };
    }

    public function scope(): RoleScope
    {
        return match ($this) {
            self::SuperAdmin,
            self::ManagerUp,
            self::TeamLeaderOperasiUp,
            self::TeamLeaderPemeliharaanUp,
            self::TeamLeaderK3Up,
            self::AsmanOperasi,
            self::AsmanPemeliharaan,
            self::AsmanK3 => RoleScope::Global,
            self::ManagerUl,
            self::AdminUl,
            self::JofAdministrasiUmum => RoleScope::ServiceUnit,
            self::TeamLeaderOperasi,
            self::TeamLeaderPemeliharaan,
            self::TeamLeaderK3,
            self::TeamLeaderOphar,
            self::KoordinatorLogistik,
            self::KoordinatorPdm,
            self::KoordinatorFuelFacility,
            self::SiteLeader,
            self::ProjectLeaderOperasi,
            self::KoordinatorOperasi,
            self::KoordinatorPemeliharaan,
            self::KoordinatorK3,
            self::StafOperasi,
            self::StafPemeliharaan,
            self::StafK3,
            self::Operator,
            self::Harmes,
            self::Harlist,
            self::PegawaiUp,
            self::ProjectKoordinatorUp,
            self::AdminProjectUp,
            self::KoordinatorCbmPdmUp,
            self::OfficerCbmPdmUp,
            self::AkunUnit => RoleScope::Unit,
        };
    }

    /**
     * All Team Leader system roles (unit-level and UP-level), which never
     * hold `operator.presensi` and never sit on Jadwal Shift.
     *
     * @return list<self>
     */
    public static function teamLeaders(): array
    {
        return [
            self::TeamLeaderOperasi,
            self::TeamLeaderPemeliharaan,
            self::TeamLeaderK3,
            self::TeamLeaderOphar,
            self::TeamLeaderOperasiUp,
            self::TeamLeaderPemeliharaanUp,
            self::TeamLeaderK3Up,
        ];
    }

    /**
     * All unit non-shift roles granted `operator.presensi` by default.
     *
     * @return list<self>
     */
    public static function nonShiftPresensiRoles(): array
    {
        return [
            self::ProjectLeaderOperasi,
            self::KoordinatorOperasi,
            self::KoordinatorPemeliharaan,
            self::KoordinatorK3,
            self::KoordinatorLogistik,
            self::KoordinatorPdm,
            self::KoordinatorFuelFacility,
            self::StafOperasi,
            self::StafPemeliharaan,
            self::StafK3,
            self::Harmes,
            self::Harlist,
            self::PegawaiUp,
            self::ProjectKoordinatorUp,
            self::AdminProjectUp,
            self::KoordinatorCbmPdmUp,
            self::OfficerCbmPdmUp,
        ];
    }

    /**
     * The permissions granted to this role when the catalogue is seeded.
     *
     * Super Admin is intentionally absent: it receives every permission through
     * a gate bypass so future permissions require no re-mapping here.
     *
     * @return list<PermissionName>
     */
    public function defaultPermissions(): array
    {
        $granted = match ($this) {
            self::SuperAdmin => PermissionName::cases(),

            self::ManagerUl => [
                PermissionName::ServiceUnitViewAny,
                PermissionName::ServiceUnitView,
                PermissionName::UnitViewAny,
                PermissionName::UnitView,
                PermissionName::UnitUpdate,
                PermissionName::MachineViewAny,
                PermissionName::MachineView,
                PermissionName::MachineCreate,
                PermissionName::MachineUpdate,
                PermissionName::MachineDelete,
                PermissionName::EmployeeViewAny,
                PermissionName::EmployeeView,
                PermissionName::EmployeeCreate,
                PermissionName::EmployeeUpdate,
                PermissionName::EmployeeDelete,
                PermissionName::UserViewAny,
                PermissionName::UserView,
                PermissionName::ActivityLogViewAny,
                PermissionName::ActivityLogExport,
                PermissionName::ReportUnitViewAny,
                PermissionName::ReportUnitView,
                PermissionName::ReportUnitApprove,
                PermissionName::ReportUnitExport,
                PermissionName::ProjectViewAny,
                PermissionName::ProjectView,
                PermissionName::ProjectApprove,
                PermissionName::ReportProjectViewAny,
                PermissionName::ReportProjectView,
                PermissionName::ReportProjectApprove,
                PermissionName::ReportProjectExport,
                // Manager oversees maintenance reporting across their UL (read-only).
                PermissionName::HarLaporanView,
                PermissionName::HarExecutiveView,
                PermissionName::HarPengusahaanView,
                // Manager oversees K3 & security reporting across their UL (read-only).
                PermissionName::K3LaporanView,
                PermissionName::K3MonitoringView,
                PermissionName::K3PengusahaanView,
                PermissionName::OperasiPengusahaanView,
                // Manager oversees logistik & gudang reporting across their UL (read-only).
                PermissionName::LogistikLaporanView,
                // Manager oversees PdM & maturity level reporting across their UL (read-only).
                PermissionName::PdmLaporanView,
                // Manager oversees the Operator module (read-only): field
                // logsheets and the shift schedule / attendance.
                PermissionName::OperatorLogsheetView,
                PermissionName::OperatorMutasiView,
                PermissionName::OperatorAbsensiView,
                // Portal Pemantauan layout & Monitoring of the UL (not read-only: the Manager UL still mengesahkan & manages master data).
                PermissionName::PortalView,
                PermissionName::MonitoringView,
                // Reads (and approves on paper) the UL's Laporan Realisasi Cash Card.
                PermissionName::KeuanganView,
            ],

            // Akses 1 — Laporan Project: the Koordinator (and Office) of the
            // divisi prepare the Laporan Pembangkit. All unit-level coordinators,
            // offices, and PICs work on-site on non-shift office hours and take absen.
            self::KoordinatorPemeliharaan => [
                ...$this->teamLeaderBasePermissions(),
                PermissionName::HarInputView,
                PermissionName::HarInputWrite,
                PermissionName::HarLaporanView,
                PermissionName::HarExecutiveView,
                PermissionName::HarMasterViewAny,
                PermissionName::HarMasterManage,
                ...PermissionName::harPengusahaanInputs(),
                // Submits the Laporan Pemeliharaan to the Team Leader (user, 2026-12-30).
                PermissionName::HarPengusahaanSubmit,
                PermissionName::OperatorPresensi,
                PermissionName::MonitoringView,
            ],

            self::KoordinatorOperasi => [
                ...$this->teamLeaderBasePermissions(),
                PermissionName::OperasiInputView,
                PermissionName::OperasiInputWrite,
                PermissionName::OperasiLaporanView,
                PermissionName::OperasiMasterViewAny,
                PermissionName::OperasiMasterManage,
                // Also fills the Input Operasi of Akses 2 (user, 2026-12-29).
                PermissionName::OperasiPengusahaanInputAll,
                // ... and submits the Laporan Operasi to the Team Leader (user, 2026-12-30).
                PermissionName::OperasiPengusahaanSubmit,
                // The operators work under the Koordinator Operasi: field
                // logsheets and the shift schedule & attendance.
                PermissionName::OperatorLogsheetView,
                // ... and opens a late / locked logsheet hour to correct it (user, 2026-12-05).
                PermissionName::OperatorLogsheetCorrect,
                PermissionName::OperatorMutasiView,
                PermissionName::OperatorAbsensiView,
                PermissionName::OperatorAbsensiWrite,
                PermissionName::OperatorPresensi,
                PermissionName::OperatorPengajuanApproveOperasi,
                PermissionName::MonitoringView,
            ],

            self::KoordinatorK3 => [
                ...$this->teamLeaderBasePermissions(),
                PermissionName::K3InputView,
                PermissionName::K3InputWrite,
                PermissionName::K3LaporanView,
                PermissionName::K3MonitoringView,
                PermissionName::K3MasterViewAny,
                PermissionName::K3MasterManage,
                // Also fills the Input K3 & Keamanan of Akses 2 (user, 2026-12-29).
                PermissionName::K3PengusahaanInput,
                // ... and submits the Laporan K3 & Keamanan to the Team Leader (user, 2026-12-30).
                PermissionName::K3PengusahaanSubmit,
                PermissionName::OperatorPresensi,
                PermissionName::MonitoringView,
            ],

            // Akses 2 — Pengusahaan. The Team Leader keeps read access to the
            // Laporan Pembangkit only because it approves (menyetujui) it in the
            // report workflow.
            self::TeamLeaderPemeliharaan => [
                ...$this->teamLeaderBasePermissions(),
                PermissionName::HarPengusahaanView,
                PermissionName::HarPengusahaanWrite,
                PermissionName::HarLaporanView,
                PermissionName::HarExecutiveView,
                PermissionName::OperatorPengajuanApproveHar,
                PermissionName::MonitoringView,
            ],

            self::TeamLeaderOperasi => [
                ...$this->teamLeaderBasePermissions(),
                PermissionName::OperasiPengusahaanView,
                PermissionName::OperasiPengusahaanWrite,
                PermissionName::OperasiLaporanView,
                // TL Operasi still verifies the operators' logsheets and sees
                // the shift schedule, and approves operator attendance requests.
                PermissionName::OperatorLogsheetView,
                // ... and may correct a locked (past) logsheet hour (user, 2026-11-24).
                PermissionName::OperatorLogsheetCorrect,
                PermissionName::OperatorMutasiView,
                PermissionName::OperatorAbsensiView,
                PermissionName::OperatorPengajuanApproveOperasi,
                PermissionName::MonitoringView,
            ],

            self::TeamLeaderK3 => [
                ...$this->teamLeaderBasePermissions(),
                PermissionName::K3PengusahaanView,
                PermissionName::K3PengusahaanWrite,
                PermissionName::K3LaporanView,
                PermissionName::K3MonitoringView,
                PermissionName::MonitoringView,
            ],

            // TL Ophar: everything the TL Operasi and the TL Pemeliharaan hold.
            self::TeamLeaderOphar => collect([...self::TeamLeaderOperasi->defaultPermissions(), ...self::TeamLeaderPemeliharaan->defaultPermissions()])
                ->unique(fn (PermissionName $permission): string => $permission->value)
                ->reject(fn (PermissionName $permission): bool => in_array($permission, PermissionName::notifications(), true))
                ->values()
                ->all(),

            self::StafPemeliharaan => [
                ...$this->stafBasePermissions(),
                PermissionName::HarPengusahaanView,
                PermissionName::HarPengusahaanWrite,
                PermissionName::OperatorPresensi,
            ],

            self::StafOperasi => [
                ...$this->stafBasePermissions(),
                PermissionName::OperasiPengusahaanView,
                PermissionName::OperasiPengusahaanWrite,
                PermissionName::OperatorPresensi,
            ],

            self::StafK3 => [
                ...$this->stafBasePermissions(),
                PermissionName::K3PengusahaanView,
                PermissionName::K3PengusahaanWrite,
                PermissionName::OperatorPresensi,
            ],

            self::KoordinatorLogistik => [
                ...$this->teamLeaderBasePermissions(),
                // The logistik & gudang module belongs to the Koordinator Logistik & Gudang.
                PermissionName::LogistikInputView,
                PermissionName::LogistikInputWrite,
                PermissionName::LogistikLaporanView,
                PermissionName::LogistikMasterViewAny,
                PermissionName::LogistikMasterManage,
                PermissionName::OperatorPresensi,
                PermissionName::MonitoringView,
            ],

            self::KoordinatorPdm => [
                ...$this->teamLeaderBasePermissions(),
                // The PdM & maturity level module belongs to the Koordinator PdM.
                PermissionName::PdmInputView,
                PermissionName::PdmInputWrite,
                PermissionName::PdmLaporanView,
                PermissionName::PdmMasterViewAny,
                PermissionName::PdmMasterManage,
                // Laporan Kegiatan Pemeliharaan stays with Pemeliharaan (user, 2026-12-11);
                // PdM fills its own Laporan Kegiatan PdM (pdm.input.*).
                PermissionName::OperatorPresensi,
                PermissionName::MonitoringView,
            ],

            self::KoordinatorFuelFacility => [
                ...$this->teamLeaderBasePermissions(),
                // The Fuel Facility bagian belongs to the Koordinator Fuel Facility.
                PermissionName::FuelFacilityInputView,
                PermissionName::FuelFacilityInputWrite,
                PermissionName::OperatorPresensi,
                PermissionName::MonitoringView,
            ],

            self::SiteLeader => [
                PermissionName::UnitViewAny,
                PermissionName::UnitView,
                PermissionName::MachineViewAny,
                PermissionName::MachineView,
                PermissionName::EmployeeViewAny,
                PermissionName::EmployeeView,
                PermissionName::UserViewAny,
                PermissionName::UserView,
                PermissionName::ActivityLogViewAny,
                PermissionName::ReportUnitViewAny,
                PermissionName::ReportUnitView,
                PermissionName::ReportUnitCreate,
                PermissionName::ReportUnitUpdate,
                PermissionName::ReportUnitDelete,
                PermissionName::ReportUnitSubmit,
                PermissionName::ReportUnitApprove,
                PermissionName::ReportUnitExport,
                PermissionName::ProjectViewAny,
                PermissionName::ProjectView,
                PermissionName::ProjectCreate,
                PermissionName::ProjectUpdate,
                PermissionName::ProjectDelete,
                PermissionName::ReportProjectViewAny,
                PermissionName::ReportProjectView,
                PermissionName::ReportProjectCreate,
                PermissionName::ReportProjectUpdate,
                PermissionName::ReportProjectDelete,
                PermissionName::ReportProjectSubmit,
                PermissionName::ReportProjectApprove,
                PermissionName::ReportProjectExport,
            ],

            // The project leader is a senior operator: it holds every operator
            // permission and adds shift scheduling, attendance management, and
            // operasi report access. One operator per unit is assigned this role
            // instead of a bare Operator — the Operator role itself is untouched.
            self::ProjectLeaderOperasi => [
                ...$this->operatorBasePermissions(),
                // Corrects a locked (past) logsheet hour (user, 2026-11-24).
                PermissionName::OperatorLogsheetCorrect,
                PermissionName::OperatorAbsensiView,
                PermissionName::OperatorAbsensiWrite,
                PermissionName::OperatorPresensi,
                PermissionName::OperatorPengajuanApproveOperasi,
                PermissionName::OperasiLaporanView,
                ...PermissionName::operasiLapangan(),
                PermissionName::OperasiPengusahaanInput,
                // Prepares the Material & Peralatan list the operators check.
                PermissionName::OperasiMaterialPeralatanKelola,
                // Akses 1 — the Project Leader reads (and signs "Mengetahui")
                // every Laporan Project.
                PermissionName::HarLaporanView,
                PermissionName::HarExecutiveView,
                PermissionName::K3LaporanView,
                PermissionName::K3MonitoringView,
                PermissionName::LogistikLaporanView,
                PermissionName::PdmLaporanView,
                // The Project Leader also holds (creates) the Daily Meeting
                // Pemeliharaan and shows its QR attendance code.
                PermissionName::HarLapanganDailyMeeting,
                // One Laporan menu with every report by module, and the
                // Laporan SLA gabungan (user, 2026-11-18).
                PermissionName::LaporanHub,
                PermissionName::SlaGabungan,
                PermissionName::MonitoringView,
                // Its own input, Laporan Koordinator Project and Laporan Integritas Layanan Publik (user, 2026-12-24).
                PermissionName::ProjectLeaderView,
                PermissionName::ProjectLeaderWrite,
                // Akses 1 penuh di semua modul unitnya (user, 2026-11-19) — not the Akses 2 (TL) menus;
                // only what the list above does not hold yet.
                ...self::projectLeaderModulePermissions(),
            ],

            self::Operator => [
                // No Master Data (unit, mesin, pegawai) for the operator, not even read-only (user, 2026-10-30).
                ...array_filter($this->operatorBasePermissions(), fn (PermissionName $permission): bool => ! in_array($permission, PermissionName::masterDataView(), true)),
                // The operator sees the shift schedule they belong to (read-only).
                PermissionName::OperatorAbsensiView,
                PermissionName::OperatorPresensi,
                // Operasi input pages, one permission each — adjustable per
                // role in Role & Akses. The pages that moved to Pengusahaan
                // Operasi (Akses 2 — TL & Staf: Input Harian, Star-Stop,
                // Feeder, Pasokan Cadangan, Penerimaan BBM, Resource
                // Pembangkit) are not granted to the operator.
                PermissionName::OperasiLapanganKondisiAbnormal,
                PermissionName::OperasiLapanganMaterialPeralatan,
                PermissionName::OperasiLapanganPermitToWork,
                PermissionName::OperasiLapanganFlmMonitoring,
                PermissionName::OperasiLapanganPatrolCheckMesin,
                PermissionName::OperasiLapanganChecklistCommissioning,
                PermissionName::OperasiLapanganProgram5s5r,
                // No Operasi inputs for now (user, 2026-10-30): the operator fills the
                // core Operator menus and the Input Operasi (Laporan Project) pages only.
            ],

            // Field maintenance staff (divisi Pemeliharaan): absen plus every HAR
            // input & formulir page, one permission each — adjustable per role
            // in Role & Akses — not the TL's har.input.* permissions.
            self::Harmes,
            self::Harlist => [
                PermissionName::UnitViewAny,
                PermissionName::UnitView,
                PermissionName::MachineViewAny,
                PermissionName::MachineView,
                PermissionName::OperatorPresensi,
                ...array_values(array_filter(
                    PermissionName::harLapangan(),
                    fn (PermissionName $permission): bool => ! in_array($permission, self::HAR_FIELD_HIDDEN_INPUTS, true),
                )),
            ],

            // Unit UP Kendari (non-shift): everyone their own Absensi, Pengajuan Absensi & Resume Saya (user, 2026-12-21),
            // besides that only the menu of their own team (user, 2026-12-29). Administrasi has no menu yet.
            self::PegawaiUp,
            self::AdminProjectUp => [PermissionName::OperatorPresensi],
            self::ProjectKoordinatorUp => [PermissionName::OperatorPresensi, PermissionName::UpKendariKoordinatorView],
            self::KoordinatorCbmPdmUp,
            self::OfficerCbmPdmUp => [
                PermissionName::OperatorPresensi,
                PermissionName::UpKendariJadwalView,
                PermissionName::UpKendariJadwalWrite,
                PermissionName::UpKendariFormulirView,
                PermissionName::UpKendariFormulirWrite,
                PermissionName::UpKendariProjectView,
                PermissionName::UpKendariProjectWrite,
                PermissionName::UpKendariLaporanView,
                PermissionName::UpKendariLaporanWrite,
            ],

            // A unit's own account: every divisi of that unit, view & input (no master data management, users or approvals).
            self::AkunUnit => self::unitAccountPermissions(),
            // Admin UL: like the unit account, plus the Laporan UL of its service unit (and reads its Administrasi & Keuangan).
            self::AdminUl => [...self::unitAccountPermissions(), PermissionName::LaporanUlView, PermissionName::KeuanganView],
            // JOF Administrasi Umum: the UL's Laporan Realisasi Cash Card, bukti kas kecil & Master Supplier.
            self::JofAdministrasiUmum => [
                PermissionName::ServiceUnitView,
                PermissionName::KeuanganView,
                PermissionName::KeuanganWrite,
                PermissionName::KeuanganSupplierManage,
            ],

            // Kantor induk UP Kendari: view permissions of their bidang + Portal & read-only.
            self::TeamLeaderOperasiUp,
            self::AsmanOperasi => [...self::portalBase(), ...self::portalOperasi()],
            self::TeamLeaderPemeliharaanUp,
            self::AsmanPemeliharaan => [...self::portalBase(), ...self::portalPemeliharaan()],
            self::TeamLeaderK3Up,
            self::AsmanK3 => [...self::portalBase(), ...self::portalK3()],
            self::ManagerUp => [
                ...self::portalBase(),
                ...self::portalOperasi(),
                ...self::portalPemeliharaan(),
                ...self::portalK3(),
                PermissionName::ReportUnitViewAny,
                PermissionName::ReportUnitView,
                PermissionName::ReportProjectViewAny,
                PermissionName::ReportProjectView,
            ],
        };

        // Every role gets the reminder notifications; the Super Admin already holds all cases.
        // Each permission once (a role may combine overlapping lists, e.g. the Project Leader).
        $granted = array_values(array_unique($granted, SORT_REGULAR));

        return $this === self::SuperAdmin ? $granted : [...$granted, ...PermissionName::notifications()];
    }

    /**
     * The Akun Unit: every divisi's input, jadwal, formulir, Pengusahaan and
     * laporan of its unit (view & write) — no master data management, user
     * management or report approval.
     *
     * @return list<PermissionName>
     */
    public static function unitAccountPermissions(): array
    {
        return [
            PermissionName::UnitViewAny,
            PermissionName::UnitView,
            PermissionName::MachineViewAny,
            PermissionName::MachineView,
            PermissionName::EmployeeViewAny,
            PermissionName::EmployeeView,
            PermissionName::MonitoringView,
            PermissionName::OperasiInputView,
            PermissionName::OperasiInputWrite,
            PermissionName::OperasiLaporanView,
            PermissionName::OperasiMasterViewAny,
            PermissionName::OperasiPengusahaanView,
            PermissionName::OperasiPengusahaanWrite,
            PermissionName::OperatorLogsheetView,
            PermissionName::OperatorLogsheetWrite,
            PermissionName::OperatorMutasiView,
            PermissionName::OperatorAbsensiView,
            PermissionName::HarInputView,
            PermissionName::HarInputWrite,
            PermissionName::HarLaporanView,
            PermissionName::HarExecutiveView,
            PermissionName::HarMasterViewAny,
            PermissionName::HarPengusahaanView,
            PermissionName::HarPengusahaanWrite,
            PermissionName::K3InputView,
            PermissionName::K3InputWrite,
            PermissionName::K3LaporanView,
            PermissionName::K3MonitoringView,
            PermissionName::K3MasterViewAny,
            PermissionName::K3PengusahaanView,
            PermissionName::K3PengusahaanWrite,
            PermissionName::LogistikInputView,
            PermissionName::LogistikInputWrite,
            PermissionName::LogistikLaporanView,
            PermissionName::LogistikMasterViewAny,
            PermissionName::PdmInputView,
            PermissionName::PdmInputWrite,
            PermissionName::PdmLaporanView,
            PermissionName::PdmMasterViewAny,
            PermissionName::FuelFacilityInputView,
            PermissionName::FuelFacilityInputWrite,
        ];
    }

    /**
     * The Project Leader's full Akses 1 (Laporan Project) of every module in
     * its unit: Operasi, Pemeliharaan, K3 & Keamanan, Logistik & Gudang and
     * PdM & Maturity Level — jadwal, input, formulir, master and laporan, plus
     * the operator logsheet & monitoring (user, 2026-11-19). The Akses 2 (TL &
     * Staf, `*.pengusahaan.*`) menus stay with the Team Leaders.
     *
     * @return list<PermissionName>
     */
    public static function projectLeaderModulePermissions(): array
    {
        return [
            PermissionName::UnitViewAny,
            PermissionName::UnitView,
            PermissionName::MachineViewAny,
            PermissionName::MachineView,
            PermissionName::EmployeeViewAny,
            PermissionName::EmployeeView,
            PermissionName::MonitoringView,
            PermissionName::OperasiInputView,
            PermissionName::OperasiInputWrite,
            PermissionName::OperasiLaporanView,
            PermissionName::OperasiMasterViewAny,
            PermissionName::OperasiMasterManage,
            PermissionName::OperatorLogsheetView,
            PermissionName::OperatorLogsheetWrite,
            PermissionName::OperatorMutasiView,
            PermissionName::OperatorAbsensiView,
            PermissionName::OperatorAbsensiWrite,
            PermissionName::HarInputView,
            PermissionName::HarInputWrite,
            PermissionName::HarLaporanView,
            PermissionName::HarExecutiveView,
            PermissionName::HarMasterViewAny,
            PermissionName::HarMasterManage,
            PermissionName::K3InputView,
            PermissionName::K3InputWrite,
            PermissionName::K3LaporanView,
            PermissionName::K3MonitoringView,
            PermissionName::K3MasterViewAny,
            PermissionName::K3MasterManage,
            PermissionName::LogistikInputView,
            PermissionName::LogistikInputWrite,
            PermissionName::LogistikLaporanView,
            PermissionName::LogistikMasterViewAny,
            PermissionName::LogistikMasterManage,
            PermissionName::PdmInputView,
            PermissionName::PdmInputWrite,
            PermissionName::PdmLaporanView,
            PermissionName::PdmMasterViewAny,
            PermissionName::PdmMasterManage,
            PermissionName::FuelFacilityInputView,
            PermissionName::FuelFacilityInputWrite,
        ];
    }

    /**
     * What every kantor induk (UP Kendari) viewer holds: the Portal layout,
     * read-only mode, Monitoring and the unit / machine lists.
     *
     * @return list<PermissionName>
     */
    private static function portalBase(): array
    {
        return [
            PermissionName::PortalView,
            PermissionName::PortalReadOnly,
            PermissionName::MonitoringView,
            PermissionName::UnitViewAny,
            PermissionName::UnitView,
            PermissionName::MachineViewAny,
            PermissionName::MachineView,
        ];
    }

    /** @return list<PermissionName> Operasi (incl. Operator) — view only. */
    private static function portalOperasi(): array
    {
        return [
            PermissionName::OperasiInputView,
            PermissionName::OperasiLaporanView,
            PermissionName::OperasiPengusahaanView,
            PermissionName::OperatorLogsheetView,
            PermissionName::OperatorAbsensiView,
            PermissionName::OperatorMutasiView,
        ];
    }

    /** @return list<PermissionName> Pemeliharaan (incl. Logistik & PdM, approved by TL Pemeliharaan) — view only. */
    private static function portalPemeliharaan(): array
    {
        return [
            PermissionName::HarInputView,
            PermissionName::HarLaporanView,
            PermissionName::HarPengusahaanView,
            PermissionName::HarExecutiveView,
            PermissionName::LogistikInputView,
            PermissionName::LogistikLaporanView,
            PermissionName::PdmInputView,
            PermissionName::PdmLaporanView,
        ];
    }

    /** @return list<PermissionName> K3 & Lingkungan — view only. */
    private static function portalK3(): array
    {
        return [
            PermissionName::K3InputView,
            PermissionName::K3LaporanView,
            PermissionName::K3PengusahaanView,
            PermissionName::K3MonitoringView,
        ];
    }

    /**
     * The permissions shared by the operator and the project leader (a senior
     * operator). The project leader layers scheduling and reporting on top.
     *
     * @return list<PermissionName>
     */
    private function operatorBasePermissions(): array
    {
        return [
            PermissionName::UnitViewAny,
            PermissionName::UnitView,
            PermissionName::MachineViewAny,
            PermissionName::MachineView,
            PermissionName::EmployeeViewAny,
            PermissionName::EmployeeView,
            PermissionName::ReportUnitViewAny,
            PermissionName::ReportUnitView,
            PermissionName::ReportUnitCreate,
            PermissionName::ReportUnitUpdate,
            PermissionName::ReportUnitSubmit,
            PermissionName::ProjectViewAny,
            PermissionName::ProjectView,
            PermissionName::ReportProjectViewAny,
            PermissionName::ReportProjectView,
            // The operator fills the hourly logsheet (Operator module).
            PermissionName::OperatorLogsheetWrite,
            PermissionName::OperatorMutasiWrite,
            PermissionName::OperatorLogsheetView,
            PermissionName::OperatorMutasiView,
        ];
    }

    /**
     * The read-only basics of a Staf (Akses 2 — Pengusahaan) account.
     *
     * @return list<PermissionName>
     */
    private function stafBasePermissions(): array
    {
        return [
            PermissionName::UnitViewAny,
            PermissionName::UnitView,
            PermissionName::MachineViewAny,
            PermissionName::MachineView,
            PermissionName::EmployeeViewAny,
            PermissionName::EmployeeView,
        ];
    }

    /**
     * The permissions shared by every unit-scoped team leader, before any
     * module-specific grants are layered on top.
     *
     * @return list<PermissionName>
     */
    private function teamLeaderBasePermissions(): array
    {
        return [
            PermissionName::UnitViewAny,
            PermissionName::UnitView,
            PermissionName::MachineViewAny,
            PermissionName::MachineView,
            PermissionName::EmployeeViewAny,
            PermissionName::EmployeeView,
            PermissionName::ReportUnitViewAny,
            PermissionName::ReportUnitView,
            PermissionName::ReportUnitCreate,
            PermissionName::ReportUnitUpdate,
            PermissionName::ReportUnitDelete,
            PermissionName::ReportUnitSubmit,
            PermissionName::ReportUnitExport,
            PermissionName::ProjectViewAny,
            PermissionName::ProjectView,
            PermissionName::ProjectCreate,
            PermissionName::ProjectUpdate,
            PermissionName::ReportProjectViewAny,
            PermissionName::ReportProjectView,
            PermissionName::ReportProjectCreate,
            PermissionName::ReportProjectUpdate,
            PermissionName::ReportProjectSubmit,
            PermissionName::ReportProjectExport,
        ];
    }
}
