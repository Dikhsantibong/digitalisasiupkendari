<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\HandlesLogistikInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\LogistikFormRow;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Logistik\LogistikFormRows;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\LogistikForms\LogistikForm;
use App\Support\LogistikForms\LogistikForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every Logistik & Gudang table form ({@see LogistikForms}): Laporan
 * Pendukung, Peralatan/Material/Tools, Kondisi Stok, Inventaris Lainnya and
 * Permit to Work. Rows are saved per unit & month ({@see LogistikFormRows});
 * before anything is saved the form starts from its default rows. Each section
 * always shows at least its default + blank rows, like the paper form. PDF from
 * resources/views/logistik/input/form-pdf.blade.php, Excel from the page.
 */
class FormController extends Controller
{
    use HandlesLogistikInput;
    use RendersReportPdf;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LogistikFormRows $formRows,
    ) {}

    public function index(Request $request, string $form): Response
    {
        $definition = $this->definition($form);
        [$units, $unit, $month, $year] = $this->logistikReadTarget($request);

        // Each form has its own page: resources/js/pages/logistik/input/{form}/index.tsx.
        return Inertia::render("logistik/input/{$definition->key()}/index", [
            'form' => $definition->toArray(),
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => $this->logistikFilterOptions($units),
            'rows' => $this->formRows->rows($definition, $unit, $month, $year),
            'summary' => $this->formRows->summary($definition, $unit, $month, $year),
            'has_saved' => $this->formRows->query($definition, $unit, $month, $year)->exists(),
            'can_write' => ! $definition->fromOperasi() && $request->user()->hasPermissionTo(PermissionName::LogistikInputWrite),
            // Permit To Work of a month Operasi has none: what Logistik saved itself before.
            ...($definition->fromOperasi() ? ['own_rows' => $this->formRows->entries($definition, $unit, $month, $year)->contains(fn (LogistikFormRow $row): bool => $row->exists)] : []),
        ]);
    }

    public function store(Request $request, string $form): RedirectResponse
    {
        $definition = $this->definition($form);
        abort_if($definition->fromOperasi(), 404);
        [$unit, $month, $year] = $this->logistikWriteTarget($request);

        $this->formRows->save($request, $definition, $unit, $month, $year);

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$definition->title()} {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$definition->title()} berhasil disimpan."]);

        return back();
    }

    public function pdf(Request $request, string $form): HttpResponse
    {
        $definition = $this->definition($form);
        [, $unit, $month, $year] = $this->logistikReadTarget($request);
        [$view, $data] = $this->pdfView($definition, $unit, $month, $year);

        $filename = sprintf('%s_%s_%02d_%d.pdf', preg_replace('/[^A-Za-z0-9]+/', '_', $definition->title()), str_replace(' ', '_', $unit->name), $month, $year);

        return $this->streamReportPdf($request, $view, $data, $filename, $definition->orientation());
    }

    /**
     * The PDF view and its data — reusable by the Laporan Logistik, which keeps
     * the photos as links (`embedImages: false`) until it is printed.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(LogistikForm $definition, Unit $unit, int $month, int $year, bool $embedImages = true): array
    {
        return ['logistik.input.form-pdf', [
            'form' => $definition,
            'unit' => $unit,
            'periodLabel' => Indonesian::monthName($month).' Tahun '.$year,
            'rows' => $this->formRows->rows($definition, $unit, $month, $year, $embedImages),
            'summary' => $this->formRows->summary($definition, $unit, $month, $year),
            ...JadwalPdf::logos(),
        ]];
    }

    private function definition(string $form): LogistikForm
    {
        $definition = LogistikForms::find($form);
        abort_if($definition === null, 404);

        return $definition;
    }
}
