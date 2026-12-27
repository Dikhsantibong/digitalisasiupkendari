<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\BroadcastStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\BotMessage;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Broadcast\Blocks\BroadcastBlock;
use App\Services\Broadcast\Bot\BotNumbers;
use App\Services\Broadcast\Bot\BotQuestions;
use App\Services\Broadcast\Bot\BotRunner;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\BroadcastDispatcher;
use App\Services\Broadcast\BroadcastGateways;
use App\Services\Broadcast\BroadcastRunner;
use App\Services\Broadcast\EngineCard;
use App\Services\Broadcast\EngineCardImage;
use App\Services\Broadcast\MessageComposer;
use App\Services\Broadcast\UnitWeather;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Broadcast WhatsApp otomatis (user, 2026-12-21): templates, destinations
 * (WhatsApp groups via Fonnte), daily schedules and the Riwayat with the
 * manual fallback. Sending itself is started by {@see BroadcastRunner}.
 * Requires broadcast.kelola (Super Admin through the Gate bypass).
 */
class BroadcastController extends Controller
{
    public function __construct(
        private readonly MessageComposer $composer,
        private readonly BroadcastGateways $gateways,
        private readonly BroadcastDispatcher $dispatcher,
        private readonly BroadcastRunner $runner,
        private readonly UnitWeather $weather,
        private readonly BotNumbers $botNumbers,
        private readonly BotQuestions $botQuestions,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $this->guard($request);
        $this->runner->continueWaiting();

        return Inertia::render('admin/broadcast/index', [
            'tab' => in_array($request->string('tab')->toString(), ['template', 'tujuan', 'jadwal', 'riwayat', 'bot'], true) ? $request->string('tab')->toString() : 'jadwal',
            'gateway' => $this->gateways->status(),
            'scheduler' => $this->runner->schedulerStatus(),
            'weather' => $this->weather->status(),
            'bot' => $this->bot(),
            'templates' => BroadcastTemplate::query()->orderBy('name')->get()
                ->map(fn (BroadcastTemplate $t): array => $t->only(['id', 'name', 'body', 'description', 'is_active']))->all(),
            'targets' => BroadcastTarget::query()->with('unit:id,name')->orderBy('name')->get()
                ->map(fn (BroadcastTarget $t): array => [...$t->only(['id', 'name', 'type', 'destination', 'unit_id', 'is_active']), 'unit_name' => $t->unit?->name])->all(),
            'schedules' => BroadcastSchedule::query()->with(['template:id,name', 'targets:id'])->orderBy('send_time')->get()
                ->map(fn (BroadcastSchedule $s): array => [
                    ...$s->only(['id', 'name', 'broadcast_template_id', 'frequency', 'send_time', 'until_hour', 'data_day', 'per_unit', 'is_active']),
                    'days' => array_map('intval', $s->days ?? []),
                    'unit_ids' => array_map('intval', $s->unit_ids ?? []),
                    'image_hours' => array_map('intval', $s->image_hours ?? []),
                    'template_name' => $s->template?->name,
                    'target_ids' => $s->targets->pluck('id')->all(),
                    'last_run_on' => $s->last_run_on?->toDateString(),
                    'last_run_hour' => $s->isHourly() && $s->last_run_hour !== null ? substr($s->last_run_hour, 11).':00' : null,
                ])->all(),
            'logs' => $this->recentLogs()->map(fn (BroadcastLog $log): array => [
                ...$log->only(['id', 'target_name', 'unit_name', 'destination', 'data_slot', 'message', 'attempts', 'sent_via', 'error']),
                'has_image' => $log->card !== null,
                'data_date' => $log->data_date->toDateString(),
                'status' => $log->status->value,
                'status_label' => $log->status->label(),
                'sent_at' => $log->sent_at?->timezone(config('wa_broadcast.timezone'))->format('d/m/Y H:i'),
                'created_at' => $log->created_at?->timezone(config('wa_broadcast.timezone'))->format('d/m/Y H:i'),
                'next_attempt_at' => $log->next_attempt_at?->timezone(config('wa_broadcast.timezone'))->format('d/m/Y H:i'),
            ])->all(),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'data_unit_ids' => BroadcastContext::unitsWithData()->pluck('id')->all(),
            'blocks' => collect($this->composer->blocks())->map(fn (BroadcastBlock $b): array => ['key' => $b->key(), 'label' => $b->label(), 'description' => $b->description()])->values()->all(),
            'placeholders' => $this->composer->placeholders(),
            'day_labels' => BroadcastSchedule::DAY_LABELS,
            'data_days' => BroadcastSchedule::DATA_DAYS,
            'frequencies' => BroadcastSchedule::FREQUENCIES,
            'default_image_hours' => BroadcastSchedule::IMAGE_HOURS,
            'target_types' => BroadcastTarget::TYPES,
        ]);
    }

    /**
     * The bot that answers commands to the number. Switched off, its table is not even read.
     *
     * @return array{enabled: bool, webhook: string|null, accounts: int, ai: array<string, mixed>|null, messages: list<array<string, mixed>>}
     */
    private function bot(): array
    {
        if (! BotRunner::enabled()) {
            return ['enabled' => false, 'webhook' => null, 'accounts' => 0, 'ai' => null, 'messages' => []];
        }

        return [
            'enabled' => true,
            'webhook' => route('whatsapp.webhook', BotRunner::secret()),
            'accounts' => $this->botNumbers->registered(),
            'ai' => $this->botQuestions->status(),
            'messages' => array_values(BotMessage::query()->with('user:id,name')->latest('id')->limit(50)->get()
                ->map(fn (BotMessage $message): array => [
                    ...$message->only(['id', 'text', 'read_by_ai', 'document', 'error']),
                    // A number without an account is shown, so the admin can register it.
                    'from' => $message->user?->name ?? $message->sender,
                    'status' => $message->status->value,
                    'status_label' => $message->status->label(),
                    'created_at' => $message->created_at?->timezone(config('wa_broadcast.timezone'))->format('d/m/Y H:i'),
                ])->all()),
        ];
    }

    /**
     * The last 100 messages, plus older ones still waiting to be sent by hand:
     * a schedule per jam fills 100 rows within hours.
     *
     * @return Collection<int, BroadcastLog>
     */
    private function recentLogs(): Collection
    {
        $ids = BroadcastLog::query()->latest('id')->limit(100)->pluck('id')
            ->merge(BroadcastLog::query()->where('status', BroadcastStatus::Manual)->latest('id')->limit(50)->pluck('id'))
            ->unique();

        return BroadcastLog::query()->whereIn('id', $ids)->latest('id')->get();
    }

    public function status(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json($this->gateways->status(checkDevices: true));
    }

    /** WhatsApp groups the main number is in (to pick a destination id); `perbarui` asks WhatsApp again. */
    public function groups(Request $request): JsonResponse
    {
        $this->guard($request);

        if ($this->gateways->driver() !== 'fonnte') {
            return response()->json(['groups' => [], 'error' => 'Driver broadcast masih "log". Atur WA_BROADCAST_DRIVER=fonnte dan token Fonnte di .env.'], 422);
        }

        try {
            return response()->json(['groups' => $this->gateways->fonnte($request->string('nomor')->toString() === 'cadangan' ? 'cadangan' : 'utama')->groups($request->boolean('perbarui'))]);
        } catch (Throwable $e) {
            return response()->json(['groups' => [], 'error' => $e->getMessage()], 422);
        }
    }

    public function preview(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            // The data of the last whole hour, as a schedule per jam sends it.
            'last_hour' => ['boolean'],
        ]);

        $now = Carbon::now(config('wa_broadcast.timezone'));
        [$date, $slot] = $request->boolean('last_hour')
            ? BroadcastContext::lastHour($now)
            : [isset($data['date']) ? Carbon::parse($data['date'], config('wa_broadcast.timezone')) : $now->copy()->subDay(), null];
        $unit = isset($data['unit_id']) ? Unit::query()->find($data['unit_id']) : null;

        return response()->json(['message' => $this->composer->compose($data['body'], new BroadcastContext($date->startOfDay(), $unit, $slot))]);
    }

    /** The infografis of a unit with the data of the last whole hour, as a schedule would send it now. */
    public function sampleImage(Request $request, EngineCard $cards, EngineCardImage $images): HttpResponse
    {
        $this->guard($request);
        $request->validate(['unit_id' => ['required', 'integer', 'exists:units,id']]);
        [$date, $slot] = BroadcastContext::lastHour(Carbon::now(config('wa_broadcast.timezone')));

        return $this->png($images->png($cards->of(Unit::query()->findOrFail($request->integer('unit_id')), $date, $slot)), 'no-store');
    }

    /** The infografis of a message, drawn again from the data it was sent with; `unduh` saves it. */
    public function logImage(Request $request, BroadcastLog $log, EngineCardImage $images): HttpResponse
    {
        $this->guard($request);
        abort_if($log->card === null, 404);

        $response = $this->png($images->png($log->card), 'max-age=3600');
        if ($request->boolean('unduh')) {
            $name = Str::slug("data-engine {$log->unit_name} {$log->data_date->toDateString()} ".str_replace(':', '', (string) $log->data_slot));
            $response->header('Content-Disposition', "attachment; filename=\"{$name}.png\"");
        }

        return $response;
    }

    private function png(string $png, string $cache): HttpResponse
    {
        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => "private, {$cache}"]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $this->guard($request);
        $template = BroadcastTemplate::query()->create([...$this->templateData($request), 'created_by' => $request->user()->id]);
        $this->activityLogger->log(ActivityEvent::Created, "Menambah template broadcast {$template->name}");

        return $this->done('Template disimpan.', 'template');
    }

    public function updateTemplate(Request $request, BroadcastTemplate $template): RedirectResponse
    {
        $this->guard($request);
        $template->update($this->templateData($request));
        $this->activityLogger->log(ActivityEvent::Updated, "Mengubah template broadcast {$template->name}");

        return $this->done('Template diperbarui.', 'template');
    }

    public function destroyTemplate(Request $request, BroadcastTemplate $template): RedirectResponse
    {
        $this->guard($request);
        $template->delete();
        $this->activityLogger->log(ActivityEvent::Deleted, "Menghapus template broadcast {$template->name}");

        return $this->done('Template dihapus.', 'template');
    }

    public function storeTarget(Request $request): RedirectResponse
    {
        $this->guard($request);
        $target = BroadcastTarget::query()->create($this->targetData($request));
        $this->activityLogger->log(ActivityEvent::Created, "Menambah tujuan broadcast {$target->name}");

        return $this->done('Tujuan disimpan.', 'tujuan');
    }

    public function updateTarget(Request $request, BroadcastTarget $target): RedirectResponse
    {
        $this->guard($request);
        $target->update($this->targetData($request));
        $this->activityLogger->log(ActivityEvent::Updated, "Mengubah tujuan broadcast {$target->name}");

        return $this->done('Tujuan diperbarui.', 'tujuan');
    }

    public function destroyTarget(Request $request, BroadcastTarget $target): RedirectResponse
    {
        $this->guard($request);
        $target->delete();
        $this->activityLogger->log(ActivityEvent::Deleted, "Menghapus tujuan broadcast {$target->name}");

        return $this->done('Tujuan dihapus.', 'tujuan');
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $this->guard($request);
        [$data, $targetIds] = $this->scheduleData($request);
        $schedule = BroadcastSchedule::query()->create($data);
        $schedule->targets()->sync($targetIds);
        $this->activityLogger->log(ActivityEvent::Created, "Menambah jadwal broadcast {$schedule->name}");

        return $this->done('Jadwal disimpan.', 'jadwal');
    }

    public function updateSchedule(Request $request, BroadcastSchedule $schedule): RedirectResponse
    {
        $this->guard($request);
        [$data, $targetIds] = $this->scheduleData($request);
        $schedule->update($data);
        $schedule->targets()->sync($targetIds);
        $this->activityLogger->log(ActivityEvent::Updated, "Mengubah jadwal broadcast {$schedule->name}");

        return $this->done('Jadwal diperbarui.', 'jadwal');
    }

    public function destroySchedule(Request $request, BroadcastSchedule $schedule): RedirectResponse
    {
        $this->guard($request);
        $schedule->delete();
        $this->activityLogger->log(ActivityEvent::Deleted, "Menghapus jadwal broadcast {$schedule->name}");

        return $this->done('Jadwal dihapus.', 'jadwal');
    }

    /** Kirim sekarang: composes the schedule's messages now; the scheduler sends them within a minute. */
    public function runSchedule(Request $request, BroadcastSchedule $schedule): RedirectResponse
    {
        $this->guard($request);
        $schedule->load(['template', 'targets.unit']);
        $logs = $this->dispatcher->queueSchedule($schedule, Carbon::now(config('wa_broadcast.timezone')), $request->user(), manual: true);
        $this->activityLogger->log(ActivityEvent::Created, "Menjalankan broadcast {$schedule->name} sekarang");

        if ($logs === []) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Tidak ada pesan disusun: template nonaktif, tidak ada tujuan aktif, atau unit yang dipilih tidak punya mesin aktif.']);

            return to_route('admin.broadcast.index', ['tab' => 'riwayat']);
        }

        $this->runner->sendAfterResponse();

        return $this->done(count($logs).' pesan sedang dikirim. Hasilnya tampil di Riwayat.', 'riwayat');
    }

    /** Sends the log again from the start (after the number is reconnected). */
    public function retryLog(Request $request, BroadcastLog $log): RedirectResponse
    {
        $this->guard($request);
        $log->update(['status' => BroadcastStatus::Pending, 'attempts' => 0, 'next_attempt_at' => null, 'error' => null]);

        $this->runner->sendAfterResponse();

        return $this->done('Pesan sedang dikirim ulang. Hasilnya tampil di Riwayat.', 'riwayat');
    }

    /** The admin pasted the message into the group by hand. */
    public function markManualDone(Request $request, BroadcastLog $log): RedirectResponse
    {
        $this->guard($request);
        $log->update(['status' => BroadcastStatus::ManualDone, 'handled_by' => $request->user()->id, 'sent_at' => now(), 'next_attempt_at' => null]);

        return $this->done('Ditandai sudah dikirim manual.', 'riwayat');
    }

    private function guard(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::BroadcastManage), 403);
    }

    private function done(string $message, string $tab): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.broadcast.index', ['tab' => $tab]);
    }

    /**
     * @return array{name: string, body: string, description: string|null, is_active: bool}
     */
    private function templateData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:20000'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        return [...$data, 'description' => $data['description'] ?? null, 'is_active' => (bool) ($data['is_active'] ?? true)];
    }

    /**
     * @return array{name: string, type: string, destination: string, unit_id: int|null, is_active: bool}
     */
    private function targetData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(BroadcastTarget::TYPES))],
            'destination' => ['required', 'string', 'max:120', $request->input('type') === 'group' ? 'regex:/^[0-9-]+@g\.us$/' : 'regex:/^\+?[0-9]{8,16}$/'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'is_active' => ['boolean'],
        ], [
            'destination.regex' => $request->input('type') === 'group'
                ? (str_contains((string) $request->input('destination'), 'chat.whatsapp.com')
                    ? 'Tautan undangan bukan ID grup. Masukkan nomor broadcast ke grup itu, lalu pilih grupnya dari tombol "Ambil daftar grup".'
                    : 'ID grup harus berformat angka@g.us (ambil dari tombol "Ambil daftar grup").')
                : 'Nomor WhatsApp hanya angka, mis. 081234567890.',
        ]);

        return [...$data, 'destination' => trim($data['destination']), 'unit_id' => $data['unit_id'] ?? null, 'is_active' => (bool) ($data['is_active'] ?? true)];
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<int>}
     */
    private function scheduleData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'broadcast_template_id' => ['required', 'integer', 'exists:broadcast_templates,id'],
            'frequency' => ['sometimes', Rule::in(array_keys(BroadcastSchedule::FREQUENCIES))],
            'send_time' => ['required', 'date_format:H:i'],
            'until_hour' => ['nullable', 'integer', 'between:0,23'],
            'per_unit' => ['sometimes', 'boolean'],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', 'exists:units,id'],
            'image_hours' => ['nullable', 'array'],
            'image_hours.*' => ['integer', 'between:0,23'],
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'data_day' => ['required', Rule::in(array_keys(BroadcastSchedule::DATA_DAYS))],
            'target_ids' => ['required', 'array', 'min:1'],
            'target_ids.*' => ['integer', 'exists:broadcast_targets,id'],
            'is_active' => ['boolean'],
        ], ['target_ids.required' => 'Pilih minimal satu tujuan.', 'target_ids.min' => 'Pilih minimal satu tujuan.']);

        $days = array_values(array_unique(array_map('intval', $data['days'] ?? [])));
        sort($days);
        $hourly = ($data['frequency'] ?? null) === BroadcastSchedule::HOURLY;
        $perUnit = (bool) ($data['per_unit'] ?? false);
        $imageHours = $hourly && $perUnit ? array_values(array_unique(array_map('intval', $data['image_hours'] ?? []))) : [];
        sort($imageHours);

        return [[
            'name' => $data['name'],
            'broadcast_template_id' => $data['broadcast_template_id'],
            'frequency' => $hourly ? BroadcastSchedule::HOURLY : 'harian',
            'send_time' => $data['send_time'],
            'until_hour' => $hourly ? ($data['until_hour'] ?? 23) : null,
            'days' => $days === [] || count($days) === 7 ? null : $days,
            // Per jam always carries the last whole hour.
            'data_day' => $hourly ? 'hari_ini' : $data['data_day'],
            'per_unit' => $perUnit,
            'unit_ids' => $perUnit && ! empty($data['unit_ids']) ? array_values(array_unique(array_map('intval', $data['unit_ids']))) : null,
            'image_hours' => $imageHours === [] ? null : $imageHours,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ], array_map('intval', $data['target_ids'])];
    }
}
