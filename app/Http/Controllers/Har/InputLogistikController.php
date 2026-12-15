<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Logistik\LogistikFormRows;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\LogistikForms\InputLogistikForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Input Logistik of Pemeliharaan (user, 2026-11-19): the stock of
 * tools & material with Dasar Stok and Nomor Surat / Kontrak
 * ({@see InputLogistikForm}), kept by the TL Pemeliharaan / TL Ophar and the
 * Staf Pemeliharaan (har.pengusahaan.view / .write), as well as Harmes,
 * Harlist & Koordinator Pemeliharaan via `har.lapangan.input_logistik` — not
 * by the Project Leader. Same table engine & page as the Logistik forms.
 */
class InputLogistikController extends Controller
{
    use AuthorizesFieldInput, RendersReportPdf, ResolvesPengusahaanUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LogistikFormRows $formRows,
    ) {}

    public function index(Request $request): Response
    {
        $form = new InputLogistikForm;
        [$options, $induk, $ulLabel, $month, $year] = $this->readTarget($request);
        $now = Carbon::now();

        [$rows, $summary, $hasSaved] = UlReportScope::run($induk, fn (): array => [
            $this->formRows->rows($form, $induk, $month, $year),
            $this->formRows->summary($form, $induk, $month, $year),
            $this->formRows->query($form, $induk, $month, $year)->exists(),
        ]);

        return Inertia::render('pengusahaan/har/input-logistik/index', [
            'form' => $form->toArray(),
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $options->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'rows' => $rows,
            'summary' => $summary,
            'has_saved' => $hasSaved,
            'can_write' => $this->canWrite($request->user()),
            'urls' => [
                'index' => route('har.pengusahaan.input-logistik.index'),
                'store' => route('har.pengusahaan.input-logistik.store'),
                'pdf' => route('har.pengusahaan.input-logistik.pdf'),
                'back' => route('har.pengusahaan.index', 'input'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);
        [$induk, , $ulLabel] = $this->resolvePengusahaanUl($request, $user, requireParam: true);
        $month = (int) $request->integer('month');
        $year = (int) $request->integer('year');

        $form = new InputLogistikForm;
        $this->formRows->save($request, $form, $induk, $month, $year, $this->otherUlUnitIds($induk));

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$form->title()} {$ulLabel} {$month}/{$year}", $induk, unit: $induk->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$form->title()} berhasil disimpan."]);

        return back();
    }

    public function pdf(Request $request): HttpResponse
    {
        $form = new InputLogistikForm;
        [, $induk, $ulLabel, $month, $year] = $this->readTarget($request);

        [$rows, $summary] = UlReportScope::run($induk, fn (): array => [
            $this->formRows->rows($form, $induk, $month, $year, embedImages: true),
            $this->formRows->summary($form, $induk, $month, $year),
        ]);

        return $this->streamReportPdf($request, 'logistik.input.form-pdf', [
            'form' => $form,
            'unit' => $this->displayUnitForPdf($induk, $ulLabel),
            'periodLabel' => Indonesian::monthName($month).' Tahun '.$year,
            'rows' => $rows,
            'summary' => $summary,
            ...JadwalPdf::logos(),
        ], sprintf('Input_Logistik_%s_%02d_%d.pdf', str_replace(' ', '_', $ulLabel), $month, $year), $form->orientation());
    }

    /**
     * Gate a read (page or PDF) and resolve the UL induk unit & period.
     *
     * @return array{0: Collection<int, array{id: int, name: string, service_unit_id: int|null}>, 1: Unit, 2: string, 3: int, 4: int}
     */
    private function readTarget(Request $request): array
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);
        $now = Carbon::now();

        return [
            $options,
            $induk,
            $ulLabel,
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            (int) ($request->integer('year') ?: $now->year),
        ];
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarPengusahaanView, PermissionName::HarLapanganInputLogistik);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarPengusahaanWrite, PermissionName::HarLapanganInputLogistik);
    }
}
