<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpKendari\JadwalSheetRequest;
use App\Models\Unit;
use App\Models\UpKendariJadwalRow;
use App\Models\UpKendariJadwalSheet;
use App\Services\ActivityLogger;
use App\Services\Operator\PresenceRecorder;
use App\Services\UpKendari\JadwalSheet;
use App\Support\PrintLogo;
use App\Support\UpKendariJadwal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Jadwal of UP Kendari (user, 2026-12-24): the hub and its yearly sheets
 * over every pembangkit ({@see UpKendariJadwal}).
 */
class JadwalController extends Controller
{
    public function __construct(
        private readonly JadwalSheet $sheet,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeView($request);

        return Inertia::render('up-kendari/jadwal/index');
    }

    public function show(Request $request, string $jadwal): Response
    {
        $this->authorizeView($request);

        $currentYear = Carbon::now(PresenceRecorder::TIMEZONE)->year;
        $year = $this->year($request, $jadwal);

        return Inertia::render("up-kendari/jadwal/{$jadwal}/index", [
            'jadwal' => ['key' => $jadwal, ...$this->definition($jadwal, $year)],
            'sheet' => $this->sheet->build($jadwal, $year),
            'filters' => ['year' => $year],
            'options' => ['years' => $this->sheet->years($jadwal, $currentYear, $year)],
            'can_write' => $request->user()->hasPermissionTo(PermissionName::UpKendariJadwalWrite),
        ]);
    }

    public function store(JadwalSheetRequest $request, string $jadwal): RedirectResponse
    {
        $year = $request->integer('year');
        $owner = Unit::query()->where('code', 'UP-KENDARI')->firstOrFail();
        $title = UpKendariJadwal::SHEETS[$jadwal]['title'];

        $sheet = DB::transaction(function () use ($request, $jadwal, $year, $owner): UpKendariJadwalSheet {
            $sheet = UpKendariJadwalSheet::query()->updateOrCreate(
                ['jadwal' => $jadwal, 'year' => $year],
                ['settings' => $request->settings(), 'input_by' => $request->user()->id],
            );

            foreach ($request->rows() as $row) {
                UpKendariJadwalRow::query()->updateOrCreate(
                    ['jadwal' => $jadwal, 'year' => $year, 'site_unit_id' => $row['unit_id']],
                    ['unit_id' => $owner->id, 'lama_perjalanan' => $row['lama_perjalanan'], 'rencana' => $row['rencana'], 'realisasi' => $row['realisasi']],
                );
            }

            return $sheet;
        });

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$title} UP Kendari Tahun {$year}", $sheet, unit: $owner);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$title} tahun {$year} berhasil disimpan."]);

        return back();
    }

    public function pdf(Request $request, string $jadwal): HttpResponse
    {
        $this->authorizeView($request);

        $year = $this->year($request, $jadwal);
        [$view, $data] = $this->pdfView($jadwal, $year);
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');
        $filename = str_replace(' ', '_', UpKendariJadwal::SHEETS[$jadwal]['title'])."_UP_Kendari_{$year}.pdf";

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(string $jadwal, int $year): array
    {
        $mkp = public_path('logo/mkp.jpg');

        return ['up-kendari.jadwal.sheet-pdf', [
            'definition' => $this->definition($jadwal, $year),
            'sheet' => $this->sheet->build($jadwal, $year),
            'logoLeft' => 'data:image/png;base64,'.base64_encode(PrintLogo::png(public_path('logo/sidebar-logo.png'))),
            'logoRight' => 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($mkp)),
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $jadwal, int $year): array
    {
        $definition = UpKendariJadwal::SHEETS[$jadwal];

        return [
            ...$definition,
            'heading' => array_map(fn (string $line): string => str_replace('{year}', (string) $year, $line), $definition['heading']),
            'has_items' => $definition['items'] !== null,
        ];
    }

    private function year(Request $request, string $jadwal): int
    {
        $year = $request->integer('year');

        return $year >= 2000 && $year <= 2100 ? $year : $this->sheet->defaultYear($jadwal, Carbon::now(PresenceRecorder::TIMEZONE)->year);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariJadwalView), 403);
    }
}
