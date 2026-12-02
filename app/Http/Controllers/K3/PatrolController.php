<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\K3PatrolEvidence;
use App\Models\PatrolLocation;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use App\Services\ActivityLogger;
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
            $row = ['location_id' => $location->id, 'location_name' => $location->code.' — '.$location->name];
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
            'rows.*.location_id' => ['required', 'integer', Rule::exists('patrol_locations', 'id')->where('unit_id', $unit->id)],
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

        DB::transaction(function () use ($validated, $unit, $month, $year, $daysInMonth, $user, $request, &$removedPaths): void {
            foreach ($validated['rows'] ?? [] as $row) {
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
