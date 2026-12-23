<?php

namespace App\Http\Controllers\ProjectLeader;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\ResolvesProjectUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProjectLeader\SheetRequest;
use App\Models\ProjectLeaderSheet;
use App\Services\ActivityLogger;
use App\Services\ProjectLeader\ProjectLeaderDocumentBuilder;
use App\Services\ProjectLeader\SheetStore;
use App\Support\Indonesian;
use App\Support\ProjectLeaderSheets;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Input Project Leader (user, 2026-12-24): the hub and the monthly lembar the
 * Laporan Koordinator Project and Integritas Layanan Publik cannot take from
 * other menus ({@see ProjectLeaderSheets}).
 */
class InputController extends Controller
{
    use ResolvesProjectUnit;

    public function __construct(
        private readonly SheetStore $sheets,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeProjectLeader($request);

        return Inertia::render('project-leader/input/index');
    }

    public function show(Request $request, string $sheet): Response
    {
        $this->authorizeProjectLeader($request);
        [$unit, $month, $year] = $this->projectTarget($request);
        $user = $request->user();

        return Inertia::render("project-leader/input/{$sheet}/index", [
            'sheet' => ['key' => $sheet, ...$this->definition($sheet)],
            ...$this->sheets->read($unit, $sheet, $month, $year),
            'days' => $sheet === ProjectLeaderSheets::MEETING ? ProjectLeaderDocumentBuilder::days($month, $year) : null,
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => $this->projectOptions($user, $year),
            'can_write' => $user->hasPermissionTo(PermissionName::ProjectLeaderWrite),
        ]);
    }

    public function store(SheetRequest $request, string $sheet): RedirectResponse
    {
        $unit = $this->projectUnit($request->user(), $request->integer('unit_id'));
        [$month, $year] = [$request->integer('month'), $request->integer('year')];

        $record = ProjectLeaderSheet::query()->updateOrCreate(
            ['unit_id' => $unit->id, 'sheet' => $sheet, 'month' => $month, 'year' => $year],
            ['rows' => $request->rows(), 'input_by' => $request->user()->id],
        );

        $title = ProjectLeaderSheets::SHEETS[$sheet]['title'];
        $period = Indonesian::monthName($month)." {$year}";
        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$title} Project Leader {$unit->name} {$period}", $record, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$title} {$period} berhasil disimpan."]);

        return back();
    }

    public function pdf(Request $request, ProjectLeaderDocumentBuilder $builder, string $sheet): HttpResponse
    {
        $this->authorizeProjectLeader($request);
        [$unit, $month, $year] = $this->projectTarget($request);

        [$view, $data, $orientation] = $builder->lembar($sheet, $unit, $month, $year);
        $title = $sheet === ProjectLeaderDocumentBuilder::TENAGA_KERJA ? 'Data Tenaga Kerja' : ProjectLeaderSheets::SHEETS[$sheet]['title'];
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', $orientation);
        $filename = sprintf('%s_%s_%d_%02d.pdf', str_replace([' ', '&'], ['_', 'dan'], $title), str_replace(' ', '_', $unit->name), $year, $month);

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $sheet): array
    {
        $definition = ProjectLeaderSheets::SHEETS[$sheet];

        return [
            ...collect($definition)->only(['title', 'description', 'required'])->all(),
            'columns' => array_map(fn (array $column): array => [
                ...$column,
                'options' => isset($column['options'])
                    ? collect($column['options'])->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all()
                    : null,
            ], $definition['columns']),
            'bagian' => $sheet === ProjectLeaderSheets::ADMINISTRASI
                ? collect(ProjectLeaderSheets::BAGIAN)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all()
                : null,
        ];
    }
}
