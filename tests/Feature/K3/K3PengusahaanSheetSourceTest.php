<?php

namespace Tests\Feature\K3;

use App\Enums\EmployeePosition;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\EquipmentCertificate;
use App\Models\FireExtinguisher;
use App\Models\K3ActivityPlan;
use App\Models\K3ActivityType;
use App\Models\K3CctvList;
use App\Models\K3FireAlarmInspection;
use App\Models\K3PengusahaanAparApab;
use App\Models\K3PengusahaanBukuTamu;
use App\Models\K3PengusahaanFireAlarm;
use App\Models\K3PengusahaanJamKerja;
use App\Models\K3PengusahaanJamKerjaBulanan;
use App\Models\K3PengusahaanKecelakaanInstalasi;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\K3\K3DocumentBuilder;
use App\Services\K3\K3DocumentGridBuilder;
use App\Services\K3\K3PengusahaanReport;
use App\Services\Reports\UlReportScope;
use App\Support\PdfText;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * A lembar of the Laporan K3 & KAM whose Akses 2 menu has not been saved for the
 * month prints what that menu draws on, and says so (user, 2026-12-28).
 */
class K3PengusahaanSheetSourceTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji']);
        $this->unit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Uji', 'is_active' => true]);
        $this->sibling = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Uji Containerized', 'is_active' => true]);
    }

    public function test_the_time_frame_of_input_k3_prints_for_a_month_not_saved_yet(): void
    {
        // The units of a UL share their activities: one row, the days of both.
        foreach ([[$this->unit, ['2' => '1', '9' => '1'], ['2' => '1']], [$this->sibling, ['9' => '1', '16' => '1', '20' => ''], []]] as [$unit, $plan, $real]) {
            $type = K3ActivityType::factory()->create(['unit_id' => $unit->id, 'code' => 'KG-01', 'name' => 'Inspeksi P3K', 'sort_order' => 1]);
            K3ActivityPlan::query()->create(['unit_id' => $unit->id, 'k3_activity_type_id' => $type->id, 'year' => 2026, 'month' => 8, 'pic' => 'Petugas K3', 'plan_days' => $plan, 'real_days' => $real]);
        }

        $sheet = $this->sheet('time-frame');

        $this->assertSame('Terisi', $sheet['status']);
        $this->assertNull($sheet['source']);
        $this->assertCount(2, $sheet['rows']);
        $this->assertSame(['1', 'Inspeksi P3K', 'Petugas K3'], array_column(array_slice($sheet['rows'][0], 0, 3), 't'));
        $this->assertSame([3, 1], array_map(fn (array $row): int => count(array_filter($row, fn (array $cell): bool => $cell['t'] === '✓')), $sheet['rows']));
        $this->assertDatabaseCount('k3_pengusahaan_time_frames', 0);
    }

    public function test_the_last_saved_month_prints_with_its_own_period(): void
    {
        foreach ([3 => 'Lama', 6 => 'Terakhir', 9 => 'Nanti'] as $month => $location) {
            K3PengusahaanFireAlarm::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => $month])
                ->items()->create(['no_urut' => 1, 'lokasi' => $location, 'tanggal_periksa' => "2026-0{$month}-10", 'kondisi' => 'Baik', 'sort_order' => 0]);
        }
        // Saved without rows: nothing to repeat.
        K3PengusahaanFireAlarm::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 7]);

        $sheet = $this->sheet('fire-alarm');

        $this->assertSame(['Terakhir'], array_map(fn (array $row): string => $row[1]['t'], $sheet['rows']));
        $this->assertSame('BULAN JUNI 2026', $sheet['period']);
        $this->assertSame('Data Juni 2026', $sheet['status']);
        $this->assertSame('Lembar Agustus 2026 belum disimpan di menu input. Yang tercetak adalah data terakhir, Juni 2026.', $sheet['source']);
    }

    public function test_a_saved_month_prints_as_saved_even_when_it_is_empty(): void
    {
        K3PengusahaanBukuTamu::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 7])
            ->items()->create(['no_urut' => 1, 'tanggal' => '2026-07-03', 'instansi' => 'Tamu Juli', 'sort_order' => 0]);
        K3PengusahaanBukuTamu::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8]);

        $sheet = $this->sheet('buku-tamu');

        $this->assertSame('Terisi', $sheet['status']);
        $this->assertNull($sheet['source']);
        $this->assertStringNotContainsString('Tamu Juli', json_encode($sheet['rows'], JSON_THROW_ON_ERROR));
    }

    public function test_an_accident_of_an_earlier_month_is_not_repeated(): void
    {
        K3PengusahaanKecelakaanInstalasi::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 7]);

        $sheet = $this->sheet('kecelakaan-instalasi');

        $this->assertFalse($sheet['filled']);
        $this->assertSame('Belum diisi', $sheet['status']);
    }

    public function test_a_list_never_filled_prints_its_master_without_results(): void
    {
        $this->assertFalse($this->sheet('apar-apab')['filled'], 'Without a master there is no list: the built-in tubes belong to one unit.');

        FireExtinguisher::factory()->create(['unit_id' => $this->unit->id, 'rfid' => 'RF-77', 'location' => 'Gudang', 'is_active' => true]);

        $sheet = $this->sheet('apar-apab');

        $this->assertSame('Belum diperiksa', $sheet['status']);
        $this->assertSame(['1', 'RF-77', 'Gudang', '-'], array_column(array_slice($sheet['rows'][0], 0, 4), 't'));
        // Nobody checked it: no "baik" or "ok" as the page fills in beforehand.
        $this->assertSame(['-', '-', '-', '-'], array_column(array_slice($sheet['rows'][0], 7, 4), 't'));
        $this->assertSame('23 SEPTEMBER 2019', $sheet['document']['Tanggal']);
        $this->assertDatabaseCount((new K3PengusahaanAparApab)->getTable(), 0);
    }

    public function test_the_certificates_of_input_k3_fill_the_three_certificate_sheets(): void
    {
        EquipmentCertificate::factory()->create(['unit_id' => $this->unit->id, 'jenis' => 'Overhead Crane', 'uji_terakhir_tanggal' => '2025-06-15', 'uji_ulang_tanggal' => '2027-06-15']);

        $this->assertSame('Terisi', $this->sheet('certificate')['status']);
        foreach (['certificate', 'metode-pengujian', 'evaluasi-pengujian'] as $key) {
            $this->assertStringContainsString('Overhead Crane', json_encode($this->sheet($key)['rows'], JSON_THROW_ON_ERROR), $key);
        }
        $this->assertStringNotContainsString('Memenuhi', json_encode($this->sheet('metode-pengujian')['rows'], JSON_THROW_ON_ERROR));
        $this->assertStringContainsString('Lembar tahun 2026', $this->sheet('evaluasi-pengujian')['source']);
    }

    public function test_the_working_hours_come_from_the_schedule_and_the_attendance(): void
    {
        $this->seed(AttendanceCodeSeeder::class);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'regu' => null, 'position' => EmployeePosition::TeamLeaderK3->value]);
        $office = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'regu' => null, 'position' => 'Office K3']);
        $shift = Employee::factory()->create(['unit_id' => $this->sibling->id, 'is_active' => true, 'regu' => 'A', 'position' => 'Operator']);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => false, 'regu' => 'A', 'position' => 'Operator']);
        $this->schedule($office, [...array_fill(1, 18, 'P'), 19 => 'C', 20 => 'SKT', 21 => 'OFF']);
        $this->schedule($shift, [...array_fill(1, 10, 'S'), ...array_fill(11, 10, 'M'), 21 => 'OFF']);
        // Datang 08:00, pulang 17:00: nine hours for this group instead of the shift's eight.
        EmployeePresence::factory()->create(['employee_id' => $shift->id, 'unit_id' => $this->sibling->id, 'work_date' => '2026-08-03', 'check_in_at' => '2026-08-03 08:00:00', 'check_out_at' => '2026-08-03 17:00:00']);

        $sheet = $this->sheet('jam-kerja');
        $rows = collect($sheet['rows'])->keyBy(fn (array $row): string => $row[0]['t']);

        $this->assertSame(['1', '0', '1', '1', '3'], array_column(array_slice($rows['Jumlah karyawan'], 1, 5), 't'));
        // August 2026: 21 weekdays for the Team Leader, 20 planned days for the others.
        $this->assertSame(['21', '0', '20', '20'], array_column(array_slice($rows['Hari kerja'], 1, 4), 't'));
        $this->assertSame(['8', '0', '8', '9'], array_column(array_slice($rows['Jam kerja'], 1, 4), 't'));
        $this->assertSame(['1 orang', '1 hari', '8'], array_column(array_slice($rows['Cuti'], 1, 3), 't'));
        $this->assertSame(['1 orang', '1 hari', '8'], array_column(array_slice($rows['Sakit'], 1, 3), 't'));
        // 168 + 160 + 180 - 16.
        $this->assertSame('492', $rows['Jumlah jam kerja orang + lembur – absensi (C + D – E)'][1]['t']);
        $this->assertStringContainsString('Jadwal Shift', $sheet['source']);
        $this->assertSame('15 Okt 2014', $sheet['document']['Tgl. Berlaku']);

        // The monthly recap follows the same numbers; the total before this month is unknown.
        $recap = collect($this->sheet('jam-kerja-bulanan')['rows'])->keyBy(fn (array $row): string => $row[1]['t']);
        $this->assertSame('3', $recap['Jumlah Karyawan'][2]['t']);
        $this->assertSame('492', $recap['Jam Kerja Realisasi Karyawan'][2]['t']);
        $this->assertSame('-', $recap['Jam Kerja Komulatif Bulan Lalu'][2]['t']);
        $this->assertSame('-', $recap['Jam Kerja Komulatif s/d Bulan ini'][2]['t']);
    }

    public function test_the_monthly_recap_follows_the_saved_working_hours_and_the_month_before(): void
    {
        K3PengusahaanJamKerja::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'total_jam_kerja_orang' => 700, 'total_lembur' => 40, 'total_absensi_jam' => 16]);
        K3PengusahaanJamKerjaBulanan::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 7, 'jam_kerja_komulatif_bulan_ini' => 5000]);

        $sheet = $this->sheet('jam-kerja-bulanan');
        $rows = collect($sheet['rows'])->keyBy(fn (array $row): string => $row[1]['t']);

        $this->assertSame('5.000', $rows['Jam Kerja Komulatif Bulan Lalu'][2]['t']);
        $this->assertSame('724', $rows['Jam Kerja Realisasi Karyawan'][2]['t']);
        $this->assertSame('5.724', $rows['Jam Kerja Komulatif s/d Bulan ini'][2]['t']);
        $this->assertStringContainsString('Dihitung dari Laporan Hari Kerja', $sheet['source']);
    }

    public function test_the_report_excel_and_daftar_isi_name_where_the_rows_come_from(): void
    {
        K3PengusahaanFireAlarm::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 6])
            ->items()->create(['no_urut' => 1, 'lokasi' => 'Ruang Uji', 'kondisi' => 'Baik', 'sort_order' => 0]);
        $writes = 0;
        DB::listen(function ($query) use (&$writes): void {
            $writes += (int) preg_match('/^\s*(insert|update|delete)/i', $query->sql);
        });

        $data = UlReportScope::run($this->unit, fn (): array => app(K3DocumentBuilder::class)->buildPengusahaan($this->unit, 8, 2026));
        $html = app(K3DocumentBuilder::class)->pengusahaanBodyHtml($data);
        $grid = json_encode(app(K3DocumentGridBuilder::class)->buildPengusahaan($data), JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('>Data Juni 2026</td>', $html);
        foreach ([$html, $grid] as $output) {
            $this->assertStringContainsString('Yang tercetak adalah data terakhir, Juni 2026.', $output);
        }
        $this->assertSame(0, $writes);
    }

    public function test_buku_tamu_prints_default_template_when_unsaved_and_saved_rows_across_ul(): void
    {
        $unsaved = $this->sheet('buku-tamu');

        $this->assertTrue($unsaved['filled']);
        $this->assertSame('Belum diperiksa', $unsaved['status']);
        $this->assertSame('SMT-FM-AK3-06.04', $unsaved['document']['No. Dokumen']);
        $this->assertCount(3, $unsaved['rows']);
        $this->assertSame(['-', '-', '-', '-', '-'], array_column(array_slice($unsaved['rows'][0], 2, 5), 't'));
        $this->assertStringNotContainsString('JUMLAH', json_encode($unsaved['rows'], JSON_THROW_ON_ERROR));

        $saved = K3PengusahaanBukuTamu::factory()->create(['unit_id' => $this->sibling->id, 'year' => 2026, 'month' => 8]);
        $saved->items()->create([
            'no_urut' => 1,
            'tanggal' => '2026-08-12',
            'jumlah_kehadiran_tamu' => 5,
            'tamu_pln' => 2,
            'instansi' => 1,
            'kontraktor' => 2,
            'lainnya' => 0,
            'keterangan' => 'Kunjungan Tim UL',
            'sort_order' => 0,
        ]);

        $filled = $this->sheet('buku-tamu');

        $this->assertTrue($filled['filled']);
        $this->assertSame('Terisi', $filled['status']);
        $this->assertNull($filled['source']);
        $this->assertCount(2, $filled['rows']);
        $this->assertSame('Kunjungan Tim UL', $filled['rows'][0][7]['t']);
        $this->assertSame('JUMLAH', $filled['rows'][1][0]['t']);
        $this->assertSame('5', $filled['rows'][1][1]['t']);
    }

    public function test_cctv_styled_unicode_is_normalized_for_pdf_without_mutating_source(): void
    {
        $rawLocation = '𝗪𝗮𝗹𝗸𝘄𝗮𝘆 𝗠𝗲𝘀𝗶𝗻 1 / 𝐀𝐫𝐞𝐚 𝐁𝐁𝐌 2 / ＣＣＴＶ';
        $cctv = K3CctvList::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'tanggal' => '2026-08-07',
            'no_cctv' => '01',
            'titik_lokasi' => $rawLocation,
            'status' => 'ON',
            'keterangan' => '𝗢𝗞',
            'sort_order' => 0,
        ]);

        $sheet = $this->sheet('laporan-cctv');

        $this->assertSame('01 — Walkway Mesin 1 / Area BBM 2 / CCTV', $sheet['rows'][0][2]['t']);
        $this->assertSame('OK', $sheet['rows'][0][5]['t']);

        $sectionHtml = view('k3.laporan.partials.pengusahaan-section', [
            'section' => $sheet,
            'unit' => ['name' => 'PLTD Uji'],
            'period' => ['label' => 'Agustus 2026'],
        ])->render();
        $this->assertStringContainsString('01 — Walkway Mesin 1 / Area BBM 2 / CCTV', $sectionHtml);
        $this->assertStringNotContainsString('𝗪𝗮𝗹𝗸𝘄𝗮𝘆', $sectionHtml);

        $tableHtml = view('k3.input.partials.table', [
            'table' => [
                'meta' => [['Lokasi', $rawLocation]],
                'columns' => [['label' => 'Lokasi', 'align' => 'l', 'width' => 30]],
                'dense' => false,
                'rows' => [
                    ['kind' => 'group', 'cells' => ['𝗚𝗿𝗼𝘂𝗽 ＣＣＴＶ']],
                    ['kind' => 'row', 'cells' => [$rawLocation]],
                ],
            ],
        ])->render();
        $this->assertStringContainsString('Walkway Mesin 1 / Area BBM 2 / CCTV', $tableHtml);
        $this->assertStringContainsString('Group CCTV', $tableHtml);
        $this->assertStringNotContainsString('𝗪𝗮𝗹𝗸𝘄𝗮𝘆', $tableHtml);

        // Source database record must stay untouched.
        $this->assertSame($rawLocation, $cctv->fresh()->titik_lokasi);
    }

    public function test_laporan_project_k3_normalizes_styled_unicode_in_tables_and_photo_captions(): void
    {
        $rawCctv = '𝗪𝗮𝗹𝗸𝘄𝗮𝘆 𝗠𝗲𝘀𝗶𝗻 1';
        $rawAlarm = '𝗣𝗮𝗻𝗲𝗹 𝗙𝗶𝗿𝗲 𝗔𝗹𝗮𝗿𝗺 1';

        $cctv = K3CctvList::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'tanggal' => '2026-08-07',
            'no_cctv' => '03',
            'titik_lokasi' => $rawCctv,
            'status' => 'ON',
            'photo_path' => 'k3/cctv/test-03.jpg',
            'sort_order' => 0,
        ]);
        $alarm = K3FireAlarmInspection::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'tanggal_periksa' => '2026-08-07',
            'lokasi' => $rawAlarm,
            'kondisi' => 'Baik',
            'panel_indikator' => 'Normal',
            'photo_path' => 'k3/fire-alarm/test-1.jpg',
            'sort_order' => 0,
        ]);

        $this->assertSame('Walkway Mesin 1 ✓ — – ° ² ³ <b>OK</b>', PdfText::normalize('𝗪𝗮𝗹𝗸𝘄𝗮𝘆 𝗠𝗲𝘀𝗶𝗻 1 ✓ — – ° ² ³ <b>OK</b>'));
        $this->assertSame('Plain ASCII', PdfText::normalize('Plain ASCII'));

        $builder = app(K3DocumentBuilder::class);
        $html = $builder->bodyHtml($builder->build($this->unit, 8, 2026));

        $this->assertStringContainsString('Walkway Mesin 1', $html);
        $this->assertStringContainsString('Panel Fire Alarm 1', $html);
        $this->assertStringNotContainsString('𝗪𝗮𝗹𝗸𝘄𝗮𝘆', $html);
        $this->assertStringNotContainsString('𝗣𝗮𝗻𝗲𝗹', $html);

        // Source DB records must remain untouched.
        $this->assertSame($rawCctv, $cctv->fresh()->titik_lokasi);
        $this->assertSame($rawAlarm, $alarm->fresh()->lokasi);
    }

    /** @param  array<int, string>  $codes  day => attendance code */
    private function schedule(Employee $employee, array $codes): void
    {
        $schedule = WorkSchedule::factory()->create(['unit_id' => $employee->unit_id, 'year' => 2026, 'month' => 8]);
        $ids = AttendanceCode::query()->pluck('id', 'code');
        foreach (array_values($codes) as $index => $code) {
            WorkScheduleEntry::factory()->create([
                'work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'attendance_code_id' => $ids[$code], 'work_date' => sprintf('2026-08-%02d', $index + 1),
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function sheet(string $key): array
    {
        return UlReportScope::run($this->unit, fn (): array => app(K3PengusahaanReport::class)->sheet($key, $this->unit, 8, 2026));
    }
}
