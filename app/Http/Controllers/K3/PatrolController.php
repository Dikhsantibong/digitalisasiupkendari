<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\K3PatrolEvidence;
use App\Models\PatrolLocation;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectSync;
use App\Support\RequiredEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Security patrol log (modul K3): a matrix of checkpoints (POA…) × days of the
 * month, each cell the scan count for that checkpoint that day. The monthly
 * cumulative per checkpoint is summed for the recap.
 *
 * The page is also where the checkpoint list is kept (Master K3 menu removed,
 * user 2026-12-05): Kode / Lokasi are edited in the table, a new row adds a
 * checkpoint, and a removed row takes it off the list (`is_active` = false) and
 * drops only this month's scans — other months stay for the reports.
 */
class PatrolController extends Controller
{
    public const MAX_EVIDENCE = 6;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3InputView), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = max(2000, min(2100, (int) ($request->integer('year') ?: $now->year)));
        $days = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $locations = PatrolLocation::query()
            ->where('unit_id', $unit->id)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('code')->get();

        $stored = SecurityPatrol::query()
            ->where('unit_id', $unit->id)
            ->whereBetween('patrol_date', [Carbon::create($year, $month, 1)->toDateString(), Carbon::create($year, $month, $days)->toDateString()])
            ->get()
            ->groupBy('patrol_location_id');

        $rows = $locations->map(function (PatrolLocation $location) use ($stored, $days): array {
            $byDay = ($stored->get($location->id) ?? collect())->keyBy(fn (SecurityPatrol $p): int => (int) $p->patrol_date->day);
            $row = [
                'location_id' => $location->id,
                'location_name' => $location->code.' — '.$location->name,
                'code' => $location->code,
                'name' => $location->name,
            ];
            for ($d = 1; $d <= $days; $d++) {
                $row['day_'.$d] = $byDay->get($d)?->total_scan;
            }

            return $row;
        })->all();

        $disk = Storage::disk('public');
        $evidence = K3PatrolEvidence::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (K3PatrolEvidence $item): bool => $disk->exists($item->path))
            ->map(fn (K3PatrolEvidence $item): array => [
                'id' => $item->id,
                'url' => PublicMediaController::url($item->path),
            ])
            ->values()
            ->all();

        return Inertia::render('k3/input/patrol/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'days' => $days,
            'rows' => $rows,
            'evidence' => $evidence,
            'options' => ['units' => $units->all(), 'years' => range($now->year - 3, $now->year + 1)],
            'can_write' => $user->hasPermissionTo(PermissionName::K3InputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3InputWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        if ($request->filled('rows_json')) {
            $decoded = json_decode((string) $request->input('rows_json'), true);
            if (is_array($decoded)) {
                $request->merge(['rows' => $decoded]);
            }
        }

        $validated = $request->validate([
            'unit_id' => ['required', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['array'],
            'rows.*.location_id' => ['nullable', 'integer', Rule::exists('patrol_locations', 'id')->where('unit_id', $unit->id)],
            'rows.*.code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'rows.*.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'removed' => ['sometimes', 'array'],
            'removed.*' => ['integer', Rule::exists('patrol_locations', 'id')->where('unit_id', $unit->id)],
            'rows.*.days' => ['array'],
            'rows.*.days.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'keep_evidence' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'keep_evidence.*' => ['integer'],
            'evidence_files' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'evidence_files.*' => ['image', 'max:5120'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $removedPaths = [];

        // The month's patroli needs a foto eviden (user, 2026-12-28).
        $scans = fn (array $row, int $index): array => array_map(
            fn (int|string $day): string => ($row['location_id'] ?? "baru-{$index}").":{$day}",
            array_keys(array_filter($row['days'] ?? [], fn ($count): bool => (int) $count > 0)),
        );
        $filled = collect($validated['rows'] ?? [])->flatMap($scans)->all();
        if ($filled !== []) {
            $savedPhotos = K3PatrolEvidence::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->pluck('id')->all();
            $hasUploads = array_filter((array) $request->file('evidence_files', [])) !== [];
            $kept = $request->has('keep_evidence') || $hasUploads
                ? array_intersect($savedPhotos, array_map('intval', (array) ($validated['keep_evidence'] ?? [])))
                : $savedPhotos;
            $before = SecurityPatrol::query()->where('unit_id', $unit->id)->where('total_scan', '>', 0)
                ->whereBetween('patrol_date', [Carbon::create($year, $month, 1)->toDateString(), Carbon::create($year, $month, $daysInMonth)->toDateString()])
                ->get()->map(fn (SecurityPatrol $patrol): string => "{$patrol->patrol_location_id}:{$patrol->patrol_date->day}")->all();
            (new RequiredEvidence(EvidenceInput::K3Patroli))
                ->photo('evidence_files', 'foto patroli bulan ini', $kept !== [] || $hasUploads, $savedPhotos === [] && RequiredEvidence::nothingNew($filled, $before))
                ->validate();
        }

        DB::transaction(function () use ($validated, $unit, $month, $year, $daysInMonth, $user, $request, &$removedPaths): void {
            // Hapus: off the list from now on; only this month's scans go.
            $removed = array_map('intval', $validated['removed'] ?? []);
            if ($removed !== []) {
                PatrolLocation::query()->where('unit_id', $unit->id)->whereIn('id', $removed)->update(['is_active' => false]);
                SecurityPatrol::query()->where('unit_id', $unit->id)->whereIn('patrol_location_id', $removed)
                    ->whereBetween('patrol_date', [
                        Carbon::create($year, $month, 1)->toDateString(),
                        Carbon::create($year, $month, $daysInMonth)->toDateString(),
                    ])->delete();
            }

            $clean = static fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;
            $nextSort = (int) PatrolLocation::query()->where('unit_id', $unit->id)->max('sort_order');

            foreach ($validated['rows'] ?? [] as $row) {
                $id = isset($row['location_id']) ? (int) $row['location_id'] : null;

                if ($id !== null && in_array($id, $removed, true)) {
                    continue;
                }

                // The checkpoint's code & name live on the list itself (edited in the table).
                $code = $clean($row['code'] ?? null);
                $name = $clean($row['name'] ?? null);

                if ($id === null) {
                    if ($code === null && $name === null) {
                        continue;
                    }

                    $id = PatrolLocation::query()->create([
                        'unit_id' => $unit->id,
                        'code' => $code ?? $name,
                        'name' => $name ?? $code,
                        'sort_order' => ++$nextSort,
                        'is_active' => true,
                    ])->id;
                } else {
                    $identity = array_filter(['code' => $code, 'name' => $name], fn (?string $value): bool => $value !== null);

                    if ($identity !== []) {
                        PatrolLocation::query()->where('unit_id', $unit->id)->whereKey($id)->update($identity);
                    }
                }

                $row['location_id'] = $id;

                foreach ($row['days'] ?? [] as $day => $value) {
                    $dayNum = (int) $day;
                    if ($dayNum < 1 || $dayNum > $daysInMonth) {
                        continue;
                    }

                    $date = Carbon::create($year, $month, $dayNum)->toDateString();
                    $count = is_numeric($value) ? (int) $value : 0;

                    if ($count <= 0) {
                        SecurityPatrol::query()
                            ->where('unit_id', $unit->id)
                            ->where('patrol_location_id', (int) $row['location_id'])
                            ->where('patrol_date', $date)
                            ->delete();

                        continue;
                    }

                    SecurityPatrol::query()->updateOrCreate(
                        ['unit_id' => $unit->id, 'patrol_location_id' => (int) $row['location_id'], 'patrol_date' => $date],
                        ['total_scan' => $count, 'input_by' => $user->id],
                    );
                }
            }

            $uploads = array_values(array_filter(
                (array) $request->file('evidence_files', []),
                fn ($file): bool => $file instanceof UploadedFile,
            ));

            if ($request->has('keep_evidence') || $uploads !== [] || $request->has('evidence_files')) {
                $existing = K3PatrolEvidence::query()
                    ->where('unit_id', $unit->id)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->orderBy('sort_order')
                    ->get();
                $keep = array_map('intval', (array) ($validated['keep_evidence'] ?? []));

                foreach ($existing->reject(fn (K3PatrolEvidence $item): bool => in_array($item->id, $keep, true)) as $drop) {
                    $removedPaths[] = $drop->path;
                    $drop->delete();
                }

                $count = $existing->filter(fn (K3PatrolEvidence $item): bool => in_array($item->id, $keep, true))->count();
                foreach (array_slice($uploads, 0, max(0, self::MAX_EVIDENCE - $count)) as $file) {
                    K3PatrolEvidence::query()->create([
                        'unit_id' => $unit->id,
                        'year' => $year,
                        'month' => $month,
                        'path' => $file->store("k3/patrol/{$unit->id}", 'public'),
                        'sort_order' => $count++,
                        'input_by' => $user->id,
                    ]);
                }
            }
        });

        if ($removedPaths !== []) {
            Storage::disk('public')->delete($removedPaths);
        }

        // Pengusahaan K3 follows the Laporan Project K3 (user, 2026-12-11).
        app(PengusahaanProjectSync::class)->afterInputSaved('patrol', $unit, $year, $month);

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan patroli keamanan {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Log patroli disimpan.']);

        return back();
    }
}
