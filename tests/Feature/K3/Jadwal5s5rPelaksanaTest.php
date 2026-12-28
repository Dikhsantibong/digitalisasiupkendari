<?php

namespace Tests\Feature\K3;

use App\Enums\EmployeePosition;
use App\Models\Employee;
use App\Models\HarJadwal5s5r;
use App\Models\HarProgram5s5rItem;
use App\Models\K3KegiatanRutin;
use App\Models\K3Program5s5rItem;
use App\Models\LogistikJadwalRow;
use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiProgram5s5rItem;
use App\Models\PdmJadwal5s5r;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\K3\K3DocumentBuilder;
use App\Services\K3\K3ReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan K3, point "Jadwal Program 5S 5R K3L KIT" (user, 2026-12-28): the
 * pelaksana are split into Shift and Non Shift, with the target, rencana and
 * realisasi of their own division's schedule and input.
 */
class Jadwal5s5rPelaksanaTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    /** @var array{unit_id: int, year: int, month: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true, 'name' => 'PLTD Uji']);
        $this->period = ['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8];
    }

    public function test_the_pelaksana_are_split_into_shift_and_non_shift(): void
    {
        $budi = $this->employee('Budi Regu A', 'Operator', 'operasi', 'A');
        $this->employee('Hasan Harmes', 'Harmes', 'pemeliharaan');
        $this->employee('Kiki K3', EmployeePosition::KoordinatorK3->value, 'k3');
        $this->employee('Tuti TL K3', EmployeePosition::TeamLeaderK3->value, 'k3');
        $this->employee('Pia PdM', EmployeePosition::PicPdm->value, 'pdm');
        $this->employee('Lina Logistik', EmployeePosition::KoordinatorLogistik->value, 'logistik');
        $this->employee('Proyek Leader', EmployeePosition::ProjectLeader->value, null);

        Operasi5s5rJadwal::query()->create([...$this->period, 'employee_id' => $budi->id, 'shift' => 'A', 'pelaksana' => $budi->name, 'rencana' => [3, 11], 'realisasi' => [], 'target' => 2, 'sort_order' => 0]);
        Operasi5s5rJadwal::query()->create([...$this->period, 'shift' => null, 'pelaksana' => 'Petugas Kebersihan', 'rencana' => [5], 'realisasi' => [5], 'target' => 1, 'sort_order' => 1]);
        HarJadwal5s5r::query()->create([...$this->period, 'uraian' => 'Pelaksanaan 5S 5R Pemeliharaan', 'target' => 5, 'rencana' => ['4' => 1, '11' => 1], 'realisasi' => ['4' => 1], 'sort_order' => 0]);
        K3KegiatanRutin::query()->create([...$this->period, 'grup' => 'harian', 'no_urut' => 1, 'kegiatan' => '5S 5R', 'target' => 20, 'jadwal' => [1], 'sort_order' => 0]);
        PdmJadwal5s5r::query()->create([...$this->period, 'no_urut' => 1, 'uraian' => 'OFFICER PdM & Matlev', 'rencana' => [7, 14], 'realisasi' => [7], 'target' => 4, 'sort_order' => 0]);
        LogistikJadwalRow::query()->create([...$this->period, 'jadwal' => '5s5r', 'nama' => 'OFFICER LOGISTIK & GUDANG', 'days' => ['3' => 'D', '4' => 'R', '5' => 'R'], 'sort_order' => 0]);

        // The field inputs: Operasi on day 3 (planned) with two shifts, Pemeliharaan on day 11, K3 on day 2.
        $this->input(OperasiProgram5s5rItem::class, 3, 'Pagi');
        $this->input(OperasiProgram5s5rItem::class, 3, 'Sore');
        $this->input(HarProgram5s5rItem::class, 11, 'Pagi');
        $this->input(K3Program5s5rItem::class, 2, 'Pagi');

        $report = app(K3ReportBuilder::class)->monthly($this->unit, 8, 2026);

        $this->assertSame(['Shift', 'Non Shift'], array_column($report['jadwal_5s5r'], 'label'));
        // Realisasi follows the input: it is no longer the stored 0.
        $this->assertSame([['Budi Regu A', 'Shift A', 2, 2, 1]], $this->lines($report, 0));
        $this->assertSame([
            ['Petugas Kebersihan', 'Operasi', 1, 1, 1],
            ['Hasan Harmes', 'Pemeliharaan', 5, 2, 2],
            ['Kiki K3', 'K3 & Keamanan', 20, 20, 2],
            ['Pia PdM', 'PdM', 4, 2, 1],
            ['Lina Logistik', 'Logistik & Gudang', 3, 3, 1],
        ], $this->lines($report, 1));

        // Table B plans once a day: two shifts of one day are one day done, as in the Laporan Operasi.
        $operasi = collect($report['program_5s5r'])->firstWhere('key', 'operasi');
        $this->assertSame([31, 1], [$operasi['rows'][0]['rencana'], $operasi['rows'][0]['realisasi']]);

        $html = app(K3DocumentBuilder::class)->bodyHtml(app(K3DocumentBuilder::class)->build($this->unit, 8, 2026));
        $section = substr($html, (int) strpos($html, 'id="sec-5-17"'), 9000);
        $this->assertMatchesRegularExpression('/>Shift \(1 pelaksana\)<.*Budi Regu A.*Shift A.*>Non Shift \(5 pelaksana\)<.*Hasan Harmes.*Pemeliharaan.*Lina Logistik/s', $section);
        $this->assertStringNotContainsString('Tuti TL K3', $section);
        $this->assertStringNotContainsString('Proyek Leader', $section);
    }

    public function test_a_chosen_person_or_typed_name_prints_instead_of_the_whole_division(): void
    {
        $hasan = $this->employee('Hasan Harmes', 'Harmes', 'pemeliharaan');
        $this->employee('Hendra Harlist', 'Harlist', 'pemeliharaan');
        $this->employee('Pia PdM', EmployeePosition::PicPdm->value, 'pdm');

        // Two rows of the same person: each day counts once, the higher target stays.
        foreach ([[3, ['4' => 1, '11' => 1]], [5, ['11' => 1, '18' => 1]]] as $i => [$target, $rencana]) {
            HarJadwal5s5r::query()->create([...$this->period, 'employee_id' => $hasan->id, 'uraian' => 'Bengkel '.$i, 'target' => $target, 'rencana' => $rencana, 'realisasi' => [], 'sort_order' => $i]);
        }
        PdmJadwal5s5r::query()->create([...$this->period, 'no_urut' => 1, 'uraian' => 'Tenaga Magang', 'rencana' => [7], 'realisasi' => [], 'target' => 1, 'sort_order' => 0]);

        $lines = $this->lines(app(K3ReportBuilder::class)->monthly($this->unit, 8, 2026), 1);

        $this->assertContains(['Hasan Harmes', 'Pemeliharaan', 5, 3, 0], $lines);
        $this->assertContains(['Tenaga Magang', 'PdM', 1, 1, 0], $lines);
        $this->assertNotContains('Hendra Harlist', array_column($lines, 0));
        $this->assertNotContains('Pia PdM', array_column($lines, 0));
    }

    public function test_a_month_without_schedules_lists_the_people_with_the_page_defaults(): void
    {
        $this->employee('Budi Regu B', 'Operator', 'operasi', 'B');
        $this->employee('Hasan Harmes', 'Harmes', 'pemeliharaan');

        $report = app(K3ReportBuilder::class)->monthly($this->unit, 8, 2026);

        $this->assertSame([['Budi Regu B', 'Shift B', 4, 0, 0]], $this->lines($report, 0));
        $this->assertContains(['Hasan Harmes', 'Pemeliharaan', 5, 0, 0], $this->lines($report, 1));
        // No PdM or K3 people and nothing scheduled or done: no row for them.
        $this->assertNotContains('PdM', array_column($this->lines($report, 1), 1));
        $this->assertNotContains('K3 & Keamanan', array_column($this->lines($report, 1), 1));
    }

    private function employee(string $name, string $position, ?string $division, ?string $regu = null): Employee
    {
        return Employee::factory()->forUnit($this->unit)->create(['name' => $name, 'position' => $position, 'division' => $division, 'regu' => $regu]);
    }

    /**
     * @param  class-string<OperasiProgram5s5rItem|HarProgram5s5rItem|K3Program5s5rItem>  $model
     */
    private function input(string $model, int $day, string $shift): void
    {
        $model::query()->create([...$this->period, 'day' => $day, 'shift' => $shift, 'tanggal' => "2026-08-{$day}", 'minggu' => 1, 'program' => 'ringkas', 'progres' => '76-100', 'kondisi_akhir' => 'Baik']);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<array{0: string, 1: string, 2: int, 3: int, 4: int}>
     */
    private function lines(array $report, int $group): array
    {
        return array_map(array_values(...), $report['jadwal_5s5r'][$group]['rows']);
    }
}
