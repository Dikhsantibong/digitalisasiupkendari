<?php

namespace App\Enums;

/**
 * The application's permission catalogue.
 *
 * This enum is the single source of truth. Adding a capability means adding a
 * case here, listing it under the roles that should hold it in
 * {@see RoleName::defaultPermissions()}, and re-running the permission seeder —
 * no migration is required.
 */
enum PermissionName: string
{
    case ServiceUnitViewAny = 'service_unit.view_any';
    case ServiceUnitView = 'service_unit.view';
    case ServiceUnitCreate = 'service_unit.create';
    case ServiceUnitUpdate = 'service_unit.update';
    case ServiceUnitDelete = 'service_unit.delete';

    case UnitViewAny = 'unit.view_any';
    case UnitView = 'unit.view';
    case UnitCreate = 'unit.create';
    case UnitUpdate = 'unit.update';
    case UnitDelete = 'unit.delete';

    case MachineViewAny = 'machine.view_any';
    case MachineView = 'machine.view';
    case MachineCreate = 'machine.create';
    case MachineUpdate = 'machine.update';
    case MachineDelete = 'machine.delete';

    case EmployeeViewAny = 'employee.view_any';
    case EmployeeView = 'employee.view';
    case EmployeeCreate = 'employee.create';
    case EmployeeUpdate = 'employee.update';
    case EmployeeDelete = 'employee.delete';

    case UserViewAny = 'user.view_any';
    case UserView = 'user.view';
    case UserCreate = 'user.create';
    case UserUpdate = 'user.update';
    case UserDelete = 'user.delete';

    case RoleViewAny = 'role.view_any';
    case RoleView = 'role.view';
    case RoleCreate = 'role.create';
    case RoleUpdate = 'role.update';
    case RoleDelete = 'role.delete';
    case RoleAssign = 'role.assign';

    case ActivityLogViewAny = 'activity_log.view_any';
    case ActivityLogExport = 'activity_log.export';

    case ReportUnitViewAny = 'report_unit.view_any';
    case ReportUnitView = 'report_unit.view';
    case ReportUnitCreate = 'report_unit.create';
    case ReportUnitUpdate = 'report_unit.update';
    case ReportUnitDelete = 'report_unit.delete';
    case ReportUnitSubmit = 'report_unit.submit';
    case ReportUnitApprove = 'report_unit.approve';
    case ReportUnitExport = 'report_unit.export';

    case OperasiInputView = 'operasi.input.view';
    case OperasiInputWrite = 'operasi.input.write';
    case OperasiLaporanView = 'operasi.laporan.view';
    case OperasiMasterViewAny = 'operasi.master.view_any';
    case OperasiMasterManage = 'operasi.master.manage';
    // Prepares the Material & Peralatan list and stock (the Project Leader;
    // operasi.input.write does too). Operators only check each item.
    case OperasiMaterialPeralatanKelola = 'operasi.material_peralatan.kelola';

    // Akses 2 — Pengusahaan (Team Leader & Staf): the Pengusahaan menus and
    // the Laporan Pengusahaan Pembangkit of the module.
    case OperasiPengusahaanView = 'operasi.pengusahaan.view';
    case OperasiPengusahaanWrite = 'operasi.pengusahaan.write';
    // The operators (every unit, containerized or not) fill the Pengusahaan
    // Operasi daily inputs too — not the Berita Acara nor the Laporan Pengusahaan.
    case OperasiPengusahaanInput = 'operasi.pengusahaan.input';
    // The Koordinator Operasi fills every Operasi input of its unit (user,
    // 2026-12-29), without the per-unit switch of the operators.
    case OperasiPengusahaanInputAll = 'operasi.pengusahaan.input_all';
    // The Koordinator submits (ajukan) the Laporan of the bidang to the Team
    // Leader (user, 2026-12-30), so it also opens, completes and saves that
    // document. Not the Berita Acara nor the Formulir.
    case OperasiPengusahaanSubmit = 'operasi.pengusahaan.submit';

    // Operasi input pages opened to shift operators, one per page (see operasiLapangan()).
    case OperasiLapanganDailyReport = 'operasi.lapangan.daily_report';
    case OperasiLapanganStarStop = 'operasi.lapangan.star_stop';
    case OperasiLapanganFeeder = 'operasi.lapangan.feeder';
    case OperasiLapanganAuxiliary = 'operasi.lapangan.auxiliary';
    case OperasiLapanganFuelReceipt = 'operasi.lapangan.fuel_receipt';
    case OperasiLapanganKondisiAbnormal = 'operasi.lapangan.kondisi_abnormal';
    case OperasiLapanganResourcePembangkit = 'operasi.lapangan.resource_pembangkit';
    case OperasiLapanganMaterialPeralatan = 'operasi.lapangan.material_peralatan';
    case OperasiLapanganPermitToWork = 'operasi.lapangan.permit_to_work';
    case OperasiLapanganFlmMonitoring = 'operasi.lapangan.flm_monitoring';
    case OperasiLapanganPatrolCheckMesin = 'operasi.lapangan.patrol_check_mesin';
    case OperasiLapanganChecklistCommissioning = 'operasi.lapangan.checklist_commissioning';
    case OperasiLapanganProgram5s5r = 'operasi.lapangan.program_5s5r';

    // The Operator module (logsheet + shift schedule) is separate from Operasi.
    // Operasi may later pull these figures, but the capabilities are their own.
    case OperatorLogsheetView = 'operator.logsheet.view';
    case OperatorLogsheetWrite = 'operator.logsheet.write';
    // Open a locked (past) logsheet hour to correct it — TL & Project Leader (user, 2026-11-24).
    case OperatorLogsheetCorrect = 'operator.logsheet.correct';
    case OperatorAbsensiView = 'operator.absensi.view';
    case OperatorAbsensiWrite = 'operator.absensi.write';
    case OperatorPresensi = 'operator.presensi';
    case OperatorPengajuanApproveOperasi = 'operator.pengajuan.approve_operasi';
    case OperatorPengajuanApproveHar = 'operator.pengajuan.approve_har';
    case OperatorMutasiView = 'operator.mutasi.view';
    case OperatorMutasiWrite = 'operator.mutasi.write';

    case HarInputView = 'har.input.view';
    case HarInputWrite = 'har.input.write';
    case HarLaporanView = 'har.laporan.view';
    case HarExecutiveView = 'har.executive.view';
    case HarMasterViewAny = 'har.master.view_any';
    case HarMasterManage = 'har.master.manage';

    case HarPengusahaanView = 'har.pengusahaan.view';
    case HarPengusahaanWrite = 'har.pengusahaan.write';
    // The Koordinator Pemeliharaan, as operasi.pengusahaan.submit.
    case HarPengusahaanSubmit = 'har.pengusahaan.submit';

    // Pemeliharaan input & formulir pages opened to Harmes / Harlist, one per page (see harLapangan()).
    case HarLapanganWorkOrder = 'har.lapangan.work_order';
    case HarLapanganServiceRequest = 'har.lapangan.service_request';
    case HarLapanganActivity = 'har.lapangan.activity';
    case HarLapanganSchedule = 'har.lapangan.schedule';
    case HarLapanganLaporanKegiatan = 'har.lapangan.laporan_kegiatan';
    case HarLapanganInputLogistik = 'har.lapangan.input_logistik';
    case HarLapanganAttachment = 'har.lapangan.attachment';
    case HarLapanganRekapGangguan = 'har.lapangan.rekap_gangguan';
    case HarLapanganAbnormalGangguan = 'har.lapangan.abnormal_gangguan';
    case HarLapanganProgram5s5r = 'har.lapangan.program_5s5r';
    case HarLapanganPatrolCheckPemeliharaan = 'har.lapangan.patrol_check_pemeliharaan';
    case HarLapanganPatrolCheckParameter = 'har.lapangan.patrol_check_parameter';
    case HarLapanganMaterialPeralatan = 'har.lapangan.material_peralatan';
    case HarLapanganPrelubeTest = 'har.lapangan.prelube_test';
    case HarLapanganHydrotest = 'har.lapangan.hydrotest';
    case HarLapanganTimingInjectionPump = 'har.lapangan.timing_injection_pump';
    case HarLapanganCrankshaftDeflection = 'har.lapangan.crankshaft_deflection';
    case HarLapanganCounterWeight = 'har.lapangan.counter_weight';
    case HarLapanganAxialConrod = 'har.lapangan.axial_conrod';
    case HarLapanganClearanceValve = 'har.lapangan.clearance_valve';
    case HarLapanganCombustionPressure = 'har.lapangan.combustion_pressure';
    case HarLapanganInjectorPressure = 'har.lapangan.injector_pressure';
    case HarLapanganMotorCurrent = 'har.lapangan.motor_current';
    case HarLapanganVibration = 'har.lapangan.vibration';
    case HarLapanganLubeQuality = 'har.lapangan.lube_quality';
    case HarLapanganBatteryVoltage = 'har.lapangan.battery_voltage';
    case HarLapanganAirPendingin = 'har.lapangan.air_pendingin';
    case HarLapanganLaporanGangguan = 'har.lapangan.laporan_gangguan';
    case HarLapanganDailyMeeting = 'har.lapangan.daily_meeting';
    case HarLapanganLogbookMutasi = 'har.lapangan.logbook_mutasi';

    case K3InputView = 'k3.input.view';
    case K3InputWrite = 'k3.input.write';
    case K3LaporanView = 'k3.laporan.view';
    case K3MonitoringView = 'k3.monitoring.view';
    case K3MasterViewAny = 'k3.master.view_any';
    case K3MasterManage = 'k3.master.manage';

    case K3PengusahaanView = 'k3.pengusahaan.view';
    case K3PengusahaanWrite = 'k3.pengusahaan.write';
    // The Koordinator K3 fills the K3 inputs (user, 2026-12-29) — not the
    // Formulir nor the Laporan of Akses 2.
    case K3PengusahaanInput = 'k3.pengusahaan.input';
    // The Koordinator K3, as operasi.pengusahaan.submit.
    case K3PengusahaanSubmit = 'k3.pengusahaan.submit';

    case LogistikInputView = 'logistik.input.view';
    case LogistikInputWrite = 'logistik.input.write';
    case LogistikLaporanView = 'logistik.laporan.view';
    case LogistikMasterViewAny = 'logistik.master.view_any';
    case LogistikMasterManage = 'logistik.master.manage';

    case PdmInputView = 'pdm.input.view';
    case PdmInputWrite = 'pdm.input.write';
    case PdmLaporanView = 'pdm.laporan.view';
    case PdmMasterViewAny = 'pdm.master.view_any';
    case PdmMasterManage = 'pdm.master.manage';

    /** Fuel Facility (user, 2026-12-02): its own bagian with Jadwal & Input Project. */
    case FuelFacilityInputView = 'fuel_facility.input.view';
    case FuelFacilityInputWrite = 'fuel_facility.input.write';

    /** Menus of the unit UP Kendari (user, 2026-12-24): Jadwal and Formulir CBM/PDM over every pembangkit. */
    case UpKendariJadwalView = 'up_kendari.jadwal.view';
    case UpKendariJadwalWrite = 'up_kendari.jadwal.write';
    case UpKendariFormulirView = 'up_kendari.formulir.view';
    case UpKendariFormulirWrite = 'up_kendari.formulir.write';
    case UpKendariProjectView = 'up_kendari.project.view';
    case UpKendariProjectWrite = 'up_kendari.project.write';
    case UpKendariLaporanView = 'up_kendari.laporan.view';
    case UpKendariLaporanWrite = 'up_kendari.laporan.write';

    /** Menu Koordinator Project of UP Kendari (user, 2026-12-29): absensi, rincian tenaga kerja, SLA and laporan over every open pembangkit. Shows personal data (KTP, NPWP). */
    case UpKendariKoordinatorView = 'up_kendari.koordinator.view';

    /** The Project Leader's own input & laporan (user, 2026-12-24): Koordinator Project and Integritas Layanan Publik. Prints personal data (KTP, NPWP, BPJS, DPLK). */
    case ProjectLeaderView = 'project_leader.view';
    case ProjectLeaderWrite = 'project_leader.write';

    case ProjectViewAny = 'project.view_any';
    case ProjectView = 'project.view';
    case ProjectCreate = 'project.create';
    case ProjectUpdate = 'project.update';
    case ProjectDelete = 'project.delete';
    case ProjectApprove = 'project.approve';

    case ReportProjectViewAny = 'report_project.view_any';
    case ReportProjectView = 'report_project.view';
    case ReportProjectCreate = 'report_project.create';
    case ReportProjectUpdate = 'report_project.update';
    case ReportProjectDelete = 'report_project.delete';
    case ReportProjectSubmit = 'report_project.submit';
    case ReportProjectApprove = 'report_project.approve';
    case ReportProjectExport = 'report_project.export';

    /** Laporan UL: Pengusahaan Pembangkit, Logistik, K3L & PPT bulanan of the service unit (Admin UL). */
    case LaporanUlView = 'laporan_ul.view';

    /** One "Laporan" menu with every report by module instead of a Laporan menu per module (Project Leader). */
    case LaporanHub = 'laporan.hub';

    /** Print the Laporan SLA gabungan (every divisi, one PDF / Excel) of the accessible units (Project Leader). */
    case SlaGabungan = 'sla.gabungan';

    /** Administrasi & Keuangan per UL (user, 2026-11-20): Laporan Realisasi Cash Card, bukti kas kecil & lampiran. */
    case KeuanganView = 'keuangan.view';
    case KeuanganWrite = 'keuangan.write';
    /** Master Supplier (nama, email, NPWP, foto KTP) of the UL. */
    case KeuanganSupplierManage = 'keuangan.supplier.manage';

    case SettingManage = 'setting.manage';

    /** Broadcast WhatsApp otomatis: template, tujuan grup, jadwal & riwayat (user, 2026-12-21). */
    case BroadcastManage = 'broadcast.kelola';

    case MonitoringView = 'monitoring.view';

    case PortalView = 'portal.view';
    case PortalReadOnly = 'portal.readonly';

    case NotifikasiJadwal = 'notifikasi.jadwal';
    case NotifikasiAbsensi = 'notifikasi.absensi';
    case NotifikasiKejadian = 'notifikasi.kejadian';
    case NotifikasiPekerjaan = 'notifikasi.pekerjaan';
    case NotifikasiLaporan = 'notifikasi.laporan';

    public function group(): PermissionGroup
    {
        return match ($this) {
            self::ServiceUnitViewAny,
            self::ServiceUnitView,
            self::ServiceUnitCreate,
            self::ServiceUnitUpdate,
            self::ServiceUnitDelete,
            self::UnitViewAny,
            self::UnitView,
            self::UnitCreate,
            self::UnitUpdate,
            self::UnitDelete,
            self::MachineViewAny,
            self::MachineView,
            self::MachineCreate,
            self::MachineUpdate,
            self::MachineDelete,
            self::EmployeeViewAny,
            self::EmployeeView,
            self::EmployeeCreate,
            self::EmployeeUpdate,
            self::EmployeeDelete => PermissionGroup::MasterData,

            self::UserViewAny,
            self::UserView,
            self::UserCreate,
            self::UserUpdate,
            self::UserDelete,
            self::RoleViewAny,
            self::RoleView,
            self::RoleCreate,
            self::RoleUpdate,
            self::RoleDelete,
            self::RoleAssign => PermissionGroup::AccessManagement,

            self::ActivityLogViewAny,
            self::ActivityLogExport => PermissionGroup::Monitoring,

            self::ReportUnitViewAny,
            self::ReportUnitView,
            self::ReportUnitCreate,
            self::ReportUnitUpdate,
            self::ReportUnitDelete,
            self::ReportUnitSubmit,
            self::ReportUnitApprove,
            self::ReportUnitExport => PermissionGroup::ReportUnit,

            self::OperasiInputView,
            self::OperasiInputWrite,
            self::OperasiLaporanView,
            self::OperasiMasterViewAny,
            self::OperasiMasterManage,
            self::OperasiMaterialPeralatanKelola => PermissionGroup::Operasi,

            self::OperasiPengusahaanView,
            self::OperasiPengusahaanWrite,
            self::OperasiPengusahaanInput,
            self::OperasiPengusahaanInputAll,
            self::OperasiPengusahaanSubmit => PermissionGroup::OperasiPengusahaan,

            self::OperasiLapanganDailyReport,
            self::OperasiLapanganStarStop,
            self::OperasiLapanganFeeder,
            self::OperasiLapanganAuxiliary,
            self::OperasiLapanganFuelReceipt,
            self::OperasiLapanganKondisiAbnormal,
            self::OperasiLapanganResourcePembangkit,
            self::OperasiLapanganMaterialPeralatan,
            self::OperasiLapanganPermitToWork,
            self::OperasiLapanganFlmMonitoring,
            self::OperasiLapanganPatrolCheckMesin,
            self::OperasiLapanganChecklistCommissioning,
            self::OperasiLapanganProgram5s5r => PermissionGroup::OperasiLapangan,

            self::OperatorLogsheetView,
            self::OperatorLogsheetWrite,
            self::OperatorLogsheetCorrect,
            self::OperatorAbsensiView,
            self::OperatorAbsensiWrite,
            self::OperatorPresensi,
            self::OperatorPengajuanApproveOperasi,
            self::OperatorPengajuanApproveHar,
            self::OperatorMutasiView,
            self::OperatorMutasiWrite => PermissionGroup::Operator,

            self::HarInputView,
            self::HarInputWrite,
            self::HarLaporanView,
            self::HarExecutiveView,
            self::HarMasterViewAny,
            self::HarMasterManage => PermissionGroup::Pemeliharaan,

            self::HarPengusahaanView,
            self::HarPengusahaanWrite,
            self::HarPengusahaanSubmit => PermissionGroup::PemeliharaanPengusahaan,

            self::HarLapanganWorkOrder,
            self::HarLapanganServiceRequest,
            self::HarLapanganActivity,
            self::HarLapanganSchedule,
            self::HarLapanganLaporanKegiatan,
            self::HarLapanganInputLogistik,
            self::HarLapanganAttachment,
            self::HarLapanganRekapGangguan,
            self::HarLapanganAbnormalGangguan,
            self::HarLapanganProgram5s5r,
            self::HarLapanganPatrolCheckPemeliharaan,
            self::HarLapanganPatrolCheckParameter,
            self::HarLapanganMaterialPeralatan,
            self::HarLapanganPrelubeTest,
            self::HarLapanganHydrotest,
            self::HarLapanganTimingInjectionPump,
            self::HarLapanganCrankshaftDeflection,
            self::HarLapanganCounterWeight,
            self::HarLapanganAxialConrod,
            self::HarLapanganClearanceValve,
            self::HarLapanganCombustionPressure,
            self::HarLapanganInjectorPressure,
            self::HarLapanganMotorCurrent,
            self::HarLapanganVibration,
            self::HarLapanganLubeQuality,
            self::HarLapanganBatteryVoltage,
            self::HarLapanganAirPendingin,
            self::HarLapanganLaporanGangguan,
            self::HarLapanganDailyMeeting,
            self::HarLapanganLogbookMutasi => PermissionGroup::PemeliharaanLapangan,

            self::K3InputView,
            self::K3InputWrite,
            self::K3LaporanView,
            self::K3MonitoringView,
            self::K3MasterViewAny,
            self::K3MasterManage => PermissionGroup::K3,

            self::K3PengusahaanView,
            self::K3PengusahaanWrite,
            self::K3PengusahaanInput,
            self::K3PengusahaanSubmit => PermissionGroup::K3Pengusahaan,

            self::LogistikInputView,
            self::LogistikInputWrite,
            self::LogistikLaporanView,
            self::LogistikMasterViewAny,
            self::LogistikMasterManage => PermissionGroup::Logistik,

            self::PdmInputView,
            self::PdmInputWrite,
            self::PdmLaporanView,
            self::PdmMasterViewAny,
            self::PdmMasterManage => PermissionGroup::Pdm,
            self::FuelFacilityInputView,
            self::FuelFacilityInputWrite => PermissionGroup::FuelFacility,
            self::UpKendariJadwalView,
            self::UpKendariJadwalWrite,
            self::UpKendariFormulirView,
            self::UpKendariFormulirWrite,
            self::UpKendariProjectView,
            self::UpKendariProjectWrite,
            self::UpKendariLaporanView,
            self::UpKendariLaporanWrite,
            self::UpKendariKoordinatorView => PermissionGroup::UpKendari,

            self::ProjectLeaderView,
            self::ProjectLeaderWrite => PermissionGroup::ProjectLeader,

            self::ProjectViewAny,
            self::ProjectView,
            self::ProjectCreate,
            self::ProjectUpdate,
            self::ProjectDelete,
            self::ProjectApprove => PermissionGroup::Project,

            self::ReportProjectViewAny,
            self::ReportProjectView,
            self::ReportProjectCreate,
            self::ReportProjectUpdate,
            self::ReportProjectDelete,
            self::ReportProjectSubmit,
            self::ReportProjectApprove,
            self::ReportProjectExport,
            self::LaporanUlView,
            self::LaporanHub,
            self::SlaGabungan => PermissionGroup::ReportProject,

            self::KeuanganView,
            self::KeuanganWrite,
            self::KeuanganSupplierManage => PermissionGroup::Keuangan,

            self::SettingManage => PermissionGroup::System,
            self::BroadcastManage => PermissionGroup::System,

            self::MonitoringView => PermissionGroup::Monitoring,

            self::PortalView,
            self::PortalReadOnly => PermissionGroup::Portal,

            self::NotifikasiJadwal,
            self::NotifikasiAbsensi,
            self::NotifikasiKejadian,
            self::NotifikasiPekerjaan,
            self::NotifikasiLaporan => PermissionGroup::Notifikasi,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ServiceUnitViewAny => 'Melihat daftar UL',
            self::ServiceUnitView => 'Melihat detail UL',
            self::ServiceUnitCreate => 'Menambah UL',
            self::ServiceUnitUpdate => 'Mengubah UL',
            self::ServiceUnitDelete => 'Menghapus UL',

            self::UnitViewAny => 'Melihat daftar unit',
            self::UnitView => 'Melihat detail unit',
            self::UnitCreate => 'Menambah unit',
            self::UnitUpdate => 'Mengubah unit',
            self::UnitDelete => 'Menghapus unit',

            self::MachineViewAny => 'Melihat daftar mesin',
            self::MachineView => 'Melihat detail mesin',
            self::MachineCreate => 'Menambah mesin',
            self::MachineUpdate => 'Mengubah mesin',
            self::MachineDelete => 'Menghapus mesin',

            self::EmployeeViewAny => 'Melihat daftar pegawai',
            self::EmployeeView => 'Melihat detail pegawai',
            self::EmployeeCreate => 'Menambah pegawai',
            self::EmployeeUpdate => 'Mengubah pegawai',
            self::EmployeeDelete => 'Menghapus pegawai',

            self::UserViewAny => 'Melihat daftar pengguna',
            self::UserView => 'Melihat detail pengguna',
            self::UserCreate => 'Menambah pengguna',
            self::UserUpdate => 'Mengubah pengguna',
            self::UserDelete => 'Menghapus pengguna',

            self::RoleViewAny => 'Melihat daftar role',
            self::RoleView => 'Melihat detail role',
            self::RoleCreate => 'Membuat role',
            self::RoleUpdate => 'Mengubah role & permission',
            self::RoleDelete => 'Menghapus role',
            self::RoleAssign => 'Menugaskan role ke pengguna',

            self::ActivityLogViewAny => 'Melihat log aktivitas',
            self::ActivityLogExport => 'Mengekspor log aktivitas',

            self::ReportUnitViewAny => 'Melihat daftar laporan unit',
            self::ReportUnitView => 'Melihat detail laporan unit',
            self::ReportUnitCreate => 'Membuat laporan unit',
            self::ReportUnitUpdate => 'Mengubah laporan unit',
            self::ReportUnitDelete => 'Menghapus laporan unit',
            self::ReportUnitSubmit => 'Mengajukan laporan unit',
            self::ReportUnitApprove => 'Menyetujui laporan unit',
            self::ReportUnitExport => 'Mengekspor laporan unit',

            self::OperasiInputView => 'Melihat input operasi',
            self::OperasiInputWrite => 'Mengisi input operasi',
            self::OperasiLaporanView => 'Melihat & mencetak laporan operasi',
            self::OperasiMasterViewAny => 'Melihat master data operasi',
            self::OperasiMasterManage => 'Mengelola master data operasi',
            self::OperasiMaterialPeralatanKelola => 'Menyusun daftar & stok Material & Peralatan (operator hanya mengecek kelengkapan)',
            self::OperasiPengusahaanView => 'Membuka menu & Laporan Operasi',
            self::OperasiPengusahaanWrite => 'Mengisi & menyimpan Laporan Operasi',
            self::OperasiPengusahaanInput => 'Mengisi input Operasi (operator; tanpa Berita Acara & Laporan Operasi)',
            self::OperasiPengusahaanInputAll => 'Mengisi semua input Operasi (koordinator; tanpa Berita Acara & Laporan Operasi)',
            self::OperasiPengusahaanSubmit => 'Mengajukan Laporan Operasi (koordinator; termasuk membuka & menyimpan laporannya)',
            self::OperasiLapanganDailyReport => 'Input lapangan: Input Harian',
            self::OperasiLapanganStarStop => 'Input lapangan: Star-Stop Mesin',
            self::OperasiLapanganFeeder => 'Input lapangan: Feeder',
            self::OperasiLapanganAuxiliary => 'Input lapangan: Pasokan Cadangan',
            self::OperasiLapanganFuelReceipt => 'Input lapangan: Penerimaan BBM',
            self::OperasiLapanganKondisiAbnormal => 'Input lapangan: Kondisi Abnormal & Gangguan',
            self::OperasiLapanganResourcePembangkit => 'Input lapangan: Resource Pembangkit',
            self::OperasiLapanganMaterialPeralatan => 'Input lapangan: Material & Peralatan (cek kelengkapan)',
            self::OperasiLapanganPermitToWork => 'Input lapangan: Permit to Work (PTW)',
            self::OperasiLapanganFlmMonitoring => 'Input lapangan: Monitoring FLM',
            self::OperasiLapanganPatrolCheckMesin => 'Input lapangan: Patrol Check Mesin',
            self::OperasiLapanganChecklistCommissioning => 'Input lapangan: Checklist Commissioning Test Mesin',
            self::OperasiLapanganProgram5s5r => 'Input lapangan: Program 5S 5R Pengoperasian KIT',
            self::OperatorLogsheetView => 'Melihat logsheet operator',
            self::OperatorLogsheetCorrect => 'Mengoreksi logsheet operator yang sudah terkunci',
            self::OperatorLogsheetWrite => 'Mengisi logsheet operator',
            self::OperatorAbsensiView => 'Melihat jadwal & absensi shift',
            self::OperatorAbsensiWrite => 'Menjadwalkan & mengisi absensi shift',
            self::OperatorPresensi => 'Absen masuk & pulang dalam radius kantor',
            self::OperatorPengajuanApproveOperasi => 'Menyetujui pengajuan absensi operator',
            self::OperatorPengajuanApproveHar => 'Menyetujui pengajuan absensi pemeliharaan (HAR)',
            self::OperatorMutasiView => 'Melihat lembar mutasi operator',
            self::OperatorMutasiWrite => 'Mengisi & serah terima lembar mutasi operator',

            self::HarInputView => 'Melihat input pemeliharaan',
            self::HarInputWrite => 'Mengisi input pemeliharaan (WO/SR, log kegiatan, biaya, foto)',
            self::HarLaporanView => 'Melihat & mencetak laporan pemeliharaan',
            self::HarExecutiveView => 'Melihat executive summary pemeliharaan',
            self::HarMasterViewAny => 'Melihat master data pemeliharaan',
            self::HarMasterManage => 'Mengelola master data pemeliharaan',
            self::HarPengusahaanView => 'Membuka menu & Laporan Pemeliharaan',
            self::HarPengusahaanWrite => 'Mengisi & menyimpan Laporan Pemeliharaan',
            self::HarPengusahaanSubmit => 'Mengajukan Laporan Pemeliharaan (koordinator; termasuk membuka & menyimpan laporannya)',
            self::HarLapanganWorkOrder => 'Input lapangan: Work Order',
            self::HarLapanganServiceRequest => 'Input lapangan: Service Request',
            self::HarLapanganActivity => 'Input lapangan: Log Kegiatan',
            self::HarLapanganSchedule => 'Input lapangan: Rencana vs Realisasi',
            self::HarLapanganLaporanKegiatan => 'Input lapangan: Laporan Kegiatan Pemeliharaan',
            self::HarLapanganInputLogistik => 'Input lapangan: Input Logistik',
            self::HarLapanganAttachment => 'Input lapangan: Lampiran Foto',
            self::HarLapanganRekapGangguan => 'Input lapangan: Rekap Laporan Gangguan',
            self::HarLapanganAbnormalGangguan => 'Input lapangan: Laporan Kondisi Abnormal & Gangguan',
            self::HarLapanganProgram5s5r => 'Input lapangan: Jadwal Program 5S 5R Pemeliharaan',
            self::HarLapanganPatrolCheckPemeliharaan => 'Input lapangan: Laporan Patrol Check Pemeliharaan',
            self::HarLapanganPatrolCheckParameter => 'Input lapangan: Patrol Check Parameter Mesin',
            self::HarLapanganMaterialPeralatan => 'Input lapangan: Cek kelengkapan Material & Peralatan',
            self::HarLapanganPrelubeTest => 'Input lapangan: Formulir Checklist Prelube Test',
            self::HarLapanganHydrotest => 'Input lapangan: Formulir Checklist Hydrotest',
            self::HarLapanganTimingInjectionPump => 'Input lapangan: Formulir Timing Injection Pump',
            self::HarLapanganCrankshaftDeflection => 'Input lapangan: Formulir Defleksi Crankshaft',
            self::HarLapanganCounterWeight => 'Input lapangan: Formulir Baut Counter Weight',
            self::HarLapanganAxialConrod => 'Input lapangan: Formulir Axial Conrod & Baut Conrod',
            self::HarLapanganClearanceValve => 'Input lapangan: Formulir Clearance Valve',
            self::HarLapanganCombustionPressure => 'Input lapangan: Formulir Tekanan Pembakaran',
            self::HarLapanganInjectorPressure => 'Input lapangan: Formulir Tekanan Pengabutan Injektor',
            self::HarLapanganMotorCurrent => 'Input lapangan: Data Arus Kerja Elektro Motor',
            self::HarLapanganVibration => 'Input lapangan: Formulir Tekanan Vibrasi',
            self::HarLapanganLubeQuality => 'Input lapangan: Formulir Kualitas Pelumas',
            self::HarLapanganBatteryVoltage => 'Input lapangan: Formulir Tegangan Baterai',
            self::HarLapanganAirPendingin => 'Input lapangan: Pengukuran Kualitas Air Pendingin',
            self::HarLapanganLaporanGangguan => 'Input lapangan: Formulir Laporan Gangguan (LH-05)',
            self::HarLapanganDailyMeeting => 'Input lapangan: Formulir Daily Meeting',
            self::HarLapanganLogbookMutasi => 'Input lapangan: Form Logbook Mutasi Harian',

            self::K3InputView => 'Melihat input K3 & keamanan',
            self::K3InputWrite => 'Mengisi input K3 & keamanan (inspeksi, patroli, sertifikat, lampiran)',
            self::K3LaporanView => 'Melihat & mencetak laporan K3 & keamanan',
            self::K3MonitoringView => 'Melihat monitoring status K3 (sertifikat/APAR)',
            self::K3MasterViewAny => 'Melihat master data K3 & keamanan',
            self::K3MasterManage => 'Mengelola master data K3 & keamanan',
            self::K3PengusahaanView => 'Membuka menu & Laporan K3 & keamanan',
            self::K3PengusahaanWrite => 'Mengisi & menyimpan Laporan K3 & keamanan',
            self::K3PengusahaanInput => 'Mengisi input K3 & keamanan (koordinator; tanpa Formulir & Laporan K3 & keamanan)',
            self::K3PengusahaanSubmit => 'Mengajukan Laporan K3 & keamanan (koordinator; termasuk membuka & menyimpan laporannya)',

            self::LogistikInputView => 'Melihat input logistik & gudang',
            self::LogistikInputWrite => 'Mengisi input logistik & gudang (patrol check, inventaris, stok, permit to work)',
            self::LogistikLaporanView => 'Melihat & mencetak laporan logistik & gudang',
            self::LogistikMasterViewAny => 'Melihat master data logistik & gudang',
            self::LogistikMasterManage => 'Mengelola master data logistik & gudang',

            self::PdmInputView => 'Melihat input PdM & maturity level',
            self::PdmInputWrite => 'Mengisi input PdM & maturity level (kesiapan APD, patrol check, checklist, log sheet)',
            self::PdmLaporanView => 'Melihat & mencetak laporan PdM & maturity level',
            self::PdmMasterViewAny => 'Melihat master data PdM & maturity level',
            self::PdmMasterManage => 'Mengelola master data PdM & maturity level',
            self::FuelFacilityInputView => 'Melihat input project Fuel Facility',
            self::FuelFacilityInputWrite => 'Mengisi input project Fuel Facility',
            self::UpKendariJadwalView => 'Melihat & mencetak jadwal UP Kendari',
            self::UpKendariJadwalWrite => 'Mengisi jadwal UP Kendari',
            self::UpKendariFormulirView => 'Melihat & mencetak formulir CBM/PDM UP Kendari',
            self::UpKendariFormulirWrite => 'Mengisi formulir CBM/PDM UP Kendari',
            self::UpKendariProjectView => 'Melihat & mencetak input project UP Kendari',
            self::UpKendariProjectWrite => 'Mengisi input project UP Kendari',
            self::UpKendariLaporanView => 'Melihat & mencetak Laporan CBM, PDM & Maturity Level UP Kendari',
            self::UpKendariLaporanWrite => 'Mengedit Laporan CBM, PDM & Maturity Level UP Kendari',
            self::UpKendariKoordinatorView => 'Membuka menu Koordinator Project UP Kendari (absensi, rincian tenaga kerja, SLA & laporan)',

            self::ProjectLeaderView => 'Melihat & mencetak input dan laporan Project Leader (memuat data pribadi pegawai)',
            self::ProjectLeaderWrite => 'Mengisi input Project Leader (termasuk data tenaga kerja) dan mengajukan laporannya',

            self::ProjectViewAny => 'Melihat daftar project',
            self::ProjectView => 'Melihat detail project',
            self::ProjectCreate => 'Membuat project',
            self::ProjectUpdate => 'Mengubah project',
            self::ProjectDelete => 'Menghapus project',
            self::ProjectApprove => 'Menyetujui project',

            self::ReportProjectViewAny => 'Melihat daftar laporan project',
            self::ReportProjectView => 'Melihat detail laporan project',
            self::ReportProjectCreate => 'Membuat laporan project',
            self::ReportProjectUpdate => 'Mengubah laporan project',
            self::ReportProjectDelete => 'Menghapus laporan project',
            self::ReportProjectSubmit => 'Mengajukan laporan project',
            self::ReportProjectApprove => 'Menyetujui laporan project',
            self::ReportProjectExport => 'Mengekspor laporan project',
            self::LaporanUlView => 'Melihat & mengunduh Laporan UL (Pengusahaan Pembangkit, Logistik, K3L, PPT bulanan)',
            self::LaporanHub => 'Satu menu Laporan berisi seluruh laporan per modul (menggantikan menu Laporan tiap modul)',
            self::KeuanganView => 'Melihat Laporan Realisasi Cash Card, bukti kas kecil & lampiran UL',
            self::KeuanganWrite => 'Mengisi Laporan Realisasi Cash Card UL (baris, saldo, foto lampiran)',
            self::KeuanganSupplierManage => 'Mengelola Master Supplier UL (nama, email, NPWP, foto KTP)',
            self::SlaGabungan => 'Mencetak Laporan SLA gabungan seluruh divisi (PDF & Excel) unit yang diakses',

            self::SettingManage => 'Mengelola pengaturan aplikasi',
            self::BroadcastManage => 'Mengelola broadcast WhatsApp otomatis',

            self::MonitoringView => 'Melihat menu Monitoring (kelengkapan input & verifikasi laporan unit yang dapat diakses)',

            self::PortalView => 'Memakai tampilan Portal Pemantauan (beranda, data input, status & laporan final)',
            self::PortalReadOnly => 'Mode lihat saja: tidak dapat menyimpan / mengubah / menghapus data apa pun (hanya melihat & mengunduh)',

            self::NotifikasiJadwal => 'Menerima pengingat jadwal modul (ringkasan harian & jadwal pribadi)',
            self::NotifikasiAbsensi => 'Menerima pengingat absen masuk / pulang & shift besok',
            self::NotifikasiKejadian => 'Menerima notifikasi kondisi abnormal, gangguan, unsafe & kecelakaan di unitnya',
            self::NotifikasiPekerjaan => 'Menerima notifikasi Work Order & Service Request baru / berubah status',
            self::NotifikasiLaporan => 'Menerima notifikasi alur persetujuan Laporan Pembangkit',
        };
    }

    /**
     * Read access to the Master Data pages (Unit Pembangkit, Master Mesin,
     * Master Pegawai), withheld from the operators.
     *
     * @return list<self>
     */
    public static function masterDataView(): array
    {
        return [self::UnitViewAny, self::UnitView, self::MachineViewAny, self::MachineView, self::EmployeeViewAny, self::EmployeeView];
    }

    /**
     * The Operasi input pages opened to shift operators (one permission each).
     *
     * @return list<self>
     */
    public static function operasiLapangan(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p): bool => $p->group() === PermissionGroup::OperasiLapangan));
    }

    /**
     * The Pemeliharaan input & formulir pages opened to Harmes / Harlist (one permission each).
     *
     * @return list<self>
     */
    public static function harLapangan(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p): bool => $p->group() === PermissionGroup::PemeliharaanLapangan));
    }

    /**
     * The Pemeliharaan Pengusahaan input pages also opened to Harmes, Harlist &
     * Koordinator Pemeliharaan via per-page permissions.
     *
     * @return list<self>
     */
    public static function harPengusahaanInputs(): array
    {
        return [
            self::HarLapanganSchedule,
            self::HarLapanganLaporanKegiatan,
            self::HarLapanganInputLogistik,
        ];
    }

    /**
     * The reminder notifications every role receives by default (a Super Admin
     * can withdraw them per role in Role & Akses).
     *
     * @return list<self>
     */
    public static function notifications(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p): bool => $p->group() === PermissionGroup::Notifikasi));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }
}
