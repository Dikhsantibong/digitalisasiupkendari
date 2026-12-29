<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiRekap;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\BaFisikPelumasSheet;
use App\Services\Operasi\PelumasPerJenis;
use App\Services\Reports\SignatureQrService;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — Berita Acara Pemeriksaan Fisik Pelumas: the stock
 * figures come from Perincian Minyak Pelumas; the BA number, the inspection
 * day and time, the signers and the counted stock (drum, cm, liter) are typed
 * in ({@see BaFisikPelumasSheet}).
 */
class PengusahaanBaFisikPelumasController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly BaFisikPelumasSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->build($induk, $month, $year));

        return Inertia::render('pengusahaan/operasi/ba-fisik-pelumas/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'lubricants' => $data['lubricants'],
            'rows' => (object) $data['rows'],
            'header' => $data['header'],
            'items' => (object) $data['items'],
            'catatan' => $data['record']?->catatan ?? '',
            'saved_at' => $data['record']?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'header.nomor' => ['nullable', 'string', 'max:100'],
            'header.tanggal' => ['required', 'date'],
            'header.pukul' => ['nullable', 'string', 'max:10'],
            'header.mengetahui' => ['nullable', 'string', 'max:120'],
            'header.mengetahui_jabatan' => ['nullable', 'string', 'max:120'],
            'header.dibuat' => ['nullable', 'string', 'max:120'],
            'header.dibuat_jabatan' => ['nullable', 'string', 'max:120'],
            'items' => ['nullable', 'array'],
            'items.*.drum' => ['nullable', 'numeric', 'min:0'],
            'items.*.cm' => ['nullable', 'numeric', 'min:0'],
            'items.*.liter' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'items.*.*.min' => 'Stock fisik tidak boleh negatif.',
            'header.tanggal.required' => 'Tanggal pemeriksaan wajib diisi.',
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $keys = UlReportScope::run($induk, fn (): array => array_keys($this->sheet->build($induk, $month, $year)['rows']));
        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $month, $year, $validated, $keys, $user): OperasiRekap {
            $record = OperasiRekap::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'jenis' => BaFisikPelumasSheet::JENIS, 'month' => $month, 'year' => $year],
                [
                    'overrides' => [
                        'header' => array_map(fn (mixed $value): string => trim((string) $value), $validated['header']),
                        'items' => $this->sheet->items($validated['items'] ?? [], $keys),
                    ],
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            if ($otherIds !== []) {
                OperasiRekap::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', BaFisikPelumasSheet::JENIS)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "BA Pemeriksaan Fisik Pelumas {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', 'Berita acara pemeriksaan fisik pelumas berhasil disimpan.');
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);

        ['data' => $data, 'opening' => $opening] = UlReportScope::run(
            $induk,
            function () use ($induk, $month, $year, $request): array {
                // The Laporan Operasi also takes the operators' Opname Pelumas (PelumasOpname), one row per jenis.
                $data = $request->attributes->getBoolean('embedded_in_report')
                    ? app(PelumasPerJenis::class)->beritaAcara($this->sheet->build($induk, $month, $year, withOpname: true))
                    : $this->sheet->build($induk, $month, $year);

                return [
                    'data' => $data,
                    'opening' => $this->sheet->opening($induk, $data['header']['tanggal'], $data['header']['pukul']),
                ];
            },
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);
        $signatureMarks = [];
        if (! $request->attributes->getBoolean('embedded_in_report')) {
            $qr = app(SignatureQrService::class);
            $signatureMarks = [
                'manager' => $qr->beritaAcaraMark(
                    'manager',
                    'fisik',
                    $induk->id,
                    $year,
                    $month,
                    (string) ($data['header']['mengetahui_jabatan'] ?: 'Manager UL'),
                    $data['header']['mengetahui'] ?? null,
                ),
                'tl' => $qr->beritaAcaraMark(
                    'tl',
                    'fisik',
                    $induk->id,
                    $year,
                    $month,
                    (string) ($data['header']['dibuat_jabatan'] ?: 'Team Leader Operasi'),
                    $data['header']['dibuat'] ?? null,
                ),
            ];
        }

        $pdf = Pdf::loadView('operasi.ba-fisik-pelumas.pdf', [
            ...$data,
            'unit' => $pdfUnit,
            'opening' => $opening,
            'month_start' => Indonesian::longDate(Carbon::create($year, $month, 1)),
            'tanggal_label' => Indonesian::longDate(Carbon::parse($data['header']['tanggal'])),
            'catatan' => $data['record']?->catatan,
            'signature_marks' => $signatureMarks,
        ])->setPaper('a4', 'landscape');

        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("BA_Pemeriksaan_Fisik_Pelumas_{$pdfUnit->name}_{$month}_{$year}.pdf");
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    private function canWrite(User $user): bool
    {
        // A Berita Acara: not part of the koordinator's inputs (operasi.pengusahaan.input_all).
        return $user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite)
            || $user->hasPermissionTo(PermissionName::OperasiPengusahaanInput);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            max(2020, min(2100, (int) ($request->integer('year') ?: $now->year))),
        ];
    }
}
