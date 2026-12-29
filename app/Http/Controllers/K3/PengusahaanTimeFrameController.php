<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\K3ActivityType;
use App\Models\K3PengusahaanTimeFrame;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanTimeFrameController extends Controller
{
    use AuthorizesFieldInput, ResolvesPengusahaanUl;

    /** @var list<array{no_urut: int, uraian_pelaporan: string, pic: string}> */
    public const DEFAULT_ITEMS = [
        ['no_urut' => 1, 'uraian_pelaporan' => 'Inspeksi P3K', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 2, 'uraian_pelaporan' => 'Inspeksi Potensi Bahaya Kebakaran', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 3, 'uraian_pelaporan' => 'Laporan Identifikasi Potensi Bahaya Kebakaran', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 4, 'uraian_pelaporan' => 'Inspeksi Tempat Kerja dan Fasilitas', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 5, 'uraian_pelaporan' => 'Inspeksi APAR & APAT', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 6, 'uraian_pelaporan' => 'Pengetesan Hydrant', 'pic' => 'K3 & Keamanan, Operator'],
        ['no_urut' => 7, 'uraian_pelaporan' => 'Inspeksi Rambu - Rambu K3', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 8, 'uraian_pelaporan' => 'Penyemprotan Disinfectan', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 9, 'uraian_pelaporan' => 'Inspeksi APD', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 10, 'uraian_pelaporan' => 'Membuat Laporan P2K3', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 11, 'uraian_pelaporan' => 'Rapat Evaluasi SLA Security', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 12, 'uraian_pelaporan' => 'Inspeksi Hydrant', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 13, 'uraian_pelaporan' => 'Inspeksi Fire Alarm', 'pic' => 'K3 & Keamanan'],
        ['no_urut' => 14, 'uraian_pelaporan' => 'Membuat Laporan Bulanan Kinerja K3 dan Lingkungan', 'pic' => 'K3 & Keamanan'],
    ];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanView, PermissionName::K3PengusahaanInput), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        $days = $this->buildDays($year, $month);

        [$stored, $unitActivities] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $stored = K3PengusahaanTimeFrame::query()
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
                ->orderBy('unit_id')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $unitActivities = $stored->isEmpty()
                ? K3ActivityType::query()
                    ->where('unit_id', $induk->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('code')
                    ->get()
                    ->unique('code')
                    ->values()
                : collect();

            return [$stored, $unitActivities];
        });

        if ($stored->isEmpty()) {
            if ($unitActivities->isNotEmpty()) {
                $rows = $unitActivities->values()->map(fn (K3ActivityType $type, int $index): array => [
                    'id' => null,
                    'no_urut' => $index + 1,
                    'uraian_pelaporan' => $type->name,
                    'pic' => $type->default_pic ?? 'K3 & Keamanan',
                    'rencana' => [],
                    'realisasi' => [],
                    'keterangan' => '',
                    'sort_order' => $index + 1,
                ])->all();
            } else {
                $rows = collect(self::DEFAULT_ITEMS)->map(function (array $item, int $index): array {
                    return [
                        'id' => null,
                        'no_urut' => $item['no_urut'],
                        'uraian_pelaporan' => $item['uraian_pelaporan'],
                        'pic' => $item['pic'],
                        'rencana' => [],
                        'realisasi' => [],
                        'keterangan' => '',
                        'sort_order' => $index + 1,
                    ];
                })->all();
            }
        } else {
            $rows = $stored->map(function (K3PengusahaanTimeFrame $r, int $index): array {
                return [
                    'id' => $r->id,
                    'no_urut' => $r->no_urut ?? ($index + 1),
                    'uraian_pelaporan' => $r->uraian_pelaporan,
                    'pic' => $r->pic ?? '',
                    'rencana' => is_array($r->rencana) ? array_values(array_map('intval', $r->rencana)) : [],
                    'realisasi' => is_array($r->realisasi) ? array_values(array_map('intval', $r->realisasi)) : [],
                    'keterangan' => $r->keterangan ?? '',
                    'sort_order' => $r->sort_order,
                ];
            })->all();
        }

        return Inertia::render('pengusahaan/k3/time-frame/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => [
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
            ],
            'days' => $days,
            'rows' => $rows,
            'options' => [
                'units' => $options->all(),
                'years' => range($year - 3, $year + 1),
            ],
            'can_write' => $this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolvePengusahaanUl($request, $user, requireParam: true);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['array'],
            'rows.*.no_urut' => ['nullable', 'integer'],
            'rows.*.uraian_pelaporan' => ['required', 'string', 'max:255'],
            'rows.*.pic' => ['nullable', 'string', 'max:255'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.rencana.*' => ['integer', 'between:1,31'],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.realisasi.*' => ['integer', 'between:1,31'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:1000'],
            'rows.*.sort_order' => ['nullable', 'integer'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        DB::transaction(function () use ($validated, $induk, $ulUnitIds, $month, $year, $user): void {
            K3PengusahaanTimeFrame::query()
                ->whereIn('unit_id', $ulUnitIds)
                ->where('year', $year)
                ->where('month', $month)
                ->delete();

            foreach ($validated['rows'] ?? [] as $index => $row) {
                $rencana = collect($row['rencana'] ?? [])
                    ->map(fn ($d): int => (int) $d)
                    ->filter(fn (int $d): bool => $d >= 1 && $d <= 31)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                $realisasi = collect($row['realisasi'] ?? [])
                    ->map(fn ($d): int => (int) $d)
                    ->filter(fn (int $d): bool => $d >= 1 && $d <= 31)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                K3PengusahaanTimeFrame::query()->create([
                    'unit_id' => $induk->id,
                    'year' => $year,
                    'month' => $month,
                    'no_urut' => $row['no_urut'] ?? ($index + 1),
                    'uraian_pelaporan' => trim((string) $row['uraian_pelaporan']),
                    'pic' => isset($row['pic']) ? trim((string) $row['pic']) : null,
                    'rencana' => $rencana,
                    'realisasi' => $realisasi,
                    'keterangan' => isset($row['keterangan']) ? trim((string) $row['keterangan']) : null,
                    'sort_order' => $row['sort_order'] ?? ($index + 1),
                    'input_by' => $user->id,
                ]);
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Time Frame K3 & Keamanan {$ulLabel} {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time Frame K3 & Keamanan berhasil disimpan.']);

        return back();
    }

    /**
     * @return list<array{day: int, dow: string, is_red: bool, holiday: string|null}>
     */
    private function buildDays(int $year, int $month): array
    {
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        return collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);

            return [
                'day' => $day,
                'dow' => $date->locale('id')->isoFormat('dd'),
                'is_red' => $date->isSunday() || $holiday !== null,
                'holiday' => $holiday?->description,
            ];
        })->all();
    }
}
