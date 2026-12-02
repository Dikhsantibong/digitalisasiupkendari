<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\HarPatrolCheckTemplate;
use App\Models\Machine;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Template Patrol Check PEMELIHARAAN (Master Data, user 2026-12-02): the
 * items of the Laporan Patrol Check Pemeliharaan and the machines that use
 * them — separate from the Operasi Patrol Check Mesin templates. Super Admin
 * edits (`setting.manage`); Master Pemeliharaan viewers read.
 */
class PatrolCheckTemplateController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo(PermissionName::HarMasterViewAny) || $user->hasPermissionTo(PermissionName::SettingManage),
            403,
        );

        $machines = Machine::query()
            ->visibleTo($user)
            ->with('unit:id,name')
            ->where('is_active', true)
            ->orderBy('unit_id')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name', 'har_patrol_check_template_id']);

        return Inertia::render('har/patrol-check-template/index', [
            'templates' => HarPatrolCheckTemplate::query()->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (HarPatrolCheckTemplate $t): array => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'description' => $t->description,
                    'item_label' => $t->item_label,
                    'is_default' => $t->is_default,
                    'items' => array_values(array_map(fn (array $item): array => [
                        'key' => HarPatrolCheckTemplate::sectionKey($item),
                        'system' => (string) ($item['system'] ?? ''),
                        'peralatan' => (string) ($item['peralatan'] ?? ''),
                    ], $t->items ?? [])),
                ])->all(),
            'machines' => $machines->map(fn (Machine $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'unit' => $m->unit?->name,
                'template_id' => $m->har_patrol_check_template_id,
            ])->all(),
            'can_manage' => $this->manages($request),
            // Switch to the Operasi Template Patrol Check Mesin page.
            'can_view_operasi' => $user->hasPermissionTo(PermissionName::OperasiMasterViewAny) || $user->hasPermissionTo(PermissionName::SettingManage),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'copy_from' => ['nullable', 'integer', 'exists:har_patrol_check_templates,id'],
        ], ['name.required' => 'Nama template wajib diisi.']);

        $source = isset($validated['copy_from']) ? HarPatrolCheckTemplate::query()->find($validated['copy_from']) : null;

        $template = HarPatrolCheckTemplate::query()->create([
            'code' => $this->uniqueCode($validated['name']),
            'name' => trim($validated['name']),
            'description' => $source?->description,
            'item_label' => $source?->item_label,
            'items' => $source?->items,
            'is_default' => false,
        ]);

        $this->activityLogger->log(ActivityEvent::Created, "Membuat template Patrol Check Pemeliharaan {$template->name}", $template);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Template Patrol Check Pemeliharaan dibuat.']);

        return to_route('har.patrol-check-template.index', ['template' => $template->id]);
    }

    public function update(Request $request, HarPatrolCheckTemplate $template): RedirectResponse
    {
        abort_unless($this->manages($request), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'item_label' => ['nullable', 'string', 'max:60'],
            'items' => ['array', 'max:200'],
            'items.*.key' => ['nullable', 'string', 'max:60'],
            'items.*.system' => ['required', 'string', 'max:120'],
            'items.*.peralatan' => ['required', 'string', 'max:200'],
            'machine_ids' => ['array'],
            'machine_ids.*' => ['integer'],
        ], [
            'name.required' => 'Nama template wajib diisi.',
            'items.*.system.required' => 'Sistem / kelompok wajib diisi.',
            'items.*.peralatan.required' => 'Uraian / peralatan wajib diisi.',
        ]);

        // A row keeps its section key (so months already saved still match); a new sistem gets its slug.
        $keyBySystem = [];
        $items = array_values(array_map(function (array $item) use (&$keyBySystem): array {
            $system = trim($item['system']);
            $key = trim((string) ($item['key'] ?? ''));
            $key = $key !== '' ? $key : ($keyBySystem[$system] ?? (Str::slug($system) ?: 'pemeriksaan'));
            $keyBySystem[$system] ??= $key;

            return ['key' => $key, 'system' => $system, 'peralatan' => trim($item['peralatan'])];
        }, $validated['items'] ?? []));

        DB::transaction(function () use ($template, $validated, $items, $request): void {
            $template->update([
                'name' => trim($validated['name']),
                'description' => self::clean($validated['description'] ?? null),
                'item_label' => self::clean($validated['item_label'] ?? null),
                'items' => $items !== [] ? $items : null,
            ]);

            // The default template is every machine without its own; it is never assigned by hand.
            if (! $template->is_default) {
                $visible = Machine::query()->visibleTo($request->user())->pluck('id')->all();
                $chosen = array_values(array_intersect($visible, array_map('intval', $validated['machine_ids'] ?? [])));

                Machine::query()->whereIn('id', $visible)->where('har_patrol_check_template_id', $template->id)
                    ->whereNotIn('id', $chosen)->update(['har_patrol_check_template_id' => null]);
                Machine::query()->whereIn('id', $chosen)->update(['har_patrol_check_template_id' => $template->id]);
            }
        });

        $this->activityLogger->log(ActivityEvent::Updated, "Mengubah template Patrol Check Pemeliharaan {$template->name}", $template);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Template Patrol Check Pemeliharaan disimpan.']);

        return to_route('har.patrol-check-template.index', ['template' => $template->id]);
    }

    public function destroy(Request $request, HarPatrolCheckTemplate $template): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        abort_if($template->is_default, 422, 'Template bawaan tidak dapat dihapus.');

        DB::transaction(function () use ($template): void {
            Machine::query()->where('har_patrol_check_template_id', $template->id)->update(['har_patrol_check_template_id' => null]);
            $template->delete();
        });

        $this->activityLogger->log(ActivityEvent::Deleted, "Menghapus template Patrol Check Pemeliharaan {$template->name}", $template);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Template dihapus; mesinnya kembali ke template bawaan.']);

        return to_route('har.patrol-check-template.index');
    }

    private function manages(Request $request): bool
    {
        $user = $request->user();

        return $user->hasPermissionTo(PermissionName::SettingManage) && ! $user->isReadOnly();
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::slug($name) ?: 'template';
        $code = $base;
        for ($i = 2; HarPatrolCheckTemplate::query()->where('code', $code)->exists(); $i++) {
            $code = "{$base}-{$i}";
        }

        return $code;
    }

    private static function clean(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
