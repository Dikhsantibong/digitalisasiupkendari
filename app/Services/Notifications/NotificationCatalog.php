<?php

namespace App\Services\Notifications;

use App\Http\Controllers\Operator\LogsheetController;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;

/**
 * Every built-in notification: the reminders, sent at their time, and the
 * events, sent when something is saved. The only list of them; what the Super
 * Admin changed on one is read through {@see ReminderSettings}.
 *
 * - fields: times are HH:MM (WITA), numbers whole;
 * - messages: the built-in texts ({@see NotificationText} fills in the codes).
 *   on = panel (inside the app), push (bell & phone) or semua (both the same);
 *   personal = written to one person, so a copy says whom it is about
 *   (default true); limit = the longest built-in text;
 * - codes: what may stand between braces in the texts, with an example.
 *
 * @phpstan-type Message array{label: string, on: 'panel'|'push'|'semua', title: string, body?: string, limit?: int, personal?: bool}
 * @phpstan-type Entry array{
 *     group: string, label: string, description: string, panel: bool, push: bool,
 *     fields: array<string, array{label: string, unit: string, default: int|string, min: int|string, max: int|string}>,
 *     codes?: array<string, array{0: string, 1: string}>,
 *     messages?: array<string, Message>,
 * }
 */
class NotificationCatalog
{
    public const ABNORMAL = 'kondisi_abnormal';

    public const DISTURBANCE = 'gangguan';

    public const UNSAFE = 'unsafe';

    public const ACCIDENT = 'kecelakaan';

    public const WORK_ORDER = 'work_order';

    public const SERVICE_REQUEST = 'service_request';

    public const ATTENDANCE_REQUEST = 'pengajuan_absensi';

    public const OVERTIME = 'lembur';

    public const HANDOVER = 'serah_terima';

    public const REPORT_WORKFLOW = 'persetujuan_laporan';

    public const NEW_SCHEDULE = 'jadwal_baru';

    /** Known by every text: the sender fills it in for each recipient. */
    public const NAME_CODE = ['nama' => ['Nama penerima', 'Budi Santoso']];

    /** @var array<string, Entry> */
    private const REMINDERS = [
        ReminderSettings::GENERAL => [
            'group' => 'Jam pengingat harian',
            'label' => 'Pengingat sekali sehari',
            'description' => 'Untuk ringkasan jadwal, jadwal bulanan yang belum dibuat, dan pengajuan laporan. Akun yang sudah memilih jam sendiri di halaman Notifikasi tetap memakai jam itu.',
            'panel' => false,
            'push' => false,
            'fields' => [
                'digest_time' => ['label' => 'Dikirim mulai pukul', 'unit' => 'WITA', 'default' => User::DEFAULT_DIGEST_TIME, 'min' => '04:00', 'max' => '12:00'],
                'digest_until' => ['label' => 'Tidak dikirim lagi sejak pukul', 'unit' => 'WITA', 'default' => '18:00', 'min' => '13:00', 'max' => '23:00'],
            ],
        ],
        ReminderSettings::CHECK_IN => [
            'group' => 'Absen & shift',
            'label' => 'Absen masuk',
            'description' => 'Pegawai yang dijadwalkan di Jadwal Shift dan belum absen masuk. Setelah shift mulai, panelnya langsung tampil.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_start_minutes' => ['label' => 'Mulai sebelum shift', 'unit' => 'menit', 'default' => 30, 'min' => 5, 'max' => PresenceRecorder::CHECK_IN_BEFORE_MINUTES],
                'late_after_minutes' => ['label' => 'Notifikasi terlambat, setelah shift mulai', 'unit' => 'menit', 'default' => 15, 'min' => 5, 'max' => 120],
            ],
            'codes' => [
                'shift' => ['Shift dan jamnya', 'Shift Pagi (08:00–16:00)'],
                'tanggal' => ['Hari dan tanggal shift', 'Selasa, 29 Desember 2026'],
                'jam_mulai' => ['Jam shift mulai', '08:00'],
                'batas' => ['Batas absen masuk', '12:00'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
            ],
            'messages' => [
                'segera' => [
                    'label' => 'Notifikasi sebelum shift',
                    'on' => 'push',
                    'title' => '{shift} segera dimulai',
                    'body' => 'Jangan lupa absen masuk dari area kantor unit sebelum shift dimulai.',
                ],
                'terlambat' => [
                    'label' => 'Notifikasi terlambat',
                    'on' => 'push',
                    'title' => 'Anda belum absen masuk',
                    'body' => '{shift} sudah dimulai pukul {jam_mulai}. Segera absen masuk; batas absen masuk pukul {batas} WITA.',
                ],
                'panel_segera' => [
                    'label' => 'Panel sebelum shift',
                    'on' => 'panel',
                    'title' => '{shift} segera dimulai',
                    'body' => 'Jadwal Anda {tanggal}. Silakan absen masuk dari area kantor unit.',
                ],
                'panel_terlambat' => [
                    'label' => 'Panel terlambat',
                    'on' => 'panel',
                    'title' => 'Anda belum absen masuk',
                    'body' => '{shift} sudah dimulai pukul {jam_mulai} ({tanggal}). Segera absen masuk sebelum batas pukul {batas} WITA.',
                ],
            ],
        ],
        ReminderSettings::CHECK_OUT => [
            'group' => 'Absen & shift',
            'label' => 'Absen pulang',
            'description' => 'Pegawai yang sudah absen masuk tetapi belum absen pulang. Setelah shift selesai, panelnya langsung tampil.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'after_end_minutes' => ['label' => 'Notifikasi, setelah shift selesai', 'unit' => 'menit', 'default' => 15, 'min' => 5, 'max' => 120],
            ],
            'codes' => [
                'shift' => ['Shift dan jamnya', 'Shift Pagi (08:00–16:00)'],
                'tanggal' => ['Hari dan tanggal shift', 'Selasa, 29 Desember 2026'],
                'jam_selesai' => ['Jam shift selesai', '16:00'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
            ],
            'messages' => [
                'pulang' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Jangan lupa absen pulang',
                    'body' => '{shift} sudah selesai pukul {jam_selesai}, tetapi Anda belum absen pulang.',
                ],
                'panel' => [
                    'label' => 'Panel',
                    'on' => 'panel',
                    'title' => 'Anda belum absen pulang',
                    'body' => '{shift} sudah selesai pukul {jam_selesai}. Jangan lupa absen pulang.',
                ],
            ],
        ],
        ReminderSettings::TOMORROW => [
            'group' => 'Absen & shift',
            'label' => 'Shift besok',
            'description' => 'Pegawai yang masuk kerja besok menurut Jadwal Shift.',
            'panel' => false,
            'push' => true,
            'fields' => [
                'from_time' => ['label' => 'Dikirim mulai pukul', 'unit' => 'WITA', 'default' => '19:00', 'min' => '15:00', 'max' => '23:00'],
            ],
            'codes' => [
                'shift' => ['Shift dan jamnya', 'Shift Pagi (08:00–16:00)'],
                'tanggal' => ['Hari dan tanggal shift', 'Selasa, 29 Desember 2026'],
                'jam_mulai' => ['Jam shift mulai', '08:00'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
            ],
            'messages' => [
                'besok' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Besok Anda {shift}',
                    'body' => '{tanggal}. Absen masuk dibuka dari area kantor unit.',
                ],
            ],
        ],
        ReminderSettings::LOGSHEET => [
            'group' => 'Operator',
            'label' => 'Logsheet per jam',
            'description' => 'Operator yang sedang bertugas, selama jam itu belum diisi dan mesinnya beroperasi.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'late_after_minutes' => ['label' => 'Ditandai terlambat setelah', 'unit' => 'menit', 'default' => 30, 'min' => 5, 'max' => LogsheetController::LOCK_AFTER_MINUTES - 5],
                'closing_within_minutes' => ['label' => 'Peringatan sebelum jam terkunci', 'unit' => 'menit', 'default' => 30, 'min' => 5, 'max' => LogsheetController::LOCK_AFTER_MINUTES - 5],
            ],
            'codes' => [
                'jam' => ['Jam logsheet', '09:00'],
                'jumlah' => ['Jumlah lembar', '2'],
                'mesin' => ['Mesin yang belum diisi', 'MAK 1, MAK 2'],
                'batas' => ['Jam terkunci', '10:30'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
            ],
            'messages' => [
                'jam' => [
                    'label' => 'Waktunya mengisi',
                    'on' => 'semua',
                    'title' => 'Waktunya isi logsheet jam {jam}',
                    'body' => '{jumlah} lembar belum diisi ({mesin}). Isi sebelum pukul {batas} WITA, setelah itu jam tersebut terkunci.',
                ],
                'terkunci' => [
                    'label' => 'Segera terkunci',
                    'on' => 'semua',
                    'title' => 'Logsheet jam {jam} segera terkunci pukul {batas}',
                    'body' => '{jumlah} lembar jam {jam} belum diisi ({mesin}). Isi logsheet-nya, atau perbarui status mesin (RSH / FO / MO / PO / MB) bila mesin tidak beroperasi, sebelum pukul {batas} WITA.',
                ],
            ],
        ],
        ReminderSettings::MUTASI => [
            'group' => 'Operator',
            'label' => 'Serah terima Lembar Mutasi',
            'description' => 'Operator di shift itu, sampai Lembar Mutasi diserahkan.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_end_minutes' => ['label' => 'Mulai sebelum shift selesai', 'unit' => 'menit', 'default' => 60, 'min' => 10, 'max' => 240],
                'hours_after_end' => ['label' => 'Berhenti setelah shift selesai', 'unit' => 'jam', 'default' => 2, 'min' => 1, 'max' => 6],
            ],
            'codes' => [
                'shift' => ['Shift', 'Pagi'],
                'jam_selesai' => ['Jam shift selesai', '16:00'],
                'mewakili' => ['Keterangan bila bukan Leader Shift', 'Anda bukan Leader Shift: serah terima tercatat mewakili Leader Shift Regu A.'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
            ],
            'messages' => [
                'siap' => [
                    'label' => 'Sebelum shift selesai',
                    'on' => 'semua',
                    'title' => 'Siapkan serah terima Lembar Mutasi shift {shift}',
                    'body' => 'Shift Anda selesai pukul {jam_selesai} WITA. Isi Lembar Mutasi lalu tekan Serahkan sebelum pulang.[ {mewakili}]',
                ],
                'terlambat' => [
                    'label' => 'Setelah shift selesai',
                    'on' => 'semua',
                    'title' => 'Lembar Mutasi shift {shift} belum diserahkan',
                    'body' => 'Shift Anda selesai pukul {jam_selesai}. Segera isi dan serahkan Lembar Mutasi ke regu berikutnya.[ {mewakili}]',
                ],
            ],
        ],
        ReminderSettings::DIGEST => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'Ringkasan jadwal hari ini',
            'description' => 'Satu ringkasan per bidang dan unit, untuk akun yang mengisi bidang itu. Sekali sehari.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'bidang' => ['Bidang', 'Operasi'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'tanggal' => ['Tanggal', '29 Desember 2026'],
                'jumlah' => ['Jumlah kegiatan', '3'],
                'daftar' => ['Daftar kegiatan', 'FLM: Regu A · 5S5R: Budi, Andi'],
            ],
            'messages' => [
                'ringkasan' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Jadwal {bidang} hari ini · {unit}',
                    'body' => '{jumlah} kegiatan — {daftar}',
                    'limit' => 240,
                    'personal' => false,
                ],
            ],
        ],
        ReminderSettings::DUTY => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'Tugas terjadwal pegawai & regu',
            'description' => 'FLM, patrol, 5S5R, piket on call, dan lainnya; diulang sampai inputannya tersimpan. Daftar tugas di Beranda tetap tampil.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_shift_minutes' => ['label' => 'Mulai sebelum shift', 'unit' => 'menit', 'default' => 30, 'min' => 0, 'max' => 120],
                'repeat_minutes' => ['label' => 'Diulang setiap', 'unit' => 'menit', 'default' => 120, 'min' => 30, 'max' => 720],
                'until_time' => ['label' => 'Pegawai non-shift, sampai pukul', 'unit' => 'WITA', 'default' => '22:00', 'min' => '13:00', 'max' => '23:30'],
            ],
            'codes' => [
                'tugas' => ['Nama tugas', 'Jadwal FLM'],
                'bidang' => ['Bidang', 'Operasi'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'rincian' => ['Rincian tugas', 'FLM Mesin MAK 1'],
                'pelaksana' => ['Anda atau regunya', 'Regu A'],
                'leader_shift' => ['Nama Leader Shift', 'Andi Saputra'],
                'jumlah' => ['Jumlah tugas (panel)', '2'],
                'daftar' => ['Daftar tugas (panel)', 'Jadwal FLM (Regu A), Program 5S5R'],
            ],
            'messages' => [
                'mulai' => [
                    'label' => 'Notifikasi pertama',
                    'on' => 'push',
                    'title' => 'Hari ini {pelaksana} terjadwal: {tugas}',
                    'body' => '{bidang} · {unit} — {rincian}.[ Leader Shift: {leader_shift}.]',
                    'limit' => 240,
                ],
                'ulang' => [
                    'label' => 'Notifikasi ulangan',
                    'on' => 'push',
                    'title' => 'Pengingat: {tugas} belum diinput',
                    'body' => '{bidang} · {unit} — {rincian} belum dilakukan penginputan. Segera isi sekarang.',
                    'limit' => 240,
                ],
                'siaga' => [
                    'label' => 'Notifikasi siaga (on call)',
                    'on' => 'push',
                    'title' => 'Hari ini Anda terjadwal: {tugas}',
                    'body' => '{bidang} · {unit} — {rincian}.',
                ],
                'panel_satu' => [
                    'label' => 'Panel, satu tugas',
                    'on' => 'panel',
                    'title' => 'Jadwal hari ini belum diinput: {tugas}',
                    'body' => '{daftar} · {unit}. Pemberitahuan akan terus muncul hingga penginputan selesai.',
                ],
                'panel_banyak' => [
                    'label' => 'Panel, beberapa tugas',
                    'on' => 'panel',
                    'title' => '{jumlah} jadwal hari ini belum diinput',
                    'body' => '{daftar} · {unit}. Pemberitahuan akan terus muncul hingga penginputan selesai.',
                ],
            ],
        ],
        ReminderSettings::COORDINATOR => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'Jadwal bulanan belum dibuat',
            'description' => 'Koordinator yang jadwal bulan berjalannya masih kosong. Notifikasi sekali sehari.',
            'panel' => true,
            'push' => true,
            'fields' => [],
            'codes' => [
                'bidang' => ['Bidang', 'Operasi'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'periode' => ['Bulan jadwal', 'Desember 2026'],
                'jumlah' => ['Jumlah jadwal kosong', '3'],
                'daftar' => ['Daftar jadwal kosong', 'Jadwal FLM, Meeting Shift'],
                'rangkuman' => ['Kalimat jumlahnya (panel)', 'Anda masih memiliki 3 jadwal bulanan yang belum diinput'],
            ],
            'messages' => [
                'harian' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Jadwal {bidang} belum diinput · {unit}',
                    'body' => '{jumlah} jadwal {periode} belum diinput: {daftar}',
                    'limit' => 240,
                ],
                'panel' => [
                    'label' => 'Panel',
                    'on' => 'panel',
                    'title' => 'Jadwal {periode} Belum Diinput ({jumlah} jadwal)',
                    'body' => '{rangkuman} (a.l. {daftar}). Segera lengkapi penjadwalan Anda.',
                ],
                'panel_hp' => [
                    'label' => 'Panel satu baris di HP',
                    'on' => 'panel',
                    'title' => '{jumlah} jadwal {periode} belum diinput',
                ],
            ],
        ],
        ReminderSettings::FLM => [
            'group' => 'Jadwal & pekerjaan',
            'label' => 'FLM belum ditutup',
            'description' => 'Akun Pemeliharaan yang dapat menutup FLM. Sekali sehari per unit.',
            'panel' => false,
            'push' => true,
            'fields' => [
                'after_days' => ['label' => 'Setelah terbuka selama', 'unit' => 'hari', 'default' => 3, 'min' => 1, 'max' => 30],
                'from_time' => ['label' => 'Dikirim mulai pukul', 'unit' => 'WITA', 'default' => '07:00', 'min' => '05:00', 'max' => '20:00'],
            ],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'jumlah' => ['Jumlah FLM', '4'],
                'hari' => ['Umur FLM terlama', '7'],
                'daftar' => ['Daftar FLM', 'MAK 1 — Rembesan oli'],
            ],
            'messages' => [
                'terbuka' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => '{jumlah} FLM masih open · {unit}',
                    'body' => 'Terlama {hari} hari. {daftar}',
                    'personal' => false,
                ],
            ],
        ],
        ReminderSettings::REPORT => [
            'group' => 'Laporan & profil',
            'label' => 'Persiapan & pengajuan laporan akhir bulan',
            'description' => 'Khusus Koordinator bidang yang Laporan Project atau laporan non project-nya belum diajukan: 2 hari sebelum akhir bulan mengingatkan review data inputan & persiapan laporan, lalu pada akhir bulan hingga awal bulan berikutnya mengingatkan pengajuan laporan. Sekali sehari.',
            'panel' => true,
            'push' => true,
            'fields' => [
                'before_end_days' => ['label' => 'Review & siapkan sebelum tanggal terakhir', 'unit' => 'hari', 'default' => 2, 'min' => 0, 'max' => 10],
                'grace_days' => ['label' => 'Berlanjut di bulan berikutnya selama', 'unit' => 'hari', 'default' => 5, 'min' => 0, 'max' => 10],
            ],
            'codes' => [
                'laporan' => ['Nama laporan', 'Laporan Project Operasi'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'periode' => ['Bulan laporan', 'Desember 2026'],
                'status' => ['Status laporan', 'sudah disimpan, belum diajukan'],
                'jumlah' => ['Jumlah laporan (panel)', '2'],
            ],
            'messages' => [
                'siapkan' => [
                    'label' => 'Notifikasi persiapan & review (sebelum akhir bulan)',
                    'on' => 'push',
                    'title' => 'Siapkan & review {laporan} · {unit}',
                    'body' => 'Menjelang akhir bulan {periode} ({status}). Review ulang seluruh data inputan bidang Anda dan siapkan dokumen laporan sebelum diajukan.',
                ],
                'ajukan' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => '{laporan} belum diajukan · {unit}',
                    'body' => 'Laporan {periode} {status}. Buka laporan, simpan dokumennya, lalu tekan Ajukan.',
                ],
                'panel_siapkan' => [
                    'label' => 'Panel persiapan & review (sebelum akhir bulan)',
                    'on' => 'panel',
                    'title' => 'Review data inputan & siapkan laporan {periode}',
                    'body' => 'Menjelang akhir bulan, review ulang seluruh data inputan bidang Anda dan siapkan dokumen laporan sebelum diajukan pada akhir bulan.',
                ],
                'panel_akhir' => [
                    'label' => 'Panel di hari terakhir',
                    'on' => 'panel',
                    'title' => 'Hari terakhir bulan ini: ajukan laporan {periode}',
                    'body' => 'Buka laporan, simpan dokumennya, lalu tekan Ajukan.',
                ],
                'panel' => [
                    'label' => 'Panel di hari lainnya',
                    'on' => 'panel',
                    'title' => 'Laporan {periode} belum diajukan',
                    'body' => 'Buka laporan, simpan dokumennya, lalu tekan Ajukan.',
                ],
                'panel_hp_siapkan' => [
                    'label' => 'Panel satu baris di HP (persiapan & review)',
                    'on' => 'panel',
                    'title' => 'Siapkan & review {jumlah} laporan {periode}',
                ],
                'panel_hp' => [
                    'label' => 'Panel satu baris di HP',
                    'on' => 'panel',
                    'title' => 'Ajukan {jumlah} laporan {periode}',
                ],
            ],
        ],
        ReminderSettings::PROFILE => [
            'group' => 'Laporan & profil',
            'label' => 'Kelengkapan profil',
            'description' => 'Pegawai yang data profilnya belum lengkap, kecuali Team Leader dan Manager UL.',
            'panel' => true,
            'push' => false,
            'fields' => [],
            'codes' => [
                'terisi' => ['Jumlah data terisi', '9'],
                'total' => ['Jumlah semua data', '12'],
                'jumlah' => ['Jumlah yang belum diisi', '3'],
                'daftar' => ['Data yang belum diisi', 'No. HP, Alamat, Email'],
            ],
            'messages' => [
                'panel' => [
                    'label' => 'Panel',
                    'on' => 'panel',
                    'title' => 'Wajib: lengkapi profil Anda ({terisi} dari {total} data terisi)',
                    'body' => 'Belum diisi: {daftar}. Pemberitahuan ini hilang setelah semua data terisi.',
                ],
                'panel_hp' => [
                    'label' => 'Panel satu baris di HP',
                    'on' => 'panel',
                    'title' => 'Lengkapi profil Anda: {jumlah} data belum diisi',
                ],
            ],
        ],
    ];

    /** @var array<string, Entry> */
    private const EVENTS = [
        self::ABNORMAL => [
            'group' => 'Kejadian di unit',
            'label' => 'Kondisi abnormal',
            'description' => 'Akun yang melihat data Operasi di unit itu, saat kondisi abnormal baru dicatat.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'uraian' => ['Uraian kondisi', 'Suhu gas buang tinggi'],
                'tanggal' => ['Tanggal', '29 Des 2026'],
                'durasi' => ['Lama kejadian (jam)', '2'],
                'oleh' => ['Nama yang menyimpan', 'Andi Saputra'],
            ],
            'messages' => [
                'baru' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Kondisi abnormal · {unit}',
                    'body' => '{uraian}[ — {tanggal}][ ({durasi} jam)]',
                    'limit' => 220,
                    'personal' => false,
                ],
            ],
        ],
        self::DISTURBANCE => [
            'group' => 'Kejadian di unit',
            'label' => 'Gangguan mesin',
            'description' => 'Akun yang melihat data Operasi dan Pemeliharaan di unit itu, saat gangguan baru dicatat.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'uraian' => ['Uraian kondisi', 'Suhu gas buang tinggi'],
                'tanggal' => ['Tanggal', '29 Des 2026'],
                'durasi' => ['Lama kejadian (jam)', '2'],
                'oleh' => ['Nama yang menyimpan', 'Andi Saputra'],
            ],
            'messages' => [
                'baru' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Gangguan mesin · {unit}',
                    'body' => '{uraian}[ — {tanggal}][ ({durasi} jam)]',
                    'limit' => 220,
                    'personal' => false,
                ],
            ],
        ],
        self::UNSAFE => [
            'group' => 'Kejadian di unit',
            'label' => 'Unsafe action / condition',
            'description' => 'Akun yang melihat data K3 di unit itu saat temuan baru dicatat, dan pelapornya saat temuan ditutup.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'jenis' => ['Unsafe Action atau Unsafe Condition', 'Unsafe Condition'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'temuan' => ['Temuan', 'Kabel terkelupas'],
                'lokasi' => ['Lokasi', 'Ruang mesin'],
                'oleh' => ['Nama yang menyimpan', 'Andi Saputra'],
            ],
            'messages' => [
                'baru' => [
                    'label' => 'Temuan baru',
                    'on' => 'push',
                    'title' => '{jenis} baru · {unit}',
                    'body' => '{temuan}[ — {lokasi}]',
                    'limit' => 220,
                    'personal' => false,
                ],
                'ditutup' => [
                    'label' => 'Temuan ditutup (ke pelapor)',
                    'on' => 'push',
                    'title' => 'Temuan Anda sudah ditutup',
                    'body' => '{temuan} — ditutup oleh {oleh}.',
                ],
            ],
        ],
        self::ACCIDENT => [
            'group' => 'Kejadian di unit',
            'label' => 'Kecelakaan kerja',
            'description' => 'Akun yang melihat data K3 di unit itu, saat kecelakaan baru dilaporkan.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'jenis' => ['Jenis kecelakaan', 'Kerja'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'tanggal' => ['Tanggal kejadian', '29 Des 2026'],
                'lokasi' => ['Lokasi', 'Ruang mesin'],
                'korban' => ['Jumlah korban', '1 luka ringan'],
                'oleh' => ['Nama yang menyimpan', 'Andi Saputra'],
            ],
            'messages' => [
                'baru' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Kecelakaan {jenis} · {unit}',
                    'body' => '{tanggal}[ di {lokasi}][ — {korban}]',
                    'limit' => 220,
                    'personal' => false,
                ],
            ],
        ],
        self::WORK_ORDER => [
            'group' => 'Pekerjaan',
            'label' => 'Work Order',
            'description' => 'Akun Pemeliharaan di unit itu, saat Work Order baru masuk atau berubah status.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'rincian' => ['Yang baru dan yang berubah', '1 Work Order baru: 0012'],
                'oleh' => ['Nama yang menyimpan', 'Andi Saputra'],
            ],
            'messages' => [
                'berubah' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Work Order diperbarui · {unit}',
                    'body' => '{rincian}. Oleh {oleh}.',
                    'personal' => false,
                ],
            ],
        ],
        self::SERVICE_REQUEST => [
            'group' => 'Pekerjaan',
            'label' => 'Service Request',
            'description' => 'Akun Pemeliharaan di unit itu, saat Service Request baru masuk atau berubah status.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'rincian' => ['Yang baru dan yang berubah', '1 Service Request baru: 0012'],
                'oleh' => ['Nama yang menyimpan', 'Andi Saputra'],
            ],
            'messages' => [
                'berubah' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Service Request diperbarui · {unit}',
                    'body' => '{rincian}. Oleh {oleh}.',
                    'personal' => false,
                ],
            ],
        ],
        self::ATTENDANCE_REQUEST => [
            'group' => 'Absensi, lembur & serah terima',
            'label' => 'Pengajuan absensi',
            'description' => 'Pengganti, penyetuju, dan pegawai yang mengajukan izin, sakit, cuti, atau tukar shift.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'pegawai' => ['Nama pegawai', 'Budi Santoso'],
                'ringkasan' => ['Ringkasan pengajuan', 'Sakit 12–14 Agu 2026: demam'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'perihal' => ['Perihal pengajuan', 'Pengajuan sakit'],
                'jenis' => ['Jenis pengajuan', 'Sakit'],
                'status' => ['Keputusan', 'Disetujui'],
                'catatan' => ['Catatan keputusan', 'Segera pulih'],
                'pengganti' => ['Nama pengganti', 'Andi Saputra'],
                'jawaban' => ['Jawaban pengganti', 'bersedia'],
                'lanjutan' => ['Langkah berikutnya', 'Menunggu persetujuan atasan.'],
            ],
            'messages' => [
                'pengganti' => [
                    'label' => 'Ke pengganti: permintaan tukar shift',
                    'on' => 'push',
                    'title' => 'Permintaan tukar shift dari {pegawai}',
                    'body' => '{ringkasan} — mohon konfirmasi bersedia menggantikan.',
                    'limit' => 220,
                ],
                'persetujuan' => [
                    'label' => 'Ke penyetuju',
                    'on' => 'push',
                    'title' => '{perihal} · {pegawai}',
                    'body' => '{ringkasan}',
                    'limit' => 220,
                    'personal' => false,
                ],
                'jawaban' => [
                    'label' => 'Ke pegawai: jawaban pengganti',
                    'on' => 'push',
                    'title' => '{pengganti} {jawaban} menggantikan shift Anda',
                    'body' => '[{lanjutan} ]{ringkasan}[ — {catatan}]',
                    'limit' => 220,
                ],
                'keputusan' => [
                    'label' => 'Ke pegawai: keputusan',
                    'on' => 'push',
                    'title' => 'Pengajuan {jenis} {status}',
                    'body' => '{ringkasan}[ — {catatan}]',
                    'limit' => 220,
                ],
                'keputusan_pengganti' => [
                    'label' => 'Ke pengganti: keputusan',
                    'on' => 'push',
                    'title' => 'Tukar shift {pegawai} {status}',
                    'body' => '{ringkasan}[ — {catatan}]',
                    'limit' => 220,
                ],
            ],
        ],
        self::OVERTIME => [
            'group' => 'Absensi, lembur & serah terima',
            'label' => 'Form lembur',
            'description' => 'Penandatangan berikutnya, pembuat form, dan pegawai yang lembur.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'dokumen' => ['Form atau hasil lembur', 'Form lembur'],
                'tindakan' => ['Yang diminta', 'persetujuan Anda'],
                'ringkasan' => ['Nomor, nama, dan waktu lembur', 'SPKL 001 · Budi Santoso · 29 Des 2026 16.00–20.00'],
                'alasan' => ['Alasan ditolak', 'Jam lembur tidak sesuai'],
            ],
            'messages' => [
                'tanda_tangan' => [
                    'label' => 'Ke penandatangan',
                    'on' => 'push',
                    'title' => '{dokumen} menunggu {tindakan}',
                    'body' => '{ringkasan}',
                    'limit' => 220,
                ],
                'isi_hasil' => [
                    'label' => 'Hasil perlu diisi',
                    'on' => 'push',
                    'title' => 'Isi hasil pekerjaan lembur',
                    'body' => '{ringkasan}',
                    'limit' => 220,
                    'personal' => false,
                ],
                'selesai' => [
                    'label' => 'Selesai ditandatangani',
                    'on' => 'push',
                    'title' => 'Form lembur selesai ditandatangani',
                    'body' => '{ringkasan}',
                    'limit' => 220,
                    'personal' => false,
                ],
                'ditolak' => [
                    'label' => 'Ditolak',
                    'on' => 'push',
                    'title' => 'Form lembur ditolak',
                    'body' => '{ringkasan} — {alasan}',
                    'limit' => 220,
                    'personal' => false,
                ],
            ],
        ],
        self::HANDOVER => [
            'group' => 'Absensi, lembur & serah terima',
            'label' => 'Serah terima Lembar Mutasi',
            'description' => 'Regu penerima dan Project Leader saat diserahkan, regu penyerah saat diterima.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'tanggal' => ['Tanggal lembar', '29 Des 2026'],
                'shift' => ['Shift', 'Pagi'],
                'oleh' => ['Regu dan namanya', 'Regu A (Budi Santoso)'],
            ],
            'messages' => [
                'diserahkan' => [
                    'label' => 'Menunggu diterima',
                    'on' => 'push',
                    'title' => 'Serah terima mutasi menunggu penerimaan · {unit}',
                    'body' => 'Lembar Mutasi {tanggal} Shift {shift} diserahkan oleh {oleh} — klik untuk menerima tugas.',
                    'limit' => 220,
                    'personal' => false,
                ],
                'diterima' => [
                    'label' => 'Sudah diterima',
                    'on' => 'push',
                    'title' => 'Lembar mutasi telah diterima · {unit}',
                    'body' => 'Lembar Mutasi {tanggal} Shift {shift} telah diterima oleh {oleh}.',
                    'limit' => 220,
                    'personal' => false,
                ],
            ],
        ],
        self::REPORT_WORKFLOW => [
            'group' => 'Laporan & jadwal',
            'label' => 'Persetujuan laporan',
            'description' => 'Penandatangan berikutnya, dan yang mengajukan laporan setiap kali statusnya berubah.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'laporan' => ['Nama laporan, unit, dan bulannya', 'Laporan Project Operasi PLTD Poasia · Desember 2026'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'tindakan' => ['Yang diminta', 'persetujuan Anda'],
                'hasil' => ['Hasilnya', 'sudah disetujui Project Leader'],
                'alasan' => ['Alasan ditolak', 'Data BBM belum lengkap'],
                'oleh' => ['Nama yang memproses', 'Andi Saputra'],
            ],
            'messages' => [
                'giliran' => [
                    'label' => 'Ke penandatangan berikutnya',
                    'on' => 'push',
                    'title' => 'Laporan menunggu {tindakan}',
                    'body' => '{laporan} — dari {oleh}.',
                ],
                'hasil' => [
                    'label' => 'Ke pengaju: diproses',
                    'on' => 'push',
                    'title' => 'Laporan Anda {hasil}',
                    'body' => '{laporan} — oleh {oleh}.',
                    'limit' => 240,
                ],
                'ditolak' => [
                    'label' => 'Ke pengaju: ditolak',
                    'on' => 'push',
                    'title' => 'Laporan Anda ditolak',
                    'body' => '{laporan} — oleh {oleh}[: {alasan}]',
                    'limit' => 240,
                ],
            ],
        ],
        self::NEW_SCHEDULE => [
            'group' => 'Laporan & jadwal',
            'label' => 'Jadwal hari ini diubah',
            'description' => 'Pegawai atau regu yang baru dijadwalkan untuk hari ini.',
            'panel' => false,
            'push' => true,
            'fields' => [],
            'codes' => [
                'regu' => ['Regunya, bila untuk regu', 'Regu A'],
                'tugas' => ['Nama tugas', 'Jadwal FLM'],
                'bidang' => ['Bidang', 'Operasi'],
                'unit' => ['Nama unit', 'PLTD Poasia'],
                'rincian' => ['Rincian tugas', 'FLM Mesin MAK 1'],
                'leader_shift' => ['Nama Leader Shift', 'Andi Saputra'],
                'oleh' => ['Nama yang mengatur', 'Budi Santoso'],
            ],
            'messages' => [
                'baru' => [
                    'label' => 'Notifikasi',
                    'on' => 'push',
                    'title' => 'Jadwal baru[ {regu}] hari ini: {tugas}',
                    'body' => '{bidang} · {unit} — {rincian}.[ Leader Shift: {leader_shift}.] Diatur oleh {oleh}.',
                    'limit' => 220,
                ],
            ],
        ],
    ];

    /**
     * @return array<string, Entry>
     */
    public static function reminders(): array
    {
        return self::REMINDERS;
    }

    /**
     * @return array<string, Entry>
     */
    public static function events(): array
    {
        return self::EVENTS;
    }

    /**
     * @return array<string, Entry>
     */
    public static function all(): array
    {
        return self::REMINDERS + self::EVENTS;
    }

    /**
     * @return Message
     */
    public static function message(string $notification, string $message): array
    {
        return self::all()[$notification]['messages'][$message];
    }

    /**
     * What may stand between braces in the texts of a notification.
     *
     * @return array<string, array{0: string, 1: string}> code => [meaning, example]
     */
    public static function codes(string $notification): array
    {
        return self::NAME_CODE + (self::all()[$notification]['codes'] ?? []);
    }
}
